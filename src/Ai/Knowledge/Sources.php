<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai\Knowledge;

use WP_Post;

/**
 * What the AI may read (PLAN §8.2), kept in the option `silc_kb_sources`:
 *   types       post type => 'all' | 'chosen' | 'none' (BetterDocs docs: all; pages: chosen; the rest: none)
 *   chosen      post ids picked for 'chosen' types (pages about products, pricing, comparisons and policies are
 *               pre-ticked the first time)
 *   skip        post ids never indexed, whatever their type says
 *   allow_stale post ids older than the freshness limit that an operator allowed anyway
 */
final class Sources
{
    public const OPTION = 'silc_kb_sources';

    /** Title or slug words that pre-tick a page. */
    private const PRE_TICK = '/pric|plan|compar|\bvs\b|polic|refund|terms|licen|feature|support|contact|about|demo|install|faq|shipping|deliver/i';

    /** Pages never pre-ticked: thank-you, account, cart and other system pages. */
    private const NEVER = '/thank|received|confirm|submitted|cart|checkout|account|order|receipt|transaction|invoice|profile|register|login|newsletter|sample-page|download|ticket|subscribed|moved|404|job-opportunit/i';

    /** @return array<string, string> post type => label, for the types this site has */
    public function candidates(): array
    {
        $out = [];
        foreach (['docs' => __('Help docs (BetterDocs)', 'sales-igniter-live-chat-ai-chatbot-lite'), 'page' => __('Pages', 'sales-igniter-live-chat-ai-chatbot-lite'), 'post' => __('Blog posts', 'sales-igniter-live-chat-ai-chatbot-lite'), 'product' => __('WooCommerce products', 'sales-igniter-live-chat-ai-chatbot-lite'), 'download' => __('Downloads (Easy Digital Downloads)', 'sales-igniter-live-chat-ai-chatbot-lite')] as $type => $label) {
            if (post_type_exists($type)) {
                $out[$type] = $label;
            }
        }

        return (array) apply_filters('silc_kb_post_types', $out);
    }

    /** @return array{types: array<string, string>, chosen: list<int>, skip: list<int>, allow_stale: list<int>} */
    public function config(): array
    {
        $stored = get_option(self::OPTION, null);
        if (! is_array($stored)) {
            $stored = ['types' => [], 'chosen' => $this->preTicked(), 'skip' => [], 'allow_stale' => []];
            update_option(self::OPTION, $stored, false);
        }
        $types = [];
        foreach (array_keys($this->candidates()) as $type) {
            $mode = is_array($stored['types'] ?? null) && is_string($stored['types'][$type] ?? null) ? $stored['types'][$type] : self::defaultMode($type);
            $types[$type] = in_array($mode, ['all', 'chosen', 'none'], true) ? $mode : 'none';
        }
        $ids = static fn (mixed $v): array => is_array($v) ? array_values(array_unique(array_map('intval', $v))) : [];

        return ['types' => $types, 'chosen' => $ids($stored['chosen'] ?? []), 'skip' => $ids($stored['skip'] ?? []), 'allow_stale' => $ids($stored['allow_stale'] ?? [])];
    }

    /** @param array<string, mixed> $changes any of the config keys */
    public function save(array $changes): array
    {
        $config = array_merge($this->config(), array_intersect_key($changes, array_flip(['types', 'chosen', 'skip', 'allow_stale'])));
        update_option(self::OPTION, $config, false);

        return $this->config();
    }

    /** Sets one post's membership in a list (chosen, skip, allow_stale). */
    public function mark(int $postId, string $list, bool $on): array
    {
        $config = $this->config();
        $ids = array_values(array_diff($config[$list], [$postId]));
        if ($on) {
            $ids[] = $postId;
        }

        return $this->save([$list => $ids]);
    }

    public static function defaultMode(string $type): string
    {
        return match ($type) {
            'docs' => 'all',
            'page' => 'chosen',
            default => 'none',
        };
    }

    /** Whether this post belongs in the index at all (freshness is decided separately). */
    public function wants(WP_Post $post, ?array $config = null): bool
    {
        $config ??= $this->config();
        if ($post->post_status !== 'publish' || $post->post_password !== '' || in_array((int) $post->ID, $config['skip'], true)) {
            return false;
        }
        $mode = $config['types'][$post->post_type] ?? 'none';
        $wanted = $mode === 'all' || ($mode === 'chosen' && in_array((int) $post->ID, $config['chosen'], true));

        return (bool) apply_filters('silc_kb_wants_post', $wanted, $post);
    }

    /** @return list<int> every post the index should hold */
    public function postIds(): array
    {
        $config = $this->config();
        $ids = [];
        foreach ($config['types'] as $type => $mode) {
            if ($mode === 'all') {
                $ids = array_merge($ids, get_posts(['post_type' => $type, 'post_status' => 'publish', 'has_password' => false, 'numberposts' => -1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC']));
            } elseif ($mode === 'chosen' && $config['chosen'] !== []) {
                $ids = array_merge($ids, get_posts(['post_type' => $type, 'post_status' => 'publish', 'has_password' => false, 'post__in' => $config['chosen'], 'numberposts' => -1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC']));
            }
        }
        $ids = array_values(array_diff(array_map('intval', $ids), $config['skip']));
        sort($ids);

        return $ids;
    }

    /**
     * Pages whose title or slug names a product (the knowledge bases' words: woocommerce, magento, shopify…) or
     * suggests pricing, comparisons, policies or support; never thank-you, account, cart or other system pages.
     *
     * @return list<int>
     */
    public function preTicked(?Products $products = null): array
    {
        $words = [];
        foreach (($products ?? new Products())->aliases() as $aliases) {
            foreach ($aliases as $w) {
                $words[] = preg_quote(strtolower((string) $w), '/');
            }
        }
        $product = $words !== [] ? '/' . implode('|', array_unique($words)) . '/i' : null;
        $system = array_filter(array_map('intval', [
            get_option('page_for_posts'),
            function_exists('wc_get_page_id') ? wc_get_page_id('cart') : 0,
            function_exists('wc_get_page_id') ? wc_get_page_id('checkout') : 0,
            function_exists('wc_get_page_id') ? wc_get_page_id('myaccount') : 0,
            function_exists('edd_get_option') ? edd_get_option('purchase_page') : 0,
            function_exists('edd_get_option') ? edd_get_option('success_page') : 0,
            function_exists('edd_get_option') ? edd_get_option('failure_page') : 0,
            function_exists('edd_get_option') ? edd_get_option('purchase_history_page') : 0,
        ]));
        $ids = [];
        foreach (get_posts(['post_type' => 'page', 'post_status' => 'publish', 'has_password' => false, 'numberposts' => 500]) as $page) {
            $text = $page->post_title . ' ' . $page->post_name;
            if (in_array((int) $page->ID, $system, true) || preg_match(self::NEVER, $text) === 1) {
                continue;
            }
            if (preg_match(self::PRE_TICK, $text) === 1 || ($product !== null && preg_match($product, $text) === 1) || (int) get_option('page_on_front') === (int) $page->ID) {
                $ids[] = (int) $page->ID;
            }
        }

        return $ids;
    }
}
