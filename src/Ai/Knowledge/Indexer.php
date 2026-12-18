<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai\Knowledge;

use DateTimeImmutable;
use DateTimeZone;
use DOMXPath;
use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Plugin;
use SalesIgniter\LiveChat\Website;
use Silc\Vendor\SalesIgniter\ConversationCore\Knowledge\Chunker;
use Silc\Vendor\SalesIgniter\ConversationCore\Knowledge\Indexer as CoreIndexer;
use Silc\Vendor\SalesIgniter\ConversationCore\Sources\Extract\Extractor;
use Silc\Vendor\SalesIgniter\ConversationCore\Sources\Extract\Html;
use Silc\Vendor\SalesIgniter\ConversationCore\Sources\Trust;
use WP_Post;

/**
 * Keeps `silc_kb_chunks` in step with the chosen sources (PLAN §8.2):
 * - one post: `indexPost()` (on `save_post` through a short queue, so a burst of saves is one job);
 * - everything: `start()` queues a full run that `work()` does in batches (WP-Cron, the minute tick or
 *   `wp silc kb index`), then removes chunks of posts that left the sources;
 * - unchanged chunks keep their embedding (content hash), so a re-index costs only the changed text;
 * - posts not edited for `kb.stale_months` are indexed but excluded ("Review before use") until allowed.
 * Since 1.2.0 the sections are written by the core's `Indexer` (conversation-core 0.4) over `WpKnowledgeIndex`.
 * Since 1.3.0 a page drawn by a page builder, or a page whose editor text says little, is read as visitors see it
 * (setting `kb.rendered_pages`, `html()`): the published page is fetched from this site and its main content taken by
 * the core's `Extractor` (hidden text out), comments left out; flag `rendered`.
 */
final class Indexer
{
    public const QUEUE = 'silc_kb_queue';

    public const JOB = 'silc_kb_job';

    public const HOOK = 'silc_kb_work';

    public const BATCH = 25;

    /** Post meta a page builder sets when it draws the page (its `post_content` then says little or nothing). */
    public const BUILDER_META = [
        '_elementor_edit_mode' => 'builder', // Elementor
        '_et_pb_use_builder' => 'on', // Divi
        '_fl_builder_enabled' => '1', // Beaver Builder
        '_wpb_vc_js_status' => 'true', // WPBakery
        '_bricks_editor_mode' => 'bricks', // Bricks
        'ct_builder_shortcodes' => '', // Oxygen (any value)
        '_breakdance_data' => '', // Breakdance (any value)
        'tve_updated_post' => '', // Thrive Architect (any value)
    ];

    /** Fewer characters of editor text than this: a page is read as rendered too. */
    public const THIN = 300;

    /** Seconds one rendered page may take, and all of them in one request. */
    public const RENDER_SECONDS = 10;

    public const RENDER_BUDGET = 40;

    /** How long a rendered page is kept when the post hasn't changed (the nightly run doesn't fetch it again). */
    public const RENDER_KEEP = 7 * 86400;

    private float $renderSpent = 0.0;

    private bool $lastRendered = false;

    private readonly Selection $selection;

    private readonly Docs $docs;

    private readonly WpKnowledgeIndex $index;

    public function __construct(private readonly Plugin $plugin, private readonly Sources $sources, private readonly Products $products, private readonly Embeddings $embeddings, private readonly Chunker $chunker = new Chunker(), ?Selection $selection = null, ?Docs $docs = null, ?WpKnowledgeIndex $index = null)
    {
        $this->selection = $selection ?? $plugin->ai()->selection();
        $this->docs = $docs ?? new Docs($plugin);
        $this->index = $index ?? new WpKnowledgeIndex($plugin->db());
    }

    public function index(): WpKnowledgeIndex
    {
        return $this->index;
    }

    /**
     * @param bool $embed embed new sections now (one post); full runs leave it to `embedMissing()`, 96 at a time
     * @return array{chunks: int, embedded: int, excluded: ?string, removed: bool}
     */
    public function indexPost(int $postId, ?array $config = null, bool $embed = true): array
    {
        $post = get_post($postId);
        if (! $post instanceof WP_Post || ! $this->selection->wantsPost($post)) {
            return ['chunks' => 0, 'embedded' => 0, 'excluded' => null, 'removed' => $this->removePost($postId) > 0];
        }
        $title = html_entity_decode(wp_strip_all_tags(get_the_title($post)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $permalink = (string) get_permalink($post);
        $excluded = $this->staleReason($post, $config);
        $modified = Db::date($post->post_modified_gmt !== '0000-00-00 00:00:00' ? $post->post_modified_gmt : $post->post_date_gmt);
        $docId = $this->docs->upsert(1, Docs::POST, $postId, [
            'post_id' => $postId,
            'post_type' => $post->post_type,
            'url' => $permalink,
            'title' => mb_substr($title, 0, 1000),
            'modified_at' => Db::dt($modified),
        ]);
        $chunks = $this->chunker->chunks($this->html($post));
        $rendered = $this->lastRendered;
        $result = $this->writeSections($docId, 1, $postId, $post->post_type, $title, $permalink, $chunks, $this->products->ofPost($post), $modified, $excluded, $embed);
        $this->plugin->db()->update('kb_docs', [
            'status' => $excluded !== null ? 'stale' : 'ready',
            'reason' => $excluded,
            'sections' => $result['chunks'],
            'chars' => $result['chars'],
            'flags' => $rendered ? 'rendered' : null,
            'indexed_at' => Db::dt($this->plugin->clock()->now()),
        ], ['id' => $docId]);

        return ['chunks' => $result['chunks'], 'embedded' => $result['embedded'], 'excluded' => $excluded, 'removed' => false];
    }

    /**
     * Replaces one doc's sections. Unchanged sections keep their vector (content hash). `$held` lists the chunk
     * numbers (0-based) that look like instructions to an AI: stored, but excluded with the reason `held`.
     *
     * @param list<array{heading: string, anchor: string, text: string}> $chunks
     * @param list<int> $held
     * @return array{chunks: int, embedded: int, chars: int}
     */
    public function writeSections(int $docId, int $siteId, int $postId, string $postType, string $title, string $url, array $chunks, string $product, ?\DateTimeImmutable $modified, ?string $excluded, bool $embed = true, array $held = []): array
    {
        // the doc row says the website and post (WpKnowledgeIndex reads them); the core writes the sections
        $r = $this->core()->indexSections($docId, $postType, $title, strtok($url, '#') ?: $url, $chunks, $product, $modified, $excluded, $embed, array_fill_keys($held, 'held'));

        return ['chunks' => $r['chunks'], 'embedded' => $r['embedded'], 'chars' => $r['chars']];
    }

    /** The core's indexer on this site's index and embeddings (1.2.0). */
    public function core(?int $conversationId = null): CoreIndexer
    {
        return new CoreIndexer($this->index, $this->embeddings->core($conversationId), $this->chunker);
    }

    /** A post left the index: its sections and its doc row go. */
    public function removePost(int $postId): int
    {
        $db = $this->plugin->db();
        $n = $db->query('DELETE FROM ' . $db->table('kb_chunks') . ' WHERE post_id = %d AND site_id = 1', $postId);
        $doc = $this->docs->idForPost($postId);
        if ($doc !== null) {
            $this->docs->delete([$doc]);
            do_action('silc_kb_changed');
        }

        return $n;
    }

    /**
     * The post's HTML as the index reads it. Page builders can supply theirs with `silc_kb_post_html`; otherwise a
     * page-builder page or a thin page is read as rendered (1.3.0) when that gives more text.
     */
    public function html(WP_Post $post): string
    {
        $this->lastRendered = false;
        $custom = apply_filters('silc_kb_post_html', null, $post);
        if (is_string($custom)) {
            return $custom;
        }
        $html = (string) $post->post_content;
        if (function_exists('has_blocks') && has_blocks($html)) {
            $html = do_blocks($html);
        }
        $html = strip_shortcodes($html);
        if ($post->post_type === 'product' && $post->post_excerpt !== '') {
            $html = '<p>' . $post->post_excerpt . '</p>' . $html;
        }
        if ($this->wantsRendered($post, $html)) {
            $rendered = $this->rendered($post);
            $own = mb_strlen(trim((string) preg_replace('/\s+/u', ' ', wp_strip_all_tags($html))));
            if ($rendered !== null && $rendered['chars'] > $own + 50) {
                $this->lastRendered = true;

                return $rendered['html'];
            }
        }

        return $html;
    }

    /** A page builder draws it, or its editor text is thin; published, public, no password; setting on. */
    public function wantsRendered(WP_Post $post, string $html): bool
    {
        if (! $this->plugin->settings()->bool('kb.rendered_pages') || $post->post_type === 'product' || $post->post_type === 'attachment') {
            return false;
        }
        if ($post->post_status !== 'publish' || $post->post_password !== '' || ! is_post_publicly_viewable($post) || self::shopPage((int) $post->ID)) {
            return false;
        }
        $builder = false;
        foreach (self::BUILDER_META as $key => $value) {
            $meta = get_post_meta((int) $post->ID, $key, true);
            if ($meta !== '' && $meta !== false && ($value === '' || (string) $meta === $value)) {
                $builder = true;
                break;
            }
        }
        $thin = mb_strlen(trim((string) preg_replace('/\s+/u', ' ', wp_strip_all_tags($html)))) < self::THIN;

        return (bool) apply_filters('silc_kb_rendered', $builder || ($thin && $post->post_type === 'page'), $post);
    }

    /**
     * The published page's main content, fetched from this site (a loopback): at most `RENDER_SECONDS` a page and
     * `RENDER_BUDGET` a request, kept a week while the post is unchanged. Null when it can't be read.
     *
     * @return array{html: string, chars: int}|null
     */
    public function rendered(WP_Post $post): ?array
    {
        $url = (string) get_permalink($post);
        $key = 'silc_kb_r_' . $post->ID;
        $stamp = $post->post_modified_gmt . '|' . md5($url . "\n" . $post->post_title . "\n" . $post->post_content);
        $kept = get_transient($key);
        if (is_array($kept) && ($kept['stamp'] ?? '') === $stamp && is_string($kept['html'] ?? null)) {
            return ['html' => $kept['html'], 'chars' => (int) ($kept['chars'] ?? 0)];
        }
        if ($this->renderSpent >= self::RENDER_BUDGET) {
            return null; // read from the editor text this time; the next run or save tries again
        }
        $home = Website::hostKey(home_url('/'));
        if ($home === '' || Website::hostKey($url) !== $home) {
            return null;
        }
        $started = microtime(true);
        $response = wp_remote_get($url, [
            'timeout' => self::RENDER_SECONDS,
            'redirection' => 3,
            'user-agent' => BotAgent::userAgent(),
            'limit_response_size' => 3 * 1048576,
            'sslverify' => (bool) apply_filters('https_local_ssl_verify', false), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter
            'headers' => ['Accept' => 'text/html'],
        ]);
        $this->renderSpent += microtime(true) - $started;
        if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
            return null;
        }
        $final = $url;
        $http = $response['http_response'] ?? null;
        if (is_object($http) && method_exists($http, 'get_response_object')) {
            $final = (string) ($http->get_response_object()->url ?? $url);
        }
        $type = (string) wp_remote_retrieve_header($response, 'content-type');
        if (Website::hostKey($final) !== $home || ($type !== '' && ! str_contains(strtolower($type), 'html'))) {
            return null;
        }
        $page = self::withoutComments((string) wp_remote_retrieve_body($response));
        $extracted = (new Extractor())->extract($page, $final, ['content-type' => $type], Trust::OWN, (string) get_bloginfo('name'));
        $result = ['html' => $extracted->html, 'chars' => $extracted->textLength];
        set_transient($key, ['stamp' => $stamp] + $result, self::RENDER_KEEP);

        return $result;
    }

    /** The shop, cart, checkout and account pages of WooCommerce and Easy Digital Downloads: not fetched (products are read on their own). */
    public static function shopPage(int $id): bool
    {
        foreach (['woocommerce_shop_page_id', 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id'] as $option) {
            if ((int) get_option($option, 0) === $id) {
                return true;
            }
        }
        $edd = get_option('edd_settings', []);
        foreach (['purchase_page', 'success_page', 'failure_page', 'purchase_history_page', 'login_redirect_page', 'confirmation_page'] as $key) {
            if (is_array($edd) && (int) ($edd[$key] ?? 0) === $id) {
                return true;
            }
        }

        return false;
    }

    /** A rendered page without its comments and comment form (visitors wrote those, not the business). */
    public static function withoutComments(string $html): string
    {
        $doc = Html::load($html);
        if ($doc === null) {
            return $html;
        }
        $xp = new DOMXPath($doc);
        $words = ['comments', 'comments-area', 'comment-list', 'commentlist', 'comment-respond', 'wp-block-comments', 'wp-block-post-comments-form', 'elementor-widget-post-comments'];
        $class = implode(' or ', array_map(static fn (string $w): string => "contains(concat(' ', normalize-space(@class), ' '), ' $w ')", $words));
        $nodes = $xp->query("//*[@id='comments' or @id='respond' or $class]");
        foreach ($nodes !== false ? iterator_to_array($nodes) : [] as $node) {
            $node->parentNode?->removeChild($node);
        }

        return (string) $doc->saveHTML();
    }

    /** 'stale' when the post was last edited before the freshness limit and nobody allowed it; null otherwise. */
    public function staleReason(WP_Post $post, ?array $config = null): ?string
    {
        $config ??= $this->sources->config();
        if (in_array((int) $post->ID, $config['allow_stale'], true)) {
            return null;
        }
        $months = max(1, $this->plugin->settings()->int('kb.stale_months'));
        $modified = $post->post_modified_gmt !== '0000-00-00 00:00:00' ? $post->post_modified_gmt : $post->post_date_gmt;
        $limit = $this->plugin->clock()->now()->setTimezone(new DateTimeZone('UTC'))->modify('-' . $months . ' months');

        return new DateTimeImmutable($modified, new DateTimeZone('UTC')) < $limit ? 'stale' : null;
    }

    // ---- queue and full runs -------------------------------------------------------------------------------------

    /** A post changed: re-index it soon (one job for a burst of saves). */
    public function queue(int $postId): void
    {
        $queue = $this->ids(get_option(self::QUEUE, []));
        if (! in_array($postId, $queue, true)) {
            $queue[] = $postId;
            update_option(self::QUEUE, $queue, false);
        }
        $this->schedule(30);
    }

    /**
     * A set changed (the Knowledge editor's Save): posts that left every set go now, posts newly picked are queued.
     * Cheaper than a full run, which re-reads every post.
     *
     * @return array{queued: int, removed: int}
     */
    public function syncLocal(): array
    {
        $this->selection->forgetResolved();
        $wanted = $this->selection->localPostIds();
        $db = $this->plugin->db();
        $indexed = array_map('intval', $db->col('SELECT remote_id FROM ' . $db->table('kb_docs') . " WHERE site_id = 1 AND kind = 'post'"));
        $removed = $this->prune($wanted);
        $new = array_values(array_diff($wanted, $indexed));
        $this->queueMany($new);

        return ['queued' => count($new), 'removed' => $removed];
    }

    /** @param list<int> $postIds */
    public function queueMany(array $postIds): void
    {
        if ($postIds === []) {
            return;
        }
        $queue = $this->ids(get_option(self::QUEUE, []));
        update_option(self::QUEUE, array_values(array_unique(array_merge($queue, array_map('intval', $postIds)))), false);
        $this->schedule(0);
    }

    /** Starts a full run ("Re-index now", the nightly reconcile, a sources change). @return array<string, mixed> the job */
    public function start(): array
    {
        $this->selection->forgetResolved();
        $job = [
            'ids' => $this->selection->localPostIds(),
            'done' => 0,
            'chunks' => 0,
            'embedded' => 0,
            'started_at' => gmdate('Y-m-d H:i:s'),
            'finished_at' => null,
        ];
        update_option(self::JOB, $job, false);
        $this->schedule(0);

        return $job;
    }

    /**
     * One batch: queued posts first, then the full run's next posts; when the run is through, chunks of posts that
     * left the sources are removed. Reschedules itself while work remains.
     *
     * @return array{queued: int, indexed: int, remaining: int}
     */
    public function work(int $limit = self::BATCH, int $seconds = 20): array
    {
        $lock = $this->plugin->lock();
        if (! $lock->acquire('silc:kb', 300)) {
            return ['queued' => 0, 'indexed' => 0, 'remaining' => -1];
        }
        try {
            $started = microtime(true);
            $this->adoptOrphans();
            $config = $this->sources->config();
            $done = 0;
            $queued = 0;
            $queue = $this->ids(get_option(self::QUEUE, []));
            $many = count($queue) > 3; // a set's Save queued many: embed them together below, not one call each
            while ($queue !== [] && $done < $limit && microtime(true) - $started < $seconds) {
                $this->indexPost((int) array_shift($queue), $config, ! $many);
                update_option(self::QUEUE, $queue, false);
                $done++;
                $queued++;
            }
            if ($many && $queued > 0) {
                $this->embedMissing(Embeddings::BATCH * 3, max(1, $seconds - (int) (microtime(true) - $started)));
            }
            $job = get_option(self::JOB, null);
            if (is_array($job) && ($job['finished_at'] ?? null) === null) {
                $ids = $this->ids($job['ids'] ?? []);
                while ((int) $job['done'] < count($ids) && $done < $limit && microtime(true) - $started < $seconds) {
                    $r = $this->indexPost($ids[(int) $job['done']], $config, false);
                    $job['done'] = (int) $job['done'] + 1;
                    $job['chunks'] = (int) $job['chunks'] + $r['chunks'];
                    $job['embedded'] = (int) $job['embedded'] + $r['embedded'];
                    $done++;
                }
                $left = max(1, $seconds - (int) (microtime(true) - $started));
                $embeddedNow = $this->embedMissing(Embeddings::BATCH * 3, $left);
                $job['embedded'] = (int) $job['embedded'] + $embeddedNow;
                // done when every post is indexed and the embeddings caught up (or can't: the nightly run retries)
                if ((int) $job['done'] >= count($ids) && ($embeddedNow === 0 || $this->unembedded() === 0)) {
                    $this->selection->forgetResolved();
                    $this->prune($this->selection->localPostIds()); // what is wanted now: a set saved during the run counts
                    $job['finished_at'] = gmdate('Y-m-d H:i:s');
                    update_option('silc_kb_indexed_at', $job['finished_at'], false);
                }
                update_option(self::JOB, $job, false);
            }
            $remaining = count($queue) + (is_array($job) && ($job['finished_at'] ?? null) === null ? max(1, count($this->ids($job['ids'] ?? [])) - (int) $job['done']) : 0);
            if ($remaining > 0) {
                $this->schedule(5);
            }

            return ['queued' => $queued, 'indexed' => $done, 'remaining' => $remaining];
        } finally {
            $lock->release('silc:kb');
        }
    }

    /** Removes this site's posts that left every set (other websites' docs are kept). @param list<int> $keep post ids */
    public function prune(array $keep): int
    {
        $db = $this->plugin->db();
        $docs = $db->table('kb_docs');
        $ids = array_map('intval', $keep === []
            ? $db->col("SELECT id FROM $docs WHERE site_id = 1 AND kind = 'post'")
            : $db->col("SELECT id FROM $docs WHERE site_id = 1 AND kind = 'post' AND remote_id NOT IN (" . Db::ints($keep) . ')'));
        $n = $this->docs->delete($ids);
        // sections of this site's posts without a doc (a 1.0.2 rollback indexed them): kept only for posts still wanted
        $db->query('DELETE FROM ' . $db->table('kb_chunks') . ' WHERE site_id = 1 AND doc_id = 0' . ($keep !== [] ? ' AND post_id NOT IN (' . Db::ints($keep) . ')' : ''));

        return $n;
    }

    /** Sections without a doc id (written by 1.0.2 after a rollback and an upgrade again) get their docs. */
    public function adoptOrphans(): void
    {
        $db = $this->plugin->db();
        if ($db->var('SELECT id FROM ' . $db->table('kb_chunks') . ' WHERE doc_id = 0 AND post_id > 0 LIMIT 1') !== null) {
            do_action('silc_kb_orphans');
            Docs::bump();
        }
    }

    /** How many live sections still wait for an embedding (0 when embeddings are off). */
    public function unembedded(): int
    {
        if (! $this->embeddings->available()) {
            return 0;
        }
        $db = $this->plugin->db();

        return (int) $db->var('SELECT COUNT(*) FROM ' . $db->table('kb_chunks') . ' WHERE embedding IS NULL OR embed_model <> %s', $this->embeddings->model());
    }

    /** Embeds chunks that have none yet (a full run, an embeddings key added later, a failed call), a batch at a time. */
    public function embedMissing(int $limit = 500, int $seconds = 60): int
    {
        $started = microtime(true);
        if (! $this->embeddings->available()) {
            return 0;
        }
        $core = $this->core();
        $done = 0;
        while ($done < $limit && microtime(true) - $started <= $seconds) {
            $n = $core->embedMissing(min(Embeddings::BATCH, $limit - $done));
            if ($n === 0) {
                break;
            }
            $done += $n;
        }

        return $done;
    }

    /** @return array<string, mixed> what the Knowledge screen shows */
    public function status(): array
    {
        $db = $this->plugin->db();
        $table = $db->table('kb_chunks');
        $row = $db->row("SELECT COUNT(*) AS chunks, COUNT(DISTINCT doc_id) AS posts, SUM(embedding IS NOT NULL) AS embedded, SUM(excluded = 1) AS excluded_chunks, COUNT(DISTINCT CASE WHEN excluded = 1 THEN doc_id END) AS excluded_posts, MAX(indexed_at) AS last FROM $table") ?? [];
        $job = get_option(self::JOB, null);

        return (array) apply_filters('silc_kb_status', [
            'posts' => (int) ($row['posts'] ?? 0),
            'chunks' => (int) ($row['chunks'] ?? 0),
            'embedded' => (int) ($row['embedded'] ?? 0),
            'excludedPosts' => (int) ($row['excluded_posts'] ?? 0),
            'excludedChunks' => (int) ($row['excluded_chunks'] ?? 0),
            'lastIndexedAt' => $row['last'] ?? null,
            'embeddings' => $this->embeddings->available(),
            'embedModel' => $this->embeddings->available() ? $this->embeddings->model() : null,
            'queued' => count($this->ids(get_option(self::QUEUE, []))),
            'staleMonths' => $this->plugin->settings()->int('kb.stale_months'),
            'job' => is_array($job) ? [
                'total' => count($this->ids($job['ids'] ?? [])),
                'done' => (int) ($job['done'] ?? 0),
                'startedAt' => $job['started_at'] ?? null,
                'finishedAt' => $job['finished_at'] ?? null,
            ] : null,
        ]);
    }

    /** @param array<string, mixed> $row title, heading, text */
    public static function embedText(array $row): string
    {
        $heading = is_string($row['heading'] ?? null) && $row['heading'] !== '' ? ' > ' . $row['heading'] : '';

        return $row['title'] . $heading . "\n" . $row['text'];
    }

    private function schedule(int $inSeconds): void
    {
        if (! wp_next_scheduled(self::HOOK)) {
            wp_schedule_single_event(time() + $inSeconds, self::HOOK);
        }
    }

    /** @return list<int> */
    private function ids(mixed $value): array
    {
        return is_array($value) ? array_values(array_map('intval', $value)) : [];
    }
}
