// 1.106.0: full screen gives the screen to the document, for every type of file, on a computer and on a phone (as the
// Collabora editor did in 1.103.0): the actions, the path, the masked data and the versions go; one thin bar stays, with
// the name, the assistant, the way out and the close button. On a phone the file tabs and the status bar go too.
import { idle } from './flows.mjs';

const j = (page, path, body) => page.evaluate(async ([path, body]) => (await fetch(path, { method: 'POST',
  headers: { 'X-Talixio': '1', 'Content-Type': 'application/json' }, body: JSON.stringify(body) })).json(), [path, body]);

export default async ({ page, check }) => {
  await page.setViewportSize({ width: 1280, height: 860 });
  const md = (await j(page, 'api/library/note', { folder: '/FS 1106', name: 'Plan.md', content: '# Plan\n\n## One\n\n' + 'Text lorem ipsum. '.repeat(400) + '\n\n## Two\n\nEnd.\n' })).file?.id;
  const html = (await j(page, 'api/library/note', { folder: '/FS 1106', name: 'Atelier.html', content: '<h1>Atelier</h1><p>' + 'Texte '.repeat(400) + '</p>' })).file?.id;
  await page.evaluate(() => loadLibrary()); await idle(page);
  const look = sel => page.evaluate(sel => {
    const v = document.querySelector('#viewer'), shown = q => { const e = document.querySelector(q); return !!e && !!e.offsetParent && e.getBoundingClientRect().height > 0; };
    const doc = document.querySelector(sel)?.getBoundingClientRect(), head = document.querySelector('#viewer .viewer-head').getBoundingClientRect();
    return { full: v.classList.contains('full'), h: innerHeight, doc: doc && Math.round(doc.height), head: Math.round(head.height), exit: shown('#viewer-fs'),
      pressed: document.querySelector('#viewer-fs').getAttribute('aria-pressed'), name: shown('#viewer-name'),
      hidden: ['.viewer-actions', '#viewer-path', '#viewer-pii', '#viewer-versions'].filter(shown), tabs: shown('#viewer-tabs'), status: shown('#viewer-status') };
  }, sel);
  for (const [w, h, label] of [[1280, 860, 'computer'], [412, 915, 'phone']]) {
    await page.setViewportSize({ width: w, height: h });
    for (const [id, sel, what] of [[html, '#viewer-frame', 'an HTML file'], [md, '#viewer-body [data-pane=view]', 'a Markdown file, read'], [md, '#viewer-edit-box', 'a Markdown file, edited']]) {
      await page.evaluate(i => openFile(i), id); await idle(page); await page.waitForSelector('#viewer:not([hidden])');
      if (what.endsWith('edited')) { await page.click('#viewer-body .tabs [data-tab=edit]'); await idle(page); }
      if (!(await page.evaluate(() => document.querySelector('#viewer').classList.contains('full')))) { await page.click('#viewer-fs'); await idle(page); }
      const s = await look(sel);
      check(`fs 1106 (${label}): ${what} in full screen takes most of the screen`, s.full && s.doc >= s.h * (label === 'phone' ? 0.75 : 0.7), JSON.stringify(s));
      check(`fs 1106 (${label}): ${what} in full screen keeps one thin bar with the name and the way out`, s.head <= 52 && s.name && s.exit && s.pressed === 'true', JSON.stringify(s));
      check(`fs 1106 (${label}): ${what} in full screen hides the actions, the path, the masked data and the versions`, s.hidden.length === 0, JSON.stringify(s));
      if (what.endsWith('edited')) check(`fs 1106 (${label}): the editor's own full screen button says it leaves, even for a file opened in full screen`,
        await page.getAttribute('#viewer-full', 'aria-pressed') === 'true');
      if (label === 'phone') check(`fs 1106 (phone): ${what} in full screen hides the file tabs and the status bar`, !s.tabs && !s.status, JSON.stringify(s));
    }
    await page.click('#viewer-fs'); await idle(page);
    const out = await look('#viewer-frame');
    check(`fs 1106 (${label}): the bar's button leaves full screen, the actions come back`, !out.full && out.hidden.includes('.viewer-actions'), JSON.stringify(out));
    await page.click('#viewer-close'); await idle(page);
  }
  await page.setViewportSize({ width: 1280, height: 860 });
};
