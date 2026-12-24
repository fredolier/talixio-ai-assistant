// The settings page: sections, one Save, search.

// ---- settings page: sections, one Save for everything, search ----
const SET_SECTIONS = [
  ['essentials', 'Essentials', 'M12 3l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.4 6.8 19.1l1-5.8L3.5 9.2l5.9-.9z'],
  ['model', 'Model and budget', 'M9 3v3M15 3v3M9 18v3M15 18v3M3 9h3M3 15h3M18 9h3M18 15h3M6 6h12v12H6zM10 10h4v4h-4z'],
  ['channels', 'Channels', 'M4 5h16v11H8l-4 4z'],
  ['accounts', 'Connected accounts', 'M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1'],
  ['assistants', 'Other assistants', 'M8 10a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM16 12a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM2 20c0-3 2.5-5 6-5s6 2 6 5M14 20c0-2 1.5-3.5 4-3.5s4 1.5 4 3.5'],
  ['library', 'Library and memory', 'M4 4h5v16H4zM10 4h5v16h-5zM16 5l4 1-3 14-4-1'],
  ['learning', 'Learning', 'M12 3a6 6 0 0 0-3.5 10.9V17h7v-3.1A6 6 0 0 0 12 3zM9.5 20h5M10.5 22.5h3'],
  ['security', 'Security', 'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z'],
  ['system', 'System', 'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M5 19l2-2M17 7l2-2'],
];
/** Old links (#settings/brain, #settings/memory…) and names used in messages: which section they mean. */
const SET_ALIAS = { brain: 'model', budget: 'model', memory: 'library', search: 'library', mind: 'learning', learn: 'learning', skills: 'learning', graph: 'learning', connectors: 'accounts', google: 'accounts', calendar: 'accounts',
  spotify: 'accounts', legifrance: 'accounts', mcp: 'accounts', mailbox: 'accounts', notify: 'channels', update: 'system', backups: 'system', totp: 'security' };
/** Fields only useful with a given choice; shown anyway once they hold a value. */
const SHOW_IF = {
  ANTHROPIC_API_KEY: ['TALIXIO_PROVIDER', ['anthropic']], CLAUDE_CODE_OAUTH_TOKEN: ['TALIXIO_PROVIDER', ['claude-code']],
  OPENAI_API_KEY: ['TALIXIO_PROVIDER', ['openai']], OPENAI_BASE_URL: ['TALIXIO_PROVIDER', ['openai']],
  TALIXIO_SOVEREIGN: ['TALIXIO_PROVIDER', ['sovereign']], TALIXIO_SOVEREIGN_KEY: ['TALIXIO_PROVIDER', ['sovereign']], TALIXIO_SOVEREIGN_URL: ['TALIXIO_PROVIDER', ['sovereign']],
  BRAVE_API_KEY: ['TALIXIO_SEARCH', ['brave']], TAVILY_API_KEY: ['TALIXIO_SEARCH', ['tavily']], SEARXNG_URL: ['TALIXIO_SEARCH', ['searxng']],
};
state.setInfo = {};
const setFields = () => (state.setGroups || []).flatMap(g => g.fields);
const fold = s => (s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
function setSection() {
  const p = location.hash.split('/')[1] || '';
  const id = SET_ALIAS[p] || p;
  return SET_SECTIONS.some(s => s[0] === id) ? id : location.hash.startsWith('#settings') ? 'home' : state.setSection || 'home';
}
/** Another section starts at its top: under the page's head, or on a phone from the bar that says where one is. */
function sectionTop(page) {
  const top = matchMedia('(max-width: 760px)').matches ? 0 : page.querySelector('.set-layout').offsetTop - 8;
  if (page.scrollTop > top) page.scrollTop = top;
}
function showSection(id, scroll = true) {
  id = SET_ALIAS[id] || id;
  if (!SET_SECTIONS.some(s => s[0] === id)) id = 'home';
  state.setSection = id;
  if ($('#set-search').value) { $('#set-search').value = ''; setSearch(); }
  document.querySelectorAll('#view-settings .set-sec').forEach(s => { s.hidden = s.dataset.sec !== id; });
  sectionTabs(id);
  if (id === 'assistants') fedLoad();
  document.querySelectorAll('#set-nav a, #set-chips a').forEach(a => { a.classList.toggle('on', a.dataset.sec === id); a.setAttribute('aria-current', a.dataset.sec === id ? 'page' : 'false'); });
  $('#set-chips a.on')?.scrollIntoView({ block: 'nearest', inline: 'center' });
  const at = id === 'home' ? '#settings' : '#settings/' + id; if (location.hash !== at) history.replaceState(null, '', at);
  if (scroll) { sectionTop($('#view-settings')); }
  asstNav();
}
/** Each section's word on its state: [dot class, text]. */
function setNotes() {
  const i = state.setInfo, s = state.status || {};
  return {
    model: s.model_problem ? ['w', t('to set up')] : i.budget ? ['w', t('budget reached')] : simpleOn() ? null : ['o', shortModel(s.model || '')],
    channels: i.channels != null && !(simpleOn() && !i.channels) ? [i.channels ? 'o' : 'w', t('{n} active', { n: i.channels })] : null,
    accounts: i.accounts != null ? [i.accounts ? 'o' : '', t('{n} connected', { n: i.accounts })] : null,
    security: i.totp != null ? (i.totp || i.mailstep ? ['o', t('two-step on')] : ['w', t('two-step off')]) : null,
    system: i.update ? ['w', t('update available')] : null,
  };
}
/** The menu (computer) and chips (phone), each section with a word on its state. */
function renderSetNav() {
  asstNav(); // D9: the Assistant space's own sub-navigation
}
/** The band at the top: what needs a look, each point opening its section. */
function setHealth() {
  const s = state.status || {}, i = state.setInfo, pts = [], server = !simpleOn() && !houseRules().includes('settings'); // the server is someone else's
  if (s.model_problem) pts.push(['model', t('The AI model is not set up')]);
  if (s.budget?.state === 'blocked') pts.push(['model', t('The budget is reached')]);
  if (server && state.status && !s.worker_online) pts.push(['system', t('The background worker is not running')]);
  if (i.update && server) pts.push(['system', t('An update is available')]);
  if (i.totp === false && !i.mailstep) pts.push(['security', t('Two-step sign-in is off')]);
  const b = $('#set-health');
  b.hidden = simpleOn() && !pts.length; b.classList.toggle('warn', pts.length > 0); b.classList.toggle('ok', !pts.length && !!state.status);
  $('#sh-title').textContent = !state.status ? t('Checking…') : pts.length ? (pts.length === 1 ? t('1 point to review') : t('{n} points to review', { n: pts.length })) : t('Everything looks fine');
  $('#sh-list').innerHTML = pts.map(([sec, txt]) => `<a href="#settings/${sec}" data-sec="${sec}">${esc(txt)}</a>`).join(' · ');
  $('#sh-list').querySelectorAll('a').forEach(a => a.onclick = e => { e.preventDefault(); showSection(a.dataset.sec); });
  renderSetNav();
}
/** Connected accounts: Google, Spotify and the connectors that answer (the mailbox counts once set). */
function setAccounts() {
  const a = state.setAcc || {}, mb = setFields().some(f => f.key === 'TALIXIO_MAILBOX_USER' && (f.value || f.set));
  setInfo('accounts', (a.google ? 1 : 0) + (a.outlook ? 1 : 0) + (a.spotify ? 1 : 0) + (a.mcp || 0) + (mb ? 1 : 0));
}
/** Other assistants: pairing, what each peer may read, the digest preview, and what arrived. */
state.fed = null;
async function fedLoad(r) {
  try { state.fed = r || await api('api/federation'); } catch (err) { toast(err.message); return; }
  const f = state.fed, ago = ts => { if (!ts) return t('never'); const d = Math.max(0, Date.now() / 1000 - ts); return d < 90 ? t('just now') : d < 3600 ? t('{n} min ago', { n: Math.floor(d / 60) }) : d < 86400 ? t('{n} h ago', { n: Math.floor(d / 3600) }) : t('{n} d ago', { n: Math.floor(d / 86400) }); };
  const box = $('#fed-peers');
  box.innerHTML = f.peers.length ? '' : `<p class="muted small">${esc(t('No assistant is paired yet.'))}</p>`;
  for (const p of f.peers) {
    const d = document.createElement('div'); d.className = 'fed-peer'; d.dataset.peer = p.id;
    d.innerHTML = `<div class="fed-head"><strong class="no-i18n">${esc(p.name)}</strong> <span class="muted small no-i18n">${esc(p.url.replace(/^https?:\/\//, ''))}</span>
      <span class="muted small">${esc(t('last received {when}', { when: ago(p.lastIn) }))} · ${esc(t('last sent {when}', { when: ago(p.lastOut) }))}</span></div>
      <label class="check"><input type="checkbox" data-k="give" ${p.give.includes('digest') ? 'checked' : ''}> <span>${esc(t('They can read my daily digest'))}</span></label>
      <label class="check"><input type="checkbox" data-k="digest" ${p.accept.includes('digest') ? 'checked' : ''}> <span>${esc(t('I accept their digest'))}</span></label>
      <label class="check"><input type="checkbox" data-k="message" ${p.accept.includes('message') ? 'checked' : ''}> <span>${esc(t('I accept their messages'))}</span></label>
      <p class="muted small">${esc(p.theyGive.includes('digest') ? t('They share their daily digest with you.') : t('They do not share anything with you yet.'))}</p>
      <div class="row wrap"><input type="text" class="fed-say" maxlength="2000" placeholder="${esc(t('A short message…'))}"><button class="btn small" data-a="say" type="button">${esc(t('Send'))}</button>
        <button class="btn small" data-a="look" type="button">${esc(t('Look at their digest'))}</button><button class="btn small" data-a="ask" type="button">${esc(t('Ask a question…'))}</button><button class="btn small" data-a="revoke" type="button">${esc(t('Unpair'))}</button></div>
      <pre class="fed-preview no-i18n" hidden></pre><div class="fed-ask" hidden></div>`;
    const save = async () => {
      const give = [...d.querySelectorAll('[data-k=give]:checked')].map(() => 'digest'), accept = [...d.querySelectorAll('[data-k=digest]:checked,[data-k=message]:checked')].map(x => x.dataset.k);
      try { await post('api/federation/permissions', { peer: p.id, give, accept }); toast(t('Saved.')); } catch (err) { toast(err.message); }
    };
    d.querySelectorAll('input[type=checkbox]').forEach(c => c.onchange = save);
    d.onclick = async e => {
      const b = e.target.closest('button[data-a]'); if (!b) return;
      try {
        if (b.dataset.a === 'say') { const i = d.querySelector('.fed-say'); if (!i.value.trim()) return; const r = await post('api/federation/send', { peer: p.id, text: i.value }); i.value = ''; toast(r.delivered ? t('Sent.') : t('Queued: their assistant will fetch it.')); }
        if (b.dataset.a === 'look') { const r = await post('api/federation/view', { peer: p.id }); const pre = d.querySelector('.fed-preview'); pre.textContent = r.body || t('They share nothing with you right now.'); pre.hidden = false; }
        if (b.dataset.a === 'ask') {
          const box = d.querySelector('.fed-ask'); box.hidden = !box.hidden; if (box.hidden) return;
          const r = await post('api/federation/peer-queries', { peer: p.id });
          box.innerHTML = r.queries.length ? r.queries.map(q => `<div class="row wrap"><span class="no-i18n"><strong>${esc(q.name)}</strong> ${esc(q.descr)}</span>
            ${q.param ? `<input type="text" class="fed-val" maxlength="200" placeholder="${esc(t('Value'))}">` : ''}<button class="btn small" data-q="${q.id}" type="button">${esc(t('Ask'))}</button></div>`).join('')
            : `<p class="muted small">${esc(t('They offer no question to you yet.'))}</p>`;
          box.onclick = async ev => {
            const qb = ev.target.closest('button[data-q]'); if (!qb) return;
            try { const a = await post('api/federation/ask', { peer: p.id, query: +qb.dataset.q, param: qb.parentElement.querySelector('.fed-val')?.value || '' });
              toast(a.cached ? t('Their last answer is on its way (unchanged).') : t('Asked: the answer will arrive in “Received”.')); } catch (err) { toast(err.message); }
          };
          return;
        }
        if (b.dataset.a === 'revoke') {
          if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = t('Unpair?'); return; }
          fedLoad(await post('api/federation/revoke', { peer: p.id })); toast(t('Unpaired.'));
        }
      } catch (err) { toast(err.message); }
    };
    box.append(d);
  }
  $('#fed-preview').textContent = f.digest.body;
  $('#fed-auto').checked = !!f.auto;
  $('#fed-badge').textContent = f.inbox.filter(m => !m.read).length ? t('{n} unread', { n: f.inbox.filter(m => !m.read).length }) : '';
  const inb = $('#fed-inbox'); inb.innerHTML = f.inbox.length ? '' : `<p class="muted small">${esc(t('Nothing received yet.'))}</p>`;
  for (const m of f.inbox) {
    const e = document.createElement('div'); e.className = 'fed-msg' + (m.read ? '' : ' unread');
    e.innerHTML = `<div class="muted small"><strong class="no-i18n">${esc(m.from)}</strong> · ${esc(new Date(m.ts * 1000).toLocaleString([], { dateStyle: 'short', timeStyle: 'short' }))} · ${esc(m.kind === 'digest' ? t('digest') : t('message'))}</div><div class="fed-body no-i18n">${esc(m.body).replace(/\n/g, '<br>')}</div>`;
    inb.append(e);
  }
  fedQueries(f);
  fedOverview(f, ago);
  setInfo('assistants', f.peers.length);
}
/** One page: what I offer (who asks what) and what I follow (their questions, my names for them, the latest answers). */
function fedOverview(f, ago) {
  const off = $('#fed-offer'), fol = $('#fed-follow'); if (!off || !fol) return;
  off.innerHTML = f.offer.length ? '' : `<p class="muted small">${esc(t('No question offered yet.'))}</p>`;
  for (const q of f.offer) {
    const d = document.createElement('div'); d.className = 'fed-peer';
    d.innerHTML = `<div class="fed-head"><strong class="no-i18n">${esc(q.name)}</strong> <span class="muted small">${esc(t('{n} fresh answers today', { n: q.today }))}${q.maxDay ? ' / ' + q.maxDay : ''}${q.gapMin ? ' · ' + esc(t('every {n} min at most', { n: q.gapMin })) : ''}${q.enabled ? '' : ' · ' + esc(t('off'))}</span></div>
      ${q.askedBy.length ? q.askedBy.map(w => `<p class="small"><span class="no-i18n">${esc(w.name)}</span> <span class="muted">· ${esc(t('{n} times this week', { n: w.week }))} · ${esc(t('last asked {when}', { when: ago(w.last) }))}</span></p>`).join('') : `<p class="muted small">${esc(t('Nobody can ask it yet.'))}</p>`}`;
    off.append(d);
  }
  const by = {}; for (const x of f.subs) (by[x.peer] ||= []).push(x);
  fol.innerHTML = f.peers.length ? '' : `<p class="muted small">${esc(t('No assistant is paired yet.'))}</p>`;
  for (const p of f.peers) {
    const d = document.createElement('div'); d.className = 'fed-peer';
    const list = by[p.id] || [];
    d.innerHTML = `<div class="fed-head"><strong class="no-i18n">${esc(p.name)}</strong> <button class="btn small" data-a="refresh" type="button">${esc(t('Refresh their questions'))}</button></div>`
      + (list.length ? list.map(x => `<div class="fed-sub" data-id="${x.id}">
        <p><strong class="no-i18n">${esc(x.name)}</strong> <span class="muted small no-i18n">${esc(x.descr)}</span>${x.gone ? ` <span class="muted small">${esc(t('no longer offered'))}</span>` : ''}</p>
        ${x.gone ? '' : `<div class="row wrap">
          <input type="text" class="fed-alias" maxlength="60" value="${esc(x.alias)}" placeholder="${esc(t('My name for it (e.g. Jean’s status)'))}">
          ${x.param ? `<input type="text" class="fed-val" maxlength="200" value="${esc(x.value)}" placeholder="${esc(t('Value'))}">` : ''}
          <label class="check"><input type="checkbox" class="fed-daily"${x.daily ? ' checked' : ''}> <span>${esc(t('Ask every morning'))}</span></label>
          <button class="btn small" data-a="follow" type="button">${esc(x.followed ? t('Save') : t('Follow'))}</button>
          <button class="btn small" data-a="now" type="button">${esc(t('Ask now'))}</button>
          ${x.followed ? `<button class="btn small" data-a="unfollow" type="button">${esc(t('Stop following'))}</button>` : ''}</div>`}
        ${x.answer ? `<pre class="fed-preview no-i18n">${esc(x.answer)}</pre><p class="muted small">${esc(t('answer of {when}', { when: ago(x.answerAt) }))}</p>` : (x.lastAsk ? `<p class="muted small">${esc(t('Asked {when}, waiting for the answer.', { when: ago(x.lastAsk) }))}</p>` : '')}
      </div>`).join('') : `<p class="muted small">${esc(t('Press “Refresh their questions” to see what they offer you.'))}</p>`);
    d.onclick = async e => {
      const b = e.target.closest('button[data-a]'); if (!b) return;
      const row = b.closest('.fed-sub'), id = row && +row.dataset.id;
      const body = row ? { id, alias: row.querySelector('.fed-alias')?.value || '', daily: !!row.querySelector('.fed-daily')?.checked, value: row.querySelector('.fed-val')?.value || '' } : {};
      try {
        if (b.dataset.a === 'refresh') { fedLoad(await post('api/federation/subs', { peer: p.id })); return; }
        if (b.dataset.a === 'follow') { fedLoad(await post('api/federation/follow', body)); toast(t('Saved.')); return; }
        if (b.dataset.a === 'unfollow') { fedLoad(await post('api/federation/follow', { id, on: false })); return; }
        if (b.dataset.a === 'now') { await post('api/federation/follow', body); const a = await post('api/federation/ask-sub', { id, value: body.value }); fedLoad(a); toast(a.cached ? t('Their last answer is on its way (unchanged).') : t('Asked: the answer will arrive in “Received”.')); }
      } catch (err) { toast(err.message); }
    };
    fol.append(d);
  }
}
/** The questions I let paired assistants ask. */
function fedQueries(f) {
  const box = $('#fed-queries'); if (!box) return;
  box.innerHTML = f.queries.length ? '' : `<p class="muted small">${esc(t('No question offered yet.'))}</p>`;
  const when = ts => ts ? new Date(ts * 1000).toLocaleString([], { dateStyle: 'short', timeStyle: 'short' }) : t('never');
  for (const q of f.queries) {
    const names = f.peers.filter(p => q.peers.includes(p.id)).map(p => p.name).join(', ') || t('nobody');
    const d = document.createElement('div'); d.className = 'fed-peer';
    d.innerHTML = `<div class="fed-head"><strong class="no-i18n">${esc(q.name)}</strong> <span class="muted small no-i18n">${esc(names)}</span></div>
      <p class="muted small no-i18n">${esc(q.prompt)}</p>
      <p class="muted small">${esc(t('{n} fresh answers today', { n: q.today }))}${q.maxDay ? ' / ' + q.maxDay : ''} · ${esc(t('last answer {when}', { when: when(q.lastAt) }))}${q.gapMin ? ' · ' + esc(t('every {n} min at most', { n: q.gapMin })) : ''}</p>
      <div class="row wrap"><button class="btn small" data-a="edit" type="button">${esc(t('Edit'))}</button><button class="btn small" data-a="del" type="button">${esc(t('Delete'))}</button></div>`;
    d.onclick = async e => {
      const b = e.target.closest('button[data-a]'); if (!b) return;
      if (b.dataset.a === 'edit') fedQueryForm(f, q);
      if (b.dataset.a === 'del') { if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = t('Delete?'); return; } try { fedLoad(await post('api/federation/query/delete', { id: q.id })); } catch (err) { toast(err.message); } }
    };
    box.append(d);
  }
}
function fedQueryForm(f, q) {
  q = q || { id: 0, name: '', descr: '', prompt: '', space: 0, peers: [], param: false, maxDay: 3, gapMin: 0 };
  $('#fed-q-form').hidden = false; $('#fed-q-form').dataset.id = q.id;
  $('#fed-q-name').value = q.name; $('#fed-q-descr').value = q.descr; $('#fed-q-prompt').value = q.prompt;
  $('#fed-q-param').checked = q.param; $('#fed-q-max').value = q.maxDay; $('#fed-q-gap').value = q.gapMin;
  $('#fed-q-space').innerHTML = (state.spaces || []).filter(s => !s.privacy || s.privacy === 'internal').map(s => `<option class="no-i18n" value="${s.id}"${s.id === q.space ? ' selected' : ''}>${esc(s.name)}</option>`).join('');
  $('#fed-q-peers').innerHTML = f.peers.length ? f.peers.map(p => `<label class="check"><input type="checkbox" value="${p.id}"${q.peers.includes(p.id) ? ' checked' : ''}> <span class="no-i18n">${esc(p.name)}</span></label>`).join('') : `<p class="muted small">${esc(t('No assistant is paired yet.'))}</p>`;
}
(function fedWire() {
  const on = (id, fn) => { const el = document.getElementById(id); if (el) el.onclick = fn; };
  on('fed-invite', () => { $('#fed-invite-box').hidden = !$('#fed-invite-box').hidden; $('#fed-have-box').hidden = true; });
  on('fed-have', () => { $('#fed-have-box').hidden = !$('#fed-have-box').hidden; $('#fed-invite-box').hidden = true; });
  on('fed-invite-make', async () => {
    try {
      const r = await post('api/federation/invite', { give: $('#fed-invite-digest').checked ? ['digest'] : [] });
      const c = $('#fed-invite-code'); c.value = r.invite; c.hidden = false; $('#fed-invite-note').hidden = false; c.select();
      try { await navigator.clipboard.writeText(r.invite); toast(t('Invitation copied.')); } catch {}
    } catch (err) { toast(err.message); }
  });
  on('fed-have-go', async () => {
    try { const r = await post('api/federation/accept', { invite: $('#fed-have-code').value, give: $('#fed-have-digest').checked ? ['digest'] : [] }); $('#fed-have-code').value = ''; $('#fed-have-box').hidden = true; toast(t('Paired with {name}.', { name: r.name || '' })); fedLoad(r); }
    catch (err) { toast(err.message); }
  });
  on('fed-publish', async () => {
    try { const r = await post('api/federation/publish', { note: $('#fed-note').value }); $('#fed-publish-state').textContent = r.sent.length || r.queued.length ? t('Sent to {n}, waiting for {m}.', { n: r.sent.length, m: r.queued.length }) : t('Not shared with anyone yet: tick “They can read my daily digest” on a paired assistant.'); fedLoad(r); }
    catch (err) { toast(err.message); }
  });
  on('fed-q-new', () => fedQueryForm(state.fed || { peers: [], queries: [] }, null));
  on('fed-q-save', async () => {
    try {
      fedLoad(await post('api/federation/query', { id: +$('#fed-q-form').dataset.id || 0, name: $('#fed-q-name').value, descr: $('#fed-q-descr').value, prompt: $('#fed-q-prompt').value,
        space: +$('#fed-q-space').value || 0, param: $('#fed-q-param').checked, maxDay: +$('#fed-q-max').value || 0, gapMin: +$('#fed-q-gap').value || 0,
        peers: [...document.querySelectorAll('#fed-q-peers input:checked')].map(i => +i.value) }));
      $('#fed-q-form').hidden = true; toast(t('Saved.'));
    } catch (err) { toast(err.message); }
  });
  on('fed-pull', async () => { try { const r = await post('api/federation/pull-now', {}); toast(t('{n} new', { n: r.arrived })); fedLoad(r); } catch (err) { toast(err.message); } });
  on('fed-read', async () => { try { fedLoad(await post('api/federation/read', {})); } catch (err) { toast(err.message); } });
  const au = document.getElementById('fed-auto'); if (au) au.onchange = async () => { try { await post('api/federation/auto', { on: au.checked }); toast(t('Saved.')); } catch (err) { toast(err.message); } };
})();
function setInfo(k, v) { if (state.setInfo[k] === v) return; state.setInfo[k] = v; if (!$('#view-settings').hidden) setHealth(); }
function applyShowIf() {
  for (const [key, [dep, vals]] of Object.entries(SHOW_IF)) {
    const fe = document.querySelector(`#view-settings .field[data-key="${key}"]`), d = setFields().find(f => f.key === dep);
    if (!fe || !d || !document.getElementById('set-' + dep)) continue;
    const f = setFields().find(x => x.key === key);
    fe.classList.toggle('cond-off', !vals.includes(fieldValue(d)) && !f.set && !f.value && !fe.classList.contains('changed'));
  }
  euFields();
}
/** With a European provider, keys for providers outside Europe are kept but out of sight (they are not used). */
const FOREIGN = ['ANTHROPIC_API_KEY', 'CLAUDE_CODE_OAUTH_TOKEN', 'OPENAI_API_KEY', 'OPENAI_BASE_URL', 'ANTHROPIC_ADMIN_KEY', 'ANTHROPIC_WORKSPACE_ID', 'OPENAI_ADMIN_KEY', 'OPENAI_PROJECT_ID'];
function euFields() {
  const prov = setFields().find(f => f.key === 'TALIXIO_PROVIDER'), pe = document.querySelector('#view-settings .field[data-key="TALIXIO_PROVIDER"]');
  if (!prov || !pe || !document.getElementById('set-TALIXIO_PROVIDER')) return;
  const eu = fieldValue(prov) === 'sovereign', show = !eu || state.showForeign;
  // Gemini also serves transcription and search: hidden only when nothing can use it
  const gemini = eu && (state.eu?.only || !(state.eu?.outside || []).length);
  let hidden = 0;
  for (const key of [...FOREIGN, 'GEMINI_API_KEY', 'TALIXIO_GEMINI_PAID']) {
    const fe = document.querySelector(`#view-settings .field[data-key="${key}"]`); if (!fe) continue;
    const off = !show && (FOREIGN.includes(key) || gemini) && !fe.classList.contains('changed');
    fe.classList.toggle('eu-off', off); if (off) hidden++;
  }
  const cl = $('#cl-row'); if (cl) { cl.hidden = eu && !state.showForeign; if (cl.hidden) hidden++; }
  const help = pe.querySelector('.help');
  if (help) { help.dataset.orig ??= help.textContent; help.textContent = eu ? t('Set from the "Europe only" card above: everything goes to a European provider.') : help.dataset.orig; }
  let note = $('#eu-foreign');
  if (!note) { note = document.createElement('p'); note.id = 'eu-foreign'; note.className = 'small muted eu-foreign'; pe.after(note); }
  note.hidden = !eu || (!hidden && !state.showForeign);
  note.innerHTML = state.showForeign
    ? `${esc(t('Keys for providers outside Europe, not used while the European provider is on.'))} <button type="button" class="link">${esc(t('Hide them'))}</button>`
    : `${esc(t('Keys for providers outside Europe are kept but not used.'))} <button type="button" class="link">${esc(t('Show them'))}</button>`;
  note.querySelector('button').onclick = () => { state.showForeign = !state.showForeign; euFields(); };
}
/** Counts what differs from what is saved and shows the Save bar. */
function setDirty() {
  let n = 0;
  for (const f of setFields()) {
    const fe = document.querySelector(`#view-settings .field[data-key="${f.key}"]`); if (!fe) continue;
    const ch = fieldValue(f) !== initialValue(f); fe.classList.toggle('changed', ch); if (ch) n++;
  }
  applyShowIf();
  $('#set-save').hidden = !n;
  $('#set-save-n').textContent = n === 1 ? t('1 unsaved change') : t('{n} unsaved changes', { n });
  return n;
}
function fieldHtml(f) {
  return `<div class="field ${f.type === 'bool' ? 'bool' : ''}${f.simple ? '' : ' expert'}" data-key="${f.key}">
    ${f.type === 'bool' ? fieldInput(f) : ''}
    <div class="fbody">
      <div class="top"><label for="set-${f.key}">${esc(f.label)}</label>
        ${f.locked && f.key !== 'TALIXIO_NAME' ? `<span class="src">${esc(t('Set by your administrator'))}</span>` : f.source === 'app' ? `<span class="src">set in the app · <button type="button" data-reset="${f.key}">reset</button></span>` : f.source === 'file' ? '<span class="src">from the config file</span>' : f.source === 'trade' ? `<span class="src">${esc(t('from your profession'))}</span>` : ''}</div>
      ${f.type !== 'bool' ? fieldInput(f) : ''}
      ${f.help ? `<p class="help">${esc(f.help)}</p>` : ''}<p class="err" hidden></p>
    </div></div>`;
}
function renderGroups(groups) {
  state.setGroups = groups;
  const pool = $('#set-pool');
  for (const id of ['google-card', 'microsoft-card', 'spotify-card']) pool.append($('#' + id));
  const openAdv = new Set([...document.querySelectorAll('#view-settings .set-groups details.adv[open]')].map(d => d.dataset.id));
  document.querySelectorAll('#view-settings .set-groups').forEach(b => { b.innerHTML = ''; });
  lookCard(groups).catch(e => toast(e.message));
  for (const g of groups) {
    if (g.id === 'trade' || g.id === 'theme' || state.status?.trade?.groups.includes(g.id)) continue; // the profession has its own card; a feature out of sight
    const box = document.querySelector(`#view-settings .set-groups[data-groups="${g.section}"]`); if (!box) continue;
    const main = g.fields.filter(f => !f.advanced), adv = g.fields.filter(f => f.advanced);
    const el = document.createElement('div'); el.className = 'card set-card group-card'; el.dataset.id = g.id;
    el.innerHTML = `<h4>${esc(g.title)}</h4>${g.intro ? `<p class="muted small">${esc(g.intro)}</p>` : ''}
      <div class="fields">${main.map(fieldHtml).join('')}</div>
      ${adv.length ? `<details class="adv" data-id="${g.id}" ${openAdv.has(g.id) ? 'open' : ''}><summary>${esc(t('Advanced settings ({n})', { n: adv.length }))}</summary><div class="fields">${adv.map(fieldHtml).join('')}</div></details>` : ''}`;
    el.querySelectorAll('[data-reset]').forEach(b => b.onclick = () => saveSettings([b.dataset.reset]));
    if (g.id === 'brain' && state.status?.claude_code) { // the simplest way: the Claude plan, signed in from here
      const r = document.createElement('div'); r.className = 'row wrap'; r.id = 'cl-row';
      r.innerHTML = `<button class="btn" type="button">${esc(t('Sign in with Claude'))}</button><span class="muted small">${esc(t('Uses your Claude Pro or Max plan; no API key needed.'))}</span>`;
      r.querySelector('button').onclick = claudeSignIn;
      el.querySelector('.fields').prepend(r);
    }
    if (g.id === 'search') { const m = document.createElement('div'); m.className = 'meaning'; m.id = 'meaning'; el.querySelector('.fields').prepend(m); loadMeaning(m).catch(e => { m.textContent = e.message; }); }
    if (g.id === 'calendar') el.querySelector('.fields').before($('#google-card'), $('#microsoft-card'));
    if (g.id === 'spotify') el.querySelector('.fields').before($('#spotify-card'));
    for (const [gid, key] of [['email', 'TALIXIO_SMTP_AUTH'], ['mailbox', 'TALIXIO_MAILBOX_AUTH']]) {
      const f = g.id === gid && el.querySelector(`.field[data-key="${key}"]`);
      if (f) { f.after(msMailRow(gid)); f.querySelector('select')?.addEventListener('change', e => { if (e.target.value === 'microsoft') msServers(gid); showMsMail(); }); }
    }
    box.append(el);
    el.querySelectorAll('.sites').forEach(initSites);
  }
  const page = $('#view-settings');
  page.oninput = page.onchange = e => { if (e.target.closest('.set-groups')) setDirty(); };
  houseSettings(); simpleSettings(); setDirty(); setAccounts(); showMsMail(); sectionTabs(state.setSection);
  if ($('#set-search').value) setSearch();
  if (state.mb?.cat) mbApplyTab(); // keep the Models/Providers/Budget tabs showing the right cards after a re-render
}
/** Each settings section: one tab per card, one card at a time (all of them while searching). */
function sectionTabs(id, pick) {
  if (id === 'home') return setHome();
  if (id === 'model') return; // the model section has its own Models/Providers/Budget tabs (mb-tabs)
  const sec = $(`#view-settings .set-sec[data-sec="${id}"]`); if (!sec) return;
  const cards = [...sec.querySelectorAll(':scope > .set-card, .set-groups > .set-card')];
  const key = (c, i) => c.dataset.id || c.id || 'card' + i;
  let bar = sec.querySelector('.set-tabs');
  if (!bar) { bar = document.createElement('div'); bar.className = 'tabs set-tabs'; bar.setAttribute('role', 'tablist'); sec.querySelector('header').after(bar); }
  const shown = cards.filter(c => !c.hidden);
  bar.hidden = shown.length < 2;
  if (pick) try { localStorage.setItem('setTab:' + id, pick); } catch {}
  let cur = pick; if (!cur) try { cur = localStorage.getItem('setTab:' + id); } catch {}
  if (!shown.some(c => key(c, cards.indexOf(c)) === cur)) cur = shown[0] && key(shown[0], cards.indexOf(shown[0]));
  bar.innerHTML = '';
  cards.forEach((c, i) => {
    c.classList.toggle('tab-off', !bar.hidden && key(c, i) !== cur);
    if (c.hidden) return;
    const h = c.querySelector('h4')?.cloneNode(true); h?.querySelectorAll('span, button').forEach(x => x.remove());
    const b = document.createElement('button'); b.type = 'button'; b.className = 'tab'; b.setAttribute('role', 'tab');
    b.setAttribute('aria-selected', String(key(c, i) === cur)); b.textContent = (h?.textContent || '').trim() || t('More');
    b.onclick = () => sectionTabs(id, key(c, i)); bar.append(b);
  });
  const on = bar.querySelector('[aria-selected=true]'); if (on) bar.scrollLeft = on.offsetLeft - bar.offsetLeft; // one line of tabs on a phone
}
/** "Connect with Microsoft" under a mail group's Sign-in choice: Outlook / Microsoft 365 mail needs OAuth (XOAUTH2), not a password. */
function msMailRow(purpose) {
  const r = document.createElement('div'); r.className = 'row wrap ms-mail'; r.dataset.purpose = purpose; r.hidden = true;
  r.innerHTML = `<button class="btn btn-primary" type="button" data-act="connect">Connect with Microsoft</button>
    <button class="btn btn-quiet danger" type="button" data-act="disconnect" hidden>Disconnect</button><span class="muted small"></span><div class="ms-error small"></div>`;
  r.querySelector('[data-act=connect]').onclick = async () => { try { location.href = (await post('api/microsoft/connect', { purpose })).url; } catch (e) { toast(e.message); } };
  r.querySelector('[data-act=disconnect]').onclick = async () => { try { showMicrosoft(await post('api/microsoft/disconnect', { purpose })); toast('Microsoft account disconnected.'); } catch (e) { toast(e.message); } };
  return r;
}
// A Microsoft token only works with (and is only sent to) Microsoft's servers: choosing Microsoft fills them in.
function msServers(purpose) {
  const set = (k, v, ifSet) => { const el = document.getElementById('set-' + k); if (el && (!ifSet || el.value.trim())) el.value = v; };
  if (purpose === 'email') {
    set('TALIXIO_SMTP_HOST', 'smtp.office365.com'); set('TALIXIO_SMTP_PORT', '587'); set('TALIXIO_SMTP_SECURITY', 'starttls');
    set('TALIXIO_IMAP_HOST', 'outlook.office365.com', true); set('TALIXIO_IMAP_PORT', '993');
  } else {
    set('TALIXIO_MAILBOX_IMAP_HOST', 'outlook.office365.com'); set('TALIXIO_MAILBOX_IMAP_PORT', '993');
    set('TALIXIO_MAILBOX_SMTP_HOST', 'smtp.office365.com'); set('TALIXIO_MAILBOX_SMTP_PORT', '587');
  }
  setDirty(); toast('Servers set to Microsoft 365\'s. Save to apply.');
}
function showMsMail() {
  const g = state.microsoft;
  document.querySelectorAll('.ms-mail').forEach(r => {
    const sel = r.previousElementSibling?.querySelector('select'), m = g?.mail?.[r.dataset.purpose] || {};
    r.hidden = sel?.value !== 'microsoft';
    const c = r.querySelector('[data-act=connect]'), note = r.querySelector('span');
    c.hidden = !!m.connected; r.querySelector('[data-act=disconnect]').hidden = !m.connected;
    c.disabled = g ? !g.configured : false;
    note.innerHTML = m.connected ? `Connected as <span class="no-i18n">${esc(m.email || '?')}</span>. Leave the password empty.`
      : g && !g.configured ? 'First set up the Microsoft app under Calendar → Outlook / Microsoft 365 (steps 1 to 5).' : 'Save, then connect the mailbox\'s Microsoft account.';
    r.querySelector('.ms-error').innerHTML = !m.connected && m.error ? lastError(m.error, 'Last sign-in failed') : '';
  });
}
async function saveSettings(reset = []) {
  const changes = {};
  if (!reset.length) for (const f of setFields()) { if (!document.getElementById('set-' + f.key)) continue; const v = fieldValue(f); if (v !== initialValue(f)) changes[f.key] = v; }
  if (!reset.length && !Object.keys(changes).length) return;
  document.querySelectorAll('#view-settings .set-groups .err').forEach(e => { e.hidden = true; });
  const btn = $('#set-save-btn'); btn.disabled = true;
  try {
    const res = await fetch('api/settings', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Talixio': '1' }, body: JSON.stringify({ changes, reset }) });
    const d = await res.json();
    if (!res.ok) {
      let first = null;
      for (const [k, msg] of Object.entries(d.errors || {})) {
        const fe = document.querySelector(`#view-settings .field[data-key="${k}"]`); if (!fe) continue;
        const e = fe.querySelector('.err'); e.textContent = msg; e.hidden = false; first ||= fe;
      }
      if (first) { showSection(first.closest('.set-sec').dataset.sec, false); const a = first.closest('details.adv'); if (a) a.open = true; first.scrollIntoView({ block: 'center' }); }
      toast(d.error || t('Not saved.')); return;
    }
    renderGroups(d.groups); toast(reset.length ? 'Back to the config file value' : 'Saved. The background worker restarts to apply it.');
    refreshStatus().then(setHealth);
  } catch (e) { toast(e.message); }
  finally { btn.disabled = false; }
}
$('#set-save-btn').onclick = () => saveSettings();
$('#set-cancel').onclick = () => renderGroups(state.setGroups);
/** Finds a setting anywhere on the page: every section shows, only what matches stays. */
function setSearch() {
  const q = fold($('#set-search').value.trim()), page = $('#view-settings');
  page.classList.toggle('searching', !!q);
  if (!q) {
    page.querySelectorAll('.set-sec').forEach(s => { s.hidden = s.dataset.sec !== state.setSection; });
    page.querySelectorAll('.set-sec .set-card, .set-sec .field').forEach(e => e.classList.remove('nomatch'));
    page.querySelectorAll('details.adv[data-found]').forEach(d => { d.open = false; delete d.dataset.found; });
    $('#set-empty').hidden = true; return;
  }
  let any = false;
  page.querySelectorAll('.set-sec').forEach(sec => {
    let secHit = fold(sec.querySelector('header').textContent).includes(q);
    sec.querySelectorAll(':scope > .set-card, :scope > form.set-card, .set-groups > .set-card').forEach(card => {
      const fields = [...card.querySelectorAll('.field[data-key]')];
      const head = fold((card.querySelector('h4')?.textContent || '') + ' ' + (card.querySelector(':scope > p')?.textContent || ''));
      let hit = head.includes(q), fHit = false;
      if (fields.length) for (const fe of fields) {
        const m = fold(fe.textContent + ' ' + fe.dataset.key).includes(q);
        fe.classList.toggle('nomatch', !m && !hit); fHit ||= m;
        const a = fe.closest('details.adv'); if (m && a && !a.open) { a.open = true; a.dataset.found = '1'; }
      } else hit ||= fold(card.textContent).includes(q);
      card.classList.toggle('nomatch', !(hit || fHit)); secHit ||= hit || fHit;
    });
    sec.hidden = !secHit; any ||= secHit;
  });
  $('#set-empty').hidden = any;
}
$('#set-search').oninput = setSearch;
$('#set-search').onkeydown = e => { if (e.key === 'Escape') { e.target.value = ''; setSearch(); } };
/** Settings → Security: INSEE's first names, an optional download the owner starts (pseudonymisation phase 2). */
async function loadPiiDict() {
  const box = $('#pii-dict-state'); if (!box) return;
  let d; try { d = (await api('api/pii/dict')).firstnames; } catch (e) { box.textContent = e.message; return; }
  const i = d.installed;
  box.innerHTML = i ? `${esc(t('{n} first names, downloaded on {date}', { n: i.count.toLocaleString(LOCALE), date: new Date(i.at * 1000).toLocaleDateString(LOCALE) }))}
      <br><span class="muted">${esc(t('File: {size}, SHA-256:', { size: fmtSize(i.bytes) }))} <code class="no-i18n">${esc(i.sha256)}</code></span>`
    : `<span class="muted">${esc(t('Not downloaded. Source: {name}, {licence}.', { name: d.source.name, licence: d.source.licence }))}</span>`;
  $('#pii-dict-get').textContent = t(i ? 'Download again' : 'Download the first names');
  $('#pii-dict-remove').hidden = !i;
  $('#pii-dict-get').onclick = async e => {
    e.target.disabled = true; box.textContent = t('Downloading…');
    try { await post('api/pii/dict/firstnames', { action: 'download' }); toast('First names downloaded: the documents are read again in the background.'); }
    catch (err) { toast(err.message); }
    e.target.disabled = false; loadPiiDict();
  };
  $('#pii-dict-remove').onclick = async () => {
    try { await post('api/pii/dict/firstnames', { action: 'remove' }); toast('Removed.'); } catch (err) { toast(err.message); }
    loadPiiDict();
  };
}
async function loadSettings() {
  showSection(setSection(), setSection() !== state.setSection);
  setHealth();
  loadChannels().catch(e => toast(e.message));
  loadUpdate().catch(() => {});
  loadSecurity();
  devicesAgain(); loadPasskeys();
  loadDav();
  loadEu(); loadAccCard(); loadPiiDict();
  loadModelCockpit().catch(e => { const b = $('#mb-models'); if (b) b.innerHTML = `<p class="bad small">${esc(e.message)}</p>`; });
  renderAppearance(); loadTrade().catch(e => toast(e.message));
  loadConnectors();
  loadGoogle(); loadMicrosoft();
  loadSpotify(); loadLegifrance();
  loadTransfer().catch(() => {});
  refreshStatus().then(setHealth);
  if (!state.setGroups || $('#set-save').hidden) renderGroups((await api('api/settings')).groups);
}
