// 1.69.0 (the assessor's Q8): one button, two fixed heights, across the views; the EU badge is flat.
export default async ({ page, check }) => {
  const heights = new Set(), odd = [], old = [];
  for (const v of ['chat', 'board', 'library', 'settings/model', 'settings/channels', 'privacy', 'pilotage', 'apps', 'jobs', 'people', 'mail', 'notifications', 'memory', 'activity']) {
    await page.evaluate(h => { location.hash = h; }, '#' + v);
    await page.waitForSelector(`#view-${v.split('/')[0]}:not([hidden])`);
    await page.waitForLoadState('networkidle');
    const r = await page.evaluate(() => {
      const css = getComputedStyle(document.documentElement);
      const want = [css.getPropertyValue('--h-btn'), css.getPropertyValue('--h-btn-sm')].map(x => parseFloat(x));
      const out = { hs: [], odd: [], old: document.querySelectorAll('.btn.primary, .btn.ghost').length };
      for (const b of document.querySelectorAll('.view:not([hidden]) .btn:not(.icon)')) {
        if (!b.offsetParent) continue;
        const h = Math.round(b.getBoundingClientRect().height);
        out.hs.push(h);
        if (!want.includes(h)) out.odd.push(`${h}px «${(b.textContent || '').trim().slice(0, 20)}» ${b.className}`);
      }
      return out;
    });
    r.hs.forEach(h => heights.add(h)); odd.push(...r.odd.map(x => `${v}: ${x}`)); if (r.old) old.push(`${v}: ${r.old}`);
  }
  check('design: every button is one of the two heights (--h-btn, --h-btn-sm)', odd.length === 0, odd.slice(0, 6).join(' | '));
  check('design: buttons were measured in the views', heights.size >= 2, [...heights].join(','));
  check('design: no button uses the old primary/ghost class names', old.length === 0, old.join(' | '));
  await page.evaluate(() => { location.hash = '#board'; });
  await page.waitForSelector('#board-new');
  const [a, b] = await page.evaluate(() => ['#board-new', '#board-changes'].map(s => document.querySelector(s).getBoundingClientRect().height));
  check('design: « + New task » and « Changes » are the same height', a > 0 && a === b, `${a} vs ${b}`);
  const tf = await page.evaluate(() => { const e = document.createElement('span'); e.className = 'eu-seal'; document.body.appendChild(e); const t = getComputedStyle(e).transform; e.remove(); return t; });
  check('design: the « EU · GDPR » badge is not tilted', tf === 'none', tf);

  // 1.69.1 (the assessor's follow-up), at the width of the README screenshots
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.evaluate(() => { location.hash = '#settings/model'; });
  await page.waitForSelector('#mb-lock'); await page.waitForLoadState('networkidle');
  const mb = await page.evaluate(() => {
    const r = s => document.querySelector(s).getBoundingClientRect(), ts = document.querySelector('.mb-models .tscroll');
    const off = [...document.querySelectorAll('#mb-usages .ucard')].map(c => Math.round(c.querySelector('.nm').getBoundingClientRect().left - c.querySelector('.ut').getBoundingClientRect().left)).filter(d => Math.abs(d) > 1);
    return { lock: r('#mb-lock').height, avail: r('#mb-avail').height, fit: [ts.scrollWidth, ts.clientWidth], off };
  });
  check('design: the « Europe lock » chip is the same height as « Available » (one line)', Math.abs(mb.lock - mb.avail) < 1, `${mb.lock} vs ${mb.avail}`);
  check('design: the model table fits its card at 1440 px (nothing cut at the right)', mb.fit[0] <= mb.fit[1], mb.fit.join(' > '));
  check('design: in the routing cards the value lines up with its label', mb.off.length === 0, mb.off.join(','));
  await page.evaluate(() => { location.hash = '#board'; });
  await page.waitForSelector('#board-new'); await page.click('#view-board .seg button[data-mode=board]');
  await page.waitForSelector('#board .kcol'); await page.waitForLoadState('networkidle');
  const bd = await page.evaluate(() => {
    const v = document.querySelector('#view-board'), b = document.querySelector('#board'), vr = v.getBoundingClientRect();
    const right = vr.right - parseFloat(getComputedStyle(v).paddingRight), mid = e => { const r = e.getBoundingClientRect(); return r.top + r.height / 2; };
    return { fit: [b.scrollWidth, b.clientWidth], trash: [Math.round(document.querySelector('#board-trash').getBoundingClientRect().right), Math.round(right)],
      row: Math.round(Math.abs(mid(document.querySelector('#board-new')) - mid(document.querySelector('.board-title h2')))) };
  });
  check('design: the five board columns fit at 1440 px', bd.fit[0] <= bd.fit[1], bd.fit.join(' > '));
  check('design: « Trash » stays inside the page padding', bd.trash[0] <= bd.trash[1], bd.trash.join(' > '));
  check('design: « + New task » sits on the title row', bd.row < 12, `${bd.row}px off`);
  await page.click('#view-board .seg button[data-mode=calendar]');
  await page.waitForSelector('.cal-day.today', { state: 'attached' }); await page.waitForLoadState('networkidle');
  // measured once today's cell and a day of its week are both drawn (the calendar can be drawn again after its data loads)
  const cal = await (await page.waitForFunction(() => {
    const d = document.querySelector('.cal-day.today'), o = d && [...document.querySelectorAll('.cal-day:not(.today)')].find(x => x.parentElement === d.parentElement);
    if (!o || !d.querySelector('.cal-num') || !o.querySelector('.cal-num')) return null;
    const top = c => Math.round(c.querySelector('.cal-num').getBoundingClientRect().top - c.getBoundingClientRect().top);
    return { disp: getComputedStyle(d).display, num: [top(d), top(o)] };
  })).jsonValue();
  check('design: the month calendar draws today like the other days', cal.disp === 'flex' && cal.num[0] === cal.num[1], `${cal.disp}, number at ${cal.num.join(' vs ')}px`);
  // 1.70.0: a board load still on its way when another view is chosen (the 30 s refresh, a quick second click) does not
  // draw over that view. It did: the kanban came back over the calendar, and today's cell never showed.
  const isBoard = u => u.pathname.endsWith('/api/board'); // a route gets a URL, a response wait a Response
  await page.route(isBoard, async r => { await new Promise(f => setTimeout(f, 1200)); await r.continue(); });
  const late = page.waitForResponse(r => isBoard(new URL(r.url())));
  await page.click('#view-board .seg button[data-mode=board]');
  await page.click('#view-board .seg button[data-mode=calendar]');
  await page.waitForSelector('.cal-day.today', { state: 'attached' });
  await late; await page.waitForLoadState('networkidle');
  await page.evaluate(() => new Promise(f => setTimeout(f, 300))); // the late answer is read and would be drawn now
  const after = await page.evaluate(() => ({ cal: !!document.querySelector('.cal-day.today'), kanban: !!document.querySelector('#board .kcol'),
    on: document.querySelector('#view-board .seg button.on')?.dataset.mode }));
  await page.unroute(isBoard);
  check('design: a board load that ends after the calendar was chosen does not draw the kanban over it', after.cal && !after.kanban && after.on === 'calendar', JSON.stringify(after));
  await page.click('#view-board .seg button[data-mode=board]');
  await page.setViewportSize({ width: 1280, height: 860 });
};
