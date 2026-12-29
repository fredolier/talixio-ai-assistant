// 1.278.0: a proposed answer says where it comes from; the priority behind it is forgotten from the card, or kept when the
// assistant set it aside, and Autonomy shows what was set aside.
import { execFileSync } from 'node:child_process';
import { join } from 'node:path';
import { idle, track } from './flows.mjs';

const ID = 'claude-code:s1278';
export default async ({ browser, base, check, root, data }) => {
  const SHOTS = process.env.SESSION_SHOTS;
  const php = code => execFileSync('php', ['-r', `require '${join(root, 'src/autoload.php')}';$a=\\Talixio\\App::fromEnv();$h=$a->agentHub();$p=$a->pilot();`
    + `$ev=fn($k,$m=[],$s='s1278',$c='/w/cards')=>$h->event($m+['session_id'=>$s,'hook_event_name'=>$k,'cwd'=>$c],'laptop');`
    + `$read=function($r) use($a,$p){\\Talixio\\Pilot::$model=fn()=>json_encode($r+['kind'=>'answer','level'=>'L4','confidence'=>0.84]);$p->decideBoard($a->store->q("SELECT * FROM agent_sessions WHERE id='${ID}'")->fetch());$a->agentHub()->touch();};` + code],
  { env: { ...process.env, TALIXIO_DATA_DIR: data, TALIXIO_STORE: join(data, 'store'), TALIXIO_PROVIDER: 'echo', TALIXIO_WEB_PASSWORD: 'pw', TALIXIO_NOTIFY: 'none' } }).toString();
  php(`$p->setPolicy(['priorities'=>['La refonte de la boutique passe d’abord','Puis les cartes']]);
    $ev('UserPromptSubmit',['prompt'=>'Refais les écrans, étape par étape']);$ev('Stop',['last_assistant_message'=>'P2 est fini. Je continue avec P4 ?']);
    $read(['summary'=>'P2 est terminé ; l’agent propose P4.','answer'=>'Pause : la boutique passe d’abord.','rationale'=>'La priorité donnée à la boutique prime.','sources'=>['P1','T1']]);`);
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 412, height: 892 }, hasTouch: true, isMobile: true, deviceScaleFactor: SHOTS ? 2 : 1 });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = []; p.on('pageerror', e => errors.push(e.message));
  const snap = async n => { if (SHOTS) { await p.waitForTimeout(400); await p.screenshot({ path: `${SHOTS}/${n}.png` }); } };
  const refresh = async () => { await p.evaluate(() => { AB.rev = -1; return abRefresh(); }); await idle(p); await p.waitForTimeout(60); };
  const asked = []; p.on('dialog', d => { asked.push(d.message()); d.accept(); });
  try {
    await p.goto(`${base}/#agents`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 });
await p.waitForSelector(`[data-ab="${ID}"]`, { timeout: 8000 }); await idle(p);
    await p.click(`[data-ab="${ID}"]`); await p.waitForSelector('#ab-detail .ab-more-sug'); await idle(p);
    check('sources 1.326: under a yes or no, what the assistant would answer is folded, its words in sight', /répondrait\s*:\s+Pause : la boutique/.test(await p.innerText('#ab-detail .ab-more-sug summary')) && !await p.isVisible('#ab-detail .ab-src'));
    await p.click('#ab-detail .ab-more-sug summary'); await p.waitForSelector('#ab-detail .ab-src');
    const card = () => p.innerText('#ab-detail .ab-src');
    check('sources 1.278: the answer says the priority and the task it comes from', /Vient de/.test(await card()) && /Vos priorités.*La refonte de la boutique/s.test(await card()) && /demandé à cette session/.test(await card()), await card());
    check('sources 1.278: the priority can be forgotten, the task cannot', await p.locator('#ab-detail [data-source-act=forget]').count() === 1 && await p.locator('#ab-detail [data-source-act=keep]').count() === 0);
    check('sources 1.278: nothing is wider than the phone', await p.evaluate(() => { const d = document.querySelector('#ab-detail .ab-sug'); return d.scrollWidth <= d.clientWidth + 1; }));
    await snap('vient-de');

    // your later words set it aside
    php(`$f=$a->cfg->dataDir.'/pilot.json';$s=json_decode(file_get_contents($f),true);foreach($s['dated'] as &$t)$t-=86400;unset($t);file_put_contents($f,json_encode($s));
      $h->command('${ID}','reply','La boutique est finie, n’en tiens plus compte. Go pour P4');$ev('Stop',['last_assistant_message'=>'P4 est fini. Je lance P5 ?']);
      $read(['summary'=>'P4 est terminé ; l’agent propose P5.','answer'=>'Go pour P5.','rationale'=>'Vous avez demandé de continuer.','sources'=>['U1'],'dropped'=>[['id'=>'P1','by'=>'U1']]]);`);
    await refresh();
    check('sources 1.278: a priority your words set aside is said, with these words', /Mis de côté.*La boutique est finie/s.test(await card()) && /Ce que vous avez dit récemment/.test(await card()), await card());
    await snap('mis-de-cote');
    await p.evaluate(() => { $('#ab-auto-btn').click(); }); await p.waitForSelector('#pl-auto .ab-src'); await idle(p);
    check('sources 1.278: Autonomy shows it too', /mis de côté par ce que vous avez dit/i.test(await p.innerText('#pl-auto')));
    await p.click('#pl-auto [data-source-act=keep]'); await p.waitForSelector('#pl-auto .ab-src', { state: 'detached' }); await idle(p);
    check('sources 1.278: « It still counts » keeps it in the list', /La refonte de la boutique/.test(await p.inputValue('#pa-pr')) && asked.length === 0);

    php(`$read(['summary'=>'P4 est terminé.','answer'=>'Pause.','sources'=>['P1']]);`);
    await p.evaluate(id => abOpen(id), ID); await p.waitForSelector('#ab-detail .ab-src'); await idle(p);
    await p.click('#ab-detail [data-source-act=forget]'); await p.waitForSelector('#ab-detail .ab-sug', { state: 'detached' }); await idle(p);
    const left = await p.evaluate(() => api('api/pilot').then(r => r.priorities));
    check('sources 1.278: Forget asks, removes the priority and the answer that rested on it', asked.length === 1 && /La refonte de la boutique/.test(asked[0]) && left.length === 1 && left[0] === 'Puis les cartes', JSON.stringify([asked, left]));
    check('sources 1.278: no error in the page', errors.length === 0, errors.join(' | '));
  } finally {
    php(`$p->setPolicy(['priorities'=>'']);$h->forget('${ID}');`);
    await ctx.close();
  }
};
