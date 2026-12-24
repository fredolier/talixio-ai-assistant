// What is decided for people (1.257.0, docs/design/house-rules.md): the rules, the AI given ready to use, the account of the law
// sites. The same dialogs serve the server, a client and a person: only the address they are sent to changes.
const RULE_KINDS = { names: ['Which ones', 'agenda, crm'], sites: ['Addresses', 'example.com, example.org'] };
const listOf = s => s.split(/[\s,;]+/).filter(Boolean);
const rulesOf = r => (state.rules || []).filter(x => x.id in (r || {}));
/** How the rules stand, in a few words. */
const rulesWords = r => { const n = rulesOf(r).length; return n === 0 ? t('None') : n === 1 ? t(rulesOf(r)[0].name) : t('{n} rules', { n }); };
/** Their names, under that count: one alone is already named. */
const rulesList = r => { const l = rulesOf(r); return l.length > 1 ? l.map(x => t(x.name)).join(' · ') : ''; };
/** Every rule with its words, ticked or not; a list has its names beside it. Gives the rules chosen, or null. */
async function askRules(title, now, html = '') {
  const fields = state.rules.flatMap(r => { const on = r.id in (now || {}), kind = RULE_KINDS[r.kind];
    return [{ id: r.id, type: 'checkbox', value: on, label: `<b>${say(r.name)}</b><br><small class="muted">${say(r.about)}</small>` },
      ...(kind ? [{ id: r.id + '-list', label: `${say(kind[0])}<span class="sr-only"> (${say(r.name)})</span>`, value: on ? now[r.id].join(', ') : '', placeholder: kind[1] }] : [])]; });
  const v = await ask(title, { ok: t('Save'), html, fields });
  return v && Object.fromEntries(state.rules.filter(r => v[r.id]).map(r => [r.id, r.kind === 'switch' ? true : listOf(v[r.id + '-list'])]));
}
const RULES_SAY = () => `<p class="muted">${say('The assistant itself applies them: nobody can lift one from their settings. Turned off again, everything comes back as it was.')}</p>`;

// ---- a person, and their contract ----
const packName = id => state.settings.ai_packs?.[id]?.name || id;
function rulesSection(p) {
  const file = !!p.client, ai = p.ai_pack ? packName(p.ai_pack) : t('None');
  const fixed = file ? `${icon('lock', 'i-sm')} ${say('Set by the contract')}` : '';
  return section('What is decided for them', rows(row({ title: say('Rules'), sub: esc(rulesList(p.rules)), value: esc(rulesWords(p.rules)), act: file ? '' : 'rules', id: p.id })
    + row({ title: say('AI pack'), sub: say('Models and voice, ready to use'), value: `<span class="no-i18n">${esc(ai)}</span>`, act: file ? '' : 'pack-of', id: p.id }))
    + (p.rules_missing ? note(`<p>${say('The AI is not closed yet: no AI is given to this person. Choose a pack, or a European provider in Settings.')}</p>`) : ''), fixed);
}
ACTS.rules = async id => {
  const p = assistant(id), rules = await askRules(t('Rules for {name}', { name: nameOf(p) }), p.rules, RULES_SAY());
  if (rules) { await run(id, 'rules', { rules, ai_pack: p.ai_pack || '' }); toast(t('Saved. Their assistant restarted.')); }
};
ACTS['pack-of'] = async id => {
  const p = assistant(id), packs = Object.entries(state.settings.ai_packs || {});
  if (!packs.length) { location.hash = '#packs'; toast(t('Make a first pack here.')); return; }
  const v = await ask(t('AI pack of {name}', { name: nameOf(p) }), { ok: t('Save'), html: `<p class="muted">${say('With a pack, the person sets nothing up and cannot use another AI.')}</p>`,
    fields: [{ id: 'pack', type: 'select', label: say('Pack'), value: p.ai_pack || '', options: [['', 'None'], ...packs.map(([k, x]) => [k, x.name])] }] });
  if (v) { await run(id, 'rules', { rules: p.rules || {}, ai_pack: v.pack }); toast(t('Saved. Their assistant restarted.')); }
};

// ---- a client: what its contract fixes, and what the firm decided on its own page ----
function clientRules(id, c) {
  const o = c.offer || {}, line = (title, value, act) => row({ title: say(title), value, act, id });
  return section('Rules and AI of the contract', rows(line('Rules', esc(rulesWords(o.rules))) + line('AI pack', o.ai_pack ? `<span class="no-i18n">${esc(packName(o.ai_pack))}</span>` : say('None'))), `${icon('lock', 'i-sm')} ${say('Set by the contract')}`)
    + section('Decided by the client', rows(line('Rules', esc(rulesWords(c.rules)), 'house-rules') + line('Their own AI, brought by the firm', c.ai ? `<span class="no-i18n">${esc(c.ai)}</span>` : say('None'), 'house-ai') + line('French law account', say(c.law ? 'In place' : 'Not set up'), 'house-law')), say('Whoever looks after its people sets them too'));
}
const house = (id, what, value) => api(`api/clients/${id}/house`, { what, value });
ACTS['house-rules'] = async id => {
  const rules = await askRules(t('Rules of {name}', { name: clientName(id) }), state.clients[id].rules, RULES_SAY());
  if (rules) { await house(id, 'rules', rules); toast(t('Saved. The assistants were restarted.')); }
};
const providers = () => (state.ai_providers || []).map(p => [p.id, p.name]);
const TRANSCRIBE = [['auto', 'As the assistant finds best'], ['provider', 'By the same provider'], ['server', 'On this server'], ['off', 'Not at all']];
const aiFields = (ai, has) => [{ id: 'provider', type: 'select', label: say('Provider'), value: ai.provider || '', options: providers() },
  { id: 'key', type: 'password', label: say('API key'), placeholder: has ? t('unchanged') : '', attrs: ' autocomplete="off"' }, { id: 'url', label: say('Address (optional)'), type: 'url', value: ai.url || '', placeholder: 'https://…/v1' },
  { id: 'transcription', type: 'select', label: say('Voice to text'), value: ai.transcription || 'auto', options: TRANSCRIBE }];
ACTS['house-ai'] = async id => {
  const has = !!state.clients[id].ai;
  const v = await ask(t('The AI of {name}', { name: clientName(id) }), { ok: t('Save'), html: `<p class="muted">${say('They pay their provider themselves. Everyone in the firm uses it and nobody sees the key.')}</p>`,
    fields: [...aiFields({}, false), ...(has ? [{ id: 'none', type: 'checkbox', label: say('Remove it: each person sets their own again') }] : [])] });
  if (v) { await house(id, 'ai', v.none ? {} : { provider: v.provider, key: v.key, url: v.url, transcription: v.transcription }); toast(t('Saved. The assistants were restarted.')); }
};
const LAW_SAY = () => `<p class="muted">${say('Légifrance gives access with an application made on PISTE, the State\'s site. One account per client: its use is counted there.')} <a href="https://piste.gouv.fr" target="_blank" rel="noopener">piste.gouv.fr</a></p>`;
ACTS['house-law'] = async id => {
  const v = await ask(t('French law account of {name}', { name: clientName(id) }), { ok: t('Save'), html: LAW_SAY(),
    fields: [{ id: 'id', label: say('Client ID'), attrs: ' autocomplete="off"' }, { id: 'secret', type: 'password', label: say('Client secret'), attrs: ' autocomplete="off"' }] });
  if (v) { await house(id, 'law', v); toast(t('Saved. The assistants were restarted.')); }
};

// ---- the packs of this server ----
const packWords = p => [state.ai_providers.find(x => x.id === p.provider)?.name || p.provider, p.models?.standard].filter(Boolean).join(' · ');
PAGES.packs = { nav: 'settings', html() {
  const packs = Object.entries(state.settings.ai_packs || {}), used = id => state.instances.filter(p => p.ai_pack === id).length;
  return back('settings', t('Settings')) + head(say('AI packs'), say('An AI with its models and its voice, ready to give. A pack is chosen on the page of a person, or named in a client\'s contract. The key stays on this server.'))
    + (packs.length ? rows(packs.map(([id, p]) => row({ title: `<span class="no-i18n">${esc(p.name)}</span>`, sub: `<span class="no-i18n">${esc(packWords(p))}</span>`, value: esc(t('{n} people', { n: used(id) })), act: 'pack', id })).join('')) : `<div class="empty"><p>${say('No pack yet.')}</p></div>`)
    + btn(t('Add a pack'), 'pack', { cls: 'btn-primary' });
} };
ACTS.pack = async id => {
  const p = state.settings.ai_packs?.[id] || {}, m = p.models || {};
  const v = await ask(id ? t('Change this pack') : t('Add a pack'), { ok: t('Save'), html: id ? `<p class="muted small">${say('Name in a contract: {id}', { id })}</p>` : '', fields: [
    { id: 'name', label: say('Name'), value: p.name || '', attrs: ' required maxlength="60"' }, ...aiFields(p, !!p.key),
    { id: 'standard', label: say('Usual model (empty: the provider\'s)'), value: m.standard || '' }, { id: 'fast', label: say('Fast model'), value: m.fast || '' }, { id: 'deep', label: say('Model for hard work'), value: m.deep || '' },
    { id: 'voice', label: say('Model for the voice'), value: p.transcription_model || '' }, ...(id ? [{ id: 'none', type: 'checkbox', label: say('Remove this pack') }] : [])] });
  if (!v) return;
  const { name, provider, key, url, transcription, standard, fast, deep, voice, none } = v;
  await api('api/ai-packs/' + (id || packId(name)), { pack: none ? null : { name, provider, key, url, transcription, transcription_model: voice, models: { standard, fast, deep } } });
  toast(t('Saved.'));
};
/** The name a contract calls it by: made from its first name, for good. */
function packId(name) {
  const packs = state.settings.ai_packs || {}, base = slug(name) || 'pack';
  for (let n = 1; ; n++) { const id = n > 1 || base.length < 2 ? `${base}-${n}` : base; if (!packs[id]) return id; }
}

// ---- for everyone on this server (the Settings page) ----
function decidedSection() {
  const s = state.settings, n = Object.keys(s.ai_packs || {}).length;
  return section('Decided for everyone', rows(row({ title: say('Rules'), sub: esc(rulesList(s.rules)), value: esc(rulesWords(s.rules)), act: 'all-rules', lead: icon('lock') })
    + row({ title: say('AI packs'), sub: say('Models and voice, ready to give'), value: String(n), go: 'packs', lead: icon('sparkles') })
    + row({ title: say('French law account'), sub: say('For the assistants without a client\'s own'), value: say(s.law?.id ? 'In place' : 'Not set up'), act: 'all-law', lead: icon('text-quote') })));
}
ACTS['all-rules'] = async () => {
  const rules = await askRules(t('Rules for everyone'), state.settings.rules, RULES_SAY() + `<p class="muted small">${say('A client can add its own; it cannot lift these.')}</p>`);
  if (rules) { await api('api/settings', { rules }); toast(t('Saved. The assistants were restarted.')); }
};
ACTS['all-law'] = async () => {
  const law = state.settings.law || {};
  const v = await ask(t('French law account'), { ok: t('Save'), html: LAW_SAY(), fields: [{ id: 'id', label: say('Client ID'), value: law.id || '', attrs: ' autocomplete="off"' }, { id: 'secret', type: 'password', label: say('Client secret'), placeholder: law.secret ? t('unchanged') : '', attrs: ' autocomplete="off"' }] });
  if (v) { await api('api/settings', { law: v }); toast(t('Saved. The assistants were restarted.')); }
};
