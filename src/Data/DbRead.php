<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Data;

use Throwable;
use wpdb;

/**
 * A refused database read, logged instead of passing for "nothing there" (no silent database failures, 2026-11-04).
 *
 * The plugin's own queries go through Db, which throws DbError. Two kinds of read did not: the direct `$wpdb` reads
 * outside Db (a few lookups), where `$wpdb` answers null, an empty
 * list or 0 with `$wpdb->last_error` set; and the places that catch a repository's exception and answer null or
 * false. Both now leave one line:
 *
 *     $rows = DbRead::checked('Reports::rows', $wpdb->get_results(...));
 *     } catch (Throwable $e) { DbRead::caught('Agent::fresh', $e); return null; }
 *
 * The line goes to WooCommerce > Status > Logs (source silivechat) when WooCommerce is active, else to the PHP error
 * log as `silc: error: ...`, once per request for each read and error: the plugin, the read (a name in the code, never
 * the SQL), the database's error with the statement and its values masked, and the server's version. The action
 * `silc_db_read_failed` gets the same fields. The result comes back unchanged, so the screen still renders.
 */
final class DbRead
{
    /** The plugin named in the line. */
    public const PLUGIN = 'silivechat';

    /** The log source (WooCommerce > Status > Logs). */
    public const SOURCE = 'silivechat';

    /** The line's message: the same as the other Sales Igniter plugins'. */
    public const MESSAGE = 'A database read failed: the database refused the query';

    /** What a masked part of the error reads. */
    public const MASK = '[value]';

    /** The longest error kept, in characters. */
    public const MAX_ERROR = 300;

    /** @var array<string, true> read|error => true: the failures logged in this request */
    private static array $logged = [];

    /**
     * A direct `$wpdb` read's result, unchanged, after logging it when the database refused it.
     *
     * @param string    $read       which read: a name in the code ("Reports::rows"), never the SQL or a value
     * @param wpdb|null $connection the connection that ran it (the global one when null)
     */
    public static function checked(string $read, mixed $result, ?wpdb $connection = null): mixed
    {
        if ($connection === null) {
            global $wpdb;
            $connection = $wpdb;
        }
        $error = is_object($connection) && isset($connection->last_error) ? (string) $connection->last_error : '';
        if ($error !== '') {
            self::log($read, $error);
        }

        return $result;
    }

    /**
     * A caught exception of a read: logged when the database refused the query (DbError); anything else (a row that
     * is not there) is not a database failure and is not logged.
     */
    public static function caught(string $read, Throwable $e): void
    {
        if ($e instanceof DbError) {
            self::log($read, $e->getMessage());
        }
    }

    private static function log(string $read, string $error): void
    {
        $error = self::scrub($error);
        $key = $read . '|' . $error;
        if (isset(self::$logged[$key])) {
            return;
        }
        self::$logged[$key] = true;
        $context = [
            'plugin' => self::PLUGIN,
            'read' => $read,
            'error' => $error,
            'database' => self::server(),
        ];
        $pairs = [];
        foreach ($context as $name => $value) {
            $pairs[] = $name . '=' . $value;
        }
        $line = self::MESSAGE . ' [' . implode(' ', $pairs) . ']';
        if (function_exists('do_action')) {
            do_action('silc_db_read_failed', $context);
        }
        if (function_exists('wc_get_logger')) {
            wc_get_logger()->error($line, ['source' => self::SOURCE] + $context);

            return;
        }
        error_log('silc: error: ' . $line); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
    }

    /**
     * The database's error without the statement or the values in it (the Sales Igniter rule): a syntax error's
     * "near '...'" (the statement from where the parser stopped) is masked whole; any other quoted part is kept only
     * when it is empty, a date or time, a name with an underscore or a dot (a table, a column) or the server's word for
     * a part of the statement ('field list', 'where clause'); an email anywhere becomes [email]; cut at MAX_ERROR.
     */
    public static function scrub(string $error): string
    {
        $error = trim($error);
        $error = (string) preg_replace("/\\bnear '.*'(?= at line \\d+|\\s*$)/s", "near '" . self::MASK . "'", $error);
        $error = (string) preg_replace_callback("/'([^']*)'/", static fn (array $m): string => self::keeps($m[1]) ? $m[0] : "'" . self::MASK . "'", $error);
        $error = (string) preg_replace('/[^\s\'"@]+@[^\s\'"@]+\.[A-Za-z]{2,}/', '[email]', $error);
        if (strlen($error) > self::MAX_ERROR) {
            $error = substr($error, 0, self::MAX_ERROR) . '...';
        }

        return $error;
    }

    /** Whether a quoted part of an error is a name or a date (kept), not a value (masked). */
    private static function keeps(string $quoted): bool
    {
        if ($quoted === '' || $quoted === self::MASK) {
            return true;
        }
        if (preg_match('/^[0-9][0-9 :.\-]*$/', $quoted)) {
            return true;
        }
        if (preg_match('/^[A-Za-z0-9$]*[_.][A-Za-z0-9_.$]*$/', $quoted) && preg_match('/[A-Za-z]/', $quoted)) {
            return true;
        }

        return (bool) preg_match('/^(field list|where clause|on clause|order clause|having clause|group statement|IN\/ALL\/ANY subquery|PRIMARY)$/', $quoted);
    }

    /** The database server and its version ("8.0.46", "10.11.8-MariaDB"), '' when unknown. */
    public static function server(): string
    {
        global $wpdb;
        if (! is_object($wpdb)) {
            return '';
        }
        try {
            if (method_exists($wpdb, 'db_server_info')) {
                return (string) preg_replace('/^5\.5\.5-/', '', (string) $wpdb->db_server_info());
            }

            return method_exists($wpdb, 'db_version') ? (string) $wpdb->db_version() : '';
        } catch (Throwable) {
            return '';
        }
    }

    /** Forget which failures were logged (tests). */
    public static function reset(): void
    {
        self::$logged = [];
    }
}
