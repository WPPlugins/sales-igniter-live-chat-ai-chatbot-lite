// The widget's own `@wordpress/i18n` (the build points that import here). The widget runs on every page of the site,
// so it never loads WordPress's i18n script: the server puts the words it translated into the boot data instead, and
// only those that differ from the English (src/I18n/Words.php), so an English site gets nothing extra. The same calls
// as in the admin app, so `__('Send', 'sales-igniter-live-chat-ai-chatbot-lite')` reads the same everywhere; the build lists them
// in PHP (src/I18n/WidgetWords.php) for the translators and the boot data.
//
// Call these while drawing or later, never when a module loads: the words arrive with the boot data, after that.

type Words = Record<string, string | string[]>;
type Store = { words: Words; plurals: string };

// One store for the page, not one per bundle: the chat's scripts are separate bundles (and the paid add-on's), each
// with its own copy of this module, and whichever starts first hands over the words for all of them.
const page = globalThis as unknown as { silcI18n?: Store };

function store(): Store {
  if (!page.silcI18n) {
    page.silcI18n = { words: {}, plurals: '' };
  }
  return page.silcI18n;
}

/**
 * The words from boot data (`words`: English => translation, `plurals`: the plural form for 0 to 199), added to the
 * page's: the widget and the customer portal may share a page, in the same language.
 */
export function setWords(boot: { words?: Words; plurals?: string } | null | undefined): void {
  const s = store();
  if (boot && boot.words) {
    Object.assign(s.words, boot.words);
  }
  if (boot && boot.plurals) {
    s.plurals = boot.plurals;
  }
}

function find(key: string): string | string[] | undefined {
  const words = store().words;
  return Object.prototype.hasOwnProperty.call(words, key) ? words[key] : undefined;
}

function plural(key: string, single: string, many: string, n: number): string {
  const forms = find(key);
  const plurals = store().plurals;
  if (Array.isArray(forms) && plurals) {
    // from 200 on, the rules of every language repeat what 100 to 199 say
    const at = Number(plurals.charAt(n < 200 ? n : 100 + (n % 100))) || 0;
    return forms[at] !== undefined ? forms[at] : forms[forms.length - 1];
  }
  return n === 1 ? single : many;
}

export function __(text: string, domain?: string): string {
  const found = find(text);
  return typeof found === 'string' ? found : text;
}

export function _x(text: string, context: string, domain?: string): string {
  const found = find(context + '\u0004' + text);
  return typeof found === 'string' ? found : text;
}

export function _n(single: string, many: string, n: number, domain?: string): string {
  return plural(single, single, many, n);
}

export function _nx(single: string, many: string, n: number, context: string, domain?: string): string {
  return plural(context + '\u0004' + single, single, many, n);
}

/** `%s`, `%d` and numbered `%1$s` placeholders, and `%%`. */
export function sprintf(format: string, ...args: unknown[]): string {
  let next = 0;
  return format.replace(/%(?:(\d+)\$)?([sdf%])/g, (all, num, type) => {
    if (type === '%') {
      return '%';
    }
    const value = args[num ? Number(num) - 1 : next++];
    if (type === 'd') {
      return String(Math.trunc(Number(value)) || 0);
    }
    return value === undefined || value === null ? '' : String(value);
  });
}

/**
 * A translated sentence with tags in it, `Read <a>the guide</a> first.`, as text and nodes: each tag's function gets
 * the text inside it (`<b/>` gets ''). Tags don't nest; an unknown one stays text. For the widget's own screens (the
 * admin app has WordPress's createInterpolateElement).
 */
export function interpolate<T>(text: string, tags: Record<string, (inner: string) => T | string>): Array<string | T> {
  const out: Array<string | T> = [];
  const tag = /<(\w+)\s*\/>|<(\w+)>([\s\S]*?)<\/\2>/g;
  let at = 0;
  let m: RegExpExecArray | null;
  while ((m = tag.exec(text)) !== null) {
    const make = Object.prototype.hasOwnProperty.call(tags, m[1] || m[2]) ? tags[m[1] || m[2]] : null;
    if (!make) {
      continue;
    }
    if (m.index > at) {
      out.push(text.slice(at, m.index));
    }
    out.push(make(m[1] ? '' : m[3]));
    at = m.index + m[0].length;
  }
  if (at < text.length) {
    out.push(text.slice(at));
  }
  return out;
}
