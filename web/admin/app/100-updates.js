// Updates: what runs, whether there is something newer, and the nights. Then what was done on this page, by date.
const CHECK_AGAIN = 600000; // the branch is asked again after ten minutes, not at each visit
const UP = { night: null, latest: null, error: '', looking: false, at: 0, branch: '' };
const branch = () => UP.branch || state.server.image?.branch || state.server.git_branch || 'main';

function latestHtml() {
  const r = UP.latest, l = r?.latest || {};
  if (UP.looking) return status('idle', t('Looking for a new version…'));
  if (UP.error) return status('wait', t('Could not check: {e}', { e: UP.error }));
  if (!r) return '';
  const what = l.number ? t('Version {v}', { v: l.number }) : l.sha?.slice(0, 7) || '?', day = l.date ? when(Date.parse(l.date) / 1000) : '';
  return r.new ? status('wait', t('{what} is available ({when}).', { what, when: day })) : status('ok', t('Up to date.'));
}
function updatesHtml() {
  const img = state.server.image || {}, v = state.version?.number || '?', j = state.job, n = UP.night, off = busyJob(), s = state.settings, r = UP.latest;
  const tell = n && `<select data-set="night-tell" aria-label="${say('Tell how it went to')}">${options([...state.instances.map(p => [p.id, nameOf(p)]), ['', t('nobody')]], s.auto_update ? s.auto_update_tell : state.instances[0]?.id || '')}</select>`;
  return head(say('Updates'), say('Version {v}.', { v }) + ' ' + (img.built_at ? say('Installed on {when}.', { when: when(img.built_at) }) : ''))
    + latestHtml() + (r?.new && r.changes ? `<details class="card adm-more" data-key="changes"><summary>${icon('list')}<span>${say('What changes')}</span>${icon('chevron-down', 'chev')}</summary><pre class="adm-out">${esc(r.changes)}</pre></details>` : '')
    + `<div class="adm-acts">${btn(t('Update everyone'), 'update', { cls: r?.new ? 'btn-primary' : '', off })}${btn(t('Check now'), 'check', { off: UP.looking })}</div>`
    + (recent(j) && !(j.kind in JOB_PAGE) ? jobHtml(j) : '')
    + (n ? section('At night', rows(row({ title: say('Install by itself'), sub: say('Between 2 and 5 in the morning, never while a mission is running. If an assistant does not start, it goes back to the version before.'), control: `<input type="checkbox" role="switch" data-set="night"${s.auto_update ? ' checked' : ''}>` })
      + (s.auto_update ? row({ title: say('Tell how it went to'), sub: say('In the morning'), control: tell }) : '')) + (n.last ? `<p class="small ${n.last.ok ? 'muted' : 'bad'}">${n.last.ok ? say('Last night update: {v} installed ({when}).', { v: n.last.to, when: when(n.last.at) }) : say('Last night update: {v} was not installed ({when}). {why}', { v: n.last.to, when: when(n.last.at), why: n.last.why })}</p>` : '')) : '')
    + `<details class="card adm-more" data-key="tech"><summary>${icon('settings')}<span>${say('Technical')}</span>${icon('chevron-down', 'chev')}</summary>
      ${row({ title: say('Branch'), sub: say('Where new versions are read'), control: `<input class="no-i18n" data-set="branch" value="${esc(branch())}" spellcheck="false" autocomplete="off">` })}
      ${row({ title: say('Built from'), value: `<span class="no-i18n">${esc(img.built || '?')}</span>` })}
      <div class="adm-acts">${btn(t('Back to the previous version'), 'rollback', { off: off || !img.previous })}</div></details>`;
}
PAGES.updates = { html: updatesHtml, async open() {
  UP.night = await api('api/night').catch(() => null); draw(); // an older agent has no nights
  if (Date.now() - UP.at > CHECK_AGAIN) await ACTS.check();
} };
ACTS.check = async () => {
  UP.at = Date.now(); UP.looking = true; UP.error = ''; draw();
  try { UP.latest = await api('api/check-update?branch=' + encodeURIComponent(branch())); } catch (e) { UP.error = e.message; }
  UP.looking = false; draw();
};
SETS.branch = async (_, value) => { UP.branch = value.trim(); await ACTS.check(); };
ACTS.update = async () => {
  if (await ask(t('Update everyone?'), { ok: t('Update'), html: `<p>${say('The new version is made (several minutes), then each assistant restarts on it, one by one. If one does not start, it goes back to the version before and the update stops.')}</p>` })) await api('api/update', { branch: branch() });
};
ACTS.rollback = async () => { if (await ask(t('Go back to the previous version?'), { ok: t('Go back') })) await api('api/rollback', {}); };
const saveNight = async d => { await api('api/settings', { auto_update: state.settings.auto_update, auto_update_tell: state.settings.auto_update_tell || state.instances[0]?.id || '', auto_update_tz: Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC', ...d }); toast(t('Saved.')); };
SETS.night = (_, on) => saveNight({ auto_update: on });
SETS['night-tell'] = (_, id) => saveNight({ auto_update_tell: id });

// ---- activity ----
let audit = null, auditAll = false;
const AUDIT_FIRST = 40;
/** The log's own words, said as someone would. What is not here is shown as it was written. */
const DEEDS = {
  'signed in': ['log-out', 'Signed in to this page'], 'sign-in failed': ['shield', 'Wrong password or code'], 'admin set up': ['shield-check', 'This page was set up'], 'admin password changed': ['key-round', 'The password of this page changed'], 'allowed addresses changed': ['shield', 'Addresses allowed on this page changed'],
  'allowed addresses cleared from the server': ['shield', 'Addresses allowed on this page removed, from the server'], 'settings changed': ['settings', 'Settings changed'], 'instance created': ['user-plus', 'Assistant created'], 'person added to a client': ['user-plus', 'Person added to a client'],
  'instance start': ['play', 'Started'], 'instance stop': ['circle-pause', 'Stopped'], 'instance restart': ['refresh-cw', 'Restarted'], 'instance recreate': ['refresh-cw', 'Changes applied'], 'instance suspend': ['circle-pause', 'Access suspended'], 'instance resume': ['play', 'Access reopened'],
  'instance access-link': ['mail', 'Access sent'], 'instance reset-password': ['key-round', 'New password given'], 'instance reset-totp': ['smartphone', 'Lost phone'], 'instance doctor': ['gauge', 'Checked'], 'instance logs': ['file-text', 'Log read'], 'instance backup': ['archive', 'Backed up'], 'instance limits': ['sliders-horizontal', 'Memory and processors changed'],
  'instance links': ['link', 'Sign-in shared between assistants changed'], 'instance offer': ['star', 'Offer changed'], 'instance signin': ['lock', 'Sign-in rules changed'], 'instance rename': ['pencil', 'Name or email changed'], 'instance remove': ['trash', 'Removed'], 'instance sandbox': ['code', 'Programs allowed or not'], 'instance web-server': ['server', 'Web server changed'],
  'instance rules': ['lock', 'Rules changed'], 'rules of a client changed': ['lock', 'Rules of a client changed'], 'AI pack changed': ['bot', 'AI pack changed'], 'AI pack removed': ['bot', 'AI pack removed'],
  'service turned on': ['layers', 'Service turned on'], 'service turned off': ['layers', 'Service turned off'], update: ['download', 'Update started'], rollback: ['undo-2', 'Back to the previous version'], 'pull-model': ['download', 'Model download'], clean: ['trash', 'Disk cleanup'], 'transfer in': ['move-right', 'Copy from another server'],
  'store item approved': ['check', 'Accepted in the store'], 'store item rejected': ['x', 'Refused in the store'], 'store item added': ['plus', 'Added to the store'], 'store item removed': ['trash', 'Removed from the store'], 'store connectors added from the FAQ': ['plug', 'Connectors added to the store'],
};
function activityHtml() {
  const list = auditAll ? audit : audit?.slice(0, AUDIT_FIRST), days = new Map();
  for (const a of list || []) { const d = new Date(a.ts * 1000).toLocaleDateString(LOCALE, { weekday: 'long', day: 'numeric', month: 'long' }); if (!days.has(d)) days.set(d, []); days.get(d).push(a); }
  return head(say('Activity'), say('What was done on this page, and from which address.')) + (!list ? `<span class="skeleton title"></span>` : !list.length ? `<p class="muted">${say('Nothing yet.')}</p>` : '')
    + [...days].map(([d, as]) => `<section class="adm-sec"><header><h3 class="no-i18n">${esc(d)}</h3></header>${rows(as.map(a => { const [ic, words] = DEEDS[a.what] || ['activity', a.what], who = a.name || (a.id ? assistant(a.id)?.name || a.id : '');
      return row({ title: say(words), sub: `<span class="no-i18n">${esc([who, a.ip].filter(Boolean).join(' · '))}</span>`, lead: `<span class="${a.what === 'sign-in failed' ? 'bad' : 'muted'}">${icon(ic)}</span>`, value: esc(new Date(a.ts * 1000).toLocaleTimeString(LOCALE, { hour: '2-digit', minute: '2-digit' })) }); }).join(''))}</section>`).join('')
    + (audit?.length > AUDIT_FIRST && !auditAll ? btn(t('Show older'), 'audit-all') : '');
}
PAGES.activity = { html: activityHtml, async open() { audit = (await api('api/audit')).entries.filter(Boolean); draw(); } };
ACTS['audit-all'] = async () => { auditAll = true; };
