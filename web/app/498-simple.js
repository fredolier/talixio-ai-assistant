// The simple display a profession asks for, the first steps on Today, and the look (theme, colour, logo) of one customer.

// ---- the simple display (1.247.0, docs/design/trades.md) ----
// A profession can ask for it (Trade, 'simple'): what only concerns whoever runs the server goes out of sight (models, connectors,
// server names, logs). Nothing is stopped; « Show technical details » (Settings → Essentials → Appearance) brings it all back on
// this device. The class .simple does it in app.css; the lists drawn by script ask simpleOn().
function simpleOn() {
  const root = document.documentElement;
  return !!(state.status?.trade || tradeStored(TRADE_KEY))?.simple && !root.classList.contains('show-tech');
}
/** The entries of the Assistant space left out, and those of the search. */
function simpleHides(id) { return simpleOn() && ['system', 'scripts', 'digest', 'files', 'library', 'learning', 'usage', 'problems', 'tools', 'budget'].includes(id); }
function simpleApply() { document.documentElement.classList.toggle('simple', simpleOn()); }

/** The mailbox in three questions: which service, which address, which password. The service fills in the servers. */
const MAIL_SERVICES = [
  ['microsoft', 'Outlook / Microsoft 365', 'outlook.office365.com', 'smtp.office365.com', '587'], ['gmail', 'Gmail / Google Workspace', 'imap.gmail.com', 'smtp.gmail.com', '465'],
  ['ovh', 'OVH', 'ssl0.ovh.net', 'ssl0.ovh.net', '465'], ['orange', 'Orange', 'imap.orange.fr', 'smtp.orange.fr', '465'],
  ['infomaniak', 'Infomaniak', 'mail.infomaniak.com', 'mail.infomaniak.com', '465'], ['gandi', 'Gandi', 'mail.gandi.net', 'mail.gandi.net', '465'],
];
function simpleMailbox(card) {
  const val = k => card.querySelector('#set-TALIXIO_MAILBOX_' + k), host = val('IMAP_HOST')?.value.trim();
  if (!val('IMAP_HOST') || card.querySelector('#mail-service')) return;
  const now = MAIL_SERVICES.find(s => s[2] === host)?.[0] || (host ? 'other' : '');
  const el = document.createElement('div'); el.className = 'field simple-only';
  el.innerHTML = `<div class="fbody"><div class="top"><label for="mail-service">${esc(t('Your mail service'))}</label></div>
    <select id="mail-service"><option value="">${esc(t('None'))}</option>${MAIL_SERVICES.map(([id, name]) => `<option class="no-i18n" value="${id}">${esc(name)}</option>`).join('')}<option value="other">${esc(t('Another one'))}</option></select>
    <p class="help" id="mail-service-help"></p></div>`;
  card.querySelector('.fields').prepend(el);
  const sel = el.querySelector('select'); sel.value = now;
  const show = () => {
    card.classList.toggle('mail-other', sel.value === 'other'); card.classList.toggle('mail-ms', sel.value === 'microsoft'); card.classList.toggle('mail-none', !sel.value);
    const adv = card.querySelector('details.adv'); if (adv && sel.value === 'other') adv.open = true;
    el.querySelector('.help').textContent = t({ '': 'Choose it to have your emails sorted and drafts prepared. Nothing is sent without your approval.', gmail: 'Google asks for an app password, made for the assistant: myaccount.google.com/apppasswords. Your usual password does not work.',
      microsoft: state.microsoft?.configured === false ? 'Whoever runs your assistant must first allow the sign-in with Microsoft.' : 'No password here: save, then sign in with Microsoft.', other: 'Your mail service gives these addresses on its help pages.' }[sel.value] ?? 'The address and password you use to read your emails.');
  };
  sel.onchange = () => {
    const s = MAIL_SERVICES.find(x => x[0] === sel.value), set = (k, v) => { const f = val(k); if (f) f.value = v; };
    if (sel.value !== 'other') { set('IMAP_HOST', s?.[2] || ''); set('SMTP_HOST', s?.[3] || ''); set('IMAP_PORT', '993'); set('SMTP_PORT', s?.[4] || '465'); }
    set('AUTH', sel.value === 'microsoft' ? 'microsoft' : 'password'); show(); setDirty(); showMsMail();
  };
  sel.onshow = show; show();
}
/** Google and Microsoft need an application set up on the server: until then, one line instead of its steps and buttons. */
function simpleReady(id, g) {
  $(`#${id}-card`).dataset.ready = g.configured || g.connected ? 'yes' : 'no';
  if (simpleOn() && !g.configured && !g.connected) $(`#${id}-status`).innerHTML = `<p class="muted small">${esc(t('Whoever runs your assistant turns this on for you.'))}</p>`;
  if (id === 'microsoft') document.querySelector('.group-card.mail-ms #mail-service')?.onshow?.();
}
/** After the settings were drawn: a card with nothing left for this person goes, the mailbox gets its question. */
function simpleSettings() {
  if (!simpleOn()) return;
  document.querySelectorAll('#view-settings .group-card').forEach(c => { if (c.querySelector('.field') && !c.querySelector('.field:not(.expert)')) c.hidden = true; });
  $('#mcp-card').hidden = true;
  const mail = document.querySelector('#view-settings .group-card[data-id=mailbox]'); if (mail) simpleMailbox(mail);
}
// ---- end of the simple display ----

// ---- the first steps, on Today ----
const FIRST_KEY = LSK + 'talixio.first.hidden';
async function homeFirstSteps() {
  let hidden = false; try { hidden = localStorage.getItem(FIRST_KEY) === '1'; } catch { /* shown */ }
  const box = $('#home-start'); if (!simpleOn() || hidden) { box.hidden = true; return; }
  const steps = (await api('api/trade')).steps, left = steps.filter(s => !s.done).length;
  box.hidden = !left; if (!left) return;
  box.innerHTML = `<div class="hm-first-head"><div><h3>${esc(t('To get started'))}</h3><p class="muted small">${esc(t('{n} of {all} done', { n: steps.length - left, all: steps.length }))}</p></div>
    <button class="btn btn-quiet small" type="button">${esc(t('Hide'))}</button></div>
    <ul>${steps.map(s => `<li class="${s.done ? 'done' : ''}">${icon(s.done ? 'circle-check-big' : 'circle-dashed')}${s.done ? `<span>${esc(t(s.label))}</span><span class="sr-only">${esc(t('done'))}</span>` : `<a href="${esc(s.href)}">${esc(t(s.label))}</a>`}</li>`).join('')}</ul>`;
  box.querySelector('button').onclick = () => { try { localStorage.setItem(FIRST_KEY, '1'); } catch { /* until the next visit */ } box.hidden = true; };
  box.querySelector('a[href="#new-space"]')?.addEventListener('click', e => { e.preventDefault(); openSpaceEditor(null); });
}
$('#home-nums').insertAdjacentHTML('beforebegin', '<section id="home-start" class="hm-first card" hidden></section>');

// ---- the look: theme, colour and logo (Theme) ----
const LOOK = { logo: null };
function lookCard(groups) {
  const f = Object.fromEntries((groups.find(g => g.id === 'theme')?.fields || []).map(x => [x.key.replace('TALIXIO_THEME', '').slice(1) || 'id', x])); if (!f.id) return;
  let card = $('#look-card'); if (!card) { $('#appearance-card').insertAdjacentHTML('beforebegin', '<div class="card set-card" id="look-card"></div>'); card = $('#look-card'); }
  LOOK.logo = null;
  const off = x => x.locked ? ' disabled' : '', hex = /^#[0-9a-f]{6}$/i.test(f.COLOR.value) ? f.COLOR.value : '';
  card.innerHTML = `<h4>${esc(t('Your colours'))}</h4><p class="muted small">${esc(t('The look of the app on all your devices, on the sign-in page and on the pages you share.'))}</p>
    <form id="look-form" class="fields"><label for="look-id">${esc(t('Theme'))}</label><select id="look-id"${off(f.id)}>${Object.entries(f.id.options).map(([v, l]) => `<option value="${esc(v)}"${v === f.id.value ? ' selected' : ''}>${esc(t(l))}</option>`).join('')}</select>
      <label class="check"><input id="look-own" type="checkbox"${hex ? ' checked' : ''}${off(f.COLOR)}> <span>${esc(t('A main colour of your own'))}</span></label>
      <input id="look-color" type="color" value="${esc(hex || document.documentElement.dataset.house || '#0f766e')}" aria-label="${esc(t('Main colour'))}"${off(f.COLOR)}${hex ? '' : ' hidden'}>
      <p class="muted small">${esc(t('A light colour is darkened, so that white text can be read on it.'))}</p>
      <label for="look-pick">${esc(t('Logo'))}</label><div class="row wrap"><img id="look-img" alt="" hidden><button id="look-pick" class="btn small" type="button"${off(f.LOGO)}>${esc(t('Choose a picture'))}</button><input id="look-logo" type="file" hidden accept="image/png,image/jpeg,image/webp,image/svg+xml"${off(f.LOGO)}>
        <button id="look-none" class="btn btn-quiet small" type="button"${f.LOGO.set && !f.LOGO.locked ? '' : ' hidden'}>${esc(t('Remove the logo'))}</button></div>
      <p class="muted small">${esc(t('PNG, JPEG, WebP or SVG, 64 KB at most. A square picture reads best.'))}</p>
      <p class="error" role="alert"></p><div class="row"><button class="btn btn-primary" type="submit">${esc(t('Save'))}</button></div></form>`;
  const form = $('#look-form'), err = form.querySelector('.error'), img = $('#look-img');
  const url = getComputedStyle(document.documentElement).getPropertyValue('--logo').match(/url\(["']?(.+?)["']?\)/)?.[1]; if (url) { img.src = url; img.hidden = false; }
  $('#look-pick').onclick = () => $('#look-logo').click();
  $('#look-own').onchange = e => { $('#look-color').hidden = !e.target.checked; };
  $('#look-none').onclick = () => { LOOK.logo = ''; img.hidden = true; $('#look-logo').value = ''; $('#look-none').hidden = true; };
  $('#look-logo').onchange = e => {
    const file = e.target.files[0]; err.textContent = ''; if (!file) return;
    if (file.size > 65536) { err.textContent = t('This picture is too big: 64 KB at most.'); e.target.value = ''; return; }
    const r = new FileReader(); r.onload = () => { LOOK.logo = r.result; img.src = r.result; img.hidden = false; }; r.readAsDataURL(file);
  };
  form.onsubmit = async e => {
    e.preventDefault(); err.textContent = '';
    const values = { TALIXIO_THEME: $('#look-id').value, TALIXIO_THEME_COLOR: $('#look-own').checked ? $('#look-color').value : '', ...(LOOK.logo !== null ? { TALIXIO_THEME_LOGO: LOOK.logo } : {}) };
    for (const [k, x] of [['TALIXIO_THEME', f.id], ['TALIXIO_THEME_COLOR', f.COLOR], ['TALIXIO_THEME_LOGO', f.LOGO]]) if (x.locked || (k in values && k !== 'TALIXIO_THEME_LOGO' && values[k] === x.value)) delete values[k];
    if (!Object.keys(values).length) return;
    const b = form.querySelector('[type=submit]'); b.disabled = true;
    try { await post('api/settings', { changes: values }); location.reload(); } // drawn by the server
    catch (x) { err.textContent = x.message; b.disabled = false; }
  };
}
// ---- end of the look ----
simpleApply();
