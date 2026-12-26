// 1.75.0 (redesign D3, docs/design/redesign/tech-components.md §5-6): the shell:
// a sidebar in groups at 1280 px and more, icons only from 761 to 1279 px, a bar of five at the bottom up to 760 px.
// Every entry is reachable and opens its view, nothing overflows, the menus open inside the window, the targets are
// 40 px or more on a phone, the focus shows. 1.88.0 (D15b): the old rail and its reference (rail-old.json) are gone.
import { idle } from './flows.mjs';

export default async ({ page, base, check }) => {
  // ---- at the three widths of the socle (docs/design/redesign/maquettes/socle/README.md) ----
  const views = ['inbox', 'chat', 'notifications', 'board', 'library', 'tasks', 'mail', 'people', 'apps', 'memory', 'settings', 'activity', 'privacy', 'pilotage'];
  for (const w of [1440, 1024, 390]) {
    await page.setViewportSize({ width: w, height: w === 390 ? 844 : 900 });
    await page.goto(`${base}/?w=${w}#chat`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 });
    await page.waitForFunction(() => document.getElementById('i-inbox'), null, { timeout: 10000 }); await idle(page);
    const shape = await page.evaluate(() => {
      const vis = e => !!e && e.getClientRects().length > 0 && getComputedStyle(e).visibility !== 'hidden';
      const entries = [...document.querySelectorAll('.rail a[data-view]')].filter(a => !a.closest('#more-sheet') && vis(a));
      return { ui: document.documentElement.classList.contains('ui-next') ? 'flag' : 'one', rail: Math.round(document.querySelector('.rail').getBoundingClientRect().width),
        entries: entries.map(a => a.dataset.view), labels: [...document.querySelectorAll('.rail .nav-label')].filter(vis).length,
        textShown: entries.filter(a => vis(a.querySelector('span:not(.rail-badge)'))).length,
        named: entries.filter(a => (a.getAttribute('aria-label') || '').trim()).length,
        sprite: entries.filter(a => a.querySelector('svg.i use')?.getAttribute('href')?.startsWith('#i-') && vis(a.querySelector('svg.i'))).length,
        oldIcon: entries.filter(a => vis(a.querySelector('svg:not(.i)'))).length, more: vis(document.querySelector('#more-btn')) };
    });
    check(`shell ${w}: no ui-next class on the page (D15b)`, shape.ui === 'one', JSON.stringify(shape));
    check(`shell next ${w}: each entry shows its Lucide icon, not the old drawing`, shape.entries.length > 0 && shape.sprite === shape.entries.length && shape.oldIcon === 0, JSON.stringify(shape));
    if (w === 1440) {
      check('shell next 1440: a sidebar of 248 px, its entries in labelled groups, every view an entry of its own, no More',
        shape.rail === 248 && shape.labels >= 3 && views.every(v => shape.entries.includes(v)) && shape.textShown === shape.entries.length && !shape.more, JSON.stringify(shape));
    } else if (w === 1024) {
      check('shell next 1024: icons only, 64 px, no group label, each entry named for screen readers and tooltips',
        shape.rail === 64 && shape.labels === 0 && shape.textShown === 0 && shape.named === shape.entries.length && views.every(v => shape.entries.includes(v)) && !shape.more, JSON.stringify(shape));
    } else {
      // D6: To handle takes Notifications' place in the bar (ux-architecture.md §3.5); Notifications is in More
      check('shell next 390: a bottom bar of five: Chat, Projects, To handle, Files, More (1.279.0)', JSON.stringify(shape.entries.slice().sort()) === JSON.stringify(['chat', 'inbox', 'library', 'projects']) && shape.more
        && shape.textShown === 4, JSON.stringify(shape));
      const bar = await page.evaluate(() => {
        const items = [...document.querySelectorAll('.rail a[data-view], #more-btn')].filter(a => !a.closest('#more-sheet') && a.getClientRects().length);
        const rs = items.map(a => a.getBoundingClientRect());
        return { n: items.length, small: items.filter((a, i) => rs[i].height < 40 || rs[i].width < 40).map(a => a.dataset.view || a.id),
          row: new Set(rs.map(r => Math.round(r.top))).size, bottom: Math.round(Math.max(...rs.map(r => r.bottom))), h: innerHeight,
          order: items.slice().sort((a, b) => a.getBoundingClientRect().left - b.getBoundingClientRect().left).map(a => a.dataset.view || a.id) };
      });
      check('shell next 390: the five sit in one row at the bottom, in that order, each 40 px or more (U28)',
        bar.n === 5 && bar.small.length === 0 && bar.row === 1 && bar.bottom === bar.h && JSON.stringify(bar.order) === JSON.stringify(['chat', 'projects', 'inbox', 'library', 'more-btn']), JSON.stringify(bar));
    }

    // every view is reachable: from its entry, or from More; it opens that view; nothing overflows sideways
    const miss = [], wrong = [], wide = [];
    for (const v of views) {
      const direct = await page.$(`.rail a[data-view=${v}]:not(#more-sheet a)`);
      if (direct && await direct.isVisible()) await direct.click();
      else {
        if (!await page.isVisible('#more-btn')) { miss.push(v); continue; }
        await page.click('#more-btn');
        let it = await page.$(`#more-sheet a[data-view=${v}]`);
        if (!it) { // 1.257.0: Memory and Privacy are lines of the settings' front page
          await page.click('#more-sheet a[data-view=settings]'); await idle(page);
          it = await page.$(`#set-home a[href^="#${v}"]`);
        }
        if (!it || !await it.isVisible()) { miss.push(v); await page.keyboard.press('Escape'); continue; }
        await it.click();
      }
      await idle(page);
      const st = await page.evaluate(v => ({ shown: !document.querySelector('#view-' + v).hidden, hash: location.hash, sw: document.documentElement.scrollWidth, cw: document.documentElement.clientWidth,
        rail: Math.round(document.querySelector('.rail').getBoundingClientRect().right), more: document.querySelector('#more-sheet').hidden }), v);
      if (!st.shown || !st.hash.startsWith('#' + v) || !st.more) wrong.push(`${v}: ${JSON.stringify(st)}`);
      if (st.sw > st.cw || st.rail > st.cw) wide.push(`${v}: ${st.sw}/${st.rail} > ${st.cw}`);
    }
    check(`shell next ${w}: every view is reachable from the navigation`, miss.length === 0, miss.join(', '));
    check(`shell next ${w}: each entry opens its view (data-view)`, wrong.length === 0, wrong.slice(0, 4).join(' | '));
    check(`shell next ${w}: nothing overflows the window sideways`, wide.length === 0, wide.slice(0, 4).join(' | '));
    await page.evaluate(() => { location.hash = '#chat'; }); await idle(page);

    // the focus ring on a navigation entry reached with the keyboard
    await page.evaluate(() => { document.activeElement?.blur(); window.scrollTo(0, 0); });
    let f = null;
    for (let i = 0; i < 60 && !f; i++) {
      await page.keyboard.press('Tab');
      f = await page.evaluate(() => {
        const a = document.activeElement;
        if (!a || !a.matches('.rail a[data-view], #more-btn') || a.closest('#more-sheet')) return null;
        const s = getComputedStyle(a), r = a.getBoundingClientRect(), nav = a.closest('.nav'), c = nav ? nav.getBoundingClientRect() : r;
        return { el: a.dataset.view || a.id, fv: a.matches(':focus-visible'), style: s.outlineStyle, width: parseFloat(s.outlineWidth),
          inside: r.left - parseFloat(s.outlineOffset) - s.outlineWidth.replace('px', '') >= c.left - 1 || !nav || getComputedStyle(nav).overflow === 'visible' };
      });
    }
    check(`shell next ${w}: a navigation entry reached with Tab shows the focus ring, not clipped`, !!f && f.fv && f.style !== 'none' && f.width >= 2 && f.inside, JSON.stringify(f));

    // the menus open inside the window
    const inView = async (btn, menu) => {
      await page.click(btn);
      await page.waitForSelector(`${menu}:not([hidden])`, { timeout: 4000 });
      const b = await page.evaluate(m => { const r = document.querySelector(m).getBoundingClientRect(); return { l: r.left, t: r.top, r: r.right, b: r.bottom, w: innerWidth, h: innerHeight, rail: document.querySelector('.rail').getBoundingClientRect().right }; }, menu);
      await page.keyboard.press('Escape'); await page.mouse.click(Math.round(b.w / 2), 10);
      await page.evaluate(m => { document.querySelector(m).hidden = true; }, menu);
      // on the icon rail, the rail's own menus open beside it, not over it
      const beside = w !== 1024 || !/^#(account|rail-space)-menu$/.test(menu) || b.l >= b.rail - 1;
      return { ok: b.l >= 0 && b.t >= 0 && b.r <= b.w && b.b <= b.h && b.r - b.l > 100 && beside, b };
    };
    const menus = w === 390 ? [['#more-btn', '#more-sheet'], ['#space-btn', '#space-menu']] : [['#account-btn', '#account-menu'], ['#rail-space-btn', '#rail-space-menu'], ['#space-btn', '#space-menu']];
    for (const [btn, menu] of menus) {
      const r = await inView(btn, menu);
      check(`shell next ${w}: ${menu} opens inside the window`, r.ok, JSON.stringify(r.b));
    }
    if (w === 390) {
      await page.click('#more-btn');
      const small = await page.evaluate(() => [...document.querySelectorAll('#more-sheet a, #more-sheet button')].filter(a => a.getClientRects().length && a.getBoundingClientRect().height < 40).map(a => a.textContent.trim()));
      check('shell next 390: the entries of More are 40 px high or more (U28)', small.length === 0, small.join(', '));
      await page.keyboard.press('Escape');
    }
    if (w === 1440) { // the sidebar still folds to its icons on a wide screen, and back
      const settled = () => page.evaluate(() => new Promise(r => setTimeout(r, 400))); // the grid's .18 s transition
      await page.click('#rail-toggle'); await settled();
      const folded = await page.evaluate(() => Math.round(document.querySelector('.rail').getBoundingClientRect().width));
      await page.click('#rail-toggle'); await settled();
      const open = await page.evaluate(() => Math.round(document.querySelector('.rail').getBoundingClientRect().width));
      await page.evaluate(() => localStorage.removeItem(LSK + 'talixio.rail'));
      check('shell next 1440: the sidebar folds to 64 px and opens again', folded === 64 && open === 248, `${folded} / ${open}`);
    }
  }
  await page.setViewportSize({ width: 1280, height: 860 });
  await page.goto(`${base}/#chat`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
};
