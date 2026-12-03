#!/bin/sh
# Talixio agent installer (1.48.0): connects this machine's Claude Code to your Talixio board, in one command:
#   curl -fsSL '<your Talixio>/api/agents/install?c=<one-time code>' | sh
# It saves ~/.talixio/agent-hook.sh (and the listener, if asked), then adds the board's hooks to
# ~/.claude/settings.json: your other hooks and settings are kept, a backup is made first, and running it again
# replaces the Talixio hooks instead of adding them twice. Needs sh, curl, and python3, node or jq for the merge.
# With « Work without asking » (1.54.0) the sessions the board starts work in Claude Code's auto mode, with "ask" rules so
# pushes, rm -rf, installs, sudo and the agent's own settings still ask you, on the board. 1.68.2: saved in
# ~/.talixio/auto-settings.json, which the listener gives those sessions (claude -p --settings); the sessions you start
# yourself keep your settings. An older install put the mode in ~/.claude/settings.json: it is left there until you
# remove it (« Remove the machine-wide auto mode » on the board, then run the new command).
# The code works once, for 15 minutes. This script holds the board's address and token: keep it to your machines.
# The token is saved in ~/.talixio/agent.auth (mode 600), not in the scripts (1.56.1). 1.72.3: it is this machine's own
# token (revocable on the board), written as the header curl reads with -H @file, so it never shows on a command line.
# Everything runs in main(), called on the last line: a download cut short runs nothing.

main() {
  set -e
  D="$HOME/.talixio"
  C="${CLAUDE_CONFIG_DIR:-$HOME/.claude}"
  S="$C/settings.json"
  umask 077
  mkdir -p "$D" "$C"

  # 1.56.1: the token in a file of its own, readable by you only; the scripts read it from there. 1.72.3: the machine's
  # own token replaces the shared one an older install saved in agent.env
  rm -f "$D/agent.env" "$D/agent.auth"
  cat > "$D/agent.auth" <<'TALIXIO_ENV_EOF'
@AUTH_LINE@
TALIXIO_ENV_EOF
  chmod 600 "$D/agent.auth"
  cat > "$D/agent-hook.sh" <<'TALIXIO_HOOK_EOF'
@HOOK@
TALIXIO_HOOK_EOF
  chmod 700 "$D/agent-hook.sh"
  echo "Talixio: saved $D/agent-hook.sh (machine: @MACHINE_SHOWN@)."
  if [ @LISTENER@ = 1 ]; then
    cat > "$D/agent-listen.sh" <<'TALIXIO_LISTEN_EOF'
@LISTEN@
TALIXIO_LISTEN_EOF
    chmod 700 "$D/agent-listen.sh"
    echo "Talixio: saved $D/agent-listen.sh (it may start sessions in: @ROOTS_SHOWN@)."
  fi

  H=$(mktemp 2>/dev/null || echo "$D/hooks.$$.json")
  trap 'rm -f "$H" "$S.talixio-new"' EXIT
  cat > "$H" <<'TALIXIO_JSON_EOF'
@HOOKS_JSON@
TALIXIO_JSON_EOF

  A="$D/auto-settings.json"
  if [ @AUTO@ = 1 ]; then # 1.54.0: auto mode, if this Claude Code offers it; else it edits files without asking
    cat > "$A" <<'TALIXIO_AUTO_EOF'
@AUTO_JSON@
TALIXIO_AUTO_EOF
    if command -v "${TALIXIO_CLAUDE:-claude}" >/dev/null 2>&1 && ! "${TALIXIO_CLAUDE:-claude}" --help 2>/dev/null | grep -Eq '(^|[^A-Za-z-])auto([^A-Za-z-]|$)'; then
      sed 's/"defaultMode": "auto"/"defaultMode": "acceptEdits"/' "$A" > "$A.m" && mv "$A.m" "$A"
      echo "Talixio: this Claude Code does not offer auto mode: the sessions the board starts will edit files without asking (acceptEdits), the rest still asks. Update Claude Code and run a new install command for auto mode."
    else
      echo "Talixio: the sessions the board starts on this machine will work in auto mode: a model checks each step and refuses the risky ones, instead of asking you each time. Pushes, rm -rf, installs, sudo and changes to its own settings still ask you. The sessions you start yourself keep your settings."
    fi
    [ @LISTENER@ = 1 ] || [ -f "$D/agent-listen.sh" ] || echo "Talixio: only the listener starts such sessions: tick « Also install the listener » for it."
  else
    rm -f "$A" # unticked: the board's sessions ask as yours do
  fi
  # 1.68.2: an older install set the mode for every session, in your settings: it stays there until you remove it
  if [ @UNAUTO@ = 0 ] && [ -s "$S" ] && grep -q 'Bash(npm publish:\*)' "$S" && grep -Eq '"defaultMode" *: *"(auto|acceptEdits)"' "$S"; then
    echo "Talixio: an older install set auto mode for every Claude Code session on this machine ($S, permissions.defaultMode). It is left as it is. To remove it, tick « Remove the machine-wide auto mode » on the board and run the new command."
  fi

  if [ -s "$S" ]; then
    cp "$S" "$S.talixio-backup"
    echo "Talixio: your settings were saved first as $S.talixio-backup."
  fi
  tool="${TALIXIO_MERGE:-}"
  if [ -z "$tool" ]; then
    for t in python3 node jq; do command -v "$t" >/dev/null 2>&1 && { tool=$t; break; }; done
  fi
  # the merge: ours replace any earlier Talixio hook (a command naming .talixio/agent-hook.sh); every other hook stays
  case "$tool" in
    python3) python3 -I -c '
import json, os, sys
s, h, out = sys.argv[1:4]
cur = {}
if os.path.exists(s) and os.path.getsize(s) > 0:
    with open(s) as f: cur = json.load(f)
if not isinstance(cur, dict): raise SystemExit("not a JSON object")
ours = json.load(open(h))["hooks"]
hooks = cur.get("hooks") if isinstance(cur.get("hooks"), dict) else {}
for ev, groups in ours.items():
    kept = []
    for g in hooks.get(ev) or []:
        if not isinstance(g, dict): kept.append(g); continue
        hs = [x for x in g.get("hooks") or [] if ".talixio/agent-hook.sh" not in str(x.get("command", "") if isinstance(x, dict) else "")]
        if hs or not g.get("hooks"): kept.append(dict(g, hooks=hs))
    hooks[ev] = kept + groups
cur["hooks"] = hooks
un = json.load(open(h)).get("unauto")
cp = cur.get("permissions")
if un and isinstance(cp, dict):  # 1.68.2: remove the machine-wide mode an older install set, and its asks (yours stay)
    if cp.get("defaultMode") in ("auto", "acceptEdits"): del cp["defaultMode"]
    if isinstance(cp.get("ask"), list):
        cp["ask"] = [r for r in cp["ask"] if r not in un]
        if not cp["ask"]: del cp["ask"]
    if not cp: del cur["permissions"]
with open(out, "w") as f: json.dump(cur, f, indent=2); f.write("\n")
' "$S" "$H" "$S.talixio-new" ;;
    node) node -e '
const fs = require("fs"), [s, h, out] = process.argv.slice(1);
let cur = {};
if (fs.existsSync(s) && fs.statSync(s).size > 0) cur = JSON.parse(fs.readFileSync(s, "utf8"));
if (!cur || typeof cur !== "object" || Array.isArray(cur)) throw new Error("not a JSON object");
const ours = JSON.parse(fs.readFileSync(h, "utf8")).hooks;
const hooks = cur.hooks && typeof cur.hooks === "object" && !Array.isArray(cur.hooks) ? cur.hooks : {};
for (const [ev, groups] of Object.entries(ours)) {
  const kept = [];
  for (const g of hooks[ev] || []) {
    if (!g || typeof g !== "object") { kept.push(g); continue; }
    const hs = (g.hooks || []).filter(x => !String((x && x.command) || "").includes(".talixio/agent-hook.sh"));
    if (hs.length || !(g.hooks || []).length) kept.push({ ...g, hooks: hs });
  }
  hooks[ev] = kept.concat(groups);
}
cur.hooks = hooks;
const un = JSON.parse(fs.readFileSync(h, "utf8")).unauto;
const cp = cur.permissions;
if (un && cp && typeof cp === "object" && !Array.isArray(cp)) { // 1.68.2: remove the machine-wide mode an older install set, and its asks (yours stay)
  if (cp.defaultMode === "auto" || cp.defaultMode === "acceptEdits") delete cp.defaultMode;
  if (Array.isArray(cp.ask)) { cp.ask = cp.ask.filter(r => !un.includes(r)); if (!cp.ask.length) delete cp.ask; }
  if (!Object.keys(cp).length) delete cur.permissions;
}
fs.writeFileSync(out, JSON.stringify(cur, null, 2) + "\n");
' "$S" "$H" "$S.talixio-new" ;;
    jq) { if [ -s "$S" ]; then cat "$S"; else echo '{}'; fi; } | jq --slurpfile o "$H" '
      .hooks = (((.hooks | objects) // {}) as $h | reduce ($o[0].hooks | to_entries[]) as $e ($h;
        .[$e.key] = ([(.[$e.key] // [])[] | if type == "object" then
            (.hooks // []) as $all | .hooks = [$all[] | select(((.command? // "") | tostring | contains(".talixio/agent-hook.sh")) | not)]
            | select((.hooks | length) > 0 or ($all | length) == 0) else . end] + $e.value)))
      | if $o[0].unauto and ((.permissions | type) == "object") then .permissions |= (
            (if .defaultMode == "auto" or .defaultMode == "acceptEdits" then del(.defaultMode) else . end)
            | (if (.ask | type) == "array" then .ask = [.ask[] | select(. as $r | ($o[0].unauto | any(.[]; . == $r)) | not)] | (if (.ask | length) == 0 then del(.ask) else . end) else . end))
          | (if (.permissions | length) == 0 then del(.permissions) else . end) else . end' > "$S.talixio-new" ;;
    *)
      echo "Talixio: the script is saved, but this machine has neither python3, node nor jq to add the hooks to $S." >&2
      echo "Add these hooks to it by hand (merge them with the hooks already there):" >&2
      cat "$H" >&2
      exit 1 ;;
  esac || { echo "Talixio: $S could not be read as JSON, so it was left as it was. Fix it, or add the hooks by hand (Pilotage, Agents, Connect a machine)." >&2; exit 1; }
  mv "$S.talixio-new" "$S"
  echo "Talixio: the board's hooks are in $S (merged with $tool; your other settings are kept)."
  echo "Done. Start a new Claude Code session on this machine: it appears on the board."
  if [ @LISTENER@ = 1 ]; then
    echo "To start and stop sessions from the board, leave this running (a terminal, tmux, or a login item):"
    echo "  sh $D/agent-listen.sh"
  fi
}
main "$@" </dev/null
