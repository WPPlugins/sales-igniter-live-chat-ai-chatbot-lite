<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Knowledge;

use Silc\Vendor\SalesIgniter\ConversationCore\Ports\KnowledgeIndex;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\ScopedKnowledgeIndex;
use Silc\Vendor\SalesIgniter\ConversationCore\Sources\Crawl\UrlRules;

/**
 * Hybrid search over the knowledge index (lifted from the WordPress live chat in 0.3, as measured in its eval):
 * - keywords: the platform's full-text search, top 150 re-scored BM25-style, best 50 kept;
 * - meaning: the query's embedding against every stored vector of the model (cosine), top 50, when an embedder is
 *   given;
 * - both weighted for the product of the visitor's page (×1.35 same product, ×0.8 another product's docs), ×1.1 for
 *   help docs and ×1.5 for sections of the page itself, merged by reciprocal rank fusion (k = 60);
 * - the top 8 sections, at most 2 per doc;
 * - a price question asked on a page with prices gets that page's price cards (up to 5) or its two best price
 *   sections;
 * - a question about a policy gets the two best matching sections of the policy docs first.
 * The rows are the core's knowledge rows (`PromptParts::$knowledge`): doc_id, section, title, heading, url, text,
 * plus doc_type, product and modified.
 *
 * With a `SearchScope` (0.4) a search uses only the scope's docs (a `ScopedKnowledgeIndex` filters in the database;
 * a plain index is filtered here), weighs each section by its trust and ×1.2 on the visitor's website (in full on the
 * keyword side, raised to `MEANING_TRUST` on the meaning side, 0.4.3), passes one of
 * two twin sections (the visitor's copy, else the better-ranked), always passes the opening of the visitor's page,
 * finds that page by its address on any website, and returns nothing when no section is a confident match. The meaning
 * search then ranks every vector by its sign bits first and computes the cosine for the best `PREFILTER` only. Rows
 * also carry `trust` and `read` for the prompt's source labels.
 */
final class HybridRetriever
{
    public const TOP = 8;

    public const PER_DOC = 2;

    public const POOL = 50;

    public const PAGE_CARDS = 5;

    public const POLICY_SECTIONS = 2;

    /** Vectors kept by the sign-bit prefilter for the exact cosine (K0: the exact top 8 every time at 300). */
    public const PREFILTER = 300;

    /** Fused candidates checked for twins before the top sections are taken. */
    public const TWIN_POOL = 40;

    private const ON_PAGE = 1.5;

    /**
     * The power a doc's trust weight is raised to on the meaning side (0.4.3, tuned in the knowledge eval): cosines sit
     * close together (the best 25 within ~0.2), so a full ×1.4 there lifted any Answer above every page ("Do you sell
     * gift cards?" first for "What time do you open on a Monday?"). Raised to 0.25 it is ×1.09 for an Answer, ×0.91
     * for a single page from another website and ×1.05 for the visitor's own website; the keyword side keeps the full
     * weight, where scores spread wider.
     */
    public const MEANING_TRUST = 0.25;

    private const VECTOR_PAGE = 1000;

    private ?SearchScope $scope = null;

    private float $bestMeaning = 0.0;

    public function __construct(private readonly KnowledgeIndex $index, private readonly ?Embedder $embedder = null)
    {
    }

    /**
     * @param int|null $pageDoc the doc the visitor is reading (the platform maps the page address to it; with a scope
     *                          and no doc, the scope's page address is looked up)
     * @param string $pageProduct the product that page is about ('' for none)
     * @return array{rows: list<array<string, mixed>>, keyword: int, semantic: int, confident: bool, best: float}
     *         `confident` false: no section matched well enough (with a scope; `rows` is then empty), `best`: the best
     *         cosine of the meaning search (0 without embeddings)
     */
    public function search(string $query, ?int $pageDoc = null, string $pageProduct = '', int $top = self::TOP, ?SearchScope $scope = null): array
    {
        $query = Ranking::clean($query);
        $this->scope = $scope;
        $this->bestMeaning = 0.0;
        try {
            if ($query === '' || $scope?->docs === []) {
                return ['rows' => [], 'keyword' => 0, 'semantic' => 0, 'confident' => false, 'best' => 0.0];
            }
            $pageDoc = $pageDoc !== null && $pageDoc > 0 ? $pageDoc : $this->pageDocAt($scope?->pageUrl);

            return $this->searchIn($query, $pageDoc, $pageProduct, $top);
        } finally {
            $this->scope = null;
        }
    }

    /** @return array{rows: list<array<string, mixed>>, keyword: int, semantic: int, confident: bool, best: float} */
    private function searchIn(string $query, int $pageDoc, string $pageProduct, int $top): array
    {
        $keyword = $this->keyword($query, $pageProduct, $pageDoc);
        $semantic = $this->semantic($query, $pageProduct, $pageDoc);
        $fused = Ranking::fuse([$keyword, $semantic]);
        $docOf = $keyword + $semantic;
        $order = array_map('intval', array_keys($fused));
        $picked = $this->pick($order, $docOf, $top);
        $confident = true;
        if ($this->scope !== null) {
            if ($this->scope->confidence && ! $this->confident($query, array_map('intval', array_keys($keyword)), $pageDoc)) {
                return ['rows' => [], 'keyword' => count($keyword), 'semantic' => count($semantic), 'confident' => false, 'best' => $this->bestMeaning];
            }
            if ($pageDoc > 0) {
                $picked = $this->withPage($picked, $pageDoc, $docOf, $top);
            }
        }

        if ($pageDoc > 0 && Ranking::aboutPrice($query)) {
            $add = array_values(array_diff($this->pagePrices($pageDoc, $query), $picked));
            if ($add !== []) {
                array_splice($picked, min(1, count($picked)), 0, $add);
                $picked = array_slice($picked, 0, $top);
            }
        }

        if (Ranking::aboutPolicy($query)) {
            $first = $this->policySections($query);
            if ($first !== []) {
                $picked = array_slice(array_values(array_unique(array_merge($first, $picked))), 0, $top);
            }
        }

        return ['rows' => $this->rows($picked), 'keyword' => count($keyword), 'semantic' => count($semantic), 'confident' => $confident, 'best' => $this->bestMeaning];
    }

    /**
     * The top sections in rank order, at most 2 per doc; with a scope, one copy of the same text (`Twins`): of two
     * twins on two websites the copy on the visitor's website, else the better-ranked; the same text twice on one
     * website (a call to action every page ends with): the better-ranked.
     *
     * @param list<int> $order section ids, best first
     * @param array<int, array{doc_id: int, score: float}> $meta
     * @return list<int>
     */
    private function pick(array $order, array $meta, int $top): array
    {
        $prints = [];
        $pool = array_slice($order, 0, self::TWIN_POOL);
        if ($this->scope !== null && count($pool) > 1) {
            foreach ($this->index->fetch($pool) as $r) {
                $prints[$r['id']] = Twins::fingerprint($r['heading'], $r['text'], $this->scope->twinNames);
            }
        }
        $own = $this->scope?->ownSite;
        $picked = [];
        $perDoc = [];
        foreach ($order as $id) {
            $doc = $meta[$id]['doc_id'];
            if (($perDoc[$doc] ?? 0) >= self::PER_DOC) {
                continue;
            }
            if (isset($prints[$id])) {
                foreach ($picked as $i => $other) {
                    if (! isset($prints[$other]) || ! Twins::samePrint($prints[$id], $prints[$other])) {
                        continue;
                    }
                    $otherDoc = $meta[$other]['doc_id'];
                    if ($own !== null && $own > 0 && $this->scope?->site($doc) === $own && $this->scope->site($otherDoc) !== $own) {
                        $perDoc[$otherDoc]--; // the visitor's own copy takes the other's place
                        $picked[$i] = $id;
                        $perDoc[$doc] = ($perDoc[$doc] ?? 0) + 1;
                    }
                    continue 2;
                }
            }
            $perDoc[$doc] = ($perDoc[$doc] ?? 0) + 1;
            $picked[] = $id;
            if (count($picked) >= $top) {
                break;
            }
        }

        return array_values($picked);
    }

    /**
     * The opening of the page the visitor is reading is always among the sections (WordPress 1.1.0), unless two of
     * the page's sections are already there: a page's opening says what it is about, and a question the page answers
     * in other words ("How do I connect to the Wi-Fi?" on the Wi-Fi page) got nothing from it.
     *
     * @param list<int> $picked
     * @param array<int, array{doc_id: int, score: float}> $meta
     * @return list<int>
     */
    private function withPage(array $picked, int $pageDoc, array $meta, int $top): array
    {
        $sections = $this->index->docSections($pageDoc);
        if ($sections === []) {
            return $picked;
        }
        usort($sections, static fn (array $a, array $b): int => $a['section'] <=> $b['section']);
        $first = $sections[0]['id'];
        if (in_array($first, $picked, true)) {
            return $picked;
        }
        $fromPage = count(array_filter($picked, static fn (int $id): bool => ($meta[$id]['doc_id'] ?? 0) === $pageDoc));
        if ($fromPage >= self::PER_DOC) {
            return $picked;
        }
        array_splice($picked, min(2, count($picked)), 0, [$first]);

        return array_slice($picked, 0, $top);
    }

    /**
     * Whether the search found something worth passing: a section with at least half the question's words (in its
     * title, heading or text), or one close in meaning (cosine ≥ the scope's minimum), or the visitor's own page.
     *
     * @param list<int> $keyword section ids of the keyword search, best first
     */
    private function confident(string $query, array $keyword, int $pageDoc): bool
    {
        if ($pageDoc > 0) {
            return true;
        }
        if ($this->embedder !== null && $this->bestMeaning >= ($this->scope->minMeaning ?? SearchScope::MIN_MEANING)) {
            return true;
        }
        $words = Ranking::words($query);
        if ($keyword === []) {
            return false;
        }
        if ($words === []) {
            return true; // only short or common words: nothing to judge by
        }
        foreach ($this->index->fetch(array_slice($keyword, 0, 10)) as $r) {
            $hits = Ranking::hits($words, mb_strtolower($r['title'] . ' ' . $r['heading'] . ' ' . $r['text']));
            if ($hits / count($words) >= SearchScope::MIN_COVERAGE) {
                return true;
            }
        }

        return false;
    }

    /** The doc at the visitor's page address among the scope's docs (0: none, or no scoped index). */
    private function pageDocAt(?string $pageUrl): int
    {
        if ($pageUrl === null || $pageUrl === '' || ! $this->index instanceof ScopedKnowledgeIndex) {
            return 0;
        }
        $key = UrlRules::urlKey($pageUrl);

        return $key === '' ? 0 : (int) $this->index->docAt($key, $this->scope?->docIds());
    }

    /**
     * @template T of array{doc_id: int}
     * @param list<T> $rows
     * @return list<T> the rows of the scope's docs (for a plain index, which can't filter itself)
     */
    private function inScope(array $rows): array
    {
        $docs = $this->scope?->docs;
        if ($docs === null) {
            return $rows;
        }

        return array_values(array_filter($rows, static fn (array $r): bool => isset($docs[$r['doc_id']])));
    }

    /**
     * The operator's docs search: words as prefixes, keyword search only (no embedding call), the best section of
     * each doc.
     *
     * With a scope (0.4): only its docs, sections of the visitor's website and Answers first (the scope's weights).
     *
     * @return list<array{title: string, heading: string, url: string, snippet: string, type: string, doc_id: int}>
     */
    public function docs(string $query, int $top = 8, ?SearchScope $scope = null): array
    {
        $words = array_values(array_filter(
            array_map(static fn (string $w): string => trim($w, "'-."), preg_split('/\s+/u', mb_strtolower(Ranking::clean($query))) ?: []),
            static fn (string $w): bool => mb_strlen($w) >= 2
        ));
        if ($words === []) {
            return [];
        }
        if ($scope?->docs === []) {
            return [];
        }
        if ($scope !== null && $this->index instanceof ScopedKnowledgeIndex) {
            $rows = $this->index->prefixIn(array_slice($words, 0, 8), 60, $scope->docIds());
        } else {
            $rows = $this->index->prefix(array_slice($words, 0, 8), 60);
            $docs = $scope?->docs;
            if ($docs !== null) {
                $rows = array_values(array_filter($rows, static fn (array $r): bool => isset($docs[$r['doc_id']])));
            }
        }
        $avg = $this->index->averageLength();
        $ranked = [];
        foreach ($rows as $r) {
            $named = 0;
            foreach ($words as $w) {
                $named += (mb_stripos($r['title'], $w) !== false ? 2 : 0) + (mb_stripos($r['heading'], $w) !== false ? 1 : 0);
            }
            $r['rank'] = Ranking::normalised($r['score'], mb_strlen($r['text']), $avg) * (1 + $named) * ($scope?->weight($r['doc_id'], $r['doc_type']) ?? 1.0);
            $ranked[] = $r;
        }
        usort($ranked, static fn (array $a, array $b): int => $b['rank'] <=> $a['rank']);
        $out = [];
        $seen = [];
        foreach ($ranked as $r) {
            if (isset($seen[$r['doc_id']])) {
                continue;
            }
            $seen[$r['doc_id']] = true;
            $anchor = $r['anchor'];
            $out[] = [
                'title' => html_entity_decode($r['title'], ENT_QUOTES),
                'heading' => html_entity_decode($r['heading'], ENT_QUOTES),
                'url' => $r['url'] . ($r['url'] !== '' && $anchor !== '' && ! str_contains($r['url'], '#') ? '#' . rawurlencode($anchor) : ''),
                'snippet' => Ranking::snippet($r['text'], $words),
                'type' => $r['doc_type'],
                'doc_id' => $r['doc_id'],
            ];
            if (count($out) >= $top) {
                break;
            }
        }

        return $out;
    }

    /** @return array<int, array{doc_id: int, score: float}> */
    private function keyword(string $query, string $product, int $pageDoc): array
    {
        $rows = $this->index instanceof ScopedKnowledgeIndex && $this->scope !== null
            ? $this->index->keywordIn($query, self::POOL * 3, $this->scope->docIds())
            : $this->inScope($this->index->keyword($query, self::POOL * 3));
        $avg = $this->index->averageLength();
        foreach ($rows as &$row) {
            $row['score'] = Ranking::normalised($row['score'], $row['len'], $avg);
        }
        unset($row);

        return array_slice($this->ranked($rows, $product, $pageDoc), 0, self::POOL, true);
    }

    /** @return array<int, array{doc_id: int, score: float}> */
    private function semantic(string $query, string $product, int $pageDoc): array
    {
        if ($this->embedder === null) {
            return [];
        }
        $vectors = $this->embedder->embed([$query], 'query');
        if ($vectors === null || ! isset($vectors[0])) {
            return [];
        }
        $q = $vectors[0];
        $model = $this->embedder->model();
        $best = [];
        if ($this->index instanceof ScopedKnowledgeIndex && $this->scope !== null) {
            // the sign bits of every vector first (XOR + bit count), the exact cosine for the closest PREFILTER only
            $qBits = Vectors::bits($q);
            $docIds = $this->scope->docIds();
            $near = [];
            $after = 0;
            do {
                $batch = $this->index->bitsIn($model, $after, self::VECTOR_PAGE, $docIds);
                foreach ($batch as $row) {
                    $after = $row['id'];
                    $near[$row['id']] = Vectors::hamming($qBits, $row['bits']);
                }
                if (count($near) > self::PREFILTER * 4) {
                    asort($near);
                    $near = array_slice($near, 0, self::PREFILTER, true);
                }
            } while (count($batch) === self::VECTOR_PAGE);
            asort($near);
            $ids = array_map('intval', array_keys(array_slice($near, 0, self::PREFILTER, true)));
            foreach ($ids === [] ? [] : $this->index->vectorsById($model, $ids) as $row) {
                $best[] = ['id' => $row['id'], 'doc_id' => $row['doc_id'], 'doc_type' => $row['doc_type'], 'product' => $row['product'], 'score' => Vectors::dot($q, $row['embedding'])];
            }
            usort($best, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);
            $best = array_slice($best, 0, self::POOL * 2);
        } else {
            $after = 0;
            do { // in pages, so memory stays small however big the index is
                $batch = $this->index->vectors($model, $after, self::VECTOR_PAGE);
                foreach ($batch as $row) {
                    $after = $row['id'];
                }
                foreach ($this->inScope($batch) as $row) {
                    $best[] = ['id' => $row['id'], 'doc_id' => $row['doc_id'], 'doc_type' => $row['doc_type'], 'product' => $row['product'], 'score' => Vectors::dot($q, $row['embedding'])];
                }
                usort($best, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);
                $best = array_slice($best, 0, self::POOL * 2);
            } while (count($batch) === self::VECTOR_PAGE);
        }
        $this->bestMeaning = $best === [] ? 0.0 : (float) $best[0]['score'];

        return array_slice($this->ranked($best, $product, $pageDoc, self::MEANING_TRUST), 0, self::POOL, true);
    }

    /**
     * @param list<array{id: int, doc_id: int, doc_type: string, product: string, score: float}|array<string, mixed>> $rows
     * @return array<int, array{doc_id: int, score: float}>
     */
    private function ranked(array $rows, string $product, int $pageDoc, float $trustPower = 1.0): array
    {
        $out = [];
        foreach ($rows as $row) {
            $onPage = $pageDoc > 0 && (int) $row['doc_id'] === $pageDoc ? self::ON_PAGE : 1.0;
            $trust = ($this->scope?->weight((int) $row['doc_id'], (string) $row['doc_type']) ?? 1.0) ** $trustPower;
            $out[(int) $row['id']] = ['doc_id' => (int) $row['doc_id'], 'score' => (float) $row['score'] * Ranking::weight((string) $row['product'], (string) $row['doc_type'], $product) * $onPage * $trust];
        }
        uasort($out, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return $out;
    }

    /**
     * A page's price sections: its price cards (up to PAGE_CARDS), else the two sections with at least two amounts
     * sharing the most words with the question.
     *
     * @return list<int>
     */
    private function pagePrices(int $docId, string $query): array
    {
        $words = Ranking::words($query);
        $cards = [];
        $prose = [];
        foreach ($this->index->docSections($docId) as $row) {
            $text = $row['text'];
            $amounts = (int) preg_match_all('/[$€£]\s?\d/u', $text);
            if (Chunker::cardTitle($text) !== null) {
                $cards[$row['id']] = ['section' => $row['section'], 'text' => $text];
            } elseif ($amounts >= 2) {
                $prose[$row['id']] = Ranking::hits($words, mb_strtolower($row['heading'] . ' ' . $text)) * 100 + min(99, $amounts);
            }
        }
        if ($cards !== []) {
            return array_slice(Ranking::priceCards($cards, $query), 0, self::PAGE_CARDS);
        }
        arsort($prose);

        return array_slice(array_keys($prose), 0, 2);
    }

    /**
     * The policy sections sharing the most words with the question (a heading counts three times), best first.
     *
     * @return list<int>
     */
    private function policySections(string $query): array
    {
        $words = Ranking::words($query, ['policy', 'policies', 'terms', 'conditions']);
        $scored = [];
        $sections = $this->index instanceof ScopedKnowledgeIndex && $this->scope !== null
            ? $this->index->policySectionsIn($this->scope->docIds())
            : $this->inScope($this->index->policySections());
        foreach ($sections as $row) {
            $score = 3 * Ranking::hits($words, mb_strtolower($row['heading'] . ' ' . $row['title'])) + Ranking::hits($words, mb_strtolower($row['text']));
            if ($score > 0 || $words === []) {
                $scored[$row['id']] = $score;
            }
        }
        arsort($scored);

        return array_slice(array_keys($scored), 0, self::POLICY_SECTIONS);
    }

    /**
     * @param list<int> $ids in rank order
     * @return list<array<string, mixed>>
     */
    private function rows(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $byId = [];
        foreach ($this->index->fetch($ids) as $r) {
            $byId[$r['id']] = [
                'doc_id' => $r['doc_id'],
                'section' => $r['section'],
                'title' => $r['title'],
                'heading' => $r['heading'],
                'url' => $r['url'],
                'text' => $r['text'],
                'doc_type' => $r['doc_type'],
                'product' => $r['product'],
                'modified' => $r['modified'],
            ];
            if ($this->scope !== null) {
                $byId[$r['id']]['trust'] = $this->scope->trust($r['doc_id'], $r['doc_type']);
                $byId[$r['id']]['read'] = $this->scope->read($r['doc_id']);
            }
        }

        return array_values(array_filter(array_map(static fn (int $id): ?array => $byId[$id] ?? null, $ids)));
    }
}
