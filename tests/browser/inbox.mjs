// Redesign D6 (docs/design/redesign/ux-architecture.md §3.2-3.5, §5 row 4; the socle's shell.html is this page's model):
// « To handle » (#inbox), a page of the new interface's preview (?ui=next) only. One list of what waits for the user:
// approvals, agents' questions (the board's « Needs you »), mail to deal with, unread notifications; tabs by kind with
// their counts, one badge on the sidebar's entry and on the phone bar's third tab. Each row opens its source and keeps the
// source's own actions (Approve / Reject, Allow / Deny, Done / Prepare a reply / → Task, Mark as read): they call the
// routes the source pages call, nothing new on the server. At 1440, 1024 and 390 px, light and dark: nothing wider than
// the window, text at 4.5:1, a visible focus ring, 40 px targets on a phone. Without the flag nothing of it exists and the
// Notifications and Mail views look as they did before D6 (inbox-old.json; TALIXIO_CAPTURE_INBOX=1 writes it again,
// from the code before D6 only).
import { readFileSync, writeFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { execFileSync } from 'node:child_process';
import { idle } from './flows.mjs';

const here = dirname(fileURLToPath(import.meta.url));
const PROPS = ['display', 'flex-direction', 'color', 'background-color', 'border-top-color', 'border-top-width', 'border-left-width', 'border-top-left-radius',
  'font-family', 'font-size', 'font-weight', 'line-height', 'padding-top', 'padding-left', 'margin-top', 'gap', 'max-width', 'width', 'height', 'box-shadow'];
// sizes that follow the content, not the style: the time reads « Sun 10:04 » (its width, and its title's beside it,
// change with the day the suite runs), and the list is as tall as the notifications the suites before this one left
const CONTENT_SIZED = { title: ['width'], time: ['width'], list: ['height'] };
const OLD = {
  railNotif: '.rail a[data-view=notifications]', railBadge: '#notif-count', railMail: '.rail a[data-view=mail]',
  notifView: '#view-notifications', notifHead: '#view-notifications .page-head', notifH: '#view-notifications h2', notifBar: '#view-notifications .notif-bar',
  allRead: '#notif-all-read', clear: '#notif-clear', list: '#notif-list', item: '#notif-list .notif', link: '#notif-list .notif a', title: '#notif-list .notif-head b',
  time: '#notif-list .notif-head time', body: '#notif-list .notif-body',
  mailView: '#view-mail', mailH: '#view-mail h2', mailRun: '#mail-run', mailAll: '#mail-all-label', mailList: '#mail-list', mailPh: '#mail-list .placeholder',
};

/** Runs PHP against the test server's data (seeding what a real assistant would have). */
const php = (ctx, code) => execFileSync('php', ['-r', "require '" + join(ctx.root, 'src/autoload.php') + "';$a=\\Talixio\\App::fromEnv();" + code],
  { env: { ...process.env, TALIXIO_DATA_DIR: ctx.data, TALIXIO_STORE: join(ctx.data, 'store'), TALIXIO_PROVIDER: 'echo', TALIXIO_WEB_PASSWORD: 'pw', TALIXIO_NOTIFY: 'none' } }).toString();

async function seedNotification(ctx, title) {
  php(ctx, `$a->notifier()->notify('${title}', 'D6 body: **the report** is ready.', 0, 'internal', 'system');`);
}

const sample = (page, sels) => page.evaluate(([sels, props]) => {
  const out = {};
  for (const [k, s] of Object.entries(sels)) { const e = document.querySelector(s); if (!e) { out[k] = null; continue; } const c = getComputedStyle(e); out[k] = Object.fromEntries(props.map(p => [p, c.getPropertyValue(p)])); }
  return out;
}, [sels, PROPS]);

/** The old interface's Notifications view (with an unread notification) and Mail view, light and dark. */
export async function inboxOldSample(ctx) {
  const { page, base } = ctx;
  await page.setViewportSize({ width: 1280, height: 860 });
  await page.goto(`${base}/?ui=old&d6=old#notifications`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  if (!await page.evaluate(() => [...document.querySelectorAll('#notif-list .notif.unread')].some(n => n.textContent.includes('D6 sample')))) {
    await seedNotification(ctx, 'D6 sample notification');
    await page.reload(); await page.waitForSelector('#shell:not([hidden])'); await idle(page);
  }
  await page.waitForSelector('#notif-list .notif.unread', { timeout: 8000 });
  const take = async () => {
    await page.evaluate(() => { location.hash = '#notifications'; }); await idle(page);
    const a = await sample(page, Object.fromEntries(Object.entries(OLD).filter(([k]) => !/^mail/.test(k))));
    await page.evaluate(() => { location.hash = '#mail'; }); await idle(page);
    const b = await sample(page, Object.fromEntries(Object.entries(OLD).filter(([k]) => /^mail/.test(k))));
    return { ...a, ...b };
  };
  const light = await take();
  await page.evaluate(() => { document.documentElement.dataset.theme = 'dark'; });
  const dark = await take();
  await page.evaluate(() => { delete document.documentElement.dataset.theme; location.hash = '#chat'; }); await idle(page);
  return { light, dark };
}

// ---- seeding, under the flag ----
const AGENT = id => `$a->agentHub()->event(['session_id'=>'${id}','hook_event_name'=>'SessionStart','cwd'=>'/srv/d6-${id}'],'d6-box');`;
async function seedAll(ctx) {
  php(ctx, `$a->approvals()->request('board_add',['title'=>'Call the bank about D6'],\\Talixio\\Tools::brief('board_add',['title'=>'Call the bank about D6']));`
    + AGENT('d6perm') + `$a->agentHub()->event(['session_id'=>'d6perm','hook_event_name'=>'PermissionRequest','tool_name'=>'Bash','tool_input'=>['command'=>'ls -la /srv/d6'],'cwd'=>'/srv/d6-perm'],'d6-box');`
    + AGENT('d6wait') + `$a->agentHub()->event(['session_id'=>'d6wait','hook_event_name'=>'Stop','last_assistant_message'=>'Shall I deploy the D6 branch now? Answer yes or no.','cwd'=>'/srv/d6-wait'],'d6-box');`
    + `$t=time();foreach([[9601,'reply','Ada Example','Lunch on Thursday for D6?'],[9602,'action','Billing Desk','Invoice D6 to approve'],[9603,'fyi','News Letter','D6 weekly digest']] as [$u,$l,$s,$j])`
    + `$a->store->q("INSERT OR REPLACE INTO mail_triage(uid,ts,sender,email,subject,snippet,label,summary,by,status,created) VALUES(?,?,?,?,?,?,?,?,?,?,?)",[$u,$t-600,$s,'d6@example.test',$j,'A short D6 snippet.',$l,'',"model",'open',$t]);`);
  await seedNotification(ctx, 'D6 unread notification');
}
function unseed(ctx) {
  php(ctx, `foreach(['claude-code:d6perm','claude-code:d6wait'] as $s) $a->agentHub()->forget($s); $a->store->q('DELETE FROM mail_triage WHERE uid BETWEEN 9600 AND 9699');`
    + `foreach($a->approvals()->pending() as $p) if(str_contains($p['summary'],'D6')) $a->approvals()->decide((int)$p['id'], false, 'web');`);
}
/** The mailbox is not connected in the test server: the page is told it is, the rows are the real ones (and their routes). */
async function fakeMailbox(page) {
  await page.route(/\/api\/mail(\?.*)?$/, async route => {
    if (route.request().method() !== 'GET') return route.continue();
    const r = await route.fetch(); const d = await r.json();
    await route.fulfill({ response: r, json: { ...d, mailbox: true, enabled: true, last_run: true } });
  });
}

async function open(page, base, w, h, hash = '#inbox') {
  await page.setViewportSize({ width: w, height: h });
  await page.goto(`${base}/?ui=next&d6=${w}${hash}`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 });
  await page.waitForFunction(() => document.getElementById('i-inbox'), null, { timeout: 10000 }); await idle(page);
  if (hash === '#inbox') await page.waitForSelector('#inbox-list .ix-row', { timeout: 8000 });
}
const kinds = page => page.evaluate(() => [...document.querySelectorAll('#inbox-list .ix-row')].filter(r => r.getClientRects().length).map(r => r.dataset.kind));

export default async (ctx) => {
  const { page, base, check } = ctx;
  // ---- without the flag: no page, no entry; Notifications and Mail as before D6 ----
  const fixture = join(here, 'inbox-old.json');
  const got = await inboxOldSample(ctx);
  if (process.env.TALIXIO_CAPTURE_INBOX === '1') { writeFileSync(fixture, JSON.stringify(got, null, 1) + '\n'); console.log('inbox: captured inbox-old.json'); }
  const want = JSON.parse(readFileSync(fixture, 'utf8'));
  for (const th of ['light', 'dark']) {
    const diff = [];
    for (const [el, props] of Object.entries(want[th])) {
      if ((props === null) !== (got[th][el] === null)) { diff.push(`${el}: present ${got[th][el] !== null} (was ${props !== null})`); continue; }
      for (const [p, v] of Object.entries(props || {})) if (got[th][el][p] !== v && !(CONTENT_SIZED[el] || []).includes(p)) diff.push(`${el} ${p}: ${got[th][el][p]} (was ${v})`);
    }
    check(`inbox: without the flag Notifications and Mail look as before D6 (${th})`, diff.length === 0 && Object.keys(want[th]).length >= 20, diff.slice(0, 6).join(' | '));
  }
  await page.goto(`${base}/?ui=old&d6=old2#inbox`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  const old = await page.evaluate(() => ({ ui: uiMode(), view: !!document.getElementById('view-inbox'), entry: !!document.querySelector('a[data-view=inbox]'), key: 'inbox' in VIEWS,
    chat: !document.getElementById('view-chat').hidden, badge: !!document.getElementById('inbox-count') }));
  check('inbox: without the flag there is no inbox: no view, no entry, #inbox opens the chat', old.ui === 'old' && !old.view && !old.entry && !old.key && old.chat && !old.badge, JSON.stringify(old));

  // ---- under the flag ----
  await seedAll(ctx);
  await fakeMailbox(page);
  try {
    for (const [w, h] of [[1440, 900], [1024, 800], [390, 844]]) {
      await open(page, base, w, h);
      const at = `inbox next ${w}`;
      const shape = await page.evaluate(() => {
        const vis = e => !!e && e.getClientRects().length > 0 && getComputedStyle(e).visibility !== 'hidden';
        const rows = [...document.querySelectorAll('#inbox-list .ix-row')].filter(vis);
        const entry = document.querySelector('.rail a[data-view=inbox]'), badge = document.getElementById('inbox-count');
        const tabs = [...document.querySelectorAll('#view-inbox [role=tab]')];
        const total = (state.notifUnread || 0) + (state.pendingApprovals || 0) + (state.agentsNeed || 0);
        return { shown: !document.getElementById('view-inbox').hidden, title: document.querySelector('#view-inbox h2')?.textContent,
          kinds: [...new Set(rows.map(r => r.dataset.kind))], n: rows.length, entry: vis(entry), active: entry?.classList.contains('active'),
          badge: vis(badge) ? +badge.textContent : null, total, tabs: tabs.map(t => [t.dataset.ix, t.getAttribute('aria-selected'), +(t.querySelector('.count')?.textContent || 0)]),
          sprite: entry?.querySelector('svg.i use')?.getAttribute('href'), icons: rows.every(r => r.querySelector('.ix-ic svg.i use')),
          sources: rows.every(r => r.querySelector('a.ix-title[href]')), notifEntry: vis(document.querySelector('.rail .nav a[data-view=notifications]')),
          notifBadge: vis(document.getElementById('notif-count')) };
      });
      check(`${at}: the page shows, titled, in the new interface`, shape.shown && /handle|traiter/i.test(shape.title || ''), JSON.stringify(shape));
      check(`${at}: one list of the four kinds (approvals, agents' questions, mail, notifications), each row with its icon and a link to its source`,
        ['approval', 'agent', 'mail', 'notif'].every(k => shape.kinds.includes(k)) && shape.icons && shape.sources, JSON.stringify(shape));
      check(`${at}: the entry shows with the inbox icon, active, its badge the total (unread + approvals + agents + mail to deal with)`,
        shape.entry && shape.active && shape.sprite === '#i-inbox' && shape.badge >= shape.total + 2 && shape.badge === shape.tabs.find(t => t[0] === 'all')?.[2], JSON.stringify(shape));
      check(`${at}: tabs by kind with their counts, All selected`, shape.tabs.length === 5 && shape.tabs[0][0] === 'all' && shape.tabs[0][1] === 'true'
        && shape.tabs.filter(t => t[1] === 'true').length === 1 && shape.tabs.slice(1).every(t => t[2] >= 1), JSON.stringify(shape.tabs));
      check(`${at}: the notifications' own badge gives way to the inbox's`, !shape.notifBadge, JSON.stringify(shape));
      if (w === 390) {
        const bar = await page.evaluate(() => {
          const items = [...document.querySelectorAll('.rail a[data-view], #more-btn')].filter(a => !a.closest('#more-sheet') && a.getClientRects().length);
          const rs = items.map(a => a.getBoundingClientRect());
          return { order: items.slice().sort((a, b) => a.getBoundingClientRect().left - b.getBoundingClientRect().left).map(a => a.dataset.view || a.id),
            small: rs.filter(r => r.height < 40 || r.width < 40).length, row: new Set(rs.map(r => Math.round(r.top))).size,
            label: document.querySelector('.rail a[data-view=inbox] > span:not(.rail-badge)')?.textContent };
        });
        check('inbox next 390: the phone bar is Chat, Tasks, To handle, Files, More (ux-architecture §3.5)', JSON.stringify(bar.order) === JSON.stringify(['chat', 'board', 'inbox', 'library', 'more-btn'])
          && bar.small === 0 && bar.row === 1 && (bar.label || '').length <= 12, JSON.stringify(bar));
        await page.click('#more-btn');
        const it = await page.$('#more-sheet a[data-view=notifications]');
        check('inbox next 390: Notifications moves into More', !!it && await it.isVisible());
        await page.keyboard.press('Escape'); await page.evaluate(() => closeMore());
      } else check(`${at}: Notifications keeps its entry under To handle`, shape.notifEntry, JSON.stringify(shape));

      // the tabs filter
      await page.click('#view-inbox [role=tab][data-ix=mail]');
      const mk = await kinds(page);
      check(`${at}: the Mail tab lists only mail to deal with (to answer, to do)`, mk.length === 2 && mk.every(k => k === 'mail'), JSON.stringify(mk));
      await page.click('#view-inbox [role=tab][data-ix=agents]');
      const ak = await kinds(page);
      check(`${at}: the agents' tab lists the sessions that need you`, ak.length >= 2 && ak.every(k => k === 'agent'), JSON.stringify(ak));
      await page.keyboard.press('ArrowRight'); // the arrows move along the tabs
      const kb = await page.evaluate(() => ({ sel: document.querySelector('#view-inbox [role=tab][aria-selected=true]')?.dataset.ix, focus: document.activeElement?.dataset.ix }));
      check(`${at}: the arrow keys move along the tabs`, kb.sel === 'mail' && kb.focus === 'mail', JSON.stringify(kb));
      await page.click('#view-inbox [role=tab][data-ix=all]');

      for (const theme of ['light', 'dark']) {
        await page.evaluate(t => { document.documentElement.dataset.theme = t; }, theme);
        // the buttons' colours ease in (--dur-1): measure them once settled
        await page.evaluate(() => Promise.all(document.getAnimations().filter(a => a.effect?.getComputedTiming().endTime !== Infinity).map(a => a.finished.catch(() => {}))));
        const wide = await page.evaluate(() => {
          const v = document.getElementById('view-inbox');
          const scrolls = e => { for (let x = e.parentElement; x && x !== v; x = x.parentElement) { const o = getComputedStyle(x).overflowX; if (o === 'auto' || o === 'scroll') return true; } return false; };
          const bad = [...v.querySelectorAll('*')].filter(e => e.getClientRects().length && !scrolls(e)).filter(e => { const r = e.getBoundingClientRect(); return r.right > innerWidth + 1 || r.left < -1; })
            .map(e => e.id || e.className?.baseVal || e.className || e.tagName);
          const cut = [...v.querySelectorAll('.ix-acts .btn, [role=tab]')].filter(b => b.getClientRects().length && !scrolls(b) && b.scrollWidth > b.clientWidth + 1).map(b => b.textContent);
          return { bad: bad.slice(0, 5), cut, doc: document.documentElement.scrollWidth - document.documentElement.clientWidth, view: v.scrollWidth - v.clientWidth };
        });
        check(`${at} ${theme}: nothing overflows the window sideways, no button cut`, wide.bad.length === 0 && wide.cut.length === 0 && wide.doc <= 0 && wide.view <= 0, JSON.stringify(wide));
        const con = await page.evaluate(() => {
          const cv = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
          const rgb = col => { cv.clearRect(0, 0, 1, 1); cv.fillStyle = '#000'; cv.fillStyle = col; cv.fillRect(0, 0, 1, 1); return [...cv.getImageData(0, 0, 1, 1).data]; };
          const lum = ([r, g, b]) => [r, g, b].map(v => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; }).reduce((a, v, i) => a + v * [0.2126, 0.7152, 0.0722][i], 0);
          const bgOf = e => { for (let x = e; x; x = x.parentElement) { const c = rgb(getComputedStyle(x).backgroundColor); if (c[3] === 255) return c; } return rgb(getComputedStyle(document.body).backgroundColor); };
          const ratio = e => { const a = lum(rgb(getComputedStyle(e).color)), b = lum(bgOf(e)); return Math.round(100 * (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05)) / 100; };
          const sels = { title: '#view-inbox h2', tab: '#view-inbox [role=tab]:not([aria-selected=true])', tabOn: '#view-inbox [role=tab][aria-selected=true]', count: '#view-inbox [role=tab] .count',
            intro: '#view-inbox .inbox-intro', rowTitle: '#inbox-list .ix-title', sub: '#inbox-list .ix-sub', status: '#inbox-list .ix-status', time: '#inbox-list .ix-meta time',
            primary: '#inbox-list .ix-acts .btn-primary', btn: '#inbox-list .ix-acts .btn:not(.btn-primary)', code: '#inbox-list .ix-sub code', foot: '#view-inbox .inbox-foot a',
            badge: '#inbox-count', entry: '.rail a[data-view=inbox] > span:not(.rail-badge)' };
          const out = {};
          for (const [k, s] of Object.entries(sels)) { const all = [...document.querySelectorAll(s)].filter(e => e.getClientRects().length); out[k] = all.length ? Math.min(...all.map(ratio)) : null; const w = all.find(e => ratio(e) < 4.5); if (w) out[k + 'Low'] = `${w.dataset.a || w.className} ${getComputedStyle(w).color} on ${bgOf(w).join(',')}`; }
          return out;
        });
        const low = Object.entries(con).filter(([k, v]) => !(v >= 4.5) && !(k === 'entry' && v === null));
        check(`${at} ${theme}: text contrast is at least 4.5:1 (title, tabs, rows, statuses, actions, badge)`, low.length === 0, JSON.stringify(con));
      }
      await page.evaluate(() => { delete document.documentElement.dataset.theme; });

      if (w === 390) {
        const small = await page.evaluate(() => [...document.querySelectorAll('#view-inbox button, #view-inbox a.btn, #view-inbox a.ix-title, #view-inbox summary, #view-inbox .inbox-foot a')]
          .filter(b => b.getClientRects().length && getComputedStyle(b).visibility !== 'hidden')
          // the title's link covers its row (a ::after over it): its target is the row
          .map(b => ({ b, r: (b.matches('a.ix-title') && getComputedStyle(b, '::after').position === 'absolute' ? b.closest('.ix-row') : b).getBoundingClientRect() }))
          .filter(({ r }) => r.height < 40 || r.width < 40).map(({ b, r }) => `${b.dataset.a || b.dataset.ix || b.className} ${Math.round(r.width)}x${Math.round(r.height)}`));
        check('inbox next 390: every target of the page is 40 px or more (U28)', small.length === 0, small.slice(0, 8).join(', '));
      }
      if (w === 1440) {
        // the focus ring: on a tab and on a row's action, reached with the keyboard
        await page.focus('#view-inbox [role=tab][aria-selected=true]'); await page.keyboard.press('Tab');
        const f = await page.evaluate(() => { const a = document.activeElement, s = getComputedStyle(a); return { el: a.className, in: !!a.closest('#inbox-list'), fv: a.matches(':focus-visible'), style: s.outlineStyle, w: parseFloat(s.outlineWidth) }; });
        check('inbox next 1440: Tab from the tabs reaches the first row with a visible focus ring', f.in && f.fv && f.style !== 'none' && f.w >= 2, JSON.stringify(f));
        await page.focus('#view-inbox [role=tab][data-ix=approvals]');
        const ft = await page.evaluate(() => { const a = document.activeElement, s = getComputedStyle(a); return { fv: a.matches(':focus-visible'), style: s.outlineStyle, w: parseFloat(s.outlineWidth), bs: s.boxShadow }; });
        check('inbox next 1440: a tab shows the focus ring', ft.style !== 'none' && ft.w >= 2 || /rgb/.test(ft.bs) && ft.bs !== 'none', JSON.stringify(ft));
        await page.evaluate(() => Promise.all(document.getAnimations().filter(a => a.effect?.getComputedTiming().endTime !== Infinity).map(a => a.finished.catch(() => {}))));
        await page.screenshot({ path: join(ctx.root, '.ev-d6', 'inbox-1440.png') }).catch(() => {});
      } else { await page.evaluate(() => Promise.all(document.getAnimations().filter(a => a.effect?.getComputedTiming().endTime !== Infinity).map(a => a.finished.catch(() => {})))); await page.screenshot({ path: join(ctx.root, '.ev-d6', `inbox-${w}.png`) }).catch(() => {}); }
    }

    // ---- the actions are the sources' own ----
    await open(page, base, 1440, 900);
    const n0 = await page.evaluate(() => +document.getElementById('inbox-count').textContent);
    // an approval: Reject answers it (the chat's card goes too)
    const ap = '#inbox-list .ix-row[data-kind=approval]:has-text("Call the bank about D6")';
    await page.click(`${ap} [data-a=reject]`); await idle(page);
    const ar = await page.evaluate(async () => ({ rows: [...document.querySelectorAll('#inbox-list .ix-row[data-kind=approval]')].filter(r => r.textContent.includes('D6')).length,
      chat: [...document.querySelectorAll('#approvals .approval')].filter(r => r.textContent.includes('D6')).length,
      server: (await (await fetch('api/approvals')).json()).approvals.filter(a => a.summary.includes('D6')).length, badge: +document.getElementById('inbox-count').textContent }));
    check('inbox next: Reject on an approval answers it (gone from the inbox, the chat and the server; the badge goes down)', ar.rows === 0 && ar.chat === 0 && ar.server === 0 && ar.badge === n0 - 1, JSON.stringify({ ...ar, n0 }));
    // an agent's permission: Deny answers it through the board's route
    await page.click('#inbox-list .ix-row[data-kind=agent][data-id="claude-code:d6perm"] [data-a=deny]'); await idle(page);
    const cmd = php(ctx, `echo json_encode($a->store->q("SELECT kind FROM agent_commands WHERE session = 'claude-code:d6perm'")->fetchAll(PDO::FETCH_COLUMN));`);
    check('inbox next: Deny on an agent\'s permission sends it to the session (the board\'s route)', /deny/.test(cmd), cmd);
    // a mail: Done closes it; the mail view's route
    await page.click('#inbox-list .ix-row[data-kind=mail][data-id="9602"] [data-a=done]'); await idle(page);
    const st = php(ctx, `echo $a->store->q('SELECT status FROM mail_triage WHERE uid = 9602')->fetchColumn();`);
    check('inbox next: Done on a mail marks it handled, and its row goes', st === 'done' && !await page.$('#inbox-list .ix-row[data-kind=mail][data-id="9602"]'), st);
    // → Task opens the board's card editor, filled from the mail
    await page.click('#inbox-list .ix-row[data-kind=mail][data-id="9601"] [data-a=task]');
    const card = await page.waitForSelector('#card-dialog[open]', { timeout: 4000 }).then(() => page.evaluate(() => document.querySelector('#card-dialog input[name=title], #card-dialog #cd-title, #card-dialog input')?.value || ''), () => null);
    await page.evaluate(() => document.querySelector('#card-dialog')?.close());
    check('inbox next: → Task opens the task editor with the mail\'s subject', /Lunch on Thursday for D6/.test(card || ''), String(card));
    // a notification: Mark as read
    const nid = '#inbox-list .ix-row[data-kind=notif]:has-text("D6 unread notification")';
    await page.click(`${nid} [data-a=read]`); await idle(page);
    const nr = await page.evaluate(async () => (await (await fetch('api/notifications')).json()).notifications.find(n => n.title === 'D6 unread notification')?.read_at);
    check('inbox next: Mark as read on a notification marks it read, and it leaves the list', !!nr && !await page.$(nid), String(nr));
    // a waiting agent: Answer opens its session on the board
    await page.click('#inbox-list .ix-row[data-kind=agent][data-id="claude-code:d6wait"] [data-a=open]');
    await page.waitForFunction(() => location.hash === '#pilotage' && document.querySelector('#ab-detail:not([hidden])')?.dataset.id === 'claude-code:d6wait', null, { timeout: 8000 }).catch(() => {});
    const ag = await page.evaluate(() => ({ hash: location.hash, id: document.querySelector('#ab-detail')?.dataset.id, shown: !document.querySelector('#ab-detail')?.hidden, reply: !!document.getElementById('ab-reply') }));
    check('inbox next: Answer on an agent\'s question opens its session in Pilotage, with the reply box', ag.hash === '#pilotage' && ag.id === 'claude-code:d6wait' && ag.shown && ag.reply, JSON.stringify(ag));
    await idle(page);
    // a row's title opens its source
    await page.evaluate(() => { location.hash = '#inbox'; }); await idle(page);
    await page.click('#inbox-list .ix-row[data-kind=mail] a.ix-title'); await idle(page);
    check('inbox next: a mail\'s title opens the Mail view', await page.evaluate(() => location.hash === '#mail' && !document.getElementById('view-mail').hidden));
    // nothing left: the empty state
    unseed(ctx);
    php(ctx, `$a->store->q('UPDATE mail_triage SET status = \\'done\\''); $a->notifier()->markRead(null);`);
    await page.evaluate(() => { location.hash = '#inbox'; }); await idle(page);
    await page.evaluate(async () => { await loadApprovals(); await loadInbox(); });
    const em = await page.evaluate(() => ({ empty: !!document.getElementById('inbox-empty')?.getClientRects().length, rows: document.querySelectorAll('#inbox-list .ix-row').length,
      badge: !document.getElementById('inbox-count').getClientRects().length, link: !!document.querySelector('#inbox-empty a[href="#notifications"]'), title: document.querySelector('#inbox-empty .empty-title')?.textContent }));
    check('inbox next: with nothing waiting, the socle\'s empty state with a way to the notifications, and no badge', em.empty && em.rows === 0 && em.badge && em.link && !!em.title, JSON.stringify(em));
    await page.screenshot({ path: join(ctx.root, '.ev-d6', 'inbox-empty.png') }).catch(() => {});
  } finally {
    await page.unroute(/\/api\/mail(\?.*)?$/).catch(() => {});
    try { unseed(ctx); } catch {}
  }
  await page.setViewportSize({ width: 1280, height: 860 });
  await page.goto(`${base}/?ui=old#chat`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  check('inbox: back in the old interface after the pass', await page.evaluate(() => uiMode()) === 'old');
};
