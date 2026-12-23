<?php
declare(strict_types=1);
// 1.72.5 (FrankenPHP step 1b, docs/design/frankenphp.md): the image carries both servers, TALIXIO_WEB_SERVER picks one
// (php, the default, or frankenphp), and deploy/frankenphp/Caddyfile runs the app the way php -S does: the same php.ini
// values, the same router, no admin API, no certificates, no trusted proxies. Running FrankenPHP itself is 1.72.6's
// harness; here: the files, the launcher with a stand-in binary, and the router's own static-file branch.
require_once __DIR__ . '/../helpers.php';

$root = dirname(__DIR__, 2);
$d = test_dir('frankenphp-config');
$code = fn(string $f) => (string)preg_replace('/^\s*#.*$/m', '', (string)@file_get_contents("$root/$f")); // without comments
$caddy = $code('deploy/frankenphp/Caddyfile');
$launcher = "$root/deploy/talixio-web.sh";
check('frankenphp: the Caddyfile and the launcher are there', $caddy !== '' && is_file($launcher));

// the Caddyfile
check('frankenphp: no admin API (port 2019 would be a local door to reconfigure the server)', (bool)preg_match('/^\s*admin off\s*$/m', $caddy));
check('frankenphp: no certificates and no ACME: the server never calls out', (bool)preg_match('/^\s*auto_https off\s*$/m', $caddy)
    && !preg_match('/^\s*(acme_\w+|email|cert_issuer|on_demand_tls)\b/m', $caddy) && (bool)preg_match('/^http:\/\//m', $caddy));
check('frankenphp: no trusted_proxies or client_ip_headers: REMOTE_ADDR stays the address that connected', !preg_match('/trusted_proxies|client_ip_headers/', $caddy));
check('frankenphp: at least 10 PHP threads (a chat stream holds one for minutes)', preg_match('/num_threads\s+\{\$TALIXIO_WEB_THREADS:(\d+)\}/', $caddy, $m) === 1 && (int)$m[1] >= 10, $m[0] ?? '');
check('frankenphp: request bodies up to 510 MB', (bool)preg_match('/request_body\s*\{\s*max_size 510MB\s*\}/', $caddy));
preg_match_all('/-d ([a-z_.]+)=(\S+)/', (string)file_get_contents($launcher), $dm, PREG_SET_ORDER);
$missing = array_filter($dm, fn($x) => !preg_match('/php_ini ' . preg_quote($x[1], '/') . ' ' . preg_quote($x[2], '/') . '\s*$/m', $caddy));
check('frankenphp: the php.ini values are the -d flags php -S gets', count($dm) >= 6 && $missing === [], json_encode(array_column($missing, 0)));
// 1.72.18: web/router.php turns display_errors off, but only once it runs: a warning PHP raises while it reads the
// request (a body over post_max_size, too many form fields) came first and was printed into the answer, before its status
check('frankenphp: PHP never prints its warnings into an answer, from the start of a request', (bool)preg_match('/^\s*php_ini display_errors 0\s*$/m', $caddy)
    && (bool)preg_match('/^\s*php_ini display_startup_errors 0\s*$/m', $caddy) && (bool)preg_match('/^\s*php_ini log_errors 1\s*$/m', $caddy));
check('frankenphp: every request goes to web/router.php, and only it runs', (bool)preg_match('#root \* \{\$TALIXIO_ROOT:/opt/talixio\}/web\s*\n\s*rewrite \* /router\.php\?\{query\}\s*\n\s*php\s*\n#', $caddy)
    && !preg_match('/\b(file_server|php_server|php_fastcgi|reverse_proxy)\b/', $caddy));
check('frankenphp: no access log, errors to the container output', !preg_match('/^\s*log\s*\{/m', $caddy) && (bool)preg_match('/log default\s*\{[^}]*output stderr[^}]*level WARN/s', $caddy));

// 1.72.13: the CI run on FrankenPHP showed "HTTP/2 skipped because it requires TLS" and the same for HTTP/3 at each start,
// in the log the admin page shows. TLS is the Caddy in front's; this server speaks HTTP/1.1, as php -S does.
check('frankenphp: HTTP/1.1 only, so no warning about HTTP/2 or HTTP/3 at each start', (bool)preg_match('/^\s*servers\s*\{\s*protocols h1\s*\}/m', $caddy));

// the launcher, with stand-ins for php and frankenphp that record how they were started
$bin = "$d/bin"; @mkdir($bin);
foreach (['php', 'frankenphp'] as $b) {
    file_put_contents("$bin/$b", "#!/bin/sh\n{ echo \"$b \$*\"; env | grep -E '^(TALIXIO_ROOT|TALIXIO_WEB_HOST|TALIXIO_WEB_PORT|XDG_[A-Z_]+)=' | sort; } > \"$d/started.txt\"\n");
    chmod("$bin/$b", 0755);
}
$launch = function (array $env) use ($launcher, $bin, $d) {
    @unlink("$d/started.txt");
    $p = proc_open(['sh', $launcher], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp, $d,
        $env + ['PATH' => "$bin:/usr/bin:/bin", 'TALIXIO_ROOT' => '/opt/talixio']);
    $err = stream_get_contents($pp[2]); $rc = proc_close($p);
    return [$rc, (string)@file_get_contents("$d/started.txt"), $err];
};
[$rc, $s] = $launch(['TALIXIO_WEB_BIND' => '0.0.0.0:8080']);
check('frankenphp: by default the launcher starts php -S, as before', $rc === 0
    && str_starts_with($s, 'php -d variables_order=EGPCS') && str_contains($s, '-S 0.0.0.0:8080 -t /opt/talixio/web/public /opt/talixio/web/router.php'), $s);
[$rc, $s] = $launch(['TALIXIO_WEB_BIND' => '0.0.0.0:8080', 'TALIXIO_WEB_SERVER' => 'php']);
check('frankenphp: TALIXIO_WEB_SERVER=php starts php -S', $rc === 0 && str_starts_with($s, 'php -d'), $s);
[$rc, $s] = $launch(['TALIXIO_WEB_BIND' => '0.0.0.0:8080', 'TALIXIO_WEB_SERVER' => 'frankenphp']);
check('frankenphp: TALIXIO_WEB_SERVER=frankenphp starts FrankenPHP with our Caddyfile', $rc === 0
    && str_starts_with($s, 'frankenphp run --config /opt/talixio/deploy/frankenphp/Caddyfile --adapter caddyfile')
    && str_contains($s, "TALIXIO_WEB_HOST=0.0.0.0\n") && str_contains($s, "TALIXIO_WEB_PORT=8080\n") && str_contains($s, "TALIXIO_ROOT=/opt/talixio\n"), $s);
check('frankenphp: Caddy\'s own folders are not the data folder', !preg_match('#^XDG_\w+=/data#m', $s) && str_contains($s, 'XDG_DATA_HOME='), $s);
[$rc, $s] = $launch(['TALIXIO_WEB_BIND' => '[::1]:9001', 'TALIXIO_WEB_SERVER' => 'frankenphp']);
check('frankenphp: an IPv6 address is split too', $rc === 0 && str_contains($s, "TALIXIO_WEB_HOST=::1\n") && str_contains($s, "TALIXIO_WEB_PORT=9001\n"), $s);
foreach (['8080', 'localhost:', 'host:80a'] as $bad) {
    [$rc, $s, $e] = $launch(['TALIXIO_WEB_BIND' => $bad, 'TALIXIO_WEB_SERVER' => 'frankenphp']);
    check("frankenphp: a bind of '$bad' is refused, nothing started", $rc === 2 && $s === '' && str_contains($e, 'host:port'), "$rc $e");
}
[$rc, $s, $e] = $launch(['TALIXIO_WEB_BIND' => '0.0.0.0:8080', 'TALIXIO_WEB_SERVER' => 'apache']);
check('frankenphp: an unknown server is refused, nothing started', $rc === 2 && $s === '' && str_contains($e, 'php or frankenphp'), "$rc $e");

// the container: the entrypoint uses the launcher, and nothing switches anyone
$entry = (string)file_get_contents("$root/deploy/docker/entrypoint.sh");
check('frankenphp: the container starts the web app through the launcher', str_contains($entry, 'exec sh /opt/talixio/deploy/talixio-web.sh') && !str_contains($entry, ' -S '), $entry);
$base = $code('deploy/docker/base.Dockerfile');
$all = $base . $code('Dockerfile') . $code('deploy/docker/entrypoint.sh') . $code('deploy/docker/compose.yml');
check('frankenphp: the default stays php -S: no image or compose file sets TALIXIO_WEB_SERVER', !str_contains($all, 'TALIXIO_WEB_SERVER'));
check('frankenphp: the image takes the official FrankenPHP image, its version and digest pinned',
    preg_match('#ARG FRANKENPHP_IMAGE=dunglas/frankenphp:(\d+\.\d+\.\d+)-php(\d+\.\d+\.\d+)-trixie@sha256:[0-9a-f]{64}\n#', $base, $m) === 1
    && version_compare($m[2], '8.4.27', '>=') && str_contains($base, 'FROM ${FRANKENPHP_IMAGE} AS frankenphp'), $m[0] ?? '');
check('frankenphp: it adds the extensions the app needs, and checks them and the PHP version', str_contains($base, 'install-php-extensions gd zip')
    && preg_match('/foreach \(\[([^\]]+)\]/', $base, $m) === 1 && !array_diff(['"curl"', '"sqlite3"', '"pdo_sqlite"', '"mbstring"', '"gd"', '"zip"', '"xml"'], array_map('trim', explode(',', $m[1])))
    && str_contains($base, 'PHP_ZTS && version_compare(PHP_VERSION, "8.4.27", ">=")'));
check('frankenphp: its PHP is off the PATH: `php` stays the system\'s', str_contains($base, '/usr/local/lib/frankenphp/bin/php') && !preg_match('#cp [^;]*/usr/local/bin/php /out/usr/local/bin#', $base));
check('frankenphp: a missing library stops the build', str_contains($base, "if ldd /usr/local/bin/frankenphp") && str_contains($base, 'no Debian package owns'));
check('frankenphp: its PHP gets the upload-progress handler off too', str_contains($base, "echo 'session.upload_progress.enabled=0' > /usr/local/etc/php/conf.d/90-talixio-security.ini"));
check('frankenphp: the healthcheck is unchanged (one file, both servers)', str_contains($base, 'HEALTHCHECK --interval=30s --timeout=5s --start-period=20s CMD curl -fsS -o /dev/null http://127.0.0.1:8080/sw.js'));
// the PHP2Shell check can look at FrankenPHP's PHP, by its version and not the Debian package's
$p = proc_open(['sh', "$root/deploy/check-php2shell.sh"], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp, null, ['PHP_BIN' => PHP_BINARY, 'PATH' => '/usr/bin:/bin']);
$o = stream_get_contents($pp[1]); proc_close($p);
check('frankenphp: check-php2shell.sh checks the PHP it is given, by its own version', str_contains($o, '(' . PHP_BINARY . ')')
    && !preg_match('/Debian package|backports/', $o) && (bool)preg_match('/^(OK|VULNERABLE)  PHP ' . preg_quote(PHP_VERSION, '/') . '/m', $o), $o);

// the router's branch for FrankenPHP: outside php -S it sends the file itself, with the same rules
$route = function (string $uri) use ($root, $d) {
    $p = proc_open([PHP_BINARY, "$root/web/router.php"], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp, $d,
        ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => 'GET', 'TALIXIO_DATA_DIR' => "$d/data", 'TALIXIO_PROVIDER' => 'echo', 'TALIXIO_NOTIFY' => 'none', 'TALIXIO_EMBEDDINGS' => 'off', 'PATH' => getenv('PATH')]);
    $o = stream_get_contents($pp[1]); stream_get_contents($pp[2]); proc_close($p);
    return $o;
};
@mkdir("$d/data");
check('frankenphp: the router sends /app.js, made of web/app', $route('/app.js') === Talixio\AppScript::source());
foreach (['/icon.svg', '/manifest.json', '/app.css', '/i18n/fr.js'] as $f) {
    check("frankenphp: the router sends $f itself outside php -S", is_file("$root/web/public$f") && $route($f) === file_get_contents("$root/web/public$f"));
}
$raw = (string)file_get_contents("$root/web/public/app.html");
check('frankenphp: never the raw app.html: it goes through Web::handle', $route('/app.html') !== $raw);
check('frankenphp: nothing outside web/public with ..', !str_contains($route('/../src/Core/App.php'), 'namespace Talixio') && !str_contains($route('/../router.php'), 'Front controller'));

// 1.72.10: the build looks up which Debian package owns each of FrankenPHP's libraries. On trixie, `dpkg -S` on a path
// that usr-merge diverted (/lib/…/libreadline.so.8) exits 0 and prints only "diversion by … from/to" lines: the first
// CI build put "diversion by libreadline8t64 from" in packages.txt and apt-get stopped. Here the loop's own lines run with
// a stand-in dpkg that answers like trixie's.
$fake = "$d/dpkg-bin"; @mkdir($fake);
file_put_contents("$fake/dpkg", "#!/bin/sh\ncase \"\$2\" in\n"
    . "  /lib/x86_64-linux-gnu/libreadline.so.8) printf 'diversion by libreadline8t64 from: %s\\ndiversion by libreadline8t64 to: %s.usr-is-merged\\n' \"\$2\" \"\$2\"; exit 0 ;;\n"
    . "  /usr/lib/x86_64-linux-gnu/libreadline.so.8) echo \"libreadline8t64:amd64: \$2\"; exit 0 ;;\n"
    . "  /lib/x86_64-linux-gnu/libz.so.1) echo \"zlib1g:amd64: \$2\"; exit 0 ;;\n"
    . "esac\necho \"dpkg-query: no path found matching pattern \$2\" >&2; exit 1\n");
file_put_contents("$fake/readlink", "#!/bin/sh\necho \"\$2\"\n"); // the path as given: the test does not depend on this machine's /lib
chmod("$fake/dpkg", 0755); chmod("$fake/readlink", 0755);
$body = preg_match('#case "\$l" in /usr/local/\*\) continue ;; esac; \\\\\n(.*?)\n\s*done > /tmp/packages#s', $base, $m) ? str_replace("\\\n", "\n", $m[1]) : '';
$owners = function (array $libs) use ($body, $fake) {
    $p = proc_open(['/bin/sh', '-euc', 'for l in ' . implode(' ', $libs) . "; do\n$body\ndone"], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp, null, ['PATH' => "$fake:/usr/bin:/bin"]);
    $out = stream_get_contents($pp[1]); $err = stream_get_contents($pp[2]); $rc = proc_close($p);
    return [$rc, array_values(array_filter(explode("\n", $out))), $err];
};
check('frankenphp: the library lookup is there', $body !== '');
[$rc, $o, $e] = $owners(['/lib/x86_64-linux-gnu/libz.so.1', '/lib/x86_64-linux-gnu/libreadline.so.8']);
check('frankenphp: a library diverted by usr-merge gives its package, not the words of the diversion', $rc === 0 && $o === ['zlib1g', 'libreadline8t64'], json_encode([$rc, $o, $e]));
[$rc, , $e] = $owners(['/lib/x86_64-linux-gnu/libnone.so.1']);
check('frankenphp: a library no package owns still stops the build', $rc !== 0 && str_contains($e, 'no Debian package owns /lib/x86_64-linux-gnu/libnone.so.1'), $e);

// 1.72.25: the official image gives its frankenphp a file capability (cap_net_bind_service, for ports under 1024). An
// assistant's container drops every capability (Fleet::spec), so the kernel refused to run it: "exec: frankenphp: Operation
// not permitted", in a loop. Talixio listens on 8080: the binary is copied without it, and the build checks that
$cpLine = preg_match('/^.*\/usr\/local\/bin\/frankenphp \/out\/usr\/local\/bin\/.*$/m', $base, $mm) ? $mm[0] : '';
check('frankenphp: the binary is copied without its file capability (an assistant has none to give it)', str_contains($cpLine, 'cp -a --no-preserve=xattr /usr/local/bin/frankenphp '), $cpLine);
check('frankenphp: and the build stops if it still has one', (bool)preg_match('/getcap \/out\/usr\/local\/bin\/frankenphp/', $base) && str_contains($base, 'FrankenPHP: the binary still has a file capability'));
