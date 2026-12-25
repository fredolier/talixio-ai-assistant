// The address of the app, api() and post(), the toast, esc().
// The app can live under a prefix (assistant.example.com/fred/): the server sets <base>, every address here is relative.
const BASE = new URL(document.baseURI).pathname.replace(/\/$/, ''); // '' at the root, '/fred' under a prefix
const OPENED_AT = location.href; // before anything reads and tidies the address
const LSK = BASE ? BASE.slice(1) + ':' : ''; // this browser's preferences, kept apart per instance
// The interface (docs/design/redesign/tech-components.md §5) loads the icons and ui.js (same server, same version as this
// file). 1.88.0 (D15b): there is only this one; Classic, ?ui= and its class on <html> are gone, and the choice a browser kept
// for this instance (talixio.ui) is cleared; ?ui=next or ?ui=old in an old link is ignored and taken out of the address.
try { localStorage.removeItem(LSK + 'talixio.ui'); } catch {}
{ const q = new URLSearchParams(location.search);
  if (q.has('ui')) { q.delete('ui'); history.replaceState(history.state, '', location.pathname + (q.size ? '?' + q : '') + location.hash); } }
const APP_SRC = document.currentScript?.src || location.href; // csv.js is loaded from beside it, when a CSV file opens
{ const here = APP_SRC;
  for (const f of ['icons.js', 'ui.js']) document.head.appendChild(Object.assign(document.createElement('script'), { src: new URL(f, here).href })); }
/** A Lucide icon from the sprite icons.js puts in the page: icon('inbox'), icon('x', 'i-sm'). */
function icon(name, cls = '') { return `<svg class="i${cls ? ' ' + cls : ''}" aria-hidden="true"><use href="#i-${name}"/></svg>`; }
const nf = new Intl.NumberFormat(LOCALE);
const $ = s => document.querySelector(s);
const state = { lastId: 0, status: null, memFile: 'USER.md', memFiles: {}, sending: false, pollTimer: null };

async function api(path, opts = {}) {
  const res = await fetch(path, {
    method: opts.method || 'GET',
    headers: { 'Content-Type': 'application/json', 'X-Talixio': '1' },
    body: opts.body ? JSON.stringify(opts.body) : undefined,
    credentials: 'same-origin',
    signal: opts.signal,
  });
  const raw = await res.text();
  let data;
  try { data = JSON.parse(raw); }
  catch { data = { error: `Server error (HTTP ${res.status})` + (raw ? ': ' + raw.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 200) : '') }; }
  const fail = msg => Object.assign(new Error(msg), { data, status: res.status });
  if (res.status === 401) { showLogin(); throw fail(data.error || 'Please sign in.'); }
  if (!res.ok) throw fail(data.error || `Request failed (${res.status})`);
  return data;
}
const post = (path, body = {}) => api(path, { method: 'POST', body });

function toast(text) {
  const t = $('#toast');
  // 1.74.0: the same #toast (role=status), drawn as the socle's toast, with an icon (app.css)
  t.innerHTML = icon('info') + '<span class="toast-text"></span>'; t.lastChild.textContent = text;
  t.hidden = false;
  clearTimeout(toast.timer); toast.timer = setTimeout(() => (t.hidden = true), 3500);
}
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
