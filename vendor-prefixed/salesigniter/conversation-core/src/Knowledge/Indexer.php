<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Knowledge;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Silc\Vendor\SalesIgniter\ConversationCore\Ports\KnowledgeIndex;

/**
 * Keeps one doc's sections in the knowledge index in step with its content (lifted from the WordPress live chat in
 * 0.3): the HTML is cut into sections (`Chunker`), each keyed by a hash of title + heading + text, so unchanged
 * sections keep their vector and a re-index costs only the changed text. New sections are embedded now
 * (`$embed`), or later in batches by `embedMissing()`.
 *
 * The platform decides which docs exist and when they change (WordPress `save_post`, Shopify webhooks and a nightly
 * sync) and gives each an int id.
 */
final class Indexer
{
    public function __construct(
        private readonly KnowledgeIndex $index,
        private readonly ?Embedder $embedder = null,
        private readonly Chunker $chunker = new Chunker(),
    ) {
    }

    /**
     * @param string|null $excludedReason indexed but not used (stale, switched off), shown to the merchant
     * @return array{chunks: int, embedded: int}
     */
    public function index(
        int $docId,
        string $docType,
        string $title,
        string $url,
        string $html,
        string $product = '',
        ?DateTimeInterface $modified = null,
        ?string $excludedReason = null,
        bool $embed = true,
    ): array {
        $r = $this->indexSections($docId, $docType, $title, $url, $this->chunker->chunks($html), $product, $modified, $excludedReason, $embed);

        return ['chunks' => $r['chunks'], 'embedded' => $r['embedded']];
    }

    /**
     * Writes a doc's sections as they are given (0.4: the sources pipeline cuts and checks them first), each keyed by
     * a hash of title + heading + text so an unchanged section keeps its vector.
     *
     * @param list<array{heading: string, anchor: string, text: string}> $chunks
     * @param array<int, string> $held section index (0-based) => why it is held (stored, never used until allowed)
     * @return array{chunks: int, embedded: int, chars: int}
     */
    public function indexSections(
        int $docId,
        string $docType,
        string $title,
        string $url,
        array $chunks,
        string $product = '',
        ?DateTimeInterface $modified = null,
        ?string $excludedReason = null,
        bool $embed = true,
        array $held = [],
    ): array {
        $model = $this->embedder?->model() ?? '';
        $kept = $model !== '' ? $this->index->embeddingsOf($docId, $model) : [];
        $title = trim(html_entity_decode(strip_tags($title), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $at = $modified !== null ? DateTimeImmutable::createFromInterface($modified)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s') : null;
        $rows = [];
        $chars = 0;
        foreach (array_values($chunks) as $i => $chunk) {
            $hash = hash('sha256', $title . "\n" . $chunk['heading'] . "\n" . $chunk['text']);
            $chars += mb_strlen($chunk['text']);
            $rows[] = [
                'section' => $i + 1,
                'doc_type' => $docType,
                'url' => $url . ($url !== '' && $chunk['anchor'] !== '' && ! str_contains($url, '#') ? '#' . $chunk['anchor'] : ''), // a file has no address: no "#anchor" alone
                'anchor' => mb_substr($chunk['anchor'], 0, 191),
                'title' => mb_substr($title, 0, 255),
                'heading' => mb_substr($chunk['heading'], 0, 255),
                'product' => mb_substr($product, 0, 64),
                'text' => $chunk['text'],
                'content_hash' => $hash,
                'embedding' => $kept[$hash] ?? null,
                'embed_model' => isset($kept[$hash]) ? $model : null,
                'modified' => $at,
                'excluded_reason' => $excludedReason ?? ($held[$i] ?? null),
            ];
        }
        $embedded = 0;
        $missing = array_keys(array_filter($rows, static fn (array $r): bool => $r['embedding'] === null));
        if ($embed && $this->embedder !== null && $missing !== []) {
            $vectors = $this->embedder->embed(array_map(static fn (int $i): string => self::embedText($rows[$i]['title'], $rows[$i]['heading'], $rows[$i]['text']), $missing));
            $new = [];
            foreach ($vectors ?? [] as $n => $vector) {
                $new[$missing[$n]] = $vector;
            }
            $rows = array_map(static fn (int $i, array $r): array => isset($new[$i]) ? array_replace($r, ['embedding' => $new[$i], 'embed_model' => $model]) : $r, array_keys($rows), $rows);
            $embedded = count($new);
        }
        $this->index->replaceDoc($docId, $rows);

        return ['chunks' => count($rows), 'embedded' => $embedded, 'chars' => $chars];
    }

    public function chunker(): Chunker
    {
        return $this->chunker;
    }

    public function remove(int $docId): int
    {
        return $this->index->removeDoc($docId);
    }

    /** Embeds up to $limit sections still without a vector of the current model; returns how many were done. */
    public function embedMissing(int $limit = Embedder::BATCH): int
    {
        if ($this->embedder === null) {
            return 0;
        }
        $model = $this->embedder->model();
        $rows = $this->index->missingEmbeddings($model, $limit);
        if ($rows === []) {
            return 0;
        }
        $vectors = $this->embedder->embed(array_map(static fn (array $r): string => self::embedText($r['title'], $r['heading'], $r['text']), $rows));
        if ($vectors === null) {
            return 0;
        }
        foreach ($vectors as $n => $vector) {
            $this->index->storeEmbedding($rows[$n]['id'], $model, $vector);
        }

        return count($vectors);
    }

    /** What is embedded for a section: the doc title and heading give the text its context. */
    public static function embedText(string $title, string $heading, string $text): string
    {
        return trim($title . ($heading !== '' ? ' — ' . $heading : '') . "\n" . $text);
    }
}
