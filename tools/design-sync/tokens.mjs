// The tokens of web/public/app.css as the design system's tokens.json: the source's names and values, a note on each use.
// A property with no note here still goes out when it is a colour, with a neutral note: nothing is dropped in silence.

const COLOR_USAGE = {
  background: 'Fond des pages.', foreground: 'Texte principal, sur `background`, `card` et `muted`.',
  card: 'Fond des cartes.', 'card-foreground': 'Texte sur `card`.', popover: 'Fond des menus, dialogues et toasts.', 'popover-foreground': 'Texte sur `popover`.',
  secondary: 'Fond du bouton secondaire.', 'secondary-foreground': 'Texte sur `secondary`.', muted: 'Surface calme : bulle de l’utilisateur, colonnes, onglets segmentés.',
  'muted-foreground': 'Texte secondaire, sur `background`, `card`, `muted`, `popover` et `sidebar`.', accent: 'Gris de survol (sens de shadcn). Ce n’est pas la couleur de marque.', 'accent-foreground': 'Texte sur `accent`.',
  brand: 'La couleur de Talixio : liens, élément en cours, lumière de Talia. Suit la couleur de l’espace quand il en a une.', 'brand-foreground': 'Texte sur `brand`.', 'brand-soft': 'Fond teinté : ligne choisie, passage surligné.', 'brand-border': 'Filet teinté, soulignement des liens.',
  primary: 'Fond du bouton principal, case cochée, interrupteur allumé.', 'primary-hover': 'Bouton principal survolé.', 'primary-foreground': 'Texte sur `primary` et `primary-hover`.',
  destructive: 'Suppression, erreur, compteur non lu ; aussi en texte sur `background`.', 'destructive-hover': 'Bouton de suppression survolé.', 'destructive-foreground': 'Texte sur `destructive`.',
  border: 'Filet décoratif : cartes, lignes, séparations. Ne délimite jamais un contrôle.', 'border-strong': 'Filet des menus, dialogues et cartes de validation.', input: 'Contour des contrôles (boutons, champs, cases), à 3:1 au moins.', 'input-bg': 'Fond des champs.', ring: 'Anneau de focus clavier, 2 px.',
  'status-running': 'Statut « En cours », sur `status-running-bg`.', 'status-running-bg': 'Fond du statut « En cours ».', 'status-waiting': 'Statut « À vous » : une réponse est attendue. Sur `status-waiting-bg`.', 'status-waiting-bg': 'Fond du statut « À vous ».',
  'status-done': 'Statut « Terminé », sur `status-done-bg`.', 'status-done-bg': 'Fond du statut « Terminé ».', 'status-failed': 'Statut « Échec », sur `status-failed-bg`.', 'status-failed-bg': 'Fond du statut « Échec ».', 'status-idle': 'Statut « En attente », sur `status-idle-bg`.', 'status-idle-bg': 'Fond du statut « En attente ».',
  warning: 'Icône et texte d’avertissement.', success: 'Icône et texte de réussite.',
  sidebar: 'Fond de la barre latérale.', 'sidebar-foreground': 'Entrées de la barre latérale, sur `sidebar`.', 'sidebar-accent': 'Entrée survolée.', 'sidebar-accent-foreground': 'Texte sur `sidebar-accent`.', 'sidebar-border': 'Bord de la barre latérale.', 'sidebar-ring': 'Focus dans la barre latérale.',
  'logo-tile': 'Carré du logo, identique dans les deux thèmes.', 'logo-glyph': 'Bulle du logo.', 'logo-dot': 'Accent clair du logo.', 'logo-ring': 'Liseré du logo en sombre ; transparent en clair.',
  'ft-pdf': 'Vignette PDF, texte `ft-foreground`.', 'ft-doc': 'Vignette de document texte.', 'ft-xls': 'Vignette de tableur.', 'ft-md': 'Vignette de note Markdown et des autres types.', 'ft-img': 'Vignette d’image.', 'ft-foreground': 'Texte des vignettes de type de fichier.',
  overlay: 'Voile derrière un dialogue.', 'danger-ink': 'Texte sur un fond rouge.', 'alert-ink': 'Texte d’alerte orangé.', 'info-ink': 'Texte d’information bleu.', 'p2-ink': 'Texte de priorité P2.',
  'lvl-conf': 'Niveau « Confidentiel » : texte.', 'lvl-conf-soft': 'Niveau « Confidentiel » : fond.', 'lvl-conf-line': 'Niveau « Confidentiel » : bord, compositeur compris.', 'lvl-secret': 'Niveau « Secret » : texte et bord.', 'lvl-secret-soft': 'Niveau « Secret » : fond.',
  'lvl-out': 'Ce qui a quitté le serveur : texte.', 'lvl-out-soft': 'Ce qui a quitté le serveur : fond.', 'lvl-out-ink': 'Texte sur `lvl-out`.',
  pii: 'Donnée personnelle masquée, surlignée dans un document.', 'pii-line': 'Soulignement d’une donnée masquée.', 'pii-sent': 'Donnée personnelle envoyée en clair.', 'pii-sent-line': 'Soulignement d’une donnée envoyée.',
  'talia-light': 'Éclat au centre de la lumière de Talia.', 'talia-shade': 'Ombre au bord de la lumière de Talia.',
};
for (const c of ['yellow', 'green', 'blue', 'pink', 'red']) COLOR_USAGE[`pdf-${c}`] = 'Couleur d’annotation dans la visionneuse PDF, sur `pdf-paper`.';
COLOR_USAGE['pdf-hit'] = 'Résultat de recherche dans un PDF.'; COLOR_USAGE['pdf-paper'] = 'Le papier d’un PDF, blanc dans les deux thèmes.';

const SIZE_USAGE = {
  'sp-half': 'Écart minuscule : intérieur des contrôles segmentés.', 'sp-1': 'Entre une icône et un libellé court.', 'sp-2': 'Écart par défaut dans un contrôle ou un groupe de boutons.', 'sp-3': 'Marge intérieure d’une carte dense, d’une cellule.', 'sp-4': 'Marge intérieure d’une carte.', 'sp-5': 'Marge intérieure d’un dialogue.', 'sp-6': 'Marge d’une page, écart entre deux messages.', 'sp-8': 'Entre deux sections.', 'sp-10': 'Respiration de l’écran Talia.', 'sp-12': 'Grande séparation.', 'sp-16': 'Très grande séparation.',
  'r-sm': 'Contrôles : boutons, champs, entrées de menu, statuts.', r: 'Conteneurs : cartes, menus, dialogues, bulles.', 'r-pill': 'Compteurs, badges, interrupteurs.',
  'shadow-xs': 'Bouton et carte au repos.', 'shadow-sm': 'Carte survolée, carte de validation.', 'shadow-md': 'Compositeur, infobulle.', 'shadow-lg': 'Menu, popover, toast, bannière.', 'shadow-xl': 'Dialogue et feuille.',
  'fs-1': 'Compteurs, badges, heure d’un message.', 'fs-2': 'Navigation, aide, méta.', 'fs-3': 'Texte courant de l’interface, boutons, champs.', 'fs-4': 'Messages de la discussion, titre d’une carte de validation.', 'fs-5': 'Titre de dialogue, de section, d’état vide.', 'fs-6': 'Titre de page.', 'fs-7': 'Grand titre, rare.',
  'h-btn': 'Bouton par défaut.', 'h-btn-sm': 'Petit bouton (`.small`).', 'h-btn-lg': 'Bouton tactile (`.large`) et cible minimale au doigt.', 'h-input': 'Champ.', icon: 'Icône par défaut.', 'icon-sm': 'Icône dans un petit bouton ou un statut.', 'icon-lg': 'Icône seule mise en avant.',
  'sidebar-w': 'Barre latérale dépliée.', 'sidebar-w-collapsed': 'Barre latérale repliée.', 'reading-w': 'Colonne de lecture de la discussion.', 'h-topbar': 'Barre du haut.', 'h-tabbar': 'Barre du bas, sur téléphone.',
  'w-menu': 'Menu.', 'w-popover': 'Popover.', 'w-dialog': 'Dialogue.', 'w-toast': 'Toast.', 'w-sheet': 'Feuille.', 'w-empty': 'État vide.', 'w-tooltip': 'Infobulle, au plus.',
};

/** family -> the names it takes. Everything else a component needs (motion, page layouts) stays in components/bundle.css. */
const FAMILIES = [
  ['spacing', /^sp-/], ['radius', /^r(-sm|-pill)?$/], ['shadow', /^shadow-/], ['fontSize', /^fs-/], ['lineHeight', /^lh-/], ['fontWeight', /^fw-/], ['letterSpacing', /^tracking-/],
  ['control', /^(h-(btn|input|badge|seg|tab|menu-item|progress|nav|status|kbd)|icon|ctl|switch-|ring-|tile-lg)/],
  ['layout', /^(sidebar-w|reading-w|h-topbar|h-tabbar|w-(menu|popover|dialog|toast|sheet|empty|tooltip|bubble|command))/],
];
const TYPE = [
  ['text-7', 7, 'fw-semibold', 'tracking-tight', 'Bonjour Frédéric', 'Grand titre, rare.'],
  ['text-6', 6, 'fw-semibold', 'tracking-tight', 'À traiter', 'Titre de page.'],
  ['text-5', 5, 'fw-semibold', 'tracking-tight', 'Rien à traiter', 'Titre de dialogue, de section, d’état vide.'],
  ['text-4', 4, 'fw-regular', '', 'Voici le résumé de la réunion de jeudi.', 'Messages de la discussion. En demi-gras : question d’une carte de validation.'],
  ['text-3', 3, 'fw-regular', '', 'Me prévenir quand un travail échoue', 'Texte courant, champs. En moyen : boutons, libellés.'],
  ['text-2', 2, 'fw-regular', '', 'Chaque jour ouvré à 8 h', 'Navigation, aide, méta, en-têtes de tableau.'],
  ['text-1', 1, 'fw-medium', '', 'Travailler', 'Libellés de groupe, badges, heure d’un message.'],
];

const isColor = v => /^(#[0-9a-f]{3,8}|(rgb|hsl|oklch)a?\([^)]*\)|transparent)$/i.test(v);

export function tokensJson({ light, dark }, meta) {
  const alias = v => /^var\(--([\w-]+)\)$/.exec(v)?.[1];
  const colorOf = (name, seen = 0) => { const v = light.get(name); return v == null || seen > 8 ? false : isColor(v) || (alias(v) ? colorOf(alias(v), seen + 1) : false); };
  const color = v => v === 'transparent' ? '#00000000' : alias(v) ? `{${alias(v)}}` : v.toLowerCase();
  const placed = new Set();
  const themed = (name, f) => { const l = f(light.get(name)); return dark.has(name) ? { light: l, dark: f(dark.get(name)) } : l; };
  const colors = [];
  for (const name of light.keys()) if (colorOf(name)) {
    placed.add(name);
    // an alias keeps following its target in the dark theme: written out for both
    const v = themed(name, color);
    colors.push({ name, value: typeof v === 'string' ? { light: v, dark: v } : v, usage: COLOR_USAGE[name] || 'Couleur de l’application (web/public/app.css).' });
  }
  const out = { name: 'Talixio', version: 1, meta, color: { themes: [{ id: 'light', name: 'Clair' }, { id: 'dark', name: 'Sombre' }], tokens: colors } };
  const px = n => light.get(n);
  out.type = {
    fonts: [
      { family: 'Geist', file: 'fonts/geist-latin-wght-normal.woff2', weight: '100 900', style: 'normal' },
      { family: 'Geist Mono', file: 'fonts/geist-mono-latin-wght-normal.woff2', weight: '100 900', style: 'normal' },
    ],
    families: { sans: light.get('font-sans'), mono: light.get('font-mono') },
    groups: [
      { name: 'Texte', family: 'sans', styles: TYPE.map(([name, n, fw, ls, sample, usage]) => ({ name, fontSize: px(`fs-${n}`), lineHeight: px(`lh-${n}`), fontWeight: +px(fw), ...(ls ? { letterSpacing: px(ls) } : {}), sample, usage })) },
      { name: 'Code', family: 'mono', styles: [{ name: 'text-code', fontSize: px('fs-2'), lineHeight: px('lh-2'), fontWeight: 400, sample: 'calendar.list · 4,2 s', usage: 'Détails techniques, code, identifiants.' }] },
    ],
  };
  placed.add('font-sans'); placed.add('font-mono');
  for (const [family, re] of FAMILIES) {
    const tokens = [...light.keys()].filter(n => re.test(n) && !placed.has(n) && !/calc|clamp|var\(/.test(light.get(n)))
      .map(name => { placed.add(name); return { name, value: themed(name, v => v), ...(SIZE_USAGE[name] ? { usage: SIZE_USAGE[name] } : {}) }; });
    out[family] = { tokens };
  }
  return { tokens: out, placed };
}

/** tokens.css, laid out as the page compiles it. */
export function tokensCss(t) {
  const css = v => typeof v === 'string' ? v.replace(/^\{(.+)\}$/, 'var(--$1)') : String(v);
  const of = (v, theme) => css(typeof v === 'object' ? v[theme] ?? v.light : v);
  const line = (k, v) => `  --${k}: ${v};`;
  const themed = theme => [...t.color.tokens, ...t.shadow.tokens].map(x => line(x.name, of(x.value, theme))).join('\n');
  const plain = Object.entries(t).filter(([k, v]) => v?.tokens && k !== 'color' && k !== 'shadow').flatMap(([, v]) => v.tokens).map(x => line(x.name, css(x.value)));
  const styles = t.type.groups.flatMap(g => g.styles.map(s => `.${s.name} { font-family: var(--font-${g.family}); font-size: ${s.fontSize}; line-height: ${s.lineHeight}; font-weight: ${s.fontWeight};${s.letterSpacing ? ` letter-spacing: ${s.letterSpacing};` : ''} }`));
  return `/* Talixio — generated from tokens.json */
${t.type.fonts.map(f => `@font-face { font-family: "${f.family}"; src: url("${f.file}") format("woff2"); font-weight: ${f.weight}; font-style: ${f.style}; font-display: swap; }`).join('\n')}
:root, [data-theme="light"] {\n  color-scheme: light;\n${themed('light')}\n}
[data-theme="dark"] {\n  color-scheme: dark;\n${themed('dark')}\n}
:root {\n${plain.join('\n')}\n${Object.entries(t.type.families).map(([k, v]) => line(`font-${k}`, v)).join('\n')}\n}
${styles.join('\n')}\n`;
}
