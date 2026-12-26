// The front page of the settings: everything that can be set, in plain words, one line each. And what an organisation decided.

// ---- the settings' front page (1.257.0, docs/design/house-rules.md) ----
// #settings opens here. Each line leads to the place that already existed: nothing is set twice. On a phone this page is the menu
// of the Assistant space (its bars are left to larger screens) and every page leads back to it.
/** [group, the lines: [title, what it is for, icon, entry of ASST or address, card of that section]] */
const SET_HOME = [
  ['About you', [
    ['My account', 'Your sign-in, your devices, the AI you have left', 'user', '#account'],
    ['Download Talia', 'Your assistant by voice, on your Android phone and your PC', 'audio-lines', '#talia/get'],
    ['Display', 'Light or dark, the main colour, the app on your devices', 'sun', 'essentials', 'appearance-card'],
    ['Your profession', 'Your words, and the features you see', 'tag', 'essentials', 'trade-card'],
    ['Notifications', 'How the assistant reaches you: this device, email, Telegram, Signal', 'bell', 'channels'],
    ['Sign-in', 'Password, passkeys, code by email', 'key-round', 'signin', 'passkeys-card'],
  ]],
  ['Your assistant', [
    ['Its name and its day', 'What it is called, its language, its hours', 'star', 'essentials', 'assistant'],
    ['Its AI', 'The models it uses, and their keys', 'bot', 'model'],
    ['What it may do alone', 'The actions and the sites allowed in advance', 'hand', 'signin', 'browser'],
    ['Agents', 'Your machines, their sessions, your repositories and the roles', 'bot', '#agents'],
    ["Agents' rights", 'What your agents may do alone, and what they ask you first', 'shield-check', '#rules'],
    ['Its character', 'How it speaks to you, and what matters to you', 'sparkles', 'mind'],
    ['What it learns', 'What it keeps from your corrections', 'book-open', 'learning'],
    ['Skills', 'What it knows how to do, step by step', 'list-checks', 'skills'],
    ['Its memory', 'What it wrote down about you and your work', 'file-text', 'files'],
    ['Conversation digest', 'The summary it keeps of a long conversation', 'list', 'digest'],
  ]],
  ['Your services', [
    ['Your mailbox', 'To sort your mail and prepare your answers', 'mail', 'accounts', 'mailbox'],
    ['Calendar', 'Google, Outlook or another one', 'calendar-days', 'accounts', 'calendar'],
    ['Music', 'Spotify', 'audio-lines', 'accounts', 'spotify'],
    ['Law', 'French and European law, from the official sites', 'text-quote', 'accounts', 'legifrance'],
    ['Business tools', 'Dolibarr, the figures, your servers, your team of agents', 'layers', 'accounts', 'dolibarr'],
    ['Connectors', 'Other services, connected with MCP', 'plug', 'accounts', 'mcp-card'],
    ['Other assistants', 'Talk with the assistant of someone else', 'users', 'assistants'],
  ]],
  ['Your data', [
    ['Privacy', 'How far your texts may go', 'shield', 'level'],
    ['Spaces', 'The level of each space', 'layers', 'spaces'],
    ['Masked data', 'The names hidden from the AI', 'eye-off', 'masked'],
    ['Where your data goes', 'Each service that receives something', 'globe', 'flows'],
    ['Security', 'What protects this assistant', 'shield-check', 'security'],
    ['Journal', 'Every request that left', 'history', 'journal'],
    ['Search and documents', 'What is indexed, and your files as a network drive', 'search', 'library'],
  ]],
  ['Use and costs', [
    ['Usage', 'What the AI used this month', 'chart-column', 'spending'],
    ['Budget limits', 'The most it may spend', 'sliders-horizontal', 'budget'],
    ['Activity', 'Calls and time, day by day', 'activity', 'usage'],
    ['Model problems', 'What the AI services refused', 'triangle-alert', 'problems'],
    ['Tool calls', 'Each action, one by one', 'list', 'tools'],
  ]],
  ['The server', [
    ['System', 'Updates, backups, advanced settings', 'monitor', 'system'],
    ['Scripts', 'The programs it wrote for you', 'command', 'scripts'],
  ]],
];
const houseRules = () => state.status?.house?.rules || [];
/** Told at each status: what a rule closes leaves every screen at once (app.css). */
function houseApply() { for (const r of ['settings', 'ai', 'connectors', 'sharing']) document.documentElement.classList.toggle('house-' + r, houseRules().includes(r)); }
/** A line shows when its page is there, and its card too: a profession, the simple display or a rule can leave them out. */
function setHomeShown(entry, card) {
  if (entry === '#talia/get') return !window.TaliaNative && !tradeOff().includes('talia');
  if (entry[0] === '#') return !tradeOff().includes(entry.slice(1));
  if (simpleHides(entry) || (entry === 'scripts' && state.memInfo.scriptsOff) || (entry === 'assistants' && tradeOff().includes('assistants'))) return false;
  const e = asstItems().find(x => x.id === entry); if (e.view !== 'settings') return true;
  const sec = document.querySelector(`#view-settings .set-sec[data-sec="${e.sec}"]`);
  const cards = card ? [setCard(sec, card)] : [...sec.querySelectorAll('.set-card')];
  return cards.some(c => c && !c.hidden) || e.sec === 'model';
}
const setCard = (sec, id) => sec.querySelector(`:scope > .set-card#${id}, .set-groups > .set-card[data-id="${id}"]`);
function setHome() {
  const box = $('#set-home'); if (state.setSection !== 'home') return;
  const line = ([title, hint, ic, entry, card]) => {
    const e = entry[0] === '#' ? null : asstItems().find(x => x.id === entry), n = e && !card ? asstNote(e) : null;
    return accountLine({ href: e ? e.href : entry, ic: icon(ic), title: t(title), hint: t(entry === 'model' && houseRules().includes('ai') ? 'Decided by your organisation' : hint), value: n?.[1] || '', on: n?.[0] === 'o', attrs: ` data-entry="${esc(entry)}"${card ? ` data-card="${card}"` : ''}` });
  };
  const groups = SET_HOME.map(([title, lines]) => [t(title), lines.filter(l => setHomeShown(l[3], l[4])).map(line)]);
  if (state.status?.colleagues) groups.splice(1, 0, [orgName(), [accountLine({ href: '#colleagues', ic: icon('users'), title: t('The people and the rules'), hint: t('Who has an assistant, and what is decided for everyone'), attrs: ' data-entry="#colleagues"' })]]);
  box.innerHTML = groups.filter(g => g[1].length).map(([title, lines]) => `<section class="card set-home-g"><h4 class="no-i18n">${esc(title)}</h4><ul class="acct-rows">${lines.join('')}</ul></section>`).join('')
    + '<section id="house-list" class="card set-home-g" hidden></section>';
  houseList().catch(e => toast(e.message));
}
$('#doctor').insertAdjacentHTML('afterend', `<div class="set-sec" data-sec="home" hidden><header class="sr-only"><h3>${esc(t('Settings'))}</h3></header><div id="set-home" class="set-home"></div></div>`);
$('#set-home').onclick = e => {
  const a = e.target.closest('a[data-entry]'), en = a && asstItems().find(x => x.id === a.dataset.entry); if (!en) return;
  e.preventDefault();
  if (en.view !== 'settings') { location.hash = en.href; return; }
  history.pushState(null, '', en.href); // Back leads here again
  asstGo(en); if (a.dataset.card) sectionTabs(en.sec, a.dataset.card);
};
// the way back, on a phone
for (const v of Object.keys(ASST_NAV)) {
  document.querySelector(`#view-${v} .asst-path`).insertAdjacentHTML('afterbegin', `<a class="asst-back" href="#settings" aria-label="${esc(t('All the settings'))}">${icon('chevron-left')}<span>${esc(t('Settings'))}</span></a>`);
}

// ---- what the organisation decided ----
/** The rules in force, in words. The server applies them (HouseRules): this only says so. */
async function houseList() {
  const box = $('#house-list'); if (!houseRules().length) return;
  const { rules } = await api('api/house'), ai = state.status.house.ai;
  box.innerHTML = `<h4>${esc(t('Decided by your organisation'))}</h4><ul class="house-rules">${rules.map(r => `<li>${icon('lock')}<span class="acct-t"><b>${esc(t(r.name))}</b><small>${esc(t(r.about))}</small>`
    + `${r.id === 'ai' && ai ? `<small class="no-i18n">${esc(ai)}</small>` : ''}${r.list?.length ? `<small class="no-i18n">${esc(r.list.join(', '))}</small>` : ''}</span></li>`).join('')}</ul>`;
  box.hidden = false;
}
/** After the settings were drawn: a setting the organisation keeps is out of sight, and so is a card with nothing else. */
function houseSettings() {
  const rules = houseRules(), locked = new Set(rules.length ? setFields().filter(f => f.locked).map(f => f.key) : []);
  document.querySelectorAll('#view-settings .group-card').forEach(c => {
    const fields = [...c.querySelectorAll('.field[data-key]')], kept = fields.filter(f => !locked.has(f.dataset.key));
    fields.forEach(f => { if (locked.has(f.dataset.key)) f.hidden = true; });
    if (fields.length && !kept.length) c.hidden = true;
  });
  if (rules.includes('ai')) $('#house-ai').textContent = t('Your organisation chose and pays the AI of this assistant: {name}. There is nothing to set.', { name: state.status.house.ai });
}
$('#view-settings .set-sec[data-sec="model"] > header').insertAdjacentHTML('afterend', '<p id="house-ai" class="card set-card house-ai"></p>');
// ---- end of the settings' front page ----
