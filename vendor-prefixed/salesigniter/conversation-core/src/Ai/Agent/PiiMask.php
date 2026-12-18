<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Agent;

use Silc\Vendor\SalesIgniter\ConversationCore\Support\SecretFinder;

/**
 * Masks personal data and secrets in visitor text before a model that may not see it gets it:
 * emails, phone numbers, card numbers (Luhn-checked), IP addresses, API keys, JWTs,
 * bearer tokens, long hex secrets and signed query parameters.
 *
 * 0.5: also everything `Support\SecretFinder` finds (private keys, "password:" lines, connection strings, token
 * formats). `maskSecrets()` does only that part; the AI loop applies it to every model, even one that may see
 * personal data (PLAN §3.9: flagged text is masked before any AI call).
 */
final class PiiMask
{
    public function __construct(private readonly SecretFinder $finder = new SecretFinder())
    {
    }

    /** Only the likely secrets (`[secret]`), for models that may see personal data. */
    public function maskSecrets(string $text): string
    {
        return $text === '' ? $text : $this->finder->mask($text);
    }

    private const PATTERNS = [
        '/\beyJ[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}\b/' => '[jwt]',
        '/\b(shp(at|ca|pa|ss|ua|rt)_[A-Fa-f0-9]{16,})\b/' => '[token]',
        '/\bsk-(ant|or|proj)-[A-Za-z0-9_-]{10,}\b/' => '[api-key]',
        '/\b(sk|pk|rk)_(live|test)_[A-Za-z0-9]{16,}\b/' => '[api-key]',
        '/\b(Bearer|Basic)\s+[A-Za-z0-9._~+\/=-]{8,}/i' => '$1 [token]',
        '/([?&](?:signature|hmac|id_token|token|code|session|access_token|key|password|expires|silc_c|silc_stop)=)[^&\s"\'<>]+/i' => '$1[redacted]',
        '/\b[a-f0-9]{40,}\b/i' => '[secret]',
        '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/' => '[email]',
        '/\b(?:\d{1,3}\.){3}\d{1,3}\b/' => '[ip]',
        '/\b(?:[A-Fa-f0-9]{1,4}:){4,7}[A-Fa-f0-9]{1,4}\b/' => '[ip]',
    ];

    public function mask(string $text): string
    {
        if ($text === '') {
            return $text;
        }
        $text = $this->finder->mask($text);
        foreach (self::PATTERNS as $re => $to) {
            $text = (string) preg_replace($re, $to, $text);
        }
        $text = (string) preg_replace_callback('/\b(?:\d[ -]?){13,19}\b/', static function (array $m): string {
            $digits = (string) preg_replace('/\D/', '', $m[0]);

            return strlen($digits) >= 13 && strlen($digits) <= 19 && self::luhn($digits) ? '[card]' : $m[0];
        }, $text);

        // +1 (555) 123-4567, 0412 345 678, +44 20 7946 0958: at least 9 digits with phone-like separators
        return (string) preg_replace_callback('/(?<![\w\/#.-])\+?\(?\d{1,4}\)?(?:[ .\-]?\(?\d{2,4}\)?){2,5}(?![\w\/-])/', static function (array $m): string {
            if (preg_match('/^(19|20)\d\d-[01]\d-[0-3]\d(?:[ T][0-2]\d)?$/', $m[0]) === 1) {
                return $m[0]; // a date, not a phone number
            }
            $digits = (string) preg_replace('/\D/', '', $m[0]);

            return strlen($digits) >= 9 && strlen($digits) <= 15 && preg_match('/[ .()\-+]/', $m[0]) === 1 ? '[phone]' : $m[0];
        }, $text);
    }

    private static function luhn(string $digits): bool
    {
        $sum = 0;
        $alt = false;
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $n = (int) $digits[$i];
            if ($alt) {
                $n *= 2;
                if ($n > 9) {
                    $n -= 9;
                }
            }
            $sum += $n;
            $alt = ! $alt;
        }

        return $sum % 10 === 0;
    }
}
