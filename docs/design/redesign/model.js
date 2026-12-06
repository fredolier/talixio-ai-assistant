// Burndown model of the redesign, shared by burndown.mjs (repo SVG + suivi.md) and the online page (copied inline).
// Everything is computed from plan.json; nothing is typed by hand.
// Unit: hours of effort = main-session clock time (pauses removed) + the run time of every agent it launched.
// Size (points) only weights progress. BAC = size × baseline.hoursPerPoint.
// Observed ratio = effort ÷ size done, per phase; a phase with nothing done keeps the baseline ratio.
function burndownModel(plan, nowMs) {
  const H = 3600000, B = plan.baseline;
  const r0 = B.hoursPerPoint, rate0 = B.effortHoursPerDay;
  const phases = plan.phases.map((p, i) => ({ i, name: p.name, gate: p.gate || null, tasks: p.tasks }));
  const tasks = phases.flatMap(p => p.tasks.map(t => Object.assign({ phase: p.i }, t)));
  const total = tasks.reduce((s, t) => s + t.size, 0);
  const t0 = Date.parse(plan.clock.start);
  const tn = nowMs || Date.parse(plan.clock.asOf);
  const pauses = (plan.clock.pauses || []).map(([a, b]) => [Date.parse(a), Date.parse(b)]);
  const overlap = (a, b, c, d) => Math.max(0, Math.min(b, d) - Math.max(a, c));
  // main-session hours inside [a, b], pauses removed
  const mainH = (a, b) => { b = Math.min(b, tn); a = Math.max(a, t0); if (b <= a) return 0; return (b - a - pauses.reduce((s, [c, d]) => s + overlap(a, b, c, d), 0)) / H; };
  // a phase's main-session window: from its first task start until the next phase's first task start
  const firstStart = p => Math.min(...p.tasks.map(t => Date.parse(t.started || t.doneAt || '9999-12-31T00:00:00Z')));
  const win = phases.map((p, i) => [i === 0 ? t0 : firstStart(p), Infinity]);
  for (let i = 0; i < win.length - 1; i++) win[i][1] = win[i + 1][0];
  const agentH = (ts, t) => ts.reduce((s, k) => s + (k.runs || []).reduce((u, r) => { const a = Date.parse(r.at); return u + overlap(a, a + r.sec * 1000, t0, Math.min(t, tn)) / H; }, 0), 0);
  const consP = (p, t) => mainH(win[p.i][0], Math.min(win[p.i][1], t)) + agentH(p.tasks, t);
  const doneP = (p, t) => p.tasks.filter(k => k.doneAt && Date.parse(k.doneAt) <= t).reduce((s, k) => s + k.size, 0);
  const sizeP = p => p.tasks.reduce((s, k) => s + k.size, 0);
  const ratioP = (p, t) => { const d = doneP(p, t); return d > 0 ? { r: consP(p, t) / d, observed: true } : { r: r0, observed: false }; };
  const state = t => {
    let cons = 0, etc = 0, rest = 0;
    for (const p of phases) { const left = sizeP(p) - doneP(p, t); cons += consP(p, t); etc += left * ratioP(p, t).r; rest += left * r0; }
    return { cons, etc, rest, eac: cons + etc };
  };

  // calendar: Paris days (CET, UTC+1 from December to March), worked = Monday–Friday not a holiday, or listed in workdays.extra
  const dayStart = ms => { const d = new Date(ms + H); return Date.UTC(d.getUTCFullYear(), d.getUTCMonth(), d.getUTCDate()) - H; };
  const isoDay = ms => new Date(ms + H).toISOString().slice(0, 10);
  const holidays = new Set(plan.holidays || []), extra = new Set((plan.workdays && plan.workdays.extra) || []);
  const worked = ms => { const iso = isoDay(ms), wd = new Date(ms + H).getUTCDay(); return extra.has(iso) || (wd !== 0 && wd !== 6 && !holidays.has(iso)); };
  // lay hours per phase out from `from` at `rate` hours per worked day; a phase starts after the previous phase's gate day
  const schedule = (hours, from, rate, usedToday) => {
    const pts = [{ t: from, v: hours.reduce((s, h) => s + h, 0) }];
    let left = pts[0].v, day = dayStart(from), cap = Math.max(0, Math.min(rate - (usedToday || 0), (day + 24 * H - from) / H)), p = 0, rem = hours.slice();
    for (let guard = 0; left > 1e-9 && guard < 2000; guard++) {
      while (p < rem.length && rem[p] <= 1e-9) p++;
      if (p >= rem.length) break;
      const gate = p > 0 && phases[p - 1].gate ? Date.parse(phases[p - 1].gate + 'T00:00:00Z') - H + 24 * H : -Infinity;
      if (!worked(day) || day < gate || cap <= 1e-9) { pts.push({ t: Math.max(day + 24 * H, from), v: left }); day += 24 * H; cap = rate; continue; }
      const use = Math.min(cap, rem[p]); rem[p] -= use; left -= use; cap -= use;
      if (cap <= 1e-9 || left <= 1e-9) { pts.push({ t: day + 24 * H, v: Math.max(0, left) }); if (left > 1e-9) { day += 24 * H; cap = rate; } }
    }
    // drop flat duplicates
    return pts.filter((q, i) => i === 0 || i === pts.length - 1 || !(pts[i - 1].v === q.v && pts[i + 1].v === q.v));
  };
  const at = (pts, t) => { if (t <= pts[0].t) return pts[0].v; for (let i = 1; i < pts.length; i++) if (t <= pts[i].t) { const a = pts[i - 1], b = pts[i]; return a.v + (b.v - a.v) * (t - a.t) / (b.t - a.t); } return pts[pts.length - 1].v; };

  const bac = total * r0;
  const planned = schedule(phases.map(p => sizeP(p) * r0), Date.parse(B.at), rate0);
  const plannedEnd = planned[planned.length - 1].t;
  const events = [{ t: t0, label: 'début' }, ...tasks.filter(k => k.doneAt && Date.parse(k.doneAt) <= tn).map(k => ({ t: Date.parse(k.doneAt), label: k.id + ' terminée' })).sort((a, b) => a.t - b.t), { t: tn, label: 'maintenant' }];
  const real = events.map(e => Object.assign({ kind: 'réel', prevu: at(planned, e.t) }, e, state(e.t)));
  const now = real[real.length - 1];
  // effort rate: observed over the worked days already over, else the baseline rate
  const today = dayStart(tn);
  let pastDays = 0; for (let d = dayStart(t0); d < today; d += 24 * H) if (worked(d)) pastDays++;
  const spentToday = now.cons - state(today).cons;
  const rateObs = pastDays ? state(today).cons / pastDays : null;
  const rate = rateObs || rate0;
  // today keeps only what is not yet spent of its capacity
  const proj = schedule(phases.map(p => (sizeP(p) - doneP(p, tn)) * ratioP(p, tn).r), tn, rate, spentToday);
  const projEnd = proj[proj.length - 1].t;
  const projection = proj.map(q => ({ kind: 'projection', t: q.t, etc: q.v, cons: now.cons + now.etc - q.v, eac: now.eac }));
  const ratios = phases.map(p => Object.assign({ phase: p.name, size: sizeP(p), done: doneP(p, tn), effort: consP(p, tn) }, ratioP(p, tn)));
  const fmtDay = ms => isoDay(ms);
  return {
    total, bac, r0, rate0, rate, rateObserved: !!rateObs, planned, plannedEnd, real, now, projection, projEnd, ratios,
    ahead: now.prevu - now.rest, overrun: now.eac - bac, delayDays: Math.round((dayStart(projEnd) - dayStart(plannedEnd)) / (24 * H)),
    plannedEndDay: fmtDay(plannedEnd - 1), projEndDay: fmtDay(projEnd - 1), t0, tn, H
  };
}
if (typeof module !== 'undefined') module.exports = { burndownModel };
