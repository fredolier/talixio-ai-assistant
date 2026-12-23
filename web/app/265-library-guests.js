// People invited: their accounts, the folders opened to them, their journal.

const GUEST_STATE = { active: 'active', invited: 'invitation sent', paused: 'stopped', ended: 'ended' };
const GUEST_DID = { invited: 'was invited', link: 'got a new invitation', opened: 'was given a folder', closed: 'lost a folder', until: 'had their end date changed', paused: 'was stopped', resumed: 'was given access again',
  removed: 'was removed', joined: 'chose a password', in: 'signed in', code: 'turned on the sign-in code', view: 'viewed', download: 'downloaded', zip: 'downloaded everything', add: 'added' };
/** Who changed a file, as the library shows it. */
const byWho = by => by.startsWith('guest: ') ? t('{who} (invited)', { who: by.slice(7) }) : t(RECENT_BY[by] || by);

/** The link shown once, with what to do of it. */
function guestLink(box, link, g) {
  box.hidden = false;
  box.innerHTML = `<p><b>${esc(t('Send this link to {name}', { name: g.name }))}</b></p><input type="text" class="no-i18n" readonly aria-label="${esc(t('Invitation link'))}">
    <p class="muted small">${esc(t('It works once, for 7 days, and is not shown again. Send it to them only: whoever opens it first gets the access.'))}</p>
    <div class="row wrap"><button class="btn small btn-primary" type="button" data-a="copy">${esc(t('Copy the link'))}</button><a class="btn small" data-a="mail">${esc(t('Email'))}</a></div>`;
  box.querySelector('input').value = link;
  box.querySelector('[data-a=copy]').onclick = () => copyText(link);
  box.querySelector('[data-a=mail]').href = `mailto:${encodeURIComponent(g.email)}?subject=${encodeURIComponent(t('Documents shared with you'))}&body=${encodeURIComponent(t('Hello {name},', { name: g.name }) + '\n\n' + t('Here is your invitation to open the documents I share with you. The link works once, for 7 days:') + '\n' + link)}`;
}

function guestCard(g, folder, refresh) {
  const el = document.createElement('div'); el.className = 'share-line guest ' + (g.state === 'active' || g.state === 'invited' ? 'active' : g.state);
  const here = folder && g.folders.find(f => f.folder === folder);
  const until = g.ends ? t('until {date}', { date: fmtDate(g.ends) }) : t('no end date');
  const seen = g.last_in ? t('last sign-in {when}', { when: fmtTime(g.last_in) }) : t('never signed in');
  const conf = g.folders.some(f => f.level === 'confidential');
  el.innerHTML = `<div class="sl-main"><div><span class="sl-for no-i18n">${esc(g.name)}</span> <span class="pill ${g.state === 'active' ? 'on' : 'off'}">${esc(t(GUEST_STATE[g.state]))}</span></div>
      <div class="muted small"><span class="no-i18n">${esc(g.email)}</span> · ${esc(until)} · ${esc(seen)}${conf && !g.code ? ` · ${esc(t('no sign-in code yet: the Confidential folder stays closed'))}` : ''}</div>
      <ul class="guest-folders">${g.folders.map((f, i) => `<li><span class="no-i18n">${esc(f.folder)}</span> <select data-i="${i}" aria-label="${esc(t('What {name} may do in {folder}', { name: g.name, folder: f.folder }))}"><option value="read"${f.add ? '' : ' selected'}>${esc(t('Read'))}</option><option value="add"${f.add ? ' selected' : ''}>${esc(t('Read and add'))}</option><option value="close">${esc(t('Close this folder'))}</option></select></li>`).join('') || `<li class="muted small">${esc(t('No folder is open to them.'))}</li>`}</ul>
      <div class="sl-log" hidden></div><div class="guest-link" hidden></div></div>
    <div class="sl-acts">${folder && !here ? `<button class="btn small btn-primary" data-a="open" type="button">${esc(t('Open this folder to them'))}</button>` : ''}
      <button class="btn small btn-quiet" data-a="log" type="button">${esc(t('Journal'))}</button>
      <button class="btn small btn-quiet" data-a="more" type="button" aria-haspopup="menu" aria-label="${esc(t('Actions for {name}', { name: g.name }))}">${icon('ellipsis')}</button></div>`;
  const act = async (what, body, said) => { try { const r = await post(`api/guests/${g.id}/${what}`, body); if (said) toast(t(said)); await refresh(); return r; } catch (e) { toast(e.message); refresh(); } };
  el.querySelectorAll('select').forEach(s => s.onchange = () => act('folder', { folder: g.folders[+s.dataset.i].folder, add: s.value === 'add', close: s.value === 'close' }, 'Saved.'));
  el.querySelector('[data-a=open]')?.addEventListener('click', () => act('folder', { folder }, 'Folder opened to them.'));
  el.querySelector('[data-a=log]').onclick = async () => {
    const box = el.querySelector('.sl-log');
    if (!box.hidden) { box.hidden = true; return; }
    try { const { log } = await api('api/guests/log?id=' + g.id);
      box.innerHTML = `<ul>${log.map(l => `<li><span class="muted small">${esc(fmtTime(l.ts))}</span> ${esc(t(GUEST_DID[l.action] || l.action))} <span class="no-i18n">${esc(l.what)}</span></li>`).join('')}</ul>`; box.hidden = false;
    } catch (e) { toast(e.message); }
  };
  el.querySelector('[data-a=more]').onclick = e => {
    e.stopPropagation(); const btn = e.currentTarget;
    openRowMenu(btn, [
      { label: t('New invitation (password or phone lost)'), run: async () => { try { const r = await post(`api/guests/${g.id}/link`); await refresh(); guestLink($('#gu-new'), r.link, g); toast(t('Their old password no longer works.')); } catch (err) { toast(err.message); } } },
      { sep: true }, { label: t('Access ends in'), head: true },
      ...[[30, '30 days'], [90, '90 days'], [365, '1 year'], [0, 'No end date']].map(([days, l]) => ({ label: t(l), run: () => act('until', { days }, 'Saved.') })),
      { sep: true },
      g.state === 'paused' ? { label: t('Give access again'), run: () => act('resume', {}, 'Access given again.') } : { label: t('Stop their access now'), run: () => act('pause', {}, 'Access stopped: they are signed out.') },
      { label: t('Remove for good'), danger: true, run: () => {
        const box = el.querySelector('.guest-link'); box.hidden = false;
        box.innerHTML = `<p>${esc(t('Remove {name}? Their account goes; the documents they added stay in your library.', { name: g.name }))}</p><div class="row"><button class="btn small danger" type="button">${esc(t('Remove'))}</button></div>`;
        box.querySelector('button').onclick = () => act('remove', {}, 'Removed.');
      } },
    ]);
  };
  return el;
}

/** Everyone invited; with a folder, the ones who read it first, and a form to invite someone to it. */
async function openGuests(folder = '') {
  const dlg = $('#guests-dialog'), form = $('#gu-form');
  $('#gu-title').textContent = folder ? t('People invited to "{name}"', { name: folder.split('/').pop() }) : t('People invited');
  form.hidden = !folder; $('#gu-pick').hidden = !!folder; $('#gu-new').hidden = true;
  const refresh = async () => {
    const { guests, base } = await api('api/guests');
    const box = $('#gu-list'); box.innerHTML = '';
    const in_ = g => g.folders.some(f => folder === f.folder || folder.startsWith(f.folder + '/'));
    if (!base) box.innerHTML = `<p class="small error">${esc(t('The app does not know its public address yet: set it in Settings → Assistant → Public address.'))}</p>`;
    if (!guests.length) box.insertAdjacentHTML('beforeend', `<div class="placeholder">${esc(t('Nobody is invited yet.'))}</div>`);
    for (const g of guests.sort((a, b) => in_(b) - in_(a))) box.append(guestCard(g, folder, refresh));
  };
  form.reset();
  form.onsubmit = async e => {
    e.preventDefault();
    try {
      const r = await post('api/guests', { name: $('#gu-name').value, email: $('#gu-email').value, folder, add: $('#gu-add').value === '1', days: +$('#gu-days').value });
      form.reset(); guestLink($('#gu-new'), r.link, r.guest); await refresh(); loadLibrary().catch(() => {});
    } catch (err) { toast(err.message); }
  };
  $('#gu-close').onclick = () => dlg.close();
  await refresh().catch(e => toast(e.message));
  if (!dlg.open) dlg.showModal();
}
