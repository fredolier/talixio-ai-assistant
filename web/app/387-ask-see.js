// What a question is about (1.316.0): its list, point by point, under it; and what the agent wrote and sent, behind « See what there is to decide ».
/** The points a question is about, '' when it is about none. */
const askPoints = list => list?.length ? `<ul class="ask-points no-i18n">${list.map(x => `<li>${esc(x)}</li>`).join('')}</ul>` : '';
/** Where the work stands and why it asks, above the question. */
const askContext = text => text ? `<p class="ask-context no-i18n">${esc(text)}</p>` : '';
/** The button, to place in a card. */
function askSee(id) {
  const b = document.createElement('button'); b.type = 'button'; b.className = 'btn btn-quiet small ask-see';
  b.innerHTML = `${icon('eye')}<span>${esc(t('See what there is to decide'))}</span>`;
  b.onclick = async () => {
    b.disabled = true;
    try { askMaterial(await api(`api/agents/s/${encodeURIComponent(id)}/material`)); } catch (e) { toast(e.message); } finally { b.disabled = false; }
  };
  return b;
}
/** Read whole, over the page: the files first, they are what is decided; then the message. */
function askMaterial(m) {
  const d = document.createElement('dialog'); d.className = 'ask-full'; d.setAttribute('aria-labelledby', 'ask-see-h');
  const file = (f, i) => `<section><h3 class="no-i18n">${esc(f.name)}</h3>${f.look === 'image' ? `<button type="button" class="ask-pic" data-look="${i}" aria-label="${esc(t('Look at {name} full screen', { name: f.name }))}"><img src="api/files/${+f.file}/file/${encodeURIComponent(f.name)}?v=${esc(f.v)}" alt="">${icon('maximize')}</button>`
    : f.look === 'text' ? `<div class="no-i18n">${md(f.text)}</div>` : `<a class="btn" href="#file/${+f.file}">${icon('external-link')}${esc(t('Open in the assistant'))}</a>`}</section>`;
  const said = (title, text) => text ? `<section><h3>${esc(title)}</h3><div class="no-i18n">${md(text)}</div></section>` : '';
  d.innerHTML = `<header><b id="ask-see-h">${esc(t('What there is to decide'))}</b><button type="button" class="btn btn-quiet icon" aria-label="${esc(t('Close'))}">${icon('x')}</button></header>
    <div class="ask-see-body" tabindex="0">${m.files.map(file).join('')}${said(t('Its message'), m.text)}${said(t('Its message before'), m.before)}</div>`;
  d.querySelector('header button').onclick = () => d.close();
  d.querySelectorAll('[data-look]').forEach(b => b.onclick = () => askFull(m.files, +b.dataset.look));
  d.addEventListener('click', e => { if (e.target.closest('a[href^="#"]')) d.close(); });
  d.onclose = () => d.remove();
  document.body.append(d); d.showModal();
}
