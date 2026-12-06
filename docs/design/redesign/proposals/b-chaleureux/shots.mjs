// Captures de la direction B. Usage : node shots.mjs
import { createRequire } from 'module';
import path from 'path';
import { fileURLToPath } from 'url';
const require = createRequire(import.meta.url);
const { chromium } = require('/opt/node-tools/node_modules/playwright');
const dir = path.dirname(fileURLToPath(import.meta.url));
const url = (f, qs = '') => 'file://' + path.join(dir, f) + (qs ? '?' + qs : '');
const only = process.argv[2];
const shots = [
  ['desktop-light', url('index.html', 'shot=1'), 1440, 900],
  ['desktop-dark', url('index.html', 'shot=1&theme=dark'), 1440, 900],
  ['desktop-light-tall', url('index.html', 'shot=1&scroll=top'), 1440, 1500],
  ['mobile-light', url('index.html', 'shot=1&view=mobile&state=idle&scroll=approval'), 390, 844],
  ['mobile-streaming', url('index.html', 'shot=1&view=mobile'), 390, 844],
  ['mobile-dark', url('index.html', 'shot=1&view=mobile&theme=dark'), 390, 844],
  ['tablet-light', url('index.html', 'shot=1'), 1024, 768],
  ['palette', url('index.html', 'shot=1&palette=1'), 1440, 900],
  ['palette-mobile', url('index.html', 'shot=1&palette=1&view=mobile'), 390, 844],
  ['logos', url('logo/logos.html'), 1440, 900],
];
const browser = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium' });
const external = [];
for (const [name, u, w, h] of shots) {
  if (only && name !== only) continue;
  const page = await browser.newPage({ viewport: { width: w, height: h }, deviceScaleFactor: 2 });
  page.on('request', (r) => { if (!r.url().startsWith('file:') && !r.url().startsWith('data:')) external.push(r.url()); });
  page.on('pageerror', (e) => console.error(name, e.message));
  await page.goto(u);
  await page.evaluate(() => document.fonts.ready);
  await page.addStyleTag({ content: '*,*::before,*::after{animation-play-state:paused!important;caret-color:transparent!important}' });
  await page.waitForTimeout(300);
  const overflow = await page.evaluate(() => {
    const vw = document.documentElement.clientWidth, bad = [];
    for (const el of document.querySelectorAll('body *')) {
      const r = el.getBoundingClientRect();
      if (r.width && r.right > vw + 0.5 && getComputedStyle(el).position !== 'fixed' && !el.closest('dialog:not([open])')) bad.push(el.className || el.tagName);
    }
    return bad.slice(0, 5);
  });
  if (overflow.length) console.warn(name, 'déborde :', overflow);
  await page.screenshot({ path: path.join(dir, 'shots', name + '.png') });
  console.log('ok', name);
  await page.close();
}
await browser.close();
if (external.length) { console.error('Requêtes externes !', external); process.exit(1); }
