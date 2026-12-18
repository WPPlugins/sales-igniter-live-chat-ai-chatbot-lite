<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai;

use SalesIgniter\LiveChat\Ai\Knowledge\Indexer;
use SalesIgniter\LiveChat\Module;
use SalesIgniter\LiveChat\Plugin;
use SalesIgniter\LiveChat\Rest\AiController;
use WP_Post;

/**
 * Hooks for the AI agent (P5): availability for routing, re-indexing posts when they change, the background jobs
 * (index batches, hand-over summaries), the minute tick (answers nobody streamed, index work) and the nightly
 * reconcile, the REST routes and the WP-CLI commands.
 */
final class AiModule implements Module
{
    public function register(Plugin $plugin): void
    {
        add_filter('silc_ai_available', static fn (bool $available): bool => $available || Plugin::instance()->ai()->available());
        add_action('silc_register_routes', static fn (Plugin $p) => (new AiController($p))->register());

        $changed = static function (int $postId): void {
            $plugin = Plugin::instance();
            if (! $plugin->settings()->bool('kb.auto_reindex') || wp_is_post_revision($postId) || wp_is_post_autosave($postId)) {
                return;
            }
            $post = get_post($postId);
            if ($post instanceof WP_Post && (array_key_exists($post->post_type, $plugin->ai()->sources()->candidates()))) {
                $plugin->ai()->indexer()->queue($postId);
            }
        };
        add_action('save_post', $changed, 20);
        add_action('trashed_post', $changed);
        add_action('before_delete_post', static function (int $postId): void {
            Plugin::instance()->ai()->indexer()->removePost($postId);
        });

        add_action(Indexer::HOOK, static function (): void {
            Plugin::instance()->ai()->indexer()->work();
        });
        add_action('silc_daily', static function (): void {
            $plugin = Plugin::instance();
            if ($plugin->settings()->bool('kb.auto_reindex') && $plugin->ai()->selection()->localPostIds() !== []) {
                $plugin->ai()->indexer()->start(); // nightly reconcile: stale flags move, deleted posts leave
            }
        });
        add_filter('silc_tick_steps', static function (array $steps, Plugin $plugin): array {
            $steps['ai'] = static function () use ($plugin): string {
                $answered = $plugin->ai()->answerPending();
                $plugin->ai()->usage()->alertIfReached();

                return $answered . ' unanswered AI chats answered';
            };
            $steps['kb'] = static function () use ($plugin): string {
                $r = $plugin->ai()->indexer()->work(10, 15);

                return $r['indexed'] . ' posts indexed' . ($r['remaining'] > 0 ? ', ' . $r['remaining'] . ' to go' : '');
            };

            return $steps;
        }, 10, 2);

        if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
            foreach ((array) apply_filters('silc_cli_commands', ['silc kb' => KbCli::class, 'silc ai' => AiCli::class]) as $name => $command) {
                \WP_CLI::add_command($name, $command);
            }
        }
    }
}
