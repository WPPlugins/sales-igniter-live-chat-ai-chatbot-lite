// The reply box: Reply / Private note, files, saved replies (type `!`), docs search (type `?`), collision check, typing
// signal.
import { createInterpolateElement, useEffect, useRef, useState } from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';
import { api, boot } from '../api';
import { Icon } from '../icons';
import { add, useParts } from '../registry';
import { size } from './format';
import { parseCommand, remind, snooze } from './followups';

/** Unsent drafts per conversation, kept while the app is open. */
const drafts = new Map();

let shortcutCache = null;
export function loadShortcuts(force = false) {
  if (!shortcutCache || force) {
    shortcutCache = api('shortcuts')
      .then((res) => res.shortcuts || [])
      .catch(() => {
        shortcutCache = null;
        return [];
      });
  }
  return shortcutCache;
}

function firstName(name) {
  return String(name || '').trim().split(/\s+/)[0] || '';
}

export function fillPlaceholders(body, contact, conversation) {
  const user = boot.user || {};
  const c = conversation || {};
  let page = '';
  try {
    page = c.originUrl ? new URL(c.originUrl).pathname : '';
  } catch (e) {
    page = '';
  }
  return String(body)
    .replace(/\{(first_name|name)\}/g, (m, key) => (key === 'name' ? (contact && contact.name) || '' : firstName(contact && contact.name)))
    .replace(/\{email\}/g, (contact && contact.email) || '')
    .replace(/\{ref\}/g, c.ref ? `#${c.ref}` : '')
    .replace(/\{page\}/g, page)
    .replace(/\{site\}/g, boot.siteName || '')
    .replace(/\{agent_full\}/g, user.name || '')
    .replace(/\{agent\}/g, user.firstName || firstName(user.name));
}

/** Someone who left can't be reached from here: the owner writes from their own mail. */
function LeftNote({ contact }) {
  return (
    <div className="silc-banner silc-banner--grey silc-banner--line" role="status">
      <Icon name="user" size={16} />
      <span className="silc-banner__text">
        {contact.email
          ? sprintf(
              /* translators: %s: an email address */
              __("They have left. Lite doesn't email replies: write to them at %s from your mail app, or reply here and they'll see it if they come back on the same browser.", 'sales-igniter-live-chat-ai-chatbot-lite'),
              contact.email
            )
          : __("They have left. Reply here and they'll see it if they come back on the same browser.", 'sales-igniter-live-chat-ai-chatbot-lite')}
      </span>
    </div>
  );
}

// where the person is: the line beside the tabs, and the note when they have left. An extension with a way to reach
// them gives its own item with this id.
add('composer', {
  id: 'reach',
  use: ({ contact, note, who }) => {
    if (!contact) {
      return null;
    }
    return contact.online ? { top: <span className="silc-muted silc-sendas">{sprintf(/* translators: %s: a person's first name */ __('%s is online', 'sales-igniter-live-chat-ai-chatbot-lite'), who)}</span> } : { above: note ? null : <LeftNote contact={contact} /> };
  },
});

/**
 * Extensions give parts through the slot `composer`: each `use({ id, conversation, contact, detail, note, who, text,
 * setText, setMode, setError, area, me, onSent })` may return
 *   top, above, below, tools                 outlets beside the tabs, over the box, under it and in the bottom bar
 *   sendIcon, sendLabel, pickerLabel, docsParams
 *   blockSend()                              a reason not to send, or nothing
 *   sendData()                               fields for the message
 *   afterSend(res)                           runs once it is sent; may be async
 *   onInsert(shortcut), pickerExtras(shortcut), docChip(doc)
 */
export function Composer({ conversation, contact, detail, canHandBack, me, colleague, apiRef, onSent }) {
  const id = conversation.id;
  const [mode, setMode] = useState('reply');
  const [text, setText] = useState(drafts.get(id) || '');
  const [files, setFiles] = useState([]);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(null);
  const [collision, setCollision] = useState(null);
  const [picker, setPicker] = useState(null);
  const area = useRef(null);
  const filePicker = useRef(null);
  const lastTyping = useRef(0);

  useEffect(() => {
    if (apiRef) {
      apiRef.current = {
        focus(m) {
          setMode(m);
          if (area.current) {
            area.current.focus();
          }
        },
      };
    }
    return () => {
      if (apiRef) {
        apiRef.current = null;
      }
    };
  }, [apiRef]);

  useEffect(() => {
    if (text) {
      drafts.set(id, text);
    } else {
      drafts.delete(id);
    }
  }, [text, id]);

  useEffect(() => {
    const el = area.current;
    if (el) {
      // grows with the text up to 40 % of the conversation column (240 px at least), so the timeline keeps its room;
      // starts at the box's min-height from styles.css (one line on a phone), so it is measured from 0, not from rows=2
      const column = el.closest('.silc-conv');
      const most = Math.max(240, Math.round((column ? column.clientHeight : 600) * 0.4));
      const least = parseFloat(window.getComputedStyle(el).minHeight) || 64;
      el.style.height = '0px';
      el.style.height = Math.min(Math.max(el.scrollHeight, least), most) + 'px';
    }
  }, [text]);

  const ready = files.filter((f) => f.state === 'done');
  const uploading = files.some((f) => f.state === 'uploading');
  const empty = !text.trim() && !ready.length;
  const note = mode === 'note';
  const who = (contact && firstName(contact.name)) || __('The visitor', 'sales-igniter-live-chat-ai-chatbot-lite');
  const parts = useParts('composer', { id, conversation, contact, detail, note, who, text, setText, setMode, setError, area, me, onSent });

  const signalTyping = () => {
    if (Date.now() - lastTyping.current < 3000) {
      return;
    }
    lastTyping.current = Date.now();
    api(`conversations/${id}/typing`, { method: 'POST', data: { note } }).catch(() => undefined);
  };

  const send = async (resolve = false, force = false) => {
    if (empty || uploading || busy) {
      return;
    }
    const blocked = parts.run('blockSend').find(Boolean);
    if (blocked) {
      setError(blocked);
      return;
    }
    // "/snooze 4h" and "/remind tomorrow call back" act instead of sending
    const command = !ready.length ? parseCommand(text) : null;
    if (command) {
      if (command.error) {
        setError(command.error);
        return;
      }
      setBusy(true);
      setError(null);
      try {
        if (command.kind === 'snooze') {
          onSent(await snooze(id, command.when));
        } else {
          const r = await remind(id, command.when, command.note);
          onSent({ conversation, messages: r.messages || [] });
        }
        setText('');
        drafts.delete(id);
      } catch (e) {
        setError((e && e.message) || __('That did not work.', 'sales-igniter-live-chat-ai-chatbot-lite'));
      } finally {
        setBusy(false);
      }
      return;
    }
    setBusy(true);
    setError(null);
    try {
      const res = await api(`conversations/${id}/messages`, {
        method: 'POST',
        data: {
          text: text.trim(),
          note,
          send_as: 'auto',
          expect_seq: conversation.lastSeq,
          attachments: ready.map((f) => f.file.id),
          resolve: resolve && !note,
          force,
          ...Object.assign({}, ...parts.run('sendData')),
        },
      });
      setText('');
      setFiles([]);
      setCollision(null);
      drafts.delete(id);
      onSent(res);
      await Promise.all(parts.run('afterSend', res));
      if (area.current) {
        area.current.focus();
      }
    } catch (e) {
      if (e && e.code === 'silc_collision') {
        setCollision({ by: (e.data && e.data.by) || __('A colleague', 'sales-igniter-live-chat-ai-chatbot-lite'), resolve, message: e.message });
      } else {
        setError((e && e.message) || __('The reply was not sent. Please try again.', 'sales-igniter-live-chat-ai-chatbot-lite'));
      }
    } finally {
      setBusy(false);
    }
  };

  const upload = (list) => {
    Array.from(list || [])
      .slice(0, 5)
      .forEach((file) => {
        const key = 'f' + Date.now() + Math.random().toString(36).slice(2, 6);
        setFiles((x) => [...x, { key, name: file.name, state: 'uploading' }]);
        const form = new window.FormData();
        form.append('file', file, file.name);
        api(`conversations/${id}/attachments`, { method: 'POST', body: form })
          .then((res) => setFiles((x) => x.map((f) => (f.key === key ? { ...f, state: 'done', file: res.attachment } : f))))
          .catch((e) => setFiles((x) => x.map((f) => (f.key === key ? { ...f, state: 'failed', problem: (e && e.message) || __('Upload failed', 'sales-igniter-live-chat-ai-chatbot-lite') } : f))));
      });
  };

  // ---- saved replies picker (`!word`) ------------------------------------------------------------------------------------
  const openPicker = async (query) => {
    const all = await loadShortcuts();
    const qq = query.toLowerCase();
    const items = all
      .filter((s) => !qq || s.bang.includes(qq) || s.title.toLowerCase().includes(qq))
      .sort((a, b) => Number(b.bang.startsWith(qq)) - Number(a.bang.startsWith(qq)))
      .slice(0, 8);
    setPicker({ kind: 'shortcut', query, items, index: 0 });
  };

  // ---- docs search (`?words`, QA LC-QA-13): pick a help doc and its link goes into the reply ------------------------------
  const docsAsk = useRef(0);
  const docsOff = useRef(-1); // the `?` the operator closed with Esc stays closed
  const docsTimer = useRef(0);
  const openDocs = (query, at) => {
    const ask = ++docsAsk.current;
    setPicker((p) => ({ kind: 'docs', query, at, items: p && p.kind === 'docs' ? p.items : [], index: 0, loading: true }));
    window.clearTimeout(docsTimer.current);
    docsTimer.current = window.setTimeout(() => {
      api(`kb/search?q=${encodeURIComponent(query)}${parts.value('docsParams', '')}`)
        .then((res) => ask === docsAsk.current && setPicker((p) => (p && p.kind === 'docs' ? { ...p, items: res.results || [], loading: false } : p)))
        .catch(() => ask === docsAsk.current && setPicker((p) => (p && p.kind === 'docs' ? { ...p, items: [], loading: false } : p)));
    }, 200);
  };

  const onInput = (e) => {
    let value = e.target.value;
    if (/^\/note\s/.test(value)) {
      value = value.replace(/^\/note\s/, '');
      setMode('note');
    }
    setText(value);
    signalTyping();
    const before = value.slice(0, e.target.selectionStart || value.length);
    const m = before.match(/(^|\s)!([\w-]*)$/);
    const d = before.match(/(^|\s)\?([^\s?][^?\n]{1,60})$/);
    if (m) {
      openPicker(m[2]);
    } else if (d && before.length - d[2].length - 1 !== docsOff.current) {
      openDocs(d[2].trim(), before.length - d[2].length - 1);
    } else if (picker) {
      setPicker(null);
    }
  };

  const insert = (shortcut) => {
    const el = area.current;
    const caret = el ? el.selectionStart : text.length;
    const before = text.slice(0, caret).replace(/!([\w-]*)$/, '');
    const after = text.slice(caret);
    const body = fillPlaceholders(shortcut.body, contact, conversation);
    setText(before + body + after);
    setPicker(null);
    parts.run('onInsert', shortcut);
    api(`shortcuts/${shortcut.id}/used`, { method: 'POST' }).catch(() => undefined);
    window.setTimeout(() => {
      if (el) {
        el.focus();
        const at = (before + body).length;
        el.setSelectionRange(at, at);
      }
    }, 0);
  };

  const insertDoc = (doc) => {
    const el = area.current;
    const caret = el ? el.selectionStart : text.length;
    const at = picker && picker.kind === 'docs' ? picker.at : caret;
    const before = text.slice(0, at);
    const after = text.slice(caret);
    const body = `${doc.title}${doc.heading ? ` › ${doc.heading}` : ''}: ${doc.url}`;
    setText(before + body + after);
    setPicker(null);
    window.setTimeout(() => {
      if (el) {
        el.focus();
        const end = (before + body).length;
        el.setSelectionRange(end, end);
      }
    }, 0);
  };
  const choose = (item) => (picker && picker.kind === 'docs' ? insertDoc(item) : insert(item));

  const onKeyDown = (e) => {
    if (picker && picker.items.length) {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        const step = e.key === 'ArrowDown' ? 1 : -1;
        setPicker((p) => ({ ...p, index: (p.index + step + p.items.length) % p.items.length }));
        return;
      }
      if (e.key === 'Enter' || e.key === 'Tab') {
        e.preventDefault();
        choose(picker.items[picker.index]);
        return;
      }
    }
    if (e.key === 'Escape' && picker) {
      e.preventDefault();
      if (picker.kind === 'docs') docsOff.current = picker.at;
      setPicker(null);
      return;
    }
    if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) {
      e.preventDefault();
      send(e.ctrlKey || e.metaKey);
    }
  };

  const top = parts.nodes('top');

  return (
    <div className={`silc-composer${note ? ' is-note' : ''}`}>
      {conversation.status === 'resolved' ? (
        <div className="silc-banner silc-banner--grey">
          <Icon name="check" size={16} />
          <span>{__('Resolved. A reply opens it again.', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
        </div>
      ) : conversation.handler === 'ai' ? (
        <div className="silc-banner silc-banner--blue">
          <Icon name="spark" size={16} />
          <span>
            {createInterpolateElement(__('<b>The AI Chatbot is answering.</b> Replying takes over: the AI stops at once, and you can hand back any time.', 'sales-igniter-live-chat-ai-chatbot-lite'), { b: <b /> })}
          </span>
        </div>
      ) : conversation.handler === 'human' && conversation.assignee && conversation.assignee.id !== me ? (
        <div className="silc-banner silc-banner--amber">
          <Icon name="user" size={16} />
          <span>
            {createInterpolateElement(/* translators: <name/>: a team member's name */ __('<name/> is handling this chat.', 'sales-igniter-live-chat-ai-chatbot-lite'), { name: <b>{conversation.assignee.name}</b> })}
          </span>
        </div>
      ) : null}
      {colleague ? (
        <div className="silc-banner silc-banner--amber" role="status">
          <Icon name="note" size={16} />
          <span>
            {createInterpolateElement(
              colleague.note
                ? /* translators: <name/>: a team member's name */ __('<name/> is writing a note…', 'sales-igniter-live-chat-ai-chatbot-lite')
                : /* translators: <name/>: a team member's name */ __('<name/> is replying…', 'sales-igniter-live-chat-ai-chatbot-lite'),
              { name: <b>{colleague.name}</b> }
            )}
          </span>
        </div>
      ) : null}

      <div className="silc-composer__top">
        <div className="silc-tabs silc-tabs--small" role="tablist" aria-label={__('Reply or note', 'sales-igniter-live-chat-ai-chatbot-lite')}>
          <button type="button" role="tab" aria-selected={!note} className={`silc-tab${!note ? ' is-on' : ''}`} onClick={() => setMode('reply')}>
            {_x('Reply', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </button>
          <button type="button" role="tab" aria-selected={note} className={`silc-tab${note ? ' is-on silc-tab--note' : ''}`} onClick={() => setMode('note')}>
            {__('Private note', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </button>
        </div>
        {note ? <span className="silc-muted silc-sendas">{__('Only your team sees notes.', 'sales-igniter-live-chat-ai-chatbot-lite')}</span> : top}
      </div>

      {parts.nodes('above')}
      <div className="silc-composer__box">
        <label className="silc-visually-hidden" htmlFor={`silc-reply-${id}`}>
          {note ? __('Private note', 'sales-igniter-live-chat-ai-chatbot-lite') : _x('Reply', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </label>
        <textarea
          id={`silc-reply-${id}`}
          ref={area}
          className="silc-input silc-composer__text"
          rows={2}
          value={text}
          placeholder={note ? __('Write a note for your team…', 'sales-igniter-live-chat-ai-chatbot-lite') : __('Write a reply…   ! saved replies   ? search docs   /note', 'sales-igniter-live-chat-ai-chatbot-lite')}
          onChange={onInput}
          onKeyDown={onKeyDown}
          onBlur={() => window.setTimeout(() => setPicker(null), 150)}
          onPaste={(e) => {
            if (e.clipboardData && e.clipboardData.files.length) {
              e.preventDefault();
              upload(e.clipboardData.files);
            }
          }}
          aria-describedby={`silc-reply-keys-${id}`}
        />
        {picker && picker.kind === 'docs' ? (
          picker.items.length ? (
            <ul className="silc-picker silc-picker--docs" role="listbox" aria-label={__('Help docs', 'sales-igniter-live-chat-ai-chatbot-lite')}>
              {picker.items.map((d, i) => (
                <li
                  key={d.url}
                  role="option"
                  aria-selected={i === picker.index}
                  className={i === picker.index ? 'is-on' : ''}
                  onMouseDown={(e) => {
                    e.preventDefault();
                    insertDoc(d);
                  }}
                >
                  {parts.nodes('docChip', d)} <b>{d.title}</b>
                  {d.heading ? <span> › {d.heading}</span> : null}
                  <span className="silc-picker__body">{d.snippet}</span>
                </li>
              ))}
            </ul>
          ) : (
            <div className="silc-picker silc-picker--empty" role="status">
              {picker.loading
                ? __('Searching the docs…', 'sales-igniter-live-chat-ai-chatbot-lite')
                : sprintf(/* translators: %s: what the person searched for */ __('No help doc matches “%s”.', 'sales-igniter-live-chat-ai-chatbot-lite'), picker.query)}
            </div>
          )
        ) : picker && picker.items.length ? (
          <ul className="silc-picker" role="listbox" aria-label={parts.value('pickerLabel', __('Saved replies', 'sales-igniter-live-chat-ai-chatbot-lite'))}>
            {picker.items.map((s, i) => (
              <li
                key={s.id}
                role="option"
                aria-selected={i === picker.index}
                className={i === picker.index ? 'is-on' : ''}
                onMouseDown={(e) => {
                  e.preventDefault();
                  insert(s);
                }}
              >
                <b>!{s.bang}</b> <span>{s.title}</span>
                <span className="silc-picker__body">{s.body}</span>
                {parts.nodes('pickerExtras', s)}
              </li>
            ))}
          </ul>
        ) : picker ? (
          <div className="silc-picker silc-picker--empty">{__('No saved reply matches. Add them under Saved replies.', 'sales-igniter-live-chat-ai-chatbot-lite')}</div>
        ) : null}
      </div>

      {files.length ? (
        <ul className="silc-files">
          {files.map((f) => (
            <li key={f.key} className={`silc-file is-${f.state}`} title={f.problem || f.name}>
              <Icon name="clip" size={14} />
              <span>{f.state === 'failed' ? f.problem : f.name}</span>
              {f.file ? <span className="silc-muted">{size(f.file.bytes)}</span> : null}
              {f.state === 'uploading' ? <span className="silc-muted">{__('uploading…', 'sales-igniter-live-chat-ai-chatbot-lite')}</span> : null}
              <button type="button" className="silc-ibtn silc-ibtn--xs" aria-label={sprintf(/* translators: %s: a file name */ __('Remove %s', 'sales-igniter-live-chat-ai-chatbot-lite'), f.name)} onClick={() => setFiles((x) => x.filter((y) => y.key !== f.key))}>
                <Icon name="x" size={12} />
              </button>
            </li>
          ))}
        </ul>
      ) : null}

      {collision ? (
        <div className="silc-alert silc-alert--amber silc-collision" role="alertdialog" aria-label={__('Another reply arrived', 'sales-igniter-live-chat-ai-chatbot-lite')}>
          <span>{collision.message}</span>
          <button type="button" className="silc-btn silc-btn--secondary silc-btn--small" onClick={() => send(collision.resolve, true)}>
            {__('Send anyway', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </button>
          <button type="button" className="silc-btn silc-btn--link" onClick={() => setCollision(null)}>
            {__('Cancel', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </button>
        </div>
      ) : null}
      {error ? <p className="silc-alert silc-alert--red">{error}</p> : null}
      {parts.nodes('below')}

      <div className="silc-composer__bar">
        {/* the tools scroll sideways on a phone, so Send keeps its place on the row */}
        <div className="silc-composer__tools">
          <button type="button" className="silc-ibtn" aria-label={__('Attach a file', 'sales-igniter-live-chat-ai-chatbot-lite')} title={__('Attach a file', 'sales-igniter-live-chat-ai-chatbot-lite')} onClick={() => filePicker.current && filePicker.current.click()}>
            <Icon name="clip" size={18} />
          </button>
          <input
            ref={filePicker}
            type="file"
            multiple
            className="silc-visually-hidden"
            tabIndex={-1}
            aria-label={__('Attach a file', 'sales-igniter-live-chat-ai-chatbot-lite')}
            aria-hidden="true"
            onChange={(e) => {
              upload(e.target.files);
              e.target.value = '';
            }}
          />
          <button
            type="button"
            className="silc-ibtn"
            aria-label={__('Saved replies', 'sales-igniter-live-chat-ai-chatbot-lite')}
            title={__('Saved replies (type !)', 'sales-igniter-live-chat-ai-chatbot-lite')}
            onClick={() => {
              setText((t) => (t && !/\s$/.test(t) ? t + ' !' : t + '!'));
              openPicker('');
              if (area.current) {
                area.current.focus();
              }
            }}
          >
            <Icon name="zap" size={18} />
          </button>
          <button
            type="button"
            className="silc-ibtn"
            aria-label={__('Search the docs', 'sales-igniter-live-chat-ai-chatbot-lite')}
            title={__('Search the help docs (type ?)', 'sales-igniter-live-chat-ai-chatbot-lite')}
            onClick={() => {
              setText((t) => (t && !/\s$/.test(t) ? t + ' ?' : t + '?'));
              if (area.current) {
                area.current.focus();
              }
            }}
          >
            <Icon name="search" size={18} />
          </button>
          {parts.nodes('tools')}
        </div>
        <span className="silc-composer__keys silc-muted" id={`silc-reply-keys-${id}`}>
          {__('Enter sends · Shift+Enter new line · Ctrl+Enter send and resolve', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </span>
        <button
          type="button"
          className={`silc-btn ${note ? 'silc-btn--secondary' : 'silc-btn--primary'}`}
          title={__('Enter sends · Shift+Enter new line · Ctrl+Enter send and resolve', 'sales-igniter-live-chat-ai-chatbot-lite')}
          disabled={empty || uploading || busy}
          onClick={() => send(false)}
        >
          <Icon name={note ? 'note' : parts.value('sendIcon', 'send')} size={16} /> {note ? __('Add note', 'sales-igniter-live-chat-ai-chatbot-lite') : parts.value('sendLabel', _x('Send', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite'))}
        </button>
      </div>
    </div>
  );
}
