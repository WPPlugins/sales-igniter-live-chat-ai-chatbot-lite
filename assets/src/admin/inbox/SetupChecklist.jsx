// The setup checklist (PLAN §14.1 "Easy start", QA LC-QA-12): administrators see it in the inbox's empty pane
// until every required step is done or they hide it. Each step links to the screen that does it.
import { useEffect, useState } from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';
import { api, can } from '../api';
import { Icon } from '../icons';

export function SetupChecklist() {
  const [data, setData] = useState(null);
  // opened from the command palette: shown even when complete or hidden before
  const [forced, setForced] = useState(false);
  useEffect(() => {
    if (!can('silc_manage_settings')) return undefined;
    let gone = false;
    api('setup')
      .then((d) => !gone && setData(d))
      .catch(() => undefined);
    const onShow = () => {
      setForced(true);
      api('setup', { method: 'POST', data: { dismissed: false } }).then(setData).catch(() => undefined);
    };
    window.addEventListener('silc:setup', onShow);
    return () => {
      gone = true;
      window.removeEventListener('silc:setup', onShow);
    };
  }, []);
  if (!data || (!forced && (data.dismissed || data.complete))) return null;
  const hide = () => {
    setForced(false);
    api('setup', { method: 'POST', data: { dismissed: true } }).then(setData).catch(() => undefined);
  };
  return (
    <section className="silc-setup" aria-labelledby="silc-setup-title">
      <header className="silc-setup__head">
        <div>
          <h2 id="silc-setup-title">{__('Set up live chat', 'sales-igniter-live-chat-ai-chatbot-lite')}</h2>
          <p>
            {data.complete
              ? __('Every step that matters is done. The optional ones are still here when you want them.', 'sales-igniter-live-chat-ai-chatbot-lite')
              : sprintf(
                  /* translators: 1: how many steps are done, 2: how many steps there are */
                  __('%1$d of %2$d steps done. The chat already works with the defaults; these make it yours.', 'sales-igniter-live-chat-ai-chatbot-lite'),
                  data.requiredDone,
                  data.required
                )}
          </p>
        </div>
        <button type="button" className="silc-btn silc-btn--secondary silc-btn--small" onClick={hide}>
          {_x('Hide', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </button>
      </header>
      <div className="silc-setup__bar" aria-hidden="true">
        <span style={{ width: `${Math.round((data.requiredDone / Math.max(1, data.required)) * 100)}%` }} />
      </div>
      <ol className="silc-setup__list">
        {data.items.map((i) => (
          <li key={i.id} className={`silc-setup__item${i.done ? ' is-done' : ''}`}>
            <span className="silc-setup__mark" aria-hidden="true">
              {i.done ? <Icon name="check" size={14} /> : null}
            </span>
            <a href={i.link} className="silc-setup__link">
              <span className="silc-setup__title">
                {i.title}
                {i.optional ? <span className="silc-setup__opt">{__('Optional', 'sales-igniter-live-chat-ai-chatbot-lite')}</span> : null}
                <span className="screen-reader-text">{' ' + (i.done ? __('(done)', 'sales-igniter-live-chat-ai-chatbot-lite') : __('(to do)', 'sales-igniter-live-chat-ai-chatbot-lite'))}</span>
              </span>
              <span className="silc-setup__line">{i.line}</span>
            </a>
          </li>
        ))}
      </ol>
    </section>
  );
}
