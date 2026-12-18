// The widget loader: draws the launcher in a Shadow DOM (theme CSS stays out) and loads the chat bundle only when
// the launcher is opened. Kept tiny (budget: 30 KB gzipped, checked by the build).
// A plain page view makes no request and writes no cookie or storage. Only a visitor with a chat in progress (ids in
// localStorage, set by the chat bundle) is polled in the background, so a reply shows on the badge on any page.
// `window.silcChat.open()` opens the panel; it exists as soon as this script has run (a call before the widget is
// ready waits). Scripts that add to the widget (extras.ts) run first, and do nothing here when there are none.
import css from './loader.css';
import { bannerSays, browserEnv, declined, readTerms, termsAgreed } from './consent';
import { baseTransport, createHooks } from './extras';
import { idleDelay } from './pace';
import { __, _n, setWords, sprintf } from '@wordpress/i18n';

const boot = window.silcWidget;
const hooks = createHooks();
const transport = baseTransport(boot ? boot.restUrl : '');

const WATCH = 'silc_watch';
const UNREAD = 'silc_unread';

/** `storage` filter: no storage at all. */
let noStorage = false;

/** The chat bundle's api, once it has loaded (the loader itself sets only `open`). */
function chatApi(): SilcChatApi | null {
  return window.silcChat && window.silcChat.mount ? window.silcChat : null;
}

// `window.silcChat.open()` from the host page: at once when the widget is ready, else as soon as it is
let opener: (() => void) | null = null;
let openAsked = false;
// `hold` filter: the widget starts on the first open
let lazyBoot: (() => void) | null = null;
window.silcChat = Object.assign(window.silcChat || {}, {
  open: () => {
    if (opener) {
      opener();
      return;
    }
    openAsked = true;
    if (lazyBoot) {
      const fetchBoot = lazyBoot;
      lazyBoot = null;
      fetchBoot();
    }
  },
});

function load(key: string): string | null {
  if (noStorage) {
    return null;
  }
  try {
    return window.localStorage.getItem(key);
  } catch (e) {
    return null;
  }
}

function save(key: string, value: string): void {
  if (noStorage) {
    return;
  }
  try {
    window.localStorage.setItem(key, value);
  } catch (e) {
    // private mode or blocked storage: the badge just doesn't survive a page change
  }
}

function watched(): string[] {
  try {
    const ids = JSON.parse(load(WATCH) || '[]');
    return Array.isArray(ids) ? ids.filter((id) => typeof id === 'string' && /^[0-9A-Za-z]{26}$/.test(id)).slice(0, 5) : [];
  } catch (e) {
    return [];
  }
}

function eventsPath(cursor: number, ids: string[]): string {
  // no cursor on the first poll: the server answers with the current one
  return 'events?' + ['scope=visitor', ...(cursor >= 0 ? ['cursor=' + cursor] : []), ...ids.map((id) => 'watch[]=' + id)].join('&');
}

/** The accent darkened until white text on it reaches 4.5:1 (WCAG AA), for buttons and badges with text. */
function inkFor(hex: string): string {
  const m = /^#?([0-9a-f]{6})$/i.exec(hex.trim());
  if (!m) {
    return '#d3450f';
  }
  const rgb = [0, 2, 4].map((i) => parseInt(m[1].slice(i, i + 2), 16));
  const lum = (c: number[]): number => {
    const f = (v: number): number => (v / 255 <= 0.03928 ? v / 255 / 12.92 : Math.pow((v / 255 + 0.055) / 1.055, 2.4));
    return 0.2126 * f(c[0]) + 0.7152 * f(c[1]) + 0.0722 * f(c[2]);
  };
  let c = rgb;
  for (let t = 0; t <= 0.9 && 1.05 / (lum(c) + 0.05) < 4.5; t += 0.03) {
    c = rgb.map((v) => Math.round(v * (1 - t)));
  }
  return '#' + c.map((v) => v.toString(16).padStart(2, '0')).join('');
}

/**
 * Keeps the launcher and the panel on what the visitor sees (go-live 2026-10-12). On a phone, a page wider than the
 * screen (a wide image or table) widens the layout viewport that `position: fixed` uses, and a launcher at its
 * bottom-right corner ends up off-screen. The gap between that corner (a 0×0 fixed element) and the visual viewport's
 * goes into CSS variables on the host; on a normal page they are all 0 and the full viewport.
 */
function anchorToScreen(host: HTMLElement, corner: HTMLElement): void {
  const vv = window.visualViewport;
  if (!vv) {
    return;
  }
  const px = (name: string, value: number): void => host.style.setProperty(name, Math.round(value) + 'px');
  let queued = false;
  const update = (): void => {
    queued = false;
    const edge = corner.getBoundingClientRect();
    px('--silc-vv-right', Math.max(0, edge.left - (vv.offsetLeft + vv.width)));
    px('--silc-vv-bottom', Math.max(0, edge.top - (vv.offsetTop + vv.height)));
    px('--silc-vv-left', Math.max(0, vv.offsetLeft));
    px('--silc-vv-top', Math.max(0, vv.offsetTop));
    px('--silc-vv-width', vv.width);
    px('--silc-vv-height', vv.height);
  };
  const queue = (): void => {
    if (!queued) {
      queued = true;
      window.requestAnimationFrame(update);
    }
  };
  update();
  vv.addEventListener('resize', queue);
  vv.addEventListener('scroll', queue);
  window.addEventListener('resize', queue);
  window.addEventListener('load', queue);
  // content that loads later (images, embeds) can widen the page
  if (typeof ResizeObserver === 'function') {
    new ResizeObserver(queue).observe(document.documentElement);
  }
}

function start(cfg: SilcWidgetBoot): void {
  if (document.getElementById('silc-widget-host')) {
    return;
  }
  noStorage = !hooks.filter('storage', true, cfg);
  setWords(cfg);
  const host = document.createElement('div');
  host.id = 'silc-widget-host';
  const root = host.attachShadow({ mode: 'open' });
  const style = document.createElement('style');
  style.textContent = css;
  const accent = String(cfg.settings['widget.accent'] || '#F85112');
  host.style.setProperty('--silc-accent', accent);
  host.style.setProperty('--silc-accent-ink', inkFor(accent));
  host.style.setProperty('--silc-head', String(cfg.settings['widget.header'] || '#10243D'));
  root.appendChild(style);
  if (cfg.settings['widget.position'] === 'left') {
    host.setAttribute('data-position', 'left');
  }

  const label = String(cfg.settings['widget.launcher_label'] || '').trim();
  const button = document.createElement('button');
  button.className = label ? 'launcher has-label' : 'launcher';
  button.type = 'button';
  button.setAttribute('aria-label', __('Open the chat', 'sales-igniter-live-chat-ai-chatbot-lite'));
  button.setAttribute('aria-expanded', 'false');
  button.innerHTML =
    '<svg class="i-chat" aria-hidden="true" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.4 8.4 0 0 1-9 8.4 8.6 8.6 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 1 1 16.1-3.8z"/></svg>' +
    '<svg class="i-close" aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 9l6 6 6-6"/></svg>' +
    '<span class="badge" hidden></span>';
  if (label) {
    const text = document.createElement('span');
    text.className = 'l-text';
    text.textContent = label;
    button.appendChild(text);
  }
  // `launcher` filter: something else stands in for the round button
  const stand = hooks.filter<SilcLauncher | null>('launcher', null, cfg);
  if (!stand) {
    root.appendChild(button);
  }
  const corner = document.createElement('span');
  corner.className = 'vp';
  corner.setAttribute('aria-hidden', 'true');
  root.appendChild(corner);
  document.body.appendChild(host);
  anchorToScreen(host, corner);
  const badge = button.querySelector('.badge') as HTMLElement;

  // the box above the launcher: no element until an extra asks for it
  let box: HTMLElement | null = null;
  const card = (): HTMLElement => {
    if (!box) {
      box = document.createElement('div');
      box.hidden = true;
      root.insertBefore(box, stand ? corner : button);
    }
    return box;
  };

  let unread = parseInt(load(UNREAD) || '0', 10) || 0;
  let timer = 0;
  let polling = true;

  const api: SilcLoaderApi = {
    launcher: stand || button,
    setBadge(count: number) {
      unread = Math.max(0, count);
      // a plain page view writes nothing: only a number that changed is kept
      if (String(unread) !== (load(UNREAD) || '0')) {
        save(UNREAD, String(unread));
      }
      if (stand) {
        stand.badge(unread);
        return;
      }
      badge.hidden = unread === 0;
      badge.textContent = unread > 9 ? '9+' : String(unread);
      button.setAttribute(
        'aria-label',
        unread
          ? sprintf(/* translators: %d: how many new messages */ _n('Open the chat (%d new)', 'Open the chat (%d new)', unread, 'sales-igniter-live-chat-ai-chatbot-lite'), unread)
          : __('Open the chat', 'sales-igniter-live-chat-ai-chatbot-lite'),
      );
    },
    setOpen(open: boolean) {
      host.classList.toggle('is-open', open);
      if (open && box) {
        box.hidden = true;
      }
      if (stand) {
        stand.expanded(open);
      } else {
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
      }
      if (open && !stand) {
        button.setAttribute('aria-label', __('Close the chat', 'sales-igniter-live-chat-ai-chatbot-lite'));
      } else if (!open) {
        api.setBadge(unread);
      }
    },
    stopPolling() {
      polling = false;
      window.clearTimeout(timer);
    },
    privacy: () => {
      const mode = String(cfg.consent || 'auto');
      const env = browserEnv();
      return {
        banner: bannerSays(mode, env),
        declined: declined(mode, env),
        agreed: termsAgreed(mode, env),
        terms: readTerms(env),
      };
    },
    recheck: () => hooks.run('termsChanged'),
    hooks,
    transport,
  };
  api.setBadge(unread);

  // background poll for a chat in progress, until the chat bundle takes over; slower while nothing happens (pace.ts)
  let cursor = -1;
  let pollRunning = false;
  let inFlight = false;
  let quietSince = Date.now();
  const idle = Math.max(2, Number(cfg.settings['realtime.poll_idle_seconds']) || 10) * 1000;
  const poll = (): void => {
    const ids = watched();
    if (!polling || ids.length === 0) {
      pollRunning = false;
      return;
    }
    pollRunning = true;
    if (document.visibilityState === 'hidden') {
      timer = window.setTimeout(poll, idle);
      return;
    }
    inFlight = true;
    transport
      .send(eventsPath(cursor, ids), { credentials: transport.credentials(), headers: transport.headers() })
      .then((r) => (r.ok ? r.json() : null))
      .then((data) => {
        if (!data || !polling) {
          return;
        }
        let fresh = 0;
        const known = cursor >= 0;
        const events = known ? data.events || [] : [];
        events.forEach((e: { type: string; payload: { author?: string; audience?: string } }) => {
          if (e.type === 'message.created' && e.payload.author !== 'contact' && e.payload.audience === 'public') {
            fresh++;
          }
        });
        if (events.length) {
          quietSince = Date.now();
        }
        if (fresh) {
          api.setBadge(unread + fresh);
        }
        cursor = Number(data.cursor) || 0;
      })
      .catch(() => undefined)
      .then(() => {
        inFlight = false;
        if (polling) {
          window.clearTimeout(timer);
          timer = window.setTimeout(poll, idleDelay(idle, Date.now() - quietSince));
        }
      });
  };
  // back to the tab: ask now, at the normal pace again
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState !== 'hidden' && polling && pollRunning && !inFlight) {
      quietSince = Date.now();
      window.clearTimeout(timer);
      poll();
    }
  });
  poll();

  let loading = false;
  const open = (): void => {
    const chat = chatApi();
    if (chat && chat.mount) {
      chat.mount(root, cfg, host, api);
      return;
    }
    if (loading) {
      return;
    }
    loading = true;
    host.classList.add('is-loading');
    const script = document.createElement('script');
    script.src = cfg.chatUrl;
    script.async = true;
    script.onload = () => {
      host.classList.remove('is-loading');
      const chat = chatApi();
      if (chat && chat.mount) {
        chat.mount(root, cfg, host, api);
      }
    };
    script.onerror = () => {
      loading = false;
      host.classList.remove('is-loading');
      hooks.run('chatFailed');
    };
    document.head.appendChild(script);
  };
  button.addEventListener('click', open);
  // the host page's own buttons: open, never close
  opener = () => {
    if (!host.classList.contains('is-open')) {
      if (stand && stand.opening) {
        stand.opening();
      }
      open();
    }
  };
  if (openAsked) {
    openAsked = false;
    opener();
  }

  hooks.run('started', {
    cfg,
    root,
    host,
    launcher: stand ? null : button,
    card,
    api,
    open,
    watched,
    watch(ids: string[]) {
      const list = watched();
      const fresh = ids.filter((id) => list.indexOf(id) < 0);
      if (!fresh.length) {
        return;
      }
      save(WATCH, JSON.stringify([...fresh.slice().reverse(), ...list].slice(0, 5)));
      const chat = chatApi();
      if (chat && chat.refresh) {
        chat.refresh();
      } else if (!pollRunning && polling) {
        poll();
      }
    },
    unread: () => unread,
    chatLoaded: () => Boolean(chatApi()),
    load,
    save,
  } as SilcWidgetParts);
}

const onPhone = (): boolean => window.matchMedia('(max-width: 600px)').matches;

function ready(cfg: SilcWidgetBoot): void {
  hooks.run('ready', cfg);
  const on = cfg.settings['widget.enabled'] !== false && !(cfg.settings['widget.phones'] === false && onPhone());
  if (!hooks.filter('enabled', on, cfg)) {
    return;
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => start(cfg));
  } else {
    start(cfg);
  }
}

if (boot) {
  (window.silcExtras || []).forEach((extra) => {
    try {
      extra({ boot, hooks, transport });
    } catch (e) {
      // an extra must never stop the chat
    }
  });
  const held = hooks.filter<(() => Promise<SilcWidgetBoot>) | null>('hold', null, boot);
  if (held) {
    lazyBoot = () => void held().then(ready);
  } else {
    ready(boot);
  }
}
