import { createInterpolateElement } from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';
import { Icon } from '../icons';
import { label } from '../registry';
import { ago, isNeedsReply, isReplied, replyPreviewMode, rowSnippetParts, statePill, tone, turnInfo } from './format';

export function Avatar({ initials, tone: t, size = 38, className = '' }) {
  const c = tone(t);
  return (
    <span
      className={`silc-avatar ${className}`}
      aria-hidden="true"
      style={{ width: size, height: size, fontSize: Math.round(size * 0.34), background: c.bg, color: c.fg }}
    >
      {initials || '?'}
    </span>
  );
}

/**
 * `parts` is what extensions gave the inbox (registry useParts). This pane reads:
 *   title, openCount, searchPlaceholder, emptyText  values that replace its own
 *   titleEnd, tools, filters                        outlets in the head; `tools` takes the place of the tabs
 *   rowBody(c, me)                                  a whole row body, or null to keep the usual one
 *   rowChipsStart(c), rowChips(c)                   pills before and after the state pill
 */
export function ListPane({
  view,
  views,
  counts,
  items,
  loading,
  error,
  more,
  onMore,
  q,
  setQ,
  searchRef,
  selectedId,
  me,
  onView,
  onSelect,
  picked = [],
  onPick,
  bulkBar = null,
  savedViews = [],
  onNewView,
  onEditView,
  csat = null,
  turnFilter = 'all',
  onTurnFilter = null,
  turnCounts = null,
  showTurnFilters = false,
  previewMode = replyPreviewMode(),
  parts,
}) {
  const saved = view.startsWith('v:') ? savedViews.find((v) => `v:${v.id}` === view) : null;
  const openCount = parts.value('openCount', counts.all);
  const tools = parts.nodes('tools');
  const rowBody = parts.value('rowBody', null);
  return (
    <section className="silc-list" aria-label={__('Conversations', 'sales-igniter-live-chat-ai-chatbot-lite')}>
      <div className="silc-list__head">
        <div className="silc-list__title">
          <h1>{parts.value('title', __('Inbox', 'sales-igniter-live-chat-ai-chatbot-lite'))}</h1>
          {openCount ? <span className="silc-pill silc-pill--flame">{sprintf(/* translators: %s: how many conversations are open */ __('%s open', 'sales-igniter-live-chat-ai-chatbot-lite'), openCount)}</span> : null}
          {parts.nodes('titleEnd')}
        </div>
        <label className="silc-search">
          <span className="silc-visually-hidden">{_x('Search', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')}</span>
          <Icon name="search" size={16} />
          <input
            ref={searchRef}
            type="search"
            value={q}
            onChange={(e) => setQ(e.target.value)}
            placeholder={parts.value('searchPlaceholder', label('inbox.search'))}
            onKeyDown={(e) => {
              if (e.key === 'Escape') {
                setQ('');
                e.target.blur();
              }
            }}
          />
        </label>
        {showTurnFilters && onTurnFilter ? (
          <div className="silc-turn-filters" role="group" aria-label={__('Filter by reply turn', 'sales-igniter-live-chat-ai-chatbot-lite')}>
            <button
              type="button"
              className={`silc-turn-filter${turnFilter === 'all' ? ' is-on' : ''}`}
              aria-pressed={turnFilter === 'all'}
              onClick={() => onTurnFilter('all')}
            >
              {_x('All', 'turn filter', 'sales-igniter-live-chat-ai-chatbot-lite')}
              <span className="silc-turn-cnt">{turnCounts ? turnCounts.all : items.length}</span>
            </button>
            <button
              type="button"
              className={`silc-turn-filter${turnFilter === 'needs' ? ' is-on' : ''}`}
              aria-pressed={turnFilter === 'needs'}
              onClick={() => onTurnFilter('needs')}
            >
              {__('Needs reply', 'sales-igniter-live-chat-ai-chatbot-lite')}
              <span className="silc-turn-cnt silc-turn-cnt--hot">{turnCounts ? turnCounts.needs : 0}</span>
            </button>
            <button
              type="button"
              className={`silc-turn-filter${turnFilter === 'replied' ? ' is-on' : ''}`}
              aria-pressed={turnFilter === 'replied'}
              onClick={() => onTurnFilter('replied')}
            >
              {__('You replied', 'sales-igniter-live-chat-ai-chatbot-lite')}
              <span className="silc-turn-cnt silc-turn-cnt--cool">{turnCounts ? turnCounts.replied : 0}</span>
            </button>
          </div>
        ) : null}
        {tools.length ? (
          tools
        ) : (
        <div className="silc-tabs">
          <div className="silc-tabs__list" role="tablist" aria-label={__('Views', 'sales-igniter-live-chat-ai-chatbot-lite')}>
            {views.map(([id, text]) => (
              <button
                key={id}
                type="button"
                role="tab"
                aria-selected={view === id}
                className={`silc-tab${view === id ? ' is-on' : ''}`}
                onClick={() => onView(id)}
              >
                {text}
                {id !== 'all' && id !== 'resolved' && counts[id] ? <span className="silc-tab__n">{counts[id]}</span> : null}
              </button>
            ))}
            {savedViews.map((v) => (
              <button
                key={v.id}
                type="button"
                role="tab"
                aria-selected={view === `v:${v.id}`}
                className={`silc-tab silc-tab--saved${view === `v:${v.id}` ? ' is-on' : ''}`}
                onClick={() => onView(`v:${v.id}`)}
              >
                {v.name}
              </button>
            ))}
          </div>
          {saved ? (
            <button type="button" className="silc-tab" aria-label={sprintf(/* translators: %s: the name of a saved view */ __('Edit the view %s', 'sales-igniter-live-chat-ai-chatbot-lite'), saved.name)} title={__('Edit this view', 'sales-igniter-live-chat-ai-chatbot-lite')} onClick={() => onEditView(saved)}>
              <Icon name="edit" size={13} />
            </button>
          ) : null}
          {onNewView && savedViews.length < 12 ? (
            <button type="button" className="silc-tab" aria-label={__('New view', 'sales-igniter-live-chat-ai-chatbot-lite')} title={__('New view with your own filters', 'sales-igniter-live-chat-ai-chatbot-lite')} onClick={onNewView}>
              <Icon name="filter" size={13} />
            </button>
          ) : null}
        </div>
        )}
      </div>
      {parts.nodes('filters')}
      {bulkBar}
      {csat && (csat.good || csat.bad) ? (
        <p className="silc-list__csat">
          {createInterpolateElement(
            sprintf(
              /* translators: 1: a number of days, 2: a percentage, 3: the number of good ratings, 4: the number of all ratings. The <strong> tags stay. */
              __('Ratings, last %1$d days: <strong>%2$d%% good</strong> (%3$d of %4$d)', 'sales-igniter-live-chat-ai-chatbot-lite'),
              csat.days,
              Math.round(csat.rate * 100),
              csat.good,
              csat.good + csat.bad
            ),
            { strong: <strong /> }
          )}
        </p>
      ) : null}
      <div className="silc-list__rows" role={items.length ? 'list' : undefined}>
        {error ? <p className="silc-alert silc-alert--red silc-list__msg">{error}</p> : null}
        {loading && !items.length ? <p className="silc-list__msg silc-muted">{__('Loading…', 'sales-igniter-live-chat-ai-chatbot-lite')}</p> : null}
        {!loading && !items.length && !error ? (
          <p className="silc-list__msg silc-muted">
            {q
              ? __('Nothing matches that search.', 'sales-igniter-live-chat-ai-chatbot-lite')
              : turnFilter === 'needs'
                ? __('No conversations need a reply right now.', 'sales-igniter-live-chat-ai-chatbot-lite')
                : turnFilter === 'replied'
                  ? __('No replied conversations match this view.', 'sales-igniter-live-chat-ai-chatbot-lite')
                  : parts.value('emptyText', null) ||
                    (view === 'resolved'
                      ? __('No resolved conversations yet.', 'sales-igniter-live-chat-ai-chatbot-lite')
                      : view === 'snoozed'
                        ? __('Nothing snoozed. Snooze a chat (S) to bring it back later.', 'sales-igniter-live-chat-ai-chatbot-lite')
                        : saved
                          ? __('Nothing matches this view.', 'sales-igniter-live-chat-ai-chatbot-lite')
                          : __('Nothing waiting. Nice.', 'sales-igniter-live-chat-ai-chatbot-lite'))}
          </p>
        ) : null}
        {items.map((c, i) => {
          const [state, pillTone] = statePill(c, me);
          const turn = turnInfo(c, me);
          const needs = isNeedsReply(c);
          const replied = isReplied(c);
          const snip = rowSnippetParts(c, me, previewMode);
          const isPicked = picked.includes(c.id);
          const ownBody = rowBody ? rowBody(c, me, previewMode) : null;
          return (
            <div key={c.id} className={`silc-rowwrap${isPicked ? ' is-picked' : ''}${picked.length ? ' has-picks' : ''}`} role="listitem">
            {onPick ? (
              <input
                type="checkbox"
                className="silc-row__check"
                checked={isPicked}
                aria-label={sprintf(/* translators: %s: a person's name */ __('Select %s', 'sales-igniter-live-chat-ai-chatbot-lite'), c.title)}
                onClick={(e) => {
                  e.stopPropagation();
                  onPick(c.id, i, e.shiftKey);
                }}
                onChange={() => undefined}
              />
            ) : null}
            <a
              href={`#/inbox/${view}/${c.id}`}
              className={`silc-row${needs ? ' turn-customer' : replied ? ' turn-agent' : ''}${c.id === selectedId ? ' is-on' : ''}${c.unread ? ' is-unread' : ''}`}
              aria-current={c.id === selectedId ? 'true' : undefined}
              onClick={(e) => {
                e.preventDefault();
                onSelect(c.id);
              }}
            >
              <Avatar initials={c.initials} tone={c.tone} />
              {ownBody || (
              <span className="silc-row__body">
                <span className="silc-row__line">
                  <span className="silc-row__name">{c.title}</span>
                  <span className="silc-row__time">{ago(c.lastPublicAt || c.lastMessageAt)}</span>
                </span>
                <span className="silc-row__line">
                  <span className="silc-row__preview">
                    {snip.prefix ? (
                      <span className="silc-reply-prefix">
                        <Icon name="reply" size={11} strokeWidth={2.3} /> {snip.prefix}
                      </span>
                    ) : null}
                    {snip.text}
                  </span>
                  {c.unread && !replied ? (
                    <span className="silc-row__unread" aria-label={sprintf(/* translators: %d: how many unread messages */ __('%d unread', 'sales-igniter-live-chat-ai-chatbot-lite'), c.unread)}>
                      {c.unread > 99 ? '99+' : c.unread}
                    </span>
                  ) : null}
                </span>
                <span className="silc-row__pills">
                  {turn ? (
                    <span className={`silc-pill silc-pill--${turn.tone}`}>
                      {turn.kind === 'replied' ? <Icon name="check" size={10} strokeWidth={2.5} /> : null}
                      {turn.label}
                    </span>
                  ) : (
                    <span className={`silc-pill silc-pill--${pillTone}`}>{state}</span>
                  )}
                  {turn && c.status === 'pending' && c.snoozedUntil ? (
                    <span className="silc-pill silc-pill--grey">{state}</span>
                  ) : null}
                  {parts.nodes('rowChipsStart', c)}
                  {parts.nodes('rowChips', c)}
                  {c.callback ? (
                    <span className="silc-pill silc-pill--amber" title={__('The visitor asked for a call back', 'sales-igniter-live-chat-ai-chatbot-lite')}>
                      <Icon name="phone" size={12} /> {__('Call back', 'sales-igniter-live-chat-ai-chatbot-lite')}
                    </span>
                  ) : null}
                  {c.aiSteppedIn ? <span className="silc-pill silc-pill--blue" title={__('Nobody replied in time, so the AI is helping until someone does', 'sales-igniter-live-chat-ai-chatbot-lite')}>{__('AI', 'sales-igniter-live-chat-ai-chatbot-lite')}</span> : null}
                  {c.rating ? (
                    <span className={`silc-pill silc-pill--${c.rating === 'good' ? 'green' : 'red'}`}>
                      <Icon name={c.rating === 'good' ? 'thumbup' : 'thumbdown'} size={12} label={c.rating === 'good' ? __('Rated good', 'sales-igniter-live-chat-ai-chatbot-lite') : __('Rated bad', 'sales-igniter-live-chat-ai-chatbot-lite')} />
                    </span>
                  ) : null}
                  {replied && c.seenByCustomer ? (
                    <span className="silc-row__seen" title={__('Customer read your reply', 'sales-igniter-live-chat-ai-chatbot-lite')}>
                      <Icon name="checks" size={12} strokeWidth={2.2} /> {_x('Seen', 'message delivery', 'sales-igniter-live-chat-ai-chatbot-lite')}
                    </span>
                  ) : null}
                </span>
              </span>
              )}
            </a>
            </div>
          );
        })}
        {more ? (
          <button type="button" className="silc-btn silc-btn--link silc-list__more" onClick={onMore}>
            {__('Load more', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </button>
        ) : null}
      </div>
    </section>
  );
}

/**
 * What a row says about its messages: the customer's newest message (never a reply, the AI, a note or an event).
 * Before the customer writes anything, the newest message with "Reply:" or "AI:", else the subject (as before).
 */
export function rowSnippet(c) {
  if (c.customerPreview) {
    return c.customerPreview;
  }
  return (c.lastAuthor === 'operator' ? __('Reply:', 'sales-igniter-live-chat-ai-chatbot-lite') + ' ' : c.lastAuthor === 'ai' ? __('AI:', 'sales-igniter-live-chat-ai-chatbot-lite') + ' ' : '') + (c.preview || c.subject || '');
}
