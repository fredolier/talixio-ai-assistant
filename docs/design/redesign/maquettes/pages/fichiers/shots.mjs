// Captures des pages Fichiers, Contacts, Apps. Usage : node shots.mjs [filtre…]   puis   python3 reduce.py
// Inspiré de ../../socle/shots.mjs. Échoue (code 1) sur toute requête hors du dossier maquettes/, toute erreur JS ou
// console, tout débordement horizontal. Bureau et tablette en ×1, mobile en ×2 (le dossier doit rester < 1,5 Mo).
import { createRequire } from 'node:module';
import { fileURLToPath, pathToFileURL } from 'node:url';
import path from 'node:path';
import { mkdirSync } from 'node:fs';

const require = createRequire(import.meta.url);
const { chromium } = require('/opt/node-tools/node_modules/playwright');
const dir = path.dirname(fileURLToPath(import.meta.url));
const root = pathToFileURL(path.resolve(dir, '../..') + path.sep).href; // maquettes/
const base = pathToFileURL(dir + path.sep).href;
mkdirSync(path.join(dir, 'shots'), { recursive: true });

const V = { desktop: [1440, 900], tablet: [900, 1024], mobile: [390, 844] };
const S = (page, vp, theme, state = '', extra = '') => ({
  name: [page, vp, theme, state].filter(Boolean).join('-') + (extra ? '-' + extra.replace(/^&?inspector=/, 'insp-') : ''),
  file: page + '.html', vp, q: `&theme=${theme}` + (state ? `&state=${state}` : '') + (extra ? '&' + extra.replace(/^&/, '') : ''),
});
const shots = [
  S('fichiers', 'desktop', 'light'),
  S('fichiers', 'desktop', 'dark', 'grid'),
  S('fichiers', 'desktop', 'light', 'select'),
  S('fichiers', 'desktop', 'light', 'search'),
  S('fichiers', 'desktop', 'light', 'new'),
  S('fichiers', 'desktop', 'dark', 'display'),
  S('fichiers', 'desktop', 'light', 'viewer'),
  S('fichiers', 'desktop', 'light', 'empty'),
  S('fichiers', 'desktop', 'dark', 'loading'),
  S('fichiers', 'tablet', 'light'),
  S('fichiers', 'tablet', 'dark', '', 'inspector=open'),
  S('fichiers', 'mobile', 'light'),
  S('fichiers', 'mobile', 'dark', '', 'inspector=open'),
  S('fichiers', 'mobile', 'light', 'select'),
  S('fichiers', 'mobile', 'dark', 'viewer'),
  S('contacts', 'desktop', 'light'),
  S('contacts', 'desktop', 'dark'),
  S('contacts', 'desktop', 'light', 'new'),
  S('contacts', 'desktop', 'light', 'search'),
  S('contacts', 'desktop', 'light', 'empty'),
  S('contacts', 'desktop', 'dark', 'loading'),
  S('contacts', 'tablet', 'light', '', 'inspector=open'),
  S('contacts', 'mobile', 'light'),
  S('contacts', 'mobile', 'dark', '', 'inspector=open'),
  S('contacts', 'mobile', 'light', 'new', 'inspector=open'),
  S('apps', 'desktop', 'light'),
  S('apps', 'desktop', 'dark'),
  S('apps', 'desktop', 'light', 'open'),
  S('apps', 'desktop', 'dark', 'open'),
  S('apps', 'desktop', 'light', 'pending'),
  S('apps', 'desktop', 'light', 'empty'),
  S('apps', 'tablet', 'dark', 'open'),
  S('apps', 'mobile', 'light'),
  S('apps', 'mobile', 'dark', 'open'),
  S('apps', 'mobile', 'light', 'empty'),
];

const only = process.argv.slice(2);
const browser = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium' });
let problems = 0;
for (const s of shots) {
  if (only.length && !only.some((o) => s.name.includes(o))) continue;
  const [w, h] = V[s.vp], mobile = s.vp === 'mobile';
  const ctx = await browser.newContext({ viewport: { width: w, height: h }, deviceScaleFactor: mobile ? 2 : 1, isMobile: mobile, hasTouch: mobile });
  const page = await ctx.newPage();
  page.on('request', (r) => {
    const u = r.url();
    if (!(u.startsWith(root) || u.startsWith('data:'))) { console.error(s.name, 'requête hors du dossier :', u); problems++; }
  });
  page.on('pageerror', (e) => { console.error(s.name, 'erreur JS :', e.message); problems++; });
  page.on('console', (m) => { if (m.type() === 'error') { console.error(s.name, 'console :', m.text()); problems++; } });
  await page.goto(base + s.file + '?shot=1' + s.q);
  await page.evaluate(() => document.fonts.ready);
  await page.waitForTimeout(150);
  const over = await page.evaluate(() => {
    const W = document.documentElement.clientWidth, bad = [];
    for (const el of document.querySelectorAll('body *')) {
      if (el.closest('svg[aria-hidden="true"][style*="width:0"]')) continue;
      const r = el.getBoundingClientRect();
      if (r.width && r.right > W + 0.5 && getComputedStyle(el).position !== 'fixed') {
        let p = el.parentElement, clipped = false;
        while (p && p !== document.body) { const o = getComputedStyle(p).overflowX; if (o !== 'visible' && p.getBoundingClientRect().right <= W + 0.5) { clipped = true; break; } p = p.parentElement; }
        if (!clipped) bad.push((el.className && el.className.baseVal === undefined ? el.className : el.tagName) + '');
      }
    }
    return { scroll: document.documentElement.scrollWidth > W, bad: [...new Set(bad)].slice(0, 8) };
  });
  if (over.scroll || over.bad.length) { console.error(s.name, 'débordement horizontal :', JSON.stringify(over)); problems++; }
  await page.screenshot({ path: path.join(dir, 'shots', s.name + '.png') });
  console.log('ok', s.name);
  await ctx.close();
}
await browser.close();
if (problems) { console.error(problems + ' problème(s)'); process.exit(1); }
