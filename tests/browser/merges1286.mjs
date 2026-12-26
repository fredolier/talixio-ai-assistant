// 1.286.0 (docs/design/agent-rules.md): agents that merge their own work, one choice for each repository of the agent team. The
// team's answer is played here: what it does with it is tests/more/merges.php.
import { idle, track } from './flows.mjs';

const HOSTILE = '<img src=x onerror="window.merged=1">';
export default async ({ page, base, check }) => {
  const ctx = await page.context().browser().newContext({ viewport: { width: 1440, height: 900 }, storageState: await page.context().storageState() });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = [], asked = [], sent = []; let yes = true, broken = '', on = false;
  p.on('pageerror', e => errors.push(e.message)); p.on('dialog', d => { asked.push(d.message()); return yes ? d.accept() : d.dismiss(); });
  const rule = (id, name, more = {}) => ({ id: `merge.${id}`, group: 'merge', name, about: '', value: 'ask', options: { ask: 'Ask me', allow: 'Without asking' }, from: 'Set at the start', asked: null, detail: 'gitlab.com', ...more });
  const said = () => ({ configured: true, log: [], rules: [rule('a', 'acme/site', { value: on ? 'allow' : 'ask' }), rule('b', 'acme/theirs', { options: {}, from: "A client's repository" }), rule('c', HOSTILE)],
    last: [{ ts: Date.now() / 1000 - 60, done: true, session: 'menu', branch: 'main', url: 'https://gitlab.com/acme/site/-/merge_requests/4', commit: 'abcdef1', reason: '' }, { ts: Date.now() / 1000 - 90, done: false, session: HOSTILE, branch: 'main', url: '', commit: '', reason: 'a check failed' }] });
  await p.route(/api\/agents\/rules$/, async r => { if (r.request().method() !== 'GET') return r.continue(); const a = await r.fetch(); return r.fulfill({ response: a, json: { ...await a.json(), team: true } }); });
  await p.route(/api\/agents\/rules\/merge$/, r => {
    if (broken) return r.fulfill({ status: 502, json: { error: broken } });
    if (r.request().method() === 'POST') { const b = r.request().postDataJSON(); sent.push(b); on = b.value === 'allow'; }
    return r.fulfill({ json: { ...said(), warning: r.request().method() === 'POST' && !on ? 'stop the session menu' : '' } });
  });
  const row = id => p.locator(`.ar-row[data-rule="merge.${id}"]`), section = p.locator('section[aria-labelledby=ar-g-merge]');
  try {
    await p.goto(`${base}/#rules`); await row('a').waitFor(); await idle(p);
    check('merges 1.286: one line for each repository, off, and who holds what cannot change', await row('a').locator('[aria-pressed=true]').getAttribute('data-set') === 'ask' && /A client's repository/.test(await row('b').innerText()) && await row('b').locator('button').count() === 0);
    check('merges 1.286: a name is text', !await p.evaluate(() => window.merged) && await section.locator('img').count() === 0);
    check('merges 1.286: the last ones, with the pull request where one is taken back', /menu → main/.test(await section.innerText()) && /Not merged · a check failed/.test(await section.innerText()) && await section.locator('a').getAttribute('href') === 'https://gitlab.com/acme/site/-/merge_requests/4');
    yes = false; await row('a').locator('[data-set=allow]').click(); await idle(p);
    check('merges 1.286: allowing it is confirmed, with what follows a merge; a no sends nothing', asked.length === 1 && /acme\/site/.test(asked[0]) && /will then start without you/.test(asked[0]) && sent.length === 0);
    yes = true; await row('a').locator('[data-set=allow]').click(); await p.waitForFunction(() => document.querySelector('[data-rule="merge.a"] [aria-pressed=true]')?.dataset.set === 'allow');
    check('merges 1.286: allowed, and the keyboard stays on it', JSON.stringify(sent) === '[{"id":"merge.a","value":"allow"}]' && await p.evaluate(() => document.activeElement.closest('.ar-row')?.dataset.rule) === 'merge.a');
    await row('a').locator('[data-set=ask]').click(); await p.waitForFunction(() => document.querySelector('[data-rule="merge.a"] [aria-pressed=true]')?.dataset.set === 'ask');
    check('merges 1.286: taken back without a question', asked.length === 2 && sent.length === 2);
    check('merges 1.286: a session that could not be told: the warning is shown as it is', /stop the session menu/.test(await p.locator('#toast, .toast').first().innerText()));
    await p.setViewportSize({ width: 390, height: 844 }); await idle(p);
    const wide = await p.evaluate(() => { const v = document.querySelector('.ar-cols'); return { over: v.scrollWidth - v.clientWidth, small: [...v.querySelectorAll('.ar-row button')].filter(b => b.getBoundingClientRect().height < 44).length }; });
    check('merges 1.286: on a phone, nothing sticks out and each choice is under the thumb', wide.over <= 1 && wide.small === 0, JSON.stringify(wide));
    const texts = () => p.evaluate(() => [...document.querySelectorAll('section[aria-labelledby=ar-g-merge] :is(h3, p, button, a)')].filter(e => !e.classList.contains('no-i18n')).map(e => e.textContent.trim()));
    const english = await texts(); await p.evaluate(() => setLang('fr')); await row('a').waitFor(); await idle(p);
    const left = (await texts()).filter(x => english.includes(x));
    check('merges 1.286: in French, every word', left.length === 0, left.join(' | '));
    if (process.env.SHOT) { await section.scrollIntoViewIfNeeded(); await p.screenshot({ path: `${process.env.SHOT}/tel.png` }); await p.setViewportSize({ width: 1440, height: 900 }); await section.scrollIntoViewIfNeeded(); await p.screenshot({ path: `${process.env.SHOT}/ordi.png` }); }
    await p.evaluate(() => localStorage.removeItem('talixio.lang'));
    broken = 'Update my agent team first'; await p.reload(); await p.waitForFunction(() => /Update my agent team first/.test(document.querySelector('section[aria-labelledby=ar-g-merge]')?.textContent || ''));
    check('merges 1.286: a team that does not answer is said there, and the other rules are shown', await p.locator('.ar-row[data-rule=branch]').count() === 1 && await p.locator('#ar-error').isHidden());
    check('merges 1.286: no error on the page', errors.length === 0, errors.join(' | '));
  } finally { await ctx.close(); }
};
