// Redesign D11 (docs/design/redesign/maquettes/pages/automatiser/: automatisations.html, travaux.html): Automations
// (#tasks) and Jobs (#jobs) in the new interface's preview (?ui=next) at 1440, 1024 and 390 px, light and dark. The top bar
// carries the page's name and its tabs (Scheduled · Periodic checks; the periodic checks moved here from Usage), the
// ready-to-use templates sit in a grid above « Your automations », each page has a short header and one empty state, the
// job rows show their state with an icon and their cost against the cap. Nothing overflows the page sideways, the text reads
// at 4.5:1, the focus shows, a finger's targets are 40 px or more on a phone, and the pages' own actions still work.
// Without the flag both pages (and the periodic checks, still under Usage there) are exactly as they were: their key
// computed styles match automations-old.json, taken from the code before D11 (TALIXIO_CAPTURE_AUTOMATIONS=1 writes it
// again; never do that after a change to these pages' styles).
import { readFileSync, writeFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { idle } from './flows.mjs';

const here = dirname(fileURLToPath(import.meta.url));
const PROPS = ['display', 'position', 'flexDirection', 'flexWrap', 'alignItems', 'justifyContent', 'gap', 'gridTemplateColumns', 'padding', 'margin',
  'borderTop', 'borderBottom', 'borderLeft', 'borderRadius', 'backgroundColor', 'color', 'fontFamily', 'fontSize', 'fontWeight', 'lineHeight',
  'whiteSpace', 'overflowX', 'boxShadow', 'minWidth', 'maxWidth', 'width', 'order'];
const PAGES = {
  tasks: ['#view-tasks', '#view-tasks .subtabs', '#view-tasks .subtabs a.active', '#view-tasks .subtabs a:not(.active)', '#view-tasks .page-head', '#view-tasks .page-head h2',
    '#view-tasks .page-head p', '#briefing-card', '#briefing-card b', '#briefing-card p', '#brief-time', '#brief-days', '#brief-save', '#brief-run', '#weekly-card', '#weekly-folder',
    '#watch-card', '#watch-card summary', '#tasks', '#tasks .task', '#tasks .task.paused', '#tasks .task h3', '#tasks .task .when', '#tasks .task .when .chip', '#tasks .task .actions',
    '#tasks .task .actions .btn', '#tasks .task .actions .btn-quiet', '#tasks .task .tier-select', '#tasks .task .prompt'],
  jobs: ['#view-jobs', '#view-jobs .subtabs a.active', '#view-jobs .subtabs a:not(.active)', '#view-jobs .page-head', '#view-jobs .page-head h2', '#jobs-help', '#jobs-filters',
    '#jobs-search', '#jobs-space', '#jobs-archived', '#jobs-archive-all', '#jobs-tags', '#jobs-tags .tag', '#directives', '#directives .dir-hint', '#jobs', '#jobs .task.job',
    '#jobs .task.job h3', '#jobs .task.job .when', '#jobs .task.job .pill', '#jobs .task.job .pill.done', '#jobs .task.job .space-chip', '#jobs .task.job .actions',
    '#jobs .task.job .actions .btn', '#jobs .task.job .cap', '#jobs .task.job .cap input', '#jobs .task.job .more', '#jobs .task.job > details', '#jobs .task.job > details > summary',
    '#jobs .task.job .jtags .tag', '#jobs .task.job .jtags .tag.add'],
  activity: ['#view-activity .hb-head', '#view-activity .hb-head h3', '#hb-run', '#hb-info', '#heartbeats', '#heartbeats .hb', '#heartbeats .hb .pill', '#heartbeats .hb p'],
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

/** The old pages' key computed styles at one width, light and dark. */
async function oldPages(page, base, w) {
  await page.setViewportSize({ width: w, height: w === 390 ? 844 : 860 });
  await page.goto(`${base}/?ui=old&au=${w}#tasks`); await page.waitForSelector('#tasks .task', { timeout: 10000 }); await idle(page);
  const out = { ui: await page.evaluate(() => uiMode()) };
  for (const theme of ['light', 'dark']) {
    await page.evaluate(t => { document.documentElement.dataset.theme = t; }, theme);
    for (const v of Object.keys(PAGES)) {
      await page.evaluate(v => { location.hash = '#' + v; }, v); await page.waitForSelector(`#view-${v}:not([hidden])`); await idle(page);
      if (v === 'jobs') await page.waitForSelector('#jobs .task.job', { timeout: 10000 });
      out[`${theme} ${v}`] = await sample(page, PAGES[v]);
    }
    await page.evaluate(() => { location.hash = '#tasks'; }); await idle(page);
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
  if (JSON.stringify(props) !== JSON.stringify(PROPS)) throw new Error('automations-old.json was taken with other properties: take it again from the code before D11');
  const out = {};
  for (const [width, keys] of Object.entries(widths)) { out[width] = {}; for (const [k, v] of Object.entries(keys)) {
    out[width][k] = typeof v !== 'object' || !v ? v : Object.fromEntries(Object.entries(v).map(([s, x]) => [s, x == null ? null : x.map(i => values[i]).join(' | ')]));
  } }
  return out;
};

/** In the page: the problems of the visible view, for the checks below. */
function audit({ phone, root }) {
  const vis = e => e.getClientRects().length > 0 && getComputedStyle(e).visibility !== 'hidden';
  const r0 = document.querySelector(root);
  const all = [r0, ...r0.querySelectorAll('*')].filter(vis);
  const cw = document.documentElement.clientWidth;
  const scroller = e => { for (let x = e.parentElement; x && x !== document.body; x = x.parentElement) { const o = getComputedStyle(x).overflowX; if (o === 'auto' || o === 'scroll' || o === 'hidden' || o === 'clip') return x; } return null; };
  const wide = all.filter(e => { const r = e.getBoundingClientRect(); return r.width && (r.right > cw + 1 || r.left < -1) && !scroller(e); })
    .map(e => `${e.tagName.toLowerCase()}${e.id ? '#' + e.id : ''}.${[...e.classList].join('.')} ${Math.round(e.getBoundingClientRect().left)}..${Math.round(e.getBoundingClientRect().right)}`);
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
    if (e.closest('[aria-hidden=true], option') || e.matches(':disabled')) continue;
    if (opac(e) < 0.05) continue;
    const bg = bgOf(e), c = rgb(getComputedStyle(e).color), fg = over([...c.slice(0, 3), c[3] * opac(e)], bg);
    const a = lum(fg), b = lum(bg), r = (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
    if (r < 4.5) low.push(`${e.tagName.toLowerCase()}.${[...e.classList].join('.')} "${e.textContent.trim().slice(0, 20)}" ${r.toFixed(2)}`);
  }
  const small = [];
  if (phone) for (const e of all.filter(e => e.matches('button, a[href], select, input:not([type=hidden]), [role=tab], summary') && !e.matches('p a, .when a, q a'))) { // a link in a sentence is a word, not a target
    const t = e.matches('input[type=checkbox], input[type=radio]') ? (e.closest('label') || e) : e;
    const r = t.getBoundingClientRect();
    if (r.height < 39.5 || r.width < 39.5) small.push(`${e.tagName.toLowerCase()}${e.id ? '#' + e.id : ''}.${[...e.classList].join('.')} "${(e.textContent || e.value || '').trim().slice(0, 14)}" ${Math.round(r.width)}x${Math.round(r.height)}`);
  }
  // the old drawings are gone: emoji glyphs in the page's own chrome (not in what the assistant wrote)
  const emoji = all.filter(e => !e.closest('.doc, .prompt, .hb p, q') && [...e.childNodes].some(n => n.nodeType === 3 && /[\u{1F300}-\u{1FAFF}\u{23F0}]/u.test(n.textContent)))
    .map(e => `${e.tagName.toLowerCase()}.${[...e.classList].join('.')} "${e.textContent.trim().slice(0, 16)}"`);
  return { wide, low, small, emoji, sw: document.documentElement.scrollWidth, cw };
}

/** The focus ring on an element reached with the keyboard. */
const ringOn = (page, sel) => page.evaluate(sel => { const a = document.activeElement, s = getComputedStyle(a);
  return { sel, got: a.tagName.toLowerCase() + '.' + [...a.classList].join('.') + ' ' + (a.textContent || '').trim().slice(0, 20), on: a.matches(sel), fv: a.matches(':focus-visible'), style: s.outlineStyle, width: parseFloat(s.outlineWidth), shadow: s.boxShadow }; }, sel);
const ringOk = r => r.on && r.fv && ((r.style !== 'none' && r.width >= 2) || /px [1-9]/.test(r.shadow));

export default async ({ page, base, check, root, data }) => {
  const php = code => execFileSync('php', ['-r', "require '" + join(root, 'src/autoload.php') + "';$a=\\Talixio\\App::fromEnv();" + code],
    { env: { ...process.env, TALIXIO_DATA_DIR: data, TALIXIO_STORE: join(data, 'store'), TALIXIO_PROVIDER: 'echo', TALIXIO_WEB_PASSWORD: 'pw' } }).toString();
  // automations, jobs in every state and periodic checks, as the scheduler, the jobs and the heartbeat would leave them
  php("$s=$a->store;$t=time();"
    + "$s->addTask('D11 Morning briefing probe','Prepare the day: calendar, mails to handle, reminders.','30 7 * * 1-5',$t+3600);"
    + "$s->addTask('D11 Competitor prices','Read the four competitors\\' price pages and note what changed since last week, in a table with the links.','0 10 * * 3',$t+7200);"
    + "$p=$s->addTask('D11 Monthly treasury point','Cash in, invoices due, the month ahead.','0 9 1 * *',$t+86400);$s->q('UPDATE tasks SET enabled=0 WHERE id=?',[$p]);"
    + "$j=$s->addJob('D11 Compare invoicing tools','Compare five invoicing tools.','standard',2.0,'agent',null,0,['invoicing','tools']);$s->updateJob($j,['status'=>'done','cost_usd'=>1.32,'started'=>$t-900,'finished'=>$t-60,'result'=>'Five tools compared on price, e-invoicing and export.']);"
    + "$j=$s->addJob('D11 Analyse three competitors of a client with a rather long title','Analyse them.','standard',2.0,'agent',null,0,['competition']);$s->updateJob($j,['status'=>'running','cost_usd'=>0.41,'started'=>$t-360]);"
    + "$j=$s->addJob('D11 Regulatory watch: e-invoicing 2026','Watch it.','deep',2.0,'agent');$s->updateJob($j,['status'=>'failed','cost_usd'=>2.0,'started'=>$t-700,'finished'=>$t-30,'result'=>'Stopped: cost cap reached after 11 steps.']);"
    + "$j=$s->addJob('D11 Prepare the board meeting','Prepare it.','fast',2.0,'agent');"
    + "$j=$s->addJob('D11 Seminar room in Lyon','Find one.','fast',1.0,'agent');$s->updateJob($j,['status'=>'cancelled','cost_usd'=>0.12,'started'=>$t-4000,'finished'=>$t-3900]);"
    + "$s->addHeartbeat('quiet','Briefing sent; nothing new since.',['mail_search']);$s->addHeartbeat('skipped','A conversation was going on: check postponed.');"
    + "$s->addHeartbeat('error','The calendar did not answer (connection expired).',['calendar_list']);$s->addHeartbeat('sent','A client waits for an answer on the delays for 2 days. Message sent.',['mail_search','calendar_list']);");

  // ---- without the flag: both pages and the periodic checks, as before D11 ----
  const got = { 1280: await oldPages(page, base, 1280), 390: await oldPages(page, base, 390) };
  const file = join(here, 'automations-old.json');
  if (process.env.TALIXIO_CAPTURE_AUTOMATIONS === '1') { writeFileSync(file, pack(got)); console.log('automations: wrote automations-old.json'); }
  const want = unpack(readFileSync(file, 'utf8'));
  for (const w of [1280, 390]) {
    const diff = [];
    for (const k of Object.keys(want[w])) {
      if (typeof want[w][k] !== 'object' || !want[w][k]) { if (want[w][k] !== got[w][k]) diff.push(`${k}: ${got[w][k]} (was ${want[w][k]})`); continue; }
      for (const s of Object.keys(want[w][k])) if (want[w][k][s] !== got[w][k]?.[s]) diff.push(`${k} ${s}: ${got[w][k]?.[s]} (was ${want[w][k][s]})`);
    }
    check(`automations: without the flag Automations, Jobs and the periodic checks are as before at ${w} px`, got[w].ui === 'old' && diff.length === 0, diff.slice(0, 4).join(' | '));
  }
  const oldLabels = await page.evaluate(() => ({ tabs: [...document.querySelectorAll('#view-tasks .subtabs a')].map(a => a.textContent.trim()), checks: !!document.querySelector('#view-activity #heartbeats') }));
  check('automations: without the flag the subtabs keep their old names and the periodic checks stay under Usage', oldLabels.tabs.join() === 'Routines,Missions' && oldLabels.checks, JSON.stringify(oldLabels));

  // ---- under the flag ----
  const filter = await page.evaluate(() => localStorage.getItem(LSK + 'talixio.jobs'));
  for (const w of [1024, 390, 1440]) { // 1440 last: its actions archive a job
    const phone = w === 390;
    await page.setViewportSize({ width: w, height: phone ? 844 : 900 });
    await page.goto(`${base}/?ui=next&au=${w}#tasks`); await page.waitForSelector('#tasks .task', { timeout: 10000 }); await idle(page);
    check(`automations next ${w}: the page is in the new interface`, await page.evaluate(() => uiMode()) === 'next');

    // the structure: a top bar with the name and the tabs, a short header, the templates in a grid, the rows
    const st = await page.evaluate(() => {
      const v = document.querySelector('#view-tasks'), bar = v.querySelector('.au-bar');
      const tabs = [...v.querySelectorAll('.au-tabs [role=tab]')];
      const tpl = [...v.querySelectorAll('.au-templates > .briefing-card')].map(c => c.id);
      const tops = tpl.map(id => Math.round(document.getElementById(id).getBoundingClientRect().top));
      return { bar: !!bar && bar.getBoundingClientRect().top - v.getBoundingClientRect().top < 2 && [...bar.children].every(c => c.getBoundingClientRect().bottom <= bar.getBoundingClientRect().bottom + 0.5), title: v.querySelector('.subtabs a.active')?.textContent.trim(), other: v.querySelector('.subtabs a:not(.active)')?.textContent.trim(),
        tabs: tabs.map(t => t.textContent.replace(/\s+/g, ' ').trim()), sel: tabs.map(t => t.getAttribute('aria-selected')), h2: !!v.querySelector('.page-head h2')?.getClientRects().length,
        head: v.querySelector('.page-head p')?.textContent.trim().length || 0, tpl, tops, rows: v.querySelectorAll('#tasks .task').length,
        st: [...v.querySelectorAll('#tasks .task .au-st')].map(s => s.textContent.trim()), icons: v.querySelectorAll('.au-bar svg.i, .au-templates svg.i, #tasks svg.i').length,
        ask: !!v.querySelector('.au-bar .au-ask'), h3: [...v.querySelectorAll('.au-h')].map(h => h.textContent.trim()) };
    });
    check(`automations next ${w}: a top bar holds the page's name, the link to Jobs and the tabs Scheduled · Periodic checks`,
      st.bar && st.title === 'Automations' && st.other === 'Background work' && st.tabs.length === 2 && /^On a schedule/.test(st.tabs[0]) && st.tabs[1] === 'Periodic checks' && st.sel.join() === 'true,false' && st.ask, JSON.stringify(st));
    check(`automations next ${w}: a short header (the title is in the bar), the three templates in a grid, then « Your automations »`,
      !st.h2 && st.head > 20 && st.head < 140 && st.tpl.join() === 'briefing-card,weekly-card,watch-card' && (w !== 1440 || new Set(st.tops).size === 1)
      && st.h3.slice(0, 2).join() === 'Ready to use,Your automations', JSON.stringify(st));
    check(`automations next ${w}: each automation shows its state (Planned or Paused) and the page draws Lucide icons`,
      st.rows >= 3 && st.st.length === st.rows && st.st.includes('Paused') && st.st.includes('Planned') && st.icons >= 8, JSON.stringify({ st: st.st, icons: st.icons }));

    for (const theme of ['light', 'dark']) {
      await page.evaluate(t => { document.documentElement.dataset.theme = t; }, theme);
      const key = `automations next ${w} ${theme}`;
      const bad = { wide: [], low: [], small: [], emoji: [] };
      const take = async (where, rootSel) => { const a = await page.evaluate(audit, { phone, root: rootSel }); if (a.sw > a.cw) a.wide.unshift(`page ${a.sw} > ${a.cw}`); for (const k of Object.keys(bad)) bad[k].push(...a[k].map(x => `${where}: ${x}`)); };
      await page.evaluate(() => { location.hash = '#tasks'; }); await idle(page);
      await page.click('#view-tasks .au-tabs [data-au-tab=sched]'); await idle(page);
      await take('scheduled', '#view-tasks');
      await page.click('#watch-card > summary'); await idle(page);
      await take('watch form', '#view-tasks');
      await page.click('#watch-card > summary'); await idle(page);
      await page.click('#view-tasks .au-tabs [data-au-tab=checks]'); await idle(page);
      await take('checks', '#view-tasks');
      await page.evaluate(() => { location.hash = '#jobs'; }); await page.waitForSelector('#jobs .task.job', { timeout: 10000 }); await idle(page);
      await take('jobs', '#view-jobs');
      await page.click('#jobs .task.job > details > summary'); await idle(page);
      await take('job open', '#view-jobs');
      await page.click('#jobs .task.job > details > summary'); await idle(page);
      check(`${key}: nothing overflows the page sideways`, bad.wide.length === 0, bad.wide.slice(0, 4).join(' | '));
      check(`${key}: text contrast is at least 4.5:1`, bad.low.length === 0, [...new Set(bad.low)].slice(0, 6).join(' | '));
      check(`${key}: no emoji drawing left in the pages' chrome (Lucide icons instead)`, bad.emoji.length === 0, [...new Set(bad.emoji)].slice(0, 6).join(' | '));
      if (phone) check(`${key}: the targets are 40 px or more`, bad.small.length === 0, [...new Set(bad.small)].slice(0, 8).join(' | '));

      // the focus ring on a tab, on a row's button and on a job's summary, reached with the keyboard
      const ring = [];
      await page.evaluate(() => { location.hash = '#tasks'; }); await idle(page); await page.click('#view-tasks .au-tabs [data-au-tab=sched]'); await idle(page);
      for (const sel of ['#view-tasks .au-tabs [data-au-tab=sched]', '#tasks .task [data-a=run]']) {
        await page.focus(sel); await page.keyboard.press('Shift+Tab'); await page.keyboard.press('Tab'); ring.push(await ringOn(page, sel));
      }
      await page.evaluate(() => { location.hash = '#jobs'; }); await page.waitForSelector('#jobs .task.job'); await idle(page);
      for (const sel of ['#jobs .task.job > details > summary', '#jobs-search']) {
        await page.focus(sel); await page.keyboard.press('Shift+Tab'); await page.keyboard.press('Tab'); ring.push(await ringOn(page, sel));
      }
      check(`${key}: the focus ring shows on a tab, a row's button, a job's details and the search`, ring.every(ringOk), JSON.stringify(ring.filter(r => !ringOk(r))));
    }
    await page.evaluate(() => { delete document.documentElement.dataset.theme; });

    // Jobs: its bar, its short header, the rows with their state and cost against the cap
    const jb = await page.evaluate(() => {
      const v = document.querySelector('#view-jobs'), rows = [...v.querySelectorAll('#jobs .task.job')].filter(r => /^D11 /.test(r.querySelector('h3').textContent));
      return { title: v.querySelector('.subtabs a.active')?.textContent.trim(), bar: !!v.querySelector('.au-bar #jobs-archive-all, .au-bar .subtabs'), h2: !!v.querySelector('.page-head h2')?.getClientRects().length,
        help: v.querySelector('#jobs-help').textContent.trim().length, rows: rows.length,
        st: rows.map(r => ({ icon: !!r.querySelector('.au-jst svg.i'), bar: !!r.querySelector('.au-cost .progress > span'), cost: r.querySelector('.au-cost')?.textContent.replace(/\s+/g, ' ').trim() })),
        capped: rows.find(r => /Regulatory/.test(r.textContent))?.querySelector(':scope > .actions [data-a=continue]')?.getClientRects().length > 0 };
    });
    check(`jobs next ${w}: the top bar names the page (Background work), the header is short, the rows show their state with an icon and the cost against the cap`,
      jb.title === 'Background work' && jb.bar && !jb.h2 && jb.help > 20 && jb.help < 200 && jb.rows === 5 && jb.st.every(s => s.icon && s.bar && / of /.test(s.cost)), JSON.stringify(jb));
    check(`jobs next ${w}: a job stopped by its cap offers Continue in its row`, jb.capped, JSON.stringify(jb));

    if (w === 1440) {
      // the actions: the tabs, Check now, Pause and Resume, the Jobs link, Ask in the chat, the search, Archive
      await page.evaluate(() => { location.hash = '#tasks'; }); await idle(page);
      await page.click('#view-tasks .au-tabs [data-au-tab=checks]'); await idle(page);
      const ck = await page.evaluate(() => ({ sel: document.querySelector('#view-tasks [data-au-tab=checks]').getAttribute('aria-selected'), hb: document.querySelectorAll('#view-tasks #heartbeats .hb').length,
        run: !!document.querySelector('#view-tasks #hb-run')?.getClientRects().length, sched: !!document.querySelector('#briefing-card').getClientRects().length, latest: document.querySelector('#view-tasks .au-checks .au-h')?.textContent.trim() }));
      check('automations next: the Periodic checks tab shows the checks (moved from Usage) and hides the scheduled ones', ck.sel === 'true' && ck.hb >= 4 && ck.run && !ck.sched && ck.latest === 'Latest checks', JSON.stringify(ck));
      const runReq = page.waitForRequest(r => r.url().includes('api/heartbeat/run') && r.method() === 'POST', { timeout: 5000 }).then(() => true).catch(() => false);
      await page.click('#hb-run'); const sent = await runReq; await idle(page);
      check('automations next: Check now asks for a check', sent);
      await page.click('#view-tasks .au-tabs [data-au-tab=sched]'); await idle(page);
      const row = page.locator('#tasks .task', { hasText: 'D11 Competitor prices' });
      await row.locator('[data-a=toggle]').click(); await idle(page);
      const paused = await page.evaluate(async () => (await api('api/tasks')).tasks.find(t => t.title === 'D11 Competitor prices').enabled);
      const shown = (await page.locator('#tasks .task', { hasText: 'D11 Competitor prices' }).locator('.au-st').textContent()).trim();
      await page.locator('#tasks .task', { hasText: 'D11 Competitor prices' }).locator('[data-a=toggle]').click(); await idle(page);
      const back = await page.evaluate(async () => (await api('api/tasks')).tasks.find(t => t.title === 'D11 Competitor prices').enabled);
      check('automations next: Pause pauses an automation (its state says so) and Resume brings it back', !+paused && shown === 'Paused' && !!+back, JSON.stringify({ paused, shown, back }));
      await page.click('#view-tasks .au-ask'); await page.waitForSelector('#view-chat:not([hidden])', { timeout: 4000 }).catch(() => {}); await idle(page);
      check('automations next: Ask in the chat opens the chat with the composer focused', await page.evaluate(() => location.hash.startsWith('#chat') && document.activeElement?.id === 'input'));
      await page.evaluate(() => { location.hash = '#tasks'; }); await idle(page);
      await page.click('#view-tasks .subtabs a[data-view=jobs]'); await page.waitForSelector('#view-jobs:not([hidden]) #jobs .task.job', { timeout: 5000 }); await idle(page);
      check('automations next: the link in the bar opens Jobs', await page.evaluate(() => location.hash === '#jobs'));
      await page.fill('#jobs-search', 'invoicing tools'); await page.waitForFunction(() => document.querySelectorAll('#jobs .task.job').length === 1, null, { timeout: 5000 }).catch(() => {}); await idle(page);
      const one = await page.evaluate(() => [...document.querySelectorAll('#jobs .task.job h3')].map(h => h.textContent));
      check('jobs next: the search filters the rows', one.length === 1 && /invoicing/.test(one[0]), JSON.stringify(one));
      await page.locator('#jobs .task.job > details > summary').first().click(); await idle(page);
      await page.locator('#jobs .task.job [data-a=archive]').first().click(); await idle(page);
      const arch = await page.evaluate(async () => +(await api('api/jobs?archived=1&q=invoicing')).jobs.some(j => /^D11 Compare/.test(j.title)));
      check('jobs next: Archive, in the opened row, archives the job', arch === 1, String(arch));
      // one empty state per page: a search with no match, then nothing at all (the API answers empty lists)
      await page.fill('#jobs-search', 'zzz-no-such-job'); await page.waitForFunction(() => !document.querySelector('#jobs .task.job'), null, { timeout: 5000 }).catch(() => {}); await idle(page);
      const none = await page.evaluate(() => [...document.querySelectorAll('#view-jobs .placeholder, #view-jobs .empty')].filter(e => e.getClientRects().length).map(e => e.textContent.trim().slice(0, 40)));
      check('jobs next: a search with no match shows one empty state', none.length === 1 && /No job matches/.test(none[0]), JSON.stringify(none));
      await page.fill('#jobs-search', ''); await idle(page);
      await page.route('**/api/jobs?*', r => r.fulfill({ json: { jobs: [], directives: [], tags: {}, archived_count: 0, archive_days: 30 } }));
      await page.route('**/api/tasks', r => r.fulfill({ json: { tasks: [] } }));
      await page.evaluate(() => { jobsFilter.q = ''; jobsFilter.archived = false; return loadJobs(); }); await idle(page);
      const empty = await page.evaluate(() => { const e = [...document.querySelectorAll('#view-jobs .placeholder, #view-jobs .empty')].filter(e => e.getClientRects().length);
        return { n: e.length, text: e.map(x => x.textContent.replace(/\s+/g, ' ').trim()), btn: !!e[0]?.querySelector('.btn-primary svg.i'), hint: !!document.querySelector('#directives .dir-hint') }; });
      check('jobs next: with no job and no directive the page has one empty state, which names the teams and offers Ask in the chat',
        empty.n === 1 && empty.hint && /No background jobs yet/.test(empty.text[0]) && /No directives yet/.test(empty.text[0]) && empty.btn, JSON.stringify(empty));
      await page.evaluate(() => { location.hash = '#tasks'; }); await idle(page);
      const tEmpty = await page.evaluate(() => { const e = [...document.querySelectorAll('#view-tasks .placeholder, #view-tasks .empty')].filter(e => e.getClientRects().length);
        return { n: e.length, text: e.map(x => x.textContent.replace(/\s+/g, ' ').trim()), btn: !!e[0]?.querySelector('.btn-primary'), tpl: !!document.querySelector('#briefing-card').getClientRects().length }; });
      check('automations next: with nothing scheduled the page has one empty state with Ask in the chat, under the templates', tEmpty.n === 1 && /Nothing scheduled yet/.test(tEmpty.text[0]) && tEmpty.btn && tEmpty.tpl, JSON.stringify(tEmpty));
      await page.unroute('**/api/jobs?*'); await page.unroute('**/api/tasks');
      if (process.env.TALIXIO_SHOTS) await page.screenshot({ path: join(process.env.TALIXIO_SHOTS, 'empty-tasks.png'), fullPage: true });
    }
    if (process.env.TALIXIO_SHOTS) for (const theme of ['light', 'dark']) {
      await page.evaluate(t => { document.documentElement.dataset.theme = t; }, theme);
      for (const [v, tab] of [['tasks', 'sched'], ['tasks', 'checks'], ['jobs', '']]) {
        await page.evaluate(v => { location.hash = '#' + v; }, v); await idle(page);
        if (tab) { await page.click(`#view-tasks .au-tabs [data-au-tab=${tab}]`); await idle(page); }
        await page.screenshot({ path: join(process.env.TALIXIO_SHOTS, `${v}${tab ? '-' + tab : ''}-${w}-${theme}.png`), fullPage: true });
      }
      await page.evaluate(() => { delete document.documentElement.dataset.theme; });
    }
  }
  // what this suite added goes away, so the flows find the pages as they were
  php("$s=$a->store;$s->q(\"DELETE FROM tasks WHERE title LIKE 'D11 %'\");$s->q(\"DELETE FROM jobs WHERE title LIKE 'D11 %'\");$s->q('DELETE FROM heartbeats');");
  await page.evaluate(f => { if (f == null) localStorage.removeItem(LSK + 'talixio.jobs'); else localStorage.setItem(LSK + 'talixio.jobs', f); }, filter);
  await page.setViewportSize({ width: 1280, height: 860 });
  await page.goto(`${base}/?ui=old#chat`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  check('automations: back in the old interface after the pass', await page.evaluate(() => uiMode()) === 'old');
};
