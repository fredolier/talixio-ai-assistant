/* 1.98.0 (docs/design/explorateur.md, task 4.1): the difference between the open document and the assistant's version of
   it, change by change, to accept or refuse each one. Lines are compared (the longest common subsequence, after the
   lines both start and end with are set aside); in a change of as many lines as it replaces, the words that differ
   are marked. Loaded with app.js, used by its assistant panel (assistPropose). */
(() => {
  'use strict';
  const SMALL = 4e6; // compared cell by cell up to this many pairs
  const REACH = 1500; // beyond, changes looked for one by one up to this many

  /** The steps from a[s..ea) to b[s..eb) for short texts: 'e' same, 'd' taken out, 'a' put in. */
  function table(a, b, s, r, ea, eb, put) {
    const n = ea - s, m = eb - r, w = m + 1, L = new Uint32Array((n + 1) * w);
    for (let i = n - 1; i >= 0; i--) for (let j = m - 1; j >= 0; j--)
      L[i * w + j] = a[s + i] === b[r + j] ? L[(i + 1) * w + j + 1] + 1 : Math.max(L[(i + 1) * w + j], L[i * w + j + 1]);
    let i = 0, j = 0;
    while (i < n && j < m) {
      if (a[s + i] === b[r + j]) { put('e', 1); i++; j++; }
      else if (L[(i + 1) * w + j] >= L[i * w + j + 1]) { put('d', 1); i++; }
      else { put('a', 1); j++; }
    }
    put('d', n - i); put('a', m - j);
  }
  /** The shortest way from a[s..ea) to b[r..eb) (Myers), null when it takes out and puts in more than REACH. */
  function shortest(a, b, s, r, ea, eb) {
    const n = ea - s, m = eb - r, V = new Int32Array(2 * REACH + 3), at = REACH + 1, trace = [];
    if (Math.abs(n - m) > REACH) return null;
    for (let d = 0; d <= REACH; d++) {
      for (let k = -d; k <= d; k += 2) {
        let x = k === -d || (k !== d && V[at + k - 1] < V[at + k + 1]) ? V[at + k + 1] : V[at + k - 1] + 1, y = x - k;
        while (x < n && y < m && a[s + x] === b[r + y]) { x++; y++; }
        V[at + k] = x;
        if (x >= n && y >= m) {
          const back = [];
          let i = n, j = m;
          for (let e = d; e > 0; e--) {
            const P = trace[e - 1], c = e - 1, q = i - j, before = z => (z < -c || z > c ? -1 : P[z + c]);
            const down = q === -e || (q !== e && before(q - 1) < before(q + 1)), pk = down ? q + 1 : q - 1, px = before(pk), py = px - pk;
            const from = down ? px : px + 1;
            if (i > from) back.push(['e', i - from]);
            back.push([down ? 'a' : 'd', 1]); i = px; j = py;
          }
          if (i) back.push(['e', i]);
          return back.reverse();
        }
      }
      trace.push(V.slice(at - d, at + d + 1));
    }
    return null;
  }
  /** Lines that each text holds once, in the same order in both: the places where long texts surely meet. */
  function meeting(a, b, s, r, ea, eb) {
    const once = (T, from, to) => { const seen = new Map(); for (let i = from; i < to; i++) seen.set(T[i], seen.has(T[i]) ? -1 : i); return seen; };
    const A = once(a, s, ea), B = once(b, r, eb), tails = [], prev = new Map();
    for (const [v, i] of A) {
      const j = i < 0 ? -1 : B.get(v) ?? -1; if (j < 0) continue;
      let lo = 0, hi = tails.length; while (lo < hi) { const c = (lo + hi) >> 1; if (tails[c][1] < j) lo = c + 1; else hi = c; }
      prev.set(i, lo ? tails[lo - 1] : null); tails[lo] = [i, j];
    }
    const out = []; for (let p = tails[tails.length - 1]; p; p = prev.get(p[0])) out.push(p);
    return out.reverse();
  }
  function steps(a, b, s, r, ea, eb, put) {
    const from = s; while (s < ea && r < eb && a[s] === b[r]) { s++; r++; } put('e', s - from);
    let tail = 0; while (ea > s && eb > r && a[ea - 1] === b[eb - 1]) { ea--; eb--; tail++; }
    const n = ea - s, m = eb - r;
    if (n * m <= SMALL) table(a, b, s, r, ea, eb, put);
    else {
      const way = shortest(a, b, s, r, ea, eb);
      if (way) way.forEach(([o, k]) => put(o, k));
      else {
        const meet = meeting(a, b, s, r, ea, eb);
        if (!meet.length) { put('d', n); put('a', m); }
        else { for (const [i, j] of meet) { if (i > s || j > r) steps(a, b, s, r, i, j, put); put('e', 1); s = i + 1; r = j + 1; } steps(a, b, s, r, ea, eb, put); }
      }
    }
    put('e', tail);
  }
  /** a, b: arrays of lines. The changes: { at: index in a, del: lines of a taken out, add: lines of b put in }. */
  function hunks(a, b) {
    const out = []; let i = 0, j = 0, cur = null;
    steps(a, b, 0, 0, a.length, b.length, (o, k) => {
      if (!k) return;
      if (o === 'e') { cur = null; i += k; j += k; return; }
      if (!cur) { cur = { at: i, del: [], add: [] }; out.push(cur); }
      while (k--) if (o === 'd') cur.del.push(a[i++]); else cur.add.push(b[j++]);
    });
    return out;
  }
  /** The document with the changes accepted (ok[k] true) put in, the others left as they were. */
  function apply(a, list, ok) {
    const out = []; let i = 0;
    list.forEach((h, k) => {
      while (i < h.at) out.push(a[i++]);
      out.push(...(ok[k] ? h.add : h.del));
      i += h.del.length;
    });
    while (i < a.length) out.push(a[i++]);
    return out;
  }
  /** Two lines cut into words and spaces, each marked same or not: [[text, changed], …] for each side. */
  function words(x, y) {
    const cut = s => s.match(/[\p{L}\p{N}_]+|\s+|[^\p{L}\p{N}_\s]/gu) || [];
    const A = cut(x), B = cut(y);
    const h = hunks(A, B); let i = 0;
    const ra = [], rb = [];
    h.forEach(c => { while (i < c.at) { ra.push([A[i], false]); i++; } c.del.forEach(t => ra.push([t, true])); i += c.del.length; });
    while (i < A.length) ra.push([A[i++], false]);
    // the same for b: walk the same changes from b's side
    let ia = 0, jb = 0;
    h.forEach(c => { const same = c.at - ia; for (let k = 0; k < same; k++) rb.push([B[jb++], false]); c.add.forEach(t => { rb.push([t, true]); jb++; }); ia = c.at + c.del.length; });
    while (jb < B.length) rb.push([B[jb++], false]);
    return [ra, rb];
  }
  /**
   * 1.99.0 (task 4.2): two versions made from the same text merged (a three-way merge, by lines). base: the text both
   * started from; mine, theirs: the two versions. Changes in different places are all kept; where both changed the same
   * lines differently (a conflict), the side `prefer` names wins there. Returns { text, conflicts }.
   */
  function merge3(base, mine, theirs, prefer = 'mine') {
    const B = base.split('\n');
    const all = [...hunks(B, mine.split('\n')).map(h => ({ ...h, side: 'mine' })), ...hunks(B, theirs.split('\n')).map(h => ({ ...h, side: 'theirs' }))]
      .sort((x, y) => x.at - y.at || x.del.length - y.del.length);
    const end = h => h.at + h.del.length;
    const touch = (x, y) => x.at === y.at || (x.at < end(y) && y.at < end(x)); // the same lines, or inserted at the same place
    const groups = [];
    for (const h of all) { // changes that touch each other, one after the other, make one place
      const g = groups[groups.length - 1];
      if (g && g.some(x => touch(x, h))) g.push(h); else groups.push([h]);
    }
    const keep = []; let conflicts = 0;
    for (const g of groups) {
      const sides = new Set(g.map(h => h.side));
      if (sides.size === 1) { keep.push(...g); continue; }
      const same = g.length === 2 && g[0].at === g[1].at && g[0].del.join('\n') === g[1].del.join('\n') && g[0].add.join('\n') === g[1].add.join('\n');
      if (same) { keep.push(g[0]); continue; } // both made the same change
      conflicts++;
      keep.push(...g.filter(h => h.side === prefer));
    }
    keep.sort((x, y) => x.at - y.at);
    return { text: apply(B, keep, keep.map(() => true)).join('\n'), conflicts };
  }
  window.TalixioDiff = { hunks, apply, words, merge3 };
})();
