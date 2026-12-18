<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai\Knowledge;

use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Plugin;

/**
 * `silc_kb_docs` (1.1.0, knowledge per website): one row per item the index knows, with a doc id of its own (citations,
 * chunks and the editor use it, so a page on another website never clashes with a post of this one).
 *
 * - kind `post`: a post of this WordPress site that is indexed (site 1, `remote_id` = `post_id`);
 * - kind `site`: an item listed on a connected WordPress site (its public API), indexed only once a website's AI
 *   picks it. Later versions add `website`, `page`, `file` and `answer`.
 *
 * Status: `listed` (known, not indexed) · `waiting` (picked, to fetch) · `ready` · `stale` (too old) · `skipped` ·
 * `held` (looks like instructions to an AI) · `gone` (deleted or no longer public on its site) · `error`.
 */
final class Docs
{
    public const POST = 'post';

    public const SITE = 'site';

    public const VERSION_OPTION = 'silc_kb_sets_v';

    public function __construct(private readonly Plugin $plugin)
    {
    }

    /** The index changed: anything cached from it is old. */
    public static function bump(): void
    {
        update_option(self::VERSION_OPTION, ((int) get_option(self::VERSION_OPTION, 0)) + 1, false);
        wp_cache_delete('silc_kb_avg_len', 'silc');
    }

    public static function version(): int
    {
        return (int) get_option(self::VERSION_OPTION, 0);
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $db = $this->plugin->db();

        return $db->row('SELECT * FROM ' . $db->table('kb_docs') . ' WHERE id = %d', $id);
    }

    public function idForPost(int $postId): ?int
    {
        $db = $this->plugin->db();
        $id = $db->var('SELECT id FROM ' . $db->table('kb_docs') . " WHERE site_id = 1 AND kind = 'post' AND remote_id = %d", $postId);

        return $id !== null ? (int) $id : null;
    }

    /**
     * Inserts or updates a doc by its (site, kind, remote id) and returns its id. A new row bumps the sets' version
     * (a type or path rule may now cover it).
     *
     * @param array<string, mixed> $data columns
     */
    public function upsert(int $siteId, string $kind, int $remoteId, array $data): int
    {
        $db = $this->plugin->db();
        $existing = $db->var('SELECT id FROM ' . $db->table('kb_docs') . ' WHERE site_id = %d AND kind = %s AND remote_id = %d', $siteId, $kind, $remoteId);
        if (isset($data['url'])) {
            $data['url_key'] = self::urlKey((string) $data['url']);
        }
        if ($existing !== null) {
            if ($data !== []) {
                $db->update('kb_docs', $data, ['id' => (int) $existing]);
            }

            return (int) $existing;
        }
        $id = $db->insertUnique('kb_docs', ['site_id' => $siteId, 'kind' => $kind, 'remote_id' => $remoteId, 'created_at' => Db::dt($this->plugin->clock()->now())] + $data + ['url' => '', 'title' => '']);
        if ($id === null) { // a parallel run inserted it first
            return (int) $db->var('SELECT id FROM ' . $db->table('kb_docs') . ' WHERE site_id = %d AND kind = %s AND remote_id = %d', $siteId, $kind, $remoteId);
        }
        self::bump();

        return $id;
    }

    /** Removes docs and their sections. @param list<int> $ids */
    public function delete(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }
        $db = $this->plugin->db();
        $db->query('DELETE FROM ' . $db->table('kb_chunks') . ' WHERE doc_id IN (' . Db::ints($ids) . ')');
        $n = $db->query('DELETE FROM ' . $db->table('kb_docs') . ' WHERE id IN (' . Db::ints($ids) . ')');
        $db->query('UPDATE ' . $db->table('kb_docs') . ' SET twin_of = NULL WHERE twin_of IN (' . Db::ints($ids) . ')');
        self::bump();
        do_action('silc_kb_changed');

        return $n;
    }

    /**
     * A web address as the key pages are matched by (the visitor's page, twins by canonical): lower-case host
     * without "www.", the path without its trailing slash, no fragment, tracking parameters dropped, the rest of the
     * query sorted. The scheme doesn't count.
     */
    public static function urlKey(string $url): string
    {
        $normal = self::normalUrl($url);

        return $normal === '' ? '' : sha1($normal);
    }

    public static function normalUrl(string $url): string
    {
        $parts = wp_parse_url(trim($url));
        if (! is_array($parts) || ! isset($parts['host'])) {
            return '';
        }
        $host = (string) preg_replace('/^www\./', '', strtolower(rtrim((string) $parts['host'], '.')));
        $port = isset($parts['port']) && ! in_array((int) $parts['port'], [80, 443], true) ? ':' . (int) $parts['port'] : '';
        $path = '/' . trim(rawurldecode((string) ($parts['path'] ?? '/')), '/');
        $query = '';
        if (isset($parts['query']) && $parts['query'] !== '') {
            parse_str((string) $parts['query'], $args);
            $args = array_filter($args, static fn ($k): bool => ! preg_match('/^(utm_[a-z]+|gclid|fbclid|msclkid|_ga|mc_[a-z]+)$/i', (string) $k), ARRAY_FILTER_USE_KEY);
            ksort($args);
            $query = $args !== [] ? '?' . http_build_query($args) : '';
        }

        return $host . $port . ($path === '/' ? '/' : $path) . $query;
    }

    /** The path of an address ("/docs/ai-agent/"), with a trailing slash, for path rules. */
    public static function path(string $url): string
    {
        $path = (string) wp_parse_url($url, PHP_URL_PATH);

        return '/' . ltrim(trailingslashit($path === '' ? '/' : $path), '/');
    }
}
