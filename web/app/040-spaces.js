// The spaces: their menu, their editor, moving one to another assistant.

// ---- spaces: separate conversations ----
state.space = 0; state.spaces = []; state.rooms = []; // rooms: the conversations of the projects (Projects page)
const spaceOf = id => state.spaces.find(x => x.id === id) || (state.projects?.id === id ? state.projects : state.rooms.find(x => x.id === id)) || state.spaces[0] || { id: 0, name: 'General', slug: 'general', folder: '', color: '' };
async function loadSpaces(asked) { // asked: the request the start already sent
  try { const d = await (asked || api('api/spaces')); state.spaces = d.spaces; state.projects = d.projects; state.rooms = d.rooms || []; state.spaceColors = d.colors; } catch { state.spaces = state.spaces.length ? state.spaces : [{ id: 0, name: 'General', slug: 'general', folder: '', color: '', unread: 0 }]; }
  renderSpaceHead();
}
/** The composer's hint: the attached document to ask about, or the space and its confidentiality. */
function inputPlaceholder() {
  const sp = spaceOf(state.space), lvl = levelOf(sp);
  const doc = state.pending.length === 1 && state.pending[0].id ? state.pending[0].info.name : '';
  $('#input').placeholder = doc ? t('Ask about {a}…', { a: doc }) : lvl === 'secret' ? t('Secret · nothing leaves the server')
    : lvl === 'confidential' ? t('Confidential · only the AI model receives your messages')
    : sp.kind === 'projects' ? t('Entrust, ask…') : !sp.id ? t('Message {a}…', { a: state.status?.name || 'Talixio' }) : t('Message in {a}…', { a: sp.name });
}
function renderSpaceHead() {
  const sp = spaceOf(state.space), general = !sp.id;
  $('#chat-title').textContent = general ? (state.status?.name || 'Talixio') : sp.name;
  const lvl = levelOf(sp);
  inputPlaceholder();
  const pb = $('#privacy-badge'); pb.className = 'privacy-badge ' + lvl;
  pb.querySelector('span').textContent = lvl === 'internal' ? '' : LEVELS[lvl].label;
  pb.title = t('Confidentiality: {level}', { level: t(LEVELS[lvl].label) }); pb.setAttribute('aria-label', pb.title);
  $('#composer').dataset.level = lvl; autosize(); // its border is thicker in a Confidential or Secret space
  document.title = general ? (state.status?.name || 'Talixio') : `${sp.name} · ${state.status?.name || 'Talixio'}`;
  applyTint();
  $('#archived-note').hidden = !sp?.archived;
  $('#archived-restore').onclick = async () => {
    try { await post(`api/spaces/${sp.id}`, { ...sp, archived: false }); await loadSpaces(); renderSpaceHead(); toast('Space restored.'); } catch (err) { toast(err.message); }
  };
  showOtherUnread(state.spaces.filter(x => x.id !== state.space).reduce((a, x) => a + (x.unread || 0), 0));
  renderRailSpace();
}
/** The space switch lifted to the top of the rail: the current space's dot (its own colour) and name, reachable from any view. */
function renderRailSpace() {
  const btn = $('#rail-space-btn'); if (!btn) return;
  const sp = spaceOf(PJ.on ? PJ.back : state.space), general = !sp.id;
  btn.querySelector('.space-dot').style.background = general ? 'var(--brand)' : (sp.color || 'var(--muted-foreground)');
  const name = btn.querySelector('.rail-space-name');
  name.textContent = general ? 'General' : sp.name;
  name.classList.toggle('no-i18n', !general); // a space's own name is user content; "General" stays translatable
}
function showOtherUnread(n) { const b = $('#space-unread'); b.hidden = !n; b.textContent = n > 99 ? '99+' : n; b.title = n ? `${n} new answer(s) in other spaces` : ''; }
/** The last messages of a space: enough to fill the screen at once, « Show earlier messages » brings the others. */
const openingMessages = id => api(`api/messages?space=${id}&limit=60&read=1`);
const savedSpace = () => { try { return +(localStorage.getItem(LSK + 'talixio.space') || 0); } catch { return 0; } };
async function switchSpace(id, opts = {}) { // passing: the Projects page takes the thread for a while, the space to come back to does not change
  if (PJ.on && !opts.passing) PJ.back = id;
  clearTimeout(saveDraft.t); // due after the switch, it would write this box's text over the draft of the space being opened
  if ($('#input').value.trim()) saveDraft(); // typed a moment ago: kept with the space it was typed in
  state.space = id;
  if (!opts.passing) try { localStorage.setItem(LSK + 'talixio.space', String(id)); } catch {}
  const sp = spaceOf(id);
  if (!opts.keepHash && location.hash.split('/')[0] === '#chat') history.replaceState(null, '', id ? `#chat/${sp.slug}` : '#chat');
  renderSpaceHead();
  state.lastId = 0; state.firstLoaded = 0; $('#thread').innerHTML = '';
  $('#input').value = ''; state.pending = []; renderPending(false); autosize();
  const first = await (opts.first || openingMessages(id));
  if (state.space !== id) return; // another one was opened meanwhile
  state.firstId = first.first_id;
  appendMessages(first.messages);
  restoreDraft();
  drainOutbox(); // messages that waited in line in this space
  const s = state.spaces.find(x => x.id === id); if (s) s.unread = 0;
  showOtherUnread(first.unread);
}
/** Both space switches (chat topbar + top of rail) share one builder and one close path, so they steer the
 *  same spaces through the same switchSpace — no second switch logic. */
function closeSpaceMenus() {
  for (const [b, m] of [['#space-btn', '#space-menu'], ['#rail-space-btn', '#rail-space-menu']]) {
    const menu = $(m); if (menu) menu.hidden = true;
    $(b)?.setAttribute('aria-expanded', 'false');
  }
}
function buildSpaceMenu(menu) {
  const active = state.spaces.filter(x => !x.archived), archived = state.spaces.filter(x => x.archived);
  const item = x => `<button class="space-item${x.id === (PJ.on ? PJ.back : state.space) ? ' current' : ''}" role="menuitem" type="button" data-id="${x.id}">
      <i style="background:${esc(x.color || 'var(--muted-foreground)')}"></i><span class="name">${esc(x.id ? x.name : 'General')}${x.folder ? ` <span class="folder">${esc(x.folder)}</span>` : ''}</span>${x.unread ? `<span class="badge">${x.unread}</span>` : ''}</button>`;
  menu.innerHTML = active.map(item).join('')
    + '<hr>' + (state.space ? '<button class="space-item" type="button" data-act="edit">Edit this space…</button>'
      : `<label class="space-item gen-tier">${esc(t('Model for General'))} ${tierSelect(spaceOf(0)?.tier || 'standard', t('Model for General'))}</label>`
        + (state.aiAccounts?.length ? `<label class="space-item gen-tier gen-account">${esc(t('AI account'))} <select class="tier-select small" aria-label="${esc(t('AI account'))}">${accountOptions(spaceOf(0)?.account || '')}</select></label>` : ''))
    + '<button class="space-item" type="button" data-act="new">+ New space</button>'
    + '<button class="space-item" type="button" data-act="import">Import a space…</button>'
    + (archived.length ? `<details><summary class="muted small" style="padding:6px 10px">Archived (${archived.length})</summary>${archived.map(item).join('')}</details>` : '');
  menu.querySelectorAll('[data-id]').forEach(b => b.onclick = () => { closeSpaceMenus(); if (PJ.on) location.hash = '#chat'; switchSpace(+b.dataset.id); });
  menu.querySelector('[data-act=new]').onclick = () => { closeSpaceMenus(); openSpaceEditor(null); };
  menu.querySelector('[data-act=import]').onclick = () => { closeSpaceMenus(); $('#space-import').value = ''; $('#space-import').click(); };
  menu.querySelector('[data-act=edit]')?.addEventListener('click', () => { closeSpaceMenus(); openSpaceEditor(spaceOf(state.space)); });
  menu.querySelector('.gen-tier')?.addEventListener('click', e => e.stopPropagation());
  menu.querySelector('.gen-account select')?.addEventListener('change', async e => {
    try { await post('api/spaces/0/account', { account: e.target.value }); await loadSpaces(); toast(t('General now uses {account}.', { account: accountName(e.target.value) })); }
    catch (err) { toast(err.message); }
  });
  menu.querySelector('.gen-tier:not(.gen-account) select')?.addEventListener('change', async e => {
    try { await post('api/spaces/0/tier', { tier: e.target.value }); await loadSpaces(); toast(t('General now answers with the {tier} model.', { tier: t(e.target.value) })); }
    catch (err) { toast(err.message); }
  });
}
async function toggleSpaceMenu(btn, menu) {
  if (!menu.hidden) { closeSpaceMenus(); return; }
  closeSpaceMenus();
  await Promise.all([loadSpaces(), loadAiAccounts()]);
  buildSpaceMenu(menu);
  menu.hidden = false; btn.setAttribute('aria-expanded', 'true');
}
$('#space-btn').onclick = e => { e.stopPropagation(); toggleSpaceMenu($('#space-btn'), $('#space-menu')); };
$('#rail-space-btn').onclick = e => { e.stopPropagation(); toggleSpaceMenu($('#rail-space-btn'), $('#rail-space-menu')); };
/** The AI accounts a space can use (Settings → AI model); quietly empty when they cannot be read. */
async function loadAiAccounts() {
  try { state.aiAccounts = (await api('api/accounts')).accounts; } catch { state.aiAccounts ||= []; }
  return state.aiAccounts;
}
const accountName = id => id ? (state.aiAccounts || []).find(a => a.id === id)?.name || id : t('the main settings');
function accountOptions(current) {
  return `<option value="">${esc(t('Main settings'))}</option>` + (state.aiAccounts || []).map(a =>
    `<option class="no-i18n" value="${esc(a.id)}"${a.id === current ? ' selected' : ''}>${esc(a.name)} · ${esc(t(a.label))}</option>`).join('');
}
document.addEventListener('click', e => { if (!e.target.closest('.space-head') && !e.target.closest('.rail-space-head')) closeSpaceMenus(); });
document.addEventListener('keydown', e => { // Escape closes an open space switch and returns focus to its button
  if (e.key !== 'Escape') return;
  for (const [b, m] of [['#space-btn', '#space-menu'], ['#rail-space-btn', '#rail-space-menu']]) {
    if (!$(m)?.hidden) { closeSpaceMenus(); $(b)?.focus(); }
  }
});

/** One line of a space's history: "archived 10/10 14:02 (app)". */
function spaceEvent(e) {
  const what = { created: t('space created'), renamed: t('renamed (was {name})', { name: e.detail || '' }), archived: t('archived'), restored: t('restored'),
    privacy: t('confidentiality: {level}', { level: t(LEVELS[e.detail]?.label || e.detail || '') }), folder: t('folder: {folder}', { folder: e.detail || '/' }),
    account: t('AI account: {name}', { name: e.detail === 'main settings' ? t('the main settings') : e.detail || '' }),
    moved: t('moved from {name}', { name: e.detail || '' }) }[e.what] || e.what;
  return `${what} ${new Date(e.ts * 1000).toLocaleString([], { dateStyle: 'short', timeStyle: 'short' })} (${e.by === 'assistant' ? t('by the assistant') : t('in the app')})`;
}

/** The fleet-orchestrator connect/bootstrap panel in the space editor. The binding is one per assistant (shared by
 * every space); each space governs separately whether it may dispatch (shown by paintLevel). */
async function openSpaceEditor(sp, prefill = {}) {
  const d = $('#space-dialog'), editing = !!(sp && sp.id);
  if (!state.spaceColors) await loadSpaces();
  $('#space-dialog-title').textContent = editing ? `Edit “${sp.name}”` : 'New space';
  $('#sp-name').value = editing ? sp.name : (prefill.name || '');
  $('#sp-folder').value = editing ? sp.folder : (prefill.folder || '');
  folderPicker($('#sp-folder'));
  $('#sp-tier').value = editing ? sp.tier : 'standard';
  await loadAiAccounts();
  $('#sp-account').innerHTML = accountOptions(editing ? sp.account || '' : '');
  $('#sp-account-row').hidden = !state.aiAccounts.length && !(editing && sp.account);
  $('#sp-hub-row').hidden = !state.status?.fleet;
  $('#sp-hub-pull').checked = !!(editing && sp.hub_pull);
  $('#sp-hub-contribute').checked = !!(editing && sp.hub_contribute);
  $('#sp-code').value = editing ? (sp.code || '') : '';
  $('#sp-instructions').value = editing ? sp.instructions : '';
  $('#sp-notes').value = editing ? sp.notes : ''; $('#sp-notes').closest('form').querySelector('label[for=sp-notes]').hidden = $('#sp-notes').hidden = !editing;
  let color = editing && sp.color ? sp.color : state.spaceColors[state.spaces.length % state.spaceColors.length];
  const paint = () => { $('#sp-colors').innerHTML = state.spaceColors.map(c => `<button type="button" class="swatch" role="radio" aria-checked="${c === color}" aria-label="${c}" style="background:${c}" data-c="${c}"></button>`).join('');
    $('#sp-colors').querySelectorAll('.swatch').forEach(b => b.onclick = () => { color = b.dataset.c; paint(); }); };
  paint();
  let level = editing ? levelOf(sp) : (state.status?.trade?.level || 'internal'); // a profession may start its spaces higher
  const paintLevel = () => {
    $('#sp-privacy').innerHTML = Object.entries(LEVELS).map(([k, v]) => `<button type="button" class="lvl-card ${k}" role="radio" aria-checked="${k === level}" data-l="${k}">${SHIELD_SVG}<span class="lvl-text"><b>${v.label}</b><small>${v.text}</small></span></button>`).join('');
    $('#sp-privacy').querySelectorAll('[data-l]').forEach(b => b.onclick = () => { level = b.dataset.l; paintLevel(); });
  };
  paintLevel();
  $('#sp-archive').hidden = $('#sp-delete').hidden = $('#sp-move').hidden = !editing;
  $('#sp-move').onclick = () => { d.close(); openMoveDialog(sp); };
  $('#sp-archive').textContent = editing && sp.archived ? t('Restore') : t('Archive'); $('#sp-archive').dataset.confirm = '';
  const hist = editing ? (sp.history || []) : [];
  $('#sp-history').hidden = !hist.length;
  $('#sp-history').textContent = hist.length ? t('History') + ' : ' + hist.slice(0, 4).map(spaceEvent).join(' · ') : '';
  $('#sp-delete').dataset.confirm = ''; $('#sp-delete').textContent = 'Delete';
  $('#sp-cancel').onclick = () => d.close();
  $('#space-form').onsubmit = async e => {
    e.preventDefault();
    const body = { name: $('#sp-name').value, folder: $('#sp-folder').value, tier: $('#sp-tier').value, color, instructions: $('#sp-instructions').value, code: $('#sp-code').value, privacy: level };
    if (editing) body.notes = $('#sp-notes').value;
    if (!$('#sp-account-row').hidden) body.account = $('#sp-account').value;
    try {
      const { space } = await post(editing ? `api/spaces/${sp.id}` : 'api/spaces', body);
      if (!$('#sp-hub-row').hidden) {
        const pull = $('#sp-hub-pull').checked, contribute = $('#sp-hub-contribute').checked;
        if (pull !== !!(editing && sp.hub_pull) || contribute !== !!(editing && sp.hub_contribute))
          await post(`api/spaces/${space.id}/hub`, { pull, contribute });
      }
      d.close(); await loadSpaces(); toast(editing ? 'Space saved.' : `Space “${space.name}” created.`);
      if (!editing || location.hash.startsWith('#chat')) { if (location.hash.split('/')[0] !== '#chat') location.hash = '#chat'; await switchSpace(space.id); }
    } catch (err) { toast(err.message); }
  };
  $('#sp-archive').onclick = async e => {
    const b = e.currentTarget;
    if (!sp.archived && b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = t('Archive it? It leaves the list'); return; }
    try { await post(`api/spaces/${sp.id}`, { ...sp, archived: !sp.archived }); d.close(); await loadSpaces(); if (!sp.archived) await switchSpace(0); toast(sp.archived ? 'Space restored.' : 'Space archived: its conversation is kept.'); }
    catch (err) { toast(err.message); }
  };
  $('#sp-delete').onclick = async e => {
    const b = e.currentTarget;
    if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = 'Delete its conversation?'; return; }
    try { await post(`api/spaces/${sp.id}/delete`); d.close(); await loadSpaces(); await switchSpace(0); toast('Space deleted. Its documents are still in the library.'); }
    catch (err) { toast(err.message); }
  };
  loadFolderList();
  d.showModal();
  if (prefill.privacy) $('#sp-privacy').scrollIntoView({ block: 'center' }); else $('#sp-name').focus();
}

/** A space's package (.zip): everything about it, for another assistant. */
async function spacePackage(id) {
  const res = await fetch(`api/spaces/${id}/export`, { credentials: 'same-origin', headers: { 'X-Talixio': '1' } });
  if (res.status === 401) { showLogin(); throw new Error(t('Please sign in.')); }
  if (!res.ok) { const data = await res.json().catch(() => ({})); throw new Error(t(data.error || `Request failed (${res.status})`)); }
  const name = (res.headers.get('Content-Disposition') || '').match(/filename="?([^";]+)/)?.[1] || `space-${id}.zip`;
  return { blob: await res.blob(), name };
}
function saveBlob({ blob, name }) {
  const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = name;
  document.body.append(a); a.click(); a.remove(); setTimeout(() => URL.revokeObjectURL(a.href), 60000);
}

/** Move a space to another of the person's assistants (sent from this page), or by a downloaded package. */
function openMoveDialog(sp) {
  const d = $('#move-dialog'), list = state.assistants || [];
  let pkg = null, done = false;
  const say = (msg, bad = false) => { $('#move-state').textContent = msg; $('#move-state').classList.toggle('danger', bad); };
  $('#move-title').textContent = t('Move “{name}”', { name: sp.name });
  $('#move-to').innerHTML = list.map(a => `<option class="no-i18n" value="${esc(a.id)}">${esc(a.name)}</option>`).join('');
  $('#move-to-row').hidden = $('#move-go').hidden = !list.length;
  $('#move-help').hidden = !!list.length;
  $('#move-open').hidden = $('#move-remove').hidden = true; $('#move-download').hidden = false; $('#move-go').disabled = false;
  $('#move-remove').dataset.confirm = ''; $('#move-remove').textContent = t('Remove it here');
  $('#move-close').textContent = t('Cancel');
  say('');
  const pack = async () => pkg ||= await spacePackage(sp.id);
  const finished = async () => {
    done = true;
    $('#move-go').hidden = $('#move-download').hidden = $('#move-remove').hidden = true; $('#move-to-row').hidden = true;
    $('#move-close').textContent = t('Close');
    await loadSpaces(); if (state.space === sp.id) await switchSpace(0);
  };
  $('#move-download').onclick = async () => {
    try { say(t('Packing the space…')); saveBlob(await pack()); say(t('Downloaded. Import it in the other assistant, then remove it here.')); $('#move-remove').hidden = false; }
    catch (err) { say(err.message, true); }
  };
  $('#move-remove').onclick = async e => {
    const b = e.currentTarget;
    if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = t('Is it in the other assistant? Remove it here'); return; }
    try { await post(`api/spaces/${sp.id}/moved`); await finished(); say(t('Removed here. Its folder is in the trash.')); }
    catch (err) { say(err.message, true); }
  };
  $('#move-form').onsubmit = async e => {
    e.preventDefault();
    const to = $('#move-to').value, name = list.find(a => a.id === to)?.name || to;
    $('#move-go').disabled = true;
    let got;
    try {
      say(t('Packing the space…')); await pack();
      say(t('Sending it to {name}…', { name }));
      const tk = await post(`api/spaces/${sp.id}/move-ticket`, { to });
      let res;
      try { res = await fetch(tk.url + '?t=' + encodeURIComponent(tk.t), { method: 'POST', headers: { 'X-Talixio': '1', 'Content-Type': 'application/zip' }, body: pkg.blob }); }
      catch { throw new Error(t('{name} could not be reached from this page. Download the package and import it there instead.', { name })); }
      const data = await res.json().catch(() => ({}));
      if (!res.ok) throw new Error(t(data.error || `Request failed (${res.status})`));
      got = data.space;
    } catch (err) { say(err.message, true); $('#move-go').disabled = false; $('#move-download').hidden = false; return; }
    try { await post(`api/spaces/${sp.id}/moved`); }
    catch (err) { await loadSpaces(); say(t('It is now in {name}, but could not be removed here: {error}. Delete it here yourself.', { name, error: err.message }), true); $('#move-go').hidden = true; return; }
    await finished();
    const m = got.moved || {};
    say(t('Moved to {name} as “{space}”: {messages} messages, {tasks} tasks, {files} documents.', { name, space: got.name, messages: m.messages || 0, tasks: m.tasks || 0, files: m.files || 0 })
      + (m.code_changed ? ' ' + t('Its task code is now {code} (the old codes still work there).', { code: got.code }) : '')
      + (m.folder_changed ? ' ' + t('Its folder is {folder}.', { folder: got.folder }) : ''));
    $('#move-open').hidden = false; $('#move-open').onclick = () => openAssistant(to);
  };
  $('#move-close').onclick = () => d.close();
  d.onclose = () => { if (!done) pkg = null; };
  d.showModal();
}
$('#space-import').onchange = async e => {
  const f = e.target.files[0]; if (!f) return;
  toast(t('Importing {name}…', { name: f.name }));
  try {
    const res = await fetch('api/spaces/import', { method: 'POST', credentials: 'same-origin', headers: { 'X-Talixio': '1', 'Content-Type': 'application/zip' }, body: f });
    const data = await res.json().catch(() => ({}));
    if (res.status === 401) { showLogin(); return; }
    if (!res.ok) throw new Error(t(data.error || `Request failed (${res.status})`));
    await loadSpaces(); location.hash = '#chat'; await switchSpace(data.space.id);
    toast(t('Space “{name}” imported: {messages} messages, {tasks} tasks, {files} documents.', { name: data.space.name, messages: data.space.moved?.messages || 0, tasks: data.space.moved?.tasks || 0, files: data.space.moved?.files || 0 }));
  } catch (err) { toast(err.message); }
};
