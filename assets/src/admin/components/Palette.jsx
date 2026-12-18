// Ctrl+K (Cmd+K): go to any screen or inbox view, find a conversation, or act on the open one.
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';
import { api, can } from '../api';
import { Icon } from '../icons';
import { inboxViews } from '../inbox/views';
import { add, label, list } from '../registry';

// "Go to": { id (the address), label, icon, cap }; the label may be a function
const GO = [
  { id: 'inbox', order: 10, label: __('Inbox', 'sales-igniter-live-chat-ai-chatbot-lite'), icon: 'inbox', cap: 'silc_answer_chats' },
  { id: 'contacts', order: 30, label: __('Contacts', 'sales-igniter-live-chat-ai-chatbot-lite'), icon: 'users', cap: 'silc_answer_chats' },
  { id: 'replies', order: 40, label: __('Saved replies', 'sales-igniter-live-chat-ai-chatbot-lite'), icon: 'zap', cap: 'silc_answer_chats' },
  { id: 'notifications', order: 50, label: () => label('notifications.link'), icon: 'bell', cap: 'silc_answer_chats' },
  { id: 'ai', order: 60, label: __('AI Chatbot', 'sales-igniter-live-chat-ai-chatbot-lite'), icon: 'spark', cap: 'silc_manage_settings' },
  { id: 'ai/knowledge', order: 70, label: __('Knowledge', 'sales-igniter-live-chat-ai-chatbot-lite'), icon: 'doc', cap: 'silc_manage_settings' },
  { id: 'routing', order: 80, label: __('Routing and hours', 'sales-igniter-live-chat-ai-chatbot-lite'), icon: 'route', cap: 'silc_manage_settings' },
  { id: 'widget/look', order: 90, label: __('Widget', 'sales-igniter-live-chat-ai-chatbot-lite'), icon: 'widget', cap: 'silc_manage_settings' },
  { id: 'settings', order: 110, label: __('Settings', 'sales-igniter-live-chat-ai-chatbot-lite'), icon: 'sliders', cap: 'silc_manage_settings' },
];
GO.forEach((item) => add('palette.go', item));

const ACTIONS = [
  ['reply', _x('Reply', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite'), 'R'],
  ['note', __('Private note', 'sales-igniter-live-chat-ai-chatbot-lite'), 'N'],
  ['resolve', _x('Resolve', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite'), 'E'],
  ['reopen', __('Reopen', 'sales-igniter-live-chat-ai-chatbot-lite'), ''],
  ['takeover', __('Take over', 'sales-igniter-live-chat-ai-chatbot-lite'), 'T'],
  ['handback', __('Hand back to the AI', 'sales-igniter-live-chat-ai-chatbot-lite'), ''],
  ['assign_me', __('Assign to me', 'sales-igniter-live-chat-ai-chatbot-lite'), ''],
  ['snooze:0', __('Snooze for 1 hour', 'sales-igniter-live-chat-ai-chatbot-lite'), ''],
  ['snooze:2', __('Snooze until tomorrow 09:00', 'sales-igniter-live-chat-ai-chatbot-lite'), ''],
  ['snooze:reply', __('Snooze until they reply', 'sales-igniter-live-chat-ai-chatbot-lite'), ''],
];

function openConversation() {
  const parts = window.location.hash.replace(/^#\/?/, '').split('/');
  return parts[0] === 'inbox' && parts[2] ? parts[2] : null;
}

export function Palette() {
  const [open, setOpen] = useState(false);
  const [q, setQ] = useState('');
  const [found, setFound] = useState([]);
  const [at, setAt] = useState(0);
  const ref = useRef(null);
  const input = useRef(null);

  useEffect(() => {
    // capture phase: on this screen Ctrl+K is ours, not WordPress's own command palette
    const onKey = (e) => {
      if ((e.ctrlKey || e.metaKey) && !e.altKey && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        e.stopImmediatePropagation();
        setOpen((o) => !o);
      }
    };
    window.addEventListener('keydown', onKey, true);
    return () => window.removeEventListener('keydown', onKey, true);
  }, []);

  useEffect(() => {
    const el = ref.current;
    if (open && el && !el.open) {
      setQ('');
      setFound([]);
      setAt(0);
      el.showModal();
      window.setTimeout(() => input.current && input.current.focus(), 0);
    } else if (!open && el && el.open) {
      el.close();
    }
  }, [open]);

  useEffect(() => {
    const term = q.trim();
    if (!open || term.length < 2 || !can('silc_answer_chats')) {
      setFound([]);
      return undefined;
    }
    let gone = false;
    const t = window.setTimeout(async () => {
      try {
        const [a, b] = await Promise.all([api(`inbox?view=all&q=${encodeURIComponent(term)}`), api(`inbox?view=resolved&q=${encodeURIComponent(term)}`)]);
        if (!gone) {
          setFound([...a.conversations, ...b.conversations.filter((c) => !a.conversations.some((x) => x.id === c.id))].slice(0, 8));
        }
      } catch (e) {
        // nothing found
      }
    }, 200);
    return () => {
      gone = true;
      window.clearTimeout(t);
    };
  }, [q, open]);

  const term = q.trim().toLowerCase();
  const match = (text) => !term || text.toLowerCase().includes(term);
  const conv = openConversation();
  const items = [];
  if (conv && can('silc_answer_chats')) {
    ACTIONS.filter(([, text]) => match(text)).forEach(([id, text, key]) =>
      items.push({ key: `a:${id}`, group: __('This conversation', 'sales-igniter-live-chat-ai-chatbot-lite'), label: text, hint: key, icon: 'check', run: () => {
        const [action, arg] = id.split(':');
        window.dispatchEvent(new CustomEvent('silc:command', { detail: { action, preset: arg && arg !== 'reply' ? Number(arg) : 0, when: arg === 'reply' ? 'reply' : undefined } }));
      } })
    );
  }
  found.forEach((c) =>
    items.push({ key: `c:${c.id}`, group: __('Conversations', 'sales-igniter-live-chat-ai-chatbot-lite'), label: c.title, hint: c.customerPreview || c.preview || c.subject || '', icon: 'inbox', run: () => (window.location.hash = `#/inbox/${c.status === 'resolved' ? 'resolved' : 'all'}/${c.id}`) })
  );
  if (can('silc_answer_chats')) {
    inboxViews()
      .filter(([, text]) => match(__('Inbox', 'sales-igniter-live-chat-ai-chatbot-lite') + ' ' + text))
      .forEach(([id, text]) => items.push({ key: `v:${id}`, group: __('Inbox views', 'sales-igniter-live-chat-ai-chatbot-lite'), label: sprintf(/* translators: %s: the name of an inbox view, e.g. Mine */ __('Inbox: %s', 'sales-igniter-live-chat-ai-chatbot-lite'), text), icon: 'inbox', run: () => (window.location.hash = `#/inbox/${id}`) }));
  }
  list('palette.go')
    .map((item) => ({ ...item, label: typeof item.label === 'function' ? item.label() : item.label }))
    .filter((item) => can(item.cap) && match(item.label))
    .forEach((item) => items.push({ key: `s:${item.id}`, group: __('Go to', 'sales-igniter-live-chat-ai-chatbot-lite'), label: item.label, icon: item.icon, run: () => (window.location.hash = `#/${item.id}`) }));
  if (can('silc_manage_settings') && match(__('Setup checklist', 'sales-igniter-live-chat-ai-chatbot-lite'))) {
    items.push({ key: 's:setup', group: __('Go to', 'sales-igniter-live-chat-ai-chatbot-lite'), label: __('Setup checklist', 'sales-igniter-live-chat-ai-chatbot-lite'), icon: 'check', run: () => {
      window.location.hash = '#/inbox/all';
      window.dispatchEvent(new CustomEvent('silc:setup'));
    } });
  }
  const current = Math.min(at, Math.max(0, items.length - 1));
  const choose = (item) => {
    setOpen(false);
    if (item) item.run();
  };

  let lastGroup = '';
  return (
    <dialog
      ref={ref}
      className="silc-dialog silc-palette"
      aria-label={__('Go to or do', 'sales-igniter-live-chat-ai-chatbot-lite')}
      onClose={() => setOpen(false)}
      onClick={(e) => e.target === ref.current && setOpen(false)}
    >
      <div className="silc-palette__search">
        <Icon name="search" size={16} />
        <input
          ref={input}
          value={q}
          placeholder={__('Go to a screen, find a conversation, or act on this one', 'sales-igniter-live-chat-ai-chatbot-lite')}
          aria-label={_x('Search', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')}
          aria-controls="silc-palette-list"
          aria-activedescendant={items[current] ? `silc-pal-${current}` : undefined}
          onChange={(e) => {
            setQ(e.target.value);
            setAt(0);
          }}
          onKeyDown={(e) => {
            if (e.key === 'ArrowDown') {
              e.preventDefault();
              setAt((i) => Math.min(i + 1, items.length - 1));
            } else if (e.key === 'ArrowUp') {
              e.preventDefault();
              setAt((i) => Math.max(i - 1, 0));
            } else if (e.key === 'Enter') {
              e.preventDefault();
              choose(items[current]);
            }
          }}
        />
        <kbd>Esc</kbd>
      </div>
      <ul className="silc-palette__list" id="silc-palette-list" role="listbox">
        {items.length === 0 ? <li className="silc-palette__none">{__('Nothing found.', 'sales-igniter-live-chat-ai-chatbot-lite')}</li> : null}
        {items.map((item, i) => {
          const head = item.group !== lastGroup ? item.group : null;
          lastGroup = item.group;
          return (
            <li key={item.key} role="presentation">
              {head ? <p className="silc-palette__group">{head}</p> : null}
              <button
                type="button"
                id={`silc-pal-${i}`}
                role="option"
                aria-selected={i === current}
                className={i === current ? 'is-on' : ''}
                onMouseEnter={() => setAt(i)}
                onClick={() => choose(item)}
              >
                <Icon name={item.icon} size={15} />
                <span className="silc-palette__label">{item.label}</span>
                {item.hint ? <span className="silc-palette__hint">{item.hint}</span> : null}
              </button>
            </li>
          );
        })}
      </ul>
    </dialog>
  );
}
