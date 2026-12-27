// 1.102.0: a phone paired by QR code, and the list of devices. The computer, signed in, shows a code (Settings →
// Security → Devices → Connect a phone); the phone opens its address and taps « Connect this device »: signed in, no
// password. The computer sees the phone come in, lists it, and signs it out; the phone is then asked to sign in.
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check }) => {
  const pc = await browser.newContext({ viewport: { width: 1280, height: 860 }, userAgent: 'Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0' });
  const phone = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true,
    userAgent: 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36' });
  await pc.addInitScript(track); await phone.addInitScript(track);
  const a = await pc.newPage(), b = await phone.newPage();
  a.on('dialog', d => d.accept());
  try {
    await a.goto(`${base}/#settings/security`); await a.waitForSelector('#login:not([hidden])', { timeout: 10000 });
    await a.fill('#password', 'pw'); await a.click('#login-form button[type=submit]');
    await a.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(a);
    if (!/#settings\/security/.test(a.url())) { await a.evaluate(() => { location.hash = '#settings/security'; }); await idle(a); }
    await a.click('.set-sec[data-sec="security"] .set-tabs .tab >> text=/^(Devices|Appareils)$/');
    await a.waitForSelector('#device-list li.current', { timeout: 8000 });
    const me = await a.textContent('#device-list li.current');
    check('devices: the computer lists itself, named, as this device', /Firefox (on|sur) Linux/.test(me) && /this device|cet appareil/.test(me), me);

    const resp = a.waitForResponse(r => r.url().endsWith('/api/devices/pair') && r.request().method() === 'POST');
    await a.click('#pair-start');
    const { token, id: pid } = await (await resp).json();
    await a.waitForSelector('#pair-qr svg', { timeout: 8000 });
    check('devices: « Connect a phone » shows a QR code', await a.isVisible('#pair-qr svg') && /Waiting|attente/.test(await a.textContent('#pair-state')), await a.textContent('#pair-state'));
    const cmd = await a.textContent('#pair-cmd');
    check('devices 1.205: the same code as a command for Talia on a PC', await a.isVisible('#pair-cmd') && cmd === `./talia-pc.exe pair ${base} ${token}`, cmd);

    // the phone opens the code's address
    await b.goto(`${base}/#pair=${token}`); await b.waitForSelector('#login-pair:not([hidden])', { timeout: 10000 });
    check('devices: the phone offers « Connect this device », no password field', await b.isVisible('#pair-go') && !await b.isVisible('#password'));
    check('devices: … the code is off the address at once', !b.url().includes('pair='), b.url());
    await b.click('#pair-go'); await b.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(b);
    check('devices: the phone is signed in and offered to install the app', /Install|Installer/.test(await b.textContent('#banner')) && await b.isVisible('#banner'), await b.textContent('#banner'));

    // the computer sees it, lists it, and signs it out
    await a.waitForFunction(() => /Chrome (on|sur) Android/.test(document.querySelector('#pair-state').textContent), null, { timeout: 8000 });
    await a.waitForFunction(() => /Android/.test(document.querySelector('#device-list').textContent), null, { timeout: 8000 });
    const row = a.locator('#device-list li', { hasText: 'Android' });
    check('devices: the computer sees the phone come in, paired from it', /paired from|appairé depuis/.test(await row.textContent()) && !await a.isVisible('#pair-qr svg') && !await a.isVisible('#pair-cmd'), await row.textContent());
    await row.locator('[data-revoke]').click();
    await a.waitForFunction(() => !/Android/.test(document.querySelector('#device-list').textContent), null, { timeout: 8000 });
    await b.reload(); await b.waitForSelector('#login:not([hidden])', { timeout: 10000 });
    check('devices: the phone signed out from the computer is asked to sign in', await b.isVisible('#password'));

    // the same code again: refused, and the password is offered
    await b.goto(`${base}/?again=1#pair=${token}`); await b.waitForSelector('#login-pair:not([hidden])', { timeout: 10000 });
    await b.click('#pair-go'); await b.waitForFunction(() => document.querySelector('#login-error').textContent !== '', null, { timeout: 8000 });
    check('devices: a code used already is refused, and the password offered', /expired|expiré/.test(await b.textContent('#login-error')) && await b.isVisible('#password') && !await b.isVisible('#login-pair'), await b.textContent('#login-error'));
  } finally { await pc.close(); await phone.close(); }
};
