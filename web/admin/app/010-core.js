// The admin page's own small tools: requests, words, icons, the rows every page is made of, one dialog.
const $ = s => document.querySelector(s);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
/** A sentence of the page, translated and escaped. Names and addresses go in as {placeholders}. */
const say = (text, vars) => esc(t(text, vars));
const icon = (name, cls = '') => `<svg class="i${cls ? ' ' + cls : ''}" aria-hidden="true"><use href="#i-${name}"/></svg>`;

async function api(path, body) {
  const r = await fetch(path, { method: body ? 'POST' : 'GET', headers: { 'Content-Type': 'application/json', 'X-Talixio': '1' }, body: body ? JSON.stringify(body) : undefined, credentials: 'same-origin' });
  let d = {}; try { d = await r.json(); } catch {}
  if (r.status === 401 && !path.endsWith('login') && !path.endsWith('setup')) showGate();
  if (!r.ok) throw Object.assign(new Error(d.error || `Error ${r.status}`), { status: r.status });
  return d;
}
function toast(text) { const el = $('#toast'); el.textContent = text; el.hidden = false; clearTimeout(toast.t); toast.t = setTimeout(() => el.hidden = true, 5000); }

const ago = ts => { const s = Date.now() / 1000 - ts; return s < 90 ? t('just now') : s < 5400 ? t('{n} min ago', { n: Math.round(s / 60) }) : s < 129600 ? t('{n} h ago', { n: Math.round(s / 3600) }) : t('{n} days ago', { n: Math.round(s / 86400) }); };
const when = ts => new Date(ts * 1000).toLocaleString(LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
const num = n => n == null ? '?' : n.toLocaleString(LOCALE, { maximumFractionDigits: 2 });
const mb = n => n >= 1000 ? t('{n} GB', { n: num(Math.round(n / 102.4) / 10) }) : t('{n} MB', { n });

// ---- what a page is made of ----
/** One line of a list. go: a page to open, act: something to do; neither: it only says something. title and sub are HTML. */
function row({ title, sub = '', value = '', go = '', act = '', id = '', lead = '', control = '', cls = '' }) {
  const body = `${lead}<span class="adm-t"><b>${title}</b>${sub ? `<small>${sub}</small>` : ''}</span>${value ? `<span class="adm-v">${value}</span>` : ''}${control}`;
  const c = `adm-row${cls ? ' ' + cls : ''}`;
  if (go) return `<a class="${c}" href="#${esc(go)}">${body}${icon('chevron-right', 'chev')}</a>`;
  if (act) return `<button class="${c}" type="button" data-act="${esc(act)}" data-id="${esc(id)}">${body}${icon('chevron-right', 'chev')}</button>`;
  return `<${control ? 'label' : 'div'} class="${c}">${body}</${control ? 'label' : 'div'}>`;
}
const rows = html => `<div class="card adm-rows">${html}</div>`;
const section = (title, html, note = '') => `<section class="adm-sec"><header><h3>${say(title)}</h3>${note ? `<span class="muted small">${note}</span>` : ''}</header>${html}</section>`;
const head = (title, text = '', side = '') => `<header class="adm-head"><div><h2>${title}</h2>${text ? `<p class="muted">${text}</p>` : ''}</div>${side}</header>`;
const back = (to, label) => `<a class="btn btn-quiet small adm-back" href="#${esc(to)}">${icon('chevron-left')}${esc(label)}</a>`;
const btn = (label, act, { id = '', cls = '', off = false } = {}) => `<button class="btn ${cls}" type="button" data-act="${esc(act)}" data-id="${esc(id)}"${off ? ' disabled' : ''}>${esc(label)}</button>`;
const options = (list, value) => list.map(([v, l]) => `<option value="${esc(v)}"${String(v) === String(value) ? ' selected' : ''}>${esc(t(l))}</option>`).join('');
const field = (id, label, control, help = '') => `<div class="field"><label for="${id}">${say(label)}</label>${control}${help ? `<p class="help">${help}</p>` : ''}</div>`;
const LEVEL_ICON = { ok: 'circle-check-big', wait: 'hourglass', bad: 'triangle-exclamation-point', idle: 'circle-pause' };
const status = (level, words) => `<p class="adm-state ${level}" role="status">${icon(LEVEL_ICON[level])}<span>${esc(words)}</span></p>`;
const note = (html, kind = 'warn') => `<div class="adm-note ${kind}">${icon(kind === 'warn' ? 'triangle-exclamation-point' : 'info')}<div>${html}</div></div>`;

/** The dialog. fields: [{id, label (HTML), type, value, placeholder}], or html. Gives the values, or null when it is closed. */
function ask(title, { html = '', fields = [], ok = t('OK'), danger = false, cancel = true } = {}) {
  const d = $('#dlg');
  $('#dlg-title').textContent = title;
  $('#dlg-body').innerHTML = html + fields.map(f => f.type === 'checkbox'
    ? `<label class="check"><input id="f-${f.id}" type="checkbox"${f.value ? ' checked' : ''}> <span>${f.label}</span></label>`
    : `<div class="field"><label for="f-${f.id}">${f.label}</label>${f.type === 'select' ? `<select id="f-${f.id}">${options(f.options, f.value)}</select>`
      : `<input id="f-${f.id}" type="${f.type || 'text'}" value="${esc(f.value ?? '')}" placeholder="${esc(f.placeholder ?? '')}"${f.attrs || ''}>`}</div>`).join('');
  $('#dlg-ok').textContent = ok; $('#dlg-ok').className = 'btn ' + (danger ? 'btn-destructive' : 'btn-primary'); $('#dlg-cancel').hidden = !cancel;
  return new Promise(res => {
    const end = v => { d.onclose = null; if (d.open) d.close(); res(v); };
    d.onclose = () => end(null); // Escape
    $('#dlg-cancel').onclick = () => end(null);
    $('#dlg-form').onsubmit = e => { e.preventDefault(); const v = {}; for (const f of fields) { const el = $('#f-' + f.id); v[f.id] = f.type === 'checkbox' ? el.checked : el.value.trim(); } end(v); };
    d.showModal(); d.querySelector('input:not([type=checkbox]),select')?.focus();
  });
}
