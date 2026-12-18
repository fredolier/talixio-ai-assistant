#!/bin/sh
# Talixio agent hook: reports this coding-agent session to your Talixio board, word for word and as it happens,
# and brings back the answers you give there (a reply, allow, deny). Needs sh and curl (macOS, Linux, WSL).
#   sh agent-hook.sh event       report an event (the hook's JSON on stdin)
#   sh agent-hook.sh permission  report a permission request, wait up to TALIXIO_WAIT seconds for allow/deny
#   sh agent-hook.sh reply       report the end of a turn, then wait in the background for a reply (exit 2 wakes the session)
#   sh agent-hook.sh send <file> <session_id>   send a file the agent made (a report, a page, a PDF) to the session's thread
#   sh agent-hook.sh gesture <session_id> <kind> <command> [title] [link] [minutes]   a step only the user makes (kind: push,
#                                merge, label, deploy, script, other): written on Talia's screen and reminded, never run
#   sh agent-hook.sh status      Claude Code's status line (statusLine.command): prints how much of the plan is used and
#                                sends it to Talixio, at most every TALIXIO_USAGE_EVERY seconds (default 300) or when it moves
# A session started from the board by agent-listen.sh carries TALIXIO_JOB, which links it to that job.
# Other agents: pipe {"session_id":"…","hook_event_name":"Stop","last_assistant_message":"…","cwd":"…"} with TALIXIO_AGENT=<name>.
U=@URL@
T=@TOKEN@
# 1.72.3: curl reads the token from a file (-H @file), never from its command line, where ps shows it to every user of
# this machine. Installed by the one-line command, that file is ~/.talixio/agent.auth (this machine's own token, yours
# only, 600). A token given above, in TALIXIO_TOKEN or in an older install's agent.env goes into a private file of the
# same kind, removed on exit (printf is the shell's own: no command line either).
AUTH="${TALIXIO_HOME:-$HOME/.talixio}/agent.auth"
[ -n "$T" ] || T="${TALIXIO_TOKEN:-}"
[ -n "$T" ] || [ -f "$AUTH" ] || T=$(sed -n "s/^TALIXIO_TOKEN='\([0-9a-f]*\)'\$/\1/p" "$HOME/.talixio/agent.env" 2>/dev/null)
TA=
if [ -n "$T" ]; then
  TA=$(umask 077; mktemp 2>/dev/null) || TA="$HOME/.talixio-auth.$$"
  (umask 077; printf 'Authorization: Bearer %s\n' "$T" > "$TA") || exit 0
  AUTH=$TA
  trap 'rm -f "$TA"' EXIT
fi
T=
M=@MACHINE@
A="${TALIXIO_AGENT:-claude-code}"
WAIT="${TALIXIO_WAIT:-30}"
# 1.68.2: a session the board started (claude -p) has no terminal to fall back on: it waits nearly as long as Claude Code
# lets this hook run (120 s), then is told no, so it goes on instead of losing the request
[ -n "${TALIXIO_JOB:-}" ] && WAIT="${TALIXIO_JOB_WAIT:-100}"
mode="${1:-event}"
if [ "$mode" = send ]; then
  f="$2"; sid="${3:-}"
  [ -f "$f" ] || { echo "talixio: no such file: $f" >&2; exit 1; }
  [ -n "$sid" ] || { echo "talixio: give the session id too: sh $0 send <file> <session_id>" >&2; exit 1; }
  out=$(mktemp 2>/dev/null || echo "/tmp/talixio-send.$$")
  trap 'rm -f "$out" ${TA:+"$TA"}' EXIT
  code=$(curl -sS -m 300 -o "$out" -w '%{http_code}' -H @"$AUTH" -H "X-Talixio-Machine: $M" -H "X-Talixio-Name: $(basename "$f")" \
    -H 'Content-Type: application/octet-stream' --data-binary @"$f" "$U/api/agents/file?agent=$A&session=$sid" 2>&1) || { echo "talixio: Talixio could not be reached: $code" >&2; exit 1; }
  if [ "$code" = 200 ]; then
    # 1.72.17: a 200 that does not name the file kept nothing that can be shown: a failure, not "Sent to Talixio: , in ."
    name=$(sed -n 's/.*"name" *: *"\([^"]*\)".*/\1/p' "$out")
    [ -n "$name" ] || { echo "talixio: not sent: the answer (200) did not name the file: $(head -c 200 "$out")" >&2; exit 1; }
    printf 'Sent to Talixio: %s, in %s. The user can open it from the agent board.\n' \
      "$name" "$(sed -n 's/.*"folder" *: *"\([^"]*\)".*/\1/p' "$out")"
    exit 0
  fi
  echo "talixio: not sent ($code): $(sed -n 's/.*"error" *: *"\([^"]*\)".*/\1/p' "$out")" >&2
  exit 1
fi
if [ "$mode" = gesture ]; then
  # 1.129.0 (J3-6): JSON strings by hand (no jq): backslashes, quotes, tabs, line ends; other control characters dropped
  js() { printf '%s' "$1" | tr -d '\000-\010\013-\037' | sed 's/\\/\\\\/g; s/"/\\"/g; s/\t/\\t/g' | awk 'BEGIN{ORS=""} NR>1{print "\\n"} {print}'; }
  [ -n "${2:-}" ] && [ -n "${3:-}" ] && [ -n "${4:-}${5:-}" ] || { echo "talixio: sh $0 gesture <session_id> <kind> <command> [title] [link] [minutes|on:<watcher>]" >&2; exit 1; }
  min="${7:-0}"; on=""; case "$min" in on:*) on="${min#on:}"; min=0 ;; ''|*[!0-9]*) min=0 ;; esac # 1.137.0: on:<watcher>, due when it fires
  r=$(printf '{"session":"%s","kind":"%s","command":"%s","title":"%s","link":"%s","minutes":%s,"on":"%s"}' "$(js "$2")" "$(js "$3")" "$(js "$4")" "$(js "${5:-}")" "$(js "${6:-}")" "$min" "$(js "$on")" \
    | curl -sS -m 20 -H @"$AUTH" -H "X-Talixio-Machine: $M" -H 'Content-Type: application/json' --data-binary @- "$U/api/agents/gesture" 2>&1) || { echo "talixio: Talixio could not be reached: $r" >&2; exit 1; }
  case "$r" in *'"ok":true'*) echo "Written on the user's list: they will be reminded, and they mark it done. Do not run it yourself."; exit 0 ;; esac
  echo "talixio: not written: $(printf '%s' "$r" | sed -n 's/.*"error" *: *"\([^"]*\)".*/\1/p')" >&2
  exit 1
fi
if [ "$mode" = status ]; then
  # 1.109.0: rate_limits from the status line's JSON (Pro/Max plans, after the session's first answer), no jq needed
  in=$(tr -d ' \n\r\t')
  win() { printf '%s' "$in" | sed -n "s/.*\"$1\":{\([^}]*\)}.*/\1/p"; }
  num() { printf '%s' "$1" | sed -n "s/.*\"$2\":\([0-9][0-9.]*\).*/\1/p"; }
  f=$(win five_hour); w=$(win seven_day)
  fp=$(num "$f" used_percentage); fr=$(num "$f" resets_at); wp=$(num "$w" used_percentage); wr=$(num "$w" resets_at)
  [ -n "$fp$wp" ] || { printf 'Talixio\n'; exit 0; }
  line=Max
  [ -n "$fp" ] && line="$line ${fp%.*}% (5h)"
  [ -n "$wp" ] && line="$line ${wp%.*}% (week)"
  printf '%s\n' "$line"
  # 1.150.0: this session's cost so far (Claude Code's estimate at list price), to share the week among the sessions
  sid=$(printf '%s' "$in" | sed -n 's/.*"session_id":"\([A-Za-z0-9._:-]*\)".*/\1/p')
  cost=$(num "$in" total_cost_usd); dur=$(num "$in" total_duration_ms); dur=${dur%.*}
  st="${TALIXIO_HOME:-$HOME/.talixio}/usage.last"; now=$(date +%s); key="${fp%.*}/${wp%.*}/${cost%.*}"
  last=$(cat "$st" 2>/dev/null); lt=${last%% *}; lk=${last#* }
  case "$lt" in ''|*[!0-9]*) lt=0 ;; esac
  [ "$lk" = "$key" ] && [ $((now - lt)) -lt "${TALIXIO_USAGE_EVERY:-300}" ] && exit 0
  printf '%s %s\n' "$now" "$key" > "$st" 2>/dev/null
  extra=""; [ -n "$sid" ] && [ -n "$cost" ] && extra=",\"session\":\"$sid\",\"cost\":$cost,\"duration_ms\":${dur:-0}"
  printf '{"five":%s,"five_reset":%s,"week":%s,"week_reset":%s%s}' "${fp:-null}" "${fr:-0}" "${wp:-null}" "${wr:-0}" "$extra" \
    | curl -sS -m 3 -o /dev/null -H @"$AUTH" -H "X-Talixio-Machine: $M" -H 'Content-Type: application/json' --data-binary @- "$U/api/agents/usage" 2>/dev/null
  exit 0
fi
in=$(cat)
sid=$(printf '%s' "$in" | tr '\n' ' ' | sed -n 's/.*"session_id" *: *"\([^"]*\)".*/\1/p')
[ -n "$sid" ] || exit 0
# S1: an objective's deletion is judged on the paths this machine really reaches, which Talixio cannot see. For a Bash
# permission request, each word of the command goes with the path it leads to here, links and .. followed
# ("talixio_paths", '.' for the session's folder). A word sent nowhere is a deletion Talixio does not allow by itself.
real() ( # $1 absolute: the physical path, links followed; a part that does not exist is kept as written
  p=$1; n=0
  while [ -L "$p" ] && [ "$n" -lt 40 ]; do
    t=$(readlink "$p") || break
    case "$t" in /*) p=$t ;; *) p=$(dirname "$p")/$t ;; esac
    n=$((n + 1))
  done
  if [ -d "$p" ] && r=$(cd -P "$p" 2>/dev/null && pwd -P); then printf '%s' "$r"; return 0; fi
  d=$(dirname "$p"); b=$(basename "$p")
  [ "$d" = "$p" ] && { printf '%s' "$p"; return 0; }
  r=$(real "$d") || return 1
  printf '%s/%s' "${r%/}" "$b"
)
jesc() { printf '%s' "$1" | sed 's/\\/\\\\/g; s/"/\\"/g'; }
if [ "$mode" = permission ]; then
  case "$in" in *'"tool_name"'*'"Bash"'*)
    one=$(printf '%s' "$in" | tr '\n' ' ')
    cwd=$(printf '%s' "$one" | sed -nE 's/.*"cwd" *: *"(([^"\\]|\\.)*)".*/\1/p' | sed 's/\\"/"/g; s/\\\\/\\/g')
    cmd=$(printf '%s' "$one" | sed -nE 's/.*"command" *: *"(([^"\\]|\\.)*)".*/\1/p' | sed 's/\\[nrt]/ /g; s/\\"/"/g; s/\\\\/\\/g')
    case "$cwd" in /*)
      map="\".\":\"$(jesc "$(real "$cwd")")\""
      set -f; n=0
      for w in $(printf '%s' "$cmd" | tr ';&|()<>' '       '); do
        w=$(printf '%s' "$w" | tr -d "\"'")
        case "$w" in ''|-*|*[[:cntrl:]]*) continue ;; esac
        n=$((n + 1)); [ "$n" -gt 200 ] && break
        case "$w" in /*) p=$w ;; *) p=$cwd/$w ;; esac
        rp=$(real "$p") || continue
        map="$map,\"$(jesc "$w")\":\"$(jesc "$rp")\""
      done
      set +f
      # added last: a key of the same name earlier in the event does not count (the last one is read)
      case "$in" in *'}'*) in=${in%\}*}; in="$in,\"talixio_paths\":{$map}}" ;; esac ;;
    esac ;;
  esac
fi
r=$(printf '%s' "$in" | curl -sS -m 10 -H @"$AUTH" -H "X-Talixio-Machine: $M" -H 'Content-Type: application/json' \
  --data-binary @- "$U/api/agents/hook?agent=$A&job=${TALIXIO_JOB:-}" 2>/dev/null) || exit 0
seq=$(printf '%s' "$r" | sed -n 's/.*"seq" *: *\([0-9][0-9]*\).*/\1/p')
[ -n "$seq" ] || exit 0
# stopped from the board: the agent stops here
case "$r" in *'"stop":true'*) printf '%s\n' '{"continue":false,"stopReason":"Stopped from Talixio."}'; exit 0 ;; esac
# at the start of a session, the agent learns how to show the user a file it made (Claude Code adds this to its context)
case "$in" in *'"hook_event_name"'*'"SessionStart"'*) [ "$mode" = event ] && printf 'Talixio: to show the user a file you made (a report, an HTML page, a PDF, a picture), run: sh %s send <file> %s\nTalixio: when the next step is one only the user makes (a push, a merge, a label, a deploy, a script on a machine), write it down for them instead of waiting: sh %s gesture %s <push|merge|label|deploy|script|other> "<exact command>" "<title>" "<link>" [minutes|on:<watcher name>]\n' "$0" "$sid" "$0" "$sid" ;; esac
[ "$mode" = event ] && exit 0
out=$(mktemp 2>/dev/null || echo "/tmp/talixio-hook.$$")
trap 'rm -f "$out" ${TA:+"$TA"}' EXIT
ask() { curl -sS -m 15 -o "$out" -w '%{http_code}' -H @"$AUTH" "$U/api/agents/wait?agent=$A&session=$sid&for=$1&seq=$seq" 2>/dev/null; }
if [ "$mode" = permission ]; then
  end=$(( $(date +%s) + WAIT ))
  while [ "$(date +%s)" -lt "$end" ]; do
    case "$(ask permission)" in
      200) cat "$out"; exit 0 ;;
      204) sleep 2 ;;
      *) exit 0 ;;   # answered in the session itself, or Talixio unreachable: the usual prompt shows
    esac
  done
  [ -n "${TALIXIO_JOB:-}" ] && printf '%s\n' '{"hookSpecificOutput":{"hookEventName":"PermissionRequest","decision":{"behavior":"deny","message":"No answer from Talixio in time; ask again."}}}'
  exit 0
fi
# reply: in the background (asyncRewake) for up to a day, until the session moves on
end=$(( $(date +%s) + 86400 ))
while [ "$(date +%s)" -lt "$end" ]; do
  case "$(ask reply)" in
    200) { printf 'Message from the user, sent from Talixio:\n\n'; cat "$out"; } >&2; exit 2 ;;
    204) sleep 4 ;;
    410|401|404) exit 0 ;;
    *) sleep 30 ;;   # Talixio unreachable for a moment
  esac
done
exit 0
