// Redesign D8 (docs/design/redesign/maquettes/pages/fichiers): the Files view (#view-library: toolbar, tree, list, tiles)
// and the reader (#viewer, with the Milkdown editor) in the new interface's preview (?ui=next), at 1440, 1024 and 390 px,
// light and dark: the list shows with the socle's file-type badges, a file opens in the reader (an overlay, full screen on a
// phone) and in the editor, an upload through the page's own input lands in the list, nothing overflows sideways, touch
// targets are 40 px or more on a phone, text reaches 4.5:1, the focus shows. Without the flag, the library's computed
// styles are those measured before D8 (files-old.json; TALIXIO_CAPTURE_FILES=1 writes it again, from the old code only).
import { readFileSync, writeFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { idle } from './flows.mjs';

const here = dirname(fileURLToPath(import.meta.url));
const FOLDER = '/D8 Files';
const HASH = '#library/' + encodeURIComponent('D8 Files');
const MD = '# D8 reading note\n\nA paragraph to read, with **bold** words.\n\n## Agenda\n\n- Audit\n- Plan 2027\n\n| Item | Days |\n| --- | --- |\n| Audit | 4 |\n';

const PROPS = ['display', 'color', 'background-color', 'border-top-color', 'border-top-width', 'border-top-left-radius', 'font-family', 'font-size', 'font-weight',
  'line-height', 'height', 'padding-top', 'padding-left', 'margin-top', 'gap', 'grid-template-columns', 'box-shadow', 'opacity', 'position', 'width'];
const TARGETS = {
  view: '#view-library', toolbar: '#lib-toolbar', crumb: '#lib-crumbs li:first-child a', crumbLast: '#lib-crumbs li:last-child a', search: '#lib-q',
  add: '#lib-add', viewBtn: '#lib-view-btn', views: '.lib-views', viewOn: '.lib-views button.on', navBtn: '#lib-tree-btn', lib: '#view-library .lib',
  tree: '#lib-tree', treeOn: '#lib-tree a.active', treeLink: '#lib-tree .tree-row a', list: '#lib-list', cols: '.lib-cols', colBtn: '.lib-cols button',
  row: '#lib-list .lib-row[data-id]', rowIco: '#lib-list .lib-row[data-id] .ico', rowName: '#lib-list .lib-row[data-id] .name b', rowMod: '#lib-list .lib-row[data-id] .c-mod',
  rowDl: '#lib-list .lib-row[data-id] .dl', rowKebab: '#lib-list .lib-row[data-id] .kebab', pick: '#lib-list .lib-row[data-id] .pick', folder: '#lib-list .lib-folder',
  folderIco: '#lib-list .lib-folder .ico', status: '.lib-status',
};
const READER = {
  viewer: '#viewer', head: '.viewer-head', title: '#viewer-name', path: '#viewer-path', actions: '.viewer-actions', ask: '#viewer-ask', download: '#viewer-download',
  close: '#viewer-close', body: '#viewer-body', tab: '#viewer-body .tab', mdVisual: '#viewer .md-visual', milkdown: '#viewer .md-editor .milkdown',
  prose: '#viewer .milkdown .ProseMirror', h1: '#viewer .milkdown .ProseMirror h1', save: '#viewer-save',
};
const sample = (page, map) => page.evaluate(([map, props]) => {
  const out = {};
  for (const [k, sel] of Object.entries(map)) {
    const e = document.querySelector(sel);
    out[k] = e ? Object.fromEntries(props.map(p => [p, getComputedStyle(e).getPropertyValue(p)])) : null;
  }
  return out;
}, [map, PROPS]);

/** Puts a few files in FOLDER (and one subfolder), through the same API as the page's upload. */
async function seed(page) {
  await page.evaluate(async ([folder, md]) => {
    const h = { 'X-Talixio': '1', 'content-type': 'application/json' };
    await fetch('api/library/folder', { method: 'POST', headers: h, body: JSON.stringify({ path: folder + '/Archive' }) });
    for (const [n, body] of [['Reading note.md', md], ['Budget 2027.csv', 'item,amount\naudit,6200\n'], ['Plan.txt', 'A plain text plan.\n']]) {
      const fd = new FormData(); fd.append('file', new File([body], n)); fd.append('folder', folder);
      await fetch('api/files', { method: 'POST', headers: { 'X-Talixio': '1' }, body: fd });
    }
  }, [FOLDER, MD]);
}

const open = async (page, base, ui, w, h, theme) => {
  await page.setViewportSize({ width: w, height: h });
  await page.goto(`${base}/?ui=${ui}&w=${w}${HASH}`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 });
  await page.evaluate(t => { if (t) document.documentElement.dataset.theme = t; else delete document.documentElement.dataset.theme; }, theme);
  await page.waitForSelector('#lib-list .lib-row[data-id]', { timeout: 10000 }); await idle(page);
};
const openReader = async page => {
  await page.click('#lib-list .lib-row[data-id]:has(b:text-is("Reading note.md")) .name'); await idle(page);
  await page.waitForSelector('#viewer:not([hidden])', { timeout: 5000 });
};
const openEditor = async page => {
  await page.click('#viewer-body [data-tab=edit]'); await idle(page);
  await page.waitForSelector('#viewer .milkdown .ProseMirror h1', { timeout: 10000 });
};

/** The old interface's library and reader, light and dark (what files-old.json holds). */
async function oldSample(page, base) {
  const out = {};
  for (const theme of ['light', 'dark']) {
    await open(page, base, 'old', 1280, 860, theme);
    const list = await sample(page, TARGETS);
    await openReader(page); await openEditor(page);
    const reader = await sample(page, READER);
    await page.evaluate(() => closeViewer()); await idle(page);
    out[theme] = { ...list, ...Object.fromEntries(Object.entries(reader).map(([k, v]) => ['reader.' + k, v])) };
  }
  return out;
}

// in the page: contrast against the background actually under the element (semi-transparent layers composited)
const contrastOf = (sels) => {
  const cv = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
  const rgb = col => { cv.clearRect(0, 0, 1, 1); cv.fillStyle = '#000'; cv.fillStyle = col; cv.fillRect(0, 0, 1, 1); const d = cv.getImageData(0, 0, 1, 1).data; return [d[0], d[1], d[2], d[3] / 255]; };
  const lum = ([r, g, b]) => [r, g, b].map(v => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; }).reduce((a, v, i) => a + v * [0.2126, 0.7152, 0.0722][i], 0);
  const bgOf = e => {
    const layers = [];
    for (let x = e; x; x = x.parentElement) { const c = rgb(getComputedStyle(x).backgroundColor); if (c[3] > 0) layers.push(c); if (c[3] >= 1) break; }
    let out = layers.length && layers[layers.length - 1][3] >= 1 ? layers.pop() : rgb(getComputedStyle(document.documentElement).backgroundColor);
    while (layers.length) { const l = layers.pop(); out = [0, 1, 2].map(i => l[i] * l[3] + out[i] * (1 - l[3])).concat(1); }
    return out;
  };
  const res = {};
  for (const [k, sel] of Object.entries(sels)) {
    const e = [...document.querySelectorAll(sel)].find(x => x.getClientRects().length && getComputedStyle(x).visibility !== 'hidden');
    if (!e) { res[k] = 'missing'; continue; }
    const s = getComputedStyle(e), fg = rgb(s.color), bg = bgOf(e);
    const a = lum(fg[3] < 1 ? [0, 1, 2].map(i => fg[i] * fg[3] + bg[i] * (1 - fg[3])) : fg), b = lum(bg);
    res[k] = Math.round(100 * (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05)) / 100;
  }
  return res;
};
// in the page: the visible things one can press or type in, under a root, smaller than 40 px either way
const smallTargets = (root) => {
  const r = document.querySelector(root); if (!r) return ['no ' + root];
  return [...r.querySelectorAll('button, a[href], input:not([type=hidden]), select, textarea, summary, [role=button], [role=tab]')]
    .filter(e => e.getClientRects().length && getComputedStyle(e).visibility !== 'hidden' && !e.closest('.milkdown') && !e.closest('[hidden]'))
    .filter(e => { const b = e.getBoundingClientRect(); return b.width > 0 && (b.height < 40 || b.width < 40) && b.bottom > 0 && b.top < innerHeight; })
    .map(e => `${e.id || e.className || e.tagName} ${Math.round(e.getBoundingClientRect().width)}x${Math.round(e.getBoundingClientRect().height)}`);
};
// in the page: something wider than the window, or the row's own end pushed out of its row
const overflow = () => {
  const cw = document.documentElement.clientWidth, out = [];
  if (document.documentElement.scrollWidth > cw) out.push(`page ${document.documentElement.scrollWidth} > ${cw}`);
  for (const sel of ['#view-library', '#lib-list', '#lib-toolbar', '#viewer:not([hidden])', '#viewer:not([hidden]) #viewer-body']) {
    const e = document.querySelector(sel); if (!e || !e.getClientRects().length) continue;
    const b = e.getBoundingClientRect();
    if (b.right > cw + 1 || b.left < -1) out.push(`${sel} at ${Math.round(b.left)}-${Math.round(b.right)}`);
    if (e.scrollWidth > e.clientWidth + 1 && getComputedStyle(e).overflowX !== 'visible') out.push(`${sel} scrolls ${e.scrollWidth} > ${e.clientWidth}`);
  }
  for (const row of document.querySelectorAll('#lib-list .lib-row')) {
    if (!row.getClientRects().length) continue;
    const rb = row.getBoundingClientRect();
    for (const c of row.querySelectorAll('.row-end > *, .name b')) {
      if (!c.getClientRects().length || getComputedStyle(c).display === 'none') continue;
      const b = c.getBoundingClientRect();
      if (b.right > rb.right + 1) out.push(`${(c.className || c.tagName).toString().slice(0, 20)} of ${row.querySelector('.name b')?.textContent} ends at ${Math.round(b.right)} > ${Math.round(rb.right)}`);
    }
  }
  return out;
};
// in the page: the focus ring on the focused element (outline, or a box-shadow ring)
const ringOf = () => {
  const a = document.activeElement; if (!a || a === document.body) return null;
  const s = getComputedStyle(a);
  return { el: a.id || a.className, fv: a.matches(':focus-visible'), outline: s.outlineStyle !== 'none' && parseFloat(s.outlineWidth) >= 2, shadow: /\d+px\)?$|px [^,]*\)/.test(s.boxShadow) && s.boxShadow !== 'none' };
};

export default async ({ page, base, check }) => {
  await page.setViewportSize({ width: 1280, height: 860 });
  await page.goto(`${base}/?ui=old#chat`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  await seed(page);

  // ---- without the flag: the library and the reader as before D8 ----
  const fixture = join(here, 'files-old.json');
  const got = await oldSample(page, base);
  if (process.env.TALIXIO_CAPTURE_FILES === '1') { writeFileSync(fixture, JSON.stringify(got, null, 1) + '\n'); console.log('files: captured files-old.json'); }
  const want = JSON.parse(readFileSync(fixture, 'utf8'));
  for (const theme of ['light', 'dark']) {
    const diff = [];
    for (const k of Object.keys(want[theme])) for (const p of Object.keys(want[theme][k] || {})) if ((got[theme][k] || {})[p] !== want[theme][k][p]) diff.push(`${k} ${p}: ${(got[theme][k] || {})[p]} (was ${want[theme][k][p]})`);
    check(`files: without the flag the library and the reader look as before D8 (${theme})`, diff.length === 0 && Object.keys(want[theme]).length > 30, diff.slice(0, 6).join(' | '));
  }

  // ---- under the flag ----
  for (const [w, h] of [[1440, 900], [1024, 800], [390, 844]]) {
    for (const theme of ['light', 'dark']) {
      const at = `files next ${w} ${theme}`;
      await open(page, base, 'next', w, h, theme);
      await page.waitForFunction(() => document.getElementById('i-folder'), null, { timeout: 10000 });
      const shape = await page.evaluate(() => {
        const vis = e => !!e && e.getClientRects().length > 0 && getComputedStyle(e).visibility !== 'hidden' && getComputedStyle(e).display !== 'none';
        const rows = [...document.querySelectorAll('#lib-list .lib-row[data-id]')].filter(vis);
        const ico = rows.map(r => r.querySelector('.ico'));
        const tb = document.querySelector('#lib-toolbar').getBoundingClientRect(), tree = document.querySelector('#lib-tree');
        return { ui: uiMode(), rows: rows.length, names: rows.map(r => r.querySelector('.name b').textContent),
          ft: ico.filter(i => i.classList.contains('ft') && /^(pdf|doc|xls|md|img)$/.test([...i.classList].find(c => c !== 'ico' && c !== 'ft') || '')).length,
          ftBg: ico.map(i => getComputedStyle(i).backgroundColor), ftFg: ico.map(i => getComputedStyle(i).color),
          tokens: ['--ft-xls', '--ft-md', '--ft-foreground'].map(v => getComputedStyle(document.documentElement).getPropertyValue(v).trim()),
          sprite: [...document.querySelectorAll('#lib-toolbar button svg, #lib-list .lib-row svg')].filter(vis).filter(s => !s.matches('svg.i')).length,
          tree: vis(tree) ? Math.round(tree.getBoundingClientRect().width) : 0, treeW: parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--tree-w')),
          bar: Math.round(tb.height), topbar: parseFloat(getComputedStyle(document.documentElement).getPropertyValue(innerWidth <= 760 ? '--h-topbar-mobile' : '--h-topbar')),
          kebabs: rows.filter(r => { const k = r.querySelector('.kebab'); return vis(k) && getComputedStyle(k).opacity === '1'; }).length };
      });
      const want = { csv: 'Budget 2027.csv', md: 'Reading note.md', txt: 'Plan.txt' };
      check(`${at}: the list shows the files`, shape.ui === 'next' && Object.values(want).every(n => shape.names.includes(n)), JSON.stringify(shape.names));
      const csv = shape.names.indexOf(want.csv), mdi = shape.names.indexOf(want.md);
      check(`${at}: each file carries the socle's type badge (.ft and its type), in the type's colour with its text colour`,
        shape.rows > 0 && shape.ft === shape.rows && csv >= 0 && mdi >= 0 && shape.ftBg[csv] !== shape.ftBg[mdi] && shape.ftBg[csv] !== 'rgba(0, 0, 0, 0)' && shape.tokens[2] !== '',
        JSON.stringify({ ft: shape.ft, rows: shape.rows, bg: shape.ftBg, tokens: shape.tokens }));
      check(`${at}: the toolbar and the rows draw Lucide icons, not the old drawings`, shape.sprite === 0, String(shape.sprite));
      check(`${at}: the toolbar is one bar of the socle's top bar height`, shape.bar === shape.topbar, `${shape.bar} vs ${shape.topbar}`);
      check(`${at}: every file row shows its ⋯ (the socle's always-visible row menu)`, shape.kebabs === shape.rows, `${shape.kebabs}/${shape.rows}`);
      if (w >= 1024) { // shown by default from 1100 px (as before); below, the tree button shows it
        let tree = shape.tree;
        if (!tree) { // the button remembers the choice: put back what was stored (nothing, as a rule) for the flows after
          const kept = await page.evaluate(() => localStorage.getItem(LSK + 'talixio.lib.tree'));
          await page.click('#lib-tree-btn'); tree = await page.evaluate(() => Math.round(document.querySelector('#lib-tree').getBoundingClientRect().width));
          await page.evaluate(k => { if (k === null) localStorage.removeItem(LSK + 'talixio.lib.tree'); else localStorage.setItem(LSK + 'talixio.lib.tree', k); libTreeApply(); }, kept);
        }
        check(`${at}: the folder tree is a column of --tree-w`, tree > 0 && tree === shape.treeW, `${tree} vs ${shape.treeW}`);
        // the tree kept on by its button and the preview pane open: the names keep room to be read and clicked (they fell to 0 px at 1280)
        const kept = await page.evaluate(() => [localStorage.getItem(LSK + 'talixio.lib.tree'), localStorage.getItem(LSK + 'talixio.lib.preview')]);
        await page.evaluate(() => { localStorage.setItem(LSK + 'talixio.lib.tree', '1'); libTreeApply(); });
        await page.click('#lib-prev-btn'); await idle(page);
        const both = await page.evaluate(() => ({ prev: !!document.querySelector('#lib-prev')?.offsetWidth, tree: !!document.querySelector('#lib-tree')?.offsetWidth,
          names: [...document.querySelectorAll('#lib-list .lib-row[data-id] .name')].map(n => Math.round(n.getBoundingClientRect().width)) }));
        check(`${at}: with the tree and the preview pane both open, every name is still 48 px wide or more`, both.prev && both.tree && both.names.length > 0 && both.names.every(x => x >= 48), JSON.stringify(both));
        await page.click('#lib-prev-btn'); await idle(page);
        await page.evaluate(([tr, pv]) => { for (const [k, v] of [['talixio.lib.tree', tr], ['talixio.lib.preview', pv]]) if (v === null) localStorage.removeItem(LSK + k); else localStorage.setItem(LSK + k, v);
          lib.preview = pv === '1'; libTreeApply(); libPrevApply(); }, kept);
      }
      else check(`${at}: no tree on a phone`, shape.tree === 0, String(shape.tree));
      const wide = await page.evaluate(overflow);
      check(`${at}: nothing overflows sideways (page, list, toolbar, row ends)`, wide.length === 0, wide.slice(0, 5).join(' | '));
      if (w === 390) {
        const small = await page.evaluate(smallTargets, '#view-library');
        check(`${at}: every target in the list and its toolbar is 40 px or more (U28)`, small.length === 0, small.slice(0, 8).join(' | '));
        const rowsH = await page.evaluate(() => [...document.querySelectorAll('#lib-list .lib-row[data-id]')].map(r => Math.round(r.getBoundingClientRect().height)));
        check(`${at}: on a phone a file is a two-line row of 56 px or more, its size and date underneath`, rowsH.every(x => x >= 56) && await page.isVisible('#lib-list .lib-row[data-id] .name span'), rowsH.join(','));
      }
      const con = await page.evaluate(contrastOf, { name: '#lib-list .lib-row[data-id] .name b', meta: w === 390 ? '#lib-list .lib-row[data-id] .name span' : '#lib-list .lib-row[data-id] .c-mod',
        crumb: '#lib-crumbs li:last-child a', badge: '#lib-list .lib-row[data-id] .ico.ft', status: '#lib-count' });
      check(`${at}: list text reaches 4.5:1 (name, size or date, folder, badge, count)`, Object.values(con).every(v => v >= 4.5), JSON.stringify(con));
      // the focus: a row reached with the arrow keys, then a toolbar button reached with Tab
      await page.focus('#lib-list .lib-row[data-id]'); await page.keyboard.press('ArrowDown');
      const rowRing = await page.evaluate(ringOf);
      await page.evaluate(() => document.querySelector('#lib-add').focus()); await page.keyboard.press('Shift+Tab'); await page.keyboard.press('Tab');
      const btnRing = await page.evaluate(ringOf);
      check(`${at}: the focus shows on a row and on a toolbar button`, !!rowRing && rowRing.fv && (rowRing.outline || rowRing.shadow) && !!btnRing && btnRing.el === 'lib-add' && btnRing.outline, JSON.stringify({ rowRing, btnRing }));

      // ---- the reader ----
      await page.evaluate(() => document.activeElement?.blur());
      await openReader(page);
      const rd = await page.evaluate(() => {
        const v = document.querySelector('#viewer').getBoundingClientRect(), b = document.querySelector('#viewer-body');
        return { l: Math.round(v.left), r: Math.round(v.right), t: Math.round(v.top), b: Math.round(v.bottom), w: innerWidth, h: innerHeight,
          scrim: getComputedStyle(document.querySelector('#viewer')).boxShadow.includes('0px 0px 0px'), body: getComputedStyle(b).backgroundColor,
          card: (() => { const p = document.createElement('i'); p.style.color = 'var(--sc-muted)'; document.body.append(p); const c = getComputedStyle(p).color; p.remove(); return c; })(),
          askFirst: document.querySelector('.viewer-actions > :not([hidden])')?.id };
      });
      if (w === 390) check(`${at}: the reader fills the phone's screen`, rd.l === 0 && rd.t === 0 && rd.r === rd.w && rd.b === rd.h, JSON.stringify(rd));
      else check(`${at}: the reader is an overlay in the middle of the window, over a scrim`, rd.l > 0 && rd.r < rd.w && Math.abs(rd.l - (rd.w - rd.r)) <= 2 && rd.t > 0 && rd.b < rd.h && rd.scrim, JSON.stringify(rd));
      check(`${at}: the reader's page sits on the calm surface, Ask first`, rd.body === rd.card && rd.askFirst === 'viewer-ask', JSON.stringify(rd));
      await openEditor(page);
      const ed = await page.evaluate(() => {
        const pm = document.querySelector('#viewer .milkdown .ProseMirror'), h1 = pm.querySelector('h1'), root = getComputedStyle(document.documentElement);
        const px = v => { const p = document.createElement('div'); p.style.cssText = `position:absolute;width:${v}`; document.body.append(p); const x = p.getBoundingClientRect().width; p.remove(); return Math.round(x); };
        const vis = document.querySelector('#viewer .md-visual').getBoundingClientRect();
        const tok = v => { const p = document.createElement('i'); p.style.color = `var(${v})`; document.body.append(p); const c = getComputedStyle(p).color; p.remove(); return c; };
        const md = document.querySelector('#viewer .md-visual');
        return { font: getComputedStyle(pm).fontFamily, bg: getComputedStyle(document.querySelector('#viewer .milkdown')).backgroundColor, card: tok('--card'), paper: getComputedStyle(md).boxShadow !== 'none' && getComputedStyle(md).borderTopColor === tok('--border-strong'), h1: Math.round(parseFloat(getComputedStyle(h1).fontSize)), fs6: px('var(--fs-6)'), primary: getComputedStyle(document.querySelector('#viewer .milkdown')).getPropertyValue('--crepe-color-primary').trim(),
          brand: root.getPropertyValue('--brand').trim(), page: Math.round(vis.width), reading: px('var(--reading-w)'), avail: Math.round(document.querySelector('#viewer-body').clientWidth) };
      });
      check(`${at}: the editor is Milkdown in the socle's theme (Geist, headings on the scale, a page on the card colour, the reading width)`,
        /Geist/.test(ed.font) && ed.h1 === ed.fs6 && ed.primary !== '' && ed.bg === ed.card && ed.paper && ed.page <= ed.reading + 2, JSON.stringify(ed));
      const rcon = await page.evaluate(contrastOf, { text: '#viewer .milkdown .ProseMirror p', heading: '#viewer .milkdown .ProseMirror h1', title: '#viewer-name', path: '#viewer-path', ask: '#viewer-ask', tab: '#viewer-body .tab[aria-selected=true]' });
      check(`${at}: reader text reaches 4.5:1 (body, heading, title, path, Ask, tab)`, Object.values(rcon).every(v => v >= 4.5), JSON.stringify(rcon));
      const rwide = await page.evaluate(overflow);
      check(`${at}: the reader does not overflow sideways`, rwide.length === 0, rwide.slice(0, 5).join(' | '));
      if (w === 390) {
        const small = await page.evaluate(smallTargets, '#viewer');
        check(`${at}: every target of the reader is 40 px or more (U28)`, small.length === 0, small.slice(0, 8).join(' | '));
      }
      await page.focus('#viewer-name').catch(() => {}); await page.evaluate(() => document.querySelector('#viewer-close').focus()); await page.keyboard.press('Shift+Tab'); await page.keyboard.press('Tab');
      const closeRing = await page.evaluate(ringOf);
      check(`${at}: the focus shows on the reader's buttons`, !!closeRing && closeRing.el === 'viewer-close' && closeRing.outline, JSON.stringify(closeRing));
      if (w === 1440 && theme === 'light') { // the editor still edits and saves, from the new look
        await page.click('#viewer .milkdown .ProseMirror p'); await page.keyboard.press('End'); await page.keyboard.type(' Edited in D8.');
        await page.click('#viewer-save'); await idle(page);
        const saved = await page.evaluate(async () => (await (await fetch(`api/files/${lib.file.id}/text`)).json()).text);
        check(`${at}: an edit in the reader is saved`, /Edited in D8\./.test(saved) && (await page.textContent('#viewer-state')) === 'Saved', saved.slice(0, 120));
      }
      await page.click('#viewer-close'); await idle(page);
      check(`${at}: the reader closes`, await page.isHidden('#viewer'));
      if (w === 1440 && theme === 'light') { // an upload through the page's own input, the selection bar, the tiles
        await page.setInputFiles('#lib-upload-input', { name: 'Uploaded D8.txt', mimeType: 'text/plain', buffer: Buffer.from('uploaded\n') }); await idle(page);
        check(`${at}: an upload through the page lands in the list`, (await page.$$eval('#lib-list .lib-row[data-id] .name b', e => e.map(x => x.textContent))).includes('Uploaded D8.txt'));
        await page.check('#lib-list .lib-row[data-id] .pick'); await idle(page);
        const sel = await page.evaluate(() => { const s = document.querySelector('#lib-selbar'), b = s.getBoundingClientRect(); return { shown: !s.hidden, h: Math.round(b.height), bg: getComputedStyle(s).backgroundColor, soft: (() => { const p = document.createElement('i'); p.style.color = 'var(--brand-soft)'; document.body.append(p); const c = getComputedStyle(p).color; p.remove(); return c; })(), toolbar: document.querySelector('#lib-toolbar').getClientRects().length }; });
        check(`${at}: ticking a file shows the selection bar on the brand's soft colour, in the toolbar's place`, sel.shown && sel.bg === sel.soft && sel.toolbar === 0, JSON.stringify(sel));
        await page.click('#lib-sel-clear'); await idle(page);
        await page.click('.lib-views [data-view=tiles]'); await idle(page);
        const tiles = await page.evaluate(overflow);
        check(`${at}: the tiles do not overflow either`, tiles.length === 0 && await page.isVisible('#lib-list.v-tiles .lib-row[data-id]'), tiles.join(' | '));
        await page.click('.lib-views [data-view=details]'); await idle(page);
      }
    }
  }
  // clean up: the folder goes (to the trash), the old interface comes back
  await page.evaluate(async folder => { await fetch('api/library/folder/delete', { method: 'POST', headers: { 'X-Talixio': '1', 'content-type': 'application/json' }, body: JSON.stringify({ path: folder, recursive: true }) }); }, FOLDER);
  await page.setViewportSize({ width: 1280, height: 860 });
  await page.goto(`${base}/?ui=old#chat`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  check('files: back in the old interface after the pass', await page.evaluate(() => uiMode()) === 'old');
};
