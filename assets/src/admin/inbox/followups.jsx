// Snooze and reminders: the times on offer, "/snooze 4h" and "/remind tomorrow call back" in the composer, and the
// two header menus.
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';
import { api } from '../api';
import { Icon } from '../icons';

function at(days, hour) {
  const d = new Date();
  d.setDate(d.getDate() + days);
  d.setHours(hour, 0, 0, 0);
  return d;
}

function nextMonday() {
  const d = new Date();
  const add = ((8 - d.getDay()) % 7) || 7;
  return at(add, 9);
}

/** The usual times: [label, () => Date]. */
export const PRESETS = [
  [__('In 1 hour', 'sales-igniter-live-chat-ai-chatbot-lite'), () => new Date(Date.now() + 3600e3)],
  [__('In 4 hours', 'sales-igniter-live-chat-ai-chatbot-lite'), () => new Date(Date.now() + 4 * 3600e3)],
  [__('Tomorrow at 09:00', 'sales-igniter-live-chat-ai-chatbot-lite'), () => at(1, 9)],
  [__('Monday at 09:00', 'sales-igniter-live-chat-ai-chatbot-lite'), nextMonday],
];

/**
 * Reads a time word from the composer: 30m, 2h, 3d, tomorrow, monday… sunday, or "reply" (snooze only).
 * Returns a Date, 'reply', or null.
 */
export function parseWhen(word) {
  const w = String(word || '').toLowerCase().trim();
  const m = w.match(/^(\d{1,3})\s*(m|min|mins|minutes?|h|hrs?|hours?|d|days?|w|weeks?)$/);
  if (m) {
    const n = Number(m[1]);
    const unit = m[2][0];
    const ms = { m: 60e3, h: 3600e3, d: 86400e3, w: 7 * 86400e3 }[unit];
    return n > 0 ? new Date(Date.now() + n * ms) : null;
  }
  if (w === 'tomorrow') return at(1, 9);
  if (w === 'reply' || w === 'until-reply') return 'reply';
  const days = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
  const i = days.findIndex((d) => d.startsWith(w) && w.length >= 3);
  if (i >= 0) {
    const add = ((i - new Date().getDay() + 7) % 7) || 7;
    return at(add, 9);
  }
  return null;
}

/**
 * "/snooze 4h", "/remind 2h call them back": returns {kind, when, note} or null when the text is no command;
 * {error} when it is one but the time can't be read.
 */
export function parseCommand(text) {
  const m = String(text).trim().match(/^\/(snooze|remind)\b\s*(\S*)\s*([\s\S]*)$/i);
  if (!m) return null;
  const kind = m[1].toLowerCase();
  const when = parseWhen(m[2] || (kind === 'snooze' ? 'reply' : ''));
  if (!when || (kind === 'remind' && when === 'reply')) {
    return {
      error:
        kind === 'snooze'
          ? __('Use /snooze 4h, /snooze tomorrow, /snooze monday or /snooze reply.', 'sales-igniter-live-chat-ai-chatbot-lite')
          : __('Use /remind 2h, /remind tomorrow or /remind friday, then an optional note.', 'sales-igniter-live-chat-ai-chatbot-lite'),
    };
  }
  return { kind, when, note: m[3].trim() };
}

export function untilText(iso) {
  if (!iso) return __('until they reply', 'sales-igniter-live-chat-ai-chatbot-lite');
  const d = new Date(iso);
  const today = new Date();
  const tomorrow = new Date(Date.now() + 86400e3);
  const hm = d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
  if (d.toDateString() === today.toDateString()) return sprintf(/* translators: %s: a time of day, e.g. 14:00 */ __('until %s', 'sales-igniter-live-chat-ai-chatbot-lite'), hm);
  if (d.toDateString() === tomorrow.toDateString()) return sprintf(/* translators: %s: a time of day, e.g. 14:00 */ __('until tomorrow %s', 'sales-igniter-live-chat-ai-chatbot-lite'), hm);
  return sprintf(
    /* translators: 1: a date such as Mon, 3 Oct, 2: a time of day, e.g. 14:00 */
    __('until %1$s %2$s', 'sales-igniter-live-chat-ai-chatbot-lite'),
    d.toLocaleDateString([], { weekday: 'short', day: 'numeric', month: 'short' }),
    hm
  );
}

const iso = (when) => (when === 'reply' ? 'reply' : when.toISOString());

export function snooze(id, when) {
  return api(`conversations/${id}`, { method: 'PATCH', data: { snooze: when === null ? null : iso(when) } });
}

export function remind(id, when, note) {
  return api(`conversations/${id}/reminders`, { method: 'POST', data: { due: iso(when), note } });
}

function useMenu() {
  const [open, setOpen] = useState(false);
  const box = useRef(null);
  useEffect(() => {
    if (!open) return undefined;
    const away = (e) => box.current && !box.current.contains(e.target) && setOpen(false);
    document.addEventListener('mousedown', away);
    return () => document.removeEventListener('mousedown', away);
  }, [open]);
  return [open, setOpen, box];
}

function localValue(d) {
  const p = (n) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`;
}

/** Snooze button with the usual times, "until they reply" and a picked time; "Wake" when it is snoozed. */
export function SnoozeMenu({ conversation, onDone, onError }) {
  const [open, setOpen, box] = useMenu();
  const [custom, setCustom] = useState('');
  const run = async (when) => {
    setOpen(false);
    try {
      onDone(await snooze(conversation.id, when));
    } catch (e) {
      onError(e.message || __('Could not snooze.', 'sales-igniter-live-chat-ai-chatbot-lite'));
    }
  };
  if (conversation.status === 'pending') {
    return (
      <button type="button" className="silc-btn silc-btn--secondary silc-btn--small silc-btn--fold-last" onClick={() => run(null)} title={sprintf(/* translators: %s: when the conversation wakes up, e.g. until 14:00 */ __('Wake (snoozed %s)', 'sales-igniter-live-chat-ai-chatbot-lite'), untilText(conversation.snoozedUntil))}>
        <Icon name="snooze" size={15} /> <span className="silc-btn__label">{_x('Wake', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
      </button>
    );
  }
  if (conversation.status === 'resolved') return null;
  return (
    <div className="silc-menu" ref={box} onKeyDown={(e) => e.key === 'Escape' && setOpen(false)}>
      <button type="button" className="silc-ibtn" aria-haspopup="menu" aria-expanded={open} aria-label={_x('Snooze', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')} title={__('Snooze (S)', 'sales-igniter-live-chat-ai-chatbot-lite')} onClick={() => setOpen((o) => !o)} data-silc-snooze>
        <Icon name="snooze" size={18} />
      </button>
      {open ? (
        <ul className="silc-menu__list" role="menu">
          <li role="presentation" className="silc-menu__label">{__('Snooze until', 'sales-igniter-live-chat-ai-chatbot-lite')}</li>
          {PRESETS.map(([label, make]) => (
            <li key={label} role="none">
              <button type="button" role="menuitem" onClick={() => run(make())}>
                {label}
              </button>
            </li>
          ))}
          <li role="none">
            <button type="button" role="menuitem" onClick={() => run('reply')}>
              {__('They reply', 'sales-igniter-live-chat-ai-chatbot-lite')}
            </button>
          </li>
          <li role="none" className="silc-menu__custom">
            <input type="datetime-local" className="silc-input silc-input--small" min={localValue(new Date())} value={custom} onChange={(e) => setCustom(e.target.value)} aria-label={__('Pick a time', 'sales-igniter-live-chat-ai-chatbot-lite')} />
            <button type="button" className="silc-btn silc-btn--secondary silc-btn--small" disabled={!custom} onClick={() => run(new Date(custom))}>
              {_x('Snooze', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')}
            </button>
          </li>
        </ul>
      ) : null}
    </div>
  );
}

/** Reminders for me on this conversation: the list (cancel) and a new one. */
export function RemindMenu({ conversation, onDone, onError }) {
  const [open, setOpen, box] = useMenu();
  const [list, setList] = useState(null);
  const [note, setNote] = useState('');
  const [custom, setCustom] = useState('');
  useEffect(() => {
    if (open) {
      api(`conversations/${conversation.id}/reminders`).then((r) => setList(r.reminders), () => setList([]));
    }
  }, [open]);
  const add = async (when) => {
    setOpen(false);
    try {
      const r = await remind(conversation.id, when, note);
      onDone({ conversation, messages: r.messages || [] });
      setNote('');
    } catch (e) {
      onError(e.message || __('Could not set the reminder.', 'sales-igniter-live-chat-ai-chatbot-lite'));
    }
  };
  const cancel = async (r) => {
    try {
      await api(`reminders/${r.id}`, { method: 'DELETE' });
      setList((l) => l.filter((x) => x.id !== r.id));
    } catch (e) {
      onError(e.message || __('Could not cancel the reminder.', 'sales-igniter-live-chat-ai-chatbot-lite'));
    }
  };
  return (
    <div className="silc-menu" ref={box} onKeyDown={(e) => e.key === 'Escape' && setOpen(false)}>
      <button type="button" className="silc-ibtn" aria-haspopup="menu" aria-expanded={open} aria-label={__('Remind me', 'sales-igniter-live-chat-ai-chatbot-lite')} title={__('Remind me', 'sales-igniter-live-chat-ai-chatbot-lite')} onClick={() => setOpen((o) => !o)}>
        <Icon name="bell" size={18} />
      </button>
      {open ? (
        <ul className="silc-menu__list silc-menu__list--wide" role="menu">
          {list && list.length ? (
            <>
              <li role="presentation" className="silc-menu__label">{__('Your reminders', 'sales-igniter-live-chat-ai-chatbot-lite')}</li>
              {list.map((r) => (
                <li key={r.id} role="none" className="silc-menu__item">
                  <span>
                    {new Date(r.dueAt).toLocaleString([], { weekday: 'short', hour: '2-digit', minute: '2-digit' })}
                    {r.note ? ` · ${r.note}` : ''}
                  </span>
                  <button type="button" className="silc-btn silc-btn--link silc-btn--small" onClick={() => cancel(r)}>
                    {__('Cancel', 'sales-igniter-live-chat-ai-chatbot-lite')}
                  </button>
                </li>
              ))}
            </>
          ) : null}
          <li role="presentation" className="silc-menu__label">{__('Remind me', 'sales-igniter-live-chat-ai-chatbot-lite')}</li>
          <li role="none" className="silc-menu__custom">
            <input className="silc-input silc-input--small" value={note} maxLength={200} onChange={(e) => setNote(e.target.value)} placeholder={__('Note (optional)', 'sales-igniter-live-chat-ai-chatbot-lite')} aria-label={_x('Note', 'noun', 'sales-igniter-live-chat-ai-chatbot-lite')} />
          </li>
          {PRESETS.map(([label, make]) => (
            <li key={label} role="none">
              <button type="button" role="menuitem" onClick={() => add(make())}>
                {label}
              </button>
            </li>
          ))}
          <li role="none" className="silc-menu__custom">
            <input type="datetime-local" className="silc-input silc-input--small" min={localValue(new Date())} value={custom} onChange={(e) => setCustom(e.target.value)} aria-label={__('Pick a time', 'sales-igniter-live-chat-ai-chatbot-lite')} />
            <button type="button" className="silc-btn silc-btn--secondary silc-btn--small" disabled={!custom} onClick={() => add(new Date(custom))}>
              {_x('Set', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')}
            </button>
          </li>
        </ul>
      ) : null}
    </div>
  );
}
