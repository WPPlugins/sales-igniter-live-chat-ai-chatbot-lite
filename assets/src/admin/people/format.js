// Display helpers for people.

export function date(at, withYear = true) {
  if (!at) {
    return '';
  }
  const d = new Date(at);
  return d.toLocaleDateString([], { day: 'numeric', month: 'short', year: withYear ? 'numeric' : undefined });
}
