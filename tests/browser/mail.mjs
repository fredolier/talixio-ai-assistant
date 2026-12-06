// Redesign D12 (docs/design/redesign/maquettes/pages/fichiers/contacts.html): the People view (#view-people) and the Mail
// view (#view-mail) in the new interface's preview (?ui=next), as a list and a detail, at 1440, 1024 and 390 px, light and
// dark: the contacts as rows (initials, name, address, company, last exchange) and the card in an inspector column (the
// whole screen on a phone), the emails in their groups with the one picked shown beside them; the page's real actions
// still work (new contact, edit, delete, search; group, done, reopen, show handled, check now, make a task); nothing
// overflows sideways, touch targets are 40 px or more on a phone, text reaches 4.5:1, the focus shows. Without the flag,
// the two views' computed styles are those measured before D12 (mail-old.json; TALIXIO_CAPTURE_MAIL=1 writes it again,
// from the old code only). The server has no mailbox here: api/mail is answered by the test (MAILS below), and its
// POSTs are recorded; the contacts are the server's own.
import { readFileSync, writeFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { idle } from './flows.mjs';

const here = dirname(fileURLToPath(import.meta.url));
const PROPS = ['display', 'color', 'background-color', 'border-top-color', 'border-top-width', 'border-top-left-radius', 'font-family', 'font-size', 'font-weight',
  'line-height', 'height', 'padding-top', 'padding-left', 'margin-top', 'gap', 'grid-template-columns', 'box-shadow', 'opacity', 'position', 'width'];
const PEOPLE = {
  view: '#view-people', head: '#view-people .page-head', title: '#view-people .page-head h2', intro: '#view-people .page-head p', add: '#people-new', search: '#people-q',
  split: '#view-people .people-split', list: '#people-list', row: '#people-list .lib-row', rowIco: '#people-list .lib-row .ico', rowName: '#people-list .lib-row .name b',
  rowMeta: '#people-list .lib-row .name span', rowDate: '#people-list .lib-row > .muted', person: '#person', personTitle: '#person h3', personInput: '#person input[name=name]',
  personLabel: '#person .person-form label', notes: '#person textarea', save: '#person [type=submit]', ask: '#person [data-a=ask]', del: '#person [data-a=delete]', close: '#person [data-a=close]',
  h4: '#person h4', li: '#person ul.plain li', chip: '#person .chip', cite: '#person a.cite',
};
const MAILV = {
  view: '#view-mail', head: '#view-mail .page-head', title: '#view-mail .page-head h2', help: '#mail-help', run: '#mail-run', allLabel: '#mail-all-label', all: '#mail-all',
  state: '#mail-state', list: '#mail-list', group: '#mail-list .mail-group', groupH: '#mail-list .mail-group h3', row: '#mail-list .mail-row', rowDone: '#mail-list .mail-row.done',
  main: '#mail-list .mail-main', sender: '#mail-list .mail-main b', pill: '#mail-list .mail-row .pill', acts: '#mail-list .mail-acts', select: '#mail-list .mail-acts select',
  draft: '#mail-list [data-a=draft]', task: '#mail-list [data-a=task]', done: '#mail-list [data-a=done]', reopen: '#mail-list [data-a=open]',
};
const sample = (page, map) => page.evaluate(([map, props]) => {
  const out = {};
  for (const [k, sel] of Object.entries(map)) {
    const e = document.querySelector(sel);
    out[k] = e ? Object.fromEntries(props.map(p => [p, getComputedStyle(e).getPropertyValue(p)])) : null;
  }
  return out;
}, [map, PROPS]);

// ---- the mail the test serves (no mailbox on the test server) ----
const T0 = Math.floor(Date.UTC(2026, 11, 4, 9, 12) / 1000);
const MAILS = () => [
  { uid: 9101, sender: 'Claire Verdier', email: 'claire.d12@example.org', subject: 'Re: quote 2026-114', snippet: 'Hello, could you send the revised quote before Friday? We would like to sign it this month.', summary: 'Wants the revised quote before Friday.', label: 'reply', status: 'open', due: '2026-12-11', by: 'model', ts: T0 },
  { uid: 9102, sender: 'Julien Ferrand', email: 'julien.d12@example.org', subject: 'Invoice for November', snippet: 'Please find attached the invoice for November.', summary: '', label: 'action', status: 'open', due: '', by: 'similar', ts: T0 - 86400 },
  { uid: 9103, sender: 'Atlas newsletter', email: 'news.d12@example.org', subject: 'This week in logistics', snippet: 'Our news of the week, with three articles on transport and an invitation to a webinar on warehouses and their stock.', summary: '', label: 'fyi', status: 'open', due: '', by: 'list', ts: T0 - 2 * 86400 },
  { uid: 9104, sender: 'Inès Nadal', email: 'ines.d12@example.org', subject: 'Photos of the showroom', snippet: 'Here are the photos.', summary: 'Sends the showroom photos.', label: 'fyi', status: 'done', due: '', by: 'you', ts: T0 - 3 * 86400 },
];
/** Serves api/mail from `box` (mailbox, enabled, emails) and records the page's POSTs, applying them to the box. */
async function mockMail(page, box) {
  box.posts = [];
  await page.route(/\/api\/mail(\/[\w/]+)?(\?.*)?$/, async route => {
    const req = route.request(), url = new URL(req.url()), path = url.pathname.replace(/^.*\/api\/mail/, '');
    if (req.method() === 'GET' && path === '') {
      const all = url.searchParams.get('all') === '1';
      return route.fulfill({ json: { enabled: box.enabled, mailbox: box.mailbox, labels: { reply: 'To answer', action: 'To do', fyi: 'To read', low: 'Low priority' }, last_run: box.last_run,
        emails: box.emails.filter(m => all || m.status !== 'done') } });
    }
    let body = {}; try { body = req.postDataJSON() || {}; } catch {}
    box.posts.push({ path, body });
    const m = path.match(/^\/(\d+)\/(label|done|open)$/), mail = m && box.emails.find(x => x.uid === +m[1]);
    if (mail && m[2] === 'label') { mail.label = body.label; mail.by = 'you'; mail.status = body.label === 'low' ? 'done' : 'open'; }
    if (mail && m[2] !== 'label') mail.status = m[2];
    return route.fulfill({ json: path === '/run' ? { sorted: 2 } : { ok: true } });
  });
}
const unmockMail = page => page.unroute(/\/api\/mail(\/[\w/]+)?(\?.*)?$/);
/** A contact's card gets a recent email, a document and a conversation (the test server has neither mail nor index). */
const PROFILE = /\/api\/contacts\/\d+$/;
async function mockProfile(page) {
  await page.route(PROFILE, async route => {
    if (route.request().method() !== 'GET') return route.continue();
    const res = await route.fetch(), j = await res.json();
    if (j.contact && /Verdier/.test(j.contact.name)) {
      j.emails = [{ uid: 9101, ts: T0, subject: 'Re: quote 2026-114', label: 'reply', status: 'open', summary: '' }, { uid: 9099, ts: T0 - 9 * 86400, subject: 'Appointment of 21 November', label: 'fyi', status: 'done', summary: '' }];
      j.documents = [{ id: 999999, name: 'Quote Verdier v1.pdf', page: 1, folder: '/Clients' }];
      j.conversations = [{ ts: T0 - 86400, label: 'General', text: 'We talked about the quote for Maison Verdier and a discount of 8 %.' }];
    }
    return route.fulfill({ response: res, json: j });
  });
}

const CONTACTS = [['Claire Verdier D12', 'claire.d12@example.org', 'Maison Verdier', '04 78 52 19 30', 'Manager of Maison Verdier. Prefers the phone in the morning.'],
  ['Julien Ferrand D12', 'julien.d12@example.org', 'Atelier Ferrand', '', ''], ['Paul Mercier D12', '', '', '06 72 18 44 90', '']];
async function seed(page) {
  return page.evaluate(async list => {
    const h = { 'X-Talixio': '1', 'content-type': 'application/json' }, ids = [];
    for (const [name, email, org, phone, notes] of list) ids.push((await (await fetch('api/contacts', { method: 'POST', headers: h, body: JSON.stringify({ name, email, org, phone, notes }) })).json()).contact.id);
    return ids;
  }, CONTACTS);
}
const contacts = page => page.evaluate(async () => (await (await fetch('api/contacts?q=D12')).json()).contacts);

const open = async (page, base, ui, w, h, theme, view) => {
  await page.setViewportSize({ width: w, height: h });
  await page.goto(`${base}/?ui=${ui}&w=${w}&t=${theme || ""}#${view}`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); // a new URL each time: a real load, not a jump within the same page
  await page.evaluate(t => { if (t) document.documentElement.dataset.theme = t; else delete document.documentElement.dataset.theme; }, theme);
  await page.waitForSelector(`#view-${view}:not([hidden])`, { timeout: 10000 }); await idle(page);
};
const searchPeople = async (page, q) => {
  await page.fill('#people-q', q); await page.waitForTimeout(400); await idle(page);
};

/** The old interface's two views, light and dark (what mail-old.json holds). */
async function oldSample(page, base, box) {
  const out = {};
  for (const theme of ['light', 'dark']) {
    await open(page, base, 'old', 1280, 860, theme, 'people');
    await searchPeople(page, 'D12');
    await page.click('#people-list .lib-row:has(b:text-is("Claire Verdier D12"))'); await idle(page);
    await page.waitForSelector('#person:not([hidden]) h4', { timeout: 5000 });
    const people = await sample(page, PEOPLE);
    await searchPeople(page, '');
    Object.assign(box, { mailbox: true, enabled: true, last_run: true, emails: MAILS() });
    await open(page, base, 'old', 1280, 860, theme, 'mail');
    await page.check('#mail-all'); await idle(page);
    const mail = await sample(page, MAILV);
    await page.uncheck('#mail-all'); await idle(page);
    box.mailbox = false; await page.evaluate(() => loadMail()); await idle(page);
    const empty = await sample(page, { placeholder: '#mail-list .placeholder' });
    out[theme] = { ...Object.fromEntries(Object.entries(people).map(([k, v]) => ['people.' + k, v])), ...Object.fromEntries(Object.entries(mail).map(([k, v]) => ['mail.' + k, v])), 'mail.placeholder': empty.placeholder };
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
// in the page: the visible things one can press or type in, under a root, smaller than 40 px either way. A checkbox or a
// switch inside its label is pressed through the whole label, so the label is what is measured.
const smallTargets = (root) => {
  const r = document.querySelector(root); if (!r) return ['no ' + root];
  const hit = e => e.matches('input[type=checkbox], input[type=radio]') && e.parentElement?.tagName === 'LABEL' ? e.parentElement : e;
  return [...r.querySelectorAll('button, a[href], input:not([type=hidden]), select, textarea, summary, [role=button], [role=tab]')]
    .filter(e => e.getClientRects().length && getComputedStyle(e).visibility !== 'hidden' && !e.closest('[hidden]'))
    .filter(e => { const b = hit(e).getBoundingClientRect(); return b.width > 0 && (b.height < 40 || b.width < 40) && b.bottom > 0 && b.top < innerHeight; })
    .map(e => `${e.id || e.className || e.tagName} ${Math.round(hit(e).getBoundingClientRect().width)}x${Math.round(hit(e).getBoundingClientRect().height)}`);
};
// in the page: something wider than the window, or a row's text pushed out of its row
const overflow = (view) => {
  const cw = document.documentElement.clientWidth, out = [];
  if (document.documentElement.scrollWidth > cw) out.push(`page ${document.documentElement.scrollWidth} > ${cw}`);
  const v = view === 'people' ? ['#view-people', '#people-list', '#view-people .page-head', '#person:not([hidden])'] : ['#view-mail', '#mail-list', '#view-mail .page-head', '#mail-detail:not([hidden])'];
  for (const sel of v) {
    const e = document.querySelector(sel); if (!e || !e.getClientRects().length) continue;
    const b = e.getBoundingClientRect();
    if (b.right > cw + 1 || b.left < -1) out.push(`${sel} at ${Math.round(b.left)}-${Math.round(b.right)}`);
    if (e.scrollWidth > e.clientWidth + 1 && getComputedStyle(e).overflowX !== 'visible') out.push(`${sel} scrolls ${e.scrollWidth} > ${e.clientWidth}`);
  }
  for (const row of document.querySelectorAll(view === 'people' ? '#people-list .lib-row' : '#mail-list .mail-row')) {
    if (!row.getClientRects().length) continue;
    const rb = row.getBoundingClientRect();
    for (const c of row.querySelectorAll('*')) {
      if (!c.getClientRects().length || getComputedStyle(c).display === 'none') continue;
      const b = c.getBoundingClientRect();
      if (b.right > rb.right + 1) out.push(`${(c.className || c.tagName).toString().slice(0, 20)} ends at ${Math.round(b.right)} > ${Math.round(rb.right)}`);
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
// in the page: the box of an element, and the token's value in px
const boxOf = sel => { const e = document.querySelector(sel); if (!e || !e.getClientRects().length) return null; const b = e.getBoundingClientRect(); return { l: Math.round(b.left), r: Math.round(b.right), t: Math.round(b.top), b: Math.round(b.bottom), w: Math.round(b.width), h: Math.round(b.height), vw: document.documentElement.clientWidth, vh: innerHeight }; };
const tokenPx = v => { const p = document.createElement('div'); p.style.cssText = `position:absolute;width:var(${v})`; document.body.append(p); const x = p.getBoundingClientRect().width; p.remove(); return Math.round(x); };

export default async ({ page, base, check }) => {
  await page.setViewportSize({ width: 1280, height: 860 });
  await page.goto(`${base}/?ui=old#chat`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  const seeded = await seed(page);
  const box = { mailbox: true, enabled: true, last_run: true, emails: MAILS() };
  await mockMail(page, box); await mockProfile(page);
  try {
    // ---- without the flag: the two views as before D12 ----
    const fixture = join(here, 'mail-old.json');
    const got = await oldSample(page, base, box);
    if (process.env.TALIXIO_CAPTURE_MAIL === '1') { writeFileSync(fixture, JSON.stringify(got, null, 1) + '\n'); console.log('mail: captured mail-old.json'); }
    const want = JSON.parse(readFileSync(fixture, 'utf8'));
    for (const theme of ['light', 'dark']) {
      const diff = [];
      for (const k of Object.keys(want[theme])) for (const p of Object.keys(want[theme][k] || {})) if ((got[theme][k] || {})[p] !== want[theme][k][p]) diff.push(`${k} ${p}: ${(got[theme][k] || {})[p]} (was ${want[theme][k][p]})`);
      const nulls = Object.entries(want[theme]).filter(([, v]) => v === null).map(([k]) => k);
      check(`mail: without the flag People and Mail look as before D12 (${theme})`, diff.length === 0 && Object.keys(want[theme]).length > 40 && nulls.length === 0, diff.slice(0, 6).join(' | ') || nulls.join(','));
    }

    // ---- under the flag ----
    for (const [w, h] of [[1440, 900], [1024, 800], [390, 844]]) {
      for (const theme of ['light', 'dark']) {
        const at = `people next ${w} ${theme}`, phone = w <= 760;
        await open(page, base, 'next', w, h, theme, 'people');
        await searchPeople(page, 'D12');
        const shape = await page.evaluate(() => {
          const vis = e => !!e && e.getClientRects().length > 0 && getComputedStyle(e).visibility !== 'hidden' && getComputedStyle(e).display !== 'none';
          const rows = [...document.querySelectorAll('#people-list .lib-row')].filter(vis), head = document.querySelector('#view-people .page-head');
          const add = document.querySelector('#people-new');
          return { ui: uiMode(), names: rows.map(r => r.querySelector('.name b')?.textContent), ini: rows.map(r => r.querySelector('.avatar')?.textContent),
            org: rows.map(r => vis(r.querySelector('.c-org')) ? r.querySelector('.c-org').textContent : null),
            bar: Math.round(head.getBoundingClientRect().height), topbar: parseFloat(getComputedStyle(document.documentElement).getPropertyValue(innerWidth <= 760 ? '--h-topbar-mobile' : '--h-topbar')),
            add: add.classList.contains('btn-primary') && !!add.querySelector('svg.i use[href="#i-user-plus"]'), count: document.querySelector('#people-count')?.textContent || '',
            intro: vis(document.querySelector('#view-people .people-tools p')), cols: vis(document.querySelector('#view-people .people-cols')) };
        });
        const want = CONTACTS.map(c => c[0]);
        check(`${at}: the list shows the contacts as rows with their initials`, shape.ui === 'next' && want.every(n => shape.names.includes(n))
          && shape.ini[shape.names.indexOf('Claire Verdier D12')] === 'CV' && shape.ini[shape.names.indexOf('Paul Mercier D12')] === 'PM', JSON.stringify(shape));
        check(`${at}: the head is one bar of the socle's top bar height, New contact its primary action with its icon, the count beside the title`,
          shape.bar === shape.topbar && shape.add && /^3\b/.test(shape.count), JSON.stringify(shape));
        if (phone) check(`${at}: on a phone, no column heads, no company column, no intro`, !shape.cols && shape.org.every(o => o === null) && !shape.intro, JSON.stringify(shape));
        else check(`${at}: the company is a column of its own, under its head`, shape.cols && shape.org.includes('Maison Verdier'), JSON.stringify(shape));
        // the card: opened from the list (from 1280 px the first contact opens by itself)
        if (w >= 1280) {
          await page.waitForSelector('#person:not([hidden]) .person-id', { timeout: 5000 });
          check(`${at}: from 1280 px the first contact's card is open beside the list`, (await page.evaluate(() => document.querySelector('#people-list .lib-row[aria-current=true]')?.dataset.id)) === String(await page.evaluate(() => document.querySelector('#people-list .lib-row')?.dataset.id)));
        }
        await page.click('#people-list .lib-row:has(b:text-is("Claire Verdier D12"))'); await idle(page);
        await page.waitForSelector('#person:not([hidden]) .person-id h3:text-is("Claire Verdier D12")', { timeout: 5000 });
        const card = await page.evaluate(() => {
          const p = document.querySelector('#person'), vis = e => !!e && e.getClientRects().length > 0 && getComputedStyle(e).display !== 'none';
          return { cur: document.querySelector('#people-list .lib-row[aria-current=true] .name b')?.textContent,
            primary: p.querySelector('.person-acts .btn-primary[data-a=ask]') !== null, edit: !!p.querySelector('[data-a=edit]'), form: vis(p.querySelector('form')),
            kv: [...p.querySelectorAll('.kv')].map(k => k.querySelector('.k').textContent + '=' + k.querySelector('.v').textContent),
            know: p.querySelector('.person-know')?.textContent || '', mails: p.querySelectorAll('.person-mails .row-link').length, docs: p.querySelectorAll('a.cite.row-link[data-file]').length,
            talks: p.querySelectorAll('.person-talks .row-link').length, back: vis(p.querySelector('[data-a=back]')), close: vis(p.querySelector('[data-a=close]')), sub: p.querySelector('.person-id p')?.textContent };
        });
        card.box = await page.evaluate(boxOf, '#person'); card.insp = await page.evaluate(tokenPx, '--inspector-w');
        check(`${at}: the card shows who it is, Ask first, Edit, the details, what you know and the recent emails, documents and conversations`,
          card.cur === 'Claire Verdier D12' && card.primary && card.edit && !card.form && card.kv.length === 3 && /Maison Verdier/.test(card.sub) && /Prefers the phone/.test(card.know)
          && card.mails === 2 && card.docs === 1 && card.talks === 1, JSON.stringify(card));
        if (phone) check(`${at}: on a phone the card takes the whole screen, with a back button`, card.box && card.box.l === 0 && card.box.t === 0 && card.box.r === card.box.vw && card.box.b === card.box.vh && card.back && !card.close, JSON.stringify(card.box));
        else check(`${at}: the card is an inspector column of --inspector-w on the right, with a close button`, card.box && card.box.w === card.insp && card.box.r === card.box.vw && card.close && !card.back, JSON.stringify(card));
        const wide = await page.evaluate(overflow, 'people');
        check(`${at}: nothing overflows sideways (page, list, bar, card, row ends)`, wide.length === 0, wide.slice(0, 5).join(' | '));
        const con = await page.evaluate(contrastOf, { name: '#people-list .lib-row .name b', meta: '#people-list .lib-row .name span', ...(phone ? {} : { org: '#people-list .lib-row .c-org', head: '#view-people .people-cols span' }),
          title: '#person .person-id h3', sub: '#person .person-id p', key: '#person .kv .k', value: '#person .kv .v', sec: '#person .insp-sec-head h3', ask: '#person [data-a=ask]', mail: '#person .person-mails .row-link small', count: '#people-count' });
        check(`${at}: text reaches 4.5:1 (list, card, buttons)`, Object.values(con).every(v => v >= 4.5), JSON.stringify(con));
        if (phone) {
          const small = await page.evaluate(smallTargets, '#person');
          check(`${at}: every target of the card is 40 px or more (U28)`, small.length === 0, small.slice(0, 8).join(' | '));
          await page.click('#person [data-a=back]'); await idle(page);
          check(`${at}: back closes the card`, await page.isHidden('#person'));
          const small2 = await page.evaluate(smallTargets, '#view-people');
          check(`${at}: every target of the list and its bar is 40 px or more (U28)`, small2.length === 0, small2.slice(0, 8).join(' | '));
          const rowsH = await page.evaluate(() => [...document.querySelectorAll('#people-list .lib-row')].map(r => Math.round(r.getBoundingClientRect().height)));
          check(`${at}: on a phone a contact is a two-line row of 56 px or more`, rowsH.length > 0 && rowsH.every(x => x >= 56), rowsH.join(','));
        }
        // the focus: a row, then New contact
        await page.evaluate(() => document.activeElement?.blur());
        await page.focus('#people-q'); await page.keyboard.press('Tab');
        const rowRing = await page.evaluate(ringOf);
        await page.evaluate(() => document.querySelector('#people-new').focus()); await page.keyboard.press('Shift+Tab'); await page.keyboard.press('Tab');
        const btnRing = await page.evaluate(ringOf);
        check(`${at}: the focus shows on a row and on New contact`, !!rowRing && /lib-row/.test(rowRing.el) && rowRing.fv && (rowRing.outline || rowRing.shadow) && !!btnRing && btnRing.el === 'people-new' && btnRing.outline, JSON.stringify({ rowRing, btnRing }));

        if (w === 1440 && theme === 'light') { // the page's real actions: edit, new, delete, search, the empty states
          await page.click('#people-list .lib-row:has(b:text-is("Julien Ferrand D12"))'); await idle(page);
          await page.waitForSelector('#person:not([hidden]) .person-id h3:text-is("Julien Ferrand D12")');
          await page.click('#person [data-a=edit]');
          check(`${at}: Edit shows the form in the card`, await page.isVisible('#person form input[name=org]') && await page.isHidden('#person .person-id'));
          await page.click('#person [data-a=cancel]');
          check(`${at}: Cancel goes back to the card`, await page.isHidden('#person form') && await page.isVisible('#person .person-id'));
          await page.click('#person [data-a=edit]');
          await page.fill('#person input[name=org]', 'Atelier Ferrand & fils'); await page.click('#person [type=submit]'); await idle(page);
          await page.waitForSelector('#person .person-id p:has-text("Atelier Ferrand & fils")', { timeout: 5000 });
          const j = (await contacts(page)).find(c => c.name === 'Julien Ferrand D12');
          check(`${at}: an edit is saved and the card shows it`, j?.org === 'Atelier Ferrand & fils', JSON.stringify(j));
          await page.click('#people-new');
          check(`${at}: New contact opens an empty form in the card`, await page.isVisible('#person form input[name=name]') && (await page.inputValue('#person input[name=name]')) === '' && await page.isHidden('#person [data-a=delete]'));
          await page.fill('#person input[name=name]', 'Romain Chassagne D12'); await page.fill('#person input[name=email]', 'romain.d12@example.org'); await page.click('#person [type=submit]'); await idle(page);
          await page.waitForSelector('#people-list .lib-row:has(b:text-is("Romain Chassagne D12"))', { timeout: 5000 });
          check(`${at}: the new contact is saved, listed and its card opens`, (await contacts(page)).some(c => c.name === 'Romain Chassagne D12') && await page.isVisible('#person .person-id h3:text-is("Romain Chassagne D12")'));
          await page.click('#person [data-a=edit]'); await page.click('#person [data-a=delete]');
          check(`${at}: Delete asks to confirm first`, (await page.textContent('#person [data-a=delete]')).trim() !== '' && (await contacts(page)).some(c => c.name === 'Romain Chassagne D12'));
          await page.click('#person [data-a=delete]'); await idle(page);
          check(`${at}: then deletes the contact and closes the card`, !(await contacts(page)).some(c => c.name === 'Romain Chassagne D12') && await page.isHidden('#person'));
          await searchPeople(page, 'Mercier D12');
          check(`${at}: the search filters the list`, (await page.$$eval('#people-list .lib-row .name b', e => e.map(x => x.textContent))).join() === 'Paul Mercier D12');
          await searchPeople(page, 'zzz-nobody-d12');
          const empty = await page.evaluate(() => ({ e: !!document.querySelector('#people-list .empty .empty-title'), add: !!document.querySelector('#people-list .empty [data-a=new]') }));
          check(`${at}: no match is said in the socle's empty state`, empty.e, JSON.stringify(empty));
          await searchPeople(page, 'D12');
        }
      }
    }

    // ---- Mail ----
    for (const [w, h] of [[1440, 900], [1024, 800], [390, 844]]) {
      for (const theme of ['light', 'dark']) {
        const at = `mail next ${w} ${theme}`, phone = w <= 760;
        Object.assign(box, { mailbox: true, enabled: true, last_run: true, emails: MAILS() });
        await open(page, base, 'next', w, h, theme, 'mail');
        await page.waitForSelector('#mail-list .mail-row', { timeout: 5000 });
        const shape = await page.evaluate(() => {
          const head = document.querySelector('#view-mail .page-head');
          return { ui: uiMode(), groups: [...document.querySelectorAll('#mail-list .mail-group')].map(g => g.querySelector('h3').textContent.replace(/\s+/g, ' ').trim()),
            rows: [...document.querySelectorAll('#mail-list .mail-row')].map(r => r.dataset.uid), ini: document.querySelector('#mail-list .mail-row .avatar')?.textContent,
            buttons: document.querySelectorAll('#mail-list .mail-row button, #mail-list .mail-row select').length, tag: document.querySelector('#mail-list .mail-row')?.tagName,
            due: !!document.querySelector('#mail-list .mail-row[data-uid="9101"] .badge-danger'),
            bar: Math.round(head.getBoundingClientRect().height), topbar: parseFloat(getComputedStyle(document.documentElement).getPropertyValue(innerWidth <= 760 ? '--h-topbar-mobile' : '--h-topbar')),
            run: !!document.querySelector('#mail-run svg.i'), sw: document.querySelector('#mail-all').getAttribute('role'), inHead: head.contains(document.querySelector('#mail-run')), count: document.querySelector('#mail-count')?.textContent || '' };
        });
        check(`${at}: the emails are listed in their groups, each a row (initials, sender, subject) that opens it`, shape.ui === 'next' && shape.groups.length === 3 && /^To answer 1$/.test(shape.groups[0])
          && shape.rows.join() === '9101,9102,9103' && shape.ini === 'CV' && shape.buttons === 0 && shape.tag === 'BUTTON' && shape.due, JSON.stringify(shape));
        check(`${at}: the head is one bar of the top bar height, with Check now (its icon), show handled as a switch, and the count`, shape.bar === shape.topbar && shape.run && shape.sw === 'switch' && shape.inHead && /^3\b/.test(shape.count), JSON.stringify(shape));
        if (w >= 1280) {
          await page.waitForSelector('#mail-detail:not([hidden])', { timeout: 5000 });
          check(`${at}: from 1280 px the first email is open beside the list`, (await page.getAttribute('#mail-list .mail-row[aria-current=true]', 'data-uid')) === '9101');
        }
        await page.click('#mail-list .mail-row[data-uid="9102"]'); await idle(page);
        await page.waitForSelector('#mail-detail:not([hidden]) .mail-subject', { timeout: 5000 });
        const det = await page.evaluate(() => {
          const d = document.querySelector('#mail-detail'), vis = e => !!e && e.getClientRects().length > 0 && getComputedStyle(e).display !== 'none';
          return { cur: document.querySelector('#mail-list .mail-row[aria-current=true]')?.dataset.uid,
            subject: d.querySelector('.mail-subject')?.textContent, from: d.querySelector('.mail-from')?.textContent || '', select: d.querySelector('select[aria-label]')?.value,
            acts: [...d.querySelectorAll('[data-a]')].filter(vis).map(b => b.dataset.a), primary: d.querySelector('.btn-primary')?.dataset.a,
            back: vis(d.querySelector('[data-a=back]')), close: vis(d.querySelector('[data-a=close]')) };
        });
        det.box = await page.evaluate(boxOf, '#mail-detail'); det.insp = await page.evaluate(tokenPx, '--inspector-w');
        check(`${at}: the email's detail: subject, sender, its group, To task and Done (primary)`, det.cur === '9102' && det.subject === 'Invoice for November' && /Julien Ferrand/.test(det.from)
          && det.select === 'action' && det.acts.includes('task') && det.acts.includes('done') && det.primary === 'done', JSON.stringify(det));
        if (phone) check(`${at}: on a phone the detail takes the whole screen, with a back button`, det.box && det.box.l === 0 && det.box.t === 0 && det.box.r === det.box.vw && det.box.b === det.box.vh && det.back && !det.close, JSON.stringify(det.box));
        else check(`${at}: the detail is an inspector column of --inspector-w on the right, with a close button`, det.box && det.box.w === det.insp && det.box.r === det.box.vw && det.close && !det.back, JSON.stringify(det));
        const wide = await page.evaluate(overflow, 'mail');
        check(`${at}: nothing overflows sideways (page, list, bar, detail, row ends)`, wide.length === 0, wide.slice(0, 5).join(' | '));
        const con = await page.evaluate(contrastOf, { sender: '#mail-list .mail-row .mail-who b', time: '#mail-list .mail-row time', subject: '#mail-list .mail-row .mail-subj', sum: '#mail-list .mail-row .mail-sum',
          group: '#mail-list .mail-group h3', due: '#mail-list .mail-row .badge-danger', dsubj: '#mail-detail .mail-subject', dfrom: '#mail-detail .mail-from small', dtext: '#mail-detail .mail-text', state: '#mail-count', ...(phone ? {} : { help: '#mail-help' }) });
        check(`${at}: text reaches 4.5:1 (list, groups, badge, detail)`, Object.values(con).every(v => v >= 4.5), JSON.stringify(con));
        if (phone) {
          const small = await page.evaluate(smallTargets, '#mail-detail');
          check(`${at}: every target of the detail is 40 px or more (U28)`, small.length === 0, small.slice(0, 8).join(' | '));
          await page.click('#mail-detail [data-a=back]'); await idle(page);
          check(`${at}: back closes the detail`, await page.isHidden('#mail-detail'));
          const small2 = await page.evaluate(smallTargets, '#view-mail');
          check(`${at}: every target of the list and its bar is 40 px or more (U28)`, small2.length === 0, small2.slice(0, 8).join(' | '));
        }
        await page.evaluate(() => document.activeElement?.blur());
        await page.focus('#mail-list .mail-row'); await page.keyboard.press('Shift+Tab'); await page.keyboard.press('Tab');
        const rowRing = await page.evaluate(ringOf);
        await page.evaluate(() => document.querySelector('#mail-run').focus()); await page.keyboard.press('Shift+Tab'); await page.keyboard.press('Tab');
        const btnRing = await page.evaluate(ringOf);
        check(`${at}: the focus shows on a row and on Check now`, !!rowRing && /mail-row/.test(rowRing.el) && rowRing.fv && (rowRing.outline || rowRing.shadow) && !!btnRing && btnRing.el === 'mail-run' && btnRing.outline, JSON.stringify({ rowRing, btnRing }));

        if (w === 1440 && theme === 'light') { // the real actions, from the detail
          await page.selectOption('#mail-detail select', 'reply'); await idle(page);
          await page.waitForSelector('#mail-list .mail-group:first-child .mail-row[data-uid="9102"]', { timeout: 5000 });
          check(`${at}: moving an email to another group is sent and the list follows, the email still open`, box.posts.some(p => p.path === '/9102/label' && p.body.label === 'reply')
            && (await page.getAttribute('#mail-list .mail-row[aria-current=true]', 'data-uid')) === '9102' && await page.isVisible('#mail-detail [data-a=draft]'));
          await page.click('#mail-detail [data-a=done]'); await idle(page);
          await page.waitForFunction(() => !document.querySelector('#mail-list .mail-row[data-uid="9102"]'), null, { timeout: 5000 });
          check(`${at}: Done is sent and the email leaves the list`, box.posts.some(p => p.path === '/9102/done'));
          await page.click('#mail-all'); await idle(page);
          await page.waitForSelector('#mail-list .mail-row.done[data-uid="9104"]', { timeout: 5000 });
          check(`${at}: show handled lists the handled ones, marked`, await page.isVisible('#mail-list .mail-row[data-uid="9104"] .badge-neutral'));
          await page.click('#mail-list .mail-row[data-uid="9104"]'); await page.click('#mail-detail [data-a=open]'); await idle(page);
          check(`${at}: Reopen is sent`, box.posts.some(p => p.path === '/9104/open'));
          await page.click('#mail-all'); await idle(page);
          await page.click('#mail-list .mail-row[data-uid="9103"]'); await page.click('#mail-detail [data-a=task]');
          await page.waitForSelector('#card-dialog[open]', { timeout: 5000 });
          check(`${at}: To task opens the task editor with the subject`, (await page.inputValue('#card-dialog .cd-title').catch(async () => page.textContent('#card-dialog .cd-title'))).includes('This week in logistics'));
          await page.keyboard.press('Escape'); await idle(page);
          await page.click('#mail-run'); await idle(page);
          check(`${at}: Check now is sent and says what came in`, box.posts.some(p => p.path === '/run') && /2/.test(await page.textContent('#mail-state')));
          // the empty states, in the socle's form
          for (const [k, set, btn] of [['no mailbox', { mailbox: false }, 'a[href="#settings/accounts"]'], ['sorting off', { mailbox: true, enabled: false }, 'a[href="#settings/accounts"]'], ['nothing waiting', { enabled: true, emails: [] }, '[data-a=run]']]) {
            Object.assign(box, set); await page.evaluate(() => loadMail()); await idle(page);
            const e = await page.evaluate(b => ({ title: document.querySelector('#mail-list .empty .empty-title')?.textContent, btn: !!document.querySelector('#mail-list .empty ' + b), detail: document.querySelector('#mail-detail').hidden }), btn);
            check(`${at}: ${k}: the socle's empty state with its action, no detail`, !!e.title && e.btn && e.detail, JSON.stringify(e));
          }
        }
      }
    }
  } finally {
    await unmockMail(page); await page.unroute(PROFILE);
    // clean up: the contacts go, the old interface comes back
    await page.evaluate(async ids => { for (const c of (await (await fetch('api/contacts?q=D12')).json()).contacts) await fetch(`api/contacts/${c.id}/delete`, { method: 'POST', headers: { 'X-Talixio': '1' } }); }, seeded);
    await page.setViewportSize({ width: 1280, height: 860 });
    await page.goto(`${base}/?ui=old#chat`); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(page);
  }
  check('mail: back in the old interface after the pass', await page.evaluate(() => uiMode()) === 'old');
};
