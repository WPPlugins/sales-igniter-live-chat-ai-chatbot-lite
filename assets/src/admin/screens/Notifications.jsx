// Notifications, for every operator: sound and browser notifications in this browser. Extensions add their own cards
// through the slot `notifications.sections`.
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { api, boot, can } from '../api';
import { chime, setSound, soundOn } from '../notify';
import { Slot, label as text } from '../registry';

export function NotificationsScreen({ navigate }) {
  const [state, setState] = useState(null);
  const [error, setError] = useState(null);
  const [permission, setPermission] = useState('Notification' in window ? window.Notification.permission : 'unsupported');
  const [sound, setSoundState] = useState(soundOn);

  useEffect(() => {
    api('notifications').then(setState, (e) => {
      if (boot.notify) {
        setState(boot.notify);
      } else {
        setError(e.message || __('Could not load your notification settings.', 'sales-igniter-live-chat-ai-chatbot-lite'));
      }
    });
  }, []);

  const allowBrowser = async () => {
    try {
      setPermission(await window.Notification.requestPermission());
    } catch (e) {
      setPermission(window.Notification.permission);
    }
  };

  if (!state) {
    return (
      <div className="silc-page">
        {error ? <p className="silc-alert silc-alert--red">{error}</p> : <p className="silc-muted">{__('Loading…', 'sales-igniter-live-chat-ai-chatbot-lite')}</p>}
      </div>
    );
  }

  return (
    <div className="silc-page">
      <header className="silc-page__head">
        <div>
          <h1 className="silc-page__title">{__('Notifications', 'sales-igniter-live-chat-ai-chatbot-lite')}</h1>
          <p className="silc-page__kicker">{text('notifications.kicker')}</p>
        </div>
      </header>

      <section className="silc-card silc-form__section">
        <h2 className="silc-card__title">{__('In this browser', 'sales-igniter-live-chat-ai-chatbot-lite')}</h2>
        <div className="silc-notify__row">
          <span className="silc-inline-switch">
            <button
              type="button"
              role="switch"
              aria-checked={sound}
              aria-labelledby="silc-notify-sound"
              className={`silc-switch${sound ? ' is-on' : ''}`}
              disabled={!state.sound}
              onClick={() => {
                setSound(!sound);
                setSoundState(!sound);
                if (!sound) {
                  chime();
                }
              }}
            >
              <i />
            </button>
            <span id="silc-notify-sound">{__('Play a sound for new messages', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
          </span>
          {!state.sound ? <span className="silc-muted silc-small">{__('Sounds are turned off for the whole team.', 'sales-igniter-live-chat-ai-chatbot-lite')}</span> : null}
        </div>
        <div className="silc-notify__row">
          <div>
            <b>{__('Browser notifications', 'sales-igniter-live-chat-ai-chatbot-lite')}</b>
            <p className="silc-muted silc-small">{__('While the live chat is open in a tab you are not looking at.', 'sales-igniter-live-chat-ai-chatbot-lite')}</p>
          </div>
          {!state.browser ? (
            <span className="silc-muted silc-small">{__('Turned off for the whole team.', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
          ) : permission === 'granted' ? (
            <span className="silc-pill silc-pill--green">{__('Allowed', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
          ) : permission === 'denied' ? (
            <span className="silc-pill silc-pill--red">{__("Blocked in this browser's site settings", 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
          ) : permission === 'unsupported' ? (
            <span className="silc-muted silc-small">{__('This browser has no notifications.', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
          ) : (
            <button type="button" className="silc-btn silc-btn--secondary silc-btn--small" onClick={allowBrowser}>
              {__('Allow notifications', 'sales-igniter-live-chat-ai-chatbot-lite')}
            </button>
          )}
        </div>
      </section>

      <Slot name="notifications.sections" navigate={navigate} />
      {can('silc_manage_settings') ? (
        <p className="silc-muted">
          {text('notifications.team')}{' '}
          <a
            href="#/settings/notifications"
            onClick={(e) => {
              e.preventDefault();
              navigate('settings/notifications');
            }}
          >
            {__('Settings → Notifications', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </a>
          .
        </p>
      ) : null}
    </div>
  );
}
