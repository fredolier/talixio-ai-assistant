// Burndown de la refonte : lit plan.json, calcule avec model.js (le même calcul que la page en ligne)
// et écrit burndown.svg et suivi.md. Rien n'est saisi à la main.
// node docs/design/redesign/burndown.mjs   (à relancer à chaque tâche terminée, après avoir mis à jour clock.asOf)
import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';

const here = dirname(fileURLToPath(import.meta.url));
const { burndownModel } = createRequire(import.meta.url)('./model.js');
const plan = JSON.parse(readFileSync(join(here, 'plan.json'), 'utf8'));
const M = burndownModel(plan);
const { H, now } = M;
const n = v => (+v.toFixed(2)).toLocaleString('fr-FR');
const h = v => `${n(v)} h`;
const paris = (t, o) => new Date(t).toLocaleString('fr-FR', Object.assign({ timeZone: 'Europe/Paris' }, o));
const day = t => paris(t, { day: 'numeric', month: 'short' });
const when = t => `${day(t)} ${paris(t, { hour: '2-digit', minute: '2-digit' })}`;
const endDay = t => day(t - 1);
const signed = (v, unit) => `${v > 0 ? '+' : v < 0 ? '−' : ''}${n(Math.abs(v))}${unit}`;

// the three readings the chart must give in ten seconds
const lines = [
  `Effort : estimation à terminaison ${h(now.eac)} pour une référence de ${h(M.bac)} (hypothèse de départ validée), soit ${signed(M.overrun, ' h')} (${M.overrun > 0 ? 'dépassement' : M.overrun < 0 ? 'économie' : 'à l\'équilibre'}).`,
  `Délai : fin projetée le ${endDay(M.projEnd)}, fin prévue le ${endDay(M.plannedEnd)}, soit ${M.delayDays === 0 ? 'à l\'heure' : `${signed(M.delayDays, ' j')} calendaires ${M.delayDays > 0 ? 'de retard' : 'd\'avance'}`}.`,
  `Scénario : si les phases non mesurées suivent le ratio observé (${n(M.scenario.r)} h par point), estimation à terminaison ${h(M.scenario.eac)}, fin le ${endDay(M.scenario.end)}`,
  `Aujourd'hui : reste à faire ${h(now.rest)} pour ${h(now.prevu)} prévus, soit ${n(Math.abs(M.ahead))} h ${M.ahead >= 0 ? 'd\'avance' : 'de retard'} sur le plan.`
];
const caveats = M.ratios.map(r => r.observed ? `${r.phase} : ratio observé ${n(r.r)} h par point (${h(r.effort)} pour ${n(r.done)} points terminés)` : `${r.phase} : rien de terminé, ratio a priori ${n(r.r)} h par point ; sa projection est une hypothèse, première mesure après ${r.first}`);
if (M.pilotage > 0) caveats.push(`pilotage (suivi du burndown) : ${h(M.pilotage)} comptées dans le consommé, dans le ratio d'aucune phase`);
const doing = plan.phases.flatMap(p => p.tasks).filter(t => t.started && !t.doneAt).map(t => t.id);
if (doing.length) caveats.push(`règle 0/100 : ${doing.join(', ')} en cours compte dans l'effort mais pas dans le terminé, le ratio est pessimiste jusqu'à sa fin`);
caveats.push(M.rateObserved ? `rythme observé ${h(M.rate)} d'effort par jour travaillé` : `rythme a priori ${h(M.rate)} d'effort par jour travaillé (aucune journée complète mesurée)`);

// --- SVG ---------------------------------------------------------------------------------------------
const C = { plan: '#8a8f98', rest: '#2a78d6', cons: '#d97a2b', etc: '#14a38b', eac: '#7c5cc4', ink: '#191919', muted: '#666', grid: '#ececec' };
const W = 920, Hh = 620, m = { l: 52, r: 28, t: 96, b: 208 };
const x0 = M.t0, last = Math.max(M.plannedEnd, M.projEnd), x1 = last + (last - x0) * 0.04;
const yMax = Math.ceil(Math.max(M.bac, now.eac, ...M.real.map(r => r.eac)) * 1.08 / 10) * 10;
const x = t => m.l + (t - x0) / (x1 - x0) * (W - m.l - m.r);
const y = v => m.t + (1 - v / yMax) * (Hh - m.t - m.b);
const path = (pts, f) => pts.map((p, i) => `${i ? 'L' : 'M'}${x(p.t).toFixed(1)},${y(p[f]).toFixed(1)}`).join('');
const stroke = (d, c, dash = '', w = 2) => `<path d="${d}" fill="none" stroke="${c}" stroke-width="${w}"${dash ? ` stroke-dasharray="${dash}"` : ''} stroke-linejoin="round" stroke-linecap="round"/>`;
const midnight = t => { const d = new Date(t + H); return Date.UTC(d.getUTCFullYear(), d.getUTCMonth(), d.getUTCDate()) - H; };
let g = '';
for (let v = 0; v <= yMax; v += 10) g += `<line x1="${m.l}" x2="${W - m.r}" y1="${y(v)}" y2="${y(v)}" stroke="${C.grid}"/><text x="${m.l - 8}" y="${y(v) + 4}" text-anchor="end" fill="${C.muted}">${v}</text>`;
g += `<text x="${m.l - 8}" y="${m.t - 10}" text-anchor="end" fill="${C.muted}">h</text>`;
for (let d = midnight(x0) + 24 * H; d <= x1; d += 24 * H) {
  const wd = new Date(d + H).getUTCDay();
  g += `<line x1="${x(d)}" x2="${x(d)}" y1="${y(0)}" y2="${y(0) + (wd === 1 ? 6 : 3)}" stroke="#999"/>`;
  if (wd === 1) g += `<text x="${x(d)}" y="${y(0) + 19}" text-anchor="middle" fill="${C.muted}">lun. ${day(d + 12 * H)}</text>`;
}
if (new Date(midnight(x0) + 25 * H).getUTCDay() !== 1) g += `<text x="${x(x0)}" y="${y(0) + 19}" text-anchor="start" fill="${C.muted}">${day(x0)}</text>`;
// markers: today, gates, planned and projected end
const vmark = (t, label, row, c = C.muted) => { const right = x(t) > W - m.r - 200; return `<line x1="${x(t)}" x2="${x(t)}" y1="${m.t}" y2="${y(0)}" stroke="${c}" stroke-dasharray="1 3"/><text x="${x(t) + (right ? -4 : 4)}" y="${m.t + 12 + row * 14}" text-anchor="${right ? 'end' : 'start'}" fill="${c}" paint-order="stroke" stroke="#fff" stroke-width="3">${label}</text>`; };
g += `<line x1="${x(M.tn)}" x2="${x(M.tn)}" y1="${m.t}" y2="${y(0)}" stroke="${C.muted}" stroke-dasharray="1 3"/><text x="${x(M.tn) + 8}" y="${y(yMax * 0.3)}" fill="${C.muted}">← aujourd'hui, ${when(M.tn)} : ${M.real.length - 2} tâches terminées, ${h(now.cons)} consommées</text>`;
for (const p of plan.phases) if (p.gate) g += vmark(Date.parse(p.gate + 'T23:00:00Z'), `jalon ${day(Date.parse(p.gate + 'T12:00:00Z'))} : ${p.gateLabel}`, 0);
g += M.projEnd === M.plannedEnd ? vmark(M.plannedEnd, `fin prévue = fin projetée`, 1) : vmark(M.plannedEnd, `fin prévue`, 1) + vmark(M.projEnd, `fin projetée`, 2, C.etc);
// curves
let s = `<line x1="${m.l}" x2="${W - m.r}" y1="${y(M.bac)}" y2="${y(M.bac)}" stroke="${C.ink}" stroke-width="1" stroke-dasharray="1 2"/><text x="${m.l + 40}" y="${y(M.bac) - 6}" fill="${C.ink}" paint-order="stroke" stroke="#fff" stroke-width="3">référence (BAC, hypothèse validée) ${h(M.bac)}</text>`;
s += `<path d="${path(M.planned, 'v')}" fill="none" stroke="${C.plan}" stroke-opacity=".35" stroke-width="7" stroke-linejoin="round"/>` + stroke(path(M.planned, 'v'), C.plan, '6 4', 1.5);
const proj = M.projection;
for (const [f, c] of [['rest', C.rest], ['cons', C.cons], ['etc', C.etc], ['eac', C.eac]]) {
  if (f !== 'rest') s += stroke(path([now, ...proj.slice(1)], f), c, '2 4');
  s += stroke(path(M.real, f), c);
  s += M.real.map(p => `<circle cx="${x(p.t).toFixed(1)}" cy="${y(p[f]).toFixed(1)}" r="3" fill="${c}"><title>${when(p.t)} (${p.label}) : ${h(p[f])}</title></circle>`).join('');
}
s += stroke(path(M.scenario.pts, 'etc'), C.etc, '1 5', 1.5);
{ const sp = M.scenario.pts[Math.floor(M.scenario.pts.length * 0.55)]; s += `<text x="${x(sp.t) - 6}" y="${y(sp.etc) + 16}" text-anchor="end" fill="${C.etc}" paint-order="stroke" stroke="#fff" stroke-width="3">scénario : ratio observé partout, fin ${day(M.scenario.end - 1)}</text>`; }
const leg = [['Prévisionnel', C.plan, '6 4'], ['Reste à faire (a priori)', C.rest, ''], ['Consommé', C.cons, ''], ['Reste réévalué', C.etc, ''], ['Estimation à terminaison', C.eac, ''], ['Projection', C.muted, '2 4']];
let lx = m.l, legend = '';
for (const [name, c, dash] of leg) { legend += `<line x1="${lx}" x2="${lx + 20}" y1="${m.t - 34}" y2="${m.t - 34}" stroke="${c}" stroke-width="2"${dash ? ` stroke-dasharray="${dash}"` : ''}/><text x="${lx + 26}" y="${m.t - 30}" fill="${C.ink}">${name}</text>`; lx += 40 + name.length * 6.5; }
const foot = lines.map((l, i) => `<text x="${m.l}" y="${y(0) + 46 + i * 18}" fill="${C.ink}">${l}</text>`).join('') + caveats.map((c, i) => `<text x="${m.l}" y="${y(0) + 46 + (lines.length + i) * 18 + 2}" fill="${C.muted}">${c}</text>`).join('');
const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${W} ${Hh}" font-family="Inter, system-ui, sans-serif" font-size="12" role="img" aria-label="Burndown de la refonte en heures d'effort. ${lines.join(' ')}">
<rect width="${W}" height="${Hh}" fill="#fff"/>
<text x="${m.l}" y="26" font-size="16" font-weight="600" fill="${C.ink}">Refonte de l'interface : burndown en heures d'effort</text>
<text x="${m.l}" y="46" fill="${C.muted}">${n(M.total)} points × ${n(M.r0)} h par point (ratio a priori, provisoire) = référence ${h(M.bac)} · mis à jour le ${when(M.tn)}, heure de Paris</text>
${legend}
${g}
<line x1="${m.l}" x2="${W - m.r}" y1="${y(0)}" y2="${y(0)}" stroke="#999"/>
${s}
${foot}
</svg>`;
writeFileSync(join(here, 'burndown.svg'), svg);

// --- suivi.md ----------------------------------------------------------------------------------------
const agentH = t => (t.runs || []).reduce((u, r) => u + r.sec, 0) / 3600;
const fr = iso => new Date(iso + 'T12:00:00Z').toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' });
const state = t => t.doneAt ? `faite le ${when(Date.parse(t.doneAt))}` : (t.started ? 'en cours' : 'à faire');
let md = `# Suivi de la refonte de l'interface\n\nGénéré par \`node docs/design/redesign/burndown.mjs\` depuis \`plan.json\` avec \`model.js\` (ne pas éditer à la main). Mis à jour le ${when(M.tn)}, heure de Paris.\n\n`;
md += `Unités : ${plan.units}.\n\nRéférence : ${plan.baseline.source}.\n\n## Lecture\n\n${lines.map(l => `- ${l}`).join('\n')}\n\n`;
md += `Ratios : ${caveats.join(' ; ')}. Le ratio de l'étude n'est pas appliqué au développement : tant qu'aucune tâche de développement n'est terminée, le développement garde le ratio a priori.\n\n`;
md += `| Phase | Taille (points) | Terminé (points) | Effort consommé | Ratio (h par point) | Reste réévalué |\n|---|---:|---:|---:|---:|---:|\n`;
for (const r of M.ratios) md += `| ${r.phase} | ${n(r.size)} | ${n(r.done)} | ${h(r.effort)} | ${n(r.r)}${r.observed ? ' (observé)' : ' (a priori)'} | ${h((r.size - r.done) * r.r)} |\n`;
if (M.pilotage > 0) md += `| Pilotage (${plan.pilotage.note}) | — | — | ${h(M.pilotage)} | — | — |\n`;
md += `| **Total** | **${n(M.total)}** | **${n(M.ratios.reduce((u, r) => u + r.done, 0))}** | **${h(now.cons)}** | | **${h(now.etc)}** |\n\n`;
md += `L'effort d'une phase = le temps de la session principale pendant la phase (planification, coordination et suivi compris) + le temps de chaque agent lancé pour ses tâches. La colonne « Agents » ci-dessous ne compte que les agents ; le reste de l'effort est celui de la session principale.\n`;
for (const p of plan.phases) {
  md += `\n## ${p.name}${p.gate ? ` (jalon ${fr(p.gate)} : ${p.gateLabel})` : ''}\n\n| Tâche | Intitulé | Priorité | Taille (points) | Agents | État |\n|---|---|---|---:|---:|---|\n`;
  for (const t of p.tasks) md += `| ${t.id} | ${t.name}${t.out ? ` → ${t.out}` : ''} | ${t.priority} | ${n(t.size)} | ${t.runs ? `${h(agentH(t))} (${t.runs.map(r => r.who).join(', ')})` : (t.note || '—')} | ${state(t)} |\n`;
}
md += `\nPriorités : P1 = chemin vers une première interface utilisable (fondations, shell, discussion, à traiter) ; P2 = reste des pages et bascule ; P3 = pages secondaires.\n`;
writeFileSync(join(here, 'suivi.md'), md);
console.log(lines.join('\n'));
