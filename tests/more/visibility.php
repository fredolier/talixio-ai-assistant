<?php
declare(strict_types=1);
// 1.202.0 (PRD J5-4c): the Business pilot's visibility figures: the site's own figures (GET /_stats), LinkedIn said by
// the person (its member analytics are for approved tools only), GitHub stars; against monthly targets; read aloud
// without a model; LinkedIn asked on Mondays when a target is set.
require_once __DIR__ . '/../helpers.php';
use Talixio\App;
use Talixio\Visibility;
use Talixio\Tools;

$d = test_dir('visibility');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS', 'TALIXIO_SITE_STATS_URL', 'TALIXIO_SITE_STATS_KEY',
    'TALIXIO_VISIBILITY_TARGETS', 'TALIXIO_VISIBILITY_GITHUB', 'TALIXIO_VISIBILITY_GITHUB_API'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
$port = free_port(); $log = "$d/fake.log"; touch($log);
$p = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/../fakes/site_stats.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, ['TALIXIO_FAKE_LOG' => $log, 'PATH' => getenv('PATH')]);
register_shutdown_function(function () use ($p) { proc_terminate($p); proc_close($p); });
wait_port($port);
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
putenv("TALIXIO_SITE_STATS_URL=http://127.0.0.1:$port/_stats"); putenv('TALIXIO_SITE_STATS_KEY=stats-key');
putenv('TALIXIO_VISIBILITY_TARGETS=site_visitors=800; linkedin_impressions=20 000; bogus=3'); putenv('TALIXIO_VISIBILITY_GITHUB=acme/app, acme/site, ../x');
putenv("TALIXIO_VISIBILITY_GITHUB_API=http://127.0.0.1:$port");
$app = App::fromEnv(); $app->cfg->notify = [];
$v = $app->visibility();

check('visibility: the targets are read, unknown figures left out', $v->targets() === ['site_visitors' => 800, 'linkedin_impressions' => 20000], json_encode($v->targets()));
$cases = ['impressions LinkedIn : 4 200' => [4200, ''], 'Talia, LinkedIn cette semaine 1.500 impressions' => [1500, 'this'], '3000 impressions sur LinkedIn la semaine dernière' => [3000, 'last'],
    'LinkedIn impressions: 900 last week' => [900, 'last'], 'combien d\'impressions LinkedIn ?' => null, 'LinkedIn' => null, 'impressions LinkedIn : beaucoup' => null];
$bad = []; foreach ($cases as $t => $want) if (Visibility::parseSaid($t) !== $want) $bad[] = $t . ' => ' . json_encode(Visibility::parseSaid($t));
check('visibility: a LinkedIn figure said is understood, a question is not taken for one', !$bad, implode(' | ', $bad));
check('visibility: « les chiffres de visibilité » is the ask', Visibility::isAsk('Les chiffres de visibilité ?') && Visibility::isAsk('où en est la visibilité') && !Visibility::isAsk('visibilité du site web'));

$now = mktime(10, 0, 0, 12, 14, 2026); // a Monday
check('visibility: said on a Monday without a week, it is last week\'s', str_contains($v->said(4200, '', $now), 'week 50'));
$v->said(3800, 'this', $now + 3 * 86400);
check('visibility: the month adds up the weeks said', $v->month('linkedin_impressions', '2026-12') === 8000 && $v->month('linkedin_impressions', '2026-11') === null);

check('visibility: the site and the stars are fetched once a day', $v->tick($now) === 3 && $v->tick($now + 3600) === 0);
$req = array_map(fn($l) => json_decode($l, true), array_values(array_filter(explode("\n", (string)file_get_contents($log)))));
check('visibility: the site\'s figures are asked with its read-only token', $req[0]['uri'] === '/_stats' && $req[0]['auth'] === 'Bearer stats-key', json_encode($req));
check('visibility: only the repositories well named are read, without the site\'s token', count($req) === 3 && $req[1]['uri'] === '/repos/acme/app' && $req[2]['auth'] === '', json_encode($req));
check('visibility: the figures are kept for the month', $v->month('site_visitors', '2026-12') === 312 && $v->month('site_pageviews', '2026-12') === 1045 && $v->month('github_stars', '2026-12') === 25);
$t = $v->text(true, $now);
check('visibility: read aloud against the targets, without a model', str_contains($t, '312 unique visitors on the site (target 800)') && str_contains($t, '8 000 LinkedIn impressions (target 20 000)')
    && str_contains($t, '25 GitHub stars') && str_contains($t, '1 045 pages viewed') && str_contains($t, 'Most read: /articles/fleet/ (220), / (180).'), $t);

// Monday 09:00: the LinkedIn figure is asked when last week's was not said (it was here: nothing); two weeks later it is
$n0 = (int)$app->store->q('SELECT COUNT(*) FROM notifications')->fetchColumn();
$v->tick($now);
check('visibility: last week said, nothing asked', (int)$app->store->q('SELECT COUNT(*) FROM notifications')->fetchColumn() === $n0);
$v->tick($now + 14 * 86400); $v->tick($now + 14 * 86400 + 600);
$last = $app->store->q('SELECT title FROM notifications ORDER BY id DESC LIMIT 1')->fetch();
check('visibility: not said, asked once on Monday', (int)$app->store->q('SELECT COUNT(*) FROM notifications')->fetchColumn() === $n0 + 1 && $last['title'] === 'LinkedIn: last week\'s impressions?', json_encode($last));

// through the chat, without the model; the tool reads the same
$r = $app->agent()->chat('web', 'impressions LinkedIn : 5 000 cette semaine');
check('visibility: said in the chat, recorded without the model', str_starts_with($r, 'Noted: 5 000 LinkedIn impressions'), $r);
check('visibility: the tool is a read', in_array('visibility', \Talixio\Tools::READS, true) && str_contains($app->tools->run('visibility', []), 'This month:'));
$app->cfg->siteStatsKey = 'wrong';
$err = null; try { $v->fetchSite($now); } catch (\RuntimeException $e) { $err = $e->getMessage(); }
check('visibility: a refused key is said, nothing recorded over the month\'s figure', $err !== null && str_contains($err, '401') && $v->month('site_visitors', '2026-12') === 312, (string)$err);
$app->cfg->siteStatsUrl = 'http://example.com';
$err = null; try { $v->fetchSite($now); } catch (\RuntimeException $e) { $err = $e->getMessage(); }
check('visibility: a plain-http address outside this machine is refused before anything is sent', $err !== null && str_contains($err, 'https'));

foreach ($saved as $k => $val) putenv($val === false ? $k : "$k=$val");

// 1.210.0 (security review): the « most read » paths come from the site's access log, written by any visitor: what the
// visibility tool returns counts as written by others, so the next act asks
check('visibility: the tool\'s figures count as written by others (most-read paths come from visitors)', in_array('visibility', Tools::READS, true) && Tools::untrustedSource('visibility'));
