<?php
declare(strict_types=1);
// 1.72.8 (FrankenPHP step 1c, docs/design/frankenphp.md): both suites run against both web servers in GitHub Actions
// (.github/workflows/tests.yml), inside the image built from deploy/docker. The workflow reads the code and nothing more:
// no pull_request_target, read-only token, no secrets, every action pinned by commit. A FrankenPHP failure is a failed
// job: no continue-on-error, no fail-fast cancelling the other server, and a browser suite that cannot start fails
// instead of printing SKIP.
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);
$wf = (string)@file_get_contents("$root/.github/workflows/tests.yml");
$code = (string)preg_replace('/^\s*#.*$/m', '', $wf); // without comment lines
check('ci: the workflow is there', $wf !== '');
check('ci: it runs on pull requests and pushes to main, never pull_request_target', !str_contains($code, 'pull_request_target')
    && (bool)preg_match('/^on:\s*\n\s+pull_request:\s*\n\s+branches: \[main\]\s*\n\s+push:\s*\n\s+branches: \[main\]\s*$/m', $code));
check('ci: its token reads the code and nothing else', (bool)preg_match('/^permissions:\s*\n\s+contents: read\s*\n(?!\s+\w)/m', $code)
    && substr_count($code, 'permissions:') === 1 && !preg_match('/:\s*write\b/', $code));
check('ci: no secrets', !preg_match('/secrets\.|GITHUB_TOKEN|github\.token/', $code));
preg_match_all('/uses:\s*(\S+)(.*)$/m', $code, $u, PREG_SET_ORDER);
$loose = array_filter($u, fn($x) => !preg_match('#^[\w.-]+/[\w.-]+@[0-9a-f]{40}$#', $x[1]) || !preg_match('/#\s*v\d/', $x[2]));
check('ci: every action is pinned by its full commit, with the version beside it', $u !== [] && $loose === [], json_encode(array_column($loose, 0)));
check('ci: both servers, neither cancelling the other', (bool)preg_match('/server:\s*\[php, frankenphp\]/', $code) && (bool)preg_match('/fail-fast:\s*false/', $code));
check('ci: a failure is never hidden', !preg_match('/continue-on-error|\|\|\s*true|set \+e/', $code));
check('ci: the suites run in the image built from deploy/docker', str_contains($code, 'deploy/docker/base.Dockerfile') && (bool)preg_match('/docker build[^\n]*BASE_IMAGE=/', $code));
check('ci: each run names its server, the slow checks and a required browser', str_contains($code, 'TALIXIO_TEST_SERVER=${{ matrix.server }}')
    && str_contains($code, 'TALIXIO_SLOW=1') && str_contains($code, 'TALIXIO_REQUIRE_BROWSER=1')
    && (bool)preg_match('/--entrypoint php\s[^\n]*(\n[^\n]*){0,2}tests\/run\.php/', $code) && (bool)preg_match('/--entrypoint node\s[^\n]*(\n[^\n]*){0,2}tests\/browser\/run\.mjs/', $code));

// the browser suite: without Playwright it says SKIP and passes, unless asked to require it
$run = function (array $env) use ($root) {
    $p = proc_open(['node', "$root/tests/browser/run.mjs"], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp, $root,
        $env + ['PATH' => (string)getenv('PATH'), 'NODE_PATH' => '/nonexistent', 'HOME' => sys_get_temp_dir()]);
    $out = stream_get_contents($pp[1]) . stream_get_contents($pp[2]);
    return [proc_close($p), $out];
};
[$rc, $o] = $run([]);
check('ci: without Playwright, the browser suite still says SKIP by default', $rc === 0 && str_contains($o, 'SKIP'), $o);
[$rc, $o] = $run(['TALIXIO_REQUIRE_BROWSER' => '1']);
check('ci: with TALIXIO_REQUIRE_BROWSER=1, it fails instead', $rc === 1 && str_contains($o, 'Playwright'), $o);

// 1.72.12: the first run that got past the image build stopped in the PHP suite: bubblewrap (the shell, local connectors)
// could not create its namespaces in a plain `docker run` on Ubuntu 24.04. The suite runs as a sandbox-on assistant does
// (Fleet::spec: the sandbox's seccomp profile, no AppArmor profile, its own /proc), on a runner that allows unprivileged
// user namespaces as install.sh does for bubblewrap.
preg_match('/--entrypoint php\s[^\n]*(\n[^\n]*){0,3}tests\/run\.php/', $code, $phpRun);
check('ci: the PHP suite runs with the sandbox\'s protections, like a sandbox-on assistant', str_contains($phpRun[0] ?? '', '--security-opt seccomp=deploy/docker/seccomp-sandbox.json')
    && str_contains($phpRun[0] ?? '', '--security-opt apparmor=unconfined') && str_contains($phpRun[0] ?? '', '--security-opt systempaths=unconfined'), $phpRun[0] ?? '');
check('ci: the runner allows the sandbox\'s user namespaces', (bool)preg_match('/sudo sysctl -w kernel\.apparmor_restrict_unprivileged_userns=0/', $code));

// 1.72.13: in that run, the checks that ask git (assess C3, dockerignore) found nothing tracked: the checkout belongs to the
// runner's user and the suite runs as root, so git refused /src ("dubious ownership"); and the install checks that merge
// settings with jq found no jq. The test image trusts /src for git and has jq; the app image is unchanged.
preg_match('/docker build -t talixio-test:ci - <<.DOCKERFILE.\n(.*?)\n\s*DOCKERFILE\n/s', $code, $testImage);
check('ci: the test image lets git read the checkout and has jq', str_contains($testImage[1] ?? '', 'git config --system --add safe.directory /src')
    && (bool)preg_match('/apt-get install -y --no-install-recommends[^\n&]*\bjq\b/', $testImage[1] ?? '') && str_contains($testImage[1] ?? '', 'jq --version'), $testImage[1] ?? '');

// 1.72.25: an assistant moved to FrankenPHP failed to start in production (no capabilities, no new privileges), which the
// suites, run as root with Docker's defaults, could not see: CI also starts the image as Fleet::spec does
check('ci: the image is also started as the fleet starts an assistant, on both servers', (bool)preg_match('/run: tests\/fleet-smoke\.sh talixio:ci \$\{\{ matrix\.server \}\}/', $code));
$smoke = (string)@file_get_contents(dirname(__DIR__, 2) . '/tests/fleet-smoke.sh');
$spec = (new \Talixio\Fleet(test_dir('ci_smoke')))->spec('a', ['instances' => ['a' => ['memory_mb' => 512, 'cpus' => 1, 'sandbox' => true, 'web_server' => 'frankenphp']],
    'settings' => ['mode' => 'path', 'ollama' => false, 'google_client_id' => '', 'eu_provider' => '', 'domain' => 'x'], 'image' => ['current' => 'talixio:current']]);
check('ci: with the options Fleet::spec gives (no capabilities, no new privileges, read-only, the sandbox\'s seccomp and AppArmor)',
    $spec['HostConfig']['CapDrop'] === ['ALL'] && str_contains($smoke, '--cap-drop ALL') && in_array('no-new-privileges', $spec['HostConfig']['SecurityOpt'], true) && str_contains($smoke, '--security-opt no-new-privileges')
    && $spec['HostConfig']['ReadonlyRootfs'] === true && str_contains($smoke, '--read-only') && in_array('apparmor=unconfined', $spec['HostConfig']['SecurityOpt'], true)
    && str_contains($smoke, 'seccomp=$root/deploy/docker/seccomp-sandbox.json') && str_contains($smoke, 'TALIXIO_WEB_SERVER=frankenphp') && !str_contains($smoke, '--user'));
check('ci: and tries the admin page\'s sandbox check, read from the image', str_contains($smoke, 'Talixio\\Fleet::SANDBOX_PROBE')
    && str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/src/Fleet/Fleet.php'), '$this->exec($this->containerName($id), self::SANDBOX_PROBE'));
exec('bash -n ' . escapeshellarg(dirname(__DIR__, 2) . '/tests/fleet-smoke.sh') . ' 2>&1', $o2, $rc2);
check('ci: the smoke script parses', $rc2 === 0, implode("\n", $o2));

