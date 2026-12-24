// The manager's page: the people of their firm (added, suspended, sent a new access). Its name is the firm's own.

// ---- the manager's page (1.248.0, docs/design/client-offers.md) ----
// The assistant only writes the request; the server's agent does it a few seconds later and answers with one word (COLL_ANSWERS).
const COLL = { d: null, drawn: '', t: 0 };
const COLL_ANSWERS = {
  add: { ok: '{name} has been added. Their access link was sent to their email address.', full: 'All the places of your offer are taken: suspend someone, or ask for one more place.', known: 'Someone in your list already has this email address.' },
  suspend: { ok: 'The access of {name} is suspended. Nothing was deleted.' },
  resume: { ok: '{name} has access again.', full: 'All the places of your offer are taken: suspend someone, or ask for one more place.' },
  access: { ok: 'A new access link was sent to {name}, at their email address.', suspended: 'This access is suspended: reopen it first.' },
  any: { later: 'This was asked too often: try again later.', no_mail: 'The server cannot send emails yet: ask whoever provides your assistant.', no_email: 'No email address is known for this person: ask whoever provides your assistant.',
    no_link: 'The link could not be sent: use « Send a new access » in a few minutes.', refused: 'This request was refused.', failed: 'This did not work. Try again, or ask whoever provides your assistant.' },
};
const COLL_DO = {
  add: ['Add a person', 'They receive a link to choose their password. You will not see it, nor their documents.', 'Add'],
  suspend: ['Suspend the access of {name}', 'They can no longer enter. Their documents and conversations are kept, and you can reopen the access at any time.', 'Suspend'],
  resume: ['Reopen the access of {name}', 'They find everything as they left it, with the same password.', 'Reopen'],
  access: ['Send a new access to {name}', 'A link to choose a new password goes to their email address only. Until they use it, their password stays as it is.', 'Send'],
};

async function loadColleagues() {
  clearTimeout(COLL.t);
  if (!state.status?.colleagues) { location.hash = '#chat'; return; }
  collShow(await api('api/colleagues'));
}
function collShow(d) {
  const now = JSON.stringify(d);
  COLL.d = d;
  if (COLL.drawn !== now) { COLL.drawn = now; collDraw(d); }
  clearTimeout(COLL.t); // the agent passes every ten seconds
  if (d.waiting.length || !d.ready) COLL.t = setTimeout(() => { if (!$('#view-colleagues').hidden) loadColleagues().catch(() => {}); }, 3000);
}
function collDraw(d) {
  const open = d.people.filter(p => !p.suspended).length, full = open >= d.seats, busy = id => d.waiting.some(w => w.who === id);
  $('#coll-title').textContent = orgName();
  $('#coll-places').textContent = d.ready ? t('{n} of {all} places used', { n: open, all: d.seats }) : t('One moment: the list is being prepared.');
  $('#coll-add').hidden = !d.ready; $('#coll-add').disabled = !d.code || !d.mail || full;
  const last = d.last && (COLL_ANSWERS[d.last.do]?.[d.last.answer] || COLL_ANSWERS.any[d.last.answer]);
  const notes = [!d.code && `${esc(t('Turn on two-step sign-in first: its code confirms each change here.'))} <a href="#settings/security">${esc(t('Turn it on'))}</a>`,
    d.ready && !d.mail && esc(t(COLL_ANSWERS.any.no_mail)), d.ready && d.mail && full && esc(t(COLL_ANSWERS.add.full))].filter(Boolean);
  $('#coll-notes').innerHTML = notes.map(n => `<p class="coll-note">${n}</p>`).join('');
  $('#coll-last').textContent = last && !d.waiting.length ? t(last, { name: d.last.name || '' }) : '';
  const act = (p, k, label) => `<button class="btn small${k === 'access' ? ' btn-quiet' : ''}" type="button" data-coll="${k}" data-who="${esc(p.id)}"${d.code ? '' : ' disabled'} aria-label="${esc(t(COLL_DO[k][0], { name: p.name || p.id }))}">${esc(t(label))}</button>`;
  const who = (id, name, mail) => `${avatarHtml(id)}<div class="coll-who"><b class="no-i18n">${esc(name || id)}</b><span class="muted small no-i18n">${esc(mail)}</span></div>`;
  const say = p => p.manager ? t('you manage this page') : busy(p.id) ? t('in progress…') : p.suspended ? t('access suspended')
    : p.sent ? t('link sent on {date}', { date: new Date(p.sent * 1000).toLocaleDateString(LOCALE, { day: 'numeric', month: 'long' }) }) : '';
  const people = [...d.people].sort((a, b) => b.manager - a.manager || a.suspended - b.suspended || a.name.localeCompare(b.name, LOCALE));
  $('#coll-list').innerHTML = people.map(p => `<li class="coll-row${p.suspended ? ' off' : ''}">${who(p.id, p.name, p.email)}<span class="coll-state muted small">${esc(say(p))}</span>
      <div class="coll-acts">${p.manager || busy(p.id) ? '' : p.suspended ? act(p, 'resume', 'Reopen') : (d.mail && p.email ? act(p, 'access', 'Send a new access') : '') + act(p, 'suspend', 'Suspend')}</div></li>`).join('')
    + d.waiting.filter(w => w.do === 'add').map(w => `<li class="coll-row">${who(w.name, w.name, w.email)}<span class="coll-state muted small">${esc(t('being prepared, about a minute…'))}</span></li>`).join('');
}
/** Each change is confirmed by the sign-in code: an open session left on a desk is not enough. */
function collAsk(kind, who) {
  const p = COLL.d.people.find(x => x.id === who), [title, text, go] = COLL_DO[kind], form = $('#coll-form');
  form.reset(); form.dataset.do = kind; form.dataset.who = who || '';
  $('#coll-dlg-title').textContent = t(title, { name: p?.name || who || '' }); $('#coll-dlg-text').textContent = t(text);
  $('#coll-new').hidden = kind !== 'add';
  for (const i of ['#coll-name', '#coll-email']) $(i).required = kind === 'add';
  $('#coll-err').textContent = ''; $('#coll-go').textContent = t(go);
  $('#coll-dialog').showModal(); (kind === 'add' ? $('#coll-name') : $('#coll-code')).focus();
}
$('#coll-add').onclick = () => collAsk('add');
$('#coll-list').onclick = e => { const b = e.target.closest('[data-coll]'); if (b) collAsk(b.dataset.coll, b.dataset.who); };
$('#coll-cancel').onclick = () => $('#coll-dialog').close();
$('#coll-form').onsubmit = async e => {
  e.preventDefault();
  const f = e.target, b = $('#coll-go'); b.disabled = true;
  try {
    collShow(await post('api/colleagues', { do: f.dataset.do, who: f.dataset.who, name: $('#coll-name').value, email: $('#coll-email').value, code: $('#coll-code').value, lang: LANG }));
    $('#coll-dialog').close();
  } catch (err) { $('#coll-err').textContent = t(err.message); $('#coll-code').value = ''; }
  finally { b.disabled = false; }
};
// ---- end of the manager's page ----
