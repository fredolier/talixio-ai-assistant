// 1.69.0 (the assessor's Q8): one button, two fixed heights, across the views; the EU badge is flat.
// 1.73.0 (redesign D1): the same measure again in the new interface's preview (?ui=next), and the flag itself (uiNext below).
import { idle, track } from './flows.mjs';
import { readFileSync } from 'node:fs';

// 1.74.0 (redesign D2): the components are restyled under ?ui=next only. Without the flag the old interface must not move:
// these computed styles were taken from the code before D2 (old-ui-styles.json) and are compared again on every run.
const SAMPLE_PROPS = ['color', 'background-color', 'border-top-color', 'border-top-width', 'border-top-left-radius', 'font-family', 'font-size',
  'font-weight', 'line-height', 'height', 'padding-top', 'padding-left', 'box-shadow', 'opacity'];
export async function oldUiSample(page) {
  const take = () => page.evaluate(props => {
    const out = {};
    const one = (name, sel) => { const e = document.querySelector(sel); if (!e) { out[name] = null; return; } const s = getComputedStyle(e); out[name] = Object.fromEntries(props.map(p => [p, s.getPropertyValue(p)])); };
    one('body', 'body'); one('btn-primary', '#board-new'); one('btn', '#cap-close'); one('btn-quiet', '#board-changes');
    one('space-menu', '#account-menu'); one('space-item', '#account-menu .space-item'); one('seg-on', '#view-board .seg button.on');
    one('seg', '#view-board .seg button:not(.on)'); one('dialog', '#trash-dialog'); one('input', '#cap-text'); one('select', '#recent-notify');
    one('toast', '#toast'); one('badge', '#space-unread'); one('card', '#briefing-card'); one('table-wrap', '.table-wrap') ;
    return out;
  }, SAMPLE_PROPS);
  await page.evaluate(() => { location.hash = '#board'; });
  await page.waitForSelector('#board-new'); await idle(page);
  await page.evaluate(() => document.getElementById('account-btn').click());
  await page.waitForSelector('#account-menu:not([hidden]) .space-item');
  const light = await take();
  await page.evaluate(() => { document.documentElement.dataset.theme = 'dark'; });
  const dark = await take();
  await page.evaluate(() => { delete document.documentElement.dataset.theme; document.getElementById('account-btn').click(); });
  await page.keyboard.press('Escape');
  return { light, dark };
}

// every visible .btn of the 14 views is --h-btn or --h-btn-sm high, as computed in the page (so in either interface)
async function measureButtons(page) {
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
  return { heights, odd, old };
}

export default async ({ page, base, check, browser }) => {
  await uiDefault({ browser, base, check });
  const { heights, odd, old } = await measureButtons(page);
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
  await uiNext({ page, base, check });
};

// 1.87.0 (redesign D15a, tech-components.md §5 « Bascule »): the new interface is the default. A browser that never chose
// opens in it, sign-in screen included; a browser that chose Classic (stored 'old') keeps Classic; a browser used before
// 1.87.0 without a stored choice (Classic was then stored as nothing) opens in the new one and is told once, with a way back.
async function uiDefault({ browser, base, check }) {
  const at = async (init, url = base + '/#chat') => {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 860 } });
    await ctx.addInitScript(track); if (init) await ctx.addInitScript(init);
    const p = await ctx.newPage();
    await p.goto(url); await p.waitForSelector('#password');
    const login = await p.evaluate(() => ({ cls: document.documentElement.classList.contains('ui-next'), shown: !document.getElementById('login').hidden }));
    await p.fill('#password', 'pw'); await p.press('#password', 'Enter');
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    const st = () => p.evaluate(() => ({ mode: uiMode(), kept: localStorage.getItem(LSK + 'talixio.ui'), toast: document.getElementById('toast').hidden ? '' : document.getElementById('toast').textContent.trim(),
      back: !!document.querySelector('#toast:not([hidden]) .toast-act') }));
    return { ctx, p, login, st };
  };
  // a fresh browser: nothing stored
  let s = await at(null);
  let m = await s.st();
  check('ui default: a fresh browser opens in the new interface, the sign-in screen included', s.login.shown && s.login.cls && m.mode === 'next', JSON.stringify([s.login, m]));
  check('ui default: a fresh browser is not told anything (nothing changed for it)', m.toast === '', JSON.stringify(m));
  await s.ctx.close();
  // a browser that chose Classic: 'old' stored, kept on every visit (the init script sets it before the first load only)
  s = await at(() => { if (!sessionStorage.getItem('d15')) { sessionStorage.setItem('d15', '1'); localStorage.setItem('talixio.ui', 'old'); } });
  m = await s.st();
  check('ui default: a browser that stored Classic (old) keeps it, sign-in screen included', !s.login.cls && m.mode === 'old' && m.kept === 'old', JSON.stringify([s.login, m]));
  await s.p.reload(); await s.p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(s.p);
  m = await s.st();
  check('ui default: and on its next visit', m.mode === 'old' && m.kept === 'old', JSON.stringify(m));
  await s.ctx.close();
  // Classic chosen from the address (or the setting, which goes through it): kept on the next visit, as 'old'
  s = await at(null, base + '/?ui=old#chat');
  await s.p.goto(base + '/#board'); await s.p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(s.p);
  m = await s.st();
  check('ui default: ?ui=old stores Classic (old), kept on the next visit without ?ui=', !s.login.cls && m.mode === 'old' && m.kept === 'old', JSON.stringify([s.login, m]));
  await s.ctx.close();
  // a browser used before 1.87.0 (a preference of this instance stored) with no choice stored: the new interface, told once
  s = await at(() => { if (!sessionStorage.getItem('d15')) { sessionStorage.setItem('d15', '1'); localStorage.setItem('talixio.theme', '{}'); } });
  m = await s.st();
  check('ui default: a browser used before, with no choice stored, opens in the new interface and is told once, with a way back to Classic',
    s.login.cls && m.mode === 'next' && m.back && /new interface/i.test(m.toast), JSON.stringify([s.login, m]));
  await s.p.reload(); await s.p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(s.p);
  m = await s.st();
  check('ui default: told once only', m.mode === 'next' && m.kept === 'next' && m.toast === '', JSON.stringify(m));
  await s.ctx.close();
}

// 1.73.0 (redesign D1, docs/design/redesign/tech-components.md §5-6): ?ui=next turns the new interface's preview on, for
// this browser and this instance; ?ui=old turns it off. Without it nothing changes. Under it: the new tokens and Geist,
// the icons and ui.js, loaded from this server only; the buttons keep the scale's two heights; the focus ring shows.
async function uiNext({ page, base, check }) {
  const state = () => page.evaluate(() => ({ mode: typeof uiMode === 'function' ? uiMode() : '?', cls: document.documentElement.classList.contains('ui-next'),
    kept: localStorage.getItem(LSK + 'talixio.ui'), scripts: [...document.scripts].filter(s => /\/(ui|icons)\.js$/.test(s.src)).length,
    font: getComputedStyle(document.body).fontFamily, bg: getComputedStyle(document.documentElement).getPropertyValue('--background').trim() }));
  const open = async url => { await page.goto(url); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page); };
  // 1.74.0: the old interface's components did not move (computed styles taken before D2, light and dark).
  // 1.87.0 (D15a): the new interface is the default, so the old one is asked for (?ui=old)
  await open(base + '/?ui=old#chat');
  const before = JSON.parse(readFileSync(new URL('./old-ui-styles.json', import.meta.url), 'utf8')), now = await oldUiSample(page), moved = [];
  for (const th of ['light', 'dark']) for (const [el, props] of Object.entries(before[th])) for (const [p, v] of Object.entries(props || {}))
    if (now[th][el]?.[p] !== v) moved.push(`${th} ${el} ${p}: ${v} → ${now[th][el]?.[p]}`);
  check('ui components: without the flag, buttons, menus, fields, dialogs, the toast and the body look exactly as before D2', moved.length === 0, moved.slice(0, 6).join(' | '));
  let m = await state();
  check('ui next: in Classic (?ui=old) the old interface is untouched (no class, no new script, its own font, no new token)',
    m.mode === 'old' && !m.cls && m.kept === 'old' && m.scripts === 0 && !/Geist/.test(m.font) && m.bg === '', JSON.stringify(m));

  const reqs = [], onReq = r => reqs.push(r.url());
  page.on('request', onReq);
  await open(base + '/?ui=next#chat');
  await page.waitForFunction(() => document.getElementById('i-inbox') && window.TalixioUI, null, { timeout: 10000 });
  await page.evaluate(() => document.fonts.ready);
  m = await state();
  check('ui next: ?ui=next sets the ui-next class, loads ui.js and the icons, and is remembered for this instance',
    m.mode === 'next' && m.cls && m.kept === 'next' && m.scripts === 2, JSON.stringify(m));
  check('ui next: the page is in Geist, on the new tokens', /^"?Geist"?,/.test(m.font) && m.bg === '#ffffff'
    && await page.evaluate(() => document.fonts.check('14px Geist')), JSON.stringify(m));
  const ic = await page.evaluate(() => {
    const d = document.createElement('div'); d.innerHTML = icon('inbox'); document.body.append(d);
    const r = d.firstElementChild.getBoundingClientRect(), out = { html: d.innerHTML, w: r.width, h: r.height, sym: !!document.querySelector('#i-inbox path, #i-inbox polyline') };
    d.remove(); return out;
  });
  check('ui next: icon(name) draws a 16 px Lucide icon from the sprite', ic.sym && ic.w === 16 && ic.h === 16 && ic.html.includes('href="#i-inbox"'), JSON.stringify(ic));
  await open(base + '/#chat');
  m = await state();
  check('ui next: a later visit without ?ui= stays in the new interface', m.mode === 'next' && m.cls && m.scripts === 2, JSON.stringify(m));

  // the buttons, in the 14 views, under the new tokens and font
  const r = await measureButtons(page);
  check('ui next: every button is one of the two heights (--h-btn, --h-btn-sm)', r.odd.length === 0, r.odd.slice(0, 6).join(' | '));
  check('ui next: buttons were measured in the views', r.heights.size >= 2, [...r.heights].join(','));
  check('ui next: no button uses the old primary/ghost class names', r.old.length === 0, r.old.join(' | '));

  // a button reached with the keyboard shows the focus ring, in the ring colour
  await page.evaluate(() => { location.hash = '#board'; });
  await page.waitForSelector('#board-new'); await idle(page);
  await page.evaluate(() => document.activeElement?.blur());
  let f = null;
  for (let i = 0; i < 80 && !f; i++) {
    await page.keyboard.press('Tab');
    f = await page.evaluate(() => {
      const a = document.activeElement;
      if (!a?.classList.contains('btn') || !a.offsetParent) return null;
      const s = getComputedStyle(a), probe = document.createElement('i'); probe.style.color = 'var(--ring)'; document.body.append(probe);
      const ring = getComputedStyle(probe).color; probe.remove();
      return { el: (a.id || a.className) + ' «' + (a.textContent || '').trim().slice(0, 20) + '»', fv: a.matches(':focus-visible'), style: s.outlineStyle, width: parseFloat(s.outlineWidth), color: s.outlineColor, ring };
    });
  }
  check('ui next: a button reached with Tab shows a 2 px focus ring in --ring', !!f && f.fv && f.style !== 'none' && f.width >= 2 && f.color === f.ring, JSON.stringify(f));

  await components({ page, check });

  // nothing came from outside this server, and the new files did come from it
  page.off('request', onReq);
  const outside = reqs.filter(u => !u.startsWith(base + '/') && !/^(data|blob):/.test(u));
  check('ui next: nothing is loaded from outside the server', outside.length === 0, outside.slice(0, 5).join(' | '));
  check('ui next: ui.js, the icons and Geist come from the server', ['/ui.js', '/icons.js', '/vendor/geist-5.3.0/geist-latin-wght-normal.woff2'].every(p => reqs.some(u => u.endsWith(p))),
    reqs.filter(u => /ui\.js|icons\.js|woff2/.test(u)).join(' | '));

  // ?ui=old turns it off, for good (1.87.0: kept as 'old', the default being the new one)
  await open(base + '/?ui=old#chat');
  m = await state();
  check('ui next: ?ui=old brings the old interface back and keeps the choice', m.mode === 'old' && !m.cls && m.kept === 'old' && m.scripts === 0 && !/Geist/.test(m.font), JSON.stringify(m));
  await open(base + '/#board');
  await page.waitForSelector('#board-new');
  m = await state();
  check('ui next: and it stays off on the next visit', m.mode === 'old' && !m.cls && m.scripts === 0, JSON.stringify(m));
  await page.setViewportSize({ width: 1280, height: 860 });
}


// 1.74.0 (redesign D2): the components under ?ui=next, on real views: a menu and a dialog with the keyboard, the toast,
// a tooltip and a popover (ui.js), the socle's type scale, and contrast in light and dark computed from the page.
async function components({ page, check }) {
  await page.evaluate(() => { location.hash = '#board'; });
  await page.waitForSelector('#board-new'); await idle(page);
  const fs = await page.evaluate(() => [1, 2, 3, 4, 5, 6, 7].map(i => { const e = document.createElement('i'); e.style.fontSize = `var(--fs-${i})`; document.body.append(e); const v = parseFloat(getComputedStyle(e).fontSize); e.remove(); return v; }));
  check('ui components: under the flag the type scale is 12/13/14/16/20/24/32 px', fs.join() === '12,13,14,16,20,24,32', fs.join());

  // the account menu (the app's .space-menu): opened from the keyboard, arrows and End move, Escape closes, focus goes back
  const act = () => page.evaluate(() => { const a = document.activeElement; return { id: a?.id || '', menu: !!a?.closest('#account-menu'), idx: a ? [...document.querySelectorAll('#account-menu [role^=menuitem]')].indexOf(a) : -1,
    n: document.querySelectorAll('#account-menu [role^=menuitem]').length, open: !document.getElementById('account-menu').hidden }; });
  await page.focus('#account-btn'); await page.keyboard.press('Enter');
  await page.waitForFunction(() => document.activeElement?.closest('#account-menu'));
  const k = [await act()];
  await page.keyboard.press('ArrowDown'); k.push(await act());
  await page.keyboard.press('End'); k.push(await act());
  const look = await page.evaluate(() => {
    const m = document.getElementById('account-menu'), it = document.activeElement, s = getComputedStyle(it), probe = document.createElement('i');
    document.body.append(probe); const tok = n => { probe.style.color = `var(${n})`; return getComputedStyle(probe).color; };
    const out = { bg: getComputedStyle(m).backgroundColor, popover: tok('--popover'), itemBg: s.backgroundColor, accent: tok('--sc-accent'), ring: tok('--ring'), shadow: s.boxShadow, outline: s.outlineStyle };
    probe.remove(); return out;
  });
  await page.keyboard.press('Escape'); k.push(await act());
  check('ui components: the account menu opens from the keyboard, arrows and End move through it, Escape closes it and gives focus back',
    k[0].menu && k[0].idx === 0 && k[1].idx === 1 && k[2].idx === k[2].n - 1 && k[2].n > 3 && !k[3].open && k[3].id === 'account-btn', JSON.stringify(k));
  check('ui components: the menu is on the popover surface, the focused item highlighted and ringed', look.bg === look.popover && look.itemBg === look.accent
    && (look.outline !== 'none' || look.shadow.includes(look.ring)), JSON.stringify(look));

  // a real dialog (the board's trash, #board-side): Tab and Shift+Tab stay inside, Escape closes it, focus goes back to its button
  await page.focus('#board-trash'); await page.keyboard.press('Enter');
  await page.waitForSelector('#board-side[open]'); await idle(page);
  const inside = [];
  for (let i = 0; i < 8; i++) { await page.keyboard.press(i < 5 ? 'Tab' : 'Shift+Tab'); inside.push(await page.evaluate(() => !!document.activeElement?.closest('#board-side'))); }
  const dl = await page.evaluate(() => { const d = document.getElementById('board-side'), probe = document.createElement('i'); document.body.append(probe); probe.style.color = 'var(--popover)';
    const out = { bg: getComputedStyle(d).backgroundColor, popover: getComputedStyle(probe).color, radius: getComputedStyle(d).borderTopLeftRadius, shadow: getComputedStyle(d).boxShadow !== 'none' }; probe.remove(); return out; });
  await page.keyboard.press('Escape');
  const after = await page.evaluate(() => ({ open: document.getElementById('board-side').open, focus: document.activeElement?.id }));
  check('ui components: in a dialog Tab and Shift+Tab stay inside, Escape closes it and focus goes back', inside.every(Boolean) && !after.open && after.focus === 'board-trash', JSON.stringify({ inside, after }));
  check('ui components: the dialog is on the popover surface, rounded, with a shadow', dl.bg === dl.popover && dl.radius === '12px' && dl.shadow, JSON.stringify(dl));

  // the app's toast(): still #toast with role=status, now drawn as the socle's toast (icon, popover surface, in a corner)
  const ts = await page.evaluate(() => { toast('Saved for the test.'); const t = document.getElementById('toast'), s = getComputedStyle(t), r = t.getBoundingClientRect(), probe = document.createElement('i');
    document.body.append(probe); probe.style.color = 'var(--popover)'; const pop = getComputedStyle(probe).color; probe.remove();
    return { shown: !t.hidden && r.width > 0, role: t.getAttribute('role'), text: t.textContent.trim(), icon: !!t.querySelector('svg.i use'), bg: s.backgroundColor, pop, right: Math.round(innerWidth - r.right), bottom: Math.round(innerHeight - r.bottom) }; });
  check('ui components: toast() shows #toast with role=status, its text, an icon, on the popover surface, in the bottom right corner',
    ts.shown && ts.role === 'status' && ts.text === 'Saved for the test.' && ts.icon && ts.bg === ts.pop && ts.right < 40 && ts.bottom < 60, JSON.stringify(ts));
  await page.evaluate(() => { document.getElementById('toast').hidden = true; });

  // ui.js: a tooltip on focus (described by it, hidden with Escape) and a popover placed under its button
  const tip = await page.evaluate(async () => {
    const b = document.createElement('button'); b.className = 'btn'; b.textContent = 'Tip'; b.dataset.tooltip = 'Archive the conversation'; b.id = 'tt-probe';
    document.querySelector('#view-board .board-title')?.append(b); b.focus();
    await new Promise(r => setTimeout(r, 50));
    const t = document.querySelector('.tooltip[role=tooltip]'), d = b.getAttribute('aria-describedby');
    const r = { shown: !!t && !t.hidden, text: t?.textContent, described: !!d && d === t?.id };
    b.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    r.gone = !t || t.hidden; b.remove(); return r;
  });
  check('ui components: a [data-tooltip] shows a role=tooltip on focus that describes it, and Escape hides it', tip.shown && tip.text === 'Archive the conversation' && tip.described && tip.gone, JSON.stringify(tip));
  await page.evaluate(() => { const w = document.createElement('div'); w.id = 'pop-probe'; w.innerHTML = '<button class="btn" type="button" popovertarget="pop-p">Open</button><div id="pop-p" popover class="popover"><div class="popover-title">Title</div><p class="popover-text">Text</p></div>';
    document.querySelector('#view-board .board-title').append(w); });
  await page.click('#pop-probe button'); await page.waitForSelector('#pop-p:popover-open');
  await page.waitForFunction(() => document.getElementById('pop-p').style.top !== '', null, { timeout: 3000 }).catch(() => {});
  const pop = await page.evaluate(() => { const b = document.querySelector('#pop-probe button').getBoundingClientRect(), p = document.getElementById('pop-p').getBoundingClientRect(); return { top: Math.round(p.top - b.bottom), left: Math.round(p.left - b.left), w: Math.round(p.width) }; });
  await page.keyboard.press('Escape');
  const popGone = await page.evaluate(() => !document.getElementById('pop-p').matches(':popover-open'));
  await page.evaluate(() => document.getElementById('pop-probe').remove());
  check('ui components: a popover opens under the button that opened it and Escape closes it', pop.top >= 0 && pop.top <= 12 && Math.abs(pop.left) <= 1 && pop.w > 100 && popGone, JSON.stringify({ pop, popGone }));

  // contrast, computed from the page, light and dark: body text, secondary text, the primary and the default button, a menu item
  for (const theme of ['light', 'dark']) {
    await page.evaluate(t => { document.documentElement.dataset.theme = t; }, theme);
    const c = await page.evaluate(() => {
      const cv = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
      const rgb = col => { cv.clearRect(0, 0, 1, 1); cv.fillStyle = '#000'; cv.fillStyle = col; cv.fillRect(0, 0, 1, 1); return [...cv.getImageData(0, 0, 1, 1).data]; };
      const lum = ([r, g, b]) => [r, g, b].map(v => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; }).reduce((a, v, i) => a + v * [0.2126, 0.7152, 0.0722][i], 0);
      const bgOf = e => { for (let x = e; x; x = x.parentElement) { const c = rgb(getComputedStyle(x).backgroundColor); if (c[3] === 255) return c; } return rgb(getComputedStyle(document.documentElement).backgroundColor); };
      const ratio = e => { const a = lum(rgb(getComputedStyle(e).color)), b = lum(bgOf(e)); return Math.round(100 * (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05)) / 100; };
      const probe = (cls, html) => { const d = document.createElement('div'); d.className = cls; d.innerHTML = html; document.querySelector('#view-board').append(d); return d; };
      const muted = probe('muted', 'secondary'), item = probe('space-menu', '<button class="space-item">Item</button>');
      item.style.position = 'static';
      const out = { body: ratio(document.body), muted: ratio(muted), primary: ratio(document.getElementById('board-new')), button: ratio(document.getElementById('cap-close')), item: ratio(item.firstChild) };
      muted.remove(); item.remove(); return out;
    });
    const low = Object.entries(c).filter(([, v]) => !(v >= 4.5));
    check(`ui components: text contrast is at least 4.5:1 in ${theme} (body, secondary, primary and default buttons, menu item)`, low.length === 0, JSON.stringify(c));
  }
  await page.evaluate(() => { delete document.documentElement.dataset.theme; });
}
