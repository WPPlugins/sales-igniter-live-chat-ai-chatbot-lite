// Saved replies: `!bang` shortcuts for the composer. Shared ones (everyone sees) need manage_chats; anyone can keep
// their own. Placeholders: {first_name}, {name}, {email}, {agent}, {agent_full}, {ref}, {page}, {site}.
//
// Extensions add to this screen through the slot `replies`: each `use()` may return `title`, `intro`, `editor(values, set)`
// (more fields in the form), `saveData(values)` (more data to save) and `rowExtras(reply)`.
import { useEffect, useState } from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';
import { api, can } from '../api';
import { Icon } from '../icons';
import { loadShortcuts } from '../inbox/Composer';
import { useParts } from '../registry';

const EMPTY = { bang: '', title: '', body: '', shared: false };

function Editor({ initial, onSave, onCancel, manager, parts }) {
  const [v, setV] = useState({ ...initial });
  const [errors, setErrors] = useState({});
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState(null);
  const set = (k) => (e) => setV({ ...v, [k]: e.target.type === 'checkbox' ? e.target.checked : e.target.value });
  return (
    <form
      className="silc-card silc-reply-form"
      onSubmit={async (e) => {
        e.preventDefault();
        setBusy(true);
        setProblem(null);
        const err = await onSave(v);
        setBusy(false);
        if (err) {
          setErrors((err.data && err.data.fields) || {});
          setProblem(err.message || __('Not saved.', 'sales-igniter-live-chat-ai-chatbot-lite'));
        }
      }}
    >
      <div className="silc-reply-form__row">
        <label className="silc-field">
          <span className="silc-field__label">{__('Shortcut', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
          <span className="silc-bang">
            <span aria-hidden="true">!</span>
            <input className="silc-input" value={v.bang} onChange={set('bang')} placeholder={_x('refund', 'an example shortcut word for a saved reply, typed after !', 'sales-igniter-live-chat-ai-chatbot-lite')} maxLength={64} aria-invalid={errors.bang ? 'true' : undefined} required />
          </span>
          {errors.bang ? <span className="silc-field__error">{errors.bang}</span> : null}
        </label>
        <label className="silc-field silc-grow">
          <span className="silc-field__label">{__('Title', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
          <input className="silc-input" value={v.title} onChange={set('title')} placeholder={__('Refund policy', 'sales-igniter-live-chat-ai-chatbot-lite')} maxLength={191} aria-invalid={errors.title ? 'true' : undefined} required />
          {errors.title ? <span className="silc-field__error">{errors.title}</span> : null}
        </label>
      </div>
      <label className="silc-field">
        <span className="silc-field__label">{_x('Reply', 'noun', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
        <textarea className="silc-input" rows={5} value={v.body} onChange={set('body')} aria-invalid={errors.body ? 'true' : undefined} required />
        <span className="silc-help">
          {__("{first_name} and {name} become the visitor's name, {email} their email, {agent} and {agent_full} your name, {ref} the conversation number, {page} the page they started on, {site} the site's name.", 'sales-igniter-live-chat-ai-chatbot-lite')}
        </span>
        {errors.body ? <span className="silc-field__error">{errors.body}</span> : null}
      </label>
      {parts.nodes('editor', v, setV)}
      {manager && initial.id === undefined ? (
        <label className="silc-field silc-field--switch">
          <input type="checkbox" checked={v.shared} onChange={set('shared')} /> {__('Share with the whole team', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </label>
      ) : null}
      {problem ? <p className="silc-alert silc-alert--red">{problem}</p> : null}
      <div className="silc-form__bar">
        <button type="submit" className="silc-btn silc-btn--primary" disabled={busy}>
          {__('Save', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </button>
        <button type="button" className="silc-btn silc-btn--link" onClick={onCancel}>
          {__('Cancel', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </button>
      </div>
    </form>
  );
}

export function SavedRepliesScreen() {
  const manager = can('silc_manage_chats');
  const [list, setList] = useState(null);
  const [error, setError] = useState(null);
  const [editing, setEditing] = useState(null);
  const [q, setQ] = useState('');
  const parts = useParts('replies', {});

  const reload = () =>
    loadShortcuts(true)
      .then(setList)
      .catch((e) => setError((e && e.message) || __('Could not load the saved replies.', 'sales-igniter-live-chat-ai-chatbot-lite')));

  useEffect(() => {
    reload();
  }, []);

  const save = async (v) => {
    try {
      const more = Object.assign({}, ...parts.run('saveData', v));
      if (v.id) {
        await api(`shortcuts/${v.id}`, { method: 'PUT', data: { bang: v.bang, title: v.title, body: v.body, ...more } });
      } else {
        await api('shortcuts', { method: 'POST', data: { ...v, ...more } });
      }
      setEditing(null);
      reload();
      return null;
    } catch (e) {
      return e;
    }
  };

  const remove = async (s) => {
    // eslint-disable-next-line no-alert
    if (!window.confirm(sprintf(/* translators: %s: the title of a saved reply */ __('Delete the saved reply "%s"?', 'sales-igniter-live-chat-ai-chatbot-lite'), s.title))) {
      return;
    }
    try {
      await api(`shortcuts/${s.id}`, { method: 'DELETE' });
      reload();
    } catch (e) {
      setError((e && e.message) || __('Not deleted.', 'sales-igniter-live-chat-ai-chatbot-lite'));
    }
  };

  const shown = (list || []).filter((s) => {
    const qq = q.trim().toLowerCase();
    return !qq || s.bang.includes(qq.replace(/^!/, '')) || s.title.toLowerCase().includes(qq) || s.body.toLowerCase().includes(qq);
  });

  return (
    <div className="silc-page">
      <div className="silc-page__head">
        <div>
          <p className="silc-page__kicker">{__('Inbox', 'sales-igniter-live-chat-ai-chatbot-lite')}</p>
          <h1 className="silc-page__title">{parts.value('title', __('Saved replies', 'sales-igniter-live-chat-ai-chatbot-lite'))}</h1>
          <p className="silc-muted">
            {__('Type ! and a few letters in the reply box to insert one.', 'sales-igniter-live-chat-ai-chatbot-lite')}
            {parts.value('intro', '')}
          </p>
        </div>
        {editing === null ? (
          <button type="button" className="silc-btn silc-btn--primary" onClick={() => setEditing(EMPTY)}>
            <Icon name="zap" size={16} /> {__('New saved reply', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </button>
        ) : null}
      </div>
      {error ? <p className="silc-alert silc-alert--red">{error}</p> : null}
      {editing && editing.id === undefined ? <Editor initial={editing} manager={manager} parts={parts} onSave={save} onCancel={() => setEditing(null)} /> : null}
      <label className="silc-search silc-search--page">
        <span className="silc-visually-hidden">{__('Search saved replies', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
        <Icon name="search" size={16} />
        <input type="search" value={q} onChange={(e) => setQ(e.target.value)} placeholder={__('Search saved replies', 'sales-igniter-live-chat-ai-chatbot-lite')} />
      </label>
      {list === null ? <p className="silc-muted">{__('Loading…', 'sales-igniter-live-chat-ai-chatbot-lite')}</p> : null}
      {list && !list.length ? <p className="silc-muted">{__('No saved replies yet.', 'sales-igniter-live-chat-ai-chatbot-lite')}</p> : null}
      <ul className="silc-replies">
        {shown.map((s) =>
          editing && editing.id === s.id ? (
            <li key={s.id}>
              <Editor initial={editing} manager={manager} parts={parts} onSave={save} onCancel={() => setEditing(null)} />
            </li>
          ) : (
            <li key={s.id} className="silc-card silc-reply">
              <div className="silc-reply__head">
                <code>!{s.bang}</code>
                <strong>{s.title}</strong>
                <span className={`silc-pill silc-pill--${s.shared ? 'blue' : 'grey'}`}>{s.shared ? __('Team', 'sales-igniter-live-chat-ai-chatbot-lite') : __('Only you', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
                <span className="silc-muted">{sprintf(/* translators: %d: how many times a saved reply was used */ __('used %d×', 'sales-igniter-live-chat-ai-chatbot-lite'), s.uses)}</span>
                <span className="silc-grow" />
                {!s.shared || manager ? (
                  <>
                    <button type="button" className="silc-btn silc-btn--link" onClick={() => setEditing(s)}>
                      {_x('Edit', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')}
                    </button>
                    <button type="button" className="silc-btn silc-btn--link" onClick={() => remove(s)}>
                      {_x('Delete', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')}
                    </button>
                  </>
                ) : null}
              </div>
              <p className="silc-reply__body">{s.body}</p>
              {parts.nodes('rowExtras', s)}
            </li>
          )
        )}
      </ul>
    </div>
  );
}
