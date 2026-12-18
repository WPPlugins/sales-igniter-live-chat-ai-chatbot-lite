<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat;

/**
 * The website a chat happens on: its name and its addresses, for the AI's prompt and the links an answer may hold.
 * Site 1 is this WordPress site (`own()`); `Plugin::website()` and `Plugin::websiteOf()` answer with it unless a
 * filter says otherwise.
 */
class Website
{
    public const HOME = 1;

    /**
     * @param list<string> $origins exact `scheme://host[:port]` addresses of the website
     * @param array<string, mixed> $settings the website's own settings (empty for site 1, which follows the plugin's)
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $mainUrl,
        public readonly array $origins = [],
        public readonly array $settings = [],
    ) {
    }

    /** This WordPress site. */
    public static function own(): self
    {
        return new self(self::HOME, self::blogName(), home_url('/'), self::ownOrigins());
    }

    public function isHome(): bool
    {
        return $this->id === self::HOME;
    }

    /** One of the website's own settings, or the default. */
    public function setting(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->settings) ? $this->settings[$key] : $default;
    }

    /** The host of the main address (www kept). */
    public function host(): string
    {
        return strtolower((string) wp_parse_url($this->mainUrl, PHP_URL_HOST));
    }

    /** The WordPress site's name, as text. */
    public static function blogName(): string
    {
        return wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
    }

    /**
     * An address as `scheme://host[:port]` (lower case, no default port, no path), or null when it isn't one a browser
     * could call home. `example.com` gets https.
     */
    public static function normaliseOrigin(string $value): ?string
    {
        $value = trim($value);
        if ($value === '' || str_contains($value, '*') || preg_match('/\s/', $value) === 1) {
            return null;
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $value) !== 1) {
            $value = 'https://' . ltrim($value, '/');
        }
        $parts = wp_parse_url($value);
        if (! is_array($parts) || ! isset($parts['host'], $parts['scheme'])) {
            return null;
        }
        $scheme = strtolower((string) $parts['scheme']);
        $host = strtolower(rtrim((string) $parts['host'], '.'));
        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        if (preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $host) !== 1 && filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) === false) {
            return null;
        }
        $port = isset($parts['port']) ? (int) $parts['port'] : null;
        if ($port !== null && ($port === ($scheme === 'https' ? 443 : 80))) {
            $port = null;
        }

        return $scheme . '://' . $host . ($port !== null ? ':' . $port : '');
    }

    /** An address's host without `www.`, with its port when not the default: what "the same website" compares. */
    public static function hostKey(string $origin): string
    {
        $normal = self::normaliseOrigin($origin);
        if ($normal === null) {
            return '';
        }
        $host = (string) wp_parse_url($normal, PHP_URL_HOST);
        $port = wp_parse_url($normal, PHP_URL_PORT);

        return (string) preg_replace('/^www\./', '', $host) . ($port !== null && $port !== false ? ':' . $port : '');
    }

    /**
     * This WordPress site's own web addresses (home, site and REST), as origins.
     *
     * @return list<string>
     */
    public static function ownOrigins(): array
    {
        $out = [];
        foreach ([home_url('/'), site_url('/'), rest_url()] as $url) {
            $origin = self::normaliseOrigin((string) $url);
            if ($origin !== null) {
                $out[] = $origin;
            }
        }

        return array_values(array_unique((array) apply_filters('silc_own_origins', $out)));
    }

    public static function isOwnOrigin(string $origin): bool
    {
        $key = self::hostKey($origin);
        if ($key === '') {
            return false;
        }
        foreach (self::ownOrigins() as $own) {
            if (self::hostKey($own) === $key) {
                return true;
            }
        }

        return false;
    }
}
