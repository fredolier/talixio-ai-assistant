// People, mail to handle.

// ---- mail to handle ----
const MAIL_LABELS = { reply: 'To answer', action: 'To do', fyi: 'To read', low: 'Low priority' };
async function loadMail() {
  const d = await api('api/mail' + ($('#mail-all').checked ? '?all=1' : ''));
  mailListNext(d); // D12: the list and the detail
}
/** An email's actions, in its detail: its group, done or reopen, a task, a reply drafted in the chat. */
function mailWire(el, m) {
  el.querySelector('select').onchange = async e => { try { await post(`api/mail/${m.uid}/label`, { label: e.target.value }); toast('Moved: it will remember.'); loadMail(); } catch (err) { toast(err.message); } };
  el.querySelector('[data-a=done], [data-a=open]').onclick = async e => { try { await post(`api/mail/${m.uid}/${e.currentTarget.dataset.a}`); loadMail(); } catch (err) { toast(err.message); } };
  el.querySelector('[data-a=task]')?.addEventListener('click', () => openCard(null, { space: state.space, title: m.subject, due_date: m.due || '',
    body: `From ${m.sender} <${m.email}>, ${new Date(m.ts * 1000).toLocaleDateString(LOCALE)}${m.summary ? '\n\n' + m.summary : ''}`, links: [{ type: 'email', ref: m.uid, label: m.subject }] }));
  el.querySelector('[data-a=draft]')?.addEventListener('click', async () => {
    location.hash = '#chat'; if (state.space) await switchSpace(0);
    $('#input').value = `Prepare a reply to the email from ${m.sender} "${m.subject}" (uid ${m.uid}) and save it as a draft. `; autosize(); $('#input').focus();
  });
}
$('#mail-all').onchange = () => loadMail().catch(e => toast(e.message));
$('#mail-run').onclick = async () => {
  const b = $('#mail-run'); b.disabled = true; $('#mail-state').textContent = 'Checking…';
  try { const r = await post('api/mail/run'); $('#mail-state').textContent = r.sorted ? `${r.sorted} new email(s) sorted.` : 'No new email.'; loadMail(); }
  catch (e) { $('#mail-state').textContent = e.message; }
  b.disabled = false;
};

// ---- people ----
async function loadPeople() {
  const { contacts } = await api('api/contacts?q=' + encodeURIComponent($('#people-q').value.trim()));
  peopleListNext(contacts); // D12: rows and the card in the inspector
}
$('#people-search').onsubmit = e => { e.preventDefault(); loadPeople(); };
$('#people-q').addEventListener('input', () => { clearTimeout(loadPeople.t); loadPeople.t = setTimeout(() => loadPeople().catch(() => {}), 300); });
$('#people-new').onclick = () => showPerson({ contact: { id: 0, name: '', email: '', phone: '', org: '', notes: '' }, emails: [], documents: [], conversations: [] });
/** auto: opened by the list itself (wide screens), so it gives way to a card opened meanwhile. */
async function openPerson(id, auto = false) { try { const p = await api(`api/contacts/${id}`); if (auto && !$('#person').hidden) return; showPerson(p); } catch (e) { toast(e.message); } }
function showPerson(p) {
  const c = p.contact, box = $('#person'); box.hidden = false;
  personNext(p, box);
  box.querySelector('[data-a=close]').onclick = () => { box.hidden = true; };
  box.querySelector('form').onsubmit = async e => {
    e.preventDefault();
    const body = Object.fromEntries(new FormData(e.target));
    try { const r = await post(c.id ? `api/contacts/${c.id}` : 'api/contacts', body); toast('Saved.'); loadPeople(); openPerson(r.contact.id); } catch (err) { toast(err.message); }
  };
  box.querySelector('[data-a=ask]')?.addEventListener('click', () => { location.hash = '#chat'; $('#input').value = t('About {a}:', { a: c.name }) + ' '; setTimeout(() => { autosize(); $('#input').focus(); }, 50); });
  box.querySelector('[data-a=delete]')?.addEventListener('click', async e => {
    const b = e.currentTarget; if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = 'Confirm delete'; return; }
    try { await post(`api/contacts/${c.id}/delete`); box.hidden = true; loadPeople(); } catch (err) { toast(err.message); }
  });
  personWire(p, box);
}

// ---- people and mail (D12) ----
/* Redesign D12 (docs/design/redesign/maquettes/pages/fichiers/contacts.html): People and Mail as a list and a detail.
   The detail is #person or #mail-detail, a column of --inspector-w beside the list (the whole screen on a phone). From
   1280 px the first contact or email opens by itself. */
const initials = s => (s || '?').trim().split(/[\s.@_-]+/).filter(Boolean).slice(0, 2).map(w => w[0]).join('').toUpperCase() || '?';
const wideList = () => matchMedia('(min-width:1280px)').matches;
const listWhen = ts => { const d = new Date(ts * 1000), now = new Date();
  return d.toDateString() === now.toDateString() ? d.toLocaleTimeString(LOCALE, { hour: '2-digit', minute: '2-digit' }) : d.toLocaleDateString(LOCALE, { day: 'numeric', month: 'short', ...(d.getFullYear() === now.getFullYear() ? {} : { year: 'numeric' }) }); };
/** The socle's empty state: a tile, a title, a sentence, its actions. */
const emptyNext = (ic, title, text, acts = '') => `<div class="empty"><span class="tile">${icon(ic)}</span><h3 class="empty-title">${esc(title)}</h3><p class="empty-text">${esc(text)}</p>${acts ? `<div class="btn-group">${acts}</div>` : ''}</div>`;
const MAILBOX_LINK = () => `<a class="btn" href="#settings/accounts">${icon('mail')}<span>${esc(t('Connect a mailbox'))}</span></a>`;
/** The detail on a phone covers the list: moving the focus in and back keeps the keyboard where the eyes are. */
const detailFocus = (box, row) => { if (matchMedia('(max-width:760px)').matches) (box.hidden ? row : box.querySelector('[data-a=back]'))?.focus({ preventScroll: true }); };

const peopleSt = { closed: false };
function peopleListNext(contacts) {
  const box = $('#people-list'), q = $('#people-q').value.trim(), card = $('#person'), sel = card.hidden ? 0 : +card.dataset.id || 0;
  $('#people-count').textContent = contacts.length ? t(contacts.length === 1 ? '1 person' : '{n} people', { n: contacts.length }) : '';
  const add = `<button class="btn btn-primary" type="button" data-a="new">${icon('user-plus')}<span>${esc(t('New contact'))}</span></button>`;
  if (!contacts.length) {
    box.innerHTML = q ? emptyNext('search', t('No one matches'), t('Try another name, a company or a word from the notes.'), add)
      : emptyNext('users', t('No one yet'), t('People who write to you appear here, with what the assistant knows about them. You can also add someone yourself.'), add + MAILBOX_LINK());
    box.querySelector('[data-a=new]').onclick = () => $('#people-new').click();
    return;
  }
  box.innerHTML = `<div class="people-cols" aria-hidden="true"><span></span><span>${esc(t('Name'))}</span><span>${esc(t('Company'))}</span><span>${esc(t('Last exchange'))}</span></div>`;
  for (const c of contacts) {
    const el = document.createElement('a'); el.href = '#'; el.className = 'lib-row'; el.dataset.id = c.id;
    if (c.id === sel) el.setAttribute('aria-current', 'true');
    el.innerHTML = `<span class="avatar" aria-hidden="true">${esc(initials(c.name))}</span><span class="name"><b>${esc(c.name)}</b><span>${esc(c.email || c.phone || c.org || '')}</span></span>`
      + `<span class="c-org">${esc(c.org || '—')}</span><span class="c-last">${c.last_ts ? esc(listWhen(c.last_ts)) : ''}</span>`;
    el.onclick = e => { e.preventDefault(); peopleSt.closed = false; openPerson(c.id); };
    box.append(el);
  }
  if (card.hidden && !peopleSt.closed && wideList()) openPerson(contacts[0].id, true);
}
/** The card: who, Ask (primary), Edit, the details, what you know, the recent emails, documents and conversations; the form
 *  for Edit and New contact. showPerson() wires close, save, ask and delete. */
function personNext(p, box) {
  const c = p.contact, label = l => esc(t(MAIL_LABELS[l] || l));
  box.dataset.id = c.id || '';
  const kv = [['Email', c.email && `<a href="mailto:${esc(c.email)}">${esc(c.email)}</a>`], ['Phone', c.phone && `<a href="tel:${esc(c.phone.replace(/[^\d+]/g, ''))}">${esc(c.phone)}</a>`], ['Company', c.org && esc(c.org)]].filter(x => x[1]);
  const sec = (cls, title, body, n = 0) => `<section class="insp-sec person-card ${cls}"><div class="insp-sec-head"><h3>${esc(t(title))}</h3>${n ? `<span class="count">${n}</span>` : ''}</div>${body}</section>`;
  const card = !c.id ? '' : `<section class="insp-sec person-card">
      <div class="person-id"><span class="avatar" aria-hidden="true">${esc(initials(c.name))}</span><div class="txt"><h3>${esc(c.name)}</h3>${c.org ? `<p>${esc(c.org)}</p>` : ''}</div></div>
      <div class="person-acts"><button class="btn btn-primary" type="button" data-a="ask">${icon('message-square')}<span>${esc(t('Ask'))}</span></button>
        <button class="btn" type="button" data-a="edit">${icon('square-pen')}<span>${esc(t('Edit'))}</span></button>
        ${c.email ? `<button class="btn btn-icon" type="button" data-a="write" aria-label="${esc(t('Write an email'))}" title="${esc(t('Write an email'))}">${icon('mail')}</button>` : ''}</div></section>
    ${kv.length ? `<section class="insp-sec person-card person-kv">${kv.map(([k, v]) => `<div class="kv"><span class="k">${esc(t(k))}</span><span class="v">${v}</span></div>`).join('')}</section>` : ''}
    ${sec('', 'What you know', c.notes ? `<p class="person-know">${esc(c.notes)}</p>` : `<p class="person-know none">${esc(t('Nothing yet: what you write under Edit, and what the assistant learns from emails, shows here.'))}</p>`)}
    ${p.emails.length ? sec('person-mails', 'Recent emails', p.emails.map(m => `<a class="row-link" href="#mail">${icon('mail')}<span class="txt"><b>${esc(m.subject || '—')}</b><small>${esc(listWhen(m.ts))}</small></span>`
      + `<span class="${m.status !== 'done' && m.label === 'reply' ? 'badge-warning' : 'badge-neutral'}">${m.status === 'done' ? esc(t('Handled')) : label(m.label)}</span></a>`).join(''), p.emails.length) : ''}
    ${p.documents.length ? sec('person-docs', 'In your documents', p.documents.map(d => `<a class="cite row-link" href="#" data-file="${+d.id}"${d.page ? ` data-page="${+d.page}"` : ''}>${icon('file-text')}<span class="txt"><b>${esc(d.name)}</b><small>${d.page ? esc(t('page {n}', { n: d.page })) : esc(d.folder || '')}</small></span></a>`).join('')) : ''}
    ${p.conversations.length ? sec('person-talks', 'In your conversations', p.conversations.map(x => `<div class="row-link">${icon('message-square')}<span class="txt"><b>${esc(x.text)}</b><small>${esc(listWhen(x.ts))}${x.label ? ' · ' + esc(x.label) : ''}</small></span></div>`).join('')) : ''}`;
  const field = (name, title, attrs = '') => `<label class="field">${esc(t(title))}<input name="${name}" value="${esc(c[name])}"${attrs}></label>`;
  box.innerHTML = `<div class="insp-head">
      <button class="btn btn-quiet btn-icon" type="button" data-a="back" aria-label="${esc(t('Back to the contacts'))}">${icon('arrow-left')}</button>
      <h2>${esc(t(c.id ? 'Contact' : 'New contact'))}</h2>
      <button class="btn btn-quiet btn-icon small" type="button" data-a="close" aria-label="${esc(t('Close'))}">${icon('x')}</button></div>
    <div class="insp-body">${card}
      <section class="insp-sec person-edit"${c.id ? ' hidden' : ''}><form class="fields person-form">
        ${field('name', 'Name', ' required autocomplete="off"')}${field('email', 'Email', ' type="email"')}${field('phone', 'Phone', ' type="tel"')}${field('org', 'Company')}
        <label class="field">${esc(t('What you know'))}<textarea name="notes" rows="5">${esc(c.notes)}</textarea></label>
        <p class="hint">${esc(t('The assistant uses it when you talk about this person. You can read it again and correct it.'))}</p>
        <div class="person-foot">${c.id ? `<button class="btn btn-quiet danger" data-a="delete" type="button">${esc(t('Delete'))}</button>` : ''}<span class="spacer"></span>
          <button class="btn btn-quiet" data-a="cancel" type="button">${esc(t('Cancel'))}</button><button class="btn btn-primary" type="submit">${esc(t('Save'))}</button></div>
      </form></section></div>`;
}
function personWire(p, box) {
  const c = p.contact, rows = () => document.querySelectorAll('#people-list .lib-row');
  const row = () => [...rows()].find(r => r.dataset.id === String(c.id));
  rows().forEach(r => { if (r.dataset.id === String(c.id)) r.setAttribute('aria-current', 'true'); else r.removeAttribute('aria-current'); });
  const shut = () => { box.hidden = true; peopleSt.closed = true; rows().forEach(r => r.removeAttribute('aria-current')); detailFocus(box, row()); };
  box.querySelector('[data-a=close]').addEventListener('click', shut);
  box.querySelector('[data-a=back]').onclick = shut;
  box.querySelector('[data-a=delete]')?.addEventListener('click', () => { peopleSt.closed = true; }); // once deleted, no other card opens by itself
  const edit = on => { box.querySelectorAll('.person-card').forEach(s => { s.hidden = on; }); box.querySelector('.person-edit').hidden = !on; if (on) box.querySelector('input[name=name]').focus(); };
  box.querySelector('[data-a=edit]')?.addEventListener('click', () => edit(true));
  box.querySelector('[data-a=cancel]').onclick = () => c.id ? edit(false) : shut();
  box.querySelector('[data-a=write]')?.addEventListener('click', () => { location.hash = '#chat'; $('#input').value = t('Write an email to {a} ({e}):', { a: c.name, e: c.email }) + ' '; setTimeout(() => { autosize(); $('#input').focus(); }, 50); });
  if (!c.id) box.querySelector('input[name=name]').focus({ preventScroll: true }); else detailFocus(box, row());
}

const mailSt = { sel: 0, emails: [], closed: false };
function mailListNext(d) {
  const box = $('#mail-list');
  mailSt.emails = d.mailbox && d.enabled ? d.emails : [];
  const open = mailSt.emails.filter(m => m.status !== 'done').length;
  $('#mail-count').textContent = open ? t('{n} to handle', { n: open }) : '';
  const run = `<button class="btn btn-primary" type="button" data-a="run">${icon('refresh-cw')}<span>${esc(t('Check now'))}</span></button>`;
  if (!d.mailbox) box.innerHTML = emptyNext('mail', t('No mailbox connected'), t('Connect your mailbox and the assistant sorts your new emails: to answer, to do, to read.'), MAILBOX_LINK());
  else if (!d.enabled) box.innerHTML = emptyNext('inbox', t('Email sorting is off'), t('Turn on « Sort new emails » in your mailbox settings.'), `<a class="btn" href="#settings/accounts">${icon('settings')}<span>${esc(t('Open the mailbox settings'))}</span></a>`);
  else if (!d.emails.length) box.innerHTML = emptyNext('inbox', t(d.last_run ? 'Nothing waiting' : 'Not checked yet'), t(d.last_run ? 'Every new email is handled.' : 'Check now, then it runs every 15 minutes.'), run);
  box.querySelector('.empty [data-a=run]')?.addEventListener('click', () => $('#mail-run').click());
  if (!mailSt.emails.length) { mailShow(0); return; }
  if (!mailSt.emails.some(m => m.uid === mailSt.sel)) mailSt.sel = 0;
  box.innerHTML = '';
  const order = [];
  for (const [k, title] of Object.entries(MAIL_LABELS)) {
    const list = mailSt.emails.filter(m => m.label === k);
    if (!list.length) continue;
    const sec = document.createElement('section'); sec.className = 'mail-group';
    sec.innerHTML = `<h3>${esc(t(title))} <span class="count">${list.length}</span></h3>`;
    for (const m of list) {
      order.push(m);
      const el = document.createElement('button'); el.type = 'button'; el.className = 'mail-row' + (m.status === 'done' ? ' done' : ''); el.dataset.uid = m.uid;
      el.innerHTML = `<span class="avatar" aria-hidden="true">${esc(initials(m.sender || m.email))}</span><span class="mail-text-col"><span class="mail-who"><b>${esc(m.sender || m.email)}</b><time>${esc(listWhen(m.ts))}</time></span>`
        + `<span class="mail-subj">${esc(m.subject || '—')}</span><span class="mail-sum">${esc(m.summary || m.snippet.slice(0, 160))}</span>`
        + (m.due || m.status === 'done' ? `<span class="mail-tags">${m.due ? `<span class="badge-danger">${esc(t('Due {d}', { d: m.due }))}</span>` : ''}${m.status === 'done' ? `<span class="badge-neutral">${esc(t('Handled'))}</span>` : ''}</span>` : '') + '</span>';
      el.onclick = () => { mailSt.closed = false; mailShow(m.uid); };
      sec.append(el);
    }
    box.append(sec);
  }
  mailShow(mailSt.sel || (wideList() && !mailSt.closed ? order[0].uid : 0), false);
}
/** The detail of an email: subject, sender, what it says, its group and its actions (mailWire, as in the old rows). */
function mailShow(uid, focus = true) {
  const det = $('#mail-detail'), m = mailSt.emails.find(x => x.uid === uid), row = () => document.querySelector(`#mail-list .mail-row[data-uid="${uid}"]`);
  mailSt.sel = m ? uid : 0;
  document.querySelectorAll('#mail-list .mail-row').forEach(r => { if (+r.dataset.uid === mailSt.sel) r.setAttribute('aria-current', 'true'); else r.removeAttribute('aria-current'); });
  if (!m) { det.hidden = true; det.innerHTML = ''; return; }
  const done = m.status === 'done', by = { you: 'You put it in this group', similar: 'Like emails you sorted before', list: 'A mailing list' }[m.by] || 'Sorted by the model';
  det.hidden = false;
  det.innerHTML = `<div class="insp-head">
      <button class="btn btn-quiet btn-icon" type="button" data-a="back" aria-label="${esc(t('Back to the emails'))}">${icon('arrow-left')}</button>
      <h2>${esc(t('Email'))}</h2>
      <button class="btn btn-quiet btn-icon small" type="button" data-a="close" aria-label="${esc(t('Close'))}">${icon('x')}</button></div>
    <div class="insp-body">
      <section class="insp-sec"><h3 class="mail-subject">${esc(m.subject || '—')}</h3>
        <div class="mail-from"><span class="avatar" aria-hidden="true">${esc(initials(m.sender || m.email))}</span><span class="txt"><b>${esc(m.sender || m.email)}</b><small>${esc(m.email)} · ${esc(listWhen(m.ts))}</small></span></div>
        ${m.due || done ? `<div class="mail-tags">${m.due ? `<span class="badge-danger">${esc(t('Due {d}', { d: m.due }))}</span>` : ''}${done ? `<span class="badge-neutral">${esc(t('Handled'))}</span>` : ''}</div>` : ''}</section>
      <section class="insp-sec">${m.summary ? `<p class="mail-text">${esc(m.summary)}</p>` : ''}${m.snippet ? `<p class="mail-text${m.summary ? ' quote' : ''}">${esc(m.snippet)}</p>` : ''}
        <p class="hint">${icon('sparkles', 'i-sm')}${esc(t(by))}</p></section>
      <section class="insp-sec"><label class="field">${esc(t('Group'))}<select aria-label="${esc(t('Group'))}">${Object.entries(MAIL_LABELS).map(([v, l]) => `<option value="${v}"${v === m.label ? ' selected' : ''}>${esc(t(l))}</option>`).join('')}</select></label>
        <div class="mail-acts-next">${m.label === 'reply' && !done ? `<button class="btn btn-primary" data-a="draft" type="button">${icon('reply')}<span>${esc(t('Prepare a reply'))}</span></button>` : ''}
          <button class="btn ${!done && m.label !== 'reply' ? 'btn-primary' : ''}" data-a="${done ? 'open' : 'done'}" type="button">${icon(done ? 'undo-2' : 'check')}<span>${esc(t(done ? 'Reopen' : 'Done'))}</span></button>
          ${!done && m.label !== 'low' ? `<button class="btn" data-a="task" type="button" title="${esc(t('Make it a task on the board'))}">${icon('square-check-big')}<span>${esc(t('Make it a task'))}</span></button>` : ''}</div></section>
    </div>`;
  mailWire(det, m);
  const shut = () => { mailSt.sel = 0; mailSt.closed = true; det.hidden = true; document.querySelectorAll('#mail-list .mail-row[aria-current]').forEach(r => r.removeAttribute('aria-current')); detailFocus(det, row()); };
  det.querySelector('[data-a=close]').onclick = shut; det.querySelector('[data-a=back]').onclick = shut;
  if (focus) detailFocus(det, row());
}
/** The two views' heads become the socle's top bar (title, count, the main action); the help line heads the list. */
function peopleNext() {
  const v = $('#view-people'), head = v.querySelector('.page-head'), intro = head.querySelector('p'), add = $('#people-new');
  head.querySelector('h2').insertAdjacentHTML('afterend', '<span id="people-count" class="topbar-sub"></span>');
  add.classList.replace('small', 'btn-primary'); add.setAttribute('aria-label', t('New contact'));
  add.innerHTML = `${icon('user-plus')}<span>${esc(add.textContent.trim())}</span>`;
  const tools = document.createElement('div'); tools.className = 'people-tools';
  $('#people-search').insertAdjacentHTML('afterbegin', icon('search'));
  tools.append($('#people-search'), intro);
  const main = document.createElement('div'); main.className = 'people-main';
  $('#people-list').before(main); main.append(tools, $('#people-list'));
  $('#person').setAttribute('aria-label', t('Contact'));
  $('#person').classList.remove('card');
}
function mailNext() {
  const v = $('#view-mail'), head = v.querySelector('.page-head'), run = $('#mail-run'), tools = run.parentElement;
  head.querySelector('h2').insertAdjacentHTML('afterend', '<span id="mail-count" class="topbar-sub"></span>');
  run.classList.remove('small'); run.setAttribute('aria-label', t('Check now'));
  run.innerHTML = `${icon('refresh-cw')}<span>${esc(run.textContent.trim())}</span>`;
  head.append(run);
  $('#mail-all').setAttribute('role', 'switch'); $('#mail-all-label').classList.add('switch');
  const lhead = document.createElement('div'); lhead.className = 'mail-listhead';
  lhead.append($('#mail-help'), $('#mail-all-label'), $('#mail-state')); tools.hidden = true;
  const split = document.createElement('div'); split.className = 'mail-split';
  const main = document.createElement('div'); main.className = 'mail-col';
  $('#mail-list').before(split); main.append(lhead, $('#mail-list'));
  const det = document.createElement('aside'); det.id = 'mail-detail'; det.className = 'mail-detail'; det.hidden = true; det.setAttribute('aria-label', t('Email'));
  split.append(main, det);
}
