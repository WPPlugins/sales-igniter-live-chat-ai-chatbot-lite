<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ports;

/**
 * A knowledge index that can search part of itself (0.4): the docs one website's AI may use (its own content, its
 * Answers, the websites and pages added to it), and that keeps the sign bits of each vector for the retriever's
 * prefilter (`Knowledge\Vectors::bits`). `Knowledge\HybridRetriever` uses these methods when it is given a
 * `Knowledge\SearchScope`; a plain `KnowledgeIndex` keeps working without a scope, as in 0.3.
 *
 * `$docIds` null means every doc; an empty list means none. Excluded sections are never returned, as in the parent.
 */
interface ScopedKnowledgeIndex extends KnowledgeIndex
{
    /**
     * `keyword()` within some docs.
     *
     * @param list<int>|null $docIds
     * @return list<array{id: int, doc_id: int, doc_type: string, product: string, len: int, score: float}>
     */
    public function keywordIn(string $query, int $limit, ?array $docIds): array;

    /**
     * `prefix()` within some docs.
     *
     * @param list<string> $words
     * @param list<int>|null $docIds
     * @return list<array{id: int, doc_id: int, doc_type: string, url: string, anchor: string, title: string, heading: string, text: string, score: float}>
     */
    public function prefixIn(array $words, int $limit, ?array $docIds): array;

    /**
     * A page of the sign bits of one model's vectors (128 bytes for 1,024 numbers), ids above $afterId ascending.
     * A platform may store the bits next to the vector or compute them from it.
     *
     * @param list<int>|null $docIds
     * @return list<array{id: int, doc_id: int, bits: string}>
     */
    public function bitsIn(string $model, int $afterId, int $limit, ?array $docIds): array;

    /**
     * The vectors of some sections (any order), for the exact cosine after the prefilter.
     *
     * @param list<int> $ids
     * @return list<array{id: int, doc_id: int, doc_type: string, product: string, embedding: string}>
     */
    public function vectorsById(string $model, array $ids): array;

    /**
     * `policySections()` within some docs.
     *
     * @param list<int>|null $docIds
     * @return list<array{id: int, doc_id: int, title: string, heading: string, text: string}>
     */
    public function policySectionsIn(?array $docIds): array;

    /**
     * The doc at a page address (`Sources\Crawl\UrlRules::urlKey`) among some docs, or null: the visitor's page, found
     * by its address on any website.
     *
     * @param list<int>|null $docIds
     */
    public function docAt(string $urlKey, ?array $docIds): ?int;
}
