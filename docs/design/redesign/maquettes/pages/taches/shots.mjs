// Captures de la maquette Tâches. Usage : node docs/design/redesign/maquettes/pages/taches/shots.mjs [nom…]
// Échoue (code 1) sur toute requête hors du dossier des maquettes, toute erreur JS ou tout débordement horizontal.
// Les PNG sont ensuite réduits par reduce.py (palette 128 couleurs) pour tenir le dossier sous 1 Mo.
import { createRequire } from 'node:module';
import { fileURLToPath, pathToFileURL } from 'node:url';
import path from 'node:path';

const require = createRequire(import.meta.url);
const { chromium } = require('/opt/node-tools/node_modules/playwright');
const dir = path.dirname(fileURLToPath(import.meta.url));
const root = pathToFileURL(path.resolve(dir, '../..') + path.sep).href; // maquettes/
const url = (q) => pathToFileURL(path.join(dir, 'taches.html')).href + '?shot=1' + q;

const D = { w: 1440, h: 900 }, T = { w: 900, h: 1100 }, M = { w: 390, h: 844, mobile: true };
const shots = [
  { name: 'desktop-today-light', q: '&mode=today&theme=light', ...D },
  { name: 'desktop-today-dark', q: '&mode=today&theme=dark', ...D },
  { name: 'desktop-board-light', q: '&mode=board&theme=light&inspector=closed', ...D },
  { name: 'desktop-board-dark', q: '&mode=board&theme=dark&inspector=closed', ...D },
  { name: 'desktop-list-light', q: '&mode=list&theme=light', ...D },
  { name: 'desktop-week-light', q: '&mode=week&theme=light&inspector=closed', ...D },
  { name: 'desktop-month-dark', q: '&mode=month&theme=dark&inspector=closed', ...D },
  { name: 'desktop-empty-light', q: '&mode=board&state=empty&theme=light&inspector=closed', ...D },
  { name: 'desktop-loading-light', q: '&mode=board&state=loading&theme=light&inspector=closed', ...D },
  { name: 'tablet-board-light', q: '&mode=board&theme=light&inspector=closed', ...T },
  { name: 'tablet-task-dark', q: '&mode=today&theme=dark&inspector=open', ...T },
  { name: 'mobile-today-light', q: '&mode=today&theme=light', ...M },
  { name: 'mobile-today-dark', q: '&mode=today&theme=dark', ...M },
  { name: 'mobile-board-light', q: '&mode=board&theme=light', ...M },
  { name: 'mobile-list-light', q: '&mode=list&theme=light', ...M },
  { name: 'mobile-task-dark', q: '&mode=today&theme=dark&inspector=open', ...M },
  { name: 'mobile-week-light', q: '&mode=week&theme=light', ...M },
  { name: 'mobile-month-dark', q: '&mode=month&theme=dark', ...M },
];

const only = process.argv.slice(2);
const browser = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium' });
let problems = 0;
for (const s of shots) {
  if (only.length && !only.includes(s.name)) continue;
  const ctx = await browser.newContext({ viewport: { width: s.w, height: s.h }, deviceScaleFactor: 1, isMobile: !!s.mobile, hasTouch: !!s.mobile });
  const page = await ctx.newPage();
  page.on('request', (r) => {
    const u = r.url();
    if (!(u.startsWith(root) || u.startsWith('data:'))) { console.error(s.name, 'requête hors du dossier :', u); problems++; }
  });
  page.on('pageerror', (e) => { console.error(s.name, 'erreur JS :', e.message); problems++; });
  page.on('console', (m) => { if (m.type() === 'error') { console.error(s.name, 'console :', m.text()); problems++; } });
  await page.goto(url(s.q));
  await page.evaluate(() => document.fonts.ready);
  await page.waitForTimeout(200);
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
