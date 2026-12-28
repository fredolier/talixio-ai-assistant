// 1.253.0: the server's admin page, end to end: the real page and its real server (AdminWeb), with an agent that only answers and
// keeps what it was asked. One line per person, the one useful button of each state, what is sent for each act, in French, on a phone.
import { spawn } from 'node:child_process';
import { createHmac } from 'node:crypto';
import { createServer } from 'node:http';
import { mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import net from 'node:net';

const freePort = () => new Promise(r => { const s = net.createServer().listen(0, () => { const p = s.address().port; s.close(() => r(p)); }); });
const answers = async port => { for (let i = 0; i < 200; i++) { if (await new Promise(r => { const c = net.connect(port, '127.0.0.1', () => { c.destroy(); r(true); }); c.on('error', () => r(false)); })) return; await new Promise(r => setTimeout(r, 50)); } };
/** The authenticator's code (RFC 6238), as the phone shows it. */
const totp = (secret, at = Date.now()) => {
  const bits = [...secret].map(c => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'.indexOf(c).toString(2).padStart(5, '0')).join(''), key = Buffer.from(bits.match(/.{8}/g).map(b => parseInt(b, 2)));
  const step = Buffer.alloc(8); step.writeBigUInt64BE(BigInt(Math.floor(at / 30000)));
  const h = createHmac('sha1', key).update(step).digest(), o = h[19] & 15;
  return String((h.readUInt32BE(o) & 0x7fffffff) % 1e6).padStart(6, '0');
};
const now = Math.floor(Date.now() / 1000), hour = 3600;
const one = (id, name, more = {}) => ({ id, name, email: `${id.split('-')[0]}@example.com`, memory_mb: 1024, cpus: 1.5, created: now - 90 * 24 * hour, url: `https://assistant.example.com/${id}/`, links: [], sandbox: true, sandbox_running: true, sandbox_works: true, web_server: 'php', web_server_running: 'php',
  trade: '', ai_monthly: 0, without: [], rules: {}, rules_missing: '', ai_pack: '', client: '', signin: {}, signin_missing: '', manager: false, suspended: false, waiting: false, state: 'running', health: 'healthy', mem_used_mb: 212, check_ms: 41, last_activity: now - 2 * hour, ...more });
const firm = { client: 'favre', rules: { settings: true }, ai_pack: 'europe', trade: 'lawyer', ai_monthly: 30, without: ['coding'], signin: { email_code: true, session_hours: 12 } };
/** What the agent holds: invented people, a firm of five places, one who does not answer. */
export const world = () => ({
  instances: [one('camille', 'Camille Roy — Travail', { links: ['camille-prive'], waiting: true }), one('camille-prive', 'Camille Roy — Privé', { links: ['camille'], email: 'camille@example.com', last_activity: now - 30 * hour }),
    one('hugo', 'Hugo Lenoir', { ...firm, health: 'unhealthy', check_error: 'curl: (28) timed out' }), one('ines', 'Inès Favre', { ...firm, manager: true }), one('jeanne', 'Jeanne Morel', { ...firm, suspended: true, state: 'exited' }), one('marc', 'Marc Duval', { trade: '' })],
  clients: { favre: { name: 'Cabinet Favre', seats: 5, offer: { trade: 'lawyer', ai_monthly: 30, without: ['coding'], rules: { settings: true }, ai_pack: 'europe' }, rules: { sharing: true }, ai: '', law: false } },
  settings: { rules: {}, law: {}, ai_packs: { europe: { name: 'Europe', provider: 'mistral', url: '', key: true, models: { fast: '', standard: 'mistral-large', deep: '' }, transcription: 'provider', transcription_model: '' } }, domain: 'assistant.example.com', mode: 'subdomain', memory_mb: 1024, cpus: 1.5, google_client_id: '', google_client_secret: false, email_authserv: '', eu_provider: 'ovhcloud', eu_key: true, eu_url: '', eu_only: true, eu_lock_mode: 'enforce', eu_lock_hosts: '', auto_update: true, auto_update_tell: 'camille',
    mail: { host: 'smtp.example.com', port: 465, security: 'auto', user: 'talixio', password: true, from: 'Talixio <assistant@example.com>' } },
  rules: [{ id: 'settings', name: 'Settings kept by the organisation', about: 'Each person keeps their own settings: language, mailbox, notifications. The others are out of their sight and cannot be changed.', kind: 'switch' },
    { id: 'connectors', name: 'Only these connectors', about: 'The other connectors (MCP servers, learned sites) stop working, and none can be added or changed. With its site (crm@mcp.example.com), each person can add that one. Empty: none at all.', kind: 'names' }, { id: 'sharing', name: 'No link to people outside', about: 'Nobody can share a file or a folder by a public link; the links already sent stop opening.', kind: 'switch' }],
  ai_providers: [{ id: 'mistral', name: 'Mistral AI' }, { id: 'ovhcloud', name: 'OVHcloud AI Endpoints' }, { id: 'anthropic', name: 'Claude' }],
  trades: { '': 'None (everything shows)', lawyer: 'Lawyer' }, features: { coding: 'Development', talia: 'Talia (voice)', apps: 'Apps' },
  signin: { session_hours: { 0: '30 days (default)', 8: '8 hours', 12: '12 hours', 24: '1 day', 168: '7 days', 2160: '90 days' }, trust_days: { 0: 'Every sign-in', 7: '7 days', 30: '30 days', 90: '90 days' } },
  server: { memory_mb: { MemTotal: 15900, MemAvailable: 6100, SwapTotal: 4096, SwapFree: 3900 }, cpu: { cores: 4, load: [0.42, 0.55, 0.48], busy_pct: 12 }, disk: { total_gb: 460, free_gb: 112, images_gb: 9.4, volumes_gb: 38, cache_gb: 3.1, cleanable_gb: 4.2, low: false }, host: { os: 'Debian GNU/Linux 13', docker: '28.1', uptime_s: 41 * 86400 },
    sizing: { level: 'ok', promised_mb: 9200, cpus_promised: 9, room_for: 5, per_person_mb: 1024, checks: [] }, image: { built: 'e55e553', built_at: now - 20 * hour, branch: 'main', previous: true }, git_branch: 'main', ollama_models: [],
    services: [{ name: 'caddy', role: 'HTTPS and addresses', state: 'running', health: 'healthy', ms: 4, mem_used_mb: 31, mem_limit_mb: 256 }, { name: 'agent', role: 'Runs the admin page\'s actions', state: 'running', mem_used_mb: 44 }, { name: 'ollama', role: 'Search by meaning (shared)', state: 'running', health: 'healthy', ms: 9, mem_used_mb: 610 }],
    optional: [{ id: 'ollama', name: 'Memory search', by: 'Ollama', memory_mb: 1536, disk_mb: 1500, what: 'Assistants find what they know by meaning, not only by words, without any API key.', on: true, state: 'running', downloaded: true },
      { id: 'voice', name: 'Talia\'s voice', by: 'Piper', memory_mb: 0, disk_mb: 300, what: 'Talia speaks with a natural voice made on this server: three French voices and an English one, to choose on Talia\'s screen.', on: false, state: 'off', downloaded: false }] },
  job: { state: 'none' }, night: { last: { ok: true, to: '1.249.0', from: '1.248.0', at: now - 18 * hour } }, update: { new: true, latest: { number: '1.254.0', sha: 'abc1234def', date: new Date().toISOString(), subject: 'x' }, changes: '- A new administration page.' },
  store: { available: true, writable: true, submissions: [{ id: 's1', kind: 'app', name: 'Suivi des audiences', status: 'pending', who: 'Inès Favre', space: 'Cabinet', at: now - 3 * hour, note: 'Les audiences de la semaine, par juridiction.', item: { html: '<script>window.stolen = 1</script>', script: 'x', sources: [], connectors: {} } }],
    catalog: { apps: [{ id: 'a1', name: 'Notes de frais', icon: '🧾', version: 3, at: now - 9 * 24 * hour, by: { who: 'Marc Duval' }, description: 'Les reçus photographiés, rangés par mois.', package: { html: '', script: '' } }], connectors: [{ id: 'c1', name: 'Légifrance', version: 1, at: now - 20 * 24 * hour, description: 'Codes et jurisprudence.' }], roles: [], assets: [] } },
});

/** The agent: gives the world, keeps each request, and changes what the page must then show. */
function agent(w, asked) {
  return createServer((q, r) => {
    let raw = ''; q.on('data', d => raw += d); q.on('end', () => {
      const path = q.url.split('?')[0], b = raw ? JSON.parse(raw) : {}, m = path.match(/^\/instances\/([a-z0-9-]+)\/([a-z-]+)$/), p = m && w.instances.find(x => x.id === m[1]);
      let out = { ok: true }, code = 200;
      if (q.method === 'POST') asked.push([path, b]);
      if (path === '/instances' && q.method === 'GET') out = w;
      else if (path === '/instances') { w.instances.push(one(b.id, b.name, { email: b.email })); out = { id: b.id, url: `https://assistant.example.com/${b.id}/`, password: 'only-once' }; }
      else if (path === '/server') out = w.server; else if (path === '/job') out = w.job; else if (path === '/night') out = w.night; else if (path === '/check-update') out = w.update; else if (path === '/store') out = w.store;
      else if (path === '/settings') { Object.assign(w.settings, b); out = { settings: w.settings, recreated: false }; }
      else if (path === '/clients/favre/house') w.clients.favre[b.what] = b.what === 'rules' ? b.value : b.what === 'ai' ? b.value.provider || '' : !!b.value.id;
      else if (path.startsWith('/ai-packs/')) { const k = path.slice(10); if (b.pack) w.settings.ai_packs[k] = { ...b.pack, key: true }; else delete w.settings.ai_packs[k]; }
      else if (path === '/clients/favre/add') out = { answer: w.instances.filter(x => x.client && !x.suspended).length > 4 ? 'full' : 'ok' };
      else if (p) {
        const does = { suspend: () => Object.assign(p, { suspended: true, state: 'exited' }), resume: () => { Object.assign(p, { suspended: false, state: 'running' }); return { answer: 'ok' }; }, restart: () => { p.health = 'healthy'; }, recreate: () => { p.waiting = false; }, 'access-link': () => ({ answer: 'ok' }),
          rules: () => { Object.assign(p, b); }, offer: () => { Object.assign(p, b, { waiting: true }); }, signin: () => { p.signin = b.signin; }, 'reset-password': () => ({ password: 'only-once' }), logs: () => ({ text: '<img src=x onerror="window.stolen = 1">' }), links: () => { p.links = b.links; for (const x of w.instances) if (b.links.includes(x.id)) x.links = [p.id]; } };
        if (m[2] === 'sandbox') { code = 400; out = { error: 'not on this server' }; } else out = { ok: true, ...(does[m[2]]?.() || {}) };
      }
      r.writeHead(code, { 'Content-Type': 'application/json' }); r.end(JSON.stringify(out));
    });
  });
}

/** The admin page running on a new folder, set up and signed in from `page`. */
export async function openAdmin({ root, w, asked }) {
  const dir = mkdtempSync(join(tmpdir(), 'talixio-admin-')), port = await freePort(), agentPort = await freePort(), fake = agent(w, asked).listen(agentPort, '127.0.0.1');
  const php = spawn('php', ['-S', `127.0.0.1:${port}`, join(root, 'deploy/docker/admin.php')], { stdio: 'ignore', env: { ...process.env, TALIXIO_ADMIN_DIR: dir, TALIXIO_AGENT_URL: `http://127.0.0.1:${agentPort}`, TALIXIO_AGENT_TOKEN: 'x'.repeat(40), PHP_CLI_SERVER_WORKERS: '4' } });
  await answers(port);
  let secret = '';
  const enter = async p => {
    await p.goto(`http://127.0.0.1:${port}/`); await p.waitForSelector('#login:not([hidden]),#setup:not([hidden]),#app:not([hidden])');
    if (await p.isVisible('#app')) return; // the context came with a session
    if (await p.isVisible('#setup')) {
      const boot = spawn('php', [join(root, 'deploy/docker/admin.php')], { stdio: 'ignore', env: { ...process.env, TALIXIO_ADMIN_DIR: dir, TALIXIO_AGENT_URL: 'http://127.0.0.1:1', TALIXIO_AGENT_TOKEN: 'x'.repeat(40) } }); await new Promise(r => boot.on('exit', r));
      await p.fill('#s-code', JSON.parse(readFileSync(join(dir, 'admin.json'), 'utf8')).setup_code); await p.click('#s-btn'); await p.waitForSelector('#s-step2:not([hidden])');
      secret = (await p.textContent('#s-secret')).replace(/\s/g, ''); await p.fill('#s-pw', 'correct horse battery'); await p.fill('#s-totp', totp(secret)); await p.click('#s-btn');
    } else { await p.fill('#l-pw', 'correct horse battery'); await p.fill('#l-code', totp(secret, Date.now() + 30000)); await p.click('#login button'); }
    await p.waitForSelector('#app:not([hidden])');
  };
  return { enter, close() { php.kill(); fake.close(); rmSync(dir, { recursive: true, force: true }); } };
}

export default async ({ browser, root, check: ok }) => {
  const check = (name, good, detail) => ok(`admin 1.253: ${name}`, good, detail), w = world(), asked = [], errors = [], shots = process.env.ADMIN_SHOTS;
  const admin = await openAdmin({ root, w, asked }), contexts = [];
  const open = async (viewport, more = {}) => { const c = await browser.newContext({ locale: 'fr-FR', viewport, deviceScaleFactor: shots ? 2 : 1, ...more }); contexts.push(c); const p = await c.newPage(); p.on('pageerror', e => errors.push(e.message)); p.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) errors.push(m.text()); }); await admin.enter(p); return p; };
  const go = async (p, hash) => { await p.evaluate(h => { location.hash = h; }, hash); await p.waitForTimeout(250); };
  const text = (p, s) => p.evaluate(s => document.querySelector(s)?.innerText || '', s), last = () => JSON.stringify(asked.at(-1)), settle = p => p.waitForTimeout(350);
  const snap = async (p, n) => { if (shots) await p.screenshot({ path: `${shots}/${n}.png` }); };
  const yes = async p => { await p.waitForSelector('#dlg[open]'); await p.click('#dlg-ok'); await settle(p); };
  const PAGES = ['people', 'person/camille', 'assistant/camille', 'person/hugo', 'person/jeanne', 'person/marc', 'client/favre', 'server', 'services', 'updates', 'activity', 'settings', 'packs', 'settings/addresses', 'settings/ai', 'settings/inventory', 'settings/mail', 'settings/new', 'settings/google', 'settings/incoming', 'security', 'store'];
  try {
    const pc = await open({ width: 1280, height: 900 });
    const list = await text(pc, '#list'), lines = await pc.$$eval('#list .adm-row b', e => e.map(x => x.textContent));
    check('one line per person: two assistants opened by one sign-in are one person', lines.filter(x => x === 'Camille Roy').length === 1 && /2 assistants/.test(list) && lines.length === 6, lines.join());
    check('what needs a look comes first', lines[0] === 'Hugo Lenoir' && /À regarder/i.test(list) && /Ne répond plus/.test(list), list.slice(0, 200));

    await go(pc, 'settings/inventory'); await pc.fill('#st-inv-url', 'https://inventory.example.com'); await pc.fill('#st-inv-ip', '192.0.2.10'); await pc.click('#page [type=submit]'); await settle(pc);
    check('the model inventory: sent as set, an empty key keeps the one there', last() === '["/settings",{"inventory_url":"https://inventory.example.com","inventory_ip":"192.0.2.10"}]', last()); await snap(pc, 'inventory');
    await go(pc, 'person/hugo'); check('the one button of someone whose assistant does not answer: restart it', (await text(pc, '#page > .btn.large')) === 'Relancer', await text(pc, '#page > .btn.large'));
    await pc.click('#page > .btn.large'); await settle(pc); check('… it is restarted, and the page says all is well', last() === '["/instances/hugo/restart",{"lang":"fr"}]' || asked.at(-1)[0] === '/instances/hugo/restart' && /Tout va bien/.test(await text(pc, '#page')), last());
    check('what the contract sets is shown, not offered to change', !await pc.$('#page [data-set=trade]') && /contrat/i.test(await text(pc, '#page')));
    await pc.click('#page > .btn.large'); await yes(pc); check('then its button sends the access, to the person alone, in their language', asked.at(-1)[0] === '/instances/hugo/access-link' && asked.at(-1)[1].lang === 'fr' && /hugo@example\.com/.test(await text(pc, '#toast')), last());
    await go(pc, 'person/jeanne'); await pc.click('#page > .btn.large'); await settle(pc); check('a suspended access is opened again', asked.at(-1)[0] === '/instances/jeanne/resume' && /Tout va bien/.test(await text(pc, '#page')), last());
    await pc.click('#page [data-act=suspend]'); await yes(pc); check('… and suspended', asked.at(-1)[0] === '/instances/jeanne/suspend' && /suspendu/i.test(await text(pc, '#page')));
    check('someone is removed only once suspended, or when their assistant is down', !!await pc.$('#page [data-act=remove]') && (await go(pc, 'person/marc'), !await pc.$('#page [data-act=remove]')));

    await pc.selectOption('#page [data-set=trade]', 'lawyer'); await settle(pc);
    check('the offer is sent whole: a profession changed keeps the rest', asked.at(-1)[0] === '/instances/marc/offer' && asked.at(-1)[1].trade === 'lawyer' && asked.at(-1)[1].ai_monthly === 0 && Array.isArray(asked.at(-1)[1].without), last());
    check('… and the page says when it applies', /cette nuit/.test(await text(pc, '#page')) && !!await pc.$('#page .adm-note [data-act=apply]'));
    await pc.click('#page .adm-note [data-act=apply]'); await settle(pc); check('… or now', asked.at(-1)[0] === '/instances/marc/recreate' && !await pc.$('#page .adm-note [data-act=apply]'));
    await pc.click('#page [data-rule=email_code]'); await settle(pc); await pc.selectOption('#page [data-rule=session_hours]', '12'); await settle(pc);
    check('the sign-in rules are kept together, as numbers', JSON.stringify(asked.at(-1)[1].signin) === '{"email_code":true,"session_hours":12}', last());
    await pc.click('#page details[data-key=tech] summary'); await pc.click('#page [data-set=sandbox]'); await settle(pc);
    check('a switch the server refused goes back, with the reason', await pc.isChecked('#page [data-set=sandbox]') && /not on this server/.test(await text(pc, '#toast')));
    await pc.evaluate(() => load()); await settle(pc); check('what was open stays open when the page refreshes itself', await pc.$eval('#page details[data-key=tech]', d => d.open));
    await pc.click('#page [data-act=logs]'); await pc.waitForSelector('#dlg[open] .logs'); check('a log is text, never code', /onerror/.test(await text(pc, '#dlg-body')) && !await pc.evaluate(() => window.stolen)); await pc.keyboard.press('Escape'); await settle(pc);
    await pc.click('#page [data-act=lost]'); await pc.selectOption('#f-what', 'phone'); await yes(pc); check('a lost phone: its ways in are closed, the password is not touched', asked.at(-1)[0] === '/instances/marc/reset-totp', last());

    await pc.click('#page [data-act=more]'); await pc.waitForSelector('#dlg[open]'); await pc.fill('#f-label', 'Association'); await yes(pc); await pc.waitForTimeout(400);
    check('another assistant for the same person: made, then opened by the same sign-in', asked.at(-2)[1].id === 'marc-duval-association' && asked.at(-2)[1].name === 'Marc Duval — Association' && asked.at(-1)[0] === '/instances/marc-duval-association/links' && asked.at(-1)[1].links[0] === 'marc', JSON.stringify(asked.slice(-2)));
    await go(pc, 'people'); await pc.click('#list [data-act=add]'); await pc.waitForSelector('#dlg[open]'); await pc.fill('#f-name', 'Élise Paté'); await pc.fill('#f-email', 'elise@example.com'); await yes(pc); await pc.waitForTimeout(500);
    check('someone new: an identifier from the name, and the access sent at once, no password shown', asked.at(-2)[1].id === 'elise-pate' && asked.at(-1)[0] === '/instances/elise-pate/access-link' && asked.at(-1)[1].new === true && !await pc.isVisible('#dlg') && await pc.evaluate(() => location.hash) === '#person/elise-pate', JSON.stringify(asked.slice(-2)));
    await go(pc, 'client/favre'); check('a firm: its places, who looks after it, its contract', /2 places utilisées sur 5/.test(await text(pc, '#page')) && /Inès Favre/.test(await text(pc, '#page .adm-who')) && !await pc.$('#page [data-set]'), (await text(pc, '#page')).slice(0, 160));
    check('a firm: without a common library, nothing of one', !/Bibliothèque commune/.test(await text(pc, '#page')));
    w.libraries = [one('lib-favre', 'Common library', { client: 'favre', library: true, url: '' })]; await pc.reload(); await go(pc, 'client/favre');
    check('a firm: its common library, apart from its people and its places', /Bibliothèque commune/.test(await text(pc, '#page')) && /2 places utilisées sur 5/.test(await text(pc, '#page')) && !/lib-favre/.test(await text(pc, '#page')) && !!await pc.$('#page [data-act=library-remove]'));
    w.libraries = [];
    await pc.click('#page [data-act=add]'); await pc.waitForSelector('#dlg[open]'); await pc.fill('#f-name', 'Luc Petit'); await pc.fill('#f-email', 'luc@example.com'); await yes(pc); check('someone added to a firm goes through its places', asked.at(-1)[0] === '/clients/favre/add' && asked.at(-1)[1].email === 'luc@example.com');

    // 1.257.0: what is decided for people, the packs, the client's own choices
    await go(pc, 'assistant/marc'); await pc.click('#page [data-act=rules]'); await pc.waitForSelector('#dlg[open]'); await snap(pc, 'regles'); await pc.check('#f-connectors'); await pc.fill('#f-connectors-list', 'agenda, crm'); await pc.check('#f-sharing'); await yes(pc);
    check('the rules of a person: a switch is yes, a list is a list, the pack stays', JSON.stringify(asked.at(-1)) === '["/instances/marc/rules",{"lang":"fr","rules":{"connectors":["agenda","crm"],"sharing":true},"ai_pack":""}]', last());
    await pc.click('#page [data-act=pack-of]'); await pc.selectOption('#f-pack', 'europe'); await yes(pc);
    check('… the pack chosen keeps the rules', asked.at(-1)[1].ai_pack === 'europe' && asked.at(-1)[1].rules.sharing === true && /Europe/.test(await text(pc, '#page')), last());
    await go(pc, 'person/ines'); check('the rules of a contract are shown, not offered to change', !await pc.$('#page [data-act=rules]') && /Réglages gardés/.test(await text(pc, '#page')));
    await go(pc, 'client/favre'); await pc.click('#page [data-act=house-ai]'); await pc.waitForSelector('#dlg[open]'); await pc.selectOption('#f-provider', 'mistral'); await pc.fill('#f-key', 'sk-client-9'); await yes(pc);
    check('the AI a client brings', asked.at(-1)[0] === '/clients/favre/house' && asked.at(-1)[1].what === 'ai' && asked.at(-1)[1].value.key === 'sk-client-9' && !/sk-client-9/.test(await pc.content()), last());
    await pc.click('#page [data-act=house-law]'); await pc.fill('#f-id', 'piste-id'); await pc.fill('#f-secret', 's-1'); await yes(pc); check('… and its law account', asked.at(-1)[1].what === 'law' && asked.at(-1)[1].value.id === 'piste-id', last()); await snap(pc, 'client-regles');
    await go(pc, 'packs'); await pc.click('#page .btn-primary[data-act=pack]'); await pc.waitForSelector('#dlg[open]'); await pc.fill('#f-name', 'Tout compris'); await pc.selectOption('#f-provider', 'ovhcloud'); await pc.fill('#f-key', 'k-2'); await pc.fill('#f-standard', 'gpt-oss-120b'); await snap(pc, 'formule'); await yes(pc);
    check('a pack: named once, its models and its voice with it', asked.at(-1)[0] === '/ai-packs/tout-compris' && asked.at(-1)[1].pack.models.standard === 'gpt-oss-120b' && asked.at(-1)[1].pack.transcription === 'auto' && /Tout compris/.test(await text(pc, '#page')), last()); await snap(pc, 'formules');
    await pc.click('#page [data-act=pack][data-id=tout-compris]'); await pc.waitForSelector('#dlg[open]'); await pc.check('#f-none'); await yes(pc); check('… and removed', asked.at(-1)[1].pack === null);
    await go(pc, 'settings'); await pc.click('#page [data-act=all-rules]'); await pc.waitForSelector('#dlg[open]'); await pc.check('#f-settings'); await yes(pc); check('a rule for everyone', JSON.stringify(asked.at(-1)) === '["/settings",{"rules":{"settings":true}}]', last()); await snap(pc, 'reglages-regles');

    await go(pc, 'services'); await pc.click('[data-set=service][data-id=voice]'); await pc.waitForSelector('#dlg[open]'); await pc.click('#dlg-cancel'); await settle(pc); check('a service not confirmed stays off', !await pc.isChecked('[data-set=service][data-id=voice]') && asked.at(-1)[0] !== '/service');
    await pc.click('[data-set=service][data-id=voice]'); await yes(pc); check('a service is turned on by its switch', asked.at(-1)[0] === '/service' && asked.at(-1)[1].id === 'voice' && asked.at(-1)[1].on === true, last());
    w.job = { kind: 'service', service: 'voice', state: 'running', message: 'x', updated: now }; await pc.evaluate(() => load()); await go(pc, 'settings'); check('a long job is said on the other pages', !!await pc.$('#notice a[href="#services"]')); w.job = { state: 'none' };
    await go(pc, 'updates'); await pc.waitForFunction(() => /1\.254\.0/.test(document.querySelector('#page').innerText)); check('a newer version is announced', /disponible/.test(await text(pc, '#page')));
    await go(pc, 'settings/mail'); await pc.fill('#st-mail-host', 'smtp2.example.com'); await pc.click('#page [type=submit]'); await settle(pc);
    check('one subject saved sends that subject only', Object.keys(asked.at(-1)[1]).join() === 'mail' && asked.at(-1)[1].mail.host === 'smtp2.example.com' && asked.at(-1)[1].mail.password === '', last());
    await go(pc, 'activity'); await settle(pc); await pc.evaluate(() => { auditAll = true; draw(true); }); const acts = await text(pc, '#page'); check('the activity says who and what, in words', /Accès envoyé/.test(acts) && /Accès suspendu/.test(acts) && !/instance /.test(acts), acts.slice(0, 200));
    await go(pc, 'store'); await settle(pc); check('the store opens on what waits, and its code does not run', /Suivi des audiences/.test(await text(pc, '#page')) && !await pc.evaluate(() => window.stolen));
    await pc.click('[data-act=store-yes]'); await yes(pc); check('… accepted', asked.at(-1)[0] === '/store/decide' && asked.at(-1)[1].approve === true);

    Object.assign(w, world()); await pc.waitForSelector('#toast', { state: 'hidden' });
    const ph = await open({ width: 390, height: 844 }, { isMobile: true, hasTouch: true });
    for (const [p, size] of [[pc, 'ordinateur'], [ph, 'telephone']]) for (const h of PAGES) {
      await p.evaluate(() => load()); await go(p, h); await p.waitForTimeout(h === 'store' || h === 'activity' || h === 'updates' ? 400 : 50); await snap(p, `${h.replace('/', '-')}-${size}`);
      const over = await p.evaluate(() => Math.max(document.documentElement.scrollWidth - innerWidth, document.querySelector('#pane').scrollWidth - document.querySelector('#pane').clientWidth, document.querySelector('#list').scrollWidth - document.querySelector('#list').clientWidth));
      check(`${h}, ${size}: nothing wider than the page`, over <= 0, String(over));
      const english = await p.evaluate(() => { const w = document.createTreeWalker(document.querySelector('#view'), NodeFilter.SHOW_TEXT), out = []; while (w.nextNode()) if (!w.currentNode.parentElement.closest('.no-i18n,textarea') && /\b(the|and|their|your|with|of|is|are|not|Add|Save|Sign|Name|All|Send|Restart)\b/.test(w.currentNode.textContent)) out.push(w.currentNode.textContent.trim().slice(0, 80)); return out; });
      check(`${h}, ${size}: in French`, english.length === 0, JSON.stringify(english.slice(0, 6)));
      if (size === 'telephone') { const small = await p.$$eval('#view :is(button,a.adm-row,select,.tab), #tabbar a', e => e.filter(x => x.offsetParent && x.getBoundingClientRect().height < 35).map(x => x.innerText.slice(0, 30))); check(`${h}, telephone: every target is big enough`, small.filter(x => !/Faire venir un assistant/.test(x)).length === 0, small.join(' | ')); }
    }
    // the dark theme: the page's own words stay readable on their ground
    const night = await open({ width: 1280, height: 900 }, { colorScheme: 'dark', storageState: await ph.context().storageState() }); // a code serves once: the phone's session
    for (const h of ['people', 'person/marc', 'client/favre', 'server', 'updates', 'store']) {
      await go(night, h); await night.waitForTimeout(400); await snap(night, `${h.replace('/', '-')}-sombre`);
      const faint = await night.evaluate(() => {
        const rgb = c => { const x = document.createElement('canvas').getContext('2d'); x.fillStyle = c; x.fillRect(0, 0, 1, 1); return [...x.getImageData(0, 0, 1, 1).data]; };
        const light = ([r, g, b]) => [r, g, b].map(v => (v /= 255) <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4).reduce((n, v, i) => n + v * [.2126, .7152, .0722][i], 0);
        const ground = e => { for (; e; e = e.parentElement) { const c = rgb(getComputedStyle(e).backgroundColor); if (c[3] > 250) return c; } return [255, 255, 255]; };
        return [...document.querySelectorAll('#view b, #view p, #view h2, #view small, #view .btn, #side a')].filter(e => e.offsetParent && e.innerText?.trim() && !e.disabled && !e.closest('.avatar')).map(e => { const a = light(rgb(getComputedStyle(e).color)), b = light(ground(e)); return [(Math.max(a, b) + .05) / (Math.min(a, b) + .05), e.innerText.slice(0, 40)]; }).filter(x => x[0] < 4.5);
      });
      check(`${h}, dark: readable (4.5:1)`, faint.length === 0, JSON.stringify(faint.slice(0, 5)));
    }
    check('no error in the page', errors.length === 0, errors.slice(0, 4).join(' | '));
  } finally { for (const c of contexts) await c.close(); admin.close(); }
};
