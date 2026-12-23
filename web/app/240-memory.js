// The memory page: skills, scripts, digest, notes.

// ---- memory ----
const MEM_HELP = {
  'USER.md': 'What the assistant knows about you.',
  'MEMORY.md': 'Notes, decisions and things to remember.',
  'SOUL.md': 'Personality and tone. Change this to change how it talks.',
  'HEARTBEAT.md': 'Checklist for periodic checks (needs TALIXIO_HEARTBEAT_MINUTES). It only messages you when something needs attention.',
};
async function loadSkills() {
  const skills = (await api('api/skills')).skills.filter(k => k.kind !== 'role'); // roles are managed in Pilotage → Roles (and the assessor cannot be deleted): audit U13
  state.memInfo.skills = skills.length; renderMemNav();
  const box = $('#skills'); box.innerHTML = '';
  if (!skills.length) { box.innerHTML = '<div class="placeholder">No skills yet. After multi-step tasks it writes down how it did them, so next time is faster and closer to what you want.</div>'; return; }
  for (const k of skills) {
    const el = document.createElement('div'); el.className = 'skill';
    el.innerHTML = `<h4>${esc(k.name)}</h4><div class="actions"><button class="btn small" data-a="edit" type="button">Open</button><button class="btn small btn-quiet" data-a="del" type="button">Delete</button></div>
      <p>${esc(k.description)}${k.used ? ` · used ${k.used}×` : ''}</p>`;
    el.querySelector('[data-a=edit]').onclick = async () => {
      const { content } = await api('api/skills/' + encodeURIComponent(k.name));
      state.skill = k.name; $('#skill-editor').value = content; $('#skill-edit').hidden = false; $('#skill-state').textContent = '';
      $('#skill-editor').focus();
    };
    el.querySelector('[data-a=del]').onclick = async () => {
      const b = el.querySelector('[data-a=del]');
      if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = 'Confirm delete'; return; }
      try { await post(`api/skills/${encodeURIComponent(k.name)}/delete`); toast('Skill deleted'); loadSkills(); } catch (e) { toast(e.message); }
    };
    box.append(el);
  }
}

async function loadScripts() {
  const { enabled, scripts } = await api('api/scripts');
  Object.assign(state.memInfo, { scripts: scripts.length, scriptsOff: !enabled && !scripts.length, toApprove: scripts.filter(k => !k.approved).length });
  if (state.memInfo.scriptsOff && state.memSection === 'scripts') showMemSection('mind', false);
  renderMemNav();
  const box = $('#scripts'); box.innerHTML = '';
  if (!scripts.length) { box.innerHTML = '<div class="placeholder">No scripts yet. When it does the same mechanical work a second time, it saves the code as a script to reuse.</div>'; return; }
  for (const k of scripts) {
    const el = document.createElement('div'); el.className = 'skill';
    el.innerHTML = `<h4>${esc(k.name)}</h4><div class="actions"><button class="btn small" data-a="edit" type="button">Open</button><button class="btn small btn-quiet" data-a="del" type="button">Delete</button></div>
      <p>${esc(k.description)}${k.usage ? ` · <code>${esc(k.usage)}</code>` : ''}${k.used ? ` · used ${k.used}×` : ''}${k.approved ? '' : ' · <span class="muted">not approved yet</span>'}</p>`;
    el.querySelector('[data-a=edit]').onclick = async () => {
      const { content } = await api('api/scripts/' + encodeURIComponent(k.name));
      state.script = k.name; $('#script-editor').value = content; $('#script-edit').hidden = false; $('#script-state').textContent = '';
      $('#script-editor').focus();
    };
    el.querySelector('[data-a=del]').onclick = async () => {
      const b = el.querySelector('[data-a=del]');
      if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = 'Confirm delete'; return; }
      try { await post(`api/scripts/${encodeURIComponent(k.name)}/delete`); toast('Script deleted'); loadScripts(); } catch (e) { toast(e.message); }
    };
    box.append(el);
  }
}

function showDigest(d) {
  const l = d.levels || {};
  const parts = [l[3] && `${l[3]} month(s)`, l[2] && `${l[2]} week(s)`, l[1] && `${l[1]} recent summary(ies)`].filter(Boolean);
  $('#digest-state').textContent = (parts.length ? 'Digest: ' + parts.join(', ') + '. ' : 'No digest yet. ') + `${d.waiting} message(s) word for word or waiting to be summarised.`;
  state.memInfo.digest = parts.length ? (l[3] ? t('{n} month(s)', { n: l[3] }) : l[2] ? t('{n} week(s)', { n: l[2] }) : t('{n} summary(ies)', { n: l[1] })) : t('not started'); renderMemNav();
  $('#digest').innerHTML = d.digest ? md(d.digest) : '<p class="muted">Nothing compacted yet: it starts once the conversation grows.</p>';
}
async function loadDigest() { showDigest(await api('api/memory/digest')); }
$('#digest-compact').onclick = async () => {
  const b = $('#digest-compact'); b.disabled = true; b.textContent = 'Compacting…';
  try { const d = await post('api/memory/compact'); showDigest(d); toast(d.done ? 'Conversation compacted.' : 'Nothing to compact yet.'); }
  catch (e) { toast(e.message); }
  b.disabled = false; b.textContent = 'Compact now';
};

const MIND_KIND = { value: 'What matters to you', pattern: 'How you work and decide', self: 'What it learned about itself' };
async function loadMind() { showMind(await api('api/mind')); }
function showMind(d) {
  const box = $('#mind');
  state.memInfo.mind = d.enabled ? d.beliefs.filter(b => b.status === 'established').length : false; renderMemNav();
  if (!d.enabled) { box.innerHTML = '<div class="placeholder">Learning is off (Settings → Learning, backups, updates → Character and values).</div>'; return; }
  const est = d.beliefs.filter(b => b.status === 'established'), emerging = d.beliefs.filter(b => b.status !== 'established');
  const item = b => `<li class="belief" data-id="${b.id}"><div class="b-text">${esc(b.text)}${b.space_name ? ` <span class="chip small">${esc(b.space_name)}</span>` : ''}</div>
      <div class="b-meta"><span class="conf" title="Confidence ${Math.round(b.confidence * 100)}%"><i style="width:${Math.round(b.confidence * 100)}%"></i></span>
      <span>${t(b.days > 1 ? 'seen {n}× over {d} days' : 'seen {n}× on {d} day', { n: b.support, d: b.days })}</span>${b.last_seen ? `<span>${t('last {date}', { date: fmtDate(b.last_seen) })}</span>` : ''}
      <button class="linkish" data-a="why" type="button">Why?</button><button class="linkish danger" data-a="forget" type="button">Forget</button></div><div class="b-why" hidden></div></li>`;
  const group = (list, empty) => Object.entries(MIND_KIND).map(([k, label]) => {
    const l = list.filter(b => b.kind === k);
    return l.length ? `<h4>${label}</h4><ul class="beliefs">${l.map(item).join('')}</ul>` : '';
  }).join('') || `<p class="muted small">${empty}</p>`;
  const status = d.learning_history ? t('Learning from your past conversations…') : [t(d.observations === 1 ? '{n} observation so far' : '{n} observations so far', { n: nf.format(d.observations) }),
    d.pending ? t('{n} not yet thought over', { n: d.pending }) : '', d.consolidated ? t('last thought over {when}', { when: fmtTime(d.consolidated) }) : ''].filter(Boolean).join(' · ');
  box.innerHTML = `<div class="card portrait"><div class="row"><h4>Who it has become</h4><span class="muted small">${d.reflected ? t('Portrait of {date}', { date: fmtDate(d.reflected) }) : ''}</span></div>
      ${d.portrait ? `<div class="doc">${md(d.portrait)}</div>` : '<p class="muted">No portrait yet: it writes one once it has learned enough, then updates it every week.</p>'}
      ${(d.spaces || []).map(sp => `<details class="space-portrait"><summary><i class="space-dot" style="background:${esc(sp.color || 'var(--muted-foreground)')}"></i>${t('In {name}', { name: esc(sp.name) })}</summary><div class="doc">${md(sp.portrait)}</div></details>`).join('')}</div>
    <div class="row"><span class="muted small">${status}</span><button id="mind-reflect" class="btn" type="button">Think it over now</button></div>
    ${group(est, 'Nothing established yet: beliefs need to be confirmed on several days.')}
    ${emerging.length ? `<details class="card emerging"><summary>Emerging (${emerging.length}): not sure yet, not used in its choices</summary>${group(emerging, '')}</details>` : ''}
    ${d.journal.length ? `<details class="card"><summary>Journal</summary><ul class="journal">${d.journal.map(j => `<li><span class="muted small">${fmtTime(j.ts)}${j.space_name ? ' · ' + esc(j.space_name) : ''}</span><div class="doc">${md(j.text)}</div></li>`).join('')}</ul></details>` : ''}`;
  box.querySelectorAll('.belief').forEach(li => {
    const id = li.dataset.id;
    li.querySelector('[data-a=why]').onclick = async () => {
      const w = li.querySelector('.b-why');
      if (!w.hidden) { w.hidden = true; return; }
      const { evidence } = await api('api/mind/' + id);
      w.innerHTML = `<ul>${evidence.map(e => `<li class="${e.polarity < 0 ? 'against' : ''}"><span class="muted small">${fmtDate(e.ts)} · ${esc(e.space_name)}${e.polarity < 0 ? ' · against' : ''}${e.source === 'noted' ? ' · noted during a conversation' : e.source === 'history' ? ' · from older history' : ''}</span> ${esc(e.text)}</li>`).join('')}</ul>`;
      w.hidden = false;
    };
    li.querySelector('[data-a=forget]').onclick = async e => {
      const b = e.currentTarget;
      if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = 'Forget for good?'; return; }
      try { await post(`api/mind/${id}/forget`); toast('Forgotten: it will not learn it again.'); loadMind(); } catch (err) { toast(err.message); }
    };
  });
  $('#mind-reflect').onclick = async e => {
    const b = e.currentTarget; b.disabled = true; b.textContent = 'Thinking…';
    try { const r = await post('api/mind/reflect'); showMind(r); toast(r.done ? 'Done: see what changed in the journal.' : 'Nothing new to think over yet.'); }
    catch (err) { toast(err.message); b.disabled = false; b.textContent = 'Think it over now'; }
  };
}

// ---- memory page: sections like Settings ----
const MEM_SECTIONS = [
  ['mind', 'Character and values', 'M12 21s-7-4.4-9.3-9A5.3 5.3 0 0 1 12 6a5.3 5.3 0 0 1 9.3 6c-2.3 4.6-9.3 9-9.3 9z'],
  ['skills', 'Skills', 'M14 7l3-3 3 3-3 3M17 4v0M4 20l9-9M11 7l6 6'],
  ['scripts', 'Scripts', 'M8 8l-4 4 4 4M16 8l4 4-4 4M14 5l-4 14'],
  ['digest', 'Conversation digest', 'M4 5h16M4 10h12M4 15h8M4 20h5'],
  ['files', 'Memory files', 'M6 3h8l4 4v14H6zM14 3v4h4M9 12h6M9 16h6'],
];
state.memInfo = {};
const memIds = () => MEM_SECTIONS.map(s => s[0]).filter(id => id !== 'scripts' || !state.memInfo.scriptsOff);
function showMemSection(id, scroll = true) {
  if (!memIds().includes(id)) id = 'mind';
  state.memSection = id;
  if ($('#search-q').value || !$('#mem-results').hidden) memSearchClear();
  document.querySelectorAll('#view-memory .set-sec[data-sec]').forEach(s => { s.hidden = s.dataset.sec !== id; });
  document.querySelectorAll('#mem-nav a, #mem-chips a').forEach(a => { a.classList.toggle('on', a.dataset.sec === id); a.setAttribute('aria-current', a.dataset.sec === id ? 'page' : 'false'); });
  $('#mem-chips a.on')?.scrollIntoView({ block: 'nearest', inline: 'center' });
  if (location.hash.split('/')[0] === '#memory' && location.hash !== '#memory/' + id) history.replaceState(null, '', '#memory/' + id);
  if (scroll) { const pg = $('#view-memory'), top = $('#view-memory .set-layout').offsetTop; if (pg.scrollTop > top) pg.scrollTop = top - 8; }
  asstNav();
}
/** Each memory section's word on what it holds: [dot class, text]. */
function memNotes() {
  const i = state.memInfo, n = (v, one, many) => t(v === 1 ? one : many, { n: v });
  return {
    mind: i.mind === false ? ['w', t('learning off')] : i.mind != null ? [i.mind ? 'o' : '', n(i.mind, '{n} established', '{n} established')] : null,
    skills: i.skills != null ? [i.skills ? 'o' : '', n(i.skills, '{n} skill', '{n} skills')] : null,
    scripts: i.toApprove ? ['w', t('{n} to approve', { n: i.toApprove })] : i.scripts != null ? [i.scripts ? 'o' : '', n(i.scripts, '{n} script', '{n} scripts')] : null,
    digest: i.digest ? ['', i.digest] : null,
    files: i.dirty ? ['w', t('unsaved changes')] : i.files != null ? ['', n(i.files, '{n} file', '{n} files')] : null,
  };
}
/** The memory menu (computer) and chips (phone), each section with a word on what it holds. */
function renderMemNav() {
  asstNav(); // D9: the Assistant space's own sub-navigation
}
function memSearchClear() {
  twoPassStop('memory'); $('#search-q').value = '';
  $('#mem-results').hidden = true; $('#view-memory').classList.remove('searching');
  document.querySelectorAll('#view-memory .set-sec[data-sec]').forEach(s => { s.hidden = s.dataset.sec !== state.memSection; });
}
async function loadMemory() {
  const p = location.hash.split('/')[1];
  showMemSection(MEM_SECTIONS.some(s => s[0] === p) ? p : state.memSection || 'mind', false);
  renderMemNav();
  loadMind().catch(e => toast(e.message));
  loadSkills().catch(e => toast(e.message));
  loadScripts().catch(e => toast(e.message));
  loadDigest().catch(() => {});
  state.memFiles = (await api('api/memory')).files;
  state.memInfo.files = Object.keys(state.memFiles).length; state.memInfo.dirty = false; renderMemNav();
  const tabs = $('#mem-tabs'); tabs.innerHTML = '';
  for (const f of Object.keys(state.memFiles)) {
    const b = document.createElement('button');
    b.className = 'tab'; b.type = 'button'; b.role = 'tab'; b.textContent = f;
    b.setAttribute('aria-selected', String(f === state.memFile));
    b.onclick = () => { state.memFile = f; loadMemoryTab(); };
    tabs.append(b);
  }
  loadMemoryTab();
}
let memField = null; // the memory file open, in the Markdown editor
function loadMemoryTab() {
  document.querySelectorAll('#mem-tabs .tab').forEach(b => b.setAttribute('aria-selected', String(b.textContent === state.memFile)));
  memField ||= mdField($('#mem-editor'), { label: t('File content'), onChange: memChanged });
  memField.value = state.memFiles[state.memFile] ?? '';
  $('#mem-help').textContent = MEM_HELP[state.memFile] || '';
  $('#mem-state').textContent = ''; $('#mem-revert').hidden = true;
  if (state.memInfo.dirty) { state.memInfo.dirty = false; renderMemNav(); }
}
