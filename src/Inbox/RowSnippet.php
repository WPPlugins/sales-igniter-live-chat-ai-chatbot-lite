<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Inbox;

use SalesIgniter\LiveChat\Chat\ConversationData;

/**
 * What an inbox row says about its messages (2026-11-09: a row showed the team's or the AI's reply, the row should show
 * the customer's latest message):
 *
 * - `customerPreview`: the customer's newest public message. Replies from the team or the AI, notes and events never
 *   take its place. Null while the customer has written nothing (a greeting nobody answered): the row then
 *   shows what it always did.
 * - `preview` and `lastAuthor`: the newest public message of anyone but the system, and its author, as before (the
 *   row's fallback, and what the REST API has always given).
 * - `subjectAuto`: the subject is only the first words of the customer's first message. Only rows that carry a
 *   `first_customer` column (an extension selects it through `silc_inbox_parts`, for the conversations whose subject
 *   it wants replaced) can say true; a chat row shows `customerPreview` whatever its subject is.
 *
 * Each text passes `silc_inbox_snippet_text` first, so an extension can mask what it knows to be private in a message.
 *
 * The list reads it with the rows (two subqueries along the messages' conversation_id + seq key, at most `READ`
 * characters each), so nothing is stored: a new message changes the row on the list's next load, which every
 * `conversation.changed` event starts.
 */
final class RowSnippet
{
    /** Characters read per message: enough for the 120 shown, any masking around them and the 80-character subject. */
    public const READ = 1000;

    /** Length of the subject a widget chat gets from its first message (`VisitorController::start`). */
    public const SUBJECT_WORDS = 80;

    /** The row's SELECT columns (`c` = conversations, `$m` = the messages table). */
    public static function sql(string $m): string
    {
        $read = self::READ;

        return "(SELECT LEFT(cm.body_text, $read) FROM $m cm WHERE cm.conversation_id = c.id AND cm.audience = 'public' AND cm.author = 'contact' AND cm.deleted_at IS NULL ORDER BY cm.seq DESC LIMIT 1) AS customer_preview,
                (SELECT CONCAT(pm.author, ':', LEFT(pm.body_text, $read)) FROM $m pm WHERE pm.conversation_id = c.id AND pm.audience = 'public' AND pm.author <> 'system' AND pm.deleted_at IS NULL ORDER BY pm.seq DESC LIMIT 1) AS newest,
                (SELECT CONCAT(pm.seq, '|', COALESCE(pm.author_id, 0), '|', pm.created_at) FROM $m pm WHERE pm.conversation_id = c.id AND pm.audience = 'public' AND pm.author <> 'system' AND pm.deleted_at IS NULL ORDER BY pm.seq DESC LIMIT 1) AS newest_meta";
    }

    /** Subquery returning the author of the newest public non-system message (`contact`, `operator`, `ai` or NULL). */
    public static function lastAuthorSql(string $m): string
    {
        return "(SELECT pm.author FROM $m pm WHERE pm.conversation_id = c.id AND pm.audience = 'public' AND pm.author <> 'system' AND pm.deleted_at IS NULL ORDER BY pm.seq DESC LIMIT 1)";
    }

    /**
     * @param array<string, mixed> $row a row with the columns of `sql()` and `subject`, and maybe `first_customer`
     * @return array{preview: ?string, lastAuthor: ?string, customerPreview: ?string, subjectAuto: bool, lastPublicSeq: ?int, lastAuthorId: ?int, lastPublicAt: ?string}
     */
    public static function fromRow(array $row): array
    {
        $newest = is_string($row['newest'] ?? null) ? explode(':', $row['newest'], 2) : null;
        $meta = is_string($row['newest_meta'] ?? null) ? explode('|', $row['newest_meta'], 3) : null;
        $customer = is_string($row['customer_preview'] ?? null) ? self::text($row['customer_preview']) : '';
        $subject = is_string($row['subject'] ?? null) ? trim($row['subject']) : '';
        $first = is_string($row['first_customer'] ?? null) ? $row['first_customer'] : null;

        return [
            'preview' => $newest !== null ? self::text($newest[1] ?? '') : null,
            'lastAuthor' => $newest !== null && $newest[0] !== '' ? $newest[0] : null,
            'customerPreview' => $customer !== '' ? $customer : null,
            'subjectAuto' => $subject !== '' && $first !== null && ConversationData::excerpt($first, self::SUBJECT_WORDS) === $subject,
            'lastPublicSeq' => $meta !== null && isset($meta[0]) && is_numeric($meta[0]) ? (int) $meta[0] : null,
            'lastAuthorId' => $meta !== null && isset($meta[1]) && (int) $meta[1] > 0 ? (int) $meta[1] : null,
            'lastPublicAt' => $meta !== null && isset($meta[2]) && $meta[2] !== '' ? $meta[2] : null,
        ];
    }

    /** A message as a row shows it: one line, 120 characters at most. */
    public static function text(string $body): string
    {
        return ConversationData::excerpt((string) apply_filters('silc_inbox_snippet_text', $body));
    }
}
