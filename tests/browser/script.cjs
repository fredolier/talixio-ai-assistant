// The interface's script in Node, without a page: what draws goes nowhere, what computes can be tested.
// app({ now, lang }) gives the names of web/app/*.js (one script, as the browser receives it) and window (csv.js, docdiff.js).
'use strict';
const fs = require('fs'), path = require('path'), vm = require('vm');
const ROOT = path.join(__dirname, '..', '..', 'web');

/** Anything asked of it is itself: a page that accepts everything and shows nothing. */
function nothing(known = {}) {
  const f = function () {};
  const p = new Proxy(f, {
    get: (_, k) => (k in known ? known[k] : k === Symbol.toPrimitive ? () => '' : k === Symbol.iterator ? function* () {} : k === 'length' ? 0 : k === 'then' ? undefined : k === 'forEach' ? () => {} : p),
    set: () => true, has: () => true, apply: () => p, construct: () => p, deleteProperty: () => true,
  });
  return p;
}

function app({ now = null, lang = 'en', timeZone = 'Europe/Paris' } = {}) {
  process.env.TZ = timeZone;
  const RealDate = Date, at = now == null ? null : new RealDate(now).getTime();
  const Clock = at == null ? RealDate : class extends RealDate { constructor(...a) { if (a.length) super(...a); else super(at); } static now() { return at; } };
  const store = new Map(), none = nothing();
  const w = {
    console, Intl, URL, URLSearchParams, TextEncoder, TextDecoder, structuredClone, Date: Clock,
    document: nothing({ baseURI: 'https://example.test/', currentScript: null, cookie: '', hidden: false }), history: none, matchMedia: () => ({ matches: false, addEventListener() {} }), fetch: () => new Promise(() => {}),
    navigator: { language: lang === 'fr' ? 'fr-FR' : 'en-GB', languages: [lang], userAgent: 'node', onLine: true, serviceWorker: none, mediaDevices: none, clipboard: none },
    location: { href: 'https://example.test/', origin: 'https://example.test', pathname: '/', search: '', hash: '', protocol: 'https:', host: 'example.test' },
    localStorage: { getItem: k => store.get(k) ?? null, setItem: (k, v) => store.set(k, String(v)), removeItem: k => store.delete(k) },
    setTimeout: () => 0, clearTimeout() {}, setInterval: () => 0, clearInterval() {}, requestAnimationFrame: () => 0, queueMicrotask: () => {},
    addEventListener() {}, removeEventListener() {}, dispatchEvent() {}, CSS: { escape: String }, LOCALE: lang === 'fr' ? ['fr'] : [],
  };
  w.sessionStorage = w.localStorage; w.window = w.self = w.globalThis = w;
  for (const k of ['MutationObserver', 'ResizeObserver', 'IntersectionObserver', 'Element', 'HTMLElement', 'Node', 'Event', 'CustomEvent', 'FormData', 'File', 'Blob', 'Image', 'Audio', 'BroadcastChannel', 'FileReader', 'AudioContext', 'speechSynthesis', 'getComputedStyle', 'customElements']) w[k] = none;
  const c = vm.createContext(w);
  const run = (file, text) => vm.runInContext(text, c, { filename: file });
  run('fr.js', fs.readFileSync(path.join(ROOT, 'public/i18n/fr.js'), 'utf8'));
  w.t = (s, v) => ((lang === 'fr' && w.I18N.fr[s]) || s).replace(/\{(\w+)\}/g, (_, k) => v?.[k] ?? '');
  for (const f of ['csv.js', 'docdiff.js']) run(f, fs.readFileSync(path.join(ROOT, 'public', f), 'utf8'));
  // the files that compute, in the order of their numbers: each on its own, so that a file that needs a page stops nothing
  for (const f of ['010-core.js', '040-spaces.js', '100-tasks-board.js', '110-tasks-today.js', '120-tasks-week.js']) run(f, fs.readFileSync(path.join(ROOT, 'app', f), 'utf8'));
  return { window: w, get: name => vm.runInContext(name, c), run: code => vm.runInContext(code, c) };
}
module.exports = { app, ROOT };
