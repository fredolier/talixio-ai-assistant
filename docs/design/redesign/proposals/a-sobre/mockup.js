/* Maquette — bascules de démonstration (thème, aperçu mobile). Hors design. */
(function () {
  var q = new URLSearchParams(location.search);
  var root = document.documentElement;
  var theme = q.get('theme') || localStorage.getItem('sobre-theme') || 'light';
  function setTheme(t) {
    theme = t;
    root.setAttribute('data-theme', t);
    root.classList.toggle('dark', t === 'dark');
    localStorage.setItem('sobre-theme', t);
  }
  setTheme(theme);
  if (q.has('shot') || q.has('embed')) document.body.classList.add('shot');

  // Fil en bas, comme dans l'appli
  var th = document.getElementById('thread');
  if (th) th.scrollTop = th.scrollHeight;

  // ⌘K / Ctrl K / « / » ouvrent la palette
  document.addEventListener('keydown', function (e) {
    var k = e.key.toLowerCase();
    if ((k === 'k' && (e.metaKey || e.ctrlKey)) || (k === '/' && !/input|textarea/i.test(document.activeElement.tagName))) {
      if (!document.querySelector('.palette')) { e.preventDefault(); location.href = 'palette.html?theme=' + theme; }
    }
    if (k === 'escape' && document.querySelector('.palette')) location.href = 'index.html?theme=' + theme;
  });
  document.querySelectorAll('.search-trigger').forEach(function (b) {
    b.addEventListener('click', function () { location.href = 'palette.html?theme=' + theme; });
  });

  // Barre de démonstration
  var bar = document.createElement('div');
  bar.className = 'demo-bar';
  bar.innerHTML =
    '<button class="btn btn-ghost btn-icon md" data-a="theme" aria-label="Basculer clair / sombre"><svg class="i"><use href="#i-moon"/></svg></button>' +
    '<button class="btn btn-ghost btn-icon md" data-a="mobile" aria-label="Aperçu mobile 390 px"><svg class="i"><use href="#i-phone"/></svg></button>' +
    '<button class="btn btn-ghost btn-icon md" data-a="palette" aria-label="Palette ⌘K"><svg class="i"><use href="#i-search"/></svg></button>';
  document.body.appendChild(bar);
  bar.addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return;
    var a = b.getAttribute('data-a');
    if (a === 'theme') setTheme(theme === 'dark' ? 'light' : 'dark');
    if (a === 'palette') location.href = 'palette.html?theme=' + theme;
    if (a === 'mobile') {
      var w = document.createElement('div');
      w.className = 'frame-wrap';
      w.innerHTML = '<iframe title="Aperçu mobile" src="index.html?embed=1&theme=' + theme + '"></iframe>';
      w.addEventListener('click', function (ev) { if (ev.target === w) w.remove(); });
      document.body.appendChild(w);
    }
  });
})();
