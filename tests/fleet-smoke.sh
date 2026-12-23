#!/usr/bin/env bash
# 1.72.25: the app image started the way the fleet starts an assistant (src/Fleet/Fleet.php, spec()), not the way the suites run
# it (as root, with Docker's default capabilities). Production found the difference: an assistant moved to FrankenPHP
# looped on "exec: frankenphp: Operation not permitted". For the server given, with its sandbox off and on:
#   - the container must answer its health check (the route Fleet's Healthcheck asks for) within 90 s;
#   - with the sandbox on, the check the admin page makes (Fleet::SANDBOX_PROBE, read from the image) must start, and its
#     output is printed either way.
# Usage: tests/fleet-smoke.sh IMAGE php|frankenphp. Exit 1 when one of these fails; the container's log is printed.
set -u
img="$1"; server="$2"
root="$(cd "$(dirname "$0")/.." && pwd)"
fail=0
for sandbox in off on; do
  name="talixio-smoke-$server-$sandbox"
  # Fleet::spec: every capability dropped, no new privileges, read-only system, /tmp in memory, the image's own user
  opts=(--cap-drop ALL --security-opt no-new-privileges --read-only --tmpfs /tmp:rw,nosuid,nodev,size=512m --pids-limit 512
    -v "$name:/data" -e TALIXIO_INSTANCE=smoke -e TALIXIO_BASE_PATH= -e TALIXIO_TRUSTED_PROXIES=private -e TALIXIO_STORE=/store)
  [ "$server" = frankenphp ] && opts+=(-e TALIXIO_WEB_SERVER=frankenphp)
  if [ "$sandbox" = on ]; then # what Fleet::spec adds for a sandbox-on assistant
    opts+=(--security-opt "seccomp=$root/deploy/docker/seccomp-sandbox.json" --security-opt apparmor=unconfined --security-opt systempaths=unconfined)
  else
    opts+=(-e TALIXIO_SANDBOX=off)
  fi
  docker rm -f "$name" >/dev/null 2>&1
  if ! docker run -d --name "$name" "${opts[@]}" "$img" >/dev/null; then echo "FAIL $server, sandbox $sandbox: the container did not start"; fail=1; continue; fi
  up=""
  for _ in $(seq 1 90); do
    if docker exec "$name" curl -fsS -o /dev/null http://127.0.0.1:8080/sw.js 2>/dev/null; then up=1; break; fi
    sleep 1
  done
  if [ -n "$up" ]; then echo "ok   $server, sandbox $sandbox: the assistant answers its health check"
  else
    echo "FAIL $server, sandbox $sandbox: no answer to the health check in 90 s; the container's log:"
    docker logs --tail 40 "$name" 2>&1 | sed 's/^/       /'
    fail=1
  fi
  if [ "$sandbox" = on ]; then
    mapfile -t probe < <(docker exec "$name" php -r 'require "/opt/talixio/src/autoload.php"; echo implode("\n", Talixio\Fleet::SANDBOX_PROBE), "\n";')
    if [ "${#probe[@]}" -lt 2 ]; then echo "FAIL $server: Fleet::SANDBOX_PROBE could not be read from the image"; fail=1
    else
      out="$(docker exec "$name" "${probe[@]}" 2>&1)"; rc=$?
      if [ "$rc" = 0 ]; then echo "ok   $server, sandbox on: bubblewrap starts (the admin page's check)"
      else echo "FAIL $server, sandbox on: bubblewrap does not start (exit $rc): $out"; fail=1; fi
    fi
  fi
  docker rm -f "$name" >/dev/null 2>&1; docker volume rm "$name" >/dev/null 2>&1
done
exit "$fail"
