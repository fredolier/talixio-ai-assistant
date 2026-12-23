<?php
declare(strict_types=1);
// 1.234.3: the routes ask the services, they write no SQL; the objectives' rows are changed by Goals alone.
require_once __DIR__ . '/../helpers.php';

use Talixio\{App, Config};

$web = [];
foreach (file(dirname(__DIR__, 2) . '/src/Web/Web.php') as $i => $l) if (preg_match('/->q\(|->db\b|\b(SELECT .+ FROM|INSERT INTO|DELETE FROM|UPDATE \w+ SET)\b/', $l)) $web[] = $i + 1;
check('SQL: none in Web.php', $web === [], implode(' ', $web));
$goals = [];
foreach (src_files() as $f) if (basename($f) !== 'Goals.php') foreach (file($f) as $i => $l) if (preg_match('/\b(INTO|UPDATE|DELETE FROM) agent_goals\b/', $l)) $goals[] = basename($f) . ':' . ($i + 1);
check('SQL: only Goals changes an objective', $goals === [], implode(' ', $goals));

$d = test_dir('sqlplaces');
putenv("TALIXIO_DATA_DIR=$d");
$app = new App(Config::fromEnv());
putenv('TALIXIO_DATA_DIR');
$st = $app->store;
$home = (int)$app->spaces()->save(['name' => 'Home'])['id'];
$a = $st->addMessage('user', 'web', 'first, 50 % done'); $h = $st->addMessage('user', 'web', 'at home, 50 % too', null, [], $home); $b = $st->addMessage('assistant', 'web', 'second');
check('messages: one by its number, null when it is gone', $st->message($a)['content'] === 'first, 50 % done' && $st->message(9999) === null);
check('messages: the first of a space, 0 for an empty one', $st->firstMessageId(0) === $a && $st->firstMessageId($home) === $h && $st->firstMessageId(9999) === 0);
check('messages: what follows, in the same space', array_column($st->messagesFollowing($a, 0), 'id') === [$b] && $st->messagesFollowing($h, $home) === []);
check('messages: counted in every space', $st->countMessages() === 3 && $st->countMessages($a) === 2);
check('messages: found by a pattern, in one space, « % » taken as it is', array_column($st->messagesLike(['%50 \\% done%', '%second%'], 0, 5), 'id') === [$b, $a] && $st->messagesLike(['%50 \\% d%'], $home, 5) === []
    && count($st->messagesLike(['%50 \\% done%', '%second%'], 0, 1)) === 1);

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
