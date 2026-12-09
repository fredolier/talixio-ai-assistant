// Générateur de icons.js. Usage : node build-icons.mjs <lucide-static>/icon-nodes.json icons.js
// (ajouter le nom à la liste ci-dessous, relancer ; ne jamais éditer icons.js à la main).
import { readFileSync, writeFileSync } from 'node:fs';
const nodes = JSON.parse(readFileSync(process.argv[2], 'utf8'));
const names = `inbox square-check-big folder folder-open folder-search users user user-plus mail mail-open workflow activity gauge brain shield shield-check chart-column settings plug calendar calendar-days kanban list list-checks search plus funnel ellipsis ellipsis-vertical x chevron-down chevron-up chevron-left chevron-right chevrons-up-down check message-square message-square-plus repeat sliders-horizontal book-open paperclip mic arrow-up arrow-right arrow-left square panel-right panel-left copy refresh-cw zap file file-text file-spreadsheet image clock globe menu sun moon monitor smartphone sparkles archive lock pencil square-pen log-out hand loader-circle circle-check-big circle-exclamation-point circle-x circle-dashed circle-question-mark info triangle-exclamation-point rotate-ccw-clock bell trash download upload external-link eye eye-off star tag link at-sign house layers bot command corner-down-left undo-2 send play pause keyboard languages database key-round list-todo layout-grid grip-vertical move-right hourglass circle-pause wifi-off`.split(/\s+/);
const missing = names.filter(n => !nodes[n]);
if (missing.length) { console.error('absent:', missing); process.exit(1); }
const attr = a => Object.entries(a).filter(([k]) => k !== 'key').map(([k, v]) => `${k}="${v}"`).join(' ');
const body = n => nodes[n].map(([tag, a]) => `<${tag} ${attr(a)}/>`).join('');
let js = `/* Talixio — socle — sous-ensemble d'icônes Lucide (lucide-static 1.88.0, licence ISC : LICENSE-lucide.txt).
 * ${names.length} icônes + 3 symboles de logo, injectés en sprite au début de <body>. Aucune requête.
 * Usage : <svg class="i" aria-hidden="true"><use href="#i-inbox"/></svg>   (logo : <use href="#logo-mark"/>)
 * Tailles : .i 16 px, .i-sm 14 px, .i-lg 20 px (ui.css). Trait 2, extrémités rondes, couleur = currentColor.
 * Pour ajouter une icône : reprendre le nœud de lucide-static/icon-nodes.json sous le même nom (pas de tracé maison).
 * Alias de lecture : check-square = square-check-big, more = ellipsis, bar-chart = chart-column, filter = funnel, circle-alert = circle-exclamation-point,
 * circle-help = circle-question-mark, triangle-alert = triangle-exclamation-point, history = rotate-ccw-clock, trash-2 = trash
 * (noms d’avant Lucide 1.x). */
(function () {
  var P = {
${names.map(n => `    "${n}": '${body(n)}'`).join(',\n')}
  };
  var A = { "check-square": "square-check-big", "more": "ellipsis", "bar-chart": "chart-column", "settings-2": "sliders-horizontal", "filter": "funnel", "circle-alert": "circle-exclamation-point", "circle-help": "circle-question-mark", "triangle-alert": "triangle-exclamation-point", "history": "rotate-ccw-clock", "trash-2": "trash" };
  for (var a in A) P[a] = P[A[a]];
  var s = '<svg xmlns="http://www.w3.org/2000/svg" style="position:absolute;width:0;height:0;overflow:hidden" aria-hidden="true" focusable="false">';
  for (var k in P) {
    s += '<symbol id="i-' + k + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + P[k] + '</symbol>';
  }
  /* Logo « T. » : carré (--logo-tile), T (--logo-glyph), point (--logo-dot). Dessin 512 de logo/talixio-icon-512.svg. */
  var T = 'M155 133H347a28 28 0 0 1 0 56H279V345a28 28 0 0 1-56 0V189H155a28 28 0 0 1 0-56Z';
  s += '<symbol id="logo-mark" viewBox="0 0 512 512"><rect width="512" height="512" rx="116" style="fill:var(--logo-tile,#0f766e)"/>' +
       '<rect x="8" y="8" width="496" height="496" rx="108" fill="none" stroke-width="16" style="stroke:var(--logo-ring,transparent)"/>' +
       '<path d="' + T + '" style="fill:var(--logo-glyph,#fff)"/><circle cx="351" cy="345" r="34" style="fill:var(--logo-dot,#99f6e4)"/></symbol>';
  /* Versions dessinées pour les petites tailles (pixels entiers) */
  s += '<symbol id="logo-mark-32" viewBox="0 0 32 32"><rect width="32" height="32" rx="7" style="fill:var(--logo-tile,#0f766e)"/>' +
       '<path d="M9 8h12a2 2 0 0 1 0 4h-4v10a2 2 0 0 1-4 0V12H9a2 2 0 0 1 0-4Z" style="fill:var(--logo-glyph,#fff)"/><circle cx="22" cy="22" r="2.5" style="fill:var(--logo-dot,#99f6e4)"/></symbol>';
  s += '<symbol id="logo-mark-16" viewBox="0 0 16 16"><rect width="16" height="16" rx="3.5" style="fill:var(--logo-tile,#0f766e)"/>' +
       '<path d="M3 3.5h8v2H8v7H6v-7H3Z" style="fill:var(--logo-glyph,#fff)"/><rect x="10" y="10.5" width="2" height="2" style="fill:var(--logo-dot,#99f6e4)"/></symbol>';
  s += '</svg>';
  document.body.insertAdjacentHTML('afterbegin', s);
})();
`;
writeFileSync(process.argv[3], js);
console.log(names.length, 'icons', js.length, 'bytes');
