// The settings shared by every assistant: a short list that says how each stands, and one small form per subject.
const EU = { '': 'None (each person sets their own)', ovhcloud: 'OVHcloud AI Endpoints (France)', mistral: 'Mistral AI (France)', scaleway: 'Scaleway (France)', infomaniak: 'Infomaniak (Switzerland)' };
const kept = set => t(set ? 'unchanged' : 'not set');
const RESTARTS = 'Saving restarts every assistant for a few seconds.';
/** id => [title, icon, how it stands (HTML), the form's fields (HTML), what the form sends, a word beside the button] */
const SECTIONS = {
  addresses: ['Addresses', 'globe', s => `<span class="no-i18n">${esc(s.domain || '')}</span>`, s => field('st-domain', 'Domain', `<input id="st-domain" value="${esc(s.domain)}" placeholder="assistant.example.com">`)
    + `<label class="radio"><input type="radio" name="mode" value="path"${s.mode === 'path' ? ' checked' : ''}> <span><b>${say('One address')}</b><br>${say('assistant.example.com/person/: nothing to change in the DNS. Every assistant and this page share one web origin: someone who can run code in their own assistant could reach the others\' sessions.')}</span></label>
      <label class="radio"><input type="radio" name="mode" value="subdomain"${s.mode === 'subdomain' ? ' checked' : ''}> <span><b>${say('Subdomains')}</b> ${pill('ok', t('advised'))}<br>${say('person.assistant.example.com: each is apart. The DNS needs a record *.assistant.example.com pointing to this server; certificates come at the first visit.')}</span></label>
      <p class="muted small">${say('People keep their data; their app must be opened at the new address, and installed again on phones.')}</p>`,
    () => ({ domain: $('#st-domain').value.trim(), mode: document.querySelector('[name=mode]:checked')?.value }), RESTARTS],
  ai: ['AI in Europe', 'shield-check', s => s.eu_provider ? say(EU[s.eu_provider] || s.eu_provider) + (s.eu_only ? ' · ' + say('locked') : '') : say('Each person sets their own'), s => `<p class="muted">${say('One account with a European provider for all the assistants, under the GDPR. Its usage is billed to you. Each person can still choose otherwise, unless you lock it.')}</p>`
    + field('st-eu', 'Provider', `<select id="st-eu">${options(Object.entries(EU), s.eu_provider || '')}</select>`) + field('st-eu-key', 'API key', `<input id="st-eu-key" type="password" autocomplete="off" placeholder="${esc(kept(s.eu_key))}">`)
    + field('st-eu-url', 'Address (optional)', `<input id="st-eu-url" type="url" value="${esc(s.eu_url || '')}" placeholder="https://…/v1">`, say('Infomaniak: from your AI Tools dashboard'))
    + `<label class="switch between"><span>${say('Lock: assistants never send anything to an AI or search service outside Europe')}</span><input id="st-eu-only" type="checkbox" role="switch"${s.eu_only ? ' checked' : ''}></label>
      <div class="fields adm-if">${field('st-eu-mode', 'An address not known to be in Europe', `<select id="st-eu-mode">${options([['enforce', 'Refuse'], ['observe', 'Observe (let them through, list them on each assistant\'s Privacy page)']], s.eu_lock_mode || 'enforce')}</select>`)}
      ${field('st-eu-hosts', 'Allowed addresses', `<input id="st-eu-hosts" class="no-i18n" value="${esc((s.eu_lock_hosts || '').split(',').filter(Boolean).join(', '))}" placeholder="llm.example.eu, models.example.org">`, say('Your own model servers, subdomains included. People cannot change the lock.'))}</div>`,
    () => ({ eu_provider: $('#st-eu').value, eu_url: $('#st-eu-url').value.trim(), eu_only: $('#st-eu-only').checked, eu_lock_mode: $('#st-eu-mode').value, eu_lock_hosts: $('#st-eu-hosts').value.trim(), ...secret('#st-eu-key', 'eu_key') }), RESTARTS],
  inventory: ['Models that stop', 'refresh-cw', s => s.inventory_url ? `<span class="no-i18n">${esc(s.inventory_url.replace('https://', ''))}</span>` : say('Not set up'), s => `<p class="muted">${say('A model inventory (Talixio Cloud Inventory) tells the assistants which models stop, when, and what replaces them. Set here, it is the same for everyone and people cannot change it.')}</p>`
    + field('st-inv-url', 'Address', `<input id="st-inv-url" type="url" value="${esc(s.inventory_url || '')}" placeholder="https://inventory.example.com">`, say('Empty: each person sets their own.'))
    + field('st-inv-key', 'Read-only key', `<input id="st-inv-key" type="password" autocomplete="off" placeholder="${esc(kept(s.inventory_key))}">`, say('Another address needs its own key.'))
    + field('st-inv-ip', 'Private address (optional)', `<input id="st-inv-ip" class="no-i18n" value="${esc(s.inventory_ip || '')}" placeholder="192.0.2.10">`, say('Only when the inventory\'s name does not answer from this server, because both are behind the same public address.')),
    () => ({ inventory_url: $('#st-inv-url').value.trim(), inventory_ip: $('#st-inv-ip').value.trim(), ...secret('#st-inv-key', 'inventory_key') }), RESTARTS],
  mail: ['Emails of the server', 'mail', s => s.mail?.host ? `<span class="no-i18n">${esc(s.mail.from)}</span>` : `<span class="wait">${say('No account: people receive no access link')}</span>`, s => { const m = s.mail || {}; return `<p class="muted">${say('The account this server writes from: the access links and the sign-in codes. No assistant reads it.')}</p>`
    + field('st-mail-host', 'Server', `<input id="st-mail-host" value="${esc(m.host || '')}" placeholder="smtp.example.com" autocomplete="off">`, say('Empty: the server writes to nobody.'))
    + `<div class="adm-two">${field('st-mail-port', 'Port', `<input id="st-mail-port" type="number" min="1" max="65535" value="${esc(m.port || 465)}">`)}${field('st-mail-security', 'Security', `<select id="st-mail-security">${options([['auto', 'Automatic'], ['tls', 'TLS'], ['starttls', 'STARTTLS']], m.security || 'auto')}</select>`)}</div>`
    + field('st-mail-user', 'User name', `<input id="st-mail-user" value="${esc(m.user || '')}" autocomplete="off">`) + field('st-mail-password', 'Password', `<input id="st-mail-password" type="password" autocomplete="new-password" placeholder="${esc(kept(m.password))}">`)
    + field('st-mail-from', 'Sender', `<input id="st-mail-from" value="${esc(m.from || '')}" placeholder="Talixio &lt;assistant@example.com&gt;">`); },
    () => ({ mail: Object.fromEntries(['host', 'port', 'security', 'user', 'password', 'from'].map(k => [k, $('#st-mail-' + k).value.trim()])) }), ''],
  new: ['New assistants', 'user-plus', s => esc(`${mb(s.memory_mb)} · ${t('{n} CPU', { n: num(s.cpus) })}`), s => `<p class="muted">${say('What each new assistant may use of this server. Those that are there do not change.')}</p><div class="adm-two">${field('st-mem', 'Memory (MB)', `<input id="st-mem" type="number" min="256" step="128" value="${esc(s.memory_mb)}">`)}${field('st-cpus', 'CPUs', `<input id="st-cpus" type="number" min="0.25" step="0.25" value="${esc(s.cpus)}">`)}</div>`,
    () => ({ memory_mb: +$('#st-mem').value, cpus: +$('#st-cpus').value }), ''],
  google: ['Google Calendar', 'calendar', s => say(s.google_client_id ? 'Set up' : 'Not set up'), s => `<p class="muted">${say('One Google OAuth client for all the assistants: each person then just presses Connect in their Settings.')}</p>`
    + field('st-gid', 'Client ID', `<input id="st-gid" autocomplete="off" value="${esc(s.google_client_id || '')}">`) + field('st-gsecret', 'Client secret', `<input id="st-gsecret" type="password" autocomplete="off" placeholder="${esc(kept(s.google_client_secret))}">`)
    + (state.instances.length ? `<div class="field"><b>${say('Redirect addresses to authorise at Google')}</b><pre class="adm-out no-i18n">${esc(state.instances.map(p => p.url + 'api/google/callback').join('\n'))}</pre></div>` : ''),
    () => ({ google_client_id: $('#st-gid').value.trim(), ...secret('#st-gsecret', 'google_client_secret') }), RESTARTS],
  incoming: ['Incoming email', 'inbox', s => s.email_authserv ? `<span class="no-i18n">${esc(s.email_authserv)}</span>` : say('Not set up'), s => `<p class="muted">${say('The name your mail server writes first in the Authentication-Results line of a received email. The assistants answer an email only when this line comes from your server. Not needed for Gmail and Microsoft 365.')}</p>`
    + field('st-authserv', 'Mail server name', `<input id="st-authserv" autocomplete="off" value="${esc(s.email_authserv || '')}" placeholder="mx.example.com">`), () => ({ email_authserv: $('#st-authserv').value.trim() }), RESTARTS],
};
const secret = (field, key) => $(field).value ? { [key]: $(field).value.trim() } : {}; // an empty field keeps the one there

PAGES.settings = { html(id) {
  const s = state.settings, x = SECTIONS[id];
  if (!x) return head(say('Settings'), say('What every assistant of this server shares.')) + rows(Object.entries(SECTIONS).map(([k, [title, ic, now]]) => row({ title: say(title), sub: now(s), lead: icon(ic), go: 'settings/' + k })).join('')) + decidedSection()
    + `<div class="adm-only-phone">${rows(NAV[2].pages.slice(1).map(([k, label, ic]) => row({ title: say(label), lead: icon(ic), go: k })).join(''))}</div>`;
  return back('settings', t('Settings')) + head(say(x[0])) + `<form class="card fields adm-form" data-form="settings" data-id="${esc(id)}">${x[3](s)}<div class="adm-save"><button class="btn btn-primary" type="submit">${say('Save')}</button>${x[5] ? `<span class="muted small">${say(x[5])}</span>` : ''}</div></form>`;
} };
FORMS.settings = async f => {
  const r = await api('api/settings', SECTIONS[f.dataset.id][4]());
  toast(t(r.recreated ? 'Saved. The assistants were restarted.' : 'Saved.')); $('#page').drawn = null;
};

// ---- security: who may open this page ----
/** 1.69.5: allowed entries holding a proxy this request came through no longer let in everyone behind it (since 1.68.3). */
const proxyWarning = list => !list?.length ? '' : note(`<p>${say('Warning: {list} is the address of a proxy this request came through. Since version 1.68.3 the page sees the address of the person behind that proxy, so this entry no longer lets in everyone who comes through it. Add the addresses people come from.', { list: list.join(', ') })}</p>`);
PAGES.security = { html() {
  const ips = state.allow_ips || [];
  return head(say('Security'), say('Who may open this administration page. How people sign in to their assistant is on the page of each.'))
    + section('Password of this page', `<form class="card fields adm-form" data-form="password">${field('pw-cur', 'Current password', '<input id="pw-cur" type="password" autocomplete="current-password" required>')}${field('pw-new', 'New password (12 characters or more)', '<input id="pw-new" type="password" autocomplete="new-password" minlength="12" required>')}
      ${field('pw-code', 'Authenticator code', '<input id="pw-code" inputmode="numeric" maxlength="8" autocomplete="one-time-code" required>')}<div class="adm-save"><button class="btn btn-primary" type="submit">${say('Change')}</button></div></form>`)
    + section('Addresses allowed', `<form class="card fields adm-form" data-form="ips"><p class="muted">${say('One per line (IP or range, e.g. 203.0.113.7 or 10.8.0.0/24). Empty: from anywhere, the password and the code still needed.')}</p>
      <textarea id="ips-list" class="no-i18n" rows="${Math.max(3, ips.length + 1)}" aria-label="${say('Addresses allowed')}">${esc(ips.join('\n'))}</textarea>${proxyWarning(state.proxy_entries)}
      <div class="adm-save"><button class="btn" type="submit">${say('Save')}</button><span class="muted small">${say('Your address now: {ip}', { ip: state.my_ip || '?' })}</span></div></form>`);
} };
FORMS.ips = async () => { await api('api/allow-ips', { list: $('#ips-list').value }); toast(t('Saved.')); };
FORMS.password = async () => {
  await api('api/password', { current: $('#pw-cur').value, new: $('#pw-new').value, code: $('#pw-code').value });
  toast(t('Changed: sign in again.')); setTimeout(() => location.reload(), 1500);
};
