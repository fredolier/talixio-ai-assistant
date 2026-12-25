// Model & budget: the models that stop, what replaces them (src/Model/ModelUpdates.php).

/** The card above the catalogue; empty when no inventory is set and nothing was replaced. */
async function mbRenderUpdates() {
  const box = $('#mb-updates'); if (!box) return;
  try { mbDrawUpdates(box, await api('api/catalogue/updates')); } catch (e) { box.textContent = e.message; }
}
const mbDay = d => new Date(d + 'T00:00:00').toLocaleDateString(window.LOCALE);

/** What happens to one model, in one sentence. */
function mbUpdateText(i) {
  if (i.by && i.to === null) return i.ends ? t('You kept it. It stops on {date}.', { date: mbDay(i.ends) }) : t('You kept it.');
  if (i.to) return t({ auto: 'Replaced by {to}, equivalent.', you: 'Replaced by {to}, your choice.', stopped: 'It stopped without an answer from you: {to} is used.' }[i.by] || 'Replaced by {to}.', { to: i.to });
  const when = i.ends ? t('It stops on {date}.', { date: mbDay(i.ends) }) : t('It is being retired.');
  if (i.auto && i.from) return when + ' ' + t('It will be replaced by {to} on {date}.', { to: i.suggested, date: mbDay(i.from) });
  return when + ' ' + (i.choices.length ? t('Choose what replaces it.') : t('Nothing equivalent at this provider: choose another model below.'));
}
function mbDrawUpdates(box, v) {
  if (!v.on && !v.items.length) { box.innerHTML = ''; return; }
  const read = v.at ? t('Model inventory read on {date}.', { date: new Date(v.at * 1000).toLocaleDateString(window.LOCALE) }) : t('Model inventory not read yet.');
  box.innerHTML = `<div class="mb-updates">
    ${v.items.map((i, n) => `<div class="mb-update" data-n="${n}"><div><b class="no-i18n">${esc(i.model)}</b> <span class="muted">${esc(mbUpdateText(i))}</span></div>
      <div class="mb-update-act">${i.choices.length ? `<select aria-label="${esc(t('Replace {model} by', { model: i.model }))}">${i.choices.map(c => `<option class="no-i18n" value="${esc(c.model)}"${c.model === (i.to || i.suggested) ? ' selected' : ''}>${esc(c.model + (c.price ? ` (${usdf(c.price.in)} / ${usdf(c.price.out)})` : ''))}</option>`).join('')}</select>
        <button class="btn sm" data-act="use">${esc(t('Use this one'))}</button>` : ''}
      ${i.by && i.to === null ? '' : `<button class="btn sm btn-quiet" data-act="keep">${esc(i.to ? t('Go back to the old one') : t('Keep it'))}</button>`}</div></div>`).join('')}
    <p class="note small muted">${esc(read)} ${v.error ? esc(t('It could not be read last time: {error}', { error: v.error })) : ''} ${v.on ? `<button class="btn sm btn-quiet" data-act="read">${esc(t('Read it now'))}</button>` : ''}</p>
  </div>`;
  box.querySelectorAll('[data-act]').forEach(b => b.onclick = async () => {
    const row = b.closest('.mb-update'), i = row && v.items[+row.dataset.n];
    const body = b.dataset.act === 'read' ? { refresh: true } : { provider: i.provider, model: i.model, to: b.dataset.act === 'use' ? row.querySelector('select').value : null };
    b.disabled = true;
    try { mbDrawUpdates(box, await post('api/catalogue/updates', body)); toast(t('Saved.')); } catch (e) { toast(e.message); b.disabled = false; }
  });
}
