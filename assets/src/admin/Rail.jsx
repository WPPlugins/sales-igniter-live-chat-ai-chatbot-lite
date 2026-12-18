import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';
import { boot } from './api';
import { Icon } from './icons';
import { Slot, label, list } from './registry';

const STATUS = {
  online: _x('Online', 'availability', 'sales-igniter-live-chat-ai-chatbot-lite'),
  away: _x('Away', 'availability', 'sales-igniter-live-chat-ai-chatbot-lite'),
  offline: _x('Offline', 'availability', 'sales-igniter-live-chat-ai-chatbot-lite'),
};

export function Rail({ active, navigate, badges = {}, presence = null, onPresence }) {
  const user = boot.user || {};
  return (
    <nav className="silc-rail" aria-label={__('Live chat', 'sales-igniter-live-chat-ai-chatbot-lite')}>
      <div className="silc-rail__logo" title={sprintf(/* translators: %s: the plugin's version number */ __('Live chat %s', 'sales-igniter-live-chat-ai-chatbot-lite'), boot.version || '')}>
        <Icon name="widget" size={22} strokeWidth={2.2} />
      </div>
      <Slot name="rail.top" />
      <ul className="silc-rail__items">
        {list('screen')
          .filter((item) => !item.rail || item.rail())
          .map((item) => (
            <li key={item.id}>
              <a
                href={`#/${item.id}`}
                className={active === item.id ? 'is-on' : ''}
                aria-current={active === item.id ? 'page' : undefined}
                aria-label={badges[item.id] ? sprintf(/* translators: 1: a screen's name, 2: how many unread chats */ __('%1$s (%2$d unread)', 'sales-igniter-live-chat-ai-chatbot-lite'), item.title, badges[item.id]) : item.title}
                title={item.title}
                onClick={(e) => {
                  e.preventDefault();
                  navigate(item.id);
                }}
              >
                <Icon name={item.icon} size={20} />
                {badges[item.id] ? <span className="silc-badge">{badges[item.id] > 99 ? '99+' : badges[item.id]}</span> : null}
              </a>
            </li>
          ))}
      </ul>
      <div className="silc-rail__foot">
        <a href={boot.adminUrl} className="silc-rail__back" aria-label={__('Back to WordPress', 'sales-igniter-live-chat-ai-chatbot-lite')} title={__('Back to WordPress', 'sales-igniter-live-chat-ai-chatbot-lite')}>
          <Icon name="back" size={20} />
        </a>
        <PresenceMenu user={user} presence={presence} onPresence={onPresence} navigate={navigate} />
      </div>
    </nav>
  );
}

function PresenceMenu({ user, presence, onPresence, navigate }) {
  const [open, setOpen] = useState(false);
  const box = useRef(null);
  const status = presence ? presence.status : 'offline';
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
    <div className="silc-presence" ref={box} onKeyDown={(e) => e.key === 'Escape' && setOpen(false)}>
      <button
        type="button"
        className="silc-presence__btn"
        aria-haspopup="menu"
        aria-expanded={open}
        aria-label={sprintf(/* translators: 1: the person's name, 2: their availability (Online, Away, Offline) */ __('%1$s: %2$s. Change availability', 'sales-igniter-live-chat-ai-chatbot-lite'), user.name || __('You', 'sales-igniter-live-chat-ai-chatbot-lite'), STATUS[status] || status)}
        title={`${user.name || ''} · ${STATUS[status] || status}`}
        onClick={() => setOpen((o) => !o)}
      >
        <span className="silc-avatar silc-avatar--rail">
          {user.avatar ? <img src={user.avatar} alt="" width="36" height="36" /> : (user.name || '?').slice(0, 1)}
        </span>
        <i className={`silc-dot silc-dot--${status} silc-presence__dot`} aria-hidden="true" />
      </button>
      {open ? (
        <div className="silc-presence__menu" role="menu">
          <p className="silc-presence__name">{user.name}</p>
          {[
            [true, _x('Online', 'availability', 'sales-igniter-live-chat-ai-chatbot-lite'), __('Chats can come to you.', 'sales-igniter-live-chat-ai-chatbot-lite')],
            [false, _x('Offline', 'availability', 'sales-igniter-live-chat-ai-chatbot-lite'), label('presence.offline')],
          ].map(([on, label, line]) => (
            <button
              key={label}
              type="button"
              role="menuitemradio"
              aria-checked={Boolean(presence && presence.online) === on}
              onClick={() => {
                setOpen(false);
                if (onPresence) {
                  onPresence(on);
                }
              }}
            >
              <i className={`silc-dot silc-dot--${on ? 'online' : 'offline'}`} aria-hidden="true" />
              <span>
                <b>{label}</b>
                <span className="silc-muted">{line}</span>
              </span>
            </button>
          ))}
          {presence && presence.online && presence.status === 'away' ? <p className="silc-muted silc-presence__note">{__('You are away: no activity for a while.', 'sales-igniter-live-chat-ai-chatbot-lite')}</p> : null}
          <button
            type="button"
            role="menuitem"
            className="silc-presence__link"
            onClick={() => {
              setOpen(false);
              navigate('notifications');
            }}
          >
            <Icon name="bell" size={16} />
            <span>{label('notifications.link')}</span>
          </button>
        </div>
      ) : null}
    </div>
  );
}
