<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ports;

/**
 * The AI's knowledge index (0.3): sections of the platform's docs (help pages, products, policies, articles) with
 * their text and, when embeddings are on, a vector. The platform stores it in its own table and runs the keyword
 * search with its database (MySQL FULLTEXT, Postgres full-text); the core's `Knowledge\HybridRetriever` fuses that
 * with the vectors and picks the sections, `Knowledge\Indexer` keeps a doc's sections in step.
 *
 * A doc is an int id the platform chooses (a WordPress post id, a row of the Shopify app's docs table). Rows a
 * method returns are arrays with the keys its docblock names; excluded sections (stale or switched off) are never
 * returned by the read methods.
 */
interface KnowledgeIndex
{
    /**
     * Keyword search for a plain-words query, best first.
     *
     * @return list<array{id: int, doc_id: int, doc_type: string, product: string, len: int, score: float}>
     */
    public function keyword(string $query, int $limit): array;

    /**
     * Word-start search for the operator's docs search ("depo" finds deposits), best first.
     *
     * @param list<string> $words
     * @return list<array{id: int, doc_id: int, doc_type: string, url: string, anchor: string, title: string, heading: string, text: string, score: float}>
     */
    public function prefix(array $words, int $limit): array;

    /**
     * A page of the stored vectors of one model, ids above $afterId in ascending order.
     *
     * @return list<array{id: int, doc_id: int, doc_type: string, product: string, embedding: string}>
     */
    public function vectors(string $model, int $afterId, int $limit): array;

    /** The average section length in characters (for BM25-style length normalisation). */
    public function averageLength(): float;

    /**
     * The sections of one doc.
     *
     * @return list<array{id: int, section: int, heading: string, text: string}>
     */
    public function docSections(int $docId): array;

    /**
     * The sections of the docs the platform counts as policy pages (refunds, terms, privacy, shipping).
     *
     * @return list<array{id: int, doc_id: int, title: string, heading: string, text: string}>
     */
    public function policySections(): array;

    /**
     * Full rows by section id (any order; the retriever puts them back in rank order).
     *
     * @param list<int> $ids
     * @return list<array{id: int, doc_id: int, section: int, doc_type: string, url: string, title: string, heading: string, product: string, text: string, modified: ?string}>
     */
    public function fetch(array $ids): array;

    /** How many sections are searchable. */
    public function count(): int;

    /**
     * The stored vectors of one doc's sections for one model, by content hash (kept when the text is unchanged).
     *
     * @return array<string, string> content hash => packed vector
     */
    public function embeddingsOf(int $docId, string $model): array;

    /**
     * Replaces one doc's sections in one transaction.
     *
     * @param list<array{section: int, doc_type: string, url: string, anchor: string, title: string, heading: string, product: string, text: string, content_hash: string, embedding: ?string, embed_model: ?string, modified: ?string, excluded_reason: ?string}> $rows
     */
    public function replaceDoc(int $docId, array $rows): void;

    /** Removes one doc's sections; returns how many went. */
    public function removeDoc(int $docId): int;

    /**
     * Sections still without a vector of this model.
     *
     * @return list<array{id: int, title: string, heading: string, text: string}>
     */
    public function missingEmbeddings(string $model, int $limit): array;

    public function storeEmbedding(int $id, string $model, string $vector): void;
}
