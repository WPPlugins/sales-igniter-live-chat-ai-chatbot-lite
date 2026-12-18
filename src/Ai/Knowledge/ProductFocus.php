<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Ai\Knowledge;

use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Plugin;

/**
 * Which of the site's products a chat is about, when the help docs cover several (1.0.7, RBS-1053, 2026-12-09: a
 * WooCommerce customer was given the Shopify app's settings, because nothing told the search or the AI which product
 * the visitor uses).
 *
 * The products are the knowledge bases that make up a real share (`SHARE`) of the sections an answer may search, so
 * a website whose set reads one product's docs has one product and nothing here changes. With several:
 * - `decide()` takes, in this order: the product the visitor's latest message naming exactly one product names
 *   (`WORDS`); the product of what they bought, for a proven identity (`PURCHASES`; owning several products' licences
 *   decides nothing: the AI asks which one); the product of the page they are on, else the page the chat started on
 *   (`PAGE`); a purchase matched only by a typed, unverified address (`LIKELY`: never said, only a lean). Purchases
 *   come from the filter `silc_ai_visitor_products` (the paid add-on reads the stores).
 * - a decided product limits the search to its docs and docs of no product (`only()`); a likely one only weighs them;
 * - each section the AI gets starts with its product's name (`label()`), and the prompt's rules (`rules()`) tell the
 *   AI to give one product's settings only to its users, to ask which product before product-specific steps when it
 *   is not known, and to help someone who hasn't chosen pick one.
 */
final class ProductFocus
{
    public const WORDS = 'words';

    public const PURCHASES = 'purchases';

    public const PAGE = 'page';

    public const LIKELY = 'likely';

    /** A knowledge base with less than this share of the product sections is not one of the products to ask about. */
    public const SHARE = 0.05;

    /** @var array<string, array<string, string>> */
    private array $products = [];

    public function __construct(private readonly Plugin $plugin, private readonly Products $names)
    {
    }

    /**
     * The products the docs of this set cover, biggest first.
     *
     * @param list<int>|null $docs a website's set (null: the whole index)
     * @return array<string, string> kb slug => name
     */
    public function products(?array $docs = null): array
    {
        if ($docs === []) {
            return [];
        }
        $key = 'silc_kb_products_' . Docs::version() . '_' . ($docs === null ? 'all' : md5(implode(',', $docs)));
        if (isset($this->products[$key])) {
            return $this->products[$key];
        }
        $cached = wp_cache_get($key, 'silc');
        if (! is_array($cached)) {
            $db = $this->plugin->db();
            $counts = [];
            $chunks = $docs === null ? [null] : array_chunk($docs, 2000);
            foreach ($chunks as $chunk) {
                $only = $chunk !== null ? ' AND doc_id IN (' . Db::ints($chunk) . ')' : '';
                foreach ($db->rows('SELECT product, COUNT(*) AS n FROM ' . $db->table('kb_chunks') . " WHERE excluded = 0 AND product IS NOT NULL AND product <> ''" . $only . ' GROUP BY product') as $row) {
                    $counts[(string) $row['product']] = ($counts[(string) $row['product']] ?? 0) + (int) $row['n'];
                }
            }
            arsort($counts);
            $total = array_sum($counts);
            $cached = [];
            foreach ($counts as $slug => $n) {
                if ($total > 0 && $n / $total >= self::SHARE) {
                    $cached[$slug] = $this->names->label($slug);
                }
            }
            wp_cache_set($key, $cached, 'silc', 300);
        }
        $filtered = apply_filters('silc_kb_products', $cached, $docs);

        return $this->products[$key] = is_array($filtered) ? $filtered : $cached;
    }

    /** @param list<int>|null $docs */
    public function several(?array $docs = null): bool
    {
        return count($this->products($docs)) >= 2;
    }

    /**
     * The chat's product.
     *
     * @param list<string> $texts the visitor's messages, oldest first
     * @param array{products?: list<string>, proven?: bool} $purchases the products of what the visitor bought
     * @param list<int>|null $docs the website's set
     * @return array{product: string, from: string, owned: list<string>}
     */
    public function decide(array $texts, ?string $pageUrl, ?string $originUrl, array $purchases, ?array $docs = null, bool $ownSite = true): array
    {
        $none = ['product' => '', 'from' => '', 'owned' => []];
        $products = $this->products($docs);
        if (count($products) < 2) {
            return $none;
        }
        // 1. what they say: the latest message naming one product (naming two is comparing: it decides nothing)
        for ($i = count($texts) - 1; $i >= 0; $i--) {
            $named = array_values(array_intersect($this->names->named((string) $texts[$i]), array_keys($products)));
            if (count($named) === 1) {
                return ['product' => $named[0], 'from' => self::WORDS, 'owned' => []];
            }
            if (count($named) > 1) {
                break;
            }
        }
        $owned = array_values(array_intersect(array_keys($products), array_map('strval', (array) ($purchases['products'] ?? []))));
        $proven = ! empty($purchases['proven']);
        // 2. what they bought, when we know who they are
        if ($proven && count($owned) === 1) {
            return ['product' => $owned[0], 'from' => self::PURCHASES, 'owned' => $owned];
        }
        if ($proven && count($owned) > 1) {
            return ['product' => '', 'from' => self::PURCHASES, 'owned' => $owned];
        }
        // 3. the page they are on, else the one the chat started on (this site's pages only)
        if ($ownSite) {
            foreach ([$pageUrl, $originUrl] as $url) {
                $product = $this->names->ofUrl($url);
                if ($product !== '' && isset($products[$product])) {
                    return ['product' => $product, 'from' => self::PAGE, 'owned' => []];
                }
            }
        }
        // 4. a purchase under an address they typed but never proved: a lean, never said
        if (! $proven && count($owned) === 1) {
            return ['product' => $owned[0], 'from' => self::LIKELY, 'owned' => []];
        }

        return $none;
    }

    /** Whether a decided product limits the search to its own docs (a likely one only weighs them). */
    public static function only(array $focus): bool
    {
        return ($focus['product'] ?? '') !== '' && in_array($focus['from'] ?? '', [self::WORDS, self::PURCHASES, self::PAGE], true);
    }

    /**
     * The docs a search with this product may use: the set without other products' docs.
     *
     * @param list<int>|null $docs
     * @return list<int>
     */
    public function docsFor(string $product, ?array $docs): array
    {
        $db = $this->plugin->db();
        $table = $db->table('kb_chunks');
        $other = array_map('intval', $db->col("SELECT DISTINCT doc_id FROM $table WHERE product IS NOT NULL AND product <> '' AND product <> %s", $product));
        if ($docs !== null) {
            return array_values(array_diff($docs, $other));
        }
        $all = array_map('intval', $db->col("SELECT DISTINCT doc_id FROM $table WHERE product IS NULL OR product = '' OR product = %s", $product));

        return array_values(array_diff($all, $other));
    }

    /**
     * The sections with their product's name first ("Product: Shopify"), so the AI can tell two products' settings
     * apart; sections of no product as they are.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public function label(array $rows): array
    {
        return array_map(function (array $r): array {
            $product = (string) ($r['product'] ?? '');
            if ($product !== '') {
                $r['text'] = 'Product: ' . $this->names->label($product) . "\n" . (string) ($r['text'] ?? '');
            }

            return $r;
        }, $rows);
    }

    /**
     * The context line about the chat's product.
     *
     * @param array{product: string, from: string, owned: list<string>} $focus
     * @param list<int>|null $docs
     */
    public function line(array $focus, ?array $docs = null): string
    {
        $products = $this->products($docs);
        $name = static fn (string $slug): string => $products[$slug] ?? $slug;
        $product = $focus['product'];

        return match (true) {
            $product !== '' && $focus['from'] === self::WORDS => 'product the visitor uses: ' . $name($product) . ' (they said so).',
            $product !== '' && $focus['from'] === self::PURCHASES => 'product the visitor uses: ' . $name($product) . ' (what they bought from us).',
            $product !== '' && $focus['from'] === self::PAGE => 'product the visitor uses: probably ' . $name($product) . ' (the help pages they are reading). Answer for it, and name it in your answer so they can correct you.',
            $product !== '' && $focus['from'] === self::LIKELY => 'product the visitor uses: not confirmed, possibly ' . $name($product) . '. Ask which product they use before giving settings or steps; never mention their purchases or account.',
            $focus['owned'] !== [] => 'product the visitor uses: not known for this question. They have bought ' . implode(' and ', array_map($name, $focus['owned'])) . ': ask which one this question is about before giving settings or steps.',
            default => 'product the visitor uses: not known yet.',
        };
    }

    /**
     * The prompt's rules for a site whose docs cover several products.
     *
     * @param list<int>|null $docs
     */
    public function rules(?array $docs = null): string
    {
        $products = array_values($this->products($docs));
        if (count($products) < 2) {
            return '';
        }
        $list = self::orList($products);

        return implode("\n", [
            'Products',
            '- The help docs cover several products: ' . $list . '. Each doc section starts with "Product:" and its product. Settings, menus and steps differ between them, even when a feature has the same name.',
            '- Give settings, menus and steps only from the sections of the product the visitor uses ("product the visitor uses" in <conversation_context>), and never present another product\'s setting as theirs.',
            '- When that product is not known and the answer depends on it, do not give settings or steps yet: ask which one they use, in one short question (for example: "Are you using our ' . $list . '?"). Questions whose answer is the same for every product can be answered straight away.',
            '- Someone who has not chosen a product yet (asking which one fits, or what we offer): help them decide instead of only asking. Ask one or two short questions at a time (do they already have a store, and on which platform; about how many products and rental orders; do they want something hosted and simple or full control), then recommend one in a few sentences, using only what the docs and facts say about each product. Never invent a price or a feature. End with the next step the docs give, such as installing it, trying it or the demo, or talking to the team.',
        ]);
    }

    /** "A, B or C" */
    public static function orList(array $names): string
    {
        $names = array_values(array_map('strval', $names));
        if (count($names) < 2) {
            return implode('', $names);
        }
        $last = array_pop($names);

        return implode(', ', $names) . ' or ' . $last;
    }
}
