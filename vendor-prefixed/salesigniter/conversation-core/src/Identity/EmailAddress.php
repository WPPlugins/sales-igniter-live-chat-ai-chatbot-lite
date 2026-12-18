<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Identity;

/** Normalises email addresses for identity: trimmed, angle brackets and display names removed, lower case. */
final class EmailAddress
{
    public static function normalise(?string $address): ?string
    {
        if ($address === null) {
            return null;
        }
        $address = trim($address);
        if (preg_match('/<([^<>]+)>\s*$/', $address, $m) === 1) {
            $address = trim($m[1]);
        }
        $address = trim($address, " \t\r\n\"'");
        if (str_starts_with(strtolower($address), 'mailto:')) {
            $address = substr($address, 7);
        }
        $address = mb_strtolower($address, 'UTF-8');
        if (strlen($address) > 254 || ! self::looksValid($address)) {
            return null;
        }

        return $address;
    }

    public static function isValid(?string $address): bool
    {
        return self::normalise($address) !== null;
    }

    public static function domain(string $normalised): string
    {
        $at = strrpos($normalised, '@');

        return $at === false ? '' : substr($normalised, $at + 1);
    }

    public static function localPart(string $normalised): string
    {
        $at = strrpos($normalised, '@');

        return $at === false ? $normalised : substr($normalised, 0, $at);
    }

    /** `jane@example.com` → `ja…@example.com`, for logs and operator hints. */
    public static function mask(string $normalised): string
    {
        $local = self::localPart($normalised);

        return mb_substr($local, 0, 2) . '…@' . self::domain($normalised);
    }

    private static function looksValid(string $address): bool
    {
        if (filter_var($address, FILTER_VALIDATE_EMAIL) !== false) {
            return true;
        }

        // Internationalised addresses: one @, no spaces or control characters, a dotted domain.
        return preg_match('/^[^\s@<>()\[\],;:"\\\\]{1,64}@[^\s@<>()\[\],;:"\\\\]+\.[^\s@<>()\[\],;:"\\\\]{2,}$/u', $address) === 1;
    }
}
