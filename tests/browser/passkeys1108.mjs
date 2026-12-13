// 1.108.0: passkeys. A phone (Chrome on Android) signed in with the password is offered a passkey; it creates one with
// its fingerprint (Chrome's virtual authenticator here, which says yes to the check), then signs in with it, no password.
// Settings → Security → Passkeys lists it, as this device; deleted, the sign-in page asks for the password again.
// WebAuthn refuses an IP address, so this suite opens the app at « localhost ».
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check }) => {
  const at = base.replace('127.0.0.1', 'localhost');
  const phone = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true,
    userAgent: 'Mozilla/5.0 (Linux; Android 15; SM-S938B) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36' });
  await phone.addInitScript(track);
  const p = await phone.newPage();
  p.on('dialog', d => d.accept());
  const cdp = await phone.newCDPSession(p);
  await cdp.send('WebAuthn.enable');
  const { authenticatorId } = await cdp.send('WebAuthn.addVirtualAuthenticator', { options: { protocol: 'ctap2', transport: 'internal',
    hasResidentKey: true, hasUserVerification: true, isUserVerified: true, automaticPresenceSimulation: true } });
  const toSecurity = async () => {
    await p.evaluate(() => { location.hash = '#settings/security'; }); await idle(p);
    await p.click('.set-sec[data-sec="security"] .set-tabs .tab >> text=/^(Passkeys|Clés d’accès)$/');
    await p.waitForSelector('#passkeys-card:not(.tab-off)', { timeout: 8000 }); await idle(p);
  };
  try {
    await p.goto(`${at}/`); await p.waitForSelector('#login:not([hidden])', { timeout: 10000 });
    check('passkeys: no passkey yet: the sign-in page asks for the password only', !await p.isVisible('#passkey-go') && await p.isVisible('#password'));
    await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]');
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    await p.waitForFunction(() => !document.querySelector('#banner').hidden, null, { timeout: 5000 }).catch(() => {});
    check('passkeys: after the password, the phone is offered its fingerprint for next time', /fingerprint|empreinte/.test(await p.textContent('#banner')) && await p.isVisible('#banner-action'), await p.textContent('#banner'));
    await p.click('#banner-action');
    await p.waitForFunction(() => /passkey|clé d’accès/i.test(document.querySelector('#toast')?.textContent || ''), null, { timeout: 8000 }).catch(() => {});
    const creds = (await cdp.send('WebAuthn.getCredentials', { authenticatorId })).credentials;
    check('passkeys: … one tap: the passkey is made on the phone (a key it keeps, the server its public part)', creds.length === 1 && creds[0].rpId === 'localhost'
      && /créée|created/.test(await p.textContent('#toast')), JSON.stringify([creds.length, await p.textContent('#toast')]));

    await toSecurity();
    const row = await p.textContent('#passkey-list');
    check('passkeys: Settings → Security → Passkeys lists it, named, as this device', /Chrome (on|sur) Android/.test(row) && /this device|cet appareil/.test(row), row);
    check('passkeys: … with a button to create one', await p.isVisible('#passkey-add'));
    await p.click('#passkey-add'); await idle(p); await p.waitForTimeout(300);
    check('passkeys: … creating another on this phone is refused by the browser, and said', (await cdp.send('WebAuthn.getCredentials', { authenticatorId })).credentials.length === 1
      && /already|déjà/.test(await p.textContent('#toast')), await p.textContent('#toast'));

    // signed out: the passkey first
    await p.evaluate(() => document.querySelector('#logout').click());
    await p.waitForSelector('#login:not([hidden])', { timeout: 10000 });
    check('passkeys: signed out: « Sign in with a passkey » comes first, the password below it', await p.isVisible('#passkey-go') && await p.isVisible('#password')
      && await p.$eval('#passkey-go', b => b.classList.contains('btn-primary')) && !await p.$eval('#login-form button[type=submit]', b => b.classList.contains('btn-primary')));
    const tap = await p.$eval('#passkey-go', b => b.getBoundingClientRect().height);
    check('passkeys: … a tap target of 40 px at least', tap >= 40, String(tap));
    await p.click('#passkey-go');
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    check('passkeys: the fingerprint signs in, no password typed', await p.isVisible('#shell') && await p.inputValue('#password') === '');
    const devs = await p.evaluate(() => api('api/devices'));
    const me = devs.devices.find(d => d.id === devs.current);
    check('passkeys: … a device of the list, signed in with a passkey', me?.via === 'passkey', JSON.stringify(me));
    await toSecurity();
    check('passkeys: … the list says when it was last used', /used|utilisée/.test(await p.textContent('#passkey-list')) && !/never|jamais/.test(await p.textContent('#passkey-list')), await p.textContent('#passkey-list'));

    // deleted: the password again
    await p.click('#passkey-list [data-pk-del]'); await idle(p);
    check('passkeys: deleted from the list', /No passkey|Aucune clé/.test(await p.textContent('#passkey-state')) && (await p.$$('#passkey-list li')).length === 0, await p.textContent('#passkey-state'));
    await p.evaluate(() => document.querySelector('#logout').click());
    await p.waitForSelector('#login:not([hidden])', { timeout: 10000 });
    check('passkeys: … the sign-in page asks for the password again', !await p.isVisible('#passkey-go') && await p.$eval('#login-form button[type=submit]', b => b.classList.contains('btn-primary')));

    // a passkey this device still keeps but the server forgot: the password is offered, said plainly
    await p.evaluate(() => localStorage.setItem(LSK + 'talixio.passkey', 'gone'));
    await p.reload(); await p.waitForSelector('#login:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#passkey-go')) {
      await p.click('#passkey-go');
      await p.waitForFunction(() => document.querySelector('#login-error').textContent !== '', null, { timeout: 8000 });
      check('passkeys: one the server forgot: said, and the password offered', /No passkey|Pas encore de clé/.test(await p.textContent('#login-error')) && !await p.isVisible('#passkey-go'), await p.textContent('#login-error'));
    } else check('passkeys: one the server forgot: the button shows first (localStorage key)', false, 'no button');
    await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]');
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    check('passkeys: the offer is made once, not at every sign-in', !(await p.isVisible('#banner') && /fingerprint|empreinte/.test(await p.textContent('#banner'))));
  } finally { await phone.close(); }
};
