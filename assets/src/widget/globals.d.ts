interface SilcWidgetBoot {
  restUrl: string;
  ajaxUrl?: string;
  chatUrl: string;
  siteName?: string;
  /** the link guard: hosts a link in an AI answer may point to (1.1.0); older boot data has none = no guard */
  linkHosts?: string[];
  version: string;
  settings: Record<string, unknown>;
  /** privacy.consent: auto, si_consent, wp_consent_api, always or never */
  consent?: string;
  /** send chat_started / chat_lead to GA4 through the site's gtag (setting on, and not a staff member) */
  analytics?: boolean;
  /** this site's country (two letters) for phone numbers typed without a country code; '' when unknown or unused */
  phoneCountry?: string;
  /** the words translated into the page's language that differ from the English (i18n.ts); none on an English site */
  words?: Record<string, string | string[]>;
  /** with a plural among the words: the plural form of each number from 0 to 199, as digits */
  plurals?: string;
}

/** What the loader hands the chat bundle: the launcher's badge, the loader's own background poll, and the extras' API. */
interface SilcLoaderApi {
  setBadge(count: number): void;
  setOpen(open: boolean): void;
  stopPolling(): void;
  /** everything the chat terms dialog needs (consent.ts) */
  privacy(): SilcPrivacy;
  /** the chat terms changed: runs the `termsChanged` hook */
  recheck(): void;
  /** where focus goes when the panel closes */
  launcher: { focus(): void };
  hooks: SilcHooks;
  transport: SilcTransport;
}

interface SilcPrivacy {
  /** the chat may track this visitor now */
  /** the banner's answer before any chat (null: not known yet) */
  banner: boolean | null;
  /** an explicit no on the banner: starting a chat doesn't change it, only Agree */
  declined: boolean;
  /** the chat terms say yes (Agree, or a chat started without a banner "no") */
  agreed: boolean;
  terms: { state: 'chat' | 'agreed' | 'withdrawn'; at: number } | null;
}

interface SilcChatApi {
  /** set by the chat bundle once it has loaded */
  mount?(root: ShadowRoot, boot: SilcWidgetBoot, host: HTMLElement, loader: SilcLoaderApi): void;
  /** Fetch the visitor's chats again (one was added from outside). */
  refresh?(): void;
  /** Opens the panel (set by the loader as soon as it runs; a host page's own button can call it). */
  open?(): void;
}

// ---- the extras' API (extras.ts) ---------------------------------------------------------------------------------------

/**
 * The hook names the widget itself calls, with what each one gets. Filters give back their first argument, changed or
 * not; actions give back nothing. Nothing here does anything until a listener is added.
 */
interface SilcHookNames {
  // the loader
  /** filter: a function that gives the boot data on the first open; the widget then starts only at that moment */
  hold: [held: (() => Promise<SilcWidgetBoot>) | null, boot: SilcWidgetBoot];
  /** action: the boot data the widget will start with */
  ready: [cfg: SilcWidgetBoot];
  /** filter: whether the widget shows on this page */
  enabled: [on: boolean, cfg: SilcWidgetBoot];
  /** filter: whether the widget may use the browser's storage */
  storage: [allowed: boolean, cfg: SilcWidgetBoot];
  /** filter: something that stands in for the round launcher (then none is drawn) */
  launcher: [stand: SilcLauncher | null, cfg: SilcWidgetBoot];
  /** action: the widget is on the page */
  started: [widget: SilcWidgetParts];
  /** action: the chat bundle could not be loaded */
  chatFailed: [];
  /** action: the chat terms changed */
  termsChanged: [];
  // the chat
  /** action: the chat bundle is loading into the widget; `kit` is what its screens are made with */
  chat: [kit: SilcChatKit, root: ShadowRoot];
  /** filter: the wording of the chat's screens */
  labels: [labels: SilcLabels];
  /** filter: parts of the chat: each one is called while the chat renders, so it may use hooks */
  chatParts: [parts: SilcChatPart[]];
  /** filter: what happens first when the chat opens */
  firstLoad: [first: SilcFirstLoad];
  /** filter: true leaves the chat as it is after the first answers (session is null when that call failed) */
  stopLoad: [stop: boolean, session: unknown];
  /** action: an answer with the visitor's session (null when that call failed) */
  session: [session: unknown];
  /** filter: a chat to start with a greeting on top, when there is one */
  opening: [opening: SilcOpening | null];
  /** action: the chat that `opening` asked for has started */
  openingUsed: [];
  /** action: a new chat started, with the server's answer */
  chatStarted: [answer: unknown];
  /** action: the visitor gave an email, with the server's answer */
  emailGiven: [email: string, answer: unknown];
  /** the visitor gave or changed their phone number in a chat (never the number itself in analytics) */
  phoneGiven: [answer: unknown];
  /** action: a message is about to go out */
  sending: [];
  /** filter: true when an extra took care of this keystroke */
  typing: [handled: boolean, typing: SilcTyping];
  /** filter: false skips an event (it was handled already) */
  event: [keep: boolean, event: unknown];
  /** filter: milliseconds until the next poll */
  pollDelay: [delay: number];
  /** filter: whether the pre-chat questions may show */
  askPrechat: [ask: boolean];
  /** filter: whether the chat may ask for an email */
  askEmail: [ask: boolean];
  /** filter: the page a new chat reports */
  page: [page: { url: string; title: string }, cfg: SilcWidgetBoot];
  /** filter: whether the chat events may go to GA4 */
  analytics: [on: boolean, cfg: SilcWidgetBoot];
}

interface SilcHooks {
  on<K extends keyof SilcHookNames>(name: K, fn: (...args: SilcHookNames[K]) => any): void;
  run(name: string, ...args: unknown[]): void;
  filter<T>(name: string, value: T, ...args: unknown[]): T;
}

/** How the widget reaches the server. An extra replaces any of these on the object it is given. */
interface SilcTransport {
  /** every request's headers, `extra` on top */
  headers(extra?: Record<string, string>): Record<string, string>;
  credentials(): RequestCredentials;
  /** the request itself */
  send(path: string, init: RequestInit): Promise<Response>;
  /** an answer arrived (`data`: its JSON, or null) */
  received(res: Response, data: unknown): void;
  /** wraps one call of the chat's client; `run` makes the call with these extra headers */
  around<T>(path: string, run: (headers: Record<string, string>) => Promise<T>): Promise<T>;
  /** resolves when a streamed request may start */
  ready(): Promise<void>;
}

/** Stands in for the round launcher. */
interface SilcLauncher {
  focus(): void;
  badge(count: number): void;
  expanded(open: boolean): void;
  /** the panel is about to open */
  opening?(): void;
}

/** The widget on the page, for an extra (`started`). */
interface SilcWidgetParts {
  cfg: SilcWidgetBoot;
  root: ShadowRoot;
  host: HTMLElement;
  /** the round launcher; null when something stands in for it */
  launcher: HTMLButtonElement | null;
  /** an empty, hidden box above the launcher, made on first use; opening the panel hides it */
  card(): HTMLElement;
  api: SilcLoaderApi;
  open(): void;
  /** the chats followed in the background */
  watched(): string[];
  /** follows these chats too */
  watch(ids: string[]): void;
  unread(): number;
  chatLoaded(): boolean;
  load(key: string): string | null;
  save(key: string, value: string): void;
}

/** What an entry of `window.silcExtras` is called with. */
interface SilcExtrasContext {
  boot: SilcWidgetBoot;
  hooks: SilcHooks;
  transport: SilcTransport;
}

type SilcExtra = (context: SilcExtrasContext) => void;

/** The chat's words that can differ. `emailSaved` goes around the visitor's address. */
interface SilcLabels {
  /** offline, and the email was left empty */
  emailNeeded: string;
  /** the email field's hint in the pre-chat questions */
  emailHint: string;
  /** the fallback for the setting `widget.away_text` */
  awayText: string;
  /** the email card after asking for a person nobody could answer live (the chat already said where the reply comes) */
  laterText?: string;
  emailSaved: [string, string];
  emailLabel: string;
  emailButton: string;
}

/** What the chat's screens are made with: one Preact for the whole widget, and the chat's own parts. */
interface SilcChatKit {
  jsx: typeof import('preact/jsx-runtime').jsx;
  jsxs: typeof import('preact/jsx-runtime').jsxs;
  useState: typeof import('preact/hooks').useState;
  useEffect: typeof import('preact/hooks').useEffect;
  useLayoutEffect: typeof import('preact/hooks').useLayoutEffect;
  useMemo: typeof import('preact/hooks').useMemo;
  useRef: typeof import('preact/hooks').useRef;
  ApiError: typeof import('./api').ApiError;
  Linkified: typeof import('./views').Linkified;
  aiLinkAllowed: typeof import('./views').aiLinkAllowed;
}

/** The chat as a part sees it, new on every render. */
interface SilcChatContext {
  cfg: SilcWidgetBoot;
  loader: SilcLoaderApi;
  client: import('./api').Client;
  view: string;
  contact: import('./api').Contact;
  conversations: import('./api').Conversation[];
  currentId: string | null;
  /** the chats the widget follows right now */
  followed: string[];
  show(view: string): void;
  open(id: string): void;
  /** the visitor proved who they are: their contact and all their conversations */
  proved(answer: { contact: import('./api').Contact; conversations: import('./api').Conversation[] }): void;
  /** shows a tab ('chat' is the chat itself) */
  pick(tab: string): void;
  /** moves focus to the first field of what shows */
  focus(): void;
  /** events from another source than the poll */
  events(list: import('./api').RealtimeEvent[]): void;
  /** polls now */
  kick(): void;
}

/** A tab next to Chat. */
interface SilcChatTab {
  id: string;
  label: string;
  /** whether the tab shows now */
  shown: boolean;
  /** keep its panel on the page while the tab is not shown */
  keep?: boolean;
  pane: import('preact').ComponentChildren;
  onPick?(): void;
}

/** What a part adds. */
interface SilcChatSlots {
  /** under the conversation list */
  home?: import('preact').ComponentChildren;
  /** under the pre-chat questions */
  prechat?: import('preact').ComponentChildren;
  /** in the message area, after the email card */
  messages?: import('preact').ComponentChildren;
  /** full screens by view name (`show(view)`): no status line and no tabs on them */
  screens?: Record<string, import('preact').ComponentChildren>;
  tabs?: SilcChatTab[];
  /** lines above the message box, and buttons in its row (`tools`) */
  composer?: SilcComposerPart[];
  bubble?: SilcBubbleParts;
}

/** Called while the chat renders, so it may use hooks. */
type SilcChatPart = (chat: SilcChatContext) => SilcChatSlots;

/** Called while the message box renders, so it may use hooks. */
type SilcComposerPart = (box: { text: string; setText(next: string | ((text: string) => string)): void; closed: boolean }) => {
  /** a line above the message box */
  node?: import('preact').ComponentChildren;
  /** buttons in the message box's row, between the box and Send */
  tools?: import('preact').ComponentChildren;
  /** the message may not go out now */
  block?: boolean;
  /** the message went out */
  reset?(): void;
};

interface SilcBubbleParts {
  /** the whole message, instead of the usual bubble */
  message?(m: import('./api').Message): import('preact').ComponentChildren;
  /** a line at the top of the bubble */
  top?(m: import('./api').Message): import('preact').ComponentChildren;
}

/** What the chat does first: `stop` leaves it as it is, `before` runs ahead of the first answers. */
interface SilcFirstLoad {
  stop?: boolean;
  before?: Promise<{ conversation?: string; home?: boolean } | null>;
}

/** A new chat with a greeting on top. */
interface SilcOpening {
  greeting: import('./api').Message;
  /** added to the request that starts the chat */
  body?: Record<string, unknown>;
  /** GA4's `chat_source`, and any other parameters */
  source: string;
  params?: Record<string, string>;
  /** straight to the chat, past the pre-chat questions */
  direct?: boolean;
}

/** A keystroke in a chat that has started. */
interface SilcTyping {
  text: string;
  /** when the last typing signal went out */
  last: number;
  /** sends one */
  post(body: Record<string, unknown>): void;
}

interface Window {
  silcWidget?: SilcWidgetBoot;
  silcChat?: SilcChatApi;
  /** functions to run when the loader starts (extras.ts) */
  silcExtras?: SilcExtra[];
}

declare module '*.css' {
  const css: string;
  export default css;
}
