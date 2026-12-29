// Mockups and texts an agent asks you to look at, inside its form (1.311.0).
// A picture is seen full screen, a short text in place, the rest in the reader; for each one « it suits me », or what to change.
// ?v= is its content: the same name sent again keeps its address, and a page left open would show the older picture.
const ASK_ZOOM = [100, 150, 200, 300, 400];
/** The things of one question. n: what makes the names of its choices unique in the page. */
function askShows(shows, n) {
  return shows.map((f, i) => {
    const see = f.look === 'image' ? `<button type="button" class="ask-pic" data-look="${i}" aria-label="${esc(t('Look at {name} full screen', { name: f.name }))}"><img src="api/files/${+f.file}/thumb?v=${esc(f.v)}" alt="" loading="lazy">${icon('maximize')}</button>`
      : f.look === 'text' ? `<div class="ask-text no-i18n" tabindex="0">${md(f.text)}</div>`
      : `<a class="btn" href="#file/${+f.file}">${icon('external-link')}${esc(t('Open in the assistant'))}</a>`;
    const mark = (v, say) => `<label class="ask-o"><input type="radio" name="${esc(n)}-${i}" value="${v}"><span>${esc(say)}</span></label>`;
    return `<div class="ask-one" data-one="${i}"><b class="no-i18n">${esc(f.name)}</b>${see}
      <div class="ask-marks">${mark('ok', t('It suits me'))}${mark('change', t('To change'))}</div>${askSay(t('What to change'), 1, true)}</div>`;
  }).join('');
}
/** A field to write or dictate in. */
function askSay(label, rows, hidden = false) {
  return `<div class="ask-say"${hidden ? ' hidden' : ''}><textarea rows="${rows}" aria-label="${esc(label)}" placeholder="${esc(label)}"></textarea>
    <button class="btn btn-quiet icon ask-mic" type="button" aria-label="${esc(t('Dictate'))}">${icon('mic')}</button></div>`;
}
/** What is said of each: ok is null until one of the two is chosen. */
const askMarks = set => [...set.querySelectorAll('.ask-one')].map(o => {
  const v = o.querySelector('input:checked')?.value;
  return { ok: v ? v === 'ok' : null, text: v === 'change' ? o.querySelector('textarea').value.trim() : '' };
});
const askMarkLeft = m => m.ok === null || (!m.ok && !m.text);
function askShowsWire(set, shows) {
  const ones = [...set.querySelectorAll('.ask-one')];
  const choose = (i, v) => { const r = ones[i].querySelector(`input[value=${v}]`); r.checked = true; r.dispatchEvent(new Event('change', { bubbles: true })); };
  ones.forEach(o => o.addEventListener('change', e => { if (e.target.type === 'radio') o.querySelector('.ask-say').hidden = e.target.value !== 'change'; }));
  set.querySelectorAll('[data-look]').forEach(b => b.onclick = () => askFull(shows, +b.dataset.look, (i, v) => {
    choose(i, v); if (v === 'change') { const ta = ones[i].querySelector('textarea'); ta.focus(); ta.scrollIntoView({ block: 'center' }); }
  }));
}
/** The pictures full screen, one after the other: scrolled with a finger, made larger with the buttons or two quick touches. Without mark, they are only looked at. */
function askFull(shows, at, mark) {
  const pics = shows.map((f, i) => ({ ...f, i })).filter(f => f.look === 'image'); let n = pics.findIndex(f => f.i === at), z = 0;
  const d = document.createElement('dialog'); d.className = 'ask-full'; d.setAttribute('aria-labelledby', 'ask-full-h');
  const btn = (a, ic, label) => `<button type="button" class="btn btn-quiet icon" data-f="${a}" aria-label="${esc(label)}">${icon(ic)}</button>`;
  d.innerHTML = `<header><b id="ask-full-h" class="no-i18n"></b><span class="muted small no-i18n" data-f="n"></span>${btn('out', 'zoom-out', t('Smaller'))}${btn('in', 'zoom-in', t('Larger'))}${btn('close', 'x', t('Close'))}</header>
    <div class="ask-full-pic" tabindex="0"><img alt=""></div>
    <footer>${btn('prev', 'chevron-left', t('Previous'))}${mark ? `<button type="button" class="btn" data-f="change">${esc(t('To change'))}</button><button type="button" class="btn btn-primary" data-f="ok">${esc(t('It suits me'))}</button>` : '<span></span>'}${btn('next', 'chevron-right', t('Next'))}</footer>`;
  const el = a => d.querySelector(`[data-f=${a}]`), img = d.querySelector('img'), box = d.querySelector('.ask-full-pic');
  const size = to => {
    const x = (box.scrollLeft + box.clientWidth / 2) / box.scrollWidth, y = (box.scrollTop + box.clientHeight / 2) / box.scrollHeight;
    z = Math.max(0, Math.min(ASK_ZOOM.length - 1, to)); img.style.width = ASK_ZOOM[z] + '%';
    box.scrollLeft = x * box.scrollWidth - box.clientWidth / 2; box.scrollTop = y * box.scrollHeight - box.clientHeight / 2; // the same spot stays in the middle
    el('out').disabled = !z; el('in').disabled = z === ASK_ZOOM.length - 1;
  };
  const show = to => {
    n = to; const f = pics[n]; img.src = `api/files/${+f.file}/file/${encodeURIComponent(f.name)}?v=${f.v}`; img.alt = f.name;
    d.querySelector('b').textContent = f.name; el('n').textContent = pics.length > 1 ? `${n + 1}/${pics.length}` : '';
    el('prev').disabled = !n; el('next').disabled = n === pics.length - 1; size(0); box.scrollTop = 0;
  };
  img.ondblclick = () => size(z ? 0 : 2);
  const does = { in: () => size(z + 1), out: () => size(z - 1), close: () => d.close(), prev: () => show(n - 1), next: () => show(n + 1),
    ok: () => { mark(pics[n].i, 'ok'); if (n < pics.length - 1) show(n + 1); else d.close(); }, change: () => { const i = pics[n].i; d.close(); mark(i, 'change'); } };
  d.onclick = e => { const a = e.target.closest('button[data-f]')?.dataset.f; if (a) does[a](); };
  d.onclose = () => d.remove();
  if (!mark && pics.length < 2) d.querySelector('footer').hidden = true;
  document.body.append(d); d.showModal(); show(n);
}
/** A picture an agent sent, touched in its conversation (.ab-shot): seen over the page, never instead of it. */
document.addEventListener('click', e => {
  const a = e.target.closest('a.ab-shot'); if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;
  e.preventDefault(); askFull([{ file: a.dataset.file, name: a.dataset.name, v: a.dataset.v, look: 'image' }], 0);
});
