// The widget's REST client and its small browser-storage helpers.
// Every call goes through the transport (extras.ts) and sends `X-SILC: 1` (visitor routes refuse a call without it).
// A logged-in visitor (the page's body has the `logged-in` class) also sends a REST nonce, fetched once from
// admin-ajax, so the server sees the account.
import { __ } from '@wordpress/i18n';

export type Attachment = { id: number; name: string; mime: string; bytes: number; image: boolean; url: string };

export type Source = { title: string; heading: string; url: string };

export type Author = 'contact' | 'operator' | 'ai' | 'system';

export type Message = {
  seq: number;
  author: Author;
  name: string | null;
  initials: string | null;
  text: string;
  channel: string;
  at: string | null;
  attachments: Attachment[];
  /** the help docs an AI answer used */
  sources?: Source[];
  /** client-only: a message on its way, or one that failed */
  local?: 'sending' | 'failed';
  key?: string;
};

export type Conversation = {
  id: string;
  ref: string;
  status: 'open' | 'pending' | 'resolved';
  handler: 'ai' | 'human' | 'unassigned';
  agent: { name: string; initials: string } | null;
  seenUpto: number;
  readUpto: number;
  unread: number;
  preview: string | null;
  lastMessageAt: string | null;
  liveWait: boolean;
  /** the AI has answered a few times without solving it: offer a person */
  offerPerson?: boolean;
  /** The AI stepped in for a person who didn't reply in time: ask it for the answer like an AI chat. */
  aiHelping?: boolean;
  /** Asked for a person and nobody can answer live (server: Chat\ReplyLater): the chat asks for an email. */
  replyLater?: boolean;
  /** the visitor's rating ('good' | 'bad'), and whether to ask for one */
  rating?: string | null;
  canRate?: boolean;
  /** the visitor asked for a call back and the team hasn't marked it done (2026-12-08) */
  callback?: { when: string | null; phone: string | null } | null;
};

/** The chat terms line and dialog (2026-10-12): the same for everyone, the visitor's answer is a cookie. */
export type TermsText = {
  line: boolean;
  html: string;
  privacyUrl: string | null;
  text: Record<'line' | 'link' | 'title' | 'privacy' | 'agree' | 'withdraw' | 'close' | 'agreedOn' | 'withdrewOn' | 'declined', string>;
};

export type Status = {
  online: boolean;
  team: { name: string; initials: string }[];
  ai: boolean;
  hoursOpen: boolean;
  nextOpen: string | null;
  timezone: string;
  terms?: TermsText;
};

/** `phone`: the visitor's own number in international form (+15551234567), when the chat asked for it. */
export type Contact = { name: string | null; email: string | null; emailVerified: boolean; phone?: string | null } | null;

export type Session = {
  device: boolean;
  loggedIn: boolean;
  contact: Contact;
  conversations: Conversation[];
};

export type RealtimeEvent = {
  id: number;
  conversation: string | null;
  type: string;
  payload: Record<string, unknown>;
};

export class ApiError extends Error {
  status: number;
  code: string;
  field: string | null;

  constructor(status: number, code: string, message: string, field: string | null) {
    super(message);
    this.status = status;
    this.code = code;
    this.field = field;
  }
}

type CallOptions = { method?: string; body?: unknown; form?: FormData; signal?: AbortSignal };

export function loggedIn(): boolean {
  return document.body.classList.contains('logged-in');
}

export function createClient(cfg: SilcWidgetBoot, transport: SilcTransport) {
  let nonce: Promise<string | null> | null = null;

  const getNonce = (): Promise<string | null> => {
    if (nonce) {
      return nonce;
    }
    if (!loggedIn() || !cfg.ajaxUrl) {
      return (nonce = Promise.resolve(null));
    }
    nonce = fetch(cfg.ajaxUrl + '?action=rest-nonce', { credentials: 'same-origin' })
      .then((r) => (r.ok ? r.text() : ''))
      .then((t) => (/^[0-9a-f]{10}$/.test(t.trim()) ? t.trim() : null))
      .catch(() => null);
    return nonce;
  };

  function call<T>(path: string, options: CallOptions = {}): Promise<T> {
    return transport.around(path, (extra) => send<T>(path, options, extra, false));
  }

  async function send<T>(path: string, options: CallOptions, extra: Record<string, string>, retried: boolean): Promise<T> {
    const headers: Record<string, string> = transport.headers(extra);
    const n = await getNonce();
    if (n) {
      headers['X-WP-Nonce'] = n;
    }
    let body: BodyInit | undefined;
    if (options.form) {
      body = options.form;
    } else if (options.body !== undefined) {
      headers['Content-Type'] = 'application/json';
      body = JSON.stringify(options.body);
    }
    let res: Response;
    try {
      res = await transport.send(path, {
        method: options.method || (body !== undefined ? 'POST' : 'GET'),
        credentials: transport.credentials(),
        headers,
        body,
        signal: options.signal,
      });
    } catch (e) {
      if (e instanceof DOMException && e.name === 'AbortError') {
        throw e;
      }
      throw new ApiError(0, 'offline', __('No connection. Check your internet and try again.', 'sales-igniter-live-chat-ai-chatbot-lite'), null);
    }
    let data: any = null;
    try {
      data = await res.json();
    } catch (e) {
      data = null;
    }
    transport.received(res, data);
    if (!res.ok) {
      const code = data && typeof data.code === 'string' ? data.code : 'error';
      if (code === 'rest_cookie_invalid_nonce' && !retried) {
        // the page outlived its nonce: ask for a fresh one once
        nonce = null;
        return send<T>(path, options, extra, true);
      }
      const message =
        data && typeof data.message === 'string' && data.message ? data.message : __('Something went wrong. Please try again.', 'sales-igniter-live-chat-ai-chatbot-lite');
      const field = data && data.data && typeof data.data.field === 'string' ? data.data.field : null;
      throw new ApiError(res.status, code, message, field);
    }
    return data as T;
  }

  /**
   * A POST read as server-sent events (the AI's answer word by word). Resolves true when the stream ended with
   * `done`; false when it could not stream (old browser, a proxy, an error), so the caller falls back to polling.
   */
  async function stream(path: string, body: unknown, onEvent: (event: string, data: any) => void): Promise<boolean> {
    await transport.ready();
    const headers: Record<string, string> = transport.headers({ 'Content-Type': 'application/json', Accept: 'text/event-stream' });
    const n = await getNonce();
    if (n) {
      headers['X-WP-Nonce'] = n;
    }
    let res: Response;
    try {
      res = await transport.send(path, { method: 'POST', credentials: transport.credentials(), headers, body: JSON.stringify(body) });
    } catch (e) {
      return false;
    }
    if (!res.ok) {
      return false;
    }
    let done = false;
    const handle = (block: string): void => {
      let event = 'message';
      let data = '';
      for (const line of block.split('\n')) {
        if (line.indexOf('event:') === 0) {
          event = line.slice(6).trim();
        } else if (line.indexOf('data:') === 0) {
          data += line.slice(5).trim();
        }
      }
      if (!data) {
        return;
      }
      try {
        onEvent(event, JSON.parse(data));
        done = done || event === 'done';
      } catch (e) {
        // a broken event: skip it, `done` still settles the chat
      }
    };
    if (!(res.headers.get('content-type') || '').includes('text/event-stream')) {
      // the server answered as JSON (nothing to answer, or no streaming): same shape as `done`
      try {
        const data = await res.json();
        if (data && data.conversation) {
          onEvent('done', data);
          return true;
        }
      } catch (e) {
        return false;
      }
      return false;
    }
    if (!res.body || typeof TextDecoder === 'undefined') {
      handleAll(await res.text(), handle);
      return done;
    }
    const reader = res.body.getReader();
    const decoder = new TextDecoder();
    let buffer = '';
    try {
      for (;;) {
        const { value, done: end } = await reader.read();
        if (end) {
          break;
        }
        buffer += decoder.decode(value, { stream: true });
        let cut = buffer.indexOf('\n\n');
        while (cut >= 0) {
          handle(buffer.slice(0, cut));
          buffer = buffer.slice(cut + 2);
          cut = buffer.indexOf('\n\n');
        }
      }
    } catch (e) {
      return done;
    }
    handleAll(buffer, handle);
    return done;
  }

  return { call, stream };
}

function handleAll(text: string, handle: (block: string) => void): void {
  text.split('\n\n').forEach(handle);
}

export type Client = ReturnType<typeof createClient>;

// ---- storage (localStorage can throw or be empty: private windows, blocked site data) ------------------------------

/** Nothing goes to (or comes from) the browser's storage (the `storage` filter said no). */
let noStorage = false;

export function blockStorage(): void {
  noStorage = true;
}

export function store(key: string, value: string | null): void {
  if (noStorage) {
    return;
  }
  try {
    if (value === null) {
      window.localStorage.removeItem(key);
    } else {
      window.localStorage.setItem(key, value);
    }
  } catch (e) {
    // ignore
  }
}

export function stored(key: string): string | null {
  if (noStorage) {
    return null;
  }
  try {
    return window.localStorage.getItem(key);
  } catch (e) {
    return null;
  }
}
