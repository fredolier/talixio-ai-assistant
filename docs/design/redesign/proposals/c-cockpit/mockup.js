/* Maquette « Cockpit » : thème, aperçu mobile, palette ⌘K. Aucune dépendance, aucune requête externe. */
(function () {
  var root = document.documentElement, q = new URLSearchParams(location.search);
  var saved = null; try { saved = localStorage.getItem('cockpit-theme'); } catch (e) {}
  root.dataset.theme = q.get('theme') || saved || 'dark';
  if (q.has('shot') || q.has('embed')) document.body.classList.add('shot');

  function setTheme(t) {
    root.dataset.theme = t;
    try { localStorage.setItem('cockpit-theme', t); } catch (e) {}
    var f = document.querySelector('.mock-frame iframe');
    if (f && f.contentDocument) f.contentDocument.documentElement.dataset.theme = t;
  }
  var pal = document.querySelector('dialog.palette');
  function openPalette() {
    if (!pal.open) pal.showModal();
    var i = pal.querySelector('input'); i.focus(); i.setSelectionRange(i.value.length, i.value.length);
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('button,[data-open-palette]');
    if (!b) { if (e.target === pal) pal.close(); return; }
    if (b.hasAttribute('data-theme-toggle')) setTheme(root.dataset.theme === 'dark' ? 'light' : 'dark');
    if (b.hasAttribute('data-open-palette')) openPalette();
    if (b.hasAttribute('data-frame-toggle')) {
      var on = document.body.classList.toggle('framed'), box = document.querySelector('.mock-frame');
      if (on && !box.firstChild) {
        var f = document.createElement('iframe');
        f.title = 'Aperçu mobile 390 px'; f.src = 'index.html?embed=1&theme=' + root.dataset.theme;
        box.appendChild(f);
      }
    }
  });
  document.addEventListener('keydown', function (e) {
    if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); openPalette(); }
    else if (e.key === '/' && !/INPUT|TEXTAREA/.test(document.activeElement.tagName)) { e.preventDefault(); openPalette(); }
    else if (pal.open && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
      e.preventDefault();
      var items = Array.prototype.slice.call(pal.querySelectorAll('.pl-item'));
      var cur = items.findIndex(function (x) { return x.getAttribute('aria-selected') === 'true'; });
      var nx = (cur + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
      items.forEach(function (x, i) { x.setAttribute('aria-selected', i === nx ? 'true' : 'false'); });
      if (!items[nx].id) items[nx].id = 'pl-' + (nx + 1);
      pal.querySelector('input').setAttribute('aria-activedescendant', items[nx].id);
      items[nx].scrollIntoView({ block: 'nearest' });
    }
  });
  if (location.hash === '#palette') openPalette();
})();
