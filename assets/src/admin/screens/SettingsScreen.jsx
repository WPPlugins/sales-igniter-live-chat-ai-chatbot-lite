import { useEffect, useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { api, boot } from '../api';
import { DocsLink } from '../components/DocsLink';
import { Field } from '../components/Field';
import { Icon } from '../icons';
import { add, label as text, list } from '../registry';
import { AuditLog } from './AuditLog';

let schemaPromise = null;

export function loadSchema() {
  schemaPromise = schemaPromise || api('settings/schema');
  return schemaPromise;
}

/**
 * Settings screens drawn from the server's registry (PLAN §14.1): the same declaration validates on the server and
 * builds these forms, so they can't drift apart.
 *
 * The pages come from the list `settings.page`: { id, base ('settings' or 'ai'), order } and, as needed,
 *   always      shown even when the server has no such screen
 *   standalone  a component that draws the whole page (no form), with `label`, `kicker` (text or function) and `docName`
 *   wide        the body takes the full width
 *   decorate    changes a field before it is drawn: (field, values) => field
 * The list `settings.extra` draws things above a page's form: { id, page, component({ route, navigate }) }.
 */
export function SettingsScreen({ title, route, navigate, base }) {
  const [schema, setSchema] = useState(null);
  const [error, setError] = useState(null);

  useEffect(() => {
    loadSchema().then(setSchema, (e) => setError(e.message || __('Could not load the settings.', 'sales-igniter-live-chat-ai-chatbot-lite')));
  }, []);

  if (error) {
    return <div className="silc-page"><p className="silc-alert silc-alert--red">{error}</p></div>;
  }
  if (!schema) {
    return <div className="silc-page"><p className="silc-muted">{__('Loading…', 'sales-igniter-live-chat-ai-chatbot-lite')}</p></div>;
  }

  const pages = list('settings.page').filter((x) => x.base === base && (x.standalone || x.always || schema.screens[x.id]));
  const page = pages.find((x) => x.id === route[1]) || pages.find((x) => !x.standalone);
  const Standalone = page.standalone || null;
  const kicker = typeof page.kicker === 'function' ? page.kicker() : page.kicker;

  return (
    <div className="silc-page">
      <header className="silc-page__head">
        <div>
          <h1 className="silc-page__title">{title}</h1>
          <p className="silc-page__kicker">{kicker || schema.screens[page.id]?.description}</p>
        </div>
        <DocsLink doc={page.id} name={page.docName || schema.screens[page.id]?.label || title} />
      </header>
      <div className="silc-settings">
        {pages.length > 1 ? (
          <nav className="silc-subnav" aria-label={sprintf(/* translators: %s: the name of a settings screen */ __('%s sections', 'sales-igniter-live-chat-ai-chatbot-lite'), title)}>
            {pages.map((x) => (
              <a
                key={x.id}
                href={`#/${base}/${x.id}`}
                className={x.id === page.id ? 'is-on' : ''}
                aria-current={x.id === page.id ? 'page' : undefined}
                onClick={(e) => {
                  e.preventDefault();
                  navigate(`${base}/${x.id}`);
                }}
              >
                {x.label || schema.screens[x.id]?.label || x.id}
              </a>
            ))}
          </nav>
        ) : null}
        <div className={`silc-settings__body${page.wide ? ' silc-settings__body--wide' : ''}`}>
          {Standalone ? (
            <Standalone />
          ) : (
            <>
              {list('settings.extra')
                .filter((x) => x.page === page.id)
                .map((x) => (
                  <x.component key={x.id} route={route} navigate={navigate} />
                ))}
              {schema.fields.some((f) => f.screen === page.id) ? (
                <SettingsForm key={page.id} screen={page.id} fields={schema.fields.filter((f) => f.screen === page.id)} decorate={page.decorate || null} />
              ) : null}
            </>
          )}
        </div>
      </div>
    </div>
  );
}

/**
 * One settings screen's form. `columns` lays the sections out in columns (a list of lists of section names; a name
 * that is not a section is looked up in `slots`, a node or a function of the current values); `aside(values)`
 * draws a side panel that follows the unsaved values (the widget preview); `onSaved(values)` runs after a save.
 */
export function SettingsForm({ screen, fields, columns = null, slots = {}, aside = null, onSaved = null, saveLabel = __('Save', 'sales-igniter-live-chat-ai-chatbot-lite'), decorate = null }) {
  const [values, setValues] = useState(null);
  const [draft, setDraft] = useState({});
  const [errors, setErrors] = useState({});
  const [status, setStatus] = useState(null);
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    api(`settings/${screen}`).then(
      (res) => setValues(res.values),
      (e) => setStatus({ kind: 'red', text: e.message || __('Could not load the settings.', 'sales-igniter-live-chat-ai-chatbot-lite') })
    );
  }, [screen]);

  const sections = useMemo(() => {
    const out = [];
    fields.forEach((f) => {
      let s = out.find((x) => x.name === f.section);
      if (!s) {
        s = { name: f.section, fields: [] };
        out.push(s);
      }
      s.fields.push(f);
    });
    return out;
  }, [fields]);

  if (!values) {
    return status ? <p className={`silc-alert silc-alert--${status.kind}`}>{status.text}</p> : <p className="silc-muted">{__('Loading…', 'sales-igniter-live-chat-ai-chatbot-lite')}</p>;
  }

  const dirty = Object.keys(draft).length > 0;
  const valueOf = (f) => (Object.prototype.hasOwnProperty.call(draft, f.key) ? draft[f.key] : values[f.key]);
  const change = (key, value) => {
    setDraft((d) => ({ ...d, [key]: value }));
    setErrors((e) => {
      const next = { ...e };
      delete next[key];
      return next;
    });
    setStatus(null);
  };

  const save = async (e) => {
    e.preventDefault();
    setSaving(true);
    setStatus(null);
    try {
      const res = await api(`settings/${screen}`, { method: 'PUT', data: { values: draft } });
      setValues(res.values);
      setDraft({});
      setErrors({});
      setStatus({ kind: 'green', text: __('Saved.', 'sales-igniter-live-chat-ai-chatbot-lite') });
      if (res.values && Object.prototype.hasOwnProperty.call(res.values, 'inbox.reply_preview')) {
        boot.inbox = { ...(boot.inbox || {}), replyPreview: res.values['inbox.reply_preview'] };
        window.dispatchEvent(new window.CustomEvent('silc:settings-updated', { detail: res.values }));
      }
      if (onSaved) onSaved(res.values);
    } catch (err) {
      setErrors((err.data && err.data.fields) || {});
      setStatus({ kind: 'red', text: err.message || __('Could not save.', 'sales-igniter-live-chat-ai-chatbot-lite') });
    } finally {
      setSaving(false);
    }
  };

  const merged = { ...values, ...draft };
  const card = (s) => (
    <section className="silc-card silc-form__section" key={s.name}>
      <h2 className="silc-card__title">{s.name}</h2>
      {s.fields.map((f) => (
        <Field key={f.key} field={decorate ? decorate(f, merged) : f} value={valueOf(f)} error={errors[f.key]} onChange={(v) => change(f.key, v)} />
      ))}
    </section>
  );
  const slot = (name) => {
    const node = slots[name];
    return typeof node === 'function' ? node(merged) : node || null;
  };
  let body;
  if (columns) {
    const placed = new Set(columns.flat());
    const rest = sections.filter((s) => !placed.has(s.name));
    body = (
      <div className="silc-cols">
        {columns.map((names, i) => (
          <div className="silc-cols__col" key={i}>
            {names.map((name) => {
              const sec = sections.find((x) => x.name === name);
              return sec ? card(sec) : <div key={name}>{slot(name)}</div>;
            })}
            {i === columns.length - 1 ? rest.map(card) : null}
          </div>
        ))}
      </div>
    );
  } else {
    body = sections.map(card);
  }

  return (
    <form className={`silc-form${aside ? ' silc-form--aside' : ''}`} onSubmit={save} noValidate>
      {aside ? (
        <div className="silc-form__split">
          <div className="silc-form__main">{body}</div>
          <aside className="silc-form__aside">{aside(merged)}</aside>
        </div>
      ) : (
        body
      )}
      <div className="silc-form__bar">
        {status ? (
          <span className={`silc-pill silc-pill--${status.kind}`} role="status">
            {status.text}
          </span>
        ) : null}
        <button type="button" className="silc-btn silc-btn--secondary" disabled={!dirty || saving} onClick={() => { setDraft({}); setErrors({}); }}>
          {__('Undo changes', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </button>
        <button type="submit" className="silc-btn silc-btn--primary" disabled={!dirty || saving}>
          <Icon name="check" size={16} strokeWidth={2.2} />
          {saving ? __('Saving…', 'sales-igniter-live-chat-ai-chatbot-lite') : saveLabel}
        </button>
      </div>
    </form>
  );
}

function Transfer() {
  const [status, setStatus] = useState(null);
  const download = async () => {
    setStatus(null);
    try {
      const data = await api('settings/export');
      const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
      const a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = `live-chat-settings-${new Date().toISOString().slice(0, 10)}.json`;
      a.click();
      URL.revokeObjectURL(a.href);
    } catch (e) {
      setStatus({ kind: 'red', text: e.message });
    }
  };
  const upload = async (e) => {
    const file = e.target.files && e.target.files[0];
    if (!file) return;
    setStatus(null);
    try {
      const data = JSON.parse(await file.text());
      const res = await api('settings/import', { method: 'POST', data });
      setStatus({
        kind: 'green',
        text:
          sprintf(/* translators: %d: the number counted */ _n('Imported %d setting.', 'Imported %d settings.', res.imported.length, 'sales-igniter-live-chat-ai-chatbot-lite'), res.imported.length) +
          (res.ignored.length ? ' ' + sprintf(/* translators: %s: a list of names, separated by commas */ __('Ignored: %s.', 'sales-igniter-live-chat-ai-chatbot-lite'), res.ignored.join(', ')) : ''),
      });
    } catch (err) {
      const fields = err.data && err.data.fields ? ' ' + Object.entries(err.data.fields).map(([k, v]) => `${k}: ${v}`).join(' ') : '';
      setStatus({ kind: 'red', text: (err.message || __('That file could not be read.', 'sales-igniter-live-chat-ai-chatbot-lite')) + fields });
    }
    e.target.value = '';
  };
  return (
    <section className="silc-card silc-form__section">
      <h2 className="silc-card__title">{__('Export and import', 'sales-igniter-live-chat-ai-chatbot-lite')}</h2>
      <p className="silc-help">
        {__('Move a set-up from a staging site to the live one. Keys and passwords are never exported: enter them again on the other site.', 'sales-igniter-live-chat-ai-chatbot-lite')}
        {text('transfer.note')}
      </p>
      <div className="silc-row-gap">
        <button type="button" className="silc-btn silc-btn--secondary" onClick={download}>
          <Icon name="download" size={16} /> {__('Export settings', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </button>
        <label className="silc-btn silc-btn--secondary">
          <Icon name="upload" size={16} /> {__('Import settings', 'sales-igniter-live-chat-ai-chatbot-lite')}
          <input type="file" accept="application/json,.json" className="silc-visually-hidden" onChange={upload} />
        </label>
      </div>
      {status ? <p className={`silc-alert silc-alert--${status.kind}`} role="status">{status.text}</p> : null}
    </section>
  );
}

add('settings.page', { id: 'operators', base: 'settings', order: 20 });
// both email alerts wait the same minutes: the field is greyed out only while both are off
const notifyField = (f, values) => (f.key === 'notify.email_waiting_minutes' && !values['notify.email_waiting'] && !values['notify.email_escalation'] ? { ...f, disabled: true } : f);
add('settings.page', { id: 'notifications', base: 'settings', order: 30, decorate: notifyField });
add('settings.page', { id: 'privacy', base: 'settings', order: 40 });
add('settings.page', { id: 'realtime', base: 'settings', order: 50 });
add('settings.page', { id: 'transfer', base: 'settings', order: 80, standalone: Transfer, label: __('Export and import', 'sales-igniter-live-chat-ai-chatbot-lite'), kicker: __('Move a set-up from one site to another.', 'sales-igniter-live-chat-ai-chatbot-lite') });
add('settings.page', { id: 'audit', base: 'settings', order: 90, standalone: AuditLog, label: __('Audit log', 'sales-igniter-live-chat-ai-chatbot-lite'), kicker: () => text('audit.kicker') });
