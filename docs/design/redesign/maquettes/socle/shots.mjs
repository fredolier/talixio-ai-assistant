// Captures du socle. Usage : node docs/design/redesign/maquettes/socle/shots.mjs [nom…]
// Échoue (code 1) sur toute requête hors du dossier, toute erreur JS ou tout débordement horizontal.
// Les PNG sont ensuite réduits par reduce.py (palette 256 couleurs, Pillow) pour tenir le dossier sous 2 Mo.
import { createRequire } from 'node:module';
import { fileURLToPath, pathToFileURL } from 'node:url';
import path from 'node:path';
import { readFileSync } from 'node:fs';

const require = createRequire(import.meta.url);
const { chromium } = require('/opt/node-tools/node_modules/playwright');
const dir = path.dirname(fileURLToPath(import.meta.url));
const base = pathToFileURL(dir + path.sep).href;
const url = (f, q = '') => base + f + '?shot=1' + q;

const shots = [
  { name: 'discussion-desktop-light', file: 'discussion.html', q: '&theme=light', w: 1440, h: 900 },
  { name: 'discussion-desktop-dark', file: 'discussion.html', q: '&theme=dark', w: 1440, h: 900 },
  { name: 'discussion-wide-light', file: 'discussion.html', q: '&theme=light', w: 1680, h: 1000, top: true },
  { name: 'discussion-tablet-light', file: 'discussion.html', q: '&theme=light', w: 1024, h: 768 },
  { name: 'discussion-mobile-light', file: 'discussion.html', q: '&theme=light', w: 390, h: 844, mobile: true },
  { name: 'discussion-mobile-dark', file: 'discussion.html', q: '&theme=dark', w: 390, h: 844, mobile: true },
  { name: 'shell-desktop-light', file: 'shell.html', q: '&theme=light', w: 1440, h: 900 },
  { name: 'components-light', file: 'components.html', q: '&theme=light', w: 1440, h: 900, full: true },
  { name: 'components-dark', file: 'components.html', q: '&theme=dark&tech=1', w: 1440, h: 900, full: true },
  { name: 'logo-sheet', file: 'logo/logos.html', q: '', w: 1440, h: 900, full: true },
];

const only = process.argv.slice(2);
const browser = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium' });
let problems = 0;
for (const s of shots) {
  if (only.length && !only.includes(s.name)) continue;
  const ctx = await browser.newContext({ viewport: { width: s.w, height: s.h }, deviceScaleFactor: 2, isMobile: !!s.mobile, hasTouch: !!s.mobile });
  const page = await ctx.newPage();
  page.on('request', (r) => {
    const u = r.url();
    if (!(u.startsWith(base) || u.startsWith('data:'))) { console.error(s.name, 'requête hors du dossier :', u); problems++; }
  });
  page.on('pageerror', (e) => { console.error(s.name, 'erreur JS :', e.message); problems++; });
  page.on('console', (m) => { if (m.type() === 'error') { console.error(s.name, 'console :', m.text()); problems++; } });
  await page.goto(url(s.file, s.q));
  await page.evaluate(() => document.fonts.ready);
  await page.evaluate((top) => {
    const t = document.getElementById('thread'); if (!t) return;
    t.scrollTop = top ? 0 : t.scrollHeight;
  }, !!s.top);
  await page.waitForTimeout(200);
  const over = await page.evaluate(() => {
    const W = document.documentElement.clientWidth, bad = [];
    for (const el of document.querySelectorAll('body *')) {
      if (el.closest('svg[aria-hidden="true"][style*="width:0"]')) continue;
      const r = el.getBoundingClientRect();
      if (r.width && r.right > W + 0.5 && getComputedStyle(el).position !== 'fixed') {
        // ignorer ce qui est rogné par un ancêtre qui défile ou masque
        let p = el.parentElement, clipped = false;
        while (p && p !== document.body) { const o = getComputedStyle(p).overflowX; if (o !== 'visible' && p.getBoundingClientRect().right <= W + 0.5) { clipped = true; break; } p = p.parentElement; }
        if (!clipped) bad.push((el.className && el.className.baseVal === undefined ? el.className : el.tagName) + '');
      }
    }
    return { scroll: document.documentElement.scrollWidth > W, bad: [...new Set(bad)].slice(0, 8) };
  });
  if (over.scroll || over.bad.length) { console.error(s.name, 'débordement horizontal :', JSON.stringify(over)); problems++; }
  await page.screenshot({ path: path.join(dir, 'shots', s.name + '.png'), fullPage: !!s.full });
  console.log('ok', s.name);
  await ctx.close();
}
// Icônes PNG (manifeste PWA, apple-touch-icon, favicon de repli) rendues depuis les SVG de logo/
if (!only.length || only.includes('logo-png')) {
  for (const [svg, out, px] of [['talixio-icon-512.svg', 'talixio-icon-512.png', 512], ['talixio-icon-512.svg', 'talixio-icon-192.png', 192],
    ['talixio-icon-maskable-512.svg', 'talixio-icon-maskable-512.png', 512], ['favicon-32.svg', 'favicon-32.png', 32], ['favicon-16.svg', 'favicon-16.png', 16]]) {
    const ctx = await browser.newContext({ viewport: { width: px, height: px }, deviceScaleFactor: 1 });
    const page = await ctx.newPage();
    const src = readFileSync(path.join(dir, 'logo', svg), 'utf8').replace(/width="[\d.]+" height="[\d.]+"/, `width="${px}" height="${px}"`);
    await page.setContent(`<style>html,body{margin:0;background:transparent}svg{display:block}</style>${src}`);
    await page.screenshot({ path: path.join(dir, 'logo', out), omitBackground: true });
    await ctx.close();
  }
  console.log('ok logo-png');
}
await browser.close();
if (problems) { console.error(problems + ' problème(s)'); process.exit(1); }
