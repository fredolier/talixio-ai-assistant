# Agents' rights (1.284.0)

The person was asked too many technical questions, and agents would not commit or push. Two needs: see every rule that holds an
agent back, and loosen or tighten it, on a page or by asking for it in the chat.

## Where the questions came from
- The assistant's own instructions (`Pilot::boardPrompt`) ranked every push at L5 or more, and `Pilot::sensitive()` stopped any answer
  that said « push ». Both now know the work branch (below).
- Every level started on « ask », and the assistant did not answer by itself.
- A commit message on several lines (`git commit -m "$(cat <<'EOF' … EOF)"`) was read as hidden code. A text quoted that way is text;
  anything else in the same place is still flagged (`PermCheck::split`).
- The brief a session starts with is the agent team's, not ours.

## One list
`AgentRules` gathers the rules, and decides nothing: each one stays where it is applied, and `set()` goes through that place's checks.

| Id | Where it is applied |
|---|---|
| `answers`, `level.L1` to `level.L5` | `Pilot` (its policy). L6 is not a rule: it is always the person's |
| `commands` | `AgentHub::setPerms` |
| `branch` | `AgentHub::ownBranch`, `PermCheck::ownBranch` |
| `habit.<hash>` | one command of one project, `AgentHub::setHabit` |
| `act.<tool>`, `shell` | `Settings` (`TALIXIO_AUTO_APPROVE`, `TALIXIO_SHELL`) |
| `said.<ref>` | the standing rules, `Pilot::source` |
| `grant.<task>.<hash>` | what one automation may do, `Routines::revoke` |
| `other`, `kept.<n>` | shown, never changed |

Each says who set it, how often it made the agents ask in 30 days, and its choices. The last 50 changes are kept.

## The work branch
« Record its work and send its own branch » is **off** until the person turns it on. It covers `git add`, `git commit` and
`git push [-u] origin <folder>/<name>`, with a closed list of readings around them (`PermCheck::BESIDE`). Anything not on the lists is a no. The branch is written in the command: a bare `git push`
sends whatever is checked out. What still asks: the main branch, a name without a folder, `refs/…`, a tag, `release/…`, a forced push, a
deletion, `--no-verify`, `--amend`, `add --force`, a variable, another folder, another remote, `.claude/`. « Ask me every time » and an
organisation's rule « always ask » win over it. `git push origin a/b:refs/heads/a/b` is accepted too, and depends on no setting of the repository. `git commit` runs the hooks the project already has, as it does when a person allows it.

It changes nothing for a session of the agent team: the team sends the branch itself after each answer.

## By talking
`agents_rules` reads the list; `agents_rules_change` changes up to five rules after one yes, on a request that names
each change, the first one on its first line. It always
asks, even when other actions are allowed in advance: an agent, a web page or an email cannot loosen a rule alone.

## Left out on purpose
- No grouped approval of commands, money, installs or code.
- No setting for a merge, the main branch, a deployment, money over a budget.
- The roles and the machines stay in Pilotage until they get their place (`docs/ROADMAP.md`, Projects).
