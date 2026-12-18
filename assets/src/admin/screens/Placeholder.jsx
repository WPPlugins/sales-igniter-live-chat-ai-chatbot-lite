import { __ } from '@wordpress/i18n';
import { Icon } from '../icons';

/** An empty state (house guide): an Ember icon, a title, one line naming what will appear. */
export function Placeholder({ icon = 'inbox', title, line = __('Nothing to show here yet.', 'sales-igniter-live-chat-ai-chatbot-lite'), action }) {
  return (
    <div className="silc-empty">
      <span className="silc-empty__icon">
        <Icon name={icon} size={28} />
      </span>
      <h2 className="silc-empty__title">{title}</h2>
      <p className="silc-empty__line">{line}</p>
      {action || null}
    </div>
  );
}
