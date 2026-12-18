import { __, _x, sprintf } from '@wordpress/i18n';
import { boot } from '../api';
import { untilText } from './followups';
// Small display helpers for the inbox.

export const TONES = [
  { bg: '#FEF1EB', fg: '#C73E0C' },
  { bg: '#ECF2F9', fg: '#2F6099' },
  { bg: '#FCEDEB', fg: '#B3271F' },
  { bg: '#E8F5EE', fg: '#146C40' }, // 5.6:1 (was #17804B, 4.4:1: axe 2026-10-12)
  { bg: '#EEF2F6', fg: '#10243D' },
  { bg: '#FDF3E0', fg: '#965E00' },
];

export function tone(n) {
  return TONES[Math.abs(Number(n) || 0) % TONES.length];
}

export function time(at) {
  return at ? new Date(at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '';
}

function sameDay(a, b) {
  return new Date(a).toDateString() === new Date(b).toDateString();
}

function shortDate(d) {
  return d.toLocaleDateString([], { day: 'numeric', month: 'short', year: d.getFullYear() === new Date().getFullYear() ? undefined : 'numeric' });
}

/** A time under a message: "11:43" on the day of `ref` (the message), else "16 Nov" (with the year if another one). */
export function whenDay(at, ref) {
  if (!at) {
    return '';
  }
  return ref && sameDay(at, ref) ? time(at) : shortDate(new Date(at));
}

/** Like `whenDay`, with the time on another day too: "11:43" or "11 Nov, 11:43". */
export function whenTime(at, ref) {
  if (!at) {
    return '';
  }
  return ref && sameDay(at, ref) ? time(at) : `${shortDate(new Date(at))}, ${time(at)}`;
}

export function day(at) {
  if (!at) {
    return '';
  }
  const d = new Date(at);
  const now = new Date();
  if (d.toDateString() === now.toDateString()) {
    return __('Today', 'sales-igniter-live-chat-ai-chatbot-lite');
  }
  if (d.toDateString() === new Date(Date.now() - 86400000).toDateString()) {
    return __('Yesterday', 'sales-igniter-live-chat-ai-chatbot-lite');
  }
  return d.toLocaleDateString([], { weekday: 'short', day: 'numeric', month: 'short', year: d.getFullYear() === now.getFullYear() ? undefined : 'numeric' });
}

/** "now", "4m", "2h", "Mon", "3 Oct": short age for list rows. */
export function ago(at) {
  if (!at) {
    return '';
  }
  const s = Math.max(0, (Date.now() - new Date(at).getTime()) / 1000);
  if (s < 60) {
    return __('now', 'sales-igniter-live-chat-ai-chatbot-lite');
  }
  if (s < 3600) {
    return sprintf(/* translators: %d: minutes ago, short, e.g. 4m */ __('%dm', 'sales-igniter-live-chat-ai-chatbot-lite'), Math.floor(s / 60));
  }
  if (s < 86400) {
    return sprintf(/* translators: %d: hours ago, short, e.g. 2h */ __('%dh', 'sales-igniter-live-chat-ai-chatbot-lite'), Math.floor(s / 3600));
  }
  if (s < 6 * 86400) {
    return new Date(at).toLocaleDateString([], { weekday: 'short' });
  }
  return new Date(at).toLocaleDateString([], { day: 'numeric', month: 'short' });
}

/**
 * What ago() shows for `at`: 'now' (under a minute), 'recent' (minutes or hours, "4m") or 'day' (a weekday or a date),
 * so the words around it ("just now", "%s ago") never depend on its translated text.
 */
export function agoKind(at) {
  const s = Math.max(0, (Date.now() - new Date(at).getTime()) / 1000);
  return s < 60 ? 'now' : s < 86400 ? 'recent' : 'day';
}

export function since(at) {
  if (!at) {
    return '';
  }
  return new Date(at).toLocaleDateString([], { month: 'short', year: 'numeric' });
}

export function size(bytes) {
  return bytes >= 1048576
    ? sprintf(/* translators: %s: a file size in megabytes */ __('%s MB', 'sales-igniter-live-chat-ai-chatbot-lite'), (bytes / 1048576).toFixed(1))
    : sprintf(/* translators: %d: a file size in kilobytes */ __('%d KB', 'sales-igniter-live-chat-ai-chatbot-lite'), Math.max(1, Math.round(bytes / 1024)));
}

export function path(url) {
  if (!url) {
    return '';
  }
  try {
    const u = new URL(url);
    const p = u.pathname + (u.search.length > 1 && u.search.length < 40 ? u.search : '');
    return p === '/' ? __('Home page', 'sales-igniter-live-chat-ai-chatbot-lite') : p;
  } catch (e) {
    return url;
  }
}

const URL_RE = /\bhttps?:\/\/[^\s<>"']+/g;

/**
 * Text with http(s) links made clickable; everything else stays text (React escapes it). `allow`: an address it
 * refuses is shown as text with a note (AI answers: the link guard, the visitor saw it as text too).
 */
export function linkify(text, allow = null) {
  const out = [];
  let last = 0;
  let n = 0;
  String(text || '').replace(URL_RE, (match, offset) => {
    let url = match;
    let tail = '';
    while (/[.,;:!?)\]]$/.test(url)) {
      tail = url.slice(-1) + tail;
      url = url.slice(0, -1);
    }
    out.push(text.slice(last, offset));
    out.push(
      allow && !allow(url) ? (
        <span key={'l' + n++} className="silc-nolink" title={__('Shown to the visitor as text, not a link: not an address of a website this AI reads', 'sales-igniter-live-chat-ai-chatbot-lite')}>
          {url}
        </span>
      ) : (
        <a key={'l' + n++} href={url} target="_blank" rel="noopener noreferrer nofollow">
          {url}
        </a>
      )
    );
    out.push(tail);
    last = offset + match.length;
    return match;
  });
  out.push(String(text || '').slice(last));
  return out;
}

/** The state pill of a conversation row or header: [label, tone]. */
export function statePill(c, me) {
  if (c.status === 'resolved') {
    return [_x('Resolved', 'conversation status', 'sales-igniter-live-chat-ai-chatbot-lite'), 'grey'];
  }
  if (c.status === 'pending') {
    return [sprintf(/* translators: %s: when the conversation wakes up, e.g. until 14:00 */ __('Snoozed %s', 'sales-igniter-live-chat-ai-chatbot-lite'), untilText(c.snoozedUntil)), 'grey'];
  }
  if (c.handler === 'ai') {
    return [__('AI answering', 'sales-igniter-live-chat-ai-chatbot-lite'), 'blue'];
  }
  if (c.handler === 'unassigned') {
    return [c.liveWait ? __('Needs a person', 'sales-igniter-live-chat-ai-chatbot-lite') : __('Waiting for you', 'sales-igniter-live-chat-ai-chatbot-lite'), 'amber'];
  }
  if (c.assignee && c.assignee.id === me) {
    return [__('You', 'sales-igniter-live-chat-ai-chatbot-lite'), 'green'];
  }
  return [c.assignee ? c.assignee.name : _x('Assigned', 'conversation status', 'sales-igniter-live-chat-ai-chatbot-lite'), 'green'];
}

/** Whether an active conversation is waiting on a team reply (customer wrote the last public message). */
export function isNeedsReply(c) {
  return Boolean(c && c.status !== 'resolved' && c.lastAuthor === 'contact');
}

/** Whether an active conversation was answered last by the team or the AI. */
export function isReplied(c) {
  return Boolean(c && c.status !== 'resolved' && (c.lastAuthor === 'operator' || c.lastAuthor === 'ai'));
}

/** Current inbox list preview mode from settings: 'last_reply' (default) or 'customer_message'. */
export function replyPreviewMode() {
  return (boot.inbox && boot.inbox.replyPreview) || 'last_reply';
}

function firstWord(name) {
  return String(name || '').trim().split(/\s+/)[0] || '';
}

/**
 * Turn-state summary for an active conversation row, header or composer strip.
 * Returns null when resolved or before any public message exists.
 */
export function turnInfo(c, me) {
  if (!c || c.status === 'resolved' || !c.lastAuthor) {
    return null;
  }
  const at = c.lastPublicAt || c.lastMessageAt;
  const age = ago(at);
  const mins = at ? Math.max(0, Math.floor((Date.now() - new Date(at).getTime()) / 60000)) : 0;
  if (c.lastAuthor === 'contact') {
    const longWait = mins >= 180;
    return {
      kind: 'needs',
      at,
      age,
      mins,
      longWait,
      tone: longWait ? 'amber' : 'flame-solid',
      label: age
        ? sprintf(/* translators: %s: short age such as 8m or 2h */ __('Needs reply · %s', 'sales-igniter-live-chat-ai-chatbot-lite'), age)
        : __('Needs reply', 'sales-igniter-live-chat-ai-chatbot-lite'),
    };
  }
  if (c.lastAuthor === 'ai') {
    return {
      kind: 'replied',
      by: 'ai',
      at,
      age,
      mins,
      tone: 'replied',
      label: age
        ? sprintf(/* translators: %s: short age such as 8m or 2h */ __('AI replied · %s', 'sales-igniter-live-chat-ai-chatbot-lite'), age)
        : __('AI replied', 'sales-igniter-live-chat-ai-chatbot-lite'),
    };
  }
  if (c.lastAuthor === 'operator') {
    const byMe = !c.lastAuthorId || Number(c.lastAuthorId) === Number(me);
    const name = !byMe && c.lastAuthorName ? firstWord(c.lastAuthorName) : null;
    return {
      kind: 'replied',
      by: byMe ? 'me' : 'colleague',
      byName: name,
      at,
      age,
      mins,
      tone: 'replied',
      label: name
        ? age
          ? sprintf(/* translators: 1: a team member's first name, 2: short age such as 8m or 2h */ __('%1$s replied · %2$s', 'sales-igniter-live-chat-ai-chatbot-lite'), name, age)
          : sprintf(/* translators: %s: a team member's first name */ __('%s replied', 'sales-igniter-live-chat-ai-chatbot-lite'), name)
        : age
          ? sprintf(/* translators: %s: short age such as 8m or 2h */ __('You replied · %s', 'sales-igniter-live-chat-ai-chatbot-lite'), age)
          : __('You replied', 'sales-igniter-live-chat-ai-chatbot-lite'),
    };
  }
  return null;
}

/**
 * What the inbox row preview displays, respecting the `inbox.reply_preview` setting:
 * - `'last_reply'` (default): when an agent or AI replied last, returns `{ prefix, text, isReply: true }`.
 * - `'customer_message'`: keeps `c.customerPreview` alongside the turn badge.
 */
export function rowSnippetParts(c, me, mode = replyPreviewMode()) {
  const replied = c.lastAuthor === 'operator' || c.lastAuthor === 'ai';
  if (mode === 'last_reply' && replied && c.preview) {
    const prefix =
      c.lastAuthor === 'ai'
        ? __('AI:', 'sales-igniter-live-chat-ai-chatbot-lite')
        : !c.lastAuthorId || Number(c.lastAuthorId) === Number(me)
          ? __('You:', 'sales-igniter-live-chat-ai-chatbot-lite')
          : sprintf(/* translators: %s: a team member's first name */ __('%s:', 'sales-igniter-live-chat-ai-chatbot-lite'), firstWord(c.lastAuthorName) || __('Reply', 'sales-igniter-live-chat-ai-chatbot-lite'));
    return { prefix, text: c.preview, isReply: true };
  }
  if (c.customerPreview) {
    return { prefix: null, text: c.customerPreview, isReply: false };
  }
  if (replied && c.preview) {
    const prefix = c.lastAuthor === 'ai' ? __('AI:', 'sales-igniter-live-chat-ai-chatbot-lite') : __('Reply:', 'sales-igniter-live-chat-ai-chatbot-lite');
    return { prefix, text: c.preview, isReply: true };
  }
  return { prefix: null, text: c.preview || c.subject || '', isReply: false };
}

const hostOf = (url) => {
  try {
    return new URL(url).host.toLowerCase().replace(/^www\./, '');
  } catch (e) {
    return '';
  }
};

/** The link guard: a web address in an AI answer stays a link only to this website or to the answer's own sources. */
export function aiLinkAllowed(url, sources = []) {
  const host = hostOf(url);
  return host !== '' && (host === hostOf(boot.siteUrl) || (sources || []).some((s) => s && hostOf(s.url) === host));
}
