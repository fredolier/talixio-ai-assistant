// 1.72.6: the server the browser tests run the app on, from TALIXIO_TEST_SERVER: php (php -S, the default) or frankenphp
// (FrankenPHP with deploy/frankenphp/Caddyfile, through deploy/talixio-web.sh as in production; the binary from
// TALIXIO_FRANKENPHP or the PATH). Anything else stops the run: a typo must not quietly test php -S twice.
import net from 'node:net';
import { spawn } from 'node:child_process';
import { rmSync } from 'node:fs';
import { join } from 'node:path';

export const testServer = (() => {
  const s = process.env.TALIXIO_TEST_SERVER || 'php';
  if (!['php', 'frankenphp'].includes(s)) { console.log(`TALIXIO_TEST_SERVER must be php or frankenphp, not '${s}'`); process.exit(2); }
  return s;
})();

/** Starts the web app on 127.0.0.1:port with this environment; dataDir holds Caddy's folders. Returns the child process. */
export function startWeb(root, port, dataDir, env) {
  if (testServer === 'php') return spawn('php', ['-S', `127.0.0.1:${port}`, '-t', join(root, 'web/public'), join(root, 'web/router.php')], { env, stdio: 'ignore' });
  return spawn('sh', [join(root, 'deploy/talixio-web.sh')], { env: { ...env, TALIXIO_WEB_SERVER: 'frankenphp', TALIXIO_WEB_BIND: `127.0.0.1:${port}`, TALIXIO_ROOT: root,
    XDG_CONFIG_HOME: join(dataDir, '.caddy'), XDG_DATA_HOME: join(dataDir, '.caddy') }, stdio: 'ignore' });
}

/** A free port of this machine, and the wait until something answers on it: for a suite with a server of its own. */
export const freePort = () => new Promise(r => { const s = net.createServer().listen(0, () => { const p = s.address().port; s.close(() => r(p)); }); });
export const answers = async port => { for (let i = 0; i < 200; i++) { if (await new Promise(r => { const c = net.connect(port, '127.0.0.1', () => { c.destroy(); r(true); }); c.on('error', () => r(false)); })) return; await new Promise(r => setTimeout(r, 50)); } };

/**
 * Stops a suite's servers, then removes its folder. A server told to stop still finishes what it was writing (FrankenPHP
 * takes a moment): the folder goes only once they are gone, and again if a program they started writes in it meanwhile.
 */
export async function cleared(servers, dir) {
  await Promise.all(servers.map(s => s.exitCode !== null || s.signalCode !== null ? null : new Promise(done => {
    const late = setTimeout(() => s.kill('SIGKILL'), 5000);
    s.once('exit', () => { clearTimeout(late); done(); });
    s.kill();
  })));
  rmSync(dir, { recursive: true, force: true, maxRetries: 10, retryDelay: 100 });
}
