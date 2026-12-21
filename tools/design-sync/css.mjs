// Reads web/public/app.css: its rules, one by one, and its custom properties. No dependency.

/** Splits a stylesheet (or the inside of an @media) into rules: { prelude, body, block: is it a group of rules }. */
export function rules(css) {
  css = css.replace(/\/\*[\s\S]*?\*\//g, '');
  const out = [];
  let start = 0, depth = 0, open = 0, quote = '';
  for (let i = 0; i < css.length; i++) {
    const c = css[i];
    if (quote) { if (c === '\\') i++; else if (c === quote) quote = ''; continue; }
    if (c === '"' || c === "'") quote = c;
    else if (c === ';' && depth === 0) start = i + 1; // @import, @charset: none is needed here
    else if (c === '{') { if (depth++ === 0) open = i; }
    else if (c === '}' && --depth === 0) {
      const prelude = css.slice(start, open).trim();
      out.push({ prelude, body: css.slice(open + 1, i).trim(), block: /^@(media|supports|container|layer)/.test(prelude) });
      start = i + 1;
    }
  }
  return out;
}

/** Splits on a character that is not inside brackets or quotes. */
export function split(s, sep) {
  const out = []; let depth = 0, quote = '', cur = '';
  for (const c of s) {
    if (quote) { if (c === quote) quote = ''; } else if (c === '"' || c === "'") quote = c;
    else if ('([{'.includes(c)) depth++; else if (')]}'.includes(c)) depth--;
    else if (c === sep && depth === 0) { out.push(cur); cur = ''; continue; }
    cur += c;
  }
  out.push(cur);
  return out.map(x => x.trim()).filter(Boolean);
}

export const declarations = body => split(body, ';').map(d => [d.slice(0, d.indexOf(':')).trim(), d.slice(d.indexOf(':') + 1).trim()]);

/** The custom properties of the :root blocks, light and dark ([data-theme=dark]; the prefers-color-scheme copy is the same). */
export function customProperties(all) {
  const light = new Map(), dark = new Map();
  for (const r of all) {
    const into = r.prelude === ':root' ? light : r.prelude === ':root[data-theme=dark]' ? dark : null;
    if (into) for (const [k, v] of declarations(r.body)) if (k.startsWith('--')) into.set(k.slice(2), v);
  }
  return { light, dark };
}
