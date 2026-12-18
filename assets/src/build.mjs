// Builds the admin app (React from WordPress via wp.element) and the visitor widget (Preact, Shadow DOM) with esbuild,
// writes the WordPress asset files (dependencies + version) and checks the widget's weight: the loader and the chat
// bundle at most 30 KB gzipped each, or the build fails. The source is in assets/src.
//
//   npm install
//   node assets/src/build.mjs            build once (minified)
//   node assets/src/build.mjs --watch    rebuild on change (not minified)
import * as esbuild from 'esbuild';
import { createHash } from 'node:crypto';
import { readFileSync, writeFileSync, mkdirSync, rmSync, existsSync } from 'node:fs';
import { gzipSync } from 'node:zlib';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { catalogue, extract, keyOf, phpClass } from './i18n-strings.mjs';

const root = join(dirname(fileURLToPath(import.meta.url)), '../..');
const watch = process.argv.includes('--watch');
const BUDGET = 30 * 1024;
const DOMAIN = 'sales-igniter-live-chat-ai-chatbot-lite';

// Maps `@wordpress/x` imports to the `wp.x` globals WordPress already loads, and records them as dependencies.
const WP_GLOBALS = {
  '@wordpress/element': ['element', 'wp-element'],
  '@wordpress/api-fetch': ['apiFetch', 'wp-api-fetch'],
  '@wordpress/i18n': ['i18n', 'wp-i18n'],
};
function wordpressGlobals(deps) {
  return {
    name: 'wordpress-globals',
    setup(build) {
      build.onResolve({ filter: /^@wordpress\// }, (args) => {
        if (!WP_GLOBALS[args.path]) {
          return { errors: [{ text: `No WordPress global mapping for ${args.path}` }] };
        }
        deps.add(WP_GLOBALS[args.path][1]);
        return { path: args.path, namespace: 'wp-global' };
      });
      build.onLoad({ filter: /.*/, namespace: 'wp-global' }, (args) => ({
        contents: `module.exports = window.wp.${WP_GLOBALS[args.path][0]};`,
        loader: 'js',
      }));
    },
  };
}

function writeAsset(outDir, name, deps) {
  const js = readFileSync(join(outDir, `${name}.js`));
  const css = existsSync(join(outDir, `${name}.css`)) ? readFileSync(join(outDir, `${name}.css`)) : Buffer.alloc(0);
  const version = createHash('sha256').update(js).update(css).digest('hex').slice(0, 12);
  const list = [...deps].sort().map((d) => `'${d}'`).join(', ');
  writeFileSync(join(outDir, `${name}.asset.php`), `<?php return array('dependencies' => array(${list}), 'version' => '${version}');\n`);
}

function report(file, budget) {
  const bytes = readFileSync(file);
  const gz = gzipSync(bytes, { level: 9 }).length;
  const line = `${file.replace(`${root}/`, '')}: ${(bytes.length / 1024).toFixed(1)} KB, ${(gz / 1024).toFixed(1)} KB gzipped`;
  if (budget && gz > budget) {
    console.error(`${line}: over the ${(budget / 1024).toFixed(0)} KB budget`);
    return false;
  }
  console.log(line);
  return true;
}

const adminDeps = new Set();
const adminOut = join(root, 'assets/build/admin');
const widgetOut = join(root, 'assets/build/widget');
if (!watch) {
  rmSync(join(root, 'assets/build'), { recursive: true, force: true });
}
mkdirSync(adminOut, { recursive: true });
mkdirSync(widgetOut, { recursive: true });

const common = {
  // metafile paths (the words below) are relative to the plugin
  absWorkingDir: root,
  bundle: true,
  minify: !watch,
  sourcemap: watch ? 'inline' : false,
  target: ['es2019'],
  legalComments: 'none',
  logLevel: 'warning',
};

const admin = {
  ...common,
  entryPoints: { index: join(root, 'assets/src/admin/index.jsx') },
  outdir: adminOut,
  format: 'iife',
  // the root tsconfig.json is the widget's (Preact); without this esbuild would apply its JSX settings here too
  tsconfigRaw: {},
  jsx: 'transform',
  jsxFactory: 'createElement',
  jsxFragment: 'Fragment',
  inject: [join(root, 'assets/src/admin/jsx-shim.js')],
  loader: { '.woff2': 'file', '.woff': 'file', '.svg': 'text' },
  assetNames: 'fonts/[name]-[hash]',
  metafile: true,
  plugins: [wordpressGlobals(adminDeps)],
};

const widget = {
  ...common,
  entryPoints: {
    loader: join(root, 'assets/src/widget/loader.ts'),
    chat: join(root, 'assets/src/widget/chat.tsx'),
  },
  outdir: widgetOut,
  format: 'iife',
  jsx: 'automatic',
  jsxImportSource: 'preact',
  loader: { '.css': 'text', '.svg': 'text' },
  // the widget's own i18n: the words come with the boot data, not from WordPress's script (i18n.ts)
  alias: { '@wordpress/i18n': join(root, 'assets/src/widget/i18n.ts') },
  metafile: true,
};

// ---- the words ----------------------------------------------------------------------------------------------------------
// Every __() of a bundle's own source files, in this plugin's domain, is written to a PHP list in src/I18n/: make-pot
// finds them there whatever it skips, and the widget's list is what the server translates into its boot data. The
// admin bundle must still show every call to make-pot after minifying (translate.wordpress.org reads the built file).
const read = (file) => readFileSync(join(root, file), 'utf8');
function sourceEntries(metafile, dir, problems) {
  const files = Object.keys(metafile.inputs).filter((file) => file.startsWith(dir) && /\.(jsx?|tsx?)$/.test(file));
  const entries = files.flatMap((file) => extract(read(file), file, problems));
  entries.filter((e) => e.domain !== DOMAIN).forEach((e) => problems.push(`${e.file}:${e.line} domain '${e.domain}', not '${DOMAIN}'`));
  return entries;
}
// The Upgrade screen's words get their own list: the paid plugins are named on that screen only (the review rules,
// tests/Wp/ReviewRulesTest.php), so the list of the rest of the app names none of them either.
const UPGRADE = 'assets/src/admin/screens/Upgrade.jsx';
function writeWords(name, entries, about) {
  const file = join(root, `src/I18n/${name}.php`);
  mkdirSync(dirname(file), { recursive: true });
  writeFileSync(file, phpClass({ namespace: 'SalesIgniter\\LiveChat\\I18n', name, domain: DOMAIN, entries, about, source: 'assets/src/build.mjs' }));
  console.log(`src/I18n/${name}.php: ${entries.length} strings`);
}
function words(adminMeta, widgetMeta) {
  const problems = [];
  const adminAll = sourceEntries(adminMeta, 'assets/src/admin/', problems);
  const admin = catalogue(adminAll.filter((e) => e.file !== UPGRADE), DOMAIN);
  const rest = new Set(admin.map((e) => e.key));
  const upgrade = catalogue(adminAll.filter((e) => e.file === UPGRADE), DOMAIN).filter((e) => !rest.has(e.key));
  const built = new Set(catalogue(extract(read('assets/build/admin/index.js'), 'assets/build/admin/index.js', problems), DOMAIN).map(keyOf));
  [...admin, ...upgrade].filter((e) => !built.has(e.key)).forEach((e) => problems.push(`${e.file}:${e.line} not found by make-pot in the built index.js: ${e.key}`));
  const widget = catalogue(sourceEntries(widgetMeta, 'assets/src/widget/', problems), DOMAIN);
  if (problems.length) {
    console.error(`Translation calls make-pot can't read:\n  ${problems.join('\n  ')}`);
    process.exit(1);
  }
  writeWords('AdminStrings', admin, [
    "The admin app's strings (assets/build/admin/index.js), so make-pot finds them in PHP too, with the translators'",
    'notes from the source. Never used on a page: the app gets its translations from wp_set_script_translations().',
    "The Upgrade screen's own words are in UpgradeStrings.",
  ]);
  writeWords('UpgradeStrings', upgrade, [
    "The admin app's Upgrade screen's strings (assets/src/admin/screens/Upgrade.jsx, in assets/build/admin/index.js),",
    'for make-pot, like AdminStrings. Never used on a page.',
  ]);
  writeWords('WidgetWords', widget, [
    "The visitor widget's words (assets/build/widget/loader.js and chat.js). The widget has no WordPress i18n of its own:",
    'the boot data carries the ones that differ from the English (Words::boot()).',
  ]);
}

if (watch) {
  const a = await esbuild.context({ ...admin, plugins: [...admin.plugins, { name: 'asset', setup(b) { b.onEnd(() => writeAsset(adminOut, 'index', adminDeps)); } }] });
  const w = await esbuild.context(widget);
  await Promise.all([a.watch(), w.watch()]);
  console.log('watching…');
} else {
  const adminResult = await esbuild.build(admin);
  writeAsset(adminOut, 'index', adminDeps);
  const widgetResult = await esbuild.build(widget);
  writeAsset(widgetOut, 'loader', []);
  writeAsset(widgetOut, 'chat', []);
  words(adminResult.metafile, widgetResult.metafile);
  let ok = report(join(adminOut, 'index.js'));
  ok = report(join(adminOut, 'index.css')) && ok;
  ok = report(join(widgetOut, 'loader.js'), BUDGET) && ok;
  ok = report(join(widgetOut, 'chat.js'), BUDGET) && ok;
  if (!ok) {
    process.exit(1);
  }
}
