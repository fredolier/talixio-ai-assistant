// The simple display a profession asks for, and the first steps on Today.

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
  const { steps, demo } = await api('api/trade'), left = steps.filter(s => !s.done).length;
  box.hidden = !left; if (!left) return;
  box.innerHTML = `<div class="hm-first-head"><div><h3>${esc(t('To get started'))}</h3><p class="muted small">${esc(t('{n} of {all} done', { n: steps.length - left, all: steps.length }))}</p></div>
    <button class="btn btn-quiet small" type="button">${esc(t('Hide'))}</button></div>
    <ul>${steps.map(s => `<li class="${s.done ? 'done' : ''}">${icon(s.done ? 'circle-check-big' : 'circle-dashed')}${s.done ? `<span>${esc(t(s.label))}</span><span class="sr-only">${esc(t('done'))}</span>` : `<a href="${esc(s.href)}">${esc(t(s.label))}</a>`}</li>`).join('')}</ul>${demo.space ? '' : demoCard(demo)}`;
  demoWire(box);
  box.querySelector('button').onclick = () => { try { localStorage.setItem(FIRST_KEY, '1'); } catch { /* until the next visit */ } box.hidden = true; };
  box.querySelector('a[href="#new-space"]')?.addEventListener('click', e => { e.preventDefault(); openSpaceEditor(null); });
}
$('#home-nums').insertAdjacentHTML('beforebegin', '<section id="home-start" class="hm-first card" hidden></section>');

simpleApply();
