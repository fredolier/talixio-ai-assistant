// Redesign D10 (docs/design/redesign/maquettes/pages/automatiser/pilotage.html): Pilotage, the director's cockpit, at
// 1440, 1024 and 390 px, light and dark. The four tabs come in the mockup's order
// (Agents, Objectives, Roles, Knowledge base, « Knowledge » on a phone); the agents' settings (Autonomy, Notify me,
// Permissions, What I know) sit in one menu behind a sliders button; a session opens beside the list (over it on a
// phone); a role's detail sits beside the specialization cards on a wide screen. In every tab and in the open session:
// nothing overflows the page sideways except a deliberate scroller, the text reads at 4.5:1, the focus shows, the targets
// are 40 px or more on a phone. The page's own actions still work: a tab switches its panel, the menu opens and closes
// (Escape gives the focus back), Autonomy opens from it, Notify me is saved, a reply reaches the session, a work site
// shows its workers, a role opens its detail.
// 1.88.0 (D15b): the old Pilotage's reference (pilotage-old.json) went with Classic.
import { execFileSync } from 'node:child_process';
import { join } from 'node:path';
import { idle } from './flows.mjs';

const TABS = ['agents', 'chantiers', 'roles', 'kb'];
const NEED = 'claude-code:d10-need';
const opened = { agents: '#ab-cols .ab-card', chantiers: '#pilot-chantiers .task.dir', roles: '#pilot-roles .prole-detail-card', kb: '#pilot-kb .pkb-grid' };
async function tab(page, k) {
  await page.click(`#view-pilotage .ptab[data-ptab=${k}]`);
  await page.waitForSelector(`.pilot-panel[data-ppanel=${k}]:not([hidden]) ${opened[k]}`, { timeout: 8000 }); await idle(page);
}
async function openNeed(page) {
  await page.click(`#ab-cols .ab-card[data-ab="${NEED}"]`);
  await page.waitForSelector('#ab-detail:not([hidden]) .ab-thread .ab-ev', { timeout: 8000 }); await idle(page);
}

/** In the page: the problems of the visible Pilotage view (its open menu and session included), for the checks below. */
function audit({ phone }) {
  const vis = e => e.getClientRects().length > 0 && getComputedStyle(e).visibility !== 'hidden';
  const root = document.querySelector('#view-pilotage');
  const all = [root, ...root.querySelectorAll('*')].filter(vis);
  const cw = document.documentElement.clientWidth;
  const scroller = e => { for (let x = e.parentElement; x && x !== document.body; x = x.parentElement) { const o = getComputedStyle(x).overflowX; if (o === 'auto' || o === 'scroll' || o === 'hidden' || o === 'clip') return x; } return null; };
  const name = e => `${e.tagName.toLowerCase()}${e.id ? '#' + e.id : ''}.${[...e.classList].join('.')}`;
  const wide = all.filter(e => { const r = e.getBoundingClientRect(); return r.width && (r.right > cw + 1 || r.left < -1) && !scroller(e); })
    .map(e => `${name(e)} ${Math.round(e.getBoundingClientRect().left)}..${Math.round(e.getBoundingClientRect().right)}`);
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
    if (e.closest('[aria-hidden=true], option, datalist, svg') || e.matches(':disabled')) continue;
    if (opac(e) < 0.05) continue;
    const bg = bgOf(e), fg = over([...rgb(getComputedStyle(e).color).slice(0, 3), rgb(getComputedStyle(e).color)[3] * opac(e)], bg);
    const a = lum(fg), b = lum(bg), r = (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
    if (r < 4.5) low.push(`${name(e)} "${e.textContent.trim().slice(0, 20)}" ${r.toFixed(2)}`);
  }
  const small = [];
  if (phone) for (const e of all.filter(e => e.matches('button, a[href], select, input:not([type=hidden]), textarea, [role=tab], [role=button], summary'))) {
    const t = e.matches('input[type=checkbox], input[type=radio]') ? (e.closest('label') || e) : e;
    const r = t.getBoundingClientRect();
    if (r.height < 39.5 || r.width < 39.5) small.push(`${name(e)} ${Math.round(r.width)}x${Math.round(r.height)}`);
  }
  return { wide, low, small, sw: document.documentElement.scrollWidth, cw };
}

const php = (ctx, code) => execFileSync('php', ['-r', "require '" + join(ctx.root, 'src/autoload.php') + "';$a=\\Talixio\\App::fromEnv();" + code],
  { env: { ...process.env, TALIXIO_DATA_DIR: ctx.data, TALIXIO_STORE: join(ctx.data, 'store'), TALIXIO_PROVIDER: 'echo', TALIXIO_WEB_PASSWORD: 'pw', TALIXIO_NOTIFY: 'none' } }).toString();

export default async ctx => {
  const { page, base, check } = ctx;
  // something in every tab: a session that waits for you (with options) and one at work, a running work site with two
  // workers, a role of our own (removed at the end, with the rest, so the flows find the board as they expect it)
  const dir = +php(ctx, "$d=$a->store->addDirective('D10 probe: compare the suppliers','compare and draft',1,0);"
    + "$w1=$a->store->addJob('researcher: compare','i','standard',1,'worker',null,0,[],'',null,'',$d,'researcher');"
    + "$w2=$a->store->addJob('writer: draft','i','fast',1,'worker',null,0,[],'',null,'',$d,'writer');"
    + "$a->store->updateJob($w1,['status'=>'done','cost_usd'=>0.4]);$a->store->updateJob($w2,['status'=>'running']);"
    + "$h=$a->agentHub();"
    + "$h->event(['session_id'=>'d10-need','hook_event_name'=>'UserPromptSubmit','cwd'=>'/work/d10-shop','prompt'=>'Tidy the invoices'],'d10box');"
    + "$h->event(['session_id'=>'d10-need','hook_event_name'=>'Stop','cwd'=>'/work/d10-shop','last_assistant_message'=>\"The invoices are tidy. What next?\\nA) Send them\\nB) Wait for Monday\"],'d10box');"
    + "$h->event(['session_id'=>'d10-work','hook_event_name'=>'UserPromptSubmit','cwd'=>'/work/d10-api','prompt'=>'Write the tests'],'d10box');"
    + "$a->skills()->save('d10-role','A role for the D10 test','Do the D10 thing.',['kind'=>'role']);"
    + "$m=$a->store->addJob('D10 mission: study the market','i','standard',1,'agent');$a->store->updateJob($m,['status'=>'running']);"
    + "echo $d;");
  const pref = await page.evaluate(() => localStorage.getItem('pilotTab'));

  try {
    for (const w of [1440, 1024, 390]) {
      const phone = w === 390;
      await page.setViewportSize({ width: w, height: phone ? 844 : 900 });
      await page.goto(`${base}/?pl=${w}#pilotage`); await page.waitForSelector('#view-pilotage:not([hidden]) .pilot-tabs', { timeout: 10000 }); await idle(page);
      const tabs = await page.evaluate(() => [...document.querySelectorAll('#view-pilotage .ptab')].filter(b => b.getClientRects().length).map(b => ({ k: b.dataset.ptab, label: b.innerText.trim(), h: b.getBoundingClientRect().height })));
      check(`pilotage next ${w}: four tabs in the mockup's order, « Objectives » (« Objectifs ») and ${phone ? '« Knowledge »' : '« Knowledge base »'}, ${phone ? 44 : 40} px high`,
        tabs.map(x => x.k).join(',') === 'agents,chantiers,roles,kb' && /^Objectives/.test(tabs[1]?.label) && (phone ? /^Knowledge$/.test(tabs[3]?.label) : /^Knowledge base$/.test(tabs[3]?.label))
        && tabs.every(x => x.h >= (phone ? 43.5 : 39.5)), JSON.stringify(tabs));
      // the tabs' row is a scroller in the page's grid: a panel taller than the window must not squeeze it (seen in the flows' mobile check)
      const short = phone ? 360 : 420;
      await page.setViewportSize({ width: w, height: short }); await tab(page, 'kb');
      const row = await page.evaluate(() => { const n = document.querySelector('#view-pilotage .pilot-tabs'), r = n.getBoundingClientRect(), b = n.querySelector('.ptab[data-ptab=roles]').getBoundingClientRect();
        const at = document.elementFromPoint(b.x + b.width / 2, b.y + b.height / 2); return { h: r.height, tab: b.height, hit: !!at?.closest('.ptab[data-ptab=roles]') }; });
      check(`pilotage next ${w}: with a panel taller than the window, the tabs' row keeps its height and a tab takes the tap`, row.h >= (phone ? 43.5 : 39.5) && row.hit, JSON.stringify(row));
      await page.setViewportSize({ width: w, height: phone ? 844 : 900 }); await tab(page, 'agents');

      for (const theme of ['light', 'dark']) {
        await page.evaluate(t => { document.documentElement.dataset.theme = t; }, theme);
        const bad = { wide: [], low: [], small: [] };
        const look = async what => { const a = await page.evaluate(audit, { phone }); if (a.sw > a.cw) a.wide.unshift(`page ${a.sw} > ${a.cw}`); for (const k of Object.keys(bad)) bad[k].push(...a[k].map(x => `${what}: ${x}`)); };
        for (const k of TABS) { await tab(page, k); await look(k); }
        await tab(page, 'agents');
        await openNeed(page); await look('session');
        await page.click('#ab-detail [data-abact=close]'); await idle(page);
        await page.click('#ab-set-btn'); await page.waitForSelector('#ab-set-menu:not([hidden])'); await idle(page); await look('settings');
        await page.keyboard.press('Escape'); await idle(page);
        const key = `pilotage next ${w} ${theme}`;
        check(`${key}: nothing overflows the page sideways, except inside a deliberate scroller`, bad.wide.length === 0, bad.wide.slice(0, 4).join(' | '));
        check(`${key}: text contrast is at least 4.5:1`, bad.low.length === 0, [...new Set(bad.low)].slice(0, 6).join(' | '));
        if (phone) check(`${key}: the targets are 40 px or more`, bad.small.length === 0, [...new Set(bad.small)].slice(0, 8).join(' | '));
        // the focus ring on the selected tab and on the settings button, reached with the keyboard
        const ring = [];
        for (const sel of ['#view-pilotage .ptab[aria-selected=true]', '#ab-set-btn']) {
          await page.focus(sel); await page.keyboard.press('Shift+Tab'); await page.keyboard.press('Tab');
          ring.push(await page.evaluate(sel => { const a = document.activeElement, s = getComputedStyle(a);
            return { sel, on: a.matches(sel), fv: a.matches(':focus-visible'), style: s.outlineStyle, width: parseFloat(s.outlineWidth), shadow: s.boxShadow }; }, sel));
        }
        check(`${key}: the focus ring shows on the tabs and on the settings button`, ring.every(r => r.on && r.fv && ((r.style !== 'none' && r.width >= 2) || /px [1-9]/.test(r.shadow))), JSON.stringify(ring));
      }
      await page.evaluate(() => { delete document.documentElement.dataset.theme; });

      // the settings menu: the four settings, Escape gives the focus back, Autonomy opens its pane and shuts the menu
      await tab(page, 'agents');
      await page.click('#ab-set-btn'); await page.waitForSelector('#ab-set-menu:not([hidden])');
      const menu = await page.evaluate(() => { const m = document.querySelector('#ab-set-menu'), r = m.getBoundingClientRect();
        return { has: ['#ab-auto-btn', '#ab-know-btn', '#ab-notify', '#ab-perms'].every(s => m.contains(document.querySelector(s))), exp: document.querySelector('#ab-set-btn').getAttribute('aria-expanded'),
          inside: r.left >= -1 && r.right <= innerWidth + 1, flat: !!document.querySelector('#ab .ab-tools > #ab-auto-btn') }; });
      await page.keyboard.press('Escape'); await idle(page);
      const back = await page.evaluate(() => ({ shut: document.querySelector('#ab-set-menu').hidden, focus: document.activeElement?.id, exp: document.querySelector('#ab-set-btn').getAttribute('aria-expanded') }));
      check(`pilotage next ${w}: the settings menu holds Autonomy, What I know, Notify me and Permissions, inside the window; Escape shuts it and gives the focus back`,
        menu.has && menu.exp === 'true' && menu.inside && !menu.flat && back.shut && back.focus === 'ab-set-btn' && back.exp === 'false', JSON.stringify({ menu, back }));
      await page.click('#ab-set-btn'); await page.click('#ab-auto-btn');
      await page.waitForSelector('#ab-auto:not([hidden]) #pl-auto .pl-lv', { timeout: 8000 }); await idle(page);
      check(`pilotage next ${w}: Autonomy opens its pane from the menu, which shuts`, await page.isHidden('#ab-set-menu') && await page.isVisible('#pl-auto'));
      await page.click('#ab-auto [data-pane-close]'); await idle(page);
      await page.click('#ab-set-btn'); await page.click('#view-pilotage .page-head h2', { force: true }).catch(() => page.mouse.click(5, 5)); await idle(page);
      check(`pilotage next ${w}: a click outside shuts the menu`, await page.isHidden('#ab-set-menu'));

      // a session: it opens beside the list (over it on a phone), and a reply reaches it
      await openNeed(page);
      const geo = await page.evaluate(() => { const c = document.querySelector('#ab-cols').getBoundingClientRect(), d = document.querySelector('#ab-detail').getBoundingClientRect();
        return { beside: d.left >= c.right - 1, cover: d.left <= 1 && d.width >= innerWidth - 2, list: document.querySelector('#ab-cols').getClientRects().length > 0 && c.width > 0 }; });
      check(`pilotage next ${w}: the session opens ${phone ? 'over the list, full width' : 'beside the list'}`, phone ? geo.cover : geo.beside && geo.list, JSON.stringify(geo));
      const words = `D10 reply at ${w}`;
      await page.fill('#ab-reply', words); await page.click('#ab-detail [data-abact=send]'); await idle(page);
      const thread = await page.evaluate(async id => (await api(`api/agents/s/${encodeURIComponent(id)}/thread`)).events.map(e => e.text).join('\n'), NEED);
      check(`pilotage next ${w}: a reply sent from the session reaches it`, thread.includes(words), thread.slice(-200));
      await page.click('#ab-detail [data-abact=close]'); await idle(page);

      // a work site shows its workers and folds them; a role opens its detail, beside the map on a wide screen
      await tab(page, 'chantiers');
      const shown = await page.isVisible('#pilot-chantiers .dir-workers .dir-w');
      await page.click('#pilot-chantiers .task.dir .dir-exp'); await idle(page);
      const folded = await page.isHidden('#pilot-chantiers .dir-workers');
      await page.click('#pilot-chantiers .task.dir .dir-exp'); await idle(page);
      check(`pilotage next ${w}: a work site shows its workers, and folds them`, shown && folded && await page.isVisible('#pilot-chantiers .dir-w'));
      // 1.165.0 (J3-1): the objectives on a repository sit above those without one; « New objective on a repository » opens the board's form
      const objs = await page.evaluate(() => ({ h: [...document.querySelectorAll('#ppanel-chantiers .pobj-h')].map(x => x.textContent.trim()),
        above: !!(document.querySelector('#pilot-goals').compareDocumentPosition(document.querySelector('#pilot-chantiers')) & Node.DOCUMENT_POSITION_FOLLOWING),
        filled: document.querySelector('#pilot-goals').children.length > 0,
        mission: [...document.querySelectorAll('#pilot-missions [data-pmission=job]')].some(x => /D10 mission: study the market/.test(x.textContent) && x.classList.contains('run')) }));
      await page.click('#pobj-new-repo'); await idle(page);
      const form = await page.isVisible('#ab-goal');
      // 1.226.0: the missions handed off from the chat show there too, under the objectives
      check(`pilotage next ${w}: the Objectives tab lists those on a repository, then those without, then the missions under way, and starts one on a repository from the board's form`,
        objs.h.join('|') === 'On a repository|With my agent team|Without a repository|Missions (1 under way)' && objs.mission && objs.above && objs.filled && form && await page.isVisible('#ppanel-agents'), JSON.stringify({ ...objs, form }));
      await page.click('#ab-goal [data-pane-close]'); await idle(page);
      // 1.261.0: a mission of the agent team lists the files it delivered, each opening in the library; a name is only text
      const files = await page.evaluate(() => {
        const kept = document.querySelector('#pilot-missions').innerHTML;
        renderPilotMissions([], { configured: true, missions: [{ id: 'm-1', objective: 'Offers', state: 'achieved', created: 1, result: '', files: [{ id: 7, name: '<b>offers</b>.md' }] }, { id: 'm-2', objective: 'None', state: 'running', created: 1, result: '', files: [] }] }, '');
        const rows = [...document.querySelectorAll('#pilot-missions [data-pmission=team]')], links = rows.map(r => [...r.querySelectorAll('a')].map(a => a.getAttribute('href') + ' ' + a.textContent));
        document.querySelector('#pilot-missions').innerHTML = kept;
        return JSON.stringify(links);
      });
      check(`pilotage next ${w}: a team mission lists its files`, files === '[["/files/7 <b>offers</b>.md"],[]]', files);
      await tab(page, 'roles');
      await page.click('#pilot-roles .pnode[data-role-select="d10-role"]'); await page.waitForSelector('#pilot-roles .prole-detail-card [data-role-archive="d10-role"]', { timeout: 6000 }); await idle(page);
      const rl = await page.evaluate(() => { const g = document.querySelector('#pilot-roles .pspec-grid').getBoundingClientRect(), d = document.querySelector('#prole-detail').getBoundingClientRect();
        const sel = document.querySelector('#pilot-roles .pnode[aria-pressed=true]'), probe = document.createElement('i'); probe.style.color = 'var(--brand-soft)'; document.body.append(probe);
        const soft = getComputedStyle(probe).color; probe.remove();
        return { beside: d.left >= g.right - 1 && d.top < g.bottom, below: d.top >= g.bottom - 1, sel: sel?.dataset.roleSelect, soft: getComputedStyle(sel).backgroundColor === soft }; });
      check(`pilotage next ${w}: a role's detail opens ${w >= 1280 ? 'beside' : 'under'} the specialization map, the role lit in the brand's soft colour`,
        (w >= 1280 ? rl.beside : rl.below) && rl.sel === 'd10-role' && rl.soft, JSON.stringify(rl));
      if (w === 1440) { // Notify me, from the menu, is saved as before
        await tab(page, 'agents');
        await page.click('#ab-set-btn'); await page.selectOption('#ab-notify', 'all'); await idle(page);
        const saved = (await page.evaluate(() => api('api/agents'))).notify;
        await page.selectOption('#ab-notify', 'permission'); await idle(page); await page.keyboard.press('Escape');
        check('pilotage next 1440: Notify me, in the menu, is saved', saved === 'all');
      }
    }
  } finally {
    // leave the board, the work sites and the roles as the flows expect them
    await page.evaluate(async id => { try { await post(`api/agents/s/${encodeURIComponent(id)}/forget`, {}); } catch {} try { await post('api/agents/s/claude-code%3Ad10-work/forget', {}); } catch {} }, NEED).catch(() => {});
    php(ctx, `$a->store->q("DELETE FROM jobs WHERE title = 'D10 mission: study the market'");$a->store->q('DELETE FROM jobs WHERE directive = ?', [${dir}]);$a->store->q('DELETE FROM directives WHERE id = ?', [${dir}]);`);
    await page.evaluate(async () => { try { await post('api/roles/d10-role/archive', { on: true }); await post('api/roles/d10-role/delete', {}); } catch {} }).catch(() => {});
    await page.evaluate(p => { if (p == null) localStorage.removeItem('pilotTab'); else localStorage.setItem('pilotTab', p); }, pref).catch(() => {});
  }
  await page.setViewportSize({ width: 1280, height: 860 });
  await page.goto(`${base}/#chat`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  check('pilotage: after the pass, the probe session, work site and role are gone', (await page.evaluate(async () => { const [a, j, r] = await Promise.all([api('api/agents'), api('api/jobs'), api('api/roles')]);
      return !a.sessions.some(s => /d10-/.test(s.id)) && !(j.directives || []).some(d => /D10 probe/.test(d.title)) && !(r.roles || []).some(x => x.name === 'd10-role'); })));
};
