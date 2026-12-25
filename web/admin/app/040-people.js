// People: who is on this server. One line per person, whatever the number of their assistants; first those something is wrong with.

/** One assistant's health: [level, words]. */
function healthOf(p) {
  if (p.suspended) return ['idle', t('Access suspended, nothing was deleted')];
  if (p.state !== 'running') return ['bad', t(p.state === 'missing' ? 'Its container is missing' : 'Stopped')];
  if (p.health === 'unhealthy' || p.answers === false) return ['bad', t('Does not answer any more')];
  if (p.health === 'starting') return ['wait', t('Starting…')];
  if (p.oom) return ['wait', t('Stopped once for lack of memory')];
  if (p.failing) return ['wait', t('{n} failed checks', { n: p.failing })];
  return ['ok', t('All is well')];
}
const WORST = ['bad', 'wait', 'ok', 'idle'];
/** « Camille Roy — Work »: the person, then what this assistant is for. */
const nameParts = p => { const [who, ...rest] = String(p.name || p.id).split(/\s+[—–-]\s+/); return [who, rest.join(' - ')]; };

/**
 * The people: assistants that one sign-in opens are one person's. This only gathers them on the screen, it opens nothing.
 * A person is found by the identifier of any of their assistants.
 */
function people() {
  if (people.of === state) return people.list;
  const all = state.instances, by = Object.fromEntries(all.map(p => [p.id, p])), seen = new Set();
  people.of = state;
  return people.list = all.flatMap(first => {
    if (seen.has(first.id)) return [];
    const own = [], next = [first.id];
    while (next.length) { const id = next.shift(); if (seen.has(id) || !by[id]) continue; seen.add(id); own.push(by[id]); next.push(...by[id].links); }
    own.sort((a, b) => a.created - b.created);
    const lead = own[0], names = new Set(own.map(p => nameParts(p)[0]));
    const [level, words] = own.map(healthOf).sort((a, b) => WORST.indexOf(a[0]) - WORST.indexOf(b[0]))[0];
    return { id: lead.id, name: names.size === 1 ? [...names][0] : lead.name || lead.id, email: own.find(p => p.email)?.email || '', client: own.find(p => p.client)?.client || '', all: own, level, words };
  });
}
const personOf = id => people().find(p => p.all.some(a => a.id === id));
const assistant = id => state.instances.find(p => p.id === id);
/** The common library of a client (FleetCommons): nobody's assistant, so never among the people. */
const libraryOf = client => (state.libraries || []).find(p => p.client === client);
const labelOf = p => nameParts(p)[1] || p.name || p.id;
const clientName = id => state.clients?.[id]?.name || id;

const initials = n => n.split(/\s+/).map(x => x[0]).slice(0, 2).join('').toUpperCase();
const hue = s => [...String(s)].reduce((a, c) => (a * 47 + c.charCodeAt(0)) % 360, 40);
/** A person is round, an assistant and a client are square. */
const avatar = (id, name, cls = '') => `<span class="avatar adm-av ${cls}" style="--h:${hue(id)}" aria-hidden="true">${esc(initials(name || id))}</span>`;

function personRow(p, on) {
  const bits = p.all.length > 1 ? say('{n} assistants', { n: p.all.length }) : p.all[0].manager ? say('Manager') : p.all[0].last_activity ? say('Active {when}', { when: ago(p.all[0].last_activity) }) : `<span class="no-i18n">${esc(p.email)}</span>`;
  return row({ title: `<span class="no-i18n">${esc(p.name)}</span>`, sub: p.level === 'ok' ? bits : `<span class="${p.level}">${esc(p.words)}</span>`, lead: avatar(p.id, p.name, p.level === 'idle' ? 'off' : ''),
    go: 'person/' + p.id, cls: p.id === on ? 'on' : '' });
}
const seatsOf = id => ({ used: state.instances.filter(p => p.client === id && !p.suspended).length, all: state.clients?.[id]?.seats || 0 });
const seatsText = id => { const s = seatsOf(id); return s.all ? t(s.used === 1 ? '1 of {all} places used' : '{n} of {all} places used', { n: s.used, all: s.all }) : t('{n} people', { n: s.used }); };
const seatDots = id => { const s = seatsOf(id); return s.all && s.all <= 20 ? `<div class="adm-seats" aria-hidden="true">${Array.from({ length: s.all }, (_, i) => `<i${i < s.used ? ' class="f"' : ''}></i>`).join('')}</div>` : ''; };

function peopleList(arg) {
  const [page] = where(), list = people(), on = page === 'person' || page === 'assistant' ? personOf(arg)?.id : '', firm = page === 'client' ? arg : '';
  const look = list.filter(p => p.level === 'bad'), rest = list.filter(p => p.level !== 'bad'), clients = [...new Set(list.map(p => p.client).filter(Boolean))].sort((a, b) => clientName(a).localeCompare(clientName(b)));
  const alone = rest.filter(p => !p.client), group = (title, ps) => section(title, rows(ps.map(p => personRow(p, on)).join('')));
  return head(say('People here'), !list.length ? '' : look.length ? say(look.length === 1 ? '{n} people, one to look at.' : '{n} people, {bad} to look at.', { n: list.length, bad: look.length }) : say('{n} people, all is well.', { n: list.length }),
    `<button class="btn btn-primary" type="button" data-act="add" data-id="">${icon('plus')}${say('Add')}</button>`)
    + (look.length ? group('To look at', look) : '')
    + clients.map(c => section(clients.length > 1 ? clientName(c) : 'Clients', rows(row({ title: `<span class="no-i18n">${esc(clientName(c))}</span>`, sub: esc(seatsText(c)), lead: avatar(c, clientName(c), 'sq'), go: 'client/' + c, cls: c === firm ? 'on' : '' })
      + rest.filter(p => p.client === c).map(p => personRow(p, on)).join('')))).join('')
    + (alone.length ? clients.length || look.length ? group('Without a client', alone) : rows(alone.map(p => personRow(p, on)).join('')) : '')
    + (!list.length ? `<div class="empty"><span class="tile">${icon('users')}</span><h3>${say('No one yet')}</h3><p>${say('Add the first person: they receive their own assistant.')}</p></div>` : '')
    + `<p class="adm-private">${icon('lock')}<span>${say('You manage who has access. No screen here shows what people write or keep.')}</span></p>
    <button class="btn btn-link" type="button" data-act="transfer">${say('Bring an assistant from another server')}</button>`;
}
PAGES.people = { list: peopleList, html: () => `<div class="empty"><span class="tile">${icon('user')}</span><p>${say('Choose a person.')}</p></div>` };
