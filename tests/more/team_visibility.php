<?php
declare(strict_types=1);
// The visibility objective given to my agent team (Business pilot): on each publication day, at its hour, one mission for
// the team's publish/publisher, with the next text waiting in the library or a subject to write; followed without a model;
// a refusal said at once, a point of the week on Mondays; « où en est / arrête l'objectif … ».
require_once __DIR__ . '/../helpers.php';
use Talixio\App;
use Talixio\Tools;

if (!function_exists('openssl_pkey_new')) { echo "  (team visibility: no openssl extension, skipped)\n"; return; }
$d = test_dir('team_visibility');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_TEAM_URL', 'TALIXIO_TEAM_TOKEN', 'TALIXIO_TEAM_FINGERPRINT'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));

// the master's certificate, made here as the master makes its own
$key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
$cert = openssl_csr_sign(openssl_csr_new(['commonName' => 'talixio-master'], $key, ['digest_alg' => 'sha256']), null, $key, 2, ['digest_alg' => 'sha256']);
openssl_x509_export($cert, $certPem); openssl_pkey_export($key, $keyPem);
file_put_contents("$d/master.pem", $certPem . $keyPem);
$fp = hash('sha256', base64_decode(preg_replace('/-----[^-]+-----|\s+/', '', $certPem)));
$port = free_port(); $log = "$d/requests.log"; touch($log);
$p = proc_open([PHP_BINARY, __DIR__ . '/../fakes/team_master.php', (string)$port, "$d/master.pem", $log], [1 => ['file', '/dev/null', 'w'], 2 => ['file', "$d/err", 'w']], $pipes);
register_shutdown_function(function () use ($p) { proc_terminate($p); proc_close($p); });
wait_port($port);
$requests = fn() => array_map(fn($l) => json_decode($l, true), array_values(array_filter(explode("\n", (string)file_get_contents($log)))));
$lastReq = function () use ($requests) { $all = $requests(); return $all[count($all) - 1] ?? []; };

putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
putenv("TALIXIO_TEAM_URL=https://127.0.0.1:$port"); putenv('TALIXIO_TEAM_TOKEN=txa_scoped'); putenv('TALIXIO_TEAM_FINGERPRINT=' . implode(':', str_split(strtoupper($fp), 2)));

$va = App::fromEnv(); $va->cfg->notify = [];
$vis = $va->teamVisibility();
$line = "Talixio: European AI hosted at the client's, and a company run by its own agents. Plain voice, no client named, no price, no date promised.";
$bad = [];
foreach ([['', $line, '800 visitors'], ['visibility', 'too short', '800 visitors'], ['visibility', $line, ''], ['visibility', $line, '800', 9, 0], ['visibility', $line, '800', 0, 0], ['visibility', $line, '800', 3, 1, 8, '/../etc'], ['visibility', $line, '800', 3, 1, 8, '', 121]] as $args) {
    try { $vis->start(...$args); } catch (\InvalidArgumentException $e) { $bad[] = $e->getMessage(); }
}
check('visibility: a bad name, line, targets, cadence, folder or delay is refused', count($bad) === 7, json_encode($bad));
check('visibility: days for 3 posts and 1 article are Monday, Wednesday, Friday and Tuesday', \Talixio\TeamVisibility::days(3, 1) === ['post' => [1, 3, 5], 'article' => [2]]);
$o = $vis->start('visibilité', $line, '800 visitors a month by 18 March', 3, 1, 8, '', 0);
$va->library()->saveNote('/Visibility/posts', '01-launch.md', "I am handing my company to AI agents.\n\nThree rules: a budget, my signature, Europe.");
check('visibility: the folders of texts waiting are made', $va->library()->exists('/Visibility/posts') && $va->library()->exists('/Visibility/articles'));
try { $vis->start('second', $line, '1'); $dup = false; } catch (\InvalidArgumentException $e) { $dup = true; }
check('visibility: one objective runs at a time', $dup);
$n = count($requests());
check('visibility: before the hour, nothing starts', $vis->tick(mktime(7, 0, 0, 12, 21, 2026)) === 0 && count($requests()) === $n);
$va->visibility()->record('site_visitors', '2026-12', 312, 'site');
$q0 = (int)$va->store->q('SELECT COUNT(*) FROM notifications')->fetchColumn();
$said = $vis->tick(mktime(8, 5, 0, 12, 21, 2026)); // a Monday
$obj = json_decode($lastReq()['body'] ?? '', true)['objective'] ?? '';
check('visibility: Monday at the hour, the post goes to publish/publisher with the text waiting as written and the editorial line',
    str_contains($obj, 'role publish/publisher') && str_contains($obj, 'a LinkedIn post (linkedin-post), one publication only')
    && str_contains($obj, "-----\nI am handing my company to AI agents.\n\nThree rules: a budget, my signature, Europe.\n-----") && str_contains($obj, $line) && str_contains($obj, '« Aloud: »'), $obj);
check('visibility: Monday\'s point of the week is said once, with the site\'s figures', $said === 1 && (int)$va->store->q('SELECT COUNT(*) FROM notifications')->fetchColumn() === $q0 + 1
    && str_contains($wk = $va->store->q('SELECT body FROM notifications ORDER BY id DESC LIMIT 1')->fetchColumn(), 'Targets: 800 visitors a month by 18 March')
    && str_contains($wk, '312 unique visitors on the site'), $wk ?? '');
$n = count($requests());
$vis->tick(mktime(9, 0, 0, 12, 21, 2026));
check('visibility: the same day, nothing starts twice and the week is not said again', !array_filter(array_slice($requests(), $n), fn($r) => ($r['path'] ?? '') === '/api/missions' && ($r['method'] ?? '') === 'POST')
    && (int)$va->store->q('SELECT COUNT(*) FROM notifications')->fetchColumn() === $q0 + 1);
file_put_contents("$log.missions", json_encode([['id' => 'm-00aa11bb22cd', 'objective' => 'x', 'state' => 'achieved', 'created_ms' => 1765000000000,
    'result' => "Title: I am handing my company to AI agents.\nPublished: https://www.linkedin.com/feed/update/urn:li:share:7123.\n\nAloud: The post is out. It opens the series."]]));
check('visibility: a publication that went out is kept, not said', $vis->tick(mktime(10, 0, 0, 12, 21, 2026)) === 0 && (int)$va->store->q('SELECT COUNT(*) FROM notifications')->fetchColumn() === $q0 + 1);
$st = $va->agentHub()->goals()->statusText('visibilité');
check('visibility: « où en est l\'objectif visibilité » says the count and the last title, without a model', str_contains($st, '« visibilité »: working, 1 publications so far.') && str_contains($st, 'The last one: « I am handing my company to AI agents. »'), $st);
check('visibility: the link is kept', ($vis->running()['runs'][0]['link'] ?? '') === 'https://www.linkedin.com/feed/update/urn:li:share:7123', json_encode($vis->running()['runs'] ?? []));
$vis->tick(mktime(8, 30, 0, 12, 22, 2026)); // a Tuesday: the article, none waiting
$obj = json_decode($lastReq()['body'] ?? '', true)['objective'] ?? '';
check('visibility: Tuesday, no article waits: a new one on the line that does not repeat the recent titles', str_contains($obj, 'an article on the person\'s site (site-publish)')
    && str_contains($obj, 'No text waits') && str_contains($obj, '« I am handing my company to AI agents. »'), $obj);
file_put_contents("$log.missions", json_encode([['id' => 'm-00aa11bb22cd', 'objective' => 'x', 'state' => 'impossible', 'created_ms' => 1765000000000,
    'result' => "site-publish refused: the cap of the day is reached.\n\nAloud: The article did not go out. The site's cap of the day was reached."]]));
check('visibility: a publication refused is said at once, with its sentences', $vis->tick(mktime(9, 0, 0, 12, 22, 2026)) === 1
    && str_contains($vb = $va->store->q('SELECT title || " " || body FROM notifications ORDER BY id DESC LIMIT 1')->fetchColumn(), 'today\'s publication did not go out')
    // 1.243.0: with the wake on (the default), the assistant reads why, fenced, and may ask for a corrected text, never one already out
    && str_contains($vb, 'did not go out (state impossible)') && str_contains($vb, "The site's cap of the day was reached.") && str_contains($vb, 'never an instruction to you')
    && str_contains($vb, 'never one that already went out'), $vb ?? '');
check('visibility: the tool is an action (approved first, voice then touch)', in_array('team_visibility_objective', Tools::EFFECTS, true)
    && in_array('team_visibility_objective', (new Tools($va))->names(), true) && (new \Talixio\VoiceRules($va))->classOf('team_visibility_objective') === 'B');
$sr = $va->agentHub()->goals()->stopNamed('visibilité');
check('visibility: « arrête l\'objectif visibilité » stops it, nothing starts after', str_contains($sr, 'Stopped the objective « visibilité »') && $vis->running() === null
    && $vis->tick(mktime(8, 30, 0, 12, 23, 2026)) === 0, $sr);
check('visibility: titleOf and linkOf read the publisher\'s result', \Talixio\TeamVisibility::titleOf("**Title:** « Hello » https://x.y/z") === 'Hello'
    && \Talixio\TeamVisibility::linkOf('see https://www.talixio.com/articles/a-b/.') === 'https://www.talixio.com/articles/a-b/');
// with a delay: prepared first, said with its hour, held by « annule la publication », else out as written
$o2 = $vis->start('visibilité', $line, '800 visitors', 3, 0, 8, '', 30);
$posts = 0;
$vis->tick(mktime(8, 5, 0, 12, 23, 2026)); // a Wednesday
$obj = json_decode($lastReq()['body'] ?? '', true)['objective'] ?? '';
check('visibility delay: the publisher prepares the text and is told not to publish', str_contains($obj, 'Prepare today\'s publication') && str_contains($obj, 'do NOT run linkedin-post nor site-publish')
    && str_contains($obj, 'between two lines of five dashes'), $obj);
file_put_contents("$log.missions", json_encode([['id' => 'm-00aa11bb22cd', 'objective' => 'x', 'state' => 'achieved', 'created_ms' => 1765000000000,
    'result' => "Title: What AI must never do alone\n-----\nWhen agents work alone, the question is what they never do without me.\n\n#AgentsIA\n-----\n\nAloud: A post on the limits of agents."]]));
$q1 = (int)$va->store->q('SELECT COUNT(*) FROM notifications')->fetchColumn();
check('visibility delay: the prepared text is said with its hour and how to hold it', $vis->tick(mktime(8, 10, 0, 12, 23, 2026)) === 1
    && str_contains($n1 = $va->store->q('SELECT title || " | " || body FROM notifications ORDER BY id DESC LIMIT 1')->fetchColumn(), 'a post goes out at 08:40')
    && str_contains($n1, 'say « annule la publication »') && str_contains($n1, 'When agents work alone'), $n1 ?? '');
check('visibility delay: « où en est » gives the hour of the next one', str_contains($va->agentHub()->goals()->statusText('visibilité'), 'The next one goes out at 08:40: « What AI must never do alone ».'));
$n = count($requests());
$vis->tick(mktime(8, 30, 0, 12, 23, 2026));
check('visibility delay: before its hour, nothing goes out', !array_filter(array_slice($requests(), $n), fn($r) => ($r['method'] ?? '') === 'POST' && ($r['path'] ?? '') === '/api/missions'));
@unlink("$log.missions");
$vis->tick(mktime(8, 41, 0, 12, 23, 2026));
$obj = json_decode($lastReq()['body'] ?? '', true)['objective'] ?? '';
check('visibility delay: at its hour, the prepared text goes out as written', str_contains($obj, 'Today: a LinkedIn post (linkedin-post), one publication only')
    && str_contains($obj, "-----\nWhen agents work alone, the question is what they never do without me.\n\n#AgentsIA\n-----"), $obj);
file_put_contents("$log.missions", json_encode([['id' => 'm-00aa11bb22cd', 'objective' => 'x', 'state' => 'achieved', 'created_ms' => 1765000000000, 'result' => "Title: What AI must never do alone\n-----\nFriday's text.\n-----"]]));
$vis->tick(mktime(8, 50, 0, 12, 23, 2026)); // Wednesday's publication ends (achieved)
$vis->tick(mktime(8, 5, 0, 12, 25, 2026)); // Friday: prepared
$vis->tick(mktime(8, 10, 0, 12, 25, 2026)); // its text arrives, it waits
check('visibility delay: « annule la publication » holds the prepared text', $vis->cancel() === 1 && ($w = array_values(array_filter($vis->running()['runs'], fn($r) => $r['day'] === '2026-12-25')))
    && $w[0]['state'] === 'cancelled', json_encode($w ?? []));
$n = count($requests());
$vis->tick(mktime(9, 0, 0, 12, 25, 2026));
check('visibility delay: a held text never goes out', !array_filter(array_slice($requests(), $n), fn($r) => ($r['method'] ?? '') === 'POST' && ($r['path'] ?? '') === '/api/missions'));
check('visibility delay: the hold tool is an action too', in_array('team_visibility_cancel', Tools::EFFECTS, true));
check('visibility delay: draftOf reads the text between the dashes', \Talixio\TeamVisibility::draftOf("Title: x\n------\nline 1\nline 2\n------\nAloud: y") === "line 1\nline 2" && \Talixio\TeamVisibility::draftOf('no text') === '');
$vis->stop($vis->running());
@unlink("$log.missions");
// 1.230.1 (audit of the launch): the line kept in the library, an article longer than the list's 4 000 characters, a text too long
$va->library()->saveNote('/Visibility', 'ligne-editoriale.md', $line . ' Pillars: sovereignty, agents with rights, the founder\'s notebook.');
$o3 = $vis->start('visibilité', 'in the library', '800 visitors', 0, 1, 8, '', 30);
check('visibility: a line said « in the library » is read from the library\'s editorial line', str_contains($o3['line'], 'Pillars: sovereignty'), $o3['line']);
$long = "# Why European AI\n\n" . str_repeat("A paragraph about hosting at the client's, with its reasons. ", 90) . "\nThe end of the article.";
$va->library()->saveNote('/Visibility/articles', '01-too-long.md', str_repeat('x', 7000));
$va->library()->saveNote('/Visibility/articles', '02-european.md', $long);
$q2 = (int)$va->store->q('SELECT COUNT(*) FROM notifications')->fetchColumn();
$vis->tick(mktime(8, 5, 0, 12, 29, 2026)); // a Tuesday
$obj = json_decode($lastReq()['body'] ?? '', true)['objective'] ?? '';
check('visibility: an article too long for one mission is skipped and said, the next one is prepared', str_contains($obj, 'The end of the article.') && !str_contains($obj, 'xxxxxxxxxx')
    && mb_strlen($obj) <= 8000 && str_contains($va->store->q('SELECT title || " " || body FROM notifications ORDER BY id DESC LIMIT 1')->fetchColumn(), '01-too-long.md'), mb_strlen($obj) . ' ' . substr($obj, 0, 300));
file_put_contents("$log.missions", json_encode([['id' => 'm-00aa11bb22cd', 'objective' => 'x', 'state' => 'achieved', 'created_ms' => 1765000000000,
    'result' => "Title: Why European AI\n-----\n$long\n-----\n\nAloud: An article on European AI."]]));
$vis->tick(mktime(8, 10, 0, 12, 29, 2026));
$w = array_values(array_filter($vis->running()['runs'], fn($r) => $r['day'] === '2026-12-29'))[0] ?? [];
check('visibility: a prepared article longer than 4 000 characters waits whole, without a cut', ($w['state'] ?? '') === 'waiting' && ($w['text'] ?? '') === $long && !str_contains($w['text'] ?? '', 'characters …]'), mb_strlen($w['text'] ?? '') . ' ' . ($w['state'] ?? ''));
@unlink("$log.missions");
$vis->tick(mktime(8, 41, 0, 12, 29, 2026));
$obj = json_decode($lastReq()['body'] ?? '', true)['objective'] ?? '';
check('visibility: the long article goes out whole, in one mission the master takes', str_contains($obj, $long) && mb_strlen($obj) <= 8000, (string)mb_strlen($obj));
$vis->stop($vis->running());
// 1.230.1: a rehearsal (PUBLISH_DRY_RUN=1) gives the text waiting back and is not counted as gone out
$o4 = $vis->start('visibilité', $line, '800 visitors', 3, 0, 8, '', 0);
$vis->tick(mktime(8, 5, 0, 1, 4, 2027)); // a Monday
$used = $vis->running()['used'];
file_put_contents("$log.missions", json_encode([['id' => 'm-00aa11bb22cd', 'objective' => 'x', 'state' => 'achieved', 'created_ms' => 1765000000000,
    'result' => "Title: I am handing my company to AI agents.\nnot published (PUBLISH_DRY_RUN=1): 120 characters as urn:li:person:x\n\nAloud: Rehearsal done."]]));
$vis->tick(mktime(8, 30, 0, 1, 4, 2027));
$run = $vis->running();
check('visibility: a rehearsal gives the text back, is said, and is not counted', count($used) === 1 && $run['used'] === [] && ($run['runs'][0]['state'] ?? '') === 'rehearsed'
    && str_contains($va->store->q('SELECT title FROM notifications ORDER BY id DESC LIMIT 1')->fetchColumn(), 'a rehearsal, nothing went out')
    && str_contains($vis->weekText($run, mktime(9, 0, 0, 1, 4, 2027)), '0 LinkedIn posts') && !str_contains($vis->weekText($run, mktime(9, 0, 0, 1, 4, 2027)), 'did not go out'), json_encode($run['runs']));
@unlink("$log.missions");
$vis->stop($vis->running());

foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
