// Safe Markdown for the answers (md), the cards of a « ```card » block.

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
    .replace(/\[([^\]]+)\]\(\/commons\/(\d+)\)/g, (_, t, id) => keep(`<a href="#commons/doc/${id}" class="cite">${CITE_SVG}${fmt(t)}</a>`)) // a document of the firm's common library
    .replace(/\[([^\]]+)\]\((#library(?:\/[^\s)"\u0000]*)?)\)/g, (_, t, h) => keep(`<a href="${h}" class="cite folder">${FOLDER_SVG}${fmt(t)}</a>`)) // a library folder ("where is…?")
    .replace(/\[([^\]]+)\]\((#projects\/m\/[\w%.~-]+)\)/g, (_, t, h) => keep(`<a href="${h}">${fmt(t)}</a>`)) // a mission (the news of the Projects conversation)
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
