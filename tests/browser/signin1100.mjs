// 1.100.0: one sign-in for all of a person's linked assistants. Two assistants under one address (/fred/ and /thread/,
// as on the Docker stack in path mode), linked: the password on one opens the other in the background; the root of the
// server lists the assistants this device opened; signed out of one, its sign-in page offers to come in through the other.
import { idle, track } from './flows.mjs';
import { join } from 'node:path';

export default async ({ browser, root, check }) => {
  const { mkdtempSync, mkdirSync } = await import('node:fs'); const { tmpdir } = await import('node:os');
  const http = await import('node:http'); const net = await import('node:net'); const { execFileSync } = await import('node:child_process');
  const { startWeb } = await import('./server.mjs');
  const free = () => new Promise(r => { const s = net.createServer().listen(0, () => { const p = s.address().port; s.close(() => r(p)); }); });
  const front = await free(), origin = `http://127.0.0.1:${front}`;
  const portal = execFileSync('php', ['-r', 'require "src/autoload.php"; echo Talixio\\Fleet::portal();'], { cwd: root }).toString();
  const keys = { fred: 'f'.repeat(64), thread: 'a'.repeat(64) }, names = { fred: 'Fred', thread: 'Thread' };
  const ports = {}, procs = [], dirs = {};
  for (const id of ['fred', 'thread']) {
    const other = id === 'fred' ? 'thread' : 'fred';
    const data = mkdtempSync(join(tmpdir(), `talixio-one-${id}-`)); mkdirSync(join(data, 'store')); dirs[id] = data;
    ports[id] = await free();
    procs.push(startWeb(root, ports[id], data, { ...process.env, TALIXIO_BASE_PATH: id, TALIXIO_DATA_DIR: data, TALIXIO_PROVIDER: 'echo', TALIXIO_WEB_PASSWORD: 'pw', TALIXIO_NOTIFY: 'none',
      TALIXIO_STORE: join(data, 'store'), TALIXIO_INSTANCE: id, TALIXIO_INSTANCE_NAME: names[id], TALIXIO_SSO_KEY: keys[id],
      TALIXIO_LINKS: JSON.stringify([{ id: other, name: names[other], url: `${origin}/${other}/`, key: keys[other] }]) }));
  }
  // like Caddy: /<id>/... goes to that assistant without its prefix, the root is the portal
  const proxy = http.createServer((req, res) => {
    const id = Object.keys(ports).find(i => req.url.startsWith(`/${i}/`));
    if (!id) { res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' }); return res.end(portal); }
    const up = http.request({ host: '127.0.0.1', port: ports[id], path: req.url.slice(id.length + 1), method: req.method, headers: req.headers }, r => { res.writeHead(r.statusCode, r.headers); r.pipe(res); });
    up.on('error', () => { res.writeHead(502); res.end(); }); req.pipe(up);
  }).listen(front, '127.0.0.1');
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 860 } }); await ctx.addInitScript(track);
  const p = await ctx.newPage();
  try {
    for (const id of Object.keys(ports)) for (let i = 0; i < 80; i++) { try { if ((await fetch(`${origin}/${id}/manifest.json`)).ok) break; } catch {} await new Promise(r => setTimeout(r, 100)); }
    await p.goto(`${origin}/`);
    check('one sign-in: the root of a new device says to open the address given', /Open the address you were given/.test(await p.textContent('#m')) && await p.$$eval('#l a', a => a.length) === 0);

    // the password on Fred opens Thread too
    await p.goto(`${origin}/fred/#chat`); await p.waitForSelector('#password', { timeout: 8000 });
    await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]');
    await p.waitForSelector('#shell:not([hidden])', { timeout: 8000 }); await idle(p);
    let thread = false;
    for (let i = 0; i < 30 && !thread; i++) { thread = (await ctx.cookies(`${origin}/thread/`)).some(c => c.path === '/thread/'); if (!thread) await new Promise(r => setTimeout(r, 100)); }
    await p.goto(`${origin}/thread/#chat`); await p.waitForSelector('#shell:not([hidden]), #login:not([hidden])', { timeout: 8000 }); await idle(p);
    check('one sign-in: the password on one assistant opens the linked one, no password asked', await p.$('#shell:not([hidden])') !== null && thread);

    // the root lists both, the last opened first
    await p.goto(`${origin}/`);
    const listed = await p.$$eval('#l a', a => a.map(x => [x.firstChild.textContent.trim(), new URL(x.href).pathname]));
    check('one sign-in: the root lists the assistants this device opened, the last first', JSON.stringify(listed) === JSON.stringify([['Thread', '/thread/'], ['Fred', '/fred/']]), JSON.stringify(listed));
    await p.click('#l a >> nth=1'); await p.waitForSelector('#shell:not([hidden])', { timeout: 8000 }); await idle(p);
    check('one sign-in: … and opens one, signed in', new URL(p.url()).pathname === '/fred/');

    // signed out of Thread only: its sign-in page offers to come in through Fred, which sends a ticket back
    await p.goto(`${origin}/thread/#chat`); await p.waitForSelector('#shell:not([hidden])', { timeout: 8000 }); await idle(p);
    await p.evaluate(() => document.querySelector('#logout').click()); await p.waitForSelector('#login:not([hidden])', { timeout: 8000 });
    const via = await p.$$eval('#login-via:not([hidden]) a', a => a.map(x => [x.textContent.trim(), x.getAttribute('href')]));
    check('one sign-in: signed out of one, its sign-in offers to come in through the other', via.length === 1 && via[0][0].endsWith('Fred') && via[0][1] === `${origin}/fred/?go=thread`, JSON.stringify(via));
    await p.click('#login-via a'); await p.waitForURL(u => new URL(u).pathname === '/thread/', { timeout: 8000 });
    await p.waitForSelector('#shell:not([hidden]), #login:not([hidden])', { timeout: 8000 }); await idle(p);
    check('one sign-in: … which opens it, signed in, without the password', await p.$('#shell:not([hidden])') !== null && !new URL(p.url()).search, p.url());
    // a go= toward an assistant that is not linked does nothing
    await p.goto(`${origin}/fred/?go=zed#chat`); await p.waitForSelector('#shell:not([hidden])', { timeout: 8000 }); await idle(p);
    check('one sign-in: a go= toward an assistant that is not linked stays here, its query taken out', new URL(p.url()).pathname === '/fred/' && !new URL(p.url()).search, p.url());
    // 1.249.1: Fred's password renewed. Signed in there, Thread is not opened with it: it asks for its own, then the question
    const out = execFileSync('php', ['bin/talixio', 'password'], { cwd: root, input: '\n', env: { ...process.env, TALIXIO_DATA_DIR: dirs.fred, TALIXIO_PROVIDER: 'echo', TALIXIO_NOTIFY: 'none' } }).toString();
    const c2 = await browser.newContext({ viewport: { width: 390, height: 844 } }); await c2.addInitScript(track);
    const q = await c2.newPage(), asked = []; q.on('dialog', d => { asked.push(d.message()); d.accept(); });
    const enter = async pw => { await q.waitForSelector('#login:not([hidden]) #password', { timeout: 8000 }); await q.fill('#password', pw); await q.click('#login-form button[type=submit]'); await q.waitForSelector('#shell:not([hidden])', { timeout: 8000 }); await idle(q); };
    const go = () => q.evaluate(() => openAssistant('thread'));
    await q.goto(`${origin}/fred/#chat`); await enter(/New app password: (\S+)/.exec(out)[1]);
    await go(); await q.waitForURL(u => new URL(u).pathname === '/thread/', { timeout: 8000 });
    check('one sign-in: an assistant whose password was renewed does not open the other', await q.waitForSelector('#login:not([hidden])', { timeout: 8000 }).then(() => true, () => false));
    await enter('pw');
    check('one sign-in: … which asks once its own password was given', asked.length === 1 && asked[0].includes('Fred'), JSON.stringify(asked));
    await q.evaluate(() => document.querySelector('#logout').click()); await q.waitForSelector('#login:not([hidden])', { timeout: 8000 });
    await q.goto(`${origin}/fred/#chat`); await q.waitForSelector('#shell:not([hidden])', { timeout: 8000 }); await idle(q);
    await go(); await q.waitForURL(u => new URL(u).pathname === '/thread/', { timeout: 8000 });
    check('one sign-in: … and once accepted, opens as before', await q.waitForSelector('#shell:not([hidden])', { timeout: 8000 }).then(() => true, () => false) && asked.length === 1);
    await c2.close();
  } finally { await ctx.close(); proxy.close(); for (const x of procs) x.kill(); }
};
