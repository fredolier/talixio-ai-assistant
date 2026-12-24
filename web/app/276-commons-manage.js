// The firm's common library, for whoever manages the firm's access: who may open a folder, the trash, the journal.

const COMM_DID = { add: 'added the document', change: 'changed', view: 'viewed', download: 'downloaded', rename: 'renamed', move: 'moved', delete: 'deleted', folder: 'created the folder', rights: 'changed the rights of', restore: 'brought back' };

/** A folder at the top: its name when it is new, its level, and who may do what. */
async function commShare(f) {
  const home = COMM.home, others = home.people.filter(p => !p.manager), first = state.status?.trade?.level === 'confidential' ? 'confidential' : 'internal'; // as the profession's spaces
  const now = f || { everyone: 'read', level: first, people: {} };
  const pick = (name, value, choices) => `<select name="${esc(name)}">${choices.map(([v, l]) => `<option value="${v}"${v === value ? ' selected' : ''}>${esc(t(l))}</option>`).join('')}</select>`;
  const v = await commAsk(f ? t('Who may open “{name}”', { name: f.name }) : t('New folder'), (f ? '' : commField(t('Name'), 'name'))
    + `<label>${esc(t('Everyone in the firm'))} ${pick('everyone', now.everyone, [['edit', 'can read and change'], ['read', 'can read'], ['none', 'does not see it']])}</label>
      ${others.length ? `<fieldset class="comm-people"><legend>${esc(t('And in particular'))}</legend>${others.map(p => `<label><span class="no-i18n">${esc(p.name)}</span> ${pick('p:' + p.id, now.people[p.id] || '', [['', 'like everyone'], ['read', 'can read'], ['edit', 'can read and change']])}</label>`).join('')}</fieldset>` : ''}
      <label>${esc(t('Protection'))} ${pick('level', now.level, Object.entries(COMM_LEVELS))}</label>`, f ? t('Save') : t('Create'),
  { text: t('What you choose holds for all the folders inside. You manage the firm\'s access: you see every folder.') });
  if (!v) return;
  const people = Object.fromEntries(Object.entries(v).filter(([k, x]) => k.startsWith('p:') && x).map(([k, x]) => [k.slice(2), x]));
  commAct(() => commDo('share', { name: f ? f.name : v.name, new: !f, everyone: v.everyone, level: v.level, people }), f ? 'Saved.' : 'Folder created');
}

const commLines = (title, lines) => commAsk(title, `<ul class="comm-lines">${lines || `<li class="muted">${esc(t('Nothing here.'))}</li>`}</ul>`, t('Close'), { cancel: false });
async function commTrash() {
  try {
    const { items } = await commGet('trash');
    const shown = commLines(t('Trash of the common library'), items.map((x, i) => `<li><span><b class="no-i18n">${esc(x.type === 'folder' ? x.path : x.folder + '/' + x.name)}</b> <span class="muted small">${esc(t('until {date}', { date: fmtDate(x.until) }))}</span></span><button class="btn small" type="button" data-i="${i}">${esc(t('Bring back'))}</button></li>`).join(''));
    $('#comm-form').querySelectorAll('[data-i]').forEach(b => b.onclick = () => {
      const x = items[+b.dataset.i]; b.disabled = true;
      commAct(() => commDo('restore', x.type === 'folder' ? { folder: x.path, at: x.deleted_at } : { id: x.id }), 'Brought back.').then(r => { if (r) b.closest('li').remove(); });
    });
    await shown;
  } catch (e) { toast(e.message); }
}
async function commJournal() {
  try {
    const { log } = await commGet('journal');
    await commLines(t('Journal of the common library'), log.map(l => `<li><span><span class="muted small">${esc(fmtDayTime(l.ts))}</span> <b class="no-i18n">${esc(l.name)}</b> ${esc(t(COMM_DID[l.action] || l.action))} <span class="no-i18n">${esc(l.what)}</span></span></li>`).join(''));
  } catch (e) { toast(e.message); }
}
$('#comm-more').onclick = e => { e.stopPropagation(); openRowMenu(e.currentTarget, [{ label: t('Trash'), run: commTrash }, { label: t('Journal'), run: commJournal }]); };
