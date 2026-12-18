<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Sources\Extract;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Silc\Vendor\SalesIgniter\ConversationCore\Sources\Crawl\UrlRules;
use Silc\Vendor\SalesIgniter\ConversationCore\Sources\Safety;
use Silc\Vendor\SalesIgniter\ConversationCore\Sources\Trust;

/**
 * Reads a web page the way a visitor sees it (0.4, the sources plan §4 "Extractor"):
 * - the page's rules: `<meta name="robots">` (or one naming our bot) and `X-Robots-Tag` for noindex, nofollow and
 *   noai; `tdm-reservation` (meta or header); the canonical address;
 * - the main content: `<main>` / `[role=main]`, else the one `<article>`, else the page without its boilerplate
 *   (navigation, site header and footer, sidebars, forms and buttons, cookie and newsletter banners, share bars);
 *   hidden text out (safety layer 1);
 * - the title without the " | Site name" part, the first heading dropped when it repeats it;
 * - JSON-LD `FAQPage` questions as ready-made sections, `Product` name, description and price (flagged);
 * - "needs a browser": almost no text, with an empty app root or a large script bundle;
 * - safety layer 7 for single pages from other websites (email addresses and phone numbers out).
 */
final class Extractor
{
    /** Our product token: the name robots rules address us by. */
    public const AGENT = 'SalesIgniterChatBot';

    /** Below this many characters of text a page may need a browser to show its content. */
    public const MIN_TEXT = 200;

    public const MAX_LINKS = 2000;

    private const BOILERPLATE_TAGS = ['nav', 'aside', 'form', 'button', 'dialog', 'menu'];

    private const BOILERPLATE_ROLES = ['navigation', 'banner', 'contentinfo', 'complementary', 'search', 'dialog', 'alertdialog', 'menu', 'menubar', 'toolbar'];

    /** Class or id words of banners, popups and share bars (dropped when short). */
    private const BANNER_HINT = '/(?:^|[\s_-])(?:cookie|cookies|consent|gdpr|ccpa|newsletter|subscribe|popup|pop-up|modal|share|sharing|social|skip-link|skip-to|announcement-bar|promo-bar|back-to-top|wpcf7|search-form)(?:$|[\s_-])/i';

    /** Class or id words of navigation (dropped when mostly links). */
    private const NAV_HINT = '/(?:^|[\s_-])(?:nav|navbar|navigation|menu|sidebar|breadcrumb|breadcrumbs|toc|table-of-contents|pagination|pager|related|footer|header|site-header|site-footer|masthead|topbar)(?:$|[\s_-])/i';

    /**
     * @param array<string, string> $headers the answer's headers, lower-case names
     * @param string $siteName the website's name when known (to cut it from titles)
     */
    public function extract(string $html, string $url, array $headers = [], string $trust = Trust::SITE, string $siteName = ''): Extracted
    {
        $robotsHeader = self::robotsHeader($headers['x-robots-tag'] ?? '');
        $tdmHeader = trim($headers['tdm-reservation'] ?? '') === '1';
        $charset = preg_match('/charset\s*=\s*["\']?([a-z0-9_-]+)/i', $headers['content-type'] ?? '', $m) === 1 ? $m[1] : '';
        $doc = Html::load($html, $charset);
        if ($doc === null) {
            return $this->fallback($html, $url, $trust, $robotsHeader, $tdmHeader);
        }
        $xp = new DOMXPath($doc);

        // the page's own rules and names
        $robots = $robotsHeader;
        foreach ($xp->query('//meta[@name]') ?: [] as $meta) {
            if (! $meta instanceof DOMElement) {
                continue;
            }
            $name = strtolower(trim($meta->getAttribute('name')));
            if ($name === 'robots' || $name === strtolower(self::AGENT)) {
                $robots = array_merge($robots, self::directives($meta->getAttribute('content')));
            } elseif ($name === 'tdm-reservation' && trim($meta->getAttribute('content')) === '1') {
                $tdmHeader = true;
            }
        }
        $base = $url;
        $baseEl = self::first($xp, '//base[@href]');
        if ($baseEl instanceof DOMElement) {
            $base = UrlRules::absolute($baseEl->getAttribute('href'), $url);
        }
        $canonical = null;
        foreach ($xp->query('//link[@rel][@href]') ?: [] as $link) {
            if ($link instanceof DOMElement && in_array('canonical', preg_split('/\s+/', strtolower($link->getAttribute('rel'))) ?: [], true)) {
                $canonical = UrlRules::normalise(UrlRules::absolute($link->getAttribute('href'), $base));
                break;
            }
        }
        $property = static function (string $name) use ($xp): string {
            $el = self::first($xp, '//meta[@property="' . $name . '" or @name="' . $name . '"][@content]');

            return $el !== null ? trim($el->getAttribute('content')) : '';
        };
        $siteName = $siteName !== '' ? $siteName : html_entity_decode($property('og:site_name'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $titleEl = self::first($xp, '//title');
        $rawTitle = $titleEl !== null ? trim((string) preg_replace('/\s+/u', ' ', (string) $titleEl->textContent)) : '';
        if ($rawTitle === '') {
            $rawTitle = $property('og:title');
        }
        $htmlEl = $doc->documentElement;
        $lang = $htmlEl instanceof DOMElement ? strtolower(substr(trim($htmlEl->getAttribute('lang')), 0, 12)) : '';

        // structured data, scripts and links, before anything is removed
        $ld = [];
        $scriptBytes = 0;
        foreach ($xp->query('//script') ?: [] as $script) {
            if (! $script instanceof DOMElement) {
                continue;
            }
            $type = strtolower(trim($script->getAttribute('type')));
            if ($type === 'application/ld+json') {
                $ld[] = (string) $script->textContent;
            } elseif ($type === '' || str_contains($type, 'javascript') || $type === 'module') {
                $scriptBytes += strlen((string) $script->textContent) + ($script->hasAttribute('src') ? 30000 : 0);
            }
        }
        $data = JsonLd::read($ld);
        $links = [];
        foreach ($xp->query('//a[@href]') ?: [] as $a) {
            if (! $a instanceof DOMElement || in_array('nofollow', preg_split('/\s+/', strtolower($a->getAttribute('rel'))) ?: [], true)) {
                continue;
            }
            $abs = UrlRules::normalise(UrlRules::absolute($a->getAttribute('href'), $base));
            if ($abs !== null) {
                $links[$abs] = true;
                if (count($links) >= self::MAX_LINKS) {
                    break;
                }
            }
        }
        $noscript = '';
        foreach ($xp->query('//noscript') ?: [] as $n) {
            $noscript .= ' ' . (string) $n->nodeValue;
        }
        $appRoot = self::first($xp, '//*[@id="root" or @id="app" or @id="__next" or @id="__nuxt" or @id="___gatsby" or @id="svelte" or @data-reactroot or @ng-app or @ng-version]');

        // the main content
        $main = $this->main($xp, $doc);
        $h1 = null;
        $firstH1 = $main !== null ? self::first($xp, './/h1', $main) : null;
        $title = self::title($rawTitle, $siteName);
        if ($firstH1 !== null) {
            $h1 = trim((string) preg_replace('/\s+/u', ' ', Html::text($firstH1)));
            if ($title === '' && $h1 !== '') {
                $title = $h1;
            }
            if ($h1 !== '' && self::same($h1, $title)) {
                $firstH1->parentNode?->removeChild($firstH1);
            }
        }
        $hidden = 0;
        $body = $main !== null ? Html::serialize($main, fn (DOMElement $el): bool => $this->boilerplate($el), $hidden) : '';
        $body = (string) preg_replace(Safety::INVISIBLE, '', Safety::stripShortcodes($body));
        $text = self::visible($body);

        // FAQ and products from JSON-LD, when the page doesn't already say them
        $hasPrice = false;
        foreach ($data['faq'] as $qa) {
            if (mb_stripos($text, mb_substr($qa['q'], 0, 60)) === false) {
                $body .= '<h2>' . self::esc($qa['q']) . '</h2><p>' . nl2br(self::esc($qa['a']), false) . '</p>';
            }
        }
        foreach ($data['products'] as $p) {
            $line = trim(($p['currency'] !== '' ? $p['currency'] . ' ' : '') . $p['price']);
            $hasPrice = $hasPrice || $p['price'] !== '';
            $add = '';
            if (mb_stripos($text, mb_substr($p['name'], 0, 60)) === false || ($p['description'] !== '' && mb_stripos($text, mb_substr($p['description'], 0, 60)) === false)) {
                $add .= '<p>' . self::esc($p['name'] . ($p['description'] !== '' ? ': ' . $p['description'] : '')) . '</p>';
            }
            if ($line !== '' && ! str_contains($text, $p['price'])) {
                $add .= '<p>' . self::esc('Price: ' . $line . ($p['availability'] !== '' ? ' (' . $p['availability'] . ')' : '')) . '</p>';
            }
            if ($add !== '') {
                $body .= '<h2>' . self::esc($p['name']) . '</h2>' . $add;
            }
        }
        $hasPrice = $hasPrice || preg_match('/[$€£]\s?\d/u', $text) === 1;

        // layer 7: no personal data from other websites' single pages
        $removed = 0;
        if ($trust === Trust::PAGE) {
            $body = self::mapText($body, static function (string $t) use (&$removed): string {
                $r = Safety::personalData($t, Trust::PAGE);
                $removed += $r['removed'];

                return $r['text'];
            });
        }
        $length = mb_strlen(self::visible($body));
        $needsBrowser = $length < self::MIN_TEXT && ($appRoot !== null || $scriptBytes > 100000 || preg_match('/enable\s+javascript|javascript\s+(?:is\s+)?(?:required|disabled)|needs?\s+javascript/i', $noscript) === 1);
        $modified = $data['modified'] ?? null;
        foreach (['article:modified_time', 'og:updated_time'] as $prop) {
            $modified ??= $property($prop) !== '' ? $property($prop) : null;
        }
        $modified ??= ($headers['last-modified'] ?? '') !== '' ? $headers['last-modified'] : null;

        return new Extracted(
            title: $title !== '' ? $title : self::fromPath($url),
            html: $body,
            textLength: $length,
            canonical: $canonical,
            lang: $lang,
            siteName: $siteName,
            links: array_keys($links),
            noindex: in_array('noindex', $robots, true) || in_array('none', $robots, true),
            nofollow: in_array('nofollow', $robots, true) || in_array('none', $robots, true),
            noai: in_array('noai', $robots, true),
            tdmReserved: $tdmHeader,
            needsBrowser: $needsBrowser,
            hidden: $hidden,
            faq: count($data['faq']),
            products: count($data['products']),
            hasPrice: $hasPrice,
            modified: self::date($modified),
            personalRemoved: $removed,
        );
    }

    /** The cleaned title: the website's name and the part after the last " | " / " - " / " – " cut off when it's a name. */
    public static function title(string $raw, string $siteName = ''): string
    {
        $raw = trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $parts = preg_split('/\s+(?:\||-|–|—|·|•|::|»)\s+/u', $raw) ?: [$raw];
        $parts = array_values(array_filter(array_map('trim', $parts), static fn (string $p): bool => $p !== ''));
        if (count($parts) < 2) {
            return $raw;
        }
        if ($siteName !== '') {
            $kept = array_values(array_filter($parts, static fn (string $p): bool => ! self::same($p, $siteName)));
            if ($kept !== [] && count($kept) < count($parts)) {
                return implode(' – ', $kept);
            }
        }
        $last = end($parts);
        if (mb_strlen($last) <= 40) {
            array_pop($parts);
        }

        return implode(' – ', $parts);
    }

    /**
     * Lower-case directives of a robots meta or header ("noindex, nofollow").
     *
     * @return list<string>
     */
    public static function directives(string $content): array
    {
        return array_values(array_filter(array_map(static fn (string $d): string => strtolower(trim($d)), preg_split('/[,\s]+/', $content) ?: [])));
    }

    /**
     * The directives of `X-Robots-Tag` that apply to us: unnamed ones and those for our bot ("SalesIgniterChatBot:
     * noindex"); others' ("googlebot: noindex") are left out.
     *
     * @return list<string>
     */
    public static function robotsHeader(string $value): array
    {
        $out = [];
        $agent = strtolower(self::AGENT);
        foreach (explode(',', $value) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (preg_match('/^([a-z][a-z0-9_-]*)\s*:\s*(.+)$/i', $part, $m) === 1 && ! in_array(strtolower($m[1]), ['unavailable_after', 'max-snippet', 'max-image-preview', 'max-video-preview'], true)) {
                if (strtolower($m[1]) === $agent) {
                    array_push($out, ...self::directives($m[2]));
                }
                continue;
            }
            array_push($out, ...self::directives($part));
        }

        return $out;
    }

    private function main(DOMXPath $xp, DOMDocument $doc): ?DOMElement
    {
        $pick = static function (iterable $nodes): ?DOMElement {
            $best = null;
            $bestLen = -1;
            foreach ($nodes as $n) {
                if ($n instanceof DOMElement) {
                    $len = mb_strlen(trim((string) $n->textContent));
                    if ($len > $bestLen) {
                        $best = $n;
                        $bestLen = $len;
                    }
                }
            }

            return $best;
        };
        $main = $pick($xp->query('//main | //*[@role="main"]') ?: []);
        if ($main !== null && mb_strlen(trim((string) $main->textContent)) >= self::MIN_TEXT) {
            return $main;
        }
        $articles = $xp->query('//article');
        $article = $articles !== false && $articles->length === 1 ? $articles->item(0) : null;
        if ($article instanceof DOMElement && mb_strlen(trim((string) $article->textContent)) >= self::MIN_TEXT) {
            return $article;
        }
        $body = $doc->getElementsByTagName('body')->item(0);

        return $main ?? ($body instanceof DOMElement ? $body : null);
    }

    /** Boilerplate: navigation, site header and footer, sidebars, forms, buttons, banners. */
    private function boilerplate(DOMElement $el): bool
    {
        $name = strtolower($el->nodeName);
        if (in_array($name, self::BOILERPLATE_TAGS, true)) {
            return true;
        }
        $role = strtolower(trim($el->getAttribute('role')));
        if ($role !== '' && in_array($role, self::BOILERPLATE_ROLES, true)) {
            return true;
        }
        if (($name === 'header' || $name === 'footer') && ! self::inside($el, ['article', 'main', 'section'])) {
            return true;
        }
        $hint = $el->getAttribute('class') . ' ' . $el->getAttribute('id');
        if (trim($hint) === '' || in_array($name, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'li', 'td', 'th', 'table', 'main', 'article', 'body'], true)) {
            return false;
        }
        $text = mb_strlen(trim((string) $el->textContent));
        if ($text < 2000 && preg_match(self::BANNER_HINT, $hint) === 1) {
            return true;
        }
        if (preg_match(self::NAV_HINT, $hint) === 1) {
            $linkText = 0;
            foreach ($el->getElementsByTagName('a') as $a) {
                $linkText += mb_strlen(trim((string) $a->textContent));
            }

            return $text === 0 || $linkText / max(1, $text) > 0.5;
        }

        return false;
    }

    /** The first element an XPath query finds. */
    private static function first(DOMXPath $xp, string $query, ?\DOMNode $context = null): ?DOMElement
    {
        $list = $context !== null ? $xp->query($query, $context) : $xp->query($query);
        $node = $list !== false ? $list->item(0) : null;

        return $node instanceof DOMElement ? $node : null;
    }

    /** @param list<string> $names */
    private static function inside(DOMElement $el, array $names): bool
    {
        for ($p = $el->parentNode; $p instanceof DOMElement; $p = $p->parentNode) {
            if (in_array(strtolower($p->nodeName), $names, true)) {
                return true;
            }
        }

        return false;
    }

    /** The same words, ignoring case, punctuation and spacing. */
    private static function same(string $a, string $b): bool
    {
        $n = static fn (string $s): string => trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower(html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'))));

        return $n($a) !== '' && $n($a) === $n($b);
    }

    private static function visible(string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) preg_replace('#<(br|/p|/div|/li|/h[1-6]|/td|/th|/tr)\b[^>]*>#i', ' $0', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /** Applies $fn to the text between tags. */
    private static function mapText(string $html, callable $fn): string
    {
        $parts = preg_split('/(<[^>]+>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
        foreach ($parts as $i => $part) {
            if ($part !== '' && $part[0] !== '<') {
                $parts[$i] = htmlspecialchars((string) $fn(html_entity_decode($part, ENT_QUOTES | ENT_HTML5, 'UTF-8')), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
            }
        }

        return implode('', $parts);
    }

    private static function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    private static function fromPath(string $url): string
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
        $last = $path === '' ? (string) parse_url($url, PHP_URL_HOST) : (string) preg_replace('/\.[a-z0-9]{2,5}$/i', '', basename($path));

        return ucfirst(trim((string) preg_replace('/[-_]+/', ' ', rawurldecode($last))));
    }

    private static function date(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        try {
            return (new \DateTimeImmutable(trim($value)))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * Without ext-dom: the body's text with scripts and hidden elements out, no main-content detection.
     *
     * @param list<string> $robots
     */
    private function fallback(string $html, string $url, string $trust, array $robots, bool $tdm): Extracted
    {
        $title = preg_match('#<title[^>]*>(.*?)</title>#is', $html, $m) === 1 ? self::title(trim($m[1])) : '';
        if (preg_match_all('#<meta\s+name=["\']robots["\']\s+content=["\']([^"\']*)["\']#i', $html, $mm) > 0) {
            foreach ($mm[1] as $c) {
                array_push($robots, ...self::directives($c));
            }
        }
        $body = preg_match('#<body\b[^>]*>(.*)</body>#is', $html, $b) === 1 ? $b[1] : $html;
        $clean = Safety::clean($body)['html'];
        if ($trust === Trust::PAGE) {
            $clean = Safety::personalData($clean, Trust::PAGE)['text'];
        }

        return new Extracted(
            title: $title !== '' ? $title : self::fromPath($url),
            html: $clean,
            textLength: mb_strlen(self::visible($clean)),
            noindex: in_array('noindex', $robots, true) || in_array('none', $robots, true),
            noai: in_array('noai', $robots, true),
            tdmReserved: $tdm,
        );
    }
}
