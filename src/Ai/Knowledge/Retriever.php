<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai\Knowledge;

use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Plugin;
use SalesIgniter\LiveChat\Website;
use Silc\Vendor\SalesIgniter\ConversationCore\Knowledge\HybridRetriever;
use Silc\Vendor\SalesIgniter\ConversationCore\Knowledge\Ranking;
use Silc\Vendor\SalesIgniter\ConversationCore\Knowledge\SearchScope;
use Silc\Vendor\SalesIgniter\ConversationCore\Sources\Source;
use Silc\Vendor\SalesIgniter\ConversationCore\Sources\Trust;

/**
 * The AI's search (PLAN §8.2), since 1.2.0 the core's (conversation-core 0.4 `HybridRetriever` over
 * `WpKnowledgeIndex`, measured in both evals):
 * - keywords: MySQL FULLTEXT (natural language mode), length-normalised, top 50;
 * - meaning: the query's embedding against the stored vectors (their sign bits first, the exact cosine for the
 *   closest 300), top 50, when embeddings are on;
 * - both weighted for the product of the visitor's page (×1.35 same product, ×0.8 another product's docs), ×1.1 for
 *   help docs and ×1.5 for sections of the page itself, merged by reciprocal rank fusion (k = 60);
 * - the top 8 sections, at most 2 per doc, never excluded ones (stale, switched off or held);
 * - a price question asked on a page with prices gets that page's price cards (up to 5) or its two best price
 *   sections; a question about a policy gets the best two sections of the site's policy pages first.
 *
 * A search is limited to one website's set (`Sets::docIds`) and weighs each doc by its trust (1.2.0, the sources
 * plan): Answers ×1.4, whole websites ×1.0, single pages from other websites ×0.7, and the
 * visitor's own website's sections ×1.2. Of two twin sections only the visitor's copy is passed. The visitor's page is
 * found by its address among the set's docs (any website) and its opening is always passed. With `kb.confidence` on,
 * a search that finds nothing close to the question passes nothing, so the AI says it doesn't know and offers a
 * person. Rows carry `trust` and `read` (the prompt's source labels, safety layer 4).
 *
 * Result rows: doc_id (`silc_kb_docs` id), section, title, heading, url, text, product, modified, trust, read, plus
 * post_id (this site's post, 0 for anything else), site_id and post_type (the core's doc_type).
 */
final class Retriever
{
    public const TOP = HybridRetriever::TOP;

    public const PER_POST = HybridRetriever::PER_DOC;

    public const POOL = HybridRetriever::POOL;

    public const PAGE_CARDS = HybridRetriever::PAGE_CARDS;

    /** Sections from the visitor's own website. */
    public const OWN_SITE = Trust::OWN_SITE;

    public const POLICY_SECTIONS = HybridRetriever::POLICY_SECTIONS;

    /** Title words that make a page a policy page (checked again by isPolicyPage). */
    public const POLICY_TITLE_WORDS = ['terms', 'condition', 'polic', 'privacy', 'legal', 'disclaimer', 'eula', 'warrant', 'guarantee'];

    private readonly WpKnowledgeIndex $index;

    public function __construct(private readonly Plugin $plugin, private readonly Products $products, private readonly Embeddings $embeddings, ?WpKnowledgeIndex $index = null)
    {
        $this->index = $index ?? new WpKnowledgeIndex($plugin->db());
    }

    public function index(): WpKnowledgeIndex
    {
        return $this->index;
    }

    /**
     * @param list<int>|null $docs only these docs' sections (the website's set); null: every doc in the index
     * @param int|null $siteId the visitor's website: its sections first (×1.2), its copy of a twin; this site's
     *                         products only for this site (another website's pages are not this site's products)
     * @param bool|null $confidence pass nothing when nothing matches well (null: the `kb.confidence` setting)
     * @param array{product: string, from: string, owned?: list<string>}|null $focus the chat's product
     *        (`ProductFocus::decide`): a decided one is the only product whose docs the search reads (docs of no
     *        product stay), a likely one only weighs its docs first; null or no product: the page's product as before
     * @return array{rows: list<array<string, mixed>>, product: string, keyword: int, semantic: int, confident: bool, best: float}
     */
    public function search(string $query, ?string $pageUrl = null, int $top = self::TOP, ?int $conversationId = null, ?array $docs = null, ?int $siteId = null, ?bool $confidence = null, ?array $focus = null): array
    {
        $product = $siteId === null || $siteId === Website::HOME ? $this->products->ofUrl($pageUrl) : '';
        if ($focus !== null && (string) ($focus['product'] ?? '') !== '') {
            $product = (string) $focus['product'];
            if (ProductFocus::only($focus)) {
                $docs = (new ProductFocus($this->plugin, $this->products))->docsFor($product, $docs);
            }
        }
        if (self::clean($query) === '' || $docs === []) {
            return ['rows' => [], 'product' => $product, 'keyword' => 0, 'semantic' => 0, 'confident' => false, 'best' => 0.0];
        }
        $scope = $this->scope($docs, $siteId, $pageUrl, $confidence ?? $this->plugin->settings()->bool('kb.confidence'));
        $pageDoc = $this->pageDoc($pageUrl, $docs, $siteId);
        $core = new HybridRetriever($this->index, $this->embeddings->core($conversationId));
        $r = $core->search($query, $pageDoc > 0 ? $pageDoc : null, $product, $top, $scope);

        return ['rows' => $this->withPlace($r['rows']), 'product' => $product, 'keyword' => $r['keyword'], 'semantic' => $r['semantic'], 'confident' => $r['confident'], 'best' => $r['best']];
    }

    /**
     * Two searches' sections taking turns, the first list leading: each section once, at most `PER_POST` per doc,
     * `$top` in all (a short follow-up searched with the question before and on its own, `Agent::followUp`).
     *
     * @param list<array<string, mixed>> $first
     * @param list<array<string, mixed>> $second
     * @return list<array<string, mixed>>
     */
    public static function merge(array $first, array $second, int $top = self::TOP): array
    {
        $out = [];
        $seen = [];
        $perDoc = [];
        $turns = max(count($first), count($second));
        for ($i = 0; $i < $turns && count($out) < $top; $i++) {
            foreach ([$first[$i] ?? null, $second[$i] ?? null] as $row) {
                if ($row === null || count($out) >= $top) {
                    continue;
                }
                $doc = (int) $row['doc_id'];
                $key = $doc . ':' . (string) ($row['section'] ?? '');
                if (isset($seen[$key]) || ($perDoc[$doc] ?? 0) >= self::PER_POST) {
                    continue;
                }
                $seen[$key] = true;
                $perDoc[$doc] = ($perDoc[$doc] ?? 0) + 1;
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * What one search may use: the set's docs with their trust, website and read date. Answers and added websites
     * count as no website of ours (site 0), so the ×1.2 of the visitor's website is for its own content only.
     *
     * @param list<int>|null $docs
     */
    public function scope(?array $docs, ?int $siteId, ?string $pageUrl = null, bool $confidence = false): SearchScope
    {
        $meta = null;
        if ($docs !== null) {
            $meta = [];
            foreach ($this->docMeta($docs) as $id => $d) {
                $meta[$id] = self::trustOf($d, $siteId);
            }
        }

        return new SearchScope($meta, $siteId, (array) apply_filters('silc_kb_twins', []), $pageUrl, $confidence);
    }

    /**
     * @param array{kind: string, site: int, source: string, read: ?string} $d
     * @return array{trust: string, site: int, read: ?string}
     */
    public static function trustOf(array $d, ?int $visitorSite): array
    {
        if ($d['kind'] === 'answer') {
            return ['trust' => Trust::ANSWER, 'site' => 0, 'read' => null];
        }
        if ($d['source'] === Source::PAGE) {
            return ['trust' => Trust::PAGE, 'site' => 0, 'read' => $d['read']];
        }
        if ($d['source'] === Source::WEBSITE) {
            return ['trust' => Trust::SITE, 'site' => 0, 'read' => $d['read']];
        }
        $own = $visitorSite === null || $d['site'] === $visitorSite;

        return ['trust' => $own ? Trust::OWN : Trust::SITE, 'site' => $d['site'], 'read' => $own || $d['kind'] !== Docs::SITE ? null : $d['read']];
    }

    /**
     * Kind, website, source kind and read date of some docs (one query, cached for the request).
     *
     * @param list<int> $ids
     * @return array<int, array{kind: string, site: int, source: string, read: ?string}>
     */
    public function docMeta(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $key = 'silc_kb_meta_' . Docs::version() . '_' . md5(implode(',', $ids));
        $cached = wp_cache_get($key, 'silc');
        if (is_array($cached)) {
            return $cached;
        }
        $db = $this->plugin->db();
        $out = [];
        $rows = [];
        foreach (array_chunk($ids, 2000) as $chunk) {
            array_push($rows, ...$db->rows('SELECT id, kind, site_id, fetched_at, source_id FROM ' . $db->table('kb_docs') . ' WHERE id IN (' . Db::ints($chunk) . ')'));
        }
        $sources = array_values(array_unique(array_filter(array_map(static fn (array $r): int => (int) $r['source_id'], $rows))));
        // the kind of each source a doc came from (a module may add sources)
        $kinds = $sources !== [] ? (array) apply_filters('silc_kb_source_kinds', [], $sources) : [];
        foreach ($rows as $r) {
            $out[(int) $r['id']] = ['kind' => (string) $r['kind'], 'site' => (int) $r['site_id'], 'source' => (string) ($kinds[(int) $r['source_id']] ?? ''), 'read' => $r['fetched_at'] !== null ? (string) $r['fetched_at'] : null];
        }
        wp_cache_set($key, $out, 'silc', 60);

        return $out;
    }

    /**
     * Rows of the core with this site's post id, the website and the post type (1.1.0's row keys).
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function withPlace(array $rows): array
    {
        $ids = array_values(array_unique(array_map(static fn (array $r): int => (int) $r['doc_id'], $rows)));
        $place = [];
        if ($ids !== []) {
            $db = $this->plugin->db();
            foreach ($db->rows('SELECT id, kind, remote_id, site_id FROM ' . $db->table('kb_docs') . ' WHERE id IN (' . Db::ints($ids) . ')') as $d) {
                $place[(int) $d['id']] = ['post_id' => $d['kind'] === Docs::POST ? (int) $d['remote_id'] : 0, 'site_id' => (int) $d['site_id']];
            }
        }

        return array_map(static fn (array $r): array => $r + ($place[(int) $r['doc_id']] ?? ['post_id' => 0, 'site_id' => Website::HOME]) + ['post_type' => (string) ($r['doc_type'] ?? '')], $rows);
    }

    /**
     * The doc of the page the visitor is reading (0 when none is indexed): by its address among the docs this search
     * may use, else (this site) the post WordPress resolves it to.
     *
     * @param list<int>|null $docs
     */
    public function pageDoc(?string $pageUrl, ?array $docs = null, ?int $siteId = null): int
    {
        if ($pageUrl === null || $pageUrl === '' || $docs === []) {
            return 0;
        }
        $id = $this->index->docAt(Docs::urlKey($pageUrl), $docs);
        if ($id !== null) {
            return $id;
        }
        if ($siteId !== null && $siteId !== Website::HOME) {
            return 0; // another website's page: only by its address
        }
        $post = url_to_postid($pageUrl);
        if ($post <= 0) {
            return 0;
        }
        $doc = (new Docs($this->plugin))->idForPost($post);

        return $doc !== null && ($docs === null || in_array($doc, $docs, true)) ? $doc : 0;
    }

    /** A question about the site's rules: a refund or returns policy, the terms, privacy, a warranty. */
    public static function aboutPolicy(string $query): bool
    {
        return Ranking::aboutPolicy($query);
    }

    /** A policy page: the privacy policy page, WooCommerce's terms page, or a page titled like one. */
    public static function isPolicyPage(int $postId, string $postType, string $title): bool
    {
        if ($postType !== 'page') {
            return false;
        }

        return in_array($postId, self::policyPageIds(), true)
            || preg_match('/\b(terms|conditions|polic(y|ies)|privacy|legal|disclaimer|eula|warranty|guarantee)\b/iu', $title) === 1;
    }

    /** @return list<int> the privacy policy page and WooCommerce's terms page */
    public static function policyPageIds(): array
    {
        return array_values(array_filter([(int) get_option('wp_page_for_privacy_policy'), (int) get_option('woocommerce_terms_page_id')]));
    }

    public static function aboutPrice(string $query): bool
    {
        return Ranking::aboutPrice($query);
    }

    /**
     * @param array<int, array{section: int, text: string}> $cards price card sections by chunk id
     * @return list<int>
     */
    public static function priceCards(array $cards, string $query): array
    {
        return Ranking::priceCards($cards, $query);
    }

    /** BM25's length normalisation (b = 0.75): a section twice the average length needs ~1.7× the raw relevance. */
    public static function normalised(float $score, int $length, float $average): float
    {
        return Ranking::normalised($score, $length, $average);
    }

    public static function weight(string $chunkProduct, string $postType, string $pageProduct): float
    {
        return Ranking::weight($chunkProduct, $postType, $pageProduct);
    }

    /**
     * The operator's `?` docs search in the reply box (QA LC-QA-13): words as prefixes ("depo" finds deposits), keyword
     * search only (no embedding call, so no cost and no wait), the best section of each page, one of two twins (the
     * chat's own copy first). Falls back to WordPress's own search while the set has nothing indexed.
     *
     * @param list<int>|null $docs only these docs (a website's set); null: every doc in the index
     * @param int|null $siteId the chat's website: its pages first (×1.2), Answers ×1.4, other sites' pages ×0.7
     * @return list<array{title: string, heading: string, url: string, snippet: string, type: string, site: int}>
     */
    public function docs(string $query, int $top = 8, ?array $docs = null, ?int $siteId = null): array
    {
        if ($docs === []) {
            return [];
        }
        $words = array_values(array_filter(
            preg_split('/\s+/u', mb_strtolower(self::clean($query))) ?: [],
            static fn (string $w): bool => mb_strlen(trim($w, "'-.")) >= 2
        ));
        if ($words === []) {
            return [];
        }
        $db = $this->plugin->db();
        $only = $docs !== null ? ' AND doc_id IN (' . Db::ints($docs) . ')' : '';
        if ((int) $db->var('SELECT COUNT(*) FROM ' . $db->table('kb_chunks') . ' WHERE excluded = 0' . $only) > 0) {
            $scope = $this->scope($docs, $siteId);
            $found = (new HybridRetriever($this->index))->docs($query, $top * 2, $scope);
            $ids = array_values(array_unique(array_map(static fn (array $r): int => $r['doc_id'], $found)));
            $twins = [];
            $siteOf = [];
            if ($ids !== []) {
                foreach ($db->rows('SELECT id, site_id, twin_of FROM ' . $db->table('kb_docs') . ' WHERE id IN (' . Db::ints($ids) . ')') as $t) {
                    $siteOf[(int) $t['id']] = (int) $t['site_id'];
                    if ($t['twin_of'] !== null) {
                        $twins[(int) $t['id']] = (int) $t['twin_of'];
                    }
                }
            }
            $out = [];
            $seen = [];
            foreach ($found as $r) {
                $doc = $r['doc_id'];
                if (isset($twins[$doc]) && isset($seen[$twins[$doc]])) {
                    continue; // one of two twins (the better-ranked: the chat's own copy first)
                }
                $seen[$doc] = true;
                $out[] = ['title' => $r['title'], 'heading' => $r['heading'], 'url' => $r['url'], 'snippet' => $r['snippet'], 'type' => $r['type'], 'site' => $siteOf[$doc] ?? Website::HOME];
                if (count($out) >= $top) {
                    break;
                }
            }

            return $out;
        }
        $types = array_values(array_intersect(['docs', 'page', 'post', 'product', 'download'], get_post_types(['public' => true])));
        $found = new \WP_Query(['s' => implode(' ', $words), 'post_type' => $types, 'post_status' => 'publish', 'posts_per_page' => $top, 'no_found_rows' => true, 'has_password' => false]);
        $out = [];
        foreach ($found->posts as $post) {
            if ($post instanceof \WP_Post) {
                $out[] = [
                    'title' => html_entity_decode(get_the_title($post), ENT_QUOTES),
                    'heading' => '',
                    'url' => (string) get_permalink($post),
                    'snippet' => Ranking::snippet(wp_strip_all_tags((string) $post->post_content), $words),
                    'type' => $post->post_type,
                    'site' => Website::HOME,
                ];
            }
        }

        return $out;
    }

    /** Words only (FULLTEXT operators are meaningless in natural language mode, but keep the query plain and short). */
    public static function clean(string $query): string
    {
        return Ranking::clean($query);
    }
}
