// Links for people outside.

// ---- shared links (documents for people outside) ----
const SHARE_STATE = { active: 'active', expired: 'expired', revoked: 'revoked', missing: 'document deleted' };
function shareLine(s, opts = {}) {
  const until = s.expires ? t('until {date}', { date: fmtDate(s.expires) }) : t('no end date');
  const seen = s.views ? t(s.views === 1 ? 'opened once, last {when}' : 'opened {n} times, last {when}', { n: s.views, when: fmtTime(s.last_access) }) : t('not opened yet');
  const el = document.createElement('div'); el.className = 'share-line ' + s.state;
  el.innerHTML = `<div class="sl-main">${opts.withName ? `<b>${s.file_id ? '' : '📁 '}${esc(s.path || s.name)}</b>` : ''}
      <div>${s.label ? `<span class="sl-for">${esc(t('For {who}', { who: s.label }))}</span>` : `<span class="muted">${esc(t('Link'))} #${s.id}</span>`}
      <span class="pill ${s.state === 'active' ? 'on' : 'off'}">${esc(SHARE_STATE[s.state] || s.state)}</span></div>
      <div class="muted small"><span>${esc(until)}</span> · <span>${esc(seen)}</span>${s.password ? ` · <span>${esc(t('password'))}</span>` : ''}${s.download ? '' : ` · <span>${esc(t('view only'))}</span>`}${s.created_by === 'assistant' ? ` · <span>${esc(t('made by the assistant'))}</span>` : ''}</div>
      <div class="sl-log" hidden></div></div>
    <div class="sl-acts">${s.state === 'active' ? `<button class="btn small btn-primary" data-a="copy" type="button">Copy link</button>
      <a class="btn small" data-a="mail" href="mailto:?subject=${encodeURIComponent(s.name)}&body=${encodeURIComponent((s.message ? s.message + '\n\n' : '') + s.url)}">Email</a>
      <button class="btn small" data-a="extend" type="button" title="30 more days from today">+30 days</button>` : ''}
      <button class="btn small btn-quiet" data-a="log" type="button">Who opened it</button>
      ${s.state === 'active' ? '<button class="btn small btn-quiet danger" data-a="revoke" type="button">Revoke</button>' : ''}</div>`;
  const q = a => el.querySelector(`[data-a=${a}]`);
  q('copy')?.addEventListener('click', () => copyText(s.url));
  q('extend')?.addEventListener('click', async () => { try { await post(`api/shares/${s.id}`, { days: 30 }); toast('Extended by 30 days from today.'); opts.refresh?.(); } catch (e) { toast(e.message); } });
  q('revoke')?.addEventListener('click', async e => {
    const b = e.currentTarget;
    if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = 'Revoke now?'; return; }
    try { await post(`api/shares/${s.id}/revoke`); toast('Link revoked: it no longer opens.'); opts.refresh?.(); } catch (err) { toast(err.message); }
  });
  q('log').addEventListener('click', async () => {
    const box = el.querySelector('.sl-log');
    if (!box.hidden) { box.hidden = true; return; }
    const { log } = await api(`api/shares/${s.id}/log`);
    const what = { open: 'opened the page', view: 'viewed', download: 'downloaded', zip: 'downloaded everything' };
    box.innerHTML = log.length ? `<ul>${log.map(l => `<li><span class="muted small">${esc(fmtTime(l.ts))}</span> ${esc(t(what[l.action] || l.action))}${l.name ? ' ' + esc(l.name) : ''} <span class="muted small" title="${esc(l.agent)}">${esc(l.ip)}</span></li>`).join('')}</ul>` : `<p class="muted small">${esc(t('Nobody has opened it yet.'))}</p>`;
    box.hidden = false;
  });
  return el;
}

/** A Confidential space's documents: password required, 30 days at most. A Secret one's: not shared. */
function shareLevel(level) {
  const note = $('#sh-level'), days = $('#sh-days');
  note.hidden = level === 'internal'; note.className = 'sh-level ' + level;
  note.innerHTML = level === 'secret' ? SHIELD_SVG + '<span>Secret space: nothing from it can be shared outside.</span>'
    : level === 'confidential' ? SHIELD_SVG + '<span>Confidential space: a password of at least 10 characters is required, and the link ends within 30 days.</span>' : '';
  $('#sh-password').required = level === 'confidential';
  $('#sh-password').minLength = level === 'confidential' ? 10 : 4;
  $('#sh-password').placeholder = level === 'confidential' ? 'Required' : 'Optional';
  for (const o of days.options) o.hidden = level !== 'internal' && (o.value === '0' || +o.value > 30);
  if (level !== 'internal' && (days.value === '0' || +days.value > 30)) days.value = '7';
  $('#sh-form').querySelector('[type=submit]').disabled = level === 'secret';
}

/** Share one file ({file: id}) or a folder ({folder: path}): its links, and a form for a new one. */
async function openShare(what, name) {
  const dlg = $('#share-dialog');
  $('#sh-title').textContent = t('Share "{name}"', { name });
  $('#sh-what').textContent = what.folder ? t('The folder {path} and its subfolders, as they are when the link is opened.', { path: what.folder }) : t('This document only.');
  const refresh = async () => {
    const { shares, base, level } = await api('api/shares?scope=active&' + (what.file ? 'file=' + what.file : 'folder=' + encodeURIComponent(what.folder)));
    shareLevel(level || 'internal');
    const box = $('#sh-existing'); box.innerHTML = '';
    if (!base) box.innerHTML = `<p class="small error">${esc(t('The app does not know its public address yet: set it in Settings → Assistant → Public address.'))}</p>`;
    if (shares.length) { const h = document.createElement('h4'); h.textContent = t('Active links'); box.append(h); }
    for (const s of shares) box.append(shareLine(s, { refresh }));
  };
  $('#sh-form').reset();
  $('#sh-form').onsubmit = async e => {
    e.preventDefault();
    try {
      const { share } = await post('api/shares', { ...what, label: $('#sh-label').value, message: $('#sh-message').value, days: +$('#sh-days').value,
        password: $('#sh-password').value, download: $('#sh-download').checked, notify: $('#sh-notify').checked });
      copyText(share.url);
      toast('Link created and copied.');
      $('#sh-form').reset(); refresh(); loadLibrary().catch(() => {});
    } catch (err) { toast(err.message); }
  };
  $('#sh-close').onclick = () => dlg.close();
  await refresh().catch(e => toast(e.message));
  dlg.showModal();
}

async function openSharesManager() {
  const dlg = $('#shares-dialog');
  const refresh = async () => {
    const { shares } = await api('api/shares?scope=' + ($('#shs-all').checked ? 'all' : 'active'));
    const box = $('#shs-list'); box.innerHTML = '';
    if (!shares.length) box.innerHTML = `<div class="placeholder">${esc(t('No shared links. Open a document or a folder and press Share.'))}</div>`;
    for (const s of shares) box.append(shareLine(s, { withName: true, refresh }));
  };
  $('#shs-all').onchange = () => refresh().catch(e => toast(e.message));
  $('#shs-close').onclick = () => dlg.close();
  await refresh().catch(e => toast(e.message));
  dlg.showModal();
}
$('#viewer-share').onclick = () => lib.file && openShare({ file: lib.file.id }, lib.file.name);
const isVideo = f => (f.mime || '').startsWith('video/');
const Library_join = (folder, name) => (folder === '/' ? '' : folder) + '/' + name;
