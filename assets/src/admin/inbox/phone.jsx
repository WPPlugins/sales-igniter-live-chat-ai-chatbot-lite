// Phone numbers in the inbox (2026-12-08): a visitor's call-back request (with "Mark done") and a number the visitor
// typed in the chat, offered as "Save to contact" (never saved without an operator's click).
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { api, boot } from '../api';
import { Icon } from '../icons';
import { findPhone } from '../../widget/phone';

/** The first phone number the visitor wrote in this chat (their messages and the "gave the phone number" line). */
export function typedPhone(messages, country) {
  for (let i = messages.length - 1; i >= 0; i--) {
    const m = messages[i];
    const theirs = m.author === 'contact' || m.system === 'phone_given';
    if (theirs && m.text) {
      const found = findPhone(m.text, country || '');
      if (found) {
        return found;
      }
    }
  }
  return null;
}

export function PhoneBar({ conversation, contact, messages, onDone }) {
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState(null);
  const [saved, setSaved] = useState(null);
  const request = conversation.callbackRequest;
  const typed = contact && contact.id ? typedPhone(messages || [], boot.phoneCountry || '') : null;
  const offer = typed && typed !== (saved || contact.phone) ? typed : null;
  if (!request && !offer && !problem) {
    return null;
  }
  const done = async () => {
    setBusy(true);
    setProblem(null);
    try {
      onDone(await api(`conversations/${conversation.id}`, { method: 'PATCH', data: { callback: false } }));
    } catch (e) {
      setProblem((e && e.message) || __('That did not work. Please try again.', 'sales-igniter-live-chat-ai-chatbot-lite'));
    }
    setBusy(false);
  };
  const save = async () => {
    setBusy(true);
    setProblem(null);
    try {
      await api(`contacts/${contact.id}`, { method: 'PATCH', data: { phone: offer } });
      setSaved(offer);
      onDone({ conversation: { id: conversation.id }, contact: { phone: offer } });
    } catch (e) {
      setProblem((e && e.message) || __('Not saved.', 'sales-igniter-live-chat-ai-chatbot-lite'));
    }
    setBusy(false);
  };
  return (
    <div className="silc-phonebar">
      {request ? (
        <div className="silc-banner silc-banner--amber" role="status">
          <Icon name="phone" size={16} />
          <span className="silc-banner__text">
            <strong>{__('Call back requested', 'sales-igniter-live-chat-ai-chatbot-lite')}</strong>
            {request.phone ? (
              <>
                {' · '}
                <a href={'tel:' + request.phone}>{request.phone}</a>
              </>
            ) : null}
            {request.when ? ' · ' + sprintf(/* translators: %s: when the visitor would like the call, in their words */ __('Best time: %s', 'sales-igniter-live-chat-ai-chatbot-lite'), request.when) : null}
          </span>
          <button type="button" className="silc-btn silc-btn--secondary silc-btn--small" disabled={busy} onClick={done}>
            <Icon name="check" size={14} /> {__('Mark done', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </button>
        </div>
      ) : null}
      {offer ? (
        <div className="silc-banner silc-banner--grey">
          <Icon name="phone" size={16} />
          <span className="silc-banner__text">
            {sprintf(/* translators: %s: a phone number */ __('Phone number in this chat: %s', 'sales-igniter-live-chat-ai-chatbot-lite'), offer)}
          </span>
          <button type="button" className="silc-btn silc-btn--secondary silc-btn--small" disabled={busy} onClick={save}>
            {__('Save to contact', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </button>
        </div>
      ) : null}
      {problem ? (
        <p className="silc-alert silc-alert--red" role="alert">
          {problem}
        </p>
      ) : null}
    </div>
  );
}
