// Routing and hours: who answers, questions before the chat, office hours, and the team with chat limits. The team saves
// on its own; the settings save with "Save changes".
//
// Extensions add to this screen through the slot `routing`: each `use()` may return `columns` (replaces the layout, see
// SettingsForm), `slots(defaultField)` (cards for those columns), `loading`, `error` and `teamChanged()`.
import { useEffect, useState } from '@wordpress/element';
import { __, _n, _x, sprintf } from '@wordpress/i18n';
import { api, boot } from '../api';
import { DocsLink } from '../components/DocsLink';
import { Icon } from '../icons';
import { Slot, applyFilters, label as text, useParts } from '../registry';
import { SettingsForm, loadSchema } from './SettingsScreen';

// why the AI can't step in right now (Settings → AI agent status)
const STEP_IN_BLOCKED = {
  off: __('The AI Chatbot is off, so it can’t step in. Switch it on under AI Chatbot.', 'sales-igniter-live-chat-ai-chatbot-lite'),
  no_key: __('The AI Chatbot has no key yet, so it can’t step in. Add one under AI Chatbot.', 'sales-igniter-live-chat-ai-chatbot-lite'),
  no_curl: __('This server can’t reach the AI provider (PHP cURL is missing), so the AI can’t step in.', 'sales-igniter-live-chat-ai-chatbot-lite'),
  budget: __('This month’s AI budget is used up, so the AI won’t step in until next month or a higher budget.', 'sales-igniter-live-chat-ai-chatbot-lite'),
};

/** The step-in fields: disabled with a note while the AI can't answer, a note when the default rule has no AI. */
function stepInField(f, values, blocker) {
  if (!f.key.startsWith('routing.ai_step_in')) return f;
  if (blocker) return { ...f, disabled: true, notice: STEP_IN_BLOCKED[blocker] || __('The AI Chatbot can’t answer right now, so it can’t step in.', 'sales-igniter-live-chat-ai-chatbot-lite') };
  if (f.key === 'routing.ai_step_in_seconds' && !['person_then_ai', 'ai_first'].includes(values['routing.default'])) {
    return { ...f, notice: text('routing.stepIn') };
  }
  return f;
}

/** The values of one settings screen (read-only here). */
export function useValues(screen) {
  const [values, setValues] = useState(null);
  useEffect(() => {
    api(`settings/${screen}`).then((r) => setValues(r.values), () => setValues({}));
  }, [screen]);
  return values;
}

export function RoutingScreen() {
  const [schema, setSchema] = useState(null);
  const [error, setError] = useState(null);
  const [aiBlocker, setAiBlocker] = useState(null);
  const parts = useParts('routing', {});

  useEffect(() => {
    loadSchema().then(setSchema, (e) => setError(e.message || __('Could not load the settings.', 'sales-igniter-live-chat-ai-chatbot-lite')));
    // the AI step-in needs a working AI agent
    api('ai/status').then((s) => setAiBlocker(s.blocker || null), () => setAiBlocker(null));
  }, []);

  const problem = error || parts.value('error', null);
  if (problem) {
    return <div className="silc-page"><p className="silc-alert silc-alert--red">{problem}</p></div>;
  }
  if (!schema || parts.value('loading', false)) {
    return <div className="silc-page"><p className="silc-muted">{__('Loading…', 'sales-igniter-live-chat-ai-chatbot-lite')}</p></div>;
  }
  const fields = schema.fields.filter((f) => f.screen === 'routing');
  const defaultField = fields.find((f) => f.key === 'routing.default');

  return (
    <div className="silc-page silc-page--wide">
      <header className="silc-page__head">
        <div>
          <h1 className="silc-page__title">{__('Routing and hours', 'sales-igniter-live-chat-ai-chatbot-lite')}</h1>
          <p className="silc-page__kicker">{__('Who answers which chats, when you are open, and what visitors are asked first.', 'sales-igniter-live-chat-ai-chatbot-lite')}</p>
        </div>
        <DocsLink doc="routing" name={__('Routing and hours', 'sales-igniter-live-chat-ai-chatbot-lite')} />
      </header>
      <SettingsForm
        screen="routing"
        fields={fields}
        saveLabel={__('Save changes', 'sales-igniter-live-chat-ai-chatbot-lite')}
        decorate={(f, values) => stepInField(f, values, aiBlocker)}
        columns={parts.value('columns', [['Who answers', 'Questions before the chat', 'Phone numbers'], ['Office hours', '@team']])}
        slots={Object.assign({ '@team': <TeamCard onChange={() => parts.run('teamChanged')} /> }, ...parts.run('slots', defaultField))}
      />
    </div>
  );
}

// ---- the team ----------------------------------------------------------------------------------------------------

const STATUS = {
  online: [_x('Online', 'availability', 'sales-igniter-live-chat-ai-chatbot-lite'), 'silc-pill--green'],
  away: [_x('Away', 'availability', 'sales-igniter-live-chat-ai-chatbot-lite'), 'silc-pill--amber'],
  offline: [_x('Offline', 'availability', 'sales-igniter-live-chat-ai-chatbot-lite'), ''],
};

function TeamCard({ onChange }) {
  const [team, setTeam] = useState(null);
  const [editing, setEditing] = useState(null);
  const [problem, setProblem] = useState(null);
  const operators = useValues('operators');
  useEffect(() => {
    api('team').then((r) => setTeam(r.team), (e) => setProblem(e.message || __('Could not load the team.', 'sales-igniter-live-chat-ai-chatbot-lite')));
  }, []);

  const save = async (member, patch) => {
    try {
      const r = await api(`team/${member.id}`, { method: 'PATCH', data: patch });
      setTeam(r.team);
      setEditing(null);
      onChange();
    } catch (e) {
      setProblem(e.message || __('Not saved.', 'sales-igniter-live-chat-ai-chatbot-lite'));
    }
  };

  return (
    <section className="silc-card silc-form__section silc-team">
      <h2 className="silc-card__title">{__('Operators and presence', 'sales-igniter-live-chat-ai-chatbot-lite')}</h2>
      {problem ? <p className="silc-alert silc-alert--red">{problem}</p> : null}
      {!team ? <p className="silc-muted">{__('Loading…', 'sales-igniter-live-chat-ai-chatbot-lite')}</p> : null}
      <ul className="silc-team__list">
        {(team || []).map((m) => {
          const [label, cls] = STATUS[m.status] || STATUS.offline;
          return (
            <li key={m.id} className="silc-team__row">
              <span className="silc-avatar" aria-hidden="true">{m.initials}</span>
              <div className="silc-team__who">
                <strong>{m.name}</strong>
                <span className="silc-muted silc-small">
                  {m.role}
                  {applyFilters('team.memberNote', '', m)}
                  {m.maxChats ? ` · ${sprintf(/* translators: %d: the number counted */ _n('max %d chat', 'max %d chats', m.maxChats, 'sales-igniter-live-chat-ai-chatbot-lite'), m.maxChats)}` : ''}
                </span>
              </div>
              <span className={`silc-pill ${cls}`}>{label}</span>
              <button type="button" className="silc-ibtn" aria-label={sprintf(/* translators: %s: a team member's name */ __('Edit %s', 'sales-igniter-live-chat-ai-chatbot-lite'), m.name)} onClick={() => setEditing(editing === m.id ? null : m.id)}>
                <Icon name="edit" size={14} />
              </button>
              {editing === m.id ? <MemberForm member={m} onSave={(patch) => save(m, patch)} onCancel={() => setEditing(null)} /> : null}
            </li>
          );
        })}
      </ul>
      <dl className="silc-team__facts">
        <dt>{__('Away after', 'sales-igniter-live-chat-ai-chatbot-lite')}</dt>
        <dd>
          {operators
            ? sprintf(/* translators: %s: a number of minutes */ __('%s min without activity in the app', 'sales-igniter-live-chat-ai-chatbot-lite'), operators['operators.away_after_minutes'])
            : '…'}
        </dd>
        <Slot name="team.facts" />
      </dl>
      <p className="silc-small">
        <a href={`${boot.adminUrl || ''}users.php?role=silc_operator`}>{__('Manage operators (WordPress users)', 'sales-igniter-live-chat-ai-chatbot-lite')}</a> ·{' '}
        <a href="#/settings/operators">{__('Presence settings', 'sales-igniter-live-chat-ai-chatbot-lite')}</a>
      </p>
    </section>
  );
}

function MemberForm({ member, onSave, onCancel }) {
  const [max, setMax] = useState(member.maxChats);
  const [more, setMore] = useState({});
  return (
    <div className="silc-team__edit">
      <Slot name="team.memberField" member={member} set={(patch) => setMore((x) => ({ ...x, ...patch }))} />
      <label className="silc-field">
        <span className="silc-field__label">{__('Chats at once, at most', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
        <input type="number" className="silc-input silc-input--short" min={0} max={100} value={max} onChange={(e) => setMax(Number(e.target.value))} />
        <span className="silc-help">{__('0: the team default.', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
      </label>
      <div className="silc-row-gap">
        <button type="button" className="silc-btn silc-btn--primary silc-btn--small" onClick={() => onSave({ ...more, maxChats: max })}>
          {__('Save', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </button>
        <button type="button" className="silc-btn silc-btn--link" onClick={onCancel}>
          {__('Cancel', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </button>
      </div>
    </div>
  );
}
