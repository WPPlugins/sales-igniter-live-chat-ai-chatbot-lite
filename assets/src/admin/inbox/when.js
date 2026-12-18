// Times in the line under a message ("Sent by email · Yesterday 4:40 PM · Read today 9:10 AM"), each on its own, in the
// viewer's timezone and locale. Pure: the clock, the zone and the locale come in, so midnight and zone edges can be tested.

const DAY_MS = 86400000;

/** Calendar day of an instant in a zone, as {y, m, d} numbers. */
export function dayParts(ms, tz) {
  const parts = new Intl.DateTimeFormat('en-CA', { timeZone: tz, year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(new Date(ms));
  const get = (type) => Number(parts.find((p) => p.type === type).value);
  return { y: get('year'), m: get('month'), d: get('day') };
}

/** Whole calendar days from `ms` to `now` in the zone (0 = same day, 1 = yesterday), counted on dates so DST days of 23 or 25 hours are right. */
export function daysAgo(ms, now, tz) {
  const a = dayParts(ms, tz);
  const b = dayParts(now, tz);
  return Math.round((Date.UTC(b.y, b.m - 1, b.d) - Date.UTC(a.y, a.m - 1, a.d)) / DAY_MS);
}

/**
 * One time: today "3:02 PM", yesterday "Yesterday 3:02 PM", earlier this year "Dec 12, 3:02 PM", an earlier year
 * "Dec 12, 2025, 3:02 PM". `words` carries the translated "Yesterday" and "today"; `today: true` writes "today 3:02 PM"
 * for a time that is today when the line's first time is not (so the line cannot be misread).
 */
export function whenText(at, { now = Date.now(), tz, locale, words = {}, today = false } = {}) {
  const ms = typeof at === 'number' ? at : Date.parse(at);
  if (!Number.isFinite(ms)) {
    return '';
  }
  const zone = tz || Intl.DateTimeFormat().resolvedOptions().timeZone;
  const clock = new Intl.DateTimeFormat(locale, { timeZone: zone, hour: 'numeric', minute: '2-digit' }).format(new Date(ms));
  const ago = daysAgo(ms, now, zone);
  if (ago === 0) {
    return today ? `${words.today} ${clock}` : clock;
  }
  if (ago === 1) {
    return `${words.yesterday} ${clock}`;
  }
  const sameYear = dayParts(ms, zone).y === dayParts(now, zone).y;
  const date = new Intl.DateTimeFormat(locale, { timeZone: zone, month: 'short', day: 'numeric', ...(sameYear ? {} : { year: 'numeric' }) }).format(new Date(ms));
  return `${date}, ${clock}`;
}

/** The exact time for a tooltip: the full date and the seconds. */
export function exactText(at, { tz, locale } = {}) {
  const ms = typeof at === 'number' ? at : Date.parse(at);
  return Number.isFinite(ms)
    ? new Intl.DateTimeFormat(locale, { timeZone: tz || undefined, dateStyle: 'medium', timeStyle: 'medium' }).format(new Date(ms))
    : '';
}
