// A small plugin API for the widget. Another script can add to the widget by pushing a function onto
// `window.silcExtras` before the loader runs; the loader calls each one with `{ boot, hooks, transport }`. Hooks work
// like WordPress's: `run` calls every listener of a name, `filter` passes a value through them. With nothing
// registered, `run` does nothing, `filter` gives its value back and the transport is the site's own REST API.
// Every name the widget uses is listed with its arguments in globals.d.ts (`SilcHookNames`).

export function createHooks(): SilcHooks {
  const list: Record<string, ((...args: any[]) => any)[]> = {};
  return {
    on(name, fn) {
      (list[name] = list[name] || []).push(fn);
    },
    run(name, ...args) {
      (list[name] || []).forEach((fn) => fn(...args));
    },
    filter<T>(name: string, value: T, ...args: unknown[]): T {
      return (list[name] || []).reduce((v, fn) => fn(v, ...args), value);
    },
  };
}

/** The REST route's URL for a path (`events?scope=visitor`), with plain permalinks too (`?rest_route=`). */
export function restUrl(base: string, path: string): string {
  const [p, q] = path.replace(/^\//, '').split('?');
  return base + p + (q ? (base.indexOf('?') >= 0 ? '&' : '?') + q : '');
}

/** How the widget reaches the server: same-origin calls to the site's REST API, every one with `X-SILC: 1`. */
export function baseTransport(base: string): SilcTransport {
  return {
    headers: (extra) => Object.assign({ 'X-SILC': '1' }, extra),
    credentials: () => 'same-origin',
    send: (path, init) => fetch(restUrl(base, path), init),
    received: () => undefined,
    around: (path, run) => run({}),
    ready: () => Promise.resolve(),
  };
}
