// 1.219.0: where to get Talia (Fred could not find it): on Talia's screen, the Android app (a QR code on a computer)
// and talia-pc.exe with the command that connects it, or why either is missing.
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check }) => {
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
    check('get 1.219: « Connect this PC » shows the command to run once', await p.textContent('#talia-pc-cmd') === `talia-pc pair ${base} ${token}`, await p.textContent('#talia-pc-cmd'));
  } finally { await ctx.close(); }
  [ctx, p] = await open({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, userAgent: 'Mozilla/5.0 (Linux; Android 15; SM-S938B) AppleWebKit/537.36 Chrome/131.0 Mobile Safari/537.36' },
    { available: false, why: 'Pas encore récupéré : il est cherché toutes les 15 minutes.' }, { available: false, why: 'Ce serveur ne récupère pas les versions de Talia.' });
  try {
    const t = await p.textContent('#talia-get');
    check('get 1.219: missing, each says why, in French', /Pas encore sur ce serveur\. Pas encore récupéré/.test(t) && /ne récupère pas/.test(t) && !await p.isVisible('#talia-get-qr'), t);
  } finally { await ctx.close(); }
};
