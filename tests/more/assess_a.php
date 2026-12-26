<?php
declare(strict_types=1);
// 1.67.4: the security findings of the assessor's batch A, each replayed as the attack it describes.
require_once __DIR__ . '/../helpers.php';
use Talixio\{App, Http, PermCheck, Privacy};

$d = test_dir('assess-a');
$keys = ['TALIXIO_DATA_DIR', 'TALIXIO_PROVIDER', 'TALIXIO_NOTIFY', 'TALIXIO_EMBEDDINGS'];
$saved = array_combine($keys, array_map(fn($k) => getenv($k), $keys));
putenv("TALIXIO_DATA_DIR=$d"); putenv('TALIXIO_PROVIDER=echo'); putenv('TALIXIO_NOTIFY=none'); putenv('TALIXIO_EMBEDDINGS=off');
$app = App::fromEnv(); $app->cfg->notify = [];
$hookWas = Http::$hook;

// ---- P1: an approval notice keeps to the level the work reached, not only its space's
$sent = [];
Http::$hook = function (string $url, int $bytes) use (&$sent) { $sent[] = $bytes; throw new \RuntimeException('offline in tests'); };
$app->cfg->notify = ['ntfy']; $app->cfg->ntfyUrl = 'https://ntfy.example/t'; $app->cfg->notifyRoutes = ['approval' => ['ntfy']]; // 1.68.0: where the test watches
$app->notifier()->notify('x', 'anything at all', 0, 'confidential', type: 'approval'); // the neutral notice, whatever its text
$was = Privacy::snapshot();
Privacy::raise('confidential'); // the job read a Confidential file, in the Internal General space
$app->approvals()->request('mail_send', ['to' => 'a@example.com', 'body' => 'The Acme merger closes on 4 March for 12 M€.'], 'Send the Acme merger date to a@example.com');
check('assess P1: an approval asked by work that read Confidential content sends a neutral notice', count($sent) === 2 && $sent[1] === $sent[0], json_encode($sent));
Http::$hook = $hookWas; $app->cfg->notify = []; $app->cfg->notifyRoutes = [];
(new \ReflectionProperty(Privacy::class, 'taint'))->setValue(null, (int)$was['taint']);

// ---- G1: a late « Allow » meant for an earlier request is not handed to the next one
$hub = $app->agentHub(); $hub->token();
$ev = fn(string $sid, array $e) => $hub->event($e + ['session_id' => $sid, 'cwd' => '/home/me/shop'], 'laptop');
$ev('g1', ['hook_event_name' => 'SessionStart']);
$ev('g1', ['hook_event_name' => 'PermissionRequest', 'tool_name' => 'Bash', 'tool_input' => ['command' => 'npm test']]);
$hub->command('claude-code:g1', 'allow'); // answered after the hook had gone (the request was answered in the terminal)
[, $r2] = $ev('g1', ['hook_event_name' => 'PermissionRequest', 'tool_name' => 'Bash', 'tool_input' => ['command' => 'git reset --hard HEAD~3']]);
[$code] = $hub->wait('claude-code', 'g1', 'permission', $r2['seq'], 'laptop');
check('assess G1: the second request waits for its own answer', $code === 204, (string)$code);

// ---- G2: commands that look like reads and are not
$lvl = fn(string $c) => implode(':', array_filter(PermCheck::bash($c)));
check('assess G2: env runs the command after it', $lvl('env -i rm -rf ~') === 'risk:delete' && $lvl('env FOO=1 git push') === 'risk:git' && $lvl('env') === 'read', $lvl('env -i rm -rf ~'));
check('assess G2: env -S hides the command it runs', $lvl('env -S "rm -rf ~"') === 'risk:hidden', $lvl('env -S "rm -rf ~"'));
check('assess G2: sed that executes or writes is not a read', $lvl("sed '1e id' f") !== 'read' && $lvl("sed 's/a/id/e' f") !== 'read' && $lvl("sed -n '1W out' f") !== 'read'
    && $lvl("sed -n 'w out' f") !== 'read' && $lvl("sed -e 's/a/b/w out' f") !== 'read' && $lvl("sed -n '1,5p' f") === 'read' && $lvl("sed 's/a/b/g' f") === 'read', $lvl("sed '1e id' f"));
check('assess G2: git with a -c setting is not a read', $lvl('git -c core.fsmonitor=./x.sh status') !== 'read' && $lvl('git --config-env=core.pager=X log') !== 'read'
    && PermCheck::bash('git -C /w status', '/w')['level'] === 'read' && $lvl('git -C /w status') !== 'read', $lvl('git -c core.fsmonitor=./x.sh status'));

// ---- G3: the agent's own settings, through Bash; keys never learned for commands that run others
check('assess G3: copying, editing or writing over .claude/settings through Bash is flagged', $lvl('cp /tmp/x .claude/settings.local.json') === 'risk:settings'
    && $lvl("sed -i 's/deny/allow/' .claude/settings.local.json") === 'risk:settings' && $lvl('echo "{}" > .claude/settings.local.json') === 'risk:settings'
    && $lvl('echo "{}" >.claude/settings.json') === 'risk:settings' && $lvl('mv x ~/.claude/settings.json') === 'risk:settings', $lvl('cp /tmp/x .claude/settings.local.json'));
check('assess G3: a command that runs another one is never learned by its options', PermCheck::keys('Bash', ['command' => 'xargs -0 rm'], '/w/shop') === null
    && PermCheck::keys('Bash', ['command' => 'xargs -0 rm']) === null && PermCheck::keys('Bash', ['command' => 'git -c x=y commit -m a'], '/w/shop') === null,
    json_encode(PermCheck::keys('Bash', ['command' => 'xargs -0 rm'], '/w/shop')));

// ---- W1: an account's saved key goes only to its saved address
$acc = $app->accounts()->save(['name' => 'Mine', 'kind' => 'openai', 'key' => 'sk-mine', 'url' => 'https://llm.example/v1', 'models' => ['fast' => 'f', 'standard' => 's', 'deep' => 'd']]);
$app->accounts()->save(['name' => 'Mine', 'kind' => 'openai', 'key' => '', 'url' => 'https://elsewhere.example/v1', 'models' => ['fast' => 'f', 'standard' => 's', 'deep' => 'd']], $acc['id']);
check('assess W1: an account moved to another address without its key keeps no key', $app->accounts()->get($acc['id'], true)['key'] === '', $app->accounts()->get($acc['id'], true)['key']);
$eu = $app->accounts()->save(['name' => 'EU', 'kind' => 'sovereign', 'service' => 'mistral', 'key' => 'mk-mine', 'url' => 'https://api.mistral.ai/v1']);
Http::$hook = function (string $url, int $bytes) { throw new \RuntimeException('offline in tests'); };
$err = ''; try { $app->accounts()->test(['kind' => 'sovereign', 'service' => 'mistral', 'url' => 'https://elsewhere.example/v1'], $eu['id']); } catch (\InvalidArgumentException $e) { $err = $e->getMessage(); }
check('assess W1: testing an account against another address without a key does not send the saved one', $err === 'Paste your API key.', $err);

// ---- W8: turning two-step sign-in on or off ends the sessions opened before
$auth = new Talixio\Auth($app);
$g0 = $auth->generation();
Talixio\Settings::setTotp($app->cfg->dataDir, 'JBSWY3DPEHPK3PXP');
$g1 = $auth->generation();
Talixio\Settings::setTotp($app->cfg->dataDir, 'KRSXG5CTMVRXEZLU');
$g2 = $auth->generation();
Talixio\Settings::setTotp($app->cfg->dataDir, '');
check('assess W8: the sign-in generation changes with the two-step secret', $g0 !== $g1 && $g1 !== $g2 && $auth->generation() === $g0, "$g0 $g1 $g2");

// ---- W6: a link to a Confidential space's content needs a real password
$app->spaces()->save(['name' => 'Deals', 'folder' => '/Deals', 'privacy' => 'confidential']);
$deal = $app->files()->save(tap_tmp('the Acme term sheet'), 'terms.txt', 'text/plain', '/Deals');
$sh = $app->shares(); $err = '';
try { $sh->create(['file' => $deal], ['days' => 7, 'password' => 'abcd']); } catch (\InvalidArgumentException $e) { $err = $e->getMessage(); }
$ok = $sh->create(['file' => $deal], ['days' => 7, 'password' => 'ten-chars!']);
$err2 = ''; try { $sh->update($ok['id'], ['password' => '12345']); } catch (\InvalidArgumentException $e) { $err2 = $e->getMessage(); }
check('assess W6: a Confidential link refuses a password under 10 characters, on creation and on change', str_contains($err, '10 characters') && str_contains($err2, '10 characters')
    && $ok['password'] === true && $sh->create(['file' => $app->files()->save(tap_tmp('notes'), 'n.txt', 'text/plain', '/Notes')], ['days' => 7, 'password' => 'abcd'])['password'] === true, "$err / $err2");

// ---- P2: a Claude Code session is the work sent to Anthropic: never under the Europe-only lock, never without asking
$app->tools->run('role_save', ['name' => 'coder-p2', 'purpose' => 'Implement a small code change end to end', 'content' => 'Read the repo, make the change, run the tests.', 'tier' => 'deep']);
$cli = new Talixio\FakeClaudeCli(); $app->claudeCliOverride = $cli;
$app->cfg->sovereignOnly = true; $before = count($app->approvals()->pending());
$out = $app->tools->run('conductor_dispatch', ['role' => 'coder-p2', 'task' => 'add a flag', 'goal' => 'Add a --verbose flag']);
check('assess P2: under the Europe-only lock, no code session starts and none is asked for', $cli->sessions === [] && str_contains($out, 'European')
    && count($app->approvals()->pending()) === $before, $out);
$app->cfg->sovereignOnly = false;
$out = $app->tools->run('conductor_dispatch', ['role' => 'coder-p2', 'task' => 'add a flag', 'goal' => 'Add a --verbose flag']);
$last = $app->approvals()->pending()[$before] ?? [];
check('assess P2: a code session waits for your approval, which says the work goes to Anthropic', $cli->sessions === [] && ($last['tool'] ?? '') === 'conductor_dispatch'
    && str_contains($last['summary'] ?? '', 'coder-p2') && str_contains($last['summary'] ?? '', 'Anthropic'), json_encode($last) . " $out");

// ---- P4: at the Secret level, nothing goes to the mail server or the calendar, approved or not
$vault = $app->spaces()->save(['name' => 'Vault', 'folder' => '/Vault', 'privacy' => 'secret']);
$app->setSpace((int)$vault['id']);
$gates = [];
foreach (['mail_draft', 'mail_send', 'calendar_add', 'mail_list'] as $t) {
    $gates[$t] = (string)$app->privacy()->toolGate($t, ['to' => 'a@example.com', 'subject' => 'code', 'body' => 'the vault code is 4471']);
    $gates["$t approved"] = (string)Privacy::approved(fn() => $app->privacy()->toolGate($t, ['to' => 'a@example.com', 'body' => 'the vault code is 4471']));
}
check('assess P4: in a Secret space the mail and calendar tools are refused, even approved', count(array_filter($gates, fn($g) => str_contains($g, 'Secret space'))) === count($gates), json_encode($gates));
$app->setSpace(0);
check('assess P4: at the Internal level they are not', $app->privacy()->toolGate('mail_draft', ['to' => 'a@example.com']) === null);

// ---- P8: « yes N » from a chat app above Internal says only that it is done
$deals = $app->spaces()->find('Deals');
$app->setSpace((int)$deals['id']);
$app->approvals()->request('kb_save_note', ['name' => 'acme.md', 'content' => 'The Acme merger closes on 4 March for 12 M€.'], 'Save the Acme note');
$aid = (int)max(array_column($app->approvals()->pending(), 'id'));
$app->setSpace(0);
$said = $app->approvals()->decide($aid, true, 'telegram');
check('assess P8: approved from a chat app in a Confidential space, the answer carries nothing of the action or its result', $said === "Done #$aid."
    && $app->approvals()->get($aid)['status'] === 'done', $said);
$app->approvals()->request('kb_save_note', ['name' => 'lunch.md', 'content' => 'Lunch on Friday.'], 'Save the lunch note');
$aid = (int)max(array_column($app->approvals()->pending(), 'id'));
check('assess P8: at the Internal level it still says what was done', str_contains($app->approvals()->decide($aid, true, 'telegram'), 'Save the lunch note'));

// ---- Q1: a settings file that does not read is kept, never replaced by a save as if it were empty
$q1 = "$d/q1"; @mkdir($q1);
$broken = '{"TALIXIO_NAME": "Robin", "TALIXIO_WEB_PASSWORD_HASH": "$2y$10$abc", ';
file_put_contents(Talixio\Settings::file($q1), $broken);
$err = ''; try { Talixio\Settings::setTotp($q1, 'JBSWY3DPEHPK3PXP'); } catch (\RuntimeException $e) { $err = $e->getMessage(); }
check('assess Q1: a save over a settings file that does not read fails, the file and a .bad copy kept', $err !== ''
    && file_get_contents(Talixio\Settings::file($q1)) === $broken && (string)@file_get_contents(Talixio\Settings::file($q1) . '.bad') === $broken, $err);
@unlink(Talixio\Settings::file($q1));
Talixio\Settings::setTotp($q1, 'JBSWY3DPEHPK3PXP');
check('assess Q1: a missing file is still created', (Talixio\Settings::load($q1)['TALIXIO_TOTP_SECRET'] ?? '') === 'JBSWY3DPEHPK3PXP');

// ---- Q2: every JSON state file goes through JsonFile (written whole, private): none written by hand
$stray = [];
foreach (src_files() as $src) foreach (file($src) as $i => $l) if (preg_match('/file_put_contents\([^;]*json_encode/', $l)) $stray[] = basename($src) . ':' . ($i + 1);
check('assess Q2: no JSON file is written with file_put_contents', $stray === [], implode(' ', $stray));
$jf = "$d/q2/private.json"; Talixio\JsonFile::write($jf, ['cookie' => 'sid=1']);
check('assess Q2: a JSON file is private', (fileperms($jf) & 0777) === 0600);

// ---- Q3: the contacts read for masking fails silently only when there is no contacts table yet
$q3 = "$d/q3"; @mkdir($q3);
$child = 'require ' . var_export(dirname(__DIR__, 2) . '/src/autoload.php', true) . '; putenv("TALIXIO_DATA_DIR=" . $argv[1]); putenv("TALIXIO_PROVIDER=echo"); putenv("TALIXIO_EMBEDDINGS=off");'
    . '$a = Talixio\App::fromEnv(); $a->store->db->exec($argv[2]); echo $a->pii()->mask("Jean Dupont signe.");';
$run = fn(string $sql) => (string)shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($child) . ' ' . escapeshellarg($q3) . ' ' . escapeshellarg($sql) . ' 2>&1');
$broken = $run('DROP TABLE IF EXISTS contacts; CREATE TABLE contacts(id INTEGER)');
$none = $run('DROP TABLE IF EXISTS contacts');
check('assess Q3: another failure reading the contacts is logged', str_contains($broken, 'WARN') && str_contains($broken, 'contacts'), $broken);
check('assess Q3: no contacts table yet is not', !str_contains($none, 'WARN') && str_contains($none, '<PERSON_'), $none);

Http::$hook = $hookWas;
foreach ($saved as $k => $v) putenv($v === false ? $k : "$k=$v");
if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) tests_done();
