// 1.220.0: Talia's new presence (the design team's lot 1, docs/design/talia/presence.md): an empty screen, a light whose
// colour says who speaks, the settings in a sheet, « For you » and « Objectives » under the thumb, dark by default.
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check }) => {
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 390, height: 844 }, colorScheme: 'light' });
  await ctx.addInitScript(track);
  const p = await ctx.newPage();
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    await p.evaluate(() => { location.hash = '#talia'; }); await idle(p);
    const main = await p.evaluate(() => {
      const vis = e => !!e && e.getClientRects().length > 0;
      const v = document.querySelector('#view-talia');
      return { boxes: [...v.querySelectorAll('input[type=checkbox]')].filter(vis).length, check: vis(document.querySelector('#talia-check')),
        title: !!v.querySelector('.page-head'), state: document.querySelector('#talia-state').textContent,
        theme: document.documentElement.dataset.theme || '', page: getComputedStyle(document.body).backgroundColor,
        gear: vis(document.querySelector('#talia-settings svg.i')), todo: document.querySelector('#talia-todo').textContent.trim(), goals: document.querySelector('#talia-goals').textContent.trim(),
        halo: vis(document.querySelector('#talia-orb .talia-halo')) };
    });
    check('presence 1.220: nothing to read or tick on the screen: no title, no checkbox, no « Check Talia », one line in French',
      main.boxes === 0 && !main.check && !main.title && main.state === 'Dis « Talia », ou touche la lumière.', JSON.stringify(main));
    check('presence 1.220: dark by default on Talia\'s screen, even with a light system (a light shows in the dark)', main.theme === 'dark' && /^rgb\((\d|[1-3]\d), /.test(main.page), JSON.stringify(main));
    await p.evaluate(() => { location.hash = '#chat'; });
    await p.waitForTimeout(200);
    const away = await p.evaluate(() => document.documentElement.dataset.theme || '');
    check('presence 1.220: leaving Talia gives the chosen theme back (here the system\'s)', away === '', away);
    await p.evaluate(() => { location.hash = '#talia'; });
    await p.waitForTimeout(200);
    check('presence 1.220: the light has its halo, the gear its icon, the dock « À toi » and « Objectifs »', main.halo && main.gear && /À toi/.test(main.todo) && /Objectifs/.test(main.goals), JSON.stringify(main));

    await p.click('#talia-settings');
    const sheet = await p.evaluate(() => {
      const s = document.querySelector('#talia-sheet'), r = s.getBoundingClientRect();
      return { open: !s.hidden, expanded: document.querySelector('#talia-settings').getAttribute('aria-expanded'), bottom: Math.round(r.bottom), h: innerHeight,
        groups: [...s.querySelectorAll('h4')].map(h => h.textContent).join('|'), loop: document.querySelector('#talia-loop').checked, focus: document.activeElement?.id };
    });
    check('presence 1.220: the gear opens the settings, a sheet from the bottom on a phone, in four groups, hands-free still on',
      sheet.open && sheet.expanded === 'true' && sheet.bottom === sheet.h && sheet.groups === 'Ma façon de parler|Situations|Mes appareils|Diagnostic' && sheet.loop && sheet.focus === 'talia-sheet-close', JSON.stringify(sheet));
    await p.keyboard.press('Escape');
    check('presence 1.220: Escape closes it and gives the focus back to the gear', await p.evaluate(() => document.querySelector('#talia-sheet').hidden && document.activeElement?.id === 'talia-settings'));

    // first time: « Talia on your phone and your PC » under the orb; « Later » puts it in the settings, for good
    await p.waitForSelector('#talia-first #talia-get:not([hidden])', { timeout: 10000 });
    await p.click('#talia-get-later');
    check('presence 1.220: « Later » moves the install card into « My devices »', await p.evaluate(() => !!document.querySelector('#talia-devices #talia-get') && !document.querySelector('#talia-first #talia-get')));
    await p.reload(); await idle(p); await p.evaluate(() => { location.hash = '#talia'; }); await idle(p);
    check('presence 1.220: and it stays there', await p.evaluate(() => !!document.querySelector('#talia-devices #talia-get')));

    // the ring follows the microphone's real level; the colour is yours while you speak
    await p.evaluate(() => { const o = document.querySelector('#talia-orb'); o.dataset.state = 'ecoute'; o.style.setProperty('--talia-level', '1'); });
    await p.waitForTimeout(300); // the ring's own 80 ms transition
    const ring = await p.evaluate(() => {
      const o = document.querySelector('#talia-orb');
      const c = getComputedStyle(o.querySelector('.talia-core')).backgroundImage, tr = getComputedStyle(o.querySelector('.talia-ring')).transform;
      o.dataset.state = 'veille'; o.style.removeProperty('--talia-level');
      return { c, tr };
    });
    check('presence 1.220: listening, the light takes the text colour and the ring grows with the level', /250, 250, 250/.test(ring.c) && /matrix\(1\.4/.test(ring.tr), JSON.stringify(ring));

    // 1.224.0: « Objectifs » opens Talia's own list; its « Tout dans Pilotage » opens Pilotage on its objectives
    await p.click('#talia-goals'); await p.waitForSelector('#talia-list:not([hidden])');
    await p.click('#talia-list-all'); await idle(p);
    check('presence 1.220: « Objectifs » leads to Pilotage on its objectives', await p.evaluate(() => location.hash === '#pilotage' && document.querySelector('.ptab[data-ptab=chantiers]')?.getAttribute('aria-selected') === 'true'));
  } finally { await ctx.close(); }
};
