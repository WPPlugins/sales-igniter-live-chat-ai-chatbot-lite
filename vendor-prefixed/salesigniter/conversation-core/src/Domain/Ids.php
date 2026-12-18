<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Domain;

use DateTimeImmutable;

/**
 * Identifier generators: ULIDs for public ids, short conversation references (`C7K2Q9`), reply tokens
 * (12 characters, stored as sha256 + a 4-character prefix) and device tokens (128-bit). Crockford base32, upper
 * case, no I L O U, so tokens survive being read aloud, retyped or lower-cased by a mail server.
 */
final class Ids
{
    public const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public const REPLY_TOKEN_LENGTH = 12;

    public const REPLY_TOKEN_PREFIX = 4;

    public const REF_LENGTH = 6;

    public static function ulid(DateTimeImmutable $now): string
    {
        $ms = (int) $now->format('Uv');
        $time = '';
        for ($i = 0; $i < 10; $i++) {
            $time = self::ALPHABET[$ms % 32] . $time;
            $ms = intdiv($ms, 32);
        }

        return $time . self::random(16);
    }

    /** A short human reference shown in subjects: `[#C7K2Q9]`. Not secret, not unique by itself (stores check). */
    public static function ref(): string
    {
        return self::random(self::REF_LENGTH);
    }

    public static function replyToken(): string
    {
        return self::random(self::REPLY_TOKEN_LENGTH);
    }

    /** Normalises a token read from an address (case, look-alike characters). Null when it can't be one. */
    public static function normaliseToken(string $token, int $length = self::REPLY_TOKEN_LENGTH): ?string
    {
        $token = strtr(strtoupper(trim($token)), ['O' => '0', 'I' => '1', 'L' => '1', 'U' => 'V']);
        if (strlen($token) !== $length || strspn($token, self::ALPHABET) !== $length) {
            return null;
        }

        return $token;
    }

    public static function tokenPrefix(string $token): string
    {
        return substr($token, 0, self::REPLY_TOKEN_PREFIX);
    }

    public static function tokenHash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** A 128-bit random device token (hex). Only its hash is stored. */
    public static function deviceToken(): string
    {
        return bin2hex(random_bytes(16));
    }

    /** @param int<1, max> $length */
    public static function random(int $length): string
    {
        $out = '';
        $bytes = random_bytes($length);
        for ($i = 0; $i < $length; $i++) {
            $out .= self::ALPHABET[ord($bytes[$i]) & 31];
        }

        return $out;
    }

    /** A random numeric code with leading zeros, e.g. `048213`. */
    public static function numericCode(int $digits = 6): string
    {
        return str_pad((string) random_int(0, (10 ** $digits) - 1), $digits, '0', STR_PAD_LEFT);
    }
}
