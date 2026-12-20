// 1.222.0: Talia's answers one at a time (lot 2 of docs/design/talia/presence.md): the cards come up while the light steps
// aside into the dock; at rest the answer leaves for the day's thread, unless touched or waiting for a decision; a table
// shows five rows then « and N more »; the thread opens from « Earlier today » and closes with Escape.
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check }) => {
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 390, height: 844 } });
  await ctx.addInitScript(track);
  await ctx.addInitScript(() => { window.TALIXIO_TIDY_MS = 400; try { localStorage.removeItem('taliaThread'); } catch {} });
  const p = await ctx.newPage();
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    await p.evaluate(() => { location.hash = '#talia'; }); await idle(p);
    const rest = await p.evaluate(() => ({ stage: !!document.querySelector('.talia-stage #talia-orb'), before: document.querySelector('#talia-before').hidden }));
    check('turns 1.222: at rest the light is in the middle, and no « Earlier today » before any answer', rest.stage && rest.before, JSON.stringify(rest));

    const table = '```card\n' + JSON.stringify({ type: 'table', title: 'Factures', columns: ['Client', '€'], rows: [1, 2, 3, 4, 5, 6, 7, 8].map(i => ['C' + i, i * 100]) }) + '\n```';
    const shown = await p.evaluate(text => {
      taliaSet('pense'); taliaShow('qui me doit de l\'argent ?');
      taliaCard('Talia', null, `<div class="no-i18n md">${md(text)}</div>`, 'talia-answer', { text });
      taliaSet('parle');
      const tb = document.querySelector('#talia-results .mdcard-table tbody');
      return { dock: !!document.querySelector('.talia-dock #talia-orb'), showing: document.querySelector('#view-talia').classList.contains('showing'),
        turns: document.querySelectorAll('#talia-results .talia-turn').length, rows: [...tb.rows].filter(r => !r.hidden).length,
        more: document.querySelector('#talia-results .talia-more')?.textContent, w: document.querySelector('#talia-orb').offsetWidth };
    }, 'Trois factures en retard.\n\n' + table);
    check('turns 1.222: an answer comes up as one card while the light steps aside into the dock, small (64 px)',
      shown.dock && shown.showing && shown.turns === 1 && Math.round(shown.w) === 64, JSON.stringify(shown));
    check('turns 1.222: a table shows five rows, then « Et 3 de plus » that unfolds', shown.rows === 5 && shown.more === 'Et 3 de plus', JSON.stringify(shown));
    await p.click('#talia-results .talia-more');
    check('turns 1.222: « and N more » unfolds the rest', await p.evaluate(() => [...document.querySelectorAll('#talia-results tbody tr')].every(r => !r.hidden)));

    // touched, it stays; at rest untouched, it leaves for the thread
    await p.evaluate(() => taliaSet('veille')); await p.waitForTimeout(800);
    check('turns 1.222: an answer you touched stays at rest', await p.evaluate(() => document.querySelectorAll('#talia-results .talia-turn').length === 1));
    const second = await p.evaluate(() => {
      taliaShow('quel temps ?'); taliaCard('Talia', null, '<div class="no-i18n md"><p>Beau.</p></div>', 'talia-answer', { text: 'Beau.' });
      return { turns: document.querySelectorAll('#talia-results .talia-turn').length, n: document.querySelector('#talia-before').textContent };
    });
    check('turns 1.222: one answer at a time: the one before goes to the thread', second.turns === 1 && second.n === 'Plus tôt aujourd\'hui (1)', JSON.stringify(second));
    await p.evaluate(() => taliaSet('veille')); await p.waitForTimeout(900);
    const tidy = await p.evaluate(() => ({ turns: document.querySelectorAll('#talia-results .talia-turn').length, stage: !!document.querySelector('.talia-stage #talia-orb'),
      showing: document.querySelector('#view-talia').classList.contains('showing'), n: document.querySelector('#talia-before').textContent }));
    check('turns 1.222: at rest, untouched, the answer leaves for the thread and the light takes the middle again',
      tidy.turns === 0 && tidy.stage && !tidy.showing && tidy.n === 'Plus tôt aujourd\'hui (2)', JSON.stringify(tidy));

    // a decision waiting keeps its card
    await p.evaluate(() => { taliaShow('envoie le devis'); taliaCard('Talia', null, '<p>?</p>', 'talia-answer', { text: '?' }); talia.shown.held = true; taliaSet('veille'); });
    await p.waitForTimeout(800);
    check('turns 1.222: an answer waiting for a decision stays', await p.evaluate(() => document.querySelectorAll('#talia-results .talia-turn').length === 1));

    await p.click('#talia-before');
    const thread = await p.evaluate(() => ({ open: !document.querySelector('#talia-thread').hidden, items: document.querySelectorAll('#talia-thread .talia-past').length,
      first: document.querySelector('#talia-thread .talia-past-said')?.textContent, table: !!document.querySelector('#talia-thread .mdcard-table'),
      focus: document.activeElement?.id, head: document.querySelector('#talia-thread h3').textContent }));
    check('turns 1.222: « Earlier today » opens the day\'s thread, newest first, the cards drawn again',
      thread.open && thread.items === 2 && /quel temps/.test(thread.first) && thread.table && thread.focus === 'talia-thread-h' && thread.head === 'Aujourd\'hui', JSON.stringify(thread));
    await p.keyboard.press('Escape');
    const closed = await p.evaluate(() => ({ hidden: document.querySelector('#talia-thread').hidden, focus: document.activeElement?.id }));
    check('turns 1.222: Escape closes the thread and gives the focus back', closed.hidden && closed.focus === 'talia-before', JSON.stringify(closed));
    const yesterday = await p.evaluate(() => { localStorage.setItem('taliaThread', JSON.stringify({ day: '2000-01-01', items: [{ at: 1, said: 'x', parts: [{ text: 'y' }] }] })); taliaBefore(); return document.querySelector('#talia-before').hidden; });
    check('turns 1.222: the thread keeps today only', yesterday);
  } finally { await ctx.close(); }
};
