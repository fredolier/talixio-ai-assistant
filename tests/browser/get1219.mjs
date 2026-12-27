// 1.219.0: where to get Talia (Fred could not find it): on Talia's screen, the Android app (a QR code on a computer)
// and talia-pc.exe with the command that connects it, or why either is missing.
import { spawn } from 'node:child_process';
import { mkdtempSync, readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { idle, track } from './flows.mjs';
import { cleared } from './server.mjs';

export default async ({ browser, base, check, root }) => {
  const open = async (opts, app, pc) => {
    const ctx = await browser.newContext({ locale: 'fr-FR', ...opts });
    await ctx.addInitScript(track);
    const p = await ctx.newPage();
    await p.route('**/api/talia/app', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify(app) }));
    await p.route('**/api/talia/pc', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify(pc) }));
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    await p.evaluate(() => { location.hash = '#talia'; }); await idle(p);
    await p.waitForSelector('#talia-get:not([hidden])', { timeout: 10000 });
    return [ctx, p];
  };
  let [ctx, p] = await open({ viewport: { width: 1280, height: 900 } }, { available: true, version: '1.219.0', size: 9e6 }, { available: true, version: '1.219.0', size: 3.3e7 });
  try {
    const a = await p.getAttribute('#talia-get-android a', 'href'), pcl = await p.getAttribute('#talia-get-pc a', 'href');
    check('get 1.219: on a computer, the Android app\'s link and a QR code to open the page on the phone', a === 'api/talia/app.apk' && await p.isVisible('#talia-get-qr svg'));
    check('get 1.219: talia-pc.exe offered with its version', pcl === 'api/talia/pc.exe' && /talia-pc\.exe \(version 1\.219\.0\)/.test(await p.textContent('#talia-get-pc')), await p.textContent('#talia-get-pc'));
    const resp = p.waitForResponse(r => r.url().endsWith('/api/devices/pair') && r.request().method() === 'POST');
    await p.click('#talia-pc-connect');
    const { token } = await (await resp).json();
    await p.waitForSelector('#talia-pc-pair:not([hidden])');
    check('get 1.219: « Connect by hand » shows the command to run once', await p.textContent('#talia-pc-cmd') === `./talia-pc.exe pair ${base} ${token}`, await p.textContent('#talia-pc-cmd'));
  } finally { await ctx.close(); }
  [ctx, p] = await open({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, userAgent: 'Mozilla/5.0 (Linux; Android 15; SM-S938B) AppleWebKit/537.36 Chrome/131.0 Mobile Safari/537.36' },
    { available: false, why: 'Pas encore récupéré : il est cherché toutes les 15 minutes.' }, { available: false, why: 'Ce serveur ne récupère pas les versions de Talia.' });
  try {
    const t = await p.textContent('#talia-get');
    check('get 1.219: missing, each says why, in French', /Pas encore sur ce serveur\. Pas encore récupéré/.test(t) && /ne récupère pas/.test(t) && !await p.isVisible('#talia-get-qr'), t);
  } finally { await ctx.close(); }

  // 1.258.0: from My account to the file received: a Docker server holds nothing yet, the first press makes it fetch the app
  const offers = { app: { available: false, can: true }, pc: { available: false, can: true } };
  [ctx, p] = await open({ viewport: { width: 412, height: 915 }, isMobile: true, hasTouch: true, acceptDownloads: true, userAgent: 'Mozilla/5.0 (Linux; Android 15; SM-S938B) AppleWebKit/537.36 Chrome/131.0 Mobile Safari/537.36' }, offers.app, offers.pc);
  try {
    let fail = true;
    await p.route('**/api/talia/app', async r => {
      if (r.request().method() !== 'POST') return r.fulfill({ json: offers.app });
      if (fail) return r.fulfill({ status: 502, json: { error: 'HTTP 404' } });
      offers.app = { available: true, version: '1.258.0', size: 15e6 }; return r.fulfill({ json: offers.app });
    });
    await p.route('**/api/talia/app.apk', r => r.fulfill({ body: 'an apk', headers: { 'content-type': 'application/vnd.android.package-archive', 'content-disposition': 'attachment; filename="talia-1.258.0.apk"' } }));
    await p.click('#talia-get-later'); // the block goes into Talia's settings: the link must still lead to it
    await p.evaluate(() => { location.hash = '#account'; }); await p.waitForSelector('#acct-talia a'); await idle(p);
    check('get 1.258: My account offers Talia, in French', /Télécharger Talia/.test(await p.textContent('#acct-talia')), await p.textContent('#acct-talia'));
    await p.click('#acct-talia a'); await p.waitForSelector('#talia-get-android button', { state: 'visible', timeout: 5000 });
    const inView = () => p.evaluate(() => { const r = document.querySelector('#talia-get-android button').getBoundingClientRect(); return r.top >= 0 && r.bottom <= innerHeight; });
    check('get 1.258: its line leads straight to the button, though « Later » put it away', await p.isVisible('#talia-sheet') && await inView());
    if (process.env.GET_SHOTS) await p.screenshot({ path: `${process.env.GET_SHOTS}/telecharger.png` });
    await p.click('#talia-get-android button'); await p.waitForFunction(() => /404/.test(document.querySelector('#talia-get-android [role=status]').textContent));
    check('get 1.258: a failure is said, and the button can be pressed again', await p.isEnabled('#talia-get-android button'));
    fail = false;
    const got = p.waitForEvent('download', { timeout: 10000 });
    await p.click('#talia-get-android button');
    const file = await got;
    check('get 1.258: one press, and the file arrives', file.url().endsWith('/api/talia/app.apk') && /\.apk$/.test(file.suggestedFilename()), `${file.url()} ${file.suggestedFilename()}`);
    const steps = await p.textContent('.talia-get-steps');
    check('get 1.258: the steps on the phone, in French, with the address to give', /Samsung/.test(steps) && /autorisez/.test(steps) && steps.includes(base) && !await p.isVisible('#talia-get-qr'), steps);
    if (process.env.GET_SHOTS) await p.screenshot({ path: `${process.env.GET_SHOTS}/etapes.png` });
    await p.click('#talia-sheet-close'); await p.evaluate(() => { location.hash = '#account'; }); await idle(p);
    if (process.env.GET_SHOTS) { await p.locator('#acct-talia').scrollIntoViewIfNeeded(); await p.screenshot({ path: `${process.env.GET_SHOTS}/mon-compte.png` }); }
    await p.click('#acct-talia a'); await p.waitForSelector('#talia-sheet:not([hidden])', { timeout: 5000 });
    check('get 1.258: the same link opens it a second time', await inView().catch(() => true));
    await p.click('#talia-sheet-close'); await p.evaluate(() => { location.hash = '#settings'; }); await p.waitForSelector('#set-home a[data-entry="#talia/get"]'); await idle(p);
    if (process.env.GET_SHOTS) await p.screenshot({ path: `${process.env.GET_SHOTS}/reglages.png` });
    await p.click('#set-home a[data-entry="#talia/get"]'); await p.waitForSelector('#talia-sheet:not([hidden])', { timeout: 5000 });
    check('get 1.258: the settings\' front page leads there too', await p.isVisible('#talia-get-android a'));
    await p.evaluate(() => { location.hash = '#settings'; }); await p.waitForSelector('#set-home a[data-entry="#talia/get"]', { state: 'visible' }); await idle(p);
    check('get 1.258: Talia out of sight for a profession, her download is too', await p.evaluate(() => { state.status.trade = { ...state.status.trade, views: ['talia'] }; setHome(); return !document.querySelector('#set-home a[data-entry="#talia/get"]'); }));
  } finally { await ctx.close(); }

  // 1.265.0: the QR code's white border is 4 squares wide, the standard's: thinner, a camera misses it on a dark page
  const boxes = { available: true, version: '1.265.0', size: 9e6 };
  [ctx, p] = await open({ viewport: { width: 1280, height: 900 }, colorScheme: 'dark' }, boxes, boxes);
  try {
    await p.waitForSelector('#talia-get-qr svg');
    const q = await p.evaluate(() => { const s = document.querySelector('#talia-get-qr svg'), d = s.querySelector('path:last-of-type').getAttribute('d'); return { first: +d.match(/^M(\d+)/)[1], width: s.getBoundingClientRect().width }; });
    check('get 1.265: the QR code has its border of 4 squares, and is large enough', q.first === 16 && q.width >= 200, JSON.stringify(q));
    check('get 1.265: no way to change an address outside the Android app', await p.locator('.talia-address:not([hidden])').count() === 0);
  } finally { await ctx.close(); }

  // Talixio installed and open, then opened by the QR code: the browser only gives the address (launchQueue)
  ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 412, height: 915 } }); await ctx.addInitScript(track);
  await ctx.addInitScript(() => {
    window.changed = 0; window.TaliaNative = { changeAddress: () => { window.changed++; } };
    Object.defineProperty(window, 'launchQueue', { value: { setConsumer: f => { window.launch = u => f({ targetURL: u }); f({ targetURL: location.href }); } } });
  });
  p = await ctx.newPage();
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden])');
    await p.click('#login .talia-address');
    check('get 1.265: in the Android app, the sign-in page lets the address be changed, in French', await p.evaluate(() => window.changed) === 1 && /Changer l’adresse/.test(await p.textContent('#login .talia-address')));
    await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); await p.waitForSelector('#shell:not([hidden])'); await idle(p);
    await p.evaluate(() => { window.here = 1; location.hash = '#board'; }); await idle(p);
    await p.evaluate(b => window.launch(b + '/?source=app#chat'), base); await idle(p);
    check('get 1.265: the app\'s icon leaves the person where they were', await p.evaluate(() => location.hash) === '#board');
    await p.evaluate(b => window.launch(b + '/#talia/get'), base); await p.waitForSelector('#view-talia:not([hidden])', { timeout: 5000 });
    check('get 1.265: a link scanned while the app is open goes where it leads, without reloading', await p.evaluate(() => window.here) === 1 && await p.evaluate(() => location.hash) === '#talia');
    await p.evaluate(b => window.launch(b + '/?source=shortcut#library'), base); await p.waitForSelector('#view-library:not([hidden])', { timeout: 5000 });
    check('get 1.265: and so does a shortcut', await p.evaluate(() => location.search + location.hash) === '#library');
    await p.evaluate(() => window.launch('https://elsewhere.example/#board')); await idle(p);
    check('get 1.265: another site\'s address is ignored', await p.evaluate(() => window.here) === 1 && await p.evaluate(() => location.hash) === '#library');
    // the way out when signed in: the pairing link opens the page anew
    await Promise.all([p.waitForEvent('load'), p.evaluate(b => window.launch(b + '/#pair=' + 'x'.repeat(30)), base)]);
    await p.waitForSelector('#shell:not([hidden])'); // not idle(): a reload can leave the page's earlier scripts counted as loading
    check('get 1.265: the code of another device opens the page anew, and leaves the address', await p.evaluate(() => window.here) === undefined && !/pair=/.test(p.url()), p.url());
  } finally { await ctx.close(); }
  // 1.266.0: Talia's own app on this same phone, which cannot scan its own screen: a link that only this app can receive
  [ctx, p] = await open({ viewport: { width: 390, height: 844 }, userAgent: 'Mozilla/5.0 (Linux; Android 16; SM-S938B) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Mobile Safari/537.36' }, { available: true, version: '1.266.0', size: 9e6 }, { available: false });
  try {
    await p.evaluate(() => addEventListener('click', e => { const l = e.target.closest('a[href^=intent]'); if (l) { window.went = l.href; e.preventDefault(); } }, true));
    const resp = p.waitForResponse(r => r.url().endsWith('/api/devices/pair') && r.request().method() === 'POST');
    await p.click('#talia-get-android [data-pair]');
    const { token } = await (await resp).json();
    const went = await (await p.waitForFunction(() => window.went, null, { timeout: 5000 })).jsonValue();
    check('get 1.266: « Connect Talia on this phone » hands the address and the code to Talia\'s app only', went.includes('scheme=talia;package=com.talixio.talia;') && went.includes('S.address=' + encodeURIComponent(base)) && went.includes('S.code=' + token), went);
  } finally { await ctx.close(); }

  // 1.309.0: talia-pc started without a connection: the page it opens asks, and the code goes back to it by itself
  const home = mkdtempSync(join(tmpdir(), 'talixio-pc-'));
  const pc = spawn('python3', ['-I', '-u', join(root, 'desktop/talia_pc.py'), 'pair', base], { env: { PATH: process.env.PATH, HOME: home, APPDATA: home, LANG: 'fr_FR.UTF-8', BROWSER: 'true' } });
  let said = ''; pc.stdout.on('data', d => { said += d; }); pc.stderr.on('data', d => { said += d; });
  const heard = async re => { for (let i = 0; i < 200 && !re.test(said); i++) await new Promise(r => setTimeout(r, 50)); return said.match(re); };
  ctx = await browser.newContext({ locale: 'fr-FR' }); await ctx.addInitScript(track); p = await ctx.newPage();
  try {
    const link = (await heard(/http\S+#talia\/pc\/\S+/))?.[0], back = new URL(link).hash.split('/');
    check('get 1.309: talia-pc says in French what to do, and gives the page to open', /Votre navigateur s'ouvre/.test(said), said);
    const wrong = await fetch(`http://127.0.0.1:${back[2]}/connect?state=${'x'.repeat(32)}&code=abc`);
    check('get 1.309: an answer without the state it gave is refused, and it keeps waiting', wrong.status === 404 && pc.exitCode === null);
    let asked = '', yes = false; p.on('dialog', d => { asked = d.message(); return yes ? d.accept() : d.dismiss(); });
    await p.goto(link); await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]');
    await p.waitForFunction(() => location.hash === '#talia'); await idle(p);
    check('get 1.309: after the sign-in the page asks, in French; refused, nothing is given', /Connecter Talia sur ce PC/.test(asked) && !/connecté à/.test(said) && p.url().startsWith(base), asked);
    if (process.env.GET_SHOTS) await p.screenshot({ path: `${process.env.GET_SHOTS}/pc.png`, fullPage: true });
    yes = true; await p.goto('about:blank'); await p.goto(link); await p.waitForURL('http://127.0.0.1:*/connect?*', { timeout: 10000 });
    check('get 1.309: accepted, the PC is connected and the page says so', /Ce PC est connecté/.test(await p.textContent('h1')) && !!await heard(/Ce PC est connecté à/), said);
    const cfg = JSON.parse(readFileSync(join(home, 'Talia/config.json'), 'utf8'));
    check('get 1.309: it keeps the address, and never shows the code', cfg.server === base && !said.includes(new URL(p.url()).searchParams.get('code')));
  } finally { await ctx.close(); await cleared([pc], home); }
};
