// What is done to someone's access and to their assistant. Each one is a fixed action of the server's agent (Fleet::ACTIONS).
const run = (id, action, body = {}) => api(`api/instances/${id}/${action}`, { lang: LANG, ...body });
const nameOf = p => p.name || p.id;
/** The agent's one-word answers (FleetColleagues), in the words of the manager's page. */
const ANSWERS = {
  full: 'All the places are taken: suspend someone, or add a place to the contract.', known: 'Someone in your list already has this email address.', later: 'This was asked too often: try again later.',
  no_mail: 'The server has no mail account yet: Settings, Emails of the server.', no_email: 'This person has no email address: add it first.', no_link: 'The link could not be sent: try again in a few minutes.',
  suspended: 'This access is suspended: reopen it first.', refused: 'A name takes letters only, and the email address must be complete.', failed: 'This did not work. Try again.',
};
const answer = (r, ok) => toast(r.answer && r.answer !== 'ok' ? t(ANSWERS[r.answer] || ANSWERS.failed) : ok);

for (const [act, done] of Object.entries({ restart: 'Restarted.', start: 'Started.', apply: 'Applied.' })) ACTS[act] = async id => { await run(id, act === 'apply' ? 'recreate' : act); toast(t(done)); };
ACTS.resume = async id => answer(await run(id, 'resume'), t('{name} has access again.', { name: nameOf(assistant(id)) }));
ACTS.suspend = async id => {
  const p = assistant(id);
  if (await ask(t('Suspend the access of {name}?', { name: nameOf(p) }), { ok: t('Suspend'), html: `<p>${say('They can no longer enter, and their reminders and routines stop. Everything is kept: you can reopen the access at any time.')}</p>` })) { await run(id, 'suspend'); toast(t('Access suspended.')); }
};
ACTS.access = async id => {
  const p = assistant(id);
  if (await ask(t('Send a new access to {name}?', { name: nameOf(p) }), { ok: t('Send'), html: `<p>${say('A link to choose a new password goes to {email}. You will not see it. Until they use it, their password stays as it is.', { email: p.email })}</p>` })) answer(await run(id, 'access-link'), t('Access sent to {email}.', { email: p.email }));
};
ACTS.password = async id => {
  const p = assistant(id);
  if (!await ask(t('Give {name} a new password?', { name: nameOf(p) }), { ok: t('New password'), html: `<p>${say('The one they have stops working, and they are told that you did this.')}</p>${canMail(p) ? '' : `<p class="muted small">${say(p.email ? ANSWERS.no_mail : ANSWERS.no_email)}</p>`}` })) return;
  const r = await run(id, 'reset-password');
  await ask(t('New password'), { cancel: false, html: `<p>${say('Give it to {name}. It is shown only now.', { name: nameOf(p) })}</p><p class="adm-secret"><code>${esc(r.password)}</code></p>` });
};
ACTS.lost = async id => {
  const p = assistant(id), mail = canMail(p);
  const v = await ask(t('What did {name} lose?', { name: nameOf(p) }), { ok: t('Continue'), fields: [{ id: 'what', type: 'select', label: say('Lost'), value: 'password', options: [['password', 'Their password'], ['phone', 'Their phone'], ['both', 'Both']] }],
    html: `<p class="muted">${say('A lost phone: the code of its app, its passkeys and every open session stop working at once.')}</p>` });
  if (!v) return;
  if (v.what !== 'password') { await run(id, 'reset-totp'); toast(t('The phone no longer opens anything.')); }
  if (v.what !== 'phone') await ACTS[mail ? 'access' : 'password'](id);
};
ACTS.rename = async id => {
  const p = assistant(id);
  const v = await ask(t('Name and email'), { ok: t('Save'), html: `<p class="muted small">${say('The name is what the person reads in their app and in their notifications. With several assistants, put what each is for after a dash: Alex — Work.')}</p>`,
    fields: [{ id: 'name', label: say('Name'), value: p.name || '' }, { id: 'email', label: say('Email'), type: 'email', value: p.email || '' }] });
  if (v) { await run(id, 'rename', v); toast(t('Saved.')); }
};
ACTS['library-remove'] = async id => {
  const v = await ask(t('Remove the common library?'), { danger: true, ok: t('Remove'), html: `<p>${say('The people of this client no longer reach the documents they share.')}</p>`,
    fields: [{ id: 'delete_data', type: 'checkbox', label: say('Also delete its documents. This cannot be undone. Unticked, they stay on the server and come back if the library is made again.') },
      { id: 'confirm', label: say('Type {id} to confirm', { id }), placeholder: id }] });
  if (v) { await run(id, 'remove', v); toast(t('Removed.')); }
};
ACTS.remove = async id => {
  const p = assistant(id);
  const v = await ask(t('Remove {name}?', { name: nameOf(p) }), { danger: true, ok: t('Remove'), html: `<p>${say('Their assistant disappears from the server.')}</p>`,
    fields: [{ id: 'delete_data', type: 'checkbox', label: say('Also delete their data: conversations, library, memory, keys. This cannot be undone. Unticked, the data stays on the server, for this same person only.') },
      { id: 'confirm', label: say('Type {id} to confirm', { id: p.id }), placeholder: p.id }] });
  if (v) { await run(id, 'remove', v); toast(t('{name} was removed.', { name: nameOf(p) })); location.hash = '#people'; }
};

// ---- the offer, the sign-in, the machine ----
const offer = (p, d) => run(p.id, 'offer', { trade: p.trade, ai_monthly: p.ai_monthly, without: p.without, ...d });
SETS.trade = async (id, trade) => { await offer(assistant(id), { trade }); toast(t('Saved.')); };
ACTS.ai = async id => {
  const p = assistant(id);
  const v = await ask(t('AI allowance'), { ok: t('Save'), html: `<p class="muted">${say('The AI you give them each month: they see how much is left, cannot raise it, and the assistant stops answering when it is used up. Empty: no allowance, they bring their own AI.')}</p>`,
    fields: [{ id: 'ai', type: 'number', label: say('$ per month, list prices'), value: p.ai_monthly || '', attrs: ' min="0" step="1"' }] });
  if (v) { await offer(p, { ai_monthly: +v.ai || 0 }); toast(t('Saved.')); }
};
ACTS.features = async id => {
  const p = assistant(id), all = Object.entries(state.features || {});
  const v = await ask(t('Features'), { ok: t('Save'), html: `<p class="muted">${say('Untick a feature that is not part of their offer: their assistant refuses it, and they cannot turn it on.')}</p>`,
    fields: all.map(([f, name]) => ({ id: 'w-' + f, type: 'checkbox', value: !(p.without || []).includes(f), label: say(name) })) });
  if (v) { await offer(p, { without: all.map(([f]) => f).filter(f => !v['w-' + f]) }); toast(t('Saved.')); }
};
SETS.signin = async (id, value, el) => {
  const rule = el.dataset.rule, was = assistant(id).signin || {};
  await run(id, 'signin', { signin: { ...was, [rule]: rule === 'email_code' ? value : +value } }); toast(t('Saved. Their assistant restarted.'));
};
SETS.sandbox = async (id, on) => { await run(id, 'sandbox', { on }); toast(t('Saved.')); };
SETS['web-server'] = async (id, server) => { await run(id, 'web-server', { server }); toast(t('Saved.')); };
ACTS.limits = async id => {
  const p = assistant(id);
  const v = await ask(t('Memory and processors'), { ok: t('Apply'), html: `<p class="muted">${say('Their assistant restarts for a few seconds.')}</p>`,
    fields: [{ id: 'memory_mb', label: say('Memory (MB)'), type: 'number', value: p.memory_mb, attrs: ' min="256" step="128"' }, { id: 'cpus', label: say('CPUs'), type: 'number', value: p.cpus, attrs: ' min="0.25" step="0.25"' }] });
  if (v) { await run(id, 'limits', { memory_mb: +v.memory_mb, cpus: +v.cpus }); toast(t('Applied.')); }
};
for (const [act, title] of [['doctor', 'Check'], ['backup', 'Back up now']]) ACTS[act] = async id => { const r = await run(id, act); await ask(t(title), { html: `<pre class="adm-out">${esc(r.text)}</pre>`, cancel: false }); };
/** Errors and warnings first; every request line on demand. */
ACTS.logs = async id => {
  for (let all = false; ; all = true) {
    const r = await run(id, 'logs', { all });
    const shown = ask(t('Log of {id}', { id }), { ok: all ? t('Close') : t('Show every line'), cancel: !all,
      html: `<p class="muted small">${say(all ? 'Last 500 lines, requests included.' : 'Errors, warnings and failed requests (the latest at the bottom).')}</p><pre class="adm-out logs">${esc(r.text || t('Nothing logged.'))}</pre>` });
    $('#dlg-body pre').scrollTop = 1e9; // the latest at the bottom, in view
    if (!await shown || all) break;
  }
};

// ---- someone new, another assistant, one sign-in for several ----
const ID_RULE = ' pattern="[a-z][a-z0-9\\-]{1,29}" required';
const slug = name => name.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^[^a-z]+|-+$/g, '').slice(0, 24);
/** An identifier made from the name, free on this server: it is in their address, for good. */
function idFor(name) {
  const base = slug(name) || 'person';
  for (let n = 1; ; n++) { const id = n > 1 ? `${base}-${n}` : base.length > 1 ? base : base + '-1'; if (!assistant(id)) return id; }
}
/** The server refuses an identifier whose former person left their data (409): the administrator says whose it is. */
async function create(v) {
  try { return await api('api/instances', v); }
  catch (e) {
    if (e.status !== 409) throw e;
    const same = await ask(t('Is {id} the same person as before?', { id: v.id }), { danger: true, ok: t('Yes, give them this data'),
      html: `<p>${say('This server still holds the data of a former {id}: conversations, files, memory and keys. Accept only for the same person; for anyone else, cancel and choose another identifier.', { id: v.id })}</p>` });
    return same && api('api/instances', { ...v, kept_data: true });
  }
}
/** Made, then its access: the link by email when the server can write, else the password shown once. */
async function welcome(v) {
  toast(t('One moment: their assistant is being made.'));
  const r = await create(v); if (!r) return null;
  await load();
  const sent = canMail({ email: v.email }) ? (await run(r.id, 'access-link', { new: true })).answer : '';
  if (sent === 'ok') toast(t('Access sent to {email}.', { email: v.email }));
  else await ask(t('{name} is ready', { name: v.name || v.id }), { cancel: false, html: `<p>${say('Send them their address and this password. It is shown only now.')}</p><p><a class="no-i18n" href="${esc(r.url)}" target="_blank" rel="noopener">${esc(r.url)}</a></p><p class="adm-secret"><code>${esc(r.password)}</code></p>${sent ? `<p class="muted small">${say(ANSWERS[sent] || ANSWERS.failed)}</p>` : ''}` });
  return r.id;
}
ACTS.add = async client => {
  const text = client ? 'They receive a link to choose their password. Their contract gives them the same offer as the others.' : state.settings.mail?.host ? 'They receive a link to choose their password. You will not see it.' : 'You get a first password to give them: the server has no mail account yet (Settings, Emails of the server).';
  const v = await ask(client ? t('Add a person to {name}', { name: clientName(client) }) : t('Add a person'), { ok: t('Add'), html: `<p class="muted">${say(text)}</p>`,
    fields: [{ id: 'name', label: say('Name'), placeholder: 'Alice Martin', attrs: ' required maxlength="60"' }, { id: 'email', label: say('Email'), type: 'email', attrs: client ? ' required' : '' }] });
  if (!v) return;
  if (client) { toast(t('One moment: their assistant is being made.')); return answer(await api(`api/clients/${client}/add`, { ...v, lang: LANG }), t('Access sent to {email}.', { email: v.email })); }
  const id = await welcome({ id: idFor(v.name), ...v });
  if (id) location.hash = '#person/' + id;
};
ACTS.more = async id => {
  const p = personOf(id);
  const v = await ask(t('Another assistant for {name}', { name: p.name }), { ok: t('Add'), html: `<p class="muted">${say('Its conversations and files are apart. The person opens it from the menu of the one they have, with the same sign-in.')}</p>`,
    fields: [{ id: 'label', label: say('What is it for?'), placeholder: t('Private'), attrs: ' required maxlength="40"' }] });
  if (!v) return;
  toast(t('One moment: their assistant is being made.'));
  const r = await create({ id: idFor(`${p.name} ${v.label}`), name: `${p.name} — ${v.label}`, email: p.email }); if (!r) return;
  await api(`api/instances/${r.id}/links`, { links: p.all.map(a => a.id) });
  toast(t('It is in the menu of their assistants.'));
};
ACTS.links = async id => {
  const p = personOf(id), lead = p.all[0], others = state.instances.filter(x => x.id !== lead.id && !x.client);
  const v = await ask(t('Assistants {name} opens with one sign-in', { name: p.name }), { ok: t('Apply'), html: `<p>${say('For one person with several assistants: signed in to one, they open the others. Never for two different people: each would read the other\'s.')}</p><p class="muted small">${say('They restart for a few seconds.')}</p>`,
    fields: others.map(x => ({ id: 'l-' + x.id, type: 'checkbox', value: p.all.includes(x), label: `<span class="no-i18n">${esc(nameOf(x))}</span>` })) });
  if (v) { await run(lead.id, 'links', { links: others.map(x => x.id).filter(x => v['l-' + x]) }); toast(t('Applied.')); }
};
ACTS.transfer = async () => {
  const v = await ask(t('Bring an assistant from another server'), { ok: t('Copy'), html: `<p>${say('On the old server, in that assistant: Settings, Move to another server, Create a transfer code. Everything comes with it, password included.')}</p>
    <p class="muted small">${say('A test copy stays paused, so that the two never answer the same messages. Copy again as often as you like, with a new code each time. The final copy pauses the old one instead.')}</p>`, fields: [
    { id: 'source', label: say('Address of the old assistant'), placeholder: 'https://old.example.com/alex', attrs: ' type="url" pattern="https://.+" required' },
    { id: 'code', label: say('Transfer code'), placeholder: 'tx-…', attrs: ' required pattern="tx-[0-9a-f]{40}"' },
    { id: 'id', label: say('Identifier here: lower case, it is in their address'), placeholder: 'alex', attrs: ID_RULE },
    { id: 'name', label: say('Name'), placeholder: 'Alex Martin' },
    { id: 'final', label: say('Final move: this becomes the assistant, the old one is paused and points here'), type: 'checkbox' }] });
  if (v) { await api('api/transfer', v); location.hash = '#updates'; }
};
