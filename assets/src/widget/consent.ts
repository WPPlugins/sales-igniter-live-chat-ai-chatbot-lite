// What the visitor has said about the chat, worked out in the browser because cached pages can't ask PHP: the chat
// terms line (the chat's own `silc_terms` cookie; never `si_consent`) and an explicit answer on the site's banner.
// The server's `Visitors\Consent` follows the same rules and can only say no.

export type TermsState = 'chat' | 'agreed' | 'withdrawn';

export type Terms = { state: TermsState; at: number } | null;

/** What the rules read: cookies, Global Privacy Control, the si_consent notice's country, the WP Consent API. */
export type ConsentEnv = {
  cookie(name: string): string | null;
  gpc: boolean;
  /** the si_consent notice's country (sessionStorage `si_geo`), or null while unknown */
  geo: string | null;
  /** wp_has_consent('statistics'), or null without a consent plugin */
  wpHas: boolean | null;
  /** the WP Consent API's cookie prefix (`consent_api.cookie_prefix`) */
  wpPrefix: string;
};

// EU/EEA, UK and Switzerland need an explicit yes on sites using the si_consent notice; elsewhere it is implied.
const REGIONS = 'AT BE BG HR CY CZ DK EE FI FR DE GR HU IE IT LV LT LU MT NL PL PT RO SK SI ES SE IS LI NO GB CH'.split(' ');

export const TERMS_COOKIE = 'silc_terms';

export function readTerms(env: ConsentEnv): Terms {
  const m = /^(chat|agreed|withdrawn)\.(\d{1,12})$/.exec(env.cookie(TERMS_COOKIE) || '');
  return m ? { state: m[1] as TermsState, at: Number(m[2]) * 1000 } : null;
}

function wpChoice(env: ConsentEnv): string | null {
  return env.cookie((env.wpPrefix || 'wp_consent') + '_statistics');
}

/** An explicit no on the banner of this mode. No choice yet is not a no. */
export function declined(mode: string, env: ConsentEnv): boolean {
  const choice = env.cookie('si_consent');
  if ((mode === 'auto' || mode === 'si_consent') && choice === 'denied') {
    return true;
  }
  return (mode === 'wp_consent_api' || (mode === 'auto' && choice !== 'granted')) && wpChoice(env) === 'deny';
}

/** An explicit yes on a banner this mode reads: si_consent=granted, or the WP Consent API's "allow" cookie. */
function explicitYes(mode: string, env: ConsentEnv): boolean {
  return (mode !== 'wp_consent_api' && env.cookie('si_consent') === 'granted') || (mode !== 'si_consent' && wpChoice(env) === 'allow');
}

/** What the banner (or the WP Consent API) says before any chat: true / false, or null while not known yet. */
export function bannerSays(mode: string, env: ConsentEnv): boolean | null {
  if (mode === 'never' || declined(mode, env)) {
    return false;
  }
  if (mode === 'wp_consent_api' || (mode === 'auto' && env.cookie('si_consent') !== 'granted' && env.wpHas !== null)) {
    if (env.wpHas === null) {
      return null;
    }
    return env.wpHas && (!env.gpc || explicitYes(mode, env));
  }
  if (explicitYes(mode, env)) {
    return true;
  }
  if (env.gpc) {
    return false;
  }
  if (mode === 'si_consent') {
    const geo = env.geo;
    if (!geo || !/^[A-Z]{2}$/.test(geo) || geo === 'XX' || geo === 'T1') {
      return null;
    }
    return REGIONS.indexOf(geo) < 0;
  }
  // automatic without a consent plugin, and "always"
  return true;
}

/** The chat terms dialog's yes: Agree, or a chat started without a banner "no". */
export function termsAgreed(mode: string, env: ConsentEnv): boolean {
  const t = readTerms(env);
  return t !== null && (t.state === 'agreed' || (t.state === 'chat' && !declined(mode, env)));
}

/** The live browser. */
export function browserEnv(): ConsentEnv {
  const w = window as unknown as { wp_has_consent?: (c: string) => boolean; consent_api?: { cookie_prefix?: string } };
  let geo: string | null = null;
  try {
    geo = window.sessionStorage.getItem('si_geo') || window.sessionStorage.getItem('si_consent_geo');
  } catch (e) {
    geo = null;
  }
  return {
    cookie(name: string): string | null {
      // a sandboxed frame without its origin (an app's page) throws on cookies
      let all = '';
      try {
        all = document.cookie;
      } catch (e) {
        all = '';
      }
      const m = all.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
      return m ? decodeURIComponent(m[1]) : null;
    },
    gpc: (navigator as unknown as { globalPrivacyControl?: boolean }).globalPrivacyControl === true,
    geo,
    wpHas: typeof w.wp_has_consent === 'function' ? Boolean(w.wp_has_consent('statistics')) : null,
    wpPrefix: (w.consent_api && w.consent_api.cookie_prefix) || 'wp_consent',
  };
}
