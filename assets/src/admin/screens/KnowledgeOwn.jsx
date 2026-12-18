// AI Chatbot → Knowledge: which of this website's public post types the AI reads, what it has read so far, and Read again.
import { useEffect, useState } from '@wordpress/element';
import { __, _n, _x, sprintf } from '@wordpress/i18n';
import { api } from '../api';
import { Stat } from './Ai';

export function KnowledgeOwn() {
  const [own, setOwn] = useState(null);
  const [draft, setDraft] = useState({});
  const [status, setStatus] = useState(null);
  const [saving, setSaving] = useState(false);
  const [starting, setStarting] = useState(false);
  const [error, setError] = useState(null);
  const [notice, setNotice] = useState(null);

  useEffect(() => {
    api('kb/own').then(setOwn, (e) => setError(e.message || __('Could not load what the AI reads.', 'sales-igniter-live-chat-ai-chatbot-lite')));
    api('kb/status').then(setStatus, (e) => setError(e.message || __('Could not load what the AI has read.', 'sales-igniter-live-chat-ai-chatbot-lite')));
  }, []);
  useEffect(() => {
    if (!status || !status.job || status.job.finishedAt) {
      return undefined;
    }
    const t = setTimeout(() => api('kb/status').then(setStatus, () => undefined), 4000);
    return () => clearTimeout(t);
  }, [status]);

  const modeOf = (t) => (draft[t.type] !== undefined ? draft[t.type] : t.mode);
  const dirty = Object.keys(draft).length > 0;
  const save = async (e) => {
    e.preventDefault();
    setSaving(true);
    setError(null);
    setNotice(null);
    try {
      const types = {};
      own.types.forEach((t) => (types[t.type] = modeOf(t)));
      setOwn(await api('kb/own', { method: 'PUT', data: { types } }));
      setDraft({});
      setNotice(__('Saved. Press Read again for the AI to catch up.', 'sales-igniter-live-chat-ai-chatbot-lite'));
    } catch (err) {
      setError(err.message || __('Could not save.', 'sales-igniter-live-chat-ai-chatbot-lite'));
    } finally {
      setSaving(false);
    }
  };
  const readAgain = async () => {
    setStarting(true);
    setError(null);
    setNotice(null);
    try {
      setStatus(await api('kb/reindex', { method: 'POST' }));
      setNotice(__('Reading started. It carries on in the background.', 'sales-igniter-live-chat-ai-chatbot-lite'));
    } catch (e) {
      setError(e.message || __('Could not start reading.', 'sales-igniter-live-chat-ai-chatbot-lite'));
    } finally {
      setStarting(false);
    }
  };

  const job = status && status.job && !status.job.finishedAt ? status.job : null;
  return (
    <>
      {error ? <p className="silc-alert silc-alert--red">{error}</p> : null}
      {notice ? (
        <p className="silc-alert silc-alert--green" role="status">
          {notice}
        </p>
      ) : null}
      <form className="silc-card silc-form__section" onSubmit={save}>
        <h2 className="silc-card__title">{__('What the AI reads', 'sales-igniter-live-chat-ai-chatbot-lite')}</h2>
        {!own ? (
          <p className="silc-muted">{__('Loading…', 'sales-igniter-live-chat-ai-chatbot-lite')}</p>
        ) : own.types.length ? (
          <>
            <p className="silc-muted silc-small">{__('The public content of this website. Tick a type and the AI reads all of it; untick it and the AI reads none of it.', 'sales-igniter-live-chat-ai-chatbot-lite')}</p>
            {own.types.map((t) => (
              <label key={t.type} className="silc-field silc-field--switch">
                <input type="checkbox" checked={modeOf(t) === 'all'} onChange={(e) => setDraft((d) => ({ ...d, [t.type]: e.target.checked ? 'all' : 'none' }))} /> {t.label}
              </label>
            ))}
            <button type="submit" className="silc-btn silc-btn--primary silc-mt" disabled={!dirty || saving}>
              {saving ? __('Saving…', 'sales-igniter-live-chat-ai-chatbot-lite') : __('Save', 'sales-igniter-live-chat-ai-chatbot-lite')}
            </button>
          </>
        ) : (
          <p className="silc-muted">{__('This website has no public content for the AI to read yet.', 'sales-igniter-live-chat-ai-chatbot-lite')}</p>
        )}
      </form>
      <section className="silc-card silc-form__section">
        <div className="silc-notify__row">
          <h2 className="silc-card__title">{__('What the AI has read', 'sales-igniter-live-chat-ai-chatbot-lite')}</h2>
          <button type="button" className="silc-btn silc-btn--secondary silc-btn--small" disabled={starting || Boolean(job)} onClick={readAgain}>
            {job
              ? sprintf(/* translators: 1: pages read so far, 2: pages to read in all */ __('Reading %1$d of %2$d…', 'sales-igniter-live-chat-ai-chatbot-lite'), job.done, job.total)
              : starting
                ? __('Starting…', 'sales-igniter-live-chat-ai-chatbot-lite')
                : __('Read again', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </button>
        </div>
        {status ? (
          <div className="silc-statcards">
            <Stat n={status.posts} label={__('Pages and docs', 'sales-igniter-live-chat-ai-chatbot-lite')} />
            <Stat n={status.chunks} label={__('Sections', 'sales-igniter-live-chat-ai-chatbot-lite')} />
            <Stat
              n={
                status.embeddings
                  ? sprintf(/* translators: 1: sections with meaning search, 2: all sections */ __('%1$d of %2$d', 'sales-igniter-live-chat-ai-chatbot-lite'), status.embedded, status.chunks)
                  : _x('Off', 'setting state', 'sales-igniter-live-chat-ai-chatbot-lite')
              }
              label={__('With meaning search', 'sales-igniter-live-chat-ai-chatbot-lite')}
            />
            <Stat n={status.excludedPosts} label={__('Left out (too old or skipped)', 'sales-igniter-live-chat-ai-chatbot-lite')} />
          </div>
        ) : (
          <p className="silc-muted">{__('Loading…', 'sales-igniter-live-chat-ai-chatbot-lite')}</p>
        )}
        {status && !status.embeddings ? <p className="silc-muted silc-small">{__('Meaning search is off until an embedding model has a key; keyword search still works.', 'sales-igniter-live-chat-ai-chatbot-lite')}</p> : null}
        {status ? <p className="silc-muted silc-small">
            {sprintf(
              /* translators: %d: the number counted */ _n(
                'Pages not updated for %d month are left out, so old prices and features are not quoted.',
                'Pages not updated for %d months are left out, so old prices and features are not quoted.',
                status.staleMonths || 12,
                'sales-igniter-live-chat-ai-chatbot-lite'
              ),
              status.staleMonths || 12
            )}
          </p> : null}
      </section>
    </>
  );
}
