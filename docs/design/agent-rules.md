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
| `merge.<hash>` | one repository of the agent team, kept and applied by the team (`Merges`) |
| `other`, `kept.<n>` | shown, never changed |

Each says who set it, how often it made the agents ask in 30 days, and its choices. The last 50 changes are kept.

## The work branch
« Record its work and send its own branch » is **off** until the person turns it on. It covers `git add`, `git commit` and
`git push [-u] origin <folder>/<name>`, with a closed list of readings around them (`PermCheck::BESIDE`). Anything not on the lists is a no. The branch is written in the command: a bare `git push`
sends whatever is checked out. What still asks: the main branch, a name without a folder, `refs/…`, a tag, `release/…`, a forced push, a
deletion, `--no-verify`, `--amend`, `add --force`, a variable, another folder, another remote, `.claude/`. « Ask me every time » and an
organisation's rule « always ask » win over it. `git push origin a/b:refs/heads/a/b` is accepted too, and depends on no setting of the repository. `git commit` runs the hooks the project already has, as it does when a person allows it.

Commands are read the way bash reads them. Under zsh (macOS), the differences were not tried.

It changes nothing for a session of the agent team: the team sends the branch itself after each answer.

## Merging (1.286.0, agent-network 0.85.0)
One rule for each repository of the agent team, **off** until the person turns it on. The team holds the rule, reads the checks at the forge and
merges: no model decides it, and the assistant never merges by itself. The team refuses it for a client's repository and what is kept for European models,
and never merges a change to the checks, the agents' rules or a secret. `GET`/`POST /api/sessions/repositories` carry `merge` and `merge_locked`.
- The page reads these rules apart (`/api/agents/rules/merge`): the team asks each forge first, and the rest must not wait.
- What was merged or refused arrives as a `Notification` event (`merged`, `merge_refused`, with `merge`: url, commit, branch, reason). It is
  shown, and the person is told of a merge; it changes no rule. Any session that reports to the board can send one: it is a message, not a
  proof. An address outside the team's repositories is left out, and the notice then says so. Merges and refusals are kept apart.
- By talking, a merge is allowed one repository a call, named in full on the first line of the request.
- An organisation's rule « always ask » turns off at the team what was allowed before (`Merges::enforce`, every hour), and « Ask me » stays possible.
- Allowing it is confirmed, and says that what a merge starts (a publication, an installation) starts too.
- The team's repository itself has no such choice: a merge there installs it. When an open session could not be told of a choice, the team's
  `warning` is shown as it is: the person stops that session.
- A repository closed to sessions, or not decided yet, is not listed. A team before 0.85.0: the page says to update it.

## One merge, accepted by a touch (1.323.0, agent-network 0.104.0)
Where merging is on « Ask me », the person had to open the forge. `MergeAsks` asks them here.
- A session asks its team for the merge as if it were allowed. The team looks at the files and waits for the checks, then sends a `Notification` event
  `merge_ready`: url, title, and `ready`, the commit. The board only writes it down; the worker asks the team which repository it is (`look`).
- It becomes a request of `Approvals` (tool `team_merge`): the same card in the app, on Android and on the PC. It always asks, whatever is allowed in advance; said
  aloud, it takes a touch (class B). What the person reads comes from what the team said, never from the words of a call: the model can only show that request again.
- The yes posts `/api/sessions/merge` with the address the team gave, the session and the commit. The team looks at everything again, and merges that commit or says why not.
- One request for each session: a later word of it (merged, refused, another commit) takes the earlier request away.
- « left to the person » (checks, agents' rules, deployment, secrets) and a locked repository become a gesture (`Gestures`), with the page of the merge when it is one of that repository's.
- The title is the agent's, shown as such. A session that sends a false one still only gets its own commit merged, after the checks.
- The team away: looked at again every five minutes, for a day.

## By talking
`agents_rules` reads the list; `agents_rules_change` changes up to five rules after one yes, on a request that names
each change, the first one on its first line. It always
asks, even when other actions are allowed in advance: an agent, a web page or an email cannot loosen a rule alone.

## Left out on purpose
- No grouped approval of commands, money, installs or code.
- No setting for the main branch, a merge by an agent on the person's own machine, a deployment, money over a budget.
- The page is one of the three of *Agents* since 1.287.0 (`pilotage.md`).
