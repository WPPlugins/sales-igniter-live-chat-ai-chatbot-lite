// A person (mockup Profile): who they are and their conversations.
import { createInterpolateElement, useEffect, useState } from '@wordpress/element';
import { __, _n, _x, sprintf } from '@wordpress/i18n';
import { api, can } from '../api';
import { Icon } from '../icons';
import { Avatar } from '../inbox/ListPane';
import { agoKind, statePill } from '../inbox/format';
import { Dialog } from '../components/Dialog';
import { date } from '../people/format';
import { applyFilters, label as text, useParts } from '../registry';

/** The visitor's answer in the widget's chat terms dialog (2026-10-12). */
function termsLine(consent) {
  if (!consent || !consent.terms) {
    return __('No answer', 'sales-igniter-live-chat-ai-chatbot-lite');
  }
  const at = consent.termsAt ? date(consent.termsAt) : null;
  if (consent.terms === 'agreed') {
    return at ? sprintf(/* translators: %s: a date */ __('Agreed · %s', 'sales-igniter-live-chat-ai-chatbot-lite'), at) : __('Agreed', 'sales-igniter-live-chat-ai-chatbot-lite');
  }
  if (consent.terms === 'chat') {
    return at ? sprintf(/* translators: %s: a date */ __('Agreed by starting a chat · %s', 'sales-igniter-live-chat-ai-chatbot-lite'), at) : __('Agreed by starting a chat', 'sales-igniter-live-chat-ai-chatbot-lite');
  }
  if (consent.terms === 'withdrawn') {
    return at ? sprintf(/* translators: %s: a date */ __('Withdrawn · %s', 'sales-igniter-live-chat-ai-chatbot-lite'), at) : __('Withdrawn', 'sales-igniter-live-chat-ai-chatbot-lite');
  }
  return consent.terms;
}

export function firstName(p) {
  const n = (p.name || '').trim();
  return n ? n.split(/\s+/)[0] : _x('them', 'pronoun for a person with no name', 'sales-igniter-live-chat-ai-chatbot-lite');
}

function convLine(c) {
  const [label] = statePill({ status: c.status, handler: c.handler, assignee: c.assignee ? { name: c.assignee } : null }, 0);
  const who =
    c.ai && c.assignee
      ? sprintf(/* translators: %s: a team member's name */ __('AI, then %s', 'sales-igniter-live-chat-ai-chatbot-lite'), c.assignee)
      : c.assignee || (c.ai ? __('AI', 'sales-igniter-live-chat-ai-chatbot-lite') : null);
  const parts = [
    agoKind(c.lastMessageAt) === 'now' ? __('Today', 'sales-igniter-live-chat-ai-chatbot-lite') : date(c.lastMessageAt, false),
    applyFilters('contact.channel', _x('chat', 'channel a conversation came in on', 'sales-igniter-live-chat-ai-chatbot-lite'), c),
    c.status === 'resolved'
      ? who
      : c.status === 'open' && c.handler === 'ai'
        ? __('AI answering', 'sales-igniter-live-chat-ai-chatbot-lite')
        : sprintf(/* translators: %d: the number of messages */ _n('%d message', '%d messages', c.messages, 'sales-igniter-live-chat-ai-chatbot-lite'), c.messages),
  ];
  return {
    label: c.status === 'resolved' ? (c.ai && !c.assignee ? __('Resolved by AI', 'sales-igniter-live-chat-ai-chatbot-lite') : _x('Resolved', 'conversation status', 'sales-igniter-live-chat-ai-chatbot-lite')) : label,
    meta: parts.filter(Boolean).join(' · '),
  };
}

/**
 * Extensions give parts through the slot `contact`: each `use({ id, p, load, go, navigate })` may return (p is null while
 * the person loads) `tabs()` ({ id, order, label, n } each), `tabBody(tab)`, `detailRows()` ([label, value] each) and the
 * outlets headPills, metaStart, actions, statsStart, statsEnd, overviewStart, overviewEnd, sideStart, sideAfterDetails,
 * privacyRows and dialogs.
 */
export function ProfileScreen({ id, tab, navigate }) {
  const [p, setP] = useState(null);
  const [error, setError] = useState(null);
  const [dialog, setDialog] = useState(null);
  const [mergeWith, setMergeWith] = useState(null);
  const [menu, setMenu] = useState(false);
  const go = (t) => navigate(`contacts/${id}${t && t !== 'overview' ? '/' + t : ''}`);

  const load = () =>
    api(`contacts/${id}`)
      .then((res) => {
        setP(res.contact);
        setError(null);
        if (res.contact.id !== id) {
          navigate(`contacts/${res.contact.id}`); // merged into someone else
        }
      })
      .catch((e) => setError((e && e.message) || __('This person could not be loaded.', 'sales-igniter-live-chat-ai-chatbot-lite')));

  useEffect(() => {
    setP(null);
    load();
  }, [id]);

  const parts = useParts('contact', { id, p, load, go, navigate });

  if (error) {
    return (
      <div className="silc-page">
        <a href="#/contacts" className="silc-back">
          <Icon name="back" size={15} /> {__('Contacts', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </a>
        <p className="silc-alert silc-alert--red">{error}</p>
      </div>
    );
  }
  if (!p) {
    return <div className="silc-page silc-muted">{__('Loading…', 'sales-igniter-live-chat-ai-chatbot-lite')}</div>;
  }

  const tabs = [
    { id: 'overview', order: 10, label: __('Overview', 'sales-igniter-live-chat-ai-chatbot-lite'), n: null },
    { id: 'conversations', order: 20, label: __('Conversations', 'sales-igniter-live-chat-ai-chatbot-lite'), n: p.stats.conversations },
    ...parts.run('tabs').flat(),
  ].sort((a, b) => a.order - b.order);
  const current = tabs.some((t) => t.id === tab) ? tab : 'overview';
  const manage = can('silc_manage_chats');

  return (
    <div className="silc-page silc-page--wide silc-profile-page">
      <a href="#/contacts" className="silc-back">
        <Icon name="back" size={15} /> {__('Contacts', 'sales-igniter-live-chat-ai-chatbot-lite')}
      </a>
      <div className="silc-person">
        <Avatar initials={p.initials} tone={p.tone} size={64} />
        <div className="silc-person__text">
          <div className="silc-person__line">
            <h1 className="silc-page__title">{p.label}</h1>
            {p.online ? <span className="silc-pill silc-pill--green">{text('presence.here')}</span> : null}
            {parts.nodes('headPills')}
            {p.blocked ? <span className="silc-pill silc-pill--red">{_x('Blocked', 'contact status', 'sales-igniter-live-chat-ai-chatbot-lite')}</span> : null}
          </div>
          <p className="silc-person__meta">
            {p.email ? (
              <span>
                {p.email}
                {p.emailVerified ? (
                  <span className="silc-verified" title={__('Email verified', 'sales-igniter-live-chat-ai-chatbot-lite')}>
                    <Icon name="check" size={13} strokeWidth={2.6} />
                    <span className="silc-visually-hidden">{__('verified', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
                  </span>
                ) : (
                  <span className="silc-muted"> {__('(not verified)', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
                )}
              </span>
            ) : (
              <span className="silc-muted">{__('No email yet', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
            )}
            {p.wpUser ? (
              <span>
                {createInterpolateElement(
                  /* translators: <id/>: the user's number, a link to their profile when it can be opened */ __('WordPress user <id/>', 'sales-igniter-live-chat-ai-chatbot-lite'),
                  {
                    id: p.wpUser.editUrl ? (
                      <a href={p.wpUser.editUrl} target="_blank" rel="noopener noreferrer">
                        #{p.wpUser.id}
                      </a>
                    ) : (
                      <>#{p.wpUser.id}</>
                    ),
                  }
                )}
              </span>
            ) : null}
          </p>
          <p className="silc-person__meta silc-muted">
            {parts.nodes('metaStart')}
            <span>{sprintf(/* translators: %s: a date */ __('First seen %s', 'sales-igniter-live-chat-ai-chatbot-lite'), date(p.firstSeenAt))}</span>
            {!p.online && p.lastSeenAt ? (
              <span>
                {ago(p.lastSeenAt).match(/^\d/)
                  ? sprintf(/* translators: %s: how long ago, such as 5m or 2h */ __('Last seen %s ago', 'sales-igniter-live-chat-ai-chatbot-lite'), ago(p.lastSeenAt))
                  : sprintf(/* translators: %s: how long ago, such as now */ __('Last seen %s', 'sales-igniter-live-chat-ai-chatbot-lite'), ago(p.lastSeenAt))}
              </span>
            ) : null}
          </p>
        </div>
        <div className="silc-person__actions">
          {parts.nodes('actions')}
          <div className="silc-menu">
            <button type="button" className="silc-ibtn" aria-label={_x('More', 'button', 'sales-igniter-live-chat-ai-chatbot-lite')} aria-expanded={menu} onClick={() => setMenu(!menu)}>
              <Icon name="more" size={18} />
            </button>
            {menu ? (
              <div className="silc-menu__list" role="menu">
                <button type="button" role="menuitem" onClick={() => (setMenu(false), setDialog('edit'))}>
                  <Icon name="edit" size={15} /> {__('Edit details', 'sales-igniter-live-chat-ai-chatbot-lite')}
                </button>
                {manage ? (
                  <button type="button" role="menuitem" onClick={() => (setMenu(false), setMergeWith(null), setDialog('merge'))}>
                    <Icon name="merge" size={15} /> {__('Merge with another person', 'sales-igniter-live-chat-ai-chatbot-lite')}
                  </button>
                ) : null}
                {manage ? (
                  <button
                    type="button"
                    role="menuitem"
                    onClick={async () => {
                      setMenu(false);
                      const res = await api(`contacts/${p.id}/${p.blocked ? 'unblock' : 'block'}`, { method: 'POST' }).catch(() => null);
                      if (res) {
                        setP(res.contact);
                      }
                    }}
                  >
                    <Icon name="ban" size={15} /> {p.blocked ? _x('Unblock', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite') : _x('Block', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')}
                  </button>
                ) : null}
                {can('silc_export_contacts') ? (
                  <button
                    type="button"
                    role="menuitem"
                    onClick={async () => {
                      setMenu(false);
                      const res = await api(`contacts/${p.id}/export`).catch(() => null);
                      if (res) {
                        const blob = new Blob([JSON.stringify(res, null, 2)], { type: 'application/json' });
                        const a = document.createElement('a');
                        a.href = URL.createObjectURL(blob);
                        a.download = `person-${p.id}.json`;
                        document.body.appendChild(a);
                        a.click();
                        a.remove();
                        window.setTimeout(() => URL.revokeObjectURL(a.href), 2000);
                      }
                    }}
                  >
                    <Icon name="download" size={15} /> {__('Export data', 'sales-igniter-live-chat-ai-chatbot-lite')}
                  </button>
                ) : null}
                {can('silc_export_contacts') ? (
                  <button type="button" role="menuitem" className="silc-danger" onClick={() => (setMenu(false), setDialog('erase'))}>
                    <Icon name="trash" size={15} /> {__('Delete person', 'sales-igniter-live-chat-ai-chatbot-lite')}
                  </button>
                ) : null}
              </div>
            ) : null}
          </div>
        </div>
      </div>

      {manage && p.sameEmail && p.sameEmail.length
        ? p.sameEmail.map((o) => (
            <div key={o.id} className="silc-alert silc-alert--amber silc-same-email" role="status">
              <span>
                {createInterpolateElement(
                  /* translators: <person/>: a person's name, as a link */ __('Same email as <person/>. Merge?', 'sales-igniter-live-chat-ai-chatbot-lite'),
                  { person: <a href={`#/contacts/${o.id}`}>{o.label}</a> }
                )}
              </span>
              <button type="button" className="silc-btn silc-btn--secondary silc-btn--small" onClick={() => (setMergeWith(o), setDialog('merge'))}>
                <Icon name="merge" size={14} /> {_x('Merge…', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')}
              </button>
            </div>
          ))
        : null}

      <div className="silc-tabs silc-profile-tabs" role="tablist">
        {tabs.map((t) => (
          <button key={t.id} type="button" role="tab" aria-selected={current === t.id} className={`silc-tab${current === t.id ? ' is-on' : ''}`} onClick={() => go(t.id)}>
            {t.label}
            {t.n !== null ? <span className="silc-tab__n">{t.n}</span> : null}
          </button>
        ))}
      </div>

      <div className="silc-profile-grid">
        <div className="silc-profile-main">
          {current === 'overview' ? (
            <>
              <div className="silc-statcards">
                {parts.nodes('statsStart')}
                <StatCard n={p.stats.conversations} label={
                    p.stats.byAi
                      ? sprintf(/* translators: %d: the number of conversations an AI chatbot handled */ __('Conversations · %d by AI', 'sales-igniter-live-chat-ai-chatbot-lite'), p.stats.byAi)
                      : __('Conversations', 'sales-igniter-live-chat-ai-chatbot-lite')
                  } />
                {parts.nodes('statsEnd')}
              </div>
              {parts.nodes('overviewStart')}
              <Conversations list={p.conversations.slice(0, 4)} more={p.conversations.length > 4 ? () => go('conversations') : null} />
              {parts.nodes('overviewEnd')}
            </>
          ) : null}
          {current === 'conversations' ? <Conversations list={p.conversations} /> : null}
          {parts.nodes('tabBody', current)}
        </div>
        <aside className="silc-profile-side">
          {parts.nodes('sideStart')}
          <Details p={p} parts={parts} onEdit={() => setDialog('edit')} />
          {parts.nodes('sideAfterDetails')}
          <section className="silc-card silc-pad">
            <h2 className="silc-card__title">{__('Privacy', 'sales-igniter-live-chat-ai-chatbot-lite')}</h2>
            {parts.nodes('privacyRows')}
            <div className="silc-kv">
              <span className="silc-kv__k">{__('Chat terms', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
              <span className="silc-kv__v">{termsLine(p.consent)}</span>
            </div>
          </section>
        </aside>
      </div>

      {dialog === 'edit' ? <EditDialog p={p} onClose={() => setDialog(null)} onSaved={(c) => (setDialog(null), setP(c))} /> : null}
      {dialog === 'merge' ? <MergeDialog p={p} prefill={mergeWith} onClose={() => setDialog(null)} onMerged={(c) => (setDialog(null), setMergeWith(null), setP(c))} /> : null}
      {dialog === 'erase' ? <EraseDialog p={p} onClose={() => setDialog(null)} onErased={() => navigate('contacts')} /> : null}
      {parts.nodes('dialogs')}
    </div>
  );
}

export function StatCard({ n, label }) {
  return (
    <div className="silc-card silc-statcard">
      <span className="silc-stat__n">{n}</span>
      <span className="silc-stat__label">{label}</span>
    </div>
  );
}

function Conversations({ list, more }) {
  return (
    <section className="silc-card silc-pad">
      <h2 className="silc-card__title">{__('Conversations', 'sales-igniter-live-chat-ai-chatbot-lite')}</h2>
      {list.length === 0 ? (
        <p className="silc-muted">{__('None yet.', 'sales-igniter-live-chat-ai-chatbot-lite')}</p>
      ) : (
        <ul className="silc-convlist">
          {list.map((c) => {
            const line = convLine(c);
            const [, t] = statePill({ status: c.status, handler: c.handler, assignee: c.assignee ? { name: c.assignee } : null }, 0);
            return (
              <li key={c.id}>
                <a href={`#/inbox/all/${c.id}`}>
                  <span className="silc-convlist__text">
                    <span className="silc-convlist__subject">{c.subject || __('Conversation', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
                    <span className="silc-muted silc-small">{line.meta}</span>
                  </span>
                  <span className={`silc-pill silc-pill--${c.status === 'resolved' ? 'grey' : t}`}>{c.status === 'open' ? _x('Open', 'conversation status', 'sales-igniter-live-chat-ai-chatbot-lite') : line.label}</span>
                </a>
              </li>
            );
          })}
        </ul>
      )}
      {more ? (
        <button type="button" className="silc-btn silc-btn--link" onClick={more}>
          {__('All conversations', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </button>
      ) : null}
    </section>
  );
}

function Details({ p, parts, onEdit }) {
  const rows = [
    [__('Company', 'sales-igniter-live-chat-ai-chatbot-lite'), p.company],
    [__('Website', 'sales-igniter-live-chat-ai-chatbot-lite'), p.website],
    [__('Phone', 'sales-igniter-live-chat-ai-chatbot-lite'), p.phone],
    [__('Platform', 'sales-igniter-live-chat-ai-chatbot-lite'), p.platform],
    [__('Language', 'sales-igniter-live-chat-ai-chatbot-lite'), p.language],
    ...parts.run('detailRows').flat(),
    [__('Segments', 'sales-igniter-live-chat-ai-chatbot-lite'), p.segments.length ? p.segments.join(', ') : null],
  ].filter((r) => r[1]);
  return (
    <section className="silc-card silc-pad">
      <div className="silc-card__head">
        <h2 className="silc-card__title">{__('Details', 'sales-igniter-live-chat-ai-chatbot-lite')}</h2>
        <button type="button" className="silc-btn silc-btn--link silc-small" onClick={onEdit}>
          <Icon name="edit" size={13} /> {_x('Edit', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </button>
      </div>
      {rows.length === 0 ? <p className="silc-muted silc-small">{__('No details yet.', 'sales-igniter-live-chat-ai-chatbot-lite')}</p> : null}
      {rows.map(([k, v]) => (
        <div key={k} className="silc-kv">
          <span className="silc-kv__k">{k}</span>
          <span className="silc-kv__v">{v}</span>
        </div>
      ))}
    </section>
  );
}

function EditDialog({ p, onClose, onSaved }) {
  const [v, setV] = useState({
    name: p.name || '',
    email: p.email || '',
    phone: p.phone || '',
    company: p.company || '',
    website: p.website || '',
    platform: p.platform || '',
    segments: p.segments.join(', '),
  });
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState(null);
  const field = (key, label, type = 'text') => (
    <label className="silc-field">
      <span className="silc-field__label">{label}</span>
      <input className="silc-input" type={type} value={v[key]} onChange={(e) => setV({ ...v, [key]: e.target.value })} />
    </label>
  );
  return (
    <Dialog
      title={__('Edit details', 'sales-igniter-live-chat-ai-chatbot-lite')}
      onClose={onClose}
      footer={
        <>
          <button type="button" className="silc-btn silc-btn--link" onClick={onClose}>
            {__('Cancel', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </button>
          <button
            type="button"
            className="silc-btn silc-btn--primary"
            disabled={busy}
            onClick={async () => {
              setBusy(true);
              setProblem(null);
              try {
                const data = { ...v };
                if (data.email === (p.email || '')) {
                  delete data.email;
                }
                const res = await api(`contacts/${p.id}`, { method: 'PATCH', data });
                onSaved(res.contact);
              } catch (e) {
                setProblem((e && e.message) || __('Not saved.', 'sales-igniter-live-chat-ai-chatbot-lite'));
                setBusy(false);
              }
            }}
          >
            {__('Save', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </button>
        </>
      }
    >
      <div className="silc-form-grid">
        {field('name', __('Name', 'sales-igniter-live-chat-ai-chatbot-lite'))}
        {field('email', __('Email', 'sales-igniter-live-chat-ai-chatbot-lite'), 'email')}
        {field('phone', __('Phone', 'sales-igniter-live-chat-ai-chatbot-lite'), 'tel')}
        {field('company', __('Company', 'sales-igniter-live-chat-ai-chatbot-lite'))}
        {field('website', __('Website', 'sales-igniter-live-chat-ai-chatbot-lite'))}
        {field('platform', __('Platform', 'sales-igniter-live-chat-ai-chatbot-lite'))}
      </div>
      {field('segments', __('Segments (comma-separated)', 'sales-igniter-live-chat-ai-chatbot-lite'))}
      {v.email !== (p.email || '') ? <p className="silc-small silc-muted">{text('contact.newAddress')}</p> : null}
      {problem ? <p className="silc-alert silc-alert--red">{problem}</p> : null}
    </Dialog>
  );
}

function EraseDialog({ p, onClose, onErased }) {
  const [sure, setSure] = useState(false);
  const [problem, setProblem] = useState(null);
  return (
    <Dialog
      title={sprintf(/* translators: %s: a person's name */ __('Delete %s?', 'sales-igniter-live-chat-ai-chatbot-lite'), p.label)}
      onClose={onClose}
      footer={
        <>
          <button type="button" className="silc-btn silc-btn--link" onClick={onClose}>
            {__('Cancel', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </button>
          <button
            type="button"
            className="silc-btn silc-btn--danger"
            disabled={!sure}
            onClick={async () => {
              try {
                await api(`contacts/${p.id}/erase`, { method: 'POST', data: { confirm: true } });
                onErased();
              } catch (e) {
                setProblem((e && e.message) || __('Not deleted.', 'sales-igniter-live-chat-ai-chatbot-lite'));
              }
            }}
          >
            <Icon name="trash" size={15} /> {__('Delete everything', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </button>
        </>
      }
    >
      <p>
        {sprintf(
          /* translators: 1: a person's name, 2: a list of what gets deleted */
          __("This deletes %1$s, %2$s. It can't be undone. The audit log keeps a line saying a person was deleted, without their details.", 'sales-igniter-live-chat-ai-chatbot-lite'),
          p.label,
          text('contact.eraseContents')
        )}
      </p>
      <label className="silc-field silc-field--switch">
        <input type="checkbox" checked={sure} onChange={(e) => setSure(e.target.checked)} /> {__('Yes, delete this person and everything about them', 'sales-igniter-live-chat-ai-chatbot-lite')}
      </label>
      {problem ? <p className="silc-alert silc-alert--red">{problem}</p> : null}
    </Dialog>
  );
}

function MergeDialog({ p, prefill, onClose, onMerged }) {
  const [q, setQ] = useState('');
  const [list, setList] = useState(prefill ? [prefill] : []);
  const [pick, setPick] = useState(prefill || null);
  const [problem, setProblem] = useState(null);
  useEffect(() => {
    if (q.trim().length < 2) {
      setList(prefill ? [prefill] : []);
      return undefined;
    }
    const t = window.setTimeout(() => {
      api('contacts?q=' + encodeURIComponent(q.trim()))
        .then((res) => setList(res.contacts.filter((c) => c.id !== p.id)))
        .catch(() => setList([]));
    }, 250);
    return () => window.clearTimeout(t);
  }, [q]);
  return (
    <Dialog
      title={sprintf(/* translators: %s: a person's name */ __('Merge into %s', 'sales-igniter-live-chat-ai-chatbot-lite'), p.label)}
      onClose={onClose}
      footer={
        <>
          <button type="button" className="silc-btn silc-btn--link" onClick={onClose}>
            {__('Cancel', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </button>
          <button
            type="button"
            className="silc-btn silc-btn--primary"
            disabled={!pick}
            onClick={async () => {
              try {
                const res = await api(`contacts/${p.id}/merge`, { method: 'POST', data: { other: pick.id } });
                onMerged(res.contact);
              } catch (e) {
                setProblem((e && e.message) || __('Not merged.', 'sales-igniter-live-chat-ai-chatbot-lite'));
              }
            }}
          >
            {_x('Merge', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </button>
        </>
      }
    >
      <p className="silc-small silc-muted">{text('contact.mergeNote')}</p>
      {pick && pick.sharedEmail ? (
        <div className="silc-proofs">
          <p className="silc-small">
            {createInterpolateElement(
              /* translators: <email/>: an email address */ __('Both use <email/>:', 'sales-igniter-live-chat-ai-chatbot-lite'),
              { email: <strong>{pick.sharedEmail}</strong> }
            )}
          </p>
          <ul className="silc-small">
            <li>
              <strong>{p.label}</strong> {pick.here}.
            </li>
            <li>
              <strong>{pick.label}</strong> {pick.there}.
            </li>
          </ul>
          <p className="silc-small silc-muted">
            {__("Merge only if you are sure they are the same person: afterwards, anyone who signs in or enters a code as either of them sees both people's conversations.", 'sales-igniter-live-chat-ai-chatbot-lite')}
          </p>
        </div>
      ) : null}
      <label className="silc-search">
        <Icon name="search" size={16} />
        <span className="silc-visually-hidden">{__('Find a person', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
        <input type="search" value={q} autoFocus placeholder={__('Name or email', 'sales-igniter-live-chat-ai-chatbot-lite')} onChange={(e) => setQ(e.target.value)} />
      </label>
      <ul className="silc-pick">
        {list.map((c) => (
          <li key={c.id}>
            <button type="button" className={pick && pick.id === c.id ? 'is-on' : ''} aria-pressed={Boolean(pick && pick.id === c.id)} onClick={() => setPick(c)}>
              <Avatar initials={c.initials} tone={c.tone} size={28} />
              <span>
                {c.label}
                {c.email && c.name ? <span className="silc-muted silc-small"> · {c.email}</span> : null}
              </span>
            </button>
          </li>
        ))}
      </ul>
      {problem ? <p className="silc-alert silc-alert--red">{problem}</p> : null}
    </Dialog>
  );
}
