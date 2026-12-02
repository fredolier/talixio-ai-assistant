// Sign in, then open every view: each one shows without an error.
import { track, idle } from './flows.mjs';
export default async ({ page, base, check }) => {
  await page.addInitScript(track); // lets the flows wait for the page to be idle, on this page and its reloads
  await page.goto(base + '/');
  await page.fill('#password', 'pw');
  await page.press('#password', 'Enter');
  await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 });
  check('sign in: the app shows', await page.isVisible('#view-chat'));
  for (const v of ['library', 'board', 'tasks', 'mail', 'people', 'apps', 'jobs', 'memory', 'settings', 'privacy', 'notifications', 'activity', 'chat']) {
    await page.evaluate(h => new Promise(r => { addEventListener('hashchange', () => r(), { once: true }); location.hash = h; }), '#' + v);
    await idle(page);
    check(`view ${v} shows`, await page.isVisible('#view-' + v));
  }
};
