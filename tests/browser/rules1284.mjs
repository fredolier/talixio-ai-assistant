// 1.284.0 (docs/design/agent-rules.md): « Agents' rights ». Every rule in one list, a choice kept by the server, what asks the
// most, a rule taken off, what is confirmed, what has no choice; the same by talking; the phone; in French.
import { execFileSync } from 'node:child_process';
import { idle, track } from './flows.mjs';

const SID = 'rules1284', HOSTILE = '<img src=x onerror="window.ruled=1">';
/** An agent that asked twice to send its branch, answered by the person; a standing rule that looks like markup. */
const SEED = `require 'src/autoload.php'; $a = Talixio\\App::fromEnv(); $h = $a->agentHub(); $e = ['session_id' => '${SID}', 'cwd' => '/srv/shop'];
  $h->event($e + ['hook_event_name' => 'SessionStart'], 'box');
  foreach (['git push origin claude/menu', 'git push origin claude/menu', 'npx vitest'] as $c) { $h->event($e + ['hook_event_name' => 'PermissionRequest', 'tool_name' => 'Bash', 'tool_input' => ['command' => $c]], 'box'); $h->command('claude-code:${SID}', 'allow'); }
  $a->pilot()->setPolicy(['rules' => ['${HOSTILE}']]);`;

export default async ({ page, base, check, data, root }) => {
  const php = code => execFileSync('php', ['-r', code], { cwd: root, env: { ...process.env, TALIXIO_DATA_DIR: data, TALIXIO_PROVIDER: 'echo', TALIXIO_NOTIFY: 'none' } }).toString();
  const ctx = await page.context().browser().newContext({ viewport: { width: 1440, height: 900 }, storageState: await page.context().storageState() });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = [], asked = []; let yes = true;
  p.on('pageerror', e => errors.push(e.message)); p.on('dialog', d => { asked.push(d.message()); return yes ? d.accept() : d.dismiss(); });
  const row = id => p.locator(`.ar-row[data-rule="${id}"]`), pressed = id => row(id).locator('[aria-pressed=true]').getAttribute('data-set');
  const pick = async (id, v) => { const saved = p.waitForResponse(r => /agents\/rules$/.test(r.url()) && r.request().method() === 'POST'); await row(id).locator(`[data-set=${v}]`).click(); await saved; await idle(p); };
  const server = id => p.evaluate(async id => (await api('api/agents/rules')).rules.find(r => r.id === id)?.value, id);
  try {
    php(SEED);
    await p.goto(`${base}/#rules`); await p.waitForSelector('.ar-row'); await idle(p);
    check('rules 1.284: a page of Agents: the menu and the bar say so (1.287.0)', await p.locator('.rail .nav a[data-view=agents].active').count() === 1 && await p.locator('#view-rules .ag-tabs [aria-current=page]').getAttribute('data-ag') === 'rules');
    check('rules 1.284: each group, in order', JSON.stringify(await p.locator('.ar-list h3').allInnerTexts()) === JSON.stringify(['The questions they ask', 'On your machines', 'What came back most', 'In your name', 'Your standing rules', 'Always yours']),
      JSON.stringify(await p.locator('.ar-list h3').allInnerTexts()));
    check('rules 1.284: a rule says how often it asked, and nothing of what nobody changed (1.325.0)', /asked 2 times/.test(await row('branch').innerText()) && !/Set at the start|never asked|Built in/.test(await p.locator('#ar-list').innerText()), await row('branch').innerText());
    check('rules 1.284: what asks the most comes first beside the list', /Record its work and send its own branch\s*2/.test(await p.locator('#ar-top li').first().innerText()));
    check('rules 1.284: what is always the person\'s has no choice', await p.locator('[data-rule^="kept."]').count() === 6 && await p.locator('[data-rule^="kept."] :is(button, select)').count() === 0);
    await p.locator('#ar-top button').first().click();
    check('rules 1.284: ... and leads to its choice', await p.evaluate(() => document.activeElement.closest('.ar-row')?.dataset.rule) === 'branch');
    // loosened, kept by the server, written down
    await pick('branch', 'allow');
    check('rules 1.284: a choice is kept by the server, without a question', await pressed('branch') === 'allow' && await server('branch') === 'allow' && asked.length === 0);
    check('rules 1.284: the keyboard stays on it, and the change is written down', await p.evaluate(() => document.activeElement.dataset.set) === 'allow' && /send its own branch\s*Ask me → Without asking · by you/.test(await p.locator('#ar-log').innerText()), await p.locator('#ar-log').innerText());
    check('rules 1.325: what counts only once it answers for you is one line, shut', await p.locator('.ar-later').count() === 1 && !await row('level.L1').isVisible() && !await row('by_rule').isVisible() && await row('answers').isVisible());
    await p.locator('.ar-later summary').click(); await row('level.L1').locator('select').waitFor();
    await row('level.L1').locator('select').selectOption('tell'); await p.waitForFunction(() => /Technical details/.test(document.querySelector('#ar-log').innerText));
    check('rules 1.284: three choices: a list', await server('level.L1') === 'tell');
    check('rules 1.325: ... it stays open once a choice is made, and says who made it', await row('level.L1').isVisible() && /Your choice/.test(await row('level.L1').innerText()));
    await pick('answers', 'allow'); check('rules 1.325: ... and is a plain list once it answers', await p.locator('.ar-later').count() === 0 && await row('level.L1').isVisible());
    await pick('answers', 'ask'); await p.evaluate(() => { AR.later = false; arDraw(); });
    // in the person's name: confirmed
    yes = false; await row('act.mail_send').locator('[data-set=allow]').click(); await idle(p);
    check('rules 1.284: sending an email alone is confirmed, and a no changes nothing', asked.length === 1 && await pressed('act.mail_send') === 'ask' && await server('act.mail_send') === 'ask');
    yes = true;
    // a refusal is said, and the row shows what holds
    await row('commands').locator('select').selectOption('off'); await p.waitForFunction(() => document.querySelector('[data-rule=branch] [aria-pressed=true]')?.dataset.set === 'ask');
    await pick('branch', 'allow');
    check('rules 1.284: a choice the server refuses is explained and not shown as made', await pressed('branch') === 'ask' && /answer every request yourself/.test(await p.locator('#toast, .toast').first().innerText()));
    await row('commands').locator('select').selectOption('learn'); await idle(p);
    // a standing rule: text, and taken off
    const said = p.locator('.ar-row', { hasText: 'onerror' });
    check('rules 1.284: a standing rule is text', await said.count() === 1 && !await p.evaluate(() => window.ruled) && await p.locator('.ar-list img').count() === 0);
    await said.locator('[data-set=remove]').click(); await p.waitForFunction(() => ![...document.querySelectorAll('.ar-row')].some(r => /onerror/.test(r.textContent)));
    check('rules 1.284: ... taken off once confirmed', asked.length === 2);
    // the way in from the other pages
    await p.evaluate(() => { location.hash = '#settings'; }); await p.waitForSelector('#set-home a[href="#rules"]'); await idle(p);
    check('rules 1.284: a line of the settings leads here', await p.isVisible('#set-home a[href="#rules"]'));
    // by talking
    await p.evaluate(() => { location.hash = '#rules'; }); await p.waitForSelector('.ar-row'); await p.click('#ar-talk'); await p.waitForFunction(() => /^Go over the rules/.test(document.querySelector('#input').value)); await idle(p);
    check('rules 1.284: « Go over them together » opens the conversation of Projects, the sentence ready, not sent', await p.isVisible('#view-projects') && !/Go over the rules/.test(await p.locator('#thread').innerText()));
    await p.fill('#input', ''); await p.evaluate(() => localStorage.removeItem(draftKey()));
    // the phone
    await p.setViewportSize({ width: 390, height: 844 }); await p.evaluate(() => { location.hash = '#rules'; }); await p.waitForSelector('.ar-row'); await idle(p);
    const wide = await p.evaluate(() => { const v = document.querySelector('.ar-cols'); return { over: v.scrollWidth - v.clientWidth, small: [...v.querySelectorAll('button, select')].filter(b => b.getBoundingClientRect().height < 44).length }; });
    check('rules 1.284: on a phone, nothing sticks out and each choice is under the thumb', wide.over <= 1 && wide.small === 0, JSON.stringify(wide));
    await p.click('#more-btn'); await p.click('#more-sheet a[data-view=agents]'); await p.click('#view-agents a[data-ag=rules]');
    check('rules 1.284: ... reached from More, by Agents', await p.waitForSelector('#view-rules .ar-row').then(() => true, () => false));
    // in French: no text of the page is left as it was in English
    const texts = q => q.evaluate(() => [...document.querySelectorAll('#view-rules :is(h2, h3, p, button, option, small, .ar-t b, .ar-t>span)')].filter(e => !e.children.length && !e.closest('.no-i18n, .ag-top')).map(e => e.textContent.trim()).filter(Boolean));
    const english = await texts(p); await p.evaluate(() => setLang('fr')); await p.waitForSelector('.ar-row'); await idle(p);
    const left = (await texts(p)).filter(x => english.includes(x));
    check('rules 1.284: in French, every word', left.length === 0 && await p.locator('#ar-title').innerText() === 'Droits des agents', left.join(' | '));
    await p.evaluate(() => localStorage.removeItem('talixio.lang'));
    check('rules 1.284: no error on the page', errors.length === 0, errors.join(' | '));
  } finally {
    await p.evaluate(async () => { for (const [id, value] of [['level.L1', 'ask'], ['branch', 'ask']]) await post('api/agents/rules', { id, value }); await post('api/agents/s/' + encodeURIComponent('claude-code:rules1284') + '/forget', {}); }).catch(() => {});
    await ctx.close();
  }
};
