// Phone numbers in the widget (2026-12-08): the country picker's list and the same E.164 reading as the server's
// src/Contacts/Phone.php (PhoneTest compares the tables word for word). The server checks again; this only gives the
// visitor a quick "please check the number" and the number as they will see it saved.

/** Country (ISO 3166-1 alpha-2) and calling code, one pair per word. */
export const TABLE =
  'US1 CA1 AG1 AI1 AS1 BB1 BM1 BS1 DM1 DO1 GD1 GU1 JM1 KN1 KY1 LC1 MP1 MS1 PR1 SX1 TC1 TT1 VC1 VG1 VI1 ' +
  'RU7 KZ7 EG20 ZA27 GR30 NL31 BE32 FR33 ES34 HU36 IT39 VA39 RO40 CH41 AT43 GB44 GG44 IM44 JE44 DK45 ' +
  'SE46 NO47 SJ47 PL48 DE49 PE51 MX52 CU53 AR54 BR55 CL56 CO57 VE58 MY60 AU61 CX61 CC61 ID62 PH63 NZ64 ' +
  'SG65 TH66 JP81 KR82 VN84 CN86 TR90 IN91 PK92 AF93 LK94 MM95 IR98 SS211 MA212 EH212 DZ213 TN216 LY218 ' +
  'GM220 SN221 MR222 ML223 GN224 CI225 BF226 NE227 TG228 BJ229 MU230 LR231 SL232 GH233 NG234 TD235 ' +
  'CF236 CM237 CV238 ST239 GQ240 GA241 CG242 CD243 AO244 GW245 IO246 SC248 SD249 RW250 ET251 SO252 ' +
  'DJ253 KE254 TZ255 UG256 BI257 MZ258 ZM260 MG261 RE262 YT262 ZW263 NA264 MW265 LS266 BW267 SZ268 ' +
  'KM269 SH290 ER291 AW297 FO298 GL299 GI350 PT351 LU352 IE353 IS354 AL355 MT356 CY357 FI358 AX358 ' +
  'BG359 LT370 LV371 EE372 MD373 AM374 BY375 AD376 MC377 SM378 UA380 RS381 ME382 XK383 HR385 SI386 ' +
  'BA387 MK389 CZ420 SK421 LI423 FK500 BZ501 GT502 SV503 HN504 NI505 CR506 PA507 PM508 HT509 GP590 ' +
  'BL590 MF590 BO591 GY592 EC593 GF594 PY595 MQ596 SR597 UY598 CW599 BQ599 TL670 NF672 BN673 NR674 ' +
  'PG675 TO676 SB677 VU678 FJ679 PW680 WF681 CK682 NU683 WS685 KI686 NC687 TV688 PF689 TK690 FM691 ' +
  'MH692 KP850 HK852 MO853 KH855 LA856 BD880 TW886 MV960 LB961 JO962 SY963 IQ964 KW965 SA966 YE967 ' +
  'OM968 PS970 AE971 IL972 BH973 QA974 BT975 MN976 NP977 TJ992 TM993 AZ994 GE995 KG996 UZ998';

const KEEP_ZERO = ['IT', 'VA', 'SM'];

let codes: Record<string, string> | null = null;

export function phoneCodes(): Record<string, string> {
  if (!codes) {
    codes = {};
    TABLE.split(' ').forEach((pair) => {
      (codes as Record<string, string>)[pair.slice(0, 2)] = pair.slice(2);
    });
  }
  return codes;
}

function valid(digits: string): boolean {
  if (!/^[1-9][0-9]{6,14}$/.test(digits)) {
    return false;
  }
  const all = phoneCodes();
  for (let len = 1; len <= 3; len++) {
    const head = digits.slice(0, len);
    if (Object.keys(all).some((c) => all[c] === head)) {
      return digits.length - len >= 4;
    }
  }
  return false;
}

/** The number as E.164, or null. `country`: where a number without its country code is read. */
export function toE164(input: string, country: string): string | null {
  const raw = input.trim();
  if (!raw || raw.length > 40 || !/^\+?[0-9 ().\/-]+$/.test(raw)) {
    return null;
  }
  const digits = raw.replace(/\D/g, '');
  if (raw.charAt(0) === '+' || digits.slice(0, 2) === '00') {
    const full = raw.charAt(0) === '+' ? digits : digits.slice(2);
    return valid(full) ? '+' + full : null;
  }
  const c = country.toUpperCase();
  const code = phoneCodes()[c];
  if (!code) {
    return null;
  }
  let national = digits;
  if (code === '1' && national.length === 11 && national.charAt(0) === '1') {
    national = national.slice(1);
  } else if (code === '7' && national.length === 11 && national.charAt(0) === '8') {
    national = national.slice(1);
  } else if (c === 'HU' && national.slice(0, 2) === '06') {
    national = national.slice(2);
  } else if (KEEP_ZERO.indexOf(c) < 0 && national.charAt(0) === '0') {
    national = national.slice(1);
  }
  if (code === '1' && national.length !== 10) {
    return null;
  }
  return valid(code + national) ? '+' + code + national : null;
}

/**
 * The country the picker starts on: the site's (boot data, from WooCommerce's store country or the site language)
 * unless the setting says the visitor's, then the region of the browser's language, else the other one, else US.
 */
export function startCountry(site: string, prefer: string, languages: readonly string[]): string {
  const all = phoneCodes();
  let mine = '';
  for (const lang of languages) {
    const m = /^[a-z]{2,3}[-_]([A-Za-z]{2})\b/.exec(lang || '');
    if (m && all[m[1].toUpperCase()]) {
      mine = m[1].toUpperCase();
      break;
    }
  }
  const siteOk = site && all[site.toUpperCase()] ? site.toUpperCase() : '';
  return (prefer === 'visitor' ? mine || siteOk : siteOk || mine) || 'US';
}

/** The picker's options: the country's name in the visitor's language (Intl), else its two letters, A to Z. */
export function countryOptions(locale: string): { value: string; label: string }[] {
  const all = phoneCodes();
  let names: { of(code: string): string | undefined } | null = null;
  try {
    const DN = (Intl as unknown as { DisplayNames?: new (l: string[], o: { type: string }) => { of(code: string): string | undefined } }).DisplayNames;
    names = DN ? new DN([locale || 'en'], { type: 'region' }) : null;
  } catch (e) {
    names = null;
  }
  return Object.keys(all)
    .map((c) => {
      let name = c;
      try {
        name = (names && names.of(c)) || c;
      } catch (e) {
        name = c;
      }
      return { value: c, label: name + ' (+' + all[c] + ')' };
    })
    .sort((a, b) => a.label.localeCompare(b.label));
}

/** A phone-like run in a message (an operator may save it to the contact): the first one, as E.164, or null. */
export function findPhone(text: string, country: string): string | null {
  const re = /(?:\+|\b00)?\d[\d ().\/-]{6,22}\d/g;
  let m: RegExpExecArray | null;
  while ((m = re.exec(text))) {
    const digits = m[0].replace(/\D/g, '');
    if (digits.length < 8 || /^\d{4}-\d{2}-\d{2}$/.test(m[0]) || !/[ ().\/+-]/.test(m[0]) && digits.length < 10) {
      continue;
    }
    const found = toE164(m[0], country);
    if (found) {
      return found;
    }
  }
  return null;
}
