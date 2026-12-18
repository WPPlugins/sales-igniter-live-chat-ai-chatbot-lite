<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Data;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use RuntimeException;
use Throwable;
use WeakMap;
use wpdb;

/**
 * A thin layer over one `wpdb` connection: table names, UTC datetimes, JSON columns, queries that throw instead of
 * printing errors, and transactions that nest.
 *
 * Transactions: the outermost `transaction()` issues START TRANSACTION … COMMIT; nested calls join it. When the
 * connection already runs inside someone else's transaction (autocommit is off, as in the WordPress test suite), a
 * START TRANSACTION would silently commit that outer work, so a SAVEPOINT is used instead.
 */
final class Db
{
    /** @var WeakMap<wpdb, self>|null */
    private static ?WeakMap $instances = null;

    private int $depth = 0;

    public function __construct(public readonly wpdb $wpdb)
    {
    }

    /** The one Db for a connection (the transaction depth belongs to the connection). */
    public static function for(?wpdb $connection = null): self
    {
        if ($connection === null) {
            global $wpdb;
            $connection = $wpdb;
        }
        self::$instances ??= new WeakMap();

        return self::$instances[$connection] ??= new self($connection);
    }

    public function table(string $name): string
    {
        return $this->wpdb->prefix . 'silc_' . $name;
    }

    // ---- values ----------------------------------------------------------------------------------------------------

    public static function dt(?DateTimeInterface $at): ?string
    {
        return $at === null ? null : DateTimeImmutable::createFromInterface($at)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    public static function date(mixed $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '' || $value === '0000-00-00 00:00:00') {
            return null;
        }

        return new DateTimeImmutable((string) $value, new DateTimeZone('UTC'));
    }

    /** @param array<array-key, mixed> $value */
    public static function json(array $value): string
    {
        return (string) wp_json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    /** @return array<array-key, mixed> */
    public static function fromJson(mixed $value): array
    {
        if (! is_string($value) || $value === '') {
            return [];
        }
        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    public static function intOrNull(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    // ---- queries ---------------------------------------------------------------------------------------------------

    /** Runs a statement; returns the affected rows. Throws on a database error. */
    public function query(string $sql, mixed ...$args): int
    {
        $result = $this->run(fn () => $this->wpdb->query($this->prepare($sql, $args))); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- prepared by prepare() below

        return (int) $result;
    }

    /** @return array<string, mixed>|null */
    public function row(string $sql, mixed ...$args): ?array
    {
        /** @var array<string, mixed>|null $row */
        $row = $this->run(fn () => $this->wpdb->get_row($this->prepare($sql, $args), ARRAY_A)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- prepared by prepare() below

        return $row;
    }

    /** @return list<array<string, mixed>> */
    public function rows(string $sql, mixed ...$args): array
    {
        /** @var list<array<string, mixed>>|null $rows */
        $rows = $this->run(fn () => $this->wpdb->get_results($this->prepare($sql, $args), ARRAY_A)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- prepared by prepare() below

        return $rows ?? [];
    }

    public function var(string $sql, mixed ...$args): ?string
    {
        $value = $this->run(fn () => $this->wpdb->get_var($this->prepare($sql, $args))); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- prepared by prepare() below

        return $value === null ? null : (string) $value;
    }

    /** @return list<string> */
    public function col(string $sql, mixed ...$args): array
    {
        /** @var list<string> $col */
        $col = $this->run(fn () => $this->wpdb->get_col($this->prepare($sql, $args))); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- prepared by prepare() below

        return $col;
    }

    /** Inserts a row (null values become NULL) and returns its id. */
    public function insert(string $table, array $data): int
    {
        $this->run(fn () => $this->wpdb->insert($this->table($table), $data, $this->formats($data)));

        return (int) $this->wpdb->insert_id;
    }

    /**
     * Inserts a row and returns null instead of throwing when a unique key refuses it.
     *
     * @param array<string, mixed> $data
     */
    public function insertUnique(string $table, array $data): ?int
    {
        try {
            return $this->insert($table, $data);
        } catch (DbError $e) {
            if (str_contains($e->getMessage(), 'Duplicate entry')) {
                return null;
            }
            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $where
     */
    public function update(string $table, array $data, array $where): int
    {
        return (int) $this->run(fn () => $this->wpdb->update($this->table($table), $data, $where, $this->formats($data), $this->formats($where)));
    }

    /** @param array<string, mixed> $where */
    public function delete(string $table, array $where): int
    {
        return (int) $this->run(fn () => $this->wpdb->delete($this->table($table), $where, $this->formats($where)));
    }

    /** `IN (…)` placeholders for a list of ints. */
    public static function ints(array $values): string
    {
        $values = array_map('intval', $values);

        return $values === [] ? 'NULL' : implode(',', $values);
    }

    // ---- transactions ----------------------------------------------------------------------------------------------

    public function inTransaction(): bool
    {
        return $this->depth > 0;
    }

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public function transaction(callable $fn): mixed
    {
        if ($this->depth > 0) {
            $this->depth++;
            try {
                return $fn();
            } finally {
                $this->depth--;
            }
        }
        $savepoint = $this->insideOuterTransaction();
        $this->query($savepoint ? 'SAVEPOINT silc_tx' : 'START TRANSACTION');
        $this->depth = 1;
        try {
            $result = $fn();
            $this->query($savepoint ? 'RELEASE SAVEPOINT silc_tx' : 'COMMIT');

            return $result;
        } catch (Throwable $e) {
            try {
                $this->query($savepoint ? 'ROLLBACK TO SAVEPOINT silc_tx' : 'ROLLBACK');
            } catch (Throwable) {
                // the original error matters more
            }
            throw $e;
        } finally {
            $this->depth = 0;
        }
    }

    /** True when the connection runs with autocommit off, i.e. inside a transaction someone else opened. */
    private function insideOuterTransaction(): bool
    {
        $forced = apply_filters('silc_db_outer_transaction', null, $this->wpdb);
        if (is_bool($forced)) {
            return $forced;
        }

        return $this->var('SELECT @@autocommit') === '0';
    }

    // ---- internals -------------------------------------------------------------------------------------------------

    /** @param list<mixed> $args */
    private function prepare(string $sql, array $args): string
    {
        if ($args === []) {
            return $sql;
        }

        return (string) $this->wpdb->prepare($sql, ...$args); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- every query of the plugin comes through here, with its placeholders
    }

    /**
     * @param array<string, mixed> $data
     * @return list<string>
     */
    private function formats(array $data): array
    {
        $formats = [];
        foreach ($data as $value) {
            $formats[] = is_int($value) || is_bool($value) ? '%d' : (is_float($value) ? '%f' : '%s');
        }

        return $formats;
    }

    /**
     * Runs a wpdb call with error output suppressed and turns a database error into an exception.
     *
     * @template T
     * @param callable(): T $call
     * @return T
     */
    private function run(callable $call): mixed
    {
        $suppress = $this->wpdb->suppress_errors(true);
        $this->wpdb->last_error = '';
        try {
            $result = $call();
        } finally {
            $this->wpdb->suppress_errors($suppress);
        }
        if ($this->wpdb->last_error !== '') {
            throw new DbError($this->wpdb->last_error); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- never printed as HTML
        }
        if ($result === false) {
            throw new DbError('The database refused the query.');
        }

        return $result;
    }
}
