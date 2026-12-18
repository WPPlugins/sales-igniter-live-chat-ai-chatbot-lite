<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Knowledge;

/**
 * Embedding vectors as the index stores them (0.3): normalised to length 1 and packed as little-endian float32, so
 * a dot product is the cosine and a 1,024-dimension vector is 4 KB. Platforms store the bytes as they are (a BLOB,
 * a bytea); nothing here needs a vector database.
 */
final class Vectors
{
    /** @param array<int|float|string> $vector */
    public static function pack(array $vector): string
    {
        $floats = array_map('floatval', array_values($vector));
        $norm = sqrt(array_sum(array_map(static fn (float $x): float => $x * $x, $floats))) ?: 1.0;

        return pack('g*', ...array_map(static fn (float $x): float => $x / $norm, $floats));
    }

    /** @return list<float> */
    public static function unpack(string $packed): array
    {
        $values = unpack('g*', $packed);

        return $values === false ? [] : array_values(array_map('floatval', $values));
    }

    /**
     * The sign bits of a packed vector (0.4): one bit per number, set when it is above zero, 128 bytes for 1,024
     * numbers. Two vectors whose bits differ in few places point the same way, so the retriever ranks every section by
     * these bits first (XOR and a bit count, in C) and computes the exact cosine for the best few hundred only. On the
     * 3,194 voyage vectors of the WordPress dev site that kept the exact top 8 for all 25 eval questions (K0 spike).
     */
    public static function bits(string $packed): string
    {
        $values = unpack('g*', $packed) ?: [];
        $out = '';
        $byte = 0;
        $n = 0;
        foreach ($values as $v) {
            if ($v > 0) {
                $byte |= 1 << ($n & 7);
            }
            $n++;
            if (($n & 7) === 0) {
                $out .= chr($byte);
                $byte = 0;
            }
        }
        if (($n & 7) !== 0) {
            $out .= chr($byte);
        }

        return $out;
    }

    /** How many bits two sign-bit strings differ in (the Hamming distance; strings of unequal length: the shorter one's). */
    public static function hamming(string $a, string $b): int
    {
        $n = min(strlen($a), strlen($b));
        if ($n === 0) {
            return 0;
        }
        static $pop = null;
        if ($pop === null) {
            $pop = [];
            for ($i = 0; $i < 256; $i++) {
                $pop[chr($i)] = chr(substr_count(decbin($i), '1'));
            }
        }
        $sum = 0;
        foreach (count_chars(strtr(substr($a, 0, $n) ^ substr($b, 0, $n), $pop), 1) as $bits => $times) {
            $sum += $bits * $times;
        }

        return $sum;
    }

    public static function dot(string $a, string $b): float
    {
        $x = unpack('g*', $a) ?: [];
        $y = unpack('g*', $b) ?: [];
        $n = min(count($x), count($y));
        $sum = 0.0;
        for ($i = 1; $i <= $n; $i++) {
            $sum += $x[$i] * $y[$i];
        }

        return $sum;
    }
}
