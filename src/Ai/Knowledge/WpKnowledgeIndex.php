<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai\Knowledge;

use SalesIgniter\LiveChat\Data\Db;
use Silc\Vendor\SalesIgniter\ConversationCore\Knowledge\Vectors;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\ScopedKnowledgeIndex;
use Silc\Vendor\SalesIgniter\ConversationCore\Sources\Safety;

/**
 * The core's knowledge index (conversation-core 0.4 `ScopedKnowledgeIndex`) over `silc_kb_chunks` (1.2.0): MySQL
 * FULLTEXT for the keyword and word-start searches, the vectors as BLOBs next to the text with their sign bits
 * (`embed_bits`, schema 12) for the retriever's prefilter. The core's `HybridRetriever` and `Indexer` run on it, so
 * the search is the core's, measured in its eval and the plugin's.
 *
 * Doc ids are `silc_kb_docs` ids. A section row also carries the doc's WordPress post id (this site's posts) and its
 * website, read from the doc row when sections are written; a doc the plugin never registered (the core's contract
 * tests) gets a plain doc row so every indexed doc can be found by its address.
 *
 * Policy pages (a question about a policy reads them first): this site's privacy policy page and WooCommerce's terms
 * page, pages titled like a policy on any website, and docs of the type "policy".
 */
final class WpKnowledgeIndex implements ScopedKnowledgeIndex
{
    /** The reasons the core gives, as the short codes the editor and 1.1.0 use (`excluded_reason` is 20 characters). */
    public static function reasonCode(?string $reason): ?string
    {
        if ($reason === null || $reason === '') {
            return null;
        }

        return match (true) {
            $reason === Safety::HELD_REASON, $reason === 'held' => 'held',
            $reason === Safety::OFF_REASON => 'off',
            str_starts_with($reason, 'Not updated'), $reason === 'stale' => 'stale',
            default => mb_substr($reason, 0, 20),
        };
    }

    public function __construct(private readonly Db $db)
    {
    }

    private function chunks(): string
    {
        return $this->db->table('kb_chunks');
    }

    /** @param list<int>|null $docIds */
    private static function only(?array $docIds, string $column = 'doc_id'): string
    {
        if ($docIds === null) {
            return '';
        }

        return $docIds === [] ? ' AND 0 = 1' : " AND $column IN (" . Db::ints($docIds) . ')';
    }

    // ---- searching ---------------------------------------------------------------------------------------------------

    public function keyword(string $query, int $limit): array
    {
        return $this->keywordIn($query, $limit, null);
    }

    public function keywordIn(string $query, int $limit, ?array $docIds): array
    {
        if (trim($query) === '' || $docIds === []) {
            return [];
        }
        $table = $this->chunks();
        $rows = $this->db->rows(
            "SELECT id, doc_id, post_type, product, CHAR_LENGTH(text) AS len, MATCH(title, heading, text) AGAINST (%s IN NATURAL LANGUAGE MODE) AS score
               FROM $table WHERE excluded = 0 AND MATCH(title, heading, text) AGAINST (%s IN NATURAL LANGUAGE MODE)" . self::only($docIds) . '
              ORDER BY score DESC LIMIT %d',
            $query,
            $query,
            max(1, $limit)
        );

        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'doc_id' => (int) $r['doc_id'],
            'doc_type' => (string) $r['post_type'],
            'product' => (string) ($r['product'] ?? ''),
            'len' => (int) $r['len'],
            'score' => (float) $r['score'],
        ], $rows);
    }

    public function prefix(array $words, int $limit): array
    {
        return $this->prefixIn($words, $limit, null);
    }

    /**
     * Words as prefixes in BOOLEAN MODE ("+depo*"); when that finds nothing (the FULLTEXT cache has not taken prefixes
     * of fresh rows yet, or a word is shorter than MySQL's minimum), the whole words in natural language mode.
     */
    public function prefixIn(array $words, int $limit, ?array $docIds): array
    {
        $words = array_values(array_filter(array_map(static fn (string $w): string => trim((string) preg_replace('/[+\-<>()~*"@]+/u', '', $w), "'-."), $words), static fn (string $w): bool => $w !== ''));
        if ($words === [] || $docIds === []) {
            return [];
        }
        $table = $this->chunks();
        $only = self::only($docIds);
        $boolean = implode(' ', array_map(static fn (string $w): string => '+' . $w . '*', array_slice($words, 0, 8)));
        $sql = "SELECT id, doc_id, post_type, url, anchor, title, heading, text, MATCH(title, heading, text) AGAINST (%s IN %s) AS score
                  FROM $table WHERE excluded = 0 AND MATCH(title, heading, text) AGAINST (%s IN %s)$only ORDER BY score DESC LIMIT %d";
        $rows = $this->db->rows(str_replace('IN %s', 'IN BOOLEAN MODE', str_replace('AGAINST (%s IN %s)', 'AGAINST (%s IN BOOLEAN MODE)', $sql)), $boolean, $boolean, max(1, $limit));
        if ($rows === []) {
            $plain = implode(' ', $words);
            $rows = $this->db->rows(str_replace('AGAINST (%s IN %s)', 'AGAINST (%s IN NATURAL LANGUAGE MODE)', $sql), $plain, $plain, max(1, $limit));
        }

        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'doc_id' => (int) $r['doc_id'],
            'doc_type' => (string) $r['post_type'],
            'url' => (string) $r['url'],
            'anchor' => (string) ($r['anchor'] ?? ''),
            'title' => (string) $r['title'],
            'heading' => (string) ($r['heading'] ?? ''),
            'text' => (string) $r['text'],
            'score' => (float) $r['score'],
        ], $rows);
    }

    public function vectors(string $model, int $afterId, int $limit): array
    {
        $table = $this->chunks();

        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'doc_id' => (int) $r['doc_id'],
            'doc_type' => (string) $r['post_type'],
            'product' => (string) ($r['product'] ?? ''),
            'embedding' => (string) $r['embedding'],
        ], $this->db->rows("SELECT id, doc_id, post_type, product, embedding FROM $table WHERE excluded = 0 AND embed_model = %s AND id > %d ORDER BY id LIMIT %d", $model, $afterId, max(1, $limit)));
    }

    /** Rows without stored bits (written before schema 12, until `KnowledgeMigration::fillBits` caught up) get them from the vector. */
    public function bitsIn(string $model, int $afterId, int $limit, ?array $docIds): array
    {
        if ($docIds === []) {
            return [];
        }
        $table = $this->chunks();
        $rows = $this->db->rows(
            "SELECT id, doc_id, embed_bits, IF(embed_bits IS NULL, embedding, NULL) AS embedding FROM $table
              WHERE excluded = 0 AND embed_model = %s AND id > %d" . self::only($docIds) . ' ORDER BY id LIMIT %d',
            $model,
            $afterId,
            max(1, $limit)
        );

        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'doc_id' => (int) $r['doc_id'],
            'bits' => $r['embed_bits'] !== null ? (string) $r['embed_bits'] : Vectors::bits((string) $r['embedding']),
        ], $rows);
    }

    public function vectorsById(string $model, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $table = $this->chunks();

        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'doc_id' => (int) $r['doc_id'],
            'doc_type' => (string) $r['post_type'],
            'product' => (string) ($r['product'] ?? ''),
            'embedding' => (string) $r['embedding'],
        ], $this->db->rows("SELECT id, doc_id, post_type, product, embedding FROM $table WHERE excluded = 0 AND embed_model = %s AND id IN (" . Db::ints($ids) . ')', $model));
    }

    public function averageLength(): float
    {
        $cached = wp_cache_get('silc_kb_avg_len', 'silc');
        if (is_numeric($cached)) {
            return max(1.0, (float) $cached);
        }
        $avg = (float) $this->db->var('SELECT AVG(CHAR_LENGTH(text)) FROM ' . $this->chunks() . ' WHERE excluded = 0');
        wp_cache_set('silc_kb_avg_len', $avg, 'silc', HOUR_IN_SECONDS);

        return max(1.0, $avg);
    }

    public function docSections(int $docId): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'section' => (int) $r['section'],
            'heading' => (string) ($r['heading'] ?? ''),
            'text' => (string) $r['text'],
        ], $this->db->rows('SELECT id, section, heading, text FROM ' . $this->chunks() . ' WHERE doc_id = %d AND excluded = 0 ORDER BY section', $docId));
    }

    public function policySections(): array
    {
        return $this->policySectionsIn(null);
    }

    public function policySectionsIn(?array $docIds): array
    {
        if ($docIds === []) {
            return [];
        }
        $words = Retriever::POLICY_TITLE_WORDS;
        $ids = Db::ints(Retriever::policyPageIds() ?: [0]);
        $likes = implode(' OR ', array_fill(0, count($words), 'title LIKE %s'));
        $rows = $this->db->rows(
            'SELECT id, doc_id, post_id, site_id, post_type, title, heading, text FROM ' . $this->chunks() . " WHERE excluded = 0 AND (post_type = 'policy' OR (post_type = 'page' AND ((site_id = 1 AND post_id IN ($ids)) OR $likes)))" . self::only($docIds),
            ...array_map(static fn (string $w): string => '%' . $w . '%', $words)
        );
        $out = [];
        foreach ($rows as $r) {
            if ($r['post_type'] !== 'policy' && ! Retriever::isPolicyPage((int) $r['site_id'] === 1 ? (int) $r['post_id'] : 0, (string) $r['post_type'], (string) $r['title'])) {
                continue;
            }
            $out[] = ['id' => (int) $r['id'], 'doc_id' => (int) $r['doc_id'], 'title' => (string) $r['title'], 'heading' => (string) ($r['heading'] ?? ''), 'text' => (string) $r['text']];
        }

        return $out;
    }

    public function fetch(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'doc_id' => (int) $r['doc_id'],
            'section' => (int) $r['section'],
            'doc_type' => (string) $r['post_type'],
            'url' => (string) $r['url'],
            'title' => (string) $r['title'],
            'heading' => (string) ($r['heading'] ?? ''),
            'product' => (string) ($r['product'] ?? ''),
            'text' => (string) $r['text'],
            'modified' => $r['post_modified'] !== null ? (string) $r['post_modified'] : null,
            'post_id' => (int) $r['post_id'],
            'site_id' => (int) $r['site_id'],
        ], $this->db->rows('SELECT id, doc_id, post_id, site_id, section, post_type, url, title, heading, product, text, post_modified FROM ' . $this->chunks() . ' WHERE id IN (' . Db::ints($ids) . ')'));
    }

    public function count(): int
    {
        return (int) $this->db->var('SELECT COUNT(*) FROM ' . $this->chunks() . ' WHERE excluded = 0');
    }

    public function docAt(string $urlKey, ?array $docIds): ?int
    {
        if ($urlKey === '' || $docIds === []) {
            return null;
        }
        $id = $this->db->var('SELECT id FROM ' . $this->db->table('kb_docs') . " WHERE url_key = %s AND status IN ('ready', 'stale', 'held')" . self::only($docIds, 'id') . ' ORDER BY id LIMIT 1', $urlKey);

        return $id !== null ? (int) $id : null;
    }

    // ---- writing -----------------------------------------------------------------------------------------------------

    public function embeddingsOf(int $docId, string $model): array
    {
        $out = [];
        foreach ($this->db->rows('SELECT content_hash, embedding FROM ' . $this->chunks() . ' WHERE doc_id = %d AND embed_model = %s AND embedding IS NOT NULL', $docId, $model) as $r) {
            $out[(string) $r['content_hash']] = (string) $r['embedding'];
        }

        return $out;
    }

    public function replaceDoc(int $docId, array $rows): void
    {
        $doc = $this->db->row('SELECT kind, remote_id, site_id FROM ' . $this->db->table('kb_docs') . ' WHERE id = %d', $docId);
        if ($doc === null) {
            $first = $rows[0] ?? null;
            $url = $first !== null ? (string) (strtok($first['url'], '#') ?: $first['url']) : '';
            $this->db->insertUnique('kb_docs', [
                'id' => $docId,
                'site_id' => 1,
                'kind' => 'index',
                'remote_id' => $docId,
                'post_type' => $first !== null ? mb_substr($first['doc_type'], 0, 40) : '',
                'url' => $url,
                'url_key' => Docs::urlKey($url),
                'title' => $first !== null ? $first['title'] : '',
                'status' => 'ready',
                'created_at' => Db::dt(new \DateTimeImmutable('now', new \DateTimeZone('UTC'))),
            ]);
            $doc = ['kind' => 'index', 'remote_id' => $docId, 'site_id' => 1];
        }
        $postId = $doc['kind'] === Docs::POST ? (int) $doc['remote_id'] : 0;
        $siteId = (int) $doc['site_id'];
        $now = Db::dt(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        $table = $this->chunks();
        $insert = [];
        foreach ($rows as $row) {
            $reason = self::reasonCode($row['excluded_reason'] ?? null);
            $embedding = $row['embedding'] ?? null;
            $insert[] = [
                'post_id' => $postId,
                'doc_id' => $docId,
                'site_id' => $siteId,
                'section' => (int) $row['section'],
                'post_type' => mb_substr((string) $row['doc_type'], 0, 20),
                'url' => (string) $row['url'],
                'anchor' => ($row['anchor'] ?? '') !== '' ? mb_substr((string) $row['anchor'], 0, 191) : null,
                'title' => (string) $row['title'],
                'heading' => ($row['heading'] ?? '') !== '' ? (string) $row['heading'] : null,
                'product' => ($row['product'] ?? '') !== '' ? mb_substr((string) $row['product'], 0, 64) : null,
                'text' => (string) $row['text'],
                'embedding' => $embedding,
                'embed_model' => $embedding !== null ? ($row['embed_model'] ?? null) : null,
                'embed_bits' => $embedding !== null ? Vectors::bits($embedding) : null,
                'content_hash' => (string) $row['content_hash'],
                'post_modified' => $row['modified'] ?? null,
                'indexed_at' => $now,
                'excluded' => $reason !== null ? 1 : 0,
                'excluded_reason' => $reason,
            ];
        }
        $db = $this->db;
        $db->transaction(static function () use ($db, $table, $docId, $postId, $siteId, $insert): void {
            $db->query("DELETE FROM $table WHERE doc_id = %d", $docId);
            if ($siteId === 1 && $postId > 0) {
                $db->query("DELETE FROM $table WHERE post_id = %d AND doc_id = 0", $postId); // left by a rollback to 1.0.2
            }
            foreach ($insert as $row) {
                $db->insert('kb_chunks', $row);
            }
        });
        wp_cache_delete('silc_kb_avg_len', 'silc');
        do_action('silc_kb_changed');
    }

    public function removeDoc(int $docId): int
    {
        $n = $this->db->query('DELETE FROM ' . $this->chunks() . ' WHERE doc_id = %d', $docId);
        if ($n > 0) {
            wp_cache_delete('silc_kb_avg_len', 'silc');
            do_action('silc_kb_changed');
        }

        return $n;
    }

    public function missingEmbeddings(string $model, int $limit): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'title' => (string) $r['title'],
            'heading' => (string) ($r['heading'] ?? ''),
            'text' => (string) $r['text'],
        ], $this->db->rows('SELECT id, title, heading, text FROM ' . $this->chunks() . ' WHERE embedding IS NULL OR embed_model <> %s ORDER BY id LIMIT %d', $model, max(1, $limit)));
    }

    public function storeEmbedding(int $id, string $model, string $vector): void
    {
        $this->db->update('kb_chunks', ['embedding' => $vector, 'embed_model' => $model, 'embed_bits' => Vectors::bits($vector)], ['id' => $id]);
    }
}
