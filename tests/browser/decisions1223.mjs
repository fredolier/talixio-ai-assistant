// 1.223.0: Talia's readable decisions (lot 3 of docs/design/talia/presence.md): the decision card writes how to say yes
// (never a class letter) and names the action on its button; in the app only, no approve button; the ten seconds after
// a « oui » show as a bar emptying, then « C'est parti. », or what « stop » cut; « silence » and « répète ».
import { idle, track } from './flows.mjs';

export default async ({ browser, base, check }) => {
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 390, height: 844 } });
  await ctx.addInitScript(track);
  const p = await ctx.newPage();
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    await p.evaluate(() => { location.hash = '#talia'; }); await idle(p);

    const cards = await p.evaluate(() => {
      const out = {};
      for (const how of ['a', 'b', 'c']) {
        taliaShow('lis-moi la demande');
        const card = taliaCard('Talia', null, '<p>Demande 7.</p>', 'talia-answer');
        taliaDecision(card, { id: 7, what: 'Send an email to paul@example.com: Devis', detail: 'Bonjour Paul, voici le devis.', how, hold: 10 });
        const d = card.querySelector('.talia-decide');
        out[how] = { how: d.querySelector('.talia-how').textContent, what: d.querySelector('.talia-what').textContent, detail: d.querySelector('.talia-detail').textContent,
          approve: d.querySelector('[data-d=approve]')?.textContent || null, open: d.querySelector('a.btn')?.textContent || null,
          letter: /\b[ABC]\b/.test(d.textContent), h: Math.round(d.querySelector('.talia-confirm .btn').getBoundingClientRect().height) };
      }
      return out;
    });
    check('decisions 1.223: the card writes how to say yes (a: « Dis oui · annulable 10 s »), what, what leaves, and a button naming the action',
      cards.a.how === 'Dis oui · annulable 10 s' && cards.a.what.startsWith('Send an email') && /voici le devis/.test(cards.a.detail) && cards.a.approve === 'Oui : Send an email to paul@example.com: Devis' && cards.a.h >= 40, JSON.stringify(cards.a));
    check('decisions 1.223: a request that leaves the server: « Dis oui, puis touche la carte »', cards.b.how === 'Dis oui, puis touche la carte' && !!cards.b.approve, JSON.stringify(cards.b));
    check('decisions 1.223: in the app only: no approve button, « Ouvrir dans l\'appli »', cards.c.how === 'Dans l\'appli seulement' && cards.c.approve === null && cards.c.open === 'Ouvrir dans l\'appli', JSON.stringify(cards.c));
    check('decisions 1.223: no class letter on any card', !cards.a.letter && !cards.b.letter && !cards.c.letter, JSON.stringify(cards));

    // the ten seconds: a bar that empties, then « C'est parti. »
    const until = () => Date.now() / 1000 + 1.5;
    await p.route('**/api/approvals', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify({ approvals: [], held: [{ id: 8, summary: 'Send an email to paul@example.com: Devis', hold_until: until() }] }) }));
    await p.evaluate(async () => { taliaShow('oui'); taliaCard('Talia', null, '<p>Validé.</p>', 'talia-answer'); await taliaHeld(); });
    const ring = await p.evaluate(() => { const c = document.querySelector('.talia-held'); return { bar: !!c.querySelector('.talia-hold i'), anim: getComputedStyle(c.querySelector('.talia-hold i')).animationName,
      say: c.querySelector('.talia-hold-say').textContent, cancel: c.querySelector('.talia-confirm button')?.textContent, held: talia.shown.held }; });
    check('decisions 1.223: after a « oui », the ten seconds show: a bar emptying, « Dites « stop » pour annuler. », a Cancel button, the card held',
      ring.bar && ring.anim === 'talia-hold' && /stop/.test(ring.say) && ring.cancel === 'Annuler' && ring.held, JSON.stringify(ring));
    await p.waitForTimeout(1900);
    const gone = await p.evaluate(() => ({ say: document.querySelector('.talia-held .talia-hold-say').textContent, bar: !!document.querySelector('.talia-held .talia-hold') }));
    check('decisions 1.223: the time up, « C\'est parti. » and the bar goes', gone.say === 'C\'est parti.' && !gone.bar, JSON.stringify(gone));

    // stopped: the card says what was cut
    await p.route('**/api/talia/stop', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify({ stopped: [8], gone: [], say: 'Arrêté : le devis. Rien n\'est parti.' }) }));
    await p.evaluate(async () => { taliaShow('oui'); taliaCard('Talia', null, '<p>Validé.</p>', 'talia-answer'); await taliaHeld(); });
    await p.click('.talia-held .talia-confirm button');
    await p.waitForFunction(() => /Rien n'est parti/.test(document.querySelector('.talia-held .talia-hold-say').textContent), null, { timeout: 5000 });
    check('decisions 1.223: Cancel stops it, and the card says nothing went out', !(await p.$('.talia-held .talia-hold')));
    await p.unroute('**/api/approvals'); await p.unroute('**/api/talia/stop');

    const words = await p.evaluate(() => ({ silence: ['silence', 'chut', 'Talia, tais-toi.'].every(taliaIsSilence), notSilence: !taliaIsSilence('un peu de silence dans la salle'),
      repeat: ['répète', 'Redis-le', 'tu peux répéter ?'].every(taliaIsRepeat), notRepeat: !taliaIsRepeat('répète après moi la liste'), stop: !taliaIsStop('silence') }));
    check('decisions 1.223: « silence » and « répète » are words said alone, and « silence » is not « stop »', Object.values(words).every(Boolean), JSON.stringify(words));
  } finally { await ctx.close(); }
};
