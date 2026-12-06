// Redesign D7 (docs/design/redesign/maquettes/pages/taches/): the Tasks view
// at 1440, 1024 and 390 px, light and dark. A task is created in the editor, every mode opens, the editor opens and
// closes, a task moves between columns with the move sheet and with drag and drop, nothing overflows the page sideways
// except the board's own scroller (the 1024 px defect of the old board: a scrollbar per row of spaces), a "·" never
// starts a line, the targets are 40 px or more on a phone, the text reads at 4.5:1, the focus shows.
// 1.88.0 (D15b): the old board's reference (tasks-old.json) went with Classic.
import { idle } from './flows.mjs';

const MODES = ['today', 'board', 'list', 'week', 'calendar', 'overall'];

/** In the page: the problems of the visible Tasks view (and of an open dialog), for the checks below. */
function audit({ phone, dialog }) {
  const vis = e => e.getClientRects().length > 0 && getComputedStyle(e).visibility !== 'hidden';
  const roots = dialog ? [...document.querySelectorAll('#card-dialog[open], #move-sheet[open], #board-side[open]')] : [document.querySelector('#view-board')];
  const all = roots.flatMap(r => [r, ...r.querySelectorAll('*')]).filter(vis);
  const cw = document.documentElement.clientWidth;
  // a deliberate scroller: overflow-x auto or scroll, or a clip that is not the page's
  const scroller = e => { for (let x = e.parentElement; x && x !== document.body; x = x.parentElement) { const o = getComputedStyle(x).overflowX; if (o === 'auto' || o === 'scroll' || o === 'hidden' || o === 'clip') return x; } return null; };
  const wide = all.filter(e => { const r = e.getBoundingClientRect(); return r.width && (r.right > cw + 1 || r.left < -1) && !scroller(e); })
    .map(e => `${e.tagName.toLowerCase()}${e.id ? '#' + e.id : ''}.${[...e.classList].join('.')} ${Math.round(e.getBoundingClientRect().left)}..${Math.round(e.getBoundingClientRect().right)}`);
  // contrast: text in its own element, against the background it is drawn on (alpha layers blended)
  const cv = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
  const rgb = col => { cv.clearRect(0, 0, 1, 1); cv.fillStyle = '#000'; cv.fillStyle = col; cv.fillRect(0, 0, 1, 1); return [...cv.getImageData(0, 0, 1, 1).data]; };
  const over = (top, under) => { const a = top[3] / 255; return [0, 1, 2].map(i => top[i] * a + under[i] * (1 - a)).concat(255); };
  const bgOf = e => { const layers = []; for (let x = e; x; x = x.parentElement) { const c = rgb(getComputedStyle(x).backgroundColor); if (c[3]) layers.push(c); if (c[3] === 255) break; }
    let c = layers.length && layers[layers.length - 1][3] === 255 ? layers.pop() : rgb(getComputedStyle(document.body).backgroundColor);
    while (layers.length) c = over(layers.pop(), c); return c; };
  const lum = ([r, g, b]) => [r, g, b].map(v => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; }).reduce((a, v, i) => a + v * [0.2126, 0.7152, 0.0722][i], 0);
  const opac = e => { let o = 1; for (let x = e; x; x = x.parentElement) o *= +getComputedStyle(x).opacity; return o; };
  const low = [];
  for (const e of all) {
    if (![...e.childNodes].some(n => n.nodeType === 3 && n.textContent.trim())) continue;
    if (e.closest('[aria-hidden=true], .tl-now, option, datalist') || e.matches(':disabled')) continue;
    if (opac(e) < 0.05) continue; // not drawn until hovered (a desktop pointer's extra), measured where it shows
    const bg = bgOf(e), fg = over([...rgb(getComputedStyle(e).color).slice(0, 3), rgb(getComputedStyle(e).color)[3] * opac(e)], bg);
    const a = lum(fg), b = lum(bg), r = (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
    if (r < 4.5) low.push(`${e.tagName.toLowerCase()}.${[...e.classList].join('.')} "${e.textContent.trim().slice(0, 20)}" ${r.toFixed(2)}`);
  }
  // targets on a phone: what a finger presses is 40 px or more both ways (a checkbox counts by its label or cell)
  const small = [];
  if (phone) for (const e of all.filter(e => e.matches('button, a[href], select, input:not([type=hidden]), [role=tab], summary'))) {
    const t = e.matches('input[type=checkbox], input[type=radio]') ? (e.closest('label') || e) : e;
    const r = t.getBoundingClientRect();
    if (r.height < 39.5 || r.width < 39.5) small.push(`${e.tagName.toLowerCase()}${e.id ? '#' + e.id : ''}.${[...e.classList].join('.')} ${Math.round(r.width)}x${Math.round(r.height)}`);
  }
  // a separator "·" never starts a line (the mockup's defect on a phone): it sits on the line of what it follows
  // (on a phone, each meta line is also squeezed from 260 px down to 100 px, so that every place it can wrap is tried)
  const dots = [];
  const lineStart = m => { for (const s of m.querySelectorAll(':scope > span[aria-hidden=true]')) {
    const prev = s.previousElementSibling; if (!prev || !vis(s)) continue;
    const pr = [...prev.getClientRects()].pop(), sr = s.getClientRects()[0];
    if (pr && sr && sr.top > pr.top + pr.height / 2) return `"${prev.textContent}" then a dot on the next line`;
  } return null; };
  for (const m of document.querySelectorAll('#view-board .dr-meta')) {
    for (const w of phone ? [0, ...Array.from({ length: 41 }, (_, i) => 260 - 4 * i)] : [0]) {
      const keep = m.style.maxWidth; if (w) m.style.maxWidth = w + 'px';
      const bad = lineStart(m); m.style.maxWidth = keep;
      if (bad) { dots.push(`${m.closest('[data-id]')?.dataset.id}${w ? ` at ${w} px` : ''}: ${bad}`); break; }
    }
  }
  return { wide, low, small, dots, sw: document.documentElement.scrollWidth, cw };
}

export default async ({ page, base, check }) => {
  const settled = () => page.waitForFunction(() => document.getAnimations().every(a => a.playState !== 'running'), null, { timeout: 5000 }).catch(() => {});
  const prefs = await page.evaluate(() => localStorage.getItem(LSK + 'talixio.board'));
  await page.evaluate(() => localStorage.setItem(LSK + 'talixio.board', JSON.stringify({ space: '' })));
  // a task with a long meta line, due today, so Today, the board and the phone's wrapping have something to show
  await page.evaluate(async () => {
    const { cards } = await api('api/board');
    if (!cards.some(c => c.title === 'D7 probe: a task with a long meta line')) await post('api/board', { title: 'D7 probe: a task with a long meta line', status: 'doing', priority: 1,
      due_date: new Date().toISOString().slice(0, 10), start_time: '09:30', end_time: '17:45', estimate_hours: 12.5, tags: ['probe', 'wrap'] });
  });

  for (const w of [1440, 1024, 390]) {
    const phone = w === 390;
    await page.setViewportSize({ width: w, height: phone ? 844 : 900 });
    await page.goto(`${base}/?tk=${w}#board`); await page.waitForSelector('#board-new', { timeout: 10000 }); await idle(page);

    // create a task in the editor: it opens, fits the window, saves, and closes
    const title = `D7 task at ${w}`;
    await page.click('#board-new'); await page.waitForSelector('#card-dialog[open]'); await idle(page); await settled();
    const dlg = await page.evaluate(() => { const r = document.querySelector('#card-dialog').getBoundingClientRect(); return { l: r.left, r: r.right, t: r.top, w: innerWidth, h: innerHeight }; });
    await page.fill('#cd-title', title); await page.selectOption('#cd-status', 'todo');
    await page.click('#card-form .cd-foot button[type=submit]'); await idle(page);
    const made = await page.evaluate(t => ({ closed: !document.querySelector('#card-dialog').open, card: (board.cards || []).find(c => c.title === t) || null }), title);
    check(`tasks next ${w}: a task is created in the editor, which fits the window and closes`, made.closed && !!made.card && dlg.l >= -1 && dlg.r <= dlg.w + 1 && dlg.t >= -1, JSON.stringify({ dlg, closed: made.closed }));

    for (const theme of ['light', 'dark']) {
      await page.evaluate(t => { document.documentElement.dataset.theme = t; }, theme);
      const bad = { wide: [], low: [], small: [], dots: [], empty: [] };
      for (const m of MODES) {
        await page.click(`#view-board .seg button[data-mode=${m}]`); await idle(page);
        const st = await page.evaluate(m => ({ on: document.querySelector(`#view-board .seg button[data-mode=${m}]`).classList.contains('on'), n: document.querySelector('#board').children.length }), m);
        if (!st.on || !st.n) bad.empty.push(m);
        const a = await page.evaluate(audit, { phone });
        if (a.sw > a.cw) a.wide.unshift(`page ${a.sw} > ${a.cw}`);
        for (const k of ['wide', 'low', 'small', 'dots']) bad[k].push(...a[k].map(x => `${m}: ${x}`));
      }
      const key = `tasks next ${w} ${theme}`;
      check(`${key}: every mode opens and shows its content`, bad.empty.length === 0, bad.empty.join(', '));
      check(`${key}: nothing overflows the page sideways, except inside a deliberate scroller`, bad.wide.length === 0, bad.wide.slice(0, 4).join(' | '));
      check(`${key}: text contrast is at least 4.5:1`, bad.low.length === 0, [...new Set(bad.low)].slice(0, 6).join(' | '));
      check(`${key}: a separator "·" never starts a line`, bad.dots.length === 0, bad.dots.slice(0, 3).join(' | '));
      if (phone) check(`${key}: the targets are 40 px or more`, bad.small.length === 0, [...new Set(bad.small)].slice(0, 8).join(' | '));

      // the editor of an existing task, its contrast and its targets, then Escape
      await page.click('#view-board .seg button[data-mode=board]'); await idle(page);
      await page.click(`#view-board .kcard[data-id="${made.card.id}"]`); await page.waitForSelector('#card-dialog[open]'); await idle(page); await settled();
      const ed = await page.evaluate(audit, { phone, dialog: true });
      const edIn = await page.evaluate(() => { const r = document.querySelector('#card-dialog').getBoundingClientRect(); return r.left >= -1 && r.right <= innerWidth + 1; });
      await page.keyboard.press('Escape'); await idle(page);
      const shut = await page.evaluate(() => !document.querySelector('#card-dialog').open);
      check(`${key}: the editor opens inside the window, reads at 4.5:1${phone ? ', its targets 40 px or more,' : ''} and Escape closes it`,
        edIn && shut && ed.low.length === 0 && (!phone || ed.small.length === 0), JSON.stringify({ edIn, shut, low: ed.low.slice(0, 4), small: ed.small.slice(0, 6) }));

      // the focus ring on the mode tabs and the New task button, reached with the keyboard
      const ring = [];
      for (const sel of ['#view-board .seg button.on', '#board-new']) {
        await page.focus(sel); await page.keyboard.press('Shift+Tab'); await page.keyboard.press('Tab');
        ring.push(await page.evaluate(sel => { const a = document.activeElement, s = getComputedStyle(a);
          return { sel, on: a.matches(sel), fv: a.matches(':focus-visible'), style: s.outlineStyle, width: parseFloat(s.outlineWidth), shadow: s.boxShadow }; }, sel));
      }
      check(`${key}: the focus ring shows on the mode tabs and on New task`, ring.every(r => r.on && r.fv && ((r.style !== 'none' && r.width >= 2) || /px [1-9]/.test(r.shadow))), JSON.stringify(ring));
    }
    await page.evaluate(() => { delete document.documentElement.dataset.theme; });

    // a move between columns with the move sheet (the way on a phone, and on any screen)
    await page.click('#view-board .seg button[data-mode=board]'); await idle(page);
    await page.click(`#view-board .kcard[data-id="${made.card.id}"] .kmore`); await page.waitForSelector('#move-sheet[open]'); await idle(page);
    await page.click('#move-sheet .ms-opt[data-st=doing]'); await idle(page);
    const moved = await page.evaluate(id => ({ col: document.querySelector(`#view-board .kcard[data-id="${id}"]`)?.closest('.kcol')?.dataset.status, st: board.cards.find(c => c.id === id)?.status }), made.card.id);
    check(`tasks next ${w}: the move sheet moves a task to another column`, moved.col === 'doing' && moved.st === 'doing', JSON.stringify(moved));

    if (w === 1024) { // the old defect: a sideways scrollbar per row of spaces. Now the board is one scroller, columns of 200 px or more that snap
      const sc = await page.evaluate(() => {
        const b = document.querySelector('#board'), cs = getComputedStyle(b), cols = [...b.querySelectorAll('.kcol')].filter(c => c.getClientRects().length);
        const rows = [...b.querySelectorAll('.klane-row')].filter(r => r.scrollWidth > r.clientWidth + 1 && ['auto', 'scroll'].includes(getComputedStyle(r).overflowX)).length;
        return { overflow: cs.overflowX, snap: cs.scrollSnapType, rows, narrow: cols.filter(c => c.getBoundingClientRect().width < 199.5).length, snapCols: cols.filter(c => getComputedStyle(c).scrollSnapAlign !== 'none').length, n: cols.length,
          page: document.documentElement.scrollWidth <= document.documentElement.clientWidth };
      });
      check('tasks next 1024: the board is one deliberate sideways scroller, columns of 200 px or more that snap, no scrollbar per row',
        sc.overflow === 'auto' && /x/.test(sc.snap) && sc.rows === 0 && sc.narrow === 0 && sc.n > 0 && sc.snapCols === sc.n && sc.page, JSON.stringify(sc));
    }
    if (w === 1440) { // drag and drop between columns, as before: the order and the status are saved
      const card = page.locator(`#view-board .kcard[data-id="${made.card.id}"]`);
      const target = page.locator(`#view-board .klane[data-space="${made.card.space}"] .kcol[data-status=done] .kcards`).first();
      await card.dragTo(target); await idle(page);
      const st = await page.evaluate(async id => (await api(`api/board/${id}`)).card.status, made.card.id);
      check('tasks next 1440: drag and drop moves a task to another column and saves it', st === 'done', st);
    }
  }
  await page.evaluate(p => { if (p == null) localStorage.removeItem(LSK + 'talixio.board'); else localStorage.setItem(LSK + 'talixio.board', p); }, prefs);
  await page.setViewportSize({ width: 1280, height: 860 });
  await page.goto(`${base}/#chat`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
};
