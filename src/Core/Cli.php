<?php
declare(strict_types=1);
namespace Talixio;

final class Cli
{
    public static function main(array $argv): int
    {
        $cmd = $argv[1] ?? 'help';
        if (in_array($cmd, ['version', '--version', '-v'], true)) { echo 'Talixio ' . Version::get()['label'] . "\n"; return 0; }
        try {
            if ($cmd === 'transfer-pull') { // talixio transfer-pull <old address> <code> [--final] [--url <new address>] [--allow-http]; services stopped
                $args = array_slice($argv, 2);
                $final = in_array('--final', $args, true);
                $i = array_search('--url', $args, true);
                $url = $i !== false ? (string)($args[$i + 1] ?? '') : '';
                $pos = array_values(array_filter($args, fn($a, $k) => $a[0] !== '-' && ($i === false || $k !== $i + 1), ARRAY_FILTER_USE_BOTH));
                if (count($pos) < 2) { fwrite(STDERR, "usage: talixio transfer-pull <old address> <transfer code> [--final] [--url <this assistant's new address>] [--allow-http]\n"); return 2; }
                echo Transfer::pull(Config::fromEnv()->dataDir, $pos[0], $pos[1], $final, $url, fn($m) => print("$m\n"), in_array('--allow-http', $args, true)), "\n";
                return 0;
            }
            if ($cmd === 'browser-proxy') { BrowserProxy::run(); return 0; } // started by the browser: its only way out
            if ($cmd === 'claude-login') { ClaudeLogin::run(Config::fromEnv()); return 0; } // started by the web app (Sign in with Claude)
            $app = App::fromEnv();
            if ($cmd === 'sandbox-check') { // run by the admin page in the assistant's container: 0 starts, 1 cannot start, 3 cannot be told
                [$works, $why] = Shell::probe($app);
                echo $works ? 'the sandbox starts' : $why, "\n"; // the admin page shows these words when it cannot start
                return $works ? 0 : ($works === false ? 1 : 3);
            }
            switch ($cmd) {
                case 'worker':
                    (new Worker($app))->run();
                case 'job':
                    $app->jobs()->runJob((int)($argv[2] ?? 0));
                    return 0;
                case 'connector-install': // started by Settings → Connectors: dependencies, then the connector is added
                    (new ConnectorPackage($app))->finish();
                    return 0;
                case 'embeddings-pull': // started by Settings → Search by meaning: download a model into this server's Ollama
                    (new Meaning($app))->pull((string)($argv[2] ?? ''));
                    return 0;
                case 'embeddings-warm': // started when a conversation is opened: Ollama loads its model before the first message
                    $app->embeddings->embed(['.'], 'query');
                    return 0;
                case 'database-indexes': // started by the worker after an update that adds some: the start does not wait for them
                    $t = microtime(true);
                    if ($n = $app->store->buildIndexes()) Log::info("database: $n index(es) built in " . round(microtime(true) - $t) . ' s');
                    return 0;
                case 'index': // started by the worker: read and index library files
                    $n = $app->files()->processPending(600);
                    if ($n) Log::info("library: indexed $n file(s)");
                    return 0;
                case 'mcp': // Claude Code runs this for each turn: tools act in the turn's space
                    $app->setSpace(max(0, (int)getenv('TALIXIO_SPACE')));
                    App::$inWorker = getenv('TALIXIO_IN_WORKER') === '1';
                    $app->jobId = (int)getenv('TALIXIO_JOB') ?: null;
                    $app->routine = max(0, (int)getenv('TALIXIO_ROUTINE'));
                    $app->locked = getenv('TALIXIO_LOCKED') === '1';
                    $app->device = (string)getenv('TALIXIO_DEVICE');
                    $app->background = getenv('TALIXIO_ALONE') === '1';
                    Privacy::$shareFile = (string)getenv('TALIXIO_TRUST_FILE'); // what the answer has read so far, both ways
                    Privacy::$confine = (string)getenv('TALIXIO_CONFINE'); // answering another person's assistant: its space's folder only
                    if (getenv('TALIXIO_PII_SHIELD') === '1') $app->tools->shield = ['local' => false]; // pseudonymisation: the CLI model gets masked results too
                    (new McpServer($app->tools->offered()))->serve();
                    return 0;
                case 'chat':
                    echo "{$app->cfg->name} (provider {$app->cfg->provider}). Same thread as the web app. Ctrl-D to quit.\n> ";
                    $agent = $app->agent();
                    while (($line = fgets(STDIN)) !== false) {
                        if (trim($line) !== '') echo $agent->chat('cli', trim($line)), "\n";
                        echo '> ';
                    }
                    return 0;
                case 'boot': // container start (multi-user server): first password, and resets asked from the admin page
                    $dir = $app->cfg->dataDir; $over = Settings::load($dir);
                    if (($h = (string)getenv('TALIXIO_INIT_PASSWORD_HASH')) !== '' && ($over['TALIXIO_WEB_PASSWORD_HASH'] ?? '') === '' && !isset($over['TALIXIO_INIT_DONE'])) {
                        $over['TALIXIO_WEB_PASSWORD_HASH'] = $h; $over['TALIXIO_INIT_DONE'] = '1';
                    }
                    $reset = ''; $r = (string)getenv('TALIXIO_RESET'); // "<nonce>:password:<hash>" or "<nonce>:totp", applied once
                    if ($r !== '' && ($over['TALIXIO_RESET_DONE'] ?? '') !== strtok($r, ':')) {
                        [$nonce, $what, $hash] = array_pad(explode(':', $r, 3), 3, '');
                        if ($what === 'password' && $hash !== '') { $over['TALIXIO_WEB_PASSWORD_HASH'] = $hash; echo "password reset\n"; }
                        if ($what === 'totp') { $over = Settings::lostPhone($over); echo "two-step sign-in turned off\n"; }
                        $app->links()->renewed(); // before the new password works: the linked assistants ask before opening from here
                        $over['TALIXIO_RESET_DONE'] = $nonce; $reset = $what;
                    }
                    Settings::write($dir, $over);
                    if ($reset !== '') (new Auth($app))->afterReset($reset);
                    return 0;
                case 'drain': // before an update: start no new job, print how many are still running
                    if (($argv[2] ?? '') === 'off') { @unlink(Jobs::drainFile($app->cfg->dataDir)); return 0; }
                    touch(Jobs::drainFile($app->cfg->dataDir));
                    echo count($app->store->jobsWithStatus('running')), "\n";
                    return 0;
                case 'tell-update': // 1.238.0: run by the server's agent the morning after: how the night's update went, in fixed sentences
                    $v = (string)($argv[3] ?? ''); $ok = ($argv[2] ?? '') === 'ok';
                    if (!preg_match('/^\d+\.\d+\.\d+$/', $v)) return 2;
                    $app->notifier()->notify(I18n::t($app, $ok ? 'Talixio {v} was installed last night' : 'Talixio {v} could not be installed last night', ['v' => $v]),
                        I18n::t($app, $ok ? 'What changes is in the library, in the FAQ’s news.' : 'You are still on the previous version, and nothing is lost. The reason is on the admin page, Updates tab.'), type: 'system');
                    return 0;
                case 'talia-apk': // 1.126.1 (J6-3): the signed Android APK the assistant serves: talia-apk <file.apk> <version>
                    if (($argv[2] ?? '') === 'fetch') { // 1.133.0: the newest build from the repository, signed here
                        $r = $app->taliaApp()->refresh(true);
                        echo match ($r['state']) { 'updated' => "Talia for Android {$r['info']['version']} signed here and served.", 'current' => "Talia for Android {$r['info']['version']} is the newest build.",
                            'owner' => 'The APK served is signed with your own key (talia-apk <file> <version>): not replaced.', 'off' => 'TALIXIO_TALIA_BUILD=off.',
                            default => 'No build taken: ' . ($r['error'] ?? $r['state']) }, "\n";
                        return $r['state'] === 'error' ? 1 : 0;
                    }
                    try { $i = $app->taliaApp()->install((string)($argv[2] ?? ''), (string)($argv[3] ?? '')); }
                    catch (\InvalidArgumentException | \RuntimeException $e) { fwrite(STDERR, $e->getMessage() . "\n"); return 1; }
                    echo "Talia for Android {$i['version']} served (", (int)ceil($i['size'] / 1048576), " MB, sha256 {$i['sha256']}).\n";
                    return 0;
                case 'talia-pc': // 1.219.0: talia-pc fetch: talia-pc.exe from the repository's build, served on Talia's screen
                    $r = $app->taliaPc()->refresh(true);
                    echo match ($r['state']) { 'updated' => "Talia for the PC {$r['info']['version']} served.", 'current' => "Talia for the PC {$r['info']['version']} is the newest build.",
                        'off' => 'TALIXIO_TALIA_BUILD=off.', default => 'No build taken: ' . ($r['error'] ?? $r['state']) }, "\n";
                    return $r['state'] === 'error' ? 1 : 0;
                case 'talia-wake': // 1.164.0 (J6-1): the wake word's models: talia-wake fetch | talia-wake <folder> [threshold] [patience]
                    if (($argv[2] ?? '') === 'fetch') {
                        $r = $app->taliaWake()->refresh(true);
                        echo match ($r['state']) { 'updated' => "Wake word model {$r['info']['model']} served.", 'current' => "The wake word model is the newest.",
                            'owner' => 'The models served were put in place by hand: not replaced.', 'off' => 'TALIXIO_TALIA_BUILD=off.',
                            default => 'No model taken: ' . ($r['error'] ?? $r['state']) }, "\n";
                        return $r['state'] === 'error' ? 1 : 0;
                    }
                    try { $i = $app->taliaWake()->install((string)($argv[2] ?? ''), $argv[3] ?? 0.5, $argv[4] ?? 1); }
                    catch (\InvalidArgumentException | \RuntimeException $e) { fwrite(STDERR, $e->getMessage() . "\n"); return 1; }
                    echo "Wake word served (threshold {$i['threshold']}, {$i['patience']} chunk(s) in a row): ", implode(', ', array_keys($i['files'])), ".\n";
                    return 0;
                case 'talia-check': // 1.203.0: talia-check [space] [quick]: what a spoken turn goes through on this server
                    foreach ((new TaliaCheck($app))->rows((int)($argv[2] ?? 0), ($argv[3] ?? '') === 'quick') as $r)
                        echo ['ok' => '  ok  ', 'warn' => ' warn ', 'bad' => '  !!  '][$r['state']], "{$r['label']}: {$r['value']}", $r['hint'] !== '' ? "\n        {$r['hint']}" : '', "\n";
                    return 0;
                case 'talia-voice': // 1.166.0 (J0-3): talia-voice list | fetch <name> | <folder> <name> | say <name> <text> > out.wav
                    $tv = $app->taliaVoice();
                    try {
                        if (($argv[2] ?? 'list') === 'list') {
                            if ($tv->piper() === '') echo "Piper is not installed (pip install piper-tts, or set TALIXIO_PIPER).\n";
                            foreach ($tv->voices() as $v) echo "{$v['id']}  {$v['name']}  {$v['lang']}\n";
                            return 0;
                        }
                        if ($argv[2] === 'say') { echo $tv->say((string)($argv[3] ?? ''), implode(' ', array_slice($argv, 4))); return 0; }
                        $v = $argv[2] === 'fetch' ? $tv->fetch((string)($argv[3] ?? '')) : $tv->install((string)$argv[2], (string)($argv[3] ?? ''));
                        echo "Voice {$v['id']} installed.\n";
                        return 0;
                    } catch (\InvalidArgumentException | \RuntimeException $e) { fwrite(STDERR, $e->getMessage() . "\n"); return 1; }
                case 'backup':
                    echo $app->backup()->run(), "\n";
                    return 0;
                case 'speed': // started by the worker once per version, and by hand: how fast this server is
                    $r = (new SpeedCheck($app))->run();
                    foreach ($r['rows'] as $x) echo str_pad($x['label'], 40), ' ', str_pad($x['ms'] . ' ms', 12), $x['before'] === null ? '' : "(before: {$x['before']} ms)", "\n";
                    return 0;
                case 'doctor':
                    return self::doctor($app);
                case 'cleanup': // the crash dumps (core.<pid>) the doctor lists
                    foreach (CoreDumps::find($app->cfg->dataDir) as $d) echo "  {$d['file']}  ", (int)ceil($d['size'] / 1048576), ' MB  ', date('Y-m-d H:i', $d['time']), '  ', $d['program'] ?: '?', $d['args'] !== '' ? "  ({$d['args']})" : '', $d['signal'] ? '  ' . CoreDumps::signalName($d['signal']) : '', "\n";
                    [$n, $bytes] = CoreDumps::clean($app->cfg->dataDir);
                    echo $n ? "$n crash dump(s) deleted, " . (int)ceil($bytes / 1048576) . " MB freed.\n" : "No crash dump to delete.\n";
                    return 0;
                case 'store-outbox': // run by the agent (the store): what the person sent for review, or "done KEY HASH STATUS [NOTE]"
                    $st = new AppStore($app);
                    if (($argv[2] ?? '') === 'done') return $st->mark((string)($argv[3] ?? ''), (string)($argv[4] ?? ''), (string)($argv[5] ?? ''), (string)($argv[6] ?? '')) ? 0 : 1;
                    echo json_encode($st->outbox(true), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
                    return 0;
                case 'colleagues': // run by the server's agent: what the manager's page shows, and the requests it answered
                    return (new Colleagues($app))->told((string)($argv[2] ?? '')) ? 0 : 1;
                case 'commons-people': // run by the server's agent, in the container of a common library: the firm's people
                    return Commons::serves() && $app->commons()->told((string)($argv[2] ?? '')) ? 0 : 1;
                case 'access-link': // run by the server's agent: HASH UNTIL new|again: the link that lets this person choose a password, once
                    return (new Welcome($app))->open((string)($argv[2] ?? ''), (int)($argv[3] ?? 0), ($argv[4] ?? '') === 'new') ? 0 : 1;
                case 'password': // reset the web app password (forgotten), read from stdin or generated
                    $pw = stream_isatty(STDIN) ? '' : trim((string)fgets(STDIN));
                    if ($pw === '') $pw = substr(strtr(base64_encode(random_bytes(18)), '+/=', 'xyz'), 0, 20);
                    if (mb_strlen($pw) < 12) { fwrite(STDERR, "at least 12 characters\n"); return 1; }
                    $app->links()->renewed();
                    Settings::setPassword($app->cfg->dataDir, $pw);
                    echo "New app password: $pw\nEvery device has to sign in again.\n";
                    return 0;
                case 'totp': // "totp off": turn two-step sign-in off (lost phone)
                    if (($argv[2] ?? '') !== 'off') { echo 'Two-step sign-in is ' . ((new Auth($app))->totpEnabled() ? 'on' : 'off') . ". Turn it off with: talixio totp off\n"; return 0; }
                    Settings::write($app->cfg->dataDir, Settings::lostPhone(Settings::load($app->cfg->dataDir)));
                    (new Auth($app))->signOutAll(true);
                    echo "Two-step sign-in is off, the passkeys no longer work and every device is signed out. Turn it on again in Settings.\n";
                    return 0;
                case 'signin-email': // "signin-email off": no code by email any more (the mailbox is lost, or the mail server is down)
                    $a = new Auth($app);
                    if (($argv[2] ?? '') !== 'off') { echo 'The sign-in code by email is ' . ($a->signinEmail() !== '' ? 'on' : 'off') . ". Turn it off with: talixio signin-email off\n"; return 0; }
                    if ($a->signinEmailLocked()) { fwrite(STDERR, "It is set on this server's admin page: turn it off there.\n"); return 1; }
                    Settings::setSigninEmail($app->cfg->dataDir, '');
                    echo "The sign-in code by email is off. Turn it on again in Settings.\n";
                    return 0;
                case 'signal': // signal-cli for the assistant's number (register, verify, link...); in the container, where Settings hold the number
                    $c = $app->cfg;
                    if ($c->signalNumber === '') { fwrite(STDERR, "Set the assistant's number in Settings → Signal first.\n"); return 1; }
                    @mkdir($c->dataDir . '/signal', 0700, true);
                    $p = proc_open(array_merge([$c->signalCli, '--config', $c->dataDir . '/signal', '-a', $c->signalNumber], array_slice($argv, 2)), [STDIN, STDOUT, STDERR], $pipes);
                    return is_resource($p) ? proc_close($p) : 1;
                default:
                    fwrite(STDERR, "usage: talixio version|worker|chat|doctor|sandbox-check|tell-update ok/failed VERSION|cleanup|backup|password|totp [off]|signin-email [off]|signal ARGS|transfer-pull URL CODE [--final] [--url URL]|mcp|index|job ID|drain [off]|store-outbox [done KEY HASH STATUS NOTE]\n");
                    return 2;
            }
        } catch (\Throwable $e) {
            fwrite(STDERR, "error: {$e->getMessage()}\n");
            return 1;
        }
    }

    private static function doctor(App $app): int
    {
        echo "Talixio doctor, version " . Version::get()['label'] . "\n";
        $ok = true;
        foreach ((new Doctor($app))->run() as $r) {
            echo match ($r['status']) { 'ok' => ' ok  ', 'eu' => ' EU  ', 'fail' => ' !!  ', default => '     ' }, $r['text'], "\n";
            if ($r['status'] === 'fail') $ok = false;
        }
        return $ok ? 0 : 1;
    }
}
