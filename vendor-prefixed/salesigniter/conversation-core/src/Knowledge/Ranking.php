<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Knowledge;

/**
 * The scoring rules of the hybrid search (lifted from the WordPress live chat in 0.3, as measured in its eval and
 * tuned at its go-live): reciprocal rank fusion, BM25-style length normalisation, product weights, and the words a
 * question is about (prices, policies).
 */
final class Ranking
{
    public const RRF_K = 60;

    /**
     * Reciprocal rank fusion of ranked lists (each: id => anything, best first). Returns id => fused score, best first.
     *
     * @param list<array<int, mixed>> $lists
     * @return array<int, float>
     */
    public static function fuse(array $lists, int $k = self::RRF_K): array
    {
        $fused = [];
        foreach ($lists as $list) {
            $rank = 0;
            foreach (array_keys($list) as $id) {
                $fused[$id] = ($fused[$id] ?? 0.0) + 1 / ($k + $rank);
                $rank++;
            }
        }
        arsort($fused);

        return $fused;
    }

    /** BM25's length normalisation (b = 0.75): a section twice the average length needs ~1.7× the raw relevance. */
    public static function normalised(float $score, int $length, float $average): float
    {
        return $score / (0.25 + 0.75 * max(1, $length) / max(1.0, $average));
    }

    /**
     * The weight of a section for the visitor's page: ×1.35 the same product, ×0.8 another product's docs, ×1.1 a
     * help doc (`docs` type).
     */
    public static function weight(string $chunkProduct, string $docType, string $pageProduct): float
    {
        $w = 1.0;
        if ($pageProduct !== '' && $chunkProduct === $pageProduct) {
            $w = 1.35;
        } elseif ($pageProduct !== '' && $chunkProduct !== '') {
            $w = 0.8;
        }

        return $docType === 'docs' ? $w * 1.1 : $w;
    }

    /** A question about a price, a plan or buying. */
    public static function aboutPrice(string $query): bool
    {
        return preg_match('/\b(price|prices|pricing|priced|cost|costs|how much|fee|fees|discount|coupon|licen[cs]es?|subscription|renew|renewal|cheap|expensive|plans?|buy|purchase|upgrade|one-time|monthly|yearly|annual)\b|[$€£]/iu', $query) === 1;
    }

    /**
     * A question about the shop's rules: a refund or returns policy, the terms, privacy, a warranty. Asking for a
     * refund counts ("Can I get a refund?"); a how-to about refunding something does not ("How do I refund a security
     * deposit?" is for the help docs: WordPress go-live 2026-10-12, 0.4.1).
     */
    public static function aboutPolicy(string $query): bool
    {
        return preg_match('/\b(polic(y|ies)|terms|conditions|t\s?&\s?c|legal|warrant(y|ies)|guarantee|money[- ]back|privacy|gdpr)\b/iu', $query) === 1
            || preg_match('/\b(get|getting|got|request|requesting|ask(ing)?\s+for|want|eligible\s+for|entitled\s+to)\s+(a\s+|my\s+|the\s+|any\s+)?(full\s+|partial\s+)?refunds?\b|\brefunds?\s+(rules?|window|period)\b|\bcan\s+i\s+(be\s+)?refunded\b/iu', $query) === 1;
    }

    /**
     * The question's words worth matching (3+ letters, not the usual question words or the given ones).
     *
     * @param list<string> $also
     * @return list<string>
     */
    public static function words(string $query, array $also = []): array
    {
        $skip = array_merge(['how', 'much', 'the', 'and', 'for', 'does', 'what', 'version', 'cost', 'price', 'can', 'you', 'your', 'our', 'with', 'there', 'this', 'that', 'per', 'any', 'are', 'have', 'about', 'tell'], $also);

        return array_values(array_filter(array_unique(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($query)) ?: []), static fn (string $w): bool => mb_strlen($w) >= 3 && ! in_array($w, $skip, true)));
    }

    /** @param list<string> $words How many of the words the text has (plural, "-ed" and "-ing" forms too). */
    public static function hits(array $words, string $text): int
    {
        return count(array_filter($words, static fn (string $w): bool => preg_match('/\b' . preg_quote(rtrim($w, 's'), '/') . '(s|es|ed|ing)?\b/u', $text) === 1));
    }

    /**
     * A page's price cards, best first: the cards the question names in their title, then the cards of the page's
     * pricing grid (another card at most two sections away) before lone ones, each in page order.
     *
     * @param array<int, array{section: int, text: string}> $cards price card sections by section id
     * @return list<int>
     */
    public static function priceCards(array $cards, string $query): array
    {
        $words = self::words($query);
        $sections = array_column($cards, 'section');
        $keys = [];
        foreach ($cards as $id => $card) {
            $named = self::hits($words, mb_strtolower((string) Chunker::cardTitle($card['text'])));
            $grid = array_filter($sections, static fn (int $s): bool => $s !== $card['section'] && abs($s - $card['section']) <= 2) !== [];
            $keys[$id] = [-$named, $grid ? 0 : 1, $card['section']];
        }
        uasort($keys, static fn (array $a, array $b): int => $a <=> $b);

        return array_keys($keys);
    }

    /** Words only, short (keyword search operators mean nothing here; keep the query plain). */
    public static function clean(string $query): string
    {
        $query = (string) preg_replace('/[^\p{L}\p{N}\s\'\-.]+/u', ' ', $query);

        return trim(mb_substr((string) preg_replace('/\s+/u', ' ', $query), 0, 400));
    }

    /**
     * ~160 characters around the first word found.
     *
     * @param list<string> $words
     */
    public static function snippet(string $text, array $words): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        $at = 0;
        foreach ($words as $w) {
            $w = trim($w, "'-.");
            $pos = $w === '' ? false : mb_stripos($text, $w);
            if ($pos !== false) {
                $at = max(0, $pos - 40);
                break;
            }
        }
        $cut = mb_substr($text, $at, 160);

        return ($at > 0 ? '…' : '') . $cut . (mb_strlen($text) > $at + 160 ? '…' : '');
    }
}
