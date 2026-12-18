<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Chat;

use DateTimeImmutable;
use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Data\LocalFiles;
use SalesIgniter\LiveChat\Data\WpSecretProvider;
use SalesIgniter\LiveChat\Plugin;
use WP_Error;

/**
 * Files in chats (PLAN §5.4 `silc_attachments`). Stored outside public URLs' reach: a private folder in uploads
 * (deny rules for Apache and IIS, an index file, and random 128-bit names for nginx), served only through
 * `GET /attachments/{id}` with a signed, expiring link. The type is sniffed from the bytes, never trusted from the
 * browser, and limited to an allowlist (no SVG, no HTML, no scripts).
 */
final class Attachments
{
    /** @var array<string, string> sniffed type => extension */
    public const TYPES = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
        'text/plain' => 'txt',
        'text/csv' => 'csv',
        'application/zip' => 'zip',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/msword' => 'doc',
        'application/vnd.ms-excel' => 'xls',
    ];

    public const LINK_TTL = 7 * DAY_IN_SECONDS;

    public function __construct(private readonly Plugin $plugin)
    {
    }

    public function dir(): string
    {
        $uploads = wp_upload_dir(null, false);
        $dir = trailingslashit((string) $uploads['basedir']) . 'silc-private';
        if (! is_dir($dir)) {
            wp_mkdir_p($dir);
        }
        if (! is_file($dir . '/.htaccess')) {
            $files = LocalFiles::direct();
            $mode = defined('FS_CHMOD_FILE') ? FS_CHMOD_FILE : 0644;
            $files->put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n", $mode);
            $files->put_contents($dir . '/index.php', "<?php // Silence.\n", $mode);
            $files->put_contents($dir . '/web.config', '<?xml version="1.0"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>', $mode);
        }

        return $dir;
    }

    /**
     * Stores an uploaded file for a conversation (not yet linked to a message).
     *
     * @param array{name?: string, tmp_name?: string, size?: int, error?: int} $file one entry of $_FILES
     * @return array<string, mixed>|WP_Error the stored row
     */
    public function store(array $file, int $conversationId): array|WP_Error
    {
        $tmp = (string) ($file['tmp_name'] ?? '');
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || $tmp === '' || ! is_file($tmp)) {
            return new WP_Error('silc_upload', __('The file did not arrive. Please try again.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
        }
        if (! apply_filters('silc_attachment_trust_tmp', is_uploaded_file($tmp), $tmp)) {
            return new WP_Error('silc_upload', __('The file did not arrive. Please try again.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 400]);
        }
        $bytes = (int) filesize($tmp);
        $max = $this->maxBytes();
        if ($bytes < 1 || $bytes > $max) {
            /* translators: %d: a number. */
            return new WP_Error('silc_upload_size', sprintf(__('Files can be at most %d MB.', 'sales-igniter-live-chat-ai-chatbot-lite'), (int) ($max / 1048576)), ['status' => 413]);
        }
        $mime = $this->sniff($tmp);
        if ($mime === 'text/plain' && str_ends_with(strtolower((string) ($file['name'] ?? '')), '.csv')) {
            $mime = 'text/csv';
        }
        if (! isset(self::TYPES[$mime])) {
            return new WP_Error('silc_upload_type', __('This kind of file can’t be sent. Images, PDFs, text, CSV, ZIP and Office files are fine.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 415]);
        }
        $key = gmdate('Y/m/') . bin2hex(random_bytes(16)) . '.' . self::TYPES[$mime];
        $target = $this->dir() . '/' . $key;
        wp_mkdir_p(dirname($target));
        $files = LocalFiles::direct();
        if (! $files->move($tmp, $target, true) || ! $files->chmod($target, 0644)) {
            return new WP_Error('silc_upload', __('The file could not be saved.', 'sales-igniter-live-chat-ai-chatbot-lite'), ['status' => 500]);
        }
        $name = sanitize_file_name((string) ($file['name'] ?? 'file'));
        $name = $name !== '' ? mb_substr($name, 0, 200) : 'file.' . self::TYPES[$mime];
        $row = [
            'message_id' => null,
            'conversation_id' => $conversationId,
            'store_key' => $key,
            'filename' => $name,
            'mime' => $mime,
            'bytes' => $bytes,
            'sha256' => (string) hash_file('sha256', $target),
            'quarantined' => 0,
            'created_at' => Db::dt(new DateTimeImmutable('now')),
        ];
        $row['id'] = $this->plugin->db()->insert('attachments', $row);

        return $row;
    }

    /**
     * Links uploaded files to the message that carries them. Only unlinked files of the same conversation qualify.
     *
     * @param list<int> $ids
     * @return list<int> the ids linked
     */
    public function attach(array $ids, int $messageId, int $conversationId): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return [];
        }
        $db = $this->plugin->db();
        $table = $db->table('attachments');
        $db->query("UPDATE $table SET message_id = %d WHERE conversation_id = %d AND message_id IS NULL AND id IN (" . Db::ints($ids) . ')', $messageId, $conversationId);

        return array_map('intval', $db->col("SELECT id FROM $table WHERE message_id = %d", $messageId));
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->plugin->db()->row('SELECT * FROM ' . $this->plugin->db()->table('attachments') . ' WHERE id = %d', $id);
    }

    /**
     * Files of a conversation's messages, by message id.
     *
     * @return array<int, list<array<string, mixed>>>
     */
    public function byMessage(int $conversationId): array
    {
        $out = [];
        foreach ($this->plugin->db()->rows('SELECT * FROM ' . $this->plugin->db()->table('attachments') . ' WHERE conversation_id = %d AND message_id IS NOT NULL ORDER BY id', $conversationId) as $row) {
            $out[(int) $row['message_id']][] = $this->present($row);
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public function present(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['filename'],
            'mime' => (string) $row['mime'],
            'bytes' => (int) $row['bytes'],
            'image' => str_starts_with((string) $row['mime'], 'image/'),
            'url' => $this->signedUrl((int) $row['id']),
        ];
    }

    public function signedUrl(int $id, ?int $expires = null): string
    {
        // links stay the same within a day, so browsers can cache images
        $expires ??= (int) (ceil(time() / DAY_IN_SECONDS) * DAY_IN_SECONDS) + self::LINK_TTL;

        return add_query_arg(['exp' => $expires, 'sig' => $this->signature($id, $expires)], rest_url('silc/v1/attachments/' . $id));
    }

    public function verify(int $id, int $expires, string $signature): bool
    {
        return $expires >= time() && hash_equals($this->signature($id, $expires), $signature);
    }

    /** @param array<string, mixed> $row */
    public function path(array $row): string
    {
        return $this->dir() . '/' . (string) $row['store_key'];
    }

    public function maxBytes(): int
    {
        return max(1, $this->plugin->settings()->coreConfig()->attachmentMaxMb) * 1048576;
    }

    private function sniff(string $path): string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo !== false ? (string) finfo_file($finfo, $path) : ''; // no finfo_close(): deprecated in PHP 8.5
        // finfo reports CSV and many text files as text/plain; keep the extension the visitor gave for CSV
        return $mime === 'text/x-csv' || $mime === 'application/csv' ? 'text/csv' : $mime;
    }

    private function signature(int $id, int $expires): string
    {
        $key = hash_hmac('sha256', 'silc-attachments', (new WpSecretProvider())->masterSecret());

        return substr(hash_hmac('sha256', $id . '|' . $expires, $key), 0, 32);
    }
}
