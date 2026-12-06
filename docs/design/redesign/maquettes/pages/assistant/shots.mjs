// Captures de l'espace Assistant. Usage : node docs/design/redesign/maquettes/pages/assistant/shots.mjs [nom…]
// Calqué sur socle/shots.mjs. Échoue (code 1) sur toute requête hors du dossier des maquettes, toute erreur JS ou de
// console, ou tout débordement horizontal. Les PNG sont ensuite réduits (palette 128 couleurs, Pillow) pour que ce
// dossier reste sous 2 Mo ; sans Pillow, la réduction est sautée et signalée.
import { createRequire } from 'node:module';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { execFileSync } from 'node:child_process';
import { mkdirSync } from 'node:fs';
import path from 'node:path';

const require = createRequire(import.meta.url);
const { chromium } = require('/opt/node-tools/node_modules/playwright');
const dir = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(dir, '../..'); // maquettes/ : le socle est autorisé, rien d'autre
const base = pathToFileURL(root + path.sep).href;
const out = path.join(dir, 'shots');
mkdirSync(out, { recursive: true });
const url = (f, q = '', h = '') => base + 'pages/assistant/' + f + '?shot=1' + q + (h ? '#' + h : '');

const D = { w: 1440, h: 900 }, T = { w: 900, h: 1100 }, M = { w: 390, h: 844, mobile: true };
const shots = [
  // Réglages
  { name: 'reglages-desktop-light', file: 'reglages.html', q: '&theme=light', at: 'essentiel', ...D },
  { name: 'reglages-desktop-dark', file: 'reglages.html', q: '&theme=dark', at: 'modele', ...D },
  { name: 'reglages-erreur-desktop-light', file: 'reglages.html', q: '&theme=light&state=error', at: 'modele/key', ...D },
  { name: 'reglages-recherche-desktop-dark', file: 'reglages.html', q: '&theme=dark&q=budget', ...D },
  { name: 'reglages-tablet-light', file: 'reglages.html', q: '&theme=light&state=dirty', at: 'canaux', ...T },
  { name: 'reglages-mobile-liste-light', file: 'reglages.html', q: '&theme=light&m=list', ...M },
  { name: 'reglages-mobile-detail-dark', file: 'reglages.html', q: '&theme=dark&state=dirty', at: 'essentiel/remind', ...M },
  { name: 'reglages-mobile-recherche-light', file: 'reglages.html', q: '&theme=light&q=zzz', ...M },
  // Mémoire
  { name: 'memoire-desktop-light', file: 'memoire.html', q: '&theme=light', at: 'caractere', ...D },
  { name: 'memoire-vide-desktop-dark', file: 'memoire.html', q: '&theme=dark&state=empty', at: 'caractere', ...D },
  { name: 'memoire-tablet-dark', file: 'memoire.html', q: '&theme=dark', at: 'recherche', ...T },
  { name: 'memoire-mobile-light', file: 'memoire.html', q: '&theme=light', at: 'fichiers', ...M },
  // Confidentialité
  { name: 'confidentialite-desktop-light', file: 'confidentialite.html', q: '&theme=light&tech=1', at: 'masquees', ...D },
  { name: 'confidentialite-desktop-dark', file: 'confidentialite.html', q: '&theme=dark', at: 'niveau', ...D },
  { name: 'confidentialite-tablet-light', file: 'confidentialite.html', q: '&theme=light', at: 'flux', ...T },
  { name: 'confidentialite-mobile-dark', file: 'confidentialite.html', q: '&theme=dark', at: 'securite', ...M },
  // Utilisation
  { name: 'utilisation-desktop-light', file: 'utilisation.html', q: '&theme=light&tip=12', at: 'depenses', ...D },
  { name: 'utilisation-desktop-dark', file: 'utilisation.html', q: '&theme=dark&tip=27', at: 'depenses', ...D },
  { name: 'utilisation-vide-desktop-light', file: 'utilisation.html', q: '&theme=light&state=empty', at: 'depenses', ...D },
  { name: 'utilisation-tablet-dark', file: 'utilisation.html', q: '&theme=dark', at: 'budget', ...T },
  { name: 'utilisation-mobile-light', file: 'utilisation.html', q: '&theme=light&tip=29', at: 'depenses', ...M },
  { name: 'utilisation-mobile-dark', file: 'utilisation.html', q: '&theme=dark', at: 'problemes', ...M },
  { name: 'utilisation-outils-mobile-light', file: 'utilisation.html', q: '&theme=light&tech=1', at: 'outils', ...M },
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
    if (!(u.startsWith(base) || u.startsWith('data:'))) { console.error(s.name, 'requête hors du dossier :', u); problems++; }
  });
  page.on('pageerror', (e) => { console.error(s.name, 'erreur JS :', e.message); problems++; });
  page.on('console', (m) => { if (m.type() === 'error') { console.error(s.name, 'console :', m.text()); problems++; } });
  await page.goto(url(s.file, s.q, s.at));
  await page.evaluate(() => document.fonts.ready);
  await page.waitForTimeout(250);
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
  await page.screenshot({ path: path.join(out, s.name + '.png') });
  console.log('ok', s.name);
  await ctx.close();
}
await browser.close();

// Réduction : palette 128 couleurs (le rendu UI n'a presque que des aplats), puis contrôle de la taille du dossier.
const py = `
import os, sys
from PIL import Image
d = sys.argv[1]; names = set(sys.argv[2:])
for n in sorted(os.listdir(os.path.join(d, 'shots'))):
    if not n.endswith('.png') or (names and n[:-4] not in names): continue
    p = os.path.join(d, 'shots', n)
    im = Image.open(p)
    if im.mode != 'P':
        im.convert('RGB').quantize(colors=128, method=Image.Quantize.FASTOCTREE, dither=Image.Dither.NONE).save(p, optimize=True)
total = sum(os.path.getsize(os.path.join(r, f)) for r, _, fs in os.walk(d) for f in fs)
print('dossier assistant : %.2f Mo' % (total / 1048576))
sys.exit(0 if total < 2 * 1048576 else 1)
`;
try {
  console.log(execFileSync('python3', ['-I', '-c', py, dir, ...only], { encoding: 'utf8' }).trim());
} catch (e) {
  if (e.status === 1) { console.error('dossier au-delà de 2 Mo :', (e.stdout || '').trim()); problems++; }
  else console.error('réduction sautée (Pillow absent ?) :', (e.stderr || e.message).trim().split('\n').pop());
}
if (problems) { console.error(problems + ' problème(s)'); process.exit(1); }
