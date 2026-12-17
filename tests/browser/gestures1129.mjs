// 1.129.0 (Talia, J3-6): the gestures only you make, on Talia's screen: the title, the machine, the exact command to copy, the
// pipeline's link (http(s) only), « Done » and « Not to do ». Every value is text; nothing runs the command.
import { idle } from './flows.mjs';

export default async ({ page, check }) => {
  let list = [{ id: 1, kind: 'push', title: '<img src=x onerror=window.__pwned=1>Push', command: 'git push origin main', machine: 'talixio', project: 'site', link: 'https://ci.example/p/1', source: 'site (talixio)', due: 0, status: 'waiting' },
    { id: 2, kind: 'other', title: 'Odd', command: '', machine: '', project: '', link: 'javascript:alert(1)', source: '', due: 0, status: 'waiting' }];
  const posted = [];
  await page.route('**/api/gestures', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify({ waiting: list, recent: [] }) }));
  await page.route('**/api/gestures/*/*', r => { posted.push(new URL(r.request().url()).pathname.replace(/^.*\/api\//, '')); list = list.filter(g => g.id !== 1); return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ id: 1, status: 'done' }) }); });
  try {
    await page.evaluate(() => { location.hash = '#talia'; }); await idle(page);
    await page.waitForSelector('#talia-gestures:not([hidden]) .talia-gesture', { timeout: 5000 });
    const r = await page.evaluate(() => {
      const cards = [...document.querySelectorAll('#talia-gesture-list .talia-gesture')];
      const a = cards[0];
      return { n: cards.length, img: !!a.querySelector('img'), title: a.querySelector('b').textContent, cmd: a.querySelector('.talia-gesture-cmd')?.textContent,
        link: a.querySelector('a')?.getAttribute('href'), badLink: !!cards[1].querySelector('a'), copy: [...a.querySelectorAll('button')].map(b => b.textContent),
        noCopy: [...cards[1].querySelectorAll('button')].length, pwned: !!window.__pwned, h: a.querySelector('button').getBoundingClientRect().height };
    });
    check('gestures: one card per gesture, the title stays text', r.n === 2 && !r.img && !r.pwned && r.title.startsWith('<img'), JSON.stringify(r));
    check('gestures: the exact command and the pipeline link; a link that is no http(s) is not drawn', r.cmd === 'git push origin main' && r.link === 'https://ci.example/p/1' && !r.badLink, JSON.stringify(r));
    check('gestures: copy, done, not to do (no copy without a command)', r.copy.length === 3 && r.noCopy === 2 && r.h >= 32, JSON.stringify(r.copy));
    await page.click('#talia-gesture-list .talia-gesture[data-id="1"] .btn-primary');
    await page.waitForFunction(() => document.querySelectorAll('#talia-gesture-list .talia-gesture').length === 1, null, { timeout: 5000 });
    check('gestures: « Done » marks it done on the server, the list follows', posted.length === 1 && posted[0] === 'gestures/1/done', JSON.stringify(posted));
    await page.unroute('**/api/gestures'); await page.unroute('**/api/gestures/*/*');
    const real = await page.evaluate(async () => { const l = await api('api/gestures'); let e = ''; try { await post('api/gestures/999/done'); } catch (x) { e = x.message; } return { l, e }; });
    check('gestures: the server lists them and refuses an unknown one', Array.isArray(real.l.waiting) && Array.isArray(real.l.recent) && /No such gesture|Aucun|introuvable/i.test(real.e), JSON.stringify(real));
  } finally {
    await page.unroute('**/api/gestures'); await page.unroute('**/api/gestures/*/*');
    await page.evaluate(() => { location.hash = '#chat'; }); await idle(page);
  }
};
