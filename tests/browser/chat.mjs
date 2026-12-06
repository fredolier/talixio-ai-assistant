// Redesign D5 (docs/design/redesign/maquettes/socle/discussion.html): the chat view in the new interface's preview (?ui=next),
// at 1440, 1024 and 390 px, light and dark. A message gets both bubbles; the composer is the socle's card (the box on top,
// its buttons below, Send at the end) and its buttons work; an approval card shows its actions, the primary one first on a
// phone; technical details (an approval's number, the model and tokens of an answer) are hidden unless html.show-tech;
// nothing is wider than the screen, the welcome included at 390 px; targets are 40 px or more on a phone; text contrast is
// at least 4.5:1; the focus shows. Without the flag the chat's computed styles are those taken before D5 (chat-old.json).
import { readFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { execFileSync } from 'node:child_process';
import { idle } from './flows.mjs';

const here = dirname(fileURLToPath(import.meta.url));
const PROPS = ['display', 'flex-direction', 'color', 'background-color', 'border-top-color', 'border-top-width', 'border-top-style', 'border-top-left-radius',
  'border-bottom-right-radius', 'font-family', 'font-size', 'font-weight', 'line-height', 'padding-top', 'padding-left', 'padding-right',
  'margin-top', 'gap', 'max-width', 'box-shadow', 'text-transform', 'opacity'];
// name → selector; the last match is sampled (the newest message)
const SAMPLE = {
  topbar: '#view-chat .topbar', spaceBtn: '#space-btn', title: '#chat-title', sub: '#chat-sub', privacy: '#privacy-badge', capture: '#capture-btn',
  search: '#chat-search-btn', thread: '#thread', composer: '#composer', row: '#composer .composer-row', input: '#input', attach: '#attach', mic: '#mic',
  dictate: '#composer .dictate-btn', send: '#send', userMsg: '#thread .msg.user', userBubble: '#thread .msg.user .bubble', aiMsg: '#thread .msg.assistant',
  aiBubble: '#thread .msg.assistant .bubble', aiMeta: '#thread .msg.assistant .meta', act: '#thread .msg.assistant .act', approvals: '#approvals',
  approval: '#approvals .approval', label: '#approvals .approval .label', what: '#approvals .approval .what', approve: '#approvals .approval [data-d=approve]',
  reject: '#approvals .approval [data-d=reject]', args: '#approvals .approval details.what-args summary',
};
const EMPTY = { empty: '#empty', emptyH: '#empty h3', emptyP: '#empty p', suggest: '#empty .suggest .btn' };

const sample = (page, sels) => page.evaluate(([sels, props]) => {
  const out = {};
  for (const [k, s] of Object.entries(sels)) { const e = [...document.querySelectorAll(s)].pop(); if (!e) { out[k] = null; continue; } const c = getComputedStyle(e); out[k] = Object.fromEntries(props.map(p => [p, c.getPropertyValue(p)])); }
  return out;
}, [sels, PROPS]);
/** The welcome block, shown alone in the thread for a moment (the thread may hold messages already), sampled or measured by fn. */
const withWelcome = async (page, fn, arg) => {
  await page.evaluate(() => { const th = document.getElementById('thread'); window.__d5kids = [...th.childNodes]; window.__d5kids.forEach(k => k.remove()); th.append(emptyState()); });
  try { return await page.evaluate(fn, arg); }
  finally { await page.evaluate(() => { document.getElementById('empty')?.remove(); document.getElementById('thread').append(...window.__d5kids); delete window.__d5kids; }); }
};

async function seedApproval(ctx) {
  const php = "$a=\\Talixio\\App::fromEnv();$a->approvals()->request('board_add',['title'=>'Call the bank about D5'],\\Talixio\\Tools::brief('board_add',['title'=>'Call the bank about D5']));";
  execFileSync('php', ['-r', "require '" + join(ctx.root, 'src/autoload.php') + "';" + php],
    { env: { ...process.env, TALIXIO_DATA_DIR: ctx.data, TALIXIO_STORE: join(ctx.data, 'store'), TALIXIO_PROVIDER: 'echo', TALIXIO_WEB_PASSWORD: 'pw' } });
}
async function sendOne(page, text) {
  const n = await page.locator('#thread .msg.assistant').count();
  await page.fill('#input', text); await page.click('#send');
  await page.waitForFunction(([n, text]) => document.querySelectorAll('#thread .msg.assistant').length > n && !document.querySelector('#send.stop')
    && [...document.querySelectorAll('#thread .msg.user .bubble')].some(b => b.textContent.includes(text)), [n, text], { timeout: 15000 });
  await idle(page);
}

/** The chat's computed styles without the flag, light and dark: a welcome, a message and its answer, a pending approval. */
export async function chatOldSample(ctx) {
  const { page, base } = ctx;
  await page.setViewportSize({ width: 1280, height: 860 });
  await page.goto(`${base}/?ui=old&d5=old#chat`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  await sendOne(page, 'D5 sample message');
  if (!await page.locator('#approvals .approval').count()) { await seedApproval(ctx); await page.reload(); await page.waitForSelector('#shell:not([hidden])'); await idle(page); }
  await page.waitForSelector('#approvals .approval', { timeout: 8000 });
  const take = async () => ({ ...await sample(page, SAMPLE), ...await withWelcome(page, ([sels, props]) => {
    const out = {};
    for (const [k, s] of Object.entries(sels)) { const e = [...document.querySelectorAll(s)].pop(); if (!e) { out[k] = null; continue; } const c = getComputedStyle(e); out[k] = Object.fromEntries(props.map(p => [p, c.getPropertyValue(p)])); }
    return out;
  }, [EMPTY, PROPS]) });
  const light = await take();
  await page.evaluate(() => { document.documentElement.dataset.theme = 'dark'; });
  const dark = await take();
  await page.evaluate(() => { delete document.documentElement.dataset.theme; });
  return { light, dark };
}

export default async (ctx) => {
  const { page, base, check } = ctx;
  // ---- without the flag: as before D5 ----
  const want = JSON.parse(readFileSync(join(here, 'chat-old.json'), 'utf8'));
  const got = await chatOldSample(ctx);
  check('chat: the page was in the old interface for the reference', await page.evaluate(() => uiMode()) === 'old');
  for (const th of ['light', 'dark']) {
    const diff = [];
    for (const [el, props] of Object.entries(want[th])) for (const [p, v] of Object.entries(props || {})) if (got[th][el]?.[p] !== v) diff.push(`${el} ${p}: ${got[th][el]?.[p]} (was ${v})`);
    for (const el of Object.keys(want[th])) if ((want[th][el] === null) !== (got[th][el] === null)) diff.push(`${el}: present ${got[th][el] !== null} (was ${want[th][el] !== null})`);
    check(`chat: without the flag the chat's computed styles are those from before D5 (${th})`, diff.length === 0, diff.slice(0, 6).join(' | '));
  }

  // ---- under the flag: 1440, 1024, 390; light and dark ----
  for (const w of [1440, 1024, 390]) {
    await page.setViewportSize({ width: w, height: w === 390 ? 844 : 900 });
    await page.goto(`${base}/?ui=next&d5=${w}#chat`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 });
    await page.waitForFunction(() => document.getElementById('i-inbox'), null, { timeout: 10000 }); await idle(page);
    check(`chat next ${w}: the page is in the new interface`, await page.evaluate(() => uiMode()) === 'next');

    // the welcome, alone in the thread: inside the window and the thread, nothing cut (the 420 px block at 390 px)
    const wel = await withWelcome(page, () => {
      const th = document.getElementById('thread'), tr = th.getBoundingClientRect(), e = document.getElementById('empty');
      const out = [...e.querySelectorAll('*')].concat(e).filter(x => x.getClientRects().length).map(x => x.getBoundingClientRect())
        .filter(r => r.left < tr.left - 1 || r.right > Math.min(tr.right, innerWidth) + 1).length;
      const sug = [...e.querySelectorAll('.suggest .btn')].map(b => b.getBoundingClientRect());
      return { out, sw: th.scrollWidth, cw: th.clientWidth, doc: document.documentElement.scrollWidth - document.documentElement.clientWidth, n: sug.length,
        small: sug.filter(r => r.height < 40).length, clipped: [...e.querySelectorAll('.suggest .btn')].filter(b => b.scrollWidth > b.clientWidth + 1).length };
    });
    check(`chat next ${w}: the welcome fits: nothing of it outside the thread or the window, no sideways scroll`, wel.n === 4 && wel.out === 0 && wel.sw <= wel.cw && wel.doc <= 0 && wel.clipped === 0, JSON.stringify(wel));
    if (w === 390) check('chat next 390: the welcome\'s suggestions are 40 px high or more', wel.small === 0, JSON.stringify(wel));

    // a message and its answer
    await sendOne(page, `D5 hello at ${w}`);
    const msg = await page.evaluate(() => {
      const u = [...document.querySelectorAll('#thread .msg.user')].pop(), a = [...document.querySelectorAll('#thread .msg.assistant')].pop();
      const ub = u.querySelector('.bubble'), ab = a.querySelector('.bubble'), th = document.getElementById('thread').getBoundingClientRect();
      const r = e => e.getBoundingClientRect(), cs = e => getComputedStyle(e);
      const probe = document.createElement('i'); probe.style.color = 'var(--sc-muted)'; document.body.append(probe); const muted = cs(probe).color; probe.remove();
      return { userVis: r(ub).height > 0, aiVis: r(ab).height > 0, userRight: Math.round(th.right - r(ub).right), aiLeft: Math.round(r(ab).left - th.left),
        userBg: cs(ub).backgroundColor, muted, aiBg: cs(ab).backgroundColor, aiBorder: cs(ab).borderTopWidth, text: ub.textContent };
    });
    check(`chat next ${w}: the message and the answer both show, the message on the right`, msg.userVis && msg.aiVis && msg.userRight < msg.aiLeft + 200 && /D5 hello/.test(msg.text), JSON.stringify(msg));
    check(`chat next ${w}: the socle's look: the message on the calm surface, the answer as text with no bubble`, msg.userBg === msg.muted && /rgba\(0, 0, 0, 0\)|transparent/.test(msg.aiBg) && msg.aiBorder === '0px', JSON.stringify(msg));

    // the composer: the box on top, its buttons below it, Send at the end; Lucide icons
    const comp = await page.evaluate(() => {
      const r = s => document.querySelector(s).getBoundingClientRect(), vis = s => { const e = document.querySelector(s); return !!e && e.getClientRects().length > 0; };
      const btns = ['#attach', '#mic', '#composer .dictate-btn', '#send'].filter(vis);
      const old = [...document.querySelectorAll('#composer button, #view-chat .topbar button')].filter(b => b.getClientRects().length && [...b.querySelectorAll('svg:not(.i)')].some(s => s.getClientRects().length)).map(b => b.id || b.className);
      const lucide = [...document.querySelectorAll('#attach, #mic, #composer .dictate-btn, #send, #capture-btn, #chat-search-btn')].filter(b => b.querySelector('svg.i use[href^="#i-"]')).length;
      return { above: btns.every(s => r('#input').bottom <= r(s).top + 1), sendLast: btns.every(s => r('#send').right >= r(s).right - 1),
        inside: r('#composer').right <= innerWidth && r('#composer').left >= 0, old, lucide, emoji: /🎙/.test(document.querySelector('#composer').textContent) };
    });
    check(`chat next ${w}: the composer is the socle's: the box on top, the buttons under it, Send last`, comp.above && comp.sendLast && comp.inside, JSON.stringify(comp));
    check(`chat next ${w}: the composer's and the bar's buttons show Lucide icons, not the old drawings`, comp.lucide === 6 && comp.old.length === 0 && !comp.emoji, JSON.stringify(comp));

    // the approval card
    if (!await page.locator('#approvals .approval').count()) { await seedApproval(ctx); await page.reload(); await page.waitForSelector('#shell:not([hidden])'); await idle(page); }
    await page.waitForSelector('#approvals .approval', { timeout: 8000 });
    await page.evaluate(() => document.querySelector('#approvals .approval').scrollIntoView({ block: 'nearest' }));
    const ap = await page.evaluate(() => {
      const c = document.querySelector('#approvals .approval'), r = e => e.getBoundingClientRect();
      const a = c.querySelector('[data-d=approve]'), j = c.querySelector('[data-d=reject]'), acts = [...c.querySelectorAll('[data-d]')];
      const st = c.querySelector('.status-waiting');
      return { primary: a.classList.contains('btn-primary'), shown: acts.every(b => r(b).height > 0), aTop: Math.round(r(a).top), jTop: Math.round(r(j).top),
        aRight: Math.round(r(a).right), maxRight: Math.round(Math.max(...acts.map(b => r(b).right))), aW: Math.round(r(a).width), boxW: Math.round(r(a.parentElement).width - parseFloat(getComputedStyle(a.parentElement).paddingLeft) - parseFloat(getComputedStyle(a.parentElement).paddingRight)),
        cardW: Math.round(r(c).width),
        status: !!st && r(st).height > 0 && !!st.querySelector('svg.i') && st.textContent.trim().length > 3, what: c.querySelector('.what').textContent };
    });
    check(`chat next ${w}: the approval card shows what is asked, a status with its icon, and Approve as the primary action`, ap.primary && ap.shown && ap.status && /Call the bank about D5/.test(ap.what), JSON.stringify(ap));
    if (w === 390) check('chat next 390: on a phone the primary action comes first, across the card', ap.aTop < ap.jTop && ap.aW >= ap.boxW - 2 && ap.boxW >= ap.cardW - 60, JSON.stringify(ap));
    else check(`chat next ${w}: on a screen the primary action is the last of the row`, ap.aTop === ap.jTop && ap.aRight === ap.maxRight, JSON.stringify(ap));

    // technical details: hidden by default, shown with html.show-tech
    const tech = async () => page.evaluate(() => {
      let pr = document.getElementById('d5-tech');
      if (!pr) { pr = renderMessage({ id: 0, role: 'assistant', channel: 'web', content: 'Probe', ts: Date.now() / 1000, meta: { in: 1200, out: 300, model: 'probe-model', cost: 0.01, cost_known: true } }); pr.id = 'd5-tech'; document.getElementById('thread').append(pr); }
      const vis = e => !!e && e.getClientRects().length > 0 && getComputedStyle(e).visibility !== 'hidden';
      return { tier: vis(pr.querySelector('.tier')), id: vis(document.querySelector('#approvals .approval .tech')), idText: document.querySelector('#approvals .approval .tech')?.textContent || '' };
    });
    const hid = await tech();
    await page.evaluate(() => document.documentElement.classList.add('show-tech'));
    const shown = await tech();
    await page.evaluate(() => { document.documentElement.classList.remove('show-tech'); document.getElementById('d5-tech').remove(); });
    check(`chat next ${w}: technical details (the request's number, the model and tokens) are hidden by default`, !hid.tier && !hid.id && /#\d+/.test(hid.idText), JSON.stringify(hid));
    check(`chat next ${w}: and shown with html.show-tech`, shown.tier && shown.id, JSON.stringify(shown));

    for (const theme of ['light', 'dark']) {
      await page.evaluate(t => { document.documentElement.dataset.theme = t; }, theme);
      // nothing wider than the window
      const wide = await page.evaluate(() => {
        const scrolls = e => { for (let x = e.parentElement; x && x.id !== 'view-chat'; x = x.parentElement) { const o = getComputedStyle(x).overflowX; if (o === 'auto' || o === 'scroll') return true; } return false; };
        const bad = [...document.querySelectorAll('#view-chat *')].filter(e => e.getClientRects().length && !scrolls(e)).filter(e => { const r = e.getBoundingClientRect(); return r.right > innerWidth + 1 || r.left < -1; })
          .map(e => e.id || e.className || e.tagName);
        const th = document.getElementById('thread');
        return { bad: bad.slice(0, 5), doc: document.documentElement.scrollWidth - document.documentElement.clientWidth, th: th.scrollWidth - th.clientWidth };
      });
      check(`chat next ${w} ${theme}: nothing overflows the window sideways`, wide.bad.length === 0 && wide.doc <= 0 && wide.th <= 0, JSON.stringify(wide));
      // contrast of the chat's text
      const con = await page.evaluate(() => {
        const cv = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
        const rgb = col => { cv.clearRect(0, 0, 1, 1); cv.fillStyle = '#000'; cv.fillStyle = col; cv.fillRect(0, 0, 1, 1); return [...cv.getImageData(0, 0, 1, 1).data]; };
        const lum = ([r, g, b]) => [r, g, b].map(v => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; }).reduce((a, v, i) => a + v * [0.2126, 0.7152, 0.0722][i], 0);
        const bgOf = e => { for (let x = e; x; x = x.parentElement) { const c = rgb(getComputedStyle(x).backgroundColor); if (c[3] === 255) return c; } return rgb(getComputedStyle(document.documentElement).backgroundColor); };
        const ratio = (e, col) => { const a = lum(rgb(col || getComputedStyle(e).color)), b = lum(bgOf(e)); return Math.round(100 * (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05)) / 100; };
        const last = s => [...document.querySelectorAll(s)].pop();
        const els = { title: '#chat-title', sub: '#chat-sub', user: '#thread .msg.user .bubble', ai: '#thread .msg.assistant .bubble', time: '#thread .msg.assistant .meta > span',
          status: '#approvals .approval .status-waiting', what: '#approvals .approval .what', approve: '#approvals .approval [data-d=approve]', reject: '#approvals .approval [data-d=reject]',
          args: '#approvals .approval details.what-args summary', input: '#input' };
        const out = Object.fromEntries(Object.entries(els).map(([k, s]) => [k, last(s) ? ratio(last(s)) : null]));
        out.placeholder = ratio(document.getElementById('input'), getComputedStyle(document.getElementById('input'), '::placeholder').color);
        return out;
      });
      const low = Object.entries(con).filter(([, v]) => !(v >= 4.5));
      check(`chat next ${w} ${theme}: text contrast is at least 4.5:1 (title, messages, time, approval, composer)`, low.length === 0, JSON.stringify(con));
    }
    await page.evaluate(() => { delete document.documentElement.dataset.theme; });

    if (w === 390) { // targets
      const small = await page.evaluate(() => [...document.querySelectorAll('#view-chat button, #view-chat summary, #view-chat a.btn')]
        .filter(b => b.getClientRects().length && getComputedStyle(b).visibility !== 'hidden' && !b.closest('#chat-search'))
        .map(b => ({ b, r: b.getBoundingClientRect() })).filter(({ r }) => r.height < 40 || r.width < 40).map(({ b, r }) => `${b.id || b.dataset.d || b.dataset.act || b.className || b.tagName} ${Math.round(r.width)}x${Math.round(r.height)}`));
      check('chat next 390: every button of the chat is 40 px or more each way (U28)', small.length === 0, small.slice(0, 8).join(', '));
    }

    if (w === 1440) {
      // the focus: Tab from the box reaches Send with a visible ring; the box's card takes the ring colour
      await page.focus('#input'); await page.keyboard.press('Tab');
      const f = await page.evaluate(() => { const a = document.activeElement, s = getComputedStyle(a); return { id: a.id, fv: a.matches(':focus-visible'), style: s.outlineStyle, w: parseFloat(s.outlineWidth) }; });
      check('chat next 1440: Send, reached with Tab, shows the focus ring', f.id === 'send' && f.fv && f.style !== 'none' && f.w >= 2, JSON.stringify(f));
      await page.focus('#input');
      const ring = await page.evaluate(() => { const p = document.createElement('i'); p.style.color = 'var(--ring)'; document.body.append(p); const c = getComputedStyle(p).color; p.remove(); return { c, b: getComputedStyle(document.getElementById('composer')).borderTopColor }; });
      check('chat next 1440: while writing, the composer\'s border takes the ring colour', ring.c === ring.b, JSON.stringify(ring));
      // the composer's and the bar's buttons work
      const [chooser] = await Promise.all([page.waitForEvent('filechooser', { timeout: 4000 }).catch(() => null), page.click('#attach')]);
      check('chat next 1440: Attach opens the file picker', !!chooser);
      await page.click('#chat-search-btn');
      check('chat next 1440: Find opens the search in the conversation', await page.isVisible('#chat-search-q'));
      await page.click('#chat-search-btn');
      await page.click('#capture-btn');
      const cap = await page.waitForSelector('#capture-dialog[open]', { timeout: 4000 }).then(() => true, () => false);
      await page.keyboard.press('Escape');
      check('chat next 1440: Quick capture opens its dialog', cap);
    }
  }
  // the buttons of the card work: Reject takes the request away
  const before = await page.locator('#approvals .approval').count();
  await page.click('#approvals .approval [data-d=reject]'); await idle(page);
  check('chat next: Reject on the card answers the request (the card goes)', await page.locator('#approvals .approval').count() === before - 1);

  await page.setViewportSize({ width: 1280, height: 860 });
  await page.goto(`${base}/?ui=old#chat`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  check('chat: back in the old interface after the pass', await page.evaluate(() => uiMode()) === 'old');
};
