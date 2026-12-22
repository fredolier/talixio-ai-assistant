// 1.105.0: the assistant beside an open file asks its approvals there (Approve / Reject in the panel), not only in the
// chat, so the person stays on the file. The model is the echo provider here: the approval is made while the question
// is answered, as a tool needing approval would.
import { execFileSync } from 'node:child_process';
import { join } from 'node:path';
import { idle } from './flows.mjs';

const j = (page, path, body) => page.evaluate(async ([path, body]) => (await fetch(path, body === undefined ? { headers: { 'X-Talixio': '1' } }
  : { method: 'POST', headers: { 'X-Talixio': '1', 'Content-Type': 'application/json' }, body: JSON.stringify(body) })).json(), [path, body]);

export default async ({ page, check, root, data }) => {
  await page.setViewportSize({ width: 1280, height: 860 });
  const php = title => execFileSync('php', ['-r', "require '" + join(root, 'src/autoload.php') + "';"
    + `$a=\\Talixio\\App::fromEnv();$a->approvals()->request('board_add',['title'=>'${title}'],\\Talixio\\Tools::brief('board_add',['title'=>'${title}']));`],
    { env: { ...process.env, TALIXIO_DATA_DIR: data, TALIXIO_STORE: join(data, 'store'), TALIXIO_PROVIDER: 'echo', TALIXIO_WEB_PASSWORD: 'pw' } });
  const id = (await j(page, 'api/library/note', { folder: '/Assist 1105', name: 'Budget.md', content: '# Budget\n\nRent 900.\n' })).file?.id;
  await page.evaluate(() => loadLibrary()); await idle(page);
  await page.evaluate(i => openFile(i), id); await idle(page); await page.waitForSelector('#viewer:not([hidden])');
  await page.click('#viewer-assist-btn');
  let titles = ['Pay the rent of the budget file (1105)', 'Pay the second bill of the budget file (1105)'];
  await page.route('**/api/chat', async route => { if (titles.length) php(titles.shift()); await route.continue(); });
  await page.fill('#viewer-assist textarea', 'Add a task to pay the rent');
  await page.keyboard.press('Enter');
  await page.waitForSelector('#viewer-assist .va-approval', { timeout: 8000 }).catch(() => {});
  const card = await page.evaluate(() => { const c = document.querySelector('#viewer-assist .va-approval');
    return c && { text: c.textContent, approve: !!c.querySelector('[data-va-d=approve]'), reject: !!c.querySelector('[data-va-d=reject]'), view: location.hash }; });
  check('assist 1105: an approval asked while answering shows in the panel beside the file, with Approve and Reject', !!card && /Pay the rent of the budget file/.test(card.text)
    && card.approve && card.reject && await page.isVisible('#viewer:not([hidden])'), JSON.stringify(card));
  await page.click('#viewer-assist .va-approval [data-va-d=approve]');
  await page.waitForFunction(() => !document.querySelector('#viewer-assist .va-approval [data-va-d]'), null, { timeout: 8000 }).catch(() => {});
  const left = (await j(page, 'api/approvals')).approvals.filter(a => /budget file \(1105\)/.test(a.summary + JSON.stringify(a.args_decoded)));
  check('assist 1105: Approve in the panel decides it (no longer waiting), the file stays open', left.length === 0 && await page.isVisible('#viewer:not([hidden])')
    && /Approved/.test(await page.textContent('#viewer-assist .va-approval')), JSON.stringify(left));
  // a second question, its approval refused from the panel
  await page.fill('#viewer-assist textarea', 'And the second bill');
  await page.keyboard.press('Enter');
  await page.waitForSelector('#viewer-assist .va-approval:has-text("second bill") [data-va-d=reject]', { timeout: 8000 }).catch(() => {});
  await page.click('#viewer-assist .va-approval:has-text("second bill") [data-va-d=reject]').catch(() => {});
  await page.waitForFunction(() => /Rejected/.test([...document.querySelectorAll('#viewer-assist .va-approval')].pop()?.textContent || ''), null, { timeout: 8000 }).catch(() => {});
  const left2 = (await j(page, 'api/approvals')).approvals.filter(a => /budget file \(1105\)/.test(a.summary + JSON.stringify(a.args_decoded)));
  check('assist 1105: Reject in the panel refuses it', left2.length === 0 && /Rejected/.test([...await page.$$eval('#viewer-assist .va-approval', e => e.map(x => x.textContent))].pop() || ''), JSON.stringify(left2));
  await page.unroute('**/api/chat');
  // the assistant wrote a new version of the open file (shell_save with file_id): the reader shows it at once
  await page.route('**/api/chat', route => route.fulfill({ contentType: 'application/json', body: JSON.stringify({ messages: [
    { role: 'tool', content: `saved as a new version of /Assist 1105/Budget.md (file #${id}; the previous content is in its versions)` },
    { role: 'assistant', content: 'Done: the budget is in the file.' }] }) }));
  // 1.229.0: put in the page itself, which is not opened again
  await page.evaluate(async id => { const f = (await api(`api/files/${id}/text`)).file; await post('api/library/note', { id, folder: f.folder, name: f.name, content: '# Budget\n\nTotal: 1200.\n' }); }, id);
  await page.fill('#viewer-assist textarea', 'Fill the budget');
  await page.keyboard.press('Enter');
  await page.waitForFunction(() => /new version of this file/.test(document.querySelector('#toast')?.textContent || document.body.textContent), null, { timeout: 8000 }).catch(() => {});
  await page.waitForFunction(() => /Total: 1200/.test(document.querySelector('#viewer .ProseMirror')?.textContent), null, { timeout: 8000 }).catch(() => {});
  check('assist 1105: a new version of the open file written by the assistant is shown at once', /Total: 1200/.test(await page.textContent('#viewer .ProseMirror')) && await page.isVisible('#viewer:not([hidden])'), await page.textContent('#viewer .ProseMirror'));
  await page.unroute('**/api/chat');
  await page.click('#viewer-assist [data-va-close]');
  await page.evaluate(() => { for (const t of [...ftabs.list]) ftabRemove(t.id); renderFtabs(); if (!document.querySelector('#viewer').hidden) closeViewer(); }); await idle(page);
};
