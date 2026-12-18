import { useEffect, useState } from '@wordpress/element';

/** The app's place, from the URL hash: `#/inbox`, `#/settings/privacy`… Returns [parts, navigate]. */
export function useRoute(fallback = 'inbox') {
  const read = () => {
    const hash = window.location.hash.replace(/^#\/?/, '');
    const parts = hash.split('/').filter(Boolean).map(decodeURIComponent);
    return parts.length ? parts : [fallback];
  };
  const [parts, setParts] = useState(read);
  useEffect(() => {
    const onHash = () => setParts(read());
    window.addEventListener('hashchange', onHash);
    return () => window.removeEventListener('hashchange', onHash);
  }, []);
  return [parts, (to) => (window.location.hash = '#/' + to.replace(/^\/+/, ''))];
}
