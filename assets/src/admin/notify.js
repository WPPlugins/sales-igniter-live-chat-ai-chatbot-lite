// In-app notifications (PLAN §13): a sound, and a browser notification while the tab is in the background, when a
// visitor writes in a chat that is yours or nobody's, or a request for a person runs out of time. Nothing for the chat
// you are looking at.
import { __ } from '@wordpress/i18n';
import { api, boot } from './api';
import * as rt from './realtime';

const SOUND_KEY = 'silc_sound';
let started = false;

export function soundOn() {
  try {
    return window.localStorage.getItem(SOUND_KEY) !== 'off';
  } catch (e) {
    return true;
  }
}

export function setSound(on) {
  try {
    window.localStorage.setItem(SOUND_KEY, on ? 'on' : 'off');
  } catch (e) {
    // private mode: the default stays
  }
}

/** A soft two-note chime made on the spot (no audio file). */
export function chime() {
  try {
    const ctx = new (window.AudioContext || window.webkitAudioContext)();
    [880, 1175].forEach((freq, i) => {
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      const t = ctx.currentTime + i * 0.14;
      osc.frequency.value = freq;
      gain.gain.setValueAtTime(0.0001, t);
      gain.gain.exponentialRampToValueAtTime(0.14, t + 0.02);
      gain.gain.exponentialRampToValueAtTime(0.0001, t + 0.3);
      osc.connect(gain).connect(ctx.destination);
      osc.start(t);
      osc.stop(t + 0.32);
    });
    window.setTimeout(() => ctx.close(), 900);
  } catch (e) {
    // no audio: fine
  }
}

function inFront() {
  return document.visibilityState === 'visible' && document.hasFocus();
}

const prefs = () => boot.notify || {};

async function alert(conversation, kind) {
  if (!conversation) {
    return;
  }
  const front = inFront();
  if (front && rt.watching() === conversation && kind !== 'escalation') {
    return;
  }
  if (prefs().sound !== false && soundOn()) {
    chime();
  }
  if (front || prefs().browser === false || !('Notification' in window) || window.Notification.permission !== 'granted') {
    return;
  }
  let summary = null;
  try {
    summary = (await api(`notifications/summary/${conversation}`)).summary;
  } catch (e) {
    return;
  }
  try {
    // one notification per chat: a later one with the same tag replaces it
    const n = new window.Notification(summary.title, { body: summary.body, tag: summary.tag, icon: (boot.assetsUrl || '') + 'img/app-icon-192.png' });
    n.onclick = () => {
      window.focus();
      window.location.hash = `#/inbox/all/${conversation}`;
      n.close();
    };
  } catch (e) {
    // Android Chrome only allows notifications from a service worker
  }
}

/** A reminder came due (or a chat moved to me): sound, and a browser notification when the app is in the back. */
function nudge(p) {
  if (prefs().sound !== false && soundOn()) {
    chime();
  }
  if (inFront() || prefs().browser === false || !('Notification' in window) || window.Notification.permission !== 'granted') {
    return;
  }
  try {
    const n = new window.Notification(p.title || __('Reminder', 'sales-igniter-live-chat-ai-chatbot-lite'), { body: p.body || '', tag: `${p.conversation}:reminder`, icon: (boot.assetsUrl || '') + 'img/app-icon-192.png' });
    n.onclick = () => {
      window.focus();
      window.location.hash = `#/inbox/all/${p.conversation}`;
      n.close();
    };
  } catch (e) {
    // Android Chrome: see above
  }
}

export function start() {
  if (started || !boot.user || !boot.user.caps || !boot.user.caps.silc_answer_chats) {
    return;
  }
  started = true;
  rt.subscribe((type, e) => {
    if (type !== 'event' || !e || !e.payload) {
      return;
    }
    if (e.type === 'contact.message') {
      const assignee = e.payload.assignee;
      if (assignee === null || assignee === undefined || Number(assignee) === Number(boot.user.id)) {
        alert(e.payload.conversation, 'message');
      }
    } else if (e.type === 'escalation.created') {
      alert(e.payload.conversation, 'escalation');
    } else if (e.type === 'operator.nudge' && Number(e.payload.user) === Number(boot.user.id)) {
      nudge(e.payload);
    }
  });
}
