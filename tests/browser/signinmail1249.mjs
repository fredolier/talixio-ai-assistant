// 1.249.0: the code by email, end to end: turned on in Settings with the code received, asked of a browser nobody knows (the
// digits alone are enough, no button), not asked again of one that gave it, in French, on a phone too.
import { spawn } from 'node:child_process';
import { mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import net from 'node:net';
import { idle, track } from './flows.mjs';
import { startWeb } from './server.mjs';

const freePort = () => new Promise(r => { const s = net.createServer().listen(0, () => { const p = s.address().port; s.close(() => r(p)); }); });
const answers = async port => { for (let i = 0; i < 200; i++) { if (await new Promise(r => { const c = net.connect(port, '127.0.0.1', () => { c.destroy(); r(true); }); c.on('error', () => r(false)); })) return; await new Promise(r => setTimeout(r, 50)); } };

export default async ({ browser, root, check }) => {
  const shots = process.env.SIGNIN_SHOTS, dir = mkdtempSync(join(tmpdir(), 'talixio-signin-')), log = join(dir, 'smtp.log');
  const smtp = await freePort(), port = await freePort(), base = `http://127.0.0.1:${port}`;
  const mail = spawn('php', [join(root, 'tests/fakes/smtp.php'), String(smtp), log, '50'], { stdio: 'ignore' }); await answers(smtp);
  const web = startWeb(root, port, dir, { ...process.env, TALIXIO_DATA_DIR: dir, TALIXIO_PROVIDER: 'echo', TALIXIO_WEB_PASSWORD: 'pw', TALIXIO_NOTIFY: 'none', TALIXIO_THEME: 'cabinet', TALIXIO_THEME_ORG: 'Cabinet Exemple',
    TALIXIO_SMTP_HOST: '127.0.0.1', TALIXIO_SMTP_PORT: String(smtp), TALIXIO_SMTP_SECURITY: 'none', TALIXIO_EMAIL_FROM: 'assistant@firm.example', TALIXIO_EMAIL_TO: 'mia@firm.example' }); await answers(port);
  const codes = () => { try { return [...readFileSync(log, 'utf8').matchAll(/^Subject: (.*)$/gm)].map(m => (m[1].match(/\d{6}/) || [''])[0]); } catch { return []; } };
  const received = async n => { for (let i = 0; i < 100 && codes().length < n; i++) await new Promise(r => setTimeout(r, 50)); return codes()[n - 1] || ''; };
  const contexts = [], errors = [];
  const open = async size => {
    const ctx = await browser.newContext({ locale: 'fr-FR', viewport: size, deviceScaleFactor: shots ? 2 : 1 }); contexts.push(ctx); await ctx.addInitScript(track);
    const p = await ctx.newPage(); p.on('pageerror', e => errors.push(e.message)); await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden])', { timeout: 10000 }); return p;
  };
  const snap = async (p, n) => { if (shots) await p.screenshot({ path: `${shots}/${n}.png` }); };
  const enter = async p => { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); };
  const inside = p => p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }).then(() => idle(p));
  const text = (p, s) => p.evaluate(s => document.querySelector(s).textContent.trim(), s);
  try {
    const pc = await open({ width: 1280, height: 860 }); await enter(pc); await inside(pc);
    await pc.evaluate(() => { location.hash = '#settings/security'; }); await idle(pc);
    await pc.click('.set-sec[data-sec="security"] .set-tabs .tab >> text=/^(Code by email|Code par mail)/'); await pc.waitForSelector('#mailstep-setup:not([hidden])'); await idle(pc);
    check('signin mail 1.249: off, the address suggested is the one on file', await pc.inputValue('#mailstep-email') === 'mia@firm.example' && /désactivé/i.test(await text(pc, '#mailstep-badge')), await text(pc, '#mailstep-badge'));
    await pc.locator('#mailstep-card').scrollIntoViewIfNeeded(); await snap(pc, 'reglages');
    await pc.click('#mailstep-setup button[type=submit]'); await pc.waitForSelector('#mailstep-enable:not([hidden])');
    check('signin mail 1.249: the page says where the code went', /mia@firm\.example/.test(await text(pc, '#mailstep-sent')) && !/was sent/.test(await text(pc, '#mailstep-sent')));
    await pc.fill('#mailstep-code', await received(1)); await pc.fill('#mailstep-pw', 'pw'); await pc.click('#mailstep-enable button[type=submit]'); await pc.waitForSelector('#mailstep-disable:not([hidden])'); await idle(pc);
    check('signin mail 1.249: on, and this device stays in', !await pc.isVisible('#login') && /mia@firm\.example/.test(await text(pc, '#mailstep-to')));
    const english = await pc.evaluate(() => [...document.querySelectorAll('#mailstep-card *')].filter(e => !e.children.length).map(e => e.textContent.trim()).filter(x => /\b(the|your|code sent|Turn|Send|address)\b/i.test(x)));
    check('signin mail 1.249: the card is in French', english.length === 0, JSON.stringify(english));
    await pc.evaluate(() => post('api/logout')); await pc.reload(); await pc.waitForSelector('#login:not([hidden])'); await enter(pc); await inside(pc);
    check('signin mail 1.249: this browser is not asked for a code when it comes back', codes().length === 1);

    const ph = await open({ width: 412, height: 891 }); await enter(ph); await ph.waitForSelector('#mail-code:not([hidden])');
    check('signin mail 1.249: a new browser: the password steps aside for the code, the address half hidden', !await ph.isVisible('#password') && await text(ph, 'label[for=login-code]') === 'Code envoyé à m•••@firm.example' && await text(ph, '#login-error') === '' && await ph.evaluate(() => document.activeElement.id) === 'login-code', await text(ph, 'label[for=login-code]'));
    check('signin mail 1.249: … it says for how long it will not be asked again', /30 jours/.test(await text(ph, '#login-remember-text')) && await ph.isChecked('#login-remember')); await snap(ph, 'code-telephone');
    const c = await received(2);
    await ph.fill('#login-code', c === '000000' ? '111111' : '000000'); await ph.waitForFunction(() => document.querySelector('#login-error').textContent);
    check('signin mail 1.249: a wrong code is said in French, and typed again', !/Wrong/.test(await text(ph, '#login-error')) && await ph.inputValue('#login-code') === '' && await ph.isVisible('#mail-code'), await text(ph, '#login-error'));
    await ph.click('#mail-code-back'); check('signin mail 1.249: back to the password', await ph.isVisible('#password') && !await ph.isVisible('#login-code') && await text(ph, 'label[for=login-code]') !== '');
    await enter(ph); await ph.waitForSelector('#mail-code:not([hidden])'); check('signin mail 1.249: … the code already sent still serves', codes().length === 2);
    await ph.click('#mail-code-again'); await ph.waitForFunction(() => document.querySelector('#login-error').textContent); check('signin mail 1.249: another one is not sent twice in a row', await ph.isDisabled('#mail-code-again') && codes().length === 2);
    await ph.fill('#login-code', c); await inside(ph); check('signin mail 1.249: the six digits are enough, no button to press', true);

    const other = await open({ width: 1280, height: 860 }); await enter(other); await other.waitForSelector('#mail-code:not([hidden])'); await snap(other, 'code-ordinateur');
    const over = await ph.evaluate(() => document.documentElement.scrollWidth - innerWidth); check('signin mail 1.249: 412 px: nothing wider than the page', over <= 0, String(over));
    check('signin mail 1.249: no error in the page', errors.length === 0, errors.join(' | '));
  } finally { for (const x of contexts) await x.close(); web.kill(); mail.kill(); rmSync(dir, { recursive: true, force: true }); }
};
