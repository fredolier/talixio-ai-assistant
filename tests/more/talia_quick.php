<?php
declare(strict_types=1);
// 1.200.0: Talia's « Quick answers »: what is said aloud may go to the fast tier; only what is said aloud, only « fast ».
require_once __DIR__ . '/../helpers.php';

$d = test_dir('talia-quick');
$web = web_app($d, ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123']);
$web('/api/login', ['password' => 'a-long-password-123']);
$tierOf = function (array $body) use ($web): string {
    $r = $web('/api/chat', $body + ['stream' => true]);
    if (!preg_match_all('/^event: done\ndata: (.*)$/m', $r['_raw'], $m)) return 'no done: ' . substr($r['_raw'], 0, 200);
    $done = json_decode(end($m[1]), true);
    foreach (array_reverse($done['messages'] ?? []) as $msg) if ($msg['role'] === 'assistant') return (string)($msg['meta']['tier'] ?? '?');
    return 'no answer';
};
check('talia quick: said aloud with « Quick answers », the fast tier answers', ($t = $tierOf(['text' => 'bonjour', 'voice' => true, 'tier' => 'fast'])) === 'fast', $t);
check('talia quick: said aloud without it, not the fast tier (the usual choice)', ($t = $tierOf(['text' => 'bonjour', 'voice' => true])) !== 'fast' && !str_starts_with($t, 'no '), $t);
check('talia quick: typed, a tier asked is not taken', ($t = $tierOf(['text' => 'bonjour', 'tier' => 'fast'])) !== 'fast' && !str_starts_with($t, 'no '), $t);
check('talia quick: only « fast » can be asked (no deep, no other name)', ($t = $tierOf(['text' => 'bonjour', 'voice' => true, 'tier' => 'deep'])) !== 'fast' && !str_starts_with($t, 'no '), $t);
