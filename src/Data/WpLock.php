<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Data;

use DateTimeImmutable;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\Lock;

/**
 * Named locks shared by every PHP process of the site (digest runner, minute tick).
 *
 * MySQL/MariaDB `GET_LOCK()` first: the server frees it when the connection ends, so a crashed holder never blocks
 * anyone. Where `GET_LOCK()` is unavailable (some clusters refuse it), a row in `silc_locks` with an expiry is the
 * fallback; the TTL then frees a crashed holder.
 */
final class WpLock implements Lock
{
    public const MODE_AUTO = 'auto';

    public const MODE_TABLE = 'table';

    private string $owner;

    private ?bool $getLockWorks = null;

    public function __construct(private readonly Db $db, private readonly string $mode = self::MODE_AUTO)
    {
        $this->owner = bin2hex(random_bytes(16));
        if ($mode === self::MODE_TABLE) {
            $this->getLockWorks = false;
        }
    }

    public function acquire(string $name, int $ttlSeconds): bool
    {
        if ($this->getLockWorks !== false) {
            try {
                $result = $this->db->var('SELECT GET_LOCK(%s, 0)', $this->key($name));
                if ($result !== null) {
                    $this->getLockWorks = true;

                    return $result === '1';
                }
            } catch (DbError) {
                // fall through to the table
            }
            $this->getLockWorks = false;
        }

        return $this->acquireRow($name, $ttlSeconds);
    }

    public function release(string $name): void
    {
        if ($this->getLockWorks === true) {
            // RELEASE_LOCK only frees a lock this connection holds
            $this->db->var('SELECT RELEASE_LOCK(%s)', $this->key($name));

            return;
        }
        $this->db->query('DELETE FROM ' . $this->db->table('locks') . ' WHERE name = %s AND owner = %s', $this->rowName($name), $this->owner);
    }

    private function acquireRow(string $name, int $ttlSeconds): bool
    {
        $table = $this->db->table('locks');
        $now = new DateTimeImmutable('now');
        $row = $this->rowName($name);
        $this->db->query("DELETE FROM $table WHERE name = %s AND expires_at < %s", $row, Db::dt($now));
        $expires = Db::dt($now->modify('+' . max(1, $ttlSeconds) . ' seconds'));
        $inserted = $this->db->query("INSERT IGNORE INTO $table (name, owner, expires_at) VALUES (%s, %s, %s)", $row, $this->owner, $expires);
        if ($inserted === 1) {
            return true;
        }

        // already ours: extend it
        return $this->db->query("UPDATE $table SET expires_at = %s WHERE name = %s AND owner = %s", $expires, $row, $this->owner) === 1
            || $this->db->var("SELECT 1 FROM $table WHERE name = %s AND owner = %s", $row, $this->owner) !== null;
    }

    /** Server-wide lock names: scoped to this database and table prefix, at most 64 characters. */
    private function key(string $name): string
    {
        return 'silc_' . substr(hash('sha256', DB_NAME . '|' . $this->db->wpdb->prefix . '|' . $name), 0, 40);
    }

    private function rowName(string $name): string
    {
        return strlen($name) <= 191 ? $name : substr($name, 0, 120) . hash('sha256', $name);
    }
}
