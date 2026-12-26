// 1.289.0: the professions whose spaces are client files (wealth adviser, accountant): their words, theme and first steps on a computer, every
// page on a phone, and their made-up client file.
import { idle, track } from './flows.mjs';
import { phonePages } from './phone1255.mjs';

const TRADES = [
  { id: 'wealth', name: 'Conseiller en gestion de patrimoine', skin: 'conseil', watch: 'Veille fiscale et patrimoniale', draft: '5 - Projet de synthèse.md', idea: /rendez-vous client/ },
  { id: 'accountant', name: 'Expert-comptable', skin: 'etude', watch: 'Veille fiscale et sociale', draft: '5 - Note de clôture.md', idea: /relance/ },
];

export default async ({ browser, base, check }) => {
  const shots = process.env.CLIENTS_SHOTS, big = { width: 1440, height: 900 };
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: big, deviceScaleFactor: shots ? 2 : 1 });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = []; p.on('pageerror', e => errors.push(e.message)); p.on('dialog', d => d.accept());
  const ready = async () => { await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await p.waitForFunction(() => state.status && state.spaces?.length); await idle(p); };
  const go = async h => { await p.evaluate(h => { location.hash = h; }, h); await idle(p); };
  const reloaded = async act => { await p.evaluate(() => { window.__old = 1; }); await act(); await p.waitForFunction(() => !window.__old, null, { timeout: 10000 }); await ready(); };
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await ready();
    for (const x of TRADES) {
      const say = `clients 1.289, ${x.id}: `, snap = async n => { if (shots) { await p.waitForTimeout(400); await p.screenshot({ path: `${shots}/${x.id}-${n}.png` }); } };
      await go('#settings/essentials'); await p.waitForSelector('#trade-form', { state: 'attached' });
      await p.evaluate(() => [...document.querySelectorAll('.set-sec[data-sec=essentials] .set-tabs .tab')].find(b => /Votre métier/.test(b.textContent)).click());
      const card = await p.locator(`#trade-form label:has([value=${x.id}])`).innerText();
      await p.check(`#trade-form [name=trade][value=${x.id}]`); await snap('choisir');
      await reloaded(() => p.click('#trade-form [type=submit]'));
      check(say + 'chosen by its name, with its theme and its words', card.startsWith(x.name) && await p.evaluate(x => document.documentElement.dataset.skin === x.skin && t('New space') === 'Nouveau dossier client' && t('AI watch') === x.watch, x), card);
      await go('#home'); await p.waitForSelector('#home-start [data-demo=open]'); await snap('aujourdhui');
      check(say + 'Today starts with their first steps', /Ouvrir votre premier dossier client/.test(await p.innerText('#home-start')));
      await p.click('#home-start [data-demo=open]');
      await p.waitForFunction(() => lib.file?.name.startsWith('1 - ') && !document.querySelector('#viewer').hidden, null, { timeout: 15000 }); await idle(p);
      check(say + 'the made-up client file opens on what to read first', await p.evaluate(() => spaceOf(state.space).name === 'Démonstration (client fictif)' && lib.file.folder === spaceOf(state.space).folder)); await snap('demonstration');
      await p.evaluate(async name => openFile((await api('api/library?folder=' + encodeURIComponent(lib.folder))).files.find(f => f.name === name).id), x.draft); await idle(p);
      check(say + 'its draft can have its references checked', (await p.textContent('#viewer-refs-btn')).trim() === 'Vérifier les références juridiques'); await snap('document');
      await p.evaluate(() => ftabLeave()); await go('#chat'); await snap('accueil');
      check(say + 'the empty conversation of a client file proposes what they do', x.idea.test(await p.innerText('#view-chat')));
      await p.setViewportSize({ width: 390, height: 844 });
      const bad = await phonePages(p, go, snap);
      check(say + 'on a phone every page fits and none says « espace »', bad.length === 0, bad.join(' | '));
      await go('#chat');
      check(say + 'a long name of client file stops before its level', await p.evaluate(() => document.querySelector('#chat-title').getBoundingClientRect().right <= document.querySelector('#privacy-badge').getBoundingClientRect().left));
      await go('#tasks'); check(say + 'the ideas of automations are not a webmaster\'s', !/mon site/.test(await p.innerText('#view-tasks')));
      await p.setViewportSize(big);
      await p.evaluate(() => post('api/trade/demo', { remove: 1 })); await p.reload(); await ready();
    }
    check('clients 1.289: no error on the page', errors.length === 0, errors.join(' | '));
  } finally {
    await p.evaluate(async () => { try { await post('api/trade/demo', { remove: 1 }); await post('api/trade', { trade: '', off: [] }); } catch { /* the page is gone */ } }).catch(() => {});
    await ctx.close();
  }
};
