<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai\Knowledge;

use WP_Post;

/**
 * Which product a page or doc is about, so answers prefer the product of the page the visitor is on (PLAN §8.2:
 * a ×1.35 boost, ×0.8 for another product's docs). The products are the BetterDocs knowledge bases; a page belongs
 * to one when a distinctive word of its slug or name (woocommerce, magento, shopify…) is in the page's address, or
 * when the address names the knowledge base (`?kb=<slug>`, a docs search limited to it). The filter
 * `silc_kb_product_aliases` adds or replaces words: [kb slug => [words]].
 *
 * Since 1.0.7 (RBS-1053, 2026-12-09) the same words find a product a visitor names in a message (`named()`), with the
 * usual other names of the big shop platforms (WooCommerce: woo, wp-admin; Magento: adobe
 * commerce) and without ordinary words (a "quote" is not the Request for Quote docs); `silc_kb_product_words`
 * changes them. `label()` is the knowledge base's name, as the AI and the visitor see it (`silc_kb_product_labels`).
 */
final class Products
{
    private const GENERIC = ['rental', 'rentals', 'booking', 'bookings', 'tours', 'system', 'plugin', 'plugins', 'docs', 'extension', 'software', 'documentation'];

    /** Words that name a knowledge base but say nothing about a product in a visitor's message ("can I get a quote?"). */
    private const ORDINARY = ['request', 'requests', 'quote', 'quotes', 'quotation', 'marketplace', 'inventory', 'location', 'locations', 'multi', 'store', 'stores', 'online', 'shop', 'shops', 'apps', 'module', 'modules', 'manager', 'payments', 'deposits', 'contracts', 'calendar', 'events', 'equipment', 'general', 'getting', 'started', 'support', 'guide', 'guides', 'help'];

    /** How visitors also name the big shop platforms, by a word of a knowledge base's slug or name. */
    private const SAYINGS = [
        'woocommerce' => ['woocommerce', 'woo commerce', 'woo', 'wp-admin', 'wp admin'],
        'wordpress' => ['wordpress', 'wp-admin', 'wp admin'],
        'shopify' => ['shopify'],
        'magento' => ['magento', 'adobe commerce'],
    ];

    /** @var array<string, list<string>>|null */
    private ?array $aliases = null;

    /** @var array<string, list<string>>|null */
    private ?array $words = null;

    /** @var array<string, string>|null */
    private ?array $labels = null;

    /** @return array<string, list<string>> kb slug => address words */
    public function aliases(): array
    {
        if ($this->aliases !== null) {
            return $this->aliases;
        }
        $out = [];
        if (taxonomy_exists('knowledge_base')) {
            $terms = get_terms(['taxonomy' => 'knowledge_base', 'hide_empty' => false]);
            foreach (is_array($terms) ? $terms : [] as $term) {
                // the slug's words and the name's: a knowledge base called "Shopify" with the slug "rental-booking-apps"
                $name = strtolower(html_entity_decode((string) $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $words = array_values(array_unique(array_filter(
                    [...explode('-', (string) $term->slug), ...(preg_split('/[^a-z0-9]+/', $name) ?: [])],
                    static fn (string $w): bool => strlen($w) >= 5 && ! in_array($w, self::GENERIC, true)
                )));
                $out[(string) $term->slug] = $words;
            }
        }
        $filtered = apply_filters('silc_kb_product_aliases', $out);

        return $this->aliases = is_array($filtered) ? $filtered : $out;
    }

    public function ofPost(WP_Post $post): string
    {
        if ($post->post_type === 'docs' && taxonomy_exists('knowledge_base')) {
            $terms = wp_get_post_terms((int) $post->ID, 'knowledge_base', ['fields' => 'slugs']);
            if (is_array($terms) && $terms !== []) {
                return (string) $terms[0];
            }
        }

        return $this->ofText((string) $post->post_name . ' ' . (string) wp_make_link_relative((string) get_permalink($post)));
    }

    /**
     * The words that name each product in a visitor's message: the address words without ordinary words, plus the
     * other names of the big shop platforms.
     *
     * @return array<string, list<string>> kb slug => lower-case words or phrases
     */
    public function words(): array
    {
        if ($this->words !== null) {
            return $this->words;
        }
        $out = [];
        foreach ($this->aliases() as $slug => $aliases) {
            $words = [];
            foreach ($aliases as $alias) {
                $alias = strtolower((string) $alias);
                if ($alias === '' || in_array($alias, self::ORDINARY, true)) {
                    continue;
                }
                array_push($words, ...(self::SAYINGS[$alias] ?? [$alias]));
            }
            $out[(string) $slug] = array_values(array_unique($words));
        }
        $filtered = apply_filters('silc_kb_product_words', $out);

        return $this->words = is_array($filtered) ? $filtered : $out;
    }

    /**
     * The products a text names ("we run WooCommerce", "in my Shopify admin"), each once, in the order of
     * `aliases()`. A word counts only as a whole word.
     *
     * @return list<string> kb slugs
     */
    public function named(string $text): array
    {
        $text = strtolower($text);
        if (trim($text) === '') {
            return [];
        }
        $found = [];
        foreach ($this->words() as $slug => $words) {
            foreach ((array) $words as $word) {
                $word = strtolower(trim((string) $word));
                if ($word !== '' && preg_match('/(?<![a-z0-9])' . preg_quote($word, '/') . '(?![a-z0-9])/u', $text) === 1) {
                    $found[] = (string) $slug;
                    break;
                }
            }
        }

        return $found;
    }

    /** A product's name as people read it: the knowledge base's name ("WooCommerce / WordPress Rentals & Bookings"). */
    public function label(string $slug): string
    {
        if ($this->labels === null) {
            $labels = [];
            if (taxonomy_exists('knowledge_base')) {
                $terms = get_terms(['taxonomy' => 'knowledge_base', 'hide_empty' => false]);
                foreach (is_array($terms) ? $terms : [] as $term) {
                    $labels[(string) $term->slug] = trim(html_entity_decode((string) $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                }
            }
            $filtered = apply_filters('silc_kb_product_labels', $labels);
            $this->labels = is_array($filtered) ? $filtered : $labels;
        }
        $label = trim((string) ($this->labels[$slug] ?? ''));

        return $label !== '' ? $label : $slug;
    }

    /** The product of the page at this address ('' when none or unknown). */
    public function ofUrl(?string $url): string
    {
        if ($url === null || $url === '') {
            return '';
        }
        // a docs search limited to one knowledge base (`?kb=<slug>`), or any address argument naming one
        parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $args);
        foreach ($args as $value) {
            if (is_string($value) && $value !== '' && isset($this->aliases()[$value])) {
                return $value;
            }
        }
        $id = url_to_postid($url);
        if ($id > 0) {
            $post = get_post($id);
            if ($post instanceof WP_Post) {
                return $this->ofPost($post);
            }
        }

        return $this->ofText((string) wp_parse_url($url, PHP_URL_PATH));
    }

    private function ofText(string $text): string
    {
        $text = strtolower($text);
        foreach ($this->aliases() as $slug => $words) {
            foreach ($words as $word) {
                if ($word !== '' && str_contains($text, strtolower($word))) {
                    return (string) $slug;
                }
            }
        }

        return '';
    }
}
