// Contacts: everyone we know (named, with an email, or who chatted), searchable; a row opens the profile.
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, _x, sprintf } from '@wordpress/i18n';
import { api, can } from '../api';
import { Icon } from '../icons';
import { Avatar } from '../inbox/ListPane';
import { ago } from '../inbox/format';
import { Slot, add, label as text, list } from '../registry';
import { ProfileScreen } from './Profile';

add('contact.filter', { id: 'all', order: 10, label: __('All', 'sales-igniter-live-chat-ai-chatbot-lite') });
add('contact.filter', { id: 'known', order: 20, label: __('Known', 'sales-igniter-live-chat-ai-chatbot-lite') });
add('contact.filter', { id: 'online', order: 30, label: () => text('presence.here') });
add('contact.filter', { id: 'blocked', order: 40, label: _x('Blocked', 'contact status', 'sales-igniter-live-chat-ai-chatbot-lite') });
// 2.0.6: records whose email another record has too; staff who may merge only
add('contact.filter', { id: 'duplicates', order: 50, label: __('Possible duplicates', 'sales-igniter-live-chat-ai-chatbot-lite'), when: () => can('silc_manage_chats') });

// columns between the person and the last ones: { id, order, head, cell(contact) }
add('contact.column', { id: 'conversations', order: 30, head: __('Conversations', 'sales-igniter-live-chat-ai-chatbot-lite'), cell: (c) => c.conversations });
add('contact.column', { id: 'lastSeen', order: 40, head: __('Last seen', 'sales-igniter-live-chat-ai-chatbot-lite'), cell: (c) => (c.online ? __('Now', 'sales-igniter-live-chat-ai-chatbot-lite') : c.lastSeenAt ? ago(c.lastSeenAt) : <span className="silc-muted">{__('Never', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>) });

export function ContactsScreen({ route, navigate }) {
  if (route[1]) {
    return <ProfileScreen id={route[1]} tab={route[2] || 'overview'} navigate={navigate} />;
  }
  return <ContactList navigate={navigate} />;
}

function ContactList({ navigate }) {
  const [q, setQ] = useState('');
  const [query, setQuery] = useState('');
  const [filter, setFilter] = useState('all');
  const [page, setPage] = useState(1);
  const [data, setData] = useState(null);
  const [error, setError] = useState(null);
  const req = useRef(0);

  useEffect(() => {
    const t = window.setTimeout(() => {
      setQuery(q.trim());
      setPage(1);
    }, 250);
    return () => window.clearTimeout(t);
  }, [q]);

  useEffect(() => {
    const id = ++req.current;
    const params = new URLSearchParams({ filter, page: String(page) });
    if (query) {
      params.set('q', query);
    }
    api('contacts?' + params.toString())
      .then((res) => id === req.current && (setData(res), setError(null)))
      .catch((e) => id === req.current && setError((e && e.message) || __('The contacts could not be loaded.', 'sales-igniter-live-chat-ai-chatbot-lite')));
  }, [query, filter, page]);

  return (
    <div className="silc-page silc-page--wide">
      <div className="silc-page__head">
        <div>
          <h1 className="silc-page__title">{__('Contacts', 'sales-igniter-live-chat-ai-chatbot-lite')}</h1>
          <p className="silc-page__kicker">{text('contacts.kicker')}</p>
        </div>
      </div>
      <div className="silc-contacts__bar">
        <label className="silc-search">
          <Icon name="search" size={16} />
          <span className="silc-visually-hidden">{__('Search contacts', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
          <input type="search" value={q} placeholder={__('Name, email or company', 'sales-igniter-live-chat-ai-chatbot-lite')} onChange={(e) => setQ(e.target.value)} />
        </label>
        <div className="silc-tabs" role="tablist" aria-label={_x('Show', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')}>
          {list('contact.filter').map((f) => (
            <button
              key={f.id}
              type="button"
              role="tab"
              aria-selected={filter === f.id}
              className={`silc-tab${filter === f.id ? ' is-on' : ''}`}
              onClick={() => {
                setFilter(f.id);
                setPage(1);
              }}
            >
              {typeof f.label === 'function' ? f.label() : f.label}
            </button>
          ))}
        </div>
      </div>
      {error ? <p className="silc-alert silc-alert--red">{error}</p> : null}
      <div className="silc-card">
        {!data ? (
          <p className="silc-muted silc-pad">{__('Loading…', 'sales-igniter-live-chat-ai-chatbot-lite')}</p>
        ) : data.contacts.length === 0 ? (
          <div className="silc-empty silc-empty--small">
            <span className="silc-empty__icon">
              <Icon name="users" size={22} />
            </span>
            <p className="silc-empty__line">{query
                ? sprintf(/* translators: %s: what the person typed in the search box */ __('Nobody matches “%s”.', 'sales-igniter-live-chat-ai-chatbot-lite'), query)
                : __('No one here yet. People appear once they chat or sign in.', 'sales-igniter-live-chat-ai-chatbot-lite')}</p>
          </div>
        ) : (
          <div className="silc-table-wrap">
            <table className="silc-table silc-table--rows">
              <thead>
                <tr>
                  <th scope="col">{__('Person', 'sales-igniter-live-chat-ai-chatbot-lite')}</th>
                  {list('contact.column').map((col) => (
                    <th key={col.id} scope="col">
                      {col.head}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {data.contacts.map((c) => (
                  <tr key={c.id} onClick={() => navigate(`contacts/${c.id}`)}>
                    <td>
                      <div className="silc-who">
                        <Avatar initials={c.initials} tone={c.tone} size={34} />
                        <div className="silc-who__text">
                          <a
                            href={`#/contacts/${c.id}`}
                            className="silc-who__name"
                            onClick={(e) => e.stopPropagation()}
                          >
                            {c.label}
                          </a>
                          <span className="silc-muted silc-small">{[c.name ? c.email : null, c.company].filter(Boolean).join(' · ')}</span>
                        </div>
                        <span className="silc-who__pills">
                          {c.online ? <span className="silc-pill silc-pill--green">{_x('Online', 'availability', 'sales-igniter-live-chat-ai-chatbot-lite')}</span> : null}
                          <Slot name="contact.rowPill" contact={c} />
                          {c.blocked ? <span className="silc-pill silc-pill--red">{_x('Blocked', 'contact status', 'sales-igniter-live-chat-ai-chatbot-lite')}</span> : null}
                        </span>
                      </div>
                    </td>
                    {list('contact.column').map((col) => (
                      <td key={col.id}>{col.cell(c)}</td>
                    ))}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
      {data && data.pages > 1 ? (
        <div className="silc-pager">
          <button type="button" className="silc-btn silc-btn--secondary silc-btn--small" disabled={page <= 1} onClick={() => setPage(page - 1)}>
            {_x('Previous', 'pagination', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </button>
          <span className="silc-muted">
            {sprintf(
              /* translators: 1: the current page number, 2: the number of pages, 3: the number of people */
              _n('Page %1$d of %2$d · %3$d person', 'Page %1$d of %2$d · %3$d people', data.total, 'sales-igniter-live-chat-ai-chatbot-lite'),
              page,
              data.pages,
              data.total
            )}
          </span>
          <button type="button" className="silc-btn silc-btn--secondary silc-btn--small" disabled={page >= data.pages} onClick={() => setPage(page + 1)}>
            {_x('Next', 'pagination', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </button>
        </div>
      ) : null}
    </div>
  );
}
