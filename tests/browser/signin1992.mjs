// 1.99.2: signing in from an app installed on a phone. When the password is right but the next request comes back
// signed out (the window did not keep the session cookie), the sign-in says so instead of showing itself again as if
// nothing happened; the button is not left disabled.
import { idle, track } from './flows.mjs';

export default async ({ page, base, check }) => {
  const ctx = await page.context().browser().newContext(); // a window that was never signed in
  await ctx.addInitScript(track);
  const p = await ctx.newPage();
  await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden])', { timeout: 10000 });

  // the window drops the cookie: the request after the sign-in is answered as signed out
  const drop = r => r.request().url().endsWith('/api/login') ? r.fallback() : r.fulfill({ status: 401, contentType: 'application/json', body: '{"error":"Please sign in."}' });
  await p.route('**/api/**', drop);
  await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); await idle(p);
  const msg = await p.textContent('#login-error');
  check('signin: a right password the window does not keep is said', /window does not keep|ne garde pas la connexion/.test(msg || ''), msg);
  check('signin: … the sign-in stays on screen, its button usable', await p.evaluate(() => !document.querySelector('#login').hidden && !document.querySelector('#login-form button[type=submit]').disabled));
  await p.unroute('**/api/**', drop);

  // a wrong password still says so, and the right one opens the app
  await p.fill('#password', 'nope'); await p.click('#login-form button[type=submit]'); await idle(p);
  const wrong = await p.textContent('#login-error');
  check('signin: a wrong password is still said as such', /Wrong password|Mot de passe incorrect/i.test(wrong || ''), wrong);
  await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]');
  await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
  check('signin: the right password opens the app', true);
  await ctx.close();
};
