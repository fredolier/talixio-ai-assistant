// The manager's page, second part: what is decided for the whole firm (rules, its own AI, its account for the French law sites).

// ---- what the firm decides (1.257.0, docs/design/house-rules.md) ----
// The same requests as for the people, confirmed by the same code (collAsk). The server applies them, and never loosens what it or
// the contract decided. A key goes one way: it is never shown again.
Object.assign(COLL_ANSWERS, {
  rules: { ok: 'The rules are changed. Each assistant restarts for a few seconds.' }, ai: { ok: 'The AI of your firm is changed. Each assistant restarts for a few seconds.' }, law: { ok: 'The French law account is changed. Each assistant restarts for a few seconds.' },
});
Object.assign(COLL_DO, {
  rules: ['The rules for everyone', 'They apply to every assistant of your firm, yours included. Turned off again, everything comes back as it was.', 'Save'],
  ai: ['The AI of your firm', 'Everyone uses it, nobody sees the key, and nobody can use another one. You pay your provider directly.', 'Save'],
  law: ['Your French law account', 'Légifrance gives access with an application made on PISTE (piste.gouv.fr), the State\'s site. One account is enough for the whole firm.', 'Save'],
});
const HOUSE_LISTS = { names: 'Which ones, separated by commas', sites: 'Addresses, separated by commas' };
function collHouse(d) {
  const box = $('#coll-house'), h = d.house; box.hidden = !h; if (!h) return;
  const all = h.catalog.filter(r => r.id in h.rules || r.id in h.above), busy = k => d.waiting.some(w => w.do === k);
  const ai = h.ai.pack || h.ai.name, line = (k, title, hint, value, open = true) => `<li><button class="acct-row" type="button" data-coll="${k}"${d.code && open && !busy(k) ? '' : ' disabled'}>${icon({ rules: 'lock', ai: 'bot', law: 'text-quote' }[k])}`
    + `<span class="acct-t"><b>${esc(t(title))}</b><small>${esc(hint)}</small></span><span class="acct-v no-i18n">${esc(busy(k) ? t('in progress…') : value)}</span>${icon(open ? 'chevron-right' : 'lock', 'acct-go')}</button></li>`;
  box.innerHTML = `<h3>${esc(t('Decided for everyone'))}</h3><ul class="acct-rows card">`
    + line('rules', 'Rules', all.map(r => t(r.name)).join(' · ') || t('Each person decides for themselves'), all.length ? String(all.length) : t('None'))
    + line('ai', 'AI', h.ai.open ? t('Bring the account of your firm, or leave the one provided') : t('Provided with your contract'), ai || t('Each their own'), h.ai.open)
    + line('law', 'French law', t('To search Légifrance'), t(h.law.from ? 'In place' : 'Not set up')) + '</ul>';
}
/** The dialog's fields for one of these requests, '' for the others. A rule the server or the contract set shows, ticked and closed. */
function houseFields(kind) {
  const h = COLL.d.house, field = (id, label, input, help = '') => `<div class="field"><label for="${id}">${esc(t(label))}</label>${input}${help}</div>`;
  if (kind === 'rules') return h.catalog.map(r => {
    const above = r.id in h.above, on = above || r.id in h.rules, list = (r.kind !== 'switch' && (h.rules[r.id] || (above && h.above[r.id]))) || [];
    return `<label class="check"><input type="checkbox" data-rule="${r.id}"${on ? ' checked' : ''}${above ? ' disabled' : ''}> <span><b>${esc(t(r.name))}</b><br><small class="muted">${esc(t(above ? 'Set by your contract or your server.' : r.about))}</small></span></label>`
      + (r.kind === 'switch' ? '' : `<input class="house-names no-i18n" data-list="${r.id}" type="text" value="${esc(list.join(', '))}" placeholder="${esc(t(HOUSE_LISTS[r.kind]))}" aria-label="${esc(`${t(r.name)} : ${t(HOUSE_LISTS[r.kind])}`)}"${above && r.kind === 'names' ? ' disabled' : ''}>`);
  }).join('');
  if (kind === 'ai') return field('house-prov', 'Provider', `<select id="house-prov"><option value="">${esc(t(h.ai.from === 'firm' ? 'None: remove the one there' : 'None'))}</option>${h.providers.map(p => `<option class="no-i18n" value="${esc(p.id)}"${p.id === h.ai.provider ? ' selected' : ''}>${esc(p.name + (p.country ? ` (${t(p.country)})` : ''))}</option>`).join('')}</select>`)
    + `<div id="house-ai-more">${field('house-key', 'API key', `<input id="house-key" type="password" autocomplete="off" spellcheck="false">`, `<p class="muted small"><a id="house-keys" target="_blank" rel="noopener">${esc(t('Get a key'))}</a></p>`)}
      <div id="house-url-row">${field('house-url', 'Address', `<input id="house-url" type="url" value="${esc(h.ai.url)}" placeholder="https://…/v1" spellcheck="false">`)}</div></div>`;
  if (kind === 'law') return field('house-id', 'Client ID', `<input id="house-id" type="text" autocomplete="off" spellcheck="false" value="${esc(h.law.id)}">`) + field('house-secret', 'Client secret', `<input id="house-secret" type="password" autocomplete="off">`);
  return '';
}
function houseProvider() {
  const p = COLL.d.house.providers.find(x => x.id === $('#house-prov').value);
  $('#house-ai-more').hidden = !p; if (!p) return;
  $('#house-keys').href = p.keys; $('#house-url-row').hidden = !p.url;
}
/** What the dialog's fields say, as the server reads it. */
function houseValue(kind) {
  const v = id => $('#' + id).value.trim(), box = $('#coll-value');
  if (kind === 'rules') return Object.fromEntries([...box.querySelectorAll('[data-rule]')].filter(c => c.checked && (!c.disabled || c.dataset.rule in COLL.d.house.rules)).map(c => {
    const list = box.querySelector(`[data-list="${c.dataset.rule}"]`); return [c.dataset.rule, list ? list.value.split(/[\s,;]+/).filter(Boolean) : true]; }));
  if (kind === 'ai') return v('house-prov') ? { provider: v('house-prov'), key: v('house-key'), url: $('#house-url-row').hidden ? '' : v('house-url') } : {};
  return kind === 'law' ? { id: v('house-id'), secret: v('house-secret') } : null;
}
function houseOpen(kind) {
  $('#coll-value').innerHTML = houseFields(kind);
  if (kind === 'ai') { $('#house-prov').onchange = houseProvider; houseProvider(); }
}
$('#coll-house').onclick = e => { const b = e.target.closest('[data-coll]'); if (b) collAsk(b.dataset.coll); };
// ---- end of what the firm decides ----
