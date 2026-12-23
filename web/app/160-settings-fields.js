// One setting: its input, its value, its first value.

// ---- settings ----
function fieldInput(f) {
  const id = 'set-' + f.key;
  const eff = f.value !== '' ? f.value : f.default;
  const off = f.locked ? ' disabled' : ''; // set by the administrator (1.72.0)
  if (f.type === 'bool') return `<input id="${id}" type="checkbox" ${eff === '1' ? 'checked' : ''}${off}>`;
  if (f.type === 'select') return `<select id="${id}"${off}>${Object.entries(f.options).map(([v, l]) => `<option value="${esc(v)}" ${v === eff ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>`;
  if (f.type === 'multi') {
    const on = (eff || '').split(',');
    return `<div class="checks" id="${id}">${Object.entries(f.options).map(([v, l]) => `<label><input type="checkbox" value="${esc(v)}" ${on.includes(v) ? 'checked' : ''}> ${esc(l)}</label>`).join('')}</div>`;
  }
  if (f.type === 'routes') { // 1.68.0: a kind of notification per row, a channel per column
    const on = routesOf(eff, f.default), chs = Object.entries(f.options.channels);
    return `<table class="routes" id="${id}"><thead><tr><th></th>${chs.map(([, l]) => `<th>${esc(t(l))}</th>`).join('')}</tr></thead><tbody>${
      Object.entries(f.options.types).map(([ty, l]) => `<tr><th scope="row">${esc(t(l))}</th>${chs.map(([c, cl]) =>
        `<td><input type="checkbox" data-type="${esc(ty)}" value="${esc(c)}" aria-label="${esc(t(l) + ' · ' + t(cl))}" ${(on[ty] || []).includes(c) ? 'checked' : ''}></td>`).join('')}</tr>`).join('')}</tbody></table>`;
  }
  if (f.type === 'sites' && f.locked) return `<input id="${id}" type="hidden" value="${esc(siteList(f.value).join(','))}"><p class="no-i18n">${esc(siteList(f.value).join(', ') || '—')}</p>`;
  if (f.type === 'sites') return `<div class="sites" data-for="${f.key}"><input id="${id}" type="hidden" value="${esc(siteList(f.value).join(','))}">
    <div class="site-add"><input type="text" class="no-i18n" data-site-new autocomplete="off" placeholder="${esc(t('Add a site: lemonde.fr or a full address'))}"><button type="button" class="btn" data-site-add>${esc(t('Add'))}</button></div>
    <p class="err" data-site-err hidden></p>
    <div class="site-bar"><input type="search" class="no-i18n" data-site-find placeholder="${esc(t('Search the list'))}"><span class="muted small" data-site-n></span>
      <button type="button" class="link" data-site-io>${esc(t('Import / export'))}</button></div>
    <div class="site-io" hidden><textarea rows="5" data-site-text spellcheck="false" placeholder="${esc(t('One site per line'))}"></textarea>
      <div class="row"><button type="button" class="btn" data-site-apply>${esc(t('Replace the list with this text'))}</button><button type="button" class="btn" data-site-merge>${esc(t('Add these to the list'))}</button></div></div>
    <div class="site-chips"></div></div>`;
  if (f.type === 'secret') return `<input id="${id}" type="password" autocomplete="new-password" placeholder="${f.set ? 'Set (' + esc(f.hint.trim()) + '). Type to replace.' : 'Not set'}">`;
  return `<input id="${id}" type="${f.type === 'number' ? 'text' : f.type === 'url' ? 'url' : 'text'}" ${f.type === 'number' ? 'inputmode="decimal"' : ''} value="${esc(f.value)}" placeholder="${esc(f.default || '')}"${f.locked ? ' disabled' : ''}>`;
}
/** 'https://www.Lemonde.fr/x', 'lemonde.fr' → 'lemonde.fr' (same rule as Config::siteOf); '' when it is not a web site. */
function siteHost(x) {
  let h = String(x).trim().toLowerCase().replace(/^[a-z][a-z0-9+.-]*:\/\//, '').replace(/[/?#].*$/, '').replace(/^.*@/, '').replace(/:\d+$/, '').replace(/\.$/, '').replace(/^www\./, '');
  return /^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]+$/.test(h) || h === 'localhost' ? h : '';
}
function siteList(v) { return [...new Set(String(v || '').split(/[\s,;]+/).map(siteHost).filter(Boolean))]; }
/** The trusted / blocked sites manager: chips with ✕, add field (full addresses accepted), search, import/export as text. */
function initSites(box) {
  const hid = box.querySelector('input[type=hidden]'), chips = box.querySelector('.site-chips'), err = box.querySelector('[data-site-err]');
  const nw = box.querySelector('[data-site-new]'), find = box.querySelector('[data-site-find]'), io = box.querySelector('.site-io'), txt = box.querySelector('[data-site-text]');
  let list = hid.value ? hid.value.split(',') : [];
  const commit = () => { hid.value = list.join(','); hid.dispatchEvent(new Event('input', { bubbles: true })); draw(); };
  const draw = () => {
    const q = find.value.trim().toLowerCase(), shown = list.filter(s => s.includes(q)).sort();
    chips.innerHTML = shown.map(s => `<span class="site-chip no-i18n">${esc(s)}<button type="button" data-rm="${esc(s)}" aria-label="${esc(t('Remove'))} ${esc(s)}">✕</button></span>`).join('') || `<span class="muted small">${esc(list.length ? t('No site matches.') : t('No site yet.'))}</span>`;
    box.querySelector('[data-site-n]').textContent = list.length ? (q ? `${shown.length} / ${list.length}` : String(list.length)) : '';
    txt.value = [...list].sort().join('\n');
  };
  const add = (raw, merge = true) => {
    const bad = [], ok = [];
    for (const x of String(raw).split(/[\s,;]+/).filter(Boolean)) { const s = siteHost(x); (s ? ok : bad).push(s || x); }
    err.hidden = !bad.length; err.textContent = bad.length ? t('Not a web site address: {x}', { x: bad.slice(0, 3).join(', ') }) : '';
    if (bad.length) return false;
    list = [...new Set([...(merge ? list : []), ...ok])]; commit(); return true;
  };
  box.querySelector('[data-site-add]').onclick = () => { if (add(nw.value)) nw.value = ''; nw.focus(); };
  nw.onkeydown = e => { if (e.key === 'Enter') { e.preventDefault(); box.querySelector('[data-site-add]').click(); } };
  find.oninput = e => { e.stopPropagation(); draw(); };
  nw.oninput = e => { e.stopPropagation(); err.hidden = true; };
  chips.onclick = e => { const b = e.target.closest('[data-rm]'); if (b) { list = list.filter(s => s !== b.dataset.rm); commit(); } };
  box.querySelector('[data-site-io]').onclick = () => { io.hidden = !io.hidden; if (!io.hidden) txt.focus(); };
  box.querySelector('[data-site-apply]').onclick = () => { if (add(txt.value, false)) io.hidden = true; };
  box.querySelector('[data-site-merge]').onclick = () => { if (add(txt.value)) io.hidden = true; };
  txt.oninput = e => e.stopPropagation();
  draw();
}
/** 'approval=webpush;agent=' → {approval: ['webpush'], agent: []}; a type the value does not give takes the default's. */
function routesOf(v, dflt = '') {
  const parse = x => Object.fromEntries(String(x || '').split(';').map(p => p.split('=')).filter(p => p.length === 2 && p[0].trim()).map(([k, c]) => [k.trim(), c.split('+').map(s => s.trim()).filter(Boolean)]));
  return { ...parse(dflt), ...parse(v) };
}
function routesString(f, on) { return Object.keys(f.options.types).map(ty => ty + '=' + Object.keys(f.options.channels).filter(c => (on[ty] || []).includes(c)).join('+')).join(';'); }
function fieldValue(f) {
  const el = document.getElementById('set-' + f.key);
  if (f.type === 'bool') return el.checked ? '1' : '0';
  if (f.type === 'routes') {
    const on = {};
    el.querySelectorAll('input[data-type]').forEach(i => { on[i.dataset.type] ??= []; if (i.checked) on[i.dataset.type].push(i.value); });
    return routesString(f, on);
  }
  if (f.type === 'multi') return [...el.querySelectorAll('input:checked')].map(i => i.value).join(',');
  return el.value.trim();
}
function initialValue(f) {
  const eff = f.value !== '' ? f.value : f.default;
  if (f.type === 'bool') return eff === '1' ? '1' : '0';
  if (f.type === 'multi') return (eff || '').split(',').filter(v => v && (!f.options || Object.prototype.hasOwnProperty.call(f.options, v))).join(','); // 'none' or a value not offered: not a change (audit U12)
  if (f.type === 'secret') return '';
  if (f.type === 'routes') return routesString(f, routesOf(eff, f.default)); // the same table written the same way: not a change
  if (f.type === 'sites') return siteList(f.value).join(',');
  if (f.type === 'select') { // a value the list does not offer (set in the server's environment) shows as the list's choice: not an unsaved change (audit U12)
    const el = document.getElementById('set-' + f.key);
    return el && ![...el.options].some(o => o.value === eff) ? el.value : eff;
  }
  return f.value;
}
/** Settings → Library → Search: which model is in use for search by meaning, the index, and what it costs here.
 *  The model itself is chosen in Model and budget → Models (Embeddings). */
async function loadMeaning(box = $('#meaning')) {
  if (!box) return;
  const m = await api('api/meaning');
  const idx = m.backend !== 'off' && m.index.total ? Math.round(100 * m.index.done / m.index.total) : 100;
  const pull = m.pull && m.pull.state === 'running' ? t('Downloading {model}…', { model: m.pull.model }) : m.pull?.state === 'failed' ? t('Download of {model} failed: {error}', { model: m.pull.model, error: m.pull.error || '' }) : '';
  const ms = m.measure;
  const where = m.backend === 'off' ? '' : m.backend === 'ollama' ? t('on this server') : t('online');
  box.innerHTML = `<b>${esc(t('Search by meaning'))}</b>
    <p class="muted small">${esc(t('Finds documents and past conversations by what they mean, not only their words.'))}</p>
    <p class="small">${m.backend === 'off' ? esc(t('Off: search by words only. Nothing is computed or sent.'))
      : `${esc(t('Model in use:'))} <b class="no-i18n">${esc(m.model)}</b> <span class="pill${m.backend === 'ollama' ? '' : ' out'}">${esc(where)}</span>`}
      <button type="button" class="btn sm" data-a="choose">${esc(t('Choose the model…'))}</button></p>
    ${m.backend !== 'off' ? `<p class="small">${esc(idx < 100 ? t('Index: {done} of {total} passages ready ({pct} %); the rest is done in the background.', { done: nf.format(m.index.done), total: nf.format(m.index.total), pct: idx }) : t('Index: everything is ready ({total} passages).', { total: nf.format(m.index.total) }))}</p>` : ''}
    ${pull ? `<p class="small">${esc(pull)}</p>` : ''}
    <div class="row wrap"><button class="btn small" type="button" data-a="measure" ${m.backend === 'off' ? 'disabled' : ''}>${esc(t('Measure on this server'))}</button>
      <span class="muted small" data-a="out">${ms ? esc(t('A search: {s} ms (question {q} ms + comparing {n} vectors {c} ms, {engine}). Indexing: {p} ms per passage. First call after a pause: {f} ms.', { s: nf.format(ms.search_ms), q: nf.format(ms.query_ms), n: nf.format(ms.vectors), c: nf.format(ms.scan_ms), engine: ms.engine, p: nf.format(ms.passage_ms), f: nf.format(ms.first_ms) })) : ''}</span></div>
    <p class="muted small">${esc(t('Confidential and Secret spaces are only indexed by a model on this server; with an online service they are searched by words.'))} ${esc(t('Comparison engine: {engine}.', { engine: m.engine === 'php' ? t('PHP (slower; sqlite-vec is in the Docker image)') : m.engine }))}</p>`;
  box.querySelector('[data-a=choose]').onclick = () => { // the Embeddings card of the table
    showSection('model');
    setTimeout(() => { if (state.mb.sel !== 'embedding') $('#mb-usages .ucard[data-u="embedding"]')?.click(); }, 250);
  };
  box.querySelector('[data-a=measure]').onclick = async e => {
    const b = e.currentTarget; b.disabled = true; box.querySelector('[data-a=out]').textContent = t('Measuring… (up to a minute if the model has to load)');
    try { await post('api/meaning/measure'); await loadMeaning(box); } catch (err) { box.querySelector('[data-a=out]').textContent = err.message; b.disabled = false; }
  };
  clearTimeout(loadMeaning.t);
  if ((m.pull?.state === 'running' || idx < 100) && box.isConnected) loadMeaning.t = setTimeout(() => { if (box.isConnected && !box.closest('.set-sec')?.hidden) loadMeaning(box).catch(() => {}); }, 5000);
}
