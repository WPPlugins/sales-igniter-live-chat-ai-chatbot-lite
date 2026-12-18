// Where extensions put their parts into the app, and where Lite's own screens and views are listed too. Everything is
// added while the scripts load: index.jsx mounts the app only after that, so a list never changes while the app runs.
//
//   add(slot, item)                  an item for a list; the same id replaces it. `order` sorts (default 100), `when(ctx)`
//                                    leaves it out, everything else is the slot's business.
//   list(slot, ctx)                  the items, sorted, without those whose `when(ctx)` says no.
//   <Slot name="…" any="props" />    draws the slot's items: each is { component }.
//   useParts(slot, ctx)              for a pane with state of its own: runs every item's `use(ctx)` (a React hook) and
//                                    gives back what they returned; see below.
//   addFilter(name, fn, order)       changes a value: fn(value, ...args) returns the new one.
//   applyFilters(name, value, ...)   the value after every filter.
//   setLabels({ key: text })         replaces wording; label(key) reads it.
import { Fragment, createElement } from '@wordpress/element';

const lists = {};
const filters = {};
const labels = {};

const sorted = (items) => items.map((item, at) => [item, at]).sort((a, b) => (a[0].order ?? 100) - (b[0].order ?? 100) || a[1] - b[1]).map((x) => x[0]);

export function add(slot, item) {
  const items = (lists[slot] = lists[slot] || []);
  const at = item.id === undefined ? -1 : items.findIndex((x) => x.id === item.id);
  if (at >= 0) {
    items[at] = item;
  } else {
    items.push(item);
  }
}

export function list(slot, ctx) {
  return sorted(lists[slot] || []).filter((item) => !item.when || item.when(ctx));
}

export function addFilter(name, fn, order = 10) {
  (filters[name] = filters[name] || []).push({ fn, order });
}

export function applyFilters(name, value, ...args) {
  return sorted(filters[name] || []).reduce((v, f) => f.fn(v, ...args), value);
}

export function setLabels(map) {
  Object.assign(labels, map);
}

export function label(key) {
  return labels[key] === undefined ? key : labels[key];
}

export function Slot({ name, ...props }) {
  return list(name, props).map((item, i) => createElement(item.component, { key: item.id ?? i, ...props }));
}

/**
 * Runs the `use(ctx)` of every item of a slot. The list is fixed before the app mounts, so the hooks inside always run
 * in the same order. What the items returned is read with:
 *   nodes(key, ...args)   what they drew for an outlet (a function is called with args), in order, nothing when empty;
 *   value(key, fallback)  the last value given for a key;
 *   run(key, ...args)     calls every function given for a key, gives back their results.
 */
export function useParts(slot, ctx) {
  const got = list(slot).map((item, i) => [item.id ?? i, item.use(ctx) || {}]);
  const given = (key) => got.filter(([, out]) => out[key] !== undefined && out[key] !== null);
  return {
    nodes(key, ...args) {
      return given(key)
        .map(([id, out]) => [id, typeof out[key] === 'function' ? out[key](...args) : out[key]])
        .filter(([, node]) => node !== null && node !== undefined && node !== false)
        .map(([id, node]) => createElement(Fragment, { key: id }, node));
    },
    value(key, fallback) {
      const all = given(key);
      return all.length ? all[all.length - 1][1][key] : fallback;
    },
    run(key, ...args) {
      return given(key).map(([, out]) => out[key](...args));
    },
  };
}
