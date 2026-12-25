// 1.264.0: Pilotage → Objectives, the developments given to my agent team: hidden while the team is not connected, several
// started from one form (who codes and the model for each), then each with its state, its pull request and a stop.
import { idle } from './flows.mjs';

const now = Math.floor(Date.now() / 1000);
const one = (id, more) => ({ id, title: 'x', project: 'demo', state: 'running', by: 'claude', model: '', group: '', created: now - 1500, ended: 0, seen: now, tokens: 0, pull_request: '', branch: '', aloud: '', result: '', objective: 'Round.', done_when: 'tests pass', ...more });
const LIST = [one('m-0000000000a1', { title: 'Export (Claude Code)', group: 'g1' }),
  one('m-0000000000a2', { title: 'Export (mistral-5-flash)', group: 'g1', by: 'worker', model: 'mistral-5-flash', state: 'achieved', ended: now - 300, tokens: 41200, aloud: '<b>The export</b> is in place.', pull_request: 'https://github.com/acme/app/pull/12' }),
  one('m-0000000000a3', { title: 'Docs', state: 'impossible', ended: now - 60, branch: 'fleet/docs-1' })];

export default async ({ page, check }) => {
  let answer = { configured: false }; const sent = [];
  const json = (r, body) => r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(body) });
  await page.route('**/api/team/dev**', r => {
    const req = r.request(), path = new URL(req.url()).pathname;
    if (path.endsWith('/models')) return json(r, { configured: true, default: 'glm-5.3', models: [{ alias: 'glm-5.3', model: 'glm-5.3', host: 'models.example' }, { alias: 'mistral-5-flash', model: 'mistral-5-flash', host: 'api.mistral.ai' }] });
    if (req.method() === 'POST') { sent.push([path.replace(/.*\/api\//, ''), JSON.parse(req.postData())]); return json(r, path.endsWith('/stop') ? { said: 'Stopped.' } : { started: [{}, {}], refused: [{ title: 'Docs', why: 'full' }] }); }
    return json(r, answer);
  });
  const open = async () => { await page.evaluate(() => { location.hash = '#pilotage'; }); await idle(page); await page.evaluate(() => showPilotTab('chantiers')); await idle(page); };
  try {
    await open();
    check('developments: hidden while the team is not connected', await page.isHidden('#pdev'));
    answer = { configured: true, developments: [], projects: ['demo'], max: 3 };
    await page.evaluate(() => pilotDevelopments()); await idle(page);
    check('developments: none yet, said', await page.isVisible('#pdev-list .placeholder'));

    await page.click('#pdev-new'); await idle(page);
    const row = i => `#pdev-form .pdev-row:nth-child(${i})`;
    await page.fill(`${row(1)} [name=project]`, 'demo'); await page.fill(`${row(1)} [name=title]`, 'Export'); await page.fill(`${row(1)} [name=objective]`, 'Export the table.'); await page.fill(`${row(1)} [name=done_when]`, 'tests pass');
    const off = await page.isDisabled(`${row(1)} [name=model]`);
    await page.selectOption(`${row(1)} [name=by]`, 'both'); await page.selectOption(`${row(1)} [name=model]`, 'mistral-5-flash');
    check('developments: a model is chosen only when our own agent codes', off && await page.isEnabled(`${row(1)} [name=model]`));
    await page.click('#pdev-add'); await page.click('#pdev-add');
    check('developments: the project carries over, and the form stops at the number the server gives', await page.inputValue(`${row(2)} [name=project]`) === 'demo' && await page.isDisabled('#pdev-add'));
    await page.click(`${row(3)} [data-pdev-drop]`);
    await page.fill(`${row(2)} [name=title]`, 'Docs'); await page.fill(`${row(2)} [name=objective]`, 'Write them.'); await page.fill(`${row(2)} [name=done_when]`, 'a README');
    answer = { ...answer, developments: LIST };
    await page.click('#pdev-form [type=submit]'); await idle(page);
    check('developments: one button starts them all, each with who codes it', JSON.stringify(sent) === JSON.stringify([['team/dev', { developments: [
      { project: 'demo', title: 'Export', objective: 'Export the table.', done_when: 'tests pass', by: 'both', model: 'mistral-5-flash' }, { project: 'demo', title: 'Docs', objective: 'Write them.', done_when: 'a README', by: 'claude' }] }]]), JSON.stringify(sent));

    await page.waitForSelector('#pdev-list [data-pdev]');
    const r = await page.evaluate(() => ({ form: document.querySelector('#pdev-form').hidden, group: document.querySelectorAll('.pdev-group [data-pdev]').length, all: document.querySelectorAll('#pdev-list [data-pdev]').length,
      pr: document.querySelector('[data-pdev$=a2] a')?.href, text: document.querySelector('[data-pdev$=a2]').textContent, stops: document.querySelectorAll('[data-pdev-stop]').length, bold: document.querySelectorAll('[data-pdev$=a2] .small b').length,
      fits: document.querySelector('#pdev').scrollWidth <= document.querySelector('#pdev').clientWidth + 1 }));
    check('developments: the same work side by side, its pull request, what an agent wrote as text, a stop only while it runs', r.form && r.group === 2 && r.all === 3 && r.pr === 'https://github.com/acme/app/pull/12'
      && /mistral-5-flash/.test(r.text) && /20 min/.test(r.text) && r.bold === 0 && r.stops === 1 && r.fits, JSON.stringify(r));
    page.once('dialog', d => d.accept());
    await page.click('[data-pdev-stop]'); await idle(page);
    check('developments: stopped by its mission', sent[1]?.[0] === 'team/dev/m-0000000000a1/stop', JSON.stringify(sent[1]));
  } finally {
    await page.unroute('**/api/team/dev**');
    await page.evaluate(() => { location.hash = '#chat'; }); await idle(page);
  }
};
