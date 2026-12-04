<?php
declare(strict_types=1);
// 1.72.4 (FrankenPHP step 1a, docs/design/frankenphp.md): nothing a request does may change the whole process.
// php -S runs each request in a process of its own; FrankenPHP runs them as threads of one process. Two calls changed
// the process for every request beside them:
// - Settings::apply put the saved settings into the process environment with putenv() on every request. PHP undoes
//   a request's putenv() when that request ends, so under threads one request ending put the config file's value back
//   while another was still reading the saved one.
// - JsonFile::write switched the process umask around its write, so a file another thread created in that window got
//   the wrong mode.
// Now the saved settings live in the request's own memory (Env), and JsonFile makes its temporary file private with
// chmod before writing anything to it. The concurrency check at the end runs against php -S for now; 1.72.6 runs it
// against FrankenPHP as well.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, ClaudeCodeProvider, Env, JsonFile, Settings, ShellClaudeCli, Tier};

$root = dirname(__DIR__, 2);
$src = implode("\n", array_map(fn($f) => (string)file_get_contents($f), glob("$root/src/*.php")));
$code = (string)preg_replace('#^\s*(//|\*|/\*).*$#m', '', $src); // the code, not its comments
check('threadsafe: no putenv() in the app: a threaded server shares one environment between requests', !preg_match('/\bputenv\s*\(/', $code));
check('threadsafe: no umask() in the app: a threaded server shares one umask between requests', !preg_match('/\bumask\s*\(/', $code));

// a saved setting reaches the app, and the process environment is left as it was
$d = test_dir('threadsafe');
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
putenv('TALIXIO_MODEL'); putenv('TALIXIO_TIMEZONE=Europe/Paris'); putenv('ANTHROPIC_API_KEY');
check('threadsafe: Env is there', class_exists(Env::class));
Settings::save($d, ['TALIXIO_MODEL' => 'saved-model', 'TALIXIO_TIMEZONE' => 'Europe/Berlin', 'ANTHROPIC_API_KEY' => 'sk-ant-saved']);
$app = App::fromEnv();
check('threadsafe: a saved setting wins over the environment, as before', $app->cfg->tiers['standard']->model === 'saved-model' && $app->cfg->timezone === 'Europe/Berlin',
    $app->cfg->tiers['standard']->model . ' ' . $app->cfg->timezone);
check('threadsafe: the process environment is not changed by it', getenv('TALIXIO_MODEL') === false && getenv('TALIXIO_TIMEZONE') === 'Europe/Paris' && getenv('ANTHROPIC_API_KEY') === false);
check('threadsafe: the settings page still says where each value comes from', (function () use ($d) {
    $f = array_column(array_merge(...array_column(Settings::describe($d), 'fields')), null, 'key');
    return $f['TALIXIO_MODEL']['source'] === 'app' && $f['TALIXIO_MODEL']['value'] === 'saved-model' && $f['TALIXIO_TIMEZONE']['source'] === 'app'
        && $f['TALIXIO_LANG']['source'] !== 'app';
})());
// the Claude Code CLI still gets a key saved in the app (it read it from the process environment before)
$env = (new ClaudeCodeProvider('claude', $app->cfg->tiers['standard'], false, 'talixio'))->env();
check('threadsafe: the Claude Code CLI still gets the key saved in the app', ($env['ANTHROPIC_API_KEY'] ?? '') === 'sk-ant-saved' && ($env['TALIXIO_DATA_DIR'] ?? '') === $d);
// an override removed: the environment's value again, at once
Settings::save($d, [], ['TALIXIO_TIMEZONE']);
$app = App::fromEnv();
check('threadsafe: a reset setting falls back to the environment', $app->cfg->timezone === 'Europe/Paris', $app->cfg->timezone);

// JsonFile: private from its first byte, whatever the umask, and the umask untouched
$old = umask(0);
JsonFile::write("$d/t.json", ['a' => 1]);
$seen = null;
JsonFile::$failHook = function () use (&$seen, $d) { $seen = umask(); umask($seen); };
JsonFile::write("$d/t2.json", ['b' => 2]);
JsonFile::$failHook = null;
check('threadsafe: a JSON file is written 0600 with a zero umask', (fileperms("$d/t.json") & 0777) === 0600 && JsonFile::read("$d/t.json") === ['a' => 1]);
check('threadsafe: JsonFile leaves the process umask alone', umask() === 0 && $seen === 0);
umask($old);

// 20 requests at once: settings saved and read, JSON files written, nothing crosses from one request to another
$dw = "$d/w"; @mkdir($dw, 0777, true);
$web = web_app($dw, ['TALIXIO_WEB_PASSWORD' => 'pw', 'PHP_CLI_SERVER_WORKERS' => '8']);
$port = (int)(new ReflectionFunction($web))->getStaticVariables()['port'];
$web('/api/login', ['password' => 'pw']);
$cookie = (string)file_get_contents("$dw/ck-a");
$mh = curl_multi_init(); $hs = [];
for ($i = 0; $i < 20; $i++) {
    $save = $i % 2 === 0;
    $ch = curl_init("http://127.0.0.1:$port/api/settings");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => "$dw/ck-a", CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => ['X-Talixio: 1', 'Content-Type: application/json']]
        + ($save ? [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode(['changes' => ['TALIXIO_HISTORY_MESSAGES' => (string)(20 + $i)]])] : []));
    curl_multi_add_handle($mh, $ch); $hs[$i] = $ch;
}
do { $st = curl_multi_exec($mh, $running); if ($running) curl_multi_select($mh, 1); } while ($running && $st === CURLM_OK);
$codes = []; $bad = [];
foreach ($hs as $i => $ch) {
    $codes[$i] = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $r = json_decode((string)curl_multi_getcontent($ch), true);
    $v = array_column(array_merge(...array_column($r['groups'] ?? [], 'fields')), 'value', 'key')['TALIXIO_HISTORY_MESSAGES'] ?? null;
    // a request sees its own save, or one of the others: never a value nobody saved
    if (!is_string($v) || ($v !== '' && !in_array((int)$v, range(20, 38, 2), true))) $bad[$i] = $v;
    curl_multi_remove_handle($mh, $ch);
}
curl_multi_close($mh);
check('threadsafe: 20 requests at once all answer', count(array_filter($codes, fn($c) => $c === 200)) === 20, json_encode($codes));
check('threadsafe: each sees a value someone saved, none another', $bad === [], json_encode($bad));
$final = (Settings::load($dw))['TALIXIO_HISTORY_MESSAGES'] ?? '';
check('threadsafe: the saved file holds one of the values saved', in_array((int)$final, range(20, 38, 2), true), (string)$final);
$loose = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dw, FilesystemIterator::SKIP_DOTS)) as $f) {
    if ($f->isFile() && str_ends_with($f->getFilename(), '.json') && (fileperms($f->getPathname()) & 0077)) $loose[] = substr($f->getPathname(), strlen($dw));
}
check('threadsafe: every JSON file the server wrote is private', $loose === [], implode(' ', $loose));
check('threadsafe: the server logged no PHP error', !preg_match('/PHP (Fatal|Warning)/', (string)@file_get_contents("$dw/web.log")), (string)@file_get_contents("$dw/web.log"));

// 1.72.8: the delegated Claude Code session (ShellClaudeCli, a detached `claude -p`) gets the same environment as the
// chat's Claude Code (ClaudeCodeProvider::env): the key saved in the app (no longer in the process environment since
// 1.72.4), never the billing keys, and an AI account's subscription token instead of the API key.
$fake = "$d/claude-env"; file_put_contents($fake, "#!/bin/sh\nenv > \"\$PWD/env.txt\"\n"); chmod($fake, 0755);
putenv('ANTHROPIC_ADMIN_KEY=sk-ant-admin-proc');
Env::set(['ANTHROPIC_API_KEY' => 'sk-ant-saved-cli', 'OPENAI_ADMIN_KEY' => 'sk-admin-saved']);
$seenEnv = function (string $token) use ($fake, $d): array {
    $w = "$d/cli-" . ($token === '' ? 'key' : 'token'); @mkdir($w, 0700, true); @unlink("$w/env.txt");
    $h = json_decode((new ShellClaudeCli($fake, "$d/cli-logs", $token))->start('go', new Tier('standard', 'sonnet', 5), $w), true);
    for ($i = 0; $i < 100 && !is_file("$w/env.txt"); $i++) usleep(50_000);
    usleep(50_000);
    $e = []; foreach (explode("\n", (string)@file_get_contents("$w/env.txt")) as $l) if (str_contains($l, '=')) { [$k, $v] = explode('=', $l, 2); $e[$k] = $v; }
    return [$h, $e];
};
[$h, $e] = $seenEnv('');
check('threadsafe: a delegated Claude Code session starts', ($h['pid'] ?? 0) > 0 && $e !== [], json_encode($h));
check('threadsafe: it gets the API key saved in the app', ($e['ANTHROPIC_API_KEY'] ?? '') === 'sk-ant-saved-cli', $e['ANTHROPIC_API_KEY'] ?? '(none)');
check('threadsafe: it never gets a billing key', !isset($e['ANTHROPIC_ADMIN_KEY']) && !isset($e['OPENAI_ADMIN_KEY']));
[$h, $e] = $seenEnv('sk-ant-oat-account');
check('threadsafe: with an AI account, its subscription token and no API key', ($e['CLAUDE_CODE_OAUTH_TOKEN'] ?? '') === 'sk-ant-oat-account' && !isset($e['ANTHROPIC_API_KEY']), json_encode(array_intersect_key($e, array_flip(['CLAUDE_CODE_OAUTH_TOKEN', 'ANTHROPIC_API_KEY']))));
Env::set([]); putenv('ANTHROPIC_ADMIN_KEY');
// 1.72.8: `sudo talixio signal …` on a single server read the number from talixio.env only, so a number saved in the app
// never reached it. The wrapper now hands it to the app's own command, which reads both (Cli.php `signal`).
$cli = (string)file_get_contents("$root/deploy/talixio-cli");
check('threadsafe: the talixio wrapper leaves signal to the app, which knows the saved number', !str_contains($cli, 'TALIXIO_SIGNAL_NUMBER') && !str_contains($cli, 'TALIXIO_SIGNAL_CLI')
    && str_contains($cli, 'exec runuser -u talixio -- /usr/bin/php /opt/talixio/bin/talixio "$@"'));
