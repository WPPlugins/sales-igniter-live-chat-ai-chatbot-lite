<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Chat;

use DateTimeImmutable;
use SalesIgniter\LiveChat\Capabilities;
use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Plugin;
use Silc\Vendor\SalesIgniter\ConversationCore\Routing\OperatorAvailability;
use Silc\Vendor\SalesIgniter\ConversationCore\Routing\OperatorPresence;
use WP_User;

/**
 * Operators: WordPress users with `silc_answer_chats`, their presence (`silc_operator_presence`) and who is free to
 * take a chat (the core's availability rules: toggle on + heartbeat within 120 s, away after N minutes idle).
 */
final class Operators
{
    /** @var array<int, WP_User>|null */
    private ?array $users = null;

    public function __construct(private readonly Plugin $plugin)
    {
    }

    /** @return array<int, WP_User> operators by id */
    public function users(): array
    {
        if ($this->users === null) {
            $this->users = [];
            foreach (get_users(['capability' => Capabilities::ANSWER, 'orderby' => 'display_name']) as $user) {
                if ($user instanceof WP_User) {
                    $this->users[(int) $user->ID] = $user;
                }
            }
        }

        return $this->users;
    }

    /** Drops the cached operator list (a user was added, removed or changed role). */
    public function forget(): void
    {
        $this->users = null;
    }

    /**
     * Records a heartbeat from the operator app (every 30 s). `$online` sets the toggle; `$active` says the operator
     * did something recently (typing, clicking), which keeps them from going away.
     *
     * @return array{status: string, online: bool}
     */
    public function heartbeat(int $userId, ?bool $online, bool $active): array
    {
        $db = $this->plugin->db();
        $now = Db::dt($this->now());
        $table = $db->table('operator_presence');
        $existing = $db->row("SELECT toggle_on FROM $table WHERE user_id = %d", $userId);
        $toggle = $online ?? ($existing === null ? true : (bool) (int) $existing['toggle_on']);
        if ($existing === null) {
            $db->query(
                "INSERT IGNORE INTO $table (user_id, status, toggle_on, last_heartbeat_at, last_activity_at, toggled_at, updated_at) VALUES (%d, %s, %d, %s, %s, %s, %s)",
                $userId,
                $toggle ? 'online' : 'offline',
                $toggle ? 1 : 0,
                $now,
                $now,
                $now,
                $now
            );
        } else {
            $db->query(
                "UPDATE $table SET toggle_on = %d, last_heartbeat_at = %s, updated_at = %s" . ($active ? ', last_activity_at = %s' : '') . ' WHERE user_id = %d',
                ...($active ? [$toggle ? 1 : 0, $now, $now, $now, $userId] : [$toggle ? 1 : 0, $now, $now, $userId])
            );
            if ($online === true) {
                // switched on by hand: counts outside office hours too (until the hours next close)
                $db->query("UPDATE $table SET toggled_at = %s WHERE user_id = %d", $now, $userId);
            }
        }
        $status = $this->status($userId);
        $db->query("UPDATE $table SET status = %s WHERE user_id = %d", $status, $userId);

        return ['status' => $status, 'online' => $toggle];
    }

    /** Marks an operator offline at once (the app was closed or they switched off). */
    public function goOffline(int $userId): void
    {
        $this->plugin->db()->query('UPDATE ' . $this->plugin->db()->table('operator_presence') . " SET toggle_on = 0, status = 'offline' WHERE user_id = %d", $userId);
    }

    /** @return list<OperatorPresence> */
    public function presences(): array
    {
        $db = $this->plugin->db();
        $users = $this->users();
        if ($users === []) {
            return [];
        }
        $rows = [];
        foreach ($db->rows('SELECT * FROM ' . $db->table('operator_presence') . ' WHERE user_id IN (' . Db::ints(array_keys($users)) . ')') as $row) {
            $rows[(int) $row['user_id']] = $row;
        }
        $active = [];
        foreach ($db->rows(
            'SELECT assignee_id, COUNT(*) AS n FROM ' . $db->table('conversations') . " WHERE status = 'open' AND handler = 'human' AND assignee_id IN (" . Db::ints(array_keys($users)) . ') GROUP BY assignee_id'
        ) as $row) {
            $active[(int) $row['assignee_id']] = (int) $row['n'];
        }
        $max = $this->plugin->settings()->int('operators.max_chats');
        // outside office hours an operator shows as away unless they switched themselves on since the hours closed
        $closedSince = $this->plugin->hours()->closedSince($this->now());
        $list = [];
        foreach ($users as $id => $user) {
            $row = $rows[$id] ?? null;
            $toggled = Db::date($row['toggled_at'] ?? null);
            $offHours = $closedSince !== null && ($toggled === null || $toggled < $closedSince);
            $list[] = new OperatorPresence(
                operatorId: $id,
                toggleOn: $row !== null && (bool) (int) $row['toggle_on'],
                lastHeartbeatAt: Db::date($row['last_heartbeat_at'] ?? null),
                lastActivityAt: $offHours && $row !== null ? new DateTimeImmutable('@0') : Db::date($row['last_activity_at'] ?? null),
                maxChats: $row !== null && (int) $row['max_chats'] > 0 ? (int) $row['max_chats'] : $max,
                activeChats: $active[$id] ?? 0,
                groups: array_values(array_map('strval', Db::fromJson($row['groups_json'] ?? null))),
                lastAssignedAt: Db::date($row['last_assigned_at'] ?? null),
            );
        }

        return $list;
    }

    public function status(int $userId): string
    {
        foreach ($this->presences() as $p) {
            if ($p->operatorId === $userId) {
                return $this->availability()->status($p, $this->now());
            }
        }

        return OperatorAvailability::OFFLINE;
    }

    /** Someone (in the group, when given) is online, not away and under their chat limit. */
    public function anyAvailable(?string $group = null): bool
    {
        return (bool) apply_filters('silc_operator_available', $this->availability()->anyAvailable($this->presences(), $this->now(), $group), $group);
    }

    /**
     * Picks the next operator for a new chat (round robin or least busy, within a group when given) and records the
     * assignment time. `$except` leaves people out (the one a chat is being moved away from).
     *
     * @param list<int> $except
     */
    public function pick(string $strategy, ?string $group = null, array $except = []): ?int
    {
        if ($strategy === 'none') {
            return null;
        }
        $presences = array_values(array_filter($this->presences(), static fn (OperatorPresence $p): bool => ! in_array($p->operatorId, $except, true)));
        $id = $this->availability()->pick($presences, $this->now(), $strategy === 'least_busy' ? 'least_busy' : 'round_robin', $group);
        if ($id !== null) {
            $this->plugin->db()->query(
                'UPDATE ' . $this->plugin->db()->table('operator_presence') . ' SET last_assigned_at = %s WHERE user_id = %d',
                Db::dt($this->now()),
                $id
            );
        }

        return $id;
    }

    /**
     * Operators for the app (assignment menu, presence dots).
     *
     * @return list<array{id: int, name: string, firstName: string, initials: string, avatar: string, status: string}>
     */
    public function directory(): array
    {
        $statuses = [];
        foreach ($this->presences() as $p) {
            $statuses[$p->operatorId] = $this->availability()->status($p, $this->now());
        }
        $list = [];
        foreach ($this->users() as $id => $user) {
            $list[] = [
                'id' => $id,
                'name' => $user->display_name,
                'firstName' => self::firstName($user),
                'initials' => Present::initials($user->display_name),
                'avatar' => (string) get_avatar_url($id, ['size' => 64]),
                'status' => $statuses[$id] ?? OperatorAvailability::OFFLINE,
            ];
        }

        return $list;
    }

    /**
     * The team for the Routing screen: role, chat limit, groups, status and open chats.
     *
     * @return list<array<string, mixed>>
     */
    public function team(): array
    {
        $byId = [];
        foreach ($this->presences() as $p) {
            $byId[$p->operatorId] = $p;
        }
        $rows = [];
        $db = $this->plugin->db();
        foreach ($db->rows('SELECT user_id, max_chats FROM ' . $db->table('operator_presence')) as $row) {
            $rows[(int) $row['user_id']] = (int) $row['max_chats'];
        }
        $list = [];
        foreach ($this->users() as $id => $user) {
            $p = $byId[$id] ?? null;
            $list[] = [
                'id' => $id,
                'name' => $user->display_name,
                'firstName' => self::firstName($user),
                'initials' => Present::initials($user->display_name),
                'role' => user_can($user, Capabilities::MANAGE_SETTINGS) ? __('Owner', 'sales-igniter-live-chat-ai-chatbot-lite') : (user_can($user, Capabilities::MANAGE_CHATS) ? __('Manager', 'sales-igniter-live-chat-ai-chatbot-lite') : __('Agent', 'sales-igniter-live-chat-ai-chatbot-lite')),
                'maxChats' => $rows[$id] ?? 0,
                'groups' => $p !== null ? $p->groups : [],
                'activeChats' => $p !== null ? $p->activeChats : 0,
                'status' => $p !== null ? $this->availability()->status($p, $this->now()) : OperatorAvailability::OFFLINE,
                'editUrl' => get_edit_user_link($id),
            ];
        }

        return $list;
    }

    /** Every group name in use, sorted. @return list<string> */
    public function groups(): array
    {
        $all = [];
        foreach ($this->presences() as $p) {
            foreach ($p->groups as $g) {
                $all[$g] = true;
            }
        }
        $names = array_map('strval', array_keys($all));
        natcasesort($names);

        return array_values($names);
    }

    /**
     * An operator's chat limit (0: the default) and groups.
     *
     * @param list<string> $groups
     */
    public function saveProfile(int $userId, int $maxChats, array $groups): void
    {
        $clean = [];
        foreach ($groups as $g) {
            $g = trim((string) preg_replace('/\s+/u', ' ', sanitize_text_field((string) $g)));
            if ($g !== '' && mb_strlen($g) <= 40 && ! in_array(mb_strtolower($g), array_map('mb_strtolower', $clean), true)) {
                $clean[] = $g;
            }
        }
        $db = $this->plugin->db();
        $table = $db->table('operator_presence');
        $db->query(
            "INSERT INTO $table (user_id, status, toggle_on, max_chats, groups_json, updated_at) VALUES (%d, 'offline', 0, %d, %s, %s)
             ON DUPLICATE KEY UPDATE max_chats = VALUES(max_chats), groups_json = VALUES(groups_json)",
            $userId,
            max(0, min(100, $maxChats)),
            Db::json(array_slice($clean, 0, 10)),
            Db::dt($this->now())
        );
    }

    /**
     * The team as visitors see it: first names and initials of operators who are online, never avatars (a
     * Gravatar request would send the visitor's IP to a third party).
     *
     * @return list<array{name: string, initials: string}>
     */
    public function publicTeam(int $limit = 3): array
    {
        $team = [];
        foreach ($this->presences() as $p) {
            if ($this->availability()->status($p, $this->now()) !== OperatorAvailability::ONLINE) {
                continue;
            }
            $user = $this->users()[$p->operatorId] ?? null;
            if ($user !== null) {
                $first = self::firstName($user);
                $initialsSource = trim((string) $user->first_name) !== '' ? $first . ' ' . $user->last_name : $first;
                $team[] = ['name' => $first, 'initials' => Present::initials($initialsSource)];
            }
        }

        return array_slice($team, 0, $limit);
    }

    public static function firstName(WP_User $user): string
    {
        $first = trim((string) $user->first_name);
        if ($first !== '') {
            return $first;
        }
        $display = trim((string) $user->display_name);
        $login = trim((string) $user->user_login);
        if ($display !== '' && strcasecmp($display, $login) !== 0) {
            $parts = preg_split('/\s+/', $display) ?: [];
            if (($parts[0] ?? '') !== '') {
                return $parts[0];
            }
        }

        return __('Team', 'sales-igniter-live-chat-ai-chatbot-lite');
    }

    public function name(int $userId): string
    {
        $user = $this->users()[$userId] ?? get_userdata($userId);

        return $user instanceof WP_User ? self::firstName($user) : __('An operator', 'sales-igniter-live-chat-ai-chatbot-lite');
    }

    private function availability(): OperatorAvailability
    {
        return $this->plugin->core()->availability();
    }

    private function now(): DateTimeImmutable
    {
        return $this->plugin->clock()->now();
    }
}
