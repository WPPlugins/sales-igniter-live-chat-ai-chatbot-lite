<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Sources;

/**
 * How far the AI trusts a source (0.4; the sources plan §9 "Order of trust", with the owner's 2026-10-17 change: no
 * ownership check, so a registered Site and a website the merchant adds count the same).
 *
 * | Trust    | What                                                   | Weight | Prices quoted |
 * |----------|--------------------------------------------------------|--------|---------------|
 * | `answer` | the merchant's own Answers (Q&A)                       | ×1.4   | yes           |
 * | `own`    | the platform's own content (posts, products, policies) | ×1.0   | yes           |
 * | `site`   | a registered Site or an added website, read whole      | ×1.0   | yes           |
 * | `page`   | a single page from another website ("Other site")      | ×0.7   | never         |
 *
 * On top, the sections of the website the visitor is on get ×1.2 (`OWN_SITE`), whatever their trust. Live facts and
 * tool results are not sources: they always come first in the prompt and always win.
 */
final class Trust
{
    public const ANSWER = 'answer';

    public const OWN = 'own';

    public const SITE = 'site';

    public const PAGE = 'page';

    /** The visitor's own website. */
    public const OWN_SITE = 1.2;

    public const WEIGHTS = [self::ANSWER => 1.4, self::OWN => 1.0, self::SITE => 1.0, self::PAGE => 0.7];

    /** Prompt order: when sources disagree, the AI follows the one listed first. */
    public const ORDER = [self::ANSWER => 0, self::OWN => 1, self::SITE => 2, self::PAGE => 3];

    public const LABELS = [self::ANSWER => 'Your answer', self::OWN => 'Your website', self::SITE => 'Website', self::PAGE => 'Other site'];

    /** The label of a file the business uploaded (0.4.2): trusted as its own website, named as a file. */
    public const FILE_LABEL = 'Your file';

    /** The doc type of an uploaded file's sections (`Files::DOC_TYPE`). */
    public const FILE_DOC_TYPE = 'file';

    public static function weight(string $trust): float
    {
        return self::WEIGHTS[$trust] ?? 1.0;
    }

    public static function order(string $trust): int
    {
        return self::ORDER[$trust] ?? 1;
    }

    /** Whether amounts from this trust may be quoted (safety layer 6: never a price from another site's single page). */
    public static function quotesPrices(string $trust): bool
    {
        return $trust !== self::PAGE;
    }

    /** The trust a source kind gets. */
    public static function ofKind(string $kind): string
    {
        return match ($kind) {
            Source::ANSWERS => self::ANSWER,
            Source::PAGE => self::PAGE,
            Source::WEBSITE => self::SITE,
            default => self::OWN, // platform content, files the merchant uploads
        };
    }

    /**
     * The label the prompt shows for a source ("Other site: docs.example.com, read 2026-10-01").
     */
    public static function label(string $trust, string $host = '', ?string $fetched = null): string
    {
        $label = self::LABELS[$trust] ?? self::LABELS[self::OWN];
        if ($host !== '' && ($trust === self::SITE || $trust === self::PAGE)) {
            $label .= ': ' . $host;
        }
        if ($fetched !== null && $fetched !== '' && ($trust === self::SITE || $trust === self::PAGE)) {
            $label .= ', read ' . substr($fetched, 0, 10);
        }

        return $label;
    }
}
