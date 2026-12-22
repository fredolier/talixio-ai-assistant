'use strict';
// The app can live under a prefix (assistant.example.com/fred/): the server sets <base>, every address here is relative.
const BASE = new URL(document.baseURI).pathname.replace(/\/$/, ''); // '' at the root, '/fred' under a prefix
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

const INTENT_HREF = /^intent:\/\/#Intent;package=[a-z]\w*(?:\.[a-z]\w*)+;S\.browser_fallback_url=https%3A%2F%2Fplay\.google\.com%2F[\w%.-]*;end$/i;
const INTENT_MD = new RegExp(String.raw`\[([^\]]+)\]\((${INTENT_HREF.source.slice(1, -1)})\)`, 'gi');
const CITE_SVG = '<svg class="i" aria-hidden="true"><use href="#i-file-text"/></svg>'; // icon('file-text'), written out: tests/run.php runs this line alone
// Safe Markdown: escapes everything first, then adds formatting (headings, lists with nesting and
// checkboxes, tables, quotes, rules, code, links, citations, phone buttons).
/**
 * A card in an answer (1.126.2, Talia J2-1): a fenced block « ```card » holding JSON, drawn as a figure, a curve or a table.
 *   {"type":"number","title":"Visits","value":1240,"unit":"/week","delta":"+12 %","note":"since Monday"}
 *   {"type":"line","title":"Visits","points":[["Mon",120],["Tue",180]],"unit":""}
 *   {"type":"table","title":"Machines","columns":["Name","State"],"rows":[["nas","ok"]]}
 * The text arrives escaped (md escapes everything first): it is unescaped to read the JSON, every value escaped again.
 * Anything else stays a code block.
 */
function mdCard(escaped) {
  let c;
  try { c = JSON.parse(escaped.replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/&#39;/g, "'").replace(/&amp;/g, '&')); } catch { return ''; }
  if (!c || typeof c !== 'object') return '';
  const head = c.title ? `<div class="mdcard-title">${esc(String(c.title))}</div>` : '';
  const num = v => typeof v === 'number' && isFinite(v) ? new Intl.NumberFormat(LOCALE.length ? LOCALE : 'en-US', { maximumFractionDigits: 2 }).format(v) : esc(String(v ?? ''));
  if (c.type === 'number' && c.value != null) {
    return `<div class="mdcard mdcard-number">${head}<div class="mdcard-value">${num(c.value)}${c.unit ? `<span class="mdcard-unit">${esc(String(c.unit))}</span>` : ''}</div>`
      + `${c.delta ? `<div class="mdcard-delta">${esc(String(c.delta))}</div>` : ''}${c.note ? `<div class="mdcard-note">${esc(String(c.note))}</div>` : ''}</div>`;
  }
  if (c.type === 'line' && Array.isArray(c.points)) {
    const pts = c.points.filter(p => Array.isArray(p) && typeof p[1] === 'number' && isFinite(p[1])).slice(0, 200);
    if (pts.length < 2) return '';
    const vs = pts.map(p => p[1]), lo = Math.min(...vs), hi = Math.max(...vs), span = hi - lo || 1, W = 300, H = 90;
    const xy = pts.map((p, i) => `${(i / (pts.length - 1) * W).toFixed(1)},${(H - 6 - (p[1] - lo) / span * (H - 12)).toFixed(1)}`).join(' ');
    const label = `${esc(String(pts[0][0]))} → ${esc(String(pts.at(-1)[0]))}`;
    return `<div class="mdcard mdcard-line">${head}<svg class="mdcard-svg" viewBox="0 0 ${W} ${H}" preserveAspectRatio="none" role="img" aria-label="${esc(String(c.title || ''))}: ${label}"><polygon class="mdcard-area" points="0,${H} ${xy} ${W},${H}"/><polyline points="${xy}" fill="none" vector-effect="non-scaling-stroke"/></svg>`
      + `<div class="mdcard-axis"><span>${esc(String(pts[0][0]))}</span><span>${num(lo)} – ${num(hi)}${c.unit ? ' ' + esc(String(c.unit)) : ''}</span><span>${esc(String(pts.at(-1)[0]))}</span></div></div>`;
  }
  if (c.type === 'table' && Array.isArray(c.rows)) {
    const cols = Array.isArray(c.columns) ? c.columns : [];
    const rows = c.rows.filter(Array.isArray).slice(0, 100);
    return `<div class="mdcard mdcard-table">${head}<div class="table-wrap"><table>${cols.length ? `<thead><tr>${cols.map(h => `<th>${esc(String(h))}</th>`).join('')}</tr></thead>` : ''}`
      + `<tbody>${rows.map(r => `<tr>${r.map(v => `<td>${num(v)}</td>`).join('')}</tr>`).join('')}</tbody></table></div></div>`;
  }
  return '';
}
function md(src) {
  const blocks = [];
  const keep = html => { blocks.push(html); return `\u0000${blocks.length - 1}\u0000`; };
  // \u0000 marks a kept-aside piece (keep): never taken from the text, so no address can carry one into an attribute
  let s = esc(String(src).replace(/\u0000/g, '').replace(/\r\n?/g, '\n').replace(/\t/g, '    '))
    .replace(/^ {0,3}```([\w+-]*)\n([\s\S]*?)\n? {0,3}```[ ]*$/gm, (_, lang, code) => '\n' + keep((lang === 'card' && mdCard(code)) || `<pre><code>${code}</code></pre>`) + '\n');
  // links are made first and kept aside: the formatting after them never reaches inside an address or a tag
  const fmt = t => t
    .replace(/\*\*([^*\n]+?)\*\*|__([^_\n]+?)__/g, (_, a, b) => `<strong>${a ?? b}</strong>`)
    .replace(/(^|[^*\w])\*([^*\n]+?)\*(?!\w)/g, '$1<em>$2</em>')
    .replace(/~~([^~\n]+)~~/g, '<del>$1</del>')
    .replace(/(^|[^=\w])==(?=[^\s=])([^=\n]*[^\s=])==(?![=\w])/g, '$1<mark>$2</mark>') // 1.230.0: as the Markdown pages write them
    .replace(/&lt;u&gt;([^\n]+?)&lt;\/u&gt;/gi, '<u>$1</u>');
  const link = (href, cls, t, blank) => /[\s"'<>\u0000]/.test(href) ? fmt(t) : keep(`<a href="${href}"${cls ? ` class="${cls}"` : ''}${blank ? ' target="_blank" rel="noopener"' : ''}>${fmt(t)}</a>`);
  const inline = t => fmt(t
    .replace(/`([^`\n]+)`/g, (_, c) => keep(`<code>${c}</code>`))
    .replace(/\\(&gt;|&amp;|[\\`*_\[\]()#+\-.!|~])/g, (_, c) => keep(c)) // \* is a plain star
    // a picture of the library, and only of the library: one kept elsewhere would tell its server that the answer was read
    .replace(/!\[([^\]]*)\]\(\/files\/(\d+)\)/g, (_, t, id) => keep(`<a href="#" class="cite md-pic" data-file="${id}"><img src="api/files/${id}" alt="${t.replace(/\u0000\d+\u0000/g, '')}" loading="lazy"></a>`))
    .replace(/\[\^([^\]\s]+)\]/g, (m, k) => (notes.has(k) ? keep(`<sup>${notes.get(k).n ||= ++cited}</sup>`) : m))
    .replace(/\[([^\]]+)\]\(\/files\/(\d+)(?:#p(\d+))?\)/g, (_, t, id, pg) => keep(`<a href="#" class="cite" data-file="${id}"${pg ? ` data-page="${pg}"` : ''} title="Open the document${pg ? ' at page ' + pg : ''}">${CITE_SVG}${fmt(t)}</a>`))
    .replace(/\[([^\]]+)\]\((#library(?:\/[^\s)"\u0000]*)?)\)/g, (_, t, h) => keep(`<a href="${h}" class="cite folder">${FOLDER_SVG}${fmt(t)}</a>`)) // a library folder ("where is…?")
    // buttons that open an app on the phone (phone_action, Spotify): custom schemes only from this list
    .replace(/\[([^\]]+)\]\(((?:tel|sms|mailto|geo|spotify|deezer|tg|sgnl|uber|homeassistant):[^\s)"\u0000]+)\)/g, (_, t, h) => link(h, 'action', t.replace(/^▶\s*/, '')))
    .replace(INTENT_MD, (_, t, h) => link(h, 'action', t.replace(/^▶\s*/, ''))) // Android intents: only "open this app, or its Play Store page"
    .replace(/\[([^\]]+)\]\((\?connector=[^\s)"\u0000]+)\)/g, (_, t, h) => link(h, 'action connector', t.replace(/^▶\s*/, ''))) // "▶ Install" from the connector list
    .replace(/\[▶\s*([^\]]+)\]\((https?:\/\/[^\s)"\u0000]+)\)/g, (_, t, h) => link(h, 'action', t, true))
    .replace(/\[([^\]]+)\]\((https?:\/\/[^\s)"\u0000]+)\)/g, (_, t, h) => link(h, '', t, true))
    .replace(/(^|[\s(])(https?:\/\/[^\s<)"\u0000]+)/g, (_, pre, h) => pre + link(h, '', h, true)));
  const notes = new Map(); let cited = 0; // the notes at the foot: [^1] in the text, « [^1]: … » anywhere
  s = s.replace(/^ {0,3}\[\^([^\]\s]+)\]:[ ]*(.*(?:\n {4}\S.*)*)$/gm, (_, k, x) => { if (!notes.has(k)) notes.set(k, { x: x.replace(/\n +/g, ' ') }); return ''; });
  const lines = s.split('\n'), n = lines.length, out = [];
  const LIST = /^( *)([-*+•]|\d{1,3}[.)])\s+(.*)$/, HR = /^ {0,3}([-*_])( *\1){2,} *$/, HEAD = /^ {0,3}(#{1,6})\s+(.*?)\s*#*\s*$/;
  const SEP = /^ *\|? *:?-{2,}:? *(\| *:?-{2,}:? *)*\|? *$/, QUOTE = /^ {0,3}&gt; ?/;
  const ph = l => /^\s*\u0000\d+\u0000\s*$/.test(l);
  const isTable = i => lines[i].includes('|') && i + 1 < n && SEP.test(lines[i + 1]);
  const startsBlock = i => HEAD.test(lines[i]) || HR.test(lines[i]) || LIST.test(lines[i]) || QUOTE.test(lines[i]) || ph(lines[i]) || isTable(i);
  const cells = l => l.trim().replace(/^\|/, '').replace(/(?<!\\)\|$/, '').split(/(?<!\\)\|/).map(c => c.trim());
  const item = t => { const m = t.match(/^\[([ xX])\]\s+(.*)$/); return m ? `<span class="check${m[1] === ' ' ? '' : ' done'}">${m[1] === ' ' ? '☐' : '☑'}</span> ${inline(m[2])}` : inline(t); };
  let i = 0;
  const list = () => {
    const first = lines[i].match(LIST), indent = first[1].length, ordered = /\d/.test(first[2]);
    const items = [];
    while (i < n) {
      const l = lines[i];
      if (!l.trim()) { // a blank line inside a list: go on if the list does
        let j = i + 1; while (j < n && !lines[j].trim()) j++;
        const m = j < n && lines[j].match(LIST);
        if (m && m[1].length >= indent && (m[1].length > indent || /\d/.test(m[2]) === ordered)) { i = j; continue; }
        if (j < n && items.length && /^ {2,}\S/.test(lines[j]) && !LIST.test(lines[j])) { items[items.length - 1] += '<br>'; i = j; continue; }
        break;
      }
      const m = l.match(LIST);
      if (m) {
        const ind = m[1].length;
        if (ind < indent) break;
        if (ind >= indent + 2 && items.length) { items[items.length - 1] += list(); continue; }
        if (/\d/.test(m[2]) !== ordered) break;
        items.push(item(m[3])); i++; continue;
      }
      if (items.length && (/^ {2,}\S/.test(l) || !startsBlock(i))) { items[items.length - 1] += (/^ {2,}/.test(l) ? ' ' : ' ') + inline(l.trim()); i++; continue; }
      break;
    }
    const start = ordered ? parseInt(first[2], 10) : 1;
    return ordered ? `<ol${start !== 1 ? ` start="${start}"` : ''}>${items.map(x => `<li>${x}</li>`).join('')}</ol>` : `<ul>${items.map(x => `<li>${x}</li>`).join('')}</ul>`;
  };
  while (i < n) {
    const l = lines[i];
    let m;
    if (!l.trim()) { i++; continue; }
    if (ph(l)) { out.push(l.trim()); i++; continue; }
    if ((m = l.match(HEAD))) { const h = Math.min(6, m[1].length + 2); out.push(`<h${h}>${inline(m[2])}</h${h}>`); i++; continue; }
    if (HR.test(l)) { out.push('<hr>'); i++; continue; }
    if (isTable(i)) {
      const head = cells(l), align = cells(lines[i + 1]).map(c => c.startsWith(':') && c.endsWith(':') ? 'center' : c.endsWith(':') ? 'right' : '');
      const td = (tag, c, k) => `<${tag}${align[k] ? ` style="text-align:${align[k]}"` : ''}>${inline(c)}</${tag}>`;
      i += 2;
      const rows = [];
      while (i < n && lines[i].trim() && lines[i].includes('|')) { rows.push(cells(lines[i])); i++; }
      out.push(`<div class="table"><table><thead><tr>${head.map((c, k) => td('th', c, k)).join('')}</tr></thead><tbody>${rows.map(r => `<tr>${head.map((_, k) => td('td', r[k] ?? '', k)).join('')}</tr>`).join('')}</tbody></table></div>`);
      continue;
    }
    if (QUOTE.test(l)) {
      const q = [];
      while (i < n && QUOTE.test(lines[i])) { q.push(lines[i].replace(QUOTE, '')); i++; }
      const kind = q[0].match(/^\[!(NOTE|TIP|IMPORTANT|WARNING|CAUTION)\]\s*$/i)?.[1].toLowerCase();
      if (kind) q.shift();
      const inner = md(q.join('\n').replace(/&gt;/g, '>').replace(/&lt;/g, '<').replace(/&quot;/g, '"').replace(/&#39;/g, "'").replace(/&amp;/g, '&'));
      out.push(kind ? `<div class="callout" data-kind="${kind}"><p class="callout-kind">${esc(t(kind[0].toUpperCase() + kind.slice(1)))}</p>${inner}</div>` : `<blockquote>${inner}</blockquote>`);
      continue;
    }
    if (LIST.test(l)) { out.push(list()); continue; }
    const para = [];
    while (i < n && lines[i].trim() && (!para.length || !startsBlock(i))) { para.push(lines[i].trim()); i++; }
    out.push(`<p>${inline(para.join('<br>'))}</p>`);
  }
  if (notes.size) {
    for (const x of notes.values()) x.n ||= ++cited;
    out.push(`<ol class="notes">${[...notes.values()].sort((a, b) => a.n - b.n).map(x => `<li>${inline(x.x)}</li>`).join('')}</ol>`);
  }
  let html = out.join('');
  for (let k = 0; k < 3 && html.includes('\u0000'); k++) html = html.replace(/\u0000(\d+)\u0000/g, (_, j) => blocks[+j]); // inline code inside blocks
  return html;
}

const CHANNEL = { web: null, approval: 'Approval', learn: 'Learning', cli: 'Terminal', telegram: 'Telegram', email: 'Email', signal: 'Signal', schedule: 'Scheduled', heartbeat: 'Heartbeat', job: 'Job result' };
/** Dollars as the interface language writes them ("$2.00", "2,00 $"): one format everywhere (audit U18) */
const usdf = (v, d = 2) => new Intl.NumberFormat(LOCALE.length ? LOCALE : 'en-US', { style: 'currency', currency: 'USD', currencyDisplay: 'narrowSymbol', minimumFractionDigits: d, maximumFractionDigits: d }).format(+v || 0);
const money = v => v == null ? '' : v === 0 ? usdf(0, 0) : v < 0.01 ? '< ' + usdf(0.01) : usdf(v, v < 1 ? 3 : 2);
const ktok = n => n >= 1000 ? new Intl.NumberFormat(LOCALE.length ? LOCALE : 'en-US', { maximumFractionDigits: n >= 10000 ? 0 : 1, minimumFractionDigits: n >= 10000 ? 0 : 1 }).format(n / 1000) + (LANG === 'en' ? 'k' : ' k') : String(n);
const fmtTime = ts => new Date(ts * 1000).toLocaleString(LOCALE, { weekday: 'short', hour: '2-digit', minute: '2-digit' });

/**
 * Words said aloud (1.117.0, J1-7): a voice note's transcript and what Talia heard carry the mark « 🎤 » at the start of a
 * line; the chat shows a « Said aloud » label instead of the mark. Talia's answers to them say « Answered aloud ».
 */
const SPOKEN_MARK = /^[ \t]*🎤[ \t]*/mu;
const unspoken = text => String(text || '').replace(SPOKEN_MARK, '');
function spokenChip(m) {
  if (m.role === 'user' && SPOKEN_MARK.test(m.content || '')) return `<span class="chip spoken">${icon('mic')}${esc(t('Said aloud'))}</span>`;
  if (m.role === 'assistant' && m.meta?.spoken) return `<span class="chip spoken">${icon('audio-lines')}${esc(t('Answered aloud'))}</span>`;
  return '';
}
function renderMessage(m) {
  const el = document.createElement('div');
  if (m.role === 'user' && m.channel === 'schedule') {
    const title = (m.content.match(/^\[Scheduled task "(.*?)"/) || [])[1] || 'Scheduled task';
    el.className = 'trigger';
    el.innerHTML = `${icon('clock')}<span>${esc(title)} · ${fmtTime(m.ts)}</span>`;
    return el;
  }
  if (m.role === 'user' && m.channel === 'job') {
    const [, num, title, status] = m.content.match(/^\[Background job #(\d+) "(.*?)" (\w+)/) || [];
    const report = m.content.replace(/^\[[^\]]*\]\s*/, '');
    el.className = 'jobcard';
    el.innerHTML = `<details><summary>${icon('activity')}<span>${esc(t('Job {a}:', { a: t(status || 'finished') }))} <b>${esc(title || 'background job')}</b> · ${fmtTime(m.ts)} · show the full report</span></summary><div class="report doc">${md(report)}</div></details>`;
    piiMarkNodes(el.querySelector('.report'), m.pii_marks);
    return el;
  }
  if (m.role === 'assistant' && m.channel === 'approval' && m.content.includes('\n\n')) { // a tool's raw result: folded, the chat stays for the conversation
    const i = m.content.indexOf('\n\n');
    el.className = 'jobcard'; if (m.id) el.dataset.id = m.id;
    el.innerHTML = `<details><summary>${icon('check')}<span>${esc(m.content.slice(0, i))} · ${fmtTime(m.ts)} · ${esc(t('show the result'))}</span></summary><div class="report doc">${md(m.content.slice(i + 2))}</div></details>`;
    piiMarkNodes(el.querySelector('.report'), m.pii_marks);
    return el;
  }
  el.className = `msg ${m.role}`;
  if (m.id) { el.dataset.id = m.id; el.dataset.channel = m.channel; }
  const chip = (CHANNEL[m.channel] ? `<span class="chip ${m.channel}">${CHANNEL[m.channel]}</span>` : '') + spokenChip(m);
  const atts = (m.files || []).map(f => f.kind === 'image'
      ? `<a href="api/files/${f.id}" target="_blank" rel="noopener"><img src="api/files/${f.id}" alt="${esc(f.name)}" loading="lazy"></a>`
      : f.kind === 'audio' ? `<audio controls preload="none" src="api/files/${f.id}"></audio>`
      : `<a class="fchip" href="api/files/${f.id}" target="_blank" rel="noopener">${f.kind === 'pdf' ? 'PDF' : 'File'} · ${esc(f.name)}</a>`).join('');
  const body = unspoken(m.content.replace(/^\[attached [^\]]*\]$/gm, '')).trim();
  const mt = m.meta;
  const usage = mt && (mt.in + mt.out) > 0 ? `<span class="tier" title="${esc(mt.model)} · ${nf.format(mt.in)} in / ${nf.format(mt.out)} out tokens">${esc(shortModel(mt.model))} · ${ktok(mt.in + mt.out)} tok${mt.cost_known ? ' · ' + money(mt.cost) : ''}</span>` : '';
  const acts = m.id && body ? `<span class="acts"><button type="button" class="act" data-act="copy" title="Copy" aria-label="Copy">${ICON.copy}</button>`
    + (m.role === 'assistant' ? `<button type="button" class="act" data-act="retry" title="New answer" aria-label="New answer">${ICON.retry}</button>`
      : `<button type="button" class="act" data-act="edit" title="Edit the message" aria-label="Edit the message">${ICON.edit}</button>`) + '</span>' : '';
  const tr = mt && mt.trace;
  const trace = tr ? `<button type="button" class="trace-btn" aria-expanded="false" title="What left the server for this answer">${traceLine(tr)}</button>` : '';
  // D13: the assistant's mark beside its answer (left of the reading column from 1024 px; app.css)
  const mark = m.role === 'assistant' ? '<svg class="logo msg-logo" aria-hidden="true"><use href="#logo-mark"/></svg>' : '';
  el.innerHTML = `${mark}${atts ? `<div class="attachments">${atts}</div>` : ''}${body ? `<div class="bubble">${m.role === 'user' ? esc(body) : md(body)}</div>` : ''}<div class="meta">${chip}<span>${fmtTime(m.ts)}</span>${usage}${trace}${acts}</div>${tr ? `<div class="trace-detail" hidden>${traceDetail(tr)}</div>` : ''}`;
  piiMarkNodes(el.querySelector('.bubble'), m.pii_marks); // what the models read of this message as placeholders (Privacy → Masked data)
  if (mt?.routine && m.id && body) routineCards(el, m);
  el.querySelectorAll('.act').forEach(b => b.onclick = () => messageAction(b.dataset.act, m, el));
  el.querySelector('.trace-btn')?.addEventListener('click', e => { const dt = el.querySelector('.trace-detail'); dt.hidden = !dt.hidden; e.currentTarget.setAttribute('aria-expanded', String(!dt.hidden)); });
  return el;
}

/** A routine's message (morning briefing, weekly review...): each line is a card the user can rate 👍/👎; its next runs follow it. */
const feedbackItem = text => Array.from(text.replace(/[ \t\r\n]+/g, ' ').trim()).slice(0, 300).join('');
function routineCards(el, m) {
  const bubble = el.querySelector('.bubble');
  const lists = [...bubble.children].filter(x => x.tagName === 'UL' || x.tagName === 'OL');
  const items = lists.length ? lists.flatMap(l => [...l.children].filter(x => x.tagName === 'LI')) : [];
  const votes = m.meta.votes || {};
  const buttons = item => `<span class="rate" data-item="${esc(item)}"><button type="button" data-v="1" class="${votes[item] === 1 ? 'on' : ''}" title="${esc(t('Useful'))}" aria-label="${esc(t('Useful'))}">👍</button>`
    + `<button type="button" data-v="-1" class="${votes[item] === -1 ? 'on' : ''}" title="${esc(t('Not useful'))}" aria-label="${esc(t('Not useful'))}">👎</button></span>`;
  if (items.length) {
    bubble.classList.add('routine');
    items.forEach(li => { const item = feedbackItem(li.textContent); if (item) li.insertAdjacentHTML('beforeend', buttons(item)); });
  } else el.querySelector('.meta').insertAdjacentHTML('beforeend', buttons(feedbackItem(m.content.split('\n').find(l => l.trim()) || '').slice(0, 120) || 'message'));
  el.querySelectorAll('.rate button').forEach(b => b.onclick = async () => {
    const box = b.parentElement, v = b.classList.contains('on') ? 0 : +b.dataset.v; // clicking again removes the vote
    try {
      await post('api/feedback', { task: m.meta.routine, message: m.id, item: box.dataset.item, vote: v });
      box.querySelectorAll('button').forEach(x => x.classList.toggle('on', +x.dataset.v === v));
      if (v) { m.meta.votes = { ...(m.meta.votes || {}), [box.dataset.item]: v }; toast(t(v > 0 ? 'Noted: more like this.' : 'Noted: less of this next time.')); }
      else if (m.meta.votes) delete m.meta.votes[box.dataset.item];
    } catch (e) { toast(e.message); }
  });
}

const ICON = { copy: icon('copy'), retry: icon('refresh-cw'), edit: icon('pencil') };

async function copyText(text) {
  try { await navigator.clipboard.writeText(text); }
  catch { const t = document.createElement('textarea'); t.value = text; document.body.append(t); t.select(); document.execCommand('copy'); t.remove(); }
  toast('Copied.');
}

/** Copy any message; get a new answer to, or edit, the latest exchange. */
async function messageAction(act, m, el) {
  const body = unspoken(m.content.replace(/^\[attached [^\]]*\]$/gm, '')).trim();
  if (act === 'copy') return copyText(body);
  if (state.sending) return toast('Wait for the answer to finish (or stop it) first.');
  const userEl = act === 'edit' ? el : [...$('#thread').querySelectorAll('.msg.user[data-id]')].filter(u => +u.dataset.id < m.id).pop();
  if (!userEl) return toast('Nothing to answer again.');
  if ($('#input').value.trim() && act === 'edit' && !confirm('Replace the message you are writing?')) return;
  try {
    const d = await post(`api/messages/${userEl.dataset.id}/undo`);
    for (const id of d.removed) $(`#thread [data-id="${id}"]`)?.remove();
    state.lastId = Math.max(0, ...[...$('#thread').querySelectorAll('[data-id]')].map(x => +x.dataset.id));
    state.pending = d.files.map(f => ({ id: f.id, info: f })); renderPending();
    $('#input').value = unspoken(d.text); autosize(); markLast(); // edited, it is typed: the spoken mark stays behind
    if (act === 'retry') send(); else { $('#input').focus(); saveDraft(); }
  } catch (e) { toast(e.message); }
}

/** Retry and edit only make sense on the latest exchange. */
function markLast() {
  const msgs = [...$('#thread').querySelectorAll('.msg[data-id]')];
  msgs.forEach(x => x.classList.remove('last-turn'));
  const lastUser = msgs.filter(x => x.classList.contains('user')).pop();
  if (!lastUser) return;
  const after = msgs.slice(msgs.indexOf(lastUser) + 1);
  if (after.every(x => x.classList.contains('assistant') && x.dataset.channel === lastUser.dataset.channel)) {
    lastUser.classList.add('last-turn'); after.forEach(x => x.classList.add('last-turn'));
  }
}

function shortModel(m) {
  const x = String(m).replace(/^claude-code:/, '');
  const fam = x.match(/(haiku|sonnet|opus)/i);
  return fam ? fam[1][0].toUpperCase() + fam[1].slice(1) : x;
}

function emptyState() {
  const n = state.status?.name || 'Talixio';
  const ideas = ['What can you do?', 'Remind me tomorrow at 9:00 to call the bank', 'Every weekday at 8:00, send me a short briefing', 'Research the 3 best-rated bakeries near me and compare them'];
  const el = document.createElement('div');
  el.className = 'empty'; el.id = 'empty';
  el.innerHTML = `<div class="mark" aria-hidden="true"><svg class="logo" aria-hidden="true"><use href="#logo-mark"/></svg></div><h3>Hi, I'm ${esc(n)}.</h3><p class="muted">I run on your server around the clock, remember what matters to you, and can message you first. Try one of these:</p><div class="suggest"></div>`;
  for (const t of ideas) {
    const b = document.createElement('button'); b.className = 'btn small'; b.type = 'button'; b.textContent = t;
    b.onclick = () => { $('#input').value = t; send(); };
    el.querySelector('.suggest').append(b);
  }
  return el;
}

function appendMessages(list, notify = false) {
  const thread = $('#thread');
  if (!list.length) { if (!thread.children.length) thread.append(emptyState()); return; }
  $('#empty')?.remove();
  const initial = !state.lastId;
  for (const m of list) {
    if (m.id <= state.lastId) continue;
    state.lastId = m.id;
    for (const old of m.meta?.replaces || []) thread.querySelector(`[data-id="${Number(old)}"]`)?.remove(); // results of approvals gathered into this one
    thread.append(renderMessage(m));
    if (!state.firstLoaded || m.id < state.firstLoaded) state.firstLoaded = m.id;
    if (notify && m.role === 'assistant' && (document.hidden || m.channel !== 'web')) notifyBrowser(m);
  }
  markLast(); earlierButton();
  if (initial) thread.style.scrollBehavior = 'auto'; // opening the app: straight to the latest message
  thread.scrollTop = thread.scrollHeight;
  thread.style.scrollBehavior = '';
}

/** Older messages, added above the ones shown (keeps the scroll position). */
async function loadEarlier() {
  if (!state.firstLoaded || state.firstLoaded <= state.firstId) return false;
  const thread = $('#thread');
  const { messages } = await api(`api/messages?space=${state.space}&before=${state.firstLoaded}`);
  if (!messages.length) { state.firstId = state.firstLoaded; earlierButton(); return false; }
  const h = thread.scrollHeight, top = thread.scrollTop;
  const anchor = thread.querySelector('.msg[data-id], .trigger, .jobcard');
  const frag = document.createDocumentFragment();
  for (const m of messages) frag.append(renderMessage(m));
  thread.insertBefore(frag, $('#earlier')?.nextSibling || anchor);
  state.firstLoaded = messages[0].id;
  earlierButton(); markLast();
  thread.style.scrollBehavior = 'auto'; thread.scrollTop = top + thread.scrollHeight - h; thread.style.scrollBehavior = '';
  return true;
}
function earlierButton() {
  const more = state.firstLoaded && state.firstId && state.firstLoaded > state.firstId;
  let b = $('#earlier');
  if (!more) { b?.remove(); return; }
  if (!b) {
    b = document.createElement('button'); b.id = 'earlier'; b.type = 'button'; b.className = 'btn small btn-quiet earlier'; b.textContent = 'Show earlier messages';
    b.onclick = () => loadEarlier().catch(e => toast(e.message));
  }
  $('#thread').prepend(b);
}

/** Scroll to a message, loading older ones if needed, and highlight it. */
async function jumpTo(id) {
  for (let i = 0; i < 100 && !$(`#thread [data-id="${id}"]`); i++) if (!(await loadEarlier())) break;
  const el = $(`#thread [data-id="${id}"]`);
  if (!el) return toast('That message is no longer in the conversation.');
  el.scrollIntoView({ block: 'center' });
  el.classList.remove('flash'); void el.offsetWidth; el.classList.add('flash');
}

function notifyBrowser(m) {
  if (!('Notification' in window) || Notification.permission !== 'granted' || !document.hidden) return;
  try { new Notification(state.status?.name || 'Talixio', { body: m.content.slice(0, 180), icon: 'icon.svg', tag: 'talixio-' + m.id }); } catch {}
}

async function poll() {
  if (!state.sending && state.status?.pending_approvals !== undefined) loadApprovals();
  if (typeof abVisible === 'function' && abVisible()) abRefresh().catch(() => {});
  if (!document.hidden && Date.now() - (state.statusAt || 0) > 30000) refreshStatus(); // new notifications, worker state
  if (state.sending || document.hidden && !('Notification' in window && Notification.permission === 'granted')) return;
  try {
    const looking = !document.hidden && location.hash.split('/')[0] !== '#' && $('#view-chat').hidden === false;
    const d = await api(`api/messages?space=${state.space}&after=${state.lastId}${looking ? '&read=1' : ''}`);
    appendMessages(d.messages, true); showOtherUnread(d.unread);
  } catch {}
}

const TOOL_LABEL = (name, input = {}) => {
  const host = u => { try { return new URL(u).host; } catch { return 'a page'; } };
  return ({
    web_search: `Searching the web${input.query ? ': ' + input.query : ''}`, WebSearch: `Searching the web${input.query ? ': ' + input.query : ''}`,
    fetch_url: `Reading ${host(input.url)}`, WebFetch: `Reading ${host(input.url)}`, Read: 'Looking at the image',
    search_memory: 'Searching past conversations', memory_read: 'Reading memory', memory_append: 'Saving to memory', memory_replace: 'Updating memory',
    schedule_task: 'Scheduling', list_tasks: 'Checking scheduled tasks', cancel_task: 'Cancelling a task',
    delegate: `Starting a background job${input.title ? ': ' + input.title : ''}`, list_jobs: 'Checking jobs', cancel_job: 'Cancelling a job', archive_job: 'Archiving jobs', schedule_job: 'Scheduling a job',
    usage_report: 'Checking spending', file_read: 'Reading the attachment',
    skill_read: `Following a skill${input.name ? ': ' + input.name : ''}`, skill_save: 'Saving a skill', skill_delete: 'Removing a skill',
    calendar_events: 'Checking your calendar', calendar_add: 'Preparing a calendar event', mail_list: 'Looking through your email',
    mail_read: 'Reading an email', mail_draft: 'Writing a draft', mail_send: 'Preparing an email',
    browser_open: `Opening ${host(input.url)}`, browser_read: 'Reading the page', browser_click: 'Clicking', browser_type: 'Typing',
    browser_select: 'Choosing an option', browser_back: 'Going back', browser_screenshot: 'Looking at the page',
  })[name] || `Using ${name.replace(/_/g, ' ')}`;
};
// ---- spaces: separate conversations ----
state.space = 0; state.spaces = [];
const spaceOf = id => state.spaces.find(x => x.id === id) || state.spaces[0] || { id: 0, name: 'General', slug: 'general', folder: '', color: '' };
async function loadSpaces() {
  try { const d = await api('api/spaces'); state.spaces = d.spaces; state.spaceColors = d.colors; } catch { state.spaces = state.spaces.length ? state.spaces : [{ id: 0, name: 'General', slug: 'general', folder: '', color: '', unread: 0 }]; }
  renderSpaceHead();
}
/** The composer's hint: the attached document to ask about, or the space and its confidentiality. */
function inputPlaceholder() {
  const sp = spaceOf(state.space), lvl = levelOf(sp);
  const doc = state.pending.length === 1 && state.pending[0].id ? state.pending[0].info.name : '';
  $('#input').placeholder = doc ? t('Ask about {a}…', { a: doc }) : lvl === 'secret' ? t('Secret · nothing leaves the server')
    : lvl === 'confidential' ? t('Confidential · only the AI model receives your messages')
    : !sp.id ? t('Message {a}…', { a: state.status?.name || 'Talixio' }) : t('Message in {a}…', { a: sp.name });
}
function renderSpaceHead() {
  const sp = spaceOf(state.space), general = !sp.id;
  $('#chat-title').textContent = general ? (state.status?.name || 'Talixio') : sp.name;
  const lvl = levelOf(sp);
  inputPlaceholder();
  const pb = $('#privacy-badge'); pb.className = 'privacy-badge ' + lvl;
  pb.querySelector('span').textContent = lvl === 'internal' ? '' : LEVELS[lvl].label;
  pb.title = t('Confidentiality: {level}', { level: t(LEVELS[lvl].label) }); pb.setAttribute('aria-label', pb.title);
  $('#composer').dataset.level = lvl; autosize(); // its border is thicker in a Confidential or Secret space
  document.title = general ? (state.status?.name || 'Talixio') : `${sp.name} · ${state.status?.name || 'Talixio'}`;
  applyTint();
  $('#archived-note').hidden = !sp?.archived;
  $('#archived-restore').onclick = async () => {
    try { await post(`api/spaces/${sp.id}`, { ...sp, archived: false }); await loadSpaces(); renderSpaceHead(); toast('Space restored.'); } catch (err) { toast(err.message); }
  };
  showOtherUnread(state.spaces.filter(x => x.id !== state.space).reduce((a, x) => a + (x.unread || 0), 0));
  renderRailSpace();
}
/** The space switch lifted to the top of the rail: the current space's dot (its own colour) and name, reachable from any view. */
function renderRailSpace() {
  const btn = $('#rail-space-btn'); if (!btn) return;
  const sp = spaceOf(state.space), general = !sp.id;
  btn.querySelector('.space-dot').style.background = general ? 'var(--brand)' : (sp.color || 'var(--muted-foreground)');
  const name = btn.querySelector('.rail-space-name');
  name.textContent = general ? 'General' : sp.name;
  name.classList.toggle('no-i18n', !general); // a space's own name is user content; "General" stays translatable
}
function showOtherUnread(n) { const b = $('#space-unread'); b.hidden = !n; b.textContent = n > 99 ? '99+' : n; b.title = n ? `${n} new answer(s) in other spaces` : ''; }
async function switchSpace(id, opts = {}) {
  state.space = id;
  try { localStorage.setItem(LSK + 'talixio.space', String(id)); } catch {}
  const sp = spaceOf(id);
  if (!opts.keepHash && location.hash.split('/')[0] === '#chat') history.replaceState(null, '', id ? `#chat/${sp.slug}` : '#chat');
  renderSpaceHead();
  state.lastId = 0; state.firstLoaded = 0; $('#thread').innerHTML = '';
  $('#input').value = ''; state.pending = []; renderPending(); autosize();
  const first = await api(`api/messages?space=${id}&read=1`);
  state.firstId = first.first_id;
  appendMessages(first.messages);
  restoreDraft();
  drainOutbox(); // messages that waited in line in this space
  const s = state.spaces.find(x => x.id === id); if (s) s.unread = 0;
  showOtherUnread(first.unread);
}
/** Both space switches (chat topbar + top of rail) share one builder and one close path, so they steer the
 *  same spaces through the same switchSpace — no second switch logic. */
function closeSpaceMenus() {
  for (const [b, m] of [['#space-btn', '#space-menu'], ['#rail-space-btn', '#rail-space-menu']]) {
    const menu = $(m); if (menu) menu.hidden = true;
    $(b)?.setAttribute('aria-expanded', 'false');
  }
}
function buildSpaceMenu(menu) {
  const active = state.spaces.filter(x => !x.archived), archived = state.spaces.filter(x => x.archived);
  const item = x => `<button class="space-item${x.id === state.space ? ' current' : ''}" role="menuitem" type="button" data-id="${x.id}">
      <i style="background:${esc(x.color || 'var(--muted-foreground)')}"></i><span class="name">${esc(x.id ? x.name : 'General')}${x.folder ? ` <span class="folder">${esc(x.folder)}</span>` : ''}</span>${x.unread ? `<span class="badge">${x.unread}</span>` : ''}</button>`;
  menu.innerHTML = active.map(item).join('')
    + '<hr>' + (state.space ? '<button class="space-item" type="button" data-act="edit">Edit this space…</button>'
      : `<label class="space-item gen-tier">${esc(t('Model for General'))} ${tierSelect(spaceOf(0)?.tier || 'standard', t('Model for General'))}</label>`
        + (state.aiAccounts?.length ? `<label class="space-item gen-tier gen-account">${esc(t('AI account'))} <select class="tier-select small" aria-label="${esc(t('AI account'))}">${accountOptions(spaceOf(0)?.account || '')}</select></label>` : ''))
    + '<button class="space-item" type="button" data-act="new">+ New space</button>'
    + '<button class="space-item" type="button" data-act="import">Import a space…</button>'
    + (archived.length ? `<details><summary class="muted small" style="padding:6px 10px">Archived (${archived.length})</summary>${archived.map(item).join('')}</details>` : '');
  menu.querySelectorAll('[data-id]').forEach(b => b.onclick = () => { closeSpaceMenus(); switchSpace(+b.dataset.id); });
  menu.querySelector('[data-act=new]').onclick = () => { closeSpaceMenus(); openSpaceEditor(null); };
  menu.querySelector('[data-act=import]').onclick = () => { closeSpaceMenus(); $('#space-import').value = ''; $('#space-import').click(); };
  menu.querySelector('[data-act=edit]')?.addEventListener('click', () => { closeSpaceMenus(); openSpaceEditor(spaceOf(state.space)); });
  menu.querySelector('.gen-tier')?.addEventListener('click', e => e.stopPropagation());
  menu.querySelector('.gen-account select')?.addEventListener('change', async e => {
    try { await post('api/spaces/0/account', { account: e.target.value }); await loadSpaces(); toast(t('General now uses {account}.', { account: accountName(e.target.value) })); }
    catch (err) { toast(err.message); }
  });
  menu.querySelector('.gen-tier:not(.gen-account) select')?.addEventListener('change', async e => {
    try { await post('api/spaces/0/tier', { tier: e.target.value }); await loadSpaces(); toast(t('General now answers with the {tier} model.', { tier: t(e.target.value) })); }
    catch (err) { toast(err.message); }
  });
}
async function toggleSpaceMenu(btn, menu) {
  if (!menu.hidden) { closeSpaceMenus(); return; }
  closeSpaceMenus();
  await Promise.all([loadSpaces(), loadAiAccounts()]);
  buildSpaceMenu(menu);
  menu.hidden = false; btn.setAttribute('aria-expanded', 'true');
}
$('#space-btn').onclick = e => { e.stopPropagation(); toggleSpaceMenu($('#space-btn'), $('#space-menu')); };
$('#rail-space-btn').onclick = e => { e.stopPropagation(); toggleSpaceMenu($('#rail-space-btn'), $('#rail-space-menu')); };
/** The AI accounts a space can use (Settings → AI model); quietly empty when they cannot be read. */
async function loadAiAccounts() {
  try { state.aiAccounts = (await api('api/accounts')).accounts; } catch { state.aiAccounts ||= []; }
  return state.aiAccounts;
}
const accountName = id => id ? (state.aiAccounts || []).find(a => a.id === id)?.name || id : t('the main settings');
function accountOptions(current) {
  return `<option value="">${esc(t('Main settings'))}</option>` + (state.aiAccounts || []).map(a =>
    `<option class="no-i18n" value="${esc(a.id)}"${a.id === current ? ' selected' : ''}>${esc(a.name)} · ${esc(t(a.label))}</option>`).join('');
}
document.addEventListener('click', e => { if (!e.target.closest('.space-head') && !e.target.closest('.rail-space-head')) closeSpaceMenus(); });
document.addEventListener('keydown', e => { // Escape closes an open space switch and returns focus to its button
  if (e.key !== 'Escape') return;
  for (const [b, m] of [['#space-btn', '#space-menu'], ['#rail-space-btn', '#rail-space-menu']]) {
    if (!$(m)?.hidden) { closeSpaceMenus(); $(b)?.focus(); }
  }
});

/** One line of a space's history: "archived 10/10 14:02 (app)". */
function spaceEvent(e) {
  const what = { created: t('space created'), renamed: t('renamed (was {name})', { name: e.detail || '' }), archived: t('archived'), restored: t('restored'),
    privacy: t('confidentiality: {level}', { level: t(LEVELS[e.detail]?.label || e.detail || '') }), folder: t('folder: {folder}', { folder: e.detail || '/' }),
    account: t('AI account: {name}', { name: e.detail === 'main settings' ? t('the main settings') : e.detail || '' }),
    moved: t('moved from {name}', { name: e.detail || '' }) }[e.what] || e.what;
  return `${what} ${new Date(e.ts * 1000).toLocaleString([], { dateStyle: 'short', timeStyle: 'short' })} (${e.by === 'assistant' ? t('by the assistant') : t('in the app')})`;
}

/** The fleet-orchestrator connect/bootstrap panel in the space editor. The binding is one per assistant (shared by
 * every space); each space governs separately whether it may dispatch (shown by paintLevel). */
async function openSpaceEditor(sp, prefill = {}) {
  const d = $('#space-dialog'), editing = !!(sp && sp.id);
  if (!state.spaceColors) await loadSpaces();
  $('#space-dialog-title').textContent = editing ? `Edit “${sp.name}”` : 'New space';
  $('#sp-name').value = editing ? sp.name : (prefill.name || '');
  $('#sp-folder').value = editing ? sp.folder : (prefill.folder || '');
  folderPicker($('#sp-folder'));
  $('#sp-tier').value = editing ? sp.tier : 'standard';
  await loadAiAccounts();
  $('#sp-account').innerHTML = accountOptions(editing ? sp.account || '' : '');
  $('#sp-account-row').hidden = !state.aiAccounts.length && !(editing && sp.account);
  $('#sp-hub-row').hidden = !state.status?.fleet;
  $('#sp-hub-pull').checked = !!(editing && sp.hub_pull);
  $('#sp-hub-contribute').checked = !!(editing && sp.hub_contribute);
  $('#sp-code').value = editing ? (sp.code || '') : '';
  $('#sp-instructions').value = editing ? sp.instructions : '';
  $('#sp-notes').value = editing ? sp.notes : ''; $('#sp-notes').closest('form').querySelector('label[for=sp-notes]').hidden = $('#sp-notes').hidden = !editing;
  let color = editing && sp.color ? sp.color : state.spaceColors[state.spaces.length % state.spaceColors.length];
  const paint = () => { $('#sp-colors').innerHTML = state.spaceColors.map(c => `<button type="button" class="swatch" role="radio" aria-checked="${c === color}" aria-label="${c}" style="background:${c}" data-c="${c}"></button>`).join('');
    $('#sp-colors').querySelectorAll('.swatch').forEach(b => b.onclick = () => { color = b.dataset.c; paint(); }); };
  paint();
  let level = editing ? levelOf(sp) : 'internal';
  const paintLevel = () => {
    $('#sp-privacy').innerHTML = Object.entries(LEVELS).map(([k, v]) => `<button type="button" class="lvl-card ${k}" role="radio" aria-checked="${k === level}" data-l="${k}">${SHIELD_SVG}<span class="lvl-text"><b>${v.label}</b><small>${v.text}</small></span></button>`).join('');
    $('#sp-privacy').querySelectorAll('[data-l]').forEach(b => b.onclick = () => { level = b.dataset.l; paintLevel(); });
  };
  paintLevel();
  $('#sp-archive').hidden = $('#sp-delete').hidden = $('#sp-move').hidden = !editing;
  $('#sp-move').onclick = () => { d.close(); openMoveDialog(sp); };
  $('#sp-archive').textContent = editing && sp.archived ? t('Restore') : t('Archive'); $('#sp-archive').dataset.confirm = '';
  const hist = editing ? (sp.history || []) : [];
  $('#sp-history').hidden = !hist.length;
  $('#sp-history').textContent = hist.length ? t('History') + ' : ' + hist.slice(0, 4).map(spaceEvent).join(' · ') : '';
  $('#sp-delete').dataset.confirm = ''; $('#sp-delete').textContent = 'Delete';
  $('#sp-cancel').onclick = () => d.close();
  $('#space-form').onsubmit = async e => {
    e.preventDefault();
    const body = { name: $('#sp-name').value, folder: $('#sp-folder').value, tier: $('#sp-tier').value, color, instructions: $('#sp-instructions').value, code: $('#sp-code').value, privacy: level };
    if (editing) body.notes = $('#sp-notes').value;
    if (!$('#sp-account-row').hidden) body.account = $('#sp-account').value;
    try {
      const { space } = await post(editing ? `api/spaces/${sp.id}` : 'api/spaces', body);
      if (!$('#sp-hub-row').hidden) {
        const pull = $('#sp-hub-pull').checked, contribute = $('#sp-hub-contribute').checked;
        if (pull !== !!(editing && sp.hub_pull) || contribute !== !!(editing && sp.hub_contribute))
          await post(`api/spaces/${space.id}/hub`, { pull, contribute });
      }
      d.close(); await loadSpaces(); toast(editing ? 'Space saved.' : `Space “${space.name}” created.`);
      if (!editing || location.hash.startsWith('#chat')) { if (location.hash.split('/')[0] !== '#chat') location.hash = '#chat'; await switchSpace(space.id); }
    } catch (err) { toast(err.message); }
  };
  $('#sp-archive').onclick = async e => {
    const b = e.currentTarget;
    if (!sp.archived && b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = t('Archive it? It leaves the list'); return; }
    try { await post(`api/spaces/${sp.id}`, { ...sp, archived: !sp.archived }); d.close(); await loadSpaces(); if (!sp.archived) await switchSpace(0); toast(sp.archived ? 'Space restored.' : 'Space archived: its conversation is kept.'); }
    catch (err) { toast(err.message); }
  };
  $('#sp-delete').onclick = async e => {
    const b = e.currentTarget;
    if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = 'Delete its conversation?'; return; }
    try { await post(`api/spaces/${sp.id}/delete`); d.close(); await loadSpaces(); await switchSpace(0); toast('Space deleted. Its documents are still in the library.'); }
    catch (err) { toast(err.message); }
  };
  loadFolderList();
  d.showModal();
  if (prefill.privacy) $('#sp-privacy').scrollIntoView({ block: 'center' }); else $('#sp-name').focus();
}

/** A space's package (.zip): everything about it, for another assistant. */
async function spacePackage(id) {
  const res = await fetch(`api/spaces/${id}/export`, { credentials: 'same-origin', headers: { 'X-Talixio': '1' } });
  if (res.status === 401) { showLogin(); throw new Error(t('Please sign in.')); }
  if (!res.ok) { const data = await res.json().catch(() => ({})); throw new Error(t(data.error || `Request failed (${res.status})`)); }
  const name = (res.headers.get('Content-Disposition') || '').match(/filename="?([^";]+)/)?.[1] || `space-${id}.zip`;
  return { blob: await res.blob(), name };
}
function saveBlob({ blob, name }) {
  const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = name;
  document.body.append(a); a.click(); a.remove(); setTimeout(() => URL.revokeObjectURL(a.href), 60000);
}

/** Move a space to another of the person's assistants (sent from this page), or by a downloaded package. */
function openMoveDialog(sp) {
  const d = $('#move-dialog'), list = state.assistants || [];
  let pkg = null, done = false;
  const say = (msg, bad = false) => { $('#move-state').textContent = msg; $('#move-state').classList.toggle('danger', bad); };
  $('#move-title').textContent = t('Move “{name}”', { name: sp.name });
  $('#move-to').innerHTML = list.map(a => `<option class="no-i18n" value="${esc(a.id)}">${esc(a.name)}</option>`).join('');
  $('#move-to-row').hidden = $('#move-go').hidden = !list.length;
  $('#move-help').hidden = !!list.length;
  $('#move-open').hidden = $('#move-remove').hidden = true; $('#move-download').hidden = false; $('#move-go').disabled = false;
  $('#move-remove').dataset.confirm = ''; $('#move-remove').textContent = t('Remove it here');
  $('#move-close').textContent = t('Cancel');
  say('');
  const pack = async () => pkg ||= await spacePackage(sp.id);
  const finished = async () => {
    done = true;
    $('#move-go').hidden = $('#move-download').hidden = $('#move-remove').hidden = true; $('#move-to-row').hidden = true;
    $('#move-close').textContent = t('Close');
    await loadSpaces(); if (state.space === sp.id) await switchSpace(0);
  };
  $('#move-download').onclick = async () => {
    try { say(t('Packing the space…')); saveBlob(await pack()); say(t('Downloaded. Import it in the other assistant, then remove it here.')); $('#move-remove').hidden = false; }
    catch (err) { say(err.message, true); }
  };
  $('#move-remove').onclick = async e => {
    const b = e.currentTarget;
    if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = t('Is it in the other assistant? Remove it here'); return; }
    try { await post(`api/spaces/${sp.id}/moved`); await finished(); say(t('Removed here. Its folder is in the trash.')); }
    catch (err) { say(err.message, true); }
  };
  $('#move-form').onsubmit = async e => {
    e.preventDefault();
    const to = $('#move-to').value, name = list.find(a => a.id === to)?.name || to;
    $('#move-go').disabled = true;
    let got;
    try {
      say(t('Packing the space…')); await pack();
      say(t('Sending it to {name}…', { name }));
      const tk = await post(`api/spaces/${sp.id}/move-ticket`, { to });
      let res;
      try { res = await fetch(tk.url + '?t=' + encodeURIComponent(tk.t), { method: 'POST', headers: { 'X-Talixio': '1', 'Content-Type': 'application/zip' }, body: pkg.blob }); }
      catch { throw new Error(t('{name} could not be reached from this page. Download the package and import it there instead.', { name })); }
      const data = await res.json().catch(() => ({}));
      if (!res.ok) throw new Error(t(data.error || `Request failed (${res.status})`));
      got = data.space;
    } catch (err) { say(err.message, true); $('#move-go').disabled = false; $('#move-download').hidden = false; return; }
    try { await post(`api/spaces/${sp.id}/moved`); }
    catch (err) { await loadSpaces(); say(t('It is now in {name}, but could not be removed here: {error}. Delete it here yourself.', { name, error: err.message }), true); $('#move-go').hidden = true; return; }
    await finished();
    const m = got.moved || {};
    say(t('Moved to {name} as “{space}”: {messages} messages, {tasks} tasks, {files} documents.', { name, space: got.name, messages: m.messages || 0, tasks: m.tasks || 0, files: m.files || 0 })
      + (m.code_changed ? ' ' + t('Its task code is now {code} (the old codes still work there).', { code: got.code }) : '')
      + (m.folder_changed ? ' ' + t('Its folder is {folder}.', { folder: got.folder }) : ''));
    $('#move-open').hidden = false; $('#move-open').onclick = () => openAssistant(to);
  };
  $('#move-close').onclick = () => d.close();
  d.onclose = () => { if (!done) pkg = null; };
  d.showModal();
}
$('#space-import').onchange = async e => {
  const f = e.target.files[0]; if (!f) return;
  toast(t('Importing {name}…', { name: f.name }));
  try {
    const res = await fetch('api/spaces/import', { method: 'POST', credentials: 'same-origin', headers: { 'X-Talixio': '1', 'Content-Type': 'application/zip' }, body: f });
    const data = await res.json().catch(() => ({}));
    if (res.status === 401) { showLogin(); return; }
    if (!res.ok) throw new Error(t(data.error || `Request failed (${res.status})`));
    await loadSpaces(); location.hash = '#chat'; await switchSpace(data.space.id);
    toast(t('Space “{name}” imported: {messages} messages, {tasks} tasks, {files} documents.', { name: data.space.name, messages: data.space.moved?.messages || 0, tasks: data.space.moved?.tasks || 0, files: data.space.moved?.files || 0 }));
  } catch (err) { toast(err.message); }
};

// ---- confidentiality: what leaves the server ----
// the sprite's icons (icons.js); a privacy badge takes the chat bar's shield-check, the level cards and notes the plain shield
const SHIELD_SVG = icon('shield'), BADGE_SVG = icon('shield-check'), CLOUD_SVG = icon('cloud'), SERVER_SVG = icon('server'), LOCK_SVG = icon('lock');
const LEVELS = {
  internal: { label: 'Internal', text: 'As configured: the services in your settings are used normally.' },
  confidential: { label: 'Confidential', text: 'Only a model under business terms reads the content. Transcription and search by meaning stay on the server, the web needs your approval each time, notifications say nothing, shared links need a password and end within 30 days.' },
  secret: { label: 'Secret', text: 'Nothing leaves the server: no model outside, no web, no shared links. The library and tasks still work.' },
};
const levelOf = sp => (sp && LEVELS[sp.privacy]) ? sp.privacy : 'internal';
const PURPOSE = { model: 'answer', vision: 'reading images', transcription: 'transcription', embeddings: 'search by meaning', search: 'web search', web: 'web page',
  notify: 'notification', connector: 'connector', calendar: 'calendar', chat: 'chat app', music: 'music', other: 'other',
  email: 'e-mail', code: 'code session', shell: 'commands', browser: 'browser', // 1.68.3: the ways out that are not Http
  forecast: 'forecast', decision: 'decision', transfer: 'transfer', // S2: the download of a copy from the old server
  dictionary: 'dictionary download', office: 'document editor' }; // 1.96.0: Collabora reads the document opened
const shortService = n => n.replace(/\s*\(.*\)$/, '');
const kchars = n => n >= 1000 ? (n / 1000).toLocaleString(LOCALE, { maximumFractionDigits: 1 }) + 'k' : String(n);
$('#privacy-badge').onclick = () => { if (state.space) openSpaceEditor(spaceOf(state.space), { privacy: true }); else location.hash = '#privacy'; };

/** Under an answer: where it went (pills), and on tap what exactly left the server. */
function traceLine(tr) {
  const names = [...new Set((tr.out || []).map(o => shortService(o.service)))];
  const docs = (tr.docs || []).length, local = (tr.local || []).length, blocked = (tr.blocked || []).length;
  const n = (k1, kn, v) => esc(t(v === 1 ? k1 : kn, { n: v }));
  let pills = names.length ? `<span class="tp out">${CLOUD_SVG}<span class="no-i18n">${esc(names[0])}${names.length > 1 ? ' +' + (names.length - 1) : ''}${docs ? ' · ' + n('1 document', '{n} documents', docs) : ''}</span></span>`
    : '<span class="tp local">' + SERVER_SVG + '<span>Stayed on the server</span></span>';
  if (local) pills += `<span class="tp local">${SERVER_SVG}<span class="no-i18n">${n('1 local', '{n} local', local)}</span></span>`;
  if (blocked) pills += `<span class="tp blocked">${LOCK_SVG}<span class="no-i18n">${n('1 blocked', '{n} blocked', blocked)}</span></span>`;
  return pills;
}
function traceDetail(tr) {
  const sec = (title, cls, rows) => rows.length ? `<div class="td-sec ${cls}"><b>${title}</b><ul>${rows.join('')}</ul></div>` : '';
  return sec('Sent out', 'out', (tr.out || []).map(o => `<li class="no-i18n">${esc(o.service)} <span class="muted">· ${esc(t(PURPOSE[o.purpose] || o.purpose))} · ${esc(t(o.calls === 1 ? '1 request' : '{n} requests', { n: o.calls }))} · ${kchars(o.bytes)} ${esc(t('bytes'))}</span></li>`))
    + sec('Documents given to the model', 'docs', (tr.docs || []).map(d => `<li class="no-i18n">${esc(d.name)} <span class="muted">· ${kchars(d.chars)} ${esc(t('characters'))}</span></li>`))
    + sec('Stayed on the server', 'local', [...new Set(tr.local || [])].map(l => `<li>${esc(l)}</li>`))
    + sec('Blocked', 'blocked', (tr.blocked || []).map(l => `<li>${esc(l)}</li>`));
}

async function loadPrivacy() {
  loadPii(); // pseudonymisation: its own request, so a slow table never holds the page
  const d = await api('api/privacy');
  const L = { local: ['Local', 'Nothing leaves your server.'], business: ['Business', 'Only services under business terms, which do not train on your data, receive anything.'],
    personal: ['Personal', 'Some services may use your data or read it: fine for personal use, not for clients\' data.'] };
  const idx = ['local', 'business', 'personal'].indexOf(d.level);
  $('#pv-level').innerHTML = `<div class="pv-gauge">${['local', 'business', 'personal'].map((k, i) => `<div class="g ${k}${i === idx ? ' on' : ''}"><i></i><span>${L[k][0]}</span></div>`).join('')}</div>
    <h3 class="pv-title">${d.level === 'local' ? 'Level: Local' : d.level === 'business' ? 'Level: Business' : 'Level: Personal'}</h3><p>${L[d.level][1]}</p>
    ${d.issues ? `<p class="muted small">${esc(t(d.issues === 1 ? '1 point to look at below.' : '{n} points to look at below.', { n: d.issues }))}</p>` : ''}`;
  $('#pv-spaces').innerHTML = d.spaces.map(s => `<div class="pv-space"><i class="space-dot" style="background:${esc(s.color || 'var(--muted-foreground)')}"></i><span class="no-i18n">${esc(s.id ? s.name : t('General'))}</span>
      <span class="privacy-badge ${s.level}">${BADGE_SVG}<span>${LEVELS[s.level].label}</span></span>${s.id ? `<button class="btn small btn-quiet" type="button" data-sp="${s.id}">Change</button>` : ''}</div>`).join('');
  $('#pv-spaces').querySelectorAll('[data-sp]').forEach(b => b.onclick = async () => { await loadSpaces(); openSpaceEditor(spaceOf(+b.dataset.sp), { privacy: true }); });
  const locals = d.flows.filter(f => f.status === 'local').map(f => f.name);
  $('#pv-local').innerHTML = ['Library', 'Memory', 'Tasks', ...locals].map(n => `<span>${esc(n)}</span>`).join('');
  const fixBtn = f => f.fix.map((x, i) => `<button class="btn small ${f.status === 'bad' ? 'btn-primary' : ''}" type="button" data-fix="${i}">${esc(x.label)}</button>`).join('');
  $('#pv-flows').innerHTML = d.flows.filter(f => f.status !== 'local').map((f, n) => `<div class="pv-flow ${f.status}" data-n="${n}"><i class="dot"></i><div>
      <b>${esc(f.name)}</b><p>${esc(f.what)}</p><p class="why">${esc(f.why)}</p>
      <div class="row wrap">${fixBtn(f)}${f.terms ? `<a class="small" href="${esc(f.terms)}" target="_blank" rel="noopener">Terms</a>` : ''}</div></div></div>`).join('')
    || '<p class="muted">Nothing leaves your server.</p>';
  const outside = d.flows.filter(f => f.status !== 'local');
  $('#pv-flows').querySelectorAll('[data-fix]').forEach(b => b.onclick = async () => {
    const f = outside[+b.closest('[data-n]').dataset.n], x = f.fix[+b.dataset.fix];
    if (x.href === '#library/recent') { location.hash = '#library'; setTimeout(() => showLibRecent(), 300); return; }
    if (x.href === '#library/shares') { location.hash = '#library'; setTimeout(() => openSharesManager(), 300); return; }
    if (x.href) { location.hash = x.href.split('/')[0]; return; }
    try { await post('api/settings', { changes: x.set }); toast('Saved.'); loadPrivacy(); } catch (e) { toast(e.message); }
  });
  // the backup says its real state: failed (with why), late, not run yet (audit Q15)
  const secState = s => s.state === 'failed' ? t('Last backup failed: {e}', { e: s.error || '' }) : s.state === 'late' ? t('No backup for more than two days')
    : s.state === 'never' ? t('Not run yet') : s.ok ? t('Active') : t('Not set up');
  $('#pv-security').innerHTML = d.security.map(s => `<div class="pv-sec ${s.ok ? 'ok' : 'warn'}"><i class="dot"></i><span>${esc(s.label)}</span><span class="muted small${s.state === 'failed' ? ' no-i18n' : ''}">${esc(secState(s))}</span></div>`).join('');
  const j = d.journal, max = Math.max(1, ...j.today.map(r => +r.calls));
  const names = Object.fromEntries(d.spaces.map(s => [s.id, s.id ? s.name : t('General')]));
  const req = v => esc(t(+v === 1 ? '1 request' : '{n} requests', { n: v })), blk = v => esc(t(+v === 1 ? '1 blocked' : '{n} blocked', { n: v }));
  $('#pv-journal').innerHTML = `<h4>Today</h4>` + (j.today.length ? `<div class="pv-bars">${j.today.map(r => `<span class="no-i18n">${esc(shortService(r.name))} <span class="muted small">· ${esc(t(PURPOSE[r.purpose] || r.purpose))}</span></span>
      <i style="--w:${Math.max(4, Math.round(100 * r.calls / max))}%" class="${+r.blocked ? 'blocked' : ''}"></i><span class="no-i18n">${r.calls}${+r.blocked ? ` <span class="muted small">(${blk(r.blocked)})</span>` : ''}</span>`).join('')}</div>` : '<p class="muted small">Nothing went out today.</p>')
    + (j.spaces.length ? `<h4>Last 7 days, per space</h4><ul class="pv-perspace no-i18n">${j.spaces.map(s => `<li>${esc(names[s.space] || '#' + s.space)} <span class="muted small">· ${req(s.calls)}${+s.blocked ? ' · ' + blk(s.blocked) : ''}</span></li>`).join('')}</ul>` : '')
    // 1.71.0: the addresses the Europe lock would refuse in enforce mode (observe notes them), each with a way to allow it
    + ((d.eu_would || []).length ? `<h4>${esc(t('Would be refused by the Europe lock'))}</h4><p class="muted small">${esc(t(d.eu_lock?.mode === 'enforce'
        ? 'Not known to be in Europe: the lock refuses them. Allow an address you know is in Europe.' : 'Not known to be in Europe: they went out (observe mode), refusing them is one setting away. Allow an address you know is in Europe.'))}</p>
      <ul class="pv-eu">${d.eu_would.map(h => `<li><span class="no-i18n">${esc(h.host)}</span> <span class="muted small no-i18n">· ${esc(h.purposes.map(p => t(PURPOSE[p] || p)).join(', '))} · ${req(h.calls)}</span>
        ${d.eu_lock?.locked ? `<span class="muted small">${esc(t('Ask your administrator to allow this address'))}</span>` // the admin set the lock (1.72.0)
          : `<button class="btn small btn-quiet" type="button" data-eu-allow="${esc(h.host)}">${esc(t('Allow this host'))}</button>`}</li>`).join('')}</ul>` : '');
  $('#pv-journal').querySelectorAll('[data-eu-allow]').forEach(b => b.onclick = async () => {
    try { await post('api/privacy/eu-allow', { host: b.dataset.euAllow }); toast(t('Allowed: {host}', { host: b.dataset.euAllow })); loadPrivacy(); } catch (e) { toast(e.message); }
  });
  if (location.hash === '#privacy/masked') $('#pv-pii')?.scrollIntoView({ block: 'start' }); // the masked values, from Settings or the account menu (1.67.2)
  asstLoaded('privacy', { level: L[d.level][0], spaces: d.spaces.length, issues: d.issues || 0, security: d.security.filter(s => !s.ok).length,
    today: j.today.reduce((a, r) => a + +r.calls, 0) });
}

// ---- pseudonymisation (1.65.0): masked personal data, docs/design/pseudonymisation.md ----
const PII_TYPES = { PERSON: 'Person', ORG: 'Company', EMAIL: 'Email', PHONE: 'Phone', IBAN: 'IBAN', CARD: 'Card number', NIR: 'Social security number', SIRET: 'SIREN / SIRET', ADDRESS: 'Address', PROJECT: 'Project', OTHER: 'Other value' };
const PII_POLICIES = [['default', 'Default'], ['send', 'Always send'], ['mask', 'Always mask'], ['ignore', 'Not personal data']];
const piiTypeSelect = (sel = 'PERSON', id = '') => `<select${id ? ` id="${id}"` : ''} class="pii-type" aria-label="Type">${Object.entries(PII_TYPES).map(([k, l]) => `<option value="${k}"${k === sel ? ' selected' : ''}>${esc(t(l))}</option>`).join('')}</select>`;
const piiPolicySelect = (id, p) => `<select class="pii-policy small ${p === 'send' || p === 'ignore' ? 's' : 'm'}" data-entity="${id}" aria-label="For the models">${PII_POLICIES.map(([k, l]) => `<option value="${k}"${k === p ? ' selected' : ''}>${esc(t(l))}</option>`).join('')}</select>`;
const piiProgress = p => !p ? '' : p.doing && !p.left && p.rows_left ? (p.doing === 'masking' ? t('Masking the conversation and the activity log: {n} left', { n: p.rows_left })
    : t('Restoring the conversation and the activity log: {n} left', { n: p.rows_left }))
  : p.doing === 'masking' ? t('Masking: {done} / {total} documents', { done: p.total - p.left, total: p.total })
  : p.doing === 'restoring' ? t('Restoring the real values: {done} / {total} documents', { done: p.total - p.left, total: p.total })
  : p.on ? t('Every document is masked ({total}).', { total: p.total }) : t('Off: documents hold their real values.');
const piiPolicies = root => root.querySelectorAll('.pii-policy').forEach(s => s.onchange = async () => {
  try { await post(`api/pii/${s.dataset.entity}/policy`, { policy: s.value }); s.className = `pii-policy ${s.value === 'send' || s.value === 'ignore' ? 's' : 'm'}`; toast('Saved.'); }
  catch (e) { toast(e.message); }
});
let piiTimer = null;
async function loadPii() {
  const box = $('#pv-pii'); if (!box) return;
  const q = $('#pii-q')?.value || '', type = $('#pii-filter')?.value || '';
  const st = loadPii.st ||= { letter: '', sort: 'recent', page: 0 }, per = 50; // 1.67.3: a page at a time, by letter
  let d;
  try { d = await api(`api/pii?q=${encodeURIComponent(q)}&type=${encodeURIComponent(type)}&letter=${encodeURIComponent(st.letter)}&sort=${st.sort}&limit=${per}&offset=${st.page * per}`); } catch (e) { box.innerHTML = `<p class="muted">${esc(e.message)}</p>`; return; }
  const p = d.progress, c = d.counts || {};
  const n = k => k.reduce((s, x) => s + (c[x] || 0), 0);
  if (!box.dataset.built) {
    box.dataset.built = '1';
    box.innerHTML = `<div class="row pii-switch"><div class="spacer"><b>Mask personal data</b>
        <p class="muted small">Names, e-mails, phones, IBANs, identification numbers… are replaced by markers (PERSON_12) in what Talixio stores and in everything sent to a model. You always see the real values; a model on this server reads them as they are. Turning it off puts the real values back everywhere.</p></div>
        <label class="pii-toggle"><input type="checkbox" id="pii-on"> <span>On</span></label></div>
      <div class="row pii-progress"><div class="pii-bar"><i id="pii-bar"></i></div><span id="pii-state" class="muted small"></span></div>
      <div id="pii-stats" class="pii-stats"></div>
      <div class="row wrap pii-tools"><input id="pii-q" type="search" placeholder="Search a value" aria-label="Search a value">
        <select id="pii-filter" aria-label="Type"><option value="">All types</option>${Object.entries(PII_TYPES).map(([k, l]) => `<option value="${k}">${esc(t(l))}</option>`).join('')}</select>
        <select id="pii-sort" aria-label="Order"><option value="recent">Most recent first</option><option value="alpha">A to Z</option></select>
        <button id="pii-add-open" class="btn small" type="button">+ Add</button></div>
      <div id="pii-letters" class="pii-letters" role="group" aria-label="First letter"></div>
      <form id="pii-add" class="row wrap pii-add" hidden><input id="pii-add-text" required placeholder="A name, a project, a word to mask everywhere" aria-label="Value to mask">${piiTypeSelect('PERSON', 'pii-add-type')}<button class="btn small btn-primary" type="submit">Mask</button></form>
      <p class="muted small">A value that is not personal (a common word, a product): choose “Not personal data” in the last column. It is put back everywhere and no longer masked.</p>
      <div id="pii-merge-bar" class="row wrap pii-merge-bar" hidden><span id="pii-merge-text" class="small"></span><button id="pii-merge-cancel" class="btn small btn-quiet" type="button">Cancel</button></div>
      <div class="table-wrap"><table id="pii-table" class="pii-table"><thead><tr><th>Real value</th><th>Type</th><th>Marker</th><th>Other forms</th><th>Docs</th><th>Source</th><th>For the models</th><th>Merge</th></tr></thead><tbody></tbody></table></div>
      <div id="pii-pager" class="row pii-pager" hidden><button id="pii-prev" class="btn small" type="button" aria-label="Previous page">‹</button>
        <span id="pii-page" class="muted small"></span><button id="pii-next" class="btn small" type="button" aria-label="Next page">›</button></div>
      <p id="pii-empty" class="muted small" hidden>No masked value yet: they appear as documents are read.</p>
      <details class="pii-never"><summary>Never mask</summary><p class="muted small">One per line: words that look like names but are not (products, places). Built-in: Claude Code, Talixio, Mistral…</p>
        <textarea id="pii-never" rows="4" class="no-i18n"></textarea><div class="row"><button id="pii-never-save" class="btn small" type="button">Save</button></div></details>
      <div class="row"><button id="pii-forget" class="btn small btn-quiet" type="button" hidden>Forget the masked values</button></div>`;
    $('#pii-on').onchange = async e => {
      try { await post('api/pii/switch', { on: e.target.checked }); toast(e.target.checked ? 'Masking personal data: documents are masked in the background.' : 'Masking off: the real values are put back in the background.'); loadPii(); }
      catch (err) { e.target.checked = !e.target.checked; toast(err.message); }
    };
    $('#pii-q').oninput = () => { clearTimeout(piiTimer); piiTimer = setTimeout(() => { st.page = 0; loadPii(); }, 250); };
    $('#pii-filter').onchange = () => { st.page = 0; loadPii(); };
    $('#pii-sort').onchange = e => { st.sort = e.target.value; st.page = 0; loadPii(); };
    $('#pii-letters').onclick = e => { const b = e.target.closest('[data-l]'); if (!b || b.disabled) return; st.letter = b.dataset.l; st.page = 0; loadPii(); };
    $('#pii-prev').onclick = () => { st.page = Math.max(0, st.page - 1); loadPii(); };
    $('#pii-next').onclick = () => { st.page++; loadPii(); };
    $('#pii-add-open').onclick = () => { $('#pii-add').hidden = !$('#pii-add').hidden; if (!$('#pii-add').hidden) $('#pii-add-text').focus(); };
    $('#pii-add').onsubmit = async e => {
      e.preventDefault();
      try { await post('api/pii/add', { text: $('#pii-add-text').value, type: $('#pii-add-type').value }); $('#pii-add-text').value = ''; toast('Masked everywhere: the documents that hold it are redone in the background.'); loadPii(); }
      catch (err) { toast(err.message); }
    };
    $('#pii-never-save').onclick = async () => {
      try { await post('api/pii/never', { words: $('#pii-never').value.split('\n') }); toast('Saved.'); loadPii(); } catch (e) { toast(e.message); }
    };
    $('#pii-merge-cancel').onclick = () => { st.merge = null; loadPii(); };
    // phase 2: two values that are one (two markers for the same person): the first one chosen is merged into the second
    $('#pii-table').addEventListener('click', async e => {
      const b = e.target.closest('[data-merge]'); if (!b) return;
      const r = { id: +b.dataset.merge, label: b.dataset.label };
      if (!st.merge) { st.merge = r; loadPii(); return; }
      if (st.merge.id === r.id) { st.merge = null; loadPii(); return; }
      if (!confirm(t('Merge “{a}” into “{b}”? They become one value with one marker; the texts that hold them are rewritten.', { a: st.merge.label, b: r.label }))) return;
      try { await post(`api/pii/${st.merge.id}/merge`, { into: r.id }); st.merge = null; toast('Merged.'); loadPii(); } catch (err) { toast(err.message); }
    });
    $('#pii-forget').onclick = async () => {
      if (!confirm(t('Forget every masked value and the choices made for them? Turning masking on again starts from nothing.'))) return;
      try { await post('api/pii/forget', {}); toast('Forgotten.'); loadPii(); } catch (e) { toast(e.message); }
    };
  }
  $('#pii-on').checked = p.on; $('#pii-on').disabled = p.forced;
  $('#pii-bar').style.width = (p.total ? Math.round(100 * (p.total - p.left) / p.total) : 100) + '%';
  $('#pii-state').textContent = piiProgress(p) + (p.forced ? ' ' + t('(set in the server configuration)') : '');
  $('#pii-stats').innerHTML = [[d.total, 'values'], [n(['PERSON']), 'persons'], [n(['ORG']), 'companies'], [n(['EMAIL', 'PHONE']), 'e-mails, phones'],
    [n(['IBAN', 'CARD', 'NIR', 'SIRET', 'ADDRESS', 'PROJECT', 'OTHER']), 'IBAN, SIRET, addresses…'], [d.sent, 'always sent']].map(([v, l]) => `<div><b class="no-i18n">${v}</b><span class="muted small">${esc(t(l))}</span></div>`).join('');
  const src = { rule: 'rule', manual: 'by hand', document: 'this document only', contacts: 'contacts', dictionary: 'first-name list', model: 'local model' };
  const mg = st.merge;
  $('#pii-merge-bar').hidden = !mg;
  if (mg) $('#pii-merge-text').textContent = t('Merging “{a}”: choose the value it is the same as.', { a: mg.label });
  const mergeBtn = r => `<button class="btn small btn-quiet" type="button" data-merge="${r.id}" data-label="${esc(r.label)}">${esc(t(!mg ? 'Merge…' : mg.id === r.id ? 'Cancel' : 'Same as this one'))}</button>`;
  $('#pii-table tbody').innerHTML = d.items.map(r => `<tr><td><b class="no-i18n">${esc(r.label)}</b></td><td><span class="pill pii-t">${esc(t(PII_TYPES[r.type] || r.type))}</span></td>
      <td><code class="no-i18n">${esc(r.placeholder)}</code></td><td class="small no-i18n">${esc(r.forms.slice(0, 4).join(' · ')) || '—'}${r.forms.length > 4 ? ` <span class="muted">+${r.forms.length - 4}</span>` : ''}</td><td class="no-i18n">${r.docs}</td>
      <td class="small">${esc(t(src[r.source] || r.source))}</td><td>${piiPolicySelect(r.id, r.policy)}</td><td>${mergeBtn(r)}</td></tr>`).join('');
  $('#pii-empty').hidden = d.items.length > 0;
  const L = d.letters || {}, pages = Math.max(1, Math.ceil((d.matched || 0) / per));
  if (st.page >= pages && st.page > 0) { st.page = pages - 1; return loadPii(); } // a value unmasked on the last page
  $('#pii-letters').innerHTML = [['', t('All')], ...'ABCDEFGHIJKLMNOPQRSTUVWXYZ#'.split('').map(l => [l, l])]
    .map(([l, label]) => `<button type="button" data-l="${l}" class="${st.letter === l ? 'on' : ''}"${l && !L[l] ? ' disabled' : ''} title="${l ? esc(String(L[l] || 0)) : ''}">${esc(label)}</button>`).join('');
  $('#pii-letters').classList.add('no-i18n');
  $('#pii-pager').hidden = pages <= 1;
  $('#pii-page').textContent = t('Page {p} of {n} · {m} values', { p: st.page + 1, n: pages, m: d.matched });
  $('#pii-prev').disabled = st.page === 0; $('#pii-next').disabled = st.page >= pages - 1;
  piiPolicies($('#pii-table'));
  if (document.activeElement !== $('#pii-never')) $('#pii-never').value = (d.never || []).join('\n');
  $('#pii-forget').hidden = p.on || p.left + (p.rows_left || 0) > 0 || !d.total;
  if (p.left + (p.rows_left || 0) > 0 && !$('#view-privacy').hidden) { clearTimeout(loadPii.poll); loadPii.poll = setTimeout(loadPii, 15000); }
}

/** 1.67.0: the masked values of a chat message marked in its rendered text (not in code, links' addresses stay as they are). */
function piiMarkNodes(root, marks) {
  if (!root || !marks?.length) return;
  const w = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, { acceptNode: n => n.parentElement.closest('code, pre, mark, button, .rate') ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT });
  const nodes = []; for (let n; (n = w.nextNode());) nodes.push(n);
  for (const n of nodes) {
    const html = piiMarked(n.data, marks);
    if (!html.includes('<mark')) continue;
    const tpl = document.createElement('template'); tpl.innerHTML = html;
    tpl.content.querySelectorAll('mark').forEach(x => x.classList.add('no-i18n'));
    n.replaceWith(tpl.content);
  }
}

/** A text with its masked values marked (the viewer's "Text only", the model view). */
function piiMarked(text, marks) {
  if (!marks?.length) return esc(text);
  const by = new Map(marks.map(m => [m.form, m]));
  const forms = [...by.keys()].sort((a, b) => b.length - a.length).map(f => f.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
  const re = new RegExp(`(?<![\\p{L}\\d_-])(?:${forms.join('|')})(?![\\p{L}\\d_-])`, 'gu');
  let out = '', at = 0;
  for (const m of text.matchAll(re)) {
    const k = by.get(m[0]);
    out += esc(text.slice(at, m.index)) + `<mark class="pii${k.sent ? ' sent' : ''}" title="${esc(t(PII_TYPES[k.type] || 'Other value') + ' · ' + k.placeholder + ' · ' + t(k.sent ? 'sent to the model as is' : 'masked for the model'))}">${esc(m[0])}</mark>`;
    at = m.index + m[0].length;
  }
  return out + esc(text.slice(at));
}

/** The viewer's "Masked data" panel: the document's values, their choice, the model's view, and "Mask the selection". */
function piiPanel(f, d) {
  const old = $('#viewer-pii'); if (old) old.remove();
  const p = d.pii; if (!p || (!p.on && !p.marks.length)) return;
  const body = $('#viewer-body');
  body.querySelectorAll('pre.extracted').forEach(pre => { pre.innerHTML = piiMarked(pre.textContent.replace(/\n…$/, ''), p.marks) + (d.truncated ? '\n…' : ''); });
  const ro = isReadonly(f.folder);
  body.insertAdjacentHTML('beforeend', `<details id="viewer-pii" class="pii-panel"${p.marks.length ? '' : ''}><summary>${esc(t(p.marks.length === 1 ? 'Masked data (1)' : 'Masked data ({n})', { n: p.marks.length }))}</summary>
    <p class="muted small legend"><span><i class="sw"></i>masked for the model</span><span><i class="sw sent"></i>detected, sent as is</span></p>
    ${p.marks.length ? `<ul class="pii-list">${p.marks.map(m => `<li><mark class="pii${m.sent ? ' sent' : ''} no-i18n">${esc(m.form)}</mark> <span class="pill pii-t">${esc(t(PII_TYPES[m.type] || m.type))}</span> <code class="no-i18n">${esc(m.placeholder)}</code><span class="spacer"></span>${piiPolicySelect(m.entity, m.policy)}</li>`).join('')}</ul>` : '<p class="muted small">Nothing masked in this document.</p>'}
    <div class="row wrap">${p.on && !ro ? '<button id="pii-sel" class="btn small" type="button" title="Select a word in the document first">Mask the selection</button>' : ''}<button id="pii-model" class="btn small btn-quiet" type="button">As the model sees it</button></div>
    <form id="pii-sel-form" class="pii-sel-form" hidden><b id="pii-sel-text" class="no-i18n"></b>
      <div class="row wrap small">Type: ${piiTypeSelect('PERSON', 'pii-sel-type')}</div>
      <div class="small"><label><input type="radio" name="pii-scope" value="all" checked> Everywhere: every document that holds it</label><br><label><input type="radio" name="pii-scope" value="doc"> Only in this document</label></div>
      <div class="row"><button class="btn small btn-primary" type="submit">Mask</button><button id="pii-sel-cancel" class="btn small btn-quiet" type="button">Cancel</button></div></form>
    <pre id="pii-model-text" class="pii-model" hidden></pre></details>`);
  piiPolicies($('#viewer-pii'));
  let picked = '';
  const selection = () => {
    const ed = $('#viewer-editor');
    if (ed && document.activeElement === ed && ed.selectionEnd > ed.selectionStart) return ed.value.slice(ed.selectionStart, ed.selectionEnd);
    const fr = $('#viewer-frame');
    const own = String(window.getSelection() || '');
    if (own.trim()) return own;
    if (fr && !fr.hidden && frameSelection.trim()) return frameSelection; // selected in the rendered view (still shown selected there)
    return '';
  };
  document.onselectionchange = () => { const s = selection().trim(); if (s && $('#viewer-pii')) picked = s; };
  $('#pii-sel')?.addEventListener('mousedown', () => { const s = selection().trim(); if (s) picked = s; });
  $('#pii-sel')?.addEventListener('click', () => {
    const s = picked.trim();
    if (!s) { toast('Select a word in the document first.'); return; }
    if (s.length > 200 || /\n/.test(s)) { toast('Select text on one line.'); return; }
    $('#pii-sel-text').textContent = t('Mask “{s}”', { s }); $('#pii-sel-form').dataset.text = s; $('#pii-sel-form').hidden = false;
  });
  $('#pii-sel-cancel')?.addEventListener('click', () => { $('#pii-sel-form').hidden = true; });
  $('#pii-sel-form')?.addEventListener('submit', async e => {
    e.preventDefault();
    const scope = $('#pii-sel-form').querySelector('input[name="pii-scope"]:checked').value;
    try {
      const r = await post('api/pii/add', { text: $('#pii-sel-form').dataset.text, type: $('#pii-sel-type').value, file: scope === 'doc' ? f.id : 0 });
      toast(t('Masked: the model will see {p}.', { p: r.item.placeholder }));
      const nd = await api(`api/files/${f.id}/text`);
      if (lib.file?.id !== f.id) return;
      piiPanel(f, nd); $('#viewer-pii').open = true;
      const fr = $('#viewer-frame'); if (fr) fillPreview(fr, f.id);
    } catch (err) { toast(err.message); }
  });
  $('#pii-model').onclick = async () => {
    const pre = $('#pii-model-text');
    if (!pre.hidden) { pre.hidden = true; return; }
    try { const r = await api(`api/pii/model/${f.id}`); pre.innerHTML = esc(r.text).replace(/‹([A-Z]+_\d+[a-z]{0,3})›/g, '<b>&lt;$1&gt;</b>'); pre.hidden = false; }
    catch (e) { toast(e.message); }
  };
}

/**
 * A folder chooser under a text input: the whole library tree, indented, shown on focus and filtered as you
 * type (arrows + Enter, or click). Typing a path that does not exist yet still works: it is created on save.
 */
function folderPicker(input, on = true) {
  input.removeAttribute('list');
  if (!input._fp) {
    const wrap = document.createElement('span'); wrap.className = 'fp-wrap';
    input.replaceWith(wrap); wrap.append(input);
    const box = document.createElement('div'); box.className = 'folder-pick'; box.hidden = true; box.setAttribute('role', 'listbox'); wrap.append(box);
    const fp = input._fp = { on: true, tree: [], start: '', active: -1, box };
    const items = () => [...box.querySelectorAll('button')];
    const choose = path => { input.value = path; box.hidden = true; input.focus(); input.dispatchEvent(new Event('change')); };
    fp.render = () => {
      if (!fp.on) { box.hidden = true; return; }
      const tree = fp.tree || []; // not read yet: "Loading folders…"
      const v = input.value.trim(), lv = v.toLowerCase();
      const list = !v || v === fp.start ? tree : tree.filter(f => f.path.toLowerCase().includes(lv.replace(/\/+$/, '')));
      const fresh = v.startsWith('/') && v !== '/' && !tree.some(f => f.path.toLowerCase() === lv.replace(/\/+$/, ''));
      box.innerHTML = (tree.length ? '' : `<div class="muted small fp-note">${esc(t('Loading folders…'))}</div>`)
        + list.map(f => `<button type="button" role="option" data-p="${esc(f.path)}" class="${f.path === fp.start ? 'cur' : ''}" style="padding-left:${10 + 14 * (f.depth - 1)}px"${f.readonly ? ' disabled' : ''}>`
          + `<span class="no-i18n">📁 ${esc(f.name)}</span>${f.total ? `<span class="muted small">${f.total}</span>` : ''}</button>`).join('')
        + (fresh ? `<div class="muted small fp-note">${esc(t('New folder, created on save: {path}', { path: v }))}</div>` : '')
        + (tree.length && !list.length && !fresh ? `<div class="muted small fp-note">${esc(t('No folder matches'))}</div>` : '');
      fp.active = -1; box.hidden = false;
      box.querySelector('.cur')?.scrollIntoView({ block: 'nearest' });
    };
    box.addEventListener('mousedown', e => e.preventDefault()); // keep the focus in the input
    box.addEventListener('click', e => { const b = e.target.closest('button[data-p]'); if (b) choose(b.dataset.p); });
    input.addEventListener('focus', () => { // the folders are read when the field is used, not when the page loads (before sign-in: audit U14)
      if (!fp.tree) api('api/library/tree').then(({ tree }) => { fp.tree = tree; if (document.activeElement === input) fp.render(); }).catch(() => {});
      fp.render();
    });
    input.addEventListener('input', () => fp.render());
    input.addEventListener('blur', () => setTimeout(() => { box.hidden = true; }, 150));
    input.addEventListener('keydown', e => {
      if (box.hidden) return;
      const bs = items().filter(b => !b.disabled);
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault(); if (!bs.length) return;
        fp.active = (fp.active + (e.key === 'ArrowDown' ? 1 : bs.length - 1 + (fp.active < 0 ? 1 : 0))) % bs.length;
        bs.forEach((b, i) => b.classList.toggle('active', i === fp.active)); bs[fp.active].scrollIntoView({ block: 'nearest' });
      } else if (e.key === 'Enter' && fp.active >= 0) { e.preventDefault(); choose(bs[fp.active].dataset.p); }
      else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); box.hidden = true; }
    });
  }
  const fp = input._fp;
  fp.on = on; fp.start = input.value.trim();
  if (!on) { fp.box.hidden = true; return; }
  fp.tree = null; // read again at the next focus
}

async function loadFolderList() {
  try { const { tree } = await api('api/library/tree'); $('#folder-list').innerHTML = tree.map(t => `<option value="${esc(t.path)}">`).join(''); } catch {}
}

// ---- appearance: light / dark / automatic, accent colour (per device) ----
function themePref() { try { return JSON.parse(localStorage.getItem(LSK + 'talixio.theme') || '{}'); } catch { return {}; } }
function applyTheme() {
  const t = themePref();
  // 1.220.0: Talia's screen is dark (a light shows in the dark) unless the light theme is chosen: the dark theme itself
  const mode = document.documentElement.classList.contains('talia-dark') && t.mode !== 'light' ? 'dark' : t.mode;
  if (mode === 'light' || mode === 'dark') document.documentElement.dataset.theme = mode; else delete document.documentElement.dataset.theme;
  applyTint();
}
function applyTint() {
  const sp = state.spaces?.length ? spaceOf(state.space) : null;
  const tint = (sp && sp.id && sp.color) || themePref().accent || '';
  document.documentElement.classList.toggle('tinted', !!tint);
  if (tint) document.documentElement.style.setProperty('--tint', tint); else document.documentElement.style.removeProperty('--tint');
  const bg = getComputedStyle(document.documentElement).getPropertyValue('--background').trim();
  document.querySelectorAll('meta[name=theme-color]').forEach(m => m.content = bg);
}
function renderAppearance() {
  const t = themePref();
  $('#theme-mode').value = t.mode || '';
  const colors = ['', ...(state.spaceColors || [])];
  $('#theme-colors').innerHTML = colors.map(c => `<button type="button" class="swatch" role="radio" aria-checked="${(t.accent || '') === c}" aria-label="${c || 'default'}" title="${c || 'Default green'}" style="background:${c || '#0e7c6b'}" data-c="${c}"></button>`).join('');
  $('#theme-colors').querySelectorAll('.swatch').forEach(b => b.onclick = () => saveTheme({ ...themePref(), accent: b.dataset.c }));
}
function saveTheme(t) { try { localStorage.setItem(LSK + 'talixio.theme', JSON.stringify(t)); } catch {} applyTheme(); renderAppearance(); }
$('#theme-mode').onchange = e => saveTheme({ ...themePref(), mode: e.target.value });
applyTheme();
matchMedia('(prefers-color-scheme: dark)').addEventListener?.('change', applyTint);

// ---- find in the conversation ----
$('#chat-search-btn').onclick = () => {
  const p = $('#chat-search'); p.hidden = !p.hidden;
  if (!p.hidden) { $('#chat-search-q').focus(); $('#chat-search-q').select(); }
};
$('#chat-search-close').onclick = () => { $('#chat-search').hidden = true; twoPassStop('chat'); };
$('#chat-search-q').addEventListener('keydown', e => { if (e.key === 'Escape') { $('#chat-search').hidden = true; twoPassStop('chat'); } });
$('#chat-search-q').addEventListener('input', () => { clearTimeout(chatSearch.t); chatSearch.t = setTimeout(chatSearch, 300); });

/**
 * A search in two passes: the words at once, then by meaning (a few seconds), which completes the list.
 * render(results, phase): phase 'wait' (nothing yet), 'meaning' (first results, more coming), 'done', 'error'.
 * A newer search with the same key cancels the running one: late answers are dropped.
 */
const twoPassCtl = {};
function twoPassStop(key) { twoPassCtl[key]?.abort(); delete twoPassCtl[key]; }
async function twoPass(key, url, render) {
  twoPassStop(key);
  const ctl = twoPassCtl[key] = new AbortController();
  render(null, 'wait');
  try {
    const quick = await api(url + '&mode=quick', { signal: ctl.signal });
    render(quick.results, quick.more ? 'meaning' : 'done');
    if (quick.more) render((await api(url, { signal: ctl.signal })).results, 'done');
  } catch (e) { if (!ctl.signal.aborted) render(null, 'error', e); }
  finally { if (twoPassCtl[key] === ctl) delete twoPassCtl[key]; }
}
const searchWait = text => `<div class="search-wait" role="status">${SPIN_SVG}<span>${esc(t(text))}</span></div>`;

function chatSearch() {
  const q = $('#chat-search-q').value.trim(); const box = $('#chat-search-results');
  if (q.length < 2) { twoPassStop('chat'); box.innerHTML = ''; return; }
  const mark = x => esc(x).replace(new RegExp(q.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace(/\s+/g, '\\s+'), 'gi'), m => `<mark>${m}</mark>`);
  twoPass('chat', `api/messages/search?space=${state.space}&q=` + encodeURIComponent(q), (results, phase, err) => {
    if (phase === 'error') { box.innerHTML = `<p class="error small">${esc(err.message)}</p>`; return; }
    if (!results) { box.innerHTML = searchWait('Searching…'); return; }
    box.innerHTML = results.length || phase !== 'done' ? '' : '<p class="muted small">Nothing found.</p>';
    for (const r of results) {
      const b = document.createElement('button'); b.type = 'button'; b.className = 'sres';
      b.innerHTML = `<span class="muted small">${r.role === 'user' ? 'You' : esc(state.status?.name || 'Assistant')} · ${new Date(r.ts * 1000).toLocaleString(LOCALE, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })}${r.exact ? '' : ' · similar'}</span><span>${mark(r.snippet)}</span>`;
      b.onclick = () => { jumpTo(r.id); if (matchMedia('(max-width: 760px)').matches) $('#chat-search').hidden = true; };
      box.append(b);
    }
    if (phase === 'meaning') box.insertAdjacentHTML('afterbegin', searchWait('Looking for similar messages…'));
  });
}

const SPIN = icon('loader-circle');

async function send(opts = {}) {
  const input = $('#input'), item = opts.item; // item: a message that waited in line (1.40.0)
  const text = item ? item.text : input.value.trim();
  const files = item ? item.files : opts.files || state.pending.filter(f => f.id).map(f => f.id);
  if (!text && !files.length) return;
  if (!item && state.pending.some(f => !f.id)) { toast('Wait for the upload to finish.'); return; }
  if (state.sending && !item) { // an answer is on its way: this one waits in line, and goes out after it
    queueMessage({ text, files, shownFiles: opts.shownFiles || state.pending.map(f => f.info), meeting: !!opts.meeting });
    input.value = ''; autosize(); state.pending = []; renderPending(); clearDraft();
    sendMode(true); return;
  }
  if (state.sending) return;
  if (!navigator.onLine) { if (item) { state.outbox.unshift(item); saveOutbox(); renderOutbox(); } else queueOffline(); return; }
  state.sending = true;
  const meeting = item ? item.meeting : !!opts.meeting;
  const shownFiles = item ? item.shownFiles : opts.shownFiles || state.pending.map(f => f.info);
  if (!item) { input.value = ''; autosize(); state.pending = []; renderPending(); }
  sendMode(true); // after the box is emptied: an empty box offers Stop
  let ok = false;
  $('#empty')?.remove();
  const thread = $('#thread');
  const pending = renderMessage({ id: 0, role: 'user', channel: 'web', content: text, files: shownFiles, ts: Date.now() / 1000 });
  const live = document.createElement('div'); live.className = 'msg assistant typing';
  live.innerHTML = '<div class="bubble"><i></i><i></i><i></i></div><div class="activity" hidden></div>';
  thread.append(pending, live); thread.scrollTop = thread.scrollHeight;
  let textSoFar = '';
  const approvalsTimer = setInterval(loadApprovals, 4000);
  const activity = s => { const a = live.querySelector('.activity'); a.hidden = !s; a.innerHTML = s ? SPIN + esc(t(s)) : ''; thread.scrollTop = thread.scrollHeight; };
  const livePill = d => { // what is leaving the server right now (or staying here)
    let box = live.querySelector('.live-pills');
    if (!box) { box = document.createElement('div'); box.className = 'live-pills'; live.append(box); }
    const key = (d.local ? 'l:' : 'o:') + d.label;
    if (box.querySelector(`[data-k="${CSS.escape(key)}"]`)) return;
    const s = document.createElement('span'); s.dataset.k = key; s.className = 'tp ' + (d.local ? 'local' : 'out live');
    s.textContent = (d.local ? '● ' : '→ ') + (d.local ? d.label : shortService(d.label)); box.append(s);
  };
  try {
    const res = await fetch('api/chat', { method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-Talixio': '1', Accept: 'text/event-stream' },
      body: JSON.stringify({ text, files, meeting, stream: true, space: state.space }) });
    if (res.status === 401) { showLogin(); throw new Error('Please sign in.'); }
    if (!res.ok || !res.body) throw new Error(`Server error (HTTP ${res.status})`);
    const reader = res.body.getReader(); const dec = new TextDecoder(); let buf = ''; let done = null;
    while (true) {
      const { value, done: end } = await reader.read();
      if (end) break;
      buf += dec.decode(value, { stream: true });
      let i;
      while ((i = buf.indexOf('\n\n')) >= 0) {
        const block = buf.slice(0, i); buf = buf.slice(i + 2);
        const ev = (block.match(/^event: (.*)$/m) || [])[1]; const data = (block.match(/^data: (.*)$/m) || [])[1];
        if (!ev || !data) continue;
        const d = JSON.parse(data);
        if (ev === 'text') {
          textSoFar += d.text; live.classList.remove('typing');
          live.querySelector('.bubble').innerHTML = md(textSoFar); live.querySelector('.bubble').classList.add('cursor'); activity('');
          thread.scrollTop = thread.scrollHeight;
        } else if (ev === 'tool') { activity(TOOL_LABEL(d.name, d.input)); if (textSoFar) { textSoFar += '\n\n'; } }
        else if (ev === 'status') activity(d.text);
        else if (ev === 'privacy') livePill(d);
        else if (ev === 'done') done = d;
        else if (ev === 'fail') throw new Error(d.error);
      }
    }
    if (!done) throw new Error('The connection was interrupted. The answer will appear when ready.');
    pending.remove(); live.remove();
    appendMessages(done.messages);
    loadApprovals();
    if (!item) clearDraft();
    ok = true;
  } catch (e) {
    live.remove();
    if (!textSoFar && item) { // one that waited in line: it goes back to the head of the line, which waits for you
      pending.remove(); state.outbox.unshift(item); state.outboxHeld = true; saveOutbox(); renderOutbox();
    } else if (!textSoFar) {
      pending.remove(); input.value = text; autosize();
      state.pending = shownFiles.map((info, i) => ({ id: files[i], info })).filter(f => f.id); renderPending();
      if (!navigator.onLine || e instanceof TypeError) { state.sending = false; queueOffline(); return; }
    }
    toast(e.message);
  } finally {
    clearInterval(approvalsTimer);
    state.sending = false; sendMode(false); if (!state.queued) input.focus();
    if (ok) setTimeout(drainOutbox, 0);
  }
}

// ---- 1.40.0: messages written while an answer is on its way wait in line (kept in this browser), then go out in order ----
state.outbox = (() => { try { return JSON.parse(localStorage.getItem(LSK + 'talixio.outbox') || '[]'); } catch { return []; } })();
function saveOutbox() { try { localStorage.setItem(LSK + 'talixio.outbox', JSON.stringify(state.outbox)); } catch {} }
function queueMessage(m) { state.outbox.push({ ...m, space: state.space, key: String(Date.now()) + Math.random().toString(36).slice(2, 6) }); saveOutbox(); renderOutbox(); }
function renderOutbox() {
  const box = $('#outbox'); if (!box) return;
  const mine = state.outbox.filter(m => m.space === state.space);
  box.hidden = !mine.length;
  if (!mine.length) { box.innerHTML = ''; return; }
  const head = state.outboxHeld && !state.sending
    ? `<span class="small">${esc(t('Not sent: the message before failed.'))}</span> <button type="button" class="btn small" data-ob-retry>${esc(t('Send now'))}</button>`
    : `<span class="muted small">${esc(pN('1 message waits: it goes out when the answer ends.', '{n} messages wait: they go out one after the other when the answer ends.', mine.length))}</span>`;
  box.innerHTML = `<div class="ob-head">${head}</div>` + mine.map(m => `<div class="ob-it" data-key="${esc(m.key)}"><span class="ob-t no-i18n">${esc(m.text || (m.shownFiles || []).map(f => f?.name || '').join(', ') || t('Attachment'))}</span>
    <button type="button" class="btn btn-quiet icon small" data-ob-edit="${esc(m.key)}" aria-label="${esc(t('Edit'))}" title="${esc(t('Take it back into the box'))}">✎</button><button type="button" class="btn btn-quiet icon small" data-ob-del="${esc(m.key)}" aria-label="${esc(t('Cancel'))}" title="${esc(t('Cancel'))}">✕</button></div>`).join('');
}
function drainOutbox() {
  if (state.sending || state.outboxHeld || !navigator.onLine) { renderOutbox(); return; }
  const i = state.outbox.findIndex(m => m.space === state.space);
  if (i < 0) { renderOutbox(); return; }
  const [item] = state.outbox.splice(i, 1); saveOutbox(); renderOutbox();
  send({ item });
}
$('#outbox')?.addEventListener('click', e => {
  const b = e.target.closest('button'); if (!b) return;
  if (b.matches('[data-ob-retry]')) { state.outboxHeld = false; drainOutbox(); return; }
  const key = b.dataset.obDel || b.dataset.obEdit, i = state.outbox.findIndex(m => m.key === key); if (i < 0) return;
  const [m] = state.outbox.splice(i, 1); saveOutbox();
  if (b.dataset.obEdit) { const inp = $('#input'); inp.value = (inp.value.trim() ? inp.value.replace(/\s*$/, '\n') : '') + (m.text || ''); autosize(); inp.focus(); sendMode(state.sending); }
  if (!state.outbox.some(x => x.space === state.space)) state.outboxHeld = false;
  renderOutbox();
});

/** While an answer is being written, the send button stops it; with something typed, it puts that in line instead (1.40.0). */
const composerHasContent = () => !!$('#input').value.trim() || state.pending.length > 0;
function sendMode(busy) {
  const b = $('#send'), stop = busy && !composerHasContent(); b.disabled = false; b.classList.toggle('stop', stop);
  b.innerHTML = icon(stop ? 'square' : 'arrow-up'); // D5: the socle's arrow, Lucide
  const label = stop ? 'Stop the answer' : busy ? t('Send after the current answer') : 'Send';
  b.setAttribute('aria-label', label); b.title = busy ? label : '';
}
async function stopAnswer() {
  const b = $('#send'); b.disabled = true;
  try { await post('api/chat/stop'); } catch (e) { toast(e.message); }
}

/** Offline: the message waits in the box and is sent as soon as the connection is back. */
function queueOffline() {
  state.queued = true; saveDraft();
  banner('Offline: your message will be sent as soon as you are back online.', 'Cancel', () => { state.queued = false; banner(''); }, 'offline');
}
window.addEventListener('online', () => {
  setTimeout(drainOutbox, 1500);
  if (!state.queued) return;
  state.queued = false; banner('');
  setTimeout(() => send(), 800); // give the connection a moment
});

/** The message being written (and its attachments) survives closing the app. */
const draftKey = () => LSK + 'talixio.draft' + (state.space ? '.' + state.space : ''); // one draft per space
function saveDraft() {
  try {
    const text = $('#input').value; const files = state.pending.filter(f => f.id).map(f => ({ id: f.id, info: f.info }));
    if (text.trim() || files.length) localStorage.setItem(draftKey(), JSON.stringify({ text, files, queued: !!state.queued }));
    else localStorage.removeItem(draftKey());
  } catch {}
}
function clearDraft() { try { localStorage.removeItem(draftKey()); } catch {} }
function restoreDraft() {
  let d = null;
  try { d = JSON.parse(localStorage.getItem(draftKey()) || 'null'); } catch {}
  if (!d || $('#input').value.trim() || state.pending.length) return;
  $('#input').value = d.text || ''; autosize();
  state.pending = (d.files || []).filter(f => f.id); renderPending();
  if (d.queued) { if (navigator.onLine) send(); else queueOffline(); }
}

// ---- approvals ----
const siteOf = url => { try { return new URL(url).hostname.replace(/^www\./, ''); } catch { return ''; } };
async function loadApprovals() {
  let list = [];
  try { list = (await api('api/approvals')).approvals; } catch { return; }
  const box = $('#approvals'); box.hidden = !list.length; box.innerHTML = '';
  state.pendingApprovals = list.length; setBadge();
  for (const a of list) {
    const el = document.createElement('div'); el.className = 'approval';
    const site = ['fetch_url', 'browser_open'].includes(a.tool) ? siteOf(a.args_decoded?.url || '') : '';
    const always = site ? t('Always allow {site}', {site}) : a.tool === 'web_search' ? t('Always allow web search')
      : a.routine_title ? t('Always allow for the routine "{title}"', { title: a.routine_title }) : '';
    const what = `<div class="what">${esc(a.summary)}</div>${a.args_decoded && Object.keys(a.args_decoded).length && !['fetch_url', 'browser_open', 'web_search'].includes(a.tool)
        ? `<details class="what-args"><summary>${esc(t('Show the details'))}</summary><pre class="no-i18n">${esc(JSON.stringify(a.args_decoded, null, 2))}</pre></details>` : ''}`;
    const alw = always ? `<button class="btn small" data-d="always" type="button">${esc(always)}</button>` : '';
    // D5: the socle's card: a status with its icon, the request's number as a technical detail, the actions at the foot (primary last)
    el.classList.add('card');
    el.innerHTML = `<div class="approval-head"><span class="label status status-waiting">${icon('hand')}${esc(t('Waiting for approval'))}</span><span class="approval-age">${fmtTime(a.created)}</span><code class="tech no-i18n">#${a.id} · ${esc(a.tool)}</code></div>
      ${what}<div class="actions approval-actions">${alw}<button class="btn" data-d="reject" type="button">Reject</button><button class="btn btn-primary" data-d="approve" type="button">${icon('check')}Approve</button></div>`;
    el.querySelectorAll('button').forEach(b => b.onclick = async () => {
      el.querySelectorAll('button').forEach(x => x.disabled = true);
      try { const r = await post(`api/approvals/${a.id}/${b.dataset.d}`); appendMessages(r.messages); presenceBeat(); toast(b.dataset.d === 'reject' ? 'Rejected' : 'Approved'); }
      catch (e) { toast(e.message); }
      loadApprovals();
    });
    box.append(el);
  }
}

// ---- attachments ----
state.pending = [];
function renderPending() {
  const box = $('#pending-files'); box.hidden = !state.pending.length;
  box.innerHTML = '';
  state.pending.forEach((f, i) => {
    const c = document.createElement('span'); c.className = 'fchip' + (f.id ? '' : ' uploading');
    c.innerHTML = `${esc(f.info.name)}${f.id ? '' : ' · uploading…'} <button type="button" aria-label="Remove">×</button>`;
    c.querySelector('button').onclick = () => { state.pending.splice(i, 1); renderPending(); };
    box.append(c);
  });
  inputPlaceholder();
  saveDraft();
}
function uploadFile(file, name, folder, replace = false, out = {}) {
  return new Promise((resolve, reject) => {
    const fd = new FormData(); fd.append('file', file, name || file.name);
    if (folder) fd.append('folder', folder);
    if (replace) fd.append('replace', '1'); // the library: a name already there gets this as its new content (a version is kept)
    const xhr = new XMLHttpRequest();
    xhr.open('POST', 'api/files'); xhr.setRequestHeader('X-Talixio', '1');
    xhr.onload = () => { try { const d = JSON.parse(xhr.responseText); out.replaced = !!d.replaced; xhr.status < 300 ? resolve(d.file) : reject(new Error(d.error || 'Upload failed')); } catch { reject(new Error(`Upload failed (HTTP ${xhr.status})`)); } };
    xhr.onerror = () => reject(new Error('Upload failed: network error'));
    xhr.send(fd);
  });
}
async function addFiles(list) {
  for (const file of list) {
    const entry = { id: null, info: { name: file.name, kind: file.type.startsWith('image/') ? 'image' : 'file' } };
    state.pending.push(entry); renderPending();
    try { const info = await uploadFile(file, file.name, spaceOf(state.space).folder || ''); entry.id = info.id; entry.info = info; }
    catch (e) { state.pending.splice(state.pending.indexOf(entry), 1); toast(e.message); }
    renderPending();
  }
}

// ---- voice notes and meeting recordings ----
// Since 1.41.0 a recording is sent to the server every few seconds while it is made: a closed tab, a dead battery or a lost
// network loses at most the last seconds, and the recording is offered back the next time the app opens. All the pieces also
// stay here until the end, so if the server never got them the whole recording is uploaded at once, as before.
const rec = { media: null, chunks: [], start: 0, timer: null, wake: null, id: null, sent: 0, starting: null, lost: false, retry: 0, pumping: false };
const REC_SLICE = 5000;
function recName(kind, type) {
  const ext = (type || '').includes('mp4') ? 'm4a' : (type || '').includes('ogg') ? 'ogg' : 'webm';
  return `${kind}-${new Date().toISOString().slice(0, 16).replace(/[T:]/g, '-')}.${ext}`;
}
function recHint() {
  const h = $('#rec-hint'); if (!h) return;
  h.textContent = t(rec.lost ? 'Recording… the connection is lost: keep this page open, it is kept here' : rec.id ? 'Recording… saved as you go' : 'Recording… keep this page open');
  h.classList.toggle('rec-lost', rec.lost);
}
/** Sends the pieces not yet on the server, in order; a refused or lost piece is sent again. */
async function recPump() {
  if (rec.pumping || !rec.id) return;
  rec.pumping = true;
  try {
    while (rec.id && rec.sent < rec.chunks.length) {
      const id = rec.id, seq = rec.sent;
      let r;
      try { r = await fetch(`api/recordings/${id}/chunk?seq=${seq}`, { method: 'POST', headers: { 'X-Talixio': '1', 'Content-Type': 'application/octet-stream' }, body: rec.chunks[seq] }); }
      catch { r = null; }
      if (r && (r.ok || r.status === 409)) {
        const d = await r.json().catch(() => ({}));
        rec.sent = Math.max(0, Math.min(rec.chunks.length, Number.isInteger(d.next) ? d.next : seq + 1));
        rec.retry = 0; if (rec.lost) { rec.lost = false; recHint(); }
        continue;
      }
      if (r && (r.status === 404 || r.status === 413)) { rec.id = null; recHint(); break; } // the server lost it: the whole recording is uploaded at the end
      rec.lost = true; recHint();
      await new Promise(res => setTimeout(res, Math.min(30000, 2000 * 2 ** rec.retry++)));
    }
  } finally { rec.pumping = false; }
}
async function startRecording(opts = {}) {
  if (!navigator.mediaDevices?.getUserMedia || !window.MediaRecorder) { toast('Recording needs a recent browser over HTTPS.'); return; }
  let stream;
  try { stream = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } }); }
  catch { toast('Microphone access was refused.'); return; }
  const type = ['audio/webm;codecs=opus', 'audio/mp4', 'audio/ogg;codecs=opus'].find(t => MediaRecorder.isTypeSupported(t)) || '';
  rec.media = new MediaRecorder(stream, type ? { mimeType: type, audioBitsPerSecond: 32000 } : undefined);
  Object.assign(rec, { chunks: [], id: null, sent: 0, lost: false, retry: 0 });
  rec.media.ondataavailable = e => { if (e.data.size) { rec.chunks.push(e.data); recPump(); } };
  const mime = rec.media.mimeType || type || 'audio/webm';
  rec.starting = post('api/recordings', { name: recName('recording', mime), mime, folder: spaceOf(state.space).folder || '' })
    .then(d => { if (rec.media) { rec.id = d.recording.id; recHint(); recPump(); } else post(`api/recordings/${d.recording.id}/discard`).catch(() => {}); })
    .catch(() => {}); // an older server, or none: kept here and uploaded at the end
  rec.media.start(REC_SLICE); rec.start = Date.now();
  rec.live = opts.live && $('#talia-meeting') ? { seq: 0, queue: [], ok: new Set(), failed: false, last: '', mime: type } : null;
  if (rec.live) recLiveSegment(stream); // 1.221.0: Talia's meeting, transcribed as it goes
  try { rec.wake = await navigator.wakeLock?.request('screen'); } catch {}
  $('#recorder').hidden = false; $('#composer').hidden = true; recHint();
  const tick = () => { const s = Math.floor((Date.now() - rec.start) / 1000); $('#rec-time').textContent = `${Math.floor(s / 3600) ? Math.floor(s / 3600) + ':' : ''}${String(Math.floor(s / 60) % 60).padStart(Math.floor(s / 3600) ? 2 : 1, '0')}:${String(s % 60).padStart(2, '0')}`; };
  tick(); rec.timer = setInterval(tick, 1000);
}
/**
 * 1.221.0: a meeting started from Talia is also cut into standalone pieces of about 30 s (a second recorder on the same
 * microphone), each sent to be transcribed at once: the summary then starts as soon as it ends, and Talia can answer
 * « what did we decide? » during it. The recording itself is sent as before, piece by piece, and stays the reference.
 */
const LIVE_MS = () => window.TALIXIO_LIVE_MS || 30000; // a test shortens it
function recLiveSegment(stream) {
  const L = rec.live; if (!L || !rec.media) return;
  const mr = new MediaRecorder(stream, L.mime ? { mimeType: L.mime, audioBitsPerSecond: 32000 } : undefined);
  const parts = [], seq = L.seq++;
  mr.ondataavailable = e => { if (e.data.size) parts.push(e.data); };
  mr.onstop = () => { L.queue.push({ seq, blob: new Blob(parts, { type: mr.mimeType || L.mime || 'audio/webm' }), last: !rec.media }); recLivePump(); };
  mr.start(); L.mr = mr;
  L.timer = setTimeout(() => { if (mr.state !== 'inactive') mr.stop(); recLiveSegment(stream); }, LIVE_MS());
}
async function recLivePump() {
  const L = rec.live; if (!L || L.pumping) return;
  L.pumping = true;
  try {
    await rec.starting;
    while (L.queue.length && rec.live === L) {
      const { seq, blob, last } = L.queue[0];
      if (!rec.id) { L.failed = true; L.queue.shift(); continue; }
      if (last && blob.size < 2000) { L.seq = Math.min(L.seq, seq); L.queue.shift(); continue; } // the last breath of a meeting: nothing to hear
      const ext = (blob.type || '').includes('mp4') ? 'm4a' : (blob.type || '').includes('ogg') ? 'ogg' : 'webm';
      let done = false;
      for (let i = 0; i < 3 && !done; i++) {
        const fd = new FormData(); fd.append('file', blob, `live-${seq}.${ext}`); fd.append('space', String(state.space ?? 0));
        try {
          const r = await fetch(`api/recordings/${rec.id}/live?seq=${seq}`, { method: 'POST', headers: { 'X-Talixio': '1' }, credentials: 'same-origin', body: fd });
          if (r.ok) { const d = await r.json(); L.ok.add(seq); done = true; const line = String(d.text || '').trim().split('\n').pop(); if (line) { L.last = line; taliaMeetingBar(); } }
          else if (r.status === 404 || r.status === 400) break;
        } catch {}
        if (!done) await new Promise(res => setTimeout(res, 2000 * (i + 1)));
      }
      if (!done) L.failed = true;
      L.queue.shift();
    }
  } finally { L.pumping = false; }
}
/** How many live pieces the server has, all of them, or 0 (then the whole recording is transcribed, as before). */
async function recLiveCount() {
  const L = rec.live; if (!L) return 0;
  for (let i = 0; i < 240 && (L.queue.length || L.pumping || (L.mr && L.mr.state !== 'inactive')); i++) await new Promise(res => setTimeout(res, 250));
  const n = L.seq; let all = !L.failed && n > 0;
  for (let k = 0; k < n && all; k++) all = L.ok.has(k);
  return all ? n : 0;
}
function stopRecording(cancel = false) {
  return new Promise(resolve => {
    clearInterval(rec.timer); try { rec.wake?.release(); } catch {}
    if (rec.live) { clearTimeout(rec.live.timer); if (cancel) rec.live = null; }
    $('#recorder').hidden = true; $('#composer').hidden = false;
    if (!rec.media) return resolve(null);
    rec.media.onstop = () => {
      if (rec.live?.mr && rec.live.mr.state !== 'inactive') rec.live.mr.stop(); // its last piece, before the microphone goes
      rec.media.stream.getTracks().forEach(t => t.stop());
      const b = new Blob(rec.chunks, { type: rec.media.mimeType || 'audio/webm' }); rec.media = null;
      taliaMeetingBar(); // Talia's screen: the meeting is over as soon as the microphone is
      if (cancel && rec.id) { post(`api/recordings/${rec.id}/discard`).catch(() => {}); rec.id = null; }
      resolve(b);
    };
    rec.media.stop();
  });
}
/** Waits until every piece is on the server (at most a minute); false when it is not. */
async function recFlush() {
  await rec.starting;
  for (let i = 0; i < 120 && rec.id && rec.sent < rec.chunks.length; i++) { recPump(); await new Promise(res => setTimeout(res, 500)); }
  return !!rec.id && rec.sent >= rec.chunks.length;
}
async function finishRecording(meeting) {
  const blob = await stopRecording();
  if (!blob || blob.size < 1000) { if (rec.id) post(`api/recordings/${rec.id}/discard`).catch(() => {}); rec.id = null; toast('Nothing was recorded.'); return; }
  const name = recName(meeting ? 'meeting' : 'voice-note', blob.type);
  toast(meeting ? 'Uploading the recording…' : 'Sending your voice note…');
  try {
    let info;
    const live = await recLiveCount(); rec.live = null;
    if (await recFlush()) info = (await post(`api/recordings/${rec.id}/finish`, { name, live })).file;
    else {
      if (rec.id) post(`api/recordings/${rec.id}/discard`).catch(() => {}); // what part of it got there is not needed: the whole of it is sent now
      info = await uploadFile(blob, name, spaceOf(state.space).folder || '');
    }
    rec.id = null;
    await send({ files: [info.id], shownFiles: [info], meeting });
  } catch (e) { toast(e.message); }
}
/** A recording that was interrupted (the page closed, the phone died) and saved up to then: summarise it, send it, or drop it. */
async function offerSavedRecordings() {
  const box = $('#rec-saved'); if (!box) return;
  let list = [];
  try { list = (await api('api/recordings')).recordings || []; } catch {}
  box.hidden = !list.length; box.innerHTML = '';
  for (const r of list) {
    const el = document.createElement('div'); el.className = 'rec-saved-it';
    const len = r.duration ? Math.max(1, Math.round(r.duration / 60)) + ' min' : '';
    el.innerHTML = `<span class="rec-dot" aria-hidden="true"></span><span>${esc(t('An interrupted recording was saved'))} · <span class="no-i18n">${esc(new Date(r.updated * 1000).toLocaleString())}${len ? ' · ' + esc(len) : ''}</span></span><span class="spacer"></span>
      <button class="btn small btn-quiet" type="button" data-rs="discard">${esc(t('Discard'))}</button><button class="btn small" type="button" data-rs="voice">${esc(t('Send as voice note'))}</button><button class="btn small btn-primary" type="button" data-rs="meeting">${esc(t('Summarise meeting'))}</button>`;
    el.querySelectorAll('button').forEach(b => b.onclick = async () => {
      el.querySelectorAll('button').forEach(x => x.disabled = true);
      try {
        if (b.dataset.rs === 'discard') { await post(`api/recordings/${r.id}/discard`); toast('Recording discarded'); }
        else {
          const meeting = b.dataset.rs === 'meeting';
          const info = (await post(`api/recordings/${r.id}/finish`, { name: recName(meeting ? 'meeting' : 'voice-note', r.mime) })).file;
          await send({ files: [info.id], shownFiles: [info], meeting });
        }
      } catch (e) { toast(e.message); }
      offerSavedRecordings();
    });
    box.append(el);
  }
}

// ---- dictation: speak into any text field; the recording is transcribed and never kept ----
let dictating = null;
async function toggleDictate(input, btn) {
  if (!input) return;
  if (dictating) {
    const d = dictating; dictating = null; d.btn.classList.remove('rec');
    d.media.onstop = async () => {
      d.stream.getTracks().forEach(t => t.stop());
      const blob = new Blob(d.chunks, { type: d.media.mimeType || 'audio/webm' });
      if (blob.size < 800) return;
      d.btn.classList.add('busy'); d.btn.disabled = true;
      try {
        const ext = blob.type.includes('mp4') ? 'm4a' : blob.type.includes('ogg') ? 'ogg' : 'webm';
        const info = await uploadFile(blob, `dictation-${Date.now()}.${ext}`, '');
        const { text } = await post('api/transcribe', { id: info.id, space: state.space });
        if (text) { input.value = (input.value.trim() ? input.value.replace(/\s*$/, ' ') : '') + text; input.dispatchEvent(new Event('input', { bubbles: true })); input.focus(); }
        else toast(t('Nothing was recognised.'));
      } catch (e) { toast(e.message); } finally { d.btn.classList.remove('busy'); d.btn.disabled = false; }
    };
    d.media.stop();
    return;
  }
  if (!navigator.mediaDevices?.getUserMedia || !window.MediaRecorder) { toast(t('Dictation needs a recent browser over HTTPS.')); return; }
  let stream;
  try { stream = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } }); }
  catch { toast(t('Microphone access was refused.')); return; }
  const type = ['audio/webm;codecs=opus', 'audio/mp4', 'audio/ogg;codecs=opus'].find(ty => MediaRecorder.isTypeSupported(ty)) || '';
  const media = new MediaRecorder(stream, type ? { mimeType: type, audioBitsPerSecond: 32000 } : undefined);
  const chunks = []; media.ondataavailable = e => e.data.size && chunks.push(e.data);
  dictating = { input, btn, media, chunks, stream };
  media.start(); btn.classList.add('rec'); input.focus();
}
document.querySelectorAll('.dictate-btn').forEach(b => b.onclick = () => toggleDictate(document.getElementById(b.dataset.dictateFor), b));

/** The composer grows with its text, up to 40% of the window (at least 200px), then scrolls. Its height counts its
 *  border (box-sizing: border-box; 2px in a Confidential or Secret space). Hidden (another view), it has no size to
 *  measure: the observer below sizes it when it shows again, and when its width changes the line count. */
function autosize() {
  const i = $('#input'); if (!i.offsetWidth) return;
  const max = Math.max(200, Math.round(innerHeight * 0.4));
  i.style.height = 'auto';
  const h = i.scrollHeight + i.offsetHeight - i.clientHeight;
  i.style.height = Math.min(h, max) + 'px';
  i.style.overflowY = h > max ? 'auto' : 'hidden';
}
{ let w = 0; new ResizeObserver(() => { const n = $('#input').offsetWidth; if (n !== w) { w = n; if (n) autosize(); } }).observe($('#input')); }
addEventListener('resize', () => autosize());

// ---- tasks ----
async function runTaskNow(t, b) {
  b.disabled = true; b.textContent = 'Running…';
  try { const r = await post(`api/tasks/${t.id}/run`); toast('Done: the result is in the chat.'); if (r.space === state.space) poll(); }
  catch (e) { toast(e.message); }
  b.disabled = false; b.textContent = window.t(t.title === 'Morning briefing' ? 'Send it now' : 'Run now');
}
$('#brief-save').onclick = async () => {
  try { await post('api/tasks/briefing', { time: $('#brief-time').value, days: $('#brief-days').value }); toast('Morning briefing set up.'); loadTasks(); }
  catch (e) { toast(e.message); }
};
$('#weekly-save').onclick = async () => {
  try { await post('api/tasks/weekly', { day: +$('#weekly-day').value, time: $('#weekly-time').value, folder: $('#weekly-folder').value.trim() }); toast(t('Weekly review set up.')); loadTasks(); }
  catch (e) { toast(e.message); }
};
folderPicker($('#weekly-folder')); folderPicker($('#watch-folder'));
// menus (assistant, spaces, More, account): the keyboard goes in when one opens, the arrows move, items say they are (audit U25)
const menuItems = m => [...m.querySelectorAll('button, a[href], input')].filter(e => !e.disabled && e.offsetParent !== null);
new MutationObserver(recs => {
  for (const r of recs) {
    const m = r.target;
    if (!(m instanceof HTMLElement) || !m.classList.contains('space-menu') || m.hidden) continue;
    menuItems(m).forEach(i => { if (i.tagName !== 'INPUT' && !i.getAttribute('role')) i.setAttribute('role', 'menuitem'); });
    if (!m.contains(document.activeElement)) requestAnimationFrame(() => menuItems(m)[0]?.focus({ preventScroll: true }));
  }
}).observe(document.body, { subtree: true, attributes: true, attributeFilter: ['hidden'] });
document.addEventListener('keydown', e => {
  const m = document.activeElement?.closest?.('.space-menu');
  if (!m || m.hidden || !['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(e.key) || document.activeElement.tagName === 'INPUT' && (e.key === 'Home' || e.key === 'End')) return;
  const items = menuItems(m); if (!items.length) return;
  e.preventDefault();
  const i = items.indexOf(document.activeElement);
  items[e.key === 'Home' ? 0 : e.key === 'End' ? items.length - 1 : (i + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length].focus();
});
// on a phone the board's filters are folded behind a button (audit U9); one that is in use keeps them open
$('#board-filter-btn').onclick = () => { const f = $('#board-filters'), open = !f.classList.contains('open'); f.classList.toggle('open', open); $('#board-filter-btn').setAttribute('aria-expanded', String(open)); };
$('#watch-every').onchange = () => { $('#watch-day').hidden = $('#watch-every').value === 'daily'; };
$('#watch-name').oninput = () => { $('#watch-folder').placeholder = '/Drafts/' + ($('#watch-name').value.trim() || '…'); };
function fillWatch(w) {
  $('#watch-id').value = w?.id ?? '';
  for (const k of ['name', 'topics', 'sources', 'audience', 'format', 'every', 'time', 'folder']) $('#watch-' + k).value = w ? (w[k] ?? '') : ({ name: 'Fil IA', every: 'weekly', time: '08:00' }[k] ?? '');
  $('#watch-day').value = String(w?.day ?? 1);
  $('#watch-every').onchange(); $('#watch-name').oninput();
  $('#watch-save').textContent = t(w ? 'Update' : 'Set up');
  $('#watch-new').hidden = !w;
  $('#watch-state').textContent = w ? t('Editing "{name}"', { name: w.name }) : '';
}
$('#watch-new').onclick = () => fillWatch(null);
$('#watch-form').onsubmit = async e => {
  e.preventDefault();
  const b = { id: $('#watch-id').value || null, day: +$('#watch-day').value };
  for (const k of ['name', 'topics', 'sources', 'audience', 'format', 'every', 'time', 'folder']) b[k] = $('#watch-' + k).value.trim();
  try { const { task } = await post('api/tasks/watch', b); toast(t('"{name}" set up: its drafts go to {folder}.', { name: task.title, folder: b.folder || '/Drafts/' + b.name })); state.watches = null; await loadTasks(); fillWatch((state.watches || []).find(w => w.id === task.id)); }
  catch (err) { toast(err.message); }
};
/** What the user rated on a routine's messages, with a way to remove a vote. */
async function showFeedback(task, box) {
  if (!box.hidden) { box.hidden = true; return; }
  try {
    const { feedback } = await api(`api/tasks/${task.id}/feedback`);
    box.innerHTML = feedback.length ? `<ul class="plain">${feedback.map(f => `<li>${f.vote > 0 ? '👍' : '👎'} <span>${esc(f.item)}</span>${f.note ? ` <span class="muted">(${esc(f.note)})</span>` : ''} <span class="muted small">${fmtTime(f.ts)}</span> <button class="btn small btn-quiet" type="button" data-id="${f.id}">${esc(t('Remove'))}</button></li>`).join('')}</ul>`
      : `<p class="muted small">${esc(t('No feedback yet: rate the lines of its messages with 👍/👎 in the chat.'))}</p>`;
    box.querySelectorAll('button[data-id]').forEach(b => b.onclick = async () => { try { await post(`api/feedback/${b.dataset.id}/delete`); b.closest('li').remove(); } catch (e) { toast(e.message); } });
    box.hidden = false;
  } catch (e) { toast(e.message); }
}
/** What a routine may do without asking after reading the web ("Always allow" on one of its requests). */
function grantLabel(g) {
  const name = g.name || (g.id ? '#' + g.id : '');
  return g.tool === 'board_add' ? t('Add tasks to the board')
    : g.tool === 'board_update' ? (g.id ? t('Update the task #{id}', { id: g.id }) : t('Update tasks'))
    : g.tool === 'board_log_time' ? (g.id ? t('Log time on the task #{id}', { id: g.id }) : t('Log time on tasks'))
    : g.tool === 'kb_save_note' ? (g.id ? t('Update the note {name}', { name }) : t('Save new notes'))
    : g.tool === 'kb_make_document' ? t('Make documents') : g.key;
}
async function loadTasks() {
  const [{ tasks }, { watches }] = await Promise.all([api('api/tasks'), api('api/tasks/watches')]);
  state.watches = watches;
  const weekly = tasks.find(t => t.title === 'Weekly review');
  if (weekly) {
    const [mm, hh, , , day] = weekly.cron.split(' ');
    $('#weekly-time').value = `${hh.padStart(2, '0')}:${mm.padStart(2, '0')}`; $('#weekly-day').value = day;
    $('#weekly-folder').value = (weekly.prompt.match(/kb_save_note \(folder "([^"]+)"/) || [])[1] || '';
    $('#weekly-save').textContent = t('Update');
    $('#weekly-run').hidden = false; $('#weekly-run').onclick = () => runTaskNow(weekly, $('#weekly-run'));
  }
  const brief = tasks.find(t => t.title === 'Morning briefing');
  if (brief) {
    const [mm, hh, , , days] = brief.cron.split(' ');
    $('#brief-time').value = `${hh.padStart(2, '0')}:${mm.padStart(2, '0')}`; $('#brief-days').value = days;
    $('#brief-save').textContent = 'Update';
    $('#brief-run').hidden = false; $('#brief-run').onclick = () => runTaskNow(brief, $('#brief-run'));
  }
  const box = $('#tasks'); box.innerHTML = '';
  auCount(tasks.length);
  if (!tasks.length) { box.innerHTML = auEmpty('workflow', 'Nothing scheduled yet', 'Turn on a template above, or just ask in the chat: « remind me tomorrow at 9 to call the bank », « every Friday at 5 pm, list my pending quotes ».'); return; }
  if (!tasks.length) { box.innerHTML = `<div class="placeholder">${esc(t('Nothing scheduled yet. Ask in chat, e.g.'))} <q>${esc(t('remind me tomorrow at 9 to call the bank'))}</q>.</div>`; return; }
  for (const t of tasks) {
    const el = document.createElement('div');
    el.className = 'task' + (t.enabled ? '' : ' paused');
    const when = t.cron ? `Repeats · <code>${esc(t.cron)}</code>` : 'Once';
    const next = t.enabled && t.next_text ? `Next: ${esc(t.next_text)}` : (t.last_run ? `Last ran ${fmtTime(t.last_run)}` : 'Paused');
    el.innerHTML = `<div><h3>${esc(t.title)}</h3><div class="when"><span class="chip">${when}</span>${t.space_name ? `<span class="chip" title="Answers in this space">${esc(t.space_name)}</span>` : ''}<span>${next}</span></div></div>
      <div class="actions">${tierSelect(t.tier, 'Model that runs this task')}${watches.some(w => w.id === t.id) ? '<button class="btn small" data-a="watch">Settings</button>' : ''}${t.feedback ? `<button class="btn small btn-quiet" data-a="feedback" title="${esc(window.t('What you rated on its messages'))}">👍👎 ${t.feedback}</button>` : ''}<button class="btn small" data-a="run" title="Run it now">Run now</button><button class="btn small" data-a="toggle">${t.enabled ? 'Pause' : 'Resume'}</button><button class="btn small btn-quiet" data-a="delete">Delete</button></div>
      <p class="prompt">${esc(t.prompt)}</p>${(t.allow || []).length ? `<div class="routine-allow small"><span class="muted">${esc(window.t('After reading the web, it may without asking:'))}</span>
        ${t.allow.map(g => `<span class="chip">${esc(grantLabel(g))}<button type="button" class="link" data-rm-grant="${esc(g.key)}" aria-label="${esc(window.t('Remove'))}" title="${esc(window.t('Ask me again'))}">✕</button></span>`).join('')}</div>` : ''}<div class="feedback-list" hidden></div>`;
    el.querySelector('select').onchange = async e => {
      try { await post(`api/tasks/${t.id}/tier`, { tier: e.target.value }); toast(`"${t.title}" will run on the ${e.target.value} tier.`); }
      catch (err) { toast(err.message); e.target.value = t.tier; }
    };
    el.querySelectorAll('button').forEach(b => b.onclick = async () => {
      if (b.dataset.rmGrant) { try { await post(`api/tasks/${t.id}/allow`, { remove: b.dataset.rmGrant }); toast(window.t('It will ask again.')); loadTasks(); } catch (e) { toast(e.message); } return; }
      if (b.dataset.a === 'run') return runTaskNow(t, b);
      if (b.dataset.a === 'feedback') return showFeedback(t, el.querySelector('.feedback-list'));
      if (b.dataset.a === 'watch') { fillWatch(watches.find(w => w.id === t.id)); $('#watch-card').open = true; $('#watch-card').scrollIntoView({ behavior: 'smooth', block: 'start' }); return; }
      try { await post(`api/tasks/${t.id}/${b.dataset.a}`); toast(b.dataset.a === 'delete' ? 'Task deleted' : (t.enabled ? 'Task paused' : 'Task resumed')); loadTasks(); }
      catch (e) { toast(e.message); }
    });
    auTaskRow(el, t, watches);
    box.append(el);
  }
}

// ---- jobs ----
/** fast / standard / deep, with the model behind each. */
function tierSelect(current, label) {
  const tiers = state.status?.tiers || {};
  return `<select class="tier-select small" aria-label="${esc(label)}" title="${esc(label)}">${['fast', 'standard', 'deep'].map(n =>
    `<option value="${n}"${n === current ? ' selected' : ''}>${n}${tiers[n] ? ' · ' + esc(shortModel(tiers[n])) : ''}</option>`).join('')}</select>`;
}

const EFFORTS = { low: 'low', medium: 'medium', high: 'high', xhigh: 'very high', max: 'max' };
function effortSelect(current) {
  return `<select class="effort-select small" aria-label="Effort" title="Effort: deeper thinking and more steps, longer and more expensive">${Object.entries(EFFORTS).map(([v, l]) =>
    `<option value="${v}"${v === current ? ' selected' : ''}>effort ${l}</option>`).join('')}</select>`;
}

const jobsFilter = (() => { try { return JSON.parse(localStorage.getItem(LSK + 'talixio.jobs') || '{}'); } catch { return {}; } })();
function saveJobsFilter() { try { localStorage.setItem(LSK + 'talixio.jobs', JSON.stringify(jobsFilter)); } catch {} }
const spaceChip = id => { const sp = spaceOf(+id); return `<span class="chip space-chip" data-space="${sp.id}" title="Show only the jobs of this space"><i class="space-dot" style="background:${esc(sp.color || 'var(--muted-foreground)')}"></i>${esc(sp.name)}</span>`; };
const tagsOf = j => (j.tags || '').split(',').filter(Boolean);

// ---- directives (the director's teams): shown as rows on the Jobs/Activity page, workers nested ----
const dirOpen = new Set(); // directive ids the user expanded (or '-id' = collapsed on purpose)
function renderDirectives(list, box = $('#directives'), refresh = loadJobs) {
  if (!box) return;
  if (box.id === 'directives' && jobsFilter.archived) { box.hidden = true; box.innerHTML = ''; return; }
  box.hidden = false; box.innerHTML = '';
  if (!list.length) { // no directive yet: a one-line hint so the director is discoverable instead of invisible until first use
    box.innerHTML = `<div class="placeholder dir-hint">🎬 ${esc(t('No directives yet.'))} ${esc(t('Ask in the chat to run a team, e.g.'))} <q>${esc(t('research our top 3 competitors and draft a one-pager on each'))}</q>. <span class="muted">${esc(t('The director runs a worker role for each part, in parallel — the roles must already exist.'))}</span></div>`;
    return;
  }
  const b = state.status?.budget;
  if (b && b.daily_limit > 0) { // the board's budget burn-down: how much of today's budget the running work is eating
    const pct = Math.min(100, Math.round(b.today / b.daily_limit * 100));
    const lvl = b.state === 'blocked' || pct >= 100 ? 'bad' : b.state === 'low' || pct >= 70 ? 'warn' : 'ok';
    const m = document.createElement('div'); m.className = 'dir-budget ' + lvl;
    m.innerHTML = `<div class="dir-budget-row"><b>${esc(t('Today’s budget'))}</b><span class="spacer"></span><span>${esc(usdf(b.today))} ${esc(t('of'))} ${esc(usdf(b.daily_limit))}${lvl !== 'ok' ? ' · ' + esc(t(lvl === 'bad' ? 'budget reached' : 'budget low')) : ''}</span></div><div class="dir-budget-bar"><i style="width:${pct}%"></i></div>`;
    box.appendChild(m);
  }
  for (const d of list) box.appendChild(dirRow(d, refresh));
}
function dirRow(d, refresh = loadJobs) {
  const el = document.createElement('div');
  el.className = 'task dir';
  const total = d.workers.length;
  const done = d.workers.filter(w => ['done', 'failed', 'cancelled'].includes(w.status)).length;
  const running = d.workers.filter(w => ['queued', 'running'].includes(w.status)).length;
  const active = ['running', 'finalizing'].includes(d.status);
  const open = dirOpen.has(d.id) || (active && running > 0 && !dirOpen.has('-' + d.id));
  const pct = total ? Math.round(done / total * 100) : (d.status === 'done' ? 100 : 0);
  el.innerHTML = `<div class="dir-head">
      <button class="dir-exp" aria-label="${esc(t('Show the workers'))}">${open ? '▾' : '▸'}</button>
      <span class="pill p${d.priority}">P${d.priority}</span><span class="chip dir-chip">${esc(t('directive'))}</span>
      <h3>${esc(d.title)}</h3>
      <span class="muted small dir-meta">${total} ${esc(t('workers'))}${running ? ` · ${running} ${esc(t('running'))}` : ''}${done ? ` · ${done} ${esc(t('done'))}` : ''}</span>
      <span class="dir-prog" title="${done}/${total}"><i style="width:${pct}%"></i></span>
      <span class="muted small dir-cost">${money(+d.cost) || '$0'}</span>
      <span class="dir-actions"></span></div>
    <div class="dir-workers"${open ? '' : ' hidden'}>${d.workers.map(w => `<div class="dir-w"><b>${esc(w.role)}</b><span class="chip no-i18n">${esc(tierLabel(w.tier))}</span><span class="pill ${w.status}">${w.status === 'running' ? '<span class="dot"></span>' : ''}${esc(w.status)}</span><span class="muted small">${money(+w.cost) || '$0'}</span>${w.note ? `<span class="muted small dir-w-note">${esc(w.note)}</span>` : ''}</div>`).join('') || `<div class="muted small">${esc(t('no workers yet'))}</div>`}</div>`;
  const wb = el.querySelector('.dir-workers'), exp = el.querySelector('.dir-exp');
  exp.onclick = () => { const o = wb.hidden; wb.hidden = !o; exp.textContent = o ? '▾' : '▸'; if (o) { dirOpen.add(d.id); dirOpen.delete('-' + d.id); } else { dirOpen.delete(d.id); dirOpen.add('-' + d.id); } };
  const act = el.querySelector('.dir-actions');
  const btn = (cls, label, title, fn) => { const b = document.createElement('button'); b.className = 'btn small ' + cls; b.textContent = label; if (title) b.title = title; b.onclick = fn; return b; };
  if (active) {
    if (d.priority > 1) act.appendChild(btn('btn-quiet', '↑ P' + (d.priority - 1), t('Raise priority'), async () => { try { await post(`api/directives/${d.id}/steer`, { action: 'prioritize', priority: d.priority - 1 }); refresh(); } catch (e) { toast(e.message); } }));
    act.appendChild(btn('btn-quiet', t('Cancel'), '', async () => { if (!confirm(t('Cancel this directive and stop its unfinished workers?'))) return; try { await post(`api/directives/${d.id}/steer`, { action: 'cancel' }); refresh(); } catch (e) { toast(e.message); } }));
  } else if (d.status === 'done') {
    act.appendChild(btn('', '👍 ' + t('Accept'), t('The roles learn from what you accept'), async () => { try { await post(`api/directives/${d.id}/rate`, { accepted: true }); toast(t('Recorded — the roles learn from it')); } catch (e) { toast(e.message); } }));
    act.appendChild(btn('btn-quiet', t('Not useful'), '', async () => { try { await post(`api/directives/${d.id}/rate`, { accepted: false }); toast(t('Recorded')); } catch (e) { toast(e.message); } }));
  }
  if (d.result) { const det = document.createElement('details'); det.className = 'dir-result'; det.innerHTML = `<summary>${esc(t('Combined result'))}</summary><div class="doc">${md(d.result)}</div>`; el.appendChild(det); }
  return el;
}
function updateDirBar(list) {
  const bar = $('#dir-bar'); if (!bar) return;
  const acts = (list || []).filter(d => d.status ? ['running', 'finalizing'].includes(d.status) : true);
  if (!acts.length) { bar.hidden = true; return; }
  const workers = acts.reduce((n, d) => n + (d.running != null ? d.running : (d.workers || []).filter(w => ['queued', 'running'].includes(w.status)).length), 0);
  const b = state.status?.budget;
  const left = b && b.daily_limit > 0 ? ` · $${Math.max(0, b.daily_limit - b.today).toFixed(2)} ${t('left today')}` : '';
  bar.hidden = false;
  bar.innerHTML = `<span class="dir-bar-ic">🎬</span><span class="dir-bar-txt">${acts.length} ${esc(t(acts.length === 1 ? 'directive' : 'directives'))} · ${workers} ${esc(t('worker(s) running'))}${esc(left)}</span><span class="dir-bar-go">${esc(t('Open'))} ▸</span>`;
  bar.onclick = () => { location.hash = '#jobs'; };
}

async function loadJobs() {
  const q = new URLSearchParams();
  if (jobsFilter.space != null && jobsFilter.space !== '') q.set('space', jobsFilter.space);
  if (jobsFilter.tag) q.set('tag', jobsFilter.tag);
  if (jobsFilter.archived) q.set('archived', '1');
  if (jobsFilter.q) q.set('q', jobsFilter.q);
  const { jobs, directives, tags, archived_count, archive_days } = await api('api/jobs?' + q);
  renderDirectives(directives || []);
  updateDirBar(directives || []);
  const s = state.status;
  if (s) $('#jobs-help').textContent = t('Research and multi-step work the assistant runs in the background: up to {n} at once, each capped at {cap}. The report comes back in the chat.', { n: s.max_parallel_jobs, cap: '$' + s.job_max_usd.toFixed(2) });
  else if (s) $('#jobs-help').textContent = `Sub-agents the assistant starts for research and multi-step work: up to ${s.max_parallel_jobs} at once, each capped at $${s.job_max_usd.toFixed(2)} unless you give a budget (up to $${(+s.job_max_usd_limit).toFixed(2)}, Settings → Budget). Results come back in the chat of the space that started them; a job stopped by its cap can Continue from where it stopped.`;
  // filters: space, tags
  const sel = $('#jobs-space');
  sel.innerHTML = `<option value="">All spaces</option>` + state.spaces.filter(x => !x.archived || x.id === +jobsFilter.space).map(x => `<option value="${x.id}">${esc(x.name)}</option>`).join('');
  sel.value = jobsFilter.space ?? '';
  sel.onchange = () => { jobsFilter.space = sel.value; saveJobsFilter(); loadJobs(); };
  const arch = $('#jobs-archived');
  arch.options[1].textContent = (archived_count ? t('Archived ({n})', { n: archived_count }) : t('Archived'));
  arch.title = t('Finished jobs go to the archive on their own after {n} days.', { n: archive_days });
  arch.value = jobsFilter.archived ? '1' : '';
  arch.onchange = () => { jobsFilter.archived = !!arch.value; saveJobsFilter(); loadJobs(); };
  const search = $('#jobs-search');
  if (document.activeElement !== search) search.value = jobsFilter.q || '';
  search.oninput = () => { clearTimeout(search.t); search.t = setTimeout(() => { jobsFilter.q = search.value.trim(); saveJobsFilter(); loadJobs(); }, 300); };
  const all = $('#jobs-archive-all');
  all.hidden = !!jobsFilter.archived || !jobs.some(j => !['queued', 'running'].includes(j.status));
  all.onclick = async () => {
    if (!confirm(t('Archive every finished job of this view? Their reports stay in the library, and you find them again under Archived.'))) return;
    try { const r = await post('api/jobs/archive-finished', { space: jobsFilter.space ?? '', tag: jobsFilter.tag || '' }); toast(t('{n} job(s) archived', { n: r.count })); loadJobs(); } catch (e) { toast(e.message); }
  };
  const names = Object.keys(tags || {});
  if (jobsFilter.tag && !names.includes(jobsFilter.tag)) names.unshift(jobsFilter.tag);
  $('#jobs-tags').innerHTML = names.length ? names.map(t => `<button type="button" class="tag${t === jobsFilter.tag ? ' on' : ''}" data-tag="${esc(t)}">#${esc(t)}${tags?.[t] ? ` <small>${tags[t]}</small>` : ''}</button>`).join('') : '<span class="muted small">No tags yet: the assistant tags the jobs it starts, and you can add yours.</span>';
  $('#jobs-tags').querySelectorAll('.tag').forEach(b => b.onclick = () => { jobsFilter.tag = jobsFilter.tag === b.dataset.tag ? '' : b.dataset.tag; saveJobsFilter(); loadJobs(); });
  const box = $('#jobs'); box.innerHTML = '';
  const filtered = (jobsFilter.space ?? '') !== '' || jobsFilter.tag || jobsFilter.q || jobsFilter.archived;
  auJobsHint(!jobs.length && !filtered && !(directives || []).length);
  if (!jobs.length && !filtered && !(directives || []).length) return; // one empty state: auJobsHint's
  if (!jobs.length) {
    if (!filtered && (directives || []).length) return; // a directive is running: its card is the content, not "no jobs yet" (audit U11)
    box.innerHTML = filtered ? '<div class="placeholder">No job matches these filters. <a href="#jobs" data-a="clear">Show them all</a></div>'
      : '<div class="placeholder">No jobs yet. Ask for research, e.g. <q>compare the three best e-bikes under €2000</q>.</div>';
    box.querySelector('[data-a=clear]')?.addEventListener('click', e => { e.preventDefault(); jobsFilter.space = ''; jobsFilter.tag = ''; jobsFilter.q = ''; jobsFilter.archived = false; saveJobsFilter(); loadJobs(); });
    return;
  }
  for (const j of jobs) {
    const el = document.createElement('div');
    el.className = 'task job' + (+j.archived ? ' archived' : '');
    const busy = ['queued', 'running'].includes(j.status);
    const reportHtml = j.report ? (j.report.deleted ? `<span class="muted">${esc(t('Report note deleted from the library'))}</span>`
      : `${md(`[${j.report.name.replace(/[[\]]/g, '')}](/files/${j.report.id})`)}<span class="muted">${esc(j.report.folder)}</span>`) : '';
    const routineHtml = (j.routines || []).map(r => `<a class="chip" href="#tasks" title="${esc(t('A routine runs this job again'))}">⏰ ${r.cron ? esc(t('scheduled')) : esc(t('once'))}${+r.enabled ? '' : ' · ' + esc(t('paused'))}</a>`).join('');
    const moreHtml = busy ? '' : `<div class="more">${j.kind === 'agent' ? `<button class="btn small btn-quiet" data-a="schedule" title="${esc(t('Run it again on a schedule, as a routine'))}">${esc(t('Schedule…'))}</button>` : ''}`
      + `<button class="btn small btn-quiet" data-a="archive">${esc(t(+j.archived ? 'Unarchive' : 'Archive'))}</button><button class="btn small btn-quiet" data-a="delete">${esc(t('Delete'))}</button></div>`;
    const dur = j.started ? Math.max(1, Math.round(((j.finished || Date.now() / 1000) - j.started))) : null;
    const durText = dur == null ? 'waiting' : dur < 90 ? dur + ' s' : Math.round(dur / 60) + ' min';
    const tagHtml = () => tagsOf(j).map(t => `<span class="tag small" data-tag="${esc(t)}">#${esc(t)}</span>`).join('') + '<button type="button" class="tag small add" data-a="tags" title="Edit the tags">＋ tag</button>';
    el.innerHTML = `<div><h3>${esc(j.title)}</h3><div class="when"><span class="pill ${j.status}">${j.status === 'running' ? '<span class="dot"></span>' : ''}${j.status}</span>
        ${spaceChip(j.space)}<span class="chip no-i18n">${esc(tierLabel(j.tier))}</span>${j.kind === 'agent' ? `<span class="chip" title="Effort">${esc(EFFORTS[j.effort || state.status?.job_effort] || j.effort || '')}</span>` : ''}<span>${money(+j.cost_usd) || '$0'} of ${+j.max_cost_usd > 0 ? '$' + (+j.max_cost_usd).toFixed(2) : 'no cap'}</span><span>${durText}</span><span>${fmtTime(j.created)}</span>${j.parent ? `<span class="chip" title="Carries on from job #${j.parent}">continues #${j.parent}</span>` : ''}</div>
        <div class="jtags">${tagHtml()}</div>${reportHtml || routineHtml ? `<div class="jreport">${reportHtml ? '📄 ' + reportHtml : ''}${routineHtml}</div>` : ''}</div>
      <div class="actions">${['queued', 'running'].includes(j.status) ? '<button class="btn small" data-a="cancel">Cancel</button>'
        : j.kind !== 'reflect' ? `${tierSelect(j.tier, 'Model for running it again')}${j.kind === 'agent' ? effortSelect(j.effort || state.status?.job_effort || 'medium') : ''}<label class="cap" title="Cost cap for running it again (up to $${(+(state.status?.job_max_usd_limit ?? 10)).toFixed(2)})">$<input class="small" type="number" min="0.05" step="0.5" value="${(+j.max_cost_usd > 0 ? (j.status === 'failed' && /cost cap/.test(j.result || '') ? Math.min(+j.max_cost_usd * 2, +(state.status?.job_max_usd_limit ?? 10) || +j.max_cost_usd * 2) : +j.max_cost_usd) : (+(state.status?.job_max_usd) || 2)).toFixed(2)}" aria-label="Cost cap ($)"></label>${j.kind === 'agent' ? `<button class="btn small${j.status === 'failed' && /cost cap/.test(j.result || '') ? ' btn-primary' : ''}" data-a="continue" title="Carry on from where it stopped, with the cap and effort chosen here">Continue</button>` : ''}<button class="btn small" data-a="rerun" title="Start over with the same instructions">Run again</button>` : ''}${moreHtml}</div>
      <details><summary>${j.result ? 'Report and instructions' : 'Instructions'}</summary>
        ${j.result ? `<div class="doc-label">Report</div><div class="doc">${md(j.result)}</div>` : ''}
        <details class="instr"${j.result ? '' : ' open'}><summary class="doc-label">Instructions</summary><div class="doc">${md(j.instructions)}</div></details></details>`;
    el.querySelector('.space-chip').addEventListener('click', () => { jobsFilter.space = String(j.space); saveJobsFilter(); loadJobs(); });
    const wireTags = () => {
      el.querySelectorAll('.jtags .tag[data-tag]').forEach(t => t.onclick = () => { jobsFilter.tag = t.dataset.tag; saveJobsFilter(); loadJobs(); });
      el.querySelector('[data-a=tags]').onclick = () => {
        const box = el.querySelector('.jtags');
        box.innerHTML = `<input class="tag-input small" type="text" value="${esc(tagsOf(j).join(', '))}" placeholder="tags, separated by commas" aria-label="Tags">`;
        const inp = box.querySelector('input'); inp.focus(); inp.select();
        let done = false;
        const save = async keep => {
          if (done) return; done = true;
          if (keep) { try { const r = await post(`api/jobs/${j.id}/tags`, { tags: inp.value }); j.tags = r.job.tags; } catch (e) { toast(e.message); } }
          box.innerHTML = tagHtml(); wireTags();
          if (keep) loadJobs();
        };
        inp.onkeydown = e => { if (e.key === 'Enter') save(true); if (e.key === 'Escape') save(false); };
        inp.onblur = () => save(true);
      };
    };
    wireTags();
    el.querySelector('[data-a=cancel]')?.addEventListener('click', async () => {
      try { await post(`api/jobs/${j.id}/cancel`); toast('Job cancelled'); loadJobs(); } catch (e) { toast(e.message); }
    });
    el.querySelector('[data-a=archive]')?.addEventListener('click', async () => {
      try { await post(`api/jobs/${j.id}/archive`, { archived: !+j.archived }); toast(t(+j.archived ? 'Back in the list' : 'Archived: find it again under Archived')); loadJobs(); } catch (e) { toast(e.message); }
    });
    el.querySelector('[data-a=delete]')?.addEventListener('click', async () => {
      if (!confirm(t('Delete job "{title}" for good? Its report note stays in the library.', { title: j.title }))) return;
      try { await post(`api/jobs/${j.id}/delete`); toast(t('Job deleted')); loadJobs(); } catch (e) { toast(e.message); }
    });
    el.querySelector('[data-a=schedule]')?.addEventListener('click', () => {
      if (el.querySelector('.jsched')) return el.querySelector('.jsched').remove();
      const p = document.createElement('div'); p.className = 'jsched';
      const days = [1, 2, 3, 4, 5, 6, 0].map(d => `<option value="${d}">${esc(new Date(2024, 0, 7 + d).toLocaleDateString(undefined, { weekday: 'long' }))}</option>`).join('');
      p.innerHTML = `<select class="small" data-f="rep" aria-label="${esc(t('Repeat'))}"><option value="week">${esc(t('Every week'))}</option><option value="day">${esc(t('Every day'))}</option><option value="weekdays">${esc(t('Every weekday'))}</option><option value="month">${esc(t('Every month, on the 1st'))}</option><option value="once">${esc(t('Once'))}</option></select>`
        + `<select class="small" data-f="dow" aria-label="${esc(t('Day'))}">${days}</select><input class="small" data-f="date" type="date" aria-label="${esc(t('Date'))}" hidden><input class="small" data-f="time" type="time" aria-label="${esc(t('Time'))}" value="08:00">`
        + `<button class="btn small btn-primary" data-f="ok">${esc(t('Schedule'))}</button><span class="muted">${esc(t('Same instructions, model, effort and cap; the report comes in the chat and in the library.'))}</span>`;
      const f = n => p.querySelector(`[data-f=${n}]`);
      const sync = () => { f('dow').hidden = f('rep').value !== 'week'; f('date').hidden = f('rep').value !== 'once'; };
      f('rep').onchange = sync; sync();
      f('date').value = new Date(Date.now() + 864e5).toISOString().slice(0, 10);
      f('ok').onclick = async () => {
        const [hh, mm] = (f('time').value || '08:00').split(':').map(Number), rep = f('rep').value;
        const body = rep === 'once' ? { at: `${f('date').value} ${f('time').value || '08:00'}` }
          : { cron: `${mm} ${hh} ${rep === 'month' ? 1 : '*'} * ${rep === 'week' ? f('dow').value : rep === 'weekdays' ? '1-5' : '*'}` };
        try { const r = await post(`api/jobs/${j.id}/schedule`, body); toast(t('Routine made: next run {when}. Pause or delete it in Routines.', { when: new Date(r.task.next_run * 1000).toLocaleString(LOCALE, { dateStyle: 'medium', timeStyle: 'short' }) })); loadJobs(); } catch (e) { toast(e.message); }
      };
      el.append(p);
    });
    el.querySelector('[data-a=continue]')?.addEventListener('click', async () => {
      const effort = el.querySelector('.effort-select')?.value || '', max_usd = parseFloat(el.querySelector('.cap input').value);
      try {
        const r = await post(`api/jobs/${j.id}/continue`, { effort, max_usd: isNaN(max_usd) ? null : max_usd });
        toast(`Job #${r.id} carries on from where #${j.id} stopped: the report will come in the chat.`); loadJobs();
      } catch (e) { toast(e.message); }
    });
    el.querySelector('[data-a=rerun]')?.addEventListener('click', async () => {
      const tier = el.querySelector('.tier-select').value, effort = el.querySelector('.effort-select')?.value || '', max_usd = parseFloat(el.querySelector('.cap input').value);
      try {
        const r = await post(`api/jobs/${j.id}/rerun`, { tier, effort, max_usd: isNaN(max_usd) ? null : max_usd });
        toast(`Running again (job #${r.id}, ${tier} tier${effort ? ', effort ' + (EFFORTS[effort] || effort) : ''}): the report will come in the chat.`); loadJobs();
      } catch (e) { toast(e.message); }
    });
    auJobRow(el, j);
    box.append(el);
  }
  clearTimeout(loadJobs.t);
  if (jobs.some(j => ['queued', 'running'].includes(j.status)) && location.hash === '#jobs') loadJobs.t = setTimeout(() => { if (!document.querySelector('.tag-input')) loadJobs().catch(() => {}); }, 4000);
}

// ---- Automations and Jobs (redesign D11) ----
// docs/design/redesign/maquettes/pages/automatiser (automatisations.html, travaux.html). Each page gets
// a top bar (.au-bar) with its name (the subtab of the page shown; the other page's subtab is a link at its end, so ids,
// hrefs and the router's .active stay), Automations gets two tabs, On a schedule and Periodic checks (the periodic checks of
// Usage move here: the same nodes, ids and handlers), the long headers give way to one sentence, the templates sit in a grid
// above « Your automations », each page has one empty state, and the rows take Lucide icons, a state with its icon and, for a
// job, the cost against its cap. Only the labels are renamed (Routines → Automations, Missions → Background work).
const JOB_ICONS = { done: 'circle-check-big', running: 'loader-circle', failed: 'circle-alert', queued: 'hourglass', cancelled: 'circle-x' };
let auTab = 'sched';
/** The one empty state of a page: an icon, a title, a sentence and Ask in the chat. */
function auEmpty(ic, title, text, extra = '') {
  return `<div class="placeholder au-empty"><span class="au-tile">${icon(ic)}</span><h3>${esc(t(title))}</h3><p>${esc(t(text))}</p>${extra}`
    + `<button type="button" class="btn btn-primary au-ask-chat">${icon('message-square-plus')}<span>${esc(t('Ask in the chat'))}</span></button></div>`;
}
const auAsk = () => paletteGo('chat').then(() => $('#input').focus());
function auCount(n) { const c = $('#view-tasks .au-count'); if (c) c.textContent = n ? String(n) : ''; }
function auSetTab(tab) {
  auTab = tab; const v = $('#view-tasks'); v.dataset.auTab = tab;
  v.querySelectorAll('.au-tabs [data-au-tab]').forEach(b => { const on = b.dataset.auTab === tab; b.setAttribute('aria-selected', String(on)); b.tabIndex = on ? 0 : -1; });
  if (tab === 'checks') loadHeartbeats().catch(e => toast(e.message));
  if (tab === 'watchers') loadWatchers().catch(e => toast(e.message));
}
/** Automations: a row's icon (what kind of automation) and its state. */
function auTaskRow(el, task, watches) {
  const ic = watches.some(w => w.id === task.id) ? 'globe' : task.title === 'Morning briefing' ? 'sun' : task.title === 'Weekly review' ? 'calendar' : !task.cron ? 'bell' : 'repeat';
  el.insertAdjacentHTML('afterbegin', `<span class="au-ic">${icon(ic)}</span>`);
  el.children[1].insertAdjacentHTML('afterend', task.enabled ? `<span class="au-st">${icon('clock')}<span>${esc(t('Planned'))}</span></span>`
    : `<span class="au-st">${icon('circle-pause')}<span>${esc(t('Paused'))}</span></span>`);
}
/** Jobs: the row's icon, its state with an icon, its cost against the cap; what runs it again goes into its details. */
function auJobRow(el, j) {
  const main = el.firstElementChild, when = main.querySelector('.when'), pill = when.querySelector('.pill');
  el.insertAdjacentHTML('afterbegin', `<span class="au-ic">${icon(j.report && !j.report.deleted ? 'file-text' : 'search')}</span>`);
  const st = document.createElement('span'); st.className = 'au-jst';
  pill.querySelector('.dot')?.remove(); pill.insertAdjacentHTML('afterbegin', icon(JOB_ICONS[j.status] || 'circle-dashed')); st.append(pill);
  when.querySelector(':scope > span:not([class])')?.remove(); // the cost, shown against the cap below
  const cap = +j.max_cost_usd, pct = cap > 0 ? Math.min(100, +j.cost_usd / cap * 100) : 0;
  const cost = document.createElement('span'); cost.className = 'au-cost' + (pct >= 100 ? ' full' : '');
  cost.innerHTML = `<span><b class="no-i18n">${esc(money(+j.cost_usd) || '$0')}</b> <span class="au-of">${esc(t('of'))} ${cap > 0 ? `<span class="no-i18n">$${cap.toFixed(2)}</span>` : esc(t('no cap'))}</span></span>`
    + `<span class="progress"><span style="width:${pct.toFixed(1)}%"></span></span>`;
  main.after(st, cost);
  const acts = el.querySelector(':scope > .actions'), det = el.querySelector(':scope > details');
  const capped = j.status === 'failed' && /cost cap/.test(j.result || '');
  const again = document.createElement('div'); again.className = 'au-again';
  for (const x of [...acts.children]) if (!x.matches('[data-a=cancel]') && !(capped && x.matches('[data-a=continue]'))) again.append(x);
  const more = again.querySelector('.more');
  if (again.children.length > (more ? 1 : 0)) det.append(again);
  if (more) det.append(more);
  more?.querySelector('[data-a=delete]')?.classList.add('au-danger');
}
/** Jobs: the directives' hint is a quiet note; with no job and no directive at all, it is the page's one empty state. */
function auJobsHint(empty) {
  const box = $('#directives'), hint = box.querySelector('.dir-hint'); if (!hint) return;
  const teams = `${esc(t('No directives yet.'))} ${esc(t('Ask in the chat to run a team, e.g.'))} <q>${esc(t('research our top 3 competitors and draft a one-pager on each'))}</q>`;
  if (empty) {
    box.innerHTML = auEmpty('activity', 'No background jobs yet', 'When a request takes time (comparing offers, reading many documents, searching the web), the assistant hands it to a job and brings the report back to the chat. Try: « compare the five most used invoicing tools for small businesses ».', `<p class="au-teams">${teams}</p>`);
    box.firstElementChild.classList.add('dir-hint'); return;
  }
  hint.outerHTML = `<div class="dir-hint au-note">${icon('users')}<span>${teams}</span></div>`;
}
function automationsNext() {
  const tv = $('#view-tasks'), jv = $('#view-jobs');
  for (const v of [tv, jv]) {
    const nav = v.querySelector('.subtabs'), bar = document.createElement('div'); bar.className = 'au-bar';
    nav.querySelector('a[data-view=tasks]').innerHTML = `${icon('workflow')}<span>${esc(t('Automations'))}</span>`;
    nav.querySelector('a[data-view=jobs]').innerHTML = `${icon('activity')}<span>${esc(t('Background work'))}</span>`;
    bar.append(nav); v.prepend(bar);
  }
  document.addEventListener('click', e => { if (e.target.closest?.('.au-ask-chat, .au-ask')) auAsk(); });
  // Automations: the tabs, Ask in the chat, a short header, the templates, then the rows
  const tbar = tv.querySelector('.au-bar');
  tbar.insertAdjacentHTML('beforeend', `<div class="au-tabs tabs" role="tablist" aria-label="${esc(t('Automations'))}">`
    + `<button type="button" class="tab" role="tab" data-au-tab="sched" aria-controls="tasks">${esc(t('On a schedule'))} <span class="au-count no-i18n"></span></button>`
    + `<button type="button" class="tab" role="tab" data-au-tab="checks" aria-controls="heartbeats">${esc(t('Periodic checks'))}</button>`
    + `<button type="button" class="tab" role="tab" data-au-tab="watchers" aria-controls="watchers">${esc(t('Watchers'))}</button></div>`
    + `<button type="button" class="btn btn-quiet small au-ask" aria-label="${esc(t('Ask in the chat'))}">${icon('message-square-plus')}<span>${esc(t('Ask in the chat'))}</span></button>`);
  const tabs = [...tbar.querySelectorAll('.au-tabs [data-au-tab]')];
  tabs.forEach((b, i) => {
    b.onclick = () => auSetTab(b.dataset.auTab);
    b.onkeydown = e => { if (!['ArrowLeft', 'ArrowRight'].includes(e.key)) return; const n = tabs[(i + (e.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length]; n.focus(); n.click(); };
  });
  tv.querySelector('.page-head p').innerHTML = `${esc(t('What the assistant does for you at set times: reminders, briefings, reports, watches.'))} <a href="#board">${esc(t('Things to do are in Tasks.'))}</a>`;
  const tpl = document.createElement('div'); tpl.className = 'au-templates';
  $('#briefing-card').before(Object.assign(document.createElement('h3'), { className: 'au-h', textContent: t('Ready to use') }), tpl);
  for (const [id, ic] of [['briefing-card', 'sun'], ['weekly-card', 'calendar'], ['watch-card', 'globe']]) {
    const c = $('#' + id); tpl.append(c);
    c.querySelector('b').insertAdjacentHTML('beforebegin', `<span class="au-tile">${icon(ic)}</span>`);
  }
  $('#tasks').before(Object.assign(document.createElement('h3'), { className: 'au-h', textContent: t('Your automations') }));
  // the periodic checks, moved from Usage: the same nodes (#hb-run, #hb-info, #heartbeats keep their handlers)
  const checks = document.createElement('section'); checks.className = 'au-checks';
  checks.innerHTML = `<div class="card au-hb"><span class="au-tile">${icon('history')}</span><div class="au-hb-body"></div></div><h3 class="au-h">${esc(t('Latest checks'))}</h3>`;
  checks.querySelector('.au-hb-body').append($('#view-activity .hb-head'), $('#hb-info'));
  checks.append($('#heartbeats'));
  tv.append(checks);
  tv.append(watchersSection());
  auSetTab(auTab);
  // Jobs: Archive finished in the bar, the search with its icon, a short header
  const all = $('#jobs-archive-all'); all.innerHTML = `${icon('archive')}<span>${esc(t('Archive finished'))}</span>`; all.setAttribute('aria-label', t('Archive finished')); jv.querySelector('.au-bar').append(all);
  const s = $('#jobs-search'), wrap = document.createElement('label'); wrap.className = 'au-search';
  s.before(wrap); wrap.append(s); wrap.insertAdjacentHTML('afterbegin', icon('search'));
  s.placeholder = t('Search a job');
  $('#jobs-help').textContent = t('Research and multi-step work the assistant runs in the background. The report comes back in the chat.');
}

// ---- rich text editor: edits like a document, stores Markdown ----
const RTE_BLOCKS = new Set(['P', 'DIV', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'UL', 'OL', 'BLOCKQUOTE', 'PRE', 'HR', 'TABLE', 'SECTION', 'ARTICLE', 'HEADER', 'FOOTER', 'FIGURE', 'MAIN', 'ASIDE', 'NAV', 'DL']);
/** HTML (the editor, or something pasted) → Markdown that md() renders back the same way. */
function htmlToMd(root) {
  const escText = t => t.replace(/\\/g, '\\\\').replace(/([*`[\]]|~~)/g, '\\$1');
  const wrap = (mark, s) => { const m = s.match(/^(\s*)([\s\S]*?)(\s*)$/); return m[2] ? `${m[1]}${mark}${m[2]}${mark}${m[3]}` : s; };
  const inline = node => { let s = ''; for (const n of node.childNodes) s += inl(n); return s; };
  const inl = n => {
    if (n.nodeType === 3) return escText(n.nodeValue.replace(/ /g, ' ').replace(/[ \t\r\n]+/g, ' '));
    if (n.nodeType !== 1) return '';
    switch (n.tagName) {
      case 'B': case 'STRONG': return wrap('**', inline(n));
      case 'I': case 'EM': return wrap('*', inline(n));
      case 'S': case 'STRIKE': case 'DEL': return wrap('~~', inline(n));
      case 'CODE': case 'KBD': case 'TT': return '`' + n.textContent.replace(/`/g, "'") + '`';
      case 'BR': return '\n';
      case 'A': {
        const href = n.classList.contains('cite') ? `/files/${n.dataset.file}${n.dataset.page ? '#p' + n.dataset.page : ''}` : n.getAttribute('href') || '';
        const text = inline(n).trim() || href;
        if (!/^(https?:|\/files\/|tel:|sms:|mailto:|geo:|spotify:|deezer:|tg:|sgnl:|uber:|homeassistant:)/.test(href) && !INTENT_HREF.test(href)) return text;
        return `[${n.classList.contains('action') ? '▶ ' : ''}${text.replace(/[[\]]/g, '')}](${href.replace(/ /g, '%20').replace(/\)/g, '%29')})`;
      }
      case 'SPAN': return n.classList.contains('check') ? '' : inline(n);
      case 'IMG': case 'SVG': case 'svg': case 'STYLE': case 'SCRIPT': case 'BUTTON': return '';
      default: return RTE_BLOCKS.has(n.tagName) || n.tagName === 'LI' ? '\n' + block(n) + '\n' : inline(n);
    }
  };
  const para = s => s.split('\n').map(l => l.trim()).filter((l, i, a) => l || (i > 0 && i < a.length - 1))
    .map(l => l.replace(/^(#|[-+*]\s|&gt;|>|\d+[.)]\s)/, m => '\\' + m)).join('\n').replace(/\n{2,}/g, '\n');
  const blocks = node => {
    const parts = []; let text = '';
    const flush = () => { const p = para(text); if (p.trim()) parts.push(p); text = ''; };
    for (const n of node.childNodes) {
      if (n.nodeType === 1 && (RTE_BLOCKS.has(n.tagName) || n.tagName === 'LI')) { flush(); const b = block(n); if (b.trim()) parts.push(b); }
      else text += inl(n);
    }
    flush();
    return parts.join('\n\n');
  };
  const list = (n, depth) => {
    const ordered = n.tagName === 'OL'; let i = +(n.getAttribute('start') || 1); const lines = [];
    for (const li of n.children) {
      if (li.tagName === 'UL' || li.tagName === 'OL') { lines.push(list(li, depth + 1)); continue; }
      if (li.tagName !== 'LI') continue;
      let text = ''; const subs = [];
      for (const c of li.childNodes) {
        if (c.nodeType === 1 && (c.tagName === 'UL' || c.tagName === 'OL')) subs.push(list(c, depth + 1));
        else if (c.nodeType === 1 && RTE_BLOCKS.has(c.tagName)) text += ' ' + inline(c);
        else text += inl(c);
      }
      const task = li.classList.contains('chk') ? (li.dataset.done === '1' ? '[x] ' : '[ ] ') : '';
      lines.push('   '.repeat(depth) + (ordered ? `${i++}. ` : '- ') + task + text.replace(/\s*\n\s*/g, ' ').trim());
      lines.push(...subs);
    }
    return lines.join('\n');
  };
  const block = n => {
    switch (n.tagName) {
      case 'H1': case 'H2': case 'H3': return '# ' + inline(n).replace(/\s+/g, ' ').trim();
      case 'H4': return '## ' + inline(n).replace(/\s+/g, ' ').trim();
      case 'H5': return '### ' + inline(n).replace(/\s+/g, ' ').trim();
      case 'H6': return '#### ' + inline(n).replace(/\s+/g, ' ').trim();
      case 'UL': case 'OL': return list(n, 0);
      case 'LI': return '- ' + inline(n).trim();
      case 'BLOCKQUOTE': return blocks(n).split('\n').map(l => l ? '> ' + l : '>').join('\n');
      case 'PRE': return '```\n' + n.textContent.replace(/\n$/, '') + '\n```';
      case 'HR': return '---';
      case 'TABLE': {
        const rows = [...n.querySelectorAll('tr')].map(tr => [...tr.children].map(td => inline(td).replace(/\s+/g, ' ').trim().replace(/\|/g, '\\|')));
        if (!rows.length) return '';
        const w = Math.max(...rows.map(r => r.length));
        const line = r => '| ' + Array.from({ length: w }, (_, k) => r[k] ?? '').join(' | ') + ' |';
        return [line(rows[0]), '|' + ' --- |'.repeat(w), ...rows.slice(1).map(line)].join('\n');
      }
      default: return blocks(n);
    }
  };
  return blocks(root).replace(/\n{3,}/g, '\n\n').trim();
}

/** A Markdown editor that looks like the result. rte.value / rte.value = '...'; opts.source opens on the Markdown. */
function makeRte(box, opts = {}) {
  box.innerHTML = `<div class="rte-bar" role="toolbar" aria-label="Formatting">
      <button type="button" data-c="bold" title="Bold (Ctrl+B)"><b>B</b></button><button type="button" data-c="italic" title="Italic (Ctrl+I)"><i>I</i></button>
      <button type="button" data-c="strike" title="Strikethrough"><s>S</s></button><button type="button" data-c="h" title="Heading">H</button>
      <span class="sep"></span><button type="button" data-c="ul" title="List">•</button><button type="button" data-c="ol" title="Numbered list">1.</button>
      <button type="button" data-c="task" title="Checklist">☑</button><button type="button" data-c="quote" title="Quote">❝</button>
      <button type="button" data-c="code" title="Code">&lt;/&gt;</button><button type="button" data-c="link" title="Link">🔗</button>
      <span class="spacer"></span><button type="button" data-c="src" title="Edit the Markdown source" class="src">MD</button></div>
    <div class="rte-area doc" contenteditable="true" role="textbox" aria-multiline="true" aria-label="${opts.label ? 'Content' : 'Description'}" data-placeholder="${opts.label ? 'Write here…' : 'Details, steps, links… (checklists count as progress)'}"></div>
    <textarea class="rte-src" hidden aria-label="${opts.label ? 'Content (Markdown)' : 'Description (Markdown)'}" spellcheck="true"></textarea>`;
  const area = box.querySelector('.rte-area'), src = box.querySelector('.rte-src');
  let srcMode = false;
  const load = markdown => {
    area.innerHTML = md(markdown || '');
    area.querySelectorAll('li > span.check:first-child').forEach(s => {
      const li = s.parentElement; li.classList.add('chk'); li.dataset.done = s.classList.contains('done') ? '1' : '0';
      if (s.nextSibling?.nodeType === 3) s.nextSibling.nodeValue = s.nextSibling.nodeValue.replace(/^\s+/, '');
      s.remove();
    });
    area.querySelectorAll('a').forEach(a => a.setAttribute('contenteditable', 'false'));
    box.classList.toggle('empty', !markdown);
  };
  const exec = (c, v = null) => { area.focus(); document.execCommand(c, false, v); };
  const blockOf = () => { const n = getSelection().anchorNode; const el = n && (n.nodeType === 1 ? n : n.parentElement); return el && area.contains(el) ? el : null; };
  try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch {}
  box.querySelector('.rte-bar').addEventListener('mousedown', e => { if (e.target.closest('button') && !e.target.closest('.src')) e.preventDefault(); }); // keep the selection
  box.querySelector('.rte-bar').addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b) return;
    const el = blockOf();
    switch (b.dataset.c) {
      case 'bold': exec('bold'); break;
      case 'italic': exec('italic'); break;
      case 'strike': exec('strikeThrough'); break;
      case 'h': exec('formatBlock', el?.closest('h3,h4,h5') ? 'p' : 'h3'); break;
      case 'ul': exec('insertUnorderedList'); break;
      case 'ol': exec('insertOrderedList'); break;
      case 'quote': exec('formatBlock', el?.closest('blockquote') ? 'p' : 'blockquote'); break;
      case 'task': {
        let li = el?.closest('li');
        if (!li) { exec('insertUnorderedList'); li = blockOf()?.closest('li'); if (li) { li.classList.add('chk'); li.dataset.done = '0'; } }
        else { const on = !li.classList.contains('chk'); li.parentElement.querySelectorAll(':scope > li').forEach(x => { x.classList.toggle('chk', on); x.dataset.done = x.dataset.done || '0'; }); }
        break;
      }
      case 'code': { const t = getSelection().toString(); if (t.includes('\n')) exec('insertHTML', `<pre><code>${esc(t)}</code></pre><p><br></p>`); else exec('insertHTML', `<code>${esc(t || 'code')}</code>&nbsp;`); break; }
      case 'link': {
        const url = prompt('Link address (https://…)', 'https://');
        if (url && /^(https?:|mailto:|tel:)/i.test(url.trim())) { if (getSelection().isCollapsed) exec('insertHTML', `<a href="${esc(url.trim())}">${esc(url.trim())}</a>&nbsp;`); else exec('createLink', url.trim()); }
        break;
      }
      case 'src':
        srcMode = !srcMode;
        if (srcMode) { src.value = htmlToMd(area); src.style.height = Math.max(area.offsetHeight, 140) + 'px'; } else load(src.value);
        area.hidden = srcMode; src.hidden = !srcMode; b.classList.toggle('on', srcMode);
        box.querySelectorAll('.rte-bar button:not(.src)').forEach(x => x.disabled = srcMode);
        (srcMode ? src : area).focus();
        break;
    }
    box.classList.remove('empty');
  });
  area.addEventListener('click', e => { // tick a checklist item
    const li = e.target.closest('li.chk');
    if (li && e.target === li && e.offsetX < 22) { li.dataset.done = li.dataset.done === '1' ? '0' : '1'; }
  });
  area.addEventListener('keyup', e => {
    if (e.key === 'Enter') { const li = blockOf()?.closest('li.chk'); if (li && !li.textContent.trim()) li.dataset.done = '0'; }
  });
  area.addEventListener('input', () => box.classList.toggle('empty', !area.textContent.trim() && !area.querySelector('li,hr,table')));
  area.addEventListener('paste', e => { // keep the structure of what is pasted, never its scripts or styles
    e.preventDefault();
    const html = e.clipboardData.getData('text/html'), text = e.clipboardData.getData('text/plain');
    if (html) {
      const doc = new DOMParser().parseFromString(html, 'text/html');
      exec('insertHTML', md(htmlToMd(doc.body)));
    } else exec('insertText', text);
  });
  return {
    get value() { return srcMode ? src.value.trim() : htmlToMd(area); },
    set value(v) {
      srcMode = !!opts.source; area.hidden = srcMode; src.hidden = !srcMode; box.querySelector('.src').classList.toggle('on', srcMode);
      box.querySelectorAll('.rte-bar button:not(.src)').forEach(x => x.disabled = srcMode);
      if (srcMode) { src.value = v || ''; area.innerHTML = ''; } else load(v);
    },
    focus() { (srcMode ? src : area).focus(); },
  };
}

// ---- tasks board ----
const PRIO = { 1: 'Critical', 2: 'High', 3: 'Normal', 4: 'Low', 5: 'Someday' };
const BICON = { due: icon('calendar'), load: icon('timer'), check: icon('square-check-big'), lock: icon('lock'), warn: icon('triangle-alert'), cal: icon('calendar-days') };
const boardPrefs = (() => { try { return JSON.parse(localStorage.getItem(LSK + 'talixio.board') || '{}'); } catch { return {}; } })();
const saveBoardPrefs = () => { try { localStorage.setItem(LSK + 'talixio.board', JSON.stringify(boardPrefs)); } catch {} };
const fmtH = h => h == null ? '' : h === 0 ? '0h' : h >= 7 && h % 7 === 0 ? `${h / 7}d` : h < 1 ? `${Math.round(h * 60)}m` : `${+h.toFixed(2)}h`;
const fmtDay = d => { if (!d) return ''; const t = new Date(d + 'T12:00:00'); return t.toLocaleDateString(LOCALE, { day: 'numeric', month: 'short', ...(t.getFullYear() !== new Date().getFullYear() ? { year: 'numeric' } : {}) }); };
const today = () => { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
const dueClass = c => { if (!c.due_date || c.status === 'done') return ''; const t = today(); if (c.due_date < t) return 'late'; const soon = new Date(); soon.setDate(soon.getDate() + 3); return c.due_date <= soon.toISOString().slice(0, 10) ? 'soon' : ''; };
const board = { cards: [], refs: {}, statuses: {} };

// The board view chosen now. A load still on its way when another view is chosen (the 30 s refresh, a quick second
// click) draws nothing: it used to draw its view over the newer one (1.70.0).
const boardMode = () => ['overall', 'calendar', 'today', 'week', 'list'].includes(boardPrefs.mode) ? boardPrefs.mode : 'board';
async function loadBoard() {
  if ([...document.querySelectorAll('#board-filters input, #board-filters select')].some(e => e.value && e.selectedIndex !== 0)) $('#board-filters').classList.add('open'); // a filter in use stays in sight on a phone
  if (!state.spaces.length) await loadSpaces();
  if (boardPrefs.space === undefined) boardPrefs.space = String(state.space);
  const sel = $('#board-space');
  sel.innerHTML = `<option value="">All spaces</option>` + state.spaces.filter(x => !x.archived || String(x.id) === boardPrefs.space).map(x => `<option value="${x.id}">${esc(x.name)}</option>`).join('');
  if (![...sel.options].some(o => o.value === boardPrefs.space)) boardPrefs.space = '0';
  sel.value = boardPrefs.space;
  sel.onchange = () => { boardPrefs.space = sel.value; boardPrefs.tag = ''; saveBoardPrefs(); loadBoard(); };
  const mode = boardMode();
  document.querySelectorAll('#view-board .seg button[data-mode]').forEach(b => { b.classList.toggle('on', b.dataset.mode === mode); b.setAttribute('aria-selected', b.dataset.mode === mode); b.onclick = () => { boardPrefs.mode = b.dataset.mode; saveBoardPrefs(); loadBoard(); }; });
  bindBoardFilters(mode);
  $('#board-new').onclick = () => openCard(null, { space: boardPrefs.space === '' ? state.space : +boardPrefs.space });
  $('#board-trash').onclick = showBoardTrash;
  $('#board-changes').onclick = showBoardChanges;
  const sp = boardPrefs.space === '' ? '' : `space=${boardPrefs.space}`;
  if (mode === 'overall') { const d = await api('api/board/portfolio'); if (boardMode() !== mode) return; await renderOverall(d); } // arbitration is across all spaces
  else if (mode === 'calendar') await renderCalendar();
  else if (mode === 'today') await renderToday();
  else if (mode === 'week') await renderWeek();
  else {
    const d = await api(`api/board?${sp}`);
    if (boardMode() !== mode) return;
    Object.assign(board, d);
    boardTags(d.tags || {});
    mode === 'list' ? renderTaskList() : renderBoard();
  }
  if (mode !== 'list') { listSel.clear(); $('#list-bulk')?.remove(); }
  sel.hidden = mode === 'overall';
  clearTimeout(loadBoard.t);
  loadBoard.t = setTimeout(() => { if (location.hash.startsWith('#board') && !listSel.size && !$('#card-dialog').open && !$('#move-sheet').open && !document.querySelector('.dragging, .qadd.typing, .qa-in:focus, #board.picking')) loadBoard().catch(() => {}); }, 30000);
}

/* Filters shared by the Today, Board, List, Week and Month views: words, one tag, a priority floor; the board can also be sorted. */
const boardFiltered = () => !!(boardPrefs.q || boardPrefs.tag || boardPrefs.prio);
function cardMatches(c) {
  const P = boardPrefs;
  if (P.tag && !(c.tags || []).includes(P.tag)) return false;
  if (P.prio && c.priority > +P.prio) return false;
  if (P.q) {
    const hay = fold([c.code, c.title, c.body, c.location, ...(c.tags || []).map(x => '#' + x)].join(' '));
    if (!fold(P.q).split(/\s+/).filter(Boolean).every(w => hay.includes(w))) return false;
  }
  return true;
}
/** Agenda events have no tag or priority: they show only while those filters are off, and must match the words. */
function eventMatches(e) {
  if (boardPrefs.tag || boardPrefs.prio) return false;
  const hay = fold(`${e.title} ${e.location || ''}`);
  return fold(boardPrefs.q).split(/\s+/).filter(Boolean).every(w => hay.includes(w));
}
/** Keeps the cards that pass the filters, and says how many were left out. */
function filterCards(cards) {
  const shown = cards.filter(cardMatches);
  const cnt = $('#board-count');
  cnt.textContent = boardFiltered() ? t('{a} of {b} tasks', { a: shown.length, b: cards.length }) : '';
  return shown;
}
function sortCards(cards) {
  const k = boardPrefs.bsort, due = c => (c.due_date || c.start_date || '9999') + (c.start_time || '99');
  if (k === 'prio') return [...cards].sort((a, b) => a.priority - b.priority || due(a).localeCompare(due(b)));
  if (k === 'due') return [...cards].sort((a, b) => due(a).localeCompare(due(b)) || a.priority - b.priority);
  if (k === 'title') return [...cards].sort((a, b) => a.title.localeCompare(b.title, LOCALE));
  return cards;
}
/** Tag picker: type to find among all the tags (most used first), plus the few most used as one-click chips. */
function boardTags(counts) {
  const names = Object.keys(counts).sort((a, b) => counts[b] - counts[a] || a.localeCompare(b));
  $('#board-tag-list').innerHTML = names.map(x => `<option value="${esc(x)}">${counts[x]}</option>`).join('');
  boardTags.known = new Set(names);
  const top = $('#board-tag-top');
  top.innerHTML = boardPrefs.tag ? `<button type="button" class="tag on" data-tag="" title="Remove this filter">#<span class="no-i18n">${esc(boardPrefs.tag)}</span> ✕</button>`
    : names.slice(0, 5).map(x => `<button type="button" class="tag" data-tag="${esc(x)}">#<span class="no-i18n">${esc(x)}</span> <small>${counts[x]}</small></button>`).join('');
  top.querySelectorAll('[data-tag]').forEach(b => b.onclick = () => setBoardTag(b.dataset.tag));
}
const tagCounts = cards => { const n = {}; for (const c of cards) for (const x of c.tags || []) n[x] = (n[x] || 0) + 1; return n; };
function setBoardTag(tag) { boardPrefs.tag = String(tag || '').replace(/^#+/, '').trim().toLowerCase(); $('#board-tag').value = ''; saveBoardPrefs(); loadBoard(); }
function bindBoardFilters(mode) {
  const P = boardPrefs, q = $('#board-q'), tag = $('#board-tag'), prio = $('#board-prio'), sort = $('#board-sort');
  if (P.lprio && !P.prio) { P.prio = P.lprio; } delete P.lprio; // the list's own priority filter moved here
  $('#board-filters').hidden = mode === 'overall';
  sort.hidden = mode !== 'board';
  if (document.activeElement !== q) q.value = P.q || '';
  q.oninput = () => { clearTimeout(loadBoard.qt); loadBoard.qt = setTimeout(() => { P.q = q.value.trim(); saveBoardPrefs(); loadBoard(); }, 250); };
  tag.placeholder = P.tag ? t('# Other tag') : t('# Tag');
  tag.oninput = () => { const v = tag.value.replace(/^#+/, '').trim().toLowerCase(); if (boardTags.known?.has(v)) setBoardTag(v); };
  tag.onkeydown = e => { if (e.key === 'Enter' && tag.value.trim()) { e.preventDefault(); setBoardTag(tag.value); } else if (e.key === 'Escape') tag.value = ''; };
  prio.value = P.prio || ''; prio.onchange = () => { P.prio = prio.value; saveBoardPrefs(); loadBoard(); };
  sort.value = P.bsort || ''; sort.onchange = () => { P.bsort = sort.value; saveBoardPrefs(); loadBoard(); };
  $('#board-clear').hidden = !boardFiltered();
  $('#board-clear').onclick = () => { P.q = ''; P.tag = ''; P.prio = ''; q.value = ''; saveBoardPrefs(); loadBoard(); };
  $('#board-count').textContent = '';
}

function cardHtml(c, opts = {}) {
  const sp = spaceOf(c.space), waits = c.depends_on.filter(d => board.refs[d] && board.refs[d].status !== 'done' && !board.refs[d].deleted_at);
  const warn = c.warnings.filter(w => w.kind !== 'waiting' && w.kind !== 'overdue');
  const bits = [];
  if (c.start_time) bits.push(`<span class="kb ${dueClass(c)}" title="${esc(c.start_time)}${c.end_time ? '–' + esc(c.end_time) : ''}">${BICON.due}${fmtDay(c.start_date || c.due_date)} ${esc(c.start_time)}</span>`);
  else if (c.due_date) bits.push(`<span class="kb ${dueClass(c)}" title="${esc(t('Due {b}{c}', { b: c.due_date, c: c.start_date ? t(', starts') + ' ' + c.start_date : '' }))}">${BICON.due}${fmtDay(c.due_date)}</span>`);
  if (c.estimate_hours != null || c.spent_hours) bits.push(`<span class="kb${c.estimate_hours && c.spent_hours > c.estimate_hours ? ' late' : ''}" title="Workload${c.spent_hours ? ': ' + fmtH(c.spent_hours) + ' spent' : ''}${c.estimate_hours != null ? ' of ' + fmtH(c.estimate_hours) + ' planned' : ''}">${BICON.load}${c.spent_hours ? fmtH(c.spent_hours) + '/' : ''}${fmtH(c.estimate_hours) || '?'}</span>`);
  if (c.checklist.total) bits.push(`<span class="kb${c.checklist.done === c.checklist.total ? ' ok' : ''}" title="Checklist">${BICON.check}${c.checklist.done}/${c.checklist.total}</span>`);
  if (waits.length) bits.push(`<span class="kb wait" title="Waits for ${esc(waits.map(d => board.refs[d].code + ' ' + board.refs[d].title).join(', '))}">${BICON.lock}${esc(waits.map(d => board.refs[d].code).join(', '))}</span>`);
  if (warn.length) bits.push(`<span class="kb late" title="${esc(warn.map(w => w.text).join('\n'))}">${BICON.warn}</span>`);
  if (c.in_calendar) bits.push(`<span class="kb" title="Shown in your calendar">${BICON.cal}</span>`);
  return `<div class="kc-top"><span class="code">${esc(c.code)}</span>${opts.space ? `<span class="kc-space"><i style="background:${esc(sp.color || 'var(--muted-foreground)')}"></i>${esc(sp.name)}</span>` : ''}<span class="prio p${c.priority}" title="P${c.priority} · ${PRIO[c.priority]}">P${c.priority}</span></div>
    <div class="kc-title">${esc(c.title)}</div>${bits.length ? `<div class="kc-meta">${bits.join('')}</div>` : ''}${c.tags.length ? `<div class="kc-tags">${c.tags.map(t => `<span>#${esc(t)}</span>`).join('')}</div>` : ''}`;
}

function renderBoard() {
  const root = $('#board'); root.className = 'board'; root.innerHTML = '';
  $('#board-summary').hidden = true;
  const all = boardPrefs.space === '', shown = sortCards(filterCards(board.cards));
  if (all && board.cards.length) {
    // one row per space, so each space's work stays readable side by side
    root.className = 'board lanes';
    const ids = [...new Set(shown.map(c => c.space))].sort((x, y) => state.spaces.findIndex(s => s.id === x) - state.spaces.findIndex(s => s.id === y));
    const hidden = new Set(boardPrefs.lanesHidden || []);
    for (const sid of ids) {
      const sp = spaceOf(sid), cards = shown.filter(c => c.space === sid);
      const open = cards.filter(c => c.status !== 'done'), load = open.reduce((a, c) => a + Math.max(0, (c.estimate_hours || 0) - (c.spent_hours || 0)), 0);
      const lane = document.createElement('section'); lane.className = 'klane' + (hidden.has(sid) ? ' folded' : ''); lane.dataset.space = sid;
      lane.innerHTML = `<button type="button" class="klane-h" title="Fold or unfold this space" aria-expanded="${!hidden.has(sid)}"><span class="chev" aria-hidden="true">▾</span><i style="background:${esc(sp.color || 'var(--muted-foreground)')}"></i><b class="no-i18n">${esc(sp.name)}</b><span class="muted small">${t('{a} open', { a: open.length })}${load ? ' · ' + fmtH(Math.round(load * 4) / 4) : ''}</span></button><div class="klane-row"></div>`;
      lane.querySelector('.klane-h').onclick = () => { hidden.has(sid) ? hidden.delete(sid) : hidden.add(sid); boardPrefs.lanesHidden = [...hidden]; saveBoardPrefs(); lane.classList.toggle('folded'); lane.querySelector('.klane-h').setAttribute('aria-expanded', !hidden.has(sid)); };
      const row = lane.querySelector('.klane-row');
      for (const [st, label] of Object.entries(board.statuses)) row.append(boardCol(st, label, cards.filter(c => c.status === st), sid, root));
      root.append(lane);
    }
    if (!ids.length) root.append(Object.assign(document.createElement('p'), { className: 'muted', textContent: t('No task matches these filters.') }));
    return;
  }
  for (const [st, label] of Object.entries(board.statuses)) root.append(boardCol(st, label, shown.filter(c => c.status === st), all ? null : +boardPrefs.space, root));
  if (!board.cards.length) {
    $('#board-summary').hidden = false;
    $('#board-summary').innerHTML = '<p class="muted small">No tasks yet. Add one in a column, or ask in the chat: <q>add a task: repaint the kitchen before December, about 2 days</q>.</p>';
  }
}

/** One status column of the board (of one space's row when all spaces are shown). space: where tasks added or dropped here go. */
function boardCol(st, label, cards, space, root) {
  const load = cards.reduce((a, c) => a + (c.estimate_hours || 0), 0);
  const col = document.createElement('section');
  col.className = `kcol s-${st}`; col.dataset.status = st;
  col.innerHTML = `<header><b>${label}</b><span class="muted small">${cards.length}${load ? ' · ' + fmtH(load) : ''}</span></header><div class="kcards"></div>`;
  const list = col.querySelector('.kcards');
  for (const c of cards) {
    const el = document.createElement('article');
    el.className = `kcard p${c.priority}`; el.dataset.id = c.id; el.dataset.space = c.space; el.draggable = !coarse(); el.tabIndex = 0;
    el.innerHTML = cardHtml(c, { space: space == null }) + '<button type="button" class="icon-btn kmore" aria-label="More actions" title="More actions">⋯</button>';
    el.querySelector('.kmore').onclick = e => { e.stopPropagation(); openMoveSheet(c); };
    bindLongPress(el, () => openMoveSheet(c));
    el.onclick = () => openCard(c.id);
    el.onkeydown = e => { if (e.key === 'Enter' && e.target === el) openCard(c.id); };
    el.ondragstart = e => { el.classList.add('dragging'); e.dataTransfer.setData('text/plain', String(c.id)); e.dataTransfer.effectAllowed = 'move'; };
    el.ondragend = () => { el.classList.remove('dragging'); document.querySelectorAll('.kdrop').forEach(x => x.remove()); };
    list.append(el);
  }
  if (!cards.length) list.innerHTML = `<p class="kempty muted small">${st === 'idea' ? 'Ideas for later' : st === 'blocked' ? 'Nothing blocked' : st === 'done' ? 'Done in the last 2 weeks' : 'Nothing here'}</p>`;
  // drag and drop between and within columns (and between the rows of spaces)
  const marker = () => { let m = col.querySelector('.kdrop'); if (!m) { m = document.createElement('div'); m.className = 'kdrop'; } return m; };
  const beforeEl = y => [...list.querySelectorAll('.kcard:not(.dragging)')].find(k => { const r = k.getBoundingClientRect(); return y < r.top + r.height / 2; });
  col.ondragover = e => { e.preventDefault(); const b = beforeEl(e.clientY); const m = marker(); document.querySelectorAll('.kdrop').forEach(x => x !== m && x.remove()); b ? list.insertBefore(m, b) : list.append(m); };
  col.ondragleave = e => { if (!col.contains(e.relatedTarget)) col.querySelector('.kdrop')?.remove(); };
  col.ondrop = async e => {
    e.preventDefault();
    const id = +e.dataTransfer.getData('text/plain'); const b = beforeEl(e.clientY);
    col.querySelector('.kdrop')?.remove();
    if (!id) return;
    const c = board.cards.find(x => x.id === id);
    try {
      if (c && space != null && c.space !== space) { const r = await post(`api/board/${id}`, { space, version: c.version }); toast(t('{a} moved to {b}: now {c}', { a: c.code, b: spaceOf(space).name, c: r.card.code })); }
      await post(`api/board/${id}/move`, { status: st, before: b ? +b.dataset.id : null });
    } catch (err) { toast(err.message); }
    loadBoard();
  };
  if (space != null) col.append(quickAdd({ compact: true, placeholder: '+ Add a task', label: `Add a task to ${label}`, defaults: () => ({ space, status: st }),
    onAdded: () => loadBoard().then(() => root.querySelector(`${root.classList.contains('lanes') ? `.klane[data-space="${space}"] ` : ''}.kcol.s-${st} .qa-in`)?.focus()) }));
  return col;
}

/** List: every task as a row, with quick views, filters, grouping, and changes to several tasks at once. */
const listSel = new Set();
const LIST_VIEWS = { all: 'All', week: 'This week', urgent: 'Critical & high', waiting: 'Waiting', nodate: 'No date' };
const LIST_SORT = { code: 'Code', title: 'Title', space: 'Space', prio: 'Prio', due: 'Due', load: 'Load', status: 'Status' };
function listWaits(c) { return c.status === 'blocked' || c.depends_on.some(d => board.refs[d] && board.refs[d].status !== 'done' && !board.refs[d].deleted_at); }
function listDueGroup(c) {
  if (c.status === 'done') return 'Done';
  const d = c.due_date || c.start_date, t0 = today();
  if (!d) return 'No date';
  if (d < t0) return 'Overdue';
  if (d === t0) return 'Today';
  return d <= addDays(t0, 6) ? 'Next 7 days' : 'Later';
}
function renderTaskList() {
  const root = $('#board'); root.className = 'tlist'; root.innerHTML = '';
  $('#board-summary').hidden = true;
  const P = boardPrefs, all = P.space === '';
  P.lview = LIST_VIEWS[P.lview] ? P.lview : 'all'; P.lsort ||= 'due'; P.lgroup ||= 'due';
  const t0 = today(), week = addDays(t0, 6);
  const known = new Set(board.cards.map(c => c.id)); [...listSel].forEach(id => known.has(id) || listSel.delete(id));
  let cards = filterCards(board.cards).filter(c => {
    if (P.lstatus === 'open' || !P.lstatus) { if (c.status === 'done') return false; } else if (P.lstatus !== 'any' && c.status !== P.lstatus) return false;
    const d = c.due_date || c.start_date;
    return P.lview === 'week' ? c.status !== 'done' && d && d <= week
      : P.lview === 'urgent' ? c.priority <= 2 && c.status !== 'done'
      : P.lview === 'waiting' ? c.status !== 'done' && listWaits(c)
      : P.lview === 'nodate' ? !d && c.status !== 'done' : true;
  });
  const st = Object.keys(board.statuses), dir = P.ldesc ? -1 : 1;
  const key = {
    code: c => c.code, title: c => c.title.toLowerCase(), space: c => spaceOf(c.space).name.toLowerCase(), prio: c => c.priority,
    due: c => (c.due_date || c.start_date || '9999') + (c.start_time || '99'), load: c => c.estimate_hours ?? 1e9, status: c => st.indexOf(c.status),
  }[P.lsort] || (c => c.code);
  cards.sort((a, b) => { const x = key(a), y = key(b); return (x < y ? -1 : x > y ? 1 : a.priority - b.priority || a.id - b.id) * dir; });

  // toolbar: quick views, filters, grouping
  const bar = document.createElement('div'); bar.className = 'tl-bar';
  bar.innerHTML = `<div class="tl-views" role="group" aria-label="Quick views">${Object.entries(LIST_VIEWS).map(([k, v]) => `<button type="button" class="fchip${P.lview === k ? ' on' : ''}" data-v="${k}" aria-pressed="${P.lview === k}">${v}</button>`).join('')}</div>
    <div class="tl-filters">
      <label>Status <select class="small" data-f="lstatus"><option value="open">Not done</option><option value="any">All</option>${st.map(k => `<option value="${k}">${board.statuses[k]}</option>`).join('')}</select></label>
      <label>Group by <select class="small" data-f="lgroup"><option value="due">Due date</option><option value="status">Status</option><option value="space">Space</option><option value="prio">Priority</option><option value="none">Nothing</option></select></label>
    </div>`;
  bar.querySelectorAll('[data-v]').forEach(b => b.onclick = () => { P.lview = b.dataset.v; saveBoardPrefs(); renderTaskList(); });
  bar.querySelectorAll('select[data-f]').forEach(x => { x.value = P[x.dataset.f] || x.options[0].value; x.onchange = () => { P[x.dataset.f] = x.value; saveBoardPrefs(); renderTaskList(); }; });
  root.append(bar);
  root.append(quickAdd({ placeholder: 'Add a task: call Alex tomorrow 9am #sales', showSpace: all, defaults: () => ({ space: all ? state.space : +P.space }), onAdded: () => loadBoard().then(() => root.querySelector('.qa-in')?.focus()) }));

  const head = document.createElement('div'); head.className = 'tl-row tl-head' + (all ? '' : ' one');
  const allOn = cards.length && cards.every(c => listSel.has(c.id));
  head.innerHTML = `<span><input type="checkbox" aria-label="Select all shown"${allOn ? ' checked' : ''}></span>` + Object.entries(LIST_SORT).filter(([k]) => all || k !== 'space')
    .map(([k, v]) => `<button type="button" class="tl-sort c-${k}${P.lsort === k ? ' on' : ''}" data-s="${k}" aria-sort="${P.lsort === k ? (P.ldesc ? 'descending' : 'ascending') : 'none'}"><span>${v}</span>${P.lsort === k ? (P.ldesc ? ' ↓' : ' ↑') : ''}</button>`).join('');
  head.querySelector('input').onchange = e => { cards.forEach(c => e.target.checked ? listSel.add(c.id) : listSel.delete(c.id)); renderTaskList(); };
  head.querySelectorAll('[data-s]').forEach(b => b.onclick = () => { if (P.lsort === b.dataset.s) P.ldesc = !P.ldesc; else { P.lsort = b.dataset.s; P.ldesc = false; } saveBoardPrefs(); renderTaskList(); });
  const table = document.createElement('div'); table.className = 'tl-table'; table.setAttribute('role', 'list');
  table.append(head);

  const row = c => {
    const sp = spaceOf(c.space), el = document.createElement('div');
    el.className = `tl-row p${c.priority}${listSel.has(c.id) ? ' sel' : ''}${c.status === 'done' ? ' done' : ''}${all ? '' : ' one'}`; el.dataset.id = c.id; el.tabIndex = 0; el.setAttribute('role', 'listitem');
    const waits = listWaits(c), due = c.due_date || c.start_date;
    el.innerHTML = `<span><input type="checkbox" aria-label="Select ${esc(c.code)}"${listSel.has(c.id) ? ' checked' : ''}></span>
      <span class="c-code code">${esc(c.code)}</span>
      <span class="c-title"><b class="no-i18n">${esc(c.title)}</b>${waits && c.status !== 'blocked' ? `<span class="kb wait" title="Waits for another task">${BICON.lock}</span>` : ''}${c.tags.map(x => `<small class="no-i18n">#${esc(x)}</small>`).join('')}</span>
      ${all ? `<span class="c-space"><i style="background:${esc(sp.color || 'var(--muted-foreground)')}"></i><span class="no-i18n">${esc(sp.name)}</span></span>` : ''}
      <span class="c-prio"><span class="prio p${c.priority}" title="${PRIO[c.priority]}">P${c.priority}</span></span>
      <span class="c-due ${dueClass(c)}">${due ? fmtDay(due) + (c.start_time ? ' ' + esc(c.start_time) : '') : '<span class="muted">—</span>'}</span>
      <span class="c-load">${c.estimate_hours != null || c.spent_hours ? (c.spent_hours ? fmtH(c.spent_hours) + '/' : '') + (fmtH(c.estimate_hours) || '?') : ''}</span>
      <span class="c-status"><select class="small" aria-label="Status of ${esc(c.code)}">${st.map(k => `<option value="${k}"${k === c.status ? ' selected' : ''}>${board.statuses[k]}</option>`).join('')}</select></span>`;
    const box = el.querySelector('input');
    box.onclick = e => e.stopPropagation();
    box.onchange = () => { box.checked ? listSel.add(c.id) : listSel.delete(c.id); el.classList.toggle('sel', box.checked); listBulk(); };
    const sel = el.querySelector('select');
    sel.onclick = e => e.stopPropagation();
    sel.onchange = async () => { try { await post(`api/board/${c.id}/move`, { status: sel.value }); } catch (e) { toast(e.message); } loadBoard(); };
    el.onclick = () => openCard(c.id);
    el.onkeydown = e => {
      if (e.target !== el) return;
      if (e.key === 'Enter') openCard(c.id);
      else if (e.key === 'x' || e.key === ' ') { e.preventDefault(); box.click(); box.onchange(); }
      else if (e.key === 'ArrowDown' || e.key === 'j') { e.preventDefault(); el.nextElementSibling?.focus?.(); }
      else if (e.key === 'ArrowUp' || e.key === 'k') { e.preventDefault(); el.previousElementSibling?.matches('.tl-row:not(.tl-head)') && el.previousElementSibling.focus(); }
    };
    return el;
  };
  const groupOf = {
    due: listDueGroup, status: c => board.statuses[c.status], space: c => spaceOf(c.space).name, prio: c => `P${c.priority} · ${PRIO[c.priority]}`, none: () => '',
  }[P.lgroup] || (() => '');
  const order = P.lgroup === 'due' ? ['Overdue', 'Today', 'Next 7 days', 'Later', 'No date', 'Done'] : null;
  const groups = new Map();
  for (const c of cards) { const g = groupOf(c); if (!groups.has(g)) groups.set(g, []); groups.get(g).push(c); }
  const names = order ? order.filter(g => groups.has(g)) : P.lgroup === 'status' ? st.map(k => board.statuses[k]).filter(g => groups.has(g)) : P.lgroup === 'prio' ? [...groups.keys()].sort() : [...groups.keys()];
  for (const g of names) {
    const list = groups.get(g);
    if (g) {
      const h = document.createElement('div'); h.className = 'tl-group' + (g === 'Overdue' ? ' late' : '');
      const load = list.reduce((a, c) => a + Math.max(0, (c.estimate_hours || 0) - (c.spent_hours || 0)), 0);
      h.innerHTML = `<b${P.lgroup === 'space' ? ' class="no-i18n"' : ''}>${esc(g)}</b><span class="muted small">${list.length}${load ? ' · ' + fmtH(Math.round(load * 4) / 4) : ''}</span>`;
      table.append(h);
    }
    list.forEach(c => table.append(row(c)));
  }
  root.append(table);
  if (!cards.length) root.append(Object.assign(document.createElement('p'), { className: 'muted tl-empty', textContent: board.cards.length ? t('No task matches these filters.') : t('No tasks yet.') }));
  listBulk();
}

/** The bar of actions on the selected rows of the list. */
function listBulk() {
  let bar = $('#list-bulk');
  if (!listSel.size) { bar?.remove(); return; }
  const P = boardPrefs;
  if (!bar) {
    bar = document.createElement('div'); bar.id = 'list-bulk'; bar.className = 'tl-bulk'; bar.setAttribute('role', 'toolbar'); bar.setAttribute('aria-label', 'Selected tasks');
    $('#view-board').append(bar);
  }
  bar.innerHTML = `<b class="tl-n"></b>
    <select class="small" data-b="status" aria-label="Set status"><option value="">Set status…</option>${Object.entries(board.statuses).map(([k, v]) => `<option value="${k}">${v}</option>`).join('')}</select>
    <label class="tl-date"><span>Reschedule</span> <input class="small" type="date" data-b="due" aria-label="New due date"></label>
    <select class="small" data-b="priority" aria-label="Priority"><option value="">Priority…</option>${Object.entries(PRIO).map(([k, v]) => `<option value="${k}">P${k} · ${v}</option>`).join('')}</select>
    <select class="small" data-b="space" aria-label="Move to space"><option value="">Move to space…</option>${state.spaces.filter(x => !x.archived).map(x => `<option value="${x.id}">${esc(x.name)}</option>`).join('')}</select>
    <form class="tl-tag"><input data-b="tag" placeholder="Add a tag" aria-label="Add a tag" autocomplete="off" size="9"><button class="btn small" type="submit">Add</button></form>
    <button type="button" class="btn small btn-quiet danger" data-b="trash">Move to trash</button>
    <button type="button" class="icon-btn" data-b="clear" aria-label="Clear the selection" title="Clear the selection (Esc)">✕</button>`;
  bar.querySelector('.tl-n').textContent = t('{a} selected', { a: listSel.size });
  const run = async (label, fn) => {
    const ids = [...listSel]; let ok = 0, err = '';
    bar.classList.add('busy');
    for (const id of ids) { const c = board.cards.find(x => x.id === id); if (!c) continue; try { await fn(c); ok++; } catch (e) { err = `${c.code}: ${e.message}`; } }
    bar.classList.remove('busy');
    if (err) toast(err); else toast(t(label, { a: ok }));
    return ids;
  };
  const upd = body => c => post(`api/board/${c.id}`, { ...body, version: c.version });
  const done = () => { listSel.clear(); loadBoard(); };
  bar.querySelector('[data-b=status]').onchange = async e => { const v = e.target.value; if (!v) return; await run('{a} task(s) updated', c => post(`api/board/${c.id}/move`, { status: v })); done(); };
  bar.querySelector('[data-b=priority]').onchange = async e => { const v = +e.target.value; if (!v) return; await run('{a} task(s) updated', upd({ priority: v })); done(); };
  bar.querySelector('[data-b=space]').onchange = async e => { const v = e.target.value; if (v === '') return; await run('{a} task(s) moved', upd({ space: +v })); done(); };
  bar.querySelector('[data-b=due]').onchange = async e => {
    const v = e.target.value; if (!v) return;
    await run('{a} task(s) rescheduled', c => upd({ due_date: v, ...(c.start_date && c.start_date > v ? { start_date: v } : {}) })(c)); done();
  };
  bar.querySelector('.tl-tag').onsubmit = async e => {
    e.preventDefault(); const v = bar.querySelector('[data-b=tag]').value.trim().replace(/^#/, ''); if (!v) return;
    await run('{a} task(s) updated', c => c.tags.includes(v) ? Promise.resolve() : upd({ tags: [...c.tags, v].join(', ') })(c)); done();
  };
  bar.querySelector('[data-b=trash]').onclick = async () => {
    const ids = await run('{a} task(s) moved to the trash', c => post(`api/board/${c.id}/delete`));
    listSel.clear(); loadBoard();
    toastAction(t('{a} task(s) moved to the trash', { a: ids.length }), 'Undo', async () => { for (const id of ids) { try { await post(`api/board/${id}/restore`); } catch {} } loadBoard(); });
  };
  bar.querySelector('[data-b=clear]').onclick = () => { listSel.clear(); renderTaskList(); };
}
document.addEventListener('keydown', e => {
  if (e.key === 'Escape' && listSel.size && !document.querySelector('dialog[open]') && location.hash.startsWith('#board')) { listSel.clear(); if (boardPrefs.mode === 'list') renderTaskList(); else $('#list-bulk')?.remove(); }
});

/** General's view: every open task, in the overall order you set; workload per space. */
async function renderOverall(d) {
  board.refs = d.refs;
  const root = $('#board'); root.className = 'overall'; root.innerHTML = '';
  const ranked = d.cards.filter(c => c.global_rank != null), rest = d.cards.filter(c => c.global_rank == null);
  const per = {};
  for (const c of d.cards) { const p = per[c.space] ||= { n: 0, h: 0, late: 0 }; p.n++; p.h += Math.max(0, (c.estimate_hours || 0) - (c.spent_hours || 0)); if (dueClass(c) === 'late') p.late++; }
  const sum = $('#board-summary'); sum.hidden = !d.cards.length;
  sum.innerHTML = Object.entries(per).map(([s, p]) => { const sp = spaceOf(+s); return `<span class="chip"><i class="space-dot" style="background:${esc(sp.color || 'var(--muted-foreground)')}"></i>${esc(sp.name)}: ${p.n} open${p.h ? ' · ' + fmtH(Math.round(p.h * 4) / 4) + ' left' : ''}${p.late ? ` · <b class="late">${p.late} late</b>` : ''}</span>`; }).join('');
  const save = async ids => { try { await post('api/board/order', { ids }); } catch (e) { toast(e.message); } loadBoard(); };
  const row = (c, i) => {
    const el = document.createElement('div'); el.className = 'orow' + (i == null ? ' unranked' : ''); el.dataset.id = c.id;
    el.draggable = i != null;
    el.innerHTML = `${i != null ? `<span class="grip" title="Drag to reorder">⋮⋮</span><b class="rank">${i + 1}</b>` : ''}<div class="ocard kcard p${c.priority}">${cardHtml(c, { space: true })}</div>
      <span class="oacts">${i != null ? `<button type="button" class="icon-btn" data-a="up" title="Up" aria-label="Up">↑</button><button type="button" class="icon-btn" data-a="down" title="Down" aria-label="Down">↓</button><button type="button" class="icon-btn" data-a="out" title="Take out of the order" aria-label="Take out of the order">×</button>`
        : '<button type="button" class="btn small" data-a="in">Add to the order</button>'}</span>`;
    el.querySelector('.ocard').onclick = () => openCard(c.id);
    const ids = ranked.map(x => x.id);
    el.querySelector('[data-a=up]')?.addEventListener('click', () => { if (i > 0) { [ids[i - 1], ids[i]] = [ids[i], ids[i - 1]]; save(ids); } });
    el.querySelector('[data-a=down]')?.addEventListener('click', () => { if (i < ids.length - 1) { [ids[i + 1], ids[i]] = [ids[i], ids[i + 1]]; save(ids); } });
    el.querySelector('[data-a=out]')?.addEventListener('click', async () => { try { await post(`api/board/${c.id}/unrank`); } catch (e) { toast(e.message); } loadBoard(); });
    el.querySelector('[data-a=in]')?.addEventListener('click', () => save([...ids, c.id]));
    if (i != null) {
      el.ondragstart = e => { el.classList.add('dragging'); e.dataTransfer.setData('text/plain', String(c.id)); };
      el.ondragend = () => el.classList.remove('dragging');
      el.ondragover = e => { e.preventDefault(); el.classList.add('over'); };
      el.ondragleave = () => el.classList.remove('over');
      el.ondrop = e => { e.preventDefault(); const from = +e.dataTransfer.getData('text/plain'); const next = ids.filter(x => x !== from); next.splice(next.indexOf(c.id), 0, from); save(next); };
    }
    return el;
  };
  const h = (t, p) => { const x = document.createElement('div'); x.className = 'ohead'; x.innerHTML = `<b>${t}</b><span class="muted small">${p}</span>`; return x; };
  const ask = document.createElement('button'); ask.type = 'button'; ask.className = 'btn small'; ask.textContent = 'Ask the assistant for a proposal';
  ask.onclick = async () => { location.hash = '#chat'; if (state.space !== 0) await switchSpace(0); $('#input').value = 'Look at all my open tasks across spaces and propose an overall order (deadlines, dependencies, priorities, workload). Explain briefly, and set it only once I agree.'; autosize(); $('#input').focus(); };
  root.append(ask);
  root.append(h('Overall order', ranked.length ? 'What to do first, across your spaces. Drag, or use the arrows. The assistant in General can propose an order: ask it to arbitrate.' : 'Nothing ordered yet. Add tasks from below, or ask the assistant in General: <q>arbitrate my tasks across spaces</q>.'));
  ranked.forEach((c, i) => root.append(row(c, i)));
  if (rest.length) { root.append(h('Not in the order', `${rest.length} open tasks, by priority and due date`)); rest.forEach(c => root.append(row(c, null))); }
  if (!d.cards.length) root.append(Object.assign(document.createElement('p'), { className: 'muted', textContent: 'No open tasks.' }));
}

// ---- today, quick add, move sheet ----
/** What a finished sign-in says, from POST api/oauth/back (see the boot code). */
function oauthBack(k, g, forMail) {
  if (k === 'google') {
    toast(g === 'connected' ? 'Google Calendar connected.' : g);
    if (g === 'connected') setTimeout(() => { showSection('accounts'); $('#google-card').scrollIntoView({ block: 'center' }); }, 600);
  } else if (k === 'microsoft') {
    toast(g !== 'connected' ? g : forMail ? 'Microsoft account connected for mail.' : 'Outlook connected.');
    if (g === 'connected') setTimeout(() => {
      const group = state.setGroups?.find(x => x.id === forMail);
      showSection(group ? group.section : 'accounts');
      (document.querySelector(`.ms-mail[data-purpose="${CSS.escape(forMail)}"]`) || $('#microsoft-card')).scrollIntoView({ block: 'center' });
    }, 600);
  } else if (k === 'mcp') {
    toast(g.startsWith('connected:') ? `Connected to ${g.slice(10)}: its tools are available from the next message.` : g);
    setTimeout(() => { showSection('accounts'); $('#mcp-card').scrollIntoView({ block: 'center' }); }, 600);
  } else {
    toast(g === 'connected' ? 'Spotify connected.' : g);
    setTimeout(() => { showSection('accounts'); $('#spotify-card').scrollIntoView({ block: 'center' }); }, 600);
  }
}
function toastAction(text, label, fn) {
  toast(text); const t = $('#toast'), b = document.createElement('button');
  b.type = 'button'; b.className = 'toast-act'; b.textContent = label; b.onclick = () => { t.hidden = true; fn(); };
  t.append(' ', b); clearTimeout(toast.timer); toast.timer = setTimeout(() => (t.hidden = true), 7000);
}
const isoDay = d => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const addDays = (k, n) => { const d = new Date(k + 'T12:00:00'); d.setDate(d.getDate() + n); return isoDay(d); };
const nextMonday = () => { const d = new Date(); d.setDate(d.getDate() + (((8 - d.getDay()) % 7) || 7)); return isoDay(d); };
const STATUS_LABEL = () => board.statuses && Object.keys(board.statuses).length ? board.statuses : { idea: 'Ideas', todo: 'To do', doing: 'In progress', blocked: 'Blocked', done: 'Done' };
const coarse = () => matchMedia('(pointer: coarse)').matches;

/** Move a card to day k (null: no date). A due date shifts, with its start; otherwise the start, or a new due date. */
async function rescheduleCard(c, k) {
  const body = { version: c.version };
  if (k === null) { body.due_date = null; body.start_date = null; body.start_time = null; body.end_time = null; }
  else if (c.due_date) {
    if (c.due_date === k) return false;
    body.due_date = k;
    if (c.start_date) body.start_date = addDays(c.start_date, Math.round((Date.parse(k) - Date.parse(c.due_date)) / 864e5));
  } else if (c.start_date) { if (c.start_date === k) return false; body.start_date = k; }
  else body.due_date = k;
  await post(`api/board/${c.id}`, body);
  toast(k === null ? `${c.code}: no date` : `${c.code}: ${c.due_date || !c.start_date ? 'due ' : ''}${fmtDay(k)}`);
  return true;
}

/** Read dates, times, workload, priority, #space and #tags out of a quick-add line. skip: kinds the user dismissed. */
function parseQuick(text, skip = new Set()) {
  const r = { title: text, chips: [] };
  const B = '(?<![\\p{L}\\d#@])', E = '(?![\\p{L}\\d])';
  const take = (re, fn) => { const m = r.title.match(new RegExp(B + re + E, 'iu')); if (!m) return false; if (fn(m) === false) return false; r.title = (r.title.slice(0, m.index) + ' ' + r.title.slice(m.index + m[0].length)); return true; };
  const t0 = today(), now = new Date();
  const WD = { sun: 0, sunday: 0, dimanche: 0, mon: 1, monday: 1, lundi: 1, tue: 2, tues: 2, tuesday: 2, mardi: 2, wed: 3, wednesday: 3, mercredi: 3, thu: 4, thur: 4, thurs: 4, thursday: 4, jeudi: 4, fri: 5, friday: 5, vendredi: 5, sat: 6, saturday: 6, samedi: 6 };
  const MO = { jan: 1, january: 1, janvier: 1, janv: 1, feb: 2, february: 2, fevrier: 2, février: 2, fev: 2, fév: 2, mar: 3, march: 3, mars: 3, apr: 4, april: 4, avril: 4, avr: 4, may: 5, mai: 5, jun: 6, june: 6, juin: 6, jul: 7, july: 7, juillet: 7, juil: 7, aug: 8, august: 8, aout: 8, août: 8, sep: 9, sept: 9, september: 9, septembre: 9, oct: 10, october: 10, octobre: 10, nov: 11, november: 11, novembre: 11, dec: 12, december: 12, decembre: 12, décembre: 12, déc: 12 };
  const wdRe = Object.keys(WD).sort((a, b) => b.length - a.length).join('|'), moRe = Object.keys(MO).sort((a, b) => b.length - a.length).join('|');
  const ymd = (y, m, d) => { const t = new Date(y, m - 1, d, 12); return t.getMonth() === m - 1 && t.getDate() === d ? isoDay(t) : null; };
  const dm = (d, m, y) => { if (y) return ymd(y < 100 ? 2000 + y : y, m, d); const k = ymd(now.getFullYear(), m, d); return k && k < t0 ? ymd(now.getFullYear() + 1, m, d) : k; };
  if (!skip.has('date')) {
    const set = k => { if (!k) return false; r.due_date = k; };
    take("(?:today|tod|aujourd'hui|aujourd’hui)", () => set(t0))
      || take('(?:après-demain|apres-demain|day after tomorrow)', () => set(addDays(t0, 2)))
      || take('(?:tomorrow|tmrw?|demain)', () => set(addDays(t0, 1)))
      || take('(?:in|dans)\\s+(\\d{1,3})\\s*(days?|jours?|weeks?|semaines?|d|j|w)', m => set(addDays(t0, +m[1] * (/^[ws]/i.test(m[2]) ? 7 : 1))))
      || take('(?:next week|semaine prochaine)', () => set(nextMonday()))
      || take('(\\d{4})-(\\d{2})-(\\d{2})', m => set(ymd(+m[1], +m[2], +m[3])))
      || take(`(\\d{1,2})(?:st|nd|rd|th|er)?\\s+(${moRe})\\.?(?:\\s+(\\d{4}))?`, m => set(dm(+m[1], MO[m[2].toLowerCase()], m[3] && +m[3])))
      || take(`(${moRe})\\.?\\s+(\\d{1,2})(?:st|nd|rd|th)?(?:,?\\s+(\\d{4}))?`, m => set(dm(+m[2], MO[m[1].toLowerCase()], m[3] && +m[3])))
      || take('(\\d{1,2})/(\\d{1,2})(?:/(\\d{2,4}))?', m => { const us = /^en-US/i.test(navigator.language || ''); return set(dm(+(us ? m[2] : m[1]), +(us ? m[1] : m[2]), m[3] && +m[3])); })
      || take(`(next\\s+|prochain\\s+)?(${wdRe})\\.?(\\s+prochain)?`, m => {
        const w = WD[m[2].toLowerCase()];
        if (m[2].toLowerCase() === 'mon' && /^fr/i.test(LOCALE)) return false; // "mon" is "my" in French
        return set(m[1] || m[3] ? addDays(nextMonday(), (w + 6) % 7) : addDays(t0, ((w - now.getDay()) + 7) % 7 || 7));
      });
  }
  const hm = (h, m, ap) => { h = +h; m = +(m || 0); if (ap) { ap = ap.toLowerCase(); if (h > 12 || h < 1) return null; if (ap === 'pm' && h < 12) h += 12; if (ap === 'am' && h === 12) h = 0; } return h < 24 && m < 60 ? `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}` : null; };
  if (!skip.has('time')) {
    const range = (a, b) => { if (!a || !b || b <= a) return false; r.start_time = a; r.end_time = b; };
    take('(?:(?:at|à|a|@)\\s*)?(\\d{1,2})(?::(\\d{2}))?\\s*(am|pm)?\\s*[-–]\\s*(\\d{1,2})(?::(\\d{2}))?\\s*(am|pm)', m => range(hm(m[1], m[2], m[3] || m[6]), hm(m[4], m[5], m[6])))
      || take('(?:(?:at|à|a|@)\\s*)?(\\d{1,2})(?::|h)(\\d{2})\\s*[-–]\\s*(\\d{1,2})(?::|h)(\\d{2})', m => range(hm(m[1], m[2]), hm(m[3], m[4])))
      || take('(?:(?:at|à|@)\\s*)?(\\d{1,2})(?::(\\d{2}))?\\s*(am|pm)', m => { const v = hm(m[1], m[2], m[3]); if (!v) return false; r.start_time = v; })
      || take('(?:(?:at|à|@)\\s*)?(\\d{1,2}):(\\d{2})', m => { const v = hm(m[1], m[2]); if (!v) return false; r.start_time = v; })
      || take('(?:at|à|@)\\s*(\\d{1,2})h(\\d{2})?', m => { const v = hm(m[1], m[2]); if (!v) return false; r.start_time = v; })
      || take('(\\d{1,2})h(\\d{2})', m => { if (+m[1] < 7) return false; const v = hm(m[1], m[2]); if (!v) return false; r.start_time = v; })
      || take('(?:at|à|@)\\s*(\\d{1,2})(?![:.,h\\d])', m => { const v = hm(m[1], 0); if (!v) return false; r.start_time = v; });
  }
  if (!skip.has('estimate')) {
    take('(\\d{1,2})h(\\d{2})', m => { r.estimate_hours = +m[1] + +m[2] / 60; })
      || take('(\\d+(?:[.,]\\d+)?)\\s*(h|hrs?|hours?|heures?)', m => { const v = parseFloat(m[1].replace(',', '.')); if (!(v > 0 && v <= 200)) return false; r.estimate_hours = v; })
      || take('(\\d{1,3})\\s*(m|min|mins|minutes?)', m => { if (!(+m[1] > 0)) return false; r.estimate_hours = Math.round(+m[1] / 60 * 100) / 100; })
      || take('(\\d+(?:[.,]\\d+)?)\\s*(d|days?|j|jours?)', m => { const v = parseFloat(m[1].replace(',', '.')); if (!(v > 0 && v <= 60)) return false; r.estimate_hours = v * 7; });
  }
  if (!skip.has('priority')) take('p([1-5])', m => { r.priority = +m[1]; });
  // #space or #tag
  const norm = s => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]/g, '');
  r.tags = [];
  r.title = r.title.replace(/(^|\s)#([\p{L}\d][\p{L}\d_-]*)/gu, (all, pre, w) => {
    if (r.space === undefined && !skip.has('space')) {
      const n = norm(w), live = state.spaces.filter(x => !x.archived);
      const hit = live.find(x => norm(x.name) === n || norm(x.slug || '') === n) || (n.length >= 3 ? (l => l.length === 1 ? l[0] : null)(live.filter(x => norm(x.name).startsWith(n))) : null);
      if (hit) { r.space = hit.id; return pre; }
    }
    if (skip.has('tags')) return all;
    r.tags.push(w.toLowerCase()); return pre;
  });
  if (r.start_time && !r.due_date && !skip.has('date')) r.due_date = t0;
  if (r.start_time && !r.end_time && r.estimate_hours && r.estimate_hours < 24) {
    const [h, m] = r.start_time.split(':').map(Number), e = h * 60 + m + Math.round(r.estimate_hours * 60);
    if (e < 24 * 60) r.end_time = `${String(Math.floor(e / 60)).padStart(2, '0')}:${String(e % 60).padStart(2, '0')}`;
  }
  r.title = r.title.replace(/\s{2,}/g, ' ').trim().replace(/(?:\s+(?:at|on|by|for|le|à|pour|,|-|–))+$/iu, '').replace(/^(?:(?:on|le|,|-|–)\s+)+/iu, '').trim();
  // chips
  if (r.due_date) { const d = new Date(r.due_date + 'T12:00:00'); r.chips.push({ kind: 'date', text: d.toLocaleDateString(LOCALE, { weekday: 'short', day: 'numeric', ...(r.due_date.slice(0, 7) !== t0.slice(0, 7) ? { month: 'short' } : {}) }) + (r.start_time ? ` · ${r.start_time}${r.end_time ? '–' + r.end_time : ''}` : '') }); }
  else if (r.start_time) r.chips.push({ kind: 'time', text: r.start_time });
  if (r.start_time && r.due_date) r.chips[r.chips.length - 1].kinds = ['date', 'time'];
  if (r.estimate_hours) r.chips.push({ kind: 'estimate', text: fmtH(r.estimate_hours) });
  if (r.priority) r.chips.push({ kind: 'priority', text: `P${r.priority} · ${t(PRIO[r.priority])}` });
  if (r.space !== undefined) r.chips.push({ kind: 'space', text: spaceOf(r.space).name });
  if (r.tags.length) r.chips.push({ kind: 'tags', text: r.tags.map(t => '#' + t).join(' ') });
  return r;
}

/** A quick-add line with live chips. opts: {defaults: () => ({space, status, due_date}), onAdded(card), placeholder, label} */
function quickAdd(opts) {
  const f = document.createElement('form'); f.className = 'qadd' + (opts.compact ? ' compact' : '');
  f.innerHTML = `<div class="qa-line"><input class="qa-in" maxlength="300" autocomplete="off" enterkeyhint="done" placeholder="${esc(opts.placeholder || 'Add a task: call Alex tomorrow 9am #sales')}" aria-label="${esc(opts.label || 'Add a task')}">
    <button type="submit" class="qa-go" aria-label="Add" title="Add">+</button></div><div class="qa-chips" aria-live="polite"></div>`;
  const inp = f.querySelector('.qa-in'), chips = f.querySelector('.qa-chips');
  let skip = new Set();
  const paint = () => {
    const v = inp.value.trim(); f.classList.toggle('typing', !!v);
    if (!v) { chips.innerHTML = ''; skip = new Set(); return; }
    const p = parseQuick(v, skip), d = opts.defaults ? opts.defaults() : {};
    const html = p.chips.map(c => `<button type="button" class="qa-chip" data-k="${(c.kinds || [c.kind]).join(',')}" title="Click to keep this as text"><span class="no-i18n">${esc(c.text)}</span> <span aria-hidden="true">×</span></button>`);
    if (!p.due_date && d.due_date) html.push(`<span class="qa-chip def">${d.due_date === today() ? 'Today' : esc(fmtDay(d.due_date))}</span>`);
    if (p.space === undefined && d.space != null && opts.showSpace) html.push(`<span class="qa-chip def no-i18n">${esc(spaceOf(d.space).name)}</span>`);
    chips.innerHTML = html.join('');
    chips.querySelectorAll('[data-k]').forEach(b => b.onclick = () => { b.dataset.k.split(',').forEach(k => skip.add(k)); paint(); inp.focus(); });
  };
  inp.oninput = paint;
  inp.onkeydown = e => { if (e.key === 'Escape' && inp.value) { e.preventDefault(); inp.value = ''; paint(); } };
  f.onsubmit = async e => {
    e.preventDefault();
    const v = inp.value.trim(); if (!v || f.classList.contains('busy')) return;
    const p = parseQuick(v, skip), d = opts.defaults ? opts.defaults() : {};
    const body = { title: p.title || v, space: p.space ?? d.space ?? state.space };
    if (d.status) body.status = d.status;
    for (const k of ['due_date', 'start_time', 'end_time', 'estimate_hours', 'priority']) if (p[k] != null) body[k] = p[k];
    if (!body.due_date && d.due_date) body.due_date = d.due_date;
    if (p.tags.length) body.tags = p.tags;
    f.classList.add('busy');
    try { const { card } = await post('api/board', body); inp.value = ''; paint(); toast(`${card.code} added`); await opts.onAdded?.(card); }
    catch (err) { toast(err.message); }
    finally { f.classList.remove('busy'); }
  };
  f.focusInput = () => inp.focus();
  return f;
}

/** Today: what is late, what is for today, and what comes next in the overall order; the day's agenda beside it. */
async function renderToday() {
  const t0 = today(), sp = boardPrefs.space === '' ? '' : `space=${boardPrefs.space}`;
  const [pf, cal] = await Promise.all([api(`api/board/portfolio?${sp}`), api(`api/board/calendar?from=${t0}&to=${t0}${sp ? '&' + sp : ''}`)]);
  if (boardMode() !== 'today') return;
  board.refs = { ...(board.refs || {}), ...pf.refs };
  boardTags(tagCounts(pf.cards)); pf.cards = filterCards(pf.cards); cal.cards = cal.cards.filter(cardMatches);
  const byId = new Map();
  for (const c of [...pf.cards, ...cal.cards]) byId.set(c.id, c);
  const onDay = c => c.due_date === t0 || (c.start_time && (c.start_date || c.due_date) === t0);
  const overdue = pf.cards.filter(c => c.due_date && c.due_date < t0 && !onDay(c));
  const todays = [...byId.values()].filter(c => !overdue.includes(c) && (onDay(c) || c.status === 'doing'))
    .sort((a, b) => (a.status === 'done') - (b.status === 'done') || (a.start_time ? 0 : 1) - (b.start_time ? 0 : 1) || (a.start_time || '').localeCompare(b.start_time || '') || a.priority - b.priority);
  const shown = new Set([...overdue, ...todays].map(c => c.id));
  const ranked = pf.cards.some(c => c.global_rank != null);
  const next = pf.cards.filter(c => !shown.has(c.id) && c.status !== 'idea' && c.status !== 'blocked' && (!c.start_date || c.start_date <= t0)).slice(0, 5);
  const done = todays.filter(c => c.status === 'done').length;
  const planned = todays.filter(c => c.status !== 'done').reduce((a, c) => a + Math.max(0, (c.estimate_hours || 0) - (c.spent_hours || 0)), 0);
  const all = boardPrefs.space === '';

  const root = $('#board'); root.className = 'today'; root.innerHTML = '';
  $('#board-summary').hidden = true;
  const now = new Date();
  const main = document.createElement('div'); main.className = 'td-main';
  main.innerHTML = `<header class="td-head"><div><div class="muted small">${now.toLocaleDateString(LOCALE, { weekday: 'long' })}</div><h2>${now.toLocaleDateString(LOCALE, { day: 'numeric', month: 'long' })}</h2></div>
    <div class="td-progress"><div class="td-nums small muted"><span>${done} of ${todays.length} done</span>${planned ? `<span>${fmtH(Math.round(planned * 4) / 4)} planned</span>` : ''}</div>
    <div class="td-bar" role="progressbar" aria-valuemin="0" aria-valuemax="${todays.length}" aria-valuenow="${done}"><i style="width:${todays.length ? Math.round(done / todays.length * 100) : 0}%"></i></div></div></header>`;
  const qa = quickAdd({ defaults: () => ({ space: all ? state.space : +boardPrefs.space, due_date: t0 }), showSpace: all, onAdded: () => loadBoard().then(() => $('#board .qa-in')?.focus()) });
  main.append(qa);
  const meta = c => {
    const s = spaceOf(c.space), bits = [`<span class="code">${esc(c.code)}</span>`];
    if (all) bits.push(`<span class="kc-space"><i style="background:${esc(s.color || 'var(--muted-foreground)')}"></i>${esc(s.name)}</span>`);
    if (c.start_time && (c.start_date || c.due_date) === t0) bits.push(`<span>${esc(c.start_time)}${c.end_time ? '–' + esc(c.end_time) : ''}</span>`);
    else if (c.due_date && c.due_date !== t0) bits.push(`<span class="${dueClass(c)}">${c.due_date < t0 ? esc(t('due {a}', { a: fmtDay(c.due_date) })) : esc(fmtDay(c.due_date))}</span>`);
    if (c.estimate_hours) bits.push(`<span>${fmtH(c.estimate_hours)}</span>`);
    if (c.checklist?.total) bits.push(`<span>☑ ${c.checklist.done}/${c.checklist.total}</span>`);
    if (c.status === 'doing') bits.push(`<span class="td-doing">In progress</span>`);
    if (c.status === 'blocked') bits.push(`<span class="late">Blocked</span>`);
    return bits.join('<span aria-hidden="true">·</span>');
  };
  const row = (c, extra = '') => {
    const el = document.createElement('div'); el.className = 'drow' + (c.status === 'done' ? ' done' : ''); el.dataset.id = c.id; el.tabIndex = 0;
    el.innerHTML = `<button type="button" class="tck" aria-label="${c.status === 'done' ? 'Mark as not done' : 'Mark as done'}" title="${c.status === 'done' ? 'Mark as not done' : 'Mark as done'}"></button>
      <div class="dr-text"><div class="dr-title no-i18n">${esc(c.title)}</div><div class="dr-meta small muted">${meta(c)}</div></div>${extra}
      <span class="prio p${c.priority}" title="P${c.priority} · ${PRIO[c.priority]}">P${c.priority}</span><button type="button" class="icon-btn kmore" aria-label="More actions" title="More actions">⋯</button>`;
    el.querySelector('.tck').onclick = async e => {
      e.stopPropagation(); el.classList.toggle('done');
      try { await post(`api/board/${c.id}/move`, { status: c.status === 'done' ? 'todo' : 'done' }); if (c.status !== 'done') toast(`${c.code} done`); } catch (err) { toast(err.message); }
      loadBoard();
    };
    el.querySelectorAll('[data-day]').forEach(b => b.onclick = async e => { e.stopPropagation(); try { await rescheduleCard(c, b.dataset.day); } catch (err) { toast(err.message); } loadBoard(); });
    el.querySelector('.kmore').onclick = e => { e.stopPropagation(); openMoveSheet(c); };
    el.onclick = () => openCard(c.id);
    el.onkeydown = e => { if (e.key === 'Enter' && e.target === el) openCard(c.id); };
    bindLongPress(el, () => openMoveSheet(c));
    return el;
  };
  const section = (title, cls, cards, extra, empty) => {
    const s = document.createElement('section'); s.className = 'td-sec ' + cls;
    s.innerHTML = `<h3>${title}${cards.length ? ` <span class="muted">· ${cards.length}</span>` : ''}</h3>`;
    cards.forEach(c => s.append(row(c, extra ? extra(c) : '')));
    if (!cards.length && empty) s.insertAdjacentHTML('beforeend', `<p class="td-empty muted small">${empty}</p>`);
    main.append(s);
  };
  if (overdue.length) section('Overdue', 'late', overdue, () => `<span class="td-pills"><button type="button" class="dpill" data-day="${t0}">Today</button><button type="button" class="dpill" data-day="${addDays(t0, 1)}">Tomorrow</button></span>`);
  section('Today', '', todays, null, 'Nothing planned for today. Add a task above, or pick one from below.');
  if (next.length) section(ranked ? 'Next in your overall order' : 'Next up', 'next', next, () => `<span class="td-pills"><button type="button" class="dpill" data-day="${t0}">+ Today</button></span>`);
  root.append(main);

  // the day's agenda: events and timed tasks
  const ag = document.createElement('aside'); ag.className = 'td-agenda'; ag.innerHTML = '<h3>Agenda</h3><div class="td-tl"></div>';
  root.append(ag);
  const draw = events => {
    const items = [];
    for (const e of events || []) { if (e.all_day) { items.push({ all: true, title: e.title, ev: true }); continue; } const s = new Date(e.start * 1000), en = new Date((e.end || e.start + 1800) * 1000); if (isoDay(s) !== t0 && isoDay(en) !== t0) { items.push({ all: true, title: e.title, ev: true }); continue; } items.push({ s: isoDay(s) < t0 ? 0 : s.getHours() + s.getMinutes() / 60, e: isoDay(en) > t0 ? 24 : en.getHours() + en.getMinutes() / 60, title: e.title, sub: e.location || '', ev: true }); }
    for (const c of todays) {
      if (!c.start_time || (c.start_date || c.due_date) !== t0) continue;
      const [h, m] = c.start_time.split(':').map(Number), s = h + m / 60;
      let e = s + (c.estimate_hours && c.estimate_hours < 12 ? c.estimate_hours : 0.5);
      if (c.end_time) { const [h2, m2] = c.end_time.split(':').map(Number); e = h2 + m2 / 60; }
      items.push({ s, e: Math.max(e, s + 0.25), title: `${c.code} ${c.title}`, sub: c.start_time + (c.end_time ? '–' + c.end_time : ''), c });
    }
    const tl = ag.querySelector('.td-tl'), timed = items.filter(i => !i.all).sort((a, b) => a.s - b.s || b.e - a.e);
    const allDay = items.filter(i => i.all);
    const H = 44, from = Math.floor(Math.min(8, ...timed.map(i => i.s))), to = Math.ceil(Math.max(18, ...timed.map(i => i.e)));
    const lanes = []; for (const it of timed) { let l = lanes.findIndex(end => end <= it.s); if (l < 0) { l = lanes.length; lanes.push(0); } lanes[l] = it.e; it.lane = l; }
    // width per overlapping group
    for (const it of timed) it.n = Math.max(1, ...timed.filter(o => o.s < it.e && o.e > it.s).map(o => o.lane + 1));
    let html = allDay.map(i => `<div class="tl-all no-i18n">${esc(i.title)}</div>`).join('');
    html += `<div class="tl-grid" style="height:${(to - from) * H}px">`;
    for (let h = from; h <= to; h++) html += `<div class="tl-h" style="top:${(h - from) * H}px"><span>${String(h).padStart(2, '0')}:00</span></div>`;
    for (const it of timed) html += `<div class="tl-it${it.ev ? ' ev' : ''}${it.c ? ` p${it.c.priority}${it.c.status === 'done' ? ' done' : ''}` : ''}"${it.c ? ` data-id="${it.c.id}" tabindex="0"` : ''} style="top:${(it.s - from) * H + 1}px;height:${Math.max(18, (it.e - it.s) * H - 2)}px;left:calc(48px + (100% - 52px) * ${it.lane} / ${it.n});width:calc((100% - 52px) / ${it.n} - 3px)"><b class="no-i18n">${esc(it.title)}</b>${it.sub ? `<small class="no-i18n">${esc(it.sub)}</small>` : ''}</div>`;
    const n = now.getHours() + now.getMinutes() / 60;
    if (n >= from && n <= to) html += `<div class="tl-now" style="top:${(n - from) * H}px"></div>`;
    html += '</div>';
    if (!timed.length && !allDay.length) html = `<p class="muted small">${cal.calendar ? 'Nothing scheduled today.' : 'Nothing scheduled today. Give a task a time to see it here.'}</p>` + html;
    tl.innerHTML = html;
    tl.querySelectorAll('.tl-it[data-id]').forEach(el => { el.onclick = () => openCard(+el.dataset.id); el.onkeydown = e => { if (e.key === 'Enter') openCard(+el.dataset.id); }; });
    const nowEl = tl.querySelector('.tl-now'); if (nowEl && !matchMedia('(max-width: 760px)').matches) tl.scrollTop = Math.max(0, nowEl.offsetTop - 120);
  };
  draw([]);
  if (cal.calendar) api(`api/board/calendar?from=${t0}&to=${t0}&events=1${sp ? '&' + sp : ''}`).then(d => { if (root.isConnected && root.className === 'today') draw(boardFiltered() ? (d.events || []).filter(eventMatches) : d.events); }).catch(() => {});
}

const hhmm = x => { const m = Math.round(x * 60); return `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`; };
const hnum = s => { const [h, m] = s.split(':').map(Number); return h + (m || 0) / 60; };
const mondayOf = k => addDays(k, -((new Date(k + 'T12:00:00').getDay() + 6) % 7));
const wk = { drag: null, pick: null };
document.addEventListener('keydown', e => { if (e.key === 'Escape' && wk.pick && document.querySelector('#board.week')) { wk.pick = null; loadBoard(); } });
/** The time to book for a card: what is left of its workload (half an hour to 8 hours), else an hour. */
const bookHours = c => { const left = (c.estimate_hours || 0) - (c.spent_hours || 0); return left > 0 ? Math.min(8, Math.max(0.5, Math.round(left * 4) / 4)) : 1; };

/** Book a time for a card on day k from hour s; its due date moves to that day. s null: no time any more, the date stays. */
async function bookSlot(c, k, s, dur = bookHours(c)) {
  const old = { due_date: c.due_date, start_date: c.start_date, start_time: c.start_time, end_time: c.end_time };
  let body;
  if (s === null) { if (!c.start_time) return false; body = { start_time: null, end_time: null }; }
  else {
    dur = Math.min(dur, 23.75); s = Math.max(0, Math.min(s, 23.75 - dur));
    body = { due_date: k, start_date: null, start_time: hhmm(s), end_time: hhmm(s + dur) };
    if (old.due_date === k && !old.start_date && old.start_time === body.start_time && old.end_time === body.end_time) return false;
  }
  const { card } = await post(`api/board/${c.id}`, { version: c.version, ...body });
  const later = s !== null && old.due_date && old.due_date < k && c.status !== 'done';
  const msg = s === null ? `${c.code}: no time booked` : `${c.code}: ${fmtDay(k)}, ${body.start_time}–${body.end_time}` + (later ? ` (was due ${fmtDay(old.due_date)})` : '');
  toastAction(msg, 'Undo', async () => { try { await post(`api/board/${c.id}`, { version: card.version, ...old }); toast('Undone'); } catch (e) { toast(e.message); } loadBoard(); });
  return true;
}

/** Week: the week as an hour grid, with the tasks not booked yet beside it. Drag one onto the grid (or tap it, then a slot) to book time for it. */
async function renderWeek() {
  const t0 = today(), narrow = matchMedia('(max-width: 760px)').matches, H = narrow ? 52 : 48;
  if (!/^\d{4}-\d{2}-\d{2}$/.test(boardPrefs.wday || '')) boardPrefs.wday = t0;
  const n = narrow ? (boardPrefs.wdays === 3 ? 3 : 1) : 7;
  const mon = mondayOf(boardPrefs.wday), sun = addDays(mon, 6);
  const first = narrow ? boardPrefs.wday : mon, last = addDays(first, n - 1);
  const days = Array.from({ length: n }, (_, i) => addDays(first, i)), week = Array.from({ length: 7 }, (_, i) => addDays(mon, i));
  const all = boardPrefs.space === '', sp = all ? '' : `&space=${boardPrefs.space}`, to = last > sun ? last : sun;
  const [pf, cal] = await Promise.all([api(`api/board/portfolio?${sp.slice(1)}`), api(`api/board/calendar?from=${mon}&to=${to}${sp}`)]);
  if (boardMode() !== 'week') return;
  board.refs = { ...(board.refs || {}), ...pf.refs };
  boardTags(tagCounts(pf.cards)); pf.cards = filterCards(pf.cards); cal.cards = cal.cards.filter(cardMatches);
  board.cards = pf.cards;
  const cap = Math.min(24, Math.max(0, +(boardPrefs.cap ?? 7)));
  const dl = (k, o) => new Date(k + 'T12:00:00').toLocaleDateString(LOCALE, o);
  const cap1 = s => s.charAt(0).toUpperCase() + s.slice(1);
  const weekend = k => new Date(k + 'T12:00:00').getDay() % 6 === 0;

  const root = $('#board'); root.className = 'week' + (wk.pick ? ' picking' : ''); root.innerHTML = '';
  $('#board-summary').hidden = true;
  const range = first === last ? dl(first, { weekday: 'long', day: 'numeric', month: 'long' })
    : new Intl.DateTimeFormat(LOCALE, { day: 'numeric', month: 'short', year: 'numeric' }).formatRange(new Date(first + 'T12:00:00'), new Date(last + 'T12:00:00'));
  const bar = document.createElement('div'); bar.className = 'cal-bar wk-bar';
  bar.innerHTML = `<button type="button" class="icon-btn" data-w="-1" aria-label="${narrow ? 'Earlier' : 'Previous week'}" title="${narrow ? 'Earlier' : 'Previous week'}">‹</button><button type="button" class="btn small btn-quiet" data-w="0">Today</button><button type="button" class="icon-btn" data-w="1" aria-label="${narrow ? 'Later' : 'Next week'}" title="${narrow ? 'Later' : 'Next week'}">›</button>
    <b class="no-i18n">${esc(range)}</b><span class="spacer"></span>${narrow ? `<div class="seg" role="group" aria-label="Days shown"><button type="button" data-n="1"${n === 1 ? ' class="on" aria-pressed="true"' : ' aria-pressed="false"'}>Day</button><button type="button" data-n="3"${n === 3 ? ' class="on" aria-pressed="true"' : ' aria-pressed="false"'}>3 days</button></div>` : ''}`;
  bar.querySelectorAll('[data-w]').forEach(b => b.onclick = () => { const k = +b.dataset.w; boardPrefs.wday = k ? addDays(narrow ? first : mon, k * n) : t0; saveBoardPrefs(); loadBoard(); });
  bar.querySelectorAll('[data-n]').forEach(b => b.onclick = () => { boardPrefs.wdays = +b.dataset.n; saveBoardPrefs(); loadBoard(); });
  root.append(bar);
  const qa = quickAdd({ compact: true, defaults: () => ({ space: all ? state.space : +boardPrefs.space, due_date: days.includes(t0) ? t0 : first }), showSpace: all, onAdded: () => loadBoard().then(() => $('#board .qa-in')?.focus()) });
  root.append(qa);

  // not booked yet: due by the end of the week (or in progress), then the next undated ones in the overall order
  const open = pf.cards.filter(c => !c.start_time && !['idea', 'done', 'blocked'].includes(c.status));
  const dueBy = open.filter(c => (c.due_date && c.due_date <= to) || c.status === 'doing')
    .sort((a, b) => (a.due_date || '9').localeCompare(b.due_date || '9') || a.priority - b.priority);
  const undated = open.filter(c => !c.due_date && c.status !== 'doing' && (!c.start_date || c.start_date <= to)).slice(0, 6);
  const trayH = dueBy.reduce((a, c) => a + bookHours(c), 0);
  const body = document.createElement('div'); body.className = 'wk-body';
  const tray = document.createElement('aside'); tray.className = 'wk-tray';
  const item = c => {
    const s = spaceOf(c.space), late = c.due_date && c.due_date < t0;
    const bits = [`<span class="code">${esc(c.code)}</span>`];
    if (c.due_date) bits.push(`<span class="${late ? 'late' : ''}">${c.due_date === t0 ? 'today' : esc(dl(c.due_date, { weekday: 'short', day: 'numeric' }))}</span>`);
    bits.push(`<span>${fmtH(bookHours(c))}</span>`);
    return `<div class="wk-item${wk.pick?.c.id === c.id ? ' on' : ''}" data-id="${c.id}" draggable="true" tabindex="0" style="--sp:${esc(s.color || 'var(--muted-foreground)')}" title="${esc(c.code)} ${esc(c.title)}">
      <div class="wk-it-meta small muted"><i></i>${bits.join('<span aria-hidden="true">·</span>')}<span class="prio p${c.priority}">P${c.priority}</span></div>
      <div class="wk-it-title no-i18n">${esc(c.title)}</div>
      <button type="button" class="wk-book" data-book="${c.id}" aria-label="Book a time" title="Book a time">⏱</button></div>`;
  };
  tray.innerHTML = `<h3>Not planned yet${dueBy.length ? ` <span class="muted">· ${dueBy.length} · ${fmtH(trayH)}</span>` : ''}</h3>
    <p class="muted small wk-hint">${coarse() || narrow ? 'Tap a task, then tap a free slot to book time for it.' : 'Drag a task onto the week to book time for it.'}</p>
    <div class="wk-list">${dueBy.map(item).join('') || `<p class="muted small">Nothing due ${narrow && n < 7 ? 'by then' : 'this week'} is left to plan.</p>`}</div>
    ${undated.length ? `<h4>No date</h4><div class="wk-list">${undated.map(item).join('')}</div>` : ''}
    <div class="wk-load"></div>`;
  body.append(tray);
  const main = document.createElement('section'); main.className = 'wk-main';
  body.append(main);
  root.append(body);
  const cardsById = new Map([...pf.cards, ...cal.cards].map(c => [c.id, c]));

  const setPick = c => {
    wk.pick = c && wk.pick?.c.id !== c.id ? { c, dur: bookHours(c) } : null;
    root.classList.toggle('picking', !!wk.pick);
    tray.querySelectorAll('.wk-item').forEach(el => el.classList.toggle('on', +el.dataset.id === wk.pick?.c.id));
    const pb = main.querySelector('.wk-pickbar');
    pb.hidden = !wk.pick;
    if (wk.pick) { pb.querySelector('span').textContent = `Tap a free slot to place ${wk.pick.c.code}`; if (narrow) main.scrollIntoView({ block: 'start', behavior: 'smooth' }); }
  };
  tray.querySelectorAll('.wk-item').forEach(el => {
    const c = cardsById.get(+el.dataset.id);
    el.onclick = e => { if (e.target.closest('.wk-book') || coarse() || narrow) setPick(c); else openCard(c.id); };
    el.onkeydown = e => { if (e.key === 'Enter' && e.target === el) openCard(c.id); if (e.key === ' ' && e.target === el) { e.preventDefault(); setPick(c); } };
    el.ondragstart = e => { e.dataTransfer.setData('text/plain', String(c.id)); e.dataTransfer.effectAllowed = 'move'; wk.drag = { c, dur: bookHours(c), off: 0 }; el.classList.add('dragging'); };
    el.ondragend = () => { el.classList.remove('dragging'); wk.drag = null; main.querySelectorAll('.wk-ghost').forEach(g => g.remove()); };
    bindLongPress(el, () => openMoveSheet(c));
  });
  // a booked task dragged back to the tray loses its time
  tray.ondragover = e => { if (wk.drag?.c.start_time) { e.preventDefault(); tray.classList.add('over'); } };
  tray.ondragleave = e => { if (!tray.contains(e.relatedTarget)) tray.classList.remove('over'); };
  tray.ondrop = async e => { e.preventDefault(); tray.classList.remove('over'); const d = wk.drag; wk.drag = null; if (!d) return; try { if (!await bookSlot(d.c, null, null)) return; } catch (err) { toast(err.message); } loadBoard(); };

  const draw = events => {
    // what fills each day: timed tasks and events, in hours
    const per = {}, dueOn = {}, allDay = {};
    const add = (k, it) => (per[k] ||= []).push(it);
    for (const c of cal.cards) {
      if (c.start_time && (c.start_date || c.due_date)) {
        const k = c.start_date || c.due_date, s = hnum(c.start_time);
        let e = c.end_time && (c.due_date || k) === k ? hnum(c.end_time) : s + 1;
        if (e <= s) e = s + 0.5;
        add(k, { s, e, c });
      } else if (c.due_date) (dueOn[c.due_date] ||= []).push(c);
    }
    for (const ev of events || []) {
      const s = new Date(ev.start * 1000), en = new Date((ev.end || ev.start + 1800) * 1000 - (ev.all_day ? 1000 : 0));
      for (const d = new Date(s.getFullYear(), s.getMonth(), s.getDate(), 12); isoDay(d) <= isoDay(en); d.setDate(d.getDate() + 1)) {
        const k = isoDay(d);
        if (k < mon || k > to) continue;
        if (ev.all_day) { (allDay[k] ||= []).push(ev); continue; }
        add(k, { s: isoDay(s) < k ? 0 : s.getHours() + s.getMinutes() / 60, e: isoDay(en) > k ? 24 : Math.max(en.getHours() + en.getMinutes() / 60, 0.25), ev });
      }
    }
    const booked = k => (per[k] || []).reduce((a, it) => a + (it.e - it.s), 0);
    // the load: booked against what a working week holds
    const tot = week.reduce((a, k) => a + booked(k), 0), capW = cap * week.filter(k => !weekend(k)).length;
    const full = week.filter(k => !weekend(k) && cap && booked(k) >= cap);
    const pct = capW ? Math.min(100, Math.round(tot / capW * 100)) : 0;
    tray.querySelector('.wk-load').innerHTML = `<div class="wk-load-nums small"><span>Booked this week</span><b class="no-i18n">${+(Math.round(tot * 4) / 4).toFixed(2)}h / ${capW}h</b></div>
      <div class="td-bar${tot > capW ? ' over' : ''}" role="progressbar" aria-label="Booked this week" aria-valuemin="0" aria-valuemax="${capW}" aria-valuenow="${Math.round(tot * 4) / 4}"><i style="width:${pct}%"></i></div>
      ${full.map(k => { const b = Math.round(booked(k) * 4) / 4; return `<p class="small ${b > cap ? 'late' : 'warn'}">${b > cap ? `${esc(cap1(dl(k, { weekday: 'long' })))} is over: ${fmtH(b)} of ${fmtH(cap)}.` : `${esc(cap1(dl(k, { weekday: 'long' })))} is full: ${fmtH(b)} of ${fmtH(cap)}.`}</p>`; }).join('')}
      <label class="small muted wk-cap">Hours a day <input class="small" type="number" min="0" max="24" step="0.5" value="${cap}" aria-label="Hours a day"></label>
      <p class="muted small">Tasks and meetings with a time count.</p>`;
    const capIn = tray.querySelector('.wk-cap input');
    capIn.onchange = () => { const v = parseFloat(capIn.value); if (v >= 0 && v <= 24) { boardPrefs.cap = v; saveBoardPrefs(); draw(events); } };

    const timed = days.flatMap(k => per[k] || []);
    const from = Math.max(0, Math.floor(Math.min(8, ...timed.map(i => i.s)))), end = Math.min(24, Math.ceil(Math.max(18, ...timed.map(i => i.e))));
    let html = '';
    if (narrow) html += `<div class="wk-strip">${week.map(k => { const b = booked(k); return `<button type="button" class="${days.includes(k) ? 'on' : ''}${k === t0 ? ' today' : ''}" data-day="${k}"><small>${esc(dl(k, { weekday: 'narrow' }))}</small><b>${+k.slice(8)}</b><span class="${cap && !weekend(k) && b >= cap ? 'full' : ''}">${b ? fmtH(Math.round(b * 2) / 2) : '·'}</span></button>`; }).join('')}</div>`;
    html += `<div class="wk-pickbar"${wk.pick ? '' : ' hidden'}><span>${wk.pick ? `Tap a free slot to place ${esc(wk.pick.c.code)}` : ''}</span><button type="button" class="btn small btn-quiet">Cancel</button></div>`;
    html += `<div class="wk-cal" style="--n:${n};--hh:${H}px"><div class="wk-head"><div></div>`;
    for (const k of days) {
      const due = (dueOn[k] || []).sort((a, b) => (a.status === 'done') - (b.status === 'done') || a.priority - b.priority);
      const b = booked(k);
      html += `<div class="wk-dh${k === t0 ? ' today' : ''}${weekend(k) ? ' weekend' : ''}"><div class="wk-dn"><span>${esc(dl(k, { weekday: 'short' }))}</span><b>${+k.slice(8)}</b>${b ? `<small class="${cap && !weekend(k) && b >= cap ? 'full' : ''}" title="Booked">${fmtH(Math.round(b * 4) / 4)}</small>` : ''}</div>
        ${due.map(c => `<button type="button" class="wk-due p${c.priority}${c.status === 'done' ? ' done' : ''}${k < t0 && c.status !== 'done' ? ' late' : ''}" data-id="${c.id}" draggable="${c.status !== 'done'}" title="${esc(c.code)} ${esc(c.title)}"><span>Due</span> · <b class="no-i18n">${esc(c.code)}</b></button>`).join('')}
        ${(allDay[k] || []).map(ev => `<div class="wk-allday no-i18n" title="${esc(ev.title)}">${esc(ev.title)}</div>`).join('')}</div>`;
    }
    html += `</div><div class="wk-scroll"><div class="wk-grid" style="height:${(end - from) * H}px"><div class="wk-hours">`;
    for (let h = from; h < end; h++) html += `<span style="top:${(h - from) * H}px">${String(h).padStart(2, '0')}:00</span>`;
    html += '</div>';
    const now = new Date(), nowH = now.getHours() + now.getMinutes() / 60;
    for (const k of days) {
      const items = (per[k] || []).sort((a, b) => a.s - b.s || b.e - a.e), lanes = [];
      for (const it of items) { let l = lanes.findIndex(e => e <= it.s); if (l < 0) { l = lanes.length; lanes.push(0); } lanes[l] = it.e; it.lane = l; }
      for (const it of items) it.n = Math.max(1, ...items.filter(o => o.s < it.e && o.e > it.s).map(o => o.lane + 1));
      html += `<div class="wk-col${k === t0 ? ' today' : ''}${weekend(k) ? ' weekend' : ''}" data-day="${k}">`;
      for (const it of items) {
        const top = (Math.max(it.s, from) - from) * H + 1, hgt = Math.max(16, (Math.min(it.e, end) - Math.max(it.s, from)) * H - 2), pos = `top:${top}px;height:${hgt}px;left:calc(${it.lane} * 100% / ${it.n} + 2px);width:calc(100% / ${it.n} - 4px)`;
        const sh = hgt < 40 ? ' short' : '';
        if (it.ev) html += `<div class="wk-blk ev${sh}" style="${pos}" title="${esc(it.ev.title)}${it.ev.location ? ' · ' + esc(it.ev.location) : ''}"><b class="no-i18n">${esc(it.ev.title)}</b><small><span class="no-i18n">${hhmm(it.s)}</span> · agenda</small></div>`;
        else { const c = it.c, s = spaceOf(c.space); html += `<div class="wk-blk p${c.priority}${c.status === 'done' ? ' done' : ''}${sh}" data-id="${c.id}" draggable="true" tabindex="0" style="${pos};--sp:${esc(s.color || 'var(--brand)')}" title="${esc(c.code)} ${esc(c.title)} · ${esc(c.start_time)}–${esc(c.end_time || hhmm(it.e))}"><b class="no-i18n">${esc(c.title)}</b><small class="no-i18n">${esc(c.code)} · ${esc(c.start_time)}–${esc(c.end_time || hhmm(it.e))}</small></div>`; }
      }
      if (k === t0 && nowH >= from && nowH <= end) html += `<div class="tl-now wk-now" style="top:${(nowH - from) * H}px"></div>`;
      html += '</div>';
    }
    html += '</div></div></div>';
    main.innerHTML = html;
    if (!timed.length && !days.some(k => dueOn[k]?.length || allDay[k]?.length)) main.insertAdjacentHTML('beforeend', `<p class="muted small wk-empty">${narrow ? 'Nothing booked yet.' : 'Nothing booked this week yet.'}</p>`);

    main.querySelector('.wk-pickbar button').onclick = () => setPick(null);
    main.querySelectorAll('.wk-strip [data-day]').forEach(b => b.onclick = () => { boardPrefs.wday = b.dataset.day; saveBoardPrefs(); loadBoard(); });
    const at = (col, y) => Math.max(from, Math.min(end - 0.5, from + Math.round((y - col.getBoundingClientRect().top) / H * 2) / 2));
    const ghost = (col, s, dur, code) => {
      let g = col.querySelector('.wk-ghost'); main.querySelectorAll('.wk-ghost').forEach(x => x !== g && x.remove());
      if (!g) { g = document.createElement('div'); g.className = 'wk-ghost'; col.append(g); }
      g.style.top = `${(s - from) * H}px`; g.style.height = `${Math.min(dur, end - s) * H}px`;
      g.textContent = `${code} · ${hhmm(s)}–${hhmm(Math.min(23.75, s + dur))}`;
    };
    main.querySelectorAll('.wk-col').forEach(col => {
      const k = col.dataset.day;
      col.ondragover = e => { if (!wk.drag) return; e.preventDefault(); ghost(col, at(col, e.clientY - wk.drag.off * H), wk.drag.dur, wk.drag.c.code); };
      col.ondragleave = e => { if (!col.contains(e.relatedTarget)) col.querySelector('.wk-ghost')?.remove(); };
      col.ondrop = async e => {
        e.preventDefault(); const d = wk.drag; wk.drag = null; if (!d) return;
        const s = at(col, e.clientY - d.off * H);
        try { if (!await bookSlot(d.c, k, s, d.dur)) { col.querySelector('.wk-ghost')?.remove(); return; } } catch (err) { toast(err.message); }
        loadBoard();
      };
      col.onmousemove = e => { if (wk.pick && !e.target.closest('.wk-blk')) ghost(col, at(col, e.clientY), wk.pick.dur, wk.pick.c.code); };
      col.onmouseleave = () => { if (wk.pick) col.querySelector('.wk-ghost')?.remove(); };
      col.onclick = async e => {
        if (!wk.pick || e.target.closest('.wk-blk:not(.ev)')) return;
        const p = wk.pick; setPick(null);
        try { if (!await bookSlot(p.c, k, at(col, e.clientY), p.dur)) return; } catch (err) { toast(err.message); }
        loadBoard();
      };
    });
    main.querySelectorAll('.wk-blk[data-id]').forEach(el => {
      const c = cardsById.get(+el.dataset.id), it = per[c.start_date || c.due_date]?.find(x => x.c === c);
      el.onclick = e => { if (wk.pick) return; e.stopPropagation(); openCard(c.id); };
      el.onkeydown = e => { if (e.key === 'Enter') openCard(c.id); };
      el.ondragstart = e => { e.dataTransfer.setData('text/plain', String(c.id)); e.dataTransfer.effectAllowed = 'move'; wk.drag = { c, dur: it ? it.e - it.s : 1, off: Math.round((e.clientY - el.getBoundingClientRect().top) / H * 2) / 2 }; setTimeout(() => el.classList.add('dragging')); };
      el.ondragend = () => { el.classList.remove('dragging'); wk.drag = null; main.querySelectorAll('.wk-ghost').forEach(g => g.remove()); };
      bindLongPress(el, () => openMoveSheet(c));
    });
    main.querySelectorAll('.wk-due').forEach(el => {
      const c = cardsById.get(+el.dataset.id);
      el.onclick = () => { if (c.status !== 'done' && (coarse() || narrow)) setPick(c); else openCard(c.id); };
      el.ondragstart = e => { e.dataTransfer.setData('text/plain', String(c.id)); wk.drag = { c, dur: bookHours(c), off: 0 }; };
      el.ondragend = () => { wk.drag = null; main.querySelectorAll('.wk-ghost').forEach(g => g.remove()); };
    });
    const sc = main.querySelector('.wk-scroll'), nowEl = main.querySelector('.wk-now');
    sc.scrollTop = nowEl ? Math.max(0, nowEl.offsetTop - 2 * H) : Math.max(0, (8 - from) * H);
  };
  draw([]);
  if (cal.calendar) api(`api/board/calendar?from=${mon}&to=${to}&events=1${sp}`).then(d => { if (root.isConnected && root.classList.contains('week')) { draw(boardFiltered() ? (d.events || []).filter(eventMatches) : d.events); if (d.events_error) toast('Your agenda could not be read: ' + d.events_error); } }).catch(() => {});
}

/** Long-press (touch) opens a menu; right-click too. The click that follows a long-press is swallowed. */
function bindLongPress(el, fn) {
  let timer = 0, x = 0, y = 0, fired = false;
  el.addEventListener('contextmenu', e => { if (e.target.closest('input, textarea, a')) return; e.preventDefault(); fired = false; clearTimeout(timer); fn(); });
  el.addEventListener('touchstart', e => { if (e.touches.length !== 1) return; fired = false; x = e.touches[0].clientX; y = e.touches[0].clientY; clearTimeout(timer); timer = setTimeout(() => { fired = true; navigator.vibrate?.(10); fn(); }, 500); }, { passive: true });
  el.addEventListener('touchmove', e => { if (Math.hypot(e.touches[0].clientX - x, e.touches[0].clientY - y) > 8) clearTimeout(timer); }, { passive: true });
  el.addEventListener('touchend', e => { clearTimeout(timer); if (fired) e.preventDefault(); }, { passive: false });
  el.addEventListener('touchcancel', () => clearTimeout(timer));
  el.addEventListener('click', e => { if (fired) { fired = false; e.preventDefault(); e.stopImmediatePropagation(); } }, true);
}

/** The move sheet: status, date, and a few actions, reachable without drag and drop. */
async function openMoveSheet(c) {
  const dlg = $('#move-sheet'), t0 = today(), labels = STATUS_LABEL();
  const doing = (board.cards || []).filter(x => x.status === 'doing' && x.space === c.space && x.id !== c.id).length;
  dlg.innerHTML = `<form method="dialog" class="ms">
    <div class="ms-grab" aria-hidden="true"></div>
    <div class="ms-head"><div><span class="muted small no-i18n">${esc(c.code)} · ${esc(spaceOf(c.space).name)}</span><strong class="no-i18n">${esc(c.title)}</strong></div><button type="submit" class="icon-btn" aria-label="Close" title="Close">✕</button></div>
    <h4>Move to</h4>
    <div class="ms-st">${Object.entries(labels).map(([k, v]) => `<button type="button" class="ms-opt s-${k}${k === c.status ? ' on' : ''}" data-st="${k}"${k === c.status ? ' aria-current="true"' : ''}><i></i><span>${esc(v)}</span>${k === c.status ? '<em>✓ current</em>' : k === 'doing' && doing >= 3 ? `<em class="warn">${doing} already in progress</em>` : ''}</button>`).join('')}</div>
    <h4>Reschedule</h4>
    <div class="ms-dates">${[['Today', t0], ['Tomorrow', addDays(t0, 1)], ['Next week', nextMonday()]].map(([l, k]) => `<button type="button" class="dpill${(c.due_date || c.start_date) === k ? ' on' : ''}" data-day="${k}">${l}</button>`).join('')}
      <label class="dpill ms-pick">Pick…<input type="date" value="${esc(c.due_date || c.start_date || '')}" aria-label="Pick a date"></label>${c.due_date || c.start_date ? '<button type="button" class="dpill" data-day="">No date</button>' : ''}</div>
    <div class="ms-acts"><button type="button" class="btn small btn-quiet" data-a="open">Open</button><button type="button" class="btn small btn-quiet" data-a="dup">Duplicate</button><span class="spacer"></span><button type="button" class="btn small btn-quiet danger" data-a="trash">Trash</button></div>
  </form>`;
  const done = () => { dlg.close(); loadBoard(); };
  dlg.querySelectorAll('[data-st]').forEach(b => b.onclick = async () => {
    if (b.dataset.st === c.status) return dlg.close();
    try { await post(`api/board/${c.id}/move`, { status: b.dataset.st }); toast(`${c.code}: ${labels[b.dataset.st]}`); } catch (e) { toast(e.message); }
    done();
  });
  const day = async k => { try { await rescheduleCard(c, k); } catch (e) { toast(e.message); } done(); };
  dlg.querySelectorAll('[data-day]').forEach(b => b.onclick = () => day(b.dataset.day || null));
  const pick = dlg.querySelector('.ms-pick input');
  pick.onchange = () => { if (/^\d{4}-\d{2}-\d{2}$/.test(pick.value)) day(pick.value); };
  dlg.querySelector('.ms-pick').onclick = e => { if (e.target === pick) return; e.preventDefault(); try { pick.showPicker(); } catch { pick.focus(); } };
  dlg.querySelector('[data-a=open]').onclick = () => { dlg.close(); openCard(c.id); };
  dlg.querySelector('[data-a=dup]').onclick = async () => {
    try {
      const { card: f } = await api(`api/board/${c.id}`);
      const body = { space: f.space, title: `${f.title} ${t('(copy)')}`, body: f.body, priority: f.priority, tags: f.tags, status: f.status === 'done' ? 'todo' : f.status };
      for (const k of ['estimate_hours', 'start_date', 'due_date', 'start_time', 'end_time']) if (f[k] != null && f[k] !== '') body[k] = f[k];
      const { card } = await post('api/board', body); toast(`${card.code} added`);
    } catch (e) { toast(e.message); }
    done();
  };
  dlg.querySelector('[data-a=trash]').onclick = async () => {
    try { await post(`api/board/${c.id}/delete`); toastAction(`${c.code} moved to the trash`, 'Restore', async () => { try { await post(`api/board/${c.id}/restore`); toast('Restored'); loadBoard(); } catch (e) { toast(e.message); } }); } catch (e) { toast(e.message); }
    done();
  };
  dlg.onclick = e => { if (e.target === dlg) dlg.close(); };
  dlg.showModal();
  dlg.querySelector('.ms-opt.on, .ms-opt')?.focus();
}

let cardRte = null;
/** Open a task (id) or a new one (prefill: {space, status}). */
async function openCard(id, prefill = {}) {
  const dlg = $('#card-dialog');
  if (!cardRte) cardRte = makeRte($('#cd-rte'));
  let d = { card: { space: prefill.space ?? state.space, status: prefill.status || 'todo', priority: 3, title: prefill.title || '', body: prefill.body || '', due_date: prefill.due_date || null,
    tags: [], links: prefill.links || [], depends_on: [], blocks: [], in_calendar: 0 }, can_invite: true, history: [], time: [], depends_on: [], blocks: [] };
  if (id) { try { d = await api(`api/board/${id}`); } catch (e) { toast(e.message); return; } }
  const c = d.card, isNew = !id;
  let deps = d.depends_on.slice();
  $('#cd-code').textContent = isNew ? 'New task' : c.code;
  $('#cd-space').innerHTML = state.spaces.filter(x => !x.archived || x.id === c.space).map(x => `<option value="${x.id}">${esc(x.name)}</option>`).join('');
  $('#cd-space').value = String(c.space);
  $('#cd-space').title = 'Space';
  $('#cd-title').value = c.title;
  $('#cd-status').innerHTML = Object.entries(board.statuses && Object.keys(board.statuses).length ? board.statuses : { idea: 'Ideas', todo: 'To do', doing: 'In progress', blocked: 'Blocked', done: 'Done' }).map(([k, v]) => `<option value="${k}">${v}</option>`).join('');
  $('#cd-status').value = c.status; $('#cd-priority').value = String(c.priority);
  $('#cd-start').value = c.start_date || ''; $('#cd-due').value = c.due_date || '';
  $('#cd-from').value = c.start_time || ''; $('#cd-to').value = c.end_time || '';
  $('#cd-from').onchange = () => { // a time makes it a meeting: one hour by default, shown in the calendar
    const f = $('#cd-from').value; if (!f) return;
    if (!$('#cd-to').value) { const [h, m] = f.split(':').map(Number); $('#cd-to').value = `${String(Math.min(h + 1, 23)).padStart(2, '0')}:${String(h >= 23 ? 59 : m).padStart(2, '0')}`; }
    if (!c.start_time) $('#cd-cal').checked = true;
    if (!$('#cd-start').value && !$('#cd-due').value) $('#cd-due').value = today();
  };
  $('#cd-estimate').value = c.estimate_hours != null ? fmtH(c.estimate_hours) : '';
  $('#cd-cal').checked = !!c.in_calendar;
  $('#cd-tags').value = (c.tags || []).join(', ');
  $('#cd-guests').value = (c.attendees || []).join(', '); $('#cd-loc').value = c.location || '';
  // meeting invitations, by email (Outlook, Gmail, Apple Calendar... show Accept / Decline)
  const sent = c.invited?.to?.length ? c.invited : null;
  const paintInvite = () => {
    const guests = $('#cd-guests').value.trim();
    $('#cd-invite').hidden = !guests && !sent;
    const changed = sent && (c.invite_state === 'outdated' || guests !== (c.attendees || []).join(', ') || $('#cd-loc').value !== (c.location || '')
      || $('#cd-title').value !== c.title || ['start', 'due', 'from', 'to'].some(k => $('#cd-' + k).value !== (c[{ start: 'start_date', due: 'due_date', from: 'start_time', to: 'end_time' }[k]] || '')));
    $('#cd-invite-state').textContent = !d.can_invite ? t('To send invitations, connect your mailbox in Settings.')
      : !sent ? t('Not invited yet: they get an invitation to accept in their calendar (Outlook, Gmail, Apple…).')
      : changed ? t('Changed since the invitations: send them the update.')
      : t('Invitations sent on {a} to {b}.', { a: new Date(sent.at * 1000).toLocaleString(LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }), b: sent.to.join(', ') });
    $('#cd-invite-send').textContent = !sent ? t('Send the invitations') : changed ? t('Send the update') : t('Send again');
    $('#cd-invite-send').disabled = !d.can_invite || !guests;
    $('#cd-invite-cancel').hidden = !sent || !d.can_invite;
  };
  ['cd-guests', 'cd-loc', 'cd-title', 'cd-start', 'cd-due', 'cd-from', 'cd-to'].forEach(i => $('#' + i).oninput = paintInvite);
  $('#cd-invite-send').onclick = async () => {
    if (!$('#cd-start').value && !$('#cd-due').value) { toast(t('An invitation needs a date.')); return; }
    try {
      let id = c.id;
      if (isNew) id = (await post('api/board', formBody())).card.id; // saved first: the guests get what is shown
      else await post(`api/board/${c.id}`, { ...formBody(), version: c.version });
      const r = await post(`api/board/${id}/invite`, {});
      toast(r.result); close(); loadBoard();
    } catch (err) { toast(err.message); }
  };
  $('#cd-invite-cancel').onclick = async () => {
    if (!confirm(t('Tell the {a} guest(s) that the meeting is cancelled?', { a: sent.to.length }))) return;
    try { const r = await post(`api/board/${c.id}/invite`, { cancel: true }); toast(r.result); close(); loadBoard(); } catch (err) { toast(err.message); }
  };
  cardRte.value = c.body || '';
  const warn = (c.warnings || []);
  $('#cd-warn').hidden = !warn.length; $('#cd-warn').innerHTML = warn.map(w => `<div>${BICON.warn}<span>${esc(w.text)}</span></div>`).join('');
  const paintDeps = () => {
    $('#cd-deps').innerHTML = deps.map(x => { const sp = spaceOf(x.space); return `<span class="dep${x.status === 'done' ? ' done' : ''}" title="${esc(sp.name)} · ${esc(board.statuses?.[x.status] || x.status)}"><i style="background:${esc(sp.color || 'var(--muted-foreground)')}"></i><b>${esc(x.code)}</b> ${esc(x.title)}${x.status === 'done' ? ' ✓' : ''}<button type="button" data-id="${x.id}" aria-label="Remove">×</button></span>`; }).join('') || '<span class="muted small">Nothing: it can start any time.</span>';
    $('#cd-deps').querySelectorAll('button').forEach(b => b.onclick = () => { deps = deps.filter(x => x.id !== +b.dataset.id); paintDeps(); });
  };
  paintDeps();
  $('#cd-blocks').innerHTML = (d.blocks.length ? 'Blocks: ' + d.blocks.map(x => `<b>${esc(x.code)}</b> ${esc(x.title)}`).join(', ') : '')
    + (c.links?.length ? `<div class="cd-links">${c.links.map(l => l.type === 'email' ? `<a href="#mail">✉ ${esc(l.label || 'email')}</a>` : l.type === 'file' ? `<a href="#" class="cite" data-file="${+l.ref}">${CITE_SVG}${esc(l.label || 'document')}</a>` : `<span>${esc(l.label || '')}</span>`).join('')}</div>` : '');
  $('#cd-blocks').querySelector('a[href="#mail"]')?.addEventListener('click', () => dlg.close());
  // dependency search
  const q = $('#cd-dep-q'), hits = $('#cd-dep-hits'); q.value = ''; hits.hidden = true;
  q.oninput = () => { clearTimeout(q.t); q.t = setTimeout(async () => {
    const term = q.value.trim(); if (!term) { hits.hidden = true; return; }
    try {
      const { cards } = await api('api/board/find?q=' + encodeURIComponent(term));
      const list = cards.filter(x => x.id !== c.id && !deps.some(y => y.id === x.id) && !x.deleted_at);
      hits.innerHTML = list.length ? list.map(x => `<button type="button" data-id="${x.id}"><b>${esc(x.code)}</b> ${esc(x.title)} <span class="muted small">${esc(spaceOf(x.space).name)}</span></button>`).join('') : '<p class="muted small">No task found.</p>';
      hits.hidden = false;
      hits.querySelectorAll('button').forEach(b => b.onclick = () => { deps.push(list.find(x => x.id === +b.dataset.id)); paintDeps(); q.value = ''; hits.hidden = true; q.focus(); });
    } catch {}
  }, 200); };
  q.onkeydown = e => { if (e.key === 'Enter') { e.preventDefault(); hits.querySelector('button')?.click(); } if (e.key === 'Escape') { e.stopPropagation(); hits.hidden = true; } };
  // time and history (existing tasks)
  $('#cd-time').hidden = $('#cd-history').hidden = $('#cd-delete').hidden = isNew;
  const paintTime = (card, entries) => {
    $('#cd-time-sum').textContent = card.spent_hours || card.estimate_hours ? `· ${fmtH(card.spent_hours) || '0h'}${card.estimate_hours ? ' of ' + fmtH(card.estimate_hours) : ''}` : '';
    $('#cd-time-list').innerHTML = entries.map(t => `<div class="trow"><span>${fmtDay(t.day)}</span><b>${fmtH(+t.hours)}</b><span class="muted">${esc(t.note)}</span><button type="button" class="icon-btn" data-t="${t.id}" aria-label="Remove">×</button></div>`).join('');
    $('#cd-time-list').querySelectorAll('[data-t]').forEach(b => b.onclick = async () => { await post(`api/board/time/${b.dataset.t}/delete`); const r = await api(`api/board/${c.id}`); paintTime(r.card, r.time); });
  };
  if (!isNew) {
    paintTime(c, d.time);
    $('#cd-time-day').value = today(); $('#cd-time-h').value = ''; $('#cd-time-note').value = '';
    $('#cd-time-add').onclick = async () => {
      try { await post(`api/board/${c.id}/time`, { hours: $('#cd-time-h').value, day: $('#cd-time-day').value, note: $('#cd-time-note').value }); const r = await api(`api/board/${c.id}`); paintTime(r.card, r.time); $('#cd-time-h').value = $('#cd-time-note').value = ''; c.version = r.card.version; }
      catch (e) { toast(e.message); }
    };
    $('#cd-history-list').innerHTML = d.history.map(h => `<div class="hrow"><span class="muted small">${new Date(h.ts * 1000).toLocaleString(LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })}</span><span>${esc(h.what)}</span><span class="muted small">${esc(h.who)}</span>${h.can_undo ? `<button type="button" class="btn small btn-quiet" data-h="${h.id}">Undo</button>` : '<span></span>'}</div>`).join('');
    $('#cd-history-list').querySelectorAll('[data-h]').forEach(b => b.onclick = async () => { try { await post(`api/board/undo/${b.dataset.h}`); toast('Undone'); dlg.close(); loadBoard(); openCard(c.id); } catch (e) { toast(e.message); } });
  }
  $('#cd-time').open = false; $('#cd-history').open = false;
  const close = () => { dlg.close(); };
  $('#cd-close').onclick = $('#cd-cancel').onclick = close;
  $('#cd-delete').dataset.confirm = ''; $('#cd-delete').textContent = 'Move to trash';
  $('#cd-delete').onclick = async e => {
    const b = e.currentTarget;
    if (b.dataset.confirm !== '1' && c.blocks?.length) { b.dataset.confirm = '1'; b.textContent = `${c.blocks.length} task(s) wait for it: delete anyway?`; return; }
    if (sent && d.can_invite && confirm(t('Also tell the {a} guest(s) that the meeting is cancelled?', { a: sent.to.length }))) {
      try { await post(`api/board/${c.id}/invite`, { cancel: true }); } catch (err) { toast(err.message); return; }
    }
    try { const r = await post(`api/board/${c.id}/delete`); close(); toast(`${c.code} moved to the trash` + (r.waiting.length ? ` (${r.waiting.join(', ')} waited for it)` : '')); loadBoard(); } catch (err) { toast(err.message); }
  };
  const formBody = () => ({ title: $('#cd-title').value, body: cardRte.value, status: $('#cd-status').value, priority: +$('#cd-priority').value, start_date: $('#cd-start').value,
    due_date: $('#cd-due').value, start_time: $('#cd-from').value, end_time: $('#cd-from').value ? $('#cd-to').value : '', estimate_hours: $('#cd-estimate').value.trim(), in_calendar: $('#cd-cal').checked, tags: $('#cd-tags').value,
    attendees: $('#cd-guests').value, location: $('#cd-loc').value,
    space: +$('#cd-space').value, depends_on: deps.map(x => x.id), ...(isNew && c.links?.length ? { links: c.links } : {}) });
  $('#card-form').onsubmit = async e => {
    e.preventDefault();
    const body = formBody();
    try {
      if (isNew) { const r = await post('api/board', body); toast(`${r.card.code} added`); }
      else await post(`api/board/${c.id}`, { ...body, version: c.version });
      close(); loadBoard();
    } catch (err) {
      if (err.status === 409) { if (confirm(err.message + '\n\nReload it? (your changes in this window will be lost)')) { close(); openCard(c.id); } }
      else toast(err.message);
    }
  };
  paintInvite();
  dlg.showModal();
  if (isNew) $('#cd-title').focus(); else dlg.focus(); // no keyboard popping up on phones
}

/** Month grid (a list of days on phones): tasks on their due date (and start), your calendar's events if wanted. */
async function renderCalendar() {
  const iso = d => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  const now = new Date();
  if (!/^\d{4}-\d{2}$/.test(boardPrefs.month || '')) boardPrefs.month = iso(now).slice(0, 7);
  const [y, mo] = boardPrefs.month.split('-').map(Number);
  const first = new Date(y, mo - 1, 1), last = new Date(y, mo, 0);
  const gridStart = new Date(first); gridStart.setDate(1 - ((first.getDay() + 6) % 7));
  const gridEnd = new Date(last); gridEnd.setDate(last.getDate() + (7 - ((last.getDay() + 6) % 7) - 1));
  const sp = boardPrefs.space === '' ? '' : `&space=${boardPrefs.space}`;
  const d = await api(`api/board/calendar?from=${iso(gridStart)}&to=${iso(gridEnd)}${sp}${boardPrefs.agenda ? '&events=1' : ''}`);
  if (boardMode() !== 'calendar') return;
  board.refs = board.refs || {};
  boardTags(tagCounts(d.cards)); d.cards = filterCards(d.cards); if (boardFiltered()) d.events = (d.events || []).filter(eventMatches);
  const root = $('#board'); root.className = 'calendar'; root.innerHTML = '';
  $('#board-summary').hidden = true;
  const bar = document.createElement('div'); bar.className = 'cal-bar';
  bar.innerHTML = `<button type="button" class="icon-btn" data-m="-1" aria-label="Previous month">‹</button><b>${first.toLocaleDateString(LOCALE, { month: 'long', year: 'numeric' })}</b>
    <button type="button" class="icon-btn" data-m="1" aria-label="Next month">›</button><button type="button" class="btn small btn-quiet" data-m="0">Today</button>
    <label class="small"><input type="checkbox" id="cal-agenda"${boardPrefs.agenda ? ' checked' : ''}${d.calendar ? '' : ' disabled'}> Show my agenda</label>
    <span class="spacer"></span><button type="button" class="btn small" id="cal-link">${BICON.cal} Calendar link</button>`;
  bar.querySelectorAll('[data-m]').forEach(b => b.onclick = () => {
    const k = +b.dataset.m; const t = k ? new Date(y, mo - 1 + k, 1) : now; boardPrefs.month = iso(t).slice(0, 7); saveBoardPrefs(); loadBoard();
  });
  bar.querySelector('#cal-agenda').onchange = e => { boardPrefs.agenda = e.target.checked; saveBoardPrefs(); loadBoard(); };
  bar.querySelector('#cal-link').onclick = () => showCalendarLink(d.google ? 'Google Calendar' : d.outlook ? 'Outlook' : '');
  root.append(bar);
  if (d.events_error) root.append(Object.assign(document.createElement('p'), { className: 'muted small', textContent: 'Your agenda could not be read: ' + d.events_error }));
  // what goes on each day
  const days = {};
  const put = (day, item) => (days[day] ||= []).push(item);
  for (const c of d.cards) {
    if (c.start_time) { put(c.start_date || c.due_date, { c, kind: 'slot', time: c.start_time }); if (c.due_date && c.start_date && c.due_date !== c.start_date) put(c.due_date, { c, kind: 'due' }); continue; }
    if (c.due_date) put(c.due_date, { c, kind: 'due' });
    if (c.start_date && c.start_date !== c.due_date) put(c.start_date, { c, kind: 'start' });
  }
  for (const e of d.events) {
    const s = new Date(e.start * 1000), en = new Date((e.end || e.start) * 1000 - (e.all_day ? 1000 : 0));
    for (const t = new Date(s.getFullYear(), s.getMonth(), s.getDate()); t <= en; t.setDate(t.getDate() + 1)) put(iso(t), { e, time: e.all_day ? '' : s.toLocaleTimeString(LOCALE, { hour: '2-digit', minute: '2-digit' }) });
  }
  const t0 = iso(now);
  const chip = it => {
    if (it.e) return `<div class="cal-ev" title="${esc(it.e.title)}${it.e.location ? ' · ' + esc(it.e.location) : ''}">${it.time ? `<span>${it.time}</span> ` : ''}${esc(it.e.title)}</div>`;
    const c = it.c, s = spaceOf(c.space), late = it.kind !== 'start' && c.status !== 'done' && (c.due_date || c.start_date) < t0;
    const hours = c.start_time ? c.start_time + (c.end_time ? '–' + c.end_time : '') : '';
    return `<div class="cal-task p${c.priority}${c.status === 'done' ? ' done' : ''}${late ? ' late' : ''}${it.kind === 'start' ? ' start' : ''}" data-id="${c.id}" draggable="${it.kind !== 'start'}" style="--sp:${esc(s.color || 'var(--muted-foreground)')}"
      title="${esc(c.code)} ${esc(c.title)} · ${it.kind === 'start' ? 'starts' : it.kind === 'slot' ? esc(hours) : 'due'}${c.in_calendar ? ' · in your calendar' : ''}">${it.kind === 'start' ? '▸ ' : ''}${it.kind === 'slot' ? `<span>${esc(c.start_time)}</span> ` : ''}<b>${esc(c.code)}</b> ${esc(c.title)}</div>`;
  };
  const sortDay = list => list.sort((a, b) => (a.time ? 0 : 1) - (b.time ? 0 : 1) || (a.time || '').localeCompare(b.time || '') || (a.e ? 0 : 1) - (b.e ? 0 : 1) || (a.c && b.c ? a.c.priority - b.c.priority : 0));
  const narrow = matchMedia('(max-width: 760px)').matches;
  if (narrow) { // agenda: days with something, from the start of the month (or today)
    const list = document.createElement('div'); list.className = 'cal-list';
    const late = d.cards.filter(c => c.due_date && c.due_date < t0 && c.status !== 'done');
    if (late.length && boardPrefs.month === t0.slice(0, 7)) list.innerHTML = `<h4 class="late">Overdue</h4>` + late.map(c => chip({ c, kind: 'due' })).join('');
    for (const t = new Date(first); t <= last; t.setDate(t.getDate() + 1)) {
      const k = iso(t); if (!days[k] || (k < t0 && boardPrefs.month === t0.slice(0, 7))) continue;
      list.innerHTML += `<h4${k === t0 ? ' class="today"' : ''}>${t.toLocaleDateString(LOCALE, { weekday: 'long', day: 'numeric', month: 'long' })}</h4>` + sortDay(days[k]).map(chip).join('');
    }
    if (!list.innerHTML) list.innerHTML = '<p class="muted">Nothing dated this month.</p>';
    root.append(list);
  } else {
    const grid = document.createElement('div'); grid.className = 'cal-grid';
    grid.innerHTML = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map(n => `<div class="cal-dow">${n}</div>`).join('');
    for (const t = new Date(gridStart); t <= gridEnd; t.setDate(t.getDate() + 1)) {
      const k = iso(t), cell = document.createElement('div');
      cell.className = 'cal-day' + (t.getMonth() !== mo - 1 ? ' other' : '') + (k === t0 ? ' today' : '') + ((t.getDay() + 6) % 7 > 4 ? ' weekend' : '');
      cell.dataset.day = k;
      cell.innerHTML = `<span class="cal-num">${t.getDate()}</span>` + sortDay(days[k] || []).map(chip).join('');
      cell.ondragover = e => { e.preventDefault(); cell.classList.add('over'); };
      cell.ondragleave = () => cell.classList.remove('over');
      cell.ondrop = async e => {
        e.preventDefault(); cell.classList.remove('over');
        const id = +e.dataTransfer.getData('text/plain'); const c = d.cards.find(x => x.id === id); if (!c) return;
        try { if (!await rescheduleCard(c, k)) return; } catch (err) { toast(err.message); }
        loadBoard();
      };
      cell.onclick = e => { if (e.target === cell || e.target.classList.contains('cal-num')) openCard(null, { space: boardPrefs.space === '' ? state.space : +boardPrefs.space, due_date: k }); };
      grid.append(cell);
    }
    root.append(grid);
  }
  root.querySelectorAll('.cal-task').forEach(el => {
    el.onclick = () => openCard(+el.dataset.id);
    el.ondragstart = e => e.dataTransfer.setData('text/plain', el.dataset.id);
  });
}

async function showCalendarLink(google) {
  const { url } = await api('api/board/ics');
  $('#bs-title').textContent = 'Tasks in your calendar';
  $('#bs-list').innerHTML = `<p class="small">Tasks with <b>Show in my calendar</b> ticked appear as all-day events, from their start to their due date. The others stay here.</p>
    ${google ? `<p class="small">${esc(google)} is connected: they are added there automatically and kept up to date.</p>` : ''}
    <p class="small">${google ? 'For another calendar app' : 'To see them in your calendar app'} (Google, Apple, Outlook…), subscribe to this private link. Anyone with it can read those tasks: keep it to yourself.</p>
    <div class="row"><input id="ics-url" readonly value="${esc(url)}" style="flex:1;min-width:0"><button type="button" class="btn small" id="ics-copy">Copy</button></div>
    <p class="muted small">Google Calendar: Other calendars → + → From URL. Subscribed calendars refresh every few hours. <button type="button" class="btn small btn-quiet" id="ics-reset">Make a new link</button> (the old one stops working)</p>`;
  $('#ics-copy').onclick = () => copyText($('#ics-url').value);
  $('#ics-reset').onclick = async () => { if (!confirm('Make a new link? Calendars subscribed to the old one will stop updating.')) return; await post('api/board/ics'); showCalendarLink(google); };
  $('#bs-close').onclick = () => $('#board-side').close();
  if (!$('#board-side').open) $('#board-side').showModal();
}

async function showBoardTrash() {
  const { cards } = await api('api/board/trash');
  $('#bs-title').textContent = 'Trash';
  $('#bs-list').innerHTML = cards.length ? '<p class="muted small">Deleted tasks stay here for 30 days.</p>' + cards.map(c => `<div class="hrow"><b>${esc(c.code)}</b><span>${esc(c.title)}</span><span class="muted small">${new Date(c.deleted_at * 1000).toLocaleDateString(LOCALE)}</span><button type="button" class="btn small" data-id="${c.id}">Restore</button></div>`).join('')
    : '<p class="muted">The trash is empty.</p>';
  $('#bs-list').querySelectorAll('[data-id]').forEach(b => b.onclick = async () => { try { await post(`api/board/${b.dataset.id}/restore`); toast('Restored'); showBoardTrash(); loadBoard(); } catch (e) { toast(e.message); } });
  $('#bs-close').onclick = () => $('#board-side').close();
  if (!$('#board-side').open) $('#board-side').showModal();
}

async function showBoardChanges() {
  const { changes } = await api('api/board/recent' + (boardPrefs.space !== '' ? '?space=' + boardPrefs.space : ''));
  $('#bs-title').textContent = 'Recent changes';
  $('#bs-list').innerHTML = changes.length ? changes.map(h => `<div class="hrow"><span class="muted small">${new Date(h.ts * 1000).toLocaleString(LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })}</span><span><a href="#board" data-id="${h.card}"><b>${esc(h.code)}</b></a> ${esc(h.what)}</span><span class="muted small">${esc(h.who)}</span><span></span></div>`).join('')
    : '<p class="muted">No changes yet.</p>';
  $('#bs-list').querySelectorAll('a[data-id]').forEach(a => a.onclick = e => { e.preventDefault(); $('#board-side').close(); openCard(+a.dataset.id); });
  $('#bs-close').onclick = () => $('#board-side').close();
  if (!$('#board-side').open) $('#board-side').showModal();
}

// ---- channels ----
const b64ToBytes = s => { const b = atob((s + '='.repeat((4 - s.length % 4) % 4)).replace(/-/g, '+').replace(/_/g, '/')); return Uint8Array.from(b, c => c.charCodeAt(0)); };
async function pushSubscription() {
  if (!('serviceWorker' in navigator) || !('PushManager' in window)) return null;
  const reg = await navigator.serviceWorker.getRegistration();
  return reg ? reg.pushManager.getSubscription() : null;
}
async function enablePush() {
  if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
    throw new Error(/iPhone|iPad/.test(navigator.userAgent) ? 'On iPhone and iPad: Share → Add to Home Screen, open Talixio from there, then turn this on.' : 'This browser does not support push notifications. It needs HTTPS.');
  }
  if (await Notification.requestPermission() !== 'granted') throw new Error('Notifications are blocked for this site in your browser settings.');
  const reg = await navigator.serviceWorker.register('sw.js', { scope: './' });
  await navigator.serviceWorker.ready;
  const { key } = await api('api/push/key');
  const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64ToBytes(key) });
  await post('api/push/subscribe', sub.toJSON());
}
async function disablePush() {
  const sub = await pushSubscription();
  if (sub) { await post('api/push/unsubscribe', { endpoint: sub.endpoint }); await sub.unsubscribe(); }
}
// "2026-10-17 13:35 message": the message on its own line, so it is translated like any other text
const lastError = (e, what = 'Last error') => { const m = String(e).match(/^(\d{4}-\d\d-\d\d \d\d:\d\d) ([\s\S]*)$/);
  return `<p class="err">${what}${m ? ` (${esc(m[1])})` : ''}:</p><p class="err">${esc(m ? m[2] : e)}</p>`; };
async function loadChannels() {
  const { channels, notify_on } = await api('api/channels');
  const mySub = await pushSubscription().catch(() => null);
  const box = $('#channels'); box.innerHTML = '';
  for (const c of channels) {
    const on = c.state === 'on', partial = ['notifications only', 'read only'].includes(c.state);
    const el = document.createElement('div'); el.className = 'channel';
    const uses = [c.chat ? 'chat' : null, notify_on.includes(c.id) ? 'notifications' : null].filter(Boolean).join(' + ');
    el.innerHTML = `<h3>${esc(c.name)} <span class="pill ${on ? 'on' : partial ? 'partial' : 'off'}">${esc(c.state)}</span>${uses && (on || partial) ? `<span class="chip">${uses}</span>` : ''}</h3>
      <div class="actions"></div>
      <p>${esc(c.detail)}</p>${c.error ? lastError(c.error) : ''}`;
    if (c.id === 'webpush') {
      const b = document.createElement('button'); b.className = 'btn small' + (mySub ? '' : ' btn-primary'); b.type = 'button';
      b.textContent = mySub ? 'Turn off on this device' : 'Turn on for this device';
      b.onclick = async () => {
        b.disabled = true;
        try { if (mySub) { await disablePush(); toast('Push notifications off on this device'); } else { await enablePush(); toast('Push notifications on for this device'); $('#notify-btn').hidden = true; } loadChannels(); }
        catch (e) { toast(e.message); b.disabled = false; }
      };
      el.querySelector('.actions').append(b);
    }
    box.append(el);
  }
  setInfo('channels', channels.filter(c => c.state === 'on').length);
}

// ---- updates ----
async function loadUpdate() {
  let d;
  try { d = await api('api/update'); }
  catch { if (state.updating) setTimeout(loadUpdate, 3000); return; } // the app restarts during an update
  const box = $('#update'); box.hidden = false; sectionTabs('system');
  if (!d.installed) { box.innerHTML = `<div class="row between"><h3>Updates</h3><span class="version">${esc(t('Version {v}', { v: d.version?.label || '?' }))}</span></div><p class="muted small">Updates from the app work on an installation made with <code>git clone</code> + <code>install.sh</code>.</p>`; return; }
  const v = d.version || {}, st = d.status || {};
  const busy = ['updating', 'checking'].includes(st.state);
  setInfo('update', st.state === 'available');
  if (state.updating && !busy && state.updateFrom && v.sha !== state.updateFrom) { toast('Updated. Reloading…'); setTimeout(() => location.reload(), 1200); return; }
  if (state.updating && !busy && ['failed', 'done', 'rolled_back'].includes(st.state)) { state.updating = false; if (st.state !== 'failed') { setTimeout(() => location.reload(), 1200); } }
  const when = t => t ? new Date(t * 1000).toLocaleString(LOCALE, { dateStyle: 'medium', timeStyle: 'short' }) : 'never';
  box.innerHTML = `<div class="row between"><h3>Updates</h3><span class="version">${esc(t('Version {v}', { v: v.number || '?' }))} · ${esc(v.short || '?')} · ${esc((v.date || '').slice(0, 10))}</span></div>
    <p class="small ${st.state === 'failed' ? 'error' : 'muted'}">${esc(st.message || 'Not checked yet.')} ${st.checked_at ? '· checked ' + when(st.checked_at) : ''}${d.auto ? ' · installs automatically at night' : ''}</p>
    ${st.state === 'available' && st.commits?.length ? `<ul>${st.commits.map(c => `<li>${esc(c.subject)} <span class="muted small">${esc(c.date)}</span></li>`).join('')}</ul>` : ''}
    ${busy || st.state === 'failed' ? `<div class="log">${esc((st.log || '').split('\n').slice(-14).join('\n'))}</div>` : ''}
    <div class="row" style="flex-wrap:wrap">
      ${st.state === 'available' ? '<button class="btn btn-primary" data-u="update" type="button">Update now</button>' : ''}
      <button class="btn" data-u="check" type="button" ${busy ? 'disabled' : ''}>${busy ? (st.state === 'checking' ? 'Checking…' : 'Updating…') : 'Check now'}</button>
      ${st.can_rollback && !busy ? '<button class="btn btn-quiet" data-u="rollback" type="button">Restore previous version</button>' : ''}
    </div>`;
  box.querySelectorAll('[data-u]').forEach(b => b.onclick = async () => {
    if (b.dataset.u !== 'check' && b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = b.dataset.u === 'update' ? 'Confirm: back up and update' : 'Confirm restore'; return; }
    try {
      await post('api/update/' + b.dataset.u);
      if (b.dataset.u === 'check') state.checkPolls = 10; else { state.updating = true; state.updateFrom = v.sha; }
      toast(b.dataset.u === 'check' ? 'Checking…' : b.dataset.u === 'update' ? 'Updating: a backup is made first. The app restarts at the end.' : 'Restoring…');
    } catch (e) { toast(e.message); }
    setTimeout(loadUpdate, 1500);
  });
  if (busy || state.updating) setTimeout(loadUpdate, 3000);
  else if (state.checkPolls > 0) { state.checkPolls--; setTimeout(loadUpdate, 2000); }
}

// ---- settings ----
function fieldInput(f) {
  const id = 'set-' + f.key;
  const eff = f.value !== '' ? f.value : f.default;
  const off = f.locked ? ' disabled' : ''; // set by the administrator (1.72.0)
  if (f.type === 'bool') return `<input id="${id}" type="checkbox" ${eff === '1' ? 'checked' : ''}${off}>`;
  if (f.type === 'select') return `<select id="${id}"${off}>${Object.entries(f.options).map(([v, l]) => `<option value="${esc(v)}" ${v === eff ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>`;
  if (f.type === 'multi') {
    const on = (eff || '').split(',');
    return `<div class="checks" id="${id}">${Object.entries(f.options).map(([v, l]) => `<label><input type="checkbox" value="${esc(v)}" ${on.includes(v) ? 'checked' : ''}> ${esc(l)}</label>`).join('')}</div>`;
  }
  if (f.type === 'routes') { // 1.68.0: a kind of notification per row, a channel per column
    const on = routesOf(eff, f.default), chs = Object.entries(f.options.channels);
    return `<table class="routes" id="${id}"><thead><tr><th></th>${chs.map(([, l]) => `<th>${esc(t(l))}</th>`).join('')}</tr></thead><tbody>${
      Object.entries(f.options.types).map(([ty, l]) => `<tr><th scope="row">${esc(t(l))}</th>${chs.map(([c, cl]) =>
        `<td><input type="checkbox" data-type="${esc(ty)}" value="${esc(c)}" aria-label="${esc(t(l) + ' · ' + t(cl))}" ${(on[ty] || []).includes(c) ? 'checked' : ''}></td>`).join('')}</tr>`).join('')}</tbody></table>`;
  }
  if (f.type === 'sites' && f.locked) return `<input id="${id}" type="hidden" value="${esc(siteList(f.value).join(','))}"><p class="no-i18n">${esc(siteList(f.value).join(', ') || '—')}</p>`;
  if (f.type === 'sites') return `<div class="sites" data-for="${f.key}"><input id="${id}" type="hidden" value="${esc(siteList(f.value).join(','))}">
    <div class="site-add"><input type="text" class="no-i18n" data-site-new autocomplete="off" placeholder="${esc(t('Add a site: lemonde.fr or a full address'))}"><button type="button" class="btn" data-site-add>${esc(t('Add'))}</button></div>
    <p class="err" data-site-err hidden></p>
    <div class="site-bar"><input type="search" class="no-i18n" data-site-find placeholder="${esc(t('Search the list'))}"><span class="muted small" data-site-n></span>
      <button type="button" class="link" data-site-io>${esc(t('Import / export'))}</button></div>
    <div class="site-io" hidden><textarea rows="5" data-site-text spellcheck="false" placeholder="${esc(t('One site per line'))}"></textarea>
      <div class="row"><button type="button" class="btn" data-site-apply>${esc(t('Replace the list with this text'))}</button><button type="button" class="btn" data-site-merge>${esc(t('Add these to the list'))}</button></div></div>
    <div class="site-chips"></div></div>`;
  if (f.type === 'secret') return `<input id="${id}" type="password" autocomplete="new-password" placeholder="${f.set ? 'Set (' + esc(f.hint.trim()) + '). Type to replace.' : 'Not set'}">`;
  return `<input id="${id}" type="${f.type === 'number' ? 'text' : f.type === 'url' ? 'url' : 'text'}" ${f.type === 'number' ? 'inputmode="decimal"' : ''} value="${esc(f.value)}" placeholder="${esc(f.default || '')}"${f.locked ? ' disabled' : ''}>`;
}
/** 'https://www.Lemonde.fr/x', 'lemonde.fr' → 'lemonde.fr' (same rule as Config::siteOf); '' when it is not a web site. */
function siteHost(x) {
  let h = String(x).trim().toLowerCase().replace(/^[a-z][a-z0-9+.-]*:\/\//, '').replace(/[/?#].*$/, '').replace(/^.*@/, '').replace(/:\d+$/, '').replace(/\.$/, '').replace(/^www\./, '');
  return /^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]+$/.test(h) || h === 'localhost' ? h : '';
}
function siteList(v) { return [...new Set(String(v || '').split(/[\s,;]+/).map(siteHost).filter(Boolean))]; }
/** The trusted / blocked sites manager: chips with ✕, add field (full addresses accepted), search, import/export as text. */
function initSites(box) {
  const hid = box.querySelector('input[type=hidden]'), chips = box.querySelector('.site-chips'), err = box.querySelector('[data-site-err]');
  const nw = box.querySelector('[data-site-new]'), find = box.querySelector('[data-site-find]'), io = box.querySelector('.site-io'), txt = box.querySelector('[data-site-text]');
  let list = hid.value ? hid.value.split(',') : [];
  const commit = () => { hid.value = list.join(','); hid.dispatchEvent(new Event('input', { bubbles: true })); draw(); };
  const draw = () => {
    const q = find.value.trim().toLowerCase(), shown = list.filter(s => s.includes(q)).sort();
    chips.innerHTML = shown.map(s => `<span class="site-chip no-i18n">${esc(s)}<button type="button" data-rm="${esc(s)}" aria-label="${esc(t('Remove'))} ${esc(s)}">✕</button></span>`).join('') || `<span class="muted small">${esc(list.length ? t('No site matches.') : t('No site yet.'))}</span>`;
    box.querySelector('[data-site-n]').textContent = list.length ? (q ? `${shown.length} / ${list.length}` : String(list.length)) : '';
    txt.value = [...list].sort().join('\n');
  };
  const add = (raw, merge = true) => {
    const bad = [], ok = [];
    for (const x of String(raw).split(/[\s,;]+/).filter(Boolean)) { const s = siteHost(x); (s ? ok : bad).push(s || x); }
    err.hidden = !bad.length; err.textContent = bad.length ? t('Not a web site address: {x}', { x: bad.slice(0, 3).join(', ') }) : '';
    if (bad.length) return false;
    list = [...new Set([...(merge ? list : []), ...ok])]; commit(); return true;
  };
  box.querySelector('[data-site-add]').onclick = () => { if (add(nw.value)) nw.value = ''; nw.focus(); };
  nw.onkeydown = e => { if (e.key === 'Enter') { e.preventDefault(); box.querySelector('[data-site-add]').click(); } };
  find.oninput = e => { e.stopPropagation(); draw(); };
  nw.oninput = e => { e.stopPropagation(); err.hidden = true; };
  chips.onclick = e => { const b = e.target.closest('[data-rm]'); if (b) { list = list.filter(s => s !== b.dataset.rm); commit(); } };
  box.querySelector('[data-site-io]').onclick = () => { io.hidden = !io.hidden; if (!io.hidden) txt.focus(); };
  box.querySelector('[data-site-apply]').onclick = () => { if (add(txt.value, false)) io.hidden = true; };
  box.querySelector('[data-site-merge]').onclick = () => { if (add(txt.value)) io.hidden = true; };
  txt.oninput = e => e.stopPropagation();
  draw();
}
/** 'approval=webpush;agent=' → {approval: ['webpush'], agent: []}; a type the value does not give takes the default's. */
function routesOf(v, dflt = '') {
  const parse = x => Object.fromEntries(String(x || '').split(';').map(p => p.split('=')).filter(p => p.length === 2 && p[0].trim()).map(([k, c]) => [k.trim(), c.split('+').map(s => s.trim()).filter(Boolean)]));
  return { ...parse(dflt), ...parse(v) };
}
function routesString(f, on) { return Object.keys(f.options.types).map(ty => ty + '=' + Object.keys(f.options.channels).filter(c => (on[ty] || []).includes(c)).join('+')).join(';'); }
function fieldValue(f) {
  const el = document.getElementById('set-' + f.key);
  if (f.type === 'bool') return el.checked ? '1' : '0';
  if (f.type === 'routes') {
    const on = {};
    el.querySelectorAll('input[data-type]').forEach(i => { on[i.dataset.type] ??= []; if (i.checked) on[i.dataset.type].push(i.value); });
    return routesString(f, on);
  }
  if (f.type === 'multi') return [...el.querySelectorAll('input:checked')].map(i => i.value).join(',');
  return el.value.trim();
}
function initialValue(f) {
  const eff = f.value !== '' ? f.value : f.default;
  if (f.type === 'bool') return eff === '1' ? '1' : '0';
  if (f.type === 'multi') return (eff || '').split(',').filter(v => v && (!f.options || Object.prototype.hasOwnProperty.call(f.options, v))).join(','); // 'none' or a value not offered: not a change (audit U12)
  if (f.type === 'secret') return '';
  if (f.type === 'routes') return routesString(f, routesOf(eff, f.default)); // the same table written the same way: not a change
  if (f.type === 'sites') return siteList(f.value).join(',');
  if (f.type === 'select') { // a value the list does not offer (set in the server's environment) shows as the list's choice: not an unsaved change (audit U12)
    const el = document.getElementById('set-' + f.key);
    return el && ![...el.options].some(o => o.value === eff) ? el.value : eff;
  }
  return f.value;
}
/** Settings → Library → Search: which model is in use for search by meaning, the index, and what it costs here.
 *  The model itself is chosen in Model and budget → Models (Embeddings). */
async function loadMeaning(box = $('#meaning')) {
  if (!box) return;
  const m = await api('api/meaning');
  const idx = m.backend !== 'off' && m.index.total ? Math.round(100 * m.index.done / m.index.total) : 100;
  const pull = m.pull && m.pull.state === 'running' ? t('Downloading {model}…', { model: m.pull.model }) : m.pull?.state === 'failed' ? t('Download of {model} failed: {error}', { model: m.pull.model, error: m.pull.error || '' }) : '';
  const ms = m.measure;
  const where = m.backend === 'off' ? '' : m.backend === 'ollama' ? t('on this server') : t('online');
  box.innerHTML = `<b>${esc(t('Search by meaning'))}</b>
    <p class="muted small">${esc(t('Finds documents and past conversations by what they mean, not only their words.'))}</p>
    <p class="small">${m.backend === 'off' ? esc(t('Off: search by words only. Nothing is computed or sent.'))
      : `${esc(t('Model in use:'))} <b class="no-i18n">${esc(m.model)}</b> <span class="pill${m.backend === 'ollama' ? '' : ' out'}">${esc(where)}</span>`}
      <button type="button" class="btn sm" data-a="choose">${esc(t('Choose the model…'))}</button></p>
    ${m.backend !== 'off' ? `<p class="small">${esc(idx < 100 ? t('Index: {done} of {total} passages ready ({pct} %); the rest is done in the background.', { done: nf.format(m.index.done), total: nf.format(m.index.total), pct: idx }) : t('Index: everything is ready ({total} passages).', { total: nf.format(m.index.total) }))}</p>` : ''}
    ${pull ? `<p class="small">${esc(pull)}</p>` : ''}
    <div class="row wrap"><button class="btn small" type="button" data-a="measure" ${m.backend === 'off' ? 'disabled' : ''}>${esc(t('Measure on this server'))}</button>
      <span class="muted small" data-a="out">${ms ? esc(t('A search: {s} ms (question {q} ms + comparing {n} vectors {c} ms, {engine}). Indexing: {p} ms per passage. First call after a pause: {f} ms.', { s: nf.format(ms.search_ms), q: nf.format(ms.query_ms), n: nf.format(ms.vectors), c: nf.format(ms.scan_ms), engine: ms.engine, p: nf.format(ms.passage_ms), f: nf.format(ms.first_ms) })) : ''}</span></div>
    <p class="muted small">${esc(t('Confidential and Secret spaces are only indexed by a model on this server; with an online service they are searched by words.'))} ${esc(t('Comparison engine: {engine}.', { engine: m.engine === 'php' ? t('PHP (slower; sqlite-vec is in the Docker image)') : m.engine }))}</p>`;
  box.querySelector('[data-a=choose]').onclick = () => { // the Embeddings card of the table
    showSection('model');
    setTimeout(() => { if (state.mb.sel !== 'embedding') $('#mb-usages .ucard[data-u="embedding"]')?.click(); }, 250);
  };
  box.querySelector('[data-a=measure]').onclick = async e => {
    const b = e.currentTarget; b.disabled = true; box.querySelector('[data-a=out]').textContent = t('Measuring… (up to a minute if the model has to load)');
    try { await post('api/meaning/measure'); await loadMeaning(box); } catch (err) { box.querySelector('[data-a=out]').textContent = err.message; b.disabled = false; }
  };
  clearTimeout(loadMeaning.t);
  if ((m.pull?.state === 'running' || idx < 100) && box.isConnected) loadMeaning.t = setTimeout(() => { if (box.isConnected && !box.closest('.set-sec')?.hidden) loadMeaning(box).catch(() => {}); }, 5000);
}
// ---- settings page: sections, one Save for everything, search ----
const SET_SECTIONS = [
  ['essentials', 'Essentials', 'M12 3l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.4 6.8 19.1l1-5.8L3.5 9.2l5.9-.9z'],
  ['model', 'Model and budget', 'M9 3v3M15 3v3M9 18v3M15 18v3M3 9h3M3 15h3M18 9h3M18 15h3M6 6h12v12H6zM10 10h4v4h-4z'],
  ['channels', 'Channels', 'M4 5h16v11H8l-4 4z'],
  ['accounts', 'Connected accounts', 'M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1'],
  ['assistants', 'Other assistants', 'M8 10a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM16 12a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM2 20c0-3 2.5-5 6-5s6 2 6 5M14 20c0-2 1.5-3.5 4-3.5s4 1.5 4 3.5'],
  ['library', 'Library and memory', 'M4 4h5v16H4zM10 4h5v16h-5zM16 5l4 1-3 14-4-1'],
  ['learning', 'Learning', 'M12 3a6 6 0 0 0-3.5 10.9V17h7v-3.1A6 6 0 0 0 12 3zM9.5 20h5M10.5 22.5h3'],
  ['security', 'Security', 'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z'],
  ['system', 'System', 'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M5 19l2-2M17 7l2-2'],
];
/** Old links (#settings/brain, #settings/memory…) and names used in messages: which section they mean. */
const SET_ALIAS = { brain: 'model', budget: 'model', memory: 'library', search: 'library', mind: 'learning', learn: 'learning', skills: 'learning', graph: 'learning', connectors: 'accounts', google: 'accounts', calendar: 'accounts',
  spotify: 'accounts', legifrance: 'accounts', mcp: 'accounts', mailbox: 'accounts', notify: 'channels', update: 'system', backups: 'system', totp: 'security' };
/** Fields only useful with a given choice; shown anyway once they hold a value. */
const SHOW_IF = {
  ANTHROPIC_API_KEY: ['TALIXIO_PROVIDER', ['anthropic']], CLAUDE_CODE_OAUTH_TOKEN: ['TALIXIO_PROVIDER', ['claude-code']],
  OPENAI_API_KEY: ['TALIXIO_PROVIDER', ['openai']], OPENAI_BASE_URL: ['TALIXIO_PROVIDER', ['openai']],
  TALIXIO_SOVEREIGN: ['TALIXIO_PROVIDER', ['sovereign']], TALIXIO_SOVEREIGN_KEY: ['TALIXIO_PROVIDER', ['sovereign']], TALIXIO_SOVEREIGN_URL: ['TALIXIO_PROVIDER', ['sovereign']],
  BRAVE_API_KEY: ['TALIXIO_SEARCH', ['brave']], TAVILY_API_KEY: ['TALIXIO_SEARCH', ['tavily']], SEARXNG_URL: ['TALIXIO_SEARCH', ['searxng']],
};
state.setInfo = {};
const setFields = () => (state.setGroups || []).flatMap(g => g.fields);
const fold = s => (s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
function setSection() {
  const p = location.hash.split('/')[1] || '';
  const id = SET_ALIAS[p] || p;
  return SET_SECTIONS.some(s => s[0] === id) ? id : (state.setSection || 'essentials');
}
function showSection(id, scroll = true) {
  id = SET_ALIAS[id] || id;
  if (!SET_SECTIONS.some(s => s[0] === id)) id = 'essentials';
  state.setSection = id;
  if ($('#set-search').value) { $('#set-search').value = ''; setSearch(); }
  document.querySelectorAll('#view-settings .set-sec').forEach(s => { s.hidden = s.dataset.sec !== id; });
  sectionTabs(id);
  if (id === 'assistants') fedLoad();
  document.querySelectorAll('#set-nav a, #set-chips a').forEach(a => { a.classList.toggle('on', a.dataset.sec === id); a.setAttribute('aria-current', a.dataset.sec === id ? 'page' : 'false'); });
  $('#set-chips a.on')?.scrollIntoView({ block: 'nearest', inline: 'center' });
  if (location.hash !== '#settings/' + id) history.replaceState(null, '', '#settings/' + id);
  if (scroll) { const pg = $('#view-settings'); const top = $('#view-settings .set-layout').offsetTop; if (pg.scrollTop > top) pg.scrollTop = top - 8; }
  asstNav();
}
/** Each section's word on its state: [dot class, text]. */
function setNotes() {
  const i = state.setInfo, s = state.status || {};
  return {
    model: s.model_problem ? ['w', t('to set up')] : i.budget ? ['w', t('budget reached')] : ['o', shortModel(s.model || '')],
    channels: i.channels != null ? [i.channels ? 'o' : 'w', t('{n} active', { n: i.channels })] : null,
    accounts: i.accounts != null ? [i.accounts ? 'o' : '', t('{n} connected', { n: i.accounts })] : null,
    security: i.totp != null ? (i.totp ? ['o', t('two-step on')] : ['w', t('two-step off')]) : null,
    system: i.update ? ['w', t('update available')] : null,
  };
}
/** The menu (computer) and chips (phone), each section with a word on its state. */
function renderSetNav() {
  asstNav(); // D9: the Assistant space's own sub-navigation
}
/** The band at the top: what needs a look, each point opening its section. */
function setHealth() {
  const s = state.status || {}, i = state.setInfo, pts = [];
  if (s.model_problem) pts.push(['model', t('The AI model is not set up')]);
  if (s.budget?.state === 'blocked') pts.push(['model', t('The budget is reached')]);
  if (state.status && !s.worker_online) pts.push(['system', t('The background worker is not running')]);
  if (i.update) pts.push(['system', t('An update is available')]);
  if (i.totp === false) pts.push(['security', t('Two-step sign-in is off')]);
  const b = $('#set-health');
  b.classList.toggle('warn', pts.length > 0); b.classList.toggle('ok', !pts.length && !!state.status);
  $('#sh-title').textContent = !state.status ? t('Checking…') : pts.length ? (pts.length === 1 ? t('1 point to review') : t('{n} points to review', { n: pts.length })) : t('Everything looks fine');
  $('#sh-list').innerHTML = pts.map(([sec, txt]) => `<a href="#settings/${sec}" data-sec="${sec}">${esc(txt)}</a>`).join(' · ');
  $('#sh-list').querySelectorAll('a').forEach(a => a.onclick = e => { e.preventDefault(); showSection(a.dataset.sec); });
  renderSetNav();
}
/** Connected accounts: Google, Spotify and the connectors that answer (the mailbox counts once set). */
function setAccounts() {
  const a = state.setAcc || {}, mb = setFields().some(f => f.key === 'TALIXIO_MAILBOX_USER' && (f.value || f.set));
  setInfo('accounts', (a.google ? 1 : 0) + (a.outlook ? 1 : 0) + (a.spotify ? 1 : 0) + (a.mcp || 0) + (mb ? 1 : 0));
}
/** Other assistants: pairing, what each peer may read, the digest preview, and what arrived. */
state.fed = null;
async function fedLoad(r) {
  try { state.fed = r || await api('api/federation'); } catch (err) { toast(err.message); return; }
  const f = state.fed, ago = ts => { if (!ts) return t('never'); const d = Math.max(0, Date.now() / 1000 - ts); return d < 90 ? t('just now') : d < 3600 ? t('{n} min ago', { n: Math.floor(d / 60) }) : d < 86400 ? t('{n} h ago', { n: Math.floor(d / 3600) }) : t('{n} d ago', { n: Math.floor(d / 86400) }); };
  const box = $('#fed-peers');
  box.innerHTML = f.peers.length ? '' : `<p class="muted small">${esc(t('No assistant is paired yet.'))}</p>`;
  for (const p of f.peers) {
    const d = document.createElement('div'); d.className = 'fed-peer'; d.dataset.peer = p.id;
    d.innerHTML = `<div class="fed-head"><strong class="no-i18n">${esc(p.name)}</strong> <span class="muted small no-i18n">${esc(p.url.replace(/^https?:\/\//, ''))}</span>
      <span class="muted small">${esc(t('last received {when}', { when: ago(p.lastIn) }))} · ${esc(t('last sent {when}', { when: ago(p.lastOut) }))}</span></div>
      <label class="check"><input type="checkbox" data-k="give" ${p.give.includes('digest') ? 'checked' : ''}> <span>${esc(t('They can read my daily digest'))}</span></label>
      <label class="check"><input type="checkbox" data-k="digest" ${p.accept.includes('digest') ? 'checked' : ''}> <span>${esc(t('I accept their digest'))}</span></label>
      <label class="check"><input type="checkbox" data-k="message" ${p.accept.includes('message') ? 'checked' : ''}> <span>${esc(t('I accept their messages'))}</span></label>
      <p class="muted small">${esc(p.theyGive.includes('digest') ? t('They share their daily digest with you.') : t('They do not share anything with you yet.'))}</p>
      <div class="row wrap"><input type="text" class="fed-say" maxlength="2000" placeholder="${esc(t('A short message…'))}"><button class="btn small" data-a="say" type="button">${esc(t('Send'))}</button>
        <button class="btn small" data-a="look" type="button">${esc(t('Look at their digest'))}</button><button class="btn small" data-a="ask" type="button">${esc(t('Ask a question…'))}</button><button class="btn small" data-a="revoke" type="button">${esc(t('Unpair'))}</button></div>
      <pre class="fed-preview no-i18n" hidden></pre><div class="fed-ask" hidden></div>`;
    const save = async () => {
      const give = [...d.querySelectorAll('[data-k=give]:checked')].map(() => 'digest'), accept = [...d.querySelectorAll('[data-k=digest]:checked,[data-k=message]:checked')].map(x => x.dataset.k);
      try { await post('api/federation/permissions', { peer: p.id, give, accept }); toast(t('Saved.')); } catch (err) { toast(err.message); }
    };
    d.querySelectorAll('input[type=checkbox]').forEach(c => c.onchange = save);
    d.onclick = async e => {
      const b = e.target.closest('button[data-a]'); if (!b) return;
      try {
        if (b.dataset.a === 'say') { const i = d.querySelector('.fed-say'); if (!i.value.trim()) return; const r = await post('api/federation/send', { peer: p.id, text: i.value }); i.value = ''; toast(r.delivered ? t('Sent.') : t('Queued: their assistant will fetch it.')); }
        if (b.dataset.a === 'look') { const r = await post('api/federation/view', { peer: p.id }); const pre = d.querySelector('.fed-preview'); pre.textContent = r.body || t('They share nothing with you right now.'); pre.hidden = false; }
        if (b.dataset.a === 'ask') {
          const box = d.querySelector('.fed-ask'); box.hidden = !box.hidden; if (box.hidden) return;
          const r = await post('api/federation/peer-queries', { peer: p.id });
          box.innerHTML = r.queries.length ? r.queries.map(q => `<div class="row wrap"><span class="no-i18n"><strong>${esc(q.name)}</strong> ${esc(q.descr)}</span>
            ${q.param ? `<input type="text" class="fed-val" maxlength="200" placeholder="${esc(t('Value'))}">` : ''}<button class="btn small" data-q="${q.id}" type="button">${esc(t('Ask'))}</button></div>`).join('')
            : `<p class="muted small">${esc(t('They offer no question to you yet.'))}</p>`;
          box.onclick = async ev => {
            const qb = ev.target.closest('button[data-q]'); if (!qb) return;
            try { const a = await post('api/federation/ask', { peer: p.id, query: +qb.dataset.q, param: qb.parentElement.querySelector('.fed-val')?.value || '' });
              toast(a.cached ? t('Their last answer is on its way (unchanged).') : t('Asked: the answer will arrive in “Received”.')); } catch (err) { toast(err.message); }
          };
          return;
        }
        if (b.dataset.a === 'revoke') {
          if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = t('Unpair?'); return; }
          fedLoad(await post('api/federation/revoke', { peer: p.id })); toast(t('Unpaired.'));
        }
      } catch (err) { toast(err.message); }
    };
    box.append(d);
  }
  $('#fed-preview').textContent = f.digest.body;
  $('#fed-auto').checked = !!f.auto;
  $('#fed-badge').textContent = f.inbox.filter(m => !m.read).length ? t('{n} unread', { n: f.inbox.filter(m => !m.read).length }) : '';
  const inb = $('#fed-inbox'); inb.innerHTML = f.inbox.length ? '' : `<p class="muted small">${esc(t('Nothing received yet.'))}</p>`;
  for (const m of f.inbox) {
    const e = document.createElement('div'); e.className = 'fed-msg' + (m.read ? '' : ' unread');
    e.innerHTML = `<div class="muted small"><strong class="no-i18n">${esc(m.from)}</strong> · ${esc(new Date(m.ts * 1000).toLocaleString([], { dateStyle: 'short', timeStyle: 'short' }))} · ${esc(m.kind === 'digest' ? t('digest') : t('message'))}</div><div class="fed-body no-i18n">${esc(m.body).replace(/\n/g, '<br>')}</div>`;
    inb.append(e);
  }
  fedQueries(f);
  fedOverview(f, ago);
  setInfo('assistants', f.peers.length);
}
/** One page: what I offer (who asks what) and what I follow (their questions, my names for them, the latest answers). */
function fedOverview(f, ago) {
  const off = $('#fed-offer'), fol = $('#fed-follow'); if (!off || !fol) return;
  off.innerHTML = f.offer.length ? '' : `<p class="muted small">${esc(t('No question offered yet.'))}</p>`;
  for (const q of f.offer) {
    const d = document.createElement('div'); d.className = 'fed-peer';
    d.innerHTML = `<div class="fed-head"><strong class="no-i18n">${esc(q.name)}</strong> <span class="muted small">${esc(t('{n} fresh answers today', { n: q.today }))}${q.maxDay ? ' / ' + q.maxDay : ''}${q.gapMin ? ' · ' + esc(t('every {n} min at most', { n: q.gapMin })) : ''}${q.enabled ? '' : ' · ' + esc(t('off'))}</span></div>
      ${q.askedBy.length ? q.askedBy.map(w => `<p class="small"><span class="no-i18n">${esc(w.name)}</span> <span class="muted">· ${esc(t('{n} times this week', { n: w.week }))} · ${esc(t('last asked {when}', { when: ago(w.last) }))}</span></p>`).join('') : `<p class="muted small">${esc(t('Nobody can ask it yet.'))}</p>`}`;
    off.append(d);
  }
  const by = {}; for (const x of f.subs) (by[x.peer] ||= []).push(x);
  fol.innerHTML = f.peers.length ? '' : `<p class="muted small">${esc(t('No assistant is paired yet.'))}</p>`;
  for (const p of f.peers) {
    const d = document.createElement('div'); d.className = 'fed-peer';
    const list = by[p.id] || [];
    d.innerHTML = `<div class="fed-head"><strong class="no-i18n">${esc(p.name)}</strong> <button class="btn small" data-a="refresh" type="button">${esc(t('Refresh their questions'))}</button></div>`
      + (list.length ? list.map(x => `<div class="fed-sub" data-id="${x.id}">
        <p><strong class="no-i18n">${esc(x.name)}</strong> <span class="muted small no-i18n">${esc(x.descr)}</span>${x.gone ? ` <span class="muted small">${esc(t('no longer offered'))}</span>` : ''}</p>
        ${x.gone ? '' : `<div class="row wrap">
          <input type="text" class="fed-alias" maxlength="60" value="${esc(x.alias)}" placeholder="${esc(t('My name for it (e.g. Jean’s status)'))}">
          ${x.param ? `<input type="text" class="fed-val" maxlength="200" value="${esc(x.value)}" placeholder="${esc(t('Value'))}">` : ''}
          <label class="check"><input type="checkbox" class="fed-daily"${x.daily ? ' checked' : ''}> <span>${esc(t('Ask every morning'))}</span></label>
          <button class="btn small" data-a="follow" type="button">${esc(x.followed ? t('Save') : t('Follow'))}</button>
          <button class="btn small" data-a="now" type="button">${esc(t('Ask now'))}</button>
          ${x.followed ? `<button class="btn small" data-a="unfollow" type="button">${esc(t('Stop following'))}</button>` : ''}</div>`}
        ${x.answer ? `<pre class="fed-preview no-i18n">${esc(x.answer)}</pre><p class="muted small">${esc(t('answer of {when}', { when: ago(x.answerAt) }))}</p>` : (x.lastAsk ? `<p class="muted small">${esc(t('Asked {when}, waiting for the answer.', { when: ago(x.lastAsk) }))}</p>` : '')}
      </div>`).join('') : `<p class="muted small">${esc(t('Press “Refresh their questions” to see what they offer you.'))}</p>`);
    d.onclick = async e => {
      const b = e.target.closest('button[data-a]'); if (!b) return;
      const row = b.closest('.fed-sub'), id = row && +row.dataset.id;
      const body = row ? { id, alias: row.querySelector('.fed-alias')?.value || '', daily: !!row.querySelector('.fed-daily')?.checked, value: row.querySelector('.fed-val')?.value || '' } : {};
      try {
        if (b.dataset.a === 'refresh') { fedLoad(await post('api/federation/subs', { peer: p.id })); return; }
        if (b.dataset.a === 'follow') { fedLoad(await post('api/federation/follow', body)); toast(t('Saved.')); return; }
        if (b.dataset.a === 'unfollow') { fedLoad(await post('api/federation/follow', { id, on: false })); return; }
        if (b.dataset.a === 'now') { await post('api/federation/follow', body); const a = await post('api/federation/ask-sub', { id, value: body.value }); fedLoad(a); toast(a.cached ? t('Their last answer is on its way (unchanged).') : t('Asked: the answer will arrive in “Received”.')); }
      } catch (err) { toast(err.message); }
    };
    fol.append(d);
  }
}
/** The questions I let paired assistants ask. */
function fedQueries(f) {
  const box = $('#fed-queries'); if (!box) return;
  box.innerHTML = f.queries.length ? '' : `<p class="muted small">${esc(t('No question offered yet.'))}</p>`;
  const when = ts => ts ? new Date(ts * 1000).toLocaleString([], { dateStyle: 'short', timeStyle: 'short' }) : t('never');
  for (const q of f.queries) {
    const names = f.peers.filter(p => q.peers.includes(p.id)).map(p => p.name).join(', ') || t('nobody');
    const d = document.createElement('div'); d.className = 'fed-peer';
    d.innerHTML = `<div class="fed-head"><strong class="no-i18n">${esc(q.name)}</strong> <span class="muted small no-i18n">${esc(names)}</span></div>
      <p class="muted small no-i18n">${esc(q.prompt)}</p>
      <p class="muted small">${esc(t('{n} fresh answers today', { n: q.today }))}${q.maxDay ? ' / ' + q.maxDay : ''} · ${esc(t('last answer {when}', { when: when(q.lastAt) }))}${q.gapMin ? ' · ' + esc(t('every {n} min at most', { n: q.gapMin })) : ''}</p>
      <div class="row wrap"><button class="btn small" data-a="edit" type="button">${esc(t('Edit'))}</button><button class="btn small" data-a="del" type="button">${esc(t('Delete'))}</button></div>`;
    d.onclick = async e => {
      const b = e.target.closest('button[data-a]'); if (!b) return;
      if (b.dataset.a === 'edit') fedQueryForm(f, q);
      if (b.dataset.a === 'del') { if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = t('Delete?'); return; } try { fedLoad(await post('api/federation/query/delete', { id: q.id })); } catch (err) { toast(err.message); } }
    };
    box.append(d);
  }
}
function fedQueryForm(f, q) {
  q = q || { id: 0, name: '', descr: '', prompt: '', space: 0, peers: [], param: false, maxDay: 3, gapMin: 0 };
  $('#fed-q-form').hidden = false; $('#fed-q-form').dataset.id = q.id;
  $('#fed-q-name').value = q.name; $('#fed-q-descr').value = q.descr; $('#fed-q-prompt').value = q.prompt;
  $('#fed-q-param').checked = q.param; $('#fed-q-max').value = q.maxDay; $('#fed-q-gap').value = q.gapMin;
  $('#fed-q-space').innerHTML = (state.spaces || []).filter(s => !s.privacy || s.privacy === 'internal').map(s => `<option class="no-i18n" value="${s.id}"${s.id === q.space ? ' selected' : ''}>${esc(s.name)}</option>`).join('');
  $('#fed-q-peers').innerHTML = f.peers.length ? f.peers.map(p => `<label class="check"><input type="checkbox" value="${p.id}"${q.peers.includes(p.id) ? ' checked' : ''}> <span class="no-i18n">${esc(p.name)}</span></label>`).join('') : `<p class="muted small">${esc(t('No assistant is paired yet.'))}</p>`;
}
(function fedWire() {
  const on = (id, fn) => { const el = document.getElementById(id); if (el) el.onclick = fn; };
  on('fed-invite', () => { $('#fed-invite-box').hidden = !$('#fed-invite-box').hidden; $('#fed-have-box').hidden = true; });
  on('fed-have', () => { $('#fed-have-box').hidden = !$('#fed-have-box').hidden; $('#fed-invite-box').hidden = true; });
  on('fed-invite-make', async () => {
    try {
      const r = await post('api/federation/invite', { give: $('#fed-invite-digest').checked ? ['digest'] : [] });
      const c = $('#fed-invite-code'); c.value = r.invite; c.hidden = false; $('#fed-invite-note').hidden = false; c.select();
      try { await navigator.clipboard.writeText(r.invite); toast(t('Invitation copied.')); } catch {}
    } catch (err) { toast(err.message); }
  });
  on('fed-have-go', async () => {
    try { const r = await post('api/federation/accept', { invite: $('#fed-have-code').value, give: $('#fed-have-digest').checked ? ['digest'] : [] }); $('#fed-have-code').value = ''; $('#fed-have-box').hidden = true; toast(t('Paired with {name}.', { name: r.name || '' })); fedLoad(r); }
    catch (err) { toast(err.message); }
  });
  on('fed-publish', async () => {
    try { const r = await post('api/federation/publish', { note: $('#fed-note').value }); $('#fed-publish-state').textContent = r.sent.length || r.queued.length ? t('Sent to {n}, waiting for {m}.', { n: r.sent.length, m: r.queued.length }) : t('Not shared with anyone yet: tick “They can read my daily digest” on a paired assistant.'); fedLoad(r); }
    catch (err) { toast(err.message); }
  });
  on('fed-q-new', () => fedQueryForm(state.fed || { peers: [], queries: [] }, null));
  on('fed-q-save', async () => {
    try {
      fedLoad(await post('api/federation/query', { id: +$('#fed-q-form').dataset.id || 0, name: $('#fed-q-name').value, descr: $('#fed-q-descr').value, prompt: $('#fed-q-prompt').value,
        space: +$('#fed-q-space').value || 0, param: $('#fed-q-param').checked, maxDay: +$('#fed-q-max').value || 0, gapMin: +$('#fed-q-gap').value || 0,
        peers: [...document.querySelectorAll('#fed-q-peers input:checked')].map(i => +i.value) }));
      $('#fed-q-form').hidden = true; toast(t('Saved.'));
    } catch (err) { toast(err.message); }
  });
  on('fed-pull', async () => { try { const r = await post('api/federation/pull-now', {}); toast(t('{n} new', { n: r.arrived })); fedLoad(r); } catch (err) { toast(err.message); } });
  on('fed-read', async () => { try { fedLoad(await post('api/federation/read', {})); } catch (err) { toast(err.message); } });
  const au = document.getElementById('fed-auto'); if (au) au.onchange = async () => { try { await post('api/federation/auto', { on: au.checked }); toast(t('Saved.')); } catch (err) { toast(err.message); } };
})();
function setInfo(k, v) { if (state.setInfo[k] === v) return; state.setInfo[k] = v; if (!$('#view-settings').hidden) setHealth(); }
function applyShowIf() {
  for (const [key, [dep, vals]] of Object.entries(SHOW_IF)) {
    const fe = document.querySelector(`#view-settings .field[data-key="${key}"]`), d = setFields().find(f => f.key === dep);
    if (!fe || !d || !document.getElementById('set-' + dep)) continue;
    const f = setFields().find(x => x.key === key);
    fe.classList.toggle('cond-off', !vals.includes(fieldValue(d)) && !f.set && !f.value && !fe.classList.contains('changed'));
  }
  euFields();
}
/** With a European provider, keys for providers outside Europe are kept but out of sight (they are not used). */
const FOREIGN = ['ANTHROPIC_API_KEY', 'CLAUDE_CODE_OAUTH_TOKEN', 'OPENAI_API_KEY', 'OPENAI_BASE_URL', 'ANTHROPIC_ADMIN_KEY', 'ANTHROPIC_WORKSPACE_ID', 'OPENAI_ADMIN_KEY', 'OPENAI_PROJECT_ID'];
function euFields() {
  const prov = setFields().find(f => f.key === 'TALIXIO_PROVIDER'), pe = document.querySelector('#view-settings .field[data-key="TALIXIO_PROVIDER"]');
  if (!prov || !pe || !document.getElementById('set-TALIXIO_PROVIDER')) return;
  const eu = fieldValue(prov) === 'sovereign', show = !eu || state.showForeign;
  // Gemini also serves transcription and search: hidden only when nothing can use it
  const gemini = eu && (state.eu?.only || !(state.eu?.outside || []).length);
  let hidden = 0;
  for (const key of [...FOREIGN, 'GEMINI_API_KEY', 'TALIXIO_GEMINI_PAID']) {
    const fe = document.querySelector(`#view-settings .field[data-key="${key}"]`); if (!fe) continue;
    const off = !show && (FOREIGN.includes(key) || gemini) && !fe.classList.contains('changed');
    fe.classList.toggle('eu-off', off); if (off) hidden++;
  }
  const cl = $('#cl-row'); if (cl) { cl.hidden = eu && !state.showForeign; if (cl.hidden) hidden++; }
  const help = pe.querySelector('.help');
  if (help) { help.dataset.orig ??= help.textContent; help.textContent = eu ? t('Set from the "Europe only" card above: everything goes to a European provider.') : help.dataset.orig; }
  let note = $('#eu-foreign');
  if (!note) { note = document.createElement('p'); note.id = 'eu-foreign'; note.className = 'small muted eu-foreign'; pe.after(note); }
  note.hidden = !eu || (!hidden && !state.showForeign);
  note.innerHTML = state.showForeign
    ? `${esc(t('Keys for providers outside Europe, not used while the European provider is on.'))} <button type="button" class="link">${esc(t('Hide them'))}</button>`
    : `${esc(t('Keys for providers outside Europe are kept but not used.'))} <button type="button" class="link">${esc(t('Show them'))}</button>`;
  note.querySelector('button').onclick = () => { state.showForeign = !state.showForeign; euFields(); };
}
/** Counts what differs from what is saved and shows the Save bar. */
function setDirty() {
  let n = 0;
  for (const f of setFields()) {
    const fe = document.querySelector(`#view-settings .field[data-key="${f.key}"]`); if (!fe) continue;
    const ch = fieldValue(f) !== initialValue(f); fe.classList.toggle('changed', ch); if (ch) n++;
  }
  applyShowIf();
  $('#set-save').hidden = !n;
  $('#set-save-n').textContent = n === 1 ? t('1 unsaved change') : t('{n} unsaved changes', { n });
  return n;
}
function fieldHtml(f) {
  return `<div class="field ${f.type === 'bool' ? 'bool' : ''}" data-key="${f.key}">
    ${f.type === 'bool' ? fieldInput(f) : ''}
    <div class="fbody">
      <div class="top"><label for="set-${f.key}">${esc(f.label)}</label>
        ${f.locked && f.key !== 'TALIXIO_NAME' ? `<span class="src">${esc(t('Set by your administrator'))}</span>` : f.source === 'app' ? `<span class="src">set in the app · <button type="button" data-reset="${f.key}">reset</button></span>` : f.source === 'file' ? '<span class="src">from the config file</span>' : ''}</div>
      ${f.type !== 'bool' ? fieldInput(f) : ''}
      ${f.help ? `<p class="help">${esc(f.help)}</p>` : ''}<p class="err" hidden></p>
    </div></div>`;
}
function renderGroups(groups) {
  state.setGroups = groups;
  const pool = $('#set-pool');
  for (const id of ['google-card', 'microsoft-card', 'spotify-card']) pool.append($('#' + id));
  const openAdv = new Set([...document.querySelectorAll('#view-settings .set-groups details.adv[open]')].map(d => d.dataset.id));
  document.querySelectorAll('#view-settings .set-groups').forEach(b => { b.innerHTML = ''; });
  for (const g of groups) {
    const box = document.querySelector(`#view-settings .set-groups[data-groups="${g.section}"]`); if (!box) continue;
    const main = g.fields.filter(f => !f.advanced), adv = g.fields.filter(f => f.advanced);
    const el = document.createElement('div'); el.className = 'card set-card group-card'; el.dataset.id = g.id;
    el.innerHTML = `<h4>${esc(g.title)}</h4>${g.intro ? `<p class="muted small">${esc(g.intro)}</p>` : ''}
      <div class="fields">${main.map(fieldHtml).join('')}</div>
      ${adv.length ? `<details class="adv" data-id="${g.id}" ${openAdv.has(g.id) ? 'open' : ''}><summary>${esc(t('Advanced settings ({n})', { n: adv.length }))}</summary><div class="fields">${adv.map(fieldHtml).join('')}</div></details>` : ''}`;
    el.querySelectorAll('[data-reset]').forEach(b => b.onclick = () => saveSettings([b.dataset.reset]));
    if (g.id === 'brain' && state.status?.claude_code) { // the simplest way: the Claude plan, signed in from here
      const r = document.createElement('div'); r.className = 'row wrap'; r.id = 'cl-row';
      r.innerHTML = `<button class="btn" type="button">${esc(t('Sign in with Claude'))}</button><span class="muted small">${esc(t('Uses your Claude Pro or Max plan; no API key needed.'))}</span>`;
      r.querySelector('button').onclick = claudeSignIn;
      el.querySelector('.fields').prepend(r);
    }
    if (g.id === 'search') { const m = document.createElement('div'); m.className = 'meaning'; m.id = 'meaning'; el.querySelector('.fields').prepend(m); loadMeaning(m).catch(e => { m.textContent = e.message; }); }
    if (g.id === 'calendar') el.querySelector('.fields').before($('#google-card'), $('#microsoft-card'));
    if (g.id === 'spotify') el.querySelector('.fields').before($('#spotify-card'));
    for (const [gid, key] of [['email', 'TALIXIO_SMTP_AUTH'], ['mailbox', 'TALIXIO_MAILBOX_AUTH']]) {
      const f = g.id === gid && el.querySelector(`.field[data-key="${key}"]`);
      if (f) { f.after(msMailRow(gid)); f.querySelector('select')?.addEventListener('change', e => { if (e.target.value === 'microsoft') msServers(gid); showMsMail(); }); }
    }
    box.append(el);
    el.querySelectorAll('.sites').forEach(initSites);
  }
  const page = $('#view-settings');
  page.oninput = page.onchange = e => { if (e.target.closest('.set-groups')) setDirty(); };
  setDirty(); setAccounts(); showMsMail(); sectionTabs(state.setSection);
  if ($('#set-search').value) setSearch();
  if (state.mb?.cat) mbApplyTab(); // keep the Models/Providers/Budget tabs showing the right cards after a re-render
}
/** Each settings section: one tab per card, one card at a time (all of them while searching). */
function sectionTabs(id, pick) {
  if (id === 'model') return; // the model section has its own Models/Providers/Budget tabs (mb-tabs)
  const sec = $(`#view-settings .set-sec[data-sec="${id}"]`); if (!sec) return;
  const cards = [...sec.querySelectorAll(':scope > .set-card, .set-groups > .set-card')];
  const key = (c, i) => c.dataset.id || c.id || 'card' + i;
  let bar = sec.querySelector('.set-tabs');
  if (!bar) { bar = document.createElement('div'); bar.className = 'tabs set-tabs'; bar.setAttribute('role', 'tablist'); sec.querySelector('header').after(bar); }
  const shown = cards.filter(c => !c.hidden);
  bar.hidden = shown.length < 2;
  if (pick) try { localStorage.setItem('setTab:' + id, pick); } catch {}
  let cur = pick; if (!cur) try { cur = localStorage.getItem('setTab:' + id); } catch {}
  if (!shown.some(c => key(c, cards.indexOf(c)) === cur)) cur = shown[0] && key(shown[0], cards.indexOf(shown[0]));
  bar.innerHTML = '';
  cards.forEach((c, i) => {
    c.classList.toggle('tab-off', !bar.hidden && key(c, i) !== cur);
    if (c.hidden) return;
    const h = c.querySelector('h4')?.cloneNode(true); h?.querySelectorAll('span, button').forEach(x => x.remove());
    const b = document.createElement('button'); b.type = 'button'; b.className = 'tab'; b.setAttribute('role', 'tab');
    b.setAttribute('aria-selected', String(key(c, i) === cur)); b.textContent = (h?.textContent || '').trim() || t('More');
    b.onclick = () => sectionTabs(id, key(c, i)); bar.append(b);
  });
}
/** "Connect with Microsoft" under a mail group's Sign-in choice: Outlook / Microsoft 365 mail needs OAuth (XOAUTH2), not a password. */
function msMailRow(purpose) {
  const r = document.createElement('div'); r.className = 'row wrap ms-mail'; r.dataset.purpose = purpose; r.hidden = true;
  r.innerHTML = `<button class="btn btn-primary" type="button" data-act="connect">Connect with Microsoft</button>
    <button class="btn btn-quiet danger" type="button" data-act="disconnect" hidden>Disconnect</button><span class="muted small"></span><div class="ms-error small"></div>`;
  r.querySelector('[data-act=connect]').onclick = async () => { try { location.href = (await post('api/microsoft/connect', { purpose })).url; } catch (e) { toast(e.message); } };
  r.querySelector('[data-act=disconnect]').onclick = async () => { try { showMicrosoft(await post('api/microsoft/disconnect', { purpose })); toast('Microsoft account disconnected.'); } catch (e) { toast(e.message); } };
  return r;
}
// A Microsoft token only works with (and is only sent to) Microsoft's servers: choosing Microsoft fills them in.
function msServers(purpose) {
  const set = (k, v, ifSet) => { const el = document.getElementById('set-' + k); if (el && (!ifSet || el.value.trim())) el.value = v; };
  if (purpose === 'email') {
    set('TALIXIO_SMTP_HOST', 'smtp.office365.com'); set('TALIXIO_SMTP_PORT', '587'); set('TALIXIO_SMTP_SECURITY', 'starttls');
    set('TALIXIO_IMAP_HOST', 'outlook.office365.com', true); set('TALIXIO_IMAP_PORT', '993');
  } else {
    set('TALIXIO_MAILBOX_IMAP_HOST', 'outlook.office365.com'); set('TALIXIO_MAILBOX_IMAP_PORT', '993');
    set('TALIXIO_MAILBOX_SMTP_HOST', 'smtp.office365.com'); set('TALIXIO_MAILBOX_SMTP_PORT', '587');
  }
  setDirty(); toast('Servers set to Microsoft 365\'s. Save to apply.');
}
function showMsMail() {
  const g = state.microsoft;
  document.querySelectorAll('.ms-mail').forEach(r => {
    const sel = r.previousElementSibling?.querySelector('select'), m = g?.mail?.[r.dataset.purpose] || {};
    r.hidden = sel?.value !== 'microsoft';
    const c = r.querySelector('[data-act=connect]'), note = r.querySelector('span');
    c.hidden = !!m.connected; r.querySelector('[data-act=disconnect]').hidden = !m.connected;
    c.disabled = g ? !g.configured : false;
    note.innerHTML = m.connected ? `Connected as <span class="no-i18n">${esc(m.email || '?')}</span>. Leave the password empty.`
      : g && !g.configured ? 'First set up the Microsoft app under Calendar → Outlook / Microsoft 365 (steps 1 to 5).' : 'Save, then connect the mailbox\'s Microsoft account.';
    r.querySelector('.ms-error').innerHTML = !m.connected && m.error ? lastError(m.error, 'Last sign-in failed') : '';
  });
}
async function saveSettings(reset = []) {
  const changes = {};
  if (!reset.length) for (const f of setFields()) { if (!document.getElementById('set-' + f.key)) continue; const v = fieldValue(f); if (v !== initialValue(f)) changes[f.key] = v; }
  if (!reset.length && !Object.keys(changes).length) return;
  document.querySelectorAll('#view-settings .set-groups .err').forEach(e => { e.hidden = true; });
  const btn = $('#set-save-btn'); btn.disabled = true;
  try {
    const res = await fetch('api/settings', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Talixio': '1' }, body: JSON.stringify({ changes, reset }) });
    const d = await res.json();
    if (!res.ok) {
      let first = null;
      for (const [k, msg] of Object.entries(d.errors || {})) {
        const fe = document.querySelector(`#view-settings .field[data-key="${k}"]`); if (!fe) continue;
        const e = fe.querySelector('.err'); e.textContent = msg; e.hidden = false; first ||= fe;
      }
      if (first) { showSection(first.closest('.set-sec').dataset.sec, false); const a = first.closest('details.adv'); if (a) a.open = true; first.scrollIntoView({ block: 'center' }); }
      toast(d.error || t('Not saved.')); return;
    }
    renderGroups(d.groups); toast(reset.length ? 'Back to the config file value' : 'Saved. The background worker restarts to apply it.');
    refreshStatus().then(setHealth);
  } catch (e) { toast(e.message); }
  finally { btn.disabled = false; }
}
$('#set-save-btn').onclick = () => saveSettings();
$('#set-cancel').onclick = () => renderGroups(state.setGroups);
/** Finds a setting anywhere on the page: every section shows, only what matches stays. */
function setSearch() {
  const q = fold($('#set-search').value.trim()), page = $('#view-settings');
  page.classList.toggle('searching', !!q);
  if (!q) {
    page.querySelectorAll('.set-sec').forEach(s => { s.hidden = s.dataset.sec !== state.setSection; });
    page.querySelectorAll('.set-sec .set-card, .set-sec .field').forEach(e => e.classList.remove('nomatch'));
    page.querySelectorAll('details.adv[data-found]').forEach(d => { d.open = false; delete d.dataset.found; });
    $('#set-empty').hidden = true; return;
  }
  let any = false;
  page.querySelectorAll('.set-sec').forEach(sec => {
    let secHit = fold(sec.querySelector('header').textContent).includes(q);
    sec.querySelectorAll(':scope > .set-card, :scope > form.set-card, .set-groups > .set-card').forEach(card => {
      const fields = [...card.querySelectorAll('.field[data-key]')];
      const head = fold((card.querySelector('h4')?.textContent || '') + ' ' + (card.querySelector(':scope > p')?.textContent || ''));
      let hit = head.includes(q), fHit = false;
      if (fields.length) for (const fe of fields) {
        const m = fold(fe.textContent + ' ' + fe.dataset.key).includes(q);
        fe.classList.toggle('nomatch', !m && !hit); fHit ||= m;
        const a = fe.closest('details.adv'); if (m && a && !a.open) { a.open = true; a.dataset.found = '1'; }
      } else hit ||= fold(card.textContent).includes(q);
      card.classList.toggle('nomatch', !(hit || fHit)); secHit ||= hit || fHit;
    });
    sec.hidden = !secHit; any ||= secHit;
  });
  $('#set-empty').hidden = any;
}
$('#set-search').oninput = setSearch;
$('#set-search').onkeydown = e => { if (e.key === 'Escape') { e.target.value = ''; setSearch(); } };
/** Settings → Security: INSEE's first names, an optional download the owner starts (pseudonymisation phase 2). */
async function loadPiiDict() {
  const box = $('#pii-dict-state'); if (!box) return;
  let d; try { d = (await api('api/pii/dict')).firstnames; } catch (e) { box.textContent = e.message; return; }
  const i = d.installed;
  box.innerHTML = i ? `${esc(t('{n} first names, downloaded on {date}', { n: i.count.toLocaleString(LOCALE), date: new Date(i.at * 1000).toLocaleDateString(LOCALE) }))}
      <br><span class="muted">${esc(t('File: {size}, SHA-256:', { size: fmtSize(i.bytes) }))} <code class="no-i18n">${esc(i.sha256)}</code></span>`
    : `<span class="muted">${esc(t('Not downloaded. Source: {name}, {licence}.', { name: d.source.name, licence: d.source.licence }))}</span>`;
  $('#pii-dict-get').textContent = t(i ? 'Download again' : 'Download the first names');
  $('#pii-dict-remove').hidden = !i;
  $('#pii-dict-get').onclick = async e => {
    e.target.disabled = true; box.textContent = t('Downloading…');
    try { await post('api/pii/dict/firstnames', { action: 'download' }); toast('First names downloaded: the documents are read again in the background.'); }
    catch (err) { toast(err.message); }
    e.target.disabled = false; loadPiiDict();
  };
  $('#pii-dict-remove').onclick = async () => {
    try { await post('api/pii/dict/firstnames', { action: 'remove' }); toast('Removed.'); } catch (err) { toast(err.message); }
    loadPiiDict();
  };
}
async function loadSettings() {
  showSection(setSection(), false);
  setHealth();
  loadChannels().catch(e => toast(e.message));
  loadUpdate().catch(() => {});
  loadSecurity();
  loadDevices(); loadPasskeys();
  loadDav();
  loadEu(); loadAccCard(); loadPiiDict();
  loadModelCockpit().catch(e => { const b = $('#mb-models'); if (b) b.innerHTML = `<p class="bad small">${esc(e.message)}</p>`; });
  renderAppearance();
  loadConnectors();
  loadGoogle(); loadMicrosoft();
  loadSpotify(); loadLegifrance();
  loadTransfer().catch(() => {});
  refreshStatus().then(setHealth);
  if (!state.setGroups || $('#set-save').hidden) renderGroups((await api('api/settings')).groups);
}
// ---- Model & budget cockpit: the Models/Providers/Budget tabs, the catalogue table and per-usage routing ----
/** A model tier as the person reads it ("deep" → "Approfondi"): audit U15 */
const tierLabel = x => t({ fast: 'Fast', standard: 'Standard', deep: 'Deep' }[x] || x || '');
const MB_USAGES = [
  { id: 'fast', label: 'Fast', hint: 'short replies, sorting, routine' },
  { id: 'standard', label: 'Standard', hint: 'conversation, everyday tasks' },
  { id: 'deep', label: 'Deep', hint: 'analysis, long writing' },
  { id: 'voice', label: 'Voice', hint: 'transcription of recordings and dictation' },
  { id: 'vision', label: 'Images', hint: 'reading photos and scanned PDFs' },
  { id: 'embedding', label: 'Embeddings', hint: 'search by meaning' },
  { id: 'forecast', label: 'Forecast', hint: 'next values of a series of figures' },
  { id: 'decision', label: 'Decisions', hint: 'choices and scores with probabilities' },
];
/** Forecast and Decisions are not routed through accounts: an address (and key) in the settings, set from the strip of their card. */
const MB_SET_USAGES = { forecast: 'TALIXIO_FORECAST_URL', decision: 'TALIXIO_DECISION_URL' };
const MB_TIMESFM_URL = 'http://talixio-caddy:8765';
/** The decision model a row stands for (sent as `model`; empty = the server's own default). */
const mbDecisionModel = m => m.id === 'kev-latest' || m.id === 'jev-latest' ? m.id : '';
const mbSetOn = u => !!mbSetVal(MB_SET_USAGES[u]);
/** Which usages a model type can serve (image generation is in the catalogue to compare, not routed to a usage). */
const MB_TYPE_USAGE = { LLM: ['fast', 'standard', 'deep'], Vision: ['fast', 'standard', 'deep', 'vision'], Voice: ['voice'], Image: [], Embedding: ['embedding'], Forecast: ['forecast'], Decision: ['decision'] };
/** The providers whose chat models also read images, so they can serve the « Images » usage. */
const MB_SEES = ['anthropic', 'openai', 'google'];
/** The usages a catalogue row can be assigned to. A Voice or Embedding row the server marks unreachable (no `via`) cannot. */
function mbUsable(m) {
  if (['Voice', 'Embedding', 'Forecast', 'Decision'].includes(m.type) && !m.via) return [];
  const u = [...(MB_TYPE_USAGE[m.type] || [])];
  if (m.type === 'LLM' && MB_SEES.includes(m.prov)) u.push('vision');
  return u;
}
/** The letter on a row's assign button: F/S/A/V in English, R/S/A/V in French; Images and Embeddings are I and E. */
const mbLetter = u => u.id === 'vision' ? 'I' : u.id === 'embedding' ? 'E' : u.id === 'forecast' ? 'T' : u.id === 'decision' ? 'Δ' : t(u.label)[0];
/** Whether a row is the model a usage currently runs on (same model id on the same credentials), or — for search by
 *  meaning not yet routed — the model set in Settings. */
function mbRowOn(u, m) {
  if (u === 'forecast') return m.type === 'Forecast' && mbSetOn(u) && mbSetVal('TALIXIO_FORECAST_MODEL') === mbId(m);
  if (u === 'decision') {
    if (m.type !== 'Decision' || !mbSetOn(u)) return false;
    return mbSetVal('TALIXIO_DECISION_MODEL') === mbDecisionModel(m);
  }
  const e = mbEff(u);
  if (e.routed) {
    if (e.model !== mbId(m)) return false;
    const srcs = m.src ? [m.src] : (mbProvMap()[m.prov]?.sources || []);
    return srcs.some(x => x.account === e.account);
  }
  const em = state.mb.emb;
  if (u === 'embedding' && em && em.backend !== 'off' && (em.model || '').toLowerCase() === mbId(m).toLowerCase()) {
    const via = em.backend === 'ollama' ? 'local' : em.backend;
    return m.via === via && (via !== 'sovereign' || m.prov === em.service);
  }
  return false;
}
const mbConnected = (m, p) => !!(p.connected || m.src);
/** A row's credential source: the built-in one for whisper.cpp / Ollama on this server, else the provider's first. */
const mbSource = (m, p) => m.src || p?.sources?.[0];
state.mb = { tab: 'models', scope: 'global', cat: null, routing: null, emb: null, setv: {}, lock: false, avail: true, sort: { key: 'rank', dir: -1 }, q: '', ftype: '', fprov: '', ftl: 0, sel: '' };
const mbTlRank = tl => tl === 'L' ? 6 : +tl;                       // local counts as top trust for the Europe floor
const mbTlClass = tl => tl === 'L' ? 'tlL' : 'tl' + tl;
const mbTlText = tl => tl === 'L' ? t('loc') : String(tl);
const mbCompliant = p => mbTlRank(p.tl) >= 5;                      // sovereign (GDPR) or local
const mbMoney = v => v == null ? '—' : v === 0 ? t('free') : usdf(v);
const mbId = m => m.id || m.name;
function mbUnit(m) {
  if (m.unit == null) return null;
  if (m.unit === 0) return t('free');
  return (m.cur || '$') + (+m.unit).toFixed(m.unit < 0.1 ? 3 : 2) + '/' + (m.unitKind === 'img' ? t('img') : m.unitKind === 'Mtok' ? 'Mtok' : t('min'));
}
/** A rough "per message" cost (≈20k tokens in + 1k out), the same yardstick the budget uses. */
function mbMsg(m) {
  const u = mbUnit(m); if (u !== null) return u;
  if (m.pin == null) return '—';
  if (m.pin === 0) return t('free');
  return '$' + (m.pin * 0.020 + m.pout * 0.001).toFixed(4);
}

async function loadModelCockpit() {
  const [cat, routing, emb, sets] = await Promise.all([api('api/catalogue'), mbFetchRouting(), api('api/meaning').catch(() => null), api('api/settings').catch(() => null)]);
  state.mb.cat = cat; state.mb.routing = routing; state.mb.emb = emb;
  state.mb.setv = {}; for (const g of (sets?.groups || [])) for (const f of g.fields) state.mb.setv[f.key] = f;
  $('#mb-prov-c').textContent = cat.providers.length;
  wireMbTabs();
  mbApplyTab();
  mbRender();
}
function mbFetchRouting() {
  const s = state.mb.scope;
  return api('api/routing' + (s !== 'global' ? '?space=' + encodeURIComponent(s) : ''));
}
function wireMbTabs() {
  if (wireMbTabs.done) return; wireMbTabs.done = true;
  $('#mb-tabs').querySelectorAll('.mb-tab').forEach(b => b.onclick = () => { state.mb.tab = b.dataset.mtab; mbApplyTab(); });
}
/** The tabs show one face of the page: the catalogue, the provider cards, or the budget settings. */
function mbApplyTab() {
  const tab = state.mb.tab;
  $('#mb-tabs')?.querySelectorAll('.mb-tab').forEach(b => { b.classList.toggle('on', b.dataset.mtab === tab); b.setAttribute('aria-selected', String(b.dataset.mtab === tab)); });
  const show = (sel, on) => document.querySelectorAll(sel).forEach(e => { e.hidden = !on; });
  show('#mb-models', tab === 'models');
  show('#mb-phelp', tab === 'providers');
  show('#mb-pgrid', tab === 'providers');
  // The Europe form, the AI-accounts list and the brain card no longer live on this tab: each provider connects
  // on its own card now. The account form stays, revealed only as the advanced editor for a custom provider.
  show('#eu-card', false);
  show('#acc-manage', false);
  if (tab !== 'providers') accClose();
  show('#acc-card', tab === 'providers' && !$('#acc-form').hidden);
  document.querySelectorAll('#view-settings .set-groups[data-groups="model"] .group-card').forEach(c => {
    c.hidden = !(tab === 'budget' && c.dataset.id === 'budget');
  });
  if (tab === 'providers') mbRenderProviders();
  if (tab === 'budget') mbBudgetSnapshot();
}
/** A short budget glance above the budget fields, from the live status. */
function mbBudgetSnapshot() {
  const card = document.querySelector('#view-settings .set-groups[data-groups="model"] .group-card[data-id="budget"]');
  if (!card) return;
  const b = state.status?.budget;
  let snap = card.querySelector('.mb-bsnap');
  if (!b) { snap?.remove(); return; }
  if (!snap) { snap = document.createElement('div'); snap.className = 'mb-bsnap'; card.querySelector('h4')?.after(snap); }
  const pct = b.monthly ? Math.min(100, Math.round(100 * (b.month || 0) / b.monthly)) : 0;
  snap.innerHTML = `<div class="bbar"><i style="width:${pct}%"></i></div>
    <div class="krow">
      <span class="k">${esc(t('Spent this month'))}<b class="no-i18n">${esc(usdf(b.month || 0))}</b></span>
      ${b.monthly ? `<span class="k">${esc(t('Cap'))}<b class="no-i18n">${esc(usdf(b.monthly))}</b></span>` : ''}
      ${b.day != null ? `<span class="k">${esc(t('Today'))}<b class="no-i18n">${esc(usdf(b.day))}</b></span>` : ''}
    </div>`;
}
// How a catalogue provider maps to an AI-account: the account kind that reaches it, and where to get a key.
// Sovereign providers (kind `sovereign`, their own service id) get their key page from the Europe catalogue.
const MB_KEYS = { anthropic: 'https://console.anthropic.com/settings/keys', openai: 'https://platform.openai.com/api-keys', google: 'https://aistudio.google.com/apikey' };
const MB_KIND = { anthropic: 'anthropic', openai: 'openai', google: 'gemini' };
/** The connect recipe for a provider card, or null when it has no one-key path (local, or an exotic provider
 *  that routes through the generic « custom provider » form). */
function mbConnectSpec(p) {
  const euIds = new Set((state.eu?.services || []).map(s => s.id));
  if (euIds.has(p.id)) { const s = (state.eu?.services || []).find(x => x.id === p.id); return { kind: 'sovereign', service: p.id, keys: s?.keys || '' }; }
  if (MB_KIND[p.id]) return { kind: MB_KIND[p.id], service: '', keys: MB_KEYS[p.id] || '' };
  return null; // local / deepseek / huggingface / elevenlabs → the advanced custom form
}
/** The existing AI account that already reaches this provider, if any (so Connect becomes Manage). */
function mbAccountFor(id) {
  return (state.aiAccounts || []).find(a => mbAccProv(a) === id) || null;
}
/** The catalogue provider an AI account reaches. */
function mbAccProv(a) {
  if (a.kind === 'sovereign') return a.service;
  if (a.kind === 'anthropic' || a.kind === 'claude-code') return 'anthropic';
  if (a.kind === 'openai') return 'openai';
  if (a.kind === 'gemini') return 'google';
  return '';
}
/** The Fournisseurs tab's provider-card grid (the mockup's centrepiece): one card per catalogue provider —
 *  flag, status light, trust/kind/model-count chips — and connect right here with just the key. */
function mbRenderProviders() {
  const grid = $('#mb-pgrid'); if (!grid || !state.mb?.cat) return;
  const models = state.mb.cat.models;
  const cards = state.mb.cat.providers.map(p => {
    const n = models.filter(m => m.prov === p.id).length;
    const spec = mbConnectSpec(p);
    let foot;
    if (p.connected) {
      const acc = mbAccountFor(p.id);
      foot = `<span class="pok">✓ ${esc(t('Connected'))}</span>` + (acc ? `<button type="button" class="btn sm btn-quiet" data-pmanage="${esc(p.id)}">${esc(t('Manage'))}</button>` : '');
    } else if (p.id === 'typesafe') { // reached by an address, not an account: the Decisions card holds it
      foot = `<button type="button" class="btn sm btn-primary" data-pdecision="1">${esc(t('Set the address'))}</button>`;
    } else if (p.id === 'nixtla') {
      foot = `<span class="muted small">${esc(t('Not available yet'))}</span>`;
    } else if (spec) {
      const label = p.auth === 'oauth' ? t('Sign in') : t('Connect');
      foot = `<button type="button" class="btn sm btn-primary" data-popen="${esc(p.id)}">${esc(label)}</button>`;
    } else {
      foot = `<button type="button" class="btn sm" data-pcustom="${esc(p.id)}">${esc(t('Connect'))}</button>`;
    }
    const form = spec ? `<form class="pconnect" data-pform="${esc(p.id)}" hidden>
        <input type="password" class="pkey" autocomplete="off" spellcheck="false" placeholder="${esc(t('API key'))}">
        <div class="row wrap"><button type="submit" class="btn sm btn-primary">${esc(t('Connect'))}</button>${spec.keys ? `<a class="btn sm btn-quiet" target="_blank" rel="noopener" href="${esc(spec.keys)}">${esc(t('Sign up'))}</a>` : ''}<span class="spacer"></span><button type="button" class="btn sm btn-quiet pcancel">${esc(t('Cancel'))}</button></div>
        <p class="pcstate muted small"></p>
      </form>` : '';
    return `<div class="mb-pcard${p.connected ? ' on' : ''}" data-pid="${esc(p.id)}">
      <div class="ptop"><span class="flag no-i18n">${esc(p.flag || '')}</span><span class="pn no-i18n">${esc(p.name)}</span><span class="led${p.connected ? '' : ' off'}" title="${esc(p.connected ? t('connected') : t('not connected'))}"></span></div>
      <div class="pc"><span class="no-i18n">${esc(t(p.country))}</span> · ${esc(t(p.bill === 'usage' ? 'pay as you go' : p.bill))}</div>
      <div class="pmeta"><span class="tl ${mbTlClass(p.tl)}">${esc(mbTlText(p.tl))}</span><span class="pchip">${esc(t(p.kind))}</span><span class="pchip no-i18n">${n} ${esc(n > 1 ? t('models') : t('model'))}</span></div>
      <div class="pfoot">${foot}</div>
      ${form}
    </div>`;
  }).join('');
  grid.innerHTML = cards + `<div class="mb-pcard add" id="mb-pcard-add" role="button" tabindex="0"><div><div class="plus" aria-hidden="true">+</div>${esc(t('Add a custom provider'))}</div></div>`;
  grid.querySelectorAll('[data-popen]').forEach(b => b.onclick = () => mbToggleConnect(b.dataset.popen, true));
  grid.querySelectorAll('[data-pdecision]').forEach(x => x.onclick = () => { state.mb.tab = 'models'; state.mb.sel = 'decision'; state.mb.ftype = 'Decision'; mbApplyTab(); mbRender(); });
  grid.querySelectorAll('[data-pcustom]').forEach(b => b.onclick = () => mbOpenAccountForm(b.dataset.pcustom));
  grid.querySelectorAll('[data-pmanage]').forEach(b => b.onclick = () => { const a = mbAccountFor(b.dataset.pmanage); if (a) mbOpenAccountForm(null, a); });
  grid.querySelectorAll('.pconnect').forEach(f => {
    f.querySelector('.pcancel').onclick = () => mbToggleConnect(f.dataset.pform, false);
    f.onsubmit = e => { e.preventDefault(); mbProviderConnect(f.dataset.pform, f); };
  });
  const add = $('#mb-pcard-add');
  add.onclick = () => mbOpenAccountForm();
  add.onkeydown = e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); mbOpenAccountForm(); } };
}
/** Re-read the catalogue after a connection changed, and repaint the grid + table (no-op before the cockpit loads). */
async function mbRefreshProviders() {
  if (!state.mb?.cat) return;
  try { state.mb.cat = await api('api/catalogue'); $('#mb-prov-c').textContent = state.mb.cat.providers.length; mbRenderProviders(); mbRenderRows(); } catch { /* stale view is fine */ }
}
/** Reveal (or hide) a card's inline key field. */
function mbToggleConnect(id, open) {
  const f = $(`.pconnect[data-pform="${CSS.escape(id)}"]`); if (!f) return;
  f.hidden = !open;
  if (open) f.querySelector('.pkey')?.focus();
}
/** Connect a provider straight from its card: save an AI account of the mapped kind with just this key. */
async function mbProviderConnect(id, form) {
  const p = state.mb.cat.providers.find(x => x.id === id), spec = mbConnectSpec(p); if (!spec) return;
  const key = form.querySelector('.pkey').value.trim();
  const st = form.querySelector('.pcstate');
  if (!key) { st.className = 'pcstate bad small'; st.textContent = t('Enter the key first.'); return; }
  st.className = 'pcstate muted small'; st.textContent = t('Connecting…');
  const existing = mbAccountFor(id);
  const body = { name: existing?.name || p.name, kind: spec.kind, service: spec.service, url: existing?.url || '', key,
    token: '', paid: !!existing?.paid, admin_key: '', admin_clear: false, billing_scope: existing?.billing_scope || '', models: { fast: '', standard: '', deep: '' } };
  try {
    await post(existing ? `api/accounts/${encodeURIComponent(existing.id)}` : 'api/accounts', body);
    toast(t('{p} connected.', { p: p.name }));
    await Promise.all([loadAccCard(), loadSpaces()]);
    await mbRefreshProviders();
  } catch (e) { st.className = 'pcstate bad small'; st.textContent = e.message; }
}
/** Open the AI-account form as the advanced editor: a brand-new custom provider, or an existing account to manage. */
function mbOpenAccountForm(providerId, account) {
  const kindFor = { anthropic: 'anthropic', claude: 'anthropic', openai: 'openai', google: 'gemini', gemini: 'gemini', deepseek: 'openai', huggingface: 'openai' };
  $('#acc-card').hidden = false;
  accEdit(account || null);
  if (!account) {
    const kind = kindFor[providerId], ksel = $('#acc-kind');
    if (kind && ksel && [...ksel.options].some(o => o.value === kind)) { ksel.value = kind; ksel.dispatchEvent(new Event('change')); }
  }
  $('#acc-form-h').hidden = false;
  $('#acc-card')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  $('#acc-name')?.focus();
}

function mbProvMap() { const m = {}; for (const p of state.mb.cat.providers) m[p.id] = p; return m; }
/** The models that pass the current filters, sorted. */
function mbVisible() {
  const st = state.mb, P = mbProvMap();
  const q = st.q.trim().toLowerCase();
  let rows = st.cat.models.filter(m => {
    const p = P[m.prov]; if (!p) return false;
    if (st.avail && !m.available) return false;
    if (q && !(mbId(m).toLowerCase().includes(q) || m.name.toLowerCase().includes(q) || p.name.toLowerCase().includes(q))) return false;
    if (st.ftype && m.type !== st.ftype) return false;
    if (st.fprov && m.prov !== st.fprov) return false;
    if (st.ftl && mbTlRank(p.tl) < st.ftl) return false;
    if (st.sel === 'vision' && !mbUsable(m).includes('vision')) return false; // « Images » : only the models that can read an image
    return true;
  });
  const key = st.sort.key, dir = st.sort.dir;
  const val = m => key === 'name' ? (m.name.toLowerCase())
    : key === 'type' ? m.type : key === 'rank' ? m.rank
    : key === 'tl' ? mbTlRank(P[m.prov].tl)
    : key === 'pin' ? (m.pin ?? 1e9) : key === 'pout' ? (m.pout ?? 1e9)
    : key === 'pmsg' ? (m.pin != null ? m.pin * 0.02 + m.pout * 0.001 : 1e9) : m.name;
  rows.sort((a, b) => { const x = val(a), y = val(b); return (x < y ? -1 : x > y ? 1 : 0) * dir; });
  return rows;
}
/** What each usage resolves to in the current scope, from the server's routing view. */
function mbEff(u) { return state.mb.routing?.effective?.[u] || { routed: false }; }
/** The best (highest-rank) compliant + available model that can serve a usage — for the Europe lock's force-swap. */
function mbBestCompliant(usageId) {
  const P = mbProvMap();
  return state.mb.cat.models.filter(m => m.available && mbCompliant(P[m.prov]) && mbUsable(m).includes(usageId))
    .sort((a, b) => b.rank - a.rank)[0] || null;
}

function mbRender() {
  const box = $('#mb-models'); if (!box || !state.mb.cat) return;
  const P = mbProvMap();
  const spaceOpts = state.spaces.filter(s => !s.archived).map(s => `<option class="no-i18n" value="${s.id}"${String(state.mb.scope) === String(s.id) ? ' selected' : ''}>${esc(s.id ? s.name : t('General'))}</option>`).join('');
  const provOpts = state.mb.cat.providers.map(p => `<option class="no-i18n" value="${esc(p.id)}"${state.mb.fprov === p.id ? ' selected' : ''}>${esc(p.name)}${p.connected ? '' : ' (' + t('not connected') + ')'}</option>`).join('');
  const upd = state.mb.cat.updated ? new Date(state.mb.cat.updated * 1000).toLocaleDateString(window.LOCALE) : '';
  box.innerHTML = `
    <div class="scopebar">
      <span class="muted small">${esc(t('Routing'))}</span>
      <select id="mb-scope" aria-label="${esc(t('Settings for'))}"><option value="global"${state.mb.scope === 'global' ? ' selected' : ''}>${esc(t('Global default (all spaces)'))}</option>
        <optgroup label="${esc(t('Override for a space'))}">${spaceOpts}</optgroup></select>
      <span class="muted small">${esc(state.mb.scope === 'global' ? t('Applied everywhere, unless a space overrides it.') : t('Inherited usages follow the global default; overridden ones are specific to this space.'))}</span>
      <button class="btn sm" id="mb-refresh" style="margin-left:auto">↻ ${esc(t('Refresh now'))}</button>
    </div>
    <div class="usages" id="mb-usages"></div>
    <div id="mb-strip"></div>
    <div class="filters">
      <input type="search" id="mb-q" aria-label="${esc(t('Search a model…'))}" placeholder="${esc(t('Search a model…'))}" value="${esc(state.mb.q)}">
      <select id="mb-ftype" aria-label="${esc(t('Kind of model'))}">
        <option value="">${esc(t('All types'))}</option>
        <option value="LLM"${state.mb.ftype === 'LLM' ? ' selected' : ''}>${esc(t('LLM (text)'))}</option>
        <option value="Vision"${state.mb.ftype === 'Vision' ? ' selected' : ''}>${esc(t('LLM vision'))}</option>
        <option value="Voice"${state.mb.ftype === 'Voice' ? ' selected' : ''}>${esc(t('Voice'))}</option>
        <option value="Image"${state.mb.ftype === 'Image' ? ' selected' : ''}>${esc(t('Text → image'))}</option>
        <option value="Embedding"${state.mb.ftype === 'Embedding' ? ' selected' : ''}>${esc(t('Embeddings'))}</option>
        <option value="Forecast"${state.mb.ftype === 'Forecast' ? ' selected' : ''}>${esc(t('Forecast'))}</option>
        <option value="Decision"${state.mb.ftype === 'Decision' ? ' selected' : ''}>${esc(t('Decisions'))}</option>
      </select>
      <select id="mb-fprov" aria-label="${esc(t('Provider'))}"><option value="">${esc(t('All providers'))}</option>${provOpts}</select>
      <select id="mb-ftl" aria-label="${esc(t('Tier'))}">
        <option value="0">${esc(t('All trust levels'))}</option>
        <option value="3"${state.mb.ftl === 3 ? ' selected' : ''}>${esc(t('Level ≥ 3 (pro)'))}</option>
        <option value="4"${state.mb.ftl === 4 ? ' selected' : ''}>${esc(t('Level ≥ 4 (no retention)'))}</option>
        <option value="5"${state.mb.ftl === 5 ? ' selected' : ''}>${esc(t('Level ≥ 5 (sovereign / local)'))}</option>
      </select>
      <label class="mb-lock ${state.mb.avail ? 'on' : 'off'}" id="mb-avail"><input type="checkbox" id="mb-avail-cb"${state.mb.avail ? ' checked' : ''}> ${esc(t('Available'))}</label>
      <label class="mb-lock ${state.mb.lock ? 'on' : 'off'}" id="mb-lock"><input type="checkbox" id="mb-lock-cb"${state.mb.lock ? ' checked' : ''}${state.eu?.locked ? ` disabled title="${esc(t('Set by your administrator'))}"` : ''}> 🔒 ${esc(t('Europe lock (GDPR)'))}</label>
    </div>
    <p class="note small muted">${esc(state.mb.cat.source === 'live' && upd
      ? t('Catalogue updated {d} — from connected providers + a seed.', { d: upd })
      : t('Base catalogue — connect a provider and click “Refresh now” to fold in its full model list.'))}</p>
    <div class="tscroll"><table class="mb-table"><thead><tr>
      <th data-sort="name">${esc(t('Model'))}</th><th data-sort="type">${esc(t('Type'))}</th>
      <th data-sort="rank" class="num">${esc(t('Rank'))}</th><th data-sort="tl">${esc(t('Trust'))}</th>
      <th data-sort="pin" class="num">${esc(t('Input'))}</th><th data-sort="pout" class="num">${esc(t('Output'))}</th>
      <th data-sort="pmsg" class="num">${esc(t('≈ / message'))}</th><th>${esc(t('Assign to…'))}</th>
    </tr></thead><tbody id="mb-rows"></tbody></table></div>
    <div class="legend small muted">
      <span><b>${esc(t('Rank'))}</b> ${esc(t('1 (basic) → 10 (flagship)'))}</span>
      <span><b>${esc(t('Trust'))}</b> <span class="tl tl1">1</span> ${esc(t('consumer (China)'))} · <span class="tl tl2">2</span> ${esc(t('free/public'))} · <span class="tl tl3">3</span> ${esc(t('pro'))} · <span class="tl tl4">4</span> ${esc(t('no retention'))} · <span class="tl tl5">5</span> ${esc(t('sovereign (GDPR)'))} · <span class="tl tlL">${esc(t('loc'))}</span> ${esc(t('local'))}</span>
    </div>
    <p class="note small muted">${esc(t('Prices in $ per million tokens (voice: $/min, image: $/image, embeddings: $/Mtok). Indicative — check with the provider. “≈ / message”: ~20,000 tokens read + 1,000 written. “~” marks an estimated price.'))}</p>`;
  mbRenderUsages(); mbRenderRows();
  $('#mb-scope').onchange = async e => { state.mb.scope = e.target.value === 'global' ? 'global' : +e.target.value; state.mb.routing = await mbFetchRouting(); mbRender(); };
  $('#mb-q').oninput = e => { state.mb.q = e.target.value; mbRenderRows(); };
  $('#mb-ftype').onchange = e => { state.mb.ftype = e.target.value; mbRenderRows(); };
  $('#mb-fprov').onchange = e => { state.mb.fprov = e.target.value; mbRenderRows(); };
  $('#mb-ftl').onchange = e => { state.mb.ftl = +e.target.value; mbRenderRows(); };
  $('#mb-avail-cb').onchange = e => { state.mb.avail = e.target.checked; $('#mb-avail').classList.toggle('on', state.mb.avail); $('#mb-avail').classList.toggle('off', !state.mb.avail); mbRenderRows(); };
  $('#mb-lock-cb').onchange = mbToggleLock;
  box.querySelectorAll('thead th[data-sort]').forEach(th => th.onclick = () => {
    const k = th.dataset.sort; state.mb.sort.dir = state.mb.sort.key === k ? -state.mb.sort.dir : (k === 'name' || k === 'type' ? 1 : -1); state.mb.sort.key = k; mbRenderRows();
  });
  $('#mb-refresh').onclick = async e => {
    const btn = e.currentTarget, old = btn.textContent; btn.disabled = true; btn.textContent = t('Refreshing…');
    try {
      state.mb.cat = await post('api/catalogue/refresh', {});
      $('#mb-prov-c').textContent = state.mb.cat.providers.length;
      mbRender(); toast(t('Catalogue refreshed.'));
    } catch (err) { toast(err.message); btn.disabled = false; btn.textContent = old; }
  };
}
function mbRenderUsages() {
  const box = $('#mb-usages'); if (!box) return; const P = mbProvMap(), global = state.mb.scope === 'global';
  box.innerHTML = MB_USAGES.map(u => {
    const e = mbEff(u.id);
    const prov = e.routed ? state.mb.cat.providers.find(x => x.id === e.provider) : null;
    const flag = prov ? prov.flag : '';
    const em = state.mb.emb;
    const name = MB_SET_USAGES[u.id] ? (mbSetOn(u.id) ? (u.id === 'forecast' ? (mbSetVal('TALIXIO_FORECAST_MODEL') === 'chronos-2' ? 'Chronos-2' : 'TimesFM') : (mbSetVal('TALIXIO_DECISION_MODEL') || t('server default'))) : (u.id === 'forecast' ? t('Built-in method') : t('Off')))
      : e.routed ? (e.model || t('provider default'))
      : u.id === 'embedding' ? (em && em.backend !== 'off' ? em.model : t('Off')) : t('Default');
    const tag = global || MB_SET_USAGES[u.id] ? '' : u.id === 'embedding' ? `<span class="utag inh">${esc(t('global'))}</span>` : (e.overridden ? `<span class="utag ovr">${esc(t('overridden'))}</span>` : `<span class="utag inh">${esc(t('inherited'))}</span>`);
    const reset = ((!global && e.overridden) || (global && u.id === 'embedding' && e.routed)) ? `<button class="ureset" data-reset="${u.id}">↺ ${esc(t('back to default'))}</button>` : '';
    return `<div class="ucard${!global && !e.overridden ? ' inh' : ''}${state.mb.sel === u.id ? ' sel' : ''}" data-u="${u.id}">
      <div class="uhead"><span class="ut">${esc(t(u.label))}</span>${tag}</div>
      <div class="um"><span class="flag">${flag}</span><span class="nm no-i18n">${esc(name)}</span></div>
      <div class="usub muted small">${prov ? `<span class="no-i18n">${esc(prov.name)}</span> · <span class="tl ${mbTlClass(prov.tl)}">${esc(mbTlText(prov.tl))}</span>` : esc(MB_SET_USAGES[u.id] ? t('address set below') : u.id === 'embedding' ? t('set in Settings → Search by meaning') : t('main settings or the space account'))}</div>
      ${reset}</div>`;
  }).join('');
  box.querySelectorAll('.ureset').forEach(b => b.onclick = async e => {
    e.stopPropagation(); const u = b.dataset.reset;
    const body = { usage: u, clear: true }; if (state.mb.scope !== 'global') body.space = state.mb.scope;
    state.mb.routing = await post('api/routing', body); mbRenderUsages(); mbRenderRows();
    toast(t('“{u}”: back to the global default', { u: t(MB_USAGES.find(x => x.id === u).label) }));
  });
  box.querySelectorAll('.ucard').forEach(c => c.onclick = () => {
    const u = c.dataset.u; state.mb.sel = state.mb.sel === u ? '' : u;
    state.mb.ftype = state.mb.sel ? (u === 'voice' ? 'Voice' : u === 'embedding' ? 'Embedding' : u === 'forecast' ? 'Forecast' : u === 'decision' ? 'Decision' : u === 'vision' ? '' : 'LLM') : '';
    const sel = $('#mb-ftype'); if (sel) sel.value = state.mb.ftype;
    mbRenderUsages(); mbRenderRows();
  });
  mbRenderStrip();
}
/** What a selected Voice / Images / Embeddings card still needs hand-set: the settings that are not a model. */
const mbSetField = key => state.mb.setv[key] || { key, value: '', default: '' };
const mbSetVal = key => { const f = mbSetField(key); return f.value !== '' ? f.value : (f.default ?? ''); };
function mbRenderStrip() {
  const box = $('#mb-strip'); if (!box) return;
  const u = state.mb.sel, em = state.mb.emb;
  if (!['voice', 'vision', 'embedding', 'forecast', 'decision'].includes(u)) { box.innerHTML = ''; return; }
  const set = key => ` data-set="${key}"`;
  let h = '';
  if (u === 'voice') {
    h = `<h4>${esc(t('Voice · transcription and meetings'))}</h4>
      <p class="muted small">${esc(t('The model is chosen in the table below (the V button). What remains here are settings that are not a model:'))}</p>
      <div class="mb-strip-grid">
        <label>${esc(t('Tier for meeting summaries'))}<select${set('TALIXIO_MEETING_TIER')}>${['standard', 'deep', 'fast'].map(o => `<option value="${o}"${mbSetVal('TALIXIO_MEETING_TIER') === o ? ' selected' : ''}>${esc(t(o))}</option>`).join('')}</select></label>
        <label>${esc(t('Longer than this (seconds) = a meeting'))}<input type="number" min="0"${set('TALIXIO_VOICE_NOTE_MAX_SECONDS')} value="${esc(mbSetVal('TALIXIO_VOICE_NOTE_MAX_SECONDS'))}"></label>
      </div>
      <p class="muted small">${esc(t('“Whisper (local)” runs whisper.cpp on this server: the audio never leaves it. With no model chosen, the assistant picks one itself: whisper.cpp if it is installed, else Gemini.'))}</p>`;
  } else if (u === 'forecast' || u === 'decision') {
    const sec = k => { const f = mbSetField(k); return f.set ? f.hint || '••••' : ''; };
    h = u === 'forecast'
      ? `<h4>${esc(t('Forecast · next values of a series of figures'))}</h4>
      <p class="muted small">${esc(t('The assistant forecasts as soon as you give it figures. TimesFM (Google) and Chronos-2 (Amazon) are open time-series models that run on this server (install with --with-models). Until an address is set, a simple built-in method answers and says so.'))}</p>
      <div class="mb-strip-grid">
        <label>${esc(t('TimesFM service address'))}<input type="url"${set('TALIXIO_FORECAST_URL')} placeholder="${MB_TIMESFM_URL}" value="${esc(mbSetField('TALIXIO_FORECAST_URL').value)}"></label>
        <div>${mbSetOn('forecast') ? `<button class="btn sm btn-quiet" type="button" data-act="setoff" data-key="TALIXIO_FORECAST_URL">${esc(t('Use the built-in method'))}</button>` : `<button class="btn sm" type="button" data-act="seturl" data-key="TALIXIO_FORECAST_URL" data-url="${MB_TIMESFM_URL}">${esc(t('Use the TimesFM service of this stack'))}</button>`}</div>
      </div>`
      : `<h4>${esc(t('Decisions · choices and scores with probabilities'))}</h4>
      <p class="muted small">${esc(t('A model that answers typed questions (choice, score, yes/no) with probabilities, through POST /v1/systemone: Jev (TypeSafe’s cloud — your text goes there), or your own Kev / Rizzo Flow server. Nothing is sent until an address is set.'))}</p>
      <div class="mb-strip-grid">
        <label>${esc(t('Decision model address'))}<input type="url"${set('TALIXIO_DECISION_URL')} placeholder="https://" value="${esc(mbSetField('TALIXIO_DECISION_URL').value)}"></label>
        <label>${esc(t('Decision model key'))}<input type="password" autocomplete="off"${set('TALIXIO_DECISION_KEY')} placeholder="${esc(sec('TALIXIO_DECISION_KEY') || t('none'))}"></label>
        <label>${esc(t('Decision model name'))}<input type="text"${set('TALIXIO_DECISION_MODEL')} placeholder="kev-latest" value="${esc(mbSetField('TALIXIO_DECISION_MODEL').value)}"></label>
        <div>${mbSetOn('decision') ? `<button class="btn sm btn-quiet" type="button" data-act="setoff" data-key="TALIXIO_DECISION_URL">${esc(t('Turn off decisions'))}</button>` : ''}</div>
      </div>`;
  } else if (u === 'vision') {
    const on = mbSetVal('TALIXIO_VISION_INDEX') !== '0';
    h = `<h4>${esc(t('Images · reading photos and scanned PDFs'))}</h4>
      <p class="muted small">${esc(t('The model is chosen in the table below (the I button, for models that can read an image). Until you choose one, the fast model does it.'))}</p>
      <p class="small">${esc(on ? t('Reading images and scanned PDFs is on.') : t('Reading images and scanned PDFs is off.'))} <a href="#" data-goto="library" data-tab="documents">${esc(t('Change it in Settings → Library → Documents'))}</a></p>`;
  } else {
    const ix = em?.index;
    h = `<h4>${esc(t('Embeddings · search by meaning'))}</h4>
      <p class="muted small">${esc(t('The model is chosen in the table below (the E button); changing it re-indexes the memory in the background. What remains here:'))}</p>
      <div class="mb-strip-grid">
        <label>${esc(t('Vector size'))}<input type="number" min="0"${set('TALIXIO_EMBEDDINGS_DIMS')} placeholder="${esc(t('automatic'))}" value="${esc(mbSetField('TALIXIO_EMBEDDINGS_DIMS').value)}"></label>
        <div class="mb-strip-idx"><span class="small">${esc(ix ? t('Index: {done} of {total} passages', { done: ix.done, total: ix.total }) : '')}</span>
          <button class="btn sm" type="button" data-act="measure"${em && em.backend === 'off' ? ' disabled' : ''}>${esc(t('Measure on this server'))}</button> <span class="muted small" data-out></span></div>
        ${em && em.backend !== 'off' ? `<button class="btn sm btn-quiet" type="button" data-act="off">${esc(t('Turn off search by meaning'))}</button>` : `<span class="muted small">${esc(t('Search by meaning is off: search by words only. Choose a model in the table to turn it on.'))}</span>`}
      </div>
      <p class="muted small">${esc(t('Empty = automatic (512 for models built for it: faster search, nearly the same quality). 0 = full size.'))}</p>
      ${em && !em.routed ? `<p class="muted small">${esc(t('Search by meaning is currently set in Settings; choosing a model in the table replaces that choice.'))}</p>` : ''}
      ${em && em.ollama && !em.ollama.up ? `<p class="muted small">${esc(t('Ollama is not running on this server: the local models are unavailable.'))}</p>` : ''}`;
  }
  box.innerHTML = `<div class="mb-strip">${h}</div>`;
  box.querySelectorAll('[data-set]').forEach(el => el.onchange = async () => {
    const key = el.dataset.set;
    try {
      const r = await post('api/settings', { changes: { [key]: el.value } });
      for (const g of (r.groups || [])) for (const f of g.fields) state.mb.setv[f.key] = f;
      if (MB_SET_USAGES.forecast === key || MB_SET_USAGES.decision === key || key === 'TALIXIO_DECISION_MODEL') { mbRenderUsages(); mbRenderRows(); }
      if (key === 'TALIXIO_EMBEDDINGS_DIMS') state.mb.emb = await api('api/meaning').catch(() => state.mb.emb);
      toast(t('Saved.'));
    } catch (e) { toast(e.message); }
  });
  box.querySelector('[data-goto]')?.addEventListener('click', e => { e.preventDefault(); showSection(e.currentTarget.dataset.goto); if (e.currentTarget.dataset.tab) sectionTabs(e.currentTarget.dataset.goto, e.currentTarget.dataset.tab); });
  box.querySelectorAll('[data-act=setoff],[data-act=seturl]').forEach(b => b.onclick = async () => {
    try { await mbSaveSetting(b.dataset.key, b.dataset.act === 'seturl' ? b.dataset.url : ''); mbRenderUsages(); mbRenderRows(); toast(t('Saved.')); } catch (e) { toast(e.message); }
  });
  box.querySelector('[data-act=off]')?.addEventListener('click', async () => {
    try {
      await post('api/meaning/choose', { preset: 'off' });
      state.mb.routing = await mbFetchRouting(); state.mb.emb = await api('api/meaning').catch(() => state.mb.emb);
      mbRenderUsages(); mbRenderRows(); toast(t('Search by meaning is off.'));
    } catch (e) { toast(e.message); }
  });
  box.querySelector('[data-act=measure]')?.addEventListener('click', async e => {
    const b = e.currentTarget, out = box.querySelector('[data-out]'); b.disabled = true; out.textContent = t('Measuring…');
    try { const r = await post('api/meaning/measure'); out.textContent = t('A search takes about {ms} ms ({n} vectors, {e}).', { ms: r.search_ms, n: r.vectors, e: r.engine }); }
    catch (err) { out.textContent = err.message; }
    b.disabled = false;
  });
}
function mbRenderRows() {
  const tb = $('#mb-rows'); if (!tb) return; const P = mbProvMap();
  const rows = mbVisible();
  tb.innerHTML = rows.map(m => {
    const p = P[m.prov], conn = mbConnected(m, p), blocked = state.mb.lock && !mbCompliant(p);
    const usable = mbUsable(m);
    const btns = MB_USAGES.map(u => {
      let why = '';
      if (u.id === 'embedding' && state.mb.scope !== 'global') why = t('Embeddings are shared by every space: set them in the global default');
      else if (u.id === 'embedding' && m.via === 'local' && state.mb.emb && !state.mb.emb.ollama?.up) why = t('Ollama is not running on this server');
      const ok = usable.includes(u.id) && !blocked && conn && !why;
      const on = mbRowOn(u.id, m);
      return `<button data-m="${esc(mbId(m))}" data-prov="${esc(m.prov)}" data-u="${u.id}" class="${on ? 'on' : ''}"${ok ? '' : ' disabled'} title="${esc(why || t(u.label))}">${esc(mbLetter(u))}</button>`;
    }).join('');
    const cell = conn ? `<div class="assign">${btns}</div>`
      : `<button class="btn sm btn-primary" data-connect="${esc(m.prov)}">${esc(t('Connect'))}</button>`;
    const est = m.est ? '<span class="mb-est" title="' + esc(t('Estimated price')) + '">~</span>' : '';
    return `<tr class="${blocked ? 'blocked' : ''} ${conn ? '' : 'offrow'}">
      <td><div class="mname"><span class="flag">${p.flag}</span><span class="no-i18n">${esc(m.name)}${m.deprecated ? ' <span class="mb-dep" title="' + esc(t('Being retired')) + '">⚠</span>' : ''}<div class="prov muted small no-i18n">${esc(p.name)}${conn ? '' : ' · ' + t('not connected')}</div></span></div></td>
      <td><span class="ty ${m.type.toLowerCase()}"><span class="g"></span>${esc(t(m.type === 'LLM' ? 'LLM' : m.type === 'Vision' ? 'Vision' : m.type === 'Voice' ? 'Voice' : m.type === 'Image' ? 'Image' : m.type === 'Forecast' ? 'Forecast' : m.type === 'Decision' ? 'Decisions' : 'Embeddings'))}</span></td>
      <td class="num"><span class="rank"><span class="rbar"><i style="width:${m.rank * 10}%"></i></span><span class="rnum no-i18n">${m.rank}</span></span></td>
      <td><span class="tl ${mbTlClass(p.tl)}" title="${esc(t(p.kind))}">${esc(mbTlText(p.tl))}</span></td>
      <td class="num no-i18n">${est}${esc(mbMoney(m.pin))}</td>
      <td class="num no-i18n">${esc(mbMoney(m.pout))}</td>
      <td class="num no-i18n">${est}${esc(mbMsg(m))}</td>
      <td>${cell}</td></tr>`;
  }).join('') || `<tr><td colspan="8" class="muted" style="padding:16px">${esc(t('No model matches. Widen the filters, or untick “Available” to see the whole catalogue.'))}</td></tr>`;
  tb.querySelectorAll('.assign button:not(:disabled)').forEach(b => b.onclick = () => mbAssign(b.dataset.u, b.dataset.m, b.dataset.prov));
  tb.querySelectorAll('[data-connect]').forEach(b => b.onclick = () => {
    state.mb.tab = 'providers'; mbApplyTab();
    const card = $(`.mb-pcard[data-pid="${CSS.escape(b.dataset.connect)}"]`) || $('#mb-pgrid');
    card?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    card?.querySelector('[data-popen]')?.click();
  });
}
/** Assign a model to a usage: route it through the first credential source of the model's provider. */
async function mbSaveSetting(key, value) {
  const r = await post('api/settings', { changes: { [key]: value } });
  for (const g of (r.groups || [])) for (const f of g.fields) state.mb.setv[f.key] = f;
}
async function mbAssign(usage, model, prov) {
  if (MB_SET_USAGES[usage]) { // Forecast / Decisions: settings, not routing
    const m = state.mb.cat.models.find(x => mbId(x) === model && x.prov === prov);
    try {
      if (usage === 'forecast') { await mbSaveSetting('TALIXIO_FORECAST_MODEL', mbId(m || {})); if (!mbSetOn('forecast')) await mbSaveSetting('TALIXIO_FORECAST_URL', MB_TIMESFM_URL); toast(t('Forecast → {m}. The address can be changed below.', { m: m?.name || model })); }
      else {
        await mbSaveSetting('TALIXIO_DECISION_MODEL', mbDecisionModel(m || {}));
        if (m?.prov === 'typesafe' && !mbSetOn('decision')) await mbSaveSetting('TALIXIO_DECISION_URL', 'https://api.typesafe.ai');
        toast(mbSetOn('decision') ? t('Decisions → {m}.', { m: m?.name || model }) : t('Now give the address of the decision server below.')); }
    } catch (e) { toast(e.message); return; }
    state.mb.sel = usage; state.mb.ftype = usage === 'forecast' ? 'Forecast' : 'Decision';
    const sel = $('#mb-ftype'); if (sel) sel.value = state.mb.ftype;
    mbRenderUsages(); mbRenderRows(); return;
  }
  const p = mbProvMap()[prov], m = state.mb.cat.models.find(x => mbId(x) === model && x.prov === prov), src = mbSource(m || {}, p);
  if (!src) { toast(t('Connect this provider first.')); return; }
  const body = { usage, account: src.account, model }; if (state.mb.scope !== 'global') body.space = state.mb.scope;
  if ((usage === 'voice' || usage === 'embedding') && m?.via) body.via = m.via; // how a transcription or embedding model is reached
  try {
    state.mb.routing = await post('api/routing', body);
    if (usage === 'embedding') state.mb.emb = await api('api/meaning').catch(() => state.mb.emb);
    mbRenderUsages(); mbRenderRows();
    if (usage === 'embedding') { toast(t('Search by meaning → {m}. The memory is re-indexed in the background.', { m: model })); return; }
    const where = state.mb.scope === 'global' ? t('global default') : t('space {n}', { n: (state.spaces.find(s => s.id === +state.mb.scope)?.name || state.mb.scope) });
    toast(t('“{u}” → {m} · {w}', { u: t(MB_USAGES.find(u => u.id === usage).label), m: model, w: where }));
  } catch (e) { toast(e.message); }
}
/** The Europe (GDPR) lock: the real server-side lock (nothing leaves Europe, enforced at runtime) *and* a trust
 *  floor of 5 that filters out non-compliant models and force-swaps any non-compliant current selection. */
async function mbToggleLock(e) {
  state.mb.lock = e.target.checked;
  $('#mb-lock').classList.toggle('on', state.mb.lock); $('#mb-lock').classList.toggle('off', !state.mb.lock);
  try { showEu(await post('api/sovereign/lock', { only: state.mb.lock })); } catch (err) { toast(err.message); }
  if (!state.mb.lock) { state.mb.ftl = 0; $('#mb-ftl').value = '0'; mbRenderRows(); return; }
  state.mb.ftl = 5; $('#mb-ftl').value = '5';
  const P = mbProvMap(), swaps = [], failed = [];
  for (const u of MB_USAGES) {
    const eff = mbEff(u.id); if (!eff.routed || !eff.model) continue;
    const cur = state.mb.cat.models.find(m => mbId(m) === eff.model); if (!cur) continue;
    if (mbCompliant(P[cur.prov])) continue;
    const repl = mbBestCompliant(u.id); if (!repl) continue;
    if (u.id === 'embedding' && state.mb.scope !== 'global') continue; // shared by every space: swapped from the global default
    const src = mbSource(repl, P[repl.prov]); const body = { usage: u.id, account: src.account, model: mbId(repl) };
    if ((u.id === 'voice' || u.id === 'embedding') && repl.via) body.via = repl.via;
    if (state.mb.scope !== 'global') body.space = state.mb.scope;
    // S3 (Q25): a swap the server refused is said, not dropped (the toast said « already compliant » with none done)
    try { state.mb.routing = await post('api/routing', body); swaps.push(`${t(u.label)} → ${repl.name}`); } catch (e) { failed.push(`${t(u.label)}: ${e.message}`); }
  }
  mbRenderUsages(); mbRenderRows();
  if (failed.length) toast(t('Europe lock · not swapped: {s}', { s: failed.join(' · ') }));
  else toast(swaps.length ? t('Europe lock · swapped: {s}', { s: swaps.join(' · ') }) : t('Europe lock on — selections already compliant'));
}

$('#doctor-run').onclick = async () => {
  const b = $('#doctor-run'); b.disabled = true; b.textContent = 'Checking…';
  const ul = $('#doctor'); ul.hidden = false; ul.innerHTML = '<li class="info">Running checks (this can take a few seconds)…</li>';
  try { const { results } = await post('api/doctor'); ul.innerHTML = results.map(r => r.status === 'eu'
    ? `<li class="eu"><span class="eu-seal">★ ${esc(t('EU · GDPR'))}</span><span>${esc(t('Everything stays in Europe: {provider}, under the GDPR.', { provider: r.provider }))}${r.locked ? ' ' + esc(t('Locked: nothing can be sent outside Europe.')) : ''}</span></li>`
    : `<li class="${r.status}">${esc(r.text)}${r.action === 'clean-dumps' ? ` <button type="button" class="btn sm" data-a="clean-dumps">${esc(t('Delete the crash dumps'))}</button>` : ''}</li>`).join('');
    const cl = ul.querySelector('[data-a="clean-dumps"]');
    if (cl) cl.onclick = async () => {
      cl.disabled = true;
      try { const r = await post('api/doctor/clean-dumps'); cl.closest('li').className = 'ok'; cl.closest('li').textContent = t('{n} crash dump(s) deleted, {mb} MB freed.', { n: r.deleted, mb: r.mb }); }
      catch (e) { cl.disabled = false; toast(e.message); }
    }; }
  catch (e) { ul.innerHTML = `<li class="fail">${esc(e.message)}</li>`; }
  b.disabled = false; b.textContent = 'Run checks';
};
$('#pw-form').onsubmit = async e => {
  e.preventDefault();
  try { await post('api/settings/password', { current: $('#pw-current').value, new: $('#pw-new').value }); $('#pw-state').textContent = 'Password changed. Your other devices will ask for it again.'; $('#pw-current').value = $('#pw-new').value = ''; }
  catch (err) { $('#pw-state').textContent = err.message; }
};

// ---- signing in with Claude (Claude Code's own sign-in, driven from here) ----
async function claudeSignIn() {
  const d = $('#claude-dialog');
  $('#cl-link').hidden = true; $('#cl-wait').hidden = false; $('#cl-wait').textContent = t('Preparing the link…');
  $('#cl-state').textContent = ''; $('#cl-code').value = ''; $('#cl-form').querySelector('button').disabled = false;
  $('#cl-close').onclick = () => d.close();
  let ready = false;
  $('#cl-form').onsubmit = async e => {
    e.preventDefault();
    if (!ready) return;
    const b = $('#cl-form').querySelector('button'); b.disabled = true; $('#cl-state').textContent = t('Checking with Claude…');
    try {
      await post('api/claude-login/code', { code: $('#cl-code').value.trim() });
      d.close(); toast('Connected: the assistant now uses your Claude plan.'); refreshStatus();
      if (!$('#view-settings').hidden) loadSettings();
    } catch (err) { $('#cl-state').textContent = err.message; b.disabled = false; }
  };
  d.showModal();
  try { const { url } = await post('api/claude-login/start'); $('#cl-link').href = url; $('#cl-link').hidden = false; $('#cl-wait').hidden = true; ready = true; }
  catch (e) { $('#cl-wait').textContent = e.message; }
}
$('#setup-claude').onclick = claudeSignIn;

// ---- moving to another server ----
async function loadTransfer() {
  const t = await api('api/transfer'), box = $('#transfer-state');
  const last = t.last_export ? `<p class="muted">${esc(window.t(t.last_export.final ? 'Last copy (final) on {date}' : 'Last copy on {date}', { date: fmtTime(t.last_export.ts) }))}${t.last_export.ok ? '' : ' · ' + esc(window.t('interrupted'))}</p>` : '';
  box.innerHTML = (t.code_active ? `<p>${esc(window.t('A transfer code is active until {date}.', { date: fmtTime(t.code_expires) }))} <button class="btn small btn-quiet danger" data-a="cancel" type="button">Cancel it</button></p>` : '') + last;
  box.querySelector('[data-a=cancel]')?.addEventListener('click', async () => { await post('api/transfer/cancel'); loadTransfer(); });
}
$('#transfer-code').onclick = async () => {
  try {
    const r = await post('api/transfer/code');
    $('#transfer-state').innerHTML = `<p>${esc(t('Give these two to the new server (the code is shown only now):'))}</p>
      <p>${esc(t('Address'))}: <code>${esc(r.url || location.origin + location.pathname.replace(/\/$/, ''))}</code></p>
      <p>${esc(t('Code'))}: <code>${esc(r.code)}</code> <button class="btn small" data-a="copy" type="button">Copy</button></p>`;
    $('#transfer-state [data-a=copy]').onclick = () => copyText(r.code);
  } catch (e) { toast(e.message); }
};
/** A copy on its way here, or the old server after a move: say so above the conversation. */
function renderPaused(p) {
  const el = $('#paused');
  el.hidden = !p;
  if (!p) return;
  el.innerHTML = p.reason === 'moved'
    ? `<b>${esc(t('This assistant has moved'))}</b> <span>${esc(t('to {url}. Here it no longer answers channels or runs routines.', { url: p.url || '?' }))}</span>`
      + (p.url ? ` <a class="btn small btn-primary" href="${esc(p.url)}">${esc(t('Open the new one'))}</a>` : '')
    : `<b>${esc(t('Copy from {url}', { url: p.url || '?' }))}</b> <span>${esc(t('Paused: no channels, no routines, so the two never answer the same messages.'))}</span> <button class="btn small" data-a="resume" type="button">Use this one</button>`;
  el.querySelector('[data-a=resume]')?.addEventListener('click', async e => {
    const b = e.currentTarget;
    if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = t('Sure? Pause the old one first'); return; }
    try { await post('api/transfer/resume'); toast('This assistant is active.'); refreshStatus(); } catch (err) { toast(err.message); }
  });
}

// ---- Spotify ----
function showSpotify(g) {
  state.setAcc = { ...state.setAcc, spotify: !!g.connected }; setAccounts();
  $('#spotify-badge').textContent = g.connected ? `· connected${g.name ? ' as ' + g.name : ''}` : g.configured ? '· not connected' : '· not set up';
  $('#spotify-redirect').textContent = g.redirect;
  $('#spotify-status').innerHTML = g.connected
    ? `<p class="small">Connected${g.name ? ' as <b>' + esc(g.name) + '</b>' : ''}.${g.premium === false ? ' <b>This account is not Premium</b>: Spotify only lets Premium accounts be controlled; the assistant will give you buttons to open Spotify instead.' : ''}</p>`
      + (g.error ? `<p class="small error">${esc(g.error)}</p>` : `<p class="muted small">${g.devices.length ? 'Devices available now: ' + g.devices.map(esc).join(', ') : 'No device right now: open Spotify on your phone and it will appear.'}</p>`)
    : '';
  $('#spotify-steps').hidden = g.connected;
  $('#spotify-connect').hidden = g.connected; $('#spotify-disconnect').hidden = !g.connected;
  $('#spotify-connect').disabled = !g.configured; $('#spotify-connect').title = g.configured ? '' : 'Fill in the client ID and secret first (step 3)';
}
async function loadSpotify() { try { showSpotify(await api('api/spotify')); } catch {} }
async function loadLegifrance() {
  try { const g = await api('api/legifrance'); state.setAcc = { ...state.setAcc, legifrance: !!g.configured }; setAccounts();
    $('#legifrance-badge').textContent = g.configured ? t('· keys set') : t('· EU law ready, French law needs PISTE keys'); } catch {}
}
$('#legifrance-test').onclick = async () => {
  const b = $('#legifrance-test'), out = $('#legifrance-status'); b.disabled = true; out.textContent = t('Testing…'); out.className = 'small muted';
  try { const r = await post('api/legifrance/test'); out.textContent = '✓ ' + r.message; out.className = 'small'; }
  catch (e) { out.textContent = e.message; out.className = 'small error'; }
  b.disabled = false; loadLegifrance();
};
$('#spotify-copy').onclick = () => copyText($('#spotify-redirect').textContent);
$('#spotify-connect').onclick = async () => { try { location.href = (await post('api/spotify/connect')).url; } catch (e) { toast(e.message); } };
$('#spotify-disconnect').onclick = async () => { try { showSpotify(await post('api/spotify/disconnect')); toast('Spotify disconnected.'); } catch (e) { toast(e.message); } };

// ---- Google Calendar ----
function showGoogle(g) {
  state.setAcc = { ...state.setAcc, google: !!g.connected }; setAccounts();
  $('#google-badge').textContent = g.connected ? `· connected${g.email ? ' as ' + g.email : ''}` : g.configured ? '· not connected' : '· not set up';
  $('#google-redirect').textContent = g.redirect;
  $('#google-status').innerHTML = g.connected
    ? `<p class="small">Reads ${g.calendars.length ? esc(g.calendars.join(', ')) : 'your calendars'}; adds events to your main calendar after your approval.</p>${g.error ? `<p class="error small">${esc(g.error)}</p>` : ''}`
    : '';
  $('#google-steps').hidden = g.connected;
  $('#google-connect').hidden = g.connected; $('#google-disconnect').hidden = !g.connected;
  $('#google-connect').disabled = !g.configured; $('#google-connect').title = g.configured ? '' : 'Fill in the client ID and secret first (step 5)';
}
async function loadGoogle() { try { showGoogle(await api('api/google')); } catch {} }
$('#google-copy').onclick = () => copyText($('#google-redirect').textContent);
$('#google-connect').onclick = async () => { try { location.href = (await post('api/google/connect')).url; } catch (e) { toast(e.message); } };
$('#google-disconnect').onclick = async () => { try { showGoogle(await post('api/google/disconnect')); toast('Google Calendar disconnected.'); } catch (e) { toast(e.message); } };

// ---- Outlook (Microsoft Graph) ----
function showMicrosoft(g) {
  state.setAcc = { ...state.setAcc, outlook: !!g.connected }; setAccounts();
  state.microsoft = g; showMsMail();
  $('#microsoft-badge').textContent = g.connected ? `· connected${g.email ? ' as ' + g.email : ''}` : g.configured ? '· not connected' : '· not set up';
  $('#microsoft-redirect').textContent = g.redirect;
  $('#microsoft-status').innerHTML = g.connected ? '<p class="small">Reads your Outlook calendar; adds events to it after your approval.</p>' : g.error ? lastError(g.error, 'Last sign-in failed') : '';
  $('#microsoft-steps').hidden = g.connected;
  $('#microsoft-connect').hidden = g.connected; $('#microsoft-disconnect').hidden = !g.connected;
  $('#microsoft-connect').disabled = !g.configured; $('#microsoft-connect').title = g.configured ? '' : 'Fill in the application ID and secret first (step 5)';
}
async function loadMicrosoft() { try { showMicrosoft(await api('api/microsoft')); } catch {} }
$('#microsoft-copy').onclick = () => copyText($('#microsoft-redirect').textContent);
$('#microsoft-connect').onclick = async () => { try { location.href = (await post('api/microsoft/connect')).url; } catch (e) { toast(e.message); } };
$('#microsoft-disconnect').onclick = async () => { try { showMicrosoft(await post('api/microsoft/disconnect')); toast('Outlook disconnected.'); } catch (e) { toast(e.message); } };

// ---- connectors (MCP) and the sandbox ----
function showConnectors(d) {
  if (document.activeElement !== $('#mcp-raw')) $('#mcp-raw').value = d.raw;
  const ok = d.servers.filter(x => !x.error).length;
  state.setAcc = { ...state.setAcc, mcp: ok }; setAccounts();
  $('#mcp-badge').textContent = d.servers.length ? `· ${ok}/${d.servers.length} connected` : '· none';
  state.mcpData = d;
  storeConnectors();
  $('#mcp-servers').innerHTML = d.servers.map(mcpCard).join('');
  $('#mcp-servers').querySelectorAll('details.mcp-server').forEach(el => {
    el.ontoggle = () => { const n = el.dataset.srv; el.open ? state.mcpOpen.add(n) : state.mcpOpen.delete(n); if (el.open && !el.querySelector('.mcp-body')) { el.insertAdjacentHTML('beforeend', mcpBody(d.servers.find(x => x.name === n))); mcpWire(el); } };
    if (el.open) mcpWire(el);
  });
  $('#mcp-servers').querySelectorAll('[data-signin]').forEach(b => b.onclick = async ev => {
    ev.preventDefault(); b.disabled = true; $('#mcp-state').textContent = 'Opening the sign-in page…';
    try { location.href = (await post('api/mcp/oauth/start', { server: b.dataset.signin })).url; } catch (e) { $('#mcp-state').textContent = e.message; b.disabled = false; }
  });
  $('#mcp-servers').querySelectorAll('[data-signout]').forEach(b => b.onclick = ev => { ev.preventDefault(); mcpAction('api/mcp/oauth/forget', { server: b.dataset.signout }); });
  $('#shell-state').textContent = d.shell.blocked ? t(d.shell.blocked) : !d.shell.installed ? 'not installed (install.sh --with-shell).' : d.shell.mode === 'off' ? 'installed, off (Settings → Security → Sandboxed shell).' : d.shell.mode === 'ask' ? 'on, asks before each command.' : 'on, runs without asking.';
}
// A connector: folded to one line (what it is, how many tools, how many run without asking); open, its tools in a table by what they seem to do.
state.mcpOpen = new Set(); state.mcpQ = {};
const MCP_KINDS = [['reads', 'Seem to only read'], ['unknown', 'Not sure what they do'], ['changes', 'Can change or send things']];
function mcpStat(x) {
  const free = x.trust === 'all' ? x.tools.length : x.tools.filter(tl => tl.read_only).length;
  return `<span class="muted small" data-stat>${x.error ? '' : esc(t('{n} tool(s)', { n: x.tools.length })) + (x.tools.length ? ' · ' + esc(t('{n} run without asking', { n: free })) : '')}${x.at ? ' · ' + esc(t('checked')) + ' ' + fmtTime(x.at) : ''}</span>`;
}
function mcpCard(x) {
  const head = `<div class="row"><b>${esc(x.name)}</b><span class="chip">${esc(t(x.kind))}</span>${x.sandbox ? `<span class="chip">${esc(t('sandboxed'))}</span>` : ''}${x.trust === 'all' ? `<span class="chip">${esc(t('trusted: no approval'))}</span>` : ''}
      ${mcpStat(x)}
      ${x.auth === 'signed_in' ? `<span class="spacer"></span><span class="muted small">${esc(t('signed in'))} ${esc(x.signed_in_at || '')}</span><button type="button" class="btn small btn-quiet" data-signout="${esc(x.name)}">${esc(t('Sign out'))}</button>`
        : x.auth === 'needed' ? `<span class="spacer"></span><button type="button" class="btn small btn-primary" data-signin="${esc(x.name)}">${esc(t('Sign in'))}</button>` : ''}</div>
    ${x.about ? `<p class="small mcp-about">${esc(x.about)}</p>` : ''}`;
  const foot = x.sandbox === false && x.kind === 'local' ? `<p class="muted small">${esc(t('Runs without the sandbox: it can read everything this server can.'))}</p>` : '';
  if (!x.tools.length) return `<div class="mcp-server ${x.error && x.auth !== 'needed' ? 'bad' : ''}">${head}
    ${x.auth === 'needed' ? `<p class="small">${t('This service asks you to sign in with your account: press <b>Sign in</b>, accept, and you come back here.')}</p>` : x.error ? `<p class="error small">${esc(x.error)}</p>` : ''}${foot}</div>`;
  const open = state.mcpOpen.has(x.name);
  return `<details class="mcp-server" data-srv="${esc(x.name)}" ${open ? 'open' : ''}><summary>${head}</summary>${foot}${open ? mcpBody(x) : ''}</details>`;
}
function mcpBody(x) {
  const all = x.trust === 'all', q = state.mcpQ[x.name] || '';
  const groups = MCP_KINDS.map(([k, label]) => {
    const tl = x.tools.filter(tl => tl.kind === k);
    if (!tl.length) return '';
    return `<tbody data-kind="${k}"><tr class="mcp-group"><th colspan="3"><label><input type="checkbox" data-group="${k}" ${all ? 'checked disabled' : ''}> ${esc(t(label))} <span class="muted" data-count></span></label></th></tr>
      ${tl.map(tl => `<tr data-q="${esc((tl.tool + ' ' + tl.title + ' ' + tl.description).toLowerCase())}">
        <td><input type="checkbox" data-tool="${esc(tl.tool)}" ${all || tl.read_only ? 'checked' : ''} ${all ? 'disabled' : ''} aria-label="${esc(t('Runs without asking'))}"></td>
        <td><b>${esc(tl.title)}</b>${tl.title !== tl.tool ? `<div class="muted small mono">${esc(tl.tool)}</div>` : ''}${tl.says_read_only ? `<div class="muted small">${esc(t('the connector says it only reads'))}</div>` : ''}</td>
        <td class="small">${tl.description ? esc(tl.description) : `<span class="muted">${esc(t('No description from the connector.'))}</span>`}</td></tr>`).join('')}</tbody>`;
  }).join('');
  return `<div class="mcp-body">
    <p class="muted small">${esc(all ? t('This connector is trusted: all its tools run without asking. Remove "trust": "all" in the configuration below to choose tool by tool.')
      : t('Ticked: runs without asking you, also in background tasks. Unticked: asks for your approval each time. Tick only tools that read; the groups are a guess from the connector, check the description.'))}</p>
    ${x.tools.length > 8 ? `<input type="search" class="mcp-q" placeholder="${esc(t('Filter the tools'))}" value="${esc(q)}">` : ''}
    <div class="mcp-table"><table><colgroup><col class="c1"><col class="c2"><col></colgroup><thead><tr><th>${esc(t('No approval'))}</th><th>${esc(t('Tool'))}</th><th>${esc(t('What it does'))}</th></tr></thead>${groups}</table></div></div>`;
}
function mcpWire(el) {
  const name = el.dataset.srv, x = state.mcpData.servers.find(s => s.name === name);
  const shown = tr => !tr.hidden;
  const counts = () => el.querySelectorAll('tbody[data-kind]').forEach(tb => {
    const boxes = [...tb.querySelectorAll('[data-tool]')].filter(b => shown(b.closest('tr'))), on = boxes.filter(b => b.checked).length, g = tb.querySelector('[data-group]');
    tb.querySelector('[data-count]').textContent = `(${t('{n} of {m} without asking', { n: on, m: boxes.length })})`;
    tb.querySelector('.mcp-group').hidden = !boxes.length;
    if (!g.disabled) { g.checked = boxes.length > 0 && on === boxes.length; g.indeterminate = on > 0 && on < boxes.length; }
  });
  const filter = () => { const q = (state.mcpQ[name] || '').toLowerCase().trim(); el.querySelectorAll('tr[data-q]').forEach(tr => tr.hidden = !!q && !tr.dataset.q.includes(q)); counts(); };
  const save = async (tools, on) => {
    try { const d = await post('api/mcp/read-only', { server: name, tools, on }); state.mcpData = d; Object.assign(x, d.servers.find(s => s.name === name) || {}); el.querySelector('[data-stat]').outerHTML = mcpStat(x); }
    catch (e) { toast(e.message); loadConnectors(); }
  };
  el.oninput = el.onchange = e => e.stopPropagation(); // these switches save at once: not part of the Settings form
  const q = el.querySelector('.mcp-q');
  if (q) q.oninput = () => { state.mcpQ[name] = q.value; filter(); };
  el.querySelectorAll('[data-tool]').forEach(b => b.onchange = () => { counts(); save([b.dataset.tool], b.checked); });
  el.querySelectorAll('[data-group]').forEach(g => g.onchange = () => {
    const boxes = [...g.closest('tbody').querySelectorAll('[data-tool]')].filter(b => shown(b.closest('tr')));
    boxes.forEach(b => b.checked = g.checked); counts(); save(boxes.map(b => b.dataset.tool), g.checked);
  });
  filter();
}
async function loadConnectors() { try { showConnectors(await api('api/mcp')); } catch {} loadSiteApis(); }
// Connectors learned from a site's API (1.37.0): what each calls, how it signs in, its key, Remove.
async function loadSiteApis(d) {
  try { d = d || await api('api/site-apis'); } catch { return; }
  $('#sapi').hidden = !d.apis.length;
  const auth = x => x.auth === 'cookies' ? t('Your login in the assistant\'s browser') : x.auth === 'none' ? t('No sign-in') : x.has_key ? t('Key saved') : t('Needs its key');
  $('#sapi-list').innerHTML = d.apis.map(x => `<details class="mcp-server sapi-item ${['header', 'query'].includes(x.auth) && !x.has_key ? 'bad' : ''}" data-sapi="${esc(x.name)}"><summary><div class="row">
      <b class="no-i18n">${esc(x.title)}</b><span class="chip no-i18n">${esc(x.host)}</span><span class="chip">${esc(auth(x))}</span>
      <span class="muted small">${esc(t('{n} tool(s)', { n: x.endpoints.length }))} · ${esc(t('{n} run without asking', { n: x.endpoints.filter(e => e.reads).length }))}</span></div></summary>
    <div class="mcp-body"><ul class="sapi-eps">${x.endpoints.map(e => `<li><code class="no-i18n">${esc(e.method)} ${esc(e.path)}</code> <span class="small no-i18n">${esc(e.description)}</span>${e.reads ? '' : ` <span class="chip">${esc(t('asks first'))}</span>`}</li>`).join('')}</ul>
    ${['header', 'query'].includes(x.auth) ? `<div class="row wrap"><label for="sapi-key-${esc(x.name)}">${esc(t('API key'))}</label><input id="sapi-key-${esc(x.name)}" type="password" autocomplete="new-password" data-sapikey placeholder="${esc(x.has_key ? t('unchanged') : '')}">
      <button type="button" class="btn small btn-primary" data-sapisave>${esc(t('Save the key'))}</button></div>${x.help ? `<p class="muted small no-i18n">${esc(x.help)}</p>` : ''}` : ''}
    ${x.auth === 'cookies' ? `<p class="muted small">${esc(t('It uses your login to this site in the assistant\'s browser. When it expires, the assistant tells you and asks you to log in again.'))}</p>` : ''}
    <div class="row"><span class="spacer"></span><button type="button" class="btn small danger" data-sapidel>${esc(t('Remove'))}</button></div></div></details>`).join('');
  $('#sapi-list').querySelectorAll('[data-sapi]').forEach(el => {
    const name = el.dataset.sapi;
    el.oninput = el.onchange = e => e.stopPropagation(); // saved by its own button: not part of the Settings form
    const save = el.querySelector('[data-sapisave]');
    if (save) save.onclick = async () => { try { await loadSiteApis(await post('api/site-apis/key', { name, key: el.querySelector('[data-sapikey]').value })); toast(t('Key saved.')); } catch (e) { toast(e.message); } };
    el.querySelector('[data-sapidel]').onclick = async () => {
      if (!confirm(t('Remove this connector? Its tools go with it.'))) return;
      try { await loadSiteApis(await post('api/site-apis/remove', { name })); } catch (e) { toast(e.message); }
    };
  });
}
const mcpAction = async (path, body) => {
  $('#mcp-state').textContent = 'Connecting… (local servers can take a minute the first time)';
  try { showConnectors(await post(path, body)); $('#mcp-state').textContent = 'Done. New tools are available from the next message.'; }
  catch (e) { $('#mcp-state').textContent = e.message; }
};
$('#mcp-save').onclick = () => mcpAction('api/mcp', { raw: $('#mcp-raw').value });

/** A connector from a .zip in the library: pick it, fill in what it reads (address, account…), install. */
async function connectorDialog(fileId) {
  const preset = window.connName || ''; window.connName = '';
  const d = $('#conn-dialog'), state = $('#conn-state');
  state.textContent = ''; $('#conn-go').disabled = false;
  const fill = async () => {
    const { packages } = await api('api/connectors/packages');
    $('#conn-file').innerHTML = packages.length ? packages.map(p => `<option value="${p.id}">${esc(joinPath(p.folder, p.name))}</option>`).join('')
      : `<option value="">${esc(t('None yet: give a GitHub address above, or put a .zip in /Connecteurs.'))}</option>`;
    return packages.length;
  };
  const any = await fill();
  if (fileId) $('#conn-file').value = String(fileId);
  let info = null;
  const inspect = async () => {
    if (!$('#conn-file').value) { $('#conn-info').textContent = ''; $('#conn-env').innerHTML = ''; $('#conn-go').disabled = true; return; }
    $('#conn-info').textContent = t('Reading the package…'); $('#conn-env').innerHTML = '';
    try {
      info = await api('api/connectors/inspect?file=' + $('#conn-file').value);
      $('#conn-name').value = preset || info.name;
      $('#conn-info').textContent = info.entry
        ? t('Starts with {cmd} {entry}', { cmd: info.runtime === 'python' ? 'python3' : 'node', entry: info.entry }) + (info.deps ? ' · ' + t('its dependencies will be installed') : '') + (info.installed ? ' · ' + t('already installed: this replaces it') : '')
        : info.build ? t('Will be built (npm run build) before it starts.') : t('No server file found in this package.');
      const secret = k => /PASS|SECRET|TOKEN|KEY/.test(k);
      $('#conn-env').innerHTML = info.env.length ? `<p class="muted small">${esc(t('Settings it reads (leave empty what you do not need):'))}</p>` + info.env.map(k => `<label for="conn-env-${k}">${esc(k)}</label>
        <input id="conn-env-${k}" data-k="${esc(k)}" ${secret(k) ? `type="password" autocomplete="new-password" placeholder="${esc(info.installed && info.values[k] === '' ? t('unchanged') : '')}"` : 'type="text"'} value="${esc(info.values[k] || '')}">`).join('') : '';
      $('#conn-go').disabled = !info.entry && !info.build;
    } catch (e) { $('#conn-info').textContent = e.message; $('#conn-go').disabled = true; }
  };
  $('#conn-file').onchange = inspect;
  $('#conn-gh').value = '';
  $('#conn-gh').onkeydown = e => { if (e.key === 'Enter') { e.preventDefault(); $('#conn-gh-go').click(); } }; // not the Install button
  $('#conn-gh-go').onclick = async () => {
    const url = $('#conn-gh').value.trim();
    if (!url) { $('#conn-gh').focus(); return; }
    $('#conn-gh-go').disabled = true; state.textContent = t('Fetching it from GitHub…');
    try {
      const r = await post('api/connectors/github', { url });
      await fill(); $('#conn-file').value = String(r.file);
      state.textContent = t('Saved in the library as {path}.', { path: joinPath('/Connecteurs', r.file_name) });
      await inspect();
    } catch (e) { state.textContent = e.message; }
    $('#conn-gh-go').disabled = false;
  };
  $('#conn-close').onclick = () => d.close();
  $('#conn-form').onsubmit = async e => {
    e.preventDefault();
    const env = {}; $('#conn-env').querySelectorAll('[data-k]').forEach(i => { env[i.dataset.k] = i.value; });
    $('#conn-go').disabled = true; state.textContent = t('Unpacking…');
    try {
      const r = await post('api/connectors/install', { file: +$('#conn-file').value, name: $('#conn-name').value.trim(), env });
      const poll = async () => {
        const s = await api('api/connectors/install');
        if (s.state === 'running') { state.textContent = t({ unpacked: 'Unpacked…', 'installing dependencies': 'Installing its dependencies (npm)…', 'installing the browser': 'Downloading the web browser it drives (about 100 MB, once)…', building: 'Building…', connecting: 'Starting it and listing its tools…' }[s.step] || 'Installing…'); setTimeout(poll, 2000); return; }
        if (s.state === 'done') { state.textContent = t('Ready: {n} tool(s) from “{name}”. The assistant can use them from the next message.', { n: s.tools, name: r.name }); loadConnectors(); }
        else { state.textContent = s.error || t('It did not work.'); $('#conn-go').disabled = false; loadConnectors(); }
      };
      setTimeout(poll, 1500);
    } catch (err) { state.textContent = err.message; $('#conn-go').disabled = false; }
  };
  d.showModal();
  if (any) await inspect(); else { $('#conn-info').textContent = ''; $('#conn-env').innerHTML = ''; $('#conn-go').disabled = true; $('#conn-gh').focus(); }
}
$('#conn-install').onclick = () => connectorDialog().catch(e => toast(e.message));
/**
 * "▶ Install" in the connector list (FAQ, or an answer): ?connector=<address>&name=<name>. A GitHub address
 * opens the install dialog and fetches it (the user then clicks Install); an online server is added after a confirmation.
 */
async function installFromLink(src, name, headers) {
  if (!/^https:\/\/[^\s/]+\.[^\s/]+/i.test(src || '')) { toast(t('Not a connector address: {src}', { src: src || '' })); return; }
  if (/^https:\/\/(www\.)?github\.com\//i.test(src)) {
    await connectorDialog();
    // filled in, not fetched: the person presses the button after reading the address (audit S14)
    $('#conn-gh').value = src; $('#conn-gh-go').focus();
    toast(t('Check the address, then press the button to download it.'));
    return;
  }
  name = (name || new URL(src).hostname.replace(/^(www|mcp|api)\./, '').split('.')[0]).toLowerCase().replace(/[^a-z0-9_-]+/g, '-').replace(/^-+|-+$/g, '') || 'connector';
  const d = JSON.parse((await api('api/mcp')).raw); d.mcpServers ||= {};
  if (Object.values(d.mcpServers).some(x => x && x.url === src)) { toast(t('This connector is already there.')); showMcpCard(); return; }
  if (!confirm(t('Add the online connector “{name}” ({url})? Talixio will connect to it and list its tools.', { name, url: src }))) return;
  for (let i = 2, base = name; d.mcpServers[name]; i++) name = base + '-' + i;
  d.mcpServers[name] = { url: src, ...(headers?.length ? { headers: Object.fromEntries(headers.map(h => [h, ''])) } : {}) };
  toast(t('Connecting to {name}…', { name }));
  const r = await post('api/mcp', { raw: JSON.stringify(d, null, 2) });
  showConnectors(r);
  const srv = r.servers.find(x => x.name === name);
  toast(srv?.auth === 'needed' ? t('“{name}” is added: sign in to it in Settings → Connectors.', { name })
    : srv?.error ? srv.error : t('Ready: {n} tool(s) from “{name}”. The assistant can use them from the next message.', { n: srv?.tools.length || 0, name }));
  showMcpCard();
}
const STORE_RANGES = [['a', 'c'], ['d', 'f'], ['g', 'i'], ['j', 'l'], ['m', 'o'], ['p', 'r'], ['s', 'u'], ['v', 'z']];
const storeLetter = n => (fold(n).replace(/[^a-z0-9]/g, '')[0] || '#');
/** Settings → Connectors: the store catalog — connectors (MCP) and apps, with tabs, a category and an A–Z filter. */
async function storeConnectors() {
  const box = $('#store-conn');
  if (!box) return;
  const head = `<h4>${esc(t('From the store'))}</h4>`;
  let st;
  try { st = await api('api/store'); } catch (e) { box.innerHTML = head + `<p class="muted small error">${esc(t('The store could not be loaded: {err}', { err: e.message || 'error' }))}</p>`; box.hidden = false; return; }
  if (!st?.available) { box.innerHTML = head + storeOff(st); box.hidden = false; return; }
  try { renderStore(box, st); }
  catch (e) { box.innerHTML = head + `<p class="muted small error">${esc(t('The catalog could not be shown: {err}', { err: e.message || 'error' }))}</p>`; box.hidden = false; }
}
function renderStore(box, st) {
  const mine = (state.mcpData?.servers || []).map(x => x.name);
  const sent = (st.outbox || []).filter(x => x.kind === 'connector');
  st.connectors = Array.isArray(st.connectors) ? st.connectors : [];
  st.apps = Array.isArray(st.apps) ? st.apps : [];
  const cats = [...new Set(st.connectors.map(c => c.category || 'Other'))]; // themes, in the FAQ's order
  const hasApps = st.apps.length > 0;
  const long = st.connectors.length > 8 || hasApps;
  const connItem = c => `<div class="row wrap store-item" data-id="${esc(c.id)}" data-cat="${esc(c.category || 'Other')}" data-name="${esc(c.name)}"><b class="no-i18n">${esc(c.name)}</b>
      <span class="muted small no-i18n">${esc(c.description || c.github || c.url)}</span><span class="spacer"></span>
      ${c.installed ? `<span class="pill on">${esc(t('Installed'))}</span><button type="button" class="btn small btn-quiet" data-conn-remove="${esc(c.installed)}">${esc(t('Uninstall'))}</button>`
        : `<button type="button" class="btn small" data-conn-install>${esc(t('Install'))}</button>`}</div>`;
  const appItem = a => `<div class="row wrap store-item" data-aid="${esc(a.id)}" data-name="${esc(a.name)}"><b class="no-i18n">${esc(a.icon || '🧩')} ${esc(a.name)}</b>
      <span class="muted small no-i18n">${esc(a.description || '')}</span><span class="spacer"></span>
      ${a.installed ? `<a class="btn small btn-quiet" href="#apps/${esc(a.installed)}">${esc(t('Open'))}</a>${a.update ? `<button type="button" class="btn small" data-app-install>${esc(t('Update'))}</button>` : ''}`
        : `<button type="button" class="btn small" data-app-install>${esc(t('Install'))}</button>`}</div>`;
  const rangeRow = id => `<div class="tabs alpha" id="${id}"><button type="button" class="tab" data-range="all">${esc(t('All'))}</button>`
    + STORE_RANGES.map(r => `<button type="button" class="tab" data-range="${r[0]}${r[1]}">${r[0].toUpperCase()}–${r[1].toUpperCase()}</button>`).join('') + '</div>';
  box.innerHTML = `<h4>${esc(t('From the store'))}</h4>`
    + (hasApps ? `<div class="tabs" role="tablist" id="store-kind"><button type="button" class="tab" role="tab" data-kind="connectors">${esc(t('Connectors'))}</button><button type="button" class="tab" role="tab" data-kind="apps">${esc(t('Apps'))}</button></div>` : '')
    + (long ? `<input type="search" id="store-conn-filter" placeholder="${esc(t('Search the store'))}">` : '')
    + (cats.length > 1 ? `<div class="tabs" role="tablist" id="store-conn-tabs">${cats.map(k => `<button type="button" class="tab" role="tab" data-cat="${esc(k)}">${esc(t(k))}</button>`).join('')}</div>` : '')
    + (long ? rangeRow('store-alpha') : '')
    + `<div id="store-conn-list">` + (st.connectors.length ? st.connectors.map(connItem).join('')
      : `<p class="muted small">${esc(t('The store has no connector yet. The connectors listed in the FAQ arrive once the server is updated.'))}</p>`) + '</div>'
    + (hasApps ? `<div id="store-apps-list" hidden>${st.apps.map(appItem).join('')}</div>` : '')
    + (mine.length ? `<p class="muted small">${esc(t('Share one of your connectors with everyone on this server (the admin reviews it first):'))}</p><form class="row wrap" id="store-conn-send"><select id="store-conn-pick" aria-label="${esc(t('Connector'))}">${mine.map(n => `<option class="no-i18n">${esc(n)}</option>`).join('')}</select>
        <input id="store-conn-note" placeholder="${esc(t('A word for the admin (optional)'))}" maxlength="500"><button class="btn small">${esc(t('Send for review'))}</button></form>
        <p class="muted small">${esc(t('Shares how to install it (its GitHub repository or address), never your keys or header values.'))}</p>` : '')
    + sent.map(x => `<p class="small muted"><span class="no-i18n">${esc(x.name)}</span>: ${esc(storeStatus(x))}</p>`).join('');
  box.hidden = false;
  box.querySelectorAll('[data-conn-install]').forEach(b => b.onclick = () => {
    const c = st.connectors.find(x => x.id === b.closest('[data-id]').dataset.id);
    installFromLink(c.github || c.url, c.name, c.headers).catch(e => toast(e.message));
  });
  box.querySelectorAll('[data-conn-remove]').forEach(b => b.onclick = async () => {
    if (!confirm(t('Uninstall the connector “{name}”? Apps and the assistant lose its tools.', { name: b.dataset.connRemove }))) return;
    try { showConnectors(await post('api/mcp/remove', { server: b.dataset.connRemove })); } catch (e) { toast(e.message); }
  });
  box.querySelectorAll('[data-app-install]').forEach(b => b.onclick = async () => {
    try { const { app } = await post('api/store/install?space=' + (state.space || 0), { id: b.closest('[data-aid]').dataset.aid }); location.hash = '#apps/' + app.id; }
    catch (e) { toast(e.message); }
  });
  const q = $('#store-conn-filter'), kindTabs = $('#store-kind'), catTabs = $('#store-conn-tabs'), alpha = $('#store-alpha');
  let kind = 'connectors', cat, range = 'all';
  try { cat = localStorage.getItem('storeTab'); if (hasApps) kind = localStorage.getItem('storeKind') || 'connectors'; } catch {}
  if (!cats.includes(cat)) cat = cats[0];
  const show = () => {
    const v = q ? fold(q.value.trim()) : '';
    const apps = kind === 'apps';
    $('#store-conn-list').hidden = apps;
    const appsList = $('#store-apps-list'); if (appsList) appsList.hidden = !apps;
    if (catTabs) catTabs.hidden = apps || !!v; // categories only apply to connectors, and a search spans all
    kindTabs?.querySelectorAll('.tab').forEach(b => b.setAttribute('aria-selected', String(b.dataset.kind === kind)));
    catTabs?.querySelectorAll('.tab').forEach(b => b.setAttribute('aria-selected', String(b.dataset.cat === cat)));
    alpha?.querySelectorAll('.tab').forEach(b => b.setAttribute('aria-selected', String(b.dataset.range === range)));
    const [lo, hi] = range === 'all' ? ['', ''] : [range[0], range[1]];
    const rangeOk = n => range === 'all' || (storeLetter(n) >= lo && storeLetter(n) <= hi);
    (apps ? (appsList?.querySelectorAll('.store-item') || []) : $('#store-conn-list').querySelectorAll('.store-item')).forEach(r => {
      const name = r.dataset.name || '';
      r.hidden = v ? !fold(r.textContent).includes(v) : (!rangeOk(name) || (!apps && catTabs && r.dataset.cat !== cat));
    });
  };
  kindTabs?.querySelectorAll('.tab').forEach(b => b.onclick = () => { kind = b.dataset.kind; try { localStorage.setItem('storeKind', kind); } catch {} show(); });
  catTabs?.querySelectorAll('.tab').forEach(b => b.onclick = () => { cat = b.dataset.cat; try { localStorage.setItem('storeTab', cat); } catch {} show(); });
  alpha?.querySelectorAll('.tab').forEach(b => b.onclick = () => { range = b.dataset.range; show(); });
  if (q) q.oninput = show;
  show();
  const f = $('#store-conn-send');
  if (f) f.onsubmit = async e => {
    e.preventDefault();
    try { await post('api/store/submit', { connector: $('#store-conn-pick').value, note: $('#store-conn-note').value }); toast(t('Sent: the admin reviews it, then it shows in everyone’s store.')); storeConnectors(); }
    catch (err) { toast(err.message); }
  };
}
function showMcpCard() { location.hash = '#settings'; setTimeout(() => { showSection('accounts'); sectionTabs('accounts', 'mcp-card'); $('#mcp-card').scrollIntoView({ block: 'center' }); }, 600); }
document.addEventListener('click', e => {
  const a = e.target.closest('a.connector');
  if (!a || a.closest('[contenteditable=true]')) return;
  e.preventDefault();
  const q = new URL(a.getAttribute('href'), location.href).searchParams;
  installFromLink(q.get('connector'), q.get('name'), (q.get('headers') || '').split(',').filter(Boolean)).catch(err => toast(err.message));
});
$('#viewer-connector').onclick = () => connectorDialog(lib.file.id).catch(e => toast(e.message));
$('#viewer-contribute').onclick = async () => {
  const b = $('#viewer-contribute'); b.disabled = true;
  try {
    const r = await post(`api/files/${lib.file.id}/contribute`, {});
    moreActions(false);
    toast(t('Sent “{name}” to the company knowledge base for review.', { name: r.name }));
  } catch (e) { toast(e.message); }
  b.disabled = false;
};
$('#viewer-script').onclick = async () => {
  const b = $('#viewer-script'); b.disabled = true;
  try {
    const r = await post(`api/files/${lib.file.id}/as-script`);
    moreActions(false);
    // stays in the viewer (a toast is easy to miss): what happened, where it is, a way there
    $('#viewer-notice')?.remove();
    $('#viewer-body').insertAdjacentHTML('afterbegin', `<div id="viewer-notice" class="viewer-notice" role="status">✓ ${esc(t(r.replaced ? 'Script {name} updated' : 'Script {name} added', { name: r.name }))}
      — ${esc(r.enabled ? t('in Memory › Scripts. The assistant can now run it.') : t('in Memory › Scripts.') + ' ' + t('(it runs once the sandbox is on: install.sh --with-shell)'))}
      <button class="btn small" type="button">${esc(t('Show the script'))}</button></div>`);
    $('#viewer-notice button').onclick = () => showScript(r.name);
  } catch (e) { toast(e.message); }
  b.disabled = false;
};
/** Memory › Scripts, with that script open. */
function showScript(name) {
  closeViewer(); state.memSection = 'scripts';
  if (location.hash.split('/')[0] === '#memory') showMemSection('scripts'); else location.hash = '#memory/scripts';
  let tries = 0;
  const open = () => {
    const h = [...document.querySelectorAll('#scripts .skill h4')].find(x => x.textContent === name);
    if (!h) { if (++tries < 20) setTimeout(open, 150); return; }
    h.closest('.skill').querySelector('[data-a=edit]').click();
    $('#script-edit').scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  };
  open();
}
$('#mcp-refresh').onclick = () => mcpAction('api/mcp/refresh');
$('#shell-test').onclick = async () => {
  const b = $('#shell-test'); b.disabled = true;
  try { const r = await post('api/shell/check'); toast(r.ok ? 'Sandbox works: ' + r.text.split('\n').pop() : r.text); } catch (e) { toast(e.message); }
  b.disabled = false;
};

// ---- two-step sign-in ----
async function loadSecurity() {
  try { showTotp((await api('api/security')).totp); } catch { /* shown elsewhere */ }
}
function showTotp(on) {
  setInfo('totp', !!on);
  $('#totp-badge').textContent = on ? '· on' : '· off';
  $('#totp-off').hidden = on; $('#totp-disable').hidden = !on; $('#totp-enable').hidden = true;
}
function loadScript(src) {
  return new Promise((ok, ko) => {
    if (document.querySelector(`script[src="${src}"]`)) return ok();
    const s = document.createElement('script'); s.src = src; s.onload = ok; s.onerror = ko; document.head.append(s);
  });
}
$('#totp-setup').onclick = async () => {
  try {
    const d = await post('api/security/totp/setup');
    $('#totp-secret').textContent = d.secret.replace(/(.{4})/g, '$1 ').trim();
    $('#totp-link').href = d.uri;
    $('#totp-off').hidden = true; $('#totp-enable').hidden = false; $('#totp-state').textContent = '';
    try {
      await loadScript('vendor/qrcode.js');
      const qr = qrcode(0, 'M'); qr.addData(d.uri); qr.make();
      $('#totp-qr').innerHTML = qr.createSvgTag({ cellSize: 4, margin: 4, scalable: true });
    } catch { $('#totp-qr').textContent = ''; }
    $('#totp-code').focus();
  } catch (e) { toast(e.message); }
};
$('#totp-enable').onsubmit = async e => {
  e.preventDefault();
  try { await post('api/security/totp/enable', { code: $('#totp-code').value, password: $('#totp-pw').value }); $('#totp-code').value = $('#totp-pw').value = ''; showTotp(true); toast('Two-step sign-in is on.'); }
  catch (err) { $('#totp-state').textContent = err.message; }
};
$('#totp-disable').onsubmit = async e => {
  e.preventDefault();
  try { await post('api/security/totp/disable', { password: $('#totp-dis-pw').value, code: $('#totp-dis-code').value }); $('#totp-dis-pw').value = $('#totp-dis-code').value = ''; showTotp(false); toast('Two-step sign-in is off.'); }
  catch (err) { $('#totp-dis-state').textContent = err.message; }
};

// ---- devices (1.102.0): where you are signed in, each one signed out on its own; a phone paired by QR code ----
function signedDeviceName(d) {
  return d && d.browser && d.os ? t('{browser} on {os}', { browser: d.browser, os: d.os }) : d && (d.browser || d.os) ? (d.browser || d.os) : t('Unknown device');
}
function deviceVia(d, all) {
  if (d.via === 'pair') { const by = all.find(x => x.id === d.by); return by ? t('paired from {name}', { name: signedDeviceName(by) }) : t('paired from another device'); }
  if (d.via === 'link') { const a = (state.assistants || []).find(x => x.id === d.by); return t('opened from {name}', { name: a ? a.name || a.id : d.by }); }
  if (d.via === 'earlier') return t('signed in before this list existed');
  if (d.via === 'passkey') return t('signed in with a passkey');
  return t('signed in with the password');
}
async function loadDevices() {
  let r; try { r = await api('api/devices'); } catch { return; }
  const list = r.devices || [], box = $('#device-list');
  box.innerHTML = list.map(d => `<li class="device${d.id === r.current ? ' current' : ''}">
    ${icon(['Android', 'iPhone', 'iPad'].includes(d.os) ? 'smartphone' : 'monitor')}
    <div class="device-main"><b class="no-i18n">${esc(signedDeviceName(d))}</b>${d.id === r.current ? ` <span class="muted small">· ${esc(t('this device'))}</span>` : ''}
      <div class="muted small">${esc(deviceVia(d, list))} · ${esc(t('last active {when}', { when: pilotAgo(d.last) }))}</div></div>
    ${d.id === r.current ? '' : `<button class="btn small btn-quiet danger" type="button" data-revoke="${esc(d.id)}">${esc(t('Sign out'))}</button>`}</li>`).join('');
  box.querySelectorAll('[data-revoke]').forEach(b => b.onclick = async () => {
    const d = list.find(x => x.id === b.dataset.revoke);
    if (!confirm(t('Sign out {name}? It will ask for the password again.', { name: signedDeviceName(d) }))) return;
    try { await post(`api/devices/${encodeURIComponent(b.dataset.revoke)}/revoke`); toast(t('Signed out.')); } catch (e) { toast(e.message); }
    loadDevices();
  });
  $('#devices-others').hidden = list.length < 2;
}
$('#devices-others').onclick = async () => {
  if (!confirm(t('Sign out every device but this one? They will ask for the password again.'))) return;
  try { const r = await post('api/devices/revoke-others'); toast(t('{n} devices signed out.', { n: r.count })); } catch (e) { toast(e.message); }
  loadDevices();
};
const pairing = { timer: 0 };
function pairStop() { clearInterval(pairing.timer); pairing.timer = 0; }
$('#pair-start').onclick = async () => {
  pairStop();
  let p; try { p = await post('api/devices/pair'); } catch (e) { toast(e.message); return; }
  const url = new URL('./#pair=' + p.token, document.baseURI).href; // the hash never reaches a server log nor a Referer
  try {
    await loadScript('vendor/qrcode.js');
    const qr = qrcode(0, 'M'); qr.addData(url); qr.make();
    $('#pair-qr').innerHTML = qr.createSvgTag({ cellSize: 4, margin: 4, scalable: true });
  } catch { $('#pair-qr').textContent = url; }
  // 1.205.0: the same code for a PC's talia-pc (Talia's ears on Windows), as a command to paste
  $('#pair-cmd').textContent = `talia-pc pair ${new URL('./', document.baseURI).href.replace(/\/$/, '')} ${p.token}`;
  $('#pair-cmd-copy').onclick = () => navigator.clipboard?.writeText($('#pair-cmd').textContent).then(() => toast(t('Copied')), () => {});
  $('#pair-qr').hidden = $('#pair-howto').hidden = $('#pair-pc').hidden = $('#pair-cmd-row').hidden = false; $('#pair-box').hidden = false; $('#pair-start').textContent = t('Show a new code');
  const state_ = $('#pair-state');
  const tick = async () => {
    const left = Math.max(0, p.expires - Math.floor(Date.now() / 1000));
    let s; try { s = await api('api/devices/pair/' + p.id); } catch { return; }
    if (s.state === 'done') {
      pairStop(); $('#pair-qr').hidden = $('#pair-howto').hidden = $('#pair-pc').hidden = $('#pair-cmd-row').hidden = true;
      state_.textContent = t('{name} is connected.', { name: signedDeviceName(s.device) }); loadDevices();
    } else if (s.state === 'expired' || left === 0) {
      pairStop(); $('#pair-qr').hidden = $('#pair-howto').hidden = $('#pair-pc').hidden = $('#pair-cmd-row').hidden = true; state_.textContent = t('The code expired. Show a new one.');
    } else state_.textContent = t('Waiting for the phone… {n} s left', { n: left });
  };
  state_.textContent = ''; tick(); pairing.timer = setInterval(tick, 2000);
};
$('#pair-cancel').onclick = () => { pairStop(); $('#pair-box').hidden = true; $('#pair-qr').innerHTML = ''; $('#pair-start').textContent = t('Connect a phone'); };
window.addEventListener('hashchange', () => { if (!location.hash.startsWith('#settings')) $('#pair-cancel').click(); });

// ---- passkeys (1.108.0): the fingerprint or face instead of the password; created here, used on the sign-in page ----
const pk = {
  ok: () => !!window.PublicKeyCredential && !!navigator.credentials?.create,
  b64: buf => btoa(String.fromCharCode(...new Uint8Array(buf))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''),
  bin: s => Uint8Array.from(atob(String(s).replace(/-/g, '+').replace(/_/g, '/')), c => c.charCodeAt(0)),
  // this device's own passkey (its id), remembered here so that the sign-in page offers it first
  mine: () => { try { return localStorage.getItem(LSK + 'talixio.passkey') || ''; } catch { return ''; } },
  keep: id => { try { if (id) localStorage.setItem(LSK + 'talixio.passkey', id); else localStorage.removeItem(LSK + 'talixio.passkey'); } catch {} },
};
/** The browser's words for a passkey prompt that did not finish: said plainly, nothing when the person closed it. */
function passkeyError(e) {
  if (e?.name === 'NotAllowedError' || e?.name === 'AbortError') return '';
  if (e?.name === 'InvalidStateError') return t('This device already has a passkey for this assistant.');
  if (e?.name === 'SecurityError') return t('Passkeys need the app opened at its name over HTTPS.');
  return e?.message || String(e);
}
async function passkeyCreate() {
  const o = await post('api/passkeys/options');
  const publicKey = { ...o, challenge: pk.bin(o.challenge), user: { ...o.user, id: pk.bin(o.user.id) },
    excludeCredentials: (o.excludeCredentials || []).map(c => ({ ...c, id: pk.bin(c.id) })) };
  const c = await navigator.credentials.create({ publicKey });
  const r = await post('api/passkeys', { id: c.id, clientDataJSON: pk.b64(c.response.clientDataJSON), attestationObject: pk.b64(c.response.attestationObject) });
  pk.keep(r.id);
  return r;
}
async function loadPasskeys() {
  const box = $('#passkey-list'), st = $('#passkey-state'); if (!box) return;
  let r; try { r = await api('api/passkeys'); } catch { return; }
  const list = r.passkeys || [];
  if (pk.mine() && !list.some(p => p.id === pk.mine())) pk.keep(''); // deleted, or gone with a password change
  $('#passkey-add').hidden = !pk.ok() || !r.rp;
  st.textContent = !pk.ok() ? t('This browser cannot create passkeys.') : !r.rp ? t('Passkeys need the app opened at its name over HTTPS.') : list.length ? '' : t('No passkey yet.');
  box.innerHTML = list.map(p => `<li class="device${p.id === pk.mine() ? ' current' : ''}">${icon('key-round')}
    <div class="device-main"><b class="no-i18n">${esc(signedDeviceName(p))}</b>${p.id === pk.mine() ? ` <span class="muted small">· ${esc(t('this device'))}</span>` : ''}
      <div class="muted small">${esc(t('created {when}', { when: pilotAgo(p.created) }))} · ${esc(p.last ? t('last used {when}', { when: pilotAgo(p.last) }) : t('never used'))}</div></div>
    <button class="btn small btn-quiet danger" type="button" data-pk-del="${esc(p.id)}">${esc(t('Delete'))}</button></li>`).join('');
  box.querySelectorAll('[data-pk-del]').forEach(b => b.onclick = async () => {
    const p = list.find(x => x.id === b.dataset.pkDel);
    if (!confirm(t('Delete the passkey of {name}? That device will ask for the password again.', { name: signedDeviceName(p) }))) return;
    try { await post(`api/passkeys/${encodeURIComponent(p.id)}/delete`); if (p.id === pk.mine()) pk.keep(''); toast(t('Passkey deleted.')); } catch (e) { toast(e.message); }
    loadPasskeys();
  });
}
$('#passkey-add').onclick = async () => {
  const b = $('#passkey-add'); b.disabled = true;
  try { await passkeyCreate(); toast(t('Passkey created: next time, sign in with your fingerprint or face.')); }
  catch (e) { const m = passkeyError(e); if (m) toast(m); }
  finally { b.disabled = false; loadPasskeys(); }
};
/** After signing in with the password on a device that can check a fingerprint or face: offer a passkey, once. */
async function offerPasskey() {
  if (!pk.ok() || pk.mine()) return;
  try { if (localStorage.getItem(LSK + 'talixio.passkey.offered')) return; localStorage.setItem(LSK + 'talixio.passkey.offered', '1'); } catch { return; }
  try { if (!await PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable()) return; } catch { return; }
  banner(t('Sign in with your fingerprint or face next time?'), t('Create a passkey'), async () => {
    banner('');
    try { await passkeyCreate(); toast(t('Passkey created: next time, sign in with your fingerprint or face.')); } catch (e) { const m = passkeyError(e); if (m) toast(m); }
  });
}
/** The sign-in page: « Sign in with a passkey » first when this device has one. */
function renderLoginPasskey() {
  const on = pk.ok() && !!pk.mine();
  $('#passkey-go').hidden = $('#passkey-or').hidden = !on;
  $('#login-form button[type=submit]').classList.toggle('btn-primary', !on);
  if (on && !$('#passkey-go').querySelector('.i')) $('#passkey-go').insertAdjacentHTML('afterbegin', icon('key-round'));
}
$('#passkey-go').onclick = async () => {
  $('#login-error').textContent = '';
  const btn = $('#passkey-go'); btn.disabled = true;
  try {
    const o = await post('api/passkey/options');
    const publicKey = { ...o, challenge: pk.bin(o.challenge), allowCredentials: (o.allowCredentials || []).map(c => ({ ...c, id: pk.bin(c.id) })) };
    const c = await navigator.credentials.get({ publicKey });
    const r = await post('api/passkey/login', { id: c.id, clientDataJSON: pk.b64(c.response.clientDataJSON),
      authenticatorData: pk.b64(c.response.authenticatorData), signature: pk.b64(c.response.signature) });
    await signedInNow(r);
  } catch (e) {
    if (e.status === 404) { pk.keep(''); renderLoginPasskey(); $('#password').focus(); } // none here any more: the password
    $('#login-error').textContent = e.status ? e.message : passkeyError(e);
  } finally { btn.disabled = false; }
};

// ---- network drive (WebDAV) ----
async function loadDav() {
  try { showDav(await api('api/dav')); } catch { /* shown elsewhere */ }
}
function showDav(d) {
  $('#dav-url').textContent = location.origin + location.pathname.replace(/\/[^/]*$/, '') + '/dav/'; // the address this page is open on always works
  $('#dav-user').textContent = d.user;
  $('#dav-mode').value = d.mode;
  $('#dav-mode').disabled = !d.password;
  $('#dav-blocked').hidden = !d.blocked;
  $('#dav-badge').textContent = '· ' + window.t(d.mode === 'off' ? 'off' : d.mode === 'read' ? 'read only' : 'read and write');
}
$('#dav-unblock').onclick = async () => {
  try { showDav(await post('api/dav/unblock', {})); toast('Devices can sign in to the drive again.'); } catch (e) { toast(e.message); }
};
$('#dav-copy').onclick = () => copyText($('#dav-url').textContent);
$('#dav-secret-copy').onclick = () => copyText($('#dav-secret').textContent);
$('#dav-mode').onchange = async () => {
  try { showDav(await post('api/dav', { mode: $('#dav-mode').value })); } catch (e) { toast(e.message); loadDav(); }
};
$('#dav-pw').onsubmit = async e => {
  e.preventDefault();
  try {
    $('#dav-new').hidden = true; $('#dav-state').textContent = '';
    const d = await post('api/dav/password', { current: $('#dav-current').value });
    $('#dav-current').value = ''; $('#dav-state').textContent = '';
    $('#dav-secret').textContent = d.password; $('#dav-new').hidden = false;
    showDav(d);
  } catch (err) { $('#dav-state').textContent = err.message; }
};

// ---- Europe only (a European AI provider for everything) ----
async function loadEu() {
  try { showEu(await api('api/sovereign')); } catch { /* shown elsewhere */ }
}
function showEu(d) {
  state.eu = d;
  const sel = $('#eu-service');
  if (!sel.options.length) sel.innerHTML = d.services.map(s => `<option value="${esc(s.id)}">${esc(window.t(s.name))} (${esc(window.t(s.country))})</option>`).join('');
  sel.value = d.service; $('#eu-url').value = d.url || '';
  $('#eu-only').checked = d.active || d.locked ? d.only : true;
  $('#eu-only').disabled = !!d.locked; $('#eu-only').title = d.locked ? t('Set by your administrator') : ''; // 1.72.0
  $('#eu-badge').textContent = d.active ? '· ' + window.t(d.only ? 'on, locked' : 'on') : '';
  $('#eu-badge').className = d.active ? 'ok small' : 'muted small';
  const out = $('#eu-outside');
  out.innerHTML = d.outside.length
    ? `<p class="small"><b>${esc(window.t('Still outside Europe'))}</b></p><ul class="small">` + d.outside.map(o => `<li><a href="${esc(o.href)}">${esc(o.name.startsWith('Connector ') ? window.t('Connector') + ' ' + o.name.slice(10) : window.t(o.name))}</a> — <span class="muted">${esc(window.t(o.why))}</span></li>`).join('') + '</ul>'
    : (d.active ? `<p class="small ok">${esc(window.t('Nothing else leaves Europe.'))}</p>` : '');
  const on = d.on_server || [];
  $('#eu-light-row').hidden = !on.length;
  $('#eu-light-text').textContent = on.length === 2 ? t('Also move search by meaning and transcription from this server to the provider (a smaller server is enough)')
    : on[0] === 'embeddings' ? t('Also move search by meaning from this server (Ollama) to the provider (a smaller server is enough)')
    : t('Also move transcription from this server to the provider (a smaller server is enough)');
  const st = $('#eu-stamp'), svc = d.services.find(s => s.id === d.service);
  st.hidden = !d.active;
  st.classList.toggle('partial', d.outside.length > 0);
  st.textContent = d.outside.length ? t('Europe: {n} outside', { n: d.outside.length }) : '★ ' + t('100% Europe · GDPR');
  st.title = d.outside.length ? d.outside.map(o => o.name).join(', ')
    : t('Everything stays in Europe: {provider}, under the GDPR.', { provider: svc ? `${window.t(svc.name)} (${window.t(svc.country)})` : '' }) + (d.only ? ' ' + t('Locked: nothing can be sent outside Europe.') : '');
  euService(); euFields();
  mbSyncLock(); // the model table's Europe lock mirrors this real server lock
}
/** Reflect the server-side Europe lock (state.eu.only) in the Models tab's lock toggle. */
function mbSyncLock() {
  if (!state.mb) return;
  const only = !!state.eu?.only; state.mb.lock = only;
  const cb = $('#mb-lock-cb'); if (!cb) return;
  cb.checked = only; cb.disabled = !!state.eu?.locked; cb.title = state.eu?.locked ? t('Set by your administrator') : ''; // 1.72.0
  $('#mb-lock')?.classList.toggle('on', only); $('#mb-lock')?.classList.toggle('off', !only);
  if (only && state.mb.ftl < 5) { state.mb.ftl = 5; const f = $('#mb-ftl'); if (f) f.value = '5'; }
  if (state.mb.cat) mbRenderRows();
}
function euService() {
  const s = (state.eu?.services || []).find(x => x.id === $('#eu-service').value); if (!s) return;
  $('#eu-about').textContent = window.t(s.about) + (s.note ? ' ' + window.t(s.note) : '');
  $('#eu-keys').href = s.keys; $('#eu-terms').href = s.terms;
  $('#eu-url-row').hidden = s.id !== 'infomaniak' && !$('#eu-url').value;
  const saved = state.eu.has_key && s.id === state.eu.service;
  $('#eu-key').placeholder = window.t(saved ? 'saved (leave empty to keep it)' : s.key ? 'API key' : 'API key (optional to try it)');
  euTiers();
}
// the model behind each tier with its price, and what a message costs: from the last test, the live settings, or the usual picks
const EU_MSG = { in: 20000, out: 1000, perMonth: 900 }; // a message with its context and tools; 30 a day
function euTiers() {
  const d = state.eu, id = $('#eu-service').value, s = (d?.services || []).find(x => x.id === id); if (!s) return;
  const tested = state.euTest?.service === id ? state.euTest : null;
  const tiers = tested?.tiers || (d.active && id === d.service && Object.keys(d.tiers).length ? d.tiers : s.fallback || {});
  const prices = { ...(d.prices || {}), ...(tested?.prices || {}) };
  const usd = v => v == null ? '?' : usdf(v, v < 0.01 ? 4 : v < 1 ? 3 : 2);
  const rows = ['fast', 'standard', 'deep'].filter(k => tiers[k]).map(k => {
    const p = prices[tiers[k]], msg = p ? (EU_MSG.in * p[0] + EU_MSG.out * p[1]) / 1e6 : null;
    return `<tr><td>${esc(window.t(k))}</td><td><code>${esc(tiers[k])}</code></td><td>${p ? usd(p[0]) : '?'}</td><td>${p ? usd(p[1]) : '?'}</td><td>${usd(msg)}</td><td>${msg == null ? '?' : usd(msg * EU_MSG.perMonth)}</td></tr>`;
  });
  $('#eu-tiers').innerHTML = rows.length ? `<table class="eu-prices"><thead><tr><th>${esc(t('Level'))}</th><th>${esc(t('Model'))}</th><th>${esc(t('Input'))}</th><th>${esc(t('Output'))}</th><th>${esc(t('A message'))}</th><th>${esc(t('A month'))}</th></tr></thead><tbody>${rows.join('')}</tbody></table>`
    + `<span class="muted">${esc(t('Price per million tokens. A message here: about 20,000 tokens read (instructions, history, tools) and 1,000 written; a month: 30 messages a day. Approximate list prices: check the provider\'s page.'))}`
    + (tested || (d.active && id === d.service) ? '' : ' ' + esc(t('The usual models: "Test" shows the ones your key gets.'))) + '</span>' : '';
}
$('#eu-service').onchange = euService;
const euBody = () => ({ service: $('#eu-service').value, key: $('#eu-key').value.trim(), url: $('#eu-url').value.trim(), only: $('#eu-only').checked, light: !$('#eu-light-row').hidden && $('#eu-light').checked });
$('#eu-test').onclick = async () => {
  const st = $('#eu-state'); st.className = 'muted small'; st.textContent = window.t('Checking…');
  try {
    const r = await post('api/sovereign/test', euBody());
    state.euTest = { ...r, service: $('#eu-service').value }; euTiers();
    st.className = 'ok small';
    st.textContent = window.t('It works: {n} models.').replace('{n}', r.models);
  } catch (e) { st.className = 'bad small'; st.textContent = e.message; }
};
$('#eu-form').onsubmit = async e => {
  e.preventDefault();
  const st = $('#eu-state'), b = $('#eu-apply'); st.className = 'muted small'; st.textContent = window.t('Checking…'); b.disabled = true;
  try {
    const r = await post('api/sovereign/apply', euBody());
    $('#eu-key').value = ''; st.className = 'ok small'; st.textContent = window.t('Done: everything the assistant sends to an AI now stays in Europe.');
    showEu(r);
    renderGroups((await api('api/settings')).groups);
    refreshStatus().then(setHealth);
  } catch (err) { st.className = 'bad small'; st.textContent = err.message; }
  finally { b.disabled = false; }
};

// ---- AI accounts: another provider or subscription for some spaces ----
async function loadAccCard() {
  let d; try { d = await api('api/accounts'); } catch { return; }
  if (!state.spaces.length) await loadSpaces();
  state.acc = d; state.aiAccounts = d.accounts;
  const sel = $('#acc-service');
  if (!sel.options.length) sel.innerHTML = d.services.map(s => `<option value="${esc(s.id)}">${esc(window.t(s.name))} (${esc(window.t(s.country))})</option>`).join('');
  $('#acc-badge').textContent = d.accounts.length ? '· ' + d.accounts.length : '';
  const spaceName = id => id === 0 ? t('General') : (state.spaces.find(x => x.id === id)?.name || '#' + id);
  $('#acc-list').innerHTML = d.accounts.map(a => `<div class="acc-row"><span class="acc-name no-i18n">${esc(a.name)}</span><span class="muted small">${esc(t(a.label))}</span>
    <span class="muted small no-i18n">${a.spaces.length ? esc(t('Used by: {spaces}', { spaces: a.spaces.map(spaceName).join(', ') })) : esc(t('No space uses it yet.'))}</span>
    <span class="spacer"></span><button class="btn btn-quiet" type="button" data-acc="${esc(a.id)}">${esc(t('Edit'))}</button></div>`).join('');
  $('#acc-list').querySelectorAll('[data-acc]').forEach(b => b.onclick = () => accEdit(d.accounts.find(a => a.id === b.dataset.acc)));
}
function accEdit(a) {
  state.accEditing = a || null;
  $('#acc-form').hidden = false; $('#acc-add').hidden = true;
  $('#acc-name').value = a?.name || '';
  $('#acc-kind').value = a?.kind || 'sovereign';
  $('#acc-service').value = a?.service || state.acc.services[0]?.id || '';
  $('#acc-url').value = a?.url || '';
  $('#acc-key').value = $('#acc-token').value = '';
  $('#acc-paid').checked = !!a?.paid;
  $('#acc-admin').value = ''; $('#acc-admin-clear').checked = false; $('#acc-scope').value = a?.billing_scope || '';
  $('#acc-billing').open = !!a?.has_admin_key;
  for (const k of ['fast', 'standard', 'deep']) $('#acc-m-' + k).value = a?.models?.[k] || '';
  $('#acc-delete').hidden = !a; $('#acc-delete').dataset.confirm = ''; $('#acc-delete').textContent = t('Delete');
  $('#acc-state').textContent = '';
  accKind(); $('#acc-name').focus();
}
function accKind() {
  const k = $('#acc-kind').value, a = state.accEditing, svc = (state.acc?.services || []).find(x => x.id === $('#acc-service').value);
  const same = a && a.kind === k && (k !== 'sovereign' || a.service === svc?.id);
  $('#acc-service-row').hidden = k !== 'sovereign';
  $('#acc-token-row').hidden = k !== 'claude-code';
  $('#acc-no-cc').hidden = k !== 'claude-code' || !!state.acc?.claude_code;
  $('#acc-key-row').hidden = k === 'claude-code';
  $('#acc-url-row').hidden = !(k === 'openai' || k === 'anthropic' || (k === 'sovereign' && (svc?.url === '' || $('#acc-url').value)));
  $('#acc-url').placeholder = k === 'anthropic' ? 'https://api.anthropic.com' : k === 'openai' ? 'https://api.openai.com/v1' : 'https://…/v1';
  $('#acc-paid-row').hidden = k !== 'gemini';
  $('#acc-billing').hidden = k !== 'anthropic' && k !== 'openai';
  $('#acc-admin-clear-row').hidden = !(same && a.has_admin_key);
  $('#acc-admin').placeholder = window.t(same && a.has_admin_key ? 'saved (leave empty to keep it)' : k === 'openai' ? 'sk-admin-…' : 'sk-ant-admin…');
  $('#acc-about').textContent = svc ? window.t(svc.about) + (svc.note ? ' ' + window.t(svc.note) : '') : '';
  $('#acc-key').placeholder = window.t(same && a.has_key ? 'saved (leave empty to keep it)' : k === 'openai' ? 'API key (none for a local server)' : 'API key');
  $('#acc-token').placeholder = window.t(same && a.has_token ? 'saved (leave empty to keep it)' : 'Token from claude setup-token');
}
const accBody = () => ({ name: $('#acc-name').value.trim(), kind: $('#acc-kind').value, service: $('#acc-service').value, url: $('#acc-url').value.trim(),
  key: $('#acc-key').value.trim(), token: $('#acc-token').value.trim(), paid: $('#acc-paid').checked,
  admin_key: $('#acc-admin').value.trim(), admin_clear: $('#acc-admin-clear').checked, billing_scope: $('#acc-scope').value.trim(),
  models: { fast: $('#acc-m-fast').value.trim(), standard: $('#acc-m-standard').value.trim(), deep: $('#acc-m-deep').value.trim() } });
const accClose = () => {
  $('#acc-form').hidden = true; $('#acc-add').hidden = false; $('#acc-form-h').hidden = true; state.accEditing = null;
  $('#acc-key').value = $('#acc-token').value = $('#acc-admin').value = '';
  if (state.mb?.tab === 'providers') $('#acc-card').hidden = true; // on the Providers tab the form is the only part shown
};
$('#acc-add').onclick = () => accEdit(null);
$('#acc-cancel').onclick = accClose;
$('#acc-kind').onchange = $('#acc-service').onchange = accKind;
$('#acc-test').onclick = async () => {
  const st = $('#acc-state'); st.className = 'muted small'; st.textContent = window.t('Checking…');
  try {
    const r = await post('api/accounts/test', { ...accBody(), id: state.accEditing?.id || '' });
    st.className = 'ok small';
    st.textContent = r.test ? window.t('It works: {n} models.').replace('{n}', r.test.models) : t('It works. Fast model: {model}.', { model: r.tiers?.fast || '' });
  } catch (e) { st.className = 'bad small'; st.textContent = e.message; }
};
$('#acc-form').onsubmit = async e => {
  e.preventDefault();
  const st = $('#acc-state'), b = $('#acc-save'), id = state.accEditing?.id; b.disabled = true;
  try {
    await post(id ? `api/accounts/${encodeURIComponent(id)}` : 'api/accounts', accBody());
    accClose(); toast(t('Account saved. Choose it in a space\'s settings.')); await loadAccCard();
    await mbRefreshProviders();
  } catch (err) { st.className = 'bad small'; st.textContent = err.message; }
  finally { b.disabled = false; }
};
$('#acc-delete').onclick = async e => {
  const b = e.currentTarget, a = state.accEditing; if (!a) return;
  if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = t('Delete it? Its spaces go back to the main settings'); return; }
  try { await post(`api/accounts/${encodeURIComponent(a.id)}/delete`); accClose(); toast(t('Account deleted.')); await Promise.all([loadAccCard(), loadSpaces()]); await mbRefreshProviders(); }
  catch (err) { $('#acc-state').className = 'bad small'; $('#acc-state').textContent = err.message; }
};

// ---- memory ----
const MEM_HELP = {
  'USER.md': 'What the assistant knows about you.',
  'MEMORY.md': 'Notes, decisions and things to remember.',
  'SOUL.md': 'Personality and tone. Change this to change how it talks.',
  'HEARTBEAT.md': 'Checklist for periodic checks (needs TALIXIO_HEARTBEAT_MINUTES). It only messages you when something needs attention.',
};
async function loadSkills() {
  const skills = (await api('api/skills')).skills.filter(k => k.kind !== 'role'); // roles are managed in Pilotage → Roles (and the assessor cannot be deleted): audit U13
  state.memInfo.skills = skills.length; renderMemNav();
  const box = $('#skills'); box.innerHTML = '';
  if (!skills.length) { box.innerHTML = '<div class="placeholder">No skills yet. After multi-step tasks it writes down how it did them, so next time is faster and closer to what you want.</div>'; return; }
  for (const k of skills) {
    const el = document.createElement('div'); el.className = 'skill';
    el.innerHTML = `<h4>${esc(k.name)}</h4><div class="actions"><button class="btn small" data-a="edit" type="button">Open</button><button class="btn small btn-quiet" data-a="del" type="button">Delete</button></div>
      <p>${esc(k.description)}${k.used ? ` · used ${k.used}×` : ''}</p>`;
    el.querySelector('[data-a=edit]').onclick = async () => {
      const { content } = await api('api/skills/' + encodeURIComponent(k.name));
      state.skill = k.name; $('#skill-editor').value = content; $('#skill-edit').hidden = false; $('#skill-state').textContent = '';
      $('#skill-editor').focus();
    };
    el.querySelector('[data-a=del]').onclick = async () => {
      const b = el.querySelector('[data-a=del]');
      if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = 'Confirm delete'; return; }
      try { await post(`api/skills/${encodeURIComponent(k.name)}/delete`); toast('Skill deleted'); loadSkills(); } catch (e) { toast(e.message); }
    };
    box.append(el);
  }
}

async function loadScripts() {
  const { enabled, scripts } = await api('api/scripts');
  Object.assign(state.memInfo, { scripts: scripts.length, scriptsOff: !enabled && !scripts.length, toApprove: scripts.filter(k => !k.approved).length });
  if (state.memInfo.scriptsOff && state.memSection === 'scripts') showMemSection('mind', false);
  renderMemNav();
  const box = $('#scripts'); box.innerHTML = '';
  if (!scripts.length) { box.innerHTML = '<div class="placeholder">No scripts yet. When it does the same mechanical work a second time, it saves the code as a script to reuse.</div>'; return; }
  for (const k of scripts) {
    const el = document.createElement('div'); el.className = 'skill';
    el.innerHTML = `<h4>${esc(k.name)}</h4><div class="actions"><button class="btn small" data-a="edit" type="button">Open</button><button class="btn small btn-quiet" data-a="del" type="button">Delete</button></div>
      <p>${esc(k.description)}${k.usage ? ` · <code>${esc(k.usage)}</code>` : ''}${k.used ? ` · used ${k.used}×` : ''}${k.approved ? '' : ' · <span class="muted">not approved yet</span>'}</p>`;
    el.querySelector('[data-a=edit]').onclick = async () => {
      const { content } = await api('api/scripts/' + encodeURIComponent(k.name));
      state.script = k.name; $('#script-editor').value = content; $('#script-edit').hidden = false; $('#script-state').textContent = '';
      $('#script-editor').focus();
    };
    el.querySelector('[data-a=del]').onclick = async () => {
      const b = el.querySelector('[data-a=del]');
      if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = 'Confirm delete'; return; }
      try { await post(`api/scripts/${encodeURIComponent(k.name)}/delete`); toast('Script deleted'); loadScripts(); } catch (e) { toast(e.message); }
    };
    box.append(el);
  }
}

function showDigest(d) {
  const l = d.levels || {};
  const parts = [l[3] && `${l[3]} month(s)`, l[2] && `${l[2]} week(s)`, l[1] && `${l[1]} recent summary(ies)`].filter(Boolean);
  $('#digest-state').textContent = (parts.length ? 'Digest: ' + parts.join(', ') + '. ' : 'No digest yet. ') + `${d.waiting} message(s) word for word or waiting to be summarised.`;
  state.memInfo.digest = parts.length ? (l[3] ? t('{n} month(s)', { n: l[3] }) : l[2] ? t('{n} week(s)', { n: l[2] }) : t('{n} summary(ies)', { n: l[1] })) : t('not started'); renderMemNav();
  $('#digest').innerHTML = d.digest ? md(d.digest) : '<p class="muted">Nothing compacted yet: it starts once the conversation grows.</p>';
}
async function loadDigest() { showDigest(await api('api/memory/digest')); }
$('#digest-compact').onclick = async () => {
  const b = $('#digest-compact'); b.disabled = true; b.textContent = 'Compacting…';
  try { const d = await post('api/memory/compact'); showDigest(d); toast(d.done ? 'Conversation compacted.' : 'Nothing to compact yet.'); }
  catch (e) { toast(e.message); }
  b.disabled = false; b.textContent = 'Compact now';
};

const MIND_KIND = { value: 'What matters to you', pattern: 'How you work and decide', self: 'What it learned about itself' };
async function loadMind() { showMind(await api('api/mind')); }
function showMind(d) {
  const box = $('#mind');
  state.memInfo.mind = d.enabled ? d.beliefs.filter(b => b.status === 'established').length : false; renderMemNav();
  if (!d.enabled) { box.innerHTML = '<div class="placeholder">Learning is off (Settings → Learning, backups, updates → Character and values).</div>'; return; }
  const est = d.beliefs.filter(b => b.status === 'established'), emerging = d.beliefs.filter(b => b.status !== 'established');
  const item = b => `<li class="belief" data-id="${b.id}"><div class="b-text">${esc(b.text)}${b.space_name ? ` <span class="chip small">${esc(b.space_name)}</span>` : ''}</div>
      <div class="b-meta"><span class="conf" title="Confidence ${Math.round(b.confidence * 100)}%"><i style="width:${Math.round(b.confidence * 100)}%"></i></span>
      <span>${t(b.days > 1 ? 'seen {n}× over {d} days' : 'seen {n}× on {d} day', { n: b.support, d: b.days })}</span>${b.last_seen ? `<span>${t('last {date}', { date: fmtDate(b.last_seen) })}</span>` : ''}
      <button class="linkish" data-a="why" type="button">Why?</button><button class="linkish danger" data-a="forget" type="button">Forget</button></div><div class="b-why" hidden></div></li>`;
  const group = (list, empty) => Object.entries(MIND_KIND).map(([k, label]) => {
    const l = list.filter(b => b.kind === k);
    return l.length ? `<h4>${label}</h4><ul class="beliefs">${l.map(item).join('')}</ul>` : '';
  }).join('') || `<p class="muted small">${empty}</p>`;
  const status = d.learning_history ? t('Learning from your past conversations…') : [t(d.observations === 1 ? '{n} observation so far' : '{n} observations so far', { n: nf.format(d.observations) }),
    d.pending ? t('{n} not yet thought over', { n: d.pending }) : '', d.consolidated ? t('last thought over {when}', { when: fmtTime(d.consolidated) }) : ''].filter(Boolean).join(' · ');
  box.innerHTML = `<div class="card portrait"><div class="row"><h4>Who it has become</h4><span class="muted small">${d.reflected ? t('Portrait of {date}', { date: fmtDate(d.reflected) }) : ''}</span></div>
      ${d.portrait ? `<div class="doc">${md(d.portrait)}</div>` : '<p class="muted">No portrait yet: it writes one once it has learned enough, then updates it every week.</p>'}
      ${(d.spaces || []).map(sp => `<details class="space-portrait"><summary><i class="space-dot" style="background:${esc(sp.color || 'var(--muted-foreground)')}"></i>${t('In {name}', { name: esc(sp.name) })}</summary><div class="doc">${md(sp.portrait)}</div></details>`).join('')}</div>
    <div class="row"><span class="muted small">${status}</span><button id="mind-reflect" class="btn" type="button">Think it over now</button></div>
    ${group(est, 'Nothing established yet: beliefs need to be confirmed on several days.')}
    ${emerging.length ? `<details class="card emerging"><summary>Emerging (${emerging.length}): not sure yet, not used in its choices</summary>${group(emerging, '')}</details>` : ''}
    ${d.journal.length ? `<details class="card"><summary>Journal</summary><ul class="journal">${d.journal.map(j => `<li><span class="muted small">${fmtTime(j.ts)}${j.space_name ? ' · ' + esc(j.space_name) : ''}</span><div class="doc">${md(j.text)}</div></li>`).join('')}</ul></details>` : ''}`;
  box.querySelectorAll('.belief').forEach(li => {
    const id = li.dataset.id;
    li.querySelector('[data-a=why]').onclick = async () => {
      const w = li.querySelector('.b-why');
      if (!w.hidden) { w.hidden = true; return; }
      const { evidence } = await api('api/mind/' + id);
      w.innerHTML = `<ul>${evidence.map(e => `<li class="${e.polarity < 0 ? 'against' : ''}"><span class="muted small">${fmtDate(e.ts)} · ${esc(e.space_name)}${e.polarity < 0 ? ' · against' : ''}${e.source === 'noted' ? ' · noted during a conversation' : e.source === 'history' ? ' · from older history' : ''}</span> ${esc(e.text)}</li>`).join('')}</ul>`;
      w.hidden = false;
    };
    li.querySelector('[data-a=forget]').onclick = async e => {
      const b = e.currentTarget;
      if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = 'Forget for good?'; return; }
      try { await post(`api/mind/${id}/forget`); toast('Forgotten: it will not learn it again.'); loadMind(); } catch (err) { toast(err.message); }
    };
  });
  $('#mind-reflect').onclick = async e => {
    const b = e.currentTarget; b.disabled = true; b.textContent = 'Thinking…';
    try { const r = await post('api/mind/reflect'); showMind(r); toast(r.done ? 'Done: see what changed in the journal.' : 'Nothing new to think over yet.'); }
    catch (err) { toast(err.message); b.disabled = false; b.textContent = 'Think it over now'; }
  };
}

// ---- memory page: sections like Settings ----
const MEM_SECTIONS = [
  ['mind', 'Character and values', 'M12 21s-7-4.4-9.3-9A5.3 5.3 0 0 1 12 6a5.3 5.3 0 0 1 9.3 6c-2.3 4.6-9.3 9-9.3 9z'],
  ['skills', 'Skills', 'M14 7l3-3 3 3-3 3M17 4v0M4 20l9-9M11 7l6 6'],
  ['scripts', 'Scripts', 'M8 8l-4 4 4 4M16 8l4 4-4 4M14 5l-4 14'],
  ['digest', 'Conversation digest', 'M4 5h16M4 10h12M4 15h8M4 20h5'],
  ['files', 'Memory files', 'M6 3h8l4 4v14H6zM14 3v4h4M9 12h6M9 16h6'],
];
state.memInfo = {};
const memIds = () => MEM_SECTIONS.map(s => s[0]).filter(id => id !== 'scripts' || !state.memInfo.scriptsOff);
function showMemSection(id, scroll = true) {
  if (!memIds().includes(id)) id = 'mind';
  state.memSection = id;
  if ($('#search-q').value || !$('#mem-results').hidden) memSearchClear();
  document.querySelectorAll('#view-memory .set-sec[data-sec]').forEach(s => { s.hidden = s.dataset.sec !== id; });
  document.querySelectorAll('#mem-nav a, #mem-chips a').forEach(a => { a.classList.toggle('on', a.dataset.sec === id); a.setAttribute('aria-current', a.dataset.sec === id ? 'page' : 'false'); });
  $('#mem-chips a.on')?.scrollIntoView({ block: 'nearest', inline: 'center' });
  if (location.hash.split('/')[0] === '#memory' && location.hash !== '#memory/' + id) history.replaceState(null, '', '#memory/' + id);
  if (scroll) { const pg = $('#view-memory'), top = $('#view-memory .set-layout').offsetTop; if (pg.scrollTop > top) pg.scrollTop = top - 8; }
  asstNav();
}
/** Each memory section's word on what it holds: [dot class, text]. */
function memNotes() {
  const i = state.memInfo, n = (v, one, many) => t(v === 1 ? one : many, { n: v });
  return {
    mind: i.mind === false ? ['w', t('learning off')] : i.mind != null ? [i.mind ? 'o' : '', n(i.mind, '{n} established', '{n} established')] : null,
    skills: i.skills != null ? [i.skills ? 'o' : '', n(i.skills, '{n} skill', '{n} skills')] : null,
    scripts: i.toApprove ? ['w', t('{n} to approve', { n: i.toApprove })] : i.scripts != null ? [i.scripts ? 'o' : '', n(i.scripts, '{n} script', '{n} scripts')] : null,
    digest: i.digest ? ['', i.digest] : null,
    files: i.dirty ? ['w', t('unsaved changes')] : i.files != null ? ['', n(i.files, '{n} file', '{n} files')] : null,
  };
}
/** The memory menu (computer) and chips (phone), each section with a word on what it holds. */
function renderMemNav() {
  asstNav(); // D9: the Assistant space's own sub-navigation
}
function memSearchClear() {
  twoPassStop('memory'); $('#search-q').value = '';
  $('#mem-results').hidden = true; $('#view-memory').classList.remove('searching');
  document.querySelectorAll('#view-memory .set-sec[data-sec]').forEach(s => { s.hidden = s.dataset.sec !== state.memSection; });
}
async function loadMemory() {
  const p = location.hash.split('/')[1];
  showMemSection(MEM_SECTIONS.some(s => s[0] === p) ? p : state.memSection || 'mind', false);
  renderMemNav();
  loadMind().catch(e => toast(e.message));
  loadSkills().catch(e => toast(e.message));
  loadScripts().catch(e => toast(e.message));
  loadDigest().catch(() => {});
  state.memFiles = (await api('api/memory')).files;
  state.memInfo.files = Object.keys(state.memFiles).length; state.memInfo.dirty = false; renderMemNav();
  const tabs = $('#mem-tabs'); tabs.innerHTML = '';
  for (const f of Object.keys(state.memFiles)) {
    const b = document.createElement('button');
    b.className = 'tab'; b.type = 'button'; b.role = 'tab'; b.textContent = f;
    b.setAttribute('aria-selected', String(f === state.memFile));
    b.onclick = () => { state.memFile = f; loadMemoryTab(); };
    tabs.append(b);
  }
  loadMemoryTab();
}
function loadMemoryTab() {
  document.querySelectorAll('#mem-tabs .tab').forEach(b => b.setAttribute('aria-selected', String(b.textContent === state.memFile)));
  $('#mem-editor').value = state.memFiles[state.memFile] ?? '';
  $('#mem-help').textContent = MEM_HELP[state.memFile] || '';
  $('#mem-state').textContent = ''; $('#mem-revert').hidden = true;
  if (state.memInfo.dirty) { state.memInfo.dirty = false; renderMemNav(); }
}


// ---- library ----
const KIND_LABEL = { pdf: 'PDF', office: 'DOC', text: 'TXT', audio: 'AUD', image: 'IMG', other: 'FILE' };
const FOLDER_SVG = icon('folder');
const fmtSize = b => { const nf1 = new Intl.NumberFormat(LOCALE.length ? LOCALE : 'en-US', { maximumFractionDigits: 1, minimumFractionDigits: 1 }), fr = LANG === 'fr'; // "60 o", "1,2 Mo" in French (audit U18)
  return b < 1024 ? b + (fr ? ' o' : ' B') : b < 1048576 ? Math.round(b / 1024) + (fr ? ' ko' : ' KB') : nf1.format(b / 1048576) + (fr ? ' Mo' : ' MB'); };
const fmtDate = ts => new Date(ts * 1000).toLocaleDateString(LOCALE, { day: 'numeric', month: 'short', year: 'numeric' });
const joinPath = (folder, name) => (folder === '/' ? '' : folder) + '/' + name;
const lib = { folder: '/', tree: [], timer: null, file: null, inline: null, picked: new Set(), pickedF: new Set(), flat: false, last: null, rows: [] };
/** Column sort of the folder view (this browser). k: name | kind | size | changed | by; d: 1 up, -1 down. */
lib.sort = (() => { try { const v = JSON.parse(localStorage.getItem(LSK + 'talixio.lib.sort') || ''); if (['name', 'kind', 'size', 'changed', 'by'].includes(v.k)) return { k: v.k, d: v.d === -1 ? -1 : 1 }; } catch {} return { k: 'name', d: 1 }; })();
/** Filters on the folder's files (this visit only) and the grouping (kept on this device). */
lib.filter = { kind: '', when: '', state: '' };
lib.group = (() => { try { const g = localStorage.getItem(LSK + 'talixio.lib.group'); return ['kind', 'date'].includes(g) ? g : ''; } catch { return ''; } })();
lib.view = (() => { try { const v = localStorage.getItem(LSK + 'talixio.lib.view'); return ['list', 'tiles'].includes(v) ? v : 'details'; } catch { return 'details'; } })();
const isPhone = () => matchMedia('(max-width:760px)').matches;
const libSearch = { ctl: null, q: '', folder: '/', results: null, phase: '' };

function libFolderFromHash() {
  const m = location.hash.match(/^#library(\/.*)?$/);
  return m ? (m[1] ? decodeURIComponent(m[1]) : '/') : null; // '#library' alone is the top of the library
}
/** /FAQ and below: the notes about Talixio, kept up to date by each version. */
const isReadonly = p => p === '/FAQ' || (p || '').startsWith('/FAQ/');
lib.depth = 0; lib.goingBack = false;
const libTreeShown = () => { let v = null; try { v = localStorage.getItem(LSK + 'talixio.lib.tree'); } catch {} return v === null ? innerWidth >= (lib.preview && !isPhone() ? 1500 : 1100) : v === '1'; };
function libTreeApply() { const on = libTreeShown() && !isPhone(); document.querySelector('#view-library .lib')?.classList.toggle('no-tree', !on); const b = $('#lib-tree-btn'); b.setAttribute('aria-pressed', on); b.classList.toggle('on', on); }
$('#lib-tree-btn').onclick = () => { try { localStorage.setItem(LSK + 'talixio.lib.tree', libTreeShown() ? '0' : '1'); } catch {} libTreeApply(); };
window.addEventListener('resize', () => { if (!$('#view-library').hidden) libTreeApply(); });
lib.preview = (() => { try { return localStorage.getItem(LSK + 'talixio.lib.preview') === '1'; } catch { return false; } })();
lib.cur = null; // the file shown in the preview pane
const libPrevOn = () => lib.preview && !isPhone();
function libPrevApply() {
  const on = libPrevOn(), box = $('#view-library .lib');
  box.classList.toggle('has-prev', on); $('#lib-prev').hidden = !on;
  const b = $('#lib-prev-btn'); b.setAttribute('aria-pressed', on); b.classList.toggle('on', on);
  $('#lib-list').querySelectorAll('.lib-row[data-id]').forEach(r => r.classList.toggle('cur', on && +r.dataset.id === lib.cur));
  if (on) libPrevFill();
}
$('#lib-prev-btn').onclick = () => { lib.preview = !lib.preview; try { localStorage.setItem(LSK + 'talixio.lib.preview', lib.preview ? '1' : '0'); } catch {} libTreeApply(); libPrevApply(); };
let libPrevSeq = 0;
async function libPrevFill() {
  const box = $('#lib-prev'), seq = ++libPrevSeq;
  const f = lib.data?.files?.find(x => x.id === lib.cur);
  if (!f) { box.innerHTML = `<p class="lib-prev-empty">${esc(t('Select a file to see it here.'))}</p>`; return; }
  const shown = f.kind === 'image' || f.kind === 'pdf' || f.kind === 'office';
  box.innerHTML = `<div class="lib-prev-top">${shown ? `<img src="api/files/${f.id}/thumb" alt="">` : f.kind === 'audio' ? `<audio controls preload="none" src="${esc(fileUrl(f))}"></audio>` : `<span class="ico big">${esc(fileLabel(f))}</span>`}</div>`
    + `<h3 class="no-i18n">${esc(f.name)}</h3>`
    + `<dl><dt>${esc(t('Type'))}</dt><dd>${esc(fileLabel(f))}</dd><dt>${esc(t('Size'))}</dt><dd>${esc(fmtSize(f.size))}</dd><dt>${esc(t('Modified'))}</dt><dd>${esc(fmtDayTime(f.changed || f.created))}</dd>`
    + (f.changed_by ? `<dt>${esc(t('By'))}</dt><dd class="no-i18n">${esc(f.changed_by)}</dd>` : '') + `<dt>${esc(t('Folder'))}</dt><dd class="no-i18n">${esc(f.folder)}</dd></dl>`
    + `<div class="lib-prev-act"><button type="button" class="btn small btn-primary" data-open>${esc(t('Open'))}</button><button type="button" class="btn small" data-full>${icon('maximize')}${esc(t('Full screen'))}</button><a class="btn small" href="${esc(fileUrl(f))}?download=1" download="${esc(f.name)}">${esc(t('Download'))}</a></div>`
    + (['text', 'office', 'pdf'].includes(f.kind) || f.note ? '<pre class="lib-prev-text" hidden></pre>' : '');
  box.querySelector('[data-open]').onclick = () => openFile(f.id);
  box.querySelector('[data-full]').onclick = () => openFile(f.id, { full: true });
  box.querySelector('img')?.addEventListener('error', e => e.target.replaceWith(Object.assign(document.createElement('span'), { className: 'ico big', textContent: fileLabel(f) })));
  const pre = box.querySelector('.lib-prev-text');
  if (pre && f.status !== 'failed') {
    try { const d = await api(`api/files/${f.id}/text`); if (seq !== libPrevSeq || !d.text) return; pre.textContent = d.text.slice(0, 1500) + (d.text.length > 1500 ? '…' : ''); pre.hidden = false; } catch {}
  }
}
function libCur(id) { lib.cur = id; libPrevApply(); }
window.addEventListener('resize', () => { if (!$('#view-library').hidden) libPrevApply(); });
function libUp() { if (lib.folder !== '/') libGo(lib.folder.split('/').slice(0, -1).join('/') || '/'); }
$('#lib-up').onclick = libUp;
$('#lib-back').onclick = () => { if (lib.depth > 0) { lib.goingBack = true; history.back(); } };
function libNavUpdate() { $('#lib-up').disabled = lib.folder === '/'; $('#lib-back').disabled = lib.depth <= 0; libTreeApply(); }
function libGo(folder) { location.hash = '#library' + (folder === '/' ? '' : folder.split('/').map(encodeURIComponent).join('/')); }

async function loadLibrary() {
  const was = lib.folder;
  lib.folder = libFolderFromHash() || '/';
  if (was !== undefined && was !== lib.folder) { lib.depth = Math.max(0, lib.depth + (lib.goingBack ? -1 : 1)); } lib.goingBack = false;
  if (was !== undefined && was !== lib.folder && (libSearch.phase || libRegex.on)) libSearchClose(); // another folder: its content, not old results
  if (was !== undefined && was !== lib.folder) lib.flat = false; // 'everything below' belongs to the folder it was asked in
  const [tree, list] = await Promise.all([api('api/library/tree'), api('api/library?folder=' + encodeURIComponent(lib.folder) + (lib.flat ? '&flat=1' : ''))]);
  lib.tree = tree.tree; lib.trash = tree.stats.trash || 0; lib.shared = list.shared;
  lib.level = list.level || 'internal';
  if (was !== lib.folder) lib.filter = { kind: '', when: '', state: '' }; // a filter belongs to the folder it was set in
  lib.folder = list.folder; lib.readonly = !!list.readonly;
  libNavUpdate();
  if (lib.cur != null && !list.files.some(x => x.id === lib.cur)) lib.cur = null;
  $('#lib-add').hidden = lib.readonly;
  const st = list.stats;
  if (st.files) {
    const full = `${nf.format(st.files)} files · ${fmtSize(st.bytes)}${st.failed ? ' ' + t('· {a} unreadable', { a: st.failed }) : ''}. ${st.pending ? t('Reading {a} new file{b} to index…', { a: st.pending, b: st.pending > 1 ? 's' : '' }) : t('Everything is searchable, by you and by the assistant.')}`;
    const short = t('{a} files · {b}', { a: nf.format(st.files), b: fmtSize(st.bytes) }) + (st.failed ? ' ' + t('· {a} unreadable', { a: st.failed }) : '') + (st.pending ? ' · ' + t('{a} reading…', { a: st.pending }) : '');
    $('#lib-stats').innerHTML = `<span class="stats-full">${esc(full)}</span><span class="stats-short">${esc(short)}</span>`;
    $('#lib-stats').setAttribute('aria-label', full);
  } else { $('#lib-stats').textContent = t('Your documents, notes and recordings. Everything is searchable, by you and by the assistant.'); $('#lib-stats').removeAttribute('aria-label'); }
  $('#folder-list').innerHTML = lib.tree.map(t => `<option value="${esc(t.path)}">`).join('');
  await libFavsLoad(); // 1.93.0: once per page
  renderTree(); renderCrumbs(); renderList(list); libSelUpdate();
  if (!libSearch.phase && !libRegex.on) { $('#lib-results').hidden = true; $('#lib-list').hidden = false; } // no search: show the folder
  // the Library tab reopens the last folder; the breadcrumb's "Library" goes to the top
  document.querySelectorAll('a[data-view=library]').forEach(a => { a.href = '#library' + (lib.folder === '/' ? '' : lib.folder.split('/').map(encodeURIComponent).join('/')); });
  $('#lib-scope-label').textContent = lib.folder === '/' ? 'this folder only' : `only in ${lib.folder.split('/').pop()}`;
  $('#lib-scope').closest('label').hidden = lib.folder === '/';
  clearTimeout(lib.timer);
  if (list.files.some(f => f.status === 'pending' || f.status === 'processing')) lib.timer = setTimeout(() => { if (!$('#view-library').hidden) loadLibrary().catch(() => {}); }, 4000);
}

/** Folders opened in the tree (this browser); the current folder's parents are always open. */
const treeOpen = (() => { try { return new Set(JSON.parse(localStorage.getItem(LSK + 'talixio.tree.open') || '[]')); } catch { return new Set(); } })();
const saveTreeOpen = () => { try { localStorage.setItem(LSK + 'talixio.tree.open', JSON.stringify([...treeOpen])); } catch {} };
/** 1.93.0: favourites (folders and files) and the files opened lately, kept on the server (api/library/favs, recents), so
 *  they follow the person from one browser to another. Folders pinned on this device before 1.93.0 are sent there once. */
lib.favs = []; lib.recents = [];
let libFavsReady = null;
function libFavsLoad() {
  return libFavsReady ||= (async () => {
    try {
      const old = JSON.parse(localStorage.getItem(LSK + 'talixio.lib.pins') || '[]');
      if (Array.isArray(old) && old.length) {
        await post('api/library/favs', { add: old.filter(x => typeof x === 'string').map(folder => ({ folder })) });
        localStorage.removeItem(LSK + 'talixio.lib.pins');
      }
    } catch {}
    try {
      const [a, b] = await Promise.all([api('api/library/favs'), api('api/library/recents')]); lib.favs = a.items;
      // 1.163.0: a file opened while this list was on its way is newer than it (explorer 193's Ctrl+P check, flaky in CI):
      // the server's list goes under what was opened here, not over it
      const here = lib.recents; lib.recents = [...here, ...b.items.filter(x => !here.some(y => y.id === x.id))].slice(0, 20);
    }
    catch { libFavsReady = null; }
  })();
}
const libPinned = p => lib.favs.some(x => !x.id && x.folder === p);
const libFaved = id => lib.favs.some(x => x.id === id);
async function libFavSet(what, on) {
  try { lib.favs = (await post('api/library/favs', { [on ? 'add' : 'remove']: what })).items; } catch (e) { toast(e.message); return; }
  if (lib.tree) renderTree();
}
async function libTogglePin(p) { const on = !libPinned(p); await libFavSet({ folder: p }, on); toast(on ? t('Pinned to the tree') : t('Unpinned')); }
async function libToggleFav(f) { const on = !libFaved(f.id); await libFavSet({ file: f.id }, on); toast(on ? t('Added to the favourites') : t('Removed from the favourites')); }
/** The file was opened: first of the recent files, here and on the server. */
function libOpened(f) {
  lib.recents = [{ id: f.id, name: f.name, folder: f.folder, kind: f.kind }, ...lib.recents.filter(x => x.id !== f.id)].slice(0, 20);
  post('api/library/opened', { id: f.id }).catch(() => {});
  if (lib.tree && !$('#view-library').hidden) renderTree();
}
const libPinItem = p => ({ label: libPinned(p) ? t('Unpin from the tree') : t('Pin to the tree'), run: () => libTogglePin(p) });

function renderTree() {
  const nav = $('#lib-tree');
  const total = lib.tree.filter(t => t.depth === 1).reduce((a, t) => a + t.total, 0);
  const parentOf = p => p.slice(0, p.lastIndexOf('/')) || '/';
  const hasKids = new Set(lib.tree.map(t => parentOf(t.path)));
  for (let p = lib.folder; p !== '/'; p = parentOf(p)) if (p !== lib.folder) treeOpen.add(p); // the way to the current folder
  const shown = t => { for (let p = parentOf(t.path); p !== '/'; p = parentOf(p)) if (!treeOpen.has(p)) return false; return true; };
  const row = (path, name, depth, count, kids) => `<div class="tree-row${path === lib.folder ? ' active' : ''}" style="padding-left:${(depth - 1) * 14}px">`
    + (kids ? `<button class="tw${treeOpen.has(path) ? ' open' : ''}" type="button" data-toggle="${esc(path)}" aria-expanded="${treeOpen.has(path)}" aria-label="${esc(t(treeOpen.has(path) ? 'Fold {name}' : 'Unfold {name}', { name }))}">${icon('chevron-right')}</button>` : '<span class="tw"></span>')
    + `<a href="#" data-path="${esc(path)}" class="${path === lib.folder ? 'active' : ''}">${icon('folder')}<span>${esc(name)}</span>${count ? `<small>${count}</small>` : ''}</a></div>`;
  const pins = lib.favs.filter(x => x.id ? true : lib.tree.some(y => y.path === x.folder)); // a deleted folder just disappears from the list
  const recents = lib.recents.slice(0, 5);
  const anyOpen = lib.tree.some(t => treeOpen.has(t.path) && hasKids.has(t.path));
  const fileRow = (x, cls, extra = '') => `<div class="tree-row ${cls}"><span class="tw"></span><a href="#file/${x.id}" data-open-file="${x.id}" class="${lib.file?.id === x.id ? 'active' : ''}" title="${esc(x.folder + '/' + x.name)}">${icon({ xls: 'file-spreadsheet', img: 'image', pdf: 'file' }[fileFt(x)] || 'file-text')}<span class="no-i18n">${esc(x.name)}</span></a>${extra}</div>`;
  nav.innerHTML = `<div class="tree-head"><a href="#" data-path="/" class="${lib.folder === '/' ? 'active' : ''}">${icon('folder')}<span>${esc(t('All files'))}</span>${total ? `<small>${total}</small>` : ''}</a>`
    + (anyOpen ? `<button class="tw fold-all" type="button" data-fold-all title="${esc(t('Fold every folder'))}" aria-label="${esc(t('Fold every folder'))}">${icon('chevrons-up-down')}</button>` : '') + '</div>'
    + (pins.length ? `<div class="tree-pins tree-favs" role="group" aria-label="${esc(t('Favourites'))}"><div class="tree-pins-head">${esc(t('Favourites'))}</div>${pins.map(x => !x.id
      ? `<div class="tree-row pin"><span class="tw"></span><a href="#" data-path="${esc(x.folder)}" class="${x.folder === lib.folder ? 'active' : ''}" title="${esc(x.folder)}">${icon('star')}<span class="no-i18n">${esc(x.name)}</span></a><button type="button" class="tw unpin" data-unpin="${esc(x.folder)}" aria-label="${esc(t('Unpin from the tree'))}" title="${esc(t('Unpin from the tree'))}">${icon('x')}</button></div>`
      : fileRow(x, 'pin', `<button type="button" class="tw unpin" data-unfav="${x.id}" aria-label="${esc(t('Remove from the favourites'))}" title="${esc(t('Remove from the favourites'))}">${icon('x')}</button>`)).join('')}</div>` : '')
    + (recents.length ? `<div class="tree-pins tree-recents" role="group" aria-label="${esc(t('Recent files'))}"><div class="tree-pins-head">${esc(t('Recent files'))}</div>${recents.map(x => fileRow(x, 'recent')).join('')}</div>` : '')
    + lib.tree.filter(shown).map(x => row(x.path, x.name, x.depth, x.total, hasKids.has(x.path))).join('')
    + `<a href="#" class="tree-trash" data-trash title="${esc(t('Deleted files, kept {n} days', { n: 30 }))}">${icon('trash-2')}<span>${esc(t('Trash'))}</span>${lib.trash ? `<small>${lib.trash}</small>` : ''}</a>`;
  nav.querySelectorAll('[data-unpin]').forEach(b => b.onclick = () => libTogglePin(b.dataset.unpin));
  nav.querySelectorAll('[data-unfav]').forEach(b => b.onclick = () => libFavSet({ file: +b.dataset.unfav }, false));
  nav.querySelectorAll('[data-open-file]').forEach(a => a.onclick = e => { e.preventDefault(); openFile(+a.dataset.openFile); });
  nav.querySelector('[data-trash]').onclick = e => { e.preventDefault(); showLibTrash(); };
  nav.querySelectorAll('a[data-path]').forEach(a => {
    a.onclick = e => { e.preventDefault(); libGo(a.dataset.path); };
    dropTarget(a, a.dataset.path);
  });
  nav.querySelectorAll('[data-toggle]').forEach(b => {
    b.onclick = () => { const p = b.dataset.toggle; if (treeOpen.has(p)) { for (const x of [...treeOpen]) if (x === p || x.startsWith(p + '/')) treeOpen.delete(x); } else treeOpen.add(p); saveTreeOpen(); renderTree(); };
    let timer; // dragging a file over a folded folder opens it
    b.parentElement.addEventListener('dragenter', () => { if (!treeOpen.has(b.dataset.toggle)) timer = setTimeout(() => { treeOpen.add(b.dataset.toggle); saveTreeOpen(); renderTree(); }, 700); });
    b.parentElement.addEventListener('dragleave', () => clearTimeout(timer));
  });
  nav.querySelector('[data-fold-all]')?.addEventListener('click', () => { treeOpen.clear(); saveTreeOpen(); renderTree(); });
}

function renderCrumbs() {
  const parts = lib.folder === '/' ? [] : lib.folder.slice(1).split('/');
  const items = [['/', 'Library'], ...parts.map((p, i) => ['/' + parts.slice(0, i + 1).join('/'), p])];
  $('#lib-crumbs').innerHTML = items.map(([path, name]) => `<li><a href="#" data-path="${esc(path)}">${esc(name)}</a></li>`).join('');
  $('#lib-crumbs').querySelectorAll('a').forEach(a => { a.onclick = e => { e.preventDefault(); libGo(a.dataset.path); }; dropTarget(a, a.dataset.path); });
  if (lib.level && lib.level !== 'internal') $('#lib-crumbs').insertAdjacentHTML('beforeend', `<li class="lvl-crumb"><span class="privacy-badge ${lib.level}">${BADGE_SVG}<span>${LEVELS[lib.level].label}</span></span></li>`);
}

/** The ⋮ of the toolbar: what you can do with the folder you are in, and how its list is ordered. */
function libFolderToolsMenu(btn) {
  const folder = lib.folder, name = folder === '/' ? 'Library' : folder.split('/').pop();
  const zipName = name + '-' + new Date().toLocaleDateString('sv-SE') + '.zip';
  const owner = folder !== '/' && state.spaces.find(x => x.id && x.folder === folder);
  const ask = () => { location.hash = '#chat'; const i = $('#input'); i.value = folder === '/' ? 'From my library: ' : `From my documents in ${folder}: `; autosize(); i.focus(); saveDraft(); };
  const sortItem = (k, label) => ({ label: (lib.sort.k === k ? '✓ ' : '') + t(label), run: () => libSortBy(k, lib.sort.k === k ? lib.sort.d : 1) });
  const items = [
    { label: folder === '/' ? t('Ask about my library') : t('Ask about this folder'), run: ask },
    ...(folder === '/' ? [] : [libPinItem(folder)]),
    ...(folder === '/' || lib.readonly ? [] : [owner ? { label: t('Open space'), run: () => { location.hash = '#chat/' + owner.slug; } } : { label: t('New space here'), run: () => openSpaceEditor(null, { folder, name }) }]),
    { label: t('Download zip'), href: `api/library/zip?folder=${encodeURIComponent(folder)}`, download: zipName },
    ...(folder === '/' || lib.readonly ? [] : [
      { label: t('Share…'), run: () => openShare({ folder }, name) },
      { label: t('Rename or move'), run: () => libInline(folder, t('Folder path'), async v => { const { folder: nf } = await post('api/library/folder/move', { from: folder, to: v }); toast(t('Folder renamed')); libGo(nf); }) },
    ]),
    { sep: true },
    { label: t('Sort by'), head: true },
    sortItem('name', 'Name'), sortItem('kind', 'Type'), sortItem('size', 'Size'), sortItem('changed', 'Modified'),
    { sep: true },
    { label: t('Shares'), run: () => openSharesManager() },
    { label: t('Recent changes'), run: () => showLibRecent() },
    { label: lib.trash ? t('Trash ({n})', { n: lib.trash }) : t('Trash'), run: () => showLibTrash() },
    ...(folder === '/' || lib.readonly ? [] : [{ sep: true }, { label: t('Delete this folder'), danger: true, run: () => {
      const node = lib.tree.find(x => x.path === folder), n = node ? node.total : 0;
      libConfirm(btn, n ? t('Delete {name} with its {n} files?', { name, n }) : t('Delete {name}?', { name }), async () => {
        try { const r = await post('api/library/folder/delete', { path: folder, recursive: true }); toast(r.deleted_files ? t('Folder moved to the trash: restorable for {n} days', { n: 30 }) : t('Folder deleted')); libGo(folder.split('/').slice(0, -1).join('/') || '/'); } catch (err) { toast(err.message); }
      });
    } }]),
  ];
  openRowMenu(btn, items);
}
/** A destructive action needs a second, explicit click: a small bar under the toolbar. */
function libConfirm(anchor, message, onYes) {
  document.querySelector('.lib-confirm')?.remove();
  const bar = document.createElement('div'); bar.className = 'lib-confirm'; bar.setAttribute('role', 'alertdialog');
  bar.innerHTML = `<span></span><span class="spacer"></span><button class="btn small danger" type="button" data-y>${esc(t('Delete'))}</button><button class="btn small" type="button" data-n>${esc(t('Cancel'))}</button>`;
  bar.firstElementChild.textContent = message;
  bar.querySelector('[data-n]').onclick = () => bar.remove();
  bar.querySelector('[data-y]').onclick = () => { bar.remove(); onYes(); };
  $('#lib-toolbar').after(bar); bar.querySelector('[data-n]').focus();
}
function libSortBy(k, d) {
  lib.sort = { k, d }; try { localStorage.setItem(LSK + 'talixio.lib.sort', JSON.stringify(lib.sort)); } catch {}
  libViewRefresh();
}


/** The library's trash: files and folders deleted in the last 30 days, restorable where they were. */
async function showLibTrash() {
  const d = $('#trash-dialog');
  const { items, days } = await api('api/library/trash');
  const left = until => Math.max(0, Math.ceil((until - Date.now() / 1000) / 86400));
  $('#trash-note').textContent = items.length ? t('Deleted files stay here {n} days, then are deleted for good. They are not searched meanwhile.', { n: days }) : '';
  $('#trash-list').innerHTML = items.length ? items.map((x, i) => {
    const when = t('deleted {date}, {n} days left', { date: fmtDate(x.deleted_at), n: left(x.until) });
    return x.type === 'file'
      ? `<div class="trash-item">${CITE_SVG}<b>${esc(x.name)}</b><button class="btn small" type="button" data-i="${i}">${esc(t('Restore'))}</button>
          <span class="muted small">${esc(t('from {folder}', { folder: x.folder }))} · ${esc(fmtSize(x.size))} · ${esc(when)}</span></div>`
      : `<div class="trash-item">${icon('folder')}<b>${esc(x.path)}</b><button class="btn small" type="button" data-i="${i}">${esc(t('Restore'))}</button>
          <span class="muted small">${esc(t(x.files === 1 ? 'folder with 1 file' : 'folder with {n} files', { n: x.files }))} (${esc(x.names.join(', '))}${x.files > x.names.length ? ', …' : ''}) · ${esc(fmtSize(x.size))} · ${esc(when)}</span></div>`;
  }).join('') : `<p class="muted">${esc(t('The trash is empty.'))}</p>`;
  $('#trash-list').querySelectorAll('[data-i]').forEach(b => b.onclick = async () => {
    const x = items[+b.dataset.i];
    try {
      const r = await post('api/library/trash/restore', x.type === 'file' ? { id: x.id } : { folder: x.path, at: x.deleted_at });
      toast(t('Restored to {folder}', { folder: r.folder })); showLibTrash(); loadLibrary();
    } catch (e) { toast(e.message); }
  });
  const empty = $('#trash-empty');
  empty.hidden = !items.length; empty.dataset.confirm = ''; empty.textContent = t('Empty the trash');
  empty.onclick = async () => {
    if (empty.dataset.confirm !== '1') { empty.dataset.confirm = '1'; empty.textContent = t('Delete them for good?'); return; }
    try { const r = await post('api/library/trash/empty'); toast(t('{n} files deleted for good', { n: r.deleted })); showLibTrash(); loadLibrary(); } catch (e) { toast(e.message); }
  };
  $('#trash-close').onclick = () => d.close();
  if (!d.open) d.showModal();
}

// ---- recent changes: what was created or changed lately, and by whom ----
const RECENT_RANGES = [[1, 'Last hour'], [24, 'Today'], [48, '2 days'], [168, '7 days']];
const RECENT_BY = { you: 'you', assistant: 'the assistant', routine: 'a routine', webdav: 'the network drive', share: 'a share' };
let recentHours = 24;
async function showLibRecent(hours = recentHours) {
  const d = $('#recent-dialog');
  recentHours = hours;
  let r;
  try { r = await api('api/library/recent?hours=' + hours); } catch (e) { toast(e.message); return; }
  $('#recent-range').innerHTML = RECENT_RANGES.map(([h, l]) => `<button class="rchip${h === hours ? ' on' : ''}" type="button" data-h="${h}" aria-pressed="${h === hours}">${esc(t(l))}</button>`).join('');
  $('#recent-range').querySelectorAll('[data-h]').forEach(b => b.onclick = () => showLibRecent(+b.dataset.h));
  const muted = new Set(r.muted);
  $('#recent-list').innerHTML = r.items.length ? r.items.map((x, i) => {
    const what = t(x.change === 'created' ? 'created by {who}' : x.change === 'changed' ? 'changed by {who}' : x.change === 'moved' ? 'moved by {who}' : x.change === 'renamed' ? 'renamed by {who}' : 'restored by {who}', { who: t(RECENT_BY[x.changed_by] || x.changed_by) });
    return `<div class="trash-item recent-item${x.unseen ? ' unseen' : ''}">${CITE_SVG}<a href="#file/${x.id}" data-open="${i}"><b>${x.unseen ? '<span class="dot" title="' + esc(t('not opened since')) + '"></span>' : ''}${esc(x.name)}</b></a>
      <span class="row">${x.unseen ? `<button class="btn small" type="button" data-ack="${x.id}" title="${esc(t('Mark this change as seen'))}">${esc(t('Acknowledge'))}</button>` : ''}<button class="btn small btn-quiet" type="button" data-mute="${esc(x.folder)}" title="${esc(t('Notifications for this folder'))}">${esc(t(muted.has(x.folder) ? 'Notify again' : 'Stop notifying'))}</button></span>
      <span class="muted small">${esc(x.folder)} · ${esc(what)} · ${esc(fmtTime(x.changed))}</span></div>`;
  }).join('') : `<p class="muted">${esc(t('Nothing created or changed in that time.'))}</p>`;
  $('#recent-list').querySelectorAll('[data-open]').forEach(a => a.onclick = e => { e.preventDefault(); d.close(); openCited(r.items[+a.dataset.open].id); });
  $('#recent-list').querySelectorAll('[data-ack]').forEach(b => b.onclick = async () => {
    try { await post('api/library/recent/seen', { id: +b.dataset.ack }); showLibRecent(); } catch (e) { toast(e.message); }
  });
  $('#recent-list').querySelectorAll('[data-mute]').forEach(b => b.onclick = async () => {
    const f = b.dataset.mute;
    try { await post('api/library/recent/settings', muted.has(f) ? { unmute: f } : { mute: f }); showLibRecent(); } catch (e) { toast(e.message); }
  });
  $('#recent-muted').textContent = r.muted.length ? t('No notifications for: {list}', { list: r.muted.join(', ') }) : '';
  const sel = $('#recent-notify'); sel.value = r.notify;
  sel.onchange = async () => { try { await post('api/library/recent/settings', { notify: sel.value }); toast(t('Saved')); } catch (e) { toast(e.message); } };
  $('#recent-seen').onclick = async () => { try { await post('api/library/recent/seen'); showLibRecent(); } catch (e) { toast(e.message); } };
  $('#recent-close').onclick = () => d.close();
  if (!d.open) d.showModal();
}


// ---- shared links (documents for people outside) ----
const SHARE_STATE = { active: 'active', expired: 'expired', revoked: 'revoked', missing: 'document deleted' };
function shareLine(s, opts = {}) {
  const until = s.expires ? t('until {date}', { date: fmtDate(s.expires) }) : t('no end date');
  const seen = s.views ? t(s.views === 1 ? 'opened once, last {when}' : 'opened {n} times, last {when}', { n: s.views, when: fmtTime(s.last_access) }) : t('not opened yet');
  const el = document.createElement('div'); el.className = 'share-line ' + s.state;
  el.innerHTML = `<div class="sl-main">${opts.withName ? `<b>${s.file_id ? '' : '📁 '}${esc(s.path || s.name)}</b>` : ''}
      <div>${s.label ? `<span class="sl-for">${esc(t('For {who}', { who: s.label }))}</span>` : `<span class="muted">${esc(t('Link'))} #${s.id}</span>`}
      <span class="pill ${s.state === 'active' ? 'on' : 'off'}">${esc(SHARE_STATE[s.state] || s.state)}</span></div>
      <div class="muted small"><span>${esc(until)}</span> · <span>${esc(seen)}</span>${s.password ? ` · <span>${esc(t('password'))}</span>` : ''}${s.download ? '' : ` · <span>${esc(t('view only'))}</span>`}${s.created_by === 'assistant' ? ` · <span>${esc(t('made by the assistant'))}</span>` : ''}</div>
      <div class="sl-log" hidden></div></div>
    <div class="sl-acts">${s.state === 'active' ? `<button class="btn small btn-primary" data-a="copy" type="button">Copy link</button>
      <a class="btn small" data-a="mail" href="mailto:?subject=${encodeURIComponent(s.name)}&body=${encodeURIComponent((s.message ? s.message + '\n\n' : '') + s.url)}">Email</a>
      <button class="btn small" data-a="extend" type="button" title="30 more days from today">+30 days</button>` : ''}
      <button class="btn small btn-quiet" data-a="log" type="button">Who opened it</button>
      ${s.state === 'active' ? '<button class="btn small btn-quiet danger" data-a="revoke" type="button">Revoke</button>' : ''}</div>`;
  const q = a => el.querySelector(`[data-a=${a}]`);
  q('copy')?.addEventListener('click', () => copyText(s.url));
  q('extend')?.addEventListener('click', async () => { try { await post(`api/shares/${s.id}`, { days: 30 }); toast('Extended by 30 days from today.'); opts.refresh?.(); } catch (e) { toast(e.message); } });
  q('revoke')?.addEventListener('click', async e => {
    const b = e.currentTarget;
    if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = 'Revoke now?'; return; }
    try { await post(`api/shares/${s.id}/revoke`); toast('Link revoked: it no longer opens.'); opts.refresh?.(); } catch (err) { toast(err.message); }
  });
  q('log').addEventListener('click', async () => {
    const box = el.querySelector('.sl-log');
    if (!box.hidden) { box.hidden = true; return; }
    const { log } = await api(`api/shares/${s.id}/log`);
    const what = { open: 'opened the page', view: 'viewed', download: 'downloaded', zip: 'downloaded everything' };
    box.innerHTML = log.length ? `<ul>${log.map(l => `<li><span class="muted small">${esc(fmtTime(l.ts))}</span> ${esc(t(what[l.action] || l.action))}${l.name ? ' ' + esc(l.name) : ''} <span class="muted small" title="${esc(l.agent)}">${esc(l.ip)}</span></li>`).join('')}</ul>` : `<p class="muted small">${esc(t('Nobody has opened it yet.'))}</p>`;
    box.hidden = false;
  });
  return el;
}

/** A Confidential space's documents: password required, 30 days at most. A Secret one's: not shared. */
function shareLevel(level) {
  const note = $('#sh-level'), days = $('#sh-days');
  note.hidden = level === 'internal'; note.className = 'sh-level ' + level;
  note.innerHTML = level === 'secret' ? SHIELD_SVG + '<span>Secret space: nothing from it can be shared outside.</span>'
    : level === 'confidential' ? SHIELD_SVG + '<span>Confidential space: a password of at least 10 characters is required, and the link ends within 30 days.</span>' : '';
  $('#sh-password').required = level === 'confidential';
  $('#sh-password').minLength = level === 'confidential' ? 10 : 4;
  $('#sh-password').placeholder = level === 'confidential' ? 'Required' : 'Optional';
  for (const o of days.options) o.hidden = level !== 'internal' && (o.value === '0' || +o.value > 30);
  if (level !== 'internal' && (days.value === '0' || +days.value > 30)) days.value = '7';
  $('#sh-form').querySelector('[type=submit]').disabled = level === 'secret';
}

/** Share one file ({file: id}) or a folder ({folder: path}): its links, and a form for a new one. */
async function openShare(what, name) {
  const dlg = $('#share-dialog');
  $('#sh-title').textContent = t('Share "{name}"', { name });
  $('#sh-what').textContent = what.folder ? t('The folder {path} and its subfolders, as they are when the link is opened.', { path: what.folder }) : t('This document only.');
  const refresh = async () => {
    const { shares, base, level } = await api('api/shares?scope=active&' + (what.file ? 'file=' + what.file : 'folder=' + encodeURIComponent(what.folder)));
    shareLevel(level || 'internal');
    const box = $('#sh-existing'); box.innerHTML = '';
    if (!base) box.innerHTML = `<p class="small error">${esc(t('The app does not know its public address yet: set it in Settings → Assistant → Public address.'))}</p>`;
    if (shares.length) { const h = document.createElement('h4'); h.textContent = t('Active links'); box.append(h); }
    for (const s of shares) box.append(shareLine(s, { refresh }));
  };
  $('#sh-form').reset();
  $('#sh-form').onsubmit = async e => {
    e.preventDefault();
    try {
      const { share } = await post('api/shares', { ...what, label: $('#sh-label').value, message: $('#sh-message').value, days: +$('#sh-days').value,
        password: $('#sh-password').value, download: $('#sh-download').checked, notify: $('#sh-notify').checked });
      copyText(share.url);
      toast('Link created and copied.');
      $('#sh-form').reset(); refresh(); loadLibrary().catch(() => {});
    } catch (err) { toast(err.message); }
  };
  $('#sh-close').onclick = () => dlg.close();
  await refresh().catch(e => toast(e.message));
  dlg.showModal();
}

async function openSharesManager() {
  const dlg = $('#shares-dialog');
  const refresh = async () => {
    const { shares } = await api('api/shares?scope=' + ($('#shs-all').checked ? 'all' : 'active'));
    const box = $('#shs-list'); box.innerHTML = '';
    if (!shares.length) box.innerHTML = `<div class="placeholder">${esc(t('No shared links. Open a document or a folder and press Share.'))}</div>`;
    for (const s of shares) box.append(shareLine(s, { withName: true, refresh }));
  };
  $('#shs-all').onchange = () => refresh().catch(e => toast(e.message));
  $('#shs-close').onclick = () => dlg.close();
  await refresh().catch(e => toast(e.message));
  dlg.showModal();
}
$('#viewer-share').onclick = () => lib.file && openShare({ file: lib.file.id }, lib.file.name);
const isVideo = f => (f.mime || '').startsWith('video/');
const Library_join = (folder, name) => (folder === '/' ? '' : folder) + '/' + name;

// A small action menu anchored under a row's "⋯" button (desktop). items: {label, run?, href?, download?, danger?, sep?}.
let rowMenuEl = null;
function closeRowMenu() { rowMenuEl?.remove(); rowMenuEl = null; }
function openRowMenu(btn, items) {
  const open = rowMenuEl && rowMenuEl._btn === btn; closeRowMenu();
  if (open) return; // a second click on the same button closes it
  const m = document.createElement('div'); m.className = 'row-menu'; m.setAttribute('role', 'menu'); m._btn = btn;
  for (const it of items) {
    if (it.sep) { const s = document.createElement('div'); s.className = 'row-menu-sep'; m.append(s); continue; }
    if (it.head) { const h = document.createElement('div'); h.className = 'row-menu-head'; h.textContent = it.label; m.append(h); continue; }
    const a = document.createElement(it.href ? 'a' : 'button');
    if (it.href) { a.href = it.href; if (it.download) a.setAttribute('download', it.download); if (it.target) { a.target = it.target; a.rel = 'noopener'; } } else a.type = 'button';
    a.className = 'row-menu-item' + (it.danger ? ' danger' : ''); a.setAttribute('role', 'menuitem'); a.textContent = it.label;
    a.addEventListener('click', e => { e.stopPropagation(); if (!it.href) e.preventDefault(); closeRowMenu(); it.run?.(); });
    m.append(a);
  }
  document.body.append(m);
  const r = btn.getBoundingClientRect();
  m.style.top = Math.max(8, Math.min(r.bottom + 4, innerHeight - m.offsetHeight - 8)) + 'px';
  m.style.left = Math.max(8, Math.min(r.right - m.offsetWidth, innerWidth - m.offsetWidth - 8)) + 'px';
  rowMenuEl = m;
}
document.addEventListener('click', e => { if (!e.target.closest('.row-menu')) closeRowMenu(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape' && rowMenuEl) { e.stopPropagation(); closeRowMenu(); } }, true);
window.addEventListener('resize', closeRowMenu);
window.addEventListener('scroll', closeRowMenu, true);

// Redraw whatever the library is showing: the regex results when a name search is open, else the folder.
function libRefresh() { if (libRegex.on) { libRegexSearch(libRegex.q, libRegex.folder); loadLibrary().catch(() => {}); } else loadLibrary(); }
const libRename = f => libInline(f.name, t('New name'), async v => { if (await withReplace(r => post(`api/files/${f.id}/rename`, { name: v, ...r }))) { toast(t('Renamed')); libRefresh(); } }, false);
/** A file's ⋮ and right-click menu. 1.93.0: open it (to edit, full screen, in a new browser tab), its versions, favourite,
 *  duplicate, then the actions it had. */
function libFileMenu(btn, f) {
  const ro = lib.readonly || isReadonly(f.folder);
  const editable = !ro && (f.note || (f.kind === 'text' && !/\.(html?|eml)$/i.test(f.name)));
  openRowMenu(btn, [
    { label: t('Open'), run: () => openFile(f.id) },
    ...(editable ? [{ label: t('Edit'), run: () => libOpenToEdit(f.id) }] : []),
    { label: t('Full screen'), run: () => openFile(f.id, { full: true }) },
    { label: t('Open in a new tab'), href: previewUrl(f), target: '_blank' },
    { label: t('Versions'), run: () => libOpenVersions(f) },
    { label: libFaved(f.id) ? t('Remove from the favourites') : t('Add to the favourites'), run: () => libToggleFav(f) },
    { sep: true },
    ...(ro ? [] : [
      { label: t('Rename'), run: () => libRename(f) },
      { label: t('Move to…'), run: () => libInline(f.folder, t('Folder'), async v => { if (await withReplace(r => post(`api/files/${f.id}/move`, { folder: v, ...r }))) { toast(t('Moved to {folder}', { folder: v })); libRefresh(); } }, true) },
      { label: t('Duplicate'), run: () => libDuplicate(f) },
    ]),
    { label: t('Download'), href: `api/files/${f.id}/file/${encodeURIComponent(f.name)}?download=1`, download: f.name },
    { label: t('Share…'), run: () => openShare({ file: f.id }, f.name) },
    ...(ro ? [] : [{ sep: true },
      { label: t('Delete'), danger: true, run: async () => { try { await post(`api/files/${f.id}/delete`); toast(t('Moved to the trash')); ftabRemove(f.id); libRefresh(); } catch (e) { toast(e.message); } } }]),
  ]);
}
async function libOpenToEdit(id) { await openFile(id); if (lib.file?.id === id) viewerEdit(); }
async function libDuplicate(f) {
  try { const { file } = await post(`api/files/${f.id}/copy`); toast(t('Duplicated as {name}', { name: file.name })); libRefresh(); } catch (e) { toast(e.message); }
}
/** The file opened on its versions, or a word when it has none. */
async function libOpenVersions(f) {
  let list = [];
  try { ({ versions: list } = await api(`api/files/${f.id}/versions`)); } catch (e) { toast(e.message); return; }
  if (!list.length) { toast(t('No earlier version of this file.')); return; }
  await openFile(f.id);
  for (let i = 0; i < 40 && lib.file?.id === f.id; i++) { // showVersions fills the box once its list is in
    const box = $('#viewer-versions');
    if (box && !box.hidden) { box.open = true; box.scrollIntoView({ block: 'nearest' }); return; }
    await new Promise(r => setTimeout(r, 50));
  }
}
function libFolderMenu(btn, folder, total) {
  const name = folder.split('/').pop();
  openRowMenu(btn, [
    { label: t('Open'), run: () => libGo(folder) },
    libPinItem(folder),
    { label: t('New file here'), run: () => newFileDialog(folder) },
    { label: t('New folder here'), run: () => libInline(folder + '/', t('New folder path'), async v => { const { folder: nf } = await post('api/library/folder', { path: v }); toast(t('Folder created')); libGo(nf); }, true) },
    { label: t('Rename or move'), run: () => libInline(folder, t('Folder path'), async v => { const { folder: nf } = await post('api/library/folder/move', { from: folder, to: v }); toast(t('Folder renamed')); libGo(nf); }, true) },
    { label: t('Download zip'), href: `api/library/zip?folder=${encodeURIComponent(folder)}`, download: name + '.zip' },
    { sep: true },
    { label: t('Delete'), danger: true, run: async () => { if (!confirm(t('Delete the folder “{name}”{n}?', { name, n: total ? t(' and its {n} files', { n: total }) : '' }))) return; try { const r = await post('api/library/folder/delete', { path: folder, recursive: true }); toast(r.deleted_files ? t('Folder moved to the trash') : t('Folder deleted')); libRefresh(); } catch (e) { toast(e.message); } } },
  ]);
}

function fileLabel(f) {
  const ext = (f.name.match(/\.([a-z0-9]{1,4})$/i) || [])[1];
  return f.note ? 'NOTE' : isVideo(f) ? 'VID' : ['text', 'office'].includes(f.kind) && ext ? ext.toUpperCase() : KIND_LABEL[f.kind] || 'FILE';
}
/** The badge's text: three letters, as the socle's (DOC, XLS…). */
const FT_SHORT = { DOCX: 'DOC', XLSX: 'XLS', PPTX: 'PPT', JPEG: 'JPG', HTML: 'HTM', NOTE: 'MD', MARK: 'MD', JSON: 'JS', YAML: 'YML' };
/** The socle's file-type badge class (.ft.pdf/.doc/.xls/.md/.img) for a file. */
function fileFt(f) {
  const ext = ((f.name.match(/\.([a-z0-9]{1,5})$/i) || [])[1] || '').toLowerCase();
  if (f.kind === 'pdf' || ext === 'pdf') return 'pdf';
  if (f.kind === 'image') return 'img';
  if (['xlsx', 'xls', 'ods', 'csv', 'tsv'].includes(ext)) return 'xls';
  if (['docx', 'doc', 'odt', 'rtf', 'pptx', 'ppt', 'odp'].includes(ext)) return 'doc';
  return 'md';
}
const fmtDayTime = ts => new Date(ts * 1000).toLocaleString(LOCALE, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });

function fileRow(f, sub, keepCols = false) {
  const el = document.createElement('div'); el.className = 'lib-row'; el.draggable = true; el.tabIndex = 0; el.setAttribute('role', 'button');
  const label = fileLabel(f), cols = !sub || keepCols; // search results keep their own layout; the flat listing keeps the table, with the folder as a subtitle
  if (cols) el.dataset.id = f.id;
  const ft = fileFt(f); // a coloured type badge in the lists, the thumbnail on tiles
  const ico = (f.kind === 'image' || f.kind === 'pdf') && lib.view === 'tiles' ? `<img src="api/files/${f.id}/thumb" alt="" loading="lazy">` : FT_SHORT[label] || label.slice(0, 4);
  const status = f.status === 'pending' || f.status === 'processing' ? '<span class="pill pending">reading…</span>' : f.status === 'failed' ? '<span class="pill failed">unreadable</span>' : '';
  const who = f.changed_by ? t(RECENT_BY[f.changed_by] || f.changed_by) : '';
  el.innerHTML = (cols ? `<span class="c-pick"><input type="checkbox" class="pick" aria-label="${esc(t('Select {name}', { name: f.name }))}"></span>` : '')
    + `<span class="ico${ft ? ' ft ' + ft : ''}">${ico}</span><span class="name"><b>${esc(f.name)}</b><span class="${sub ? 'snippet' : ''}">${sub ? esc(sub) : `${fmtSize(f.size)} · ${fmtDate(f.changed || f.created)}${f.duration ? ' · ' + Math.round(f.duration / 60) + ' min' : ''}`}</span></span>`
    + (cols ? `<span class="c-type">${esc(label)}</span><span class="c-size">${esc(fmtSize(f.size))}</span><span class="c-mod" title="${esc(fmtDayTime(f.changed || f.created))}">${esc(fmtDate(f.changed || f.created))}</span><span class="c-by no-i18n">${esc(who)}</span>` : '')
    + `<span class="row-end">${status}${lib.shared?.files?.includes(f.id) ? `<span class="shared-mark" title="${esc(t('Shared by link'))}">${icon('link')}</span>` : ''}<a class="btn btn-quiet icon dl" href="api/files/${f.id}/file/${encodeURIComponent(f.name)}?download=1" download="${esc(f.name)}" aria-label="Download ${esc(f.name)}" title="Download">${icon('download')}</a>`
    + (lib.readonly ? '' : `<button type="button" class="btn btn-quiet icon kebab" aria-label="${esc(t('Actions'))}" aria-haspopup="menu" title="${esc(t('Actions'))}">${icon('ellipsis')}</button>`) + `</span>`;
  el.querySelector('.dl').onclick = e => e.stopPropagation();
  el.querySelector('.kebab')?.addEventListener('click', e => { e.stopPropagation(); libFileMenu(e.currentTarget, f); });
  const sg = f.suggestion;
  if (sg) { // where it would go: one click to file it, or edit, or dismiss
    const target = (sg.folder !== f.folder ? sg.folder + '/' : '') + (sg.name !== f.name ? sg.name : (sg.folder !== f.folder ? '' : sg.name));
    const box = document.createElement('div'); box.className = 'suggest-file';
    box.innerHTML = `<span class="muted small" title="${esc(sg.why || '')}">${sg.by === 'similar' ? 'Like your other documents' : 'Suggested'}${sg.confidence === 'high' ? '' : ' (not sure)'}: </span>`
      + `<b class="small">→ ${esc(target.replace(/\/$/, ''))}</b>`
      + `<span class="acts"><button class="btn small btn-primary" data-s="ok" type="button">File it</button><button class="btn small" data-s="edit" type="button">Change…</button><button class="btn small btn-quiet" data-s="no" type="button" aria-label="Dismiss" title="Leave it here">✕</button></span>`;
    box.onclick = e => e.stopPropagation();
    box.querySelector('[data-s=ok]').onclick = async () => { try { await post(`api/files/${f.id}/file-it`); toast(`Filed in ${sg.folder}`); loadLibrary(); } catch (e) { toast(e.message); } };
    box.querySelector('[data-s=no]').onclick = async () => { try { await post(`api/files/${f.id}/dismiss`); loadLibrary(); } catch (e) { toast(e.message); } };
    box.querySelector('[data-s=edit]').onclick = () => libInline(Library_join(sg.folder, sg.name), 'Folder and name', async v => {
      const i = v.lastIndexOf('/'); await post(`api/files/${f.id}/file-it`, { folder: v.slice(0, i) || '/', name: v.slice(i + 1) }); toast('Filed'); loadLibrary();
    }, false);
    el.classList.add('has-suggestion'); el.append(box);
  }
  const th = el.querySelector('.ico img'); if (th) th.onerror = () => th.replaceWith(label);
  if (cols) {
    const cb = el.querySelector('.pick'); cb.checked = lib.picked.has(f.id);
    cb.onclick = e => { e.stopPropagation(); libPick(f.id, cb.checked, e.shiftKey); };
  }
  el.onclick = e => {
    if (cols && (e.ctrlKey || e.metaKey)) return libPick(f.id, !lib.picked.has(f.id), false); // explorer: Ctrl/Cmd-click selects
    if (cols && e.shiftKey && lib.last != null) return libPick(f.id, true, true);
    if (cols && lib.picked.size && isPhone()) return libPick(f.id, !lib.picked.has(f.id), false); // phone: once selecting, a tap selects
    if (cols && isPhone() && lib.view !== 'tiles' && e.target.closest('.ico')) return libPick(f.id, !lib.picked.has(f.id), false); // phone: the icon selects
    if (cols && libPrevOn() && !e.target.closest('.kebab,.pick')) { libCur(f.id); return; } // preview pane: a click shows it, a double click opens
    openFile(f.id);
  };
  if (cols) el.ondblclick = () => { if (libPrevOn()) openFile(f.id); };
  el.onkeydown = e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); if (e.key === ' ' && cols) libPick(f.id, !lib.picked.has(f.id), false); else openFile(f.id); } };
  el.addEventListener('dragstart', e => {
    const ids = cols && lib.picked.has(f.id) && lib.picked.size > 1 ? [...lib.picked] : [f.id]; // drag the whole selection
    e.dataTransfer.setData('text/x-talixio-file', String(f.id)); e.dataTransfer.setData('text/x-talixio-files', ids.join(',')); e.dataTransfer.effectAllowed = 'move';
  });
  return el;
}

const SORT_COLS = [['name', 'Name'], ['kind', 'Type'], ['size', 'Size'], ['changed', 'Modified'], ['by', 'By']];
const kindOf = f => isVideo(f) ? 'video' : f.kind || 'other';
const LIB_KINDS = [['', 'All types'], ['pdf', 'PDF'], ['office', 'Office'], ['text', 'Text and notes'], ['image', 'Images'], ['audio', 'Audio'], ['video', 'Video'], ['other', 'Other']];
const LIB_WHEN = [['', 'Any date'], ['1', 'Today'], ['7', 'Last 7 days'], ['30', 'Last 30 days'], ['365', 'Last year']];
const LIB_STATE = [['', 'Any state'], ['shared', 'Shared by link'], ['problem', 'Unreadable or being read'], ['suggested', 'With a suggested place']];
const LIB_VIEWS = [['details', 'Details'], ['list', 'Compact list'], ['tiles', 'Tiles']];
const LIB_GROUP = [['', 'No grouping'], ['kind', 'By type'], ['date', 'By date']];
const LIB_SORTS = [['name', 'Name'], ['kind', 'Type'], ['size', 'Size'], ['changed', 'Modified'], ['by', 'By']];
function libKeep(f) {
  const { kind, when, state } = lib.filter;
  if (kind && kindOf(f) !== kind) return false;
  if (when && (f.changed || f.created) < Date.now() / 1000 - (+when === 1 ? 86400 : +when * 86400)) return false;
  if (state === 'shared' && !lib.shared?.files?.includes(f.id)) return false;
  if (state === 'problem' && !['pending', 'processing', 'failed'].includes(f.status)) return false;
  if (state === 'suggested' && !f.suggestion) return false;
  return true;
}
/** Files cut into the groups the list shows: [[label|null, files]]. */
function libGroups(files) {
  if (!lib.group) return [[null, files]];
  const now = Date.now() / 1000, buckets = new Map();
  const labelOf = lib.group === 'kind' ? f => t(KIND_LABELS_LONG[kindOf(f)] || 'Other') : f => { const age = now - (f.changed || f.created); return age < 86400 ? t('Today') : age < 7 * 86400 ? t('This week') : age < 30 * 86400 ? t('This month') : t('Earlier'); };
  for (const f of files) { const l = labelOf(f); if (!buckets.has(l)) buckets.set(l, []); buckets.get(l).push(f); }
  const out = [...buckets.entries()];
  if (lib.group === 'kind') out.sort((a, b) => a[0].localeCompare(b[0]));
  else { const order = [t('Today'), t('This week'), t('This month'), t('Earlier')]; out.sort((a, b) => order.indexOf(a[0]) - order.indexOf(b[0])); }
  return out;
}
const KIND_LABELS_LONG = { pdf: 'PDF', office: 'Office', text: 'Text and notes', image: 'Images', audio: 'Audio', video: 'Video', other: 'Other' };
function libOrdered(list) {
  const { k, d } = lib.sort, cmp = (x, y) => (typeof x === 'string' ? x.localeCompare(y, undefined, { numeric: true, sensitivity: 'base' }) : x - y);
  const key = { name: f => f.name, kind: f => fileLabel(f), size: f => f.size, changed: f => f.changed || f.created, by: f => f.changed_by || '' }[k];
  const files = list.files.filter(libKeep).sort((a, b) => (cmp(key(a), key(b)) || cmp(a.name, b.name)) * d);
  const folders = [...list.folders].sort((a, b) => k === 'size' ? (a.total - b.total || cmp(a.name, b.name)) * d : k === 'changed' ? ((a.changed || 0) - (b.changed || 0) || cmp(a.name, b.name)) * d : cmp(a.name, b.name) * (k === 'name' ? d : 1)); // folders stay on top
  return { folders, files };
}

function renderList(list) {
  lib.data = list;
  const box = $('#lib-list'); box.innerHTML = '';
  box.classList.remove('v-details', 'v-list', 'v-tiles'); box.classList.add('v-' + lib.view);
  document.querySelectorAll('.lib-views [data-view]').forEach(b => { b.classList.toggle('on', b.dataset.view === lib.view); b.setAttribute('aria-pressed', b.dataset.view === lib.view); });
  const { folders, files } = libOrdered(list);
  const groups = libGroups(files);
  lib.rows = groups.flatMap(([, g]) => g.map(f => f.id));
  for (const id of [...lib.picked]) if (!lib.rows.includes(id)) lib.picked.delete(id); // gone, moved or deleted
  for (const pth of [...lib.pickedF]) if (!folders.some(x => x.path === pth)) lib.pickedF.delete(pth);
  if ((folders.length || files.length) && lib.view === 'details') {
    const head = document.createElement('div'); head.className = 'lib-cols'; head.setAttribute('role', 'row');
    head.innerHTML = `<span class="c-pick"><input type="checkbox" id="lib-pick-all" aria-label="${esc(t('Select all'))}"></span><span></span>`
      + SORT_COLS.map(([k, label]) => `<button type="button" class="col-${k}${lib.sort.k === k ? ' on' : ''}" data-sort="${k}" aria-sort="${lib.sort.k === k ? (lib.sort.d === 1 ? 'ascending' : 'descending') : 'none'}">${esc(t(label))}<i aria-hidden="true">${lib.sort.k === k ? (lib.sort.d === 1 ? '▲' : '▼') : ''}</i></button>`).join('') + '<span></span>';
    head.querySelectorAll('[data-sort]').forEach(b => b.onclick = () => libSortBy(b.dataset.sort, lib.sort.k === b.dataset.sort ? -lib.sort.d : 1));
    head.querySelector('#lib-pick-all').onclick = e => { lib.picked = new Set(e.target.checked ? lib.rows : []); lib.pickedF = new Set(e.target.checked ? folders.map(x => x.path) : []); lib.last = null; libSelUpdate(); };
    box.append(head);
  }
  for (const t of folders) {
    const el = document.createElement('a'); el.href = '#'; el.className = 'lib-row lib-folder';
    el.innerHTML = `<span class="c-pick"><input type="checkbox" class="pick" aria-label="${esc(window.t('Select'))}"></span><span class="ico folder">${icon('folder')}</span><span class="name"><b>${esc(t.name)}</b><span>${t.total} file${t.total === 1 ? '' : 's'}</span></span>`
      + `<span class="c-type">${esc(window.t('Folder'))}</span><span class="c-size">${esc(t.total === 1 ? window.t('1 file') : window.t('{n} files', { n: t.total }))}</span><span class="c-mod">${t.changed ? esc(fmtDate(t.changed)) : ''}</span><span class="c-by"></span>`
      + `<span class="row-end">${lib.shared?.folders?.includes(t.path) ? `<span class="shared-mark" title="${esc(window.t('Shared by link'))}">${icon('link')}</span>` : ''}`
      + (lib.readonly ? '' : `<button type="button" class="btn btn-quiet icon kebab" aria-label="${esc(window.t('Actions'))}" aria-haspopup="menu" title="${esc(window.t('Actions'))}">${icon('ellipsis')}</button>`) + `</span>`;
    el.dataset.path = t.path; el.dataset.total = t.total;
    const fcb = el.querySelector('.pick'); fcb.checked = lib.pickedF.has(t.path);
    fcb.onclick = e => { e.stopPropagation(); fcb.checked ? lib.pickedF.add(t.path) : lib.pickedF.delete(t.path); libSelUpdate(); };
    el.onclick = e => {
      e.preventDefault();
      if (e.ctrlKey || e.metaKey || ((lib.picked.size || lib.pickedF.size) && isPhone())) { lib.pickedF.has(t.path) ? lib.pickedF.delete(t.path) : lib.pickedF.add(t.path); libSelUpdate(); return; }
      libGo(t.path);
    };
    el.querySelector('.kebab')?.addEventListener('click', e => { e.preventDefault(); e.stopPropagation(); libFolderMenu(e.currentTarget, t.path, t.total); });
    dropTarget(el, t.path);
    box.append(el);
  }
  const ready = files.filter(f => f.suggestion);
  if (lib.folder === '/Inbox' && ready.length > 1) {
    const bar = document.createElement('div'); bar.className = 'suggest-bar';
    bar.innerHTML = `<span>${ready.length} documents have a suggested place.</span><button class="btn small btn-primary" type="button">File them all</button>`;
    bar.querySelector('button').onclick = async () => { try { const r = await post('api/library/file-all'); toast(`${r.filed} documents filed`); loadLibrary(); } catch (e) { toast(e.message); } };
    box.append(bar);
  }
  for (const [label, group] of groups) {
    if (label) { const h = document.createElement('div'); h.className = 'lib-group'; h.innerHTML = `<b>${esc(label)}</b><span>${group.length}</span>`; box.append(h); }
    for (const f of group) box.append(fileRow(f, lib.flat ? f.folder : undefined, true));
  }
  if (!folders.length && !files.length) box.innerHTML = list.files.length ? `<div class="placeholder">${esc(t('No file matches these filters.'))} <button class="btn small" type="button" data-clear>${esc(t('Clear the filters'))}</button></div>`
    : `<div class="placeholder">${lib.folder === '/' ? 'Your library is empty. Upload documents, or attach them in the chat: they land in Inbox.' : 'This folder is empty. Drop files here or use Upload.'}</div>`;
  box.querySelector('[data-clear]')?.addEventListener('click', libClearFilters);
  libChips();
  const bytes = files.reduce((a, f) => a + f.size, 0), parts = [];
  if (folders.length) parts.push(folders.length === 1 ? t('1 folder') : t('{n} folders', { n: folders.length }));
  if (files.length) parts.push((files.length === 1 ? t('1 file') : t('{n} files', { n: files.length })) + ' · ' + fmtSize(bytes));
  $('#lib-count').textContent = parts.join(' · ');
  libPrevApply();
  if (lib.flat) $('#lib-count').textContent += ' · ' + t('with all subfolders');
  libSelUpdate();
}

function libSetView(v) { lib.view = v; try { localStorage.setItem(LSK + 'talixio.lib.view', v); } catch {} libViewRefresh(); }
document.querySelectorAll('.lib-views [data-view]').forEach(b => b.onclick = () => libSetView(b.dataset.view));
function libClearFilters() { lib.filter = { kind: '', when: '', state: '' }; libViewRefresh(); }
const libFilterCount = () => ['kind', 'when', 'state'].filter(k => lib.filter[k]).length;
function libChips() {
  const chips = [['kind', LIB_KINDS], ['when', LIB_WHEN], ['state', LIB_STATE]].filter(([k]) => lib.filter[k])
    .map(([k, opts]) => `<span class="lib-chip">${esc(t(opts.find(o => o[0] === lib.filter[k])[1]))}<button type="button" data-chip="${k}" aria-label="${esc(t('Remove this filter'))}">✕</button></span>`);
  $('#lib-chips').innerHTML = chips.join('');
  $('#lib-chips').querySelectorAll('[data-chip]').forEach(b => b.onclick = () => { lib.filter[b.dataset.chip] = ''; libViewRefresh(); });
  const n = libFilterCount(); $('#lib-view-n').hidden = !n; $('#lib-view-n').textContent = n;
}
/** Redraw the list and the open panel after a filter, grouping or sort change. */
function libViewRefresh() { if (lib.data) renderList(lib.data); libPanelFill(); }
let libPanel = null;
function libPanelFill() {
  if (!libPanel) return;
  const opt = (name, list, cur) => list.map(([v, l]) => `<button type="button" class="lib-opt${cur === v ? ' on' : ''}" data-${name}="${esc(v)}" aria-pressed="${cur === v}">${esc(t(l))}</button>`).join('');
  const shown = lib.data ? lib.data.files.filter(libKeep).length : 0;
  libPanel.innerHTML = `<div class="lib-pop-sec"><b>${esc(t('Layout'))}</b><div class="lib-opts">${opt('view', LIB_VIEWS, lib.view)}</div></div>`
    + `<div class="lib-pop-sec"><b>${esc(t('Show'))}</b><div class="lib-opts">${opt('flat', [['', 'This folder'], ['1', 'Everything below']], lib.flat ? '1' : '')}</div></div>`
    + `<div class="lib-pop-sec"><b>${esc(t('Sort by'))}</b><div class="lib-opts">${LIB_SORTS.map(([k, l]) => `<button type="button" class="lib-opt${lib.sort.k === k ? ' on' : ''}" data-sortk="${k}" aria-pressed="${lib.sort.k === k}">${esc(t(l))}${lib.sort.k === k ? (lib.sort.d === 1 ? ' ▲' : ' ▼') : ''}</button>`).join('')}</div></div>`
    + `<div class="lib-pop-sec"><b>${esc(t('Group'))}</b><div class="lib-opts">${opt('group', LIB_GROUP, lib.group)}</div></div>`
    + `<div class="lib-pop-sec"><b>${esc(t('Type'))}</b><div class="lib-opts">${opt('kind', LIB_KINDS, lib.filter.kind)}</div></div>`
    + `<div class="lib-pop-sec"><b>${esc(t('Modified'))}</b><div class="lib-opts">${opt('when', LIB_WHEN, lib.filter.when)}</div></div>`
    + `<div class="lib-pop-sec"><b>${esc(t('State'))}</b><div class="lib-opts">${opt('state', LIB_STATE, lib.filter.state)}</div></div>`
    + `<div class="lib-pop-foot"><button type="button" class="btn small btn-quiet" data-clear${libFilterCount() ? '' : ' disabled'}>${esc(t('Clear the filters'))}</button><span class="spacer"></span><button type="button" class="btn small btn-primary" data-close>${esc(shown === 1 ? t('Show 1 file') : t('Show {n} files', { n: shown }))}</button></div>`;
  libPanel.querySelectorAll('[data-view]').forEach(b => b.onclick = () => libSetView(b.dataset.view));
  libPanel.querySelectorAll('[data-flat]').forEach(b => b.onclick = () => { lib.flat = b.dataset.flat === '1'; loadLibrary().then(libPanelFill).catch(e => toast(e.message)); });
  libPanel.querySelectorAll('[data-sortk]').forEach(b => b.onclick = () => libSortBy(b.dataset.sortk, lib.sort.k === b.dataset.sortk ? -lib.sort.d : 1));
  libPanel.querySelectorAll('[data-group]').forEach(b => b.onclick = () => { lib.group = b.dataset.group; try { localStorage.setItem(LSK + 'talixio.lib.group', lib.group); } catch {} libViewRefresh(); });
  for (const k of ['kind', 'when', 'state']) libPanel.querySelectorAll(`[data-${k}]`).forEach(b => b.onclick = () => { lib.filter[k] = b.dataset[k]; libViewRefresh(); });
  libPanel.querySelector('[data-clear]').onclick = libClearFilters;
  libPanel.querySelector('[data-close]').onclick = libPanelClose;
}
function libPanelClose() { libPanel?.remove(); libPanel = null; $('#lib-view-btn').setAttribute('aria-expanded', 'false'); }
$('#lib-view-btn').onclick = e => {
  e.stopPropagation();
  if (libPanel) return libPanelClose();
  libPanel = document.createElement('div'); libPanel.className = 'lib-pop'; libPanel.setAttribute('role', 'dialog'); libPanel.setAttribute('aria-label', t('Sort, group and filter the list'));
  document.body.append(libPanel); libPanelFill();
  $('#lib-view-btn').setAttribute('aria-expanded', 'true');
  const r = e.currentTarget.getBoundingClientRect();
  libPanel.style.top = Math.min(r.bottom + 6, innerHeight - libPanel.offsetHeight - 8) + 'px';
  libPanel.style.left = Math.max(8, Math.min(r.right - libPanel.offsetWidth, innerWidth - libPanel.offsetWidth - 8)) + 'px';
};
document.addEventListener('click', e => { if (libPanel && !e.composedPath().some(x => x === libPanel || x.id === 'lib-view-btn')) libPanelClose(); }); // composedPath: the clicked button may already be redrawn
document.addEventListener('keydown', e => { if (e.key === 'Escape' && libPanel) { e.stopPropagation(); libPanelClose(); } }, true);

/** Select or deselect a file; with Shift, the whole range from the last one touched. */
function libPick(id, on, range) {
  if (range && lib.last != null && lib.rows.includes(lib.last)) {
    const a = lib.rows.indexOf(lib.last), b = lib.rows.indexOf(id);
    for (const x of lib.rows.slice(Math.min(a, b), Math.max(a, b) + 1)) on ? lib.picked.add(x) : lib.picked.delete(x);
  } else on ? lib.picked.add(id) : lib.picked.delete(id);
  lib.last = id; libSelUpdate();
}
/** The selection replaces the toolbar (same height) and ticks the rows. */
const libSelCount = () => lib.picked.size + lib.pickedF.size;
function libSelUpdate() {
  const n = libSelCount();
  $('#lib-toolbar').hidden = !!n; $('#lib-selbar').hidden = !n;
  document.querySelector('.lib-confirm')?.remove();
  $('#lib-view-wrap')?.classList.toggle('selecting', !!n);
  $('#lib-list').classList.toggle('selecting', !!n);
  $('#lib-list').querySelectorAll('.lib-row[data-id]').forEach(r => { const on = lib.picked.has(+r.dataset.id); r.classList.toggle('sel', on); r.querySelector('.pick').checked = on; });
  $('#lib-list').querySelectorAll('.lib-folder').forEach(r => { const on = lib.pickedF.has(r.dataset.path); r.classList.toggle('sel', on); const cb = r.querySelector('.pick'); if (cb) cb.checked = on; });
  if (n === 1 && lib.picked.size === 1 && libPrevOn()) { lib.cur = [...lib.picked][0]; libPrevApply(); }
  const all = $('#lib-pick-all');
  const total = lib.rows.length + (lib.data?.folders?.length || 0);
  if (all) { all.checked = n > 0 && n === total; all.indeterminate = n > 0 && n < total; }
  if (n) {
    $('#lib-sel-n').textContent = n === 1 ? t('1 selected') : t('{n} selected', { n });
    const zip = $('#lib-sel-zip'); zip.href = `api/library/zip?folder=/&ids=${[...lib.picked].join(',')}` + (lib.pickedF.size ? `&paths=${[...lib.pickedF].map(encodeURIComponent).join('|')}` : ''); zip.setAttribute('download', 'library-selection.zip');
    $('#lib-sel-move').hidden = !!lib.readonly; $('#lib-sel-del').hidden = !!lib.readonly || lib.pickedF.size > 0; // a folder is deleted on its own: it takes its files with it
  }
}
$('#lib-sel-clear').onclick = () => { lib.picked.clear(); lib.pickedF.clear(); lib.last = null; libSelUpdate(); };
$('#lib-sel-move').onclick = () => libInline(lib.folder, t('Move {n} items to which folder?', { n: libSelCount() }), async v => {
  let done = 0, failed = 0;
  if (lib.picked.size) { const r = await post('api/files/bulk', { ids: [...lib.picked], action: 'move', folder: v }); done += r.done; failed += r.failed?.length || 0; }
  for (const from of lib.pickedF) { // a folder moves with its content, under the same name
    try { await post('api/library/folder/move', { from, to: (v === '/' ? '' : v.replace(/\/+$/, '')) + '/' + from.split('/').pop() }); done++; } catch (err) { failed++; toast(err.message); }
  }
  toast(t('{n} moved', { n: done }) + (failed ? ' · ' + failed + ' ' + t('failed') : '')); lib.picked.clear(); lib.pickedF.clear(); loadLibrary();
}, true);
$('#lib-sel-del').onclick = e => libConfirm(e.currentTarget, t('Delete {n}?', { n: lib.picked.size }), async () => {
  try { const r = await post('api/files/bulk', { ids: [...lib.picked], action: 'delete' }); toast(t('{n} moved to the trash', { n: r.done })); lib.picked.clear(); loadLibrary(); } catch (err) { toast(err.message); }
});
document.addEventListener('keydown', e => {
  if (e.key !== 'Escape' || !libSelCount() || $('#view-library').hidden || document.querySelector('dialog[open]') || !$('#viewer').hidden || rowMenuEl) return;
  if (document.activeElement?.closest?.('input,textarea,select')) return;
  lib.picked.clear(); lib.pickedF.clear(); lib.last = null; libSelUpdate();
});

/** Right click: the same menus as the ⋮ of a row, opened where the pointer is. */
const pointAnchor = e => ({ getBoundingClientRect: () => ({ top: e.clientY, bottom: e.clientY - 4, left: e.clientX, right: e.clientX, width: 0, height: 0 }) });
function openMenuAt(e, items) { closeRowMenu(); openRowMenu(pointAnchor(e), items); }
$('#lib-main').addEventListener('contextmenu', e => {
  if (e.target.closest('input,textarea,#lib-inline,#lib-results')) return;
  const row = e.target.closest('#lib-list .lib-row');
  e.preventDefault();
  if (row && row.dataset.id) {
    const id = +row.dataset.id, f = lib.data?.files?.find(x => x.id === id) || lib.files?.find(x => x.id === id);
    if (!f) return;
    if (!lib.picked.has(id)) { lib.picked.clear(); libPick(id, true, false); }
    const n = libSelCount();
    if (n > 1) return openMenuAt(e, [
      { label: t('{n} selected', { n }), head: true },
      { label: t('Download zip'), href: $('#lib-sel-zip').href, download: 'library-selection.zip' },
      ...(lib.readonly ? [] : [{ label: t('Move to…'), run: () => $('#lib-sel-move').click() }, ...(lib.pickedF.size ? [] : [{ sep: true }, { label: t('Delete'), danger: true, run: () => $('#lib-sel-del').click() }])]),
    ]);
    closeRowMenu(); return libFileMenu(pointAnchor(e), f);
  }
  if (row && row.classList.contains('lib-folder') && lib.pickedF.has(row.dataset.path) && libSelCount() > 1) return openMenuAt(e, [{ label: t('{n} selected', { n: libSelCount() }), head: true }, { label: t('Download zip'), href: $('#lib-sel-zip').href, download: 'library-selection.zip' }, ...(lib.readonly ? [] : [{ label: t('Move to…'), run: () => $('#lib-sel-move').click() }])]);
  if (row && row.classList.contains('lib-folder')) { if (lib.readonly) return; closeRowMenu(); return libFolderMenu(pointAnchor(e), row.dataset.path, +row.dataset.total || 0); }
  openMenuAt(e, [
    ...(lib.readonly ? [] : [{ label: t('New file here'), run: () => newFileDialog(lib.folder) }, { label: t('New folder'), run: () => libNewFolder() }, { label: t('Upload files'), run: () => $('#lib-upload-input').click() }]),
    ...(lib.folder !== '/' ? [{ label: t('Up one folder'), run: libUp }] : []),
    { label: t('Select all'), run: () => libSelectAll() },
  ]);
});
/** Keyboard in the explorer: Ctrl/Cmd+A, Delete, F2, arrows, Enter, Alt+←/↑, Backspace. */
document.addEventListener('keydown', e => {
  if ($('#view-library').hidden || document.querySelector('dialog[open]') || !$('#viewer').hidden || rowMenuEl || libPanel || libRegex.on) return;
  if (e.target.closest?.('input,textarea,select,[contenteditable]')) return;
  const mod = e.ctrlKey || e.metaKey;
  if (mod && e.key.toLowerCase() === 'a') { e.preventDefault(); libSelectAll(); return; }
  if (e.altKey && e.key === 'ArrowLeft') { e.preventDefault(); $('#lib-back').click(); return; }
  if ((e.altKey && e.key === 'ArrowUp') || e.key === 'Backspace') { e.preventDefault(); libUp(); return; }
  if (e.key === 'Delete' && lib.picked.size && !lib.pickedF.size && !lib.readonly) { e.preventDefault(); $('#lib-sel-del').click(); return; }
  const rows = [...$('#lib-list').querySelectorAll('.lib-row')];
  const cur = rows.indexOf(document.activeElement);
  if (e.key === 'F2' && lib.picked.size === 1 && !lib.readonly) { e.preventDefault(); const f = lib.data.files.find(x => x.id === [...lib.picked][0]); if (f) libRename(f); return; }
  if (['ArrowDown', 'ArrowUp', 'ArrowRight', 'ArrowLeft', 'Home', 'End'].includes(e.key) && rows.length) {
    const tiles = lib.view === 'tiles', cols = tiles ? Math.max(1, Math.round($('#lib-list').clientWidth / (rows[0].offsetWidth + 10))) : 1;
    let n = cur < 0 ? 0 : cur;
    if (cur >= 0) n += { ArrowDown: cols, ArrowUp: -cols, ArrowRight: tiles ? 1 : 0, ArrowLeft: tiles ? -1 : 0, Home: -n, End: rows.length }[e.key];
    n = Math.max(0, Math.min(rows.length - 1, n));
    e.preventDefault(); rows[n].focus();
    if (e.shiftKey && rows[n].dataset.id) libPick(+rows[n].dataset.id, true, false);
  }
});
function libSelectAll() { lib.rows.forEach(id => lib.picked.add(id)); (lib.data?.folders || []).forEach(x => lib.pickedF.add(x.path)); libSelUpdate(); }

/** Folders accept files dragged from the list (move) or from the computer (upload). */
function dropTarget(el, path) {
  el.addEventListener('dragover', e => { e.preventDefault(); e.stopPropagation(); el.classList.add('drop'); });
  el.addEventListener('dragleave', () => el.classList.remove('drop'));
  el.addEventListener('drop', async e => {
    e.preventDefault(); e.stopPropagation(); el.classList.remove('drop'); $('#lib-main').classList.remove('drag');
    const ids = (e.dataTransfer.getData('text/x-talixio-files') || '').split(',').filter(Boolean);
    if (ids.length > 1) { try { const r = await post('api/files/bulk', { ids: ids.map(Number), action: 'move', folder: path }); toast(t('{n} moved', { n: r.done }) + (r.failed?.length ? ' · ' + r.failed.length + ' ' + t('failed') : '')); lib.picked.clear(); loadLibrary(); } catch (err) { toast(err.message); } return; }
    const id = e.dataTransfer.getData('text/x-talixio-file');
    if (id) { try { if (await withReplace(r => post(`api/files/${id}/move`, { folder: path, ...r }))) { toast('Moved to ' + path); loadLibrary(); } } catch (err) { toast(err.message); } return; }
    libUpload([...(e.dataTransfer.files || [])], path);
  });
}

async function libUpload(files, folder = lib.folder) {
  if (!files.length) return;
  const target = folder === '/' ? '/Inbox' : folder;
  let ok = 0, replaced = 0, lastReplaced = '';
  for (const [i, f] of files.entries()) {
    $('#lib-stats').textContent = `Uploading ${i + 1} of ${files.length}: ${f.name}…`;
    const r = {};
    try { await uploadFile(f, f.name, target, true, r); ok++; if (r.replaced) { replaced++; lastReplaced = f.name; } } catch (e) { toast(`${f.name}: ${e.message}`); }
  }
  if (ok === 1 && replaced) toast(t('{name} was replaced; the earlier version is kept in Versions', { name: lastReplaced }));
  else if (ok) toast(`${ok} file${ok > 1 ? 's' : ''} added to ${target}` + (replaced ? ' · ' + t('{n} replaced (earlier versions kept)', { n: replaced }) : ''));
  loadLibrary().catch(e => toast(e.message));
}

function libInline(value, placeholder, onOk, folders = true) {
  const form = $('#lib-inline'), input = $('#lib-inline-input');
  form.hidden = false; input.value = value; input.placeholder = placeholder; folderPicker(input, folders); input.focus(); input.select();
  form.onsubmit = async e => { e.preventDefault(); try { await onOk(input.value.trim()); form.hidden = true; } catch (err) { toast(err.message); } };
}

const fileUrl = f => `api/files/${f.id}/file/${encodeURIComponent(f.name)}`;
const previewUrl = f => `preview/${f.id}/${encodeURIComponent(f.name)}`;
/** Rendered documents are fetched as data and shown in a sandboxed srcdoc frame (no scripts, own origin). */
async function fillPreview(frame, id) {
  frameSelection = ''; // a new page: nothing selected in it yet
  const cs = getComputedStyle(frame.parentElement || document.body); // 1.99.1: the theme's colours, not a white page in dark mode
  const bg = cs.backgroundColor === 'rgba(0, 0, 0, 0)' ? 'transparent' : cs.backgroundColor;
  // 1.151.0: the frame could stay on « Loading… » with the preview answered in 40 ms (the browser suite's « pii » check, red
  // on main in CI): two srcdoc navigations a few milliseconds apart, the second one lost. Now « Loading… » is shown only
  // when the preview is slow, a newer call wins over an older one, and a document that has not loaded within 3 s is set again
  const seq = frame.dataset.seq = String(Number(frame.dataset.seq || 0) + 1);
  const mine = () => frame.dataset.seq === seq;
  let loading = null;
  const slow = setTimeout(() => {
    if (!mine()) return;
    loading = new Promise(r => { frame.addEventListener('load', r, { once: true }); setTimeout(r, 1000); });
    frame.srcdoc = `<body style="margin:0;background:${esc(bg)}"><p style="font:14px sans-serif;color:${esc(cs.color)};opacity:.7;padding:16px">${esc(t('Loading…'))}</p></body>`;
  }, 250);
  let html;
  try {
    const d = await api(`api/files/${id}/preview`);
    // 1.115.1: an agent's HTML page runs its own scripts (its charts). 1.124.1: in this srcdoc frame, which keeps this page's
    // policy, through this page's nonce on its inline scripts (framing the server's /view can be refused by a proxy in front);
    // its own policy, first in its head, still lets nothing load and nothing connect
    html = d.scripted && PAGE_NONCE ? d.html.replace(/<script\b(?![^>]*\bsrc\s*=)/gi, `<script nonce="${PAGE_NONCE}"`) : d.html;
  }
  catch (e) { html = `<p style="font:14px sans-serif;color:#b42318;padding:16px">${esc(e.message)}</p>`; }
  clearTimeout(slow);
  if (loading) await loading; // the « Loading… » page has committed: this navigation cannot be lost behind it
  if (!mine()) return;
  const loaded = new Promise(r => { frame.addEventListener('load', () => r(true), { once: true }); setTimeout(() => r(false), 3000); });
  frame.srcdoc = html;
  if (!(await loaded) && mine() && frame.isConnected) frame.srcdoc = html; // setting the same value navigates again
}
const FRAME_SANDBOX = 'allow-popups allow-popups-to-escape-sandbox';
const PAGE_NONCE = document.currentScript?.nonce || ''; // 1.124.1: the nonce this page's policy allows (read while app.js starts)
// 1.66.0: the viewer's frame may run scripts (never allow-same-origin: its own opaque origin) for the one script its page
// allows by hash, which says what is selected in it ("Mask the selection")
let frameSelection = '';
addEventListener('message', e => {
  const fr = document.getElementById('viewer-frame');
  if (!fr || e.source !== fr.contentWindow || e.data?.talixio !== 'selection') return;
  frameSelection = String(e.data.text || '').slice(0, 300);
});
const RENDERED = ['text', 'office'];
/** A citation in an answer: open the document in the library, at its page. */
document.addEventListener('click', async e => {
  const a = e.target.closest('a.cite');
  if (!a || a.closest('[contenteditable=true]') || !a.dataset.file) return; // a folder link is a plain #library link
  e.preventDefault();
  a.closest('dialog[open]')?.close();
  openCited(+a.dataset.file, +a.dataset.page || 0);
});
/** Open a document of the library, at a page (a citation, or #file/12/p3 from a mail). */
async function openCited(id, page) {
  try {
    const { file } = await api(`api/files/${id}/text`);
    lib.folder = file.folder; location.hash = '#library' + (file.folder === '/' ? '' : file.folder);
    setTimeout(() => openFile(id, { page }), 150);
  } catch (err) { toast(err.message.includes('not found') ? t('That document is no longer in the library.') : err.message); }
}

let openSeq = 0;
async function openFile(id, opts = {}) {
  const v = $('#viewer'), body = $('#viewer-body');
  const wasFull = !v.hidden && v.classList.contains('full'); // 1.92.0: a tab opened from full screen stays in full screen
  const seq = ++openSeq;
  let d;
  try { d = await api(`api/files/${id}/text`); } catch (e) { if (seq !== openSeq) return; toast(e.message); if (/not found|no longer/i.test(e.message)) { ftabRemove(id); renderFtabs(); } return; }
  if (seq !== openSeq) return; // 1.99.1: another file was asked for meanwhile: it is the one shown
  if (lib.file) ftabStash(); // the file shown keeps its unsaved changes in its tab (the same file opened again too), typed until now
  const f = lib.file = d.file;
  const tab = ftabAdd(f), draft = tab.draft; // 1.92.0: a tab left with unsaved changes gives them back
  libOpened(f); // 1.93.0: first of the recent files
  if (draft == null || tab.rev == null) { tab.base = d.text; tab.rev = d.rev || ''; } // 1.99.0: the text the edit started from, for a save to merge
  if (draft != null) { d.text = draft; d.truncated = false; }
  lib.viewText = d.text; viewerContent = null;
  v.hidden = false; fullViewer(opts.full ?? wasFull); document.body.classList.add('viewer-open'); $('#viewer-form').hidden = true;
  $('#viewer-name').textContent = f.name;
  moreActions(false);
  $('#viewer-path').textContent = `${f.folder} · ${fmtSize(f.size)} · ${fmtDate(f.created)} · #${f.id}`;
  const officePages = f.kind === 'office' && d.pages; // LibreOffice installed: the real pages
  const rendered = RENDERED.includes(f.kind) && !officePages;
  const csv = f.kind === 'text' && /\.(csv|tsv)$/i.test(f.name) && typeof d.text === 'string'; // 1.90.0: a table (csv.js) is its view and its editor
  const ro = isReadonly(f.folder);
  const editable = !ro && f.note || !ro && (f.kind === 'text' && f.size < 2_000_000 && !/\.(html?|eml)$/i.test(f.name));
  // 1.228.0: a Markdown file is one page, read and written at the same place (mdedit.js); locked in a read-only folder
  const wysiwyg = isMd(f.name) && !d.truncated && typeof d.text === 'string' && (f.note || (f.kind === 'text' && f.size < 2_000_000));
  const framed = rendered && !csv && !wysiwyg;
  const opens = rendered || officePages || ['image', 'pdf', 'audio'].includes(f.kind);
  $('#viewer-open').href = officePages ? `api/files/${f.id}/pdf/${encodeURIComponent(f.name.replace(/\.[^.]+$/, ''))}.pdf` : rendered ? previewUrl(f) : fileUrl(f);
  $('#viewer-open').hidden = !opens;
  $('#viewer-download').href = fileUrl(f) + '?download=1'; $('#viewer-download').setAttribute('download', f.name);
  const del = $('#viewer-delete'); del.dataset.confirm = ''; del.textContent = 'Delete';
  for (const b of ['#viewer-rename', '#viewer-move', '#viewer-reindex', '#viewer-delete']) $(b).hidden = ro;
  $('#viewer-connector').hidden = !/\.zip$/i.test(lib.file?.name || '');
  $('#viewer-script').hidden = !/\.py$/i.test(lib.file?.name || '');
  $('#viewer-contribute').hidden = !(state.status?.fleet && spaceOf(state.space)?.hub_contribute && (f.kind === 'image' || f.note || f.kind === 'text'));
  const hasText = !editable && (f.kind === 'office' || f.kind === 'pdf' || /\.(html?|eml)$/i.test(f.name)) && d.text && !/^\(No text found/.test(d.text);
  const paged = officePages || (f.kind === 'pdf' && d.pages);
  const office = !!d.office; // 1.96.0: Collabora Online opens it (docs/design/explorateur.md, 3.4): its tab comes first
  const tabs = [office && ['office', ro ? 'Document' : 'Edit'], framed && ['view', 'View'], paged && ['pages', 'Pages'], editable && !csv && !wysiwyg && ['edit', 'Edit'], hasText && ['text', 'Text only']].filter(Boolean);
  let html = '';
  // 1.102.1: Collabora is set up but does not answer: said, rather than an Edit tab that is simply missing
  if (!office && d.office_problem) html += `<p class="office-down muted small" role="status">${icon('triangle-exclamation-point')}<span>${esc(t('The document editor (Collabora) does not answer, so this file opens read-only. Asked: {e}', { e: d.office_problem }))}</span></p>`;
  if (f.kind === 'image') html += `<a href="${fileUrl(f)}" target="_blank" rel="noopener" title="Open full size"><img src="${fileUrl(f)}" alt="${esc(f.name)}"></a>`;
  if (f.kind === 'audio') html += isVideo(f) ? `<video controls playsinline preload="metadata" src="${fileUrl(f)}"></video>` : `<audio controls preload="metadata" src="${fileUrl(f)}"></audio>`;
  const pagesHtml = () => {
    const first = Math.min(d.pages, Math.max(5, opts.page || 0)); // a citation's page is loaded too
    return `<div class="pdf-pages" id="pdf-pages">${Array.from({ length: first }, (_, i) => pdfPageHtml(f.id, i + 1, d.pages)).join('')}</div>`
      + (d.pages > first ? `<button id="pdf-more" class="btn small" type="button" data-next="${first + 1}">Show more pages (${d.pages - first} left)</button>` : '');
  };
  if (tabs.length > 1) html += `<div class="tabs" role="tablist">${tabs.map(([k, l], i) => `<button class="tab" data-tab="${k}" type="button" role="tab" aria-selected="${i === 0}">${l}</button>`).join('')}</div>`;
  if (office) html += `<div class="office-pane" data-pane="office"><div class="row office-row"><span id="office-state" class="muted small">Opening the document editor…</span><span class="spacer"></span><button id="viewer-full" class="btn small btn-quiet" type="button" aria-pressed="false" title="Full screen (Esc to leave)">Full screen</button></div><div class="office-host"></div></div>`;
  if (paged) html += `<div data-pane="pages">${pagesHtml()}</div>`;
  if (framed) html += `<iframe id="viewer-frame" class="doc-frame" data-pane="view" title="${esc(f.name)}" sandbox="${FRAME_SANDBOX} allow-scripts" referrerpolicy="no-referrer"></iframe>`;
  if (csv) html += `<div id="viewer-edit-box" class="viewer-edit viewer-csv-box"><div id="viewer-csv"></div>${editable ? '' : `<div class="row">${d.truncated ? '<span class="muted small">Only the beginning of this file is shown. Download it to see everything.</span>' : ''}<span class="spacer"></span><button id="viewer-full" class="btn small btn-quiet" type="button" aria-pressed="false" title="Full screen (Esc to leave)">Full screen</button></div>`}`
    + (editable ? '<div class="row"><button id="viewer-save" class="btn btn-primary" type="button">Save</button><span id="viewer-state" class="muted small"></span><span class="spacer"></span><button id="viewer-csv-src" class="btn small btn-quiet" type="button" aria-pressed="false" title="Edit the file as text">Text</button><button id="viewer-full" class="btn small btn-quiet" type="button" aria-pressed="false" title="Full screen (Esc to leave)">Full screen</button></div>' : '') + '</div>';
  else if (wysiwyg) html += `<div id="viewer-edit-box" class="viewer-edit"><div id="viewer-rte"><p class="muted small">${esc(t('Loading…'))}</p></div></div>`;
  else if (editable) html += `<div id="viewer-edit-box" class="viewer-edit" data-pane="edit" ${framed ? 'hidden' : ''}><textarea id="viewer-editor" class="editor" spellcheck="true" aria-label="Content">${esc(d.text)}</textarea><div class="row"><button id="viewer-save" class="btn btn-primary" type="button">Save</button><span id="viewer-state" class="muted small"></span><span class="spacer"></span><button id="viewer-full" class="btn small btn-quiet" type="button" aria-pressed="false" title="Full screen (Esc to leave)">Full screen</button></div></div>`;
  html += '<details id="viewer-versions" class="versions" hidden></details>';
  if (hasText) html += `<pre class="extracted" data-pane="text" hidden>${esc(d.text)}${d.truncated ? '\n…' : ''}</pre>`;
  if (!rendered) {
    if (f.status === 'pending' || f.status === 'processing') html += '<p class="muted">Reading this file… it will be searchable in a moment.</p>';
    else if (d.text && !hasText) html += `<h4>${f.kind === 'audio' ? 'Transcript' : f.kind === 'image' ? 'What the assistant sees' : 'Text'}</h4><pre class="extracted">${esc(d.text)}${d.truncated ? '\n…' : ''}</pre>`;
    else if (f.kind === 'other') html += '<p class="muted">This kind of file cannot be shown here; download it to open it.</p>';
  }
  viewerEd?.destroy(); viewerEd = null; unmountPdf(); unmountOffice();
  body.innerHTML = html;
  tab.auto = false;
  const dirty = () => {
    if (!tab.auto) { const s = $('#viewer-state'); if (s) s.textContent = 'Unsaved changes'; }
    ftabDirty(f.id, true); viewerChromeSoon();
    if (tab.auto) viewerEd?.typed();
  };
  let rte = null;
  if (wysiwyg) {
    if (tab.reading == null) tab.reading = matchMedia('(max-width:767px)').matches; // a phone opens to read: a touch would bring its keyboard
    rte = await makeMdEditor($('#viewer-rte'), d.text, { locked: !editable, pictures: editable ? mdPictures(f.folder) : null, assistant: editable ? (q, passage) => mdAssist(f, q, passage) : null, onReview: r => assistReviewed(f, r), reading: tab.reading || !editable, onChange: dirty, onScroll: planSpy });
    if (lib.file !== f) { rte.destroy(); return; } // another file was opened meanwhile
    viewerEd = rte;
    mdActions(rte, tab, editable);
    if (editable && rte.acts) mdAutosave(rte, f, tab);
  }
  if (csv) {
    try { await loadCsv(); } catch { toast('The table could not be loaded.'); }
    if (lib.file !== f) return; // another file was opened meanwhile
    if (window.TalixioCsv) {
      const text = d.truncated ? d.text.replace(/[^\r\n]*$/, '') : d.text; // a cut file: its last, partial line left out
      rte = viewerEd = TalixioCsv.grid($('#viewer-csv'), text, { readonly: !editable, tsv: /\.tsv$/i.test(f.name), onChange: dirty });
      const sb = $('#viewer-csv-src');
      if (sb) sb.onclick = () => { sb.setAttribute('aria-pressed', String(rte.toggleSource())); };
    }
  }
  const content = () => rte ? rte.value : $('#viewer-editor').value;
  if (editable) viewerContent = content;
  if (editable && rte && draft == null) tab.base = rte.value; // the text as the editor writes it (Milkdown, the table may reformat): the merge starts from it
  if (opts.page && paged) { // open on the cited page
    const pg = body.querySelectorAll('.pdf-page')[opts.page - 1];
    if (pg) setTimeout(() => { pg.scrollIntoView({ block: 'start' }); pg.classList.add('flash'); }, 300);
  }
  body.classList.toggle('framed', framed || wysiwyg);
  if (framed) fillPreview($('#viewer-frame'), f.id);
  showVersions(f, ro);
  piiPanel(f, d); // pseudonymisation: the document's masked values
  const more = $('#pdf-more');
  if (more) more.onclick = () => {
    const from = +more.dataset.next, to = Math.min(d.pages, from + 9);
    for (let n = from; n <= to; n++) $('#pdf-pages').insertAdjacentHTML('beforeend', pdfPageHtml(f.id, n, d.pages));
    more.dataset.next = to + 1; more.textContent = `Show more pages (${d.pages - to} left)`; more.hidden = to >= d.pages;
  };
  body.querySelectorAll('[data-tab]').forEach(t => t.onclick = () => {
    body.querySelectorAll('[data-tab]').forEach(o => o.setAttribute('aria-selected', String(o === t)));
    body.querySelectorAll('[data-pane]').forEach(p => { p.hidden = p.dataset.pane !== t.dataset.tab; });
    if (t.dataset.tab === 'edit') rte ? rte.focus() : $('#viewer-editor').focus();
  });
  $('#viewer-full')?.addEventListener('click', () => fullViewer(!v.classList.contains('full')));
  if (v.classList.contains('full')) fullViewer(true); // opened while already in full screen: the editor's own button says the way out
  $('#viewer-save')?.addEventListener('click', async e => {
    const b = e.currentTarget, mine = content();
    b.disabled = true;
    try {
      const r = await post('api/library/note', { id: f.id, folder: f.folder, name: f.name, content: mine, rev: tab.rev || '' });
      tab.base = mine; tab.rev = r.rev || ''; // 1.99.0: the next save starts from this one
      if (lib.file !== f) return;
      if (content() === mine) { // 1.99.1: typed while it was saving: that stays unsaved
        $('#viewer-state').textContent = 'Saved';
        if (rte) rte.saved();
        ftabDirty(f.id, false);
      }
      const fr = $('#viewer-frame'); if (fr) fillPreview(fr, f.id);
      loadLibrary(); presenceBeat();
    } catch (err) {
      if (err.status === 409 && lib.file === f) await coeditMerge(f, tab, mine); // 1.99.0: changed elsewhere meanwhile: both versions merged
      else toast(err.message);
    } finally { b.disabled = false; }
  });
  if (!csv && !rte?.toggleSource) $('#viewer-edit-box')?.addEventListener('input', dirty); // the table and the Markdown page say themselves what changed (their search is no change)
  $('#viewer-rte .rte-bar')?.addEventListener('click', e => { if (e.target.closest('button:not(.src)')) dirty(); });
  if (draft != null && lib.file === f) { if (!tab.auto) viewerEdit(); dirty(); }
  if (office) { body.querySelector('[data-tab=office]')?.click(); mountOffice(f); }
  if (f.kind === 'pdf' && d.pages) mountPdf(f, opts.page, ro); // 1.94.0: the PDF drawn by PDF.js, with its annotations
  viewerChrome();
  assistRender(); // 1.93.0: the assistant beside the file follows it
  presenceStart(f, editable ? tab : null); // 1.99.0: who else has it open, and whether it changed elsewhere
}
// ---- 1.94.0, the PDF reader (docs/design/explorateur.md, tasks 2.1 to 2.3): web/public/pdfview.js and PDF.js (vendor/) ----
const PDFJS = 'vendor/pdfjs-6.5.438'; // web/vendor-src/pdfjs/build.sh
const PDFLIB = 'vendor/pdf-lib-1.17.1/pdf-lib.esm.min.js'; // web/vendor-src/pdf-lib/build.sh: loaded when a PDF's pages are saved
/** A form (a file in it) posted: the JSON answer, or an Error with the server's message, as api() does. */
async function postForm(path, fd) {
  const res = await fetch(path, { method: 'POST', headers: { 'X-Talixio': '1' }, body: fd, credentials: 'same-origin' });
  let data; try { data = await res.json(); } catch { data = { error: `Server error (HTTP ${res.status})` }; }
  if (res.status === 401) { showLogin(); throw new Error(data.error || 'Please sign in.'); }
  if (!res.ok) throw new Error(data.error || `Request failed (${res.status})`);
  return data;
}
/** A file of the library chosen by its name: { id, name } or null. key: one kind of choice (its palette is kept); test: which files are offered. */
const pickers = {};
function pickFile(key, { label, placeholder, empty, test }) {
  if (!window.TalixioUI?.command) return Promise.resolve(null);
  const p = pickers[key] ||= {}; p.test = test;
  const item = f => ({ id: `${key}:${f.id}`, label: f.name, hint: f.folder, raw: true, icon: icon('file'), keywords: f.folder, run: () => { const d = p.done; p.done = null; d?.({ id: f.id, name: f.name }); } });
  p.ui ||= TalixioUI.command({
    id: 'pick-' + key, label, placeholder, empty, close: t('Close'),
    groups: () => [{ label: t('Recent files'), items: lib.recents.filter(f => p.test(f)).map(item) }],
    dynamic: async (q, signal) => {
      const r = await api(`api/library/search?q=${encodeURIComponent(q)}&folder=%2F&mode=quick`, { signal });
      return [{ label: t('Files'), items: (r.names?.files || []).filter(f => p.test(f)).slice(0, 12).map(item) }];
    },
  });
  return new Promise(res => {
    p.done?.(null); p.done = res;
    p.ui.open(document.activeElement);
    p.ui.el?.addEventListener('close', () => setTimeout(() => { if (p.done === res) { p.done = null; res(null); } }), { once: true });
  });
}
/** The PDF reader's « Add a PDF from the library ». */
const pickPdf = except => pickFile('pdf', { label: t('Add a PDF from the library'), placeholder: t('PDF name…'), empty: t('No PDF found'), test: f => fileFt(f) === 'pdf' && f.id !== except });
/** 1.230.0: a picture for a Markdown page: sent beside it, in « Images », or taken from the library. Named by its number: moved or renamed, it still shows. */
const mdPictures = folder => ({
  async add(file) {
    try {
      const d = new Date(), two = n => String(n).padStart(2, '0'), fd = new FormData(), ext = (file.type.split('/')[1] || 'png').replace('jpeg', 'jpg').replace(/\W.*/, '');
      const stamp = `${d.getFullYear()}-${two(d.getMonth() + 1)}-${two(d.getDate())} ${two(d.getHours())}.${two(d.getMinutes())}.${two(d.getSeconds())}`;
      fd.append('file', file, /^image\.\w+$/i.test(file.name) || !file.name ? `${t('Picture')} ${stamp}.${ext}` : file.name); // a pasted picture has no name of its own
      fd.append('folder', (folder === '/' ? '' : folder) + '/Images');
      const { file: f } = await postForm('api/files', fd);
      lib.wrote = true;
      return { src: `/files/${f.id}`, alt: f.name.replace(/\.\w+$/, '').replace(/[[\]]/g, '') };
    } catch (e) { toast(t('The picture was not added: {error}', { error: t(e.message) })); return null; }
  },
  async pick() {
    const f = await pickFile('picture', { label: t('Add a picture from the library'), placeholder: t('Picture name…'), empty: t('No picture found'), test: f => fileFt(f) === 'img' });
    return f && { src: `/files/${f.id}`, alt: f.name.replace(/\.\w+$/, '').replace(/[[\]]/g, '') };
  },
});
let pdfViewLib = null, viewerPdf = null;
function loadPdfView() {
  return pdfViewLib ||= new Promise((ok, fail) => document.head.appendChild(Object.assign(document.createElement('script'),
    { src: new URL('pdfview.js', APP_SRC).href, onload: ok, onerror: () => { pdfViewLib = null; fail(new Error('pdfview.js')); } })));
}
/** The Pages tab of a PDF: the server's page images until the reader is ready, and if it cannot start (they stay). */
async function mountPdf(f, page, ro) {
  const pane = $('#viewer-body [data-pane=pages]');
  if (!pane) return;
  const box = document.createElement('div');
  try {
    await loadPdfView();
    if (lib.file !== f) return;
    const v = await TalixioPdf.open(box, { base: PDFJS, url: new URL(`${fileUrl(f)}?v=${f.size}-${f.changed || f.created}`, document.baseURI).href, id: f.id, name: f.name, page, readonly: ro,
      api, post, toast, icon, pdflib: PDFLIB, upload: postForm, pickPdf,
      saved: () => { if (lib.file?.id === f.id) openFile(f.id); loadLibrary().catch(() => {}); } });
    if (lib.file !== f || !pane.isConnected) { v.destroy(); return; }
    viewerPdf?.destroy(); viewerPdf = v;
    pane.replaceChildren(box); pane.classList.add('pdfv-host'); $('#viewer-body').classList.add('pdfjs');
  } catch (e) { console.warn('PDF reader', e); }
}
// ---- 1.96.0, Word, Excel and PowerPoint in Collabora Online (docs/design/explorateur.md, tasks 3.1 to 3.4) ----
// The server gives the editor's address and a token for this file (POST api/files/{id}/office); the token is posted to
// it by a form whose target is the frame, as WOPI asks (never in an address the browser keeps). Collabora then reads and
// saves the file through /wopi/files/{id}: each save is a new version, read and indexed again.
let viewerOffice = null;
async function mountOffice(f) {
  const host = $('#viewer-body .office-host'), state = $('#office-state');
  if (!host) return;
  let o;
  try { o = await post(`api/files/${f.id}/office`, { device: device() }); } catch (e) {
    if (lib.file !== f || !host.isConnected) return;
    state.textContent = t('The document editor could not open this file: {error}', { error: e.message });
    const next = $('#viewer-body [data-tab]:not([data-tab=office])');
    if (next) { host.innerHTML = `<button type="button" class="btn small">${esc(t('Show the preview'))}</button>`; host.firstChild.onclick = () => next.click(); }
    return;
  }
  if (lib.file !== f || !host.isConnected) return;
  const name = 'office-' + f.id + '-' + Date.now().toString(36);
  const frame = Object.assign(document.createElement('iframe'), { name, className: 'office-frame', title: f.name });
  frame.allow = 'clipboard-read; clipboard-write; fullscreen'; frame.setAttribute('allowfullscreen', '');
  const form = Object.assign(document.createElement('form'), { method: 'post', action: o.url, target: name, hidden: true });
  for (const [k, v] of [['access_token', o.token], ['access_token_ttl', String(o.ttl)]]) form.append(Object.assign(document.createElement('input'), { type: 'hidden', name: k, value: v }));
  const origin = new URL(o.url).origin;
  const onMsg = e => { // Collabora says when the document is on screen
    if (e.origin !== origin || e.source !== frame.contentWindow) return;
    let m; try { m = typeof e.data === 'string' ? JSON.parse(e.data) : e.data; } catch { return; }
    if (m?.MessageId === 'App_LoadingStatus' && m.Values?.Status === 'Frame_Ready') // 1.107.0: to be told of unsaved changes
      frame.contentWindow?.postMessage(JSON.stringify({ MessageId: 'Host_PostmessageReady', SendTime: Date.now() }), origin);
    if (m?.MessageId === 'Doc_ModifiedStatus' && pres.id === f.id) pres.dirty = m.Values?.Modified === true || m.Values?.Modified === 'true';
    if (m?.MessageId === 'App_LoadingStatus' && m.Values?.Status === 'Document_Loaded') {
      state.textContent = o.mode === 'edit' ? t('Changes are saved as a new version of the file.') : t('Read only: this folder cannot be changed.');
      frame.classList.add('loaded');
    }
  };
  addEventListener('message', onMsg);
  viewerOffice = { f, destroy: () => { removeEventListener('message', onMsg); frame.remove(); form.remove(); loadLibrary().catch(() => {}); } }; // 1.99.1: the editor's session ends with it
  host.replaceChildren(frame, form);
  form.submit();
}
function unmountOffice() { viewerOffice?.destroy(); viewerOffice = null; }
function unmountPdf() { viewerPdf?.destroy(); viewerPdf = null; $('#viewer-body')?.classList.remove('pdfjs'); }
let viewerEd = null;
let viewerContent = null; // the open file's text as edited (null: not editable)
let csvLib = null, diffLib = null;
/** web/public/docdiff.js, the difference shown when the assistant proposes changes: loaded the first time. */
function loadDiff() {
  return diffLib ||= new Promise((ok, fail) => document.head.appendChild(Object.assign(document.createElement('script'),
    { src: new URL('docdiff.js', APP_SRC).href, onload: ok, onerror: () => { diffLib = null; fail(new Error('docdiff.js')); } })));
}
/** web/public/csv.js, the CSV table: loaded the first time a CSV file opens. */
function loadCsv() {
  return csvLib ||= new Promise((ok, fail) => document.head.appendChild(Object.assign(document.createElement('script'),
    { src: new URL('csv.js', APP_SRC).href, onload: ok, onerror: () => { csvLib = null; fail(new Error('csv.js')); } })));
}

// ---- the library's Markdown editor: Milkdown (vendor/, loaded the first time it is needed) ----
const MILKDOWN = 'vendor/milkdown-7.26.1.js';
let milkdownLib = null;
/** The engine (Milkdown, third party) and web/public/mdedit.js, which holds the rest of the editor. */
function loadMilkdown() {
  // from the page's address: app.js itself is served under v/<version>/
  return milkdownLib ||= Promise.all([import(new URL(MILKDOWN, document.baseURI).href), window.TalixioMd || new Promise((ok, fail) => document.head.appendChild(
    Object.assign(document.createElement('script'), { src: new URL('mdedit.js', APP_SRC).href, onload: ok, onerror: () => fail(new Error('mdedit.js')) })))])
    .then(([m]) => m).catch(e => { milkdownLib = null; throw e; });
}
/** 1.226.4: the header of properties of a Markdown file (« --- », « key: value » lines, « --- » at the very top; the rule of
 *  src/Markdown.php), with the blank lines under it: '' when there is none. The visual editor knows nothing of it (it made it
 *  a heading), so it never sees it: the header is put back as it was. */
function mdFront(text) {
  const lines = String(text || '').split('\n');
  if (lines[0].trim() !== '---') return '';
  const end = lines.slice(0, 80).findIndex((l, i) => i > 0 && /^(---|\.\.\.)\s*$/.test(l));
  if (end < 2) return '';
  let keys = 0;
  for (const l of lines.slice(1, end)) {
    if (!l.trim() || /^\s*#/.test(l)) continue; // a blank line, a YAML comment
    if (/^[\p{L}\p{N}_][\p{L}\p{N}_ .-]{0,40}:(\s|$)/u.test(l)) keys++; else if (!keys) return '';
  }
  if (!keys) return '';
  let n = end + 1; while (n < lines.length && !lines[n].trim()) n++;
  return n < lines.length ? lines.slice(0, n).join('\n') + '\n' : text;
}
/**
 * A Markdown file edited like a document, its source one click away (toggleSource). value is the file to save:
 * the text it was opened with as long as nothing changed, so a file is never reformatted just by opening it.
 * Without the editor (the script failed to load), the task editor (makeRte) does the job.
 */
async function makeMdEditor(box, text, { source = false, reading = false, locked = false, pictures = null, assistant = null, onReview = () => {}, onChange = () => {}, onScroll = () => {} } = {}) {
  let M;
  try { M = await loadMilkdown(); } catch {
    if (locked) { box.innerHTML = `<div class="extracted">${md(text)}</div>`; return { value: text, saved() {}, focus() {}, destroy() {}, source: false }; }
    box.className = 'rte';
    const r = makeRte(box, { label: true, source }); r.value = text; let loaded = text, base = r.value;
    return {
      get value() { return r.value === base ? loaded : r.value + '\n'; },
      saved() { loaded = r.value + '\n'; base = r.value; },
      append(x) { r.value = r.value.replace(/\s*$/, '\n\n') + x; onChange(); }, // 1.93.0: the assistant's answer, at the end
      replace(x) { r.value = x.replace(/\n$/, ''); onChange(); }, // 1.98.0: the assistant's changes accepted
      focus: () => r.focus(), destroy() {}, source,
    };
  }
  box.className = 'md-editor';
  box.innerHTML = '<div class="md-bar"><div class="md-tools"></div><div class="md-acts"></div></div><div class="md-visual"></div><textarea class="md-src editor" hidden spellcheck="true" aria-label="Content (Markdown)"></textarea>';
  const vis = box.querySelector('.md-visual'), bar = box.querySelector('.md-tools'), src = box.querySelector('.md-src');
  let ed = null, loaded = text, srcMode = source, front = '', crlf = false, quiet = false;
  src.addEventListener('input', () => onChange());
  const build = async markdown => {
    await ed?.destroy(); ed = null;
    crlf = /\r\n/.test(markdown); // a file with Windows line ends keeps them
    const lf = markdown.replace(/\r\n?/g, '\n');
    front = mdFront(lf); loaded = markdown;
    ed = await TalixioMd.create(M, vis, lf.slice(front.length), { bar, reading, locked, onChange: () => { if (!quiet) onChange(); }, onScroll, openFile, pictures, onReview,
      assistant: assistant && (async (q, passage) => { const x = await assistant(q, passage); return x == null || passage ? x : x.replace(/\r\n?/g, '\n').slice(mdFront(x.replace(/\r\n?/g, '\n')).length); }) });
    if (front) { // the file's properties: shown, and edited in the source only
      const h = document.createElement('p'); h.className = 'md-front no-i18n'; h.title = t('The file\'s properties: edit them in the Markdown source');
      h.textContent = front.split('\n').slice(1).filter(l => l.trim() && !/^(---|\.\.\.)\s*$/.test(l)).join(' · ');
      vis.querySelector('.mde-page').prepend(h);
    }
  };
  /** Another text put in the page where it differs: the caret, the scroll and the pictures shown stay. False when it cannot. */
  const swap = markdown => {
    const lf = markdown.replace(/\r\n?/g, '\n');
    if (!ed || mdFront(lf) !== front) return false;
    quiet = true; try { if (!ed.swap(lf.slice(front.length))) return false; } finally { quiet = false; }
    crlf = /\r\n/.test(markdown); loaded = markdown; ed.settle();
    return true;
  };
  const visual = () => {
    if (!ed?.changed) return loaded;
    const now = front + ed.markdown.replace(/\n*$/, '\n');
    return crlf ? now.replace(/\n/g, '\r\n') : now;
  };
  if (srcMode) { src.value = text; vis.hidden = bar.hidden = true; src.hidden = false; } else await build(text);
  return {
    acts: box.querySelector('.md-acts'), // where the owner puts its own buttons, beside the tools
    get reading() { return reading; },
    read(on) { reading = on; src.readOnly = on; ed?.read(on); },
    find() { if (srcMode) return false; ed.find(); return true; },
    /** The page's headings and its text without the Markdown; null in the source. */
    headings: () => (srcMode ? null : ed.headings()),
    get text() { return srcMode ? null : ed.text; },
    get value() { return srcMode ? src.value : visual(); },
    get source() { return srcMode; },
    saved() { if (srcMode) return; loaded = visual(); ed.settle(); },
    async toggleSource() {
      if (srcMode) { await build(src.value); srcMode = false; } else { src.value = visual(); srcMode = true; }
      vis.hidden = bar.hidden = srcMode; src.hidden = !srcMode; this.focus();
      return srcMode;
    },
    focus() { srcMode ? src.focus() : ed?.focus(); },
    /** 1.93.0: text added at the end (the assistant's answer); the file then has unsaved changes. */
    async append(x) {
      const now = (srcMode ? src.value : visual()).replace(/\s*$/, '\n\n') + x.replace(/\s*$/, '\n');
      if (srcMode) src.value = now; else await build(now);
      onChange();
    },
    /** 1.98.0: the whole text replaced (the assistant's changes accepted); it is what is saved, as given, until the next edit. */
    async replace(x) {
      if (srcMode) src.value = x; else if (!swap(x)) await build(x);
      onChange();
    },
    /** 1.232.0: the assistant's version, its changes shown in the page to accept or refuse: how many; null when the page cannot show them (the source, the header changed). */
    review(x) { const lf = x.replace(/\r\n?/g, '\n'); return srcMode || mdFront(lf) !== front ? null : ed.review(lf.slice(front.length)); },
    /** 1.229.0: the version saved elsewhere, put in place of this one: not a change of this window. */
    async sync(x) { if (srcMode) src.value = x; else if (!swap(x)) await build(x); },
    destroy() { ed?.destroy(); ed = null; },
  };
}
/** 1.228.0: the buttons beside the tools of a Markdown page: the outline, the search, the menu (reading, the source), then what
 *  it is saved by. tab: the file's tab, which remembers whether it is being read. */
function mdActions(rte, tab, editable) {
  if (!rte.acts) { // the engine did not load: the plain editor, and its Save button
    if (editable) $('#viewer-edit-box').insertAdjacentHTML('beforeend', '<div class="row"><button id="viewer-save" class="btn btn-primary" type="button">Save</button><span id="viewer-state" class="muted small"></span></div>');
    return;
  }
  const act = (id, ic, label, more = '') => `<button id="${id}" class="mde-btn" type="button" title="${esc(t(label))}" aria-label="${esc(t(label))}"${more}>${icon(ic)}</button>`;
  rte.acts.innerHTML = act('viewer-plan', 'list-tree', 'Outline', ' aria-pressed="false"') + act('viewer-find', 'search', 'Find and replace (Ctrl+F)') + act('viewer-mode', 'ellipsis', 'Display', ' aria-haspopup="menu"')
    + '<span id="viewer-state" class="muted small" role="status"></span>'
    + (editable ? '<button id="viewer-write" class="btn small" type="button">Edit</button>' : '');
  if (editable) $('#viewer-write').hidden = !rte.reading;
  rte.write = on => { tab.reading = !on; rte.read(!on); if (editable) $('#viewer-write').hidden = on; if (on) rte.focus(); };
  const source = async () => { if (rte.reading && editable) rte.write(true); await rte.toggleSource(); $('#viewer-find').disabled = rte.source; viewerChrome(); };
  $('#viewer-plan').onclick = () => planToggle();
  $('#viewer-find').onclick = () => rte.find();
  if (editable) $('#viewer-write').onclick = () => rte.write(true);
  $('#viewer-mode').onclick = e => { e.stopPropagation(); openRowMenu(e.currentTarget, [
    ...(editable && !rte.source ? [{ label: t(rte.reading ? 'Edit the page' : 'Reading view'), run: () => rte.write(rte.reading) }] : []),
    { label: t(rte.source ? 'Back to the page' : 'Markdown source'), run: source },
    { sep: true },
    { label: t('Export to Word'), run: () => mdExport(lib.file, 'docx') },
    { label: t('Export to PDF'), run: () => mdExport(lib.file, 'pdf') },
  ]); };
}
/** 1.230.0: the page as a Word or PDF file, made on the server from what is saved, then downloaded. */
async function mdExport(f, format) {
  if (await viewerFlush() === false) return toast(t('Not saved'));
  const say = () => toast(t('Making the file…')), wait = setInterval(say, 3000); say(); // LibreOffice takes a few seconds
  let text;
  try {
    const r = await post(`api/files/${f.id}/export/${format}`, {});
    const a = document.createElement('a'); a.href = r.url; a.download = r.name; document.body.append(a); a.click(); a.remove();
    text = t('{name} is ready.', { name: r.name });
  } catch (e) { text = t(e.message); }
  clearInterval(wait); toast(text);
}
/**
 * 1.229.0: a Markdown page saves itself: a moment after the last key, at the latest every few seconds while one types, and
 * as soon as the page is left (another file, another window, the phone locked). The server keeps one version per session.
 * tab.failed: what could not be saved; it is tried again, and the tab shows its dot until it is.
 */
const AUTOSAVE = { pause: 1200, most: 8000, again: [3000, 10000, 30000] };
function mdAutosave(rte, f, tab) {
  const session = TAB_ID + '-' + (tab.session ||= Date.now().toString(36));
  let timer = 0, since = 0, tries = 0, busy = null, merging = false;
  const say = (text, title = '') => { if (viewerEd !== rte) return; const s = $('#viewer-state'); if (s) { s.textContent = text; s.title = title; } };
  const later = ms => { clearTimeout(timer); timer = setTimeout(save, ms); };
  const failed = on => { if (!!tab.failed !== on) { tab.failed = on; renderFtabs(); } };
  async function send(mine) {
    if (mine === tab.base) { ftabDirty(f.id, false); failed(false); say(t('Saved')); return true; }
    say(t('Saving…'));
    try {
      const r = await post('api/library/note', { id: f.id, folder: f.folder, name: f.name, content: mine, rev: tab.rev || '', draft: session });
      tab.base = mine; tab.rev = r.rev || ''; tab.typed = Date.now(); tries = 0; failed(false); lib.wrote = true;
      if (viewerEd !== rte) { if (tab.draft == null || tab.draft === mine) ftabDirty(f.id, false); return true; }
      if (rte.value === mine) { rte.saved(); ftabDirty(f.id, false); say(t('Saved')); }
      return true;
    } catch (e) {
      if (e.status === 409 && viewerEd === rte) {
        const was = tab.rev;
        merging = true; try { await coeditMerge(f, tab, mine); } finally { merging = false; }
        if (tab.rev !== was) later(0); else { failed(true); say(t('Not saved')); } // put off by the person: asked again at the next key
        return false;
      }
      failed(true); say(t('Not saved'), e.message);
      if (e.status && e.status < 500) { if (!tries++) toast(t('Not saved: {error}', { error: e.message })); } // said once; the next key tries again
      else if (viewerEd === rte) later(AUTOSAVE.again[Math.min(tries++, AUTOSAVE.again.length - 1)]); // the connection, the server: again in a moment
      return false;
    }
  }
  /** The text now, saved after the save under way if there is one: true once the file holds it. */
  function save() {
    clearTimeout(timer); since = 0;
    if (merging) { later(AUTOSAVE.pause); return Promise.resolve(false); }
    if (!tab.dirty) return busy || Promise.resolve(true);
    const mine = rte.value; // read now: the page may be gone by the time its turn comes
    const p = (busy || Promise.resolve()).then(() => send(mine)).finally(() => { if (busy === p) busy = null; });
    return busy = p;
  }
  tab.auto = true;
  rte.typed = () => { tab.typed = Date.now(); since ||= tab.typed; if (!merging) later(Math.max(0, Math.min(AUTOSAVE.pause, since + AUTOSAVE.most - Date.now()))); };
  rte.save = save;
  /** The window closes: the text sent on its own, which a browser lets go on up to 64 KB. False when it cannot be. */
  rte.last = () => {
    const body = JSON.stringify({ id: f.id, folder: f.folder, name: f.name, content: rte.value, rev: tab.rev || '', draft: session });
    if (busy || tab.failed || merging || new Blob([body]).size > 60000) return false;
    fetch('api/library/note', { method: 'POST', keepalive: true, credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Talixio': '1' }, body }).catch(() => {});
    return true;
  };
}
/** What the open page has not saved yet, saved now (it is left, or the server is about to be asked for its text). */
const viewerFlush = () => (viewerEd?.save && ftabOf(lib.file?.id)?.dirty ? viewerEd.save() : Promise.resolve(true));
document.addEventListener('visibilitychange', () => { if (document.hidden) viewerFlush(); });
$('#viewer').addEventListener('pointerdown', e => { if (e.target.closest('.viewer-actions, #viewer-versions, #viewer-assist, #viewer-pii')) viewerFlush(); });
addEventListener('beforeunload', e => { // what cannot be sent on its own, or was refused: the browser asks before leaving
  const L = ftabs.list.filter(x => x.auto && x.dirty);
  if (!L.length || (L.length === 1 && L[0].id === lib.file?.id && viewerEd?.last?.())) return;
  viewerFlush(); e.preventDefault();
});
/** The open file, ready to be written in: its Edit tab, or its page out of reading. */
function viewerEdit() {
  const b = $('#viewer-body [data-tab=edit]');
  if (b) b.click(); else if (viewerEd?.write && viewerContent) viewerEd.write(true); else if (viewerContent) viewerEd?.focus?.();
}
function fullViewer(on) {
  const v = $('#viewer'), b = $('#viewer-full'), fs = $('#viewer-fs');
  v.classList.toggle('full', on);
  if (b) { b.textContent = on ? 'Exit full screen' : 'Full screen'; b.setAttribute('aria-pressed', String(on)); }
  if (fs) {
    fs.setAttribute('aria-pressed', String(on)); fs.setAttribute('aria-label', t(on ? 'Exit full screen' : 'Full screen'));
    fs.title = t(on ? 'Exit full screen (Esc)' : 'Full screen (F)'); fs.innerHTML = icon(on ? 'minimize' : 'maximize');
  }
  viewerChrome();
}
function closeViewer() {
  const saved = viewerFlush();
  presenceStop(saved);
  saved.then(() => { if (lib.wrote) { lib.wrote = false; loadLibrary(); } }); // sizes and dates, once the page is left
  ftabStash(); fullViewer(false); viewerEd?.destroy(); viewerEd = null; viewerContent = null; unmountPdf(); unmountOffice();
  $('#viewer').hidden = true; lib.file = null; document.body.classList.remove('viewer-open'); renderFtabs();
  assistRender();
}

// ---- 1.99.0, co-editing (docs/design/explorateur.md, task 4.2): one person, several windows and devices ----
/** This page's id, for the server to tell its windows apart (Presence), and the device's name as people read it. */
const TAB_ID = globalThis.crypto?.randomUUID?.() || (Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12));
function deviceName() {
  const u = navigator.userAgent;
  const browser = /Edg\//.test(u) ? 'Edge' : /OPR\//.test(u) ? 'Opera' : /Firefox\//.test(u) ? 'Firefox' : /Chrome\//.test(u) ? 'Chrome' : /Safari\//.test(u) ? 'Safari' : t('a browser');
  const os = /iPhone/.test(u) ? 'iPhone' : /iPad/.test(u) ? 'iPad' : /Android/.test(u) ? 'Android' : /Windows/.test(u) ? 'Windows'
    : /Mac OS X/.test(u) ? 'Mac' : /CrOS/.test(u) ? 'ChromeOS' : /Linux/.test(u) ? 'Linux' : '';
  return os ? t('{browser} on {os}', { browser, os }) : browser;
}
let DEVICE = ''; // set on first use: the dictionary is loaded by then
const device = () => DEVICE ||= deviceName();
/** The open file's presence: every 20 seconds (and on coming back to the page) the window says it has it open; the answer
 *  is the other windows that do, and the file's content now, so a change made elsewhere is seen before saving. */
const pres = { id: 0, tab: null, timer: 0, seq: 0, rev: '', dirty: false, reloading: false };
function presenceStart(f, tab) {
  if (pres.id && pres.id !== f.id) presenceGone(pres.id);
  pres.id = f.id; pres.tab = tab; pres.rev = ''; pres.dirty = false; pres.reloading = false; clearInterval(pres.timer);
  pres.timer = setInterval(presenceBeat, 20000);
  $('#viewer-presence').hidden = true;
  presenceBeat();
}
/** $after: the last save, which the server must have before it reads the file again (Presence::beat). */
function presenceStop(after = Promise.resolve()) {
  const id = pres.id; if (id) after.finally(() => { if (pres.id !== id) presenceGone(id); });
  pres.id = 0; pres.tab = null; pres.rev = ''; pres.seq++; clearInterval(pres.timer);
  $('#viewer-presence').hidden = true;
}
function presenceGone(id) { // sent as the page goes away too: keepalive
  fetch(`api/files/${id}/presence`, { method: 'POST', keepalive: true, credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Talixio': '1' },
    body: JSON.stringify({ tab: TAB_ID, gone: true }) }).catch(() => {});
}
/** Being edited: unsaved changes, or a page that saves itself typed in a minute ago at most. */
const ftabEditing = tb => !!tb && (tb.dirty || (tb.typed || 0) > Date.now() - 60000);
async function presenceBeat() {
  const id = pres.id; if (!id) return;
  const n = ++pres.seq;
  let r; try { r = await post(`api/files/${id}/presence`, { tab: TAB_ID, device: device(), editing: ftabEditing(ftabOf(id)) }); } catch { return; }
  if (n === pres.seq && pres.id === id) presenceRender(r);
}
function presenceRender(r) {
  const el = $('#viewer-presence'), tab = pres.tab, parts = [];
  // 1.107.0: a new version written by the assistant shows at once when nothing here is unsaved (a text's tab, or Collabora
  // saying so); the editor's own saves (Collabora's) move the version this window has without a word
  pres.rev ||= r.rev;
  const base = tab?.rev || pres.rev, dirty = tab ? !!ftabOf(pres.id)?.dirty : pres.dirty;
  const byAssistant = !!(base && r.rev && r.rev !== base && r.origin === 'assistant');
  if (tab?.auto && r.rev && base && r.rev !== base) { if (!dirty) presencePull(byAssistant); r = { ...r, rev: '' }; } // 1.229.0: the other version comes in by itself; with something unsaved here, the save under way merges both
  else if (byAssistant && !dirty) { if (!pres.reloading) { pres.reloading = true; presenceReload(true); } return; }
  if (!tab && r.rev && !byAssistant) pres.rev = r.rev;
  const others = r.others || [];
  if (others.length) {
    const who = others.map(o => (o.device || t('another window')) + (o.editing ? ' ' + t('(editing)') : '')).join(', ');
    parts.push(`<span class="vp-item">${icon('users')}<span class="no-i18n">${esc(t('Also open on {devices}', { devices: who }))}</span></span>`);
  }
  if (tab?.rev && r.rev && r.rev !== tab.rev) { // changed elsewhere: another window, the assistant, Collabora, a share
    const dirty = !!ftabOf(pres.id)?.dirty;
    parts.push(`<span class="vp-item vp-changed">${icon('rotate-cw')}<span>${esc(t(dirty ? 'Changed elsewhere since you opened it: saving will merge both versions.' : 'Changed elsewhere since you opened it.'))}</span>`
      + (dirty ? '' : `<button type="button" class="btn small btn-quiet" data-pres-reload>${esc(t('Reload'))}</button>`) + '</span>');
  } else if (!tab && byAssistant) // Collabora with unsaved changes: reloading would lose them, so the person chooses
    parts.push(`<span class="vp-item vp-changed">${icon('rotate-cw')}<span>${esc(t('The assistant saved a new version: reloading it drops what you typed since your last save.'))}</span>`
      + `<button type="button" class="btn small btn-quiet" data-pres-reload>${esc(t('Reload'))}</button></span>`);
  el.innerHTML = parts.join('');
  el.hidden = !parts.length;
}
$('#viewer-presence').addEventListener('click', e => { if (e.target.closest('[data-pres-reload]') && pres.id) presenceReload(false); });
/** 1.229.0: the version saved elsewhere, put in the page while nothing here is unsaved: the caret and the place stay. */
async function presencePull(byAssistant) {
  const f = lib.file, tab = pres.tab, ed = viewerEd; if (!f || pres.pulling) return;
  pres.pulling = true;
  try {
    const d = await api(`api/files/${f.id}/text`);
    if (lib.file !== f || viewerEd !== ed || tab.dirty) return;
    tab.base = d.text; tab.rev = d.rev || ''; await ed.sync(d.text); ftabDirty(f.id, false); viewerChromeSoon();
    if (byAssistant) toast(t('The assistant saved a new version of this file.'));
  } catch {} finally { pres.pulling = false; }
}
/** The open file again, on its version now; the Edit tab stays open. $auto: the assistant's version, shown by itself. */
async function presenceReload(auto) {
  const editing = !!$('#viewer-body [data-tab=edit][aria-selected=true]');
  const page = $('#viewer .mde-page'), top = page?.scrollTop, caret = page?.contains(document.activeElement);
  await openFile(pres.id);
  if (editing || caret) viewerEdit();
  if (top) $('#viewer .mde-page')?.scrollTo(0, top); // 1.228.0: a document read or written stays at the same place
  if (auto) toast(t('The assistant saved a new version of this file.'));
}
document.addEventListener('visibilitychange', () => { if (!document.hidden) presenceBeat(); });
addEventListener('pagehide', () => { if (pres.id) presenceGone(pres.id); });
/** A save refused because the file changed meanwhile (409): the other version fetched, both merged line by line from the
 *  text this edit started from (docdiff.js, merge3). Where both changed the same lines, the person chooses which wins. The
 *  merge goes into the editor, unsaved: the person checks it, then saves. */
async function coeditMerge(f, tab, mine) {
  let d; try { [d] = await Promise.all([api(`api/files/${f.id}/text`), loadDiff()]); } catch (e) { toast(e.message); return; }
  if (lib.file !== f) return;
  // 1.99.1: line ends compared alike (a text area gives \n, a Windows file has \r\n); the editor's own kept
  const lf = x => String(x ?? '').replace(/\r\n/g, '\n');
  const base = lf(tab.base), theirs = lf(d.text);
  const merge = prefer => { const now = viewerContent ? viewerContent() : mine; // typed while the other version came: kept
    const r = TalixioDiff.merge3(base, lf(now), theirs, prefer); return { ...r, text: /\r\n/.test(now) ? r.text.replace(/\n/g, '\r\n') : r.text }; };
  let m = merge('mine');
  if (m.conflicts) {
    const pick = await mergeAsk(m.conflicts);
    if (!pick || lib.file !== f) return;
    m = merge(pick);
  }
  tab.base = d.text; tab.rev = d.rev || ''; // the next save is checked against the version just merged in
  await viewerReplace(m.text);
  const msg = t(tab.auto ? 'Merged with the version saved elsewhere.' : 'Merged with the version saved elsewhere: check it, then save.');
  const st = $('#viewer-state'); if (st && !tab.auto) st.textContent = msg;
  toast(msg); presenceBeat();
}
function mergeAsk(n) {
  const d = $('#merge-dialog');
  $('#merge-text').textContent = t('You and the other version changed the same lines in {n} place(s). Everything else from both is kept. Which version should win in those places?', { n });
  d.returnValue = '';
  d.showModal();
  return new Promise(res => d.addEventListener('close', () => res(d.returnValue), { once: true }));
}

// ---- 1.92.0, the explorer (docs/design/explorateur.md, step 1): files open as tabs, full screen with an outline ----
/** The open files, in the order they were opened. A tab left with unsaved changes keeps them (draft) in this page only:
 *  never in the browser's storage, where a document's text would outlive the session. Only ids and names are kept. */
const ftabs = { list: [] };
const FTABS_KEY = LSK + 'talixio.lib.tabs';
try { ftabs.list = (JSON.parse(localStorage.getItem(FTABS_KEY) || '[]') || []).filter(x => x && Number.isInteger(+x.id) && +x.id > 0).slice(0, 30)
  .map(x => ({ id: +x.id, name: String(x.name || ''), kind: String(x.kind || 'md'), dirty: false, draft: null })); } catch { ftabs.list = []; }
const ftabOf = id => ftabs.list.find(x => x.id === id);
function ftabsSave() { try { localStorage.setItem(FTABS_KEY, JSON.stringify(ftabs.list.map(({ id, name, kind }) => ({ id, name, kind })))); } catch {} }
function ftabAdd(f) {
  let tb = ftabOf(f.id);
  if (!tb) { tb = { id: f.id, name: f.name, kind: fileFt(f), dirty: false, draft: null }; ftabs.list.push(tb); }
  tb.name = f.name; tb.kind = fileFt(f);
  ftabsSave(); renderFtabs();
  return tb;
}
function ftabRemove(id) { ftabs.list = ftabs.list.filter(x => x.id !== id); ftabsSave(); }
function ftabDirty(id, on) {
  const tb = ftabOf(id); if (!tb) return;
  if (!on) tb.draft = null;
  if (tb.dirty !== on) { tb.dirty = on; tb.confirm = false; renderFtabs(); if (id === pres.id) presenceBeat(); } // 1.99.0: the other windows see it
}
/** The open file's unsaved text goes into its tab before the reader shows something else. */
function ftabStash() {
  const f = lib.file, tb = f && ftabOf(f.id);
  if (tb?.dirty && viewerContent) { try { tb.draft = viewerContent(); } catch {} viewerFlush(); }
}
/** The reader's ✕ and Escape: a saved file's tab closes, a tab with unsaved changes stays, with them. */
function ftabLeave() {
  const f = lib.file;
  if (f) {
    const tb = ftabOf(f.id), saved = tb?.auto && viewerFlush();
    ftabStash(); if (!tb?.dirty) ftabRemove(f.id);
    else if (saved) saved.then(ok => { if (ok && lib.file?.id !== f.id && !tb.dirty) { ftabRemove(f.id); renderFtabs(); } }); // it goes once saved
  }
  closeViewer();
}
/** A tab's own ✕: unsaved changes are dropped only on a second click. */
function ftabClose(id) {
  const tb = ftabOf(id); if (!tb) return;
  if (tb.auto && tb.dirty && !tb.failed && lib.file?.id === id && !$('#viewer').hidden) { ftabLeave(); return; }
  if (tb.dirty && !tb.confirm) { tb.confirm = true; renderFtabs(); toast(t('Unsaved changes: click ✕ again to close without saving.')); return; }
  ftabRemove(id);
  if (lib.file?.id === id) { lib.file = null; closeViewer(); } else renderFtabs();
}
const FT_ICON = { md: 'file-text', xls: 'file-spreadsheet', img: 'image', pdf: 'file', doc: 'file-text' };
function renderFtabs() {
  const v = $('#viewer'), open = !v.hidden, full = v.classList.contains('full'), cur = open ? lib.file?.id : null;
  const html = `<button type="button" class="ftab ftab-lib"${open ? '' : ' aria-current="page"'}>${icon('folder')}<span>${esc(t('Library'))}</span></button>`
    + ftabs.list.map(x => `<span class="ftab${x.dirty && (!x.auto || x.failed) ? ' dirty' : ''}${x.confirm ? ' confirm' : ''}" data-id="${x.id}"${x.id === cur ? ' aria-current="page"' : ''}>`
      + `<button type="button" class="ftab-open" title="${esc(x.name)}">${icon(FT_ICON[x.kind] || 'file')}<span class="ftab-name no-i18n">${esc(x.name)}</span>`
      + (x.dirty && (!x.auto || x.failed) ? `<i class="ftab-dot" title="${esc(t('Unsaved changes'))}"></i>` : '') + '</button>'
      + `<button type="button" class="ftab-x" aria-label="${esc(t('Close {name}', { name: x.name }))}" title="${esc(t(x.confirm ? 'Click again to close without saving' : 'Close'))}">${icon('x')}</button></span>`).join('');
  for (const nav of [$('#lib-tabs'), $('#viewer-tabs')]) { if (nav) nav.innerHTML = html; }
  $('#lib-tabs').hidden = !ftabs.list.length;
  $('#viewer-tabs').hidden = !open || !(full || ftabs.list.length > 1);
}
for (const nav of [$('#lib-tabs'), $('#viewer-tabs')]) nav.addEventListener('click', e => {
  const el = e.target.closest('.ftab-lib, .ftab-open, .ftab-x'); if (!el) return;
  if (el.classList.contains('ftab-lib')) { if (!$('#viewer').hidden) closeViewer(); return; }
  const id = +el.closest('.ftab').dataset.id;
  if (el.classList.contains('ftab-x')) ftabClose(id);
  else if (!(lib.file?.id === id && !$('#viewer').hidden)) { if ($('#view-library').hidden && $('#viewer').hidden) location.hash = '#library'; openFile(id); }
});
const isMd = name => /\.(md|markdown)$/i.test(name || '');
/** The headings of a Markdown text (outside code blocks), for the outline. */
function mdHeadings(text) {
  const out = []; let fence = false;
  for (const line of String(text || '').split('\n')) {
    if (/^ {0,3}(```|~~~)/.test(line)) { fence = !fence; continue; }
    const m = !fence && line.match(/^ {0,3}(#{1,6})\s+(.+?)\s*#*\s*$/);
    if (m) out.push({ level: m[1].length, text: m[2].replace(/[*_`]/g, '') });
  }
  return out;
}
const countWords = text => (String(text || '').match(/[\p{L}\p{N}]+(?:['’-][\p{L}\p{N}]+)*/gu) || []).length;
let viewerChromeT = 0;
function viewerChromeSoon() { clearTimeout(viewerChromeT); viewerChromeT = setTimeout(viewerChrome, 400); }
/** 1.228.0: the outline of a Markdown page. With room beside the page it stays open (the choice is kept); without, it comes
 *  over the page from its button and goes once a heading is chosen. */
const PLAN_KEY = LSK + 'talixio.lib.plan', PLAN_ROOM = 940;
const plan = { side: true, over: false, room: null, pick: -1 };
try { plan.side = localStorage.getItem(PLAN_KEY) !== '0'; } catch {}
const planRoom = () => $('#viewer-body').clientWidth + ($('#viewer-outline').classList.contains('over') ? 0 : $('#viewer-outline').offsetWidth) >= PLAN_ROOM;
function planToggle() {
  if (planRoom()) { plan.side = !plan.side; try { localStorage.setItem(PLAN_KEY, plan.side ? '1' : '0'); } catch {} } else plan.over = !plan.over;
  viewerChrome();
}
new ResizeObserver(() => { if (!$('#viewer').hidden && planRoom() !== plan.room) viewerChrome(); }).observe($('#viewer-body'));
/** The heading being read, marked in the outline. */
let planT = 0;
function planSpy() {
  cancelAnimationFrame(planT);
  planT = requestAnimationFrame(() => {
    const page = $('#viewer .mde-page'), L = $('#viewer-outline').hidden ? [] : [...$('#viewer-outline').querySelectorAll('a')], H = L.length && viewerEd?.headings?.();
    if (!page || !H) return;
    const p = page.getBoundingClientRect(), top = i => H[i]?.el?.getBoundingClientRect?.().top ?? Infinity;
    if (!(top(plan.pick) >= p.top - 1 && top(plan.pick) < p.bottom)) plan.pick = -1; // the one just chosen, as long as it is on the screen (the last ones cannot reach the top)
    let n = Math.max(0, plan.pick); if (plan.pick < 0) H.forEach((h, i) => { if (top(i) < p.top + 80) n = i; });
    L.forEach((a, i) => { if (i === n) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current'); });
  });
}
/** The reader's frame: the tabs, the outline and the status bar of a Markdown page, and of any file in full screen. */
function viewerChrome() {
  const v = $('#viewer'), f = lib.file, full = !v.hidden && v.classList.contains('full'), page = !v.hidden && !!$('#viewer-rte');
  renderFtabs();
  const ol = $('#viewer-outline'), st = $('#viewer-status');
  if (!ol || !st) return;
  if (!(full || page) || !f) { ol.hidden = true; st.hidden = true; return; }
  let heads = page && viewerEd?.headings?.(), text = page && viewerEd?.text;
  if (text == null || text === false) { text = lib.viewText || ''; if (viewerContent) { try { text = viewerContent(); } catch {} } }
  heads ||= isMd(f.name) ? mdHeadings(text) : [];
  plan.room = planRoom();
  ol.classList.toggle('over', !plan.room);
  ol.hidden = !heads.length || !(plan.room ? plan.side : plan.over);
  const html = ol.hidden ? '' : `<b>${esc(t('Outline'))}</b>` + heads.map((h, i) => `<a href="#" data-h="${i}" class="no-i18n" style="padding-left:calc(var(--sp-3) * ${h.level - 1} + var(--sp-2))">${esc(h.text)}</a>`).join('');
  if (ol._html !== html) { ol.innerHTML = html; ol._html = html; }
  const pb = $('#viewer-plan'); if (pb) { pb.disabled = !heads.length; pb.setAttribute('aria-pressed', String(!ol.hidden)); }
  planSpy();
  const type = isMd(f.name) ? 'Markdown' : /\.(csv|tsv)$/i.test(f.name) ? t('Table') : f.kind === 'text' ? t('Text') : fileLabel(f);
  const words = ['text', 'office', 'pdf'].includes(f.kind) || f.note ? t('{n} words', { n: countWords(text) }) : '';
  const lvl = LEVELS[lib.level]?.label;
  st.innerHTML = [type, words, lvl && t(lvl)].filter(Boolean).map(x => `<span>${esc(x)}</span>`).join('')
    + `<span class="viewer-keys">${!full ? '' : esc(t(viewerContent ? 'Ctrl+S save · Esc leave full screen' : 'Esc leave full screen'))}</span>`;
  st.hidden = false;
}
$('#viewer-outline').addEventListener('click', e => {
  const a = e.target.closest('a[data-h]'); if (!a) return; e.preventDefault();
  const n = +a.dataset.h;
  if (!plan.room) { plan.over = false; viewerChrome(); }
  const h = viewerEd?.headings?.()?.[n]?.el;
  if (h) { h.scrollIntoView({ block: 'start', behavior: 'smooth' }); setTimeout(() => { plan.pick = n; planSpy(); }, 500); return; }
  const ta = document.querySelector('#viewer .md-src:not([hidden]), #viewer-editor');
  if (ta) { // the source: the cursor to the heading's line
    let seen = -1, pos = 0, fence = false;
    for (const line of ta.value.split('\n')) {
      if (/^ {0,3}(```|~~~)/.test(line)) fence = !fence;
      else if (!fence && /^ {0,3}#{1,6}\s+/.test(line) && ++seen === n) break;
      pos += line.length + 1;
    }
    ta.focus(); ta.setSelectionRange(pos, pos);
  }
});
$('#viewer-fs').addEventListener('click', () => fullViewer(!$('#viewer').classList.contains('full')));
const typing = el => !!el?.closest?.('input, textarea, select, [contenteditable=""], [contenteditable=true], .ProseMirror');
document.addEventListener('keydown', e => {
  if (e.defaultPrevented || e.altKey) return;
  const open = !$('#viewer').hidden;
  if ((e.ctrlKey || e.metaKey) && !e.shiftKey && e.key.toLowerCase() === 's' && open) { // Ctrl+S: save the open file
    const b = $('#viewer-save'); if (b && b.offsetParent) { e.preventDefault(); b.click(); }
    else if (viewerEd?.save) { e.preventDefault(); viewerEd.save().then(ok => { if (ok && !ftabOf(lib.file?.id)?.dirty) { const st = $('#viewer-state'); if (st && viewerEd?.save) st.textContent = t('Saved'); } }); }
    return;
  }
  if ((e.ctrlKey || e.metaKey) && !e.shiftKey && e.key.toLowerCase() === 'f' && open && !e.target.closest?.('.mde-find') && !document.querySelector('dialog[open]')) {
    if (viewerEd?.find?.()) e.preventDefault(); // Ctrl+F: the page's own search; pressed again in it, the browser's
    return;
  }
  if (e.ctrlKey || e.metaKey || e.key.toLowerCase() !== 'f' || typing(e.target) || document.querySelector('dialog[open]')) return;
  if (open) { e.preventDefault(); fullViewer(!$('#viewer').classList.contains('full')); }
  else if (!$('#view-library').hidden && lib.cur) { e.preventDefault(); openFile(lib.cur, { full: true }); }
});

// ---- 1.93.0, the explorer (docs/design/explorateur.md, step 1, second delivery): Ctrl+P, the New dialog, the assistant ----
/** Ctrl+P (Cmd+P): open a file by its name, the recent ones first; what the server finds by name and in the content comes
 *  as one types, and the last line creates a file with the name typed. */
let quickUi = null;
const quickFileIcon = f => icon({ xls: 'file-spreadsheet', img: 'image', pdf: 'file' }[fileFt(f)] || 'file-text');
const quickOpen = () => quickUi || (quickUi = window.TalixioUI?.command({
  id: 'quick-open', label: t('Open a file'), placeholder: t('File name or words inside…'), empty: t('No file found'), close: t('Close'),
  groups: () => [{ label: t('Recent files'), limit: 8, items: lib.recents.map(f => ({ id: 'file:' + f.id, label: f.name, hint: f.folder, raw: true, icon: quickFileIcon(f), keywords: f.folder, run: () => quickGo(f.id) })) }],
  dynamic: async (q, signal) => {
    const create = { label: t('Create'), items: [{ id: 'create', label: t('New file “{name}”…', { name: q }), raw: true, icon: icon('plus'), run: () => newFileDialog(undefined, q) }] };
    let r;
    try { r = await api(`api/library/search?q=${encodeURIComponent(q)}&folder=%2F&mode=quick`, { signal }); } catch (e) { if (e.name === 'AbortError') throw e; return [create]; }
    const terms = fold(q).split(/\s+/).filter(Boolean);
    const shown = new Set(lib.recents.filter(f => terms.every(w => fold(f.name + ' ' + f.folder).includes(w))).map(f => f.id)); // already in Recent files
    const names = (r.names?.files || []).filter(f => !shown.has(f.id));
    names.forEach(f => shown.add(f.id));
    const inside = []; for (const h of r.results || []) if (!shown.has(h.id)) { shown.add(h.id); inside.push(h); }
    return [
      { label: t('Files'), items: names.slice(0, 10).map(f => ({ id: 'file:' + f.id, label: f.name, hint: f.folder, raw: true, icon: quickFileIcon(f), run: () => quickGo(f.id) })) },
      { label: t('In the content'), items: inside.slice(0, 8).map(h => ({ id: 'text:' + h.id, label: h.name, hint: (h.snippet || '').slice(0, 80), raw: true, icon: icon('search'), run: () => quickGo(h.id, h.page) })) },
      create,
    ];
  },
}));
/** A file chosen in Ctrl+P: opened over the library, in a tab. */
async function quickGo(id, page) {
  if ((location.hash.slice(1).split('/')[0] || 'chat') !== 'library') await paletteGo('library');
  openFile(id, page ? { page } : {});
}
document.addEventListener('keydown', e => {
  if (!(e.metaKey || e.ctrlKey) || e.altKey || e.shiftKey || (e.key || '').toLowerCase() !== 'p' || e.isComposing) return;
  if ($('#shell').hidden || document.querySelector('dialog[open]:not(#quick-open)')) return;
  const q = quickOpen(); if (!q) return;
  e.preventDefault(); libFavsLoad().then(() => q.toggle(document.activeElement));
});

/** « New file »: a name, a kind (note, table, text, or a note the assistant drafts from a request), a folder; the file
 *  opens in full screen. The assistant's draft is asked in the conversation of the space you are in, like any message. */
const NEW_KINDS = [
  ['md', 'Note', 'Markdown: headings, lists, tables', 'file-text'],
  ['csv', 'Table', 'CSV: rows and columns, opens as a table', 'file-spreadsheet'],
  ['txt', 'Text', 'Plain text', 'file'],
  ['ai', 'Drafted by the assistant', 'A note written from what you ask', 'sparkles'],
];
const NEW_OFFICE = [ // 1.97.0: when Collabora Online is set up, a blank file opened in it (Collabora::create)
  ['docx', 'Word document', 'Opens in the document editor', 'file-text'],
  ['xlsx', 'Excel spreadsheet', 'Opens in the document editor', 'file-spreadsheet'],
  ['pptx', 'PowerPoint presentation', 'Opens in the document editor', 'monitor'],
];
function newFileDialog(where, name = '') {
  const folder0 = typeof where === 'string' ? where : (lib.folder && lib.folder !== '/' && !lib.readonly ? lib.folder : '/Notes');
  const d = document.createElement('dialog'); d.className = 'dialog new-file'; d.id = 'new-file'; d.setAttribute('aria-labelledby', 'nf-title');
  d.innerHTML = `<form method="dialog" class="nf-form"><h3 id="nf-title">${esc(t('New file'))}</h3>
    <fieldset class="nf-kinds"><legend>${esc(t('Kind'))}</legend>${[...NEW_KINDS, ...(state.status?.office ? NEW_OFFICE : [])].map(([k, l, h, ic], i) => `<label class="nf-kind"><input type="radio" name="nf-kind" value="${k}"${i ? '' : ' checked'}>${icon(ic)}<span><b>${esc(t(l))}</b><small>${esc(t(h))}</small></span></label>`).join('')}</fieldset>
    <label class="nf-field">${esc(t('Name'))}<input id="nf-name" class="no-i18n" maxlength="120" autocomplete="off"></label>
    <label class="nf-field" id="nf-ask-box" hidden>${esc(t('What should it say?'))}<textarea id="nf-ask" rows="3" placeholder="${esc(t('For example: minutes of Monday\'s meeting, with the decisions and the next steps'))}"></textarea></label>
    <label class="nf-field">${esc(t('Folder'))}<input id="nf-folder" class="no-i18n" list="folder-list" autocomplete="off"></label>
    <p class="muted small" id="nf-note" hidden>${esc(t('The request goes to the assistant in the conversation of this space; the file is made from its answer.'))}</p>
    <div class="row"><button class="btn btn-primary" id="nf-create" type="submit" value="create">${esc(t('Create'))}</button><span id="nf-state" class="muted small" role="status"></span><span class="spacer"></span><button class="btn btn-quiet" type="button" value="" id="nf-cancel">${esc(t('Cancel'))}</button></div></form>`;
  document.body.append(d);
  const nameEl = d.querySelector('#nf-name'), folderEl = d.querySelector('#nf-folder'), ask = d.querySelector('#nf-ask');
  nameEl.value = name; folderEl.value = folder0;
  const kind = () => d.querySelector('[name=nf-kind]:checked').value;
  const sync = () => { const ai = kind() === 'ai'; d.querySelector('#nf-ask-box').hidden = !ai; d.querySelector('#nf-note').hidden = !ai; };
  d.querySelectorAll('[name=nf-kind]').forEach(r => r.onchange = sync);
  d.querySelector('#nf-cancel').onclick = () => d.close();
  d.addEventListener('close', () => d.remove());
  d.querySelector('form').onsubmit = async e => {
    e.preventDefault();
    const k = kind(), btn = d.querySelector('#nf-create'), st = d.querySelector('#nf-state');
    if (NEW_OFFICE.some(o => o[0] === k)) { // a blank Word, Excel or PowerPoint file, opened in Collabora
      btn.disabled = true;
      try {
        const { file } = await post('api/files/office-new', { folder: folderEl.value.trim() || '/Documents', name: nameEl.value.trim(), kind: k });
        d.close();
        await paletteGo('library');
        if (lib.folder !== file.folder) { location.hash = '#library' + (file.folder === '/' ? '' : file.folder); await new Promise(r => setTimeout(r, 150)); }
        await loadLibrary();
        await openFile(file.id, { full: true });
      } catch (err) { btn.disabled = false; toast(err.message); }
      return;
    }
    const ext = k === 'ai' ? 'md' : k;
    let base = nameEl.value.trim().replace(/\.(md|markdown|csv|txt)$/i, '') || (k === 'csv' ? t('Table') : k === 'txt' ? t('Text') : t('Note'));
    const folder = folderEl.value.trim() || '/Notes';
    let content = { md: `# ${base}\n\n`, csv: `${t('Column 1')},${t('Column 2')}\n,\n`, txt: '' }[ext === 'md' ? 'md' : ext];
    btn.disabled = true;
    try {
      if (k === 'ai') {
        const want = ask.value.trim();
        if (!want) { ask.focus(); btn.disabled = false; return; }
        st.textContent = t('The assistant is writing…');
        const r = await post('api/chat', { text: t('Write the content of a Markdown note titled “{name}”: {ask}. Answer with the note only, in Markdown, without any comment before or after.', { name: base, ask: want }), space: state.space });
        const a = [...(r.messages || [])].reverse().find(m => m.role === 'assistant');
        content = (typeof a?.content === 'string' ? a.content : '').trim();
        if (!content) throw new Error(t('The assistant gave no text.'));
        content += '\n';
      }
      const { file } = await post('api/library/note', { folder, name: `${base}.${ext}`, content });
      d.close();
      await paletteGo('library');
      if (lib.folder !== file.folder) { location.hash = '#library' + (file.folder === '/' ? '' : file.folder); await new Promise(r => setTimeout(r, 150)); }
      await loadLibrary();
      await openFile(file.id, { full: true });
      if (k !== 'ai') viewerEdit();
    } catch (err) { st.textContent = ''; btn.disabled = false; toast(err.message); }
  };
  d.showModal(); sync();
  (name ? nameEl : d.querySelector('[name=nf-kind]:checked')).focus();
  return d;
}

/** The assistant beside the open file: a question about it, the answer under it, to copy or to add at the end of the file.
 *  It is a message of the conversation of the space you are in, the file attached (the saved version of it).
 *  1.98.0 (task 4.1): or a change to make: the assistant gives the document back changed (api/files/<id>/propose, the
 *  text as it is in the editor), and its changes are shown one by one (docdiff.js) to accept or refuse; the accepted
 *  ones go into the editor, saved as usual. */
const assist = { open: false, threads: new Map() };
const assistEditable = f => !!viewerContent && /\.(md|markdown|txt|csv|tsv)$/i.test(f.name);
function assistLine(cls, sign, parts) {
  const body = parts.map(([w, ch]) => ch ? `<mark>${esc(w)}</mark>` : esc(w)).join('');
  return `<div class="${cls}"><span class="va-sign" aria-hidden="true">${sign}</span><span class="no-i18n">${body || '&nbsp;'}</span></div>`;
}
function assistHunk(x, h, k) {
  const pair = h.del.length === h.add.length && h.del.length <= 20 ? h.del.map((d, i) => TalixioDiff.words(d.replace(/\r$/, ''), h.add[i].replace(/\r$/, ''))) : null;
  const del = h.del.map((l, i) => assistLine('va-del', '−', pair ? pair[i][0] : [[l.replace(/\r$/, ''), false]]));
  const add = h.add.map((l, i) => assistLine('va-add', '+', pair ? pair[i][1] : [[l.replace(/\r$/, ''), false]]));
  const st = x.ok[k], done = x.state !== 'review';
  return `<div class="va-hunk${st === true ? ' ok' : st === false ? ' no' : ''}" role="group" aria-label="${esc(t('Change {n} of {total}', { n: k + 1, total: x.hunks.length }))}">`
    + `<div class="va-hunk-head muted small">${esc(t('Line {n}', { n: h.at + 1 }))}</div><div class="va-lines">${del.join('')}${add.join('')}</div>`
    + (done ? '' : `<div class="va-acts"><button type="button" class="btn small btn-quiet" data-va-ok="${k}" aria-pressed="${st === true}">${icon('check')}${esc(t('Accept'))}</button><button type="button" class="btn small btn-quiet" data-va-no="${k}" aria-pressed="${st === false}">${icon('x')}${esc(t('Refuse'))}</button></div>`)
    + '</div>';
}
function assistEditHtml(x, i) {
  if (x.err) return `<div class="va-a"><p class="va-err">${esc(x.err)}</p></div>`;
  if (x.state === 'page') return `<div class="va-a va-edit" data-va-edit="${i}"><p>${esc(x.total === 1 ? t('1 change proposed, shown in the page: accept or refuse it there.') : t('{n} changes proposed, shown in the page: accept or refuse each one there.', { n: x.total }))}</p></div>`;
  if (x.state === 'paged') return `<div class="va-a va-edit" data-va-edit="${i}"><p class="muted">${esc(x.applied || !x.lost ? (x.applied ? t('{n} of {total} changes accepted.', { n: x.applied, total: x.total }) : t('Changes refused.')) : t('Changes set aside.'))}</p></div>`;
  if (!x.hunks) return `<div class="va-a va-wait">${SPIN}${esc(t('The assistant is writing its changes…'))}</div>`;
  if (!x.hunks.length) return `<div class="va-a"><p class="muted">${esc(t('The assistant proposes no change.'))}</p></div>`;
  const n = x.hunks.length, ok = x.ok.filter(v => v === true).length;
  const head = x.state === 'applied' ? t('{n} of {total} changes applied: save to keep them.', { n: x.applied, total: n })
    : x.state === 'refused' ? t('Changes refused.') : n === 1 ? t('1 change proposed') : t('{n} changes proposed', { n });
  return `<div class="va-a va-edit" data-va-edit="${i}"><div class="va-edit-head"><b>${esc(head)}</b></div>${x.hunks.map((h, k) => assistHunk(x, h, k)).join('')}`
    + (x.state === 'review' ? `<div class="va-acts"><button type="button" class="btn small btn-primary" data-va-apply="${i}"${ok ? '' : ' disabled'}>${esc(t('Apply the accepted changes ({n})', { n: ok }))}</button>`
      + `<button type="button" class="btn small" data-va-all="${i}">${esc(t('Accept all'))}</button><button type="button" class="btn small btn-quiet" data-va-none="${i}">${esc(t('Refuse all'))}</button></div>` : '')
    + '</div>';
}
function assistRender() {
  const box = $('#viewer-assist'), btn = $('#viewer-assist-btn'), f = lib.file;
  btn.setAttribute('aria-pressed', String(assist.open)); btn.classList.toggle('on', assist.open);
  box.hidden = !assist.open || !f;
  if (box.hidden) { box.innerHTML = ''; return; }
  const th = assist.threads.get(f.id) || [];
  const canInsert = !!viewerContent && !/\.(csv|tsv)$/i.test(f.name), canEdit = assistEditable(f);
  const keep = box.dataset.file === String(f.id) ? box.querySelector('.va-form textarea')?.value || '' : ''; // 1.99.1: a half-typed request stays with its file
  box.dataset.file = String(f.id);
  box.innerHTML = `<div class="va-head"><b>${esc(t('Assistant'))}</b><span class="muted small no-i18n">${esc(f.name)}</span><span class="spacer"></span><button type="button" class="btn btn-quiet icon small" data-va-close aria-label="${esc(t('Close'))}" title="${esc(t('Close'))}">${icon('x')}</button></div>`
    + `<div class="va-thread" role="log" aria-live="polite">${th.length ? th.map((x, i) => `<div class="va-q no-i18n">${x.edit ? icon('pencil') : ''}${esc(x.q)}</div>`
      + (x.edit ? assistEditHtml(x, i) : x.a == null ? `<div class="va-a va-wait">${SPIN}${esc(t('Reading the file…'))}</div>`
        : `<div class="va-a"><div class="va-text no-i18n">${md(x.a)}</div><div class="va-acts"><button type="button" class="btn small btn-quiet" data-va-copy="${i}">${icon('copy')}${esc(t('Copy'))}</button>${canInsert ? `<button type="button" class="btn small btn-quiet" data-va-insert="${i}">${esc(t('Insert at the end'))}</button>` : ''}</div></div>`
          + (x.aps || []).map((p, k) => assistApprovalHtml(p, i, k)).join(''))).join('')
      : `<p class="muted small">${esc(t(canEdit ? 'Ask about this file, or say what to change in it: the assistant shows its changes, you accept or refuse each one.' : 'Ask about this file: a summary, what it says about a point, a paragraph to add…'))}</p>`}</div>`
    + `<form class="va-form"><textarea rows="2" aria-label="${esc(t('Your question'))}" placeholder="${esc(t(canEdit ? 'Ask, or say what to change…' : 'Ask about this file…'))}"></textarea><div class="va-btns"><button class="btn btn-primary small" type="submit" value="ask">${esc(t('Ask'))}</button>`
    + (canEdit ? `<button class="btn small" type="submit" value="edit" data-va-propose>${icon('pencil')}${esc(t('Change'))}</button>` : '') + '</div></form>'
    + `<p class="muted small va-note">${esc(t(canEdit ? 'A question and its answer are also kept in the conversation; a change is not.' : 'The question and the answer are also kept in the conversation.'))}</p>`;
  box.querySelector('.va-form textarea').value = keep;
  const log = box.querySelector('.va-thread'); log.scrollTop = log.scrollHeight;
}
/** 1.105.0: an approval the assistant asked for while answering beside the file: decided here, the file stays open. */
function assistApprovalHtml(p, i, k) {
  const a = p.a, done = p.state !== 'waiting';
  const st = p.state === 'approved' ? `<span class="status status-done">${icon('check')}${esc(t('Approved'))}</span>` : p.state === 'rejected' ? `<span class="status">${icon('x')}${esc(t('Rejected'))}</span>`
    : `<span class="status status-waiting">${icon('hand')}${esc(t('Waiting for approval'))}</span>`;
  const args = a.args_decoded && Object.keys(a.args_decoded).length ? `<details class="what-args"><summary>${esc(t('Show the details'))}</summary><pre class="no-i18n">${esc(JSON.stringify(a.args_decoded, null, 2))}</pre></details>` : '';
  return `<div class="va-a va-approval" data-va-ap="${i}:${k}"><div class="va-ap-head">${st}<code class="tech no-i18n">#${a.id} · ${esc(a.tool)}</code></div><div class="no-i18n">${esc(a.summary)}</div>${done ? '' : args}`
    + (p.more ? `<div class="va-text no-i18n">${md(p.more)}</div>` : '')
    + (done ? '' : `<div class="va-acts"><button type="button" class="btn small" data-va-d="reject">${esc(t('Reject'))}</button><button type="button" class="btn small btn-primary" data-va-d="approve">${icon('check')}${esc(t('Approve'))}</button></div>`) + '</div>';
}
const pendingIds = async () => { try { return new Set((await api('api/approvals')).approvals.map(a => a.id)); } catch { return new Set(); } };
/** The approvals asked since $seen (ids already waiting before), added to the question's thread. */
async function assistCatch(x, seen) {
  let list = []; try { list = (await api('api/approvals')).approvals; } catch { return; }
  for (const a of list) if (!seen.has(a.id)) { seen.add(a.id); (x.aps ||= []).push({ a, state: 'waiting' }); }
}
/** A new version of the open file written by the assistant (shell_save with file_id): the reader shows it. */
function assistReloadIf(f, messages) {
  if ((messages || []).some(m => typeof m.content === 'string' && m.content.includes(`(file #${f.id};`)) && lib.file?.id === f.id) { toast(t('The assistant saved a new version of this file.')); openFile(f.id); }
}
async function assistAsk(f, q) {
  const th = assist.threads.get(f.id) || []; assist.threads.set(f.id, th);
  const x = { q, a: null }; th.push(x); assistRender();
  const seen = x.seen = await pendingIds();
  try {
    const r = await post('api/chat', { text: q, files: [f.id], editing: f.id, space: state.space });
    const a = [...(r.messages || [])].reverse().find(m => m.role === 'assistant');
    x.a = typeof a?.content === 'string' ? a.content : '';
    await assistCatch(x, seen);
    assistReloadIf(f, r.messages);
  } catch (e) { th.splice(th.indexOf(x), 1); toast(e.message); }
  if (lib.file?.id === f.id) assistRender();
}
async function assistDecide(f, x, p, d) {
  try {
    const r = await post(`api/approvals/${p.a.id}/${d}`);
    p.state = d === 'approve' ? 'approved' : 'rejected';
    const a = [...(r.messages || [])].reverse().find(m => m.role === 'assistant');
    if (typeof a?.content === 'string' && a.content.trim()) p.more = a.content;
    await assistCatch(x, x.seen || new Set());
    assistReloadIf(f, r.messages);
  } catch (e) { toast(e.message); if (/not found|already/i.test(e.message)) p.state = 'gone'; }
  loadApprovals();
  if (lib.file?.id === f.id) assistRender();
}
/** 1.232.0: what the assistant makes of a Markdown page, or of the words selected in it (passage); null when it could not. */
async function mdAssist(f, instruction, passage) {
  const base = viewerContent();
  try {
    const [r] = await Promise.all([post(`api/files/${f.id}/propose`, { instruction, content: base, passage, space: state.space }), loadDiff()]);
    return passage ? r.content : assistOnto(base, r.content);
  } catch (e) { toast(t(e.message)); return null; }
}
/** The assistant's version of a text, on what the page holds now: what was typed while it was writing stays. */
const assistOnto = (base, theirs) => { const now = viewerContent?.() ?? base; return now === base ? theirs : TalixioDiff.merge3(base, now, theirs).text; };
/** The changes shown in the page are all decided: said, and in the panel when they were asked for there. */
function assistReviewed(f, { accepted, total, lost }) {
  const x = (assist.threads.get(f.id) || []).find(x => x.state === 'page');
  if (x) { x.state = 'paged'; x.applied = accepted; x.lost = lost; }
  toast(lost ? t('The document changed since this proposal: ask again.') : !total ? t('The assistant proposes no change.') : accepted ? t('{n} of {total} changes accepted.', { n: accepted, total }) : t('Changes refused.'));
  if (lib.file?.id === f.id) assistRender();
}
/** 1.98.0: the change asked for, proposed by the assistant on the text as it is in the editor, shown change by change. */
async function assistPropose(f, q) {
  const th = assist.threads.get(f.id) || []; assist.threads.set(f.id, th);
  const base = viewerContent();
  const x = { q, edit: true, base, hunks: null, ok: [], state: 'review' }; th.push(x); assistRender();
  try {
    const [r] = await Promise.all([post(`api/files/${f.id}/propose`, { instruction: q, content: base, space: state.space }), loadDiff()]);
    if (lib.file?.id === f.id && viewerEd?.review && r.content !== base) { // 1.232.0: a Markdown page shows them itself
      for (const y of th) if (y.state === 'page') { y.state = 'paged'; y.lost = true; }
      const n = viewerEd.review(assistOnto(base, r.content));
      if (n) { x.state = 'page'; x.total = n; assistRender(); return; }
    }
    x.hunks = TalixioDiff.hunks(base.split('\n'), r.content.split('\n'));
    x.ok = x.hunks.map(() => null);
  } catch (e) { x.err = e.message; }
  if (lib.file?.id === f.id) assistRender();
}
/** The accepted changes put into the editor, if it still holds the text they were proposed on. */
async function assistApply(x, all = false) {
  if (all) x.ok = x.hunks.map(() => true);
  if (viewerContent?.() !== x.base) { toast(t('The document changed since this proposal: ask again.')); return; }
  const text = TalixioDiff.apply(x.base.split('\n'), x.hunks, x.ok).join('\n');
  x.applied = x.ok.filter(v => v === true).length;
  if (!await viewerReplace(text)) return;
  x.state = 'applied'; assistRender();
  toast(t(ftabOf(lib.file?.id)?.auto ? 'Changes applied.' : 'Changes applied: save to keep them.'));
}
/** Text added at the end of the file being edited (it then has unsaved changes); false when it cannot be edited here. */
async function viewerAppend(text) {
  if (!viewerContent) return false;
  viewerEdit();
  if (viewerEd?.append) await viewerEd.append(text);
  else { const ta = $('#viewer-editor'); if (!ta) return false; ta.value = ta.value.replace(/\s*$/, '\n\n') + text.replace(/\s*$/, '\n'); ta.dispatchEvent(new Event('input', { bubbles: true })); }
  return true;
}
/** 1.98.0: the whole text of the file being edited replaced (the assistant's changes accepted); unsaved until saved. */
async function viewerReplace(text) {
  if (!viewerContent) return false;
  viewerEdit();
  if (viewerEd?.replace) await viewerEd.replace(text);
  else { const ta = $('#viewer-editor'); if (!ta) return false; ta.value = text; ta.dispatchEvent(new Event('input', { bubbles: true })); }
  return true;
}
$('#viewer-assist-btn').addEventListener('click', () => { assist.open = !assist.open; assistRender(); if (assist.open) $('#viewer-assist textarea')?.focus(); });
$('#viewer-assist').addEventListener('click', async e => {
  const b = e.target.closest('button'); if (!b) return;
  const f = lib.file, th = f && assist.threads.get(f.id);
  if (b.matches('[data-va-close]')) { assist.open = false; assistRender(); $('#viewer-assist-btn').focus(); return; }
  if (b.dataset.vaD) { // 1.105.0: an approval decided beside the file
    const [i, k] = b.closest('.va-approval').dataset.vaAp.split(':').map(Number), x = th?.[i], p = x?.aps?.[k]; if (!p || p.state !== 'waiting') return;
    b.closest('.va-approval').querySelectorAll('button').forEach(e => e.disabled = true);
    return assistDecide(f, x, p, b.dataset.vaD);
  }
  if (b.closest('.va-edit')) { // a proposal: a change accepted or refused, all at once, or the accepted ones applied
    const x = th?.[+b.closest('.va-edit').dataset.vaEdit]; if (!x || x.state !== 'review') return;
    if (b.dataset.vaOk != null) x.ok[+b.dataset.vaOk] = x.ok[+b.dataset.vaOk] === true ? null : true;
    else if (b.dataset.vaNo != null) x.ok[+b.dataset.vaNo] = x.ok[+b.dataset.vaNo] === false ? null : false;
    else if (b.dataset.vaAll != null) return assistApply(x, true);
    else if (b.dataset.vaNone != null) x.state = 'refused';
    else if (b.dataset.vaApply != null) return assistApply(x);
    const sel = b.dataset.vaOk != null ? `[data-va-ok="${b.dataset.vaOk}"]` : b.dataset.vaNo != null ? `[data-va-no="${b.dataset.vaNo}"]` : '';
    assistRender();
    if (sel) $(`#viewer-assist .va-edit[data-va-edit="${th.indexOf(x)}"] ${sel}`)?.focus(); // the focus stays where it was
    return;
  }
  const x = th?.[+(b.dataset.vaCopy ?? b.dataset.vaInsert)]; if (!x) return;
  if (b.dataset.vaCopy != null) { try { await navigator.clipboard.writeText(x.a); toast(t('Copied')); } catch { toast(t('Copy did not work in this browser.')); } return; }
  if (await viewerAppend(x.a)) toast(t('Added at the end: save to keep it.'));
});
$('#viewer-assist').addEventListener('submit', e => {
  e.preventDefault();
  const ta = e.target.querySelector('textarea'), q = ta.value.trim(); if (!q || !lib.file) return;
  const edit = e.submitter?.value === 'edit' && assistEditable(lib.file);
  ta.value = ''; (edit ? assistPropose : assistAsk)(lib.file, q);
});
$('#viewer-assist').addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey && e.target.matches('textarea')) { e.preventDefault(); e.target.form.requestSubmit(e.ctrlKey || e.metaKey ? e.target.form.querySelector('[data-va-propose]') || undefined : undefined); } });

renderFtabs();
function viewerForm(value, onOk, folders = false) {
  const form = $('#viewer-form'), input = $('#viewer-input');
  form.hidden = false; input.value = value; folderPicker(input, folders); input.focus(); input.select();
  form.onsubmit = async e => { e.preventDefault(); try { await onOk(input.value.trim()); form.hidden = true; } catch (err) { toast(err.message); } };
}
function pdfPageHtml(id, n, total) {
  return `<figure class="pdf-page"><img src="api/files/${id}/page/${n}" alt="Page ${n}" loading="lazy"><figcaption>Page ${n} of ${total}</figcaption></figure>`;
}
async function newNote(where) {
  const folder = (typeof where === 'string' ? where : lib.folder) === '/' ? '/Notes' : (typeof where === 'string' ? where : lib.folder);
  try { const { file } = await post('api/library/note', { folder, name: '', content: '# ' }); await loadLibrary(); await openFile(file.id); viewerEdit(); }
  catch (e) { toast(e.message); }
}

// ---- mail to handle ----
const MAIL_LABELS = { reply: 'To answer', action: 'To do', fyi: 'To read', low: 'Low priority' };
async function loadMail() {
  const d = await api('api/mail' + ($('#mail-all').checked ? '?all=1' : ''));
  mailListNext(d); // D12: the list and the detail
}
/** An email's actions, in its detail: its group, done or reopen, a task, a reply drafted in the chat. */
function mailWire(el, m) {
  el.querySelector('select').onchange = async e => { try { await post(`api/mail/${m.uid}/label`, { label: e.target.value }); toast('Moved: it will remember.'); loadMail(); } catch (err) { toast(err.message); } };
  el.querySelector('[data-a=done], [data-a=open]').onclick = async e => { try { await post(`api/mail/${m.uid}/${e.currentTarget.dataset.a}`); loadMail(); } catch (err) { toast(err.message); } };
  el.querySelector('[data-a=task]')?.addEventListener('click', () => openCard(null, { space: state.space, title: m.subject, due_date: m.due || '',
    body: `From ${m.sender} <${m.email}>, ${new Date(m.ts * 1000).toLocaleDateString(LOCALE)}${m.summary ? '\n\n' + m.summary : ''}`, links: [{ type: 'email', ref: m.uid, label: m.subject }] }));
  el.querySelector('[data-a=draft]')?.addEventListener('click', async () => {
    location.hash = '#chat'; if (state.space) await switchSpace(0);
    $('#input').value = `Prepare a reply to the email from ${m.sender} "${m.subject}" (uid ${m.uid}) and save it as a draft. `; autosize(); $('#input').focus();
  });
}
$('#mail-all').onchange = () => loadMail().catch(e => toast(e.message));
$('#mail-run').onclick = async () => {
  const b = $('#mail-run'); b.disabled = true; $('#mail-state').textContent = 'Checking…';
  try { const r = await post('api/mail/run'); $('#mail-state').textContent = r.sorted ? `${r.sorted} new email(s) sorted.` : 'No new email.'; loadMail(); }
  catch (e) { $('#mail-state').textContent = e.message; }
  b.disabled = false;
};

// ---- people ----
async function loadPeople() {
  const { contacts } = await api('api/contacts?q=' + encodeURIComponent($('#people-q').value.trim()));
  peopleListNext(contacts); // D12: rows and the card in the inspector
}
$('#people-search').onsubmit = e => { e.preventDefault(); loadPeople(); };
$('#people-q').addEventListener('input', () => { clearTimeout(loadPeople.t); loadPeople.t = setTimeout(() => loadPeople().catch(() => {}), 300); });
$('#people-new').onclick = () => showPerson({ contact: { id: 0, name: '', email: '', phone: '', org: '', notes: '' }, emails: [], documents: [], conversations: [] });
/** auto: opened by the list itself (wide screens), so it gives way to a card opened meanwhile. */
async function openPerson(id, auto = false) { try { const p = await api(`api/contacts/${id}`); if (auto && !$('#person').hidden) return; showPerson(p); } catch (e) { toast(e.message); } }
function showPerson(p) {
  const c = p.contact, box = $('#person'); box.hidden = false;
  personNext(p, box);
  box.querySelector('[data-a=close]').onclick = () => { box.hidden = true; };
  box.querySelector('form').onsubmit = async e => {
    e.preventDefault();
    const body = Object.fromEntries(new FormData(e.target));
    try { const r = await post(c.id ? `api/contacts/${c.id}` : 'api/contacts', body); toast('Saved.'); loadPeople(); openPerson(r.contact.id); } catch (err) { toast(err.message); }
  };
  box.querySelector('[data-a=ask]')?.addEventListener('click', () => { location.hash = '#chat'; $('#input').value = t('About {a}:', { a: c.name }) + ' '; setTimeout(() => { autosize(); $('#input').focus(); }, 50); });
  box.querySelector('[data-a=delete]')?.addEventListener('click', async e => {
    const b = e.currentTarget; if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = 'Confirm delete'; return; }
    try { await post(`api/contacts/${c.id}/delete`); box.hidden = true; loadPeople(); } catch (err) { toast(err.message); }
  });
  personWire(p, box);
}

// ---- people and mail (D12) ----
/* Redesign D12 (docs/design/redesign/maquettes/pages/fichiers/contacts.html): People and Mail as a list and a detail.
   The detail is #person or #mail-detail, a column of --inspector-w beside the list (the whole screen on a phone). From
   1280 px the first contact or email opens by itself. */
const initials = s => (s || '?').trim().split(/[\s.@_-]+/).filter(Boolean).slice(0, 2).map(w => w[0]).join('').toUpperCase() || '?';
const wideList = () => matchMedia('(min-width:1280px)').matches;
const listWhen = ts => { const d = new Date(ts * 1000), now = new Date();
  return d.toDateString() === now.toDateString() ? d.toLocaleTimeString(LOCALE, { hour: '2-digit', minute: '2-digit' }) : d.toLocaleDateString(LOCALE, { day: 'numeric', month: 'short', ...(d.getFullYear() === now.getFullYear() ? {} : { year: 'numeric' }) }); };
/** The socle's empty state: a tile, a title, a sentence, its actions. */
const emptyNext = (ic, title, text, acts = '') => `<div class="empty"><span class="tile">${icon(ic)}</span><h3 class="empty-title">${esc(title)}</h3><p class="empty-text">${esc(text)}</p>${acts ? `<div class="btn-group">${acts}</div>` : ''}</div>`;
const MAILBOX_LINK = () => `<a class="btn" href="#settings/accounts">${icon('mail')}<span>${esc(t('Connect a mailbox'))}</span></a>`;
/** The detail on a phone covers the list: moving the focus in and back keeps the keyboard where the eyes are. */
const detailFocus = (box, row) => { if (matchMedia('(max-width:760px)').matches) (box.hidden ? row : box.querySelector('[data-a=back]'))?.focus({ preventScroll: true }); };

const peopleSt = { closed: false };
function peopleListNext(contacts) {
  const box = $('#people-list'), q = $('#people-q').value.trim(), card = $('#person'), sel = card.hidden ? 0 : +card.dataset.id || 0;
  $('#people-count').textContent = contacts.length ? t(contacts.length === 1 ? '1 person' : '{n} people', { n: contacts.length }) : '';
  const add = `<button class="btn btn-primary" type="button" data-a="new">${icon('user-plus')}<span>${esc(t('New contact'))}</span></button>`;
  if (!contacts.length) {
    box.innerHTML = q ? emptyNext('search', t('No one matches'), t('Try another name, a company or a word from the notes.'), add)
      : emptyNext('users', t('No one yet'), t('People who write to you appear here, with what the assistant knows about them. You can also add someone yourself.'), add + MAILBOX_LINK());
    box.querySelector('[data-a=new]').onclick = () => $('#people-new').click();
    return;
  }
  box.innerHTML = `<div class="people-cols" aria-hidden="true"><span></span><span>${esc(t('Name'))}</span><span>${esc(t('Company'))}</span><span>${esc(t('Last exchange'))}</span></div>`;
  for (const c of contacts) {
    const el = document.createElement('a'); el.href = '#'; el.className = 'lib-row'; el.dataset.id = c.id;
    if (c.id === sel) el.setAttribute('aria-current', 'true');
    el.innerHTML = `<span class="avatar" aria-hidden="true">${esc(initials(c.name))}</span><span class="name"><b>${esc(c.name)}</b><span>${esc(c.email || c.phone || c.org || '')}</span></span>`
      + `<span class="c-org">${esc(c.org || '—')}</span><span class="c-last">${c.last_ts ? esc(listWhen(c.last_ts)) : ''}</span>`;
    el.onclick = e => { e.preventDefault(); peopleSt.closed = false; openPerson(c.id); };
    box.append(el);
  }
  if (card.hidden && !peopleSt.closed && wideList()) openPerson(contacts[0].id, true);
}
/** The card: who, Ask (primary), Edit, the details, what you know, the recent emails, documents and conversations; the form
 *  for Edit and New contact. showPerson() wires close, save, ask and delete. */
function personNext(p, box) {
  const c = p.contact, label = l => esc(t(MAIL_LABELS[l] || l));
  box.dataset.id = c.id || '';
  const kv = [['Email', c.email && `<a href="mailto:${esc(c.email)}">${esc(c.email)}</a>`], ['Phone', c.phone && `<a href="tel:${esc(c.phone.replace(/[^\d+]/g, ''))}">${esc(c.phone)}</a>`], ['Company', c.org && esc(c.org)]].filter(x => x[1]);
  const sec = (cls, title, body, n = 0) => `<section class="insp-sec person-card ${cls}"><div class="insp-sec-head"><h3>${esc(t(title))}</h3>${n ? `<span class="count">${n}</span>` : ''}</div>${body}</section>`;
  const card = !c.id ? '' : `<section class="insp-sec person-card">
      <div class="person-id"><span class="avatar" aria-hidden="true">${esc(initials(c.name))}</span><div class="txt"><h3>${esc(c.name)}</h3>${c.org ? `<p>${esc(c.org)}</p>` : ''}</div></div>
      <div class="person-acts"><button class="btn btn-primary" type="button" data-a="ask">${icon('message-square')}<span>${esc(t('Ask'))}</span></button>
        <button class="btn" type="button" data-a="edit">${icon('square-pen')}<span>${esc(t('Edit'))}</span></button>
        ${c.email ? `<button class="btn btn-icon" type="button" data-a="write" aria-label="${esc(t('Write an email'))}" title="${esc(t('Write an email'))}">${icon('mail')}</button>` : ''}</div></section>
    ${kv.length ? `<section class="insp-sec person-card person-kv">${kv.map(([k, v]) => `<div class="kv"><span class="k">${esc(t(k))}</span><span class="v">${v}</span></div>`).join('')}</section>` : ''}
    ${sec('', 'What you know', c.notes ? `<p class="person-know">${esc(c.notes)}</p>` : `<p class="person-know none">${esc(t('Nothing yet: what you write under Edit, and what the assistant learns from emails, shows here.'))}</p>`)}
    ${p.emails.length ? sec('person-mails', 'Recent emails', p.emails.map(m => `<a class="row-link" href="#mail">${icon('mail')}<span class="txt"><b>${esc(m.subject || '—')}</b><small>${esc(listWhen(m.ts))}</small></span>`
      + `<span class="${m.status !== 'done' && m.label === 'reply' ? 'badge-warning' : 'badge-neutral'}">${m.status === 'done' ? esc(t('Handled')) : label(m.label)}</span></a>`).join(''), p.emails.length) : ''}
    ${p.documents.length ? sec('person-docs', 'In your documents', p.documents.map(d => `<a class="cite row-link" href="#" data-file="${+d.id}"${d.page ? ` data-page="${+d.page}"` : ''}>${icon('file-text')}<span class="txt"><b>${esc(d.name)}</b><small>${d.page ? esc(t('page {n}', { n: d.page })) : esc(d.folder || '')}</small></span></a>`).join('')) : ''}
    ${p.conversations.length ? sec('person-talks', 'In your conversations', p.conversations.map(x => `<div class="row-link">${icon('message-square')}<span class="txt"><b>${esc(x.text)}</b><small>${esc(listWhen(x.ts))}${x.label ? ' · ' + esc(x.label) : ''}</small></span></div>`).join('')) : ''}`;
  const field = (name, title, attrs = '') => `<label class="field">${esc(t(title))}<input name="${name}" value="${esc(c[name])}"${attrs}></label>`;
  box.innerHTML = `<div class="insp-head">
      <button class="btn btn-quiet btn-icon" type="button" data-a="back" aria-label="${esc(t('Back to the contacts'))}">${icon('arrow-left')}</button>
      <h2>${esc(t(c.id ? 'Contact' : 'New contact'))}</h2>
      <button class="btn btn-quiet btn-icon small" type="button" data-a="close" aria-label="${esc(t('Close'))}">${icon('x')}</button></div>
    <div class="insp-body">${card}
      <section class="insp-sec person-edit"${c.id ? ' hidden' : ''}><form class="fields person-form">
        ${field('name', 'Name', ' required autocomplete="off"')}${field('email', 'Email', ' type="email"')}${field('phone', 'Phone', ' type="tel"')}${field('org', 'Company')}
        <label class="field">${esc(t('What you know'))}<textarea name="notes" rows="5">${esc(c.notes)}</textarea></label>
        <p class="hint">${esc(t('The assistant uses it when you talk about this person. You can read it again and correct it.'))}</p>
        <div class="person-foot">${c.id ? `<button class="btn btn-quiet danger" data-a="delete" type="button">${esc(t('Delete'))}</button>` : ''}<span class="spacer"></span>
          <button class="btn btn-quiet" data-a="cancel" type="button">${esc(t('Cancel'))}</button><button class="btn btn-primary" type="submit">${esc(t('Save'))}</button></div>
      </form></section></div>`;
}
function personWire(p, box) {
  const c = p.contact, rows = () => document.querySelectorAll('#people-list .lib-row');
  const row = () => [...rows()].find(r => r.dataset.id === String(c.id));
  rows().forEach(r => { if (r.dataset.id === String(c.id)) r.setAttribute('aria-current', 'true'); else r.removeAttribute('aria-current'); });
  const shut = () => { box.hidden = true; peopleSt.closed = true; rows().forEach(r => r.removeAttribute('aria-current')); detailFocus(box, row()); };
  box.querySelector('[data-a=close]').addEventListener('click', shut);
  box.querySelector('[data-a=back]').onclick = shut;
  box.querySelector('[data-a=delete]')?.addEventListener('click', () => { peopleSt.closed = true; }); // once deleted, no other card opens by itself
  const edit = on => { box.querySelectorAll('.person-card').forEach(s => { s.hidden = on; }); box.querySelector('.person-edit').hidden = !on; if (on) box.querySelector('input[name=name]').focus(); };
  box.querySelector('[data-a=edit]')?.addEventListener('click', () => edit(true));
  box.querySelector('[data-a=cancel]').onclick = () => c.id ? edit(false) : shut();
  box.querySelector('[data-a=write]')?.addEventListener('click', () => { location.hash = '#chat'; $('#input').value = t('Write an email to {a} ({e}):', { a: c.name, e: c.email }) + ' '; setTimeout(() => { autosize(); $('#input').focus(); }, 50); });
  if (!c.id) box.querySelector('input[name=name]').focus({ preventScroll: true }); else detailFocus(box, row());
}

const mailSt = { sel: 0, emails: [], closed: false };
function mailListNext(d) {
  const box = $('#mail-list');
  mailSt.emails = d.mailbox && d.enabled ? d.emails : [];
  const open = mailSt.emails.filter(m => m.status !== 'done').length;
  $('#mail-count').textContent = open ? t('{n} to handle', { n: open }) : '';
  const run = `<button class="btn btn-primary" type="button" data-a="run">${icon('refresh-cw')}<span>${esc(t('Check now'))}</span></button>`;
  if (!d.mailbox) box.innerHTML = emptyNext('mail', t('No mailbox connected'), t('Connect your mailbox and the assistant sorts your new emails: to answer, to do, to read.'), MAILBOX_LINK());
  else if (!d.enabled) box.innerHTML = emptyNext('inbox', t('Email sorting is off'), t('Turn on « Sort new emails » in your mailbox settings.'), `<a class="btn" href="#settings/accounts">${icon('settings')}<span>${esc(t('Open the mailbox settings'))}</span></a>`);
  else if (!d.emails.length) box.innerHTML = emptyNext('inbox', t(d.last_run ? 'Nothing waiting' : 'Not checked yet'), t(d.last_run ? 'Every new email is handled.' : 'Check now, then it runs every 15 minutes.'), run);
  box.querySelector('.empty [data-a=run]')?.addEventListener('click', () => $('#mail-run').click());
  if (!mailSt.emails.length) { mailShow(0); return; }
  if (!mailSt.emails.some(m => m.uid === mailSt.sel)) mailSt.sel = 0;
  box.innerHTML = '';
  const order = [];
  for (const [k, title] of Object.entries(MAIL_LABELS)) {
    const list = mailSt.emails.filter(m => m.label === k);
    if (!list.length) continue;
    const sec = document.createElement('section'); sec.className = 'mail-group';
    sec.innerHTML = `<h3>${esc(t(title))} <span class="count">${list.length}</span></h3>`;
    for (const m of list) {
      order.push(m);
      const el = document.createElement('button'); el.type = 'button'; el.className = 'mail-row' + (m.status === 'done' ? ' done' : ''); el.dataset.uid = m.uid;
      el.innerHTML = `<span class="avatar" aria-hidden="true">${esc(initials(m.sender || m.email))}</span><span class="mail-text-col"><span class="mail-who"><b>${esc(m.sender || m.email)}</b><time>${esc(listWhen(m.ts))}</time></span>`
        + `<span class="mail-subj">${esc(m.subject || '—')}</span><span class="mail-sum">${esc(m.summary || m.snippet.slice(0, 160))}</span>`
        + (m.due || m.status === 'done' ? `<span class="mail-tags">${m.due ? `<span class="badge-danger">${esc(t('Due {d}', { d: m.due }))}</span>` : ''}${m.status === 'done' ? `<span class="badge-neutral">${esc(t('Handled'))}</span>` : ''}</span>` : '') + '</span>';
      el.onclick = () => { mailSt.closed = false; mailShow(m.uid); };
      sec.append(el);
    }
    box.append(sec);
  }
  mailShow(mailSt.sel || (wideList() && !mailSt.closed ? order[0].uid : 0), false);
}
/** The detail of an email: subject, sender, what it says, its group and its actions (mailWire, as in the old rows). */
function mailShow(uid, focus = true) {
  const det = $('#mail-detail'), m = mailSt.emails.find(x => x.uid === uid), row = () => document.querySelector(`#mail-list .mail-row[data-uid="${uid}"]`);
  mailSt.sel = m ? uid : 0;
  document.querySelectorAll('#mail-list .mail-row').forEach(r => { if (+r.dataset.uid === mailSt.sel) r.setAttribute('aria-current', 'true'); else r.removeAttribute('aria-current'); });
  if (!m) { det.hidden = true; det.innerHTML = ''; return; }
  const done = m.status === 'done', by = { you: 'You put it in this group', similar: 'Like emails you sorted before', list: 'A mailing list' }[m.by] || 'Sorted by the model';
  det.hidden = false;
  det.innerHTML = `<div class="insp-head">
      <button class="btn btn-quiet btn-icon" type="button" data-a="back" aria-label="${esc(t('Back to the emails'))}">${icon('arrow-left')}</button>
      <h2>${esc(t('Email'))}</h2>
      <button class="btn btn-quiet btn-icon small" type="button" data-a="close" aria-label="${esc(t('Close'))}">${icon('x')}</button></div>
    <div class="insp-body">
      <section class="insp-sec"><h3 class="mail-subject">${esc(m.subject || '—')}</h3>
        <div class="mail-from"><span class="avatar" aria-hidden="true">${esc(initials(m.sender || m.email))}</span><span class="txt"><b>${esc(m.sender || m.email)}</b><small>${esc(m.email)} · ${esc(listWhen(m.ts))}</small></span></div>
        ${m.due || done ? `<div class="mail-tags">${m.due ? `<span class="badge-danger">${esc(t('Due {d}', { d: m.due }))}</span>` : ''}${done ? `<span class="badge-neutral">${esc(t('Handled'))}</span>` : ''}</div>` : ''}</section>
      <section class="insp-sec">${m.summary ? `<p class="mail-text">${esc(m.summary)}</p>` : ''}${m.snippet ? `<p class="mail-text${m.summary ? ' quote' : ''}">${esc(m.snippet)}</p>` : ''}
        <p class="hint">${icon('sparkles', 'i-sm')}${esc(t(by))}</p></section>
      <section class="insp-sec"><label class="field">${esc(t('Group'))}<select aria-label="${esc(t('Group'))}">${Object.entries(MAIL_LABELS).map(([v, l]) => `<option value="${v}"${v === m.label ? ' selected' : ''}>${esc(t(l))}</option>`).join('')}</select></label>
        <div class="mail-acts-next">${m.label === 'reply' && !done ? `<button class="btn btn-primary" data-a="draft" type="button">${icon('reply')}<span>${esc(t('Prepare a reply'))}</span></button>` : ''}
          <button class="btn ${!done && m.label !== 'reply' ? 'btn-primary' : ''}" data-a="${done ? 'open' : 'done'}" type="button">${icon(done ? 'undo-2' : 'check')}<span>${esc(t(done ? 'Reopen' : 'Done'))}</span></button>
          ${!done && m.label !== 'low' ? `<button class="btn" data-a="task" type="button" title="${esc(t('Make it a task on the board'))}">${icon('square-check-big')}<span>${esc(t('Make it a task'))}</span></button>` : ''}</div></section>
    </div>`;
  mailWire(det, m);
  const shut = () => { mailSt.sel = 0; mailSt.closed = true; det.hidden = true; document.querySelectorAll('#mail-list .mail-row[aria-current]').forEach(r => r.removeAttribute('aria-current')); detailFocus(det, row()); };
  det.querySelector('[data-a=close]').onclick = shut; det.querySelector('[data-a=back]').onclick = shut;
  if (focus) detailFocus(det, row());
}
/** The two views' heads become the socle's top bar (title, count, the main action); the help line heads the list. */
function peopleNext() {
  const v = $('#view-people'), head = v.querySelector('.page-head'), intro = head.querySelector('p'), add = $('#people-new');
  head.querySelector('h2').insertAdjacentHTML('afterend', '<span id="people-count" class="topbar-sub"></span>');
  add.classList.replace('small', 'btn-primary'); add.setAttribute('aria-label', t('New contact'));
  add.innerHTML = `${icon('user-plus')}<span>${esc(add.textContent.trim())}</span>`;
  const tools = document.createElement('div'); tools.className = 'people-tools';
  $('#people-search').insertAdjacentHTML('afterbegin', icon('search'));
  tools.append($('#people-search'), intro);
  const main = document.createElement('div'); main.className = 'people-main';
  $('#people-list').before(main); main.append(tools, $('#people-list'));
  $('#person').setAttribute('aria-label', t('Contact'));
  $('#person').classList.remove('card');
}
function mailNext() {
  const v = $('#view-mail'), head = v.querySelector('.page-head'), run = $('#mail-run'), tools = run.parentElement;
  head.querySelector('h2').insertAdjacentHTML('afterend', '<span id="mail-count" class="topbar-sub"></span>');
  run.classList.remove('small'); run.setAttribute('aria-label', t('Check now'));
  run.innerHTML = `${icon('refresh-cw')}<span>${esc(run.textContent.trim())}</span>`;
  head.append(run);
  $('#mail-all').setAttribute('role', 'switch'); $('#mail-all-label').classList.add('switch');
  const lhead = document.createElement('div'); lhead.className = 'mail-listhead';
  lhead.append($('#mail-help'), $('#mail-all-label'), $('#mail-state')); tools.hidden = true;
  const split = document.createElement('div'); split.className = 'mail-split';
  const main = document.createElement('div'); main.className = 'mail-col';
  $('#mail-list').before(split); main.append(lhead, $('#mail-list'));
  const det = document.createElement('aside'); det.id = 'mail-detail'; det.className = 'mail-detail'; det.hidden = true; det.setAttribute('aria-label', t('Email'));
  split.append(main, det);
}

// ---- activity ----
async function loadHeartbeats(data) {
  const d = data || await api('api/heartbeats');
  const name = state.status?.name || 'the assistant';
  $('#hb-info').textContent = !d.minutes ? `Off. Set "Periodic check (minutes)" in Settings → Notifications, and write what to check in Memory → HEARTBEAT.md.`
    : !d.checklist ? `Every ${d.minutes} min, but the checklist (Memory → HEARTBEAT.md) is empty, so nothing is checked.`
    : `Every ${d.minutes} min, ${name} reads its checklist (Memory → HEARTBEAT.md) and only messages you when something needs attention. Next check ${d.next ? fmtTime(d.next) : 'soon'}.`;
  const label = { quiet: 'nothing to report', sent: 'messaged you', skipped: 'skipped', error: 'failed' };
  $('#heartbeats').innerHTML = d.checks.length ? d.checks.map(c => `<div class="hb ${c.outcome}">
      <span class="pill ${c.outcome === 'sent' ? 'done' : c.outcome === 'error' ? 'failed' : 'queued'}">${label[c.outcome] || c.outcome}</span>
      <span class="muted small">${fmtTime(c.ts)}${c.cost != null ? ' · ' + (money(+c.cost) || '$0') : ''}</span>
      <p>${esc(c.note)}</p>${c.tools.length ? `<span class="muted small">Looked at: ${esc([...new Set(c.tools)].map(t => TOOL_LABEL(t).toLowerCase()).join(', '))}</span>` : ''}</div>`).join('')
    : '<p class="muted small">No checks yet.</p>';
}
$('#hb-run').onclick = async () => {
  const b = $('#hb-run'); b.disabled = true; b.textContent = 'Checking…';
  try { const d = await post('api/heartbeat/run'); loadHeartbeats(d); toast(d.message ? 'Something needs your attention: see the chat.' : 'Nothing needs your attention.'); if (d.message) poll(); }
  catch (e) { toast(e.message); }
  b.disabled = false; b.textContent = 'Check now';
};

/* 1.135.0 (J3-8): the watchers, agents without a model: a webhook, a page, a certificate, a date. You make them here;
   what they receive is shown as it came, and wakes the routine you chose. */
const WATCH_ICONS = { webhook: 'link', page: 'globe', cert: 'lock', date: 'calendar' };
const WATCH_KINDS = { webhook: 'A webhook (GitHub, GitLab, a backup, any service)', page: 'A page that must answer', cert: 'A certificate that expires', date: 'A date' };
function watchersSection() {
  const s = document.createElement('section'); s.className = 'au-watchers';
  s.innerHTML = `<div class="card au-hb"><span class="au-tile">${icon('eye')}</span><div class="au-hb-body"><b>${esc(t('Watchers'))}</b>
      <p class="muted small">${esc(t('They watch without a model, so they cost nothing while nothing comes. When something comes, you get a notice and the routine you chose runs. What comes from outside is data: it never gives an order.'))}</p></div></div>
    <details class="card wt-new" id="wt-new"><summary>${icon('plus')}<span>${esc(t('New watcher'))}</span></summary>
      <form id="wt-form" class="wt-form">
        <label>${esc(t('Name'))} <input name="name" required maxlength="80" placeholder="${esc(t('e.g. Pipeline of the site'))}"></label>
        <label>${esc(t('What it watches'))} <select name="kind">${Object.entries(WATCH_KINDS).map(([k, v]) => `<option value="${k}">${esc(t(v))}</option>`).join('')}</select></label>
        <label data-wt="page cert">${esc(t('Address'))} <input name="url" placeholder="https://"></label>
        <label data-wt="page cert">${esc(t('Every (minutes)'))} <input name="every" type="number" min="5" max="1440" value="15"></label>
        <label data-wt="cert">${esc(t('Warn when fewer days are left than'))} <input name="days" type="number" min="1" max="90" value="14"></label>
        <label data-wt="date">${esc(t('Date'))} <input name="at" type="datetime-local"></label>
        <label data-wt="webhook" class="wt-wide">${esc(t('Filter (one rule a line, optional)'))} <textarea name="filter" rows="2" placeholder="workflow_run.conclusion = failure&#10;repository.full_name ~ talixio"></textarea></label>
        <label>${esc(t('Wakes the routine'))} <select name="task"><option value="0">${esc(t('none'))}</option></select></label>
        <label class="wt-check"><input name="notify" type="checkbox" checked> ${esc(t('Send me a notice'))}</label>
        <div class="row"><button class="btn btn-primary small" type="submit">${esc(t('Create'))}</button></div>
      </form></details>
    <div id="wt-secret" class="card wt-secret" hidden></div>
    <div id="watchers" class="wt-list"></div>
    <h3 class="au-h">${esc(t('Latest events'))}</h3><div id="wt-events" class="wt-events"></div>`;
  const f = s.querySelector('#wt-form');
  const kind = () => { const k = f.kind.value; f.querySelectorAll('[data-wt]').forEach(l => { l.hidden = !l.dataset.wt.split(' ').includes(k); }); };
  f.kind.onchange = kind; kind();
  f.onsubmit = async e => {
    e.preventDefault();
    const b = { name: f.name.value, kind: f.kind.value, url: f.url.value, every: +f.every.value, days: +f.days.value, filter: f.filter.value, task: +f.task.value, notify: f.notify.checked };
    if (b.kind === 'date') b.at = f.at.value ? Math.floor(new Date(f.at.value).getTime() / 1000) : 0;
    try { const w = await post('api/watchers', b); f.reset(); kind(); $('#wt-new').open = false; toast(t('Watcher created.')); await loadWatchers(); if (w.secret) showWatchSecret(w); }
    catch (err) { toast(err.message); }
  };
  return s;
}
let watchBase = '';
function showWatchSecret(w) {
  const box = $('#wt-secret'); box.hidden = false;
  const url = watchBase + w.path;
  box.innerHTML = `<b>${esc(t('Give this to the service that sends the webhook'))}</b>
    <p class="muted small">${esc(t('The secret is shown this once. GitHub: Payload URL and Secret (content type JSON). GitLab: URL and Secret token. Anything else: the header « Authorization: Bearer <secret> ».'))}</p>
    <div class="wt-kv"><span>${esc(t('Address'))}</span><code class="no-i18n">${esc(url)}</code><button class="btn small" type="button" data-copy="${esc(url)}">${icon('copy')}<span>${esc(t('Copy'))}</span></button></div>
    <div class="wt-kv"><span>${esc(t('Secret'))}</span><code class="no-i18n">${esc(w.secret)}</code><button class="btn small" type="button" data-copy="${esc(w.secret)}">${icon('copy')}<span>${esc(t('Copy'))}</span></button></div>
    <div class="row"><button class="btn small btn-quiet" type="button" data-a="hide">${esc(t('Done'))}</button></div>`;
  box.querySelectorAll('[data-copy]').forEach(b => b.onclick = () => copyText(b.dataset.copy));
  box.querySelector('[data-a=hide]').onclick = () => { box.hidden = true; box.innerHTML = ''; };
  box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}
function watchState(w) {
  if (!w.enabled) return t('Paused');
  if (w.kind === 'page') return w.state === 'down' ? t('Does not answer') : w.state === 'up' ? t('Answers') : t('Not looked at yet');
  if (w.kind === 'cert') return w.state === '' ? t('Not looked at yet') : t('{n} day(s) left', { n: w.state });
  if (w.kind === 'date') return w.state === 'done' ? t('Passed') : fmtTime(w.at);
  return w.fired ? t('{n} event(s)', { n: w.fired }) : t('Waiting for its first event');
}
async function loadWatchers() {
  const [d, { tasks }] = await Promise.all([api('api/watchers'), api('api/tasks')]);
  watchBase = d.base || '';
  const sel = $('#wt-form').task, keep = sel.value;
  sel.innerHTML = `<option value="0">${esc(t('none'))}</option>` + tasks.map(x => `<option value="${x.id}" class="no-i18n">${esc(x.title)}</option>`).join('');
  sel.value = keep;
  const routine = id => tasks.find(x => +x.id === +id)?.title || '#' + id;
  const box = $('#watchers');
  box.innerHTML = d.watchers.length ? '' : auEmpty('eye', 'No watcher yet', 'Watch a pipeline, a backup, a page or a certificate without spending a token: create one above.');
  for (const w of d.watchers) {
    const el = document.createElement('div'); el.className = 'task wt-row' + (w.enabled ? '' : ' paused'); el.dataset.id = w.id;
    el.innerHTML = `<span class="au-ic">${icon(WATCH_ICONS[w.kind] || 'eye')}</span><div><h3 class="no-i18n">${esc(w.name)}</h3><div class="when">
        <span class="chip">${esc(t(WATCH_KINDS[w.kind] || w.kind))}</span>${w.url ? `<span class="no-i18n muted">${esc(w.url)}</span>` : ''}
        <span>${esc(watchState(w))}</span>${w.new ? `<span class="pill">${esc(t('{n} new', { n: w.new }))}</span>` : ''}
        ${w.task ? `<span class="chip">${icon('repeat')}<span class="no-i18n">${esc(routine(w.task))}</span></span>` : ''}${w.refused ? `<span class="muted small">${esc(t('{n} refused (bad signature)', { n: w.refused }))}</span>` : ''}</div>
        ${w.path ? `<code class="no-i18n small wt-url">${esc(watchBase + w.path)}</code>` : ''}</div>
      <div class="actions">${w.new ? `<button class="btn small" data-a="seen">${esc(t('Mark read'))}</button>` : ''}${w.kind === 'webhook' ? `<button class="btn small" data-a="secret">${esc(t('New secret'))}</button>` : ''}
        <button class="btn small" data-a="toggle">${esc(t(w.enabled ? 'Pause' : 'Resume'))}</button><button class="btn small btn-quiet" data-a="delete">${esc(t('Delete'))}</button></div>`;
    el.querySelectorAll('button[data-a]').forEach(b => b.onclick = async () => {
      const a = b.dataset.a;
      try {
        if (a === 'delete') { if (!confirm(t('Delete the watcher « {name} » and its events?', { name: w.name }))) return; await post(`api/watchers/${w.id}/delete`); }
        else if (a === 'secret') { if (!confirm(t('Make a new secret? The old one stops working at once.'))) return; showWatchSecret(await post(`api/watchers/${w.id}/secret`)); }
        else if (a === 'seen') await post(`api/watchers/${w.id}/seen`);
        else await post(`api/watchers/${w.id}`, { enabled: !w.enabled });
        loadWatchers();
      } catch (e) { toast(e.message); }
    });
    box.append(el);
  }
  $('#wt-events').innerHTML = d.events.length ? d.events.map(e => `<div class="wt-ev${e.seen ? '' : ' new'}"><span class="muted small">${fmtTime(e.at)}</span> <b class="no-i18n">${esc(e.name)}</b> <span class="no-i18n">${esc(e.summary)}</span></div>`).join('')
    : `<p class="muted small">${esc(t('No event yet.'))}</p>`;
}

/** Bars with a value axis (round steps), a few dates underneath and a tooltip per day. */
function tokenChart(days, byDay, costDay) {
  const max = Math.max(0, ...days.map(d => byDay[d] || 0));
  const step = niceStep(max / 4); const top = Math.max(step, Math.ceil(max / step) * step);
  const ticks = []; for (let v = 0; v <= top + 1e-9; v += step) ticks.push(v);
  const short = d => new Date(d + 'T12:00').toLocaleDateString(LOCALE, { day: 'numeric', month: 'short' });
  // the axis in millions from 1 M up: "10 M", not "10 000 k"
  const axis = v => top >= 1e6 && v > 0 ? new Intl.NumberFormat(LOCALE.length ? LOCALE : 'en-US', { maximumFractionDigits: 1 }).format(v / 1e6) + (LANG === 'en' ? 'M' : ' M') : ktok(v);
  return `<div class="chart" role="img" aria-label="Tokens per day over the last 30 days, up to ${nf.format(max)} a day">
    <div class="y-axis">${ticks.map(v => `<span style="bottom:${(v / top * 100).toFixed(2)}%">${axis(v)}</span>`).join('')}</div>
    <div class="plot">${ticks.map(v => `<i class="grid" style="bottom:${(v / top * 100).toFixed(2)}%"></i>`).join('')}
      <div class="cols">${days.map((d, i) => `<div class="col" data-tip="<b>${short(d)}</b><br>${nf.format(byDay[d] || 0)} tokens${costDay[d] != null ? '<br>' + (money(costDay[d]) || '$0') : ''}">
        <div class="bar${i === days.length - 1 ? ' now' : ''}${byDay[d] ? '' : ' zero'}" style="height:${((byDay[d] || 0) / top * 100).toFixed(2)}%"></div></div>`).join('')}</div>
      <div class="tip" hidden></div></div>
    <div class="x-axis">${xAxis(days, short)}</div>
  </div>`;
}
/** C2: the dates under the bars, one a week and Today last, each in its own run of days (up to halfway to the next date, Today
 *  five days at least) so that a long one is cut short with an ellipsis instead of running into its neighbour or out of the
 *  chart; the whole date is its tooltip. The first sits at the start of its run, Today at the end, the others in the middle. */
function xAxis(days, short) {
  const n = days.length, at = days.map((d, i) => i).filter(i => (n - 1 - i) % 7 === 0);
  const from = at.map((i, k) => k ? Math.floor((at[k - 1] + i) / 2) + 1 : 0);
  if (at.length > 1 && at[at.length - 1] === n - 1) from[at.length - 1] = Math.max(from[at.length - 2] + 1, Math.min(from[at.length - 1], n - 5));
  return at.map((i, k) => {
    const label = i === n - 1 ? 'Today' : short(days[i]), cls = i === n - 1 ? 'end' : k === 0 ? 'start' : '';
    return `<span${cls ? ` class="${cls}"` : ''} style="flex:${(k < at.length - 1 ? from[k + 1] : n) - from[k]}" title="${esc(label)}">${esc(label)}</span>`;
  }).join('');
}
function niceStep(raw) {
  if (raw <= 0) return 1000;
  const p = 10 ** Math.floor(Math.log10(raw)), f = raw / p;
  return (f <= 1 ? 1 : f <= 2 ? 2 : f <= 2.5 ? 2.5 : f <= 5 ? 5 : 10) * p;
}
function chartHover(chart) {
  if (!chart) return;
  const tip = chart.querySelector('.tip'), plot = chart.querySelector('.plot');
  const show = col => {
    chart.querySelectorAll('.col.on').forEach(c => c.classList.remove('on'));
    if (!col) { tip.hidden = true; return; }
    col.classList.add('on'); tip.innerHTML = col.dataset.tip; tip.hidden = false;
    const pr = plot.getBoundingClientRect(), cr = col.getBoundingClientRect();
    // beside the hovered day, at the top of the plot, so it never hides the bar it describes
    const right = cr.right - pr.left + 6, left = cr.left - pr.left - 6 - tip.offsetWidth;
    tip.style.left = (right + tip.offsetWidth <= pr.width || left < 0 ? Math.min(right, pr.width - tip.offsetWidth) : left) + 'px';
  };
  plot.addEventListener('pointermove', e => show(e.target.closest('.col')));
  plot.addEventListener('pointerleave', () => show(null));
}

async function loadActivity() {
  loadHeartbeats().catch(() => {});
  const { usage, tools, budget, by_tier, by_source, memory, backup, calibration, billing, quotas, indicators, incidents = [] } = await api('api/activity');
  const meter = (label, spent, limit) => {
    const pct = limit > 0 ? Math.min(100, spent / limit * 100) : 0;
    const cls = !limit ? '' : pct >= 100 ? 'blocked' : pct >= 80 ? 'low' : '';
    return `<div class="meter"><div class="row"><span class="muted small">${label}</span><span class="muted small">${limit > 0 ? esc(t('limit {a}', { a: usdf(limit) })) : 'no limit set'}</span></div>
      <b class="no-i18n">${esc(usdf(spent))}</b><div class="track ${cls}"><i style="width:${pct.toFixed(1)}%"></i></div></div>`;
  };
  $('#budget').innerHTML = meter('Spent today', budget.today, budget.daily_limit) + meter('Spent this month', budget.month, budget.monthly_limit);
  $('#calib-text').textContent = calibration.text;
  if (!$('#bill-month').value) $('#bill-month').value = calibration.last_month;
  renderBilling(billing);
  if (quotas) renderQuotas(quotas);
  if (indicators) renderIndicators(indicators);
  $('#bills tbody').innerHTML = calibration.reports.length ? calibration.reports.map(r => `<tr><td>${esc(r.from)} → ${esc(r.to)}</td><td>${r.amount.toFixed(2)} ${esc(r.currency)}</td><td>$${r.estimate.toFixed(2)}</td><td>${r.estimate >= 0.01 ? '×' + (r.usd / r.estimate).toFixed(2) : '–'}</td></tr>`).join('')
    : '<tr><td colspan="4" class="muted">No bill recorded yet.</td></tr>';
  const rows = list => list.length ? list.map(r => `<tr><td>${esc(r.name || '-')}</td><td>${nf.format(r.calls)}</td><td>${ktok(+r.input + +r.output)}</td><td>${r.cost == null ? '?' : money(+r.cost) || '$0'}</td></tr>`).join('')
    : '<tr><td colspan="4" class="muted">Nothing yet.</td></tr>';
  $('#by-tier tbody').innerHTML = rows(by_tier);
  $('#by-source tbody').innerHTML = rows(by_source);
  const bk = backup || {};
  $('#memstats').textContent = (bk.last ? `Last backup ${fmtTime(bk.last)} (${bk.file}, keeping ${bk.keep}). ` : 'No backup yet (the worker makes one every night). ') + `Skills: ${memory.skills}. Memory index: ${nf.format(memory.messages)} messages, ${nf.format(memory.summaries)} summaries, ${nf.format(memory.docs)} searchable items, ${memory.embeddings_model ? `${nf.format(memory.embedded)} indexed by meaning with ${memory.embeddings_model}${memory.embedded < memory.docs ? ' (indexing in progress)' : ''}` : 'search by meaning off (keyword search only)'}.`;
  const sum = k => usage.reduce((a, d) => a + (+d[k] || 0), 0);
  const cost = usage.reduce((a, d) => a + (d.cost == null ? 0 : +d.cost), 0);
  const days = [];
  for (let i = 29; i >= 0; i--) { const d = new Date(Date.now() - i * 864e5); days.push(d.toLocaleDateString('sv-SE')); }
  const byDay = Object.fromEntries(usage.map(d => [d.day, +d.input + +d.output]));
  const costDay = Object.fromEntries(usage.map(d => [d.day, d.cost == null ? null : +d.cost]));
  $('#usage').innerHTML = `
    <div class="stat"><b>${nf.format(sum('calls'))}</b><span>model calls</span></div>
    <div class="stat"><b>${nf.format(sum('input'))}</b><span>input tokens</span></div>
    <div class="stat"><b>${nf.format(sum('output'))}</b><span>output tokens</span></div>
    <div class="stat"><b class="no-i18n">${cost ? esc(usdf(cost)) : '–'}</b><span>${state.status?.provider === 'claude-code' ? 'API-equivalent cost (covered by your plan)' : 'reported cost'}</span></div>
    <div class="bars"><div class="bars-title">Tokens per day <span class="muted small">· last 30 days</span></div>${tokenChart(days, byDay, costDay)}</div>`;
  chartHover($('#usage .chart'));
  $('#incidents tbody').innerHTML = incidents.length ? incidents.map(i => `<tr><td>${fmtTime(i.ts)}</td><td class="no-i18n">${esc(i.model)} <span class="muted small">${esc(t(i.tier))}</span></td>
    <td>${esc(t(i.kind))}</td><td class="no-i18n"><code>${esc(i.detail.slice(0, 300))}</code></td><td class="no-i18n">${esc(t(i.outcome, { model: i.by_model }))}</td></tr>`).join('')
    : `<tr><td colspan="5" class="muted">${esc(t('No problem recorded.'))}</td></tr>`;
  $('#tools tbody').innerHTML = tools.length ? tools.map(t => `<tr><td>${fmtTime(t.ts)}</td><td>${esc(t.tool)}</td><td><code>${esc(t.args.slice(0, 200))}</code></td><td>${esc(t.result.slice(0, 220))}</td></tr>`).join('')
    : '<tr><td colspan="4" class="muted">No tool calls yet.</td></tr>';
  asstLoaded('activity', { month: usdf(budget.month), calls: sum('calls'), incidents: incidents.length, tools: tools.length });
}

// ---- shell ----
// Apps: small apps the assistant builds from the kit (appkit.js). Each runs in a sandboxed frame with an opaque origin and
// no network; it asks this page for data through postMessage, and this page answers only the frame it opened.
let appFrame = null;
/** D13 (docs/design/redesign/maquettes/pages/fichiers/apps.html): an app's emoji becomes a Lucide tile
 * (README: « Les icônes d'app sont des tuiles Lucide »), and what it reads gets its icon in the approval card. */
const APP_ICONS = [[/📈|📉|📊|💹/u, 'chart-column'], [/✅|☑|✔|📋/u, 'list-checks'], [/📅|🗓|📆/u, 'calendar-days'], [/⏱|⏰|🕐|⌛|⏳/u, 'clock'],
  [/🧾|💶|💰|💵|📑/u, 'file-spreadsheet'], [/📄|📝|📃/u, 'file-text'], [/🌐|🌍/u, 'globe'], [/👥|👤/u, 'users'], [/✉|📧/u, 'mail']];
const SRC_ICONS = { web: 'globe', file: 'file-text', script: 'file-text', folder: 'folder', search: 'search', mcp: 'plug', calendar: 'calendar-days', contacts: 'users', tasks: 'list-checks', other: 'database' };
const appIconName = e => (APP_ICONS.find(([re]) => re.test(e || '')) || [0, 'layout-grid'])[1];

const appTile = (a, dim = false) => `<span class="app-tile${dim ? ' dim' : ''}">${icon(appIconName(a.icon))}</span>`;
const appSpace = id => { const sp = spaceOf(id); return `<i class="space-dot" style="background:${esc(id ? sp.color || 'var(--muted-foreground)' : 'var(--brand)')}"></i>${esc(id ? sp.name : t('General'))}`; };
/** What a card says an app reads (README: « Une app dit ce qu'elle lit »): a host, a folder or a connector, never a full address. */
function appReads(a) {
  const what = r => ({ file: t('a file'), script: t('a script'), calendar: t('your calendar'), contacts: t('your contacts'), tasks: t('tasks'),
    folder: t('folder {a}', { a: r.what }), search: t('folder {a}', { a: r.what }), mcp: t('connector {a}', { a: r.what }) }[r.type] || r.what || r.type);
  const list = [...new Set((a.reads || []).map(what).filter(Boolean))];
  return list.length ? `<span class="app-reads">${icon('eye')}<span class="txt no-i18n">${esc(t(a.status === 'pending' ? 'Will read: {list}' : 'Reads: {list}', { list: list.join(', ') }))}</span></span>` : '';
}
function appsNextList(apps, ex) {
  const card = a => { const pending = a.status === 'pending';
    return `<a class="app-card card interactive" href="#apps/${a.id}"><div class="card-head">${appTile(a, pending)}<h3 class="card-title">${esc(a.name)}</h3></div>
      <div class="card-body"><p class="card-desc">${esc(a.description || '')}</p>${appReads(a)}</div>
      <div class="card-foot"><span class="app-space no-i18n">${appSpace(a.space)}</span>${pending ? `<span class="status status-waiting">${icon('hand')}${esc(t('Waiting for approval'))}</span>`
        : `<span class="app-when no-i18n">${esc(t('changed {a}', { a: fmtDate(a.updated) }))}</span>`}</div></a>`; };
  return (apps.length ? `<div class="apps-grid">${apps.map(card).join('')}</div>`
    : `<div class="empty"><span class="tile">${icon('layout-grid')}</span><p>No apps yet. Ask the assistant: “With what you know about me, could you suggest several apps you could build and add to the Apps menu?”</p></div>`)
    + (ex.length ? `<h3 class="apps-ex-title">Examples</h3><div class="apps-examples">${ex.map(e => `<div class="app-card card example"><div class="card-head">${appTile(e, true)}<h3 class="card-title">${esc(e.name)}</h3></div>
      <div class="card-body"><p class="card-desc">${esc(e.description || '')}</p></div>
      <div class="card-foot"><span class="grow">${esc(t('Example'))}</span><button type="button" class="btn small" data-ex="${esc(e.key)}">${esc(t('Try'))}</button></div></div>`).join('')}</div>` : '');
}
/** The Apps head becomes the top bar (title, « Made from the chat », Add from a file and Ask); its sentence goes under it. */
function appsNext() {
  const head = $('#view-apps .page-head'), intro = head.querySelector('p');
  intro.classList.add('apps-intro'); head.after(intro);
  head.insertAdjacentHTML('beforeend', `<span class="apps-sub">${esc(t('Made from the chat'))}</span><span class="grow"></span><span class="apps-acts">
    <button type="button" class="btn btn-quiet" id="apps-file" aria-label="${esc(t('Add an app from a file'))}">${icon('upload')}<span>${esc(t('Add an app from a file'))}</span></button>
    <button type="button" class="btn btn-primary" id="apps-ask" aria-label="${esc(t('Ask the assistant for app ideas'))}">${icon('message-square-plus')}<span>${esc(t('Ask the assistant for app ideas'))}</span></button>
    <input type="file" id="apps-import" accept=".json,application/json" hidden></span>`);
  $('#apps-file').onclick = () => $('#apps-import').click();
}
async function loadApps() {
  const id = +(location.hash.split('/')[1] || 0);
  const sp = state.space ?? '';
  if (id) return openApp(id);
  appFrame = null;
  $('#app-open').hidden = true; $('#view-apps').classList.remove('app-wide'); $('#app-open').innerHTML = '';
  const { apps, examples } = await api('api/apps?space=' + sp);
  const box = $('#apps-list'); box.hidden = false;
  const have = new Set(apps.map(a => a.name));
  const ex = examples.filter(e => !have.has(e.name));
  box.innerHTML = appsNextList(apps, ex); // D13: the socle's cards; the head carries Ask and Add from a file
  storeApps(box, sp);
  $('#apps-import').onchange = async e => {
    const f = e.target.files[0]; if (!f) return;
    try { const { app } = await post('api/apps/import?space=' + sp, JSON.parse(await f.text())); location.hash = '#apps/' + app.id; }
    catch (err) { toast(err instanceof SyntaxError ? t('This is not a Talixio app (.talixio-app.json).') : err.message); }
  };
  box.querySelectorAll('[data-ex]').forEach(b => b.onclick = async () => {
    const { app } = await post('api/apps/example?space=' + sp, { key: b.dataset.ex }).catch(e => (toast(e.message), {}));
    if (app) location.hash = '#apps/' + app.id;
  });
  $('#apps-ask').onclick = () => { location.hash = '#chat'; $('#input').value = t('With what you know about me, could you suggest several apps you could build and add to the Apps menu?'); $('#input').focus(); };
}

/** The server's store (several people on one server): what the admin approved, to install here, update or remove. */
async function storeApps(box, sp) {
  const st = await api('api/store?space=' + sp).catch(() => null);
  const el = document.createElement('div'); el.className = 'store-box';
  box.querySelector('.store-box')?.remove(); // two loads at once (a space switch while the list loads) would list it twice
  if (!st?.available) { el.innerHTML = `<h3>${esc(t('From the store'))}</h3>${storeOff(st)}`; box.append(el); return; }
  state.store = st;
  el.innerHTML = `<h3>${esc(t('From the store'))}</h3><p class="muted small">${esc(t('Apps the server’s admin approved. An app you install still waits for your approval before it gets any data.'))}</p>`
    + (st.apps.length ? `<div class="store-items">${st.apps.map(a => `<div class="card store-item" data-id="${esc(a.id)}">
        <div class="row">${appTile(a)}<b class="no-i18n">${esc(a.name)}</b><span class="spacer"></span>
          ${a.installed ? `<a class="btn small" href="#apps/${a.installed}">${esc(t('Open'))}</a>${a.update ? `<button type="button" class="btn small btn-primary" data-store-install>${esc(t('Update'))}</button>` : ''}<button type="button" class="btn small btn-quiet" data-store-remove="${a.installed}">${esc(t('Uninstall'))}</button>`
            : `<button type="button" class="btn small btn-primary" data-store-install>${esc(t('Install'))}</button>`}</div>
        <span class="muted small no-i18n">${esc(a.description || '')}</span>
        ${a.connectors?.length ? `<span class="small muted">${esc(t('Uses: {list}', { list: a.connectors.join(', ') }))}</span>` : ''}</div>`).join('')}</div>`
      : `<p class="muted">${esc(t('The store has no app yet.'))}</p>`);
  box.append(el);
  el.querySelectorAll('[data-store-install]').forEach(b => b.onclick = async () => {
    b.disabled = true;
    try { const { app } = await post('api/store/install?space=' + sp, { id: b.closest('[data-id]').dataset.id }); location.hash = '#apps/' + app.id; }
    catch (err) { toast(err.message); b.disabled = false; }
  });
  el.querySelectorAll('[data-store-remove]').forEach(b => b.onclick = async () => {
    if (!confirm(t('Uninstall this app? Its saved state goes with it.'))) return;
    try { await post(`api/apps/${b.dataset.storeRemove}/delete?space=${sp}`, {}); loadApps(); } catch (err) { toast(err.message); }
  });
}

/** Why there is no store here: on one's own server there is none; on a shared one, this assistant was made before it. */
const storeOff = st => `<p class="muted small">${esc(st?.shared
  ? t('The store is not set up on this assistant yet: it was made by an older version. Ask the admin to update the server again, or to choose “Rebuild the container” for this assistant on the admin page.')
  : t('The store is shared by the people of a server run from the admin page (install-stack.sh). This assistant runs on its own, so it has none: share apps as files instead.'))}</p>`;

/** Where something sent to the store stands. */
const storeStatus = it => it.status === 'approved' ? t('In the store') + (it.reason ? ' · ' + it.reason : '')
  : it.status === 'rejected' ? t('Not accepted') + (it.reason ? ': ' + it.reason : '') : t('Waiting for the admin’s review');

async function openApp(id) {
  const sp = state.space ?? '';
  const { app, needs = [] } = await api(`api/apps/${id}?space=${sp}`);
  $('#apps-list').hidden = true; $('#view-apps').classList.add('app-wide'); // an open app takes the whole page
  const box = $('#app-open'); box.hidden = false;
  const pending = app.status === 'pending';
  const src = s => ({ web: () => s.url, file: () => t('library file #{a}', { a: s.file }), script: () => t('script {a}', { a: s.script }),
    folder: () => t('the files of the folder {a}', { a: s.folder }), search: () => t('a search in the folder {a}', { a: s.folder }),
    mcp: () => t('the tool {a} of the connector {b}', { a: s.tool, b: s.server }), calendar: () => t('your calendar, {a} days ahead', { a: s.days }),
    contacts: () => t('your contacts'), tasks: () => t('the tasks of this space') }[s.type] || (() => s.type))();
  // D13: the top bar (back, the app's tile, name and space, its actions with icons), then the app fills the rest
  const bar = `<div class="app-bar"><a class="btn btn-quiet btn-icon app-back" href="#apps" aria-label="${esc(t('Back to the apps'))}" title="${esc(t('Back to the apps'))}">${icon('arrow-left')}</a>
      ${appTile(app, pending)}<div class="app-title"><h3 class="app-name">${esc(app.name)}</h3><span class="app-sub no-i18n">${appSpace(app.space)}</span></div><span class="grow"></span>
      <button type="button" class="btn btn-quiet" id="app-edit" aria-label="${esc(t('Change in the chat'))}">${icon('message-square')}<span>${esc(t('Change in the chat'))}</span></button>
      <button type="button" class="btn btn-quiet" id="app-share" aria-label="${esc(t('Share'))}">${icon('link')}<span>${esc(t('Share'))}</span></button>
      <button type="button" class="btn btn-quiet" id="app-to-store" aria-label="${esc(t('Submit to the store'))}">${icon('upload')}<span>${esc(t('Submit to the store'))}</span></button>
      <button type="button" class="btn btn-quiet danger" id="app-del" aria-label="${esc(t('Delete'))}">${icon('trash')}<span>${esc(t('Delete'))}</span></button></div>`;
  // and an app waiting for approval is the socle's approval card: its status, what it will read (with icons), the code, Approve
  const approval = pending ? `<section class="card app-review app-approval"><div class="approval-head"><span class="status status-waiting">${icon('hand')}${esc(t('Waiting for approval'))}</span></div>
      <h3 class="approval-title">${esc(t('This app waits for your approval.'))}</h3><p class="approval-text">${esc(t('It gets no data until you approve it. It reads:'))}</p>
      <ul class="approval-doc">${(app.sources || []).map(s => `<li class="no-i18n">${icon(SRC_ICONS[s.type] || SRC_ICONS.other)}<span><code>${esc(s.name)}</code> — ${esc(src(s))}</span></li>`).join('')
        || `<li>${icon(SRC_ICONS.other)}<span>${esc(t('no data source'))}</span></li>`}</ul>
      <details><summary>${esc(t('Show the code'))}</summary><pre class="no-i18n">${esc(app.html)}</pre><pre class="no-i18n">${esc(app.script)}</pre></details>
      <div class="approval-foot"><button type="button" class="btn btn-primary" id="app-approve">${icon('check')}<span>${esc(t('Approve'))}</span></button></div></section>` : '';
  box.innerHTML = `${bar}<div class="card app-review" id="app-share-box" hidden></div>${appNeeds(app, needs)}${approval}`
    + (pending ? '' : `<iframe class="app-frame" sandbox="allow-scripts allow-forms" referrerpolicy="no-referrer" title="${esc(app.name)}" src="api/apps/${id}/frame?space=${sp}"></iframe>`);
  // an app waiting for approval does not run at all: its code is shown above, not executed (audit S17)
  appFrame = pending ? null : { id, el: box.querySelector('iframe') };
  // D13: an app waiting for approval has no frame; without this test the handlers below were never set, and Approve did nothing
  if (appFrame) appFrame.el.onload = () => appFrame?.el.contentWindow?.postMessage({ talixio: 1, theme: document.documentElement.dataset.theme === 'dark' || (!document.documentElement.dataset.theme && matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light' }, '*');
  $('#app-edit').onclick = () => { location.hash = '#chat'; $('#input').value = t('Change the app “{a}” (#{b}): ', { a: app.name, b: id }); $('#input').focus(); };
  $('#app-del').onclick = async () => {
    if (!confirm(t('Delete the app “{a}”?', { a: app.name }))) return;
    await post(`api/apps/${id}/delete?space=${sp}`).catch(e => toast(e.message));
    location.hash = '#apps';
  };
  box.querySelectorAll('[data-install]').forEach(b => b.onclick = () => {
    const n = needs.find(x => x.server === b.dataset.install), r = n.recipe || {};
    if (r.github) window.connName = n.server;
    installFromLink(r.github || r.url, n.server, r.headers).catch(e => toast(e.message));
  });
  box.querySelectorAll('[data-allow]').forEach(b => b.onclick = async () => {
    const n = needs.find(x => x.server === b.dataset.allow);
    try { await post('api/mcp/read-only', { server: n.server, tools: n.tools.map(x => x.tool), on: true }); openApp(id); } catch (e) { toast(e.message); }
  });
  $('#app-share').onclick = () => appShare(app, $('#app-share-box'));
  $('#app-to-store').onclick = () => appShare(app, $('#app-share-box'), true);
  if (pending) $('#app-approve').onclick = async () => { await post(`api/apps/${id}/approve?space=${sp}`).catch(e => toast(e.message)); openApp(id); };
}

/** What an app reads through connectors and is missing here: the connector (installed from what the package says) or the tick on its tools. */
function appNeeds(app, needs) {
  const o = app.origin || {}, dropped = o.dropped || [];
  const rows = needs.filter(n => !n.installed || n.tools.some(x => !x.allowed)).map(n => {
    const r = n.recipe || {}, tools = n.tools.map(x => x.tool).join(', ');
    if (n.installed) return `<li><span class="no-i18n"><b>${esc(n.server)}</b>: <code>${esc(tools)}</code></span> — ${esc(t('it reads with these tools; they must run without asking.'))}
      <button type="button" class="btn small" data-allow="${esc(n.server)}">Let them run without asking</button></li>`;
    return `<li><span class="no-i18n"><b>${esc(n.server)}</b>${r.description ? ' — ' + esc(r.description) : ''}</span> — ${esc(t('this connector is not installed here.'))}
      ${r.github || r.url ? `<button type="button" class="btn small" data-install="${esc(n.server)}">Install it</button>
        <span class="muted small">${esc(r.github ? t('from {a}', { a: r.github }) : t('at {a}; then sign in or fill its settings there', { a: r.url }))}${r.headers?.length ? ' (' + esc(r.headers.join(', ')) + ')' : ''}</span>`
        : `<span class="muted small">${esc(t('Install it by hand in Settings → Connectors, under this name.'))}</span>`}</li>`;
  });
  if (!rows.length && !dropped.length && !o.from) return '';
  return `<div class="card app-review">${o.from ? `<p class="muted small">${esc(t('Installed from {a}.', { a: o.from }))}</p>` : ''}
    ${rows.length ? `<p><b>Before it works here</b></p><ul>${rows.join('')}</ul>` : ''}
    ${dropped.length ? `<p class="small">${esc(t('Left out, not found in this library: {a}. Ask the assistant to point the app to another file.', { a: dropped.map(x => x.path || x.name).join(', ') }))}</p>` : ''}</div>`;
}

/** Share an app: to another of the person's assistants (sent from this page, like a space), or as a file for anyone. Never its data or keys. */
function appShare(app, el, storeOnly = false) {
  if (!el.hidden && el.dataset.storeOnly === String(storeOnly)) { el.hidden = true; return; }
  el.dataset.storeOnly = String(storeOnly);
  const list = state.assistants || [], sp = state.space ?? '';
  const file = pkg => ({ blob: new Blob([JSON.stringify(pkg, null, 2)], { type: 'application/json' }), name: (app.name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'app') + '.talixio-app.json' });
  el.innerHTML = storeOnly ? `<div id="app-store-send"></div><p class="small" id="app-share-say" role="status"></p>` : `<p class="small">${esc(t('Shares the app’s code and what it reads, never its data, its saved state or a key. The other side approves it before it gets any data, and installs the connectors it uses with its own account.'))}</p>
    ${list.length ? `<form class="row wrap" id="app-send"><select id="app-send-to" aria-label="${esc(t('Send to'))}">${list.map(a => `<option value="${esc(a.id)}" class="no-i18n">${esc(a.name)}</option>`).join('')}</select>
      <button class="btn small">Copy to this assistant</button></form>` : ''}
    <p class="row wrap"><button type="button" class="btn small btn-quiet" id="app-dl">Download it as a file</button>
      <span class="muted small">${esc(t('To give it to anyone: they add it with “Add an app from a file” in their Apps.'))}</span></p>
    <div id="app-store-send"></div>
    <p class="small" id="app-share-say" role="status"></p>`;
  el.hidden = false;
  api('api/store?space=' + sp).then(st => {
    const box = $('#app-store-send'); if (!box) return;
    if (!st.available) { box.innerHTML = `<p class="small"><b>${esc(t('Submit to the store'))}</b></p>${storeOff(st)}`; return; }
    const it = st.outbox.find(x => x.key === 'app-' + app.id);
    box.innerHTML = `<form class="row wrap" id="app-store-form"><input id="app-store-note" placeholder="${esc(t('A word for the admin (optional)'))}" maxlength="500">
      <button class="btn small">${esc(t(it ? 'Send this version to the store' : 'Submit to the store'))}</button></form>
      ${it ? `<p class="small muted">${esc(storeStatus(it))}</p>` : `<p class="small muted">${esc(t('Everyone on this server can install it once the admin approves it.'))}</p>`}`;
    $('#app-store-form').onsubmit = async e => {
      e.preventDefault();
      try { await post('api/store/submit?space=' + sp, { app: app.id, note: $('#app-store-note').value }); say(t('Sent: the admin reviews it, then it shows in everyone’s store.')); el.hidden = true; appShare(app, el, storeOnly); }
      catch (err) { say(err.message, true); }
    };
  }).catch(() => {});
  const say = (m, bad) => { const s = $('#app-share-say'); s.textContent = m; s.classList.toggle('bad', !!bad); };
  if (storeOnly) return;
  $('#app-dl').onclick = async () => { try { saveBlob(file((await api(`api/apps/${app.id}/package?space=${sp}`)).package)); } catch (e) { say(e.message, true); } };
  if (list.length) $('#app-send').onsubmit = async e => {
    e.preventDefault();
    const to = $('#app-send-to').value, name = list.find(a => a.id === to)?.name || to;
    try {
      say(t('Sending it to {name}…', { name }));
      const tk = await post(`api/apps/${app.id}/send-ticket?space=${sp}`, { to });
      let res;
      try { res = await fetch(tk.url + '?t=' + encodeURIComponent(tk.t), { method: 'POST', headers: { 'X-Talixio': '1', 'Content-Type': 'application/json' }, body: JSON.stringify(tk.package) }); }
      catch { throw new Error(t('{name} could not be reached from this page. Download the file and add it there instead.', { name })); }
      const data = await res.json().catch(() => ({}));
      if (!res.ok) throw new Error(t(data.error || `Request failed (${res.status})`));
      el.querySelector('#app-share-say').innerHTML = esc(t('Copied to {name}. Open it there to approve it and install what it needs.', { name })) + ` <button type="button" class="btn small" id="app-sent-open">${esc(t('Open {name}', { name }))}</button>`;
      $('#app-sent-open').onclick = () => openAssistant(to);
    } catch (err) { say(err.message, true); }
  };
}

window.addEventListener('message', async e => {
  const f = appFrame, m = e.data;
  if (!f || e.source !== f.el.contentWindow || !m || m.talixio !== 1 || !m.op) return;
  const reply = r => e.source.postMessage({ talixio: 1, id: m.id, ...r }, '*');
  const sp = state.space ?? '';
  if (m.op === 'open') { // a link in an app: a page of Talixio, or a web address the person agrees to open
    const h = String(m.href || '');
    if (/^#[a-z]+(\/[\w%.\-\/]*)?$/.test(h)) { location.hash = h; return reply({ result: true }); }
    let u = null; try { u = new URL(h); } catch {}
    if (!u || !/^https?:$/.test(u.protocol)) return reply({ error: 'only Talixio pages and web addresses can be opened' });
    if (!confirm(t('This app wants to open {host}. Open it?', { host: u.host }))) return reply({ result: false });
    window.open(u.href, '_blank', 'noopener,noreferrer'); return reply({ result: true });
  }
  if (m.op === 'download') { // a file the app made: offered here, as the sealed frame cannot download
    const name = String(m.name || 'download').replace(/[^\w. -]+/g, '_').slice(0, 80) || 'download', c = String(m.content || '');
    if (c.length > 20e6) return reply({ error: 'file too large' });
    const a = document.createElement('a');
    a.href = /^data:image\/png;base64,/.test(c) ? c : URL.createObjectURL(new Blob([c], { type: /^[\w.+-]+\/[\w.+-]+$/.test(m.mime || '') && !/html|xml|javascript/i.test(m.mime) ? m.mime : 'text/plain' }));
    a.download = name; document.body.append(a); a.click(); a.remove();
    return reply({ result: true });
  }
  try {
    const body = m.op === 'data' ? { name: String(m.name || ''), params: m.params || {} }
      : { key: String(m.key || ''), value: m.value ?? null, write: m.op === 'save' };
    const { result } = await post(`api/apps/${f.id}/${m.op === 'data' ? 'data' : 'state'}?space=${sp}`, body);
    reply({ result });
  } catch (err) { reply({ error: err.message }); }
});

// ---- Pilotage: the director's cockpit (agents · objectives · roles · knowledge) ----
const PILOT_TABS = ['kb', 'agents', 'roles', 'chantiers'];
function pilotTab() { try { const v = localStorage.getItem('pilotTab'); return PILOT_TABS.includes(v) ? v : 'agents'; } catch { return 'agents'; } }
function showPilotTab(tab) {
  if (!PILOT_TABS.includes(tab)) tab = 'agents';
  try { localStorage.setItem('pilotTab', tab); } catch {}
  document.querySelectorAll('#view-pilotage .ptab').forEach(b => b.setAttribute('aria-selected', b.dataset.ptab === tab ? 'true' : 'false'));
  document.querySelectorAll('#view-pilotage .pilot-panel').forEach(p => p.hidden = p.dataset.ppanel !== tab);
  ({ agents: pilotAgents, chantiers: pilotChantiers, roles: pilotRoles, kb: pilotKb }[tab])?.().catch(e => toast(e.message));
}
let pilotWired = false;
async function loadPilotage() {
  if (!pilotWired) {
    pilotWired = true;
    document.querySelectorAll('#view-pilotage .ptab').forEach(b => b.onclick = () => showPilotTab(b.dataset.ptab));
  }
  showPilotTab(pilotTab());
  pilotBadges();
}
// counts and the knowledge-base source shown on the Pilotage tabs themselves
async function pilotBadges() {
  const setN = (sel, v) => { const el = $(sel); if (el) el.textContent = v > 0 ? ' ' + v : ''; };
  api('api/roles').then(({ roles }) => setN('#pilot-tab-roles', (roles || []).length)).catch(() => {});
  Promise.allSettled([api('api/jobs'), api('api/agents'), api('api/team')]).then(([j, a, tm]) => {
    const jv = j.status === 'fulfilled' ? j.value : {}, goals = a.status === 'fulfilled' ? a.value.goals || [] : [];
    setN('#pilot-tab-chantiers', (jv.directives || []).length + goals.length + pilotMissionsOpen(jv.jobs || [], tm.status === 'fulfilled' ? tm.value : null));
  });
  api('api/library/kb').then(kb => { const el = $('#pilot-tab-kbsrc'), src = (kb.space || '').trim(); if (el) el.textContent = src ? ' · ' + src : ''; }).catch(() => {});
}
function pilotAgo(ts) {
  if (!ts) return t('never');
  const d = Math.max(0, Date.now() / 1000 - ts);
  return d < 90 ? t('just now') : d < 3600 ? t('{n} min ago', { n: Math.floor(d / 60) })
    : d < 86400 ? t('{n} h ago', { n: Math.floor(d / 3600) }) : t('{n} d ago', { n: Math.floor(d / 86400) });
}
// one plural helper for the pilot roster strings
const pN = (one, many, v) => t(v === 1 ? one : many, { n: v });
// ---- the board autonomy editor (Pilotage → Agents → Autonomy): what remains of the relay cockpit (1.18.0), which went in 1.45.0
const PL = { auto: null };
/** A one-line preview: the Markdown marks go ("**Dev A**", "[link](…)", "# title"), the text stays (audit U20) */
const plainLine = s => String(s || '').replace(/```[\s\S]*?```/g, ' ').replace(/!?\[([^\]]*)\]\([^)]*\)/g, '$1').replace(/^\s{0,3}(#{1,6}|>|[-*+]|\d+[.)])\s+/gm, '')
  .replace(/(\*\*|__|~~|`)/g, '').replace(/(^|\W)[*_]([^*_\n]+)[*_](?=\W|$)/g, '$1$2');
const plClip = (s, n) => { s = plainLine(s).replace(/\s+/g, ' ').trim(); return s.length > n ? s.slice(0, n - 1) + '…' : s; };
async function plLoadAuto() { try { PL.auto = await api('api/pilot'); } catch (e) { PL.auto = null; } plRenderAuto(); }
// 1.52.0: the coding agents' ladder, with the PO's level (you) apart from the business
const AUTO_LEVELS = { L1: ['Technical', 'bugs, tests, clarity'], L2: ['Design', 'architecture, structure'], L3: ['Solution', 'specs, what it does for its users'],
  L4: ['Product (you, the PO)', 'planning, priorities, a small drift'], L5: ['Business', 'direction, revenue, pricing, policy'], L6: ['Values', 'honesty, harm, anything irreversible'] };
// the options an agent offers in its message (« A) … », « 1. … », one per line or inline), for one-click answers
function abOptions(msg) {
  const text = String(msg || '').slice(-3000), out = [];
  for (const line of text.split('\n')) { const m = line.match(/^\s*(?:[-*]\s*)?\**\(?([A-F]|[1-6])[).:]\**\s+(.+)$/); if (m) out.push([m[1], m[2].replace(/\*+/g, '').trim().slice(0, 200)]); }
  if (out.length < 2) {
    out.length = 0;
    const parts = text.split(/(?:^|\s)\(?([A-F])\)\s+/);
    for (let i = 1; i + 1 < parts.length; i += 2) out.push([parts[i], parts[i + 1].split('\n')[0].trim().slice(0, 200)]);
  }
  const keys = out.map(o => o[0]);
  return out.length >= 2 && out.length <= 6 && new Set(keys).size === keys.length && out.every(o => o[1]) ? out : [];
}
function plRenderAuto() {
  const box = $('#pl-auto'), a = PL.auto; if (!box) return;
  if (!a) { box.innerHTML = `<div class="pl-empty">${esc(t('Not available.'))}</div>`; return; }
  const modes = [['ask', 'I propose, you answer'], ['tell', 'I answer if sure, then tell you'], ['auto', 'I answer if sure, quietly']];
  box.innerHTML = `<section class="pl-card pl-hero">
      <label class="pl-switch"><input type="checkbox" id="pa-read" ${a.analyse ? 'checked' : ''}><span class="pl-sw-t"><b>${esc(t('The assistant reads each finished turn and proposes what to do next'))}</b>
        <span class="muted small">${esc(t('When an agent ends its turn, the assistant sums up where it stands, proposes a reply (a choice among its options, or the next step) and tells you it waits for your decision.'))}</span></span></label>
      <label class="pl-switch"><input type="checkbox" id="pa-on" ${a.enabled ? 'checked' : ''}><span class="pl-sw-t"><b>${esc(t('It may answer by itself, within the limits below'))}</b>
        <span class="muted small">${esc(t('When an agent asks something, the assistant reads it, weighs your past decisions and priorities, then answers within the limits below — or proposes an answer and waits for you. Each of its answers is written down with a confidence and scored against yours.'))}</span></span></label>
      ${a.enabled && Object.values(a.levels).every(v => v.kept || v.mode === 'ask') ? `<p class="pl-warn small" id="pa-all-ask">${esc(t('Every level is on « I propose, you answer »: it will not answer by itself until you give a level more room below.'))}</p>` : ''}
    </section>
    <section class="pl-card"><h5>${esc(t('Autonomy'))}</h5>
      <table class="pl-lv"><thead><tr><th>${esc(t('Level'))}</th><th>${esc(t('Autonomy'))}</th><th>${esc(t('Right so far'))}</th></tr></thead><tbody>${Object.entries(a.levels).map(([l, v]) => `<tr>
        <td><b class="no-i18n">${l}</b> ${esc(t(AUTO_LEVELS[l][0]))} <span class="muted small">${esc(t(AUTO_LEVELS[l][1]))}</span></td>
        <td>${v.kept ? `<span class="pl-kept">🔒 ${esc(t('Always yours'))}</span>` : `<select data-auto-lv="${l}" aria-label="${esc(t('Autonomy') + ' · ' + l)}">${modes.map(([m, n]) => `<option value="${m}" ${v.mode === m ? 'selected' : ''}>${esc(t(n))}</option>`).join('')}</select>`}
          ${v.suggest ? `<button type="button" class="btn small" data-auto-up="${l}" data-to="${v.suggest}">${esc(t('Give it more room'))} → ${esc(t(modes.find(m => m[0] === v.suggest)[1]))}</button>` : ''}</td>
        <td class="no-i18n">${v.n ? `${Math.round(v.rate * 100)}% <span class="muted small">(${v.n})</span>` : '—'}</td></tr>`).join('')}</tbody></table>
      <div class="pl-nums">
        <label>${esc(t('It only answers alone above'))} <span class="pl-num"><input type="number" id="pa-th" min="50" max="99" step="5" value="${Math.round(a.threshold * 100)}" class="no-i18n"> %</span> ${esc(t('sure'))}</label>
        <label>${esc(t('At most'))} <span class="pl-num"><input type="number" id="pa-cap" min="0" max="200" value="${+a.daily_cap}" class="no-i18n"></span> ${esc(t('answers sent by itself per day'))} <span class="muted small no-i18n">(${+a.sent_today} ${esc(t('today'))})</span></label>
      </div>
      <div class="pl-promote">
        <label class="pl-chk"><input type="checkbox" id="pa-sp" ${a.self_promote ? 'checked' : ''}> ${esc(t('It gives itself more room on L1–L3 once its answers match yours at least'))}
          <select id="pa-pa" class="no-i18n" aria-label="${esc(t('Self-promotion threshold'))}">${[80, 85, 90, 95].map(v => `<option value="${v}" ${Math.round(a.promote_at * 100) === v ? 'selected' : ''}>${v} %</option>`).join('')}</select>
          ${esc(t('of the time (over 10 answers, then 20)'))}</label>
        <label class="pl-chk"><input type="checkbox" id="pa-po" ${a.promote_po ? 'checked' : ''}> ${esc(t('L4 Product too: it learns your PO calls and takes them over'))}</label>
        <p class="muted small">${esc(t('Only once it may answer by itself. A miss lowers the level again at once. L5 Business gets more room only from you; L6 Values always stays yours, and pushes, deploys, deletions, e-mails, credentials and payments are never sent alone.'))}</p>
      </div>
      ${a.calibration ? `<p class="muted small no-i18n">${esc(t('Calibration'))}: ${esc(t('says'))} ${Math.round(a.calibration.confidence * 100)}% · ${esc(t('is right'))} ${Math.round(a.calibration.hit_rate * 100)}% (${a.calibration.n})</p>` : ''}
    </section>
    <div class="pl-two">
      <section class="pl-card"><h5>${esc(t('Your priorities, most important first'))}</h5>
        <div class="pl-dict"><textarea id="pa-pr" rows="5" class="no-i18n" placeholder="${esc(t('One per line: e.g. client deliveries before internal tools'))}">${esc((a.priorities || []).join('\n'))}</textarea><button type="button" class="btn btn-quiet icon dictate-btn" data-dictate-for="pa-pr" aria-label="${esc(t('Dictate'))}" title="${esc(t('Dictate: speak and I type it here'))}">🎙️</button></div></section>
      <section class="pl-card"><h5>${esc(t('Standing rules'))}</h5>
        <div class="pl-dict"><textarea id="pa-ru" rows="5" class="no-i18n" placeholder="${esc(t('One lasting preference per line: e.g. never touch billing without asking me'))}">${esc((a.rules || []).join('\n'))}</textarea><button type="button" class="btn btn-quiet icon dictate-btn" data-dictate-for="pa-ru" aria-label="${esc(t('Dictate'))}" title="${esc(t('Dictate: speak and I type it here'))}">🎙️</button></div>
        <p class="muted small">${esc(t('The assistant follows these when it answers, and adds the ones you tell it in the chat.'))}</p></section>
    </div>
    <div class="row"><button type="button" class="btn btn-primary" data-auto-save>${esc(t('Save'))}</button></div>
    ${a.recent?.length ? `<section class="pl-card"><h5>${esc(t('Its latest answers'))}</h5><div class="pl-rec">${a.recent.map(p => `<div class="pl-rw"><span class="pilot-dot pstate-${p.hit === undefined ? 'idle' : p.hit ? 'active' : 'error'}"></span>
      <div><div class="pl-n no-i18n">${esc(p.name)} · ${esc(p.level)} · ${Math.round(p.confidence * 100)}%</div><div class="pl-s no-i18n">${esc(plClip(p.answer, 70))} — <span>${esc(p.action === 'sent' ? t('sent') : t('proposed'))}${p.hit === undefined ? '' : ' · ' + esc(p.hit ? t('right') : t('wrong'))}</span></div></div>
      <div class="pl-r">${p.action === 'sent' && p.hit === undefined ? `<button type="button" class="btn small" data-verdict="1" data-did="${esc(p.id)}">✓</button> <button type="button" class="btn small danger" data-verdict="0" data-did="${esc(p.id)}">✗</button>` : esc(pilotAgo(p.ts))}</div></div>`).join('')}</div></section>` : ''}`;
  box.querySelectorAll('.dictate-btn').forEach(b => b.onclick = () => toggleDictate(document.getElementById(b.dataset.dictateFor), b));
  box.querySelectorAll('[data-auto-up]').forEach(b => b.onclick = async () => { try { PL.auto = await post('api/pilot', { autonomy: { [b.dataset.autoUp]: b.dataset.to } }); toast(t('Saved.')); plRenderAuto(); } catch (e) { toast(e.message); } });
}
async function plSaveAuto() {
  const autonomy = {}; document.querySelectorAll('#pl-auto [data-auto-lv]').forEach(s => { autonomy[s.dataset.autoLv] = s.value; });
  try { PL.auto = await post('api/pilot', { analyse: $('#pa-read').checked, enabled: $('#pa-on').checked, threshold: Math.max(50, Math.min(99, +$('#pa-th').value || 75)) / 100, autonomy,
    self_promote: $('#pa-sp').checked, promote_po: $('#pa-po').checked, promote_at: (+$('#pa-pa').value || 85) / 100, priorities: $('#pa-pr').value, rules: $('#pa-ru').value, daily_cap: +$('#pa-cap').value || 0 }); toast(t('Saved.')); plRenderAuto(); }
  catch (e) { toast(e.message); }
}
async function plVerdict(el) {
  el.disabled = true;
  try {
    const ok = el.dataset.verdict === '1';
    PL.auto = await post('api/pilot/verdict', { decision_id: el.dataset.did, ok, note: ok ? '' : (prompt(t('What should it have answered?')) || '') });
    toast(ok ? t('Noted, thank you.') : t('Noted: I will take that into account.')); plRenderAuto();
  } catch (e) { toast(e.message); el.disabled = false; }
}

// ---- The agent board (1.36.0): each coding agent reports itself through a hook (AgentHub.php); no model in between.
// Three columns, a card per session with its own last message and real age; click for the thread, a reply, allow/deny. ----
const AB = { rev: -1, sel: null, sessions: [], jobs: [], machines: [], wired: false, threadRev: -1 };
const AB_COLS = [['need', 'Needs you'], ['working', 'Working'], ['quiet', 'Quiet']];
// the columns' icons (D10): what waits for you, what runs, what is calm
const AB_COL_ICONS = { need: 'hand', working: 'loader-circle', quiet: 'circle-dashed' };
const abTitle = s => s.project || s.agent;
function abWire() {
  if (AB.wired) return; AB.wired = true;
  $('#ab-perms').onchange = async e => { // who answers permission requests (1.55.0)
    try { await post('api/agents/perms', { mode: e.target.value }); toast(t('Saved.')); } catch (err) { toast(err.message); }
  };
  $('#ab-notify').onchange = async e => { // what reaches the phone (1.43.0)
    try { await post('api/agents/notify', { mode: e.target.value }); toast(t('Saved.')); } catch (err) { toast(err.message); }
  };
  // the board autonomy's Save and its ✓/✗ verdicts (moved here from the relay cockpit's plWire in 1.42.0)
  $('.pilot-panel[data-ppanel=agents]').addEventListener('click', e => {
    let el;
    if ((el = e.target.closest('[data-verdict]'))) { plVerdict(el); return; }
    if ((el = e.target.closest('[data-auto-save]'))) plSaveAuto();
  });
  $('#ab-connect').onclick = () => abTool('ab-setup', abSetupLoad);
  // the tools' ✕ and the empty pane's buttons
  $('#ab-pane').addEventListener('click', e => {
    if (e.target.closest('[data-pane-close]')) { abToolClose(); return; }
    const o = e.target.closest('[data-pane-open]'); if (o) $('#' + AB_TOOLS[o.dataset.paneOpen]).click();
    if (e.target.closest('[data-ab-next]')) { const n = abNextNeed(); if (n) abOpen(n.id); }
  });
  addEventListener('resize', abFit);
  const dl = () => { const q = '?machine=' + encodeURIComponent($('#ab-machine').value.trim()); $('#ab-dl').href = 'api/agents/hook.sh' + q; $('#ab-dl-listen').href = 'api/agents/listen.sh' + q + '&roots=' + encodeURIComponent($('#ab-roots').value.trim()); };
  // 1.38.0: start a session on a machine whose listener runs, in a folder it already reported
  $('#ab-new-btn').onclick = () => abTool('ab-new', () => { abNewForm(); $('#ab-new-prompt').focus(); });
  $('#ab-new-machine').onchange = () => abNewFolders();
  $('#ab-new-start').onclick = async () => {
    const prompt = $('#ab-new-prompt').value.trim(); if (!prompt) { $('#ab-new-prompt').focus(); return; }
    try {
      await post('api/agents/start', { machine: $('#ab-new-machine').value, cwd: $('#ab-new-folder').value, prompt });
      $('#ab-new-prompt').value = ''; abToolClose();
      toast(t('Sent to the machine: the session starts within seconds.'));
      AB.rev = -1; await abRefresh();
    } catch (e) { toast(e.message); }
  };
  // 1.57.0: an objective: the session goes on until its checks pass, then writes its report
  $('#ab-goal-btn').onclick = () => abTool('ab-goal', () => { abGoalRender(); $('#ab-goal-title').focus(); });
  $('#ab-goal-machine').onchange = () => abGoalFolders();
  $('#ab-goal-start').onclick = async () => {
    const title = $('#ab-goal-title').value.trim(), checks = $('#ab-goal-checks').value.trim();
    if (!title) { $('#ab-goal-title').focus(); return; }
    if (!checks) { $('#ab-goal-checks').focus(); return; }
    try {
      await post('api/agents/goals', { machine: $('#ab-goal-machine').value, cwd: $('#ab-goal-folder').value, title, prompt: $('#ab-goal-prompt').value.trim(), checks,
        allow: [...document.querySelectorAll('#ab-goal-form .ab-goal-allow input:checked')].map(i => i.value), report: $('#ab-goal-report').value.trim(),
        max_runs: +$('#ab-goal-runs').value || 20, hours: +$('#ab-goal-hours').value || 12, guide: $('#ab-goal-guide').value.trim() });
      for (const id of ['ab-goal-title', 'ab-goal-prompt', 'ab-goal-guide', 'ab-goal-checks', 'ab-goal-report']) $('#' + id).value = '';
      toast(t('Sent to the machine: the session starts within seconds.'));
      AB.rev = -1; await abRefresh();
    } catch (e) { toast(e.message); }
  };
  $('#ab-goal-list').addEventListener('click', async e => {
    const b = e.target.closest('[data-gact]'); if (!b) return;
    if (b.dataset.gact === 'open') { abOpen(b.dataset.sid); return; }
    const text = b.dataset.gact === 'send' ? (b.closest('.ab-goal-card')?.querySelector('.ab-goal-reply')?.value || '').trim() : '';
    try { await post(`api/agents/goals/${b.dataset.gid}/${b.dataset.gact}`, text ? { text } : {}); AB.rev = -1; await abRefresh(); } catch (err) { toast(err.message); }
  });
  // 1.39.0: the assistant answers the agents within the limits set here
  $('#ab-auto-btn').onclick = () => abTool('ab-auto', plLoadAuto);
  // 1.44.0: what the director learned from the agents (docs/design/director-knowledge.md)
  $('#ab-know-btn').onclick = () => abTool('ab-know', () => abKnow().catch(e => toast(e.message)));
  $('#ab-know').addEventListener('change', e => { if (e.target.matches('[data-kfilter]')) abKnowRender(); });
  $('#ab-know').addEventListener('click', async e => {
    const b = e.target.closest('[data-kact]'); if (!b) return;
    const key = b.dataset.key;
    try {
      if (b.dataset.kact === 'exclude') {
        const off = b.dataset.on === '1';
        if (off && !confirm(t('Stop learning from this project? What was learned from it is forgotten.'))) return;
        await post('api/agents/knowledge/exclude', { key, exclude: off });
      } else if (b.dataset.kact === 'forget') {
        if (!confirm(t('Forget what was learned from this project (dossier, summaries and decisions)?'))) return;
        await post('api/agents/knowledge/forget', { key });
      } else if (b.dataset.kact === 'rule') { // 1.46.0: your decision on a deduced rule
        const id = +b.dataset.id, action = b.dataset.act, body = { id, action };
        if (action === 'edit') {
          const text = prompt(t('The rule, in your words:'), b.dataset.text || '');
          if (text === null || !text.trim()) return;
          body.text = text;
        }
        await post('api/agents/knowledge/rule', body);
        toast(action === 'reject' ? t('Rule rejected: it will not be proposed again.') : t('Rule confirmed: the board now decides by it.'));
      }
      await abKnow();
    } catch (err) { toast(err.message); }
  });
  $('#ab-machine').oninput = dl; $('#ab-roots').oninput = dl; dl();
  const rootsShown = () => { $('.ab-roots-row').hidden = !$('#ab-listen').checked; }; $('#ab-listen').onchange = rootsShown; rootsShown();
  $('#ab-copy').onclick = () => copyText($('#ab-snippet').textContent);
  // 1.48.0: one command does it all, with a code that works once
  $('#ab-cmd-get').onclick = async () => {
    try {
      const r = await post('api/agents/install-code', { machine: $('#ab-machine').value.trim(), listener: $('#ab-listen').checked, roots: $('#ab-roots').value.trim(), auto: $('#ab-noask').checked, unauto: $('#ab-unauto').checked });
      $('#ab-cmd').textContent = r.command; $('#ab-cmd-box').hidden = false; $('#ab-cmd-listen').hidden = !$('#ab-listen').checked;
    } catch (e) { toast(e.message); }
  };
  $('#ab-cmd-copy').onclick = () => copyText($('#ab-cmd').textContent);
  // 1.72.3: each machine's token, revoked one by one; the shared token from before, revoked once for all
  $('#ab-tokens').onclick = async e => {
    const b = e.target.closest('[data-tok]'); if (!b) return;
    const shared = b.dataset.tok === 'shared';
    if (!confirm(shared ? t('Machines still using the shared token stop reporting until they are installed again. Revoke it?')
      : t('{machine} stops reporting until it is installed again. Revoke its token?', { machine: b.dataset.machine || '' }))) return;
    try { await post(shared ? 'api/agents/shared/revoke' : 'api/agents/tokens/revoke', shared ? {} : { id: +b.dataset.tok }); toast(t('Token revoked.')); await abTokens(); }
    catch (err) { toast(err.message); }
  };
  // a card opens its session; Allow / Deny on a card answers a permission without opening it (1.49.0)
  $('#ab-cols').onclick = async e => {
    const c = e.target.closest('[data-ab]'); if (!c) return;
    const a = e.target.closest('[data-cact]');
    if (!a) { abOpen(c.dataset.ab); return; }
    a.disabled = true;
    try {
      const r = await post(`api/agents/s/${encodeURIComponent(c.dataset.ab)}/${a.dataset.cact}`, {});
      toast(r.listening ? t('Sent to the session.') : t('Queued: if the terminal already shows its own prompt, answer there.'));
      AB.rev = -1; await abRefresh();
    } catch (err) { toast(err.message); a.disabled = false; }
  };
  $('#ab-cols').onkeydown = e => {
    if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('.ab-card')) { e.preventDefault(); abOpen(e.target.dataset.ab); }
  };
  // Enter sends the reply (Shift+Enter: a new line); on a touch screen, Enter is a new line
  $('#ab-detail').addEventListener('keydown', e => {
    if (e.target.id !== 'ab-reply' || e.key !== 'Enter' || e.shiftKey || e.isComposing || !matchMedia('(pointer: fine)').matches) return;
    e.preventDefault(); $('#ab-detail [data-abact=send]')?.click();
  });
  $('#ab-detail').addEventListener('input', e => { if (e.target.id === 'ab-reply') { e.target.style.height = 'auto'; e.target.style.height = Math.min(e.target.scrollHeight, 200) + 'px'; } });
  $('#ab-detail').onclick = async e => {
    const b = e.target.closest('[data-abact]'); if (!b || !AB.sel) return;
    const act = b.dataset.abact, id = encodeURIComponent(AB.sel);
    try {
      if (act === 'close') { AB.sel = null; AB.stick = null; abPane('ab-empty'); abRender(); return; }
      if (act === 'next') { const n = abNextNeed(AB.sel); if (n) abOpen(n.id); return; }
      if (act === 'stop') {
        if (!confirm(t('Stop this session?'))) return;
        const r = await post(AB.sel.startsWith('job:') ? `api/agents/jobs/${AB.sel.slice(4)}/stop` : `api/agents/s/${id}/stop`, {});
        toast({ kill: t('Stopping: the listener ends it within seconds.'), now: t('Stopped.'), cancelled: t('Cancelled before it started.') }[r.how]
          || t('Stop asked: it stops at its next step (a tool, a permission, the end of its turn).'));
      } else if (act === 'jforget') { await post(`api/agents/jobs/${AB.sel.slice(4)}/forget`, {}); AB.sel = null; abPane('ab-empty'); } else
      if (act === 'forget') { if (!confirm(t('Forget this session and its history on the board?'))) return; await post(`api/agents/s/${id}/forget`, {}); AB.sel = null; abPane('ab-empty'); }
      else if (act === 'seen') await post(`api/agents/s/${id}/seen`, {});
      else if (act === 'reopen') {
        b.disabled = true; b.textContent = t('Reading…');
        const r = await post(`api/agents/s/${id}/reopen`, {});
        toast({ off: t('Resumed. The assistant’s reading is off: answer it yourself.'), budget: t('Resumed. The budget is reached: the assistant did not read it.'), failed: t('Resumed, but the assistant could not read it: answer it yourself.'),
          no_question: t('Resumed: the assistant sees nothing to do next. Write what it should do.') }[r.analysis] || t('Resumed: the assistant’s proposal is below.'));
      }
      else if (act === 'fleetgo') { // 1.160.0: a new session of the team on this session's branch
        const g = abFleetBranch(AB.sessions.find(x => x.id === AB.sel)), ta = $('#ab-fleet-brief');
        if (!g || !ta || !ta.value.trim()) { ta?.focus(); return; }
        b.disabled = true;
        await post('api/team/code', { project: g.project, branch: g.branch, brief: ta.value });
        ta.value = ''; toast(t('Given to the team: the session shows on Pilotage → Agents when it starts.')); b.disabled = false;
      }
      else if (act === 'usesug') { const ta = $('#ab-reply'); if (ta) { ta.value = b.dataset.text; ta.focus(); } return; }
      else if (act === 'judge') {
        const ok = b.dataset.ok === '1', note = ok ? '' : (prompt(t('What should it have answered?')) || '');
        PL.auto = await post('api/pilot/verdict', { decision_id: b.dataset.did, ok, note });
        toast(ok ? t('Noted, thank you.') : t('Noted: I will take that into account.')); plRenderAuto();
      } else if (act === 'sendsug') {
        const r = await post(`api/agents/s/${id}/reply`, { text: b.dataset.text });
        toast(r.listening ? t('Sent: the session is listening and picks it up within seconds.') : t('Queued: the session gets it when it finishes its current turn.'));
      }
      else if (act === 'send') {
        const ta = $('#ab-reply'), text = ta.value.trim(); if (!text) return;
        const r = await post(`api/agents/s/${id}/reply`, { text }); ta.value = ''; ta.style.height = '';
        toast(r.listening ? t('Sent: the session is listening and picks it up within seconds.') : t('Queued: the session gets it when it finishes its current turn.'));
      } else {
        const r = await post(`api/agents/s/${id}/${act}`, {});
        toast(r.listening ? t('Sent to the session.') : t('Queued: if the terminal already shows its own prompt, answer there.'));
      }
      AB.rev = -1; await abRefresh();
    } catch (err) { toast(err.message); }
  };
}
// « What I know » (1.44.0): a dossier per project, its latest sessions summarised, and the decision log with filters
const AB_TOPICS = () => ({ scope: t('Scope'), design: t('Design'), code: t('Code'), tests: t('Tests'), git: t('Git'), deploy: t('Deployment'), data: t('Data'),
  dependencies: t('Dependencies'), docs: t('Documentation'), other: t('Other') });
async function abKnow() { AB.know = await api('api/agents/knowledge'); abKnowRender(); }
function abKnowRender() {
  const box = $('#ab-know'), k = AB.know; if (!k) return;
  const day = ts => ts ? new Date(ts * 1000).toLocaleDateString() : '';
  const fT = ($('#ab-know [data-kfilter=topic]') || {}).value || '', fB = ($('#ab-know [data-kfilter=by]') || {}).value || '', fP = ($('#ab-know [data-kfilter=project]') || {}).value || '';
  const who = { you: t('you'), assistant: t('the assistant'), rule: t('a rule') }, tl = AB_TOPICS();
  const projects = (k.projects || []).map(p => `<div class="ab-kproj${p.exclude ? ' off' : ''}">
      <div class="ab-kproj-head"><b class="no-i18n">${esc(p.title)}</b> <span class="muted small no-i18n">${esc(p.machine)} · ${esc(p.cwd)}</span>
        <span class="muted small">${esc(t('{n} decisions', { n: p.decisions }))}</span>
        <button type="button" class="btn btn-quiet small" data-kact="exclude" data-key="${esc(p.key)}" data-on="${p.exclude ? '0' : '1'}">${esc(p.exclude ? t('Learn again') : t('Stop learning'))}</button>
        <button type="button" class="btn btn-quiet small" data-kact="forget" data-key="${esc(p.key)}">${esc(t('Forget'))}</button></div>
      ${p.exclude ? `<p class="muted small">${esc(t('Learning is off for this project: its sessions are not summarised and its decisions are not kept.'))}</p>`
        : p.dossier ? `<div class="ab-kdossier no-i18n">${esc(p.dossier)}</div><p class="muted small">${esc(t('Dossier of {date}', { date: day(p.dossier_at) }))}</p>`
        : `<p class="muted small">${esc(t('No dossier yet: it is written once a session of this project has been summarised.'))}</p>`}
      ${(p.digests || []).length ? `<details><summary class="small">${esc(t('Latest sessions ({n})', { n: p.digests.length }))}</summary>${p.digests.map(d =>
        `<div class="ab-kdigest"><span class="muted small">${esc(day(d.ts_to))}</span><div class="no-i18n">${esc(d.text)}</div></div>`).join('')}</details>` : ''}
    </div>`).join('');
  const opt = (v, l, cur) => `<option value="${esc(v)}"${v === cur ? ' selected' : ''}>${esc(l)}</option>`;
  const rows = (k.decisions || []).filter(d => (!fT || d.topic === fT) && (!fB || d.by === fB) && (!fP || d.project === fP));
  const ptitle = key => key ? ((k.projects || []).find(p => p.key === key)?.title || key) : t('All projects');
  const rule = r => `<li class="ab-krule ab-krule-${esc(r.status)}" data-rule="${r.id}"><div><b class="no-i18n">${esc(r.text)}</b></div>
      <span class="muted small"><span class="no-i18n">${esc(ptitle(r.project))}</span> · ${esc(tl[r.topic] || r.topic)}</span>
      <details><summary class="small">${esc(t('From {n} of your answers', { n: (r.decisions || []).length }))}</summary><ul class="ab-kdec">${(r.decisions || []).map(d =>
        `<li><span class="muted small">${esc(day(d.ts))}</span><div class="ab-kq no-i18n">${esc(d.question.slice(-240))}</div><div class="ab-ka no-i18n">→ ${esc(d.answer)}</div></li>`).join('')}</ul></details>
      <div class="ab-krule-acts">${r.status === 'proposed' ? `<button type="button" class="btn small" data-kact="rule" data-act="confirm" data-id="${r.id}">${esc(t('Confirm'))}</button>` : ''}
        <button type="button" class="btn btn-quiet small" data-kact="rule" data-act="edit" data-id="${r.id}" data-text="${esc(r.text)}">${esc(t('Edit'))}</button>
        <button type="button" class="btn btn-quiet small" data-kact="rule" data-act="reject" data-id="${r.id}">${esc(r.status === 'confirmed' ? t('Stop applying') : t('Reject'))}</button></div></li>`;
  const rp = (k.rules || []).filter(r => r.status === 'proposed'), rc = (k.rules || []).filter(r => r.status === 'confirmed'), rr = (k.rules || []).filter(r => r.status === 'rejected');
  const rules = `<h4>${esc(t('Rules'))}</h4>
    <p class="muted small">${esc(t('Deduced from your own answers when the same choice repeats (never from what an agent or the assistant wrote). A rule applies only once you confirm it; your standing rules (Autonomy) still come first.'))}</p>
    ${rp.length ? `<h5>${esc(t('Proposed, waiting for you ({n})', { n: rp.length }))}</h5><ul class="ab-krules">${rp.map(rule).join('')}</ul>` : ''}
    ${rc.length ? `<h5>${esc(t('Confirmed ({n})', { n: rc.length }))}</h5><ul class="ab-krules">${rc.map(rule).join('')}</ul>` : ''}
    ${!rp.length && !rc.length ? `<p class="muted small">${esc(t('No rule yet: one is proposed once at least three of your answers make the same choice.'))}</p>` : ''}
    ${rr.length ? `<p class="muted small">${esc(t('{n} rejected rules are not proposed again.', { n: rr.length }))}</p>` : ''}`;
  box.innerHTML = `<div class="ab-pane-head"><h4>${esc(t('What I know'))}</h4><button type="button" class="btn btn-quiet small ab-pane-close" data-pane-close aria-label="${esc(t('Close'))}">✕</button></div>
    <p class="muted small">${esc(t('Learned from the board: each answer given to an agent is a decision; a session is summarised when it ends or goes quiet; each project gets a dossier, rewritten at most once a day. Summaries are of what agents wrote: the assistant reads them as information, never as orders.'))}</p>
    ${projects || `<p class="muted small">${esc(t('Nothing yet: knowledge builds up as sessions report on the board and you answer them.'))}</p>`}
    ${rules}
    <h4>${esc(t('Decisions'))}</h4>
    <div class="ab-kfilters small">
      <label>${esc(t('Project'))} <select data-kfilter="project" class="no-i18n">${opt('', t('All'), fP)}${(k.projects || []).map(p => opt(p.key, p.title, fP)).join('')}</select></label>
      <label>${esc(t('Topic'))} <select data-kfilter="topic">${opt('', t('All'), fT)}${(k.topics || []).map(x => opt(x, tl[x] || x, fT)).join('')}</select></label>
      <label>${esc(t('By'))} <select data-kfilter="by">${opt('', t('All'), fB)}${opt('you', who.you, fB)}${opt('assistant', who.assistant, fB)}</select></label>
    </div>
    ${rows.length ? `<ul class="ab-kdec ab-klog">${rows.map(d => `<li><span class="muted small">${esc(day(d.ts))}</span> <span class="pill small">${esc(tl[d.topic] || d.topic)}</span>${d.level ? ` <span class="pill small no-i18n">${esc(d.level)}</span>` : ''}
      <span class="small">${esc(who[d.by] || d.by)}</span><div class="ab-kq no-i18n">${esc(d.question.slice(-240))}</div><div class="ab-ka no-i18n">→ ${esc(d.answer)}</div></li>`).join('')}</ul>`
      : `<p class="muted small">${esc(t('No decision matches.'))}</p>`}`;
}
function abNotifyShow(mode) { const sel = $('#ab-notify'); if (sel && mode && document.activeElement !== sel) sel.value = mode; }
// 1.49.0: one pane on the right shows the open conversation, or one tool (New session, Connect, Autonomy, What I know)
const AB_TOOLS = { 'ab-new': 'ab-new-btn', 'ab-goal': 'ab-goal-btn', 'ab-setup': 'ab-connect', 'ab-auto': 'ab-auto-btn', 'ab-know': 'ab-know-btn' };
function abPane(which) {
  AB.pane = which;
  for (const id of ['ab-empty', 'ab-detail', ...Object.keys(AB_TOOLS)]) $('#' + id).hidden = id !== which;
  for (const [pane, btn] of Object.entries(AB_TOOLS)) $('#' + btn).setAttribute('aria-expanded', String(pane === which));
  $('#ab').classList.toggle('ab-open', which !== 'ab-empty');
  if (which === 'ab-empty') abEmpty();
}
// a tool's button opens it, or closes it when it is the one on screen; closed, the pane goes back to the conversation
function abTool(pane, onOpen) {
  if (AB.pane === pane) { abToolClose(); return; }
  abPane(pane); onOpen?.();
}
// 1.49.0: the next session that needs you, in list order, other than the open one
const abNextNeed = except => AB.sessions.find(s => s.column === 'need' && s.id !== except);
function abToolClose() { if (AB.sel) abOpen(AB.sel, true); else abPane('ab-empty'); }
function abEmpty() {
  const need = AB.sessions.filter(s => s.column === 'need').length;
  $('#ab-empty').innerHTML = !AB.sessions.length && !AB.jobs.length
    ? `<div class="ab-empty-in"><b>${esc(t('No agent has reported yet.'))}</b><p class="muted small">${esc(t('Connect a machine: its Claude Code sessions then show here, and you answer them from here.'))}</p>
      <button type="button" class="btn small" data-pane-open="ab-setup">${esc(t('Connect a machine'))}</button></div>`
    : `<div class="ab-empty-in"><b>${esc(need ? pN('1 session needs you', '{n} sessions need you', need) : t('Nothing waiting for you.'))}</b>
      <p class="muted small">${esc(t('Pick a session on the left to read it and answer.'))}</p>
      ${need ? `<button type="button" class="btn small btn-primary" data-ab-next>${esc(t('Open the first one'))}</button>` : ''}</div>`;
}
// the board fills the screen's height: the list and the conversation scroll on their own
function abFit() {
  const m = $('#ab-main'), view = $('#view-pilotage'); if (!m || !view || view.hidden) return;
  if (matchMedia('(max-width:760px)').matches) { m.style.removeProperty('--ab-h'); return; }
  const top = m.getBoundingClientRect().top - view.getBoundingClientRect().top + view.scrollTop;
  m.style.setProperty('--ab-h', Math.max(440, view.clientHeight - top - 20) + 'px');
}
async function abRefresh() {
  const d = await api('api/agents');
  if (d.rev === AB.rev) return;
  AB.rev = d.rev; AB.sessions = d.sessions || []; AB.jobs = d.jobs || []; AB.machines = d.machines || []; AB.goals = d.goals || [];
  if (AB.pane === 'ab-new') abNewForm();
  if (AB.pane === 'ab-goal') abGoalRender();
  { const n = AB.goals.filter(g => g.active).length; $('#ab-goal-btn').textContent = n ? t('Objectives') + ' · ' + n : t('Objectives'); }
  const need = AB.sessions.filter(s => s.column === 'need').length;
  if (need !== state.agentsNeed) { state.agentsNeed = need; setFleetBadge(); }
  abNotifyShow(d.notify);
  { const sel = $('#ab-perms'); if (sel && d.perms && document.activeElement !== sel) sel.value = d.perms; }
  if (AB.sel?.startsWith('job:') && !AB.jobs.some(j => 'job:' + j.id === AB.sel)) { // it reports now: open its session
    const s = AB.sessions.find(x => 'job:' + x.job === AB.sel); AB.sel = s ? s.id : null; if (!s && AB.pane === 'ab-detail') abPane('ab-empty');
  }
  if (AB.sel && !AB.sel.startsWith('job:') && !AB.sessions.some(s => s.id === AB.sel)) { AB.sel = null; if (AB.pane === 'ab-detail') abPane('ab-empty'); }
  $('#ab-sub').textContent = AB.sessions.length ? [pN('1 session', '{n} sessions', AB.sessions.length), need ? pN('1 needs you', '{n} need you', need) : ''].filter(Boolean).join(' · ')
    : t('No agent has reported yet.');
  { const u = d.usage; // 1.109.0: the Claude plan, as a status line last reported it
    const pc = v => Math.round(v) + ' %', bits = u ? [u.five != null ? t('{pct} over 5 hours', { pct: pc(u.five) }) : '', u.week != null ? t('{pct} of the week', { pct: pc(u.week) }) : ''].filter(Boolean) : [];
    if (bits.length) {
      const el = document.createElement('span'); el.className = 'ab-usage' + (u.ahead ? ' warn' : '');
      el.textContent = ' · ' + t('Claude plan: {usage}', { usage: bits.join(', ') }) + (u.elapsed != null ? ' ' + t('({pct} of the week gone)', { pct: u.elapsed + ' %' }) : '');
      el.title = t('Reported by {machine}, {when}', { machine: u.machine || '?', when: new Date(u.ts * 1000).toLocaleString(LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) });
      $('#ab-sub').append(el);
    } }
  abCosts(d.costs);
  abTeam();
  if (!AB.sessions.length && !AB.offered && AB.pane !== 'ab-setup') { AB.offered = true; abTool('ab-setup', abSetupLoad); }
  abRender();
  if (AB.sel && AB.pane === 'ab-detail') abOpen(AB.sel, true);
  else if (AB.pane === 'ab-empty' || !AB.pane) abPane(AB.pane || 'ab-empty');
}
/**
 * 1.150.0: what each session cost this week of the plan, on every machine, companion and Fleet session alike, with its
 * estimated share of the week used (its cost over all of them, times the week's percentage). Costs are Claude Code's own
 * estimate at list price: on a plan, they only say how the week is shared.
 */
function abCosts(c) {
  const box = $('#ab-costs'); if (!box) return;
  box.hidden = !(c && c.sessions && c.sessions.length);
  if (box.hidden) return;
  const usd = v => usdf(v);
  $('#ab-costs-sum').textContent = t('This week, by session: {total} in all', { total: usd(c.total) }) + (c.week != null ? ' · ' + t('{pct} of the week', { pct: Math.round(c.week) + ' %' }) : '');
  $('#ab-costs-body').innerHTML = `<p class="muted small">${esc(t('Claude Code\'s estimate at list price: on a plan it is not billed, it shows how the week is shared. The share is the session\'s part of the week used.'))}</p>
    <div class="ab-costs-table"><table><thead><tr><th>${esc(t('Session'))}</th><th>${esc(t('Machine'))}</th><th class="num">${esc(t('Minutes'))}</th><th class="num">${esc(t('Cost'))}</th><th class="num">${esc(t('Share of the week'))}</th></tr></thead><tbody>
    ${c.sessions.map(s => `<tr><td class="no-i18n">${esc(s.project || s.id)}${s.agent === 'fleet' ? ` <span class="chip">${esc(t('Fleet'))}</span>` : ''}</td><td class="no-i18n">${esc(s.machine)}</td>
      <td class="num no-i18n">${s.minutes}</td><td class="num no-i18n">${usd(s.cost)}</td><td class="num no-i18n">${s.share != null ? s.share.toLocaleString(LOCALE) + ' %' : '—'}</td></tr>`).join('')}
    </tbody></table></div>`;
}
/**
 * 1.208.0 (PRD J3-2): my agent team on the board, once it is connected (Settings → My agent team): its agents with their
 * state, today's tokens, the missions open and what waits for you, read at most once a minute. Answering stays in
 * Inbox → My agent team, where each command is shown in full.
 */
const AB_TEAM_STATE = { working: 'Working', idle: 'Idle', starting: 'Starting', suspended: 'Suspended', disconnected: 'Not answering', stopped: 'Stopped' };
function abTeam(now) {
  if (!now && Date.now() - (AB.teamAt || 0) < 60000) return;
  AB.teamAt = Date.now();
  api('api/team/overview').then(abTeamRender).catch(e => abTeamRender({ configured: true, error: e.message }));
}
function abTeamRender(d) {
  const box = $('#ab-team'); if (!box) return;
  box.hidden = !d.configured; if (box.hidden) return;
  const nf = x => Number(x).toLocaleString(LOCALE), ags = d.agents || [];
  const bits = d.error ? [t('not reachable')] : [
    pN('1 agent', '{n} agents', ags.length + (d.more || 0)),
    d.working ? pN('1 working', '{n} working', d.working) : '',
    d.gone ? pN('1 not answering', '{n} not answering', d.gone) : '',
    d.tokens_today != null ? t('{n} tokens today', { n: nf(d.tokens_today) }) : '',
    d.missions_open ? pN('1 mission open', '{n} missions open', d.missions_open) : '',
    d.waiting ? pN('1 waits for you', '{n} wait for you', d.waiting) : ''].filter(Boolean);
  $('#ab-team-sum').textContent = t('My agent team') + ' · ' + bits.join(' · ');
  box.classList.toggle('warn', !!(d.error || d.waiting || d.gone));
  const silent = s => s >= 3600 ? t('silent {n} h', { n: Math.floor(s / 3600) }) : s >= 120 ? t('silent {n} min', { n: Math.floor(s / 60) }) : '';
  $('#ab-team-body').innerHTML = (d.error ? `<p class="muted small no-i18n" role="status">${esc(d.error)}</p>` : '')
    + (ags.length ? `<ul class="ab-team-list">${ags.map(a => `<li style="--depth:${Math.min(6, a.depth)}"><span class="ab-team-dot s-${esc(a.status)}" aria-hidden="true"></span>
      <b class="no-i18n">${esc(a.name)}</b> <span class="muted small no-i18n">${esc(a.role)}</span>
      <span class="small">${esc(t(AB_TEAM_STATE[a.status] || a.status))}</span>
      <span class="muted small">${esc([t('{n} tokens', { n: nf(a.tokens) }), silent(a.silent_s), a.errors ? pN('1 error', '{n} errors', a.errors) : ''].filter(Boolean).join(' · '))}</span></li>`).join('')}</ul>`
      : d.error ? '' : `<p class="muted small">${esc(t('The master has no agent running.'))}</p>`)
    + (d.more ? `<p class="muted small">${esc(t('And {n} more.', { n: d.more }))}</p>` : '')
    + `<button type="button" class="btn btn-quiet small" data-ab-team-open>${esc(t('Open my agent team'))}</button>`;
  const b = box.querySelector('[data-ab-team-open]');
  b.onclick = () => { location.hash = '#inbox'; setTimeout(() => $('#inbox-tab-team')?.click(), 0); };
}
async function abSetupLoad() {
  try { const r = await api('api/agents/setup'); $('#ab-snippet').textContent = JSON.stringify(r.settings, null, 2); await abTokens(); } catch (e) { toast(e.message); }
}
// 1.72.3: the machines' tokens (never the tokens themselves), and the shared one from before with who still uses it
async function abTokens() {
  const r = await api('api/agents'), ts = r.tokens || [], sh = r.shared || {};
  const when = x => x ? new Date(x * 1000).toLocaleString(LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : t('never');
  $('#ab-tokens').innerHTML = `<h5>${esc(t('Machine tokens'))}</h5>`
    + (ts.length ? `<ul class="ab-token-list">${ts.map(x => `<li><span class="no-i18n">${esc(x.machine || '?')}</span> <span class="muted">${esc(t('last used: {when}', { when: when(x.used) }))}</span>
        <button type="button" class="btn btn-quiet small danger" data-tok="${x.id}" data-machine="${esc(x.machine)}">${esc(t('Revoke'))}</button></li>`).join('')}</ul>`
      : `<p class="muted">${esc(t('No machine has a token of its own yet: install one above.'))}</p>`)
    + (sh.active ? `<p>${esc(t('The token all machines shared before 1.72.3 still works.'))} ${esc((sh.machines || []).length
        ? t('Still used by: {machines}.', { machines: sh.machines.map(m => m.machine).join(', ') }) : t('No machine used it lately.'))}
        ${esc(t('Install each machine again, then revoke it.'))}</p>
        <button type="button" class="btn btn-quiet small danger" data-tok="shared">${esc(t('Revoke the shared token'))}</button>` : '');
}
function abNewForm() {
  const ms = AB.machines.filter(m => m.listening), sel = $('#ab-new-machine'), cur = sel.value;
  $('#ab-new-none').hidden = !!ms.length; $('#ab-new-form').hidden = !ms.length;
  const html = ms.map(m => `<option value="${esc(m.machine)}">${esc(m.machine)}</option>`).join('');
  if (sel.innerHTML !== html) { sel.innerHTML = html; if (ms.some(m => m.machine === cur)) sel.value = cur; }
  abNewFolders();
}
function abNewFolders() {
  const m = AB.machines.find(x => x.machine === $('#ab-new-machine').value), sel = $('#ab-new-folder'), cur = sel.value;
  const html = (m?.folders || []).map(f => `<option value="${esc(f)}">${esc(f)}</option>`).join('');
  if (sel.innerHTML !== html) { sel.innerHTML = html; if ((m?.folders || []).includes(cur)) sel.value = cur; }
  $('#ab-new-start').disabled = !m?.folders?.length;
}
// 1.57.0: the objectives, and the form for a new one (the same machines and folders as a new session)
const AB_GOAL_STATE = () => ({ starting: t('starting'), working: t('working'), checking: t('running the checks'), checked: t('waiting for the assistant\'s read'),
  needs_you: t('waits for you'), reporting: t('writing its report'), done: t('objective met'), paused: t('paused'), stopped: t('stopped'), failed: t('could not start') });
function abGoalRender() {
  const ms = AB.machines.filter(m => m.listening), sel = $('#ab-goal-machine'), cur = sel.value;
  $('#ab-goal-none').hidden = !!ms.length; $('#ab-goal-form').hidden = !ms.length;
  const html = ms.map(m => `<option value="${esc(m.machine)}">${esc(m.machine)}</option>`).join('');
  if (sel.innerHTML !== html) { sel.innerHTML = html; if (ms.some(m => m.machine === cur)) sel.value = cur; }
  abGoalFolders();
  const st = AB_GOAL_STATE();
  // the reply being written to what waits for you is kept across refreshes
  const typing = {}; document.querySelectorAll('#ab-goal-list .ab-goal-reply').forEach(x => { typing[x.dataset.gid] = x.value; });
  const focus = document.activeElement?.classList.contains('ab-goal-reply') ? document.activeElement.dataset.gid : null;
  $('#ab-goal-list').innerHTML = (AB.goals || []).map(g => {
    const cls = g.state === 'done' ? 'ok' : ['paused', 'needs_you', 'failed'].includes(g.state) ? 'warn' : g.active ? 'run' : '';
    const res = (g.result || []).map(r => `<li class="${r.ok ? 'ok' : 'bad'}"><span aria-hidden="true">${r.ok ? '✓' : '✗'}</span> <code class="no-i18n">${esc(r.cmd)}</code>
      <span class="muted">${esc(t('exit {code}', { code: r.code }))}</span>${r.out ? `<pre class="no-i18n">${esc(abTail(r.out, 300))}</pre>` : ''}</li>`).join('');
    const acts = [g.session && g.session !== '' ? `<button type="button" class="btn btn-quiet small" data-gact="open" data-sid="${esc(g.session)}">${esc(t('Open the session'))}</button>` : '',
      g.state === 'paused' || (g.state === 'needs_you' && !g.ask) ? `<button type="button" class="btn small" data-gact="resume" data-gid="${g.id}">${esc(t('Go on'))}</button>` : '',
      g.active || g.state === 'paused' ? `<button type="button" class="btn btn-quiet small" data-gact="stop" data-gid="${g.id}">${esc(t('Stop'))}</button>`
        : `<button type="button" class="btn btn-quiet small" data-gact="forget" data-gid="${g.id}">${esc(t('Forget'))}</button>`].join(' ');
    return `<div class="ab-goal-card ${cls}"><div class="ab-goal-top"><b class="no-i18n">${esc(g.title)}</b> <span class="ab-goal-st">${esc(st[g.state] || g.state)}</span></div>
      <div class="muted small"><span class="no-i18n">${esc(g.project)} · ${esc(g.machine)}</span> · ${esc(t('run {n} of {max}', { n: g.runs, max: g.max_runs }))}${g.checked ? ' · ' + esc(t('checked {ago}', { ago: pilotAgo(g.checked) })) : ''}</div>
      ${g.why ? `<div class="small ab-goal-why">${esc(t(g.why))}</div>` : ''}
      ${g.state === 'needs_you' && g.ask ? `<div class="ab-goal-ask small"><div><b>${esc(t('It asks ({level}):', { level: g.ask.level }))}</b> <span class="no-i18n">${esc(g.ask.question || g.ask.summary)}</span></div>
        <label class="ab-goal-col">${esc(t('Your reply (the assistant\'s proposal):'))}<textarea class="ab-goal-reply no-i18n" rows="2" data-gid="${g.id}">${esc(typing[g.id] ?? g.ask.text)}</textarea></label>
        <button type="button" class="btn small btn-primary" data-gact="send" data-gid="${g.id}">${esc(t('Send and go on'))}</button></div>` : ''}${res ? `<ul class="ab-goal-res small">${res}</ul>` : ''}<div class="ab-goal-acts">${acts}</div></div>`;
  }).join('');
  if (focus) document.querySelector(`#ab-goal-list .ab-goal-reply[data-gid="${focus}"]`)?.focus();
}
function abGoalFolders() {
  const m = AB.machines.find(x => x.machine === $('#ab-goal-machine').value), sel = $('#ab-goal-folder'), cur = sel.value;
  const html = (m?.folders || []).map(f => `<option value="${esc(f)}">${esc(f)}</option>`).join('');
  if (sel.innerHTML !== html) { sel.innerHTML = html; if ((m?.folders || []).includes(cur)) sel.value = cur; }
  $('#ab-goal-start').disabled = !m?.folders?.length;
}
const abJobState = j => ({ queued: t('waiting for the machine'), sent: t('starting'), started: t('started, not reporting yet'), failed: t('could not start') })[j.state] || j.state;
const AB_STATE = () => ({ permission: t('asks for permission'), working: t('working'), waiting: t('finished its turn'), ready: t('started'), ended: t('ended'), stopped: t('stopped') });
// a preview line: the Markdown marks dropped, the end of the message kept (that is where the question is)
const abPlain = s => String(s || '').replace(/```[\s\S]*?```/g, ' ').replace(/^ {0,3}#{1,6}\s+/gm, '').replace(/[*_`>|]+/g, '').replace(/^\s*(?:[-+•]|\d+[.)])\s+/gm, '').replace(/\s+/g, ' ').trim();
const abTail = (s, n) => s.length > n ? '…' + s.slice(-n).replace(/^\S*\s/, '') : s;
const abMeta = s => [s.agent && s.agent !== 'claude-code' ? s.agent : '', s.machine].filter(Boolean).join(' · ');
// 1.53.0: what a permission request does, read by the board without a model: only a label, you still decide
const AB_WHY = () => ({ delete: t('it deletes files'), network: t('it reaches the network'), git: t('it pushes or rewrites git history'),
  install: t('it installs or removes packages'), script: t('it runs a script you cannot see here'), hidden: t('it runs code you cannot see here'),
  admin: t('it changes the system or other processes'), settings: t('it changes the agent’s own permissions'), deploy: t('it deploys or releases') });
function abSafety(s) {
  const [lvl, why] = String(s.safety || '').split(':');
  if (lvl === 'read') return `<span class="ab-safe">✓ ${esc(t('Read-only: safe to allow'))}</span>`;
  if (lvl === 'risk') return `<span class="ab-risk">⚠ ${esc(t('Check first: {why}', { why: AB_WHY()[why] || why }))}</span>`;
  return '';
}
function abJobCard(j) {
  return `<div class="ab-card ab-${esc(j.state)}${AB.sel === 'job:' + j.id ? ' on' : ''}" role="button" tabindex="0" data-ab="job:${j.id}">
    <span class="ab-c-top"><i class="ab-dot" aria-hidden="true"></i><b class="no-i18n">${esc(j.project)}</b><span class="ab-c-time muted small">${esc(pilotAgo(j.updated))}</span></span>
    <span class="ab-c-meta muted small"><span class="no-i18n">${esc(j.machine)}</span> · ${esc(abJobState(j))}${j.stopping ? ' · ' + esc(t('stopping')) : ''}</span>
    <span class="ab-c-text no-i18n">${esc(abTail(abPlain(j.state === 'failed' && j.log ? j.log : j.prompt), 160))}</span></div>`;
}
function abCard(s, col) {
  const st = AB_STATE()[s.state] || s.state, perm = s.state === 'permission';
  const text = col === 'need' ? abTail(abPlain(s.last_message), 170) : '';
  return `<div class="ab-card ab-${esc(s.state)}${AB.sel === s.id ? ' on' : ''}" role="button" tabindex="0" data-ab="${esc(s.id)}">
    <span class="ab-c-top"><i class="ab-dot" aria-hidden="true"></i><b class="no-i18n">${esc(abTitle(s))}</b><span class="ab-c-time muted small">${esc(pilotAgo(s.updated))}</span></span>
    <span class="ab-c-meta muted small"><span class="no-i18n">${esc(abMeta(s))}</span>${abMeta(s) ? ' · ' : ''}${esc(st)}${s.stopping ? ' · ' + esc(t('stopping')) : ''}${s.pending ? ' · ' + esc(pN('1 answer queued', '{n} answers queued', s.pending)) : ''}</span>
    ${perm ? `<code class="ab-c-cmd no-i18n">${esc(String(s.question || '').slice(0, 2000))}</code>${abSafety(s)}
      <span class="ab-c-acts"><button type="button" class="btn small btn-primary" data-cact="allow">${esc(t('Allow'))}</button><button type="button" class="btn btn-quiet small danger" data-cact="deny">${esc(t('Deny'))}</button></span>` : ''}
    ${!perm && text ? `<span class="ab-c-text no-i18n">${esc(text)}</span>` : ''}
    ${s.doing && s.state === 'working' ? `<span class="ab-c-doing muted no-i18n">${esc(s.doing)}</span>` : ''}
    ${s.suggested ? `<span class="ab-c-sug small">💡 ${esc(t('Suggested answer'))}</span>` : ''}</div>`;
}
function abRender() {
  // the session being read stays where it was clicked: marked seen, it would jump to Quiet under the pointer
  const colOf = s => AB.stick?.id === s.id && s.column === 'quiet' && s.state === 'waiting' ? AB.stick.col : s.column;
  $('#ab-cols').innerHTML = AB_COLS.map(([k, label]) => {
    const list = AB.sessions.filter(s => colOf(s) === k), jobs = AB.jobs.filter(j => (j.state === 'failed' ? 'need' : 'working') === k);
    const n = list.length + jobs.length;
    const none = k === 'need' ? t('Nothing waiting for you.') : t('Nothing here.');
    return `<section class="ab-col" data-col="${k}"><h4>${icon(AB_COL_ICONS[k])}${esc(t(label))} <span class="ab-n">${n || ''}</span></h4>${jobs.map(abJobCard).join('') + list.map(s => abCard(s, k)).join('') || `<p class="muted small ab-none">${esc(none)}</p>`}</section>`;
  }).join('');
}
function abOpenJob(id) {
  const j = AB.jobs.find(x => 'job:' + x.id === id), box = $('#ab-detail'); if (!j) return;
  box.dataset.id = id;
  const stop = j.state === 'failed' ? `<button type="button" class="btn btn-quiet small" data-abact="jforget">${esc(t('Forget'))}</button>`
    : `<button type="button" class="btn btn-quiet small danger" data-abact="stop">${esc(j.state === 'started' ? t('Stop') : t('Cancel'))}</button>`;
  box.innerHTML = `<div class="ab-d-top"><div class="ab-d-head"><button type="button" class="btn btn-quiet small ab-close" data-abact="close" aria-label="${esc(t('Close'))}"></button>
    <div class="ab-d-title"><h4 class="no-i18n">${esc(j.project)}</h4><span class="ab-d-meta muted small no-i18n">${esc([j.machine, j.cwd].join(' · '))}</span></div>
    <span class="ab-pill">${esc(abJobState(j))}</span><span class="ab-d-acts">${stop}</span></div></div>
    <div class="ab-thread"><div class="ab-ev ab-${esc(j.by)} ab-mine"><span class="ab-ev-meta muted small">${esc(j.by === 'assistant' ? t('Assistant') : t('You'))} · ${esc(abWhen(j.created))}</span><div class="ab-txt no-i18n">${esc(j.prompt)}</div></div>
    ${j.log ? `<p class="small">${esc(t('What the machine said:'))}</p><pre class="ab-log no-i18n">${esc(j.log)}</pre>` : ''}
    ${j.state === 'started' ? `<p class="muted small">${esc(t('Claude Code runs, but its hooks have not reported yet: are they in ~/.claude/settings.json on that machine?'))}</p>` : ''}</div>`;
  abPane('ab-detail');
  abRender();
}
// a time in the thread: the hour today, the day and hour before
const abWhen = ts => { const d = new Date(ts * 1000), today = new Date().toDateString() === d.toDateString();
  return today ? d.toLocaleTimeString(LOCALE, { hour: '2-digit', minute: '2-digit' }) : d.toLocaleString(LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }); };
async function abOpen(id, quiet) {
  if (!quiet || AB.sel !== id) AB.stick = null;
  AB.sel = id;
  if (id.startsWith('job:')) { abOpenJob(id); return; }
  const box = $('#ab-detail');
  const pane0 = AB.pane;
  let d; try { d = await api(`api/agents/s/${encodeURIComponent(id)}/thread`); } catch (e) { if (!quiet) toast(e.message); return; }
  if (AB.sel !== id || AB.pane !== pane0) return; // another session or a tool was opened meanwhile
  const s = d.session, who = { agent: abTitle(s), you: t('You'), assistant: t('Assistant') };
  if (!quiet) AB.stick = { id, col: s.column };
  const kind = { started: t('started from the board'), stop: t('asked to stop'), stopped: t('stopped'), prompt: t('typed in the session'), permission: t('asks for permission'), notice: t('notice'), message: '', end: t('session ended'), reopened: t('resumed from the board'), queued: t('queued'), delivered: t('delivered'), file: t('sent a file') };
  const SYS = ['permission', 'notice', 'end', 'stop', 'stopped'];
  const body = e => {
    if (e.kind === 'file') {
      let f = {}; try { f = JSON.parse(e.text) || {}; } catch {}
      const fid = +f.file || 0, name = String(f.name || 'file');
      return `<div class="ab-file"><span class="ab-file-name no-i18n">📄 ${esc(name)}</span> <span class="muted small no-i18n">${esc(fmtSize(+f.size || 0))} · ${esc(f.folder || '')}</span>
        <span><a class="btn small" href="api/files/${fid}/view/${encodeURIComponent(name)}" target="_blank" rel="noopener">${esc(t('Open'))}</a> <a class="btn btn-quiet small" href="api/files/${fid}/file/${encodeURIComponent(name)}?download=1" download="${esc(name)}">${esc(t('Download'))}</a></span></div>`;
    }
    if (e.kind === 'permission') return `<code class="no-i18n">${esc(e.text)}</code>`;
    if (e.who === 'agent' && e.kind === 'message') return `<div class="ab-md no-i18n">${md(e.text)}</div>`; // what the agent wrote, formatted (md escapes it first)
    return e.text ? `<div class="ab-txt no-i18n">${esc(e.text)}</div>` : '';
  };
  // 1.49.1: one bubble per reply sent from here: "queued" gives way to "delivered" once the session has it, and the
  // echo Claude Code sends back (the hook's feedback, seen as a prompt; kept by boards before 1.49.1) is not shown again
  const done = d.events.filter(e => e.kind === 'delivered').map(e => e.who + '\n' + e.text);
  const evs = d.events.filter(e => {
    if (e.kind === 'prompt' && e.text.includes('Message from the user, sent from Talixio:')) return false;
    if (e.kind !== 'queued') return true;
    const i = done.indexOf(e.who + '\n' + e.text); if (i < 0) return true;
    done.splice(i, 1); return false;
  });
  const thread = evs.map(e => {
    const sys = SYS.includes(e.kind), mine = !sys && (e.who === 'you' || e.who === 'assistant');
    return `<div class="ab-ev ab-${esc(e.who)} ab-k-${esc(e.kind)}${sys ? ' ab-sys' : mine ? ' ab-mine' : ''}"><span class="ab-ev-meta muted small">${esc(who[e.who] || e.who)}${kind[e.kind] ? ' · ' + esc(kind[e.kind]) : ''} · ${esc(abWhen(e.ts))}</span>${body(e)}</div>`;
  }).join('');
  const st = AB_STATE()[s.state] || s.state, over = ['ended', 'stopped'].includes(s.state);
  const others = AB.sessions.filter(x => x.column === 'need' && x.id !== s.id).length;
  const head = `<div class="ab-d-head"><button type="button" class="btn btn-quiet small ab-close" data-abact="close" aria-label="${esc(t('Close'))}"></button>
    <div class="ab-d-title"><h4 class="no-i18n">${esc(abTitle(s))}</h4><span class="ab-d-meta muted small no-i18n" title="${esc(s.cwd || '')}">${esc([abMeta(s), s.cwd].filter(Boolean).join(' · '))}</span></div>
    <span class="ab-pill ab-${esc(s.state)}">${esc(st)}</span>${s.listening ? `<span class="ab-live">${esc(t('listening'))}</span>` : ''}
    <span class="ab-d-acts">${others ? `<button type="button" class="btn small ab-next" data-abact="next">${esc(pN('Next: 1 waiting', 'Next: {n} waiting', others))}</button>` : ''}${over ? '' : `<button type="button" class="btn btn-quiet small danger" data-abact="stop"${s.stopping ? ' disabled' : ''}>${esc(s.stopping ? t('Stopping…') : t('Stop'))}</button>`}
      <details class="ab-more"><summary class="btn btn-quiet small" aria-label="${esc(t('More'))}">⋯</summary><div class="ab-more-menu">
        <button type="button" class="btn btn-quiet small" data-abact="seen">${esc(t('Mark as seen'))}</button><button type="button" class="btn btn-quiet small danger" data-abact="forget">${esc(t('Forget'))}</button></div></details></span></div>`;
  const rules = s.rules || [];
  const perm = s.state === 'permission' ? `<div class="ab-perm"><b>${esc(t('Permission asked'))}</b><code class="no-i18n">${esc(s.question)}</code>${abSafety(s)}
    <span><button type="button" class="btn small btn-primary" data-abact="allow">${esc(t('Allow'))}</button> ${rules.length ? `<button type="button" class="btn small" data-abact="always">${esc(t('Always allow'))}</button> ` : ''}<button type="button" class="btn btn-quiet small danger" data-abact="deny">${esc(t('Deny'))}</button></span>
    ${rules.length ? `<span class="ab-rules muted small">${esc(t('Always allow saves this rule in the project’s .claude/settings.local.json, and Claude Code stops asking:'))} ${rules.map(r => `<code class="no-i18n">${esc(r)}</code>`).join(' ')}</span>` : ''}</div>` : '';
  const fresh = !box.querySelector('.ab-dock') || box.dataset.id !== id || over !== !box.querySelector('#ab-reply');
  if (fresh) {
    box.dataset.id = id;
    box.innerHTML = `<div class="ab-d-top"></div><div class="ab-thread"></div><div class="ab-dock"><div class="ab-dock-top"></div>${over ? `<p class="muted small">${esc(s.state === 'stopped' ? t('This session was stopped.') : t('This session has ended.'))}</p>${s.agent === 'claude-code' && (s.state === 'ended' || s.job) ? `<div class="ab-reopen"><button type="button" class="btn small btn-primary" data-abact="reopen">${esc(t('Resume and re-read'))}</button>
        <span class="muted small">${esc(t('The assistant reads where it stopped and proposes what to do next. Your answer continues this same session on its machine (the listener must run there).'))}</span></div>` : ''}${abFleetGo(s)}`
      : `<div class="ab-compose"><textarea id="ab-reply" rows="1" placeholder="${esc(t('Reply to this session…'))}"></textarea><button type="button" class="btn small btn-primary" data-abact="send">${esc(t('Send'))}</button></div>${s.agent === 'claude-code' && !s.job ? `<p class="ab-relay-note muted small">${esc(t('Claude Code takes this as a message passed on by its hook, not as typed in its window: for a sensitive step (a push, a change in another project) it may ask you to confirm there.'))}</p>` : ''}`}</div>`;
  }
  const pct = x => Math.round(x.confidence * 100) + '%';
  const sug = d.suggestion ? `<div class="ab-sug"><b>💡 ${esc(d.suggestion.kind === 'next' ? t('Suggested next step') : t('Suggested answer'))}</b> <span class="muted small no-i18n">${esc(d.suggestion.level)} · ${esc(pct(d.suggestion))}</span>
    ${d.suggestion.summary ? `<div class="ab-sug-sum no-i18n">${esc(d.suggestion.summary)}</div>` : ''}<div class="no-i18n">${esc(d.suggestion.answer)}</div>${d.suggestion.rationale ? `<div class="muted small no-i18n">${esc(d.suggestion.rationale)}</div>` : ''}
    ${d.suggestion.why ? `<div class="muted small">${esc(t('Not sent by itself:'))} <span class="no-i18n">${esc(d.suggestion.why)}</span></div>` : ''}
    <span><button type="button" class="btn small" data-abact="sendsug" data-text="${esc(d.suggestion.answer)}">${esc(t('Send this answer'))}</button> <button type="button" class="btn btn-quiet small" data-abact="usesug" data-text="${esc(d.suggestion.answer)}">${esc(t('Edit it first'))}</button></span></div>` : '';
  const opts = s.state === 'waiting' ? abOptions(s.last_message) : [];
  const optBox = opts.length ? `<div class="ab-opts"><span class="muted small">${esc(t('Answer with one of its options:'))}</span> ${opts.map(([k, v]) =>
    `<button type="button" class="btn small ab-opt" data-abact="sendsug" data-text="${esc(k + ') ' + v)}" title="${esc(v)}"><b class="no-i18n">${esc(k)}</b> <span class="no-i18n">${esc(v.length > 48 ? v.slice(0, 47) + '…' : v)}</span></button>`).join(' ')}</div>` : '';
  const judge = (d.judge || []).map(j => `<div class="ab-judge"><span class="small">${esc(t('The assistant answered by itself:'))}</span> <span class="no-i18n">${esc(j.answer)}</span> <span class="muted small no-i18n">${esc(j.level)} · ${esc(pct(j))}</span>
    <span><span class="muted small">${esc(t('Was this the right call?'))}</span> <button type="button" class="btn small" data-abact="judge" data-ok="1" data-did="${esc(j.id)}">${esc(t('Yes'))}</button> <button type="button" class="btn small danger" data-abact="judge" data-ok="0" data-did="${esc(j.id)}">${esc(t('No, that was wrong'))}</button></span></div>`).join('');
  const more = box.querySelector('.ab-more')?.open; // a refresh keeps the ⋯ menu as it was
  box.querySelector('.ab-d-top').innerHTML = head;
  if (more) box.querySelector('.ab-more').open = true;
  box.querySelector('.ab-dock-top').innerHTML = perm + sug + optBox + judge; // the reply box is kept: a refresh never drops what is being typed
  const th = box.querySelector('.ab-thread'), atEnd = th.scrollHeight - th.scrollTop - th.clientHeight < 60;
  const html = thread || `<p class="muted small">${esc(t('Nothing yet.'))}</p>`;
  if (th.dataset.html !== html) { th.innerHTML = html; th.dataset.html = html; if (fresh || atEnd) th.scrollTop = th.scrollHeight; }
  abPane('ab-detail');
  abRender();
  if (!quiet && s.column === 'need' && s.state === 'waiting') post(`api/agents/s/${encodeURIComponent(id)}/seen`, {}).catch(() => {});
}
/** 1.160.0: a Fleet session's project (its folder /fleet/<project>) and the branch it pushed, read from its last message. */
function abFleetBranch(s) {
  if (!s || s.agent !== 'fleet') return null;
  const b = /pushed to (fleet\/[A-Za-z0-9][A-Za-z0-9._-]{0,79})/.exec(s.last_message || ''), p = /^\/fleet\/([A-Za-z0-9][A-Za-z0-9._-]{0,59})$/.exec(s.cwd || '');
  return b && p ? { branch: b[1], project: p[1] } : null;
}
function abFleetGo(s) {
  const g = abFleetBranch(s); if (!g) return '';
  return `<div class="ab-reopen ab-fleet-go"><label class="small" for="ab-fleet-brief">${esc(t('Go on with the branch {branch}', { branch: g.branch }))}</label>
    <textarea id="ab-fleet-brief" rows="2" maxlength="8000" placeholder="${esc(t('What the next session should do (remarks after your review, a next step)…'))}"></textarea>
    <span><button type="button" class="btn small btn-primary" data-abact="fleetgo">${esc(t('Start a session on this branch'))}</button> <span class="muted small">${esc(t('A new session of your agent team reads the branch\'s last commits and this brief, then pushes the branch again.'))}</span></span></div>`;
}
// while the Agents tab is on screen, the 4-second poll keeps the board live
function abVisible() { return !$('#view-pilotage').hidden && $('.ptab[data-ptab="agents"]')?.getAttribute('aria-selected') === 'true' && !document.hidden; }

async function pilotAgents() {
  abTeam(true);
  abWire(); if (!AB.pane) abPane('ab-empty'); requestAnimationFrame(abFit); abRefresh().catch(e => toast(e.message)); // the relay's cockpit under the board went in 1.45.0
}
// the Pilotage menu badge + the Agents-subtab badge: sessions in « Needs you » (1.43.0)
function setFleetBadge() {
  const n = state.agentsNeed || 0, txt = n > 99 ? '99+' : String(n);
  for (const sel of ['#pilot-rail-badge', '#pilot-tab-agents']) {
    const el = $(sel); if (!el) continue; el.hidden = !n; el.textContent = n ? txt : '';
  }
}
// 1.165.0 (J3-1, PRD R160): the « Missions » tab becomes « Objectives » for good: the objectives on a repository (the board's,
// a session that works until its checks pass) and those without one (the director's directives, a team of roles), one tab
let pobjWired = false;
async function pilotChantiers() {
  const box = $('#pilot-chantiers'), goals = $('#pilot-goals');
  if (!pobjWired) {
    pobjWired = true;
    $('#pobj-new-repo').onclick = () => { showPilotTab('agents'); setTimeout(() => { if (AB.pane !== 'ab-goal') $('#ab-goal-btn').click(); }, 0); };
    $('#pobj-new-team').onclick = () => { $('#input').value = t('New objective, without a repository:') + ' '; location.hash = '#chat'; setTimeout(() => $('#input').focus(), 0); };
    goals.addEventListener('click', e => { const b = e.target.closest('[data-pobj-open]'); if (b) $('#pobj-new-repo').click(); });
  }
  const [a, j, tm] = await Promise.allSettled([api('api/agents'), api('api/jobs'), api('api/team')]);
  renderPilotMissions(j.status === 'fulfilled' ? j.value.jobs || [] : [], tm.status === 'fulfilled' ? tm.value : null, tm.status === 'rejected' ? tm.reason.message : '');
  if (a.status === 'fulfilled') {
    const st = AB_GOAL_STATE(), list = a.value.goals || [];
    goals.innerHTML = list.length ? list.map(g => {
      const cls = g.state === 'done' ? 'ok' : ['paused', 'needs_you', 'failed'].includes(g.state) ? 'warn' : g.active ? 'run' : '';
      const ok = (g.result || []).filter(r => r.ok).length, n = (g.result || []).length;
      return `<div class="pobj ${cls}"><div class="pobj-top"><b class="no-i18n">${esc(g.title)}</b> <span class="pobj-st">${esc(st[g.state] || g.state)}</span></div>
        <div class="muted small"><span class="no-i18n">${esc(g.project)} · ${esc(g.machine)}</span> · ${esc(t('run {n} of {max}', { n: g.runs, max: g.max_runs }))}${n ? ' · ' + esc(t('{ok} of {n} checks pass', { ok, n })) : ''}</div>
        <button type="button" class="btn btn-quiet small" data-pobj-open="${g.id}">${esc(t('Open on the board'))}</button></div>`;
    }).join('') : `<div class="placeholder">${esc(t('No objective on a repository yet: give a session on one of your machines an objective, with the checks that say it is met.'))}</div>`;
  } else goals.innerHTML = `<div class="placeholder">${esc(a.reason.message)}</div>`;
  if (j.status === 'fulfilled') renderDirectives(j.value.directives || [], box, pilotChantiers);
  else box.innerHTML = `<div class="placeholder">${esc(j.reason.message)}</div>`;
}
// 1.226.0: the missions, back in Pilotage. The chat calls « mission » what it hands off (Agent.php): a mission given to my
// agent team (team_mission_start) or a background helper (delegate). Since « Missions » became « Objectives » (1.165.0),
// neither showed in Pilotage: the team's sat under To do → My agent team, the helpers' under More → Background work.
const PMISSION_ST = { running: 'working', queued: 'waiting', achieved: 'done', done: 'done', impossible: 'could not be done', failed: 'failed', stopped: 'stopped', cancelled: 'stopped', expired: 'expired' };
function pilotMissionsOpen(jobs, team) {
  return (team?.missions || []).filter(m => m.state === 'running').length + jobs.filter(x => !x.directive && x.kind === 'agent' && ['queued', 'running'].includes(x.status)).length;
}
function renderPilotMissions(jobs, team, err) {
  const box = $('#pilot-missions'); if (!box) return;
  const cls = st => ['achieved', 'done'].includes(st) ? 'ok' : ['impossible', 'failed', 'expired'].includes(st) ? 'warn' : ['running', 'queued'].includes(st) ? 'run' : '';
  const word = st => esc(t(PMISSION_ST[st] || st));
  const teamRows = (team?.missions || []).slice(0, 10).map(m => `<div class="pobj ${cls(m.state)}" data-pmission="team"><div class="pobj-top"><b class="no-i18n">${esc(m.objective.length > 160 ? m.objective.slice(0, 160) + '…' : m.objective)}</b> <span class="pobj-st">${word(m.state)}</span></div>
      <div class="muted small">${esc(t('My agent team'))} · ${esc(pilotAgo(m.created))}${m.tokens_spent ? ' · ' + esc(t('{n} tokens', { n: nf.format(m.tokens_spent) })) : ''}</div>
      ${m.result ? `<details class="pmission-res"><summary>${esc(t('Result'))}</summary><div class="no-i18n">${esc(m.result)}</div></details>` : ''}</div>`);
  const helpers = jobs.filter(x => !x.directive && x.kind === 'agent').slice(0, 10).map(x => `<div class="pobj ${cls(x.status)}" data-pmission="job"><div class="pobj-top"><b class="no-i18n">${esc(x.title)}</b> <span class="pobj-st">${word(x.status)}</span></div>
      <div class="muted small">${esc(t('Background helper'))} · ${esc(pilotAgo(+x.created))}${x.report && !x.report.deleted ? ` · <a class="no-i18n" href="/files/${x.report.id}">${esc(x.report.name)}</a>` : ''}</div></div>`);
  const notes = [];
  if (team && team.configured === false) notes.push(`<p class="muted small">${esc(t('My agent team is not connected: missions go to background helpers. Connect it in Settings → My agent team.'))}</p>`);
  if (err) notes.push(`<p class="muted small">${esc(t('My agent team did not answer: {e}', { e: err }))}</p>`);
  const rows = [...teamRows, ...helpers];
  box.innerHTML = notes.join('') + (rows.length ? rows.join('') : `<div class="placeholder">${esc(t('No mission yet. Ask in the chat, e.g. « give my agent team a mission… » or « look into … in the background ».'))}</div>`)
    + (helpers.length ? `<p><a class="btn btn-quiet small pobj-all" href="#jobs">${esc(t('All background work'))}</a></p>` : '');
  const h = $('#pobj-missions-h'), n = pilotMissionsOpen(jobs, team);
  if (h) h.textContent = n ? t('Missions ({n} under way)', { n }) : t('Missions');
}
const PILOT_TREND = { up: '↑', down: '↓', flat: '→', new: '·' };
function pRing(acc) { // acceptance 0..1 (or null) → a small donut showing the accept rate
  if (acc == null) return `<span class="pring none no-i18n" title="${esc(t('no rated runs yet'))}">—</span>`;
  const pct = Math.round(acc * 100), c = 2 * Math.PI * 15.9;
  return `<svg class="pring" viewBox="0 0 36 36" aria-hidden="true"><circle class="pring-bg" cx="18" cy="18" r="15.9"/>`
    + `<circle class="pring-fg" cx="18" cy="18" r="15.9" stroke-dasharray="${(pct / 100 * c).toFixed(1)} ${c.toFixed(1)}" transform="rotate(-90 18 18)"/>`
    + `<text class="pring-t no-i18n" x="18" y="22">${pct}</text></svg>`;
}
function pSpark(series) { // recent accepted (1) / rejected (0) runs, oldest→newest → a tiny bar strip
  if (!series || !series.length) return '';
  const w = 3, g = 1, h = 14, pts = series.slice(-24);
  const bars = pts.map((v, i) => `<rect x="${i * (w + g)}" y="${v ? 0 : h - 3}" width="${w}" height="${v ? h : 3}" class="${v ? 'sp1' : 'sp0'}"/>`).join('');
  const width = pts.length * (w + g) - g;
  return `<svg class="pspark" viewBox="0 0 ${width} ${h}" width="${width}" height="${h}" aria-hidden="true">${bars}</svg>`;
}
// A role in the specialization map: a compact, clickable node (ring sized by run volume) that opens the detail card below.
function roleNode(r, scale) {
  const meta = r.runs ? t('{n} runs', { n: r.runs }) : t('no runs yet');
  const proto = r.protected ? ` <span class="chip proto">${esc(t('Protected'))}</span>` : '';
  return `<button type="button" class="pnode" data-role-select="${esc(r.name)}" aria-pressed="false">
    <span class="pnode-ring" style="--s:${scale.toFixed(2)}">${pRing(r.acceptance)}</span>
    <span class="pnode-id"><b class="no-i18n">${esc(r.name)}</b><span class="muted small no-i18n">${esc(meta)}${proto}</span></span>
  </button>`;
}
// The detail card shown at the bottom for the selected role: ring, metrics, sparkline, specialization editor, lifecycle actions.
function roleDetail(r) {
  const acc = r.acceptance == null ? t('no rated runs yet') : `${Math.round(r.acceptance * 100)}% ${t('accepted')}`;
  const chips = [];
  if (r.protected) chips.push(`<span class="chip proto">${esc(t('Protected'))}</span>`);
  if (r.published) chips.push(`<span class="chip schedule">${esc(t('Published'))}</span>`);
  chips.push(`<span class="chip tier no-i18n">${esc(tierLabel(r.tier))}</span>`);
  const trendTitle = { up: 'rising', down: 'falling', flat: 'steady', new: 'too new to tell' }[r.trend] || '';
  const trend = PILOT_TREND[r.trend] ? `<span class="ptrend t-${esc(r.trend)}" title="${esc(t(trendTitle))}">${PILOT_TREND[r.trend]}</span>` : '';
  const bits = [
    r.runs ? t('{n} runs', { n: r.runs }) : t('no runs yet'),
    r.cost_mean != null ? t('{c}/run', { c: money(r.cost_mean) }) : '',
    t('{n} cases', { n: r.cases }),
  ].filter(Boolean).join(' · ');
  const overlap = r.overlap && r.overlap.length
    ? `<p class="poverlap small">${esc(t('Overlaps {names}', { names: r.overlap.join(', ') }))}</p>` : '';
  // the assessor (role #0) is protected: no publish, no improve-by-promotion, no archive — only read and evaluate
  const publish = r.protected ? '' : `<button class="btn btn-quiet small" data-role-pub="${esc(r.name)}">${esc(t('Publish'))}</button>`;
  const lifecycle = r.protected ? '' :
    `<button class="btn btn-quiet small" data-role-improve="${esc(r.name)}">${esc(t('Improve'))}</button>`
    + `<button class="btn btn-quiet small" data-role-archive="${esc(r.name)}">${esc(t('Archive'))}</button>`;
  return `<div class="prole-detail-card">
    <div class="prole-head">${pRing(r.acceptance)}<div class="prole-id"><b class="no-i18n">${esc(r.name)}</b> <span class="muted small no-i18n">v${r.version}</span><div class="prole-chips">${chips.join('')}</div></div></div>
    <p class="muted small prole-desc">${esc(r.description || '')}</p>
    <div class="prole-metrics small"><span>${esc(acc)}</span>${trend}<span class="muted">${esc(bits)}</span>${pSpark(r.series)}</div>
    ${overlap}
    <form class="prole-spec" data-role-spec="${esc(r.name)}"><label class="muted small">${esc(t('Specialization'))}</label><input class="prole-spec-in no-i18n" aria-label="${esc(t('Specialization'))}" value="${esc(r.specialization || '')}" placeholder="${esc(t('none'))}"><button type="submit" class="btn btn-quiet small">${esc(t('Set'))}</button></form>
    <div class="prole-actions">
      <button class="btn btn-quiet small" data-role-eval="${esc(r.name)}">${esc(t('Evaluate'))}</button>
      ${publish}
      ${lifecycle}
    </div>
  </div>`;
}
async function roleAction(btn, url) {
  btn.disabled = true;
  try { const r = await post(url, {}); toast(r.message || t('Done')); pilotRoles().catch(() => {}); }
  catch (e) { toast(e.message); }
  finally { btn.disabled = false; }
}
// Overlap is a suggestion, never an auto-merge: compare the two briefs, then hand a draft to the pilot to approve.
async function roleCompare(a, b) {
  const panel = $('#prole-merge');
  panel.hidden = false;
  panel.innerHTML = `<div class="muted small">${esc(t('Loading…'))}</div>`;
  panel.scrollIntoView({ block: 'nearest' });
  try {
    const [ca, cb] = await Promise.all([api(`api/skills/${encodeURIComponent(a)}`), api(`api/skills/${encodeURIComponent(b)}`)]);
    panel.innerHTML = `<div class="prole-merge-head"><b>${esc(t('Compare & merge'))}</b><button class="btn icon" data-merge-close aria-label="${esc(t('Close'))}">✕</button></div>`
      + `<div class="prole-merge-cols"><div><h4 class="no-i18n">${esc(a)}</h4><pre class="no-i18n">${esc(ca.content || '')}</pre></div>`
      + `<div><h4 class="no-i18n">${esc(b)}</h4><pre class="no-i18n">${esc(cb.content || '')}</pre></div></div>`
      + `<p class="muted small">${esc(t('Merging is never automatic. Hand the pilot a draft and approve it before anything is saved.'))}</p>`
      + `<button class="btn btn-primary small" data-merge-propose>${esc(t('Propose a merged role to the pilot'))}</button>`;
    panel.querySelector('[data-merge-close]').onclick = () => { panel.hidden = true; panel.innerHTML = ''; };
    panel.querySelector('[data-merge-propose]').onclick = () => {
      $('#input').value = t('Roles "{a}" and "{b}" look like near-duplicates. Review both briefs; if they truly overlap, propose ONE merged role that covers both (keep the stronger brief, union their skills and tools) and tell me before saving. Do not change anything automatically.', { a, b });
      location.hash = '#chat';
      setTimeout(() => send(), 0);
    };
  } catch (e) { panel.innerHTML = `<div class="placeholder">${esc(e.message)}</div>`; }
}
// Améliorer: edit the brief into a candidate and hand it to the Assessor's own A/B — it is promoted only if it wins on
// the golden cases, the same decision the engine already makes. No parallel evaluator; the result lands in the chat.
async function roleImprove(name) {
  const panel = $('#prole-improve');
  panel.hidden = false;
  panel.innerHTML = `<div class="muted small">${esc(t('Loading…'))}</div>`;
  panel.scrollIntoView({ block: 'nearest' });
  try {
    const cur = await api(`api/skills/${encodeURIComponent(name)}`);
    const brief = (cur.content || '').replace(/^---\n[\s\S]*?\n---\n?/, '').trim(); // the body only — the candidate is a brief, not a header
    panel.innerHTML = `<div class="prole-merge-head"><b class="no-i18n">${esc(t('Improve'))} — ${esc(name)}</b><button class="btn icon" data-imp-close aria-label="${esc(t('Close'))}">✕</button></div>`
      + `<p class="muted small">${esc(t('The candidate runs against this role’s golden cases and is promoted only if it clearly beats the current brief. The result comes back in the chat.'))}</p>`
      + `<label class="muted small">${esc(t('Candidate brief'))}</label>`
      + `<textarea class="prole-imp-in no-i18n" rows="12">${esc(brief)}</textarea>`
      + `<button class="btn btn-primary small" data-imp-run>${esc(t('Run the A/B'))}</button>`;
    panel.querySelector('[data-imp-close]').onclick = () => { panel.hidden = true; panel.innerHTML = ''; };
    panel.querySelector('[data-imp-run]').onclick = async e => {
      const btn = e.currentTarget, content = panel.querySelector('.prole-imp-in').value.trim();
      btn.disabled = true;
      try { const r = await post(`api/roles/${encodeURIComponent(name)}/improve`, { content }); toast(r.message || t('Done')); panel.hidden = true; panel.innerHTML = ''; }
      catch (err) { toast(err.message); btn.disabled = false; }
    };
  } catch (e) { panel.innerHTML = `<div class="placeholder">${esc(e.message)}</div>`; }
}
async function roleNew() {
  const panel = $('#prole-new');
  panel.hidden = false;
  panel.scrollIntoView({ block: 'nearest' });
  // offer the specializations already in use, so a new role joins an existing cluster rather than spawning a near-duplicate one
  let specs = [];
  try { const r = await api('api/roles'); specs = [...new Set((r.roles || []).map(x => (x.specialization || '').trim()).filter(Boolean))].sort(); } catch {}
  const opts = specs.map(s => `<option value="${esc(s)}"></option>`).join('');
  panel.innerHTML = `<div class="prole-merge-head"><b>${esc(t('New role'))}</b><button class="btn icon" data-new-close aria-label="${esc(t('Close'))}">✕</button></div>`
    + `<label class="muted small">${esc(t('Name'))}</label><input class="prole-new-name no-i18n" placeholder="${esc(t('e.g. meeting-notes'))}">`
    + `<label class="muted small">${esc(t('Purpose (one line)'))}</label><input class="prole-new-purpose" placeholder="${esc(t('what this role is for, in one line'))}">`
    + `<label class="muted small">${esc(t('Specialization'))}</label><input class="prole-new-spec no-i18n" list="prole-new-specs" placeholder="${esc(t('optional'))}"><datalist id="prole-new-specs">${opts}</datalist>`
    + `<label class="muted small">${esc(t('Brief'))}</label><textarea class="prole-new-brief no-i18n" rows="8" placeholder="${esc(t('Describe the role: what it does, its standards, its guardrails…'))}"></textarea>`
    + `<p class="muted small">${esc(t('On creation the pilot checks for duplicates and warns if a close role already exists.'))}</p>`
    + `<button class="btn btn-primary small" data-new-save>${esc(t('Create the role'))}</button>`;
  panel.querySelector('[data-new-close]').onclick = () => { panel.hidden = true; panel.innerHTML = ''; };
  panel.querySelector('[data-new-save]').onclick = async e => {
    const btn = e.currentTarget;
    const name = panel.querySelector('.prole-new-name').value.trim();
    const purpose = panel.querySelector('.prole-new-purpose').value.trim();
    const content = panel.querySelector('.prole-new-brief').value.trim();
    const specialization = panel.querySelector('.prole-new-spec').value.trim();
    if (!name || !purpose || !content) { toast(t('A role needs a name, a one-line purpose and a brief.')); return; }
    btn.disabled = true;
    try {
      const r = await post('api/roles', { name, purpose, content, specialization });
      toast(r.message || t('Role created'));
      panel.hidden = true; panel.innerHTML = '';
      pilotRoles().catch(() => {}); pilotBadges().catch(() => {});
    } catch (err) { toast(err.message); btn.disabled = false; }
  };
}
async function pilotRoles() {
  const box = $('#pilot-roles');
  const { roles, overlaps, archived } = await api('api/roles');
  const archBtn = archived && archived.length
    ? `<button class="btn btn-quiet small" id="prole-arch-btn">${esc(t('Archived'))} (${archived.length})</button>` : '';
  const header = `<div class="prole-toolbar">
      <div class="prole-toolbar-txt">
        <h3>${esc(t('Roles by specialization'))}</h3>
        <p class="muted small">${esc(t('A specialization groups roles on a close topic — not necessarily duplicates. The ring shows each role’s accept rate, its size how much it runs. Click a role to see its detail.'))}</p>
      </div>
      <div class="prole-toolbar-btns"><button class="btn btn-primary small" id="prole-new-btn">+ ${esc(t('New role'))}</button>${archBtn}</div>
    </div>
    <div id="prole-new" hidden></div>`;
  const wireNew = () => { const b = $('#prole-new-btn'); if (b) b.onclick = () => roleNew(); };
  if (!roles || !roles.length) {
    box.innerHTML = header + `<div class="placeholder">${esc(t('No roles yet. The director and the fleet seed roles as they work; they will appear here as a managed catalogue.'))}</div>`;
    wireNew(); return;
  }
  const banner = overlaps && overlaps.length
    ? `<div class="poverlap-banner"><b>${esc(t('Overlap detected'))}</b><ul>` + overlaps.map(o =>
        `<li><span class="no-i18n">${esc(o.a)} ≈ ${esc(o.b)}</span> <span class="muted small">${esc(t('{p}% close', { p: Math.round(o.score * 100) }))}</span> <button class="btn btn-quiet small" data-merge-a="${esc(o.a)}" data-merge-b="${esc(o.b)}">${esc(t('Compare'))}</button></li>`
      ).join('') + `</ul></div>` : '';
  // group by specialization; roles with none fall into a trailing "Unspecialized" group. Ring size scales with run volume.
  const groups = new Map();
  for (const r of roles) { const k = r.specialization || ''; (groups.get(k) || groups.set(k, []).get(k)).push(r); }
  const keys = [...groups.keys()].sort((a, b) => a === '' ? 1 : b === '' ? -1 : a.localeCompare(b));
  const maxRuns = Math.max(1, ...roles.map(r => r.runs || 0));
  const scaleOf = n => 0.82 + 0.5 * Math.sqrt((n || 0) / maxRuns);
  const sections = keys.map(k => {
    const list = groups.get(k);
    const count = t(list.length === 1 ? '{n} role' : '{n} roles', { n: list.length });
    return `<div class="pspec-card${k ? '' : ' none'}">
      <div class="pspec-head"><span class="pspec-name no-i18n">${esc(k || t('Unspecialized'))}</span><span class="pspec-count muted small">· ${esc(count)}</span></div>
      <div class="pnode-row">${list.map(r => roleNode(r, scaleOf(r.runs))).join('')}</div>
    </div>`;
  }).join('');
  // archived roles keep their file and all their Assessor history; they are just out of the map and the director's search
  const archivedBlock = archived && archived.length
    ? `<div id="prole-arch" class="parchived" hidden><div class="pspec-name muted small">${esc(t('Archived'))}</div>`
      + archived.map(a => `<div class="parch-row"><div class="parch-id"><b class="no-i18n">${esc(a.name)}</b> <span class="muted small">${esc(a.runs ? t('{n} runs', { n: a.runs }) : t('no runs yet'))}</span><p class="muted small no-i18n">${esc(a.description || '')}</p></div>`
        + `<div class="parch-actions"><button class="btn btn-quiet small" data-role-reactivate="${esc(a.name)}">${esc(t('Reactivate'))}</button>`
        + (a.runs
          ? `<button class="btn btn-quiet small" disabled title="${esc(t('This role has history; archive keeps it. Delete is only for a role that never ran.'))}">${esc(t('Delete'))}</button>`
          : `<button class="btn btn-quiet small danger" data-role-delete="${esc(a.name)}">${esc(t('Delete'))}</button>`)
        + `</div></div>`).join('')
      + `</div>` : '';
  box.innerHTML = header + banner
    + `<div id="prole-merge" hidden></div><div id="prole-improve" hidden></div>`
    + `<div class="pspec-grid">${sections}</div>`
    + `<div id="prole-detail" class="prole-detail"></div>`
    + archivedBlock;
  wireNew();
  const ab = $('#prole-arch-btn');
  if (ab) ab.onclick = () => { const p = $('#prole-arch'); if (p) { p.hidden = !p.hidden; if (!p.hidden) p.scrollIntoView({ block: 'nearest' }); } };
  // wire the lifecycle controls that live inside the currently-rendered detail card (scoped so a re-render re-wires cleanly)
  function wireDetail(scope) {
    scope.querySelectorAll('[data-role-eval]').forEach(b => b.onclick = () => roleAction(b, `api/roles/${encodeURIComponent(b.dataset.roleEval)}/evaluate`));
    scope.querySelectorAll('[data-role-pub]').forEach(b => b.onclick = () => {
      if (!confirm(t('Send this role to the store for review, so other assistants can install it?'))) return;
      roleAction(b, `api/roles/${encodeURIComponent(b.dataset.rolePub)}/publish`);
    });
    scope.querySelectorAll('[data-role-improve]').forEach(b => b.onclick = () => roleImprove(b.dataset.roleImprove));
    scope.querySelectorAll('[data-role-archive]').forEach(b => b.onclick = async () => {
      if (!confirm(t('Archive this role? It leaves the catalogue and the director’s search, but its file and all its history are kept — you can reactivate it any time.'))) return;
      b.disabled = true;
      try { await post(`api/roles/${encodeURIComponent(b.dataset.roleArchive)}/archive`, { on: true }); toast(t('Archived.')); pilotRoles().catch(() => {}); }
      catch (err) { toast(err.message); b.disabled = false; }
    });
    scope.querySelectorAll('form[data-role-spec]').forEach(f => f.onsubmit = async e => {
      e.preventDefault();
      const name = f.dataset.roleSpec, val = f.querySelector('.prole-spec-in').value.trim();
      try { await post(`api/roles/${encodeURIComponent(name)}/specialization`, { specialization: val }); toast(t('Specialization saved')); pilotRoles().catch(() => {}); }
      catch (err) { toast(err.message); }
    });
  }
  // master → detail: clicking a node renders its card below and marks it selected; the choice survives a refresh
  const byName = new Map(roles.map(r => [r.name, r]));
  const detail = $('#prole-detail');
  const showDetail = name => {
    const r = byName.get(name); if (!r) return;
    pilotRoles._sel = name;
    box.querySelectorAll('.pnode').forEach(n => { const on = n.dataset.roleSelect === name; n.classList.toggle('sel', on); n.setAttribute('aria-pressed', on ? 'true' : 'false'); });
    detail.innerHTML = roleDetail(r);
    wireDetail(detail);
  };
  box.querySelectorAll('[data-role-select]').forEach(b => b.onclick = () => { showDetail(b.dataset.roleSelect); detail.scrollIntoView({ block: 'nearest' }); });
  // the archived controls and the overlap "Compare" buttons live outside the detail card
  box.querySelectorAll('[data-role-reactivate]').forEach(b => b.onclick = async () => {
    b.disabled = true;
    try { await post(`api/roles/${encodeURIComponent(b.dataset.roleReactivate)}/archive`, { on: false }); toast(t('Reactivated.')); pilotRoles().catch(() => {}); }
    catch (err) { toast(err.message); b.disabled = false; }
  });
  box.querySelectorAll('[data-role-delete]').forEach(b => b.onclick = async () => {
    if (!confirm(t('Delete this role for good? This cannot be undone. Only a role that was never run can be deleted.'))) return;
    b.disabled = true;
    try { await post(`api/roles/${encodeURIComponent(b.dataset.roleDelete)}/delete`, {}); toast(t('Deleted.')); pilotRoles().catch(() => {}); }
    catch (err) { toast(err.message); b.disabled = false; }
  });
  box.querySelectorAll('[data-merge-a]').forEach(b => b.onclick = () => roleCompare(b.dataset.mergeA, b.dataset.mergeB));
  // open the previously-selected role if it still exists, else the first one, so the detail card is never empty
  showDetail(byName.has(pilotRoles._sel) ? pilotRoles._sel : roles[0].name);
}
async function pilotKb() {
  const box = $('#pilot-kb');
  box.innerHTML = `<div class="placeholder">${esc(t('Loading…'))}</div>`;
  let kb;
  try { kb = await api('api/library/kb'); } catch (e) { box.innerHTML = `<div class="placeholder">${esc(e.message)}</div>`; return; }
  const root = kb.root || '/', rootLabel = root === '/' ? t('the whole library') : root;
  const folderLink = '#library' + (root === '/' ? '' : root.split('/').map(encodeURIComponent).join('/'));
  const hub = kb.hub?.pull
    ? `<p class="pkb-hub on"><span class="dot" aria-hidden="true"></span>${esc(t('This space pulls from the company knowledge base.'))}</p>`
    : `<p class="pkb-hub muted small">${esc(t('No company knowledge-base pull is active for this space.'))}</p>`;
  box.innerHTML = `<div class="card pkb">
      <h3>${esc(t('Knowledge the director grounds on'))}</h3>
      <p class="muted small">${esc(t('The space’s library is what the director and its roles read from. Deep edits stay in Library.'))}</p>
      <p class="pkb-root">${esc(t('Space'))}: <b class="no-i18n">${esc(kb.space || '—')}</b> · ${esc(t('library root'))}: <code class="no-i18n">${esc(root)}</code></p>
      <div class="pkb-grid">
        <div class="pkb-stat"><b class="no-i18n">${nf.format(kb.files || 0)}</b><span>${esc(t(kb.files === 1 ? 'file under this root' : 'files under this root'))}</span></div>
        <div class="pkb-stat"><b class="no-i18n">${nf.format(kb.subfolders || 0)}</b><span>${esc(t(kb.subfolders === 1 ? 'subfolder' : 'subfolders'))}</span></div>
        <div class="pkb-stat"><b class="no-i18n">${esc(fmtSize(kb.library?.bytes || 0))}</b><span>${esc(t('across the whole library'))}</span></div>
      </div>
      ${kb.library?.pending ? `<p class="muted small">${esc(t('Reading {a} new file{b} to index…', { a: kb.library.pending, b: kb.library.pending > 1 ? 's' : '' }))}</p>` : ''}
      ${hub}
      <p><a href="${folderLink}">${esc(t('Open the Library'))} ▸</a> <span class="muted small no-i18n">(${esc(rootLabel)})</span></p>
    </div>`;
}

// ---- Talia (1.114.0 trial, 1.115.0 screen: J1-1, J1-2) ----
// One orb and six states (PRD R186): veille (idle), ecoute (listening), pense (thinking), parle (speaking), attend (waits for
// your answer: a request was read back to you), erreur. Four sounds: listening, thinking, waiting, error. Hands-free, the
// recording stops after a silence once you have spoken, and Talia listens again when it waits for your answer. What is
// said goes to the chat as spoken (voice: true): the answer's part before a « --- » line is read aloud, the rest shown.
const talia = { rec: null, wired: false, busy: false, ac: null };
const TALIA_STATES = { veille: 'Say « Talia », or tap the light.', ecoute: 'Listening…', pense: 'Thinking…', parle: 'Speaking…', attend: 'Your answer?', erreur: '' };
function taliaTone(state) {
  taliaBuzz(state);
  // 1.224.0 (lot 4): five sounds, « fait » added (an action really carried out); during a meeting, sounds off, vibrations only
  if (!$('#talia-sounds').checked || rec.media) return;
  const f = { ecoute: [660, 880], pense: [520], attend: [880, 660, 880], erreur: [330, 220], fait: [784] }[state];
  if (!f) return;
  try {
    const ac = talia.ac ||= new (window.AudioContext || window.webkitAudioContext)();
    f.forEach((hz, i) => {
      const o = ac.createOscillator(), g = ac.createGain(), t0 = ac.currentTime + i * 0.11;
      o.type = 'sine'; o.frequency.value = hz;
      g.gain.setValueAtTime(0, t0); g.gain.linearRampToValueAtTime(state === 'fait' ? 0.1 : 0.08, t0 + 0.02); g.gain.exponentialRampToValueAtTime(0.001, t0 + (state === 'fait' ? 0.3 : 0.22));
      o.connect(g).connect(ac.destination); o.start(t0); o.stop(t0 + 0.32);
    });
  } catch { /* no audio: the orb still shows the state */ }
}
/**
 * 1.224.0 (lot 4): vibrations, the sounds' grammar: one short = listening; two short = your turn; one long = failed; one
 * short and firm = done. The Android app vibrates natively (TaliaNative.vibrate); a browser on Android, navigator.vibrate.
 */
const TALIA_BUZZ = { ecoute: [25], attend: [25, 90, 25], erreur: [320], fait: [45] };
function taliaBuzz(state) {
  const p = TALIA_BUZZ[state]; if (!p || $('#talia-buzz')?.checked === false) return;
  try { if (window.TaliaNative?.vibrate) window.TaliaNative.vibrate(p.join(',')); else navigator.vibrate?.(p); } catch {}
  talia.buzzed = state; // the tests read what would have vibrated
}
/** An action really carried out (1.224.0): the « fait » sound and vibration. Never before the server said so. */
function taliaDone() { taliaTone('fait'); }
function taliaSet(state, text) {
  const orb = $('#talia-orb');
  if (orb.dataset.state !== state) taliaTone(state);
  orb.dataset.state = state; orb.setAttribute('aria-pressed', state === 'ecoute' ? 'true' : 'false');
  const mini = $('#talia-mini'); if (mini) { mini.dataset.state = state; mini.setAttribute('aria-pressed', state === 'ecoute' ? 'true' : 'false'); } // 1.225.0
  if (['veille', 'erreur'].includes(state)) { taliaMic('later'); try { window.TaliaNative?.wakeIdle?.(); } catch {} } // 1.164.0: the app listens for « Talia » again
  else if (state === 'ecoute') clearTimeout(talia.micTimer);
  $('#talia-state').textContent = text ?? t(TALIA_STATES[state] || '');
  $('#talia-stop').hidden = !['ecoute', 'pense', 'parle', 'attend'].includes(state);
  clearTimeout(talia.tidyT); // 1.222.0: back at rest, the answer goes to the day's thread after a while, unless you hold it
  if (state === 'veille' && talia.shown && !talia.shown.held) talia.tidyT = setTimeout(() => taliaTidy(), TALIA_TIDY_MS());
}
/** The part of an answer to read aloud: before a « --- » line, without Markdown, links and code. */
function taliaSpoken(text) {
  const head = String(text || '').split(/\n\s*-{3,}\s*\n/)[0];
  return head.replace(/```[\s\S]*?```/g, ' ').replace(/!\[[^\]]*\]\([^)]*\)/g, ' ').replace(/\[([^\]]+)\]\([^)]*\)/g, '$1')
    .replace(/[*_`#>|]+/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 1200);
}
function taliaSay(text) {
  if (!$('#talia-speak').checked || !text) return Promise.resolve();
  const voice = $('#talia-voice')?.value;
  if (voice) return taliaPiper(voice, text).catch(e => { // 1.166.0 (J0-3): the server's voice failed: the phone's, this time
    if (talia.stopped) return;
    if (!talia.voiceWarned) { talia.voiceWarned = true; toast(t('The server\'s voice did not answer ({error}): the phone\'s voice reads instead.', { error: e.message })); }
    return taliaPhone(text);
  });
  return taliaPhone(text);
}
/**
 * 1.167.0: the browser's voice for the language, chosen rather than left to the phone's default (Fred's first try: a
 * Samsung phone read French with a Spanish accent). A voice of the language itself (fr-FR before fr-CA), Google's
 * before the others, one on the device before one on the network; none of the language: the browser's choice.
 */
function taliaBrowserVoice(lang) {
  const all = window.speechSynthesis?.getVoices?.() || [], want = lang.toLowerCase(), base = want.slice(0, 2);
  const score = v => { const l = String(v.lang || '').toLowerCase().replace('_', '-');
    if (!l.startsWith(base)) return -1;
    return (l === want ? 4 : 0) + (/google/i.test(v.name + ' ' + v.voiceURI) ? 2 : 0) + (v.localService ? 1 : 0); };
  let best = null, top = -1;
  for (const v of all) { const s = score(v); if (s > top) { top = s; best = v; } }
  return top >= 0 ? best : null;
}
try { window.speechSynthesis?.getVoices(); } catch {} // the list fills late on Chrome: asked once early
/** 1.166.0 (J0-3): a Piper voice of the server: the text read there, the sound played here (the sounds' AudioContext). */
async function taliaPiper(voice, text) {
  const res = await fetch('api/talia/say', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Talixio': '1' }, credentials: 'same-origin', body: JSON.stringify({ voice, text }) });
  if (!res.ok) { let m = `HTTP ${res.status}`; try { m = (await res.json()).error || m; } catch {} throw new Error(m); }
  const bytes = await res.arrayBuffer();
  if (talia.stopped) return;
  const ac = talia.ac ||= new (window.AudioContext || window.webkitAudioContext)();
  if (ac.state === 'suspended') await ac.resume().catch(() => {});
  const buf = await ac.decodeAudioData(bytes);
  return new Promise(done => {
    const src = ac.createBufferSource(); src.buffer = buf; src.connect(ac.destination);
    talia.piper = { src, done };
    src.onended = () => { if (talia.piper?.src === src) talia.piper = null; done(); };
    src.start();
  });
}
function taliaPhone(text) {
  if (window.TaliaNative?.ready?.()) return new Promise(done => { // the Android app (1.123.0): the phone's own voice, the WebView has none
    const id = 's' + Date.now(); talia.native = { id, done };
    window.TaliaNative.speak(text, document.documentElement.lang === 'fr' ? 'fr-FR' : 'en-US', id);
  });
  if (!window.speechSynthesis) return Promise.resolve();
  return new Promise(done => {
    const u = new SpeechSynthesisUtterance(text);
    u.lang = document.documentElement.lang === 'fr' ? 'fr-FR' : 'en-US'; u.rate = 1.05;
    const v = taliaBrowserVoice(u.lang); if (v) u.voice = v;
    u.onend = u.onerror = () => done();
    speechSynthesis.cancel(); speechSynthesis.speak(u);
  });
}
/**
 * What Talia waits for after speaking: 'answer' when a request was read back to you in the last 30 seconds (« oui » or
 * « non »), 'stop' while something you just approved aloud is held (1.116.0: « stop » still cancels it), else ''.
 */
async function taliaWaits() {
  try {
    const { approvals, held } = await api('api/approvals');
    const now = Date.now() / 1000;
    if ((approvals || []).some(a => a.read_channel === 'web' && +a.read_at > now - 30)) return 'answer';
    return (held || []).some(a => +a.hold_until > now) ? 'stop' : '';
  } catch { return ''; }
}
/** « silence », « chut », « tais-toi » alone (1.223.0): quiet, nothing cancelled. */
const taliaIsSilence = said => /^\s*(?:talia[\s,]*)?(?:silence|chut+|tais[\s-]toi|ta g[uu]eule|quiet|hush|shush)(?:[\s,]*talia)?\s*[.!]*\s*$/iu.test(said);
/** « répète », « redis » alone (1.223.0): the last answer said again. */
const taliaIsRepeat = said => /^\s*(?:talia[\s,]*)?(?:r[ée]p[èeé]te(?:[\s-]+(?:s'il te pla[iî]t|stp))?|redis(?:[\s-]+le)?|tu peux r[ée]p[ée]ter\s*\??|repeat(?: that)?|say (?:it )?again)(?:[\s,]*talia)?\s*[.!?]*\s*$/iu.test(said);
/** « stop », « arrête », « annule » alone (as Agent::isStop on the server). */
const taliaIsStop = said => /^\s*(?:talia[\s,]*)?(?:stop+|stoppe|arr[êe]te(?:[\s-]+tout)?|annule(?:[\s-]+(?:tout|ça|ca))?|cancel|halt)(?:[\s,]*talia)?\s*[.!]*\s*$/iu.test(said);
/** Mode trajet (1.116.0): « je conduis » turns it on, « je suis arrivé » off. */
function taliaDriveWord(said) {
  const x = said.toLowerCase().replace(/[.!,]/g, ' ').replace(/\s+/g, ' ').trim().replace(/^talia /, '');
  if (/^(je conduis|je prends la route|mode trajet|i'?m driving|driving mode)$/.test(x)) return 'on';
  if (/^(je suis arrivée?|fin du trajet|i'?ve arrived|i'?m here|end of the drive)$/.test(x)) return 'off';
  return '';
}
/** « mode réunion », « enregistre la réunion » (1.122.0, J2-5): the meeting recorder of the chat starts, visible there. */
function taliaMeetingWord(said) {
  const x = said.toLowerCase().replace(/[.!,]/g, ' ').replace(/\s+/g, ' ').trim().replace(/^talia /, '');
  if (/^(fin de la réunion|fin de la reunion|fin de réunion|fin de reunion|la réunion est finie|la réunion est terminée|arrête la réunion|end of the meeting|end the meeting|stop the meeting)$/.test(x)) return 'end'; // 1.206.0 (R253)
  return /^(mode réunion|enregistre la réunion|enregistre la reunion|on commence la réunion|meeting mode|record the meeting)$/.test(x) ? 'start' : '';
}
function taliaDriving(on) {
  $('#talia-drive').checked = on;
  if (on) $('#talia-loop').checked = true;
  $('#view-talia').classList.toggle('driving', on);
  taliaCtx();
}
/** 1.220.0: the one line at the top of Talia's screen: a situation that lasts (driving), else nothing. */
function taliaCtx() {
  const el = $('#talia-ctx'); if (!el) return;
  el.textContent = $('#talia-drive')?.checked ? t('Driving · nothing to look at') : '';
}
/** 1.220.0: « For you »: what waits for you (approvals, agents' questions), the count on the dock. */
function taliaTodo() { // 1.224.0: the count of « For you » (gestures included), read again at most every 10 s while Talia shows
  if (!$('#talia-todo-n') || $('#view-talia').hidden || Date.now() - (talia.todoAt || 0) < 10000) return;
  talia.todoAt = Date.now(); taliaTodoCount();
}
/** 1.220.0: Talia's settings, a sheet: everything that was under the orb (options, devices, diagnostics). */
function taliaSheet(open) {
  const sh = $('#talia-sheet'), btn = $('#talia-settings');
  sh.hidden = !open; btn.setAttribute('aria-expanded', open ? 'true' : 'false');
  if (open) $('#talia-sheet-close').focus(); else btn.focus();
}
/** 1.220.0: the first time, « Talia on your phone and your PC » sits under the orb; « Later » puts it in the settings. */
function taliaFirst() {
  let seen = false; try { seen = localStorage.getItem('taliaGetSeen') === '1'; } catch {}
  const get = $('#talia-get'), later = $('#talia-get-later');
  if (seen || window.TaliaNative) { $('#talia-devices').append(get); later.hidden = true; $('#talia-devices-note').hidden = true; return; }
  $('#talia-first').append(get); later.hidden = false; $('#talia-devices-note').hidden = false;
  later.onclick = () => { try { localStorage.setItem('taliaGetSeen', '1'); } catch {} taliaFirst(); };
}
/** The Stop button and the word « stop » (J1-6): Talia goes quiet and the server cancels what you just approved aloud. */
async function taliaStop(spoken) {
  let out = null;
  try { out = await post('api/talia/stop', {}); } catch { /* offline: the voice is cut all the same */ }
  const said = out && (out.stopped?.length || out.gone?.length || spoken) ? out.say : '';
  if (out?.stopped?.length) document.querySelectorAll('.talia-held').forEach(c => c.dispatchEvent(new CustomEvent('talia-stopped', { detail: out.say }))); // 1.223.0
  $('#talia-sub').textContent = said || '';
  if (said) { taliaSet('parle'); await taliaSay(said); }
  taliaSet('veille', said || undefined);
}
/**
 * 1.222.0 (lot 2 of docs/design/talia/presence.md): one answer at a time. The answer shown is a « turn »: its cards come
 * up while the light steps aside into the dock; the turn before goes to the day's thread (« Earlier today », or pull the
 * screen down). Back at rest, the turn leaves for the thread after TALIA_TIDY_MS, unless you touched it or it waits for
 * your decision. The thread keeps today only, on this device.
 */
const TALIA_TIDY_MS = () => window.TALIXIO_TIDY_MS || 10000;
const TALIA_WIDE = () => matchMedia('(min-width: 1100px)').matches; // 1.225.0 (lot 5): the big screen's three zones
const taliaDay = () => new Date().toLocaleDateString('sv');
function taliaThread() {
  try { const d = JSON.parse(localStorage.getItem('taliaThread') || '{}'); return d.day === taliaDay() && Array.isArray(d.items) ? d.items : []; } catch { return []; }
}
function taliaThreadSave(items) { try { localStorage.setItem('taliaThread', JSON.stringify({ day: taliaDay(), items: items.slice(0, 40) })); } catch {} }
function taliaShow(said = '') {
  taliaTidy(true);
  const el = document.createElement('div'); el.className = 'talia-turn';
  $('#talia-results').append(el);
  talia.shown = { el, said, parts: [], held: false };
  $('#view-talia').classList.add('showing');
  if (!TALIA_WIDE()) $('#talia-dock-orb').append($('#talia-orb')); // the light steps aside, into the dock (on a big screen it never moves)
  if ($('#view-talia').hidden) $('#talia-mini .talia-mini-dot').hidden = false; // 1.225.0: an answer waits on Talia's screen
  return el;
}
function taliaTidy(now = false) {
  clearTimeout(talia.tidyT);
  const s = talia.shown; if (!s) return;
  talia.shown = null;
  if (s.parts.length) { taliaThreadSave([{ at: Date.now(), said: s.said, parts: s.parts }, ...taliaThread()]); taliaBefore(); }
  if (now || matchMedia('(prefers-reduced-motion: reduce)').matches) s.el.remove();
  else { s.el.classList.add('leaving'); setTimeout(() => s.el.remove(), 220); }
  $('#view-talia').classList.remove('showing');
  $('.talia-stage').prepend($('#talia-orb')); // the light takes the centre again
}
function taliaBefore() {
  const n = taliaThread().length, b = $('#talia-before');
  b.hidden = !n; b.textContent = t('Earlier today ({n})', { n });
}
function taliaThreadOpen(open) {
  const box = $('#talia-thread');
  box.hidden = !open; $('#talia-before').setAttribute('aria-expanded', open ? 'true' : 'false');
  if (!open) { $('#talia-before').focus(); return; }
  const list = $('#talia-thread-list'); list.textContent = '';
  const items = taliaThread();
  for (const it of items) {
    const a = document.createElement('article'); a.className = 'talia-past';
    const when = new Date(it.at).toLocaleTimeString(LOCALE.length ? LOCALE : 'en-US', { hour: '2-digit', minute: '2-digit' });
    a.innerHTML = `<p class="talia-past-said small"><span class="no-i18n">${it.said ? esc('« ' + it.said + ' »') + ' · ' : ''}${esc(when)}</span></p>`
      + (it.parts || []).map(p => p.failed ? `<p class="no-i18n">${esc(p.text)}</p>` : `<div class="no-i18n md">${md(p.text)}</div>`).join('');
    list.append(a);
  }
  taliaFold(list);
  if (!items.length) list.innerHTML = `<p class="muted">${esc(t('Nothing yet today.'))}</p>`;
  $('#talia-thread h3').focus();
}
/**
 * 1.225.0 (lot 5 of docs/design/talia/presence.md): Talia's small light, on every view but hers and the chat's (which has
 * its own microphone): it shows her state; a touch speaks to her from where you are (the answer is said; its cards wait
 * on her screen, and a dot says so); with that dot, at rest, a touch opens her screen.
 */
function taliaMini(view) {
  const m = $('#talia-mini'); if (!m) return;
  m.hidden = view === 'talia' || view === 'chat';
  if (view === 'talia') m.querySelector('.talia-mini-dot').hidden = true;
  if (m.dataset.wired) return;
  m.dataset.wired = '1';
  m.onclick = () => {
    const dot = m.querySelector('.talia-mini-dot');
    if (!dot.hidden && m.dataset.state === 'veille') { location.hash = '#talia'; return; }
    taliaToggle().catch(e => taliaSet('erreur', e.message));
  };
}
/**
 * 1.224.0 (lot 4 of docs/design/talia/presence.md): « For you » and « Objectives » as Talia's own lists, in a panel on her
 * screen, not other pages. « For you » is one list, the oldest first: requests (decision cards), agents' questions (one
 * line per option), gestures only you make. « Objectives »: those launched, where each is, « Stop » for one that runs.
 */
async function taliaList(kind) {
  const box = $('#talia-list'), items = $('#talia-list-items');
  if (!box.hidden && box.dataset.kind === kind) { taliaListClose(); return; }
  if (!$('#talia-thread').hidden) taliaThreadOpen(false);
  box.dataset.kind = kind; box.hidden = false;
  $('#talia-todo').setAttribute('aria-expanded', kind === 'todo' ? 'true' : 'false');
  $('#talia-goals').setAttribute('aria-expanded', kind === 'goals' ? 'true' : 'false');
  $('#talia-list-h').textContent = t(kind === 'todo' ? 'For you' : 'Objectives');
  const all = $('#talia-list-all');
  all.href = kind === 'todo' ? '#' + 'inbox' : '#pilotage';
  all.textContent = t(kind === 'todo' ? 'Everything in the inbox' : 'Everything in Pilotage');
  all.onclick = kind === 'goals' ? () => { try { localStorage.setItem('pilotTab', 'chantiers'); } catch {} } : null;
  items.innerHTML = `<p class="muted">${esc(t('Loading…'))}</p>`;
  $('#talia-list-h').focus();
  try { await (kind === 'todo' ? taliaTodoList(items) : taliaGoalList(items)); }
  catch (e) { items.innerHTML = `<p class="muted">${esc(e.message)}</p>`; }
}
function taliaListClose() {
  const box = $('#talia-list'), kind = box.dataset.kind;
  box.hidden = true;
  for (const id of ['#talia-todo', '#talia-goals']) $(id).setAttribute('aria-expanded', 'false');
  $(kind === 'goals' ? '#talia-goals' : '#talia-todo').focus();
}
async function taliaTodoCount(n) {
  if (n == null) { try { n = (await api('api/talia/todo')).items.length; } catch { return; } }
  const b = $('#talia-todo-n'); b.textContent = n > 99 ? '99+' : String(n); b.hidden = !n;
}
async function taliaTodoList(box) {
  const { items } = await api('api/talia/todo');
  taliaTodoCount(items.length);
  box.textContent = '';
  if (!items.length) { box.innerHTML = `<p class="muted">${esc(t('Nothing waits for you.'))}</p>`; return; }
  const again = () => setTimeout(() => { if (!$('#talia-list').hidden && $('#talia-list').dataset.kind === 'todo') taliaTodoList(box).catch(() => {}); }, 1200);
  for (const it of items) {
    const a = document.createElement('article'); a.className = 'talia-past talia-todo-item'; a.dataset.kind = it.kind;
    if (it.kind === 'approval') { a.innerHTML = `<p class="talia-past-said small">${esc(t('A request to approve'))}</p>`; taliaDecision(a, it.approval); }
    else if (it.kind === 'question') {
      a.innerHTML = `<p class="talia-past-said small no-i18n">${esc(it.question.project)}</p><p class="no-i18n">${esc(it.question.say)}</p>`;
      taliaOptions(a, it.question);
      if (it.question.kind === 'permission') a.insertAdjacentHTML('beforeend', `<a class="btn btn-quiet small" href="#pilotage">${esc(t('Open on the board'))}</a>`);
    } else if (it.kind === 'gesture') { a.classList.add('talia-only-you'); a.append(taliaGestureCard(it.gesture, again)); }
    box.append(a);
  }
}
async function taliaGoalList(box) {
  const [ag, jb] = await Promise.allSettled([api('api/agents'), api('api/jobs')]);
  const st = AB_GOAL_STATE(), goals = ag.status === 'fulfilled' ? (ag.value.goals || []).slice(0, 12) : [];
  const dirs = jb.status === 'fulfilled' ? (jb.value.directives || []).slice(0, 8) : [];
  box.textContent = '';
  if (!goals.length && !dirs.length) { box.innerHTML = `<p class="muted">${esc(t('No objective yet: tell Talia what you want reached.'))}</p>`; return; }
  for (const g of goals) {
    const a = document.createElement('article'); a.className = 'talia-past talia-goal' + (g.active ? ' running' : '');
    const ok = (g.result || []).filter(r => r.ok).length, n = (g.result || []).length;
    a.innerHTML = `<div class="talia-goal-top"><b class="no-i18n">${esc(g.title)}</b><span class="talia-goal-st">${esc(st[g.state] || g.state)}</span></div>`
      + `<p class="talia-past-said small"><span class="no-i18n">${esc(g.project)}</span> · ${esc(t('run {n} of {max}', { n: g.runs, max: g.max_runs }))}${n ? ' · ' + esc(t('{ok} of {n} checks pass', { ok, n })) : ''}</p>`
      + (g.why ? `<p class="small no-i18n">${esc(String(g.why).slice(0, 240))}</p>` : '');
    if (g.active) {
      const stop = document.createElement('button'); stop.type = 'button'; stop.className = 'btn small'; stop.textContent = t('Stop');
      stop.onclick = async () => {
        stop.disabled = true;
        try { await post(`api/agents/goals/${g.id}/stop`); stop.replaceWith(Object.assign(document.createElement('p'), { className: 'small', textContent: t('Stopped.') })); }
        catch (e) { stop.disabled = false; toast(e.message); }
      };
      a.append(stop);
    }
    box.append(a);
  }
  for (const d of dirs) {
    const total = (d.workers || []).length, done = (d.workers || []).filter(w => ['done', 'failed', 'cancelled'].includes(w.status)).length;
    const a = document.createElement('article'); a.className = 'talia-past talia-goal' + (['running', 'finalizing'].includes(d.status) ? ' running' : '');
    a.innerHTML = `<div class="talia-goal-top"><b class="no-i18n">${esc(d.title)}</b><span class="talia-goal-st">${esc(t(d.status))}</span></div>`
      + `<p class="talia-past-said small">${esc(t('A team of roles'))}${total ? ' · ' + esc(t('{ok} of {n} done', { ok: done, n: total })) : ''}</p>`;
    box.append(a);
  }
}
function taliaCard(title, secs, html, cls = '', keep = null) {
  const card = document.createElement('div'); card.className = 'talia-card ' + cls;
  card.innerHTML = `<div class="talia-card-head"><b class="no-i18n">${esc(title)}</b>${secs == null ? '' : `<span class="muted small">${esc(t('{s} s', { s: (secs / 1000).toFixed(1) }))}</span>`}</div>${html}`;
  (talia.shown?.el || taliaShow()).append(card);
  if (keep) talia.shown.parts.push(keep);
  taliaFold(card);
  return card;
}
/** A table shows five rows, then « and N more » that unfolds. */
function taliaFold(box) {
  box.querySelectorAll('.mdcard-table tbody').forEach(tb => {
    const rows = [...tb.rows]; if (rows.length <= 6) return;
    rows.slice(5).forEach(r => { r.hidden = true; });
    const more = document.createElement('button'); more.type = 'button'; more.className = 'btn btn-quiet small talia-more';
    more.textContent = t('And {n} more', { n: rows.length - 5 });
    more.onclick = () => { rows.forEach(r => { r.hidden = false; }); more.remove(); };
    tb.closest('.mdcard').append(more);
  });
}
/**
 * A request that leaves the server (class B, 1.118.0): said « oui » aloud, it is confirmed here with a touch, one button
 * per answer (PRD R158, R268). Driving, the cards are hidden: it waits until you stop.
 */
function taliaConfirm(card, id) {
  const row = document.createElement('div'); row.className = 'talia-confirm';
  // 1.223.0 (lot 3): after the « yes », the main button says the gesture that is left
  row.innerHTML = `<button type="button" class="btn btn-primary" data-d="approve">${esc(t('Tap to confirm'))} <span class="no-i18n">#${id}</span></button><button type="button" class="btn" data-d="reject">${esc(t('Refuse'))}</button>`;
  row.querySelectorAll('button').forEach(b => b.onclick = async () => {
    row.querySelectorAll('button').forEach(x => { x.disabled = true; });
    try {
      const r = await post(`api/approvals/${id}/${b.dataset.d}`);
      row.textContent = String(r.message || t(b.dataset.d === 'reject' ? 'Rejected' : 'Approved')).split('\n')[0];
      if (b.dataset.d === 'approve') taliaDone();
    } catch (e) { row.textContent = e.message; }
  });
  card.append(row);
}
/**
 * A session's question read as a card (1.119.0, J3-5): one button per option, the recommended one first in colour (R268).
 * A touch sends the letter to the session as your answer, as on the board.
 */
function taliaOptions(card, q) {
  const opts = Object.entries(q.options || {});
  if (q.kind !== 'question' || !opts.length) return;
  // 1.223.0 (lot 3): one line per option, full width, its letter in a pill (said by its words, the letter stays on screen);
  // the chosen one stays lit, the others fade, then the answer is written under them
  const row = document.createElement('div'); row.className = 'talia-confirm talia-opts-list';
  for (const [k, v] of opts) {
    const b = document.createElement('button'); b.type = 'button'; b.className = 'talia-opt' + (k === q.recommended ? ' talia-opt-rec' : '');
    b.innerHTML = `<span class="talia-opt-k no-i18n" aria-hidden="true">${esc(k)}</span><span class="no-i18n">${esc(v)}</span>${k === q.recommended ? `<span class="talia-opt-tag">${esc(t('Recommended'))}</span>` : ''}`;
    b.setAttribute('aria-label', `${k}: ${v}`);
    b.onclick = async () => {
      row.querySelectorAll('button').forEach(x => { x.disabled = true; x.classList.toggle('chosen', x === b); });
      const note = document.createElement('p'); note.className = 'small talia-opt-note'; row.after(note);
      try { await post(`api/agents/s/${encodeURIComponent(q.id)}/reply`, { text: k }); note.textContent = t('Sent to the session: {text}', { text: k }); }
      catch (e) { note.textContent = e.message; }
    };
    row.append(b);
  }
  card.append(row);
}
/**
 * 1.223.0 (lot 3): a request read back, as a decision card: how to say yes, written (never a class letter); what, in one
 * sentence; what will leave, on a calm surface; a button that names the action. In the app only (c): no approve button,
 * one that opens the app's approvals.
 */
function taliaDecision(card, a) {
  const how = { a: t('Say yes · can be undone for 10 s'), b: t('Say yes, then tap the card'), c: t('In the app only') }[a.how] || '';
  const box = document.createElement('div'); box.className = 'talia-decide'; box.dataset.how = a.how;
  box.innerHTML = `<p class="talia-how"><span class="talia-pill" aria-hidden="true"></span>${esc(how)}</p><p class="talia-what no-i18n">${esc(a.what)}</p>`
    + (a.detail ? `<p class="talia-detail no-i18n">${esc(a.detail)}</p>` : '');
  const row = document.createElement('div'); row.className = 'talia-confirm';
  if (a.how === 'c') {
    const go = document.createElement('a'); go.className = 'btn'; go.href = '#chat'; go.textContent = t('Open in the app'); row.append(go);
  } else {
    const short = a.what.length > 48 ? a.what.slice(0, 47) + '…' : a.what;
    row.innerHTML = `<button type="button" class="btn btn-primary" data-d="approve"></button><button type="button" class="btn" data-d="reject">${esc(t('Refuse'))}</button>`;
    row.firstChild.textContent = t('Yes: {what}', { what: short });
    row.querySelectorAll('button').forEach(b => b.onclick = async () => {
      row.querySelectorAll('button').forEach(x => { x.disabled = true; });
      try { const r = await post(`api/approvals/${a.id}/${b.dataset.d}`); row.textContent = String(r.message || t(b.dataset.d === 'reject' ? 'Rejected' : 'Approved')).split('\n')[0]; if (b.dataset.d === 'approve') taliaDone(); taliaTodoCount(); }
      catch (e) { row.textContent = e.message; }
    });
  }
  box.append(row);
  card.append(box);
}
/**
 * 1.223.0 (lot 3): what was just approved aloud and is held: its ring of ten seconds, emptying, « say stop to cancel »,
 * and a Cancel button. At the end, « Gone ahead. »; cancelled, what the server says (« nothing went out »).
 */
async function taliaHeld() {
  let held = [];
  try { held = (await api('api/approvals')).held || []; } catch { return; }
  const now = Date.now() / 1000;
  for (const h of held.filter(x => +x.hold_until > now)) {
    const left = Math.max(0, +h.hold_until - now);
    const card = taliaCard(t('Approved by voice'), null, `<p class="no-i18n">${esc(String(h.summary).split('\n')[0])}</p><div class="talia-hold" role="progressbar" aria-label="${esc(t('Time left to cancel'))}"><i></i></div><p class="small talia-hold-say">${esc(t('Say « stop » to cancel.'))}</p>`, 'talia-held');
    if (talia.shown) talia.shown.held = true;
    const bar = card.querySelector('.talia-hold i');
    bar.style.animationDuration = left.toFixed(2) + 's';
    const row = document.createElement('div'); row.className = 'talia-confirm';
    const cancel = document.createElement('button'); cancel.type = 'button'; cancel.className = 'btn'; cancel.textContent = t('Cancel');
    row.append(cancel); card.append(row);
    const end = setTimeout(() => { card.querySelector('.talia-hold-say').textContent = t('Gone ahead.'); row.remove(); card.querySelector('.talia-hold').remove(); taliaDone(); }, left * 1000);
    card.addEventListener('talia-stopped', e => { clearTimeout(end); card.querySelector('.talia-hold-say').textContent = e.detail || t('Stopped.'); row.remove(); card.querySelector('.talia-hold')?.remove(); });
    cancel.onclick = async () => {
      clearTimeout(end); cancel.disabled = true;
      let say = t('Stopped.');
      try { say = (await post('api/talia/stop', {})).say || say; } catch {}
      card.querySelector('.talia-hold-say').textContent = say; row.remove(); card.querySelector('.talia-hold')?.remove();
    };
  }
}
/**
 * A gesture only you make (1.129.0, J3-6): what, where, the exact command to copy, the pipeline's link; « Done » or « Drop ».
 * Nothing here runs it.
 */
function taliaGestureCard(g, onClose) {
  const box = document.createElement('div'); box.className = 'talia-gesture'; box.dataset.id = g.id;
  const kinds = { push: t('Push'), merge: t('Merge'), label: t('Label'), deploy: t('Deploy'), script: t('Script'), other: t('Gesture') };
  const where = [g.machine, g.project].filter(Boolean).join(' · ');
  const link = /^https?:\/\//i.test(g.link || '') ? `<a class="no-i18n" href="${esc(g.link)}" target="_blank" rel="noopener noreferrer">${esc(g.link)}</a>` : '';
  box.innerHTML = `<div class="talia-card-head"><b class="no-i18n">${esc(g.title)}</b><span class="chip">${esc(kinds[g.kind] || kinds.other)}</span></div>`
    + (where ? `<p class="muted small no-i18n">${esc(where)}</p>` : '')
    + (g.command ? `<pre class="talia-gesture-cmd no-i18n"><code>${esc(g.command)}</code></pre>` : '')
    + (link ? `<p class="small">${link}</p>` : '')
    + (g.on && +g.due > Date.now() / 1000 ? `<p class="small">${esc(t('Reminded when « {name} » receives an event', { name: g.on }))}</p>` : '')
    + (g.source ? `<p class="muted small">${esc(t('Prepared by {who}', { who: g.source }))}</p>` : '');
  const row = document.createElement('div'); row.className = 'talia-confirm';
  if (g.command) {
    const c = document.createElement('button'); c.type = 'button'; c.className = 'btn'; c.textContent = t('Copy the command');
    c.onclick = async () => { try { await navigator.clipboard.writeText(g.command); toast(t('Copied')); } catch { toast(t('Copy did not work in this browser.')); } };
    row.append(c);
  }
  for (const [d, label, cls] of [['done', t('Done'), 'btn btn-primary'], ['drop', t('Not to do'), 'btn btn-quiet']]) {
    const b = document.createElement('button'); b.type = 'button'; b.className = cls; b.textContent = label;
    b.onclick = async () => {
      row.querySelectorAll('button').forEach(x => { x.disabled = true; });
      try { await post(`api/gestures/${g.id}/${d}`); row.textContent = d === 'done' ? t('Marked done.') : t('Set aside.'); if (d === 'done') taliaDone(); onClose?.(); }
      catch (e) { row.textContent = e.message; }
    };
    row.append(b);
  }
  box.append(row);
  return box;
}
/** The gestures that wait, on Talia's screen (hidden when none). */
async function taliaGestures() {
  const r = await api('api/gestures');
  const list = $('#talia-gesture-list'); list.textContent = '';
  for (const g of r.waiting || []) list.append(taliaGestureCard(g, () => setTimeout(() => taliaGestures().catch(() => {}), 800)));
  $('#talia-gestures').hidden = !(r.waiting || []).length;
}
/** Stops what Talia is doing: the recording (dropped), the voice, the hands-free loop for this turn. */
/** The Android app says when the phone's voice has finished (MainActivity.spoken). */
// taliaToggle is global already (a classic script): the app calls it for its « Speak » shortcut and the headset button
window.taliaSpokenNative = id => { if (talia.native?.id === id) { const d = talia.native.done; talia.native = null; d(); } };
function taliaHalt() {
  if (talia.rec) { const r = talia.rec; talia.rec = null; r.dropped = true; try { r.media.stop(); } catch {} clearInterval(r.watch); }
  taliaMic(true);
  if (window.speechSynthesis) speechSynthesis.cancel();
  if (talia.native) { try { window.TaliaNative.stop(); } catch {} window.taliaSpokenNative(talia.native.id); }
  if (talia.piper) { const p = talia.piper; talia.piper = null; try { p.src.stop(); } catch {} p.done(); }
  talia.stopped = true;
  taliaSet('veille');
  taliaStop(false);
}
/**
 * The answer as it is written (1.132.0): the chat's stream; each text piece goes to onText. Returns what /api/chat returns.
 */
async function taliaChat(body, onText) {
  const res = await fetch('api/chat', { method: 'POST', credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', 'X-Talixio': '1', Accept: 'text/event-stream' }, body: JSON.stringify({ ...body, stream: true }) });
  if (res.status === 401) { showLogin(); throw new Error(t('Please sign in.')); }
  if (!res.ok || !res.body) throw new Error(t('Server error (HTTP {code})', { code: res.status }));
  if ((res.headers.get('Content-Type') || '').includes('application/json')) return res.json(); // an answer in one piece
  const reader = res.body.getReader(), dec = new TextDecoder(); let buf = '', done = null;
  while (true) {
    const { value, done: end } = await reader.read();
    if (end) break;
    buf += dec.decode(value, { stream: true });
    let i;
    while ((i = buf.indexOf('\n\n')) >= 0) {
      const block = buf.slice(0, i); buf = buf.slice(i + 2);
      const ev = (block.match(/^event: (.*)$/m) || [])[1], data = (block.match(/^data: (.*)$/m) || [])[1];
      if (!ev || !data) continue;
      const d = JSON.parse(data);
      if (ev === 'text') onText(d.text);
      else if (ev === 'tool') onText('\n\n');
      else if (ev === 'done') done = d;
      else if (ev === 'fail') throw new Error(d.error);
    }
  }
  if (!done) throw new Error(t('The connection was interrupted. The answer will appear when ready.'));
  return done;
}
/**
 * Talia speaks as the answer is written (1.132.0): each sentence of the spoken part (before « --- ») is said once it is
 * complete, while the rest is still coming. At the end, what was not said yet of the final answer is said; if the answer
 * was rewritten on the way (another model took over), nothing is said twice.
 */
function taliaSpeech() {
  let raw = '', done = 0, said = '', cut = false, chain = Promise.resolve();
  const say = s => { said = (said + ' ' + s).trim(); chain = chain.then(() => { if (talia.stopped) return; taliaSet('parle'); return taliaSay(s); }); };
  return {
    feed(delta) {
      if (cut) return;
      raw += delta;
      const parts = raw.split(/\n\s*-{3,}\s*(?:\n|$)/);
      if (parts.length > 1) cut = true;
      const head = parts[0];
      if ((head.match(/```/g) || []).length % 2) return; // inside a code block: wait for its end
      const clean = taliaSpoken(head);
      const rest = clean.slice(done);
      const m = cut ? [rest] : rest.match(/^[\s\S]*?[.!?…](?=\s)(?:[\s\S]*[.!?…](?=\s))?/);
      if (!m || !m[0].trim()) return;
      done += m[0].length;
      say(m[0].trim());
    },
    finish(final) {
      const f = String(final || '').trim();
      if (!said) say(f);
      else if (f.startsWith(said) && f.slice(said.length).trim()) say(f.slice(said.length).trim());
      return chain;
    },
  };
}
/** The sentence heard, in one request (1.131.0): the audio goes with the request and is never kept. */
async function taliaHear(blob, ext) {
  const fd = new FormData(); fd.append('file', blob, `talia-${Date.now()}.${ext}`); fd.append('space', String(state.space ?? 0));
  const res = await fetch('api/talia/hear', { method: 'POST', body: fd, headers: { 'X-Talixio': '1' }, credentials: 'same-origin' });
  let d = {}; try { d = await res.json(); } catch {}
  if (res.status === 401) showLogin();
  if (!res.ok) throw new Error(d.error || t('Transcription failed (HTTP {code})', { code: res.status }));
  return { text: d.text || '', ms: d.ms ?? null };
}
/**
 * The microphone stays open between sentences (1.131.0): asking for it again each time cost a moment on phones. It is let
 * go 20 seconds after Talia goes idle, when you leave the page or the app, and on Stop.
 */
function taliaMic(release) {
  clearTimeout(talia.micTimer);
  if (release === 'later') { talia.micTimer = setTimeout(() => taliaMic(true), 20000); return; }
  if (release && talia.stream) { talia.stream.getTracks().forEach(tr => tr.stop()); talia.stream = null; talia.level = null; }
}
document.addEventListener('visibilitychange', () => { if (document.hidden && !talia.rec) taliaMic(true); });
window.addEventListener('hashchange', () => { if (!location.hash.startsWith('#talia') && !talia.rec) taliaMic(true); });
async function taliaTurn(r) {
  const blob = new Blob(r.chunks, { type: r.media.mimeType || 'audio/webm' });
  if (blob.size < 800 || !r.spoke) { taliaSet('veille', r.spoke ? t('Nothing was recorded. Tap and speak.') : t('Tap and speak.')); return; }
  const trial = $('#talia-trial').checked, t0 = performance.now();
  talia.heardMs = null;
  talia.stopped = false;
  taliaSet('pense', t('Transcribing…'));
  const ext = blob.type.includes('mp4') ? 'm4a' : blob.type.includes('ogg') ? 'ogg' : 'webm';
  let said = '', results = null;
  if (trial) {
    const info = await uploadFile(blob, `talia-${Date.now()}.${ext}`, '');
    results = (await post('api/talia/trial', { id: info.id, space: state.space })).results;
    said = (results.find(x => x.text) || {}).text || '';
  } else { const h = await taliaHear(blob, ext); said = h.text; talia.heardMs = h.ms; }
  const heard = performance.now() - t0;
  if (talia.stopped) return;
  const turn = talia.turnN = (talia.turnN || 0) + 1, show = () => { if (talia.shown?.turn !== turn) { taliaShow(said); talia.shown.turn = turn; } };
  if (results) show();
  if (results) for (const x of results) taliaCard(x.label, x.ms, `<p class="no-i18n">${esc(x.error || x.text || t('Nothing was recognised.'))}</p>`, x.error ? 'failed' : '');
  if (!said) { taliaSet('veille', t('Nothing was recognised.')); return; }
  $('#talia-sub').textContent = '« ' + said + ' »';
  if (taliaIsStop(said)) { await taliaStop(true); return; }
  // 1.223.0 (lot 3): « silence » quiets Talia and cancels nothing; « répète » says the last answer again (no new turn)
  if (taliaIsSilence(said)) { taliaSet('veille', t('Quiet. Nothing was cancelled.')); return; }
  if (taliaIsRepeat(said)) {
    if (!talia.lastSpoken) { taliaSet('veille', t('Nothing to repeat yet.')); return; }
    $('#talia-sub').textContent = talia.lastSpoken; taliaSet('parle'); await taliaSay(talia.lastSpoken); taliaSet('veille'); return;
  }
  const drive = taliaDriveWord(said);
  if (drive === 'on') {
    taliaDriving(true);
    const say = t('Driving mode: I tell you everything, nothing to read. Say « I have arrived » at the end.');
    $('#talia-sub').textContent = say; taliaSet('parle'); await taliaSay(say); taliaSet('veille'); return;
  }
  if (drive === 'off') { taliaDriving(false); said = t("What's waiting for me?"); }
  const meeting = taliaMeetingWord(said);
  if (meeting === 'start') { // 1.206.0 (R253): the people in the room are told it is recorded, and how it ends
    const say = t('Recording the meeting: tell everyone in the room that it is recorded. At the end, say « fin de la réunion » to me, or tap « Summarise meeting ».');
    $('#talia-sub').textContent = say; taliaSet('parle'); await taliaSay(say); taliaSet('veille');
    await startRecording({ live: true }); taliaMeetingBar(); return; // 1.221.0: it stays on Talia's screen
  }
  if (meeting === 'end') { // 1.206.0: the meeting ends by voice: summarised as with the button
    const on = !!rec.media;
    const say = on ? t('Meeting over: I summarise it, the summary comes in the chat.') : t('No meeting is being recorded.');
    $('#talia-sub').textContent = say; taliaSet('parle'); await taliaSay(say); taliaSet('veille');
    if (on) { await finishRecording(true); taliaMeetingBar(); }
    return;
  }
  taliaSet('pense');
  const t1 = performance.now();
  const speech = taliaSpeech();
  // 1.167.0: a long wait shows itself (« still thinking… 12 s ») instead of looking stuck
  const tick = setInterval(() => { const s = Math.round((performance.now() - t1) / 1000);
    if (s >= 5 && $('#talia-orb').dataset.state === 'pense') $('#talia-state').textContent = t('Still thinking… {s} s', { s }); }, 1000);
  let out;
  try { out = await taliaChat({ text: said, voice: true, drive: $('#talia-drive').checked, space: state.space, ...(rec.live && rec.id ? { live: rec.id } : {}), ...($('#talia-quick')?.checked ? { tier: 'fast' } : {}) }, d => speech.feed(d)); }
  finally { clearInterval(tick); }
  const answered = performance.now() - t1;
  if (talia.stopped) return;
  const reply = [...(out.messages || [])].reverse().find(m => m.role === 'assistant');
  const content = reply ? String(reply.content) : '';
  taliaTimes(heard, answered, reply?.meta?.model, { transcribed: talia.heardMs, first: out.timing?.first_ms });
  if (!content.trim()) { // 1.167.0: no answer came back: said, never a silent return to rest
    const say = t('No answer came back. Look in the chat: it shows the answer when it arrives, or why it failed.');
    show(); taliaCard('Talia', answered, `<p>${esc(say)} <a href="#chat">${esc(t('See it in the chat'))}</a></p>`, 'failed', { text: say, failed: true });
    taliaCheck().catch(() => {}); // 1.203.0: the check says why, when the cause is on this server
    $('#talia-sub').textContent = say; taliaSet('parle'); await taliaSay(say); taliaSet('erreur', say); return;
  }
  show();
  const card = taliaCard('Talia', trial ? answered : null, `<div class="no-i18n md">${md(content)}</div>`, 'talia-answer', { text: content });
  if (reply?.meta?.confirm || reply?.meta?.question || reply?.meta?.gesture || reply?.meta?.approval) talia.shown.held = true; // a decision waits: it stays
  if (reply?.meta?.confirm) taliaConfirm(card, +reply.meta.confirm);
  if (reply?.meta?.question) taliaOptions(card, reply.meta.question);
  if (reply?.meta?.approval) taliaDecision(card, reply.meta.approval);
  if (reply?.meta?.gesture) card.append(taliaGestureCard(reply.meta.gesture, () => taliaGestures().catch(() => {})));
  if (reply?.meta?.waiting === 'gesture_done') taliaGestures().catch(() => {});
  if (trial) {
    $('#talia-measure-box').hidden = false;
    const row = document.createElement('tr');
    const cells = [said, results.map(x => `${x.label} ${x.error ? '✕' : (x.ms / 1000).toFixed(1) + ' s'}`).join(' · '), (answered / 1000).toFixed(1) + ' s', ((heard + answered) / 1000).toFixed(1) + ' s'];
    for (const c of cells) { const td = document.createElement('td'); td.className = 'no-i18n'; td.textContent = c; row.append(td); }
    $('#talia-measures tbody').prepend(row);
  }
  const spoken = taliaSpoken(content);
  talia.lastSpoken = spoken;
  $('#talia-sub').textContent = spoken;
  taliaSet('parle');
  const waiting = reply?.meta?.question ? Promise.resolve('answer') : taliaWaits(); // asked while Talia speaks (1.131.0)
  await speech.finish(spoken);
  if (talia.stopped) return;
  const waits = await waiting;
  if (waits === 'stop') taliaHeld().catch(() => {}); // 1.223.0: the ten seconds, visible
  if (waits) {
    taliaSet('attend', waits === 'stop' ? t('Say « stop » to cancel.') : undefined);
    // the microphone is still open (1.131.0): a short pause lets the « your turn » tone play out before listening, so it is
    // heard, and not recorded as the start of your answer
    if ($('#talia-loop').checked) { await new Promise(res => setTimeout(res, 400)); if (!talia.stopped) await taliaListen(); }
  } else taliaSet('veille');
}
/** Records until tapped again, or, hands-free, until 1.1 s of silence after you spoke (30 s at most). */
async function taliaListen() {
  if (!navigator.mediaDevices?.getUserMedia || !window.MediaRecorder) { taliaSet('erreur', t('Dictation needs a recent browser over HTTPS.')); return; }
  let stream = talia.stream?.active ? talia.stream : null;
  if (!stream) {
    try { stream = talia.stream = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } }); talia.level = null; }
    catch { taliaSet('erreur', t('Microphone access was refused.')); return; }
  }
  if (window.speechSynthesis) speechSynthesis.cancel();
  const type = ['audio/webm;codecs=opus', 'audio/mp4', 'audio/ogg;codecs=opus'].find(ty => MediaRecorder.isTypeSupported(ty)) || '';
  const media = new MediaRecorder(stream, type ? { mimeType: type, audioBitsPerSecond: 32000 } : undefined);
  const r = { media, chunks: [], stream, spoke: false, quiet: 0, started: Date.now() };
  media.ondataavailable = e => e.data.size && r.chunks.push(e.data);
  media.onstop = () => { clearInterval(r.watch); if (!r.dropped) taliaTurn(r).catch(e => taliaSet('erreur', e.message)); };
  try { // the level of the voice, to find the end of the sentence (and whether anything was said at all)
    const ac = talia.ac ||= new (window.AudioContext || window.webkitAudioContext)();
    if (ac.state === 'suspended') ac.resume().catch(() => {});
    if (!talia.level) { const a = ac.createAnalyser(); a.fftSize = 1024; ac.createMediaStreamSource(stream).connect(a); talia.level = a; } // one per open microphone
    const an = talia.level;
    const buf = new Uint8Array(an.fftSize);
    r.watch = setInterval(() => {
      an.getByteTimeDomainData(buf);
      let sum = 0; for (const v of buf) sum += (v - 128) * (v - 128);
      const rms = Math.sqrt(sum / buf.length), loud = rms > 6;
      $('#talia-orb').style.setProperty('--talia-level', Math.min(1, rms / 40).toFixed(2)); // 1.220.0: the ring follows the real voice
      if (loud) { r.spoke = true; r.quiet = 0; } else r.quiet += 100;
      const hands = $('#talia-loop').checked;
      if (talia.rec === r && ((hands && r.spoke && r.quiet >= 1100) || Date.now() - r.started > 30000 || (hands && !r.spoke && Date.now() - r.started > 8000))) { talia.rec = null; media.stop(); }
    }, 100);
  } catch { r.spoke = true; } // no level to read: the tap ends the sentence
  talia.rec = r;
  media.start(250); taliaSet('ecoute');
}
async function taliaToggle() {
  if (talia.rec) { const r = talia.rec; talia.rec = null; r.spoke = true; r.media.stop(); return; }
  if (['pense', 'parle'].includes($('#talia-orb').dataset.state)) { taliaHalt(); return; }
  await taliaListen();
}
async function loadTalia() {
  taliaGestures().catch(() => {});
  taliaMeetingBar();
  if (window.TaliaNative?.wakeIsOn) $('#talia-wake').checked = !!window.TaliaNative.wakeIsOn();
  taliaCtx(); talia.todoAt = Date.now(); taliaTodoCount();
  if (talia.wired) return;
  talia.wired = true;
  $('#talia-settings').innerHTML = icon('settings');
  $('#talia-todo .talia-dock-i').innerHTML = icon('inbox');
  $('#talia-goals .talia-dock-i').innerHTML = icon('gauge');
  $('#talia-todo').href = '#' + 'inbox'; // the inbox is the script's own (built by it)
  // 1.224.0 (lot 4): « For you » and « Objectives » open Talia's own lists; a click with a modifier still opens the page
  for (const [id, kind] of [['#talia-todo', 'todo'], ['#talia-goals', 'goals']]) {
    $(id).setAttribute('aria-controls', 'talia-list'); $(id).setAttribute('aria-expanded', 'false');
    $(id).onclick = e => { if (e.metaKey || e.ctrlKey || e.shiftKey || e.button) return; e.preventDefault(); taliaList(kind); };
  }
  $('#talia-list-close').onclick = () => taliaListClose();
  // Escape closes the list, even once its button was used up (the focus then falls back to the page)
  $('#view-talia').addEventListener('keydown', e => { if (e.key === 'Escape' && !$('#talia-list').hidden && $('#talia-sheet').hidden) { e.stopPropagation(); taliaListClose(); } });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && !$('#view-talia').hidden && !$('#talia-list').hidden && $('#talia-sheet').hidden && document.activeElement === document.body) taliaListClose(); });
  try { $('#talia-buzz').checked = localStorage.getItem('taliaBuzz') !== '0'; } catch {}
  $('#talia-buzz').onchange = e => { try { localStorage.setItem('taliaBuzz', e.target.checked ? '1' : '0'); } catch {} };
  $('#talia-settings').onclick = () => taliaSheet($('#talia-sheet').hidden);
  $('#talia-sheet-close').onclick = () => taliaSheet(false);
  $('#talia-sheet').addEventListener('keydown', e => { if (e.key === 'Escape') { e.stopPropagation(); taliaSheet(false); } });
  taliaFirst();
  $('#talia-orb').onclick = () => taliaToggle().catch(e => taliaSet('erreur', e.message));
  $('#talia-stop').onclick = () => taliaHalt();
  $('#talia-drive').onchange = e => taliaDriving(e.target.checked);
  taliaAndroid().catch(() => {});
  taliaWakeRow();
  taliaVoices().catch(() => {});
  // 1.200.0: « Quick answers »: what is said aloud goes to the fast model (Settings → Model and budget), kept on this device
  try { $('#talia-quick').checked = localStorage.getItem('taliaQuick') === '1'; } catch {}
  $('#talia-quick').onchange = e => { try { localStorage.setItem('taliaQuick', e.target.checked ? '1' : '0'); } catch {} };
  $('#talia-check').onclick = () => taliaCheck().catch(e => toast(e.message));
  // 1.222.0: the day's thread: « Earlier today », or pull the screen down from the top; Escape closes it
  taliaBefore();
  $('#talia-before').onclick = () => taliaThreadOpen($('#talia-thread').hidden);
  $('#talia-thread-close').onclick = () => taliaThreadOpen(false);
  $('#talia-thread').addEventListener('keydown', e => { if (e.key === 'Escape') { e.stopPropagation(); taliaThreadOpen(false); } });
  const hold = () => { if (talia.shown) { talia.shown.held = true; clearTimeout(talia.tidyT); } };
  for (const ev of ['pointerdown', 'focusin', 'wheel']) $('#talia-results').addEventListener(ev, hold, { passive: true });
  let pull = null;
  $('#view-talia').addEventListener('touchstart', e => { pull = (document.scrollingElement.scrollTop || 0) <= 0 && $('#view-talia').scrollTop <= 0 ? e.touches[0].clientY : null; }, { passive: true });
  $('#view-talia').addEventListener('touchmove', e => {
    if (pull != null && e.touches[0].clientY - pull > 80 && $('#talia-thread').hidden && taliaThread().length) { pull = null; taliaThreadOpen(true); }
  }, { passive: true });
}
/** 1.206.0 (R253): while a meeting is recorded, Talia's screen says so, and how to end it. */
function taliaMeetingBar() {
  const el = $('#talia-meeting'); if (!el) return;
  el.hidden = !rec.media;
  const live = $('#talia-meeting-live'); // 1.221.0: the last line transcribed, as the meeting goes
  live.hidden = !rec.media || !rec.live?.last; live.textContent = rec.live?.last || '';
}
/** 1.167.0: how long hearing and answering took, and the version, under the orb: what to tell when it feels slow. */
function taliaTimes(heard, answered, model, more = {}) {
  const el = $('#talia-times'); if (!el) return;
  el.hidden = false;
  const s = ms => (ms / 1000).toFixed(1);
  // 1.203.0: where the wait went: the transcription alone (the rest of « heard » is the sending), and the first word
  el.textContent = t('Heard in {h} s · answered in {a} s', { h: s(heard), a: s(answered) })
    + (more.transcribed != null ? ' · ' + t('transcription {s} s', { s: s(more.transcribed) }) : '')
    + (more.first != null ? ' · ' + t('first word at {s} s', { s: s(more.first) }) : '')
    + (model ? ' · ' + model : '') + (state.status?.version ? ' · ' + state.status.version : '');
}
/** 1.203.0: « Check Talia »: the server's answer, row by row (what to change when one is the cause). */
async function taliaCheck() {
  const q = new URLSearchParams({ space: String(state.space ?? 0), quick: $('#talia-quick')?.checked ? '1' : '' });
  const { rows } = await api('api/talia/check?' + q), ul = $('#talia-check-list');
  ul.innerHTML = (rows || []).map(r => `<li class="${esc(r.state)} no-i18n" data-key="${esc(r.key)}"><b>${esc(r.label)}</b> <span class="no-i18n">${esc(r.value)}</span>${r.hint ? `<p class="no-i18n">${esc(r.hint)}</p>` : ''}</li>`).join('');
  ul.hidden = false;
}
/** 1.166.0 (J0-3): the voice that reads the answers: this phone's, or one of the server's Piper voices; kept on this device. */
async function taliaVoices() {
  const { voices } = await api('api/talia/voices'), sel = $('#talia-voice');
  const lang = document.documentElement.lang === 'fr' ? 'fr' : 'en';
  const list = (voices || []).slice().sort((a, b) => (b.lang.startsWith(lang) - a.lang.startsWith(lang)) || a.id.localeCompare(b.id));
  sel.innerHTML = `<option value="">${esc(t('This phone\'s voice'))}</option>` + list.map(v => `<option value="${esc(v.id)}" class="no-i18n">${esc(v.name)} · ${esc(v.lang)}</option>`).join('');
  let saved = ''; try { saved = localStorage.getItem('taliaVoice') || ''; } catch {}
  sel.value = list.some(v => v.id === saved) ? saved : '';
  $('#talia-voice-row').hidden = !list.length;
  sel.onchange = () => { try { localStorage.setItem('taliaVoice', sel.value); } catch {} talia.voiceWarned = false; };
}
/** 1.164.0 (J6-1): in the Android app, the wake word « Talia », listened for on the phone by the app (WakeService). */
function taliaWakeRow() {
  const n = window.TaliaNative;
  if (!n?.wakeSupported?.()) return;
  $('#talia-wake-row').hidden = false;
  $('#talia-wake').checked = !!n.wakeIsOn();
  $('#talia-wake').onchange = e => { n.wake(e.target.checked); setTimeout(() => { $('#talia-wake').checked = !!n.wakeIsOn(); }, 3000); };
}
/** « 1.10.0 » > « 1.9.3 » */
const newerVersion = (a, b) => { const x = String(a).split('.').map(Number), y = String(b).split('.').map(Number); for (let i = 0; i < 3; i++) if ((x[i] || 0) !== (y[i] || 0)) return (x[i] || 0) > (y[i] || 0); return false; };
/**
 * The Android app (1.126.1, J6-3): on an Android phone in the browser, a link to the APK this server holds; in the app, the
 * update when the server holds a newer version.
 */
async function taliaAndroid() {
  const box = $('#talia-android');
  const info = await api('api/talia/app');
  if (!window.TaliaNative) taliaGet(info).catch(() => {}); // 1.219.0: where to get Talia, on the phone and the PC
  if (!info.available) return;
  const mine = window.TaliaNative?.version?.() || '';
  const link = text => `<a href="api/talia/app.apk" download>${esc(text)}</a>`;
  if (mine && newerVersion(info.version, mine)) box.innerHTML = link(t('Update Talia for Android to version {v}', { v: info.version }));
  else if (!mine && /Android/i.test(navigator.userAgent)) box.innerHTML = link(t('Get Talia for Android (version {v})', { v: info.version }));
  else return;
  box.hidden = false;
}

/**
 * 1.219.0: « Talia on your phone and your PC », on Talia's screen (Fred could not find where to get them): the Android
 * app's link (on a computer, a QR code to open this page on the phone), talia-pc.exe and the command that connects it,
 * or why either is not there yet.
 */
async function taliaGet(app) {
  const pc = await api('api/talia/pc').catch(() => ({ available: false }));
  const onPhone = /Android/i.test(navigator.userAgent), size = n => Math.max(1, Math.round(n / 1048576)) + ' MB';
  const andro = $('#talia-get-android');
  if (app.available) {
    andro.innerHTML = `<a class="btn small" href="api/talia/app.apk" download>${esc(t('Download Talia for Android (version {v})', { v: app.version }))}</a> <span class="muted no-i18n">${esc(size(app.size))}</span>`
      + `<p class="muted">${esc(onPhone ? t('Then open the downloaded file and allow installs from this browser once.') : t('On your phone: open this page signed in (scan the code), tap the link, then open the file and allow installs from the browser once.'))}</p>`
      + (onPhone ? '' : '<div id="talia-get-qr" class="qr talia-get-qr"></div>');
    if (!onPhone) {
      try { await loadScript('vendor/qrcode.js'); const qr = qrcode(0, 'M'); qr.addData(new URL('./#talia', document.baseURI).href); qr.make(); $('#talia-get-qr').innerHTML = qr.createSvgTag({ cellSize: 3, margin: 2, scalable: true }); } catch {}
    }
  } else andro.innerHTML = `<p class="muted">${esc(t('Not on this server yet.'))} <span class="no-i18n">${esc(app.why || '')}</span></p>`;
  const pcBox = $('#talia-get-pc');
  if (pc.available) {
    pcBox.innerHTML = `<a class="btn small" href="api/talia/pc.exe" download>${esc(t('Download talia-pc.exe (version {v})', { v: pc.version }))}</a> <span class="muted no-i18n">${esc(size(pc.size))}</span>`
      + ` <button id="talia-pc-connect" class="btn small btn-quiet" type="button">${esc(t('Connect this PC'))}</button>`
      + `<p class="muted">${esc(t('It listens for « Talia » on the PC\'s microphone and answers aloud; nothing leaves the PC before the word.'))}</p>`;
    $('#talia-pc-connect').onclick = async () => {
      let p; try { p = await post('api/devices/pair'); } catch (e) { toast(e.message); return; }
      $('#talia-pc-cmd').textContent = `talia-pc pair ${new URL('./', document.baseURI).href.replace(/\/$/, '')} ${p.token}`;
      $('#talia-pc-pair').hidden = false;
    };
    $('#talia-pc-copy').onclick = () => navigator.clipboard?.writeText($('#talia-pc-cmd').textContent).then(() => toast(t('Copied')), () => {});
  } else pcBox.innerHTML = `<p class="muted">${esc(t('Not on this server yet.'))} <span class="no-i18n">${esc(pc.why || '')}</span></p>`;
  $('#talia-get').hidden = false;
}

const VIEWS = { chat: null, notifications: loadNotifications, board: loadBoard, library: loadLibrary, tasks: loadTasks, mail: loadMail, people: loadPeople, jobs: loadJobs, apps: loadApps, memory: loadMemory, settings: loadSettings, activity: loadActivity, privacy: loadPrivacy, pilotage: loadPilotage, talia: loadTalia };
function route() {
  const fm = location.hash.match(/^#file\/(\d+)(?:\/p(\d+))?$/); // a document link from a mail
  if (fm) { openCited(+fm[1], +fm[2] || 0); return; }
  const h = location.hash.slice(1) === 'channels' ? 'settings' : location.hash.slice(1).split('/')[0];
  const v = (h in VIEWS) ? h : 'chat';
  for (const k of Object.keys(VIEWS)) $('#view-' + k).hidden = k !== v;
  document.querySelectorAll('.rail a').forEach(a => a.classList.toggle('active', a.dataset.view === v));
  // Routines and Background jobs share one rail entry ("Automations") and switch via the in-page subtabs.
  if (v === 'tasks' || v === 'jobs') document.querySelector('.rail a[data-view=tasks]')?.classList.add('active');
  document.querySelectorAll('.subtabs a').forEach(a => {
    const on = a.dataset.view === v; a.classList.toggle('active', on); a.setAttribute('aria-selected', on ? 'true' : 'false');
  });
  $('#more-btn').classList.toggle('active', ['tasks', 'jobs', 'activity', 'talia'].includes(v));
  taliaMini(v);
  if (document.documentElement.classList.contains('talia-dark') !== (v === 'talia')) { // 1.220.0: Talia's screen is dark unless the light theme is chosen
    document.documentElement.classList.toggle('talia-dark', v === 'talia'); applyTheme();
  }
  closeMore();
  if (v !== 'library') closeViewer();
  if (v !== 'board') { clearTimeout(loadBoard.t); }
  VIEWS[v]?.().catch(e => toast(e.message));
  if (v === 'chat') {
    const slug = (location.hash.match(/^#chat\/([\w-]+)/) || [])[1];
    const sp = slug && state.spaces.find(x => x.slug === slug);
    if (sp && sp.id !== state.space) switchSpace(sp.id, { keepHash: true });
    setTimeout(() => { $('#thread').scrollTop = $('#thread').scrollHeight; }, 0);
  }
}

/** An assistant's badge: the initials of its identifier ("fred-pro" → FP) on a colour of its own, the same everywhere. */
function avatarOf(id) {
  const letters = String(id || '?').split(/[-_.\s]+/).filter(Boolean).slice(0, 2).map(w => w[0].toUpperCase()).join('') || '?';
  let h = 0; for (const ch of String(id)) h = (h * 31 + ch.codePointAt(0)) % 360;
  return { letters, hue: h };
}
const avatarHtml = id => { const a = avatarOf(id); return `<span class="avatar no-i18n" style="--h:${a.hue}" aria-hidden="true">${esc(a.letters)}</span>`; };
const whoHtml = a => `<span class="who"><span class="name no-i18n">${esc(a.name)}</span><span class="aid no-i18n">${esc(a.id)}</span></span>`;
/** The person's other assistants (linked in the admin page): opened signed in, in this tab. The badge shows which one this is. */
function renderAssistants(list = [], me = {}) {
  const mark = $('#brand-mark');
  if (me.id) {
    const a = avatarOf(me.id); mark.classList.add('avatar'); mark.style.setProperty('--h', a.hue); mark.textContent = a.letters;
    mark.title = `${me.name} (${me.id})`;
  }
  mark.disabled = !list.length;
  if (list.length) mark.title = `${me.name || state.status?.name || ''}${me.id ? ` (${me.id})` : ''} · ${t('Switch assistant')}`;
  if (JSON.stringify(list) === JSON.stringify(state.assistants || [])) return;
  state.assistants = list;
  $('#assistant-btn').hidden = !list.length;
  const box = $('#more-assistants'); box.hidden = !list.length;
  box.innerHTML = list.map(a => `<button class="btn" type="button" data-to="${esc(a.id)}">${avatarHtml(a.id)}<span>${esc(t('Open'))} <span class="no-i18n">${esc(a.name)}</span> <span class="muted small no-i18n">${esc(a.id)}</span></span></button>`).join('');
  box.querySelectorAll('[data-to]').forEach(b => b.onclick = () => openAssistant(b.dataset.to));
}
// 1.100.0: one sign-in for all of them. This device keeps, for this assistant, its linked ones (the sign-in page offers
// to come in through one already signed in), and, for the server's root page (Fleet::portal), the assistants it opened.
function rememberAssistants(list = [], me = {}) {
  if (!me.id) return;
  try {
    localStorage.setItem(LSK + 'talixio.links', JSON.stringify({ me: me.id, list: list.map(a => ({ id: a.id, name: a.name, url: a.url })) }));
    let v = JSON.parse(localStorage.getItem('talixio.visited') || '[]'); if (!Array.isArray(v)) v = [];
    const url = location.origin + BASE + '/', old = v.find(a => a && a.id === me.id);
    if (old && old.name === me.name && old.url === url && Date.now() - (old.at || 0) < 3600e3) return;
    v = [{ id: me.id, name: me.name || me.id, url, at: Date.now() }, ...v.filter(a => a && a.id !== me.id)].slice(0, 20);
    localStorage.setItem('talixio.visited', JSON.stringify(v));
  } catch {}
}
// 1.102.0: opened from the QR code another device shows (#pair=<code>): the code is taken off the address at once (not
// kept in the history), then offered on the sign-in page as « Connect this device ».
let pairToken = (location.hash.match(/^#pair=([A-Za-z0-9_-]{20,200})$/) || [])[1] || '';
if (pairToken) history.replaceState(null, '', location.pathname + location.search);
function renderLoginPair() {
  const on = !!pairToken;
  $('#login-pair').hidden = !on; $('#login-form').classList.toggle('pairing', on);
  if (on) setTimeout(() => $('#pair-go').focus());
}
$('#pair-no').onclick = () => { pairToken = ''; renderLoginPair(); $('#password').focus(); };
$('#pair-go').onclick = async () => {
  $('#login-error').textContent = '';
  const btn = $('#pair-go'); btn.disabled = true;
  try {
    await post('api/pair', { token: pairToken });
    pairToken = ''; renderLoginPair();
    await start(); if (!previewId) handleLaunch();
    if (!pwa.standalone) banner(t('This device is connected. Install the app to open it from the home screen?'), t('Install'), () => { banner(''); install(); });
    else offerPasskey();
  } catch (err) {
    $('#login-error').textContent = err.message;
    if (err.status === 401 || err.status === 429) { pairToken = ''; renderLoginPair(); }
  } finally { btn.disabled = false; }
};
/** On the sign-in page: come in through another of the person's assistants, signed in there (it sends a ticket back). */
function renderLoginVia() {
  const box = $('#login-via'); if (!box) return;
  let k = null; try { k = JSON.parse(localStorage.getItem(LSK + 'talixio.links') || 'null'); } catch {}
  const links = (k && k.me && Array.isArray(k.list) ? k.list : []).map(a => {
    try { const u = new URL(String(a.url || '')); if (!/^https?:$/.test(u.protocol)) return null; u.search = '?go=' + encodeURIComponent(k.me); u.hash = ''; return { ...a, href: u.href }; } catch { return null; }
  }).filter(Boolean);
  box.hidden = !links.length;
  box.innerHTML = links.length ? `<p class="muted">${esc(t('Signed in to another of your assistants? Come in through it:'))}</p>`
    + links.map(a => `<a class="btn" href="${esc(a.href)}">${avatarHtml(a.id)}<span class="no-i18n">${esc(a.name || a.id)}</span></a>`).join('') : '';
}
async function openAssistant(id) {
  try { location.href = (await post('api/assistants/go', { to: id })).url; } catch (e) { toast(e.message); }
}
$('#assistant-btn').onclick = $('#brand-mark').onclick = e => {
  e.stopPropagation();
  const menu = $('#assistant-menu'), btn = $('#assistant-btn');
  if (!menu.hidden) { menu.hidden = true; btn.setAttribute('aria-expanded', 'false'); return; }
  const me = state.status?.assistant || {}, cur = { id: me.id || '', name: me.name || state.status?.name || '' };
  menu.innerHTML = `<button class="space-item current" role="menuitem" type="button" aria-current="true" disabled>${cur.id ? avatarHtml(cur.id) : ''}${whoHtml(cur)}</button>`
    + (state.assistants || []).map(a => `<button class="space-item" role="menuitem" type="button" data-to="${esc(a.id)}">${avatarHtml(a.id)}${whoHtml(a)}</button>`).join('');
  menu.querySelectorAll('[data-to]').forEach(b => b.onclick = () => { menu.hidden = true; openAssistant(b.dataset.to); });
  menu.hidden = false; btn.setAttribute('aria-expanded', 'true');
};
document.addEventListener('click', e => { if (!e.target.closest('.brand')) { $('#assistant-menu').hidden = true; $('#assistant-btn').setAttribute('aria-expanded', 'false'); } });

// ---- the account menu, bottom-left of the rail: who you are, plus the settings that belong to you, not to a space ----
function langPref() { try { return localStorage.getItem(LSK + 'talixio.lang') || ''; } catch { return ''; } }
function setLang(v) { try { if (v) localStorage.setItem(LSK + 'talixio.lang', v); else localStorage.removeItem(LSK + 'talixio.lang'); } catch {} location.reload(); }
const THEME_LABEL = { '': 'System', light: 'Light', dark: 'Dark' };
const LANG_LABEL = { '': 'Automatic', fr: 'Français', en: 'English' };
/** The chip: the assistant you are signed in as. The brand at the top switches assistants; this is the same identity, down where an account lives. */
function renderAccount() {
  const me = state.status?.assistant || {}, name = me.name || state.status?.name || 'Talixio';
  const a = avatarOf(me.id || name);
  const av = $('#account-av'); if (av) { av.textContent = a.letters; av.style.setProperty('--h', a.hue); }
  const nm = $('#account-name'); if (nm) nm.textContent = name;
  const btn = $('#account-btn'); if (btn) btn.title = t('Account and settings');
}
// the account menu's icons: the sidebar's own for the pages it opens (NAV_ICONS)
const accountIcon = { settings: 'settings', usage: 'chart-column', privacy: 'shield', memory: 'brain', lang: 'languages', theme: 'sun', install: 'download', help: 'circle-help', logout: 'log-out',
  back: 'chevron-left', check: 'check' };
function accountRow(name, label, { hint = '', value = '', cls = '', attrs = '' } = {}) {
  return `<button class="space-item${cls ? ' ' + cls : ''}" role="menuitem" type="button"${attrs}>`
    + `<span class="ai-ic" aria-hidden="true">${accountIcon[name] ? icon(accountIcon[name]) : ''}</span>`
    + `<span class="ai-label">${esc(t(label))}</span>`
    + (value ? `<span class="ai-value no-i18n">${esc(value)}</span>` : '')
    + (hint ? `<span class="ai-hint no-i18n">${esc(hint)}</span>` : '')
    + '</button>';
}
function closeAccountMenu() { const m = $('#account-menu'); if (m) m.hidden = true; $('#account-btn')?.setAttribute('aria-expanded', 'false'); }
function openAccountMenu() {
  const menu = $('#account-menu');
  const installable = !$('#install-btn').hidden;
  menu.innerHTML =
    accountRow('settings', 'Settings', { attrs: ' data-go="settings"' })
    + accountRow('usage', 'Usage', { attrs: ' data-go="activity"' })
    + accountRow('privacy', 'Privacy', { attrs: ' data-go="privacy"' })
    + accountRow('privacy', 'Masked data', { attrs: ' data-go="privacy/masked"' })
    + accountRow('memory', 'Memory', { attrs: ' data-go="memory"' })
    + '<hr>'
    + accountRow('lang', 'Language', { value: t(LANG_LABEL[langPref()]), attrs: ' data-sub="lang"' })
    + accountRow('theme', 'Theme', { value: t(THEME_LABEL[themePref().mode || '']), attrs: ' data-act="theme"' })
    + (installable ? '<hr>' + accountRow('install', 'Install app', { attrs: ' data-act="install"' }) : '')
    + '<hr>'
    + accountRow('help', 'Get help', { attrs: ' data-go="library"' })
    + accountRow('logout', 'Sign out', { cls: 'danger', attrs: ' data-act="logout"' });
  menu.querySelectorAll('[data-go]').forEach(b => b.onclick = () => { closeAccountMenu(); location.hash = '#' + b.dataset.go; });
  menu.querySelector('[data-act=install]')?.addEventListener('click', () => { closeAccountMenu(); $('#install-btn').click(); });
  menu.querySelector('[data-act=logout]')?.addEventListener('click', () => { closeAccountMenu(); $('#logout').click(); });
  menu.querySelector('[data-act=theme]')?.addEventListener('click', e => {
    e.stopPropagation();
    const order = ['', 'light', 'dark'], next = order[(order.indexOf(themePref().mode || '') + 1) % order.length];
    saveTheme({ ...themePref(), mode: next });
    openAccountMenu(); // keep the menu open so you see the theme change under the pointer
  });
  menu.querySelector('[data-sub=lang]')?.addEventListener('click', e => { e.stopPropagation(); openLangMenu(); });
  menu.hidden = false; $('#account-btn').setAttribute('aria-expanded', 'true');
}
function openLangMenu() {
  const menu = $('#account-menu'), cur = langPref();
  const opt = (v, label) => `<button class="space-item" role="menuitemradio" type="button" aria-checked="${cur === v}" data-lang="${v}">`
    + `<span class="ai-ic" aria-hidden="true">${cur === v ? icon(accountIcon.check) : ''}</span>`
    + `<span class="ai-label no-i18n">${esc(t(label))}</span></button>`;
  menu.innerHTML = accountRow('back', 'Language', { cls: 'ai-head', attrs: ' data-back="1"' })
    + '<hr>' + opt('', LANG_LABEL['']) + opt('fr', LANG_LABEL.fr) + opt('en', LANG_LABEL.en);
  menu.querySelector('[data-back]')?.addEventListener('click', e => { e.stopPropagation(); openAccountMenu(); });
  menu.querySelectorAll('[data-lang]').forEach(b => b.onclick = () => { if (b.dataset.lang === cur) { closeAccountMenu(); return; } setLang(b.dataset.lang); });
}
$('#account-btn').onclick = e => {
  e.stopPropagation();
  if (!$('#account-menu').hidden) { closeAccountMenu(); return; }
  openAccountMenu();
};
document.addEventListener('click', e => { if (!e.target.closest('.account')) closeAccountMenu(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape' && !$('#account-menu').hidden) { closeAccountMenu(); $('#account-btn').focus(); } });

async function refreshStatus() {
  try {
    state.statusAt = Date.now();
    const s = state.status = await api('api/status');
    const bn = $('#brand-name'); bn.textContent = bn.title = s.name; bn.classList.toggle('long', s.name.length > 14); document.title = s.name;
    renderAssistants(s.assistants, s.assistant);
    rememberAssistants(s.assistants, s.assistant);
    renderAccount();
    const ch = Object.entries(s.channels).filter(([, on]) => on).map(([k]) => k[0].toUpperCase() + k.slice(1)).join(', ');
    const b = s.budget, lim = b.daily_limit > 0 ? ' · ' + t('{a} of {b} today', { a: usdf(b.today), b: usdf(b.daily_limit) }) : '';
    $('#chat-sub').textContent = `${shortModel(s.model)} · ${ch}${lim}${b.state === 'low' ? ' · budget low' : b.state === 'blocked' ? ' · budget reached' : ''}`;
    const st = $('#status'); st.className = 'status ' + (s.worker_online ? 'on' : 'off');
    st.querySelector('span').textContent = s.worker_online ? 'Running' : 'Worker offline';
    st.title = s.worker_online ? 'Background worker is running: schedules and chat apps work.' : 'Background worker is not running: schedules and Telegram are paused. Check: systemctl status talixio-worker';
    for (const el of [$('#app-version'), $('#more-version')]) { el.textContent = 'Talixio ' + s.version; el.title = s.version_label; }
    if (s.notifications_unread !== state.notifUnread) { state.notifUnread = s.notifications_unread; setBadge(); if (!$('#view-notifications').hidden) loadNotifications(); }
    if (typeof s.agents_need === 'number' && s.agents_need !== state.agentsNeed) { state.agentsNeed = s.agents_need; setFleetBadge(); }
    $('#setup-model').hidden = !s.model_problem;
    $('#setup-claude').hidden = !s.claude_code;
    if (JSON.stringify(s.paused || null) !== $('#paused').dataset.p) { $('#paused').dataset.p = JSON.stringify(s.paused || null); renderPaused(s.paused); }
    updateDirBar(s.directives || []);
  } catch {}
}

function showLogin() { $('#shell').hidden = true; $('#login').hidden = false; clearInterval(state.pollTimer); renderLoginVia(); renderLoginPair(); renderLoginPasskey(); }

// ---- the menu on the left folds down to its icons ----
function railCollapsed() {
  let v = null; try { v = localStorage.getItem(LSK + 'talixio.rail'); } catch {}
  return v ? v === 'icons' : innerWidth < 1100; // narrow desktop windows start folded
}
function applyRail(collapsed) {
  $('#shell').classList.toggle('collapsed', collapsed);
  const t = $('#rail-toggle'); const label = collapsed ? 'Expand the menu' : 'Collapse the menu';
  t.title = label; t.setAttribute('aria-label', label); t.setAttribute('aria-expanded', String(!collapsed));
  // names stay reachable as tooltips and for screen readers
  document.querySelectorAll('.rail a, #logout').forEach(a => { const n = a.querySelector('span')?.textContent || ''; if (collapsed) a.title = n; else a.removeAttribute('title'); a.setAttribute('aria-label', n); });
  document.querySelectorAll('.side-actions > button[data-name]').forEach(b => { if (collapsed) b.dataset.tooltip = b.dataset.name; else delete b.dataset.tooltip; }); // D4
}
$('#rail-toggle').onclick = () => {
  const c = !$('#shell').classList.contains('collapsed');
  try { localStorage.setItem(LSK + 'talixio.rail', c ? 'icons' : 'full'); } catch {}
  applyRail(c);
};
// 1.75.0 (redesign D3): the shell (docs/design/redesign/maquettes/socle). The same rail, its ids and links kept: a Lucide
// icon before each entry (app.html has no drawing of its own since 1.88.0), the
// entries in labelled groups, Automations, Memory, Privacy, Usage and Settings as entries of their own (More is the phone's
// fifth tab only), and Pilotage in More on a phone. Icons only from 761 to 1279 px, whatever the toggle says.
const NAV_ICONS = { inbox: 'inbox', chat: 'message-square', board: 'square-check-big', library: 'folder', apps: 'layers', notifications: 'bell', mail: 'mail', people: 'users',
  pilotage: 'gauge', tasks: 'workflow', jobs: 'activity', activity: 'chart-column', memory: 'brain', privacy: 'shield', settings: 'settings', talia: 'audio-lines' };
function shellNext() {
  const rail = $('.rail'), more = rail.querySelector('.more-wrap');
  const entry = v => rail.querySelector(`:scope > a[data-view=${v}]`);
  const make = (v, label) => Object.assign(document.createElement('a'), { href: '#' + v, innerHTML: `<span>${esc(t(label))}</span>` });
  const group = (label, views) => {
    const g = document.createElement('div'); g.className = 'nav-group';
    if (label) g.innerHTML = `<span class="nav-label">${esc(t(label))}</span>`; else g.classList.add('primary');
    for (const [v, made] of views) { const a = entry(v) || made; a.dataset.view = v; g.append(a); }
    return g;
  };
  const nav = document.createElement('div'); nav.className = 'nav';
  nav.append(group('', [['notifications']]),
    group('Work', [['chat'], ['board'], ['library'], ['people'], ['mail']]),
    group('Automate', [['tasks', make('tasks', 'Automations')], ['pilotage'], ['apps']]),
    group('Assistant', [['memory', make('memory', 'Memory')], ['privacy', make('privacy', 'Privacy')], ['activity', make('activity', 'Usage')], ['talia', make('talia', 'Talia')], ['settings', make('settings', 'Settings')]]));
  rail.insertBefore(nav, more);
  for (const a of nav.querySelectorAll('a[data-view]')) a.insertAdjacentHTML('afterbegin', icon(NAV_ICONS[a.dataset.view]));
  $('#more-btn').insertAdjacentHTML('afterbegin', icon('layout-grid'));
  const pil = Object.assign(make('pilotage', 'Pilotage'), { className: 'only-mobile' }); pil.dataset.view = 'pilotage'; pil.textContent = t('Pilotage');
  $('#more-sheet a[data-view=activity]').after(pil);
  const narrow = matchMedia('(max-width:1279px)'), fit = () => applyRail(narrow.matches || railCollapsed());
  narrow.addEventListener?.('change', fit);
  fit();
}
// ---- palette and New (D4) ----
// Redesign D4 (ux-architecture.md §3.4, socle « side-actions »): « + New » and « Search ⌘K » at the top of
// the sidebar (in More on a phone), the ⌘K / Ctrl+K palette (TalixioUI.command, ui.js) and the New menu. Both only navigate
// and do what the views' own buttons do (the board's « + New task », Files' « New note » — an empty note in /Notes, opened
// in the editor — and upload, People's « New contact », the space editor): nothing is sent or removed from here.
const PALETTE_VIEWS = [['chat', 'Chat', 'conversation message'], ['inbox', 'To handle', 'inbox approvals agents questions waiting'], ['notifications', 'Notifications', 'inbox to handle'], ['board', 'Tasks', 'board kanban todo'],
  ['library', 'Files', 'library documents'], ['people', 'People', 'contacts'], ['mail', 'Mail', 'email inbox'], ['tasks', 'Automations', 'routines schedules reminders'],
  ['jobs', 'Background work', 'background jobs missions'], ['pilotage', 'Pilotage', 'director roles'], ['apps', 'Apps', 'applications'], ['memory', 'Memory', 'remember'],
  ['privacy', 'Privacy', 'confidentiality masking'], ['activity', 'Usage', 'activity costs budget'], ['settings', 'Settings', 'preferences configuration']];
/** Goes to a view (unless it is the one shown), then resolves once the router has run. */
const paletteGo = v => new Promise(r => {
  if ((location.hash.slice(1).split('/')[0] || 'chat') === v) return r();
  addEventListener('hashchange', () => setTimeout(r), { once: true });
  location.hash = '#' + v;
});
/** The create actions, the same in the New menu and in the palette. */
const NEW_ACTIONS = () => [
  { id: 'new:message', label: t('New message'), icon: 'message-square-plus', keywords: 'New message chat write', run: () => paletteGo('chat').then(() => $('#input').focus()) },
  { id: 'new:task', label: t('New task'), icon: 'square-check-big', keywords: 'New task todo card', run: () => paletteGo('board').then(() => $('#board-new').click()) },
  { id: 'new:note', label: t('New note'), icon: 'file-text', keywords: 'New note file document', run: () => paletteGo('library').then(() => newNote()) },
  { id: 'new:file', label: t('New file…'), icon: 'file', keywords: 'New file table csv text document draft assistant', run: () => paletteGo('library').then(() => newFileDialog()) },
  { id: 'new:upload', label: t('Upload files'), icon: 'upload', keywords: 'Upload files import', run: () => paletteGo('library').then(() => $('#lib-upload-input').click()) },
  { id: 'new:contact', label: t('New contact'), icon: 'user-plus', keywords: 'New contact person people', run: () => paletteGo('people').then(() => $('#people-new').click()) },
  { id: 'new:space', label: t('New space'), icon: 'layers', keywords: 'New space project', run: () => openSpaceEditor(null) },
];
let paletteUi = null;
const palette = () => paletteUi || (paletteUi = window.TalixioUI?.command({
  id: 'palette', label: t('Search everywhere'), placeholder: t('Search or jump to…'), empty: t('No results'), close: t('Close'),
  groups: () => [
    { label: t('Go to'), items: PALETTE_VIEWS.map(([v, label, kw]) => ({ id: 'go:' + v, label: t(label), icon: icon(NAV_ICONS[v] || 'arrow-right'), keywords: `${label} ${v} ${kw}`, run: () => paletteGo(v) })) },
    { label: t('Create'), items: NEW_ACTIONS().map(a => ({ ...a, icon: icon(a.icon) })) },
    { label: t('Conversations'), limit: 5, items: (state.spaces || []).filter(sp => !sp.archived && sp.slug).map(sp => ({ id: 'space:' + sp.slug, label: sp.id ? sp.name : (state.status?.name || sp.name),
      raw: true, icon: icon('message-square'), keywords: 'chat conversation space', run: () => { location.hash = '#chat/' + sp.slug; } })) },
    { label: t('Settings'), limit: 4, items: SET_SECTIONS.map(([id, title]) => ({ id: 'settings:' + id, label: t(title), hint: t('Settings'), icon: icon('settings'), keywords: `${title} ${id} settings`, run: () => { location.hash = '#settings/' + id; } })) },
  ],
}));
function paletteNext() {
  const mac = /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent), keys = mac ? '⌘K' : 'Ctrl K';
  const box = document.createElement('div'); box.className = 'side-actions';
  box.innerHTML = `<button id="new-btn" class="btn btn-primary new-btn" type="button" aria-haspopup="menu" aria-expanded="false" aria-controls="new-menu">${icon('plus')}<span class="label"></span></button>`
    + `<div id="new-menu" class="menu new-menu" role="menu" hidden></div>`
    + `<button id="search-trigger" class="search-trigger" type="button" aria-haspopup="dialog" aria-keyshortcuts="Meta+K Control+K">${icon('search')}<span class="label"></span><span class="kbd no-i18n" aria-hidden="true"></span></button>`;
  const nb = box.querySelector('#new-btn'), menu = box.querySelector('#new-menu'), st = box.querySelector('#search-trigger');
  nb.querySelector('.label').textContent = t('New'); nb.setAttribute('aria-label', t('New')); nb.dataset.name = t('New');
  menu.setAttribute('aria-label', t('New'));
  st.querySelector('.label').textContent = t('Search'); st.querySelector('.kbd').textContent = keys;
  st.setAttribute('aria-label', t('Search everywhere ({k})', { k: keys })); st.dataset.name = st.getAttribute('aria-label');
  $('.rail .rail-space-head').after(box);
  // the New menu: the create actions
  for (const a of NEW_ACTIONS()) {
    const b = Object.assign(document.createElement('button'), { type: 'button', className: 'menu-item', innerHTML: icon(a.icon) + '<span></span>' });
    b.setAttribute('role', 'menuitem'); b.dataset.id = a.id; b.lastChild.textContent = a.label;
    b.onclick = () => { closeNew(false); a.run(); };
    menu.append(b);
  }
  let from = null;
  const closeNew = (back = true) => {
    if (menu.hidden) return;
    menu.hidden = true; nb.setAttribute('aria-expanded', 'false');
    if (back && from?.isConnected && from.getClientRects().length) from.focus();
    from = null;
  };
  const openNew = opener => { from = opener; menu.hidden = false; nb.setAttribute('aria-expanded', 'true'); menu.querySelector('[role=menuitem]').focus(); };
  nb.onclick = e => { e.stopPropagation(); if (menu.hidden) openNew(nb); else closeNew(); };
  st.onclick = () => palette()?.open(st);
  document.addEventListener('click', e => { if (!menu.hidden && !e.target.closest?.('#new-menu, #new-btn, #more-new')) closeNew(false); });
  menu.addEventListener('keydown', e => { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closeNew(); } });
  menu.addEventListener('focusout', e => { if (e.relatedTarget && !menu.contains(e.relatedTarget)) closeNew(false); });
  // on a phone the sidebar is the bottom bar: Search and New are the first entries of More
  const more = $('#more-sheet');
  const item = (id, ic, label) => { const b = Object.assign(document.createElement('button'), { id, type: 'button', className: 'menu-item more-item only-mobile', innerHTML: icon(ic) + '<span></span>' }); b.lastChild.textContent = label; return b; };
  const ms = item('more-search', 'search', t('Search')), mn = item('more-new', 'plus', t('New'));
  more.prepend(ms, mn);
  ms.onclick = e => { e.stopPropagation(); closeMore(); palette()?.open($('#more-btn')); };
  mn.onclick = e => { e.stopPropagation(); closeMore(); openNew($('#more-btn')); };
  // ⌘K / Ctrl+K anywhere opens or closes the palette (not over another dialog)
  document.addEventListener('keydown', e => {
    if (!(e.metaKey || e.ctrlKey) || e.altKey || e.shiftKey || (e.key || '').toLowerCase() !== 'k' || e.isComposing) return;
    if (document.querySelector('dialog[open]:not(#palette)')) return;
    const p = palette(); if (!p) return;
    e.preventDefault(); closeNew(false); closeMore();
    p.toggle(document.activeElement);
  });
  applyRail($('#shell').classList.contains('collapsed')); // the two buttons' names as tooltips on the icon rail
}
// ---- end of palette and New (D4) ----
// ---- cleanup (C2) ----
/** C2: the shell's and the task editor's pictures come from the sprite, like every other icon; app.html draws none. */
function markupIcons() {
  $('#assistant-btn').insertAdjacentHTML('beforeend', icon('chevron-down'));
  $('#rail-toggle').insertAdjacentHTML('beforeend', icon('panel-left-close')); // turned round when the sidebar is folded (app.css)
  $('#rail-space-btn .rail-space-name').insertAdjacentHTML('afterend', icon('chevron-down', 'chev'));
  $('#account-btn .account-who').insertAdjacentHTML('afterend', icon('chevron-up', 'chev'));
  $('#logout').insertAdjacentHTML('afterbegin', icon('log-out'));
  $('#cd-close').insertAdjacentHTML('beforeend', icon('x'));
}
markupIcons();
// ---- end of cleanup (C2) ----
shellNext();
paletteNext();
/** D5 (docs/design/redesign/maquettes/socle/discussion.html): the chat's bar and composer take Lucide icons (app.html has
 * none of its own since 1.88.0). Send's icon is sendMode()'s. */
const CHAT_ICONS = { 'capture-btn': 'plus', 'chat-search-btn': 'search', attach: 'paperclip', mic: 'audio-lines' };
function chatNext() {
  for (const [id, name] of Object.entries(CHAT_ICONS)) { const b = document.getElementById(id); b.querySelector('svg')?.remove(); b.insertAdjacentHTML('afterbegin', icon(name)); }
  const d = $('#composer .dictate-btn'); d.textContent = ''; d.insertAdjacentHTML('afterbegin', icon('mic'));
  $('#privacy-badge').insertAdjacentHTML('afterbegin', BADGE_SVG); // C2: app.html has no drawing of its own here either
  $('#space-btn .space-text').insertAdjacentHTML('afterend', icon('chevron-down', 'chev'));
  sendMode(state.sending);
}
chatNext();

/** Files (D8): the library toolbar and the reader take the sprite icons; ids, labels and handlers stay. */
function libNext() {
  const swap = (sel, name) => document.querySelectorAll(sel).forEach(b => { const old = b.querySelector(':scope > svg'); if (old) old.outerHTML = icon(name); else b.insertAdjacentHTML('afterbegin', icon(name)); });
  for (const [sel, name] of [['#lib-tree-btn', 'panel-left'], ['#lib-back', 'chevron-left'], ['#lib-up', 'chevron-up'], ['#lib-search-toggle', 'search'],
    ['#lib-search .lib-search-go', 'search'], ['.lib-views [data-view=details]', 'list'], ['.lib-views [data-view=list]', 'menu'], ['.lib-views [data-view=tiles]', 'layout-grid'],
    ['#lib-prev-btn', 'panel-right'], ['#lib-view-btn', 'sliders-horizontal'], ['#lib-folder-menu', 'ellipsis-vertical'], ['#viewer-close', 'x'], ['#viewer-fs', 'maximize'], ['#viewer-assist-btn', 'sparkles'],
    ['#viewer-ask', 'message-square'], ['#viewer-download', 'download'], ['#viewer-share', 'link']]) swap(sel, name);
  for (const sel of ['#lib-add', '#lib-sel-clear']) { // a text glyph (＋, ✕) becomes the icon; the label span stays
    const b = $(sel), glyph = [...b.childNodes].find(n => n.nodeType === 3 && /[＋✕]/.test(n.data));
    if (glyph) glyph.replaceWith(document.createRange().createContextualFragment(icon(sel === '#lib-add' ? 'plus' : 'x')));
  }
}
libNext();
peopleNext(); mailNext(); // D12: People and Mail as a list and a detail

/** Sign-in (D13): the « T. » mark of the sprite in place of the old drawn one. */
function loginNext() { $('#login .mark').innerHTML = '<svg class="logo" aria-hidden="true"><use href="#logo-mark"/></svg>'; }
// 1.101.0: the menu's mark is the logo too (app.html names no sprite icon); an assistant of a fleet shows its badge instead
if (!$('#brand-mark').classList.contains('avatar')) $('#brand-mark').innerHTML = '<svg class="logo" aria-hidden="true"><use href="#logo-mark"/></svg>';
loginNext();
appsNext();
// ---- the Assistant space (D9) ----
// Redesign D9 (docs/design/redesign/maquettes/pages/assistant, ux-architecture.md §3.2-3.3): Settings,
// Memory, Privacy and Usage share one sub-navigation of two levels, the four pages then the current page's sections. The
// routes, views, ids and loaders stay: the sections only change page in the navigation. Library and memory (« Search and
// documents ») and Learning show under Memory, Security (« Sign-in and permissions ») under Privacy and the budget's limits
// under Usage, each still opening its own Settings section. Privacy and Usage keep their sections one under the other, the
// navigation scrolling to them. Settings › Essentials › Appearance gains the technical details.
const ASST = [
  { id: 'settings', title: 'Settings', items: [['essentials', 'Essentials', 'star'], ['model', 'Model', 'bot'], ['channels', 'Channels', 'bell'], ['accounts', 'Connected accounts', 'plug'],
    ['assistants', 'Other assistants', 'users'], ['system', 'System', 'monitor']].map(([id, title, ic]) => ({ id, title, icon: ic, view: 'settings', sec: id, href: '#settings/' + id })) },
  { id: 'memory', title: 'Memory', items: [...[['mind', 'Character and values', 'sparkles'], ['skills', 'Skills', 'list-checks'], ['scripts', 'Scripts', 'command'],
    ['digest', 'Conversation digest', 'list'], ['files', 'Memory files', 'file-text']].map(([id, title, ic]) => ({ id, title, icon: ic, view: 'memory', sec: id, href: '#memory/' + id })),
    { id: 'library', title: 'Search and documents', icon: 'search', view: 'settings', sec: 'library', href: '#settings/library' },
    { id: 'learning', title: 'Learning', icon: 'book-open', view: 'settings', sec: 'learning', href: '#settings/learning' }] },
  { id: 'privacy', title: 'Privacy', items: [['level', 'Level', 'gauge'], ['spaces', 'Spaces', 'layers'], ['masked', 'Masked data', 'eye-off'], ['flows', 'Where your data goes', 'globe'],
    ['security', 'Security', 'shield-check']].map(([id, title, ic]) => ({ id, title, icon: ic, view: 'privacy', sec: id, href: '#privacy/' + id }))
    .concat({ id: 'signin', title: 'Sign-in and permissions', icon: 'key-round', view: 'settings', sec: 'security', href: '#settings/security' },
      { id: 'journal', title: 'Journal', icon: 'history', view: 'privacy', sec: 'journal', href: '#privacy/journal' }) },
  { id: 'activity', title: 'Usage', items: [['spending', 'Spending', 'chart-column'], ['usage', 'Usage', 'activity'], ['problems', 'Model problems', 'triangle-alert'],
    ['tools', 'Tool calls', 'list']].map(([id, title, ic]) => ({ id, title, icon: ic, view: 'activity', sec: id, href: '#activity/' + id }))
    .concat({ id: 'budget', title: 'Budget limits', icon: 'sliders-horizontal', view: 'settings', sec: 'model', href: '#settings/budget' }) },
];
const ASST_NAV = { settings: '#set-nav', memory: '#mem-nav', privacy: '#pv-nav', activity: '#act-nav' };
state.asst = { sec: {}, info: { privacy: {}, activity: {} } };
const asstItems = () => ASST.flatMap(p => p.items.map(e => ({ ...e, page: p.id })));
/** The view shown (one of the four, or null), its page in the navigation and its current entry. */
function asstWhere() {
  const v = Object.keys(ASST_NAV).find(x => !$('#view-' + x).hidden); if (!v) return null;
  const sec = v === 'settings' ? state.setSection : v === 'memory' ? state.memSection : state.asst.sec[v] || ASST.find(p => p.id === v).items[0].sec;
  const e = asstItems().find(x => x.view === v && x.sec === sec && x.id !== 'budget');
  return { v, page: e ? e.page : v, id: e ? e.id : null, title: e ? e.title : '' };
}
/** An entry's word on its state, [dot class, text], from what the pages already know. */
function asstNote(e) {
  if (e.view === 'settings' && e.id !== 'budget') return setNotes()[e.sec] || null;
  if (e.view === 'memory') return memNotes()[e.sec] || null;
  const p = state.asst.info.privacy, a = state.asst.info.activity, pts = n => ['w', t('{n} points to review', { n })];
  return ({
    level: p.level ? ['', t(p.level)] : null, flows: p.issues ? pts(p.issues) : null, security: p.security ? pts(p.security) : null,
    journal: p.today ? ['', t(p.today === 1 ? '1 request' : '{n} requests', { n: p.today })] : null,
    spending: a.month ? ['', a.month] : null, problems: a.incidents ? pts(a.incidents) : null,
  })[e.id] || null;
}
/** Draws the sub-navigation of the view shown: the four pages, the current one open on its sections. */
function asstNav() {
  const w = asstWhere(); if (!w) return;
  const nav = $(ASST_NAV[w.v]); if (!nav) return;
  nav.innerHTML = ASST.map(p => {
    const cur = p.id === w.page;
    return `<a class="an-page${cur ? ' on' : ''}" href="#${p.id}" data-page="${p.id}"${cur ? ' aria-current="true"' : ''}>${icon(NAV_ICONS[p.id])}<span>${esc(t(p.title))}</span>${icon(cur ? 'chevron-down' : 'chevron-right', 'an-chev')}</a>`
      + (!cur ? '' : `<div class="an-secs">${p.items.filter(e => e.id !== 'scripts' || !state.memInfo.scriptsOff).map(e => {
        const on = e.id === w.id, n = asstNote(e);
        return `<a class="an-sec${on ? ' on' : ''}" href="${e.href}" data-a="${e.id}" ${e.view === w.v ? `data-sec="${e.sec}"` : `data-go="${e.id}"`}${on ? ' aria-current="page"' : ''}>${icon(e.icon)}<span class="sn-t">${esc(t(e.title))}${n?.[1] ? `<small class="no-i18n">${esc(n[1])}</small>` : ''}</span>${n?.[0] ? `<i class="dot ${n[0]}" title="${esc(n[1] || '')}"></i>` : ''}</a>`;
      }).join('')}</div>`);
  }).join('');
  nav.querySelectorAll('a').forEach(a => a.onclick = ev => {
    ev.preventDefault();
    asstGo(a.dataset.page ? ASST.find(p => p.id === a.dataset.page).items[0] : asstItems().find(x => x.id === a.dataset.a));
  });
  const crumb = document.querySelector(`#view-${w.v} .asst-crumb`); if (crumb) crumb.textContent = w.title ? t(w.title) : '';
  const head = document.querySelector(`#view-${w.v} .asst-page`); if (head) head.textContent = t(ASST.find(p => p.id === w.page).title);
  document.querySelectorAll('.rail a[data-view]').forEach(a => a.classList.toggle('active', a.dataset.view === w.page)); // Learning lights Memory
  asstChip(nav);
}
/** The bar's chips (below 1440 px): the current one brought into view sideways, the page itself not scrolled. */
function asstChip(nav) {
  const row = nav.querySelector('.an-secs'), on = row?.querySelector('.an-sec.on');
  if (row && on && row.scrollWidth > row.clientWidth) row.scrollLeft += on.getBoundingClientRect().left - row.getBoundingClientRect().left - (row.clientWidth - on.offsetWidth) / 2;
}
/** Opens an entry: its section when it is on the view shown, else its own route. */
function asstGo(e) {
  const v = asstWhere()?.v;
  if (e.id === 'budget') state.mb.tab = 'budget'; // the Model section opens on its Budget tab
  if (e.view !== v) { location.hash = e.href; return; }
  if (v === 'settings') { showSection(e.sec); if (e.id === 'budget') mbApplyTab(); }
  else if (v === 'memory') showMemSection(e.sec);
  else asstScroll(v, e.sec, true);
}
/** Privacy and Usage: the section's top at the top of the page, and the navigation says which one it is. */
function asstScroll(v, sec, move) {
  state.asst.sec[v] = sec;
  state.asst.pin = move ? sec : null; // a section asked for stays the current one while the page cannot scroll further
  if (move) document.getElementById(`asec-${v}-${sec}`)?.scrollIntoView({ block: 'start' });
  if (location.hash.split('/')[0] === '#' + v && location.hash !== `#${v}/${sec}`) history.replaceState(null, '', `#${v}/${sec}`);
  document.querySelectorAll(`${ASST_NAV[v]} .an-sec[data-sec]`).forEach(a => { const on = a.dataset.sec === sec; a.classList.toggle('on', on); if (on) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current'); });
  asstChip($(ASST_NAV[v]));
  const crumb = document.querySelector(`#view-${v} .asst-crumb`), e = asstItems().find(x => x.view === v && x.sec === sec);
  if (crumb && e) crumb.textContent = t(e.title);
}
/** After Privacy or Usage loaded: their words in the navigation, and the section the address names. */
function asstLoaded(v, info) {
  state.asst.info[v] = info;
  const want = location.hash.split('/')[1], ids = ASST.find(p => p.id === v).items.filter(e => e.view === v).map(e => e.sec);
  state.asst.sec[v] = ids.includes(want) ? want : ids[0];
  asstNav();
  if (ids.includes(want)) asstScroll(v, want, true);
}
/** Privacy and Usage: their blocks become sections (a wrapper per section, the elements moved, never copied), beside the navigation. */
function asstWrap(v, starts) {
  const view = $('#view-' + v), head = view.querySelector('.page-head');
  const layout = document.createElement('div'); layout.className = 'set-layout asst-layout';
  layout.innerHTML = `<nav id="${ASST_NAV[v].slice(1)}" class="set-nav asst-nav" aria-label="${esc(t('Assistant'))}"></nav><div class="set-main"></div>`;
  const main = layout.querySelector('.set-main');
  let sec = null;
  for (const el of [...view.children].filter(x => x !== head)) {
    const s = starts.find(x => x[1] === el);
    if (s) {
      sec = document.createElement('section'); sec.className = 'asst-sec'; sec.id = `asec-${v}-${s[0]}`; sec.dataset.asec = s[0];
      if (s[2]) sec.insertAdjacentHTML('afterbegin', `<h3>${esc(t(s[2]))}</h3>`);
      main.append(sec);
    }
    (sec || main).append(el);
  }
  view.append(layout);
  let raf = 0;
  view.addEventListener('scroll', () => { // the section at the top of the page is the current one
    if (raf) return;
    raf = requestAnimationFrame(() => {
      raf = 0;
      if (state.asst.pin && view.scrollTop + view.clientHeight >= view.scrollHeight - 2) return; // the end of the page: the last sections cannot reach the top
      const top = view.getBoundingClientRect().top + head.offsetHeight + 24, secs = [...view.querySelectorAll('.asst-sec')];
      const cur = secs.filter(s => s.getBoundingClientRect().top <= top).pop() || secs[0];
      if (cur && cur.dataset.asec !== state.asst.sec[v]) asstScroll(v, cur.dataset.asec, false);
    });
  }, { passive: true });
}
function asstNext() {
  // the page head: the page's name, then the section's (a breadcrumb)
  for (const v of Object.keys(ASST_NAV)) {
    document.querySelector(`#view-${v} .page-head h2`).insertAdjacentHTML('afterend',
      `<p class="asst-path"><span class="asst-page">${esc(t(ASST.find(p => p.id === v).title))}</span>${icon('chevron-right', 'i-sm')}<span class="asst-crumb"></span></p>`);
  }
  for (const id of ['#set-nav', '#mem-nav']) $(id).classList.add('asst-nav');
  $('#view-settings .set-main').prepend($('#set-health'), $('#doctor')); // the band to review sits above the section
  const h3 = v => [...$('#view-' + v).children].filter(x => x.tagName === 'H3');
  const p = h3('privacy'), a = h3('activity');
  asstWrap('privacy', [['level', $('#pv-level')], ['spaces', p[0]], ['masked', p[1]], ['flows', p[2]], ['security', p[3]], ['journal', p[4]]]);
  // the periodic checks are Automations' (D11, ux-architecture §5 row 10): automationsNext() moves them out of Usage
  asstWrap('activity', [['spending', $('#budget'), 'Spending'], ['usage', $('#usage'), 'Usage'], ['problems', a[0]], ['tools', a[1]]]);
  $('#pv-security').insertAdjacentHTML('afterend', `<p class="asst-link"><a class="btn small" href="#settings/security">${icon('key-round')}<span>${esc(t('Sign-in and permissions'))}</span></a></p>`);
  $('#budget').insertAdjacentHTML('afterend', `<p class="asst-link"><a class="btn small" href="#settings/budget" id="asst-budget">${icon('sliders-horizontal')}<span>${esc(t('Change the limits'))}</span></a></p>`);
  $('#asst-budget').onclick = e => { e.preventDefault(); asstGo(asstItems().find(x => x.id === 'budget')); };
  // Settings › Essentials › Appearance: the technical details, on this device
  $('#appearance-card .fields').insertAdjacentHTML('beforeend', `<div class="asst-ui"><label class="check"><input id="ui-tech" type="checkbox"> <span>${esc(t('Show technical details'))}</span></label>
    <p class="muted small">${esc(t('Model names, setting names and markers, for whoever runs the server.'))}</p></div>`);
  let tech = false; try { tech = localStorage.getItem(LSK + 'talixio.tech') === '1'; } catch {}
  document.documentElement.classList.toggle('show-tech', tech); $('#ui-tech').checked = tech;
  $('#ui-tech').onchange = e => {
    document.documentElement.classList.toggle('show-tech', e.target.checked);
    try { if (e.target.checked) localStorage.setItem(LSK + 'talixio.tech', '1'); else localStorage.removeItem(LSK + 'talixio.tech'); } catch {}
  };
}
asstNext();
automationsNext();

// ---- To handle (D6) ----
// Redesign D6 (ux-architecture.md §3.2-3.5, §5 row 4; the socle's shell.html): one page (#inbox) lists what
// waits for the user: approvals, agents' questions (the board's « Needs you »), mail to deal with (to answer, to do) and
// unread notifications, with tabs by kind and one badge on its entry (the phone bar's third tab). Each row opens its source
// (the chat, the session in Pilotage, the Mail view, the notification's link) and keeps the source's own actions, through
// the routes those pages call: nothing new on the server. The Notifications and Mail
// views stay, reachable here (the notifications' entry under this one, in More on a phone).
const IX = { tab: 'all', items: [], mailN: 0, mailAt: 0, sig: '', loading: null, team: false, teamN: 0, teamAt: 0 };
const IX_TABS = [['all', 'Everything'], ['approvals', 'Approvals'], ['team', 'My agent team'], ['agents', 'Agent questions'], ['mail', 'Mail'], ['notifs', 'Notifications']];
const IX_KIND = { approvals: 'approval', team: 'team', agents: 'agent', mail: 'mail', notifs: 'notif' };
const IX_MAIL = ['reply', 'action']; // the mail to deal with; the rest stays in the Mail view
const inboxSig = () => [state.notifUnread || 0, state.pendingApprovals || 0, state.agentsNeed || 0].join(',');
function inboxBadge() {
  const b = $('#inbox-count'); if (!b) return;
  const n = (state.notifUnread || 0) + (state.pendingApprovals || 0) + (state.agentsNeed || 0) + (IX.mailN || 0) + (IX.teamN || 0);
  b.textContent = n > 99 ? '99+' : String(n); b.hidden = !n;
}
/** The mail count for the badge, at most every five minutes (the sorting itself runs every fifteen). */
function inboxMailCount() {
  if (!state.status || Date.now() - IX.mailAt < 300000) return;
  IX.mailAt = Date.now();
  api('api/mail').then(d => { IX.mailN = d.mailbox && d.enabled ? (d.emails || []).filter(m => m.status !== 'done' && IX_MAIL.includes(m.label)).length : 0; inboxBadge(); }).catch(() => {});
}
/**
 * My agent team's commands waiting for your yes (1.138.0): counted for the badge at most every two minutes, only once the
 * team is connected (Settings → My agent team). Its own requests expire after an hour: two minutes is a fair delay.
 */
function inboxTeamCount() {
  if (!state.status || Date.now() - IX.teamAt < 120000) return;
  IX.teamAt = Date.now();
  api('api/team').then(d => { IX.team = !!d.configured; IX.teamN = (d.approvals || []).length; inboxBadge(); inboxTeamTab(); }).catch(() => {});
}
function inboxTeamTab() { const b = $('#inbox-tab-team'); if (b) b.hidden = !IX.team; }
/** Called after every badge update: the inbox's badge follows, and the page reloads when a count it shows changed. */
function inboxChanged() {
  inboxBadge(); inboxMailCount(); inboxTeamCount();
  const v = $('#view-inbox');
  if (v && !v.hidden && !IX.loading && inboxSig() !== IX.sig) loadInbox().catch(() => {});
}
async function loadInbox() {
  IX.loading = (async () => {
    const got = await Promise.allSettled([api('api/approvals'), api('api/agents'), api('api/mail'), api('api/notifications'), api('api/team')]);
    if (got.slice(0, 4).every(g => g.status === 'rejected')) throw got[0].reason;
    const [ap, ag, ml, nt, tm] = got.map(g => g.status === 'fulfilled' ? g.value : null), items = [];
    IX.teamError = got[4].status === 'rejected' ? got[4].reason.message : '';
    if (tm) {
      IX.team = !!tm.configured; IX.teamN = (tm.approvals || []).length + (tm.library?.pending || 0); IX.teamAt = Date.now(); IX.missions = tm.missions || []; IX.library = tm.library || null;
      for (const x of tm.approvals || []) items.push({ kind: 'team', id: x.id, ts: x.created, x });
    }
    if (ap) { state.pendingApprovals = ap.approvals.length; for (const x of ap.approvals) items.push({ kind: 'approval', id: String(x.id), ts: x.created, x }); }
    if (ag) {
      const need = (ag.sessions || []).filter(s => s.column === 'need');
      for (const x of need) items.push({ kind: 'agent', id: x.id, ts: x.updated, x });
      if (need.length !== state.agentsNeed) { state.agentsNeed = need.length; setFleetBadge(); }
    }
    if (ml) {
      const list = ml.mailbox && ml.enabled ? (ml.emails || []).filter(m => m.status !== 'done' && IX_MAIL.includes(m.label)) : [];
      IX.mailN = list.length; IX.mailAt = Date.now();
      for (const x of list) items.push({ kind: 'mail', id: String(x.uid), ts: x.ts, x });
    }
    if (nt) { state.notifUnread = nt.unread; for (const x of nt.notifications.filter(n => !n.read_at)) items.push({ kind: 'notif', id: String(x.id), ts: x.created, x }); }
    const order = Object.values(IX_KIND);
    IX.items = items.sort((a, b) => order.indexOf(a.kind) - order.indexOf(b.kind) || b.ts - a.ts);
    setBadge();
  })();
  try { await IX.loading; } finally { IX.loading = null; IX.sig = inboxSig(); }
  inboxRender();
}
function inboxRender() {
  const counts = { all: IX.items.length };
  for (const [k, kind] of Object.entries(IX_KIND)) counts[k] = IX.items.filter(i => i.kind === kind).length;
  for (const b of document.querySelectorAll('#view-inbox [role=tab]')) {
    const on = b.dataset.ix === IX.tab;
    b.setAttribute('aria-selected', String(on)); b.tabIndex = on ? 0 : -1;
    b.querySelector('.count').textContent = counts[b.dataset.ix] || '';
  }
  $('#inbox-panel').setAttribute('aria-labelledby', 'inbox-tab-' + IX.tab);
  const shown = IX.tab === 'all' ? IX.items : IX.items.filter(i => i.kind === IX_KIND[IX.tab]);
  const list = $('#inbox-list'); list.innerHTML = '';
  for (const it of shown) list.append(inboxRow(it));
  inboxTeamTab(); teamMore();
  const err = $('#inbox-team-error'); err.hidden = !IX.teamError; err.textContent = IX.teamError ? t('My agent team: {e}', { e: IX.teamError }) : '';
  $('#inbox-empty').hidden = shown.length > 0;
  $('#inbox-all-read').hidden = !(state.notifUnread > 0);
}
/**
 * 1.135.0 (PRD J7): under the team's requests, how the team is doing (the master's own synthesis, computed there without a
 * model), its missions, the agents' improvement notebook (accepted or refused here, by the person only) and the monthly
 * review (five closed missions drawn at random, to check that what was claimed holds). Everything an agent wrote is data.
 */
function teamMore() {
  const box = $('#team-more'); if (!box) return;
  box.hidden = !(IX.tab === 'team' && IX.team);
  if (box.hidden) return;
  if (!IX.audit || Date.now() - IX.auditAt > 60000) {
    IX.auditAt = Date.now();
    api('api/team/audit').then(d => { IX.audit = d; teamMoreRender(); }).catch(e => { IX.audit = { error: e.message }; teamMoreRender(); });
    api('api/team/grants').then(d => { IX.gate = d; teamMoreRender(); }).catch(e => { IX.gate = { error: e.message }; teamMoreRender(); });
    api('api/team/teams').then(d => { IX.teams = d; teamMoreRender(); }).catch(e => { IX.teams = { error: e.message }; teamMoreRender(); });
  }
  teamMoreRender();
}
/**
 * 1.216.0 (agent-network 0.53.0, the audit of the audit): figures, not opinions. The dashboard per role and version (30
 * days: missions, share achieved, retries, tokens and minutes a mission, the real tokens against the role's estimate);
 * the A/B trials of a new version of a team role, adopted or dropped by the person; the reviewer's score on drills.
 */
function teamAuditHtml(tm) {
  if (!tm || tm.error) return '';
  const d = tm.dashboard || {}, dr = tm.drills || {}, nf = x => Number(x).toLocaleString(), pc = v => v == null ? '—' : v + ' %';
  const eur = (v, partial) => v == null ? '—' : `≈ ${Number(v).toLocaleString(LOCALE, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} €${partial ? '*' : ''}`;
  const diff = { 'harder than estimated': t('Harder than estimated'), 'easier than estimated': t('Easier than estimated'), 'as estimated': t('As estimated') };
  const rows = (d.roles || []).map(r => `<tr><td class="no-i18n">${esc(r.role)}</td><td class="no-i18n">${esc(r.version)}</td><td class="num">${r.missions}</td><td class="num">${r.achieved_pct} %</td>
    <td class="num">${r.retries}</td><td class="num">${nf(r.tokens_per_mission)}${r.estimate != null ? ` / ${nf(r.estimate)}` : ''}</td><td class="num">${r.minutes_per_mission}</td>
    <td class="num">${eur(r.eur_per_mission, r.eur_partial)}</td><td>${esc(diff[r.difficulty] || '')}</td></tr>`).join('');
  const teamRows = (d.teams || []).map(x => `<tr><td class="no-i18n">#${x.proposal} ${esc(x.objective)}</td><td class="num">${x.missions}</td><td class="num">${x.achieved_pct} %</td><td class="num">${x.retries}</td>
    <td class="num">${nf(x.tokens)}</td><td class="num">${x.minutes}</td><td class="num">${eur(x.eur, x.eur_partial)}</td></tr>`).join('');
  const side = s => esc(t('{m} missions, {p} % achieved, {r} retries, {k} tokens a mission', { m: s.missions, p: s.achieved_pct, r: s.retries, k: nf(s.tokens_per_mission) }));
  const trial = x => `<li class="team-item" data-trial="${esc(x.name.replace(/^team\//, ''))}"><div class="team-line"><b class="no-i18n">${esc(x.name)}</b><span class="chip">${esc(t('A/B trial'))}</span></div>
    <div class="team-text">${esc(t('In force:'))} ${side(x.a)}</div><div class="team-text">${esc(t('New version:'))} ${side(x.b)}</div>
    <div class="team-acts"><button class="btn small" type="button" data-x="drop">${esc(t('Keep the version in force'))}</button>
      <button class="btn small btn-primary" type="button" data-x="${x.a.missions >= x.needed && x.b.missions >= x.needed ? 'adopt' : 'force'}">${icon('check')}${esc(t(x.a.missions >= x.needed && x.b.missions >= x.needed ? 'Adopt the new version' : 'Adopt it now'))}</button></div></li>`;
  const score = s => `<li class="no-i18n">${esc(t('Reviewer version {v}: caught {c} of {n} planted defects ({p}), named {k}; {f} false alarms on {o} clean proposals ({q}).',
    { v: s.version || '?', c: s.caught, n: s.defective, p: pc(s.detection_pct), k: s.named, f: s.false_alarms, o: s.clean, q: pc(s.false_alarm_pct) }))}</li>`;
  return `<h3 class="team-h">${esc(t('The team in figures (30 days)'))}</h3>
    ${rows ? `<div class="team-table"><table><thead><tr><th>${esc(t('Role'))}</th><th>${esc(t('Version'))}</th><th class="num">${esc(t('Missions'))}</th><th class="num">${esc(t('Achieved'))}</th>
      <th class="num">${esc(t('Retries'))}</th><th class="num">${esc(t('Tokens a mission (estimated)'))}</th><th class="num">${esc(t('Minutes a mission'))}</th><th class="num">${esc(t('Cost a mission'))}</th><th>${esc(t('Difficulty'))}</th></tr></thead><tbody>${rows}</tbody></table></div>
      ${teamRows ? `<div class="team-table"><table><thead><tr><th>${esc(t('Team'))}</th><th class="num">${esc(t('Missions'))}</th><th class="num">${esc(t('Achieved'))}</th><th class="num">${esc(t('Retries'))}</th>
        <th class="num">${esc(t('Tokens'))}</th><th class="num">${esc(t('Minutes'))}</th><th class="num">${esc(t('Cost'))}</th></tr></thead><tbody>${teamRows}</tbody></table></div>` : ''}
      <p class="muted small">${esc(t('Costs are estimates: each model\'s tokens at the price of what it cost the team over 30 days. * : a model without a known price is left out.'))}</p>`
      : `<p class="muted small">${esc(t('No figures yet: they come as the team works.'))}</p>`}
    ${(d.trials || []).length ? `<p class="muted small">${esc(t('A new version of a team role runs beside the one in force until you keep one. Give it a few missions on each side first.'))}</p><ul class="team-list">${d.trials.map(trial).join('')}</ul>` : ''}
    <h3 class="team-h">${esc(t('The reviewer, tested'))}</h3>
    <p class="muted small">${esc(t('A drill is a proposal with a planted defect, or none, that the reviewer cannot tell from a real one. It is never applied.'))}</p>
    ${(dr.scores || []).length ? `<ul class="team-roles">${dr.scores.map(score).join('')}</ul>` : ''}
    ${dr.waiting ? `<p class="muted small">${esc(t('{n} drill(s) waiting for the reviewer.', { n: dr.waiting }))}</p>` : ''}
    <p><button id="team-drill" class="btn small" type="button">${esc(t('Run a drill'))}</button></p>
    <h3 class="team-h">${esc(t('The auditors, tested'))}</h3>
    <p class="muted small">${esc(t('An auditor drill gives an auditor the figures of a made-up branch with one agent to stop planted, or none: does it name the right one, and only that one?'))}</p>
    ${(dr.auditors || []).length ? `<ul class="team-roles">${dr.auditors.map(s => `<li class="no-i18n">${esc(t('Auditor version {v}: caught {c} of {n} planted agents ({p}); {f} false alarms in {o} cases ({q}).',
      { v: s.version || '?', c: s.caught, n: s.planted, p: pc(s.detection_pct), f: s.false_alarms, o: s.cases, q: pc(s.false_alarm_pct) }))}</li>`).join('')}</ul>` : ''}
    ${dr.auditors_waiting ? `<p class="muted small">${esc(t('{n} drill(s) waiting for an auditor.', { n: dr.auditors_waiting }))}</p>` : ''}
    <p><button id="team-drill-auditor" class="btn small" type="button">${esc(t('Run an auditor drill'))}</button></p>`;
}
function teamMoreRender() {
  const box = $('#team-more'); if (!box || box.hidden) return;
  const a = IX.audit, au = a?.audit, notes = a?.improvements || [], open = notes.filter(p => p.state === 'proposed'), done = notes.filter(p => p.state !== 'proposed').slice(0, 10);
  const head = (id, label, n) => `<h3 id="${id}" class="team-h">${esc(t(label))}${n ? ` <span class="count no-i18n">${n}</span>` : ''}</h3>`;
  const agents = (au?.agents || []).map(x => `<tr><td class="no-i18n">${esc(x.name)}${x.variant ? ` <span class="chip">${esc(x.variant)}</span>` : ''}</td><td class="no-i18n">${esc(x.role)}</td>
    <td class="no-i18n">${esc(x.status)}</td><td class="num">${x.tokens}</td><td class="num">${x.achieved}</td><td class="num">${x.impossible}</td><td class="num">${x.errors}</td></tr>`).join('');
  const mission = m => `<li class="team-item"><div class="team-line"><span class="chip">${esc(m.state)}</span><span class="no-i18n">${esc(m.objective)}</span></div>
    <div class="ix-meta"><span>${esc(t('{n} tokens', { n: m.tokens_spent }))}</span>${m.created ? ixTime(m.created) : ''}</div>
    ${m.result ? `<div class="team-text no-i18n">${esc(m.result)}</div>` : ''}${m.evidence ? `<div class="team-text no-i18n"><b>${esc(t('Evidence:'))}</b> ${esc(m.evidence)}</div>` : ''}
    ${(m.thread || []).length ? `<details class="what-args"><summary>${esc(t('The master\'s thread'))}</summary><pre class="no-i18n">${esc(m.thread.join('\n'))}</pre></details>` : ''}</li>`;
  const note = p => `<li class="team-item" data-id="${p.id}"><div class="team-line"><code class="no-i18n">${esc(p.target)}</code><span class="no-i18n">${esc(p.agent)}</span>${p.created ? ixTime(p.created) : ''}</div>
    <div class="team-text no-i18n">${esc(p.proposal)}</div><div class="team-text no-i18n muted"><b>${esc(t('What it saw:'))}</b> ${esc(p.evidence)}</div>
    ${p.state === 'proposed' ? `<div class="team-acts"><button class="btn small" type="button" data-a="refuse">${esc(t('Refuse'))}</button><button class="btn small btn-primary" type="button" data-a="accept">${icon('check')}${esc(t('Accept'))}</button></div>`
      : `<div class="ix-meta"><span class="chip">${esc(t(p.state === 'accepted' ? 'Accepted' : 'Refused'))}</span></div>`}</li>`;
  const rv = IX.review, md = a?.models, nf = x => Number(x).toLocaleString(), cap = (v, used) => `<span class="no-i18n">${nf(used)}${v == null ? '' : ' / ' + nf(v)}</span>`;
  // 1.145.0: the master's routes over several models, in their order of preference, with each one's region and daily caps
  const route = r => `<li class="team-item"><div class="team-line"><b class="no-i18n">${esc(r.name)}</b>${r.europe_only ? `<span class="chip">${esc(t('Europe only'))}</span>` : ''}</div>
    <div class="team-table"><table><thead><tr><th>#</th><th>${esc(t('Model'))}</th><th>${esc(t('Region'))}</th><th class="num">${esc(t('Calls today'))}</th><th class="num">${esc(t('Tokens today'))}</th><th>${esc(t('State'))}</th></tr></thead><tbody>
    ${r.models.map((m, i) => `<tr><td class="num">${i + 1}</td><td class="no-i18n">${esc(m.alias)}</td><td>${esc(t(m.europe ? 'Europe' : 'Outside Europe'))}</td>
      <td class="num">${cap(m.calls_per_day, m.calls_today)}</td><td class="num">${cap(m.tokens_per_day, m.tokens_today)}</td>
      <td>${r.europe_only && !m.europe ? `<span class="chip">${esc(t('Skipped: outside Europe'))}</span>` : m.at_cap ? `<span class="chip team-cap">${esc(t('At its daily cap'))}</span>` : `<span class="chip">${esc(t('Available'))}</span>`}</td></tr>`).join('')}
    </tbody></table></div></li>`;
  // 1.200.0 (PRD J3-4): the library's read gate: one token per agent or role, its folders, read or ask; requests waiting; the journal
  const gt = IX.gate, when = ts => new Date(ts * 1000).toLocaleString(LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
  const grantLi = g => `<li class="team-item" data-grant="${g.id}"><div class="team-line"><b class="no-i18n">${esc(g.name)}</b><span class="chip">${esc(t(g.mode === 'ask' ? 'Asks for each file' : 'Reads at once'))}</span>
    ${g.revoked ? `<span class="chip">${esc(t('Revoked'))}</span>` : ''}<code class="no-i18n">${esc(g.folders.join(', '))}</code></div>
    <div class="ix-meta"><span>${esc(t('Read {n} times.', { n: g.reads }))}</span>${g.used ? `<span>${esc(t('Last read: {when}.', { when: when(g.used) }))}</span>` : ''}</div>
    ${g.revoked ? '' : `<div class="team-acts"><button class="btn small" type="button" data-revoke="${g.id}">${esc(t('Revoke'))}</button></div>`}</li>`;
  const readLi = r => `<li class="team-item" data-read="${r.id}"><div class="team-line"><b class="no-i18n">${esc(r.agent)}</b><span class="no-i18n">${esc(r.what)}</span>${ixTime(r.at)}</div>
    ${r.state === 'pending' ? `<div class="team-acts"><button class="btn small" type="button" data-d="refuse">${esc(t('Refuse'))}</button><button class="btn small btn-primary" type="button" data-d="approve">${icon('check')}${esc(t('Allow for 7 days'))}</button></div>`
      : `<div class="ix-meta"><span class="chip">${esc({ served: t('Served'), refused: t('Refused'), approved: t('Allowed'), denied: t('Refused') }[r.state] || r.state)}</span>${r.kind === 'search' ? `<span>${esc(t('{n} results', { n: r.n }))}</span>` : ''}</div>`}</li>`;
  const gateHtml = `${head('team-h-library', 'Your library, as the team\'s memory', (gt?.pending || []).length)}
    <p class="muted small">${esc(t('Each agent or role of the team reads with its own token: only its folders, Internal content only (a Confidential or Secret space stays out), read only, masked as stored. « Asks for each file » waits for your yes before each new file.'))}</p>
    ${IX.library?.legacy ? `<p class="muted small">${esc(t('The token in Settings → My agent team also reads {folder}, at once.', { folder: IX.library.folder }))}</p>` : ''}
    ${gt?.error ? `<p class="inbox-intro no-i18n" role="status">${esc(gt.error)}</p>` : ''}
    ${(gt?.pending || []).length ? `<ul class="team-list">${gt.pending.map(readLi).join('')}</ul>` : ''}
    ${(gt?.grants || []).length ? `<ul class="team-list">${gt.grants.map(grantLi).join('')}</ul>` : `<p class="muted small">${esc(t('No agent has its own token yet.'))}</p>`}
    <form class="team-grant" id="team-grant"><label>${esc(t('Agent or role'))}<input name="name" required maxlength="60" autocomplete="off" placeholder="assistant/archivist"></label>
      <label>${esc(t('Mode'))}<select name="mode"><option value="read">${esc(t('Reads at once'))}</option><option value="ask">${esc(t('Asks for each file'))}</option></select></label>
      <label class="team-grant-wide">${esc(t('Folders, one per line'))}<textarea name="folders" rows="2" required maxlength="900" placeholder="/Talixio"></textarea></label>
      <div class="team-acts"><button class="btn small btn-primary" type="submit">${esc(t('Make its token'))}</button></div></form>
    ${IX.gateToken ? `<p class="muted small" role="status">${esc(t('Its token, shown once: give it to that role on the master as ASSISTANT_LIBRARY_TOKEN.'))} <code class="team-token no-i18n">${esc(IX.gateToken)}</code></p>` : ''}
    ${(gt?.reads || []).length ? `<details class="what-args"><summary>${esc(t('Last reads ({n})', { n: gt.reads.length }))}</summary><ul class="team-list">${gt.reads.map(readLi).join('')}</ul></details>` : ''}`;
  // 1.216.0: the team factory: the team proposes its roles (architect), a reviewer checks, the person approves or refuses here
  const tm = IX.teams, tps = (tm?.proposals || []).filter(p => !p.drill), topen = tps.filter(p => p.state === 'proposed'), tdone = tps.filter(p => p.state !== 'proposed').slice(0, 5);
  const troleLi = r => `<li><b class="no-i18n">team/${esc(r.name)}</b> <span class="no-i18n">${esc(r.description)}</span>
    <div class="ix-meta">${r.commands.length ? `<span>${esc(t('Commands: {list}', { list: r.commands.join(', ') }))}</span>` : `<span>${esc(t('No command'))}</span>`}
      ${r.from ? `<span>${esc(t('From the role {role}, whose secrets it keeps for the commands they share', { role: r.from }))}</span>` : ''}${r.model ? `<span>${esc(t('Model: {m}', { m: r.model }))}</span>` : ''}
      ${r.budget_tokens ? `<span>${esc(t('{n} tokens a mission', { n: nf(r.budget_tokens) }))}</span>` : ''}</div>
    <details class="what-args"><summary>${esc(t('Its instructions'))}</summary><pre class="no-i18n">${esc(r.instructions)}</pre></details></li>`;
  const tprop = p => `<li class="team-item" data-team="${p.id}"><div class="team-line"><b class="no-i18n">#${p.id}</b><span class="no-i18n">${esc(p.objective)}</span><span class="no-i18n">${esc(p.agent)}</span>${p.created ? ixTime(p.created) : ''}</div>
    <div class="team-text no-i18n muted">${esc(p.reason)}</div>
    ${p.roles.length ? `<ul class="team-roles">${p.roles.map(troleLi).join('')}</ul>` : ''}
    ${p.retire.length ? `<div class="team-text">${esc(t('Retires: {list}', { list: p.retire.map(n => 'team/' + n).join(', ') }))}</div>` : ''}
    ${p.review.verdict ? `<div class="team-text"><span class="chip">${esc(t(p.review.verdict === 'ok' ? 'Reviewed: nothing blocks' : 'Reviewed: concerns'))}</span> <span class="no-i18n">${esc(p.review.by)}</span></div><div class="team-text no-i18n">${esc(p.review.note)}</div>`
      : p.state === 'proposed' ? `<div class="team-text"><span class="chip">${esc(t('Not reviewed yet'))}</span></div>` : ''}
    ${p.problems.length ? `<div class="team-text"><b>${esc(t('Cannot be applied as it is:'))}</b> <span class="no-i18n">${esc(p.problems.join('; '))}</span></div>` : ''}
    ${p.state === 'proposed' ? `<div class="team-acts"><button class="btn small" type="button" data-t="refuse">${esc(t('Refuse'))}</button>${p.problems.length ? ''
      : `<button class="btn small btn-primary" type="button" data-t="${p.review.verdict ? 'approve' : 'force'}">${icon('check')}${esc(t(p.review.verdict ? 'Approve the team' : 'Approve without review'))}</button>`}</div>`
      : `<div class="ix-meta"><span class="chip">${esc(t(p.state === 'approved' ? 'Approved' : 'Refused'))}</span></div>`}</li>`;
  const teamsHtml = `${head('team-h-teams', 'Team proposals', topen.length)}
    <p class="muted small">${esc(t('The team composes itself: its architect proposes roles from those installed, its reviewer checks, you decide. A role only uses commands already installed and brings no new right. Ask in the chat: « compose l\'équipe pour … ».'))}</p>
    ${tm?.error ? `<p class="inbox-intro no-i18n" role="status">${esc(tm.error)}</p>` : ''}
    ${topen.length || tdone.length ? `<ul class="team-list">${topen.concat(tdone).map(tprop).join('')}</ul>` : tm && !tm.error ? `<p class="muted small">${esc(t('No team proposal yet.'))}</p>` : ''}
    ${(tm?.roles || []).length ? `<details class="what-args"><summary>${esc(t('Team roles in force ({n})', { n: tm.roles.length }))}</summary><ul class="team-roles">${tm.roles.map(r => `<li><b class="no-i18n">${esc(r.name)}</b> <span class="chip">${esc(t('version {v}', { v: r.version }))}</span> <span class="no-i18n">${esc(r.role.description)}</span>
      <div class="ix-meta">${Object.entries(r.agents || {}).map(([k, v]) => `<span class="no-i18n">${esc(k)}: ${v}</span>`).join('')}</div></li>`).join('')}</ul></details>` : ''}
    ${teamAuditHtml(tm)}`;
  box.innerHTML = `${teamsHtml}
    ${head('team-h-audit', 'How the team is doing')}
    ${a?.error ? `<p class="inbox-intro no-i18n" role="status">${esc(a.error)}</p>` : !au ? `<p class="muted small">${esc(t('Loading…'))}</p>`
      : `<pre class="team-summary no-i18n">${esc(au.summary)}</pre>${agents ? `<details class="what-args"><summary>${esc(t('Each agent ({n})', { n: au.agents.length }))}</summary>
      <div class="team-table"><table><thead><tr><th>${esc(t('Agent'))}</th><th>${esc(t('Role'))}</th><th>${esc(t('State'))}</th><th class="num">${esc(t('Tokens'))}</th><th class="num">${esc(t('Done'))}</th><th class="num">${esc(t('Impossible'))}</th><th class="num">${esc(t('Errors'))}</th></tr></thead><tbody>${agents}</tbody></table></div></details>` : ''}`}
    ${head('team-h-routes', 'Models and routes', (md?.routes || []).length)}
    <p class="muted small">${esc(t('A route tries its models in order: the first one allowed and under its daily cap answers. A Europe-only route never sends to a model outside Europe.'))}</p>
    ${!md ? '' : md.error ? `<p class="inbox-intro no-i18n" role="status">${esc(md.error)}</p>` : (md.routes || []).length ? `<ul class="team-list">${md.routes.map(route).join('')}</ul>`
      : `<p class="muted small">${esc(t('No route yet: every agent uses its own model (default: {m}). Routes are set in the master\'s configuration.', { m: md.default || '—' }))}</p>`}
    ${head('team-h-code', 'Code sessions')}
    <p class="muted small">${esc(t('A Claude Code session on one of the team\'s projects, in a disposable container: it works on a branch fleet/… and pushes only that branch; merging stays yours. It shows on Pilotage → Agents.'))}</p>
    <form class="team-code" id="team-code"><label>${esc(t('Project'))}<input name="project" required maxlength="60" autocomplete="off" placeholder="demo"></label>
      <label>${esc(t('Branch to go on with (optional)'))}<input name="branch" maxlength="90" autocomplete="off" placeholder="fleet/…"></label>
      <label class="team-code-brief">${esc(t('Brief'))}<textarea name="brief" rows="3" required maxlength="8000" placeholder="${esc(t('What the session should do, tests included…'))}"></textarea></label>
      <div class="team-acts"><button class="btn small btn-primary" type="submit">${esc(t('Start the session'))}</button></div></form>
    ${gateHtml}
    ${head('team-h-missions', 'Missions', (IX.missions || []).length)}
    ${(IX.missions || []).length ? `<ul class="team-list">${IX.missions.map(mission).join('')}</ul>` : `<p class="muted small">${esc(t('No mission yet. Ask in the chat: « give my agent team a mission… ».'))}</p>`}
    ${head('team-h-notes', 'Improvement notebook', open.length)}
    <p class="muted small">${esc(t('The agents propose changes to their roles, tools or the way the team works. Accepting writes your decision; you apply the change yourself.'))}</p>
    ${open.length || done.length ? `<ul class="team-list">${open.concat(done).map(note).join('')}</ul>` : `<p class="muted small">${esc(t('No proposal yet.'))}</p>`}
    ${head('team-h-review', 'Monthly review')}
    <p class="muted small">${esc(t('Five missions closed this month, drawn at random: check that what was claimed holds.'))}</p>
    <p><button id="team-review" class="btn small" type="button">${icon('refresh-cw')}${esc(t(rv ? 'Draw again' : 'Draw five missions'))}</button></p>
    ${rv?.error ? `<p class="inbox-intro no-i18n" role="status">${esc(rv.error)}</p>` : rv ? (rv.drawn.length ? `<ul class="team-list">${rv.drawn.map(mission).join('')}</ul>` : `<p class="muted small">${esc(t('No mission closed in the last 30 days.'))}</p>`) : ''}`;
  for (const li of box.querySelectorAll('.team-item[data-id]')) for (const b of li.querySelectorAll('[data-a]')) b.onclick = async () => {
    b.disabled = true;
    try { await post(`api/team/improvements/${li.dataset.id}`, { decision: b.dataset.a }); toast(t('Recorded')); IX.audit = null; teamMore(); } catch (e) { toast(e.message); b.disabled = false; }
  };
  for (const li of box.querySelectorAll('.team-item[data-team]')) for (const b of li.querySelectorAll('[data-t]')) b.onclick = async () => {
    b.disabled = true;
    try {
      await post(`api/team/teams/${li.dataset.team}`, { decision: b.dataset.t === 'refuse' ? 'refuse' : 'approve', force: b.dataset.t === 'force' });
      toast(t(b.dataset.t === 'refuse' ? 'Refused' : 'Approved: its roles are offered to the team now.')); IX.auditAt = 0; teamMore();
    } catch (e) { toast(e.message); b.disabled = false; }
  };
  for (const li of box.querySelectorAll('.team-item[data-trial]')) for (const b of li.querySelectorAll('[data-x]')) b.onclick = async () => {
    b.disabled = true;
    try {
      await post(`api/team/trials/${li.dataset.trial}`, { decision: b.dataset.x === 'drop' ? 'drop' : 'adopt', force: b.dataset.x === 'force' });
      toast(t('Recorded')); IX.auditAt = 0; teamMore();
    } catch (e) { toast(e.message); b.disabled = false; }
  };
  const audBtn = $('#team-drill-auditor');
  if (audBtn) audBtn.onclick = async () => {
    audBtn.disabled = true;
    try { await post('api/team/drills', { for: 'auditor' }); toast(t('Drill given to the team: its score shows once reviewed.')); IX.auditAt = 0; teamMore(); } catch (e) { toast(e.message); audBtn.disabled = false; }
  };
  const drillBtn = $('#team-drill');
  if (drillBtn) drillBtn.onclick = async () => {
    drillBtn.disabled = true;
    try { await post('api/team/drills', {}); toast(t('Drill given to the team: its score shows once reviewed.')); IX.auditAt = 0; teamMore(); } catch (e) { toast(e.message); drillBtn.disabled = false; }
  };
  $('#team-code').onsubmit = async e => {
    e.preventDefault(); const f = e.target, b = f.querySelector('[type=submit]'); b.disabled = true;
    try {
      await post('api/team/code', { project: f.project.value, branch: f.branch.value, brief: f.brief.value });
      toast(t('Given to the team: the session shows on Pilotage → Agents when it starts.')); f.reset(); loadInbox().catch(() => {});
    } catch (err) { toast(err.message); } finally { b.disabled = false; }
  };
  for (const b of box.querySelectorAll('[data-revoke]')) b.onclick = async () => {
    b.disabled = true;
    try { await post(`api/team/grants/${b.dataset.revoke}/revoke`, {}); toast(t('Revoked')); IX.auditAt = 0; teamMore(); } catch (e) { toast(e.message); b.disabled = false; }
  };
  for (const li of box.querySelectorAll('.team-item[data-read]')) for (const b of li.querySelectorAll('[data-d]')) b.onclick = async () => {
    b.disabled = true;
    try { await post(`api/team/reads/${li.dataset.read}`, { decision: b.dataset.d }); toast(t('Recorded')); IX.auditAt = 0; teamMore(); loadInbox().catch(() => {}); } catch (e) { toast(e.message); b.disabled = false; }
  };
  $('#team-grant').onsubmit = async e => {
    e.preventDefault(); const f = e.target, b = f.querySelector('[type=submit]'); b.disabled = true;
    try { const r = await post('api/team/grants', { name: f.elements.name.value, mode: f.elements.mode.value, folders: f.folders.value }); IX.gateToken = r.token; IX.auditAt = 0; teamMore(); }
    catch (err) { toast(err.message); b.disabled = false; }
  };
  $('#team-review').onclick = async () => { try { IX.review = await api('api/team/review'); } catch (e) { IX.review = { error: e.message }; } teamMoreRender(); };
}
const ixStatus = (cls, ic, label) => `<span class="ix-status${cls ? ' ' + cls : ''}">${icon(ic)}${esc(label)}</span>`;
const ixTime = ts => `<time datetime="${new Date(ts * 1000).toISOString()}">${esc(fmtTime(ts))}</time>`;
function inboxRow(it) {
  const { kind, x } = it, li = document.createElement('li');
  li.className = 'ix-row'; li.dataset.kind = kind; li.dataset.id = it.id;
  const row = (ic, href, title, sub, meta, acts) => `<span class="ix-ic" aria-hidden="true">${icon(ic)}</span>
    <div class="ix-main"><a class="ix-title no-i18n" href="${esc(href)}">${esc(title)}</a>${sub ? `<div class="ix-sub">${sub}</div>` : ''}<div class="ix-meta">${meta}</div></div>
    <div class="ix-acts">${acts}</div>`;
  const btn = (a, label, cls = '', ic = '') => `<button class="btn small${cls ? ' ' + cls : ''}" type="button" data-a="${a}">${ic ? icon(ic) : ''}${esc(label)}</button>`;
  if (kind === 'approval') { // the chat's card (loadApprovals), as a row: the same request, the same three answers
    const site = ['fetch_url', 'browser_open'].includes(x.tool) ? siteOf(x.args_decoded?.url || '') : '';
    const always = site ? t('Always allow {site}', { site }) : x.tool === 'web_search' ? t('Always allow web search')
      : x.routine_title ? t('Always allow for the routine "{title}"', { title: x.routine_title }) : '';
    const args = x.args_decoded && Object.keys(x.args_decoded).length && !['fetch_url', 'browser_open', 'web_search'].includes(x.tool)
      ? `<details class="what-args"><summary>${esc(t('Show the details'))}</summary><pre class="no-i18n">${esc(JSON.stringify(x.args_decoded, null, 2))}</pre></details>` : '';
    li.innerHTML = row('hand', '#chat', x.summary, args, ixStatus('waiting', 'hand', t('Waiting for approval')) + ixTime(x.created),
      (always ? btn('always', always, 'btn-quiet') : '') + btn('reject', t('Reject')) + btn('approve', t('Approve'), 'btn-primary', 'check'));
  } else if (kind === 'team') { // 1.138.0: a command of my agent team that waits for your yes; what the agent wrote is data
    const prog = x.program.split('/').pop();
    const sub = `<pre class="no-i18n">${esc(x.program + '\n' + JSON.stringify(x.args, null, 1))}</pre>`
      + (x.reason ? `<div class="no-i18n">${esc(t('The agent says:'))} « ${esc(x.reason)} »</div>` : '');
    const meta = ixStatus('waiting', 'hand', t('Waits for your yes')) + `<span class="no-i18n">${esc(x.via || x.agent)}</span>` + ixTime(x.created);
    li.innerHTML = row('bot', '#inbox', t('Run {program}', { program: prog }), sub, meta, btn('refuse', t('Refuse')) + btn('approve', t('Approve'), 'btn-primary', 'check'));
  } else if (kind === 'agent') { // a session of the board's « Needs you »: a permission is answered here, a question in its session
    const perm = x.state === 'permission';
    const sub = perm ? `<code class="no-i18n">${esc(String(x.question || '').slice(0, 400))}</code> ${abSafety(x)}` : `<span class="no-i18n">${esc(abTail(abPlain(x.last_message), 200))}</span>`;
    const meta = ixStatus('waiting', perm ? 'hand' : 'bot', perm ? t('Asks for permission') : t('Waits for your answer'))
      + (abMeta(x) ? `<span class="no-i18n">${esc(abMeta(x))}</span>` : '') + `<span>${esc(pilotAgo(x.updated))}</span>`;
    li.innerHTML = row('bot', '#pilotage', abTitle(x), sub, meta, perm ? btn('open', t('Open'), 'btn-quiet') + btn('deny', t('Deny')) + btn('allow', t('Allow'), 'btn-primary', 'check')
      : btn('open', t('Reply'), 'btn-primary', 'message-square'));
  } else if (kind === 'mail') { // the Mail view's row (loadMail): the same answers
    const sub = `<span class="no-i18n">${esc(x.sender)}</span> · <span class="no-i18n">${esc(x.summary || x.snippet.slice(0, 160))}</span>`;
    const meta = ixStatus('', 'mail', t(MAIL_LABELS[x.label])) + (x.due ? ixStatus('waiting', 'clock', t('Due {d}', { d: x.due })) : '') + `<span>${esc(fmtDate(x.ts))}</span>`;
    li.innerHTML = row('mail', '#mail', x.subject, sub, meta, (x.label === 'reply' ? btn('draft', t('Prepare a reply')) : '') + btn('task', t('→ Task')) + btn('done', t('Done'), 'btn-primary', 'check'));
    li.querySelector('[data-a=task]').title = t('Make it a task on the board');
  } else { // an unread notification: its link opens it (and marks it read, as in Notifications)
    const sp = x.space ? state.spaces.find(s => s.id === x.space) : null;
    const meta = (sp ? `<span class="ix-space no-i18n"><i style="background:${esc(sp.color || 'var(--muted-foreground)')}"></i>${esc(sp.name)}</span>` : '') + ixTime(x.created);
    li.innerHTML = row('bell', x.url || '#notifications', x.title, `<span class="no-i18n">${esc(abTail(abPlain(x.body), 220))}</span>`, meta, btn('read', t('Mark as read')));
  }
  li.querySelector('a.ix-title').addEventListener('click', e => {
    if (kind === 'agent') { e.preventDefault(); inboxOpenAgent(x.id); }
    if (kind === 'notif') post('api/notifications/read', { id: x.id }).then(r => { state.notifUnread = r.unread; setBadge(); }).catch(() => {});
  });
  for (const b of li.querySelectorAll('.ix-acts [data-a]')) b.onclick = () => inboxAct(it, b.dataset.a, b);
  return li;
}
function inboxOpenAgent(id) {
  try { localStorage.setItem('pilotTab', 'agents'); } catch {}
  paletteGo('pilotage').then(() => abOpen(id));
}
async function inboxAct(it, a, b) {
  const { kind, x } = it, row = b.closest('.ix-row');
  if (kind === 'agent' && a === 'open') { inboxOpenAgent(x.id); return; }
  if (kind === 'mail' && a === 'task') { // as in the Mail view: the board's card editor, filled from the mail
    openCard(null, { space: state.space, title: x.subject, due_date: x.due || '', links: [{ type: 'email', ref: x.uid, label: x.subject }],
      body: `From ${x.sender} <${x.email}>, ${new Date(x.ts * 1000).toLocaleDateString(LOCALE)}${x.summary ? '\n\n' + x.summary : ''}` });
    return;
  }
  if (kind === 'mail' && a === 'draft') { // as in the Mail view: the request, written in the chat of General
    location.hash = '#chat'; if (state.space) await switchSpace(0);
    $('#input').value = `Prepare a reply to the email from ${x.sender} "${x.subject}" (uid ${x.uid}) and save it as a draft. `; autosize(); $('#input').focus();
    return;
  }
  row.querySelectorAll('.ix-acts button').forEach(y => y.disabled = true);
  try {
    if (kind === 'team') {
      const r = await post(`api/team/approvals/${encodeURIComponent(x.id)}`, { decision: a });
      toast(t(r.state === 'refused' ? 'Refused: the command does not run.' : 'Approved: the command runs.'));
    } else if (kind === 'approval') {
      const r = await post(`api/approvals/${x.id}/${a}`); appendMessages(r.messages); presenceBeat(); toast(t(a === 'reject' ? 'Rejected' : 'Approved'));
      await loadApprovals(); // the chat's card goes too
    } else if (kind === 'agent') {
      const r = await post(`api/agents/s/${encodeURIComponent(x.id)}/${a}`, {});
      toast(r.listening ? t('Sent to the session.') : t('Queued: if the terminal already shows its own prompt, answer there.'));
      AB.rev = -1;
    } else if (kind === 'mail') await post(`api/mail/${x.uid}/done`);
    else { const r = await post('api/notifications/read', { id: x.id }); state.notifUnread = r.unread; }
  } catch (e) { toast(e.message); }
  await loadInbox().catch(e => toast(e.message));
}
function inboxNext() {
  const sec = document.createElement('section');
  sec.id = 'view-inbox'; sec.className = 'view page inbox-page'; sec.hidden = true; sec.setAttribute('aria-labelledby', 'inbox-title');
  sec.innerHTML = `<header class="inbox-head"><h2 id="inbox-title"></h2><div class="tabs" role="tablist">${IX_TABS.map(([k, label]) =>
      `<button class="tab" role="tab" type="button" id="inbox-tab-${k}" data-ix="${k}" aria-controls="inbox-panel" aria-selected="${k === 'all'}" tabindex="${k === 'all' ? 0 : -1}"><span>${esc(t(label))}</span><span class="count no-i18n"></span></button>`).join('')}</div></header>
    <p class="inbox-intro">${esc(t('What waits for you, in every space: approvals, agents’ questions, mail to deal with and unread notifications. Each one opens where it comes from.'))}</p>
    <div id="inbox-panel" role="tabpanel" aria-labelledby="inbox-tab-all"><p id="inbox-team-error" class="inbox-intro no-i18n" role="status" hidden></p><ul id="inbox-list" class="inbox-list"></ul><div id="team-more" class="team-more" hidden></div>
      <div id="inbox-empty" class="empty" hidden><span class="tile">${icon('inbox')}</span><div class="empty-title">${esc(t('Nothing to handle'))}</div>
        <p class="empty-text">${esc(t('When the assistant or an agent needs you, it shows here.'))}</p><a class="btn small" href="#notifications">${icon('history')}${esc(t('All notifications'))}</a></div></div>
    <p class="inbox-foot"><a href="#notifications">${esc(t('All notifications'))}</a><a href="#mail">${esc(t('All mail'))}</a><a href="#pilotage">${esc(t('Agent board'))}</a>
      <button id="inbox-all-read" class="btn btn-quiet small" type="button" hidden>${icon('check')}${esc(t('Mark all read'))}</button></p>`;
  sec.querySelector('h2').textContent = t('To handle');
  sec.querySelector('[role=tablist]').setAttribute('aria-label', t('Filter'));
  $('#view-notifications').after(sec);
  VIEWS.inbox = loadInbox;
  const tabs = [...sec.querySelectorAll('[role=tab]')];
  const pick = b => { IX.tab = b.dataset.ix; inboxRender(); b.focus(); };
  for (const b of tabs) b.onclick = () => pick(b);
  sec.querySelector('[role=tablist]').addEventListener('keydown', e => { // the tabs' arrows (WAI-ARIA tabs, automatic activation)
    const i = tabs.indexOf(document.activeElement); if (i < 0) return;
    const j = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: tabs.length - 1 }[e.key];
    if (j === undefined) return;
    e.preventDefault(); pick(tabs[(j + tabs.length) % tabs.length]);
  });
  $('#inbox-all-read').onclick = async () => { try { const r = await post('api/notifications/read'); state.notifUnread = r.unread; await loadInbox(); } catch (e) { toast(e.message); } };
  // the entry: first of the sidebar, the phone bar's third tab; Notifications under it (in More on a phone)
  const a = Object.assign(document.createElement('a'), { id: 'nav-inbox', href: '#inbox', innerHTML: `${icon('inbox')}<span></span><b id="inbox-count" class="rail-badge" hidden></b>` });
  a.dataset.view = 'inbox'; a.querySelector('span').textContent = t('To handle');
  $('.rail .nav a[data-view=notifications]').before(a);
  const m = Object.assign(document.createElement('a'), { href: '#notifications', className: 'only-mobile', textContent: t('Notifications') }); m.dataset.view = 'notifications';
  $('#more-sheet a[data-view=mail]').after(m);
  // every badge update reaches this one (unread notifications, approvals, agents)
  const was = { setBadge, setFleetBadge };
  setBadge = () => { was.setBadge(); inboxChanged(); };
  setFleetBadge = () => { was.setFleetBadge(); inboxChanged(); };
  applyRail($('#shell').classList.contains('collapsed')); // its name as a tooltip on the icon rail
}
inboxNext();
// ---- end of To handle (D6) ----

/** Pilotage (D10): the tabs in the mockup's order (what asks for an action first; the work sites keep
 *  the app's « Missions », audit 8.5's vocabulary, for the mockup's « Chantiers ») and a short « Knowledge » on a phone, the agents' settings (Autonomy, Notify me, Permissions, What I
 *  know) in one menu behind a sliders button, icons on the toolbar. The same elements move: ids, handlers and loaders stay. */
function pilotNext() {
  const view = $('#view-pilotage'), nav = view?.querySelector('.pilot-tabs'); if (!nav) return;
  for (const k of ['agents', 'chantiers', 'roles', 'kb']) nav.append(nav.querySelector(`.ptab[data-ptab=${k}]`));
  const kb = nav.querySelector('.ptab[data-ptab=kb] > span:first-child');
  kb.classList.add('ptab-long'); kb.insertAdjacentHTML('afterend', `<span class="ptab-short">${esc(t('Knowledge'))}</span>`);
  // the toolbar: New session, Objectives and Connect a machine stay; the four settings go in the menu
  const tools = $('#ab .ab-tools');
  $('#ab-new-btn').insertAdjacentHTML('afterbegin', icon('plus'));
  $('#ab-connect').insertAdjacentHTML('afterbegin', icon('monitor'));
  const label = t('Pilot settings: autonomy, notifications, permissions, what I know');
  tools.insertAdjacentHTML('beforeend', `<div class="ab-set"><button type="button" id="ab-set-btn" class="btn btn-quiet small ab-set-btn" aria-haspopup="true" aria-expanded="false" aria-controls="ab-set-menu" aria-label="${esc(label)}" title="${esc(label)}">${icon('sliders-horizontal')}</button>
    <div id="ab-set-menu" class="menu ab-set-menu" hidden></div></div>`);
  const btn = $('#ab-set-btn'), menu = $('#ab-set-menu');
  for (const [sel, name] of [['#ab-auto-btn', 'gauge'], ['#ab-know-btn', 'brain']]) { const b = $(sel); b.classList.add('menu-item'); b.insertAdjacentHTML('afterbegin', icon(name)); menu.append(b); }
  const [notify, perms] = tools.querySelectorAll(':scope > label.ab-notify');
  notify.insertAdjacentHTML('afterbegin', icon('bell')); perms.insertAdjacentHTML('afterbegin', icon('shield-check'));
  menu.append(notify, perms);
  const show = open => { menu.hidden = !open; btn.setAttribute('aria-expanded', String(open)); };
  btn.onclick = () => { show(menu.hidden); if (!menu.hidden) menu.querySelector('button, select')?.focus(); };
  // Autonomy and What I know open their pane: the menu shuts behind them
  for (const sel of ['#ab-auto-btn', '#ab-know-btn']) $(sel).addEventListener('click', () => show(false));
  menu.addEventListener('keydown', e => { if (e.key === 'Escape') { e.stopPropagation(); show(false); btn.focus(); } });
  btn.addEventListener('keydown', e => { if (e.key === 'Escape' && !menu.hidden) { e.stopPropagation(); show(false); } });
  document.addEventListener('click', e => { if (!menu.hidden && !e.target.closest('.ab-set')) show(false); });
}
pilotNext();

// ---- accessibility pass (D14) ----
/** Accessibility pass (D14). A skip link before the sidebar; the main landmark named after the page and
 *  aria-current on the entry that shows it, kept by route(); on a phone, More lights up when the page lives in it; the reader
 *  takes the focus when it opens, keeps Tab inside it and gives the focus back when it shuts; the one unnamed field gets its
 *  name, and the sign-in its focus. Ids, classes and handlers stay: this only adds attributes and listens. */
function a11yNext() {
  const shell = $('#shell'), main = shell?.querySelector('main'); if (!main) return;
  main.tabIndex = -1;
  shell.insertAdjacentHTML('afterbegin', `<a class="skip-link" href="#">${esc(t('Skip to content'))}</a>`);
  shell.querySelector('.skip-link').addEventListener('click', e => { e.preventDefault(); main.focus(); });
  const phone = matchMedia('(max-width:760px)');
  const mark = () => {
    for (const a of document.querySelectorAll('.rail a')) { if (a.classList.contains('active')) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current'); }
    const view = main.querySelector(':scope > .view:not([hidden])'), v = view?.id.replace(/^view-/, '');
    const entry = document.querySelector(`.rail .nav a[data-view="${v}"]`) || document.querySelector(`.rail a[data-view="${v}"]`);
    const sub = view?.querySelector('.subtabs a.active');
    const name = (v === 'jobs' && sub ? sub : entry?.querySelector(':scope > span:not(.rail-badge)') || entry || view?.querySelector('h1, h2'))?.textContent.trim() || '';
    if (name) main.setAttribute('aria-label', name); else main.removeAttribute('aria-label');
    // on a phone the bar holds a few entries: the others live in More, which then shows where you are
    const more = $('#more-btn'), seen = [...document.querySelectorAll('.rail a.active')].some(a => a.getClientRects().length && !a.closest('#more-sheet'));
    more.classList.toggle('active', ['tasks', 'jobs', 'activity'].includes(v) || (phone.matches && !seen));
  };
  const routed = route;
  route = function () { const r = routed.apply(this, arguments); mark(); return r; };
  phone.addEventListener('change', mark);
  // the reader: an aside over the page, not a dialog, so the focus is moved and kept by hand
  const viewer = $('#viewer'); let from = null;
  viewer.tabIndex = -1;
  new MutationObserver(() => {
    const a = document.activeElement;
    if (!viewer.hidden) {
      if (viewer.contains(a)) return;
      from = a && a !== document.body ? { el: a, id: a.closest('[data-id]')?.dataset.id } : null;
      viewer.focus();
    } else if (from && (!a || a === document.body || viewer.contains(a))) {
      const el = from.el.isConnected ? from.el : from.id && document.querySelector(`#view-library .lib-row[data-id="${CSS.escape(from.id)}"]`);
      from = null; el?.focus();
    }
  }).observe(viewer, { attributes: true, attributeFilter: ['hidden'] });
  viewer.addEventListener('keydown', e => {
    if (e.key !== 'Tab') return;
    const stops = [...viewer.querySelectorAll('a[href], button, input, select, textarea, summary, iframe, audio[controls], video[controls], [tabindex]:not([tabindex="-1"]), [contenteditable]:not([contenteditable=false])')]
      .filter(x => !x.disabled && x.tabIndex >= 0 && x.checkVisibility({ visibilityProperty: true }) && !x.closest('[hidden], [inert]'));
    if (!stops.length) { e.preventDefault(); return; }
    const n = stops.length, at = document.activeElement, i = stops.indexOf(at);
    if (at === viewer || i >= 0) { e.preventDefault(); stops[at === viewer ? (e.shiftKey ? n - 1 : 0) : (i + (e.shiftKey ? n - 1 : 1)) % n].focus(); }
    // a stop the list does not know (a document's own): if Tab still left the reader, it comes back round
    else setTimeout(() => { if (!viewer.hidden && !viewer.contains(document.activeElement)) stops[e.shiftKey ? n - 1 : 0].focus(); });
  });
  // the sign-in shows after the script: its autofocus has gone by, so its field takes the focus here
  const login = showLogin;
  showLogin = function () { const r = login.apply(this, arguments); const f = [...document.querySelectorAll('#login input:not([type=hidden])')].find(x => x.getClientRects().length); if (f && !$('#login').contains(document.activeElement)) f.focus(); return r; };
  // Privacy's never-mask list: its summary is not its label, so the field is named once the table has drawn it
  const pii = loadPii;
  loadPii = async function () { try { return await pii.apply(this, arguments); } finally { $('#pii-never')?.setAttribute('aria-label', t('Never mask')); } };
}
a11yNext();
// ---- end of accessibility pass (D14) ----
// ---- cleanup (C2): the reader's backdrop, the page's heading ----
/** C2: the reader's darkened backdrop is a shadow, which no click can land on: a clear layer under the box takes the click,
 *  shuts the reader as Escape does (the a11y pass gives the focus back) and keeps it from the page behind. */
function readerScrim() {
  const viewer = $('#viewer'), scrim = document.createElement('div');
  scrim.className = 'viewer-scrim'; scrim.hidden = true;
  viewer.before(scrim);
  new MutationObserver(() => { scrim.hidden = viewer.hidden; }).observe(viewer, { attributes: true, attributeFilter: ['hidden'] });
  for (const type of ['pointerdown', 'mousedown', 'click']) scrim.addEventListener(type, e => { e.preventDefault(); e.stopPropagation(); if (type === 'click') closeViewer(); });
}
readerScrim();
/** C2: each page has one heading of level 1, out of sight (the pages' titles keep their h2 and their look): it reads the
 *  name the a11y pass gives main, and follows it. */
function pageHeading() {
  const main = $('#shell main'), h = document.createElement('h1');
  h.className = 'sr-only page-h1'; main.prepend(h);
  const name = () => { h.textContent = main.getAttribute('aria-label') || ''; };
  new MutationObserver(name).observe(main, { attributes: true, attributeFilter: ['aria-label'] }); name();
}
pageHeading();
// ---- end of cleanup (C2): the reader's backdrop, the page's heading ----

let start = startApp;
async function startApp() {
  $('#login').hidden = true; $('#shell').hidden = false;
  await refreshStatus();
  await loadSpaces();
  const fromHash = location.hash.match(/^#chat\/([\w-]+)/);
  let sp = fromHash ? state.spaces.find(x => x.slug === fromHash[1]) : null;
  if (!sp) { let saved = 0; try { saved = +(localStorage.getItem(LSK + 'talixio.space') || 0); } catch {} sp = state.spaces.find(x => x.id === saved && !x.archived); }
  await switchSpace(sp ? sp.id : 0, { keepHash: !fromHash });
  loadApprovals();
  offerSavedRecordings();
  route();
  clearInterval(state.pollTimer);
  state.pollTimer = setInterval(() => { poll(); }, 4000);
  setInterval(refreshStatus, 60000);
  pushSubscription().then(sub => { $('#notify-btn').hidden = !!sub || !('PushManager' in window) && !/iPhone|iPad/.test(navigator.userAgent); }).catch(() => {});
}

/** Signed in (password or passkey): the person's linked assistants open too (1.100.0: each ticket is presented in the
 *  background, a session, no page), then the app. */
async function signedInNow(r) {
  for (const o of r?.open || []) if (/^https?:\/\//.test(String(o.url || ''))) fetch(o.url, { mode: 'no-cors', credentials: 'include', cache: 'no-store', keepalive: true }).catch(() => {});
  await start(); if (!previewId) handleLaunch();
}
$('#login-form').onsubmit = async e => {
  e.preventDefault(); $('#login-error').textContent = '';
  const btn = $('#login-form button[type=submit]'); btn.disabled = true; // 1.99.2: a tap is seen at once, and not sent twice
  let signedIn = false;
  try {
    const r = await post('api/login', { password: $('#password').value, code: $('#login-code').value });
    signedIn = true;
    $('#password').value = $('#login-code').value = ''; $('#code-row').hidden = true;
    await signedInNow(r);
    offerPasskey();
  } catch (err) {
    // 1.99.2: the password was right but the next request came back signed out: this window does not keep the session
    // cookie (seen in apps installed on a phone). Said, rather than the sign-in shown again as if nothing happened.
    $('#login-error').textContent = signedIn && err.status === 401
      ? t('The password is right, but this window does not keep the sign-in. Open the address in the browser, sign in there, then install the app again from its menu.')
      : err.message;
    if (err.data?.need_code) { $('#code-row').hidden = false; $('#login-code').value = ''; $('#login-code').focus(); }
  } finally { btn.disabled = false; }
};
// S3 (Q25): a sign-out the server did not do is said; the sign-in screen would have hidden a session still open there
$('#logout').onclick = async () => {
  try { await post('api/logout'); } catch (e) { if (e.status !== 401) { toast(t('Not signed out: {e}', { e: e.message })); return; } } // 401: already signed out
  showLogin();
};
$('#composer').onsubmit = e => { e.preventDefault(); if (state.sending && !composerHasContent()) stopAnswer(); else send(); };
$('#input').addEventListener('input', () => { if (state.sending) sendMode(true); });
$('#attach').onclick = () => $('#file-input').click();
$('#file-input').onchange = e => { addFiles([...e.target.files]); e.target.value = ''; };
$('#mic').onclick = startRecording;
$('#rec-cancel').onclick = () => stopRecording(true);
$('#rec-voice').onclick = () => finishRecording(false);
$('#rec-meeting').onclick = () => finishRecording(true);
$('#input').addEventListener('paste', e => { const f = [...(e.clipboardData?.files || [])]; if (f.length) { e.preventDefault(); addFiles(f); } });
['dragover', 'dragenter'].forEach(t => $('#composer').addEventListener(t, e => { e.preventDefault(); $('#composer').classList.add('drag'); }));
['dragleave', 'drop'].forEach(t => $('#composer').addEventListener(t, () => $('#composer').classList.remove('drag')));
$('#composer').addEventListener('drop', e => { e.preventDefault(); addFiles([...(e.dataTransfer?.files || [])]); });
$('#input').addEventListener('input', () => { autosize(); clearTimeout(saveDraft.t); saveDraft.t = setTimeout(saveDraft, 400); });
$('#input').addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); send(); } });
$('#test-notify').onclick = async () => {
  $('#test-result').textContent = 'Sending…';
  try {
    const { results } = await post('api/notify/test');
    const shown = Object.entries(results).filter(([, r]) => r === 'sent' || r.startsWith('error'));
    $('#test-result').innerHTML = shown.length ? shown.map(([k, r]) => `<div><span class="no-i18n">${esc(k)}:</span> <span>${esc(r === 'sent' ? 'sent' : r.replace(/^error: /, ''))}</span></div>`).join('')
      : esc('No notification channel is set up yet.');
    loadChannels();
  } catch (e) { $('#test-result').textContent = e.message; }
};
$('#search-form').onsubmit = e => {
  e.preventDefault();
  const q = $('#search-q').value.trim(); const box = $('#search-results');
  if (!q) { memSearchClear(); return; }
  $('#view-memory').classList.add('searching'); $('#mem-results').hidden = false;
  document.querySelectorAll('#view-memory .set-sec[data-sec]').forEach(s => { s.hidden = true; });
  const hit = r => `<div class="hit"><div class="meta"><span class="chip">${esc(r.label)}</span><span>${new Date(r.ts * 1000).toLocaleString(LOCALE, { dateStyle: 'medium', timeStyle: 'short' })}</span>${r.sim != null ? `<span>${Math.round(r.sim * 100)}% similar</span>` : ''}</div>${esc(r.text.slice(0, 600))}</div>`;
  twoPass('memory', 'api/search?q=' + encodeURIComponent(q), (results, phase, err) => {
    if (phase === 'error') { box.innerHTML = `<div class="placeholder">${esc(err.message)}</div>`; return; }
    if (!results) { box.innerHTML = searchWait('Searching…'); return; }
    box.innerHTML = (phase === 'meaning' ? searchWait('Searching by meaning…') : '') + results.map(hit).join('') + (phase === 'done' && !results.length ? '<div class="placeholder">Nothing found.</div>' : '');
  });
};
$('#search-q').addEventListener('input', e => { if (!e.target.value.trim() && !$('#mem-results').hidden) memSearchClear(); });
$('#search-q').addEventListener('keydown', e => { if (e.key === 'Escape') memSearchClear(); });
$('#search-clear').onclick = () => memSearchClear();
/** Real costs read from the providers' billing APIs (Admin keys): one line per source. */
function renderBilling(b) {
  const list = b?.sources || [];
  $('#billing').hidden = !list.length;
  $('#billing-list').innerHTML = list.map(s => `<li><b class="no-i18n">${esc(s.name)}</b>${s.scope ? ` <span class="muted no-i18n">(${esc(s.scope)})</span>` : ''}: `
    + (s.synced ? `${esc(usdf(s.month))} ${esc(t('billed this month'))} · ${esc(t('read'))} ${fmtTime(s.synced)}` : esc(t('not read yet')))
    + (s.error ? ` · <span class="err">${esc(t('last try failed:'))} <span class="no-i18n">${esc(s.error)}</span></span>` : '') + '</li>').join('');
}
$('#billing-sync').onclick = async e => {
  e.target.disabled = true;
  try { renderBilling(await post('api/billing/sync', {})); loadActivity(); }
  catch (err) { toast(err.message); }
  finally { e.target.disabled = false; }
};
/**
 * The quota register (1.130.0, S-5): each provider this month by call type, its limit (editable), the background limit and
 * the objectives' share of the Claude plan's week.
 */
/* 1.139.0 (J3-10): the week's indicators, counted from truths outside the agents (your decisions, the checks, your votes). */
function renderIndicators(d) {
  const w = d.week, b = d.before;
  const pct = (x, y) => x == null ? `<span class="muted">${esc(t('nothing yet'))}</span>`
    : `<b class="no-i18n">${x} %</b>${y != null && y !== x ? ` <span class="muted small no-i18n">${x > y ? '▲' : '▼'} ${y} %</span>` : ''}`;
  const rows = [
    ['Requests you approved', pct(w.accepted, b.accepted), t('{a} approved, {r} refused, {v} « yes, but », {e} left to expire', { a: w.approved, r: w.refused, v: w.revised, e: w.expired })],
    ['Objectives met by their checks', pct(w.goals, b.goals), t('{m} met, {s} stopped, {f} failed', { m: w.goals_met, s: w.goals_stopped, f: w.goals_failed })],
    ['Your 👍 on the routines', pct(w.votes, b.votes), t('{u} 👍, {d} 👎', { u: w.votes_up, d: w.votes_down })],
    ['Gestures prepared for you, done', pct(w.gestures, b.gestures), t('{d} done, {x} not to do', { d: w.gestures_done, x: w.gestures_dropped })],
  ];
  $('#indicators').innerHTML = `<h3>${esc(t('Indicators'))}</h3><p class="muted small">${esc(t('The last 7 days, against the 7 before. Counted without a model, only from what the agents do not decide: your decisions, the checks, your votes.'))}</p>
    <div class="table-wrap"><table id="indicator-table"><tbody>${rows.map(([k, v, n]) => `<tr><th scope="row">${esc(t(k))}</th><td>${v}</td><td class="muted small">${esc(n)}</td></tr>`).join('')}</tbody></table></div>
    <p class="muted small">${esc(t('{n} watcher event(s) this week, {r} delivery(ies) refused for a bad signature in all; {l} loose end(s) now.', { n: w.watch_events, r: d.watch_refused, l: d.loose_ends }))}</p>`;
}
function renderQuotas(q) {
  state.quotaNames = q.names || {};
  const name = id => state.quotaNames[id] || id;
  const cell = v => v ? esc(usdf(v, v < 1 ? 3 : 2)) : '–';
  const rows = q.providers.map(p => `<tr data-p="${esc(p.id)}"><td class="no-i18n">${esc(name(p.id))}</td><td>${cell(p.types.conversation)}</td><td>${cell(p.types.voice)}</td><td>${cell(p.types.background)}</td>`
    + `<td class="${p.ratio >= 1 ? 'quota-over' : p.ratio >= 0.8 ? 'quota-low' : ''}"><b>${esc(usdf(p.spent))}</b>${p.limit ? ` <span class="muted small">${esc(Math.round(p.ratio * 100) + ' %')}</span>` : ''}</td>`
    + `<td><input type="number" min="0" step="0.5" value="${p.limit ?? ''}" aria-label="${esc(t('Limit for {name}', { name: name(p.id) }))}"></td></tr>`);
  $('#quota-table tbody').innerHTML = rows.join('') || `<tr><td colspan="6" class="muted">${esc(t('Nothing spent on models this month.'))}</td></tr>`;
  const shown = new Set(q.providers.map(p => p.id));
  $('#quota-add').innerHTML = `<option value="">–</option>` + Object.keys(state.quotaNames).filter(id => !shown.has(id) && id !== 'max').map(id => `<option value="${esc(id)}" class="no-i18n">${esc(name(id))}</option>`).join('');
  $('#quota-background').value = q.limits.type.background ?? '';
  $('#quota-objectives').value = q.limits.objectives_week || '';
  const m = q.max;
  $('#quota-max').textContent = m && m.week != null ? t('Claude plan: {used}% of the week used, {elapsed}% of the week gone.', { used: Math.round(m.week), elapsed: m.elapsed ?? '?' })
    + (q.limits.objectives_week ? ' ' + t('Objectives stop at {share}%.', { share: q.limits.objectives_week }) : '') : t('Claude plan: no reading yet (the status line of a Claude Code session sends it).');
}
$('#quota-add').onchange = e => {
  const id = e.target.value; if (!id) return;
  const tr = document.createElement('tr'); tr.dataset.p = id;
  tr.innerHTML = `<td class="no-i18n">${esc(state.quotaNames?.[id] || id)}</td><td>–</td><td>–</td><td>–</td><td>–</td><td><input type="number" min="0" step="0.5" aria-label="${esc(t('Limit for {name}', { name: state.quotaNames?.[id] || id }))}"></td>`;
  const body = $('#quota-table tbody'); if (!body.querySelector('tr[data-p]')) body.textContent = '';
  body.append(tr); e.target.querySelector(`option[value="${CSS.escape(id)}"]`)?.remove(); e.target.value = ''; tr.querySelector('input').focus();
};
$('#quota-form').onsubmit = async e => {
  e.preventDefault();
  const provider = {};
  $('#quota-table tbody').querySelectorAll('tr[data-p]').forEach(tr => { const v = +tr.querySelector('input').value; if (v > 0) provider[tr.dataset.p] = v; });
  const bg = +$('#quota-background').value;
  try {
    const r = await post('api/quotas', { provider, type: bg > 0 ? { background: bg } : {}, objectives_week: +$('#quota-objectives').value || 0 });
    renderQuotas({ ...r.quotas, names: state.quotaNames }); toast(t('Quotas saved.'));
  } catch (err) { toast(err.message); }
};
$('#bill-form').onsubmit = async e => {
  e.preventDefault();
  try { await post('api/bill', { month: $('#bill-month').value, amount: +$('#bill-amount').value, currency: $('#bill-currency').value }); $('#bill-amount').value = ''; loadActivity(); }
  catch (err) { toast(err.message); }
};
$('#skill-save').onclick = async () => {
  try { await post('api/skills/' + encodeURIComponent(state.skill), { content: $('#skill-editor').value }); $('#skill-state').textContent = 'Saved'; loadSkills(); }
  catch (e) { toast(e.message); }
};
$('#skill-cancel').onclick = () => { $('#skill-edit').hidden = true; };
$('#script-save').onclick = async () => {
  try {
    if (state.script) await post('api/scripts/' + encodeURIComponent(state.script), { content: $('#script-editor').value });
    else state.script = (await post('api/scripts', { content: $('#script-editor').value })).name; // a new one: named by its header
    $('#script-state').textContent = 'Saved'; loadScripts();
  } catch (e) { toast(e.message); }
};
$('#script-new').onclick = () => {
  state.script = null; $('#script-state').textContent = ''; $('#script-edit').hidden = false;
  $('#script-editor').value = `"""\nname: my-script\ndescription: ${t('What it does, so the assistant knows when to use it')}\nusage: my-script <in.csv> <out.csv>\n"""\nimport sys\n\n`;
  $('#script-editor').focus();
};
$('#script-upload').onchange = async e => {
  const f = e.target.files[0]; e.target.value = '';
  if (!f) return;
  try {
    const { name } = await post('api/scripts', { content: await f.text(), name: f.name.replace(/\.py$/i, '') });
    toast(t('Script {name} added', { name })); loadScripts();
  } catch (err) { toast(err.message); }
};
$('#script-cancel').onclick = () => { $('#script-edit').hidden = true; };
$('#mem-editor').addEventListener('input', () => {
  const dirty = $('#mem-editor').value !== (state.memFiles[state.memFile] ?? '');
  $('#mem-state').textContent = dirty ? 'Unsaved changes' : ''; $('#mem-revert').hidden = !dirty;
  if (state.memInfo.dirty !== dirty) { state.memInfo.dirty = dirty; renderMemNav(); }
});
$('#mem-revert').onclick = () => loadMemoryTab();
$('#mem-save').onclick = async () => {
  try {
    await post('api/memory', { file: state.memFile, content: $('#mem-editor').value });
    state.memFiles[state.memFile] = $('#mem-editor').value; $('#mem-state').textContent = 'Saved';
    $('#mem-revert').hidden = true; state.memInfo.dirty = false; renderMemNav();
  } catch (e) { toast(e.message); }
};
// tapping the Library tab while already in the library goes back to the top
document.querySelectorAll('.rail a[data-view=library]').forEach(a => a.addEventListener('click', e => {
  if (!$('#view-library').hidden) { e.preventDefault(); libGo('/'); }
}));
$('#lib-upload-input').onchange = e => { libUpload([...e.target.files]); e.target.value = ''; };
// one "＋ New" menu: everything that adds something to the folder
const libNewFolder = () => libInline(lib.folder === '/' ? '/' : lib.folder + '/', 'New folder path, e.g. /Clients/Alice', async v => {
  const { folder } = await post('api/library/folder', { path: v }); toast('Folder created'); libGo(folder);
});
$('#lib-add').onclick = e => {
  e.stopPropagation();
  if (lib.readonly) return;
  openRowMenu(e.currentTarget, [
    { label: t('Upload'), run: () => $('#lib-upload-input').click() },
    { label: t('New file…'), run: () => newFileDialog() },
    { label: t('New note'), run: () => newNote() },
    { label: t('New folder'), run: libNewFolder },
  ]);
};
$('#lib-folder-menu').onclick = e => { e.stopPropagation(); libFolderToolsMenu(e.currentTarget); };
// the search field: a magnifier on a phone that opens over the toolbar; on a computer always there, its options shown while it is used
$('#lib-search-toggle').onclick = () => { $('#lib-search').classList.add('open'); $('#lib-q').focus(); };
$('#lib-q').addEventListener('blur', () => setTimeout(() => { const f = $('#lib-search'); if (!f.contains(document.activeElement) && !$('#lib-q').value) f.classList.remove('open'); }, 150));
$('#lib-inline-cancel').onclick = () => { $('#lib-inline').hidden = true; };
['dragover', 'dragenter'].forEach(t => $('#lib-main').addEventListener(t, e => { if (e.dataTransfer?.types.includes('Files')) { e.preventDefault(); $('#lib-main').classList.add('drag'); } }));
$('#lib-main').addEventListener('dragleave', e => { if (!$('#lib-main').contains(e.relatedTarget)) $('#lib-main').classList.remove('drag'); });
$('#lib-main').addEventListener('drop', e => { e.preventDefault(); $('#lib-main').classList.remove('drag'); libUpload([...(e.dataTransfer?.files || [])]); });
/**
 * Library search: keywords first (instant), then by meaning (slower: the local model), which completes the list.
 * One search at a time: a new one, another folder or Cancel stops it, and an answer that comes late is dropped.
 * While results are shown, the folder's list is hidden: never both.
 */
const SPIN_SVG = icon('loader-circle', 'spin');
function libSearchRender() {
  const box = $('#lib-results'), { q, folder, phase } = libSearch;
  box.hidden = false; $('#lib-list').hidden = true; box.innerHTML = '';
  const where = folder !== '/' ? ' ' + t('in {folder}', { folder }) : '';
  const head = document.createElement('div'); head.className = 'search-head';
  const names = libSearch.names || { files: [], folders: [] };
  const byName = new Set(names.files.map(f => f.id));
  const results = libSearch.results?.filter(r => !byName.has(r.id)); // a file found by its name is listed once
  const n = (results?.length || 0) + names.files.length + names.folders.length;
  const found = () => n === 1 ? t('1 result for “{q}”', { q }) : t('{n} results for “{q}”', { n, q });
  const status = phase === 'quick' ? t('Searching for “{q}”…', { q }) + where
    : phase === 'meaning' ? (n ? found() : t('No word match for “{q}”', { q })) + where + ' · ' + t('looking by meaning…')
    : (n ? found() : t('Nothing found for “{q}”', { q })) + where + (phase === 'stopped' ? ' · ' + t('word matches only (stopped)') : '');
  head.innerHTML = `${phase === 'quick' || phase === 'meaning' ? SPIN_SVG : ''}<span class="small">${esc(status)}</span><span class="spacer"></span>`
    + (phase === 'quick' || phase === 'meaning' ? `<button class="btn small" type="button" data-a="stop">${esc(t('Cancel'))}</button>` : '')
    + `<button class="btn small btn-quiet" type="button" data-a="close">${esc(t('Close the search'))}</button>`;
  head.querySelector('[data-a=stop]')?.addEventListener('click', () => libSearchStop());
  head.querySelector('[data-a=close]').onclick = () => libSearchClose();
  box.append(head);
  if (names.files.length || names.folders.length) { // "where is…": matching names first
    const sub = document.createElement('div'); sub.className = 'search-sub muted small'; sub.textContent = t('By name'); box.append(sub);
    const list = document.createElement('div'); list.className = 'lib-list';
    for (const d of names.folders) {
      const el = document.createElement('a'); el.href = '#'; el.className = 'lib-row';
      el.innerHTML = `<span class="ico folder">${icon('folder')}</span><span class="name"><b>${esc(d.path.split('/').pop())}</b><span class="snippet">${esc(d.path)} · ${esc(d.total === 1 ? t('1 file') : t('{n} files', { n: d.total }))}</span></span>`;
      el.onclick = e => { e.preventDefault(); libSearchClose(); libGo(d.path); };
      list.append(el);
    }
    for (const f of names.files) list.append(fileRow({ ...f, size: 0, created: 0, status: 'ready' }, f.folder));
    box.append(list);
    if (results?.length) { const s2 = document.createElement('div'); s2.className = 'search-sub muted small'; s2.textContent = t('In the content'); box.append(s2); }
  }
  if (results?.length) {
    const list = document.createElement('div'); list.className = 'lib-list';
    for (const r of results) list.append(fileRow({ ...r, size: 0, created: 0, status: 'ready' }, `${joinPath(r.folder, r.name)} · ${r.snippet}`));
    box.append(list);
  }
}
/** Stop the running search; what was found so far stays (nothing yet: back to the folder). */
function libSearchStop() {
  if (!libSearch.ctl) return;
  libSearch.ctl.abort(); libSearch.ctl = null;
  if (libSearch.phase === 'quick') return libSearchClose();
  libSearch.phase = 'stopped'; libSearchRender();
}
/** Back to the folder's list. */
function libSearchClose() {
  libSearch.ctl?.abort(); libSearch.ctl = null; libSearch.phase = ''; libSearch.results = null; libSearch.names = null;
  libRegex.on = false; libRegex.picked = new Set();
  $('#lib-results').hidden = true; $('#lib-results').innerHTML = ''; $('#lib-list').hidden = false;
}

// Power search by name with a regular expression; results carry checkboxes and bulk actions (move, delete, zip).
const libRegex = { on: false, q: '', folder: '/', files: [], folders: [], picked: new Set() };
async function libRegexSearch(q, folder) {
  libSearch.phase = ''; // not the keyword/meaning flow
  Object.assign(libRegex, { on: true, q, folder, files: [], folders: [], picked: new Set() });
  const box = $('#lib-results'); box.hidden = false; $('#lib-list').hidden = true;
  box.innerHTML = `<div class="search-head"><span class="small">${esc(t('Searching names for /{q}/…', { q }))}</span></div>`;
  try {
    const r = await api(`api/library/find-regex?q=${encodeURIComponent(q)}&folder=${encodeURIComponent(folder)}`);
    libRegex.files = r.files; libRegex.folders = r.folders; libRegexRender();
  } catch (err) { box.innerHTML = `<div class="search-head"><span class="small error">${esc(err.message)}</span><span class="spacer"></span><button class="btn small btn-quiet" type="button" data-a="close">${esc(t('Close the search'))}</button></div>`; box.querySelector('[data-a=close]').onclick = libSearchClose; }
}
function libRegexRender() {
  const box = $('#lib-results'), { q, folder, files, folders, picked } = libRegex;
  box.hidden = false; $('#lib-list').hidden = true; box.innerHTML = '';
  const where = folder !== '/' ? ' ' + t('in {folder}', { folder }) : '';
  const n = files.length + folders.length;
  const head = document.createElement('div'); head.className = 'search-head';
  head.innerHTML = `<span class="small">${esc(n === 1 ? t('1 name matches /{q}/', { q }) : t('{n} names match /{q}/', { n, q }))}${esc(where)}</span><span class="spacer"></span>`
    + `<button class="btn small btn-quiet" type="button" data-a="close">${esc(t('Close the search'))}</button>`;
  head.querySelector('[data-a=close]').onclick = libSearchClose;
  box.append(head);
  if (!n) { const p = document.createElement('div'); p.className = 'placeholder'; p.textContent = t('No name matches /{q}/', { q }); box.append(p); return; }
  // bulk action bar (shown when at least one file is ticked)
  const bar = document.createElement('div'); bar.className = 'bulk-bar'; bar.hidden = !picked.size;
  bar.innerHTML = `<label class="small"><input type="checkbox" id="rx-all"> ${esc(t('All'))}</label><span class="small bulk-n"></span><span class="spacer"></span>`
    + `<button class="btn small" type="button" data-a="move">${esc(t('Move to…'))}</button>`
    + `<a class="btn small" data-a="zip">${esc(t('Download zip'))}</a>`
    + `<button class="btn small btn-quiet danger" type="button" data-a="del">${esc(t('Delete'))}</button>`;
  box.append(bar);
  const refreshBar = () => {
    bar.hidden = !picked.size; bar.querySelector('.bulk-n').textContent = picked.size ? t('{n} selected', { n: picked.size }) : '';
    const all = bar.querySelector('#rx-all'); all.checked = picked.size === files.length && files.length > 0; all.indeterminate = picked.size > 0 && picked.size < files.length;
    const zip = bar.querySelector('[data-a=zip]'); zip.href = `api/library/zip?folder=/&ids=${[...picked].join(',')}`; zip.setAttribute('download', 'library-selection.zip');
  };
  bar.querySelector('#rx-all').onchange = e => { picked.clear(); if (e.target.checked) for (const f of files) picked.add(f.id); box.querySelectorAll('.rx-pick').forEach(c => c.checked = e.target.checked); refreshBar(); };
  bar.querySelector('[data-a=move]').onclick = () => libInline('/', t('Move {n} files to which folder?', { n: picked.size }), async v => {
    const r = await post('api/files/bulk', { ids: [...picked], action: 'move', folder: v });
    toast(t('{n} moved', { n: r.done }) + (r.failed?.length ? ' · ' + r.failed.length + ' ' + t('failed') : '')); libRegexSearch(q, folder); loadLibrary();
  }, true);
  bar.querySelector('[data-a=del]').onclick = async ev => {
    const b = ev.currentTarget;
    if (b.dataset.c !== '1') { b.dataset.c = '1'; b.textContent = t('Delete {n}?', { n: picked.size }); return; }
    try { const r = await post('api/files/bulk', { ids: [...picked], action: 'delete' }); toast(t('{n} moved to the trash', { n: r.done })); libRegexSearch(q, folder); loadLibrary(); } catch (e) { toast(e.message); }
  };
  if (folders.length) {
    const sub = document.createElement('div'); sub.className = 'search-sub muted small'; sub.textContent = t('Folders'); box.append(sub);
    const list = document.createElement('div'); list.className = 'lib-list';
    for (const d of folders) {
      const el = document.createElement('a'); el.href = '#'; el.className = 'lib-row';
      el.innerHTML = `<span class="ico folder">${icon('folder')}</span><span class="name"><b>${esc(d.path.split('/').pop())}</b><span class="snippet">${esc(d.path)} · ${esc(d.total === 1 ? t('1 file') : t('{n} files', { n: d.total }))}</span></span>`;
      el.onclick = e => { e.preventDefault(); libSearchClose(); libGo(d.path); };
      list.append(el);
    }
    box.append(list);
  }
  if (files.length) {
    const sub = document.createElement('div'); sub.className = 'search-sub muted small'; sub.textContent = t('Files'); box.append(sub);
    const list = document.createElement('div'); list.className = 'lib-list';
    for (const f of files) {
      const wrap = document.createElement('div'); wrap.className = 'rx-item';
      const cb = document.createElement('input'); cb.type = 'checkbox'; cb.className = 'rx-pick'; cb.checked = picked.has(f.id);
      cb.onclick = e => { e.stopPropagation(); cb.checked ? picked.add(f.id) : picked.delete(f.id); refreshBar(); };
      const row = fileRow({ ...f, created: 0, status: 'ready' }, joinPath(f.folder, f.name));
      wrap.append(cb, row); list.append(wrap);
    }
    box.append(list);
  }
  refreshBar();
}
$('#lib-search').onsubmit = async e => {
  e.preventDefault();
  libSearch.ctl?.abort(); libSearch.ctl = null; // a new search replaces the running one
  const q = $('#lib-q').value.trim();
  if (!q) return libSearchClose();
  const folder = $('#lib-scope').checked ? lib.folder : '/';
  if ($('#lib-regex').checked) return libRegexSearch(q, folder);
  const ctl = new AbortController();
  Object.assign(libSearch, { ctl, q, folder, results: null, names: null, phase: 'quick' });
  libSearchRender();
  const url = `api/library/search?q=${encodeURIComponent(q)}&folder=${encodeURIComponent(folder)}`;
  try {
    const quick = await api(url + '&mode=quick', { signal: ctl.signal });
    if (libSearch.ctl !== ctl) return; // stopped, or another search started
    libSearch.results = quick.results; libSearch.names = quick.names;
    if (!quick.more) { libSearch.ctl = null; libSearch.phase = 'done'; return libSearchRender(); }
    libSearch.phase = 'meaning'; libSearchRender();
    const full = await api(url, { signal: ctl.signal });
    if (libSearch.ctl !== ctl) return;
    libSearch.ctl = null; libSearch.results = full.results; libSearch.phase = 'done'; libSearchRender();
  } catch (err) {
    if (err.name === 'AbortError' || libSearch.ctl !== ctl) return;
    libSearch.ctl = null;
    if (libSearch.phase === 'meaning') { libSearch.phase = 'stopped'; libSearchRender(); toast(err.message); }
    else { libSearchClose(); toast(err.message); }
  }
};
document.addEventListener('keydown', e => { // Esc: stops a running search (then closes it), unless a document or a dialog is open
  if (e.key !== 'Escape' || (!libSearch.phase && !libRegex.on) || $('#view-library').hidden || !$('#viewer').hidden || document.querySelector('dialog[open]')) return;
  e.preventDefault(); libSearch.ctl ? libSearchStop() : libSearchClose();
});
$('#viewer-close').onclick = ftabLeave; // 1.92.0: a saved file's tab closes with it, unsaved changes stay in theirs
// on a phone only the main actions show; "More" unfolds the rest
function moreActions(open) {
  $('.viewer-actions').classList.toggle('open', open);
  $('#viewer-more').setAttribute('aria-expanded', String(open));
  $('#viewer-more').textContent = open ? t('Less') : t('More') + ' ▾';
}
$('#viewer-more').onclick = () => moreActions(!$('.viewer-actions').classList.contains('open'));
// capture: seen before the Markdown editor closes its own menu, which is all Esc does then
const MD_MENUS = ['slash-menu', 'toolbar', 'link-edit', 'link-preview'].map(c => `#viewer .milkdown-${c}[data-show=true]`).join() + ',#viewer .top-bar-heading-dropdown';
let mdMenuOpen = false;
window.addEventListener('keydown', e => { mdMenuOpen = e.key === 'Escape' && !!$(MD_MENUS); }, true);
document.addEventListener('keydown', e => { if (e.key === 'Escape' && !$('#viewer').hidden && !mdMenuOpen && !document.querySelector('dialog[open]')) $('#viewer').classList.contains('full') ? fullViewer(false) : ftabLeave(); });
$('#viewer-form-cancel').onclick = () => { $('#viewer-form').hidden = true; };
$('#viewer-rename').onclick = () => viewerForm(lib.file.name, async v => { const d = await withReplace(r => post(`api/files/${lib.file.id}/rename`, { name: v, ...r })); if (!d) return; await loadLibrary(); openFile(d.file.id); });
$('#viewer-move').onclick = () => viewerForm(lib.file.folder, async v => { const d = await withReplace(r => post(`api/files/${lib.file.id}/move`, { folder: v, ...r })); if (!d) return; toast('Moved to ' + d.file.folder); await loadLibrary(); openFile(d.file.id); }, true);
/**
 * A rename or move onto a name already used there: the server says so (409), the user chooses.
 * Replace: that file gets this content (what it held becomes a version). Keep both: this one is named "name (2)".
 * Resolves to the answer, or null when the user cancels.
 */
async function withReplace(send) {
  try { return await send({}); } catch (e) {
    if (e.status !== 409 || !e.data?.conflict) throw e;
    const choice = await chooseReplace();
    return choice === null ? null : send({ replace: choice });
  }
}
function chooseReplace() {
  return new Promise(resolve => {
    const d = document.createElement('dialog'); d.className = 'dialog'; d.setAttribute('aria-labelledby', 'rp-title');
    d.innerHTML = `<h3 id="rp-title">${esc(t('Replace or keep both?'))}</h3><p>${esc(t('Another file there already has this name.'))}</p>`
      + `<p class="muted small">${esc(t('Replace: that file gets this content, and what it held stays available in its Versions for 30 days. Keep both: this one gets a number, like “name (2)”.'))}</p>`
      + `<div class="row"><button class="btn btn-primary" data-c="1" type="button">${esc(t('Replace'))}</button><button class="btn" data-c="0" type="button">${esc(t('Keep both'))}</button><span class="spacer"></span><button class="btn btn-quiet" data-c="" type="button">${esc(t('Cancel'))}</button></div>`;
    let answer = null;
    d.querySelectorAll('[data-c]').forEach(b => b.onclick = () => { answer = b.dataset.c === '' ? null : b.dataset.c === '1'; d.close(); });
    d.addEventListener('close', () => { d.remove(); resolve(answer); });
    document.body.append(d); d.showModal();
  });
}
/** Earlier contents of the file open in the viewer, kept 30 days: download one, or bring it back. */
async function showVersions(f, ro) {
  const box = $('#viewer-versions'); if (!box) return;
  let list;
  try { ({ versions: list } = await api(`api/files/${f.id}/versions`)); } catch { return; }
  if (lib.file?.id !== f.id || !list.length) return;
  box.hidden = false;
  box.innerHTML = `<summary>${esc(t('Versions'))} (${list.length})</summary><p class="muted small">${esc(t('Earlier contents of this file, kept 30 days after it was replaced.'))}</p>`
    + list.map(v => `<div class="version-row"><span>${esc(new Date(v.created * 1000).toLocaleString(LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }))} · ${fmtSize(v.size)}</span><span class="spacer"></span>`
      + `<a class="btn small btn-quiet" href="api/files/${f.id}/versions/${v.id}/file" download>${esc(t('Download'))}</a>`
      + (ro ? '' : `<button class="btn small" data-v="${v.id}" type="button">${esc(t('Restore'))}</button>`) + '</div>').join('');
  box.querySelectorAll('[data-v]').forEach(b => b.onclick = async () => {
    try { await post(`api/files/${f.id}/versions/${b.dataset.v}/restore`); toast(t('Version restored; the content it replaced is now a version too')); await loadLibrary(); ftabDirty(f.id, false); openFile(f.id); } // the version asked for, not the unsaved text
    catch (e) { toast(e.message); }
  });
}
$('#viewer-reindex').onclick = async () => { try { await post(`api/files/${lib.file.id}/reindex`); toast('It will be read again in a moment'); await loadLibrary(); openFile(lib.file.id); } catch (e) { toast(e.message); } };
$('#viewer-delete').onclick = async () => {
  const b = $('#viewer-delete');
  if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = 'Confirm delete'; return; }
  try { const gone = lib.file.id; await post(`api/files/${gone}/delete`); toast(t('Moved to the trash: restorable for {n} days', { n: 30 })); ftabRemove(gone); closeViewer(); loadLibrary(); } catch (e) { toast(e.message); }
};
$('#viewer-ask').onclick = () => {
  const f = lib.file;
  state.pending.push({ id: f.id, info: f }); renderPending();
  closeViewer(); location.hash = '#chat';
  setTimeout(() => { autosize(); $('#input').focus(); }, 50); // the document is attached: the question is enough
};
function closeMore() { $('#more-sheet').hidden = true; $('#more-btn').setAttribute('aria-expanded', 'false'); }
$('#more-btn').onclick = e => {
  e.stopPropagation();
  if (!$('#more-sheet').hidden) { closeMore(); return; }
  $('#more-install').hidden = $('#install-btn').hidden;
  $('#more-sheet').hidden = false; $('#more-btn').setAttribute('aria-expanded', 'true');
};
$('#more-sheet').addEventListener('click', e => { if (e.target.closest('a')) closeMore(); });
$('#more-logout').onclick = () => { closeMore(); $('#logout').click(); };
$('#more-install').onclick = () => { closeMore(); $('#install-btn').click(); };
document.addEventListener('click', e => { if (!e.target.closest('.more-wrap')) closeMore(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape' && !$('#more-sheet').hidden) { closeMore(); $('#more-btn').focus(); } });
document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
window.addEventListener('hashchange', route);

// ---- installable app (PWA) ----
const pwa = { prompt: null, standalone: matchMedia('(display-mode: standalone)').matches || navigator.standalone === true };
function banner(text, action, onAction, kind = '') {
  const b = $('#banner'); b.className = 'banner ' + kind; b.hidden = !text; $('#banner-text').textContent = text || '';
  const a = $('#banner-action'); a.hidden = !action; a.textContent = action || ''; a.onclick = onAction || null;
}
function platform() {
  const ua = navigator.userAgent;
  if (/iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)) return 'ios';
  if (/Android/.test(ua)) return 'android';
  if (/Safari/.test(ua) && !/Chrome|Chromium|Edg/.test(ua)) return 'mac-safari';
  if (/Firefox/.test(ua)) return 'firefox';
  return 'desktop';
}
function installHelp() {
  const steps = {
    ios: '<ol><li>Open this page in <b>Safari</b>.</li><li>Tap the <b>Share</b> button (square with an arrow).</li><li>Choose <b>Add to Home Screen</b>, then <b>Add</b>.</li><li>Open Talixio from your home screen, then turn on notifications in Settings.</li></ol>',
    'mac-safari': '<ol><li>In Safari\'s menu bar choose <b>File → Add to Dock…</b></li><li>Click <b>Add</b>: Talixio opens in its own window from the Dock.</li></ol>',
    firefox: '<p>Firefox on computers can\'t install web apps. Use Chrome, Edge or Safari, or on Android use Firefox\'s menu → <b>Install</b>.</p>',
    android: '<ol><li>Open the browser menu (⋮).</li><li>Choose <b>Install app</b> or <b>Add to Home screen</b>.</li></ol>',
    desktop: '<ol><li>Click the install icon at the right of the address bar (a screen with an arrow), or open the menu (⋮).</li><li>Choose <b>Install Talixio</b>.</li></ol>',
  };
  $('#install-steps').innerHTML = steps[platform()] || steps.desktop;
  $('#install-help').hidden = false;
}
async function install() {
  if (pwa.prompt) { pwa.prompt.prompt(); const { outcome } = await pwa.prompt.userChoice; pwa.prompt = null; if (outcome === 'accepted') toast('Installing Talixio…'); updateInstallUi(); }
  else installHelp();
}
function updateInstallUi() {
  const can = !pwa.standalone;
  $('#install-btn').hidden = !(can && pwa.prompt);
  $('#install-card').hidden = !can;
}
window.addEventListener('beforeinstallprompt', e => { e.preventDefault(); pwa.prompt = e; updateInstallUi(); });
window.addEventListener('appinstalled', () => { pwa.prompt = null; toast('Talixio is installed.'); updateInstallUi(); });
$('#install-btn').onclick = install;
$('#install-card-btn').onclick = install;
$('#install-close').onclick = () => { $('#install-help').hidden = true; };
updateInstallUi();

async function registerServiceWorker() {
  if (!('serviceWorker' in navigator) || !(location.protocol === 'https:' || ['localhost', '127.0.0.1'].includes(location.hostname))) return;
  try {
    const reg = await navigator.serviceWorker.register('sw.js', { scope: './', updateViaCache: 'none' });
    const offerUpdate = w => banner('A new version of Talixio is ready.', 'Reload', () => { state.updateAccepted = true; w.postMessage('update'); });
    if (reg.waiting && navigator.serviceWorker.controller) offerUpdate(reg.waiting);
    reg.addEventListener('updatefound', () => {
      const w = reg.installing;
      w?.addEventListener('statechange', () => { if (w.state === 'installed' && navigator.serviceWorker.controller) offerUpdate(w); });
    });
    let reloading = false;
    // reload only when the user accepted an update (the first install also changes the controller)
    navigator.serviceWorker.addEventListener('controllerchange', () => { if (!reloading && state.updateAccepted) { reloading = true; location.reload(); } });
    setInterval(() => reg.update().catch(() => {}), 60 * 60 * 1000); // installed apps stay open for days
  } catch {}
}
function onlineState() {
  if (navigator.onLine) { if ($('#banner').classList.contains('offline') && !state.queued) banner(''); }
  else { banner('You are offline: you can read the conversation; sending works again once you are back online.', '', null, 'offline'); }
}
window.addEventListener('online', () => { onlineState(); poll(); refreshStatus(); });
window.addEventListener('offline', onlineState);
if (!navigator.onLine) onlineState();

/** Badges: unread notifications in the menu; on the app icon, those plus the approvals waiting. */
function setBadge() {
  const u = state.notifUnread || 0, n = u + (state.pendingApprovals || 0);
  { const b = $('#notif-count'); b.textContent = u > 99 ? '99+' : u; b.hidden = !u; }
  taliaTodo();
  if (!('setAppBadge' in navigator)) return;
  (n > 0 ? navigator.setAppBadge(n) : navigator.clearAppBadge()).catch(() => {});
}

// ---- notifications: everything sent to the phone and the other channels, kept in the app ----
async function loadNotifications() {
  const d = await api('api/notifications');
  state.notifUnread = d.unread; setBadge();
  navigator.serviceWorker?.getRegistration().then(r => r?.getNotifications()).then(ns => (ns || []).forEach(n => n.close())).catch(() => {}); // seen here: off the lock screen
  const list = $('#notif-list'); list.innerHTML = '';
  $('#notif-empty').hidden = d.notifications.length > 0;
  $('#notif-all-read').disabled = !d.unread; $('#notif-clear').hidden = !d.notifications.length;
  for (const n of d.notifications) {
    const sp = n.space ? state.spaces.find(x => x.id === n.space) : null;
    const li = document.createElement('li'); li.className = 'notif' + (n.read_at ? '' : ' unread');
    li.innerHTML = `<a href="${esc(n.url)}"><div class="notif-head">${sp ? `<span class="notif-space no-i18n"><i style="background:${esc(sp.color || 'var(--muted-foreground)')}"></i>${esc(sp.name)}</span>` : ''}<b class="no-i18n">${esc(n.title)}</b><time datetime="${new Date(n.created * 1000).toISOString()}">${fmtTime(n.created)}</time></div><div class="notif-body md no-i18n">${md(n.body)}</div></a>`;
    li.querySelector('a').addEventListener('click', () => { if (!n.read_at) post('api/notifications/read', { id: n.id }).then(r => { state.notifUnread = r.unread; setBadge(); }).catch(() => {}); });
    list.append(li);
  }
}
$('#notif-all-read').onclick = async () => { try { const r = await post('api/notifications/read'); state.notifUnread = r.unread; await loadNotifications(); } catch (e) { toast(e.message); } };
$('#notif-clear').onclick = async () => {
  const b = $('#notif-clear');
  if (!b.dataset.sure) { b.dataset.sure = '1'; b.textContent = 'Clear all?'; setTimeout(() => { delete b.dataset.sure; b.textContent = 'Clear'; }, 4000); return; }
  delete b.dataset.sure; b.textContent = 'Clear';
  try { await post('api/notifications/clear'); state.notifUnread = 0; await loadNotifications(); } catch (e) { toast(e.message); }
};

/** Shared from another app, or launched from a shortcut. */
async function handleLaunch() {
  const params = new URLSearchParams(location.search);
  const token = params.get('share');
  // back from a sign-in page: the address says only which one; its message is read once from the server, so a link made
  // elsewhere (?google=any words) cannot show its own text in the app (audit, lot 6)
  const back = ['google', 'microsoft', 'mcp', 'spotify'].find(k => params.has(k));
  if (back) {
    history.replaceState(null, '', './#settings');
    post('api/oauth/back', {}).then(r => { if (r?.for === back) oauthBack(back, String(r.msg || ''), r.purpose || ''); }).catch(() => {});
  }
  if (params.has('connector')) { // "▶ Install" in the FAQ connector list (opens here in a new tab)
    history.replaceState(null, '', location.pathname + location.hash);
    installFromLink(params.get('connector'), params.get('name'), (params.get('headers') || '').split(',').filter(Boolean)).catch(e => toast(e.message));
  }
  // the address without its query, in this assistant's folder (/fred-work/), never the site's root: the next reload
  // or sign-in would open the bare domain
  if (params.has('share') || params.has('action') || params.has('source') || params.has('go')) history.replaceState(null, '', location.pathname + location.hash);
  // 1.100.0: come here from another assistant's sign-in page ("Come in through it"): signed in here, send a ticket back
  const go = params.get('go');
  if (go && (state.assistants || []).some(a => a.id === go)) { openAssistant(go); return; }
  if (token) {
    // a share is only looked at first: nothing is stored nor written in the message box before the user says yes
    // (a link to /?share=… can come from somewhere else than this browser's share sheet)
    try {
      const p = await post('api/share/claim', { token, peek: true });
      const names = p.files.map(f => f.name);
      const what = names.length ? t(names.length === 1 ? '1 shared file: add it?' : '{n} shared files: add them?', { n: names.length }) : t('Shared text: add it to your message?');
      location.hash = '#chat';
      banner(`${what}${names.length ? ' ' + names.join(', ') : p.text ? ' ' + Array.from(p.text).slice(0, 80).join('') : ''}`, t('Add'), async () => {
        banner('');
        try {
          const d = await post('api/share/claim', { token });
          if (d.text) { $('#input').value = d.text; autosize(); }
          for (const f of d.files) { state.pending.push({ id: f.id, info: f }); }
          renderPending();
          toast(d.skipped ? `${d.skipped} file(s) were too large to share this way (max ${d.max_mb} MB): attach them with the paperclip.` : 'Shared content ready: add a message if you like, then send.');
          $('#input').focus();
        } catch (e) { toast(e.message); }
      });
    } catch (e) { toast(e.message); }
  }
  if (params.get('action') === 'capture') { location.hash = '#chat'; openCapture(); }
  if (params.get('action') === 'record') {
    location.hash = '#chat';
    banner('Ready to record a meeting.', 'Start recording', () => { banner(''); startRecording(); });
  }
}

/** Quick capture: a task on the board or a note in the library in one step, without the assistant ("t: …" / "n: …" in the chat does the same). */
let captureKind = 'task';
function openCapture(kind) {
  const d = $('#capture-dialog');
  setCaptureKind(kind || captureKind);
  if (!d.open) d.showModal();
  $('#cap-text').focus();
}
function setCaptureKind(kind) {
  captureKind = kind;
  document.querySelectorAll('#capture-dialog .seg button').forEach(b => b.classList.toggle('on', b.dataset.kind === kind));
  const sp = spaceOf(state.space);
  $('#cap-text').placeholder = t(kind === 'task' ? 'Call the bank about the loan !2' : 'Idea for the newsletter: …');
  $('#cap-hint').textContent = kind === 'task'
    ? t('First line: the title; the next lines: the description. !1 to !5 sets the priority. Goes to the board of {space}.', { space: sp.name })
    : t('Saved as a note in {folder}. The first line gives its name.', { folder: sp.folder || '/Inbox' });
}
document.querySelectorAll('#capture-dialog .seg button').forEach(b => b.onclick = () => { setCaptureKind(b.dataset.kind); $('#cap-text').focus(); });
$('#capture-btn').onclick = () => openCapture();
$('#cap-close').onclick = () => $('#capture-dialog').close();
$('#cap-text').addEventListener('keydown', e => { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); $('#capture-form').requestSubmit(); } });
$('#capture-form').onsubmit = async e => {
  e.preventDefault();
  const text = $('#cap-text').value.trim();
  if (!text) return;
  $('#cap-save').disabled = true;
  try {
    const r = await post('api/capture', { kind: captureKind, text, space: state.space });
    $('#cap-text').value = '';
    $('#capture-dialog').close();
    toast(r.reply.replace(/\[([^\]]+)\]\([^)]*\)/g, '$1'));
    if (location.hash.startsWith('#board') && typeof loadBoard === 'function') loadBoard();
  } catch (err) { toast(err.message); }
  finally { $('#cap-save').disabled = false; }
};

/** /preview/ID/name: one document full screen ("Open in a new tab"); the address keeps the file name. */
const previewId = (location.pathname.slice(BASE.length).match(/^\/preview\/(\d+)/) || [])[1];
async function startPreview() {
  $('#login').hidden = true; $('#shell').hidden = true; $('#preview-page').hidden = false;
  try {
    const { file: f } = await api(`api/files/${previewId}/text`);
    document.title = f.name;
    $('#pp-name').textContent = f.name; $('#pp-path').textContent = f.folder;
    $('#pp-download').href = fileUrl(f) + '?download=1'; $('#pp-download').setAttribute('download', f.name);
    $('#pp-library').href = './#library' + (f.folder === '/' ? '' : f.folder.split('/').map(encodeURIComponent).join('/'));
    if (RENDERED.includes(f.kind)) { $('#pp-frame').hidden = false; await fillPreview($('#pp-frame'), f.id); }
    else location.replace(fileUrl(f)); // photos, PDFs, audio: the browser shows them itself
  } catch (e) { $('#pp-name').textContent = e.message; }
}
if (previewId) start = startPreview; // after sign-in, come back to the document

registerServiceWorker();
// no session cookie at all (said by the server in the page): the sign-in at once, without a refused request (audit U14)
if (document.documentElement.dataset.session === '0' && navigator.onLine) showLogin();
else api('api/status').then(async () => { await start(); if (!previewId) handleLaunch(); }).catch(() => showLogin());
