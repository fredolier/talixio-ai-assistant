// 1.274.0: a session of the agent board on a phone: it opens at the end of its conversation and stays there, until you
// scroll up to read; it says that it works, for how long; what Claude Code writes to itself is not shown as your words;
// the sessions long over are folded.
import { execFileSync } from 'node:child_process';
import { join } from 'node:path';
import { idle, track } from './flows.mjs';

const ID = 'fleet:s1274', OLD = 'fleet:s1274-old';
export default async ({ browser, base, check, root, data }) => {
  const SHOTS = process.env.SESSION_SHOTS;
  const php = code => execFileSync('php', ['-r', `require '${join(root, 'src/autoload.php')}';$a=\\Talixio\\App::fromEnv();$h=$a->agentHub();`
    + `$ev=fn($k,$m=[],$s='s1274')=>$h->event($m+['session_id'=>$s,'hook_event_name'=>$k,'cwd'=>'/fleet/anki','agent'=>'fleet'],'fleet');` + code],
  { env: { ...process.env, TALIXIO_DATA_DIR: data, TALIXIO_STORE: join(data, 'store'), TALIXIO_PROVIDER: 'echo', TALIXIO_WEB_PASSWORD: 'pw', TALIXIO_NOTIFY: 'none' } }).toString();
  const say = text => php(`$ev('Stop',['last_assistant_message'=>'${text}']);$ev('UserPromptSubmit',['prompt'=>'Go on']);`);
  php(`for($i=1;$i<13;$i++){$ev('UserPromptSubmit',['prompt'=>"Step $i"]);$ev('Stop',['last_assistant_message'=>"Step $i is **done**. The deck builds and its tests pass, the pictures are next."]);}
    $ev('UserPromptSubmit',['prompt'=>'lance P2 et S03']);
    $ev('UserPromptSubmit',['prompt'=>"<task-notification>\\n<task-id>b4a</task-id>\\n<status>failed</status>\\n<summary>Background command \\"pw-run.sh\\" failed with exit code 126</summary>\\n</task-notification>"]);
    $a->store->q("UPDATE agent_events SET ts = ts - 240 WHERE session = '${ID}'");
    $ev('Stop',['last_assistant_message'=>'The work is done. pushed to fleet/anki-export'],'s1274-old');$ev('SessionEnd',[],'s1274-old');
    $a->store->q("UPDATE agent_sessions SET updated = updated - 7200 WHERE id = '${OLD}'");`);
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 412, height: 892 }, hasTouch: true, isMobile: true, deviceScaleFactor: SHOTS ? 2 : 1 });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = []; p.on('pageerror', e => errors.push(e.message));
  const snap = async n => { if (SHOTS) { await p.waitForTimeout(400); await p.screenshot({ path: `${SHOTS}/${n}.png` }); } };
  const left = () => p.evaluate(() => { const t = document.querySelector('#ab-detail .ab-thread'); return Math.round(t.scrollHeight - t.scrollTop - t.clientHeight); });
  const refresh = async () => { await p.evaluate(() => abRefresh()); await idle(p); await p.waitForTimeout(60); };
  const thread = () => p.innerText('#ab-detail .ab-thread');
  try {
    await p.goto(`${base}/#agents`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 });
await p.waitForSelector(`[data-ab="${ID}"]`, { timeout: 8000 }); await idle(p);

    const card = await p.innerText(`[data-ab="${ID}"]`);
    check('sessions 1.274: the card says for how long it works, and the team once', /au travail depuis 4 min/.test(card) && /flotte d'agents/.test(card) && !/fleet/.test(card), card);
    check('sessions 1.274: a session long over is folded, and unfolds', await p.isHidden(`[data-ab="${OLD}"]`) && await p.isVisible('#ab-cols .ab-old summary'));
    await snap('liste');
    await p.click('#ab-cols .ab-old summary'); await refresh(); php(`$h->touch();`); await refresh();
    check('sessions 1.274: ... stays unfolded when the board follows, with the branch it left', /fleet\/anki-export/.test(await p.innerText(`[data-ab="${OLD}"]`)));

    await p.click(`[data-ab="${ID}"]`); await p.waitForSelector('#ab-detail .ab-ev'); await idle(p); await p.waitForTimeout(100);
    check('sessions 1.274: a long conversation opens at its end', await left() <= 1, `${await left()} px left`);
    check('sessions 1.274: it says that it works, above the reply', /au travail depuis 4 min/i.test(await p.innerText('#ab-detail .ab-busy')), await p.innerText('#ab-detail .ab-busy'));
    const note = p.locator('#ab-detail .ab-task');
    check('sessions 1.274: a background task is one line, not words of yours', /Tâche en arrière-plan échouée/.test(await note.innerText()) && !/task-notification|exit code/.test(await thread()), await thread());
    await snap('conversation');
    await note.locator('summary').click();
    check('sessions 1.274: ... and unfolds to what ran', /exit code 126/.test(await note.innerText()));
    php(`$ev('PreToolUse',['tool_name'=>'Bash','tool_input'=>['command'=>'npm test']]);`); await refresh();
    check('sessions 1.274: ... what it runs now is shown, and the task stays unfolded', /npm test/.test(await p.innerText('#ab-detail .ab-busy')) && await note.evaluate(d => d.open));

    say('A first answer.'); await refresh();
    check('sessions 1.274: the conversation follows what is written', /A first answer/.test(await thread()) && await left() <= 1, `${await left()} px left`);
    await p.setViewportSize({ width: 412, height: 520 }); await p.waitForTimeout(150);
    check('sessions 1.274: ... and the keyboard that opens', await left() <= 1, `${await left()} px left`);
    await p.setViewportSize({ width: 412, height: 892 }); await p.waitForTimeout(150);

    await p.evaluate(() => { document.querySelector('#ab-detail .ab-thread').scrollTop = 200; }); await p.waitForTimeout(100);
    check('sessions 1.274: scrolled up, a button leads back to the end', /Aller à la fin/.test(await p.innerText('#ab-detail .ab-down')));
    say('A second answer.'); await refresh();
    const top = await p.evaluate(() => document.querySelector('#ab-detail .ab-thread').scrollTop);
    check('sessions 1.274: ... what comes does not move the reader, and is announced', top === 200 && /Nouveaux messages/.test(await p.innerText('#ab-detail .ab-down')), String(top));
    await snap('lecture');
    await p.click('#ab-detail .ab-down'); await p.waitForTimeout(100);
    check('sessions 1.274: ... the button goes there, and leaves', await left() <= 1 && await p.isHidden('#ab-detail .ab-down'));
    await p.evaluate(() => { document.querySelector('#ab-detail .ab-thread').scrollTop = 0; }); await p.waitForTimeout(100);
    await p.fill('#ab-reply', 'Merci, continue'); await p.click('#ab-detail [data-abact=send]'); await idle(p); await p.waitForTimeout(100);
    check('sessions 1.274: a reply sent is shown at once', /Merci, continue/.test(await thread()) && await left() <= 1, `${await left()} px left`);

    // 1.304.0: « let it go on alone » writes the words, where it stops selected; nothing leaves before Send
    await p.fill('#ab-reply', 'Option A.'); await p.click('#ab-detail [data-abact=alone]');
    const alone = await p.evaluate(() => { const r = document.querySelector('#ab-reply'); return { text: r.value, stop: r.value.slice(r.selectionStart, r.selectionEnd), focus: document.activeElement === r }; });
    check('sessions 1.304: the words are put in the reply box after yours, where it stops selected', /^Option A\.\nAvance seul jusqu’à la fin de ton plan\. Garde tes questions/.test(alone.text) && alone.stop === 'la fin de ton plan' && alone.focus, JSON.stringify(alone));
    check('sessions 1.304: ... and nothing is sent', !/Avance seul/.test(await thread()));
    await snap('laisser-avancer');
    await p.keyboard.type('la version 2'); await p.click('#ab-detail [data-abact=send]'); await idle(p); await p.waitForTimeout(100);
    check('sessions 1.304: ... until you do, with your stop', /Option A\.\s+Avance seul jusqu’à la version 2\. Garde/.test(await thread()), await thread());

    php(`$a->store->q("UPDATE agent_sessions SET updated = updated - 720 WHERE id = '${ID}'");$h->touch();`); await refresh();
    check('sessions 1.274: silent for long, it says since when', /dernier signe il y a 12 min/.test(await p.innerText('#ab-detail .ab-busy')) && await p.evaluate(() => document.querySelector('.ab-busy').classList.contains('silent')));
    php(`$ev('Stop',['last_assistant_message'=>'All done.']);`); await refresh();
    check('sessions 1.274: its turn over, the sign goes', await p.isHidden('#ab-detail .ab-busy'));
    check('sessions 1.274: nothing off the screen, no error', await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth) && errors.length === 0, errors.join(' | '));
  } finally {
    php(`$h->forget('${ID}');$h->forget('${OLD}');`);
    await ctx.close();
  }
};
