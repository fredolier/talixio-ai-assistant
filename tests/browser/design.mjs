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
};
