// Captures de la maquette « Cockpit ». Usage : node shots.mjs
// Playwright local, aucune requête externe (vérifiée : toute requête hors file:// fait échouer le script).
import { createRequire } from 'module';
import path from 'path';
import { fileURLToPath } from 'url';
const require = createRequire(import.meta.url);
const { chromium } = require('/opt/node-tools/node_modules/playwright');
const here = path.dirname(fileURLToPath(import.meta.url));
const url = (f, qs = '') => 'file://' + path.join(here, f) + qs;

const browser = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium' });
const external = [];
async function shot(name, file, qs, viewport, after) {
  const ctx = await browser.newContext({ viewport, deviceScaleFactor: 2, reducedMotion: 'reduce' });
  const page = await ctx.newPage();
  page.on('request', r => { if (!r.url().startsWith('file://') && !r.url().startsWith('data:')) external.push(r.url()); });
  page.on('pageerror', e => console.error('pageerror', name, e.message));
  await page.goto(url(file, qs));
  await page.evaluate(() => document.fonts.ready);
  if (after) await after(page);
  await page.waitForTimeout(150);
  // contrôle de débordement horizontal
  const over = await page.evaluate(() => {
    const W = document.documentElement.clientWidth, bad = [];
    document.querySelectorAll('body *').forEach(el => {
      const r = el.getBoundingClientRect();
      if (r.width && r.right > W + 0.5 && getComputedStyle(el).position !== 'fixed' && !el.closest('dialog:not([open])')) bad.push(el.tagName + '.' + el.className + ' ' + Math.round(r.right));
    });
    return { sw: document.documentElement.scrollWidth, W, bad: bad.slice(0, 8) };
  });
  if (over.sw > over.W || over.bad.length) console.warn('overflow', name, JSON.stringify(over));
  await page.screenshot({ path: path.join(here, 'shots', name + '.png') });
  await ctx.close();
  console.log('ok', name);
}
const bottom = p => p.evaluate(() => { const t = document.querySelector('.thread'); t.scrollTop = t.scrollHeight; });
await shot('desktop-dark', 'index.html', '?shot=1&theme=dark', { width: 1440, height: 900 }, bottom);
await shot('desktop-light', 'index.html', '?shot=1&theme=light', { width: 1440, height: 900 }); // haut du fil : carte d'outils + réponse
await shot('mobile-dark', 'index.html', '?shot=1&theme=dark', { width: 390, height: 844 },
  bottom);
await shot('palette', 'index.html', '?shot=1&theme=dark#palette', { width: 1440, height: 900 });
await shot('logos', 'logos.html', '', { width: 1440, height: 900 });
await browser.close();
if (external.length) { console.error('external requests:', external); process.exit(1); }
