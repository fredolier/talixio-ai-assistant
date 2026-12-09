// Contrastes du socle, calculés depuis tokens.css (formule WCAG 2.x de la luminance relative).
// Usage : node docs/design/redesign/maquettes/socle/contrast.mjs [--md]
//   sans option : liste lisible ; --md : tableau Markdown (celui du README). Code de sortie 1 si une paire échoue
//   ou si le bloc « prefers-color-scheme: dark » diverge du bloc .dark.
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const dir = path.dirname(fileURLToPath(import.meta.url));
const css = readFileSync(path.join(dir, 'tokens.css'), 'utf8').replace(/\/\*[\s\S]*?\*\//g, '');

function block(startRe) {
  const m = css.match(startRe);
  if (!m) throw new Error('bloc introuvable : ' + startRe);
  let i = css.indexOf('{', m.index) + 1, depth = 1, j = i;
  while (depth) { if (css[j] === '{') depth++; else if (css[j] === '}') depth--; j++; }
  const out = {};
  for (const d of css.slice(i, j - 1).matchAll(/(--[\w-]+)\s*:\s*([^;]+);/g)) out[d[1]] = d[2].trim();
  return out;
}
const light = block(/:root,\s*\.light,\s*\[data-theme="light"\]\s*\{/);
const dark = { ...light, ...block(/\n\.dark,\s*\[data-theme="dark"\]\s*\{/) };
const sys = block(/:root:not\(\.light\)/);

function resolve(t, name, seen = 0) {
  let v = t[name];
  if (v === undefined) throw new Error('token absent : ' + name);
  const m = v.match(/^var\((--[\w-]+)\)$/);
  return m ? resolve(t, m[1], seen + 1) : v;
}
const lum = (hex) => {
  const h = hex.replace('#', '');
  const c = [0, 2, 4].map((i) => parseInt(h.slice(i, i + 2), 16) / 255)
    .map((v) => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4));
  return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
};
const ratio = (a, b) => { const x = lum(a), y = lum(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); };

// [premier plan, fond, seuil, usage]
const T = 4.5, NT = 3;
const pairs = [
  ['--foreground', '--background', T, 'texte'],
  ['--foreground', '--muted', T, 'texte sur bulle utilisateur'],
  ['--card-foreground', '--card', T, 'texte de carte'],
  ['--popover-foreground', '--popover', T, 'texte de menu / dialogue'],
  ['--muted-foreground', '--background', T, 'texte secondaire'],
  ['--muted-foreground', '--card', T, 'texte secondaire sur carte'],
  ['--muted-foreground', '--muted', T, 'texte secondaire sur --muted'],
  ['--muted-foreground', '--accent', T, 'texte secondaire sur survol'],
  ['--muted-foreground', '--popover', T, 'texte secondaire de menu'],
  ['--muted-foreground', '--sidebar', T, 'libellés de groupe'],
  ['--sidebar-foreground', '--sidebar', T, 'navigation'],
  ['--sidebar-accent-foreground', '--sidebar-accent', T, 'navigation survolée'],
  ['--accent-foreground', '--accent', T, 'élément actif'],
  ['--primary-foreground', '--primary', T, 'bouton primaire'],
  ['--primary-foreground', '--primary-hover', T, 'bouton primaire survolé'],
  ['--secondary-foreground', '--secondary', T, 'bouton secondaire plein'],
  ['--destructive-foreground', '--destructive', T, 'bouton destructif'],
  ['--destructive', '--background', T, 'texte destructif'],
  ['--brand', '--background', T, 'lien, « En cours »'],
  ['--brand', '--card', T, 'lien sur carte'],
  ['--foreground', '--brand-soft', T, 'texte surligné (modification)'],
  ['--status-running', '--status-running-bg', T, 'statut En cours'],
  ['--status-waiting', '--status-waiting-bg', T, 'statut À vous'],
  ['--status-done', '--status-done-bg', T, 'statut Terminé'],
  ['--status-failed', '--status-failed-bg', T, 'statut Échec'],
  ['--status-idle', '--status-idle-bg', T, 'statut En attente'],
  ['--status-waiting', '--card', T, 'statut À vous sur carte'],
  ['--status-done', '--card', T, 'statut Terminé sur carte'],
  ['--status-failed', '--card', T, 'statut Échec sur carte'],
  ['--status-failed', '--sidebar', T, 'statut Échec dans la colonne'],
  ['--status-waiting', '--sidebar', T, 'statut À vous dans la colonne'],
  ['#ffffff', '--ft-pdf', T, 'vignette PDF'],
  ['#ffffff', '--ft-doc', T, 'vignette DOC'],
  ['#ffffff', '--ft-xls', T, 'vignette XLS'],
  ['#ffffff', '--ft-md', T, 'vignette MD'],
  ['#ffffff', '--ft-img', T, 'vignette IMG'],
  ['--input', '--background', NT, 'contour de champ'],
  ['--input', '--input-bg', NT, 'contour de champ (fond du champ)'],
  ['--input', '--card', NT, 'contour de champ sur carte'],
  ['--input', '--muted', NT, 'contour de champ sur --muted'],
  ['--input', '--popover', NT, 'contour de champ dans un dialogue'],
  ['--input', '--sidebar', NT, 'contour de champ dans la barre'],
  ['--ring', '--background', NT, 'anneau de focus'],
  ['--ring', '--card', NT, 'anneau de focus sur carte'],
  ['--ring', '--sidebar', NT, 'anneau de focus dans la barre'],
  ['--primary', '--background', NT, 'limite du bouton primaire, case cochée, interrupteur'],
  ['--primary', '--card', NT, 'idem, sur carte'],
  ['--destructive', '--card', NT, 'limite du bouton destructif'],
  ['--logo-dot', '--logo-tile', NT, 'point du logo sur le carré'],
  ['--logo-glyph', '--logo-tile', NT, 'T du logo sur le carré'],
];

const hex = (t, n) => (n.startsWith('#') ? n : resolve(t, n));
let fail = 0;
const rows = [];
for (const [fg, bg, min, use] of pairs) {
  const r = [light, dark].map((t) => ratio(hex(t, fg), hex(t, bg)));
  const ok = r.map((x) => x >= min);
  if (!ok[0] || !ok[1]) fail++;
  rows.push({ fg, bg, min, use, r, ok, hl: [hex(light, fg), hex(light, bg)], hd: [hex(dark, fg), hex(dark, bg)] });
}

// Le bloc système doit reprendre le bloc .dark
const drift = Object.keys(sys).filter((k) => resolve(dark, k) !== sys[k] && !sys[k].startsWith('var('));
if (drift.length) { console.error('prefers-color-scheme diverge de .dark :', drift.join(', ')); fail++; }

const f = (x) => x.toFixed(2).replace('.', ',');
if (process.argv.includes('--md')) {
  console.log('| Premier plan / fond | Usage | Seuil | Clair | Sombre |');
  console.log('|---|---|---:|---:|---:|');
  for (const x of rows) {
    const c = (i) => `${x.ok[i] ? '' : '**ÉCHEC** '}${f(x.r[i])}`;
    console.log(`| \`${x.fg}\` / \`${x.bg}\` | ${x.use} | ${x.min === T ? '4,5' : '3'} | ${c(0)} | ${c(1)} |`);
  }
} else {
  for (const x of rows) {
    console.log(`${x.ok[0] && x.ok[1] ? 'ok ' : 'KO '} ${(x.fg + ' / ' + x.bg).padEnd(52)} clair ${f(x.r[0]).padStart(6)} (${x.hl.join(' ')})  sombre ${f(x.r[1]).padStart(6)} (${x.hd.join(' ')})  ≥ ${x.min}`);
  }
}
console.error(fail ? `${fail} échec(s)` : `toutes les paires passent (${rows.length} × 2 thèmes)`);
process.exit(fail ? 1 : 0);
