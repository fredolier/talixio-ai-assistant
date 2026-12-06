// Burndown de la refonte : lit plan.json (tâches, estimations en jours, dates de fin réelles) et écrit burndown.svg.
// node docs/design/redesign/burndown.mjs   (à relancer à chaque tâche terminée)
import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const plan = JSON.parse(readFileSync(join(here, 'plan.json'), 'utf8'));
const tasks = plan.phases.flatMap(p => p.tasks);
const total = tasks.reduce((s, t) => s + t.days, 0);
const holidays = new Set(plan.holidays || []);

// working days from the start, as many as the total estimate (1 estimated day = 1 working day)
const iso = d => d.toISOString().slice(0, 10);
const days = [];
for (let d = new Date(plan.start + 'T12:00:00Z'); days.length <= Math.ceil(total); d.setUTCDate(d.getUTCDate() + 1)) {
  const wd = d.getUTCDay();
  if (wd !== 0 && wd !== 6 && !holidays.has(iso(d))) days.push(iso(d));
}
const end = days[days.length - 1];
const ideal = days.map((d, i) => [d, Math.max(0, total - i * (total / (days.length - 1)))]);
// actual: remaining after each working day up to today
const today = plan.today;
const left = d => total - tasks.filter(t => t.done && t.done <= d).reduce((s, t) => s + t.days, 0);
const actual = [[days[0], left(days[0])], ...days.slice(1).filter(d => d <= today).map(d => [d, left(d)])];

const W = 880, H = 420, m = { l: 56, r: 150, t: 84, b: 56 };
const x = i => m.l + i * (W - m.l - m.r) / (days.length - 1);
const y = v => m.t + (1 - v / total) * (H - m.t - m.b);
const idx = d => days.indexOf(d);
const path = pts => pts.map(([d, v], i) => `${i ? 'L' : 'M'}${x(idx(d)).toFixed(1)},${y(v).toFixed(1)}`).join('');
const fr = d => new Date(d + 'T12:00:00Z').toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' });

let g = '';
for (let v = 0; v <= total; v += 10) g += `<line x1="${m.l}" x2="${W - m.r}" y1="${y(v)}" y2="${y(v)}" stroke="#e7e7e7"/><text x="${m.l - 8}" y="${y(v) + 4}" text-anchor="end" fill="#666">${v}</text>`;
const ticks = days.filter((d, i) => (i % 5 === 0 && i < days.length - 3) || d === end);
for (const d of ticks) g += `<text x="${x(idx(d))}" y="${H - m.b + 20}" text-anchor="middle" fill="#666">${fr(d)}</text>`;
// phase gates (owner review)
for (const p of plan.phases) if (p.gate) { const i = idx(p.gate); if (i >= 0) g += `<line x1="${x(i)}" x2="${x(i)}" y1="${m.t}" y2="${H - m.b}" stroke="#bbb" stroke-dasharray="3 3"/><text x="${x(i) + 4}" y="${H - m.b - 8}" fill="#666">${p.gateLabel}</text>`; }
const last = actual[actual.length - 1];
const dots = actual.map(([d, v]) => `<circle cx="${x(idx(d))}" cy="${y(v)}" r="4" fill="#f47230" stroke="#fff" stroke-width="2"><title>${fr(d)} : ${v.toFixed(2)} j restants</title></circle>`).join('');
const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${W} ${H}" font-family="Inter, system-ui, sans-serif" font-size="12" role="img" aria-label="Burndown de la refonte : ${total} jours estimés, fin prévue le ${fr(end)}">
<rect width="${W}" height="${H}" fill="#fff"/>
<text x="${m.l}" y="24" font-size="15" font-weight="600" fill="#191919">Refonte de l'interface : jours de travail restants</text>
<text x="${m.l}" y="42" fill="#666">${total} j estimés · début ${fr(days[0])} · fin prévue ${fr(end)} · mis à jour le ${fr(today)}</text>
${g}
<line x1="${m.l}" x2="${W - m.r}" y1="${y(0)}" y2="${y(0)}" stroke="#999"/>
<path d="${path(ideal)}" fill="none" stroke="#257de0" stroke-width="2" stroke-dasharray="6 4"/>
<path d="${path(actual)}" fill="none" stroke="#f47230" stroke-width="2"/>${dots}
<text x="${W - m.r + 8}" y="${y(0) + 4}" fill="#191919">Prévu (fin ${fr(end)})</text>
<text x="${x(idx(last[0])) + 10}" y="${y(last[1]) + 18}" fill="#191919">Réel : ${+last[1].toFixed(2)} j restants</text>
<g transform="translate(${W - m.r + 8},${m.t + 40})"><line x2="20" stroke="#257de0" stroke-width="2" stroke-dasharray="6 4"/><text x="26" y="4" fill="#191919">Prévu</text>
<line y1="20" y2="20" x2="20" stroke="#f47230" stroke-width="2"/><text x="26" y="24" fill="#191919">Réel</text></g>
</svg>`;
writeFileSync(join(here, 'burndown.svg'), svg);
console.log(`total ${total} j, fin prévue ${end}, restant ${last[1]} j au ${today}`);
