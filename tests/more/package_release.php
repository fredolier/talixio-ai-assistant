<?php
declare(strict_types=1);
// 1.276.0 (docs/design/client-offers.md): the server's Debian package, one release per version (.github/workflows/package.yml).
// talixio-debian notes the file's address and its sha256: the name never changes shape, one commit gives one file, and what is
// published is never replaced. A pull request publishes nothing, and the job that can write runs none of the repository's code.
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);
$code = workflow_code('package');
[$build, $publish] = explode("\n  publish:", $code, 2) + ['', ''];
check('package release: every action is pinned by its full commit', workflow_loose_actions($code) === [], json_encode(workflow_loose_actions($code)));
check('package release: no secret, never pull_request_target', !preg_match('/secrets\.|pull_request_target/', $code));
check('package release: the build reads the code and nothing else', (bool)preg_match('/^permissions:\s*\n\s+contents: read\s*\n(?!\s+\w)/m', $build) && !preg_match('/:\s*write\b|github\.token/', $build));
check('package release: only the main branch publishes, never a pull request', str_contains($publish, "if: github.event_name != 'pull_request' && github.ref == 'refs/heads/main'"));
check('package release: the job that can write has no checkout and starts no script of the repository', substr_count($publish, 'contents: write') === 1 && !preg_match('#actions/checkout|packaging/#', $publish));
check('package release: a published version is left as it is', (bool)preg_match('/if gh release view.*?exit 0/s', $publish) && !preg_match('/clobber|gh release (upload|edit|delete)/', $publish));

// the file itself, from a small repository, built at two moments
$d = test_dir('package-release');
$sh = function (string $cmd) use ($d): array { exec("cd " . escapeshellarg($d) . " && $cmd 2>&1", $out, $rc); return [$rc, implode("\n", $out)]; };
if ($sh('command -v dpkg-deb && command -v git')[0] !== 0) { echo "SKIP package release: no dpkg-deb or git here\n"; return; }
foreach (['packaging', 'deploy/docker', 'tests', 'tools', 'docs/design', 'docs/audit', 'docs/faq', '.github'] as $x) mkdir("$d/repo/$x", 0777, true);
foreach (['build-deb.sh', 'talixio-assistant'] as $f) copy("$root/packaging/$f", "$d/repo/packaging/$f");
file_put_contents("$d/repo/VERSION", "9.8.7\n"); file_put_contents("$d/repo/deploy/docker/install-stack.sh", "#!/bin/sh\n");
foreach (['tests/t.php', 'tools/t.mjs', 'docs/design/d.md', 'docs/audit/a.md', 'docs/ROADMAP.md', 'docs/a-new-note.html', 'docs/faq/f.md', 'CLAUDE.md', '.github/w.yml', 'kept.php'] as $f) file_put_contents("$d/repo/$f", "x\n");
$git = 'git -c user.name=t -c user.email=t@example.com -c commit.gpgsign=false';
[$rc, $o] = $sh("cd repo && git init -q && git add -A && $git commit -qm one");
check('package release: (a small repository)', $rc === 0, $o);
mkdir("$d/a"); mkdir("$d/b");
$sh('bash repo/packaging/build-deb.sh ' . escapeshellarg("$d/a")); sleep(2); [$rc, $o] = $sh('bash repo/packaging/build-deb.sh ' . escapeshellarg("$d/b"));
$file = 'talixio-assistant_9.8.7_all.deb'; // the name talixio-debian's list of packages builds from the version
check('package release: one commit gives one file, whenever it is built', $rc === 0 && is_file("$d/a/$file") && hash_file('sha256', "$d/a/$file") === hash_file('sha256', "$d/b/$file"), $o);
[, $list] = $sh("dpkg-deb --contents a/$file");
check('package release: it carries the application and the command, all root\'s', str_contains($list, 'lib/talixio-assistant/kept.php') && str_contains($list, './usr/sbin/talixio-assistant') && !preg_match('#^\S+ (?!root/root)#m', $list), $list);
check('package release: neither the tests nor the tools', !preg_match('#talixio-assistant/(tests|tools|\.github|packaging)/#', $list), $list);
// what is published is never replaced: an internal note would stay there for good
check('package release: of the documents, the FAQ and nothing else', str_contains($list, 'talixio-assistant/docs/faq/f.md') && !preg_match('#talixio-assistant/(docs/(?!faq/)\S|CLAUDE\.md)#', $list), $list);
