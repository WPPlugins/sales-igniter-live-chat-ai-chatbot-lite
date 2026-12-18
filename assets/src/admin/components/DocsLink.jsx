/** The "Docs" link of a settings screen: nothing when the screen has no page (src/Model/docs-map.json). */
import { boot } from '../api';
import { Icon } from '../icons';

export function DocsLink({ doc, name }) {
  const docs = boot.docs || {};
  const url = (docs.links || {})[doc];
  if (!url) {
    return null;
  }
  const label = String(docs.named).replace('%s', name);
  return (
    <a className="silc-docs" href={url} target="_blank" rel="noopener" title={label} aria-label={label}>
      {docs.label}
      <Icon name="external" size={14} strokeWidth={2} />
    </a>
  );
}
