// Settings → Speed: how fast this server is, measured on its own data, and the figures to copy.

// ---- Speed ----
// The server measures itself once after each update (SpeedCheck, api/speed); « Measure now » does it again. The page adds
// what only it knows: the time of an empty request, and how long the app took to open here.
const SP = { d: null, net: null };
const spMs = v => v == null ? '' : v >= 1000 ? (v / 1000).toLocaleString(LOCALE, { maximumFractionDigits: 1 }) + ' s' : (v < 10 ? v.toLocaleString(LOCALE, { maximumFractionDigits: 1 }) : Math.round(v)) + ' ms';
/** The rows of the server, then the two of this device. */
function spRows() {
  const own = SP.net == null ? [] : [{ label: t('An empty request from this device'), ms: SP.net, before: null, state: SP.net > 1000 ? 'bad' : SP.net > 300 ? 'slow' : 'ok' }];
  const nav = performance.getEntriesByType('navigation')[0];
  if (nav?.domContentLoadedEventEnd) own.push({ label: t('The app opened on this device'), ms: nav.domContentLoadedEventEnd, before: null, state: nav.domContentLoadedEventEnd > 5000 ? 'bad' : nav.domContentLoadedEventEnd > 2500 ? 'slow' : 'ok' });
  return [...(SP.d?.rows || []), ...own];
}
const SP_STATE = { ok: 'Fast', slow: 'Slow', bad: 'Too slow' };
function spRender() {
  const d = SP.d, rows = d ? spRows() : [], late = rows.filter(r => r.state !== 'ok').length;
  $('#speed-say').textContent = !d ? t('Not measured yet. It takes a few seconds and calls no paid model.')
    : [t('Version {v}, measured {when}.', { v: d.version, when: new Date(d.ts * 1000).toLocaleString(LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) }),
      late ? pN('1 point is slow.', '{n} points are slow.', late) : t('Nothing is slow.'),
      d.preparing ? t('The database is still being prepared after the update: measure again in a few minutes.') : ''].filter(Boolean).join(' ');
  $('#speed-rows').hidden = $('#speed-copy').hidden = !d;
  if (!d) return;
  $('#speed-rows').innerHTML = `<thead><tr><th scope="col">${esc(t('What is measured'))}</th><th scope="col">${esc(t('Measured'))}</th><th scope="col">${esc(d.before ? t('Before ({v})', { v: d.before.version }) : t('Before'))}</th><th scope="col"><span class="sr-only">${esc(t('Verdict'))}</span></th></tr></thead>
    <tbody>${rows.map(r => `<tr><th scope="row">${esc(r.label)}</th><td>${esc(spMs(r.ms))}</td><td class="muted">${esc(spMs(r.before) || '–')}</td><td><span class="speed-state ${r.state}">${esc(t(SP_STATE[r.state]))}</span></td></tr>`).join('')}</tbody>`;
}
$('#speed-open').onclick = async () => {
  const box = $('#speed'); box.hidden = !box.hidden; $('#speed-open').setAttribute('aria-expanded', String(!box.hidden));
  if (box.hidden) return;
  try { SP.d = (await api('api/speed')).speed; spRender(); } catch (e) { toast(e.message); }
};
$('#speed-open').setAttribute('aria-expanded', 'false');
$('#speed-run').onclick = async () => {
  const b = $('#speed-run'); b.disabled = true; $('#speed-say').textContent = t('Measuring…');
  try {
    SP.d = (await post('api/speed')).speed;
    const t0 = performance.now(); await api('api/speed'); SP.net = performance.now() - t0;
  } catch (e) { toast(e.message); }
  b.disabled = false; spRender();
};
$('#speed-copy').onclick = () => copyText([`Talixio ${SP.d.version}, ${new Date(SP.d.ts * 1000).toISOString().slice(0, 16)}Z, ${t('database: {mb} MB', { mb: SP.d.mb })}`,
  ...spRows().map(r => `- ${r.label}: ${spMs(r.ms)}${r.before != null ? ` (${t('Before ({v})', { v: SP.d.before.version })}: ${spMs(r.before)})` : ''}`)].join('\n'));
