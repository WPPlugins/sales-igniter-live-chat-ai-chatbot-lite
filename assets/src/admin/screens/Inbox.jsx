// The inbox (mockup Main): conversation list, the conversation, and the person. Realtime comes from the hub in
// realtime.js; this screen fetches what an event says changed.
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { SetupChecklist } from '../inbox/SetupChecklist';
import { api, boot } from '../api';
import * as rt from '../realtime';
import { ListPane } from '../inbox/ListPane';
import { ConversationPane } from '../inbox/ConversationPane';
import { ProfilePane } from '../inbox/ProfilePane';
import { BulkBar, ViewDialog } from '../inbox/Bulk';
import { snooze, PRESETS } from '../inbox/followups';
import { Icon } from '../icons';
import { applyFilters, useParts } from '../registry';
import { inboxViews } from '../inbox/views';
import { replyPreviewMode } from '../inbox/format';

export function mergeMessages(list, incoming) {
  const bySeq = new Map();
  (list || []).forEach((m) => bySeq.set(m.seq, m));
  (incoming || []).forEach((m) => bySeq.set(m.seq, m));
  return [...bySeq.values()].sort((a, b) => a.seq - b.seq);
}

function typingTarget(el) {
  return el && (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA' || el.tagName === 'SELECT' || el.isContentEditable);
}

export function InboxScreen({ route, navigate }) {
  const me = Number(boot.user && boot.user.id);
  const views = inboxViews();
  // `inbox.isView`: an address an extension answers for
  const view = views.some((v) => v[0] === route[1]) || /^v:[a-z0-9]{1,12}$/.test(route[1] || '') || applyFilters('inbox.isView', false, route[1]) ? route[1] : 'all';
  const selectedId = route[2] || null;
  const go = (v, id) => navigate(`inbox/${v}${id ? '/' + id : ''}`);

  const [items, setItems] = useState([]);
  const [loading, setLoading] = useState(true);
  const [more, setMore] = useState(false);
  const [listError, setListError] = useState(null);
  const [counts, setCounts] = useState(rt.counts() || {});
  const [q, setQ] = useState('');
  const [query, setQuery] = useState('');
  const [detail, setDetail] = useState(null);
  const [detailError, setDetailError] = useState(null);
  const [operators, setOperators] = useState([]);
  const [contactTyping, setContactTyping] = useState(0);
  const [colleague, setColleague] = useState(null);
  const [visible, setVisible] = useState(document.visibilityState !== 'hidden');
  const [profileOpen, setProfileOpen] = useState(false);
  const [picked, setPicked] = useState([]);
  const [bulkNote, setBulkNote] = useState(null);
  const [savedViews, setSavedViews] = useState([]);
  const [editingView, setEditingView] = useState(null);
  const [csat, setCsat] = useState(null);
  const [turnFilter, setTurnFilter] = useState('all');
  const [turnCounts, setTurnCounts] = useState(null);
  const [previewMode, setPreviewMode] = useState(replyPreviewMode);
  const lastPick = useRef(null);
  const composer = useRef(null);
  const search = useRef(null);
  const listReq = useRef(0);
  const timers = useRef({});
  const live = useRef({});
  // what an extension adds to the screen: the list's query, panes around it, the head of the list and its rows
  const parts = useParts('inbox', { view, views, counts, savedViews, go, onNewView: () => setEditingView({}), onEditView: (v) => setEditingView(v), reload: () => loadList() });
  const showTurnFilters = view !== 'resolved' && !parts.value('hideTurnFilters', false);
  live.current = { view, query, turnFilter, showTurnFilters, selectedId, detail, items, picked, parts };

  // ---- the list ---------------------------------------------------------------------------------------------------
  const loadList = async (append = false) => {
    const { view: v, query: search_, turnFilter: turn, showTurnFilters: canTurn, items: current, parts: added } = live.current;
    const id = ++listReq.current;
    const last = append && current.length ? current[current.length - 1] : null;
    const params = new URLSearchParams({ view: v });
    if (search_) {
      params.set('q', search_);
    }
    if (canTurn && (turn === 'needs' || turn === 'replied')) {
      params.set('turn', turn);
    }
    // `listQuery(params, { append, items })` adds to the query; true when it did the paging itself
    if (!added.run('listQuery', params, { append, items: current }).some(Boolean) && last && last.lastMessageAt) {
      params.set('before', last.lastMessageAt);
    }
    try {
      const res = await api('inbox?' + params.toString());
      if (id !== listReq.current) {
        return;
      }
      setItems(append ? [...current, ...res.conversations.filter((c) => !current.some((x) => x.id === c.id))] : res.conversations);
      setCsat(res.csat || null);
      if (res.turnCounts) {
        setTurnCounts(res.turnCounts);
      }
      setMore(res.conversations.length >= 50);
      rt.setCounts(res.counts);
      setListError(null);
    } catch (e) {
      if (id === listReq.current) {
        setListError((e && e.message) || __('The inbox could not be loaded.', 'sales-igniter-live-chat-ai-chatbot-lite'));
      }
    } finally {
      if (id === listReq.current) {
        setLoading(false);
      }
    }
  };

  const later = (key, fn, ms) => {
    window.clearTimeout(timers.current[key]);
    timers.current[key] = window.setTimeout(fn, ms);
  };

  useEffect(() => {
    const t = window.setTimeout(() => setQuery(q.trim()), 250);
    return () => window.clearTimeout(t);
  }, [q]);

  useEffect(() => {
    if (!showTurnFilters && turnFilter !== 'all') {
      setTurnFilter('all');
    }
  }, [showTurnFilters, turnFilter]);

  useEffect(() => {
    const onSettings = () => setPreviewMode(replyPreviewMode());
    window.addEventListener('silc:settings-updated', onSettings);
    return () => window.removeEventListener('silc:settings-updated', onSettings);
  }, []);

  useEffect(() => {
    setLoading(true);
    setPicked([]);
    setBulkNote(null);
    loadList();
  }, [view, query, turnFilter, parts.value('listKey', '')]);

  // ---- several at once, and saved views ---------------------------------------------------------------------------
  const pick = (id, index, shift) => {
    setPicked((list) => {
      const on = !list.includes(id);
      let ids = [id];
      if (shift && lastPick.current !== null) {
        const a = Math.min(lastPick.current, index);
        const b = Math.max(lastPick.current, index);
        ids = live.current.items.slice(a, b + 1).map((c) => c.id);
      }
      lastPick.current = index;
      return on ? [...new Set([...list, ...ids])] : list.filter((x) => !ids.includes(x));
    });
  };

  const bulk = async (kind, extra = {}) => {
    const ids = live.current.picked;
    setBulkNote(null);
    try {
      const res = await api('conversations/bulk', { method: 'POST', data: { ids, action: kind, ...extra } });
      rt.setCounts(res.counts);
      const failed = Object.keys(res.failed || {}).length;
      setBulkNote(failed ? { kind: 'amber', text: sprintf(/* translators: 1: how many were done, 2: how many were not, 3: the reason */ __('%1$d done, %2$d not: %3$s', 'sales-igniter-live-chat-ai-chatbot-lite'), res.done, failed, Object.values(res.failed)[0]) } : { kind: 'green', text: sprintf(/* translators: %d: how many conversations were changed */ __('%d done.', 'sales-igniter-live-chat-ai-chatbot-lite'), res.done) });
      setPicked([]);
      loadList();
      if (live.current.selectedId && ids.includes(live.current.selectedId)) {
        later('detail', refreshDetail, 100);
      }
    } catch (e) {
      setBulkNote({ kind: 'red', text: (e && e.message) || __('That did not work.', 'sales-igniter-live-chat-ai-chatbot-lite') });
    }
  };

  useEffect(() => {
    api('views')
      .then((r) => setSavedViews(r.views || []))
      .catch(() => undefined);
  }, []);

  const saveViews = async (list) => {
    try {
      const r = await api('views', { method: 'PUT', data: { views: list } });
      setSavedViews(r.views);
      return r.views;
    } catch (e) {
      throw e;
    }
  };
  const saveView = async (v) => {
    try {
      const list = v.id ? savedViews.map((x) => (x.id === v.id ? v : x)) : [...savedViews, v];
      const out = await saveViews(list);
      const made = v.id ? out.find((x) => x.id === v.id) : out[out.length - 1];
      setEditingView(null);
      if (made) {
        go(`v:${made.id}`, null);
      }
      return null;
    } catch (e) {
      return (e && e.message) || __('The view was not saved.', 'sales-igniter-live-chat-ai-chatbot-lite');
    }
  };
  const deleteView = async () => {
    const v = editingView;
    // eslint-disable-next-line no-alert
    if (!v || !v.id || !window.confirm(sprintf(/* translators: %s: the name of a saved view */ __('Delete the view "%s"?', 'sales-igniter-live-chat-ai-chatbot-lite'), v.name))) return;
    try {
      await saveViews(savedViews.filter((x) => x.id !== v.id));
      setEditingView(null);
      go('all', null);
    } catch (e) {
      // keep the dialog open
    }
  };

  // ---- the open conversation ----------------------------------------------------------------------------------------
  const refreshDetail = async () => {
    const d = live.current.detail;
    const id = live.current.selectedId;
    if (!id || !d || d.conversation.id !== id) {
      return;
    }
    const after = d.messages.reduce((max, m) => Math.max(max, m.seq), 0);
    try {
      const res = await api(`conversations/${id}/messages?after_seq=${after}`);
      setDetail((x) => (x && x.conversation.id === id ? { ...x, conversation: res.conversation, messages: mergeMessages(x.messages, res.messages) } : x));
      if (res.messages.some((m) => m.author === 'contact')) {
        setContactTyping(0);
      }
    } catch (e) {
      // the next event or poll catches up
    }
  };

  useEffect(() => {
    rt.watch(selectedId);
    setDetail(null);
    setDetailError(null);
    setContactTyping(0);
    setColleague(null);
    if (!selectedId) {
      return undefined;
    }
    let gone = false;
    api(`conversations/${selectedId}`)
      .then((res) => !gone && setDetail(res))
      .catch((e) => !gone && setDetailError((e && e.message) || __('This conversation could not be loaded.', 'sales-igniter-live-chat-ai-chatbot-lite')));
    return () => {
      gone = true;
    };
  }, [selectedId]);

  useEffect(() => () => rt.watch(null), []);

  // read marker: the open conversation in a visible tab is read
  useEffect(() => {
    if (!detail || !visible) {
      return;
    }
    const c = detail.conversation;
    if (c.lastSeq > c.operatorReadSeq || c.unread > 0) {
      const seq = c.lastSeq;
      api(`conversations/${c.id}/read`, { method: 'POST', data: { seq } })
        .then((res) => {
          rt.setCounts(res.counts);
          setDetail((x) => (x && x.conversation.id === c.id ? { ...x, conversation: { ...x.conversation, operatorReadSeq: seq, unread: 0 } } : x));
          setItems((list) => list.map((it) => (it.id === c.id ? { ...it, unread: 0 } : it)));
        })
        .catch(() => undefined);
    }
  }, [detail && detail.conversation.id, detail && detail.conversation.lastSeq, visible]);

  // ---- realtime -----------------------------------------------------------------------------------------------------
  const onEvent = useRef(null);
  onEvent.current = (e) => {
    const sel = live.current.selectedId;
    const p = e.payload || {};
    if (e.type === 'conversation.changed' && p.deleted) {
      if (sel === p.id) {
        go(live.current.view, null);
      }
      setItems((list) => list.filter((it) => it.id !== p.id));
      later('list', () => loadList(), 400);
      return;
    }
    if (applyFilters('inbox.listEvents', ['conversation.changed', 'escalation.created']).includes(e.type)) {
      later('list', () => loadList(), 400);
      if (sel && (p.id === sel || p.conversation === sel)) {
        later('detail', refreshDetail, 150);
      }
      return;
    }
    if (applyFilters('inbox.detailEvents', []).includes(e.type)) {
      if (sel && p.conversation === sel) {
        later('detail', refreshDetail, 150);
      }
      return;
    }
    if (e.type === 'operator.typing') {
      if (p.conversation === sel && Number(p.user) !== me) {
        setColleague({ name: p.name, note: Boolean(p.note), until: Date.now() + 6000 });
      }
      return;
    }
    if (!sel || e.conversation !== sel) {
      return;
    }
    if (e.type === 'message.created' || e.type === 'status.changed' || e.type === 'delivery.changed' || e.type === 'seen') {
      if (e.type === 'message.created' && p.author === 'contact') {
        setContactTyping(0);
      }
      later('detail', refreshDetail, 150);
    } else if (e.type === 'typing' && p.who === 'contact') {
      setContactTyping(Date.now() + 6000);
    }
  };

  useEffect(
    () =>
      rt.subscribe((type, data) => {
        if (type === 'counts') {
          setCounts(data);
        } else if (type === 'event') {
          onEvent.current(data);
        }
      }),
    []
  );

  useEffect(() => {
    api('operators')
      .then((res) => setOperators(res.operators || []))
      .catch(() => undefined);
    const onVisibility = () => setVisible(document.visibilityState !== 'hidden');
    document.addEventListener('visibilitychange', onVisibility);
    return () => {
      document.removeEventListener('visibilitychange', onVisibility);
      Object.values(timers.current).forEach((t) => window.clearTimeout(t));
    };
  }, []);

  // typing hints fade out
  useEffect(() => {
    const until = Math.max(contactTyping, colleague ? colleague.until : 0);
    if (until > Date.now()) {
      const t = window.setTimeout(() => {
        if (contactTyping && contactTyping <= Date.now()) {
          setContactTyping(0);
        }
        if (colleague && colleague.until <= Date.now()) {
          setColleague(null);
        }
      }, until - Date.now() + 30);
      return () => window.clearTimeout(t);
    }
    return undefined;
  }, [contactTyping, colleague]);

  // ---- actions ------------------------------------------------------------------------------------------------------
  const applied = (res) => {
    if (res && res.conversation) {
      const updated = res.conversation;
      const prevRow = live.current.items.find((it) => it.id === updated.id);
      setItems((list) => list.map((it) => (it.id === updated.id ? { ...it, ...updated } : it)));
      if (prevRow && prevRow.lastAuthor !== updated.lastAuthor && updated.status !== 'resolved') {
        setTurnCounts((tc) => {
          if (!tc) return tc;
          let { all, needs, replied } = tc;
          if (prevRow.lastAuthor === 'contact') needs = Math.max(0, needs - 1);
          if (prevRow.lastAuthor === 'operator' || prevRow.lastAuthor === 'ai') replied = Math.max(0, replied - 1);
          if (updated.lastAuthor === 'contact') needs += 1;
          if (updated.lastAuthor === 'operator' || updated.lastAuthor === 'ai') replied += 1;
          return { all, needs, replied };
        });
      }
      setDetail((x) =>
        x && x.conversation.id === updated.id
          ? applyFilters(
              'inbox.applied',
              {
                ...x,
                conversation: { ...x.conversation, ...updated },
                // a change to the person (the phone bar's Save to contact) shows in the profile at once
                contact: res.contact && x.contact ? { ...x.contact, ...res.contact } : x.contact,
                messages: mergeMessages(x.messages, res.messages || []),
              },
              res,
              x
            )
          : x
      );
    }
    later('list', () => loadList(), 100);
  };

  // a conversation was deleted here (the profile pane's "Delete this conversation"): on to the next one
  const gone = (id) => {
    const list = live.current.items;
    const at = list.findIndex((c) => c.id === id);
    const next = list[at + 1] || list[at - 1];
    setItems((all) => all.filter((c) => c.id !== id));
    go(live.current.view, next && next.id !== id ? next.id : null);
    later('list', () => loadList(), 100);
  };

  const action = async (kind, arg) => {
    const id = live.current.selectedId;
    if (!id) {
      return;
    }
    const routes = {
      takeover: [`conversations/${id}/takeover`, 'POST', {}],
      handback: [`conversations/${id}/handback`, 'POST', {}],
      resolve: [`conversations/${id}/resolve`, 'POST', {}],
      reopen: [`conversations/${id}/reopen`, 'POST', {}],
      assign: [`conversations/${id}`, 'PATCH', { assignee: arg === null ? null : Number(arg) }],
    };
    const [path, method, data] = routes[kind];
    try {
      const res = await api(path, { method, data });
      applied(res);
      if (kind === 'assign') {
        later('detail', refreshDetail, 100);
      }
      if (kind === 'resolve' && live.current.view !== 'resolved') {
        // move on to the next open conversation, like a mail client
        const list = live.current.items;
        const at = list.findIndex((c) => c.id === id);
        const next = list[at + 1] || list[at - 1];
        if (next) {
          go(live.current.view, next.id);
        }
      }
      return null;
    } catch (e) {
      return (e && e.message) || __('That did not work. Please try again.', 'sales-igniter-live-chat-ai-chatbot-lite');
    }
  };

  // ---- keyboard: J/K move, R reply, N note, E resolve, T take over, / search ------------------------------------------------
  useEffect(() => {
    const onKey = (e) => {
      if (e.ctrlKey || e.metaKey || e.altKey || typingTarget(e.target) || e.defaultPrevented) {
        return;
      }
      const list = live.current.items;
      const at = list.findIndex((c) => c.id === live.current.selectedId);
      const key = e.key.toLowerCase();
      if (key === 'j' || key === 'k') {
        const next = list[key === 'j' ? at + 1 : Math.max(0, at - 1)] || list[0];
        if (next) {
          e.preventDefault();
          go(live.current.view, next.id);
        }
      } else if ((key === 'r' || key === 'n') && composer.current) {
        e.preventDefault();
        composer.current.focus(key === 'n' ? 'note' : 'reply');
      } else if (key === 'e' && live.current.detail) {
        e.preventDefault();
        action(live.current.detail.conversation.status === 'resolved' ? 'reopen' : 'resolve');
      } else if (key === 't' && live.current.detail) {
        e.preventDefault();
        action('takeover');
      } else if (key === '/' && search.current) {
        e.preventDefault();
        search.current.focus();
      } else if (key === 'x' && live.current.selectedId) {
        e.preventDefault();
        const i = list.findIndex((c) => c.id === live.current.selectedId);
        if (i >= 0) pick(list[i].id, i, e.shiftKey);
      } else if (key === 's' && live.current.detail) {
        const btn = document.querySelector('[data-silc-snooze]');
        if (btn) {
          e.preventDefault();
          btn.click();
        }
      } else if (e.key === 'Escape' && live.current.picked.length) {
        setPicked([]);
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, []);

  // the command palette (App) asks for actions on the open conversation
  useEffect(() => {
    const onCommand = async (e) => {
      const d = e.detail || {};
      const id = live.current.selectedId;
      if (!id) return;
      if (d.action === 'snooze') {
        try {
          applied(await snooze(id, d.when === 'reply' ? 'reply' : PRESETS[d.preset || 0][1]()));
        } catch (err) {
          // shown nowhere better: the list reloads anyway
        }
      } else if (['resolve', 'reopen', 'takeover', 'handback'].includes(d.action)) {
        action(d.action);
      } else if (d.action === 'assign_me') {
        action('assign', me);
      } else if (d.action === 'reply' || d.action === 'note') {
        if (composer.current) composer.current.focus(d.action);
      }
    };
    window.addEventListener('silc:command', onCommand);
    return () => window.removeEventListener('silc:command', onCommand);
  }, []);

  return (
    <div className={`silc-inbox${selectedId ? ' has-selection' : ''}${profileOpen ? ' profile-toggled' : ''}${parts.value('shellClass', '')}`}>
      {parts.nodes('beforeList')}
      <ListPane
        view={view}
        views={views}
        counts={counts}
        parts={parts}
        items={items}
        loading={loading}
        error={listError}
        more={more}
        onMore={() => loadList(true)}
        q={q}
        setQ={setQ}
        searchRef={search}
        selectedId={selectedId}
        me={me}
        onView={(v) => go(v, null)}
        onSelect={(id) => go(view, id)}
        picked={picked}
        onPick={pick}
        savedViews={savedViews}
        onNewView={() => setEditingView({})}
        onEditView={(v) => setEditingView(v)}
        csat={view === 'resolved' ? csat : null}
        turnFilter={turnFilter}
        onTurnFilter={setTurnFilter}
        turnCounts={turnCounts}
        showTurnFilters={showTurnFilters}
        previewMode={previewMode}
        bulkBar={
          picked.length ? (
            <BulkBar count={picked.length} view={view} operators={operators} me={me} onAction={bulk} onClear={() => setPicked([])} />
          ) : bulkNote ? (
            <p className={`silc-alert silc-alert--${bulkNote.kind} silc-list__msg`} role="status">
              {bulkNote.text}
            </p>
          ) : null
        }
      />
      {parts.nodes('afterList')}
      {editingView ? (
        <ViewDialog
          view={editingView.id ? editingView : null}
          operators={operators}
          groups={[...new Set(items.map((c) => c.group).filter(Boolean))]}
          onSave={saveView}
          onDelete={deleteView}
          onClose={() => setEditingView(null)}
        />
      ) : null}
      {selectedId ? (
        <ConversationPane
          key={selectedId}
          detail={detail}
          error={detailError}
          me={me}
          operators={operators}
          contactTyping={contactTyping > Date.now()}
          colleague={colleague}
          composerRef={composer}
          onAction={action}
          onSent={applied}
          onBack={() => go(view, null)}
          onToggleProfile={() => setProfileOpen((o) => !o)}
          onOpen={(id) => {
            go(view, id);
            later('list', () => loadList(), 100);
          }}
        />
      ) : (
        <section className="silc-conv silc-conv--empty" aria-label={__('Conversation', 'sales-igniter-live-chat-ai-chatbot-lite')}>
          <div className="silc-empty">
            <span className="silc-empty__icon">
              <Icon name="inbox" size={26} />
            </span>
            <h2 className="silc-empty__title">{__('Pick a conversation', 'sales-igniter-live-chat-ai-chatbot-lite')}</h2>
            <p className="silc-empty__line">{__('J and K move through the list, R replies, N adds a private note, E resolves, S snoozes, X selects. Ctrl+K finds anything.', 'sales-igniter-live-chat-ai-chatbot-lite')}</p>
            <SetupChecklist />
          </div>
        </section>
      )}
      {selectedId && detail ? (
        <ProfilePane detail={detail} inbox={parts} onOpen={(id) => go(view, id)} onClose={() => setProfileOpen((o) => !o)} onDelete={gone} onApplied={applied} />
      ) : null}
    </div>
  );
}
