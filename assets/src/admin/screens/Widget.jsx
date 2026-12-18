// Widget: "Look and texts" with a live preview that follows the unsaved values. Extensions add tabs through the list
// `widget.tab`: { id, order, label, owns(field) (the settings that tab shows), component({ fields }) }.
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { DocsLink } from '../components/DocsLink';
import { Icon } from '../icons';
import { add, label as text, list } from '../registry';
import { SettingsForm, loadSchema } from './SettingsScreen';

export function WidgetScreen({ route, navigate }) {
  const [schema, setSchema] = useState(null);
  const [error, setError] = useState(null);
  const tabs = list('widget.tab');
  const tab = tabs.find((x) => x.id === route[1]) || tabs[0];
  useEffect(() => {
    loadSchema().then(setSchema, (e) => setError(e.message || __('Could not load the settings.', 'sales-igniter-live-chat-ai-chatbot-lite')));
  }, []);
  if (error) {
    return <div className="silc-page"><p className="silc-alert silc-alert--red">{error}</p></div>;
  }
  if (!schema) {
    return <div className="silc-page"><p className="silc-muted">{__('Loading…', 'sales-igniter-live-chat-ai-chatbot-lite')}</p></div>;
  }
  const fields = schema.fields.filter((f) => f.screen === 'widget');
  const mine = tab.owns ? fields.filter(tab.owns) : fields.filter((f) => !tabs.some((x) => x.owns && x.owns(f)));
  return (
    <div className="silc-page silc-page--wide">
      <header className="silc-page__head">
        <div>
          <h1 className="silc-page__title">{__('Widget', 'sales-igniter-live-chat-ai-chatbot-lite')}</h1>
          <p className="silc-page__kicker">{text('widget.kicker')}</p>
        </div>
        <DocsLink doc="widget" name={__('Widget', 'sales-igniter-live-chat-ai-chatbot-lite')} />
      </header>
      {tabs.length > 1 ? (
        <nav className="silc-tabs" aria-label={__('Widget sections', 'sales-igniter-live-chat-ai-chatbot-lite')}>
          {tabs.map((x) => (
            <a
              key={x.id}
              href={`#/widget/${x.id}`}
              className={`silc-tab${x.id === tab.id ? ' is-on' : ''}`}
              aria-current={x.id === tab.id ? 'page' : undefined}
              onClick={(e) => {
                e.preventDefault();
                navigate(`widget/${x.id}`);
              }}
            >
              {x.label}
            </a>
          ))}
        </nav>
      ) : null}
      <tab.component key={tab.id} fields={mine} />
    </div>
  );
}

/** A drawing of the widget with the unsaved values (no network, no real widget). */
function Preview({ values }) {
  const accent = values['widget.accent'] || '#F85112';
  const header = values['widget.header'] || '#10243D';
  const left = values['widget.position'] === 'left';
  const label = (values['widget.launcher_label'] || '').trim();
  return (
    <div className="silc-wpreview" aria-label={__('Preview', 'sales-igniter-live-chat-ai-chatbot-lite')}>
      <p className="silc-field__label">{__('Preview', 'sales-igniter-live-chat-ai-chatbot-lite')}</p>
      <div className={`silc-wpreview__stage${left ? ' is-left' : ''}`}>
        {values['widget.enabled'] === false ? <p className="silc-wpreview__off">{__('The chat is hidden on the site.', 'sales-igniter-live-chat-ai-chatbot-lite')}</p> : null}
        <div className="silc-wpreview__panel">
          <div className="silc-wpreview__head" style={{ background: header }}>
            <strong>{values['widget.title']}</strong>
            <span>{values['widget.reply_time']}</span>
            {values['widget.show_team'] ? (
              <span className="silc-wpreview__team">
                <i>PR</i>
                <i>SM</i>
                <em>{__('Priya and Sam are online', 'sales-igniter-live-chat-ai-chatbot-lite')}</em>
              </span>
            ) : null}
          </div>
          <div className="silc-wpreview__body">
            {/* as the visitor sees it: their own message on the right in the header colour, the team's on the left */}
            <p className="silc-wpreview__bubble is-mine" style={{ background: header }}>
              {__('Hi! Do you have a WooCommerce version?', 'sales-igniter-live-chat-ai-chatbot-lite')}
            </p>
            <p className="silc-wpreview__bubble">{__('Yes, it works with WooCommerce 9 and later.', 'sales-igniter-live-chat-ai-chatbot-lite')}</p>
            {values['csat.enabled'] ? (
              <div className="silc-wpreview__csat">
                <span>{values['csat.question']}</span>
                <span className="silc-wpreview__thumbs">
                  <Icon name="thumbup" size={14} />
                  <Icon name="thumbdown" size={14} />
                </span>
              </div>
            ) : null}
          </div>
        </div>
        <div className="silc-wpreview__launcher">
          {label ? <span className="silc-wpreview__label">{label}</span> : null}
          <span className="silc-wpreview__ball" style={{ background: accent }}>
            <Icon name="inbox" size={20} />
          </span>
        </div>
      </div>
      <p className="silc-muted silc-small">{values['widget.phones'] === false ? __('Hidden on phones.', 'sales-igniter-live-chat-ai-chatbot-lite') : __('Also on phones (full screen when open).', 'sales-igniter-live-chat-ai-chatbot-lite')}</p>
    </div>
  );
}

function LookTab({ fields }) {
  return <SettingsForm screen="widget" fields={fields} aside={(values) => <Preview values={values} />} />;
}

add('widget.tab', { id: 'look', order: 10, label: __('Look and texts', 'sales-igniter-live-chat-ai-chatbot-lite'), component: LookTab });
