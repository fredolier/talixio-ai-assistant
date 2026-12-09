// Captures de la direction A « Sobre ».
// Usage : node docs/design/redesign/proposals/a-sobre/shots.mjs [nom…]
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const require = createRequire(import.meta.url);
const { chromium } = require('/opt/node-tools/node_modules/playwright');
const dir = path.dirname(fileURLToPath(import.meta.url));
const url = (f, q = '') => 'file://' + path.join(dir, f) + '?shot=1' + q;

const shots = [
  { name: 'desktop-light', file: 'index.html', q: '&theme=light', w: 1440, h: 900 },
  { name: 'desktop-light-top', file: 'index.html', q: '&theme=light', w: 1440, h: 900, top: true },
  { name: 'desktop-dark', file: 'index.html', q: '&theme=dark', w: 1440, h: 900 },
  { name: 'mobile-light', file: 'index.html', q: '&theme=light', w: 390, h: 844, mobile: true },
  { name: 'mobile-dark', file: 'index.html', q: '&theme=dark', w: 390, h: 844, mobile: true },
  { name: 'tablet-light', file: 'index.html', q: '&theme=light', w: 1024, h: 768 },
  { name: 'palette', file: 'palette.html', q: '&theme=light', w: 1440, h: 900 },
  { name: 'palette-mobile', file: 'palette.html', q: '&theme=light', w: 390, h: 844, mobile: true },
  { name: 'logos', file: 'logos.html', q: '', w: 1440, h: 900, full: true },
];

const only = process.argv.slice(2);
const browser = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium' });
const external = [];
for (const s of shots) {
  if (only.length && !only.includes(s.name)) continue;
  const ctx = await browser.newContext({
    viewport: { width: s.w, height: s.h }, deviceScaleFactor: 2,
    isMobile: !!s.mobile, hasTouch: !!s.mobile,
  });
  const page = await ctx.newPage();
  page.on('request', (r) => { if (!r.url().startsWith('file:') && !r.url().startsWith('data:')) external.push(r.url()); });
  page.on('pageerror', (e) => console.error(s.name, 'JS error:', e.message));
  await page.goto(url(s.file, s.q));
  await page.evaluate(() => document.fonts.ready);
  // Animations figées pour des captures stables
  await page.addStyleTag({ content: '*{animation-play-state:paused!important;caret-color:transparent}' });
  await page.evaluate(([top, mobile]) => {
    const t = document.getElementById('thread'); if (!t) return;
    if (top) { t.scrollTop = 0; return; }
    t.scrollTop = t.scrollHeight;
    // Bureau : caler la carte de validation en haut du fil si elle est coupée
    const a = document.querySelector('.approval');
    if (!mobile && a) { const d = a.getBoundingClientRect().top - t.getBoundingClientRect().top - 12; if (d < 0) t.scrollTop += d; }
  }, [!!s.top, !!s.mobile]);
  await page.waitForTimeout(150);
  // Contrôle : rien ne déborde horizontalement
  const over = await page.evaluate(() => {
    const W = document.documentElement.clientWidth, bad = [];
    for (const el of document.querySelectorAll('body *')) {
      const r = el.getBoundingClientRect();
      if (r.width && (r.right > W + 0.5) && getComputedStyle(el).position !== 'fixed') bad.push(el.className || el.tagName);
    }
    return { scroll: document.documentElement.scrollWidth > W, bad: bad.slice(0, 8) };
  });
  if (over.scroll || over.bad.length) console.warn(s.name, 'débordement :', JSON.stringify(over));
  await page.screenshot({ path: path.join(dir, 'shots', s.name + '.png'), fullPage: !!s.full });
  console.log('ok', s.name);
  await ctx.close();
}
await browser.close();
if (external.length) { console.error('Requêtes externes :', external); process.exit(1); }
