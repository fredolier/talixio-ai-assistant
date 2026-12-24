<?php
declare(strict_types=1);
// The routes that other machines call (a signed alert, another person's assistant, an app handed over), and the pages of
// apps, gestures and masked values, driven through a real server: codes, refusals and what is left in the store.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Apps};

$dir = test_dir('webapi');
$secret = bin2hex(random_bytes(16)); $mine = bin2hex(random_bytes(32)); $theirs = bin2hex(random_bytes(32));
$linked = [['id' => 'home', 'name' => 'Private', 'url' => 'https://home.example/home/', 'key' => $theirs]];
$web = web_app($dir, ['TALIXIO_WEB_PASSWORD' => 'pw', 'TALIXIO_INFRA_ALERT_SECRET' => $secret, 'TALIXIO_PUBLIC_URL' => 'https://work.example',
    'TALIXIO_INSTANCE' => 'work', 'TALIXIO_SSO_KEY' => $mine, 'TALIXIO_LINKS' => json_encode($linked)]);
$code = fn(array $r): int => $r['_code'];

// ---- nothing of this answers without a session (the public routes have their own secret, below)
foreach ([['/api/apps', null], ['/api/apps/example', ['key' => 'ovh']], ['/api/apps/1/approve', []], ['/api/apps/1/frame', null], ['/api/pii', null], ['/api/pii/switch', ['on' => false]],
          ['/api/gestures/1/done', []], ['/api/federation', null], ['/api/federation/invite', []], ['/api/federation/revoke', ['peer' => 1]]] as [$p, $b])
    check("web api: $p needs a session", $code($web($p, $b, 'nobody')) === 401);
check('web api: signed in', !empty($web('/api/login', ['password' => 'pw'])['ok']));

// ---- a signed alert of the fleet's monitoring
$alert = function (array $e, ?string $key = null) use ($web, $secret): array {
    return $web('/api/infra/alert', $e, 'nobody', '', ['X-Talixio-Signature: sha256=' . hash_hmac('sha256', json_encode($e), $key ?? $secret)]);
};
$down = ['event' => 'host.status_changed', 'hostname' => 'web-1', 'at' => time(), 'from' => 'ok', 'to' => 'critical', 'reasons' => ['disk full']];
check('web api: an alert signed with another key is refused', $code($alert($down, str_repeat('x', 32))) === 403);
check('web api: an alert without a signature is refused', $code($web('/api/infra/alert', $down, 'nobody')) === 403);
check('web api: a signed alert is taken', $code($alert($down)) === 200);
check('web api: ... once', $code($alert($down)) === 409);
check('web api: an old alert is refused', $code($alert(['at' => time() - 3600] + $down)) === 409);
check('web api: another event is not an alert', $code($alert(['event' => 'host.deleted'] + $down)) === 400);
$first = ['event' => 'host.status_changed', 'hostname' => 'web-2', 'at' => time(), 'to' => 'ok'];
check('web api: an alert that says no previous state is taken', $code($alert($first)) === 200);
check('web api: an alert is posted, never read', $code($web('/api/infra/alert', null, 'nobody')) === 405);

// ---- apps
$list = $web('/api/apps');
check('web api: the apps, with the examples', $code($list) === 200 && $list['apps'] === [] && count($list['examples']) === count(Apps::EXAMPLES));
$ex = $web('/api/apps/example', ['key' => $list['examples'][0]['key']]);
check('web api: an example is an app you chose: approved', ($ex['app']['status'] ?? '') === 'approved', $ex['_raw']);
check('web api: no such example', $code($web('/api/apps/example', ['key' => 'none'])) === 404);
$blocks = $web('/api/apps/blocks');
check('web api: the blocks of a dashboard', $code($blocks) === 200 && isset($blocks['blocks'][0]['key'], $blocks['blocks'][0]['on']));
$board = $web('/api/apps/dashboard', ['title' => 'My figures', 'blocks' => [$blocks['blocks'][0]['key']]]);
check('web api: a dashboard is saved', $code($board) === 200 && ($web("/api/apps/{$board['app']['id']}")['dashboard'] ?? false) === true, $board['_raw']);
check('web api: a dashboard without a block is refused', $code($web('/api/apps/dashboard', ['title' => 'Empty', 'blocks' => ['nothing']])) === 400);

$pkg = ['format' => Apps::PACKAGE, 'name' => 'Counter', 'html' => '<b id="n">0</b>', 'script' => 'talixio.load("n");',
    'sources' => [['name' => 'cards', 'type' => 'tasks'], ['name' => 'gone', 'type' => 'file', 'path' => '/Nowhere/none.csv']]];
check('web api: a file that is not an app is refused', $code($web('/api/apps/import', ['format' => 'zip'])) === 400);
check('web api: an app that calls the network is refused', $code($web('/api/apps/import', ['script' => 'fetch("https://evil.example")'] + $pkg)) === 400);
$app = $web('/api/apps/import', $pkg)['app'] ?? [];
$id = (int)($app['id'] ?? 0);
check('web api: an imported app waits for approval, without the file missing here', ($app['status'] ?? '') === 'pending' && count($app['sources']) === 1 && $app['origin']['dropped'][0]['path'] === '/Nowhere/none.csv');
$frame = $web("/api/apps/$id/frame");
check('web api: ... its code does not run before', $code($frame) === 403 && !str_contains($frame['_raw'], 'talixio.load') && str_contains($frame['_headers']['content-security-policy'] ?? '', 'sandbox'));
check('web api: ... and it reads nothing', $code($web("/api/apps/$id/data", ['name' => 'cards'])) === 400);
check('web api: approved', ($web("/api/apps/$id/approve", [])['app']['status'] ?? '') === 'approved');
$frame = $web("/api/apps/$id/frame"); $csp = $frame['_headers']['content-security-policy'] ?? '';
preg_match("/'nonce-([^']+)'/", $csp, $nonce);
check('web api: an approved app runs, without network, in its own origin', $code($frame) === 200 && str_contains($frame['_raw'], 'talixio.load')
    && str_contains($csp, "connect-src 'none'") && str_contains($csp, "frame-ancestors 'self'") && str_contains($csp, 'sandbox allow-scripts') && !str_contains($csp, 'allow-same-origin'));
check('web api: ... its scripts under a nonce, new each time', isset($nonce[1]) && str_contains($frame['_raw'], $nonce[1]) && !str_contains($web("/api/apps/$id/frame")['_headers']['content-security-policy'], $nonce[1]));
check('web api: ... reads its source', $code($web("/api/apps/$id/data", ['name' => 'cards'])) === 200);
check('web api: ... and no other', $code($web("/api/apps/$id/data", ['name' => 'mail'])) === 400);
$web("/api/apps/$id/state", ['key' => 'n', 'value' => 3, 'write' => true]);
check('web api: an app keeps its state', ($web("/api/apps/$id/state", ['key' => 'n'])['result'] ?? null) === 3);
check('web api: ... under a plain key', $code($web("/api/apps/$id/state", ['key' => '../n', 'value' => 1, 'write' => true])) === 400);
check('web api: its package leaves without its state', !str_contains($web("/api/apps/$id/package")['_raw'], '"n":3') && ($web("/api/apps/$id/package")['package']['name'] ?? '') === 'Counter');
check('web api: a verb the app routes do not have', $code($web("/api/apps/$id/approve")) === 405);
check('web api: no such app', $code($web('/api/apps/999')) === 404 && $code($web('/api/apps/999/frame')) === 404 && $code($web('/api/apps/999/approve', [])) === 400 && $code($web('/api/apps/x')) === 404);

// ---- an app handed to a linked assistant, and one that comes from it
$ticket = $web("/api/apps/$id/send-ticket", ['to' => 'home']);
check('web api: a ticket to send an app names the linked assistant', ($ticket['url'] ?? '') === 'https://home.example/home/api/apps/receive' && ($ticket['name'] ?? '') === 'Private');
check('web api: no ticket for an assistant that is not linked', $code($web("/api/apps/$id/send-ticket", ['to' => 'zed'])) === 400);
$b64 = fn(string $r): string => rtrim(strtr(base64_encode($r), '+/', '-_'), '=');
$sign = function (string $purpose, string $key) use ($b64): string {
    $p = $b64(json_encode(['f' => 'home', 't' => 'work', 'e' => time() + 60, 'n' => bin2hex(random_bytes(12)), 'p' => $purpose]));
    return "$p." . $b64(hash_hmac('sha256', $p, $key, true));
};
$receive = fn(string $t, array $headers = [], array $body = ['name' => 'Sent']) => $web('/api/apps/receive?t=' . $t, $body + $pkg, 'nobody', '', $headers);
$t = $sign('app', $mine);
$in = $receive($t, ['Origin: https://home.example']);
check('web api: an app from the linked assistant arrives, to approve', ($in['app']['status'] ?? '') === 'pending' && ($in['app']['origin']['from'] ?? '') === 'Private', $in['_raw']);
check('web api: ... its page may read the answer', ($in['_headers']['access-control-allow-origin'] ?? '') === 'https://home.example');
check('web api: a ticket serves once', $code($receive($t)) === 403);
check('web api: a ticket for something else is refused', $code($receive($sign('import', $mine))) === 403);
check('web api: a ticket signed with another key is refused', $code($receive($sign('app', $theirs))) === 403);
check('web api: another site is not let in', !isset($receive($sign('app', $mine), ['Origin: https://evil.example'])['_headers']['access-control-allow-origin']));
check('web api: a broken package is refused', $code($receive($sign('app', $mine), [], ['format' => 'zip'])) === 400);
$pre = $web('/api/apps/receive', null, 'nobody', 'OPTIONS', ['Origin: https://home.example']);
check('web api: the browser\'s first question is answered', $code($pre) === 204 && ($pre['_headers']['access-control-allow-methods'] ?? '') === 'POST');
check('web api: an app is posted, never read', $code($web('/api/apps/receive', null, 'nobody')) === 405);
check('web api: an app is deleted', !empty($web("/api/apps/$id/delete", [])['ok']) && $code($web("/api/apps/$id")) === 404);

// ---- another person's assistant: the one-time code, then its own secret
$peer = fn(string $path, ?array $body, string $bearer = '', string $method = '') => $web("/api/federation/$path", $body, 'nobody', $method, $bearer === '' ? [] : ["Authorization: Bearer $bearer"]);
$inv = $web('/api/federation/invite', ['give' => ['digest', 'mail']]);
check('web api: an invitation gives the digest only', ($inv['give'] ?? []) === ['digest'], $inv['_raw']);
$c = json_decode((string)base64_decode(strtr(substr($inv['invite'], 5), '-_', '+/')), true)['c'];
$hello = ['code' => $c, 'name' => 'Bob', 'url' => 'https://bob.example', 'secret' => bin2hex(random_bytes(32))];
check('web api: a wrong code does not pair', $code($peer('pair', ['code' => str_repeat('0', 32)] + $hello)) === 403);
check('web api: a short secret does not pair', $code($peer('pair', ['secret' => 'abc'] + $hello)) === 400);
check('web api: an address in clear does not pair', $code($peer('pair', ['url' => 'http://bob.example'] + $hello)) === 400);
$paired = $peer('pair', $hello); $key = (string)($paired['secret'] ?? '');
check('web api: the code pairs, and gives the secret', $code($paired) === 200 && strlen($key) === 64);
check('web api: ... once', $code($peer('pair', $hello)) === 403);
foreach (['push' => ['kind' => 'message', 'body' => 'hi'], 'pull' => null, 'queries' => null, 'ask' => ['query' => 1], 'bye' => []] as $p => $b)
    check("web api: federation/$p refuses a wrong secret", $code($peer($p, $b, str_repeat('a', 64))) === 401 && $code($peer($p, $b)) === 401);
$msg = ['mid' => 'abcdef0123456789', 'kind' => 'message', 'title' => 'Hello', 'body' => 'See you at 5'];
check('web api: a message arrives', $code($peer('push', $msg, $key)) === 200 && ($web('/api/federation')['inbox'][0]['body'] ?? '') === 'See you at 5');
check('web api: ... once', ($peer('push', $msg, $key)['duplicate'] ?? false) === true && count($web('/api/federation')['inbox']) === 1);
check('web api: a kind that is not accepted is refused', $code($peer('push', ['kind' => 'command', 'body' => 'rm'], $key)) === 403);
$pull = $peer('pull?view=1', null, $key);
check('web api: the digest is read by the one it was given to', $code($pull) === 200 && isset($pull['digest']));
check('web api: no question is offered by default', ($peer('queries', null, $key)['queries'] ?? null) === [] && $code($peer('ask', ['query' => 1], $key)) === 403);
check('web api: a verb the federation does not have', $code($peer('pull', [], $key)) === 405 && $code($peer('push', null, $key)) === 405);
$pid = (int)$web('/api/federation')['peers'][0]['id'];
$web('/api/federation/permissions', ['peer' => $pid, 'give' => [], 'accept' => []]);
check('web api: permissions taken back count at once', !isset($peer('pull?view=1', null, $key)['digest']) && $code($peer('push', ['mid' => 'aaaaaaaaaaaaaaaa'] + $msg, $key)) === 403);
check('web api: goodbye', $code($peer('bye', [], $key)) === 200 && $web('/api/federation')['peers'] === [] && $code($peer('pull', null, $key)) === 401);

// ---- masked values
$pii = $web('/api/pii/add', ['text' => 'Zorglub Industries', 'type' => 'ORG']);
$eid = (int)($pii['item']['id'] ?? 0);
check('web api: a value masked by hand', $eid > 0 && $pii['item']['source'] === 'manual', $pii['_raw']);
check('web api: ... found in the list', ($web('/api/pii?q=Zorglub')['matched'] ?? 0) === 1 && ($web('/api/pii?q=Nobody')['matched'] ?? 1) === 0);
check('web api: ... its rule for the models', ($web("/api/pii/$eid/policy", ['policy' => 'send'])['item']['policy'] ?? '') === 'send' && $code($web("/api/pii/$eid/policy", ['policy' => 'leak'])) === 400);
$other = (int)$web('/api/pii/add', ['text' => 'Zorglub Ind.', 'type' => 'ORG'])['item']['id'];
$merged = $web("/api/pii/$other/merge", ['into' => $eid]);
check('web api: two values that are one', in_array('Zorglub Ind.', $merged['item']['forms'] ?? [], true) && $code($web("/api/pii/$eid/merge", ['into' => $eid])) === 400);
check('web api: a type that does not exist is refused', $code($web('/api/pii/add', ['text' => 'Something', 'type' => 'SECRET'])) === 400);
check('web api: words never masked', ($web('/api/pii/never', ['words' => [' Talixio ', 'Talixio', 'x']])['never'] ?? []) === ['Talixio']);
check('web api: the switch and its progress', isset($web('/api/pii/switch', ['on' => true])['progress']) && isset($web('/api/pii/progress')['left']));
check('web api: the table is not emptied while masking is on', $code($web('/api/pii/forget', [])) === 400 && ($web('/api/pii')['total'] ?? 0) > 0);
check('web api: the name lists say their state', $code($web('/api/pii/dict')) === 200);
check('web api: what the model reads of a file that is not there', $code($web('/api/pii/model/999')) === 404 && $code($web('/api/pii/nothing')) === 404);

// ---- gestures kept for you
$g = with_env(['TALIXIO_DATA_DIR' => $dir, 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none'], function () {
    $gs = App::fromEnv()->gestures();
    return [$gs->prepare(['title' => 'Merge it', 'link' => 'javascript:alert(1)'], 'test'), $gs->prepare(['command' => 'git push'], 'test')];
});
check('web api: a gesture never carries a script as its link', ($g[0]['link'] ?? '') === '');
check('web api: the gestures that wait', count($web('/api/gestures')['waiting'] ?? []) === 2);
check('web api: one done, one dropped', $code($web("/api/gestures/{$g[0]['id']}/done", [])) === 200 && $code($web("/api/gestures/{$g[1]['id']}/drop", [])) === 200 && $web('/api/gestures')['waiting'] === []);
check('web api: a gesture that is not there', $code($web('/api/gestures/999/done', [])) === 404);

