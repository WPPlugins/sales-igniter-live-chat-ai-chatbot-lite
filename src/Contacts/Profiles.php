<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Contacts;

use SalesIgniter\LiveChat\Chat\Present;
use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Data\WpConversationStore;
use SalesIgniter\LiveChat\Inbox\Access;
use SalesIgniter\LiveChat\Plugin;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Contact;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\IdentityKind;
use WP_User;

/** A person as operators see them: the inbox sidebar (short) and the Profile screen (everything). */
final class Profiles
{
    public function __construct(private readonly Plugin $plugin)
    {
    }

    /**
     * The card in the inbox sidebar.
     *
     * @return array<string, mixed>
     */
    public function card(Contact $contact, ?int $deviceId = null): array
    {
        return (array) apply_filters('silc_contact_card', $this->base($contact, $deviceId), $contact, $deviceId);
    }

    /**
     * The Profile screen.
     *
     * @return array<string, mixed>
     */
    public function full(Contact $contact): array
    {
        $conversations = $this->conversations((int) $contact->id);
        $out = $this->base($contact, null) + [
            'conversations' => $conversations,
            // 2.0.6: "Same email as <name>: merge?", for staff who may merge (empty for everyone else)
            'sameEmail' => (new Duplicates($this->plugin))->sameEmail($contact),
            'stats' => [
                'conversations' => count($conversations),
                'byAi' => count(array_filter($conversations, static fn (array $c): bool => $c['ai'])),
            ],
        ];

        return (array) apply_filters('silc_contact_full', $out, $contact);
    }

    /** @return array<string, mixed> */
    public function base(Contact $contact, ?int $deviceId): array
    {
        $db = $this->plugin->db();
        $id = (int) $contact->id;
        $identities = $this->plugin->core()->contacts()->identities($id);
        $wpUser = null;
        foreach ($identities as $identity) {
            if ($identity->kind === IdentityKind::WpUser && $identity->isVerified()) {
                $user = get_userdata((int) $identity->value);
                if ($user instanceof WP_User) {
                    $wpUser = [
                        'id' => (int) $user->ID,
                        'name' => $user->display_name,
                        'registered' => Present::time(Db::date($user->user_registered)),
                        'roles' => array_values($user->roles),
                        'editUrl' => current_user_can('edit_user', $user->ID) ? get_edit_user_link($user->ID) : null,
                    ];
                }
            }
        }
        $row = $db->row('SELECT phone, company, country, city, segments, timezone, locale, data, first_seen_at, last_seen_at, created_at FROM ' . $db->table('contacts') . ' WHERE id = %d', $id) ?? [];
        // the device of this conversation, else the one seen last
        $device = $deviceId !== null
            ? $db->row('SELECT * FROM ' . $db->table('visitors') . ' WHERE id = %d', $deviceId)
            : null;
        $device ??= $db->row('SELECT * FROM ' . $db->table('visitors') . ' WHERE contact_id = %d ORDER BY last_seen_at DESC LIMIT 1', $id);
        $now = $this->plugin->clock()->now();
        $seen = $db->var('SELECT MAX(last_seen_at) FROM ' . $db->table('visitors') . ' WHERE contact_id = %d', $id);
        $lastSeen = Db::date($seen);
        $data = Db::fromJson($row['data'] ?? null);
        $timezone = is_string($row['timezone'] ?? null) && $row['timezone'] !== '' ? (string) $row['timezone'] : null;
        $name = $contact->name;

        $base = [
            'id' => $contact->publicId,
            'name' => $name,
            'label' => $name ?? $contact->primaryEmail ?? Present::visitorLabel($contact->publicId),
            'email' => $contact->primaryEmail,
            'emailVerified' => $contact->hasVerifiedEmail(),
            'initials' => Present::initials($name ?? $contact->primaryEmail ?? Present::visitorLabel($contact->publicId)),
            'tone' => Present::tone($contact->publicId),
            'blocked' => $contact->isBlocked(),
            'createdAt' => Present::time($contact->createdAt),
            'firstSeenAt' => Present::time(Db::date($row['first_seen_at'] ?? null) ?? $contact->createdAt),
            'wpUser' => $wpUser,
            'identities' => array_map(static fn ($i): array => ['kind' => $i->kind->value, 'value' => $i->value, 'verified' => $i->isVerified()], $identities),
            'online' => $lastSeen !== null && $lastSeen->getTimestamp() >= $now->getTimestamp() - Present::ONLINE_SECONDS,
            'lastSeenAt' => Present::time($lastSeen),
            'phone' => $row['phone'] ?? null,
            'company' => $row['company'] ?? ($data['company'] ?? null),
            'website' => isset($data['website']) && is_string($data['website']) ? $data['website'] : null,
            'platform' => isset($data['platform']) && is_string($data['platform']) ? $data['platform'] : null,
            'language' => $row['locale'] ?? null,
            'timezone' => $timezone,
            'segments' => array_values(array_filter(array_map('strval', Db::fromJson($row['segments'] ?? null)))),
            'consent' => $device !== null ? [
                'state' => (string) $device['consent'],
                'since' => Present::time(Db::date($device['first_seen_at'])),
                // the chat terms: chat (agreed by starting a chat), agreed (clicked Agree) or withdrawn, and when
                'terms' => $device['terms'] ?? null,
                'termsAt' => Present::time(Db::date($device['terms_at'] ?? null)),
            ] : null,
        ];

        return (array) apply_filters('silc_contact_base', $base, $contact, $device, $row);
    }

    /** @return list<array<string, mixed>> */
    public function conversations(int $contactId): array
    {
        $db = $this->plugin->db();
        $me = get_current_user_id();
        $list = [];
        foreach ((new WpConversationStore($db))->forContact($contactId, 50) as $c) {
            if (! Access::canSee($me, $c)) {
                continue;
            }
            $list[(int) $c->id] = [
                'id' => $c->publicId,
                'subject' => $c->subject ?? $this->plugin->conversationData()->preview((int) $c->id),
                'status' => $c->status->value,
                'handler' => $c->handler->value,
                'assignee' => $c->assigneeId !== null ? $this->plugin->operators()->name($c->assigneeId) : null,
                'lastChannel' => $c->lastChannel->value,
                'lastMessageAt' => Present::time($c->lastMessageAt ?? $c->createdAt),
                'messages' => 0,
                'channels' => [],
                'ai' => false,
            ];
        }
        if ($list === []) {
            return [];
        }
        foreach ($db->rows(
            "SELECT conversation_id, COUNT(*) AS n, GROUP_CONCAT(DISTINCT channel) AS channels, SUM(author = 'ai') AS ai FROM " . $db->table('messages')
                . " WHERE conversation_id IN (" . Db::ints(array_keys($list)) . ") AND audience = 'public' AND author IN ('contact','operator','ai') AND deleted_at IS NULL GROUP BY conversation_id"
        ) as $m) {
            $cid = (int) $m['conversation_id'];
            $list[$cid]['messages'] = (int) $m['n'];
            $list[$cid]['channels'] = array_values(array_filter(explode(',', (string) $m['channels'])));
            $list[$cid]['ai'] = (int) $m['ai'] > 0;
        }

        return array_values($list);
    }
}
