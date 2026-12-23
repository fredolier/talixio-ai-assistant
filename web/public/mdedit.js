/* Talixio — the Markdown editor (1.227.0): a document edited as a page, saved as a plain Markdown file.
 * Loaded by app.js the first time a Markdown file is edited. No request, nothing global but window.TalixioMd.
 * - TalixioMd.create(M, box, text, { bar, reading, locked, onChange, onScroll, openFile, pictures, assistant, onReview, label, hint, field }): M is vendor/milkdown-<version>.js
 *   (Milkdown and ProseMirror, the engine); this file holds what is ours: the marks and blocks Milkdown does not have, and the
 *   tools around the page. bar: where the tools go (above the page when not given). reading: the page is shown, not written
 *   (read(on) changes it); its check boxes still work, unless locked (a file one may not change).
 *   pictures: { add(file), pick() }, both giving { src, alt } or null: a picture kept in the library, then named in the text.
 *   assistant(instruction, passage): what the assistant makes of it (Markdown), null when it could not; its changes are shown in the
 *   text (review), each accepted or refused; onReview({ accepted, total, lost }) when none is left. Needs docdiff.js (TalixioDiff).
 *   field: a small editor inside a form (a task, a memory file): what floats may leave its frame, and no <form> is nested.
 * What the file holds: common Markdown and GitHub's tables, check boxes and footnotes, plus
 *   underline <u>text</u>, highlight ==text==, call-outs « > [!NOTE] » (GitHub's five kinds).
 * Only the blocks that were changed are written again (preserveSourceCtx): the rest of the file keeps its characters.
 * Tools: one bar; find and replace; a bubble on a selection; « / » on an empty line; a table's own bar; a link's address under it.
 * Styles in app.css (.mde-*); strings through t() (i18n/fr.js). */
(function () {
  'use strict';
  if (window.TalixioMd) return;
  const T = (s, v) => (window.t ? window.t(s, v) : s.replace(/\{(\w+)\}/g, (_, k) => v?.[k] ?? ''));
  const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
  const ic = n => `<svg class="i" aria-hidden="true"><use href="#i-${n}"/></svg>`;
  const plain = s => s.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
  const phone = () => matchMedia('(max-width:767px)').matches;
  const KINDS = { NOTE: ['Note', 'info'], TIP: ['Tip', 'star'], IMPORTANT: ['Important', 'circle-exclamation-point'], WARNING: ['Warning', 'triangle-exclamation-point'], CAUTION: ['Caution', 'shield'] };

  // ---- the file's text to the page: a remark plugin over Milkdown's tree (the same rules as src/Library/Markdown.php) ----
  /** What stands between an opening and a closing mark becomes one node of $type; a mark alone stays as it is. */
  function pair(kids, open, close, type) {
    const out = [];
    for (let i = 0; i < kids.length; i++) {
      const j = open(kids[i]) ? kids.findIndex((k, n) => n > i + 1 && close(k)) : -1;
      if (j < 0) { out.push(kids[i]); continue; }
      out.push({ type, children: pair(kids.slice(i + 1, j), open, close, type) }); i = j;
    }
    return out;
  }
  const tag = re => n => n.type === 'html' && re.test(n.value);
  function highlights(kids) { // == opens before a character that is not a space, and closes after one
    const cut = kids.flatMap(c => {
      if (c.type !== 'text' || !c.value.includes('==')) return [c];
      const parts = c.value.split(/(?<!=)(==)(?!=)/);
      return parts.map((v, i) => i % 2 ? { type: 'eq', open: !/^\s/.test(parts[i + 1]), close: !/\s$/.test(parts[i - 1]) } : { type: 'text', value: v }).filter(n => n.type === 'eq' || n.value);
    });
    const out = [];
    for (const n of pair(cut, n => n.type === 'eq' && n.open, n => n.type === 'eq' && n.close, 'highlight')) (function add(c, to) {
      if (c.children) { const kids = c.children; c.children = []; kids.forEach(k => add(k, c.children)); }
      const x = c.type === 'eq' ? { type: 'text', value: '==' } : c, last = to[to.length - 1];
      if (x.type === 'text' && last?.type === 'text') to[to.length - 1] = { type: 'text', value: last.value + x.value }; else to.push(x);
    })(n, out);
    return out;
  }
  function ours() {
    return function walk(n) {
      if (!n.children) return;
      if (n.type === 'blockquote') {
        const p = n.children[0], first = p?.type === 'paragraph' && p.children[0];
        const m = first?.type === 'text' && first.value.match(/^\[!(NOTE|TIP|IMPORTANT|WARNING|CAUTION)\][ \t]*(\n|$)/i);
        if (m) {
          n.type = 'callout'; n.kind = m[1].toUpperCase();
          first.value = first.value.slice(m[0].length);
          if (!first.value) p.children.shift();
          if (p.children[0]?.type === 'break') p.children.shift();
          if (!p.children.length && n.children.length > 1) n.children.shift();
        }
      }
      if (n.children.some(tag(/^<u>$/i))) n.children = pair(n.children, tag(/^<u>$/i), tag(/^<\/u>$/i), 'underline');
      if (n.children.some(c => c.type === 'text' && c.value.includes('=='))) n.children = highlights(n.children);
      n.children.forEach(walk);
    };
  }
  // ---- the page to the file's text ----
  const WRITE = {
    underline: (n, _, s, i) => '<u>' + s.containerPhrasing(n, { ...i, before: '>', after: '<' }) + '</u>',
    highlight: (n, _, s, i) => '==' + s.containerPhrasing(n, { ...i, before: '=', after: '=' }) + '==',
    callout: (n, _, s, i) => {
      const done = s.enter('blockquote'), at = s.createTracker(i); at.move('> '); at.shift(2);
      const text = s.indentLines(s.containerFlow(n, at.current()), (l, _n, blank) => '>' + (blank ? '' : ' ') + l);
      done(); return `> [!${n.kind}]\n${text}`;
    },
  };

  /** A picture. One kept elsewhere is asked for only when the person says so: its server would know the document was read
   *  (audit S16, as the View tab does). shown: the addresses allowed while the file is open. /files/ID is a picture of the library. */
  function image(node, shown) {
    const dom = document.createElement('span'); dom.className = 'md-img';
    let now = null;
    const draw = n => {
      const src = String(n.attrs.src || ''), alt = n.attrs.alt || '';
      if (now === src + '\n' + alt) return;
      now = src + '\n' + alt;
      const at = src.replace(/^\/files\/(\d+)$/, 'api/files/$1');
      let u = null; try { u = new URL(at, document.baseURI); } catch {}
      if (u && (u.origin === location.origin || /^(data|blob):$/.test(u.protocol) || shown.has(src))) {
        const i = document.createElement('img'); i.alt = alt; i.referrerPolicy = 'no-referrer'; i.src = at;
        i.addEventListener('error', () => { const s = document.createElement('span'); s.className = 'md-img-none no-i18n'; s.innerHTML = ic('image'); s.append(T('Picture not found') + (alt ? ' · ' + alt : '')); i.replaceWith(s); });
        dom.replaceChildren(i); return;
      }
      const b = document.createElement('button'); b.type = 'button'; b.className = 'btn small md-img-ask'; b.disabled = u?.protocol !== 'https:';
      b.innerHTML = ic('image') + '<span class="no-i18n"></span>'; b.title = alt;
      b.lastChild.textContent = b.disabled ? (alt || src) : T('Show the picture from {host}', { host: u.host });
      b.addEventListener('click', () => { shown.add(src); now = null; draw(node); });
      dom.replaceChildren(b);
    };
    draw(node);
    return { dom, update(n) { if (n.type !== node.type) return false; node = n; draw(n); return true; }, ignoreMutation: () => true, stopEvent: e => !!e.target.closest?.('.md-img-ask') };
  }
  /** A list item, with its check box when it has one. */
  function listItem(node, view, getPos, locked) {
    const dom = document.createElement('li'), tick = document.createElement('button'), body = document.createElement('div');
    tick.type = 'button'; tick.contentEditable = 'false'; tick.className = 'mde-tick'; tick.setAttribute('role', 'checkbox'); tick.setAttribute('aria-label', T('Done'));
    tick.innerHTML = ic('check'); tick.disabled = locked; dom.append(tick, body);
    const draw = n => { const c = n.attrs.checked; dom.className = c == null ? '' : 'mde-task' + (c ? ' done' : ''); tick.hidden = c == null; tick.setAttribute('aria-checked', String(!!c)); };
    draw(node);
    tick.addEventListener('mousedown', e => e.preventDefault());
    tick.addEventListener('click', () => { const p = getPos(), n = view.state.doc.nodeAt(p); view.dispatch(view.state.tr.setNodeMarkup(p, null, { ...n.attrs, checked: !n.attrs.checked })); });
    return { dom, contentDOM: body, update(n) { if (n.type !== node.type) return false; node = n; draw(n); return true; },
      ignoreMutation: m => m.type !== 'selection' && !body.contains(m.target), stopEvent: e => tick.contains(e.target) };
  }
  /** A call-out: its kind (a menu) above its text. */
  function callout(node, view, getPos, menu) {
    const dom = document.createElement('div'), head = document.createElement('button'), body = document.createElement('div');
    head.type = 'button'; head.className = 'mde-kind'; head.contentEditable = 'false'; head.setAttribute('aria-haspopup', 'menu'); head.title = T('Change the kind of call-out');
    dom.append(head, body);
    const draw = n => { const k = KINDS[n.attrs.kind] || KINDS.NOTE; dom.className = 'mde-callout'; dom.dataset.callout = n.attrs.kind; head.innerHTML = ic(k[1]) + `<span>${esc(T(k[0]))}</span>`; };
    draw(node);
    head.addEventListener('mousedown', e => e.preventDefault());
    head.addEventListener('click', e => {
      e.stopPropagation();
      menu(head, Object.entries(KINDS).map(([kind, [label, icon]]) => ({ icon, label, on: () => node.attrs.kind === kind, run: () => view.dispatch(view.state.tr.setNodeMarkup(getPos(), null, { kind })) })));
    });
    return { dom, contentDOM: body, update(n) { if (n.type !== node.type) return false; node = n; draw(n); return true; },
      ignoreMutation: m => m.type !== 'selection' && !body.contains(m.target), stopEvent: e => head.contains(e.target) };
  }
  /** The address of a link as it goes in the file: https:// added to a bare domain, null for what a link must not run. */
  function address(v) {
    v = v.trim();
    if (/^(https?:\/\/|mailto:|tel:|#|\/(?!\/)|\.\.?\/)/i.test(v)) return v;
    return /^[a-z][a-z0-9+.-]*:(?!\d)/i.test(v) || !/^[^\s/]+\.[^\s]+$/.test(v) ? null : 'https://' + v;
  }

  // ---- two versions of a page compared: what changes, and where ----
  const SAYS = ['level', 'kind', 'src', 'alt', 'title', 'href', 'alignment', 'language', 'value', 'order'];
  const seen = new WeakMap();
  /** What a node says, in one string: its kind, its text, its marks; not what the engine adds for itself (ids, spacing). */
  function sig(n) {
    let s = seen.get(n); if (s != null) return s;
    const a = SAYS.filter(k => n.attrs[k]).map(k => k + '=' + n.attrs[k]);
    if (n.type.name === 'list_item') a.push('checked=' + n.attrs.checked); if (/^footnote/.test(n.type.name)) a.push('label=' + n.attrs.label);
    s = `${n.type.name}(${a})${n.marks.map(m => m.type.name + (m.attrs.href || '')).sort()}`;
    if (n.isText) s += ':' + n.text; else { const kids = []; n.forEach(c => kids.push(sig(c))); s += `{${kids.join('|')}}`; }
    seen.set(n, s); return s;
  }
  /** A paragraph cut into words, each with its place in it. */
  function words(node) {
    const out = [];
    node.forEach((c, at) => {
      if (!c.isText) { out.push({ s: sig(c), from: at, to: at + c.nodeSize }); return; }
      const how = sig(c.type.schema.text('x', c.marks));
      for (const m of c.text.matchAll(/[\p{L}\p{N}_]+|\s+|[^\p{L}\p{N}_\s]/gu)) out.push({ s: how + m[0], text: m[0], from: at + m.index, to: at + m.index + m[0].length });
    });
    return out;
  }
  /** The changes from one page to another: [{ pieces: [{ from, to, nodes }], inline, list }], places in the first. */
  function changes(was, now) {
    const D = window.TalixioDiff, out = [];
    const block = (from, to, nodes, parent) => out.push({ pieces: [{ from, to, nodes }], list: /_list$/.test(parent.type.name) ? parent : null });
    const inline = (a, b, at) => {
      const A = words(a), B = words(b), L = []; let by = 0;
      for (const h of D.hunks(A.map(x => x.s), B.map(x => x.s))) {
        const last = L[L.length - 1], gap = last && A.slice(last.a1, h.at);
        const one = { a0: h.at, a1: h.at + h.del.length, b0: h.at + by, b1: h.at + by + h.add.length }; by += h.add.length - h.del.length;
        if (last && gap.every(x => /^\s+$/.test(x.text || ''))) { last.a1 = one.a1; last.b1 = one.b1; } else L.push(one); // words beside each other change together
      }
      const n = A.reduce((k, x) => k + (x.text?.trim().length || 0), 0), gone = L.reduce((k, x) => k + A.slice(x.a0, x.a1).reduce((j, y) => j + (y.text?.trim().length || 0), 0), 0);
      if (L.length > 3 && gone > n * 0.6) L.splice(0, L.length, { a0: 0, a1: A.length, b0: 0, b1: B.length }); // rewritten: the old sentence, then the new one
      const place = (T, i, end) => (i < T.length ? T[i].from : end), nodes = x => { const k = []; b.content.cut(place(B, x.b0, b.content.size), x.b1 ? B[x.b1 - 1].to : 0).forEach(c => k.push(c)); return k; };
      out.push({ inline: true, pieces: L.map(x => { const from = at + place(A, x.a0, a.content.size); return { from, to: x.a1 > x.a0 ? at + A[x.a1 - 1].to : from, nodes: x.b1 > x.b0 ? nodes(x) : [] }; }) });
    };
    const walk = (a, b, at) => {
      const A = [], B = []; a.forEach((n, o) => A.push({ n, p: at + o })); b.forEach(n => B.push(n));
      const H = D.hunks(A.map(x => sig(x.n)), B.map(sig)); let by = 0;
      if (/^table/.test(a.type.name) && H.some(h => h.del.length !== h.add.length)) return false; // a row or a column more: the table is shown whole
      for (const h of H) {
        const olds = A.slice(h.at, h.at + h.del.length), news = B.slice(h.at + by, h.at + by + h.add.length); by += news.length - olds.length;
        if (olds.length && olds.length === news.length) { olds.forEach((o, i) => pair(o, news[i], a)); continue; }
        const last = olds[olds.length - 1], from = olds.length ? olds[0].p : h.at < A.length ? A[h.at].p : at + a.content.size;
        block(from, last ? last.p + last.n.nodeSize : from, news, a);
      }
      return true;
    };
    const pair = (o, n, parent) => {
      const same = o.n.type === n.type && sig(o.n.type.create(o.n.attrs)) === sig(n.type.create(n.attrs));
      if (same && n.isTextblock && !n.type.spec.code) return inline(o.n, n, o.p + 1);
      if (same && !n.isTextblock && !n.isLeaf) { const k = out.length; if (walk(o.n, n, o.p + 1)) return undefined; out.length = k; }
      return block(o.p, o.p + o.n.nodeSize, [n], parent);
    };
    walk(was, now, 0);
    return out;
  }

  async function create(M, box, text, { bar = null, reading = false, locked = false, onChange = () => {}, onScroll = () => {}, openFile = null, pictures = null, assistant = null, onReview = () => {}, label = '', hint: words0 = '', field = false } = {}) {
    box.classList.add('mde');
    box.innerHTML = '<div class="mde-find" role="search" hidden></div><div class="mde-review" role="region" hidden></div><div class="mde-page"></div>'
      + '<div class="mde-float mde-bubble" role="toolbar" hidden></div><div class="mde-float mde-tbar" role="toolbar" hidden></div><div class="mde-float mde-link" hidden></div><div class="mde-float mde-link mde-pic" hidden></div>'
      + '<div class="mde-float menu mde-slash" role="listbox" hidden></div><div class="mde-float menu mde-menu" hidden></div>';
    const $ = s => box.querySelector(s);
    const tools = document.createElement('div'); tools.className = 'mde-tools'; tools.setAttribute('role', 'toolbar');
    if (bar) bar.replaceChildren(tools); else box.prepend(tools);
    const find = $('.mde-find'), page = $('.mde-page'), bubble = $('.mde-bubble'), tbar = $('.mde-tbar'), linkbar = $('.mde-link'), picbar = $('.mde-pic'), panel = $('.mde-review'), slash = $('.mde-slash'), pop = $('.mde-menu');
    tools.setAttribute('aria-label', T('Formatting')); bubble.setAttribute('aria-label', T('Selection')); tbar.setAttribute('aria-label', T('Table')); slash.setAttribute('aria-label', T('Insert'));
    const cm = M.commonmark, gf = M.gfm, shown = new Set();
    let view = null, ed = null, ready = false;

    // ---- the engine ----
    const mark = (id, name) => M.$markSchema(id, () => ({ parseDOM: [{ tag: name }], toDOM: () => [name, 0],
      parseMarkdown: { match: n => n.type === id, runner: (s, n, type) => s.openMark(type).next(n.children).closeMark(type) },
      toMarkdown: { match: m => m.type.name === id, runner: (s, m) => { s.withMark(m, id); } } }));
    const highlight = mark('highlight', 'mark');
    const calloutNode = M.$nodeSchema('callout', () => ({ group: 'block', content: 'block+', defining: true, attrs: { kind: { default: 'NOTE' } },
      parseDOM: [{ tag: 'div[data-callout]', getAttrs: d => ({ kind: KINDS[d.dataset.callout] ? d.dataset.callout : 'NOTE' }) }], toDOM: n => ['div', { 'data-callout': n.attrs.kind }, 0],
      parseMarkdown: { match: n => n.type === 'callout', runner: (s, n, type) => s.openNode(type, { kind: n.kind }).next(n.children).closeNode() },
      toMarkdown: { match: n => n.type.name === 'callout', runner: (s, n) => s.openNode('callout', undefined, { kind: n.attrs.kind }).next(n.content).closeNode() } }));
    const hint = M.$prose(() => new M.Plugin({ props: { decorations(st) {
      const d = st.doc; if (reading || d.childCount !== 1 || d.firstChild.type.name !== 'paragraph' || d.firstChild.content.size) return null;
      return M.DecorationSet.create(d, [M.Decoration.node(0, d.firstChild.nodeSize, { class: 'mde-empty', 'data-hint': words0 || T('Type / for headings, lists, tables…') })]);
    } } }));
    const watch = M.$prose(() => new M.Plugin({ view: () => ({ update: (v, before) => { if (!ready) return; if (!before.doc.eq(v.state.doc)) { onChange(); count(); } refresh(); floats(); reviewed(); } }) }));
    // where a picture being sent will go: the place follows what is typed meanwhile
    const holes = new M.Plugin({ state: { init: () => M.DecorationSet.empty, apply(tr, set) {
      set = set.map(tr.mapping, tr.doc); const m = tr.getMeta(holes);
      if (m?.add != null) set = set.add(tr.doc, [M.Decoration.widget(m.add, () => { const x = document.createElement('span'); x.className = 'md-img-none'; x.textContent = T('Adding the picture…'); return x; }, { id: m.id })]);
      return m?.done ? set.remove(set.find(null, null, d => d.id === m.done)) : set;
    } }, props: { decorations: st => holes.getState(st) } });
    // the assistant's changes: { list, on (the one looked at), asked (the words it is working on) }; their places follow what is typed
    const review = new M.Plugin({ state: { init: () => ({ list: [] }), apply(tr, st) {
      const m = tr.getMeta(review); if (m) st = { ...st, ...m };
      if (!tr.docChanged || m?.list) return st;
      const at = (p, side) => tr.mapping.map(p, side), move = x => (x.from === x.to ? { ...x, from: at(x.from, -1), to: at(x.from, -1) } : { ...x, from: at(x.from, 1), to: at(x.to, -1) });
      const list = st.list.map(c => ({ ...c, pieces: c.pieces.map(p => ({ was: p, now: move(p) })).filter(p => p.was.from === p.was.to || p.now.from < p.now.to).map(p => p.now) })).filter(c => c.pieces.length);
      const asked = st.asked && move(st.asked);
      return { ...st, list, asked: asked && asked.from < asked.to ? asked : null };
    } }, props: { decorations: st => shownChanges(st) } });
    // an empty line is not written « <br /> »: Markdown has no empty lines, and the other readers would show the tag
    const base = cm.commonmark.filter(p => ![cm.remarkPreserveEmptyLinePlugin].flat(2).includes(p));
    ed = await M.Editor.make().config(ctx => {
      ctx.set(M.rootCtx, page); ctx.set(M.defaultValueCtx, text); ctx.set(M.preserveSourceCtx, true);
      ctx.update(M.remarkStringifyOptionsCtx, o => ({ ...o, bullet: '-', rule: '-', handlers: { ...o.handlers, ...WRITE } }));
      ctx.update('nodeView', v => [...v, ['image', n => image(n, shown)], ['list_item', (n, v2, at) => listItem(n, v2, at, locked)], ['callout', (n, v2, at) => callout(n, v2, at, menu)]]);
      ctx.update(M.editorViewOptionsCtx, o => ({ ...o, editable: () => !reading, handleKeyDown: keys,
        attributes: () => ({ class: 'mde-doc', spellcheck: 'true', 'aria-label': label || T('Document'), role: 'textbox', 'aria-multiline': 'true', 'aria-readonly': String(reading), tabindex: '0' }),
        handleDOMEvents: { click: onLink, auxclick: onLink, mousedown: below, paste: dropped, drop: dropped, dragover: over } }));
    }).use(M.$remark('talixio', () => ours)).use(mark('underline', 'u')).use(highlight)
      .use(M.$inputRule(ctx => M.markRule(/(?<![=\S])==([^\s=](?:[^=]*[^\s=])?)==$/, highlight.type(ctx))))
      // the call-out after the paragraph: the first block known is the one an empty page or quote is filled with
      .use(base).use(calloutNode).use(gf.gfm).use(M.history).use(M.clipboard).use(hint).use(M.$prose(() => holes)).use(M.$prose(() => review)).use(M.$prose(() => M.search())).use(watch).create();
    view = ed.ctx.get(M.editorViewCtx);

    // ---- what the caret is in, and what the tools do ----
    const S = () => view.state, types = () => S().schema;
    const run = c => { c(S(), view.dispatch, view); view.focus(); };
    const call = (name, arg) => { ed.ctx.get(M.commandsCtx).call((cm[name + 'Command'] || gf[name + 'Command']).key, arg); view.focus(); };
    const inside = name => { const { $from } = S().selection; for (let d = $from.depth; d > 0; d--) if ($from.node(d).type.name === name) return $from.node(d); return null; };
    const marked = name => { const { from, to, empty, $from } = S().selection, m = types().marks[name]; return empty ? !!m.isInSet(S().storedMarks || $from.marks()) : S().doc.rangeHasMark(from, to, m); };
    const markTool = (name, icon, label, key) => ({ icon, label, key, on: () => marked(name), run: () => run(M.toggleMark(types().marks[name])) });
    const block = (name, attrs) => run(M.setBlockType(types().nodes[name], attrs));
    const wrap = name => run(inside(name) ? M.lift : M.wrapIn(types().nodes[name]));
    const TOOL = {
      undo: { icon: 'undo-2', label: 'Undo', key: 'Ctrl+Z', run: () => run(M.undo), off: () => !M.undoDepth(S()) },
      redo: { icon: 'redo-2', label: 'Redo', key: 'Ctrl+Shift+Z', run: () => run(M.redo), off: () => !M.redoDepth(S()) },
      bold: markTool('strong', 'bold', 'Bold', 'Ctrl+B'), italic: markTool('emphasis', 'italic', 'Italic', 'Ctrl+I'),
      underline: markTool('underline', 'underline', 'Underline', 'Ctrl+U'), strike: markTool('strike_through', 'strikethrough', 'Strikethrough'),
      highlight: markTool('highlight', 'highlighter', 'Highlight', 'Ctrl+Shift+H'), code: markTool('inlineCode', 'code', 'Code in the text', 'Ctrl+E'),
      bullets: { icon: 'list', label: 'Bullet list', on: () => !!inside('bullet_list') && inside('list_item')?.attrs.checked == null, run: () => call('toggleBulletList') },
      numbers: { icon: 'list-ordered', label: 'Numbered list', on: () => !!inside('ordered_list'), run: () => call('toggleOrderedList') },
      tasks: { icon: 'list-checks', label: 'Checklist', on: () => inside('list_item')?.attrs.checked != null, run: () => call('toggleTaskList') },
      link: { icon: 'link', label: 'Link', key: 'Ctrl+K', on: () => marked('link'), run: a => linkForm(a) },
      picture: { icon: 'image', label: 'Picture', menu: true, off: () => !!inside('code_block'), run: a => menu(a, [
        { icon: 'upload', label: 'From this device', run: () => filePick.click() },
        ...(pictures?.pick ? [{ icon: 'folder-open', label: 'From the library', run: async () => { const id = hole(S().selection.from), p = await pictures.pick(); fill(id, p); } }] : [])]) },
      table: { icon: 'table', label: 'Table', off: () => !!inside('table'), run: a => (phone() ? call('insertTable', { row: 3, col: 3 }) : grid(a)) },
      quote: { icon: 'text-quote', label: 'Quote', on: () => !!inside('blockquote'), run: () => wrap('blockquote') },
      callout: { icon: 'info', label: 'Call-out', on: () => !!inside('callout'), run: () => wrap('callout') },
      pre: { icon: 'square-code', label: 'Block of code', on: () => !!inside('code_block'), run: () => block(inside('code_block') ? 'paragraph' : 'code_block') },
      rule: { icon: 'minus', label: 'Divider', run: () => call('insertHr') },
      text: { icon: 'pilcrow', label: 'Paragraph', on: () => styleName() === 'Paragraph', run: () => block('paragraph') },
      style: { menu: true, label: 'Style', run: a => menu(a, ['text', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'].map(k => TOOL[k])) },
      insert: { icon: 'plus', label: 'Insert', menu: true, run: a => menu(a, ['quote', 'callout', 'pre', 'rule'].map(k => TOOL[k])) },
    };
    for (let level = 1; level <= 6; level++) TOOL['h' + level] = { icon: 'heading-' + level, label: 'Heading ' + level, cls: 'mde-h' + level, on: () => inside('heading')?.attrs.level === level, run: () => block('heading', { level }) };
    if (assistant) TOOL.ai = { icon: 'sparkles', label: 'Ask the assistant for a change', menu: true, off: () => !!waiting, run: a => askForm(a) };
    const SLASH = ['h1', 'h2', 'h3', 'text', 'bullets', 'numbers', 'tasks', ...(pictures ? ['picture'] : []), 'table', 'quote', 'callout', 'pre', 'rule'];
    const styleName = () => inside('code_block') ? 'Code' : inside('heading') ? 'Heading ' + inside('heading').attrs.level : 'Paragraph';
    const TABLE = [
      { icon: 'between-horizontal-start', label: 'Add a row', run: () => call('addRowAfter') }, { icon: 'between-vertical-start', label: 'Add a column', run: () => call('addColAfter') },
      { icon: 'text-align-start', label: 'Align the column to the left', run: () => align('left') }, { icon: 'text-align-center', label: 'Center the column', run: () => align('center') },
      { icon: 'text-align-end', label: 'Align the column to the right', run: () => align('right') },
      { menu: true, icon: 'ellipsis', label: 'More', run: a => {
        const r = M.selectedRect(S()), rows = r.map.height, cols = r.map.width; // the first row is the head: Markdown has no table without one
        menu(a, [
          { icon: 'arrow-up', label: 'Move the row up', off: () => r.top < 2, run: () => call('moveRow', { from: r.top, to: r.top - 1 }) },
          { icon: 'arrow-down', label: 'Move the row down', off: () => !r.top || r.top >= rows - 1, run: () => call('moveRow', { from: r.top, to: r.top + 1 }) },
          { icon: 'arrow-left', label: 'Move the column left', off: () => !r.left, run: () => call('moveCol', { from: r.left, to: r.left - 1 }) },
          { icon: 'arrow-right', label: 'Move the column right', off: () => r.left >= cols - 1, run: () => call('moveCol', { from: r.left, to: r.left + 1 }) },
          { icon: 'x', label: 'Delete the row', off: () => !r.top, run: () => run(M.deleteRow) },
          { icon: 'x', label: 'Delete the column', off: () => cols < 2, run: () => run(M.deleteColumn) },
          { icon: 'trash', label: 'Delete the table', danger: true, run: () => run(M.deleteTable) }]);
      } },
    ];
    function align(to) { // the whole column, as Markdown writes it
      const r = M.selectedRect(S()), tr = S().tr;
      for (let y = 0; y < r.map.height; y++) for (let x = r.left; x < r.right; x++) { const p = r.map.map[y * r.map.width + x], n = r.table.nodeAt(p); if (n) tr.setNodeMarkup(r.tableStart + p, null, { ...n.attrs, alignment: to }); }
      view.dispatch(tr); view.focus();
    }

    // ---- the bars ----
    const say = c => T(c.label) + (c.key ? ` (${T(c.key)})` : '');
    const button = (k, c, cls = '') => `<button type="button" class="mde-btn${cls}" data-tool="${k}" title="${esc(say(c))}" aria-label="${esc(T(c.label))}"${c.menu ? ' aria-haspopup="menu" aria-expanded="false"' : ''}${c.on ? ' aria-pressed="false"' : ''}>`
      + (k === 'style' ? `<span class="mde-style"></span>${ic('chevron-down')}` : ic(c.icon) + (k === 'insert' ? `<span>${esc(T(c.label))}</span>` : '')) + '</button>';
    const line = keys => keys.map(k => (k === '|' ? '<i class="mde-sep"></i>' : button(k, TOOL[k]))).join('');
    tools.innerHTML = line(['undo', 'redo', '|', 'style', '|', 'bold', 'italic', 'underline', 'strike', 'highlight', 'code', '|', 'bullets', 'numbers', 'tasks', '|', 'link', ...(pictures ? ['picture'] : []), 'table', 'insert', ...(assistant ? ['ai'] : [])]);
    bubble.innerHTML = line(['bold', 'italic', 'underline', 'strike', 'highlight', 'code', 'link', ...(assistant ? ['ai'] : [])]);
    tbar.innerHTML = TABLE.map((c, i) => button('t' + i, c)).join('');
    const toolOf = k => (/^t\d$/.test(k) ? TABLE[+k[1]] : TOOL[k]);
    function refresh() {
      for (const el of [tools, bubble, tbar]) el.querySelectorAll('[data-tool]').forEach(b => { const c = toolOf(b.dataset.tool); if (c.on) b.setAttribute('aria-pressed', String(!!c.on())); if (c.off) b.disabled = !!c.off(); });
      tools.querySelector('.mde-style').textContent = T(styleName());
      for (const bar of [tools, bubble, tbar]) { // the Tab key's stop is never a button that is off (Undo, on a new page)
        const L = [...bar.querySelectorAll('button:not(:disabled)')];
        if (L.length && !L.some(b => b.tabIndex === 0)) { bar.querySelectorAll('button').forEach(b => { b.tabIndex = -1; }); L[0].tabIndex = 0; }
      }
    }
    // one stop of the Tab key per bar, then the arrows (the toolbar pattern)
    for (const bar of [tools, bubble, tbar]) {
      const all = () => [...bar.querySelectorAll('button')];
      all().forEach((b, i) => { b.tabIndex = i ? -1 : 0; });
      bar.addEventListener('focusin', e => all().forEach(b => { b.tabIndex = b === e.target ? 0 : -1; }));
      bar.addEventListener('keydown', e => {
        const step = { ArrowRight: 1, ArrowLeft: -1 }[e.key]; if (!step) return;
        const L = all().filter(b => !b.disabled); L[(L.indexOf(document.activeElement) + step + L.length) % L.length]?.focus(); e.preventDefault();
      });
    }
    const hold = e => { if (e.target.closest('.mde-tools button,.mde-float button')) e.preventDefault(); }; // the selection stays
    const press = e => {
      const b = e.target.closest('[data-tool]');
      if (e.target.closest('.mde-menu')) return;
      const again = b && pop.from === b && !pop.hidden; shut(); if (!b || again) return;
      const c = toolOf(b.dataset.tool); if (!c.menu) bubble.hidden = true;
      c.run(b); refresh();
    };
    for (const el of bar ? [box, tools] : [box]) { el.addEventListener('mousedown', hold); el.addEventListener('click', press); }

    // ---- what floats over the page: placed in the box, so that it scrolls and closes with it ----
    function place(el, r, above) {
      el.hidden = false;
      const o = box.getBoundingClientRect(), a = field ? (box.closest('dialog') || document.documentElement).getBoundingClientRect() : o, w = el.offsetWidth, h = el.offsetHeight, gap = 6; // o: what it is placed from; a: what it stays in
      const low = field ? Math.min(a.bottom, innerHeight) : a.bottom, high = field ? Math.max(a.top, 0) : a.top;
      let y = above ? r.top - h - gap : r.bottom + gap;
      if (y + h > low) y = r.top - h - gap;
      if (y < high) y = Math.min(r.bottom + gap, low - h);
      el.style.left = Math.max(a.left, Math.min(r.left, a.right - w)) - o.left + 'px'; el.style.top = Math.max(high, y) - o.top + 'px';
    }
    const caret = () => { const { from, to } = S().selection, a = view.coordsAtPos(from), b = view.coordsAtPos(to, from === to ? 1 : -1); return { left: Math.min(a.left, b.left), top: Math.min(a.top, b.top), bottom: Math.max(a.bottom, b.bottom) }; };
    const seen = r => { const p = page.getBoundingClientRect(); return r.bottom > p.top && r.top < p.bottom; };
    function shut() { if (pop.hidden) return; pop.hidden = true; pop.innerHTML = ''; pop.className = 'mde-float menu mde-menu'; pop.onclick = pop.onpointerover = null; pop.from?.setAttribute?.('aria-expanded', 'false'); pop.from = null; }
    function show(from, html, cls) { shut(); pop.innerHTML = html; if (cls) pop.classList.add(cls); pop.from = from; from?.setAttribute?.('aria-expanded', 'true'); place(pop, from ? from.getBoundingClientRect() : caret()); }
    /** A small form without a <form>: there may be one around the editor. Enter in its field, or its main button. */
    const answer = (el, done) => {
      el.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.isComposing && e.target.matches('input')) { e.preventDefault(); done(); } });
      el.querySelector('.btn-primary').addEventListener('click', e => { e.stopPropagation(); done(); });
    };
    const entry = (c, i, attrs = '') => `<button type="button" class="menu-item${c.danger ? ' danger' : ''}" data-i="${i}"${c.off?.() ? ' disabled' : ''} ${attrs}>${ic(c.icon)}<span class="${c.cls || ''}">${esc(T(c.label))}</span>${c.key ? `<span class="hint">${esc(T(c.key))}</span>` : ''}</button>`;
    function menu(from, L) {
      if (reading) return;
      show(from, L.map((c, i) => entry(c, i, c.on ? `role="menuitemradio" aria-checked="${!!c.on()}"` : 'role="menuitem"')).join(''));
      pop.setAttribute('role', 'menu');
      pop.onclick = e => { const b = e.target.closest('[data-i]'); if (!b) return; shut(); view.focus(); L[+b.dataset.i].run(from); refresh(); };
      if (from && from.matches(':focus-visible')) pop.querySelector('button')?.focus();
    }
    pop.addEventListener('keydown', e => {
      if (e.key === 'Escape') { const f = pop.from; shut(); f ? f.focus() : view.focus(); e.stopPropagation(); e.preventDefault(); return; }
      const step = { ArrowDown: 1, ArrowUp: -1 }[e.key], L = [...pop.querySelectorAll('.menu-item:not(:disabled)')]; if (!step || !L.length) return;
      L[(L.indexOf(document.activeElement) + step + L.length) % L.length].focus(); e.preventDefault();
    });
    function grid(from) { // the size of a new table, on a grid
      const W = 8, H = 6, at = i => [i % W + 1, (i / W | 0) + 1], size = (x, y) => T('{x} columns × {y} rows', { x, y });
      show(from, `<div class="mde-grid">${Array.from({ length: W * H }, (_, i) => `<button type="button" data-i="${i}" aria-label="${esc(size(...at(i)))}"></button>`).join('')}</div><p class="muted small no-i18n">${esc(T('Choose the size'))}</p>`, 'mde-pad');
      pop.setAttribute('role', 'dialog'); pop.setAttribute('aria-label', T('Table'));
      const paint = e => { const n = e.target.dataset?.i; if (n == null) return; const [x, y] = at(+n); pop.querySelectorAll('[data-i]').forEach((b, i) => b.classList.toggle('on', i % W < x && (i / W | 0) < y)); pop.querySelector('p').textContent = size(x, y); };
      pop.onpointerover = paint;
      pop.onclick = e => { const n = e.target.dataset?.i; if (n == null) return; const [col, row] = at(+n); shut(); view.focus(); call('insertTable', { row: Math.max(2, row), col }); };
    }

    // ---- links ----
    /** The link under the caret: its mark and where it starts and ends. */
    function linkAt() {
      const { $from } = S().selection, type = types().marks.link, m = type.isInSet($from.marks()) || type.isInSet($from.nodeAfter?.marks || []);
      if (!m) return null;
      let from = $from.start(), at = from, to = from, hit = null;
      $from.parent.forEach(n => { const on = m.isInSet(n.marks); if (on && at !== to) from = at; if (on) to = at + n.nodeSize; at += n.nodeSize; if (on && $from.pos >= from && $from.pos <= to) hit = [from, to]; });
      return hit && { m, from: hit[0], to: hit[1] };
    }
    function linkForm(from) {
      const was = linkAt(), { from: a, to: b, empty } = S().selection;
      linkbar.hidden = true;
      show(from?.isConnected && from.offsetParent ? from : null, `<div class="mde-linkform"><label>${esc(T('Address of the link'))}<input type="text" inputmode="url" autocomplete="off" spellcheck="false" placeholder="https://…"></label><button type="button" class="btn small btn-primary">${esc(T('Apply'))}</button><p class="muted small" role="alert"></p></div>`, 'mde-pad');
      pop.setAttribute('role', 'dialog'); pop.setAttribute('aria-label', T('Link'));
      const input = pop.querySelector('input'); input.value = was?.m.attrs.href || ''; input.focus(); input.select();
      answer(pop.querySelector('.mde-linkform'), () => {
        const href = address(input.value);
        if (!href) { pop.querySelector('p').textContent = T('This is not an address a link can open.'); return; }
        shut();
        const type = types().marks.link, m = type.create({ href }), tr = S().tr;
        if (was) tr.removeMark(was.from, was.to, type).addMark(was.from, was.to, m);
        else if (empty) tr.insert(a, types().text(href, [m]));
        else tr.addMark(a, b, m);
        view.dispatch(tr); view.focus();
      });
    }
    function linkOpen(href) {
      const file = href.match(/^\/files\/(\d+)/);
      if (file && openFile) openFile(+file[1]);
      else if (/^(https?:\/\/|mailto:|tel:)/i.test(href)) window.open(href, '_blank', 'noopener,noreferrer');
    }
    const canOpen = href => /^(https?:\/\/|mailto:|tel:)/i.test(href) || !!openFile && /^\/files\/\d+/.test(href);
    linkbar.innerHTML = `<span class="no-i18n"></span><button type="button" class="mde-btn" data-l="open" title="${esc(T('Open the link'))}" aria-label="${esc(T('Open the link'))}">${ic('external-link')}</button>`
      + `<button type="button" class="mde-btn" data-l="edit" title="${esc(T('Edit the link'))}" aria-label="${esc(T('Edit the link'))}">${ic('pencil')}</button>`
      + `<button type="button" class="mde-btn" data-l="off" title="${esc(T('Remove the link'))}" aria-label="${esc(T('Remove the link'))}">${ic('link-broken')}</button>`;
    linkbar.addEventListener('click', e => {
      const what = e.target.closest('[data-l]')?.dataset.l, l = what && linkAt(); if (!l) return;
      e.stopPropagation();
      if (what === 'open') linkOpen(l.m.attrs.href);
      if (what === 'edit') linkForm(null);
      if (what === 'off') { view.dispatch(S().tr.removeMark(l.from, l.to, types().marks.link)); view.focus(); }
    });
    function onLink(v, e) { // a link in the text being written never leaves the page by itself: Ctrl+click opens it, as in a word processor
      const a = e.target.closest?.('a[href]'); if (!a) return false;
      e.preventDefault();
      if (e.type === 'auxclick' ? e.button === 1 : reading || e.ctrlKey || e.metaKey) linkOpen(a.getAttribute('href'));
      return false;
    }

    // ---- pictures ----
    const filePick = document.createElement('input'); filePick.type = 'file'; filePick.accept = 'image/*'; filePick.multiple = true; filePick.hidden = true; box.append(filePick);
    filePick.addEventListener('change', () => { add([...filePick.files], S().selection.from); filePick.value = ''; });
    let sent = 0;
    function hole(at) { const id = 'p' + (++sent); view.dispatch(S().tr.setMeta(holes, { add: at, id })); return id; }
    function fill(id, p) { // the picture in its place; at the caret when that place is gone
      if (!ready) return;
      const at = holes.getState(S()).find(null, null, d => d.id === id)[0]?.from ?? S().selection.from, tr = S().tr.setMeta(holes, { done: id });
      if (p) tr.insert(at, types().nodes.image.create({ src: p.src, alt: p.alt || '' }));
      view.dispatch(tr); if (p) view.focus();
    }
    async function add(files, at) {
      const L = files.filter(f => f.type.startsWith('image/')).map(f => [hole(at), f]);
      for (const [id, f] of L) { let p = null; try { p = await pictures.add(f); } catch {} fill(id, p); }
    }
    function over(v, e) { if (pictures && !reading && e.dataTransfer?.types.includes('Files')) { e.preventDefault(); e.stopPropagation(); } return false; }
    function dropped(v, e) { // a picture pasted or dropped; copied from a page, it is kept here rather than asked for there
      const data = e.clipboardData || e.dataTransfer, files = [...(data?.files || [])].filter(f => f.type.startsWith('image/'));
      if (!pictures || reading || !files.length || e.type === 'paste' && data.getData('text/plain').trim() || inside('code_block')) return false;
      e.preventDefault(); e.stopPropagation();
      add(files, e.type === 'drop' ? view.posAtCoords({ left: e.clientX, top: e.clientY })?.pos ?? S().selection.from : S().selection.from);
      return true;
    }
    const picAt = () => (S().selection.node?.type.name === 'image' ? S().selection.node : null);
    picbar.innerHTML = '<span class="no-i18n"></span>' + [['open', 'external-link', 'Open the picture'], ['edit', 'pencil', 'Describe the picture'], ['off', 'trash', 'Remove the picture']]
      .map(([k, i, l]) => `<button type="button" class="mde-btn" data-l="${k}" title="${esc(T(l))}" aria-label="${esc(T(l))}">${ic(i)}</button>`).join('');
    picbar.addEventListener('click', e => {
      const what = e.target.closest('[data-l]')?.dataset.l, n = what && picAt(); if (!n) return;
      e.stopPropagation(); const at = S().selection.from;
      if (what === 'open') linkOpen(n.attrs.src);
      if (what === 'off') view.dispatch(S().tr.deleteSelection()), view.focus();
      if (what === 'edit') {
        const r = view.nodeDOM(at).getBoundingClientRect(); picbar.hidden = true;
        show(null, `<div class="mde-linkform"><label>${esc(T('Description, for whoever does not see the picture'))}<input type="text" autocomplete="off"></label><button type="button" class="btn small btn-primary">${esc(T('Apply'))}</button></div>`, 'mde-pad');
        place(pop, r); pop.setAttribute('role', 'dialog'); pop.setAttribute('aria-label', T('Describe the picture'));
        const input = pop.querySelector('input'); input.value = n.attrs.alt || ''; input.focus(); input.select();
        answer(pop.querySelector('.mde-linkform'), () => { const alt = input.value.trim().replace(/[[\]]/g, ''); shut(); view.dispatch(S().tr.setNodeMarkup(at, null, { ...n.attrs, alt })); view.focus(); });
      }
    });

    // ---- the end of the page: a line to write on under a table, a block of code, a call-out ----
    const needsLine = () => { const n = S().doc.lastChild; return n.type.name !== 'paragraph'; };
    function addLine() { const tr = S().tr, end = S().doc.content.size; tr.insert(end, types().nodes.paragraph.create()); tr.setSelection(M.TextSelection.create(tr.doc, end + 1)); view.dispatch(tr.scrollIntoView()); view.focus(); }
    function below(v, e) {
      if (!ready || reading || e.button || e.target !== v.dom || !needsLine() || e.clientY <= v.dom.lastElementChild.getBoundingClientRect().bottom) return false;
      e.preventDefault(); addLine(); return true;
    }

    // ---- the assistant's changes, in the text ----
    let waiting = 0, asks = 0, tally = null; // waiting: the number of the request under way; tally: what was accepted so far
    const changed = () => review.getState(S());
    const draw = nodes => { // built in a page that loads nothing: a picture from another site stays its address
      if (!types().cached.domSerializer) view.serializeForClipboard(S().doc.slice(0, S().doc.firstChild.nodeSize)); // ProseMirror makes its writer at the first copy
      const calm = document.implementation.createHTMLDocument(''), d = types().cached.domSerializer.serializeFragment(S().doc.type.create(null, nodes).content, { document: calm });
      d.querySelectorAll('img').forEach(i => { const src = i.getAttribute('src') || '', own = src.match(/^\/files\/(\d+)$/); if (own) i.setAttribute('src', 'api/files/' + own[1]); else i.replaceWith(`[${i.alt || src}]`); });
      d.querySelectorAll('[data-callout]').forEach(c => { c.className = 'mde-callout'; const b = calm.createElement('div'); b.append(...c.childNodes); c.append(b); });
      return document.importNode(d, true);
    };
    const verdict = (id, off) => { const b = document.createElement('span'); b.className = 'mde-verdict'; b.innerHTML = [['yes', 'check', 'Accept'], ['no', 'x', 'Refuse']].map(([k, i, l]) => `<button type="button" class="mde-btn" data-v="${k}" data-id="${id}" title="${esc(T(l))}" aria-label="${esc(T(l))}">${ic(i)}</button>`).join(''); return b; };
    function shownChanges(st) {
      const { list, on, asked } = review.getState(st), D = [];
      if (asked) D.push(M.Decoration.inline(asked.from, asked.to, { class: 'mde-asked' }));
      list.forEach(c => { const mine = c.id === on ? ' on' : '';
        c.pieces.forEach((p, i) => {
          const last = i === c.pieces.length - 1, el = () => {
            const d = document.createElement(c.inline ? 'span' : c.list ? 'li' : 'div'); d.className = 'mde-new' + (c.inline ? '' : ' block') + mine; d.contentEditable = 'false'; d.dataset.change = c.id;
            if (p.nodes.length) { const x = document.createElement(c.inline ? 'ins' : 'div'); x.append(c.inline ? drawWords(p.nodes) : draw(c.list ? [c.list.type.create(c.list.attrs, p.nodes)] : p.nodes)); d.append(x); }
            if (last) d.append(verdict(c.id)); return d;
          };
          if (p.to > p.from) { if (c.inline) D.push(M.Decoration.inline(p.from, p.to, { class: 'mde-old' + mine })); else st.doc.nodesBetween(p.from, p.to, (n, at) => { if (at < p.from || at + n.nodeSize > p.to) return true; D.push(M.Decoration.node(at, at + n.nodeSize, { class: 'mde-old block' + mine })); return false; }); }
          D.push(M.Decoration.widget(p.to, el, { side: 1, key: `${c.id}.${i}${mine}`, ignoreSelection: true, stopEvent: () => true }));
        });
      });
      return M.DecorationSet.create(st.doc, D);
    }
    const drawWords = nodes => { const f = draw([types().nodes.paragraph.create(null, nodes)]), x = document.createDocumentFragment(); x.append(...f.firstChild.childNodes); return x; };
    /** The page against another version of it: the number of changes now shown. */
    function compare(now) {
      const list = changes(S().doc, now).map((c, i) => ({ ...c, id: `${asks}-${i}` }));
      tally = list.length ? { accepted: 0, total: list.length } : null;
      view.dispatch(S().tr.setMeta(review, { list, on: list[0]?.id, asked: null })); if (list.length) look(0);
      return list.length;
    }
    const index = () => { const { list, on } = changed(); return Math.max(0, list.findIndex(c => c.id === on)); };
    function look(i) { // one change after the other, brought into view
      const { list } = changed(); if (!list.length) return;
      const c = list[(i + list.length) % list.length]; view.dispatch(S().tr.setMeta(review, { on: c.id }));
      const el = view.dom.querySelector(`[data-change="${c.id}"]`), r = el?.getBoundingClientRect(), p = page.getBoundingClientRect();
      if (r && (r.top < p.top || r.bottom > p.bottom)) el.scrollIntoView({ block: 'center' });
    }
    function decide(ids, yes) {
      const { list, on } = changed(), mine = list.filter(c => ids.includes(c.id)), rest = list.filter(c => !ids.includes(c.id)), next = Math.max(0, list.findIndex(c => c.id === on)); if (!mine.length) return;
      if (yes) {
        const tr = S().tr;
        for (const p of mine.flatMap(c => c.pieces).sort((a, b) => b.from - a.from)) { if (p.nodes.length) tr.replaceWith(p.from, p.to, p.nodes); else tr.deleteRange(p.from, p.to); }
        tally.accepted += mine.length; view.dispatch(tr);
      }
      const left = changed().list.filter(c => rest.some(x => x.id === c.id));
      view.dispatch(S().tr.setMeta(review, { list: left, on: left[Math.min(next, left.length - 1)]?.id }));
      if (left.length) look(index());
    }
    function reviewed() { // the bar above the page, and the end of it
      const { list } = changed(), was = panel.dataset.state;
      if (tally && !list.length) { const t = tally; tally = null; panel.hidden = true; panel.dataset.state = ''; const held = panel.contains(document.activeElement); if (held) view.focus(); onReview(t); return; }
      const state = waiting ? 'wait' : list.length ? `${index()}/${list.length}` : ''; if (state === was || !waiting && !list.length && !was) return;
      panel.dataset.state = state; panel.hidden = !state; if (!state) return;
      const b = (k, label, icon, cls = 'btn small') => `<button type="button" class="${cls}" data-r="${k}"${icon ? ` title="${esc(T(label))}" aria-label="${esc(T(label))}"` : ''}>${icon ? ic(icon) : esc(T(label))}</button>`;
      const held = panel.contains(document.activeElement) && document.activeElement.dataset.r;
      panel.setAttribute('aria-label', T('The assistant\'s changes'));
      panel.innerHTML = waiting ? `<span class="va-wait">${ic('loader-circle')}</span><span role="status">${esc(T('The assistant is writing its changes…'))}</span>${b('stop', 'Cancel')}`
        : `<span role="status">${esc(T('Change {n} of {total}', { n: index() + 1, total: list.length }))}</span>${b('prev', 'Previous change', 'chevron-up', 'mde-btn')}${b('next', 'Next change', 'chevron-down', 'mde-btn')}`
          + `${b('yes', 'Accept', '', 'btn small btn-primary')}${b('no', 'Refuse')}<i class="mde-sep"></i>${b('all', 'Accept all', '', 'btn small btn-quiet')}${b('none', 'Refuse all', '', 'btn small btn-quiet')}`;
      if (held) panel.querySelector(`[data-r=${held}]`)?.focus();
    }
    panel.addEventListener('click', e => {
      const what = e.target.closest('[data-r]')?.dataset.r; if (!what) return;
      const { list, on } = changed();
      if (what === 'stop') { waiting = 0; view.dispatch(S().tr.setMeta(review, { asked: null })); refresh(); }
      if (what === 'prev' || what === 'next') look(index() + (what === 'next' ? 1 : -1));
      if (what === 'yes' || what === 'no') decide([on], what === 'yes');
      if (what === 'all' || what === 'none') decide(list.map(c => c.id), what === 'all');
    });
    page.addEventListener('click', e => { const b = e.target.closest('[data-v]'); if (b) { e.stopPropagation(); decide([b.dataset.id], b.dataset.v === 'yes'); return; }
      const c = e.target.closest('[data-change]'); if (c) view.dispatch(S().tr.setMeta(review, { on: c.dataset.change })); });
    /** The words selected, or the blocks when the selection spans several; null for the whole page. */
    function chosen() {
      let { from, to, $from, $to, empty } = S().selection; if (empty) return null;
      if ($from.sameParent($to) && $from.parent.isTextblock && !$from.parent.type.spec.code) {
        const s = S().doc.textBetween(from, to, '\n', '￼'); from += s.length - s.trimStart().length; to -= s.length - s.trimEnd().length;
        return from < to ? { from, to, inline: true } : null;
      }
      return { from: $from.before(1), to: $to.depth ? $to.after(1) : to };
    }
    const QUICK = [['Shorter', 'Make it shorter and keep what it says.'], ['Clearer', 'Rewrite it more clearly and simply, and keep what it says.'], ['Correct the mistakes', 'Correct the spelling, the grammar and the punctuation, and change nothing else.'], ['More formal', 'Make it more formal.']];
    function askForm(from) {
      const at = chosen();
      show(from?.isConnected && from.offsetParent ? from : null, `<div class="mde-ask"><label>${esc(T(at ? 'What to change in the selection' : 'What to change in the page'))}<textarea rows="2" placeholder="${esc(T('For example: in the past tense, translate into English…'))}"></textarea></label>`
        + `<div class="mde-quick">${QUICK.map((q, i) => `<button type="button" class="btn small" data-q="${i}">${esc(T(q[0]))}</button>`).join('')}</div><button type="button" class="btn small btn-primary">${esc(T('Propose the changes'))}</button></div>`, 'mde-pad');
      pop.setAttribute('role', 'dialog'); pop.setAttribute('aria-label', T('Ask the assistant for a change'));
      const f = pop.querySelector('.mde-ask'), input = f.querySelector('textarea'), go = q => { if (!q.trim()) { input.focus(); return; } shut(); view.focus(); ask(q.trim(), at); };
      input.focus();
      input.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); go(input.value); } });
      answer(f, () => go(input.value));
      f.addEventListener('click', e => { const q = e.target.closest('[data-q]'); if (q) { e.stopPropagation(); go(QUICK[+q.dataset.q][1]); } });
    }
    /** The assistant asked; its changes shown when they come, on the text as it is then. at: what chosen() gives. */
    async function ask(instruction, at) {
      const me = waiting = ++asks;
      view.dispatch(S().tr.setMeta(review, { list: [], on: null, asked: at })); tally = null; refresh(); reviewed();
      const text = await assistant(instruction, at ? ed.action(M.getMarkdown({ from: at.from, to: at.to })).trim() : '');
      if (!ready || waiting !== me) return; // cancelled, or another page
      waiting = 0; const now = changed().asked;
      let n = 0;
      if (text != null && at && now) {
        const got = ed.ctx.get(M.parserCtx)(text), one = got.childCount === 1 && got.firstChild.isTextblock, tr = S().tr;
        if (!at.inline) tr.replaceWith(now.from, now.to, got.content);
        else if (one) tr.replaceWith(now.from, now.to, got.firstChild.content);
        else tr.replace(now.from, now.to, got.slice(1, got.content.size - 1));
        n = compare(tr.doc);
      } else if (text != null && !at) n = compare(ed.ctx.get(M.parserCtx)(text));
      if (!n) { view.dispatch(S().tr.setMeta(review, { asked: null })); if (text != null) onReview({ accepted: 0, total: 0, lost: at && !now }); }
      refresh(); reviewed();
    }

    // ---- find and replace ----
    const act = (id, icon, label) => `<button type="button" class="mde-btn" data-f="${id}" title="${esc(T(label))}" aria-label="${esc(T(label))}">${ic(icon)}</button>`;
    find.setAttribute('aria-label', T('Find and replace'));
    find.innerHTML = `<input name="q" type="search" autocomplete="off" spellcheck="false" placeholder="${esc(T('Find'))}" aria-label="${esc(T('Find'))}"><span class="mde-count muted small" role="status"></span>`
      + act('findPrev', 'chevron-up', 'Previous match') + act('findNext', 'chevron-down', 'Next match')
      + `<button type="button" class="mde-btn" data-f="case" aria-pressed="false" title="${esc(T('Match the case'))}" aria-label="${esc(T('Match the case'))}"><span class="no-i18n">Aa</span></button>`
      + `<span class="mde-replace"><input name="r" type="text" autocomplete="off" spellcheck="false" placeholder="${esc(T('Replace with'))}" aria-label="${esc(T('Replace with'))}">`
      + `<button type="button" class="btn small" data-f="replaceNext">${esc(T('Replace'))}</button><button type="button" class="btn small" data-f="replaceAll">${esc(T('Replace all'))}</button></span>` + act('close', 'x', 'Close');
    const q = find.querySelector('[name=q]'), by = find.querySelector('[name=r]'), cased = find.querySelector('[data-f=case]'), hits = () => M.getMatchHighlights(S()).find();
    let from0 = 0; // where the caret was when the bar opened: the search starts there
    function count() {
      if (find.hidden) return;
      const L = q.value ? hits() : [], at = L.findIndex(d => d.from === S().selection.from && d.to === S().selection.to);
      find.querySelector('.mde-count').textContent = !q.value ? '' : !L.length ? T('No match') : at < 0 ? T(L.length === 1 ? '1 match' : '{n} matches', { n: L.length }) : T('{i} of {n}', { i: at + 1, n: L.length });
      find.querySelectorAll('[data-f^=find],[data-f^=replace]').forEach(b => { b.disabled = !L.length; });
    }
    function query(jump) {
      const tr = M.setSearchState(S().tr, new M.SearchQuery({ search: q.value, replace: by.value, literal: true, caseSensitive: cased.getAttribute('aria-pressed') === 'true' }));
      if (jump) tr.setSelection(M.TextSelection.near(tr.doc.resolve(Math.min(from0, tr.doc.content.size))));
      view.dispatch(tr);
      if (jump && q.value) go('findNext'); else count();
    }
    function go(what) {
      M[what](S(), view.dispatch, view);
      const n = view.domAtPos(S().selection.from).node, el = n.nodeType === 1 ? n : n.parentElement, r = el.getBoundingClientRect(), p = page.getBoundingClientRect();
      if (r.top < p.top || r.bottom > p.bottom) el.scrollIntoView({ block: 'center' });
      count();
    }
    function findOpen() {
      const { from, to } = S().selection, words = S().doc.textBetween(from, to, '\n');
      if (find.hidden) from0 = from;
      find.hidden = false; find.querySelector('.mde-replace').hidden = reading;
      if (words && words.length < 80 && !words.includes('\n')) q.value = words;
      q.focus(); q.select(); query(!!q.value);
    }
    function findClose() { if (find.hidden) return; find.hidden = true; view.dispatch(M.setSearchState(S().tr, new M.SearchQuery({ search: '' }))); view.focus(); }
    find.addEventListener('input', e => { query(e.target === q); });
    find.addEventListener('keydown', e => {
      if (e.key === 'Escape') { findClose(); e.stopPropagation(); e.preventDefault(); }
      if (e.key !== 'Enter' || !e.target.matches('input') || !hits().length) return;
      e.preventDefault(); go(e.target === by ? 'replaceNext' : e.shiftKey ? 'findPrev' : 'findNext');
    });
    find.addEventListener('click', e => {
      const what = e.target.closest('[data-f]')?.dataset.f; if (!what) return;
      if (what === 'close') findClose();
      else if (what === 'case') { cased.setAttribute('aria-pressed', String(cased.getAttribute('aria-pressed') !== 'true')); query(true); }
      else if (what === 'replaceAll') { const n = hits().length; M.replaceAll(S(), view.dispatch); count(); find.querySelector('.mde-count').textContent = T(n === 1 ? '1 replaced' : '{n} replaced', { n }); }
      else go(what);
    });

    // ---- the keyboard ----
    let L = [], pick = 0, closed = null; // « / »: its choices, the one in hand, the line where Escape closed it
    function choose(i) {
      const c = TOOL[L[i]], { $from } = S().selection;
      slash.hidden = true; view.dispatch(S().tr.delete($from.start(), $from.end())); c.run(null); refresh();
    }
    slash.addEventListener('click', e => { const b = e.target.closest('[data-i]'); if (b) { e.stopPropagation(); choose(+b.dataset.i); } });
    function keys(v, e) {
      if (!ready || e.isComposing) return false;
      if (!slash.hidden) {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { pick = (pick + (e.key === 'ArrowDown' ? 1 : L.length - 1)) % L.length; floats(); return true; }
        if (e.key === 'Enter' || e.key === 'Tab') { choose(pick); return true; }
        if (e.key === 'Escape') { closed = S().selection.$from.start(); slash.hidden = true; e.stopPropagation(); return true; }
      }
      if (e.key === 'Escape' && !pop.hidden) { shut(); e.stopPropagation(); return true; }
      const mod = (e.ctrlKey || e.metaKey) && !e.altKey, k = e.key.toLowerCase();
      if (mod && !e.shiftKey && k === 'u') { TOOL.underline.run(); return true; }
      if (mod && e.shiftKey && k === 'h') { TOOL.highlight.run(); return true; }
      if (mod && !e.shiftKey && k === 'k' && (!S().selection.empty || linkAt())) { e.stopPropagation(); linkForm(null); return true; } // else: the command palette
      if (e.key === 'ArrowDown' && needsLine() && S().selection.empty && S().selection.$from.end(1) >= S().doc.content.size - 1 && v.endOfTextblock('down')) {
        const at = S().selection.$from; // on the last line of the last block
        if (at.pos + at.depth >= S().doc.content.size - 1 || inside('table') && M.selectedRect(S()).bottom === M.selectedRect(S()).map.height) { addLine(); return true; }
      }
      return false;
    }
    function floats() {
      const sel = S().selection, on = !reading && view.hasFocus(), words = !sel.empty && sel instanceof M.TextSelection && S().doc.textBetween(sel.from, sel.to).trim();
      const hide = el => { el.hidden = true; };
      if (on && words && !phone() && pop.hidden && !inside('code_block') && seen(caret())) place(bubble, caret(), true); else hide(bubble);
      const table = on && bubble.hidden && inside('table') && view.domAtPos(sel.from).node;
      const t = table && (table.nodeType === 1 ? table : table.parentElement).closest('table'), r = t && t.getBoundingClientRect();
      if (r && seen(r)) place(tbar, { left: r.left, top: Math.max(r.top, page.getBoundingClientRect().top + tbar.offsetHeight), bottom: r.bottom }, true); else hide(tbar);
      const link = on && sel.empty && pop.hidden && linkAt();
      if (link && seen(caret())) { const href = link.m.attrs.href; linkbar.firstChild.textContent = href; linkbar.querySelector('[data-l=open]').hidden = !canOpen(href); place(linkbar, caret()); } else hide(linkbar);
      const pic = on && pop.hidden && picAt(), pr = pic && view.nodeDOM(sel.from)?.getBoundingClientRect();
      if (pr && seen(pr)) { picbar.firstChild.textContent = pic.attrs.alt || T('No description'); picbar.querySelector('[data-l=open]').hidden = !canOpen(pic.attrs.src); place(picbar, { left: pr.left, top: pr.top, bottom: Math.min(pr.bottom, page.getBoundingClientRect().bottom - picbar.offsetHeight) }); } else hide(picbar);
      const p = sel.$from.parent, m = on && sel.empty && p.type.name === 'paragraph' && p.textContent.match(/^\/([\p{L}\d -]*)$/u);
      if (!m) { hide(slash); pick = 0; closed = null; return; }
      if (closed === sel.$from.start()) return;
      L = SLASH.filter(k => !TOOL[k].off?.() && plain(T(TOOL[k].label)).includes(plain(m[1].trim())));
      if (!L.length) { hide(slash); return; }
      pick = Math.min(pick, L.length - 1);
      slash.innerHTML = L.map((k, i) => entry(TOOL[k], i, `role="option" aria-selected="${i === pick}"${i === pick ? ' data-active' : ''}`)).join('');
      place(slash, caret()); slash.children[pick].scrollIntoView({ block: 'nearest' });
    }
    page.addEventListener('scroll', () => { shut(); floats(); onScroll(); }, { passive: true });
    const moved = e => { if (!box.isConnected) return; if (!box.contains(e.target) && !tools.contains(e.target)) shut(); floats(); };
    document.addEventListener('focusin', moved); document.addEventListener('pointerdown', moved);

    const sized = new ResizeObserver(() => { if (ready) floats(); }); sized.observe(box); // the window, the phone's keyboard
    let start = S().doc; ready = true; tools.hidden = reading; refresh();
    return {
      view, box,
      get markdown() { return ed.action(M.getMarkdown()); },
      /** Has the text changed since it was opened, or since settle()? */
      get changed() { return !start.eq(S().doc); },
      settle() { start = S().doc; },
      focus() { view.focus(); },
      /** Shown to be read, or to be written. */
      read(on) { reading = on; tools.hidden = on; find.querySelector('.mde-replace').hidden = on; shut(); view.setProps({}); floats(); },
      find: findOpen,
      /** The changes that lead to another version of the page, shown in it to be accepted or refused: how many. */
      review(markdown) { asks++; waiting = 0; const n = compare(ed.ctx.get(M.parserCtx)(markdown)); reviewed(); return n; },
      /** Another text put in place of this one: what is the same is not drawn again, the caret keeps its place. */
      swap(markdown) {
        if (view.composing) return false;
        const lost = tally; if (lost) { tally = null; view.dispatch(S().tr.setMeta(review, { list: [], on: null })); reviewed(); onReview({ ...lost, lost: true }); }
        const { doc, source } = ed.ctx.get('sourceParser')(markdown), was = S().doc, start0 = was.content.findDiffStart(doc.content);
        const key = S().plugins.find(p => p.key.startsWith('MILKDOWN_MARKDOWN_SOURCE'))?.key;
        let { a, b } = start0 == null ? {} : was.content.findDiffEnd(doc.content); const { anchor, head } = S().selection;
        if (start0 > Math.min(a, b)) { const over = start0 - Math.min(a, b); a += over; b += over; } // a repeated letter counts once
        const at = p => { if (start0 == null || p <= start0) return p; const n = p >= a ? p + b - a : Math.min(p, b); return Math.max(0, Math.min(n, doc.content.size)); };
        const tr = S().tr.replace(0, was.content.size, doc.slice(0, doc.content.size));
        if (key) tr.setMeta(key, { source });
        tr.setSelection(M.TextSelection.between(tr.doc.resolve(at(anchor)), tr.doc.resolve(at(head)))); view.dispatch(tr);
        return true;
      },
      /** The headings of the page, in order: { level, text, el }. */
      headings() { const out = []; S().doc.descendants((n, p) => { if (n.type.name === 'heading' && n.textContent.trim()) out.push({ level: n.attrs.level, text: n.textContent, el: view.nodeDOM(p) }); return !n.isTextblock; }); return out; },
      /** The text without its Markdown, to count its words. */
      get text() { return S().doc.textBetween(0, S().doc.content.size, '\n', ' '); },
      destroy() { ready = false; sized.disconnect(); document.removeEventListener('focusin', moved); document.removeEventListener('pointerdown', moved); return ed.destroy(); },
    };
  }

  window.TalixioMd = { create, address };
})();
