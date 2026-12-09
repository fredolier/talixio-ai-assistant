/* Talixio — socle — bascules de démonstration des maquettes (hors design, ne pas reprendre dans l'appli).
 * Paramètres d'URL : ?theme=light|dark · ?tech=1 (détails techniques) · ?inspector=open|closed · ?shot=1 (masque la
 * barre de démo). Aucune requête, aucun script en ligne (CSP script-src 'self'). */
(function () {
  var q = new URLSearchParams(location.search), root = document.documentElement;
  var get = function (k) { try { return localStorage.getItem('socle-' + k); } catch (e) { return null; } };
  var set = function (k, v) { try { localStorage.setItem('socle-' + k, v); } catch (e) {} };

  function setTheme(t) {
    root.setAttribute('data-theme', t);
    root.classList.toggle('dark', t === 'dark');
    set('theme', t);
  }
  function setTech(on) {
    root.classList.toggle('show-tech', on);
    document.querySelectorAll('[data-tech-toggle]').forEach(function (i) { i.checked = on; });
    set('tech', on ? '1' : '0');
  }
  setTheme(q.get('theme') || get('theme') || 'light');
  setTech(q.has('tech') ? q.get('tech') === '1' : get('tech') === '1');
  if (q.has('shot')) root.classList.add('shot');

  // Inspecteur : état réel selon la largeur (ouvert par défaut ≥ 1600 px), bouton synchronisé
  var app = document.querySelector('.app');
  function inspectorShown() { var i = document.querySelector('.inspector'); return !!i && getComputedStyle(i).display !== 'none'; }
  function syncInspector() { document.querySelectorAll('[data-inspector-toggle]').forEach(function (b) { b.setAttribute('aria-pressed', inspectorShown() ? 'true' : 'false'); }); }
  if (app) {
    if (q.get('inspector') === 'open') app.classList.add('inspector-open');
    if (q.get('inspector') === 'closed') app.classList.add('inspector-closed');
    syncInspector();
    addEventListener('resize', syncInspector);
  }

  document.addEventListener('click', function (e) {
    var b = e.target.closest('button, [role="tab"]');
    if (!b) return;
    if (b.hasAttribute('data-inspector-toggle') && app) {
      var open = inspectorShown();
      app.classList.toggle('inspector-open', !open);
      app.classList.toggle('inspector-closed', open);
      syncInspector();
    }
    if (b.hasAttribute('data-theme-toggle')) setTheme(root.classList.contains('dark') ? 'light' : 'dark');
    // Segments et onglets : un seul choix actif par groupe
    var seg = b.parentElement && b.parentElement.closest('.seg');
    if (seg && b.parentElement === seg) seg.querySelectorAll(':scope > button').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
    if (b.getAttribute('role') === 'tab') {
      var list = b.closest('[role="tablist"]');
      list.querySelectorAll('[role="tab"]').forEach(function (x) { x.setAttribute('aria-selected', x === b ? 'true' : 'false'); x.tabIndex = x === b ? 0 : -1; });
    }
  });
  document.addEventListener('change', function (e) {
    if (e.target.matches('[data-tech-toggle]')) setTech(e.target.checked);
  });
  // Onglets : flèches gauche / droite
  document.addEventListener('keydown', function (e) {
    var t = e.target;
    if (t.getAttribute && t.getAttribute('role') === 'tab' && (e.key === 'ArrowRight' || e.key === 'ArrowLeft')) {
      var tabs = Array.prototype.slice.call(t.closest('[role="tablist"]').querySelectorAll('[role="tab"]'));
      var n = tabs[(tabs.indexOf(t) + (e.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length];
      n.focus(); n.click(); e.preventDefault();
    }
  });

  // Cases « partielles » des planches
  document.querySelectorAll('input.indet').forEach(function (i) { i.indeterminate = true; });

  // Rappel du compositeur : visible seulement quand la carte qu'il désigne est hors de l'écran
  document.querySelectorAll('[data-watch]').forEach(function (n) {
    var t = document.querySelector(n.getAttribute('data-watch'));
    if (!t || !('IntersectionObserver' in window)) { n.hidden = false; return; }
    new IntersectionObserver(function (es) { n.hidden = es[0].isIntersecting; }, { threshold: 0.15 }).observe(t);
  });

  // Barre de démo (thème, détails techniques)
  var bar = document.createElement('div');
  bar.className = 'demo-bar';
  bar.innerHTML =
    '<button class="btn btn-quiet btn-icon" data-theme-toggle aria-label="Basculer clair / sombre"><svg class="i" aria-hidden="true"><use href="#i-moon"/></svg></button>' +
    '<label class="switch"><input type="checkbox" role="switch" data-tech-toggle' + (root.classList.contains('show-tech') ? ' checked' : '') + '>Détails techniques</label>';
  document.body.appendChild(bar);
})();
