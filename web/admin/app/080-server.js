// The server itself: memory, processors, disk, whether it is big enough, what runs on it, and the long jobs it is doing.

const DONE_FOR = 300; // seconds a finished job stays on the page
const percent = (n, all) => all ? Math.round(100 * n / all) : 0;
const gb = n => num(Math.round(n / 102.4) / 10);
function gauge(title, pct, main, sub) {
  const lv = pct >= 90 ? 'bad' : pct >= 75 ? 'wait' : 'ok';
  return `<div class="adm-gauge ${lv}"><div class="row"><b>${say(title)}</b><span class="spacer"></span><span>${esc(main)}</span></div>
    <div class="progress" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${pct}" aria-label="${say(title)}"><span style="width:${Math.min(100, pct)}%"></span></div><p class="muted small">${sub}</p></div>`;
}
function serviceState(x) {
  if (x.disabled && x.state !== 'running') return ['idle', t('turned off')];
  if (x.state !== 'running') return ['bad', t(x.state === 'missing' ? 'missing' : 'stopped')];
  if (x.health === 'unhealthy' || x.answers === false) return ['bad', t('not answering')];
  if (x.health === 'starting') return ['wait', t('starting')];
  if (x.oom) return ['wait', t('stopped once for lack of memory')];
  return x.failing ? ['wait', t('{n} failed checks', { n: x.failing })] : ['ok', t('answering')];
}
const PILL = { ok: 'badge-success', wait: 'badge-warning', bad: 'badge-danger', idle: 'badge-neutral' };
const pill = (level, words) => `<span class="${PILL[level]}">${esc(words)}</span>`;
const LEVEL = { ok: 'ok', warn: 'wait', bad: 'bad', info: 'idle' }; // the agent's words (Fleet::sizing)

function serverHtml() {
  const s = state.server, m = s.memory_mb || {}, c = s.cpu || {}, d = s.disk, z = s.sizing || {}, h = s.host || {};
  const top = head(say('Server'), esc([h.os, h.docker && 'Docker ' + h.docker, h.uptime_s && t('up {d} days', { d: Math.floor(h.uptime_s / 86400) })].filter(Boolean).join(' · ')));
  if (!m.MemTotal) return top + `<p class="muted">${say('The server did not give its figures.')}</p>`;
  const used = m.MemTotal - m.MemAvailable, room = z.room_for != null ? t(z.room_for === 1 ? 'Room for about 1 more person at {mb} MB.' : 'Room for about {n} more people at {mb} MB each.', { n: z.room_for, mb: z.per_person_mb }) : '';
  const services = (s.services || []).map(x => { const [lv, words] = serviceState(x), ms = x.ms ?? x.check_ms;
    return row({ title: `<span class="no-i18n">${esc(x.name)}</span>`, sub: `${say(x.role)}${x.mem_used_mb != null ? ' · ' + esc(mb(x.mem_used_mb)) : ''}${ms != null && x.state === 'running' && x.name !== 'agent' ? ' · ' + say('{ms} ms', { ms }) : ''}${x.restarts ? ' · ' + say('{n} restarts', { n: x.restarts }) : ''}${x.check_error || x.error ? ` · <span class="no-i18n bad">${esc(x.check_error || x.error)}</span>` : ''}`, value: pill(lv, words) }); }).join('');
  const bad = (s.services || []).filter(x => ['bad', 'wait'].includes(serviceState(x)[0])).length;
  return top + status(LEVEL[z.level] || 'idle', `${t({ ok: 'Well sized', warn: 'Tight', bad: 'Undersized' }[z.level] || 'Size unknown')}. ${room}`)
    + `<div class="card adm-gauges">${gauge('Memory', percent(used, m.MemTotal), t('{u} of {t} GB', { u: gb(used), t: gb(m.MemTotal) }), say('Limits promised: {p} GB (people, shared services and system)', { p: gb(z.promised_mb || 0) }) + (m.SwapTotal ? ' · ' + say('swap {u} of {t} GB', { u: gb(m.SwapTotal - m.SwapFree), t: gb(m.SwapTotal) }) : ''))}
      ${gauge('Processors', percent(c.load?.[1] ?? 0, c.cores), t('{n} cores', { n: c.cores || '?' }), say('Load {a} · {b} · {c} (1, 5, 15 min)', { a: (c.load?.[0] ?? 0).toFixed(2), b: (c.load?.[1] ?? 0).toFixed(2), c: (c.load?.[2] ?? 0).toFixed(2) }) + ' · ' + say('Limits promised: {n} CPUs', { n: +(z.cpus_promised || 0).toFixed(2) }))}
      ${d ? gauge('Disk', percent(d.total_gb - d.free_gb, d.total_gb), t('{f} GB free of {t}', { f: num(d.free_gb), t: num(d.total_gb) }), say('Images {i} GB · data {v} GB · build cache {c} GB', { i: num(d.images_gb), v: num(d.volumes_gb), c: num(d.cache_gb) })) : ''}
      ${d?.cleanable_gb >= 0.5 && !d.low ? btn(t('Free up space (about {n} GB)', { n: num(d.cleanable_gb) }), 'clean', { cls: 'small', off: busyJob() }) : ''}</div>`
    + `<div class="adm-only-phone">${rows(NAV[1].pages.slice(1).map(([id, label, ic]) => row({ title: say(label), lead: icon(ic), go: id })).join(''))}</div>`
    + section('What runs here', rows(services), bad ? say(bad === 1 ? 'one to look at' : '{n} to look at', { n: bad }) : say('everything answers'))
    + ((z.checks || []).length ? section('Sizing', rows(z.checks.map(k => { const lv = LEVEL[k.level] || 'idle'; return `<div class="adm-row"><span class="${lv}">${icon(LEVEL_ICON[lv])}</span><span class="adm-t"><span>${say(k.text, k.vars || {})}</span></span></div>`; }).join(''))) : '');
}
PAGES.server = { html: serverHtml };

ACTS.clean = async () => {
  if (await ask(t('Free up space?'), { ok: t('Free up space'), html: `<p>${say('Removed: Docker\'s build cache, the images without a name that nothing uses, and the older versions of the assistant.')}</p>
    <p>${say('Kept: conversations, files, memory, backups, models and voices, the services, and the previous version (to go back to it).')}</p>
    <p class="muted small">${say('The assistants keep running. It takes a few minutes on a slow disk. If other software on this server builds Docker images, its next build will take longer.')}</p>` })) await api('api/clean', {});
};

// ---- the long jobs: an update, a service turned on, a copy, a cleaning. One at a time, followed until it ends. ----
const JOB_NAMES = { update: 'Update', rollback: 'Back to the previous version', 'pull-model': 'Model download', transfer: 'Copy from another server', clean: 'Disk cleanup' };
const JOB_PAGE = { service: 'services', 'pull-model': 'services', clean: '' }; // '': said on every page; the others: Updates
const busyJob = () => state.job?.state === 'running';
const recent = j => j && j.state !== 'none' && (j.state === 'running' || Date.now() / 1000 - (j.updated || 0) < DONE_FOR);
const jobName = j => t(j.kind === 'service' ? (state.server.optional || []).find(x => x.id === j.service)?.name || 'Service' : JOB_NAMES[j.kind] || j.kind);
function jobHtml(j) {
  const [lv, words] = j.state === 'running' ? ['wait', t('in progress')] : j.state === 'done' ? ['ok', t('done')] : ['bad', t('failed')];
  const text = j.sentence ? t(j.sentence, j.vars || {}) : t(j.message || '');
  return `<div class="card adm-job"><div class="row"><b>${esc(jobName(j))}</b>${pill(lv, words)}</div><p>${esc(text)}</p>${j.log?.length ? `<details data-key="log"><summary>${say('Details')}</summary><pre class="adm-out">${esc(j.log.join('\n'))}</pre></details>` : ''}</div>`;
}
/** Above a page: the disk is nearly full, or a long job that this page does not show itself is running. */
function noticeHtml(page) {
  const j = state.job, d = state.server.disk, at = JOB_PAGE[j?.kind] ?? 'updates', cleaning = j?.kind === 'clean' && j.state === 'running';
  return (recent(j) && at === '' ? jobHtml(j) : j?.state === 'running' && at && at !== page ? note(`<p><b>${esc(jobName(j))}</b> · ${say('in progress')}. <a href="#${at}">${say('Follow it')}</a></p>`, 'info') : '')
    + (d?.low && !cleaning ? note(`<p><b>${say('The disk is nearly full: {f} GB free.', { f: num(d.free_gb) })}</b> ${say('An update can need 5 GB, and a new service up to 6.5 GB.')}</p>${d.cleanable_gb >= 0.1 ? btn(t('Free up space (about {n} GB)', { n: num(d.cleanable_gb) }), 'clean', { cls: 'small', off: busyJob() }) : `<p class="muted small">${say('Nothing left to clean: add disk space, or turn a service off and free its disk.')}</p>`}`) : '');
}
function followJob() {
  clearTimeout(followJob.t);
  if (busyJob()) followJob.t = setTimeout(async () => {
    try { const j = await api('api/job'); if (j.state === 'running') { state.job = j; followJob(); draw(); } else await load(); }
    catch { followJob.t = setTimeout(() => load().catch(followJob), 5000); } // the update restarts this page too
  }, 3000);
}
