<?php
declare(strict_types=1);
// 1.98.0 (docs/design/explorateur.md, task 4.1): the assistant changes the open document (DocEdit). The browser sends
// the text as it is in the editor; the model gives it back whole, changed; nothing is written on the server. Checked:
// the model call (no tools, its own instructions, the request and the document), masking, the level of the file's
// folder, the usage counted, what it refuses, and the route.
require_once __DIR__ . '/../helpers.php';

use Talixio\{App, DocEdit, Library, NotFound, PrivacyBlocked};

$d = test_dir('docedit');
$w = "$d/data"; mkdir($w, 0700);
foreach (['TALIXIO_DATA_DIR' => $w, 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_EMBEDDINGS' => 'off', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_PII' => ''] as $k => $v) putenv("$k=$v");
$app = App::fromEnv(); $app->cfg->notify = [];
$fake = new FakeModel();
$usage = fn(callable $on) => $on(['model' => 'claude-sonnet-x', 'in' => 10, 'out' => 2, 'cache_read' => 0, 'cache_write' => 0, 'cost' => null]);
$fake->script = function ($last, $tools, $on) use ($usage) {
    $usage($on);
    preg_match('/<document[^>]*>\n(.*)\n<\/document>/s', $last, $m);
    return "```markdown\n" . str_replace('spring', 'autumn', $m[1] ?? '') . "\n```";
};
$app->providerOverride = $fake;

$mk = function (string $name, string $body, string $folder = '/Notes') use ($d, $app): int {
    $tmp = "$d/" . bin2hex(random_bytes(3)); file_put_contents($tmp, $body);
    Library::$system = true;
    try { return (int)$app->files()->save($tmp, $name, "", $folder); } finally { Library::$system = false; }
};
$note = "# Plan\n\nThe spring budget.\nWrite to sophie.martin@acme-industrie.fr about it.\n";
$id = $mk('Plan.md', $note);
$path = (string)$app->files()->get($id)['path'];
$disk = (string)file_get_contents($path);
$msgs = (int)$app->store->q('SELECT COUNT(*) FROM messages')->fetchColumn();

$draft = $note . "An unsaved line.\n";
\Talixio\Privacy::begin();
$r = $app->docEdit()->propose($id, 'Say autumn instead of spring', $draft);
$call = $fake->calls[0] ?? [];
$sent = \Talixio\Content::text(end($call['messages'])['content'] ?? '');
check('docedit: the model gets its own instructions, no context and no tools', str_starts_with($call['system'] ?? '', DocEdit::SYSTEM) && ($call['context'] ?? 'x') === '' && ($call['tools'] ?? ['x']) === [], json_encode([$call['context'] ?? null, $call['tools'] ?? null]));
check('docedit: it gets the request and the text as it is in the editor (unsaved changes too)', str_contains($sent, 'Say autumn instead of spring') && str_contains($sent, 'An unsaved line.') && str_contains($sent, '<document name="Plan.md">'), $sent);
check('docedit: the document is masked for the model', !str_contains($sent, 'sophie.martin@acme-industrie.fr'), $sent);
check('docedit: the answer is the whole document, changed, the value given back, the fence taken off',
    $r['content'] === str_replace('spring', 'autumn', $draft) && $r['changed'] === true, json_encode($r));
check('docedit: nothing is written: the file is as it was', file_get_contents($path) === $disk);
check('docedit: nothing is added to the conversation', (int)$app->store->q('SELECT COUNT(*) FROM messages')->fetchColumn() === $msgs);
check('docedit: the usage is counted, as « document »', (int)$app->store->q("SELECT COUNT(*) FROM usage WHERE source = 'document'")->fetchColumn() === 1);

// 1.232.0: some words selected: they alone are asked for, the document is there to be understood
\Talixio\Privacy::begin();
$r = $app->docEdit()->propose($id, 'Say autumn instead of spring', $draft, 0, 'The spring budget of sophie.martin@acme-industrie.fr');
$call = end($fake->calls); $sent = \Talixio\Content::text(end($call['messages'])['content'] ?? '');
check('docedit: a passage has its own instructions, no context and no tools', str_starts_with($call['system'], DocEdit::SYSTEM_PASSAGE) && $call['context'] === '' && $call['tools'] === []);
check('docedit: … the document around it, and both masked', str_contains($sent, 'An unsaved line.') && preg_match('#<passage>\nThe spring budget of .+\n</passage>$#', $sent) && !str_contains($sent, 'sophie.martin@acme-industrie.fr'), $sent);
$long = str_repeat("Far away.\n", 12_000) . "The spring budget.\n" . str_repeat("Far away.\n", 12_000);
$app->docEdit()->propose($id, 'Say autumn', $long, 0, 'The spring budget.');
$call = end($fake->calls); $sent = \Talixio\Content::text(end($call['messages'])['content'] ?? '');
check('docedit: a passage of a very long document is changed, with what stands around it', mb_strlen($sent) < 101_000 && substr_count($sent, 'The spring budget.') === 2, (string)mb_strlen($sent));
check('docedit: the tags the model may repeat are taken off', DocEdit::clean("<passage>\nNew.\n</passage>", 'Old.') === 'New.');
$fake->calls = array_slice($fake->calls, 0, 1);

// what it refuses
$err = function (callable $f): string { try { $f(); return ''; } catch (\Throwable $e) { return get_class($e) . ': ' . $e->getMessage(); } };
$pdf = $mk('Scan.pdf', "%PDF-1.4\n%%EOF\n");
check('docedit: a PDF is not changed this way', str_contains($err(fn() => $app->docEdit()->propose($pdf, 'x', 'y')), 'InvalidArgument'));
check('docedit: an empty request is refused', str_contains($err(fn() => $app->docEdit()->propose($id, '  ', $note)), 'Say what to change'));
check('docedit: a document over the limit is refused', str_contains($err(fn() => $app->docEdit()->propose($id, 'x', str_repeat('a', DocEdit::MAX + 1))), 'too long'));
check('docedit: an unknown file is not found', str_contains($err(fn() => $app->docEdit()->propose(99999, 'x', 'y')), 'NotFound'));
$gone = $mk('Gone.md', "# Gone\n");
$app->library()->deleteFile($gone);
check('docedit: a file in the trash is not found', str_contains($err(fn() => $app->docEdit()->propose($gone, 'x', 'y')), 'NotFound'));
$calls = count($fake->calls);
check('docedit: none of these reached the model', $calls === 1, (string)$calls);

// the level of the file's folder counts: a file of a secret space's folder, opened from General, does not go to a model outside
$app->spaces()->save(['name' => 'Vault', 'folder' => '/Vault', 'privacy' => 'secret']);
$sid = $mk('Codes.md', "# Codes\n\nThe safe is 4471.\n", '/Vault');
$oa = $app->accounts()->save(['name' => 'Outside', 'kind' => 'openai', 'key' => 'sk-test', 'models' => ['fast' => 'f', 'standard' => 's', 'deep' => 'd']]);
$app->routing()->set(null, 'standard', $oa['id']);
\Talixio\Privacy::begin();
check('docedit: a secret folder\'s file is not sent to a model outside, even from General', str_contains($err(fn() => $app->docEdit()->propose($sid, 'x', "# Codes\n")), 'PrivacyBlocked'));
check('docedit: ... the model never called', count($fake->calls) === $calls);
\Talixio\Privacy::begin();
$r = $app->docEdit()->propose($id, 'Say autumn', $note);
check('docedit: an ordinary note still goes to that model from General', $r['changed'] && count($fake->calls) === $calls + 1, json_encode($r));
$app->routing()->set(null, 'standard', null);

// the answer cleaned
check('docedit clean: the document tags taken off', DocEdit::clean("<document name=\"a\">\nA\nB\n</document>", "A\n") === "A\nB\n");
check('docedit clean: the final line break as the original had it', DocEdit::clean("A\n\n", 'A') === 'A' && DocEdit::clean('A', "A\n") === "A\n");
check('docedit clean: Windows line ends kept', DocEdit::clean("A\nB", "A\r\nC\r\n") === "A\r\nB\r\n");
check('docedit clean: a fence the original starts with stays', DocEdit::clean("```js\nx\n```", "```js\ny\n```\n") === "```js\nx\n```\n");

// the route, with the echo model: « replace A with B » done, so the browser has a change to show
mkdir("$d/web", 0700);
$web = web_app("$d/web", ['TALIXIO_WEB_PASSWORD' => 'a-long-password-123']);
$web('/api/login', ['password' => 'a-long-password-123']);
$n = $web('/api/library/note', ['folder' => '/Notes', 'name' => 'Trip.md', 'content' => "# Trip\n\nWe leave in spring.\n"]);
$fid = (int)($n['file']['id'] ?? 0);
$r = $web("/api/files/$fid/propose", ['instruction' => 'replace spring with June', 'content' => "# Trip\n\nWe leave in spring.\n"]);
check('docedit route: the change given back', ($r['content'] ?? '') === "# Trip\n\nWe leave in June.\n" && ($r['changed'] ?? false) === true, $r['_raw'] ?? '');
$r = $web("/api/files/$fid/propose", ['instruction' => '', 'content' => 'x']);
check('docedit route: an empty request is a 400', ($r['_code'] ?? 0) === 400, $r['_raw'] ?? '');
$r = $web('/api/files/99999/propose', ['instruction' => 'x', 'content' => 'x']);
check('docedit route: an unknown file is a 404', ($r['_code'] ?? 0) === 404, $r['_raw'] ?? '');
