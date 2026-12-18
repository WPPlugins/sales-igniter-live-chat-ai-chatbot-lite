<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Inbox;

use SalesIgniter\LiveChat\Chat\Operators;
use SalesIgniter\LiveChat\Chat\Present;
use SalesIgniter\LiveChat\Data\Db;

/** The inbox list: views, search and counts (PLAN §4 screen 1). One query per list, one for the counts. */
final class InboxQuery
{
    public const VIEWS = ['all', 'mine', 'ai', 'waiting', 'snoozed', 'resolved'];

    /** Filters a saved view may use (PLAN §15 P6 "custom views"). */
    public const FILTERS = ['status', 'handler', 'assignee', 'rating', 'page', 'unread', 'callback'];

    public const PAGE = 50;

    public function __construct(private readonly Db $db, private readonly Operators $operators)
    {
    }

    /**
     * @param array<string, mixed>|null $filters a saved view's filters (instead of a built-in view)
     * @param array<string, mixed> $scope anything else the request narrows the list by
     * @return list<array<string, mixed>>
     */
    public function list(int $userId, string $view, string $search = '', ?string $before = null, ?array $filters = null, int $offset = 0, array $scope = []): array
    {
        $c = $this->db->table('conversations');
        $ct = $this->db->table('contacts');
        $m = $this->db->table('messages');
        [$where, $args] = $this->whereParts($userId, $view, $search, $filters, $scope);
        $turn = is_string($scope['turn'] ?? null) ? $scope['turn'] : null;
        if ($turn === 'needs') {
            $where[] = RowSnippet::lastAuthorSql($m) . " = 'contact'";
        } elseif ($turn === 'replied') {
            $where[] = RowSnippet::lastAuthorSql($m) . " IN ('operator', 'ai')";
        }
        if ($before !== null && $before !== '') {
            $where[] = 'c.last_message_at < %s';
            $args[] = Db::dt(Db::date($before));
        }
        $order = match (true) {
            $view === 'resolved' && $filters === null => 'c.resolved_at DESC, c.id DESC',
            $view === 'snoozed' && $filters === null => 'c.snoozed_until IS NULL, c.snoozed_until ASC, c.id DESC',
            default => 'c.last_message_at DESC, c.id DESC',
        };
        $paging = (array) apply_filters('silc_inbox_order', ['order' => $order, 'offset' => $before === null], $view, $filters, $scope);
        $parts = $this->parts();
        $sql = "SELECT " . $this->columns() . $parts['select'] . "
                  FROM $c c LEFT JOIN $ct ct ON ct.id = c.contact_id" . $parts['join'] . "
                 WHERE " . implode(' AND ', $where) . ' ORDER BY ' . $paging['order'] . ' LIMIT ' . self::PAGE . ($offset > 0 && $paging['offset'] ? ' OFFSET ' . min(100000, $offset) : '');

        return array_map(fn (array $row): array => $this->present($row), $this->db->rows($sql, ...$args));
    }

    /**
     * Turn-state counts for the current view, search and scope (before narrowing by `turn`).
     *
     * @param array<string, mixed>|null $filters
     * @param array<string, mixed> $scope
     * @return array{all: int, needs: int, replied: int}
     */
    public function turnCounts(int $userId, string $view, string $search = '', ?array $filters = null, array $scope = []): array
    {
        $c = $this->db->table('conversations');
        $ct = $this->db->table('contacts');
        $m = $this->db->table('messages');
        [$where, $args] = $this->whereParts($userId, $view, $search, $filters, $scope);
        $parts = $this->parts();
        $lastAuthor = RowSnippet::lastAuthorSql($m);
        $sql = "SELECT COUNT(*) AS total,
                       SUM(CASE WHEN $lastAuthor = 'contact' THEN 1 ELSE 0 END) AS needs,
                       SUM(CASE WHEN $lastAuthor IN ('operator', 'ai') THEN 1 ELSE 0 END) AS replied
                  FROM $c c LEFT JOIN $ct ct ON ct.id = c.contact_id" . $parts['join'] . '
                 WHERE ' . implode(' AND ', $where);
        $row = $this->db->row($sql, ...$args) ?? [];

        return [
            'all' => (int) ($row['total'] ?? 0),
            'needs' => (int) ($row['needs'] ?? 0),
            'replied' => (int) ($row['replied'] ?? 0),
        ];
    }

    /**
     * Shared WHERE parts for `list()` and `turnCounts()`.
     *
     * @param array<string, mixed>|null $filters
     * @param array<string, mixed> $scope
     * @return array{0: list<string>, 1: list<mixed>}
     */
    private function whereParts(int $userId, string $view, string $search, ?array $filters, array $scope): array
    {
        $m = $this->db->table('messages');
        $where = [Access::sql($userId)];
        $args = [];
        if ($filters !== null) {
            [$sql, $fargs] = $this->filtersSql($filters, $userId);
            $where[] = $sql;
            array_push($args, ...$fargs);
        } else {
            $where[] = $this->viewSql($view, $userId);
        }
        [$where, $args] = (array) apply_filters('silc_inbox_where', [$where, $args], $scope);
        $search = trim($search);
        if ($search !== '') {
            $like = '%' . $this->db->wpdb->esc_like($search) . '%';
            [$or, $orArgs] = (array) apply_filters('silc_inbox_search', [
                ['ct.name LIKE %s', 'ct.primary_email LIKE %s', 'c.ref = %s', 'c.subject LIKE %s', "EXISTS (SELECT 1 FROM $m sm WHERE sm.conversation_id = c.id AND sm.body_text LIKE %s)"],
                [$like, $like, strtoupper(ltrim($search, '#')), $like, $like],
            ], $search);
            $where[] = '(' . implode(' OR ', $or) . ')';
            array_push($args, ...$orArgs);
        }

        return [$where, $args];
    }

    /** What a row of the list reads. */
    private function columns(): string
    {
        $m = $this->db->table('messages');

        return "c.id, c.public_id, c.ref, c.status, c.handler, c.assignee_id, c.subject, c.last_channel, c.unread_operator, c.contact_last_read_seq,
                c.last_message_at, c.created_at, c.live_wait_until, c.snoozed_until, c.resolved_at, c.rating, c.routing_group, c.ai_stepped_in, c.site_id, c.kind, c.callback_at,
                ct.public_id AS contact_public_id, ct.name AS contact_name, ct.primary_email AS contact_email,
                " . RowSnippet::sql($m);
    }

    /** @return array{select: string, join: string} */
    private function parts(): array
    {
        /** @var array{select: string, join: string} $parts */
        $parts = (array) apply_filters('silc_inbox_parts', ['select' => '', 'join' => '']);

        return $parts;
    }

    /** @return array<string, int> */
    public function counts(int $userId): array
    {
        $c = $this->db->table('conversations');
        $row = $this->db->row(
            "SELECT SUM(c.status = 'open') AS all_open,
                    SUM(c.status = 'open' AND c.assignee_id = %d AND c.handler = 'human') AS mine,
                    SUM(c.status = 'open' AND c.handler = 'ai') AS ai,
                    SUM(c.status = 'open' AND c.handler = 'unassigned') AS waiting,
                    SUM(c.status = 'pending') AS snoozed,
                    SUM(CASE WHEN c.status IN ('open','pending') THEN c.unread_operator ELSE 0 END) AS unread
               FROM $c c WHERE " . Access::sql($userId),
            $userId
        ) ?? [];

        $out = [
            'all' => (int) ($row['all_open'] ?? 0),
            'mine' => (int) ($row['mine'] ?? 0),
            'ai' => (int) ($row['ai'] ?? 0),
            'waiting' => (int) ($row['waiting'] ?? 0),
            'snoozed' => (int) ($row['snoozed'] ?? 0),
            'unread' => (int) ($row['unread'] ?? 0),
        ];

        /** @var array<string, int> $out */
        $out = (array) apply_filters('silc_inbox_counts', $out, $userId);

        return $out;
    }

    /** A view the list understands; else null. */
    public static function validView(string $view): ?string
    {
        return in_array($view, self::VIEWS, true) || (bool) apply_filters('silc_inbox_view_known', false, $view) ? $view : null;
    }

    private function viewSql(string $view, int $userId): string
    {
        $sql = apply_filters('silc_inbox_view_sql', null, $view, $userId);
        if (is_string($sql)) {
            return $sql;
        }

        return match ($view) {
            'mine' => sprintf("c.status = 'open' AND c.handler = 'human' AND c.assignee_id = %d", $userId),
            'ai' => "c.status = 'open' AND c.handler = 'ai'",
            'waiting' => "c.status = 'open' AND c.handler = 'unassigned'",
            'snoozed' => "c.status = 'pending'",
            'resolved' => "c.status = 'resolved'",
            default => "c.status = 'open'",
        };
    }

    /**
     * A saved view's filters as SQL. Unknown keys and values are ignored.
     *
     * @param array<string, mixed> $f
     * @return array{0: string, 1: list<mixed>}
     */
    public function filtersSql(array $f, int $userId): array
    {
        $parts = [];
        $args = [];
        $parts[] = match ($f['status'] ?? 'open') {
            'snoozed' => "c.status = 'pending'",
            'resolved' => "c.status = 'resolved'",
            'any' => '1=1',
            default => "c.status = 'open'",
        };
        if (in_array($f['handler'] ?? '', ['ai', 'human', 'unassigned'], true)) {
            $parts[] = 'c.handler = %s';
            $args[] = (string) $f['handler'];
        }
        $assignee = $f['assignee'] ?? '';
        if ($assignee === 'me') {
            $parts[] = "c.handler = 'human' AND c.assignee_id = %d";
            $args[] = $userId;
        } elseif ($assignee === 'none') {
            $parts[] = "c.handler <> 'human'";
        } elseif (is_numeric($assignee) && (int) $assignee > 0) {
            $parts[] = "c.handler = 'human' AND c.assignee_id = %d";
            $args[] = (int) $assignee;
        }
        $rating = $f['rating'] ?? '';
        if ($rating === 'good') {
            $parts[] = 'c.rating >= 4';
        } elseif ($rating === 'bad') {
            $parts[] = 'c.rating <= 2';
        } elseif ($rating === 'rated') {
            $parts[] = 'c.rating IS NOT NULL';
        }
        $page = trim((string) ($f['page'] ?? ''));
        if ($page !== '') {
            $parts[] = 'c.origin_url LIKE %s';
            $args[] = '%' . $this->db->wpdb->esc_like($page) . '%';
        }
        if (! empty($f['unread'])) {
            $parts[] = 'c.unread_operator > 0';
        }
        if (! empty($f['callback'])) {
            $parts[] = 'c.callback_at IS NOT NULL';
        }
        [$parts, $args] = (array) apply_filters('silc_inbox_filters_sql', [$parts, $args], $f);

        return ['(' . implode(' AND ', $parts) . ')', $args];
    }

    /**
     * A saved view's filters, cleaned.
     *
     * @param array<string, mixed> $f
     * @return array<string, mixed>
     */
    public static function cleanFilters(array $f): array
    {
        $out = [];
        $out['status'] = in_array($f['status'] ?? 'open', ['open', 'snoozed', 'resolved', 'any'], true) ? (string) ($f['status'] ?? 'open') : 'open';
        if (in_array($f['handler'] ?? '', ['ai', 'human', 'unassigned'], true)) {
            $out['handler'] = (string) $f['handler'];
        }
        $assignee = $f['assignee'] ?? '';
        if (in_array($assignee, ['me', 'none'], true) || (is_numeric($assignee) && (int) $assignee > 0)) {
            $out['assignee'] = is_numeric($assignee) ? (int) $assignee : $assignee;
        }
        if (in_array($f['rating'] ?? '', ['good', 'bad', 'rated'], true)) {
            $out['rating'] = (string) $f['rating'];
        }
        $page = trim(sanitize_text_field((string) ($f['page'] ?? '')));
        if ($page !== '') {
            $out['page'] = mb_substr($page, 0, 200);
        }
        if (! empty($f['unread'])) {
            $out['unread'] = true;
        }
        if (! empty($f['callback'])) {
            $out['callback'] = true;
        }
        /** @var array<string, mixed> $out */
        $out = (array) apply_filters('silc_inbox_clean_filters', $out, $f);

        return $out;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public function present(array $row): array
    {
        $name = $row['contact_name'] !== null && $row['contact_name'] !== '' ? (string) $row['contact_name'] : null;
        $email = $row['contact_email'] !== null ? (string) $row['contact_email'] : null;
        // the same "Visitor 7F3A" as on the Visitors and Contacts screens: from the contact's id
        $title = $name ?? $email ?? Present::visitorLabel((string) ($row['contact_public_id'] ?? $row['public_id']));
        $assignee = $row['assignee_id'] !== null && $row['handler'] === 'human' ? (int) $row['assignee_id'] : null;
        $snippet = RowSnippet::fromRow($row);

        $out = [
            'id' => (string) $row['public_id'],
            'ref' => (string) $row['ref'],
            'status' => (string) $row['status'],
            'handler' => (string) $row['handler'],
            'assignee' => $assignee !== null ? ['id' => $assignee, 'name' => $this->operators->name($assignee)] : null,
            'title' => $title,
            'initials' => Present::initials($title),
            'tone' => Present::tone((string) ($row['contact_public_id'] ?? $row['public_id'])),
            'contact' => $row['contact_public_id'] !== null ? ['id' => (string) $row['contact_public_id'], 'name' => $name, 'email' => $email] : null,
            'subject' => $row['subject'] !== null ? (string) $row['subject'] : null,
            // the newest message of anyone (as before), and the customer's newest, which the row shows (RowSnippet)
            'preview' => $snippet['preview'],
            'lastAuthor' => $snippet['lastAuthor'],
            'lastAuthorId' => $snippet['lastAuthor'] === 'operator' ? $snippet['lastAuthorId'] : null,
            'lastAuthorName' => $snippet['lastAuthor'] === 'operator' && $snippet['lastAuthorId'] !== null ? $this->operators->name($snippet['lastAuthorId']) : null,
            'lastPublicAt' => $snippet['lastPublicAt'] !== null ? Present::time(Db::date($snippet['lastPublicAt'])) : Present::time(Db::date($row['last_message_at'] ?? $row['created_at'])),
            'seenByCustomer' => in_array($snippet['lastAuthor'], ['operator', 'ai'], true)
                && $snippet['lastPublicSeq'] !== null
                && isset($row['contact_last_read_seq'])
                && (int) $row['contact_last_read_seq'] >= $snippet['lastPublicSeq'],
            'customerPreview' => $snippet['customerPreview'],
            'subjectAuto' => $snippet['subjectAuto'],
            'lastChannel' => (string) $row['last_channel'],
            'unread' => (int) $row['unread_operator'],
            'lastMessageAt' => Present::time(Db::date($row['last_message_at'] ?? $row['created_at'])),
            'liveWait' => $row['live_wait_until'] !== null,
            // the AI stepped in for a person who didn't reply in time (a badge until someone replies)
            'aiSteppedIn' => (string) $row['status'] === 'open' && (int) ($row['ai_stepped_in'] ?? 0) === 1,
            'resolvedAt' => Present::time(Db::date($row['resolved_at'])),
            'snoozedUntil' => (string) $row['status'] === 'pending' ? Present::time(Db::date($row['snoozed_until'] ?? null)) : null,
            'rating' => isset($row['rating']) && $row['rating'] !== null ? ((int) $row['rating'] >= 4 ? 'good' : 'bad') : null,
            // the visitor asked for a call back and nobody has marked it done yet
            'callback' => ! empty($row['callback_at']),
        ];

        return (array) apply_filters('silc_inbox_row', $out, $row);
    }

    /** One conversation's row, as in the list. */
    public function row(int $id): ?array
    {
        $parts = $this->parts();
        $row = $this->db->row(
            'SELECT ' . $this->columns() . $parts['select'] . '
               FROM ' . $this->db->table('conversations') . ' c LEFT JOIN ' . $this->db->table('contacts') . ' ct ON ct.id = c.contact_id' . $parts['join'] . ' WHERE c.id = %d',
            $id
        );

        return $row === null ? null : $this->present($row);
    }
}
