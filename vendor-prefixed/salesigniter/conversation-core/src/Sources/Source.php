<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Sources;

use DateTimeImmutable;

/**
 * A knowledge source (0.4): a website the merchant added (read whole: its WordPress API when it has an open one,
 * otherwise a sitemap-first crawl), a single page, the merchant's Answers, or an uploaded file. The platform keeps it
 * (`Ports\SourceStore`); the crawler updates its status, counts and state.
 *
 * No ownership check anywhere (2026-10-17): any website may be added and read whole, within `maxPages` and the
 * platform's plan caps. robots.txt and the AI opt-outs are obeyed on every crawl.
 */
final class Source
{
    public const WEBSITE = 'website';

    public const PAGE = 'page';

    public const ANSWERS = 'answers';

    public const FILE = 'file';

    /** Read the whole website, or only under a path (`rules.path`). */
    public const WHOLE = 'whole';

    public const SECTION = 'section';

    // statuses the merchant sees
    public const NEW = 'new';

    public const CRAWLING = 'crawling';

    public const READY = 'ready';

    public const FAILING = 'failing';

    public const PAUSED = 'paused';

    public const BLOCKED = 'blocked';

    public const NEEDS_BROWSER = 'needs_browser';

    /** Weekly by default; daily on the top Shopify plan. */
    public const WEEKLY = 'weekly';

    public const DAILY = 'daily';

    /** The default page cap of one website (decision 12: 3,000 indexed pages; a platform filter changes it). */
    public const MAX_PAGES = 3000;

    /**
     * @param array{path?: string, include?: list<string>, exclude?: list<string>, pdf?: bool} $rules
     *        `path`: only URLs under it (mode SECTION); `include` / `exclude`: `*` patterns on the path; `pdf`: linked PDFs too
     * @param array<string, mixed> $state the crawler's own memory (robots.txt, sitemaps, API root, last request, re-crawls)
     */
    public function __construct(
        public int $id,
        public string $kind,
        public string $url = '',
        public string $name = '',
        public int $siteId = 0,
        public string $mode = self::WHOLE,
        public array $rules = [],
        public int $maxPages = self::MAX_PAGES,
        public string $every = self::WEEKLY,
        public bool $enabled = true,
        public string $status = self::NEW,
        public string $detail = '',
        public int $failures = 0,
        public ?DateTimeImmutable $lastCrawl = null,
        public ?DateTimeImmutable $nextCrawl = null,
        public array $state = [],
    ) {
    }

    /** @param array{path?: string, include?: list<string>, exclude?: list<string>, pdf?: bool} $rules */
    public static function website(string $url, int $siteId = 0, string $name = '', string $mode = self::WHOLE, array $rules = []): self
    {
        return new self(0, self::WEBSITE, $url, $name, $siteId, $mode, $rules);
    }

    public static function page(string $url, int $siteId = 0, string $name = ''): self
    {
        return new self(0, self::PAGE, $url, $name, $siteId, self::WHOLE, [], 1);
    }

    public static function answers(int $siteId = 0, string $name = 'Answers'): self
    {
        return new self(0, self::ANSWERS, '', $name, $siteId, self::WHOLE, [], 100000);
    }

    /** The uploaded files of a website (0.4.2): one doc a file, at most `$maxFiles`. */
    public static function files(int $siteId = 0, string $name = 'Files', int $maxFiles = 500): self
    {
        return new self(0, self::FILE, '', $name, $siteId, self::WHOLE, [], $maxFiles);
    }

    public function trust(): string
    {
        return Trust::ofKind($this->kind);
    }

    /** Whether this source is fetched from the web (websites and single pages). */
    public function crawled(): bool
    {
        return $this->kind === self::WEBSITE || $this->kind === self::PAGE;
    }

    /** The host key of the start address (`UrlRules::hostKey`). */
    public function host(): string
    {
        return Crawl\UrlRules::hostKey($this->url);
    }
}
