// 1.311.0: mockups and a text an agent asks to look at, in its form: full screen, larger, « it suits me » or what to change.
import { idle, track } from './flows.mjs';

const mockup = `<svg xmlns="http://www.w3.org/2000/svg" width="600" height="1800"><rect width="600" height="1800" fill="#eef4f2"/><rect width="600" height="120" fill="#0f766e"/><text x="30" y="78" font-size="44" fill="#fff" font-family="sans-serif">Mes cartes</text>${[0, 1, 2, 3, 4, 5, 6].map(i => `<rect x="30" y="${160 + i * 220}" width="540" height="190" rx="24" fill="#fff"/>`).join('')}</svg>`;

export default async ({ browser, base, check }) => {
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 412, height: 891 } });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = []; p.on('pageerror', e => errors.push(e.message));
  const json = body => ({ contentType: 'application/json', body: JSON.stringify(body) });
  const shot = async name => { if (process.env.SHOTS) await p.screenshot({ path: `${process.env.SHOTS}/${name}.png` }); };
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await idle(p);
    const now = Math.floor(Date.now() / 1000), sent = []; let gone = false, turn = 5, version = '';
    const form = [{ ask: 'Ces écrans vous conviennent ?', many: false, options: {}, recommended: [], shows: [{ file: 91, name: 'accueil', look: 'image', text: '' }, { file: 92, name: 'fiche', look: 'image', text: '' },
      { file: 93, name: 'mail de bienvenue', look: 'text', text: '# Bonjour\n\nMerci <img src=x onerror=alert(1)>' }, { file: 94, name: 'dossier', look: 'open', text: '' }] }];
    const s = () => ({ id: 'fleet:s1', seq: turn, agent: 'fleet', machine: 'server', cwd: '/fleet/cartes', project: 'cartes', state: 'waiting', column: 'need', asks: true, question: '', last_message: 'x', started: now, updated: now,
      pending: 0, doing: '', stopping: false, job: 0, safety: '', rules: [], listening: true, plain: { ask: form[0].ask, options: {}, recommended: null, step: 1, of: 1, own: false, form } });
    await p.route('**/api/agents', async r => { const q = await r.fetch(), d = await q.json(); return r.fulfill({ response: q, json: { ...d, sessions: gone ? [] : [s()] } }); });
    await p.route(/api\/files\/9\d\//, r => r.fulfill({ contentType: 'image/svg+xml', body: version ? '<svg xmlns="http://www.w3.org/2000/svg" width="600" height="1800"><rect width="600" height="1800" fill="red"/></svg>' : mockup }));
    await p.route('**/api/agents/s/*/form', r => { sent.push(r.request().postDataJSON()); gone = true; return r.fulfill(json({ listening: true })); });
    await p.evaluate(() => { location.hash = '#inbox'; }); const f = '#inbox-list .ask-form'; await p.waitForSelector(f + ' .ask-pic img');
    const seen = await p.evaluate(r => { const e = document.querySelector(r), v = document.querySelector('#view-inbox'); return { ones: e.querySelectorAll('.ask-one').length, on: e.querySelectorAll('input:checked').length, img: !!e.querySelector('.ask-text img'), h: e.querySelector('.ask-text h3')?.textContent,
      open: e.querySelector('a.btn')?.getAttribute('href'), off: e.querySelector('[type=submit]').disabled, over: v.scrollWidth - v.clientWidth, low: [...e.querySelectorAll('label,button')].filter(x => x.checkVisibility() && x.getBoundingClientRect().height < 44).length }; }, f);
    check('look 1.311: each thing with its own answer, none given beforehand, a text in place, the rest opened in the assistant', seen.ones === 4 && seen.on === 0 && !seen.img && seen.h === 'Bonjour' && seen.open === '#file/94' && seen.off && seen.over <= 1 && seen.low === 0, JSON.stringify(seen));
    await shot('look-form');
    // the same name sent again (« To change », then a second version): the same number of file, another picture, in a page left open
    const color = () => p.evaluate(async r => { const i = document.querySelector(r + ' .ask-pic img'); await i.decode(); const c = document.createElement('canvas'); c.width = c.height = 1; const x = c.getContext('2d'); x.drawImage(i, 0, 0, 1, 1); return [...x.getImageData(0, 0, 1, 1).data.slice(0, 3)].join(); }, f);
    const again = async (v, seq) => { form[0].shows[0].v = v; turn = seq; await idle(p); await p.evaluate(() => loadInbox()); await p.waitForSelector(`${f} img[src$="?v=${v}"]`); await p.waitForTimeout(300); return color(); };
    const one1 = await again('a1', 6); version = 'red'; const two2 = await again('b2', 7);
    check('look 1.311: a second version under the same name is the one shown', one1 !== two2 && two2 === '255,0,0', `${one1} then ${two2}`);
    await p.click(f + ' .ask-pic >> nth=0'); await p.waitForFunction(() => document.querySelector('.ask-full img')?.naturalWidth > 0);
    check('look 1.311: ... full screen too', (await p.getAttribute('.ask-full img', 'src')).endsWith('?v=b2')); await p.click('.ask-full [data-f=close]');
    version = ''; await again('a1', 5);
    await p.click(f + ' .ask-pic >> nth=0'); await p.waitForSelector('.ask-full[open]'); await p.waitForFunction(() => document.querySelector('.ask-full img').naturalWidth > 0); await shot('look-full');
    const full = () => p.evaluate(() => { const d = document.querySelector('.ask-full'), b = d.querySelector('.ask-full-pic'); return { w: Math.round(d.getBoundingClientRect().width), h: Math.round(d.getBoundingClientRect().height), y: b.scrollHeight > b.clientHeight, x: b.scrollWidth > b.clientWidth + 1, n: d.querySelector('[data-f=n]').textContent, name: d.querySelector('b').textContent }; });
    const one = await full(); await p.click('.ask-full [data-f=in]'); await p.click('.ask-full [data-f=in]'); const big = await full();
    check('look 1.311: a mockup fills the screen, scrolls, and gets larger', one.w === 412 && one.h === 891 && one.y && !one.x && one.n === '1/2' && big.x, JSON.stringify([one, big]));
    await p.click('.ask-full [data-f=ok]'); const two = await full(); check('look 1.311: « it suits me » goes to the next one', two.name === 'fiche' && two.n === '2/2', JSON.stringify(two));
    await p.click('.ask-full [data-f=change]'); await p.waitForFunction(() => !document.querySelector('.ask-full') && document.activeElement?.matches('.ask-one textarea'));
    await p.keyboard.type('Le titre plus grand'); await shot('look-change');
    await p.locator(f + ' .ask-one').nth(2).getByText('Ça me va').click(); check('look 1.311: one left, nothing goes yet', await p.locator(f + ' [type=submit]').isDisabled());
    await p.locator(f + ' .ask-one').nth(3).getByText('À changer').click(); check('look 1.311: a change without words is not an answer', await p.locator(f + ' [type=submit]').isDisabled());
    await p.locator(f + ' .ask-one').nth(3).getByText('Ça me va').click(); await p.click(f + ' [type=submit]'); await p.waitForFunction(r => !document.querySelector(r), f, { timeout: 5000 });
    check('look 1.311: what is said of each goes together', JSON.stringify(sent) === JSON.stringify([{ seq: 5, answers: [{ marks: [{ ok: true, text: '' }, { ok: false, text: 'Le titre plus grand' }, { ok: true, text: '' }, { ok: true, text: '' }] }] }]), JSON.stringify(sent));
    check('look 1.311: no error on the page', errors.length === 0, errors.join(' | '));
  } finally { await p.unrouteAll({ behavior: 'ignoreErrors' }); await ctx.close(); }
};
