<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Chat;

/** Fixed-window counters in transients (object cache when there is one). */
final class RateLimiter
{
    public function allow(string $bucket, int $max, int $windowSeconds): bool
    {
        $key = 'silc_rl_' . md5($bucket);
        $now = time();
        $data = get_transient($key);
        if (! is_array($data) || ! isset($data['n'], $data['until']) || (int) $data['until'] <= $now) {
            $data = ['n' => 0, 'until' => $now + $windowSeconds];
        }
        if ((int) $data['n'] >= $max) {
            return false;
        }
        $data['n'] = (int) $data['n'] + 1;
        set_transient($key, $data, max(1, (int) $data['until'] - $now));

        return true;
    }

    /** Empties a bucket. */
    public function reset(string $bucket): void
    {
        delete_transient('silc_rl_' . md5($bucket));
    }

    /** True while a bucket is used up (without counting this call). */
    public function exhausted(string $bucket, int $max): bool
    {
        $data = get_transient('silc_rl_' . md5($bucket));

        return is_array($data) && isset($data['n'], $data['until']) && (int) $data['until'] > time() && (int) $data['n'] >= $max;
    }

    /** The visitor's IP, hashed with a site secret (never stored or logged in clear). */
    public static function ipHash(): string
    {
        return hash_hmac('sha256', self::clientIp(), wp_salt('nonce'));
    }

    /**
     * Cloudflare's published edge ranges (https://www.cloudflare.com/ips/, checked 2026-10-11). A request from one of
     * these carries the visitor's own address in CF-Connecting-IP; from anywhere else that header is ignored, so a
     * visitor can't choose their IP by sending it.
     */
    public const CLOUDFLARE_RANGES = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
        '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29',
        '2c0f:f248::/32',
    ];

    /**
     * The visitor's IP for this request only (rate limits, the local location lookup); never stored. REMOTE_ADDR,
     * or CF-Connecting-IP when REMOTE_ADDR is a Cloudflare edge (QA LC-QA-2: behind Cloudflare without mod_remoteip
     * every visitor would otherwise share the edge's limits). Other proxies: list their ranges with the
     * `silc_trusted_proxy_ranges` filter (they must send CF-Connecting-IP or X-Real-IP), or filter `silc_client_ip`.
     */
    public static function clientIp(): string
    {
        $remote = isset($_SERVER['REMOTE_ADDR']) ? trim(sanitize_text_field(wp_unslash((string) $_SERVER['REMOTE_ADDR']))) : '';
        $ip = $remote;
        if ($remote !== '') {
            $ranges = (array) apply_filters('silc_trusted_proxy_ranges', self::CLOUDFLARE_RANGES);
            if (self::inRanges($remote, $ranges)) {
                foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP'] as $header) {
                    $value = isset($_SERVER[$header]) ? trim(sanitize_text_field(wp_unslash((string) $_SERVER[$header]))) : '';
                    if ($value !== '' && filter_var($value, FILTER_VALIDATE_IP) !== false) {
                        $ip = $value;
                        break;
                    }
                }
            }
        }

        return (string) apply_filters('silc_client_ip', $ip);
    }

    /** @param array<mixed> $ranges CIDR ranges (IPv4 or IPv6) or single addresses */
    public static function inRanges(string $ip, array $ranges): bool
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return false;
        }
        foreach ($ranges as $range) {
            if (! is_string($range) || $range === '') {
                continue;
            }
            [$net, $bits] = str_contains($range, '/') ? explode('/', $range, 2) : [$range, null];
            $netPacked = @inet_pton($net);
            if ($netPacked === false || strlen($netPacked) !== strlen($packed)) {
                continue;
            }
            $bits = $bits === null ? strlen($packed) * 8 : max(0, min(strlen($packed) * 8, (int) $bits));
            $bytes = intdiv($bits, 8);
            if (substr($packed, 0, $bytes) !== substr($netPacked, 0, $bytes)) {
                continue;
            }
            $rest = $bits % 8;
            if ($rest === 0) {
                return true;
            }
            $mask = (0xFF << (8 - $rest)) & 0xFF;
            if ((ord($packed[$bytes]) & $mask) === (ord($netPacked[$bytes]) & $mask)) {
                return true;
            }
        }

        return false;
    }
}
