// GA4 chat events (2026-10-13): chat_started (the visitor's first message in a conversation) and chat_lead (the
// visitor gave an email in the chat). Sent only through the site's own window.gtag (we never load it), once per
// conversation (remembered in localStorage by conversation id), never for staff, never with text, email or name.

type Store = { getItem(k: string): string | null; setItem(k: string, v: string): void };
type Gtag = (...args: unknown[]) => void;

export type AnalyticsEnv = {
  enabled: boolean;
  gtag: () => Gtag | undefined;
  store: () => Store | null;
};

const KEY = 'silc_ga4';
const KEEP = 50;
const memory: Record<string, string[]> = { started: [], lead: [] };

function read(store: Store | null): Record<string, string[]> {
  try {
    const raw = store ? store.getItem(KEY) : null;
    const data = raw ? JSON.parse(raw) : null;
    if (data && Array.isArray(data.started) && Array.isArray(data.lead)) {
      return data;
    }
  } catch (e) {
    // fall through to the in-memory copy
  }
  return memory;
}

/** True the first time for this event and conversation, false after (also when storage is blocked: per page then). */
export function firstTime(env: AnalyticsEnv, event: 'started' | 'lead', conversation: string): boolean {
  const store = env.store();
  const data = read(store);
  if (data[event].includes(conversation) || memory[event].includes(conversation)) {
    return false;
  }
  data[event] = [...data[event], conversation].slice(-KEEP);
  memory[event] = data[event];
  try {
    if (store) {
      store.setItem(KEY, JSON.stringify(data));
    }
  } catch (e) {
    // storage full or blocked: the in-memory copy still dedupes this page
  }
  return true;
}

function send(env: AnalyticsEnv, name: string, params: Record<string, string>): void {
  if (!env.enabled) {
    return;
  }
  try {
    const g = env.gtag();
    if (typeof g === 'function') {
      g('event', name, params);
    }
  } catch (e) {
    // analytics must never break the chat
  }
}

const sources: Record<string, string> = {};

/** Where a chat began: `launcher`, `operator`, or what an extra called it. */
export function sourceFor(conversation: string): string {
  return sources[conversation] || 'launcher';
}

export function chatStarted(env: AnalyticsEnv, conversation: string, source: string, params?: Record<string, string>): void {
  if (!env.enabled || !firstTime(env, 'started', conversation)) {
    return;
  }
  sources[conversation] = source;
  // GA4 keeps the first 100 characters of a value
  const extra: Record<string, string> = {};
  Object.keys(params || {}).forEach((key) => {
    extra[key] = (params as Record<string, string>)[key].slice(0, 100);
  });
  send(env, 'chat_started', { chat_source: source, ...extra });
}

export function chatLead(env: AnalyticsEnv, conversation: string, source: string): void {
  if (!env.enabled || !firstTime(env, 'lead', conversation)) {
    return;
  }
  send(env, 'chat_lead', { chat_source: source, lead_source: 'live_chat' });
}

/** The chat bundle's environment: the site's gtag, localStorage, and the server's say (setting on, not staff). */
export function browserEnv(enabled: boolean): AnalyticsEnv {
  return {
    enabled,
    gtag: () => (window as unknown as { gtag?: Gtag }).gtag,
    store: () => {
      try {
        return window.localStorage;
      } catch (e) {
        return null;
      }
    },
  };
}
