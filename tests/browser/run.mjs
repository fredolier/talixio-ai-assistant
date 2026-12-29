// Browser tests of the web app: a real Chromium drives the page against a local server with the "echo" model.
// Run: node tests/browser/run.mjs   (needs Playwright; prints the share of app.js the run executed)
import { mkdirSync, mkdtempSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';
import net from 'node:net';
import { cleared, startWeb, testServer } from './server.mjs';

const require = createRequire(import.meta.url);
let chromium;
try { ({ chromium } = require('playwright')); } catch {
  // 1.72.8: the CI asks for the browser suite (TALIXIO_REQUIRE_BROWSER=1): there, a missing Playwright is a failure, not a skip
  if (process.env.TALIXIO_REQUIRE_BROWSER === '1') { console.log('FAIL browser tests: Playwright is not installed'); process.exit(1); }
  console.log('SKIP browser tests: Playwright is not installed'); process.exit(0);
}

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const data = mkdtempSync(join(tmpdir(), 'talixio-browser-'));
mkdirSync(join(data, 'store')); // the server's shared store, as on a server run from the admin page
const port = await new Promise(r => { const s = net.createServer().listen(0, () => { const p = s.address().port; s.close(() => r(p)); }); });
// 1.72.24: the requests in PHP at any moment, one file each (src/Web/InFlight.php), for flows that report a slow answer
process.env.TALIXIO_TEST_INFLIGHT = join(data, 'inflight'); mkdirSync(process.env.TALIXIO_TEST_INFLIGHT, { recursive: true });
const server = startWeb(root, port, data, { ...process.env, TALIXIO_DATA_DIR: data, TALIXIO_PROVIDER: 'echo', TALIXIO_WEB_PASSWORD: 'pw', TALIXIO_NOTIFY: 'none', TALIXIO_STORE: join(data, 'store') });
const base = `http://127.0.0.1:${port}`;
if (testServer !== 'php') console.log(`web server: ${testServer}`);
// 1.88.0 (D15b): one interface; TALIXIO_TEST_UI (old or next, 1.74.0-1.87.0) is gone with Classic.
// readiness: a plain TCP connect (a fetch() here intermittently crashed Node's HTTP parser against php -S)
for (let i = 0; i < 200; i++) { // php -S starts in milliseconds, FrankenPHP in about a second
  if (await new Promise(r => { const c = net.connect(port, '127.0.0.1', () => { c.destroy(); r(true); }); c.on('error', () => r(false)); })) break;
  await new Promise(r => setTimeout(r, 100));
}

let failed = 0, passed = 0;
const errors = [];
export const check = (name, ok, detail = '') => { if (ok) passed++; else { failed++; console.log(`FAIL ${name}${detail ? '  -> ' + detail : ''}`); } };

const browser = await chromium.launch(process.env.PLAYWRIGHT_BROWSERS_PATH ? {} : { executablePath: '/opt/pw-browsers/chromium' });
const page = await browser.newPage({ viewport: { width: 1280, height: 860 } });
page.on('pageerror', e => errors.push(`${location()}: ${e.message}`));
page.on('console', m => { if (m.type() === 'error' && !/Failed to load resource|pictures\.invalid/.test(m.text())) errors.push(`${location()}: ${m.text()}`); });
const location = () => { try { return new URL(page.url()).hash || '/'; } catch { return '?'; } };
await page.coverage.startJSCoverage({ resetOnNavigation: false });

const ctx = { browser, page, base, check, errors, root, data };
// palette (redesign D4) runs last: its « New note » adds a note to the library, which the flows must not see
const suites = ['smoke', 'design', 'shell', 'files', 'csv', 'reading1270', 'explorer', 'explorer193', 'mdedit1226', 'mdengine1227', 'mdpage1228', 'autosave1229', 'pictures1230', 'propose1232', 'oneeditor1233', 'pdf', 'pdf195', 'office196', 'docedit198', 'assist1105', 'fs1106', 'coedit199', 'references1260', 'signin1992', 'signin1100', 'devices1102', 'passkeys1108', 'signinmail1249', 'account1256', 'admin1253', 'talia1115', 'talia1116', 'talia1123', 'talia1132', 'cards1126', 'gestures1129', 'quotas1130', 'indicators1139', 'wake1164', 'voice1166', 'talia1167', 'get1219', 'presence1220', 'turns1222', 'decisions1223', 'lists1224', 'wide1225', 'comfort1235', 'home1236', 'projects1279', 'steer1301', 'morning1302', 'gaps1305', 'alone1315', 'automations1280', 'trade1244', 'simple1247', 'phone1255', 'clients1294', 'speedcheck', 'dash1238', 'answer1238', 'plain1308', 'form1310', 'look1311', 'see1316', 'guests', 'team1208', 'agents1325', 'place1325', 'agent1326', 'developments1264', 'teamupdate1268', 'repositories1273', 'tokens1277', 'signins1303', 'sessions1274', 'sources1278', 'tasks', 'chat', 'apps', 'mail', 'assistant', 'automations', 'colleagues1248', 'house1257', 'commons1259', 'rules1284', 'merges1286', 'inbox', 'pilotage', 'a11y', 'flows', 'palette'];
try {
  // SUITES=files,explorer runs only those (a quick loop while working; the full run is the one that counts)
  for (const s of suites.filter(s => !process.env.SUITES || process.env.SUITES.split(',').includes(s))) {
    if (s === 'flows') { await page.goto(base + '/#chat'); await page.waitForSelector('#shell:not([hidden])', { timeout: 10000 }); }
    await (await import(`./${s}.mjs`)).default(ctx);
  }
} catch (e) { failed++; console.log('FAIL ' + (e.stack || e)); }

check('no error in the page or its console', errors.length === 0, errors.slice(0, 5).join(' | '));
const cov = (await page.coverage.stopJSCoverage()).filter(c => /\/app\.js/.test(c.url));
for (const c of cov) {
  const src = c.source || ''; const used = new Uint8Array(src.length);
  // V8 block coverage: ranges are nested, the innermost wins (count 0 = not run)
  for (const f of c.functions) for (const r of f.ranges) used.fill(r.count > 0 ? 1 : 0, r.startOffset, r.endOffset);
  const lines = src.split('\n'), missed = []; let off = 0, run = 0, all = 0;
  lines.forEach((l, n) => { if (l.trim() && !l.trim().startsWith('//')) { all++; if (used.subarray(off, off + l.length).some((v, i) => v && l[i] !== ' ')) run++; else missed.push(n + 1); } off += l.length + 1; });
  // MISSED=<file> lists the lines no test ran, to see what to cover next
  if (process.env.MISSED) writeFileSync(process.env.MISSED, missed.join('\n'));
  console.log(`app.js: ${run}/${all} lines run (${(100 * run / all).toFixed(1)}%)`);
}
await browser.close(); await cleared([server], data);
console.log(failed ? `${failed} FAILED, ${passed} passed` : `all passed (${passed})`);
process.exit(failed ? 1 : 0);
