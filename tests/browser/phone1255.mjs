// 1.255.0: the lawyer's pages on a phone: nothing cut nor off the screen, each page and each settings section opened at its
// top, no word of the machine nor « espace » left; and the firm's look around them (tab, installed app).
import { idle, track } from './flows.mjs';

const LOGO = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><rect width="24" height="24" fill="#7a1f2b"/><path d="M6 18V6l6 7 6-7v12" stroke="#fff" stroke-width="2" fill="none"/></svg>';
const SPACE = /\bespaces?\b/i;

const seen = (p, f) => p.evaluate(`(${f})([...document.querySelectorAll('.view')].find(v => !v.hidden))`);
/** Every page on a phone: what is too wide, cut, opened halfway or still says « espace ». Read again for each profession. */
export async function phonePages(p, go, snap = async () => {}) {
  const bad = [];
  for (const h of ['chat', 'home', 'inbox', 'board', 'tasks', 'jobs', 'library', 'people', 'mail', 'memory/mind', 'privacy', 'activity', 'talia', 'settings/essentials', 'settings/model', 'settings/channels', 'settings/accounts']) {
    await go('#' + h); await p.waitForTimeout(150); await snap('phone-' + h.replace('/', '-'));
    const r = await seen(p, v => ({ top: v.scrollTop, wide: document.scrollingElement.scrollWidth - innerWidth, text: [...v.querySelectorAll('.msg')].reduce((all, m) => all.replace(m.innerText, ''), v.innerText), // not what was said: the tests' echo model names a setting
     
      cut: [...v.querySelectorAll('.asst-nav .an-page span')].filter(e => e.getClientRects().length && e.scrollWidth > e.clientWidth + 1).map(e => e.textContent) }));
    if (h !== 'chat' && r.top > 0) bad.push(`${h}: opens at ${r.top}px`);
    if (r.wide > 0) bad.push(`${h}: ${r.wide}px too wide`);
    if (r.cut.length) bad.push(`${h}: cut ${r.cut}`);
    const m = r.text.match(SPACE) || r.text.match(/TALIXIO_\w+/); if (m) bad.push(`${h}: « ${m[0]} »`);
    await seen(p, v => { v.scrollTop = 600; }); // the next section must not open halfway
  }
  return bad;
}

export default async ({ browser, base, check }) => {
  const SHOTS = process.env.PHONE_SHOTS;
  const ctx = await browser.newContext({ locale: 'fr-FR', viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true, deviceScaleFactor: SHOTS ? 2 : 1 });
  await ctx.addInitScript(track);
  const p = await ctx.newPage(), errors = []; p.on('pageerror', e => errors.push(e.message));
  const snap = async n => { if (SHOTS) { await p.waitForTimeout(400); await p.screenshot({ path: `${SHOTS}/${n}.png` }); } };
  const ready = async () => { await p.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); await p.waitForFunction(() => state.status && state.spaces?.length); await idle(p); };
  const go = async h => { await p.evaluate(h => { location.hash = h; }, h); await idle(p); };
  const reloaded = async act => { await p.evaluate(() => { window.__old = 1; }); await act(); await p.waitForFunction(() => !window.__old, null, { timeout: 10000 }); await ready(); };
  try {
    await p.goto(`${base}/`); await p.waitForSelector('#login:not([hidden]), #shell:not([hidden])', { timeout: 10000 });
    if (await p.isVisible('#password')) { await p.fill('#password', 'pw'); await p.click('#login-form button[type=submit]'); }
    await ready();
    const links = () => p.evaluate(() => [...document.querySelectorAll('link[rel=icon],link[rel="apple-touch-icon"]')].map(l => l.getAttribute('href')));
    check('phone 1.255: without a look, the app\'s own icons', (await links()).join(' ') === 'icon.svg icons/favicon-32.png icons/apple-touch-icon.png', (await links()).join(' '));
    await reloaded(() => p.evaluate(async logo => {
      await post('api/trade', { trade: 'lawyer', off: null });
      const r = await post('api/settings', { changes: { TALIXIO_THEME_ORG: 'Cabinet Durand', TALIXIO_THEME_COLOR: '#7a1f2b', TALIXIO_THEME_LOGO: 'data:image/svg+xml;base64,' + btoa(logo) }, reset: [] });
      if (r.errors && Object.keys(r.errors).length) throw new Error(JSON.stringify(r.errors)); location.reload();
    }, LOGO));
    const drawn = await p.evaluate(async () => {
      const m = await (await fetch('manifest.json')).json();
      const size = src => new Promise(ok => { const i = new Image(); i.onload = () => ok(i.naturalWidth); i.onerror = () => ok(0); i.src = src; });
      return { name: m.name, sizes: await Promise.all(m.icons.map(i => size(i.src))), tab: await size(document.querySelector('link[rel=icon]').href) };
    });
    check('phone 1.255: with the firm\'s, the app installs under its name and logo', JSON.stringify(drawn) === JSON.stringify({ name: 'Cabinet Durand', sizes: [192, 512, 192, 512], tab: 32 }), JSON.stringify(drawn));

    check('phone 1.255: ... and no new version is announced for it', await p.evaluate(() => !document.querySelector('#banner') || document.querySelector('#banner').hidden));
    const bad = await phonePages(p, go, snap);
    check('phone 1.255: every page fits, opens at its top and speaks of matters', bad.length === 0, bad.join(' | '));

    await go('#chat'); await p.click('#space-btn'); await snap('phone-matters');
    check('phone 1.255: the menu of matters asks for no model', await p.evaluate(() => ![...document.querySelectorAll('.gen-tier')].some(e => e.getClientRects().length)));
    await p.keyboard.press('Escape'); await go('#tasks');
    await p.click('#am-new'); await p.click('[data-model=watch]');
    check('phone 1.255: the legal watch opens with its own name in it', await p.inputValue('#af-form [data-k=title]') === 'Veille juridique', await p.inputValue('#af-form [data-k=title]'));
    let eu = true; // the banner of an assistant without a model, for a lawyer then for anyone else
    await p.route('**/api/status*', async r => { const res = await r.fetch(), b = await res.json(); await r.fulfill({ response: res, json: { ...b, model_problem: 'no key', claude_code: true, eu_model: eu } }); });
    const setup = async () => { await p.reload(); await ready(); await go('#chat'); await p.waitForSelector('#setup-model:not([hidden])', { timeout: 10000 }); return p.innerText('#setup-model'); };
    const forLawyer = await setup(); await snap('phone-no-model');
    check('phone 1.255: without a model, a lawyer is sent to a European one only', /Europe/.test(forLawyer) && !/Claude|Gemini|OpenAI/.test(forLawyer), forLawyer);
    eu = false; const forOthers = await setup();
    check('phone 1.255: ... and anyone else has the usual choice', /Claude/.test(forOthers) && !/Europe/.test(forOthers), forOthers); await p.unroute('**/api/status*');
    check('phone 1.255: no error on the page', errors.length === 0, errors.join(' | '));
  } finally {
    await p.evaluate(async () => { try { await post('api/trade', { trade: '', off: [] }); await post('api/settings', { changes: {}, reset: ['TALIXIO_THEME', 'TALIXIO_THEME_ORG', 'TALIXIO_THEME_COLOR', 'TALIXIO_THEME_LOGO'] }); } catch { /* the page is gone */ } });
    await ctx.close();
  }
};
