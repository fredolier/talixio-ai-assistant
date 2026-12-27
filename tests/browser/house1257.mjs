// 1.257.0: the settings' front page (everything reachable from it, one level on a phone), what an organisation decided (said, and
// out of the way), and the manager's part of it: rules, the firm's AI, its law account, confirmed by the code.
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check: ok }) => {
  const check = (n, good, detail) => ok(`house 1.257: ${n}`, good, detail), shots = process.env.HOUSE_SHOTS;
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 390, height: 844 }, deviceScaleFactor: shots ? 2 : 1 });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = []; p.on('pageerror', e => errors.push(e.message));
  const snap = async n => { if (shots) await p.screenshot({ path: `${shots}/${n}.png` }); };
  let house = { rules: [], ai: '' }, colleagues = false;
  await p.route('**/api/status', async r => { const x = await r.fetch(); const j = await x.json(); if (x.ok()) Object.assign(j, { house, colleagues }); await r.fulfill({ response: x, json: j }); });
  await p.route('**/api/house', r => r.fulfill({ json: { rules: [{ id: 'ai', name: 'AI chosen by the organisation', about: "The models, the transcription and their keys are the organisation's: nobody can use another AI.", list: null }, { id: 'connectors', name: 'Only these connectors', about: "The other connectors (MCP servers, learned sites) stop working, and none can be added or changed. With its site (crm@mcp.example.com), each person can add that one. Empty: none at all.", list: ['<b>crm</b>'] }] } }));
  let locks = [];
  await p.route('**/api/settings', async r => { const x = await r.fetch(); const j = await x.json(); if (r.request().method() === 'GET') for (const g of j.groups) for (const f of g.fields) if (locks.includes(f.key)) f.locked = true; await r.fulfill({ response: x, json: j }); });
  const go = async h => { await p.evaluate(h => { location.hash = h; }, h); await idle(p); await p.waitForTimeout(150); };
  const text = s => p.evaluate(s => document.querySelector(s)?.textContent.trim() || '', s), lines = () => p.$$eval('#set-home a[data-entry]', a => a.map(x => [x.dataset.entry, x.dataset.card || '']));
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])'); await p.waitForFunction(() => state.status && state.spaces?.length); await idle(p);
    await p.click('#more-btn'); await p.click('#more-sheet a[href="#settings"]'); await p.waitForSelector('#set-home .acct-row'); await idle(p);
    const all = await lines(), entries = await p.evaluate(() => asstItems().map(e => e.id).filter(id => id !== 'scripts' || !state.memInfo.scriptsOff));
    check('without a rule, every page of the settings is one line away', entries.filter(e => !['essentials', 'accounts'].includes(e) && !all.some(l => l[0] === e)).length === 0, JSON.stringify([entries, all]));
    check('… nothing is said of an organisation', !await p.isVisible('#house-list') && !await p.isVisible('#house-ai')); await snap('telephone-accueil');
    check('on a phone it is the only menu', !await p.isVisible('#set-nav') && await p.evaluate(() => { const v = document.querySelector('#view-settings'); return v.scrollWidth <= v.clientWidth + 1; }));
    const english = await p.$$eval('#set-home h4, #set-home b, #set-home small', e => e.map(x => x.textContent).filter(x => /\b(the|your|its|what|you)\b/i.test(x))); check('all of it in French', !english.length, english.join(' | '));
    await p.click('#set-home a[data-card=calendar]'); await idle(p);
    check('a line opens its card', await p.isVisible('.set-sec[data-sec=accounts] .group-card[data-id=calendar]') && !await p.isVisible('.set-sec[data-sec=accounts] .group-card[data-id=mailbox]')); await snap('telephone-agenda');
    check('… its tab in sight, on the one line of tabs', await p.evaluate(() => { const b = document.querySelector('.set-sec[data-sec=accounts] .set-tabs'), r = b.querySelector('[aria-selected=true]').getBoundingClientRect(), q = b.getBoundingClientRect(); return r.left >= q.left - 1 && r.right <= q.right + 1; }));
    await p.goBack(); await idle(p); check('Back leads to the front page', await p.isVisible('#set-home') && await p.evaluate(() => location.hash) === '#settings');
    await p.click('#set-home a[data-entry=masked]'); await idle(p); await p.waitForSelector('#view-privacy .asst-back', { state: 'visible' }); await p.click('#view-privacy .asst-back'); await idle(p); check('… and so does the arrow of any page', await p.isVisible('#set-home'));
    await p.fill('#set-search', 'spotify'); check('the search still finds a setting', await p.isVisible('.group-card[data-id=spotify]') && !await p.isVisible('#set-home')); await p.fill('#set-search', '');
    check('… and gives the front page back', await p.isVisible('#set-home'));

    house = { rules: ['settings', 'ai', 'connectors'], ai: 'Mistral AI' }; locks = ['TALIXIO_DOLIBARR_URL', 'TALIXIO_GOOGLE_CLIENT_ID', 'TALIXIO_GOOGLE_CLIENT_SECRET', 'TALIXIO_CLAUDE_MODEL'];
    await p.reload(); await p.waitForSelector('#shell:not([hidden])'); await p.waitForFunction(() => state.status && state.spaces?.length); await go('#settings'); await p.waitForSelector('#house-list:not([hidden])');
    check('what was decided is said, a name never read as HTML', /Décidé par votre organisation/.test(await text('#house-list')) && /Mistral AI/.test(await text('#house-list')) && !await p.$('#house-list b b')); await snap('telephone-organisation');
    await go('#settings/model'); check('the AI of the organisation: nothing to set', await p.isVisible('#house-ai') && !await p.isVisible('#mb-tabs') && !await p.isVisible('#eu-card') && !await p.isVisible('#acc-card'));
    await go('#settings/accounts'); await p.evaluate(() => sectionTabs('accounts', 'calendar')); check('a setting it keeps is out of sight, the others stay', !await p.isVisible('.field[data-key=TALIXIO_GOOGLE_CLIENT_ID]') && await p.isVisible('.group-card[data-id=calendar]'));
    await p.evaluate(() => sectionTabs('accounts', 'mcp-card')); check('no way to add a connector', !await p.isVisible('#conn-install') && !await p.isVisible('#mcp-config'));

    // the manager's part
    const sent = [], catalog = [{ id: 'sharing', name: 'No link to people outside', about: "Nobody can share a file or a folder by a public link; the links already sent stop opening.", kind: 'switch' }, { id: 'connectors', name: 'Only these connectors', about: "The other connectors (MCP servers, learned sites) stop working, and none can be added or changed. With its site (crm@mcp.example.com), each person can add that one. Empty: none at all.", kind: 'names' }, { id: 'masking', name: 'Names masked before the AI', about: "Names and personal data are always masked before a text reaches the AI. Each person can still say that a word is not one of them.", kind: 'switch' }];
    let page = { ready: true, seats: 3, mail: true, code: 'app', open: false, waiting: [], last: null, people: [{ id: 'mia', name: 'Mia', email: 'mia@firm.example', manager: true, suspended: false, since: 1, sent: null }],
      house: { rules: { sharing: true }, above: { masking: true }, europe: false, ai: { from: '', name: '', pack: '', provider: '', url: '', open: true }, law: { from: '', id: '' }, catalog, providers: [{ id: 'mistral', name: 'Mistral AI', country: 'France', keys: 'https://console.mistral.ai', url: false }, { id: 'infomaniak', name: 'Infomaniak', country: 'Switzerland', keys: 'https://manager.infomaniak.com', url: true }] } };
    await p.route('**/api/colleagues', async r => { if (r.request().method() === 'POST') sent.push(r.request().postDataJSON()); await r.fulfill({ json: page }); });
    house = { rules: [], ai: '' }; colleagues = true; await p.evaluate(() => refreshStatus()); await go('#colleagues'); await p.waitForSelector('#coll-house .acct-row'); await snap('telephone-cabinet');
    const save = async () => { await p.fill('#coll-code', '123456'); await p.click('#coll-go'); await p.waitForSelector('#coll-dialog', { state: 'hidden' }); return sent.at(-1); };
    await p.click('[data-coll=rules]'); await snap('telephone-cabinet-regles');
    check('a rule set above is ticked and closed', await p.isDisabled('[data-rule=masking]') && await p.isChecked('[data-rule=masking]') && !await p.isDisabled('[data-rule=sharing]'));
    await p.uncheck('[data-rule=sharing]'); await p.check('[data-rule=connectors]'); await p.fill('[data-list=connectors]', 'agenda; crm');
    let s = await save(); check('the rules leave with the code, only the firm\'s own', s.do === 'rules' && s.code === '123456' && JSON.stringify(s.value) === '{"connectors":["agenda","crm"]}', JSON.stringify(s));
    await p.click('[data-coll=ai]'); check('no provider: no key asked', !await p.isVisible('#house-key')); await p.selectOption('#house-prov', 'infomaniak'); check('an address only where one is needed', await p.isVisible('#house-url')); await p.selectOption('#house-prov', 'mistral');
    await snap('telephone-cabinet-ia'); check('… and not elsewhere', !await p.isVisible('#house-url')); await p.fill('#house-key', 'k'); s = await save(); check('the firm\'s AI', JSON.stringify(s.value) === '{"provider":"mistral","key":"k","url":""}', JSON.stringify(s));
    await p.click('[data-coll=law]'); check('the key typed before is gone', !await p.$('#house-key')); await p.fill('#house-id', 'i'); await p.fill('#house-secret', 's'); s = await save(); check('the law account', JSON.stringify(s.value) === '{"id":"i","secret":"s"}', JSON.stringify(s));
    page = { ...page, house: { ...page.house, ai: { from: 'contract', name: 'Mistral AI', pack: 'Europe', provider: '', url: '', open: false } } }; await p.evaluate(() => loadColleagues()); check('an AI of the contract is not theirs to change', await p.isDisabled('[data-coll=ai]') && /Europe/.test(await text('#coll-house')));
    check('nothing wider than the phone', await p.evaluate(() => { const v = document.querySelector('#view-colleagues'); return v.scrollWidth <= v.clientWidth + 1; }));
    check('no error in the page', !errors.length, errors.join(' | '));
  } finally { await ctx.close(); }
};
