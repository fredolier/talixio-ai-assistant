// Model & budget: the catalogue's table, the model of each use.

function mbRender() {
  const box = $('#mb-models'); if (!box || !state.mb.cat) return;
  const P = mbProvMap();
  const spaceOpts = state.spaces.filter(s => !s.archived).map(s => `<option class="no-i18n" value="${s.id}"${String(state.mb.scope) === String(s.id) ? ' selected' : ''}>${esc(s.id ? s.name : t('General'))}</option>`).join('');
  const provOpts = state.mb.cat.providers.map(p => `<option class="no-i18n" value="${esc(p.id)}"${state.mb.fprov === p.id ? ' selected' : ''}>${esc(p.name)}${p.connected ? '' : ' (' + t('not connected') + ')'}</option>`).join('');
  const upd = state.mb.cat.updated ? new Date(state.mb.cat.updated * 1000).toLocaleDateString(window.LOCALE) : '';
  box.innerHTML = `
    <div class="scopebar">
      <span class="muted small">${esc(t('Routing'))}</span>
      <select id="mb-scope" aria-label="${esc(t('Settings for'))}"><option value="global"${state.mb.scope === 'global' ? ' selected' : ''}>${esc(t('Global default (all spaces)'))}</option>
        <optgroup label="${esc(t('Override for a space'))}">${spaceOpts}</optgroup></select>
      <span class="muted small">${esc(state.mb.scope === 'global' ? t('Applied everywhere, unless a space overrides it.') : t('Inherited usages follow the global default; overridden ones are specific to this space.'))}</span>
      <button class="btn sm" id="mb-refresh" style="margin-left:auto">↻ ${esc(t('Refresh now'))}</button>
    </div>
    <div id="mb-updates"></div>
    <div class="usages" id="mb-usages"></div>
    <div id="mb-strip"></div>
    <div class="filters">
      <input type="search" id="mb-q" aria-label="${esc(t('Search a model…'))}" placeholder="${esc(t('Search a model…'))}" value="${esc(state.mb.q)}">
      <select id="mb-ftype" aria-label="${esc(t('Kind of model'))}">
        <option value="">${esc(t('All types'))}</option>
        <option value="LLM"${state.mb.ftype === 'LLM' ? ' selected' : ''}>${esc(t('LLM (text)'))}</option>
        <option value="Vision"${state.mb.ftype === 'Vision' ? ' selected' : ''}>${esc(t('LLM vision'))}</option>
        <option value="Voice"${state.mb.ftype === 'Voice' ? ' selected' : ''}>${esc(t('Voice'))}</option>
        <option value="Image"${state.mb.ftype === 'Image' ? ' selected' : ''}>${esc(t('Text → image'))}</option>
        <option value="Embedding"${state.mb.ftype === 'Embedding' ? ' selected' : ''}>${esc(t('Embeddings'))}</option>
        <option value="Forecast"${state.mb.ftype === 'Forecast' ? ' selected' : ''}>${esc(t('Forecast'))}</option>
        <option value="Decision"${state.mb.ftype === 'Decision' ? ' selected' : ''}>${esc(t('Decisions'))}</option>
      </select>
      <select id="mb-fprov" aria-label="${esc(t('Provider'))}"><option value="">${esc(t('All providers'))}</option>${provOpts}</select>
      <select id="mb-ftl" aria-label="${esc(t('Tier'))}">
        <option value="0">${esc(t('All trust levels'))}</option>
        <option value="3"${state.mb.ftl === 3 ? ' selected' : ''}>${esc(t('Level ≥ 3 (pro)'))}</option>
        <option value="4"${state.mb.ftl === 4 ? ' selected' : ''}>${esc(t('Level ≥ 4 (no retention)'))}</option>
        <option value="5"${state.mb.ftl === 5 ? ' selected' : ''}>${esc(t('Level ≥ 5 (sovereign / local)'))}</option>
      </select>
      <label class="mb-lock ${state.mb.avail ? 'on' : 'off'}" id="mb-avail"><input type="checkbox" id="mb-avail-cb"${state.mb.avail ? ' checked' : ''}> ${esc(t('Available'))}</label>
      <label class="mb-lock ${state.mb.lock ? 'on' : 'off'}" id="mb-lock"><input type="checkbox" id="mb-lock-cb"${state.mb.lock ? ' checked' : ''}${state.eu?.locked ? ` disabled title="${esc(t('Set by your administrator'))}"` : ''}> 🔒 ${esc(t('Europe lock (GDPR)'))}</label>
    </div>
    <p class="note small muted">${esc(state.mb.cat.source === 'live' && upd
      ? t('Catalogue updated {d} — from connected providers + a seed.', { d: upd })
      : t('Base catalogue — connect a provider and click “Refresh now” to fold in its full model list.'))}</p>
    <div class="tscroll"><table class="mb-table"><thead><tr>
      <th data-sort="name">${esc(t('Model'))}</th><th data-sort="type">${esc(t('Type'))}</th>
      <th data-sort="rank" class="num">${esc(t('Rank'))}</th><th data-sort="tl">${esc(t('Trust'))}</th>
      <th data-sort="pin" class="num">${esc(t('Input'))}</th><th data-sort="pout" class="num">${esc(t('Output'))}</th>
      <th data-sort="pmsg" class="num">${esc(t('≈ / message'))}</th><th>${esc(t('Assign to…'))}</th>
    </tr></thead><tbody id="mb-rows"></tbody></table></div>
    <div class="legend small muted">
      <span><b>${esc(t('Rank'))}</b> ${esc(t('1 (basic) → 10 (flagship)'))}</span>
      <span><b>${esc(t('Trust'))}</b> <span class="tl tl1">1</span> ${esc(t('consumer (China)'))} · <span class="tl tl2">2</span> ${esc(t('free/public'))} · <span class="tl tl3">3</span> ${esc(t('pro'))} · <span class="tl tl4">4</span> ${esc(t('no retention'))} · <span class="tl tl5">5</span> ${esc(t('sovereign (GDPR)'))} · <span class="tl tlL">${esc(t('loc'))}</span> ${esc(t('local'))}</span>
    </div>
    <p class="note small muted">${esc(t('Prices in $ per million tokens (voice: $/min, image: $/image, embeddings: $/Mtok). Indicative — check with the provider. “≈ / message”: ~20,000 tokens read + 1,000 written. “~” marks an estimated price.'))}</p>`;
  mbRenderUpdates(); mbRenderUsages(); mbRenderRows();
  $('#mb-scope').onchange = async e => { state.mb.scope = e.target.value === 'global' ? 'global' : +e.target.value; state.mb.routing = await mbFetchRouting(); mbRender(); };
  $('#mb-q').oninput = e => { state.mb.q = e.target.value; mbRenderRows(); };
  $('#mb-ftype').onchange = e => { state.mb.ftype = e.target.value; mbRenderRows(); };
  $('#mb-fprov').onchange = e => { state.mb.fprov = e.target.value; mbRenderRows(); };
  $('#mb-ftl').onchange = e => { state.mb.ftl = +e.target.value; mbRenderRows(); };
  $('#mb-avail-cb').onchange = e => { state.mb.avail = e.target.checked; $('#mb-avail').classList.toggle('on', state.mb.avail); $('#mb-avail').classList.toggle('off', !state.mb.avail); mbRenderRows(); };
  $('#mb-lock-cb').onchange = mbToggleLock;
  box.querySelectorAll('thead th[data-sort]').forEach(th => th.onclick = () => {
    const k = th.dataset.sort; state.mb.sort.dir = state.mb.sort.key === k ? -state.mb.sort.dir : (k === 'name' || k === 'type' ? 1 : -1); state.mb.sort.key = k; mbRenderRows();
  });
  $('#mb-refresh').onclick = async e => {
    const btn = e.currentTarget, old = btn.textContent; btn.disabled = true; btn.textContent = t('Refreshing…');
    try {
      state.mb.cat = await post('api/catalogue/refresh', {});
      $('#mb-prov-c').textContent = state.mb.cat.providers.length;
      mbRender(); toast(t('Catalogue refreshed.'));
    } catch (err) { toast(err.message); btn.disabled = false; btn.textContent = old; }
  };
}
function mbRenderUsages() {
  const box = $('#mb-usages'); if (!box) return; const P = mbProvMap(), global = state.mb.scope === 'global';
  box.innerHTML = MB_USAGES.map(u => {
    const e = mbEff(u.id);
    const prov = e.routed ? state.mb.cat.providers.find(x => x.id === e.provider) : null;
    const flag = prov ? prov.flag : '';
    const em = state.mb.emb;
    const name = MB_SET_USAGES[u.id] ? (mbSetOn(u.id) ? (u.id === 'forecast' ? (mbSetVal('TALIXIO_FORECAST_MODEL') === 'chronos-2' ? 'Chronos-2' : 'TimesFM') : (mbSetVal('TALIXIO_DECISION_MODEL') || t('server default'))) : (u.id === 'forecast' ? t('Built-in method') : t('Off')))
      : e.routed ? (e.model || t('provider default'))
      : u.id === 'embedding' ? (em && em.backend !== 'off' ? em.model : t('Off')) : t('Default');
    const tag = global || MB_SET_USAGES[u.id] ? '' : u.id === 'embedding' ? `<span class="utag inh">${esc(t('global'))}</span>` : (e.overridden ? `<span class="utag ovr">${esc(t('overridden'))}</span>` : `<span class="utag inh">${esc(t('inherited'))}</span>`);
    const reset = ((!global && e.overridden) || (global && u.id === 'embedding' && e.routed)) ? `<button class="ureset" data-reset="${u.id}">↺ ${esc(t('back to default'))}</button>` : '';
    return `<div class="ucard${!global && !e.overridden ? ' inh' : ''}${state.mb.sel === u.id ? ' sel' : ''}" data-u="${u.id}">
      <div class="uhead"><span class="ut">${esc(t(u.label))}</span>${tag}</div>
      <div class="um"><span class="flag">${flag}</span><span class="nm no-i18n">${esc(name)}</span></div>
      <div class="usub muted small">${prov ? `<span class="no-i18n">${esc(prov.name)}</span> · <span class="tl ${mbTlClass(prov.tl)}">${esc(mbTlText(prov.tl))}</span>` : esc(MB_SET_USAGES[u.id] ? t('address set below') : u.id === 'embedding' ? t('set in Settings → Search by meaning') : t('main settings or the space account'))}</div>
      ${reset}</div>`;
  }).join('');
  box.querySelectorAll('.ureset').forEach(b => b.onclick = async e => {
    e.stopPropagation(); const u = b.dataset.reset;
    const body = { usage: u, clear: true }; if (state.mb.scope !== 'global') body.space = state.mb.scope;
    state.mb.routing = await post('api/routing', body); mbRenderUsages(); mbRenderRows();
    toast(t('“{u}”: back to the global default', { u: t(MB_USAGES.find(x => x.id === u).label) }));
  });
  box.querySelectorAll('.ucard').forEach(c => c.onclick = () => {
    const u = c.dataset.u; state.mb.sel = state.mb.sel === u ? '' : u;
    state.mb.ftype = state.mb.sel ? (u === 'voice' ? 'Voice' : u === 'embedding' ? 'Embedding' : u === 'forecast' ? 'Forecast' : u === 'decision' ? 'Decision' : u === 'vision' ? '' : 'LLM') : '';
    const sel = $('#mb-ftype'); if (sel) sel.value = state.mb.ftype;
    mbRenderUsages(); mbRenderRows();
  });
  mbRenderStrip();
}
/** What a selected Voice / Images / Embeddings card still needs hand-set: the settings that are not a model. */
const mbSetField = key => state.mb.setv[key] || { key, value: '', default: '' };
const mbSetVal = key => { const f = mbSetField(key); return f.value !== '' ? f.value : (f.default ?? ''); };
function mbRenderStrip() {
  const box = $('#mb-strip'); if (!box) return;
  const u = state.mb.sel, em = state.mb.emb;
  if (!['voice', 'vision', 'embedding', 'forecast', 'decision'].includes(u)) { box.innerHTML = ''; return; }
  const set = key => ` data-set="${key}"`;
  let h = '';
  if (u === 'voice') {
    h = `<h4>${esc(t('Voice · transcription and meetings'))}</h4>
      <p class="muted small">${esc(t('The model is chosen in the table below (the V button). What remains here are settings that are not a model:'))}</p>
      <div class="mb-strip-grid">
        <label>${esc(t('Tier for meeting summaries'))}<select${set('TALIXIO_MEETING_TIER')}>${['standard', 'deep', 'fast'].map(o => `<option value="${o}"${mbSetVal('TALIXIO_MEETING_TIER') === o ? ' selected' : ''}>${esc(t(o))}</option>`).join('')}</select></label>
        <label>${esc(t('Longer than this (seconds) = a meeting'))}<input type="number" min="0"${set('TALIXIO_VOICE_NOTE_MAX_SECONDS')} value="${esc(mbSetVal('TALIXIO_VOICE_NOTE_MAX_SECONDS'))}"></label>
      </div>
      <p class="muted small">${esc(t('“Whisper (local)” runs whisper.cpp on this server: the audio never leaves it. With no model chosen, the assistant picks one itself: whisper.cpp if it is installed, else Gemini.'))}</p>`;
  } else if (u === 'forecast' || u === 'decision') {
    const sec = k => { const f = mbSetField(k); return f.set ? f.hint || '••••' : ''; };
    h = u === 'forecast'
      ? `<h4>${esc(t('Forecast · next values of a series of figures'))}</h4>
      <p class="muted small">${esc(t('The assistant forecasts as soon as you give it figures. TimesFM (Google) and Chronos-2 (Amazon) are open time-series models that run on this server (install with --with-models). Until an address is set, a simple built-in method answers and says so.'))}</p>
      <div class="mb-strip-grid">
        <label>${esc(t('TimesFM service address'))}<input type="url"${set('TALIXIO_FORECAST_URL')} placeholder="${MB_TIMESFM_URL}" value="${esc(mbSetField('TALIXIO_FORECAST_URL').value)}"></label>
        <div>${mbSetOn('forecast') ? `<button class="btn sm btn-quiet" type="button" data-act="setoff" data-key="TALIXIO_FORECAST_URL">${esc(t('Use the built-in method'))}</button>` : `<button class="btn sm" type="button" data-act="seturl" data-key="TALIXIO_FORECAST_URL" data-url="${MB_TIMESFM_URL}">${esc(t('Use the TimesFM service of this stack'))}</button>`}</div>
      </div>`
      : `<h4>${esc(t('Decisions · choices and scores with probabilities'))}</h4>
      <p class="muted small">${esc(t('A model that answers typed questions (choice, score, yes/no) with probabilities, through POST /v1/systemone: Jev (TypeSafe’s cloud — your text goes there), or your own Kev / Rizzo Flow server. Nothing is sent until an address is set.'))}</p>
      <div class="mb-strip-grid">
        <label>${esc(t('Decision model address'))}<input type="url"${set('TALIXIO_DECISION_URL')} placeholder="https://" value="${esc(mbSetField('TALIXIO_DECISION_URL').value)}"></label>
        <label>${esc(t('Decision model key'))}<input type="password" autocomplete="off"${set('TALIXIO_DECISION_KEY')} placeholder="${esc(sec('TALIXIO_DECISION_KEY') || t('none'))}"></label>
        <label>${esc(t('Decision model name'))}<input type="text"${set('TALIXIO_DECISION_MODEL')} placeholder="kev-latest" value="${esc(mbSetField('TALIXIO_DECISION_MODEL').value)}"></label>
        <div>${mbSetOn('decision') ? `<button class="btn sm btn-quiet" type="button" data-act="setoff" data-key="TALIXIO_DECISION_URL">${esc(t('Turn off decisions'))}</button>` : ''}</div>
      </div>`;
  } else if (u === 'vision') {
    const on = mbSetVal('TALIXIO_VISION_INDEX') !== '0';
    h = `<h4>${esc(t('Images · reading photos and scanned PDFs'))}</h4>
      <p class="muted small">${esc(t('The model is chosen in the table below (the I button, for models that can read an image). Until you choose one, the fast model does it.'))}</p>
      <p class="small">${esc(on ? t('Reading images and scanned PDFs is on.') : t('Reading images and scanned PDFs is off.'))} <a href="#" data-goto="library" data-tab="documents">${esc(t('Change it in Settings → Library → Documents'))}</a></p>`;
  } else {
    const ix = em?.index;
    h = `<h4>${esc(t('Embeddings · search by meaning'))}</h4>
      <p class="muted small">${esc(t('The model is chosen in the table below (the E button); changing it re-indexes the memory in the background. What remains here:'))}</p>
      <div class="mb-strip-grid">
        <label>${esc(t('Vector size'))}<input type="number" min="0"${set('TALIXIO_EMBEDDINGS_DIMS')} placeholder="${esc(t('automatic'))}" value="${esc(mbSetField('TALIXIO_EMBEDDINGS_DIMS').value)}"></label>
        <div class="mb-strip-idx"><span class="small">${esc(ix ? t('Index: {done} of {total} passages', { done: ix.done, total: ix.total }) : '')}</span>
          <button class="btn sm" type="button" data-act="measure"${em && em.backend === 'off' ? ' disabled' : ''}>${esc(t('Measure on this server'))}</button> <span class="muted small" data-out></span></div>
        ${em && em.backend !== 'off' ? `<button class="btn sm btn-quiet" type="button" data-act="off">${esc(t('Turn off search by meaning'))}</button>` : `<span class="muted small">${esc(t('Search by meaning is off: search by words only. Choose a model in the table to turn it on.'))}</span>`}
      </div>
      <p class="muted small">${esc(t('Empty = automatic (512 for models built for it: faster search, nearly the same quality). 0 = full size.'))}</p>
      ${em && !em.routed ? `<p class="muted small">${esc(t('Search by meaning is currently set in Settings; choosing a model in the table replaces that choice.'))}</p>` : ''}
      ${em && em.ollama && !em.ollama.up ? `<p class="muted small">${esc(t('Ollama is not running on this server: the local models are unavailable.'))}</p>` : ''}`;
  }
  box.innerHTML = `<div class="mb-strip">${h}</div>`;
  box.querySelectorAll('[data-set]').forEach(el => el.onchange = async () => {
    const key = el.dataset.set;
    try {
      const r = await post('api/settings', { changes: { [key]: el.value } });
      for (const g of (r.groups || [])) for (const f of g.fields) state.mb.setv[f.key] = f;
      if (MB_SET_USAGES.forecast === key || MB_SET_USAGES.decision === key || key === 'TALIXIO_DECISION_MODEL') { mbRenderUsages(); mbRenderRows(); }
      if (key === 'TALIXIO_EMBEDDINGS_DIMS') state.mb.emb = await api('api/meaning').catch(() => state.mb.emb);
      toast(t('Saved.'));
    } catch (e) { toast(e.message); }
  });
  box.querySelector('[data-goto]')?.addEventListener('click', e => { e.preventDefault(); showSection(e.currentTarget.dataset.goto); if (e.currentTarget.dataset.tab) sectionTabs(e.currentTarget.dataset.goto, e.currentTarget.dataset.tab); });
  box.querySelectorAll('[data-act=setoff],[data-act=seturl]').forEach(b => b.onclick = async () => {
    try { await mbSaveSetting(b.dataset.key, b.dataset.act === 'seturl' ? b.dataset.url : ''); mbRenderUsages(); mbRenderRows(); toast(t('Saved.')); } catch (e) { toast(e.message); }
  });
  box.querySelector('[data-act=off]')?.addEventListener('click', async () => {
    try {
      await post('api/meaning/choose', { preset: 'off' });
      state.mb.routing = await mbFetchRouting(); state.mb.emb = await api('api/meaning').catch(() => state.mb.emb);
      mbRenderUsages(); mbRenderRows(); toast(t('Search by meaning is off.'));
    } catch (e) { toast(e.message); }
  });
  box.querySelector('[data-act=measure]')?.addEventListener('click', async e => {
    const b = e.currentTarget, out = box.querySelector('[data-out]'); b.disabled = true; out.textContent = t('Measuring…');
    try { const r = await post('api/meaning/measure'); out.textContent = t('A search takes about {ms} ms ({n} vectors, {e}).', { ms: r.search_ms, n: r.vectors, e: r.engine }); }
    catch (err) { out.textContent = err.message; }
    b.disabled = false;
  });
}
function mbRenderRows() {
  const tb = $('#mb-rows'); if (!tb) return; const P = mbProvMap();
  const rows = mbVisible();
  tb.innerHTML = rows.map(m => {
    const p = P[m.prov], conn = mbConnected(m, p), blocked = state.mb.lock && !mbCompliant(p);
    const usable = mbUsable(m);
    const btns = MB_USAGES.map(u => {
      let why = '';
      if (u.id === 'embedding' && state.mb.scope !== 'global') why = t('Embeddings are shared by every space: set them in the global default');
      else if (u.id === 'embedding' && m.via === 'local' && state.mb.emb && !state.mb.emb.ollama?.up) why = t('Ollama is not running on this server');
      const ok = usable.includes(u.id) && !blocked && conn && !why;
      const on = mbRowOn(u.id, m);
      return `<button data-m="${esc(mbId(m))}" data-prov="${esc(m.prov)}" data-u="${u.id}" class="${on ? 'on' : ''}"${ok ? '' : ' disabled'} title="${esc(why || t(u.label))}">${esc(mbLetter(u))}</button>`;
    }).join('');
    const cell = conn ? `<div class="assign">${btns}</div>`
      : `<button class="btn sm btn-primary" data-connect="${esc(m.prov)}">${esc(t('Connect'))}</button>`;
    const est = m.est ? '<span class="mb-est" title="' + esc(t('Estimated price')) + '">~</span>' : '';
    return `<tr class="${blocked ? 'blocked' : ''} ${conn ? '' : 'offrow'}">
      <td><div class="mname"><span class="flag">${p.flag}</span><span class="no-i18n">${esc(m.name)}${m.deprecated ? ' <span class="mb-dep" title="' + esc(m.ends ? t('It stops on {date}.', { date: mbDay(m.ends) }) : t('Being retired')) + '">⚠</span>' : ''}<div class="prov muted small no-i18n">${esc(p.name)}${conn ? '' : ' · ' + t('not connected')}</div></span></div></td>
      <td><span class="ty ${m.type.toLowerCase()}"><span class="g"></span>${esc(t(m.type === 'LLM' ? 'LLM' : m.type === 'Vision' ? 'Vision' : m.type === 'Voice' ? 'Voice' : m.type === 'Image' ? 'Image' : m.type === 'Forecast' ? 'Forecast' : m.type === 'Decision' ? 'Decisions' : 'Embeddings'))}</span></td>
      <td class="num"><span class="rank"><span class="rbar"><i style="width:${m.rank * 10}%"></i></span><span class="rnum no-i18n">${m.rank}</span></span></td>
      <td><span class="tl ${mbTlClass(p.tl)}" title="${esc(t(p.kind))}">${esc(mbTlText(p.tl))}</span></td>
      <td class="num no-i18n">${est}${esc(mbMoney(m.pin))}</td>
      <td class="num no-i18n">${esc(mbMoney(m.pout))}</td>
      <td class="num no-i18n">${est}${esc(mbMsg(m))}</td>
      <td>${cell}</td></tr>`;
  }).join('') || `<tr><td colspan="8" class="muted" style="padding:16px">${esc(t('No model matches. Widen the filters, or untick “Available” to see the whole catalogue.'))}</td></tr>`;
  tb.querySelectorAll('.assign button:not(:disabled)').forEach(b => b.onclick = () => mbAssign(b.dataset.u, b.dataset.m, b.dataset.prov));
  tb.querySelectorAll('[data-connect]').forEach(b => b.onclick = () => {
    state.mb.tab = 'providers'; mbApplyTab();
    const card = $(`.mb-pcard[data-pid="${CSS.escape(b.dataset.connect)}"]`) || $('#mb-pgrid');
    card?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    card?.querySelector('[data-popen]')?.click();
  });
}
/** Assign a model to a usage: route it through the first credential source of the model's provider. */
async function mbSaveSetting(key, value) {
  const r = await post('api/settings', { changes: { [key]: value } });
  for (const g of (r.groups || [])) for (const f of g.fields) state.mb.setv[f.key] = f;
}
async function mbAssign(usage, model, prov) {
  if (MB_SET_USAGES[usage]) { // Forecast / Decisions: settings, not routing
    const m = state.mb.cat.models.find(x => mbId(x) === model && x.prov === prov);
    try {
      if (usage === 'forecast') { await mbSaveSetting('TALIXIO_FORECAST_MODEL', mbId(m || {})); if (!mbSetOn('forecast')) await mbSaveSetting('TALIXIO_FORECAST_URL', MB_TIMESFM_URL); toast(t('Forecast → {m}. The address can be changed below.', { m: m?.name || model })); }
      else {
        await mbSaveSetting('TALIXIO_DECISION_MODEL', mbDecisionModel(m || {}));
        if (m?.prov === 'typesafe' && !mbSetOn('decision')) await mbSaveSetting('TALIXIO_DECISION_URL', 'https://api.typesafe.ai');
        toast(mbSetOn('decision') ? t('Decisions → {m}.', { m: m?.name || model }) : t('Now give the address of the decision server below.')); }
    } catch (e) { toast(e.message); return; }
    state.mb.sel = usage; state.mb.ftype = usage === 'forecast' ? 'Forecast' : 'Decision';
    const sel = $('#mb-ftype'); if (sel) sel.value = state.mb.ftype;
    mbRenderUsages(); mbRenderRows(); return;
  }
  const p = mbProvMap()[prov], m = state.mb.cat.models.find(x => mbId(x) === model && x.prov === prov), src = mbSource(m || {}, p);
  if (!src) { toast(t('Connect this provider first.')); return; }
  const body = { usage, account: src.account, model }; if (state.mb.scope !== 'global') body.space = state.mb.scope;
  if ((usage === 'voice' || usage === 'embedding') && m?.via) body.via = m.via; // how a transcription or embedding model is reached
  try {
    state.mb.routing = await post('api/routing', body);
    if (usage === 'embedding') state.mb.emb = await api('api/meaning').catch(() => state.mb.emb);
    mbRenderUsages(); mbRenderRows();
    if (usage === 'embedding') { toast(t('Search by meaning → {m}. The memory is re-indexed in the background.', { m: model })); return; }
    const where = state.mb.scope === 'global' ? t('global default') : t('space {n}', { n: (state.spaces.find(s => s.id === +state.mb.scope)?.name || state.mb.scope) });
    toast(t('“{u}” → {m} · {w}', { u: t(MB_USAGES.find(u => u.id === usage).label), m: model, w: where }));
  } catch (e) { toast(e.message); }
}
/** The Europe (GDPR) lock: the real server-side lock (nothing leaves Europe, enforced at runtime) *and* a trust
 *  floor of 5 that filters out non-compliant models and force-swaps any non-compliant current selection. */
async function mbToggleLock(e) {
  state.mb.lock = e.target.checked;
  $('#mb-lock').classList.toggle('on', state.mb.lock); $('#mb-lock').classList.toggle('off', !state.mb.lock);
  try { showEu(await post('api/sovereign/lock', { only: state.mb.lock })); } catch (err) { toast(err.message); }
  if (!state.mb.lock) { state.mb.ftl = 0; $('#mb-ftl').value = '0'; mbRenderRows(); return; }
  state.mb.ftl = 5; $('#mb-ftl').value = '5';
  const P = mbProvMap(), swaps = [], failed = [];
  for (const u of MB_USAGES) {
    const eff = mbEff(u.id); if (!eff.routed || !eff.model) continue;
    const cur = state.mb.cat.models.find(m => mbId(m) === eff.model); if (!cur) continue;
    if (mbCompliant(P[cur.prov])) continue;
    const repl = mbBestCompliant(u.id); if (!repl) continue;
    if (u.id === 'embedding' && state.mb.scope !== 'global') continue; // shared by every space: swapped from the global default
    const src = mbSource(repl, P[repl.prov]); const body = { usage: u.id, account: src.account, model: mbId(repl) };
    if ((u.id === 'voice' || u.id === 'embedding') && repl.via) body.via = repl.via;
    if (state.mb.scope !== 'global') body.space = state.mb.scope;
    // S3 (Q25): a swap the server refused is said, not dropped (the toast said « already compliant » with none done)
    try { state.mb.routing = await post('api/routing', body); swaps.push(`${t(u.label)} → ${repl.name}`); } catch (e) { failed.push(`${t(u.label)}: ${e.message}`); }
  }
  mbRenderUsages(); mbRenderRows();
  if (failed.length) toast(t('Europe lock · not swapped: {s}', { s: failed.join(' · ') }));
  else toast(swaps.length ? t('Europe lock · swapped: {s}', { s: swaps.join(' · ') }) : t('Europe lock on — selections already compliant'));
}

$('#doctor-run').onclick = async () => {
  const b = $('#doctor-run'); b.disabled = true; b.textContent = 'Checking…';
  const ul = $('#doctor'); ul.hidden = false; ul.innerHTML = '<li class="info">Running checks (this can take a few seconds)…</li>';
  try { const { results } = await post('api/doctor'); ul.innerHTML = results.map(r => r.status === 'eu'
    ? `<li class="eu"><span class="eu-seal">★ ${esc(t('EU · GDPR'))}</span><span>${esc(t('Everything stays in Europe: {provider}, under the GDPR.', { provider: r.provider }))}${r.locked ? ' ' + esc(t('Locked: nothing can be sent outside Europe.')) : ''}</span></li>`
    : `<li class="${r.status}">${esc(r.text)}${r.action === 'clean-dumps' ? ` <button type="button" class="btn sm" data-a="clean-dumps">${esc(t('Delete the crash dumps'))}</button>` : ''}</li>`).join('');
    const cl = ul.querySelector('[data-a="clean-dumps"]');
    if (cl) cl.onclick = async () => {
      cl.disabled = true;
      try { const r = await post('api/doctor/clean-dumps'); cl.closest('li').className = 'ok'; cl.closest('li').textContent = t('{n} crash dump(s) deleted, {mb} MB freed.', { n: r.deleted, mb: r.mb }); }
      catch (e) { cl.disabled = false; toast(e.message); }
    }; }
  catch (e) { ul.innerHTML = `<li class="fail">${esc(e.message)}</li>`; }
  b.disabled = false; b.textContent = 'Run checks';
};
$('#pw-form').onsubmit = async e => {
  e.preventDefault();
  try { await post('api/settings/password', { current: $('#pw-current').value, new: $('#pw-new').value }); $('#pw-state').textContent = 'Password changed. Your other devices will ask for it again.'; $('#pw-current').value = $('#pw-new').value = ''; }
  catch (err) { $('#pw-state').textContent = err.message; }
};
