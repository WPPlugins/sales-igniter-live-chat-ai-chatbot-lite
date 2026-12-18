// The translatable words of the scripts, read the way `wp i18n make-pot` reads JavaScript: calls of __, _x, _n and _nx,
// as plain names in the source (`__('Send', 'domain')`) or as members in a built file (`(0, x.__)("Send", "domain")`,
// `wp.i18n.__(…)`). The build uses it to check that a minified bundle still shows every call to make-pot, and to write
// the PHP lists in src/I18n/ (words for the boot data, and every string for the POT, whose make-pot may skip assets/).
import ts from 'typescript';

/** Where each argument is, per function (null: the number). */
const ARGS = {
  __: ['msgid', 'domain'],
  _x: ['msgid', 'context', 'domain'],
  _n: ['msgid', 'plural', null, 'domain'],
  _nx: ['msgid', 'plural', null, 'context', 'domain'],
};

/** `__`, `x.__` or `(0, x.__)`: the function's name, else null. */
function calleeName(expr) {
  let e = expr;
  while (ts.isParenthesizedExpression(e)) {
    e = e.expression;
  }
  if (ts.isBinaryExpression(e) && e.operatorToken.kind === ts.SyntaxKind.CommaToken) {
    e = e.right;
  }
  if (ts.isIdentifier(e)) {
    return e.text;
  }
  if (ts.isPropertyAccessExpression(e) && ts.isIdentifier(e.name)) {
    return e.name.text;
  }
  return null;
}

function kindOf(file) {
  if (file.endsWith('.tsx')) return ts.ScriptKind.TSX;
  if (file.endsWith('.ts')) return ts.ScriptKind.TS;
  if (file.endsWith('.jsx')) return ts.ScriptKind.JSX;
  return ts.ScriptKind.JS;
}

/** The translators' note right before a call (or before what holds it on the same line), without the comment marks. */
function noteFor(code, node, sf) {
  const line = (pos) => sf.getLineAndCharacterOfPosition(pos).line;
  for (let n = node, depth = 0; n && depth < 4; n = n.parent, depth++) {
    // a comment on the same line as what comes before it (`sprintf(/* translators: … */ __(…))`) is a trailing one to
    // TypeScript, one on a line of its own a leading one
    const ranges = [...(ts.getTrailingCommentRanges(code, n.pos) || []), ...(ts.getLeadingCommentRanges(code, n.pos) || [])];
    for (const r of ranges.reverse()) {
      const text = code.slice(r.pos, r.end).replace(/^\/\*+|\*+\/$|^\/\/+/g, '').replace(/\n\s*\*?/g, ' ').trim();
      if (/^translators:/i.test(text)) {
        return text.replace(/\s+/g, ' ');
      }
    }
    if (n.parent && line(n.parent.getStart(sf)) !== line(node.getStart(sf))) {
      break;
    }
  }
  return '';
}

/**
 * Every translation call in a file's code. `problems` gets the calls make-pot couldn't read (an argument that is not a
 * plain string, a missing domain).
 */
export function extract(code, file, problems = []) {
  const sf = ts.createSourceFile(file, code, ts.ScriptTarget.Latest, true, kindOf(file));
  const out = [];
  const visit = (node) => {
    if (ts.isCallExpression(node)) {
      const fn = calleeName(node.expression);
      if (fn && Object.prototype.hasOwnProperty.call(ARGS, fn)) {
        const entry = { fn, file, line: sf.getLineAndCharacterOfPosition(node.getStart(sf)).line + 1 };
        let ok = true;
        ARGS[fn].forEach((role, i) => {
          if (!role) {
            return;
          }
          const arg = node.arguments[i];
          if (arg && (ts.isStringLiteral(arg) || ts.isNoSubstitutionTemplateLiteral(arg))) {
            entry[role] = arg.text;
          } else {
            ok = false;
          }
        });
        if (ok) {
          entry.note = noteFor(code, node, sf);
          out.push(entry);
        } else {
          problems.push(`${file}:${entry.line} ${node.getText(sf).slice(0, 120)}`);
        }
      }
    }
    ts.forEachChild(node, visit);
  };
  visit(sf);
  return out;
}

/** What identifies a string in a catalogue: the context and the English, as gettext and Jed join them. */
export function keyOf(entry) {
  return (entry.context !== undefined ? entry.context + '\u0004' : '') + entry.msgid;
}

/** The entries of one domain, one per key, sorted (the first one found keeps its note and plural). */
export function catalogue(entries, domain) {
  const seen = new Map();
  for (const e of entries) {
    if (e.domain !== domain) {
      continue;
    }
    const key = keyOf(e);
    const had = seen.get(key);
    if (!had) {
      seen.set(key, { ...e, key });
    } else if (!had.note && e.note) {
      had.note = e.note;
    }
  }
  return [...seen.values()].sort((a, b) => (a.key < b.key ? -1 : a.key > b.key ? 1 : 0));
}

const q = (s) => "'" + String(s).replace(/\\/g, '\\\\').replace(/'/g, "\\'") + "'";

function phpCall(e, domain) {
  const d = q(domain);
  if (e.plural !== undefined) {
    return e.context !== undefined ? `_nx_noop(${q(e.msgid)}, ${q(e.plural)}, ${q(e.context)}, ${d})` : `_n_noop(${q(e.msgid)}, ${q(e.plural)}, ${d})`;
  }
  return e.context !== undefined ? `_x(${q(e.msgid)}, ${q(e.context)}, ${d})` : `__(${q(e.msgid)}, ${d})`;
}

/**
 * A generated PHP class whose `all()` returns `key => translation` (or the `_n_noop()` array of a plural) for every
 * entry: `wp i18n make-pot` finds the strings in it, with their translators' notes, and PHP can send the translated
 * words to a script that has no WordPress i18n of its own.
 */
export function phpClass({ namespace, name, domain, entries, about, source }) {
  const lines = entries.map((e) => {
    const key = e.context !== undefined ? `${q(e.context)} . "\\x04" . ${q(e.msgid)}` : q(e.msgid);
    const note = e.note ? `/* ${e.note.replace(/\*\//g, '* /')} */ ` : '';
    return `            ${key} => ${note}${phpCall(e, domain)},`;
  });
  const plurals = entries.filter((e) => e.plural !== undefined);
  // Words::boot() translates a plural for each form's first number through plural(): every text, context and domain
  // is a literal string here, so make-pot and the review tools read them
  const pluralMethod = plurals.length
    ? [
        '',
        '    /** The translation of a plural for a number: the same strings as the _n_noop() entry of the key. */',
        '    public static function plural(string $key, int $number): string',
        '    {',
        '        return match ($key) {',
        ...plurals.map((e) => {
          const key = e.context !== undefined ? `${q(e.context)} . "\\x04" . ${q(e.msgid)}` : q(e.msgid);
          const call =
            e.context !== undefined
              ? `_nx(${q(e.msgid)}, ${q(e.plural)}, $number, ${q(e.context)}, ${q(domain)})`
              : `_n(${q(e.msgid)}, ${q(e.plural)}, $number, ${q(domain)})`;
          return `            ${key} => ${e.note ? `/* ${e.note.replace(/\*\//g, '* /')} */ ` : ''}${call},`;
        }),
        "            default => '',",
        '        };',
        '    }',
      ]
    : [];
  return [
    '<?php',
    '',
    `// Generated by ${source}: do not edit. Change the words in the scripts and build again.`,
    '',
    'declare(strict_types=1);',
    '',
    `namespace ${namespace};`,
    '',
    '/**',
    ...about.map((l) => ` * ${l}`.trimEnd()),
    ' */',
    `final class ${name}`,
    '{',
    `    public const DOMAIN = ${q(domain)};`,
    `    public const COUNT = ${entries.length};`,
    '',
    '    /** @return array<string, string|array<string, string|null>> English (context \\x04 English) => translation, or a plural */',
    '    public static function all(): array',
    '    {',
    '        return [',
    ...lines,
    '        ];',
    '    }',
    ...pluralMethod,
    '}',
    '',
  ].join('\n');
}
