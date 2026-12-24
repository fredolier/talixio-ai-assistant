'use strict';
// Talixio admin page: people's assistants (containers), updates, shared settings. Never their content.
const $ = s => document.querySelector(s);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
async function api(path, body) {
  const r = await fetch(path, { method: body ? 'POST' : 'GET', headers: { 'Content-Type': 'application/json', 'X-Talixio': '1' }, body: body ? JSON.stringify(body) : undefined, credentials: 'same-origin' });
  let d = {}; try { d = await r.json(); } catch {}
  if (r.status === 401 && !path.endsWith('login') && !path.endsWith('setup')) { showGate(); }
  if (!r.ok) throw Object.assign(new Error(d.error || `Error ${r.status}`), { status: r.status });
  return d;
}
function toast(t) { const el = $('#toast'); el.textContent = t; el.hidden = false; clearTimeout(toast.t); toast.t = setTimeout(() => el.hidden = true, 4000); }
const ago = ts => { if (!ts) return '—'; const s = Date.now() / 1000 - ts; return s < 90 ? t('just now') : s < 5400 ? t('{n} min ago', { n: Math.round(s / 60) }) : s < 129600 ? t('{n} h ago', { n: Math.round(s / 3600) }) : t('{n} days ago', { n: Math.round(s / 86400) }); };
const when = ts => new Date(ts * 1000).toLocaleString(LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });

/** A small dialog. fields: [{id, label, type, value, placeholder}], or html. Resolves with values or null. */
function ask(title, { html = '', fields = [], ok = 'OK', danger = false, cancel = true } = {}) {
  const d = $('#dlg');
  $('#dlg-body').innerHTML = `<h3>${esc(title)}</h3>${html}` + fields.map(f => f.type === 'checkbox'
    ? `<label class="check"><input id="f-${f.id}" type="checkbox"${f.value ? ' checked' : ''}> <span>${f.label}</span></label>`
    : f.type === 'select' ? `<label>${f.label}<select id="f-${f.id}">${f.options.map(([v, l]) => `<option value="${esc(v)}"${v === f.value ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select></label>`
    : `<label>${f.label}<input id="f-${f.id}" type="${f.type || 'text'}" value="${esc(f.value ?? '')}" placeholder="${esc(f.placeholder ?? '')}"${f.attrs || ''}></label>`).join('');
  $('#dlg-ok').textContent = ok; $('#dlg-ok').className = 'btn ' + (danger ? 'danger' : 'primary'); $('#dlg-cancel').hidden = !cancel;
  return new Promise(res => {
    $('#dlg-cancel').onclick = () => { d.close(); res(null); };
    $('#dlg-form').onsubmit = e => { e.preventDefault(); const v = {}; for (const f of fields) { const el = $('#f-' + f.id); v[f.id] = f.type === 'checkbox' ? el.checked : el.value.trim(); } d.close(); res(v); };
    d.showModal(); d.querySelector('input')?.focus();
  });
}

// ---- sign in / first setup ----
async function showGate() {
  $('#app').hidden = true; $('#gate').hidden = false;
  const me = await api('api/me');
  if (me.signed_in) return start();
  $('#login').hidden = !me.configured; $('#setup').hidden = me.configured;
  (me.configured ? $('#l-pw') : $('#s-code')).focus();
}
$('#login').onsubmit = async e => {
  e.preventDefault(); $('#l-err').textContent = '';
  try { await api('api/login', { password: $('#l-pw').value, code: $('#l-code').value }); $('#l-pw').value = $('#l-code').value = ''; start(); }
  catch (err) { $('#l-err').textContent = err.message; }
};
$('#setup').onsubmit = async e => {
  e.preventDefault(); $('#s-err').textContent = '';
  try {
    if ($('#s-step2').hidden) {
      const d = await api('api/setup', { setup_code: $('#s-code').value });
      $('#s-secret').textContent = d.secret.replace(/(.{4})/g, '$1 ').trim();
      const qr = qrcode(0, 'M'); qr.addData(d.uri); qr.make(); $('#s-qr').innerHTML = qr.createSvgTag({ cellSize: 4, margin: 4, scalable: true });
      $('#s-step2').hidden = false; $('#s-btn').textContent = 'Finish'; $('#s-pw').focus();
    } else {
      await api('api/setup', { setup_code: $('#s-code').value, password: $('#s-pw').value, code: $('#s-totp').value });
      start();
    }
  } catch (err) { $('#s-err').textContent = err.message; }
};
$('#logout').onclick = async () => { await api('api/logout', {}); location.reload(); };

// ---- main ----
let state = null;
document.querySelectorAll('.tabs button').forEach(b => b.onclick = () => {
  document.querySelectorAll('.tabs button').forEach(x => x.classList.toggle('on', x === b));
  document.querySelectorAll('.tab').forEach(t => t.hidden = t.id !== 'tab-' + b.dataset.tab);
  if (b.dataset.tab === 'activity') loadAudit();
  if (b.dataset.tab === 'store') loadStore();
  if (b.dataset.tab === 'update') loadNight();
  if (b.dataset.tab === 'update' && Date.now() - (checkUpdate.at || 0) > 600000) checkUpdate();
});

async function start() {
  $('#gate').hidden = true; $('#app').hidden = false;
  await load();
  clearInterval(start.t); start.t = setInterval(() => load().catch(() => {}), 20000);
}

async function load() {
  state = await api('api/state');
  const s = state.server, m = s.memory_mb || {};
  $('#server').textContent = m.MemTotal ? t('Memory {u} / {t} GB · {n} cores · disk {f} GB free', { u: ((m.MemTotal - m.MemAvailable) / 1024).toFixed(1), t: (m.MemTotal / 1024).toFixed(1), n: s.cpu?.cores || '?', f: s.disk?.free_gb ?? '?' }) : '';
  renderHost(s);
  renderPeople(); renderServices(); renderSettings(); renderJob(state.job);
  const img = s.image || {};
  $('#version').textContent = (img.built ? t('Running {sha} (branch {branch}, built {when}).', { sha: img.built, branch: img.branch || '?', when: when(img.built_at) }) : t('Running the image built at installation.')) + ' ' + t('Version {v}.', { v: state.version?.number || '?' });
  $('#rollback-btn').disabled = !img.previous;
  // the branch to build: the one running now (or the one the stack was installed from), unless the admin typed another
  const br = $('#branch'); if (!br.dataset.edited) br.value = img.branch || s.git_branch || 'main';
  br.oninput = () => { br.dataset.edited = '1'; };
  $('#ips-list').value = (state.allow_ips || []).join('\n'); $('#my-ip').textContent = state.my_ip || '';
  proxyWarning(state.proxy_entries);
}

/** 1.69.5: allowed entries holding a proxy this request came through no longer let in everyone behind it (since 1.68.3). */
function proxyWarning(list) {
  const w = $('#ips-warn'); w.hidden = !list?.length;
  w.textContent = list?.length ? t('Warning: {list} is the address of a proxy this request came through. Since version 1.68.3 the page sees the address of the person behind that proxy, so this entry no longer lets in everyone who comes through it. Add the addresses people come from.', { list: list.join(', ') }) : '';
}

/** The machine: memory, processors, disk, and whether it is big enough for the people on it. */
function renderHost(s) {
  const box = $('#host'), m = s.memory_mb || {}, c = s.cpu || {}, d = s.disk, z = s.sizing || {}, h = s.host || {};
  if (!m.MemTotal) { box.hidden = true; return; }
  box.hidden = false;
  const gb = mb => (mb / 1024).toFixed(1);
  const lvl = p => p >= 90 ? 'bad' : p >= 75 ? 'warn' : 'ok';
  const meter = (title, pct, main, sub) => `<div class="meter ${lvl(pct)}"><div class="row"><b>${esc(t(title))}</b><span class="spacer"></span><span>${esc(main)}</span></div>
    <div class="bar" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${pct}" aria-label="${esc(t(title))}"><i style="width:${Math.min(100, pct)}%"></i></div><div class="muted small">${sub}</div></div>`;
  const used = m.MemTotal - m.MemAvailable, memPct = Math.round(100 * used / m.MemTotal);
  const swap = m.SwapTotal ? ' · ' + esc(t('swap {u} of {t} GB', { u: gb(m.SwapTotal - m.SwapFree), t: gb(m.SwapTotal) })) : '';
  const load5 = c.load?.[1] ?? 0, cpuPct = c.cores ? Math.round(100 * load5 / c.cores) : 0;
  const diskPct = d ? Math.round(100 * (d.total_gb - d.free_gb) / d.total_gb) : 0;
  const icon = { ok: '✓', warn: '!', bad: '✕', info: 'i' };
  box.innerHTML = `<div class="row"><h2>${esc(t('Server'))}</h2><span class="pill ${{ ok: 'on', warn: 'warn', bad: 'off' }[z.level] || ''}">${esc(t({ ok: 'Well sized', warn: 'Tight', bad: 'Undersized' }[z.level] || '?'))}</span><span class="spacer"></span>
      <span class="muted small">${esc([h.os, h.docker && 'Docker ' + h.docker, h.uptime_s && t('up {d} days', { d: Math.floor(h.uptime_s / 86400) })].filter(Boolean).join(' · '))}</span></div>
    <div class="meters">
      ${meter('Memory', memPct, t('{u} of {t} GB used', { u: gb(used), t: gb(m.MemTotal) }), esc(t('{a} GB free now', { a: gb(m.MemAvailable) })) + swap + '<br>' + esc(t('Limits promised: {p} GB (people, shared services and system)', { p: gb(z.promised_mb || 0) })))}
      ${meter('Processors', cpuPct, t('{n} cores', { n: c.cores || '?' }), esc(t('Load {a} · {b} · {c} (1, 5, 15 min)', { a: (c.load?.[0] ?? 0).toFixed(2), b: load5.toFixed(2), c: (c.load?.[2] ?? 0).toFixed(2) })) + (c.busy_pct != null ? ' · ' + esc(t('{p}% busy now', { p: c.busy_pct })) : '') + (c.model ? '<br>' + esc(c.model) : '') + '<br>' + esc(t('Limits promised: {n} CPUs', { n: +(z.cpus_promised || 0).toFixed(2) })))}
      ${d ? meter('Disk', diskPct, t('{f} GB free of {t}', { f: d.free_gb, t: d.total_gb }), esc(t('Images {i} GB · data {v} GB · build cache {c} GB', { i: d.images_gb ?? '?', v: d.volumes_gb ?? '?', c: d.cache_gb ?? '?' })) + (d.cleanable_gb >= 0.5 && !d.low ? `<br><button class="btn small" data-clean type="button">${esc(t('Free up space (about {n} GB)', { n: d.cleanable_gb }))}</button>` : '')) : ''}
    </div>
    <h3>${esc(t('Services'))}</h3>
    <div class="services">${(s.services || []).map(serviceRow).join('')}</div>
    <h3>${esc(t('Sizing'))}</h3>
    <ul class="checks">${(z.checks || []).map(k => `<li class="${k.level}"><span aria-hidden="true">${icon[k.level] || ''}</span> ${esc(t(k.text, k.vars || {}))}</li>`).join('')}
      ${z.room_for != null ? `<li class="info"><span aria-hidden="true">i</span> ${esc(t(z.room_for === 1 ? 'Room for about 1 more person at {mb} MB.' : 'Room for about {n} more people at {mb} MB each.', { n: z.room_for, mb: z.per_person_mb }))}</li>` : ''}</ul>`;
}

/** Above the tabs: the disk is nearly full, or a cleaning is running or has just ended. */
function renderDisk(j) {
  const box = $('#disk'), d = state?.server?.disk, mine = j?.kind === 'clean' && (j.state === 'running' || Date.now() / 1000 - (j.updated || 0) < 300);
  box.hidden = !mine && !d?.low;
  if (box.hidden) return;
  const step = mine ? (j.sentence ? t(j.sentence, j.vars || {}) : t(j.message || '')) : '';
  box.className = 'job ' + (mine ? j.state : 'failed');
  box.innerHTML = (mine ? `<b>${esc(t('Disk cleanup'))} · ${esc(t(j.state === 'running' ? 'in progress' : j.state))}</b><p>${esc(step)}</p>` : '')
    + (d?.low && !(mine && j.state === 'running') ? `<div class="row wrap"><p><b>${esc(t('The disk is nearly full: {f} GB free.', { f: d.free_gb }))}</b> ${esc(t('An update can need 5 GB, and a new service up to 6.5 GB.'))}</p><span class="spacer"></span>
      ${d.cleanable_gb >= 0.1 ? `<button class="btn primary" data-clean type="button">${esc(t('Free up space (about {n} GB)', { n: d.cleanable_gb }))}</button>` : `<span class="muted small">${esc(t('Nothing left to clean: add disk space, or turn a service off and free its disk.'))}</span>`}</div>` : '');
  box.querySelectorAll('[data-clean]').forEach(b => b.disabled = !!renderJob.running);
}
document.addEventListener('click', async e => {
  if (!e.target.closest('[data-clean]')) return;
  const v = await ask(t('Free up space?'), { ok: t('Free up space'), html: `<p>${esc(t('Removed: Docker\'s build cache, the images without a name that nothing uses, and the older versions of the assistant.'))}</p>
    <p>${esc(t('Kept: conversations, files, memory, backups, models and voices, the services, and the previous version (to go back to it).'))}</p>
    <p class="muted small">${esc(t('The assistants keep running. It takes a few minutes on a slow disk. If other software on this server builds Docker images, its next build will take longer.'))}</p>` });
  if (!v) return;
  try { await api('api/clean', {}); renderJob(await api('api/job')); } catch (err) { toast(err.message); }
});

/** One container's health in a few words: [level, text]. */
function healthWords(x) {
  if (x.disabled && x.state !== 'running') return ['muted', t('turned off')];
  if (x.state !== 'running') return ['off', t(x.state === 'missing' ? 'missing' : 'stopped')];
  if (x.health === 'unhealthy' || x.answers === false) return ['off', t('not answering')];
  if (x.health === 'starting') return ['warn', t('starting')];
  if (x.oom) return ['warn', t('stopped once for lack of memory')];
  if (x.failing) return ['warn', t('{n} failed checks', { n: x.failing })];
  return ['on', t('answering')];
}
function serviceRow(x) {
  const [lv, words] = healthWords(x);
  const ms = x.ms ?? x.check_ms;
  const bits = [ms != null && x.state === 'running' && x.name !== 'agent' ? t('{ms} ms', { ms }) : '', x.restarts ? t('{n} restarts', { n: x.restarts }) : '',
    x.mem_used_mb != null ? `${x.mem_used_mb} / ${x.mem_limit_mb || '?'} MB` : ''].filter(Boolean).join(' · ');
  return `<div class="svc"><b>${esc(x.name)}</b><span class="muted small">${esc(t(x.role))}</span><span class="pill ${lv}" title="${esc(x.check_error || x.error || '')}">${esc(words)}</span><span class="small">${esc(bits)}</span></div>`;
}

function renderPeople() {
  const box = $('#people'), list = state.instances;
  if (!list.length) { box.innerHTML = '<p class="muted">No one yet. Add the first person.</p>'; return; }
  box.innerHTML = '';
  for (const p of list) {
    const el = document.createElement('div'); el.className = 'person';
    el.innerHTML = `<div class="who"><b>${esc(p.name || p.id)}</b> <span class="muted">${esc(p.id)}${p.email ? ' · ' + esc(p.email) : ''}</span><br>
        <a href="${esc(p.url)}" target="_blank" rel="noopener" class="small">${esc(p.url)}</a>${p.links?.length ? `<br><span class="muted small">${esc(t('One sign-in with'))} <span class="no-i18n">${esc(p.links.map(id => list.find(x => x.id === id)?.name || id).join(', '))}</span></span>` : ''}</div>
      <div class="st"><span class="pill ${healthWords(p)[0]}" title="${esc(p.check_error || '')}">${esc(healthWords(p)[1])}</span>
        <div class="muted small">${esc([p.state === 'running' && p.check_ms != null ? t('checked in {ms} ms', { ms: p.check_ms }) : '', p.restarts ? t('{n} restarts', { n: p.restarts }) : '',
          p.oom && healthWords(p)[0] === 'off' ? t('stopped once for lack of memory') : ''].filter(Boolean).join(' · '))}</div></div>
      <div class="small"><div>${p.mem_used_mb != null ? p.mem_used_mb + ' MB' : '—'} <span class="muted">/ ${p.memory_mb} MB · ${p.cpus} CPU</span></div><div class="muted">${p.last_activity ? 'active ' + ago(p.last_activity) : (p.state === 'running' ? 'not used for hours' : '')}</div>
        <div class="muted">${p.client ? `${esc(t('client'))} <span class="no-i18n">${esc(p.client)}</span> · ` : ''}${p.without?.length ? esc(t('{n} features not included', { n: p.without.length })) + ' · ' : ''}${esc(t(p.sandbox ? 'sandbox on' : 'sandbox off'))}${p.sandbox_running != null && p.sandbox_running !== p.sandbox ? ' · ' + esc(t('applies when rebuilt')) : ''}</div>
        ${p.sandbox_works === false ? `<div class="warn">${esc(t('the sandbox cannot start on this server'))}${p.sandbox_apparmor ? ' (' + esc(t('run install-stack.sh once')) + ')' : ' (' + esc(t('see the FAQ, Several people on one server')) + ')'}${p.sandbox_error ? `: <span class="no-i18n">${esc(p.sandbox_error)}</span>` : ''}</div>` : ''}
        ${p.web_server === 'frankenphp' || (p.web_server_running && p.web_server_running !== p.web_server) ? `<div class="muted">${esc(t(p.web_server === 'frankenphp' ? 'web server: FrankenPHP' : 'web server: php -S'))}${p.web_server_running && p.web_server_running !== p.web_server ? ' · ' + esc(t('applies when rebuilt')) : ''}</div>` : ''}</div>
      <div class="acts"><select aria-label="Action"><option value="">Actions…</option>
        ${p.state === 'running' ? '<option value="restart">Restart</option><option value="stop">Stop</option>' : '<option value="start">Start</option>'}
        <option value="rename">Name and email…</option><option value="reset-password">New password (forgotten)</option><option value="reset-totp">Turn off two-step sign-in (lost phone)</option>
        ${list.length > 1 ? '<option value="links">Their other assistants (one sign-in)…</option>' : ''}
        <option value="offer">Profession, features and AI allowance…</option><option value="limits">Memory and CPU…</option><option value="signin">Sign-in…</option><option value="sandbox">Sandbox…</option><option value="web-server">Web server…</option><option value="doctor">Check (doctor)</option><option value="logs">Log</option><option value="backup">Back up now</option>
        <option value="recreate">Rebuild the container</option><option value="remove">Remove…</option></select></div>`;
    el.querySelector('select').onchange = e => { const a = e.target.value; e.target.value = ''; if (a) act(p, a); };
    box.append(el);
  }
}

async function act(p, a) {
  const run = async (body = {}) => { toast('Working…'); return api(`api/instances/${p.id}/${a}`, body); };
  try {
    if (a === 'reset-password') {
      if (!await ask(`New password for ${p.name || p.id}?`, { html: '<p>Their assistant restarts with a new password; every device signs in again. Their data is untouched.</p>', ok: 'Make a new password' })) return;
      const r = await run();
      await ask('New password', { html: `<p>Give it to ${esc(p.name || p.id)} (shown only now):</p><p class="secret"><code>${esc(r.password)}</code></p><p class="muted small">They can change it in Settings.</p>`, cancel: false });
    } else if (a === 'reset-totp') {
      if (!await ask('Turn off two-step sign-in?', { html: '<p>For a lost phone: every device is signed out, the passkeys stop working and no device gets notifications any more. They sign in with their password, then turn it on again in Settings. If the phone may be unlocked, give them a new password too.</p>', ok: 'Turn it off' })) return;
      await run(); toast('Two-step sign-in is off for ' + p.id);
    } else if (a === 'rename') {
      const v = await ask(t('Name and email of {id}', { id: p.id }), { ok: 'Apply (restarts it)',
        html: `<p>${esc(t('The name shows in their assistant switcher and on this page. Their linked assistants restart too, to show the new name.'))}</p>`,
        fields: [{ id: 'name', label: 'Name', value: p.name || '', placeholder: 'Alex — Work' }, { id: 'email', label: 'Email (for you)', type: 'email', value: p.email || '' }] });
      if (!v) return; await run({ name: v.name, email: v.email }); toast('Applied');
    } else if (a === 'limits') {
      const v = await ask(`Limits for ${p.id}`, { fields: [{ id: 'memory_mb', label: 'Memory (MB)', type: 'number', value: p.memory_mb }, { id: 'cpus', label: 'CPUs', type: 'number', value: p.cpus, attrs: ' step="0.25"' }], ok: 'Apply (restarts it)' });
      if (!v) return; await run({ memory_mb: +v.memory_mb, cpus: +v.cpus }); toast('Applied');
    } else if (a === 'offer') {
      const v = await ask(t('Profession, features and AI allowance of {id}', { id: p.name || p.id }), { ok: 'Save',
        html: `<p>${esc(t('The profession chooses the features, starting settings and words this person begins with; they can change it. The allowance is the AI you give them each month: they see how much is left, cannot raise it, and the assistant stops answering when it is used up. Empty: no allowance, they bring their own AI.'))}</p>
          <p>${esc(t('Untick a feature that is not part of their offer: their assistant refuses it, and they cannot turn it on.'))}</p>
          <p class="muted small">${esc(t('The change applies when the assistant is made again: Rebuild the container, or the next update.'))}</p>${p.client ? `<p class="warn">${esc(t('This assistant comes from a client\'s file: change the file too, or the next deployment puts back what it says.'))}</p>` : ''}`,
        fields: [{ id: 'trade', type: 'select', label: 'Profession', value: p.trade || '', options: Object.entries(state.trades || {}) },
          { id: 'ai', type: 'number', label: 'AI allowance ($ per month, list prices)', value: p.ai_monthly || '', attrs: ' min="0" step="1"' },
          ...Object.entries(state.features || {}).map(([f, name]) => ({ id: 'w-' + f, type: 'checkbox', value: !(p.without || []).includes(f), label: esc(t(name)) }))] });
      if (!v) return; await run({ trade: v.trade, ai_monthly: +v.ai || 0, without: Object.keys(state.features || {}).filter(f => !v['w-' + f]) }); toast(t('Saved. It applies when the container is rebuilt.'));
    } else if (a === 'signin') { // 1.249.0: a code by email, how long a sign-in lasts (FleetSignin)
      const missing = !state.settings.mail?.host ? t('This server has no mail account yet: the code is asked for once it has one.') : !p.email ? t('This person has no email address: add it with Name and email first.') : '';
      const v = await ask(t('Sign-in of {id}', { id: p.name || p.id }), { ok: 'Save and restart',
        html: `<p>${esc(t('With the code by email, a browser the assistant does not know must give, after the password, a 6-digit code sent to {email}. A passkey or an authenticator app stands for it.', { email: p.email || '…' }))}</p>
          ${missing ? `<p class="warn">${esc(missing)}</p>` : ''}
          <p class="muted small">${esc(t('The assistant restarts to take the change; with the code by email newly on, its devices sign in again.'))}</p>${p.client ? `<p class="warn">${esc(t('This assistant comes from a client\'s file: change the file too, or the next deployment puts back what it says.'))}</p>` : ''}`,
        fields: [{ id: 'code', type: 'checkbox', value: !!p.signin?.email_code, label: esc(t('Code by email')) },
          { id: 'hours', type: 'select', label: 'Sign in again after', value: String(p.signin?.session_hours ?? 0), options: Object.entries(state.signin?.session_hours || {}) },
          { id: 'trust', type: 'select', label: 'Ask a known browser for the emailed code again after', value: String(p.signin?.trust_days ?? 30), options: Object.entries(state.signin?.trust_days || {}) }] });
      if (!v) return; await run({ signin: { email_code: v.code, session_hours: +v.hours, ...(v.code && { trust_days: +v.trust }) } }); toast(t('Saved.'));
    } else if (a === 'sandbox') {
      const v = await ask(t('Sandbox of {id}', { id: p.name || p.id }), { ok: 'Save',
        html: `<p>${esc(t('On, the assistant can use the sandboxed shell and local connectors; the cost is a weaker kernel boundary for its container (no AppArmor profile, a seccomp profile that allows the sandbox, its own /proc).'))}</p>
          <p class="muted small">${esc(t('The change applies when the assistant is made again: Rebuild the container, or the next update.'))}</p>`,
        fields: [{ id: 'on', type: 'checkbox', value: !!p.sandbox, label: esc(t('Sandbox on for this assistant')) }] });
      if (!v) return; await run({ on: v.on }); toast(t('Saved. It applies when the container is rebuilt.'));
    } else if (a === 'web-server') {
      const v = await ask(t('Web server of {id}', { id: p.name || p.id }), { ok: 'Save',
        html: `<p>${esc(t('FrankenPHP serves the assistant with threads instead of php -S processes. Off, the assistant goes back to php -S.'))}</p>
          <p class="muted small">${esc(t('The change applies when the assistant is made again: Rebuild the container, or the next update.'))}</p>`,
        fields: [{ id: 'fp', type: 'checkbox', value: p.web_server === 'frankenphp', label: esc(t('FrankenPHP for this assistant')) }] });
      if (!v) return; await run({ server: v.fp ? 'frankenphp' : 'php' }); toast(t('Saved. It applies when the container is rebuilt.'));
    } else if (a === 'links') {
      const others = state.instances.filter(x => x.id !== p.id);
      const v = await ask(t('Assistants {name} opens without signing in again', { name: p.name || p.id }), { ok: 'Apply (restarts them)',
        html: `<p>${esc(t('For one person with several assistants (work and private, say): signed in to one, they open the others from its menu. Links go both ways.'))}</p>`,
        fields: others.map(x => ({ id: 'l-' + x.id, type: 'checkbox', value: (p.links || []).includes(x.id), label: `<span class="no-i18n">${esc(x.name || x.id)}</span> <span class="muted no-i18n">${esc(x.id)}</span>` })) });
      if (!v) return;
      await run({ links: others.filter(x => v['l-' + x.id]).map(x => x.id) }); toast('Applied');
    } else if (a === 'logs') {
      for (let all = false; ; all = true) { // errors and warnings first; every request line on demand
        const r = await run({ all });
        const html = `<p class="muted small">${all ? t('Last 500 lines, requests included.') : t('Errors, warnings and failed requests (the latest at the bottom).')}</p><pre class="out logs">${esc(r.text || t('Nothing logged.'))}</pre>`;
        const shown = ask(t('Log of {id}', { id: p.id }), { html, ok: all ? 'OK' : t('Show every line'), cancel: !all });
        $('#dlg-body pre.logs').scrollTop = 1e9; // the latest at the bottom, in view
        const go = await shown;
        if (all || !go) break;
      }
    } else if (a === 'doctor' || a === 'backup') {
      const r = await run();
      await ask(a === 'doctor' ? `Check of ${p.id}` : 'Backup', { html: `<pre class="out">${esc(r.text)}</pre>`, cancel: false });
    } else if (a === 'remove') {
      const v = await ask(`Remove ${p.name || p.id}?`, { danger: true, ok: 'Remove',
        html: '<p>Their assistant stops and disappears from the server.</p>',
        fields: [{ id: 'delete_data', label: '<b>Also delete their data</b> (conversations, library, memory, keys). Cannot be undone. Unticked, the data stays on the server and the person can be added back with the same identifier.', type: 'checkbox' },
                 { id: 'confirm', label: `Type <b>${esc(p.id)}</b> to confirm`, placeholder: p.id }] });
      if (!v) return; await run(v); toast(p.id + ' removed');
    } else if (a === 'stop' || a === 'recreate') {
      if (!await ask(a === 'stop' ? `Stop ${p.id}?` : `Rebuild ${p.id}'s container?`, { html: a === 'stop' ? '<p>Their assistant will be unreachable (and its reminders paused) until you start it again.</p>' : '<p>Made again from the current image and settings. Their data is kept.</p>' })) return;
      await run(); toast('Done');
    } else { await run(); toast('Done'); }
  } catch (e) { toast(e.message); }
  load().catch(() => {});
}

/** A new assistant. The server refuses an identifier whose former person left their data (409): the administrator says whose it is. */
async function create(v) {
  try { return await api('api/instances', v); }
  catch (e) {
    if (e.status !== 409) throw e;
    const same = await ask(t('Is {id} the same person as before?', { id: v.id }), { danger: true, ok: t('Yes, give them this data'),
      html: `<p>${esc(t('This server still holds the data of a former {id}: conversations, files, memory and keys. Accept only for the same person; for anyone else, cancel and choose another identifier.', { id: v.id }))}</p>` });
    return same && api('api/instances', { ...v, kept_data: true });
  }
}

$('#new-btn').onclick = async () => {
  const st = state.settings;
  const v = await ask('New person', { ok: 'Create', fields: [
    { id: 'id', label: 'Identifier (in their address: lower case, e.g. alice)', placeholder: 'alice', attrs: ' pattern="[a-z][a-z0-9-]{1,29}" required' },
    { id: 'name', label: 'Name', placeholder: 'Alice Martin' }, { id: 'email', label: 'Email (for you)', type: 'email' },
    { id: 'memory_mb', label: 'Memory (MB)', type: 'number', value: st.memory_mb }, { id: 'cpus', label: 'CPUs', type: 'number', value: st.cpus, attrs: ' step="0.25"' }] });
  if (!v) return;
  try {
    toast('Creating… (a few seconds)');
    const r = await create({ ...v, memory_mb: +v.memory_mb, cpus: +v.cpus });
    if (!r) return;
    await ask(`${v.name || v.id}'s assistant is ready`, { cancel: false, html: `<p>Send them:</p><p>Address: <a href="${esc(r.url)}" target="_blank">${esc(r.url)}</a></p><p class="secret">Password: <code>${esc(r.password)}</code></p>
      <p class="muted small">Shown only now. They add their own API keys in Settings (their costs are theirs), and can change the password and turn on two-step sign-in there.</p>` });
    load();
  } catch (e) { toast(e.message); }
};

$('#transfer-btn').onclick = async () => {
  const v = await ask('Bring an assistant from another server', { ok: 'Copy', html: `<p>On the old server, in that assistant: <b>Settings → Move to another server → Create a transfer code</b>.
    Everything comes: conversations, memory, skills, library, tasks, settings and keys, password.</p>
    <p class="muted small">A test copy stays paused (no channels, no routines) so that the two never answer the same messages; copy again as often as you like
    (a new code each time), an existing identifier gets the fresh copy. The final copy pauses the old one instead.</p>`, fields: [
    { id: 'source', label: 'Address of the old assistant', placeholder: 'https://old.example.com/fred', attrs: ' type="url" pattern="https://.+" required' },
    { id: 'code', label: 'Transfer code', placeholder: 'tx-…', attrs: ' required pattern="tx-[0-9a-f]{40}"' },
    { id: 'id', label: 'Identifier here (lower case, e.g. fred)', placeholder: 'fred', attrs: ' pattern="[a-z][a-z0-9-]{1,29}" required' },
    { id: 'name', label: 'Name', placeholder: 'Frédéric' },
    { id: 'final', label: '<b>Final move</b>: this becomes the assistant, the old one is paused and points here', type: 'checkbox' }] });
  if (!v) return;
  try { await api('api/transfer', v); document.querySelector('[data-tab=update]').click(); renderJob(await api('api/job')); } catch (e) { toast(e.message); }
};

// ---- services ----
const mb = n => n >= 1000 ? t('{n} GB', { n: (n / 1024).toLocaleString(LOCALE, { maximumFractionDigits: 1 }) }) : t('{n} MB', { n });
const picked = {}; // a model chosen in a card and not applied yet: kept when the page refreshes itself
/** The optional services: what each does, what it costs, and one button to turn it on or off. */
function renderServices() {
  const box = $('#svc-list'), list = state.server.optional, m = state.server.memory_mb || {}, d = state.server.disk;
  if (box.contains(document.activeElement) && document.activeElement.tagName === 'SELECT') return; // a choice being made
  if (!list) { box.innerHTML = `<p class="warn">${esc(t('The services need this update on the agent: run the update, then come back.'))}</p>`; return; }
  $('#svc-free').textContent = m.MemTotal ? t('Free on this server now: {m} of memory, {d} of disk.', { m: mb(m.MemAvailable), d: d ? mb(Math.round(d.free_gb * 1e9 / 1048576)) : '?' }) : '';
  box.innerHTML = list.map(x => {
    const bad = x.on && !['ready', 'running'].includes(x.state);
    const cost = [x.memory_mb ? t('memory: up to {n}, all the time', { n: mb(x.memory_mb) }) : t('memory: only while it works'), t('disk: {n}', { n: mb(x.disk_mb) }) + (x.downloaded && !x.on ? ' (' + t('already downloaded') + ')' : '')];
    const sel = picked[x.id] || x.model;
    const have = x.id === 'ollama' ? (state.server.ollama_models || []).map(o => o.name + (o.size ? ` (${o.size})` : '')) : [];
    const pick = x.choices ? `<div class="row wrap pick"><label class="inline">${esc(t('Model'))}<select data-model>${x.choices.map(c => `<option value="${esc(c.id)}"${c.id === sel ? ' selected' : ''}>${esc(t(c.label))}</option>`).join('')}</select></label>
      ${x.on ? `<button class="btn" data-act="on" type="button">${esc(t('Use this model'))}</button>` : ''}${x.on && x.id === 'ollama' ? `<button class="btn" data-act="pull" type="button">${esc(t('Only download it'))}</button>` : ''}</div>
      ${have.length ? `<p class="muted small">${esc(t('Downloaded: {list}. People can pick any of them in their Settings.', { list: have.join(', ') }))}</p>` : ''}` : '';
    return `<article class="svc-card" data-id="${esc(x.id)}"><div class="row wrap"><h3>${esc(t(x.name))}</h3><span class="muted small no-i18n">${esc(x.by)}</span>
        <span class="pill ${bad ? 'warn' : x.on ? 'on' : ''}">${esc(t(bad ? 'stopped' : x.on ? 'on' : 'off'))}</span><span class="spacer"></span>
        ${bad ? `<button class="btn primary" data-act="on" type="button">${esc(t('Start it again'))}</button>` : ''}
        <button class="btn${x.on ? '' : ' primary'}" data-act="${x.on ? 'off' : 'on'}" type="button" aria-label="${esc(t(x.on ? 'Turn off: {name}' : 'Turn on: {name}', { name: t(x.name) }))}">${esc(t(x.on ? 'Turn off' : 'Turn on'))}</button></div>
      <p>${esc(t(x.what))}</p><p class="muted small">${esc(cost.join(' · '))}</p>${pick}</article>`;
  }).join('');
  box.querySelectorAll('button, select').forEach(b => b.disabled = !!renderJob.running);
}
$('#svc-list').onclick = async e => {
  const b = e.target.closest('button[data-act]'); if (!b) return;
  const card = b.closest('[data-id]');
  if (b.dataset.act !== 'pull') return turn(card.dataset.id, b.dataset.act === 'on');
  try { await api('api/pull-model', { model: card.querySelector('[data-model]').value }); renderJob(await api('api/job')); } catch (err) { toast(err.message); }
};
$('#svc-list').onchange = e => { picked[e.target.closest('[data-id]').dataset.id] = e.target.value; };
async function turn(id, on) {
  const x = state.server.optional.find(s => s.id === id), m = state.server.memory_mb || {}, d = state.server.disk, name = t(x.name);
  const model = $(`#svc-list [data-id="${id}"] [data-model]`)?.value || '', choice = x.choices?.find(c => c.id === model);
  const notes = [], fields = [];
  if (on) {
    notes.push(t('The server downloads what it needs ({n} at most) and starts it. You can close this page meanwhile.', { n: mb(x.disk_mb) }));
    const free = m.MemAvailable || 0, need = x.on ? 0 : x.memory_mb;
    if (need && free < need + 512) notes.push('!' + t('Memory is short: {free} free for {need} needed. The server may slow down, or stop an assistant. Turn another service off first, or add memory.', { free: mb(free), need: mb(need) }));
    if (!x.downloaded && d && d.free_gb * 953 < x.disk_mb + 2048) notes.push('!' + t('The disk is short: what nothing uses is removed first, and the service is refused if that is not enough.'));
    const low = choice?.person_mb ? state.instances.filter(p => p.memory_mb < choice.person_mb) : [];
    if (low.length) fields.push({ id: 'raise', type: 'checkbox', value: true, label: esc(t('Give {n} of memory to {who}: this model needs it while it transcribes', { n: mb(choice.person_mb), who: low.map(p => p.name || p.id).join(', ') })) });
  } else {
    notes.push(t(id === 'ollama' ? 'Assistants search by words only, or with the online service each person chose in their Settings.' : id === 'whisper' ? 'Recordings then need an online service (each person\'s Settings). In a Confidential space, they are no longer transcribed.' : id === 'voice' ? 'Talia then speaks with the voice of the phone or computer.' : id === 'collabora' ? 'Files stay as they are, but can no longer be edited in the browser. Close open documents first.' : 'Forecasts then use the simpler built-in method.'));
    if (id !== 'ollama') fields.push({ id: 'delete', type: 'checkbox', value: false, label: esc(t('Also free the disk ({n}). It is downloaded again if you turn the service back on.', { n: mb(x.disk_mb) })) });
  }
  notes.push(t('Each assistant restarts for a few seconds: an answer being written is interrupted.'));
  const v = await ask(t(on ? (x.on ? 'Apply to {name}?' : 'Turn on {name}?') : 'Turn off {name}?', { name }), { ok: t(on ? (x.on ? 'Apply' : 'Turn on') : 'Turn off'), fields,
    html: notes.map(n => n[0] === '!' ? `<p class="warn">${esc(n.slice(1))}</p>` : `<p>${esc(n)}</p>`).join('') });
  if (!v) return;
  try { await api('api/service', { id, on, model, ...v }); delete picked[id]; renderJob(await api('api/job')); } catch (e) { toast(e.message); }
}

// ---- updates ----
function renderJob(j) {
  const svc = ['service', 'pull-model'].includes(j?.kind), box = $(svc ? '#svc-job' : '#job');
  $(svc ? '#job' : '#svc-job').hidden = true;
  renderJob.running = j?.state === 'running';
  document.querySelectorAll('#svc-list button, #svc-list select, [data-clean]').forEach(b => b.disabled = renderJob.running);
  renderDisk(j);
  if (!j || j.state === 'none') { box.hidden = true; return; }
  box.hidden = j.kind === 'clean'; // shown above the tabs
  box.className = 'job ' + j.state;
  const step = j.sentence ? t(j.sentence, j.vars || {}) : j.message || '';
  if (svc) box.innerHTML = `<b>${esc(t((state.server.optional || []).find(x => x.id === (j.service || 'ollama'))?.name || 'Service'))} · ${esc(t(j.state === 'running' ? 'in progress' : j.state))}</b><p>${esc(step)}</p>`;
  else box.innerHTML = `<b>${esc({ update: 'Update', rollback: 'Back to the previous version', 'pull-model': 'Model download', transfer: 'Copy from another server' }[j.kind] || j.kind)}: ${esc(j.state === 'running' ? 'in progress' : j.state)}</b><p>${esc(j.message || '')}</p>`
    + (j.log?.length ? `<pre class="out">${esc(j.log.join('\n'))}</pre>` : '');
  $('#update-btn').disabled = $('#rollback-btn').disabled = j.state === 'running';
  clearTimeout(renderJob.t);
  if (j.state === 'running') renderJob.t = setTimeout(async () => { try { const n = await api('api/job'); renderJob(n); if ((svc || n.kind === 'clean') && n.state !== 'running') await load(); } catch { renderJob.t = setTimeout(() => load().catch(() => {}), 5000); } }, 3000);
}
/** 1.238.0: updates installed at night: the box, who is told, and how the last one went. An older agent has none of it. */
async function loadNight() {
  const box = $('#night'), s = state.settings; let d;
  try { d = await api('api/night'); } catch { box.hidden = true; return; }
  box.hidden = false;
  const people = state.instances, tell = $('#night-tell');
  $('#night-on').checked = !!s.auto_update;
  tell.innerHTML = people.map(p => `<option value="${esc(p.id)}">${esc(p.name || p.id)}</option>`).join('') + `<option value="">${esc(t('nobody'))}</option>`;
  tell.value = s.auto_update ? s.auto_update_tell : people[0]?.id || '';
  const l = d.last, p = $('#night-last'); p.hidden = !l; p.className = l && !l.ok ? 'err small' : 'small';
  if (l) p.textContent = l.ok ? t('Last night update: {v} installed ({when}).', { v: l.to, when: when(l.at) }) : t('Last night update: {v} was not installed ({when}). {why}', { v: l.to, when: when(l.at), why: l.why });
}
$('#night-on').onchange = $('#night-tell').onchange = async e => {
  try {
    const r = await api('api/settings', { auto_update: $('#night-on').checked, auto_update_tell: $('#night-tell').value, auto_update_tz: Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC' });
    state.settings = r.settings; toast(t('Saved.'));
  } catch (err) { toast(err.message); if (e.target.type === 'checkbox') e.target.checked = !e.target.checked; }
};
/** Whether the branch has a newer version than the one running, and what changes. */
async function checkUpdate() {
  const msg = $('#latest-msg'), ch = $('#latest-changes'), branch = $('#branch').value.trim() || 'main';
  checkUpdate.at = Date.now();
  msg.textContent = t('Looking for a new version on {branch}…', { branch }); $('#check-btn').disabled = true;
  try {
    const r = await api('api/check-update?branch=' + encodeURIComponent(branch)), l = r.latest || {};
    const what = (l.number ? t('Version {v}', { v: l.number }) : l.sha?.slice(0, 7)) + ' (' + when(Date.parse(l.date) / 1000) + (l.subject ? ' · ' + l.subject : '') + ')';
    msg.textContent = r.new ? t('New on {branch}: {what}.', { branch, what }) : t('Up to date with {branch}: {what}.', { branch, what });
    msg.className = r.new ? 'new' : 'muted small';
    $('#update-btn').classList.toggle('pulse', !!r.new);
    ch.hidden = !(r.new && r.changes); ch.querySelector('pre').textContent = r.changes || ''; ch.open = !!r.new;
  } catch (e) { msg.textContent = t('Could not check: {e}', { e: e.message }); msg.className = 'err small'; }
  $('#check-btn').disabled = false;
}
$('#check-btn').onclick = () => checkUpdate();
$('#update-btn').onclick = async () => {
  if (!await ask('Update everyone?', { html: `<p>Builds branch <b>${esc($('#branch').value)}</b> (several minutes), then restarts each assistant on it, one by one.</p>`, ok: 'Update' })) return;
  try { await api('api/update', { branch: $('#branch').value.trim() || 'main' }); renderJob(await api('api/job')); } catch (e) { toast(e.message); }
};
$('#rollback-btn').onclick = async () => {
  if (!await ask('Go back to the previous version?', { ok: 'Go back' })) return;
  try { await api('api/rollback', {}); renderJob(await api('api/job')); } catch (e) { toast(e.message); }
};

// ---- settings ----
function renderSettings() {
  const s = state.settings;
  if (document.activeElement?.closest('#settings')) return; // don't overwrite what is being typed
  $('#st-domain').value = s.domain; document.querySelectorAll('[name=mode]').forEach(r => r.checked = r.value === s.mode);
  $('#st-mem').value = s.memory_mb; $('#st-cpus').value = s.cpus;
  $('#st-gid').value = s.google_client_id; $('#st-authserv').value = s.email_authserv || '';
  $('#st-eu').value = s.eu_provider || ''; $('#st-eu-url').value = s.eu_url || ''; $('#st-eu-only').checked = !!s.eu_only; $('#st-eu-mode').value = s.eu_lock_mode || 'enforce'; $('#st-eu-hosts').value = (s.eu_lock_hosts || '').split(',').filter(Boolean).join(', ');
  $('#st-gsecret').placeholder = t(s.google_client_secret ? 'unchanged' : 'not set'); $('#st-eu-key').placeholder = t(s.eu_key ? 'unchanged' : 'not set');
  $('#st-redirects').textContent = state.instances.map(p => p.url + 'api/google/callback').join('\n') || '(add people first)';
}
$('#settings').onsubmit = async e => {
  e.preventDefault();
  const body = { domain: $('#st-domain').value.trim(), mode: document.querySelector('[name=mode]:checked')?.value, memory_mb: +$('#st-mem').value, cpus: +$('#st-cpus').value,
    google_client_id: $('#st-gid').value.trim(), email_authserv: $('#st-authserv').value.trim(),
    eu_provider: $('#st-eu').value, eu_url: $('#st-eu-url').value.trim(), eu_only: $('#st-eu-only').checked, eu_lock_mode: $('#st-eu-mode').value, eu_lock_hosts: $('#st-eu-hosts').value.trim() };
  if ($('#st-gsecret').value) body.google_client_secret = $('#st-gsecret').value;
  if ($('#st-eu-key').value) body.eu_key = $('#st-eu-key').value.trim();
  $('#st-msg').textContent = 'Saving…';
  try { const r = await api('api/settings', body); $('#st-msg').textContent = r.recreated ? 'Saved; the assistants were restarted.' : 'Saved.'; $('#st-gsecret').value = $('#st-eu-key').value = ''; document.activeElement.blur(); load(); }
  catch (err) { $('#st-msg').textContent = err.message; }
};
// ---- security ----
$('#ips').onsubmit = async e => { e.preventDefault(); try { const r = await api('api/allow-ips', { list: $('#ips-list').value }); $('#ips-msg').textContent = t('Saved.'); proxyWarning(r.proxy_entries); } catch (err) { $('#ips-msg').textContent = err.message; } };
$('#pw').onsubmit = async e => {
  e.preventDefault();
  try { await api('api/password', { current: $('#pw-cur').value, new: $('#pw-new').value, code: $('#pw-code').value }); $('#pw-msg').textContent = 'Changed: sign in again.'; setTimeout(() => location.reload(), 1500); }
  catch (err) { $('#pw-msg').textContent = err.message; }
};
async function loadAudit() {
  const { entries } = await api('api/audit');
  $('#audit').innerHTML = entries.length ? entries.map(a => `<div><span class="muted">${when(a.ts)}</span> <b>${esc(a.what)}</b> ${esc(a.id || '')} <span class="muted small">${esc(a.ip)}</span></div>`).join('') : '<p class="muted">Nothing yet.</p>';
}

// ---- store ----
/** What a submission or published app holds, to read before deciding: everything escaped, nothing runs here. */
function storeDetails(kind, it) {
  if (!it) return '';
  if (kind === 'asset' && it.mime && it.data) { // a binary asset waiting for review: show the image, not its base64
    const copy = { ...it }; delete copy.data;
    return `<img class="asset-preview" src="data:${esc(it.mime)};base64,${it.data.replace(/[^A-Za-z0-9+/=]/g, '')}" alt="${esc(it.filename || '')}" style="max-width:240px;max-height:240px;display:block;margin:.4rem 0;border-radius:6px">
      <details><summary>${esc(t('Details'))}</summary><pre class="out">${esc(JSON.stringify(copy, null, 2))}</pre></details>`;
  }
  if (kind !== 'app') return `<details><summary>${esc(t('Details'))}</summary><pre class="out">${esc(JSON.stringify(it, null, 2))}</pre></details>`;
  const src = (it.sources || []).map(x => `<li>${esc(x.name)} <span class="muted small">${esc(x.type)} ${esc(x.url || x.path || [x.server, x.tool].filter(Boolean).join(' → ') || x.folder || '')}</span></li>`).join('');
  const conn = Object.entries(it.connectors || {}).map(([n, r]) => `<li>${esc(n)} <span class="muted small">${esc(r.github || r.url || t('installed by hand'))}</span></li>`).join('');
  return `<details><summary>${esc(t('Code, sources and connectors'))}</summary>
    ${src ? `<h4>${esc(t('Sources'))}</h4><ul>${src}</ul>` : ''}${conn ? `<h4>${esc(t('Connectors'))}</h4><ul>${conn}</ul>` : ''}
    <h4>HTML</h4><pre class="out">${esc(it.html)}</pre><h4>Script</h4><pre class="out">${esc(it.script)}</pre></details>`;
}
async function loadStore() {
  let d;
  try { d = await api('api/store'); } catch (e) { $('#store-note').innerHTML = `<p class="err">${esc(e.message)}</p>`; return; }
  $('#store-note').innerHTML = !d.available ? `<p class="warn">${esc(t('The store needs this update on the agent: run the update, then come back.'))}</p>`
    : d.writable === false ? `<p class="warn">${esc(t('The store volume is not writable by the agent: run install-stack.sh once.'))}</p>`
    : `<p class="muted small">${esc(t('Assistants see the store once they run this version (after the update, or Recreate).'))}</p>`;
  const subs = d.submissions || [], pend = subs.filter(x => x.status === 'pending'), done = subs.filter(x => x.status !== 'pending').reverse().slice(0, 30);
  const kindWord = k => t(k === 'app' ? 'App' : k === 'role' ? 'Role' : k === 'asset' ? 'Asset' : 'Connector');
  $('#store-pending').innerHTML = pend.length ? pend.map(x => `<div class="card" data-id="${esc(x.id)}">
      <div class="row"><b>${esc(x.name)}</b><span class="pill">${esc(kindWord(x.kind))}</span>${x.replaces ? `<span class="pill warn">${esc(t('new version'))}</span>` : ''}<span class="spacer"></span><span class="muted small">${esc(x.who)}${x.space ? ' · ' + esc(x.space) : ''} · ${when(x.at)}</span></div>
      ${x.note ? `<p>${esc(x.note)}</p>` : ''}${x.error ? `<p class="err">${esc(t('Cannot be published:'))} ${esc(x.error)}</p>` : ''}
      ${storeDetails(x.kind, x.item)}
      <div class="row"><span class="spacer"></span><button class="btn" data-act="reject">${esc(t('Reject'))}</button>${x.item ? `<button class="btn primary" data-act="approve">${esc(t('Approve'))}</button>` : ''}</div></div>`).join('')
    : `<p class="muted">${esc(t('Nothing waits for review.'))}</p>`;
  const items = [...(d.catalog.apps || []).map(a => ({ ...a, kind: 'app' })), ...(d.catalog.connectors || []).map(c => ({ ...c, kind: 'connector' })), ...(d.catalog.roles || []).map(r => ({ ...r, kind: 'role' })), ...(d.catalog.assets || []).map(a => ({ ...a, kind: 'asset' }))];
  $('#store-items').innerHTML = items.length ? items.map(x => `<div class="card" data-id="${esc(x.id)}">
      <div class="row"><b>${esc((x.icon ? x.icon + ' ' : '') + x.name)}</b><span class="pill">${esc(kindWord(x.kind))}</span><span class="muted small">v${esc(x.version)} · ${when(x.at)}${x.by && x.by.who ? ' · ' + esc(x.by.who) + (x.by.space ? ' (' + esc(x.by.space) + ')' : '') : ''}</span><span class="spacer"></span><button class="btn danger" data-act="remove">${esc(t('Remove'))}</button></div>
      ${x.description ? `<p class="muted">${esc(x.description)}</p>` : ''}${storeDetails(x.kind, x.kind === 'app' ? x.package : x)}</div>`).join('')
    : `<p class="muted">${esc(t('The store is empty.'))}</p>`;
  $('#store-done').innerHTML = done.length ? done.map(x => `<div><span class="muted">${when(x.decided)}</span> <b>${esc(x.name)}</b> <span class="pill ${x.status === 'approved' ? 'on' : 'off'}">${esc(t(x.status === 'approved' ? 'Approved' : 'Rejected'))}</span> <span class="muted small">${esc(x.who)}${x.reason ? ' · ' + esc(x.reason) : ''}</span></div>`).join('')
    : `<p class="muted">${esc(t('Nothing yet.'))}</p>`;
}
$('#store-pending').onclick = async e => {
  const b = e.target.closest('button[data-act]'); if (!b) return;
  const id = b.closest('[data-id]').dataset.id, approve = b.dataset.act === 'approve';
  const v = await ask(approve ? t('Publish to the store') : t('Reject'), { fields: [{ id: 'note', label: t(approve ? 'A word for the person (optional)' : 'Why (the person sees it)') }], ok: t(approve ? 'Approve' : 'Reject'), danger: !approve });
  if (!v) return;
  try { await api('api/store/decide', { id, approve, note: v.note }); toast(t(approve ? 'Published.' : 'Rejected.')); } catch (err) { toast(err.message); }
  loadStore();
};
$('#store-items').onclick = async e => {
  const b = e.target.closest('button[data-act=remove]'); if (!b) return;
  if (!await ask(t('Remove from the store'), { html: `<p>${esc(t('Assistants that installed it keep their copy.'))}</p>`, ok: t('Remove'), danger: true })) return;
  try { await api('api/store/remove', { id: b.closest('[data-id]').dataset.id }); } catch (err) { toast(err.message); }
  loadStore();
};
$('#store-file').onchange = async e => {
  const f = e.target.files[0]; e.target.value = ''; if (!f) return;
  try { await api('api/store/add', { kind: 'app', data: JSON.parse(await f.text()) }); toast(t('Published.')); } catch (err) { toast(err instanceof SyntaxError ? t('This is not a Talixio app (.talixio-app.json).') : err.message); }
  loadStore();
};
$('#store-add-faq').onclick = async () => {
  try { const r = await api('api/store/add-faq', {}); toast(t('{n} connector(s) added.', { n: r.added })); } catch (err) { toast(err.message); }
  loadStore();
};
$('#store-add-conn').onclick = async () => {
  const v = await ask(t('Add a connector'), { html: `<p class="muted small">${esc(t('From a GitHub repository, or an https address (header names only: each person fills in their own values).'))}</p>`,
    fields: [{ id: 'name', label: t('Name') }, { id: 'description', label: t('What it does') }, { id: 'src', label: t('GitHub repository or https address'), placeholder: 'https://' }, { id: 'headers', label: t('Header names (comma-separated, optional)'), placeholder: 'Authorization' }], ok: t('Publish') });
  if (!v) return;
  const data = { name: v.name, description: v.description, headers: v.headers.split(/[\s,]+/).filter(Boolean) };
  data[/^https:\/\/(www\.)?github\.com\//i.test(v.src) ? 'github' : 'url'] = v.src;
  try { await api('api/store/add', { kind: 'connector', data }); toast(t('Published.')); } catch (err) { toast(err.message); }
  loadStore();
};

showGate().catch(e => { document.body.textContent = e.message; });
