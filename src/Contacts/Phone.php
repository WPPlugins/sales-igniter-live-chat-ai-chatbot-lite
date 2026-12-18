<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Contacts;

/**
 * Phone numbers as E.164 (+ and up to 15 digits, no spaces), the one form kept on a contact (`silc_contacts.phone`).
 * A number typed with its country code (+44 20 7946 0958, 0044 20…) keeps it; one typed without is read in the given
 * country (a national trunk 0 dropped, Italy's kept, the NANP's leading 1 and Russia's 8 understood). Anything with
 * letters, or too short or long for a phone number, is refused. No outside library: the widget does the same with the
 * same table (assets/src/widget/phone.ts, PhoneTest compares them).
 */
final class Phone
{
    /**
     * Country (ISO 3166-1 alpha-2) and calling code, one pair per word: the widget's copy must match word for word.
     */
    public const TABLE = 'US1 CA1 AG1 AI1 AS1 BB1 BM1 BS1 DM1 DO1 GD1 GU1 JM1 KN1 KY1 LC1 MP1 MS1 PR1 SX1 TC1 TT1 VC1 VG1 VI1 '
        . 'RU7 KZ7 EG20 ZA27 GR30 NL31 BE32 FR33 ES34 HU36 IT39 VA39 RO40 CH41 AT43 GB44 GG44 IM44 JE44 DK45 '
        . 'SE46 NO47 SJ47 PL48 DE49 PE51 MX52 CU53 AR54 BR55 CL56 CO57 VE58 MY60 AU61 CX61 CC61 ID62 PH63 NZ64 '
        . 'SG65 TH66 JP81 KR82 VN84 CN86 TR90 IN91 PK92 AF93 LK94 MM95 IR98 SS211 MA212 EH212 DZ213 TN216 LY218 '
        . 'GM220 SN221 MR222 ML223 GN224 CI225 BF226 NE227 TG228 BJ229 MU230 LR231 SL232 GH233 NG234 TD235 '
        . 'CF236 CM237 CV238 ST239 GQ240 GA241 CG242 CD243 AO244 GW245 IO246 SC248 SD249 RW250 ET251 SO252 '
        . 'DJ253 KE254 TZ255 UG256 BI257 MZ258 ZM260 MG261 RE262 YT262 ZW263 NA264 MW265 LS266 BW267 SZ268 '
        . 'KM269 SH290 ER291 AW297 FO298 GL299 GI350 PT351 LU352 IE353 IS354 AL355 MT356 CY357 FI358 AX358 '
        . 'BG359 LT370 LV371 EE372 MD373 AM374 BY375 AD376 MC377 SM378 UA380 RS381 ME382 XK383 HR385 SI386 '
        . 'BA387 MK389 CZ420 SK421 LI423 FK500 BZ501 GT502 SV503 HN504 NI505 CR506 PA507 PM508 HT509 GP590 '
        . 'BL590 MF590 BO591 GY592 EC593 GF594 PY595 MQ596 SR597 UY598 CW599 BQ599 TL670 NF672 BN673 NR674 '
        . 'PG675 TO676 SB677 VU678 FJ679 PW680 WF681 CK682 NU683 WS685 KI686 NC687 TV688 PF689 TK690 FM691 '
        . 'MH692 KP850 HK852 MO853 KH855 LA856 BD880 TW886 MV960 LB961 JO962 SY963 IQ964 KW965 SA966 YE967 '
        . 'OM968 PS970 AE971 IL972 BH973 QA974 BT975 MN976 NP977 TJ992 TM993 AZ994 GE995 KG996 UZ998';

    /** The countries whose national numbers keep their leading 0 after the country code. */
    private const KEEP_ZERO = ['IT', 'VA', 'SM'];

    /** @var array<string, string>|null */
    private static ?array $codes = null;

    /** @return array<string, string> country => calling code */
    public static function codes(): array
    {
        if (self::$codes === null) {
            self::$codes = [];
            foreach (explode(' ', self::TABLE) as $pair) {
                self::$codes[substr($pair, 0, 2)] = substr($pair, 2);
            }
        }

        return self::$codes;
    }

    public static function isCountry(string $country): bool
    {
        return isset(self::codes()[strtoupper($country)]);
    }

    /**
     * The number as E.164, or null when it isn't one. `$country`: where a number without its country code is read
     * (two letters; empty or unknown: such a number is refused).
     */
    public static function normalize(string $input, string $country = ''): ?string
    {
        $raw = trim($input);
        if ($raw === '' || strlen($raw) > 40 || preg_match('/^\+?[0-9 ().\/\-]+$/', $raw) !== 1) {
            return null;
        }
        $digits = (string) preg_replace('/\D/', '', $raw);
        if (str_starts_with($raw, '+') || str_starts_with($digits, '00')) {
            $full = str_starts_with($raw, '+') ? $digits : substr($digits, 2);

            return self::valid($full) ? '+' . $full : null;
        }
        $country = strtoupper(trim($country));
        $code = self::codes()[$country] ?? null;
        if ($code === null) {
            return null;
        }
        $national = $digits;
        if ($code === '1' && strlen($national) === 11 && str_starts_with($national, '1')) {
            $national = substr($national, 1);
        } elseif ($code === '7' && strlen($national) === 11 && str_starts_with($national, '8')) {
            $national = substr($national, 1);
        } elseif ($country === 'HU' && str_starts_with($national, '06')) {
            $national = substr($national, 2);
        } elseif (! in_array($country, self::KEEP_ZERO, true) && str_starts_with($national, '0')) {
            $national = substr($national, 1);
        }
        if ($code === '1' && strlen($national) !== 10) {
            return null;
        }

        return self::valid($code . $national) ? '+' . $code . $national : null;
    }

    /** True for a stored value that is already E.164 (older free-form values are not). */
    public static function isE164(?string $value): bool
    {
        return is_string($value) && preg_match('/^\+[1-9][0-9]{6,14}$/', $value) === 1 && self::valid(substr($value, 1));
    }

    /** The calling code a full number (digits only) starts with, or null. */
    public static function callingCode(string $digits): ?string
    {
        $codes = array_flip(array_reverse(self::codes(), true));
        for ($len = 1; $len <= 3; $len++) {
            if (isset($codes[substr($digits, 0, $len)])) {
                return substr($digits, 0, $len);
            }
        }

        return null;
    }

    /** This site's country (WooCommerce's store country, else the site language's region), or '' when unknown. */
    public static function siteCountry(): string
    {
        $store = (string) get_option('woocommerce_default_country', '');
        $country = strtoupper(substr($store, 0, 2));
        if (! self::isCountry($country)) {
            $locale = (string) get_locale();
            $country = strtoupper((string) substr($locale, (int) strpos($locale, '_') + 1, 2));
        }

        return self::isCountry($country) ? $country : '';
    }

    private static function valid(string $digits): bool
    {
        if (preg_match('/^[1-9][0-9]{6,14}$/', $digits) !== 1) {
            return false;
        }
        $code = self::callingCode($digits);

        return $code !== null && strlen($digits) - strlen($code) >= 4;
    }
}
