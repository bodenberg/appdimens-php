// Writes tests/fixtures/web.json: what the Web library (webdimens) answers, so that the PHP output can be compared with it.
//   node tools/web-fixtures.mjs <folder of appdimens-web, built with `npm ci && npm run build`>
import { readFileSync, writeFileSync } from 'node:fs';
import { pathToFileURL } from 'node:url';
import { resolve } from 'node:path';

const web = resolve(process.argv[2] ?? '../appdimens-web');
const core = await import(pathToFileURL(`${web}/dist/index.js`));
const pick = (name) => core[name] ?? (() => { throw new Error(`webdimens has no ${name}`); })();
const attempt = (run) => { try { return run(); } catch { return null; } };

const names = [];
for (const prefix of ['', 'p', 'pw', 'f', 'a', 'dg', 'fl', 'ft', 'i', 'log', 'pr', 'd'])
  for (const axis of ['s', 'h', 'w'])
    for (const kind of ['dp', 'sp', 'em', 'dpPx', 'dpPh', 'dpLw', 'dpLh', 'spPw'])
      for (const flags of ['', 'a', 'i', 'ia']) names.push(prefix + axis + kind + flags);

const values = [
  ...names.map((name) => `16${name}`),
  '8sdp 16sdp', '-4sdp', '.5hdp', '1.25wdp', '16sdp/20ssp', 'calc(100% - 16sdp)', 'min(10sdp,20wdp)', '0 2sdp 4sdp rgba(0,0,0,.2)',
  '16cdp', '16csp-brand', '-2.5cdp-a_b-c', '16px', '1em 2rem', 'url(a/16sdp/b.png)', '"16sdp" 8sdp', "'8sdp'", 'var(--sdp)', '16SDP', '1e3sdp',
  '#16sdp', '16sdpx', '100.125sdp', '0sdp', '00012sdp', '16sdp;8sdp', '3.sdp', '16.0sdp', '0.00001sdp', '123456789sdp',
];
const classes = [
  'p:16sdp', 'px:8sdp', 'size:40sdp', 'fs@sw600:18ssp', 'm@landscape:8hdp', 'p@portrait@w840:1sdp', 'gap@h480:4sdp!', 'w@tv:200sdp', 'h@watch@sw200:20sdp',
  'p@mw:4sdp', 'padding:8sdp_16sdp', '--gap:8sdp', 'border-radius:8cdp-brand', 'r:8cdp', 'p:16px', 'hover:p:16sdp', 'md:flex', 'p:16sdpPx', 'p@nope:16sdp',
  'w:calc(100%-16sdp)', 'w:calc(100%_-_16sdp)', '-webkit-text-stroke-width:1sdp', 'P:16sdp', 'p:16sdp;x', 'p:{16sdp}', 'fs@sw600.5dp:18ssp', 'lh:1.5ssp',
  'p:16sdp!', 'inset:4sdp_auto', 'flex', 'transform:translate(4sdp,8sdp)', 'p@television:3sdp', 'p@multi-window:3sdp', 'p@sw600@landscape:3sdp', 'basis:33.3wdp',
];
const attributes = [
  'padding: 8sdp 16sdp; font-size: 14ssp', 'fs@sw600: 18ssp', 'p: 8sdp !important', 'color: red', 'p:8sdp;;m:4sdp!', 'width@landscape@w840 : 50%', 'bad', 'p@x: 8sdp',
  'content: "a"', 'margin: 0 auto; gap@tv: 12sdp',
];
const { compileDimenClass, compileDimenAttribute, dimenClassesToCss, dimenCss, compileCssText } = core;
for (const name of ['dimenClassesToCss', 'dimenCss']) pick(name);
const sheet = '.a{padding:8sdp 16sdp!important;margin:-4hdp}.b::after{content:"8sdp";width:calc(100% - 3wdp)}@media (min-width:600px){.a{gap:4sdp}}';
const valid = attributes.filter((text) => attempt(() => dimenClassesToCss([], [text])) !== null);
const { SCALED } = core.SCALED ? core : { SCALED: null };
const strategies = [];
for (const name of ['percent', 'power', 'fluid', 'auto', 'diagonal', 'fill', 'fit', 'interpolated', 'logarithmic', 'perimeter', 'density']) {
  strategies.push((await import(pathToFileURL(`${web}/dist/${name}.js`)))[name.toUpperCase()]);
}
if (SCALED) strategies.unshift(SCALED);
const { DimenMetrics, cssDeclarations } = core;
const screens = [
  { screenWidthDp: 411, screenHeightDp: 914, density: 2.625 }, { screenWidthDp: 1280, screenHeightDp: 800, density: 1.5, fontScale: 1.25 },
  { screenWidthDp: 600, screenHeightDp: 400, smallestScreenWidthDp: 400, density: 2, isInMultiWindowMode: true },
].map((screen) => ({ screen, css: cssDeclarations(new DimenMetrics(screen), strategies) }));
writeFileSync(new URL('../tests/fixtures/web.json', import.meta.url), JSON.stringify({
  webdimens: JSON.parse(readFileSync(`${web}/package.json`, 'utf8')).version,
  values: Object.fromEntries(values.map((v) => [v, attempt(() => dimenCss(v))])),
  classes: Object.fromEntries(classes.map((c) => [c, attempt(() => dimenClassesToCss([c]))])),
  allClasses: dimenClassesToCss(classes),
  attributes: Object.fromEntries(attributes.map((a) => [a, attempt(() => dimenClassesToCss([], [a]))])),
  allAttributes: dimenClassesToCss([], valid),
  screens,
  stylesheet: compileCssText ? { source: sheet, result: compileCssText(sheet) } : null,
}, null, 1) + '\n');
