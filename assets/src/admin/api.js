import apiFetch from '@wordpress/api-fetch';

export const boot = window.silcAdmin || {};

apiFetch.use(apiFetch.createNonceMiddleware(boot.nonce));
apiFetch.nonceEndpoint = (boot.adminUrl || '') + 'admin-ajax.php?action=rest-nonce';

/** The full URL of a `silc/v1` route; works with plain permalinks too (`?rest_route=`). */
export function restUrl(path) {
  const [p, q] = path.replace(/^\//, '').split('?');
  const base = boot.restUrl || '';
  return base + p + (q ? (base.indexOf('?') >= 0 ? '&' : '?') + q : '');
}

/** Calls a `silc/v1` route. Throws the REST error ({code, message, data}) on failure. */
export function api(path, { method = 'GET', data, body, signal } = {}) {
  return apiFetch({ url: restUrl(path), method, data, body, signal });
}

export function can(cap) {
  return Boolean(boot.user && boot.user.caps && boot.user.caps[cap]);
}
