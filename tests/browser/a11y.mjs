// Redesign D14: the accessibility and responsive pass over the whole interface, and one path through it
// with the keyboard. Every view of the VIEWS map (To handle included) at 1440, 1280, 1024, 768 and 390 px, light and dark:
// nothing wider than the window, no text spilling out of its box or squeezed to a few words a line, text at 4.5:1 (3:1 when
// large), field borders at 3:1 (the socle's --input), a name on every control, 40 px targets on a phone, one main landmark
// named after the page, aria-current on the current entry of the navigation. With the keyboard, at 1440 and 390: a skip
// link first, then every stop shows a focus ring; the dialogs and menus (palette, New, account, space, card editor, move
// sheet, reader, the agents' settings, More) open on Enter, take the focus, close on Escape and give it back. Reduced motion
// leaves nothing moving; at 200 % zoom (1280 px wide, so 640 px of page) nothing is lost sideways.
// Then the journey: sign in, chat, send a message, the palette, Tasks, a new task, Files, a file, To handle, Pilotage,
// Settings › Appearance and its technical details, by the keyboard wherever the page allows it.
// 1.88.0 (D15b): the check of the old interface without D14 (a11y-old.json) went with Classic.
// C2 (cleanupC2): the audit's leftovers closed: one h1 per page, named like main; a click on the reader's backdrop shuts it;
// Settings' tabs at 44 px on a phone; at 200 % zoom an approval leaves the thread room; a chart's dates stay in their
// column (the audit no longer lets words spill into an empty neighbour); the shell draws its pictures from the sprite.
import { execFileSync } from 'node:child_process';
import { join } from 'node:path';
import { idle, track } from './flows.mjs';

const VIEWS = ['home', 'chat', 'inbox', 'notifications', 'board', 'library', 'tasks', 'jobs', 'mail', 'people', 'apps', 'agents', 'rules', 'memory', 'privacy', 'activity', 'settings', 'talia'];
const FOLDER = '/A11y D14';

/** The checks run in the page: everything visible, one pass. */
export const AUDIT = () => {
  const vis = e => !!e && e.getClientRects().length > 0 && e.checkVisibility({ contentVisibilityAuto: true }) && getComputedStyle(e).visibility !== 'hidden' && !e.closest('[hidden],[aria-hidden=true],[inert]');
  const cv = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
  const rgb = col => { cv.clearRect(0, 0, 1, 1); cv.fillStyle = '#000'; cv.fillStyle = col; cv.fillRect(0, 0, 1, 1); return [...cv.getImageData(0, 0, 1, 1).data]; };
  const lum = ([r, g, b]) => [r, g, b].map(v => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; }).reduce((a, v, i) => a + v * [0.2126, 0.7152, 0.0722][i], 0);
  const blend = (fg, bg) => { const a = fg[3] / 255; return [0, 1, 2].map(i => Math.round(fg[i] * a + bg[i] * (1 - a))).concat(255); };
  const bgOf = e => {
    const layers = [];
    for (let x = e; x; x = x.parentElement) { const c = rgb(getComputedStyle(x).backgroundColor); if (c[3] > 0) { layers.push(c); if (c[3] === 255) break; } }
    let base = layers.length && layers[layers.length - 1][3] === 255 ? layers.pop() : rgb(getComputedStyle(document.body).backgroundColor);
    if (base[3] !== 255) base = [255, 255, 255, 255];
    while (layers.length) base = blend(layers.pop(), base);
    return base;
  };
  const ratio = (fg, bg) => { const a = lum(fg), b = lum(bg); return Math.round(100 * (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05)) / 100; };
  const path = e => { const p = []; for (let x = e; x && x !== document.body && p.length < 3; x = x.parentElement) p.unshift(x.tagName.toLowerCase() + (x.id ? '#' + x.id : '') + (typeof x.className === 'string' && x.className ? '.' + x.className.trim().split(/\s+/)[0] : '')); return p.join('>'); };
  const clipped = e => { for (let x = e.parentElement; x && x !== document.body; x = x.parentElement) { const o = getComputedStyle(x).overflowX; if (o !== 'visible') return true; } return false; };
  const out = { overflow: [], spill: [], squeezed: [], contrast: [], ui: [], names: [], small: [] };
  out.doc = document.documentElement.scrollWidth - document.documentElement.clientWidth;
  for (const e of [...document.body.querySelectorAll('*')].filter(vis)) {
    const r = e.getBoundingClientRect(), cs = getComputedStyle(e);
    if (r.width > 0 && (r.right > innerWidth + 1 || r.left < -1) && !clipped(e) && cs.position !== 'fixed') out.overflow.push(path(e));
    const own = [...e.childNodes].some(n => n.nodeType === 3 && n.textContent.trim());
    const hiddenText = cs.clip === 'rect(0px, 0px, 0px, 0px)' || r.width <= 2 || +cs.opacity === 0;
    if (own && !hiddenText) {
      // a box whose words run out of it (no ellipsis, nothing clipping them) over its neighbour, or a paragraph squeezed to a word or two a line
      // C2: into an empty neighbour too (a chart's axis used to be let off: its dates now keep to their columns)
      if (cs.display !== 'inline' && cs.overflowX === 'visible' && e.scrollWidth > e.clientWidth + 1 && !e.matches('input,select,textarea,button,svg *')) out.spill.push(`${path(e)} "${e.textContent.trim().slice(0, 20)}"`);
      if (e.tagName === 'P' && e.textContent.trim().split(/\s+/).length >= 8 && r.width < 12 * parseFloat(cs.fontSize)) out.squeezed.push(`${path(e)} ${Math.round(r.width)}px`);
      if (!(e.disabled || e.closest('[disabled],[aria-disabled=true]'))) {
        let op = 1; for (let x = e; x; x = x.parentElement) op *= +getComputedStyle(x).opacity;
        const bg = bgOf(e); let fg = blend(rgb(cs.color), bg); if (op < 1) fg = blend([...fg.slice(0, 3), Math.round(op * 255)], bg);
        const q = ratio(fg, bg), big = parseFloat(cs.fontSize) >= 24 || (parseFloat(cs.fontSize) >= 18.6 && +cs.fontWeight >= 700);
        if (q < (big ? 3 : 4.5)) out.contrast.push(`${path(e)} "${e.textContent.trim().slice(0, 20)}" ${q}`);
      }
    }
    // a field's edge at 3:1: its own border, or the box that frames it (the composer, the quick add's line, a search's label)
    if (e.matches('input:not([type=hidden],[type=checkbox],[type=radio],[type=range],[type=file]), select, textarea') && !e.disabled && !e.closest('.qadd.compact, .command-head')) {
      let best = 0;
      for (let x = e, i = 0; x && i < 3; x = x.parentElement, i++) {
        const xs = getComputedStyle(x), out2 = bgOf(x.parentElement);
        if (parseFloat(xs.borderBottomWidth) > 0) best = Math.max(best, ratio(blend(rgb(xs.borderBottomColor), out2), out2));
        else if (x === e) best = Math.max(best, ratio(blend(rgb(xs.backgroundColor), out2), out2));
      }
      if (best < 3) out.ui.push(`${path(e)} ${best}`);
    }
    if (e.matches('button, a[href], [role=button], [role=tab], [role=menuitem], [role=option], input:not([type=hidden]), select, textarea, [role=switch], [role=checkbox]')) {
      let n = (e.getAttribute('aria-label') || '').trim() || (e.getAttribute('aria-labelledby') || '').split(' ').map(i => document.getElementById(i)?.textContent || '').join(' ').trim();
      if (!n) { const c = e.cloneNode(true); c.querySelectorAll('[aria-hidden=true]').forEach(x => x.remove()); n = c.textContent.trim(); }
      if (!n && e.matches('input,select,textarea')) n = [...(e.labels || [])].map(l => l.textContent).join('').trim() || e.placeholder || (['submit', 'button'].includes(e.type) ? e.value : '');
      if (!n) n = e.title || e.querySelector('img[alt]')?.alt || '';
      if (!n) out.names.push(path(e));
      // targets: a link inside a sentence is exempt (WCAG 2.5.8), so is a title stretched over its row
      const stretched = ['::after', '::before'].some(p => getComputedStyle(e, p).position === 'absolute');
      const inline = e.tagName === 'A' && cs.display === 'inline' && [...e.parentElement.childNodes].some(n => n.nodeType === 3 && n.textContent.trim());
      const box = e.matches('input[type=checkbox],input[type=radio]') ? (e.closest('label') || e.labels?.[0] || e).getBoundingClientRect() : r;
      if (!stretched && !inline && (box.height < 40 || box.width < 40)) out.small.push(`${path(e)} ${Math.round(box.width)}x${Math.round(box.height)}`);
    }
  }
  const mains = [...document.querySelectorAll('main, [role=main]')].filter(vis);
  const view = document.querySelector('main > .view:not([hidden])');
  const cur = [...document.querySelectorAll('.rail a[aria-current=page]')], active = [...document.querySelectorAll('.rail a.active')];
  out.land = { mains: mains.length, name: mains[0]?.getAttribute('aria-label') || '', view: view?.id, cur: cur.map(a => a.dataset.view), active: active.map(a => a.dataset.view),
    shown: cur.filter(vis).map(a => a.dataset.view), more: vis(document.getElementById('more-btn')) && document.getElementById('more-btn').classList.contains('active') };
  return out;
};

/** Tabs through the page from the top: each stop's ring (its own, or the box it sits in that shows :focus-within). */
async function tabStops(page, max = 160) {
  // from the top of the page, as after a load: the body takes the focus, so the next Tab starts from the start
  await page.evaluate(() => { document.activeElement?.blur(); window.scrollTo(0, 0); const b = document.body; b.tabIndex = -1; b.focus(); b.removeAttribute('tabindex'); });
  const seen = [], noRing = [];
  let first = null;
  for (let i = 0; i < max; i++) {
    await page.keyboard.press('Tab');
    const r = await page.evaluate(() => {
      const e = document.activeElement; if (!e || e === document.body) return null;
      const ring = x => { const c = getComputedStyle(x); return (c.outlineStyle !== 'none' && parseFloat(c.outlineWidth) >= 1) || /0px 0px 0px [1-9]/.test(c.boxShadow); };
      let ok = ring(e); for (let x = e.parentElement, i = 0; !ok && x && i < 3; x = x.parentElement, i++) ok = x.matches(':focus-within') && ring(x);
      e.__a11y ??= (window.__a11yN = (window.__a11yN || 0) + 1);
      const p = []; for (let x = e; x && x !== document.body && p.length < 3; x = x.parentElement) p.unshift(x.tagName.toLowerCase() + (x.id ? '#' + x.id : '') + (typeof x.className === 'string' && x.className ? '.' + x.className.trim().split(/\s+/)[0] : ''));
      return { k: e.__a11y, p: p.join('>'), ok: ok || e.tagName === 'IFRAME', skip: e.classList.contains('skip-link') };
    });
    if (!r) continue;
    if (first === null) first = r;
    else if (r.k === first.k) break;
    if (seen.includes(r.k)) continue; // a time field's parts: one element
    seen.push(r.k); if (!r.ok) noRing.push(r.p);
  }
  return { n: seen.length, noRing: [...new Set(noRing)], first };
}

const show = async (page, v) => { await page.evaluate(h => { location.hash = h; }, '#' + v); await idle(page); };
const settle = page => page.evaluate(() => Promise.race([new Promise(r => setTimeout(r, 1000)),
  Promise.all(document.getAnimations().filter(a => a.playState === 'running' && a.effect?.getComputedTiming().endTime !== Infinity).map(a => a.finished.catch(() => {})))]));
const brief = (a, n = 4) => a.slice(0, n).join(' | ');

export default async (ctx) => {
  const { page, base, check } = ctx;
  // ---- content to look at (a note to open; the suites before left tasks and a contact may exist) ----
  await page.goto(`${base}/?d14=1#library`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  const made = await page.evaluate(async f => { await post('api/library/folder', { path: f }).catch(() => {}); await post('api/library/note', { folder: f, name: 'Reading list', content: '# Reading list\n\nThree articles on the planning of a small team.' });
    const person = (await post('api/contacts', { name: 'Ada Example (D14)', company: 'Example Works' })).contact?.id;
    return { card: (await post('api/board', { title: 'Call the venue (D14 audit)' })).card.id, person }; }, FOLDER);
  await page.evaluate(() => { try { localStorage.setItem(LSK + 'talixio.board', JSON.stringify({ space: '' })); } catch {} });
  try {
    // ---- every view, five widths, light and dark ----
    for (const w of [1440, 1280, 1024, 768, 390]) {
      await page.setViewportSize({ width: w, height: w < 500 ? 844 : 900 });
      for (const v of VIEWS) {
        await show(page, v);
        for (const th of ['light', 'dark']) {
          await page.evaluate(t => { document.documentElement.dataset.theme = t; }, th); await settle(page);
          const a = await page.evaluate(`(${AUDIT})()`), at = `a11y next ${v} ${w} ${th}`;
          check(`${at}: nothing wider than the window`, a.doc <= 0 && a.overflow.length === 0, `${a.doc} ${brief(a.overflow)}`);
          check(`${at}: no text spilling out of its box or squeezed`, a.spill.length === 0 && a.squeezed.length === 0, brief([...a.spill, ...a.squeezed]));
          check(`${at}: text at 4.5:1 (3:1 large)`, a.contrast.length === 0, brief(a.contrast));
          check(`${at}: field edges at 3:1`, a.ui.length === 0, brief(a.ui));
          check(`${at}: every control has a name`, a.names.length === 0, brief(a.names));
          if (w === 390) check(`${at}: targets of 40 px at least on a phone`, a.small.length === 0, brief(a.small, 6));
          if (th === 'light') {
            const L = a.land;
            check(`${at}: one main landmark, named after the page`, L.mains === 1 && L.name.length > 1, JSON.stringify(L));
            check(`${at}: aria-current=page on the current entry, and only there`, L.cur.length >= 1 && JSON.stringify(L.cur) === JSON.stringify(L.active), JSON.stringify(L));
            // what shows marks the page: its entry, or on a phone More when the page lives in it
            check(`${at}: the navigation on screen shows where you are`, L.shown.length >= 1 || (w === 390 && L.more), JSON.stringify(L));
          }
        }
      }
    }
    await page.evaluate(() => { delete document.documentElement.dataset.theme; });

    // ---- the keyboard: a skip link, then a ring at every stop ----
    for (const w of [1440, 390]) {
      await page.setViewportSize({ width: w, height: w < 500 ? 844 : 900 });
      for (const v of VIEWS) {
        await show(page, v);
        const t = await tabStops(page);
        check(`a11y next ${v} ${w}: the first Tab stop is the skip link, and every stop shows a focus ring`, t.first?.skip && t.n >= 3 && t.noRing.length === 0, `${t.n} ${JSON.stringify(t.first)} ${brief(t.noRing)}`);
      }
    }
    await page.setViewportSize({ width: 1440, height: 900 }); await show(page, 'board');
    await page.evaluate(() => { const b = document.body; b.tabIndex = -1; b.focus(); b.removeAttribute('tabindex'); }); await page.keyboard.press('Tab'); await page.keyboard.press('Enter');
    const skipped = await page.evaluate(() => ({ main: document.activeElement === document.querySelector('main'), hash: location.hash }));
    check('a11y next: Enter on the skip link puts the focus on the page, not in the sidebar, and stays on the page', skipped.main && skipped.hash === '#board', JSON.stringify(skipped));

    // ---- dialogs and menus: Enter opens, the focus goes in, Escape shuts and gives it back ----
    const DIALOGS = [['palette', 'chat', '#input', '#palette[open]', 'Control+k'], ['New menu', 'chat', '#new-btn', '#new-menu:not([hidden])'], ['account menu', 'chat', '#account-btn', '#account-menu:not([hidden])'],
      ['space menu', 'chat', '#rail-space-btn', '#rail-space-menu:not([hidden])'], ['card editor', 'board', '#view-board .kcard', '#card-dialog[open]'], ['move sheet', 'board', '#view-board .kcard .kmore', '#move-sheet[open]'],
      ['reader', 'library', '#view-library .lib-row[data-id]', '#viewer:not([hidden])'], ['Agents settings', 'agents', '#ab-set-btn', '#ab-set-menu:not([hidden])'], ['More', 'chat', '#more-btn', '#more-sheet:not([hidden])', 'Enter', true]];
    for (const w of [1440, 1024, 390]) {
      await page.setViewportSize({ width: w, height: w < 500 ? 844 : 900 });
      for (const [n, v, opener, open, key = 'Enter', phone] of DIALOGS) {
        if (!!phone !== (w === 390) && phone) continue;
        if ((w === 390) && ['New menu', 'account menu', 'space menu'].includes(n)) continue; // in More on a phone
        await show(page, v);
        if (n === 'reader') { await page.click(`#view-library .lib-folder:has-text("${FOLDER.slice(1)}")`); await idle(page); }
        const el = page.locator(opener).first();
        await el.focus(); await page.keyboard.press(key); await page.waitForSelector(open, { timeout: 5000 }).catch(() => {}); await settle(page);
        // the menus put the focus on their first item in the next frame
        await page.waitForFunction(s => !!document.querySelector(s)?.contains(document.activeElement), open, { timeout: 2000 }).catch(() => {});
        const st = await page.evaluate(s => { const d = document.querySelector(s); return { open: !!d, inside: !!d?.contains(document.activeElement), at: document.activeElement?.id || document.activeElement?.tagName }; }, open);
        // the pointer rests where the last click was, on the task's title or not: its edge shows only under it, so it is put there
        if (n === 'card editor') { await page.hover('#cd-title'); await settle(page); }
        const a = await page.evaluate(`(${AUDIT})()`);
        await page.keyboard.press('Escape'); await page.waitForTimeout(150); await idle(page);
        const back = await page.evaluate(([s, o]) => ({ shut: !document.querySelector(s), back: !!document.activeElement?.matches(o) }), [open, opener]);
        check(`a11y next ${n} ${w}: opens from the keyboard and takes the focus`, st.open && st.inside, JSON.stringify(st));
        check(`a11y next ${n} ${w}: Escape shuts it and the focus goes back`, back.shut && back.back, JSON.stringify(back));
        check(`a11y next ${n} ${w}: inside it, nothing too wide, text at 4.5:1, fields at 3:1, names`, a.doc <= 0 && !a.overflow.length && !a.contrast.length && !a.ui.length && !a.names.length,
          brief([...a.overflow, ...a.contrast, ...a.ui, ...a.names]));
        if (!back.shut) await page.evaluate(() => { document.querySelectorAll('dialog[open]').forEach(d => d.close()); closeViewer(); });
      }
    }
    // the reader keeps Tab inside it
    await page.setViewportSize({ width: 1280, height: 860 }); await show(page, 'library');
    await page.click(`#view-library .lib-folder:has-text("${FOLDER.slice(1)}")`); await idle(page);
    await page.locator('#view-library .lib-row[data-id]').first().focus(); await page.keyboard.press('Enter'); await page.waitForSelector('#viewer:not([hidden])');
    let out = false; for (let i = 0; i < 40 && !out; i++) { await page.keyboard.press('Tab'); out = await page.evaluate(() => !document.getElementById('viewer').contains(document.activeElement)); }
    check('a11y next: Tab stays inside the open reader', !out);
    await page.keyboard.press('Escape'); await idle(page);

    // ---- reduced motion: nothing moves ----
    await page.emulateMedia({ reducedMotion: 'reduce' });
    for (const v of ['chat', 'board', 'library', 'settings']) {
      await show(page, v);
      const moving = await page.evaluate(() => [...document.querySelectorAll('*')].filter(e => { const c = getComputedStyle(e); return c.transitionDuration.split(',').some(d => parseFloat(d) > 0) || (c.animationName !== 'none' && parseFloat(c.animationDuration) > 0); })
        .map(e => e.id || e.className?.baseVal || e.className || e.tagName).slice(0, 5));
      check(`a11y next ${v}: with reduced motion asked, no transition or animation`, moving.length === 0, JSON.stringify(moving));
    }
    await page.emulateMedia({ reducedMotion: null });

    await cleanupC2(ctx);

    // ---- 200 % zoom at 1280 px: 640 px of page, 430 high ----
    await page.setViewportSize({ width: 640, height: 430 });
    for (const v of VIEWS) {
      await show(page, v);
      const a = await page.evaluate(`(${AUDIT})()`);
      check(`a11y next ${v} at 200 %: nothing lost sideways, text at 4.5:1`, a.doc <= 0 && !a.overflow.length && !a.spill.length && !a.contrast.length, brief([...a.overflow, ...a.spill, ...a.contrast]));
    }
  } finally {
    await page.setViewportSize({ width: 1280, height: 860 });
    await page.evaluate(async ([f, m]) => { await post('api/library/folder/delete', { path: f, recursive: true }).catch(() => {}); await post(`api/board/${m.card}/delete`).catch(() => {}); if (m.person) await post(`api/contacts/${m.person}/delete`).catch(() => {}); }, [FOLDER, made]);
  }

  await journey(ctx);
  await page.goto(`${base}/#chat`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
};

/** C2: the D14 audit's and D15's leftovers, each closed and checked here. Leaves the window at 1280 x 860, light. */
export async function cleanupC2({ page, check, root, data }) {
  const at = (w, h) => page.setViewportSize({ width: w, height: h });
  const reload = async () => { await page.reload(); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page); };
  // ---- one heading of level 1 on every page, out of sight, named like main ----
  for (const w of [1440, 390]) {
    await at(w, w < 500 ? 844 : 900);
    for (const v of VIEWS) {
      await show(page, v);
      const h = await page.evaluate(() => {
        const shown = e => !e.closest('[hidden],[inert],[aria-hidden=true]') && getComputedStyle(e).display !== 'none' && getComputedStyle(e).visibility !== 'hidden';
        const ones = [...document.querySelectorAll('h1, [role=heading][aria-level="1"]')].filter(shown), main = document.querySelector('#shell main');
        const b = ones[0]?.getBoundingClientRect();
        return { n: ones.length, text: ones.map(e => e.textContent.trim()), name: main.getAttribute('aria-label') || '', inMain: !!ones[0] && main.contains(ones[0]), size: b ? Math.max(b.width, b.height) : -1 };
      });
      check(`a11y C2 ${v} ${w}: one heading of level 1, in main, named like main, out of sight`, h.n === 1 && h.inMain && h.name.length > 1 && h.text[0] === h.name && h.size <= 1, JSON.stringify(h));
    }
  }
  // ---- Settings' section tabs: 44 px on a phone ----
  await at(390, 844); await show(page, 'settings/security');
  const tabs = await page.evaluate(() => [...document.querySelectorAll('#view-settings .set-tabs [role=tab]')].filter(e => e.getClientRects().length).map(e => Math.round(e.getBoundingClientRect().height)));
  check('a11y C2 settings 390: the section tabs are 44 px high', tabs.length >= 2 && Math.min(...tabs) >= 44, JSON.stringify(tabs));
  // ---- a chart's dates stay inside their column and the chart, in English and in French ----
  for (const lang of ['en', 'fr']) {
    await page.evaluate(l => { try { localStorage.setItem(LSK + 'talixio.lang', l); } catch {} }, lang); await reload();
    for (const w of [1440, 768, 640, 390]) {
      await at(w, w < 500 ? 844 : 900); await show(page, 'activity'); await page.waitForSelector('#usage .chart .col', { timeout: 4000 });
      const x = await page.evaluate(() => {
        const plot = document.querySelector('#usage .plot').getBoundingClientRect(), spans = [...document.querySelectorAll('#usage .x-axis span')].filter(s => s.textContent.trim());
        const bad = [];
        spans.forEach((s, i) => {
          const b = s.getBoundingClientRect(), g = document.createRange(); g.selectNodeContents(s); const t = g.getBoundingClientRect(), cs = getComputedStyle(s);
          const inside = t.left >= b.left - 1 && t.right <= b.right + 1, cut = cs.overflowX === 'hidden' && cs.textOverflow === 'ellipsis' && s.title === s.textContent.trim();
          if (!inside && !cut) bad.push(`"${s.textContent.trim()}" runs out of its column (${Math.round(t.left)}-${Math.round(t.right)} in ${Math.round(b.left)}-${Math.round(b.right)})`);
          const shows = inside ? t : b; // what is drawn: the words, or the column that cuts them
          if (shows.left < plot.left - 1 || shows.right > plot.right + 1) bad.push(`"${s.textContent.trim()}" out of the chart`);
          const n = spans[i + 1]?.getBoundingClientRect(); if (n && b.right > n.left + 1) bad.push(`"${s.textContent.trim()}" over the next date`);
        });
        return { n: spans.length, last: spans.at(-1)?.textContent.trim(), bad };
      });
      check(`a11y C2 activity ${lang} ${w}: the chart's dates stay in their column and inside the chart, Today last`, x.n >= 4 && /^(Today|Aujourd)/.test(x.last || '') && x.bad.length === 0, JSON.stringify(x));
      const a = await page.evaluate(`(${AUDIT})()`);
      check(`a11y C2 activity ${lang} ${w}: no text spilling, into an empty neighbour or not`, a.spill.length === 0, brief(a.spill));
    }
  }
  await page.evaluate(() => { try { localStorage.removeItem(LSK + 'talixio.lang'); } catch {} }); await reload();
  // ---- the reader: a click on its darkened backdrop shuts it, like Escape, and the page behind does not get it ----
  const C2 = '/A11y C2';
  await at(1280, 860);
  await page.evaluate(async f => { await post('api/library/folder', { path: f }).catch(() => {}); await post('api/library/note', { folder: f, name: 'Backdrop', content: '# Backdrop\n\nA click beside the reader shuts it.' }); }, C2);
  await show(page, 'chat'); await show(page, 'library');
  await page.click(`#view-library .lib-folder:has-text("${C2.slice(1)}")`); await idle(page);
  await page.locator('#view-library .lib-row[data-id]').first().focus(); await page.keyboard.press('Enter'); await page.waitForSelector('#viewer:not([hidden])'); await settle(page);
  const spot = await page.evaluate(() => {
    const b = document.getElementById('viewer').getBoundingClientRect(), x = Math.round(Math.min(innerWidth - 4, b.right + 16)), y = Math.round(b.top + 80);
    window.__c2hits = 0; document.querySelector('#shell main').addEventListener('click', () => { window.__c2hits++; });
    return { x, y, beside: b.right < innerWidth - 8 };
  });
  await page.mouse.click(spot.x, spot.y); await idle(page);
  const shut = await page.evaluate(() => ({ shut: document.getElementById('viewer').hidden, page: window.__c2hits, focus: !!document.activeElement?.matches('#view-library .lib-row[data-id]') }));
  check('a11y C2 reader 1280: a click on the darkened backdrop shuts the reader, the page behind does not get it, the focus goes back to the file',
    spot.beside && shut.shut && shut.page === 0 && shut.focus, JSON.stringify({ spot, shut }));
  if (!shut.shut) await page.evaluate(() => closeViewer());
  await page.evaluate(async f => { await post('api/library/folder/delete', { path: f, recursive: true }).catch(() => {}); }, C2);
  // ---- 200 % zoom (640 x 430): an approval docked over the composer leaves the thread room, and scrolls ----
  const title = 'Call the bank about the zoom check (C2), then write down what they said in the shared notes';
  const php = `$a=\\Talixio\\App::fromEnv();$a->approvals()->request('board_add',['title'=>'${title}'],\\Talixio\\Tools::brief('board_add',['title'=>'${title}']));`;
  execFileSync('php', ['-r', "require '" + join(root, 'src/autoload.php') + "';" + php], { env: { ...process.env, TALIXIO_DATA_DIR: data, TALIXIO_STORE: join(data, 'store'), TALIXIO_PROVIDER: 'echo', TALIXIO_WEB_PASSWORD: 'pw' } });
  await at(640, 430); await reload(); await show(page, 'chat');
  await page.waitForSelector('#approvals .approval', { timeout: 8000 }); await settle(page);
  const z = await page.evaluate(() => {
    const ap = document.getElementById('approvals'), h = e => Math.round(e.getBoundingClientRect().height);
    const thread = h(document.getElementById('thread')), box = ap.getBoundingClientRect(), out = [];
    for (const b of ap.querySelectorAll('.approval [data-d]')) { // each button scrolled to, inside the box and the window
      b.scrollIntoView({ block: 'nearest' }); const r = b.getBoundingClientRect();
      if (r.top < box.top - 1 || r.bottom > box.bottom + 1 || r.bottom > innerHeight) out.push(b.dataset.d);
    }
    return { thread, approvals: h(ap), win: innerHeight, n: ap.querySelectorAll('.approval').length, scrolls: ap.scrollHeight <= ap.clientHeight + 1 || ['auto', 'scroll'].includes(getComputedStyle(ap).overflowY),
      reach: out.length === 0, out, after: h(document.getElementById('thread')) };
  });
  check('a11y C2 chat at 200 %: with an approval docked, the thread keeps 100 px, the approvals scroll and their buttons can be reached',
    z.n >= 1 && z.thread >= 100 && z.after === z.thread && z.scrolls && z.reach, JSON.stringify(z));
  await page.evaluate(async () => { for (const x of (await api('api/approvals')).approvals.filter(a => JSON.stringify(a).includes('zoom check (C2)'))) await post(`api/approvals/${x.id}/reject`).catch(() => {}); });
  // ---- the shell's pictures come from the sprite: no drawing of its own left in the page (a QR code is
  // made for its address: on a server that can give Talia, her page holds one) ----
  await at(1440, 900); await reload();
  const own = [];
  const drawn = () => [...document.querySelectorAll('svg')].filter(s => !s.matches('body > svg') && !s.closest('symbol, .logo, .qr') && !s.matches('.logo, .pring, .pspark') && !s.querySelector('use[href^="#i-"]'))
    .map(s => { const p = []; for (let x = s.parentElement; x && x !== document.body && p.length < 2; x = x.parentElement) p.unshift(x.tagName.toLowerCase() + (x.id ? '#' + x.id : '')); return p.join('>'); });
  for (const v of VIEWS) { await show(page, v); own.push(...await page.evaluate(drawn)); }
  await show(page, 'chat');
  await page.click('#account-btn'); await page.waitForSelector('#account-menu:not([hidden])'); own.push(...await page.evaluate(drawn)); await page.keyboard.press('Escape');
  const card = await page.evaluate(async () => (await post('api/board', { title: 'Pictures from the sprite (C2)' })).card.id);
  await show(page, 'board'); await page.locator('#view-board .kcard', { hasText: 'Pictures from the sprite (C2)' }).first().click(); await page.waitForSelector('#card-dialog[open]'); own.push(...await page.evaluate(drawn));
  const sizes = await page.evaluate(() => { const w = s => Math.round(document.querySelector(s)?.getBoundingClientRect().width || 0); return { close: w('#cd-close svg'), toggle: w('#rail-toggle svg'), account: w('#account-btn .chev'), space: w('#rail-space-btn .chev') }; });
  await page.keyboard.press('Escape'); await idle(page);
  await page.evaluate(async id => { await post(`api/board/${id}/delete`).catch(() => {}); }, card);
  check('a11y C2: the shell, the account menu and the task editor draw no picture of their own: every icon is the sprite\'s', own.length === 0, brief([...new Set(own)], 8));
  check('a11y C2: the sprite\'s icons keep the old drawings\' sizes (16 px, the sidebar fold 18, the account chevron 15)', sizes.close === 16 && sizes.toggle === 18 && sizes.account === 15 && sizes.space === 16, JSON.stringify(sizes));
  await at(1280, 860);
}

/** One path through the interface, with the keyboard wherever the page allows it. Its own browser page: it signs in. */
async function journey({ browser, base, check }) {
  const p = await browser.newPage({ viewport: { width: 1280, height: 860 } });
  await p.addInitScript(track);
  const errors = []; p.on('pageerror', e => errors.push(e.message));
  const key = (...k) => k.reduce((q, x) => q.then(() => p.keyboard.press(x)), Promise.resolve());
  const tabTo = async (sel, text = '', max = 120) => {
    for (let i = 0; i < max; i++) { await p.keyboard.press('Tab'); if (await p.evaluate(([s, x]) => !!document.activeElement?.matches(s) && document.activeElement.textContent.includes(x), [sel, text])) return true; }
    return false;
  };
  const palette = async words => { await key('Control+k'); await p.waitForSelector('#palette[open]'); await p.keyboard.type(words); await key('Enter'); await idle(p); };
  let card = null;
  try {
    await p.goto(`${base}/#chat`); await p.waitForSelector('#password');
    check('a11y journey: the sign-in page puts the focus in its password field', await p.evaluate(() => document.activeElement?.id === 'password'));
    await p.keyboard.type('pw'); await key('Enter');
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    check('a11y journey: signed in with the keyboard, on the chat, the skip link first', await p.evaluate(() => !!document.querySelector('.skip-link') && !document.getElementById('view-chat').hidden));
    await palette('New message');
    check('a11y journey: the palette\'s New message puts the focus in the message field', await p.evaluate(() => document.activeElement?.id === 'input'));
    const before = await p.locator('#thread .msg').count();
    await p.keyboard.type('Plan my week, please (D14 journey)'); await key('Enter');
    await p.waitForFunction(n => document.querySelectorAll('#thread .msg').length >= n + 2 && !document.querySelector('#composer.busy'), before, { timeout: 15000 }).catch(() => {});
    check('a11y journey: Enter sends the message and the answer comes', await p.evaluate(() => [...document.querySelectorAll('#thread .msg')].some(m => m.textContent.includes('D14 journey'))));
    await palette('Tasks');
    check('a11y journey: the palette goes to Tasks', await p.evaluate(() => location.hash.startsWith('#board') && !document.getElementById('view-board').hidden));
    await palette('New task'); await p.waitForSelector('#card-dialog[open]');
    check('a11y journey: New task opens the editor with the focus on the title', await p.evaluate(() => document.activeElement?.id === 'cd-title'));
    await p.keyboard.type('Book the team offsite (D14)'); await key('Enter'); await idle(p);
    card = await p.evaluate(async () => (await api('api/board')).cards.find(c => c.title === 'Book the team offsite (D14)')?.id || null);
    check('a11y journey: Enter saves the task, and it is on the board', !!card && await p.evaluate(() => !document.getElementById('card-dialog').open && [...document.querySelectorAll('#view-board .kcard')].some(c => c.textContent.includes('offsite (D14)'))));
    await p.evaluate(async f => { await post('api/library/folder', { path: f }).catch(() => {}); await post('api/library/note', { folder: f, name: 'Offsite ideas', content: '# Offsite ideas\n\nA quiet place near a station.' }); }, FOLDER);
    await palette('Files');
    check('a11y journey: the palette goes to Files', await p.evaluate(() => !document.getElementById('view-library').hidden));
    const folder = await tabTo('#view-library .lib-folder', FOLDER.slice(1));
    await key('Enter'); await idle(p);
    const row = await tabTo('#view-library .lib-row[data-id]');
    await key('Enter'); await p.waitForSelector('#viewer:not([hidden])', { timeout: 5000 }).catch(() => {});
    check('a11y journey: Tab reaches the folder and the file, Enter opens the reader with the focus in it', folder && row && await p.evaluate(() => !document.getElementById('viewer').hidden && document.getElementById('viewer').contains(document.activeElement)));
    await key('Escape'); await idle(p);
    check('a11y journey: Escape shuts the reader, the focus back on the file', await p.evaluate(() => document.getElementById('viewer').hidden && !!document.activeElement?.matches('.lib-row[data-id]')));
    await palette('To handle');
    check('a11y journey: the palette goes to To handle', await p.evaluate(() => !document.getElementById('view-inbox').hidden && document.querySelector('.rail a[data-view=inbox]').getAttribute('aria-current') === 'page'));
    await palette('Pilotage');
    check('a11y journey: then to Agents, by its former name', await p.evaluate(() => !document.getElementById('view-agents').hidden && document.querySelector('main').getAttribute('aria-label') === document.querySelector('.rail .nav a[data-view=agents] span').textContent));
    await palette('Essentials');
    check('a11y journey: the palette opens Settings › Essentials', await p.evaluate(() => !document.getElementById('view-settings').hidden && location.hash.includes('essentials')));
    const tab = await tabTo('#view-settings [role=tab]');
    for (let i = 0; i < 6 && !(await p.evaluate(() => /Appearance|Apparence/.test(document.activeElement?.textContent || ''))); i++) await key('ArrowRight');
    await key('Enter');
    const box = await tabTo('#ui-tech');
    check('a11y journey: Tab and the arrows reach Appearance and its technical details', tab && box);
    await key('Space');
    const on = await p.evaluate(() => document.documentElement.classList.contains('show-tech') && document.getElementById('ui-tech').checked);
    await key('Space');
    check('a11y journey: Space turns the technical details on and off again', on && await p.evaluate(() => !document.documentElement.classList.contains('show-tech')));
    check('a11y journey: no error in the page', errors.length === 0, errors.slice(0, 3).join(' | '));
  } finally {
    await p.evaluate(async ([id, f]) => { if (id) await post(`api/board/${id}/delete`).catch(() => {}); await post('api/library/folder/delete', { path: f, recursive: true }).catch(() => {}); }, [card, FOLDER]).catch(() => {});
    await p.close();
  }
}
