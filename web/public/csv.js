/* Talixio — the CSV table (1.90.0): a .csv or .tsv file shown and edited as a grid, in the spirit of Smooth CSV.
 * Loaded by app.js the first time a CSV file opens. No dependency, no request, nothing global but window.TalixioCsv.
 * - TalixioCsv.parse(text, sep), .detect(text), .stringify(rows, style): RFC 4180 (quotes, separators and line breaks
 *   inside quotes), the separator found among , ; tab |;
 * - TalixioCsv.filter(rows, header, query): the rows that a query keeps (the box above the table);
 * - TalixioCsv.grid(box, text, { readonly, tsv, onChange }): the table. value is the file to save: the text it was opened
 *   with as long as nothing changed (a file is never rewritten just by opening it), else the rows written back with the
 *   file's own separator, line ends, BOM, final line break and quoting (everywhere, or only where needed).
 * The table: a row of column letters (a menu each: sort, insert, delete), the header row (when the first line is one),
 * row numbers, numbers to the right. Only the rows on screen are in the page, so a 2 MB file stays smooth. Keyboard as in
 * a spreadsheet: arrows (Shift extends, Ctrl to the edge), Tab, Enter or F2 or typing edits, Enter keeps and goes down,
 * Escape cancels, Delete empties, Ctrl+Z / Ctrl+Y, Ctrl+C / Ctrl+X / Ctrl+V as tab-separated text (Excel, Sheets).
 * Styles in app.css (.csv-*); strings through t() (i18n/fr.js). */
(function () {
  'use strict';
  if (window.TalixioCsv) return;
  const T = (s, v) => (window.t ? window.t(s, v) : s.replace(/\{(\w+)\}/g, (_, k) => v?.[k] ?? ''));
  const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
  const RN = 56; // the row numbers' column (px), as .csv-rncol in app.css
  const SEPS = [[',', 'Comma'], [';', 'Semicolon'], ['\t', 'Tab'], ['|', 'Pipe']];

  /** Rows of fields; quoted: how many fields were quoted, of fields: how many in all (for the file's quoting style). */
  function parse(text, sep) {
    const rows = []; let row = [], f = '', q = false, start = true, quoted = 0, fields = 0;
    const n = text.length;
    for (let i = 0; i < n; i++) {
      const c = text[i];
      if (q) {
        if (c === '"') { if (text[i + 1] === '"') { f += '"'; i++; } else q = false; }
        else f += c;
        continue;
      }
      if (c === '"' && start) { q = true; start = false; quoted++; continue; }
      if (c === sep) { row.push(f); fields++; f = ''; start = true; continue; }
      if (c === '\n' || c === '\r') {
        if (c === '\r' && text[i + 1] === '\n') i++;
        row.push(f); fields++; rows.push(row); row = []; f = ''; start = true; continue;
      }
      f += c; start = false;
    }
    if (!start || f !== '' || row.length) { row.push(f); fields++; rows.push(row); }
    return { rows, quoted, fields };
  }

  /** The separator: the one that splits the first lines into the same number of fields, more than one. */
  function detect(text) {
    let sample = text.slice(0, 50000);
    if (sample.length < text.length) sample = sample.slice(0, Math.max(sample.lastIndexOf('\n'), 1));
    let best = ',', score = 0;
    for (const [sep] of SEPS) {
      const counts = parse(sample, sep).rows.slice(0, 100).filter(r => r.length > 1 || r[0] !== '').map(r => r.length);
      if (!counts.length || counts[0] < 2) continue;
      const s = counts.filter(c => c === counts[0]).length / counts.length * 1000 + Math.min(counts[0], 999);
      if (s > score) { score = s; best = sep; }
    }
    return best;
  }

  function stringify(rows, { sep = ',', eol = '\n', quoteAll = false, bom = false, final = true } = {}) {
    const need = new RegExp('["\\r\\n' + (sep === '\t' ? '\\t' : sep.replace(/[|\\]/g, '\\$&')) + ']|^\\s|\\s$');
    const field = v => (quoteAll || need.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v);
    const width = rows.reduce((m, r) => Math.max(m, r.length), 0);
    let lines = rows.map(r => { const out = []; for (let c = 0; c < width; c++) out.push(field(r[c] ?? '')); return out.join(sep); });
    if (!quoteAll && width === 1) lines = lines.map((l, i) => (l === '' && rows[i][0] === '' && i < rows.length - 1 ? '""' : l)); // an empty one-field line stays a line
    return (bom ? '﻿' : '') + lines.join(eol) + (final && lines.length ? eol : '');
  }

  const NUM = /^[-+]?(\d{1,3}([   .,']\d{3})+|\d+)([.,]\d+)?([eE][-+]?\d+)?\s?[%€$£]?$/;
  const isNum = v => NUM.test(v.trim());
  function toNum(v) {
    let s = v.trim().replace(/[%€$£\s  ']/g, '');
    const lastDot = s.lastIndexOf('.'), lastComma = s.lastIndexOf(',');
    if (lastComma > lastDot) s = s.replace(/\./g, '').replace(',', '.'); // 1.234,5 or 12,5
    else s = s.replace(/,/g, ''); // 1,234.5
    return parseFloat(s);
  }
  const fold = s => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
  const letters = c => { let s = ''; c++; while (c > 0) { const m = (c - 1) % 26; s = String.fromCharCode(65 + m) + s; c = Math.floor((c - 1) / 26); } return s; };

  // ---- the filter: `city:paris amount>100 -lyon "two words"` ----
  const DATE = /^(?:(\d{4})-(\d{1,2})-(\d{1,2})|(\d{1,2})\/(\d{1,2})\/(\d{4}))$/;
  /** What a value is when it is compared: { n } a number, { d } a day, null anything else. */
  function measure(v) {
    v = v.trim();
    const m = DATE.exec(v);
    if (m) {
      const [y, mo, d] = m[1] ? [+m[1], +m[2], +m[3]] : [+m[6], +m[5], +m[4]], at = new Date(Date.UTC(y, mo - 1, d));
      return at.getUTCMonth() === mo - 1 && at.getUTCDate() === d ? { d: +at } : null;
    }
    return isNum(v) ? { n: toNum(v) } : null;
  }
  /** The query cut in words; a quote runs to the next one, or to the end: [{ text, quoted: positions in text that were quoted }]. */
  function cut(query) {
    const out = []; let w = null, q = false;
    for (const c of query) {
      if (c === '"') { q = !q; w ??= { text: '', quoted: [] }; continue; }
      if (!q && /\s/.test(c)) { if (w) out.push(w); w = null; continue; }
      w ??= { text: '', quoted: [] };
      w.quoted.push(q); w.text += c;
    }
    if (w) out.push(w);
    return out;
  }
  const HOLDS = { '>': (a, b) => a > b, '>=': (a, b) => a >= b, '<': (a, b) => a < b, '<=': (a, b) => a <= b, '=': (a, b) => a === b };
  /** One word of the query as a test of a row, null when it asks nothing yet. */
  function test({ text, quoted }, column) {
    let from = 0; const no = text[0] === '-' && !quoted[0]; if (no) from = 1;
    const bare = (re, at) => { for (let i = at; i < text.length; i++) if (!quoted[i] && re.test(text[i])) return i; return -1; };
    const values = at => { const out = []; let i = at; for (;;) { const e = bare(/\|/, i); out.push(text.slice(i, e < 0 ? undefined : e)); if (e < 0) return out; i = e + 1; } };
    const flip = f => (no ? r => !f(r) : f);
    const at = bare(/[:=<>!]/, from);
    const op = at < 0 ? null : /^(!=|>=|<=|[:=<>])/.exec(text.slice(at))?.[0], c = op && at > from ? column(text.slice(from, at)) : -1;
    if (c < 0) {
      const words = values(from).filter(Boolean).map(fold);
      return words.length ? flip(r => r.some(v => { const f = fold(v); return words.some(w => f.includes(w)); })) : null;
    }
    const all = values(at + op.length);
    if (op === ':') {
      if (all.length === 1 && !all[0]) return flip(r => !(r[c] ?? '').trim());
      const words = all.filter(Boolean).map(fold);
      return words.length ? flip(r => { const f = fold(r[c] ?? ''); return words.some(w => f.includes(w)); }) : null;
    }
    const wanted = all.filter(v => v.trim()).map(v => ({ text: fold(v.trim()), is: measure(v) }));
    if (!wanted.length) return null;
    const holds = HOLDS[op === '!=' ? '=' : op], whole = op === '=' || op === '!=';
    const one = r => {
      const cell = r[c] ?? '', is = measure(cell);
      return wanted.some(w => (is && w.is && ('n' in is) === ('n' in w.is) ? holds(is.n ?? is.d, w.is.n ?? w.is.d) : whole && fold(cell.trim()) === w.text));
    };
    return flip(op === '!=' ? r => !one(r) : one);
  }
  /** The indexes in rows of the rows that a query keeps, the header never among them. */
  function filter(rows, header, query) {
    const width = rows.reduce((m, r) => Math.max(m, r.length), 0), names = header ? (rows[0] || []).map(v => fold(v.trim())) : [];
    const column = name => {
      const c = names.indexOf(fold(name.trim())); if (c >= 0) return c;
      if (!/^[a-z]{1,3}$/i.test(name)) return -1;
      const l = [...name.toUpperCase()].reduce((n, x) => n * 26 + x.charCodeAt(0) - 64, 0) - 1;
      return l < width ? l : -1;
    };
    const tests = cut(query || '').map(w => test(w, column)).filter(Boolean), out = [];
    for (let i = header ? 1 : 0; i < rows.length; i++) if (tests.every(f => f(rows[i]))) out.push(i);
    return out;
  }

  function grid(box, text, { readonly = false, tsv = false, onChange = () => {} } = {}) {
    let original = text;
    let style, rows, header, cols, view, widths, numCols, dirty = false, srcMode = false;
    let act = { r: 0, c: 0 }, anchor = { r: 0, c: 0 }; // positions in the view (r -1: the header row)
    let undo = [], redo = [], editing = null, drawn = [-1, -1], rowH = 0, filterText = '', menuCol = -1;

    function read(txt, sep) {
      const bom = txt.charCodeAt(0) === 0xFEFF; if (bom) txt = txt.slice(1);
      sep = sep || (tsv && txt.includes('\t') ? '\t' : detect(txt));
      const p = parse(txt, sep);
      const m = txt.match(/\r\n|\n|\r/);
      style = { sep, eol: m ? m[0] : '\n', quoteAll: p.fields > 0 && p.quoted === p.fields, bom, final: /[\r\n]$/.test(txt) || txt === '' };
      rows = p.rows.length ? p.rows : [['']];
      // a header when the first line has no number, no empty field, and something follows
      header = rows.length > 1 && rows[0].every(v => v.trim() !== '' && !isNum(v));
      shape();
    }
    function shape() {
      cols = Math.max(1, rows.reduce((m, r) => Math.max(m, r.length), 0));
      for (const r of rows) while (r.length < cols) r.push('');
      const sample = rows.slice(0, 400);
      widths = Array.from({ length: cols }, (_, c) => widths?.[c] ?? Math.min(320, Math.max(64, 16 + 8 * sample.reduce((m, r) => Math.max(m, Math.min(40, (r[c] || '').length)), 0))));
      numCols = Array.from({ length: cols }, (_, c) => {
        let n = 0, all = 0;
        for (let i = header ? 1 : 0; i < Math.min(rows.length, 400); i++) { const v = rows[i][c]; if (v && v.trim()) { all++; if (isNum(v)) n++; } }
        return all > 0 && n / all >= 0.8;
      });
      refilter();
    }
    function refilter() {
      view = filter(rows, header, filterText);
      clamp();
    }
    const top = () => (header ? -1 : 0);
    const rowOf = vr => (vr === -1 ? 0 : view[vr]);
    function clamp() {
      for (const p of [act, anchor]) { p.r = Math.max(top(), Math.min(Math.max(view.length - 1, top()), p.r)); p.c = Math.max(0, Math.min(cols - 1, p.c)); }
    }
    const range = () => ({ r1: Math.min(act.r, anchor.r), r2: Math.max(act.r, anchor.r), c1: Math.min(act.c, anchor.c), c2: Math.max(act.c, anchor.c) });

    // ---- the page ----
    box.classList.add('csv');
    box.innerHTML = `<div class="csv-bar">
        <input class="csv-filter small" type="search" placeholder="${esc(T('Filter rows…'))}" title="${esc(T('Words that every row must have. In a column: city:paris, amount>100, date>=2027-01-31, city=paris|lyon. Left out: -lyon. Several words together: "rue haute".'))}" aria-label="${esc(T('Filter rows'))}">
        <label class="csv-opt"><input type="checkbox" class="csv-header"> ${esc(T('Header row'))}</label>
        <select class="csv-sep" aria-label="${esc(T('Separator'))}">${SEPS.map(([s, l]) => `<option value="${s === '\t' ? '&#9;' : esc(s)}">${esc(T(l))}</option>`).join('')}</select>
        <span class="csv-edit-tools">
          <button class="btn small btn-quiet csv-addrow" type="button" title="${esc(T('Add a row under the selected one'))}">${esc(T('+ Row'))}</button>
          <button class="btn small btn-quiet csv-addcol" type="button" title="${esc(T('Add a column after the selected one'))}">${esc(T('+ Column'))}</button>
          <button class="btn small btn-quiet csv-delrow" type="button" title="${esc(T('Delete the selected rows'))}">${esc(T('Delete row'))}</button>
          <button class="btn small btn-quiet csv-undo" type="button" title="${esc(T('Undo (Ctrl+Z)'))}" disabled>${esc(T('Undo'))}</button>
          <button class="btn small btn-quiet csv-redo" type="button" title="${esc(T('Redo (Ctrl+Y)'))}" disabled>${esc(T('Redo'))}</button>
        </span>
      </div>
      <div class="csv-scroll" tabindex="0" role="grid" aria-label="${esc(T('Table'))}" aria-multiselectable="true">
        <table class="csv-grid no-i18n"><colgroup></colgroup><thead></thead><tbody></tbody></table>
        <textarea class="csv-input" hidden spellcheck="false" aria-label="${esc(T('Cell'))}"></textarea>
      </div>
      <textarea class="csv-text editor" hidden spellcheck="false" aria-label="${esc(T('Content'))}"></textarea>
      <div class="csv-menu" role="menu" hidden>
        <button type="button" role="menuitem" data-a="asc">${esc(T('Sort A → Z'))}</button>
        <button type="button" role="menuitem" data-a="desc">${esc(T('Sort Z → A'))}</button>
        <button type="button" role="menuitem" data-a="left" class="csv-w">${esc(T('Insert a column to the left'))}</button>
        <button type="button" role="menuitem" data-a="right" class="csv-w">${esc(T('Insert a column to the right'))}</button>
        <button type="button" role="menuitem" data-a="delete" class="csv-w">${esc(T('Delete the column'))}</button>
      </div>
      <div class="csv-foot muted small"></div>`;
    const $ = s => box.querySelector(s);
    const scroll = $('.csv-scroll'), table = $('.csv-grid'), input = $('.csv-input'), src = $('.csv-text'), menu = $('.csv-menu');
    const thead = table.tHead, tbody = table.tBodies[0], colgroup = table.querySelector('colgroup');
    $('.csv-edit-tools').hidden = readonly;
    box.querySelectorAll('.csv-menu .csv-w').forEach(b => { b.hidden = readonly; });

    function cellHtml(r, c, vr, tag) {
      const v = rows[r][c] ?? '';
      const cls = [numCols[c] && vr !== -1 ? 'num' : '', inRange(vr, c) ? 'sel' : '', vr === act.r && c === act.c ? 'on' : ''].filter(Boolean).join(' ');
      return `<${tag} data-c="${c}" role="gridcell"${cls ? ` class="${cls}"` : ''}${v.length > 40 || v.includes('\n') ? ` title="${esc(v)}"` : ''}>${esc(v.replace(/\r?\n|\r/g, ' ↵ '))}</${tag}>`;
    }
    function inRange(vr, c) { const g = range(); return (g.r1 !== g.r2 || g.c1 !== g.c2) && vr >= g.r1 && vr <= g.r2 && c >= g.c1 && c <= g.c2; }
    function drawHead() {
      colgroup.innerHTML = '<col class="csv-rncol">' + widths.map(w => `<col style="width:${w}px">`).join('');
      table.style.width = widths.reduce((a, b) => a + b, 0) + RN + 'px'; // fixed layout: the columns keep their widths
      let h = '<tr class="csv-letters"><th class="csv-corner" title="' + esc(T('Select all')) + '"></th>';
      for (let c = 0; c < cols; c++) h += `<th data-c="${c}" scope="col"><span>${letters(c)}</span><button class="csv-colmenu" type="button" aria-label="${esc(T('Column {a}', { a: letters(c) }))}" aria-haspopup="menu">▾</button><span class="csv-resize" aria-hidden="true"></span></th>`;
      h += '</tr>';
      if (header) { h += '<tr class="csv-head" data-r="0"><th class="csv-rn">1</th>'; for (let c = 0; c < cols; c++) h += cellHtml(0, c, -1, 'th'); h += '</tr>'; }
      thead.innerHTML = h;
    }
    function draw(force) {
      if (srcMode) return;
      const h = rowH || 28, vis = Math.ceil((scroll.clientHeight || 600) / h);
      const from = Math.max(0, Math.floor(scroll.scrollTop / h) - 20), to = Math.min(view.length, from + vis + 40);
      if (!force && from === drawn[0] && to === drawn[1]) return;
      drawn = [from, to];
      let b = `<tr class="csv-pad" aria-hidden="true"><td colspan="${cols + 1}" style="height:${from * h}px"></td></tr>`;
      for (let vr = from; vr < to; vr++) {
        const r = view[vr];
        b += `<tr data-r="${r}" data-v="${vr}"><th class="csv-rn" scope="row">${r + 1}</th>`;
        for (let c = 0; c < cols; c++) b += cellHtml(r, c, vr, 'td');
        b += '</tr>';
      }
      b += `<tr class="csv-pad" aria-hidden="true"><td colspan="${cols + 1}" style="height:${(view.length - to) * h}px"></td></tr>`;
      tbody.innerHTML = b;
      if (!rowH) { const tr = tbody.querySelector('tr[data-r]'); if (tr) { rowH = tr.getBoundingClientRect().height || 28; if (Math.abs(rowH - h) > 0.5) draw(true); } }
    }
    function foot() {
      const n = rows.length - (header ? 1 : 0);
      const sepName = T(SEPS.find(([s]) => s === style.sep)?.[1] || 'Comma');
      $('.csv-foot').textContent = (view.length === n ? T('{a} rows', { a: n.toLocaleString() }) : T('{a} of {b} rows', { a: view.length.toLocaleString(), b: n.toLocaleString() }))
        + ' · ' + T('{a} columns', { a: cols }) + ' · ' + T('Separator: {a}', { a: sepName })
        + (act.r >= top() && view.length ? ' · ' + letters(act.c) + (rowOf(act.r) + 1) : '');
      $('.csv-undo').disabled = !undo.length; $('.csv-redo').disabled = !redo.length;
    }
    function all(force = true) { drawHead(); draw(force); foot(); }
    function changed() { dirty = true; onChange(); }

    // ---- changes, undoable ----
    function snapshot() { return { rows: rows.map(r => r.slice()), header, widths: widths.slice() }; }
    function restore(s) { rows = s.rows.map(r => r.slice()); header = s.header; widths = s.widths.slice(); shape(); }
    /** A change of cells: [row index, column, new value]; rows and columns added when it reaches past the table. */
    function setCells(list) {
      const grow = list.some(([r, c]) => r >= rows.length || c >= cols);
      const before = grow ? snapshot() : null, old = [];
      for (const [r, c, v] of list) {
        while (r >= rows.length) rows.push(Array(cols).fill(''));
        if (c >= rows[r].length) for (const row of rows) while (row.length <= c) row.push('');
        old.push([r, c, rows[r][c]]); rows[r][c] = v;
      }
      if (!grow && old.every(([, , v], i) => v === list[i][2])) return;
      undo.push(grow ? { all: true, before, after: snapshot() } : { cells: old.reverse(), after: list.map(x => x.slice()) }); redo = [];
      if (undo.length > 200) undo.shift();
      if (grow) shape(); else refilter();
      changed(); all();
    }
    /** A change of the whole table (sort, rows or columns added or removed). */
    function whole(fn) {
      const before = snapshot();
      fn();
      shape();
      undo.push({ all: true, before, after: snapshot() }); redo = [];
      if (undo.length > 200) undo.shift();
      changed(); all();
    }
    function step(from, to, back) {
      const op = from.pop(); if (!op) return;
      if (op.all) restore(back ? op.before : op.after);
      else { for (const [r, c, v] of back ? op.cells : op.after) if (rows[r]) rows[r][c] = v; refilter(); }
      to.push(op); changed(); all();
    }
    const doUndo = () => step(undo, redo, true), doRedo = () => step(redo, undo, false);

    // ---- selection and moving ----
    function go(r, c, extend) {
      act = { r, c }; clamp();
      if (!extend) anchor = { ...act };
      reveal(); draw(true); drawHead(); foot();
    }
    function reveal() {
      if (act.r < 0) return;
      const h = rowH || 28, headH = thead.getBoundingClientRect().height;
      const y = act.r * h, top0 = scroll.scrollTop, room = scroll.clientHeight - headH;
      if (y < top0) scroll.scrollTop = y;
      else if (y + h > top0 + room) scroll.scrollTop = y + h - room;
      const x = widths.slice(0, act.c).reduce((a, b) => a + b, 0), w = widths[act.c] || 0;
      const rn = thead.querySelector('.csv-corner')?.offsetWidth || 0; // the row numbers stay on the left
      if (x < scroll.scrollLeft) scroll.scrollLeft = x;
      else if (rn + x + w > scroll.scrollLeft + scroll.clientWidth) scroll.scrollLeft = rn + x + w - scroll.clientWidth;
    }
    const cellEl = (vr, c) => (vr === -1 ? thead.querySelector(`tr.csv-head [data-c="${c}"]`) : tbody.querySelector(`tr[data-v="${vr}"] [data-c="${c}"]`));

    // ---- editing a cell ----
    function edit(start) {
      if (readonly || act.r < top() || !view.length && act.r !== -1) return;
      const el = cellEl(act.r, act.c); if (!el) return;
      const r = rowOf(act.r), c = act.c;
      editing = { r, c };
      const sr = scroll.getBoundingClientRect(), er = el.getBoundingClientRect();
      Object.assign(input.style, { left: er.left - sr.left + scroll.scrollLeft + 'px', top: er.top - sr.top + scroll.scrollTop + 'px', width: Math.max(er.width, 160) + 'px', minHeight: er.height + 'px' });
      input.value = start ?? rows[r][c]; input.hidden = false; input.focus();
      const end = input.value.length; input.setSelectionRange(end, end);
      autoh();
    }
    function autoh() { input.style.height = 'auto'; input.style.height = Math.min(240, input.scrollHeight) + 'px'; }
    function commit(move) {
      if (!editing) return;
      const { r, c } = editing; editing = null; input.hidden = true;
      if (input.value !== rows[r][c]) setCells([[r, c, input.value]]);
      scroll.focus({ preventScroll: true });
      if (move) go(act.r + move[0], act.c + move[1]); else draw(true);
    }
    function cancel() { editing = null; input.hidden = true; scroll.focus({ preventScroll: true }); }
    input.addEventListener('input', autoh);
    src.addEventListener('input', () => onChange());
    input.addEventListener('keydown', e => {
      if (e.key === 'Enter' && !e.altKey && !e.shiftKey) { e.preventDefault(); commit([1, 0]); }
      else if (e.key === 'Tab') { e.preventDefault(); commit([0, e.shiftKey ? -1 : 1]); }
      else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); cancel(); }
      else if (e.key === 'Enter' && (e.altKey || e.shiftKey)) { e.preventDefault(); const p = input.selectionStart; input.setRangeText('\n', p, input.selectionEnd, 'end'); autoh(); }
    });
    input.addEventListener('blur', () => { if (editing) commit(null); });

    // ---- mouse ----
    let dragging = false;
    scroll.addEventListener('mousedown', e => {
      if (e.target.closest('.csv-input, .csv-colmenu, .csv-resize')) return;
      const td = e.target.closest('td[data-c], th[data-c]'), tr = e.target.closest('tr');
      if (editing) commit(null);
      if (e.target.closest('.csv-corner')) { anchor = { r: top(), c: 0 }; act = { r: view.length - 1, c: cols - 1 }; draw(true); drawHead(); foot(); e.preventDefault(); scroll.focus(); return; }
      if (tr?.classList.contains('csv-letters') && td) { const c = +td.dataset.c; anchor = { r: top(), c: e.shiftKey ? anchor.c : c }; act = { r: view.length - 1, c }; draw(true); drawHead(); foot(); e.preventDefault(); scroll.focus(); return; }
      const vr = tr?.classList.contains('csv-head') ? -1 : tr?.dataset.v !== undefined ? +tr.dataset.v : null;
      if (vr === null) return;
      if (e.target.closest('.csv-rn')) { anchor = { r: e.shiftKey ? anchor.r : vr, c: 0 }; act = { r: vr, c: cols - 1 }; draw(true); drawHead(); foot(); e.preventDefault(); scroll.focus(); return; }
      if (!td) return;
      e.preventDefault(); scroll.focus({ preventScroll: true });
      go(vr, +td.dataset.c, e.shiftKey); dragging = true;
    });
    scroll.addEventListener('mouseover', e => {
      if (!dragging || !(e.buttons & 1)) { dragging = false; return; }
      const td = e.target.closest('td[data-c]'), tr = e.target.closest('tr[data-v]');
      if (td && tr) { act = { r: +tr.dataset.v, c: +td.dataset.c }; draw(true); drawHead(); foot(); }
    });
    document.addEventListener('mouseup', () => { dragging = false; });
    scroll.addEventListener('dblclick', e => { if (e.target.closest('td[data-c], tr.csv-head th[data-c]')) edit(); });
    scroll.addEventListener('scroll', () => { if (!editing) requestAnimationFrame(() => draw(false)); });

    // column width: drag the right edge of a letter
    scroll.addEventListener('pointerdown', e => {
      const h = e.target.closest('.csv-resize'); if (!h) return;
      e.preventDefault(); e.stopPropagation();
      const c = +h.closest('th').dataset.c, x0 = e.clientX, w0 = widths[c];
      const move = ev => { widths[c] = Math.max(40, Math.min(800, w0 + ev.clientX - x0)); colgroup.children[c + 1].style.width = widths[c] + 'px'; table.style.width = widths.reduce((a, b) => a + b, 0) + RN + 'px'; };
      const up = () => { document.removeEventListener('pointermove', move); document.removeEventListener('pointerup', up); };
      document.addEventListener('pointermove', move); document.addEventListener('pointerup', up);
    });

    // ---- keyboard ----
    scroll.addEventListener('keydown', e => {
      if (e.target !== scroll) return;
      const mod = e.ctrlKey || e.metaKey, k = e.key, page = Math.max(1, Math.floor(scroll.clientHeight / (rowH || 28)) - 2);
      const last = view.length - 1;
      const moves = {
        ArrowUp: [mod ? top() : act.r - 1, act.c], ArrowDown: [mod ? last : act.r + 1, act.c],
        ArrowLeft: [act.r, mod ? 0 : act.c - 1], ArrowRight: [act.r, mod ? cols - 1 : act.c + 1],
        PageUp: [act.r - page, act.c], PageDown: [act.r + page, act.c],
        Home: [mod ? top() : act.r, 0], End: [mod ? last : act.r, cols - 1],
      };
      if (moves[k]) { e.preventDefault(); go(moves[k][0], moves[k][1], e.shiftKey); return; }
      if (k === 'Tab') { if ((e.shiftKey && act.c === 0) || (!e.shiftKey && act.c === cols - 1)) return; e.preventDefault(); go(act.r, act.c + (e.shiftKey ? -1 : 1)); return; }
      if (mod && (k === 'z' || k === 'Z')) { e.preventDefault(); if (readonly) return; e.shiftKey ? doRedo() : doUndo(); return; }
      if (mod && (k === 'y' || k === 'Y')) { e.preventDefault(); if (!readonly) doRedo(); return; }
      if (mod && k === 'a') { e.preventDefault(); anchor = { r: top(), c: 0 }; act = { r: last, c: cols - 1 }; draw(true); drawHead(); foot(); return; }
      if (mod && k === 'f') { e.preventDefault(); $('.csv-filter').focus(); return; }
      if (readonly) return;
      if (k === 'Enter' || k === 'F2') { e.preventDefault(); edit(); return; }
      if (k === 'Delete' || k === 'Backspace') { e.preventDefault(); clearRange(); return; }
      if (k.length === 1 && !mod && !e.altKey) { e.preventDefault(); edit(k); }
    });
    function eachRange(fn) { const g = range(); for (let vr = g.r1; vr <= g.r2; vr++) { if (vr !== -1 && vr >= view.length) continue; for (let c = g.c1; c <= g.c2; c++) fn(rowOf(vr), c, vr); } }
    function clearRange() { const list = []; eachRange((r, c) => list.push([r, c, ''])); setCells(list); }
    function rangeText() {
      const g = range(), lines = [];
      for (let vr = g.r1; vr <= g.r2; vr++) { if (vr !== -1 && vr >= view.length) continue; const r = rowOf(vr); lines.push(rows[r].slice(g.c1, g.c2 + 1).map(v => (/[\t\n\r"]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v)).join('\t')); }
      return lines.join('\n');
    }
    scroll.addEventListener('copy', e => { if (e.target !== scroll) return; e.preventDefault(); e.clipboardData.setData('text/plain', rangeText()); });
    scroll.addEventListener('cut', e => { if (e.target !== scroll || readonly) return; e.preventDefault(); e.clipboardData.setData('text/plain', rangeText()); clearRange(); });
    scroll.addEventListener('paste', e => {
      if (e.target !== scroll || readonly) return;
      e.preventDefault();
      const txt = e.clipboardData.getData('text/plain'); if (!txt) return;
      const block = parse(txt.replace(/\r?\n$/, ''), txt.includes('\t') ? '\t' : '\u0000').rows;
      const g = range(), list = [];
      // one value into a selection fills it; a block starts at the top left cell, rows added under the last one
      if (block.length === 1 && block[0].length === 1 && (g.r1 !== g.r2 || g.c1 !== g.c2)) { eachRange((r, c) => list.push([r, c, block[0][0]])); setCells(list); return; }
      const startV = g.r1;
      block.forEach((line, i) => {
        const vr = startV + i;
        const r = vr === -1 ? 0 : vr < view.length ? view[vr] : rows.length + (vr - view.length);
        line.forEach((v, j) => list.push([r, g.c1 + j, v]));
      });
      setCells(list);
      anchor = { r: startV, c: g.c1 }; act = { r: Math.min(view.length - 1, startV + block.length - 1), c: Math.min(cols - 1, g.c1 + block[0].length - 1) };
      all();
    });

    // ---- the bar ----
    const filterBox = $('.csv-filter');
    let ft = 0;
    filterBox.addEventListener('input', () => { clearTimeout(ft); ft = setTimeout(() => { filterText = filterBox.value; refilter(); scroll.scrollTop = 0; all(); }, 120); });
    filterBox.addEventListener('keydown', e => { if (e.key === 'Escape' && filterBox.value) { e.stopPropagation(); filterBox.value = ''; filterText = ''; refilter(); all(); } if (e.key === 'Enter') { e.preventDefault(); scroll.focus(); } });
    const hdr = $('.csv-header');
    hdr.addEventListener('change', () => { header = hdr.checked; act.r = Math.max(act.r, 0); refilter(); all(); }); // how the file is read: the file itself does not change
    const sepSel = $('.csv-sep');
    sepSel.addEventListener('change', () => { // read the file again with this separator (what it holds does not change)
      const now = dirty ? stringify(rows, style) : original;
      const keep = dirty; widths = null; read(now, sepSel.value); undo = []; redo = []; dirty = keep;
      hdr.checked = header; all();
    });
    $('.csv-addrow').onclick = () => {
      const g = range(), at = g.r2 < 0 ? (header ? 1 : 0) : rowOf(g.r2) + 1;
      whole(() => rows.splice(at, 0, Array(cols).fill('')));
      const vr = view.indexOf(at); go(vr < 0 ? act.r : vr, act.c); scroll.focus();
    };
    $('.csv-addcol').onclick = () => addCol(range().c2 + 1);
    $('.csv-delrow').onclick = () => {
      const g = range(), del = new Set(); for (let vr = Math.max(g.r1, header ? -1 : 0); vr <= g.r2; vr++) if (vr === -1 || vr < view.length) del.add(rowOf(vr));
      if (!del.size) return;
      whole(() => { rows = rows.filter((_, i) => !del.has(i)); if (!rows.length) rows = [Array(cols).fill('')]; });
      anchor = { ...act }; go(g.r1, act.c); scroll.focus();
    };
    function addCol(at) { whole(() => { for (const r of rows) r.splice(at, 0, ''); widths.splice(at, 0, 96); }); go(act.r, at); scroll.focus(); }
    function delCol(c) { if (cols <= 1) return; whole(() => { for (const r of rows) r.splice(c, 1); widths.splice(c, 1); }); go(act.r, Math.min(c, cols - 1)); scroll.focus(); }
    function sort(c, dir) {
      const first = header ? 1 : 0, body = rows.slice(first);
      const nums = numCols[c];
      body.sort((a, b) => {
        const x = a[c] ?? '', y = b[c] ?? '';
        if (!x.trim() || !y.trim()) return !x.trim() && !y.trim() ? 0 : !x.trim() ? 1 : -1; // empty cells last, either way
        const d = nums && isNum(x) && isNum(y) ? toNum(x) - toNum(y) : x.localeCompare(y, undefined, { numeric: true, sensitivity: 'base' });
        return dir * d;
      });
      whole(() => { rows = rows.slice(0, first).concat(body); });
    }
    $('.csv-undo').onclick = () => { doUndo(); scroll.focus(); };
    $('.csv-redo').onclick = () => { doRedo(); scroll.focus(); };

    // column menu
    thead.addEventListener('click', e => {
      const b = e.target.closest('.csv-colmenu'); if (!b) return;
      e.stopPropagation();
      menuCol = +b.closest('th').dataset.c;
      const br = b.getBoundingClientRect(), xr = box.getBoundingClientRect();
      menu.hidden = false;
      menu.style.left = Math.max(0, Math.min(br.right - xr.left - menu.offsetWidth, xr.width - menu.offsetWidth)) + 'px';
      menu.style.top = br.bottom - xr.top + 2 + 'px';
      menu.querySelector('button:not([hidden])').focus();
    });
    menu.addEventListener('click', e => {
      const a = e.target.closest('[data-a]')?.dataset.a; if (!a) return;
      menu.hidden = true; const c = menuCol;
      if (a === 'asc' || a === 'desc') sort(c, a === 'asc' ? 1 : -1);
      else if (a === 'left') addCol(c); else if (a === 'right') addCol(c + 1); else if (a === 'delete') delCol(c);
      scroll.focus({ preventScroll: true });
    });
    menu.addEventListener('keydown', e => {
      const items = [...menu.querySelectorAll('button:not([hidden])')], i = items.indexOf(document.activeElement);
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); menu.hidden = true; scroll.focus(); }
      else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); e.stopPropagation(); items[(i + (e.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length].focus(); }
    }, true);
    const outside = e => { if (!menu.hidden && !menu.contains(e.target) && !e.target.closest?.('.csv-colmenu')) menu.hidden = true; };
    document.addEventListener('mousedown', outside);

    // ---- start ----
    read(text);
    hdr.checked = header;
    sepSel.value = style.sep;
    hdr.disabled = false;
    all();
    const ro = new ResizeObserver(() => draw(false)); ro.observe(scroll);

    return {
      get value() {
        if (srcMode) return src.value;
        return dirty ? stringify(rows, style) : original;
      },
      get source() { return srcMode; },
      saved() { if (srcMode) return; original = this.value; dirty = false; }, // the file now holds it: the reference for the next save
      toggleSource() {
        if (editing) commit(null);
        if (srcMode) {
          const t = src.value, before = dirty ? stringify(rows, style) : original;
          if (t !== before) { widths = null; read(t, style.sep); dirty = true; undo = []; redo = []; onChange(); }
          srcMode = false; src.hidden = true; scroll.hidden = false; $('.csv-bar').hidden = false;
          hdr.checked = header; all(); scroll.focus();
        } else {
          src.value = dirty ? stringify(rows, style) : original;
          srcMode = true; src.hidden = false; scroll.hidden = true; $('.csv-bar').hidden = true; src.focus();
        }
        return srcMode;
      },
      /** 1.98.0: the whole text replaced (the assistant's changes accepted), kept as given: it is what is saved until a cell changes. */
      replace(t) {
        if (editing) commit(null);
        if (srcMode) src.value = t;
        else { original = t; widths = null; read(t, style.sep); dirty = false; undo = []; redo = []; all(); }
        onChange();
      },
      focus() { srcMode ? src.focus() : scroll.focus(); },
      destroy() { ro.disconnect(); document.removeEventListener('mousedown', outside); },
    };
  }

  window.TalixioCsv = { parse, detect, stringify, grid, filter, isNum, toNum };
})();
