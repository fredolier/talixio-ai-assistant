// Burndown model of the redesign, shared by burndown.mjs (repo SVG + suivi.md) and the online page (copied inline).
// Everything is computed from plan.json; nothing is typed by hand.
// Unit: hours of effort = the run time of every agent + main-session clock time outside pauses and outside agent runs
// (while an agent runs, the main session mostly waits for it: counting both would count that time twice).
// Pilotage (plan.pilotage.ranges, work on the burndown itself) is counted in the effort spent but in no phase's ratio.
// Size (points) only weights progress. BAC = size × baseline.hoursPerPoint.
// Observed ratio = effort ÷ size done, per phase; a phase with nothing done keeps the baseline ratio.
// Scenario: what if the unmeasured phases followed the latest observed ratio (shown apart, never as the projection).
// 0/100 rule: a task counts as done only once finished, while its effort counts as soon as it is spent (pessimistic).
function burndownModel(plan, nowMs) {
  const H = 3600000, B = plan.baseline;
  const r0 = B.hoursPerPoint, rate0 = B.effortHoursPerDay;
  const phases = plan.phases.map((p, i) => ({ i, name: p.name, gate: p.gate || null, gatePassed: p.gatePassed || null, tasks: p.tasks }));
  const tasks = phases.flatMap(p => p.tasks.map(t => Object.assign({ phase: p.i }, t)));
  const total = tasks.reduce((s, t) => s + t.size, 0);
  const t0 = Date.parse(plan.clock.start);
  const tn = nowMs || Date.parse(plan.clock.asOf);
  const overlap = (a, b, c, d) => Math.max(0, Math.min(b, d) - Math.max(a, c));
  const merge = ivs => ivs.slice().sort((p, q) => p[0] - q[0]).reduce((m, iv) => { const l = m[m.length - 1]; if (l && iv[0] <= l[1]) l[1] = Math.max(l[1], iv[1]); else m.push(iv.slice()); return m; }, []);
  const span = ivs => (ivs || []).map(([a, b]) => [Date.parse(a), Date.parse(b)]);
  // intervals the main session does not count: pauses and agent runs, merged
  const offBase = merge([...span(plan.clock.pauses),
    ...tasks.flatMap(k => (k.runs || []).map(r => [Date.parse(r.at), Date.parse(r.at) + r.sec * 1000]))]);
  // pilotage (work on the burndown itself): counted in the effort spent, never in a phase's ratio
  const pilot = merge(span(plan.pilotage && plan.pilotage.ranges));
  const off = merge([...offBase, ...pilot]);
  // main-session hours inside [a, b], outside the given intervals (pauses, agent runs, and pilotage by default)
  const mainH = (a, b, skip = off) => { b = Math.min(b, tn); a = Math.max(a, t0); if (b <= a) return 0; return (b - a - skip.reduce((s, [c, d]) => s + overlap(a, b, c, d), 0)) / H; };
  const pilotH = t => pilot.reduce((s, [a, b]) => s + mainH(a, Math.min(b, t), offBase), 0);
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
    let cons = pilotH(t), etc = 0, rest = 0;
    for (const p of phases) { const left = sizeP(p) - doneP(p, t); cons += consP(p, t); etc += left * ratioP(p, t).r; rest += left * r0; }
    return { cons, etc, rest, eac: cons + etc };
  };

  // calendar: days in Europe/Paris time (summer time included), worked = Monday–Friday not a holiday, or listed in workdays.extra
  const fmt = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Paris', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' });
  const wall = ms => { const p = Object.fromEntries(fmt.formatToParts(ms).map(x => [x.type, x.value])); return Date.UTC(+p.year, p.month - 1, +p.day, +p.hour, +p.minute, +p.second); };
  const isoDay = ms => new Date(wall(ms)).toISOString().slice(0, 10);
  // Paris midnight of a calendar day: UTC midnight minus the Paris offset in force at that moment
  const startOfIso = iso => { const u = Date.parse(iso + 'T00:00:00Z'), t = u - (wall(u) - u); return u - (wall(t) - t); };
  const dayStart = ms => startOfIso(isoDay(ms));
  const nextDay = ms => startOfIso(isoDay(dayStart(ms) + 30 * H));
  const holidays = new Set(plan.holidays || []), extra = new Set((plan.workdays && plan.workdays.extra) || []);
  const worked = ms => { const iso = isoDay(ms), wd = new Date(iso + 'T12:00:00Z').getUTCDay(); return extra.has(iso) || (wd !== 0 && wd !== 6 && !holidays.has(iso)); };
  // lay hours per phase out from `from` at `rate` hours per worked day; a phase starts after the previous phase's gate day
  // actual: use the day the gate was really passed (projection), else the planned gate day (plan)
  const schedule = (hours, from, rate, usedToday, actual) => {
    const pts = [{ t: from, v: hours.reduce((s, h) => s + h, 0) }];
    let left = pts[0].v, day = dayStart(from), cap = Math.max(0, Math.min(rate - (usedToday || 0), (nextDay(day) - from) / H)), p = 0, rem = hours.slice();
    for (let guard = 0; left > 1e-9 && guard < 2000; guard++) {
      while (p < rem.length && rem[p] <= 1e-9) p++;
      if (p >= rem.length) break;
      const g = p > 0 ? ((actual && phases[p - 1].gatePassed) || phases[p - 1].gate) : null, gate = g ? (actual && g === phases[p - 1].gatePassed ? startOfIso(g) : nextDay(startOfIso(g))) : -Infinity;
      if (!worked(day) || day < gate || cap <= 1e-9) { pts.push({ t: Math.max(nextDay(day), from), v: left }); day = nextDay(day); cap = rate; continue; }
      const use = Math.min(cap, rem[p]); rem[p] -= use; left -= use; cap -= use;
      if (cap <= 1e-9 || left <= 1e-9) { pts.push({ t: nextDay(day), v: Math.max(0, left) }); if (left > 1e-9) { day = nextDay(day); cap = rate; } }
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
  let pastDays = 0; for (let d = dayStart(t0); d < today; d = nextDay(d)) if (worked(d)) pastDays++;
  const spentToday = now.cons - state(today).cons;
  const rateObs = pastDays ? state(today).cons / pastDays : null;
  const rate = rateObs || rate0;
  // today keeps only what is not yet spent of its capacity
  const proj = schedule(phases.map(p => (sizeP(p) - doneP(p, tn)) * ratioP(p, tn).r), tn, rate, spentToday, true);
  const projEnd = proj[proj.length - 1].t;
  // scenario: the phases with nothing done follow the ratio of the latest measured phase instead of the baseline
  const lastObs = phases.map(p => ratioP(p, tn)).filter(q => q.observed).pop();
  const rScen = lastObs ? lastObs.r : r0;
  const projS = schedule(phases.map(p => { const q = ratioP(p, tn); return (sizeP(p) - doneP(p, tn)) * (q.observed ? q.r : rScen); }), tn, rate, spentToday, true);
  const scenario = { r: rScen, etc: projS[0].v, eac: now.cons + projS[0].v, end: projS[projS.length - 1].t, pts: projS.map(q => ({ t: q.t, etc: q.v })) };
  scenario.endDay = isoDay(scenario.end - 1);
  const projection = proj.map(q => ({ kind: 'projection', t: q.t, etc: q.v, cons: now.cons + now.etc - q.v, eac: now.eac }));
  const ratios = phases.map(p => Object.assign({ phase: p.name, first: p.tasks[0].id, size: sizeP(p), done: doneP(p, tn), effort: consP(p, tn) }, ratioP(p, tn)));
  const fmtDay = ms => isoDay(ms);
  return {
    total, bac, r0, rate0, rate, rateObserved: !!rateObs, pilotage: pilotH(tn), scenario, planned, plannedEnd, real, now, projection, projEnd, ratios,
    ahead: now.prevu - now.rest, overrun: now.eac - bac, delayDays: Math.round((dayStart(projEnd - 1) - dayStart(plannedEnd - 1)) / (24 * H)), // calendar days
    plannedEndDay: fmtDay(plannedEnd - 1), projEndDay: fmtDay(projEnd - 1), t0, tn, H
  };
}
if (typeof module !== 'undefined') module.exports = { burndownModel };
