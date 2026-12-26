// Compares, in a real browser, the CSS written by PHP with the values of the Web library (webdimens) on the same window.
//   node tests/browser/compare.mjs <folder of appdimens-web, built with `npm ci && npm run build`>
import { execFileSync } from 'node:child_process';
import { createServer } from 'node:http';
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { join, normalize, resolve } from 'node:path';

const { chromium } = createRequire(import.meta.url)('playwright');
const web = resolve(process.argv[2] ?? '../appdimens-web');
const { css, custom, refused, document: strategies } = JSON.parse(
  execFileSync('php', [fileURLToPath(new URL('./dump.php', import.meta.url))], { encoding: 'utf8', maxBuffer: 1 << 26 }),
);
if (Object.keys(refused).join() !== 'both') throw new Error(`strategies refused by PHP: ${JSON.stringify(refused)}`);

// Names whose value plain CSS follows. The "a" names need the aspect ratio and are documented as equal to the plain ones.
const builtIn = [...new Set([...css.matchAll(/--([a-z]+(?:Ph|Lh|Pw|Lw)?(?:i)?):/g)].map((m) => m[1]))].filter((n) => !n.endsWith('a'));
const names = [...builtIn, ...custom.flatMap((id) => [`cdp-${id}`, `csp-${id}`])];
const curved = /^(pw|a|log)[shw]/; // straight pieces, within 0.1 %

const page = (body) => `<!doctype html><meta name="viewport" content="width=device-width"><style>${css}</style><body>${body}`;
const server = createServer((request, response) => {
  if (request.url === '/') return response.setHeader('Content-Type', 'text/html').end(page(''));
  const file = join(web, 'dist', normalize(request.url).replace(/^(\.\.[/\\])+/, ''));
  try {
    response.setHeader('Content-Type', 'text/javascript').end(readFileSync(file));
  } catch {
    response.writeHead(404).end();
  }
}).listen(0, '127.0.0.1');
await new Promise((ready) => server.once('listening', ready));
const origin = `http://127.0.0.1:${server.address().port}/`;

const browser = await chromium.launch(process.env.CHROMIUM ? { executablePath: process.env.CHROMIUM } : {});
let checked = 0;
let worst = 0;
const wrong = [];
const windows = [[320, 568], [360, 800], [412, 915], [568, 320], [599, 960], [600, 960], [699, 1000], [701, 1000], [768, 1024], [915, 412], [1024, 768], [1280, 800], [1920, 1080], [2560, 1440], [3840, 2160]];
for (const [width, height] of windows) {
  for (const scale of [1, 2]) {
    // Touch devices: in a small window of a computer, rules for "desktop" apply on the Web library and cannot in plain CSS.
    const tab = await browser.newPage({ viewport: { width, height }, screen: { width, height }, deviceScaleFactor: scale, hasTouch: true, isMobile: true });
    const errors = [];
    tab.on('pageerror', (error) => errors.push(error.message));
    await tab.goto(origin);
    const measure = () =>
      tab.evaluate((list) => {
        const box = document.createElement('div');
        document.body.append(box);
        box.style.cssText = 'position:absolute;overflow:hidden;width:0;height:0';
        const read = {};
        for (const name of list) {
          box.style.width = `calc(10000 * var(--${name}))`;
          read[name] = box.getBoundingClientRect().width / 10000;
        }
        box.remove();
        return read;
      }, names);
    const php = await measure();
    await tab.addScriptTag({ url: '/webdimens.global.js' });
    await tab.evaluate(async (document_) => {
      WebDimens.loadScalingStrategies(document_);
      WebDimens.installCustomCss();
      await new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(done)));
    }, strategies);
    const js = await measure();
    if (errors.length) throw new Error(errors.join('\n'));
    for (const name of names) {
      const off = Math.abs(php[name] - js[name]) / js[name];
      checked++;
      worst = Math.max(worst, off);
      // The Web library rounds its variables to 0.0001 px.
      if (!(off <= (curved.test(name) || name.startsWith('c') ? 0.0011 : 0.00005) + 0.00006 / js[name])) wrong.push(`${width}x${height}@${scale} --${name}: PHP ${php[name]}, Web ${js[name]}`);
    }
    await tab.close();
  }
}
await browser.close();
server.close();
console.log(`${checked} values of ${names.length} names in ${windows.length * 2} windows, largest difference ${(worst * 100).toFixed(4)} %, ${wrong.length} wrong`);
if (wrong.length) {
  console.error(wrong.slice(0, 40).join('\n'));
  process.exit(1);
}
