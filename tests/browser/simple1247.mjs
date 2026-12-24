// 1.247.0: the simple display of a profession (nothing technical left in sight, all back with « Show technical details »), the
// first steps on Today, the mailbox in three questions, and the look of one customer (theme, colour, logo).
import { idle, track } from './flows.mjs';

const TECH = /\b(MCP|IMAP|SMTP|OAuth|JSON|WebDAV|ntfy|webhook|tokens?|cron|SOUL\.md|sudo|install\.sh|gpt-|claude-|Mistral-Small)\b/i;
const LOGO = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><rect width="24" height="24" fill="#7a1f2b"/><text x="12" y="17" font-size="13" text-anchor="middle" fill="#fff">MD</text></svg>';

export default async ({ browser, base, check }) => {
  const SHOTS = process.env.SIMPLE_SHOTS;
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 1440, height: 900 }, deviceScaleFactor: SHOTS ? 2 : 1 });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = []; p.on('pageerror', e => errors.push(e.message));
  const snap = async n => { if (SHOTS) { await p.waitForTimeout(400); await p.screenshot({ path: `${SHOTS}/${n}.png` }); } };
  const ready = async () => { await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await p.waitForFunction(() => state.status && state.spaces?.length); await idle(p); };
  const go = async h => { await p.evaluate(h => { location.hash = h; }, h); await idle(p); };
  const reloaded = async act => { await p.evaluate(() => { window.__old = 1; }); await act(); await p.waitForFunction(() => !window.__old, null, { timeout: 10000 }); await ready(); };
  const text = () => p.evaluate(() => [...document.querySelectorAll('.view')].find(v => !v.hidden)?.innerText || '');
  const tabs = sec => p.evaluate(sec => [...document.querySelectorAll(`.set-sec[data-sec=${sec}] .set-tabs .tab`)].filter(t => t.getClientRects().length).map(t => t.textContent.trim()), sec);
  const tab = (sec, re) => p.evaluate(([sec, re]) => { [...document.querySelectorAll(`.set-sec[data-sec=${sec}] .set-tabs .tab`)].find(b => new RegExp(re).test(b.textContent)).click(); }, [sec, re]);
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await ready();
    check('simple 1.247: not without a profession', await p.evaluate(() => !document.documentElement.classList.contains('simple') && !document.documentElement.dataset.skin));
    await reloaded(() => p.evaluate(async () => { await post('api/trade', { trade: 'lawyer', off: null }); location.reload(); }));
    check('simple 1.247: a lawyer has it, with the theme of a law firm', await p.evaluate(() => document.documentElement.classList.contains('simple') && document.documentElement.dataset.skin === 'cabinet'));

    // every page and every tab of the settings
    const found = [];
    for (const h of ['chat', 'home', 'inbox', 'tasks', 'jobs', 'library', 'people', 'mail', 'memory/mind', 'privacy', 'activity']) { await go('#' + h); const m = (await text()).match(TECH); if (m) found.push(`${h}: ${m[0]}`); }
    for (const s of ['essentials', 'model', 'channels', 'accounts']) {
      await go('#settings/' + s); await p.waitForFunction(() => document.querySelector('#view-settings .group-card'));
      const n = (await tabs(s)).length || 1;
      for (let i = 0; i < n; i++) {
        await p.evaluate(([s, i]) => { [...document.querySelectorAll(`.set-sec[data-sec=${s}] .set-tabs .tab`)].filter(t => t.getClientRects().length)[i]?.click(); }, [s, i]); await idle(p);
        const m = (await text()).match(TECH); if (m) found.push(`settings/${s} ${i}: ${m[0]}`);
      }
    }
    check('simple 1.247: no technical word on any page nor in any setting', found.length === 0, found.join(' | '));
    check('simple 1.247: the settings menu keeps four entries, without models nor system', await p.evaluate(() => { const x = [...document.querySelectorAll('.asst-nav a')].filter(a => a.getClientRects().length).map(a => a.hash); return x.includes('#settings/accounts') && !x.includes('#settings/system'); }));
    await go('#settings/system'); check('simple 1.247: an address out of sight still opens', await p.isVisible('.set-sec[data-sec=system]'));

    // the first steps
    await go('#home'); await p.waitForSelector('#home-start:not([hidden])');
    check('simple 1.247: Today starts with the first steps', await p.evaluate(() => document.querySelectorAll('#home-start a').length >= 3), await p.textContent('#home-start')); await snap('aujourdhui');
    await p.click('#home-start a[href="#new-space"]'); await p.waitForSelector('#space-dialog[open]'); await idle(p); check('simple 1.247: « Open your first matter » opens the dialog, without its technical fields', await p.isVisible('#space-dialog') && !await p.isVisible('#sp-tier') && !await p.isVisible('#sp-code')); await snap('nouvelle-affaire');
    await p.click('#sp-cancel');
    await p.click('#home-start button'); await go('#chat'); await go('#home'); check('simple 1.247: hidden once, they stay hidden', !await p.isVisible('#home-start')); await go('#chat'); await snap('accueil');

    // the mailbox
    await go('#settings/accounts'); await tab('accounts', 'boîte mail'); await p.waitForSelector('#mail-service');
    const shown = () => p.evaluate(() => [...document.querySelectorAll('.group-card[data-id=mailbox] .field')].filter(f => f.getClientRects().length).map(f => (f.dataset.key || 'service').replace('TALIXIO_MAILBOX_', '')).join());
    check('simple 1.247: no service chosen, one question', await shown() === 'service', await shown());
    await p.selectOption('#mail-service', 'ovh');
    check('simple 1.247: a known service: its servers are filled in, out of sight', await p.evaluate(() => document.querySelector('#set-TALIXIO_MAILBOX_IMAP_HOST').value === 'ssl0.ovh.net' && document.querySelector('#set-TALIXIO_MAILBOX_SMTP_PORT').value === '465') && /USER,PASSWORD/.test(await shown()) && !/HOST/.test(await shown()), await shown()); await snap('boite-mail');
    await p.selectOption('#mail-service', 'microsoft'); check('simple 1.247: Microsoft: no password', !/PASSWORD/.test(await shown()), await shown());
    await p.selectOption('#mail-service', 'other'); check('simple 1.247: another service: the servers are asked', /IMAP_HOST/.test(await shown()) && /SMTP_HOST/.test(await shown()), await shown());
    await p.selectOption('#mail-service', 'ovh'); await p.fill('#set-TALIXIO_MAILBOX_USER', 'cabinet@example.com'); await p.click('#set-save-btn'); await idle(p);
    await p.waitForFunction(() => document.querySelector('#mail-service')?.value === 'ovh');
    check('simple 1.247: saved, the service is found again', await p.evaluate(async () => { const s = (await api('api/settings')).groups.find(g => g.id === 'mailbox').fields; return s.find(f => f.key === 'TALIXIO_MAILBOX_IMAP_HOST').value === 'ssl0.ovh.net'; }));

    // the look
    await go('#settings/essentials'); await tab('essentials', 'Vos couleurs'); await p.waitForSelector('#look-form');
    await p.check('#look-own'); await p.fill('#look-color', '#7a1f2b');
    await p.setInputFiles('#look-logo', { name: 'big.png', mimeType: 'image/png', buffer: Buffer.alloc(70000) }); check('theme 1.247: a picture too big is refused at once', /64 Ko/.test(await p.textContent('#look-form .error')));
    await p.setInputFiles('#look-logo', { name: 'logo.svg', mimeType: 'image/svg+xml', buffer: Buffer.from(LOGO) }); await p.waitForSelector('#look-img:not([hidden])'); await snap('vos-couleurs');
    await reloaded(() => p.click('#look-form [type=submit]'));
    const look = await p.evaluate(() => ({ house: document.documentElement.dataset.house, tint: getComputedStyle(document.documentElement).getPropertyValue('--tint').trim(), logo: getComputedStyle(document.querySelector('.rail svg.logo')).backgroundImage, own: getComputedStyle(document.querySelector('.rail svg.logo > use')).display }));
    check('theme 1.247: the colour and the logo are on the page', look.house === '#7a1f2b' && look.tint === '#7a1f2b' && /theme\/logo/.test(look.logo) && look.own === 'none', JSON.stringify(look));
    const r = await p.evaluate(async () => { const r = await fetch(document.documentElement.style.getPropertyValue('--logo').match(/url\(["']?(.+?)["']?\)/)[1], { credentials: 'omit' }); return [r.status, r.headers.get('content-type'), r.headers.get('content-security-policy')]; });
    check('theme 1.247: the logo is served as a picture that can run nothing', r[0] === 200 && r[1] === 'image/svg+xml' && /sandbox/.test(r[2]), r.join(' | '));
    await go('#home'); await snap('aux-couleurs-du-cabinet');
    const out = await browser.newContext({ locale: 'fr-FR', viewport: { width: 1440, height: 900 }, deviceScaleFactor: SHOTS ? 2 : 1 }), q = await out.newPage();
    await q.goto(`${base}/`); await q.waitForSelector('#login:not([hidden])'); check('theme 1.247: the sign-in page has them too', await q.evaluate(() => document.documentElement.dataset.house === '#7a1f2b' && !!document.documentElement.dataset.logo));
    if (SHOTS) await q.screenshot({ path: `${SHOTS}/connexion.png` }); await out.close();
    await p.emulateMedia({ colorScheme: 'dark' }); await snap('sombre'); await p.emulateMedia({ colorScheme: 'light' });

    // on a phone
    await p.setViewportSize({ width: 412, height: 891 });
    for (const h of ['home', 'settings/accounts', 'settings/essentials']) { await go('#' + h); const w = await p.evaluate(() => { const v = [...document.querySelectorAll('.view')].find(v => !v.hidden); return v.scrollWidth - v.clientWidth; }); check(`simple 1.247: 412 px: ${h} is not wider than the page`, w <= 1, String(w)); if (h === 'home') await snap('telephone'); }
    await p.setViewportSize({ width: 1440, height: 900 });

    // whoever helps them ticks « Show technical details » on their own device
    await go('#settings/essentials'); await tab('essentials', 'Apparence'); await reloaded(() => p.check('#ui-tech')); await go('#settings/accounts'); await p.waitForSelector('#mcp-card', { state: 'attached' });
    check('simple 1.247: « Show technical details » brings everything back', await p.evaluate(() => !document.documentElement.classList.contains('simple') && !document.querySelector('#mcp-card').hidden) && (await tabs('accounts')).length > 3, (await tabs('accounts')).join());
    check('simple 1.247: no error on the page', errors.length === 0, errors.join(' | '));
  } finally {
    await p.evaluate(async () => { try { await post('api/trade', { trade: '', off: [] }); await post('api/settings', { changes: {}, reset: ['TALIXIO_THEME', 'TALIXIO_THEME_COLOR', 'TALIXIO_THEME_LOGO', 'TALIXIO_MAILBOX_IMAP_HOST', 'TALIXIO_MAILBOX_IMAP_PORT', 'TALIXIO_MAILBOX_SMTP_HOST', 'TALIXIO_MAILBOX_SMTP_PORT', 'TALIXIO_MAILBOX_USER', 'TALIXIO_MAILBOX_AUTH'] }); } catch {} }).catch(() => {});
    await ctx.close();
  }
};
