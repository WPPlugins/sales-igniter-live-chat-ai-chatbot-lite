<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Knowledge;

use Silc\Vendor\SalesIgniter\ConversationCore\Sources\Trust;

/**
 * What one search may use and how it weighs it (0.4; WordPress 1.1.0's set scope, own-site weight and twins, lifted):
 * - `$docs`: the docs this website's AI may use, each with its trust (Answers, the store's own content, an added
 *   website, a single page), the website it comes from (a platform's site id, 0 for an added website) and when it was
 *   read; docs not listed are left out. Null: every doc, trust from its type ("answer" docs are Answers, the rest the
 *   store's own).
 * - `$ownSite`: the visitor's website: its sections count ×1.2, and of two twin sections its copy is passed.
 * - `$twinNames`: website and product names replaced before twins are compared ("Sales Igniter Chat" vs "Sales
 *   Igniter Live Chat"), lower case.
 * - `$pageUrl`: the visitor's page, matched by its address among the docs (any website).
 * - The confidence check (`$confidence`): with no section that covers the question's words and no section close in
 *   meaning (cosine ≥ `$minMeaning`), nothing is passed, so the AI says it doesn't know and offers a person.
 */
final class SearchScope
{
    public const MIN_MEANING = 0.35;

    /** Share of the question's words one section must have for a keyword match to count as confident. */
    public const MIN_COVERAGE = 0.5;

    /**
     * @param array<int, array{trust?: string, site?: int, read?: ?string}>|null $docs doc id => trust, website, read date
     * @param list<string> $twinNames
     */
    public function __construct(
        public readonly ?array $docs = null,
        public readonly ?int $ownSite = null,
        public readonly array $twinNames = [],
        public readonly ?string $pageUrl = null,
        public readonly bool $confidence = true,
        public readonly float $minMeaning = self::MIN_MEANING,
    ) {
    }

    /** @return list<int>|null */
    public function docIds(): ?array
    {
        return $this->docs === null ? null : array_map('intval', array_keys($this->docs));
    }

    public function trust(int $docId, string $docType = ''): string
    {
        $trust = $this->docs[$docId]['trust'] ?? null;
        if (is_string($trust) && isset(Trust::WEIGHTS[$trust])) {
            return $trust;
        }

        return $docType === 'answer' ? Trust::ANSWER : Trust::OWN;
    }

    public function site(int $docId): int
    {
        return (int) ($this->docs[$docId]['site'] ?? 0);
    }

    public function read(int $docId): ?string
    {
        $read = $this->docs[$docId]['read'] ?? null;

        return is_string($read) && $read !== '' ? $read : null;
    }

    /** The weight of a doc's sections: its trust, ×1.2 when it is on the visitor's website. */
    public function weight(int $docId, string $docType = ''): float
    {
        $w = Trust::weight($this->trust($docId, $docType));
        if ($this->ownSite !== null && $this->ownSite > 0 && $this->site($docId) === $this->ownSite) {
            $w *= Trust::OWN_SITE;
        }

        return $w;
    }
}
