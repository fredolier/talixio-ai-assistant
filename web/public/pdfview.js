/* Talixio — the PDF reader (1.94.0, docs/design/explorateur.md, tasks 2.1 to 2.3): a PDF drawn in the page by PDF.js
 * (web/public/vendor/pdfjs-<version>/, loaded the first time a PDF opens), with its annotations.
 * Loaded by app.js the first time a PDF opens. Nothing global but window.TalixioPdf.
 * - TalixioPdf.open(box, { base, url, id, name, page, readonly, api, post, toast, icon, pdflib, upload, pickPdf, saved })
 *   → Promise of { goto(n), destroy() }: base is PDF.js's vendor folder, url the file, id the library's file id (its
 *   annotations: api/files/<id>/annotations). 1.95.0, the Pages (turn, remove, reorder, add pages, save as a version):
 *   pdflib is pdf-lib's module, upload(path, FormData) → Promise of the JSON answer, pickPdf(id) → Promise of a library
 *   PDF { id, name } or null, saved(answer) called once the new version is saved. Without upload, no Pages button.
 * The reader: a bar (thumbnails, page number, zoom, fit to width, the tools, find, comments), the pages drawn only when
 * near the screen (a canvas, the text layer for selecting and finding, the annotations' layer), the thumbnails on the
 * left, the comments on the right.
 * Annotations (src/Library/Annotations.php): a highlight (select text: a small menu offers Highlight / Comment; with the
 * highlighter on, the selection is highlighted at once), a note (click on the page), a drawing (draw with the pen: each
 * stroke is one drawing). Coordinates are fractions of the page, so they hold at any zoom. Each one opens its thread:
 * its comments (1.104.0: each can be edited), a reply, its colour, Resolve, Delete; the comments panel has a bin on each
 * (1.104.0). A read-only file (/FAQ) shows them without the tools.
 * Styles in app.css (#viewer .pdfv-*), the text layer's in vendor/pdfjs-<version>/text_layer.css; strings through t(). */
(function () {
  'use strict';
  if (window.TalixioPdf) return;
  const T = (s, v) => (window.t ? window.t(s, v) : s.replace(/\{(\w+)\}/g, (_, k) => v?.[k] ?? ''));
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
  const COLORS = ['yellow', 'green', 'blue', 'pink', 'red'];
  const COLOR_NAMES = { yellow: 'Yellow', green: 'Green', blue: 'Blue', pink: 'Pink', red: 'Red' };
  const KINDS = { highlight: 'Highlighted text', note: 'Note', ink: 'Drawing' };
  const ZOOMS = [0.5, 0.67, 0.8, 0.9, 1, 1.1, 1.25, 1.5, 1.75, 2, 2.5, 3, 4];
  const THUMB_W = 112; // px, as the thumbnails' column in app.css (--pdf-thumb-w)
  const MAX_PIXELS = 16e6; // a page's canvas at most (very large pages at high zoom)
  const abs = p => new URL(p, document.baseURI).href;
  const libs = {};
  /** PDF.js, once per page load (its worker beside it). */
  function load(base) {
    return libs[base] ||= import(abs(base + '/pdf.min.mjs')).then(P => { P.GlobalWorkerOptions.workerSrc = abs(base + '/pdf.worker.min.mjs'); return P; })
      .catch(e => { delete libs[base]; throw e; });
  }
  function styles(base) {
    const href = abs(base + '/text_layer.css');
    if (![...document.querySelectorAll('link[rel=stylesheet]')].some(l => l.href === href)) document.head.appendChild(Object.assign(document.createElement('link'), { rel: 'stylesheet', href }));
  }
  const fmt = ts => { try { return new Date(ts * 1000).toLocaleString(document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' }); } catch { return ''; } };
  const pct = v => `${(v * 100).toFixed(4).replace(/\.?0+$/, '')}%`;

  async function open(box, o) {
    styles(o.base);
    const P = await load(o.base);
    const task = P.getDocument({ url: o.url, isEvalSupported: false, cMapUrl: abs(o.base + '/cmaps/'), cMapPacked: true,
      standardFontDataUrl: abs(o.base + '/standard_fonts/'), wasmUrl: abs(o.base + '/wasm/'), iccUrl: abs(o.base + '/iccs/') });
    const doc = await task.promise;
    const N = doc.numPages;
    const first = (await doc.getPage(1)).getViewport({ scale: 1 });
    const sizes = Array.from({ length: N + 1 }, () => ({ w: first.width, h: first.height }));
    const ic = n => (o.icon ? o.icon(n) : '');
    const ro = !!o.readonly;
    const st = { scale: 1, fit: true, gen: 0, tool: 'select', color: 'yellow', items: [], older: 0, showResolved: false,
      q: '', hits: [], hit: -1, texts: [], current: 1, pop: null, dead: false };

    box.classList.add('pdfv');
    box.dataset.tool = 'select';
    box.innerHTML = `<div class="pdfv-bar" role="toolbar" aria-label="${esc(T('PDF reader'))}">
        <button class="btn small btn-quiet icon" type="button" data-a="thumbs" aria-pressed="false" title="${esc(T('Thumbnails'))}" aria-label="${esc(T('Thumbnails'))}">${ic('panel-left')}</button>
        <label class="pdfv-pageno"><input type="number" min="1" max="${N}" value="1" aria-label="${esc(T('Page'))}"><span class="muted">/ ${N}</span></label>
        <span class="pdfv-group">
          <button class="btn small btn-quiet icon" type="button" data-a="out" title="${esc(T('Zoom out'))}" aria-label="${esc(T('Zoom out'))}">${ic('zoom-out')}</button>
          <button class="btn small btn-quiet pdfv-zoom" type="button" data-a="fit" aria-pressed="true" title="${esc(T('Fit to width'))}">100%</button>
          <button class="btn small btn-quiet icon" type="button" data-a="in" title="${esc(T('Zoom in'))}" aria-label="${esc(T('Zoom in'))}">${ic('zoom-in')}</button>
        </span>
        ${ro ? '' : `<span class="pdfv-group pdfv-tools" role="group" aria-label="${esc(T('Annotate'))}">
          <button class="btn small btn-quiet icon" type="button" data-tool="select" aria-pressed="true" title="${esc(T('Select text'))}" aria-label="${esc(T('Select text'))}">${ic('mouse-pointer-2')}</button>
          <button class="btn small btn-quiet icon" type="button" data-tool="highlight" aria-pressed="false" title="${esc(T('Highlight'))}" aria-label="${esc(T('Highlight'))}">${ic('highlighter')}</button>
          <button class="btn small btn-quiet icon" type="button" data-tool="note" aria-pressed="false" title="${esc(T('Note'))}" aria-label="${esc(T('Note'))}">${ic('sticky-note')}</button>
          <button class="btn small btn-quiet icon" type="button" data-tool="ink" aria-pressed="false" title="${esc(T('Draw'))}" aria-label="${esc(T('Draw'))}">${ic('pencil')}</button>
          <span class="pdfv-colors">${COLORS.map(c => `<button class="pdfv-swatch c-${c}" type="button" data-color="${c}" aria-pressed="${c === 'yellow'}" title="${esc(T(COLOR_NAMES[c]))}" aria-label="${esc(T(COLOR_NAMES[c]))}"></button>`).join('')}</span>
        </span>`}
        <span class="spacer"></span>
        <form class="pdfv-find" role="search"><input type="search" placeholder="${esc(T('Find in the document'))}" aria-label="${esc(T('Find in the document'))}"><span class="pdfv-count muted small" aria-live="polite"></span>
          <button class="btn small btn-quiet icon" type="button" data-a="prev" title="${esc(T('Previous match'))}" aria-label="${esc(T('Previous match'))}">${ic('chevron-up')}</button>
          <button class="btn small btn-quiet icon" type="button" data-a="next" title="${esc(T('Next match'))}" aria-label="${esc(T('Next match'))}">${ic('chevron-down')}</button></form>
        <button class="btn small btn-quiet" type="button" data-a="comments" aria-pressed="false" title="${esc(T('Comments'))}">${ic('message-square')}<span class="pdfv-n">0</span></button>
        ${ro || !o.upload ? '' : `<button class="btn small btn-quiet" type="button" data-a="organize" title="${esc(T('Organize the pages and save'))}">${ic('layout-grid')}${esc(T('Pages'))}</button>`}
      </div>
      <div class="pdfv-main">
        <nav class="pdfv-thumbs" hidden aria-label="${esc(T('Pages'))}"></nav>
        <div class="pdfv-scroll" tabindex="0" aria-label="${esc(T('Pages'))}"><div class="pdfv-pages"></div></div>
        <aside class="pdfv-side" hidden aria-label="${esc(T('Comments'))}"></aside>
      </div>
      <div class="pdfv-selmenu" hidden><button class="btn small" type="button" data-a="hl">${ic('highlighter')}${esc(T('Highlight'))}</button><button class="btn small" type="button" data-a="hlc">${ic('message-square-plus')}${esc(T('Comment'))}</button></div>
      <div class="pdfv-pop" hidden role="dialog" aria-label="${esc(T('Annotation'))}"></div>
      <section class="pdfv-org" hidden aria-label="${esc(T('Organize the pages and save'))}"></section>`;
    const $ = s => box.querySelector(s);
    const scroller = $('.pdfv-scroll'), pagesEl = $('.pdfv-pages'), thumbs = $('.pdfv-thumbs'), side = $('.pdfv-side'), pop = $('.pdfv-pop'), selmenu = $('.pdfv-selmenu');
    pagesEl.innerHTML = Array.from({ length: N }, (_, i) => `<div class="pdfv-page" data-page="${i + 1}" aria-label="${esc(T('Page {n}', { n: i + 1 }))}" role="region">`
      + `<canvas aria-hidden="true"></canvas><div class="textLayer"></div><div class="pdfv-ann"></div></div>`).join('');
    const pageEls = [null, ...pagesEl.children];
    const pageOf = n => pageEls[n];

    // ---- layout and drawing ----
    const fitScale = n => Math.max(0.25, Math.min(4, (scroller.clientWidth - 32) / sizes[n || 1].w));
    const S = () => (st.fit ? fitScale(st.current) : st.scale);
    function layout(keep = true) {
      const at = keep ? where() : null;
      const s = S(); st.gen++;
      for (let n = 1; n <= N; n++) {
        const el = pageOf(n);
        el.style.width = `${Math.floor(sizes[n].w * s)}px`; el.style.height = `${Math.floor(sizes[n].h * s)}px`;
        el._gen = -1;
      }
      $('.pdfv-zoom').textContent = `${Math.round(s * 100)}%`;
      $('.pdfv-zoom').setAttribute('aria-pressed', String(st.fit));
      if (at) back(at);
      for (let n = 1; n <= N; n++) drawAnn(n);
      visible().forEach(render);
    }
    /** Where the reader is: a page and how far down it, to come back to after a zoom. */
    function where() { const n = st.current, el = pageOf(n); return { n, f: el.offsetHeight ? (scroller.scrollTop - el.offsetTop) / el.offsetHeight : 0 }; }
    function back({ n, f }) { const el = pageOf(n); scroller.scrollTop = el.offsetTop + f * el.offsetHeight; }
    function visible() {
      const top = scroller.scrollTop - scroller.clientHeight, bottom = scroller.scrollTop + 2 * scroller.clientHeight, out = [];
      for (let n = 1; n <= N; n++) { const el = pageOf(n); if (el.offsetTop + el.offsetHeight >= top && el.offsetTop <= bottom) out.push(el); }
      return out;
    }
    async function render(el) {
      const n = +el.dataset.page, gen = st.gen;
      if (el._gen === gen || st.dead) return;
      el._gen = gen;
      try {
        const page = await doc.getPage(n);
        const base = page.getViewport({ scale: 1 });
        if (Math.abs(base.width - sizes[n].w) > 0.5 || Math.abs(base.height - sizes[n].h) > 0.5) { // a page of its own size
          sizes[n] = { w: base.width, h: base.height };
          const s0 = S(); el.style.width = `${Math.floor(base.width * s0)}px`; el.style.height = `${Math.floor(base.height * s0)}px`;
        }
        if (st.gen !== gen || st.dead) return;
        const s = S(), vp = page.getViewport({ scale: s });
        const r = Math.min(window.devicePixelRatio || 1, Math.sqrt(MAX_PIXELS / (vp.width * vp.height)));
        const c = document.createElement('canvas');
        c.width = Math.floor(vp.width * r); c.height = Math.floor(vp.height * r); c.setAttribute('aria-hidden', 'true');
        el._task?.cancel();
        el._task = page.render({ canvasContext: c.getContext('2d'), viewport: vp, transform: r !== 1 ? [r, 0, 0, r, 0, 0] : null });
        await el._task.promise;
        if (st.gen !== gen || st.dead) return;
        el.querySelector('canvas').replaceWith(c);
        const tl = el.querySelector('.textLayer');
        const fresh = document.createElement('div'); fresh.className = 'textLayer';
        for (const [k, v] of [['--scale-factor', s], ['--total-scale-factor', s], ['--user-unit', 1], ['--scale-round-x', '1px'], ['--scale-round-y', '1px']]) el.style.setProperty(k, String(v));
        await new P.TextLayer({ textContentSource: page.streamTextContent(), container: fresh, viewport: vp }).render();
        if (st.gen !== gen || st.dead) return;
        tl.replaceWith(fresh);
        el.classList.add('drawn');
        markHits(el);
      } catch (e) {
        if (e?.name !== 'RenderingCancelledException') { el._gen = -1; console.warn('pdf page', n, e); }
      }
    }
    const io = new IntersectionObserver(es => { for (const e of es) if (e.isIntersecting) render(e.target); }, { root: scroller, rootMargin: '100% 0px' });
    for (let n = 1; n <= N; n++) io.observe(pageOf(n));
    let raf = 0;
    scroller.addEventListener('scroll', () => {
      hideSel();
      if (raf) return;
      raf = requestAnimationFrame(() => {
        raf = 0;
        const y = scroller.scrollTop + scroller.clientHeight * 0.3;
        let n = 1; while (n < N && pageOf(n + 1).offsetTop <= y) n++;
        if (n !== st.current) { st.current = n; $('.pdfv-pageno input').value = n; markThumb(); }
      });
    });
    let rz = 0;
    const ro2 = new ResizeObserver(() => { clearTimeout(rz); rz = setTimeout(() => { if (st.fit && !st.dead) layout(); }, 120); });
    ro2.observe(scroller);

    function goto(n, flash = false) {
      n = Math.max(1, Math.min(N, n | 0));
      const el = pageOf(n);
      scroller.scrollTop = el.offsetTop - 8;
      st.current = n; $('.pdfv-pageno input').value = n; markThumb();
      if (flash) { el.classList.remove('flash'); void el.offsetWidth; el.classList.add('flash'); }
      render(el);
    }

    // ---- the bar ----
    box.addEventListener('click', e => {
      const b = e.target.closest('[data-a],[data-tool],[data-color]');
      if (!b || b === box || !box.contains(b) || b.closest('.pdfv-pop')) return; // the reader itself carries data-tool
      if (b.dataset.tool) return setTool(b.dataset.tool);
      if (b.dataset.color && b.closest('.pdfv-colors')) { st.color = b.dataset.color; box.querySelectorAll('.pdfv-colors [data-color]').forEach(x => x.setAttribute('aria-pressed', String(x === b))); return; }
      const a = b.dataset.a;
      if (a === 'in' || a === 'out') {
        const s = S(), next = a === 'in' ? ZOOMS.find(z => z > s + 0.001) : [...ZOOMS].reverse().find(z => z < s - 0.001);
        if (next) { st.fit = false; st.scale = next; layout(); }
      } else if (a === 'fit') { st.fit = true; layout(); }
      else if (a === 'thumbs') { const on = thumbs.hidden; thumbs.hidden = !on; b.setAttribute('aria-pressed', String(on)); if (on) buildThumbs(); if (st.fit) layout(); }
      else if (a === 'comments') { const on = side.hidden; side.hidden = !on; b.setAttribute('aria-pressed', String(on)); if (on) renderSide(); if (st.fit) layout(); }
      else if (a === 'prev' || a === 'next') step(a === 'next' ? 1 : -1);
      else if (a === 'hl' || a === 'hlc') highlightSelection(a === 'hlc');
      else if (a === 'organize') organize();
    });
    $('.pdfv-pageno input').addEventListener('change', e => goto(+e.target.value));
    function setTool(t) {
      st.tool = t; box.dataset.tool = t; closePop(); hideSel();
      box.querySelectorAll('[data-tool]').forEach(x => x.setAttribute('aria-pressed', String(x.dataset.tool === t)));
    }

    // ---- thumbnails ----
    let tio = null;
    function buildThumbs() {
      if (thumbs.childElementCount) return markThumb();
      thumbs.innerHTML = Array.from({ length: N }, (_, i) => `<button class="pdfv-thumb" type="button" data-page="${i + 1}" aria-label="${esc(T('Page {n}', { n: i + 1 }))}"><span class="pdfv-tc" style="aspect-ratio:${sizes[i + 1].w}/${sizes[i + 1].h}"></span><span class="small">${i + 1}</span></button>`).join('');
      tio = new IntersectionObserver(es => { for (const e of es) if (e.isIntersecting) drawThumb(e.target); }, { root: thumbs, rootMargin: '200px 0px' });
      thumbs.querySelectorAll('.pdfv-thumb').forEach(t => tio.observe(t));
      thumbs.addEventListener('click', e => { const t = e.target.closest('.pdfv-thumb'); if (t) goto(+t.dataset.page, true); });
      markThumb();
    }
    async function drawThumb(t) {
      if (t._done || st.dead) return; t._done = true;
      try {
        const page = await doc.getPage(+t.dataset.page);
        const vp = page.getViewport({ scale: (THUMB_W * Math.min(2, window.devicePixelRatio || 1)) / page.getViewport({ scale: 1 }).width });
        const c = document.createElement('canvas'); c.width = Math.floor(vp.width); c.height = Math.floor(vp.height);
        await page.render({ canvasContext: c.getContext('2d'), viewport: vp }).promise;
        t.querySelector('.pdfv-tc').replaceChildren(c);
      } catch { t._done = false; }
    }
    function markThumb() {
      thumbs.querySelectorAll('.pdfv-thumb').forEach(t => { const on = +t.dataset.page === st.current; t.toggleAttribute('aria-current', on); if (on && !thumbs.hidden) t.scrollIntoView({ block: 'nearest' }); });
    }

    // ---- find ----
    async function pageText(n) {
      if (!st.texts[n]) st.texts[n] = (await (await doc.getPage(n)).getTextContent()).items.map(x => x.str || '');
      return st.texts[n];
    }
    const occurrences = (s, q) => { let k = 0, i = 0; s = s.toLowerCase(); while ((i = s.indexOf(q, i)) !== -1) { k++; i += q.length; } return k; };
    async function search(q) {
      st.q = q; st.hits = []; st.hit = -1;
      const count = $('.pdfv-count');
      if (!q) { count.textContent = ''; box.querySelectorAll('.pdfv-page.drawn').forEach(markHits); return; }
      count.textContent = T('Searching…');
      for (let n = 1; n <= N; n++) {
        const strs = await pageText(n);
        if (st.q !== q || st.dead) return;
        let k = 0; for (const s of strs) k += occurrences(s, q);
        for (let i = 0; i < k; i++) st.hits.push({ n, i });
      }
      if (!st.hits.length) { count.textContent = T('No match'); box.querySelectorAll('.pdfv-page.drawn').forEach(markHits); return; }
      const from = st.hits.findIndex(h => h.n >= st.current);
      show(from < 0 ? 0 : from);
    }
    function step(d) { if (!st.hits.length) return; show((st.hit + d + st.hits.length) % st.hits.length); }
    function show(i) {
      st.hit = i; const h = st.hits[i];
      $('.pdfv-count').textContent = T('{i} of {n}', { i: i + 1, n: st.hits.length });
      box.querySelectorAll('.pdfv-page.drawn').forEach(markHits);
      const el = pageOf(h.n);
      if (el.offsetTop > scroller.scrollTop + scroller.clientHeight - 40 || el.offsetTop + el.offsetHeight < scroller.scrollTop + 40) goto(h.n);
      setTimeout(() => el.querySelector('.pdfv-hit.current')?.scrollIntoView({ block: 'center' }), 60);
    }
    /** The words sought, wrapped in the text layer's pieces: marked, the current one stronger. */
    function markHits(el) {
      const n = +el.dataset.page, q = st.q, cur = st.hits[st.hit];
      el.querySelectorAll('.textLayer mark.pdfv-hit').forEach(m => { const p = m.parentNode; m.replaceWith(m.textContent); p.normalize(); });
      if (!q) return;
      let k = 0;
      for (const sp of el.querySelectorAll('.textLayer span')) {
        if (sp.querySelector('span')) continue;
        const txt = sp.textContent || '', low = txt.toLowerCase();
        let i = low.indexOf(q);
        if (i < 0) continue;
        const frag = document.createDocumentFragment(); let at = 0;
        while (i !== -1) {
          if (i > at) frag.append(txt.slice(at, i));
          const m = document.createElement('mark'); m.className = 'pdfv-hit'; m.textContent = txt.slice(i, i + q.length);
          if (cur && cur.n === n && cur.i === k) m.classList.add('current');
          frag.append(m); k++; at = i + q.length; i = low.indexOf(q, at);
        }
        if (at < txt.length) frag.append(txt.slice(at));
        sp.replaceChildren(frag);
      }
    }
    let sq = 0;
    $('.pdfv-find').addEventListener('submit', e => { e.preventDefault(); const q = $('.pdfv-find input').value.trim().toLowerCase(); if (q && q === st.q) step(1); else search(q); });
    $('.pdfv-find input').addEventListener('input', e => { clearTimeout(sq); const q = e.target.value.trim().toLowerCase(); sq = setTimeout(() => { if (q !== st.q) search(q); }, 300); });
    $('.pdfv-find input').addEventListener('keydown', e => { if (e.key === 'Enter' && e.shiftKey) { e.preventDefault(); step(-1); } });

    // ---- annotations ----
    const url = (p = '') => `api/files/${o.id}/annotations${p}`;
    const byPage = n => st.items.filter(a => a.page === n);
    const itemOf = id => st.items.find(a => a.id === id);
    async function loadAnn() {
      try { const d = await o.api(url()); st.items = d.items || []; st.older = d.older || 0; st.hash = d.hash || ''; }
      catch (e) { st.items = []; o.toast?.(e.message); }
      refresh();
    }
    function put(item) { const i = st.items.findIndex(a => a.id === item.id); if (i < 0) st.items.push(item); else st.items[i] = item; st.items.sort((a, b) => a.page - b.page || a.id - b.id); refresh(item.page); }
    function drop(id) { const a = itemOf(id); st.items = st.items.filter(x => x.id !== id); refresh(a?.page); }
    function refresh(n) {
      if (n) drawAnn(n); else for (let p = 1; p <= N; p++) drawAnn(p);
      const open = st.items.filter(a => !a.resolved).length;
      $('.pdfv-n').textContent = String(open);
      $('[data-a=comments]').setAttribute('aria-label', T('Comments ({n})', { n: open }));
      if (!side.hidden) renderSide();
    }
    function drawAnn(n) {
      const layer = pageOf(n)?.querySelector('.pdfv-ann'); if (!layer) return;
      const s = S(), items = byPage(n).filter(a => st.showResolved || !a.resolved || st.pop?.id === a.id);
      let html = '', ink = '';
      for (const a of items) {
        const cls = `c-${esc(a.color)}${a.resolved ? ' resolved' : ''}${a.comments?.length ? ' has-c' : ''}`;
        const label = esc(`${T(KINDS[a.type])}${a.quote ? ' : ' + a.quote.slice(0, 80) : a.comments?.[0] ? ' : ' + a.comments[0].body.slice(0, 80) : ''}`);
        if (a.type === 'highlight') a.data.rects.forEach((r, i) => { html += `<button type="button" class="pdfv-hl ${cls}" data-aid="${a.id}" style="left:${pct(r[0])};top:${pct(r[1])};width:${pct(r[2])};height:${pct(r[3])}" ${i ? 'tabindex="-1" aria-hidden="true"' : `aria-label="${label}"`}></button>`; });
        else if (a.type === 'note') html += `<button type="button" class="pdfv-pin ${cls}" data-aid="${a.id}" style="left:${pct(a.data.x)};top:${pct(a.data.y)}" aria-label="${label}">${ic('sticky-note')}</button>`;
        else if (a.type === 'ink') ink += `<g class="pdfv-ink ${cls}" data-aid="${a.id}" stroke-width="${(a.data.width || 2) * s}">${a.data.paths.map(p => `<path d="${pathD(p)}"/>`).join('')}</g>`;
      }
      layer.innerHTML = html + `<svg class="pdfv-svg" viewBox="0 0 1 1" preserveAspectRatio="none" aria-hidden="true">${ink}<path class="pdfv-live c-${esc(st.color)}" stroke-width="${2 * s}"/></svg>`;
      if (st.pop?.id) layer.querySelectorAll(`[data-aid="${st.pop.id}"]`).forEach(x => x.classList.add('active'));
    }
    const pathD = p => p.length === 1 ? `M${p[0][0]} ${p[0][1]}l0.0001 0` : 'M' + p.map(q => `${q[0]} ${q[1]}`).join('L');
    const frac = (el, x, y) => { const r = el.getBoundingClientRect(); return [Math.max(0, Math.min(1, (x - r.left) / r.width)), Math.max(0, Math.min(1, (y - r.top) / r.height))]; };

    // an annotation clicked: its thread
    pagesEl.addEventListener('click', e => {
      const hit = e.target.closest('[data-aid]');
      if (hit && (st.tool === 'select' || st.tool === 'highlight' || e.target.closest('.pdfv-pin'))) { e.stopPropagation(); return openPop(+hit.dataset.aid, hit); }
      if (st.tool === 'note' && !ro) {
        const pg = e.target.closest('.pdfv-page'); if (!pg) return;
        const [x, y] = frac(pg, e.clientX, e.clientY);
        openPop(null, null, { type: 'note', page: +pg.dataset.page, data: { x: +x.toFixed(4), y: +y.toFixed(4) }, at: [e.clientX, e.clientY] });
      }
    });
    // ink: each stroke is a drawing
    let stroke = null;
    pagesEl.addEventListener('pointerdown', e => {
      if (st.tool !== 'ink' || ro || e.button) return;
      const pg = e.target.closest('.pdfv-page'); if (!pg) return;
      e.preventDefault(); closePop();
      stroke = { pg, pts: [frac(pg, e.clientX, e.clientY)], live: pg.querySelector('.pdfv-live') };
      stroke.live.setAttribute('class', `pdfv-live c-${st.color}`); stroke.live.setAttribute('stroke-width', String(2 * S()));
      pg.setPointerCapture?.(e.pointerId);
    });
    pagesEl.addEventListener('pointermove', e => {
      if (!stroke) return;
      const p = frac(stroke.pg, e.clientX, e.clientY), l = stroke.pts[stroke.pts.length - 1];
      if (Math.hypot(p[0] - l[0], p[1] - l[1]) < 0.002 || stroke.pts.length >= 3900) return;
      stroke.pts.push(p); stroke.live.setAttribute('d', pathD(stroke.pts));
    });
    const endStroke = async () => {
      if (!stroke) return; const { pg, pts, live } = stroke; stroke = null;
      const path = pts.map(([x, y]) => [+x.toFixed(4), +y.toFixed(4)]);
      try { const { item } = await o.post(url(), { type: 'ink', page: +pg.dataset.page, color: st.color, data: { width: 2, paths: [path] } }); put(item); }
      catch (err) { o.toast?.(err.message); }
      live.removeAttribute('d');
    };
    pagesEl.addEventListener('pointerup', endStroke);
    pagesEl.addEventListener('pointercancel', endStroke);

    // a text selection: highlight it
    let sel = null;
    function selection() {
      const s = window.getSelection();
      if (!s || s.isCollapsed || !s.rangeCount) return null;
      const r = s.getRangeAt(0);
      const pg = (r.startContainer.nodeType === 1 ? r.startContainer : r.startContainer.parentElement)?.closest('.pdfv-page');
      if (!pg || !pagesEl.contains(pg)) return null;
      const pr = pg.getBoundingClientRect(), rects = [];
      for (const c of r.getClientRects()) {
        if (c.width < 1 || c.height < 1) continue;
        const x0 = Math.max(c.left, pr.left), x1 = Math.min(c.right, pr.right), y0 = Math.max(c.top, pr.top), y1 = Math.min(c.bottom, pr.bottom);
        if (x1 - x0 < 1 || y1 - y0 < 1) continue;
        rects.push([(x0 - pr.left) / pr.width, (y0 - pr.top) / pr.height, (x1 - x0) / pr.width, (y1 - y0) / pr.height]);
      }
      const merged = [];
      rects.sort((a, b) => a[1] - b[1] || a[0] - b[0]);
      for (const q of rects) { // the pieces of one line, as one rectangle
        const m = merged.find(z => Math.abs(z[1] - q[1]) < Math.min(z[3], q[3]) * 0.5 && q[0] <= z[0] + z[2] + 0.01 && q[0] + q[2] >= z[0] - 0.01);
        if (m) { const x0 = Math.min(m[0], q[0]), y0 = Math.min(m[1], q[1]), x1 = Math.max(m[0] + m[2], q[0] + q[2]), y1 = Math.max(m[1] + m[3], q[1] + q[3]); m.splice(0, 4, x0, y0, x1 - x0, y1 - y0); }
        else merged.push([...q]);
      }
      if (!merged.length) return null;
      const last = [...r.getClientRects()].pop();
      return { page: +pg.dataset.page, quote: s.toString().replace(/\s+/g, ' ').trim().slice(0, 2000), rects: merged.slice(0, 500).map(q => q.map(v => +v.toFixed(4))), at: last ? [last.right, last.bottom] : null };
    }
    function hideSel() { selmenu.hidden = true; }
    document.addEventListener('selectionchange', onSelChange);
    function onSelChange() { if (!window.getSelection()?.isCollapsed) return; if (!selmenu.contains(document.activeElement)) hideSel(); }
    pagesEl.addEventListener('mouseup', () => setTimeout(() => {
      if (ro || st.tool === 'ink' || st.tool === 'note') return;
      sel = selection();
      if (!sel) return hideSel();
      if (st.tool === 'highlight') return highlightSelection(false);
      place(selmenu, sel.at);
    }, 0));
    async function highlightSelection(comment) {
      const s = sel; hideSel(); if (!s) return;
      window.getSelection()?.removeAllRanges();
      try { const { item } = await o.post(url(), { type: 'highlight', page: s.page, color: st.color, quote: s.quote, data: { rects: s.rects } }); put(item); if (comment) openPop(item.id, null, null, true); }
      catch (e) { o.toast?.(e.message); }
    }
    /** A floating piece (the selection menu, a thread) near a point of the screen, inside the reader. */
    function place(el, at) {
      el.hidden = false;
      const b = box.getBoundingClientRect(), w = el.offsetWidth, h = el.offsetHeight;
      const [x, y] = at || [b.left + b.width / 2, b.top + 80];
      el.style.left = `${Math.max(8, Math.min(b.width - w - 8, x - b.left - w / 2))}px`;
      el.style.top = `${Math.max(8, Math.min(b.height - h - 8, y - b.top + 8))}px`;
    }

    // ---- a thread ----
    function openPop(id, anchor, draft = null, focus = false) {
      const a = id ? itemOf(id) : null; if (!a && !draft) return;
      const prev = st.pop?.id, p0 = st.pop = { id, draft, edit: prev === id ? st.pop.edit || 0 : 0 };
      if (prev && prev !== id) drawAnn(itemOf(prev)?.page || 0);
      if (a) { // the layer is drawn again (the active mark): the element clicked is replaced, so it is found again
        drawAnn(a.page);
        const inView = anchor?.isConnected !== false && anchor && (() => { const r = anchor.getBoundingClientRect(), v = scroller.getBoundingClientRect(); return r.bottom > v.top && r.top < v.bottom; })();
        if (!anchor) goto(a.page);
        anchor = pageOf(a.page).querySelector(`[data-aid="${a.id}"]`);
        if (anchor && !inView) { const r = anchor.getBoundingClientRect(), v = scroller.getBoundingClientRect(); if (r.top < v.top || r.bottom > v.bottom) scroller.scrollTop += r.top - v.top - v.height / 3; }
      }
      const kind = a ? a.type : draft.type, page = a ? a.page : draft.page;
      pop.innerHTML = `<div class="pdfv-pop-head"><span class="pdfv-kind">${esc(T(KINDS[kind]))} · ${esc(T('page {n}', { n: page }))}${a?.resolved ? ` · <span class="pdfv-tag">${esc(T('Resolved'))}</span>` : ''}</span>
          <button class="btn small btn-quiet icon" type="button" data-p="close" title="${esc(T('Close'))}" aria-label="${esc(T('Close'))}">${ic('x')}</button></div>
        ${a?.quote ? `<blockquote class="pdfv-quote">${esc(a.quote)}</blockquote>` : ''}
        ${a?.comments?.length ? `<ol class="pdfv-comments">${a.comments.map(c => p0.edit === c.id && !ro
          // 1.104.0: a comment being edited: its text in a box, Save / Cancel
          ? `<li class="editing" data-cid="${c.id}"><textarea rows="3" maxlength="10000" aria-label="${esc(T('Comment'))}">${esc(c.body)}</textarea>
            <span class="pdfv-row"><button class="btn small btn-primary" type="button" data-p="save" data-cid="${c.id}">${esc(T('Save'))}</button><button class="btn small btn-quiet" type="button" data-p="noedit">${esc(T('Cancel'))}</button></span></li>`
          : `<li data-cid="${c.id}"><p>${esc(c.body)}</p><span class="muted small">${esc(c.author === 'you' ? T('You') : c.author)} · ${esc(fmt(c.created))}${c.edited ? ' · ' + esc(T('edited')) : ''}</span>${ro ? '' : `<span class="pdfv-c-acts"><button class="btn small btn-quiet icon" type="button" data-p="edit" data-cid="${c.id}" title="${esc(T('Edit this comment'))}" aria-label="${esc(T('Edit this comment'))}">${ic('pencil')}</button><button class="btn small btn-quiet icon" type="button" data-p="uncomment" data-cid="${c.id}" title="${esc(T('Delete this comment'))}" aria-label="${esc(T('Delete this comment'))}">${ic('trash')}</button></span>`}</li>`).join('')}</ol>` : ''}
        ${ro ? (a?.comments?.length ? '' : `<p class="muted small">${esc(T('No comment.'))}</p>`) : `<form class="pdfv-reply"><textarea rows="2" maxlength="10000" placeholder="${esc(T(a?.comments?.length ? 'Reply…' : 'Add a comment…'))}" aria-label="${esc(T('Comment'))}"></textarea>
          <div class="pdfv-row"><button class="btn small btn-primary" type="submit">${esc(T(a ? 'Comment' : 'Add the note'))}</button>${a ? '' : `<button class="btn small btn-quiet" type="button" data-p="close">${esc(T('Cancel'))}</button>`}</div></form>`}
        ${a && !ro ? `<div class="pdfv-pop-foot"><span class="pdfv-colors">${COLORS.map(c => `<button class="pdfv-swatch c-${c}" type="button" data-p="color" data-c="${c}" aria-pressed="${a.color === c}" title="${esc(T(COLOR_NAMES[c]))}" aria-label="${esc(T(COLOR_NAMES[c]))}"></button>`).join('')}</span>
          <span class="spacer"></span><button class="btn small btn-quiet" type="button" data-p="resolve">${esc(T(a.resolved ? 'Reopen' : 'Resolve'))}</button>
          <button class="btn small btn-quiet" type="button" data-p="delete">${ic('trash')}${esc(T('Delete'))}</button></div>` : ''}`;
      const r = anchor?.getBoundingClientRect();
      place(pop, r ? [r.left + r.width / 2, r.bottom] : draft?.at || null);
      const ta = pop.querySelector('textarea'), ed = pop.querySelector('.editing textarea');
      if (ed) { ed.focus({ preventScroll: true }); ed.setSelectionRange(ed.value.length, ed.value.length); }
      else if (ta && (focus || !a)) ta.focus({ preventScroll: true });
      else pop.querySelector('[data-p=close]')?.focus({ preventScroll: true });
    }
    function closePop() {
      if (!st.pop) return; const id = st.pop.id; st.pop = null; pop.hidden = true;
      if (id) drawAnn(itemOf(id)?.page || 0);
    }
    pop.addEventListener('keydown', e => {
      const editing = e.target.closest?.('.editing');
      if (e.key === 'Escape') { e.stopPropagation(); e.preventDefault(); if (editing && st.pop) { st.pop.edit = 0; openPop(st.pop.id, null); } else closePop(); }
      if (e.key === 'Enter' && (e.ctrlKey || e.metaKey) && e.target.matches('textarea')) { e.preventDefault(); if (editing) editing.querySelector('[data-p=save]').click(); else e.target.form.requestSubmit(); }
    });
    pop.addEventListener('submit', async e => {
      e.preventDefault();
      const ta = pop.querySelector('textarea'), body = ta.value.trim(), p = st.pop; if (!p) return;
      const btn = pop.querySelector('[type=submit]'); btn.disabled = true;
      try {
        if (p.id) { if (!body) return ta.focus(); const { item } = await o.post(url(`/${p.id}/comments`), { body }); put(item); openPop(item.id, null, null, true); }
        else { const { item } = await o.post(url(), { type: p.draft.type, page: p.draft.page, color: st.color, data: p.draft.data, comment: body }); put(item); st.pop = null; openPop(item.id, null); }
      } catch (err) { o.toast?.(err.message); } finally { btn.disabled = false; }
    });
    pop.addEventListener('click', async e => {
      const b = e.target.closest('[data-p]'); if (!b) return;
      const p = st.pop, a = p?.id ? itemOf(p.id) : null;
      try {
        if (b.dataset.p === 'close') return closePop();
        if (!a) return;
        if (b.dataset.p === 'color') { const { item } = await o.post(url(`/${a.id}`), { color: b.dataset.c }); put(item); st.color = item.color; openPop(item.id, null); }
        else if (b.dataset.p === 'resolve') { const { item } = await o.post(url(`/${a.id}`), { resolved: !a.resolved }); put(item); if (item.resolved && !st.showResolved) closePop(); else openPop(item.id, null); }
        else if (b.dataset.p === 'edit') { p.edit = +b.dataset.cid; openPop(a.id, null); }
        else if (b.dataset.p === 'noedit') { p.edit = 0; openPop(a.id, null); }
        else if (b.dataset.p === 'save') {
          const body = b.closest('li').querySelector('textarea').value.trim(); if (!body) return b.closest('li').querySelector('textarea').focus();
          b.disabled = true;
          try { const { item } = await o.post(url(`/${a.id}/comments/${b.dataset.cid}`), { body }); p.edit = 0; put(item); openPop(item.id, null); } finally { b.disabled = false; }
        }
        else if (b.dataset.p === 'uncomment') { const { item } = await o.post(url(`/${a.id}/comments/${b.dataset.cid}/delete`)); put(item); openPop(item.id, null); }
        else if (b.dataset.p === 'delete') {
          if (b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = T('Delete for good?'); return; }
          await o.post(url(`/${a.id}/delete`)); closePop(); drop(a.id);
        }
      } catch (err) { o.toast?.(err.message); }
    });
    document.addEventListener('pointerdown', outside, true);
    function outside(e) {
      if (!box.isConnected) return;
      if (!pop.hidden && !pop.contains(e.target) && !e.target.closest?.('[data-aid]') && !(st.tool === 'note' && e.target.closest?.('.pdfv-page'))) closePop();
      if (!selmenu.hidden && !selmenu.contains(e.target)) hideSel();
    }

    // ---- the comments panel ----
    function renderSide() {
      const items = st.items.filter(a => st.showResolved || !a.resolved);
      const resolved = st.items.filter(a => a.resolved).length;
      let html = `<div class="pdfv-side-head"><b>${esc(T('Comments'))}</b>${resolved ? `<label class="small"><input type="checkbox" ${st.showResolved ? 'checked' : ''} data-s="resolved"> ${esc(T('Show resolved ({n})', { n: resolved }))}</label>` : ''}</div>`;
      if (st.older) html += `<p class="muted small pdfv-older">${esc(T(st.older === 1 ? '1 annotation was made on another version of this file.' : '{n} annotations were made on another version of this file.', { n: st.older }))}</p>`;
      if (!items.length) html += `<p class="muted small">${esc(T(ro ? 'No annotation.' : 'No annotation yet. Select text to highlight it, or pick a tool above.'))}</p>`;
      let pageNo = 0;
      for (const a of items) {
        if (a.page !== pageNo) { pageNo = a.page; html += `<h5>${esc(T('Page {n}', { n: a.page }))}</h5>`; }
        const head = a.quote || a.comments?.[0]?.body || '';
        const n = a.comments?.length || 0;
        html += `<div class="pdfv-item-row"><button type="button" class="pdfv-item${a.resolved ? ' resolved' : ''}" data-s="open" data-aid-s="${a.id}"><span class="pdfv-swatch c-${esc(a.color)}" aria-hidden="true"></span>`
          + `<span class="pdfv-item-text"><span class="pdfv-item-kind small muted">${esc(T(KINDS[a.type]))}${a.resolved ? ' · ' + esc(T('Resolved')) : ''}</span>${head ? `<span class="pdfv-item-head">${esc(head.slice(0, 160))}</span>` : ''}`
          + (a.quote && a.comments?.[0] ? `<span class="pdfv-item-c small">${esc(a.comments[0].body.slice(0, 160))}</span>` : '')
          + `</span>${n ? `<span class="pdfv-item-n small" title="${esc(T('{n} comments', { n }))}">${ic('message-square')}${n}</span>` : ''}</button>`
          + (ro ? '' : `<button type="button" class="btn small btn-quiet icon pdfv-item-del" data-s="delete" data-aid-s="${a.id}" title="${esc(T('Delete'))}" aria-label="${esc(T('Delete'))}">${ic('trash')}</button>`) + '</div>';
      }
      side.innerHTML = html;
    }
    side.addEventListener('click', async e => {
      const b = e.target.closest('[data-s=open]'); if (b) return openPop(+b.dataset.aidS, null, null, !ro);
      // 1.104.0: the bin beside each annotation: a second click deletes it, its comments with it
      const d = e.target.closest('[data-s=delete]'); if (!d) return;
      if (d.dataset.confirm !== '1') {
        side.querySelectorAll('[data-s=delete][data-confirm="1"]').forEach(x => { delete x.dataset.confirm; x.title = T('Delete'); x.setAttribute('aria-label', T('Delete')); });
        d.dataset.confirm = '1'; d.title = T('Delete for good?'); d.setAttribute('aria-label', T('Delete for good?')); return;
      }
      const aid = +d.dataset.aidS; d.disabled = true;
      try { await o.post(url(`/${aid}/delete`)); if (st.pop?.id === aid) closePop(); drop(aid); } catch (err) { d.disabled = false; o.toast?.(err.message); }
    });
    side.addEventListener('change', e => { if (e.target.dataset.s === 'resolved') { st.showResolved = e.target.checked; refresh(); } });

    // ---- 1.95.0: the pages (tasks 2.4 and 2.5): turn, remove, reorder, add the pages of another PDF, save as a version ----
    // The PDF is rebuilt here by pdf-lib (vendor/pdf-lib-<version>/, loaded on the first save) and sent to
    // api/files/<id>/pdf-save with the map of its pages: the server keeps the earlier content as a version, reads and
    // indexes the new one, and moves the annotations with their pages (turned with them). With « Write the annotations
    // into the pages », the open ones are drawn into the PDF (their comments as the PDF's own notes) and stay behind.
    const org = { items: [], src: {}, seq: 0, open: false, dirty: false, busy: false, drag: -1 };
    const orgEl = $('.pdfv-org');
    function organize() {
      if (org.open) return;
      closePop(); hideSel();
      org.open = true; org.dirty = false; org.drag = -1;
      org.src = { self: { doc, name: o.name || '' } };
      org.items = Array.from({ length: N }, (_, i) => ({ k: org.seq++, src: 'self', page: i + 1, rot: 0 }));
      orgEl.innerHTML = `<div class="pdfv-org-bar"><b>${esc(T('Pages'))}</b><span class="pdfv-org-count muted small" aria-live="polite"></span><span class="spacer"></span>
          ${o.pickPdf ? `<button class="btn small" type="button" data-o="add-lib">${ic('file-plus')}${esc(T('Add a PDF from the library'))}</button>` : ''}
          <button class="btn small" type="button" data-o="add-file">${ic('upload')}${esc(T('From this computer'))}</button>
          <input type="file" accept="application/pdf,.pdf" hidden></div>
        <p class="muted small pdfv-org-hint">${esc(T('Drag a page to move it. Nothing changes until you save: the file then gets a new version, the earlier one stays in its versions.'))}</p>
        <ol class="pdfv-org-grid" aria-label="${esc(T('Pages'))}"></ol>
        <div class="pdfv-org-foot">${st.items.some(a => !a.resolved) ? `<label class="small"><input type="checkbox" data-o="burn"> ${esc(T('Write the annotations into the pages'))}</label>` : ''}
          <span class="pdfv-org-note muted small" aria-live="polite"></span><span class="spacer"></span>
          <button class="btn small btn-quiet" type="button" data-o="cancel">${esc(T('Cancel'))}</button>
          <button class="btn small btn-primary" type="button" data-o="save">${ic('save')}${esc(T('Save as a new version'))}</button></div>`;
      $('.pdfv-bar').hidden = true; $('.pdfv-main').hidden = true; orgEl.hidden = false; box.classList.add('organizing');
      drawOrg();
      orgEl.querySelector('[data-o=save]').focus({ preventScroll: true });
    }
    function closeOrg() {
      org.open = false; orgEl.hidden = true; orgEl.innerHTML = ''; box.classList.remove('organizing');
      for (const [k, s] of Object.entries(org.src)) if (k !== 'self') s.doc.destroy?.();
      org.src = {}; org.items = [];
      $('.pdfv-bar').hidden = false; $('.pdfv-main').hidden = false;
      if (st.fit) layout();
    }
    function drawOrg() {
      const grid = orgEl.querySelector('.pdfv-org-grid'), n = org.items.length;
      grid.innerHTML = org.items.map((it, i) => {
        const from = it.src === 'self' ? (it.page !== i + 1 ? T('was page {n}', { n: it.page }) : '') : T('page {n} of {name}', { n: it.page, name: org.src[it.src].name });
        return `<li class="pdfv-card${it.src === 'self' ? '' : ' added'}" draggable="true" data-k="${it.k}">
          <span class="pdfv-card-img" aria-hidden="true"></span>
          <span class="pdfv-card-label small"><b>${esc(T('Page {n}', { n: i + 1 }))}</b>${from ? ` <span class="muted no-i18n">${esc(from)}</span>` : ''}${it.rot ? ` <span class="muted">${it.rot}°</span>` : ''}</span>
          <span class="pdfv-card-acts">
            <button class="btn small btn-quiet icon" type="button" data-c="left" title="${esc(T('Turn left'))}" aria-label="${esc(T('Turn left'))}">${ic('rotate-ccw')}</button>
            <button class="btn small btn-quiet icon" type="button" data-c="right" title="${esc(T('Turn right'))}" aria-label="${esc(T('Turn right'))}">${ic('rotate-cw')}</button>
            <button class="btn small btn-quiet icon" type="button" data-c="earlier" title="${esc(T('Move earlier'))}" aria-label="${esc(T('Move earlier'))}" ${i ? '' : 'disabled'}>${ic('chevron-left')}</button>
            <button class="btn small btn-quiet icon" type="button" data-c="later" title="${esc(T('Move later'))}" aria-label="${esc(T('Move later'))}" ${i < n - 1 ? '' : 'disabled'}>${ic('chevron-right')}</button>
            <button class="btn small btn-quiet icon" type="button" data-c="remove" title="${esc(T('Remove this page'))}" aria-label="${esc(T('Remove this page'))}" ${n > 1 ? '' : 'disabled'}>${ic('trash')}</button>
          </span></li>`;
      }).join('');
      orgEl.querySelector('.pdfv-org-count').textContent = T(n === 1 ? '1 page' : '{n} pages', { n });
      grid.querySelectorAll('.pdfv-card').forEach(c => cardImage(c, org.items.find(it => it.k === +c.dataset.k)));
    }
    const thumbsCache = new Map();
    async function cardImage(card, it) {
      const box2 = card.querySelector('.pdfv-card-img'), key = `${it.src}:${it.page}:${it.rot}`;
      try {
        let c = thumbsCache.get(key);
        if (!c) {
          const page = await org.src[it.src].doc.getPage(it.page);
          const rotation = (((page.rotate + it.rot) % 360) + 360) % 360, v1 = page.getViewport({ scale: 1, rotation });
          const dpr = Math.min(2, window.devicePixelRatio || 1), sc = Math.min(140 / v1.width, 180 / v1.height) * dpr, vp = page.getViewport({ scale: sc, rotation });
          c = document.createElement('canvas'); c.width = Math.floor(vp.width); c.height = Math.floor(vp.height);
          await page.render({ canvasContext: c.getContext('2d'), viewport: vp }).promise;
          thumbsCache.set(key, c);
        }
        if (!card.isConnected) return;
        const copy = document.createElement('canvas'); copy.width = c.width; copy.height = c.height; copy.getContext('2d').drawImage(c, 0, 0);
        box2.replaceChildren(copy);
      } catch (e) { console.warn('pdf page image', e); }
    }
    function moveItem(from, to) {
      if (from === to || from < 0 || to < 0 || from >= org.items.length || to >= org.items.length) return;
      const [it] = org.items.splice(from, 1); org.items.splice(to, 0, it); org.dirty = true; drawOrg();
    }
    orgEl.addEventListener('click', async e => {
      const b = e.target.closest('[data-o],[data-c]'); if (!b || org.busy) return;
      if (b.dataset.c) {
        const card = b.closest('.pdfv-card'), i = org.items.findIndex(it => it.k === +card.dataset.k), it = org.items[i];
        if (b.dataset.c === 'left' || b.dataset.c === 'right') { it.rot = (it.rot + (b.dataset.c === 'right' ? 90 : 270)) % 360; org.dirty = true; drawOrg(); }
        else if (b.dataset.c === 'earlier') moveItem(i, i - 1);
        else if (b.dataset.c === 'later') moveItem(i, i + 1);
        else if (b.dataset.c === 'remove' && org.items.length > 1) { org.items.splice(i, 1); org.dirty = true; drawOrg(); }
        const again = orgEl.querySelector(`.pdfv-card[data-k="${it.k}"] [data-c="${b.dataset.c}"]`);
        (again && !again.disabled ? again : orgEl.querySelector('[data-o=save]'))?.focus({ preventScroll: true });
        return;
      }
      const a = b.dataset.o;
      if (a === 'cancel') {
        if (org.dirty && b.dataset.confirm !== '1') { b.dataset.confirm = '1'; b.textContent = T('Discard the changes?'); return; }
        closeOrg(); $('[data-a=organize]')?.focus({ preventScroll: true });
      } else if (a === 'add-file') orgEl.querySelector('input[type=file]').click();
      else if (a === 'add-lib') {
        const f = await o.pickPdf(o.id);
        if (!f) return;
        try { const res = await fetch(`api/files/${f.id}/file/${encodeURIComponent(f.name)}`, { credentials: 'same-origin' }); if (!res.ok) throw new Error(T('This file cannot be read.')); await addPdf(new Uint8Array(await res.arrayBuffer()), f.name); }
        catch (err) { o.toast?.(err.message); }
      } else if (a === 'save') saveOrg();
    });
    orgEl.addEventListener('change', async e => {
      if (e.target.type === 'file') {
        const file = e.target.files?.[0]; e.target.value = '';
        if (file) try { await addPdf(new Uint8Array(await file.arrayBuffer()), file.name); } catch (err) { o.toast?.(err.message); }
      }
    });
    async function addPdf(bytes, name) {
      if (!/%PDF-/.test(new TextDecoder('latin1').decode(bytes.subarray(0, 1024)))) throw new Error(T('This file is not a PDF.'));
      const key = 'a' + org.seq++;
      const d = await P.getDocument({ data: bytes.slice(), isEvalSupported: false, cMapUrl: abs(o.base + '/cmaps/'), cMapPacked: true,
        standardFontDataUrl: abs(o.base + '/standard_fonts/'), wasmUrl: abs(o.base + '/wasm/'), iccUrl: abs(o.base + '/iccs/') }).promise;
      org.src[key] = { doc: d, bytes, name };
      for (let p = 1; p <= d.numPages; p++) org.items.push({ k: org.seq++, src: key, page: p, rot: 0 });
      org.dirty = true; drawOrg();
      orgEl.querySelector('.pdfv-org-note').textContent = T('{n} pages added from {name}.', { n: d.numPages, name });
    }
    orgEl.addEventListener('dragstart', e => {
      const c = e.target.closest?.('.pdfv-card'); if (!c) return;
      org.drag = org.items.findIndex(it => it.k === +c.dataset.k); c.classList.add('dragging');
      e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', c.dataset.k);
    });
    orgEl.addEventListener('dragover', e => {
      const c = e.target.closest?.('.pdfv-card'); if (org.drag < 0 || !c) return;
      e.preventDefault();
      orgEl.querySelectorAll('.drop-before,.drop-after').forEach(x => x.classList.remove('drop-before', 'drop-after'));
      const r = c.getBoundingClientRect(); c.classList.add(e.clientX < r.left + r.width / 2 ? 'drop-before' : 'drop-after');
    });
    orgEl.addEventListener('drop', e => {
      const c = e.target.closest?.('.pdfv-card'); if (org.drag < 0 || !c) return;
      e.preventDefault();
      let to = org.items.findIndex(it => it.k === +c.dataset.k);
      if (c.classList.contains('drop-after')) to++;
      if (org.drag < to) to--;
      const from = org.drag; org.drag = -1; moveItem(from, to);
    });
    orgEl.addEventListener('dragend', () => { org.drag = -1; orgEl.querySelectorAll('.dragging,.drop-before,.drop-after').forEach(x => x.classList.remove('dragging', 'drop-before', 'drop-after')); });

    const RGB = { yellow: [1, 0.831, 0.231], green: [0.412, 0.859, 0.486], blue: [0.455, 0.753, 0.988], pink: [0.969, 0.514, 0.675], red: [1, 0.42, 0.42] }; // the --pdf-* colours of app.css
    /** A point of the page as shown (turned by its own rotation r0) in fractions, back to the page unturned. */
    const unturn = (x, y, r0) => (r0 === 90 ? [y, 1 - x] : r0 === 180 ? [1 - x, 1 - y] : r0 === 270 ? [1 - y, x] : [x, y]);
    function burnInto(L, out, p, r0, items) {
      const b = p.getCropBox ? p.getCropBox() : p.getMediaBox();
      const at = (x, y) => { const [u, v] = unturn(x, y, r0); return { x: b.x + u * b.width, y: b.y + (1 - v) * b.height }; };
      const who = T('You');
      for (const a of items) {
        const c = L.rgb(...(RGB[a.color] || RGB.yellow));
        let anchor = null;
        if (a.type === 'highlight') for (const r of a.data.rects || []) {
          const p0 = at(r[0], r[1]), p1 = at(r[0] + r[2], r[1] + r[3]);
          p.drawRectangle({ x: Math.min(p0.x, p1.x), y: Math.min(p0.y, p1.y), width: Math.abs(p1.x - p0.x), height: Math.abs(p1.y - p0.y), color: c, opacity: 0.4, blendMode: L.BlendMode.Multiply });
          anchor ||= { x: Math.min(p0.x, p1.x), y: Math.max(p0.y, p1.y) };
        } else if (a.type === 'ink') for (const path of a.data.paths || []) {
          const pts = path.map(q => at(q[0], q[1])), w = a.data.width || 2;
          if (pts.length === 1) p.drawCircle({ x: pts[0].x, y: pts[0].y, size: w / 2, color: c });
          for (let i = 1; i < pts.length; i++) p.drawLine({ start: pts[i - 1], end: pts[i], thickness: w, color: c, lineCap: L.LineCapStyle.Round });
          anchor ||= pts[0];
        } else if (a.type === 'note') {
          anchor = at(a.data.x, a.data.y);
          p.drawRectangle({ x: anchor.x, y: anchor.y - 12, width: 12, height: 12, color: c, borderColor: L.rgb(0.2, 0.2, 0.2), borderWidth: 0.5 });
        }
        const thread = [a.quote ? `« ${a.quote} »` : '', ...(a.comments || []).map(cm => `${cm.author === 'you' ? who : cm.author}, ${fmt(cm.created)} : ${cm.body}`)].filter(Boolean).join('\n\n');
        if (thread && anchor) { // the PDF's own note: any reader shows the thread
          const ref = out.context.register(out.context.obj({ Type: 'Annot', Subtype: 'Text', Rect: [anchor.x, anchor.y - 18, anchor.x + 18, anchor.y], Contents: L.PDFHexString.fromText(thread),
            T: L.PDFHexString.fromText(who), C: RGB[a.color] || RGB.yellow, Name: 'Comment', F: 28 }));
          p.node.addAnnot(ref);
        }
      }
    }
    async function saveOrg() {
      const btn = orgEl.querySelector('[data-o=save]'), note = orgEl.querySelector('.pdfv-org-note');
      const burn = !!orgEl.querySelector('[data-o=burn]')?.checked;
      if (!org.items.length) return;
      org.busy = true; btn.disabled = true; note.textContent = T('Saving…');
      try {
        const L = await (libs[o.pdflib] ||= import(abs(o.pdflib)).catch(e => { delete libs[o.pdflib]; throw e; }));
        const out = await L.PDFDocument.create();
        const loaded = {}, queue = {};
        for (const key of new Set(org.items.map(it => it.src))) {
          const bytes = key === 'self' ? await doc.getData() : org.src[key].bytes;
          const d = await L.PDFDocument.load(bytes, { ignoreEncryption: true, updateMetadata: false });
          if (d.isEncrypted) throw new Error(T('This PDF is protected: its pages cannot be changed here.'));
          loaded[key] = d;
          queue[key] = await out.copyPages(d, org.items.filter(it => it.src === key).map(it => it.page - 1)); // once per PDF: their fonts and images copied once
        }
        for (const it of org.items) {
          const p = queue[it.src].shift(), r0 = ((p.getRotation().angle % 360) + 360) % 360;
          p.setRotation(L.degrees((r0 + it.rot) % 360));
          out.addPage(p);
          if (burn && it.src === 'self') burnInto(L, out, p, r0, byPage(it.page).filter(a => !a.resolved));
        }
        const bytes = await out.save();
        const fd = new FormData();
        fd.append('file', new Blob([bytes], { type: 'application/pdf' }), o.name || 'document.pdf');
        fd.append('map', JSON.stringify(org.items.map(it => (it.src === 'self' ? { page: it.page, rotate: it.rot } : null))));
        if (burn) fd.append('burn', '1');
        fd.append('from', st.hash || ''); // 1.99.1: the content the pages were organised from: changed since, the server refuses
        const r = await o.upload(`api/files/${o.id}/pdf-save`, fd);
        o.toast?.(T(r.unchanged ? 'Nothing changed.' : 'Saved as a new version.'));
        org.dirty = false; closeOrg();
        if (!r.unchanged) o.saved?.(r);
      } catch (e) { note.textContent = ''; o.toast?.(e.message); }
      finally { org.busy = false; if (btn.isConnected) btn.disabled = false; }
    }

    // ---- start ----
    layout(false);
    await loadAnn();
    if (o.page) requestAnimationFrame(() => goto(o.page, true));
    return {
      goto,
      get items() { return st.items; },
      destroy() {
        st.dead = true; io.disconnect(); tio?.disconnect(); ro2.disconnect();
        for (const [k, s] of Object.entries(org.src)) if (k !== 'self') s.doc.destroy?.();
        document.removeEventListener('selectionchange', onSelChange); document.removeEventListener('pointerdown', outside, true);
        for (let n = 1; n <= N; n++) pageOf(n)?._task?.cancel();
        task.destroy();
      },
    };
  }
  window.TalixioPdf = { open };
})();
