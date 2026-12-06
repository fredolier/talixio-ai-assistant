// Captures des maquettes « Automatiser ». Usage : node shots.mjs [filtre…]  puis  python3 reduce.py
// Échoue (code 1) sur toute requête hors du dossier maquettes/, toute erreur JS ou console, tout débordement horizontal.
// Bureau 1440 et tablette 900 en ×1, téléphone 390 en ×2 (réduits ensuite par reduce.py).
import { createRequire } from 'node:module';
import { fileURLToPath, pathToFileURL } from 'node:url';
import path from 'node:path';

const require = createRequire(import.meta.url);
const { chromium } = require('/opt/node-tools/node_modules/playwright');
const dir = path.dirname(fileURLToPath(import.meta.url));
const allowed = pathToFileURL(path.resolve(dir, '../..') + path.sep).href; // maquettes/
const base = pathToFileURL(dir + path.sep).href;

const D = { w: 1440, h: 900 }, T = { w: 900, h: 1100 }, M = { w: 390, h: 844, mobile: true };
const S = [];
const add = (name, file, q, vp, extra = {}) => S.push({ name, file, q, ...vp, ...extra });
for (const th of ['light', 'dark']) {
  add(`automatisations-desktop-${th}`, 'automatisations.html', `theme=${th}`, D);
  add(`automatisations-mobile-${th}`, 'automatisations.html', `theme=${th}`, M);
  add(`travaux-desktop-${th}`, 'travaux.html', `theme=${th}`, D);
  add(`travaux-mobile-${th}`, 'travaux.html', `theme=${th}`, M);
  add(`pilotage-agents-desktop-${th}`, 'pilotage.html', `theme=${th}&tab=agents`, D);
  add(`pilotage-agent-mobile-${th}`, 'pilotage.html', `theme=${th}&tab=agents&agent=open`, M);
  add(`plus-mobile-${th}`, 'plus.html', `theme=${th}`, M);
}
add('automatisations-verifications-desktop-light', 'automatisations.html', 'theme=light&tab=checks', D);
add('automatisations-vide-desktop-light', 'automatisations.html', 'theme=light&state=empty', D);
add('automatisations-chargement-desktop-light', 'automatisations.html', 'theme=light&state=loading', D);
add('automatisations-tablet-light', 'automatisations.html', 'theme=light', T);
add('travaux-vide-desktop-light', 'travaux.html', 'theme=light&state=empty', D);
add('travaux-tablet-dark', 'travaux.html', 'theme=dark&inspector=open', T);
add('travaux-chargement-mobile-light', 'travaux.html', 'theme=light&state=loading', M);
add('pilotage-agents-tablet-light', 'pilotage.html', 'theme=light&tab=agents', T);
add('pilotage-agents-vide-desktop-light', 'pilotage.html', 'theme=light&tab=agents&state=empty', D);
add('pilotage-agents-mobile-light', 'pilotage.html', 'theme=light&tab=agents', M);
add('pilotage-chantiers-desktop-light', 'pilotage.html', 'theme=light&tab=chantiers', D, { full: true });
add('pilotage-chantiers-mobile-dark', 'pilotage.html', 'theme=dark&tab=chantiers', M);
add('pilotage-roles-desktop-light', 'pilotage.html', 'theme=light&tab=roles', D);
add('pilotage-roles-desktop-dark', 'pilotage.html', 'theme=dark&tab=roles', D);
add('pilotage-roles-tablet-light', 'pilotage.html', 'theme=light&tab=roles', T);
add('pilotage-base-desktop-light', 'pilotage.html', 'theme=light&tab=kb', D);
add('pilotage-chargement-desktop-dark', 'pilotage.html', 'theme=dark&tab=agents&state=loading', D);

const only = process.argv.slice(2);
const browser = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium' });
let problems = 0;
for (const s of S) {
  if (only.length && !only.some((o) => s.name.includes(o))) continue;
  const ctx = await browser.newContext({ viewport: { width: s.w, height: s.h }, deviceScaleFactor: s.mobile ? 2 : 1, isMobile: !!s.mobile, hasTouch: !!s.mobile });
  const page = await ctx.newPage();
  page.on('request', (r) => { const u = r.url(); if (!(u.startsWith(allowed) || u.startsWith('data:'))) { console.error(s.name, 'requête hors du dossier :', u); problems++; } });
  page.on('pageerror', (e) => { console.error(s.name, 'erreur JS :', e.message); problems++; });
  page.on('console', (m) => { if (m.type() === 'error') { console.error(s.name, 'console :', m.text()); problems++; } });
  await page.goto(base + s.file + '?shot=1&' + s.q);
  await page.evaluate(() => document.fonts.ready);
  await page.waitForTimeout(150);
  const over = await page.evaluate(() => {
    const W = document.documentElement.clientWidth, bad = [];
    for (const el of document.querySelectorAll('body *')) {
      const r = el.getBoundingClientRect();
      if (!r.width || r.right <= W + 0.5 || getComputedStyle(el).position === 'fixed') continue;
      let p = el.parentElement, clipped = false;
      while (p && p !== document.body) { const o = getComputedStyle(p).overflowX; if (o !== 'visible' && p.getBoundingClientRect().right <= W + 0.5) { clipped = true; break; } p = p.parentElement; }
      if (!clipped) bad.push(el.tagName + '.' + (typeof el.className === 'string' ? el.className : ''));
    }
    return { scroll: document.documentElement.scrollWidth > W, bad: [...new Set(bad)].slice(0, 8) };
  });
  if (over.scroll || over.bad.length) { console.error(s.name, 'débordement horizontal :', JSON.stringify(over)); problems++; }
  if (s.full) {
    // pleine page : on déroule le contenu de .page (la coquille est en 100dvh)
    const hgt = await page.evaluate(() => { const p = document.querySelector('.page'); return p ? p.scrollHeight - p.clientHeight : 0; });
    if (hgt > 0) await page.setViewportSize({ width: s.w, height: s.h + hgt });
  }
  await page.screenshot({ path: path.join(dir, 'shots', s.name + '.png') });
  console.log('ok', s.name);
  await ctx.close();
}
await browser.close();
if (problems) { console.error(problems + ' problème(s)'); process.exit(1); }
