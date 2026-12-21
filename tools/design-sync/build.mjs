// Builds the « Talixio » design system (a claude.ai artifact of the Design System type) from the application's code.
// Run: node tools/design-sync/build.mjs <out dir>   (needs Playwright, like the browser tests)
// It writes <out>/project/…: tokens.json and tokens.css from web/public/app.css, the fonts, the logo, the script (icons.js
// and ui.js), one preview and one guide per component, and components/bundle.css: the rules of app.css that the previews
// use, taken by asking a real browser which ones match. Nothing is sent anywhere. See README.md beside this file.
import { cpSync, mkdirSync, readFileSync, rmSync, writeFileSync, existsSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';
import { rules, split, declarations, customProperties } from './css.mjs';
import { tokensJson, tokensCss } from './tokens.mjs';
import { components, views, previewCss } from './components.mjs';

const here = dirname(fileURLToPath(import.meta.url)), root = join(here, '..', '..'), web = join(root, 'web/public');
if (!process.argv[2]) { console.error('Usage: node tools/design-sync/build.mjs <out dir>'); process.exit(2); }
const out = join(resolve(process.argv[2]), 'project');
const read = p => readFileSync(p, 'utf8');
const put = (p, s) => { mkdirSync(dirname(join(out, p)), { recursive: true }); writeFileSync(join(out, p), s); };
rmSync(out, { recursive: true, force: true });

// ---- tokens ----
const all = rules(read(join(web, 'app.css')));
const props = customProperties(all);
const version = read(join(root, 'VERSION')).trim();
const { tokens, placed } = tokensJson(props, { source: 'github', repo: 'fredolier/talixio-ai-assistant', ref: version, paths: { tokens: ['web/public/app.css'], fonts: ['web/public/vendor/geist-5.3.0'], assets: ['web/public/icon.svg', 'web/public/icons'], docs: ['tools/design-sync'] } });
put('tokens.json', JSON.stringify(tokens, null, 1));
put('tokens.css', tokensCss(tokens));

// ---- files copied as they are ----
mkdirSync(join(out, 'fonts'), { recursive: true });
for (const f of tokens.type.fonts) cpSync(join(web, 'vendor/geist-5.3.0', f.file.slice(6)), join(out, f.file));
mkdirSync(join(out, 'assets/Logos'), { recursive: true });
cpSync(join(web, 'icon.svg'), join(out, 'assets/Logos/talixio.svg'));
for (const [from, to] of [['icon-512', 'talixio-512'], ['icon-maskable-512', 'talixio-maskable-512'], ['favicon-32', 'talixio-favicon-32'], ['badge-96', 'talixio-badge-96']]) cpSync(join(web, `icons/${from}.png`), join(out, `assets/Logos/${to}.png`));
put('assets/Logos/README.md', 'Le logo de Talixio : la bulle au « T » sur un carré sarcelle, le même en clair et en sombre.\n\n- `talixio.svg` : partout où c’est possible.\n- `talixio-512.png` : icône de l’application. `talixio-maskable-512.png` : icône Android, avec sa marge.\n- `talixio-favicon-32.png` : redessiné pour les petites tailles.\n- `talixio-badge-96.png` : silhouette blanche des notifications Android, sur fond coloré seulement.\n');

// ---- script ----
const names = components.map(c => ({ name: c.name }));
const js = `/* @ds-bundle: ${JSON.stringify({ format: 4, namespace: 'TalixioUI', components: names })} */\n${read(join(web, 'icons.js'))}\n${read(join(web, 'ui.js'))}`;
if (/<\/script|<!--/.test(js)) throw new Error('the bundle holds </script or <!--');
put('components/bundle.js', js);
put('components/index.d.ts', `// Les composants sont des classes CSS (voir l’aperçu de chacun). Le script ne donne que ceci.\ninterface Window { TalixioUI: {\n  /** Un message bref en bas à droite. L’élément rendu disparaît seul. */\n  toast(text: string, opts?: { title?: string; kind?: 'success' | 'error'; ms?: number }): HTMLElement;\n} }\n`);

// ---- previews and guides ----
for (const c of components) {
  const body = c.view ? views[c.view](c.html) : c.html;
  put(`components/${c.name}/preview.html`, `<!-- @dsCard group="${c.group}" height=${c.height}${c.width ? ` width=${c.width}` : ''} -->\n<!doctype html>\n<html lang="fr"><head><meta charset="utf-8"><title>${c.name}</title><style>${previewCss}</style></head><body${c.width ? ' style="padding:0"' : ''}>\n${body}\n${c.script ? `<script>${c.script}</script>\n` : ''}</body></html>\n`);
  put(`components/${c.name}/README.md`, c.doc + '\n');
}
cpSync(join(here, 'cover.html'), (mkdirSync(join(out, 'components/Cover'), { recursive: true }), join(out, 'components/Cover/preview.html')));
put('README.md', read(join(here, 'README.brand.md')));

// ---- bundle.css: the rules that the previews use ----
const { chromium } = createRequire(import.meta.url)('playwright');
const browser = await chromium.launch(existsSync('/opt/pw-browsers/chromium') && !process.env.PLAYWRIGHT_BROWSERS_PATH ? { executablePath: '/opt/pw-browsers/chromium' } : {});
const page = await browser.newPage({ viewport: { width: 1280, height: 800 } });
// what a pointer, the keyboard or the script can turn on counts as used: the state is dropped before the match
const still = s => s.replace(/::[\w-]+(\([^)]*\))?/g, '').replace(/:(hover|focus-visible|focus-within|focus|active|disabled|checked|indeterminate|popover-open|placeholder-shown)\b/g, '')
  .replace(/\[(aria-(selected|pressed|checked|invalid|expanded|disabled|current)|open|disabled|data-active|data-level|data-how|data-state|data-theme)[^\]]*\]/g, '').replace(/:(not|is|where|has)\(\s*\)/g, '').trim() || '*';
const selectors = new Set();
const walk = list => list.forEach(r => { if (r.block) walk(rules(r.body)); else if (!r.prelude.startsWith('@')) split(r.prelude, ',').forEach(s => selectors.add(s)); });
walk(all);
const pairs = [...selectors].map(s => [s, still(s)]);
const used = new Set();
for (const c of [...components, { name: 'Cover' }]) {
  await page.setContent(read(join(out, `components/${c.name}/preview.html`)).replace(/<script>[\s\S]*?<\/script>/, ''));
  if (c.name === 'Cover') continue; // it brings its own rules
  await page.addScriptTag({ content: js });
  for (const s of await page.evaluate(p => p.filter(([, q]) => { try { return document.querySelector(q); } catch { return false; } }).map(([s]) => s), pairs)) used.add(s);
}
// states that no preview shows but that belong to a component on show
const STATES = /^(\.btn|\.badge|\.pill\.(running|done|failed|queued|cancelled|pending|processing)|\.toast|\.menu|\.dialog|dialog\.sheet|\.banner|\.skeleton|\.progress|\.switch|label\.|:root (\.check|\.radio|\.switch)|\.talia-(hold|opt|pill|n\b)|svg\.i|\.chat-view #send\.stop|\.link|\.sr-only)/;
const keep = s => used.has(s) || STATES.test(s);
const prune = list => list.flatMap(r => {
  if (r.prelude === ':root' || /^:root\[data-theme=dark\]$/.test(r.prelude) || /prefers-color-scheme/.test(r.prelude) || /^@font-face/.test(r.prelude)) return []; // tokens.css
  if (r.block) { const inner = prune(rules(r.body)); return inner.length ? [{ ...r, inner }] : []; }
  if (r.prelude.startsWith('@')) return [r];
  const sel = split(r.prelude, ',').filter(keep).filter(s => !/\.tinted/.test(s));
  return sel.length ? [{ ...r, prelude: sel.join(',') }] : [];
});
let kept = prune(all);
const text = list => list.map(r => r.inner ? `${r.prelude}{\n${text(r.inner)}\n}` : `${r.prelude}{${r.body}}`).join('\n');
const bodies = text(kept.filter(r => !r.prelude.startsWith('@keyframes'))), animated = new Set(split(bodies.replace(/[;{}\s,!]/g, ' '), ' '));
kept = kept.filter(r => !r.prelude.startsWith('@keyframes') || animated.has(r.prelude.split(/\s+/)[1]));
// the custom properties these rules read and tokens.css does not declare (motion, sizes of one view), and those they read in turn
const css = text(kept), need = new Set();
const follow = s => { for (const [, n] of s.matchAll(/var\(--([\w-]+)/g)) if (!placed.has(n) && !need.has(n) && props.light.has(n)) { need.add(n); follow(props.light.get(n)); } };
follow(css); follow(read(join(here, 'README.brand.md')));
const vars = m => [...need].filter(n => m.has(n)).map(n => `  --${n}: ${m.get(n)};`).join('\n');
put('components/bundle.css', `/* The rules of web/public/app.css (Talixio ${version}) that these components use. Generated: change app.css, then sync again. */
:root {\n${vars(props.light)}\n}
[data-theme="dark"] {\n${vars(props.dark)}\n}
${css}\n`);

// ---- the check: each preview looks the same with the bundle as with the whole app.css, in both themes ----
let bad = 0;
const shots = process.env.SHOTS; if (shots) mkdirSync(shots, { recursive: true });
// both sides get the real fonts, inline: a page made from a string loads no file
const face = tokens.type.fonts.map(f => `@font-face{font-family:"${f.family}";font-weight:${f.weight};src:url("data:font/woff2;base64,${readFileSync(join(out, f.file)).toString('base64')}")}`).join('');
const full = `<style>${face}${read(join(web, 'app.css')).replace(/@font-face\{[^}]*\}/g, '')}</style>`;
const ours = `<style>${face}${read(join(out, 'tokens.css')).replace(/@font-face \{[^}]*\}/g, '')}\n${read(join(out, 'components/bundle.css'))}</style>`;
const look = () => [...document.body.querySelectorAll('*')].filter(e => !e.closest('svg[hidden],symbol,script,style')).map(e => ['', '::before', '::after'].map(p => { const c = getComputedStyle(e, p); return [...c].filter(k => !k.startsWith('--')).map(k => `${k}:${c.getPropertyValue(k)}`).join(';'); }).join('|'));
for (const c of [...components, { name: 'Cover' }]) for (const theme of ['light', 'dark']) {
  const html = read(join(out, `components/${c.name}/preview.html`)).replace('<html ', `<html data-theme="${theme}" `), tail = c.name === 'Cover' ? null : js, seen = [];
  await page.setViewportSize({ width: c.width || 900, height: 700 });
  for (const style of c.name === 'Cover' ? [ours] : [full, ours]) {
    const errors = []; const on = e => errors.push(e.message); page.on('pageerror', on);
    await page.setContent(html.replace('<head>', `<head>${style}`).replace(/<script>[\s\S]*?<\/script>/, ''));
    if (tail) await page.addScriptTag({ content: tail });
    if (c.script) await page.addScriptTag({ content: c.script });
    await page.addStyleTag({ content: '*,*::before,*::after{animation:none!important;transition:none!important}' });
    await page.evaluate(() => document.fonts.ready.then(() => {}));
    seen.push(await page.evaluate(look));
    page.off('pageerror', on);
    if (errors.length) { bad++; console.log(`FAIL ${c.name} (${theme}): ${errors[0]}`); }
  }
  if (seen[1]) {
    const i = seen[0].findIndex((s, k) => s !== seen[1][k]);
    if (i >= 0) { bad++; const a = seen[0][i].split(';'), b = seen[1][i].split(';'); console.log(`FAIL ${c.name} (${theme}): element ${i} differs from the application: ${a.filter((x, k) => x !== b[k]).slice(0, 3).join(' ; ')} -> ${b.filter((x, k) => x !== a[k]).slice(0, 3).join(' ; ')}`); }
  }
  const h = await page.evaluate(() => Math.ceil(document.body.getBoundingClientRect().height)), wide = await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1);
  if (c.height && h > c.height + 4 && theme === 'light') console.log(`note ${c.name}: ${h} px high, its card says ${c.height}`);
  if (wide && c.name !== 'Cover') { bad++; console.log(`FAIL ${c.name} (${theme}): wider than its frame`); }
  if (shots) await page.screenshot({ path: join(shots, `${c.name}-${theme}.png`), clip: { x: 0, y: 0, width: c.width || (c.name === 'Cover' ? 960 : 900), height: Math.max(h, 40) } });
}
await browser.close();
const size = n => tokens[n].tokens.length;
console.log(`Talixio ${version}: ${size('color')} colours x 2 themes, ${tokens.type.groups.flatMap(g => g.styles).length} text styles, ${components.length} components, bundle.css ${Math.round(read(join(out, 'components/bundle.css')).length / 1024)} kB`);
console.log(bad ? `${bad} problem(s)` : `every preview matches the application, light and dark -> ${out}`);
process.exit(bad ? 1 : 0);
