// The middle pane: header with actions, the timeline, the composer.
import { Fragment, useEffect, useLayoutEffect, useRef, useState } from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';
import { Icon } from '../icons';
import { applyFilters, label as text, useParts } from '../registry';
import { Composer } from './Composer';
import { Avatar } from './ListPane';
import { aiLinkAllowed, ago, agoKind, day, linkify, path, size, statePill, time, turnInfo } from './format';
import { daysAgo, exactText, whenText } from './when';
import { RemindMenu, SnoozeMenu } from './followups';
import { PhoneBar } from './phone';

const DELIVERY = {
  pending_chat: [_x('Sent', 'message delivery', 'sales-igniter-live-chat-ai-chatbot-lite'), ''],
  read: [_x('Seen', 'message delivery', 'sales-igniter-live-chat-ai-chatbot-lite'), ''],
  failed: [__('Not delivered', 'sales-igniter-live-chat-ai-chatbot-lite'), 'is-bad'],
};

/**
 * The line under a team or AI message: how it reached the person and whether they saw it. Seeing it never hides how
 * it went: a state an extension adds keeps its words and gains " · Seen", with the day it was seen when that is a
 * later day than the message. Extensions add states through `conversation.delivery` and may
 * rewrite the whole line through `conversation.deliveryLine` ([text, class], the message, the conversation).
 */
export function deliveryLine(m, conversation) {
  const ai = m.author === 'ai';
  const [label, cls] = applyFilters('conversation.delivery', DELIVERY)[m.delivery] || ['', ''];
  const seen = m.delivery === 'read' || Boolean(conversation && conversation.contactReadSeq >= m.seq);
  const seenText = _x('Seen', 'message delivery', 'sales-igniter-live-chat-ai-chatbot-lite') + (m.readAt ? ' ' + whenLater(m.readAt, m.at) : '');
  let line;
  if (!seen) {
    line = ai && m.delivery === 'pending_chat' ? ['', ''] : [label, cls];
  } else if (!label || m.delivery === 'pending_chat' || m.delivery === 'read') {
    line = [seenText, ''];
  } else {
    line = [`${label} · ${seenText}`, cls];
  }
  return applyFilters('conversation.deliveryLine', line, m, conversation);
}

/**
 * A time in the line under a message (Kevin 2026-12-15): today "3:02 PM", yesterday "Yesterday 3:02 PM", earlier this
 * year "Dec 12, 3:02 PM", an earlier year "Dec 12, 2025, 3:02 PM", in the viewer's timezone and locale. `today` writes
 * "today 3:02 PM" for a time that is today.
 */
export function whenAt(at, today = false) {
  return whenText(at, {
    words: { yesterday: __('Yesterday', 'sales-igniter-live-chat-ai-chatbot-lite'), today: _x('today', 'a time that is today, in front of the clock: "Seen today 9:10 AM"', 'sales-igniter-live-chat-ai-chatbot-lite') },
    today,
  });
}

/** A later time on the line (seen, read): "today" goes in front when the message itself was sent on another day. */
export function whenLater(at, sent) {
  const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
  return whenAt(at, Boolean(sent) && daysAgo(Date.parse(sent), Date.now(), zone) !== 0);
}

/** What the time under a message says when hovered: the exact times, and whether the other side has seen it yet. */
export function metaTitle(m, parts) {
  if (!m.at) {
    return undefined;
  }
  const bits = [sprintf(/* translators: %s: an exact date and time */ __('Sent %s', 'sales-igniter-live-chat-ai-chatbot-lite'), exactText(m.at))];
  bits.push(m.readAt ? sprintf(/* translators: %s: an exact date and time */ __('Seen %s', 'sales-igniter-live-chat-ai-chatbot-lite'), exactText(m.readAt)) : __('Not seen yet', 'sales-igniter-live-chat-ai-chatbot-lite'));
  if (parts) {
    bits.push(...parts.run('metaTitle', m).filter(Boolean));
  }
  return bits.join('\n');
}

function AssignMenu({ operators, current, onPick }) {
  const [open, setOpen] = useState(false);
  const box = useRef(null);
  useEffect(() => {
    if (!open) {
      return undefined;
    }
    const away = (e) => {
      if (box.current && !box.current.contains(e.target)) {
        setOpen(false);
      }
    };
    document.addEventListener('mousedown', away);
    return () => document.removeEventListener('mousedown', away);
  }, [open]);
  return (
    <div className="silc-menu" ref={box} onKeyDown={(e) => e.key === 'Escape' && setOpen(false)}>
      <button type="button" className="silc-btn silc-btn--secondary silc-btn--small silc-btn--fold-last" aria-haspopup="menu" aria-expanded={open} title={current ? sprintf(/* translators: %s: a team member's name */ __('Assigned to %s', 'sales-igniter-live-chat-ai-chatbot-lite'), current.name) : _x('Assign', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')} onClick={() => setOpen((o) => !o)}>
        <Icon name="user" size={15} /> <span className="silc-btn__label silc-assign__name">{current ? current.name : _x('Assign', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
      </button>
      {open ? (
        <ul className="silc-menu__list" role="menu">
          {operators.map((o) => (
            <li key={o.id} role="none">
              <button
                type="button"
                role="menuitemradio"
                aria-checked={current && current.id === o.id}
                onClick={() => {
                  setOpen(false);
                  onPick(o.id);
                }}
              >
                <i className={`silc-dot silc-dot--${o.status}`} aria-hidden="true" />
                {o.name}
                <span className="silc-muted">{o.status}</span>
              </button>
            </li>
          ))}
          <li role="none">
            <button
              type="button"
              role="menuitemradio"
              aria-checked={!current}
              onClick={() => {
                setOpen(false);
                onPick(null);
              }}
            >
              <i className="silc-dot" aria-hidden="true" />
              {__('Nobody (back to the queue)', 'sales-igniter-live-chat-ai-chatbot-lite')}
            </button>
          </li>
        </ul>
      ) : null}
    </div>
  );
}

function Files({ files }) {
  if (!files || !files.length) {
    return null;
  }
  return (
    <div className="silc-msg__files">
      {files.map((f) =>
        f.image ? (
          <a key={f.id} href={f.url} target="_blank" rel="noopener noreferrer" className="silc-thumb">
            <img src={f.url} alt={f.name} loading="lazy" />
          </a>
        ) : (
          <a key={f.id} href={f.url} target="_blank" rel="noopener noreferrer" className="silc-file">
            <Icon name="clip" size={14} />
            <span>{f.name}</span>
            <span className="silc-muted">{size(f.bytes)}</span>
          </a>
        )
      )}
    </div>
  );
}

function MessageItem({ m, contact, conversation, parts }) {
  const own = parts.run('message', m).find(Boolean);
  if (own) {
    return own;
  }
  if (m.author === 'system' || m.channel === 'event') {
    // a reminder reads in this browser's zone, like every other time here (QA LC-QA-15)
    const due = m.reminder ? new Date(m.reminder.due).toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' }) : '';
    const text = m.reminder
      ? m.reminder.note
        ? sprintf(
            /* translators: 1: a team member's name, 2: a date and time, 3: the note they wrote */
            __('%1$s set a reminder for %2$s: %3$s', 'sales-igniter-live-chat-ai-chatbot-lite'),
            m.reminder.by,
            due,
            m.reminder.note
          )
        : sprintf(/* translators: 1: a team member's name, 2: a date and time */ __('%1$s set a reminder for %2$s', 'sales-igniter-live-chat-ai-chatbot-lite'), m.reminder.by, due)
      : m.text;
    return (
      <div className="silc-sys">
        <span>
          {text}
          {m.at ? <span className="silc-sys__time"> · {time(m.at)}</span> : null}
        </span>
      </div>
    );
  }
  const files = m.attachments || [];
  const onlyFiles = files.length > 0 && (m.text === '(file)' || files.map((f) => f.name).join(', ') === m.text);
  const isNote = m.channel === 'note' || m.audience === 'internal';
  if (m.author === 'contact') {
    return (
      <div className="silc-msg silc-msg--contact">
        <Avatar initials={contact ? contact.initials : '?'} tone={contact ? contact.tone : 0} size={30} />
        <div className="silc-msg__col">
          {parts.run('contactFlag', m).find(Boolean) || (m.flag ? <span className="silc-pill silc-pill--amber">{m.flag}</span> : null)}
          {!onlyFiles ? <div className={`silc-bubble silc-bubble--contact${parts.run('contactBubbleClass', m).join('')}`}>{linkify(m.text)}</div> : null}
          {parts.nodes('afterContactBubble', m)}
          <Files files={files} />
          <span className="silc-msg__meta" title={metaTitle(m, parts)}>
            {whenAt(m.at)} · {parts.run('contactVia', m).find(Boolean) || __('via chat', 'sales-igniter-live-chat-ai-chatbot-lite')}
            {m.readAt ? ' · ' + _x('Seen', 'message delivery', 'sales-igniter-live-chat-ai-chatbot-lite') + ' ' + whenLater(m.readAt, m.at) : ''}
          </span>
          {parts.nodes('afterContactMeta', m)}
        </div>
      </div>
    );
  }
  const ai = m.author === 'ai';
  const [line, cls] = isNote ? ['', ''] : deliveryLine(m, conversation);
  return (
    <div className={`silc-msg silc-msg--out${isNote ? ' silc-msg--note' : ''}${ai ? ' silc-msg--ai' : ''}`}>
      <span className={`silc-avatar silc-msg__av${ai ? ' is-ai' : ''}`} aria-hidden="true">
        {ai ? <Icon name="spark" size={15} /> : (m.name || '?').split(/\s+/).map((w) => w[0]).slice(0, 2).join('').toUpperCase()}
      </span>
      <div className="silc-msg__col">
        <span className="silc-msg__who" title={ai && m.ai && m.ai.model ? m.ai.model : undefined}>
          {isNote ? __('Private note', 'sales-igniter-live-chat-ai-chatbot-lite') + ' · ' : ''}
          {ai ? __('AI Chatbot', 'sales-igniter-live-chat-ai-chatbot-lite') + (m.ai && m.ai.model ? ' · ' + (m.ai.modelName || m.ai.model) : '') : m.name || __('Support', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </span>
        {!onlyFiles ? <div className={`silc-bubble ${isNote ? 'silc-bubble--note' : ai ? 'silc-bubble--ai' : 'silc-bubble--op'}`}>{linkify(m.text, ai ? (url) => applyFilters('conversation.aiLink', aiLinkAllowed(url, m.ai && m.ai.sources), url, conversation, m.ai && m.ai.sources) : null)}</div> : null}
        {ai && m.ai ? <AiMeta a={m.ai} /> : null}
        {ai && !isNote ? parts.nodes('afterAiMessage', m) : null}
        <Files files={files} />
        <span className={`silc-msg__meta ${cls}`} title={isNote ? undefined : metaTitle(m, parts)}>
          {whenAt(m.at)}
          {isNote ? '' : parts.run('outVia', m).join('')}
          {line ? ' · ' + line : ''}
        </span>
      </div>
    </div>
  );
}

/** What the team sees under an AI answer: its sources, a held-back draft, a hand-over, cost and timing. */
function AiMeta({ a }) {
  const facts = [
    a.costUsd !== null ? '$' + a.costUsd.toFixed(4) : null,
    a.ttftMs !== null ? sprintf(/* translators: %s: seconds until the AI's first word, e.g. 1.2 */ __('first word %s s', 'sales-igniter-live-chat-ai-chatbot-lite'), (a.ttftMs / 1000).toFixed(1)) : null,
    a.fellBack ? __('backup model', 'sales-igniter-live-chat-ai-chatbot-lite') : null,
  ].filter(Boolean);
  return (
    <div className="silc-aimeta">
      {a.sources && a.sources.length ? (
        <span className="silc-aimeta__sources">
          {__('Sources:', 'sales-igniter-live-chat-ai-chatbot-lite')}{' '}
          {a.sources.map((s, i) => (
            <span key={s.url}>
              {i ? ' · ' : ''}
              <a href={s.url} target="_blank" rel="noopener noreferrer">
                {s.heading ? `${s.title} › ${s.heading}` : s.title}
              </a>
            </span>
          ))}
        </span>
      ) : null}
      {a.blocked ? (
        <details className="silc-aimeta__held">
          <summary>{sprintf(/* translators: %s: the reason the draft was held back */ __('The price check held back its draft (%s)', 'sales-igniter-live-chat-ai-chatbot-lite'), a.blocked)}</summary>
          <p>{a.blockedText}</p>
        </details>
      ) : a.handoff ? (
        <span className="silc-aimeta__handoff">{sprintf(/* translators: %s: why the AI asked for a person */ __('Asked for a person: %s', 'sales-igniter-live-chat-ai-chatbot-lite'), a.handoff)}</span>
      ) : null}
      {a.error ? <span className="silc-text--red">{sprintf(/* translators: %s: an error message */ __('Error: %s', 'sales-igniter-live-chat-ai-chatbot-lite'), a.error)}</span> : null}
      {facts.length ? <span className="silc-muted">{facts.join(' · ')}</span> : null}
    </div>
  );
}

/** Slim single-line turn context bar right above the composer. */
function TurnStrip({ conversation, contact, turn, deliveryHint }) {
  if (!turn) {
    return null;
  }
  const kind = turn.at ? agoKind(turn.at) : 'now';
  if (turn.kind === 'needs') {
    const leftText =
      kind === 'now'
        ? __('Customer replied just now — waiting on your reply', 'sales-igniter-live-chat-ai-chatbot-lite')
        : kind === 'recent'
          ? sprintf(/* translators: %s: short age such as 8m or 2h */ __('Customer replied last (%s ago) — waiting on your reply', 'sales-igniter-live-chat-ai-chatbot-lite'), turn.age)
          : sprintf(/* translators: %s: short date such as Mon or 3 Oct */ __('Customer replied last (%s) — waiting on your reply', 'sales-igniter-live-chat-ai-chatbot-lite'), turn.age);
    const rightText = deliveryHint || (contact && contact.online ? __('Delivers live in chat', 'sales-igniter-live-chat-ai-chatbot-lite') : __('Visitor is offline', 'sales-igniter-live-chat-ai-chatbot-lite'));
    return (
      <div className="silc-turn-strip silc-turn-strip--needs" role="status">
        <span className="silc-turn-strip__left">
          <Icon name="clock" size={13} strokeWidth={2.2} />
          <span>{leftText}</span>
        </span>
        {rightText ? <span className="silc-turn-strip__right">{rightText}</span> : null}
      </div>
    );
  }
  let whoWhen;
  if (turn.by === 'ai') {
    whoWhen =
      kind === 'now'
        ? __('AI replied just now', 'sales-igniter-live-chat-ai-chatbot-lite')
        : kind === 'recent'
          ? sprintf(/* translators: %s: short age such as 8m or 2h */ __('AI replied last (%s ago)', 'sales-igniter-live-chat-ai-chatbot-lite'), turn.age)
          : sprintf(/* translators: %s: short date such as Mon or 3 Oct */ __('AI replied last (%s)', 'sales-igniter-live-chat-ai-chatbot-lite'), turn.age);
  } else if (turn.byName) {
    whoWhen =
      kind === 'now'
        ? sprintf(/* translators: %s: a team member's first name */ __('%s replied just now', 'sales-igniter-live-chat-ai-chatbot-lite'), turn.byName)
        : kind === 'recent'
          ? sprintf(/* translators: 1: a team member's first name, 2: short age such as 8m or 2h */ __('%1$s replied last (%2$s ago)', 'sales-igniter-live-chat-ai-chatbot-lite'), turn.byName, turn.age)
          : sprintf(/* translators: 1: a team member's first name, 2: short date such as Mon or 3 Oct */ __('%1$s replied last (%2$s)', 'sales-igniter-live-chat-ai-chatbot-lite'), turn.byName, turn.age);
  } else {
    whoWhen =
      kind === 'now'
        ? __('You replied just now', 'sales-igniter-live-chat-ai-chatbot-lite')
        : kind === 'recent'
          ? sprintf(/* translators: %s: short age such as 8m or 2h */ __('You replied last (%s ago)', 'sales-igniter-live-chat-ai-chatbot-lite'), turn.age)
          : sprintf(/* translators: %s: short date such as Mon or 3 Oct */ __('You replied last (%s)', 'sales-igniter-live-chat-ai-chatbot-lite'), turn.age);
  }
  const seenPart = conversation.seenByCustomer ? __('Seen by customer', 'sales-igniter-live-chat-ai-chatbot-lite') : __('Waiting on customer', 'sales-igniter-live-chat-ai-chatbot-lite');
  return (
    <div className="silc-turn-strip silc-turn-strip--replied" role="status">
      <span className="silc-turn-strip__left">
        <Icon name="check" size={13} strokeWidth={2.5} />
        <span>
          {whoWhen} · {seenPart}
        </span>
      </span>
      <span className="silc-turn-strip__right">{__('No action needed right now', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
    </div>
  );
}

/**
 * What extensions add comes from the slot `conversation`: each `use({ detail, me, working, setWorking, setActionError,
 * onSent, onOpen, contactTyping })` may give, besides the outlets named below where they are drawn,
 *   resolveLabel, hideState, hideSubject        values for the header and the timeline
 *   message(m)                                  a whole timeline item, or nothing to keep the usual one
 *   contactFlag(m), contactBubbleClass(m), contactVia(m), outVia(m)
 *   whereExtra(contact)                         one more part of the line under the name
 * detail is null while a conversation loads.
 */
export function ConversationPane({ detail, error, me, operators, contactTyping, colleague, composerRef, onAction, onSent, onBack, onToggleProfile, onOpen }) {
  const [actionError, setActionError] = useState(null);
  const [working, setWorking] = useState(false);
  // a phone shows the header's actions on demand, under its one row (More); wider screens always show them
  const [more, setMore] = useState(false);
  const parts = useParts('conversation', { detail, me, working, setWorking, setActionError, onSent, onOpen, contactTyping });
  const scroller = useRef(null);
  const stick = useRef(true);
  const count = detail ? detail.messages.length : 0;

  useLayoutEffect(() => {
    const el = scroller.current;
    if (el && stick.current) {
      el.scrollTop = el.scrollHeight;
    }
  }, [count, contactTyping]);

  if (error) {
    return (
      <section className="silc-conv" aria-label={__('Conversation', 'sales-igniter-live-chat-ai-chatbot-lite')}>
        <div className="silc-empty">
          <h2 className="silc-empty__title">{__('Not available', 'sales-igniter-live-chat-ai-chatbot-lite')}</h2>
          <p className="silc-empty__line">{error}</p>
        </div>
      </section>
    );
  }
  if (!detail) {
    return (
      <section className="silc-conv" aria-label={__('Conversation', 'sales-igniter-live-chat-ai-chatbot-lite')} aria-busy="true">
        <p className="silc-muted silc-conv__loading">{__('Loading…', 'sales-igniter-live-chat-ai-chatbot-lite')}</p>
      </section>
    );
  }

  const c = detail.conversation;
  const contact = detail.contact;
  const [label, pillTone] = statePill(c, me);
  const turn = turnInfo(c, me);
  const run = async (kind, arg) => {
    setWorking(true);
    setActionError(await onAction(kind, arg));
    setWorking(false);
  };
  const where = [
    contact && contact.online ? text('presence.here') : contact && contact.lastSeenAt ? sprintf(/* translators: 1: a word such as "Left", 2: how long ago, e.g. 4m */ __('%1$s %2$s ago', 'sales-igniter-live-chat-ai-chatbot-lite'), text('presence.seen'), ago(contact.lastSeenAt)) : null,
    c.originUrl ? path(c.originUrl) : null,
    ...parts.run('whereExtra', contact),
  ].filter(Boolean);
  const mine = c.handler === 'human' && c.assignee && c.assignee.id === me;
  // a person has the chat and the AI could answer: offer to give it back (QA LC-QA-11)
  const canHandBack = c.handler === 'human' && c.status !== 'resolved' && !!(detail.ai && detail.ai.available);

  let prevDay = '';
  let prevChannel = '';
  const resolveLabel = parts.value('resolveLabel', _x('Resolve', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite'));
  const tagsFirst = parts.nodes('tagsFirst');
  const tagsMid = parts.nodes('tagsMid');
  return (
    <section className="silc-conv" aria-label={sprintf(/* translators: %s: a person's name */ __('Conversation with %s', 'sales-igniter-live-chat-ai-chatbot-lite'), c.title)}>
      <header className={`silc-conv__head${more ? ' is-more' : ''}`}>
        <button type="button" className="silc-ibtn silc-conv__back" aria-label={__('Back to the list', 'sales-igniter-live-chat-ai-chatbot-lite')} onClick={onBack}>
          <Icon name="back" size={18} />
        </button>
        <Avatar initials={c.initials} tone={c.tone} size={40} className="silc-conv__avatar" />
        <div className="silc-conv__who">
          <div className="silc-conv__name">
            <h2>{c.title}</h2>
            {turn ? (
              <span className={`silc-pill silc-pill--${turn.tone}`}>
                {turn.kind === 'replied' ? <Icon name="check" size={11} strokeWidth={2.5} /> : null}
                {turn.label}
              </span>
            ) : parts.value('hideState', false) ? null : (
              <span className={`silc-pill silc-pill--${pillTone}`}>{label}</span>
            )}
          </div>
          <span className="silc-conv__where">
            {contact && contact.online ? <i className="silc-dot silc-dot--online" aria-hidden="true" /> : null}
            <span className="silc-conv__whereText">{where.join(' · ') || `#${c.ref}`}</span>
          </span>
          {c.rating || c.aiSteppedIn || tagsFirst.length || tagsMid.length ? (
            <span className="silc-conv__tags">
              {tagsFirst}
              {c.aiSteppedIn ? <span className="silc-pill silc-pill--blue" title={__('Nobody replied in time, so the AI is helping until someone does. Your reply takes over.', 'sales-igniter-live-chat-ai-chatbot-lite')}>{__('AI stepped in', 'sales-igniter-live-chat-ai-chatbot-lite')}</span> : null}
              {tagsMid}
              {c.rating ? (
                <span className={`silc-pill silc-pill--${c.rating === 'good' ? 'green' : 'red'}`} title={c.ratingComment ? `“${c.ratingComment}”` : undefined}>
                  <Icon name={c.rating === 'good' ? 'thumbup' : 'thumbdown'} size={12} /> {c.rating === 'good' ? __('Rated good', 'sales-igniter-live-chat-ai-chatbot-lite') : __('Rated bad', 'sales-igniter-live-chat-ai-chatbot-lite')}
                </span>
              ) : null}
            </span>
          ) : null}
        </div>
        <div className="silc-conv__actions" id={`silc-conv-actions-${c.id}`}>
          <div className="silc-action-cluster">
            {parts.nodes('headStart')}
            <RemindMenu conversation={c} onDone={onSent} onError={setActionError} />
            <SnoozeMenu conversation={c} onDone={onSent} onError={setActionError} />
            <AssignMenu operators={operators} current={c.handler === 'human' ? c.assignee : null} onPick={(id) => run('assign', id)} />
          </div>
          {parts.nodes('afterAssign')}
          {c.status === 'resolved' ? (
            <button type="button" className="silc-btn silc-btn--secondary silc-btn--small silc-btn--fold" disabled={working} onClick={() => run('reopen')} title={__('Reopen', 'sales-igniter-live-chat-ai-chatbot-lite')}>
              <Icon name="inbox" size={15} /> <span className="silc-btn__label">{__('Reopen', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
            </button>
          ) : (
            <button type="button" className="silc-btn silc-btn--secondary silc-btn--small silc-btn--fold" disabled={working} onClick={() => run('resolve')} title={sprintf(/* translators: %s: the name of the Resolve button; (E) is its keyboard shortcut */ __('%s (E)', 'sales-igniter-live-chat-ai-chatbot-lite'), resolveLabel)}>
              <Icon name="check" size={15} /> <span className="silc-btn__label">{resolveLabel}</span>
            </button>
          )}
          {canHandBack ? (
            <button type="button" className="silc-btn silc-btn--secondary silc-btn--small silc-btn--fold" disabled={working} onClick={() => run('handback')} title={__('Hand to AI: give the chat back to the AI Chatbot', 'sales-igniter-live-chat-ai-chatbot-lite')}>
              <Icon name="spark" size={15} /> <span className="silc-btn__label">{__('Hand to AI', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
            </button>
          ) : null}
          {!mine && c.status !== 'resolved' ? (
            <button type="button" className="silc-btn silc-btn--primary silc-btn--small silc-btn--fold-last" disabled={working} onClick={() => run('takeover')} title={__('Take over (T)', 'sales-igniter-live-chat-ai-chatbot-lite')}>
              <Icon name="handback" size={15} /> <span className="silc-btn__label">{__('Take over', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
            </button>
          ) : null}
        </div>
        <button
          type="button"
          className="silc-ibtn silc-conv__more"
          aria-label={__('More actions', 'sales-igniter-live-chat-ai-chatbot-lite')}
          title={__('More actions', 'sales-igniter-live-chat-ai-chatbot-lite')}
          aria-expanded={more}
          aria-controls={`silc-conv-actions-${c.id}`}
          onClick={() => setMore((open) => !open)}
        >
          <Icon name="more" size={18} />
        </button>
        <button type="button" className="silc-ibtn silc-conv__info" aria-label={__('About this person', 'sales-igniter-live-chat-ai-chatbot-lite')} onClick={onToggleProfile}>
          <Icon name="user" size={18} />
        </button>
      </header>
      {parts.nodes('underHead')}
      <PhoneBar conversation={c} contact={contact} messages={detail.messages} onDone={onSent} />
      {actionError ? (
        <p className="silc-alert silc-alert--red silc-conv__error" role="alert">
          {actionError}
        </p>
      ) : null}
      {parts.nodes('beforeTimeline')}

      <div
        className="silc-timeline"
        ref={scroller}
        // scrollable with the keyboard too (axe: scrollable-region-focusable)
        tabIndex={0}
        role="log"
        aria-live="polite"
        aria-label={__('Messages', 'sales-igniter-live-chat-ai-chatbot-lite')}
        onScroll={(e) => {
          const el = e.currentTarget;
          stick.current = el.scrollHeight - el.scrollTop - el.clientHeight < 80;
        }}
      >
        {c.subject && !parts.value('hideSubject', false) && !(detail.messages[0] && detail.messages[0].text.startsWith(c.subject.replace(/…$/, ''))) ? (
          <div className="silc-sys silc-sys--subject">
            <span>{c.subject}</span>
          </div>
        ) : null}
        {detail.messages.map((m) => {
          const d = day(m.at);
          const divider = d !== prevDay;
          prevDay = d;
          const spoken = m.author !== 'system' && m.channel !== 'event' && m.channel !== 'note' && m.audience !== 'internal';
          const before = spoken ? parts.nodes('beforeSpoken', m, prevChannel) : null;
          if (spoken) {
            prevChannel = m.channel;
          }
          return (
            <Fragment key={m.seq}>
              {divider ? (
                <div className="silc-divider">
                  <span>{d}</span>
                </div>
              ) : null}
              {before}
              <MessageItem m={m} contact={contact} conversation={c} parts={parts} />
            </Fragment>
          );
        })}
        {contactTyping ? (
          <div className="silc-msg silc-msg--contact">
            <Avatar initials={contact ? contact.initials : '?'} tone={contact ? contact.tone : 0} size={30} />
            <div className="silc-msg__col">
              <div className={`silc-bubble silc-bubble--contact silc-bubble--typing${parts.value('typingClass', '')}`} aria-label={sprintf(/* translators: %s: a person's name */ __('%s is typing', 'sales-igniter-live-chat-ai-chatbot-lite'), c.title)}>
                {parts.nodes('typingStart')}
                <span className="silc-dots" aria-hidden="true">
                  <i />
                  <i />
                  <i />
                </span>
              </div>
            </div>
          </div>
        ) : null}
      </div>

      <TurnStrip conversation={c} contact={contact} turn={turn} deliveryHint={parts.value('turnDeliveryHint', null)} />
      <Composer key={c.id} conversation={c} contact={contact} detail={detail} canHandBack={canHandBack} me={me} colleague={colleague} apiRef={composerRef} onSent={onSent} />
      {parts.nodes('end')}
    </section>
  );
}
