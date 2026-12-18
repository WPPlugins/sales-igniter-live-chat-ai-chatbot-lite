<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Sources\Crawl;

use Silc\Vendor\SalesIgniter\ConversationCore\Sources\Source;

/**
 * Web addresses for the crawler (0.4).
 *
 * - `normalise()`: the address to fetch: http(s) only, lower-case scheme and host, no default port, no fragment, no
 *   tracking parameters (`utm_*`, `gclid`, `fbclid`, `msclkid`, `_ga`, `_gl`, `mc_*`, `yclid`, `igshid`), the rest
 *   sorted, dot segments resolved.
 * - `normalUrl()` / `urlKey()`: the same page's identity, as the WordPress live chat's `Docs::urlKey` keys it since
 *   1.1.0 (host without `www.`, a port only when not 80/443, the path without its trailing slash, decoded, the sorted
 *   query without tracking parameters), so both agree on which doc an address is.
 * - `hostKey()`: host without `www.`, plus a port when not 80/443 (the WordPress live chat's `Sites::hostKey`).
 * - `inScope()`: whether a URL belongs to a source: the same host as its start address (with or without `www.`),
 *   under its path in SECTION mode or `rules.path`, matching `rules.include` and none of `rules.exclude`, and not a
 *   file type that is never content.
 */
final class UrlRules
{
    private const TRACKING = '/^(utm_[a-z_]+|gclid|gbraid|wbraid|fbclid|msclkid|_ga|_gl|mc_[a-z]+|yclid|igshid|_hsenc|_hsmi|mkt_tok)$/i';

    /** File types that are never pages (PDF only when the source asks for linked PDFs). */
    private const NOT_PAGES = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg', 'ico', 'bmp', 'tif', 'tiff', 'mp4', 'webm', 'mov', 'avi', 'mkv', 'mp3', 'wav', 'ogg', 'm4a',
        'zip', 'gz', 'tgz', 'rar', '7z', 'tar', 'dmg', 'exe', 'msi', 'apk', 'iso', 'css', 'js', 'mjs', 'json', 'woff', 'woff2', 'ttf', 'otf', 'eot', 'xml', 'rss', 'atom',
        'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'csv', 'txt', 'ics', 'vcf'];

    /** The address to fetch, or null when it isn't an http(s) address. */
    public static function normalise(string $url): ?string
    {
        $p = parse_url(trim($url));
        if (! is_array($p) || ! isset($p['scheme'], $p['host'])) {
            return null;
        }
        $scheme = strtolower($p['scheme']);
        if ($scheme !== 'http' && $scheme !== 'https') {
            return null;
        }
        $host = strtolower(rtrim($p['host'], '.'));
        if ($host === '') {
            return null;
        }
        $port = isset($p['port']) && ! (($scheme === 'http' && $p['port'] === 80) || ($scheme === 'https' && $p['port'] === 443)) ? ':' . $p['port'] : '';
        $path = self::dots($p['path'] ?? '/');
        $query = self::query($p['query'] ?? '');

        return $scheme . '://' . $host . $port . $path . ($query !== '' ? '?' . $query : '');
    }

    /** One page's identity (see the class). '' when it isn't a web address. */
    public static function normalUrl(string $url): string
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts) || ! isset($parts['host'])) {
            return '';
        }
        $host = (string) preg_replace('/^www\./', '', strtolower(rtrim($parts['host'], '.')));
        $port = isset($parts['port']) && ! in_array($parts['port'], [80, 443], true) ? ':' . $parts['port'] : '';
        $path = '/' . trim(rawurldecode($parts['path'] ?? '/'), '/');
        $query = '';
        if (isset($parts['query']) && $parts['query'] !== '') {
            parse_str($parts['query'], $args);
            $args = array_filter($args, static fn ($k): bool => preg_match('/^(utm_[a-z]+|gclid|fbclid|msclkid|_ga|mc_[a-z]+)$/i', (string) $k) !== 1, ARRAY_FILTER_USE_KEY);
            ksort($args);
            $query = $args !== [] ? '?' . http_build_query($args) : '';
        }

        return $host . $port . ($path === '/' ? '/' : $path) . $query;
    }

    public static function urlKey(string $url): string
    {
        $normal = self::normalUrl($url);

        return $normal === '' ? '' : sha1($normal);
    }

    public static function hostKey(string $url): string
    {
        if (! str_contains($url, '://')) {
            $url = 'https://' . $url;
        }
        $p = parse_url(trim($url));
        if (! is_array($p) || ! isset($p['host']) || $p['host'] === '') {
            return '';
        }
        $scheme = strtolower($p['scheme'] ?? 'https');
        $host = (string) preg_replace('/^www\./', '', strtolower(trim(rtrim($p['host'], '.'), '[]')));
        $port = isset($p['port']) && ! (($scheme === 'http' && $p['port'] === 80) || ($scheme === 'https' && $p['port'] === 443)) ? ':' . $p['port'] : '';

        return $host . $port;
    }

    /** A link made absolute against the page it is on (RFC 3986 §5.2), without its fragment (one with its own scheme, such as mailto:, comes back as it is). */
    public static function absolute(string $href, string $base): string
    {
        $href = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $href = (string) preg_replace('/#.*$/s', '', $href);
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $href) === 1) {
            return $href;
        }
        $b = parse_url($base);
        if (! is_array($b) || ! isset($b['host'])) {
            return $href;
        }
        $scheme = $b['scheme'] ?? 'https';
        if (str_starts_with($href, '//')) {
            return $scheme . ':' . $href;
        }
        $origin = $scheme . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '');
        $basePath = $b['path'] ?? '/';
        if ($href === '') {
            return $origin . $basePath . (isset($b['query']) ? '?' . $b['query'] : '');
        }
        if (str_starts_with($href, '?')) {
            return $origin . $basePath . $href;
        }
        if (str_starts_with($href, '/')) {
            [$path, $query] = array_pad(explode('?', $href, 2), 2, null);

            return $origin . self::dots((string) $path) . ($query !== null ? '?' . $query : '');
        }
        $dir = (string) preg_replace('#/[^/]*$#', '/', $basePath);
        [$path, $query] = array_pad(explode('?', $href, 2), 2, null);

        return $origin . self::dots(($dir === '' ? '/' : $dir) . $path) . ($query !== null ? '?' . $query : '');
    }

    /**
     * Whether a URL belongs to the source (see the class).
     */
    public static function inScope(string $url, Source $source): bool
    {
        $p = parse_url($url);
        if (! is_array($p) || ! isset($p['scheme'], $p['host']) || ! in_array(strtolower($p['scheme']), ['http', 'https'], true)) {
            return false;
        }
        if (self::hostKey($url) !== $source->host()) {
            return false;
        }
        $path = rawurldecode($p['path'] ?? '/');
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($ext !== '' && (in_array($ext, self::NOT_PAGES, true) || ($ext === 'pdf' && empty($source->rules['pdf'])))) {
            return false;
        }
        $prefix = self::prefix($source);
        if ($prefix !== '/' && ! str_starts_with(rtrim($path, '/') . '/', $prefix)) {
            return false;
        }
        $include = $source->rules['include'] ?? [];
        if ($include !== [] && ! self::matchesAny($path, $include)) {
            return false;
        }

        return ! self::matchesAny($path, $source->rules['exclude'] ?? []);
    }

    /** The path a source is limited to ("/" for the whole website), always ending in "/". */
    public static function prefix(Source $source): string
    {
        $path = $source->rules['path'] ?? '';
        if ($path === '' && $source->mode === Source::SECTION) {
            $path = (string) (parse_url($source->url, PHP_URL_PATH) ?: '/');
        }
        $path = '/' . trim(rawurldecode($path), '/');

        return $path === '/' ? '/' : $path . '/';
    }

    /**
     * Whether a path matches one of the patterns: `*` is any run of characters, a pattern without `*` matches that
     * path and everything under it ("/docs" matches "/docs/deposits/").
     *
     * @param list<string> $patterns
     */
    public static function matchesAny(string $path, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            $pattern = trim($pattern);
            if ($pattern === '') {
                continue;
            }
            if (! str_starts_with($pattern, '/') && ! str_starts_with($pattern, '*')) {
                $pattern = '/' . $pattern;
            }
            if (! str_contains($pattern, '*')) {
                $base = rtrim($pattern, '/');
                if ($path === $base || rtrim($path, '/') === $base || str_starts_with($path, $base . '/')) {
                    return true;
                }
                continue;
            }
            $regex = '#^' . str_replace('\*', '.*', preg_quote($pattern, '#')) . '$#i';
            if (preg_match($regex, $path) === 1) {
                return true;
            }
        }

        return false;
    }

    /** The origin of an address ("https://example.com"). */
    public static function origin(string $url): string
    {
        $p = parse_url($url);

        return is_array($p) && isset($p['host']) ? ($p['scheme'] ?? 'https') . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '') : '';
    }

    /** Path with "." and ".." resolved and "//" collapsed. */
    private static function dots(string $path): string
    {
        if ($path === '') {
            return '/';
        }
        $trailing = str_ends_with($path, '/') || str_ends_with($path, '/.') || str_ends_with($path, '/..');
        $out = [];
        foreach (explode('/', $path) as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                array_pop($out);
                continue;
            }
            $out[] = $seg;
        }
        $joined = '/' . implode('/', $out);

        return $joined === '/' ? '/' : $joined . ($trailing ? '/' : '');
    }

    /** The query without tracking parameters, sorted by name (values kept as they came). */
    private static function query(string $query): string
    {
        if ($query === '') {
            return '';
        }
        $pairs = [];
        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }
            $name = rawurldecode(explode('=', $pair, 2)[0]);
            if (preg_match(self::TRACKING, $name) === 1) {
                continue;
            }
            $pairs[] = $pair;
        }
        usort($pairs, static fn (string $a, string $b): int => strcmp(explode('=', $a, 2)[0], explode('=', $b, 2)[0]) ?: strcmp($a, $b));

        return implode('&', $pairs);
    }
}
