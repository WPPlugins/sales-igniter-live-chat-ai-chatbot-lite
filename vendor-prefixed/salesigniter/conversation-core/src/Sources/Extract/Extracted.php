<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Sources\Extract;

/**
 * What the extractor found on a page (0.4): its cleaned title and main content (plain HTML for the chunker), the
 * page's own rules (noindex, noai, TDM reservation), its canonical address, the links on it, and flags.
 */
final class Extracted
{
    /** @param list<string> $links absolute, without fragments */
    public function __construct(
        public readonly string $title,
        public readonly string $html,
        public readonly int $textLength,
        public readonly ?string $canonical = null,
        public readonly string $lang = '',
        public readonly string $siteName = '',
        public readonly array $links = [],
        public readonly bool $noindex = false,
        public readonly bool $nofollow = false,
        public readonly bool $noai = false,
        public readonly bool $tdmReserved = false,
        public readonly bool $needsBrowser = false,
        public readonly int $hidden = 0,
        public readonly int $faq = 0,
        public readonly int $products = 0,
        public readonly bool $hasPrice = false,
        public readonly ?string $modified = null,
        public readonly int $personalRemoved = 0,
    ) {
    }

    /** The page opts out of AI use (`noai`, or a TDM reservation). */
    public function optsOut(): bool
    {
        return $this->noai || $this->tdmReserved;
    }
}
