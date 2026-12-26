// The agent board, « + Git repository » → « Git access »: the git tokens of my agent team, one per forge.
/**
 * 1.277.0 (agent-network 0.77.0): a token is typed in a masked field, sent once with the password, and forgotten by the page.
 * The team tries it at its forge, keeps it, and only says whose it is and until when.
 */
const GT = { list: null, error: '', busy: false, forge: '', removing: false };
const GT_SOON = 30; // days before its last day, from which a token's end is pointed out
/** Where a forge makes a token, and what to tick there. Another forge than these two is a GitLab of one's own. */
const gtHow = forge => forge === 'github.com'
  ? ['https://github.com/settings/personal-access-tokens/new', 'Make a « fine-grained » token: choose the repositories, then Contents and Pull requests in « Read and write ».']
  : [`https://${forge}/-/user_settings/personal_access_tokens`, 'Tick « api » and « write_repository », with a last day. It can then write to every branch of your repositories: protect main in GitLab.'];
const gtDays = until => until ? Math.ceil((new Date(until + 'T00:00:00') - Date.now()) / 864e5) : null;
async function gtLoad() {
  GT.error = ''; GT.busy = true; gtRender();
  try { GT.list = (await api('api/team/git-tokens')).tokens || []; } catch (e) { GT.error = e.message; }
  GT.busy = false; gtRender();
}
function gtRow(k) {
  const days = gtDays(k.until), day = k.until ? new Date(k.until + 'T00:00:00').toLocaleDateString(LOCALE) : '';
  const says = k.who === '' && k.fault === 'no token' ? [esc(t('No token'))] : [
    k.fault ? `<span class="no-i18n">${esc(k.fault)}</span>` : esc(t('Account {who}', { who: k.who || '?' })),
    day ? esc(days <= GT_SOON ? t('ends on {day}: make a new one', { day }) : t('until {day}', { day })) : '',
    k.project ? esc(t('only for the project {name}', { name: k.project })) : '',
    esc(k.given ? t('given from here') : t('set in the team\'s own settings'))].filter(Boolean);
  return `<li class="rp-row" data-forge="${esc(k.forge)}"><div class="rp-who"><b class="no-i18n">${esc(k.forge)}</b><span class="muted small">${says.join(' · ')}</span></div>
    <div class="rp-acts">${k.project ? '' : `<button type="button" class="btn small" data-gt="give" aria-label="${esc(t(k.who ? 'Replace' : 'Give a token'))} : ${esc(k.forge)}">${esc(t(k.who ? 'Replace' : 'Give a token'))}</button>`}
    ${k.given ? `<button type="button" class="btn btn-quiet small" data-gt="remove" aria-label="${esc(t('Remove'))} : ${esc(k.forge)}">${esc(t('Remove'))}</button>` : ''}</div></li>`;
}
function gtRender() {
  const box = $('#gt-list');
  if (GT.busy) box.innerHTML = `<p class="muted small" role="status">${esc(t('Asking GitHub and GitLab…'))}</p>`;
  else if (GT.error) box.innerHTML = `<p role="status" class="no-i18n">${esc(GT.error)}</p><button type="button" class="btn small" data-gt-again>${esc(t('Try again'))}</button>`;
  else box.innerHTML = `<ul class="rp-list">${(GT.list || []).map(gtRow).join('')}</ul>`;
}
/** The fields never keep what was typed: emptied when the form opens, is left, or has been sent. */
function gtForm(forge, removing = false) {
  GT.forge = forge; GT.removing = removing;
  $('#gt-token').value = $('#gt-pw').value = ''; $('#gt-state').textContent = '';
  $('#gt-form').hidden = !forge; if (!forge) return;
  const [url, how] = gtHow(forge);
  $('#gt-for').textContent = removing ? t('Remove the token given for {forge}? The one in the team\'s own settings serves again, if there is one.', { forge }) : t('A token for {forge}', { forge });
  $('#gt-how').hidden = $('#gt-token-row').hidden = removing; $('#gt-token').required = !removing;
  $('#gt-how').innerHTML = `<a href="${esc(url)}" target="_blank" rel="noopener noreferrer">${esc(t('Make one'))}</a>. ${esc(t(how))}`;
  $('#gt-go').textContent = removing ? t('Remove') : t('Try it and keep it');
  $(removing ? '#gt-pw' : '#gt-token').focus();
}
async function gtSend() {
  const forge = GT.forge, removing = GT.removing, body = { forge, password: $('#gt-pw').value, ...(removing ? {} : { token: $('#gt-token').value.trim() }) };
  $('#gt-go').disabled = true; $('#gt-state').textContent = removing ? '' : t('Trying it at {forge}…', { forge });
  try {
    const r = await post(removing ? 'api/team/git-tokens/remove' : 'api/team/git-tokens', body);
    gtForm(''); toast(removing ? t('Removed.') : t('Kept. {forge} knows it as {who}.', { forge, who: r.who || '?' }));
    gtLoad(); rpLoad();
  } catch (e) { $('#gt-pw').value = ''; $('#gt-state').textContent = e.message; }
  $('#gt-go').disabled = false;
}
function gtWire() {
  $('#ab-tokens-git').ontoggle = e => { if (e.target.open) gtLoad(); else gtForm(''); };
  $('#gt-list').addEventListener('click', e => {
    if (e.target.closest('[data-gt-again]')) { gtLoad(); return; }
    const b = e.target.closest('[data-gt]'); if (b) gtForm(b.closest('[data-forge]').dataset.forge, b.dataset.gt === 'remove');
  });
  $('#gt-form').onsubmit = e => { e.preventDefault(); gtSend(); };
  $('#gt-cancel').onclick = () => gtForm('');
}
