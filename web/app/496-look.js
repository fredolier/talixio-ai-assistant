// The look of one customer (Theme, docs/design/trades.md): theme, colour, logo and the name of their organisation.

const lookOrg = () => document.documentElement.dataset.org || '';
/** What the customer calls their organisation: its name, else the profession's word for it (« My firm »). */
function orgName() { return lookOrg() || t('My organisation'); }

/** The address of the logo the page draws, '' without one. */
const lookLogo = () => getComputedStyle(document.documentElement).getPropertyValue('--logo').match(/url\(["']?(.+?)["']?\)/)?.[1] || '';
/** One theme of the list, drawn with its own papers and letters (app.css, [data-skin]). */
function lookTile(x, now, off) {
  return `<label class="look-tile"><input type="radio" name="look-id" value="${esc(x.id)}"${x.id === now ? ' checked' : ''}${off}>
    <span class="look-paper" data-skin="${esc(x.id)}" aria-hidden="true"><i style="background:${esc(x.color || TALIXIO_GREEN)}"></i><b class="no-i18n">Aa</b></span>
    <span><b>${esc(t(x.name))}</b><small class="muted">${esc(t(x.about))}</small></span></label>`;
}
function lookHtml(f, themes) {
  const off = x => x.locked ? ' disabled' : '', own = /^#[0-9a-f]{6}$/i.test(f.color.value) ? f.color.value : '';
  return `<h4>${esc(t('Your colours'))}</h4><p class="muted small">${esc(t('The look of the app on all your devices, on the sign-in page and on the pages you share.'))}</p>
    <form id="look-form" class="fields">
      <label for="look-org">${esc(t(f.org.label))}</label><input id="look-org" maxlength="60" autocomplete="organization" value="${esc(f.org.value)}"${off(f.org)}>
      <fieldset class="look-list"><legend>${esc(t('Theme'))}</legend>${themes.map(x => lookTile(x, f.id.value, off(f.id))).join('')}</fieldset>
      <label class="check"><input id="look-own" type="checkbox"${own ? ' checked' : ''}${off(f.color)}> <span>${esc(t('A main colour of your own'))}</span></label>
      <input id="look-color" type="color" value="${esc(own || document.documentElement.dataset.house || TALIXIO_GREEN)}" aria-label="${esc(t('Main colour'))}"${off(f.color)}${own ? '' : ' hidden'}>
      <p class="muted small">${esc(t('A light colour is darkened, so that white text can be read on it.'))}</p>
      <label for="look-pick">${esc(t('Logo'))}</label><div class="row wrap"><img id="look-img" alt="" hidden><button id="look-pick" class="btn small" type="button"${off(f.logo)}>${esc(t('Choose a picture'))}</button><input id="look-logo" type="file" hidden accept="image/png,image/jpeg,image/webp,image/svg+xml">
        <button id="look-none" class="btn btn-quiet small" type="button"${f.logo.set && !f.logo.locked ? '' : ' hidden'}>${esc(t('Remove the logo'))}</button></div>
      <p class="muted small">${esc(t('PNG, JPEG, WebP or SVG, 64 KB at most. A square picture reads best.'))}</p>
      <p class="error" role="alert"></p><div class="row"><button class="btn btn-primary" type="submit">${esc(t('Save'))}</button></div></form>`;
}
/** The card of Settings → Essentials. groups: the settings as api/settings gives them. */
async function lookCard(groups) {
  const fields = groups.find(g => g.id === 'theme')?.fields; if (!fields) return;
  const of = k => fields.find(x => x.key === k), f = { id: of('TALIXIO_THEME'), org: of('TALIXIO_THEME_ORG'), color: of('TALIXIO_THEME_COLOR'), logo: of('TALIXIO_THEME_LOGO') };
  if (!$('#look-card')) $('#appearance-card').insertAdjacentHTML('beforebegin', '<div class="card set-card" id="look-card"><h4></h4></div>');
  const card = $('#look-card'); card.querySelector('h4').textContent = t('Your colours');
  const { themes, logo_max } = await api('api/theme'); card.innerHTML = lookHtml(f, themes);
  const form = $('#look-form'), err = form.querySelector('.error'), img = $('#look-img'); let logo = null; // null: the logo is left as it is
  const draw = src => { if (src) img.src = src; img.hidden = !src; $('#look-none').hidden = !src || f.logo.locked; };
  draw(lookLogo());
  $('#look-pick').onclick = () => $('#look-logo').click();
  $('#look-own').onchange = e => { $('#look-color').hidden = !e.target.checked; };
  $('#look-none').onclick = () => { logo = ''; $('#look-logo').value = ''; draw(''); };
  $('#look-logo').onchange = e => {
    const file = e.target.files[0]; err.textContent = ''; if (!file) return;
    if (file.size > logo_max) { err.textContent = t('This picture is too big: 64 KB at most.'); e.target.value = ''; return; }
    const r = new FileReader(); r.onload = () => { logo = r.result; draw(logo); }; r.readAsDataURL(file);
  };
  form.onsubmit = async e => {
    e.preventDefault(); err.textContent = '';
    const want = [[f.org, $('#look-org').value.trim()], [f.id, form.querySelector('[name=look-id]:checked')?.value ?? ''], [f.color, $('#look-own').checked ? $('#look-color').value : '']];
    const changes = Object.fromEntries(want.filter(([x, v]) => !x.locked && v !== x.value).map(([x, v]) => [x.key, v]));
    if (logo !== null && !f.logo.locked) changes[f.logo.key] = logo;
    if (!Object.keys(changes).length) return;
    const b = form.querySelector('[type=submit]'); b.disabled = true;
    try { await post('api/settings', { changes }); location.reload(); } // the server draws the page with it
    catch (x) { err.textContent = x.message; b.disabled = false; }
  };
}
