<?php
declare(strict_types=1);
// Redesign D6 (ux-architecture.md §3.2-3.5, §5 row 4): « To handle », the inbox. Its CSS is one section of app.css, after
// the shell's (D3), where every selector stays in the page (#view-inbox) or its rail entry (#nav-inbox), and every size is
// a token; the page is built by the script, from the routes the source pages already call (nothing new on the server), and
// app.html has none of it. 1.88.0 (D15b): one interface: no .ui-next, the page is built always. The browser side (three
// widths, both themes, the real actions) is in tests/browser/inbox.mjs.
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);
$pub = "$root/web/public";
$raw = (string)file_get_contents("$pub/app.css");
$html = (string)file_get_contents("$pub/app.html");
$js = Talixio\AppScript::source();
$fr = (string)file_get_contents("$pub/i18n/fr.js");
$web = (string)file_get_contents("$root/src/Web/Web.php");
$head = '/* === section: inbox (D6) === */';

// ---------- the section ----------
$at = strpos($raw, $head);
$d3 = strpos($raw, '/* === section: shell (D3) === */');
check('ui inbox: app.css has the inbox section, once, after the shell (D3)', $at !== false && substr_count($raw, $head) === 1 && $d3 !== false && $at > $d3);
$sec = $at === false ? '' : substr($raw, $at + strlen($head));
if (preg_match('~\n/\* ={3}~', $sec, $m, PREG_OFFSET_CAPTURE)) $sec = substr($sec, 0, $m[0][1]); // up to the next section, if one follows
$css = preg_replace('~/\*.*?\*/~s', '', $sec);
$css = str_replace([':is(#view-inbox,#view-home,#view-projects) ', ':is(#view-inbox,#view-home,#view-projects,.ab-plain) '], '#view-inbox ', $css); // 1.236.0: « Today » shows the same rows; 1.279.0: Projects too; 1.308.0: a session's own pane
check('ui inbox: every brace of the section is closed', $css !== '' && substr_count($css, '{') === substr_count($css, '}'));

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
check('ui inbox: the section has rules', count($sels) > 30, (string)count($sels));
$noFlag = []; $outside = [];
foreach ($sels as $s) foreach (preg_split('/,(?![^(]*\))/', $s) as $part) {
    $part = trim($part);
    if (str_contains($part, 'ui-next')) $noFlag[] = $part;
    elseif ($part !== ':root' && !preg_match('/^#view-inbox\b/', $part) && !preg_match('/^\.shell(\.collapsed)? \.rail \.nav (a)?#nav-inbox\b/', $part)) $outside[] = $part;
}
check('ui inbox: no selector of the section names ui-next any more (1.88.0)', $noFlag === [], json_encode(array_slice($noFlag, 0, 6)));
check('ui inbox: and stays in the page (#view-inbox) or its rail entry (#nav-inbox), apart from its token block', $outside === [], json_encode(array_slice($outside, 0, 6)));
check('ui inbox: it restyles neither Mail nor Notifications (D12 has Mail; Notifications stays as it was)', !preg_match('/#view-(mail|notifications)|\.notif-|#notif-|#mail-/', $css));

// sizes from the scale only
preg_match_all('/font-size:\s*([^;}]+)/', $css, $fs);
$rawFs = array_values(array_filter(array_map('trim', $fs[1]), fn($v) => !preg_match('/^var\(--fs-\d\)$/', $v)));
check('ui inbox: every font size is a --fs token', $fs[1] !== [] && $rawFs === [], json_encode($rawFs));
preg_match_all('/border-radius:\s*([^;}]+)/', $css, $br);
$rawR = array_values(array_filter(array_map('trim', $br[1]), fn($v) => !preg_match('/^((var\(--r(-sm|-pill)?\)|0|50%)\s*){1,4}$/', $v)));
check('ui inbox: every radius is --r-sm, --r, --r-pill, a circle or none', $br[1] !== [] && $rawR === [], json_encode($rawR));
preg_match_all('/(?<![\w-])gap:\s*([^;}]+)/', $css, $gp);
$rawG = array_values(array_filter(array_map('trim', $gp[1]), fn($v) => !preg_match('/^((var\(--sp-\d\)|0)\s*){1,2}$/', $v)));
check('ui inbox: every gap is a spacing step', $gp[1] !== [] && $rawG === [], json_encode($rawG));
$body = preg_replace(['/(?<![\w-]):root\s*\{[^}]*\}/', '/@media[^{]*\{/'], ['', '{'], $css); // a breakpoint's width is not a size
preg_match_all('/(?<![\w.-])(\d+(?:\.\d+)?)(px|rem|em|ms|s)\b/', $body, $un, PREG_SET_ORDER);
$rawU = array_values(array_filter(array_map(fn($u) => $u[0], $un), fn($u) => !preg_match('/^[012]px$/', $u)));
check('ui inbox: no length over 2px, no rem, no duration outside the token block', $rawU === [], json_encode($rawU));
check('ui inbox: no colour written out: only the tokens', !preg_match('/#[0-9a-f]{3,8}\b(?![\w-])|rgba?\(|hsla?\(|oklch\(|\blab\(/i', preg_replace('/#(view-inbox|nav-inbox|inbox-[\w-]+)\b/', '', $body))
    && !preg_match('/:\s*[^;]*\b(white|black|red|green|blue|gray|grey|silver|orange|yellow|purple|pink|teal|navy)\b/i', $body));

preg_match_all('/(?<![\w-]):root\s*\{([^}]*)\}/', $css, $tk);
$tok = [];
foreach ($tk[1] as $b) if (preg_match_all('/(--[\w-]+)\s*:\s*([^;]+)/', $b, $mm, PREG_SET_ORDER)) foreach ($mm as [, $k, $v]) $tok[$k] = trim($v);
check('ui inbox: its tokens are new ones (--inbox-w, --ix-tile), none of the scale nor another step\'s', array_keys($tok) === ['--inbox-w', '--ix-tile']
    && substr_count($raw, '--inbox-w:') === 1 && substr_count($raw, '--ix-tile:') === 1, json_encode($tok));
check('ui inbox: the phone breakpoint is the socle\'s (760px)', in_array('@media (max-width:760px)', $medias, true), json_encode($medias));
check('ui inbox: on a phone its entry is the bar\'s third tab, and Notifications leaves the bar for More (ux-architecture §3.5)',
    (bool)preg_match('/(?<![\w-])\.shell\.collapsed \.rail \.nav a#nav-inbox\{[^}]*order:3/', $css) && str_contains($css, '.shell.collapsed .rail .nav #nav-inbox ~ a[data-view=notifications]{display:none}'));
check('ui inbox: on a screen the notifications\' badge folds into its own', str_contains($css, '.shell .rail .nav #nav-inbox ~ a[data-view=notifications] > .rail-badge{display:none}'));
check('ui inbox: a row\'s title opens its source over the whole row, and its actions stay above it', str_contains($css, '#view-inbox .ix-title::after{content:"";position:absolute;inset:0}')
    && (bool)preg_match('/#view-inbox \.ix-acts\{[^}]*z-index:1/', $css));
check('ui inbox: a phone\'s targets are 44 px (--h-btn-lg)', (bool)preg_match('/@media \(max-width:760px\)\{.*\.ix-acts \.btn\{[^}]*min-height:var\(--h-btn-lg\)/s', $css));

// ---------- the markup has none of it ----------
check('ui inbox: app.html has no inbox of its own (the script builds it)', !preg_match('/id="(view-inbox|nav-inbox|inbox-[\w-]+)"|data-view="inbox"|#inbox\b/', $html));
$ids = ['view-notifications', 'notif-count', 'notif-all-read', 'notif-clear', 'notif-list', 'notif-empty', 'view-mail', 'mail-run', 'mail-all', 'mail-list'];
$gone = array_values(array_filter($ids, fn($id) => !str_contains($html, "id=\"$id\"")));
check('ui inbox: the Notifications and Mail views keep their ids', $gone === [], json_encode($gone));

// ---------- the script: always ----------
$a = strpos($js, '// ---- To handle (D6) ----'); $z = strpos($js, '// ---- end of To handle (D6) ----');
$blk = $a !== false && $z !== false && $z > $a ? substr($js, $a, $z - $a) : '';
check('ui inbox: app.js has its block, and builds the page always, once', $blk !== '' && str_contains($blk, 'function inboxNext(')
    && (bool)preg_match("/^inboxNext\(\);$/m", $js) && substr_count($js, 'inboxNext();') === 1);
$outBlk = $a === false ? $js : substr($js, 0, $a) . substr($js, (int)$z);
check('ui inbox: nothing outside its block builds it (#view-inbox, #inbox-count)', !preg_match('/view-inbox|inbox-count|loadInbox/', $outBlk));
check('ui inbox: the page is a view with its loader, a tab list, a list and the socle\'s empty state', str_contains($blk, "VIEWS.inbox = loadInbox")
    && str_contains($blk, "sec.id = 'view-inbox'") && str_contains($blk, 'role="tablist"') && str_contains($blk, 'id="inbox-list"') && str_contains($blk, 'id="inbox-empty" class="empty"'));
check('ui inbox: its entry goes before Notifications in the rail, with a badge; Notifications joins More for a phone', str_contains($blk, "id: 'nav-inbox'") && str_contains($blk, 'id="inbox-count" class="rail-badge"')
    && str_contains($blk, ".rail .nav a[data-view=notifications]") && str_contains($blk, '#more-sheet'));
check('ui inbox: the badge is the sum of what waits, kept with the old counts (setBadge, setFleetBadge wrapped, not rewritten)',
    str_contains($blk, '(state.notifUnread || 0) + (state.pendingApprovals || 0) + (state.agentsNeed || 0) + (IX.mailN || 0)') && str_contains($blk, 'setBadge = ') && str_contains($blk, 'setFleetBadge = '));
check('ui inbox: the entry has the inbox icon and a place in the palette', (bool)preg_match("/const NAV_ICONS = \{[^}]*\binbox: 'inbox',/", $js) && str_contains($js, "['inbox', 'To handle', "));

// every route it calls is one the server has: nothing new on the server
preg_match_all("/(?:api|post)\(\s*[`']([^`']+)[`']/", $blk, $rt);
$routes = array_values(array_unique($rt[1]));
$miss = [];
foreach ($routes as $r) {
    $p = '/' . preg_replace('/\?.*$/', '', $r);
    $p = preg_replace('/\$\{[^}]*\.uid\}/', '1', $p); $p = preg_replace('/\$\{[^}]*\.id\}/', '1', $p); $p = preg_replace('/\$\{encodeURIComponent[^}]*\}/', 'x', $p); $p = preg_replace('/\$\{a\}/', 'allow', $p); $p = preg_replace('/\$\{id\}/', '1', $p); $p = preg_replace('/\$\{[^}]*\.dataset\.(?:revoke|read|team)\}/', '1', $p); $p = preg_replace('/\$\{li\.dataset\.trial\}/', 'x', $p);
    $lit = "'" . $p . "'";
    $ok = str_contains($web, "\$path === $lit") || str_contains($web, "\$path === '" . rtrim($p, '/') . "'")
        || ($p === '/api/agents/s/x/seen' && str_contains($web, "\$id('seen')")) // 1.308.0: a report is marked as read
        || (in_array($p, ['/api/approvals/1/allow', '/api/approvals/1/approve'], true) && str_contains($web, '#^/api/approvals/(\d+)/(approve|reject|always)$#'))
        || ($p === '/api/agents/s/x/allow' && str_contains($web, '#^/api/agents/s/([\w.:-]+)/(reply|allow|deny|always)$#'))
        || ($p === '/api/mail/1/done' && str_contains($web, '#^/api/mail/(\d+)/(done|open)$#'))
        || ($p === '/api/team/approvals/x' && str_contains($web, '#^/api/team/approvals/(ap-[0-9a-f]{12})$#')) // 1.138.0: my agent team
        || ($p === '/api/team/improvements/1' && str_contains($web, '#^/api/team/improvements/([1-9][0-9]{0,9})$#')) // its notebook (J7)
        || ($p === '/api/team/grants/1/revoke' && str_contains($web, '#^/api/team/grants/([1-9][0-9]{0,9})/revoke$#')) // 1.201.0: the library's read gate (J3-4)
        || ($p === '/api/team/reads/1' && str_contains($web, '#^/api/team/reads/([1-9][0-9]{0,9})$#'))
        || ($p === '/api/team/teams/1' && str_contains($web, '#^/api/team/teams/([1-9][0-9]{0,9})$#')) // 1.216.0: the team factory
        || ($p === '/api/team/trials/x' && str_contains($web, '#^/api/team/trials/([a-z][a-z0-9-]{1,39})$#')); // and its A/B trials
    if (!$ok) $miss[] = $r;
}
check('ui inbox: it calls the routes the source pages call (approvals, my agent team, agents, mail, notifications), and only those', count($routes) >= 7 && $miss === [], json_encode(['routes' => $routes, 'missing' => $miss]));
check('ui inbox: an approval keeps its three answers, an agent its allow/deny/reply, a mail done/task/draft, a notification read',
    str_contains($blk, "'always'") && str_contains($blk, "'reject'") && str_contains($blk, "'approve'") && str_contains($blk, "'allow'") && str_contains($blk, "'deny'")
    && str_contains($blk, "'done'") && str_contains($blk, "'task'") && str_contains($blk, "'draft'") && str_contains($blk, "'read'"));

// icons and strings
$sprite = (string)file_get_contents("$pub/icons.js");
preg_match_all("/(?:icon|row)\('([\w-]+)'|ixStatus\('[\w-]*',\s*'([\w-]+)'/", $blk, $ic);
$ic[1] = array_filter(array_merge($ic[1], $ic[2]));
$used = array_values(array_unique(array_merge($ic[1], ['inbox', 'history', 'check', 'bell', 'bot', 'hand', 'mail', 'clock', 'message-square'])));
$none = array_values(array_filter($used, fn($n) => !preg_match('/"' . preg_quote($n, '/') . '"/', $sprite)));
check('ui inbox: every icon it uses is in the sprite', $none === [], json_encode($none));
preg_match_all("/\bt\('((?:[^'\\\\]|\\\\.)+)'/", $blk, $st);
$keys = array_values(array_unique(array_merge($st[1], array_column([['', 'Everything'], ['', 'Agent questions']], 1))));
$noFr = array_values(array_filter($keys, fn($k) => !str_contains($fr, json_encode(stripslashes($k), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ':')));
check('ui inbox: every string it shows has its French', count($keys) > 15 && $noFr === [], json_encode($noFr));
check('ui inbox: the French names the page « À traiter »', str_contains($fr, '"To handle": "À traiter"'));

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
