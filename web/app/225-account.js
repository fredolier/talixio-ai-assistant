// My account: one page for what is the person's own: assistants, sign-in, devices, the AI left, language and theme.

// ---- my account (1.256.0, docs/design/admin.md) ----
// It gathers and links: each thing keeps its one place to be changed (Settings → Security), its list and its route.
/** The ways in, in the order they help: [card in Settings → Security, icon, name, what it is for]. */
const ACCOUNT_WAYS = {
  passkeys: ['passkeys-card', 'key-round', 'Passkeys', 'Your fingerprint or your face, instead of the password'],
  mail: ['mailstep-card', 'mail', 'Code by email', 'Asked in a browser this assistant does not know'],
  totp: ['totp-card', 'smartphone', 'Authenticator app', 'A code from your phone, after the password'],
  password: ['pw-card', 'lock', 'Password', 'Changing it signs out your other devices'],
};
/** One line that leads somewhere. title and value are text already in the person's language, or a name. */
function accountLine({ href, ic, title, hint = '', value = '', on = false, attrs = '' }) {
  return `<li><a class="acct-row" href="${esc(href)}"${attrs}>${ic}<span class="acct-t"><b class="no-i18n">${esc(title)}</b>${hint ? `<small>${esc(hint)}</small>` : ''}</span>`
    + `${value ? `<span class="acct-v no-i18n${on ? ' on' : ''}">${esc(value)}</span>` : ''}${icon('chevron-right', 'acct-go')}</a></li>`;
}
async function loadAccount() {
  if (!state.status) await refreshStatus();
  accountHead(); accountAssistants(); accountDisplay(); accountTalia();
  await Promise.all([accountPart('#acct-signin', accountSignin), accountPart('#acct-devices', loadDevices), accountPart('#acct-ai', accountAi)]);
}
/** One part that cannot be read says so in its place; the others still show. It is hidden, not emptied: the next reading fills it again. */
async function accountPart(sel, load) {
  const box = $(sel); let err = '';
  try { await load(); } catch (e) { err = t('This could not be read: {e}', { e: e.message }); }
  box.parentElement.querySelector('.acct-err')?.remove(); box.hidden = !!err;
  if (err) box.insertAdjacentHTML('beforebegin', `<p class="acct-err">${esc(err)}</p>`);
}
function accountHead() {
  const me = state.status?.assistant || {}, name = me.name || state.status?.name || '';
  $('#acct-who').innerHTML = `${avatarHtml(me.id || name)}<div><b class="no-i18n">${esc(name)}</b><span id="acct-mail" class="muted no-i18n"></span></div>`;
  $('#acct-note').hidden = !me.id; // someone else runs the server
}
function accountAssistants() {
  const list = state.assistants || [], me = state.status?.assistant || {};
  $('#acct-assistants-sec').hidden = !list.length;
  $('#acct-assistants').innerHTML = `<li class="acct-row" aria-current="true">${avatarHtml(me.id)}<span class="acct-t"><b class="no-i18n">${esc(me.name)}</b></span><span class="acct-v on">${esc(t('You are here'))}</span></li>`
    + list.map(a => accountLine({ href: a.url, ic: avatarHtml(a.id), title: a.name || a.id, value: t('Open'), attrs: ` data-to="${esc(a.id)}"` })).join('');
}
$('#acct-assistants').onclick = e => { const a = e.target.closest('[data-to]'); if (a) { e.preventDefault(); openAssistant(a.dataset.to); } }; // with a ticket: no second sign-in
async function accountSignin() {
  const [s, k] = await Promise.all([api('api/security'), api('api/passkeys')]), n = k.passkeys.length;
  const state_ = { passkeys: [n > 0, n ? String(n) : t('none')], mail: [s.mail.on, t(s.mail.on ? 'on' : 'off')], totp: [s.totp, t(s.totp ? 'on' : 'off')], password: [false, ''] };
  $('#acct-signin').innerHTML = (n || s.mail.on || s.totp ? '' : `<p class="acct-tip">${icon('triangle-alert')}<span>${esc(t('Your password alone opens this assistant. Add a passkey or a code by email.'))}</span></p>`)
    + `<ul class="acct-rows">${Object.entries(ACCOUNT_WAYS).map(([id, [card, ic, title, hint]]) =>
      accountLine({ href: '#settings/security', ic: icon(ic), title: t(title), hint: t(hint), value: state_[id][1], on: state_[id][0], attrs: ` data-card="${card}"` })).join('')}</ul>`;
  $('#acct-mail').textContent = s.mail.email;
}
// Settings → Security opens on the card of the line touched
$('#view-account').addEventListener('click', e => { const a = e.target.closest('[data-card]'); if (a) sectionTabs('security', a.dataset.card); });
async function accountAi() {
  $('#acct-ai').innerHTML = gaugeHtml(await api('api/gauge'), 'acct-gauge-h')
    + `<ul class="acct-rows">${accountLine({ href: '#activity', ic: icon('chart-column'), title: t('See what was used') })}</ul>`;
}
/** Talia is an app of its own, on the phone and the PC; inside it there is nothing left to get. */
function accountTalia() {
  $('#acct-talia').innerHTML = window.TaliaNative ? '' : accountLine({ href: '#talia/get', ic: icon('audio-lines'), title: t('Download Talia'), hint: t('Your assistant by voice, on your Android phone and your PC'), attrs: ' data-view="talia"' });
}
/** Language and theme, both kept on this device: on a phone there is no account menu to change them from. */
function accountDisplay() {
  const options = (labels, cur) => Object.entries(labels).map(([v, l]) => `<option value="${v}"${v === cur ? ' selected' : ''}>${esc(t(l))}</option>`).join('');
  $('#acct-lang').innerHTML = options(LANG_LABEL, langPref()); $('#acct-theme').innerHTML = options(THEME_LABEL, themePref().mode || '');
  $('#acct-links').innerHTML = (state.status?.colleagues ? accountLine({ href: '#colleagues', ic: icon('users'), title: orgName(), hint: t('The people of your firm and their access') }) : '')
    + accountLine({ href: '#settings', ic: icon('settings'), title: t('All the settings') });
}
$('#acct-lang').onchange = e => setLang(e.target.value);
$('#acct-theme').onchange = e => saveTheme({ ...themePref(), mode: e.target.value });
$('#acct-logout').onclick = () => $('#logout').click();
// ---- end of my account ----
