// Redesign D7 (docs/design/redesign/maquettes/pages/taches/): the Tasks view in the new interface's preview (?ui=next)
// at 1440, 1024 and 390 px, light and dark. A task is created in the editor, every mode opens, the editor opens and
// closes, a task moves between columns with the move sheet and with drag and drop, nothing overflows the page sideways
// except the board's own scroller (the 1024 px defect of the old board: a scrollbar per row of spaces), a "·" never
// starts a line, the targets are 40 px or more on a phone, the text reads at 4.5:1, the focus shows.
// Without the flag the board is exactly as it was: its key computed styles match tasks-old.json, taken from the code
// before D7 (TALIXIO_CAPTURE_TASKS=1 writes it again; never do that after a change to the board's styles).
import { readFileSync, writeFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { idle } from './flows.mjs';

const here = dirname(fileURLToPath(import.meta.url));
const MODES = ['today', 'board', 'list', 'week', 'calendar', 'overall'];
const PROPS = ['display', 'position', 'flexDirection', 'flexWrap', 'flex', 'alignItems', 'justifyContent', 'gap', 'gridTemplateColumns', 'padding', 'margin',
  'borderTop', 'borderRight', 'borderBottom', 'borderLeft', 'borderRadius', 'backgroundColor', 'color', 'fontFamily', 'fontSize', 'fontWeight', 'lineHeight',
  'textTransform', 'letterSpacing', 'whiteSpace', 'overflowX', 'overflowY', 'boxShadow', 'minWidth', 'maxWidth', 'minHeight', 'scrollSnapType', 'order'];
const COMMON = ['#view-board', '#view-board .board-head', '#view-board .board-title', '#view-board .board-title h2', '#board-space', '#view-board .seg', '#view-board .seg button.on',
  '#view-board .seg button:not(.on)', '#view-board .board-tools', '#board-new', '#board-changes', '#board-trash', '#board-filter-btn', '#board-filters', '#board-q', '#board-tag',
  '#board-prio', '#board-sort', '#board-clear', '#board-count', '#board'];
const PER_MODE = {
  today: ['.td-main', '.td-head', '.td-progress', '.td-sec', '.td-sec h3', '.drow', '.dr-title', '.dr-meta', '.dr-meta > span', '.tck', '.td-pills .dpill', '.drow .prio', '.drow .kmore', '.td-agenda', '.qadd', '.qa-in'],
  board: ['.klane', '.klane-h', '.klane-row', '.kcol', '.kcol header', '.kcards', '.kcard', '.kcard .kc-title', '.kcard .kc-meta', '.kcard .prio', '.kcard .code', '.kcard .kmore', '.kcol .qadd.compact', '.kempty'],
  list: ['.tlist', '.tl-bar', '.tl-views', '.fchip', '.fchip.on', '.tl-filters select', '.tl-table', '.tl-row.tl-head', '.tl-row:not(.tl-head)', '.tl-row .c-title', '.tl-row .c-status select', '.tl-group'],
  week: ['.wk-bar', '.wk-body', '.wk-tray', '.wk-item', '.wk-cal', '.wk-head', '.wk-dh', '.wk-col', '.wk-load'],
  calendar: ['.cal-bar', '.cal-grid', '.cal-dow', '.cal-day', '.cal-day.today', '.cal-num', '.cal-task'],
  overall: ['.overall', '.ohead', '.orow', '.orow .rank', '.ocard', '.oacts'],
};
const DIALOGS = {
  editor: ['#card-dialog', '#card-dialog .cd-head', '#cd-title', '#card-dialog .cd-grid', '#card-dialog .cd-grid label', '#cd-status', '#card-dialog .cd-foot', '#card-dialog .cd-foot button[type=submit]', '#cd-delete'],
  move: ['#move-sheet', '#move-sheet .ms-head', '#move-sheet h4', '#move-sheet .ms-opt', '#move-sheet .ms-opt.on', '#move-sheet .dpill', '#move-sheet .ms-acts .btn'],
  side: ['#board-side', '#bs-title', '#bs-list', '#bs-close'],
};

const sample = (page, sels) => page.evaluate(([sels, props]) => {
  const out = {};
  for (const s of sels) {
    const e = [...document.querySelectorAll(s)].find(x => x.getClientRects().length) || null;
    if (!e) { out[s] = null; continue; }
    const c = getComputedStyle(e); out[s] = props.map(p => c[p]).join(' | ');
  }
  return out;
}, [sels, PROPS]);

/** The old board's key computed styles at one width, light and dark, in every mode and its dialogs. */
async function oldBoard(page, base, w) {
  await page.setViewportSize({ width: w, height: w === 390 ? 844 : 860 });
  await page.goto(`${base}/?ui=old&tk=${w}#board`); await page.waitForSelector('#board-new', { timeout: 10000 }); await idle(page);
  const out = { ui: await page.evaluate(() => uiMode()) };
  for (const theme of ['light', 'dark']) {
    await page.evaluate(t => { document.documentElement.dataset.theme = t; }, theme);
    for (const m of MODES) {
      await page.click(`#view-board .seg button[data-mode=${m}]`); await idle(page);
      out[`${theme} ${m}`] = await sample(page, [...(m === 'board' ? COMMON : ['#view-board', '#board', '#board-filters']), ...PER_MODE[m].map(s => '#view-board ' + s)]);
    }
    await page.click('#view-board .seg button[data-mode=board]'); await idle(page);
    await page.click('#view-board .kcard'); await page.waitForSelector('#card-dialog[open]'); await idle(page);
    out[`${theme} editor`] = await sample(page, DIALOGS.editor);
    await page.keyboard.press('Escape'); await idle(page);
    await page.click('#view-board .kcard .kmore'); await page.waitForSelector('#move-sheet[open]'); await idle(page);
    out[`${theme} move`] = await sample(page, DIALOGS.move);
    await page.keyboard.press('Escape'); await idle(page);
    await page.evaluate(() => showBoardTrash()); await page.waitForSelector('#board-side[open]'); await idle(page);
    out[`${theme} side`] = await sample(page, DIALOGS.side);
    await page.keyboard.press('Escape'); await idle(page);
  }
  await page.evaluate(() => { delete document.documentElement.dataset.theme; });
  return out;
}

// the fixture keeps each property's value once: an element's styles are the indexes of its values in the table
const pack = got => {
  const vals = [], at = new Map(), idx = v => { if (!at.has(v)) { at.set(v, vals.length); vals.push(v); } return at.get(v); };
  const w = {};
  for (const [width, keys] of Object.entries(got)) { w[width] = {}; for (const [k, v] of Object.entries(keys)) {
    if (typeof v !== 'object' || !v) { w[width][k] = v; continue; }
    w[width][k] = Object.fromEntries(Object.entries(v).map(([s, x]) => [s, x == null ? null : x.split(' | ').map(idx)]));
  } }
  return '{"props":' + JSON.stringify(PROPS) + ',\n"values":' + JSON.stringify(vals) + ',\n"widths":{\n' + Object.entries(w).map(([width, keys]) => JSON.stringify(width) + ':{\n'
    + Object.entries(keys).map(([k, v]) => JSON.stringify(k) + ':' + JSON.stringify(v)).join(',\n') + '}').join(',\n') + '}}\n';
};
const unpack = text => {
  const { props, values, widths } = JSON.parse(text);
  if (JSON.stringify(props) !== JSON.stringify(PROPS)) throw new Error('tasks-old.json was taken with other properties: take it again from the code before D7');
  const out = {};
  for (const [width, keys] of Object.entries(widths)) { out[width] = {}; for (const [k, v] of Object.entries(keys)) {
    out[width][k] = typeof v !== 'object' || !v ? v : Object.fromEntries(Object.entries(v).map(([s, x]) => [s, x == null ? null : x.map(i => values[i]).join(' | ')]));
  } }
  return out;
};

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

  // ---- without the flag: the old board, as before D7 ----
  const got = { 1280: await oldBoard(page, base, 1280), 390: await oldBoard(page, base, 390) };
  const file = join(here, 'tasks-old.json');
  if (process.env.TALIXIO_CAPTURE_TASKS === '1') { writeFileSync(file, pack(got)); console.log('tasks: wrote tasks-old.json'); }
  const want = unpack(readFileSync(file, 'utf8'));
  for (const w of [1280, 390]) {
    const diff = [];
    for (const k of Object.keys(want[w])) {
      if (typeof want[w][k] !== 'object' || !want[w][k]) { if (want[w][k] !== got[w][k]) diff.push(`${k}: ${got[w][k]} (was ${want[w][k]})`); continue; }
      for (const s of Object.keys(want[w][k])) if (want[w][k][s] !== got[w][k]?.[s]) diff.push(`${k} ${s}: ${got[w][k]?.[s]} (was ${want[w][k][s]})`);
    }
    check(`tasks: without the flag the board's computed styles are as before at ${w} px`, got[w].ui === 'old' && diff.length === 0, diff.slice(0, 4).join(' | '));
  }

  // ---- under the flag ----
  for (const w of [1440, 1024, 390]) {
    const phone = w === 390;
    await page.setViewportSize({ width: w, height: phone ? 844 : 900 });
    await page.goto(`${base}/?ui=next&tk=${w}#board`); await page.waitForSelector('#board-new', { timeout: 10000 }); await idle(page);
    check(`tasks next ${w}: the page is in the new interface`, await page.evaluate(() => uiMode()) === 'next');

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
  await page.goto(`${base}/?ui=old#chat`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  check('tasks: back in the old interface after the pass', await page.evaluate(() => uiMode()) === 'old');
};
