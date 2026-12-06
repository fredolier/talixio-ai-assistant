// Burndown de la refonte : lit plan.json (tâches, tailles en jours-homme, horodatages réels) et écrit burndown.svg et suivi.md.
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
const today = plan.today;
const fr = d => new Date(d + 'T12:00:00Z').toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' });

// pace measured on the session clock: minutes of wall-clock per person-day done, projected on what is left
const clock = plan.clock || null;
const doneSize = tasks.filter(t => t.done).reduce((s, t) => s + t.days, 0);
const elapsedMin = clock ? (Date.parse(clock.asOf) - Date.parse(clock.start)) / 60000 - (clock.pausedMin || 0) : 0;
const minPerJH = doneSize ? elapsedMin / doneSize : null;
const projMin = minPerJH ? (total - doneSize) * minPerJH : null;
const hm = v => v >= 60 ? `${Math.floor(v / 60)} h ${String(Math.round(v % 60)).padStart(2, '0')}` : `${Math.round(v)} min`;
// one chart, one axis in person-days: plan, remaining (estimated), consumed (clock time, hoursPerDay per j-h),
// remaining re-estimated at the measured speed, and the projection to the end at that speed (same model as the online page)
const hpd = plan.hoursPerDay || 7;
const t0 = Date.parse(clock.start), tn = Date.parse(clock.asOf);
const planPts = days.map((d, i) => [Date.parse(d + 'T00:00:00Z'), ideal[i][1]]);
const prevu = t => { if (t <= planPts[0][0]) return total; for (let i = 1; i < planPts.length; i++) if (t <= planPts[i][0]) { const [a, va] = planPts[i - 1], [b, vb] = planPts[i]; return va + (vb - va) * (t - a) / (b - a); } return 0; };
const doneEv = tasks.filter(t => t.doneAt).map(t => ({ id: t.id, at: Date.parse(t.doneAt), days: t.days })).sort((a, b) => a.at - b.at);
const point = (t, label) => {
  const ds = doneEv.filter(d => d.at <= t).reduce((s, d) => s + d.days, 0), reste = total - ds;
  const cons = Math.max(0, (t - t0) / 60000 - (t >= tn ? clock.pausedMin || 0 : 0)) / 60 / hpd;
  return { t, label, reste, cons, reev: ds > 0 ? reste * cons / ds : null };
};
const real = [point(t0, 'début'), ...doneEv.map(d => point(d.at, d.id)), point(tn, 'maintenant')];
const now = real[real.length - 1];
const proj = now.reev ? { t: tn + now.reev * hpd * 3600000, reste: 0, cons: now.cons + now.reev, reev: 0 } : null;
const tEnd = (proj || now).t, t1 = tEnd + Math.max(tEnd - t0, 3600000) * 0.06;
const W = 880, H = 440, m = { l: 48, r: 24, t: 110, b: 40 };
const x = t => m.l + (t - t0) / (t1 - t0) * (W - m.l - m.r);
const y = v => m.t + (1 - v / total) * (H - m.t - m.b);
const P = (pts, f) => pts.filter(p => p[f] !== null).map((p, i) => `${i ? 'L' : 'M'}${x(p.t).toFixed(1)},${y(p[f]).toFixed(1)}`).join('');
const paris = (t, o) => new Date(t).toLocaleString('fr-FR', Object.assign({ timeZone: 'Europe/Paris' }, o));
const hhmm = t => paris(t, { hour: '2-digit', minute: '2-digit' });
const when = t => `${paris(t, { day: 'numeric', month: 'short' })} ${hhmm(t)}`;
const C = { plan: '#8a8f98', reste: '#2a78d6', cons: '#d97a2b', reev: '#14a38b' };
let g = '';
for (let v = 0; v <= total; v += 10) g += `<line x1="${m.l}" x2="${W - m.r}" y1="${y(v)}" y2="${y(v)}" stroke="#ececec"/><text x="${m.l - 8}" y="${y(v) + 4}" text-anchor="end" fill="#666">${v}</text>`;
const stepH = Math.max(1, Math.ceil((t1 - t0) / 3600000 / 8));
for (let t = Math.ceil(t0 / 3600000) * 3600000; t <= t1; t += stepH * 3600000) g += `<text x="${x(t)}" y="${H - m.b + 18}" text-anchor="middle" fill="#666">${hhmm(t)}</text>`;
const planLine = [t0, ...planPts.map(p => p[0]).filter(t => t > t0 && t < t1), t1].map(t => ({ t, v: prevu(t) }));
let s2 = `<path d="${P(planLine, 'v')}" fill="none" stroke="${C.plan}" stroke-width="2" stroke-dasharray="6 4"/>`;
for (const [f, c] of [['reste', C.reste], ['cons', C.cons], ['reev', C.reev]]) {
  if (proj) s2 += `<path d="${P([now, proj], f)}" fill="none" stroke="${c}" stroke-width="2" stroke-dasharray="2 3"/>`;
  s2 += `<path d="${P(real, f)}" fill="none" stroke="${c}" stroke-width="2"/>`;
  s2 += real.filter(p => p[f] !== null).map(p => `<circle cx="${x(p.t).toFixed(1)}" cy="${y(p[f]).toFixed(1)}" r="4" fill="${c}" stroke="#fff" stroke-width="2"><title>${when(p.t)} (${p.label}) : ${(+p[f].toFixed(2)).toLocaleString('fr-FR')} j-h</title></circle>`).join('');
  if (proj) s2 += `<circle cx="${x(proj.t).toFixed(1)}" cy="${y(proj[f]).toFixed(1)}" r="4" fill="#fff" stroke="${c}" stroke-width="2"/>`;
}
const fmt = v => (+v.toFixed(2)).toLocaleString('fr-FR');
const leg = [['Prévisionnel', C.plan, '6 4'], ['Reste à faire (estimé)', C.reste, ''], ['Consommé (temps réel)', C.cons, ''], ['Reste réévalué', C.reev, ''], ['Projection à la vitesse mesurée', '#666', '2 3']];
let lx = m.l, legend = '';
for (const [name, c, dash] of leg) { legend += `<line x1="${lx}" x2="${lx + 20}" y1="${m.t - 22}" y2="${m.t - 22}" stroke="${c}" stroke-width="2"${dash ? ` stroke-dasharray="${dash}"` : ''}/><text x="${lx + 26}" y="${m.t - 18}" fill="#191919">${name}</text>`; lx += 32 + name.length * 6.6; }
const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${W} ${H}" font-family="Inter, system-ui, sans-serif" font-size="12" role="img" aria-label="Burndown de la refonte : ${total} j-h estimés, ${fmt(now.reste)} restants, ${fmt(now.cons)} consommés, reste réévalué ${now.reev === null ? '—' : fmt(now.reev)} j-h${proj ? `, fin projetée le ${when(proj.t)}` : ''}">
<rect width="${W}" height="${H}" fill="#fff"/>
<text x="${m.l}" y="24" font-size="15" font-weight="600" fill="#191919">Refonte de l'interface : burndown (jours-homme)</text>
<text x="${m.l}" y="44" fill="#666">${total} j-h estimés · prévisionnel : 1 j-h par jour ouvré du ${fr(days[0])} au ${fr(end)} (borne haute) · mis à jour le ${when(tn)}</text>
<text x="${m.l}" y="62" fill="#666">Consommé ${fmt(now.cons)} j-h (${hm(elapsedMin)}, 7 h par j-h) pour ${fmt(doneSize)} j-h terminés · reste réévalué ${now.reev === null ? '—' : fmt(now.reev) + ' j-h'}${proj ? ` · fin projetée ${when(proj.t)}` : ''}</text>
${legend}
${g}
<line x1="${m.l}" x2="${W - m.r}" y1="${y(0)}" y2="${y(0)}" stroke="#999"/>
${s2}
<text x="${W - m.r}" y="${H - 6}" text-anchor="end" fill="#666">${paris(t0, { day: 'numeric', month: 'short' })}, heure de Paris · vue « période travaillée »</text>
</svg>`;
writeFileSync(join(here, 'burndown.svg'), svg);

// suivi.md : le tableau de suivi (priorité, estimé, consommé, reste à faire, état), même source que la courbe
const n = v => (+v.toFixed(2)).toLocaleString('fr-FR');
const state = t => t.done ? `fait le ${fr(t.done)}` : (t.started ? 'en cours' : 'à faire');
const rest = t => t.done ? 0 : t.days;
const mins = v => v ? (v >= 60 ? `${Math.floor(v / 60)} h ${String(Math.round(v % 60)).padStart(2, '0')}` : `${n(v)} min`) : '—';
const sum = (ts, f) => ts.reduce((s, t) => s + f(t), 0);
let md = `# Suivi de la refonte de l'interface\n\nGénéré par \`node docs/design/redesign/burndown.mjs\` depuis \`plan.json\` (ne pas éditer à la main). Mis à jour le ${fr(today)}\n\n`;
md += `Unités : ${plan.units}.\n\n`;
md += `| | Taille (j-h) | Temps réel passé | Reste (j-h) |\n|---|---:|---:|---:|\n`;
for (const p of plan.phases) md += `| ${p.name} | ${n(sum(p.tasks, t => t.days))} | ${mins(sum(p.tasks, t => t.spentMin || 0))} | ${n(sum(p.tasks, rest))} |\n`;
md += `| **Total** | **${n(total)}** | **${mins(sum(tasks, t => t.spentMin || 0))}** | **${n(sum(tasks, rest))}** |\n\nFin au rythme d'un développeur : ${fr(end)} ${end.slice(0, 4)} (1 jour-homme par jour ouvré, hors week-ends et fériés). C'est une borne haute.\n`;
if (projMin) md += `\n**Au rythme mesuré** : ${hm(elapsedMin)} d'horloge depuis le début (${clock.start.slice(11, 16)} → ${clock.asOf.slice(11, 16)} UTC, pauses retirées) pour ${n(doneSize)} j-h terminés, soit ${hm(minPerJH)} par jour-homme. Consommé : ${n(+(elapsedMin / 60 / (plan.hoursPerDay || 7)).toFixed(2))} j-h (7 h par j-h). **Reste réévalué : ${n(+(projMin / 60 / (plan.hoursPerDay || 7)).toFixed(2))} j-h**, soit ${hm(projMin)} de travail effectif pour les ${n(total - doneSize)} j-h estimés restants. Ce rythme vient de tâches d'étude faites par des agents en parallèle ; le développement (suites de tests de 10 min par livraison, tes validations) sera plus lent : la projection se recale à chaque tâche terminée.\n`;
for (const p of plan.phases) {
  md += `\n## ${p.name}${p.gate ? ` (jalon ${fr(p.gate)} : ${p.gateLabel})` : ''}\n\n| Tâche | Intitulé | Priorité | Taille (j-h) | Temps réel | Reste (j-h) | État |\n|---|---|---|---:|---:|---:|---|\n`;
  for (const t of p.tasks) md += `| ${t.id} | ${t.name}${t.out ? ` → ${t.out}` : ''} | ${t.priority} | ${n(t.days)} | ${mins(t.spentMin)}${t.spentNote ? ` (${t.spentNote})` : ''} | ${n(rest(t))} | ${state(t)} |\n`;
}
md += `\nPriorités : P1 = chemin vers une première interface utilisable (fondations, shell, discussion, à traiter) ; P2 = reste des pages et bascule ; P3 = pages secondaires.\n`;
writeFileSync(join(here, 'suivi.md'), md);
console.log(`total ${total} j-h, fin prévisionnelle ${end}, reste ${now.reste} j-h, réévalué ${now.reev === null ? '—' : now.reev.toFixed(2)} j-h, fin projetée ${proj ? new Date(proj.t).toISOString() : '—'}`);
