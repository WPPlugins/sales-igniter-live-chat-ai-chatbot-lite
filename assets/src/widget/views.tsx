// The widget's screens: conversation list, pre-chat questions, the chat timeline and the composer.
import { ComponentChildren, Fragment } from 'preact';
import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'preact/hooks';
import { ApiError, Attachment, Contact, Conversation, Message, Status, TermsText } from './api';
import { emailCard, emailCardText } from './email-ask';
import { Icon } from './icons';
import { countryOptions, startCountry, toE164 } from './phone';
import { __, _x, sprintf } from '@wordpress/i18n';

export type PrechatValues = { name: string; email: string; topic: string; text: string; phone: string; country: string };

const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

// The words that can differ (the `labels` filter): an email left here starts a message to the team. Made when the chat
// starts (the translated words come with the boot data), never when this file loads.
const AWAY = (): string => __("Nobody from the team is online right now. Leave your email and your question, and they'll write to you.", 'sales-igniter-live-chat-ai-chatbot-lite');
// asked for a person and nobody could take the chat: the chat already said where the reply comes
const LATER = (): string => __("If you can't check back, leave your email and the team will write to you.", 'sales-igniter-live-chat-ai-chatbot-lite');
let words: SilcLabels | null = null;

/** A sentence with one `%s` as the words before and after it (the email in "The team will write to %s."). */
export function around(text: string): [string, string] {
  const at = text.indexOf('%s');
  return at < 0 ? [text + ' ', ''] : [text.slice(0, at), text.slice(at + 2)];
}

export function labels(): SilcLabels {
  return {
    emailNeeded: AWAY(),
    emailHint: __('So the team can write to you', 'sales-igniter-live-chat-ai-chatbot-lite'),
    awayText: AWAY(),
    laterText: LATER(),
    /* translators: %s: the visitor's email address */
    emailSaved: around(__('The team will write to %s.', 'sales-igniter-live-chat-ai-chatbot-lite')),
    emailLabel: __('Your email', 'sales-igniter-live-chat-ai-chatbot-lite'),
    emailButton: __('Leave my email', 'sales-igniter-live-chat-ai-chatbot-lite'),
  };
}

export function setLabels(next: SilcLabels): void {
  words = next;
}

/** The words in use: the `labels` filter's, else the defaults. */
const w = (): SilcLabels => words || labels();

function setting<T>(cfg: SilcWidgetBoot, key: string, fallback: T): T {
  const v = cfg.settings[key];
  return (v === undefined || v === null ? fallback : v) as T;
}

// ---- formatting -------------------------------------------------------------------------------------------------------

function time(at: string | null): string {
  return at ? new Date(at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '';
}

export function day(at: string | null): string {
  if (!at) {
    return '';
  }
  const d = new Date(at);
  const today = new Date();
  const yesterday = new Date(Date.now() - 86400000);
  if (d.toDateString() === today.toDateString()) {
    return __('Today', 'sales-igniter-live-chat-ai-chatbot-lite');
  }
  if (d.toDateString() === yesterday.toDateString()) {
    return __('Yesterday', 'sales-igniter-live-chat-ai-chatbot-lite');
  }
  return d.toLocaleDateString([], { day: 'numeric', month: 'short', year: d.getFullYear() === today.getFullYear() ? undefined : 'numeric' });
}

export function ago(at: string | null): string {
  if (!at) {
    return '';
  }
  const s = Math.max(0, (Date.now() - new Date(at).getTime()) / 1000);
  if (s < 60) {
    return _x('now', 'a moment ago', 'sales-igniter-live-chat-ai-chatbot-lite');
  }
  if (s < 3600) {
    /* translators: %d: minutes ago, shortened */
    return sprintf(__('%d min', 'sales-igniter-live-chat-ai-chatbot-lite'), Math.floor(s / 60));
  }
  if (s < 86400) {
    return time(at);
  }
  return day(at);
}

function size(bytes: number): string {
  /* translators: %s: a file size in megabytes */
  return bytes >= 1048576 ? sprintf(__('%s MB', 'sales-igniter-live-chat-ai-chatbot-lite'), (bytes / 1048576).toFixed(1)) : sprintf(/* translators: %s: a file size in kilobytes */ __('%s KB', 'sales-igniter-live-chat-ai-chatbot-lite'), Math.max(1, Math.round(bytes / 1024)));
}

const URL_RE = /\bhttps?:\/\/[^\s<>"']+/g;

/** The link guard (1.1.0): the hosts a link in an AI answer may point to, from the boot data; null = no guard. */
let linkHosts: string[] | null = null;

export function setLinkHosts(hosts: unknown): void {
  linkHosts = Array.isArray(hosts) ? hosts.map((h) => String(h).toLowerCase()) : null;
}

/** The host as the server compares it (Sites::hostKey): lower case, no "www.", the port when not the default. */
function hostKey(url: string): string {
  try {
    return new URL(url).host.toLowerCase().replace(/^www\./, '');
  } catch (e) {
    return '';
  }
}

/** Whether a web address in an AI answer stays a link: this website, the websites its AI reads, the answer's sources. */
export function aiLinkAllowed(url: string, sources?: { url: string }[]): boolean {
  if (linkHosts === null) {
    return true;
  }
  const key = hostKey(url);
  if (key === '') {
    return false;
  }
  return linkHosts.includes(key) || key === hostKey(location.href) || (sources || []).some((s) => hostKey(s.url) === key);
}

/**
 * Text with http(s) links made clickable. Everything else stays text (Preact escapes it). `guard`: an address it
 * refuses stays text (AI answers, the link guard).
 */
export function Linkified({ text, guard }: { text: string; guard?: (url: string) => boolean }) {
  const out: (string | preact.JSX.Element)[] = [];
  let last = 0;
  text.replace(URL_RE, (match: string, offset: number) => {
    let url = match;
    let tail = '';
    while (/[.,;:!?)\]]$/.test(url)) {
      tail = url.slice(-1) + tail;
      url = url.slice(0, -1);
    }
    out.push(text.slice(last, offset));
    out.push(
      guard && !guard(url) ? (
        url
      ) : (
        <a href={url} target="_blank" rel="noopener noreferrer nofollow">
          {url}
        </a>
      )
    );
    out.push(tail);
    last = offset + match.length;
    return match;
  });
  out.push(text.slice(last));
  return <>{out}</>;
}

// ---- conversation list ------------------------------------------------------------------------------------------------

export function Home({
  title,
  convs,
  siteName,
  onOpen,
  onNew,
  extra,
  footer,
}: {
  title: string;
  convs: Conversation[];
  siteName: string;
  onOpen: (id: string) => void;
  onNew: () => void;
  extra?: ComponentChildren;
  footer?: ComponentChildren;
}) {
  return (
    <div class="body body--home">
      <h2 class="title">{title}</h2>
      {convs.length ? <p class="label">{__('Your conversations', 'sales-igniter-live-chat-ai-chatbot-lite')}</p> : null}
      <ul class="convs" hidden={!convs.length}>
        {convs.map((c) => (
          <li key={c.id}>
            <button type="button" class="conv" onClick={() => onOpen(c.id)}>
              <span class="av">{c.agent ? c.agent.initials : (siteName || '?').slice(0, 1).toUpperCase()}</span>
              <span class="conv__text">
                <span class="conv__line">
                  <strong>{c.agent ? c.agent.name : siteName}</strong>
                  <span class="conv__time">{ago(c.lastMessageAt)}</span>
                </span>
                <span class="conv__line">
                  <span class="conv__preview">{c.preview || sprintf(/* translators: %s: a conversation's number */ __('Conversation %s', 'sales-igniter-live-chat-ai-chatbot-lite'), c.ref)}</span>
                  {c.unread ? <span class="unread">{c.unread}</span> : c.status === 'resolved' ? <span class="pill">{_x('Closed', 'conversation status', 'sales-igniter-live-chat-ai-chatbot-lite')}</span> : null}
                </span>
              </span>
            </button>
          </li>
        ))}
      </ul>
      <button type="button" class="btn-p wide" onClick={onNew} data-autofocus>
        <Icon name="plus" size={16} width={2.4} /> {__('New conversation', 'sales-igniter-live-chat-ai-chatbot-lite')}
      </button>
      {extra}
      {footer}
    </div>
  );
}

// ---- phone numbers ----------------------------------------------------------------------------------------------------

/** The country the phone field starts on (the setting: this site's, or the visitor's from their browser). */
export function firstCountry(cfg: SilcWidgetBoot): string {
  const nav = typeof navigator !== 'undefined' ? navigator : null;
  const langs = nav ? (nav.languages && nav.languages.length ? nav.languages : [nav.language || '']) : [];
  return startCountry(cfg.phoneCountry || '', String(setting(cfg, 'phone.country', 'site')), langs);
}

/** Whether the chat asks for phone numbers at all (the pre-chat question or "Call me back"). */
export function phoneAsked(cfg: SilcWidgetBoot): boolean {
  return String(setting(cfg, 'prechat.phone', 'off')) !== 'off' || Boolean(setting(cfg, 'phone.callback', false));
}

/** A phone number field: the country (its calling code) and the number, read as E.164 when sent. */
export function PhoneField({
  id,
  label,
  country,
  value,
  required,
  error,
  consent,
  onCountry,
  onValue,
}: {
  id: string;
  label: string;
  country: string;
  value: string;
  required: boolean;
  error?: string;
  consent?: string;
  onCountry: (c: string) => void;
  onValue: (v: string) => void;
}) {
  const options = useMemo(() => countryOptions((typeof document !== 'undefined' && document.documentElement.lang) || 'en'), []);
  return (
    <div class="field">
      <span class="field__label" id={id + '-label'}>
        {label}
        {required ? '' : <span class="muted"> {__('(optional)', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>}
      </span>
      <div class="phone">
        <select
          class="phone__country"
          value={country}
          aria-label={__('Country code', 'sales-igniter-live-chat-ai-chatbot-lite')}
          onChange={(e) => onCountry((e.currentTarget as HTMLSelectElement).value)}
        >
          {options.map((o) => (
            <option key={o.value} value={o.value}>
              {o.label}
            </option>
          ))}
        </select>
        <input
          type="tel"
          value={value}
          onInput={(e) => onValue((e.currentTarget as HTMLInputElement).value)}
          autocomplete="tel-national"
          inputMode="tel"
          aria-labelledby={id + '-label'}
          aria-required={required ? 'true' : undefined}
          aria-invalid={error ? 'true' : undefined}
          aria-describedby={error ? id + '-err' : consent ? id + '-note' : undefined}
          maxLength={40}
        />
      </div>
      {error ? (
        <span class="field__error" id={id + '-err'}>
          {error}
        </span>
      ) : null}
      {consent ? (
        <span class="field__note" id={id + '-note'}>
          {consent}
        </span>
      ) : null}
    </div>
  );
}

/** "Add your phone number" from the chat's header: the number on its own, saved to the visitor's contact. */
function PhoneCard({
  cfg,
  contact,
  onPhone,
  onClose,
}: {
  cfg: SilcWidgetBoot;
  contact: Contact;
  onPhone: (phone: string, country: string, callback: boolean, when: string) => Promise<string | null>;
  onClose: () => void;
}) {
  const [country, setCountry] = useState(() => firstCountry(cfg));
  const [phone, setPhone] = useState(contact && contact.phone ? contact.phone : '');
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  // opened from the header: bring it into view (it sits under the messages)
  const box = useRef<HTMLFormElement>(null);
  useEffect(() => {
    if (box.current && box.current.scrollIntoView) {
      box.current.scrollIntoView({ block: 'nearest' });
    }
  }, []);
  return (
    <form
      ref={box}
      class="card"
      noValidate
      onSubmit={async (e) => {
        e.preventDefault();
        if (!toE164(phone, country)) {
          setProblem(__('Please check the phone number.', 'sales-igniter-live-chat-ai-chatbot-lite'));
          return;
        }
        setBusy(true);
        const failed = await onPhone(phone.trim(), country, false, '');
        setBusy(false);
        setProblem(failed);
        if (!failed) {
          onClose();
        }
      }}
    >
      <PhoneField
        id="silc-phone-card"
        label={__('Your phone number', 'sales-igniter-live-chat-ai-chatbot-lite')}
        country={country}
        value={phone}
        required
        error={problem || undefined}
        consent={String(setting(cfg, 'phone.consent_text', '')) || undefined}
        onCountry={setCountry}
        onValue={setPhone}
      />
      <div class="card__row">
        <button type="submit" class="btn-p" disabled={busy}>
          {__('Save my number', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </button>
        <button type="button" class="btn-link" onClick={onClose}>
          {__('Cancel', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </button>
      </div>
    </form>
  );
}

// ---- pre-chat ---------------------------------------------------------------------------------------------------------

export function Prechat({
  cfg,
  status,
  values: initial,
  onStart,
  onSkip,
  extra,
  terms,
}: {
  cfg: SilcWidgetBoot;
  status: Status | null;
  values: PrechatValues;
  onStart: (values: PrechatValues) => void;
  onSkip: (values: PrechatValues) => void;
  extra?: ComponentChildren;
  /** the chat terms line, under the Start chat button */
  terms?: ComponentChildren;
}) {
  const [values, setValues] = useState(() => (initial.country ? initial : { ...initial, country: firstCountry(cfg) }));
  const [errors, setErrors] = useState<Record<string, string>>({});
  const nameMode = String(setting(cfg, 'prechat.name', 'optional'));
  const emailMode = String(setting(cfg, 'prechat.email', 'required_offline'));
  const phoneMode = String(setting(cfg, 'prechat.phone', 'off'));
  const online = Boolean(status && status.online);
  const nameRequired = nameMode === 'required';
  const emailRequired = emailMode === 'required' || (emailMode === 'required_offline' && !online && !(status && status.ai));
  const phoneRequired = phoneMode === 'required' || (phoneMode === 'required_offline' && !online && !(status && status.ai));
  const canSkip = Boolean(setting(cfg, 'prechat.allow_skip', true)) && !nameRequired && !emailRequired && !phoneRequired;

  const set = (key: keyof PrechatValues) => (e: Event) => {
    const v = (e.currentTarget as HTMLInputElement).value;
    setValues((x) => ({ ...x, [key]: v }));
  };

  const check = (needText: boolean): Record<string, string> => {
    const found: Record<string, string> = {};
    if (nameRequired && !values.name.trim()) {
      found.name = __('Please tell us your name.', 'sales-igniter-live-chat-ai-chatbot-lite');
    }
    if (values.email.trim() && !EMAIL.test(values.email.trim())) {
      found.email = __('Please check the email address.', 'sales-igniter-live-chat-ai-chatbot-lite');
    } else if (emailRequired && !values.email.trim()) {
      found.email = online ? __('Please add your email.', 'sales-igniter-live-chat-ai-chatbot-lite') : w().emailNeeded;
    }
    if (values.phone.trim() && !toE164(values.phone, values.country)) {
      found.phone = __('Please check the phone number.', 'sales-igniter-live-chat-ai-chatbot-lite');
    } else if (phoneRequired && !values.phone.trim()) {
      found.phone = __('Please add your phone number.', 'sales-igniter-live-chat-ai-chatbot-lite');
    }
    if (needText && !values.text.trim()) {
      found.text = __('Please write your question.', 'sales-igniter-live-chat-ai-chatbot-lite');
    }
    return found;
  };

  const field = (key: 'name' | 'email' | 'topic', label: string, type: string, placeholder: string, required: boolean, autocomplete: string) => (
    <label class="field">
      <span class="field__label">
        {label}
        {required ? '' : <span class="muted"> {__('(optional)', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>}
      </span>
      <input
        type={type}
        value={values[key]}
        onInput={set(key)}
        placeholder={placeholder}
        autocomplete={autocomplete}
        aria-required={required ? 'true' : undefined}
        aria-invalid={errors[key] ? 'true' : undefined}
        aria-describedby={errors[key] ? `silc-err-${key}` : undefined}
        maxLength={key === 'email' ? 254 : 100}
      />
      {errors[key] ? (
        <span class="field__error" id={`silc-err-${key}`}>
          {errors[key]}
        </span>
      ) : null}
    </label>
  );

  return (
    <form
      class="body body--prechat"
      noValidate
      onSubmit={(e) => {
        e.preventDefault();
        const found = check(true);
        setErrors(found);
        if (!Object.keys(found).length) {
          onStart(values);
        }
      }}
    >
      <h2 class="title">{String(setting(cfg, 'widget.title', __('Hi, how can we help?', 'sales-igniter-live-chat-ai-chatbot-lite')))}</h2>
      <p class="sub">
        {online || (status && status.ai)
          ? String(setting(cfg, 'widget.reply_time', __('Usually replies in a few minutes', 'sales-igniter-live-chat-ai-chatbot-lite')))
          : String(setting(cfg, 'widget.away_text', w().awayText))}
      </p>
      {nameMode !== 'off' ? field('name', __('Your name', 'sales-igniter-live-chat-ai-chatbot-lite'), 'text', '', nameRequired, 'name') : null}
      {emailMode !== 'off' ? field('email', __('Email', 'sales-igniter-live-chat-ai-chatbot-lite'), 'email', w().emailHint, emailRequired, 'email') : null}
      {phoneMode !== 'off' ? (
        <PhoneField
          id="silc-phone"
          label={__('Phone', 'sales-igniter-live-chat-ai-chatbot-lite')}
          country={values.country}
          value={values.phone}
          required={phoneRequired}
          error={errors.phone}
          consent={String(setting(cfg, 'phone.consent_text', '')) || undefined}
          onCountry={(c) => setValues((x) => ({ ...x, country: c }))}
          onValue={(v) => setValues((x) => ({ ...x, phone: v }))}
        />
      ) : null}
      {setting(cfg, 'prechat.topic', false) ? field('topic', __('What is it about?', 'sales-igniter-live-chat-ai-chatbot-lite'), 'text', '', false, 'off') : null}
      <label class="field">
        <span class="field__label">{__('Your question', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
        <textarea
          rows={3}
          value={values.text}
          onInput={set('text')}
          aria-invalid={errors.text ? 'true' : undefined}
          aria-describedby={errors.text ? 'silc-err-text' : undefined}
          data-autofocus
          maxLength={5000}
        />
        {errors.text ? (
          <span class="field__error" id="silc-err-text">
            {errors.text}
          </span>
        ) : null}
      </label>
      <button type="submit" class="btn-p wide">
        {__('Start chat', 'sales-igniter-live-chat-ai-chatbot-lite')}
      </button>
      {terms}
      {canSkip ? (
        <button
          type="button"
          class="btn-link"
          onClick={() => {
            const found = check(false);
            setErrors(found);
            if (!Object.keys(found).length) {
              onSkip(values);
            }
          }}
        >
          {__('Skip, just chat', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </button>
      ) : null}
      {emailMode !== 'off' && setting(cfg, 'prechat.privacy_text', '') ? <p class="privacy">{String(setting(cfg, 'prechat.privacy_text', ''))}</p> : null}
      {extra}
    </form>
  );
}

// ---- the chat ---------------------------------------------------------------------------------------------------------

/** The AI's answer while it streams in: the text so far, a status line ("Checking the details…"), and the seq it
 * answers after (once a saved AI message is past it, the saved one shows instead). */
export type AiStream = { text: string; status: string | null; after: number };

export function ChatView({
  cfg,
  status,
  contact,
  conversation,
  messages,
  typing,
  stream,
  error,
  onDismissError,
  onRetry,
  onHandoff,
  onEmail,
  onPhone,
  phoneOpen = false,
  onPhoneClose,
  onRate,
  askEmail = true,
  extra = null,
  bubble,
}: {
  cfg: SilcWidgetBoot;
  status: Status | null;
  contact: Contact;
  /** false: the chat doesn't ask for an email */
  askEmail?: boolean;
  /** more of the message area, after the email card */
  extra?: ComponentChildren;
  bubble?: SilcBubbleParts;
  conversation: Conversation | null;
  messages: Message[];
  typing: boolean;
  stream: AiStream | null;
  error: string | null;
  onDismissError: () => void;
  onRetry: (m: Message) => void;
  onHandoff: () => void;
  onEmail: (email: string) => Promise<string | null>;
  /** the visitor's phone number, and a call-back request (`callback`, `when`): an error message or null */
  onPhone?: (phone: string, country: string, callback: boolean, when: string) => Promise<string | null>;
  /** "Add your phone number" was clicked in the header */
  phoneOpen?: boolean;
  onPhoneClose?: () => void;
  onRate: (rating: 'good' | 'bad', comment: string) => Promise<string | null>;
}) {
  const scroller = useRef<HTMLDivElement>(null);
  const stick = useRef(true);
  const lastContactSeq = messages.reduce((max, m) => (m.author === 'contact' && !m.local && m.seq > max ? m.seq : max), 0);

  useLayoutEffect(() => {
    const el = scroller.current;
    if (el && stick.current) {
      el.scrollTop = el.scrollHeight;
    }
  }, [messages.length, typing, error, conversation && conversation.handler, stream && stream.text.length, stream && stream.status]);

  const streaming = stream && !messages.some((m) => m.author === 'ai' && !m.local && m.seq > stream.after) ? stream : null;
  const last = messages.length ? messages[messages.length - 1] : null;
  const offerPerson = Boolean(conversation && conversation.offerPerson);

  const offline = Boolean(status && !status.online && !status.ai);
  let prevDay = '';
  let prevAuthor = '';

  return (
    <div
      class="msgs"
      ref={scroller}
      role="log"
      aria-live="polite"
      aria-relevant="additions"
      aria-label={__('Messages', 'sales-igniter-live-chat-ai-chatbot-lite')}
      onScroll={(e) => {
        const el = e.currentTarget as HTMLDivElement;
        stick.current = el.scrollHeight - el.scrollTop - el.clientHeight < 60;
      }}
    >
      {!messages.length ? (
        <div class="intro">
          <h2 class="title">{String(setting(cfg, 'widget.title', __('Hi, how can we help?', 'sales-igniter-live-chat-ai-chatbot-lite')))}</h2>
          <p class="sub">
            {offline
              ? String(setting(cfg, 'widget.away_text', w().awayText))
              : String(setting(cfg, 'widget.reply_time', __('Usually replies in a few minutes', 'sales-igniter-live-chat-ai-chatbot-lite')))}
          </p>
        </div>
      ) : null}

      {messages.map((m, i) => {
        const d = day(m.at);
        const divider = d !== prevDay ? d : '';
        prevDay = d;
        const next = messages[i + 1];
        const groupStart = divider !== '' || prevAuthor !== m.author + (m.name || '');
        prevAuthor = m.author + (m.name || '');
        const groupEnd = !next || next.author + (next.name || '') !== m.author + (m.name || '') || day(next.at) !== d;
        return (
          <Fragment key={m.key || m.seq}>
            {divider ? (
              <div class="divider">
                <span>{divider}</span>
              </div>
            ) : null}
            <Bubble
              m={m}
              groupStart={groupStart}
              groupEnd={groupEnd}
              seen={Boolean(conversation && m.seq === lastContactSeq && conversation.seenUpto >= m.seq)}
              onRetry={onRetry}
              parts={bubble}
            />
          </Fragment>
        );
      })}

      {typing ? (
        <div class="row row--them">
          <div class="bubble bubble--them bubble--typing" aria-label={__('Typing', 'sales-igniter-live-chat-ai-chatbot-lite')}>
            <span class="dots" aria-hidden="true">
              <i />
              <i />
              <i />
            </span>
          </div>
        </div>
      ) : null}

      {streaming ? (
        // hidden from screen readers while it changes; the saved answer is announced when it lands
        <div class={`row row--them${!last || last.author !== 'ai' ? ' row--start' : ''}`} aria-hidden="true">
          {!last || last.author !== 'ai' ? (
            <span class="who">
              <span class="av av--sm av--ai">
                <Icon name="spark" size={13} />
              </span>
              {__('AI assistant', 'sales-igniter-live-chat-ai-chatbot-lite')}
            </span>
          ) : null}
          {streaming.text ? (
            <div class="bubble bubble--ai is-streaming">
              <Linkified text={streaming.text} guard={(url) => aiLinkAllowed(url)} />
            </div>
          ) : (
            <div class="bubble bubble--ai bubble--typing">
              <span class="dots">
                <i />
                <i />
                <i />
              </span>
            </div>
          )}
          {streaming.status ? <span class="meta">{streaming.status}</span> : null}
        </div>
      ) : null}

      {conversation && conversation.handler === 'ai' && conversation.status !== 'resolved' && !streaming ? (
        <>
          {offerPerson ? <p class="offer">{__('Not what you needed? Someone from the team can take over.', 'sales-igniter-live-chat-ai-chatbot-lite')}</p> : null}
          <div class="chips">
            <button type="button" class={`chip${offerPerson ? ' chip--strong' : ''}`} onClick={onHandoff}>
              <Icon name="user" size={15} /> {__('Talk to a person', 'sales-igniter-live-chat-ai-chatbot-lite')}
            </button>
          </div>
        </>
      ) : null}

      {emailCard({
        hasConversation: Boolean(conversation),
        offline,
        replyLater: Boolean(conversation && conversation.replyLater),
        askEmail,
        email: contact && contact.email ? contact.email : null,
      }) ? (
        <EmailCard
          cfg={cfg}
          contact={contact}
          conversation={conversation}
          onEmail={onEmail}
          onPhone={onPhone}
          text={emailCardText(offline) === 'away' ? String(setting(cfg, 'widget.away_text', w().awayText)) : w().laterText || LATER()}
        />
      ) : null}

      {phoneOpen && onPhone && onPhoneClose ? <PhoneCard cfg={cfg} contact={contact} onPhone={onPhone} onClose={onPhoneClose} /> : null}

      {extra}

      {conversation && conversation.status === 'resolved' ? <p class="system">{__('This conversation is closed. Write below to open it again.', 'sales-igniter-live-chat-ai-chatbot-lite')}</p> : null}

      {conversation && conversation.rating ? (
        <p class="system">{__('Thanks for rating this chat.', 'sales-igniter-live-chat-ai-chatbot-lite')}</p>
      ) : conversation && conversation.canRate ? (
        <Rate question={String(setting(cfg, 'csat.question', __('How was this chat?', 'sales-igniter-live-chat-ai-chatbot-lite')))} onRate={onRate} />
      ) : null}

      {error ? (
        <div class="alert" role="alert">
          <span>{error}</span>
          <button type="button" class="ibtn" aria-label={__('Dismiss', 'sales-igniter-live-chat-ai-chatbot-lite')} onClick={onDismissError}>
            <Icon name="close" size={16} />
          </button>
        </div>
      ) : null}
    </div>
  );
}

/** One message. `parts`: what extras add to it. */
export function Bubble({
  m,
  groupStart,
  groupEnd,
  seen,
  onRetry,
  parts,
}: {
  m: Message;
  groupStart: boolean;
  groupEnd: boolean;
  seen: boolean;
  onRetry: (m: Message) => void;
  parts?: SilcBubbleParts;
}) {
  const own = parts && parts.message ? parts.message(m) : null;
  if (own) {
    return <>{own}</>;
  }
  if (m.author === 'system') {
    return <p class="system">{m.text}</p>;
  }
  const mine = m.author === 'contact';
  const files = m.attachments || [];
  const textIsFiles = files.length > 0 && files.map((f) => f.name).join(', ') === m.text;
  return (
    <div class={`row ${mine ? 'row--me' : 'row--them'}${groupStart ? ' row--start' : ''}`}>
      {!mine && groupStart ? (
        <span class="who">
          {m.author === 'ai' ? (
            <span class="av av--sm av--ai" aria-hidden="true">
              <Icon name="spark" size={13} />
            </span>
          ) : (
            <span class="av av--sm" aria-hidden="true">
              {m.initials || '?'}
            </span>
          )}
          {m.name || __('Support', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </span>
      ) : null}
      {m.text && !textIsFiles ? (
        <div class={`bubble ${mine ? 'bubble--me' : m.author === 'ai' ? 'bubble--ai' : 'bubble--them'}${m.local ? ' is-' + m.local : ''}`}>
          {parts && parts.top ? parts.top(m) : null}
          <Linkified text={m.text} guard={m.author === 'ai' ? (url) => aiLinkAllowed(url, m.sources) : undefined} />
        </div>
      ) : null}
      {m.author === 'ai' && m.sources && m.sources.length ? (
        <div class="sources">
          <span class="sources__label">{__('From our help docs:', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
          {m.sources.map((src) => (
            <a key={src.url} href={src.url} target="_blank" rel="noopener" title={src.heading ? src.title + ' › ' + src.heading : src.title}>
              {src.heading || src.title || src.url}
            </a>
          ))}
        </div>
      ) : null}
      {files.length ? (
        <div class="files">
          {files.map((f) =>
            f.image ? (
              <a key={f.id} href={f.url} target="_blank" rel="noopener noreferrer" class="thumb">
                <img src={f.url} alt={f.name} loading="lazy" />
              </a>
            ) : (
              <a key={f.id} href={f.url} target="_blank" rel="noopener noreferrer" class="file">
                <Icon name="file" size={16} />
                <span class="file__name">{f.name}</span>
                <span class="muted">{size(f.bytes)}</span>
              </a>
            )
          )}
        </div>
      ) : null}
      {m.local === 'failed' ? (
        <button type="button" class="meta meta--failed" onClick={() => onRetry(m)}>
          {__('Not sent. Try again', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </button>
      ) : m.local === 'sending' ? (
        <span class="meta">{__('Sending…', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
      ) : groupEnd || seen ? (
        <span class="meta">
          {time(m.at)}
          {seen ? ' · ' + _x('Seen', 'message status', 'sales-igniter-live-chat-ai-chatbot-lite') : ''}
        </span>
      ) : null}
    </div>
  );
}

function EmailCard({
  cfg,
  contact,
  conversation,
  onEmail,
  onPhone,
  text,
}: {
  cfg: SilcWidgetBoot;
  contact: Contact;
  conversation: Conversation | null;
  onEmail: (email: string) => Promise<string | null>;
  onPhone?: (phone: string, country: string, callback: boolean, when: string) => Promise<string | null>;
  text: string;
}) {
  const [email, setEmail] = useState('');
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  // the phone part (2026-12-08): the number when the site asks for phones, and "Call me back" when it offers call backs
  const callbackOn = Boolean(onPhone) && Boolean(setting(cfg, 'phone.callback', false));
  const phoneOn = Boolean(onPhone) && phoneAsked(cfg);
  const [country, setCountry] = useState(() => firstCountry(cfg));
  const [phone, setPhone] = useState(contact && contact.phone ? contact.phone : '');
  const [callMe, setCallMe] = useState(false);
  const [when, setWhen] = useState('');
  const [phoneProblem, setPhoneProblem] = useState<string | null>(null);
  const hasEmail = Boolean(contact && contact.email);
  const asked = conversation && conversation.callback ? conversation.callback : null;

  const saved = hasEmail ? (
    <div class="card card--ok" role="status">
      <Icon name="check" size={16} width={2.4} />
      <span>
        {w().emailSaved[0]}
        <strong>{(contact as NonNullable<Contact>).email}</strong>
        {w().emailSaved[1]}
      </span>
    </div>
  ) : null;
  const calling = asked ? (
    <div class="card card--ok" role="status">
      <Icon name="phone" size={16} />
      <span>
        {asked.when
          ? sprintf(
              /* translators: 1: the visitor's phone number, 2: when they would like the call, in their words */
              __('The team will call you back at %1$s (best time: %2$s).', 'sales-igniter-live-chat-ai-chatbot-lite'),
              asked.phone || '',
              asked.when
            )
          : sprintf(
              /* translators: %s: the visitor's phone number */
              __('The team will call you back at %s.', 'sales-igniter-live-chat-ai-chatbot-lite'),
              asked.phone || ''
            )}
      </span>
    </div>
  ) : null;
  // nothing more to ask: the address is on file, and a call back is asked for or not offered
  if (hasEmail && (!callbackOn || asked)) {
    return (
      <>
        {saved}
        {calling}
      </>
    );
  }
  // with the address on file the form is only the call back; once it is asked for, the form is only the address
  const callMeNow = callMe && !asked;
  const wantCall = callMeNow || hasEmail;
  const phoneOnly = hasEmail || (callMeNow && phone.trim() !== '');
  return (
    <>
      {saved}
      {calling}
      {asked && hasEmail ? null : (
        <form
          class="card"
          noValidate
          onSubmit={async (e) => {
            e.preventDefault();
            const typed = email.trim();
            const emailBad = !hasEmail && (typed ? !EMAIL.test(typed) : !phoneOnly);
            const phoneBad = phone.trim() !== '' && !toE164(phone, country);
            const phoneMissing = wantCall && phone.trim() === '';
            setProblem(emailBad ? __('Please check the email address.', 'sales-igniter-live-chat-ai-chatbot-lite') : null);
            setPhoneProblem(
              phoneBad ? __('Please check the phone number.', 'sales-igniter-live-chat-ai-chatbot-lite') : phoneMissing ? __('Please add your phone number.', 'sales-igniter-live-chat-ai-chatbot-lite') : null
            );
            if (emailBad || phoneBad || phoneMissing) {
              return;
            }
            setBusy(true);
            if (!hasEmail && typed) {
              const failed = await onEmail(typed);
              if (failed) {
                setProblem(failed);
                setBusy(false);
                return;
              }
            }
            if (onPhone && phone.trim() && (wantCall || !(contact && contact.phone === toE164(phone, country)))) {
              setPhoneProblem(await onPhone(phone.trim(), country, wantCall && callbackOn, when.trim()));
            }
            setBusy(false);
          }}
        >
          <p class="card__text">
            {hasEmail ? __('Rather talk? Leave your number and a good time, and the team will call you back.', 'sales-igniter-live-chat-ai-chatbot-lite') : text}
          </p>
          {hasEmail ? null : (
            <label class="field">
              <span class="field__label">
                {w().emailLabel}
                {phoneOnly ? <span class="muted"> {__('(optional)', 'sales-igniter-live-chat-ai-chatbot-lite')}</span> : ''}
              </span>
              <input
                type="email"
                value={email}
                onInput={(e) => setEmail((e.currentTarget as HTMLInputElement).value)}
                autocomplete="email"
                aria-invalid={problem ? 'true' : undefined}
                aria-describedby={problem ? 'silc-err-card' : undefined}
                maxLength={254}
              />
              {problem ? (
                <span class="field__error" id="silc-err-card">
                  {problem}
                </span>
              ) : null}
            </label>
          )}
          {phoneOn && !asked ? (
            <PhoneField
              id="silc-card-phone"
              label={__('Phone', 'sales-igniter-live-chat-ai-chatbot-lite')}
              country={country}
              value={phone}
              required={wantCall}
              error={phoneProblem || undefined}
              consent={String(setting(cfg, 'phone.consent_text', '')) || undefined}
              onCountry={setCountry}
              onValue={setPhone}
            />
          ) : null}
          {callbackOn && !asked && !hasEmail ? (
            <label class="check">
              <input type="checkbox" checked={callMe} onChange={(e) => setCallMe((e.currentTarget as HTMLInputElement).checked)} />{' '}
              {__('Call me back', 'sales-igniter-live-chat-ai-chatbot-lite')}
            </label>
          ) : null}
          {callbackOn && !asked && wantCall ? (
            <label class="field">
              <span class="field__label">
                {__('Best time to call', 'sales-igniter-live-chat-ai-chatbot-lite')} <span class="muted">{__('(optional)', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
              </span>
              <input
                type="text"
                value={when}
                onInput={(e) => setWhen((e.currentTarget as HTMLInputElement).value)}
                placeholder={__('e.g. weekdays after 3pm', 'sales-igniter-live-chat-ai-chatbot-lite')}
                maxLength={80}
              />
            </label>
          ) : null}
          <button type="submit" class="btn-p wide" disabled={busy}>
            {hasEmail || (callMeNow && !email.trim()) ? (
              <>
                <Icon name="phone" size={16} /> {__('Call me back', 'sales-igniter-live-chat-ai-chatbot-lite')}
              </>
            ) : (
              <>
                <Icon name="mail" size={16} /> {w().emailButton}
              </>
            )}
          </button>
        </form>
      )}
    </>
  );
}

// ---- composer ---------------------------------------------------------------------------------------------------------

type Pending = { key: string; name: string; state: 'uploading' | 'done' | 'failed'; file?: Attachment; problem?: string };

export function Composer({
  canAttach,
  closed,
  onSend,
  onTyping,
  upload,
  terms,
  parts = [],
}: {
  canAttach: boolean;
  closed: boolean;
  onSend: (text: string, files: Attachment[]) => Promise<boolean>;
  onTyping: (text: string) => void;
  upload: (file: File) => Promise<Attachment>;
  /** the chat terms line, above the message box before the first message */
  terms?: ComponentChildren;
  /** lines above the message box (one may hold the message back) and buttons in its row */
  parts?: SilcComposerPart[];
}) {
  const [text, setText] = useState('');
  const added = parts.map((part) => part({ text, setText, closed }));
  const blocked = added.some((a) => a.block);
  const [files, setFiles] = useState<Pending[]>([]);
  const area = useRef<HTMLTextAreaElement>(null);
  const picker = useRef<HTMLInputElement>(null);

  const grow = (): void => {
    const el = area.current;
    if (el) {
      el.style.height = 'auto';
      el.style.height = Math.min(el.scrollHeight, 120) + 'px';
    }
  };
  useEffect(grow, [text]);

  const busy = files.some((f) => f.state === 'uploading');
  const ready = files.filter((f) => f.state === 'done' && f.file).map((f) => f.file as Attachment);
  const empty = !text.trim() && !ready.length;

  const submit = async (): Promise<void> => {
    if (empty || busy || blocked) {
      return;
    }
    const sending = text.trim();
    setText('');
    setFiles([]);
    added.forEach((a) => a.reset && a.reset());
    const ok = await onSend(sending, ready);
    if (!ok && area.current && !area.current.value) {
      // failed: the bubble offers "Try again"; nothing else to restore
    }
    if (area.current) {
      area.current.focus();
    }
  };

  const add = (list: FileList | null): void => {
    if (!list) {
      return;
    }
    Array.from(list)
      .slice(0, 5)
      .forEach((file) => {
        const key = 'f' + Date.now() + Math.random().toString(36).slice(2, 6);
        setFiles((x) => [...x, { key, name: file.name, state: 'uploading' }]);
        upload(file)
          .then((att) => setFiles((x) => x.map((f) => (f.key === key ? { ...f, state: 'done', file: att } : f))))
          .catch((e: ApiError) => setFiles((x) => x.map((f) => (f.key === key ? { ...f, state: 'failed', problem: e.message } : f))));
      });
  };

  return (
    <form
      class={`composer${closed ? ' composer--closed' : ''}`}
      onSubmit={(e) => {
        e.preventDefault();
        void submit();
      }}
    >
      {files.length ? (
        <ul class="pending">
          {files.map((f) => (
            <li key={f.key} class={`pending__file is-${f.state}`} title={f.name}>
              <Icon name="clip" size={14} />
              {/* a refused file keeps its name, with the whole reason under it (QA LC-QA-8) */}
              <span class="pending__text">
                <span class="pending__name">{f.name}</span>
                {f.state === 'failed' ? <span class="pending__problem" role="alert">{f.problem || __('Upload failed', 'sales-igniter-live-chat-ai-chatbot-lite')}</span> : null}
              </span>
              {f.state === 'uploading' ? <span class="muted">…</span> : null}
              <button type="button" class="ibtn ibtn--xs" aria-label={sprintf(/* translators: %s: a file name */ __('Remove %s', 'sales-igniter-live-chat-ai-chatbot-lite'), f.name)} onClick={() => setFiles((x) => x.filter((y) => y.key !== f.key))}>
                <Icon name="close" size={13} />
              </button>
            </li>
          ))}
        </ul>
      ) : null}
      {terms}
      {added.map((a) => a.node)}
      <div class="composer__row">
        {canAttach ? (
          <>
            <button type="button" class="ibtn" aria-label={__('Attach a file', 'sales-igniter-live-chat-ai-chatbot-lite')} onClick={() => picker.current && picker.current.click()}>
              <Icon name="clip" size={19} />
            </button>
            <input
              ref={picker}
              type="file"
              class="sr"
              tabIndex={-1}
              aria-label={__('Attach a file', 'sales-igniter-live-chat-ai-chatbot-lite')}
              multiple
              accept="image/png,image/jpeg,image/gif,image/webp,application/pdf,text/plain,.csv,.doc,.docx,.xls,.xlsx,.zip"
              onChange={(e) => {
                add((e.currentTarget as HTMLInputElement).files);
                (e.currentTarget as HTMLInputElement).value = '';
              }}
            />
          </>
        ) : null}
        <textarea
          ref={area}
          rows={1}
          value={text}
          placeholder={__('Write a message…', 'sales-igniter-live-chat-ai-chatbot-lite')}
          aria-label={__('Message', 'sales-igniter-live-chat-ai-chatbot-lite')}
          maxLength={5000}
          data-autofocus
          onInput={(e) => {
            const value = (e.currentTarget as HTMLTextAreaElement).value;
            setText(value);
            onTyping(value);
          }}
          onKeyDown={(e) => {
            if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
              e.preventDefault();
              void submit();
            }
          }}
          onPaste={(e) => {
            if (canAttach && e.clipboardData && e.clipboardData.files.length) {
              e.preventDefault();
              add(e.clipboardData.files);
            }
          }}
        />
        {added.map((a) => a.tools)}
        <button type="submit" class="send" aria-label={_x('Send', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')} disabled={empty || busy || blocked}>
          <Icon name="send" size={18} />
        </button>
      </div>
    </form>
  );
}

/** After a resolved chat: good or bad, then an optional comment. */
function Rate({ question, onRate }: { question: string; onRate: (rating: 'good' | 'bad', comment: string) => Promise<string | null> }) {
  const [picked, setPicked] = useState<'good' | 'bad' | null>(null);
  const [comment, setComment] = useState('');
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const send = async (rating: 'good' | 'bad', text: string): Promise<void> => {
    setBusy(true);
    setProblem(await onRate(rating, text));
    setBusy(false);
  };
  return (
    <div class="rate" role="group" aria-label={question}>
      <p class="rate__q">{question}</p>
      <div class="rate__btns">
        <button type="button" class={`rate__btn${picked === 'good' ? ' is-on' : ''}`} aria-pressed={picked === 'good'} onClick={() => setPicked('good')}>
          <Icon name="good" size={18} /> {_x('Good', 'chat rating', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </button>
        <button type="button" class={`rate__btn${picked === 'bad' ? ' is-on' : ''}`} aria-pressed={picked === 'bad'} onClick={() => setPicked('bad')}>
          <Icon name="bad" size={18} /> {_x('Bad', 'chat rating', 'sales-igniter-live-chat-ai-chatbot-lite')}
        </button>
      </div>
      {picked ? (
        <form
          class="rate__more"
          onSubmit={(e) => {
            e.preventDefault();
            void send(picked, comment.trim());
          }}
        >
          <label class="sr" for="silc-rate-comment">
            {__('Anything to add? (optional)', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </label>
          <textarea id="silc-rate-comment" rows={2} maxLength={500} placeholder={__('Anything to add? (optional)', 'sales-igniter-live-chat-ai-chatbot-lite')} value={comment} onInput={(e) => setComment((e.target as HTMLTextAreaElement).value)} />
          <button type="submit" class="btn-p" disabled={busy}>
            {busy ? __('Sending…', 'sales-igniter-live-chat-ai-chatbot-lite') : _x('Send', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </button>
        </form>
      ) : null}
      {problem ? <p class="rate__err" role="alert">{problem}</p> : null}
    </div>
  );
}

// ---- chat terms (2026-10-12) -----------------------------------------------------------------------------------

/** "By chatting you agree to our chat terms." The link opens the dialog. */
export function TermsLine({ terms, onOpen }: { terms: TermsText; onOpen: (opener: HTMLElement) => void }) {
  const [before, after] = (terms.text.line.indexOf('%s') >= 0 ? terms.text.line : '%s').split('%s');
  return (
    <p class="terms-line">
      {before}
      <button type="button" class="linkish" aria-haspopup="dialog" onClick={(e) => onOpen(e.currentTarget as HTMLElement)}>
        {terms.text.link}
      </button>
      {after}
    </p>
  );
}

function fill(text: string, value: string): string {
  return text.replace('%s', value);
}

/**
 * The chat terms in a dialog inside the widget: the terms, the privacy policy, Agree (or, once agreed, the date and
 * Withdraw) and Close. Focus moves in and stays in; Esc and Close give it back to the link that opened it.
 */
export function TermsDialog({
  terms,
  privacy,
  busy,
  error,
  onAgree,
  onWithdraw,
  onClose,
}: {
  terms: TermsText;
  privacy: SilcPrivacy;
  busy: boolean;
  error: string | null;
  onAgree: () => void;
  onWithdraw: () => void;
  onClose: () => void;
}) {
  const box = useRef<HTMLDivElement>(null);
  const t = terms.text;
  const agreed = privacy.agreed;
  const withdrawn = privacy.terms !== null && privacy.terms.state === 'withdrawn';
  const at = privacy.terms ? new Date(privacy.terms.at).toLocaleDateString([], { day: 'numeric', month: 'short', year: 'numeric' }) : '';
  useEffect(() => {
    if (box.current) {
      box.current.focus();
    }
  }, [agreed]);
  return (
    <div
      class="terms-back"
      onClick={(e) => {
        if (e.target === e.currentTarget) {
          onClose();
        }
      }}
    >
      <div
        ref={box}
        class="terms"
        role="dialog"
        aria-modal="true"
        aria-labelledby="silc-terms-title"
        tabIndex={-1}
        onKeyDown={(e) => {
          if (e.key === 'Escape') {
            e.preventDefault();
            e.stopPropagation();
            onClose();
          } else if (e.key === 'Tab' && box.current) {
            e.stopPropagation();
            trapFocus(e, box.current);
          }
        }}
      >
        <h2 id="silc-terms-title" class="terms__title">
          {t.title}
        </h2>
        <div class="terms__text" dangerouslySetInnerHTML={{ __html: terms.html }} />
        {terms.privacyUrl ? (
          <p class="terms__privacy">
            <a href={terms.privacyUrl} target="_blank" rel="noopener">
              {t.privacy}
            </a>
          </p>
        ) : null}
        <p class={`terms__state${agreed ? ' is-agreed' : ''}`} role="status">
          {agreed ? fill(t.agreedOn, at) : withdrawn ? fill(t.withdrewOn, at) : privacy.declined ? t.declined : ''}
        </p>
        {error ? (
          <p class="field__error" role="alert">
            {error}
          </p>
        ) : null}
        <div class="terms__btns">
          {agreed ? (
            <button type="button" class="btn-s" disabled={busy} onClick={onWithdraw}>
              {t.withdraw}
            </button>
          ) : (
            <button type="button" class="btn-p" disabled={busy} onClick={onAgree}>
              {t.agree}
            </button>
          )}
          <button type="button" class="btn-s" onClick={onClose}>
            {t.close}
          </button>
        </div>
      </div>
    </div>
  );
}

/** Keeps Tab and Shift+Tab inside `box` (the full-screen panel, QA LC-QA-5; the chat terms dialog). */
export function trapFocus(e: KeyboardEvent, box: HTMLElement): void {
  const items = Array.from(box.querySelectorAll<HTMLElement>('button, [href], input, textarea, select, [tabindex]:not([tabindex="-1"])')).filter(
    (el) => !(el as HTMLButtonElement).disabled && el.getClientRects().length > 0
  );
  if (!items.length) {
    e.preventDefault();
    return;
  }
  const root = box.getRootNode() as ShadowRoot | Document;
  const active = root.activeElement;
  const first = items[0];
  const last = items[items.length - 1];
  // the box itself (a dialog focused on opening) counts as outside: Tab goes to its first control
  const inside = active instanceof HTMLElement && active !== box && box.contains(active);
  if (e.shiftKey && (active === first || !inside)) {
    e.preventDefault();
    last.focus();
  } else if (!e.shiftKey && (active === last || !inside)) {
    e.preventDefault();
    first.focus();
  }
}
