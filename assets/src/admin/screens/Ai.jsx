import { useEffect, useState } from '@wordpress/element';
import { __, _n, _x, sprintf } from '@wordpress/i18n';
import { api } from '../api';
import { Icon } from '../icons';
import { Slot, add, applyFilters, label as text } from '../registry';
import { KnowledgeOwn } from './KnowledgeOwn';

const BLOCKERS = {
  no_key: __('Add a key for the answer model under Keys, then switch the agent on.', 'sales-igniter-live-chat-ai-chatbot-lite'),
  no_curl: __('This server has no cURL, so the AI cannot reach the model. Ask your host to enable it.', 'sales-igniter-live-chat-ai-chatbot-lite'),
  budget: __("This month's budget is used up. New chats go to people until the 1st, or raise the budget.", 'sales-igniter-live-chat-ai-chatbot-lite'),
};

// the key each provider needs ("compatible" needs its URL instead); a model written as "provider:model" picks its own
const KEY_FOR = { openrouter: 'ai.openrouter_key', anthropic: 'ai.anthropic_key', openai: 'ai.openai_key', google: 'ai.google_key', compatible: 'ai.compatible_key', custom: 'ai.compatible_key' };

const hasSecret = (v) => (typeof v === 'string' ? v.trim() !== '' : !!(v && v.set && v.readable !== false && !v.delete));

/** The answer model can be reached with what is saved (or typed) on this screen, like the server's Models::ready(). */
export function answerModelReady(values) {
  const prefix = /^([a-z]+):/.exec(String(values['ai.model'] || ''));
  const provider = prefix && KEY_FOR[prefix[1]] ? prefix[1] : String(values['ai.provider'] || 'openrouter');
  if (provider === 'compatible' || provider === 'custom') {
    return String(values['ai.base_url'] || '').trim() !== '';
  }
  // the WordPress AI Client keeps its own keys
  if (provider === 'wordpress') {
    return true;
  }
  return hasSecret(values[KEY_FOR[provider] || 'ai.openrouter_key']);
}

/** "AI agent on": the "Needs a key" help only while the answer model has no key (go-live 2026-10-12). */
export function aiField(f, values) {
  if (f.key !== 'ai.enabled' || !answerModelReady(values)) return f;
  return { ...f, help: __('The key is in place. Switched on, the AI answers as set under Routing and hours, Who answers.', 'sales-igniter-live-chat-ai-chatbot-lite') };
}

const seconds = (ms) => sprintf(/* translators: %s: a number of seconds */ __('%s s', 'sales-igniter-live-chat-ai-chatbot-lite'), (ms / 1000).toFixed(1));

const usd = (n, digits = 2) => (n === null || n === undefined ? '–' : '$' + Number(n).toFixed(digits));

/** What this month's answers cost (the budget tile counts every AI call). */
function answerSpend(u) {
  return u.byPurpose && u.byPurpose.answer ? u.byPurpose.answer.usd : 0;
}

export function Stat({ n, label }) {
  return (
    <div className="silc-card silc-statcard">
      <span className="silc-stat__n">{n}</span>
      <span className="silc-stat__label">{label}</span>
    </div>
  );
}

/** Settings → AI agent: whether it answers, this month's spend, and "Try it". */
export function AiExtra() {
  const [status, setStatus] = useState(null);
  const [error, setError] = useState(null);
  useEffect(() => {
    api('ai/status').then(setStatus, (e) => setError(e.message || __('Could not load the AI status.', 'sales-igniter-live-chat-ai-chatbot-lite')));
  }, []);
  if (error) {
    return <p className="silc-alert silc-alert--red">{error}</p>;
  }
  if (!status) {
    return <p className="silc-muted">{__('Loading…', 'sales-igniter-live-chat-ai-chatbot-lite')}</p>;
  }
  const u = status.usage;
  // an extension adds the models of what it adds
  const models = applyFilters('ai.models', [[__('Answers', 'sales-igniter-live-chat-ai-chatbot-lite'), status.models.answer], [__('Backup', 'sales-igniter-live-chat-ai-chatbot-lite'), status.models.fallback]], status).filter((m) => m[1]);
  return (
    <>
      <section className="silc-card silc-form__section">
        <h2 className="silc-card__title">{__('Status', 'sales-igniter-live-chat-ai-chatbot-lite')}</h2>
        {status.blocker ? (
          <p className={`silc-alert silc-alert--${status.blocker === 'off' ? 'blue' : 'amber'}`}>{status.blocker === 'off' ? text('ai.off') : BLOCKERS[status.blocker] || status.blocker}</p>
        ) : (
          <p className="silc-alert silc-alert--green">
            <Icon name="check" size={16} />{' '}
            {sprintf(
              /* translators: %d: the number counted */ _n('The AI Chatbot answers visitors from %d page and docs.', 'The AI Chatbot answers visitors from %d pages and docs.', status.knowledge.posts, 'sales-igniter-live-chat-ai-chatbot-lite'),
              status.knowledge.posts
            )}
          </p>
        )}
        <div className="silc-statcards silc-mt">
          {/* the budget counts every AI call (answers, summaries, suggested replies, reading pages), the cost per
              chat only the answers: each tile says which, so $2.37 beside 5 chats does not read as 47 cents a chat */}
          <Stat
            n={sprintf(/* translators: 1: the amount spent, 2: the monthly budget */ __('%1$s of %2$s', 'sales-igniter-live-chat-ai-chatbot-lite'), usd(u.spent), usd(u.budget, 0))}
            label={sprintf(
              /* translators: 1: a month, 2: an amount of money */
              __('All AI use in %1$s, of which answers %2$s', 'sales-igniter-live-chat-ai-chatbot-lite'),
              u.month,
              usd(answerSpend(u))
            )}
          />
          <Stat
            n={u.chats}
            label={sprintf(/* translators: %d: the number counted */ _n('Chats answered (%d answer)', 'Chats answered (%d answers)', u.answers, 'sales-igniter-live-chat-ai-chatbot-lite'), u.answers)}
          />
          <Stat n={u.perChat !== null ? usd(u.perChat, 4) : '–'} label={__('Answers cost per chat', 'sales-igniter-live-chat-ai-chatbot-lite')} />
          <Stat n={u.ttftMs !== null ? seconds(u.ttftMs) : '–'} label={__('First word, average', 'sales-igniter-live-chat-ai-chatbot-lite')} />
        </div>
        <div className="silc-kv silc-mt">
          {models.map(([label, m]) => (
            <div key={label} className="silc-row-gap">
              <span className="silc-kv__k">{label}</span>{' '}
              <span className="silc-kv__v">
                <code>{m.id || _x('none', 'no AI model chosen', 'sales-igniter-live-chat-ai-chatbot-lite')}</code>{' '}
                {m.ready ? <span className="silc-pill silc-pill--green">{__('ready', 'sales-igniter-live-chat-ai-chatbot-lite')}</span> : <span className="silc-pill silc-pill--amber">{__('needs a key', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>}
              </span>
            </div>
          ))}
        </div>
        <Slot name="ai.status" status={status} />
      </section>
      <TryIt />
    </>
  );
}

function TryIt() {
  const [question, setQuestion] = useState('');
  const [page, setPage] = useState('');
  const [site, setSite] = useState(1);
  const [busy, setBusy] = useState(false);
  const [result, setResult] = useState(null);
  const [error, setError] = useState(null);
  const run = async (e) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    setResult(null);
    try {
      setResult(await api('ai/try', { method: 'POST', data: { question, page, site } }));
    } catch (err) {
      setError(err.message || __('The try failed.', 'sales-igniter-live-chat-ai-chatbot-lite'));
    } finally {
      setBusy(false);
    }
  };
  return (
    <section className="silc-card silc-form__section">
      <h2 className="silc-card__title">{__('Try it', 'sales-igniter-live-chat-ai-chatbot-lite')}</h2>
      <p className="silc-muted silc-small">{__("Ask what a visitor would ask. Nothing is saved and no visitor sees it; the try is counted in this month's spend.", 'sales-igniter-live-chat-ai-chatbot-lite')}</p>
      <form onSubmit={run}>
        <label className="silc-field">
          <span className="silc-field__label">{__('Question', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
          <textarea className="silc-input" rows={3} value={question} onChange={(e) => setQuestion(e.target.value)} maxLength={1000} required placeholder={__('Can I take a deposit when someone books?', 'sales-igniter-live-chat-ai-chatbot-lite')} />
        </label>
        <Slot name="ai.tryWhere" value={site} onChange={setSite} />
        <label className="silc-field">
          <span className="silc-field__label">{__('Asked on page (optional)', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
          <input className="silc-input" type="url" value={page} onChange={(e) => setPage(e.target.value)} placeholder="https://…/pricing/" />
        </label>
        <button type="submit" className="silc-btn silc-btn--primary" disabled={busy || !question.trim()}>
          <Icon name="spark" size={16} /> {busy ? __('Asking…', 'sales-igniter-live-chat-ai-chatbot-lite') : __('Ask the AI', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </button>
      </form>
      {error ? <p className="silc-alert silc-alert--red silc-mt">{error}</p> : null}
      {result ? <TryResult r={result} /> : null}
    </section>
  );
}

export function TryResult({ r }) {
  return (
    <div className="silc-mt" role="status">
      <div className="silc-msg silc-msg--ai">
        <div className="silc-bubble silc-bubble--ai">{r.shown || <em>{__('No answer', 'sales-igniter-live-chat-ai-chatbot-lite')}</em>}</div>
      </div>
      {r.sources && r.sources.length ? (
        <p className="silc-small">
          {__('Sources:', 'sales-igniter-live-chat-ai-chatbot-lite')}{' '}
          {r.sources.map((s, i) => (
            <span key={s.url}>
              {i ? ' · ' : ''}
              <a href={s.url} target="_blank" rel="noopener noreferrer">
                {s.heading ? `${s.title} › ${s.heading}` : s.title}
              </a>
            </span>
          ))}
        </p>
      ) : null}
      {r.blocked ? (
        <p className="silc-alert silc-alert--amber">
          {sprintf(
            /* translators: %s: the reason the answer was held back */
            __('The price check held this answer back (%s). The visitor would see the line above and a person would be asked to confirm.', 'sales-igniter-live-chat-ai-chatbot-lite'),
            r.blocked
          )}
          <br />
          <span className="silc-small">{sprintf(/* translators: %s: the text of a drafted answer */ __('Draft: %s', 'sales-igniter-live-chat-ai-chatbot-lite'), r.answer)}</span>
        </p>
      ) : r.handoff ? (
        <p className="silc-alert silc-alert--blue">{sprintf(/* translators: %s: the reason for the hand-over */ __('The AI would hand this chat to a person: %s', 'sales-igniter-live-chat-ai-chatbot-lite'), r.handoff)}</p>
      ) : null}
      {r.error ? <p className="silc-alert silc-alert--red">{r.error}</p> : null}
      <p className="silc-muted silc-small">
        {r.model}
        {r.fellBack ? ` ${__('(backup model)', 'sales-igniter-live-chat-ai-chatbot-lite')}` : ''} · {usd(r.costUsd, 5)} ·{' '}
        {sprintf(/* translators: %s: a number of seconds */ __('first word %s', 'sales-igniter-live-chat-ai-chatbot-lite'), r.ttftMs !== null ? seconds(r.ttftMs) : '–')} ·{' '}
        {sprintf(/* translators: 1: number of tokens read, 2: number of tokens written */ __('%1$d in / %2$d out', 'sales-igniter-live-chat-ai-chatbot-lite'), r.tokens.in, r.tokens.out)}
      </p>
      <details className="silc-details">
        <summary>{sprintf(/* translators: %d: a number of sections */ __('Sections it was given (%d)', 'sales-igniter-live-chat-ai-chatbot-lite'), r.retrieved.length)}</summary>
        <ol className="silc-small">
          {r.retrieved.map((s) => (
            <li key={s.doc + '#' + s.section}>
              <Slot name="ai.section" section={s} />{' '}
              <a href={s.url} target="_blank" rel="noopener noreferrer">
                {s.title}
                {s.heading ? ' › ' + s.heading : ''}
              </a>{' '}
              <span className="silc-muted">{s.product || s.type}</span>
            </li>
          ))}
        </ol>
      </details>
    </div>
  );
}

add('settings.page', { id: 'ai', base: 'ai', order: 10, decorate: aiField });
add('settings.page', { id: 'knowledge', base: 'ai', order: 20, always: true });
add('settings.extra', { id: 'ai', page: 'ai', component: AiExtra });
add('settings.extra', { id: 'knowledge', page: 'knowledge', component: KnowledgeOwn });
