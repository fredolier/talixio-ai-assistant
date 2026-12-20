// 1.225.0: lot 5 of docs/design/talia/presence.md. On a big screen, Talia's screen in three zones: the presence on the
// left (the light at 200 px, never moving), the answer's cards side by side in the middle, « For you » as a column on the
// right. Her small light on every other view but the chat: her state, a touch speaks, a dot when an answer waits.
import { idle, track } from './flows.mjs';

const login = async p => {
  await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
  if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
  await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
};

export default async ({ browser, base, check }) => {
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 1440, height: 900 } });
  await ctx.addInitScript(track);
  const p = await ctx.newPage();
  try {
    await p.goto(`${base}/`); await login(p);
    await p.route('**/api/talia/todo', r => r.fulfill({ contentType: 'application/json', body: JSON.stringify({ items: [] }) }));
    await p.evaluate(() => { location.hash = '#talia'; }); await idle(p);
    const wide = await p.evaluate(() => {
      taliaShow('le parc et les failles');
      const text = 'Deux cartes.';
      taliaCard('Talia', null, '<div class="md"><p>Le parc</p></div>', 'talia-answer', { text });
      taliaCard('Failles', null, '<p>3 failles</p>', '');
      const r = s => document.querySelector(s).getBoundingClientRect();
      const cards = [...document.querySelectorAll('#talia-results .talia-turn > .talia-card')].map(c => ({ top: c.offsetTop, left: c.offsetLeft, right: c.offsetLeft + c.offsetWidth }));
      return { grid: getComputedStyle(document.querySelector('#view-talia')).display, orbW: document.querySelector('#talia-orb').offsetWidth,
        inStage: !!document.querySelector('.talia-stage #talia-orb'), presR: r('.talia-pres').right, canvasL: r('.talia-canvas').left,
        side: cards.length === 2 && Math.abs(cards[0].top - cards[1].top) < 2 && cards[1].left > cards[0].right, sub: getComputedStyle(document.querySelector('#talia-sub')).fontSize };
    });
    check('wide 1.225: on a big screen, three zones: the presence on the left, the canvas in the middle', wide.grid === 'grid' && wide.presR <= wide.canvasL, JSON.stringify(wide));
    check('wide 1.225: the light is 200 px and never moves (it stays in the presence when an answer comes)', wide.orbW === 200 && wide.inStage, JSON.stringify(wide));
    check('wide 1.225: an answer\'s cards side by side, Talia\'s sentence at 24 px', wide.side && wide.sub === '24px', JSON.stringify(wide));
    await p.click('#talia-todo'); await p.waitForSelector('#talia-list:not([hidden])');
    const col = await p.evaluate(() => ({ list: document.querySelector('#talia-list').getBoundingClientRect().left, canvas: document.querySelector('.talia-canvas').getBoundingClientRect().right }));
    check('wide 1.225: « À toi » opens as a column on the right', col.list >= col.canvas, JSON.stringify(col));
    await p.click('#talia-list-close');
    await p.evaluate(() => taliaTidy(true));

    // the small light elsewhere
    const vis = () => p.evaluate(() => !document.querySelector('#talia-mini').hidden && document.querySelector('#talia-mini').getClientRects().length > 0);
    check('wide 1.225: no small light on Talia\'s own screen', !(await vis()));
    await p.evaluate(() => { location.hash = '#chat'; }); await idle(p);
    check('wide 1.225: none in the chat (it has its own microphone)', !(await vis()));
    await p.evaluate(() => { location.hash = '#tasks'; }); await idle(p);
    check('wide 1.225: the small light on the other views', await vis());
    const mini = await p.evaluate(() => { taliaSet('pense'); const a = document.querySelector('#talia-mini').dataset.state; taliaSet('veille');
      const label = document.querySelector('#talia-mini').getAttribute('aria-label'), w = document.querySelector('#talia-mini').offsetWidth;
      taliaShow('quel temps ?'); taliaCard('Talia', null, '<p>Beau.</p>', 'talia-answer', { text: 'Beau.' }); taliaSet('veille');
      return { a, label, w, dot: !document.querySelector('#talia-mini .talia-mini-dot').hidden }; });
    check('wide 1.225: the small light shows Talia\'s state, is named, touch-sized, and a dot says an answer waits on her screen',
      mini.a === 'pense' && mini.label === 'Parler à Talia' && mini.w >= 40 && mini.dot, JSON.stringify(mini));
    await p.click('#talia-mini'); await idle(p);
    check('wide 1.225: with the dot, a touch at rest opens Talia\'s screen, and the dot goes', await p.evaluate(() => location.hash === '#talia' && document.querySelector('#talia-mini .talia-mini-dot').hidden));
    await p.evaluate(() => taliaTidy(true));

    // the phone keeps its layout: the light in the middle, the dock last
    await p.setViewportSize({ width: 390, height: 844 }); await p.waitForTimeout(200);
    const phone = await p.evaluate(() => ({ display: getComputedStyle(document.querySelector('.talia-pres')).display, orbW: document.querySelector('#talia-orb').offsetWidth,
      dockBelow: document.querySelector('.talia-dock').getBoundingClientRect().top >= document.querySelector('.talia-stage').getBoundingClientRect().bottom }));
    check('wide 1.225: on a phone, nothing changes: the wrappers vanish, the light at 144 px, the dock under it', phone.display === 'contents' && phone.orbW === 144 && phone.dockBelow, JSON.stringify(phone));
  } finally { await ctx.close(); }
};
