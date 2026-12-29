// The agent board, « AI sign-ins »: the Google and Claude accounts the sessions of my agent team run on.
/**
 * 1.303.0 (agent-network 0.90.0): the team gives the maker's own page to open, the person signs in there and gives back the
 * code it shows. The page forgets the code once sent; the sign-in stays on the sessions machine.
 */
const SI = { list: null, error: '', busy: false, tool: '', step: '' };
const SI_TOOLS = {
  gemini: { name: 'Google', what: 'Gemini codes alone on a task, on your Google plan', go: 'Connect Google', again: 'Change account' },
  claude: { name: 'Claude', what: 'Claude Code, on your Claude plan', go: 'Renew', again: 'Renew' },
};
async function siLoad() {
  SI.error = ''; SI.busy = true; siRender();
  try { SI.list = (await api('api/team/sign-ins')).sign_ins || []; } catch (e) { SI.error = e.message; }
  SI.busy = false; siRender();
}
function siRow(s) {
  const k = SI_TOOLS[s.tool]; if (!k) return '';
  const signed = s.state === 'signed', since = s.since ? new Date(s.since * 1000).toLocaleDateString(LOCALE) : '';
  const says = [esc(t(k.what)), s.fault ? `<span class="no-i18n">${esc(s.fault)}</span>` : esc(signed ? s.who ? t('Account {who}', { who: s.who }) : t('Connected') : t('Not connected')), since ? esc(t('since {day}', { day: since })) : ''].filter(Boolean);
  // Claude's first sign-in is made on the sessions machine
  const first = s.tool === 'claude' && !signed && !s.fault;
  return `<li class="rp-row" data-tool="${esc(s.tool)}"><div class="rp-who"><b class="no-i18n">${esc(k.name)}</b><span class="muted small">${says.join(' · ')}${first ? ' · ' + esc(t('the first time is done on the sessions machine')) : ''}</span></div>
    <div class="rp-acts">${first ? '' : `<button type="button" class="btn small${signed ? '' : ' btn-primary'}" data-si="begin" aria-label="${esc(t(signed ? k.again : k.go))} : ${esc(k.name)}">${esc(t(signed ? k.again : k.go))}</button>`}
    ${signed && s.tool === 'gemini' ? `<button type="button" class="btn btn-quiet small" data-si="forget" aria-label="${esc(t('Disconnect'))} : ${esc(k.name)}">${esc(t('Disconnect'))}</button>` : ''}</div></li>`;
}
function siRender() {
  const box = $('#si-list');
  if (SI.busy) box.innerHTML = `<p class="muted small" role="status">${esc(t('Asking my agent team…'))}</p>`;
  else if (SI.error) box.innerHTML = `<p role="status" class="no-i18n">${esc(SI.error)}</p><button type="button" class="btn small" data-si-again>${esc(t('Try again'))}</button>`;
  else box.innerHTML = `<ul class="rp-list">${(SI.list || []).map(siRow).join('')}</ul>`;
}
/** One step of the form: 'begin' and 'forget' ask the password, 'code' what the maker's page shows. The fields never keep what was typed. */
function siForm(tool, step = '', { address = '', asked = '' } = {}) {
  SI.tool = tool; SI.step = step;
  $('#si-pw').value = $('#si-code').value = ''; $('#si-state').textContent = '';
  $('#si-form').hidden = !tool; if (!tool) return;
  const maker = SI_TOOLS[tool].name, code = step === 'code';
  $('#si-pw-row').hidden = code; $('#si-pw').required = !code;
  $('#si-code-row').hidden = !code; $('#si-code').required = code;
  $('#si-for').textContent = asked || (step === 'forget' ? t('Disconnect {maker}? The sessions of my agent team can no longer use it.', { maker })
    : code ? t('Sign in on the page of {maker}, then paste here the code it shows.', { maker }) : t('Connect your {maker} account', { maker }));
  $('#si-for').classList.toggle('no-i18n', !!asked);
  $('#si-open').hidden = !address; if (address) { $('#si-open').href = address; $('#si-open').textContent = t('Open the page of {maker}', { maker }); }
  $('#si-code-label').textContent = asked ? t('Your answer') : t('The code shown by the page');
  // the password asked first is Talixio's own: said, or it is taken for the maker's
  const begin = step === 'begin'; $('#si-how').hidden = !begin;
  if (begin) $('#si-how').textContent = t('You sign in with {maker} itself: a button opens its page at the next step, and Talixio never sees your {maker} password. First, your Talixio password confirms that it is you.', { maker });
  $('#si-note').hidden = tool !== 'gemini' || !begin;
  $('#si-go').textContent = step === 'forget' ? t('Disconnect') : begin ? t('Prepare the page of {maker}', { maker }) : t('Continue');
  $(address ? '#si-open' : code ? '#si-code' : '#si-pw').focus();
}
async function siSend() {
  const { tool, step } = SI, secret = step === 'code' ? { code: $('#si-code').value.trim() } : { password: $('#si-pw').value };
  $('#si-go').disabled = true;
  $('#si-state').textContent = step === 'begin' ? t('Preparing the page. The first time takes a minute or two.') : t('One moment…');
  try {
    const r = await post('api/team/sign-ins' + (step === 'begin' ? '' : '/' + step), { tool, ...secret });
    if (SI.tool !== tool || SI.step !== step) return; // left meanwhile
    if (step === 'begin') siForm(tool, 'code', { address: r.address });
    else if (r.state === 'choice') siForm(tool, 'code', { asked: r.asked });
    else if (r.state === 'over') { siForm(tool, 'begin'); $('#si-state').textContent = r.why; } // a code is good once: from the start
    else { siForm(''); toast(step === 'forget' ? t('Disconnected.') : t('Connected.')); siLoad(); }
  } catch (e) { $('#si-pw').value = $('#si-code').value = ''; $('#si-state').textContent = e.message; }
  finally { $('#si-go').disabled = false; }
}
function siWire() {
  $('#ab-signs-btn').onclick = () => abTool('ab-signs', () => { siForm(''); siLoad(); });
  $('#si-list').addEventListener('click', e => {
    if (e.target.closest('[data-si-again]')) { siLoad(); return; }
    const b = e.target.closest('[data-si]'); if (b) siForm(b.closest('[data-tool]').dataset.tool, b.dataset.si);
  });
  $('#si-form').onsubmit = e => { e.preventDefault(); siSend(); };
  $('#si-cancel').onclick = () => siForm('');
}
