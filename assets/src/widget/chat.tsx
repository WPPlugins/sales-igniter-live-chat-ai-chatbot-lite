// The chat bundle, loaded when the launcher is opened (PLAN §5.3): pre-chat questions, the visitor's conversations,
// the chat itself (files, typing, "Seen"), the offline email card and the hand-off chip. Realtime: events carry ids
// and sequence numbers only, the messages are fetched after the last known one, from the cursor poll.
// Scripts that add to the widget (extras.ts) reach the chat through hooks, and through parts: functions called while
// the chat renders, which add screens, tabs and lines to it. Nothing registered, nothing changes.
import { render } from 'preact';
import { jsx, jsxs } from 'preact/jsx-runtime';
import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'preact/hooks';
import css from './chat.css';
import { browserEnv, chatLead, chatStarted, sourceFor } from './analytics';
import {
  ApiError,
  Attachment,
  Client,
  Contact,
  Conversation,
  Message,
  RealtimeEvent,
  Session,
  Status,
  blockStorage,
  createClient,
  loggedIn,
  store,
} from './api';
import { baseTransport, createHooks } from './extras';
import { Icon } from './icons';
import { QUIET_SLOW, idleDelay } from './pace';
import { __, _x, setWords, sprintf } from '@wordpress/i18n';
import {
  AiStream,
  ChatView,
  Composer,
  Home,
  Linkified,
  Prechat,
  PrechatValues,
  aiLinkAllowed,
  labels,
  setLabels,
  setLinkHosts,
  TermsDialog,
  TermsLine,
  trapFocus,
} from './views';

type Control = { toggle: () => void; refresh: () => void };

const WATCH = 'silc_watch';

function setting<T>(cfg: SilcWidgetBoot, key: string, fallback: T): T {
  const v = cfg.settings[key];
  return (v === undefined || v === null ? fallback : v) as T;
}

function lastSeq(list: Message[] | undefined): number {
  let max = 0;
  (list || []).forEach((m) => {
    if (!m.local && m.seq > max) {
      max = m.seq;
    }
  });
  return max;
}

function merge(list: Message[] | undefined, incoming: Message[]): Message[] {
  const bySeq = new Map<number, Message>();
  (list || []).forEach((m) => bySeq.set(m.seq, m));
  incoming.forEach((m) => bySeq.set(m.seq, m));
  return [...bySeq.values()].sort((a, b) => a.seq - b.seq);
}

function byRecent(a: Conversation, b: Conversation): number {
  return (b.lastMessageAt || '').localeCompare(a.lastMessageAt || '');
}

/** The page the visitor is on. */
function pageOf(hooks: SilcHooks, cfg: SilcWidgetBoot): { url: string; title: string } {
  return hooks.filter('page', { url: window.location.href, title: document.title }, cfg);
}

/** The chats to follow: the open one, then every chat not resolved. */
function followedIds(currentId: string | null, convs: Conversation[]): string[] {
  return [...new Set([...(currentId ? [currentId] : []), ...convs.filter((c) => c.status !== 'resolved').map((c) => c.id)])].slice(0, 5);
}

/** What the parts add, put together. */
function joinSlots(parts: SilcChatSlots[]) {
  const all = {
    home: parts.map((s) => s.home),
    prechat: parts.map((s) => s.prechat),
    messages: parts.map((s) => s.messages),
    screens: {} as Record<string, unknown>,
    tabs: [] as SilcChatTab[],
    composer: [] as SilcComposerPart[],
    bubble: {} as SilcBubbleParts,
  };
  parts.forEach((s) => {
    Object.assign(all.screens, s.screens);
    all.tabs.push(...(s.tabs || []));
    all.composer.push(...(s.composer || []));
    Object.assign(all.bubble, s.bubble);
  });
  return all;
}

function App({ cfg, loader, control }: { cfg: SilcWidgetBoot; loader: SilcLoaderApi; control: Control }) {
  const hooks = loader.hooks;
  const client: Client = useMemo(() => createClient(cfg, loader.transport), [cfg]);
  const [open, setOpen] = useState(true);
  const [view, setView] = useState<string>('loading');
  const [status, setStatus] = useState<Status | null>(null);
  const [contact, setContact] = useState<Contact>(null);
  const [convs, setConvs] = useState<Conversation[]>([]);
  const [currentId, setCurrentId] = useState<string | null>(null);
  const [messages, setMessages] = useState<Record<string, Message[]>>({});
  const [pending, setPending] = useState<Message[]>([]);
  const [typingUntil, setTypingUntil] = useState<Record<string, number>>({});
  const [streams, setStreams] = useState<Record<string, AiStream | null>>({});
  const [error, setError] = useState<string | null>(null);
  const [draft, setDraft] = useState<PrechatValues>({ name: '', email: '', topic: '', text: '', phone: '', country: '' });
  // "Add your phone number" from the header (2026-12-08)
  const [phoneOpen, setPhoneOpen] = useState(false);
  const [visible, setVisible] = useState(document.visibilityState !== 'hidden');
  // a chat to start with a greeting on top (the `opening` filter)
  const [opening, setOpening] = useState<SilcOpening | null>(() => hooks.filter<SilcOpening | null>('opening', null));
  // the chat terms (2026-10-12): the visitor's answer, the dialog and the link that opened it
  const [privacy, setPrivacy] = useState<SilcPrivacy>(() => loader.privacy());
  // the line shows until the visitor answers or chats; once shown it stays for this page, so focus can go back to it
  const [termsAnswered] = useState(() => loader.privacy().terms !== null);
  const [termsOpen, setTermsOpen] = useState(false);
  const [termsBusy, setTermsBusy] = useState(false);
  const [termsError, setTermsError] = useState<string | null>(null);
  const termsOpener = useRef<HTMLElement | null>(null);
  const panel = useRef<HTMLDivElement>(null);
  const [tab, setTab] = useState('chat');

  const activeMs = Math.max(1, Number(setting(cfg, 'realtime.poll_active_seconds', 3))) * 1000;
  const idleMs = Math.max(2, Number(setting(cfg, 'realtime.poll_idle_seconds', 10))) * 1000;

  // live values for the poll loop and event handlers
  const live = useRef({
    cursor: -1,
    convs,
    currentId,
    messages,
    open,
    visible,
    draft,
    lastActive: Date.now(),
    /** the last poll that brought events, or the tab coming back (pace.ts: slower polling while nothing happens) */
    lastEvent: Date.now(),
    lastBeat: 0,
    lastTyping: 0,
    focusLauncher: false,
    tabs: [] as SilcChatTab[],
    asking: {} as Record<string, boolean>,
    kick: () => {},
    handle: (events: RealtimeEvent[]): Promise<void> => Promise.resolve(),
    openConversation: (id: string) => {},
  });
  // the visitor did something: the poll's normal pace again (at once when it had slowed down, pace.ts)
  const touch = (): void => {
    const s = live.current;
    const now = Date.now();
    const slowed = now - Math.max(s.lastActive, s.lastEvent) >= QUIET_SLOW;
    s.lastActive = now;
    if (slowed) {
      s.kick();
    }
  };
  // GA4 chat events through the site's own gtag (analytics.ts); the server turns them off for staff and by setting
  const analytics = useMemo(() => {
    const env = browserEnv(hooks.filter('analytics', Boolean(cfg.analytics), cfg));
    return {
      started: (id: string, source: string, params?: Record<string, string>) => chatStarted(env, id, source, params),
      lead: (id: string) => chatLead(env, id, sourceFor(id)),
    };
  }, []);
  live.current.convs = convs;
  live.current.draft = draft;
  live.current.currentId = currentId;
  live.current.messages = messages;
  live.current.open = open;
  live.current.visible = visible;

  const current = convs.find((c) => c.id === currentId) || null;

  // ---- open / close -------------------------------------------------------------------------------------------------
  const full = useFullScreen();
  const autofocus = (): void => {
    window.setTimeout(() => {
      // never pull the focus out of the chat terms dialog; only the tab that shows
      const el = panel.current && !panel.current.querySelector('.terms') && (panel.current.querySelector('.pane:not([hidden]) [data-autofocus]') as HTMLElement | null);
      if (el) {
        el.focus();
      }
    }, 30);
  };
  const close = (): void => {
    setOpen(false);
    // on a phone the launcher is hidden while the panel is open: focus it once the loader shows it again (below)
    live.current.focusLauncher = true;
    loader.launcher.focus();
  };
  useLayoutEffect(() => {
    control.toggle = () => setOpen((o) => !o);
    // a chat was added from outside: add it, and show it when the panel opens next
    control.refresh = () => {
      const next = hooks.filter<SilcOpening | null>('opening', null);
      if (next) {
        // start a new chat with its greeting on top
        setOpening(next);
        setCurrentId(null);
        setPending([]);
        setView('chat');
        return;
      }
      client
        .call<Session>('visitor/session', { body: {} })
        .then((session) => {
          const known = live.current.convs.map((c) => c.id);
          const list = [...session.conversations].sort(byRecent);
          setConvs(list);
          setContact(session.contact);
          hooks.run('session', session);
          const fresh = list.find((c) => c.status !== 'resolved' && known.indexOf(c.id) < 0);
          if (fresh && !live.current.open) {
            live.current.openConversation(fresh.id);
          }
          live.current.kick();
        })
        .catch(() => undefined);
    };
  }, [control]);
  useEffect(() => {
    loader.setOpen(open);
    if (!open && live.current.focusLauncher) {
      live.current.focusLauncher = false;
      loader.launcher.focus();
    }
    if (open) {
      live.current.lastActive = Date.now();
      live.current.kick();
      autofocus();
    }
  }, [open, view]);

  useEffect(() => {
    const onVisibility = () => {
      const now = document.visibilityState !== 'hidden';
      setVisible(now);
      if (now && !live.current.visible) {
        // back to the tab: ask now, at the normal pace again
        live.current.visible = true;
        live.current.lastEvent = Date.now();
        live.current.kick();
      }
    };
    document.addEventListener('visibilitychange', onVisibility);
    return () => document.removeEventListener('visibilitychange', onVisibility);
  }, []);

  // ---- first load ---------------------------------------------------------------------------------------------------
  useEffect(() => {
    const first = hooks.filter<SilcFirstLoad>('firstLoad', {});
    if (first.stop) {
      return;
    }
    Promise.resolve(first.before || null).then((go) =>
      Promise.all([
        client.call<Status>('widget/status').catch(() => null),
        client.call<Session>('visitor/session', { body: {} }).catch(() => null),
      ]).then(([st, session]) => {
        if (hooks.filter('stopLoad', false, session)) {
          return;
        }
        setStatus(st);
        const list = session ? [...session.conversations].sort(byRecent) : [];
        setConvs(list);
        setContact(session ? session.contact : null);
        hooks.run('session', session);
        // a chat in progress, else one just resolved that asks for a rating
        const active = list.find((c) => c.status !== 'resolved') || list.find((c) => c.canRate && !c.rating);
        if (go && go.conversation) {
          openConversation(go.conversation);
        } else if (go && go.home) {
          setView('home');
        } else if (hooks.filter<SilcOpening | null>('opening', null)) {
          startNew(session ? session.contact : null, st);
        } else if (active) {
          openConversation(active.id);
        } else if (list.length) {
          setView('home');
        } else {
          startNew(session ? session.contact : null, st);
        }
      })
    );
  }, []);

  // ---- conversations ------------------------------------------------------------------------------------------------
  const upsert = (c: Conversation): void => {
    // most answers carry no preview: keep the one the list had (QA LC-QA-10)
    setConvs((list) => {
      const old = list.find((x) => x.id === c.id);
      const next = c.preview || !old ? c : { ...c, preview: old.preview };
      return [next, ...list.filter((x) => x.id !== c.id)].sort(byRecent);
    });
  };
  /** The list as the home screen shows it: each row's latest public text once its messages are loaded. */
  const listed = convs.map((c) => {
    const loaded = (messages[c.id] || []).filter((m) => m.author !== 'system' && !m.local && (m.text || m.attachments.length));
    const last = loaded[loaded.length - 1];
    const text = last ? last.text || last.attachments.map((a) => a.name).join(', ') : '';
    return text ? { ...c, preview: text.replace(/\s+/g, ' ').trim() } : c;
  });
  const askPrechat = (who: Contact, st: Status | null): boolean => {
    if (!hooks.filter('askPrechat', true) || !setting(cfg, 'prechat.enabled', true) || loggedIn()) {
      return false;
    }
    const nameAsked = setting<string>(cfg, 'prechat.name', 'optional') !== 'off' && !(who && who.name);
    const emailAsked = setting<string>(cfg, 'prechat.email', 'required_offline') !== 'off' && !(who && who.email);
    const phoneAskedNow = setting<string>(cfg, 'prechat.phone', 'off') !== 'off' && !(who && who.phone);
    return nameAsked || emailAsked || phoneAskedNow || Boolean(setting(cfg, 'prechat.topic', false)) || !st;
  };

  const startNew = (who: Contact = contact, st: Status | null = status): void => {
    setCurrentId(null);
    setPending([]);
    setError(null);
    const next = hooks.filter<SilcOpening | null>('opening', null);
    setView(askPrechat(who, st) && !(next && next.direct) ? 'prechat' : 'chat');
  };

  const openConversation = (id: string): void => {
    setCurrentId(id);
    setPending([]);
    setError(null);
    setView('chat');
    client
      .call<{ conversation: Conversation; messages: Message[] }>(`visitor/conversations/${id}/messages`)
      .then((data) => {
        if (!(live.current.messages[id] || []).some((m) => m.author === 'contact')) {
          analytics.started(id, 'operator');
        }
        upsert(data.conversation);
        setMessages((all) => ({ ...all, [id]: merge(all[id], data.messages) }));
      })
      .catch((e: ApiError) => setError(e.message));
  };
  live.current.openConversation = openConversation;

  const refresh = async (id: string): Promise<void> => {
    const after = lastSeq(live.current.messages[id]);
    const data = await client.call<{ conversation: Conversation; messages: Message[] }>(
      `visitor/conversations/${id}/messages?after_seq=${after}`
    );
    upsert(data.conversation);
    if (data.messages.length) {
      setMessages((all) => ({ ...all, [id]: merge(all[id], data.messages) }));
      if (data.messages.some((m) => m.author !== 'contact')) {
        setTypingUntil((t) => ({ ...t, [id]: 0 }));
      }
    }
    // the AI stepped in for a person who didn't reply in time: it answers what the visitor is waiting on
    if (data.conversation.aiHelping) {
      const all = merge(live.current.messages[id], data.messages);
      const spoken = all.filter((m) => m.author !== 'system');
      if (spoken.length && spoken[spoken.length - 1].author === 'contact') {
        askAi(id, lastSeq(all));
      }
    }
  };

  // ---- who answers: a take-over or hand-back refreshes the status the header falls back to -----------------------------
  const handledBy = current ? `${current.id}:${current.handler}:${current.agent ? current.agent.name : ''}` : '';
  const lastHandled = useRef(handledBy);
  useEffect(() => {
    const before = lastHandled.current;
    lastHandled.current = handledBy;
    if (!handledBy || !before || before.split(':')[0] !== handledBy.split(':')[0] || before === handledBy) {
      return;
    }
    client
      .call<Status>('widget/status')
      .then(setStatus)
      .catch(() => undefined);
  }, [handledBy]);

  // ---- read markers: the open, visible conversation is read -----------------------------------------------------------
  useEffect(() => {
    if (!open || !visible || view !== 'chat' || !current) {
      return;
    }
    const seq = lastSeq(messages[current.id]);
    if (seq > current.readUpto && current.unread > 0) {
      client
        .call<{ conversation: Conversation }>(`visitor/conversations/${current.id}/read`, { body: { seq } })
        .then((data) => upsert(data.conversation))
        .catch(() => undefined);
    }
  }, [open, visible, view, current && current.id, current && current.unread, messages]);

  // ---- launcher badge and the ids the loader watches on the next page ---------------------------------------------------
  useEffect(() => {
    const showing = open && visible && view === 'chat' ? currentId : null;
    loader.setBadge(convs.reduce((sum, c) => sum + (c.id === showing ? 0 : c.unread), 0));
    const ids = convs.filter((c) => c.status !== 'resolved').slice(0, 5).map((c) => c.id);
    store(WATCH, ids.length ? JSON.stringify(ids) : null);
  }, [convs, open, visible, view, currentId]);

  // ---- realtime: the poll, only while a chat exists --------------------------------------------------------------------
  useEffect(() => {
    let stopped = false;
    let timer = 0;
    const handle = async (events: RealtimeEvent[]): Promise<void> => {
      const touched = new Set<string>();
      events.forEach((e) => {
        const id = e.conversation;
        if (!id || !hooks.filter('event', true, e)) {
          return;
        }
        if (e.type === 'message.created' || e.type === 'status.changed') {
          touched.add(id);
        } else if (e.type === 'typing' && e.payload.who !== 'contact') {
          setTypingUntil((t) => ({ ...t, [id]: Date.now() + 6000 }));
        } else if (e.type === 'seen') {
          const seq = Number(e.payload.seq) || 0;
          setConvs((list) => list.map((c) => (c.id === id && seq > c.seenUpto ? { ...c, seenUpto: seq } : c)));
        }
      });
      for (const id of touched) {
        await refresh(id).catch(() => undefined);
      }
    };
    let polling = false;
    const tick = async (): Promise<void> => {
      if (polling) {
        return; // a kick during a poll: the running one reschedules
      }
      polling = true;
      const s = live.current;
      const ids = followedIds(s.currentId, s.convs);
      let delay = idleMs;
      if (ids.length && s.visible) {
        const beat = s.open && Date.now() - s.lastBeat > 30000;
        try {
          const data = await client.call<{ cursor: number; events: RealtimeEvent[] }>(
            `events?scope=visitor${s.cursor >= 0 ? '&cursor=' + s.cursor : ''}${ids.map((id) => '&watch[]=' + id).join('')}${beat ? '&beat=1' : ''}`
          );
          if (beat) {
            s.lastBeat = Date.now();
          }
          const first = s.cursor < 0;
          s.cursor = Number(data.cursor) || 0;
          if ((data.events || []).length) {
            s.lastEvent = Date.now();
          }
          if (first) {
            // anything that happened before the first cursor: catch up once
            await Promise.all(ids.map((id) => refresh(id).catch(() => undefined)));
          } else {
            await handle(data.events || []);
          }
        } catch (e) {
          // offline or a server hiccup: try again on the next tick
        }
        const now = Date.now();
        delay = hooks.filter('pollDelay', s.open && now - s.lastActive < 60000 ? activeMs : idleDelay(idleMs, now - Math.max(s.lastActive, s.lastEvent)));
      }
      polling = false;
      if (!stopped) {
        window.clearTimeout(timer);
        timer = window.setTimeout(tick, delay);
      }
    };
    live.current.kick = () => {
      window.clearTimeout(timer);
      timer = window.setTimeout(tick, 50);
    };
    live.current.handle = handle;
    tick();
    return () => {
      stopped = true;
      window.clearTimeout(timer);
    };
  }, []);

  // typing dots fade out on their own
  useEffect(() => {
    const until = currentId ? typingUntil[currentId] || 0 : 0;
    if (until > Date.now()) {
      const t = window.setTimeout(() => setTypingUntil((x) => ({ ...x })), until - Date.now() + 20);
      return () => window.clearTimeout(t);
    }
    return undefined;
  }, [typingUntil, currentId]);

  // ---- actions ----------------------------------------------------------------------------------------------------------
  const send = async (text: string, files: Attachment[], retryKey?: string): Promise<boolean> => {
    hooks.run('sending');
    const key = retryKey || 'l' + Date.now() + Math.random().toString(36).slice(2, 6);
    const temp: Message = {
      seq: Number.MAX_SAFE_INTEGER,
      author: 'contact',
      name: null,
      initials: null,
      text,
      channel: 'chat',
      at: new Date().toISOString(),
      attachments: files,
      local: 'sending',
      key,
    };
    setPending((list) => [...list.filter((m) => m.key !== key), temp]);
    setError(null);
    touch();
    try {
      if (!live.current.currentId) {
        const d = live.current.draft;
        const body: Record<string, unknown> = { text, page: pageOf(hooks, cfg) };
        if (d.name.trim()) {
          body.name = d.name.trim();
        }
        if (d.email.trim()) {
          body.email = d.email.trim();
        }
        if (d.topic.trim()) {
          body.topic = d.topic.trim();
        }
        if (d.phone && d.phone.trim()) {
          body.phone = d.phone.trim();
          body.phone_country = d.country;
        }
        if (opening) {
          Object.assign(body, opening.body);
        }
        const data = await client.call<{ conversation: Conversation; messages: Message[]; contact: Contact }>('visitor/conversations', { body });
        // the first message under the terms line: the server set silc_terms
        setPrivacy(loader.privacy());
        loader.recheck();
        setContact(data.contact);
        hooks.run('chatStarted', data);
        upsert(data.conversation);
        setMessages((all) => ({ ...all, [data.conversation.id]: merge(all[data.conversation.id], data.messages) }));
        setCurrentId(data.conversation.id);
        live.current.currentId = data.conversation.id;
        analytics.started(data.conversation.id, opening ? opening.source : 'launcher', opening ? opening.params : undefined);
        if (d.email.trim()) {
          analytics.lead(data.conversation.id);
          hooks.run('emailGiven', d.email.trim(), data);
        }
        hooks.run('openingUsed');
        setOpening(null);
        live.current.kick();
        if (data.conversation.handler === 'ai' || data.conversation.aiHelping) {
          askAi(data.conversation.id, lastSeq(data.messages));
        }
      } else {
        const id = live.current.currentId;
        const data = await client.call<{ conversation: Conversation; messages: Message[] }>(`visitor/conversations/${id}/messages`, {
          body: { text, attachments: files.map((f) => f.id) },
        });
        upsert(data.conversation);
        setMessages((all) => ({ ...all, [id]: merge(all[id], data.messages) }));
        if (data.conversation.handler === 'ai' || data.conversation.aiHelping) {
          askAi(id, lastSeq(merge(live.current.messages[id], data.messages)));
        }
      }
      setPending((list) => list.filter((m) => m.key !== key));
      return true;
    } catch (e) {
      setPending((list) => list.map((m) => (m.key === key ? { ...m, local: 'failed' } : m)));
      setError(e instanceof ApiError ? e.message : __('Something went wrong. Please try again.', 'sales-igniter-live-chat-ai-chatbot-lite'));
      return false;
    }
  };

  // The AI's answer, word by word (server-sent events). Where streaming fails the answer still arrives by the usual
  // updates (the server's tick answers chats the widget never asked about).
  const askAi = (id: string, after: number): void => {
    if (live.current.asking[id]) {
      return;
    }
    live.current.asking[id] = true;
    const put = (next: (old: AiStream) => AiStream | null): void =>
      setStreams((all) => ({ ...all, [id]: next(all[id] || { text: '', status: null, after }) }));
    put(() => ({ text: '', status: null, after }));
    client
      .stream(`visitor/conversations/${id}/ai`, { after_seq: after, page: pageOf(hooks, cfg) }, (event, data) => {
        if (event === 'delta' && typeof data.text === 'string') {
          put((old) => ({ ...old, text: old.text + data.text, status: null }));
        } else if (event === 'status' && typeof data.text === 'string') {
          put((old) => ({ ...old, status: data.text }));
        } else if (event === 'done' && data.conversation) {
          upsert(data.conversation);
          setMessages((all) => ({ ...all, [id]: merge(all[id], data.messages || []) }));
          put(() => null);
        } else if (event === 'error' && typeof data.message === 'string' && data.message !== 'taken_over') {
          setError(data.message);
        }
      })
      .then((streamed) => (streamed ? undefined : refresh(id)))
      .catch(() => undefined)
      .then(() => {
        live.current.asking[id] = false;
        put(() => null);
        live.current.kick();
      });
  };

  const retry = (m: Message): void => {
    void send(m.text, m.attachments, m.key);
  };

  const upload = async (file: File): Promise<Attachment> => {
    const id = live.current.currentId;
    if (!id) {
      throw new ApiError(400, 'silc_upload', __('Send a message first, then add files.', 'sales-igniter-live-chat-ai-chatbot-lite'), null);
    }
    const form = new FormData();
    form.append('file', file, file.name);
    const data = await client.call<{ attachment: Attachment }>(`visitor/conversations/${id}/attachments`, { form });
    return data.attachment;
  };

  const typing = (text: string): void => {
    touch();
    const id = live.current.currentId;
    if (!id) {
      return;
    }
    const post = (body: Record<string, unknown>): void => {
      live.current.lastTyping = Date.now();
      client.call(`visitor/conversations/${id}/typing`, { body }).catch(() => undefined);
    };
    if (hooks.filter('typing', false, { text, last: live.current.lastTyping, post })) {
      return;
    }
    if (Date.now() - live.current.lastTyping >= 3000) {
      post({});
    }
  };

  const handoff = (): void => {
    if (!currentId) {
      return;
    }
    client
      .call<{ conversation: Conversation; messages: Message[] }>(`visitor/conversations/${currentId}/handoff`, { body: {} })
      .then((data) => {
        upsert(data.conversation);
        setMessages((all) => ({ ...all, [data.conversation.id]: merge(all[data.conversation.id], data.messages) }));
      })
      .catch((e: ApiError) => setError(e.message));
  };

  const saveEmail = async (email: string): Promise<string | null> => {
    if (!currentId) {
      return __('Send a message first.', 'sales-igniter-live-chat-ai-chatbot-lite');
    }
    try {
      const data = await client.call<{ contact: Contact }>(`visitor/conversations/${currentId}/email`, { body: { email } });
      setContact(data.contact);
      analytics.lead(currentId);
      hooks.run('emailGiven', email, data);
      return null;
    } catch (e) {
      return e instanceof ApiError ? e.message : __('Please check the email address.', 'sales-igniter-live-chat-ai-chatbot-lite');
    }
  };

  // the visitor's phone number (the email card, "Add your phone number"), and a call-back request
  const savePhone = async (phone: string, country: string, callback: boolean, when: string): Promise<string | null> => {
    const id = live.current.currentId;
    if (!id) {
      return __('Send a message first.', 'sales-igniter-live-chat-ai-chatbot-lite');
    }
    try {
      const data = await client.call<{ contact: Contact; conversation: Conversation }>(`visitor/conversations/${id}/phone`, {
        body: { phone, phone_country: country, callback, when },
      });
      setContact(data.contact);
      upsert(data.conversation);
      hooks.run('phoneGiven', data);
      return null;
    } catch (e) {
      return e instanceof ApiError ? e.message : __('Please check the phone number.', 'sales-igniter-live-chat-ai-chatbot-lite');
    }
  };

  const rate = async (rating: 'good' | 'bad', comment: string): Promise<string | null> => {
    const id = live.current.currentId;
    if (!id) {
      return null;
    }
    try {
      const data = await client.call<{ conversation: Conversation }>(`visitor/conversations/${id}/rating`, { body: { rating, comment } });
      upsert(data.conversation);
      return null;
    } catch (e) {
      return e instanceof ApiError ? e.message : __('Something went wrong. Please try again.', 'sales-igniter-live-chat-ai-chatbot-lite');
    }
  };

  // ---- chat terms ---------------------------------------------------------------------------------------------------------
  const termsText = status && status.terms ? status.terms : null;
  const openTerms = (opener: HTMLElement): void => {
    termsOpener.current = opener;
    setTermsError(null);
    setPrivacy(loader.privacy());
    setTermsOpen(true);
  };
  const closeTerms = (): void => {
    setTermsOpen(false);
    const back = termsOpener.current;
    window.setTimeout(() => {
      if (back && back.isConnected) {
        back.focus();
      } else {
        const el = panel.current && (panel.current.querySelector('[data-autofocus]') as HTMLElement | null);
        if (el) {
          el.focus();
        }
      }
    }, 0);
  };
  const answerTerms = async (agree: boolean): Promise<void> => {
    setTermsBusy(true);
    setTermsError(null);
    try {
      await client.call('visitor/terms', { body: { agree } });
    } catch (e) {
      setTermsError(e instanceof ApiError ? e.message : __('Something went wrong. Please try again.', 'sales-igniter-live-chat-ai-chatbot-lite'));
    }
    setTermsBusy(false);
    setPrivacy(loader.privacy());
    loader.recheck();
  };
  const termsLine =
    termsText && termsText.line && !termsAnswered ? <TermsLine terms={termsText} onOpen={openTerms} /> : null;
  // on the conversation list, the way back to the terms (to withdraw) whatever the line does
  const termsLink =
    termsText && (termsText.line || privacy.terms) ? (
      <button type="button" class="btn-link btn-link--small" aria-haspopup="dialog" onClick={(e) => openTerms(e.currentTarget as HTMLElement)}>
        {termsText.text.title}
      </button>
    ) : null;

  // ---- what the parts add ---------------------------------------------------------------------------------------------
  const pick = (id: string): void => {
    setTab(id);
    const picked = live.current.tabs.find((t) => t.id === id);
    if (picked && picked.onPick) {
      picked.onPick();
    }
  };
  const parts = useMemo(() => hooks.filter<SilcChatPart[]>('chatParts', []), []);
  const slots = joinSlots(
    parts.map((part) =>
      part({
        cfg,
        loader,
        client,
        view,
        contact,
        conversations: convs,
        currentId,
        followed: followedIds(currentId, convs),
        show: setView,
        open: (id) => live.current.openConversation(id),
        proved: (p) => {
          setContact(p.contact);
          setConvs([...p.conversations].sort(byRecent));
        },
        pick,
        focus: autofocus,
        events: (list) => {
          live.current.handle(list).catch(() => undefined);
        },
        kick: () => live.current.kick(),
      })
    )
  );
  live.current.tabs = slots.tabs;
  const screen = view in slots.screens;
  const shownTabs = slots.tabs.filter((t) => t.shown);
  const tabbed = shownTabs.length > 0 && view !== 'loading' && !screen;
  const onChat = !tabbed || tab === 'chat';
  const tabIds = ['chat', ...shownTabs.map((t) => t.id)];

  // ---- render -----------------------------------------------------------------------------------------------------------
  const siteName = cfg.siteName || document.title;
  const statusLine = describe(status, cfg, view === 'chat' ? current : null);

  return (
    <div
      ref={panel}
      class={`panel${open ? '' : ' is-hidden'}`}
      role="dialog"
      aria-modal={full ? 'true' : 'false'}
      aria-labelledby="silc-title"
      hidden={!open}
      onKeyDown={(e) => {
        if (e.key === 'Escape') {
          e.stopPropagation();
          close();
        } else if (e.key === 'Tab' && full && panel.current) {
          trapFocus(e, panel.current);
        }
      }}
      onPointerDown={touch}
    >
      <header class="head">
        {view === 'chat' && onChat && convs.length > 0 ? (
          <button type="button" class="ibtn on-head" aria-label={__('All conversations', 'sales-igniter-live-chat-ai-chatbot-lite')} onClick={() => setView('home')}>
            <Icon name="back" size={20} />
          </button>
        ) : null}
        <Team team={status ? status.team : []} siteName={siteName} agent={current && current.agent} show={setting<unknown>(cfg, 'widget.show_team', true) !== false} />
        <div class="head__text">
          <strong id="silc-title" class="head__name">
            {current && current.agent ? current.agent.name : siteName}
          </strong>
          {screen ? null : (
            <span class="head__status">
              <i class={`dot ${statusLine.tone}`} aria-hidden="true" />
              {statusLine.text}
            </span>
          )}
        </div>
        {view === 'chat' && onChat && currentId && setting<string>(cfg, 'prechat.phone', 'off') !== 'off' ? (
          <button
            type="button"
            class={`ibtn on-head${phoneOpen ? ' is-on' : ''}`}
            aria-label={contact && contact.phone ? __('Change your phone number', 'sales-igniter-live-chat-ai-chatbot-lite') : __('Add your phone number', 'sales-igniter-live-chat-ai-chatbot-lite')}
            aria-pressed={phoneOpen ? 'true' : 'false'}
            onClick={() => setPhoneOpen((x) => !x)}
          >
            <Icon name="phone" size={18} />
          </button>
        ) : null}
        <button type="button" class="ibtn on-head" aria-label={__('Close the chat', 'sales-igniter-live-chat-ai-chatbot-lite')} onClick={close}>
          <Icon name="close" size={20} />
        </button>
      </header>

      {tabbed ? (
        <div
          class="tabs"
          role="tablist"
          aria-label={__('Support', 'sales-igniter-live-chat-ai-chatbot-lite')}
          onKeyDown={(e) => {
            if (/^(Arrow(Left|Right)|Home|End)$/.test(e.key)) {
              e.preventDefault();
              const at = tabIds.indexOf(tab);
              const step = e.key === 'ArrowLeft' ? tabIds.length - 1 : 1;
              const t = e.key === 'Home' ? tabIds[0] : e.key === 'End' ? tabIds[tabIds.length - 1] : tabIds[(at + step) % tabIds.length];
              pick(t);
              const el = panel.current && (panel.current.querySelector('#silc-tab-' + t) as HTMLElement | null);
              if (el) {
                el.focus();
              }
            }
          }}
        >
          {tabIds.map((t) => (
            <button
              key={t}
              type="button"
              role="tab"
              id={'silc-tab-' + t}
              class="tab"
              aria-selected={tab === t}
              aria-controls={'silc-pane-' + t}
              tabIndex={tab === t ? 0 : -1}
              onClick={() => pick(t)}
            >
              {t === 'chat' ? _x('Chat', 'a tab of the chat panel', 'sales-igniter-live-chat-ai-chatbot-lite') : (shownTabs.find((x) => x.id === t) as SilcChatTab).label}
            </button>
          ))}
        </div>
      ) : null}

      <div
        class="pane"
        id="silc-pane-chat"
        role={tabbed ? 'tabpanel' : undefined}
        aria-labelledby={tabbed ? 'silc-tab-chat' : undefined}
        hidden={!onChat}
      >
        {view === 'loading' ? (
          <div class="loading" aria-live="polite">
            <span class="dots" aria-hidden="true">
              <i />
              <i />
              <i />
            </span>
            <span class="sr">{__('Loading the chat', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
          </div>
        ) : null}

        {screen ? (slots.screens[view] as preact.ComponentChildren) : null}

        {view === 'home' ? (
          <Home
            title={String(setting(cfg, 'widget.title', __('Hi, how can we help?', 'sales-igniter-live-chat-ai-chatbot-lite')))}
            convs={listed}
            siteName={siteName}
            onOpen={openConversation}
            onNew={() => startNew()}
            extra={slots.home}
            footer={termsLink}
          />
        ) : null}

        {view === 'prechat' ? (
          <Prechat
            cfg={cfg}
            status={status}
            values={draft}
            extra={slots.prechat}
            terms={termsLine}
            onSkip={(values) => {
              setDraft(values);
              live.current.draft = values;
              setView('chat');
            }}
            onStart={(values) => {
              setDraft(values);
              live.current.draft = values;
              setView('chat');
              void send(values.text.trim(), []);
            }}
          />
        ) : null}

        {view === 'chat' ? (
          <>
            <ChatView
              cfg={cfg}
              status={status}
              contact={contact}
              conversation={current}
              messages={[...(currentId ? messages[currentId] || [] : opening ? [opening.greeting] : []), ...pending]}
              typing={Boolean(currentId && (typingUntil[currentId] || 0) > Date.now() && !streams[currentId])}
              stream={currentId ? streams[currentId] || null : null}
              error={error}
              onDismissError={() => setError(null)}
              onRetry={retry}
              onHandoff={handoff}
              onEmail={saveEmail}
              onPhone={savePhone}
              phoneOpen={phoneOpen}
              onPhoneClose={() => setPhoneOpen(false)}
              onRate={rate}
              askEmail={hooks.filter('askEmail', true)}
              extra={slots.messages}
              bubble={slots.bubble}
            />
            <Composer
              canAttach={Boolean(currentId)}
              closed={Boolean(current && current.status === 'resolved')}
              onSend={(text, files) => send(text, files)}
              onTyping={typing}
              upload={upload}
              terms={currentId ? null : termsLine}
              parts={slots.composer}
            />
          </>
        ) : null}
      </div>

      {slots.tabs.map((t) =>
        (tabbed && t.shown) || t.keep ? (
          <div key={t.id} class="pane" id={'silc-pane-' + t.id} role="tabpanel" aria-labelledby={'silc-tab-' + t.id} hidden={onChat || tab !== t.id}>
            {t.pane}
          </div>
        ) : null
      )}

      {termsOpen && termsText ? (
        <TermsDialog
          terms={termsText}
          privacy={privacy}
          busy={termsBusy}
          error={termsError}
          onAgree={() => void answerTerms(true)}
          onWithdraw={() => void answerTerms(false)}
          onClose={closeTerms}
        />
      ) : null}
    </div>
  );
}

/** The panel covers the whole screen on a phone (chat.css, max-width 480 px): it is then a modal dialog. */
function useFullScreen(): boolean {
  const query = useMemo(() => window.matchMedia('(max-width: 480px)'), []);
  const [full, setFull] = useState(query.matches);
  useEffect(() => {
    const on = () => setFull(query.matches);
    query.addEventListener('change', on);
    return () => query.removeEventListener('change', on);
  }, [query]);
  return full;
}

function describe(status: Status | null, cfg: SilcWidgetBoot, current: Conversation | null): { tone: string; text: string } {
  // an open chat says who is answering it, whatever the status said when the widget opened (QA LC-QA-19)
  if (current && current.status !== 'resolved' && current.handler === 'human' && current.agent) {
    return { tone: 'green', text: String(setting(cfg, 'widget.reply_time', __('Usually replies in a few minutes', 'sales-igniter-live-chat-ai-chatbot-lite'))) };
  }
  if (current && current.status !== 'resolved' && current.handler === 'ai') {
    return { tone: 'blue', text: __('Our AI assistant can help right now', 'sales-igniter-live-chat-ai-chatbot-lite') };
  }
  if (!status) {
    return { tone: 'grey', text: '' };
  }
  if (status.online) {
    return { tone: 'green', text: String(setting(cfg, 'widget.reply_time', __('Usually replies in a few minutes', 'sales-igniter-live-chat-ai-chatbot-lite'))) };
  }
  if (status.ai) {
    return { tone: 'blue', text: __('Our AI assistant can help right now', 'sales-igniter-live-chat-ai-chatbot-lite') };
  }
  if (status.nextOpen) {
    const at = new Date(status.nextOpen);
    const sameDay = at.toDateString() === new Date().toDateString();
    const time = at.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    const day = at.toLocaleDateString([], { weekday: 'short' });
    return {
      tone: 'amber',
      text: sameDay
        ? sprintf(/* translators: %s: a time today */ __("We're away · back at %s", 'sales-igniter-live-chat-ai-chatbot-lite'), time)
        : sprintf(/* translators: 1: a day of the week, shortened, 2: a time */ __("We're away · back %1$s %2$s", 'sales-igniter-live-chat-ai-chatbot-lite'), day, time),
    };
  }
  return { tone: 'amber', text: __("We're away right now", 'sales-igniter-live-chat-ai-chatbot-lite') };
}

function Team({ team, siteName, agent, show }: { team: { name: string; initials: string }[]; siteName: string; agent: { name: string; initials: string } | null; show: boolean }) {
  const people = agent ? [agent] : show ? team.slice(0, 3) : [];
  if (!people.length) {
    return (
      <span class="team" aria-hidden="true">
        <span class="av av--head">{(siteName || '?').trim().slice(0, 1).toUpperCase()}</span>
      </span>
    );
  }
  return (
    <span class="team" aria-hidden="true">
      {people.map((p, i) => (
        <span key={p.name + i} class={`av av--head tone${i % 3}`}>
          {p.initials}
        </span>
      ))}
    </span>
  );
}

// ---- mount ------------------------------------------------------------------------------------------------------------

let control: Control | null = null;

/**
 * A loader from an older build (a page cache or optimiser that kept it after an update) may lack calls this bundle
 * makes: missing ones get safe defaults instead of breaking the chat (go-live 2026-10-12,
 * "t.privacy is not a function").
 */
const withDefaults = (loader: Partial<SilcLoaderApi> & { launcher: { focus(): void } }, restBase: string): SilcLoaderApi => ({
  setBadge: () => undefined,
  setOpen: () => undefined,
  stopPolling: () => undefined,
  privacy: () => ({ banner: null, declined: false, agreed: false, terms: null }),
  recheck: () => undefined,
  hooks: createHooks(),
  transport: baseTransport(restBase),
  ...loader,
});

// the loader may have set `open` already (a host page may call it): keep it
window.silcChat = Object.assign(window.silcChat || {}, {
  refresh() {
    if (control) {
      control.refresh();
    }
  },
  mount(root: ShadowRoot, cfg: SilcWidgetBoot, host: HTMLElement, given: SilcLoaderApi) {
    if (control) {
      control.toggle();
      return;
    }
    const loader = withDefaults(given, cfg.restUrl);
    loader.stopPolling();
    if (!loader.hooks.filter('storage', true, cfg)) {
      blockStorage();
    }
    setLinkHosts(cfg.linkHosts);
    setWords(cfg);
    control = { toggle: () => undefined, refresh: () => undefined };
    const style = document.createElement('style');
    style.textContent = css;
    root.appendChild(style);
    loader.hooks.run('chat', { jsx, jsxs, useState, useEffect, useLayoutEffect, useMemo, useRef, ApiError, Linkified, aiLinkAllowed }, root);
    setLabels(loader.hooks.filter('labels', labels()));
    const el = document.createElement('div');
    el.className = 'app';
    root.appendChild(el);
    render(<App cfg={cfg} loader={loader} control={control} />, el);
  },
});
