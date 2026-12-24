// 1.256.0: « My account »: the person's assistants, how they sign in, their devices, the AI left, language and theme on one page,
// from the account menu on a computer and from More on a phone. Each line leads to the one place where it is changed.
import { mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { idle, track } from './flows.mjs';
import { answers, freePort, startWeb } from './server.mjs';

export default async ({ browser, root, check }) => {
  // a server of its own: signing out the other devices would sign out the other suites' page
  const shots = process.env.ACCOUNT_SHOTS, dir = mkdtempSync(join(tmpdir(), 'talixio-account-')), port = await freePort(), base = `http://127.0.0.1:${port}`;
  const web = startWeb(root, port, dir, { ...process.env, TALIXIO_DATA_DIR: dir, TALIXIO_PROVIDER: 'echo', TALIXIO_WEB_PASSWORD: 'pw', TALIXIO_NOTIFY: 'none' }); await answers(port);
  const make = async opts => { const c = await browser.newContext({ locale: 'fr-FR', deviceScaleFactor: shots ? 2 : 1, ...opts }); await c.addInitScript(track); return c; };
  const ctx = await make({ viewport: { width: 1280, height: 900 } }), other = await make({ viewport: { width: 800, height: 600 } });
  const signIn = async p => {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden])', { timeout: 10000 });
    await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]');
    await p.waitForSelector('#shell:not([hidden])'); await p.waitForFunction(() => state.status && state.spaces?.length); await idle(p);
  };
  const p = await ctx.newPage(), q = await other.newPage(), errors = []; p.on('pageerror', e => errors.push(e.message)); p.on('dialog', d => d.accept());
  const snap = async n => { if (shots) await p.screenshot({ path: `${shots}/${n}.png` }); };
  const text = s => p.evaluate(s => document.querySelector(s).textContent.trim(), s);
  const open = async () => { await p.evaluate(() => { location.hash = '#chat'; }); await p.evaluate(() => { location.hash = '#account'; }); await p.waitForSelector('#acct-signin .acct-row'); await p.waitForSelector('#acct-ai .ai-gauge'); await idle(p); };
  let linked = false, gauge = null, security = null, opened = null, broken = false;
  await p.route('**/api/status', async r => {
    const x = await r.fetch(), j = await x.json();
    if (x.ok() && linked) Object.assign(j, { assistant: { id: 'mia-work', name: 'Mia Durand' }, assistants: [{ id: 'mia-home', name: shots ? 'Privé' : '<b>Privé</b>', url: `${base}/other/` }], colleagues: true });
    await r.fulfill({ response: x, json: j });
  });
  await p.route('**/api/assistants/go', async r => { opened = r.request().postDataJSON().to; await r.fulfill({ status: 400, json: { error: 'stopped by the test' } }); });
  await p.route('**/api/gauge', async r => (broken ? r.fulfill({ status: 500, json: { error: 'no figures' } }) : gauge ? r.fulfill({ json: gauge }) : r.continue()));
  await p.route('**/api/devices', async r => (broken ? r.fulfill({ status: 500, json: { error: 'no list' } }) : r.continue()));
  await p.route('**/api/security', async r => (security ? r.fulfill({ json: security }) : r.continue()));
  try {
    await signIn(p); await signIn(q);
    await p.click('#account-btn'); check('account 1.256: first in the account menu', await text('#account-menu .space-item') === 'Mon compte');
    await p.click('#account-menu [data-go=account]'); await p.waitForSelector('#acct-signin .acct-row'); await p.waitForSelector('#acct-devices .device'); await idle(p);
    check('account 1.256: one assistant alone has no list of assistants, nor a word on an administrator', !await p.isVisible('#acct-assistants-sec') && !await p.isVisible('#acct-note'));
    check('account 1.256: a password alone is said to be little', /Votre mot de passe suffit/.test(await text('#acct-signin')));
    const english = await p.evaluate(() => [...document.querySelectorAll('#view-account :is(h2,h3,h4,b,small,label,option,button,a.btn,p)')].map(e => e.textContent.trim()).filter(x => /\b(the|your|you|Sign|My|used|this)\b/i.test(x)));
    check('account 1.256: all of it in French', english.length === 0, JSON.stringify(english));

    const count = () => p.evaluate(() => document.querySelectorAll('#acct-devices .device').length), before = await count();
    check('account 1.256: the devices, this one named and without a button', before >= 2 && await p.evaluate(() => { const c = document.querySelector('#acct-devices .device.current'); return /cet appareil/.test(c.textContent) && !c.querySelector('button'); }));
    await p.click('#view-account [data-devices-others]'); await p.waitForFunction(() => document.querySelectorAll('#acct-devices .device').length === 1);
    await q.reload(); await q.waitForSelector('#login:not([hidden])', { timeout: 10000 });
    check('account 1.256: the others signed out from here are asked to sign in again', await q.isVisible('#password') && !await p.isVisible('#view-account [data-devices-others]'));

    for (const [card, field] of [['passkeys-card', '#passkey-add, #passkey-state'], ['mailstep-card', '#mailstep-card h4'], ['totp-card', '#totp-setup'], ['pw-card', '#pw-current'], ['devices-card', '#pair-start']]) {
      await open(); await p.click(`#view-account [data-card=${card}]`); await p.waitForSelector('#view-settings:not([hidden])'); await idle(p);
      const seen = await p.evaluate(([card, f]) => { const vis = e => e && e.getClientRects().length > 0; return vis(document.getElementById(card)) && [...document.querySelectorAll(f)].some(vis) && [...document.querySelectorAll('.set-sec[data-sec=security] .set-card')].filter(vis).length === 1; }, [card, field]);
      check(`account 1.256: its line opens ${card}, and that one only`, seen);
    }

    linked = true; await p.evaluate(() => refreshStatus());
    gauge = { kind: 'included', used: 0.52, state: 'ok', period: 'month', resets: 1798758000, ends: null, questions: 140 };
    security = { totp: false, mail: { on: true, email: 'mia@firm.example', suggested: '', locked: true, can_send: true } };
    await open(); await snap('ordinateur');
    check('account 1.256: the assistants, this one first, a name never read as HTML', await p.evaluate(n => { const r = [...document.querySelectorAll('#acct-assistants .acct-row')]; return r.length === 2 && /Mia Durand.*Vous êtes ici/.test(r[0].textContent) && r[1].querySelector('.acct-t').textContent === n; }, shots ? 'Privé' : '<b>Privé</b>'));
    await p.click('#acct-assistants [data-to]'); await idle(p); check('account 1.256: another one opens through its ticket', opened === 'mia-home' && /#account/.test(p.url()));
    check('account 1.256: the code by email is on, its address is under the name, and the warning is gone', /Code par mail.*activé/.test(await text('#acct-signin')) && await text('#acct-mail') === 'mia@firm.example' && !await p.$('.acct-tip'));
    check('account 1.256: the AI left this month, in questions', /52 %/.test(await text('#acct-ai')) && /140 questions/.test(await text('#acct-ai')) && await p.evaluate(() => document.querySelectorAll('#acct-gauge-h').length === 1));
    check('account 1.256: a manager finds their people, everyone reads who sees what', await p.evaluate(() => !!document.querySelector('#acct-links a[href="#colleagues"]')) && /Aucun de ses écrans/.test(await text('#acct-note')));
    broken = true; await p.evaluate(() => loadAccount()); await p.waitForFunction(() => document.querySelectorAll('#view-account .acct-err').length === 2);
    check('account 1.256: a part that cannot be read says so, the others stay', /Lecture impossible : no list/.test(await text('#view-account .acct-err')) && await p.isVisible('#acct-signin .acct-row') && !await p.isVisible('#acct-ai') && !await p.isVisible('#acct-devices'));
    broken = false; await p.evaluate(() => loadAccount()); await idle(p);
    check('account 1.256: read again, it comes back where it was', !await p.$('#view-account .acct-err') && await p.isVisible('#acct-devices .device') && await p.isVisible('#acct-ai .ai-gauge'));

    await p.selectOption('#acct-theme', 'dark'); check('account 1.256: the theme changes at once', await p.evaluate(() => themePref().mode === 'dark'));
    await p.setViewportSize({ width: 390, height: 844 }); await p.click('#more-btn'); await p.click('#more-sheet a[href="#account"]'); await idle(p); await open(); await snap('telephone-sombre');
    const fit = await p.evaluate(() => { const v = document.querySelector('#view-account'); return [v.scrollWidth - v.clientWidth, Math.min(...[...v.querySelectorAll('.acct-row')].map(r => r.getBoundingClientRect().height))]; });
    check('account 1.256: on a phone, from More, nothing overflows and each line is tall enough to touch', fit[0] <= 0 && fit[1] >= 44, fit.join(' '));
    if (shots) { await p.evaluate(() => { const v = document.querySelector('#view-account'); v.scrollTop = v.scrollHeight; }); await snap('telephone-bas'); }
    await Promise.all([p.waitForNavigation(), p.selectOption('#acct-lang', 'en')]); await p.waitForSelector('#shell:not([hidden])'); await p.waitForSelector('#acct-signin .acct-row');
    check('account 1.256: the language changes from a phone, on the same page', await text('#view-account h2') === 'My account');
    await p.click('#acct-logout'); await p.waitForSelector('#login:not([hidden])', { timeout: 10000 }); check('account 1.256: and the way out', await p.isVisible('#password'));
    check('account 1.256: no error in the page', errors.length === 0, errors.join(' | '));
  } finally { await ctx.close(); await other.close(); web.kill(); rmSync(dir, { recursive: true, force: true }); }
};
