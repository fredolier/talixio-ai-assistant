<?php
declare(strict_types=1);
// Redesign D5 (docs/design/redesign/maquettes/socle/discussion.html): the chat view. Its CSS is one section of app.css,
// after the shell's (D3), where every selector stays in the chat view and every size is a token; the markup's ids and
// hooks are kept. 1.88.0 (D15b): one interface: the selectors no longer need .ui-next, app.html's chat buttons lost their
// inline icons (app.js gives them the sprite's), the old approval card and Send's old drawings are gone. The browser side (the look at three widths, the welcome on a phone, the approval card, the composer) is in
// tests/browser/chat.mjs.
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);
$pub = "$root/web/public";
$raw = (string)file_get_contents("$pub/app.css");
$html = (string)file_get_contents("$pub/app.html");
$js = (string)file_get_contents("$pub/app.js");
$head = '/* === section: chat (D5) === */';

// ---------- the section ----------
$at = strpos($raw, $head);
$d3 = strpos($raw, '/* === section: shell (D3) === */');
check('ui chat: app.css has the chat section, once, after the shell (D3)', $at !== false && substr_count($raw, $head) === 1 && $d3 !== false && $at > $d3);
$sec = $at === false ? '' : substr($raw, $at + strlen($head));
if (preg_match('~\n/\* ={3}~', $sec, $m, PREG_OFFSET_CAPTURE)) $sec = substr($sec, 0, $m[0][1]); // up to the next section, if one follows
$css = preg_replace('~/\*.*?\*/~s', '', $sec);

$sels = []; $medias = [];
$walk = function (string $src) use (&$walk, &$sels, &$medias) {
    $i = 0; $n = strlen($src);
    while ($i < $n) {
        $o = strpos($src, '{', $i); if ($o === false) break;
        $sel = trim(substr($src, $i, $o - $i));
        $depth = 1; $j = $o + 1;
        while ($j < $n && $depth) { if ($src[$j] === '{') $depth++; elseif ($src[$j] === '}') $depth--; $j++; }
        $body = substr($src, $o + 1, $j - $o - 2);
        if (str_starts_with($sel, '@')) { $medias[] = $sel; $walk($body); } else $sels[] = $sel;
        $i = $j;
    }
};
$walk($css);
check('ui chat: the section has rules', count($sels) > 40, (string)count($sels));
$noFlag = []; $outside = [];
foreach ($sels as $s) foreach (preg_split('/,(?![^(]*\))/', $s) as $part) {
    $part = trim($part);
    if (str_contains($part, 'ui-next')) $noFlag[] = $part;
    elseif ($part !== ':root' && !preg_match('/^(\.[\w-]+\s+)?(\.chat-view|#view-chat)\b/', $part)) $outside[] = $part;
}
check('ui chat: no selector of the section names ui-next any more (1.88.0)', $noFlag === [], json_encode(array_slice($noFlag, 0, 6)));
check('ui chat: every selector stays in the chat view (.chat-view first, after a class of <html> at most), apart from its token block', $outside === [], json_encode(array_slice($outside, 0, 6)));

// sizes from the scale only
preg_match_all('/font-size:\s*([^;}]+)/', $css, $fs);
$rawFs = array_values(array_filter(array_map('trim', $fs[1]), fn($v) => !preg_match('/^var\(--fs-\d\)$/', $v)));
check('ui chat: every font size is a --fs token', $fs[1] !== [] && $rawFs === [], json_encode($rawFs));
preg_match_all('/border-radius:\s*([^;}]+)/', $css, $br);
$rawR = array_values(array_filter(array_map('trim', $br[1]), fn($v) => !preg_match('/^((var\(--r(-sm|-pill)?\)|0|50%)\s*){1,4}$/', $v)));
check('ui chat: every radius is --r-sm, --r, --r-pill, a circle or none', $br[1] !== [] && $rawR === [], json_encode($rawR));
preg_match_all('/(?<![\w-])gap:\s*([^;}]+)/', $css, $gp);
$rawG = array_values(array_filter(array_map('trim', $gp[1]), fn($v) => !preg_match('/^((var\(--sp-\d\)|0|[12]px)\s*){1,2}$/', $v)));
check('ui chat: every gap is a spacing step', $gp[1] !== [] && $rawG === [], json_encode($rawG));
$body = preg_replace(['/(?<![\w-]):root\s*\{[^}]*\}/', '/@media[^{]*\{/'], ['', '{'], $css); // a breakpoint's width is not a size
preg_match_all('/(?<![\w.-])(\d+(?:\.\d+)?)(px|rem|ms|s)\b/', $body, $un, PREG_SET_ORDER);
$rawU = array_values(array_filter(array_map(fn($u) => $u[0], $un), fn($u) => !preg_match('/^[012]px$/', $u)));
check('ui chat: no length over 2px, no rem, no duration outside the token block', $rawU === [], json_encode($rawU));
check('ui chat: no colour written out: only the tokens', !preg_match('/#[0-9a-f]{3,8}\b|rgba?\(|hsla?\(|oklch\(|\blab\(/i', $body)
    && !preg_match('/:\s*[^;]*\b(white|black|red|green|blue|gray|grey|silver|orange|yellow|purple|pink|teal|navy)\b/i', $body));

// the chat's own sizes: defined in the section's :root, with the socle's values where it has one
preg_match_all('/(?<![\w-]):root\s*\{([^}]*)\}/', $css, $tk);
$tok = [];
foreach ($tk[1] as $b) if (preg_match_all('/(--[\w-]+)\s*:\s*([^;]+)/', $b, $mm, PREG_SET_ORDER)) foreach ($mm as [, $k, $v]) $tok[$k] = trim($v);
$socle = (string)file_get_contents("$root/docs/design/redesign/maquettes/socle/tokens.css");
check('ui chat: the reading column is the socle\'s (--reading-w: 720px)', ($tok['--reading-w'] ?? '') === '720px' && (bool)preg_match('/--reading-w:\s*720px\s*;/', $socle), json_encode($tok));
check('ui chat: its tokens are new ones, none of them the scale (--fs, --sp, --r, --h-btn)', $tok !== [] && array_filter(array_keys($tok), fn($k) => preg_match('/^--(fs|lh|sp|r|h-btn|icon)(-|$)/', $k)) === []);
check('ui chat: the phone breakpoint is the socle\'s (760px)', in_array('@media (max-width:760px)', $medias, true), json_encode($medias));
check('ui chat: technical details hide, and show only with html.show-tech', (bool)preg_match('/(?<![\w-])\.chat-view \.tech[^{]*\{display:none\}/', $css)
    && str_contains($css, '.show-tech .chat-view .tech{display:inline-flex}'));
check('ui chat: the welcome fits the column on a phone (the 440px block was cut at 390)', str_contains($css, '.chat-view .empty{max-width:min(var(--w-empty),100%)'));
check('ui chat: the composer is the socle\'s card: the box on top, the buttons below, Send last',
    str_contains($css, 'grid-template-areas:"in in in in in" "at . di mi se"') && str_contains($css, '#send{grid-area:se}'));

// ---------- the markup keeps its hooks ----------
$ids = ['view-chat', 'space-btn', 'chat-title', 'chat-sub', 'space-menu', 'privacy-badge', 'notify-btn', 'capture-btn', 'chat-search-btn', 'chat-search',
    'paused', 'archived-note', 'setup-model', 'thread', 'approvals', 'recorder', 'dir-bar', 'rec-saved', 'outbox', 'composer', 'pending-files', 'file-input',
    'attach', 'mic', 'input', 'send'];
$gone = array_values(array_filter($ids, fn($id) => !str_contains($html, "id=\"$id\"")));
check('ui chat: app.html keeps every id of the chat view', $gone === [], json_encode($gone));
check('ui chat: and its classes (.chat-view, .thread, .approvals, .composer, .composer-row, the dictate button)', str_contains($html, 'class="view chat-view"')
    && str_contains($html, 'class="thread"') && str_contains($html, 'class="composer') && str_contains($html, 'class="composer-row"')
    && str_contains($html, 'data-dictate-for="input"'));
check('ui chat: app.html has no sprite icon of its own (app.js adds them)', !str_contains($html, 'href="#i-'));
$bar = preg_match('~<section id="view-chat".*?</section>~s', $html, $m) ? $m[0] : '';
$inline = [];
foreach (['capture-btn', 'chat-search-btn', 'attach', 'mic', 'send'] as $id) if (!str_contains($bar, "id=\"$id\"") || preg_match('~id="' . $id . '"[^>]*>\s*<svg~', $bar)) $inline[] = $id;
check('ui chat: the bar\'s and the composer\'s buttons carry no inline icon in app.html (1.88.0: the sprite\'s, from app.js)', $bar !== '' && $inline === [], json_encode($inline));

// ---------- the script: always, with icons the sprite has ----------
$sprite = (string)file_get_contents("$pub/icons.js");
check('ui chat: app.js gives the chat its icons, always', str_contains($js, 'function chatNext(') && (bool)preg_match("/^chatNext\(\);$/m", $js));
$map = preg_match('/const CHAT_ICONS = \{([^}]*)\}/', $js, $m) ? $m[1] : '';
preg_match_all("/'?([\w-]+)'?: '([\w-]+)'/", $map, $ic, PREG_SET_ORDER);
$used = array_merge(array_column($ic, 2), ['mic', 'shield-check', 'chevron-down', 'square', 'arrow-up', 'hand', 'check']);
$none = array_values(array_filter($used, fn($n) => !preg_match('/"' . preg_quote($n, '/') . '"/', $sprite)));
check('ui chat: every icon it uses is in the sprite (audio-lines added through build-icons.mjs)', count($ic) === 4 && $none === [], json_encode($none));
check('ui chat: Send is the sprite\'s arrow, a square to stop; its old drawings are gone', str_contains($js, "b.innerHTML = icon(stop ? 'square' : 'arrow-up');") && !preg_match('/ICON\.(send|stop)\b/', $js));
$fn = preg_match('/async function loadApprovals\(\) \{(.*?)\n\}/s', $js, $m) ? $m[1] : '';
check('ui chat: an approval keeps its hooks (.what, the folded arguments, data-d), in one card (1.88.0: the old one is gone)', str_contains($fn, '<div class="what">') && str_contains($fn, 'class="what-args"')
    && substr_count($fn, 'data-d="approve"') === 1 && substr_count($fn, 'data-d="reject"') === 1 && str_contains($fn, 'data-d="always"') && !str_contains($fn, 'Needs your approval'));
check('ui chat: the card shows a status with its icon, and the request\'s number as a technical detail', !str_contains($fn, 'uiMode(')
    && str_contains($fn, 'class="label status status-waiting">${icon(\'hand\')}${esc(t(\'Waiting for approval\'))}') && str_contains($fn, '<code class="tech no-i18n">#${a.id}'));

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
