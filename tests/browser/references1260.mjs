// 1.260.0: the legal references of the open file. The button shows for someone the law concerns; the panel groups the answers of the
// (fake) sources, says what is found, missing or to check by hand, never "valid"; it follows the file and fits a phone.
import { spawn } from 'node:child_process';
import { mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { idle, track } from './flows.mjs';
import { answers, freePort, startWeb } from './server.mjs';

const BRIEF = `# Conclusions en réponse

Pour la société Exemple, demanderesse.

L'article 1240 du code civil oblige à réparer le dommage causé. Selon l'article 9999 du même code, la faute est présumée.
Le préavis est dû en application de l'article L. 1234-5 du code du travail.

La Cour de cassation l'a rappelé (Cass. soc., 15 mars 2022, n° 21-12.345 ; Cass. com., 3 mars 2020, n° 18-99.999).
Les données ont été traitées au mépris du RGPD et de la loi du 29 juillet 1881.
`;

export default async ({ browser, root, check }) => {
  const dir = mkdtempSync(join(tmpdir(), 'talixio-refs-')), procs = [];
  const fake = async name => { const port = await freePort(); procs.push(spawn('php', ['-S', `127.0.0.1:${port}`, join(root, `tests/fakes/${name}.php`)], { stdio: 'ignore' })); await answers(port); return `http://127.0.0.1:${port}`; };
  const piste = await fake('piste'), eu = await fake('eurlex'), port = await freePort();
  procs.push(startWeb(root, port, dir, { ...process.env, TALIXIO_DATA_DIR: dir, TALIXIO_PROVIDER: 'echo', TALIXIO_WEB_PASSWORD: 'pw', TALIXIO_NOTIFY: 'none', TALIXIO_TRADE: 'lawyer',
    TALIXIO_PISTE_TOKEN_URL: `${piste}/token`, TALIXIO_PISTE_API_BASE: piste, TALIXIO_EURLEX_CONTENT_BASE: eu, TALIXIO_EURLEX_SPARQL_URL: `${eu}/sparql`, TALIXIO_PISTE_CLIENT_ID: 'pcid', TALIXIO_PISTE_CLIENT_SECRET: 'psec' }));
  await answers(port);
  const shots = process.env.REFS_SHOTS;
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 1440, height: 900 }, deviceScaleFactor: shots ? 2 : 1, permissions: ['clipboard-read', 'clipboard-write'] });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = []; p.on('pageerror', e => errors.push(e.message));
  const snap = async n => { if (shots) await p.screenshot({ path: `${shots}/${n}.png` }); };
  const note = (name, content) => p.evaluate(async ([name, content]) => (await post('api/library/note', { folder: '/Affaire Exemple', name, content })).file.id, [name, content]);
  const open = async id => { await p.evaluate(id => openFile(id), id); await idle(p); };
  const group = v => p.$$eval(`#viewer-refs [data-verdict="${v}"] .vr-label`, l => l.map(e => e.textContent));
  const done = () => p.waitForSelector('#viewer-refs [data-vr=copy]', { timeout: 15000 });
  try {
    await p.goto(`http://127.0.0.1:${port}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])'); await p.waitForFunction(() => state.status && state.spaces?.length); await idle(p);
    const brief = await note('Conclusions.md', BRIEF), letter = await note('Lettre.md', '# Lettre\n\nBonjour.\n');
    await p.evaluate(() => { location.hash = '#library/Affaire Exemple'; }); await idle(p);
    await open(brief);
    check('references 1260: the reader has the button, in French', (await p.textContent('#viewer-refs-btn')).trim() === 'Vérifier les références juridiques');
    await snap('1-bouton');
    await p.click('#viewer-refs-btn'); await done();
    check('references 1260: what exists nowhere comes first, then what is to check by hand, then what is found',
      JSON.stringify([await group('missing'), await group('check'), await group('found')]) === JSON.stringify([['art. 9999, Code civil', 'Cour de cassation, 03/03/2020, n° 18-99.999'], ['loi du 29/07/1881'],
        ['art. 1240, Code civil', 'art. L. 1234-5, Code du travail', 'Cour de cassation, 15/03/2022, n° 21-12.345', 'règlement 2016/679']]) && (await p.$$eval('#viewer-refs .vr-group', g => g.map(e => e.dataset.verdict).join())) === 'missing,check,found',
      JSON.stringify([await group('missing'), await group('check'), await group('found'), await group('')]));
    const text = await p.innerText('#viewer-refs');
    check('references 1260: the panel says what "found" means, and never "valid"', /pas qu’il dit ce que le document lui fait dire/.test(text) && !/valide|valid\b|conforme/i.test(text) && /Aucun article de ce numéro/.test(text) && /7 références cherchées/.test(text), text);
    check('references 1260: a reference opens at its source, in another tab', await p.$eval('#viewer-refs [data-verdict=found] a', a => a.href.startsWith('https://www.legifrance.gouv.fr/codes/article_lc/') && a.target === '_blank'));
    await p.click('#viewer-refs [data-verdict=missing] summary');
    check('references 1260: the words of the document around it', /Selon l'article 9999 du même code, la faute est présumée/.test(await p.innerText('#viewer-refs [data-verdict=missing] q')));
    await snap('2-compte-rendu');
    await p.click('#viewer-refs [data-vr=copy]');
    const copied = await p.evaluate(() => navigator.clipboard.readText());
    check('references 1260: the report is copied as text', /^Références juridiques : Conclusions\.md/.test(copied) && /Introuvables à la source \(2\)\n- art\. 9999, Code civil · Aucun article/.test(copied) && /À vérifier à la main \(1\)/.test(copied), copied);

    await p.click('#viewer-assist-btn');
    check('references 1260: one panel beside the file: the assistant takes its place', await p.isVisible('#viewer-assist') && !await p.isVisible('#viewer-refs'));
    let calls = 0; p.on('request', r => { if (/\/references/.test(r.url())) calls++; });
    await p.click('#viewer-refs-btn');
    check('references 1260: opened again, the answers are still there, nothing is asked twice', !await p.isVisible('#viewer-assist') && (await group('found')).length === 4 && calls === 0, String(calls));
    await open(letter);
    check('references 1260: another file does not start a search by itself', !await p.isVisible('#viewer-refs') && calls === 0);
    await p.click('#viewer-refs-btn'); await p.waitForFunction(() => /Aucune référence juridique/.test(document.querySelector('#viewer-refs').textContent));
    check('references 1260: a document without a reference says so', !await p.isVisible('#viewer-refs [data-vr=copy]'));

    // a source that stops answering: what is known stays, the rest can be asked again
    let broken = true; await p.route('**/references/check', r => broken && ++calls > 2 ? r.fulfill({ status: 500, contentType: 'application/json', body: '{"error":"Panne"}' }) : r.continue());
    await open(brief); calls = 1; if (!await p.isVisible('#viewer-refs')) await p.click('#viewer-refs-btn');
    await p.click('#viewer-refs [data-vr=again]'); await p.waitForSelector('#viewer-refs .va-err');
    check('references 1260: an interrupted check says so and keeps what it knows', /Panne/.test(await p.textContent('#viewer-refs .va-err')) && (await group('')).length > 0 && !/Introuvables[^]*Pas encore cherchées[^]*Introuvables/.test(await p.innerText('#viewer-refs')));
    broken = false; await p.click('#viewer-refs [data-vr=go]'); await p.waitForFunction(() => !document.querySelector('#viewer-refs [data-verdict=""]') && document.querySelector('#viewer-refs [data-vr=again]'));
    check('references 1260: the others are looked up afterwards', (await group('missing')).length === 2 && !await p.$('#viewer-refs .va-err'));

    // the demonstration: made from Today, its draft holds two false references; taken away from the profession's card
    await p.evaluate(() => { fullViewer(false); ftabLeave(); location.hash = '#home'; }); await idle(p);
    await p.waitForSelector('#home-start [data-demo=open]'); await snap('4-aujourdhui');
    await p.click('#home-start [data-demo=open]'); await p.waitForFunction(() => lib.file?.name.startsWith('1 - ') && !document.querySelector('#viewer').hidden, null, { timeout: 15000 }); await idle(p);
    check('demo 1260: the made-up matter opens on what to read first, in its own space', await p.evaluate(() => spaceOf(state.space).name === 'Démonstration (affaire fictive)' && lib.file.folder === spaceOf(state.space).folder) && /Confidentiel/.test(await p.textContent('#viewer-status')));
    await snap('5-demonstration');
    await p.evaluate(async () => openFile((await api('api/library?folder=' + encodeURIComponent(lib.file.folder))).files.find(f => f.name.startsWith('5 - ')).id)); await p.waitForFunction(() => lib.file.name.startsWith('5 - ')); await idle(p);
    await p.click('#viewer-refs-btn'); await done();
    const demo = await group('missing');
    check('demo 1260: the two references false on purpose are not found', demo.includes('art. L. 1235-99, Code du travail') && demo.includes('Cour de cassation, 14/02/2019, n° 17-99.999'), JSON.stringify(demo));
    await snap('6-demonstration-references');
    await p.evaluate(() => { ftabLeave(); location.hash = '#settings/essentials'; }); await p.waitForSelector('#trade-card [data-demo=remove]', { state: 'attached' });
    p.once('dialog', d => d.accept());
    await p.evaluate(() => document.querySelector('#trade-card [data-demo=remove]').click());
    await p.waitForFunction(() => !document.querySelector('#trade-card [data-demo=remove]') && !state.spaces.some(s => /fictive/.test(s.name)), null, { timeout: 10000 });
    check('demo 1260: taken away, the assistant is back in General', await p.evaluate(() => state.space === 0));
    await p.evaluate(() => { location.hash = '#library/Affaire Exemple'; }); await idle(p); await open(brief); if (!await p.isVisible('#viewer-refs')) await p.click('#viewer-refs-btn');

    await p.setViewportSize({ width: 390, height: 844 }); await idle(p);
    const wide = await p.evaluate(() => { const b = document.querySelector('#viewer-refs').getBoundingClientRect(); return { w: Math.round(b.width), out: document.documentElement.scrollWidth - innerWidth, cut: [...document.querySelectorAll('#viewer-refs *')].filter(e => e.getClientRects().length && e.getBoundingClientRect().right > innerWidth + 1).length }; });
    check('references 1260: on a phone the panel takes the width, nothing is cut', wide.w >= 380 && wide.out <= 0 && wide.cut === 0, JSON.stringify(wide));
    await snap('3-telephone');
    await p.click('#viewer-refs [data-vr=close]');
    check('references 1260: closed, the document is back', !await p.isVisible('#viewer-refs') && await p.isVisible('#viewer-body'));

    const plain = await p.evaluate(async () => { await post('api/trade', { trade: '' }).catch(() => {}); state.status.law_check = false; refsRender(); return document.querySelector('#viewer-refs-btn').hidden; });
    check('references 1260: someone the law does not concern has no button', plain);
    check('references 1260: no error in the page', !errors.length, errors.join(' | '));
  } finally {
    await ctx.close(); procs.forEach(x => x.kill()); rmSync(dir, { recursive: true, force: true });
  }
};
