// Talixio — direction B « Chaleureux » — interactions de la maquette (aucune requête réseau).
// Paramètres d'URL : ?theme=dark  ?view=mobile  ?state=idle  ?palette=1  ?shot=1  ?scroll=top|bottom|<px>
(function () {
  const root = document.documentElement;
  const q = new URLSearchParams(location.search);
  const $ = (s) => document.querySelector(s);

  if (q.get('theme') === 'dark') root.dataset.theme = 'dark';
  if (q.get('view') === 'mobile') root.classList.add('force-mobile');
  if (q.get('state') === 'idle') root.classList.add('state-idle');
  if (q.has('shot')) root.classList.add('shot');

  const label = () => {
    $('#t-theme span').textContent = root.dataset.theme === 'dark' ? 'Clair' : 'Sombre';
    $('#t-theme use').setAttribute('href', root.dataset.theme === 'dark' ? '#i-sun' : '#i-moon');
    $('#t-view span').textContent = root.classList.contains('force-mobile') ? 'Bureau' : 'Mobile';
    $('#t-view use').setAttribute('href', root.classList.contains('force-mobile') ? '#i-monitor' : '#i-phone');
    $('#t-state span').textContent = root.classList.contains('state-idle') ? 'Flux en cours' : 'Flux terminé';
  };
  $('#t-theme').addEventListener('click', () => { root.dataset.theme = root.dataset.theme === 'dark' ? 'light' : 'dark'; label(); });
  $('#t-view').addEventListener('click', () => { root.classList.toggle('force-mobile'); label(); scrollThread(); });
  $('#t-state').addEventListener('click', () => { root.classList.toggle('state-idle'); label(); scrollThread(); });
  label();

  // Palette ⌘K
  const pal = $('#palette');
  const openPalette = () => { if (!pal.open) pal.showModal(); const i = pal.querySelector('input'); i.focus(); i.setSelectionRange(i.value.length, i.value.length); };
  document.querySelectorAll('[data-open-palette]').forEach((b) => b.addEventListener('click', openPalette));
  document.addEventListener('keydown', (e) => {
    if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); pal.open ? pal.close() : openPalette(); }
    if (e.key === '/' && !/INPUT|TEXTAREA/.test(document.activeElement.tagName)) { e.preventDefault(); openPalette(); }
  });
  pal.addEventListener('click', (e) => { if (e.target === pal) pal.close(); });
  // Flèches dans la liste
  const items = [...pal.querySelectorAll('.pal-item')];
  pal.addEventListener('keydown', (e) => {
    if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
    e.preventDefault();
    const cur = items.findIndex((x) => x.getAttribute('aria-selected') === 'true');
    const next = (cur + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
    items.forEach((x) => x.setAttribute('aria-selected', 'false'));
    items[next].setAttribute('aria-selected', 'true');
    items[next].id = items[next].id || 'pal-' + (next + 1);
    pal.querySelector('input').setAttribute('aria-activedescendant', items[next].id);
    items[next].scrollIntoView({ block: 'nearest' });
  });
  items.forEach((it) => it.addEventListener('mouseenter', () => {
    items.forEach((x) => x.setAttribute('aria-selected', 'false')); it.setAttribute('aria-selected', 'true');
  }));

  // Fil : bordure de la barre du haut au défilement, position initiale
  const thread = $('#thread');
  const topbar = $('#topbar');
  thread.addEventListener('scroll', () => topbar.classList.toggle('scrolled', thread.scrollTop > 4));
  function scrollThread() {
    const s = q.get('scroll') || 'bottom';
    thread.style.scrollBehavior = 'auto';
    const el = /^[a-z-]+$/.test(s) && s !== 'top' && s !== 'bottom' ? document.querySelector('.' + s) : null;
    thread.scrollTop = el ? el.offsetTop - thread.offsetTop - 12 : s === 'top' ? 0 : s === 'bottom' ? thread.scrollHeight : Number(s);
    topbar.classList.toggle('scrolled', thread.scrollTop > 4);
    thread.style.scrollBehavior = '';
  }

  // Compositeur : hauteur automatique, Entrée n'envoie rien (maquette)
  const ta = $('#msg');
  ta.addEventListener('input', () => { ta.style.height = 'auto'; ta.style.height = ta.scrollHeight + 'px'; });
  $('.composer').addEventListener('submit', (e) => e.preventDefault());
  if (q.get('state') === 'idle' && q.get('view') === 'mobile') ta.value = 'Parfait, tu peux l’envoyer.';

  const ready = () => { scrollThread(); if (q.get('palette')) openPalette(); };
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(ready); else window.addEventListener('load', ready);
})();
