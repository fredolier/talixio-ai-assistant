// Redesign D13 (docs/design/redesign/maquettes/pages/fichiers/apps.html, ux-architecture.md §5 rows 14-15): the Apps view
// (#view-apps: the grid of cards, an app opened full screen, an app waiting for approval), the sign-in screen (#login) and
// the assistant's logo beside an answer, in the new interface's preview (?ui=next), at 1440, 1024 and 390 px, light and
// dark: the cards say what each app reads, an app opens over the whole main area, the sign-in screen already wears the new
// look (set by ?ui=next or by the stored choice, before it shows), nothing overflows sideways, touch targets are 40 px or
// more on a phone, text reaches 4.5:1, the focus shows, and the page's actions (try an example, add from a file, approve,
// change in the chat, delete, sign in) still work. Without the flag, the view's and the sign-in screen's computed styles are
// those measured before D13 (apps-old.json; TALIXIO_CAPTURE_APPS=1 writes it again, from the old code only).
import { readFileSync, writeFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { idle, track } from './flows.mjs';

const here = dirname(fileURLToPath(import.meta.url));
const PENDING = 'D13 Time per client', APPROVE = 'D13 Approve me', TASKS = 'Tasks at a glance';

const PROPS = ['display', 'color', 'background-color', 'border-top-color', 'border-top-width', 'border-top-left-radius', 'font-family', 'font-size', 'font-weight',
  'line-height', 'height', 'padding-top', 'padding-left', 'margin-top', 'gap', 'grid-template-columns', 'box-shadow', 'opacity', 'position', 'width'];
const LIST = {
  view: '#view-apps', head: '#view-apps .page-head', title: '#view-apps .page-head h2', intro: '#view-apps .page-head p', grid: '#apps-list .apps-grid',
  card: '#apps-list .app-card', cardIcon: '#apps-list .app-card .app-icon', cardName: '#apps-list .app-card b', cardDesc: '#apps-list .app-card .muted.small',
  pending: '#apps-list .app-pending', exTitle: '#apps-list .apps-ex-title', ex: '#apps-list [data-ex]', ask: '#apps-ask', file: '#apps-list label.btn',
  store: '#apps-list .store-box', storeTitle: '#apps-list .store-box h3',
};
const OPEN = { view: '#view-apps', bar: '#app-open .app-bar', back: '#app-open .app-bar a.btn', name: '#app-open .app-bar h3', share: '#app-share', store: '#app-to-store',
  edit: '#app-edit', del: '#app-del', frame: '#app-open .app-frame' };
const WAIT = { review: '#app-open .app-review', approve: '#app-approve', summary: '#app-open .app-review summary', list: '#app-open .app-review ul' };
const LOGIN = { login: '#login', card: '.login-card', mark: '#login .mark', h1: '.login-card h1', sub: '.login-card p.muted', label: '.login-card label',
  input: '#password', submit: '#login-form button[type=submit]' };
const sample = (page, map) => page.evaluate(([map, props]) => {
  const out = {};
  for (const [k, sel] of Object.entries(map)) {
    const e = document.querySelector(sel);
    out[k] = e ? Object.fromEntries(props.map(p => [p, getComputedStyle(e).getPropertyValue(p)])) : null;
  }
  return out;
}, [map, PROPS]);

const call = (page, path, body) => page.evaluate(async ([path, body]) => {
  const r = await fetch(path, { method: body ? 'POST' : 'GET', headers: { 'X-Talixio': '1', 'content-type': 'application/json' }, body: body ? JSON.stringify(body) : undefined });
  return r.json();
}, [path, body]);
const apps = async page => (await call(page, 'api/apps?space=0')).apps;
const idOf = async (page, name) => (await apps(page)).find(a => a.name === name)?.id;

/** Tasks at a glance (an example: the person's own, so approved) and two apps that wait for approval (imported). */
async function seed(page) {
  if (!await idOf(page, TASKS)) await call(page, 'api/apps/example?space=0', { key: 'tasks' });
  const pkg = (await call(page, `api/apps/${await idOf(page, TASKS)}/package?space=0`)).package;
  for (const [name, desc] of [[PENDING, 'The time spent per client this month, from your calendar.'], [APPROVE, 'An app the test approves.']])
    if (!await idOf(page, name)) await call(page, 'api/apps/import?space=0', { ...pkg, name, icon: '⏱️', description: desc });
}
async function unseed(page) {
  for (const a of await apps(page)) await call(page, `api/apps/${a.id}/delete?space=0`, {});
}

const go = async (page, base, ui, w, h, theme, hash) => {
  await page.setViewportSize({ width: w, height: h });
  await page.goto(`${base}/?ui=${ui}&w=${w}${hash}`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 });
  await page.evaluate(t => { if (t) document.documentElement.dataset.theme = t; else delete document.documentElement.dataset.theme; }, theme);
  await idle(page);
};
const openList = async (page, base, ui, w, h, theme) => { await go(page, base, ui, w, h, theme, '#apps'); await page.waitForSelector('#apps-list .store-box', { timeout: 10000 }); await idle(page); };
const openApp = async (page, base, ui, w, h, theme, name) => {
  await go(page, base, ui, w, h, theme, '#apps/' + await idOf(page, name));
  await page.waitForSelector('#app-open:not([hidden]) .app-bar', { timeout: 10000 }); await idle(page);
};

/** A page that is not signed in: the sign-in screen, from ?ui=… or (stored) from an earlier visit. */
async function signedOut(browser, base, w, h, { ui, stored, theme } = {}) {
  const ctx = await browser.newContext({ viewport: { width: w, height: h } });
  const p = await ctx.newPage();
  await p.addInitScript(track);
  // when the sign-in screen first shows, record whether the page already wore the flag's class
  await p.addInitScript(([stored]) => {
    if (stored) try { localStorage.setItem('talixio.ui', 'next'); } catch {}
    window.__loginShown = null;
    new MutationObserver(() => { const l = document.getElementById('login'); if (l && !l.hidden && window.__loginShown === null) window.__loginShown = document.documentElement.className; })
      .observe(document, { subtree: true, attributes: true, attributeFilter: ['hidden'], childList: true });
  }, [!!stored]);
  await p.goto(`${base}/${ui ? '?ui=' + ui : ''}`); await p.waitForSelector('#login:not([hidden])', { timeout: 10000 });
  await p.evaluate(t => { if (t) document.documentElement.dataset.theme = t; }, theme);
  await p.evaluate(() => Promise.all(document.getAnimations().map(a => a.finished.catch(() => {})))); // the buttons ease their colour
  return { ctx, p };
}

/** The old interface: the list, an open app, one waiting, the sign-in screen, light and dark (what apps-old.json holds). */
async function oldSample(browser, page, base) {
  const out = {};
  for (const theme of ['light', 'dark']) {
    await openList(page, base, 'old', 1280, 860, theme);
    const list = await sample(page, LIST);
    await openApp(page, base, 'old', 1280, 860, theme, TASKS);
    const open = await sample(page, OPEN);
    await openApp(page, base, 'old', 1280, 860, theme, PENDING);
    const wait = await sample(page, WAIT);
    const { ctx, p } = await signedOut(browser, base, 1280, 860, { ui: 'old', theme });
    const login = await sample(p, LOGIN); await ctx.close();
    const pre = (k, o) => Object.fromEntries(Object.entries(o).map(([n, v]) => [k + '.' + n, v]));
    out[theme] = { ...list, ...pre('open', open), ...pre('wait', wait), ...pre('login', login) };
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
  return [...r.querySelectorAll('button, a[href], input:not([type=hidden]), select, textarea, summary, [role=button], label.btn')]
    .filter(e => e.getClientRects().length && getComputedStyle(e).visibility !== 'hidden' && !e.closest('[hidden]'))
    .filter(e => { const b = e.getBoundingClientRect(); return b.width > 0 && (b.height < 40 || b.width < 40) && b.bottom > 0 && b.top < innerHeight; })
    .map(e => `${e.id || e.className || e.tagName} ${Math.round(e.getBoundingClientRect().width)}x${Math.round(e.getBoundingClientRect().height)}`);
};
// in the page: something wider than the window, or wider than its own box
const overflow = (sels) => {
  const cw = document.documentElement.clientWidth, out = [];
  if (document.documentElement.scrollWidth > cw) out.push(`page ${document.documentElement.scrollWidth} > ${cw}`);
  for (const sel of sels) for (const e of document.querySelectorAll(sel)) {
    if (!e.getClientRects().length) continue;
    const b = e.getBoundingClientRect();
    if (b.right > cw + 1 || b.left < -1) out.push(`${sel} at ${Math.round(b.left)}-${Math.round(b.right)}`);
    if (e.scrollWidth > e.clientWidth + 1 && getComputedStyle(e).overflowX !== 'visible') out.push(`${sel} scrolls ${e.scrollWidth} > ${e.clientWidth}`);
  }
  return out;
};
// in the page: the focus ring on the focused element (an outline of 2 px or more)
const ringOf = () => {
  const a = document.activeElement; if (!a || a === document.body) return null;
  const s = getComputedStyle(a);
  return { el: a.id || a.className, fv: a.matches(':focus-visible'), outline: s.outlineStyle !== 'none' && parseFloat(s.outlineWidth) >= 2 };
};
// in the page: a token's value as a colour
const tokColor = v => { const p = document.createElement('i'); p.style.color = `var(${v})`; document.body.append(p); const c = getComputedStyle(p).color; p.remove(); return c; };

export default async ({ browser, page, base, check }) => {
  await page.setViewportSize({ width: 1280, height: 860 });
  await page.goto(`${base}/?ui=old#chat`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  await seed(page);

  // ---- without the flag: the list, an open app, one waiting and the sign-in screen as before D13 ----
  const fixture = join(here, 'apps-old.json');
  const got = await oldSample(browser, page, base);
  if (process.env.TALIXIO_CAPTURE_APPS === '1') { writeFileSync(fixture, JSON.stringify(got, null, 1) + '\n'); console.log('apps: captured apps-old.json'); }
  const want = JSON.parse(readFileSync(fixture, 'utf8'));
  for (const theme of ['light', 'dark']) {
    const diff = [];
    for (const k of Object.keys(want[theme])) for (const p of Object.keys(want[theme][k] || {})) if ((got[theme][k] || {})[p] !== want[theme][k][p]) diff.push(`${k} ${p}: ${(got[theme][k] || {})[p]} (was ${want[theme][k][p]})`);
    check(`apps: without the flag the Apps view and the sign-in screen look as before D13 (${theme})`, diff.length === 0 && Object.keys(want[theme]).length > 30, diff.slice(0, 6).join(' | '));
  }
  await go(page, base, 'old', 1280, 860, 'light', '#chat');
  check('apps: without the flag no logo is drawn beside an answer', await page.locator('#thread .msg-logo').count() === 0);

  // ---- under the flag ----
  for (const [w, h] of [[1440, 900], [1024, 800], [390, 844]]) {
    for (const theme of ['light', 'dark']) {
      const at = `apps next ${w} ${theme}`, phone = w <= 760;
      await seed(page); // the same apps at every pass (the first one approves and deletes one)

      // the sign-in screen: the flag already applies when it first shows, from ?ui=next
      {
        const { ctx, p } = await signedOut(browser, base, w, h, { ui: 'next', theme });
        await p.waitForFunction(() => document.querySelector('#login .mark use') && document.getElementById('logo-mark'), null, { timeout: 10000 }).catch(() => {}); // the check below says what is missing
        const lg = await p.evaluate(() => {
          const c = document.querySelector('.login-card').getBoundingClientRect(), m = document.querySelector('#login .mark svg');
          return { shown: window.__loginShown, logo: m?.querySelector('use')?.getAttribute('href'), logoW: Math.round(m?.getBoundingClientRect().width || 0),
            font: getComputedStyle(document.querySelector('.login-card h1')).fontFamily, h1: Math.round(parseFloat(getComputedStyle(document.querySelector('.login-card h1')).fontSize)),
            bg: getComputedStyle(document.querySelector('#login')).backgroundColor, card: getComputedStyle(document.querySelector('.login-card')).backgroundColor,
            submit: getComputedStyle(document.querySelector('#login-form button[type=submit]')).backgroundColor, l: Math.round(c.left), r: Math.round(c.right), cw: innerWidth };
        });
        const tk = await p.evaluate(() => ({ muted: (v => { const p = document.createElement('i'); p.style.color = `var(${v})`; document.body.append(p); const c = getComputedStyle(p).color; p.remove(); return c; })('--sc-muted'),
          card: (v => { const p = document.createElement('i'); p.style.color = `var(${v})`; document.body.append(p); const c = getComputedStyle(p).color; p.remove(); return c; })('--card'),
          primary: (v => { const p = document.createElement('i'); p.style.color = `var(${v})`; document.body.append(p); const c = getComputedStyle(p).color; p.remove(); return c; })('--primary'),
          fs7: Math.round(parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--fs-7')) * 16), tile: parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--tile-lg')) }));
        check(`${at}: the sign-in screen already wears the new interface when it first shows (?ui=next)`, /\bui-next\b/.test(lg.shown || ''), JSON.stringify(lg.shown));
        check(`${at}: the sign-in screen shows the « T. » logo (the sprite's logo-mark) at --tile-lg, the name in Geist at --fs-7, a card on the calm surface, the primary button`,
          lg.logo === '#logo-mark' && lg.logoW === tk.tile && /Geist/.test(lg.font) && lg.h1 === tk.fs7 && lg.bg === tk.muted && lg.card === tk.card && lg.submit === tk.primary
          && lg.l >= 0 && lg.r <= lg.cw, JSON.stringify({ lg, tk }));
        const con = await p.evaluate(contrastOf, { h1: '.login-card h1', sub: '.login-card p.muted', label: '.login-card label', submit: '#login-form button[type=submit]' });
        check(`${at}: sign-in text reaches 4.5:1`, Object.values(con).every(v => v >= 4.5), JSON.stringify(con));
        const lw = await p.evaluate(overflow, ['#login', '.login-card']);
        check(`${at}: the sign-in screen does not overflow sideways`, lw.length === 0, lw.join(' | '));
        if (phone) { const small = await p.evaluate(smallTargets, '#login'); check(`${at}: every sign-in target is 40 px or more (U28)`, small.length === 0, small.join(' | ')); }
        await p.evaluate(() => document.querySelector('#login-form button[type=submit]').focus()); await p.keyboard.press('Shift+Tab');
        const ring = await p.evaluate(ringOf);
        check(`${at}: the focus shows on the password field`, !!ring && ring.el === 'password' && ring.outline, JSON.stringify(ring));
        if (w === 1440 && theme === 'light') {
          await p.fill('#password', 'nope'); await p.press('#password', 'Enter');
          await p.waitForFunction(() => document.querySelector('#login-error').textContent.trim(), null, { timeout: 8000 });
          const err = await p.evaluate(contrastOf, { err: '#login-error' });
          check(`${at}: a wrong password says so, readable (4.5:1)`, err.err >= 4.5, JSON.stringify(err));
          await p.fill('#password', 'pw'); await p.press('#password', 'Enter');
          await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 });
          check(`${at}: signing in from the new screen opens the app, in the new interface`, await p.evaluate(() => uiMode()) === 'next');
        }
        await ctx.close();
        if (w === 1440 && theme === 'light') { // the choice stored by an earlier visit (no ?ui= in the address) applies too
          const s = await signedOut(browser, base, w, h, { stored: true });
          check(`${at}: the stored choice (talixio.ui) also applies to the sign-in screen when it first shows`, /\bui-next\b/.test(await s.p.evaluate(() => window.__loginShown) || ''));
          await s.ctx.close();
        }
      }

      // ---- the list ----
      await openList(page, base, 'next', w, h, theme);
      await page.waitForFunction(() => document.getElementById('i-layout-grid'), null, { timeout: 10000 });
      const ls = await page.evaluate(([PENDING, TASKS]) => {
        const vis = e => !!e && e.getClientRects().length > 0 && getComputedStyle(e).visibility !== 'hidden' && getComputedStyle(e).display !== 'none';
        const cards = [...document.querySelectorAll('#apps-list .apps-grid .app-card')].filter(vis);
        const by = n => cards.find(c => c.querySelector('.card-title')?.textContent.trim() === n);
        const head = document.querySelector('#view-apps .page-head').getBoundingClientRect();
        const cols = getComputedStyle(document.querySelector('#apps-list .apps-grid')).gridTemplateColumns.split(' ').length;
        return { ui: uiMode(), names: cards.map(c => c.querySelector('.card-title')?.textContent.trim()), cols,
          tiles: cards.filter(c => c.querySelector('.app-tile svg.i use[href^="#i-"]')).length, emoji: cards.filter(c => c.querySelector('.app-icon')).length, n: cards.length,
          reads: by(TASKS)?.querySelector('.app-reads')?.textContent.trim(), waiting: !!by(PENDING)?.querySelector('.status-waiting svg.i use[href="#i-hand"]'),
          dim: !!by(PENDING)?.querySelector('.app-tile.dim'), space: by(TASKS)?.querySelector('.app-space')?.textContent.trim(),
          head: Math.round(head.height), stores: document.querySelectorAll('#apps-list .store-box').length,
          ask: vis(document.querySelector('#view-apps .page-head #apps-ask')), file: vis(document.querySelector('#view-apps .page-head #apps-file')),
          ex: [...document.querySelectorAll('#apps-list .apps-examples .app-card.example [data-ex]')].filter(vis).length,
          old: [...document.querySelectorAll('#view-apps .page-head svg, #apps-list svg')].filter(vis).filter(s => !s.matches('svg.i')).length };
      }, [PENDING, TASKS]);
      check(`${at}: the cards show the apps`, ls.ui === 'next' && [TASKS, PENDING, APPROVE].every(n => ls.names.includes(n)), JSON.stringify(ls.names));
      check(`${at}: each card's icon is a Lucide tile, no emoji (README: « Les icônes d'app sont des tuiles Lucide »)`, ls.n > 0 && ls.tiles === ls.n && ls.emoji === 0 && ls.old === 0, JSON.stringify(ls));
      check(`${at}: a card says what the app reads, and its space`, /tasks|tâches/i.test(ls.reads || '') && /General|Général/.test(ls.space || ''), JSON.stringify(ls));
      check(`${at}: an app waiting for approval says so with the socle's status (hand) and a dimmed tile`, ls.waiting && ls.dim, JSON.stringify(ls));
      const top = await page.evaluate(v => parseFloat(getComputedStyle(document.documentElement).getPropertyValue(v)), phone ? '--h-topbar-mobile' : '--h-topbar');
      check(`${at}: the head is one top bar (--h-topbar) with Add from a file and Ask`, ls.head === top && ls.ask && ls.file, JSON.stringify({ head: ls.head, top, ask: ls.ask, file: ls.file }));
      check(`${at}: the store is listed once`, ls.stores === 1, String(ls.stores));
      check(`${at}: the examples are cards with a Try button`, ls.ex >= 1, String(ls.ex));
      check(`${at}: the grid has ${phone ? 'one column on a phone' : 'two columns or more'}`, phone ? ls.cols === 1 : ls.cols >= 2, String(ls.cols));
      const lw = await page.evaluate(overflow, ['#view-apps', '#apps-list', '#view-apps .page-head', '#apps-list .app-card']);
      check(`${at}: the list does not overflow sideways`, lw.length === 0, lw.slice(0, 5).join(' | '));
      if (phone) { const small = await page.evaluate(smallTargets, '#view-apps'); check(`${at}: every target of the list is 40 px or more (U28)`, small.length === 0, small.slice(0, 8).join(' | ')); }
      const con = await page.evaluate(contrastOf, { title: '#view-apps .page-head h2', sub: '#view-apps .apps-sub', intro: '#view-apps .apps-intro', name: '#apps-list .app-card .card-title',
        desc: '#apps-list .app-card .card-desc', reads: '#apps-list .app-card .app-reads', space: '#apps-list .app-card .app-space', status: '#apps-list .app-card .status-waiting',
        ex: '#apps-list .app-card.example .card-desc', store: '#apps-list .store-box h3' });
      check(`${at}: list text reaches 4.5:1 (title, intro, card name, description, reads, space, status, example, store)`, Object.values(con).every(v => v >= 4.5), JSON.stringify(con));
      await page.evaluate(() => document.querySelector('#apps-ask').focus()); await page.keyboard.press('Tab');
      const cardRing = await page.evaluate(ringOf);
      await page.keyboard.press('Shift+Tab');
      const askRing = await page.evaluate(ringOf);
      check(`${at}: the focus shows on the head's button and on a card`, !!cardRing && /app-card/.test(cardRing.el) && cardRing.outline && !!askRing && askRing.el === 'apps-ask' && askRing.outline, JSON.stringify({ cardRing, askRing }));
      if (w === 1440 && theme === 'light') {
        const hover = await page.evaluate(() => getComputedStyle(document.querySelector('#apps-list .apps-grid .app-card')).borderTopColor);
        await page.hover('#apps-list .apps-grid .app-card');
        const hovered = await page.evaluate(() => getComputedStyle(document.querySelector('#apps-list .apps-grid .app-card')).borderTopColor);
        check(`${at}: a card answers the pointer (its border darkens)`, hover !== hovered, `${hover} → ${hovered}`);
      }

      // ---- an app opened: the whole main area ----
      await page.evaluate(() => document.activeElement?.blur());
      await page.click(`#apps-list .apps-grid .app-card:has(.card-title:text-is("${TASKS}"))`);
      await page.waitForSelector('#app-open:not([hidden]) .app-frame', { timeout: 10000 }); await idle(page);
      const op = await page.evaluate(() => {
        const main = document.querySelector('#view-apps').getBoundingClientRect(), bar = document.querySelector('#app-open .app-bar').getBoundingClientRect();
        const f = document.querySelector('#app-open .app-frame').getBoundingClientRect(), tab = innerWidth <= 760 ? document.querySelector('.rail').getBoundingClientRect() : null;
        const vis = e => !!e && e.getClientRects().length > 0 && getComputedStyle(e).display !== 'none';
        return { main: [Math.round(main.left), Math.round(main.right), Math.round(main.bottom)], bar: Math.round(bar.height), barTop: Math.round(bar.top - main.top), barBottom: Math.round(bar.bottom),
          frame: [Math.round(f.left), Math.round(f.right), Math.round(f.top), Math.round(f.bottom)], tabTop: tab ? Math.round(tab.top) : null, h: innerHeight,
          border: getComputedStyle(document.querySelector('#app-open .app-frame')).borderTopWidth,
          icons: ['#app-open .app-bar a.btn', '#app-edit', '#app-share', '#app-to-store', '#app-del'].map(s => !!document.querySelector(s + ' svg.i use')),
          tile: !!document.querySelector('#app-open .app-bar .app-tile svg.i'), name: document.querySelector('#app-open .app-bar .app-name')?.textContent,
          labels: ['#app-edit', '#app-share', '#app-to-store', '#app-del'].map(s => document.querySelector(s).getAttribute('aria-label') || document.querySelector(s).textContent.trim()),
          shown: ['#app-edit', '#app-share', '#app-to-store', '#app-del'].map(s => vis(document.querySelector(s))) };
      });
      check(`${at}: an open app's bar is the top bar, its actions with Lucide icons and names`, op.bar === top && op.barTop === 0 && op.icons.every(Boolean) && op.tile && op.name === TASKS
        && op.labels.every(l => l.length > 2) && op.shown.every(Boolean), JSON.stringify(op));
      check(`${at}: the app fills the main area under its bar (full width, down to the ${phone ? 'bottom bar' : 'bottom of the window'})`,
        op.frame[0] === op.main[0] && op.frame[1] === op.main[1] && op.border === '0px' && Math.abs(op.frame[2] - op.barBottom) <= 1
        && Math.abs(op.frame[3] - (phone ? op.tabTop : op.h)) <= 1, JSON.stringify(op));
      const ow = await page.evaluate(overflow, ['#view-apps', '#app-open .app-bar']);
      check(`${at}: an open app does not overflow sideways`, ow.length === 0, ow.join(' | '));
      if (phone) { const small = await page.evaluate(smallTargets, '#app-open .app-bar'); check(`${at}: every target of the app's bar is 40 px or more (U28)`, small.length === 0, small.join(' | ')); }
      const ocon = await page.evaluate(contrastOf, { name: '#app-open .app-bar .app-name', sub: '#app-open .app-bar .app-sub', edit: '#app-edit', del: '#app-del' });
      check(`${at}: the bar's text reaches 4.5:1`, Object.values(ocon).every(v => v >= 4.5), JSON.stringify(ocon));
      await page.evaluate(() => document.querySelector('#app-edit').focus()); await page.keyboard.press('Shift+Tab'); await page.keyboard.press('Tab');
      const eRing = await page.evaluate(ringOf);
      check(`${at}: the focus shows on the bar's buttons`, !!eRing && eRing.el === 'app-edit' && eRing.outline, JSON.stringify(eRing));
      if (w === 1440 && theme === 'light') { // Share opens its box; Change in the chat writes the request in the composer
        await page.click('#app-share'); await idle(page);
        check(`${at}: Share opens its box, a card on the tokens`, await page.isVisible('#app-share-box') && await page.evaluate(() => getComputedStyle(document.querySelector('#app-share-box')).backgroundColor) === await page.evaluate(tokColor, '--card'));
        await page.click('#app-edit'); await idle(page);
        check(`${at}: Change in the chat writes the request in the composer`, /#chat/.test(page.url()) && (await page.inputValue('#input')).includes(TASKS), await page.inputValue('#input'));
        await page.fill('#input', ''); await page.evaluate(() => { try { localStorage.removeItem('talixio.draft'); } catch {} });
      } else {
        await page.click('#app-open .app-bar a.btn'); await idle(page);
        check(`${at}: the back button goes back to the list`, /#apps$/.test(page.url()) && await page.isVisible('#apps-list .apps-grid'));
      }

      // ---- an app waiting for approval ----
      await openApp(page, base, 'next', w, h, theme, PENDING);
      const pd = await page.evaluate(() => ({ status: !!document.querySelector('#app-open .app-approval .status-waiting svg.i use[href="#i-hand"]'),
        primary: document.querySelector('#app-approve').classList.contains('btn-primary'), frame: !!document.querySelector('#app-open .app-frame'),
        list: document.querySelectorAll('#app-open .app-approval .approval-doc li svg.i').length, code: !!document.querySelector('#app-open .app-approval details summary'),
        bg: getComputedStyle(document.querySelector('#app-open .app-approval')).backgroundColor }));
      check(`${at}: an app waiting for approval shows the socle's approval card (status, what it reads with icons, the code folded, Approve as the primary), and does not run`,
        pd.status && pd.primary && !pd.frame && pd.list >= 1 && pd.code && pd.bg === await page.evaluate(tokColor, '--card'), JSON.stringify(pd));
      const pcon = await page.evaluate(contrastOf, { status: '#app-open .app-approval .status-waiting', title: '#app-open .app-approval .approval-title', text: '#app-open .app-approval .approval-text',
        li: '#app-open .app-approval .approval-doc li', approve: '#app-approve' });
      check(`${at}: the approval card's text reaches 4.5:1`, Object.values(pcon).every(v => v >= 4.5), JSON.stringify(pcon));
      const pw = await page.evaluate(overflow, ['#view-apps', '#app-open .app-approval']);
      check(`${at}: the approval card does not overflow sideways`, pw.length === 0, pw.join(' | '));
      if (phone) { const small = await page.evaluate(smallTargets, '#app-open .app-approval'); check(`${at}: every target of the approval card is 40 px or more (U28)`, small.length === 0, small.join(' | ')); }
      if (w === 1440 && theme === 'light') {
        await openApp(page, base, 'next', w, h, theme, APPROVE);
        await page.click('#app-approve'); await page.waitForSelector('#app-open .app-frame', { timeout: 10000 }); await idle(page);
        check(`${at}: Approve runs the app`, (await apps(page)).find(a => a.name === APPROVE)?.status === 'approved');
        page.once('dialog', d => d.accept());
        await page.click('#app-del'); await page.waitForFunction(() => /#apps$/.test(location.hash), null, { timeout: 8000 }); await idle(page);
        check(`${at}: Delete removes the app (after its confirmation)`, !(await apps(page)).some(a => a.name === APPROVE));
      }

      // ---- the assistant's logo beside an answer ----
      if (w === 1440 && theme === 'light' || w === 390) {
        await go(page, base, 'next', w, h, theme, '#chat');
        if (!await page.locator('#thread .msg.assistant').count()) {
          await page.fill('#input', 'D13 logo check'); await page.click('#send');
          await page.waitForFunction(() => document.querySelector('#thread .msg.assistant:not(.typing)') && !document.querySelector('#send.stop'), null, { timeout: 15000 }); await idle(page);
        }
        const av = await page.evaluate(() => {
          const m = [...document.querySelectorAll('#thread .msg.assistant')].pop(), l = m?.querySelector(':scope > .msg-logo'), b = m?.querySelector('.bubble');
          const lr = l?.getBoundingClientRect(), br = b?.getBoundingClientRect(), th = document.querySelector('#thread').getBoundingClientRect();
          return { logo: l?.querySelector('use')?.getAttribute('href'), shown: !!lr && lr.width > 0 && getComputedStyle(l).display !== 'none', w: lr ? Math.round(lr.width) : 0,
            beside: !!lr && !!br && lr.right <= br.left && Math.abs(lr.top - br.top) <= 8, inside: !!lr && lr.left >= th.left, users: document.querySelectorAll('#thread .msg.user .msg-logo').length };
        });
        if (phone) check(`${at}: on a phone no logo takes room beside the answer`, !av.shown, JSON.stringify(av));
        else check(`${at}: the assistant's « T. » logo sits beside its answer, in the margin of the reading column (D5's deferral)`, av.logo === '#logo-mark' && av.shown && av.w === 28 && av.beside && av.inside && av.users === 0, JSON.stringify(av));
      }
    }
  }

  // ---- the page's own actions: an example, an app from a file, the empty state ----
  await unseed(page);
  await openList(page, base, 'next', 1440, 900, 'light');
  const em = await page.evaluate(() => ({ tile: !!document.querySelector('#apps-list .empty .tile svg.i'), text: document.querySelector('#apps-list .empty p')?.textContent.trim().length || 0 }));
  check('apps next: with no app, the empty state is the socle\'s (a tile, the invitation)', em.tile && em.text > 20, JSON.stringify(em));
  await page.click('#apps-list .app-card.example [data-ex=tasks]'); // Tasks reads no outside site (Stocks would call stooq.com from the test)
  await page.waitForFunction(() => /#apps\/\d+/.test(location.hash), null, { timeout: 8000 }); await idle(page);
  check('apps next: Try on an example adds it and opens it', await page.isVisible('#app-open .app-frame') && (await apps(page)).some(a => a.name === TASKS));
  await openList(page, base, 'next', 1440, 900, 'light');
  const pkg = (await call(page, `api/apps/${await idOf(page, TASKS)}/package?space=0`)).package;
  await page.setInputFiles('#apps-import', { name: 'd13.talixio-app.json', mimeType: 'application/json', buffer: Buffer.from(JSON.stringify({ ...pkg, name: 'D13 From a file' })) });
  await page.waitForFunction(() => /#apps\/\d+/.test(location.hash), null, { timeout: 8000 }); await idle(page);
  check('apps next: Add from a file adds the app and opens it', (await apps(page)).some(a => a.name === 'D13 From a file'));

  // clean up: no app left (the flows try the examples), the old interface comes back
  await unseed(page);
  await page.setViewportSize({ width: 1280, height: 860 });
  await page.goto(`${base}/?ui=old#chat`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  check('apps: back in the old interface after the pass', await page.evaluate(() => uiMode()) === 'old');
};
