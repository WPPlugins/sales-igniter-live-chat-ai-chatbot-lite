// The right pane: who this is: the contact, their WordPress account and past conversations. The full profile is one click
// away.
import { useRef, useState } from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';
import { api, boot, can } from '../api';
import { Icon } from '../icons';
import { Avatar } from './ListPane';
import { DeleteDialog, deleteConversation } from './Bulk';
import { ago, path, since, statePill } from './format';
import { add, label as text, list, useParts } from '../registry';

export function Row({ label, children }) {
  return (
    <div className="silc-kv">
      <span className="silc-kv__k">{label}</span>
      <span className="silc-kv__v">{children}</span>
    </div>
  );
}

// the cards of this pane: { id, title, order }; an extension draws its own through `cards()` of the slot `profile`
add('profile.card', { id: 'past', order: 80, title: __('Past conversations', 'sales-igniter-live-chat-ai-chatbot-lite') });

// the operator's card order and folded cards (user meta, PLAN §4; QA LC-QA-14), shared by every open profile pane
let layoutNow = null;

function currentLayout() {
  if (!layoutNow) {
    layoutNow = (boot.user && boot.user.sidebar) || { order: list('profile.card').map((card) => card.id), collapsed: [] };
  }
  return layoutNow;
}

function useLayout() {
  const [layout, setLayout] = useState(currentLayout);
  const save = (next) => {
    layoutNow = next;
    setLayout(next);
    api('sidebar', { method: 'PUT', data: next })
      .then((res) => (layoutNow = res.sidebar))
      .catch(() => undefined);
  };
  return [layout, save];
}

/** A sidebar card the operator can fold (click its title) and move (arrows, or drag the title). */
function SideCard({ id, visible, layout, onLayout, drag, children }) {
  const title = (list('profile.card').find((card) => card.id === id) || {}).title;
  const folded = layout.collapsed.includes(id);
  const at = visible.indexOf(id);
  const move = (from, to) => {
    if (!from || !to || from === to) {
      return;
    }
    const order = layout.order.filter((x) => x !== from);
    const target = order.indexOf(to);
    order.splice(visible.indexOf(from) < visible.indexOf(to) ? target + 1 : target, 0, from);
    onLayout({ ...layout, order });
  };
  return (
    <section
      className={`silc-card silc-side${folded ? ' is-folded' : ''}`}
      aria-labelledby={`silc-side-${id}`}
      onDragOver={(e) => drag.current && e.preventDefault()}
      onDrop={() => {
        move(drag.current, id);
        drag.current = null;
      }}
    >
      <div className="silc-side__head" draggable onDragStart={() => (drag.current = id)} onDragEnd={() => (drag.current = null)}>
        <h4 className="silc-card__title">
          <button
            type="button"
            id={`silc-side-${id}`}
            className="silc-side__toggle"
            aria-expanded={folded ? 'false' : 'true'}
            onClick={() => onLayout({ ...layout, collapsed: folded ? layout.collapsed.filter((x) => x !== id) : [...layout.collapsed, id] })}
          >
            <Icon name="down" size={14} />
            {title}
          </button>
        </h4>
        <span className="silc-side__tools">
          <button type="button" className="silc-ibtn silc-ibtn--small" aria-label={sprintf(/* translators: %s: the title of a card in the side panel */ __('Move %s up', 'sales-igniter-live-chat-ai-chatbot-lite'), title)} disabled={at <= 0} onClick={() => move(id, visible[at - 1])}>
            <Icon name="up" size={13} />
          </button>
          <button type="button" className="silc-ibtn silc-ibtn--small" aria-label={sprintf(/* translators: %s: the title of a card in the side panel */ __('Move %s down', 'sales-igniter-live-chat-ai-chatbot-lite'), title)} disabled={at === visible.length - 1} onClick={() => move(id, visible[at + 1])}>
            <Icon name="down" size={13} />
          </button>
        </span>
      </div>
      {folded ? null : <div className="silc-side__body">{children}</div>}
    </section>
  );
}

/**
 * Extensions give parts through the slot `profile`: each `use({ detail, inbox, onApplied })` may return `cards()` (an
 * object, card id to what it shows; nothing for a card with nothing to show), `afterAccount`, `statusRows` and
 * `pastChannel(conversation)`. `inbox` is what the inbox screen's extensions gave (registry useParts).
 */
export function ProfilePane({ detail, inbox, onOpen, onClose, onDelete = null, onApplied = null }) {
  const [deleting, setDeleting] = useState(false);
  const c = detail.conversation;
  const p = detail.contact;
  const [layout, setLayout] = useLayout();
  const drag = useRef(null);
  const parts = useParts('profile', { detail, inbox, onApplied });
  const cards = {
    ...Object.assign({}, ...parts.run('cards')),
    past:
      detail.past && detail.past.length ? (
        <ul className="silc-past">
          {detail.past.map((x) => {
            const [label, t] = statePill({ ...x, assignee: null }, 0);
            return (
              <li key={x.id}>
                <a
                  href="#"
                  onClick={(e) => {
                    e.preventDefault();
                    onOpen(x.id);
                  }}
                >
                  <span className="silc-past__subject">{x.subject || __('Conversation', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
                  <span className="silc-past__meta">
                    <span className={`silc-pill silc-pill--${t}`}>{x.status === 'resolved' ? _x('Resolved', 'conversation status', 'sales-igniter-live-chat-ai-chatbot-lite') : label}</span>
                    <span className="silc-muted">
                      {parts.run('pastChannel', x).find(Boolean) || __('Chat', 'sales-igniter-live-chat-ai-chatbot-lite')} · {ago(x.lastMessageAt)}
                    </span>
                  </span>
                </a>
              </li>
            );
          })}
        </ul>
      ) : (
        <p className="silc-muted">{__('None before this one.', 'sales-igniter-live-chat-ai-chatbot-lite')}</p>
      ),
  };
  return (
    <aside className="silc-profile" aria-label={sprintf(/* translators: %s: a person's name */ __('About %s', 'sales-igniter-live-chat-ai-chatbot-lite'), c.title)}>
      <button type="button" className="silc-ibtn silc-profile__close" aria-label={_x('Close', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')} onClick={onClose}>
        <Icon name="x" size={16} />
      </button>
      <div className="silc-card silc-profile__card">
        <div className="silc-profile__who">
          <Avatar initials={c.initials} tone={c.tone} size={48} />
          <div>
            <h3>{c.title}</h3>
            {p && p.email ? (
              <span className="silc-profile__email" title={p.email}>
                {p.email}
                {p.emailVerified ? (
                  <span className="silc-verified" title={__('Email verified', 'sales-igniter-live-chat-ai-chatbot-lite')}>
                    <Icon name="check" size={13} strokeWidth={2.6} />
                    <span className="silc-visually-hidden">{__('verified', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
                  </span>
                ) : null}
              </span>
            ) : (
              <span className="silc-muted">{__('No email yet', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
            )}
            {p && p.phone ? (
              <span className="silc-profile__phone">
                <a href={'tel:' + p.phone} title={__('Call', 'sales-igniter-live-chat-ai-chatbot-lite')}>
                  {p.phone}
                </a>
              </span>
            ) : null}
            {p && p.email && !p.emailVerified ? <span className="silc-profile__unverified">{p.wpUser ? __('From their WordPress account', 'sales-igniter-live-chat-ai-chatbot-lite') : __('Typed in, not verified', 'sales-igniter-live-chat-ai-chatbot-lite')}</span> : null}
          </div>
        </div>
        {p && p.wpUser ? (
          <p className="silc-profile__line">
            {__('WordPress user', 'sales-igniter-live-chat-ai-chatbot-lite')}
            {p.wpUser.registered ? ' · ' + sprintf(/* translators: %s: a month and year, e.g. Oct 2025 */ __('since %s', 'sales-igniter-live-chat-ai-chatbot-lite'), since(p.wpUser.registered)) : ''}
            {p.wpUser.editUrl ? (
              <>
                {' · '}
                <a href={p.wpUser.editUrl} target="_blank" rel="noopener noreferrer">
                  {__('Profile', 'sales-igniter-live-chat-ai-chatbot-lite')}
                </a>
              </>
            ) : null}
          </p>
        ) : null}
        {parts.nodes('afterAccount')}
        <div className="silc-profile__pills">
          {p && p.blocked ? <span className="silc-pill silc-pill--red">{__('Blocked', 'sales-igniter-live-chat-ai-chatbot-lite')}</span> : null}
          {p && p.wpUser ? p.wpUser.roles.map((r) => <span key={r} className="silc-pill silc-pill--grey">{r.replace(/_/g, ' ')}</span>) : null}
          {p && !p.wpUser && !p.email ? <span className="silc-pill silc-pill--grey">{__('Visitor', 'sales-igniter-live-chat-ai-chatbot-lite')}</span> : null}
        </div>
        <Row label={__('Status', 'sales-igniter-live-chat-ai-chatbot-lite')}>
          {p && p.online
            ? text('presence.here')
            : p && p.lastSeenAt
              ? sprintf(/* translators: 1: a word such as "Left", 2: how long ago, e.g. 4m */ __('%1$s %2$s ago', 'sales-igniter-live-chat-ai-chatbot-lite'), text('presence.seen'), ago(p.lastSeenAt))
              : __('Not on the site', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </Row>
        {parts.nodes('statusRows')}
        {c.originUrl ? (
          <Row label={__('Started on', 'sales-igniter-live-chat-ai-chatbot-lite')}>
            <a href={c.originUrl} target="_blank" rel="noopener noreferrer">
              {path(c.originUrl)}
            </a>
          </Row>
        ) : null}
        <Row label={__('Conversation', 'sales-igniter-live-chat-ai-chatbot-lite')}>#{c.ref}</Row>
        {p && p.createdAt ? <Row label={__('First contact', 'sales-igniter-live-chat-ai-chatbot-lite')}>{since(p.createdAt)}</Row> : null}
        {p ? (
          <a href={`#/contacts/${p.id}`} className="silc-profile__full">
            {__('Full profile', 'sales-igniter-live-chat-ai-chatbot-lite')} <Icon name="external" size={13} />
          </a>
        ) : null}
        {onDelete && can('silc_manage_chats') ? (
          <button type="button" className="silc-btn silc-btn--link silc-small silc-profile__delete" onClick={() => setDeleting(true)}>
            <Icon name="trash" size={13} /> {__('Delete this conversation', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </button>
        ) : null}
      </div>
      {deleting ? (
        <DeleteDialog
          title={c.title}
          onClose={() => setDeleting(false)}
          onConfirm={async () => {
            const error = await deleteConversation(c.id);
            if (!error) {
              setDeleting(false);
              onDelete(c.id);
            }
            return error;
          }}
        />
      ) : null}

      {layout.order
        .filter((id) => cards[id])
        .map((id, i, visible) => (
          <SideCard key={id} id={id} visible={visible} layout={layout} onLayout={setLayout} drag={drag}>
            {cards[id]}
          </SideCard>
        ))}
    </aside>
  );
}
