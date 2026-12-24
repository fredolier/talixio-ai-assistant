// The optional services: what each does, what it costs, and one switch.
const picked = {}; // a model chosen on the page and not applied yet
function servicesHtml() {
  const list = state.server.optional, m = state.server.memory_mb || {}, d = state.server.disk, j = state.job, off = busyJob() ? ' disabled' : '';
  const top = head(say('Services'), say('What this server does by itself for every assistant. It downloads, starts and connects everything.'));
  if (!list) return top + note(`<p>${say('The services need this update on the agent: run the update, then come back.')}</p>`);
  return top + (m.MemTotal ? `<p class="muted small">${say('Free on this server now: {m} of memory, {d} of disk.', { m: mb(m.MemAvailable), d: d ? mb(Math.round(d.free_gb * 1e9 / 1048576)) : '?' })}</p>` : '')
    + (recent(j) && JOB_PAGE[j.kind] === 'services' ? jobHtml(j) : '') + list.map(x => serviceCard(x, off)).join('');
}
function serviceCard(x, off) {
  const bad = x.on && !['ready', 'running'].includes(x.state), sel = picked[x.id] || x.model, id = `data-id="${esc(x.id)}"`;
  const cost = [x.memory_mb ? t('memory: up to {n}, all the time', { n: mb(x.memory_mb) }) : t('memory: only while it works'), t('disk: {n}', { n: mb(x.disk_mb) }) + (x.downloaded && !x.on ? ` (${t('already downloaded')})` : '')].join(' · ');
  const have = x.id === 'ollama' ? (state.server.ollama_models || []).map(o => o.name + (o.size ? ` (${o.size})` : '')) : [];
  return `<article class="card adm-svc"><div class="card-head"><div class="adm-t"><h3>${say(x.name)}</h3><small class="muted no-i18n">${esc(x.by)}</small></div>${bad ? pill('bad', t('stopped')) : ''}
      <input type="checkbox" role="switch" data-set="service" ${id} aria-label="${say(x.name)}"${x.on ? ' checked' : ''}${off}></div>
    <p>${say(x.what)}</p><p class="muted small">${esc(cost)}</p>
    ${x.choices ? `<div class="adm-pick"><select data-set="model" ${id} aria-label="${say('Model')}"${off}>${options(x.choices.map(c => [c.id, c.label]), sel)}</select>
      ${x.on && sel !== x.model ? btn(t('Use this model'), 'service-on', { id: x.id, cls: 'small btn-primary', off: !!off }) : ''}${x.on && x.id === 'ollama' && sel !== x.model ? btn(t('Only download it'), 'pull', { id: x.id, cls: 'small', off: !!off }) : ''}</div>` : ''}
    ${have.length ? `<p class="muted small">${say('Downloaded: {list}. People can pick any of them in their Settings.', { list: have.join(', ') })}</p>` : ''}
    ${bad ? btn(t('Start it again'), 'service-on', { id: x.id, cls: 'btn-primary', off: !!off }) : ''}</article>`;
}
PAGES.services = { html: servicesHtml };
SETS.model = async (id, model) => { picked[id] = model; };
SETS.service = async (id, on) => { if (!await turn(id, on)) $('#page').drawn = null; };
ACTS['service-on'] = id => turn(id, true);
ACTS.pull = id => api('api/pull-model', { model: picked[id] || state.server.optional.find(x => x.id === id).model });

const WITHOUT = {
  ollama: 'Assistants search by words only, or with the online service each person chose in their Settings.', whisper: 'Recordings then need an online service (each person\'s Settings). In a Confidential space, they are no longer transcribed.',
  voice: 'Talia then speaks with the voice of the phone or computer.', collabora: 'Files stay as they are, but can no longer be edited in the browser. Close open documents first.', models: 'Forecasts then use the simpler built-in method.',
};
/** Says what it costs or what stops, then asks the agent. False when it was not confirmed. */
async function turn(id, on) {
  const x = state.server.optional.find(s => s.id === id), m = state.server.memory_mb || {}, d = state.server.disk, name = t(x.name);
  const model = picked[id] || x.model || '', choice = x.choices?.find(c => c.id === model), notes = [], fields = [];
  if (on) {
    notes.push(`<p>${say('The server downloads what it needs ({n} at most) and starts it. You can close this page meanwhile.', { n: mb(x.disk_mb) })}</p>`);
    const free = m.MemAvailable || 0, need = x.on ? 0 : x.memory_mb;
    if (need && free < need + 512) notes.push(note(`<p>${say('Memory is short: {free} free for {need} needed. The server may slow down, or stop an assistant. Turn another service off first, or add memory.', { free: mb(free), need: mb(need) })}</p>`));
    if (!x.downloaded && d && d.free_gb * 953 < x.disk_mb + 2048) notes.push(note(`<p>${say('The disk is short: what nothing uses is removed first, and the service is refused if that is not enough.')}</p>`));
    const low = choice?.person_mb ? state.instances.filter(p => p.memory_mb < choice.person_mb) : [];
    if (low.length) fields.push({ id: 'raise', type: 'checkbox', value: true, label: say('Give {n} of memory to {who}: this model needs it while it transcribes', { n: mb(choice.person_mb), who: low.map(nameOf).join(', ') }) });
  } else {
    notes.push(`<p>${say(WITHOUT[id])}</p>`);
    if (id !== 'ollama') fields.push({ id: 'delete', type: 'checkbox', value: false, label: say('Also free the disk ({n}). It is downloaded again if you turn the service back on.', { n: mb(x.disk_mb) }) });
  }
  notes.push(`<p class="muted small">${say('Each assistant restarts for a few seconds: an answer being written is interrupted.')}</p>`);
  const v = await ask(t(on ? (x.on ? 'Apply to {name}?' : 'Turn on {name}?') : 'Turn off {name}?', { name }), { ok: t(on ? (x.on ? 'Apply' : 'Turn on') : 'Turn off'), fields, html: notes.join('') });
  if (!v) return false;
  await api('api/service', { id, on, model, ...v }); delete picked[id];
  return true;
}
