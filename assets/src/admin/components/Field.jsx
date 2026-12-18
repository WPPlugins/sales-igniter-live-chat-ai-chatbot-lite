import { useState } from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';
import { label as text } from '../registry';

const DAYS = [
  ['mon', __('Monday', 'sales-igniter-live-chat-ai-chatbot-lite')],
  ['tue', __('Tuesday', 'sales-igniter-live-chat-ai-chatbot-lite')],
  ['wed', __('Wednesday', 'sales-igniter-live-chat-ai-chatbot-lite')],
  ['thu', __('Thursday', 'sales-igniter-live-chat-ai-chatbot-lite')],
  ['fri', __('Friday', 'sales-igniter-live-chat-ai-chatbot-lite')],
  ['sat', __('Saturday', 'sales-igniter-live-chat-ai-chatbot-lite')],
  ['sun', __('Sunday', 'sales-igniter-live-chat-ai-chatbot-lite')],
];

let uid = 0;

// A setting's help and choices can be reworded with setLabels(), as `setting.<key>.help` and `setting.<key>.<choice>`.
// A label of null keeps the server's words.
const said = (key, server) => {
  const words = text(key);
  return words === key || words === null ? server : words;
};
const worded = (f) => ({
  ...f,
  help: said(`setting.${f.key}.help`, f.help),
  options: f.options && Object.fromEntries(Object.entries(f.options).map(([v, words]) => [v, said(`setting.${f.key}.${v}`, words)])),
});

/** One settings field, drawn from its registry declaration. */
export function Field({ field: declared, value, error, onChange }) {
  const field = worded(declared);
  const [id] = useState(() => `silc-f-${++uid}`);
  const helpId = `${id}-help`;
  const errId = `${id}-err`;
  const noteId = `${id}-note`;
  const described = [field.notice ? noteId : null, field.help ? helpId : null, error ? errId : null].filter(Boolean).join(' ') || undefined;
  const common = { id, 'aria-describedby': described, 'aria-invalid': error ? 'true' : undefined, disabled: field.disabled ? true : undefined };
  // a note the screen adds for this field right now (e.g. "the AI agent is off"), shown above the help
  const notice = field.notice ? <p className="silc-field__notice" id={noteId}>{field.notice}</p> : null;

  if (field.type === 'bool') {
    return (
      <div className={`silc-field silc-field--switch${error ? ' has-error' : ''}`}>
        <button
          type="button"
          role="switch"
          aria-checked={value ? 'true' : 'false'}
          className={`silc-switch${value ? ' is-on' : ''}`}
          onClick={() => onChange(!value)}
          {...common}
        >
          <i />
        </button>
        <label htmlFor={id} className="silc-field__label">{field.label}</label>
        {notice}
        {field.help ? <p className="silc-help" id={helpId}>{field.help}</p> : null}
        {error ? <p className="silc-field__error" id={errId}>{error}</p> : null}
      </div>
    );
  }

  let control;
  switch (field.type) {
    case 'int':
    case 'number':
      control = (
        <input
          type="number"
          className="silc-input silc-input--short"
          min={field.min}
          max={field.max}
          step={field.type === 'int' ? 1 : 'any'}
          value={value ?? ''}
          onChange={(e) => onChange(e.target.value === '' ? '' : Number(e.target.value))}
          {...common}
        />
      );
      break;
    case 'text':
      control = <textarea className="silc-input" rows={4} maxLength={field.max_length} value={value ?? ''} onChange={(e) => onChange(e.target.value)} {...common} />;
      break;
    case 'html':
      // limited HTML (the chat terms), sanitised by the server
      control = <textarea className="silc-input silc-input--code" rows={10} maxLength={field.max_length} value={value ?? ''} onChange={(e) => onChange(e.target.value)} spellCheck={false} {...common} />;
      break;
    case 'enum':
      control = (
        <select className="silc-input" value={value ?? ''} onChange={(e) => onChange(e.target.value)} {...common}>
          {Object.entries(field.options || {}).map(([v, label]) => (
            <option key={v} value={v}>
              {label}
            </option>
          ))}
        </select>
      );
      break;
    case 'color':
      control = (
        <span className="silc-color">
          <input type="color" value={value || '#000000'} onChange={(e) => onChange(e.target.value.toUpperCase())} aria-label={sprintf(/* translators: %s: the name of a setting that is a colour */ __('%s picker', 'sales-igniter-live-chat-ai-chatbot-lite'), field.label)} />
          <input type="text" className="silc-input silc-input--short" value={value ?? ''} maxLength={7} onChange={(e) => onChange(e.target.value)} {...common} />
        </span>
      );
      break;
    case 'list':
      // a list with choices (the screen passes `options` as {value: label}) is a group of checkboxes
      if (field.options && typeof field.options === 'object' && Object.keys(field.options).length) {
        const picked = Array.isArray(value) ? value.map(String) : [];
        control = (
          <span className="silc-checks" role="group" aria-labelledby={`${id}-label`} aria-describedby={described}>
            {Object.entries(field.options).map(([v, label]) => (
              <label key={v} className="silc-check">
                <input
                  type="checkbox"
                  checked={picked.includes(String(v))}
                  disabled={field.disabled ? true : undefined}
                  onChange={(e) => onChange(e.target.checked ? [...picked, String(v)] : picked.filter((x) => x !== String(v)))}
                />
                <span>{label}</span>
              </label>
            ))}
          </span>
        );
        break;
      }
      control = (
        <textarea
          className="silc-input"
          rows={3}
          value={Array.isArray(value) ? value.join('\n') : value ?? ''}
          onChange={(e) => onChange(e.target.value.split(/[\n,]+/).map((s) => s.trim()).filter(Boolean))}
          {...common}
        />
      );
      break;
    case 'hours':
      control = <Hours id={id} value={value || {}} onChange={onChange} />;
      break;
    case 'string':
      if (Array.isArray(field.zones)) {
        control = <ZoneSelect field={field} value={value ?? ''} onChange={onChange} common={common} />;
        break;
      }
      control = <input type="text" className="silc-input" maxLength={field.max_length} value={value ?? ''} onChange={(e) => onChange(e.target.value)} {...common} />;
      break;
    case 'secret':
      control = <Secret id={id} value={value} onChange={onChange} described={described} />;
      break;
    default:
      control = <input type="text" className="silc-input" maxLength={field.max_length} value={value ?? ''} onChange={(e) => onChange(e.target.value)} {...common} />;
  }

  return (
    <div className={`silc-field${error ? ' has-error' : ''}`}>
      <label htmlFor={id} id={`${id}-label`} className="silc-field__label">{field.label}</label>
      {control}
      {notice}
      {field.help ? <p className="silc-help" id={helpId}>{field.help}</p> : null}
      {error ? <p className="silc-field__error" id={errId}>{error}</p> : null}
    </div>
  );
}

// WordPress's own offsets (Settings → General), stored as +05:30
const OFFSETS = [];
for (let h = -12; h <= 14; h += 0.5) OFFSETS.push(h);
OFFSETS.push(5.75, 8.75, 12.75, 13.75);
OFFSETS.sort((a, b) => a - b);
const offsetValue = (h) => `${h < 0 ? '-' : '+'}${String(Math.floor(Math.abs(h))).padStart(2, '0')}:${String(Math.round((Math.abs(h) % 1) * 60)).padStart(2, '0')}`;
const offsetLabel = (v) => `UTC${v[0]}${Number(v.slice(1, 3))}${v.slice(4) === '00' ? '' : `:${v.slice(4)}`}`;

/** A time zone picked from a list grouped by region, like Settings → General (QA LC-QA-34). */
function ZoneSelect({ field, value, onChange, common }) {
  const groups = {};
  for (const zone of field.zones) {
    const i = zone.indexOf('/');
    const region = i > 0 ? zone.slice(0, i) : 'UTC';
    (groups[region] = groups[region] || []).push(zone);
  }
  const offsets = OFFSETS.filter((h) => h !== 0).map(offsetValue);
  const known = field.zones.includes(value) || offsets.includes(value);
  const city = (zone) => (zone.includes('/') ? zone.slice(zone.indexOf('/') + 1) : zone).replace(/_/g, ' ').replace(/\//g, ' – ');
  return (
    <select className="silc-input" value={value} onChange={(e) => onChange(e.target.value)} {...common}>
      {!known && value ? <option value={value}>{value}</option> : null}
      {Object.entries(groups).map(([region, zones]) => (
        <optgroup key={region} label={region}>
          {zones.map((zone) => (
            <option key={zone} value={zone}>
              {city(zone)}
            </option>
          ))}
        </optgroup>
      ))}
      <optgroup label={__('Fixed offsets', 'sales-igniter-live-chat-ai-chatbot-lite')}>
        {offsets.map((v) => (
          <option key={v} value={v}>
            {offsetLabel(v)}
          </option>
        ))}
      </optgroup>
    </select>
  );
}

function Hours({ id, value, onChange }) {
  const set = (day, ranges) => onChange({ ...value, [day]: ranges });
  return (
    <div className="silc-hours" id={id}>
      {DAYS.map(([day, label]) => {
        const ranges = value[day] || [];
        const open = ranges.length > 0;
        const [from, to] = open ? ranges[0] : ['08:00', '18:00'];
        return (
          <div className="silc-hours__row" key={day}>
            <label className="silc-hours__day">
              <input type="checkbox" checked={open} onChange={(e) => set(day, e.target.checked ? [[from, to]] : [])} /> {label}
            </label>
            {open ? (
              <>
                <input type="time" className="silc-input silc-input--time" value={from} aria-label={sprintf(/* translators: %s: a day of the week; this labels the opening time field */ __('%s from', 'sales-igniter-live-chat-ai-chatbot-lite'), label)} onChange={(e) => set(day, [[e.target.value, to]])} />
                <span aria-hidden="true">–</span>
                <input type="time" className="silc-input silc-input--time" value={to} aria-label={sprintf(/* translators: %s: a day of the week; this labels the closing time field */ __('%s to', 'sales-igniter-live-chat-ai-chatbot-lite'), label)} onChange={(e) => set(day, [[from, e.target.value]])} />
              </>
            ) : (
              <span className="silc-muted">{__('Closed', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
            )}
          </div>
        );
      })}
    </div>
  );
}

/** Write-only: shows "Saved, ending 4f2a", never the value. */
function Secret({ id, value, onChange, described }) {
  const info = value && typeof value === 'object' ? value : { set: false };
  const [editing, setEditing] = useState(!info.set);
  if (typeof value === 'string' || (value && value.delete)) {
    // a pending change in the draft
    return (
      <span className="silc-secret">
        {value.delete ? <span className="silc-pill silc-pill--amber">{__('Will be removed when you save', 'sales-igniter-live-chat-ai-chatbot-lite')}</span> : <input type="password" className="silc-input" id={id} autoComplete="off" value={value} onChange={(e) => onChange(e.target.value)} aria-describedby={described} />}
      </span>
    );
  }
  if (!editing && info.set) {
    return (
      <span className="silc-secret">
        <span className={`silc-pill ${info.readable ? 'silc-pill--green' : 'silc-pill--red'}`}>
          {info.readable
            ? info.last4
              ? sprintf(/* translators: %s: the last characters of a saved key */ __('Saved, ending %s', 'sales-igniter-live-chat-ai-chatbot-lite'), info.last4)
              : __('Saved', 'sales-igniter-live-chat-ai-chatbot-lite')
            : __('Saved, but this site can no longer read it: replace it', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </span>
        <button type="button" className="silc-btn silc-btn--secondary silc-btn--small" onClick={() => setEditing(true)} id={id}>
          {_x('Replace', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </button>
        <button type="button" className="silc-btn silc-btn--link" onClick={() => onChange({ delete: true })}>
          {_x('Remove', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </button>
      </span>
    );
  }
  return (
    <span className="silc-secret">
      <input type="password" className="silc-input" id={id} autoComplete="off" placeholder={info.set ? __('Paste the new key', 'sales-igniter-live-chat-ai-chatbot-lite') : __('Paste the key', 'sales-igniter-live-chat-ai-chatbot-lite')} onChange={(e) => onChange(e.target.value)} aria-describedby={described} />
      {info.set ? (
        <button type="button" className="silc-btn silc-btn--link" onClick={() => setEditing(false)}>
          {__('Cancel', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </button>
      ) : null}
    </span>
  );
}
