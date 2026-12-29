# Agents' rights

**Agents' rights** (menu, **Agents**, then *Rights*; on a phone, *Agents* is in *More*) shows every rule that holds your agents back, in plain words, and lets you
loosen or tighten each one. (1.284.0)

## Reading a line
Each rule says what it covers. Under it, only what is worth knowing: who changed it (*Your choice*, *Your organisation*) and how many times it
made an agent ask you over the last 30 days. Nothing there: it is as it was at the start. **What asks you the most** leads straight to the rules worth changing.

## Fewer technical questions
With an agent team, **Technical points that can be undone** is on at the start: the session is told to do what it recommends and to write it down. Money, access,
production, a deletion, a mockup to approve or what cannot be undone still comes to you. (1.308.0)

To go further:
1. Turn on **The assistant answers the agents for you**. Until then, what it may answer alone is folded under it, because it does not count yet.
2. Put *Technical details* on *Answer, then tell me*, then *How it is built* if you wish.

For product questions, put *Product questions a confirmed rule covers* on *Without asking*: it answers those alone, by a rule you confirmed, and tells you. (1.300.0)

The assistant answers only when it is sure enough. The rest still waits for you in *To handle*.

## Let agents commit and push
Turn on **Record its work and send its own branch**. `git add`, `git commit` and the push of a work branch named in the command, like
`claude/fix-menu`, then go through without a question. The main branch, a forced push, a tag, a merge or a deployment always ask.

A session of your agent team does not need this: the team sends its branch after each answer.

## Let your agent team merge
**Merging their own work** lists the repositories of your agent team, one choice for each, *Ask me* at the start. On *Without asking*, the team
merges what a session finished, only when every check passed, and never a change to the checks, to the agents' rules or to a secret. A client's
repository has no such choice. If a merge publishes or installs something in that repository, this follows without you: leave those on *Ask me*.
You get a notification for each merge, and the last ones are listed there with their pull request, where a merge can be taken back.
This needs version 0.85.0 of your agent team. A session already open may merge only once it is opened again; turning it off holds at once. A
repository closed, then opened again, is back on *Ask me*. (1.286.0)

### Accept a single merge, with a touch
On *Ask me*, the team checks what a session finished, then asks you: "Accept a merge into …" waits in *For you*, in Talia and in the app, with the page of
the merge. You can also say "merge it" to see the request again. Said aloud, your yes still takes a touch.
It holds for that very work, once: if the agent went on since, nothing is merged and you are asked again. The team looks at everything once more before it
merges, and a notice tells you how it went, within a few minutes.
What changes the checks, the agents' rules, a deployment or a secret is not asked that way: you find it in the same place, with a link, to merge yourself on
GitHub or GitLab. This needs version 0.104.0 of your agent team. (1.323.0)

## By talking
Write, or say, "go over the rules of my agents": the assistant tells you what asks you the most and proposes. It changes nothing before
your yes, on a request that lists each change. *Go over them together*, on the page, opens that conversation.

## What stays yours
The main branch, deployments, merges (except by your agent team where you allowed or accepted them), deletions, installations, money over the budget you set, the agents' own settings. No setting and no
sentence changes these. If your organisation asks for every action to be approved, its rule wins and the line says so.

## Going back
Every choice can be changed back at any time. *Last changes* says what changed, when, and whether it was you or the assistant.
