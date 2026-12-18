// The operator app's realtime hub (PLAN §5.2): one poll loop (`GET /events?scope=operator`, every 3 s, 10 s when the tab
// is hidden) and the presence heartbeat (`POST /presence`, every 30 s, says whether the operator was active). Screens
// subscribe; events carry ids and states only, screens fetch what changed. The poll slows while nothing happens
// (pace.ts: 3 s becomes 6 s after 2 quiet minutes and 9 s after 5; hidden 10 s becomes 20 s and 30 s), back to 3 s on any
// event, key, click or the tab coming back.
//
// `extend()` lets an extension change how this works: `request` carries the poll and the heartbeat instead of `api()`;
// `connect(hub)` starts a channel that pushes events (see there) while the poll slows to a 30 s catch-up.
import { api, boot } from './api';
import { QUIET_SLOW, idleDelay } from '../widget/pace';

const listeners = new Set();
const state = { cursor: null, watch: null, counts: null, presence: null, lastActivity: Date.now(), lastEvent: Date.now(), started: false, polling: false, timer: 0, channel: null, live: false };
const seen = new Set();
const SEEN_MOST = 500;
const CATCH_UP_MS = 30000;
const way = { request: (path, options) => api(path, options), connect: null };

/** Changes how events travel. Called while the scripts load: `{ request, connect }`, each optional. */
export function extend(next) {
  Object.assign(way, next);
}

function emit(type, data) {
  listeners.forEach((fn) => {
    try {
      fn(type, data);
    } catch (e) {
      // one broken screen must not stop the others
    }
  });
}

/** Subscribe to 'event' (a realtime event), 'counts' (inbox counts) and 'presence' ({status, online}). */
export function subscribe(fn) {
  listeners.add(fn);
  return () => listeners.delete(fn);
}

export function counts() {
  return state.counts;
}

export function presence() {
  return state.presence;
}

export function setCounts(next) {
  if (next) {
    state.counts = next;
    emit('counts', next);
  }
}

/** The conversation whose own channel (typing, seen) the poll should include. */
export function watch(id) {
  if (state.watch !== id) {
    state.watch = id;
    wantChannels();
    kick();
  }
}

/** The conversation on screen (the inbox watches it). */
export function watching() {
  return state.watch;
}

/** Whether events currently arrive through a pushing channel, not only the poll. */
export function pushLive() {
  return state.live;
}

function wantChannels() {
  if (state.channel) {
    state.channel.watching(state.watch);
  }
}

/** Each event once, however often it arrives (a bounded list of ids). */
function deliver(e) {
  const id = e ? Number(e.id) : 0;
  if (e && !seen.has(id)) {
    seen.add(id);
    if (seen.size > SEEN_MOST) {
      seen.delete(seen.values().next().value);
    }
    emit('event', e);
  }
}

export function activity() {
  const now = Date.now();
  const slowed = now - Math.max(state.lastActivity, state.lastEvent) >= QUIET_SLOW;
  state.lastActivity = now;
  if (slowed) {
    // the poll had slowed down: its normal pace again, now
    kick();
  }
}

export async function beat(online) {
  const data = { active: Date.now() - state.lastActivity < 120000 };
  if (online !== undefined) {
    data.online = online;
  }
  const res = await way.request('presence', { method: 'POST', data });
  state.presence = { status: res.status, online: res.online };
  emit('presence', state.presence);
  setCounts(res.counts);
  return res;
}

function kick() {
  if (state.started) {
    window.clearTimeout(state.timer);
    state.timer = window.setTimeout(poll, 50);
  }
}

async function poll() {
  if (state.polling) {
    return; // a kick during a poll: the running one reschedules
  }
  state.polling = true;
  const hidden = document.visibilityState === 'hidden';
  try {
    const watchQuery = state.watch ? `&watch[]=${encodeURIComponent(state.watch)}` : '';
    // no cursor on the first poll: the server answers with the current one
    const res = await way.request(`events?scope=operator${state.cursor === null ? '' : '&cursor=' + state.cursor}${watchQuery}`);
    const first = state.cursor === null;
    state.cursor = Number(res.cursor) || 0;
    if (!first) {
      (res.events || []).forEach(deliver);
      if ((res.events || []).length) {
        state.lastEvent = Date.now();
      }
    }
  } catch (e) {
    // logged out, offline or a hiccup: next tick
  }
  state.polling = false;
  window.clearTimeout(state.timer);
  state.timer = window.setTimeout(poll, nextDelay(hidden, Date.now()));
}

/** The next poll: the catch-up while events are pushed, else 3 s (10 s hidden), slower while nothing happens. */
export function nextDelay(hidden, now) {
  if (state.live) {
    return CATCH_UP_MS;
  }
  return idleDelay(hidden ? 10000 : 3000, now - Math.max(state.lastActivity, state.lastEvent));
}

/**
 * Starts the pushing channel, if there is one. `way.connect(hub)` returns `{ watching(conversationId) }` and calls
 * `hub.deliver(event)` for each event and `hub.live(on)` when it comes up or goes down. Back on the poll (or just
 * connected), one poll at once catches up on anything sent in between.
 */
function connectChannel() {
  if (!way.connect) {
    return;
  }
  state.channel = way.connect({
    deliver,
    live(on) {
      state.live = on;
      emit('socket', on);
      kick();
    },
  });
  wantChannels();
}

export function start() {
  if (state.started || !boot.user || !boot.user.caps || !boot.user.caps.silc_answer_chats) {
    return;
  }
  state.started = true;
  ['keydown', 'pointerdown'].forEach((type) => window.addEventListener(type, activity, { passive: true }));
  // back to the tab: ask now, at the normal pace again
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState !== 'hidden') {
      state.lastEvent = Date.now();
      kick();
    }
  });
  poll();
  connectChannel();
  beat().catch(() => undefined);
  window.setInterval(() => beat().catch(() => undefined), 30000);
}
