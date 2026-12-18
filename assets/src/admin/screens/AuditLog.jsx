// Settings → Audit log (QA LC-QA-26): who exported or deleted a person or a conversation, merged or blocked someone, or
// changed rules. Newest first; rows hold ids, never personal data.
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { api } from '../api';
import { label as text } from '../registry';

const when = (at) => (at ? new Date(at).toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' }) : '');

export function AuditLog() {
  const [entries, setEntries] = useState(null);
  const [more, setMore] = useState(false);
  const [error, setError] = useState(null);
  const load = (before = 0) =>
    api(`audit?limit=50${before ? `&before=${before}` : ''}`)
      .then((res) => {
        setEntries((list) => (before && list ? [...list, ...res.entries] : res.entries));
        setMore(res.more);
      })
      .catch((e) => setError((e && e.message) || __('The audit log could not be read.', 'sales-igniter-live-chat-ai-chatbot-lite')));
  useEffect(() => {
    load();
  }, []);
  return (
    <section className="silc-card silc-form__section">
      <h2 className="silc-card__title">{__('Audit log', 'sales-igniter-live-chat-ai-chatbot-lite')}</h2>
      <p className="silc-help">{text('audit.help')}</p>
      {error ? <p className="silc-alert silc-alert--red">{error}</p> : null}
      {entries === null && !error ? <p className="silc-muted">{__('Loading…', 'sales-igniter-live-chat-ai-chatbot-lite')}</p> : null}
      {entries && !entries.length ? <p className="silc-muted">{__('Nothing logged yet.', 'sales-igniter-live-chat-ai-chatbot-lite')}</p> : null}
      {entries && entries.length ? (
        <div className="silc-table-wrap">
          <table className="silc-table silc-audit">
            <thead>
              <tr>
                <th scope="col">{__('When', 'sales-igniter-live-chat-ai-chatbot-lite')}</th>
                <th scope="col">{__('Who', 'sales-igniter-live-chat-ai-chatbot-lite')}</th>
                <th scope="col">{__('What', 'sales-igniter-live-chat-ai-chatbot-lite')}</th>
                <th scope="col">{__('Details', 'sales-igniter-live-chat-ai-chatbot-lite')}</th>
              </tr>
            </thead>
            <tbody>
              {entries.map((e) => (
                <tr key={e.id}>
                  <td className="silc-nowrap">{when(e.at)}</td>
                  <td>{e.user.name}</td>
                  <td>{e.link ? <a href={e.link}>{e.label}</a> : e.label}</td>
                  <td className="silc-muted silc-small">{e.details}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : null}
      {more ? (
        <button type="button" className="silc-btn silc-btn--secondary silc-btn--small" onClick={() => load(entries[entries.length - 1].id)}>
          {__('Show older', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </button>
      ) : null}
    </section>
  );
}
