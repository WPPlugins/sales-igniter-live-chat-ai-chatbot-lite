<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai;

use SalesIgniter\LiveChat\Ai\Knowledge\Docs;
use SalesIgniter\LiveChat\Plugin;
use WP_CLI;

/**
 * The AI's knowledge index.
 */
class KbCli
{
    /**
     * Re-indexes every chosen source now (embeddings for changed sections only).
     *
     * ## EXAMPLES
     *     wp silc kb index
     *
     * @param list<string> $args
     * @param array<string, string> $assoc
     */
    public function index(array $args, array $assoc): void
    {
        $indexer = Plugin::instance()->ai()->indexer();
        $job = $indexer->start();
        $total = count($job['ids']);
        WP_CLI::log(sprintf('%d posts to index', $total));
        $started = microtime(true);
        do {
            $r = $indexer->work(50, 60);
            if ($r['remaining'] < 0) {
                WP_CLI::error('Another index run holds the lock; try again in a few minutes.');
            }
            WP_CLI::log(sprintf('%d done, %d to go', $total - $r['remaining'], $r['remaining']));
        } while ($r['remaining'] > 0);
        $status = $indexer->status();
        WP_CLI::success(sprintf('%d posts, %d sections (%d with embeddings, %d excluded as stale) in %.1f s', $status['posts'], $status['chunks'], $status['embedded'], $status['excludedChunks'], microtime(true) - $started));
    }

    /**
     * Embeds sections that have no embedding yet.
     *
     * @param list<string> $args
     * @param array<string, string> $assoc
     */
    public function embed(array $args, array $assoc): void
    {
        $indexer = Plugin::instance()->ai()->indexer();
        $total = 0;
        do {
            $n = $indexer->embedMissing(480);
            $total += $n;
            WP_CLI::log($total . ' embedded');
        } while ($n > 0);
        WP_CLI::success($total . ' sections embedded');
    }

    /**
     * Shows the index: posts, sections, embeddings, stale exclusions, the last run.
     *
     * @param list<string> $args
     * @param array<string, string> $assoc
     */
    public function status(array $args, array $assoc): void
    {
        WP_CLI::log((string) wp_json_encode(Plugin::instance()->ai()->indexer()->status(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Searches the index the way the AI does.
     *
     * ## OPTIONS
     * <query>
     * : What to search for.
     *
     * [--page=<url>]
     * : The page the visitor is on (product boost).
     *
     * [--site=<id>]
     * : Search with that website's set of pages and docs (default 1, this site).
     *
     * @param list<string> $args
     * @param array<string, string> $assoc
     */
    public function search(array $args, array $assoc): void
    {
        $ai = Plugin::instance()->ai();
        $site = Plugin::instance()->websiteById((int) ($assoc['site'] ?? 1)) ?? Plugin::instance()->website();
        $r = $ai->retriever()->search($args[0], $assoc['page'] ?? null, docs: $ai->selection()->docIds($site), siteId: $site->id);
        WP_CLI::log(sprintf('product: %s; keyword hits %d, semantic %d', $r['product'] !== '' ? $r['product'] : '(none)', $r['keyword'], $r['semantic']));
        foreach ($r['rows'] as $i => $row) {
            $trust = \Silc\Vendor\SalesIgniter\ConversationCore\Sources\Trust::LABELS[(string) ($row['trust'] ?? 'own')] ?? '';
            WP_CLI::log(sprintf('%d. [%d#%d] %s > %s (%s) %s · %s', $i + 1, $row['doc_id'], $row['section'], $row['title'], $row['heading'], $row['product'], (int) ($row['site_id'] ?? 1) === 1 ? wp_make_link_relative($row['url']) : $row['url'], $trust));
        }
    }
}
