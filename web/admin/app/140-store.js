// The store: what people send for review, and what every assistant of this server can install.
let store = null, storeTab = '';
const KINDS = { app: ['App', 'layout-grid'], role: ['Role', 'bot'], asset: ['Asset', 'image'], connector: ['Connector', 'plug'] };
const kindOf = k => KINDS[k] || KINDS.connector;
const storeItems = () => { const c = store.catalog || {}; return [['app', c.apps], ['connector', c.connectors], ['role', c.roles], ['asset', c.assets]].flatMap(([kind, l]) => (l || []).map(x => ({ ...x, kind }))); };

/** What a submission or a published app holds, to read before deciding: everything escaped, nothing runs here. */
function storeDetails(kind, it) {
  if (!it) return '';
  const folded = (title, html) => `<details class="adm-inside"><summary>${say(title)}</summary>${html}</details>`;
  if (kind === 'asset' && it.mime && it.data) { // show the image, not its base64
    const { data, ...rest } = it;
    return `<img class="adm-asset" src="data:${esc(it.mime)};base64,${data.replace(/[^A-Za-z0-9+/=]/g, '')}" alt="${esc(it.filename || '')}">${folded('Details', `<pre class="adm-out">${esc(JSON.stringify(rest, null, 2))}</pre>`)}`;
  }
  if (kind !== 'app') return folded('Details', `<pre class="adm-out">${esc(JSON.stringify(it, null, 2))}</pre>`);
  const li = (name, more) => `<li>${esc(name)} <span class="muted small">${esc(more)}</span></li>`;
  const src = (it.sources || []).map(x => li(x.name, `${x.type} ${x.url || x.path || [x.server, x.tool].filter(Boolean).join(' → ') || x.folder || ''}`)).join('');
  const conn = Object.entries(it.connectors || {}).map(([n, r]) => li(n, r.github || r.url || t('installed by hand'))).join('');
  return folded('Code, sources and connectors', `${src ? `<h4>${say('Sources')}</h4><ul>${src}</ul>` : ''}${conn ? `<h4>${say('Connectors')}</h4><ul>${conn}</ul>` : ''}<h4>HTML</h4><pre class="adm-out">${esc(it.html)}</pre><h4>Script</h4><pre class="adm-out">${esc(it.script)}</pre>`);
}
function storeCard(x, details, acts, extra = '') {
  const [word, ic] = kindOf(x.kind);
  return `<article class="card adm-item"><div class="card-head"><span class="adm-tile">${x.icon ? `<span class="no-i18n">${esc(x.icon)}</span>` : icon(ic, 'i-lg')}</span><div class="adm-t"><b class="no-i18n">${esc(x.name)}</b><small class="muted">${extra}</small></div><span class="badge-neutral">${say(word)}</span></div>
    ${x.description || x.note ? `<p class="no-i18n">${esc(x.description || x.note)}</p>` : ''}${x.error ? note(`<p>${say('Cannot be published:')} ${esc(x.error)}</p>`) : ''}${details}<div class="adm-acts">${acts}</div></article>`;
}
function storeHtml() {
  const top = head(say('Store'), say('What every assistant here can install. People send theirs, and nothing goes in before you accept it.'));
  if (!store) return top + '<span class="skeleton title"></span>';
  if (store.failed) return top + note(`<p>${esc(store.failed)}</p>`);
  const warn = !store.available ? note(`<p>${say('The store needs this update on the agent: run the update, then come back.')}</p>`) : store.writable === false ? note(`<p>${say('The store volume is not writable by the agent: run install-stack.sh once.')}</p>`) : '';
  const subs = store.submissions || [], wait = subs.filter(x => x.status === 'pending'), done = subs.filter(x => x.status !== 'pending').reverse().slice(0, 30), items = storeItems(), tab = storeTab || (wait.length ? 'wait' : 'items');
  const tabs = [['wait', 'To review', wait.length], ['items', 'In the store', items.length], ['done', 'Decisions', 0]];
  const none = (ic, text) => `<div class="empty"><span class="tile">${icon(ic)}</span><p>${say(text)}</p></div>`;
  const by = x => esc([x.who, x.space, x.at && when(x.at)].filter(Boolean).join(' · '));
  const body = tab === 'wait' ? wait.map(x => storeCard(x, storeDetails(x.kind, x.item), btn(t('Refuse'), 'store-no', { id: x.id }) + (x.item ? btn(t('Accept'), 'store-yes', { id: x.id, cls: 'btn-primary' }) : ''), by(x) + (x.replaces ? ' · ' + say('new version') : ''))).join('') || none('circle-check-big', 'Nothing waits for review.')
    : tab === 'done' ? (done.length ? rows(done.map(x => row({ title: `<span class="no-i18n">${esc(x.name)}</span>`, sub: `<span class="no-i18n">${esc([x.who, x.decided && when(x.decided), x.reason].filter(Boolean).join(' · '))}</span>`, value: pill(x.status === 'approved' ? 'ok' : 'idle', t(x.status === 'approved' ? 'Accepted' : 'Refused')) })).join('')) : none('list', 'Nothing yet.'))
    : `<div class="adm-acts start"><label class="btn small">${icon('upload')}${say('Add an app from a file')}<input type="file" accept=".json,application/json" data-set="store-file" hidden></label>${btn(t('Add a connector'), 'store-connector', { cls: 'small' })}${btn(t('Add the connectors listed in the FAQ'), 'store-faq', { cls: 'small' })}</div>`
      + (items.length ? `<div class="adm-grid">${items.map(x => storeCard(x, storeDetails(x.kind, x.kind === 'app' ? x.package : x), btn(t('Remove'), 'store-remove', { id: x.id, cls: 'small danger' }), esc([`v${x.version || 1}`, x.by?.who, x.at && when(x.at)].filter(Boolean).join(' · ')))).join('')}</div>` : none('layout-grid', 'The store is empty.'));
  return `${top}${warn}<div class="tabs" role="tablist">${tabs.map(([k, label, n]) => `<button class="tab" type="button" role="tab" aria-selected="${tab === k}" data-act="store-tab" data-id="${k}">${say(label)}${n ? ` <span class="muted">${n}</span>` : ''}</button>`).join('')}</div>${body}`;
}
async function loadStore() { try { store = await api('api/store'); } catch (e) { store = { failed: e.message }; } }
PAGES.store = { html: storeHtml, async open() { await loadStore(); draw(); } };
ACTS['store-tab'] = async tab => { storeTab = tab; };

async function decide(id, approve) {
  const v = await ask(t(approve ? 'Publish to the store' : 'Refuse'), { fields: [{ id: 'note', label: say(approve ? 'A word for the person (optional)' : 'Why (the person sees it)') }], ok: t(approve ? 'Accept' : 'Refuse'), danger: !approve });
  if (v) { await api('api/store/decide', { id, approve, note: v.note }); toast(t(approve ? 'Published.' : 'Refused.')); await loadStore(); }
}
ACTS['store-yes'] = id => decide(id, true);
ACTS['store-no'] = id => decide(id, false);
ACTS['store-remove'] = async id => {
  if (await ask(t('Remove from the store'), { danger: true, ok: t('Remove'), html: `<p>${say('Assistants that installed it keep their copy.')}</p>` })) { await api('api/store/remove', { id }); await loadStore(); }
};
SETS['store-file'] = async (_, value, el) => {
  const f = el.files[0]; if (!f) return;
  let data; try { data = JSON.parse(await f.text()); } catch { throw new Error(t('This is not a Talixio app (.talixio-app.json).')); }
  await api('api/store/add', { kind: 'app', data }); toast(t('Published.')); await loadStore();
};
ACTS['store-faq'] = async () => { const r = await api('api/store/add-faq', {}); toast(t('{n} connector(s) added.', { n: r.added })); await loadStore(); };
ACTS['store-connector'] = async () => {
  const v = await ask(t('Add a connector'), { ok: t('Publish'), html: `<p class="muted small">${say('From a GitHub repository, or an https address (header names only: each person fills in their own values).')}</p>`,
    fields: [{ id: 'name', label: say('Name'), attrs: ' required' }, { id: 'description', label: say('What it does') }, { id: 'src', label: say('GitHub repository or https address'), placeholder: 'https://', attrs: ' required' }, { id: 'headers', label: say('Header names (comma-separated, optional)'), placeholder: 'Authorization' }] });
  if (!v) return;
  const data = { name: v.name, description: v.description, headers: v.headers.split(/[\s,]+/).filter(Boolean), [/^https:\/\/(www\.)?github\.com\//i.test(v.src) ? 'github' : 'url']: v.src };
  await api('api/store/add', { kind: 'connector', data }); toast(t('Published.')); await loadStore();
};
