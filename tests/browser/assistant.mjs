// Redesign D9 (docs/design/redesign/maquettes/pages/assistant): the Assistant space (Settings, Memory, Privacy, Usage) in
// the new interface's preview (?ui=next). Without the flag the four pages are as they were: their key computed styles match
// assistant-old.json, taken from the code before D9 (TALIXIO_CAPTURE_ASSISTANT=1 writes it again; never after a change).
// Under the flag, at 1440, 1024 and 390 px, light and dark: the one navigation of two levels (a column from 1440 px, a bar
// below), nothing sideways, text at 4.5:1, a focus ring, 40 px targets on a phone; then the actions that must still work.
import { readFileSync, writeFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { idle } from './flows.mjs';

const here = dirname(fileURLToPath(import.meta.url));
const PROPS = ['display', 'position', 'flexDirection', 'alignItems', 'gap', 'gridTemplateColumns', 'padding', 'margin', 'borderTop', 'borderBottom', 'borderRadius',
  'backgroundColor', 'color', 'fontFamily', 'fontSize', 'fontWeight', 'lineHeight', 'boxShadow', 'maxWidth', 'minHeight', 'width'];
const OLD = {
  'settings/essentials': ['#view-settings', '#view-settings .set-head', '#view-settings .set-head h2', '#view-settings .set-head p', '#set-search', '#set-health', '#sh-title', '#doctor-run',
    '#view-settings .set-layout', '#set-nav', '#set-nav a.on', '#set-nav a:not(.on)', '#set-nav a .sn-t small', '#set-nav .dot', '#set-chips', '#view-settings .set-main',
    '.set-sec[data-sec=essentials] > header h3', '.set-sec[data-sec=essentials] > header p', '.set-sec[data-sec=essentials] .set-tabs', '.set-sec[data-sec=essentials] .set-tabs .tab[aria-selected=true]',
    '.set-sec[data-sec=essentials] .group-card', '.set-sec[data-sec=essentials] .group-card h4', '.set-sec[data-sec=essentials] .field', '.set-sec[data-sec=essentials] .field .fbody',
    '.set-sec[data-sec=essentials] .field label', '.set-sec[data-sec=essentials] .field input', '.set-sec[data-sec=essentials] .field .help', '.set-sec[data-sec=essentials] details.adv summary'],
  'settings/security': ['.set-sec[data-sec=security] > header h3', '.set-sec[data-sec=security] .set-card', '.set-sec[data-sec=security] .set-card h4', '#pw-form', '#pw-current',
    '.set-sec[data-sec=security] .field.bool', '.set-sec[data-sec=security] .field.bool input'],
  memory: ['#view-memory', '#view-memory .set-head', '#view-memory .set-head h2', '#search-q', '#mem-nav', '#mem-nav a.on', '#mem-nav a:not(.on)', '#view-memory .set-main',
    '#view-memory .set-sec[data-sec=mind] > header h3', '#mind', '#mind .card'],
  privacy: ['#view-privacy', '#view-privacy .page-head', '#view-privacy .page-head h2', '#view-privacy .page-head p', '#pv-level', '#view-privacy > h3', '#pv-spaces', '#pv-spaces .pv-space',
    '#pv-pii', '#pii-letters', '.pv-server', '#pv-flows', '#pv-security', '#pv-security .pv-sec', '#pv-journal', '#pv-journal h4'],
  activity: ['#view-activity', '#view-activity .page-head', '#view-activity .page-head h2', '#view-activity .pilot-xlink', '#budget', '#budget .meter', '#budget .meter b', '#calib',
    '#usage', '#usage .chart', '#view-activity .split', '#by-tier th', '#by-tier td', '#memstats', '#view-activity .hb-head', '#view-activity > h3', '#incidents', '#tools'],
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
const goto = async (page, base, ui, hash, w = 1280, h = 860) => {
  await page.setViewportSize({ width: w, height: h });
  await page.goto(`${base}/?ui=${ui}&as=${w}#${hash}`); await page.waitForSelector(`#view-${hash.split('/')[0]}:not([hidden])`, { timeout: 10000 });
  await idle(page);
};

/** The old interface's four pages at 1280 and 390 px, light and dark (what assistant-old.json holds). */
async function oldSample(page, base) {
  const out = {};
  for (const w of [1280, 390]) for (const [hash, sels] of Object.entries(OLD)) {
    await goto(page, base, 'old', hash, w, w === 390 ? 844 : 860);
    for (const theme of ['light', 'dark']) {
      await page.evaluate(t => { document.documentElement.dataset.theme = t; }, theme);
      out[`${w} ${theme} ${hash}`] = await sample(page, sels);
    }
    await page.evaluate(() => { delete document.documentElement.dataset.theme; });
  }
  return out;
}

// in the page (as in files.mjs): the contrast of each selector's first visible element on its real background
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
    .filter(e => e.getClientRects().length && getComputedStyle(e).visibility !== 'hidden' && !e.closest('[hidden]'))
    .filter(e => { const b = e.getBoundingClientRect(); return b.width > 0 && (b.height < 40 || b.width < 40) && b.bottom > 0 && b.top < innerHeight; })
    .map(e => `${e.id || e.dataset.a || e.dataset.page || e.className || e.tagName} ${Math.round(e.getBoundingClientRect().width)}x${Math.round(e.getBoundingClientRect().height)}`);
};
// in the page: something wider than the window, or the view scrolling sideways (the chips of the navigation bar may: they scroll by design)
const overflow = v => {
  const cw = document.documentElement.clientWidth, out = [];
  if (document.documentElement.scrollWidth > cw) out.push(`page ${document.documentElement.scrollWidth} > ${cw}`);
  for (const sel of [`#view-${v}`, `#view-${v} .set-main`, `#view-${v} > .page-head`, `#view-${v} .asst-nav`]) {
    const e = document.querySelector(sel); if (!e || !e.getClientRects().length) continue;
    const b = e.getBoundingClientRect();
    if (b.right > cw + 1 || b.left < -1) out.push(`${sel} at ${Math.round(b.left)}-${Math.round(b.right)}`);
    if (e.scrollWidth > e.clientWidth + 1) out.push(`${sel} scrolls ${e.scrollWidth} > ${e.clientWidth}`);
  }
  return out;
};
// in the page: the focus ring on the focused element
const ringOf = () => {
  const a = document.activeElement; if (!a || a === document.body) return null;
  const s = getComputedStyle(a);
  return { el: a.dataset.a || a.dataset.page || a.id, fv: a.matches(':focus-visible'), outline: s.outlineStyle !== 'none' && parseFloat(s.outlineWidth) >= 2 };
};
const PAGES = { settings: 'settings/essentials', memory: 'memory/skills', privacy: 'privacy', activity: 'activity' };
const FIRST = { settings: 'essentials', memory: 'skills', privacy: 'level', activity: 'spending' };
// in the page: the navigation of a view, and where it sits against the content
const shape = v => {
  const nav = document.querySelector(`#view-${v} .asst-nav`), main = document.querySelector(`#view-${v} .set-main`);
  if (!nav || !main || !nav.getClientRects().length) return null;
  const n = nav.getBoundingClientRect(), m = main.getBoundingClientRect();
  return { pages: [...nav.querySelectorAll('.an-page')].map(a => a.dataset.page).join(','), cur: nav.querySelector('.an-page.on')?.dataset.page,
    secs: nav.querySelectorAll('.an-secs .an-sec').length, on: nav.querySelector('.an-sec.on')?.dataset.a || null,
    column: n.right <= m.left + 1 && n.width > 200 && n.width < 300, bar: n.bottom <= m.top + 1 && n.width >= m.width - 2,
    crumb: document.querySelector(`#view-${v} .asst-crumb`)?.textContent || '', rail: document.querySelector('.rail a[data-view].active')?.dataset.view || null };
};

export default async ({ page, base, check }) => {
  // ---- without the flag: the four pages as before D9 ----
  const fixture = join(here, 'assistant-old.json');
  const got = await oldSample(page, base);
  if (process.env.TALIXIO_CAPTURE_ASSISTANT === '1') { writeFileSync(fixture, JSON.stringify(got, null, 1) + '\n'); console.log('assistant: captured assistant-old.json'); }
  const want = JSON.parse(readFileSync(fixture, 'utf8'));
  for (const k of Object.keys(want)) {
    const diff = Object.keys(want[k]).filter(s => (got[k] || {})[s] !== want[k][s]).map(s => `${s}: ${(got[k] || {})[s]} (was ${want[k][s]})`);
    check(`assistant: without the flag ${k} looks as before D9`, diff.length === 0 && Object.keys(want[k]).length > 5, diff.slice(0, 4).join(' || '));
  }
  // 1.87.0 (D15a): Classic has its own Interface field (#ui-mode, in its Appearance card), to come back to the new one
  check('assistant: without the flag none of D9 is drawn', await page.evaluate(() => !document.querySelector('.asst-nav, .asst-path, .asst-sec, #pv-nav, #act-nav, .asst-ui, #ui-tech')
    && (!document.querySelector('#ui-mode') || !!document.querySelector('#appearance-card > .fields > #ui-mode'))));

  // ---- under the flag: one navigation of two levels in the four pages, at 1440, 1024 and 390 px, light and dark ----
  for (const [w, h] of [[1440, 900], [1024, 800], [390, 844]]) for (const theme of ['light', 'dark']) for (const [v, hash] of Object.entries(PAGES)) {
    const at = `assistant ${w} ${theme} ${v}`;
    await goto(page, base, 'next', hash, w, h);
    await page.evaluate(t => { document.documentElement.dataset.theme = t; }, theme);
    await page.waitForFunction(v => document.querySelector(`#view-${v} .asst-nav .an-sec`), v, { timeout: 5000 }).catch(() => {});
    const sh = await page.evaluate(shape, v);
    check(`${at}: the navigation has the four pages, the current one open on its sections, the entry and the breadcrumb the address's`,
      !!sh && sh.pages === 'settings,memory,privacy,activity' && sh.cur === v && sh.secs >= 5 && sh.on === FIRST[v] && sh.crumb.length > 2, JSON.stringify(sh));
    check(`${at}: ${w >= 1440 ? 'a column beside the content' : 'a bar above the content'}`, !!sh && (w >= 1440 ? sh.column : sh.bar), JSON.stringify(sh));
    if (w > 760) check(`${at}: the rail lights the page`, sh?.rail === v, String(sh?.rail));
    const wide = await page.evaluate(overflow, v);
    check(`${at}: nothing overflows sideways`, wide.length === 0, wide.slice(0, 4).join(' | '));
    const sels = { page: `#view-${v} .asst-nav .an-page:not(.on) span`, cur: `#view-${v} .asst-nav .an-page.on span`, sec: `#view-${v} .asst-nav .an-sec:not(.on) .sn-t`,
      on: `#view-${v} .asst-nav .an-sec.on .sn-t`, crumb: `#view-${v} .asst-crumb`, path: `#view-${v} .asst-page` };
    if (w >= 1440 && v !== 'activity') sels.note = `#view-${v} .asst-nav .an-sec .sn-t small`;
    const con = await page.evaluate(contrastOf, sels);
    check(`${at}: the navigation's and the head's text reach 4.5:1`, Object.values(con).every(x => x >= 4.5), JSON.stringify(con));
    if (w === 390) {
      const small = [...await page.evaluate(smallTargets, `#view-${v} .asst-nav`), ...await page.evaluate(smallTargets, `#view-${v} > .page-head`)];
      check(`${at}: every target of the navigation and the head is 40 px or more`, small.length === 0, small.slice(0, 6).join(' | '));
    }
    if (theme === 'light') { // the focus: the first entry of the navigation, reached with Tab
      await page.evaluate(v => document.querySelector(`#view-${v} .asst-nav .an-page.on`)?.focus(), v); await page.keyboard.press('Tab');
      const ring = await page.evaluate(ringOf);
      check(`${at}: the focus shows on an entry of the navigation`, !!ring && ring.fv && ring.outline && ring.el === (v === 'memory' ? 'mind' : FIRST[v]), JSON.stringify(ring));
      await page.evaluate(() => document.activeElement?.blur());
    }
  }

  // on a phone the current section's chip is in view, even the last one
  await goto(page, base, 'next', 'settings/system', 390, 844);
  const chip = await page.evaluate(() => { const r = document.querySelector('#set-nav .an-secs')?.getBoundingClientRect(), c = document.querySelector('#set-nav .an-sec.on')?.getBoundingClientRect();
    return r && c ? { in: c.left >= r.left - 1 && c.right <= r.right + 1, l: Math.round(c.left), r: Math.round(c.right) } : null; });
  check('assistant 390 settings/system: the current section\'s chip is brought into view', !!chip?.in, JSON.stringify(chip));

  // ---- the actions still work under the flag (1280 px, as the flows run) ----
  const at = 'assistant next';
  await goto(page, base, 'next', 'settings/essentials', 1280, 860);
  await page.click('#set-nav .an-sec[data-a=channels]'); await idle(page);
  check(`${at}: a Settings entry opens its section and the address follows`, await page.isVisible('.set-sec[data-sec=channels]') && !await page.isVisible('.set-sec[data-sec=essentials]')
    && page.url().endsWith('#settings/channels') && (await page.getAttribute('#set-nav .an-sec[data-a=channels]', 'aria-current')) === 'page');
  await page.click('#set-nav .an-page[data-page=memory]'); await page.waitForSelector('#view-memory:not([hidden])'); await idle(page);
  check(`${at}: a page of the navigation opens that page`, page.url().includes('#memory') && await page.isVisible('#mem-nav .an-sec[data-a=library]'));
  await page.click('#mem-nav .an-sec[data-a=learning]'); await page.waitForSelector('#view-settings:not([hidden])'); await idle(page);
  const learn = await page.evaluate(() => [document.querySelector('#set-nav .an-page.on')?.dataset.page, document.querySelector('#set-nav .an-sec.on')?.dataset.a,
    document.querySelector('.rail a[data-view].active')?.dataset.view].join());
  check(`${at}: Memory › Learning opens the Learning settings, the navigation and the rail still on Memory`, await page.isVisible('.set-sec[data-sec=learning]') && learn === 'memory,learning,memory', learn);
  await goto(page, base, 'next', 'privacy', 1280, 860);
  await page.click('#pv-nav .an-sec[data-a=journal]'); await page.waitForTimeout(300);
  const jr = await page.evaluate(() => ({ top: Math.round(document.querySelector('#asec-privacy-journal').getBoundingClientRect().top), head: Math.round(document.querySelector('#view-privacy > .page-head').getBoundingClientRect().bottom),
    on: document.querySelector('#pv-nav .an-sec.on')?.dataset.a, hash: location.hash, end: (v => v.scrollTop + v.clientHeight >= v.scrollHeight - 2)(document.querySelector('#view-privacy')) }));
  check(`${at}: Privacy › Journal scrolls to the journal (under the head, or the page at its end), and the navigation and the address say so`,
    jr.top >= jr.head - 2 && (jr.top < jr.head + 120 || jr.end && jr.top < 860 - 100) && jr.on === 'journal' && jr.hash === '#privacy/journal', JSON.stringify(jr));
  await page.evaluate(() => { document.querySelector('#view-privacy').scrollTop = 0; }); await page.waitForTimeout(300);
  check(`${at}: scrolling back up, the navigation follows`, (await page.evaluate(() => document.querySelector('#pv-nav .an-sec.on')?.dataset.a)) === 'level');
  check(`${at}: every block of Privacy is still there, each in its section`,
    await page.evaluate(() => ['pv-level', 'pv-spaces', 'pv-pii', 'pv-flows', 'pv-security', 'pv-journal'].every(id => document.getElementById(id)?.closest('.asst-sec'))));
  await page.click('#pv-nav .an-sec[data-a=signin]'); await page.waitForSelector('#view-settings:not([hidden])'); await idle(page);
  check(`${at}: Privacy › Sign-in and permissions opens Settings › Security, the navigation on Privacy`,
    await page.isVisible('.set-sec[data-sec=security]') && (await page.evaluate(() => document.querySelector('#set-nav .an-page.on')?.dataset.page)) === 'privacy');
  await goto(page, base, 'next', 'activity', 1280, 860);
  check(`${at}: every block of Usage is still there, each in its section`,
    await page.evaluate(() => ['budget', 'usage', 'incidents', 'tools'].every(id => document.getElementById(id)?.closest('.asst-sec'))));
  check(`${at}: the periodic checks are not in Usage any more but in Automations (D11), and Usage's navigation does not offer them`,
    await page.evaluate(() => !!document.querySelector('#view-tasks #heartbeats') && !document.querySelector('#view-activity #heartbeats, #view-activity .hb-head')
      && !document.querySelector('#act-nav [data-a=checks]')));
  await page.click('#asst-budget'); await page.waitForSelector('#view-settings:not([hidden])'); await idle(page);
  check(`${at}: Usage › Change the limits opens the Budget tab of Settings › Model`, await page.isVisible('#mb-tabs .mb-tab[data-mtab=budget].on') && page.url().includes('#settings/'));
  // Settings › Essentials › Appearance: the technical details, then the classic interface and back
  await goto(page, base, 'next', 'settings/essentials', 1280, 860);
  await page.click('.set-sec[data-sec="essentials"] .set-tabs .tab:has-text("Appearance")');
  check(`${at}: Appearance offers the interface and the technical details`, await page.isVisible('#ui-mode') && await page.isVisible('#ui-tech') && (await page.inputValue('#ui-mode')) === 'next');
  await page.check('#ui-tech');
  check(`${at}: Show technical details turns html.show-tech on`, await page.evaluate(() => document.documentElement.classList.contains('show-tech')));
  await page.reload(); await page.waitForSelector('#view-settings:not([hidden])'); await idle(page);
  check(`${at}: after a reload the details are still shown`, await page.evaluate(() => document.documentElement.classList.contains('show-tech') && document.querySelector('#ui-tech').checked));
  await page.click('.set-sec[data-sec="essentials"] .set-tabs .tab:has-text("Appearance")');
  await page.uncheck('#ui-tech');
  check(`${at}: and turned off`, await page.evaluate(() => !document.documentElement.classList.contains('show-tech')));
  await Promise.all([page.waitForNavigation(), page.selectOption('#ui-mode', 'old')]); await page.waitForSelector('#shell:not([hidden])'); await idle(page);
  check(`${at}: choosing Classic reloads in the old interface, on the same page`,
    await page.evaluate(() => !document.documentElement.classList.contains('ui-next') && location.hash === '#settings/essentials'));
  // 1.87.0 (D15a): Classic has the same setting, to come back without typing ?ui=next
  await page.click('.set-sec[data-sec="essentials"] .set-tabs .tab:has-text("Appearance")').catch(() => {});
  check(`${at}: Classic's Appearance offers the interface too, on Classic`, await page.isVisible('#appearance-card #ui-mode') && (await page.inputValue('#ui-mode')) === 'old');
  await Promise.all([page.waitForNavigation(), page.selectOption('#ui-mode', 'next')]); await page.waitForSelector('#shell:not([hidden])'); await idle(page);
  check(`${at}: choosing New there reloads in the new interface, on the same page`,
    await page.evaluate(() => document.documentElement.classList.contains('ui-next') && location.hash === '#settings/essentials' && !!document.querySelector('#ui-mode')));
  await page.goto(`${base}/?ui=next#settings/essentials`); await page.waitForSelector('#shell:not([hidden])'); await idle(page);
  check(`${at}: and ?ui=next brings the new one back`, await page.evaluate(() => document.documentElement.classList.contains('ui-next') && !!document.querySelector('#ui-mode')));
  await page.goto(`${base}/?ui=old#chat`); await page.waitForSelector('#shell:not([hidden])'); await idle(page); // the next suites start from the old interface
};
