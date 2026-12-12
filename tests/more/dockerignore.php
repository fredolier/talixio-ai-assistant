<?php
// 1.69.2 (the assessor): the image every tenant runs is built with `COPY . /opt/talixio` from a git clone, so what
// the stack or the agent writes into that clone must stay out of it: fleet.json (its secret_root makes every
// assistant's key), deploy/docker/.env (the agent's token, written by install-stack.sh), the copies restore moves
// aside, and the agent's other state files.
declare(strict_types=1);
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);

/** Docker's .dockerignore rules: paths from the build root, `*` and `?` stop at `/`, `**` crosses folders, a folder
 *  that matches takes what it holds, `!` takes back, the last pattern that matches decides. */
$excluded = function (string $path, array $patterns): bool {
    $out = false;
    foreach ($patterns as $p) {
        $neg = str_starts_with($p, '!'); if ($neg) $p = substr($p, 1);
        $p = trim(preg_replace('~/+~', '/', $p), '/');
        if ($p === '') continue;
        $re = '';
        for ($i = 0, $n = strlen($p); $i < $n; $i++) {
            $c = $p[$i];
            if ($c === '*' && ($p[$i + 1] ?? '') === '*') {
                $i++;
                if (($p[$i + 1] ?? '') === '/') { $i++; $re .= '(?:.*/)?'; } else $re .= '.*';
            } elseif ($c === '*') $re .= '[^/]*';
            elseif ($c === '?') $re .= '[^/]';
            else $re .= preg_quote($c, '~');
        }
        $parts = explode('/', $path); $hit = false;
        for ($k = 1; $k <= count($parts) && !$hit; $k++) $hit = (bool)preg_match("~^$re$~", implode('/', array_slice($parts, 0, $k)));
        if ($hit) $out = !$neg;
    }
    return $out;
};
$lines = fn(string $f) => array_values(array_filter(array_map('trim', file($f) ?: []), fn($l) => $l !== '' && $l[0] !== '#'));
$di = $lines("$root/.dockerignore");

check('dockerignore: the matcher follows Docker (root-only names, ** anywhere, folders take their content)',
    $excluded('.env', ['.env']) && !$excluded('deploy/docker/.env', ['.env']) && $excluded('deploy/docker/.env', ['**/.env'])
    && $excluded('data/a/b', ['data']) && !$excluded('a.json', ['*.json', '!a.json']) && !$excluded('src/a.json', ['*.json']));

$secret = ['fleet.json', 'fleet.json.lock', 'fleet.json.tmp-1a2b3c4d', 'deploy/docker/.env', 'deploy/docker/.env.before-restore-20261202-1000',
    '.env', 'deploy/docker/fleet.json', 'job.json', 'job.json.tmp', 'job.out', 'sync.lock', 'latest.json', 'store.json', 'heal.log'];
$in = array_values(array_filter($secret, fn($p) => !$excluded($p, $di)));
check('dockerignore: the agent\'s state and the stack\'s .env (fleet.json, deploy/docker/.env, …) stay out of the image', $in === [], implode(', ', $in));

// S3 (left from 1.69.2): a build from a developer's checkout leaves out what agents and test runs write there: the
// agents' worktrees and settings (.claude/), the evidence and log folders (.ev-*/, .logs-*/), .env files anywhere
$dev = ['.claude/settings.json', '.claude/settings.local.json', '.claude/worktrees/agent-1/src/App.php', '.claude/worktrees/agent-1/.env',
    '.ev-s3/q25.tsv', '.ev-d6/inbox-390.png', '.logs-x/php.log', '.logs/br.log', '.env.local', 'deploy/docker/.env.production', 'web/.env'];
$in = array_values(array_filter($dev, fn($p) => !$excluded($p, $di)));
check('dockerignore: a developer checkout\'s .claude/ (agents\' worktrees), .ev-*/, .logs-*/ and .env files stay out of the image', $in === [], implode(', ', $in));

// 1.91.1: the design files (mockups, screenshots, about 15 MB) stay out of the image; the app reads only docs/faq
$design = ['docs/design/pilotage.md', 'docs/design/redesign/maquettes/socle/tokens.css', 'docs/design/screens-1.69.0/a.png'];
$in = array_values(array_filter($design, fn($p) => !$excluded($p, $di)));
check('dockerignore: docs/design stays out of the image', $in === [], implode(', ', $in));
check('dockerignore: the FAQ the app reads stays in', !$excluded('docs/faq/English/Privacy/Where my data goes.md', $di));
$reads = [];
foreach (glob("$root/src/*.php") as $f) foreach (file($f) as $n => $l) if (str_contains($l, 'docs/design') && !preg_match('~^\s*(\*|//|/\*)~', $l)) $reads[] = basename($f) . ':' . ($n + 1);
check('dockerignore: no code reads docs/design', $reads === [], implode(', ', $reads));

// nothing the image needs is left out: every tracked file of the app, the deploy scripts and the config
exec('git -C ' . escapeshellarg($root) . ' ls-files 2>/dev/null', $tracked, $rc);
$need = array_values(array_filter($rc === 0 ? $tracked : [], fn($p) => preg_match('~^(src|bin|web|deploy|config)/~', $p) || in_array($p, ['VERSION', 'Dockerfile', 'install.sh'], true)));
$lost = array_values(array_filter($need, fn($p) => $excluded($p, $di)));
check('dockerignore: no file the image needs is left out', count($need) > 100 && $lost === [], count($need) . ' tracked; left out: ' . implode(', ', array_slice($lost, 0, 5)));

// the same names are never committed by mistake
$notIgnored = [];
foreach (['fleet.json', 'fleet.json.lock', 'deploy/docker/.env', 'deploy/docker/.env.before-restore-20261202-1000', 'job.json', 'sync.lock', 'heal.log', 'latest.json', 'store.json', 'job.out'] as $p) {
    exec('git -C ' . escapeshellarg($root) . ' check-ignore -q --no-index ' . escapeshellarg($p) . ' 2>/dev/null', $o, $c);
    if ($c !== 0) $notIgnored[] = $p;
}
check('gitignore: the same state files are never committed', $rc !== 0 || $notIgnored === [], implode(', ', $notIgnored));
