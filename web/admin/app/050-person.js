// A person's page, or one of their assistants': its state, the one useful button, what is in the offer, how they sign in, and
// folded at the end what only concerns the machine.

const canMail = p => !!(state.settings.mail?.host && p.email);
/** The one button of the moment. */
function mainButton(p) {
  const [level] = healthOf(p), big = { id: p.id, cls: 'btn-primary large' };
  if (level === 'idle') return btn(t('Reopen the access'), 'resume', big);
  if (level === 'bad') return btn(t(p.state === 'running' ? 'Restart it' : 'Start it'), p.state === 'missing' ? 'apply' : p.state === 'running' ? 'restart' : 'start', big);
  return canMail(p) ? btn(t('Send a new access'), 'access', { id: p.id, cls: 'large' }) : btn(t('Give a new password'), 'password', { id: p.id, cls: 'large' });
}
/** 1.253.0: said when a change waits for the assistant to be made again: the server does it at night (FleetNight), or now. */
const waitingNote = p => !p.waiting || p.suspended ? '' : note(`<p>${say('What you changed applies tonight, between 2 and 5 in the morning.')}</p>${btn(t('Apply now'), 'apply', { id: p.id, cls: 'small' })}`);

const TRADES = () => Object.entries(state.trades || {});
function offerSection(p) {
  const f = Object.keys(state.features || {}), shut = p.without || [], fixed = !!p.client;
  const count = shut.length ? t('{n} of {all}', { n: f.length - shut.length, all: f.length }) : t('All of them'), ai = p.ai_monthly ? t('{n} $ a month', { n: p.ai_monthly }) : t('Their own AI');
  if (fixed) return section('Offer', rows(row({ title: say('Profession'), value: say(state.trades?.[p.trade || ''] || p.trade) }) + row({ title: say('AI allowance'), value: esc(ai) }) + row({ title: say('Features'), value: esc(count) })),
    `${icon('lock', 'i-sm')} ${say('Set by the contract')}`);
  return section('Offer', rows(row({ title: say('Profession'), control: `<select data-set="trade" data-id="${esc(p.id)}">${options(TRADES(), p.trade || '')}</select>` })
    + row({ title: say('AI allowance'), sub: say('What you give them each month'), value: esc(ai), act: 'ai', id: p.id }) + row({ title: say('Features'), value: esc(count), act: 'features', id: p.id })));
}
function signinSection(p) {
  const r = p.signin || {}, set = k => `data-set="signin" data-id="${esc(p.id)}" data-rule="${k}"`, c = state.signin; if (!c) return '';
  const list = o => Object.entries(o).sort((a, b) => a[0] - b[0]);
  return section('Sign-in', rows(row({ title: say('Code by email'), sub: say('Asked on a browser they never used'), control: `<input type="checkbox" role="switch" ${set('email_code')}${r.email_code ? ' checked' : ''}>` })
    + row({ title: say('Stay signed in'), control: `<select ${set('session_hours')}>${options(list(c.session_hours), r.session_hours ?? 0)}</select>` })
    + (r.email_code ? row({ title: say('Ask the code again'), control: `<select ${set('trust_days')}>${options(list(c.trust_days), r.trust_days ?? 30)}</select>` }) : ''))
    + (p.signin_missing ? note(`<p>${say(canMail(p) ? p.signin_missing : p.email ? 'The code is not asked yet: the server has no mail account (Settings, Emails of the server).' : 'The code is not asked yet: this person has no email address.')}</p>`) : ''), say('Applies at once'));
}
function accessSection(p) {
  return section('Access', rows(row({ title: say('Lost phone or password'), lead: icon('smartphone'), act: 'lost', id: p.id }) + row({ title: say('Name and email'), sub: `<span class="no-i18n">${esc(p.email)}</span>`, lead: icon('pencil'), act: 'rename', id: p.id })
    + (p.suspended ? '' : row({ title: say('Suspend'), sub: say('They cannot enter any more. Nothing is deleted.'), lead: icon('circle-pause'), act: 'suspend', id: p.id }))
    + (p.suspended || healthOf(p)[0] === 'bad' ? row({ title: say('Remove'), lead: icon('trash'), act: 'remove', id: p.id, cls: 'danger' }) : '')));
}
function technicalSection(p) {
  const file = p.client ? note(`<p>${say('This assistant comes from a client\'s file: the next deployment puts back what the file says.')}</p>`, 'info') : '';
  const facts = [p.mem_used_mb != null ? t('{u} of {t} MB used', { u: p.mem_used_mb, t: p.memory_mb }) : '', p.check_ms != null ? t('checked in {ms} ms', { ms: p.check_ms }) : '', p.restarts ? t('{n} restarts', { n: p.restarts }) : ''].filter(Boolean).join(' · ');
  return `<details class="card adm-more" data-key="tech"><summary>${icon('settings')}<span>${say('Technical')}</span>${icon('chevron-down', 'chev')}</summary>${file}
    ${row({ title: say('Memory and processors'), sub: esc(facts), value: esc(mb(p.memory_mb) + ' · ' + t('{n} CPU', { n: num(p.cpus) })), act: 'limits', id: p.id })}
    ${row({ title: say('Run programs'), sub: say('In a sandbox: the shell and local connectors. The cost is a weaker kernel boundary for its container.'), control: `<input type="checkbox" role="switch" data-set="sandbox" data-id="${esc(p.id)}"${p.sandbox ? ' checked' : ''}>` })}
    ${p.sandbox_works === false ? note(`<p>${esc(t('the sandbox cannot start on this server'))}${p.sandbox_apparmor ? ' (' + esc(t('run install-stack.sh once')) + ')' : ' (' + esc(t('see the FAQ, Several people on one server')) + ')'}${p.sandbox_error ? `: <span class="no-i18n">${esc(p.sandbox_error)}</span>` : ''}</p>`) : ''}
    ${row({ title: say('Web server'), sub: say('FrankenPHP answers with threads instead of php -S processes.'), control: `<select data-set="web-server" data-id="${esc(p.id)}">${options([['php', 'php -S'], ['frankenphp', 'FrankenPHP']], p.web_server)}</select>` })}
    ${row({ title: say('Check'), sub: say('Asks the assistant to examine itself'), act: 'doctor', id: p.id })}${row({ title: say('Back up now'), act: 'backup', id: p.id })}${row({ title: say('Log'), sub: p.check_error ? `<span class="no-i18n bad">${esc(p.check_error)}</span>` : '', act: 'logs', id: p.id })}
    <div class="adm-acts">${btn(t('Restart it'), 'restart', { id: p.id, off: p.state !== 'running' })}${btn(t('Make its container again'), 'apply', { id: p.id })}</div></details>`;
}
const assistantHtml = p => `${status(...healthOf(p))}${mainButton(p)}${waitingNote(p)}${accessSection(p)}${offerSection(p)}${rulesSection(p)}${signinSection(p)}${technicalSection(p)}`;
const profile = (lead, name, sub) => `<header class="adm-who">${lead}<div><h2 class="no-i18n">${esc(name)}</h2><p class="muted">${sub}</p></div></header>`;
const urlOf = p => `<a class="no-i18n" href="${esc(p.url)}" target="_blank" rel="noopener">${esc(p.url.replace(/^https?:\/\//, ''))}</a>`;

function personHtml(id) {
  const p = personOf(id);
  if (!p) return `${back('people', t('People here'))}<div class="empty"><p>${say('This person is no longer on this server.')}</p></div>`;
  const one = p.all.length === 1, sub = [p.email && `<span class="no-i18n">${esc(p.email)}</span>`, p.client && `<a class="no-i18n" href="#client/${esc(p.client)}">${esc(clientName(p.client))}</a>`, one && urlOf(p.all[0])].filter(Boolean).join(' · ');
  const top = back('people', t('People here')) + profile(avatar(p.id, p.name, 'big'), p.name, sub);
  const more = section('Their assistants', rows((one ? '' : p.all.map(a => { const [lv, words] = healthOf(a); return row({ title: `<span class="no-i18n">${esc(labelOf(a))}</span>`, sub: lv === 'ok' ? a.last_activity ? say('Active {when}', { when: ago(a.last_activity) }) : `<span class="no-i18n">${esc(a.id)}</span>` : `<span class="${lv}">${esc(words)}</span>`, lead: avatar(a.id, labelOf(a), 'sq' + (lv === 'idle' ? ' off' : '')), go: 'assistant/' + a.id }); }).join(''))
    + (p.client ? '' : row({ title: say('Add an assistant'), sub: say('Private, association, another company'), lead: icon('plus'), act: 'more', id: p.id }))
    + (state.instances.length > 1 && !p.client ? row({ title: say('One sign-in for several assistants'), lead: icon('link'), act: 'links', id: p.id }) : '')), one ? '' : say('One sign-in opens them all'));
  return top + (one ? assistantHtml(p.all[0]) + (p.client ? '' : more) : status(p.level, p.words) + more);
}
PAGES.person = { nav: 'people', list: peopleList, html: personHtml };
PAGES.assistant = { nav: 'people', list: peopleList, html(id) {
  const p = assistant(id), who = p && personOf(id);
  return p ? back('person/' + who.id, who.name) + profile(avatar(p.id, labelOf(p), 'sq big'), labelOf(p), urlOf(p)) + assistantHtml(p) : personHtml(id);
} };

/** A client: its places, its people, and what the contract fixes, read only: its file decides. */
/** A client's common library: its state, and what is done to it. What it holds is nowhere on this page. */
function libraryHtml(l) {
  if (!l) return '';
  const [level, words] = healthOf(l);
  return section('Common library', rows(row({ title: say('Documents shared by the people of this client'), sub: `<span class="${level}">${esc(words)}</span>` }))
    + `<div class="row wrap">${l.waiting ? btn(t('Apply'), 'apply', { id: l.id }) : ''}${btn(t('Restart'), 'restart', { id: l.id })}${btn(t('Remove'), 'library-remove', { id: l.id, cls: 'btn-quiet' })}</div>`);
}
PAGES.client = { nav: 'people', list: peopleList, html(id) {
  const c = state.clients?.[id], list = people().filter(p => p.client === id), o = c?.offer || {}, n = Object.keys(state.features || {}).length;
  if (!c && !list.length) return personHtml('');
  const boss = list.find(p => p.all.some(a => a.manager)), full = c?.seats > 0 && seatsOf(id).used >= c.seats;
  return back('people', t('People here')) + profile(avatar(id, clientName(id), 'sq big'), clientName(id), boss ? say('Looked after by {name}', { name: boss.name }) : say('Nobody of the client looks after its people'))
    + seatDots(id) + `<p class="muted">${esc(seatsText(id))}</p>` + (c ? btn(t('Add a person'), 'add', { id, cls: 'btn-primary large', off: full }) + (full ? `<p class="muted small">${say('All the places are taken: suspend someone, or add a place to the contract.')}</p>` : '') : '')
    + section('People here', rows(list.map(p => personRow(p)).join('')))
    + libraryHtml(libraryOf(id))
    + (c ? section('Contract', rows(row({ title: say('Places'), value: c.seats || say('not counted') }) + row({ title: say('Profession'), value: say(state.trades?.[o.trade || ''] || '') }) + row({ title: say('AI allowance per person'), value: esc(o.ai_monthly ? t('{n} $ a month', { n: o.ai_monthly }) : t('Their own AI')) })
      + row({ title: say('Features'), value: esc(o.without?.length ? t('{n} of {all}', { n: n - o.without.length, all: n }) : t('All of them')) })), `${icon('lock', 'i-sm')} ${say('Set by the contract')}`) + clientRules(id, c) : '');
} };
