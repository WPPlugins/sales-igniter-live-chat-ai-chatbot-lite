// Several conversations at once (bulk bar) and saved views (an operator's own filters, as extra tabs).
import { Fragment, useEffect, useRef, useState } from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';
import { Dialog } from '../components/Dialog';
import { api, can } from '../api';
import { Icon } from '../icons';
import { add, label as text, list } from '../registry';
import { PRESETS } from './followups';

function Drop({ label, icon, children }) {
  const [open, setOpen] = useState(false);
  const box = useRef(null);
  useEffect(() => {
    if (!open) return undefined;
    const away = (e) => box.current && !box.current.contains(e.target) && setOpen(false);
    document.addEventListener('mousedown', away);
    return () => document.removeEventListener('mousedown', away);
  }, [open]);
  return (
    <div className="silc-menu" ref={box} onKeyDown={(e) => e.key === 'Escape' && setOpen(false)}>
      <button type="button" className="silc-btn silc-btn--secondary silc-btn--small" aria-haspopup="menu" aria-expanded={open} onClick={() => setOpen((o) => !o)}>
        <Icon name={icon} size={14} /> {label}
      </button>
      {open ? (
        <ul className="silc-menu__list silc-menu__list--left" role="menu" onClick={() => setOpen(false)}>
          {children}
        </ul>
      ) : null}
    </div>
  );
}

const item = (label, onClick) => (
  <li role="none" key={label}>
    <button type="button" role="menuitem" onClick={onClick}>
      {label}
    </button>
  </li>
);

export function BulkBar({ count, view, operators, me, onAction, onClear }) {
  const [deleting, setDeleting] = useState(false);
  return (
    <div className="silc-bulk" role="toolbar" aria-label={__('Selected conversations', 'sales-igniter-live-chat-ai-chatbot-lite')}>
      <span className="silc-bulk__n">{sprintf(/* translators: %d: how many conversations are selected */ __('%d selected', 'sales-igniter-live-chat-ai-chatbot-lite'), count)}</span>
      {view === 'resolved' || view === 'snoozed' ? (
        <button type="button" className="silc-btn silc-btn--secondary silc-btn--small" onClick={() => onAction('reopen')}>
          <Icon name="inbox" size={14} /> {__('Reopen', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </button>
      ) : (
        <button type="button" className="silc-btn silc-btn--secondary silc-btn--small" onClick={() => onAction('resolve')}>
          <Icon name="check" size={14} /> {_x('Resolve', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </button>
      )}
      {view !== 'resolved' ? (
        <Drop label={_x('Snooze', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')} icon="snooze">
          {PRESETS.map(([label, make]) => item(label, () => onAction('snooze', { snooze: make().toISOString() })))}
          {item(__('Until they reply', 'sales-igniter-live-chat-ai-chatbot-lite'), () => onAction('snooze', { snooze: 'reply' }))}
        </Drop>
      ) : null}
      <Drop label={_x('Assign', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')} icon="user">
        {item(_x('Me', 'assignee', 'sales-igniter-live-chat-ai-chatbot-lite'), () => onAction('assign', { assignee: me }))}
        {operators.filter((o) => Number(o.id) !== me).map((o) => item(o.name, () => onAction('assign', { assignee: o.id })))}
        {item(__('Nobody (back to the queue)', 'sales-igniter-live-chat-ai-chatbot-lite'), () => onAction('assign', { assignee: null }))}
      </Drop>
      <button type="button" className="silc-btn silc-btn--secondary silc-btn--small" onClick={() => onAction('read')}>
        {__('Mark read', 'sales-igniter-live-chat-ai-chatbot-lite')}
      </button>
      {can('silc_manage_chats') ? (
        <button type="button" className="silc-btn silc-btn--secondary silc-btn--small" onClick={() => setDeleting(true)}>
          <Icon name="trash" size={14} /> {_x('Delete', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </button>
      ) : null}
      {deleting ? (
        <DeleteDialog
          count={count}
          onClose={() => setDeleting(false)}
          onConfirm={async () => {
            setDeleting(false);
            await onAction('delete');
          }}
        />
      ) : null}
      <span className="silc-grow" />
      <button type="button" className="silc-ibtn" aria-label={__('Clear the selection (Esc)', 'sales-igniter-live-chat-ai-chatbot-lite')} onClick={onClear}>
        <Icon name="x" size={16} />
      </button>
    </div>
  );
}

const STATUS = {
  open: _x('Open', 'conversation status', 'sales-igniter-live-chat-ai-chatbot-lite'),
  snoozed: _x('Snoozed', 'conversation status', 'sales-igniter-live-chat-ai-chatbot-lite'),
  resolved: _x('Resolved', 'conversation status', 'sales-igniter-live-chat-ai-chatbot-lite'),
  any: _x('Any', 'conversation status', 'sales-igniter-live-chat-ai-chatbot-lite'),
};

// the filters of a saved view; `draw` gets { f, set, select, assignees, groups }
add('view.field', { id: 'status', order: 10, draw: ({ select }) => select('status', _x('Status', 'conversation status', 'sales-igniter-live-chat-ai-chatbot-lite'), STATUS) });
add('view.field', { id: 'handler', order: 20, draw: ({ select }) => select('handler', __('Handled by', 'sales-igniter-live-chat-ai-chatbot-lite'), {
  '': __('Anyone', 'sales-igniter-live-chat-ai-chatbot-lite'),
  ai: __('The AI', 'sales-igniter-live-chat-ai-chatbot-lite'),
  human: __('A person', 'sales-igniter-live-chat-ai-chatbot-lite'),
  unassigned: __('Nobody yet', 'sales-igniter-live-chat-ai-chatbot-lite'),
}) });
add('view.field', { id: 'assignee', order: 30, draw: ({ select, assignees }) => select('assignee', __('Assigned to', 'sales-igniter-live-chat-ai-chatbot-lite'), assignees) });
add('view.field', { id: 'rating', order: 50, draw: ({ select }) => select('rating', __('Rating', 'sales-igniter-live-chat-ai-chatbot-lite'), {
  '': _x('Any', 'rating filter', 'sales-igniter-live-chat-ai-chatbot-lite'),
  good: _x('Good', 'rating', 'sales-igniter-live-chat-ai-chatbot-lite'),
  bad: _x('Bad', 'rating', 'sales-igniter-live-chat-ai-chatbot-lite'),
  rated: _x('Rated', 'rating', 'sales-igniter-live-chat-ai-chatbot-lite'),
}) });

/** Create or edit a saved view: a name and filters. */
export function ViewDialog({ view, operators, groups, onSave, onDelete, onClose }) {
  const [name, setName] = useState(view ? view.name : '');
  const [f, setF] = useState(view ? view.filters : { status: 'open' });
  const [problem, setProblem] = useState(null);
  const set = (k, v) => setF((x) => {
    const next = { ...x };
    if (v === '' || v === false || v === undefined) delete next[k];
    else next[k] = v;
    return next;
  });
  const select = (k, label, options) => (
    <label className="silc-field">
      <span className="silc-field__label">{label}</span>
      <select className="silc-input" value={f[k] ?? ''} onChange={(e) => set(k, e.target.value)}>
        {Object.entries(options).map(([v, l]) => (
          <option key={v} value={v}>
            {l}
          </option>
        ))}
      </select>
    </label>
  );
  const submit = async (e) => {
    e.preventDefault();
    if (!name.trim()) {
      setProblem(__('Give the view a name.', 'sales-igniter-live-chat-ai-chatbot-lite'));
      return;
    }
    const err = await onSave({ ...(view || {}), name: name.trim(), filters: f });
    if (err) setProblem(err);
  };
  const assignees = {
    '': __('Anyone', 'sales-igniter-live-chat-ai-chatbot-lite'),
    me: _x('Me', 'assignee', 'sales-igniter-live-chat-ai-chatbot-lite'),
    none: _x('Nobody', 'assignee', 'sales-igniter-live-chat-ai-chatbot-lite'),
  };
  operators.forEach((o) => (assignees[o.id] = o.name));
  return (
    <Dialog
      title={view ? __('Edit view', 'sales-igniter-live-chat-ai-chatbot-lite') : __('New view', 'sales-igniter-live-chat-ai-chatbot-lite')}
      onClose={onClose}
      width={560}
      footer={
        <>
          {view ? (
            <button type="button" className="silc-btn silc-btn--link silc-danger" onClick={onDelete}>
              <Icon name="trash" size={14} /> {__('Delete view', 'sales-igniter-live-chat-ai-chatbot-lite')}
            </button>
          ) : null}
          <span className="silc-grow" />
          <button type="button" className="silc-btn silc-btn--secondary" onClick={onClose}>
            {__('Cancel', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </button>
          <button type="submit" form="silc-view-form" className="silc-btn silc-btn--primary">
            {__('Save view', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </button>
        </>
      }
    >
      <form id="silc-view-form" onSubmit={submit}>
        <label className="silc-field">
          <span className="silc-field__label">{__('Name', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
          <input className="silc-input" value={name} maxLength={40} onChange={(e) => setName(e.target.value)} placeholder={__('Unhappy this week', 'sales-igniter-live-chat-ai-chatbot-lite')} />
        </label>
        <div className="silc-cols silc-cols--tight">
          {list('view.field').map((field) => (
            <Fragment key={field.id}>{field.draw({ f, set, select, assignees, groups })}</Fragment>
          ))}
        </div>
        <label className="silc-field">
          <span className="silc-field__label">{__('Started on a page containing', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
          <input className="silc-input" value={f.page || ''} maxLength={200} onChange={(e) => set('page', e.target.value)} placeholder="/pricing/" />
        </label>
        <label className="silc-field silc-field--switch">
          <input type="checkbox" checked={Boolean(f.unread)} onChange={(e) => set('unread', e.target.checked)} /> {__('Only with unread messages', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </label>
        <label className="silc-field silc-field--switch">
          <input type="checkbox" checked={Boolean(f.callback)} onChange={(e) => set('callback', e.target.checked)} /> {__('Only call-back requests', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </label>
        {problem ? <p className="silc-alert silc-alert--red">{problem}</p> : null}
      </form>
    </Dialog>
  );
}

/** Asks before deleting conversations (managers only; PLAN §12; QA LC-QA-25). `onConfirm` may return an error. */
export function DeleteDialog({ count = 1, title = null, onConfirm, onClose }) {
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState(null);

  return (
    <Dialog
      title={
        count === 1
          ? title
            ? sprintf(/* translators: %s: a person's name */ __('Delete the conversation with %s?', 'sales-igniter-live-chat-ai-chatbot-lite'), title)
            : __('Delete this conversation?', 'sales-igniter-live-chat-ai-chatbot-lite')
          : sprintf(/* translators: %d: how many conversations */ __('Delete %d conversations?', 'sales-igniter-live-chat-ai-chatbot-lite'), count)
      }
      onClose={onClose}
      footer={
        <>
          <button type="button" className="silc-btn silc-btn--link" onClick={onClose}>
            {__('Cancel', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </button>
          <button
            type="button"
            className="silc-btn silc-btn--danger"
            disabled={busy}
            onClick={async () => {
              setBusy(true);
              const error = await onConfirm();
              setBusy(false);
              if (error) {
                setProblem(error);
              }
            }}
          >
            <Icon name="trash" size={15} /> {_x('Delete', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </button>
        </>
      }
    >
      <p>
        {count === 1
          ? sprintf(
              /* translators: %s: a list of what is deleted with the conversation, e.g. messages, files, notes */
              __("This deletes this conversation with its %s. The person and their other conversations stay. It can't be undone; the audit log keeps a line with the reference.", 'sales-igniter-live-chat-ai-chatbot-lite'),
              text('delete.contents')
            )
          : sprintf(
              /* translators: 1: how many conversations, 2: a list of what is deleted with them, e.g. messages, files, notes */
              __("This deletes %1$d conversations with their %2$s. The person and their other conversations stay. It can't be undone; the audit log keeps a line with the reference.", 'sales-igniter-live-chat-ai-chatbot-lite'),
              count,
              text('delete.contents')
            )}
      </p>
      {problem ? <p className="silc-alert silc-alert--red">{problem}</p> : null}
    </Dialog>
  );
}

/** Deletes one conversation; returns an error message or null. */
export async function deleteConversation(id) {
  try {
    await api(`conversations/${id}`, { method: 'DELETE' });
    return null;
  } catch (e) {
    return (e && e.message) || __('Not deleted.', 'sales-igniter-live-chat-ai-chatbot-lite');
  }
}
