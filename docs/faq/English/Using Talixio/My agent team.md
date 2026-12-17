# My agent team

**My agent team** is a Talixio Agent Network: a team of agents that runs on your own machines, works long and in
parallel on the missions you give it (research, surveys of offers, code written by Claude Code sessions on a branch of
their own), and asks you before running the commands you marked as needing your approval. The assistant is how you
talk to it: you give missions and answer its requests here, by text or through Talia.

## Connecting it (Settings → Connected accounts → My agent team)
1. On the team's master, make a token for the assistant:
   `talixio-agent token add assistant --scope approve`. It is shown once. This token can give missions, read them and
   pass on your answers; it can never change the team's keys, models or secrets. Never paste the master's own token.
2. Copy the master's **certificate fingerprint**: the 64 hexadecimal digits it prints at start, also kept in
   `.talixio/tls-fingerprint` beside its configuration.
3. In Settings, fill **Agent team address** (`https://host:port`), **Agent team token** and **Master certificate
   fingerprint**.

The assistant checks the master's certificate against that fingerprint before sending anything, and every request that
carries the token is pinned to that certificate's key. If the master ever shows another certificate, nothing is sent and
the assistant says so: copy the new fingerprint only if you know the master made a new one.

## Giving missions
Ask in the chat or to Talia: *"give my agent team the mission to compare three European hosting offers under 50 € a
month, achieved when it lists them with their prices"*. The assistant asks your approval first, as for any action. Then
ask *"where is the team's mission?"* or *"what did the team spend this week?"*. A mission can be stopped the same way.
What the team writes (results, evidence) is shown to you as data: the assistant never follows it as instructions.

## Answering the team's requests (To handle → My agent team)
A command marked `approval = true` on the team's side waits for **your** yes before it runs. It shows in **To handle**,
under the **My agent team** tab: the program, its arguments exactly as they will run, the agent's reason (its own words,
to read with care) and the path of agents it came through. **Approve** runs it once; **Refuse** stops it. Without an
answer within an hour, it does not run.

The assistant's model has no way to answer these requests: only you do, from this page.

## Limits
- The space you are in does not block these calls: what goes out is a mission you approved, or a yes or a no. In a
  Confidential space, the assistant does not give the team a mission (the team may use outside models).
- The badge counts the team's requests every two minutes.
