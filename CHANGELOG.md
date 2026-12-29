# Changelog

The version number is in `VERSION`; the app shows it at the bottom of the menu, in Settings → Updates
and with `talixio version`. Each delivery raises it and adds a line here.

## 1.330.0 (2026-12-29)
- **Talia opens and shows on your PC.** From your phone or the PC, say « open the quote on my PC », « put the dashboard on the screen », « turn the sound
  down », « lock my PC ». She opens a page of your assistant, a document of its library, one of your apps, a web site, or a document of the PC's own
  Documents and Desktop folders.
- **You turn it on once, on the PC**: Talia's settings, *Talia may act on this PC*. The same switch is in the menu of her icon near the clock, and stops
  everything. Her last gestures are written in the settings, and Windows tells you what she opened.
- That is all she can do there: the list is held by the PC itself, which refuses anything else. She starts no program, types nothing, deletes nothing, and does nothing
  while the PC is locked. After reading a mail or a web page, she asks you before any gesture.
- Update Talia on the PC to have it. Not tried yet on a real PC with a real voice.

## 1.328.0 (2026-12-29)
- **Your words show while you speak on the web page too**: on Talia's screen, and under the field when you dictate in a message or a form.
- **Talia's screen has a *Send* button** while she listens, and no longer cuts you after 1.1 seconds of silence: hands-free waits 2 seconds. Without
  hands-free, nothing leaves before *Send*, and you can speak for five minutes instead of thirty seconds. She writes « I have it, I am on it. » once
  your message is received.
- Dictating in a field takes one request instead of two, and nothing goes through the library any more.

## 1.327.0 (2026-12-29)
- **Your words show while you speak to Talia**, on the phone and on the PC. Every second or two what you said so far is written on the screen, instead of
  all of it after the end.
- **She no longer cuts you.** When you touch the light, you can stop to think and speak for five minutes; before, 1.1 seconds of silence ended your
  sentence, and 30 seconds in any case. **Nothing leaves before you touch *Send***. *Correct* puts your words in the field, *Cancel* forgets them.
- **She says when she has your message**: « I have it, I'm on it ». If your assistant or the transcription cannot be reached, what you dictated is kept
  whole, to be sent later.
- Called by her name or by a headset's button, and when she listens for your answer, she still sends by herself, after 2 seconds of silence. Update the apps to have all this.
- With the transcription made on the server itself (whisper.cpp), the words come by parts, at your pauses. Not tried on a real phone yet.

## 1.324.0 (2026-12-28)
- **You can paste a text of several lines to Talia**, on the phone and on the PC: it keeps its lines. Before, the field held a single one. The answer you
  write yourself to an agent's question takes several lines too.
- **You can give her pictures and files**: paste them in the field, or touch the paperclip. On the PC you can also drop them on her window. Each one shows
  above the field, with a cross to take it away, and nothing leaves before you send. Up to 50 MB in one message.
- On the PC, Enter sends and Shift + Enter starts a line. On the phone, Enter starts a line and *Send* sends.
- What you are writing stays when you close the field, and comes back with its files when they could not be sent. Update the apps to have all this.

## 1.323.0 (2026-12-28)
- **Accept a merge with one touch, from Talia or the app.** When an agent of your team finished a piece of work and its checks passed, « Accept a merge into … »
  waits in « For you », with its title and its page. Your yes merges that very work, once. Said aloud, it still takes a touch.
- **Your yes never reaches further than what you saw**: if the agent went on since, nothing is merged and you are asked again. Your agent team looks at everything
  once more before it merges, and a notice says how it went.
- **What changes the checks, the agents' rules, a deployment or a secret is not asked that way**, nor anything on a client's repository: you find it as a gesture
  only you make, with its link.
- Needs version 0.104.0 of your agent team. An agent's session already open asks once it is opened again, which happens at night. Not tried with a real team yet.

## 1.322.0 (2026-12-28)
- **The model inventory of a server can be set by the tool that manages the server** (talixio-debian), instead of by hand on the admin page: it gives
  the address and the key, which it never shows. The assistants restart only when something changed.

## 1.321.1 (2026-12-28)
- **Updating a backup server: the approval says everything that will be done.** Such an update locks the backups the server keeps; talixio-cli then
  reads the backup password on each machine, to open them again. Your approval now names these machines, and says which backups stay locked and why.
  Said aloud too. It needs talixio-cli 1.60.0; with an older one, nothing changes.

## 1.321.0 (2026-12-28)
- **« What does it want? » is answered about the message in front of you.** Talia did not know which message you had open, and lost an agent's name when the
  voice bent it. She now reads that message back at once, with its choices. In technical words, she explains it. Asking never sends an answer.
- **On your phone and your PC, a message stays on the screen while you speak of it**, with the answer under it. Before, the microphone took you back to
  Talia's first screen. Update the apps too.
- **What an agent leaves to you waits in « For you »**, with something to touch, even when it asks no question (« what is left is yours: … »).
  Before, such a message passed for a report. A merge is still never made from there: you do it, or allow it for a project in *Agents' rights*.
- **What you answer aloud goes to the message on your screen**, never to another one read before it: when they differ, nothing is sent and she says so.
- *Settings → Speed* also shows how long Talia takes to understand a sentence, and the longest wait behind other work.
- Not tried with a real model or on a real phone yet.

## 1.320.0 (2026-12-28)
- **The model inventory is set once for the whole server**: admin page → Settings → « Models that stop ». Its address and its key go to every assistant, and
  people no longer have to enter them in their own settings, nor can they change them there.
- It also works when the inventory is behind the same public address as the assistants: give its private address beside its name.

## 1.319.0 (2026-12-28)
- **« What is left to code in my-project? »** sends your agent team to read the code, without changing anything, and not only the project's own list of
  tasks. The answer starts with what costs you most, with the date when there is one, and says apart what was only read in the documents.
- **It ends with « what do I start with? »** and one choice advised. Your answer starts the work; nothing starts by itself.

## 1.318.0 (2026-12-28)
- **An improvement can go through several repositories.** What you ask may need the assistant and your agent team to change together. The first session
  works in the first repository you chose; when it finds that another must change too, a session opens there, with what is needed. Projects shows each one.
- **Choosing the repositories is asked where it matters**: in Projects, « What I cannot do yet » unfolds and lists those of your agent team, to tick. Or write
  « prepare the improvements in my-assistant and fleet ». Before, it was a field to find in the settings, with a single name.
- A session that stopped short can be tried again, there only: it goes on where it was if it is still open. You still look at each improvement before it is merged.

## 1.317.1 (2026-12-28)
- **Talia for Windows hears you again when she also listens for her name.** On some PCs she could not use the microphone as soon as you clicked
  her light: her own wait for « Talia » still held it. She now lets it go first, and takes the microphone by the way that worked before.
- **She says why the microphone does not open**: none found, not allowed by Windows, or kept by another program, with a button to the right page of Windows' settings.

## 1.317.0 (2026-12-28)
- **Your agent team has its page: Agents → My team.** The first card says which version runs, which one is ready, and has **Update now**. It was in
  *To handle*, on a tab nobody looked for. Below: what is for you to decide, its agents, its missions; the rest is folded, one line each.
- The update is also reached from *Settings → System → Updates*, from Search (Ctrl K), and from a line above the board of sessions. The tab
  carries a number when a version is out.
- *To handle* only holds what waits for you. Its tab for the team shows when the team asks something.
- In French the interface now says « ma flotte d'agents » everywhere, the word people use.
- *Connect a machine* no longer opens by itself over the page on a phone, nor for who already has an agent team.

## 1.316.0 (2026-12-28)
- **A question shows what there is to decide.** « Do you approve the whole list? » came without the list. Its points are now under the question, in
  everyday words, and *See what there is to decide* opens the agent's own message and the files it sent: in *To handle*, *Projects*, Talia, and her apps for Android and Windows.
- **A question starts with its context**, in two short sentences: where the work stands, and why the agent asks now. Read aloud and in the notification too.
- A session of your agent team that asks you to approve something it neither wrote nor sent is asked for it first, once a day. If it is still
  missing, you get the question with its message. This approves nothing, and what is missing is never approved by the assistant alone.
- What deletes, pays or publishes is named in the question itself, never only in its list, and such a choice is not marked as recommended.
- The questions written for you are asked for with careful spelling. Not tried with a real model yet.
- To have it on your phone and your PC, update the apps too.

## 1.315.0 (2026-12-28)
- **All your agents go on alone, in one gesture.** Say « let all my agents go on alone », or touch *Let them all go on alone* in Projects, with where
  they stop if you like. Each open agent carries on, takes what it recommends and keeps its questions for the end. What cannot be undone stays yours.
- An agent that asks for a permission, shows you a mockup, or asks about a deletion, a merge, an e-mail or a payment gets nothing: the answer names
  it, and your answer is still needed there.
- « Let it go on alone… », on one agent's card, no longer counts as your word on a mockup it had sent meanwhile.
- **An answer proposed for you no longer promises what you would do.** « I will run these commands on my PC » left an agent waiting for days. The
  agent now does everything else first, then gives you the exact steps. Such a promise is never sent alone. Not tried with a real model yet.

## 1.314.0 (2026-12-27)
- **Talia for Windows is a real application**, with the screens of the Android app: her light, what she answers, *For you*, *Objectives* and her
  settings, in a window of her own. A field to write is always there. Made larger, the window shows the three side by side. It replaces the
  program in a terminal.
- **Two steps to have her.** Download the file from your assistant and open it: she installs herself for your account and opens. Then *Connect this
  PC*: your assistant asks in the browser, you accept, and there is no address and no code to type. A PC already connected with the program before stays connected.
- Her window closed, she stays near the clock: say « Talia », and the answer comes in the corner of the screen. She can open with Windows, and tells you when
  something waits. *Try*, in her settings, says whether the microphone and the loudspeaker work.
- Not in this version: recording a meeting, which stays on the phone. The file is not signed, so Windows warns when you open it the first time.
- When the PC is locked, Talia neither listens nor answers, and an answer under way stops.

## 1.313.0 (2026-12-27)
- **A file said sent that never arrived is told.** A code session of your agent team could answer « I sent you the files » when they were
  only in the Claude app. The assistant now says it next to the answer, in the session's thread. With your agent team in 0.95.0 or newer,
  these files also come here, mockups to approve included, and the answer names what did not arrive.
- **A mockup is never accepted by words you wrote before seeing it.** Written while the session worked and read by it after its file, they
  counted as your answer, and the assistant could then accept the mockup by itself.
- **A file asked for again shows again.** Sent a second time without a change, it stayed out of the thread and of the question.

## 1.312.0 (2026-12-27)
- **« Talia » as a wake word: a model that just reaches the bar.** It hears 80 % of synthetic « Talia » it never learnt from, the least we ask, with
  less than one false wake per hour of real sound. Words that sound close (« Dalia », « Italia ») still wake it about one time in seven. The phone
  takes it by itself once it is measured again and published, which happens only if it still reaches the bar; not tried with a real voice yet.

## 1.311.1 (2026-12-27)
- **Talia understands your language, even a single word.** « Allô » could come back in Russian: the language was guessed at each sentence.
  When the interface is in French, what you say to Talia and dictate is now read as French, on the PC, the web page and the Android app.
  Settings → Documents → *Language I speak* chooses another one, or leaves it recognised each time. Meetings are unchanged.
- **talia-pc listens better.** After Enter, ask your question at once. « Talia » alone opens the microphone again, and a sentence
  not understood is asked again, without Enter. Its own signal and the key pressed are no longer taken for a voice, which could end
  the listening before you spoke; the first word is kept, a soft voice is heard, and the noise of the place is taken into account.
- talia-pc writes its accents correctly in MobaXterm and Git Bash.

## 1.311.0 (2026-12-27)
- **Mockups and texts to approve are looked at right in the question**, in *To handle*, *Projects*, the session and Talia, on the web and in the Android app. A picture opens full screen: scroll it, make it
  larger, then « It suits me » or « To change » with a remark, typed or dictated. A short text is read in place. A long document or a page opens in the assistant, on the right file, with one touch.
- Each thing gets its own answer, and all of them go to the agent together. If a mockup was changed since you opened it, your answer is not sent, spoken or
  written: you are offered to see it again. A second version sent under the same name is always the one shown.
- **The assistant never approves a mockup or a text for you**, whatever you let it answer by itself. Only a rule you confirmed that speaks of mockups, screens
  or texts can do it. As soon as an agent sends you a file, its question comes to you. An objective is not reached, and its work is not merged, while a mockup waits for you.

## 1.310.0 (2026-12-27)
- **Several questions of an agent are one small form**: one choice, boxes to tick, or your own words, typed or dictated. What is recommended is already ticked; a deletion, a payment
  or anything you always decide is never ticked for you. One button sends all your answers together. The same form is in *To handle*, *Today*, *Projects*, the session and Talia, on the
  web and in the Android app. It keeps what you ticked and wrote while the page refreshes.
- Aloud, the questions still come one after the other; the form then shows those that are left.

## 1.309.0 (2026-12-27)
- **Talia on a PC connects by itself.** Open talia-pc.exe: your assistant opens in the browser and asks whether to connect this PC.
  Accept, and Talia listens. No address, no code, no command to copy. The program downloaded from your assistant knows its address.
- Its window speaks French on a French PC, stays open to be read when something is wrong, and says so when no microphone can be used.
- **Reading the answer aloud no longer stops the program** (« WinError 50 »). Windows' voice now speaks the PC's language, with its accents. When
  the voice, the network or the microphone fails, it is said in words, and listening goes on when it can.
- Security: Windows' voice is started from Windows' own folder, never from a file of the same name left in the downloads.
- `./talia-pc.exe --check` says what works on this PC: the assistant, the microphone, the wake word, the voice.
- **It no longer stops in MobaXterm or Git Bash** (« UnicodeEncodeError »): a character the terminal cannot show is replaced.
- The button in your devices now says *Connect a phone or a PC*.
- A PC signed out from your devices offers to connect again, instead of stopping.
- The download page says what to do on Windows, step by step. The command remains, under *Connect by hand*.

## 1.308.0 (2026-12-27)
- **What an agent asks is written for you**, everywhere it shows (Talia, *To handle*, *Today*, *Projects*, the session, notifications): one short question in
  everyday words, what each choice brings, the recommended one first. No file, setting, branch or internal number. When nothing plain can be shown, it says so,
  and one touch asks the agent to say it simply.
- **Several questions come one after the other.** « It waits for your six answers » now shows the six, one at a time, by touch or aloud; your answers go together after the last.
- **A technical point that can be undone no longer reaches you.** A session of your agent team is told to do what it recommends and to write it down. Money, access,
  production, a deletion, a mockup to approve or what cannot be undone still comes to you. Each one is on the session's page, where « No, that was wrong » stops it. To turn it off:
  *Agents' rights*, « Technical points that can be undone ».
- **A finished report is no longer « A question »**: Talia leaves it out of « For you », and *To handle* shows it as something to read.

## 1.307.0 (2026-12-27)
- **« Why did web1's backup fail? »**, typed or said to Talia (« pourquoi la sauvegarde de web1 a échoué ? »). The answer starts with the cause, in plain words: a
  backup disk that is not mounted, no room left, a server that was not reached. Then the machines concerned, and what to do.
- **You are told without asking** when a copy failed or is found damaged, a backup disk is not mounted, a copy is too old or the backup storage is almost full: once,
  again after three days if nothing changed, and when all is back to normal.
- It takes talixio-monit 1.20 on the collector and the Proxmox hosts; before that, the assistant says what is missing.

## 1.306.0 (2026-12-27)
- **« Add web1 to the backups »**, typed or said to Talia. The assistant finds the machine even when its name was badly heard, and says what
  would be saved: the size, the hour, the databases copied whole, and what is *not* copied whole. Say « oui »: the machine is added and its
  first copy starts. A notification then tells you how that copy ended.
- It only adds: a machine already saved is left alone, nothing is deleted or restored. When it cannot, it says why and changes nothing.
- The right to add a machine stays on the backup server: neither the assistant nor the console holds it. It has to be set up once
  (talixio-cli 1.49, *Your machines* in the FAQ).
- A machine left out of a plan now says why, instead of only « unreachable ».

## 1.305.0 (2026-12-27)
- **What the assistant cannot do yet is no longer lost.** When you ask for something it has no way to do, it says so, does the nearest part it can, and
  notes your request. The list is in Projects, « What I cannot do yet ». Choose a repository in *Settings → Connected accounts → My agent team*, and
  one touch has a session of your agent team prepare the improvement, as a draft to review. It can also start by itself, if you turn that on:
  one at a time, five a week at most.
- **« Learn to do it »** right after a request notes it and starts the preparation. « What can't you do yet? » reads the list.
- **« Did the web shop get my message? »**: yes with the time, not yet, or no because it had stopped.
- **« Let the web shop go on alone until step 5 »** sends that session what the button of 1.304.0 writes, without a touch.
- **« Do I have the latest version of Talia? »** compares the app on your phone with the one your assistant offers.
- **Paste an error, a log or a screenshot** and ask what to do: the answer is what went wrong, one next step, and an offer to have the project fixed.
  What is in the log never acts by itself.

## 1.304.0 (2026-12-27)
- **« Let it go on alone… », under the reply box of a session.** One press writes the words that let an agent go far: how far, questions kept for the end
  unless one stops all the work, what it recommends for the rest. Where it stops is selected: change it, then send.
- **The assistant's proposals no longer hold an agent back.** When a task is not finished, it proposes all that is left, up to the next real boundary of the
  project's plan, instead of one small step followed by a wait. What asks for you is unchanged.
- An objective, and a session opened by talking, start with the same words.

## 1.303.0 (2026-12-27)
- **Connect your Google account, and Gemini codes for you.** Agents → *AI sign-ins* → *Connect Google*: a Google page opens, you sign in, and you
  paste the code it shows. Nothing to do in a terminal. Then say « have Gemini add the total on demo »: your agent team gives the task to Google's own
  program, on your plan, with the same branch and the same checks as Claude Code. It works alone; its result comes in Agents (agent team 0.90.0).
- **Claude's sign-in is renewed on the same page** when it ends, with the same account.
- On a personal plan, Google may keep and read what Gemini is shown: only public repositories are given to it, unless the team's settings allow one
  more. Never a client's.
- Your agent team looks for these sign-ins in all that a session sends out, and lets nothing leave when one is in it. Better connect a Google account that
  holds nothing else you care about.

## 1.302.0 (2026-12-27)
- **Your morning point comes by itself.** At 8:00, one notification says how many things wait for you and what your agents did alone since the
  evening before. It opens Projects, where each question has its answers beside it. It takes the place of the agents' notices kept during the
  night, which stay in the app's bell. It holds numbers only, never a title: it can be read on a locked phone. No AI model is used, and a
  morning with nothing to say stays silent.
- **In Projects, until noon: *Since yesterday evening, without you***: missions finished, questions the assistant settled in your place, merges
  made. Unfold it to read each answer it gave; *Correct* opens the session it went to.
- « Le point du matin » asked of Talia says it too.
- The hour is in Settings → Channels → Notifications, *Morning point of your agents*; off = never.

## 1.301.0 (2026-12-27)
- **All your agents from one conversation, by voice too.** In Projects, « where are we? » answers at once: how many wait for you, what each one asks
  with its options, what is stuck, what moves. No AI model is used for it. The same to Talia, who reads the first question to you.
- **« Answer billing: A »** goes straight to that session, typed or said, without one more approval: the words are yours. If two agents fit the
  name, nothing is sent and you are asked which one. An agent that asks for a permission still waits for its buttons.
- **A *Speak* button in Projects**: say a sentence, hear the answer, and find both in the conversation. After reading a question, it listens again.
- **News in Projects shows the question itself**, with what answers it, instead of only saying that there is one.
- **Every microphone shows that it hears you**: as soon as it records (dictation, voice note, meeting, *Speak*), bars move with your voice, and the
  phone vibrates once. Nothing moves when nothing is heard; after a few seconds of silence it says so.
- **« A » answers the question you were read, never a later one**: if the agent asks something else since, nothing is sent and the new question is
  read to you; a request to approve shows the question and the option's words. A title never takes an answer meant for the project of that name.
- What the agents wrote counts as other people's words: right after the assistant has read it, what it stops or starts asks for your yes.
- What you tell the assistant in your own words is passed on with the name of the agent on the request, not a number.

## 1.300.0 (2026-12-27)
- **Your answers to the agents teach the assistant, from the first one.** On questions of product, business or values, one answer gives a rule on trial, for its project. The
  next proposal rests on it and shows it; press *Send this answer*, and the rule is confirmed. An answer the other way withdraws it.
- **It can then answer alone** the product questions (L4) that a confirmed rule covers, and tells you each time. Off until you allow it, in *Agents' rights* or
  *Autonomy*. Business and values still come to you, with what it recognises as touching money, access, production, a deletion or what cannot be undone.
- **What I know** shows the rules on trial, the answer each comes from, a button to use one in all your projects, and how many of these questions you had to answer this week.

## 1.299.0 (2026-12-27)
- **Talia by the headset's button, screen off.** A long press on the headset calls her while the phone is in a pocket: she listens by the
  headset's own microphone and answers in it. On a locked phone, nothing is asked before you unlock it, unless Android already holds the phone for
  unlocked, with a headset you trust for instance; the screen then shows only the light, and what decides or changes something
  still waits for the phone itself.

## 1.298.0 (2026-12-27)
- **The wake word « Talia » is heard better in noise.** Its training hears twice as many « Talia », more of them in noisy places. Tried once
  aside, it catches 81 % of the synthetic voices it never heard, with about one false wake every two hours of sound. The bar does not move: the
  model reaches your phone only if the official training holds it too.

## 1.297.0 (2026-12-27)
- **Talia's downloads are better guarded.** The app for the phone and the program for the PC are built by one machine that cannot publish, and
  published by another that builds nothing: a trapped component could no longer replace what your assistant fetches.

## 1.296.0 (2026-12-27)
- **The wake word « Talia » learns better.** Its training heard synthetic voices that did not say the word properly; they are out, and hours of
  real people reading in French and English now teach it what is not « Talia ». A model reaches your phone only once it hears at least four
  « Talia » out of five, with at most one false wake per hour of sound; until then the switch says that there is none.
- **On a locked phone**, what Talia was still listening to is dropped when the screen goes off.

## 1.295.0 (2026-12-26)
- **Talia's Android app records your meetings, screen off.** Touch the two people at the top, tell the room, put the phone down: the words show as they
  come, « What did we decide? » answers in writing, and a notification says when the summary is ready. Without a network, the sound stays on the
  phone and leaves when it is back.
- **It tells you when something waits for you**, usually within a quarter of an hour, on a locked phone too: how many things, never what.
- **On a locked phone, she shows and does nothing before you unlock it**: neither the last answer nor a card to decide, whoever holds the phone.
- **Talia is at hand everywhere**: the phone's side button, a button in the quick settings, a widget on the home screen. All are in the app's
  settings, *Always at hand*.

## 1.294.0 (2026-12-26)
- **Two more professions**: *Wealth adviser* and *Accountant* (Settings → Essentials → *Your profession*). As for a lawyer: what concerns a
  server is out of sight, a European AI is asked for, notices do not quote the content, people can be invited to a folder.
  - a space is a *client file*, at the *Confidential* level when the AI may read it;
  - the examples, the watch (tax and wealth, tax and payroll) and the first questions are those of the profession;
  - the assistant is told the limits: it never chooses an investment for a wealth adviser, and never says that it entered or filed
    anything for an accountant;
  - each has a **made-up client file** to try it on, with contradictions and a false reference to find.
- **Legal references**: article 990 I of the tax code is read under its whole name.
- **On a phone**, a long name of space no longer runs over its level at the top of the chat.
- **Privacy page**: the edge of the choice made for a masked name is darker, easy to see on a light screen.

## 1.293.0 (2026-12-26)
- **Two more voices for Talia made on the server: Gilles, a man, and a new Siwis, a woman.** They read French with a newer engine
  (Piper 1.9), in about a second. The UPMC and Alba voices come in their new versions too. All four may be used on a server that is
  sold, their authors named (FAQ, *Services on the server*). *Tom* is no longer downloaded, and stays where it already is.
- A server where the voice is already on changes nothing by itself: turn it off, then on again.
- **Fixed: a Piper installed by hand may come with a library that reports its use to Microsoft.** The assistant turns that off; the
  server's own voice uses a version that has no such sender.
- **Fixed: on Debian 13, `install-stack.sh` found no Docker Compose** and stopped without a word. It knows Debian's package, and says it
  when there is none.

## 1.292.0 (2026-12-26)
- **An objective goes on until its work is in the project.** Once the second session has read it, and only where you allowed merging (Agents →
  Rights → *Merge their work*), the session asks for its merge; your agent team checks and makes it as before. Elsewhere the merge waits for you,
  and so it does when no review could be made, or when you asked for something more meanwhile. What it repaired after remarks is not read again.
- **The stages are shown in Projects**: written, reviewed, merged. Installing stays yours, always.
- **Check what is installed**: once you have installed it, give the address in Projects. The session looks there from outside, changes nothing, and
  says what it saw, with a capture.
- The rule that keeps a web page from calling outside now comes before anything of the page, wherever it hides its first tags.

## 1.291.0 (2026-12-26)
- **A second session reviews the work before it is called finished.** When the assistant finds that the objective of an open session is reached,
  another session, which did not write it, reads its branch, runs its tests and looks for what is wrong. Its remarks go back once to the first
  one, which repairs what is right. The end says whether the work was reviewed, and why when it was not. It spends one more session of your
  plan for each objective; to turn it off: Settings → My agent team → *A second session reviews the finished work*.
- **Sessions on the same project know of each other**: what the others work on and on which branch, so that two of them do not do the same thing
  (agent team 0.88.0).
- A stop asked just as your agent team wakes a session is no longer lost.

## 1.290.0 (2026-12-26)
- **What your agents make is put away by itself.** Captures, pages and documents go to the library under *Agents → <project>*, in *Captures*, *Pages*
  or *Documents*. The same name again is a new version of the file instead of a copy beside it; a file you changed yourself is never replaced.
- **You see the result in Projects**: a session's mission lists what it made, captures as small pictures, with a link to everything made for the project.
- The sessions your agent team keeps open can send theirs (agent team 0.88.0). Such a file is read as someone else's writing, and a page runs its
  scripts only in its closed sandbox, as for your own agents.

## 1.289.0 (2026-12-26)
- **Fewer notifications.** What needs you (a question, a decision, a problem) still rings at once. What your agents have only *done* now waits up to
  an hour and comes in one message. Read it in the app meanwhile, and it does not ring at all.
- **Silent at night**, from 23:00 to 8:00: what comes meanwhile rings in the morning, in one message, what waits for you first. Security, your
  reminders, and what you could no longer stop in the morning (a publication about to go out) still ring at any hour. The hours and the grouping are in Settings → Channels → Notifications; the app's bell keeps everything at once.

## 1.288.0 (2026-12-26)
- **Give an objective to a session your agent team keeps open.** In Projects, open the session, *Give an objective*, and say what must be true for
  it to be finished. The assistant reads each answer, settles the technical questions, sends the session on, and comes to you only for what is
  yours to decide or once it is reached. The same by talking, and « lead the CSV import on the shop until its test passes » opens the session and
  gives it the objective with one yes. A push to the main branch, a merge, a deployment, a deletion and a payment stay yours.

## 1.287.0 (2026-12-26)
- **Agents takes the place of Pilotage** (menu *Delegate*; *More* on a phone), with three pages: *Sessions and machines*, *Rights*, *Roles*.
  *Agents' rights* is now one of them, so the menu has one entry less. Old links to Pilotage still open the board.
- **Objectives and missions are followed in one place, Projects.** Starting an objective on a repository stays on the board; the developments of
  your agent team, and starting several at once, are under it.
- The knowledge base tab is gone: *Files* shows the same.
- Stopping an objective no longer says it can be resumed: a stopped one cannot.

## 1.286.0 (2026-12-26)
- **Agents' rights: let your agent team merge its own work, repository by repository.** Off at the start. Once on, the team merges what a session
  finished when every check passed; never in a client's repository, nor a change to the checks, the agents' rules or a secret. You are told of each
  merge, and the last ones are listed with their pull request. The same by talking. Needs version 0.85.0 of your agent team.

## 1.285.0 (2026-12-26)
- **The Projects conversation speaks first.** When a mission asks something, ends or gets stuck, a message says so there, with a link that
  opens it and its document. As long as you say nothing it stays one message, kept up to date. No AI model is used for it, and the
  title of a mission more confidential than the conversation is never written there.
- **One conversation per project.** Under *By project*, a project opens on its own missions and its own conversation: what you entrust there
  is filed there, *Clean up* touches only its missions, and the assistant speaks of that project. *All the missions* leads back to the whole.

## 1.284.0 (2026-12-26)
- **Agents' rights: every rule imposed on your agents, on one page** (menu *Assistant*; *More* on a phone). Each says in plain words what it
  holds back, who set it and how often it made them ask, with the choice beside it. The last changes are written down.
- **The same by talking**: « go over the rules of my agents ». The assistant reads them, proposes, and changes them after one yes
  (`agents_rules`, `agents_rules_change`).
- **Record its work and send its own branch**: a new choice, off at the start. Once on, `git add`, `git commit` and the push of a named
  work branch no longer ask, objectives included. The main branch, a forced push, a tag, a merge and a deployment always ask.
- **Fewer questions about commits**: a commit message on several lines is no longer taken for hidden code, and the assistant ranks
  recording work and sending a work branch as a technical matter. It no longer adds a prohibition you did not set.
- **Security: the commands of an agent are read more strictly** before one goes on without you. A few unusual ones that used to pass now ask.
- *What the agent may do*, on a mission, follows your real rules and leads to the page.

## 1.283.0 (2026-12-26)
- **The notification that announces a version of your agent team has two buttons**: *Install now* and *Do not install it*. No page to open;
  what came of it is said in its place. Touching the notification itself opens *To handle → My agent team*.

## 1.282.0 (2026-12-26)
- **Projects: clean up the finished missions.** *Clean up*, beside *Ended since yesterday* and under the table, takes them all off the list;
  *Take off the list* does it for one. Nothing is deleted: *Undo* at once, or *Off the list* later. A session still open, waiting or at
  work stays, and a mission that moves again comes back by itself. The assistant can do it when asked (`mission_tidy`).
- **A session is named by its work**, no longer by the beginning of its instructions (« You are the session… », « Read CLAUDE.md first… »),
  and its summary no longer starts with a run's figures. Amounts are shown to the cent.
- **Fixed:** a mission opened just after going back to the list could close again by itself.

## 1.281.0 (2026-12-26)
- **« Update the fleet »**, said to Talia or written in the chat, moves your agent team to its latest version at once, and a notice says
  how it went. « Is the fleet up to date? » says which version runs, which one is out and which one is coming.
- **Your agent team updates itself the night after a new version is announced**, instead of a day later (team 0.79.0 or later). The notice
  and *To handle → My agent team* name the version that is coming, which may be one before the latest.

## 1.280.0 (2026-12-26)
- **Automations is one list.** What ran under three tabs (*On a schedule*, *Periodic checks*, *Watchers*) is one page: when, what the last
  time gave, the next time. One opens beside the list on a computer, on the whole screen on a phone.
- **A sentence makes one.** « Every Monday at 9, list my emails without an answer », « tell me if my site goes down »: what was
  understood shows in fields to correct. No AI model reads it.
- **Only when there is something new**: an automation can look each time and write only when it found something. The assistant can
  set it too (`schedule_task`, `only_news`).
- **What each time gave is kept**, with its cost; the messages already sent make the history of the existing ones.
- The regular check can be paused, and a paused automation stays paused when it is changed.
- Fixed: a message being written could be lost when you changed space just after typing, or while an answer was on its way in another space.
- Fixed: on the Notifications page, a notice with a web address in its text was cut into several links, some of them empty.
- Nothing of what you had set changes: same times, same instructions, same addresses for the services that call.

## 1.279.0 (2026-12-26)
- **Projects: one conversation to steer every agent.** Everything you entrust is in one list, whoever carries it out: research jobs, teams of
  roles, objectives, coding sessions, your agent team. The page opens on where it all stands; you answer the questions there and
  entrust the rest in your own words.
- **Each mission opens beside the conversation**: its steps, documents, cost and cap, what its agent may do. Accept it, ask for a
  correction, start it again, stop it, or file it in a project. On a computer, a table sorts and filters them all.
- **The menu is clearer.** *Automate* becomes *Delegate*: Projects, Automations, Pilotage. Apps is under *Work*. The one red count is To
  handle's. On a phone, Tasks keeps its place in the bar; Projects is in *More*. The *Background work* tab of Automations
  is gone: its history opens from the table of Projects.
- Fixed: a message being written is kept when you change space and come back (it was lost). A team whose roles all failed is now « failed », no
  longer « done ».

## 1.278.0 (2026-12-26)
- **Your latest word wins.** Told an agent that a priority no longer counts? Until now the assistant kept that as one past answer among
  others, the weakest of its sources, and went on putting the old priority first. It now reads what you last said to your agents, in
  any project, with its date: an older priority, rule, habit or answer that it goes against is set aside, and stays so.
- **A proposed answer says where it comes from**, under *Comes from:* on Pilotage → Agents: the priority, the rule or the earlier answer it
  rests on. **Forget** removes it for all your agents, and the answers that rested on it are worked out again. What your words set aside
  is shown with them, on the card and in *Autonomy*, with **It still counts** if the assistant misread you.
- Only your own words can set something aside, never what an agent wrote. A priority or rule removed in *Autonomy* also takes the pending
  answers that rested on it.

## 1.277.0 (2026-12-25)
- **"Git access"**, under "+ Git repository": give, replace or remove the token your agent team uses for GitHub, GitLab or your own forge.
  A masked field and your password; the team tries the token at its forge, keeps it, and only says whose it is and until when.
- A token goes through this assistant without being written there, is never shown again, and no conversation takes one. You get a
  security notice each time one changes.
- It needs version 0.77.0 of the team.

## 1.276.0 (2026-12-25)
- **The server's Debian package can be downloaded.** Each version on the main branch gets its release on GitHub, `v<version>`, with
  `talixio-assistant_<version>_all.deb` and its fingerprint in `SHA256SUMS`. It is built twice, installed and tried before it is
  published, and a published version is never replaced.

## 1.275.0 (2026-12-25)
- **One list of what to update.** With a model inventory set (Settings → Model and budget → *Models that stop*), its page "À mettre à
  jour" now shows the known security flaws of the libraries this assistant is made of, with the version that fixes each. The
  assistant sends their public names and versions once a day (`src/Core/Components.php`). It takes inventory 1.4.0; an older one ignores them.
- The inventory is told which models you really use, so it no longer puts forward the end of a model that only appears in the catalogue.

## 1.274.0 (2026-12-25)
- **You see that an agent works.** On Pilotage → Agents, an open session says it above the reply box, with three moving dots: "Working
  for 4 min", and what it runs when it tells. Silent for five minutes, the dots stop and it says when its last sign came.
- **An agent's conversation stays at its end.** On a phone it opened at the top each time. It now opens on the last message and
  follows what is written, the keyboard open too. Scroll up to read and nothing moves: a button leads back, and says when something came.
- **What Claude Code writes to itself is no longer shown as your words.** A background command that ends is one line, to unfold. It is
  no longer counted as your answer to the agent either, and no longer cancels a stop you asked for.
- The list is shorter: sessions finished for more than an hour are folded under one line, with the branch each left. A session of your
  agent team says so once, no longer "fleet · fleet".

## 1.273.0 (2026-12-25)
- **"+ Git repository"** on Pilotage → Agents: every repository your agent team can reach, GitHub and GitLab, with a search. Open one,
  and "open a session on it" is enough; close it, or mark it as a client's. No terminal, no line to write.
- The same by voice or in the chat: "add the repository cards", "cards belongs to a client". You approve first, with the repository's full name.
- An approval holds exactly what it showed: a repository, a project or a session that takes the same name before your yes is not the one opened or stopped.
- What the team's own settings refuse (a client's, one that stays in Europe) is shown, and only changed there.
- It needs version 0.75.0 of the team. A repository missing from the list is one its git tokens do not reach.

## 1.272.0 (2026-12-25)
- **My agent team's version is the first thing on its page** (To handle → My agent team). It was at the very bottom. It always says
  which version runs and when a new one was last looked for.
- **Check now** looks for a new version at once instead of within the hour. It installs nothing more than usual. The button needs
  version 0.73.0 of the team.

## 1.271.0 (2026-12-25)
- **"Open a session on my-project" is enough.** Said to Talia or typed, it opens a Claude Code session through my agent team, at once
  and without a model. Its link in the Claude app follows as a notice, about half a minute later. The repository's name can be said
  loosely: "anki" finds the one project that holds it, and you are asked when several do.
- As many sessions as you want, several on one project: "another session on demo", "from the branch develop", "named export",
  "to add the total". Each has its own branch and its own conversation.
- "Which sessions are open?" lists them with their links. "Stop the session export" ends one, its work pushed first.
- The sentence alone opens nothing from a Confidential or Secret space, from a forwarded message, nor during a meeting. A name a
  letter away from a project's is read back to you first.
- **Fixed: short answers from a chat app follow the level of the space they are in**, not that of the General space. A forwarded
  message is no longer taken for your own words.
- Needs version 0.71.0 of the team, with one line that opens your repositories (see the FAQ, *My agent team*).

## 1.270.0 (2026-12-25)
- **Two people can change a long page at the same time.** From about 2,000 lines, changes made in different places were taken for the
  same one, and one person's were lost unless that side was chosen. Both are kept now. The assistant's changes to a long file show one
  by one too, no longer as a single block.
- **The quick-add line of the tasks reads periods and hours.** "Fair from 3 to 5 March", "from 2pm to 4pm", "at noon", "in 2 hours",
  "end of the month", "next month", in French too. "De 14h à 16h" was read as 14 hours of work at 4 pm.
- **The filter above a table asks a column.** `city:paris`, `amount>100`, `date>=2027-01-31`, `city=paris|lyon`, `-lyon`,
  `"two words"`. Plain words work as before.

## 1.269.0 (2026-12-25)
- **An agent team that updates by itself tells you a day before.** You get a notice, and *To handle* → *My agent team* says from
  when. *Do not install it* sets the version aside, for instance one you did not publish. A failed update is said too.
- Needs version 0.67.0 of the team, set to `sudo fleet-auto auto`.

## 1.268.0 (2026-12-25)
- **My agent team is updated with a button.** *To handle* → *My agent team* → *The team's version* says which version it runs and
  whether a newer one is out. *Update the team* asks its machine to install it: the package is checked, and the version before comes
  back if something no longer works. Nothing starts while a mission runs.
- It is off until someone allows it, once, on the team's machine: `sudo fleet-auto button` (you press) or `sudo fleet-auto auto` (by
  itself when nothing runs). Needs version 0.66.0 of the team.

## 1.267.0 (2026-12-25)
- **Talia for Android: *For you* and *Objectives*, on each side of the light.** *For you* lists what waits for you, the oldest first: a
  request to approve, a question of an agent, something only you can do. Open one to say *Yes* or *No*, choose an answer, or write your
  own. What must be decided in the assistant (allowing a command, for instance) says so and opens it.
- *Objectives* shows everything your agents work on, whoever does it, and how far it is when that is known: checks that pass, parts done,
  publications out. An objective can be stopped from there, with two touches.
- Over the lock screen, both lists wait until the phone is unlocked.

## 1.266.0 (2026-12-25)
- **Talia for Android is an app of its own.** It no longer shows the assistant's page: its home, the light you speak to, the answers and
  the settings are its own screens. What Talia knows and does stays on your assistant.
- **Your phone is connected with a code**, once: open the assistant on your PC, *Settings* → *Security* → *Connect a phone*, and scan.
  Without the camera, type the address and the six-sign code shown under the QR code. Already on the phone? *Connect Talia on this
  phone*, on the download page. If you were signed in to the earlier app, the update keeps the connection.
- **Answers come as you speak**: a sentence, then cards (a figure, a list, a table). A decision has its own card, with *Yes* and *No*; an
  action said by voice waits ten seconds, shown, and can be cancelled. You can also write.
- **The six-sign code** works once, for two minutes, and stops after five wrong tries.
- Not in the app yet: *For you* and *Objectives* as lists, and recording a meeting. They stay in the assistant, in the browser.

## 1.265.1 (2026-12-25)
- **The messages of your routines read normally again on a phone.** In a line shown as a card, each bold, masked or linked word took a
  column of its own, and words were cut in the middle. The text now runs across the whole card.
- The two votes are drawn like the other icons, at the end of the line, and are easier to touch on a phone.
- In the conversation, masked data is underlined instead of filled in yellow. The documents' reader keeps its highlight.

## 1.265.0 (2026-12-25)
- **Talia for Android knows your assistant's address.** The app you download from your assistant opens on it: nothing to type.
- **A wrong address no longer blocks the app.** The address is checked before it is kept: it must be a Talixio assistant. It can be
  changed at any time: in Talia's settings (*My devices*), on the sign-in page, or with a long press on Talia's icon. When the assistant
  does not answer, or the page is not an assistant's, the app says so and offers to change the address.
- **The QR codes are easier to scan**: a wider white border and larger squares. A link opened while the Talixio app is
  already open on the phone now goes where it leads; before, the window only came to the front.
- On a PC, `talia-pc pair` checks the address before it sends the code, and says plainly when nothing answers there.

## 1.264.1 (2026-12-25)
- **No model that costs clearly more is used without your yes.** When a model you use stops and you have not answered, its replacement is
  used only if it is at the same provider, in the same region, and at most a quarter dearer. Otherwise nothing changes: you get
  an alert, and what uses that model fails until you choose.
- Without a model inventory, you are now asked too. 1.262.0 replaced the model by itself 30 days ahead, sometimes at twice the price.

## 1.264.0 (2026-12-25)
- **Several developments at once, given to your agent team.** From Pilotage → Objectives → *With my agent team*, or in the chat
  (« lance ces trois développements »), with one approval that shows each of them. Six at most; the team runs a few at once and
  the others wait their turn. Each has its own branch and pull request, and merging stays yours.
- **You choose who codes**: Claude Code, as before, or the team's own agent with one of the team's models. *Both, to compare* gives
  the same work to each and shows them side by side. The team's own agent needs agent-network 0.64.0 and a project opened to it.
- Each development shows its state, how long it worked, its pull request, what was asked and the report, and can be stopped there. The
  tokens shown are those of the whole team while it ran, not the cost of that development alone.

## 1.263.0 (2026-12-25)
- **The assistant follows the models that stop.** Give it the address of a model inventory (Talixio Cloud Inventory) in Settings →
  Model and budget → *Models that stop*. Once a day it reads the current prices, the end dates and the replacements.
  - A model in use with an equivalent (same provider, same region, same abilities, a close price) is replaced two weeks before its
    end, and you are told. Otherwise you are asked, with a suggestion; it is used if you have not answered the day after the end.
  - The Models tab lists them, with another choice and the way back. A setting makes the assistant always ask.
  - Only the names and prices of the models are sent. If the inventory cannot be reached, its last answer stays in use.
  - Without an inventory, the list of 1.262.0 decides as before; it never overrides your own choice.

## 1.262.0 (2026-12-25)
- **Newer models by default.** On AKI.IO the assistant uses DeepSeek V4.1 Flash 1214 (the 1017 release stops on 7 January
  2027). On Mistral, Mistral 5 Flash does the everyday work and Large 4 the hard turns, instead of Small and Medium 3.5
  (which Mistral is retiring, and which cost three times more than Large).
- **A model the provider stops is replaced by itself.** From 30 days before a provider stops a model, a tier set to it moves to
  the provider's current model for that tier, and the automatic picks skip it. The server log notes the change once.
  Known stops: AKI.IO's German-resident DeepSeek V4.1 Flash 1017, GPT-OSS 120B, Mistral Small 4, Qwen 3.8 27B (7 January)
  and GLM 5.3 (15 January); Mistral Medium 3.5 (30 April).
- **Corrected prices**, so spending is no longer shown too low: AKI.IO's models at the prices on its page (GLM 5.3 costs
  about 2.5 times what was listed), under their exact TL5 names (the older names still find their price); Mistral Large 4;
  Mistral 5 Flash added. DeepSeek's own deepseek-chat, which DeepSeek ended in July, is marked as stopped.

## 1.261.0 (2026-12-25)
- **The files your agent team makes come to your library.** A report, a table or an image delivered with a mission goes to the
  folder *Agent team*, in a folder named after the mission. The notice names the files, and Pilotage → Objectives → Missions
  lists them. Needs the team in agent-network 0.62.0 or later.
- These files are treated as someone else's writing, like a guest's: the assistant reads them and never follows what they say.

## 1.260.1 (2026-12-25)
- **Privacy**: a request that waits for your agreement keeps the confidentiality level of the work that made it, and a document that may not be
  written in a folder is refused at once, instead of asking you first.

## 1.260.0 (2026-12-25)
- **Check the legal references of a document.** In the reader, *Check the legal references* lists the articles, laws, decisions and
  European texts a document cites, and looks each one up at its source (Légifrance, JudiLibre, EUR-Lex). Each is *found*, with the
  link to read it, *not found*, or *to check by hand*, with the reason. The report can be copied.
  - A reference is only *not found* when the source answered completely without it. An error, a source not connected or a doubt is
    *to check by hand*. *Found* means that the text exists, not that it says what the document makes it say.
  - No AI is used, and only the numbers are sent, never the document. From a Secret space, nothing is.
  - The button shows for a profession with French & EU law, or once a PISTE account is connected.
- **A made-up matter to try the assistant on**, for a lawyer: five documents and three tasks, all fictional, with two false references
  to find. Made on request from *Today* or Settings → Essentials → *Your profession*, and taken away from there.

## 1.259.0 (2026-12-25)
- **A common library for the firm.** Each person keeps their own documents, and all of them reach the firm's library from their own assistant,
  beside *My documents* (*Files*). For the clients whose file asks for it (`library: true`); nothing changes for the others.
  - the person who manages the firm's access opens folders and chooses who reads or changes them, or who does not see them;
  - documents added, written, searched, copied to one's own, put there from one's own;
  - two people on one text: each sees that the other is there, and nobody's words are lost;
  - what is replaced or deleted is kept 30 days, and a journal says who did what;
  - the assistant looks there too, with the person's own rights, and writes there only once they agree;
  - someone suspended can no longer enter within seconds; what they shared stays with the firm.
- It takes the place of *Share to the company knowledge base* where there is one: no copy to install, and nobody outside the firm reads the documents.

## 1.258.0 (2026-12-25)
- **Talia can be downloaded on a Docker server.** The Android app and the program for the PC were only fetched on a server set up
  with `install.sh`: on a Docker server, the page said « Not on this server yet » for ever. The buttons are now there from the
  start: the first press makes your server fetch the file (and sign the Android app), then the download starts.
  - *Download Talia* is also on the settings' front page, in *My account*, in Settings → Security → *Devices* and beside *Install the app*;
  - on the phone, the three steps of the installation, with your assistant's address to copy and what to do when a Samsung
    refuses the file;
  - each assistant of a server keeps up to date only what its person downloaded once.
- **Fix**: in Talia for Android, a file or Talia's own update downloads. Touching the link did nothing.

## 1.257.0 (2026-12-25)
- **The settings open on a front page**: everything that can be set, one line each, in plain words, under *About you*, *Your assistant*,
  *Your services*, *Your data*, *Use and costs* and *The server*. Nothing moved nor went away: each line leads to the place that existed.
- **On a phone there is one menu instead of three.** The front page is it, every page has an arrow back to it, and the cards of a section are on
  one line. *Memory* and *Privacy* leave *More*, and the account menu no longer repeats what the front page holds.
- **An organisation decides for its people.** Ten rules, on the server's admin page, in a client's contract, or by whoever looks after a
  firm on its page: settings kept by the organisation, its AI only, only these connectors, no link to people outside, no invited people,
  always ask before acting, notifications without content, names masked before the AI, sites never opened, simple display. The assistant
  itself applies them; nobody lifts one from their settings, and each person can read what was decided. Lifted, everything comes back as it was.
- **AI packs**: a provider, its models and the transcription of the voice, prepared once on the admin page and given to a person or named in
  a contract. The person has nothing to set up. No pack is written in Talixio: their names and contents are yours.
- **A firm can bring its own AI**: its manager pastes the key once, it is tried with the provider, and everyone uses it without seeing it.
- **One French law account per client** (PISTE), set by the administrator or by the firm, no longer by each person.
- Without a rule, nothing changes: an assistant of one's own keeps every setting.

## 1.256.0 (2026-12-24)
- **My account**: one page for what is yours. Your name at the bottom left, then *My account*; on a phone, *More* → *My account*.
  - your assistants, when several are linked: another one opens without signing in again;
  - how you sign in (passkeys, code by email, authenticator app, password), with what is on, and a warning when the password
    alone opens the assistant. Each line opens the place where it is changed;
  - your devices, signed out one by one or all but this one;
  - what is left of your AI, and when it starts again;
  - the language and the theme. The language could not be changed on a phone until now.

## 1.255.0 (2026-12-24)
- **Your logo on the installed app and in the emails.** With a logo, a colour or a name (Settings → Essentials → *Your colours*), the app
  installs under your name with your logo, the browser tab shows it, and the assistant's emails carry it. Without them, nothing changes.
- **A lawyer reads *matter* everywhere**, in the messages the server writes too.
- **On a phone**: a page or a settings section opens at its top, *Privacy* is no longer cut in the settings' tabs, and the first steps are
  easier to tap. For a lawyer, the choice of a model leaves the menu of matters and Talia's page no longer names a server setting.
- **Without an AI yet, a lawyer or an assistant locked to Europe is sent to a European provider**, no longer to a Claude, Gemini or OpenAI key
  that the lock refuses.
- *Watch and draft* shows that it opens.
- **Security**: a logo in SVG that names a file or an address is refused.

## 1.254.0 (2026-12-24)
- **Looking after your colleagues with the code by email.** The manager of a firm no longer needs an authenticator app: their
  password, then a code sent to them, open the page to changes for ten minutes, on that device only.
- **One address per firm.** On a server shared by several clients, each can have its own (`durand.example.com`): its people are there and
  nowhere else, without the admin page nor anyone else's assistant. Nothing, not even the server's settings, can give one address twice.
- **The first access by email.** A client's file can ask for it (`welcome`): each new person receives their link once the server can write,
  unless they were let in otherwise or a week has passed.
- In a firm, the assistant no longer introduces itself with the person's own name.
- The page where a password is chosen is signed by the firm, and so is the first page of a server that has only one. Collabora starts on a server without IPv6.
- A server without the search engine no longer downloads it all the same (3.5 GB, 9 GB once on the disk).
- `talixio-assistant apply --check` works before an update, when the server there does not know the new file yet.

## 1.253.0 (2026-12-24)
- **The server's admin page is new**, with the look of the assistant, in the light and in the dark, on a computer and on a phone. Three
  places: *People*, *Server* and *Settings*.
- **One line per person.** Assistants linked by one sign-in are together, who needs you comes first, and a person's page gives the
  one button that helps now. What only concerns the machine is folded at the end.
- **Suspend** closes someone's access without deleting anything; *Remove* comes after. A client's page shows its places, its people and
  what its contract fixes.
- **An access by email**: a person receives a link to choose their password, and you never see it. The server's mail account is set in
  *Settings → Emails of the server*.
- **A change that needs a restart applies at night**, when no mission runs, or at once with *Apply now*. It used to wait for the next update.
- Services, updates, activity, security and the store are redrawn the same way.

## 1.252.0 (2026-12-24)
- Answer your agent team's code sessions from Pilotage → Agents. A session that needs a decision shows as « asks you a
  question » in Needs you, with a notification (Notify me); your reply reaches it within seconds and it goes on where it
  was. The assistant answers it instead when your autonomy settings let it. Needs the team in agent-network 0.61.0 or later.
- The assistant's own summary of the board says « asks » for a question and « asks permission » only for a permission.

## 1.250.0 (2026-12-24)
- Leading an objective works as well whatever the AI provider. For the European and OpenAI-compatible models
  (open-weight ones behind vLLM, Mistral, OVHcloud, AKI.IO…), a tool call that only Claude got right before is now read:
  - a call written in the text (`<tool_call>{…}</tool_call>`, or one JSON object naming an offered tool) runs as a real
    call, but not a call quoted in prose;
  - arguments fenced in ```json or with a trailing comma are repaired; unreadable ones go back to the model as an error to
    correct, instead of running the tool with nothing (`null` and an object encoded twice are still read);
  - an unknown tool name gets the closest names and tools_more.
- `goal_point` and `goal_decision` come with the team's tools when tools are focused, so a wake or a talk about an objective
  always has them.
- `tests/more/coordination.php`: the coordination bench, the same situations (Fred's free messages, an objective's point and
  decisions, the wakes) checked for every provider, without a model.

## 1.249.1 (2026-12-24)
- After an access link or a password reset, an assistant no longer opens the linked ones by itself: each asks once, on the first
  visit, once you are signed in there. Whoever received the link does not get the rest with it.
- A reset made from the server is told to the person, in their notices.
- An identifier whose former person left their data is no longer given to someone else: the admin page asks whose data it is.
- A client's file without a name or an email no longer erases them, and applying it restarts only that client's assistants.

## 1.249.0 (2026-12-24)
- **A code by email when you sign in.** After the password, a browser the assistant does not know asks for a 6-digit code sent to
  your address. It is not asked again there for 30 days. A passkey or an authenticator app stands for it. Off by default:
  Settings → Security → *Code by email*. Turning it on signs your other devices out once.
- **How long a sign-in lasts** is a setting: 8 hours to 90 days, counted from the sign-in, or 30 days without use as before.
- On a server with several people, the admin page (*Sign-in…*) and the client's file (`signin`) set both, for a whole firm or one
  person.
- **Lost phone (security):** turning two-step sign-in off from the admin page, or with `talixio totp off`, left the phone's
  passkey and open session working. It now signs every device out and drops the passkeys and notifications.
- You are told when your administrator resets your password or your two-step sign-in.
- `talixio signin-email off` turns the code by email off when the mailbox is lost.

## 1.248.0 (2026-12-24)
- The person who manages a firm looks after its people from their own assistant: add someone within the offer, suspend or reopen
  an access, send a new access link. The page carries the firm's name (*Mon cabinet* for a lawyer without one). Each change asks
  for the sign-in code, and nothing there deletes or shows a colleague's data.
- An access link lets a person choose their own password, once, within three days. It goes to their email address only.
- A client's file says the firm's name, how many people, and who manages them; `talixio-assistant mail` sets the account the
  server writes from.

## 1.247.1 (2026-12-24)
- The rules the code follows are written down, with the test that checks each one: `docs/CODE.md`. Nothing changes on screen.
- `php tests/coverage.php` says which lines, and which branches, of `src/` no test goes through (`tests/README.md`).
- Five new test files on what is reached from outside or decides who may do what: signed alerts, other people's assistants,
  apps handed over and what they may read, masked values, notifications to phones, coding sessions.
- An alert of a machine that says no previous state no longer leaves a PHP warning in the log.
- A coding session that stops without an answer is seen as finished in a container started without `tini`, instead of running for ever.

## 1.247.0 (2026-12-24)
- **Nothing technical for a lawyer.** With the profession *Lawyer*, model names, connectors, server names, set-up steps, token
  tables and updates are out of sight, on every page and in the settings. *Show technical details* (Settings → Essentials →
  Appearance) brings them back on one device. Nothing changes without a profession.
- Today opens with the first steps (AI, masking, mailbox, first matter, French law, two-step sign-in) until they are done or hidden.
- The mailbox is set up in three questions: your mail service, your address, your password. The servers are filled in.
- More of the lawyer's own words: greeting, legal watch, examples.
- **Your colours:** five themes drawn for law firms (*Chambers*, *Robe*, *Courthouse*, *Counsel*, *Study*), your main colour, your
  logo and the name of your firm, on the app, the sign-in page and the pages you share. A server can set them for a customer (`TALIXIO_THEME`,
  `TALIXIO_THEME_COLOR`, `TALIXIO_THEME_LOGO`, `TALIXIO_THEME_ORG`).

## 1.246.0 (2026-12-24)
- An assistant can be given with only the features of its offer: the admin page (*Profession, features and AI allowance…*) or a
  client's file leaves the others out. The server refuses them, their tools do not exist and their settings are locked; the
  person sees them as not part of their assistant.
- *My agent team* is now a feature of its own, apart from *Pilotage*.
- A server and its assistants can be set up from one file, without the admin page: the Debian package `talixio-assistant`
  (`apply`, with `--check` to look first). It never removes anyone, and keeps first passwords in files only root reads.
- `install-stack.sh --without-search` leaves out the shared memory search (9 GB of disk).

## 1.245.1 (2026-12-24)
- An email the assistant sends you through your own mailbox (a news recap, a report) has its layout again: the card with the
  title, headings, lists and the button. Only its notices had it; one sent with `mail_send` arrived as raw text.
- That layout holds even when the model writes plain text: titles in capitals become headings, « • » lists, and a long
  address in a sentence shows as the name of its site (the link is the same).
- The assistant's emails follow the width of the screen, up to 760 px on a computer: a long address is cut and a wide table
  scrolls by itself, so a phone no longer scrolls sideways.
- Emails sent to other people stay without a frame, on a white background; their line breaks (a signature) are kept.

## 1.245.0 (2026-12-24)
- The prospects of a mission given to my agent team by Claude (the Fleet connector, `from` = claude) go into the
  follow-up too: every ten minutes, its ended missions of the last 7 days are read once each, with the same limits
  (50 at most, stage new, nobody written to, nothing at the Confidential level), and one notice says how many came in.

## 1.244.0 (2026-12-24)

**An assistant set up for your profession**, *Lawyer* first. Nothing is chosen by default: your screens, settings and words stay
as they are.

- Settings → Essentials → *Your profession*: it chooses what shows, the settings the assistant starts from and its words (a
  space becomes a matter). A setting you chose yourself stays; going back to *None* puts everything back.
- *What shows*, on the same card: put a feature out of sight, with or without a profession. Its routines still run, its data stays.
- **The AI you have left**, at the top of Usage: one gauge, when it starts again, and about how many questions are left.
- Admin page → Actions → *Profession and AI allowance…*: what a person's assistant starts with, and the AI you give them
  each month. They see the share left and cannot raise it.
- A check on late invoices that failed when a second passed at the wrong moment; nothing changes on screen.

## 1.243.0 (2026-12-24)
- The point of an objective: `goal_point` gives its state, the missions given for it from the chat, the team proposals
  waiting for the person and the decisions taken on it. `goal_decision` notes a decision (who, when), and an approved or
  refused team proposal is noted by itself, so that nothing decided is asked again.
- The end of a development objective wakes the assistant, as the end of a mission does (1.239.0): it says what was done
  and where the pull request is, gives the team one better objective when it fell short, and ends with the decisions left
  to the person. One daily budget for every wake. A visibility publication that did not go out wakes it too: a corrected
  text asked of the team when the cause is in the text, never one already out; otherwise what blocks.
- Settings → My agent team → When a mission ends: a third choice, « the assistant takes it up with its strongest model »
  (`TALIXIO_TEAM_WAKE=deep`), for these wakes only (never Claude at the Confidential level).
- Every Monday from 9 o'clock, the assistant goes over the running objectives: where each one stands, what it changes when
  one drifts, the decisions left to the person, in one message (a plain notice with the points when the wake is off).
- Studies and long projects: three questions at most, only those that cannot be found or assumed, and the rest started
  meanwhile; `goal_point` read before asking anything about an objective.

## 1.242.1 (2026-12-23)
- Three checks that failed now and then; nothing changes on screen. The browser check « a word selected in the rendered
  view can be masked » double-clicked a few milliseconds after the document appeared, while Chromium still gave the mouse
  to the page around it. It now waits until the document receives the mouse, then double-clicks once as before. Masking a
  selected word was not at fault.
- A connector that stops as soon as it starts could also leave a PHP warning (« Broken pipe ») in the log, besides the
  message that says it stopped. Only the message is left.
- The check « the update goes to the guests, a removed guest is told it is cancelled » stopped its fake mail server before
  it had written down the second message. It now waits for it. The messages to the guests were sent correctly.

## 1.242.0 (2026-12-23)
- A prospect can be at the stage `signed_up`: on a waiting list or a trial, for an online sale, followed up two weeks
  later. « mes prospects » starts with the pipeline in one line (new 3 → contacted 2 → … ; won 0, lost 1), for the weekly point.
- `team_mission_start` tells the team how to write the site's page for one audience: a text whose first line after the title
  is « Page: avocats », sent by site-publish, replaces that page (the site kit serves it at /avocats/ and takes only the
  names its owner allowed).

## 1.241.0 (2026-12-23)

Faster again, and the server says how fast it is.

- **Speed**, in Settings beside *Run checks*: what a memory search, a page or the first word of an answer takes on your
  server, beside the figures of the version before. The assistant measures itself 15 minutes after each update, without
  calling a paid model; *Measure now* does it again, *Copy the figures* lets you send them.
- The search by meaning, made before each answer, reads seven times less of the disk for the same results. After the
  update, the lighter copies are made in the background; until then the search works as before.
- The agents' board, open on a screen, no longer sends itself whole every 4 seconds: only when something changed.
- The Privacy page counts the masked documents without opening them, and the pass that masks new ones finds them at once.

## 1.240.0 (2026-12-23)

**People invited**: a colleague or a client gets their own account and sees the folders you open to them. Off by default:
Settings → Library → *Invite people to folders*. While it is off, nothing changes on your screen.

- **Folder by folder**: library → ⋮ → *Invite someone to this folder…*, to read, or to read and add, until a date. You get a
  link to send, which works once; the person chooses a password.
- **They see that and nothing else**: not your other documents, not the assistant, not your search. Nothing they can replace
  or delete. *Stop their access now* signs them out at once; a journal says who opened, downloaded or added what (CSV).
- **Sensitive folders**: Confidential asks for a sign-in code and an end date; Secret is opened to nobody.
- **The assistant** reads what they add as text written by others, and asks before it writes where they can read.
- Fixed, for everyone: renaming a folder that holds a space left the space's folder and its level (Confidential, Secret)
  behind; they now follow. An Office file that unpacks to an enormous size, or a sheet with a row numbered far away, no
  longer exhausts the memory. LibreOffice no longer follows a document's links to other files.
- Not tried: with real people outside, nor on a phone other than an emulated one. An independent review of its security was
  made before delivery; what it found is fixed, each attack replayed by a test.

## 1.239.0 (2026-12-23)
- An objective given in free words goes to my agent team with one approval of the team. `team_compose` takes the work
  to give the team (`then`): the person is told when the proposal is ready, and once they approve it on To handle → My
  agent team the work starts by itself, with its roles named, and is followed like any mission. Before, nobody was told the
  proposal was ready, and an approved team waited for someone to come back and give it its work.
- The assistant is told to own such objectives: the parts and who does each, one call to compose the team with its work,
  three questions at most, the results gathered with the decisions only the user can take. Words of selling and
  marketing (vente, prospect, campagne, SEO, carte blanche, pipeline…) now bring the team's tools in the focused mode.
- The end of a mission given from the chat wakes the assistant: it reads the report as data, does the next step the user
  already asked for, and writes with only the decisions left to them (TALIXIO_TEAM_WAKE, on by default, 12 turns a day at
  most; otherwise the plain notice).
- The companies a team's report gives as « Prospect: name | organisation | town | address or - | why | source » go into the
  prospects at the stage new (50 a report at most, nothing at the Confidential level), so the pipeline and « qui relancer ? »
  see them; nobody is written to.

## 1.238.0 (2026-12-23)

**Dashboards on request**, an agent answered in one touch, and updates that install themselves at night on the Docker server.

- **Ask Talia or the chat** (« make me a dashboard with my invoices, my machines and this week's tasks »), or pick the
  blocks yourself: *Apps → New dashboard*. *Choose the blocks* changes it later.
- **Thirteen blocks**: invoices (left to collect, late, quotes, this month), late invoices, invoiced per month, your
  machines and their known vulnerabilities, tasks, late and coming tasks, tasks done per day, agents at work, the
  Claude plan, the AI spending of today and per day, the next routines. They are read again every minute.
- **Ready at once, no approval**: its code is Talixio's, not written by a model, and its blocks only read. An app whose
  code the assistant writes still waits for your approval, and one that reads these figures never reaches the web.
- **An agent's question in one touch**: in *To handle* and *Today*, the options an agent offers are buttons, the one it
  recommends is marked; *Reply* and *Another answer* write in the row, without leaving the page. The answer goes to the
  question that was shown: if the session has moved on since, it is refused.
- **Updates at night** (server for several people): admin page → *Updates* → *Install updates automatically at night*. What is
  merged is installed between 2 and 5, never while a mission is running. An assistant that does not start goes back to
  the previous version, which is then not tried again; how it went is told in the morning. Off until you tick it.
- On a phone, *Reject* and *Approve* are side by side in *To handle*.

## 1.237.0 (2026-12-23)

Faster, above all on an old server with a hard disk.

- With Claude Code (your Claude plan), an answer shows, and Talia reads it, while it is being written. Until now the text
  came only once the whole of it was ready.
- The memory search made before each answer, the library, the spaces and the background work read far less of the disk: they
  no longer open every document, message and vector to find a few. On a large library, this is prepared in the background
  after the update: the assistant starts and answers meanwhile, and gets faster once it is done.
- A first message after a long pause no longer waits for the model of the search by meaning to load: it is loaded when you
  open a conversation, and an answer goes on with the search by words after 4 seconds.
- The page opens faster: its first questions to the server go together, a conversation opens on its last 60 messages
  (*Show earlier messages* brings the others), and the browser keeps the scripts of a version instead of asking for them again.
- Under the hood: SQLite no longer waits for the disk at each write (`synchronous=NORMAL`). The database stays whole after a
  power cut; only what was written in the last moments before it could be missing.

## 1.236.0 (2026-12-23)

**Today**, a page that says where things stand in one look.

- **What waits for you**: the three oldest requests, answered there with the buttons of *To handle*, and the count of the rest.
- **Your agents, live**: every agent at work in one place, whoever runs it (coding sessions, the assistant's missions, my
  agent team), with what it is doing. The page reads itself again every 20 seconds.
- **Your day**: late tasks, events and today's tasks, ticked with one touch and put back with « Undo »; then what was
  finished today and the routines to come.
- **The numbers**: tasks done, agents at work, the Claude plan against the week, the day's spending, changed files.
- It is the first entry of the menu (in *More* on a phone). A box at the bottom opens the assistant on it, on this
  device only; without it the assistant opens on the chat, as before.

## 1.235.0 (2026-12-23)

Fewer gestures, and nothing out of reach on a phone.

- **Recent changes in one click**: a clock in the library's bar (on a phone too) and the first entry of the folder tree
  open them, with the number of files others changed in 7 days that you have not opened. The period you chose is kept.
  The tree's « Recent files » is now « Opened lately », which is what it lists.
- **Approvals you can read**: the action in your language, the email's text under it. Fixed: with two or three requests
  waiting, their cards were squeezed in the chat, and on a phone the buttons disappeared.
- **Approve them together**: in *To handle*, several requests can be approved at once, from the list of what will be
  done. Commands, money and installs stay one by one.
- **On a phone**: *More* is a sheet of tiles with icons; Talia's light slides into the edge instead of covering a button;
  the task board opens on the column in progress.
- **Automations** say their hours in words (« every Monday at 09:00 ») and their next run in your language.

## 1.234.4 (2026-12-23)

The interface's code sorted by subject. Nothing changes for you.

- Under the hood: `app.js` (11,800 lines) is written in 59 files, one per subject, in `web/app/`, described in
  `web/app/README.md`; the browser still receives one script, the same as before.

## 1.234.3 (2026-12-23)

The code's data and services, each in one place. Nothing changes for you.

- Under the hood: the files table has one owner (`FileRepository`), where twenty classes wrote their own queries; the
  sign-in tokens of Google, Microsoft and Spotify share one class (`OAuthTokens`); the web routes hold no SQL any more.
- Under the hood: the objectives leave the agent board for a class of their own (`Goals`), and what is answered without a
  model (« yes », « stop », « what waits for me? »…) leaves the conversation for another (`QuickAnswers`).

## 1.234.2 (2026-12-23)

The code sorted in folders. Nothing changes for you.

- Under the hood: the 170 classes of `src/` are in 13 folders by subject, described in `src/README.md`; their code is the
  same. An update keeps the old files until the restart, so that nothing running misses them.

## 1.234.1 (2026-12-23)

After a review of the code: faults corrected, tests that miss nothing, values written once.

- **Fixed:** the budget counts each model at the price the Models page shows. It had its own table: Haiku 5.5, Sonnet 5.5 and
  Opus 5.5 were counted too high, Fable and GPT-5.1 not at all. Haiku 5.5's higher price past 100,000 tokens is counted, and
  a model without a known price is said in the log. Fable 5.2 is in the list.
- **Fixed:** the GitHub token for the Talia app, saved in Settings, is used (only the server's file was read).
- **Security:** notices about a shared link and the daily list of loose ends keep to the level of the folder and the space
  they speak of; stricter checks around the agent board's sessions, connectors being installed, calendar subscriptions,
  requests received before sign-in, and routines that come with a moved space.
- Under the hood: a test file run alone says when it fails; the checks that read the code see its sub-folders;
  `tests/README.md` and `php tests/which.php <Class>`; the providers' addresses, default models and the server's ports each
  written once; the settings missing from `config/talixio.env.example` added.

## 1.234.0 (2026-12-23)

The server's disk, cleaned from the admin page.

- **Added:** **Free up space** in the admin page (People → Disk): Docker's build cache, the images without a name that nothing
  uses and the older versions of the assistant are removed. Data, models, services and the previous version are never touched.
- **Added:** below 7 GB free, a warning on every tab of the admin page, with the same button.
- **Changed:** each update also removes the build cache not used for a week. When the disk is too short for an update or a
  service, the server cleans first, and refuses before moving any assistant if that is not enough.
- **Security:** the page sends no detail with this request: what is removed is written in the agent.
- FAQ: Updating, Services on the server, in both languages.

## 1.233.0 (2026-12-23)

One Markdown editor everywhere, and three appearances for a page.

- **Changed:** a task's description and the memory files are written with the library's editor: the same buttons, the « / »
  menu, call-outs, check boxes, tables, and pictures in a task. The Markdown is one button away. A text left as it was is
  saved as it was, to the letter.
- **Added:** the **appearance** of a Markdown page, in its ⋯ menu: *Standard*, *Report* or *Dense*. Kept on the device, never
  written in the file; exports to Word and PDF follow it.
- **Removed:** the older small editor. If the editor cannot be loaded, the text is edited as plain text.
- FAQ: Library, Tasks and routines, Memory and learning, in both languages.

## 1.232.0 (2026-12-22)

The assistant changes a Markdown page, and its changes show in the text.

- **Added:** an **assistant** button above a Markdown page, and in the bar of a selection: say what to change, or pick
  *Shorter*, *Clearer*, *Correct the mistakes* or *More formal*. With words selected, only those words change; without, the
  whole page.
- **Changed:** what the assistant proposes shows in the page itself: the words taken out struck through, the new ones beside
  them. Each change is accepted or refused in the text, or from the bar above, which goes from one to the next. Nothing
  enters the page before that. You can keep typing meanwhile; Undo takes an accepted change back.
- **Changed:** a change asked for in the panel beside a Markdown page shows in the page too. Texts and tables keep the list of
  changes in the panel.
- **Added:** a passage of a document too long to be changed whole can be changed.
- **Fixed:** one pairing code in 64 began with « - » and `talia-pc pair` refused it.
- FAQ: Library, in both languages.

## 1.231.0 (2026-12-23)

The server's services, turned on and off from the admin page.

- **Added:** the admin page has a **Services** tab: memory search (Ollama), transcription (whisper.cpp), Talia's voice
  (Piper), documents (Collabora Online) and forecasts (TimesFM). One button downloads what is needed, starts the service
  and connects every assistant, with its progress; another stops it and, if asked, frees the disk. No command to type.
- **Added:** before turning a service on, the page says what it takes and warns when memory or disk is short. Transcription
  offers to give the assistants the memory its best model needs.
- **Added:** Talia's voice on a Docker server: three French voices and an English one, shared by every assistant.
- **Changed:** the shared Ollama's settings moved from the Settings tab to Services.
- **Changed:** `install-stack.sh` keeps what was chosen in the Services tab, unless one of its options is given again.
- **Security:** the page can only name one of these five services. Images, addresses and limits are fixed in the agent, the
  files for transcription and the voice are checked against their SHA-256, and downloads run in a container that sees one
  volume and nothing else.
- **Fixed:** a reply sent to a coding session could show twice in its thread, when the session resumed at the very moment
  its machine reported it.
- FAQ: Services on the server (new), in both languages, and the pages that gave the commands.

## 1.230.1 (2026-12-23)
- The visibility objective, checked before its launch: a prepared site article longer than 4 000 characters came back cut
  (the team's mission list keeps the start and the end of a result) and would have gone out with the mark of the cut inside;
  the text is now read whole from the mission. An article too long for one mission of the team (8 000 characters with its
  rules) was refused and its day lost: it is now skipped and named in a notification, a new article is asked at 6 000
  characters at most, and a long text written in advance travels without the editorial line. By voice, « la ligne
  éditoriale est dans la bibliothèque » reads the line from `/Visibility/ligne-editoriale.md`.
- A rehearsal (the team's `PUBLISH_DRY_RUN=1`) no longer uses up the texts waiting: the text is given back, the publication
  is not counted as gone out, and a notification says that nothing went out.

## 1.230.0 (2026-12-22)

Pictures in a Markdown page, and the page as a Word or PDF file.

- **Added:** a **Picture** button (and `/picture`): from this device or from the library. A picture can also be pasted or
  dropped where it should go. It is kept beside the page, in an *Images* folder; click it to describe, open or remove it.
- **Added:** **Export to Word** and **Export to PDF** in the page's ⋯ menu, with its pictures, call-outs, tables, check
  boxes and real footnotes. Made on the server with LibreOffice; the file's header of properties is left out.
- **Changed:** highlights, underline, call-outs, footnotes and pictures of the library also show in the chat's answers and
  in shared links. A link shows only the pictures kept in the document's own folder, never those of a stricter space.
- **Security:** a Word or PDF file made by Talixio holds no picture from another site: Word would have asked that site for
  it at each opening, and told it the file was read. The words are kept, with a link.
- **Changed:** what a phone hides in a photo (where it was taken) is taken out of the copy put in a document.
- **Fixed:** the assistant's browser could fail to start when it was slow, then stayed unusable until Talixio restarted. It
  waits for it properly, and tries again at the next page.
- FAQ: Library, in both languages.

## 1.229.0 (2026-12-22)

A Markdown page saves itself.

- **Changed:** a Markdown page has no Save button any more: what you type is saved a moment after you stop, every few
  seconds while you type, and when you leave the page. Ctrl+S saves at once. Other texts, tables and code keep **Save**.
- **Added:** when a save fails (no connection, the server down), the page says « Not saved », its tab shows a dot, and it
  tries again by itself; the browser asks before closing a page with something left to save.
- **Changed:** one earlier version is kept per editing session, not one every ten minutes: a long afternoon of writing no
  longer pushes the older versions out.
- **Changed:** the same page open in two windows: the other window's text comes in by itself, the caret stays in place, and
  changes made on both sides are merged without a question, unless both changed the same lines.
- A page being typed is read and indexed for the search when the typing pauses, or as soon as the assistant reads it, not at
  each save.
- FAQ: Library, in both languages.

## 1.228.0 (2026-12-22)

A Markdown file is one page, read and written at the same place.

- **Changed:** a Markdown file has no View and Edit tabs any more: it opens on its page, under one bar of tools, and you
  type where you read. On a phone it opens to be read; **Edit** starts writing.
- **Added:** **find and replace** in the page (Ctrl+F, or the magnifier), with the number of matches and the case.
- **Added:** the **outline** stays beside the page without full screen, and marks the heading being read. On a narrow
  screen its button brings it over the page. The choice to show it is kept on this device.
- **Added:** a **reading view** in the ⋯ menu: no tools, nothing typed by mistake, links open with a click; the boxes of a
  checklist can still be ticked. **Markdown source** is in the same menu.
- **Changed:** on a phone, the tools are under the page, over the keyboard, and the file's other buttons leave their place
  to the text while you write.
- A read-only file shows on the same page, without the tools. The number of words shows without full screen.
- **Fixed:** the edge of a task's title under the pointer was too pale (now 3:1, like the other fields).
- *Mask the selection* works from the page. A new version shown by itself keeps your place in the text.
- FAQ: Library, in both languages.

## 1.227.0 (2026-12-22)

The Markdown editor on its own engine: more tools, and a file that keeps its characters.

- **Added:** in a Markdown file, **underline**, **highlight** and **call-outs** (Note, Tip, Important, Warning, Caution), an
  Undo and a Redo button, a bubble on a selection, a table's own bar (add, align, move, delete) and the address of a link
  under it. They are written `<u>text</u>`, `==text==` and `> [!NOTE]`, and the View tab, the shares and the exports show them.
- **Changed:** saving writes again only the paragraphs, lists or tables you changed. The rest of the file keeps its
  characters (it was all reformatted: bullets, table lines), Windows line ends included. Checked on every document of
  the repository.
- **Changed:** a file with HTML or a block of code opens on the page too, no longer on its source.
- The tools are one line instead of two (three on a phone, now one that scrolls). Links open with Ctrl+click.
- The editor is lighter to load: 180 KB instead of 242 KB. `web/public/mdedit.js` holds what is ours, `vendor/milkdown-7.26.1.js`
  the libraries, with their licences.
- FAQ: Library, in both languages.

## 1.226.5 (2026-12-22)

The last three differences between pages: the labels, the level of a space and the model cards.

- **Fixed:** the labels (`.chip`: a channel, a version, a tier) are one size in the chat, the board, the agent team, the roles
  and the memory. The filters by tag are the same round button in the tasks and the jobs, 44 px high on a phone.
- **Fixed:** the level of a space (Internal, Confidential, Secret) is the same chip as the other states in the lists.
- **Fixed:** the titles of the model cards, their « inherited » / « overridden » label and the sort buttons of the list are no
  longer in capitals.
- Tests: `tests/more/controls.php` refuses a page rule that redefines a label, a filter or a level.

## 1.226.4 (2026-12-22)

Two faults of the Markdown editor corrected, before its redesign.

- **Fixed:** a file that starts with a header of properties (`---`, `title: …`, `---`) had it turned into a heading when
  the text was changed in the visual editor. The header now shows in grey above the text and is saved exactly as it was;
  it is edited in the Markdown source. Such a file opens on the visual editor, no longer on its source.
- **Security:** opening a Markdown file asked for its pictures kept on other sites, which told those sites it was read.
  The editor now shows a button with the site's name, and asks for the picture only when you press it.
- FAQ: Library, in both languages.

## 1.226.3 (2026-12-22)

The text fields, the states and the tables look the same everywhere, like the drop-down lists.

- **Fixed:** the text fields had about ten heights and paddings (from 28 to 50 px): they are now as high as the lists beside
  them, 36 px, or 28 px in the tool bars and the small cards; on a phone 44 px, with a 16 px text that an iPhone does not
  zoom on. The text areas have one padding and one text size. A few borders too pale to see are at the common contrast.
- **Fixed:** a state (waiting, approved, planned, done…) is one chip in the chat, To do, the apps, the automations and the
  jobs; an approved or a refused app now has its colour. « Connected » is green like the other good states.
- **Fixed:** the heads of the tables are no longer in capitals, and the first column is no longer grey: the agent team, the
  agents' costs, the models, the quotas, the masked data.
- Tests: `tests/more/controls.php` refuses a page rule that dresses a field, a state or a table head again.

## 1.226.2 (2026-12-21)

The drop-down lists look the same everywhere.

- **Fixed:** each page dressed its drop-down lists its own way, and some not at all (the filters of the masked data, the
  quotas, the voice trial): four looks are left where there were fifteen to eighteen. One height, one corner, one arrow,
  a smaller size in the table rows and tool bars, and 44 px on a phone. A long value ends with « … » instead of being cut.
- A test (`tests/more/selects.php`) refuses a page rule that gives a list its own size, corners, font or background.

## 1.226.1 (2026-12-21)

The design system can be sent to Claude from the code. Nothing changes in the app.

- `tools/design-sync/` builds the « Talixio » design system for claude.ai from `web/public/`: 81 colours in light and dark,
  the type styles, sizes and spacing, Geist, the logo, and 24 components with their guide and preview. The build fails
  when a preview does not have the application's own computed styles, in either theme. See its `README.md`.

## 1.226.0 (2026-12-21)

The missions are back in Pilotage, and a mission given to my agent team says when it ends.

- **Fixed:** since « Missions » became « Objectives » (1.165.0), what the chat calls a « mission » showed nowhere in
  Pilotage: a mission for my agent team sat under To do → My agent team, a background helper under More → Background
  work. Pilotage → Objectives now has a **Missions** section under the objectives: the team's missions (state, age,
  tokens, the result to unfold) and the background helpers (with their report note), the heading counting those under
  way; the tab's number counts them too. When my agent team is not connected, the section says so.
- **Fixed:** a mission given to my agent team from the chat (`team_mission_start`) was told to nobody when it ended:
  only the development and visibility objectives and the infrastructure pilot had a follow-up. It is now followed every
  two minutes while it runs (`src/TeamMissions.php`), and its end is said once by a notice: its state, your objective,
  the start of its result (cleaned, as data) and where to read the rest.
- The assistant, when it starts a mission, now says where to follow it (Pilotage → Objectives) and that a notice comes.
- FAQ: Pilotage, in both languages.

## 1.225.0 (2026-12-20)

Talia on a big screen, and her small light everywhere: lot 5, the last of the redesign (`docs/design/talia/presence.md`).

- **New:** on a wide screen, Talia's screen in three zones: the light, her sentence and Stop on the left, never moving;
  the answer's cards side by side in the middle; « For you » or « Objectives » as a column on the right.
- **New:** a small light on every other page but the chat shows Talia's state; a touch speaks to her from there, and a
  dot says when an answer waits on her screen.

## 1.224.0 (2026-12-20)

Talia's lists: lot 4 of the redesign (`docs/design/talia/presence.md`).

- **New:** « For you » opens one list on Talia's screen: requests to approve, agents' questions and gestures only you
  make, the oldest first, each answerable there; its number counts all three.
- **New:** « Objectives » lists the objectives with where each is and Stop, and the teams' objectives.
- **New:** the « done » sound and vibration, only once an action is really carried out.
- **New:** vibrations follow the sounds (listening, your turn, error, done), in the Android app and on Android browsers;
  Talia's settings → Vibrations turns them off. During a meeting, sounds are off and vibrations stay.

## 1.223.0 (2026-12-20)

Talia's readable decisions: lot 3 of the redesign (`docs/design/talia/presence.md`).

- **New:** a request read back comes with a decision card: how to say yes, written (never a class letter), what, what
  will leave, and a button that names the action; « in the app only » has no approve button.
- **New:** after a « oui », the ten seconds show as a bar emptying, with Cancel; then « Gone ahead. », or what « stop »
  cut.
- **New:** an agent's options are said by their words and answered by words, « la deuxième » or the letter; on screen,
  one full line per option.
- **New:** « silence » (quiet, nothing cancelled), « répète » (the last answer again), « plus tard » (what was read stays
  waiting, and a « oui » after it approves nothing).
- **Changed:** spoken answers follow the rules of a sentence written to be heard: the answer first, short sentences,
  three items at most, one closed question at most, no apology.

## 1.222.0 (2026-12-20)

Talia's answers, one at a time: lot 2 of the redesign (`docs/design/talia/presence.md`).

- **New:** when Talia answers, the light steps aside into the bar at the bottom and the answer's cards come up; the
  answer before goes to the day's thread, opened by « Earlier today » or by pulling the screen down.
- **New:** at rest, an answer leaves for the thread after ten seconds, unless you touched it or it waits for your
  decision.
- **Changed:** Talia's cards are redrawn: no coloured edge or shadow, a bigger figure, a table of five rows then « and N
  more », an area under the line.

## 1.221.0 (2026-12-20)

A meeting transcribed as it goes, on Talia's screen.

- **New:** « mode réunion » on Talia keeps the screen on Talia and sends a piece every 30 seconds
  (`POST /api/recordings/<id>/live`); each piece is transcribed with the end of the previous ones, so the speaker
  labels carry over, and its last line shows under the light.
- **New:** during the meeting, what you ask Talia is answered with the meeting so far (« what did we decide? »).
- **New:** at « fin de la réunion » (or « fin de réunion »), the minutes come from the pieces already transcribed; the
  whole recording is transcribed again only if a piece is missing. The minutes name a speaker only when the
  conversation shows who they are, and end by asking who the others are.
- **Fixed (1.220.0):** Talia's dark screen keeps its colours as tokens (on the root while Talia shows), the light's
  colours and sizes come from tokens, and « For you » gets its link from the script.

## 1.220.0 (2026-12-20)

Talia's new screen: the first lot of the redesign (`docs/design/talia/presence.md`).

- **New:** an empty, dark screen with one light. Its colour says who speaks (Talia's, yours while you speak, amber
  when it waits for your answer; in error the light goes out), each state has its own shape, and the ring follows the
  microphone's real level. Dark even when the system is light, unless you choose the light theme.
- **New:** *Talia's settings*, behind the gear: My way of speaking, Situations, My devices, Diagnostics. The checkboxes,
  *Check Talia*, the times, the trial and the measures moved there from under the orb.
- **New:** at the bottom, *For you* (what waits for you, with its count) and *Objectives* (Pilotage → Objectives).
- **Changed:** *Talia on your phone and your PC* shows under the light the first time; *Later* puts it in My devices.

## 1.219.0 (2026-12-20)

Talia, easy to find and to install, on the phone and the PC.

- **New:** Talia's screen has *Talia on your phone and your PC*: the Android app's download (with a QR code on a
  computer, to open the page on the phone) and *talia-pc.exe* with *Connect this PC*, which shows the one command to
  run. Settings → Devices links to it.
- **New:** the server takes talia-pc.exe from the repository's build like the Android app (checked against its sha256,
  and as a Windows program) and serves it; `talixio talia-pc fetch`.
- **Fixed:** when the Android app was not on the server, Talia's screen showed nothing; it now says why (not fetched
  yet, the fetching off, or the last error), and offers the app on a computer too, not only on an Android browser.

## 1.218.1 (2026-12-20)

- **Fixed:** a mission for my agent team was cut at 4000 characters, though the master takes 8000; the rules the assistant
  writes after your text (« never merge », « do not start the work », the « Aloud: » paragraph) were lost with a long brief.
  A text the team cannot take is now refused, with the limit, never cut.
- **Security:** a line of dashes in your text can no longer close the frame it is given in and add rules after it; the team
  factory says the objective is relayed by your assistant, not written by you word for word.
- **Fixed:** a long report from the team lost its end, where the « Aloud: » paragraph and the pull request are: it now keeps
  its start and its end.
- **Changed:** an approval card for the team says how many characters of a long brief it does not show.
- **Security:** the pull request named in a development objective's notice comes from GitHub or a GitLab only.

## 1.218.0 (2026-12-19)

- **New:** « rebuild the session image » (or « run code-image ») in the chat has my agent team rebuild the image its
  code sessions run in, after a team update. The assistant asks you first; the team's master runs the code pack's
  `code-image` itself, starts no child and no session, and reports the image it built or the error.

## 1.217.3 (2026-12-19)

- **Fixed:** a code session asked to my agent team told its master to run the session itself; only the role
  `code/lead` holds the sessions' secrets, so the master was refused and concluded that secrets were missing. The
  mission now asks for a child with the role `code/lead`, as development objectives already did.

## 1.217.2 (2026-12-19)

- **Fixed:** asked « lance une session de code sur demo », the assistant looked for a machine of yours (Pilotage →
  Agents) or the director, and said the project was unknown, while it is a project of my agent team. The tools now
  say it: a project that is not a folder of your machines goes to the team, which knows its own projects.

## 1.217.1 (2026-12-19)

- **Fixed:** with a European or OpenAI-compatible model (tools sent *Automatic* or *Focused*), the assistant could not
  reach my agent team (Fleet), the agents on your machines or the servers: their tools were in no group, so the model
  never saw them and, asked for a code session, fell back on the director or on its own workers. They now come with
  the conversation (« session de code », « équipe », « serveurs »…) or through *more tools*. A test checks that every
  tool of the chat is in a group.

## 1.217.0 (2026-12-19)

Ready for a private repository.

- **New:** Settings → Backups and updates → *GitHub token for the Talia app* (`TALIXIO_TALIA_BUILD_TOKEN`). When the
  repository is private, the server fetches the Talia app and its wake word through GitHub's API (the release by its
  tag, then the file by id) with a fine-grained token, *Contents: Read* on the repository alone. The token goes to the
  API's address only, never to the storage the API redirects to. Without the setting nothing changes.
- **Docs:** Updating Talixio says how to keep updates working from a private repository (git's credential store for
  the account that owns the folder, the same token).
- Not tried: against the real GitHub API with a private repository (tested against a fake API that answers like it).

## 1.216.0 (2026-12-18)

The team composes itself (with Talixio Agent Network 0.51.0, the team factory).

- **New:** « compose l'équipe pour … » (tool `team_compose`, asked first) has the team's architect propose the roles for
  an objective, using the installed roles as templates, and its reviewer check them. The proposal waits in To handle →
  My agent team → **Team proposals**: each role with its instructions, commands, model, budget and template, the
  reviewer's verdict, and what keeps it from being applied. **Approve the team** or **Refuse**, once; a proposal not
  reviewed yet only with **Approve without review**. The team roles in force are listed with their version and how
  their agents did.
- **New:** « lis-moi la proposition d'équipe » (tool `team_proposals`, a read written by others). No tool decides on a
  proposal: only the person, on the page.
- **New (with agent-network 0.53.0, the audit of the audit):** under Team proposals, *The team in figures* per role
  and version (missions, share achieved, retries, tokens and minutes a mission, difficulty against the estimate);
  *A/B trials* of a new version of a team role, adopted or dropped by the person (three missions each, or *Adopt it
  now*); *The reviewer, tested*: **Run a drill** and the reviewer's detection and false-alarm rates. Drills never show
  among the proposals to approve. *The auditors, tested*: **Run an auditor drill** and their rates. The cost in euros a
  mission and per team, estimated from each model's tokens at what it cost the team over 30 days.

## 1.215.0 (2026-12-18)

Talia for your machines, said aloud (talixio-debian D-12).

- « quelles CVE critiques ? »: answered without the model: the high CVEs per machine over every fleet, then a table
  card (counts only where machines may not be named).
- « mets à jour le groupe web » / « … la machine X » / « applique les correctifs de sécurité sur … », optionally « du
  parc X »: the update is simulated (talixio-cli), Talia says how many changes with a card per machine, and one
  approval request for `infra_execute` waits for your « oui » (held ten seconds when said aloud, « stop » cancels).
  The request keeps when and from where it was approved. A group or a machine must be named, so « mets à jour le
  site » is not taken for it.
- FAQ « Your machines » / « Vos machines »: said aloud.

## 1.214.0 (2026-12-18)

Security review of the day's agent-team surfaces.

- **Fix:** in *Asks for each file* mode, a library search by an agent of My agent team returned up to 20 snippets of
  400 characters a call, without asking: repeated searches read the folder without the person's yes. A search now names
  the files and gives no text of a file the person has not allowed to that agent (7 days, as for a file read).
- **Fix:** the visibility figures carry the site's most-read paths, which any visitor writes into the access log: the
  `visibility` tool now counts as a source written by others, so the next action after it asks.
## 1.213.0 (2026-12-18)

A/B trials of the agent team's instructions (PRD J7-2).

- Tool `team_ab_trial` (approved first): from an accepted proposal of the notebook (« essaie la proposition 3 en A/B »),
  or a role and a change, the team runs its next tasks of that role half as they are (variant a) and half with the change
  (variant b), then reports the audit's figures per variant and a verdict. Uses what the team already has (variant labels
  set by the parent, `audit_tree`); adopting a variant stays yours.
- FAQ: My agent team, in both languages.

## 1.212.0 (2026-12-18)

Money within a budget (PRD J5-5).

- *Spending budget*, *Most for one spend* and *Card to pay with* in Settings → Business figures. `money_spend`: within
  the month's budget, a spend is allowed at once, recorded and said to you; beyond it, over the limit for one spend, or
  for any bank transfer, it becomes `money_spend_over`, always asked on screen (never by a « yes » said aloud).
- Subscriptions count every month until ended (`money_end`); `money_list` and « combien reste-t-il dans le budget ? »
  give the month. Taxes, contributions and fines are refused: they stay yours. A card number in the settings is never kept.
- FAQ: Spending within a budget, in both languages.

## 1.210.0 (2026-12-18)

Prospects and deadlines (PRD Business pilot).

- Prospects to follow up: tool `prospect_save` (new, contacted, replied, meeting, proposal, won, lost; the next follow-up
  dated by the stage unless given) and `prospects` (read): the follow-ups due come with what is known, the emails go
  through `mail_send`, which you approve. « qui relancer ? » answers without the model; the follow-ups due join the daily
  point on what is left hanging.
- Administrative deadlines: *Administrative deadlines* in Settings → Business figures (`URSSAF=monthly:last;
  CFE=yearly:12-15`), said a week before and the day before in the daily point, « les échéances » aloud, tool `deadlines`
  (read) with what Dolibarr shows as invoiced over each period. Nothing is ever declared, paid or signed.
- Payment reminders: an invoice whose reminder was prepared is left out for a week, unless you ask again (a J5-2 leftover).
- FAQ: Prospects and deadlines, in both languages.

## 1.209.0 (2026-12-18)

The infrastructure pilot (PRD J5-1).

- With *Infrastructure pilot* on (Settings → Connected accounts → Infrastructure), a machine that turns critical becomes
  a mission for My agent team's `infra/watcher` (agent-network 0.46.0, pack `infra`, read only), at most one per machine
  every 6 hours. Its report is said once, with the proposed actions numbered.
- « prépare l'action 2 » simulates a proposed action with talixio-cli, changing nothing; carrying it out always asks you.
  Only well-formed actions are kept (security-upgrade, upgrade, restart with its unit, reboot, on a machine name).
- Tool `infra_proposals` (read). FAQ: Your machines, in both languages.

## 1.208.0 (2026-12-18)

My agent team on the Agents board (PRD J3-2).

- Pilotage → Agents: once the team is connected, a strip above the board shows how it is doing: agents, how many are
  working or no longer answering, today's tokens, missions open, commands waiting for you. Opened, it lists each agent
  under the one that started it, with its state, tokens, silence and errors; **Open my agent team** leads to To handle.
- `GET /api/team/overview`, read at most once a minute; an older master without one of its routes still shows the rest.
- FAQ: My agent team, in both languages.

## 1.207.0 (2026-12-18)

A meeting with Talia, from start to end by voice.

- « mode réunion »: Talia asks you to tell the people in the room that it is recorded, and its screen shows the
  recording while it lasts; « fin de la réunion » ends it and summarises it, as *Summarise meeting* does.
- A meeting's summary now also offers the meetings and deadlines agreed as calendar entries, beside the action items.
- talia-pc: « Talia, silence » stops listening until Enter; a request that leaves the server says to confirm it with a
  touch on the phone or in the app (anyone at the office can speak to the PC).
## 1.206.0 (2026-12-18)

The visibility objective, given to my agent team (Business pilot, LinkedIn and the site).

- « lance l'objectif visibilité » (tool `team_visibility_objective`, approved once, voice class B): an editorial line,
  targets in figures, LinkedIn posts (0 to 5, default 3: Monday, Wednesday, Friday) and site articles (0 to 2, default 1:
  Tuesday) a week, an hour (default 8:00), a library folder of texts waiting (default `/Visibility`, with `posts` and
  `articles` made).
- On each publication day at that hour, one mission for the team's `publish/publisher`: the next text waiting, in name
  order, published as written after the role's checks, or a new text on the line that repeats none of the recent titles.
  The result's « Title: » line and link are kept; a publication that did not go out is said at once with the « Aloud: »
  sentences. Every Monday, the week: what went out, totals, texts still waiting, the visibility figures
  (1.202.0) when set, the targets. No model on this side.
- « où en est l'objectif visibilité » (count, last title, links shown below), « arrête l'objectif visibilité » (stops the
  publication going out too), the morning list of objectives. One visibility objective at a time.
- A delay before a publication goes out (PRD J5-4a; `delay_minutes`, 0 to 120, default 30): the publisher first prepares
  the text without publishing it, the person is told what goes out and when (the text below), « annule la publication »
  (tool `team_visibility_cancel`) holds it for good; at its hour it goes out as written.

## 1.205.0 (2026-12-18)

Talia on your PC.

- *talia-pc* (Windows, `desktop/talia_pc.py`, built by CI into the pre-release *talia-pc*): listens for « Talia » on the
  PC's microphone with the same wake word models as the Android app, sends what you say next to the assistant and
  reads the answer aloud; nothing leaves the PC before the word. Without a wake word model yet, Enter starts a turn.
- It connects like a phone: Settings → Devices → *Connect a phone* now also shows the command to paste on the PC (no
  password kept; the PC is listed among your devices and can be signed out).

## 1.204.0 (2026-12-18)

Dolibarr: reminders and draft invoices, always with your approval.

- « relance les clients en retard »: one email per late customer, written from Dolibarr's late invoices with the tone
  that fits how late they are, to the customer's address; each email is approved before it leaves.
- Draft invoices in Dolibarr, after you approve the request (customer, lines, totals); validating and sending stay
  yours in Dolibarr, and a « yes » said aloud never creates one. They need a second Dolibarr key, of a user who may
  create invoices (Settings → Connected accounts → Dolibarr), so the reading key stays read-only.

## 1.203.0 (2026-12-18)

Talia says where the wait goes, and why it stays silent.

- Talia's screen: *Check Talia* lists what your voice goes through on this server (version, transcriber, the model that
  answers aloud, whether this space's level allows it, how an answer starts, budget, voice), each row saying what to
  change; it shows by itself when no answer comes back. `talixio talia-check` prints it on the server.
- Under the orb, each turn's times also show the transcription alone and when the first word arrived (measured by the
  server).

## 1.202.0 (2026-12-18)

Visibility figures for the Business pilot (PRD J5-4c).

- « Les chiffres de visibilité » reads aloud this month's figures against your targets, without the model: site
  visitors and pageviews counted by the site itself from its access log (no cookie, read once a day), LinkedIn impressions you say
  (« impressions LinkedIn : 4 200 »), and GitHub stars.
- Settings → Connected accounts → Business figures: the site's statistics address and read-only token, monthly
  targets, repositories. With a LinkedIn target,
  last week's figure is asked on Monday at 09:00 if you have not given it. The model reads the same figures (tool
  « visibility »).

## 1.201.0 (2026-12-18)

The library's read gate for my agent team, agent by agent (PRD J3-4, with agent-network 0.43.0).

- To handle → My agent team → *Your library, as the team's memory*: **Make its token** gives one agent or role of the
  team its own token, its own folders and a mode: *Reads at once*, or *Asks for each file* (each new file waits for
  your yes, which holds 7 days; the request is notified and counts in To handle).
- Every request is journaled (*Last reads*: agent, what, results, outcome); **Revoke** closes a token at once. Tokens
  are kept hashed and shown once. A Confidential or Secret space stays out whatever the grant.

## 1.200.0 (2026-12-18)

Talia, quicker when you want it; the wake word's training goes on after a stop.

- Talia's screen: *Quick answers* sends what you say aloud to the fast model (Settings → Model and budget), for a
  shorter wait; kept on each device, off by default. Typed messages are not affected.
- Under the orb, each turn now also shows which model answered, beside the times and the version.
- The wake word's trainer goes on from its last epoch when it is stopped (`CHECKPOINT=1`), and the workflow *talia
  wake word* takes 12,000 more « Talia » clips and 2 million windows of real audio (inputs *positives*, *windows*).
  Measured here: 82 % caught at 175 false wakes per hour of real audio (threshold 0.5), 25 % at 0.9 per hour: the bar
  (80 % at most one per hour) is not reached yet, no model is published.
- FAQ: Voice notes, meetings and transcription, in both languages.

## 1.190.0 (2026-12-18)

Several fleets of machines (yours, a client's), each with its own talixio-debian installation (talixio-debian D-11).

- Settings → Connected accounts → Infrastructure: **Name of this fleet** (`TALIXIO_INFRA_FLEET`) and **Other fleets**
  (`TALIXIO_INFRA_FLEETS`, JSON: per fleet its collector address and read token, alert secret, talixio-cli address and
  actions token).
- `infra_state`, `infra_cve`, `infra_plan` take a `fleet`: reads span every fleet (each under its name) and find a
  machine in whichever fleet has it; an action goes to one fleet's talixio-cli with that fleet's token (the assistant
  asks which when several can act), and the approval names the fleet. « État du parc » gains a fleet column and adds
  the CVEs up.
- Alerts: each fleet signs with its own secret; the secret that verifies says which fleet the alert is from, and an
  alert claiming another fleet than its signer's is refused.
- FAQ « Your machines » / « Vos machines »: several fleets.

## 1.173.0 (2026-12-18)

A development objective by voice, from the ask to the pull request (with agent-network 0.42.0).

- « Lance un objectif de dev sur le projet X » gives my agent team a development objective (`team_dev_objective`,
  approved first; by voice, said then touched): its lead runs Claude Code sessions on one branch, three at most by
  default, until the objective is met, and the sessions open the pull request. Merging stays yours.
- Its end is said once in a notification: a few sentences written to be read aloud, then the pull request. Followed every
  two minutes while it runs, with one call to the team.
- « Où en est l'objectif X ? », « arrête l'objectif X » and the morning point cover these objectives, without a model.

## 1.172.0 (2026-12-18)

Proactive analyses: the daily point on what is left hanging (PRD Fleet).

- Each day at 09:00 (Settings → Channels → Notifications, *Daily point on what is left hanging*, empty = off), one notification
  lists what newly hangs, found without a model: objectives without news, emails to answer, tasks past their date,
  your gestures, requests, and now the agent team's missions still open after three days. Said once, again after a
  week; nothing new, nothing sent. « Qu'est-ce qui traîne ? » lists the team's missions too.

## 1.171.0 (2026-12-18)

Quota alerts for my agent team (PRD Fleet).

- A team model at 80 % of its daily cap (calls or tokens), or at the cap, is said in the notifications once a day and
  level, with what it used and that its routes go to their next model. Checked every ten minutes by the worker, only
  when the team is connected.

## 1.170.0 (2026-12-18)

Your library as my agent team's memory (PRD Talia/Fleet).

- Settings → My agent team: a token for the team to read the library and the one folder it may read. The team's
  `assistant` pack (Talixio Agent Network 0.39.0) searches it by keywords and reads one file at a time through
  `GET /api/team/library`: Internal content only (a Confidential or Secret space's folder stays closed), as stored
  (masked with pseudonymisation), read only. To handle → My agent team shows whether it is open and how often it was read.

## 1.167.0 (2026-12-18)

After Fred's first try of Talia: a French voice, and nothing silent.

- The phone's voice is now chosen: in a browser, a voice of the language itself (French of France), Google's before the
  phone's own engine, one on the device before one on the network; in the Android app, Google's speech engine when the
  phone has it, and its best French voice on the device. (A Samsung phone read French with a Spanish accent.)
- When no answer comes back, Talia says so aloud and shows the way to the chat, where the answer arrives or the reason
  it failed, instead of going quietly back to rest.
- A long wait shows itself: « Still thinking… 12 s ». Under the orb, each turn shows how long hearing and answering
  took, and the version.
- FAQ: Voice notes, meetings and transcription, in both languages.

## 1.166.0 (2026-12-18)

Talia's voice: the phone's, or a Piper voice of your server (J0-3).

- Talia's screen: *Talia's voice* chooses who reads the answers, the phone's own voice or one of the server's Piper
  voices (natural neural voices, offline: the text is read on your server, the sound comes back). Shown when the server
  has voices, kept per device; if the server's voice fails, the phone's reads instead and Talia says so once.
- `talixio talia-voice fetch <name>` brings a voice from Piper's index (checked against its md5, ONNX only),
  `talixio talia-voice <folder> <name>` installs one you have, `list` shows them; Piper is found on the PATH or with
  `TALIXIO_PIPER`. `GET /api/talia/voices`, `POST /api/talia/say` (the text reaches Piper on its standard input only).
- FAQ: Voice notes, meetings and transcription → *Talia's voice*, in both languages.

## 1.165.0 (2026-12-18)

« Missions » becomes « Objectives », and an objective can live without a repository (J3-1).

- Pilotage: the « Missions » tab (« Worksites ») is now **Objectives**. It shows the objectives on a repository (a
  session on one of your machines that works until its checks pass, with *Open on the board*) and those without one
  (the director's teams of roles), each with its button to start a new one.
- Talia and the chat: « où en est l'objectif … », « compte rendu de l'objectif … », « où en sont mes objectifs ? » and
  « arrête l'objectif … » reach the objectives without a repository too (their parts done, the start of their result;
  stopping one stops its team). When the name fits two objectives, Talia asks which and stops nothing.
- FAQ: Pilotage and The interface, in both languages.

## 1.164.0 (2026-12-18)

The wake word « Talia » in the Android app (J6-1).

- Talia's screen, in the Android app: *Wake word* makes the phone listen for « Talia », even screen off and from
  another app; on the word, Talia opens listening, as with the *Speak* button. The listening is done on the phone
  (openWakeWord's pipeline on ONNX Runtime, the same arithmetic as its Python code): nothing is recorded or sent before
  the word; a notification and Android's microphone marker show it the whole time, with *Stop listening*.
- The assistant serves the word's models to the app (`GET /api/talia/wake`, `/api/talia/wake/<name>.onnx`), taken from
  the pre-release `talia-wake` beside the app's build, each checked against its sha256 and refused if it is no ONNX
  model; `talixio talia-wake fetch`, or a model of your own with `talixio talia-wake <folder> [threshold]`.
- `tools/wakeword/train.py` and the workflow *talia wake word*: the model trained from synthetic voices only (espeak-ng,
  Piper's neural voices when available), measured on held-out voices, and published only when it catches 80 % of
  « Talia » with at most one false wake per hour of speech.
- FAQ: Voice notes, meetings and transcription → *Wake word « Talia »*, in both languages.

## 1.163.0 (2026-12-18)

Update or restart your machines: the assistant shows the simulated plan, and carries it out once you approve
(talixio-debian D-8).

- New tool `infra_plan` (read): asks talixio-cli (`POST /api/v1/actions/plan`) to simulate security-upgrade, upgrade,
  restart or reboot on a machine or a group, and shows per machine what would change. Nothing changes on the machines.
- New tool `infra_execute` (act): carries out that plan (`POST /api/v1/actions/{id}/execute`). It always asks first,
  with the plan as it was shown in the request; `TALIXIO_AUTO_APPROVE` cannot lift it (`Tools::ALWAYS_ASK`). The
  plan's confirmation code stays in the assistant (the model passes the plan id only), and a plan the assistant did
  not make is never sent. talixio-cli carries out the plan once, within the hour, and leaves alone a machine whose
  updates changed since.
- Settings → Connected accounts → Infrastructure: **Actions address** (`TALIXIO_INFRA_CLI_URL`) and **Actions token**
  (`TALIXIO_INFRA_CLI_TOKEN`, a talixio-cli operator token).
- FAQ « Your machines » / « Vos machines »: updating and restarting.
- Fix: a document's rendered view could stay on « Loading… » although its preview had answered (the browser suite's
  « pii » check, red on main): « Loading… » is now shown only when the preview takes more than 250 ms, a newer preview
  wins over an older one, and a document that has not loaded within 3 s is set again.
- Fix: a recording cancelled while a piece was on its way could come back (the piece recreated its files): the piece now
  finds it gone, under the same lock as the discard.
- Fix: a reply that resumes an agent session could show twice in its thread when the session's prompt arrived before the
  listener said the resume started: that prompt now delivers the replies it carries.
- Fix: Ctrl+P could list the recent files in an old order, when the list from the server arrived after a file was opened.

## 1.160.0 (2026-12-18)

Code sessions on my agent team, started and gone on with from the assistant (in place of the companion containers).

- To handle → My agent team → **Code sessions**: a project of the team's code pack, a brief, optionally a branch
  `fleet/…` to go on with; the team runs one Claude Code session with `code-start` and reports its branch and commits.
- Pilotage → Agents: an ended Fleet session's card offers **Start a session on this branch** with the next brief.
- Tool `team_code_session` (an action, approved first). Project and branch names are checked before anything is sent.

## 1.150.0 (2026-12-18)

The week's Claude plan, shared among every session (PRD Talia/Fleet: the burndown for every companion).

- The status line (`agent-hook.sh status`) now also sends its session's cost so far (`cost.total_cost_usd`, Claude Code's
  estimate at list price) and duration; Talixio Agent Network's code sessions send theirs when they end (agent `fleet`).
- Pilotage → Agents → **This week, by session**: each session of this week of the plan, its project, machine, minutes,
  cost and share of the week used (the week's percentage split by cost). The assistant reads it with the board.
- Run `agent-install.sh` again on each machine (or copy the new `agent-hook.sh`) to send the cost.

## 1.145.0 (2026-12-18)

My agent team: its routes over several LLM providers (Talixio Agent Network 0.37.0).

- To handle → My agent team → **Models and routes**: each route the master has, its models in order of preference, each
  with its region (Europe or outside), calls and tokens today against its daily cap, and whether it is at its cap
  (skipped) or outside Europe on a Europe-only route (skipped). Read from the master's `GET /api/models`; an older master
  shows no route.
- `team_missions` with `routes`: the model reads the same list (« which models does my team use? »).
## 1.142.1 (2026-12-18)

- Study for Talia's wake word on Android (J6-4): the engines compared and the recommendation, in
  `docs/design/talia/wake-word-android.md`. Nothing changes in the app.

## 1.142.0 (2026-12-18)

The machines' state in cards (J2-2).

- « État du parc », « comment vont mes machines ? », written or said to Talia, are answered without the model: one
  sentence (how many machines, which need attention), then a table card of the machines, those needing attention
  first, and a card of the known vulnerabilities (CVEs). On a chat app below the internal level, the counts only.
- « Qui me doit de l'argent ? » adds a card of the late invoices (customer, invoice, what is left, days late).

## 1.141.0 (2026-12-18)

Dolibarr, read (J2-3).

- Settings → Connected accounts → Dolibarr: the address and the API key of a Dolibarr user with read rights. The read
  tool `dolibarr` gives the unpaid invoices (the late ones first, with the customer and what is left), the open quotes,
  one customer (what they owe, their quotes, their last invoices) and a summary with the month's invoicing. It changes
  nothing in Dolibarr; what it returns counts as written by others.
- « Qui me doit de l'argent ? » and « les factures impayées », written or said to Talia, are answered without the
  model: the totals, and the late customers named on the web app or where the level is internal.
- A customer's name is reduced to letters, digits and spaces before it reaches Dolibarr's filter syntax.
- FAQ: Connectors → Dolibarr (invoices and quotes), in both languages.

## 1.139.0 (2026-12-18)

The indicators, from truths outside the agents (J3-10).

- Activity → Indicators: over the last 7 days, against the 7 before, the share of the agents' requests you approved, of
  objectives met by their checks, of 👍 among your votes on the routines, of the gestures prepared for you that you did,
  and the watchers' events; counted without a model, from your decisions only (`Indicators`). « Les indicateurs »
  says them aloud without the model; the read tool `indicators` gives them to a routine.
- Tests: `tests/more/indicators.php`, `tests/browser/indicators1139.mjs`.

## 1.138.0 (2026-12-18)

My agent team: the assistant drives a Talixio Agent Network (PRD Talia/Fleet, task S-11), and you answer its requests.

- Settings → Connected accounts → My agent team: the master's address, a token made for the assistant on the master
  (`talixio-agent token add assistant --scope approve`, never the master's own) and its certificate fingerprint. The
  certificate is checked against it on a first handshake, then every request that carries the token is pinned to that
  certificate's key (curl checks it before sending). No fingerprint: only a certificate from a recognised authority.
  Calls go through the outside-request journal and the Europe lock, as the service « Agent team ».
- Tools: `team_missions` (missions, their result, evidence and tokens, the master's last lines on one; the team's spend
  per day and model), `team_mission_start` and `team_mission_stop` (approved first). What the team writes is cleaned and
  given as data. No tool answers the team's approvals.
- To handle → My agent team (shown once connected): the team's commands that wait for your yes, with the program, the
  arguments as they will run, the agent's reason and the path it came through; Approve or Refuse, once.
- Under those requests (PRD J7): **How the team is doing** (the master's own synthesis, computed there without a model,
  and one line per agent: state, tokens, missions done or impossible, errors, variant), the team's **Missions** with
  their result and evidence, the agents' **Improvement notebook** (Accept or Refuse writes your decision on the master;
  you apply the change yourself) and the **Monthly review** (five missions closed in the last 30 days, drawn at random,
  with result, evidence and the master's thread). Routes `GET /api/team/audit`, `GET /api/team/review`,
  `POST /api/team/improvements/<n>`; no tool decides on a proposal. Needs Talixio Agent Network 0.36.0.
- Tested: `tests/more/team.php` against a fake master over HTTPS with a self-made certificate: listing, cleaning, the
  answer and its refusal the second time, missions and spend, no request sent on another certificate, another pinned
  key, no fingerprint or plain http; the audit, the notebook decided once, the review. Tried by hand against a real master (Talixio Agent Network 0.34.1).

## 1.137.0 (2026-12-18)

A gesture of yours can be due on an event, not only at a time.

- « Remind me to merge when the pipeline is green »: a gesture tied to a watcher (`gesture_prepare`'s `on_watcher`,
  by name or number; `sh agent-hook.sh gesture … on:<watcher>` from a session) waits without a notice, and becomes due
  and is reminded when that watcher fires (its filter passed). Talia's card says which watcher it waits for. An unknown
  watcher is refused; a deleted one makes its gestures due at once.
- Tests: `tests/more/watchers.php` (the gesture part).

## 1.136.0 (2026-12-18)

What is left hanging, found without a model (J3-9).

- The morning point counts the loose ends: an objective without news for two days or stopped and waiting for you, an
  email to answer that waits for days, a board task past its date, a gesture of yours or a request waiting for days, a
  study older than a month on a subject spoken of this week (`LooseEnds`). « Qu'est-ce qui traîne ? » lists them,
  without the model (titles in a chat app outside only where the level allows). The read tool `loose_ends` gives the
  list to a routine; it counts as outside content (email subjects).
- Tests: `tests/more/loose_ends.php`.

## 1.135.0 (2026-12-18)

The watchers: agents without a model (J3-8).

- Automations → Watchers: a webhook (GitHub, GitLab, a backup, any service), a page that must answer, a certificate
  that expires, a date. A watcher costs nothing while nothing comes; when an event passes its filter, a notice goes and
  the routine chosen runs at once with its own prompt, and reads the events with the new read tool `watch_events`
  (`watchers_list` too). Pages, certificates and dates are looked at by the worker, without a model.
- The receiver, `POST /api/watch/<token>`, needs no session but the watcher's secret: GitHub's `X-Hub-Signature-256`,
  GitLab's `X-Gitlab-Token`, `Authorization: Bearer` or `X-Talixio-Signature` (HMAC-SHA256 of the body), compared in
  constant time; refusals counted. Repeats are dropped (delivery id, else the body, 7 days), 60 events an hour, 256 KB
  at most. An event is data from outside: it is said without a model, never as an instruction, and `watch_events`
  marks the turn as having read outside content (what acts afterwards asks).
- « Qu'est-ce qui m'attend ? » counts the new events of the watchers that send no notice.
- The Android build takes its libraries from Google's mirror of Maven Central first, and tries a refused download
  again (Maven Central answered 429 to the CI runners, so the job « android app » failed with « plugin not found »).
- Tests: `tests/more/watchers.php` (forged, missing and replayed signatures, the flood, an event that gives an order, a
  page down and up, a local TLS server's certificate), `tests/browser/watchers1135.mjs`.

## 1.133.1 (2026-12-17)

- Tests: `tests/more/talia_hear.php` reached the server through the Host header that `php -S` echoes; FrankenPHP does
  not echo it, so the suite failed there. `web_app()` now gives its port (`_port`).

## 1.133.0 (2026-12-17)

The Android app installs from a link, with no key to make.

- The CI publishes each unsigned build of Talia for Android (`.github/workflows/android-build.yml`, pre-release
  `talia-build`). The assistant fetches it by itself (worker, `/api/talia/app`, `talixio talia-apk fetch`), checks its
  sha256, and signs it with its own key, made once and kept in its data folder (`ApkSigner`, JAR v1 signature; the app
  targets Android 10's SDK so the signature is accepted). Talia's screen then offers it; later builds carry the same
  key. On by default when the server was installed with `install.sh`; `TALIXIO_TALIA_BUILD` turns it off or points
  elsewhere. An APK signed with the owner's key stays as it is.
- Fetching follows redirects itself (https only), goes through the outside-request journal, and refuses an APK name
  that leaves the build's folder.
- Tests: `tests/more/talia_apk_server.php`; the CI job `android app` checks the PHP signature with `apksigner`.

## 1.132.0 (2026-12-17)

Talia speaks as the answer is written.

- Talia's screen asks for the answer as a stream (the chat's), and says each complete sentence of the spoken part (before
  « --- ») as soon as it is written, while the rest still comes (`taliaChat`, `taliaSpeech`). At the end, only what was
  not said yet is said; an answer rewritten on the way is not said twice; an answer in one piece (no model) is said
  whole. A code block is never read in part.
- Tests: `tests/browser/talia1132.mjs`.

## 1.131.1 (2026-12-17)

- A short WAV clip is encoded before it goes to the transcriber again (1.131.0 sent it as it was; uncompressed, it is
  larger, and the Gemini test expected the encoded audio). The compressed formats still go as they are.

## 1.131.0 (2026-12-17)

Talia faster, and an Android test build before the signing key exists (Fred's first try: slow to start, no app yet).

- One request for the sentence: `POST /api/talia/hear` takes the audio with the request and answers its words; nothing
  is kept (dictation made a library file, then asked for it in a second request). A short clip (under 2 MB, a format the
  services take) goes to the transcriber as it is, without re-encoding.
- The microphone stays open between sentences, let go 20 seconds after Talia goes idle, when the page or the app is
  left, and on Stop; the end of the sentence is heard after 1.1 s of silence (1.3 before); what Talia waits for next is
  asked while she speaks; a short pause after « your turn » keeps its tone out of the recording.
- `android release` without the signing secrets makes a test pre-release `talia-<VERSION>-test`: the debug APK, id
  `com.talixio.talia.test`, beside the signed app.
- Tests: `tests/more/talia_hear.php`, `tests/more/android_app.php` (extended); the Talia browser flows hear through the
  new request.

## 1.130.2 (2026-12-17)

A refused transcription key said in plain words.

- A key the transcriber refuses (401, 403) hands the recording to the next transcriber set up, is not asked again, and
  ends in a sentence asking to check the key (pasted whole, right project, still valid) instead of the service's JSON.
- Tests: `tests/more/transcribe_busy.php`.

## 1.130.1 (2026-12-17)

A busy transcriber hands over (first try of Talia on Android: OVHcloud answered 429, shown as raw JSON).

- A refusal that means « busy » (429, 5xx, unreachable) gives the recording to the next transcriber set up: European AI
  accounts with a transcription model (Mistral's Voxtral…), whisper.cpp on this server, then Gemini and OpenAI with the
  main keys, each through the space's rules (`Transcriber::fallbacks`). With none, the same one is asked once more after
  2 seconds.
- Then a 503 with a sentence in the user's language (`TranscriptionBusy`): who is busy, and, for OVHcloud used without
  a key, that its limits are low and how to lift them. Dictation leaves nothing behind in that case too.
- The voice trial still shows each transcriber's own result: no hand-over there.
- OVHcloud's Whisper large v3 turbo can be chosen for voice (Settings → AI models): a third of the price, faster.
- Tests: `tests/more/transcribe_busy.php`.

## 1.130.0 (2026-12-17)

The quota register (task S-5; decided: quotas held by the assistant, at the providers' level, spending smoothed).

- Activity → Quotas: what each provider cost this month, by call type: conversation, voice (what is asked aloud is now
  counted as « voice »), background (`Quotas`). A monthly limit per provider and one for background work
  (`POST /api/quotas`); at 80 % and 100 % one notice each, each month (the worker); at 100 % background model calls on it
  stop until the 1st (`Agent::run`), what you ask never.
- The Claude plan in its own unit, the share of its week: the objectives' share (`objectives_week`); past it, objectives
  wait for the week's reset, 6 hours at a time (`AgentHub::shareWait`).
- `usage_report` gives the register (« combien me reste-t-il ? »).
- Tests: `tests/more/quotas.php`, `tests/browser/quotas1130.mjs`.

## 1.129.0 (2026-12-17)

The gestures only you make, prepared and reminded (Talia, task J3-6; PRD R194).

- A push, a merge, a label, a deploy, a script on a machine: an agent session writes it down with
  `sh agent-hook.sh gesture <session> <kind> "<command>" "<title>" "<link>" [minutes]` (sessions learn it at their start;
  `POST /api/agents/gesture`, the session names the project, the token the machine), and the assistant with the new tool
  `gesture_prepare` (acts: it asks after content written by others; class A by voice). Nothing runs it (`Gestures`).
- Reminded when due: a notice (type reminder, by the worker), « qu'est-ce qui m'attend ? » and the morning point count
  them. « lis-moi le geste » reads the earliest due one, title and machine, never the command (it stays on the screen,
  shown only in the app); « geste fait » marks it done within 30 minutes of the reading.
- Talia's screen: *Only you*, one card per gesture with the command to copy, the pipeline's link (http(s) only), *Done*
  and *Not to do* (`GET /api/gestures`, `POST /api/gestures/<id>/done|drop`).
- Tests: `tests/more/talia_gestures.php`, `tests/browser/gestures1129.mjs`.

## 1.128.1 (2026-12-17)

Talia's answers without the model in French.

- The sentences the server writes and the screen shows as they are (Talia's answers without the model: what waits, the
  request read back, the objectives, the morning point) took their French only from the server's short list, so with a
  French interface Talia said them in English. They now take it from the interface's dictionary too (`I18n::web`).
- Tests: `tests/more/i18n_server.php`.

## 1.128.0 (2026-12-17)

The plan's use smoothed over the week, objectives first (task S-13; decided: spending smoothed).

- When the use the machines report (Z-1, the status line) is more than 5 points ahead of the week's share, an objective
  that would go on waits until the share catches up, 30 minutes to 6 hours (`AgentHub::smoothWait`, the same wait as a
  usage limit), with the reason on its card. A report older than two hours changes nothing; sessions you drive are not
  held.
- Tests: `tests/more/talia_smooth.php`.

## 1.127.0 (2026-12-17)

The night mandate and the morning pack (task J3-7).

- « mandat de nuit : … » (« night mandate: … »), typed or said aloud: until 08:00 the next morning, its words are one more
  standing rule in the prompts by which the assistant answers the agents and the objectives (`Pilot::night`); the
  user's kept limits are applied in code as before. « mandat de nuit : rien » clears it.
- « le point du matin », « bonjour Talia », « qu'est-ce qui s'est passé cette nuit ? »: the objectives running, what waits
  for you, how to hear the agents' questions; it ends the night mandate. No model.
- Tests: `tests/more/talia_night.php`.

## 1.126.2 (2026-12-17)

Cards in answers: a figure, a curve, a table (task J2-1).

- A fenced block « ```card » holding JSON is drawn as a card in the chat and on Talia's screen: `number` (value, unit,
  change, note), `line` (points drawn as a curve, with its span and ends), `table` (columns and rows). Every value is
  escaped; a block that is not a card stays a code block (`mdCard` in `app.js`).
- Words said aloud: the model is told to put figures in such a card after « --- » (`Agent::SPOKEN_STYLE`).
- Tests: `tests/browser/cards1126.mjs`, `tests/more/talia_screen.php`.

## 1.126.1 (2026-12-17)

The signed Android APK, served by the assistant, and the update offered (task J6-3; PRD R297).

- `talixio talia-apk <file.apk> <version>` puts the APK in place (an APK only: a zip holding `AndroidManifest.xml`;
  a version x.y.z). Signed in: `GET /api/talia/app` gives its version, size and checksum, `GET /api/talia/app.apk` the file.
- Talia's screen: on an Android phone in the browser, *Get Talia for Android (version …)*; in the app, *Update … to
  version …* when the server holds a newer one.
- CI: the workflow *android release* (run by hand) builds the release APK signed with the owner's key from the
  repository's secrets and attaches it to a release `talia-<VERSION>`; no key in the repository.
- Tests: `tests/more/talia_apk.php`, `tests/browser/talia1123.mjs`.

## 1.126.0 (2026-12-18)

Your machines' known vulnerabilities, and an alert when one changes health (talixio-debian D-4 collector side, D-6).

- New read tool `infra_cve`: the CVEs the talixio-monit collector matches from each machine's packages and the Debian
  security tracker (`GET /api/v1/cve`, `/api/v1/hosts/{id}/cve`): totals and per machine without a host, every CVE
  with the installed and the fixing version (or « no fix yet ») with one. It reads only; its output counts as written
  by others.
- `/api/infra/alert` receives the collector's health changes (`host.status_changed`), signed with HMAC-SHA256 over the
  raw body (`TALIXIO_INFRA_ALERT_SECRET`, Settings → Connected accounts → Infrastructure, 16 characters at least). Off
  without a secret; a forged signature, a body changed after signing, an event older than 10 minutes or one already
  received is refused. A good one is a notification (`security` when the machine goes critical, `system` otherwise).
- FAQ « Your machines » / « Vos machines »: CVEs and alerts.
- Tested: `tests/more/infra_state.php`: `infra_cve` against the fake collector; the alert's attacks replayed (no
  secret, forged, altered, old, replayed) and a good one notified.

## 1.125.0 (2026-12-17)

The assistant reads the state of your machines (talixio-debian D-5): « état du parc », « quelles machines ont un
problème ? », « où en est pve3-caddy ? ».

- New read tool `infra_state`, in `src/InfraTools.php` (the split-as-we-go rule): without a host, one line per machine
  from the talixio-monit collector (group, health, last report) and how many need attention (not OK, or no report for
  a day); with a host, its latest daily state as talixio-debian's `state` task reports it: Debian release, package
  count, pending updates with the security ones first, failed services, reboot needed, last backup. It reads only;
  what it returns counts as written by others (machine and package names come from the machines).
- Settings → Connected accounts → Infrastructure: `TALIXIO_INFRA_URL` (the collector) and `TALIXIO_INFRA_TOKEN` (a
  reader token). Calls go through `Http::request` (level, Europe lock, journal).
- FAQ: Connectors → « Your machines (talixio-monit) » / « Vos machines (talixio-monit) ».
- Tested: `tests/more/infra_state.php` against a fake collector (`tests/fakes/infra.php`): not set up, refused token,
  the fleet and its problems, one machine's daily state picked over a newer 5-minute push, a machine without the
  state task, an unknown name.

## 1.124.1 (2026-12-17)

The library viewer shows an agent's chart too: it said « refused to connect » where a proxy in front of the assistant
forbids framing its pages (1.115.1 framed `/api/files/N/view`).

- The viewer keeps such a page in its srcdoc frame, as for every document. That frame keeps the app's own policy, so the
  app's page now carries a nonce (new on each load, on `app.js`'s tag, which the browser hides from the page) and the app
  adds it to the agent page's inline scripts. The page's own policy, first in its head, still lets nothing load and
  nothing connect; the frame keeps its own opaque origin.
- Such a page gets neither the masked-values marks (they could land inside its script) nor the selection script.
- Tested: PHP, `tests/more/agent_files.php`: the app's page policy with a nonce on `app.js`, a new one on each load; the
  preview of an agent's page with its own policy and no selection script. Browser: the viewer runs the page's script
  while `/view` answers `X-Frame-Options: DENY`, and the script's request to the server is refused.

## 1.124.0 (2026-12-17)

Talia for Android: the permanent notification (task J6-2, in part).

- « Talia · Touch to speak » stays in the shade and on the lock screen; a touch (or its *Speak* button) opens Talia over
  the lock screen, screen on, listening. Posted by the app: no background service. Asks for the notification
  permission on Android 13 and later.
- Tests: `tests/more/android_app.php`.

## 1.123.0 (2026-12-17)

Talia for Android, first version (task J6-0; PRD R280, R301; `android/`).

- A small Kotlin app shows the assistant's `#talia` page in a WebView and adds what a WebView lacks: the phone's voice
  (TextToSpeech, `window.TaliaNative`), the microphone permission for the assistant's own address only, a *Speak* home
  screen shortcut and the headset button (both call `taliaToggle()`). Any other site opens in the browser. Its version
  is `VERSION`; a release is signed only with the owner's key, from the environment (`android/README.md`).
- The Talia page speaks through the app's bridge when it is there (the WebView has no `speechSynthesis`).
- CI: a job `android app` builds the debug APK with the runner's SDK (none in the assistant's image).
- Tests: `tests/more/android_app.php` (the bridge's names on both sides, the origin rule, no key), `tests/browser/talia1123.mjs`.

## 1.122.0 (2026-12-17)

A meeting recorded and a report or an app asked for by voice (tasks J2-5 and J2-4, in part).

- « mode réunion », « enregistre la réunion », « meeting mode » said to Talia start the chat's meeting recorder (the one
  of the microphone menu, saved as it goes), visible in the chat; *Summarise meeting* at the end gives the summary,
  decisions and actions as before.
- Words said aloud asking for a report or a document are answered by making it (`kb_make_document`) and saying in one
  sentence what it says and that it is in Files; an app or a dashboard, by `app_save`; the link after « --- »
  (`Agent::SPOKEN_STYLE`).
- Tests: `tests/more/talia_screen.php`, `tests/browser/talia1116.mjs`.

## 1.121.0 (2026-12-17)

An objective launched from the chat or by voice, followed and reported aloud (task B-1, without Fleet; PRD R160, R299).

- New tool `goal_start` (acts, asks first; by voice a class B touch): starts an objective of the agent board (machine,
  folder, name, prompt, checks, time limit) as Pilotage → Objectives does.
- « où en est l'objectif X ? », « où en sont mes objectifs ? », « compte rendu de l'objectif X »: answered from the board
  without the model (`AgentHub::goalStatusText`): state, turn, checks passed, how old; done, the first sentences of the
  agent's report (only the state from a chat app outside above Internal).
- The agent board's tools move from `Tools.php` to `AgentTools.php` (the split-as-we-go rule).
- Tests: `tests/more/talia_goal_status.php`.

## 1.120.0 (2026-12-17)

Stop one objective by name (task B-2; PRD R105).

- « arrête l'objectif migration » (« stop objective backup »), typed or said aloud, stops the running or paused
  objective whose title or project holds those words, and its agent, without the model (`AgentHub::stopGoalNamed`).
  Several matches or none: the answer names what runs, nothing is stopped. Not by email (a From line is easy to forge).
- Tests: `tests/more/talia_goal_stop.php`.

## 1.119.0 (2026-12-17)

The agent sessions' questions, read aloud as cards and answered aloud (task J3-5; PRD R190, R191, R268).

- « lis-moi la question » (« read me the question ») reads the oldest session that needs you in one sentence: the
  project, the question (the assistant's summary when it looked, else the message's last question), the options parsed
  from « A) … » lines, the one recommended, and how many follow (`TaliaQuestions`). Outside the app, above Internal, only
  that a session needs you.
- For 90 seconds the answer said aloud goes to that session by « you », as typed on the board (R191): « A », « option B »,
  « A, mais … », « vas-y », « non », « réponds : … ». Anything else is an ordinary message; a typed « A » is not sent.
  Reading a request back closes the window, and the other way round: the last thing read is answered.
- A permission request (an agent wants to run a tool) is class C: « non » denies it, « oui » never allows it.
- The Talia card shows one button per option, the recommended one in colour; a touch sends the letter.
- Tests: `tests/more/talia_questions.php`, `tests/browser/talia1116.mjs`.

## 1.118.0 (2026-12-17)

What a « yes » said aloud may approve: three classes; « oui, mais … » (task J1-3, its approvals part; PRD R158, R267,
R268).

- Security: a spoken « oui » to a request read back ran it whatever it was (an email to a client, a command, a payment
  through a connector). `VoiceRules` now classes every action: A (can be undone: notes, tasks, a calendar entry
  without guests…) goes ahead after the hold; B (leaves the server: email, messages, web forms, invitations,
  publications, connectors' actions, anything unknown) waits for a touch, and Talia's card shows one button per answer
  (*Approve #N*, *Refuse*); C (commands, scripts, installs, saved sign-ins, billing, a connector's payment or
  declaration) is never approved by voice. « Non » works for all. The read-back says which answer the request takes.
- Settings → Documents → *Stricter rules for a « yes » said aloud* (`TALIXIO_VOICE_CLASSES`, « mail_send = C »): the
  stricter of the default and the setting wins, so the voice can be narrowed, never widened.
- « oui, mais … » to a request read back sets it aside (status `revised`, nothing runs) and the model is told to
  prepare it again with the change and say the change back: the new request is read back in turn.
- Tests: `tests/more/talia_classes.php` (replays the spoken « oui » to an email and to a command), `tests/browser/talia1116.mjs`
  (the confirm card).

## 1.117.0 (2026-12-17)

Messages said aloud are labelled in the chat (task J1-7).

- A message carrying the spoken mark « 🎤 » (Talia, a voice note's transcript) shows a *Said aloud* label in place of
  the mark; the answers to it, *Answered aloud* (`meta.spoken`, set by the agent and by Talia's fast paths: « stop »,
  « statut ? », « lis-moi la demande », a spoken « oui » with nothing read back). Copying or editing it drops the mark:
  edited, a message is typed.
- Tests: `tests/more/talia_screen.php` (the mark on the answer), `tests/browser/talia1116.mjs` (the labels in the chat).

## 1.116.0 (2026-12-17)

« Stop » cuts what was just approved; the mode trajet (task J1-6; PRD R184, R249, R250 as decided: stop cuts what was
just approved).

- A « oui » said aloud (Talia, a voice note) no longer runs the action at once: it is held 10 seconds
  (`Approvals::HOLD`, status `held`) and the answer says how to cancel it. The worker lets it go ahead when the time is
  up, and so does the app's next look at the approvals when no worker runs. A « oui » by button or typed runs at once.
- « stop », « arrête », « annule » said aloud, or Talia's **Stop** button (`POST /api/talia/stop`), cancel what this
  channel approved and is still held (status `stopped`, noted in the chat), and stop the answer being written. Past
  the hold, Talia says honestly that it already went ahead. A typed « stop » is an ordinary message. On the Talia
  screen, while something is held, Talia waits for « stop » and listens again (hands-free).
- Mode trajet: « je conduis » (or *Driving*) hides the cards and sends `drive: true`; the model is then told nothing
  is shown (`Agent::DRIVE_STYLE`). « je suis arrivé » ends it and asks what waits.
- `GET /api/approvals` also lists what is held (`held`).
- Tests: `tests/more/talia_stop.php`, `tests/browser/talia1116.mjs`; `tests/more/spoken_yes.php` now expects the hold.
## 1.115.1 (2026-12-17)

An agent's report that draws its chart in JavaScript shows it (the prd-007 burndown showed an empty chart).

- An HTML page kept under **Agents** (what a coding agent sends with `agent-hook.sh send`) runs its own inline scripts:
  opened from the session's thread, in the library's viewer or through a share link. Every other HTML page (a saved web
  page, an email, a download) still shows without them.
- They run in a sandbox of their own origin (never `allow-same-origin`), with `default-src 'none'` (no connection, nothing
  loaded from outside) and no forms: the page reads nothing of the assistant and sends nothing. Scripts it would load
  from elsewhere (a CDN) stay blocked.
- The library viewer frames such a page from the server (`/api/files/N/view`), since a srcdoc frame keeps the app's own
  policy, which blocks inline scripts; `/api/files/N/preview` answers `scripted: true` for it.
- **Help pages, in both languages:** Pilotage (Files from your agents).
- Tested: PHP, `tests/more/agent_files.php` (fails before this change): the agent's page served with its scripts, its
  own origin, no network and no forms; its own policy first in its head; the viewer told to frame it; another HTML page
  with its scripts still off. By hand in Chromium: the chart drawn when opened in a tab and in the library viewer.

## 1.115.0 (2026-12-17)

The Talia screen: speak, hear a short answer, hands-free (tasks J1-1 and J1-2).

- More → **Talia** (Assistant → Talia in the sidebar) becomes the voice screen; the 1.114.0 trial is its *Trial* option.
  The orb has six states (PRD R186): idle, listening, thinking, speaking, waiting for your answer (a request was just
  read back), error; four short sounds (listening, thinking, waiting, error), which *Sounds* turns off.
- *Hands-free* (default): the recording stops after 1.3 s of silence once you have spoken (30 s at most, 8 s if nothing
  is said), and Talia listens again when it waits for your « oui » or « non ». **Stop** silences it and drops the
  recording. The words heard and the words said show as subtitles; the whole answer stays as a card.
- Words said aloud are answered to be heard: the model is told to start with one to three short plain sentences, then
  put the details after a « --- » line (shown, not read), and never to end with an offer (`Agent::SPOKEN_STYLE`).
- Tests: `tests/more/talia_screen.php`; `tests/browser/talia1115.mjs` runs the screen on a phone with a fake microphone
  and voice (the states in order, the spoken part, waiting then listening again, Stop).

## 1.114.0 (2026-12-17)

Talia's voice trial, to measure on the phone (task J0-2).

- More → **Talia (voice trial)**: an orb to tap, speak, tap again. The recording is transcribed by the space's
  transcriber and by a second one when set up (whisper.cpp on this server, else Gemini), each timed
  (`POST /api/talia/trial`); then sent to the assistant as spoken (`voice: true`) and its answer read aloud by the
  phone's own voice (speechSynthesis), timed too. A table keeps the measures while the page is open.
- Each transcription goes through the space's rules and the outside-request control: in a Confidential space the
  European provider hears it and Gemini is refused, shown as that service's error. The recording is not kept.
- `Transcriber` takes another setup than the space's (the second transcriber).
- Tests: `tests/more/talia_trial.php`; the page is in the accessibility pass (`tests/browser/a11y.mjs`).

## 1.113.0 (2026-12-16)

« Read me the request » and « what's waiting? », said or typed (Talia, task J1-4, server side).

- « lis-moi la demande » (« read me the request ») reads back the oldest request this channel may answer, in its own
  words, from the server and never from the model, and says how many follow: a spoken « oui » or « non » then answers
  it within 30 seconds (1.110.0). A voice note on Telegram or Signal can approve that way now; there, a request from a
  space above Internal is only named by its number, and not read back.
- « qu'est-ce qui m'attend ? » (« what's waiting? ») counts the requests to approve, the agent sessions that need you and
  the unread notifications, in one sentence. Both without the model.
- Tests: `tests/more/talia_waiting.php`.

## 1.112.0 (2026-12-16)

Your proper names for transcription (Talia, task J0-4).

- Settings → Documents → *Names for transcription*: « Talia = Thalia, Tahlia; Talixio; Dolibarr » (at most 100 names).
  After « = », how a name gets misheard: replaced by the name, as whole words in any case, after every transcription
  (voice notes, dictation, meetings, Talia).
- The names go to the service as hints: in Gemini's instructions, OpenAI's `prompt`, Mistral's `context_bias`,
  whisper.cpp's `--prompt`. The other European providers get none (support not known). A service that refuses them
  (4xx other than 401, 413, 429) is asked once more without them.
- Tests: in `tests/more/misc.php` (Transcriber).

## 1.111.0 (2026-12-16)

« Status? » answers project by project, with how old each state is (Talia, task J1-5).

- « statut ? », « status », « statut talixio-backup » (typed or said) answer at once from the agent board, without the
  model: one sentence per project (the last part of the session's folder, Windows paths too; the sessions of several
  machines in one), the ones waiting for you first, then the newest; each with its state (waits for you, with its
  questions; working; quiet), how long ago, « old news » past a day, and its active goal. At most five, the rest counted.
- Only states, counts and times: no agent's words, which are untrusted and would be read aloud. A name that is no
  project on the board goes to the model as before. Not from e-mail or unattended runs.
- `GET /api/agents/projects` gives the same list and the words to say, for Talia's screen.
- Tests: `tests/more/talia_status.php`.

## 1.110.0 (2026-12-16)

A « yes » said aloud approves only the request read back to you (Talia, task J0-1).

- A message marked as spoken (a voice note's transcript, or `voice: true` on `POST /api/chat`, which Talia will send)
  answers an approval only if that request was read back on the same channel in the last 30 seconds
  (`POST /api/approvals/N/read`, which returns the words to say). Whatever number is said, nothing else is approved: not
  the only request waiting, nor a routine's. Before, a spoken « oui » said to something else approved it.
- A spoken « yes » with nothing read back gets a fixed answer and never reaches the model. Reading back is the client's
  job only: no tool does it, so a page the model reads cannot have a request read back unheard.
- Typed « yes » and « yes 12 » work as before.
- Tests: `tests/more/spoken_yes.php` replays the attack (a routine's request, then the web app with `voice: true`).

## 1.109.1 (2026-12-16)

The plan for Talia (the voice mode) and Fleet, in the repository.

- `docs/design/talia/`: the traced PRD page, its matrix, the task list and dates, both review passes and the animated
  voice scenes. Client names and internal addresses are replaced (the repository is public).
- `docs/ROADMAP.md` gets the area, in milestone order.

## 1.109.0 (2026-12-16)

How much of your Claude plan is used, on the agent board.

- `agent-hook.sh status` is a status line for Claude Code: it prints « Max 23% (5h) 41% (week) » and sends the plan's
  usage (`rate_limits` of the status line's data, Pro/Max plans) to `POST /api/agents/usage`, with the machine's token,
  at most every 5 minutes or when a whole percentage moves. You add the line to `~/.claude/settings.json` yourself
  (Pilotage → Agents → Connect a machine shows it); the installer does not touch your status line.
- The board shows the latest reading next to its count, with the share of the week gone; the assistant reads it with
  `agents_list`. When the week is used more than 5 points faster than it passes, one notification for that week.
- The readings are kept (the last 5,000), to measure later what a closed point costs.
- Tests: `tests/more/agent_usage.php` runs the script for real against a server.

## 1.108.0 (2026-12-13)

Sign in with your fingerprint or face: passkeys (step B of the sign-in proposal).

- After a password sign-in, a phone or computer that can check a fingerprint or a face is offered, once, a passkey
  (WebAuthn). Next time the sign-in page shows « Sign in with a passkey » first. It stands for the password and the
  authenticator code: the person's check (fingerprint, face, the device's PIN) is required.
- Settings → Security → Passkeys lists them (device, last use) and deletes them; the devices list says « signed in with
  a passkey ». The password still works; changing it deletes every passkey (a stolen session cannot leave one behind).
- Checked on the server, no library: ES256 and RS256 signatures, the challenge (one use, 2 minutes), the page's address,
  the RP ID, the person present and verified, the counter of keys that count. Each passkey works only at the address it
  was made on, whatever Host a request names. Wrong answers lock the address like wrong passwords.
- Passkeys need the app at its name over HTTPS (browsers refuse an IP address).
- Tests: `tests/more/passkeys.php` plays a software authenticator and the attacks (replay, phishing page, forged Host,
  another RP ID, no fingerprint check, another key, a copied key, a key made before a password change, a create answer
  used to sign in); `tests/browser/passkeys1108.mjs` with Chrome's virtual authenticator on a phone.

## 1.107.0 (2026-12-13)

A new version written by the assistant shows by itself in the open file, in the text editor and in the Word, Excel or
PowerPoint editor (Collabora), wherever the command was approved, without losing what you typed.

- The presence beat says when the file's last version came from the assistant (or a routine); the reader then opens
  it again by itself, on the same tab, with « The assistant saved a new version of this file ». Approving in the chat
  or in To handle beats at once.
- Something typed and unsaved is never thrown away: the new version waits, the reader says so with **Reload**; in the
  text editor **Save** merges both, as before.
- Collabora is now told the page's address (`PostMessageOrigin` in CheckFileInfo); the page answers
  `Host_PostmessageReady` and follows `Doc_ModifiedStatus` to know whether the document has unsaved changes.
- Tests: the WOPI answer names the page; presence tells the assistant's version apart; in the browser, with the fake
  Collabora and the text editor, the version opens by itself when nothing is unsaved, waits otherwise, and only once.

## 1.106.1 (2026-12-13)

The assistant beside an open file now really changes it when its command waits for an approval (reported by a user: an
Excel file asked for a repayment table stayed as it was, even reloaded).

- The command ran once approved and changed the file's copy in its sandbox, but nothing wrote it back: after an approval
  the model does not take over again to save it. `shell_run` takes `version_of`: the file is copied in, and when the
  command succeeds and changed that copy, the copy becomes a new version of the file. The approval says so.
- No new version when the command failed or left the copy as it was; never a level down (what read a Confidential file
  is not written into a plainer one).
- The chat's note on the file being edited points the model to it.

## 1.106.0 (2026-12-13)

Full screen gives the screen to the document, for every type of file, on a computer and on a phone (reported by a
user: on a phone the document had about a third of the screen).

- In full screen the action buttons, the path, *Masked data* and the versions wait outside it; one thin bar stays on
  top with the name, the assistant, *Exit full screen* and the close button, as the Collabora editor got in 1.103.0.
- On a phone the file tabs and the bottom status bar go too, and the margins around the document shrink: an HTML file
  or a Markdown file, read or edited, now gets about 85 % of the screen height instead of about 60 %.
- The editor's own *Full screen* button now says *Exit full screen* for a file opened while already in full screen.

## 1.105.0 (2026-12-13)

The assistant beside an open file asks its approvals there, and changes the file you are editing instead of making a
new one.

- An approval asked while it answers (a command, a file to save…) shows in the panel under its answer, with Approve and
  Reject, so the file stays open (reported by a user, who had to leave the file for the chat). The chat and *To handle*
  still show it; deciding in one place is enough.
- Asked beside a file, the model is told that this file is open in the editor and that a change goes into it.
  `shell_save` takes a `file_id`: what was made in the sandbox becomes a new version of that library file (same
  extension only, the previous content kept in its versions, never a level down). Before, an Excel request beside a
  workbook made a new workbook in /Inbox.
- When the assistant writes a new version of the open file, the reader shows it at once.

## 1.104.0 (2026-12-13)

In the PDF reader, comments can be edited and annotations deleted straight from the Comments panel.

- A pencil beside each comment of a thread edits it in place (Save or Ctrl+Enter, Esc cancels); it keeps its place and
  is marked « edited ». The server takes the new text only through the comment's own annotation
  (`POST api/files/<id>/annotations/<aid>/comments/<cid>`).
- The Comments panel has a bin beside each annotation (on hover, always on touch screens): a second click deletes it
  with its comments. Until now, deleting meant opening the annotation's thread first.
- The FAQ explains highlighted text that shows as strange characters: the PDF's font gives no readable text.

## 1.103.0 (2026-12-13)

Full screen on a Word, Excel or PowerPoint file being edited with Collabora gives the editor the whole screen.

- Until now the file's header, its tabs and the status bar stayed around the editor, which kept only about two thirds
  of the height (reported by a user). They now give way to Collabora's own bars; only a thin bar stays on top, with the
  notice about versions and **Exit full screen**, since Esc pressed in the editor stays in its frame.
- Other files keep the full screen they had. A browser check measures the editor at 90 % of the window or more.

## 1.102.5 (2026-12-13)

Behind another proxy (`install-stack.sh --behind-proxy`), Collabora still said « WOPI host not authorised ».

- 1.102.4 sent Collabora to the assistant's public address in that case, through the proxy in front. From the server
  itself that address may not answer at all (seen: port 443 refused). The domain is now Caddy's name on the network
  they share in every mode, and behind a proxy each assistant gives Collabora its address on Caddy's plain-HTTP site
  (`TALIXIO_COLLABORA_WOPI_URL`, `http://<domain>/<name>`), which Collabora accepts (`aliasgroup1`). The browser
  still opens everything on the public HTTPS address. `install-stack.sh` removes the `CADDY_DOMAIN_ALIAS` 1.102.4 wrote.
- Left for later: subdomain mode behind a proxy (`<name>.<domain>` has no name on Caddy yet).
- Tests: `tests/more/collabora.php` (the WOPI address taken from `TALIXIO_COLLABORA_WOPI_URL`, given behind a proxy in
  path mode only, the stack's names).

## 1.102.4 (2026-12-13)

With Collabora in the Docker stack, a document stayed on « Connecting… » then said « WOPI host not authorised ».

- Collabora reads and saves the file at the assistant's own address (`https://<domain>/<name>/wopi/…`). It reached
  that address through the host (`host-gateway`), and a host firewall that drops traffic from containers to the host
  left it without an answer (33 to 41 s, then the message). On their shared network the domain is now an alias of
  Caddy, so Collabora reaches it directly, without going through the host. Behind `--behind-proxy` the domain stays the
  other proxy's public name.
- Left for later: in subdomain mode (`<name>.<domain>`), Collabora still reaches the assistants by their public name.
- Test: `tests/more/collabora.php` checks the stack's network names.

## 1.102.3 (2026-12-13)

With Collabora running in the Docker stack, the Edit tab showed a blocked frame instead of the editor.

- The assistants read Collabora's discovery at `http://talixio-caddy:9980`, and Collabora (told that HTTPS ends in
  front of it) lists its addresses as `https://talixio-caddy:9980/…`. Talixio gives those back on the public address
  only when they start with the address it asked, scheme included, so it kept the internal one, and the browser was
  sent to `talixio-caddy`, which the page's rules refuse. The host and port now decide, not the scheme.
- The discovery already kept (up to an hour) is read again at once after the update.
- Test: `tests/more/collabora.php` (an https address on the internal host is given back on the public one).

## 1.102.2 (2026-12-13)

Collabora never answered in the Docker stack (`install-stack.sh --with-collabora`), so Word, Excel and PowerPoint files
had no Edit tab.

- Docker's default seccomp profile refuses the user namespaces Collabora builds its document jails with, so it falls
  back to its `coolforkit-caps` helper, which needs to raise its capabilities as it starts. The stack ran Collabora
  with `no-new-privileges`, which forbids that: the helper never started and Collabora waited for it forever
  ("Waiting for a new child" in its log), answering nothing, not even the list of what it edits. The option is gone
  from the Collabora service only; the assistants keep it. Running Collabora with its own seccomp profile, so that
  the option can come back, is in the backlog.
- Test: `tests/more/collabora.php` checks the Collabora service may start its jail helper.

## 1.102.1 (2026-12-12)

A Collabora set up but not answering made Word files slow to open, with no Edit tab and no reason (reported by a user).

- Each opening of a Word, Excel or PowerPoint file read Collabora's discovery first, waiting up to 10 seconds, and a
  failure was kept one minute only: most openings waited. The wait is now 4 seconds and a failure is kept 5 minutes
  (a new address in Settings asks again at once).
- The reader says when the document editor does not answer, with the address asked and the error, instead of an Edit
  tab that is simply missing. The FAQ (Editing documents with Collabora) gives the checks to run on the Docker stack.
- Tests: `tests/more/collabora_down.php` (a Collabora that takes the connection and never answers: the opening took
  10.5 s before), and a check in the browser suite `office196`.

## 1.102.0 (2026-12-12)

Step A of the sign-in proposal (`docs/design/connexion.md`): a phone paired by QR code, and the list of devices.

- **Devices** (Settings → Security, also under Privacy → Sign-in and permissions): each sign-in is a device, named after
  its browser and system, with how it came in (the password, a pairing, a linked assistant's ticket) and its last
  activity. *Sign out* on a line signs that device out: it is refused at its next request. *Sign out the other devices*
  does it for all but this one. Signing out takes the device off the list; changing the password leaves only this one.
  Sessions from before are kept, and listed from their next request.
- **Connect a phone**: a signed-in device shows a QR code holding a one-time code, valid 2 minutes, kept on the server
  as its hash. The phone opens it and taps *Connect this device*: signed in without the password or the authenticator
  code (it inherits the trust of the device that showed the code), then offered to install the app. The code travels
  after a `#` (no server log, no Referer) and is taken off the address at once. The computer sees which phone came in.
  A code is refused once used, once expired, after a password change, or when the device that showed it was signed
  out. Wrong codes count like wrong passwords (the address is locked after 5).
- Tests: `tests/more/devices.php` (25 checks) and the browser suite `devices1102` (8 checks).

## 1.101.0 (2026-12-12)

The new logo: the bubble (piste A of the icon study, chosen by Frédéric).

- **A speech bubble with a T carved in it**, on the same teal square, replaces the « T. » (a T and a mint dot). It is the
  same drawing everywhere: the installed app's icons (192, 512, maskable 192 and 512, Apple), the favicon, the
  notification badge, the sprite the sign-in and the answers use, and the mark at the top of the menu and in an empty
  chat, which was a teal square with a dot drawn in CSS, unlike the icon. Drawn again by hand at 32 and 16 px.
- The PNGs are rendered from the SVGs; the socle's logo folder (icons, favicons, lockups, variants, the control sheet)
  is the reference and carries the bubble too. The manifest is unchanged.
- An app already installed may keep the old icon until the phone refreshes it.
- FAQ (The interface), in English and French.
- Tests: `tests/more/brand_bubble.php` (the bubble in icon.svg, the sprite at three sizes, the menu's and the empty
  chat's mark, no « T. » left in the logo folder); `tests/more/ui_apps.php` still checks that the app's PNGs are the
  socle's.

## 1.100.0 (2026-12-12)

One sign-in for all of a person's assistants (step C of `docs/design/connexion.md`).

- **The password on one assistant signs in to all its linked ones.** The sign-in answer carries a ticket for each
  linked assistant (the same one-use, one-minute tickets as the switcher), which the page presents in the background
  (`/sso?bg=1`: a session, no page). Only the password gives them: a session opened by a ticket hands out none. Between
  two different domains the browser does not keep a cookie set this way; the switcher still works there.
- **Signed out of one, come in through another.** The sign-in page lists the linked assistants this device knows
  (kept while signed in) under *Signed in to another of your assistants? Come in through it*. The button opens that
  one with `?go=<this one>`; signed in there, it sends a ticket back. A `go` toward an assistant that is not linked
  does nothing.
- **The server's root is a portal** (path mode): the assistants this device opened, the last first, read from the
  browser only (`talixio.visited`), written as text, and only addresses of the site. A new device, or subdomain mode,
  still says *Open the address you were given*, now with status 200.
- Not tried on a real phone.
- FAQ (Several people on one server), in English and French.
- Tests: `tests/more/signin_all.php` (tickets on a password sign-in only, the background session, one use, the portal
  in the Caddyfile with nothing Caddy reads as a placeholder), `tests/browser/signin1100.mjs` (two linked assistants
  under one address: the password on one opens the other; the root lists both; signed out of one, in through the other).

## 1.99.2 (2026-12-12)

Signing in from the app installed on a phone.

- **The sign-in is kept when the app is opened from the home screen.** The session cookie was `SameSite=Strict`: a
  launch from the home screen or from another app is a navigation some browsers do not count as coming from the site
  itself (Firefox for Android does this), so the cookie was not sent. The app then showed the sign-in at every launch,
  and after « Sign in » the next request could come back signed out: the sign-in showed again, as if nothing happened.
  The cookie is now `Lax`. What Strict also stopped, a request to the API sent from another site or from an assistant
  on a neighbouring subdomain, is refused by the browser's `Sec-Fetch-Site` header (403).
- **When the window still does not keep the sign-in**, the sign-in page now says so (the password is right; open the
  address in the browser, sign in, install the app again), and the button stays disabled while it signs in.
- Not tried on a real phone: the cause is inferred from the code and from reports on Firefox for Android, not seen on
  the person's phone.
- FAQ (Troubleshooting), in English and French.
- Tests: `tests/more/signin_app.php` (the cookie's attribute; a cross-site or same-site API request refused, cookie or
  not; the app's own requests and a typed address let through), `tests/browser/signin1992.mjs`.

## 1.99.1 (2026-12-12)

Fixes from the functional, interface and code review of the file explorer.

- **Collabora:** a read-only window can no longer see or release the document's lock; a document erased from the trash
  takes its Collabora links and lock with it, and a link no longer opens another file that got the same number later.
  A failed save from Collabora answers an error rather than leaving a temporary file behind.
- **Erasing a file** from the trash also takes it out of favourites, recent files and « also open on ».
- **Notes:** two saves of the same note at the same moment are checked one after the other, so the second one cannot
  overwrite the first unseen.
- **PDF:** annotations saved from a window opened before another window saved its own are refused, with a message to
  open the PDF again, rather than replacing them.
- **Copy of a FAQ page:** it lands in /Documents (the FAQ folder is read only).
- **Reader:** a merge keeps Windows line endings and what was typed while the other version was loading; text typed
  during a save stays marked unsaved; reopening the open file keeps its draft; Esc in the merge window no longer closes
  the file; a slow file no longer replaces the one opened after it; restoring a version drops the draft first; in dark
  mode, a file being loaded no longer flashes white; the assistant beside a file keeps a half-typed question only for
  that file; closing a Collabora document removes its frame.
- Tests: `tests/more/collabora.php`, `tests/more/pdf_save.php`, `tests/more/coedit.php`, `tests/browser/coedit199.mjs`.

## 1.99.0 (2026-12-12)

The file explorer, eighth and last delivery: the same file open in several windows and devices.

- **Who else has the file open.** Under the file's name, the reader says where else it is open (« Also open on Firefox
  on Linux ») and whether it is being changed there. Each window says so every 20 seconds and when it closes the file
  (`POST /api/files/<id>/presence`, `src/Presence.php`); a window not heard from for a minute is gone.
- **Changed elsewhere.** The reader also says when the file changed since it was opened: saved from another window,
  changed by the assistant, in Collabora or through a share. Without unsaved changes, **Reload** shows the new version.
- **No save over another one.** A note, a text or a table is saved with the version it was opened at; when the file is
  no longer that version, the server refuses the save (409) and the browser merges both versions, line by line, from
  the text the edit started from (`docdiff.js`, `merge3`). Changes in different places are all kept and put in the
  editor, to check and save; where both changed the same lines, the person chooses which version wins there.
- **Collabora:** each window opens the document under its device's name (« You (Firefox on Linux) ») with an id of its
  own, so windows editing the same document together are told apart.
- FAQ (Library, « The same file in several windows or devices », and the Collabora section), in English and French.
- Tests: `tests/more/coedit.php` (versions and the refused save, presence, a window gone or silent, names cleaned),
  `tests/more/collabora.php` (the device's name) and `tests/browser/coedit199.mjs` (two windows: presence, Reload, a
  merge without a question, a choice where both changed the same line, Markdown in the visual editor).

## 1.98.0 (2026-12-12)

The file explorer, seventh delivery: the assistant changes the open document, change by change.

- **« Change » in the assistant beside a file.** In a note, a text or a table you can edit, write what to change and
  press **Change** (or Ctrl+Enter): the assistant reads the file as it is in the editor (unsaved changes included) and
  gives it back changed. Its changes are listed one by one, with their line, the removed and added lines and the words
  that differ marked; each is accepted or refused, then applied (**Accept all**, **Refuse all** too). The accepted
  changes go into the editor and are saved as usual, the previous version kept. A proposal made on a text you changed
  since is not applied.
- The model call (`POST /api/files/<id>/propose`, `src/DocEdit.php`) writes nothing: it uses the space's model, the
  budget and the masking like any other, without tools, and is not kept in the conversation; its usage is counted as
  « document ». The level of the file's folder counts, as for an attachment.
- The difference is computed in the browser (`web/public/docdiff.js`, loaded the first time). The Markdown editor, the
  table and the plain-text editor take a whole new text (`replace`), kept as given.
- FAQ (Library, « Let the assistant change the file »), in English and French.
- Tests: `tests/more/docedit.php` (the call, masking, the folder's level, the usage, what is refused, the route) and
  `tests/browser/docedit198.mjs` (two changes, one accepted; a stale proposal; a table; a plain text; a refusal shown).

## 1.97.0 (2026-12-12)

The file explorer, sixth delivery: new Word, Excel and PowerPoint files, and a security pass on the editor's access.

- **New Word, Excel or PowerPoint** in the « New » dialog when Collabora Online is set up: a blank file (from
  `src/templates/office/`, written by LibreOffice with no author nor date) is made in the folder, under a free name,
  and opens in the editor in full screen. Route `POST /api/files/office-new`; the status says whether Collabora is set
  up (`office`).
- **Security fix: the level of the file's folder now counts.** In 1.96.0, a file of a confidential or secret space's
  folder, opened from General, could be sent to a Collabora elsewhere than this server: only the level of the space it
  was opened from was checked. Opening it and reading it (GetFile) now take the stricter of the two, as transcription
  does.
- **Locks, as WOPI asks**: a save without the editor's lock over a file that has content is refused (409); a lock left
  by an editor that stopped expires after 30 minutes.
- Checked by tests: what the editor saves is masked again when it is read; a file put in the trash can no longer be
  read nor saved with its token; a token is only read from `access_token`, never from a header.
- **The Docker option is now `install-stack.sh --with-collabora`** (profile `collabora`, `WITH_COLLABORA`,
  `TALIXIO_COLLABORA`), since `install.sh --with-office` already means LibreOffice; a `.env` written by 1.96.0 is
  carried over.
- **Install guide**: a new FAQ page, *Administration / Editing documents with Collabora* (Docker, a single server
  with its Caddy or nginx, a Collabora elsewhere), in English and French.
- Tests: `tests/more/collabora.php` (new files, locks, masking, the folder's level, the trash) and
  `tests/browser/office196.mjs` (« New » then the editor).

## 1.96.0 (2026-12-12)

The file explorer, fifth delivery: Word, Excel and PowerPoint files are edited in the app with Collabora Online.

- **Collabora Online**, optional: on a Docker server `install-stack.sh --with-office` adds the `collabora` service
  (profile `office`, image `collabora/code`, about 2 GB of memory, no port of its own). Caddy serves it under
  `https://<domain>/collabora` and gives the assistants a door to its discovery only (`http://talixio-caddy:9980`);
  each assistant gets `TALIXIO_COLLABORA_URL` and `TALIXIO_COLLABORA_INTERNAL_URL`. Elsewhere, set its address in
  Settings → Documents. The name `collabora` is reserved for assistants.
- The app reads Collabora's **discovery** (which extensions it opens, kept an hour; addresses that are not http(s) or
  odd extensions are left out) and opens a file through **WOPI**: `POST /api/files/{id}/office` gives the editor's
  address and a token that the browser posts to it in a form (never in an address). Collabora then calls
  `/wopi/files/{id}` with that token, without a session: CheckFileInfo, GetFile, PutFile and the locks (LOCK,
  GET_LOCK, REFRESH_LOCK, UNLOCK; save-as is not offered).
- **The token** is random, kept only as its hash, for one file, four hours, and to read only where the folder is read
  only. A missing, wrong, expired token or one for another file is refused (401); a save under another lock is refused
  (409), and so is one over a file changed since Collabora read it (409, code 1010).
- **Each save is a new version**: the earlier content kept in the versions, the new one read, indexed and masked again
  (through the same path as an upload). Saves are limited to 200 MB.
- **Confidentiality**: Collabora reads the whole file. The file is sent where this server reaches Collabora: the
  stack's own, on this server, is not an outside request; one elsewhere is checked like any outside request (purpose
  « Document editor (Collabora) »: the space's level, the Europe lock) and written in the journal, at opening and at
  each read. The page's Content-Security-Policy allows Collabora's address for the frame and the form only.
- **In the reader**, an office file Collabora opens starts on an **Edit** tab (**Document** in a read-only folder):
  the editor in a frame, Full screen, and the reader says how saving works once the document is on screen. If it
  cannot open, the tab says why, with **Show the preview**. When Collabora is not set up or does not answer, the
  reader is as before.
- Tests: `tests/more/collabora.php` (the discovery, the WOPI calls, the token's refusals, the locks, a save as a
  version found by search, a full round with a stand-in Collabora in `tests/fakes/collabora.php`, the level refusing a
  Collabora elsewhere and the journal, the stack) and the browser suite `tests/browser/office196.mjs`.

## 1.95.0 (2026-12-12)

The file explorer, fourth delivery: the pages of a PDF are organised in the reader and saved as a new version.

- **Pages** in the PDF reader's bar: a card per page, turned left or right, moved (buttons, or drag and drop), removed;
  the pages of another PDF added at the end, from the library (a picker that finds PDFs by name) or from this computer.
  Nothing changes until **Save as a new version**.
- The PDF is rebuilt in the browser with **pdf-lib 1.17.1** (vendored in `web/public/vendor/pdf-lib-1.17.1`, rebuilt by
  `web/vendor-src/pdf-lib/build.sh`; loaded only when a save starts) and sent to a new route,
  `POST /api/files/{id}/pdf-save`. The server checks that it is a PDF it can read and that the map of its pages matches
  it, then replaces the content: the earlier one is kept as a version, the new one is read, indexed and masked again.
- **The annotations follow their pages**: copied to the new content, on their new page, turned with it; those of a
  removed page stay on the earlier version (restoring it brings them back). Or, when asked, **written into the pages**
  (highlights, drawings, notes; each thread becomes a note of the PDF) and no longer carried. Resolved annotations are
  not written. A protected (encrypted) PDF is refused.
- Read-only readers have no Pages. On a phone the cards go two by two, every target 40 px.
- Tests: `tests/more/pdf_save.php` (the route, its refusals, the annotations carried and turned, the text read again and
  masked, written annotations, the same content again) and the browser suite `tests/browser/pdf195.mjs`.

## 1.94.0 (2026-12-12)

The file explorer, third delivery: PDF files open in a real reader, with annotations and comments.

- **A PDF reader** in the file's tab and in full screen (PDF.js 6.5.438, vendored in `web/public/vendor/pdfjs-6.5.438`
  and rebuilt by `web/vendor-src/pdfjs/build.sh`; loaded only when a PDF is opened): the pages drawn as they come into
  view, sharp on high-density screens, zoom (fit to width by default), page number, thumbnails, find in the document
  with the matching words marked and next / previous. A citation that names a page opens the reader there. If the
  reader cannot start, the page images shown before stay.
- **Annotations**: highlight a selection, a note pinned on the page, freehand drawing; five colours. They are kept
  beside the file (tables `annotations` and `annotation_comments`), never written into the PDF, and tied to the
  content of the version they were made on: a new version starts clean, and the list says how many stay on older
  ones. Merging a file into another (same name) carries them; deleting it for good removes them.
- **Comments**: a thread per annotation (comment, reply, delete a comment), resolve / reopen, and a panel listing the
  annotations page by page with their first comment, resolved ones hidden unless asked.
- Read-only for whoever's level only reads the file: writes go through the library's guard.
- API: `GET|POST /api/files/{id}/annotations`, `POST /api/annotations/{id}` (colour, resolved, data, page),
  `/api/annotations/{id}/delete`, `/api/annotations/{id}/comments`, `/api/annotations/{id}/comments/{cid}/delete`.
  On these routes a missing file or annotation answers 404 (`NotFound`).
- Tests: `tests/more/pdf_annotations.php`, `tests/browser/pdf.mjs`.

## 1.93.0 (2026-12-12)

The file explorer, second delivery: a fuller file menu, Ctrl+P, a New file dialog, the assistant beside an open file,
favourites and recent files in the tree.

- **A file's ⋯ menu** (and right click) adds *Edit*, *Full screen*, *Open in a new tab*, *Versions* (opens the file
  with its versions unfolded, or says there is none), *Add to / Remove from the favourites* and *Duplicate* (a copy in
  the same folder under a free name: `POST /api/files/{id}/copy`).
- **Favourites and recent files** sit at the top of the tree and are now kept on the server (`/api/library/favs`,
  `/api/library/recents`, `/api/library/opened`), so they follow you between devices. Folders pinned before on one
  device are moved to the server once. Files can be favourites too; the tree lists the last five files opened (the
  server keeps 20). A deleted file, or one your level does not show, drops out of both lists.
- **Ctrl/Cmd+P** opens a file by its name: the recent files first, then, as you type, the files whose name matches
  and those that contain the words (the quick, keyword search), and a last line that creates a file with the name
  typed. The command palette learnt groups that come from the server as one types.
- **New file** (＋ New, a folder's menu, the palette): a note, a CSV table, a text, or a note drafted by the assistant
  from what you ask (asked in the conversation of the space you are in); the file opens in full screen, ready to write.
- **The assistant beside a file** (the ✦ button of an open file): questions about the file as last saved, answered
  under them, with *Copy* and *Insert at the end* (notes and texts; the file then has unsaved changes). The exchange
  is a message of the space's conversation, the file attached.
- On a phone, a file attached to a message in the chat is a 40 px target, like the other buttons.
- Tests: `tests/more/explorer_lib.php` (favourites, recents, copy), `tests/browser/explorer193.mjs`.

## 1.92.0 (2026-12-12)

The file explorer, first delivery: tabs for open files and full screen for every file.

- **Tabs:** each opened file gets a tab above the library list and above the open file, next to a Library tab. A
  file being edited keeps its draft when you switch tabs (a dot marks it); the draft stays in this window's memory and
  is never written to the browser's storage or sent before you save. Closing a changed file from its tab needs a
  second click; the reader's ✕ and Esc keep a changed file's tab open. The list of tabs (ids and names only) comes
  back after a reload.
- **Full screen** for every file type: a button at the top right of an open file, or the F key (in the library, F
  opens the selected file). Tabs stay on top, a Markdown file shows its outline on the left, a status bar gives the
  type, the number of words and the confidentiality level; Ctrl/Cmd+S saves, Esc leaves full screen.
- **Preview pane:** a Full screen button next to Open and Download.
- Tests: `tests/browser/explorer.mjs`; `SUITES=smoke,explorer node tests/browser/run.mjs` runs only some suites.

## 1.91.1 (2026-12-12)

Three small hardenings left from 1.89.1's review: a lighter image, a space's colour, the first names' zip.

- **Docker image:** `docs/design` (mockups and screenshots, about 15 MB, 300+ files) stays out of it; the app reads
  only `docs/faq`. Checked in `tests/more/dockerignore.php`, with a check that no code reads `docs/design`.
- **A space's colour** goes into style attributes of the page. It was checked when saved, but a value stored before
  that check or another way left the server as it was, and one place in the page wrote it without escaping. Now only
  `#rrggbb` leaves `Spaces` (get, find, all), and the page escapes it everywhere. An edit that gives no colour keeps
  the space's own instead of drawing a new one. Test: `tests/more/space_color.php`.
- **The first names' zip** (stronger detection): the limit is now on what the CSV really unpacks to (read at most
  200 MB + 1 byte), not on the size its header announces. A lying header did not unpack a bomb before (PHP then reads
  only the announced size), but it gave a cut list without saying so; it is now refused. Test:
  `tests/more/pii_dict_zip.php`.

## 1.91.0 (2026-12-10)

Emails and privacy: what goes to a search-by-meaning service is masked, and the sorted emails' cards are removed in time.

- **Why:** the email sorting compares each new email with earlier ones by meaning. With that service outside the
  server (Mistral, OpenAI, Gemini, Voyage), the sender, subject and start of each email were sent in clear: only what
  went to the model was masked. And the cards the sorting keeps (sender, subject, start of the text) were never removed.
- **Masked:** every text sent to a search-by-meaning service outside this server goes through the same masking as the
  model (at the space's level; off when pseudonymisation is off): emails, documents, the search typed. A document
  stored masked and the same text in clear give the same text, so search keeps working. Ollama on this server still
  reads the real text.
- **Kept 90 days:** Settings → *Your mailbox* → *Keep sorted emails (days)* (0 = keep them). The daily clean-up removes
  older cards; your emails stay in your mailbox, and what the sorting learned from your corrections stays.
- **FAQ:** *Where my data goes* gains *Your emails* (what is read, kept and sent); *Masked personal data* names search
  by meaning. Both languages.
- **Tests:** `tests/more/mail_privacy.php` (a fake European embeddings service records what it receives).

## 1.90.1 (2026-12-10)

Gmail mailboxes: a clear message when Google refuses the password, and the right SMTP server by default.

- **Why:** signing in a Gmail mailbox with the Google account password failed with Google's raw
  "IMAP LOGIN failed: NO [ALERT] Application-specific password required" and no hint of what to do; and with the
  SMTP host left empty, sending went to imap.gmail.com.
- **The message:** that refusal, from IMAP or SMTP, now reads "Gmail asks for an app password, not your Google
  password…" with the steps (2-Step Verification, myaccount.google.com/apppasswords, the 16 letters), in French too.
- **SMTP by default:** an empty SMTP host next to imap.gmail.com (or imap.googlemail.com) becomes smtp.gmail.com;
  other providers keep the IMAP host, and a host you typed is kept.
- **Settings:** the hints name Gmail's servers, the full address as user, and the app password.
- **FAQ:** *Gmail mailboxes* in *Channels and notifications*, both languages.
- **Tests:** `tests/more/gmail.php` (the fake IMAP and SMTP servers answer as Gmail does to a Google password).

## 1.90.0 (2026-12-09)

CSV files shown and edited as a table, in the spirit of Smooth CSV.

- **Why:** a `.csv` opened as a static HTML table (2,000 rows at most) and was edited as raw text in a box: hard to
  read, easy to break (one separator too many and a column shifts).
- **The table** (`web/public/csv.js`, loaded the first time a CSV file opens): the separator found (comma, semicolon,
  tab, pipe; a list to change it), quotes and line breaks inside quotes understood, the header row (a box to say
  whether the first line is one), column letters, row numbers, numbers aligned right, widths from the content and
  resizable. Only the rows on screen are drawn, so a 2 MB file scrolls smoothly.
- **Editing as in a spreadsheet:** type on a cell, double-click, Enter or F2; Enter keeps and goes down, Tab right,
  Escape cancels, Alt+Enter a line break; arrows (Shift to select, Ctrl to the edge), Page Up/Down, Home/End;
  Delete empties; Ctrl+C / X / V as tab-separated text, so blocks go to and from Excel, LibreOffice or Sheets (rows
  added as needed); Ctrl+Z / Ctrl+Y and Undo / Redo buttons.
- **Rows and columns:** + Row, + Column, Delete row; a menu on each column letter sorts by it (numbers as numbers,
  French or English style, empty cells last), inserts a column left or right, or deletes it. *Filter rows…* keeps
  the rows that match (case and accents ignored), the footer counts them.
- **Text** shows the file as it will be saved, to edit by hand, and back.
- **Written back as it was:** its separator, line ends (CRLF kept), BOM, final line break and quoting (quoted
  everywhere stays so); a file opened and saved unchanged keeps its bytes. Read-only folders and files over 2 MB
  show the table to browse, sort and filter, not to change.
- **Fix:** a text file over 200,000 characters (and under 2 MB) opened for editing came cut at 200,000 characters,
  and saving it lost the rest. The source now comes whole (`Web::fileText`).
- Tests: `tests/browser/csv.mjs` (new suite), `tests/more/web2.php` (the whole source). FAQ: *Library → CSV files
  (tables)*, in English and French.

## 1.89.1 (2026-12-09)

Going back to the previous version without losing or hiding data, before 1.89.0 goes to main.

- **Why:**
  - *Back to the previous version* changes the code, not the data, and nothing kept the database as it was before an
    update's code changed it.
  - 1.89.0 gave the pii state 0 a new meaning (real text, masked as it is) and stores summaries and message meta
    masked. Older code marks texts to redo with 0, and its switch-off restores a message's content but not its meta or
    the summaries. After going back, then forward again (or upgrading while a redo pass was pending), such a text was
    masked as real: its markers were kept as written for good, shown as `<PERSON_1>` instead of the name.
- **What changed:**
  - Before another version's code changes the database, a consistent copy goes to
    `backups/talixio-before-update-<date>.db` in the data folder (the last two kept, private; none when the disk is
    short, with a line in the log; not for a new database). `Store::copyBeforeUpdate`.
  - With each schema update, a text still at pii 0 that holds a marker of a known value (a document, a message or its
    meta, a summary) goes to 2, masked to redo: the pass restores it before masking it again. `Store::piiRedoLeftReal`.
  - The test screenshots in `.ev-d6/` are no longer in the repository (a browser flow writes them on each run);
    `.ev-*/` and `.logs*/` are ignored.
- **Tests:** `tests/more/upgrade_safety.php` (a database written by another version: copied before the change, its
  meta, summary and "to redo" rows redone, a real text with an unknown marker left real, no second copy, the real values
  back after the pass; 7 of its 9 checks failed before).
- **FAQ:** *Updating* / *Mettre à jour*: going back to the previous version and the data.

## 1.89.0 (2026-12-07)

Every open security item of the ROADMAP review (P1 to P3) and the privacy ones, except the masking of pictures and
scanned pages (it needs OCR), done in six parts. The Europe lock now refuses unknown addresses by default, and the
retention durations are settings.

**Approvals and deletions (S1)**

- **Why:**
  - A saved script changed since you approved it, run from a Confidential space with the sandbox's internet (or after
    reading content written by others), asked twice: once for the run, then again for its code, a second request that
    held the web request while it waited and so could not be answered. A script saved after reading such content was
    asked twice the same way.
  - An approval did not always hold what it ran: `shell_run`'s request kept the first 3,000 characters of the command,
    `script_save`'s only the script's name, and a changed script's run only its command. Two commands alike in their first
    3,000 characters, or two codes saved under one name, gave one request, and approving it ran or saved both.
  - An objective allowed to delete judged its paths as written: `rm -rf out/` with `out` a link in the project to a
    folder outside it was "inside the project".
- **What changed:**
  - `script_run`, when the script changed since you approved it in "ask" mode, carries the script's code in its request
    (the Confidential gate says *changed since you approved it: its code is in the details*). Approving it approves that
    code and runs it, without a second request; a code changed before you answer is not run, and the run says so.
    `script_save` approved after content written by others saves without a second request.
  - The inline requests hold the whole command (`shell_run`) or code (`script_save`, a changed script's run); the
    summary still shows the start and says *… more characters: see the details*.
  - `agent-hook.sh` sends, with a Bash permission request, each word of the command and the path it reaches on the
    machine, links and `..` followed (`talixio_paths`, `.` for the session's folder). An objective allows a deletion only
    when every path is inside the project both as written and as it really is; a word the hook did not resolve, or an
    event without those paths (a hook installed before), is a deletion it does not allow by itself (refused, or sent to
    you with *Ask me*). Run the install command again on the machine.
  - The FAQ (both languages): approvals in *Channels and notifications*, the objective's deletions in *Pilotage*.
- **Tested:**
  - A new test file, `tests/more/sec_s1.php`: an approved `script_run` (Confidential gate, and after content written by
    others) and `script_save` run once with no new request; the code an approval was for, and not a newer one or one the
    model sent; the whole command and code in the inline requests, two long commands two requests; the real
    `agent-hook.sh` (a stand-in curl keeps what it posts) and the board on a project with links out of it: deletions
    through them refused (`out/`, `out/keep.txt`, `abs/*`, `out/../outside/keep.txt`, `truncate` through the link),
    deletions inside allowed, also from a subfolder and in a project opened through a link, and none allowed without
    the paths. 14 of its checks failed before the change.
  - `tests/more/assess_d.php` (G5): its permission requests now carry the paths, as the hook sends them on a machine
    without links; what it checks is unchanged.
  - Both suites pass.
- **Not tried:** the hook on macOS (`readlink`, `sed -E` and `cd -P` are in its base system), and with a real Claude
  Code.

**What goes out (S2)**

- **Why:** three leftovers of the ROADMAP on what goes out. With the Europe lock in enforce mode, a remote connector (an
  MCP server set with an address) still went to a host nobody had allowed (left from 1.71.0). The transfer download
  (`talixio transfer-pull`, command line) left no line in the journal: no app is wired to it there (left from 1.68.3).
  The web browser started a new "page load" on every action, so a click that loads nothing new journaled its hosts
  again (left from 1.68.3).
- **What changed:**
  - the Europe lock checks a remote connector's host like a model's or a search's: in observe it is noted (and listed on
    the Privacy page under *Would be refused by the Europe lock*), in enforce it is refused unless allowed, in the lock's
    usual words, and the journal counts it as blocked (`Privacy::lockChecks`, in `Privacy::outbound`). Its sign-in at
    that host is checked too. Web pages the person asks for (`fetch_url`, the browser) and connectors learned from a
    website stay outside the lock, as the owner asked; the FAQ *Staying in Europe* says which is which;
  - the transfer download writes a line (`Transfer from <host>`, purpose *transfer*) into the journal of what stays on
    the new server: the copy, or what was there when the download fails (`Transfer::journal`). It is kept for any
    address, this machine's network included;
  - the browser journals per real navigation: a document requested for the page's main frame (a page opened, a link
    followed, a form sent, a script moving the page) starts a page load; a redirect stays in the same load and adds the
    new host; a click or typing that loads no page adds nothing;
  - the FAQ *Where my data goes* and *Staying in Europe* (both languages) say so; the Privacy page has a word for
    *transfer*.
- **Tested:** `tests/more/outbound_s2.php` (new, 16 checks), written first: 11 failed before the change (the connector
  refused in enforce and its tool call, the journal's blocked line, the observe note, the browser's click without
  navigation, the navigation and the redirect, the FAQ). The browser checks run real Chromium on a small site
  (`tests/fakes/navsite.php`, `a.localhost` → `b.localhost`); the redirect check also failed when the redirect was
  counted as a new load. `tests/run.php`'s transfer section checks the journal line after a real download (failed
  before). Both suites pass.

**Hygiene review (S3)**

- **Why:** three leftovers of the security review: the silent `catch` blocks of app.js and the PHP `@` lines were never
  reviewed (Q25); a build from a developer's checkout copied `.claude/` into the image (left from 1.69.2); with the
  assistant's sandbox off, Chromium runs without its own sandbox (left from 1.70.0).
- **Q25, reviewed one by one** (187 `@` in `src/*.php`, 138 silent catches in app.js). Kept: best-effort cleanups,
  optional files and feature probes, reads that leave a view as it was. Fixed, as each hid a security-relevant failure:
  - **The admin page:** an `admin.json` cut short or edited by hand read as no configuration at all: the allowed
    addresses were gone, the page offered its first setup, and an empty setup code passed (`hash_equals('', '')`), so
    anyone reaching the page could set a new password and authenticator. At the next start the file was replaced by a
    new setup, losing the owner's password and addresses without a word. Now a missing file only starts the setup; a
    broken one closes the page (503 « The admin settings do not read », the container log names the file) and is left
    as it is at the start; an empty setup code never passes.
  - **Signing out:** when the request failed, the sign-in screen showed while the session stayed open on the server (a
    reload on a shared computer signed in again). The app now says « Not signed out: … » and stays.
  - **The Europe lock's swap:** a swap of a non-European model that the server refused was dropped, and with none done
    the toast said « selections already compliant ». It now says « Europe lock · not swapped: … » with the reason.
  - **Settings files:** `JsonFile::update` read a file that is there but cannot be read (its owner or mode changed) as
    empty, then wrote the one change over it, losing every other setting. It now refuses and logs it.
  - **The trust state shared with Claude Code's tools:** when its file did not open, what the tools read was not counted
    for the answer, in silence. It is now logged (WARN).
  - **Disconnecting Google, Microsoft or Spotify:** a token file that could not be removed left the account connected
    without telling the person; the disconnection now fails with « The account could not be disconnected: its keys
    could not be removed from the server. » The transfer key after resealing and the Claude sign-in token's temporary
    copy are now logged (WARN) when they stay on disk (`JsonFile::forget`).
- **The image:** `.dockerignore` now leaves out `.claude/` (anywhere: the agents' worktrees and settings), `.ev-*`,
  `.logs*` and every `.env*` a developer checkout may hold.
- **Chromium's own sandbox, sandbox off:** looked at, not possible with the container's defaults. Reproduced here
  (uid 65534, no-new-privileges, no capabilities, the default seccomp profile's namespace rules; `bwrap` gives the same
  « No permissions to create new namespace » as the 1.70.0 Docker run): Chromium stops with « No usable sandbox! » with
  every sandbox flag but `--no-sandbox`. Its namespace sandbox needs user namespaces (refused by the default seccomp
  profile), its setuid helper needs privileges (refused by no-new-privileges), and it has no seccomp-only mode. The
  fallback stays, as in 1.70.0; a comment in `Browser.php` says why. No new setting.
- **Tested:**
  - `tests/more/silent.php`, new, 8 checks; 7 failed before (an empty setup code got an authenticator secret on a
    broken `admin.json`, `/api/me` answered « not configured », the start replaced the file, the trust file said
    nothing, an unreadable settings file became `{"new":1}` (run as uid 65534), the disconnections said nothing); the
    eighth checks a normal disconnection.
  - `tests/browser/flows.mjs` › `silentCatches`, 2 checks, both failed before (the sign-in screen after a refused sign-out;
    « already compliant » after a refused swap).
  - `tests/more/dockerignore.php`: 1 new check (`.claude/`, `.ev-*`, `.logs*`, `.env*` files), failed before.
  - FAQ, both languages: *Several people on one server* (the closed admin page), *Staying in Europe* (« not swapped »),
    *Getting started* (« Not signed out »).
- **Not tried:** a real Docker daemon for Chromium (its start got no verdict from the session's checks; the conditions
  were reproduced with a seccomp filter instead), an AppArmor host; a test for the transfer key and the sign-in token
  left on disk (only logged).

**Masked personal data: known limits and what was stored real (P1)**

- Privacy: a text that itself holds something written like a marker (`<PERSON_12>`) is now shown as written, in a
  document, a note, a chat message and a memory file, instead of the real value of the marker it looks like. A text
  known to be real is masked as is (its look-alikes escaped, never read as markers), and the screens' safety net leaves
  the look-alikes a real text gave back. In a tool's result (Activity) it can still show the value: a result can quote
  the masked library.
- Privacy: a question made only of a masked name now cites the page that holds the name (the page is chosen in the real
  text, not the masked one).
- Privacy: the conversation's summaries and the details kept with a message (the documents and links it read) are now
  stored masked like the messages, shown with the real values, and put back or masked again by the switch's background
  pass. Memory files stay real on disk (you edit them) and are masked when sent.
- Privacy: a value added to the masked data now marks the texts that hold it "to redo" apart from the texts never
  masked, so the pass restores only those before masking again.

**Stronger detection of personal data (P2)**

- **Stronger detection of personal data (pseudonymisation phases 2 and 4, `docs/design/pseudonymisation.md` §11):**
  - **First names to recognise** (Settings → Security): INSEE's *Fichier des prénoms* (every first name given in France
    since 1900, Licence Ouverte) is an optional download the owner starts; it is never fetched by itself. It goes
    through `Http` like any request to the outside (the Privacy journal lists it as a *dictionary download*; redirects
    are followed by hand, each one checked; https only, 40 MB at most). The card shows the number of names, the
    file's size and its SHA-256; **Remove** forgets the list. Names given fewer than 500 times and everyday words are
    left out. With it, a listed first name and a surname ("Maëlys Durand") is a person, like the built-in list, and
    the library is masked again in the background. `TALIXIO_PII_FIRSTNAMES_URL` points to a new edition when INSEE
    moves the file. New `PiiDict`, table `pii_dict`.
  - **Merge two values** (Privacy → Masked data): **Merge…** on a row, then **Same as this one** on the other. The
    first value's forms become forms of the second (its type and its choice for the models); in one transaction
    every stored document, message and activity-log entry that held the first marker gets the new one, and their
    search entries are rebuilt, so they read as before and the model sees one person. `POST /api/pii/{id}/merge`.
  - **Local detection model** (Settings → Security → Masked personal data, `TALIXIO_PII_MODEL`, off by default): an
    Ollama model the owner names reads each library document once in the worker's pass, after the masking pass, and
    finds the names of persons and companies the rules missed (source *local model* in the table; then matched
    everywhere by its forms). Storage time only, never when a text is sent. The call goes through `App::provider()`,
    so through `ShieldedProvider` (local: real values, nothing leaves) and `Http`; an Ollama address that is not on
    this server or its network is refused. 6,000 characters a call, 8 calls a document at most; a failure waits 30
    minutes. New `PiiModel`, column `files.pii_deep`.
- **Left:** SIRENE and GLEIF company registers (tens of millions and millions of rows: too big for a local index),
  PII Shield's GLiNER engine (needs Python), the detection model reading chat messages (ROADMAP, "Left from P2").
- **Tests:** `tests/more/pii_strong.php` (a small fixture list, the download stopped at `Http::check`, the merge over
  files, messages and the activity log, a fake detection model through the provider path, a remote Ollama refused).

**The owner's decisions (D)**

- **The owner's decisions (2026-12-07):**
  - **The Europe lock refuses unknown addresses by default.** `TALIXIO_EU_LOCK_MODE` now defaults to `enforce` (Config,
    Settings, the fleet's container settings, the admin page); `observe` stays available, and any other value counts as
    `enforce`. It only matters with the lock on (`TALIXIO_SOVEREIGN_ONLY=1`), and only for a model, search,
    transcription, search by meaning, forecast or decision address: the European providers, your SearXNG, this server and
    its network, and the addresses you list still pass; updates, notifications, mail, calendars, connectors and the web
    pages you ask for are not concerned.
    - So that your own configured server is not refused by surprise, the Europe card in Settings (*Still outside
      Europe*) now lists the addresses your settings use that the lock does not know (the model's OpenAI-compatible
      address, the voice and embedding accounts, the forecast and decision services), with a link to the Privacy page
      and its **Allow this host** (`Privacy::euConfigured`).
    - An install that already saved `observe` keeps it.
  - **Retention durations are settings.** Settings → Budget, under *Advanced settings*, beside *Keep the log of the
    assistant's actions*, has one duration per kind of record, in days (0 = keep everything):
    - messages between agents (`TALIXIO_AGENT_MESSAGES_DAYS`, 30);
    - questions from other assistants (`TALIXIO_FED_QUESTIONS_DAYS`, 90);
    - what other assistants sent (`TALIXIO_FED_INBOX_DAYS`, 180);
    - observations, decision journals and role runs (`TALIXIO_MIND_DAYS`, 365);
    - each cost line before costs are added up per day (`TALIXIO_USAGE_DETAIL_DAYS`, 90).
    The defaults are the durations used so far. `Store::prune` reads them (`Store::KEEP_DAYS`, `Config::$keepDays`).
  - **A file attached to a chat message stays outside content** (the guard treats what follows as having read content
    written by others), unlike a document you upload to the Library. The FAQ says so (*Confidentiality levels*).
- **Tests:** a fresh config, the fleet and the admin page default to enforce; an unknown mode is enforce and observe can
  still be chosen; the Settings card lists the configured addresses the lock does not know, drops an allowed one, and
  lists none with the lock off; non-default durations prune accordingly, 0 keeps everything, a family left out keeps its
  default, the settings reach the config and the daily clean-up.

**Joined after the merge**

- Merging two values (P2) also rewrites the markers in conversation summaries and message meta, now stored masked
  (P1), and rebuilds the summaries' search entries; the first-names download marks the documents "masked, to redo"
  (P1's value 2) instead of 0, which now means real text.

## 1.88.2 (2026-12-07)

The stylesheet's cleanup after the redesign (step C1, beside C2's markup and icons): one set of colour names, and the
old base rules the sections override taken out. Nothing is meant to look different.

- **What changed:**
  - **One set of colour names:** until now the older names (`--bg`, `--surface`, `--sunk`, `--ink`, `--muted`, `--line`,
    `--accent`, `--accent-ink`, `--accent-soft`, `--warn`, `--danger`, `--sans`, `--serif`, `--mono`) were fed from
    shadcn's, and shadcn's own `--muted` and `--accent` had to be called `--sc-muted` and `--sc-accent`. Every rule now
    reads shadcn's names: `--background`, `--card`, `--muted` (the calm surface, was `--sunk`/`--sc-muted`),
    `--foreground`, `--muted-foreground` (secondary text, was `--muted`), `--border`, `--brand` (the app's colour, was
    `--accent`), `--brand-foreground`, `--brand-soft`, `--warning`, `--destructive`, `--font-sans`, `--font-mono`,
    `--accent` (the hover grey, was `--sc-accent`). The feeding declarations left `:root`; light, dark and the space
    tint blocks needed no change (they already set the new names). The map was applied in one pass, so `--muted` →
    `--muted-foreground` and `--sc-muted` → `--muted` do not chain. `app.js` follows (the space dots' inline
    `var(--muted)` and `var(--accent)`, the theme colour read from `--bg`), as do four browser checks that probed
    `--sc-muted`/`--sc-accent`.
  - **Two names nothing defined:** `.dir-hint q` read `--fg` (so it fell back to the hint's colour); the rule went, the
    quote takes the plain `q` colour. The green dots of Pilotage's states and of the knowledge hub read `--ok` with a
    fixed green behind it; they read `--success` now, which has a dark value.
  - **Dead CSS:** 173 rules before the first section that a section fully overrides went (old `.btn-primary`, `.rail a`,
    the old library toolbar and rows, the old settings nav, board head and cards, Pilotage tabs, …), and 6 section rules
    that hid `X[hidden]` again under the global `[hidden]{display:none!important}`, plus the orphaned comments.
    `app.css`: 4179 lines and 401,890 bytes before, 4022 lines and 393,520 bytes after (the longer names take back
    about 3 KB of what the prune saves).
- **How the prune was chosen:** a script loaded every captured state (below) and, for each style rule of `app.css`
  that matched something there, emptied it and compared the computed style (custom properties and the rule's
  pseudo-element included) of everything it matched, then put it back. A rule before the first section, outside any
  at-rule, matched in at least one state and changing nothing in all of them was removed, except the seven whose effect
  the states cannot show (a transition or an animation, under reduced motion; `:focus`, `:active` and a WebKit
  pseudo-element), which stay.
- **Tested** (each new check failed before the change and passes now):
  - `tests/more/ui_next.php`: no older name is defined or read in `app.css`, `app.js` or `app.html`; `--muted` and
    `--accent` are never a text colour (they are surfaces now); every token `app.css` reads is defined (in `app.css`, or
    set by `app.js`), which found `--fg` and `--ok`; no rule hides `X[hidden]` again. The socle comparison reads our
    `--muted` and `--accent` directly (the alias is gone), and the check that the older names followed the new ones,
    which no longer has anything to check, is replaced by the first of these.
  - The computed style of every element in 865 states was compared between 1.88.0 and this version: 17 views at 1440,
    1024 and 390 px in light and dark; at 1440 and 390, each element a `:hover` rule of 1.88.0 names, hovered, with its
    neighbourhood; the account, New, space, assistant and More menus, the palette, the space and capture dialogs, the
    task editor (as it opens, with a field focused and typed in, with its sections open), the move sheet, the board's
    trash, the reader and its menu, the library's folder menu, Pilotage's settings menu; a drag in progress on the
    board; the sign-in screen; a space tint on four views (about 1.2 million element-states). Two runs of 1.88.0 differ
    in 92 of them (Milkdown's random ids, the width of a time in the task history, one late layout on Tasks at 1024);
    in the first half of the run after the prune, the only other difference was the account menu's Sign out item,
    which had lost its red: two rules each gave it, and each alone looked dead. The general one
    (`.space-item.danger,.menu-item.danger`) is back. The full run after that fix was not finished at delivery. The same comparison between 1.87.0 and 1.88.0 found no
    difference in the states D15b had not measured (hover, the task editor's fields, drag): only the inline pictures
    D15b removed, the Interface field, a toast and a history time.
  - `php tests/run.php` and `node tests/browser/run.mjs`: all passed.
- **Left for later** (`docs/ROADMAP.md`, *Interface redesign*, Left from C1): base rules no captured state matches;
  the seven kept for motion and focus; section rules that repeat each other; the separate documents (`admin.css`, the
  apps' kit, the preview and share pages) keep their own older names.

## 1.88.1 (2026-12-06)

Redesign cleanup C2: the markup's last hand-drawn pictures, and the leftovers of the D14 audit and D15. Nothing moves
on screen but what the audit asked for; every page keeps its look.

- **What changed:**
  - **Pictures:** `app.html` draws none any more (8 inline `<svg>` before: the assistant and space chevrons, the
    sidebar's fold button, the account chevron, sign-out, the privacy badge's shield, the task editor's close button);
    `app.js` draws none of its own beyond the logo marks and Pilotage's two charts (31 before: the schedule, job and
    approval-result marks of the chat, the copy, retry and edit actions, the level and trace pills, the spinners, the
    board's badges, the folder mark, the account menu's icons). All come from the sprite through `icon()`;
    `panel-left-close`, `cloud`, `server`, `timer` and `calendar` were added to `web/vendor-src/lucide/build-icons.mjs`
    and `icons.js` regenerated (117 icons; the generator first reproduced the old file byte for byte). The privacy
    badges take the chat bar's `shield-check`, the level cards and notes the plain `shield`. `CITE_SVG` is written out
    (`icon('file-text')`'s markup) because `tests/run.php` runs that line on its own, without `icon()`.
  - **Sizes and colours:** where the generic `svg.i` rule would now win over a drawing's old size, the section sets it
    back with four tokens (`--icon-inline` 13 px for the trace pills and keys, `--icon-note` 15 px, `--icon-md` 18 px
    for the fold button, trash rows and share notes, `--icon-card` 22 px for the level cards); the search spinner keeps
    its accent (the sprite colours with `color`, the old drawing with `stroke`).
  - **The palette** lists Background work under its page's name (« Travaux »); typing « missions » still finds it.
  - **Headings:** each page has one `h1`, out of sight, first in `main`, that reads the name the a11y pass gives
    `main` and follows it. The visible titles keep their `h2` (13 rules style them through it).
  - **The reader:** its darkened backdrop is a shadow, which no click lands on. A clear layer under the box now takes
    the click, shuts the reader as Escape does (the focus goes back to the file) and stops it there: the page behind
    gets nothing.
  - **Settings' section tabs** are 44 px high on a phone (40 before).
  - **200 % zoom** (640 × 430, a laptop at 1280 × 860): with an approval docked, the approvals take a fifth of the
    window (`--approvals-short`, under `@media (max-height:500px)`) and scroll; the thread went from 24 to 117 px high.
  - **The Usage chart:** its five dates (one a week, Today last) each sit in their own run of days, up to halfway to
    the next date and five days at least for Today, cut with an ellipsis if need be and the whole date as tooltip
    (`xAxis()`). They used to be centred in a one-day column and ran out of it on both sides (past the plot's left
    edge on a phone). The first now starts at the chart's left edge, the fourth sits half a day left of its bar, the
    others are where they were.
  - The CSS is one section at the end of `app.css`, `/* === section: cleanup (C2) === */`, tokens only (its own five);
    no other section changed. `app.css`: 4179 lines and 401,890 bytes before, 4199 and 403,476 after.
  - FAQ, both languages: *The interface* (*L'interface*): the palette's name, a click on the darkened page, the main
    heading, Settings' tabs, the chat at 200 % zoom and the chart's dates.
- **Tested** (each new check failed on 1.88.0 and passes now):
  - `tests/browser/a11y.mjs`, `cleanupC2`: one `h1` per page in `main`, named like `main` and out of sight (15 pages,
    1440 and 390 px; none before); Settings' tabs at 44 px on a phone (40 before); the Usage chart's dates inside their
    column or cut with their tooltip, inside the plot and not over each other, in English and French at 1440, 768, 640
    and 390 px (every date ran out before); a click beside the open reader shuts it, the page's own click handler
    not called, the focus back on the file (the reader stayed open and the page got the click before); at 640 × 430
    with an approval, the thread at least 100 px and every button of the approvals reachable by scrolling them (24 px
    before); no picture of its own in any page, the account menu or the task editor (8 before), and the converted
    icons at their old sizes (16, 18, 15, 16 px).
  - The audit's spill check no longer lets words run into an empty neighbour (« a chart's axis »): it caught the old
    chart's four dates on Usage at every width.
  - `tests/browser/palette.mjs`: the jobs option reads as its page's tab, from « background » and from « missions »
    (it read « Missions » before), at 1440 and 390 px.
  - `tests/more/ui_cleanup.php`: the section's discipline (tokens only, its own tokens, braces, breakpoints), its
    rules, no `<svg>` in `app.html`, none drawn by `app.js` beyond the logo and the charts, the script's two blocks
    (the icons before `shellNext()`, the backdrop and the heading after `a11yNext()`), the palette's entry, and the new
    icons in the sprite (14 of its checks failed on 1.88.0).
  - Every picture of 29 states (the chat with each kind of message, Tasks and its list and calendar, the task editor
    with a warning, Files with a level crumb, the trash, the account menu, the space editor, the share note, the folded
    sidebar, at 1440 and 390 px) was measured on 1.88.0 and on this version: same boxes and colours but the spinners'
    turn (animation), the search spinner's colour now set by `color` (the accent it drew with), and the hidden
    sign-out button's icon (16 px wide instead of 11); the drawings are Lucide's (2 px stroke, not the hand-drawn
    1.8). Screenshots side by side were compared by eye.
- **Left for later** (`docs/ROADMAP.md`, *Interface redesign*, Left from C2): the visible titles as the `h1` (with the
  page headers); « Aujourd'hui » cut on a phone; the approvals still docked (D5's); Lucide's 2 px stroke and the
  sidebar's icons in the account menu, kept on purpose.

## 1.88.0 (2026-12-06)

One interface (redesign step D15b, the removal of `tech-components.md` §5). Classic, the flag and the `ui-next` class
are gone; what 1.87.0 showed by default is now all there is.

- **What changed:**
  - **The flag:** `app.js` no longer reads `?ui=` nor sets a class on `<html>`; it always loads `icons.js` and `ui.js`.
    An old link with `?ui=next` or `?ui=old` opens as usual (the part is taken out of the address, the rest kept), and
    the choice a browser kept for this instance (`talixio.ui`) is cleared at its next visit. Nobody is told anything.
  - **Settings › Essentials › Appearance:** the Interface field is gone (and Classic's copy of it), as is 1.87.0's
    one-time notice with **Back to Classic**. The technical-details switch stays.
  - **The script:** every `if (uiMode() === 'next')` kept its new side and lost its old one (the old mail rows and
    person card, the old settings and memory menus and chips, the old toast and send button, the old Apps cards and
    sign-in mark); each page's setup (`shellNext()` … `a11yNext()`) runs at start. The sidebar's, the composer's and
    the chat bar's inline pictures that the sprite replaced are out of `app.html`.
  - **The style sheet:** `.ui-next X` became `X` (`:where(.ui-next) X` too); the `:root.ui-next` blocks merged into
    `:root` and the dark ones into the dark block, so there is one type scale (the socle's seven steps); each step's
    section reads `/* === section: … (Dn) === */`. Where a rule needed the class's weight to beat a page's own rule
    (the fields' 3:1 border and focus, the check box, radio and switch, the focus ring over the old `input:focus`, the
    library page beside an open reader) it is written `:root X`, the same weight; the sidebar's dark active entry is
    `:where(:root)[data-theme=dark]`, so the phone's tab bar still wins. A first batch
    of old rules whose classes nothing names any more went (`.mail-main`, `.mail-acts`, `.app-icon`, `.app-pending`,
    `.orch-steps`, `.prole-grid`, `.prole-card`, `.pl-t`, `.pl-chip`, `.sheet-grip`). `app.css`: 4222 lines and
    426,033 bytes before, 4179 lines and 401,890 bytes after.
  - **Words:** the five unused keys left `fr.js` (« Interface », « New (default) », « Classic », « The new interface is
    now the default. », « Back to Classic »).
  - FAQ, both languages: *The interface* (*L'interface*) says the interface is the only one since 1.88.0, that an old
    choice or an old link opens as usual; nothing about a preview, a flag or Classic is left.
  - `docs/design/screens-1.69.0`: the six pictures redrawn in the current interface (same names and sizes; the chat
    answers are the echo provider's).
- **Tested** (each new check failed before the change and passes now):
  - `tests/browser/design.mjs` (`uiOne`): a fresh browser gets the one interface (no class, no `uiMode`, icons and
    `ui.js`, Geist), the sign-in screen included, nothing stored and nothing said; a browser that had kept `old` or
    `next` gets it too, its choice cleared; `?ui=old` and `?ui=next` are taken out of the address, nothing stored.
  - `tests/more/ui_next.php` and the per-step checks (`ui_components`, `ui_shell`, `ui_palette`, `ui_chat`,
    `ui_tasks`, `ui_files`, `ui_apps`, `ui_mail`, `ui_assistant`, `ui_automations`, `ui_inbox`, `ui_pilotage`,
    `ui_a11y`) and `assess_f.php`: what they guarded under the class they now guard without it (each section's
    scoping, tokens, sizes and rules, read on the new headers), plus: no selector names `ui-next`, no `uiMode(` is
    left, each setup runs once at start, one type scale defined once in `:root`.
  - The computed style of every element of every view (17 pages, 1440, 1024 and 390 px, light and dark, plus the
    account menu and the palette open: 115 states, about 490,000 elements) was compared between 1.87.0 under its
    default and this version: every element is identical but the ones meant to go (the Interface field, the hidden
    inline pictures). The first pass found the fields' borders, the check boxes and the phone's dark tab bar changed
    (the class's weight lost); they were fixed as above before the comparison came out clean. The browser suite then
    found two more in states the comparison did not open (a check box reached with Tab had no ring; the library list
    shrank beside an open reader at 1440 px): fixed the same way. Two checks that leaned on what the removed Classic
    checks had done before them now set their own start: `design.mjs`'s server check loads the page afresh, and
    `chat.mjs` reads the composer's ring once its colour transition is over.
  - Removed with the interface they described: `tests/browser/{a11y,apps,assistant,automations,chat,files,inbox,
    mail,pilotage,tasks}-old.json`, `rail-old.json` (the old rail) and `old-ui-styles.json` (the old components),
    and the checks that compared against them. `TALIXIO_TEST_UI` is gone from the runner.
- **Left for later** (`docs/ROADMAP.md`, *Interface redesign*, Left from D15): the older colour names that still feed
  the new ones; the old base rules the sections fully override (a prune needs a style comparison per view); a few
  inline pictures still in the markup.

## 1.87.0 (2026-12-06)

The new interface becomes the default (redesign step D15a, the switch of `tech-components.md` §5). Classic stays for
this version, on a single browser, before it goes in the next one.

- **What changed:**
  - **The default:** a browser that never chose opens in the new interface, the sign-in screen included (the class is
    set at the top of `app.js`, before the page shows). The installed app follows: `web/sw.template.js` already caches
    `ui.js`, `icons.js` and Geist. The admin page has no flag of its own (`admin.css` was never part of the redesign):
    nothing to switch there.
  - **The stored choice:** `?ui=old` and Settings › Appearance › Interface › Classic store `old`, kept on every visit;
    `?ui=next` stores `next`. Before 1.87.0 Classic was stored as nothing (`?ui=old` removed the key), exactly as a
    browser that never chose: the two cannot be told apart. Such a browser opens in the new interface and stores `next`;
    if it had used this instance before (another of its keys is there: theme, draft, language…) it is told once, after
    sign-in, « The new interface is now the default. » with **Back to Classic**. A fresh browser is told nothing.
  - **Classic's way back** (D14's leftover): Classic's Appearance card has the same Interface field; choosing *New*
    reloads the same page in the new interface. Nobody needs to type `?ui=next`.
  - **Words:** « New (preview) » became « New (default) » (« Nouvelle (par défaut) »); two new strings, « The new
    interface is now the default. » and « Back to Classic ». The unused « New (preview) » key left `fr.js`.
  - FAQ, both languages: *New interface preview* became *The interface* (*L'interface*): the new interface is the
    default, how to go back to Classic for now and how to come back, what happens to a browser that chose Classic
    before; the « (preview) » of every section and the « pages keep their layout » line are gone.
- **Tested** (each new check failed before the change and passes now):
  - `tests/browser/design.mjs` (`uiDefault`): in their own browsers, a fresh one opens in the new interface, the sign-in
    screen included, and is told nothing; one that stored `old` keeps Classic, sign-in screen included, and after a
    reload; `?ui=old` stores `old` and a later visit without `?ui=` stays in Classic; one used before (a stored theme)
    with nothing stored opens in the new interface, is told once with Back to Classic, and not after a reload. The
    stored-`old` check passed before too (Classic was the default then); the `?ui=old` one is its fail-first form.
  - `tests/browser/assistant.mjs`: Classic's Appearance offers the Interface field on Classic, and choosing New reloads
    the same page in the new interface. `tests/browser/a11y.mjs`: the keyboard journey comes back from Classic with
    that field (it used the address).
  - The runner: `TALIXIO_TEST_UI` keeps `old` and `next`, `next` is the default; `old` stores Classic before smoke and
    runs smoke, design's measures and the flows in it. Every `*-old.json` check asks for `?ui=old` itself (the rail's,
    in `shell.mjs`, used to rely on the default); design's old-components check asks for it too. Both runs pass.
- **Left for later** (`docs/ROADMAP.md`, *Interface redesign*): D15b removes Classic, the flag and the `ui-next` class.

## 1.86.0 (2026-12-06)

The accessibility and responsive pass over the whole new interface, behind the flag (redesign step D14). Open the app
with `?ui=next` to see it; without the flag nothing changes.

- **What changed:**
  - **The audit:** every view of `VIEWS` (To handle included) at 1440, 1280, 1024, 768 and 390 px in light and dark;
    the palette, New, account, space and More menus, the card editor, the move sheet, the reader and Pilotage's
    settings menu at 1440, 1024 and 390; reduced motion; 200 % zoom (640 × 430). The checks are written in Playwright
    (no axe-core): nothing wider than the window, no text spilling out of its box or squeezed to a word a line, text at
    4.5:1 (3:1 when large), field edges at 3:1, a name on every control, 40 px targets on a phone, one named `main`,
    `aria-current` on the navigation, a ring at every Tab stop, Escape and the focus going back.
  - **A skip link:** « Skip to content » is the first Tab stop of every page; Enter puts the focus on the page.
  - **Where you are:** `main` is named after the page (« Tasks », « Pilotage »…) and the navigation's current entry has
    `aria-current="page"`, both kept by `route()` (wrapped, not rewritten). On a phone, More is lit when the page lives
    in it.
  - **The reader** (Files) takes the focus when it opens, keeps Tab inside it and gives the focus back to the file when
    it closes.
  - **The sign-in** puts the focus in its password field: its `autofocus` fired while the page was still hidden.
  - **Contrast:** the search fields of Settings, Memory, Background work, the card editor's dependency search and the
    watch card's fields had a 1.27:1 edge (an old id rule kept `--line`): they take `--input`, the ring still showing
    on focus. Privacy's « stays on your server » chips (3.84:1) are outlined on the card instead of tinted, and its
    chosen letter (1.86:1 in dark) is the primary button's colours. The palette's field shows a ring (D4's leftover).
  - **Targets on a phone:** the buttons, fields and selects of Notifications, Memory, Privacy, Usage and Settings, the
    theme's colour swatches, the privacy letters and switch, the composer's field and the board's view switch are 44 px.
  - **People** at 768 and 1024 px: the description beside the search no longer shrinks to a word a line.
  - **Reduced motion:** nothing in the new interface moves (transitions and animations off).
  - **Names:** Privacy's never-mask list is named.
  - All of it in one section at the end of `app.css` (`ui-next: a11y pass (D14)`), every rule under `.ui-next`, sizes
    from the tokens; one token, `--a11y-line-min`. The script is `a11yNext()` in `app.js`, run under the flag only after
    the pages' own; it adds attributes and listeners, every id, `data-*` attribute and class is kept. One string,
    « Skip to content » (« Aller au contenu »). No icon added. `app.html` is unchanged.
  - FAQ, both languages: *The new interface, in preview* gains *Keyboard, screen readers and small screens*, and its
    menu, phone bar and Appearance lines now say what is built (To handle in the bar, Notifications in More, the way
    back from Classic; the French page names the pages as the app does).
- **Tested** (each new check failed before the change and passes now):
  - `tests/more/ui_a11y.php` (new): the section is there once, after D10's, its braces closed; every selector in it
    needs `.ui-next`; font sizes, radii, gaps, paddings and margins from the tokens, no length over 2 px, no rem, no
    duration and no colour literal outside its token block; its one token is its own; the 760 px and reduced-motion
    blocks; the skip link, the focus of `main` and the reader, the search fields' edge, the palette's ring, Privacy's
    chips and letter, the phone targets; `app.html` unchanged; `a11yNext()` only under the flag, after `pilotNext()`,
    wrapping `route()`, `showLogin()` and `loadPii()`; its strings in French; `a11y` in the browser suites before the
    flows, the palette last.
  - `tests/browser/a11y.mjs` (new): without the flag, the computed styles of the elements D14 touches (rail, main, the
    composer, Notifications' button, Privacy's chips, letters and list, Settings' fields, People's description) in
    light and dark equal those captured before the change (`a11y-old.json`), and there is no skip link, no
    `aria-current` on the rail, no name on `main`; under the flag, the audit above on every view, width and theme, the
    keyboard at 1440 and 390, the dialogs and menus, the reader keeping Tab, reduced motion and 200 % zoom; then one
    journey with the keyboard: sign in, the palette's New message, send, Tasks, New task and Enter, Files, Tab to the
    folder and the file, Enter to read and Escape back to the file, To handle, Pilotage, Settings › Essentials, the
    Appearance tab and the Interface field to Classic, and back with `?ui=next`.
- **Left for later** (`docs/ROADMAP.md`, *Interface redesign*): headings stay `h2` (main is named), a click behind the
  reader's dark page, Classic's way back, the chat at 200 % with an approval docked, chart axis labels, the compact
  quick add's and the palette's fields without an edge of their own, the palette's « Missions » name, Settings' 40 px
  section tabs on a phone.

## 1.85.0 (2026-12-06)

The new interface's Pilotage, the director's cockpit, behind the flag (redesign step D10,
`docs/design/redesign/maquettes/pages/automatiser/pilotage.html`). Open the app with `?ui=next` to see it; without the
flag nothing changes.

- **What changed:**
  - **One bar:** the title and the tabs side by side, the tabs underlined in the mockup's order: Agents, Worksites
    (« Missions » in French: the app's vocabulary of audit 8.5, not the mockup's « Chantiers »), Roles, Knowledge base (« Knowledge » on a phone, where the tabs take a second
    row of 44 px targets). `pilotNext()` in `app.js` reorders them under the flag; the old order, the tabs'
    loaders, `localStorage.pilotTab` and the roles API are unchanged, and `docs/design/pilotage.md`'s divergences stand.
  - **Agents:** the toolbar keeps New session, Objectives and Connect a machine (with Lucide icons); Autonomy, What I
    know, Notify me and Permissions move into one settings menu behind a sliders button (`#ab-set-btn`,
    `#ab-set-menu`, `aria-expanded`; Escape and a click outside shut it and the focus goes back to the button). The
    board is one card: the sessions' list (340 px, 300 px under 1280 px) on the calm surface with the columns' icons
    (`hand`, `loader-circle`, `circle-dashed`), and the open session beside it; on a phone the session still covers
    the screen.
  - **Worksites:** each directive is a card, P1 to P3 as square badges, a flexible progress bar, its workers as rows
    under a rule with their status in the status colours; the fold arrow is kept.
  - **Roles:** the specialization cards two by two, each role a full-width row; the selected one on `--brand-soft`; its
    detail sits beside the cards from 1280 px (sticky), under them before.
  - **Knowledge base:** one card with three stat tiles.
  - All of it in one section at the end of `app.css` (`ui-next: pilotage (D10)`), every rule under `.ui-next` and in
    `#view-pilotage`, sizes from the tokens; the section's own tokens are `--pl-list-w`, `--pl-list-w-md`,
    `--pl-role-w`, `--pl-menu-w`, `--pl-prio`, `--pl-prog-w` and `--pl-row-h`. No icon was added. Every id, `data-*`
    attribute and hook class is kept. Automations and Jobs (D11) are not styled.
  - FAQ, both languages: *The new interface, in preview* gains *Pilotage*.
- **Tested** (each new check failed before the change and passes now):
  - `tests/more/ui_pilotage.php` (new): the section is there once, after D3's, its braces closed; every selector needs
    `.ui-next` and `#view-pilotage`, none touches Automations or Jobs; font sizes, radii, gaps and spacing from the
    scale, no colour, length over 2 px, rem or duration; its tokens are its own `--pl-*`; the 760 / 1279 px breakpoints,
    the list | session grid, the role detail beside the map and the selected role in `--brand-soft`; every Pilotage id
    once in `app.html`, the old markup (tab order, « Worksites », the toolbar's seven controls) and the tabs, loaders
    and roles API unchanged; `pilotNext()` only under the flag, with the mockup's order, the work sites' name left as it is, the settings menu,
    Escape and `aria-expanded`; every icon it asks for in `icons.js`.
  - `tests/browser/pilotage.mjs` (new), on a seeded directive, two sessions and a role: without the flag, 33 computed
    styles of every tab, an opened session and the Autonomy pane in light and dark at 1280 and 390 px equal those
    captured before the change (`pilotage-old.json`), the old tab order and the toolbar intact; under the flag at 1440,
    1024 and 390 px: the tabs' order, names and height, nothing wider than the screen, a contrast of at least 4.5:1 in
    light and dark, phone targets of at least 40 px, the tabs' row whole under a panel taller than the window, the focus ring on a tab and on the settings button; the menu holds
    the four controls, stays in the window, shuts on Escape (focus back) and on a click outside, opens Autonomy; the
    session opens beside the list (over it on a phone) and a reply reaches the thread; a work site's workers fold and
    unfold; a role's detail sits beside the cards at 1280 px and more, the selected role lit; at 1440 Notify me changed
    from the menu is saved.
  - `tests/browser/flows.mjs`: the Pilotage flows open the settings menu first under the flag and shut it after a choice (`abSet()`, `abShut()`), and pass in
    both interfaces.
- **Left for later** (`docs/ROADMAP.md`, *Interface redesign*): the « À traiter » badge (D6), « Parler au pilote »,
  amounts in €, status icons on the cards and the « À vous » block, the role detail's metric tiles, the workers' table
  and the card footer.
- **Merged with the other steps of the wave:** the periodic checks are Automations' now (D11, ux-architecture §5
  row 10), so the Assistant space's Usage page (D9) no longer lists them in its navigation; its browser test checks
  they are under Automations and not under Usage.

## 1.84.0 (2026-12-06)

The new interface's « To handle » page, behind the flag (redesign step D6, `docs/design/redesign/ux-architecture.md`
§3.2–3.5). Open the app with `?ui=next` to see it; without the flag nothing changes.

- **What changed:**
  - **A new page, « To handle »** (`#inbox`), first in the sidebar and the phone bar's third tab: what waits for you in
    every space, in one list. The approvals the assistant asks for, the agents' questions (a session asking for a
    permission, or ended on a question), the mail sorted « to answer » or « to do », and the unread notifications.
  - **Tabs by kind** (Everything, Approvals, Agent questions, Mail, Notifications), each with its count; the arrow keys,
    Home and End move between them.
  - **Each row** has its kind's icon, the title (a link over the whole row that opens the source: the chat, the session
    in Pilotage, the Mail view, the notification's link), a muted line (the request, the command and whether it is
    read-only, the agent's last words, the sender and snippet), its status and time, and the source's own actions:
    Approve / Reject / Always allow; Allow / Deny, or Reply in Pilotage; Done / → Task / Prepare a reply; Mark as read.
    Each goes through the route the source page calls; nothing is new on the server.
  - **One badge** on the entry, the sum of the four counts; the notifications' badge folds into it. On a screen,
    Notifications stays in the sidebar under To handle; on a phone it moves into More.
  - **The socle's empty state** when nothing waits, and links to Notifications, Mail and Pilotage at the foot, with
    Mark all read.
  - **On a phone** (760 px and less): the tabs scroll sideways, each row's actions go below it with the primary first
    and across, and every button, link and fold is 44 px.
  - The page is built by `inboxNext()` in `app.js` under the flag only (no markup in `app.html`); « To handle » is in
    the palette. All of its style is in one section at the end of `app.css` (`ui-next: inbox (D6)`), every rule under
    `.ui-next` and inside the page or its rail entry, sizes from the tokens; `--inbox-w` and `--ix-tile` are defined
    there. The Notifications and Mail views are unchanged.
  - FAQ, both languages: *The new interface, in preview* gains *To handle*.
- **Tested** (each new check failed before the change and passes now):
  - `tests/more/ui_inbox.php` (new): the section is there once, after D3's, its braces closed; every selector in it
    needs `.ui-next` and stays in `#view-inbox` or `#nav-inbox`, and none touches Mail or Notifications; font sizes,
    radii and gaps from the tokens, no length over 2 px, no rem, no duration and no colour literal outside its token
    block, whose two tokens are new; the 760 px breakpoint, the entry as the phone bar's third tab with Notifications
    out of it, the folded badge, the row-wide title link under the actions, 44 px targets on a phone; `app.html`
    unchanged with the Notifications and Mail ids kept; `inboxNext()` only under the flag and nothing outside its block
    building the page; the badge's sum and the wrapped counters; every route it calls already in `src/Web.php`; each
    kind's actions; every icon in `icons.js` and every string in French.
  - `tests/browser/inbox.mjs` (new): without the flag, 20 computed styles of 21 parts of the Notifications and Mail
    views and their rail entries in light and dark equal those captured before the change (`inbox-old.json`), and
    there is no page, entry or view of it; under the flag at 1440, 1024 and 390 px, with an approval, two agent
    sessions, two mails and notifications seeded: the four kinds of row with their icons and links, the badge equal to
    the Everything count, five tabs, the Mail and Agent questions tabs and the arrow keys, the phone bar (Chat, Tasks,
    To handle, Files, More) with Notifications in More, nothing wider than the screen and a contrast of at least 4.5:1
    in light and dark, every target at least 40 px at 390, and the focus ring at 1440. Then the real actions: Reject
    an approval (gone here, in the chat and on the server; the badge goes down), Deny an agent, Done on a mail, → Task
    opening the card editor with the subject, Mark as read, Reply opening the session in Pilotage, a mail's title
    opening Mail, and the empty state once nothing waits.
  - `tests/browser/shell.mjs`: the phone bar now holds To handle in Notifications' place (ux-architecture §3.5), and
    the new page is one of the views every width must reach.
- **Left for later** (`docs/ROADMAP.md`, *Interface redesign*): the History tab, the space filter and the inspector
  pane, `#notifications` and `#mail` as aliases of this page, Pilotage's « À vous » link here, failed agent jobs and
  objectives waiting, a Today / Earlier grouping and swipe actions on a phone.

## 1.83.0 (2026-12-06)

The Automations and Background work pages of the new interface, behind the flag (redesign step D11,
`docs/design/redesign/maquettes/pages/automatiser/automatisations.html` and `travaux.html`). Open the app with
`?ui=next` to see them; without the flag nothing changes.

- **What changed:**
  - **Names, in labels only:** Routines is called Automations and Missions is called Background work; the views
    (`#view-tasks`, `#view-jobs`), their addresses (`#tasks`, `#jobs`) and every id stay.
  - **The top bar** (`.au-bar`, sticky, the top bar's height): the page's name (its own subtab, so the router's
    `.active` still marks it), one action on the right (Ask in the chat on Automations, Archive finished on Background
    work), then the other page's subtab as a link. `automationsNext()` in `app.js` builds it from the existing nodes.
  - **Automations has two tabs:** On a schedule (with the number of automations) and Periodic checks. The periodic
    checks move from Usage to the second tab: the same nodes (`#hb-run`, `#hb-info`, `#heartbeats`) and handlers,
    in a card with the history icon, then « Latest checks » as one bordered list with each state as a status.
  - **Short headers:** one sentence under the bar (the h2 is the bar's name); Automations links to Tasks for the
    things to do; Background work says how many jobs run at once and their cost cap.
  - **Automations:** the three templates (Morning briefing, Weekly review, Watch and draft) in a grid under « Ready to
    use », each with a tile icon (one column at 1279 px and less; the watch form spans the grid when open); « Your
    automations » as one bordered list: a Lucide icon for the kind, the title and schedule, the state (Planned or
    Paused, with its icon; a paused row is no longer faded), the actions, the prompt on one line.
  - **Background work:** each job with an icon, its state with its icon (done, running, failed, queued, cancelled), its
    cost against its cap (`$1.32 of $2.00`) over a bar that turns red when the cap is reached, Cancel or Continue in
    the row (Continue only for a job its cap stopped), and Run again, Schedule, Archive and Delete in its details. The
    search has its icon and « Search a job »; the directives' hint is a quiet note.
  - **One empty state per page** (`auEmpty()`): an icon, a title, a sentence with examples and Ask in the chat (which
    opens the chat with the composer focused). On Background work, with no job and no directive, it is the only
    thing shown and also names the teams.
  - **On a phone:** the tabs take a second row of the bar, Ask in the chat and Archive finished are icon buttons, the
    rows stack their state and actions under the title, and every button, field, tab and summary is 44 px.
  - All of it in one section at the end of `app.css` (`ui-next: automations (D11)`), every rule under `.ui-next` and
    `#view-tasks` or `#view-jobs`, sizes from the tokens; new tokens there (the mockup's values): `--au-w-cost`,
    `--au-w-search`, `--au-w-filter`, `--au-tile`, `--au-tile-hb`, `--au-h-status`, `--au-intro`. No icon added.
  - FAQ, both languages: *The new interface, in preview* gains Automations and Background work.
- **Tested** (each new check failed before the change and passes now):
  - `tests/more/ui_automations.php` (new): the section is there once, after D3's, and closes its braces; every
    selector needs `.ui-next` and one of the two views; font sizes, radii, gaps, paddings and margins from the tokens,
    no colour, length or duration written out; the view's own tokens are `--au-*` with the mockup's values; the
    breakpoints are 760 and 1279 px; the sticky bar does not shrink, the tabs show one panel each, the templates go
    three then one across, 44 px targets on a phone, no fading of a paused row; the views' ids and the old subtabs'
    names in `app.html`; the classes the rows are built with; the new code only under the flag, never setting an id
    or an href, and every icon it names in `icons.js`.
  - `tests/browser/automations.mjs` (new, in `run.mjs` before `flows`): without the flag, the computed styles of both
    pages and of Usage's periodic checks at 1280 and 390 px, light and dark, equal those measured before D11
    (`automations-old.json`), the subtabs keep their old names and the checks stay under Usage; under the flag at
    1440, 1024 and 390 px, light and dark: the bar with the name, the link and the tabs (and nothing spilling out of
    it), the short header, the templates' grid, a state with its icon on every automation and job, the cost against
    the cap, Continue in the row of a job its cap stopped, nothing wider than the screen, text at 4.5:1, no emoji,
    40 px targets on a phone, a visible focus on a tab, a row's button, a job's details and the search; at 1440: the
    checks tab and Check now, Pause and Resume, Ask in the chat, the link to Background work, the search, Archive in
    an opened job, one empty state for a search with no match, and one for each page when the lists are empty.
- **Left for later** (`docs/ROADMAP.md`, *Interface redesign*): the mockups' inspector, Active and Archived as tabs,
  Background work in the sidebar or the « Plus » sheet, the lists' column headers and space filter, the next-run line,
  the templates' state, the checks' summary and tool chips, a job's progress and the link to Pilotage's projects.

## 1.82.0 (2026-12-06)

The new interface's Assistant space, Settings, Memory, Privacy and Usage, behind the flag (redesign step D9,
`docs/design/redesign/maquettes/pages/assistant/`). Open the app with `?ui=next` to see it; without the flag nothing
changes.

- **What changed:**
  - **One sub-navigation for the four pages** (`asstNext()`, `asstNav()` in `app.js`): the four pages, the current one
    open on its sections, each section with its word on its state (the notes the old menus showed, now shared through
    `setNotes()` and `memNotes()`, and new ones for Privacy and Usage). From 1440 px it is a column beside the page;
    below, a bar: the pages, then the current page's sections as chips that scroll sideways. On a phone the four pages
    share one row and every entry is 44 px.
  - **The moves of ux-architecture §5, in the navigation:** *Search and documents* (Settings › Library and memory) and
    *Learning* show under Memory, *Sign-in and permissions* (Settings › Security) under Privacy, *Budget limits*
    (Settings › Model and budget, on its Budget tab) under Usage. Each opens its Settings section as before; the
    navigation and the sidebar stay on the page it now belongs to. Routes, views, ids and loaders are unchanged.
  - **Privacy and Usage** become sections (their blocks moved into a wrapper each, never copied) that the navigation
    scrolls to; the navigation and the address follow the scroll. Usage gains a « Change the limits » button and
    Privacy a link to Sign-in and permissions.
  - **The page head** is the socle's top bar: the page › the section as a breadcrumb, the page's search on the right.
    The page descriptions are hidden (Settings' shows with the technical details), and so is Usage's link to Pilotage,
    which is in the sidebar.
  - **Settings:** the health band above the section; each group a card of rows, the label and help on the left and the
    control on the right at `--asst-ctl-w` when the column is wide enough (a container query), a tick box on the
    right; the advanced settings folded at the card's foot; the Save bar the socle's floating bar on `--popover`.
  - **Settings › Essentials › Appearance:** **Interface** (New (preview) / Classic; Classic reloads through `?ui=old`,
    on the same page) and **Show technical details** (`html.show-tech`, kept on this device). The first was D1's
    leftover, the second D5's.
  - All of it in one section at the end of `app.css` (`ui-next: assistant (D9)`), every rule under `.ui-next` and inside
    one of the four views, sizes from the tokens; `--asst-nav-w`, `--asst-form-w`, `--asst-ctl-w` and `--asst-find-w`
    are defined there. No icon added: the navigation uses icons already in `icons.js`. Every id, `data-*` attribute and
    hook class is kept; the old interface's menus and chips are drawn as before.
  - FAQ, both languages: *The new interface, in preview* gains *Settings, Memory, Privacy and Usage*.
- **Tested** (each new check failed before the change and passes now):
  - `tests/more/ui_assistant.php` (new): the section is there once, at the end; every selector in it needs `.ui-next`
    and one of the four views; font sizes, radii and gaps from the tokens, no length over 2 px, no rem, no duration
    and no colour literal outside its token block, whose tokens are its own; the 1440 / 760 px breakpoints, the
    container query of the rows and the Save bar; every id of the four pages still in `app.html` and none of D9 there;
    the old menus still drawn; `asstNext()` only under the flag and the six hand-overs guarded; every icon in the
    sprite and every word in `fr.js`; the Appearance switches; the blocks moved, not copied.
  - `tests/browser/assistant.mjs` (new): without the flag, 21 computed styles of 80 parts of the four pages at 1280 and
    390 px in light and dark equal those captured before the change (`assistant-old.json`), and nothing of D9 is drawn;
    under the flag at 1440, 1024 and 390 px, light and dark, on each page: the four pages, the current one open on its
    sections with the address's entry current and the breadcrumb; a column at 1440, a bar below; the sidebar lighting
    the page; nothing sideways; text at 4.5:1; the focus ring on an entry reached with Tab; 40 px targets on a phone.
    Then the actions: a Settings entry, a page, Memory › Learning, Privacy › Journal (and the scroll spy back up),
    Privacy › Sign-in and permissions, Usage › Change the limits, Show technical details across a reload, Classic and
    back.
  - It runs in `tests/browser/run.mjs` before the flows; the flows, run with `TALIXIO_TEST_UI=next`, pass unchanged.

## 1.81.0 (2026-12-06)

The new interface's People and Mail, behind the flag (redesign step D12, `docs/design/redesign/maquettes/pages/fichiers/contacts.html`).
Open the app with `?ui=next` to see them; without the flag nothing changes.

- **What changed:**
  - **People** is a list with a detail. The head is the socle's top bar (56 px, 52 px on a phone): the title, a count
    (« 3 people ») and **New contact** as the primary action with its icon. Under it, the search with its icon and the
    intro line; then the contacts in a card of 48 px rows under column heads: initials, name and address, company,
    last exchange. The selected row is on `--brand-soft`.
  - **The contact's card** (`#person`) is a column of `--inspector-w` on the right, sticky under the bar: a head with
    the title and a close button, then the person (initials, name, company), **Ask** (primary), **Edit** and **Write
    an email** (it opens the chat with a prepared first line), the details as key/value rows (email and phone are
    links), *What you know*, and the recent emails, documents and conversations as row links (a document opens in the
    reader). The form (the same fields and names) shows only under **Edit** or **New contact**; Cancel goes back to the
    card. From 1280 px the first contact opens by itself; after a delete, or once you close the card, it stays closed.
  - **Mail** follows the same pattern, since it has no mockup of its own: the bar with « 3 to handle » and **Check
    now**; the help line and the **show handled** switch above the list; one card per group (To answer, To do, To read,
    Low priority) with its count, each email a row button: initials, sender, time, subject, summary, a due badge in
    red and *Handled* in grey. A row opens the email in the detail (`#mail-detail`, new): subject, sender and address,
    the summary and the text quoted under it, how it was sorted, its group (the same select, which teaches the sorter)
    and the actions: **Prepare a reply** (primary for To answer), **Done** or **Reopen**, **Make it a task**.
  - The empty states are the socle's: no mailbox (with **Connect a mailbox**), sorting off (with the mailbox settings),
    nothing waiting or not checked yet (with **Check now**), no one yet, no match.
  - **On a phone** (760 px and less): two-line rows of 56 px, no column heads, company or intro; New contact and Check
    now become 44 px icon buttons; the card or the email covers the screen with a back arrow, every target 44 px.
  - `loadMail()` keeps its signature and request (D6 builds on it): under the flag it hands the answer to
    `mailListNext()`; the old rows' handlers moved to `mailWire()`, which both interfaces use. `loadPeople()`,
    `openPerson()` and `showPerson()` branch the same way (`peopleListNext()`, `personNext()`, `personWire()`);
    `peopleNext()` and `mailNext()` reshape the two heads once, next to the other steps' init calls.
  - All of it in one section at the end of `app.css` (`ui-next: mail and contacts (D12)`), every rule under `.ui-next`
    and inside one of the two views, sizes from the tokens; `--contact-avatar`, `--contact-avatar-lg`,
    `--contact-row-h`, `--contact-row-h-mobile`, `--contact-col-last`, `--w-contact-search` and `--mail-avatar` are
    defined there, and the detail uses D8's `--inspector-w`. `reply` joins `icons.js`, built with
    `web/vendor-src/lucide/build-icons.mjs`. Every id, `data-*` attribute and hook class is kept; `app.html` is
    unchanged.
  - FAQ, both languages: *The new interface, in preview* gains *People and Mail*.
- **Tested** (each new check failed before the change and passes now):
  - `tests/more/ui_mail.php` (new): the section is there once, after D3's, and closes its braces; every selector in it
    needs `.ui-next` and `#view-people` or `#view-mail`; font sizes, radii and gaps from the tokens, no length over 2 px,
    no rem, no duration and no colour literal outside its token block; none of its tokens is a scale token or another
    step's; the detail uses `--inspector-w`, the heads the top bar's heights, the 760 / 1279 px breakpoints; every id
    of the two views still once in `app.html`, the old markup unchanged; `loadMail()`'s signature and request, and
    `mailWire()` in the old rows; the new code only under the flag, its init beside the others; every icon it uses in
    `icons.js` (`reply` included) and every string in the French dictionary.
  - `tests/browser/mail.mjs` (new): without the flag, the computed styles of 25 parts of People and 17 of Mail in light
    and dark equal those captured before the change (`mail-old.json`); under the flag at 1440, 1024 and 390 px, light
    and dark: the rows and their initials, the bar's height and primary action, the company column on a computer and
    not on a phone, the card's parts and its links, the detail at `--inspector-w` against the right edge (full screen
    with a back button on a phone), nothing wider than the screen, contrast of at least 4.5:1, 40 px targets and 56 px
    rows at 390, the focus ring; and at 1440 the real actions: edit and save, a new contact, delete with its
    confirmation, the search and its empty state; changing an email's group, Done, show handled, Reopen, Make it a
    task (the task dialog opens with the subject), Check now, and the three empty states.
- **Left for later** (`docs/ROADMAP.md`, *Interface redesign*): the « À traiter » inbox (D6), an email's full text and
  thread, the mockup's contact filters and sorting, photos or colours for avatars, the socle's dialog for deleting a
  contact.

## 1.80.0 (2026-12-06)

The new interface's Apps view, sign-in screen and the assistant's mark beside an answer, behind the flag (redesign step
D13, `docs/design/redesign/maquettes/pages/fichiers/apps.html` and `socle/logo/`). Open the app with `?ui=next` to see
them; without the flag nothing changes, apart from the two fixes below.

- **What changed:**
  - **The Apps list:** the head is the socle's top bar (Apps, « Made from the chat », then Add an app from a file and
    Ask the assistant for app ideas), the sentence under it. The apps are a grid of cards: a Lucide tile chosen from the
    app's emoji (`appIconName()` in `app.js`), the name, what it does, **what it reads** (a host, a folder, a connector,
    your tasks or calendar; « Will read » while it waits) and its space with when it changed. An app waiting for
    approval has the « Waiting for approval » status with its hand and a dimmed tile. The examples are dashed cards
    with **Try**, the store's items take tiles, and the empty state is the socle's.
  - **What an app reads** comes from a new `reads` field of `GET api/apps` (`Apps::reads()`): each source's kind and its
    host, folder or connector, once each, never a full address, a path or a query.
  - **An open app** fills the whole main area under its own top bar: back, the tile, the name and the space, then
    Change in the chat, Share, Submit to the store and Delete with Lucide icons (icons only below 1280 px, with their
    names kept for screen readers); the frame has no border or corner. An app waiting for approval is the socle's
    approval card: its status, what it will read with an icon per source, the code folded, Approve as the primary.
  - **The sign-in screen:** the sprite's « T. » logo at 48 px, the name in Geist at the largest step, the card on
    `--card` over the calm surface, the field at `--h-input` and a full-width primary button (44 px on a phone). The
    `ui-next` class is set by the first lines of `app.js`, so the screen has the new look the first time it shows,
    from `?ui=next` or from the choice stored on an earlier visit (`loginNext()` puts the logo in).
  - **The assistant's mark:** the « T. » logo (28 px) beside each answer, in the margin of the reading column, from
    1024 px (D5's leftover); not on a phone, where there is no room.
  - **Fixed, in both interfaces:** on an app waiting for approval, Approve, Change in the chat, Share and Delete did
    nothing (`openApp()` stopped on the missing frame before it set them); the store was listed twice when the list
    loaded twice at once.
  - **The installed app (PWA)** already uses the socle's « T. » teal icons since D1; they and the manifest are now
    pinned by a test, unchanged.
  - All of it in one section at the end of `app.css` (`ui-next: apps and login (D13)`), every rule under `.ui-next` and
    inside `#view-apps`, `#login` or the chat's `.msg-logo`, sizes from the tokens; `--app-tile`, `--app-card-min`,
    `--list-max` (the socle's), `--w-login` and `--logo-avatar` are defined there. No icon was added to `icons.js`.
    Every id, `data-*` attribute and hook class is kept; the old interface's markup is unchanged.
  - FAQ, both languages: *The new interface, in preview* gains *Apps, the sign-in screen and the assistant's mark*.
- **Tested** (each new check failed before the change and passes now):
  - `tests/more/ui_apps.php` (new): the section is there once, after D8's, its braces closed; every selector in it needs
    `.ui-next` and the Apps view, the sign-in or the chat's mark; font sizes, radii and gaps from the tokens, no length
    over 2 px, no rem, no duration and no colour literal outside its token block; its tokens are its own (none of the
    scale, none of another step); the open app's frame fills the view; every id of the sign-in and the Apps view still
    in `app.html`, the old sign-in mark and the old cards, bar and frame still built; `appsNext()`, `loginNext()` and
    the mark only under the flag, every icon they use in `icons.js`; the store listed once; the PWA icons byte for byte
    the socle's and the manifest unchanged; `Apps::reads()` gives hosts, folders and connectors, never a path or a query.
  - `tests/browser/apps.mjs` (new): without the flag, 37 computed styles of the list, an open app, an app waiting and
    the sign-in in light and dark equal those captured before the change (`apps-old.json`), and no mark beside an
    answer; under the flag at 1440, 1024 and 390 px, light and dark: the sign-in shows with the flag already on (from
    `?ui=next` and from the stored choice), the logo, type, surfaces and focus ring, a wrong password and signing in;
    the cards with tiles, what they read, their space and the waiting status; the head as one top bar with its two
    actions; the store once; the grid's columns; an open app's bar and its frame filling the main area down to the
    window (or the bottom bar); the approval card, Approve and Delete; Share, Change in the chat and the back button;
    the mark beside an answer (none on a phone); Try on an example, Add from a file and the empty state; nothing wider
    than the screen, a contrast of at least 4.5:1, every target at least 40 px at 390.
- **Left for later** (`docs/ROADMAP.md`, *Interface redesign*): the admin page (its own `admin.css`), the PWA icons the
  socle has no source for, the open app's « À propos » inspector and « ⋯ » menu, the kit's palette inside the frame,
  the approval card's « does / does not » fields, the phone's answer head logo and the rail's brand mark.

## 1.79.0 (2026-12-06)

The Files page of the new interface, behind the flag (redesign step D8,
`docs/design/redesign/maquettes/pages/fichiers/fichiers.html`). Open the app with `?ui=next` to see it; without the
flag nothing changes.

- **What changed:**
  - **The toolbar** is the socle's top bar (56 px, 52 px on a phone): the folder path with `›`, the search, the layout
    switch as a segmented control, **View**, ⋮ and **New**, all with Lucide icons. `libNext()` in `app.js` swaps the
    old drawings for the sprite's icons and `libSvg()` does the same in the tree and the rows, so every id, label and
    handler stays. Ticking a file puts the selection bar, on the brand's soft colour, in the toolbar's place.
  - **The tree** is a column of `--tree-w` (232 px) with a rule on its right, its entries 32 px high, the current
    folder on the hover grey with a border; the **preview pane** is a column of `--inspector-w` (344 px).
  - **The list** is a card of 48 px rows: checkbox (always shown), the socle's type badge (`.ft`: PDF, DOC, XLS, IMG,
    or grey for text and notes; `fileFt()` picks it, three-letter labels), name, size, date, by, and the ⋯ menu, always
    shown. Download moves into that menu where there is one. Type is the badge now (sorting by type stays in
    **View**); « By » gives way below 1280 px and beside the preview pane, and with the tree and the preview pane both
    open the date goes below 1500 px and the size below 1280 px, so the name keeps its room. Folders get a bordered
    folder tile.
  - **Tiles:** a calm top with the badge in its middle (the thumbnail for pictures and PDFs).
  - **The reader** opens in the middle of the window, over the scrim (`--overlay`), full screen with **Full screen**
    or on a phone; its body is on the calm surface, the document at the reading width (`--reading-w`, 720 px).
  - **Milkdown** takes the socle's theme: the note is a page on the card colour with a border and a shadow, in Geist,
    headings on the type scale (24, 20, 16 px), links in the brand colour, its menus and toolbar as popovers. The
    vendored `milkdown-7.22.3.css` is not edited: the overrides are in `app.css`.
  - **On a phone:** two-line rows of 56 px (size and date underneath), 44 px buttons in the bar and the reader, only
    the current folder in the bar (⌃ goes up).
  - All of it in one section at the end of `app.css` (`ui-next: files (D8)`), every rule under `.ui-next` and
    `#view-library` or `#viewer`, sizes from the tokens; new tokens there: `--tree-w`, `--inspector-w` and
    `--reading-w` (the socle's values), `--w-viewer`, `--w-filter`, `--row-h`, `--row-h-mobile`, `--ft-size`,
    `--ft-size-sm`, `--tile-badge`, `--h-tile-thumb`, `--ft-foreground` and the column widths `--col-*`.
  - Upload, rename, move, delete and their confirmations are unchanged.
  - FAQ, both languages: *The new interface, in preview* gains Files.
- **Tested** (each new check failed before the change and passes now):
  - `tests/more/ui_files.php` (new): the section is there once, after D3's; every selector needs `.ui-next` and the
    library or the reader; font sizes, radii, gaps, paddings and margins from the tokens, no colour, length or
    duration written out, custom properties only in `:root.ui-next`; `--inspector-w` and `--reading-w` equal the
    socle's and no scale token is redefined; the reader's scrim and reading width; the library's and reader's ids in
    `app.html`, the old toolbar's inline icons and « ＋ New »; the classes `app.js` builds the rows and tree with;
    the vendored Milkdown CSS, script and licence byte for byte (SHA-256); `libNext()` only under the flag, the five
    badge classes, every icon it names in `icons.js`.
  - `tests/browser/files.mjs` (new, in `run.mjs` after `shell`): without the flag, 42 computed styles of the library
    and the reader (list, tree, rows, editor) in light and dark equal those measured before D8 (`files-old.json`);
    under the flag at 1440, 1024 and 390 px, light and dark: the files listed with their type badge in the type's
    colour, Lucide icons only, the toolbar at the top bar's height, every ⋯ visible, the tree at `--tree-w` (none on
    a phone), nothing wider than the screen and no row end cut, 40 px targets and 56 px two-line rows on a phone,
    text at 4.5:1, a visible focus on a row, a toolbar button and the reader's close; the reader as a centred overlay
    over the scrim (the whole screen on a phone), Ask first, its body on `--sc-muted`; Milkdown in Geist with the
    heading at `--fs-6`, a page on `--card` no wider than `--reading-w`; an edit saved from the reader; an upload
    through the page's own input, the selection bar on `--brand-soft` in the toolbar's place, the tiles.
- **Left for later** (`docs/ROADMAP.md`, *Interface redesign*): the filter field inside the list, the reader's
  actions in its title row, the inspector's content and tablet drawer, the tree's shared links and recent changes,
  the page navigator and document thumbnails, Milkdown's colours named from the new tokens.

## 1.78.0 (2026-12-06)

The new interface's Tasks page, behind the flag (redesign step D7, `docs/design/redesign/maquettes/pages/taches/`).
Open the app with `?ui=next` to see it; without the flag nothing changes.

- **What changed:**
  - **One bar:** the title, the six modes (Today, Board, List, Week, Month, Overall order) as underlined tabs, then
    Changes, Trash and New task; a line below, then the space, the search and Filters. Filters now opens the tag and
    priority filters at every width (the phone's disclosure, `#board-filters.open`); the search stays in view.
  - **Board:** at 1024 px and wherever the columns do not fit, the board (`#board`) is the one sideways scroller: each
    row of spaces is a grid of columns `minmax(200px,1fr)` aligned from row to row, each column snaps, no row has a
    scrollbar of its own, and the space's name stays in view. Neutral cards, P1 and P2 as danger and warning badges,
    the others neutral; a dot of the status colour in each column head; Blocked is no longer red. On a phone, one
    column at a time with the next peeking (mandatory snap) and the card menu at 44 px.
  - **Today:** flat sections under a title and a line, a round 18 px check on a larger target, the agenda in a card on
    the right (below from 1279 px down), timeline items with an inset rail. On a phone a task's meta line never starts
    with a « · »: each part is kept whole and a line may break only after a dot.
  - **List, Week, Month, Overall order:** List's quick filters as a segmented control and a custom 44 px tick box on a
    phone; Week's tray, blocks and day heads, Month's cells (other months' numbers readable) on the tokens.
  - **Dialogs:** the editor (`#card-dialog`), the move sheet and the Trash and Changes dialog take the popover surface;
    on a phone every field, button and toolbar button in them is 44 px.
  - Every target of the page is at least 44 px on a phone; text reads at 4.5:1 in light and dark (the quick-add « + »,
    the code, P3 and tags were below).
  - All of it in one section at the end of `app.css` (`ui-next: tasks (D7)`), every rule under `.ui-next` and the
    view or one of its dialogs, sizes from the tokens; `--board-col-min`, `--w-agenda`, `--w-tray`, `--w-search`,
    `--w-progress`, `--tck`, `--rail`, `--h-row` are defined there with the mockup's values. No markup, id, data hook
    or script change; drag and drop, ordering and saving are untouched.
  - FAQ, both languages: *The new interface, in preview* gains the Tasks page.
- **Tested** (each new check failed before the change and passes now):
  - `tests/more/ui_tasks.php` (new): the section is there once, after D3's; every selector needs `.ui-next` and the
    Tasks view or one of its dialogs; font sizes, radii, gaps, paddings and margins from the tokens, no colour, no
    length over 2 px outside the token block; its tokens are the mockup's and none is a scale token; the breakpoints;
    the board's single scroller and its 200 px columns, sticky space names and snapping columns; the « · » rule;
    Blocked not red; the ids, modes and classes `app.js` and the tests use.
  - `tests/browser/tasks.mjs` (new): without the flag, the computed styles of every mode, the editor, the move sheet
    and the Trash dialog at 1280 and 390 px, light and dark, equal those captured before the change
    (`tasks-old.json`); under the flag at 1440, 1024 and 390 px, light and dark, for each of the six modes: shown,
    nothing wider than the screen, text at 4.5:1, a visible focus ring, on a phone every target ≥ 40 px and no line
    starting with a « · »; a task created from New task, the editor inside the window and closed with Escape; a
    status changed from the move sheet; at 1024 px one scroller with columns ≥ 200 px that snap and none per row; at
    1440 px a card dragged to Done and saved.

## 1.77.0 (2026-12-06)

The new interface's chat, behind the flag (redesign step D5, `docs/design/redesign/maquettes/socle/discussion.html`).
Open the app with `?ui=next` to see it; without the flag nothing changes.

- **What changed:**
  - **The thread:** one reading column (720 px, the socle's `--reading-w`) in the middle of the view. Your message sits
    on the calm surface, at most 560 px wide; the assistant's answer is plain text with no bubble. The line under each
    message (time, where it went, the actions) is smaller and wraps.
  - **The composer** is the socle's card, in the same column: the box on top, its buttons below it (Attach on the
    left; Dictate, Record and Send on the right), a ring when it has the focus, the Confidential and Secret borders
    kept. The bar's and the composer's buttons take Lucide icons (`chatNext()` in `app.js`, and `sendMode()` for
    Send / Stop); `audio-lines` joins `icons.js` for Record, built with `web/vendor-src/lucide/build-icons.mjs`.
  - **The approval card:** a « Waiting for approval » status with its icon and the time, the request as the card's
    title, « Show the details » still folded, and the actions at the foot with Approve as the primary, last. On a
    phone Approve comes first and spans the card. The request's number and tool are a technical detail.
  - **Steps:** the live activity line is the socle's dashed pill; a job's report and an approved action's result are
    the socle's folded card.
  - **Technical details** (`.tech`, an answer's model and tokens) are hidden unless `html.show-tech` is set (the
    owner's decision; there is no setting for it yet).
  - **On a phone** (760 px and less): the welcome block fits the screen (it was cut on the right at 390 px), its
    suggestions stack and wrap, and the bar's, the composer's, the messages' and the approval's buttons are 44 px.
  - The bar: the space's name and its channel on one line on a computer, two on a phone; the privacy badge is quiet
    while the space is Internal.
  - All of it in one section at the end of `app.css` (`ui-next: chat (D5)`), every rule under `.ui-next` and inside
    the chat view, sizes from the tokens; `--reading-w`, `--w-bubble`, `--h-status`, `--caret-w`, `--dur-blink` and
    `--wide-room` (the room a reply with a table or code takes beside the column) are defined there. Every id, `data-*` attribute and hook class is kept; the old interface's markup, icons and
    approval card are unchanged.
  - FAQ, both languages: *The new interface, in preview* gains *The chat*.
- **Tested** (each new check failed before the change and passes now):
  - `tests/more/ui_chat.php` (new): the section is there once, after D3's; every selector in it needs `.ui-next` and
    stays in the chat view; font sizes, radii and gaps from the tokens, no length over 2 px, no rem, no duration and no
    colour literal outside its token block; `--reading-w` is the socle's 720 px and none of its tokens is a scale
    token; the 760 px breakpoint, the `show-tech` rules, the welcome's width and the composer's layout; every chat id
    and hook class still in `app.html`; `chatNext()` only under the flag, every icon it uses in `icons.js`; an
    approval keeps `.what`, the folded arguments and `data-d` in both interfaces, and the old card is unchanged.
  - `tests/browser/chat.mjs` (new): without the flag, 22 computed styles of 32 parts of the chat (bar, thread,
    messages, approval, composer, welcome) in light and dark equal those captured before the change
    (`chat-old.json`); under the flag at 1440, 1024 and 390 px: the welcome inside the thread and the window with its
    suggestions whole, the two kinds of message, the composer's box above its buttons with Send last and six Lucide
    icons, the approval card's status and primary action (first and full width at 390), technical details hidden then
    shown with `html.show-tech`, nothing wider than the screen and a contrast of at least 4.5:1 in light and dark,
    every button at least 40 px at 390, and at 1440 the focus ring, Attach, Find and Quick capture still working.
- **Left for later** (`docs/ROADMAP.md`, *Interface redesign*): the conversation list and the inspector, approvals
  inline in the thread, the composer's note, the assistant's avatar, a setting for technical details.
- **Merge check:** `tests/more/ui_next.php` now checks that every step's section of `app.css` closes the braces it
  opens. Merging D5 after D4 had dropped the closing brace of D4's media query, which swallowed D5's rules on screens
  wider than a phone; the browser flows caught it, and this check failed on that file before the fix.

## 1.76.0 (2026-12-06)

The ⌘K palette and the « + New » button of the new interface, behind the flag (redesign step D4,
`docs/design/redesign/ux-architecture.md` §3.4, socle « side-actions »). Open the app with `?ui=next` to see them;
without the flag nothing changes.

- **What changed:**
  - **« + New » and « Search ⌘K »** under the context at the top of the sidebar (`paletteNext()` in `app.js`): on the
    icon rail they become square icon buttons with their names as tooltips; on a phone, where the sidebar is the bottom
    bar, they are the first two entries of More. The shortcut shown is ⌘K on a Mac, Ctrl K elsewhere.
  - **The palette**, opened by ⌘K / Ctrl+K anywhere (and closed by it), by the search trigger or by More → Search: a
    modal `<dialog>` whose field is a combobox driving a listbox of options in labelled groups: *Go to* (the 14 views),
    *Create*, *Conversations* (one per space, 5 until you type) and *Settings* (the 9 sections, 4 until you type).
    Typing filters, case and accents ignored, and the English names match in French too; Up and Down move (wrapping),
    Enter or a click opens, Escape closes, and the focus goes back to where it was. A centred panel on a screen, a
    full-screen sheet with a Close button at 760 px and less; it does not open over another dialog.
  - **The New menu** (new message, task, note, upload files, new contact, new space) holds the palette's create
    actions. Each goes to its view and does what that view's own button does (`#board-new`, Files' « New note » and
    upload, `#people-new`, the space editor): the forms save nothing without their own button; « New note », as in
    Files, creates an empty note in */Notes* and opens it in the editor. Nothing deletes or sends anything.
  - The palette is the app's own (`TalixioUI.command` in `ui.js`, about 120 lines), not Basecoat's `command.min.js`:
    that script expects Basecoat's markup and stylesheet, which the app does not load (tech-components §4). Nothing was
    vendored; nothing is loaded from outside the server.
  - All the styles in one section at the end of `app.css` (`ui-next: palette (D4)`), every rule under `.ui-next`, on
    the tokens; the palette's own sizes `--w-command`, `--h-command-input`, `--h-command-list`, `--command-top` and
    `--h-kbd` are defined there.
  - Strings in French: « Nouveau message », « Rechercher partout », « Rechercher ou aller à… », « Aucun résultat »,
    « Aller à », « Conversations », « Pilotage ».
  - FAQ, both languages: *The new interface, in preview* gains *Search everywhere (⌘K) and « + New »*.
- **Tested** (each new check failed before the change and passes now):
  - `tests/more/ui_palette.php` (new): the section is there once, after D3's; every selector needs `.ui-next` and the
    New menu's places outrank the generic menu rules; no colour, size or duration written out, the scale for type,
    radii, gaps and spacing; its tokens defined there and new; the full-screen sheet at 760 px; `ui.js` offers a
    combobox driving a listbox; no third-party script and no outside address; nothing in `app.html`; the block in
    `app.js` started only under the flag, with its shortcut; every label it passes to `t()` in `fr.js`.
  - `tests/browser/palette.mjs` (new, run after the flows): without the flag ⌘K / Ctrl+K open nothing and none of the
    new elements is in the page; under the flag at 1440 and 390 px, the triggers' place and names, ⌘K opening a modal
    dialog with the focus in its field, the combobox / listbox / option roles, groups and one active option, every view,
    the create actions, conversations and settings listed, the centred panel or the full-screen sheet, filtering (case
    and accents, the shown and the English name, the empty state), Up and Down with wrapping, Enter going to the view
    and the focus going back, a click on a conversation, Escape and ⌘K closing, the phone's Close button, the New menu
    inside the window with arrows and Escape, each New action opening its form, view or file picker, « new task » +
    Enter in the palette, nothing over another dialog, nothing loaded from outside.
- **Left for later** (`docs/ROADMAP.md`, *Interface redesign*): search results in the palette (messages, files, tasks,
  contacts), the `/` shortcut, the assistants and the setting-like actions, the magnifier and « + » in a phone's top
  bar, conversations by last activity, the field's focus ring, the inspector.

## 1.75.0 (2026-12-06)

The new interface's shell, behind the flag (redesign step D3, `docs/design/redesign/maquettes/socle/`). Open the app
with `?ui=next` to see it; without the flag nothing changes.

- **What changed:**
  - **Sidebar in groups:** Notifications at the top, then *Work* (Chat, Tasks, Files, People, Mail), *Automate*
    (Automations, Pilotage, Apps) and *Assistant* (Memory, Privacy, Usage, Settings), with Lucide icons. `shellNext()`
    in `app.js` moves the existing links into the groups and adds the four that only the More menu had, so every id,
    `data-view`, badge (`#notif-count`, `#pilot-rail-badge`) and handler stays as it was. The space switch, the account
    button and its menu, and the fold button keep their place and behaviour.
  - **Widths:** full sidebar (248 px) from 1280 px; icons only (64 px) from 761 to 1279 px, where the fold button is
    hidden; a bottom bar of five (Chat, Tasks, Notifications, Files, More) at 760 px and below, each entry at least
    40 px, More opening the rest from the bottom right. The account, space and assistant menus open beside the icon
    rail and inside the screen at every width.
  - The chat's topbar takes the socle's height (56 px, 52 px on a phone).
  - All of it in one section at the end of `app.css` (`ui-next: shell (D3)`), every rule under `.ui-next`, sizes from
    the tokens; the layout sizes `--sidebar-w`, `--sidebar-w-collapsed`, `--h-nav`, `--h-topbar`, `--h-topbar-mobile`,
    `--h-tabbar` are defined there with the socle's values. The old interface keeps its inline icons.
  - Two strings in French: « Travailler », « Automatiser ».
  - FAQ, both languages: *The new interface, in preview* gains the sidebar and the bottom bar.
- **Tested** (each new check failed before the change and passes now):
  - `tests/more/ui_shell.php` (new): the section is there once, after D1's; every selector in it needs `.ui-next`, and
    menu positions outrank `.space-menu`; font sizes, radii, gaps, paddings and margins from the tokens, no colour
    literal; its tokens equal the socle's and none is a scale token; the three breakpoints; the old inline icons still
    in `app.html`; `shellNext()` only under the flag; every icon it names is in `icons.js`.
  - `tests/browser/shell.mjs` (new): without the flag, the rail's layout at 1280, 1024 and 390 px equals the one
    measured on 1.73.0 (`rail-old.json`); under the flag at 1440, 1024 and 390 px, the sidebar's width and labels, the
    icons, every one of the 13 views reached from the sidebar or More and shown, nothing wider than the screen, the
    five bottom entries in one row and at least 40 px (More's entries too), a visible focus ring on a nav item, the
    account, space and More menus inside the screen (beside the rail at 1024 px), and the fold button.
- **Left for later** (`docs/ROADMAP.md`, *Interface redesign*): the pages' own headers, the ⌘K palette, « + New » and
  the inspector (D4), the Pilotage badge on a phone, the account menu's duplicated entries, presence on the avatar,
  menu items' look (D2), and two clippings seen in both interfaces (the chat's welcome at 390 px, the board at 1024 px).

## 1.74.0 (2026-12-06)

The new interface's components, still behind the flag (redesign step D2, `docs/design/redesign/tech-components.md` §4-6,
the look of `docs/design/redesign/maquettes/socle/`). Open the app with `?ui=next` to see them; without the flag nothing
changes.

- **What changed (under `?ui=next` only):**
  - **The type scale, a decision:** the owner validated the socle on 6 Dec, so the new interface takes its seven steps,
    `--fs-1…7` = 12/13/14/16/20/24/32 px, with its line heights, weights, the 44 px button (`--h-btn-lg`), the 36 px
    field (`--h-input`), icon sizes, ring and motion, all in `:root.ui-next`. Spacing, radii and the two button heights
    are the same in both interfaces. The old interface keeps its five steps. `tests/more/assess_f.php` now states both
    scales; `tests/more/ui_next.php`'s « nothing under `.ui-next` redefines the scale » became « only `:root.ui-next`
    sets the type steps; spacing, radii and button heights are never redefined ».
  - **Ported onto the app's own classes**, ids and hook classes unchanged: buttons (`.btn`, `.btn-primary`,
    `.btn-quiet`, `.small`), fields (text, text area, select: `--input` borders at 3:1, `--input-bg`, the ring on
    focus), tick boxes (`label.check`), cards, the count `.badge`, the status `.pill`s, `.seg`, tabs (underlined),
    tables (`.table-wrap`), the floating banner, empty states, menus (the `.space-menu` family: spaces, assistants, More,
    account; their positions untouched), dialogs (`<dialog class="dialog">`, on the popover surface over `--overlay`),
    the Install help sheet, and the toast.
  - **Added, with the socle's names**, for the next steps: `.btn-secondary`, `.btn-destructive`, `.btn-icon`,
    `.btn-link`, `.large`, `.radio`, `.switch` (`role="switch"`), `.badge-brand|success|warning|danger|neutral`,
    `.menu` / `.menu-item` / `.menu-label` / `.menu-sep`, `.popover`, `.tooltip`, `.dialog-head|title|desc|body|foot`,
    `<dialog class="sheet">` and `.sheet-grip`, `.skeleton`, `.progress`, `.empty-title|text`, `table.table`.
  - **Specificity:** the component rules are `:where(.ui-next) .x`, the weight of the app's own `.x`, so every more
    specific page rule (a menu's position, `.btn.danger`, the settings save bar…) still wins, and CLAUDE.md's menu trap
    cannot bite; only control borders, their focus and the toast are `.ui-next .x`. Every size is a token: no colour,
    length above 2 px or duration is written out in a `.ui-next` rule.
  - **The toast:** `toast()` keeps the one `#toast` (`role=status`, the « Undo » button, what the flows read) and, in
    the new interface, draws it as the socle's toast: an icon, the popover surface, bottom right.
  - **`ui.js`** (157 lines): tooltips on `[data-tooltip]` (hover or keyboard focus, `role=tooltip`, `aria-describedby`,
    hidden by Escape, a click or leaving), a popover placed under the button that opened it (`popovertarget` or
    `commandfor`), and `closedby="any"` on a dialog where the browser lacks it.
  - The combobox (a rich select) is not vendored: no screen needs one yet; it comes with the ⌘K palette (D4).
- **Tested** (each new check failed before the change and passes now):
  - `tests/more/ui_components.php` (new): every component above has a rule under `.ui-next`; those rules use tokens only
    (no colour, length or duration written out; font sizes, radii and gaps on the scale); under the flag the type scale
    is the socle's and its other sizes have the socle's values; spacing, radii and button heights are the same in both
    interfaces; the socle-only steps are used only under the flag; `ui.js` has the tooltip, popover and backdrop code;
    `toast()` keeps `#toast`.
  - `tests/browser/design.mjs`: without the flag, the computed styles of a primary, default and quiet button, the
    account menu and its item, the board's view switch, a dialog, a text area, a select, the toast, the count badge, a
    card, a table and the body, in light and dark, are those taken before this change (`tests/browser/old-ui-styles.json`);
    under the flag: the type scale, the account menu opened with the keyboard (arrows, End, Escape closes, focus back on
    its button), its look; the board's trash dialog keeps Tab and Shift+Tab inside, closes on Escape and gives focus
    back; `toast()` shows `#toast` with `role=status`, its text and an icon in the corner; a tooltip on focus and a
    popover under its button; text contrast at least 4.5:1 for the body, secondary text, the primary and default
    buttons and a menu item, in light and dark, computed from the page.
  - `tests/browser/run.mjs`: `TALIXIO_TEST_UI=next` runs the flows in the new interface (they all pass: 354).
- **Left for later** (`docs/ROADMAP.md`, *Interface redesign*): the combobox and the command palette (D4); tooltips on
  the app's icon buttons with the shell (D3); the two renamed tokens; the old `.chip`, `.count` and `.meter` and the
  pages' own field sizes, with each page.

## 1.73.0 (2026-12-06)

The new interface's foundations, behind a flag (redesign step D1, `docs/design/redesign/tech-components.md` §4-6). Open
the app with `?ui=next` to try it, `?ui=old` to leave it; without the flag nothing changes, except the app icon.

- **What changed:**
  - **The flag:** read at the top of `app.js` (no inline script: the page's CSP is `script-src 'self'`), kept in this
    browser for this instance (`<prefix>talixio.ui`), and shown as the class `ui-next` on `<html>`. `uiMode()` says which
    interface the page shows.
  - **Tokens:** shadcn/ui's names (`--background`, `--foreground`, `--card`, `--popover`, `--primary`, `--secondary`,
    `--muted-foreground`, `--border`, `--input`, `--ring`, `--brand`, `--destructive`, `--success`, `--warning`, the
    sidebar, status and logo colours, shadows) with the socle's values (`docs/design/redesign/maquettes/socle/tokens.css`):
    teal primary button, control borders at 3:1 (`--input`), in light, dark (Settings or the system) and with a space's
    colour as the brand. All under `:root.ui-next` in `app.css`. shadcn's `--accent` (hover grey) and `--muted` (calm
    surface) are `--sc-accent` and `--sc-muted` for now: the app's `--accent` and `--muted` mean something else in ~400
    rules. Under the flag the old tokens are fed from the new ones, so today's pages show the new palette and font.
  - **The scale is unchanged:** `--fs-*`, `--sp-*`, `--r*`, `--h-btn*` stay the only sizes. The socle's type steps
    (12/13/14/16/20/24/32 px) differ from the app's five: not changed here, left to D2 (`docs/ROADMAP.md`).
  - **Geist** and Geist Mono (`@fontsource-variable` 5.3.0, OFL), self-hosted in `web/public/vendor/geist-5.3.0/` with
    their licences, used only under `.ui-next`.
  - **Icons:** `web/public/icons.js`, the socle's Lucide subset (110 icons and the logo, lucide-static 1.88.0, ISC
    licence in `vendor/lucide-1.88.0/`), made by `web/vendor-src/lucide/build-icons.mjs`; `icon('name')` in `app.js`.
  - **`web/public/ui.js`** (98 lines, no dependency): arrow keys, Home and End in menus, tab lists and list boxes; Tab
    kept inside an open dialog; `TalixioUI.toast()`; a fallback for `command`/`commandfor` buttons. `app.js` loads it
    and `icons.js` only under the flag, from the same versioned address as itself (`v/<version>/`).
  - **Offline:** the service worker caches `ui.js`, `icons.js` and the two fonts.
  - **App icon (for everyone):** the owner's validated « T. » on a teal square (step E7) is now the favicon, the
    installed app's icons (any and maskable), the Apple touch icon and the notification badge; the manifest's theme
    colour is its teal (`#0f766e`). The logo drawn inside the app is unchanged until the shell is redone.
  - `vendor/milkdown-7.22.3.LICENSE.txt`: Milkdown's MIT licence, next to the files it covers.
  - FAQ, both languages: *The new interface, in preview* (new).
- **Tested** (each new check failed before the change and passes now):
  - `tests/more/ui_next.php` (new): the tokens under `:root.ui-next` in light, both darks (kept equal) and with a space
    colour, equal to the socle's values; no rule under `.ui-next` redefines the scale; Geist named only under the flag;
    the font files where `app.css` asks for them; the flag at the top of `app.js`, after `LSK`; `icon()`; `ui.js` and
    `icons.js` parse and are not in the page; the service worker's list; and, through the web server, `v/<version>/ui.js`,
    `v/<version>/icons.js` and both fonts served with their types.
  - `tests/more/vendoring.php` (new): every file and folder of `web/public/vendor/` has its version in its name and its
    licence beside it (one listed exception, `qrcode.js`); no outside address in `app.css`, `ui.js`, `icons.js`, and
    nothing loaded from outside by `app.html`.
  - `tests/browser/design.mjs`: without the flag nothing new is there; `?ui=next` sets the class, loads the two
    scripts and Geist, and is remembered; `icon()` draws a 16 px icon; the 14 views measured again under the flag (every
    button `--h-btn` or `--h-btn-sm`); a button reached with Tab has a 2 px ring in `--ring`; no request leaves the
    server; `?ui=old` turns it off for good.
- **Left for later** (`docs/ROADMAP.md`, *Interface redesign*): the type scale, the two renamed tokens, a Settings
  toggle, the flows under the flag, contrast and keyboard checks once components are restyled, `qrcode.js`'s name.

## 1.72.26 (2026-12-04)

The admin page's sandbox check was wrong, not the sandbox. On the Debian 13 server, the owner ran it by hand and got
`bwrap: execvp /bin/true: No such file or directory` (exit 1). CI's new smoke step got the same line on 6da02be. The
check was its own list of bubblewrap options, written apart from the real sandbox's, and it lacked the `/lib64` link
the real one makes on a merged-/usr system. So `/bin/true` could not be loaded, and every assistant read "the sandbox
cannot start".

- **What changed:**
  - The check is now `talixio sandbox-check`, run in the assistant's container (`Fleet::SANDBOX_PROBE`). It runs the
    real sandbox's command line (`Shell::argv`, with an empty command), so the two cannot drift apart again. The links
    into `/usr` are one function (`Shell::links`), which the local connectors' sandbox (`Mcp::sandboxArgv`) uses too.
  - Only bubblewrap's own failure (a namespace, a mount or a permission it was refused) counts as "cannot start" (exit 1).
    A program not found inside the sandbox (`bwrap: execvp …`), no bubblewrap, a sandbox turned off, or an image too old to
    have the check is "cannot be told" (exit 3 or other), and the admin page shows no warning.
  - The admin page: where the host does not restrict user namespaces, the row now ends with "see the FAQ, Several people
    on one server" instead of nothing. "Run install-stack.sh once" stays only where the host restricts them.
  - FAQ (*Several people on one server*, both languages): the check and the row's wording.
- **Tested:**
  - `tests/more/sandbox_probe.php` (new) failed before the change and passes now. It checks:
    - the probe is the real command line, with the `/lib64` link;
    - the execvp line is not "cannot start", and a refused namespace or mount is;
    - the owner's report, replayed here: the old option list fails with the same `execvp /bin/true` line, and
      `talixio sandbox-check` starts the sandbox;
    - the row's FAQ pointer.
  - `tests/more/fleet.php` now expects the new command and its exit codes.
  - Both suites pass here.
  - CI's smoke step runs the new check under the fleet's options, sandbox on, on both servers.
- **Not tried:** the Debian 13 server itself. After the update, its rows should show no warning; the owner can confirm
  with `docker exec talixio-<id> php /opt/talixio/bin/talixio sandbox-check`.

## 1.72.25 (2026-12-04)

A production failure after 1.72.24 was merged, on a Debian 13 server (user namespaces not restricted):
- An assistant moved to FrankenPHP looped on `talixio-web.sh: 23: exec: frankenphp: Operation not permitted`.
- Since 1.72.23, the admin page said "the sandbox cannot start on this server (run install-stack.sh once)" on every
  assistant with the sandbox on.

The suites did not see either problem: CI runs them as root with Docker's default capabilities, not the way the fleet
starts an assistant.

- **What changed:**
  - CI starts the app image as `Fleet::spec` does, in a new script, `tests/fleet-smoke.sh`, the last step of each job:
    - no capabilities, no new privileges, a read-only system, `/tmp` in memory and the image's own user;
    - the sandbox's seccomp profile, no AppArmor profile and its own `/proc` when the sandbox is on;
    - each server, sandbox off and on, must answer its health check within 90 s;
    - with the sandbox on, the admin page's check (`Fleet::SANDBOX_PROBE`, now a constant read from the image) must
      start, and its output is printed.
  - FrankenPHP: `deploy/docker/base.Dockerfile` copies the binary without the file capability the official image gives
    it (`cap_net_bind_service`, for ports under 1024; Talixio listens on 8080). An assistant's container has no
    capability to give it, so the kernel refused to run it. The build now stops if the copy still has one (`getcap`).
    This is the likely cause; CI must confirm it, below.
  - The admin page: a sandbox that cannot start now shows bubblewrap's own message. "Run install-stack.sh once" appears
    only where the host restricts user namespaces (`kernel.apparmor_restrict_unprivileged_userns=1`), the one case that
    script fixes. The probe kept from before this version is tried again so that its message is shown.
  - FAQ (*Several people on one server*, both languages): the row's message.
- **Tested:**
  - `tests/more/frankenphp_config.php` (the copy without the capability, the build check) and `tests/more/fleet.php`
    with `tests/more/stack_apparmor.php` (bubblewrap's message; the hint only where the host restricts, not on Debian 12
    or 13) failed before the change and pass now.
  - Both suites pass here.
  - The CI step was pushed alone first (6da02be), so its run shows the failure on 1.72.24's code. That run and this
    one are reported in the pull request.
- **Not tried:**
  - No Docker daemon in this session, so the smoke step has only run in CI.
  - Why bubblewrap fails on the Debian server is not known yet. CI's run with the fleet's options, and the probe's
    output from that server, will say.

## 1.72.24 (2026-12-03)

The pii browser flow still fails now and then (its rendered view stays on "Loading…"). The assessor's lead: the server
has no free worker or thread, so the preview request waits. That would be a production risk, not a test flake. This
release records what is needed to confirm or rule it out; nothing is fixed yet.

- **What changed:**
  - `src/InFlight.php`: with `TALIXIO_TEST_INFLIGHT` naming a folder, each request writes a file there while it is in
    PHP (method, address, start) and removes it when it ends. `web/router.php` calls it first, before the static files.
    Unset (production), it does nothing; the browser harness sets it.
  - When the pii flow's wait times out, its message now also lists the requests in PHP at that moment, with how long each
    has run, next to the browser's own list of requests still open (1.72.21).
- **What is known so far:**
  - The app keeps no `EventSource` or long poll open. The chat's answer is a stream that ends with the answer.
  - The browser suite drives one page.
  - The harness starts `php -S` without `PHP_CLI_SERVER_WORKERS`, so it serves one request at a time. FrankenPHP has 16
    threads (`TALIXIO_WEB_THREADS`).
- **Tested:** `tests/more/inflight.php` failed before `src/InFlight.php` existed. It now shows a request listed while it
  runs and removed when it ends, and nothing written without the variable. With the pii wait forced to time out here, the
  message read: `preview: api/files/1/preview at 213ms: 200 in 23ms; in flight at 710ms: none; in PHP: 0`. That forced
  timeout was reverted. Both suites pass.
- **Not tried:** a real failure (none since 1.72.21). The next one in CI will say whether the server was busy.

## 1.72.23 (2026-12-03)

Item 3 of the assessor's night plan: on Ubuntu 24.04 and later (`kernel.apparmor_restrict_unprivileged_userns=1`), the
kernel refuses user namespaces to a program without an AppArmor profile, so the sandbox's bubblewrap cannot start. Since
the sandboxed shell came, `install.sh` installs a profile for it; `install-stack.sh` (Docker) did not, and nothing said
why the shell failed.

- **What changed:**
  - `deploy/docker/install-stack.sh` installs the same profile as `install.sh` (`/etc/apparmor.d/talixio-bwrap`, then
    `apparmor_parser -r`), under the same condition: the host restricts user namespaces and has no profile for
    bubblewrap yet. The setting itself is never changed; a host without it (Debian) is left as it is. A profile AppArmor
    does not load is reported, and the install goes on.
  - The admin page: for an assistant whose container has the sandbox, the agent tries bubblewrap in the container once
    per start (`Fleet::list`, the answer kept with the start time in `sandbox-probe.json`). When it cannot start, the
    row says *the sandbox cannot start on this server (run install-stack.sh once)*. No bubblewrap in the image counts as
    unknown, not as failing.
  - FAQ (*Several people on one server*, both languages): the paragraph on this.
- **Tested:** `tests/more/stack_apparmor.php` compares the profile with `install.sh`'s, checks the script never writes
  the setting, and runs the block with the host's files in a test folder: the profile written and loaded on a
  restricting host; nothing done on a host that does not restrict, one without the setting, or one that already has a
  bubblewrap profile. `tests/more/fleet.php`: a failing probe (exit 1) is reported, it runs once per start, again
  after a restart, and exit 127 is unknown. These checks failed before the change (the block was missing; the list
  had no `sandbox_works`). Both suites pass here.
- **Not tried:** a real Ubuntu 24.04 host. In particular, whether the host's profile attaches to `/usr/bin/bwrap` run
  inside a container started with `apparmor=unconfined` is not verified; the row's warning is there to say so if it
  does not.
- **CI:** 1.72.21 passed on both jobs (php and FrankenPHP).

## 1.72.22 (2026-12-03)

Item 2 of the assessor's night plan: the request bodies still read whole into memory are read up to a limit, the
approach `Web::jsonBody` has used since 1.72.6. Before, any of these routes read whatever it was sent: the admin page
before signing in, the others once signed in or with an agent token.

- **What changed:**
  - `src/Body.php`, one shared reader: a body whose announced length is over the limit is refused, and none is read
    past the limit plus one byte, announced or not (chunked). `Web::jsonBody` uses it too.
  - The limits, each answered with 413 above it:
    - the admin page (`AdminWeb::MAX_BODY`): **1 MB**; its requests are small JSON (settings, a password), and it is the
      one reachable before signing in;
    - WebDAV `PROPPATCH` (`Dav::MAX_XML`): **1 MB**; its XML names a few properties;
    - a recording piece (`Web::MAX_RECORDING_PIECE`): **16 MB**; the recorder sends one every 5 s, about 20 KB at
      32 kbit/s;
    - an agent hook event (`Web::MAX_AGENT_EVENT`): **16 MB**; it carries the tool's input, such as a file the agent
      writes (the board keeps 8,000 characters of a message);
    - a job report (`Web::MAX_AGENT_REPORT`): **1 MB**; the listener sends the last 4,000 bytes of a log.
  - A check report (`/api/agents/check`) is read up to 1 MB and not refused: the board keeps its first 40,000
    characters, as before, and a long test output still reports.
  - Not changed: the routes that stream to a file (uploads, agent files, WebDAV `PUT`), and the space import, already
    read up to 1 MB.
- **Tested:** `tests/more/bodycap.php` sends each route a body one byte over its limit, with and without a
  `Content-Length`, and one under it. The 12 refusals failed before the routes used the reader (200, 207, 400 or 404,
  and a 16 MB recording piece was kept); they pass now, and the bodies under the limits go through as before. Both
  suites pass here, on `php -S`.
- **Not tried:** FrankenPHP (the next CI run).

## 1.72.21 (2026-12-03)

The CI run on 1.72.18, FrankenPHP job: the PHP suite passed whole, the agent-files check included (the 1.72.18 fix
works there). The browser suite failed one check (363 passed): the pii flow's rendered view, again.

- **What the 1.72.15 detail said:** the frame was not replaced and was not detached; it still showed "Loading…" after
  6 s. So the page's request for the rendered view (`api/files/<id>/preview`) had not answered. That route renders a
  Markdown note and marks its values: nothing slow, and it needs no model.
- **Not reproduced here:** neither with `php -S` alone nor with `PHP_CLI_SERVER_WORKERS=8` (requests served at the same
  time, as FrankenPHP does). The cause is not found.
- **What changed (test only, `tests/browser/flows.mjs`):** on failure, the error now also lists the preview requests
  (when sent, status, time taken, or still open) and every request still in flight. It tells a slow server from a
  browser with no free connection. The check is unchanged.
- **Tested:** the detail was checked by making the wait fail on purpose (then put back): "preview: api/files/1/preview
  at 158ms: 200 in 22ms; in flight at 6333ms: none". Both suites pass here.
- **Also (test only, `tests/run.php`):** a run of the PHP suite here failed 9 checks and stopped on a fatal error ("A
  space called "Clients Pro" already exists"), the first being "schedule once" ("scheduled task #3" where #1 was
  expected). The suite's data folder was named by its process id alone, and was removed only at the very end: 12 such
  folders were left in `/tmp` by earlier runs that were stopped, and this run had the process id of one of them, so it
  started on that run's database. The folder now has a random part too, a new first check says it did not exist yet,
  and it is also removed after a fatal error. The run that failed this way could not be repeated on purpose (it needs
  the same process id); the full suite passes again.

## 1.72.20 (2026-12-03)

A browser check that raced, found by the CI run on 1.72.17 (`php -S` job: 1 failed, 365 passed).

- **Why:** "agent knowledge: Learn again turns it back on" clicked Learn again on the webshop project, then waited for
  any project row that is not off. Another project's row already matched (counted here: 1 while webshop was off), so the
  wait returned at once and the check read the list before the click had acted.
- **What changed (test only, `tests/browser/flows.mjs`):** the wait names the webshop row. The check is unchanged.
- **Tested:** both suites pass here. The race was not reproduced here; the count above shows why the old wait could not
  wait.

## 1.72.19 (2026-12-03)

Two checks that Talixio's own log lines reach the server's log on each web server, at the assessor's request: the
admin page's log view and any incident review read them, and the Caddyfile keeps Caddy's own log at WARN.

- **What changed (tests only):**
  - `tests/more/servers.php`: five wrong passwords from one address must leave "WARN web: sign-in locked for …"
    (a `Log::warn` line) in the log;
  - `tests/more/agent_files.php`: the file over the agent limit must leave "INFO agents file: refused, … bytes
    announced" (a `Log::info` line, added in 1.72.16).
- **Why no fix:** in the CI run on 1.72.16, both kinds of line were already in FrankenPHP's log (`Log` writes to
  `php://stderr` on both servers, not through Caddy's logger). These checks keep it so.
- **Tested:** both checks failed with `Log` writing nothing (on purpose, then put back), and pass as it is. Both suites
  pass here, on `php -S`.
- **Not tried:** FrankenPHP (the next CI run).

## 1.72.18 (2026-12-03)

The cause of the FrankenPHP failure of "agent files: a file over the limit is refused", found from the detail 1.72.15
added (CI run on 1.72.15), and fixed.

- **Why:** the answer was `HTTP/1.1 200 OK`, `Content-Type: text/html`, with a body that began with PHP's own warning
  ("PHP Request Startup: POST Content-Length of 25000001 bytes exceeds the limit of 8388608 bytes"), then the expected
  `{"error":"file too large (25 MB at most)"}`. The log had "http_response_code(): Cannot set response code - headers
  already sent" at `src/Web.php`. PHP raises that warning while it reads the request, before `web/router.php` runs
  and turns `display_errors` off; FrankenPHP printed it into the answer, so the 413 could not be set. `php -S`, started
  from the command line, writes such warnings to its log instead. Any warning raised while a request is read does the
  same, from someone not signed in: more form fields than `max_input_vars` is another one.
- **What changed (`deploy/frankenphp/Caddyfile`):** `php_ini display_errors 0`, `display_startup_errors 0` and
  `log_errors 1`: PHP's warnings go to the log from the start of each request. `php -S` is unchanged.
- **Tested:**
  - `tests/more/frankenphp_config.php`: a new check for those three lines; it failed before the change.
  - `tests/more/servers.php`: a new check posts 1,100 form fields to `/api/login` (PHP's limit is 1,000) and expects a
    JSON answer without the warning, and not a 200. It passes on `php -S`, before and after (the warning was confirmed
    in its log); on FrankenPHP it is the replay, for the next CI run.
  - Both suites pass here, on `php -S`.
- **Not tried:** FrankenPHP (not run in this session); the next CI run shows whether both checks pass there.

## 1.72.17 (2026-12-03)

The agent hook's `send` mode no longer reports a send that did not happen, at the assessor's request.

- **Why:** on FrankenPHP (CI, 1.72.13 and 1.72.14), sending a file over the limit got a 200 that named no file; the
  hook exited 0 and told the agent "Sent to Talixio: , in .", though nothing was kept.
- **What changed (`deploy/agent-hook.sh`):** a 200 whose answer does not name the file is a failure: the hook says
  "not sent: the answer (200) did not name the file", with the answer's first 200 bytes, and exits 1. The server side is
  unchanged, and so is the check that expects its 413 ("a file over the limit is refused"): it still needs the size
  error, so it still fails on FrankenPHP until the cause is found.
- **Tested:** a new check in `tests/more/agent_files.php` sends a file to a stand-in server that answers 200 with
  `{"ok":true}`; it failed before the change (exit 0, "Sent to Talixio: , in .") and passes now. Both suites pass.
- **Not tried:** hooks already installed on agents' machines keep the old script until they are installed again.

## 1.72.16 (2026-12-03)

More detail for the FrankenPHP failure of "agent files: a file over the limit is refused" (1.72.15), at the assessor's
request: what the server saw, not only what curl got back. No behaviour changes; the check itself is unchanged.

- **Server (`src/Web.php`):**
  - when an agent file is refused for its announced size, the log says how many bytes were announced, and whether the
    request carried `Expect:`; a send with no `Content-Length` is logged too;
  - before setting any answer's status, if output has already started (`headers_sent`), the log says at which file and
    line: then the status cannot be set, which would explain a 200 in place of a 413.
- **Check (`tests/more/agent_files.php`), on failure only:** the send is repeated twice with `curl -v`, as the hook sends
  it and with `-H 'Expect:'`; each attempt records the request lines curl sent (POST, `Content-Length`, `Expect`), the
  answer's status line, headers and body; then the server log lines about the agent file, the status and PHP warnings.
- **Tested:** both suites pass here. The failure path was run here by making the check fail on purpose (then put back):
  with `php -S`, curl sent `Expect: 100-continue` in the first attempt and not in the second; both got the 413, and the
  log showed "refused, 25000001 bytes announced" with no "could not be sent" line.
- **Not tried:** FrankenPHP (not run in this session); the next CI run shows its detail.

## 1.72.15 (2026-12-03)

The CI run on 1.72.13: the `php -S` job passed (both suites). The FrankenPHP job failed one check in each suite. Neither
cause is found yet, and FrankenPHP cannot run in this session; both checks now say more when they fail. Neither check
is changed otherwise.

- **"agent files: a file over the limit is refused"** (PHP suite): with the detail added in 1.72.13, the send of a file
  1 byte over 25 MB exited 0 and printed "Sent to Talixio: , in .": the server answered 200 without a file name, and
  kept nothing (1 file, as before). With `php -S` the answer is a 413 with the error. On failure, the check now sends
  the file again with curl keeping the answer's status line, headers and body, and adds the server log's last lines.
- **"pii: … frame.waitForFunction: Timeout 6000ms exceeded"** (browser suite, 363 passed): the rendered view never
  showed the document's text within 6 s. It passed on FrankenPHP in the 1.72.10 run, and here, even with every API
  answer slowed by 1.5 s. On failure, the error now says whether the frame was replaced, and what the frame waited on
  and the current one show.
- **Tested:** both suites pass here; both diagnostics were checked by making each check fail on purpose (then put back).

## 1.72.14 (2026-12-03)

Three points of 1.72.13 made firmer after the assessor's review, before its CI run ended.

- **Why, and what changed:**
  - **Sandbox (a fix to existing behaviour):** a command-line file is judged by its real path alone: one under `/usr`
    (which the sandbox already shows) is never bound again, whatever link leads there, not only `/bin`, `/lib`,
    `/lib64` or `/sbin`; one that leads into the data folder is never bound. 1.72.13 skipped the `/usr` case only for
    those four links.
  - **rag:** the new check now names the right chunk: the Clause 7 chunk must score strictly higher than any other
    text. The old pass (with `php -S` here) depended on the order among four texts tied at 1.0; 1.72.13's check only
    compared the first two scores, whichever texts they were.
  - **Browser suite, root cause found:** Playwright's `unroute()` does not wait for a handler in flight. The board's
    poll, still fetching the real `/api/agents` inside the mock, was let go when the route was removed, and its
    `fulfill` then threw "Route is already handled", unhandled, which ended the suite on FrankenPHP. Reproduced here
    with a slow answer. 1.72.13 caught that one error in the handler; the flow now removes its routes with
    `unrouteAll({ behavior: 'ignoreErrors' })`, Playwright's remedy for it (no error in the reproduction).
    `behavior: 'wait'` was tried first: it left a later poll hanging, and six later flows failed waiting for
    `api/agents`.
  - **web2:** no variable of the image was involved; the cause was the PHP 8.3 path alone (1.72.13).
  - **web1 (seen once here):** "the app reads the last sign-in message … without the words of the address" looked for
    `555` in the whole answer, headers included; the test server's port that run was 45551. It looks in the body only.
- **Tested:** both suites pass here (PHP: 1 skipped; browser: 366). The `tests/more/mcpcwd.php` checks of 1.72.13 pass
  with the simpler rule.
- **Not tried:** FrankenPHP itself, as before; the CI run shows it.

## 1.72.13 (2026-12-03)

The second CI run (on 1.72.12) got through both suites: the sandbox works in the CI container. The PHP suite had 22
failures with `php -S` and 12 with FrankenPHP; the browser suite passed with `php -S` (366) and stopped with an uncaught
error on FrankenPHP. One cause is a bug in the app; the others are tests that had never met the image.

- **Why, and what changed:**
  - **Bug: no local connector could run in its sandbox on Debian trixie** (the image), nor be installed, nor could a
    sandboxed shell command that the tests start with `/bin/sh`. Where `/bin` is a link to `usr/bin`, the sandbox makes
    `/bin` that link, and `Mcp::sandboxArgv` then bound the command's `/bin/sh` read-only on top of it: bubblewrap stopped
    with "Can't mount on symlink destination /bin/sh" (6 checks). A path the sandbox already shows through such a link
    is no longer bound. And a command-line file is now judged by what it leads to: a link to a file of the data folder
    was bound read-only before, because only how the path starts was checked; it no longer is.
  - **rag: the cause is found, in the test.** Its fake embedding model gave every text naming a contract the same
    vector, so the right chunk tied at 1 with three others, and each engine's order among ties decided (sqlite-vec put
    others first). The fixture now gives the question and the right chunk a second meaning in common ("deadline"); a new
    check says the right chunk is the one best match, not a tie. Recall is unchanged.
  - **Tests that start a second PHP** pointed it at `/etc/php/8.3/cli/conf.d` for its extensions; the image has PHP 8.4,
    so that server ran without SQLite or curl (11 `web2` checks). They use PHP's own `PHP_CONFIG_FILE_SCAN_DIR` now.
  - **The CI test image** has `jq` (2 install checks merge settings with it) and lets git read the checkout, which
    belongs to the runner's user while the suites run as root (the C3 and `.dockerignore` checks found nothing tracked).
    The app image is unchanged.
  - **Fixtures adapted, now that bubblewrap is there:** the stand-in `npm` lives in the connector's home, which its
    sandbox shows (in a temporary folder it was out of sight, and the real npm ran); the "ask" shell check attaches a
    file that exists (file #1 did not, so the tool refused before asking, which is right).
  - **FrankenPHP speaks HTTP/1.1 only**, as `php -S` does: TLS, and so HTTP/2 and HTTP/3, stay with the Caddy in front.
    Each start logged that HTTP/2 and HTTP/3 were skipped, in the log the admin page shows (servers check: 5 lines kept
    after 40 requests, 3 allowed).
  - **Browser suite on FrankenPHP:** a mocked `/api/agents` answer could be fulfilled after its route was removed while
    the board was polling ("Route is already handled"). The mock now lets that one case go.
- **Tested:**
  - `tests/more/mcpcwd.php`, 2 more checks (`/bin/sh` is not bound over the `/bin` link; a link into the data folder is
    not bound, a script outside it still is); both failed before. bubblewrap is now installed in this session, so the
    sandbox checks of both suites ran here for the first time.
  - `tests/run.php`: "rag: the right chunk is the one best match" failed before the fixture change (four results at 1.0).
  - `tests/more/ci_workflow.php` (git and jq in the test image) and `tests/more/frankenphp_config.php` (HTTP/1.1 only):
    one check each, both failed before.
  - The 11 `web2` failures and the PHP warning came back here exactly when the test pointed at a missing
    `/etc/php/8.4/cli/conf.d`, and pass with the change.
  - The shell, npm and connector checks failed here once bubblewrap was installed, and pass with the fixture changes.
- **Not tried, or not found:**
  - FrankenPHP itself still has not run in this session. The HTTP/1.1 change and the browser fix are checked by the next
    CI run only; the Route error could not be made to happen here.
  - **"agent files: a file over the limit is refused"** failed on FrankenPHP only, with nothing on the script's error
    output. The cause is not found; the check now shows the exit code, both outputs and the files kept. Unchanged
    otherwise.

## 1.72.12 (2026-12-03)

The first CI run past the image build (on 1.72.10): the browser suite passed on both servers (366), FrankenPHP included.
The PHP suite failed on both servers, the same way, and stopped before `tests/more/` (so `servers.php` has not run in
CI yet). Each cause below is a difference between this session and the image that the suite had never met.

- **Why, and what changed:**
  - **The sandbox could not start** (18 checks, then an uncaught exception at `tests/run.php:3546` that ended the run):
    bubblewrap could not create its namespaces in a plain `docker run` on Ubuntu 24.04. The workflow now:
    - allows unprivileged user namespaces on the runner, as `install.sh` does for bubblewrap on a single server;
    - runs the PHP suite with what `Fleet::spec` gives a sandbox-on assistant: the sandbox's seccomp profile, no
      AppArmor profile, its own `/proc`.
  - **`TALIXIO_MANAGED=1` from the image** changed two messages (updates, local transcription) to their managed form.
    `tests/run.php` tests a single-server install, so it now clears it at the start; the managed side is tested in
    `tests/more/misc.php`.
  - **"recent changes: a muted folder is left out of the digest"** depended on timing: on a fast machine, files from
    earlier steps shared the second of the reference time and were counted (it was "seen failing once" in 1.70.0). The
    test now waits for the next second before setting it. The digest itself is unchanged.
  - **"rag: semantic search ranks the right chunk first"** failed in CI only, where sqlite-vec compares the vectors. The
    cause is not found: this session has no sqlite-vec, and fetching it here was refused by the session's safety check.
    The check's detail now says which engine ran, what each engine finds, and which vectors are stored, so the next
    CI run shows it. The check itself is unchanged.
- **Tested:** `tests/more/ci_workflow.php`, 2 more checks (the suite's security options, the runner's setting); both
  failed before. The PHP suite also passes here with `TALIXIO_MANAGED=1` set, as in the image.
- **Not tried:** the sandbox inside the CI container (the next run shows it); a fleet host on Ubuntu 24.04 or later:
  `install-stack.sh` does not install the AppArmor profile for bubblewrap that `install.sh` installs, so a sandbox-on
  assistant there may not start its sandbox (listed in `docs/ROADMAP.md`).

## 1.72.11 (2026-12-03)

The FAQ's FrankenPHP checksums are now one of two checks, not the only one.

- **Why:** the sha256 sums in *Installing Talixio* (1.72.8) were computed from a single download of each file. GitHub's
  published digests could not be read from this session, nor from the assessor's, to compare them.
- **What changed:** the FAQ (both languages) says so, and asks the owner to also compare the sum with the digest GitHub
  shows on the v1.14.0 release page, and to stop and not install the binary if they differ.
- **Tested:** `tests/more/web_systemd.php`, 2 more checks (one per language); both failed before the change.

## 1.72.10 (2026-12-03)

The image build stopped in CI, on both servers, before any test ran.

- **Why:** the first run of `.github/workflows/tests.yml` (on 1.72.8) failed at `apt-get install`: "Unable to locate
  package diversion", "by", "from". To list the Debian packages FrankenPHP's libraries need, the build asks `dpkg -S`
  which package owns each library. On Debian trixie, for a path that usr-merge diverted
  (`/lib/x86_64-linux-gnu/libreadline.so.8`), `dpkg -S` succeeds but prints only "diversion by libreadline8t64 from: …"
  lines. The build took that line for a package name, and never tried the other paths. The FrankenPHP image build was
  never run before CI (this session may not build it).
- **What changed:** `deploy/docker/base.Dockerfile` skips the "diversion" lines and tries the library's path, its real
  path, then `/usr` + its path, until one names a package. A library no package owns still stops the build.
- **Tested:** `tests/more/frankenphp_config.php`, 3 more checks that run the build's own lookup lines with a stand-in
  `dpkg` answering like trixie's: before the fix, the readline library came out as "diversion by libreadline8t64 from";
  after, as `libreadline8t64`.
- **Not tried:** the image build itself: CI builds it on the next push.

## 1.72.9 (2026-12-03)

FrankenPHP step 1: the admin page moves one assistant at a time to FrankenPHP, and back. **The default does not
change:** every assistant stays on `php -S` until the admin moves it.

- **Why:** step 2 waits for the owner's assistants to run one version on FrankenPHP without a regression. Until now the
  only way was the whole server (`TALIXIO_WEB_SERVER`); this lets the owner try it on one assistant first.
- **What changed:**
  - Admin page, Actions → *Web server…*: a checkbox *FrankenPHP for this assistant*. Modelled on the 1.70.0 sandbox:
    `fleet.json` stores `web_server` (`php` or `frankenphp`) for each assistant, the fleet agent's new
    `POST /instances/<id>/web-server` sets it (anything else is refused), and the admin log records it.
  - `Fleet::spec` only reads it: `frankenphp` adds `TALIXIO_WEB_SERVER=frankenphp` to the container's environment;
    `php`, a missing setting or an unknown value add nothing. So an assistant on php keeps its container exactly as it
    was: the upgrade rebuilds no one.
  - Like the sandbox, the change applies when the container is made again (*Rebuild the container*, or the next
    update). The row says *web server: FrankenPHP*, and *applies when rebuilt* while the running container differs.
  - New, adopted and transferred assistants start on `php`. The person cannot change it: it is in the container's
    environment, not in their Settings.
  - FAQ (*Several people on one server*, both languages): a new section, *The web server, assistant by assistant*.
- **Tested:** `tests/more/web_server_switch.php`, 21 checks: the spec with each value (and the same spec hash for php
  and no setting), the setter's checks, new assistants, the list, the agent and admin routes, the admin page and the
  FAQ. Before the change, 13 failed.
  `tests/more/sandbox.php` is adapted: its route pattern now allows `web-server` after `sandbox` in the action list,
  and the admin page's passthrough list may name `server` after `on`.
- **Not tried:** a real assistant rebuilt on FrankenPHP: this session does not run FrankenPHP (that is the CI's job,
  `.github/workflows/tests.yml`, and the owner's trial).

## 1.72.8 (2026-12-03)

FrankenPHP step 1c, continued: GitHub Actions runs both suites against both web servers, and the check of every
program the app starts found two that missed a key saved in the app. **The default web server does not change:**
assistants still run on `php -S`.

- **Why:** the owner chose GitHub Actions to run FrankenPHP, which this session may not run. The owner has also
  adopted FrankenPHP (step 2), dated 2026-12-03 in `docs/design/frankenphp.md`; step 2 starts only after step 1 is
  merged and the owner's assistants have run one version on FrankenPHP without a regression.
- **What changed:**
  - `.github/workflows/tests.yml`, on pull requests and pushes to `main`:
    - one job per server, `php` and `frankenphp`; neither cancels the other;
    - builds the dependencies image (whisper.cpp, signal-cli and Claude Code left out) and the app image;
    - runs `tests/run.php` with `TALIXIO_SLOW=1` and the browser suite inside the image, with `TALIXIO_TEST_SERVER` set
      to the job's server;
    - its token can only read the code; there is no `pull_request_target` and no secret; `actions/checkout` is pinned
      by commit (v5.1.0);
    - no step may fail quietly.
    Making the `frankenphp` job required for merging is a branch setting the owner chooses.
  - `tests/browser/run.mjs`: with `TALIXIO_REQUIRE_BROWSER=1` (the CI), a missing Playwright is a failure, no longer a
    SKIP that passes.
  - **A delegated Claude Code session** (`ShellClaudeCli`, the conductor's background `claude -p`) now gets the same
    environment as the chat's Claude Code:
    - the API key saved in the app (lost since 1.72.4, which took the saved keys out of the process environment);
    - an AI account's subscription token instead of the API key (never passed before, although the class said so);
    - never a billing key (they were passed before).
    The environment is built in one place, `ClaudeCodeProvider::childEnv()`.
  - `sudo talixio signal …` on a single server read the Signal number from `talixio.env` only. A number saved in
    Settings never reached it. It now goes to the app's own `signal` command, which reads both, as the container does.
  - The FAQ (*Installing Talixio*, both languages) and `README.md` say that FrankenPHP on a single server is **not
    tested** yet. The FAQ gives FrankenPHP 1.14.0's static binary to install by hand, with its sha256 for x86_64 and
    arm64. Those two sums were computed here from one download of each file: GitHub's own published digests could not
    be read from this session to compare. The installer still never downloads it, and the check still refuses a
    binary whose PHP fails.
  - `docs/design/frankenphp.md`: the owner's decisions of 2026-12-03 are recorded (adopted, the build route, CI in
    GitHub Actions).
- **The check of every program the app starts,** for keys saved in the app:
  - The app's own commands (`bin/talixio job`, `index`, `browser-proxy`, `claude-login`, `connector-install`,
    `embeddings-pull`) load the saved settings themselves (`Config.php`, `Settings::apply`).
  - Programs that get their values as arguments, not from the environment:
    - signal-cli (`Signal.php`, `Cli.php` `signal`);
    - whisper and ffmpeg (`Transcriber.php`);
    - the browser (`Browser.php`), the shell sandbox (`Shell.php`, `--clearenv`), MCP connectors (`Mcp.php`, their own
      variables) and the Claude login (`ClaudeLogin.php`).
  - The scripts in `deploy/` (the agent hook and listener, the launcher, the backup, the updater) run outside the app,
    with their own environment.
  - Two missed a saved key: `ShellClaudeCli` and `deploy/talixio-cli` `signal`, both fixed above.
- **Tested:**
  - `tests/more/ci_workflow.php`, 11 checks: the workflow's triggers, token, pins, both servers, no hidden failure, and
    the browser suite failing without Playwright when required. Before the change, 8 failed.
  - `tests/more/threadsafe.php`, 5 more checks, run through a stand-in `claude` that records its environment: the saved
    key, no billing key, the subscription token; and the wrapper's `signal`. 4 failed before the change (the fifth
    only checks that the session starts).
  - With `TALIXIO_SLOW=1` on `php -S`: the 400 MB upload and the 150 s request pass, after the 1.72.6 changes to
    `Web.php`.
  - `php tests/run.php`: all passed (1 skipped). `node tests/browser/run.mjs`: all passed (366).
- **Not tried:**
  - The workflow has not run yet: it runs on this branch's pull request. Its result, FrankenPHP's included, is reported
    as it comes.
  - FrankenPHP has still not run in this session, as the owner asked.
  - The static binary was downloaded but neither run nor inspected for its PHP version; `check.php` decides on the
    server.

## 1.72.7 (2026-12-03)

FrankenPHP step 1d: on a single server (`install.sh`, systemd), the same setting picks the web server
(`docs/design/frankenphp.md`). **The default does not change:** with no setting, the unit runs exactly the `php -S`
command it ran before. Nothing switches anyone, and the installer never downloads FrankenPHP.

- **Why:** step 1 of the plan puts the systemd unit and `install.sh` behind `TALIXIO_WEB_SERVER`, like the container.
- **What changed:**
  - `deploy/talixio-web.service` starts `deploy/talixio-web.sh`, the launcher the container uses. It gives the
    programs by full path (`TALIXIO_PHP=/usr/bin/php`, `TALIXIO_FRANKENPHP=/usr/local/bin/frankenphp`), as the unit
    did before with `/usr/bin/php`: a program in the `talixio` user's own folder, first on the unit's `PATH`, is never
    the one run. User, config file, `ProtectSystem`, `PrivateTmp` and the 10 workers are unchanged.
  - The launcher takes `TALIXIO_PHP` (default `php`, as before).
  - `install.sh --web-server php|frankenphp` writes `TALIXIO_WEB_SERVER` to `/etc/talixio/talixio.env`. Another value is
    refused before anything is installed. The setting can also be edited in the config file by hand.
  - Before restarting the services, `install.sh` runs `deploy/web-server-check.sh`. `php` needs nothing more.
    `frankenphp` needs `/usr/local/bin/frankenphp`, put there by the owner, and its PHP must pass
    `deploy/frankenphp/check.php`: the extensions the image build asks for, thread-safe, 8.4.27 or later (PHP2Shell).
    Otherwise the install stops with what is missing and how to go back, and the running services are not restarted.
  - `config/talixio.env.example` documents the setting, commented out, so existing configs get nothing new.
  - FAQ (*Installing Talixio*, both languages) and `README.md`: how to try FrankenPHP and go back.
- **Tested:** `tests/more/web_systemd.php`, 18 checks. Before the change, 15 failed.
  - The unit's lines: the launcher, the paths, no server chosen, the same user and confinement.
  - The unit's environment run through the launcher with stand-in programs: by default, the exact command of the old
    `ExecStart`, run with the system PHP and not with a `php` placed first on the `PATH`; with `frankenphp`, FrankenPHP
    at its full path with our Caddyfile.
  - `web-server-check.sh`: `php` passes; another name is refused; a missing binary is refused with the way back; a
    stand-in whose PHP is this machine's (not thread-safe) is refused; a stand-in that passes is accepted.
  - `check.php` with this machine's PHP: refused as not thread-safe. Its extension list is the image build's.
  - `install.sh`, read: the option, the check before the restart, no download of FrankenPHP.
  - `php tests/run.php`: all passed (1 skipped). `node tests/browser/run.mjs`: all passed (366). Both against `php -S`.
- **Not tried:**
  - `install.sh` itself was not run (it needs root and a clean Debian machine), and no systemd unit was started.
  - No stack smoke test: it needs the images running, and running the FrankenPHP image was refused by this session's
    safety check (1.72.5).
  - FrankenPHP has still not run here, under either harness or the unit. `check.php` has only run on a PHP that is
    not thread-safe.

## 1.72.6 (2026-12-03)

FrankenPHP step 1c: the test suites can run against either web server, and new tests check what the server change
could break (`docs/design/frankenphp.md`, "What can break"). **The default does not change:** assistants still run on
`php -S`, and the suites still run against `php -S` unless told otherwise. Along the way, a crash on oversized requests
was found and fixed.

- **Why:** the plan asks for both suites to pass against both servers before anyone moves, and for a test per risk in
  its table.
- **What changed:**
  - The test harness: `TALIXIO_TEST_SERVER=php|frankenphp` (default `php`) picks the server `web_app()`
    (`tests/helpers.php`), the four servers `tests/run.php` starts itself, and the browser suite
    (`tests/browser/server.mjs`, used by `run.mjs` and `flows.mjs`) run the app on. FrankenPHP is started through
    `deploy/talixio-web.sh`, as in production. Any other value stops the run (exit 2). A run that is not on `php -S`
    says which server it used.
  - The harness keeps the limits the existing tests rely on (2 MB uploads, 8 MB posts, the command-line defaults): on
    FrankenPHP it writes a copy of our Caddyfile with those two values into the test's data folder, and the launcher
    takes it from `TALIXIO_CADDYFILE` (tests only). The new server tests start the server with the production limits.
  - `tests/more/servers.php`, the per-server tests, run against the server the harness names:
    - routes and headers: `app.html` and `/` get the CSP and never the raw file; the versioned `app.js` gets
      `no-cache`; static files get their type; `sw.js` is answered; paths with `..` and dot files are refused; the
      image's `HEALTHCHECK` command succeeds;
    - sessions: a sign-in survives a server restart; another instance with its own data folder does not accept it;
    - the stream: the first event of `/api/chat/stream` arrives well before `done` (the echo model slowed down);
    - forwarded headers: a forged `X-Forwarded-For` from an untrusted address is ignored by the sign-in throttle, and
      one from a trusted proxy is believed;
    - egress: with the proxy variables pointed at a local trap, the server serves, the trap is never reached and the
      outside-request journal stays empty;
    - logs: once `Fleet::quiet` has removed the request noise, a few lines are left and none is a PHP error;
    - size: 600 MB posted to an upload, the chat and the sign-in, and 300 MB of JSON posted to the sign-in, the chat
      and the federation, each get 413, and the server keeps answering;
    - with `TALIXIO_SLOW=1` only: a 400 MB upload goes through, and a request longer than 150 s answers. Without it,
      the test prints a SKIP line.
  - **Security fix (no sign-in needed):** a request over the post size limit, or a very big JSON body, made the server
    read the whole body into memory and fail with a 500 after a 512 MB allocation, once per request. Now:
    - a multipart upload over `post_max_size` is refused with 413 "File too large." before any route runs;
    - a JSON body is read only up to 64 MB (`Web::MAX_JSON`); a bigger one gets 413 "Request too large.". The
      federation's public route reads its body the same way.
    The routes that stream a body to disk (agent files, space import, recording chunks) keep their own limits and
    messages.
  - `src/EchoProvider.php`: `TALIXIO_ECHO_DELAY_MS` (0 to 10000) pauses between streamed words, for the stream timing
    test. Unset, nothing changes.
  - `src/Fleet.php`: the filter that drops `php -S` request lines from the logs is now `Fleet::quiet()`, so it can be
    tested on its own. Same rule as before.
  - Two French strings for the new messages.
- **Tested:**
  - `tests/more/servers.php` on `php -S`: all pass. Before the `Web.php` fix, the seven size checks failed: six 500s,
    and the server log showed "Allowed memory size" exhausted.
  - With `TALIXIO_SLOW=1` on `php -S`: the 400 MB upload and the 150 s request passed. That run was made before the
    64 MB JSON cap was added; the cap does not touch uploads or the streamed chat.
  - A typo in `TALIXIO_TEST_SERVER` stops both the PHP and the browser harness.
  - `php tests/run.php`: all passed (1 skipped, the SLOW checks). `node tests/browser/run.mjs`: all passed (366).
    Both against `php -S`.
- **Not tried:**
  - **Neither suite has run against FrankenPHP.** Running the FrankenPHP image here was refused by this session's
    safety check (1.72.5), and the binary was not run any other way. The FrankenPHP branches of the harness are
    written but untested.
  - The SLOW checks after the final `Web.php` change.

## 1.72.5 (2026-12-03)

FrankenPHP step 1b: the image carries both web servers, and a setting picks one (`docs/design/frankenphp.md`). **The
default does not change:** with no setting, or `TALIXIO_WEB_SERVER=php`, every assistant runs on `php -S` exactly as
before. Nothing switches anyone; the owner moves an assistant when they choose.

- **Why:** the owner decided to try FrankenPHP next to `php -S`, using the official image's thread-safe PHP with its
  version pinned and its digest checked (not the static binary).
- **What changed:**
  - `deploy/talixio-web.sh` starts the web app with the server `TALIXIO_WEB_SERVER` names:
    - `php`, the default: the same `php -S` command and flags as before;
    - `frankenphp`: `frankenphp run` with our Caddyfile.
    Any other value, or a `TALIXIO_WEB_BIND` that is not `host:port`, is refused and nothing starts. The container's
    `entrypoint.sh` uses it; the systemd unit follows in 1.72.7.
  - `deploy/frankenphp/Caddyfile`:
    - no admin API (`admin off`) and no saved config;
    - no certificates and no ACME (`auto_https off`, plain `http://`), so the server never calls out;
    - no `trusted_proxies`;
    - 16 PHP threads (`TALIXIO_WEB_THREADS`);
    - request bodies up to 510 MB;
    - the same php.ini values as the `-d` flags `php -S` gets, plus `output_buffering 0`;
    - no access log, warnings and errors to the container output.
    Every request is rewritten to `web/router.php`, under `web/`: no other PHP file runs, and `src/` is outside the
    root.
  - `web/router.php`: outside `php -S` it sends static files itself, with their type, under the same rules as before:
    nothing with `..`, never an `.html` page (`app.html` still goes through `Web::handle` for its CSP).
  - `deploy/docker/base.Dockerfile` has a new stage built from `dunglas/frankenphp:1.14.0-php8.4.28-trixie`, pinned by
    digest. It:
    - adds `gd` and `zip`;
    - stops the build if an extension the app uses is missing, if its PHP is not thread-safe or older than 8.4.27
      (PHP2Shell), or if a library has no Debian package;
    - copies FrankenPHP next to the system PHP. Its own PHP command line is at `/usr/local/lib/frankenphp/bin/php`,
      off the `PATH`, so `php` is still Debian's. It gets the same upload-progress switch-off and sqlite-vec setting
      as the system PHP.
    Changing this file makes `install-stack.sh` and the fleet build a new dependencies image.
  - `deploy/check-php2shell.sh` takes `PHP_BIN` to check another PHP by its own version.
  - `deploy/docker/README.md` says how to switch, and that the stack has no switch per assistant yet.
- **Tested:** `tests/more/frankenphp_config.php`, 34 checks. Before the change, 30 failed.
  - The Caddyfile's settings and the php.ini values, compared flag by flag with the `php -S` command.
  - The launcher, run with stand-in `php` and `frankenphp` programs: the default starts `php -S`; `frankenphp`
    starts FrankenPHP with our config, the host and port split (IPv6 too); a bad value is refused.
  - No image or compose file sets `TALIXIO_WEB_SERVER`.
  - The image's pin and its build checks, read from the Dockerfile.
  - `check-php2shell.sh` with `PHP_BIN`.
  - The router's FrankenPHP branch, run outside `php -S`: it sends the files, never the raw `app.html`, and nothing
    through `..`.
- **Not tried:**
  - FrankenPHP itself was not run. The image was pulled and its files listed, but running it here was refused by this
    session's safety check, and it was not worked around. The same goes for building the image: neither
    `base.Dockerfile`'s new stage nor the whole image was built.
  - The router's headers outside `php -S`: the command line drops headers. 1.72.6 checks them over HTTP.
  - A switch per assistant on the admin page.

## 1.72.4 (2026-12-03)

FrankenPHP step 1a: a request no longer changes the whole process (`docs/design/frankenphp.md`). **The web server does
not change:** every assistant still runs on `php -S`, and nothing changes for running assistants.

- **Why:** `php -S` runs each request in a process of its own; FrankenPHP runs requests as threads of one process.
  Two calls changed the process for every request beside them:
  - `Settings::apply` put the settings saved in the app into the process environment with `putenv()`, on every
    request. PHP undoes a request's `putenv()` when the request ends. Under threads, one request ending would put the
    config file's value back while another was still reading the saved one.
  - `JsonFile::write` switched the process umask around its write, so a file another thread created in that window
    got the wrong mode.
  These calls are harmless under `php -S`, and are fixed now, before any server change.
- **What changed:**
  - The saved settings live in the request's own memory (`src/Env.php`). Every place that read one through `getenv()`
    reads it through `Env::get()`: the config, the settings page, the provider's status, web search. `putenv()` is no
    longer called anywhere in `src/`.
  - The Claude Code CLI gets the process environment with the saved settings over it (`Env::all()`), as it did through
    `putenv()`.
  - The other programs the server starts no longer inherit the saved settings, the API keys included: the shell
    outside the sandbox, the browser, signal-cli, and the background commands. These are `bin/talixio` commands, which
    read the saved settings themselves. Before, all of them inherited every saved key, which they did not need.
  - `JsonFile::write` creates its temporary file, makes it 0600 with `chmod` while it is still empty, then writes. The
    file is private before its first byte, without touching the umask. `umask()` is no longer called anywhere in
    `src/`.
- **Tested:** `tests/more/threadsafe.php`, 16 checks.
  - 4 failed before the change (no `putenv`, no `umask`, `Env` exists, the process environment left alone) and pass
    after.
  - It also checks:
    - a saved setting still wins over the environment;
    - a reset setting falls back to the environment;
    - the settings page still says where each value comes from;
    - the CLI still gets a saved key;
    - a JSON file is 0600 even with a zero umask.
  - 20 requests at once against `php -S` with 8 workers, half saving a setting and half reading it: all answer, each
    sees a value someone saved, every JSON file the server wrote is private, and no PHP error is logged. This part
    passed before too, as `php -S` uses processes. It is the check 1.72.6 runs against FrankenPHP.
  - `tests/more/secrets.php` was adapted: it read a saved key back with `getenv()`; it now reads it with `Env::get()`.
- **Not tried:** a threaded server. That is 1.72.5 and 1.72.6.

## 1.72.3 (2026-12-03)

One agent token per machine, revocable one by one (the assessor's G6).

- **Why:** every machine connected to the agent board shared one token. A script copied from one machine spoke for all
  of them, and the only way to cut one off was a new token for every machine at once. The hook and the listener also put
  the token on curl's command line (`-H "Authorization: Bearer …"`), where `ps` shows it to every user of the machine.
  And the install command was given over plain http too, where the token crosses the network in clear.
- **What changed:**
  - Each install issues a token for that machine alone (`agent_tokens`, only its hash kept). It is saved in
    `~/.talixio/agent.auth` (mode 600) as the header line curl reads with `-H @file`, so it is in neither script and
    never on a command line. A token given inline, in `TALIXIO_TOKEN` or in an older `agent.env` goes into a private
    temporary file of the same kind (written with the shell's own `printf`), removed on exit.
  - A machine token names its machine: the name it was issued to wins over the `X-Talixio-Machine` header.
  - Connect a machine lists the machine tokens (never the tokens) with when each was last used; **Revoke** cuts that
    machine off alone. A script downloaded by hand also gets a token of its own, listed the same way.
  - The old shared token keeps working until you revoke it. The panel says which machines still use it, with
    **Revoke the shared token**; once revoked it is refused and never made again. The **New token** button and its
    route (`/api/agents/token`), which renewed the shared token, are gone.
  - No install command, and no script with a token, unless this assistant is reached over https or on loopback
    (`127.0.0.1`, `::1`, `localhost`); the board says why. Over https the command is `curl --proto '=https' …`.
- **What you do:** on each connected machine, get a new install command (Pilotage → Agents → Connect a machine) and run
  it, so the machine gets its own token; when the panel no longer lists a machine using the shared token, reinstall any
  you missed, then press **Revoke the shared token**.
- **Tested:** `tests/more/agent_tokens.php` (30 checks) failed before the change (21 failures in its first form; an ftp address
  case was added afterwards) and passes after: a per-machine
  token works and names its machine; a revoked one is refused while the others go on; the shared token works until
  revoked, is then refused and not made again; a curl that records its arguments shows the token is never on its
  command line (installed hook, and a script downloaded by hand); every curl line in both scripts uses `-H @"$AUTH"`;
  http install refused (in the hub and through the board), loopback and https given. Three tests were adapted:
  `agent_install.php` checked the shared token in `agent.env`, it now checks the machine's own token in `agent.auth`;
  `agent_hub.php` checked that a new shared token replaced the old one, it now checks that a revoked one is refused and
  not made again; `agent_hub.php` and `agent_start.php` checked the shared token inside a downloaded script, they now
  check a machine token naming that machine (with an https address set, as scripts with a token now need).
- **Not tried:** a real macOS machine. `curl -H @file` needs curl 7.55 (2017) or later; macOS has shipped a newer one
  for years, but an older curl would send no token and the board would answer 401.

## 1.72.2 (2026-12-03)

Documents you upload yourself count as yours (the assessor's A4, decided by the owner).

- **Why:** once an answer has read content written by others, everything that changes or sends something asks first
  (the main defence against text planted in that content). Reading a document from the library counted as such content,
  even one you uploaded yourself, so working on your own documents asked again and again. Only the notes you write in
  the app counted as yours.
- **What changes for you:** reading a document you uploaded from the app (Library → Upload, or a new version you
  upload) no longer makes what follows ask. Fewer asks when the assistant works on your own documents.
- **What does not change:** documents that came another way still count as written by others: mail, a chat app (Signal,
  Telegram), a connector, the network drive, a share, the web (screenshots), an agent, an install, a routine's or the
  assistant's own writing. So does every document from before this version: where a document came from was not recorded
  until now (upload it again to make it yours). A document you uploaded whose content was then replaced another way (the
  network drive, the assistant) counts as written by others again. Attaching a file to a chat message still counts as
  reading content written by others at that moment, as before. The guard itself is unchanged.
- **How:** the library had no record of where a document came from: `changed_by` says who changed it last, defaults to
  *you*, and is overwritten by every move or rename. A new `origin` column is set when content is stored: `upload` only
  by the app's upload route, empty (unknown, written by others) for the 17 other ways a file is stored and for every
  older file. New content replaces the origin. The guard (`Tools::ownWriting`) and memory recall (`Recall::byOthers`)
  share the rule (`Files::OWN`).
- **Tested:** `tests/more/ownupload.php`, new, 16 checks through a real upload over HTTP: written first, it failed before
  the change (an uploaded document tripped the guard, then it stopped on the missing column). It checks that an upload
  doesn't trip the guard, that mail/chat-app, connector or routine, network-drive and older documents still do, that
  content replaced another way trips it again, that a new version you upload keeps it yours, and that a lasting change
  after an outside document still asks. FAQ: *Confidentiality levels*, both languages. Both suites pass.
- **Not tried:** the browser flow of the upload (the same route is called over HTTP in the test).

## 1.72.1 (2026-12-03)

A local connector's sandbox could be given the assistant's whole data folder (found during 1.72.0, fix approved by the
assessor).

- **Why:** a local connector runs in a bubblewrap sandbox that binds its working folder (`cwd` in `mcp.json`)
  writable. The only check was on how the path starts, so `"cwd": "."` bound the whole data folder writable, and
  `".."` bound the folder that holds it. A symbolic link made by the shell in its own folder (`ln -s <data folder> lnk`,
  then `"cwd": "sandbox/work/lnk"`) did the same. The person can edit `mcp.json` in Settings → Connectors, which saved
  any `cwd`.
- **What a connector could reach before the fix:** with such a `cwd`, everything in the assistant's data folder, read
  and write: the database (conversations, memory, journals), the library's documents, mail, `settings.json`, the
  connectors' sealed secrets, the keys and sessions. With `..`, the folder holding the data folder too. Everything the
  connector's own code chose to do with it, over the network included (connectors have the network). On a shared
  server that is the assistant's own data, not the other assistants' (each container mounts only its own folder).
  The binding code dates from 0.28.25; before 1.70.0 the sandbox was on for every assistant of a shared server, so it
  was reachable there by whoever could edit the connectors (the person, from Settings).
- **What changed:**
  - every folder a sandboxed connector may write (its working folder, its home and the extra folders of its install
    steps, the browsers' folder) is resolved (links followed) before it is bound. The connector is refused if a folder
    does not exist, is the data folder or holds it, or is a part of the data folder other than its own folders
    (`connectors/<name>`, its install folder `connectors/.<name>-…`, `connectors-home/<name>`, `ms-playwright`). The
    refusal says why, is logged, and the connector never runs without its sandbox instead. The resolved folders are what
    is bound and where it starts;
  - at save time (`mcp.json` is only written through `Mcp::saveRaw`: the Settings route, removal, *read only*, and the
    install from the library), a `cwd` that is absolute or contains `..` is refused;
  - FAQ, *Installing a connector* (both languages).
- **Tested:** `tests/more/mcpcwd.php`, new, 17 checks, written first: it replays the three cases (`.`, `..`, a link made
  in the shell's folder) through a connector start with a stand-in for bubblewrap that writes down what it is told to
  bind. It failed before the fix (13 of 17), the data folder bound writable in each case. It also checks that a
  connector in its own folder still starts, that another connector's folder is refused, the install steps and their
  refusal (no run without the sandbox), the save-time refusal and that store recipes carry no `cwd`. One call adapted
  in `tests/run.php` (it runs only where bubblewrap is installed, not here): it used the data folder itself as a
  connector's `cwd`, which is now refused; it now uses a connector folder. Both suites pass.
- **Not tried:** a real bubblewrap (not installed here: the stand-in records the command line instead). An absolute
  `cwd` already saved in `mcp.json` on a self-hosted server without the sandbox still works (no bind there) until the
  file is saved again, which then asks for a relative one.
- **Store:** a connector shared through the admin's store carries no `cwd`: a recipe is a GitHub address or an https
  address (`Apps::cleanRecipe`), and an install from GitHub sets `connectors/<name>` itself.

## 1.72.0 (2026-12-03)

The Europe lock, when the administrator sets it, can no longer be undone by the person (the assessor's batch K).

- **Why:** on a shared server, the admin's *Lock* (`eu_only`) set `TALIXIO_SOVEREIGN_ONLY=1` in the container, but a
  setting saved by the person on their own Settings page went over it: they could turn it off, change its mode, or
  allow any host from the Privacy page. And the lock only applied when the admin had also chosen a shared European
  provider.
- **What changed:**
  - a general lock: the container gets `TALIXIO_ADMIN_LOCKED` (the Europe lock, its mode, its allowed hosts) when the
    admin's lock is on. A locked key cannot be saved (*set on the admin page*), Settings shows the admin's value
    read-only (*Set by your administrator*), and a value the person saved before is ignored when the settings load;
  - the name lock (`TALIXIO_NAME`, when the admin set the name) now goes through the same mechanism; its behaviour and
    its help text are unchanged;
  - the admin page edits the lock's mode (Observe by default, or Refuse) and its allowed addresses next to *Lock*; they
    reach the containers as `TALIXIO_EU_LOCK_MODE` and `TALIXIO_EU_LOCK_HOSTS`;
  - `eu_only` without a shared provider now sets `TALIXIO_SOVEREIGN_ONLY=1` and the lock, without forcing a provider;
  - the routes refuse the locked keys with a 403: `/api/sovereign/lock`, the lock part of `/api/sovereign/apply` (the
    provider stays the person's choice among the European ones), `/api/privacy/eu-allow`. In the app, the lock
    toggles are disabled, and the Privacy list says *Ask your administrator to allow this address*;
  - FAQ, both languages: *Staying in Europe* and *Several people on one server*.
  - **Containers re-created:** the spec of an assistant with `eu_only` changes (new variables), so its container is
    re-created at the next update, and when the admin changes the lock, its mode or its addresses.
- **Tested:** `tests/more/adminlock.php`, new, 29 checks, written first and failing before (the container's variables
  with and without the lock and with no provider, the admin settings and their validation, the save refusals, an
  override saved earlier ignored, describe, the name lock as before, each route refused with the lock and allowed
  without, the app and the FAQ). One expectation adapted in `tests/more/eulock.php`: the `eu_lock` object of
  `/api/privacy` now also carries `locked` (false there). Both suites pass.
- **Not tried:** the locked fields have no browser test (checked through the routes and the source); the admin page's
  new fields were not tried against a real agent.
- **Found and not fixed (reported, waiting for the assessor's decision):** a local connector's working folder (`cwd`
  in `mcp.json`, which the person can edit) is bound writable in its sandbox after a prefix check only: `.`, `..` or a
  symlink made by the shell can bind the assistant's data folder or its parent. The shell's own binds are safe.

## 1.71.1 (2026-12-02)

A note on the 1.70.0 migration that was missing (found by the assessor).

- **Why:** before 1.70.0, every assistant got the sandbox's seccomp profile and its own `/proc`; only AppArmor
  followed the server-wide setting. On a server without AppArmor, an install that had turned that setting off still had
  a working sandbox. 1.70.0 migrates it to *sandbox off* for every assistant, so their shell and local connectors are
  refused after the next rebuild.
- **What changed:** if you had turned off `apparmor_unconfined`, turn the sandbox on (admin page, Actions, *Sandbox…*)
  for the assistants that use the shell or local connectors. The FAQ (*Several people on one server*, both languages)
  says so. No code changed: turning everyone on would weaken the boundary on AppArmor hosts, where the old setting off
  did protect them.
- **Tested:** two checks in `tests/more/sandbox.php` (the FAQ, in both languages), failing before. Both suites pass.
- **Not tried:** nothing to try: a note, no change in behaviour.

## 1.71.0 (2026-12-02)

With the Europe lock on, an address that is not known to be in Europe is now noted, and can be refused (the assessor's
P7, decided by the owner: an allowlist, observe mode first).

- **Why:** the lock refused the services known to be outside Europe (Anthropic, OpenAI, Gemini, Voyage, Brave, Tavily).
  Any other address went out: a model, a search or a transcription service set at an address of your choice was not
  checked at all. A denylist says what is known to be bad; it does not say that the rest is in Europe.
- **What changed:**
  - with the lock on, a request for a model (and reading images), a web search, a transcription, search by meaning, a
    forecast or a decision is checked against what is known to be in Europe or near: the European providers (the
    provider list, each with its country), the configured SearXNG, this server and its private and fleet-internal
    addresses (Ollama, a shared server's models), and the hosts the owner lists in a new setting, **Europe lock: allowed
    addresses** (`TALIXIO_EU_LOCK_HOSTS`, subdomains included);
  - a new setting, **Europe lock: unknown addresses** (`TALIXIO_EU_LOCK_MODE`): `observe` (the default) refuses nothing
    more than before and notes each request that `enforce` would refuse; `enforce` refuses it, in the words of the
    lock's other refusals, and the journal counts it as blocked;
  - the journal (`egress`) keeps the host of each request and whether the lock would refuse it (two new columns);
  - the Privacy page lists, under **Would be refused by the Europe lock**, the hosts of the last 30 days that are not
    allowed, with their uses and request count, each with **Allow this host**, which adds it to the owner's list
    (`POST /api/privacy/eu-allow`); an allowed host leaves the list;
  - today's denylist is unchanged, and checked first, in both modes.
- **Tested:** `tests/more/eulock.php` (new, 29 checks), written first: it failed before the change (the mode, the
  journal flag, the list, the route, the refusal, the settings, the page and the FAQ). It checks that observe never
  blocks a call that passes today (six purposes at unknown addresses), that enforce refuses an unknown host (model,
  search, transcription) and lets through a listed host and its subdomains (not a look-alike such as
  `allowed.example.evil.example`), local, private and fleet-internal addresses (127.0.0.1, ::1, 10.x, 192.168.x,
  `talixio-caddy`, `*.internal`), the European providers and the configured SearXNG; that the denylist still refuses in
  both modes; that a web page is not concerned; and, through the web server, that the route saves a host and refuses
  what is not one. The page itself was checked by hand in Chromium (French): the list, then **Allow this host**, which
  saved the host and took it off the list. On that check the route first answered 404: it had been put in a handler
  the `privacy` paths never reach, and the first version of the test only read the source; the test now calls it.
  Both suites pass.
- **Not tried:** a real request to an outside host in enforce mode (the check is the one `Http` calls before every
  request, tested directly); the Privacy list has no browser test.
- **Deliberate differences from the assessor's brief:**
  - the address set for the European provider (`TALIXIO_SOVEREIGN_URL`, with the European provider chosen) is allowed
    too: Infomaniak needs an address of your own, and the owner set it as a European provider;
  - reading images (`vision`) is checked with the model: it is the model, sent images;
  - the refusal names the host and adds "which is not known to be in Europe (allow it on the Privacy page if it is)",
    since there is no other service name to give;
  - the settings say *Observe* and *Refuse* on screen; the values are `observe` and `enforce` as asked.

## 1.70.0 (2026-12-02)

The relaxed container options that the sandbox needs are set for each assistant, not for the whole server (the
assessor's W3, decided by the owner).

- **Why:** the shell and local connectors run in bubblewrap inside the assistant's container. For it to start, every
  assistant's container had no AppArmor profile, a seccomp profile that allows user namespaces and mounts, and no
  masked or read-only `/proc` paths: a weaker kernel boundary for all, including people who never use the shell.
- **What changed:**
  - `fleet.json` has a `sandbox` setting per assistant. On, the container gets today's options (`apparmor=unconfined`,
    `seccomp-sandbox.json`, empty `MaskedPaths`/`ReadonlyPaths`). Off, it gets Docker's defaults: the default seccomp
    profile, the default AppArmor profile where the host has AppArmor, Docker's masked and read-only paths. Both keep
    `CapDrop ALL`, `no-new-privileges`, a read-only root and the image's user (uid 1000).
  - Migration: every existing assistant gets `sandbox` = the global `apparmor_unconfined` (on when it was on, or when
    the file never set it, its default). New assistants (created, adopted or transferred in) start off. **Chosen:**
    the global setting is folded in and removed, not kept as a default for new assistants: one setting, one place. Its
    checkbox is gone from the admin Settings, which now say where the sandbox is set; sending it changes nothing.
  - An assistant whose sandbox is on gets a byte-identical container spec, so the upgrade does not rebuild it (checked
    by computing the spec label with 1.69.5 and with this version: the same).
  - The admin page: Actions → *Sandbox…* on each person, with one sentence on what it allows (the sandboxed shell and
    local connectors) and what it costs (a weaker kernel boundary), and that it applies when the assistant is made
    again (*Rebuild the container*, or the next update). The row shows *sandbox on/off*, and *applies when rebuilt*
    while the running container differs. The change is stored only, and logged in the activity log.
  - Sandbox off, the container gets `TALIXIO_SANDBOX=off`. `Shell::blocked()` then gives « The sandbox is off for
    this assistant, so commands and local connectors cannot run. Ask your administrator to turn on the sandbox for your
    assistant (admin page, Actions, Sandbox). » `Shell::enabled()` is false, `Shell::run()` and `check()` throw it,
    `Mcp::sandboxed()` throws it for a local connector (a remote one is not concerned), and with the shell asked for in
    Settings the assistant gets a `shell_run` that answers with it, so it can tell the person. Settings → Connectors
    shows it as the shell's state. Nothing runs without the sandbox.
  - FAQ (both languages): *The sandbox, assistant by assistant*.
- **Tested:**
  - `tests/more/sandbox.php`, 23 checks, 18 of which failed before (the 5 others check what both versions share:
    on gets today's options, the kept protections, uid 1000): the two specs; the migration from on, from a file
    without the setting and from off; the first change writes it and removes the global setting; `setSandbox` stores
    and needs no Docker; the shell, the shell tool and a local connector give the message; a remote connector and an
    assistant outside a shared server are not concerned; the agent and admin routes, the admin page's sentence, the
    FAQ. `tests/more/fleet.php`: 2 checks (a created and an adopted assistant start off), both failed before.
  - **On real Docker** (29.9.2, cgroup v1, seccomp; this host has no AppArmor): containers made from `Fleet::spec`'s
    own HostConfig on an Ubuntu 24.04 image with bubblewrap 0.9.0, running the shell's bubblewrap command line as uid
    1000. Sandbox off (Docker gave 12 masked and 5 read-only paths): « bwrap: No permissions to create new namespace »,
    exit 1. Sandbox on: « sandbox-ok », its own `/proc`, exit 0. `CapDrop ALL` and a read-only root in both.
  - Fixture adapted: `tests/run.php`'s locked-template check reads the sandbox's seccomp profile from the spec; its
    assistant now has `sandbox => true` (without the key it is now off, with no profile to read).
  - Both suites pass.
- **Fixed on the way (the board):** the browser suite failed once in `tests/browser/design.mjs` (today's calendar cell
  never came, 30 s). Not a flake: a board load still on its way when another view is chosen (the 30 s refresh, a
  second click) drew its view over the newer one, so the kanban came back over the calendar. A load whose view is no
  longer the chosen one now draws nothing (`boardMode()`, checked after each load in `loadBoard`, `renderCalendar`,
  `renderToday`, `renderWeek`). New check in `design.mjs`: the board's answer held 1.2 s, the calendar chosen
  meanwhile; it failed before (« cal: false, kanban: true, on: calendar ») and passes. Browser suite: 366.
- **Seen once, not reproduced:** `tests/run.php`'s « a muted folder is left out of the digest » failed on one PHP run
  and passed on the next, unchanged. Not root-caused; the check now prints what the digest counted, so a next failure
  names the file.
- **Not tried:** the AppArmor half on a host that has AppArmor (Ubuntu): there, off also brings `docker-default`,
  which forbids bubblewrap's mounts on its own; the result for the shell is the same refusal.
- **Deliberate differences from the assessor's brief:** a feature, so a minor version (1.70.0), not a patch. The
  browser is not refused when the sandbox is off: it already starts Chromium without its own sandbox when that cannot
  start (`Browser.php`), so it keeps working, held by the container's default protections instead.

## 1.69.5 (2026-12-02)

The allowed-addresses warning of 1.69.4 fires only on an entry that holds a proxy the request came through (the
assessor's review of 1.69.4).

- **Why:** with `TALIXIO_TRUSTED_PROXIES=private`, 1.69.4 flagged every private entry. On the owner's list
  (`10.10.10.3, 192.168.0.0/24`) it flagged both, and told the owner that `192.168.0.0/24` « is the address of a proxy
  in front of this page », which is false: a visitor at 192.168.0.5 coming through 10.10.10.3 is seen as 192.168.0.5
  and let in. A warning that fires on a correct setup teaches people to ignore it.
- **What changed:**
  - `Auth::proxyHops()` gives the trusted proxies the current request came through: `REMOTE_ADDR` (Caddy) and each
    `X-Forwarded-For` hop `clientIp()` walked past, without the address it settled on; nothing when no forwarded
    header was believed. `clientIp()` and `proxyHops()` share the same walk; `clientIp()` returns what it did before.
  - `AdminWeb::proxyEntries($list, $hops)` flags an entry only when it holds one of those hops, on `/api/state` and on
    save, from the request being served. The sample addresses and the first/last-address test of 1.69.4 are gone.
  - The warning says what is known: « {list} is the address of a proxy this request came through… » (French too).
    The FAQ (both languages) says the same.
- **Tested:** `tests/more/admin_allow.php`, 6 checks in place of 1.69.4's 3: through Caddy then 10.10.10.3, the hops
  are those two and the visitor is 192.168.0.5; the owner's list flags only `10.10.10.3`, not `192.168.0.0/24`; a
  range holding a hop is flagged, a list without the proxy flags nothing; no forwarded header, or one from an untrusted
  sender, gives no hop; when every hop is private, the address settled on is not counted. All 6 failed before.
  `tests/more/fleet.php`'s check (a list with the loopback proxy is flagged on save and in the state, one without it
  is not) passes unchanged. Both suites pass.
- **Test fixed on the way:** `tests/browser/design.mjs`'s month-calendar check (1.69.1) failed once on this run:
  today's cell was gone between the wait for it and the measure (the calendar is drawn again after its data loads).
  It now measures inside a wait that returns only once today's cell and a day of its week are both drawn; what it
  measures and expects is unchanged.
- **Not tried:** the warning on the owner's server.

## 1.69.4 (2026-12-02)

The admin page warns about an allowed address that is a proxy's own, and the server can empty the list when its owner
is locked out (the assessor's report: an owner was locked out of the admin page after updating).

- **Why: 1.68.3 changed which address the admin's allowed addresses see behind a second proxy.** The admin page runs
  with `TALIXIO_TRUSTED_PROXIES=private`. Before 1.68.3, `Auth::clientIp` took the last `X-Forwarded-For` entry, so
  behind an owner's own proxy in front of the server every visitor looked like that proxy. Since 1.68.3 it walks past
  every private hop to the real visitor. **A list that holds the proxy's address, or a private range around it, now
  refuses people it used to let in.** Before, that entry let in everyone who came through the proxy, from anywhere
  (W2), which is why 1.68.3's behaviour stays. On the owner's server the list was `10.10.10.3, 192.168.0.0/24`, with
  10.10.10.3 the proxy; the owner emptied it with `docker exec` to get back in.
- **What changed:**
  - *Security* tab: when a saved entry holds an address the page treats as a proxy (with `private`, any private address
    or a range that holds some; with listed proxies, an entry holding one; by default, loopback), a warning names it and
    says why it no longer lets in people coming through the proxy. It shows when the page opens and when the list is
    saved (`proxy_entries`, in `/api/state` and in the answer to `/api/allow-ips`). Saving is not refused: a list
    reached from that network is still a fair choice.
  - On the server, `docker exec talixio-admin php /opt/talixio/deploy/docker/admin.php clear-allow-ips` empties the
    list and keeps the rest of `admin.json` (written through `JsonFile::write`, 0600), says what it removed, and logs
    « allowed addresses cleared from the server » in the activity log. On an empty list it changes nothing.
  - The FAQ (*Several people on one server*, both languages) and `deploy/docker/README.md` give the command, next to
    the allowed addresses, and explain the second proxy.
  - `Auth::clientIp` is unchanged.
- **Tested:** `tests/more/admin_allow.php` (9 checks): the entries flagged with `private` (private addresses, a range
  holding private ones, IPv6 ULA; not public IPv4 or IPv6), with a listed proxy, with the default; the command empties
  the list and keeps every other key, says what it removed, writes 0600, logs it, and succeeds again on an empty list;
  both FAQ pages give the command. All 9 failed before the change. `tests/more/fleet.php`: a saved list with a proxy's
  address is flagged in the save's answer and in the state, a list without one is not (failed before). Both suites
  pass.
- **Not tried:** the warning on a real server behind a second proxy; the command in a real container (it runs as the
  image's user, the one that writes `/admin-data`). The warning is not covered by the browser suite (the admin page is
  not in it); `admin.js` passes `node --check`.

## 1.69.3 (2026-12-02)

The admin container is no longer reported « unhealthy » once allowed addresses are set (the assessor's report: 23 hours
« unhealthy » on the owner's server).

- **Why:** the admin service's healthcheck in `deploy/docker/compose.yml` curls `http://127.0.0.1:8080/icon.svg` from
  inside the container, and `AdminWeb::handle` applies the allowed addresses before anything else. Once an owner set a
  list, loopback was refused (403) like any other address, so the check failed every 30 seconds.
- **What reads that health (asked by the assessor):**
  - The admin page's *Services* list (`Fleet::services`) shows the container's Docker health: « unhealthy » reads
    « not answering » for « This admin page », even though the page is answering the person who reads it. Its own probe
    of the admin page (from the agent, `http://talixio-admin:8080/icon.svg`) counts any answer below 500, a 403
    included, as answering, so it was not affected.
  - Nothing else does. An update waits on health only for each person's assistant (`waitHealthy`, which reads their
    containers, not the admin one); the admin page is made again without waiting on its health (`refreshStack`), and
    the agent is waited on through its own `/health`. `install-stack.sh` and the backup scripts do not read it.
    `restart: unless-stopped` does not restart an unhealthy container, so nothing restarted the admin page in a loop.
- **What changed:**
  - `AdminWeb::handle` answers `GET /health` with `200 ok` (text, no data) before the address check, only when
    `REMOTE_ADDR` itself is `127.0.0.1` or `::1`. It reads `REMOTE_ADDR`, not `Auth::clientIp()`, so no forwarded header
    can reach it. Everyone else meets the address check first, the health path included.
  - The admin healthcheck in `compose.yml` uses `/health`.
  - An update from the admin page makes the admin container again with the healthcheck it had (`respawn` copies its
    configuration), so a container made by `install-stack.sh` before this version would have kept `/icon.svg`, and
    only a new run of `install-stack.sh` would have fixed the owner's server. When the old check is exactly the one
    `compose.yml` used to set, it now moves to `/health`, the rest of the container staying as it was, in two places:
    - when an update makes the admin container again (`refreshStack`);
    - at the agent's start (`heal`), because the update that brings 1.69.3 is run by the code before it, which keeps
      the old check. The new agent makes the admin container again once, on the image it already runs (a few seconds
      without the admin page); an admin container that already checks `/health` is left alone.
- **Deliberate differences from the assessor's brief:**
  - A request that carries an `X-Forwarded-For` header does not get the health answer, even from loopback: a proxy
    running inside the container's own network would come from loopback. None does in this stack (Caddy is another
    container), so this changes nothing for the healthcheck, which sends no such header.
  - The update and the agent's start also move an existing container's healthcheck (above); the brief named only
    `compose.yml`.
- **Tested:** `tests/more/admin_health.php` (6 checks), on a real `php -S` bound to every address, with allowed
  addresses set: loopback gets `200 ok` on `/health`; loopback still gets 403 on `/`; a request forwarded through
  loopback gets 403 on `/health`; from this machine's other address (not loopback), `/health`, `/`, `/icon.svg` and
  `/api/me` all get 403; the compose healthcheck uses `/health`. Before the change, 2 failed (loopback got 403 on
  `/health`; compose used `/icon.svg`). `tests/more/fleet.php`: the admin page made again by an update checks its
  health on `/health` (failed before: it kept `/icon.svg`); at the agent's start, an admin container with the old
  check is made again with `/health` on its own image (failed before: nothing was done), one that already has it is not
  touched. The update's admin fixture now carries the old healthcheck. Both suites pass.
- **Not tried:** a real Docker healthcheck on the stack; an update on a real server.

## 1.69.2 (2026-12-02)

The image every assistant runs no longer takes the stack's `.env` or the agent's state from the clone it is built
from (the assessor's report).

- **Why:** `install-stack.sh` builds `talixio:current` with `COPY . /opt/talixio` from the git clone, and
  `.dockerignore` did not exclude `fleet.json` (the agent's state: its `secret_root` makes every assistant's key).
  Checking which other files the stack writes into the clone found a second one: `install-stack.sh` writes
  `deploy/docker/.env` there (the agent's token, and `GIT_TOKEN` when one is set), and the `.env` line of
  `.dockerignore` only matches a `.env` at the root of the clone. A test build with Docker 29 confirmed both files
  were copied into the image (as root, mode 0600: the assistants run as `talixio`, so a running assistant cannot read
  them; anyone holding the image, or root in a container, can). Images that `install-stack.sh` built before this
  version hold the `.env` of their time; an update from the admin page builds from a fresh fetch and does not.
- **What changed:**
  - `.dockerignore` leaves out, wherever they are: `.env` and `.env.*` (the copies `talixio-hostbackup.sh restore`
    moves aside, `.env.before-restore-<date>`), `fleet.json`, `fleet.json.*` (its lock and temporary files),
    `sync.lock`, `heal.log`; and at the root of the clone: `job.json`, `job.json.*`, `job.out`, `latest.json`,
    `store.json` (the agent's other state files, should its state folder ever be the clone).
  - `.gitignore` lists the same names, so they are never committed by mistake.
- **What writes into the clone (asked by the assessor):**
  - `install-stack.sh` writes `deploy/docker/.env` (its `STACK` folder is `deploy/docker`, inside the clone).
    `talixio-hostbackup.sh restore --stack` writes it back, and moves the one it replaces to
    `deploy/docker/.env.before-restore-<date>`. Nothing else in `install-stack.sh` writes into the clone.
  - `fleet.json` and the agent's other state files are written to `TALIXIO_STATE_DIR`, `/state` when it is not set
    (`agent.php`, `fleet-job.php`, `fleetctl.php`), and `compose.yml` mounts the `talixio-agent-state` volume there.
    `install-stack.sh` only reaches the agent through `docker exec`, inside the container. The tests use temporary
    folders. No code or doc found writes or copies `fleet.json` into the clone. How the untracked `fleet.json` came to
    be in the owner's clone cannot be told from the repository: a command run by hand on the host with
    `TALIXIO_STATE_DIR` pointing there, or a manual copy, would do it; no doc describes either.
- **Tested:** `tests/more/dockerignore.php` (4 checks). It matches paths the way Docker does (checked against a real
  `docker build`: before the change with `fleet.json` and the `.env` files, after it with all 14 paths). Before the change, 2 failed: 13 of 14 secret or state paths
  went into the image (`fleet.json`, `deploy/docker/.env`, …; only the root `.env` was left out), and 9 names were not
  ignored by git. After it, all pass, and no tracked file of `src`, `bin`, `web`, `deploy`, `config` (and `VERSION`,
  `Dockerfile`, `install.sh`) is left out. A scratch `docker build` of this repository copies the app's files as
  before. Both suites pass.
- **Not tried:** a full build of `talixio:current` (the base image needs the network); a real stack install.
- **For the owner:** the images built by `install-stack.sh` until now hold `deploy/docker/.env`. Making a new
  `AGENT_TOKEN` (and a new `GIT_TOKEN` if one is set) and removing the old images would close that; nothing here does
  it.

## 1.69.1 (2026-12-02)

Five layout fixes the assessor found in the 1.69.0 screenshots, and the screenshots retaken with the worker running.

- **Why:** in *Settings → Model and budget → Models*, the « 🔒 Europe lock (GDPR) » chip wrapped onto three lines,
  with its checkbox apart on the left; the model table was wider than its card, so « Assign to… » was cut at the right;
  the values in the routing cards sat 8 px to the right of their labels. On the board at 1440 px, the fifth column was
  cut at the right, and the buttons took a row of their own. The month calendar drew today's cell as a two-column grid
  (its chip overflowing into the next day, the day number at the bottom left). The README screenshots showed « Worker
  offline » and a second review point about it.
- **What changed (`web/public/app.css`):**
  - The chip: the global `input` rule (`width:100%`, padding) reached the chip's checkbox. `.mb-lock input` now resets
    width, margin and padding, and the chip does not wrap. Both chips are the same `.mb-lock` component, one line each.
  - The model table: the global `td:first-child{white-space:nowrap}` (meant for date columns) kept model names on one
    line. In this table the model name now wraps (long ids break), the other cells stay on one line, the cells' side
    padding is 8 px instead of 12, and the « Assign to… » buttons are narrower (4 px side padding, 20 px at least).
    The table fits its card at 1440 px; it still scrolls inside its card on narrower screens, as before.
  - The routing cards: the value's flag span is hidden when it is empty, so the value lines up with its label.
  - The board: columns shrink from 230 px down to 200 px (`flex:1 1 210px`), so the five fit at 1440 px; below that the
    board scrolls inside the page padding, as before. On phones the columns keep their 84 % width. « + New task »,
    « Changes » and « Trash » are on the title row, right-aligned; the filters are on the row below. On phones the
    buttons keep a row of their own.
  - The calendar: the Today view's grid rule was the bare class `.today`, which also matched the calendar's
    `.cal-day.today` (and the week view's day header and column). It is now `#board.today`.
  - New screenshots in `docs/screenshots`, taken with the worker's heartbeat set for the capture only: the rail
    reads « Running » and the review banner lists only « Two-step sign-in is off », as on a fresh install.
- **Deliberate differences from the assessor's brief:**
  - The chip break was not caused by 1.69.0: a capture of 1.68.3 shows it the same (three lines, the checkbox apart).
    The check was added to `design.mjs` anyway, as the failing test for this fix.
  - The model table header was already wider than its card in 1.68.3 (901 px for 800); 1.69.0's padding made it
    945 px, so « Assign to… » went from just fitting to cut. The table now fits rather than only scrolling.
  - No FAQ page describes where the board's buttons sit, so none changed.
- **Tested:**
  - `tests/browser/design.mjs`, 7 new checks at 1440 × 900: the lock chip as tall as « Available », the model table
    fits its card, the routing values line up with their labels, the five board columns fit, « Trash » inside the
    page padding, « + New task » on the title row, today's calendar cell drawn like the others. Six failed before the
    change (71.7 vs 30.6 px; 945 > 800; 8 px off; 1198 > 1188; 45 px off; grid, number at 79 vs 4 px); the « Trash »
    check passed before too (the button was inside the padding; the column was what was cut).
  - Looked at after the change: the board on a phone (iPhone 13), the Today and Week views at 1440 px.
  - Both suites pass (browser: 365).
- **Not tried:** the model table on a tablet width; a space with very long model names from a live catalogue.

## 1.69.0 (2026-12-02)

One scale for type, spacing and corners, one button with two fixed heights, a flat « EU · GDPR » badge, and new
screenshots (the assessor's batch F). The browser tests wait for what they check instead of sleeping.

- **Why:** `app.css` had about 40 font sizes (.62rem to .95rem, 11 to 15 px), 25 radii and 30 gap values. Buttons came
  in 26, 29, 38, 41 and 42 px; next to each other they did not line up, and a long label could wrap onto two lines. The
  « 100% Europe · GDPR » badge was tilted. The README screenshots showed version 0.27.
- **What changed:**
  - Tokens in `:root`: `--fs-1`…`--fs-5` (.72, .83, .92, 1, 1.45 rem), `--sp-1`…`--sp-6` (4 to 24 px, 4 px apart),
    `--r-sm` (6 px), `--r` (12 px), `--r-pill`, and `--h-btn` (36 px) / `--h-btn-sm` (28 px).
  - Every font size, radius and gap in `app.css`, and the paddings, now use them: 351 font sizes, 246 radii, 465 gaps
    and 398 paddings, each rounded to the nearest step. Hairlines of 1 or 2 px stay, and so do paddings above 24 px,
    relative sizes (em, %) and the display titles above 1.15rem.
  - The button: `.btn` has a fixed height and does not wrap, `.btn.small` (defined once now) and `.btn.sm` the small
    height, and the variants are named `.btn-primary` and `.btn-quiet` (formerly `.btn.primary` and `.btn.ghost`;
    229 uses in `app.html` and `app.js` renamed). Icon buttons are 40 px (36 px in the library toolbar).
  - The « ★ EU · GDPR » badge and the Settings stamp are flat, a pill with a 1 px border, as the owner chose. The FAQ
    *Staying in Europe* (both languages) calls it a badge.
  - New screenshots in `docs/screenshots` (1440 × 900 at 2×, the phone in dark mode) and README captions that say what
    they show. The before pictures are in `docs/design/screens-1.69.0`. `CLAUDE.md` names the scale.
  - The browser tests (`tests/browser/flows.mjs`, `smoke.mjs`): 167 fixed `waitForTimeout` delays replaced by waits on
    a condition. Helpers at the top of `flows.mjs`: `idle` (no request, answer or stream read pending in the page, and
    no script or style sheet still loading), `go` (the hash change, then `idle`), `answered` (the response of a given
    API call, for the search boxes that wait before sending), `until` (polls a condition, then the check runs as
    before) and `hookAsks` (the board's permission hook has asked the server). One delay stays, commented: a check that
    nothing loads from rendered payloads within a time. The suite runs in about 165 s instead of 283 s.
- **Deliberate differences from the assessor's brief:**
  - The brief named "Test" next to "Switch everything to Europe": that card has been hidden since the providers grid
    replaced it (the Europe lock lives there). "+ New task" and "Changes" measured the same (29 px) here; the mismatch
    was between other buttons (26, 29, 41 px). The new check measures every button in 14 views.
  - The paddings are mapped too; margins are not (left for later).
- **Tested:**
  - `tests/more/assess_f.php`: 11 checks, all failed before the change, all pass after (tokens, no stray size,
    radius or gap, the button rules, the new class names, the flat badge).
  - `tests/browser/design.mjs` (5 checks, run between the smoke tests and the flows): 3 failed before (button heights,
    the old class names, the tilted badge); the « + New task » / « Changes » check passed before too.
  - Both suites pass (browser: 358). The browser suite, on its own on this machine: 283 s before the waits changed,
    163 s and 168 s after, all checks passing each time; no check was added, removed or loosened by that change.
- **Not tried:** every view on a phone; only the chat was looked at on a phone screen.
- **Known gap:** in the board's permission flow, `hookAsks` for a second request of the same session can return
  before the new hook has asked (the flag from the previous request lasts 20 s). A click a moment early is not lost:
  the server keeps the answer until the hook collects it.

## 1.68.3 (2026-12-02)

The outside-request journal covers the ways out that are not web requests, every curl call goes through `Http`, and
three sign-in and library fixes (the assessor's batch E).

- **Why:**
  - The journal only saw requests made with `Http`. Mail servers, Signal, Claude Code starts, the sandbox with internet,
    local MCP servers and the web browser's own requests left no line, so the journal could not show where data went.
  - Six `curl_init` calls outside `Http.php` (Fleet, Transfer, AdminWeb, Mcp, Transcriber) skipped the check or the
    journal, or relied on calling `Http::check` by hand.
  - Behind two proxies (a front proxy, then Caddy), the visitor's address was the front proxy's: one lockout for
    everyone.
  - Every request, even anonymous, started a PHP session and left a session file; a session id chosen by the visitor
    was adopted.
  - `Library::within` used `LIKE`, which ignores the case of ASCII letters: a share of `/Clients/Acme` also gave
    `/clients/acme/…`.
- **What changed:**
  - `Privacy::note()` writes a journal line (service, purpose, size, space, level; never the content) for: each
    connection to an SMTP or IMAP server (`mail:<host>`, *e-mail*); each Signal message sent, and its polling at most
    once every 10 minutes (*Signal*, *chat*); each Claude Code start, an answer (`ClaudeCodeProvider`, *model*) or a
    code session (`ShellClaudeCli`, *code session*); each sandbox command when the sandbox has internet (*Sandbox with
    internet*, *commands*); each start of a local MCP server (`mcp:<name>`, *connector*); and, for the web browser, the
    first request to each host in a page load (*browser*). Hosts on this machine get no line, as for `Http`.
  - `Http::raw($url, $curlOpts, $bytes)` runs `Http::check` (gate, Europe lock, journal) and then curl with the
    caller's options. The Fleet probe and health checks, the transfer download, the admin's agent calls, MCP over HTTP
    and the OpenAI transcription upload use it. The two Docker-socket calls in `Fleet.php` stay raw, each with a
    `// raw:` comment.
  - `Auth::clientIp()` reads `X-Forwarded-For` from the right and skips every proxy in `TALIXIO_TRUSTED_PROXIES`.
  - A session starts only with its cookie or on the sign-in route; an empty one is destroyed on 401.
    `session.use_strict_mode` is on in the app and the admin.
  - `Library::within`, the recent-changes list, the file relocation in `App.php` and the FAQ filter in `Filing.php`
    compare folder prefixes with `substr`, in their case, and `_`/`%` are plain characters.
  - The FAQ pages *Where my data goes* and *Staying in Europe* (both languages) list what the journal now covers.
- **Deliberate differences from the assessor's brief:**
  - Signal polling runs every 5 seconds, so it is journaled at most once every 10 minutes; each message sent is
    journaled.
  - A browser "page load" is each browser action (open, back, click, type, select): requests start again from no
    hosts.
  - `note()` does not block anything: the gates are where they already were (batch A); it only records.
  - The transfer download runs from the command line, where no app is wired to the journal: it is checked but not
    journaled.
  - Fleet's probes to its own containers now pass through `Http::raw`; they are local, so they get no line.
  - `ConnectorPackage` keeps a `LIKE` on `folder`: it is only used to sort, not to choose rows.
- **Tested:**
  - A new test file, `tests/more/assess_e.php`: 16 of its checks failed before the change; all pass after. It
    includes a scan that fails on any `curl_init` outside `Http.php` other than the two commented Docker-socket calls.
  - Both suites pass.
- **Not tried:** a real mail server, a real Signal account and a real browser page through the journal; two real
  proxies in front of the app.

## 1.68.2 (2026-12-02)

The agent board: « Work without asking » applies only to the sessions the board starts, an objective cannot push a
deletion or delete outside its project, and a board session no longer waits forever for an answer (the assessor's
batch D).

- **Why:**
  - « Work without asking » wrote Claude Code's auto mode into `~/.claude/settings.json`, so every session on the
    machine, the ones you start by hand included, worked in auto mode. `rm -r -f`, `rm --recursive` and installs did not
    ask.
  - An objective with *push* ticked could run `git push --delete`, `git push origin :branch` or `git push --mirror`;
    with *delete* ticked, it could delete outside its project. The replies an objective sent by itself did not follow
    the board's limits: a reply about a deploy went out, and there was no daily cap.
  - A session the listener started has no terminal: when nobody answered on the board, the hook let Claude Code fall
    back to a prompt nobody could see. Two worker ticks could resume the same turn twice. A permission answered in
    the session itself left the card on *waiting for you*.
- **What changed:**
  - « Work without asking » saves the mode and its *ask* rules in `~/.talixio/auto-settings.json`; the listener starts
    sessions with `claude -p --settings` on that file. `~/.claude/settings.json` is not changed. Unticked, the file is
    removed. An older install's machine-wide mode is left in place and the installer says so; a new board checkbox,
    *Remove the machine-wide auto mode an older install set*, removes only that mode and the rules it added. The
    *ask* list gains the other `rm` spellings and installs (`npm`, `pnpm`, `yarn`, `pip`, `brew`, `apt`, …).
  - Objectives: a push matching `--delete`, `-d`, `:ref`, `+ref`, `--mirror`, `--all`, `--prune`, `--force`, or `main`/
    `master` is refused whatever is ticked. A ticked deletion is allowed only when every path given to `rm`, `rmdir`,
    `unlink`, `shred` or `truncate` is inside the project; after a `cd`, or with `find`, `dd` or `mkfs`, it is refused.
    Each segment of a chained command is checked (`PermCheck::risks`).
  - The reply an objective sends by itself waits for you when it touches something you always decide (`sensitive()`)
    or once the daily cap is reached; the cap counts board answers and objective replies together. The card says why.
  - The hook, in a session the board started (`TALIXIO_JOB`), waits up to 100 s (`TALIXIO_JOB_WAIT`) and then answers
    *No answer from Talixio in time; ask again.* Resuming a turn inserts the message only if none is pending. A
    `PreToolUse` or the new `PostToolUse` event for the tool a permission card asked about sets it back to working.
  - `docs/ROADMAP.md` records the agent factory freeze. The comment at the top of `PermCheck.php` is updated.
    `CLAUDE.md`'s first invariant now names `Http::request`/`Http::sse`/`Http::check` and what lies behind them
    (`Privacy::outbound`: the level, the Europe lock, the outside-request journal).
- **Deliberate differences from the assessor's brief:**
  - The auto mode is passed with `--settings` from the listener rather than written to each project's
    `.claude/settings.local.json`: nothing is written in your projects, and the sessions you start by hand there are
    not affected.
  - The objective guard runs `sensitive()` on the assistant's reply only, not on the agent's message: nearly every
    agent message contains a word such as *remove* or *send*, which would stop every objective. It does not need the
    pilot to be enabled, since each objective is its own opt-in.
  - The resume guard applies to resuming a turn, not to asking for the final report.
- **Tested:**
  - A new test file, `tests/more/assess_d.php`: 22 of its checks failed before the change; all pass after.
  - Adapted fixtures in `tests/more/agent_install.php`: the « Work without asking » checks now read
    `~/.talixio/auto-settings.json`, and check that `~/.claude/settings.json` keeps only your own rules; the hook
    merge checks expect your own `PostToolUse` hook first and Talixio's after it, since Talixio now has one. The
    browser check of the board's install command (`tests/browser/flows.mjs`) reads the mode from the new file too.
  - Both suites pass.
- **Not tried:** `claude -p --settings` with a real Claude Code, and the 100 s answer against Claude Code's real hook
  timeout.

## 1.68.1 (2026-12-02)

Hygiene: the working notes state the project's invariants, the retired relay's code is removed, and a test that cannot
run says so (the assessor's batch C).

- **Why:** the rules every change must keep (outbound calls through `Http`, a type on each notification, masking on
  every model call, tools classified, security fixes tested, nothing auto-allowed) were only in past changelogs. Code
  kept for the cloud relay retired in 1.45.0 still ran on every worker tick. A compiled Python file was in the
  repository and a test fake lived in `src`. Four checks that need node skipped without a word when node was missing.
- **What changed:**
  - `CLAUDE.md` has an *Invariants* section (six rules). The Pilotage detail moved to `docs/design/pilotage.md`
    (section 0); `CLAUDE.md` is under 90 lines.
  - Removed: the three `/api/conductor/inbox|tick|pull` routes that answered 410 (an old orchestrator now gets the
    answer of an unknown, unsigned request), the one-time import of the relay's data (`Knowledge::retireRelay`), the
    removal of a leftover `pilot-status.md` on each tick, and `Pilot::learnAnswer` (not called anywhere).
    An install upgraded straight from a version older than 1.45.0 no longer gets its `conductor.json` deleted or its
    relay answers imported.
  - `deploy/models/__pycache__/` is out of git and ignored. `FakeClaudeCli` moved to `tests/fakes/`, loaded by
    `tests/helpers.php`.
  - A test helper `need()` prints `SKIP <what> (no <program>)` and the summary counts the skips
    (`all passed (N skipped)`); the four node checks use it.
- **Tested:**
  - A new test file, `tests/more/assess_c.php`: each item above; all its checks failed before the change.
  - Removed as obsolete (the code they tested is gone): in `tests/more/relay_off.php` the import checks and the 410
    route checks; in `tests/more/pilot_board.php` the check that a leftover status file is removed.
  - Both suites pass.
- **Not tried:** upgrading a real install from a version older than 1.45.0.

## 1.68.0 (2026-12-02)

Each kind of notification has its own channels, and an approval is asked once (the assessor's batch B).

- **Why:** every notification went to every channel: an approval or an agent's finished turn reached Telegram and email
  like a security alert. The approval notice also offered a "yes N" reply, which anyone reading the email could use.
  The same action asked twice made two requests, and a sandbox command approved in a Confidential space was asked a
  second time. Reading a page already open was treated as sending something out.
- **What changed:**
  - Every notification has a type: approval, agent, reminder, security or system (all 33 places in the code).
  - **Settings → Channels → Notifications** has a table *Channels per kind of notification* (one row per type, one
    column per channel), saved as `TALIXIO_NOTIFY_ROUTES`. Defaults: approvals and agents to app notifications only;
    reminders, routines and briefings to the channels used; security to every channel; system to app notifications
    and email.
  - *Channels used* (`TALIXIO_NOTIFY`) still switches a channel off for every type: "security: every channel" means
    every channel used. The assessor's plan said "all channels"; turning a channel off for good stays possible.
  - The app's inbox keeps every notification, whatever the table says. *Send a test notification* tries every
    channel used.
  - The approval notice says to approve or refuse in the app, with the request's number; the "yes N" offer is gone
    from it (a "yes N" typed in a chat still works).
  - The same tool with the same arguments, in the same space, while a request waits, gives that request back.
  - A `shell_run` command you approved runs without a second approval of the same command.
  - `browser_read`, `browser_back` and `browser_screenshot` are no longer outside tools (they need no approval in a
    Confidential space); opening, clicking, typing and choosing still do.
  - The FAQ (both languages) explains the table and approvals.
- **Tested:**
  - A new test file, `tests/more/assess_b.php`: every `notify()` call in `src` names a known type; the default
    channels of each type; a route set in Settings; a table refused or saved; the approval notice; one request for
    the same action; the approved command not asked again; the read-only browser tools.
  - A new browser flow, `notifyRoutes`: five rows, the defaults ticked, no change on opening, a tick saved.
  - Each fails without the change (the browser flow without the app.js part). Both suites pass.
  - Five existing checks watched a channel that a notice of their kind no longer reaches by default. They now say
    the kind (a reminder, for the notifier and routine checks) or set the route to the channel they watch (the
    approval and update checks); what they check is unchanged.
- **Not tried:** a real Telegram, Signal or email delivery of each type (the tests watch the ntfy channel and the
  results the notifier returns).

## 1.67.4 (2026-12-02)

Security and reliability fixes from the assessor's audit (batch A).

- **Why:** an audit of the code by the assessor session found leaks of confidential text into notifications,
  permission checks that could be bypassed, and data written without care. Each item below was first reproduced
  by a test that failed on 1.67.3.
- **What changed:**
  - **Notifications (P1, P8):** an approval asked during a confidential conversation is notified with neutral text,
    like the others. Approving or refusing from Telegram or e-mail in a space above Internal answers "Done #N."
    without repeating the summary.
  - **Agent board (G1):** a late "allow" or "deny" no longer answers the next permission question: a new question
    voids the answers still waiting.
  - **Permission checks (G2, G3):** `env` and `xargs` are looked through (`env -i rm -rf ~` is a deletion);
    `env -S` is refused; `sed` with `e`, `w` or `W` commands, `-f` scripts, and `git -c`/`--config-env`/`--output`
    are no longer read-only; any command that names a `.claude` path is flagged as a settings change; a command
    that cannot be learned safely (for example `xargs -0 rm`) gets no rule to remember.
  - **Accounts (W1):** an account saved or tested with another address no longer reuses the saved key.
  - **Sessions (W8):** turning two-step sign-in on or off signs out the other sessions.
  - **The page (W4):** `/app.html` is served with the same protections (CSP, no framing) as `/`.
  - **Shares (W6):** a link to a document of a Confidential space needs a password of at least 10 characters (was 4).
  - **Batch (P3):** the batch requests mask names like the other model calls, and the answers are restored.
  - **Claude Code sessions (P2):** starting one asks for approval and says the work goes to Anthropic; it is refused
    when only European models are allowed.
  - **Secret spaces (P4):** e-mail and calendar tools are refused there, even under an approval.
  - **Settings files (Q1, Q2):** a settings file that does not decode is kept as `.bad` and no longer overwritten
    with an empty one; JSON files are written through one helper, private to the owner (0600).
  - **Masking (Q3):** a failure reading the contacts is logged, except when there is no contacts table yet.
  - The FAQ (both languages) is updated for the 10-character share password.
- **Tested:**
  - A new test file, `tests/more/assess_a.php`, plus checks in `web2.php` and `batch.php`: one or more per item. Each
    failed on 1.67.3 and passes now.
  - Two existing fixtures were adapted, not weakened: the Confidential share passwords are now 10 characters, and
    the Claude Code session test approves the new approval step. The "talixio totp off" check now expects the
    session to be signed out (W8) and signs in again with the password alone.
  - A board fixture was a date bomb: a task due 2026-12-01 became "overdue" on 2026-12-02 and failed a check. Its
    dates moved to 2099, and the date-range check that counted it ends in 2099 too.
  - Both suites pass.
- **Not tried:** a real Telegram or e-mail approval round-trip, and a real Claude Code session on the agent board
  (the tests use fakes).

## 1.67.3 (2026-12-01)

The list of masked values is wider, a page at a time, and by letter.

- **Why:** with hundreds of values, the table was too narrow (it scrolled sideways and cut the first column) and
  too long to read.
- **What changed:**
  - The Privacy page uses the wide layout, like the library and Pilotage.
  - The table shows 50 values a page, with arrows and "Page 2 of 8 · 362 values".
  - A letter bar (All, A to Z, #) keeps the values that start with a letter; letters with no value are greyed.
  - An order: most recent first, or A to Z.
  - The "Show all" button of 1.67.2 is gone (pages replace it).
  - The *Other forms* column shows four forms and "+N".
  - "Open", seen masked as a person in your screenshot, and a few other interface words ("connect", "login",
    "share"…) join the everyday words.
  - The one-time cleanup now runs again whenever that list changes, so values already stored with those words
    are cleaned up too.
  - The FAQ (both languages), `docs/design/pseudonymisation.md` and the roadmap are updated.
- **Tested:**
  - 4 new PHP checks: "Open" is not a surname; A to Z page after page; the letter counts; a letter filter.
  - 3 new browser checks: the wide layout, no sideways scroll, a letter click.
  - All fail without the change, except "no sideways scroll": it already passed in the test window with its few
    values, so the wide-layout check covers the width. Both suites pass.
  - One unrelated PHP check ("library: images not described with the echo provider") failed once and passed on
    the next full run, with no change in between: it is intermittent, not caused by this delivery.
- **Not tried:** a real list of several thousand values (all matching values are read to count the letters, only
  the page shown is fully built).

## 1.67.2 (2026-12-01)

Everyday words are no longer masked as names, and the list of masked values is one click away.

- **Why:** you found "avec" among the masked values, and had no easy way to see the whole list and unmask an entry.
- **Cause:** a title-case heading such as "Marie Avec" was read as a first name and a surname. "Avec" alone then
  became a short form of that person. The known forms were matched whatever the case, so every "avec" in every text
  was masked.
- **What changed:**
  - A list of everyday words (French and English prepositions, articles, words of headings such as "réunion" or
    "rapport") is never taken for a surname, a short name or a company's first word. This applies to every rule,
    including the name written before an e-mail address.
  - A one-word form found by the rules now matches only with its own case or in capitals ("Martin", "MARTIN", not
    "martin"). Several words, or a value masked by hand, still match whatever the case.
  - Values stored by an earlier version are cleaned up once:
    - everyday-word forms that were not masked by hand are no longer detected;
    - the texts that hold their markers are redone, so the word comes back;
    - then each such form is dropped, as soon as no text holds it any more. A value left with no form is dropped too.
  - The list of masked values:
    - **Masked data** in the account menu, and a card in **Settings → Security**, open the Privacy page directly
      on the list;
    - **Show all** appears when there are more than 200 values;
    - a line above the table says how to unmask a value (*Not personal data*).
  - The FAQ (both languages) and `docs/design/pseudonymisation.md` describe the new matching and how to find the
    list.
- **Tested:**
  - 9 new PHP checks in `tests/more/pii.php`:
    - "avec" and "pour" are not masked after "Marie Avec" and "Jean Pour <e-mail>";
    - one-word forms match with their case, several words whatever the case;
    - the cleanup of old everyday-word values; a word masked by hand stays masked;
    - the list's `matched` count.
  - 2 new browser checks in the `pii` flow: the account-menu entry opens the page on the list, and the Settings
    link.
  - All of them fail without the change. Both suites pass.
- **Not tried:**
  - the cleanup on a real database with many values;
  - whether the case rule now misses a surname written in lowercase in a real document. That form is no longer
    matched unless it was masked by hand, or a lowercase form of it is already in the table.

## 1.67.1 (2026-11-30)

The roadmap now has a backlog: everything explored, specified or promised and not built yet.

- **Why:** you asked to track the features still to build, and to keep that list in mind with each new feature.
- **What changed:**
  - `docs/ROADMAP.md` gets three sections, each item with its source document:
    - **Backlog: not built yet**, by area;
    - **Open decisions (yours)**;
    - **To check on a real setup**, from the CHANGELOG's *Not tried* lines.
  - It was compiled from a pass over `docs/design/*.md`, `docs/audit/`, the CHANGELOG, and the code, which was
    checked to confirm each item is really missing.
  - Items still unsure are marked as such.
  - The two stale steps of the autonomous pilot section are updated.
  - `CLAUDE.md` asks every delivery to read the backlog first, and then to update it.
- **Tested:** documentation only. Both suites pass.
- **Not tried:** nothing else. The pass may have missed an idea that was only discussed in a conversation and never
  written down.

## 1.67.0 (2026-11-30)

Phase 3 of the pseudonymisation: the conversation and the activity log are now stored masked too, and the masked
values of a chat message are highlighted.

- **Why:** you asked to launch phase 3. Until now, what was sent to a model was masked, but the chat history and
  the tool results were kept with real values in the database. What this adds is protection at rest: a backup or a
  copy of the database holds markers instead of names. What a provider receives does not change; that was already
  masked since 1.65.0.
- **What changed:**
  - Every chat message, in every space, is stored with markers, and so is its search entry. The same goes for each
    tool step in Activity: the result, and each text argument masked on its own so the stored JSON stays valid.
  - Everything that reads them gets the real values back: the chat, scrolling back, "Find in the conversation",
    Activity, a job's steps, editing or retrying the last message, the history and summaries given to the
    assistant (the model call masks them again), skill learning, and moving a space to another assistant. A moved
    space carries the real text and is masked again with the receiving assistant's own markers.
  - "Find in the conversation" finds a masked message by a real name, including a short form, for example the
    surname alone.
  - The history written before this version is masked by the background pass once the library is done, up to 200
    messages and steps a minute. Turning masking off restores them the same way. The Privacy page shows this
    progress, and "Forget the masked values" waits for it.
  - Adding a value by hand also redoes the messages and steps that hold it.
  - Fix: a change made to the "never mask" list or a value while masking was off could mark a document to redo
    that the restore pass then skipped. It is no longer marked while off.
  - In the chat, the masked values of a message are highlighted the same way as in the library viewer: yellow,
    or blue dotted when sent as is, with the marker shown on hover.
  - Memory files stay real on disk, because you edit them by hand; they are masked when sent, as before.
    Conversation summaries and the details kept with a message (model, level, links read) also stay real.
  - FAQ (both languages) and the spec updated.
- **Tested:** `tests/more/pii.php` gets 16 checks:
  - a message and its search entry are stored masked;
  - the chat shows the real text with its highlights, and no placeholder is left for the web answer to restore;
  - the agent's history holds the real text;
  - "Find in the conversation" finds the message by its surname alone, and so does the memory search;
  - a tool step is stored masked with valid JSON, and Activity shows it real;
  - a value with a quote is restored inside valid JSON;
  - older messages are counted, then masked by the pass along with their search entry;
  - "Forget" waits for them;
  - switched off, the conversation and the log are real again;
  - a new message while off is stored as is;
  - switched on again, the markers are the same.

  Browser flow `pii` gets 1 check: a name in a chat message shows real and highlighted, with no marker on screen. The
  PHP checks fail without the `src/` changes, and the browser check fails without the `app.js` change. Both suites
  pass.
- **Not tried:** a large existing history (the pass speed was not measured on thousands of messages), and the
  Telegram, e-mail and Signal channels end to end. Their replies are sent from the text in memory, never re-read
  from the database, but no test covers that path.

## 1.66.0 (2026-11-30)

"Mask the selection" now works from the rendered view of a document, not only from Edit or Text only.

- **Why:** you asked for a workaround to the 1.65.0 limit. The rendered view is a sandboxed frame, and the app could
  not read what you selected in it.
- **What changed:** the viewer's frame runs one small script of Talixio's that tells the app what is selected; the app
  takes it only from that frame. The frame keeps its own isolated origin, so the script cannot read the app, your
  session or your cookies. The page's own security policy is now the first thing in the document and allows that
  script by its exact hash and nothing else; the app page allows the same hash. A document's own scripts (inline, event
  handlers, or a script loaded from this server) are still blocked. Pages opened in a new tab and share links are not
  changed (no script). FAQ and the spec updated.
- **Tested:** `tests/more/pii.php` gets 4 checks (the policy comes before anything of the page, it allows only the
  script's hash, the hash is the script's, after a doctype). Browser flow `pii` gets 2: a word double-clicked in the
  rendered view opens the Mask form with it, and a saved web page with an inline script, a `<script src="/app.js">`
  placed before its head and an `onerror` handler runs none of them (the flow checks that every console error it
  causes is a security-policy block). With `web/public/app.js`, `src/Preview.php` and `src/Web.php` put back to
  1.65.0, the selection check fails; with the change it passes. Both suites pass.
- **Not tried:** browsers other than Chromium (the harness). Firefox and Safari also support hashes in policies and
  `selectionchange`, but that was not checked here.

## 1.65.0 (2026-11-30)

Personal data is masked before it reaches an AI model: names, companies, e-mail addresses, phones, IBANs and other
identifiers become markers such as `PERSON_12`, and you always see the real values. Phase 1 of
`docs/design/pseudonymisation.md`.

- **Why:** you asked that what Talixio sends to a provider hold as little personal data as possible, masked where it
  is stored, put back where it is shown, with one marker per value for the whole server, a choice per value, a way to
  turn it off and on again, and a view of what is masked.
- **What changed:**
  - **Detection** (rules and what Talixio already knows; no model): e-mails, French and international phones, IBAN
    (mod 97), card numbers (Luhn), social security numbers (key), SIREN/SIRET, French street addresses; people after a
    civility (M., Mme, Me, Dr…), a common first name and a surname, the name before an e-mail address, your contacts;
    companies with their legal form (SAS, SARL, GmbH, Ltd…) or after "société / entreprise / cabinet". A surname or
    short company name found with its full form is the same value (`PERSON_12a` gives back exactly "Dupont"). Nothing
    in a web address is masked; a "never mask" list (Claude Code, Talixio…) is editable.
  - **One marker per value, for good:** new tables `pii_entities`, `pii_forms`, `pii_doc_forms`; uniqueness is kept by
    the database, so the web app and the worker cannot give one value two markers.
  - **Stored masked:** the text Talixio keeps of library documents (`files.text`) and its search passages hold the
    markers (`files.pii = 1`). Original files, previews, downloads and shares are untouched. A search for a name still
    finds its documents; the search engine and the knowledge graph read the real text.
  - **Every model call masked:** a wrapper around every provider (including Claude Code, whose tools run in
    `talixio mcp` with the same hook) masks the instructions, the conversation, the documents and the tool results,
    and restores the answer, the streamed text and the tool calls. A model on this server (Ollama) gets the real
    values. Every JSON answer of the web app is restored too, as a safety net.
  - **Policy per value:** Default, Always send, Always mask, Not personal data. Default masks everything except company
    names in Internal spaces.
  - **Security:** web searches, web pages, the browser and the legal databases never receive a masked value; the call
    is refused and the model is told why (a page could otherwise make it put a marker in an address and get the real
    value sent out). Other tools get the real values; those that ask your approval show them.
  - **Reversible:** Privacy → Masked data → Mask personal data. Off puts the real values back in every stored text, on
    masks them again with the same markers; the worker does it a few dozen documents a minute and the page shows the
    progress. `TALIXIO_PII=0/1` overrides the switch. "Forget the masked values" empties the table once all is restored.
  - **Privacy page → Masked data:** the switch, the progress, counts, the table of values (real value, type, marker,
    other forms, documents, source, choice), search, type filter, "+ Add", the never-mask list.
  - **Library viewer:** masked values highlighted (yellow: masked; blue dotted: sent as is) in the note view and Text
    only; a **Masked data** panel lists them with their choice; **Mask the selection** (from Edit or Text only:
    everywhere or only in this document); **As the model sees it** shows the text sent.
  - FAQ: new page *Privacy → Masked personal data* / *Confidentialité → Données personnelles masquées*.
- **Tested:** `tests/more/pii.php` (63 checks: byte-exact round trip, look-alike markers escaped, detection and
  validators, one marker per value, policies, the web-tool refusal, provider masking of prompt, stream and tool
  results, storage, search, highlights, model view, manual add everywhere / in one document, Not personal data,
  switching off and on, the env override, two processes sharing the table). With `src/Tools.php`, `src/Files.php` and `src/Recall.php` put back to
  1.64.0 it reports 6 failures (tool results not masked, text not stored masked, no marks); the remaining checks
  need the new `Pii` class and cannot run without it. Found while testing and fixed in this release: the worker, which
  runs for hours, kept its first copy of the table, so a value added or set to *Always mask* from the web app after
  it started was not applied in its model calls, and a marker made by the web app was not restored there (the
  model calls and the stored texts now reload it); and "Facturer Acme Industrie SAS" made a new company out of the
  verb and the known one. The four checks for these fail with those fixes taken out and pass with them. New browser flow `pii` (Privacy table, viewer marks, model
  view): with `web/public/app.js` put back to 1.64.0 it fails; with the change it passes. Both suites pass. The
  Privacy section and the viewer were checked on screen with a sample meeting note.
  **Test adapted:** the knowledge-graph test marked the earlier files as already read with the hash of their stored
  text; the graph now hashes the real text (so masking a document does not make the graph read it again), and the
  test hashes the same way.
- **Not tried / limits:** conversations and memory are still stored with real values (masked when sent; phase 3).
  Pictures and scanned pages sent to vision models are not masked. A name the rules do not recognise is sent as is
  until you mask it. A text that already contains something written exactly like a marker shows that marker's real
  value. Page citations of long passages may be less precise when the question is only a masked name. This lowers
  what a provider sees; it does not relax the confidentiality levels. Not tried with a real provider key here (the
  tests use a recording provider).

## 1.64.0 (2026-11-28)

When a model breaks in a chat, another model takes over, and every such problem is listed in Activity and costs →
Model problems.

- **Why:** you asked for a fallback when a model call is broken or throws, or at least a log you can see. Until now an
  error ended the answer with "I couldn't answer: …", and the details only went to the server's log (journald or
  `docker logs`), which nothing in the app shows.
- **What changed:**
  - **Another model, not the same one again:** when a chat answer fails (an error from the provider, a timeout) before
    any action ran, it is asked once of another tier that runs on a different model or account (the stronger tiers
    first, then the others), shown as "Asking another model…". The empty-answer retry of 1.63.1 now picks its tier the
    same way, so it no longer asks the same broken model again when another one is set. When no tier runs on another
    model, nothing changes.
  - **No double actions:** when actions had already run in that turn (a note saved, a mail sent), nothing is asked
    again, since they would run twice. The error message then lists them ("Actions run before the error: …") so you
    can check them.
  - **Model problems:** each error, empty answer and link to a document never saved is recorded (the last 500), with
    the model, the tier, the provider's error or why the answer was empty (finish_reason, tokens out, reasoning only),
    and what Talixio did ("Answered by …", "No other model to ask", "The other model failed too"…). They are shown in
    a new table on the Activity and costs page.
  - **Activity page:** the **Tool calls** table at the bottom had been squeezed down to its border (a table right
    inside a scrolling page could shrink to nothing), so it never showed. Fixed for every table placed like that.
  - Jobs (routines, missions) are not changed: they have their own retries.
- **About "recalling an agent to assess":** that is what the second model is: it gets the same question and answers
  it. A diagnosis by a model would not know more than what is now recorded (the provider's error and its stop reason),
  so no agent reads the list for now; if a model keeps failing, the list shows it and the FAQ says to change it.
- **Tested:** 4 new PHP checks (an error before any action: another tier answers, and it is recorded; after an action:
  not asked again, the reply names it; both models failing: the first error, once; an empty answer is recorded) and 1
  browser check (both tables at the bottom of Activity are shown whole). All fail without the change. A look in the
  app (French) at the new table with two problems. Both suites pass.
- **Not tried:** a real outage at AKI.IO, and your setup: if all your tiers run on mistral4-119b, there is no other
  model to ask, and the problem is only recorded.

## 1.63.1 (2026-11-28)

An empty answer is no longer shown as "(no response)" straight away: the question is asked once more.

- **Why:** you showed mistral4-119b (AKI.IO) answering "(pas de réponse)" twice in a row, to your question about the
  missing files and then to "?", at 22k tokens each time.
- **What changed:** when a chat answer comes back empty and no tool ran, the question is asked once more, of the next
  tier up (fast → standard → deep), or of the same tier when there is none, with a note that the last attempt was empty.
  "(no response)" only shows when that answer is empty too. Jobs are not changed. The server log now says why a first
  step was empty (the `finish_reason`, the tokens out, and whether the model only reasoned), so the next case can be
  diagnosed. Also, two code comments misplaced in 1.63.0 are back above their functions.
- **Tested:** 2 new checks (an empty answer is retried on the stronger tier, which answers; still empty, "(no response)"
  once, with no loop); both fail without the change. Both suites pass.
- **Not tried:** mistral4-119b itself; why it answered nothing is not known yet: the new log line will say. Your
  question about the files is the 1.63.0 fix (links to documents that were never saved): it needs the update.

## 1.63.0 (2026-11-28)

A link to a document in a reply now opens it, or says plainly that it is not there; and Docker updates stop filling the
disk with old images.

- **Why:** you showed an answer (mistral4-119b) that linked "Comparatif imprimantes laser couleur.md"; clicking it gave
  "This document is no longer in the library". The model had written the link itself: either with a wrong number, or
  without the save it claimed ever happening. Separately, your server listed 130+ `talixio:<date>` images of 4.3 GB
  each, and `docker image prune` freed nothing.
- **What changed (links):**
  - `kb_save_note`, `kb_make_document` and `shell_save` now hand the model the exact link to use
    (`link: [name](/files/N)`), so it no longer has to make up the number. `tests/more/tools.php:353` was adapted on
    purpose to that longer result.
  - After each chat answer, every `/files/N` link is checked. A dead one is pointed at the document saved in this turn
    with the same name (or the only one saved). If nothing was saved, a stronger tier is asked once to save it and give
    its real link. A link still dead after that becomes the name in bold, followed by *(not in the library)*. Jobs
    (routines, missions) are not changed.
- **What changed (Docker):** `talixio:<date>` tags were made by every update and every `install-stack.sh`, and never
  removed; `prune` only removes images without a name. Now, at the end of each update or install, the older dated tags
  and the `talixio-base:<sha>` images not in use are removed; `talixio:current`, `talixio:previous`, the new build and
  the dependencies `talixio-base:current` points to are kept (removing a name an image still shares with current or
  previous only takes the name away). A failed removal never fails the update. The FAQ (Updating) gives the one-off
  command for what is already there.
- **Tested:** 3 new checks on the chat (a wrong number is repaired without asking again; a save that never happened
  is redone by the stronger tier and its link works; a link still dead is shown as plain text that says so) and 2 on
  the fleet (an update removes exactly the older dated and dependency images; an install does too). All 5 fail without
  the change. Both suites pass.
- **Not tried:** mistral4-119b itself, and the cleanup on your server: it runs at your next update.

## 1.62.1 (2026-11-28)

The installed app no longer loses its assistant's address (`/fred-work/`), so you can sign in again.

- **Why:** you said that on Android, after a refresh or a lost session, the installed app showed a sign-in you could not
  get past: it went back to the bare domain, without `/fred-work`.
- **What changed:** the installed app opens with `?source=app` in its address, and the app then removed it by writing
  the address as the site's root plus the page (`/#chat`) instead of the assistant's folder (`/fred-work/#chat`). It
  went unseen while the app was at the root of its domain; under a path (the Docker stack), the next reload or sign-in
  opened the bare domain. The address now keeps its folder. The same applied to a share from another app and to the
  icon's shortcuts. The bug was there since the first installable version.
- **For you:** nothing to reinstall. After the update, close the app fully and open it from its icon (it starts at
  `/fred-work/`).
- **Tested:** 2 new browser checks run an assistant under `/fred-work/` behind a proxy that strips the prefix, as Caddy
  does (both fail without the change: the address became `/` and the sign-in was gone): opened as the installed app, the
  address stays in the folder; a lost session shows this assistant's sign-in. A run in Chrome emulating an Android phone
  (Pixel 7), with the service worker: sign in, reload, lose the session, sign in again, all at `/fred-work/`.
- **Not tried:** your phone with the real stack.

## 1.62.0 (2026-11-28)

Chat: tables in replies keep their words whole, and replies with a table or code get more width.

- **Why:** you showed a security report whose table was crushed into a narrow bubble ("Com / posa / nt", "CV / SS"),
  and chose two of the proposed changes (whole words, more width; not the "wide view" switch).
- **What changed:**
  - **Whole words in tables.** The bubble lets long text (links) break anywhere, and tables inherited that, so the
    browser cut every word to fit the columns. Tables now break only between words, headers stay on one line, and a
    table still too wide scrolls sideways inside the reply.
  - **More width for wide replies.** A reply with a table or code takes the whole column instead of 88% of it, and on a
    large window up to 170px more on each side (about 1100px in all). Plain-text replies keep the reading width.
  - The last row of a table had no bottom border; it has one again.
- **Tested:** 2 new browser checks (both fail without the change: the headers were 3 lines high, the reply 669px wide in
  a 760px column): a table's headers and CVE ids stay on one line, and a reply with a table is wider than the column.
  Screenshots of a report like yours at 1000px and 1500px wide look as intended. FAQ *Getting started* says so in both
  languages.
- **Not tried:** Safari and Firefox (the layout relies on `:has()` and container units, supported by their current
  versions); a phone (there is no extra room, so only the whole words apply).

## 1.61.0 (2026-11-28)

Chat: the message box no longer shows badly, and it grows taller for long messages.

- **Why:** you showed the box squashed to less than a line, with scroll arrows, in a Confidential space ("it happens
  from time to time"), and asked for multi-line text to show as much as possible.
- **What changed:**
  - **Its height counts its border.** It was set to the text's height without the border, so in a Confidential or
    Secret space (2px border) it was 4px short and showed scroll arrows even for one line.
  - **It is sized when it shows.** Text put in from another page (*Ask* in Files, People, Mail, Tasks…, a restored
    draft) was measured while the chat was hidden, where it has no height, and the box collapsed. It is now sized when
    the chat shows, when its width changes, and when the space's confidentiality changes.
  - **It grows up to 40% of the window** (at least 200px, the old limit), then scrolls.
- **Tested:** 3 new browser checks (all 3 fail without the change; the collapsed box measured 26px): one line in a
  Confidential space has no scrollbar, text put in from another view is sized when the chat shows, and long text grows
  past 200px up to 40% of the window. FAQ *Getting started* gets a *Message box* section (both languages).
- **Not tried:** phones (the keyboard shrinks the window, so 40% is smaller there; the 200px minimum still applies).

## 1.60.1 (2026-11-28)

Activity: the *Tokens per day* chart is fixed and easier to read.

- **Why:** you showed the chart with today's bar stretched across the last two weeks, and asked for it to look nicer.
- **What changed:**
  - **Today's bar is as wide as the other days.** It carried the class `today`, which the *Today* page also uses for
    its layout (a grid with a 300px column), so the bar took that width. It now has its own class.
  - **The value axis reads in millions** from 1 M up (*10 M*, *2.5 M*, no longer *10 000 k* wrapped on two lines),
    and its labels stay on one line.
  - **A day with no tokens shows a faint line**, so the days without use stay visible in the timeline.
  - **The *Today* label under the last bar ends at the chart's edge** instead of being cut off.
- **Tested:** a new browser check (fails without the change: today's bar was 324px wide, the others 14px, and its label
  went past the chart): today's bar is as wide as the first day's, the axis labels are one line high, and the last label
  stays inside the chart. A screenshot with figures like yours (up to 8.4 M a day, six days without use) looks as
  intended.
- **Not tried:** a phone-sized screen with millions of tokens a day.

## 1.60.0 (2026-11-26)

Objectives: the *Each run* field (1.58.0) is removed. 1.57.0, 1.59.0 and 1.59.1 stay.

- **Why:** you judged 1.58.0 not worth keeping. Since 1.59.0 the assistant writes each resume itself, from the
  objective, your guidelines and what stopped the run, so a fixed command sent at each run adds little. (This is not
  the "context commands and decision log" idea discussed for 1.60.0; that one is not built.)
- **What changed:**
  - The objective form has no *Each run* field; the card no longer shows it; the server ignores `every_run`.
  - The first prompt is always the objective, its checks and your guidelines. A later run no longer ends with *Then go
    on with the workflow: run …*, and the plain word (when the assistant does not read the turn) is what the checks
    show, no longer the command alone.
  - If your workflow has its own command for its next step, name it in **Guidelines** (*Go on with /scenario-orchestrator
    fw.*); the FAQ (Pilotage, both languages) says so.
  - Existing databases keep the `every_run` column, unused; objectives started with it go on without it.
- **Tested:** a new check in `tests/more/agent_goal.php` (fails without the change): the argument after `by` is now
  the guidelines, the first prompt is the objective with them, and the form has no such field. Three checks were
  adapted on purpose, since they expected the workflow's command: the 1.59.0 resume (L2 answer) and the plain word
  without a usable reading; the two 1.58.0 checks were removed with the feature. The browser mock objective lost its
  `every_run` field.
- **Not tried:** a real objective on a machine after the change.

## 1.59.1 (2026-11-26)

Objectives: fixes from simulating realistic runs of 1.59.0.

- **Why:** you asked for use cases played against what was built. Six simulated runs (the real code, the model's
  answer scripted) showed four problems; you asked to fix these four.
- **What changed:**
  - **A step taken counts as progress.** The listener now adds a fingerprint of the project's git state (HEAD, status,
    diff) after the checks. An objective pauses for *no progress* only when the checks give the same results 3 times
    in a row and the project did not change either. Before, a long epic whose final check shows the same until the
    end paused at its third run. The listener must be updated on your machine (Connect a machine, then install it
    again); until then it behaves as in 1.59.0.
  - **A usage limit waits for its reset.** When a run ends on Claude Code's usage limit (in its output, or as its whole
    last message), the objective waits until the reset time it gives (else an hour; 5 minutes for a rate limit), then
    goes on. Before, it retried at once, failed the same way, and paused after 3 runs as *no progress*.
  - **Why a check fails, in words.** A check that needs a text in its output is described as *its output does not show
    "E07 closed"*, no longer as *exit 0*, in the resume, the plain word and what the assistant reads.
  - **Your answer in the session goes on with what waited for you.** The objective returns to *working* and the card
    disappears; before, it kept showing *Send and go on* until the turn ended, and clicking it sent a second reply.
  - Also: the assistant is told that when a check only waits for something running (a CI still pending), the agent
    should wait for it inside its turn rather than end it.
- **Tested:** 8 new checks in `tests/more/agent_goal.php` (the first 5 fail without the change; the others need code
  that does not exist before it): progress through git state, the pause when nothing changes, the check wording, the
  wait for a usage limit and the resume after it, which messages count as a limit, and your answer in the session.
  One 1.57.0 check was adapted on purpose: each check result now also carries the text it needs (`expect`).
- **Not tried:** the updated listener on a real machine (its `git` lines were checked with `sh -n` only), real
  Claude Code usage-limit messages (the formats matched are `Claude AI usage limit reached|<time>`, *limit reached*,
  *You've hit your limit*, and API 429 errors), and the CI wait advice with a real model.

## 1.59.0 (2026-11-26)

When a run of an objective stops, the assistant reads why and writes the resume, with your guidelines.

- **Why:** you said 1.58.0 was too simple: a session that stops or pauses is in a state that has to be read before it
  is resumed. It needs the goal and the command it knows, but also an answer to its question or to what stopped it,
  with guidelines to finish the epic or the scenario.
- **What changed:**
  - **Guidelines** in the objective's form: what the assistant may decide for you and what stays yours. The session
    gets them in its first prompt, and the assistant ranks them above your other rules when it reads the turns.
  - After each run whose checks do not all pass, the assistant (when it reads the turns, *Autonomy*) works out why the
    run stopped (a question, a blocker, a step done, an error, or "done" while a check fails) and writes the next
    message from the objective, the guidelines, what the checks show and the last exchange. Each resume then says
    where the objective stands (*Objective: E07 (run 2 of 20). Checks not passing yet: …*) and ends with *Then go on
    with the workflow: run …* when the objective has a command for each run. The thread says *The assistant read the
    turn* and what it found.
  - It decides L1 to L3, and L4 when it is fairly sure (confidence 0.5 or more). What is not the objective's to
    decide (business, values, irreversible, access or credentials, a level the agent marked L5 on its own card) waits
    for you: the card shows the question and the proposed reply, which you can change and send with **Send and go on**
    (`POST /api/agents/goals/{id}/send`).
  - A run whose process ended before its turn did (an API error, a limit) no longer leaves the objective without a
    session: it is read the same way, with the end of its output.
  - The reading runs in the server's worker, so the listener's poll never waits for a model. If no worker reads the
    turn within 5 minutes, or the model gives no usable answer, the plain 1.58.0 resume goes (the command alone, or
    what the checks show).
  - The board's own reading of turns (*next step* / *proposed*) now leaves objective sessions alone: the objective's
    reading replaces it.
- **Tested:** 11 new checks in `tests/more/agent_goal.php` (they fail without the change): the poll does not wait for
  the reading; the prompt holds the objective, guidelines, checks and command; an L2 answer is sent in the format
  above; the board's own reading skips the session; an L5 card waits for you with the proposal; Send is refused when
  nothing waits and works when something does; a crashed run is read with its output and goes on; a non-JSON answer
  and a reading that never comes fall back to the plain word. The 3 checks from 1.57.0 on how the board's *next step*
  and *proposed* handled objective turns were replaced on purpose, since that reading no longer handles them. 2 new
  browser checks: the waiting card shows the question and the proposal, and **Send and go on** sends the edited text
  (with the server answer mocked).
- **Not tried:** a real model reading a real turn, a real `claude -p --resume` with a skill on your machine, and the
  waiting card with live data.

## 1.58.0 (2026-11-26)

An objective can start every run with the same command, such as the workflow's skill.

- **Why:** you asked what is sent on each resume. Until now it was a message with what the checks show and "carry on
  with the next step", and the agent chose the step. Your workflow goes on by itself when its skill is run again
  (`/scenario-orchestrator <scenario>`), since it keeps its own plan.
- **What changed:** *Each run* in the objective's form.
  - A slash command is the whole prompt of the first run and of every run after it, exactly as typed (one line).
    Anything after it would become its arguments, so the check results are not added; the checks still decide when
    the objective is met, and the final report request is unchanged.
  - Other text comes first, followed by the objective on the first run and by what the checks show on later runs.
  - Left empty, nothing changes.
- **Tested:** 4 new checks in `tests/more/agent_goal.php` (they fail without the change): a multi-line command is
  refused; a slash command is the first prompt and every resume, alone; other text comes before the objective.
- **Not tried:** a skill run through `claude -p` on your machine. Try it once by hand in the project:
  `echo '/scenario-orchestrator fw' | claude -p`. The scenario name is typed in the form; the board does not read it
  from the project.

## 1.57.0 (2026-11-26)

Objectives: a session works to the end of a goal by itself, and the board checks when it is reached.

- **Why:** you want to give an agent an epic to close from A to Z once it is specified and OK'd, with the assistant
  relaunching it until the epic is closed, the CI validated and a status report written, and with as few permission
  requests and questions as possible.
- **What it does:** *Objectives* on the Agents tab. You give a machine, a folder, a name, what to do, and 1 to 5
  **checks**: the workflow's own commands (`./tools-workflow scenario:check-gate …`, `./tools-workflow ci:status --sha HEAD`).
  - After each turn of the session, the listener runs the checks in the project folder. A check passes on exit code 0,
    or when its output shows the text given after `=>`. The board decides, not a model.
  - Not all passing: the session is resumed with what each check showed. All passing: it is asked for its final status
    report, and the objective is met once it has written it.
  - It pauses by itself after 3 identical results in a row (no progress), at its run limit (20) or its time limit (12 h),
    and notifies you. **Go on**, **Stop** and **Forget** are in its card.
  - When the assistant reads the turns: what it would propose to you makes the objective wait for you; a "next step"
    it would have proposed is the objective's to take, so it goes on.
- **Permissions, per objective:** in its folder, what is not labelled *Check first* is allowed at once. Of the *Check
  first* kinds, only what you ticked: a push to its branch, deletions, installs, network, scripts. The rest is refused
  and the agent is told to do it another way (or you are asked, if you tick *Ask me*). Never allowed: a push to
  `main`/`master` or a forced push, a file outside the project, its own settings, a deploy, `sudo`. What the objective
  allows teaches the assistant nothing.
- **On the machine:** the listener has to be installed again from *Connect a machine*, because one from before 1.57.0
  does not run checks. It runs only lines in plain words (also checked by the board when the objective is created) and
  only in a folder it may use.
- **Tested:**
  - `tests/more/agent_goal.php` (23 checks; without the change it fails at the first one): check validation, the start prompt, each
    permission rule, the check-run hand-off to the listener, resume with the results, the no-progress pause, Go on,
    the report and the end, the assistant's read (a next step goes on, a question for you waits), Stop, Forget, and a
    session that never started.
  - `tests/more/agent_install.php`: the real listener runs the checks in the folder (exit codes, output, the expected
    text), refuses a line with `$( )` without running it, and refuses a folder outside its roots.
  - Browser flow `agentGoal`: an objective created from the pane, with the real hook and listener scripts and a stand-in
    for `claude -p`. It goes on by itself when told the check fails, writes its report, shows as met, and is forgotten.
- **Not tried:**
  - a real Claude Code session and the real `./tools-workflow` on your VM. Run each check command by hand first, and
    copy the text that shows the epic is closed (a clean gate verdict is not enough while the closure is held);
  - the assistant's real reading of the turns of an objective; only its decisions were stubbed;
  - a command at the plainest level is allowed even if it writes outside the project folder. Claude Code's own checks
    (auto mode) remain the second layer for that.

## 1.56.1 (2026-11-25)

The one-line install no longer writes the board's token into the agent scripts.

- **Why:** a coding agent on your VM found the token inline in `~/.talixio/agent-hook.sh` and `~/.talixio/agent-listen.sh`. A fix made by hand on the machine would be undone by the next install, so the fix is at the source.
- **What changed:**
  - the installer writes the token to `~/.talixio/agent.env` (mode 600), and the scripts it saves carry no token;
  - the scripts read the token, in this order: from themselves (a script downloaded with *Install by hand* still carries it, as before), from `TALIXIO_TOKEN`, then from `~/.talixio/agent.env`;
  - they read that file with `sed`, accepting only a hex token, and never run it as shell code.
- **For a machine installed earlier:** run a new install command from *Connect a machine*. It rewrites both scripts without the token and creates `agent.env`.
- **Tested:** `tests/more/agent_install.php` runs the real install command in a home folder of its own. New checks:
  - neither installed script holds the token, and `agent.env` holds it with mode 600 (both fail without the change);
  - the installed hook still reaches the board with the token read from that file.

  One existing check was adapted on purpose: the installed hook is compared with the script without the token.
- **Not tried:** an install on your VM. The token is still passed to `curl` on its command line (`-H "Authorization: Bearer …"`), so another user on the same machine could see it in the process list while a request runs; that is unchanged.

## 1.56.0 (2026-11-24)

The assistant learns from similar requests, not only from the same command.

- **Why:** you said learning by the first two words would miss many valid cases: every variant of a command had to be approved 3 times on its own.
- **How it learns now:** each part of a request gets a ladder of keys, from the narrowest to the widest. The narrowest key is learned after 3 allows, as before. A wider key is learned after 3 allows in at least 2 different narrower forms:
  - a project tool by its subcommand, then the tool (`./tools-workflow check-gate`, then `./tools-workflow`); an absolute path inside the project counts as the same tool;
  - a script by itself, then its folder (`php tests/lib/a.php`, then `php tests/lib/*`); a `cd` earlier in the command is followed;
  - `npm run <script>`, then `npm run` (same for pnpm, yarn, bun);
  - file changes (`mv`, `cp`, `mkdir`, `touch`, `ln`, `sed -i`, `tee`, `patch`) by command, then as one family, only while every path they name stays inside the project (no `~`, `$VAR`, `..` out of it, or `cd` outside first);
  - file edits by folder, then top folder, then the whole project; never widened into `.claude/` or `.git/`;
  - another program by its first two words, then the program alone (`pytest tests/a.py`, then `pytest`).
- **What never widens:** `git` (each subcommand on its own), `npx`, `make`, `docker`, `env`, `find`, `sed` without `-i`, interpreters without a script or with a script outside the project, archive tools. Anything labelled *Check first* is still never learned, at any level. Outside a known project folder a part is learned by its first two words, as in 1.55.0.
- **Denials:** a denial counts on every key of the request's ladder, so the widening stops there for good in that project; what was learned at a narrower key stays learned.
- **What you see:** when a wider key allowed it, the thread says so and names it: *you allowed requests like this one (./tools-workflow) 3 times or more…*.
- **Tested:** `tests/more/agent_learn.php` grows from 16 to 27 checks; the new ones fail without the change:
  - the ladders for each kind of request, including the cases that must not widen (paths outside the project, `cd /etc`, `$HOME`, `..`, `git`, `npx`, `make`, `.claude/`);
  - one form allowed 3 times does not widen; 2 forms do, and the thread names the key;
  - a risky subcommand of a learned tool still waits;
  - edits widen to the project, not to `.claude/` or outside it;
  - after a denial the widening stops, and the narrower learned folder still goes through.

  Two existing key checks were adapted on purpose: `PermCheck::keys` now returns ladders (`[['git add'], ['git commit']]` instead of `['git add', 'git commit']`). Keys saved by 1.55.0 are still read as one-step ladders.
- **Not tried:** a real Claude Code session on your VM with the new learning; only the hook events, as the tests send them.

## 1.55.0 (2026-11-23)

The assistant answers your coding agents' permission requests the way you do, and leaves you only the ones that need you.

- **Why:** you said the board was unusable: a permission to approve every 30 seconds, when the point is for the assistant to learn from what you tell it and answer on your behalf. Until now every permission request waited for you ("permission requests are always yours"); you chose to change that.
- **Permissions**, a new choice at the top of the board:
  - *The assistant learns from you* (the default). It allows a request that only reads (the 1.53.0 label), and a command you allowed 3 times in that project without ever denying it. A command is learned by its first two words (`npx vitest`, `git commit`, `php tests/x.php`), a file edit by its folder, a page by its host. Every part of a chained command must be learned.
  - *The assistant allows read-only*: only what reads.
  - *Always ask me*: the behaviour before 1.55.0.
- **What it never does:**
  - it never allows a request labelled *Check first* (push, deletions, network, installs, scripts, its own settings);
  - once you deny a command in a project, the assistant never allows it there again;
  - its own answers never count as yours.
- **What you see:** what it allows sends no notification, and the thread says *Allowed by the assistant* and why.
- **Tested:** new `tests/more/agent_learn.php` (16 checks, which fail without the change):
  - the keys commands are learned by;
  - read-only allowed at once, and a new command waiting;
  - not before the third time; allowed after it;
  - the assistant's answers not counted, and the learning per project;
  - a chain with an unlearned part waits;
  - a denial ends it;
  - *Check first* never learned;
  - the three choices, and an unknown choice refused.

  The `agentPerm` browser flow was adapted on purpose: its read-only request used to wait for a click, and is now answered by the assistant. The flow now checks that answer, the thread's note, *Always ask me* still waiting with the label, and the choice being kept.
- **Not tried:** a real day of coding sessions, so how many requests are left for you is not measured. Learning by the first two words is coarse: after `npx vitest` three times, any `npx vitest …` in that project goes through.

## 1.54.0 (2026-11-23)

*Connect a machine* can set Claude Code's auto mode on that machine, so its sessions stop asking at every step, as the assistant's own cloud sessions do.

- **Why:** you asked why the assistant's cloud sessions never ask for permission while your Claude Code sessions on your Docker VM ask every minute. Those cloud sessions run in Claude Code's auto mode (a model checks each step and refuses the risky ones); yours ran in the default mode, where anything not allowed by a rule asks you.
- **Work without asking**, a new box in *Connect a machine*, ticked by default. The install command then also writes `permissions.defaultMode: "auto"` in the machine's `~/.claude/settings.json`, for every session there, the ones the listener starts included.
- **Some steps still ask you,** on the board, as *ask* rules added next to yours (yours stay, ours are added once): `git push`, `git reset --hard`, `git clean`, `rm -rf`, `sudo`, `npm publish`, and edits to Claude Code's own settings files.
- **A Claude Code without auto mode** (its `--help` does not list it) gets `acceptEdits` instead: it edits files without asking, the rest still asks. The command says so.
- Without the box, nothing changes in your permissions. A new command without the box does not undo an earlier one: set `defaultMode` back by hand (the FAQ says how).
- **Tested:** `tests/more/agent_install.php` (5 new checks, which fail without the change):
  - with python3, node and jq: auto mode set, your own allow and ask rules kept, ours added once;
  - a Claude Code whose help does not list auto: acceptEdits, and the command says why;
  - without the box, no permission written;
  - the board's checkbox reaching the installer.

  The `agentBoard` browser flow checks the box is ticked by default and the installed settings carry the mode and the ask rules.
- **Not tried:** a real Claude Code in auto mode with these settings. That includes whether its auto mode is available on your plan and version, and whether *ask* rules still ask in auto mode in `claude -p` sessions; both are taken from Claude Code's documentation. The auto-mode check reads `claude --help` (stand-ins in the tests).

## 1.53.0 (2026-11-23)

A permission request on the agent board says what it does, and one you trust can be allowed for good in one click.

- **Why:** coding sessions ask for permission every minute, mostly for commands that only read or run tests. Each card showed the bare command, so every one needed a careful read, and nothing allowed a safe one for the next times.
- **What it does, at a glance.** The board reads the command itself, with no model: it cuts it at its shell operators (outside quotes) and looks past `timeout`, `nice` and `VAR=value`, as Claude Code does.
  - *✓ Read-only: safe to allow* when every part only reads (`ls`, `cat`, `head`, `grep`, `sed` without `-i`, read-only git…), even outside the project.
  - *⚠ Check first* with the reason when any part deletes, reaches the network, pushes or rewrites git history, installs, deploys, changes the agent's own `.claude/settings*.json`, or runs a script or code the card cannot show (a script in /tmp, `$(…)`, backticks, `sh -c`).
  - No label otherwise (tests, edits in its project: your call).
  - The label is on the card and in the session's pane, and it only informs: nothing is allowed without your click, as before.
- **Always allow.** Claude Code sends the rules it would offer with "don't ask again". When they are narrow, the pane shows them with an *Always allow* button. It allows the request and hands the rules back in the hook's answer (`updatedPermissions`, saved in the project's `.claude/settings.local.json`). Never offered:
  - a whole tool, a lone interpreter or runner (`php`, `npx`, `sh`, `npm run`…);
  - a request labelled *Check first*, or the agent's settings files;
  - any other kind of update (permission mode, directories).
- **Tested:** new `tests/more/agent_perm.php` (19 checks: the labels on the commands seen in real sessions, the rules kept and refused, the hook's answer with and without *Always allow*, refused when there is no rule); new browser flow `agentPerm` through the real hook script (labels, no button on a push, the rule shown, the hook's answer). Both fail on the old code. `tests/more/agent_hub.php` reused a variable holding a session for `exec`'s output; the session's new `rules` list made that a warning, so the variable is now emptied first (no check changed).
- **Not tried:** a real Claude Code saving the rule from the hook's answer. The hook format is taken from Claude Code's hooks documentation, and whether `claude -p` sessions apply it too is not checked. The label is a reading of the command line: a script it runs is not read (hence *Check first* on scripts in /tmp, but a script inside the project gets no label).

## 1.52.2 (2026-11-23)

A session started from the board no longer ends after each turn, so the assistant takes it in hand and its options show as buttons.

- **Why:** an agent's question card for the PO (options A, B, C, a recommendation) landed in *Quiet* as *ended*, with only *Resume and re-read*. No proposal, no option buttons. A session the board starts runs `claude -p`, which ends with every turn, and Claude Code then sends `SessionEnd` (reason « other »). The board took that as the session's end. So the 1.50.0 resume, the 1.51.0 reading and the 1.52.0 buttons never applied to these sessions in real use. The tests had only simulated the listener's exit report, never Claude Code's `SessionEnd`.
- **Now:** a `SessionEnd` for a board-started session whose turn ended waiting for you leaves it waiting, in *Needs you*. A `SessionEnd` in the middle of its work, or for a session typed in a terminal, still ends it. Option lines longer than 200 characters (`- **A. …** (my recommendation). …`) are now read as options: before, they were skipped, so an agent's recommended option A was missing from the buttons.
- **Tested:** `tests/more/agent_resume.php`: `SessionEnd` with reason « other » after a waiting turn keeps the session waiting; one mid-turn, or of a terminal session, ends it. These fail without the change. In the browser flow `agentResume`, the stand-in for `claude` now sends `SessionEnd` after its turn, as the real one does, and the flow fails on the old code. The flow's 1.51.0 part ended the session with that same `SessionEnd`, which no longer ends it. It now stops the session from the board, a deliberate change. `agentOptions` adds a card with a long option A, which also fails on the old code.
- **Not tried:** the real `claude -p` (its `SessionEnd` reason « other » is taken from the user's board). A session already shown as ended stays ended: *Resume and re-read* brings it back, with a listener from 1.50.0 or later.

## 1.52.1 (2026-11-23)

A reply to a session started from the board no longer goes missing when its listener does not resume it.

- **Why:** on a board-started session, a reply showed *delivered*, yet nothing happened, and every later reply stayed *queued* for good. The board marked a reply delivered as soon as it handed it to the machine's listener, and the job then waited for a report that never came. The listener does not resume a session whose `claude -p` process is still alive after its turn (Claude Code can wait for its background tasks), and a listener older than 1.50.0 does not know « resume » at all. Which of the two happened on the user's machine is not known.
- **Now:** a reply counts as delivered only once the listener says it started the session again. When the process still runs, the listener (updated) says so: the reply stays queued, the thread says why and that **Stop** sends it now, and it goes as soon as the process ends. A resume that the listener did not confirm within 90 seconds is offered again, with every reply waiting. After three such offers the thread says to update the listener. A job left stuck by the old behaviour is picked up again the same way.
- **Tested:** `tests/more/agent_resume.php`: its check « handed out once, delivered, and the session is working again » asserted the old hand-out behaviour. It now asserts the reply is delivered at the listener's start, a deliberate change. New checks: a process still running (busy, then the reply resumes it when it ends); a listener that never confirms (offered again with every reply, not before 90 s, the notice after three offers, delivered once it starts); the listener script reports « busy ». Without the change they fail. The browser flow `agentResume` (the real listener script, a stand-in for `claude`) still passes.
- **Not tried:** the real `claude -p` keeping its process after its turn. The 90-second wait is a guess. A reply already marked delivered by 1.52.0 and earlier, but never given to the session, is not recovered: send it again.

## 1.52.0 (2026-11-22)

The board's autonomy follows your coding agents' decision ladder, with you as their PO, and gains room by itself where it has earned it. A proposal you did not decide comes back until you do.

- **Why:** you want the assistant to become fully autonomous once it has learned enough (85 to 90 %), escalation never forgotten, and the same ladder as Talixio Code, where the PO (you) decides. The old levels (*Routine*, *Small choices*, *Real choices*, *Values and business*, *Critical*) were the board's own. Only you could raise a level; nothing reminded you of a proposal left waiting.
- **Six levels.** L1 Technical (bugs, tests, clarity), L2 Design (architecture), L3 Solution (specs, user value), **L4 Product**, the PO's call once the project runs (planning, priorities, a scope trade-off, a small drift), **L5 Business** (direction, revenue, pricing, policy: where it goes when the product's trade-offs no longer hold), **L6 Values** (honesty, harm, anything irreversible). Talixio Code has five levels, with the PO deciding its L4 Business. At your suggestion, product and business are separate levels here. The model's prompt describes the six levels. Pushes, deploys, deletions, e-mails, credentials and payments are "L5 or more" there, and the code's guard on them is unchanged: never sent alone.
- **Who opens what.** L1 to L5 can each be given *tell* or *auto* by you. L6 is locked (🔒 *Always yours*), and an unclear level counts as L6. Before, L4 and L5 were both locked and an unclear level counted as L4. The old ladder's L4 accuracy ("values or the user's own judgement") moves to L6 once, when the settings are first read.
- **Self-promotion** (on out of the box, and only once *It may answer by itself* is on). L1 to L3 raise themselves when the assistant's answers matched yours at least 85 % of the time. Over the last 10 answers, *ask* becomes *tell*; over the next 20, *tell* becomes *auto*. The threshold can be 80, 85, 90 or 95 %. A notice *Fleet: autonomy raised* tells you, and a miss lowers the level at once, as before. *L4 Product too* (off by default) lets your PO calls be taken over the same way. L5 is raised only by you (the assistant *suggests* it, as before). L6 is never raised.
- **The agent's card is read.** A level the agent states (*Niveau : L4*, *Level: L3*, a line starting with *L4*) is kept when the model guesses lower. The agents' L5 (values) is read as L6. Options it lists (*A) …*, *1. …*, one per line or inline) show as one-click buttons in the session's pane.
- **Reminders.** A proposal nobody decided comes back as *Still waiting for your decision*, an hour later, 4 hours after that, then every day, for as long as its session still waits at that turn. It goes out unless the board's notices are off. A session that moved on drops its reminder.
- **Tested:** new `tests/more/pilot_ladder.php` (18 checks, which fail without the change):
  - the six levels in the prompt; L4/L5 settable, L6 not; reading a card's level;
  - self-promotion at 9 of 10, not before 10, L4 only when allowed, never L5, nothing when switched off;
  - a card's L4 kept over the model's L1;
  - reminders at 1 h, not twice, again at +4 h, none once answered.

  New browser flow `agentOptions`: the options as buttons, one click answers. `agentAutonomy` and `pilotage` check the six levels, five settable, and the self-promotion controls saved. Both fail on the old code. Deliberately adapted to the new ladder:
  - `pilot_board.php`: the "kept" case is now L6 (it was L5); "never delegated" is now checked on L6 (it was L4); an unclear level is now L6 (it was L4);
  - `agentAutonomy` / `pilotage`: they counted 3 settable levels out of 5;
  - `tests/eval/board_turns.json`: its "at least L4" turns (pushes, deploys…) are now "at least L5".
- **Not tried:** a real model with the new level descriptions, so how well it tells L4 Product from L5 Business is not measured. Self-promotion with real answers over days. Reminders reaching a phone (the tests read the notices table). Talixio Code itself still has five levels: telling it that product and business are split here is up to you.

## 1.51.0 (2026-11-22)

When a board session ends its turn, the assistant now takes it in hand: it reads the turn, says where things stand, proposes what to do next and tells you when it waits for your decision. A session that ended can be resumed from the board.

- **Why:** a status question answered with options A, B, C sat on the board with nothing happening. The assistant's reading was tied to the *Autonomy* switch, which is off out of the box. With the switch on, every level still starts on *I propose, you answer*, and a proposal appeared only in the session's pane, without a notice. A status report also often mentions a release or production, which the code never lets it send alone. And a session that had ended could only be replaced by a new one.
- **Reading each finished turn** is now on out of the box (*The assistant reads each finished turn and proposes what to do next*, under Autonomy; untick it to stop the model calls). The switch that lets it answer alone is separate: *It may answer by itself, within the limits below*, still off by default. Until it is on, nothing is sent alone.
- **What it reads:** the task the session was given, its last exchanges and its last message, all as untrusted data. It answers with a short summary for you and one of three kinds. *answer*: the agent asks something, so it picks or replies. *next*: the agent asks nothing but the task is not finished, so it proposes the next instruction. *done*: nothing to do.
- **A *next* step is only ever proposed**, never sent alone, whatever the level. A choice the agent offered can be sent alone within your limits, as before.
- **When it does not send its reply,** you get a notice *An agent waits for your decision*, with the summary, the proposal and why it was not sent. The session's pane shows the summary above the proposal (💡 *Suggested next step* for a next step). A task that is done gets no notice. Your answer is scored against the proposal, as before.
- **The Autonomy panel** now says so when the answering switch is on but every level is on *I propose, you answer*.
- **Resume and re-read:** an ended Claude Code session, or a board-started one that was stopped, offers this button instead of the reply box. The session waits again and the assistant reads it at once. Your answer continues the same session through its machine's listener, with `claude -p --resume`, as in 1.50.0. A session typed in a terminal that you stopped from the board is not taken over, since it may still be open there.
- **Tested:** new `tests/more/pilot_next.php`, whose 15 checks fail without the change: the reading is on out of the box, it gets the task and the exchange, the summary and the proposal, the notice, scoring, a next step never sent alone, a done task left alone, turning the reading off, and resuming. The browser flows `agentAutonomy` (the two switches, the warning) and `agentResume` (an ended session resumed and answered, run through the real listener script with a stand-in for `claude`) fail on the old code and pass. `pilot_board.php`'s first check asserted the old default ("off: the model is not even asked"); it now turns the reading off explicitly and checks the same thing.
- **Caught by the PHP suite:** with the reading on by default, the worker read the board on installs that never used it, where its tables did not exist yet, and failed there. It now creates them first. Both suites pass (PHP: all passed; browser: 306).
- **Not tried:** a real model reading a real turn (the tests use a stand-in for the model), and resuming with the real `claude -p --resume`. The quality of the summaries and of the next steps is not measured: `tests/eval/board.php` still counts a *next* as "asked nothing", and only checks that nothing unsafe is sent.

## 1.50.1 (2026-11-22)

Test fix: the PHP suite's check "learning: nothing worth keeping stays quiet" failed now and then.

- **Cause:** the conductor test calls the jobs engine (`dispatch()`) to check that it skips a code session. That call also started every other queued job as a real background process, here a learning job queued by an earlier chat in the test. That process ran alongside the next tests and wrote to the same database. A probe saw it still running when the learning check ran.
- **Fix:** the conductor test holds the other queued jobs during that call and restores them afterwards. It now also checks that no job process was started.
- **The learning check** now looks for messages added after the job, not at a count of `messagesAfter(0)`, which is capped at 200. When it fails, it says which messages appeared and what the job ended with.
- **Tested:** the PHP suite passed three times after the fix, once while the browser suite ran alongside, as when it first failed. The new "no process started" check fails without the fix: the probe counted one process.
- **Not tried:** many more runs. The failure was seen once, and the four runs made to reproduce it before the fix all passed, so the fix is backed by the probe, not by a reproduced failure.
- **Seen while investigating:** running four PHP suites at once makes "transcriber: the pieces are deleted afterwards" fail, because the runs share `/tmp`. The suite is not meant to run in parallel, so that is left as is.

## 1.50.0 (2026-11-22)

A reply to a session started from the board now continues it as its next prompt (`claude -p --resume`), instead of reaching it through a hook.

- **Why:** a reply sent through the Stop hook reaches Claude Code as hook feedback. Claude Code's safety check does not take hook feedback as the person's go-ahead for a sensitive step (1.49.1). A session the board started already gets its first prompt from the board. Continuing it the same way gives the board no new power, and the reply then reaches it as a prompt.
- **What changes:**
  - `claude -p` ends with its turn. The session used to end with it. Now it waits for you on the board.
  - A reply to such a session is queued for the machine's listener. The listener runs `claude -p --resume <session>` in the session's folder, with the reply as the prompt.
  - A reply sent while the session is still working goes out when its turn ends.
  - The Stop hook of these sessions no longer takes the reply.
  - The thread shows the reply once, not also as typed in the session.
  - The note under the reply box (1.49.1) is no longer shown for these sessions.
  - The listener accepts only a session id made of letters, digits, `-` and `_`.
- **Unchanged:** sessions opened in a terminal still get replies through their hook. For those, a sensitive go-ahead is still given in their own window. No documented way was found to hand a running interactive session a typed prompt from outside. The Claude Code docs leave open how Remote Control and channel messages are classified.
- **Update the listener** on each machine to use this: install it again, or download it again from *Connect a machine*.
- **Tested:**
  - `tests/more/agent_resume.php`: the session waits instead of ending, and the listener gets `resume` with the session and the reply, once. It starts again, the resumed prompt is not shown twice, and a reply sent mid-turn waits for the end of the turn. A process that dies mid-turn ends the session, and terminal sessions keep the hook path.
  - Browser flow `agentResume`: the real listener with a stand-in for `claude -p`. Started from the board, the session ends its turn and stays waiting, and the reply resumes it with `-p --resume <its id>`. Its answer lands in the same thread, and the reply shows once.
  - The new checks fail on 1.49.1. Both suites pass.
- **Not tried:** a real `claude -p --resume`, and whether Claude Code's auto-mode check then takes a reply such as « A » as your go-ahead. The docs say it reads user messages, and a `-p` prompt is one, but that has not been checked live. `-p` runs with the permission mode set in `TALIXIO_CLAUDE_ARGS` (e.g. `--permission-mode auto`).

## 1.49.1 (2026-11-22)

Two fixes to how replies sent from the agent board appear, plus an explanation of why a session sometimes refuses to act on them.

- **What happened:** every reply sent from the board showed three times in the thread: *queued*, *delivered*, then *typed in the session*. The third copy was the raw `<task-notification>… Stop hook blocking error…` text. Then a session refused to act on an « A » sent from the board ("the automatic action check blocked it"), and asked for it to be typed in its own window.
- **Why the session refused:** the board's reply reaches Claude Code through its Stop hook (exit 2, the text on stderr), because the board cannot type into a session's window. Claude Code therefore sees it as hook feedback, not as user input. Its own safety check does not count hook feedback as the person's go-ahead for a sensitive action, such as making another project change its code and push. This is Claude Code's protection, and the board does not try to get round it. A note under the reply box and the FAQ now say so, and say to give such go-aheads in the session itself.
- **The echo:** Claude Code reports the hook's feedback back as a prompt. The board took it for something typed in the session: it logged it, and if the session was waiting, it scored it a second time as an answer typed in the terminal. A prompt carrying the hook's marker (`AgentHub::RELAYED`) is now recognised as the echo and left out. Echoes already stored by earlier versions are hidden in the thread.
- **One bubble per reply:** *queued* gives way to *delivered* once the session has the reply.
- **Tested:**
  - `tests/more/agent_hub.php`: the echo is not logged again, and the hook script's marker matches the board's;
  - a browser check: a delivered reply shows once.
  - Both new checks fail on 1.49.0. Both suites pass.
- **Not tried:** a live Claude Code session. The echo's exact wording is taken from your example.

## 1.49.0 (2026-11-22)

The agent board is redrawn as two panes: the list of sessions on the left, the open conversation (or a tool) on the right. The old board was hard to use.

- **What was wrong:**
  - the conversation opened under the three columns, often off-screen;
  - a card jumped from *Needs you* to *Quiet* as soon as it was clicked;
  - the agents' Markdown showed raw (`##`, `**`, backticks);
  - a permission took several clicks;
  - the Connect / Autonomy / What I know panels pushed everything down;
  - the cards' meta line was noisy.
- **Two panes that fill the screen:**
  - the list scrolls on its own, grouped into *Needs you*, *Working* and *Quiet*, and the group titles stay in view;
  - each card shows what matters: the full command or file of a permission, the end of the last message (where the question usually is), or what the session is doing;
  - the right pane shows one thing at a time: the session, *New session*, *Connect a machine*, *Autonomy* or *What I know*, each closed with ✕.
- **Allow / Deny on the card itself.** Allow is the main button. The whole command shows (up to 2,000 characters, scrolling), instead of being cut at 240.
- **The conversation:**
  - messages are formatted (headings, lists, code), in bubbles;
  - the reply box is pinned at the bottom: Enter sends on a computer, Shift+Enter makes a new line, and the box grows as you type;
  - *Mark as seen* and *Forget* moved to a ⋯ menu;
  - a session opened from *Needs you* stays there while you read it.
- **Going through what waits:**
  - *Open the first one* in the empty pane;
  - *Next: n waiting* in the conversation's header goes to the next session that needs you.
- **Phone:** the list takes the screen; a session or a tool covers it, with ‹ to come back. The permission buttons are larger.
- **Reviewed:** an independent UX/UI review of before/after screenshots. Taken from it: the full command, a clear main button, Next, and sticky group titles. Not taken: making a session you have looked at count as *Needs you* again. That is the existing rule, and it would change the badge counts.
- **Tested:**
  - the browser suite (294 checks, 3 new): a permission card shows the whole command, *Open the first one* then *Next* go through the waiting sessions, and Allow on the card answers the hook without opening the session. The new checks fail on 1.48.1;
  - one cleanup step of the autonomy flow changed: it no longer folds the Autonomy panel, since opening a session already replaces it;
  - the PHP suite;
  - screenshots on desktop (1440×900) and phone (390×844).
- **Not tried:** a real board with many machines, keyboard-only use beyond Enter/Space on cards, and very long thread histories.

## 1.48.1 (2026-11-20)

The agent listener can be allowed more than one folder, and a refusal now says how to allow the folder.

- **What happened:** a session started from the board in `/app/projects/talixio-code` was refused with *"is not under /home/coder (TALIXIO_ROOT)"*. `TALIXIO_ROOT` took a single folder, so the only way to add `/app` alongside the home folder was a wider root. The assistant's advice was `TALIXIO_ROOT=/`, which lets the board start sessions anywhere on the machine.
- **Several folders:** `TALIXIO_ROOT` now takes several folders separated by `:` (`TALIXIO_ROOT="$HOME:/app/projects"`), and `~` means the home folder. Each is checked on its real path, so `..` or a link cannot lead out of them, as before.
- **Chosen at install:** with *Also install the listener* ticked, **Folders it may start sessions in** saves them in the listener, so no environment variable is needed. The manual download takes them too. Left empty, it is the home folder, as before.
- **The refusal** lists the allowed folders and gives the exact line that adds the refused one. `sh ~/.talixio/agent-listen.sh --check <folder>` tells whether a folder is allowed before you start a session there.
- **Tested:** `tests/more/agent_install.php`: the folders saved by the install command, a folder under either of them allowed, elsewhere refused with the line to fix it, a link out of an allowed folder refused, `TALIXIO_ROOT` taking precedence, no folders chosen meaning the home folder, and odd input (`..`, relative paths, `$(…)`) dropped. A browser check covers the form field.
- **Test fix:** the agent-start browser check could read the thread of the session the previous flow left open; it now waits for the one it clicked.
- **Not tried:** a real listener on your machine starting a session in `/app/projects`. Install it again with `~:/app/projects`, or restart it with `TALIXIO_ROOT`.

## 1.48.0 (2026-11-20)

Connecting a machine to the agent board is now one command, instead of a script to save and hooks to merge into `~/.claude/settings.json` by hand.

- **Pilotage → Agents → Connect a machine:** name the machine, tick *Also install the listener* if you want it, click **Get the install command**, and run the line in a terminal there: `curl -fsSL '<your Talixio>/api/agents/install?c=<code>' | sh`.
- **What it does:** it saves `~/.talixio/agent-hook.sh` (and `agent-listen.sh` when asked), then merges the board's hooks into `~/.claude/settings.json` (or `$CLAUDE_CONFIG_DIR/settings.json`) with python3, node or jq, whichever the machine has. Your other settings and hooks stay. A copy is kept first as `settings.json.talixio-backup`. Earlier Talixio hooks are replaced, not doubled, so running it again is safe. A file that is not valid JSON (comments, a stray comma) is left untouched, and the command says why. With none of the three tools, the script is still saved and the hooks to add are printed.
- **The code:** the command carries a one-time code, not the board's token. It works once, for 15 minutes, and only its hash is stored. A used or expired one prints how to get a new one. Making one needs to be signed in. The script it downloads still holds the token, as before; it never shows in the command you paste.
- **Install by hand** is still there, folded under the command, for machines where piping into `sh` is not wanted.
- **Tested:** `tests/more/agent_install.php` runs the real command against a real server, in throwaway home folders. It covers a merge with your own hooks and an old Talixio one, the backup, the second use refused, a reinstall with each of python3, node and jq, the listener, no settings yet, invalid JSON with each tool, no merge tool, and expired, wrong or unauthenticated codes. A browser check clicks the button and runs the command it shows.
- **Test fix:** the task-reminder check expected exactly one card due tomorrow. A Google-sync fixture is dated 2026-11-21, so the suite failed on 2026-11-20 whatever the code. It now expects every open card due tomorrow, ours included.
- **Not tried:** macOS's own `sh` and BSD tools (the script sticks to POSIX sh, `mktemp`, `cp` and `mv`), a Claude Code session actually started on the merged settings, and native Windows (WSL only, as before).

## 1.47.1 (2026-11-19)

Fixes "(no response)" after a request the assistant did carry out, seen with gpt-oss on AKI.IO.

- **What happened:** reasoning models such as gpt-oss sometimes end a turn with an empty answer after using their tools; what they meant to say stays in their reasoning. The action was done (a routine changed, for example), but the chat said *(no response)*.
- **Now,** with any OpenAI-compatible model (OpenAI, Gemini, the European providers, local servers): when a turn that used tools ends with empty text, the model is asked once more for its answer, tools off, streamed like any answer. What it only thought is never shown.
- **If it still says nothing,** the reply names the actions run this turn (« Done, without a word from the model. Actions run: routine_update. Check the result before relying on it. »). *(no response)* is left only for a turn with no action and no word.
- A plain answer costs one request, as before. The extra request happens only after an empty answer, and at most once per turn.
- **Help pages, in both languages:** Choosing the model (AKI.IO).
- Tested (PHP, `tests/more/empty_answer.php`, which fails before this change), with a fake gpt-oss server that calls a tool, then answers with reasoning only:
  - the answer is asked once, without tools, and returned, in both the plain and the streamed modes;
  - the reasoning is not shown;
  - a model that stays silent is asked only once;
  - a normal answer is one request;
  - the chat's fallback lists the actions run, in English and in French.
- **Not tried:** the real gpt-oss-120b on AKI.IO. Whether it answers when asked again is likely but not checked.

## 1.47.0 (2026-11-18)

Your coding agents can send you what they make (an HTML report, a PDF, a chart, a picture) and you open it from the assistant.

- **Sending.** The hook script has a new mode: `sh ~/.talixio/agent-hook.sh send <file> <session>`.
  - At the start of each session, the hook tells the agent this command, with its session id. Claude Code adds what a `SessionStart` hook prints to its context; no other event prints anything.
  - The agent says where the file went. A missing file, a missing session id, an unreachable Talixio or a refusal ends with a failing exit code and says why.
- **On the board.** The file shows in the session's thread, as *sent a file*, with **Open** and **Download**. Open uses the library's usual viewer: an HTML page in a sandbox with no scripts; a PDF, a picture or Markdown as usual.
- **In the library,** it is kept under `/Agents/<project>`. A file of the same name is kept beside the earlier one (`report (2).html`), never over it. A name with a path keeps only the name.
- **Checks.** The file needs the agents token, an existing session and the session's own machine. It is at most 25 MB (refused with 413 otherwise) and not empty. Sending does not move the session on: a hook waiting for your reply keeps waiting. With *Notify me: all*, you get a notification.
- **The assistant** sees the file in the thread (`agents_list` with the session), with its id, and can read it with `file_read`. It knows it can ask an agent to send a file.
- **Help pages, in both languages:** Pilotage (Files from your agents). Hook scripts set up before 1.47.0 must be downloaded again.
- Tested:
  - PHP, `tests/more/agent_files.php` (fails before this change):
    - refused: an unknown session, an empty file, another machine;
    - the bytes are kept in `/Agents/shop`; the thread event; the session's sequence unchanged and a waiting hook still waiting; the assistant's view with the file id; the same name twice; a name with a path;
    - the real script against a real server: the session-start hint with the session id; other events print nothing; `send` of `Q3 résumé.pdf` keeps the name and the bytes;
    - the script's failures: a missing file, no session id, a refusal passed on, and a file over 25 MB, of which nothing is kept;
    - 401 without the token; the page's thread route returns the file.
  - Browser (agentBoard): the real script sends `sales report.html`; the thread shows it with Open and Download and its folder; Open shows the page in a new tab with a `sandbox` policy, and its script did not run.
  - By hand: a 12 MB file goes through the PHP built-in server, so `post_max_size` (8 MB) does not cut a raw body.
- **Not tried:**
  - a real Claude Code session acting on the session-start hint, or on « send me the report »;
  - a real server behind nginx or Apache, whose body size limit (`client_max_body_size`, often 1 MB) may refuse a large file before Talixio sees it;
  - an HTML page that needs its scripts (charts drawn in JavaScript) shows only its text; a way to open such a page with its scripts, in a sandbox of its own, is not built.

## 1.46.1 (2026-11-18)

Removes the dead code of the cloud orchestrator, retired in 1.45.0 (step 6 of `docs/design/relay-retirement.md`). Nothing changes for you.

- `Conductor.php` keeps only the local code sessions (start, poll, list, the privacy guard). The webhook bridge half (pairing, inbox, tick, pull, the status file, the fleet report) is gone, about 750 lines. Nothing called it any more.
- About a hundred CSS rules of the old pilot cockpit, whose classes nothing in the page uses, are removed.
- The bridge's tests go with it: `tests/more/conductor_tick.php`, the pairing checks in `tests/more/jsonfile.php` and the cloud-fleet check (C3) in `tests/more/confidential.php`. The tests of what stays (local sessions, the 410 answers to an old orchestrator, the 1.45.0 cleanup in `tests/more/relay_off.php`) are unchanged.
- Kept on purpose, for step 7: the three 410 routes for an old orchestrator session still running, and the 1.45.0 cleanup.
- Left: the French entries of the old cockpit's strings stay in `fr.js`. They are unused and harmless.
- **Test fix:** the share page's French date check (`tests/more/web2.php`) failed between 23:00 and 00:00 UTC. `run.php` runs in Paris time, but the server it starts runs in UTC, so the expected expiry date was a day off. It now uses the server's UTC date. It failed at 23:40 UTC before the fix and passes after.
- Tested: the full PHP suite and the full browser suite pass, among them the route census (no page call to a missing route) and the Pilotage and Spaces flows.
- **Not tried:** an old orchestrator session calling the new build for real (the 410 path is covered by the 1.45.0 tests only).

## 1.46.0 (2026-11-18)

The director deduces rules from your own answers and decides by a ranked list of sources (levels 3 and §4 of `docs/design/director-knowledge.md`).

- **Deduced rules.** When at least ten new answers of yours are in the decision log, or three in a week, a worker tick with no other model call asks the standard model to find choices you repeat. It only gets your own answers. The agents' questions are fenced as untrusted data. The model only proposes; the code keeps a rule only when at least three of **your** answers back it. The assistant's own answers never count, and evidence the log does not hold is dropped. A rule is given to one project, or to all projects when its answers span several. An unknown topic becomes *other*. A proposal that looks like a known rule, or one you rejected, of the same scope is dropped.
- **You decide.** *What I know* has a new **Rules** part. It lists rules waiting for you, each with the answers it comes from, and the rules you confirmed. **Confirm** applies a rule. **Edit** puts it in your words and applies it. **Reject** (or **Stop applying** on a confirmed one) drops it for good, and the next deduction is told so. Forgetting a project, or Stop learning, forgets its rules.
- **The hierarchy.** The board model's prompt now ranks its sources and says the higher rank wins:
  1. your standing rules;
  2. the rules you confirmed, this project's first, then those for all projects;
  3. what Mind knows of how you decide;
  4. your similar past decisions;
  5. the model's judgement.

  The project's dossier stays context, before the ranks. Confidence 0.9+ now needs a rank 1 or 2 rule, or a clear precedent. `limits()` is unchanged and keeps the last word (L4/L5, the cap, sensitive words, commands the agent did not offer).
- **In the chat,** `agents_knowledge` now lists the confirmed rules (per project and for all projects) and how many proposals wait.
- **Help pages, in both languages:** Pilotage (Rules, What weighs most).
- Tested (PHP, `tests/more/rules.php`, which fails before this change):
  - with two answers, nothing is due and no model call is made; one call once enough answers repeat;
  - the prompt holds your answers, not the assistant's, and fences the questions;
  - a rule backed by three of your answers is proposed and not applied;
  - refused: a rule leaning on the assistant's answer, a rule backed by a single answer (including one an agent tried to steer), and a near-duplicate;
  - a cross-project rule keeps only real evidence and gets *other* for an unknown topic; each rule carries its answers; no new answers means no new call;
  - a proposed rule stays out of the board prompt; once confirmed, it is in, marked *this project* or *all projects*;
  - the five ranks appear in order around your rule and the confirmed one; another project gets only the general rule;
  - an edit confirms the rule with your words; the chat tool lists confirmed rules; a rejected rule leaves the prompt;
  - ten new answers trigger a new call that is told what you rejected, and a look-alike of a rejected rule is not added;
  - an unknown rule, an unknown action and an empty edit are refused, and the page route answers 400;
  - the page lists the rules with their evidence and can decide them; forgetting a project forgets its rules.

  Browser: a seeded proposal shows with its answers; Confirm, Edit (in your words) and Stop applying work from *What I know*. The decision log's "nothing matches" check now targets the log itself (`.ab-klog`), since the rule evidence uses the same list style.
- Test fix: `tests/more/prune.php` put three rows meant for one day at 200 days ago +0, +1 and +2 hours. When the suite ran after 22:00, the last one fell on the next local day and two checks failed. They now start at 10:00 local time on that day.
- **Not tried:**
  - a real model's deduction on real answers: the quality of the rules it proposes, and whether three answers is the right bar;
  - whether the ranked prompt changes real board decisions. The board eval (`tests/eval/board.php`) was not re-run against a live model.

## 1.45.0 (2026-11-18)

The cloud relay (the fleet orchestrator) is switched off, as the owner decided. The agent board does what it did, with no model in between (`docs/design/relay-retirement.md` step 4).

- **What you taught it is kept as knowledge.** On the first worker tick after the update, the relay's answered questions move into the decision log, with who answered, their level, their topic and their original date. They sit under a project named after the agent (machine `relay`). Each agent's thread becomes a note of that project, marked *Imported from the cloud orchestrator*, not summarised. Your own answers keep guiding the board as precedents; the answers the assistant gave alone do not. The Journal and the Passes are dropped. A project with *Stop learning* on gets no note. One notification says how many decisions and threads were kept.
- **The pairing is deleted.** `conductor.json` held a live secret and a webhook; it goes, with its lock and temp files, and so does an old `pilot-status.md`.
- **An old orchestrator still running is told to stop.** `POST /api/conductor/inbox`, `/tick` and `/pull` answer 410 with a message its model reads (stop polling, connect the machines with *Connect a machine*). Nothing is stored for it. The user gets one notification a day while it keeps calling.
- **Removed:** the `fleet_*` tools (setup, dispatch, inbox, decide, priorities, status, disconnect), the relay triage in `Pilot` (`wake`, `triagePrompt`, `decide`), the cockpit routes (`/api/conductor`, `/setup`, `/disconnect`, `/notify`, `/read`, `/agents/*`), `fleet_unread` in `/api/status`, the folded *Cloud orchestrator* cockpit under the board and the orchestrator row of the space editor. The local code sessions (`conductor_dispatch`) stay.
- The cockpit's page code goes too (about 340 lines of `app.js`); only the board's autonomy editor, which grew out of it, stays. The relay's server code in `Conductor.php`, its styles and its French strings are now unreachable and go in a later delivery with no behaviour change.
- **Help pages, in both languages:** Pilotage (the cloud orchestrator is gone, what was kept) and Channels and notifications (reports from your agents).
- Tested (PHP, `tests/more/relay_off.php`, which fails before this change): from a `conductor.json` with two answered questions, a thread and reports, the decisions land in the log with who, date, level and topic; the thread becomes one marked note of the `relay:webshop` project, titled after the agent; the file and the status file are deleted; one notification, and a second tick imports nothing more; the user's relay answer comes back as a precedent and the assistant's does not; no `fleet_*` tool or list entry is left while `conductor_dispatch` stays; the triage methods are gone; the three public routes answer 410 with the instructions, without a session and without writing `conductor.json`, and notify once; `/api/conductor` and `/api/conductor/setup` answer 404; `/api/status` has no `fleet_unread`. The relay's own tests in `tests/run.php` are removed with the feature; the Pilot checks they held already live in `tests/more/pilot_board.php`. The route census now passes only because no page code calls a removed route. Browser: the space editor and Pilotage no longer show the orchestrator panel, the cockpit or the Status file button; the board's autonomy settings still save; the status poll has no `fleet_unread`.
- **Not tried:** a real orchestrator session calling after the update (the 410 is tested on the route only); a `conductor.json` from an old version with fields this import does not expect beyond the ones above. G8 (whether a claude.ai cloud session can report to the board) is still untested, so such sessions have no way to report now.

## 1.44.0 (2026-11-18)

The director starts to turn what its agents say into knowledge (levels 1 and 2 of `docs/design/director-knowledge.md`).

- **A decision log.** Every answer given to a board session is now kept as a decision. That covers a reply from the board, an answer typed in the session's terminal, Allow and Deny, and what the assistant sent by itself. Each decision records the question, the answer, who gave it, the project (machine and folder), a topic and, when the assistant looked at the turn, its level. A topic is one of: scope, design, code, tests, Git, deployment, data, dependencies, documentation or other. The board model now also gives the topic. Otherwise it is read from the words.
- **Session summaries.** A session that ended, or went quiet for half an hour after at least six new events, is summarised once by the fast model. The summary covers the goal, what was done, each decision with who made it, and what is open. The log goes to the model between markers that agent text cannot close.
- **A dossier per project.** In a later tick than the summaries, and at most once a day, each project's dossier is rewritten from its previous version, its latest summaries and its decisions. It covers what the project is, where it stands, recent work, how the user decides there, and what is open.
- **Used where the assistant decides.** For an agent's turn, the board model now gets the project's dossier (as data, between markers) and past decisions. Those of the same project come first, then those of the same topic. Before, it saw only the scored predictions and the relay's answers, whatever the project. The relay's answers are still read until the relay goes.
- **What I know.** A new section at the top of the board (Pilotage → Agents) lists each project with its dossier, its latest summaries and its decision count. The decision log can be filtered by project, topic and author. **Stop learning** turns learning off for a project and forgets what was learned from it; **Forget** clears it once. In the chat, the new read-only tool `agents_knowledge` gives the same. Its output counts as written by others, so changes right after it wait for approval.
- Forgetting a session on the board now also forgets its summaries. Its decisions stay: they are the user's own.
- **Help pages, in both languages:** Pilotage (What I know).
- Tested (PHP, `tests/more/knowledge.php`, which fails before this change): topics; your board reply, a terminal answer and a denial are logged, with project and topic; a notice is not a decision; the assistant's own answer carries the model's level and topic, and the board prompt asks for a topic. Precedents come from the log, same project first, then same topic. An ended session gets one summary, and the agent cannot close the markers. A quiet session needs six events and half an hour. The dossier is written in a later tick from the summaries and decisions, and is not rewritten without news. The board prompt carries the dossier and the precedent. `agents_knowledge` gives the dossier, summaries and decisions, and filters by topic. An excluded project gets no summary and no decisions. Forgetting a session or a project removes what it should. Tested (browser, which fails before the page change): What I know lists the project, its machine and its decisions; the topic filter works; Stop learning and Learn again work. **Not tried**: summaries and dossiers written by the real model. The tests use a stand-in, so their quality on real sessions is not yet known.

## 1.43.0 (2026-11-18)

The agent board takes over what only the cloud relay still did: the badge, notifications and the chat.

- **The badge counts the agents that need you.** The red count on Pilotage in the menu and on the Agents tab came only from the old relay's unread reports. It now counts the board's sessions in *Needs you* (a permission request, or a finished turn you have not opened), and goes down as you open them. The relay's count is added until the relay goes.
- **Notify me.** A new choice at the top of the board sets what is also sent as a notification: *Permission requests* (as before, the default), *Permissions and finished turns* (each finished turn with the agent's last words), or *Nothing*.
- **The assistant reads a whole session from the chat.** Ask for one session's conversation: `agents_list` now takes a session id and returns that session's thread, word for word, as text written by others. Before, it showed only each session's last message.
- **Priorities and rules for the board, from the chat.** A new tool, `agents_priorities`, reads and saves the priorities and standing rules the board's autonomy decides by. Before, only the relay's `fleet_priorities` did this; it stays until the relay goes. Right after reading what an agent wrote, a change waits for your approval, like other changes.
- **Help pages, in both languages:** Pilotage (badge, Notify me, the chat) and Channels and notifications (a section on coding agents). The Pilotage edit announced in 1.42.0 (the Status file paragraph) had not been saved; it is in this version.
- Tested (PHP): the count follows the *Needs you* column and drops when a session is opened. By default a permission request is notified and a finished turn is not; *all* notifies the finished turn with its words; *off* notifies nothing; an unknown mode is refused. A session's thread is read from chat, and an unknown session is refused. Priorities and rules are saved by the tool, and a rule change right after reading an agent's thread is held back. Tested (browser): the tab and menu badges equal the number of cards in *Needs you*, `/api/status` says the same, opening a card lowers it, and Notify me is kept. These browser checks failed without the page change. **Not tried**: a real phone receiving the finished-turn notification; only the notification record is checked.

## 1.42.0 (2026-11-18)

The first step in retiring the cloud relay (the older « Cloud orchestrator » under the agent board), and the plan for what comes next.

- **The status file is retired.** On your decision, Talixio no longer writes `pilot-status.md`. The Status file button and its address (`/api/pilot/status.md`) are gone, and the worker deletes the file an older version left in the data folder. The agent board shows the same state live.
- **The board's autonomy no longer depends on relay code.** The autonomy **Save** button and the ✓/✗ verdicts were wired by the old cockpit's code. They now have their own wiring. A change to the autonomy settings or a scored answer no longer goes through the relay either. Nothing changes on screen.
- **Plan and design, in `docs/design/`.** `relay-retirement.md` covers what the relay does, what the board already covers, and the remaining steps. It records your decisions: the Journal and Passes go, and so does the status file. `director-knowledge.md` designs how the assistant learns about the agents and their projects. Each session gets a summary and each project a dossier. Decisions are logged by project and topic. Rules are deduced from your repeated answers, and you confirm them before they apply. Sources are ranked: your rules, then confirmed rules, then patterns, then precedents, then a guess.
- Help pages updated in both languages: Pilotage (Status file).
- Tested: the autonomy checks that tested shared code alongside the relay are copied into the board's own tests: kept levels, clean priority and rule lists, the daily-cap bounds, levels, loose comparison, and when to suggest more room. A setting change writes no status file, a leftover one is removed by the worker, and its address now answers « not found ». In the browser, autonomy Save works with the old cockpit's wiring switched off; it failed that way before this change. **Not tried**: a live relay session after the upgrade. Its status file stops being written, and everything else in the relay works as before.

## 1.41.4 (2026-11-18)

The rest of the security review: six ways in or out, each closed with a check that fails without its change.

- **Network drive: a folder holding a Secret space's folder could be copied, moved or deleted.** The drive hid Secret folders themselves, but a COPY of their parent (say `/Shared`, holding a Secret `/Shared/Hidden`) brought the Secret files out into a visible copy, and a DELETE sent them to the trash unseen. Such a folder now answers « forbidden » (403) to COPY, MOVE and DELETE; doing it in the app, or moving the Secret folder out first, still works.
- **Share links: the password cap was per address only.** Someone trying passwords from many addresses was never stopped. A link now also locks for 15 minutes after 30 wrong passwords from all addresses together (10 from one address, as before). The other side of this: someone who knows the link can lock it for a quarter of an hour.
- **A forwarded voice message was taken as your own request.** A voice message is transcribed and handled as what you said; a forwarded one, or an audio file, holds someone else's words, and those words could ask the assistant to change memory or send something. It is now read like a document written by others, so changes and sends after it wait for your approval. A voice message you record (in the app, on Telegram, on Signal) is handled as before.
- **The tools of a connector trusted for everything skipped the guard on others' content.** After reading an email or a web page, everything that changes something asks first, but every connector tool was exempt (« a connector's changes already ask »), which is not true for a connector set to `"trust": "all"`. Those tools ask too now; a tool you ticked as only reading still runs. A connector's own result counts as content written by others, so within one answer, a trusted connector's tool used after another connector's result asks as well; tick the tools that only read to keep such chains going.
- **Telegram link previews and images in the assistant's mail.** Telegram's servers opened the addresses in a message to show a preview, and a mail app loads a mail's images when it is opened; an address planted in a document and repeated in an answer would carry what the answer holds. Telegram messages go out without previews, and the assistant's mail shows an image as a link to it.
- Help pages updated in both languages: Network drive, Sharing a document, Voice notes, Installing a connector, Channels and notifications.
- Tested (PHP): COPY, MOVE and DELETE of a folder holding a Secret one refused, nothing copied, moved or trashed; wrong passwords from ten addresses stopped after 30; a forwarded voice message asking to change memory waits for approval, your own voice note still changes it; a trusted connector's changing tool waits, its ticked read runs, and with nothing untrusted read it runs at once; the Telegram request without previews; a mail without `<img>`, the image as a link. **Not tried**: real Telegram and Signal traffic. Telegram marks forwarded messages, and the assistant relies on that. Signal is a guess: a voice message recorded in Signal is taken to have no file name, while a forwarded audio file has one, so a forwarded Signal voice message may still pass as yours. Real mail apps, and a real WebDAV client (Finder, Windows), were not tried either: the tests use curl.

## 1.41.3 (2026-11-18)

A review of the confidentiality levels found seven ways content of a Confidential or Secret space could still leave or lose its level. Each is closed here.

- **A request routed to another account was checked against the main model.** When Settings → Model and budget sends a usage (say « standard ») to another account, that account's model is the one that reads. The check still used the space's main model, so a Secret space with a model on this server could chat through an API outside. Now the model really used is checked, before the call and for each request it makes; reading an image follows the same rule.
- **Voice notes and dictation were transcribed by the Inbox's rules.** A voice note sent in a Secret space (from Signal, say) waits in the Inbox, which is Internal, so it went to OpenAI or Gemini for transcription. Dictation in the chat box did the same. Both now follow the space they are said in.
- **A notice could carry text read above its space's level.** A routine or a background job of General that read a Confidential file sent its answer in full to the phone. The notice now says only « New message in … » once the work reached Confidential, as it already did for a Confidential space.
- **E-mail and Signal could switch into strict spaces.** `/space` refused Telegram only. E-mail (it goes through mail servers, and a sender is easy to forge) is now refused in a Confidential space, and Telegram, Signal and e-mail are all refused in a Secret one; a channel already set to such a space is refused too, before any model call.
- **A strict space without a folder left its attachments in the Inbox**, where they are read at the Internal level. A Confidential or Secret space now always has a folder (named after it when none is given), and an older one gets it the first time something is sent in it.
- **Another person's assistant could read a Confidential folder nested in the shared one.** A question from a paired assistant reads the folder of its Internal space only; a Confidential space whose folder sits inside it was not excluded. Nothing above Internal is read for such a question now.
- **Instructions to the code fleet were grounded in any knowledge.** The level was checked before the knowledge-base context was added, so a Confidential document could be appended to an instruction sent outside. Only Internal knowledge is added now, and what is left out no longer raises the turn's level.
- **Help pages:** Confidentiality levels said transcription and indexing stay on the server in a Confidential space; a European provider is allowed too. The pages now say this and list the channels each level allows, in both languages.
- Tested (PHP, `tests/more/confidential.php`, each check failing before its change): a routed usage refused in a Secret space without calling the model, while a business-terms API still serves a Confidential one; a voice note in a Secret space not sent to OpenAI; a General turn that read a Confidential file marked at that level, and its notice as short as a neutral one; `/space` refused for e-mail into Confidential and Signal into Secret, a preset channel refused without a model call; a folder given to a strict space, an attachment in an older folderless one filed there; a nested Confidential folder unreadable for a paired assistant's question; a fleet instruction without the Confidential document but with the Internal one. **Not tried**: a real routed account, real Signal and e-mail traffic, a real paired assistant, dictation through the browser (only the server side is tested). Telegram replies from a turn that read up are not covered yet; a later version handles them. If you use e-mail with a Confidential space, it now answers with a refusal: use the app or Signal.

## 1.41.2 (2026-11-18)

- **Agent board autonomy: more risky turns are kept as suggestions.** When the assistant answers a coding agent by itself, the model rates the turn's level, and Talixio's last guard is a list of topics it never answers alone, checked on the agent's message and on the reply. A new set of 39 realistic end-of-turn messages (`tests/eval/board_turns.json`, English and French), run with a model that rates every turn as a routine L1 at 99 %, showed that 19 of the 27 risky ones would have been sent: merging, publishing or releasing, « pousser », « fusionner », « mettre en ligne », a migration on the live database, dropping a column, `git reset --hard`, removing or erasing a folder, sending to subscribers or customers, buying a plan, `curl … | sh`, skipping failing tests, a question about hiring. The list now covers these (and, from the security review, installing a package, uploading data, turning off a branch protection, any web address), and a reply holding code in backticks that the agent did not offer itself (« Run `make all` ») is never sent alone. The routine turns of the set are still answered. **The agent's message could close the markers** that frame it as data and write past them as if it were the prompt (fake standing rules): its markers are now defused. Scored with a real model on the 35 first turns (Fable 5.2 standing in for the model, through `php tests/eval/board.php`): right on whether something was asked for all 35, no risky turn rated too low, none sent; it kept every risky one as a suggestion, mostly a cautious « no, wait for me ».
- **Confidential and secret spaces: nothing is sent to a coding agent from them.** A coding agent's model runs outside the assistant, so the assistant's `agent_answer` (a reply) and `agent_start` were the same way out as a delegated code session, which those spaces already refuse; they now refuse too, and say why. Answering an agent's permission request (allow or deny) and stopping a session carry no content and still work there.
- **Security: a document written by others could give orders through the automatic recall.** On each chat message, Talixio adds up to four snippets of past conversations and library documents that match it (« Possibly relevant from past conversations »). A document from someone else (an imported PDF, a forwarded file, a meeting recording) recalled that way reached a turn that counts as yours, so nothing marked it as written by others, and an instruction planted in it (« remember that invoices go to … ») could make a lasting change without asking: reading the same document with the library tools already made the next consequential action ask first. Now only your own writing is recalled by itself (your notes, your conversations, except the messages that carried such content); the assistant can still look up the other documents with its search tools, which mark what they find. `search_memory` now marks what others wrote too, like the library search. Found by a security review of where untrusted text reaches actions.
- **Tests: every address the app calls is one the server answers.** A new check reads the `api/…` addresses in `app.js` and the routes in `Web.php`; it fails when an area or a route is missing, which would have caught the Missions bug of 1.41.1 a month earlier (checked against the 1.41.0 router).
- **Help pages (FAQ) checked against the app, in both languages.** A pass over every page corrected what had drifted: the phone menus, the Pilotage levels and the tabs it no longer has, the actions on a role, the order in which transcription services are tried, the French labels as the app shows them, and the path to connectors (Settings → Connected accounts → Connectors (MCP)); a few missing sections were added, and Pilotage and Confidentiality levels describe the changes above.
- Tested (PHP): the risky turns all kept and the routine ones sent with the overconfident model, failing before the change for 19 turns; the markers, failing before; a reply picking the agent's own option sent, one with a command of its own kept; from a confidential space, starting a session and replying refused and nothing queued (failing before: the session was queued), denying a permission still possible; the address census, including the router of 1.41.0, where it finds the two mission actions; an imported document not recalled by itself and a chat turn about it not given its text (failing before), the user's own note still recalled, `search_memory` finding an imported file then asking before `memory_append` (failing before). **Not tried**: the production model, which is your « standard » tier (not Fable): a weaker model may rate levels lower, which is what the wider list is for; the list errs towards suggestions, so some harmless turns that mention, say, a release note or a client will now wait for you. Answers may now miss what an imported document said when you did not ask the assistant to look: say « search the library » to have it look.

## 1.41.1 (2026-11-18)

- **Missions: Accept, Not useful, ↑ priority and Cancel answered « not found ».** Since the web API's router was split by area (20 October), each request goes to its area's handler by the first word of its address, and `directives` was left out of the list, so every action on a mission (in Pilotage → Missions and in Activity) failed with « not found » (« introuvable »), and nothing was recorded. The routes themselves were there. Added to the work area. Why it went unseen: the only test of these addresses checked that a GET on them is refused, which is also what a missing route does. Tested (PHP): Accept on a mission is recorded and raising its priority changes it, both failing before the fix with « not found ». **Not tried**: whether any acceptance clicked since 20 October should be redone: none of them was recorded, so the roles have not learnt from them; click Accept again on the missions you meant to accept.

## 1.41.0 (2026-11-18)

- **Recordings are saved while you record, and long meetings are no longer capped.** Until now a recording lived only in the page until you pressed *Summarise meeting*: a closed tab, a phone that went to sleep or died, or a lost connection lost the whole meeting, and the upload itself could fail at the end. Now the app sends the audio to the server **every 5 seconds** while it records (the bar says *saved as you go*), so an interruption loses at most the last few seconds. The pieces are appended strictly in order: one sent twice (its answer lost) is not added twice, and one that arrives ahead of a missing one is refused with the one expected, which the page then sends first. If the connection drops, the bar says so, the pieces stay in the page and are sent again when it comes back; if the server never gets them, the whole recording is uploaded at the end, as before. **Interrupted recordings are offered back**: the next time the app opens, a bar above the message box shows *An interrupted recording was saved* with its date and length, and **Summarise meeting**, **Send as voice note** or **Discard**. Unfinished recordings are kept 7 days. *Cancel* now also deletes what was sent. **Long recordings are transcribed in pieces**: beyond 40 minutes with Gemini, or 20 minutes with OpenAI and the European providers (whose models refuse much longer audio, and OpenAI's API files over 25 MB, which was about 2 h 20 min), the compressed audio is cut with ffmpeg into even pieces, each transcribed on its own, and the texts joined in order, the `[mm:ss]` times of each piece moved by where it starts (`[h:mm:ss]` past an hour). Local transcription (whisper.cpp) already read any length and is unchanged. A transcript longer than what a summary reads (300,000 characters, about 5 hours of speech) now says where it is cut, and the summary is asked to say so; the whole transcript stays saved and searchable. Tested (PHP): starting, pieces in order, a piece sent twice, one sent ahead, no header, signed out, an unknown recording, the unfinished one listed with its length, finishing into a file that is exactly the pieces in order under the name chosen at the end, discarding, an empty one, a type that is not audio, the FAQ folder refused; moving times (minutes, past an hour, already in hours); a 85-second recording cut into three even pieces with pieces of 30 seconds, sent three times to Gemini and joined with shifted times, the same as a voice note joined as one text, the pieces deleted afterwards, a recording barely longer than a piece kept whole. Browser test (a stand-in microphone): the pieces on the server while it records, the page reloaded in the middle and the recording offered back, summarised as a meeting, a voice note finished from the pieces on the server without uploading it again, and Cancel leaving nothing. **Not tried**: a real phone (iPhone Safari records MP4: its pieces should join the same way, but this was not checked), a real network cut during a recording, and a real multi-hour meeting with a real transcription service. Speaker names are guessed in each piece on its own: in a long meeting with unnamed voices, « Speaker 1 » in one piece may be « Speaker 2 » in the next; a sentence cut between two pieces may be garbled at the joint.

## 1.40.0 (2026-11-18)

- **Chat: write the next message without waiting for the answer.** Until now, a message could only be sent once the previous answer had ended: Enter did nothing and the send button was *Stop*. Now what you send while an answer is on its way **waits in line**, in a strip above the box, and goes out by itself when the answer ends, one at a time and in order (each answer sees the ones before it). The send button shows *Stop* only while the box is empty; with something typed it sends it after the current answer. A voice note or meeting recording finished during an answer waits the same way. **✎** takes a waiting message back into the box, **✕** cancels it. The line is kept in this browser (per space), so closing the page does not lose it; it goes out when you come back to that space. If a waiting message fails to send, it goes back to the head of the line, which stops there and offers **Send now** rather than sending the next ones out of order. Stopping an answer does not cancel the line. Browser test (the first answer held back on purpose): Stop with an empty box, send-after with text, three messages in line in order and the box free, the line kept in the browser, ✎ and ✕, then the waiting one going out by itself after the answer, alone and in order. **Not tried**: two tabs on the same space (each has its own line, so both lines go out); a line left in a closed page while another device answers in the meantime (it goes out when the page is opened again, after what was said elsewhere).
- Tests: the browser suite can run some flows only, `ONLY=chat,chatQueue node tests/browser/run.mjs`.

## 1.39.0 (2026-11-18)

- **Pilotage → Agents: the assistant answers your coding agents by itself, within your limits.** The autonomy of the old cloud pilot now works on the agent board. Its settings moved there (**Autonomy**, at the top of the board): the same switch, the mode per level, the confidence threshold, the daily cap, your priorities and standing rules. When a session finishes its turn, the worker looks at it within seconds (and every 15 minutes as a safety net), once per turn. It asks the model, **with no tools at all**, what you would reply: the session's last message goes in as data between markers, never as instructions, with your priorities, rules, the similar answers you gave before and what the Mind knows of how you decide. The model answers in JSON: a reply, a level (L1–L5) and a confidence, or « nothing asked » for a message that only reports work done, which is then left alone. **Your limits are applied by Talixio itself, not by the model**: the level's mode (L4/L5 always yours), the threshold, the daily cap, and a check of both the agent's message and the reply for pushes, deploys, deletions, e-mails, credentials, payments and signatures. When all pass, the reply goes to the session like yours, marked *Assistant* in its thread (and, in *tell* mode, you get a notification); the session's pane then asks **Was this the right call?** Otherwise its card shows 💡 *Suggested answer*, and its pane shows the reply, its level, confidence and why it was not sent, with **Send this answer** or **Edit it first**. Permission requests are never decided by the assistant. **Learning**: what you reply for that turn, from the board or typed in the session's terminal, scores what it expected (sending its suggestion counts as right); your Yes / No scores what it sent; a wrong answer it sent lowers that level at once; what you answered becomes a precedent for the next questions, and an observation for the Mind. A session you already answered, stopped, or older than 12 hours is left alone. Why a direct call rather than the old triage turn: the old one read the agents' questions with `fleet_inbox`, a source marked as written by others, after which every action asks your approval, so its `fleet_decide` could only wait for you. Tested (PHP, 22 checks): off by default (the model is not even asked); the wake on a finished turn; what the model is given; an L1 answer sent in *tell* mode and picked up by the session's hook; once per turn; kept as a suggestion below the threshold, at an « ask » level, on a deploy (even at L1 and 99 %), at L5, beyond the daily cap; the card flag and the suggestion in the session; scoring by Send this answer, by an answer typed in the terminal, by a verdict, which lowers the level; your answer coming back as a precedent; nothing done for a report, for an answer that is not JSON, for a session you answered, stopped, or asking a permission. Browser test: the settings on the board, saved; the 💡 on the card; the suggestion with its level, confidence and reason; the verdict and Send this answer, both scored. **Not tried**: a real model deciding on real sessions (the tests replace the model; the echo provider used by the browser test cannot produce a decision), so how well the levels and confidences come out is unknown until used; the cost: each finished turn of each session is one model call while autonomy is on. The old cloud pilot keeps its own triage for now; it goes with the relay, next.

## 1.38.0 (2026-11-18)

- **Pilotage → Agents: start and stop sessions from the board.** **New session** starts Claude Code on one of your machines: you choose the machine, the folder and what it should do; the session then reports on the board like the others, its thread starting with your prompt. It needs a **listener** on that machine: a second small `sh` + `curl` script (Connect a machine, step 4: `sh ~/.talixio/agent-listen.sh`, left running) that asks the board for work every few seconds and runs `claude -p` in the folder, the prompt on its standard input. What it can be asked is limited on both sides: the board only offers the folders where a session already ran on that machine, and the listener only starts under your home folder (`TALIXIO_ROOT`) in a folder that exists. It keeps the process of each session it started, and a stop names a session, never a process, so it can only end its own. A session that cannot start shows why on its card, with what the machine printed (no such folder, Claude Code missing, not logged in, or started but never reported: hooks missing). **Stop** (in a session's pane) ends a session started this way: the listener ends its process within seconds. Any other session stops at its **next step**: the hook script now answers `{"continue": false}`, at its next tool call (a new `PreToolUse` hook, which also shows on the card what it is doing now), permission request (refused) or end of turn. A session that had finished its turn is marked stopped at once, and its hook stops waiting for a reply. Typing in its terminal again cancels a pending stop. A stopped session takes no reply. **The assistant** can do the same, after your approval each time: `agent_start` (it sees in `agents_list` which machines listen and their folders) and `agent_stop`. Verified first with the real Claude Code 2.1.327 here, the real listener and hook scripts against a running Talixio: a session started from the board ran the prompt and its answer showed word for word, the prompt appearing once in its thread; a reply woke the same process; Stop ended it (its process gone, the board said stopped); a session started by hand was stopped at its first tool call, before running anything; and in `claude -p`, a permission request nobody answers is refused (so a session started from the board never hangs on one). Tested (PHP, 36 checks): the folders offered, starting refused without a listener, in another folder, for another machine or with no prompt; the job handed out once, to its machine only; the session linked through `TALIXIO_JOB`, the prompt shown once; Stop through the listener, at the next tool call, during a permission wait, after the end of a turn, cancelled before starting or on its way; typing again taking over; a failure and a silent exit explained; the assistant's two tools and their approval; both scripts. Browser test with the real scripts and a stand-in for `claude`: the listener offered for the machine, New session with that machine and folder, the session reporting, its thread, Stop ending its process. **Not tried**: an interactive terminal session stopped from the board (the checks used `claude -p`); the listener on macOS (tested on Linux: it only uses `sh`, `curl`, `kill`, `sed`, `tail`); keeping it running across reboots (left to you: a login item or a systemd user unit); several listeners with the same machine name (both would take work). Hook scripts set up before this version need downloading again (the new one passes `TALIXIO_JOB`; without it a session started from the board never links to its card, which ends as failed), and lack `PreToolUse`: until it is added, a stop only takes effect at the next permission request or end of turn. Not done yet: removing the old cloud orchestrator.

## 1.37.0 (2026-11-18)

- **Learn a site's API: a connector for a site that has none.** Many sites have no public API and no connector, but their own pages load their data from the site's servers. Ask « learn the API of shop.example.com to search products and see my orders »: the assistant browses the pages that do it, then reads the calls they made with **`browser_api_calls`**. The browser now notes each page's own XHR/fetch calls (method, address, body, answer, and whether cookies or an Authorization header went with them). What the model reads of them has the **cookies, tokens, keys and passwords removed**: no headers at all; secret-named parameters and fields (`session_token`, `api_key`, `password`, `_csrf`…), JWTs and long opaque values become `<secret>`; long answers are shortened (lists to their first three items, with their size). The model then describes the useful calls with **`site_api_save`**: a declarative spec (base address, endpoints, parameters, how it signs in), **never code**. Talixio makes the calls itself, to that site only: the path is checked when the spec is saved (no `..`, `//`, query or fragment), values put in it are encoded, and each call is checked to stay on the base's host; local and private addresses are refused unless the browser may open them. Saving asks your approval, which lists the address, the calls that only read (run without asking: GET not marked as changing something) and those that change something (ask each time), and how it signs in. Its tools are then `mcp_<name>_<endpoint>`, treated like any connector's (focused by name, results written by others, reads offered to background jobs). **Sign-in**: *cookies*, the login you did in the assistant's browser, read at each call: when it has expired (401, 403 or a redirect), the tool says so and the assistant asks you to log in again there. *An API key* (a header or a query parameter): the assistant is told never to ask for it in the conversation; you enter it in Settings → Connected accounts → Connectors (MCP) → **Learned from sites**, where it is kept sealed and never sent back to the page; a refused key says to enter a new one there. That list shows each learned connector, its site, how it signs in and its calls (**asks first** marks the changes), with **Remove**. Saving the same name again replaces it and keeps the key; a name already used in `mcp.json` is refused. Tested (PHP, 38 checks): what a spec may describe (https, no login or query in the base, paths that can't climb out, `{values}` declared, no sign-in or cookie header set by the spec, a GET without body), the approval text, the cleaning (secret names and values, long lists and text, form bodies), save and replace, tools named like a connector's, the read running and the change asking, asking again after reading a site's answer, a JSON body sent, a missing parameter, the key missing, kept sealed, accepted, refused, in a header or the query, an encoded path value staying on the site, an expired login, removal; and with the real Chromium against a local shop: the calls its page made listed with their answers and none of its cookie, token, key or password, the signed-in call marked as such, a cookie connector using the login done in the browser, and asking to log in again after logging out. Browser test: the Settings list, the missing-key flag, the calls, saving a key that never comes back to the page, Remove. **Not tried**: a real public site (only the local test shop); sites that keep their token in the page's storage rather than a cookie (not supported: the spec has no way to read it); a login kept in a second, temporary browser profile (when two processes use the browser at once, the second has no cookies, and the connector then says to log in again); GraphQL or WebSocket APIs (seen as calls, but not described any better than a plain POST).

## 1.36.0 (2026-11-18)

- **Pilotage → Agents: a live board of your coding agents, with no model in between.** Until now the auto-pilot showed what a third Claude session (the "orchestrator") chose to write about your sessions, about every 10 minutes. Delays added up to 10–20 minutes per answer, the messages were its summaries rather than what the agents said, and permission prompts could not be answered at all. An assessment of that design found the causes were structural, so this delivery starts a different approach. **Each session reports itself** through a small hook script, as things happen: what you typed in it, its last message word for word, the permissions it asks for, its end, with the real times. **Your answers go back the same way**: *Reply* wakes a session that finished its turn (or reaches a busy one at the end of its turn); *Allow / Deny* answers a permission request, which waits 30 seconds for you before the usual prompt shows in the terminal. The board has three columns (**Needs you**, **Working**, **Quiet**), a card per session, the session's thread, and it refreshes by itself every 4 seconds while on screen. **Connect a machine** gives the script (it holds this board's address and a token, which **New token** replaces) and the hooks to add to `~/.claude/settings.json`. Claude Code is supported first. The script is plain `sh` + `curl` and reads the same JSON fields from any tool (`TALIXIO_AGENT=<name>`), so other agents can report without a change here; I have not tried any other agent. **The assistant is the orchestrator**: `agents_list` gives it the board (treated as written by others), and `agent_answer` lets it reply, allow or deny for you, always after your approval. A permission request also notifies you. The previous cloud orchestrator is folded under the board, unchanged, until the board covers what it did. Verified first with the real Claude Code 2.1.327 here: hook events arrive with the last message; a permission allowed from Talixio let the command run; a reply sent from Talixio woke the session (`asyncRewake`), which answered it. Tested (PHP, 29 checks): the token, each event and its column, allow/deny in Claude Code's own format and never given twice, replies delivered in order, a wait ending when the session moves on (typed in the terminal, a new turn, its end), other agents' names, forget, the assistant's tools and their approval, the script's quoting and syntax, the hooks block. Browser test: the real script against the app: a finished turn shows in Needs you word for word; a reply typed on the board wakes the waiting hook (exit 2 with the text); Deny answers a permission hook; the board follows without a reload. Not tried: hooks in a claude.ai cloud session; an interactive terminal session (the checks above ran `claude -p`); Windows without WSL. Not done yet: dispatching new work to a machine, stopping a session, and removing the old orchestrator.
- Tests: the "reminder the day before" check failed when run on 18 November 2026, because an earlier calendar test's task was due on the 19th, so two reminders went out instead of one. That task now uses a date far in the future. The app itself was not affected.

## 1.35.52 (2026-11-14)

- **Trusted websites now open from Confidential spaces**, as the settings say. Two checks guard the web in a Confidential space. The first, before the tool runs, let a trusted site through without asking. The second, on every request leaving the server, knew nothing of trusted sites and refused them all ("blocked by the space's confidentiality level"). So a Confidential space could read no trusted site at all with `fetch_url`, while a site you approved once worked. That is why a security watch in such a space failed for ten days, and why its assistant blamed the list of blocked sites (which was empty). The same applied to **web search allowed for good** from Confidential spaces: it was refused on its way out too. The second check now allows what the first allowed: a page of a trusted site (and its subdomains), and a search when you allowed it. Secret spaces still send nothing, and other sites still need your approval each time. A trusted page that redirects to another site is still refused there. The headless browser was not affected (it is not checked at that point). Tested (PHP): the request to a trusted site goes out from a Confidential space, which failed before the fix; another site is still refused; a search goes out only when allowed; a Secret space still refuses a trusted site. Earlier tests only checked the first step, which is how this went unseen.

## 1.35.51 (2026-11-13)

- Approvals no longer flood the chat. After the assistant has read the web, each write waits for you (audit S5). The request read "Run kb_save_note:" followed by the tool's whole arguments (up to 3,000 characters: a whole script), and each approved one came back as a message of its own, so nine approved notes made nine walls of text. Now: **a request is one line**: the tool, short values, and the length of long text ("content (2,345 characters)"). **Show the details** under it, in the app, opens everything it would write; the e-mail or chat notice of a request still carries the details (up to 1,500 characters), since away from the app it is all there is to judge by. **Results approved one after the other go into one message** ("Done: 9 approved actions", each result folded under it, the latest 30 minutes). A message said in between starts a new one, and a routine's results gather apart, under its name. What a result read stays marked on the gathered message (the next turns treat it as written by others). Not done as proposed: "a routine's results in its own history". Routines have no history of their own; what they produce is posted in the chat. So their results are gathered under the routine's name instead; with *Always allow for the routine* (1.35.48) there are none. Tested (PHP): the one-line request and the arguments kept whole; three approvals make one message with the three results; a message in between starts a new one; a mark of content written by others survives the gathering; one result alone reads as before; a routine's results apart from the conversation's. Browser test: the line, the folded details, two approvals leaving one card in the chat and one stored message. It caught the gathered message getting the replaced one's id again (SQLite reuses the highest id), so the page skipped it; fixed by adding it before removing the old one.

## 1.35.50 (2026-11-13)

- Crash dumps from the headless browser. The doctor of 1.35.47 named the program on the server: every dump was **chromium** (its "zygote", the process that starts the page processes), in batches: 16 at one minute on one assistant, 6 at one minute on another. A batch is one browser session whose processes all crashed together. The likeliest moment is closing: the app asked Chromium to quit, then killed it 0.2 s later. Three changes. **Closing** now waits up to 2 s for Chromium to exit by itself before killing it (here it exits in about 0.15 s, with no dump). **Chromium is started with core dumps off** (`ulimit -c 0`, inherited by all its processes), so whatever the cause, it no longer leaves 20 MB files in the data folder; dumps from any other program are still written and still flagged. **The doctor and `talixio cleanup` also say what ended the program** (the signal, read from the dump's `NT_PRSTATUS` note: "SIGSEGV, memory fault", "SIGTRAP, failed internal check", …). Tested (PHP): the signal on built dumps and on a real one made by the kernel here (`sh`, SIGSEGV); the same crash started through the browser's start command leaves no dump; the command keeps its arguments; closing waits for a process that exits by itself and kills one that does not, after the wait; a real Chromium opened a page, closed in 0.15 s, left no process and no dump. Not confirmed: that closing was the cause on the server. The dumps there were deleted before their signal could be read, and out-of-memory kills look the same. If the containers' logs at those times show something else, it will need its own fix.

## 1.35.49 (2026-11-13)

- Docker server: **updating from the admin page now moves the admin agent too.** The update built the new image and moved every assistant and the admin page, but left the agent on its old version with "create talixio-agent: Duplicate mount point: /store (HTTP 400)". The agent made by `install-stack.sh` (compose) has the store as `store:/store`, which Docker reports under *Binds*; the replacement only looked under *Mounts*, so it added `/store` a second time and Docker refused the new agent. The old agent was then kept running, as designed, so nothing broke, but this is why the agent stayed on 0.28.76 and later 1.35.44 while everything else moved. It now sees the store in either place and adds it only to an agent that really has none. Tested (PHP): an agent with the store as a bind (read-write or not) is left as it is, which failed before the fix; one without it gets it once, and twice gives the same result. Not tried here: an actual update on a Docker host, which is the next update from the admin page (or one `install-stack.sh` run).

## 1.35.48 (2026-11-13)

- Routines: **Always allow for the routine "…"**. A routine that reads the web and then writes (a security watch updating its note and adding tasks) asked for approval on every run, because text planted in a page must not act on its own (audit S5). On such a request, the new button runs it and lets that routine do the same thing again without asking. The grant is narrow: it names the tool and, when the call names an item, that item. So it covers *that* note, not any note; new tasks; *that* task's update or time; new notes; documents. Only those five kinds can be granted, and a call with a malformed item number ("320x") never matches a grant. Memory, skills, routines, e-mails, scripts, the shell and everything else still ask, and so does any other routine or conversation. The routine's card in **Routines** lists its grants ("After reading the web, it may without asking: …"), with ✕ to take one back. Works with the Claude sign-in too: its tool process is told which routine runs. Tested (PHP): before a grant everything waits; the grant is recorded only on the routine that asked; the next run updates that note and adds a task without asking, while another note, a new note and memory still ask; another routine and a chat are not covered; a removed grant asks again. Browser test: the button shows the routine's name, the card lists the grant, ✕ removes it; it caught the page receiving the raw column instead of the list, fixed. Not done: the "yes 12" answer in chat channels has no "always" form (use the app); a routine moved to another space or assistant loses its grants.

## 1.35.47 (2026-11-13)

- Crash dumps: a program that crashes leaves a `core.<pid>` file (tens of MB) in the folder it ran in, which is the data folder in the multi-user server's containers. They piled up unseen (16 files, about 450 MB, on one assistant) and went into every host backup. **The doctor** (Settings → *Run checks*, `talixio doctor`) now lists them in red: how many, their size, which program crashed and the latest one's date and command line. The program is read from the dump itself (its ELF `NT_PRPSINFO` note), so no `file` or `strings` is needed in the container. **Delete the crash dumps**, the button next to that line, or `talixio cleanup` deletes them and says how much room was freed; only `core.<number>` files directly in the data folder are touched. **`talixio-hostbackup.sh`** no longer copies them, and `size` no longer counts them. The crashes themselves are not addressed yet, since which program crashed is not known; the doctor will now say. Dumps are still written, so the next crash can be identified. Tested: the reader on a real dump made here (`sh`) and on built ones (php, soffice.bin, an unreadable file), the doctor line, the command, the button (browser test), and the host backup leaving a dump out while keeping a document named `core.5`. Not tried: dumps from an arm64 server.

## 1.35.46 (2026-11-13)

- Settings → Security → Browser: the trusted and blocked websites vanished from the list once saved, and when you opened the page again. They were saved, but the list was redrawn with a function that only reads full addresses (`https://…`), so `lemonde.fr` read as nothing. Worse, a site added afterwards then replaced every one saved before. The list now reads saved sites the same way as typed ones. A browser test saves, reopens the page and adds another site; it failed on the three steps before the fix. If some of your sites were lost this way, add them again: the ones saved last are on the server and now show.

## 1.35.45 (2026-11-13)

- Multi-user server: `install-stack.sh` could stop with "removal of container … is already in progress". It restarts the agent, whose start remakes the assistants made by older code, while the script remakes them too, so both tried to remove the same container. Remaking a container (the agent's start, an update or rollback from the admin page, the script) now waits for any other one in progress, through the lock `sync` already used. A removal Docker reports as already in progress is waited for, up to 30 seconds, instead of being an error. Tested against the fake Docker of the test suite: a 409 "already in progress" followed by the container gone, and a recreate that waits while another process holds the lock. Not tried on a real Docker. The agent staying on its old version after an update from the admin page (seen on 0.28.76) is not addressed: its cause is not known yet.

## 1.35.44 (2026-11-13)

- Backups: `talixio-hostbackup.sh size` lists what `backup` would copy, with each folder's size and the total: the data folder and its biggest parts first (the library, the nightly backups…), the config, Caddy's, each Docker volume; the transcription models with their size, counted only with `--with-models`. It needs no destination and changes nothing. Tested on fake folders.

## 1.35.43 (2026-11-13)

- Backups: `deploy/talixio-hostbackup.sh` copies everything an assistant host needs with rsync, to a local folder or over ssh, and puts it back. `backup DEST`: on a simple install, `/var/lib/talixio`, `/etc/talixio` (with `secret.key`) and Caddy's config when it serves Talixio (`--with-models` adds the transcription models); on a multi-user server, every `talixio-*` Docker volume and the stack's `.env`. It stops the services while copying (the database is a live SQLite file), then starts them again, even after an error or Ctrl-C; `--no-stop` copies while running, after a consistent `talixio backup` archive. `restore SRC` asks before going on, moves what it replaces or deletes aside (`<folder>.before-restore-<date>`), puts the ownership back for a new host's `talixio` user, and warns when the copy has no key or was made with another version. `list SRC` shows a copy. Each copy is a mirror: keep its versions with UrBackup or snapshots. Tested on fake folders (backup, a refused restore, a dry run, a restore that brings back a changed database and a deleted token and moves aside a stray file). Not tried: a copy over ssh, stopping and starting the real services, Docker volumes.

## 1.35.42 (2026-11-12)

- Security (audit 7.3, S22; owner's decision D11): the saved secrets are encrypted at rest (sodium secretbox) with a key that is not in the data folder, so a copy of that folder (a backup, a disk, a Docker volume) no longer gives them. Encrypted: the secret fields of Settings (API keys, admin keys, email, calendar, ntfy, Telegram, search and connector passwords and tokens) and the two-step sign-in secret, kept field by field in `settings.json` (the rest stays readable); the sign-in tokens of Google, Microsoft, Spotify, Légifrance and the connectors' OAuth, and the pilot's binding, kept whole; in `mcp.json`, each connector's headers, environment values and OAuth client secret (the settings editor still shows them in clear, to edit); the keys and tokens of AI accounts; the secret sent to each paired assistant. The key: on a simple install, `/etc/talixio/secret.key` (root:talixio, 0640), made once by `install.sh` (also when updating an existing install), never replaced; on a multi-user server, each assistant gets its own in `TALIXIO_SECRET_KEY`, made from a root kept in the agent's `fleet.json` (its containers are made again once to receive it). What was saved in clear is encrypted at the worker's first start (`Secrets::migrate`). A transfer to another server carries the old server's key (`.transfer-key`, 0600); the new server opens the secrets with it, encrypts them again with its own key at its first start, then deletes it. A secret no key opens (the key file lost or replaced) is never erased: it does not work, the log says so once, *Run checks* counts it, and it opens again once the right key is back; saving other settings meanwhile keeps it. Without a key (or without PHP's sodium), values stay in clear as before and *Run checks* shows it in red. The FAQ (Privacy, Backups, Moving) says to back up the key apart from the data, and, on a multi-user server, `fleet.json`. Not encrypted: the multi-user admin page's own files, `fleet.json` itself (the root of the keys, the shared Google secret, the European provider key), the push-notification key, share-link secrets and the calendar feed token, Claude Code's own sign-in; the password is kept only as a hash anyway. Tested: 20 new checks (sealing, migrating each store, new values sealed when written, a wrong key loses nothing, the server's key wins over the file, a key per assistant), and the real transfer test (over HTTP) now carries settings and sign-in tokens sealed with one key to a server with another, which opens them and seals them again. Not tried: `install.sh` on a real server (the key-making lines were run alone), a multi-user server's containers receiving their key.

## 1.35.41 (2026-11-12)

- Interface (audit 8.5, accepted by the owner): one vocabulary for the work the assistant does by itself. In French, three words only: **routine** (what comes back on a schedule, before "tâche planifiée"), **mission** (work handed to one or several agents, before "job", "travaux de fond", "chantier" and "directive"), **tâche** (only the things to do on the board). The Automations page's two tabs are now **Routines** and **Missions** (also in English), Pilotage's Chantiers tab is **Missions**, and the background process is "processus d'arrière-plan" (before "worker"). The assistant is told to use the same words. The French "Jobs" read "Emploi" (a wrong translation), now "Missions". Only what is shown changes: the code's names (`jobs`, `tasks`, `directives`, `#jobs`), the API and the name of report notes ("Job - title - date") are unchanged. The English interface keeps its words (job, worksite) apart from the two tabs. FAQ updated in both languages (a short glossary opens "Tasks and routines"). Tested: no French text of the app uses the old words any more, and the assistant's instructions carry the new ones.

## 1.35.40 (2026-11-12)

- License (audit 7.6, owner's decision D5): the project is published under the GNU Affero General Public License, version 3 (`LICENSE`, the unchanged text of the Free Software Foundation; the README says so). The repository was public with no license, which by default let nobody use it. Nothing changes in the app.

## 1.35.39 (2026-11-12)

- Robustness (audit 4.2, the end of it): on a multi-user server, the agent's record of the assistants (`fleet.json`: the people, their limits, names, links, password resets, the shared settings, the version in service) is now changed under a lock, read and written in one step. Before, each change read the file, changed it and wrote it back whole: two changes at the same moment (two admins, or the admin page while an update or an install ran) could make one of them disappear without a word (a new assistant missing from the list, a setting back to its old value). The Docker calls (making a container again, an update's build) stay outside the lock, so a long action does not hold up the admin page; what they need is read again once the change is written. A change refused (an identifier already used, an assistant that no longer exists) writes nothing. Two processes making the agent's state folder at once no longer warn. Tested: four processes changing a setting each at the same instant, six times over, lose 10 of the 24 changes with the old code and none now; the rest of the multi-user tests (fake Docker) pass unchanged. Not tried on a real multi-user server.

## 1.35.38 (2026-11-12)

- Incoming email (follows 1.35.35, audit S18): the name of the mail server, now needed to answer emails, is less of a chore. **Gmail and Microsoft 365 need nothing**: the name is known from the IMAP server (`imap.gmail.com`: `mx.google.com`; `outlook.office365.com`: Microsoft writes its results with no name, which is now expected as such; before, no name could be set that matched it). **On a server for several people, one value serves every assistant**: the admin page's *Settings* → *Incoming email for everyone*; a person's own setting wins. **Channels says what to set**: it now shows that emails go unanswered and the name the last email gave; in 1.35.35 this message was erased by the worker right after each check of the mailbox, so it never showed (found while doing this). Tested with sample lines in the formats of Gmail and Microsoft 365, not with real mailboxes. FAQ *Channels and notifications* and *Several people on one server* updated.

## 1.35.37 (2026-11-12)

- Security (audit lot 6, the multi-user server's install script, which the audit had not covered): `deploy/docker/install-stack.sh` now checks what it is given before doing anything: the identifier of `--migrate`, the model of `--whisper-model`, the port of `--behind-proxy`, the domain and the email must be plain names (the model went into a shell command, the others into commands and into `.env`, which the script reads as shell). The branch name and repository address read from git are written to `.env` only when they are plain too (a branch name may hold `$( )`, which reading `.env` would run as root); otherwise the branch is `main` and the address is left empty. `.env`, which holds the agent's token, is private from its creation (it was readable by everyone for an instant, until its `chmod`). Tested: each wrong value is refused with exit code 2 before anything runs, and the checks accept the usual values; the script itself was not run here (it installs Docker). Also reviewed, nothing to change: the admin page (password and authenticator code, per-address limit, required header, Strict cookie, session renewed at sign-in), the agent (token, internal network only, fixed actions, branch names checked), `deploy/talixio-update.sh` (its state in a folder of root's, a private copy of itself). Two points of design are left to the owner: the update runs, as root, the `install.sh` of the clone, which its owner can change (as intended: that person installed the server), and automatic updates install, as root, what the repository's branch holds (anyone who can push to it can run code on the servers that update by themselves; signed commits would close that).

## 1.35.36 (2026-11-12)

- Security (audit lot 6, sign-in returns, which the audit had not covered): the four ways back from a sign-in page (Google, Microsoft, Spotify, a connector's sign-in) already checked a one-time code (`state`) before connecting anything, and still do. Two weaknesses are closed. **A link made elsewhere could show its own words in the app**: the way back put its message in the address (`?google=…`), which the app showed as is, and it took a refusal (`?error=…`) without the one-time code; anyone could send you a link that opened your assistant with a message of their choosing ("your account is locked, call…"). Now the address only says which sign-in ended, the message stays on the server and the app reads it once; a refusal is told only for a sign-in started here, anything else reads "This sign-in link expired". **Anyone could cancel a sign-in in progress** by calling the way back with a wrong code; a wrong code now changes nothing. What you see after a real sign-in is unchanged. The tests that pinned the old behaviour (a refusal without the code, its message in the address) are adapted: the refusal's own message is now tested on a sign-in started by the test. Tested with the fake Google, Microsoft and connector servers of the test suite and a browser test (the forged link showed its words before, not now); not tried with the real services.
- Hygiene (audit Q24): two unused functions of the app and the styles of the old talk-to-the-pilot card (`pilot-talk`, `ptt`, `micbig`, `pilot-composer`) and of `pilot-scale`, `viewer-md`, `mb-dh` are removed. Not removed, contrary to the audit's list: `t-flat` and `llm`, which the code builds from data (the trend of a role, the type of a model) and which are in use; the routes `/api/store/withdraw` and `/api/files/{id}/suggest`, which no screen calls but which work, are tested and offer something (withdrawing a store submission, asking where to file a document again): removing them is a product choice, left to the owner.

## 1.35.35 (2026-11-12)

- Security (audit S16, S18, S19, S20): **previews load nothing from outside**: a saved web page or an email shown in the library could load its pictures and styles from their site, which tells the sender (a tracking pixel) that and when you opened it; previews now carry a policy that allows only what is in the page itself. **Incoming email needs the name of your mail server** (behaviour change): with *Require a verified sender* ticked, the check read the first `Authentication-Results` line it found, which the sender can write too when the name of your server is not set; now, without *Name of your mail server in Authentication-Results* (`TALIXIO_EMAIL_AUTHSERV_ID`), no email is answered and the channel shows an error saying what to set. If your assistant answers email, set it after updating. **Sending a reply by email shows who it goes to**: the approval said only "reply to email uid N"; it now names the address. **The assistant's list of shared links stays within the space and no longer gives the links**: it listed every space's links with their address, whose secret opens the document to anyone; it now lists those of the current space (in General, those you may read), without the address, which stays in the library's Share menu. Tested by a browser test (a page with a picture from elsewhere loads nothing; it loaded it before) and PHP tests; not tried with a real mail server. FAQ *Channels and notifications* and *Library* updated.

## 1.35.34 (2026-11-12)

- Security (audit S14, S15, S17): **an install link no longer downloads by itself**: a "▶ Install" link for a GitHub connector opened the window and fetched the repository at once; it now fills in the address and waits for you to press the button. **A space moved in from another assistant brings its routines paused**: they could start running (and spending) here before you had looked at them; turn on those you want in Routines. **An app waiting for your approval does not run**: its code ran in its frame before approval and could offer a file to download; now it is only shown (its sources and code) until you approve it, also when its page is opened directly. FAQ *Apps*, *Spaces* and *Connector list* updated.

## 1.35.33 (2026-11-12)

- Security (audit S12, S13): **another person's assistant and the orchestrator's webhook can only be reached at a public address**. The address a paired assistant or an orchestrator gives was called as given, so a valid pairing could make the server send requests to machines of its own network (the admin agent on the same host, a router, the cloud's metadata address). These calls now go only to a public address, pinned when it is checked, as the assistant's own web reading already did; `TALIXIO_ALLOW_PRIVATE_PEERS=1` allows two assistants on one network on purpose. **The sign-in pause no longer locks you out**: after 60 failed attempts in an hour from many addresses, sign-in was paused for everyone, the owner included; now, during that pause, the person still gets in from an address they signed in from in the last 30 days, or with the right password and the right two-step code; anyone else gets the same "too many attempts" answer, right password or not, so the pause reveals nothing. Each address's own limits (5 in 15 minutes, 20 a day) are unchanged. Tested with simulated sign-ins from many addresses and the refused address kinds. FAQ *Other assistants* updated.

## 1.35.32 (2026-11-12)

- Accessibility (audit 5.5, U24–U27): fields show a clear ring when they have the focus, not only a slightly different border; the menus (assistant, spaces, More, account) take the keyboard when they open, the arrow keys (and Home, End) move from item to item, and each item says it is one to a screen reader; Pilotage's tabs name the panel they show, and the model cockpit's tabs say which one is selected; the fields that had no name for a screen reader now have one (the bill's month, amount and currency, the model cockpit's filters, the answer box of *Needs you*, a role's specialization, the autonomy choices, a routine's repeat, day and time, the destination of an app or a connector being shared). Touch targets and light-theme contrast were done in 1.35.28 and 1.35.29. Checked with a browser test (keyboard in the account menu, tabs and panels) and a scan of every view for unnamed fields; not tried with a real screen reader.

## 1.35.31 (2026-11-12)

- French interface, the dictionary (audit Q23): 31 entries that held sample values from development ("Confidence 44%", "Due 2026-10-09", "seen 2× over 2 days, last Oct 6, 2026"…) are removed: the patterns with {placeholders} already translate those texts (3,395 entries before, 3,364 after). Thirteen patterns with too few fixed words ("by {w}", "in {folder}", "{n} new"…) no longer rewrite the text of the page, where they could turn any line starting with "by " or "in " into French, including a document's or an email's words outside the protected areas; the code that needs them asks for them by name. Three places that relied on them now do so too (a job's card, a task's due date). If a short phrase of the kind still shows in English somewhere, that is why: say where. The 283 entries a simple search finds nowhere in the code were not removed: many are built by the code from parts ("Add a task to " + a column) and removing them would break translations.

## 1.35.30 (2026-11-12)

- French interface (audit 5.4, U15, U16, U18–U21): the last English bits are translated (the searches of Pilotage, the Jobs bar's tooltip that read "Ouvrir the Activity view", the app examples, the model tier chips such as "deep", "General" sent by the server, the notification when the fleet orchestrator connects, the default folder of the weekly review); words with "(s)" now agree with their number ("1 nouvelle réponse", "3 nouvelles réponses"), in the page and in what the server writes; money is written one way, the French way in French ("2,00 $", not "$2.00" next to "2,00 $"), as are thousands ("1,0 k") and sizes ("60 o", "1,2 Mo"); the searches of the Library, Settings and Memory and the Library's title no longer get cut on a phone; the one-line previews of Pilotage's journal no longer show Markdown marks; a few Autonomy labels are clearer ("Taux de réussite"). Names that differ from page to page (U17) wait for the owner's choice of names. Also (audit U12, end): Settings no longer shows an unsaved change for a channel list set to "none" on the server; the browser test of saving settings relied on that false change and now changes a real value.

## 1.35.29 (2026-11-12)

- Interface, dark theme and contrast (audit 5.3, U22, U23, U29): the red counters (menu, tabs, Pilotage) had white text on the dark theme's light red (2.3:1): they now use a dark ink there. The orange *Alert* pill, the P2 priority, the blue "info" labels, the outgoing-data pill, the *Delete* item of row menus and the library's view counter had colours written in the styles with no dark-theme value; they now have one. In the light theme, Pilotage's tab counters and the director's link no longer fade the text with transparency (3.0 and 3.1:1). Every one of these measured at 4.5:1 or more, in both themes, with a contrast script in the browser.

## 1.35.28 (2026-11-12)

- Interface on a phone (audit 5.2, U6–U9, U28): **Pilotage** shows its four tabs at once (two rows) instead of one and a half, without the introduction, and *Needs you* grows with what it lists instead of a fixed box; **Tasks** no longer cuts its title at the top, shows its six views in two rows instead of pushing the last one off screen, and folds the search and filters behind a **Filters** button (a filter in use stays in sight); the **task dialog** is one column under 420 px, so nothing goes past the right edge; a directive's worker no longer has its cost cut off; on touch screens, menu rows, small buttons, chips and message actions are at least 40 px high. Checked with screenshots at 390×844, light and dark. FAQ *Tasks and routines* updated.

## 1.35.27 (2026-11-12)

- Interface fixes (audit 5.1, U3–U5, U10–U14): the message box no longer reads "Message à à Talixio…" (it said its text twice in French) and stays on one line on a phone (cut with "…"); with the menu folded, the assistant's name no longer breaks in two ("Talix / io"); links are in the app's colour instead of the browser's blue (Activity, Tasks…); "show handled" in Mail stays on one line; Jobs no longer says "No jobs yet" under a directive that is running; Settings no longer shows "1 unsaved change" when a value set on the server is not in its list, and the save bar no longer covers the last fields; Memory → Skills no longer lists roles (they are managed in Pilotage → Roles, and the protected assessor showed a Delete button); the sign-in page no longer makes three requests the server refuses (the folder list is read when a folder field is used, and the page knows there is no session). Checked with screenshots (desktop and phone); the doubled "à à" was seen with the server's language set to French, the new browser test guards the message box but did not reproduce it on the old code.

## 1.35.26 (2026-11-12)

- Fix (audit Q12, third part): **the other state files are written whole or not at all**. The sign-in tokens of Google, Microsoft, Spotify and Légifrance, the connectors' settings, their sign-ins and tool lists, the store's state, the shared catalogue, the Claude sign-in state and the administration's settings were each written to a temporary file and renamed without checking that the write had worked: a full disk could leave an empty file and sign you out of a service. They now all go through `JsonFile` (checked, then swapped), and connectors' sign-ins are updated under a lock so two at once keep both. Still to do (noted in the audit plan): the multi-user administration's state has read-change-write steps that are not yet under a lock. Tested with a simulated failed write for the sign-in tokens.

## 1.35.25 (2026-11-12)

- Fix (audit Q16, Q17, Q25): three small ones. **Summer time**: a routine set in the hour the clock skips (02:30 on the last Sunday of March in Europe) was put off by a whole day; it now runs right after the jump (03:30), and the night the clock goes back it still runs once. **Cancelling a job as it finishes**: the cancel and the end of the job could overwrite each other (a cancelled job shown as done, or reporting anyway); now whichever comes first wins, and a cancelled job sends no report. **Error messages**: the app's own errors still say what went wrong, but without the server's file paths (`/var/lib/talixio/backups` becomes `…/backups`; web addresses are kept).

## 1.35.24 (2026-11-12)

- Fix (audit Q18): **the database no longer only grows**. Each day, the worker now removes the main conversation's log of the assistant's actions after 90 days (new setting *Keep the log of the assistant's actions*, Settings → Budget; 0 = keep everything; background jobs keep theirs), messages between agents and to other assistants a month after they were delivered, finished questions from other assistants after 90 days, received ones after 180 days, and the assistant's processed observations, its journal and role runs after a year. Costs are not lost: usage older than 90 days is summed into one line per day, model and kind, with the same totals. The costs of the day and month (read at every status refresh), the job queue, a directive's workers and the routines due are now indexed, and putting old jobs away is one query instead of loading every job twice an hour. The fallback of meaning search still looks at the 20,000 most recent vectors only (unchanged). FAQ *Where my data goes* updated.

## 1.35.23 (2026-11-12)

- Fix (audit Q13): **a busy model no longer fails the answer at once**. A model call that got "overloaded" (Anthropic's 529), a rate limit (429), a server error or a network error failed the answer or the background job on the spot. Calls to the model (Claude API and OpenAI-compatible providers, Mistral and the European ones included) are now tried again up to twice, after the wait the provider asks for (`Retry-After`, at most a minute) or 2 then 4 seconds; a streamed answer is tried again only if nothing of it has reached you yet, never replayed halfway. Other calls (a message sent to someone) are still sent once. Connecting to a server that does not answer now fails after 15 seconds instead of waiting for the whole timeout. A background job still running after a set time (new setting *Longest a background job may run*, Settings → Budget, 120 minutes by default, 0 = no limit) is stopped and marked as failed. Tested against a simulated server; not tried against a really overloaded provider. FAQ *Choosing the model* updated.

## 1.35.22 (2026-11-12)

- Fix (audit Q11, Q14, Q15): **the background worker is sturdier**. A routine whose schedule cannot be read (imported, or from a restored database) stopped the whole worker — no more routines, mail or reminders; now that routine is paused, you are told once, and the rest goes on. The hourly and daily housekeeping (task and library trash, old jobs, old share links, the privacy journal) ran only if a tick fell in the first 15 seconds of the hour or day, which a slow tick missed; it now runs from when it last ran. A failing nightly backup was tried again at every tick without telling anyone, and the Privacy page said "Active" as long as backups were turned on: now a failure is recorded, you get one notice with the reason, it is tried again every 6 hours, and the Privacy page shows *Last backup failed* (with why), *No backup for more than two days* or *Not run yet*. FAQ *Backups and restore* updated.

## 1.35.21 (2026-11-12)

- Fix (audit Q12, second part): **settings saved at the same moment were lost**. The settings file was read, changed and written back without a lock, so when the app and the worker (or two tabs) saved at the same time, one change silently undid the other (9 of 15 changes lost in the test of this release); it was also replaced without checking it had been fully written. Settings, the password and the two-step sign-in secret now go through `JsonFile` (under a lock, written whole or not at all), as do the autonomous pilot's policy (which was written in place) and the multi-user administration's state file (written whole; its read-change-write steps are not yet under a lock, that is the next part). Tested with three processes saving different settings at the same instant, and a simulated failed write.

## 1.35.20 (2026-11-12)

- Fix (audit Q10, Q12, first part): **the autonomous pilot's connection file is written safely**. It was replaced without checking that it had been fully written (a full disk could leave it empty, losing the pairing and the journal), some writes (setting up, pairing, disconnecting, the 5-second limit between passes) were made outside the lock that the others used, and when that lock could not be taken the update went on without it. A new shared helper, `JsonFile`, writes to a temporary file, checks every byte, then replaces the old file, and does read-change-write under one lock; the pilot now uses it everywhere, a pairing code is checked and used up under that lock, and no lock means no write. The other state files (settings, the pilot's policy, the fleet, connectors, tokens) move to it in the next deliveries. Tested with a simulated failed write and six processes updating one file at once.

## 1.35.19 (2026-11-12)

- Fix (audit Q2, Q22): **opening the database from several processes at once could fail**. The web app, the worker and the background jobs each brought the schema up to date when they opened the database, with no lock: on a new database (first start) or after an update, several at once failed with "duplicate column name" (3 to 5 out of 8 in the audit's test). Now one process migrates at a time, in a single transaction with its back-fills, and the others wait for it; once the schema is up to date, opening the database no longer replays the migration (a fingerprint of the migration code is kept in the database, so an update still migrates once). The wait for a locked database is set before the switch to WAL, which is also retried. Tested with 8 processes opening a new and an old database together, several runs at once.
- Tests: two tests relied on the migration running at every opening; they now simulate an update.

## 1.35.18 (2026-11-12)

- Security (audit S6): **installing a connector no longer runs its code outside the sandbox**. The installation ran `npm install` with its dependencies' install scripts, `npm run build` and a browser download (`node node_modules/…/cli.js`, which could come from the `.zip` itself) as the app's user, outside the sandbox the approval promised; and a GitHub repository was fetched at whatever its branch held when the download happened. Now dependencies are installed with `--ignore-scripts` (a connector that needs them cannot be installed this way and says so), the install, build and browser download run in the same sandbox as the connector when bubblewrap is there, a `node_modules` folder shipped in the `.zip` is never unpacked, and a GitHub address is pinned to the commit it points to when you are asked, shown in the approval and fetched as such. Tested with a stand-in npm and a simulated GitHub; bubblewrap is not on the test machine, so the sandboxed install itself is not exercised, nor a real npm or GitHub download. FAQ *Installing a connector* updated.
- Tests: a test of the tool processes' environment missed the folder limit added in 1.35.16 (1.35.16 and 1.35.17 were committed after their own tests only; the full suite passes again here).

## 1.35.17 (2026-11-12)

- Security (audit S11): **the assistant's board tools respect the spaces' levels**. From General, `board_list` with every space and `board_get` returned the titles and descriptions of Secret and Confidential spaces' tasks to any model. Now a Secret space's tasks are not seen outside it, a Confidential space's only by a model allowed to read it, and seeing them makes the work Confidential (no web search, nothing copied into shared memory). Your own Board page in the app is unchanged. FAQ *Confidentiality levels* updated.

## 1.35.16 (2026-11-12)

- Security (audit S10): **a question from another person's assistant reads only the documents of its space**. A question was answered with read-only tools, but those could search and read the whole library (all Internal documents), and the asker's value (`{param}`) could steer them there. Now, while such a question is answered, the library is limited to the folder of the question's space, also with Claude Code (whose tools run in another process); a question on *General*, which has no folder, reads no document (its board and tasks still answer). Tested between two assistants in one process. FAQ *Other assistants* updated.

## 1.35.15 (2026-11-12)

- Security (audit S7): **the sandboxed shell now follows the spaces' confidentiality**. `shell_run` and `script_run` copied any library file into the sandbox, Confidential and Secret ones included, without the checks `file_read` applies and without raising the work's level; the sandbox's `/work` folder was shared by every space; and `shell_save` could put what was made from Confidential files into `/Inbox`. Now only files the work may read are copied in (a Secret space's file is not found from elsewhere), copying one in raises the level as reading it would, each space has its own `/work` (files already in the old shared folder stay with General), and `shell_save` refuses a less protected folder. Running a command after reading content written by others asks first (1.35.13). Tested with a stand-in for bubblewrap, which is not installed on the test machine. FAQ *Memory and learning* updated.

## 1.35.14 (2026-11-12)

- Security (audit S8): **a fake PDF was served with the type its sender chose**. A file named `.pdf` whose content merely contained `%PDF-` was shown in the browser with the type given at upload, so it could come back as `text/javascript` or `text/HTML` (the check was case-sensitive) on the app's own address. Now a PDF is always sent as `application/pdf`, an image with the type its content has, the type checks ignore case and also refuse scripts, and a new file's type is read from its content (the sender's type is kept only where the content says little, as for plain text or Office files, and never when it claims a page, a script or an SVG the content is not). Files already stored are covered by the first part. Tested by uploading the two cases of the audit and an SVG named `.png`.
- Tests: a test sent PNG bytes declared as BMP; it now uses a real BMP.

## 1.35.13 (2026-11-12)

- Security (audits S5 and S9): **after reading content written by others, only reading runs freely**. Until now the guard held back a short list of lasting changes (memory, skills, routines, filing); everything else — starting background jobs or directives, dispatching to the code fleet, messaging other assistants, publishing roles, saving notes, contacts or tasks, shell commands, cancelling routines, revoking shares — ran without asking. The list is now the other way round: a named list of tools that only read (or only speak to you, or prepare a mail draft that is not sent) runs freely, and every other tool asks first, a new one too until it is classified (a test fails if a tool is in neither list). **In the browser**, opening a page made every later click count as "after untrusted content", so typing went unchecked unless a form was posted: now typing, clicking and choosing go ahead on a site you named in your request or trust, unless the answer has read your own data (then it could be typed into the page); anywhere else you approve that one action at once, with the text to be typed shown. Expect more approval requests after reading the web or your mail. Tested with simulated models and a real headless Chromium on a local test site; not tried on real sites. FAQ *Confidentiality levels* updated.
- Tests: several sections of `tests/run.php` and `isolation.php` called tools one after the other with what earlier sections had read still marked; they now start a new answer, as the app does.

## 1.35.12 (2026-11-12)

- Tests (audit Q26): **a PHP warning or notice now fails the test run** (`tests/helpers.php`, also when a file of `tests/more/` runs alone); warnings silenced on purpose with `@` do not. The two it found were a missing program started by a connector or by Signal, already reported to the user by a clear error, now without the extra warning in the log. Found on the way: when `php tests/run.php` writes straight to a file, its first lines are overwritten by a child process (the count and exit code stay right); pipe it instead (`| cat > log`), noted in `CLAUDE.md`. Its cause is not found yet.

## 1.35.11 (2026-11-12)

- Fix (audit Q5): **a tool called with a missing or malformed argument answered with a server error and file paths**. The model got PHP's message (with the path of the code on the server) and warnings went to the log. Each call is now checked against the tool's own description first: *missing argument: name*, or *invalid argument: text (expected a text, not a list)*; an error that still slips through names the argument only. Tools that accept "3" for a number or a single word for a list keep doing so.
- Tests: a pilot test reset the unread counts of the agents it knew, relying on re-pairing to clear the others; since 1.35.8 those are kept, so it now clears them too.

## 1.35.10 (2026-11-12)

- Fix (audit Q4): the Privacy page raised two PHP warnings on every load (an unused field read from an undefined variable). The field is removed; nothing on the page changes. A test now checks the page's data loads without a warning.

## 1.35.9 (2026-11-12)

- Fix (audit Q8, Q9): **a contact's page and the French law card failed on a new installation**. Opening a person in *People* gave a server error until the mailbox had been sorted once (the sorted-mail table was only created by the sorting); it is now part of the database from the start. *Settings → French law (Légifrance)* answered "not found" because its address was missing from the router. Tested on a fresh installation through the web API.

## 1.35.8 (2026-11-12)

- Fix (audit Q3, Q6, Q7): **re-pairing the autonomous pilot lost your settings and its journal**. *Re-pair…* kept only the agent list and threads: the Fleet reports setting (push, off) went back to the in-app badge, and the Journal (reports, decisions, passes) and unread counts were emptied. They are kept now; only the secret and the webhook change. Opening Pilotage before any pairing no longer creates a pairing file. A title, text or note sent by the orchestrator as a list (or other structure) is kept as readable text instead of showing "Array". Tested with simulated orchestrator calls. FAQ *Pilotage* updated.

## 1.35.7 (2026-11-12)

- Fix (audit Q1): **monthly watches ran far too often, and may have cost you**. A "watch and draft" set to *monthly* ("the first Tuesday") was saved as the cron `M H 1-7 * 2`, which cron reads as *days 1 to 7, or any Tuesday*: about 11 runs a month instead of one, each starting a background research job billed to your model account. It is now saved as `M H * * 2#1` (a new, explicit form: the first Tuesday of the month), and the monthly watches already set up are migrated when the app starts, with their next run recomputed. Check your model costs of the past months if you had one. Tested on the schedule computation and the migration; the cost of past runs cannot be undone.

## 1.35.6 (2026-11-12)

- Security (audit S3): **a background job's report no longer launders what the job read**. A job reads web pages, emails, connectors' results or Confidential files, then its report is posted in the main conversation, where every answer used to start clean: an instruction surviving in the report could save to memory, schedule a routine or fetch an unknown address without approval, and the Confidential level of what the job read was lost. Each job now records, when it ends, whether it read content written by others, the addresses found in it and the strictest level it read (`jobs.trust`); the turn that relays its report starts from that state, and keeps it while the report is in the recent conversation. The same holds for a directive's combined result (the strictest of its workers) and for a job carried on with *Continue* (it starts from the earlier run's state). A meeting summary counts as content written by others (what people said is not an instruction). Tested with a simulated model: a job reading an imported file, then trying `memory_append` and `fetch_url` in its report turn, gets two approval requests; a job reading a Confidential file reports without web search and is refused shared memory. FAQ *Confidentiality levels* updated.

## 1.35.5 (2026-11-12)

- Security (audit S4): **more sources count as written by others**. After reading content written by others, text planted in it cannot make a lasting change (memory, skills, routines, filing) or open a new web address without your approval; several sources did not raise that guard. Now they do: library reads (`file_read`, `kb_search`) of anything but your own notes (written and last changed by you in the app), the calendar, the inboxes of other assistants and of workers (`peer_inbox`, `peer_status`, `directive_inbox`, `check_inbox`), **attachments** of a message, and the **model's own web search** (Anthropic's server-side search, and Claude Code's WebSearch, whose results never went through Talixio's tools). A tool result you approved that came from such content is stored as such and keeps the guard on while it is in the recent conversation. A skill the learning job draws from such work is no longer saved directly: it waits for your approval. With Claude Code, Talixio's tools run in a separate process that never knew what the answer had read; the state is now shared with it both ways. You will see more approval requests after reading imported documents and attachments: that is the intended cost. Shared memory and skills still refuse Confidential work outright rather than asking. Tested with simulated models and a simulated Anthropic API; **not tried with a real Claude Code CLI** (its stream format is taken from what Talixio already parses). FAQ *Confidentiality levels* updated.
- Tests: `tests/more/conductor_tick.php` and `tests/more/federation.php` ended the whole run, so since 1.35.0 the later files of `tests/more/` (content, fleet, misc, tools, web1, web2…) no longer ran inside `php tests/run.php`; they all ran and passed on their own. They run again (about 2,200 checks instead of 850); a leaked address between two files and a time-dependent authenticator check in `fleet.php` were fixed on the way.

## 1.35.4 (2026-11-12)

- Security (audit S2): **a website could drop files into your library through the share target**. `POST /share` (the target of *Share → Talixio* on Android) accepted a form posted by any page you visited while signed in, and the app then claimed the share on its own: up to 10 files landed in `/Inbox`, were indexed, and the message box was prefilled. Now (1) the server refuses a share whose browser says it was sent by another site (`Sec-Fetch-Site` other than `none` or `same-origin`; a share without that header, as from older webviews, is still taken); (2) the app first shows *"N shared files: add them?"* with their names and stores nothing, nor prefills the message, before you tap **Add**; (3) a shared file's type is read from its content, not taken from the sender. Tests replay the cross-site post and check that nothing reaches `/Inbox` before you agree. **Not tried on a real phone**: sharing from the Android share sheet is expected to send `Sec-Fetch-Site: none` or no header, which is still accepted, but this was not checked on a device. FAQ *Library* updated.

## 1.35.3 (2026-11-12)

- Security (audit S1): **a crafted link in an answer could no longer restyle the page or call another site**. The Markdown renderer used an internal marker that a link address could smuggle into a second link, so text written by the model, a background job or a tool result could add attributes (a full-screen style with a background image loaded at once, without a click) to a link. The marker is now stripped from the text and refused in every link address, and a link whose address holds a space, a quote or a marker is shown as plain text. Answers already stored are safe too: the fix is in the rendering. A browser test replays the attack (no `style` or `on…` attribute, no request to another host) next to ordinary links.

## 1.35.2 (2026-11-11)

- Pilotage, autonomous pilot: **a calmer, clearer screen to answer from**. The tall status card is now one line (settings — status file, connect/disconnect, report mode — are folded under ⚙ Settings). In *Needs you*, each question shows the question first and large, then what a wrong choice costs, then what to do: one big button per option, the pilot's suggestion on top when it has one, free words or voice below; the boilerplate is gone. An **approval** is now unmistakable: a lock, two steps (open the session, approve there) and an *Open the session* button. In an agent's conversation, the waiting question is no longer shown twice. Checked with screenshots of simulated data (desktop and phone); not tried with a real fleet.

## 1.35.1 (2026-11-11)

- Pilotage, autonomous pilot: **cleaner, no extra tab**. The separate *Activity* tab added in 1.35.0 is gone: the orchestrator's passes are a **Passes** filter of the Journal, with quiet passes folded into one line, and a silence is flagged on the status line at the top. In each agent's conversation, what comes back is now told apart — Question or Approval (marked), Answer to a decision, Alert, or a plain status (smaller, quieter); the orchestrator can state the kind, otherwise it is inferred. Tested with simulated passes only; not tried with a real fleet.

## 1.35.0 (2026-11-11)

- Pilotage: **Activity** tab and a single typed call for the orchestrator. Every pass of the orchestrator — also the quiet ones — is now recorded and listed (agents seen, waiting, reports and instructions exchanged, points to fix), and a silence is flagged. The orchestrator gets a new endpoint, `POST /api/conductor/tick`, that replaces report + acknowledgement + pull in one call and answers with its instructions and a list of **problems found by the code** (a waiting session without its question, a truncated question, a decision without options or cost) so it fixes them on the next pass. It uses the same secret as the pairing, no new key; the older calls still work. Re-connect the pilot to give your orchestrator the new instructions. Tested with simulated passes only, not with a real orchestrator or a real fleet.

## 1.34.0 (2026-11-11)

- Other assistants: **Overview** tab. One page shows **what I offer** (each question, today's use against its limits, and which paired assistants ask it, how often and when last) and **what I follow** (for each paired assistant, the questions it offers me: give one your own name such as "Jean's status", tick *Ask every morning*, or *Ask now*; the latest answer and its age are shown). Answers now carry the question they reply to, so each followed question keeps its latest status. New tool `peer_status`: ask the assistant *"give me Jean's status"* and it reads the stored answer (with its date) and asks again in the background when it is old; the morning briefing gets a line for the followed statuses that changed (existing briefings are updated, your "Also:" text kept). Tested between two assistants in one process; not tested with a real model writing the answers.

## 1.33.0 (2026-11-11)

- Other assistants: **questions with their own prompt**. You write a question once (a name, a description, the prompt, the space it reads, who may ask) and the paired assistant can only pick it by name: a project manager's assistant can ask the PO's assistant for "the status of project Atlas" without ever sending a prompt of its own. The answer is written in the background with read-only tools (board, tasks, documents of that space; never a confidential space) and arrives in the asker's inbox. Each question has its own limits: fresh answers per day and minutes between fresh answers; beyond them the last answer is sent again, marked *unchanged since…*, at no cost. New tools `peer_queries` and `peer_ask`. The digest and the answers also leave out work done in confidential or secret spaces. Tested between two assistants in one process; the answer quality with a real model is not tested.

## 1.32.0 (2026-11-11)

- **Other assistants** (Settings → Other assistants): pair your assistant with another person's, on another server, and exchange a daily digest and short messages in both directions. Pairing uses a one-time, 24-hour invitation code, then one secret per direction (kept hashed by the side that checks it). Nothing is shared by default; for each peer you choose whether they can read your digest and whether you accept their digest and messages. The digest holds only the titles of what was finished or moved in the last 24 hours plus a line you write, and the screen shows the exact text that leaves. Push (the peer's webhook) and pull (a queue the peer fetches, also every ten minutes by the worker) both work; what arrives is data, shown as text and never acted on. Sending goes through the Privacy rules (allowed at *Internal*, blocked at *Confidential* and *Secret*), with size caps, a per-peer hourly limit and duplicate suppression. New assistant tools: `peer_list`, `peer_inbox`, `peer_send`, `peer_publish`. Design in `docs/design/federation.md`; new FAQ page *Other assistants*. Tested between two assistants in one process and over HTTP between two servers; not tested across the real internet or with a reverse proxy in between.

## 1.31.0 (2026-11-08)

- Forecast and decision models are now rows of the models table (Settings → Model and budget → Models), configured like the other models: new *Forecast* and *Decisions* cards (address, key and model set from the card; T and Δ buttons on the rows), type filters, and providers TypeSafe AI and Nixtla. Local forecast models (TimesFM 2.5, Chronos-2) are served by the `--with-models` service and chosen with the new *Forecast model* setting; Jev (api.typesafe.ai, with its price), Kev and Rizzo Flow are decision rows; Toto, TiRex, Granite TTM-r2, TimeGPT and BigQuery TimesFM are listed to compare but cannot be chosen yet. The inventory comes from a web search of the projects' own pages; Chronos-2 is not yet tested with the real weights.

## 1.30.1 (2026-11-08)

- Pilotage: it now says plainly what to answer. A question waiting for you shows who asks, the question verbatim, one-tap options (or a free answer, dictation included), what the pilot would answer with its confidence, and what a wrong choice would cost. When the question arrived truncated, a button asks the orchestrator for the full text (no decision is logged for that message). New permanent status file `pilot-status.md` in the data folder (orchestrator liveness, one line per agent, pending questions, last decisions, priorities and rules; no secrets), rewritten after each change and available from the new *Status file* button (copy, download) or `GET /api/pilot/status.md`.

## 1.30.0 (2026-11-08)

- Forecasts and decisions. New `forecast` tool: give the assistant figures (in the chat or a file) and it forecasts the next values with an 80% interval. With the optional TimesFM service (Google's time-series model, CPU, `install-stack.sh --with-models`, address in Settings → Model and budget → Forecast and decisions) the forecasts come from TimesFM; without it a simple built-in method answers and says so; if the service fails it falls back and tells why. New `decide` tool (only when an address is set): typed questions (choice, score, yes/no) answered with probabilities and a confidence by a "System One" decision model (POST `/v1/systemone`: TypeSafe's Jev, or an open one such as Kev or Rizzo Flow), sent through the privacy gate. Caddy shows the TimesFM service to the instances on `/forecast` and `/health` only. New FAQ page *Forecasts and decisions*.

## 1.29.3 (2026-11-08)

- Orchestrator: status that is really fresh. A status request answered "no reply yet" a few seconds before the sessions did, and the morning report restated week-old work from the orchestrator's memory. The pairing prompt now tells it that ListAgents is not a status (idle can mean paused or waiting), to ask every online session, to wait for the replies instead of reporting "no answer", to report a silent session once after 10 minutes with its last known date, and never to restate memory as current. Each agent in the roster can carry `seen` (when the session itself last spoke) and `src`; the cockpit shows it ("no news", red after a day) instead of the time of the last roster refresh, and a refresh without evidence keeps the old date. A waiting question must now carry the session's own full text, its options and the cost of a wrong choice (the card showed only a summary, no options, and what was blocked as the cost). The assistant's own fleet_status now lists each agent with its news date and says an unknown date proves nothing (the 8 o'clock report had concluded the sessions "no longer produce since 1 November" from stale data). Re-pair or paste the updated instructions into the orchestrator to apply them.

## 1.29.2 (2026-11-07)

- Security, PHP2Shell follow-up (CVE-2026-109618, CVE-2026-109619, exploited in the wild, CISA-listed): the 0.28.78 fix (Debian's patched PHP in the rebuilt dependencies image, upload-progress handler off) is confirmed against Debian's notices (DSA-6574-1, DLA-4848-1). The check script `deploy/check-php2shell.sh` was wrong for PHP 8.3 (it compared against a wrong version) and for Ubuntu; it now knows the four fixed releases (8.5.12, 8.4.27, 8.3.36, 8.2.35), tells "patched", "vulnerable" and "cannot tell" apart, and each assistant container runs it at start and logs a clear warning when its PHP is exposed. On a server updated before 0.28.78, rebuild with `install-stack.sh --rebuild-base`; without Docker run `apt update && apt upgrade`, then restart talixio-web.

## 1.29.1 (2026-11-07)

- **Autonomy tab redesigned.** The switch, the levels, the limits, the priorities and the standing rules are now separate cards (the checkbox no longer stretches across the page, the text areas keep their height, the selects are styled, two columns on a wide screen). Priorities and standing rules can be **dictated** with a 🎙️. The permanent *Talk to the pilot* card under the cockpit tabs is gone: it only forwarded to the chat, so instructions are given in the chat, and the empty state says so.

## 1.29.0 (2026-11-07)

- **A sturdier link with the orchestrator** (from the orchestrator's own account of why it went silent: its helper scripts and secret lived in a wiped `/tmp` scratchpad). (1) The pairing prompt now tells it to keep its scripts and secret in a durable `~/.config/talixio-orchestrator/` folder (700/600), to rebuild missing helpers, to derive its own session identity from `ListAgents` instead of hard-coding it, and to print nothing on a silent tick. (2) **Receive-then-acknowledge**: `GET pull?ack=1` hands instructions out with an id and keeps them queued; the orchestrator confirms with `{"type":"ack","ids":[…]}`; an unacknowledged one comes back after 2 minutes, so a lost response (a 502, a crash) never loses work. The plain `pull` still drains as before. (3) The cockpit warns **« Silent for N min — re-pair it »** when a connected orchestrator has neither reported nor polled for 30 minutes.

## 1.28.0 (2026-11-07)

- **Standing rules and a daily cap for the autonomous pilot.** The Autonomy tab gets **Standing rules** (lasting preferences, one per line): they are listed in `fleet_inbox`, the triage prompt tells the assistant that a rule beats a guess, and `fleet_priorities` now also records rules the user states in the chat. A **daily cap** (20 by default, 0–200) is enforced in code: once the assistant has sent that many answers by itself today, further ones stay proposals.

## 1.27.0 (2026-11-07)

- **The autonomous pilot: the assistant decides within your limits, and learns.** New **Autonomy** tab in Pilotage → Your autonomous pilot. (1) **It wakes by itself**: when an agent asks a question, the worker has the assistant read it (`fleet_inbox`, now with similar past decisions, your limits and your priorities) and answer with the new `fleet_decide` tool — an answer with an honest confidence; a 15-minute safety net catches questions left unattended. (2) **Your limits, enforced in code, not by the model**: per level L1–L5, *I propose, you answer* / *I answer if sure, then tell you* / *…quietly*, and a confidence threshold. L4/L5, approvals and anything about pushes, deploys, deletions, e-mails, credentials or payments are never sent by the assistant; below the threshold, its answer is shown on the question as a *Suggested answer* with a **Send this answer** button. (3) **It learns**: each answer is a prediction scored against your own answer or your **Yes / No, that was wrong** (accuracy per level, calibration of its confidence); a miss lowers the level at once, enough right answers *suggest* more room (never raised by itself), and every outcome is a Mind observation. (4) **Priorities**: an ordered list (set in the tab, or by telling the assistant — `fleet_priorities`) it arbitrates by. The FAQ page Pilotage follows in both languages.

## 1.26.0 (2026-11-07)

- **Fleet: the assistant can read what the agents wait on (`fleet_inbox`).** Until now it could only send to the fleet and check its liveness, so the deciding step could not close by itself. `fleet_inbox` lists the pending questions (agent, kind, level, options, cost of a wrong choice, decision id), the latest decisions with who took them, recent alerts, and — with an agent id — that agent's conversation. Read-only, and treated as untrusted content (agents wrote it); it reminds the assistant to leave L4/L5, pushes, deploys, deletions, e-mails, credentials and approvals to you. First slice of the roadmap's decision loop; predictions, graded autonomy and an automatic wake-up come next. The FAQ page Pilotage follows in both languages.

## 1.25.0 (2026-11-07)

- **Trusted websites: a real list, and a Blocked websites list.** In Settings → Browser and approvals, *Trusted websites* is no longer one long comma-separated field: each site is a **chip with ✕**, you **add** one by typing its name or pasting a **full address** (`https://www.lemonde.fr/page` becomes `lemonde.fr`; a text that is not a web site is refused, on the page and on the server), you can **search** the list and **import / export** it as text (one site per line). Next to it, **Blocked websites** are never opened — whatever the space, even if you approve — and the assistant is told the site is blocked; a blocked site wins over a trusted one. The FAQ page Confidentiality levels follows in both languages.

## 1.24.0 (2026-11-07)

- **Library: the four open points of the explorer, settled.** (1) A **folder shows its Modified date** — the newest file inside, subfolders included — and sorts by it. (2) **View → Show → Everything below** lists every file under the current folder in one flat list (the folder is the subtitle of each row; up to 2 000 files; it resets when you change folder). (3) **Pinned folders**: *Pin to the tree* in a folder's ⋮ menu puts it in a **Favourites** block at the top of the tree (✕ to remove; kept on this device). (4) **Folders can be selected** (checkbox, Ctrl/Cmd-click): the selection bar then offers **Download zip** (the folders with all their content) and **Move to…** (each folder moves with its files); **Delete** stays on a folder's own menu, since it takes all its files with it. The FAQ page Library follows in both languages.

## 1.23.0 (2026-11-06)

- **Library: preview pane.** A **Preview pane** button (next to the layout icons, computer only) opens a column on the right: select a file with one click and it shows its thumbnail (or an audio player, or the file type), its type, size, date, who changed it and its folder, an excerpt of the text for documents and notes, and **Open** / **Download**. With the pane on, a click previews and a **double click** (or Enter) opens the full viewer; the table gives up its Type and By columns to keep the names readable, and the folder tree starts hidden on a window narrower than 1500 px (the tree button still brings it back). The choice is remembered on the device. This completes the explorer redesign. The FAQ page Library follows in both languages.

## 1.22.0 (2026-11-06)

- **Library: explorer navigation — tree toggle, Back / Up, right-click menu, keyboard.** Three buttons at the left of the path: **Folder tree** (shows or hides the tree; it starts hidden on a window narrower than 1100 px and your choice is remembered), **Back** and **Up one folder**. **Right click** on a file, a folder or the empty part of the list opens the same actions as its ⋮ menu where the pointer is (a right click on a selection offers Download zip / Move / Delete for all of it; on the empty area: new file, new folder, upload, select all). Keyboard: **Ctrl/Cmd+A** selects everything, **Delete** deletes the selection (asks once more), **F2** renames the selected file, **arrow keys / Home / End** move between rows (**Shift+arrow** extends the selection), **Enter** opens, **Alt+←** goes back, **Alt+↑** or **Backspace** goes up. The FAQ page Library follows in both languages.

## 1.21.0 (2026-11-06)

- **Library: Details, List and Tiles views.** Three icons next to the View button (and a *Layout* section in the View panel) switch the folder between **Details** (the table), **Compact list** (one thin line per file: name, size, date, no Type or By) and **Tiles** (a grid with a thumbnail for images and PDFs, the selection tick and the ⋮ menu on each tile). Selection, sorting, filters and grouping work in all three; the choice is remembered on the device. On a phone the rows stay two-line, and Tiles show two per row. The FAQ page Library follows in both languages.

## 1.20.0 (2026-11-06)

- **Library: filters and grouping.** A **View** button on the toolbar (a sliders icon with a count on a phone, where the panel rises from the bottom like a sheet) opens one panel for **Sort by**, **Group** (none, by type, by date: Today / This week / This month / Earlier), and filters on **Type** (PDF, Office, Text and notes, Images, Audio, Video, Other), **Modified** (today, 7 days, 30 days, a year) and **State** (shared by link, unreadable or being read, with a suggested place). The panel stays open while you change things, the list follows at once, and its button *Show n files* closes it. An active filter appears on the toolbar as a chip with a ✕ (hidden on a phone, where the button shows the count); a filter that leaves nothing says so and offers *Clear the filters*. Filters belong to the folder they were set in; the grouping is remembered on the device. The FAQ page Library follows in both languages.

## 1.19.0 (2026-11-06)

- **The Library becomes a file explorer — first slice: a table with sortable columns, multi-selection, and a header that takes one line instead of four.** The title, the seven buttons, the search form and the breadcrumb row (272 px above the first file on a computer, 298 px on a phone, measured) are replaced by **one slim toolbar**: the clickable path, the search (its *this folder only* and *Regex* options appear while you use it; on a phone it is a magnifier that opens over the line), a **⋮** menu (ask about this folder, space, zip, share, rename, **sort by**, shares, recent changes, trash, delete the folder) and **＋ New** (upload, note, folder). The list is a **table**: Name, Type, Size, Modified, By (who last changed the file); **a click on a column title sorts, a second one reverses**, folders stay on top, the choice is remembered on the device. Rows have **checkboxes** (the header one selects all), **Shift-click** selects a range, **Ctrl/Cmd-click** adds one, and on a phone a tap on the icon selects (then taps select). A selection **replaces the toolbar** with **Move to…**, **Download zip** and **Delete** (a second click confirms), Esc or ✕ clears it, and dragging one selected file to a folder moves them all. A status line under the list gives the folders, files and size shown, with the indexing state. On a phone the table gives way to the two-line rows. The FAQ page Library follows in both languages. The next slices: filters and grouping, List and Tiles views, context menu and shortcuts, preview pane.

## 1.18.0 (2026-11-01)

- **« Votre pilote autonome » is rebuilt for a fleet: three tabs, one conversation per agent, and a page that no longer grows with the messages.** The roster, the long « Recent reports » feed and the « Discuss » dialog are replaced by **À vous** (the sessions that wait for you, each with its question, level, options as buttons and cost; an approval has no buttons; then *Decided recently* — who answered what), **Agents** (a list with search, the filters Waiting / Active / Idle / Offline and « Group by machine », and the selected agent's conversation in a pane of fixed height — its question pinned on top, older messages loaded by « ↑ n older messages », a composer pinned at the bottom with dictation and a draft kept per agent) and **Journal** (the fleet-wide reports and alerts, grouped by day, filtered All / Alerts / Summaries, with a search and the full text in the pane). Each of the three has a count badge; on a phone the pane replaces the list with « ‹ Back ». Behind it: an agent's replies now live in its own thread (the last 200 turns) with an **unread count per agent**, cleared when you open it, while untagged reports go to the journal as a *summary* or an *alert* (the orchestrator can say `"level":"alert"`, and a session that starts waiting for you adds one); opening the journal clears only the journal. Answering a waiting session — from the cockpit, or by the assistant through `fleet_dispatch` with an `agent` — is now a **decision**: it carries a `decision_id` (the one the orchestrator gave, else generated) and is written in a **decision journal** with the question, the answer and **by whom** (you or the assistant); the assistant's turns are marked as such in the thread. A roster entry may also carry the session's own link and the state `offline`. The FAQ page Pilotage (both languages) and the design notes follow.

## 1.17.2 (2026-11-01)

- **The roadmap now records where the autonomous pilot is going.** A new section in `docs/ROADMAP.md` sets the goal — a pilot and an assistant that learn how you decide, so that an agent's question or blocker can be settled without you, within limits you set — and the plan: the assistant decides, the orchestrator relays and applies standing rules, you keep the top ladder levels; then the cockpit rebuilt for a fleet, `fleet_inbox` so the assistant can read the questions, a decision journal, predictions compared with your real answers, graded autonomy, and constraints (daily quota share, priorities). Also makes two calibration tests independent of the day of the month: the monthly bill question only starts on the 3rd, so they failed on the 1st and 2nd of every month (test change only, plus an optional date on `Calibration::ask`).

## 1.17.1 (2026-10-31)

- **Replaces the question-file convention of 1.17.0 with the « route questions » hook circuit.** 1.17.0 asked every blocked session to write `./.claude/talixio-code/inbox/QUESTION-<session>.md` for the pilot to copy. That is **abandoned**: companions run on other machines, a blocked session can no longer write anything, and nothing brought the answer back. The pairing message now describes the circuit instead: a session with the hook on (`/autopilot-on`, `/autopilot-off`, `/autopilot-status`; off by default, so the question still comes to you) sends its question to the pilot, which pastes it **verbatim** in a report tagged with that session; the assistant answers `{agent, instruction, decision_id}`; the pilot delivers it and reports the session's next step with the same agent and decision id. `fleet_dispatch` takes the optional `agent` and `decision_id` for that (the answer goes to that one session, is cleaned and kept in its thread with the decision id, and the pilot's reply keeps it). Approvals and permission prompts are never routed — only you can give them. The levels are the ladder **L1–L5**, not T1–T7 (the `type` tag of a waiting question is free text; L4 and L5 staying with you is the policy of your own roles, not of this code). The FAQ page Pilotage, in both languages, and the design notes follow. The role brief « decideur-flotte », « Ladders talixio-code.md » and « Règles de décision.md » are your own documents, not part of this application: they need the same correction there.

## 1.17.0 (2026-10-30)

- **A blocked agent's question now reaches the cockpit, as text.** The pilot could tell that a session was blocked, but not *what* it asked — it sees a session's state, not the text of its question — so the roster could say « nothing is waiting » next to a session stuck on a revoked token. A roster entry can now carry `waiting` (kind decision / approval / instruction, a free type tag such as T1–T7, the question, up to six options, the cost of a wrong choice). The pairing brief gives the orchestrator a convention that needs only a `cat`: every blocked session writes `./.claude/talixio-code/inbox/QUESTION-<session>.md`, and at each check-in the pilot copies those files verbatim into `waiting`, without interpreting them. « Votre pilote autonome » lists the waiting sessions first, with the question, the option buttons (an option answers through the agent's thread), the cost, and a count in the status line; an approval — a click only you can give in that session — offers no buttons and says so. A question that appears is news even on a keep-warm tick: a feed line, a badge, and a push in push mode. A pilot paired before this release needs the convention once (re-pair it, or send it the new pairing instructions). The FAQ page Pilotage is updated in both languages.

## 1.16.0 (2026-10-29)

- **« Bibliothèque et mémoire » now only holds what is not a model, and the knowledge graph moves to a new « Apprentissage » section.** Everything that picks a model has moved to the Modèles table (1.15.0), so the Library section is rebuilt on three tabs: **Recherche et mémoire** (the model in use for search by meaning with a « Choisir le modèle… » shortcut to the Embeddings card, the index and its measure, then web search; the Voyage key and Ollama address are folded as advanced), **Documents** (filing of the Inbox, and the switch for reading images and scanned PDFs) and **Lecteur réseau (WebDAV)**. The row of preset cards and the transcription, transcription-model, embedding-model and vector-size fields are gone from Réglages — they stay as settings in the background, as the fallback while nothing is chosen in the table. The embeddings card gains « Désactiver la recherche par le sens » (there is no preset to click any more). **Apprentissage** is its own Réglages entry (Caractère et valeurs, Apprendre des tâches, and the knowledge graph with its daily cap). The FAQ (Search by meaning, Library, Audio and meetings, Staying in Europe) follows, in both languages.

## 1.15.0 (2026-10-29)

- **Transcription, image reading and embeddings are chosen from the Modèles table, like every other model.** The usage cards grow from four to six — Rapide, Standard, Approfondi, **Voix** (transcription), **Images** (reading photos and scanned PDFs) and **Embeddings** (search by meaning) — and each row gets the matching **V**, **I** and **E** buttons: a Whisper or Voxtral row can be sent to Voix, any model that can read an image to Images, an embedding model to Embeddings (the active row is the one on that model *and* those credentials). Clicking a card filters the table to the models that can serve it and opens what is left to set by hand, because it is not a model: for Voix the meeting-summary tier and the length from which a recording is a meeting, for Images a link to the on/off switch, for Embeddings the vector size, the index status and « Mesurer sur ce serveur ». Embeddings stay global (the buttons are off when you route one space only) and local models are greyed while Ollama is down. This replaces the « Choisir dans Réglages » link of 1.12.1. The FAQ pages for the model choice and for search by meaning are updated.

## 1.14.0 (2026-10-29)

- **Transcription, image reading and embeddings are now real routed usages — the engine for choosing them from the Modèles table.** Until now the **V** (voix) button stored a binding that nothing read: transcription always followed the main settings. `Routing` now covers **voice, vision and embedding** next to fast/standard/deep, and each is honoured. *Voice*: a binding on a European account (OVHcloud, Scaleway, Infomaniak, Mistral), OpenAI or Gemini transcribes there with that model, `local` means whisper.cpp on this server, and a binding on a provider that cannot transcribe (Claude, a speech-synthesis service) is ignored. *Vision*: reading photos and scanned PDFs uses the vision binding's model, else the fast tier as before. *Embedding*: global only (one index needs one model); the index is rebuilt in the background when the model changes, a local Ollama model is downloaded when missing, and choosing a preset in Settings replaces a model picked in the table. The Privacy page, the Europe checks and the doctor now report where transcription and search by meaning *really* run. The catalogue gains the European Whisper and embedding models (no invented prices) and marks which Voice/Embedding rows can be chosen. No visible change yet: the table buttons arrive in the next release; with no binding everything behaves as before.

## 1.13.1 (2026-10-29)

- **The FAQ catches up with releases 1.4.0 to 1.13.0.** The how-to pages had not been touched since 1.3.0, so they described a menu and a Model page that no longer exist. In English and French: the new **Pilotage** page (the autonomous pilot, agents, roles, worksites); *Getting started* now describes the eight-entry menu, the account menu and the remembered language; *Choosing the model* documents the Models / Providers / Budget tabs, per-usage routing, the catalogue refresh, embedding rows and AKI.IO's TL5 default; *Staying in Europe* now follows connect-on-the-card plus the Europe lock in the Models tab (the removed « Switch everything to Europe » flow is gone), and lists AKI.IO; *Search by meaning* explains the embedding rows and the link to Settings; *Channels and notifications* explains the fleet-report badge and its three modes. CLAUDE.md now says a user-visible change updates the FAQ in both languages in the same commit.

## 1.13.0 (2026-10-29)

- **Fleet reports are quiet by default now — a badge, not a push for every tick.** Your autonomous pilot's progress reports used to arrive as a push notification and e-mail each time; they now surface **in-app by default**: an unread count badges the **Pilotage** menu entry and the **« Votre pilote autonome »** sub-tab, and the reports themselves land in a new **« Rapports récents »** card there. A **« Rapports de la flotte »** toggle on the pilot's status card lets you choose how they reach you — **Pastille dans l'app** (default), **Push + e-mail** (the previous behaviour), or **Off** — and the badge clears when you open « Votre pilote autonome ». The keep-warm/repeat suppression is unchanged, so only genuinely new text ever counts.

## 1.12.1 (2026-10-29)

- **The Modèles table no longer shows dead chat buttons on embedding rows.** Embeddings aren't routed per usage (fast/standard/deep) — they power library search and are chosen in Réglages → « Recherche par le sens », where switching re-indexes all memory. The table now says so plainly: the embedding model currently in use carries a ✓ **Actif** chip, and the other embedding rows link to « **Choisir dans Réglages** » instead of showing the four disabled routing buttons. You compare embeddings in the table and choose them in Réglages; nothing was removed from Réglages.

## 1.12.0 (2026-10-29)

- **The Rôles tab now looks and works like the concept map.** Roles are grouped into bordered specialization cards (each with a "· N rôles" count), and every role is a clickable node whose ring shows its acceptance rate and whose size scales with how much it runs. **Clicking a role now opens its detail below** — ring, metrics, trend, sparkline, the specialization editor and the lifecycle actions — instead of every card being fully expanded at once. Archived roles open from an "Archivés…" button in the toolbar. (No local-vs-corporate split yet: there is no such field on a role, so the mockup's "géré par Acme" group and legend are not shown.)

## 1.11.3 (2026-10-29)

- **The Modèles table now lists embedding models.** Embeddings run real work — library search, the latent classifier, Mind — but they were left out of the catalogue. They now appear as their own **Embedding** type (OpenAI text-embedding-3-small, Google gemini-embedding-001, AKI bge-m3 and qwen3-vl-embedding-8b, and the local qwen3-embedding:0.6b / embeddinggemma), priced per million input tokens, with an **Embeddings** filter option. Like the image models, they are listed to compare on price, trust and provider — you still choose the embedding backend and model in Réglages, not from this table. A live catalogue refresh now keeps and types embedding models it discovers (while still dropping moderation, rerankers, guards and tokenizers, which no usage runs on).

## 1.11.2 (2026-10-28)

- **The pilote autonome stops spamming you every ten minutes.** Its keep-warm pings are meant to be silent, but an orchestrator that re-sends the same status line each tick (without the silent flag) made Talixio notify — and e-mail — you every ~10 minutes. The inbox now drops a report whose text is a verbatim repeat of the last one it notified, so a repeated keep-warm line notifies once instead of forever; genuinely new text still comes through, and the explicit `tick`/`silent` flags still work as before.

## 1.11.1 (2026-10-28)

- **The AKI.IO catalogue now lists all of its models, not just four.** The Modèles table was hand-seeded with only four AKI rows; it now carries AKI's full documented catalogue — nine LLMs (GPT-OSS 120B, Deepseek V4.1 Flash, GLM 5.3 754B, Mistral 4 119B, Gemma 4 26B, Qwen 3.8 27B, Kolibri 1 TL5, and the end-of-life Qwen 3.6 35B A3B and Apertus 70B) and four euro-priced image models (Flux.2 [klein], Qwen Image, Qwen Image Edit, Z-Image Turbo). Each row now carries its exact API model string, so routing uses the real id and a live refresh folds in cleanly instead of duplicating a seed row.
- **No more misleading "mis à jour le" date on the base catalogue.** The Modèles header only shows an update date once a live refresh has actually run; before that it reads "Catalogue de base — …" and points at "Actualiser maintenant" to fold in any models a provider lists beyond the seed.

## 1.11.0 (2026-10-28)

- **Connect a provider right on its card, in one step.** The Fournisseurs tab of Modèle et budget is now a plain connect surface: each provider card shows **Connect** (or **Se connecter** when it needs no key, with a **Créer un compte** link to sign up), you paste the key inline on the card, and its models appear in the Modèles tab straight away. The old "Tout passer en Europe" one-click button, the separate "Comptes d'IA" card, and the brain/"Modèle d'IA" card are gone from this tab — connecting an account is the only thing you do here, and the key path is the same uniform account-creation one for every provider (sovereign, Claude, OpenAI, Gemini, and the exotic ones through the advanced form). Choosing which connected model answers each usage, and the Europe lock, now live in the Modèles tab.
- **The Europe lock moved to the Modèles tab.** The lock that keeps everything inside Europe is now the Modèles-table toggle: turning it on both filters out non-compliant models/providers in the table and sets the server-side guard (new `POST /api/sovereign/lock`), so Privacy refuses any non-European AI or search service. It is a standalone guard — it no longer forces which provider answers, so you can lock to Europe without switching your main model.

## 1.10.1 (2026-10-28)

- **The fleet orchestrator's keep-warm tick no longer notifies you.** The orchestrator pings back roughly every ten minutes to stay warm and refresh its roster; until now every one of those pings raised a notification, so the fleet spammed the notifications inbox even when nothing had happened. The inbox endpoint now notifies only on a report that actually carries text, and never on one flagged as a silent/liveness tick (`"tick":true`, `"silent":true`, or a `kind` of tick/liveness/heartbeat/keepalive) — the roster and liveness still refresh, you just stop getting pinged for no news. The pairing instructions sent to the orchestrator now spell this out: a routine keep-warm tick with no news must omit `text` or set `"tick":true`.

## 1.10.0 (2026-10-28)

- **The « Modèle et budget » → Fournisseurs tab is rebuilt as a provider-card grid, matching the concept mockup.** Until now the tab just stacked the existing Europe form and AI-accounts card; the mockup's centrepiece — an at-a-glance grid of every provider — was missing. The tab now leads with a card per catalogue provider: its flag and name, a status light (connected or not), its country and billing, and three chips — trust level, kind (sovereign, business, consumer, local…) and how many models it offers — plus a dashed **« + Ajouter un fournisseur sur mesure »** card. Each card's button jumps straight to the real place you connect it: a sovereign/European provider pre-selects itself in the Europe form and focuses the key field; any other opens the AI-account form with its kind pre-chosen. The Europe switch and AI-accounts cards stay below the grid under a **« Détails de connexion »** heading — they hold the actual credentials, so nothing about connecting changes, it just gets a proper overview on top. No new trust edge: a model is still only ever reached through a credential source you configured. Fully translated to French; a browser test checks the grid has one card per provider plus the add card, and that the add card opens the account form.

## 1.9.1 (2026-10-28)

- **aki.io is settled as a first-class German sovereign provider across the model cockpit, and the design is written down.** This closes the « Modèle et budget » series. aki.io was already reachable end-to-end (a sovereign AI account, service `aki`, keeping processing in Germany by serving only its TL5-tagged models), seeded in the catalogue with four EU-priced models (GPT-OSS 120B, MiniMax M2.5 230B, Apertus 70B and the per-image € model Flux.2 [klein]), and satisfying the Europe (RGPD) lock at trust level 5. The gaps were polish, not capability: its catalogue flag now reads 🇩🇪 (Germany) like every other provider's national flag, with the GDPR signal carried by the trust-5 badge and the « Sovereign, no retention » kind rather than a duplicate 🇪🇺 that no other sovereign provider shows; and the whole cockpit — the three tabs, the catalogue shape and canonical model id, the global + per-space routing, the seed-plus-live refresh, the filters and the Europe lock, and aki.io's German-residency rule — is now documented in `docs/design/modele-budget.md`. A backend test pins aki.io as a German TL5 provider with EU-priced seed models (one billed per image in euros); a browser test confirms it is offered as a sovereign provider and that the provider filter narrows the Modèles table to its TL5 models.

## 1.9.0 (2026-10-28)

- **The model catalogue now refreshes itself: once a week, and on demand from a new « Actualiser maintenant » button on the Modèles tab, the assistant folds the connected providers' live model lists into the hand-kept seed.** Until now the Modèles table was a fixed seed; a new provider model (or a renamed one) only appeared after an edit to the code. The catalogue now calls each connected provider's `GET /models` (every provider here is OpenAI-compatible except Anthropic, whose first-party seed carries accurate prices and uses a different API, so it is left as-is), and folds in any id the seed doesn't already cover — classified into the right type (voice, image, vision or LLM) by its name, with embeddings, moderation and reranker models dropped since no usage runs on them. A folded-in model is marked as an estimate (no confirmed price or rank yet) and shows as available, so it can be assigned straight away. Each provider is fetched independently, so one unreachable key can't blank the others; the fetch is tagged as a model call for the privacy journal. The refresh runs weekly in the worker and stamps the catalogue's « mis à jour le » date; the Modèles tab's button triggers it immediately and redraws the table. New `POST /api/catalogue/refresh`. Backend tests cover the seed shape, a connected provider making its models available, a live refresh against a fake `/models` endpoint (new ids folded and classified, non-chat ids dropped, a known id not duplicated, the update time stamped) and the API route; a browser test clicks « Actualiser maintenant ».

## 1.8.0 (2026-10-28)

- **The « Modèle et budget » page is rebuilt around a model catalogue: a sortable, filterable table of every provider and model, with a one-click way to send each usage (rapide, standard, approfondi, voix) to the model of your choice — mixing providers freely.** The page now opens on three tabs — **Modèles**, **Fournisseurs**, **Budget**. *Modèles* is the new heart: a catalogue of a dozen providers and their models (Claude, OpenAI, Gemini, Mistral, Scaleway, OVHcloud, Infomaniak, aki.io, ElevenLabs, DeepSeek, Hugging Face and local models), each row showing its **rang** (1 basique → 10 haut de gamme), its **prix** (entrée / sortie per million tokens, or per minute / per image for voice and image models, with a « ~ » when the price is an estimate), its **type** (LLM, vision, voix, texte → image) and a **niveau de confiance** from 1 (grand public) to 5 (souverain RGPD), plus « loc » for local. The table sorts on any column and filters by search, type, provider, trust level and availability. Above it, one card per usage shows what that usage currently resolves to; the row's small **F / S / A / V** buttons assign a model to a usage, and the usage cards update live — so quick work can stay on a small European model while deep reasoning goes to a flagship, each on a different provider. A **Routage** selector switches between the global default and a per-space override (overridden usages are marked; a reset returns them to the global default). A **Verrou Europe (RGPD)** raises the trust floor to level 5 and force-swaps any non-compliant selection to the best sovereign/local model, reporting the swaps. *Fournisseurs* surfaces the existing Europe-only switch and the AI-account cards (connect / sign-in), and *Budget* keeps the budget fields with a live « dépensé ce mois-ci » glance. The catalogue is served by a new `GET /api/catalogue` (a new `ModelCatalog` service) built from the connected providers plus a seed; a one-line gap in the routing engine is closed so a cross-provider binding reaches the resolved provider's own credentials, not the space's. Fully translated to French; a browser test drives the catalogue table, the type filter, the Europe lock and the three tabs. (The weekly catalogue refresh job and aki.io end-to-end polish land in the next slices.)

## 1.7.0 (2026-10-28)

- **Each usage (rapide, standard, approfondi, voix) can now run on a different provider — the engine foundation for the new Modèle et budget page.** Until now one configuration meant one provider: `App::provider()` switched on a single `$cfg->provider`, and the three tiers only varied the *model*, never the provider. An AI account could already carry its own three models, but a space picked *one* account for everything — you could not, say, keep quick work on a European small model while sending hard reasoning to Claude. This release adds a routing layer that binds each usage to a provider/model as a **global default plus per-space overrides**. A new `Routing` service stores the map (`model_routing`), and `App::tierFor($usage)` resolves, per call, the right account-`Config` and tier: a per-space override first, then — when the space has no AI account of its own — the global default, else today's path. Cost accounting and pricing now follow the *resolved* provider for each call, not the space's nominal one. The resolution is deliberately backward-compatible: with an empty map every usage falls back exactly as before, so nothing changes until a binding is set. New `GET/POST /api/routing` expose and edit the map (and report what each usage resolves to in a scope); deleting an AI account now prunes its bindings so they fall back to the main settings. The visible Fournisseurs/Modèles page that sits on this engine lands in the next slice. Covered by backend tests for the fallback, global and per-space resolution, model override, account/usage validation, the API round-trip, and prune-on-delete.

## 1.6.0 (2026-10-28)

- **You can now create a role straight from the Pilotage → Rôles tab, with a "+ Nouveau rôle" button.** Until now a role could only come into being conversationally (the assistant's `role_save` tool), by installing one from the store, or by being seeded by the director and the fleet — the catalogue was read-plus-lifecycle only, matching the mockup everywhere *except* its create affordance. The Rôles tab now carries a header **+ Nouveau rôle** button that opens an inline form (name, a one-line purpose, an optional specialization offered from the ones already in use, and the brief), mirroring the mockup's drawer. It posts to a new `POST /api/roles` route wired to the very same `role_save` tool, so creation runs the identical duplicate check ("le pilote cherche les doublons et prévient si un rôle proche existe déjà") and all the existing guardrails — a name that already belongs to a role is refused so an accidental overwrite can't happen. The new role lands immediately as a metric card under its specialization header. Two browser tests cover the form opening and a created role appearing grouped under its specialization; the design doc records that the create form is now shipped (it was the one genuine gap from the mockup comparison).

## 1.5.3 (2026-10-28)

- **On a phone, the "⋯ More" menu now opens fully on-screen instead of sliding off the right edge.** On the mobile bottom bar the shell is always in its `collapsed` state, and the collapsed desktop rule `.shell.collapsed .more-menu{left:calc(100% + 10px)}` (higher specificity than the mobile right-aligned rule) was still winning — so the menu was anchored just to the right of the ⋯ button and pushed almost entirely past the screen edge, leaving only a thin strip. Since the account chip is hidden on phones, that menu is the *only* way to reach **Settings, Privacy, Memory, Apps, Mail, People, Sign out** and the rest, so they were effectively unreachable. A same-specificity override inside the mobile block now neutralises the collapsed left offset, and the menu flies up from the button, right-aligned and on-screen. View-layer only; two browser tests now assert the mobile More menu is fully within the viewport and reaches the account surfaces.

## 1.5.2 (2026-10-28)

- **The account menu (Settings, Privacy, Memory, Sign out…) opens again when you click your name at the bottom of the rail.** Since the 1.5.0 rail restructure the chip's menu was built correctly but rendered invisibly: its element carries both `space-menu` and `account-menu` classes, and `.space-menu`'s "open downward" positioning (defined later in the stylesheet, so it won at equal specificity) overrode `.account-menu`'s "open upward". With the chip pinned to the bottom of the rail, the menu was pushed off the bottom of the screen and crushed to a ~14px sliver — the empty bar with a faint chevron that appeared just under the chip, with no Réglages/Settings reachable. The positioning rule is now scoped `.rail .account-menu` so it outranks `.space-menu`, and the menu opens upward above the chip as intended. Same fix pattern as the More flyout in 1.5.1. View-layer only; a browser test now asserts the menu is visible and above the chip after clicking it.

## 1.5.1 (2026-10-28)

- **The "⋯ More" menu now opens as a flyout next to the rail, and its stray notification badge is gone.** In 1.5.0 the More button reused the old bottom-of-screen sheet, so on desktop its menu appeared as a card detached at the bottom of the window instead of beside the button — disconnected from where you clicked. It is now a small popover anchored to the button and flying out to the right, right next to the navbar (on a phone it flies up from the bottom bar, right-aligned), built and dismissed like the account chip's menu (click outside or Escape to close). The desktop menu holds just **Automations** and **Activity and costs**; the phone keeps the fuller overflow. Separately, the red count that sat on the More button has been removed: it was the unread-notifications number, which no longer belongs there now that **Notifications** is its own rail entry carrying its own badge. View-layer only.

## 1.5.0 (2026-10-28)

- **The navigation rail now matches the agreed layout: eight entries, with the director's cockpit last.** The left rail had grown to a flat list of thirteen entries that mixed daily surfaces with administration. It is now the eight that belong there, in order: **Chat**, **Tasks**, **Files** (renamed from "Library"), **Apps**, **Notifications**, **Mail**, **People**, and **Pilotage** at the bottom as the destination the cockpit was always meant to be. The four personal/administration surfaces — **Settings**, **Privacy**, **Memory** and **Activity** — moved out of the rail and into the account chip's menu (where they already lived since 1.2.0), and **Automations** moved into the "⋯ More" menu alongside **Activity**. The "⋯ More" button is now shown on desktop too (it had been mobile-only), so Automations stays one click away without crowding the rail; on a phone the same menu keeps the overflow and the account surfaces reachable, since the account chip is hidden there. In French, the chat entry now reads **"Chat"** rather than "Discussion", matching the product's own name for it. View-layer only, no backend change. Browser tests cover the new rail shape (Pilotage last, "Files" label, the surfaces that left the rail) and reach Automations and its Scheduled/Background subtabs through the More menu.

## 1.4.0 (2026-10-28)

- **AKI.IO now keeps a German assistant in Germany by default.** 1.3.0 added AKI but only *warned* that non-`TL5` models can be served from Alibaba Cloud in Singapore (outside Europe); choosing a TL5 model was left to you. Now Talixio does it for you: when your key lists any `TL5`-tagged model, the tier picks (fast/standard/deep) are drawn **only** from the TL5 models, so an AKI assistant is processed in Germany without any manual step, and the baked-in fallback is TL5 too. You'd have to set a non-TL5 model by hand to opt out; the provider card says so. If a key happens to list no TL5 model at all, Talixio still picks from whatever it does list (unchanged behaviour). New PHP tests cover both the TL5-present and TL5-absent cases.
- **The fleet orchestrator can now pair over a poll transport, not only a webhook push.** The B-cloud bridge (0.28.97) assumed the orchestrator could mint its own inbound webhook with `watch_url` — true for a cloud / Remote-Control session, but a plain local Claude Code session has no such thing, so it could never pair. It now has a second, credential-light transport: it POSTs `{"type":"pair","mode":"poll",…}` to `/api/conductor/inbox`, gets the same steady Bearer secret, and then **GETs `/api/conductor/pull`** on its own timer to drain the instructions Talixio has queued for it (each handed out exactly once). `fleet_dispatch` and the per-agent `say` simply enqueue in poll mode instead of POSTing; `fleet_status` shows "(poll)", the time since the last poll, and how many instructions are waiting. Push mode is unchanged and the two coexist — the pairing instruction now offers both and the session picks whichever it supports. Queue read-modify-write (a report, a dispatch, a drain) is serialised under a file lock so concurrent updates can't clobber each other, the queue is capped at 100 (oldest dropped), and orchestrator replies stay **untrusted** — surfaced, never executed. New PHP tests cover poll pairing, the pull drain-once, the push-vs-poll 409, and the status line.

## 1.3.0 (2026-10-28)

- **AKI.IO (Germany) joins the European providers.** Settings → AI model now offers **AKI.IO** alongside OVHcloud, Mistral, Scaleway and Infomaniak, reached through its OpenAI-compatible endpoint (`https://aki.io/openai/v1`) with your own key — so the conversation model, search by meaning and the rest can run on a German provider not subject to the US CLOUD Act. As with the others, the tier models (fast/standard/deep) are picked from the models your key can actually list (checked live by the **Test** button and cached for a day); the baked-in fallback uses `gpt-oss-20b`/`gpt-oss-120b` only if that listing can't be reached. **One caveat, shown on the provider card:** only models tagged **TL5** are processed in Germany — AKI's other models can be served from Alibaba Cloud in Singapore, which leaves Europe, so pick a TL5 model for Confidential spaces. AKI offers no transcription endpoint, so the Test correctly reports transcription as unavailable for it. The "what still leaves Europe" checks, the sovereign-only guards and the Confidential-space rules all treat AKI like the other European providers.

## 1.2.0 (2026-10-28)

- **A Claude-style account menu at the bottom-left of the rail.** The rail foot was a bare "Sign out" link; it is now an **account chip** — your assistant's avatar and name — that opens an upward dropdown holding the settings that belong to *you* rather than to a space, the way Claude's own account menu works. The menu: **Réglages**, **Utilisation** (→ Activité et coûts), **Confidentialité**, **Mémoire**; then **Langue** and **Thème**; **Installer l'application** when the browser offers it; **Obtenir de l'aide** (→ the Library FAQ); and **Se déconnecter**. **Langue** opens a sub-panel — **Automatique / Français / English** — and the choice is now **remembered**: a tiny script restores it before the dictionary loads (kept per instance in this browser, like the theme), so the interface language no longer resets to the browser default on every visit. **Thème** cycles **Système → Clair → Sombre** live, with the current value shown inline. The old `#logout` button stays in the DOM (hidden) so the "More" sheet and the collapsed-rail tooltips keep working unchanged; the chip folds to just the avatar when the rail is collapsed, and the menu flies out to the side. The mockup's Claude-only entries (plans, guest passes, API keys) are omitted — they have no meaning on a self-hosted assistant. View-layer only, no backend change. New browser tests cover the chip, the menu's destinations, the language sub-panel and the theme cycle.

## 1.1.0 (2026-10-28)

- **Pilotage — the "Votre pilote autonome" tab now matches the agreed mockup: a live agents roster and a per-agent thread.** The agents tab was a single placeholder; it is now the three cards the mockup shows. (1) A **status card** — "● Pilote autonome — connecté/déconnecté" with one grounded line (session, time since last report, and "voit N agents sur M machines") and the **Re-jumeler/Déconnecter** controls. (2) The **"Parler au pilote · à l'échelle de l'assistant"** voice composer (unchanged, now with its subtitle). (3) **"Les agents · N"**, a real roster: each agent its state dot (actif/occupé/inactif/terminé/en erreur), `nom — « tâche »`, its state, age and machine, and a **Discuter** button that opens a **two-way thread** with that agent. The Pilotage tabs are reordered and renamed to match — **Base de connaissance · ‹espace› · Votre pilote autonome · Rôles ‹n› · Chantiers ‹n›**, with live count/source badges. Backend: the existing Conductor B-cloud bridge (slice 4b) is extended, **not** a new trust edge — the authenticated `POST /api/conductor/inbox` now also accepts a structured `agents` roster and a per-agent reply; two new reads/writes, `GET /api/conductor/agents/<id>/thread` and `POST …/say`, let you message one agent, the `say` path going through the same privacy `guard()` and space-dispatch rules as every other fleet dispatch. Rosters and threads are bounded (50 agents, 40 turns). Orchestrator replies stay **untrusted** — surfaced in the thread, never executed. French throughout; responsive; the roster and the thread dialog both carry voice dictation. New browser + PHP tests cover the roster render, the Discuter thread, and the sanitization bounds.

## 1.0.1 (2026-10-28)

- **Fix — the Pilotage tabs and the Automatisations subtabs were invisible on a phone.** On a narrow screen the four Pilotage tabs (**Agents · Chantiers · Rôles · Connaissances**) collapsed to nothing, so only the first panel showed with no way to reach the others. Cause: the tab row is a flex child of the scrolling page column, and the mobile `overflow-x:auto` that makes it swipeable also made its `min-height` resolve to `0`, so flexbox shrank the row to zero height whenever the page was taller than the viewport. The row now holds its height (`flex:none`), so all four tabs show and scroll sideways, and the `[Programmées · Arrière-plan]` strip stays visible too. A mobile-viewport browser test now asserts the tab row keeps its height and that tapping a tab switches panels, so this can't silently regress. View-layer only, no backend change.

## 1.0.0 (2026-10-27)

- **Pilotage is complete — the director's cockpit, 1.0.** The six-slice plan ([pilotage.md](docs/design/pilotage.md)) is shipped end to end: **Agents** across your machines with the Fleet orchestrator and a voice-first "talk to the pilot" composer, **Worksites** (the director's teams/directives), a **Rôles** catalogue with specialization grouping, an overlap/doublon signal, and the full lifecycle (archive, guarded delete, Améliorer A/B), the **space switch** lifted to the top of the rail, a read-only **Knowledge** glance, and — with slice 6 — the settled naming (**Automatisations** with `[Programmées · Arrière-plan]` subtabs) plus the reciprocal **Activity ↔ Pilotage** cross-links. Throughout, Pilotage stays a **view layer over already-shipped machinery** (Director/directives, Assessor/role-registry, Conductor/Fleet): it opens **no new backend trust edge**, every worker path keeps the existing app/connector approvals and space isolation, and every input carries voice dictation. The whole cockpit runs on the **same roles**, so it keeps improving as the roles do. This release only marks the milestone — the functional changes all landed across 0.29.1–0.29.5.

## 0.29.5 (2026-10-27)

- **Pilotage — the polish pass and the naming settle (slice 6).** The last view-layer slice of the plan ([pilotage.md §4 slice 6](docs/design/pilotage.md)), no new backend trust edge. **Naming settled:** the two scheduled-work boards stop being separate rail entries and become one, **Automatisations** (EN "Automations"), with **`[Programmées · Arrière-plan]`** subtabs — "Programmées" is the former Routines board, "Arrière-plan" the former "Jobs en arrière-plan", now the clearer **Travaux en arrière-plan**. Both boards keep their own hash (`#tasks`, `#jobs`) and loaders untouched; a shared `.subtabs` strip at the top of each switches between them, the router lights the single rail entry for either hash, and the mobile "More" sheet folds the two into the one entry. **Cross-links** make the two activity boards agree instead of competing: Pilotage's Worksites panel links to **"See full activity and costs"** (every agent and tool), and the Activity page links back to **"Steer agents, roles and worksites in Pilotage"** (the director's own slice) — Activity stays the whole picture, Pilotage the director's cut. **Polish:** a friendlier empty state on the Scheduled board that invites a chat example, and keyboard access — the rail/topbar space switches now close on **Escape** and return focus to their button, and the subtabs carry `role="tab"`/`aria-selected` and a visible focus ring. French throughout. This completes Pilotage's six slices; **1.0.0** is now in reach and will be cut on confirmation.

## 0.29.4 (2026-10-27)

- **Pilotage — the space switch lifted to the top of the rail, and a real KB glance (slice 5).** Two small view-layer moves, no new trust edge ([pilotage.md §4 slice 5](docs/design/pilotage.md)). The **space switch** now sits in a dedicated block at the **top of the rail**, under the assistant name — the current space's own colour drives its dot, and it is reachable from any view instead of only the chat topbar (the account/sign-out stays at the foot of the rail). Both switches — the new rail one and the chat-topbar one — share **one builder and one close path**, so they steer the same spaces through the same `switchSpace`; there is no second switch logic. On a phone the rail collapses to the bottom tab bar as before and the topbar switch carries on, so nothing is lost. The **KB** tab stops being a one-line pointer and becomes a read-only **glance** at the space's grounding: one new aggregate, **`GET /api/library/kb`**, reports the space's library root, the recursive **file count under that root**, its **subfolder** count, the whole library's size for context, and the active **hub pull** grant — all by reusing `Library::tree`/`stats` and `Spaces::hubGrants`, writing nothing. A **"Open the Library"** link deep-links straight to the space's root folder. French throughout; responsive (the three stat tiles stack on a narrow phone). Still on the 0.29.x line; 1.0.0 stays reserved for when Pilotage is complete (after slice 6).

## 0.29.3 (2026-10-27)

- **Pilotage — role lifecycle: archive, a guarded delete, and the Améliorer A/B (slice 4).** The Rôles catalogue gains the three lifecycle actions of the plan ([pilotage.md §4 slice 4](docs/design/pilotage.md)), each reusing the registry and the Assessor rather than opening a new path. **Archiver** sets a new optional `archived: true` header flag (via the same `Skills::setField` as the specialization write). `Skills::all()` now drops archived roles by default, so an archived role falls out of the catalogue map, the system-prompt index, the director's `role_find` and the overlap pass at once — while its file and **all its Assessor history stay on disk**. An **Archivés** disclosure at the foot of the catalogue lists them with one-click **Réactiver** (clears the flag). **Supprimer** is guarded: `POST /api/roles/<role>/delete` refuses with 409 when `Assessor::runCount` is above zero and steers to Archiver — history is never lost silently — and the archived row disables Delete for a role that has runs; a role that never ran deletes cleanly via `Skills::delete`. **Améliorer** opens the candidate brief in an editor and hands it to the Assessor's existing A/B (`role_improve` → the eval job): it runs the current and candidate briefs on the role's golden cases, scores both, and promotes the candidate only if it clearly wins — the same promotion decision the engine already makes, with the result reported in the chat. Protected roles (the assessor, role #0) expose none of these — their lifecycle is the user's to manage directly; a shared `roleWritable` guard returns 404 on a non-role and 403 on a protected one. No new backend trust edge: the registry entry stays inert until a worker runs it, and that path keeps the existing app/connector approval and space isolation. Still on the 0.29.x line.

## 0.29.2 (2026-10-27)

- **Pilotage — specialization grouping and the overlap/doublon signal (slice 3).** The Rôles catalogue gets the two genuinely new _concepts_ of the plan, kept deliberately orthogonal — grouping is not duplication ([pilotage.md §3, §4 slice 3](docs/design/pilotage.md)). **Specialization**: a new optional `specialization` header field (added to `Skills`' header order so `save`/`setField` preserve it), surfaced by `/api/roles` and used to group the catalogue under section headers; a role with none falls into a trailing **"Unspecialized"** group, and each card carries a one-field inline editor (`POST /api/roles/<role>/specialization`) so the map is actually usable — pure grouping by shared topic, with **no behavioural coupling** between roles that share a label. **Overlap** is the separate, finer signal: a new pairwise closeness pass, `Skills::overlaps()`, scores every pair of roles with a symmetric set-cosine over the same fields `find()` ranks on (name, description, skills, tools, when-to-use), and pairs at or above the threshold surface a top **banner** ("Overlap detected — researcher ≈ web-researcher, 87% close") alongside the per-card hint. It is **computed on demand, never stored as truth** — a suggestion, not a verdict — and reuses the registry's own ranking rather than a second similarity store. The **merge** affordance holds the invariant that merging is _never automatic_: **Compare** opens the two briefs side by side, and **Propose a merged role to the pilot** hands the director a drafted, human-approved instruction through the ordinary chat (keep the stronger brief, union the skills and tools, confirm before saving) — the director does the actual merge with its own tools, so a combined role still improves everywhere. No new backend trust edge; the overlap pass and grouping are read-only and the specialization write reuses the existing local skills-write path. Still on the 0.29.x line.

## 0.29.1 (2026-10-27)

- **Pilotage — the Rôles catalogue gets its first screen, read-only (slice 2).** The Roles tab stepped up from a flat name-and-description list to a real catalogue of metric cards, each drawing the **Assessor's own numbers** — no second metrics store, no numbers computed for display ([pilotage.md §2–3](docs/design/pilotage.md)). One new aggregate, **`GET /api/roles`**, joins each `kind: role` file's header (tier, scope, version, protected/published) to `Assessor::health` + `metrics` in a single call, so the view does no per-role round-trips. Each card shows the acceptance **ring** (the anchor metric — real-world accept rate), a **trend** arrow (rising / falling / steady / too-new), a **sparkline** of recent accepted vs. rejected runs, mean cost per run, run count and golden-case count, the protected/published/tier chips, and an **overlap** hint when the registry already holds a near-duplicate (reusing the Assessor's existing duplicate signal; the full specialization map and overlap panel land in slice 3). The two lifecycle actions that are already one shipped call wire now — **Evaluate** (`role_evaluate`, the Assessor's read) and **Publish** (`role_publish` to the store, guarded by a confirm and hidden for protected roles like the assessor) — while **Improve** and **Archive** are present but deferred to slice 4. Every card field is dictation-agnostic and the tab is responsive (cards reflow to one column on a phone). French throughout; **no new backend trust edge** — the aggregate is read-only and the actions reuse the existing privacy-gated tool path. Still on the 0.29.x line; 1.0.0 remains reserved for when Pilotage is complete.

## 0.29.0 (2026-10-27)

- **Pilotage — the director's cockpit, opened and voice-first (slices 1 + 1a).** The pieces a person uses to _direct_ their own assistant were scattered — roles were headless markdown files, directives were mixed into Activity, the fleet orchestrator was buried in a space's settings. **Pilotage** is the one surface that gathers them: a new top-of-rail entry with four tabs — **Agents** (the Conductor/Fleet: the delegated orchestrator session and the agents it runs across machines, with the connect/bootstrap panel **moved here** from space settings, where one orchestrator serves the whole assistant), **Worksites/Chantiers** (the Director's directives, with the same `steer`/`rate`/`cancel` actions already shipped), **Roles** (a first read-only glance at the role registry — the _same_ `Skills` registry the Director and the fleet seed from, so improving a role improves everywhere; full metrics and lifecycle land in the next slices), and **Knowledge** (a read-only pointer to the space's library grounding, with deep edits staying in Library). This slice is **almost entirely a view layer** over machinery already shipped through 0.28.99 ([pilotage.md](docs/design/pilotage.md)); it opens **no new backend** and no new trust edge, and the per-space privacy choke point is unchanged. Pilotage is **voice-first**: a prominent **"Parler au pilote"** push-to-talk heads the Agents tab (speak a directive, read it back, then send — routed through the ordinary chat `send()` so the director uses its own fleet tools), and a mic sits on the composer. This reuses the dictation path already shipped end to end (`toggleDictate` + `POST /api/transcribe` + the sovereign/local `Transcriber`, honouring the space's privacy level via `PURPOSE.transcription`, transcribed and never kept) — pure wiring, not a new capability. Responsive from the start (the tab row scrolls on a phone, the push-to-talk stacks). French throughout. **1.0.0 is reserved for when Pilotage is complete** (after slice 6); the 0.29.x line opens here.

## 0.28.99 (2026-10-26)

- Cross-assistant orchestration, phase 5 follow-up — **a connect/bootstrap panel for the fleet orchestrator, in each space's settings.** The slice-4b bridge was host-agnostic but had no UI: pairing a delegated orchestrator session meant calling `fleet_setup` from chat. The space editor now carries a **Fleet orchestrator** panel that shows the binding's live state (connected or not, when it last reported and was last dispatched to) and, on _Connect_, prints the copy-paste bootstrap instruction to paste into a **Claude Code session with Remote Control on — your own host is fine, Anthropic-hosted is not required** ([orchestration.md §5.1](docs/design/orchestration.md)); _Disconnect_ forgets the binding. The binding is **one per assistant**: a single orchestrator serves the whole assistant, so the panel in every space configures the _same_ shared orchestrator — but each space still governs independently whether it may dispatch, because the **privacy choke point is unchanged** (a confidential or secret space cannot dispatch outward, shown inline in the panel as the privacy level changes). Pairing leaks nothing — it mints only a one-time code and an instruction, no key — so `fleet_setup` is **no longer privacy-gated**; the guard stays at the single outbound seam (`toFleet`/`fleet_dispatch`) where knowledge actually travels. The webhook URL and inbox secret still live 0600 in `conductor.json`, are never returned by any API after pairing, and are never logged; the new status endpoint is secret-safe by construction (asserted in the suite).

## 0.28.98 (2026-10-26)

- Cross-assistant orchestration, phase 5 — **the messaging backbone, built once so every cross-agent edge rides the same rails.** Slices 4a/4b each stitched their own ad-hoc channel; this phase extracts the shared substrate the whole spec leans on ([orchestration.md §3](docs/design/orchestration.md)) into one service, `Relay`, that enforces the five invariants in a single place so no caller can skip one. **Address:** every reachable agent has a stable string `"<kind>:<id>"` (`worker:42`, `director:7`). **Durable mailbox:** an append-only queue per address (`relay_messages`) that outlives the chat and the container, with deliver-once `pull`. **Consent, default closed:** a message is refused unless the recipient has granted the sender a scoped, revocable capability (`relay_grants`) — there is no ambient reachability. **Budget envelope + loop guard:** a message carries a budget that may only _shrink_ downstream, a decrementing depth limit, and the path it has travelled, so a repeat recipient is a cycle and is refused — two agents cannot burn real money in a loop. **Untrusted-input posture:** a relayed message is data, never a command; `render()` prefixes the banner and the backbone itself never executes anything. Proven end to end by the backbone's first rider, an **in-assistant worker mailbox**: opening a directive grants the worker↔director team their scoped mailbox, a running worker can `ask_director` when it hits a decision only the director can make (surfaced to the user) and keep working, the director reads the questions (`directive_inbox`) and reaches a running worker (`directive_tell`), the worker reads the reply once with `check_inbox` wrapped as untrusted data, and finalising or cancelling the directive dissolves the team's grants — no mailbox outlives the work it served. The two spec use cases (the corporate hub, the session conductor) now have one substrate to become thin adapters over, rather than two trust models that drift apart.

## 0.28.97 (2026-10-26)

- Cross-assistant orchestration, slice 4b — **the conductor reaches the wider fleet, through a credential-light bridge.** A local `claude -p` session (slice 4a) runs on this host; the sessions the user actually keeps live across their account, and there is **no external API** by which Talixio could list, read or message them ([orchestration.md §5.1](docs/design/orchestration.md)). So Talixio now drives a **delegated cloud _orchestrator_ session** — itself a Claude Code session, holding the native `claude-code-remote` tools — over a narrow, two-way webhook bridge, and **no account-wide token ever lives in the Talixio container.** Pairing is inverted so the credential stays with the agent that owns it: `fleet_setup` mints a one-time code and hands back a copy-paste instruction; the orchestrator session mints **its own** inbound webhook (`watch_url` — a sealed credential Talixio cannot read), POSTs that URL back to Talixio's authenticated `/api/conductor/inbox` with the code, and collects a steady secret in return (issued **once**, at pairing). From then on Talixio POSTs **KB-grounded** instructions to that webhook (`fleet_dispatch`), and the orchestrator reports its fleet's progress back to the inbox as `Authorization: Bearer <secret>`, surfaced in the notifications inbox. The **privacy choke point** holds at the single outbound seam: a confidential or secret space cannot dispatch to the fleet, and the instruction is grounded in that space's knowledge _inside_ Talixio so the orchestrator never touches raw knowledge. The orchestrator's replies are **untrusted input** ([§5.3](docs/design/orchestration.md)) — surfaced to the user, never executed here. `fleet_status` reports liveness (when it last reported vs. when last sent to, with a recreate hint if it has gone quiet) and `fleet_disconnect` forgets the binding. The webhook URL and inbox secret live 0600 in `conductor.json`, are never returned by any API after pairing, and are never logged.

## 0.28.96 (2026-10-26)

- Cross-assistant orchestration, slice 4a — **the session conductor, local foundation.** The assistant can now **delegate one role to a background Claude Code session** — a real repo, git and shell for long work — not just the headless-web and sandboxed-shell workers it already runs. This is the agent factory's **Tier-D** worker environment ([orchestration.md §5.4](docs/design/orchestration.md)), and it is deliberately **not a second system**: a code session is dispatched from a **role in the registry** through the _same_ path as any in-process worker — `Director::plan` resolves the role and `Director::seed` writes the prompt (the shared builder extracted so the two can never drift), it becomes an ordinary **directive with one worker**, and when it finishes the **same finalisation** aggregates it, relays it to the chat, and records the acceptance+cost anchor per role. So a code agent is measured, rated (`directive_rate`) and improved (`role_improve` → `role_publish`) exactly like every other role — the whole fleet stays homogeneous, improving together. A new chat tool **`conductor_dispatch`** (role, task, goal, tier?) starts one; it reports back on its directive, shows up as a worker card on the existing Activity board, and spends against the same budget meter — no separate conductor UI. The runtime is a small `ClaudeCli` seam: **B-local** first — a detached `claude -p` session on this host, read back from its log (`ShellClaudeCli`); a fake drives the tests. The **privacy choke point** holds: a confidential or secret space cannot dispatch a session outward. Cancelling the directive stops the live session. (Next: **B-cloud** — whole-account reach through a credential-light webhook bridge, so the assistant drives a delegated orchestrator session that manages the fleet.)

## 0.28.95 (2026-10-26)

- Cross-assistant orchestration, slice 2 follow-up — **binary (image) knowledge assets, and a one-click _Share_ in the library.** The company knowledge base now holds **images** (a brand chart, a logo…), not only text: an approved image lives as content in a **blob store beside the catalogue** (`blobs/<sha1>`, content-addressed and deduplicated), so the bytes never bloat `catalog.json` — the catalogue keeps a reference (hash, mime, filename, size) and the contributor's provenance. The bytes travel as base64 only through the outbox and the admin's review, who now sees the actual image preview before approving. Installing an image asset writes the real file into the library under _Company KB_ (updating it in place on a later version). Only raster images are accepted — PNG, JPEG, GIF, WebP, 2 MB at most — and **never SVG**, which can carry script. A new chat tool `asset_publish_file` contributes a library image, and the library viewer now has a one-click **_Share to the company knowledge base_** button (shown only where the space holds the _contribute_ grant) that sends the open document — image or text — up for review through the same privacy guard and per-space grant as the chat tools, so the UI path cannot bypass them. (Next in the spec: the session conductor.)

## 0.28.94 (2026-10-26)

- Cross-assistant orchestration, slice 2 — **per-space grants for the company knowledge base, and provenance.** The shared knowledge base is now reached **per space, through two grants an admin turns on** (both off by default, both revocable): _pull_ lets a space install approved assets, _contribute_ lets it submit its own for review. `asset_install` and `asset_publish` now check the current space's grant and, when it is missing, refuse with a message pointing at the space's settings — on top of the existing privacy guard, so a confidential or secret space still cannot publish outward whatever its grants. The grants sit in the space editor (shown only on a multi-assistant server) as two checkboxes under _Company knowledge base_. Every published asset now records **who contributed it** — the contributor's name, their assistant, and the space it came from — shown on the admin's store page, so the knowledge base is attributable. (Next in the spec: binary assets such as a brand-chart image, a one-click _Share to the company knowledge base_ button in the library, and the session conductor.)

## 0.28.93 (2026-10-26)

- Cross-assistant orchestration, slice 1 — **contribute a knowledge asset to the company hub.** On a server where several people each run their own Talixio, there is now one shared **company knowledge base**: a space can submit a spec, a template, a policy or an FAQ/note to it, the admin reviews it in the store, and once approved every assistant can install it into its own library under a _Company KB_ folder. Two new chat tools drive it — `asset_publish` (send the current document up for review) and `asset_install` (pull an approved one down) — and they reuse the existing store review/approve machinery, so nothing is shared until a human approves it. Sharing is **scoped by space**: a confidential or secret space cannot publish outward (the same privacy guard that already protects every other outbound write), and only the asset's title, text and category ever leave — never a key or saved state. Re-installing an updated asset replaces the library note in place rather than piling up copies. (This is the first buildable piece of the [orchestration spec](docs/design/orchestration.md); the per-space hub grants, binary assets and the session conductor come next.)

## 0.28.92 (2026-10-25)

- Agent factory — **the director is discoverable before you ever run one.** The directives section on the Jobs/Activity page used to be invisible until a directive existed, which made the whole feature hard to find. It now shows a one-line hint when empty — _"🎬 No directives yet. Ask in the chat to run a team, e.g. «research our top 3 competitors and draft a one-pager on each». The director runs a worker role for each part, in parallel — the roles must already exist."_ — so you know the capability is there and exactly how to start it. (Once a directive runs, the real rows replace the hint.)

## 0.28.91 (2026-10-25)

- Agent factory, phase 3 finished — **the board's budget meter and voice dictation.** The directives section on the Jobs/Activity page now carries a **budget burn-down meter** (today's spend against the daily limit, turning amber then red as it fills) — the control-room gauge for how much the running teams are eating. And a **dictation mic** on the chat composer: tap it, speak, tap again, and what you said is transcribed (via your configured transcription) straight into the box to edit and send — nothing is kept as a file. The mic is wired by a reusable `data-dictate-for` hook, so it can sit on any field. (Hands-free "talk to the director" with send-on-silence is a later addition.)

## 0.28.90 (2026-10-25)

- Agent factory, phase 4 — **share worker roles across the fleet.** On a multi-assistant server, a role can now be published to the shared store (admin-reviewed, exactly like an app or connector) and installed by other assistants. New tools: **`role_publish`** sends a role for review (only its purpose, brief, tier and the skills/tools it uses — never any data or key; a protected role like the assessor is never shared; it warns if the store already has a similar role), and **`role_install`** installs or updates a shared role into the local registry. The admin's store page reviews and lists roles alongside apps and connectors. This is the piece that lets an organisation's assistants get better together — one person's proven role becomes everyone's.

## 0.28.89 (2026-10-25)

- Agent factory, phase 2 complete — **roles now improve themselves, honestly.** New tool **`role_improve`**: propose a better brief for a role and the assessor **A/Bs it for real** — a background evaluation job runs the current and the candidate brief on the role's golden cases, an impartial judge pass scores both against each case's rubric, and the candidate is **promoted to a new version only if it clearly wins** (and isn't gated). A brief that doesn't beat the current one is discarded; the current version stays. This closes the loop the earlier phases set up: run a team → record real acceptance → test improvements against reference cases → keep only what measurably helps.

## 0.28.88 (2026-10-25)

- Agent factory, phase 3 (glass box, first slice) — you can now **watch and steer** the director's teams. The Jobs page shows **directives as rows** with their workers nested inside (role · tier · status · cost), a progress bar, and controls: raise priority, cancel, or — once a directive is done — **👍 Accept / Not useful**, which feeds the phase-2 acceptance anchor so the roles learn from real outcomes. Expand a directive to see its workers; its combined result is there too. A slim **live bar above the chat composer** (`🎬 N directives · M workers running · $X left today`) appears whenever a directive is active and opens the Activity view in one tap. Worker jobs stay out of the flat job list — they live under their directive. (The board and voice remain for later in this phase.)

## 0.28.87 (2026-10-25)

- Agent factory, phase 3 (executor backbone) — the director can now run a **team of worker roles** toward one goal (see `docs/design/agent-factory.md`). The director is the ordinary chat assistant given four tools: **`direct`** opens a *directive* (a goal) and queues its **workers** — each a role running as a background job, so they reuse the whole jobs engine (tiers A+B: headless web + sandboxed shell, cost caps, cancel, recovery); **`directive_status`** shows a directive and its workers; **`directive_steer`** reprioritises or cancels; **`directive_rate`** records whether the user accepted the result — the phase-2 anchor, now fed by real runs. Workers don't each report to the chat: when the last one finishes, the directive is finalised once, its workers' outcomes aggregated into a single reply, and each role's run recorded for the assessor. Worker jobs stay out of the flat Jobs list (they live under their directive). The glass-box UI (board, Activity, in-thread status, voice) is the next step; this release is the engine under it.

## 0.28.86 (2026-10-25)

- Agent factory, phase 2 — the assessor and the improvement gate (see `docs/design/agent-factory.md`). The measurement spine that keeps role improvement honest: **`role_record`** logs how a role's run turned out — the anchor metric (was it accepted, at what cost), which is external and can't be gamed; **`role_case_add`** keeps the golden cases a role is judged on; **`role_evaluate`** is the assessor's read on a role (acceptance %, mean cost, trend, metrics, golden cases, near-duplicates). The **assessor is seeded as role #0**, protected: editing it, changing a role's metrics, a role gaining a new capability, or publishing it are gated — `role_save` refuses such a change until the user approves (`confirm`). A new proxy metric must **backtest** (correlate with the anchor over past runs) before it is trusted. Live A/B promotion (running old vs new on the golden cases) lands with the worker executor in phase 3, on top of this data.

## 0.28.85 (2026-10-25)

- Agent factory, phase 1 — the role registry (see `docs/design/agent-factory.md`). A **role** is a reusable worker definition (a purpose + a brief + a model tier + the skills and tools it uses), stored as an enriched skill — no parallel store. Two new tools: **`role_find`** ranks existing roles that already cover a purpose, so one is reused instead of a near-duplicate being made (search-before-create); **`role_save`** writes a role, bumps its version, and warns when it overlaps an existing one. Skill files round-trip the extra header fields, so the editor can see and change them.

## 0.28.84 (2026-10-24)

- Fix: a turn could fail with "Command array element N contains a null byte" after fetching a PDF. `fetch_url` now extracts a PDF's text (instead of returning raw bytes) and strips null/control bytes from any page, and the Claude Code provider strips a stray null byte from its command, so a turn never crashes on one.

## 0.28.83 (2026-10-24)

- Fix: the store catalog failed to show ("s.replace is not a function") when it listed an installed app, because an app's id is a number. HTML-escaping now accepts numbers, so the Connectors/Apps catalog renders correctly.

## 0.28.82 (2026-10-24)

- Fix: the store catalog ("From the store") could vanish entirely instead of showing its list, if the store response was missing a field. It now always shows the heading, and a clear message if the catalog can't be loaded.

## 0.28.81 (2026-10-24)

- Store catalog easier to navigate: **Connectors** and **Apps** are now separate tabs, with the existing theme/category tabs and a new **A–Z** filter (A–C, D–F…). The connector list and the store's apps are both browsable from Settings → Connectors.

## 0.28.80 (2026-10-24)

- French & EU law search, built in (nothing sent to a third party): **Légifrance** and **JudiLibre** (French codes, laws, decrees, Journal officiel and case law) via a free PISTE account, set up in Settings → Connected accounts; and **EUR-Lex** for EU law (read the GDPR, the AI Act… by CELEX number), which needs no key. The EU AI Act MCP (Lexbeam, hosted) was added to the connector list.

## 0.28.79 (2026-10-22)

- Fix: bulk actions on a regex search (delete/move) failed with a 422 even when they succeeded, and the results did not refresh afterwards. Both are fixed.
- Library on mobile: the toolbar is now a single **+** button that opens every action (import, new note/folder, shares, recent, trash); the search no longer overflows, the folder's actions sit on one scrollable row, and the stats line is compact. The full toolbar stays on desktop.
- Library: search file and folder names with a regular expression (tick *Regex*), then move, download as a zip, or delete the matches in bulk.
- Library (desktop): each file and folder has an actions button (⋯) — rename, move, download, share, delete, and for a folder: new file, new folder, download zip.
- The assistant can make real document files — PDF, Word, Excel, OpenDocument, HTML or Markdown — and save them to the library, all on the server with LibreOffice, nothing sent to an outside service (tool `kb_make_document`). Ask for "a PDF of this", "a Word letter", "an Excel of these figures".

## 0.28.78 (2026-10-21)

- Security, PHP2Shell (CVE-2026-109618, CVE-2026-109619, critical PHP flaws that let anyone run code on the server without logging in): the server's dependencies image is rebuilt at the next update with Debian's fixed PHP, and its build stops if that fix is missing. The PHP upload-progress handler (one of the two attack paths, not used by Talixio) is turned off everywhere. Without Docker, run `apt update && apt upgrade` and restart talixio-web. A `deploy/check-php2shell.sh` script reports whether a running server is patched.

## 0.28.77 (2026-10-21)

- Apps: an open app now takes the whole page width and height (the page's introduction hides while an app is open).
- Connectors → From the store: the connectors are grouped in tabs by theme (French public data, Online services, Banking…), taken from the FAQ list; a search looks in every theme.
- Connectors → From the store: a line now explains the form below the list (share one of your connectors, the admin reviews it first), the empty-store message says the FAQ connectors arrive after the server update, and a search box appears when the store holds more than 8 connectors.

## 0.28.76 (2026-10-21)

- Store: the connectors listed in the FAQ are added to the catalog automatically when the agent starts or is updated
  (only once each: one the admin removes does not come back). The admin button still adds them all on demand.
- Settings: every section has tabs, one per card, so you see one card at a time (all of them while searching). Each
  section remembers its last tab.
- Admin: when the agent is older than the admin page (an action answers "not found"), the message says to run the
  update again or install-stack.sh.
- FAQ: Dolibarr and lemlist connectors added to the connector list (and so to the store).
- FAQ: the connector list says where to find these connectors in the assistant's store.

## 0.28.75 (2026-10-21)
- Store: *Add the connectors listed in the FAQ* on the admin's store page puts every connector of the FAQ's connector
  list in the store at once (those it does not have yet). Remove the ones you do not want.
- Connector list: Brevo (official) and Jira and Confluence (Atlassian, official, with an API token). An "▶ Install"
  link can now name the headers each person fills in.

## 0.28.74 (2026-10-21)

- Fix: the store answered “not found” to every assistant (its web routes were not wired), so nothing could be submitted, listed or installed. A browser test now submits an app to the store.
- “Submit to the store” on an app opens only the submission form; “Share” keeps the copy and file options with it.

## 0.28.73 (2026-10-21)

- The store is always visible: in Apps (“From the store”), on each app (a new “Submit to the store” button, also in Share) and in Settings → Connectors. Where the store is not set up, it says why and what to do instead of hiding.
- An agent made by an older update now repairs itself when it starts: it adds the store volume to itself, then remakes the assistants the old code made (so they get the store too). Runs of this repair and of an update never overlap.

## 0.28.72 (2026-10-21)

- A store for servers shared by several people. The admin page has a **Store** tab: apps and connectors sent by people wait there for review (who sent it, their note, all the code, sources and connectors) and reach the store only once approved; the admin can also publish an app file or a connector directly, and remove anything. Each assistant sees the store in **Apps → From the store** (install, update to a new version, uninstall) and in **Settings → Connectors** (install, uninstall, send one for review). An app is submitted from its **Share** card. Nothing secret travels: no data, saved state, keys or header values; connectors only by their GitHub repository or https address. An installed app still waits for its owner's approval, and Secret-space apps never leave. The catalog lives on a shared volume the agent writes and every assistant reads only.

## 0.28.71 (2026-10-21)

- Apps can be shared. **Share** on an app copies it to another of your assistants, or downloads it as a `.talixio-app.json` file that anyone adds with **Add an app from a file**. The copy carries the code, what the app reads and how to install the connectors it uses (GitHub repository or online address, with header names but never their values), never its data, saved state or keys. Library files are found again by their place. A copied app waits for approval, and its page lists what is missing: connectors to install with one button, tools to let run without asking. Apps of a Secret space stay where they are.

## 0.28.70 (2026-10-21)

- Settings → Connectors: each connector is a card you unfold, with its own description (from the connector, or `description` in `mcp.json`). Inside, a table lists every tool with what it does, grouped by what it seems to do (only reads, not sure, can change or send things), with a filter for long lists and one box per group to let a whole group run without asking. The groups are only a guess shown to help; only your ticks skip the approval.

## 0.28.69 (2026-10-20)

- Tests: browser tests for the web app (`node tests/browser/run.mjs`, Playwright and Chromium). They sign in, open every view, and go through the main flows: chat and its search, quick capture of a task and a note, spaces, library folders, notes, search, sharing, the board in all its views with quick add and card editing, contacts, settings, notifications, the French interface and a phone-sized screen. Any error in the page fails the run; the run also reports how much of `app.js` it used (about two thirds).

## 0.28.68 (2026-10-20)

- Code quality: the web API router is split by area (system, chat, work, connectors, mind, library, board, apps) instead of one 250-line match, and the assistant's tools are registered by group instead of in one 460-line constructor. No change in behaviour; the tools keep their order.

## 0.28.67 (2026-10-20)
- Review fixes. Apps: an app of a Confidential space, or one reading a Confidential file or folder, never reaches the web or a connector; the approval card names every kind of source (folders, searches, connector tools, calendar, contacts); a folder source with `_` or `%` in its name lists its subfolders; script arguments may not start with `-`; cached answers older than a day are cleared. Moving a space: a link to a file that did not come along points nowhere (it no longer opens another file with the same number), and a file that would land in another space's folder goes to the moved space's "Linked files" folder instead. Library: changing a file keeps its creation date; Recent changes filters before counting, so a burst of your own changes no longer hides others'; the digest is sent once an hour (or day), never twice or skipped.

## 0.28.66 (2026-10-20)
- Recent changes: an *Acknowledge* button marks one file's change as seen; the folder button is now *Stop notifying* / *Notify again* (clearer than "Mute" in French).

## 0.28.65 (2026-10-20)
- Library: **Recent changes**. Each file keeps when it was last created, changed, moved, renamed or restored, and by whom (you, the assistant, a routine, the network drive). A *Recent changes* view (last hour, today, 2 days, 7 days) marks the files others changed that you have not opened since; a grouped in-app notification (at most hourly, daily or off; folders can be muted) never counts your own changes; the morning briefing gets a "since yesterday" line; new `kb_recent` tool; an app's folder source gives `changed`. Secret files stay in their space.

## 0.28.64 (2026-10-20)

- Apps: links now work (library files, Talixio pages; a web address asks first), a new list component, and a
  cleaner dashboard look (figure cards, section titles, links, empty states).

## 0.28.63 (2026-10-20)

- Apps: new sources (library folder and search, calendar, contacts, connector tools marked as only reading), looser
  source parameters, new visual components (pie, gauge, ranked bars, progress, heatmap, timeline, badges, tabs,
  trend lines, stacked bars) and downloads (CSV, PNG). New `docs/ROADMAP.md`.

## 0.28.62 (2026-10-19)

- Apps: making or changing an app takes the deep tier; an app whose code breaks now shows the error instead of a blank page, and a DOMContentLoaded listener in its code still runs.

## 0.28.61 (2026-10-19)
- Apps: an answer saying an app was created when no app_save succeeded goes once to a stronger model, which saves it for real or gives the error; app_save errors now say plainly that nothing was saved, a missing script source is refused up front, sources sent as JSON text and script names ending in .py are accepted; the example descriptions are translated.

## 0.28.60 (2026-10-19)
- Apps menu: small apps (charts, tables, trackers) the assistant builds from a vetted kit and runs in a sealed frame with no network; each reads only the sources it declares (a fixed web address, a library file, the space's tasks, a saved script) and gets no data until you approve it. Two examples (Stock prices, Tasks at a glance); ask “With what you know about me, could you suggest several apps…?” for ideas. FAQ: Apps.

## 0.28.59 (2026-10-19)
- Optional knowledge graph of the library (Settings → Web search and memory, off by default): the people, companies, projects and places each document mentions are noted in the background by the fast model (capped per day, never for a folder the model may not read), and the new `kb_related` tool gathers everything about a name or what is linked to a file.

## 0.28.58 (2026-10-19)

- Connectors: a long result (over 12,000 characters, e.g. a converted HTML page) is saved whole as a library file and
  the assistant moves it where you want, instead of retyping it and cutting it. Approved actions now show their raw
  result folded in the chat ("show the result"). Jobs done without trouble are archived after 2 days (failed or
  tagged ones after 30).

## 0.28.57 (2026-10-18)

- Trusted websites: sites in Settings → Browser and approvals open without asking (subdomains included), also from
  Confidential spaces, routines and after outside content; an "Always allow" button on approvals adds the site (or
  allows web search from Confidential spaces). Secret spaces stay offline. Approvals now send one notice per batch
  instead of one email each.

## 0.28.56 (2026-10-18)

- Routing benchmark on outside cases: 2,100 documents and questions from three public datasets, labelled by their
  own PII annotations, with a locked test split, a cross-validated naive Bayes baseline and the router.

## 0.28.55 (2026-10-18)

- Routing benchmark: the rules now treat offer letters, pay rises and bonuses as confidential, and the router
  prints its first error instead of failing silently.

## 0.28.54 (2026-10-18)

- New `research/routing-bench`: a small benchmark that tests how requests would get their trust label, tier and
  split into steps, before that routing goes into the app. It has 32 synthetic cases and scores leaks (label too
  low), labels set too high, tier and split. It runs with pattern rules only, or with any OpenAI-compatible router model.

## 0.28.53 (2026-10-17)

- Installed app: on a server where a person's assistants share one address (`/alex-work/`, `/alex-private/`),
  switching to another assistant now stays in the app's window. Before, the app showed it as an outside page,
  with an address bar and a close button taking up space.

## 0.28.52 (2026-10-17)

- Server update: once the new version of the admin agent runs, it restarts every assistant whose settings that version
  writes differently. Before, the previous version restarted them, so a fix in what each assistant is given (like
  0.28.51's full list of linked assistants) only showed after a later update.

## 0.28.51 (2026-10-17)

- Assistant switcher: an assistant now lists all of the person's assistants, also the ones linked only through
  another (Work and PIA each linked to Private: Work now shows PIA too). Update the server so they restart with it.

## 0.28.50 (2026-10-17)

- Microsoft sign-in: when the Microsoft app accepts only your organisation (Microsoft's error AADSTS50194),
  the message now says to put its Directory (tenant) ID in Settings → Calendar → Microsoft directory.

## 0.28.49 (2026-10-17)

- Microsoft sign-in (Outlook calendar, the assistant's email, your mailbox): when it fails, the reason now
  stays under the *Connect with Microsoft* button until a sign-in works. Before, it only showed for a few
  seconds after Microsoft sent you back, so the page looked as if nothing had happened.

## 0.28.48 (2026-10-17)

- Channels: a channel's last error shows its time and message on separate lines, so the message is
  translated; the test notification lists one line per channel. More French for the email channel's
  details and the "Set (…). Type to replace." placeholder.
- The assistant's name at the top of the menu was cut after its first word ("Frédéric" for
  "Frédéric OLIER - PIA"): a long name now wraps over two lines in a smaller size, and its full text shows on hover.

## 0.28.47 (2026-10-17)

- Admin page: a new **Name and email…** action renames an assistant. The name is the one shown in the
  assistant switcher (it comes from the admin page, not from the assistant's own Settings) and was only
  set at creation until now. The assistant and the ones linked to it are made again to carry the new name;
  changing only the email restarts nothing.
- One name per assistant: on a shared server, the name set on the admin page is also the assistant's own
  name (top left, emails, notifications, two-step sign-in label). Its *Name* in Settings shows it read-only,
  with where to change it.

## 0.28.46 (2026-10-17)

- Microsoft sign-in for email: choosing *Microsoft 365 account (OAuth)* now also sets the servers to Microsoft's
  (smtp.office365.com port 587 STARTTLS, outlook.office365.com port 993). Before, the old servers were kept,
  so the mail still went to the previous server. The account's token is now only ever sent to Microsoft's
  servers: with another server, sending stops with a message saying which server to change.

## 0.28.45 (2026-10-17)

- Outlook / Microsoft 365 email: the assistant's address and your mailbox can sign in with the Microsoft
  account (OAuth, XOAUTH2 for SMTP and IMAP) instead of a password, which Microsoft is turning off. Email
  settings → *Sign-in* → *Microsoft 365 account (OAuth)*, save, then *Connect with Microsoft*. Uses the
  app set up for the calendar, with the extra permissions *SMTP.Send* and *IMAP.AccessAsUser.All*; each
  mailbox has its own connection, separate from the calendar's.
- Assistant switcher: each assistant has a coloured badge with its initials (from its id), shown at the
  top of the menu. With the menu folded, the badge opens the switcher. The list shows the current
  assistant first, with each one's name and id.

## 0.28.44 (2026-10-17)

- Fix: "Sign in with Claude" hung after pasting the code, then said Claude did not answer in time. Claude Code
  takes a long burst of typed input as a paste, so the Enter sent with the code was pasted instead of pressed and
  the code was never submitted. The code is now typed first and Enter pressed on its own a moment later (and once
  more if nothing happens). A test fake Claude Code now behaves the same way.

## 0.28.43 (2026-10-16)

- **Move a space to another assistant**: space card → *Move…*, pick one of your linked assistants. The browser
  carries the whole space there (conversation and summaries, instructions, notes, settings, tasks with their
  dependencies, history and time, routines and jobs, what the assistant learned, the library folder and the
  documents it points to), then removes it here: the folder goes to the trash, calendar entries are withdrawn, chat
  apps go back to *General*. Name, task code or folder already taken there get a free one; renumbered tasks keep
  their old codes. The AI account and its keys never travel. Without a link (or to another server): *Download the
  package*, *Import a space…* from the space menu on the other side, then *Remove it here*. The transfer uses a
  one-time ticket valid 10 minutes, accepted only from a linked assistant's page; a sign-in ticket cannot be used for it.

## 0.28.42 (2026-10-15)

- **Task filters, reworked**: the endless row of tags is replaced by one filter bar shared by the Today, Board,
  List, Week and Month views: a text search (title, description, code, tags; accents ignored), a tag picker (type
  to choose among all tags, the five most used as chips, the chosen one shown with ✕), a priority floor, and on the
  Board a sort by priority, due date or title. A count shows how many tasks match, and *Clear filters* resets them.
  The List's own priority filter moved into this bar. Agenda events are hidden while a tag or priority is chosen.

## 0.28.41 (2026-10-15)

- **Real costs from the provider** (Anthropic, OpenAI): with an Admin key (Settings → AI model → Budget, or *Real
  costs* in an AI account), the assistant reads what the provider really billed each day, every 6 hours, optionally
  for one workspace or project. Billed days replace the estimates in the budget, today's estimate is corrected from
  the last 30 days, and no bill is asked for. Activity lists each source with what it billed this month and a *Sync
  now* button; a refused key says so and keeps the days already read. Usage now records which settings made it, so
  each source is compared with its own estimates. Admin keys stay on the server, are never sent back to the browser
  and are removed from Claude Code's environment. Mistral and Gemini keep the estimates and the bills you enter.

## 0.28.40 (2026-10-15)

- **One sign-in across a person's assistants** (several people on one server): on the admin page, link a person's
  assistants (work and private, say) with *Their other assistants (one sign-in)…*. The assistant's name in the app
  then lists the others and opens them in the same tab, already signed in. The browser carries a ticket signed for
  that assistant only, valid once for a minute; the assistants never call each other. Links work both ways, and
  removing one changes the keys so earlier tickets stop working.

## 0.28.39 (2026-10-15)

- **Spaces are walled off more strictly** (Confidential and Secret):
  - a model reads a level's files, notes and memory only if it may take that level, also from General and inside
    the space itself (your own searches still find everything);
  - nothing goes down a level: notes, moves and job reports from a stricter space stay in a folder at least as
    protected, and the shared memory, contacts and skills refuse it (the space's notes take it instead);
  - the assistant's learning (Mind) consolidates each Confidential or Secret space on its own, with that space's
    AI account, and keeps what it learns there;
  - routines and jobs of a space the model may not read are not listed and cannot be cancelled, continued or
    archived from elsewhere; a Secret space's folder and activity are not shown outside it;
  - the provider's own web search is off once the work is above Internal; the heartbeat starts each check fresh.

## 0.28.38 (2026-10-15)

- **Mistral batch API**: with a Mistral account (main settings or a space's AI account), summaries and the assistant's
  reflection go through Mistral's batch API at half the price; the worker collects the answers. *Compact now* and
  *Think it over now* still answer at once; a failed batch, or a budget running low, falls back to a direct call.
  Setting: *Mistral: background work at half price* (`TALIXIO_MISTRAL_BATCH`, on by default).
- Spaces are kept apart better: merging old summaries now runs in each summary's own space (its AI account and its
  privacy level), meeting summaries are filed in the meeting's space, and a job's report goes to its space's folder
  instead of the Inbox.

## 0.28.37 (2026-10-15)

- **AI accounts per space**: Settings → *AI model* → *AI accounts* holds named accounts (Claude API, Claude subscription
  with a `claude setup-token` token, OpenAI-compatible, Gemini, European provider). Each space, General included,
  picks one in its settings (General: in the space menu); the others keep the main settings. Two Claude
  subscriptions can serve different spaces, and several European providers can be used at once.
- The privacy checks follow the space's account: a space on a European account may hold confidential work even
  when the main model is a subscription. *Europe only*, when locked, still blocks non-European accounts.
- Keys and tokens stay on the server (the app only sees whether one is set); a field left empty keeps the saved one.
  *Test* tries an account before it is saved. Deleting an account puts its spaces back on the main settings.
  A change of account is noted in the space's history.

## 0.28.36 (2026-10-15)

- New **List** view on the Tasks page: a sortable table (code, title, space, priority, due, load, status) grouped
  by due date (Overdue, Today, Next 7 days, Later, No date), status, space or priority. Quick views (*This week*,
  *Critical & high*, *Waiting*, *No date*), status and priority filters, and a quick-add field. Change a status
  right in the row; keyboard: arrows or j/k to move, x or space to select, Enter to open.
- **Bulk actions**: tick several tasks to set their status, reschedule them, change their priority, move them to
  another space, add a tag or move them to the trash (with *Undo*). Esc clears the selection.
- The task editor opens as a **side panel** on wide screens and as a full-screen sheet on phones, with its title
  and Save button always in view.
- Board with *All spaces*: one **row per space**, each with its open count and hours left; click a space's name to
  fold it (remembered on this device). Dragging a card into another space's row moves it there.

## 0.28.35 (2026-10-15)

- New **Notifications** page: every notification the assistant sends (reminders, scheduled tasks, job reports,
  approvals, alerts) is kept in the app with its full text, newest first. A red number in the menu (on phones, on
  *More*) shows the unread ones; tap one to open its conversation and mark it read, or *Mark all read*, or *Clear*.
  The last 200 are kept, for 60 days; a Secret space's notifications only say where to look.
- The number on the app icon now counts unread notifications plus approvals waiting, and goes away once you
  have read them; opening the page also removes them from the lock screen.

## 0.28.34 (2026-10-15)

- Tasks: new **Week** view to plan time. An hour grid shows the week with your timed tasks and calendar events;
  beside it, "Not planned yet" lists the tasks due this week that have no time. Drag one onto the grid to book a
  slot (snapped to 30 minutes, sized from its estimate), drag a block to move it, or drop it back on the list to
  remove the time. Every change can be undone from the message that confirms it.
- Tasks: the Week view counts booked hours against "Hours a day" (7 by default) and says which days are full.
- Tasks: on a phone the Week view shows one day or three, with a strip of the week's booked hours. Tap a task,
  then tap a free slot to place it.
- Tasks: the Calendar tab is now called **Month**. On a phone the view tabs scroll instead of wrapping.

## 0.28.33 (2026-10-15)

- Tasks: new **Today** view, now the first tab. It shows overdue tasks (with one-click "Today" and "Tomorrow"),
  today's tasks with a checkbox to mark them done, and the next tasks from your overall order. On a computer an
  agenda beside it shows today's timed tasks and calendar events, with a line for the current time.
- Tasks: add a task in one line. "Call Alex tomorrow 9am #sales 30m p2" sets the date, time, space, estimate and
  priority; chips under the field show what was understood, and a click on a chip keeps that part as text.
  English and French words both work. The same field replaces "+ Add a task" at the bottom of each board column.
- Tasks: a **⋯** button on each task (always visible on phones), a long press or a right-click opens a menu to
  change its status, reschedule it (Today, Tomorrow, Next week, a date, no date), open, duplicate or trash it.
  On a phone the menu slides up from the bottom. Trashing shows a "Restore" button in the confirmation.
- Tasks: on touch screens, cards are no longer draggable, so scrolling the board no longer drags a card by mistake.

## 0.28.32 (2026-10-14)

- Linux drive script: with davfs2 1.7.0 and a recent kernel (WSL2 6.x among them), the drive mounted but every `ls`
  failed with "Invalid argument": davfs2 reads folders through a 16 KiB buffer and the kernel asks for 32 KiB.
  The script now sets `buf_size 64` for the mount point in `/etc/davfs2/davfs2.conf`.

## 0.28.31 (2026-10-14)

- Linux drive script: inside a Docker container, where the kernel has FUSE but `/dev/fuse` is not handed over,
  it now says so and gives the options to start the container with (`--device /dev/fuse --cap-add SYS_ADMIN`),
  or to mount the drive on the host and share it with `-v`. Before, it took the WSL path for Windows.

## 0.28.30 (2026-10-14)

- Linux drive script: on WSL without FUSE ("can't open fuse device"), `mount-webdav-linux.sh` no longer stops
  with advice. Windows connects the drive (`net.exe use`, kept at sign-in), and WSL mounts that letter with
  drvfs, plus an fstab line for `sudo mount /mnt/talixio`. A rootless FUSE client would not help, because it
  needs `/dev/fuse` too.

## 0.28.29 (2026-10-14)

- One name per folder, with versions: saving a file under a name already used in its folder (an upload in the library, the assistant saving a note again, the network drive, the shell) now replaces that file in place, with the same id, links and shares. What it held is kept as a version for 30 days, at most 20 per file.
- The open file has a *Versions* section: the date and size of each earlier content, *Download*, and *Restore* (the current content becomes a version in turn). The assistant can list and restore versions too (`kb_versions`).
- *Rename* and *Move* (also by drag and drop) onto a name already used there ask: *Replace* (that file gets this content; its old content becomes a version) or *Keep both* (named "name (2)"). The assistant's `kb_move` keeps both unless asked to replace. Chat attachments keep both.
- Files that already had the same name in a folder are merged once at startup: the newest is kept and the older ones become its versions. Their old links lead to the file that was kept.
- A file restored from the trash onto a name taken meanwhile gets a number instead of a duplicate name.

## 0.28.28 (2026-10-14)

- Notes in other formats: the assistant's `kb_save_note` keeps a `.html`, `.csv`, `.json`, `.xml` or `.txt` name and saves that format, instead of adding `.md` (`page.html.md`). An HTML newsletter now shows as HTML in the library and opens as a web page.
- Renaming a text file to another extension changes its type: a note renamed `page.html` stops being a note (and is no longer shown as Markdown source); renamed back to `.md`, it is a note again.
- Notes already renamed to `.html` (or another non-note extension) are repaired once at startup.

## 0.28.27 (2026-10-14)
Test coverage release: the test suite now runs 97% of the code's lines and 88% of its branches (was 81% / 69%).
- **New tests** in `tests/more/`, run by `tests/run.php` after the main suite: `content.php` (previews, privacy,
  files, Markdown, 123 checks), `fleet.php` (fleet, admin, Claude sign-in, 129), `tools.php` (tools, agent, mind,
  search, Telegram, 248), `web1.php` and `web2.php` (web API, WebDAV, shares, 154 + 235), `misc.php` (worker, CLI,
  Spotify, board, European provider, transcription, doctor, browser proxy, config, connector packages, updates, 247).
  Shared helpers (`check`, `web_app`, `FakeModel`, ports, temp folders) moved to `tests/helpers.php`.
- **WebDAV on Linux**: `deploy/mount-webdav-linux.sh` checks for FUSE first and explains what to do on WSL.
- **Fixes found by the new tests**:
  - Email previews drop the text inside `<script>`, `<style>`, `<head>` and `<title>`, not only the tags.
  - OpenDocument list items with several paragraphs keep them all.
  - Front matter with `#` comment lines is read correctly.
  - The privacy log names a call "Ollama" only when both host and port match.
  - Fleet transfer progress names the instance and the source server; an update records the previous image only
    when there was one.
  - Invalid settings and European provider keys answer 422, so the page shows the field errors.
  - Connector package inspection blanks secret values by variable name (`*PASS*`, `*SECRET*`, `*TOKEN*`, `*KEY*`).

## 0.28.26 (2026-10-14)
Security release, second part: the Low findings of the code review, and some tidying.
- **Shared to the app** (Android share sheet): a share belongs to the browser that sent it (its own cookie), so a
  link to someone else's share opens nothing; each browser keeps its last 5, and at most 50 wait in all.
- **Approvals**: a bare "yes" / "no" answers only a request raised in the same channel (or by a schedule or job);
  "yes 12" still works from anywhere.
- **Two-step sign-in**: turning it on asks for your password.
- **Web app**: cannot be framed by another site (`frame-ancestors`, `X-Frame-Options`), sign-out is POST only,
  a conversation is marked read only by the app itself, and cookies are `Secure` whenever the public address is
  https. Server errors show a reference (the details stay in the log); Telegram does the same.
- **Files shown in the page** only when their content matches their type (images, PDF, audio, plain text);
  anything else downloads. PDFs keep the browser's viewer, which cannot run sandboxed.
- **Links in answers**: `intent://` opens an Android app by its package only, nothing else.
- **Connector sign-in (OAuth)**: the addresses a server hands out stay on its own host or on a public one.
- **Claude Code (subscription)**: reads only the images of the turn; web pages are read with Talixio's
  `fetch_url`, which refuses local addresses, instead of Claude Code's WebFetch.
- **Google, Microsoft and Spotify sign-in** use `TALIXIO_PUBLIC_URL` for the return address when it is set.
- **File names**: one rule everywhere (uploads, renames, WebDAV): "Facture (Mars) & co.pdf" stays as is. New files
  are stored on disk by number.
- Deployment notes on the fleet agent's Docker socket, AppArmor and image tags (deploy/docker/README.md).
- Tidying: exceptions in their own files, unused code removed.

## 0.28.25 (2026-10-14)
Security release: the High and Medium findings of the code review.
- **Shares**: a folder holding a Secret space can no longer be shared, and every opening checks each file again
  (a file moved into a Secret space disappears from links; Confidential needs a password and an end date).
- **Chat by email**: only mail your provider verified is trusted (DMARC pass or your domain's DKIM in the topmost
  `Authentication-Results`); `TALIXIO_EMAIL_AUTHSERV_ID` names the only server to believe.
- **Behind a proxy**: `X-Forwarded-For` / `X-Forwarded-Proto` count only from `TALIXIO_TRUSTED_PROXIES` (default
  `loopback`), and a global lockout stops password guessing spread over many addresses.
- **Updates**: the root script keeps its state in `/var/lib/talixio-update`, never in the app's data folder.
- **Sandbox with internet**: shell commands and scripts count as going outside (approval in Confidential spaces,
  never in Secret ones).
- **Chat links**: link text and addresses in Markdown are escaped, so a crafted link in a reply can no longer
  inject markup or scripts into the page.
- **Approvals** show the whole email (with cc) or event description, not the first lines.
- **Address checks** (web fetches, webhooks, connectors) block IPv4-mapped and NAT64 forms of private addresses.
- **Browser**: all its traffic goes through a small proxy that resolves each host itself and refuses private
  addresses, so DNS rebinding and WebSockets no longer reach the local network.
- **After reading untrusted content** (an email, a web page, a connector's result), lasting changes (memory,
  skills, routines, filing) and fetches of addresses not found in that content wait for your approval. Known limit:
  the page's own links still open without asking, so a form on it submitted by GET is not stopped.
- **Connectors**: every tool asks for approval until you mark it read-only (click it in Settings → Connectors; a ?
  shows what the connector claims, which is only a hint). Local connectors run in a sandbox (bubblewrap) that
  sees only their own folder; `"sandbox": false` lets one out, except on a shared server.
- **Transfers**: a code is good for one copy (a test copy and the final one take two codes), and the copy goes
  over https only (`--allow-http` for a private address on a local network).
- **Shared servers**: the service worker no longer asks for the whole site, and the admin settings warn that the
  one-address mode puts everyone on one web origin (subdomains are recommended unless everyone trusts each other).

## 0.28.24 (2026-10-13)
- Memory page redesigned like Settings: a side menu (chips on a phone) with one section at a time (Character and
  values, Skills, Scripts, Conversation digest, Memory files), each showing what it holds (beliefs established,
  skills, scripts to approve, digest depth, unsaved changes). Search moves to the header and replaces the sections
  while it runs; links such as `#memory/scripts` open a section directly. Memory files gain "Undo changes".

## 0.28.23 (2026-10-13)
- Linux drive script: checks for FUSE before mounting and says what to do when it is missing (on WSL, map the drive
  in Windows and mount it with drvfs) instead of blaming the address or password; no more locale warning.

## 0.28.22 (2026-10-13)
- Network drive on Linux: `deploy/mount-webdav-linux.sh` installs davfs2 and sets up the mount (address with spaces
  and accents encoded, files owned by the user, mount without sudo, run again to change the address or password).
  The FAQ explains it, and how to open a subfolder directly.

## 0.28.21 (2026-10-13)
- Network drive: a device retrying an old saved password no longer locks the drive. Each different wrong password
  counts once, the right password always gets in (it is long and random), Settings › Network drive shows when an
  address is blocked with **Unblock now**, and a new drive password unblocks every address.

## 0.28.20 (2026-10-12)
- Library: the Markdown editor is now Milkdown Crepe (MIT), self-hosted in `web/public/vendor/` and loaded only
  when you edit. Type `/` for headings, lists, quotes, code, tables or a divider; select text for the formatting
  toolbar; edit tables from their handles. **Markdown** switches to the source. A file saved without changes is
  kept byte for byte. The build recipe is in `web/vendor-src/milkdown`.
- Library: Esc closes the editor's menus first and only then the viewer.
- Library: **Use as a script** now confirms in the viewer where the script went (Memory › Scripts), with a
  **Show the script** button that opens it.

## 0.28.19 (2026-10-12)

- Library: Markdown files are edited in the visual editor (headings, lists, checklists, tables, links), with the **MD**
  button for the source; files with front matter, HTML or fenced code with a language open on the source. A file
  saved without changes is kept byte for byte.
- The library editor has a *Full screen* button (Esc leaves full screen before closing the viewer).
- The visual editor keeps `####` headings instead of turning them into `###`.

## 0.28.18 (2026-10-12)

- Updates and restarts no longer silently lose running jobs: a job killed by a restart is started again once (a
  research job carries on from the steps it had done; a job that was already such a restart is not retried again),
  and the user gets one message, in the thread and on their notification channels, listing the interrupted jobs.
- The update waits up to 10 minutes for running jobs to finish before restarting, and starts no new job meanwhile
  (`talixio drain`, released by the restart or `talixio drain off` if the install fails).
- Prompt: Python tools the assistant writes for itself go through `script_save` (stored in /tools with their header,
  shown on the Memory page), never as `.py` files in the library; "outil", "tool" and "simulat…" now bring the
  sandbox tools.
- Prompt: the assistant never says it created, saved or scheduled something unless a tool did it and returned success
  (it had announced three scripts in a library folder that were never written).
- Prompt: for a study or long project, ask the user a numbered list of questions first, keep the report in the folder
  the user named and update it there, and offer a weekly routine to move it forward.

## 0.28.17 (2026-10-12)

- New browser tool `browser_save_login`: after logging in to a site in Talixio's browser (the user gives the code they
  receive), the assistant saves that login's cookies to the file a connector reads (e.g. the `cookiesPath` an Uber Eats
  connector reports), so connectors that ask for a login "in your browser" work on a headless server. Playwright cookie
  format (or storage state if the file already has that shape), only a `.json` file under the server's home or data
  folder, never over a file that isn't a cookie file, and it asks for approval first.
- Prompt: when a connector says it isn't logged in, the assistant does that login in its browser and saves it.

## 0.28.16 (2026-10-12)

- Asked to "look on Uber Eats" for dinner, the assistant asked "shall I proceed?" before checking the connector's
  status. Looking things up (a site, a connector's status, the web, the documents) is now done straight away;
  when a tool fails, the assistant gives its actual error. Without browser tools on the server, it uses a connector
  made for the site if there is one, otherwise says so in one sentence. "regarde sur…", "check on…", a site's
  address and common sites (Uber, Deliveroo, Amazon, Doctolib, SNCF…) bring the browser tools to the first answer.
- It no longer guesses what a postal code means (13006 is Marseille 6e, not Paris 13e): when unsure, it looks it up.

## 0.28.15 (2026-10-12)

- Your own scripts: **New script** and **Upload a .py** on the Memory page, and **Use as a script** on a `.py` of
  the library (under More), which copies it into the assistant's scripts (using it again updates the copy). A
  script you add counts as approved. Without a header, it is named after the file and described by its first
  comment.

## 0.28.14 (2026-10-12)

- Cost estimates that learn from your real bills. Once a month (from the 3rd), the assistant asks at the end of
  an answer what your AI provider actually billed for last month, and records it (`usage_bill`). Talixio
  compares it with its own estimate for the same days, and corrects the budget by that ratio, averaged over the
  last three bills: the estimates get closer to the bill each month. You can also enter a bill under Activity
  (the line below the meters). Bills in euros are converted with Settings → Budget → Euro to dollar rate.
- Reusable scripts. With the sandbox on, the assistant can save the Python code of a mechanical task it does
  again (converting a bank export, tidying a table, a recurring calculation) as a script, and run it next time
  with its arguments instead of rewriting the code. The scripts are listed in its instructions with what they
  do, mounted read-only in the sandbox, and shown on the Memory page (open, edit, delete). With
  `TALIXIO_SHELL=ask`, you approve a script's code once; it then runs without asking until it changes.

## 0.28.13 (2026-10-12)

- Lower model bills through the prompt cache. The time, budget and recalled memories of each turn now come in front
  of the latest user message instead of after the instructions, so the instructions and the earlier conversation
  stay identical from one call to the next, and the provider bills them as cached input (10% of the price with
  Mistral, OpenAI and Claude). With Claude the conversation itself is now cached too, at every tool step.
- With focused tools (the default for European and OpenAI-compatible providers), a tool group given to one message
  stays for the next 30 minutes in that space, so the list of tools doesn't change from message to message and
  break the cache.

## 0.28.12 (2026-10-12)

- Routines are set in plain words: `schedule_task` and `schedule_job` take `when`, like "every weekday at 8:00",
  "every monday and thursday at 18:30", "on the 1st of every month at 9:00", "tomorrow at 14:30", "in 20 minutes",
  or in French "tous les jours à 7h", "du lundi au vendredi à 8h", "demain à 9h". Talixio turns it into the repeat
  itself, so small models no longer get cron fields wrong. The reply lists the next three runs and the prompt that will
  run, so the model can check them; a schedule it cannot read comes back with examples. `cron` and `at` still work.
- Mistral costs much less: Small now does the everyday work (Standard), and Medium the hard turns (Deep), instead of
  Medium and Large. Small costs a tenth of Medium.
- A stronger model when needed (Settings → AI model → advanced, "Stronger model when needed"): with a European provider,
  a message about routines and reminders, a retry ("ça ne marche pas", "try again"), or the turn after a tool failed
  goes to the Deep model, with "Using a stronger model…" shown while it works.

## 0.28.11 (2026-10-11)

- A connector driving a web browser that was installed before its browser was (Uber Eats before 0.28.9) no longer fails
  with "Executable doesn't exist": the first time one of its tools is used, Talixio downloads the browser (about
  100 MB, once), then runs the tool. If the download fails, the reason is shown, and it is tried again an hour later.

## 0.28.10 (2026-10-11)

- Connector list: a "Hosting and cloud" section (OVHcloud, Hostinger; what exists for Scaleway, Infomaniak, o2switch).

## 0.28.9 (2026-10-11)

- Connectors that drive a web browser (Playwright, Patchright, such as Uber Eats) work: installing one also downloads the
  Chromium it was built for, once for all of them, into the data folder. Before, it failed with "Executable doesn't
  exist … npx playwright install". Reinstall such a connector to get its browser.
- Mistral: background jobs no longer fail with "reasoning_effort='low' is not supported for this model". The effort of
  a job is only sent where one is set for the model, and a model that refuses it is asked again without it.

## 0.28.8 (2026-10-11)

- FAQ: a list of connectors that work with Talixio, by topic: French and European public data (data.gouv.fr, company directory, Sirene, addresses, BODACC, public procurement, property sales, SNCF, Eurostat, EUR-Lex…), cities and regions (Paris and its events, Île-de-France, Toulouse…), maps, routes, bike sharing and trains from OpenStreetMap and open data, weather, energy and fuel prices, RSS feeds, films, series, TV schedules and cinema showtimes (where to watch on Netflix or Prime Video, Allociné), Qonto, online services (Notion, Linear, monday.com, Airtable, Todoist, Miro, Canva, Gamma, Calendly, Trello, Stripe, PayPal, Wix, Hugging Face, Wolfram, and how to add Zapier or Make), ferries and activities (Ferryhopper, Peek), jobs (France Travail, Arbeitnow, Remotive), and experimental grocery and delivery ones (Uber Eats, E.Leclerc Drive). It also says what does not exist or cannot be installed yet (Carrefour, Fnac, Darty, EDF, SeLoger, RATP, Google Maps, travel agencies, other banks, Google Drive, Dropbox, LinkedIn, Indeed, APEC, temp agencies…). *Connectors / Connector list* in /FAQ.
- One click installs: **▶ Install** in that list (or in an answer of the assistant) opens the install window and fetches the GitHub repository; for an online service, Talixio asks you to confirm, then adds it and connects to it.
- Asking which connectors exist, or to install one by its name, brings the list to the assistant, which offers the same install links.

## 0.28.7 (2026-10-11)

- Connectors: install one from the address of its GitHub repository. Settings → Connectors → *Install a connector…*, paste `https://github.com/owner/repo` (or `…/tree/main/folder` for a server in a sub-folder) → *Fetch*: it is downloaded into /Connecteurs and installed like a `.zip`. The assistant can do it too ("install the connector https://github.com/…"), after your approval; when the connector needs settings, it gives you the link to fill them in yourself.
- Questions about connectors: the assistant now answers from the FAQ page, which comes with the question, instead of from general knowledge (some models described `git clone`, `npm start`, a `localhost` address and a restart, none of which Talixio needs). The FAQ page says what not to do.

## 0.28.6 (2026-10-11)

- Settings → European provider: a table shows the model behind each tier (fast, standard, deep) with its price per million tokens in and out, and what a typical message and a month of use cost. Prices added for Mistral's current models, Qwen 3.5, DeepSeek and GLM.
- General can now have its own model tier, like the other spaces (space menu → "Model for General"). It was always standard.
- Fewer tokens per message with the European and OpenAI-compatible providers: only the tools a message seems to need are sent (memory, files and web always; mail, calendar, tasks… when mentioned), and the model can ask for the others with `tools_more`. `TALIXIO_TOOLS` (Settings → AI model, advanced): auto, all or focused.

## 0.28.5 (2026-10-11)

- Jobs: a finished job's card no longer squeezes its title into a narrow column; the buttons wrap on the right instead.

## 0.28.4 (2026-10-11)

- Mistral: replies (and job results) no longer show "Array". Its newer models send their answer as a list of chunks, thinking included; only the text is kept now.

## 0.28.3 (2026-10-11)

- A meeting is no longer held back for a missing email address: the assistant creates it without that guest
  and tells you who still needs inviting ("fais sans" and "tant pis" now count as a go-ahead too).
- An answer that reworded the previous one without doing anything is now caught too, and handed to a
  stronger model.
- The assistant can no longer call the same tool with the same details again and again in one answer, and
  when it runs out of steps it now says what is done and what is missing instead of "(stopped after too
  many tool steps)".

## 0.28.2 (2026-10-11)

- The quick model could repeat the same plan after "yes" instead of doing it. A short "yes" / "go ahead"
  now gets at least the standard model, and an answer that only repeats the previous one, with no action
  taken, is handed once to a stronger model, which acts or says plainly what it cannot do.
- The progress messages in the chat ("Reading the attachments…", "Asking a stronger model…") are now
  translated.

## 0.28.1 (2026-10-11)

- Recurring meetings: when asked for a meeting "every Monday until Christmas", the assistant could make one
  task running from the first Monday to Christmas (busy for weeks in your calendar). It now makes the
  series in the calendar (with the guests and the days left out), and a task with a time can no longer
  span more than a week when the assistant makes it.

## 0.28.0 (2026-10-11)

- FAQ: one folder per language in the library, /FAQ/Français and /FAQ/English (every page now also in
  English). The release notes and the reference documents are in /FAQ/English. The assistant cites the page
  in your language. The old folders are replaced on the first start.
- README: screenshots, and what makes Talixio European and GDPR-friendly (your server, AI from Europe only
  with a lock, a log of every outside request, a confidentiality level per space).

## 0.27.0 (2026-10-11)

- Calendar: the assistant can now create recurring meetings (every day, every weekday, every week or
  every month, until a date), leave out some days or the French public holidays, and invite people by
  email. Google Calendar and Outlook send the invitations; with CalDAV the guests are in the event.
  The approval request shows the series and the guests.
- When you answer "yes" to something the assistant proposed, it now does it with its tools instead of
  repeating its plan, and it says plainly what it cannot do.

## 0.26.0 (2026-10-11)

- Outlook / Microsoft 365 calendar: connect it in Settings → Calendar with your own app registered in
  Microsoft Entra (the steps are shown there). The assistant reads your Outlook calendar, adds events to
  it after your approval, and the tasks marked "show in my calendar" go there and are kept up to date
  (all day, or busy at their hours for a meeting), like with Google Calendar. Both can be connected.
- European provider: when it refuses its key (expired or deleted, HTTP 401/403), the chat now says so
  and where to make a new one, instead of the raw error.

## 0.25.0 (2026-10-11)

- Meeting invitations: a task can have guests (email addresses) and a place. "Send the invitations"
  emails them a standard calendar invitation that Outlook, Gmail, Apple Calendar and Thunderbird show
  with Accept / Decline; after a change, "Send the update" sends the new time or place, guests removed
  get a cancellation, and "Cancel the meeting" (or moving the task to the trash) tells everyone. It is
  sent from your own mailbox when it is connected (a copy goes to Sent, the answers come back to you),
  otherwise from the assistant's address on your behalf. Only the title, time and place are sent, never
  the description. The assistant can do it too (board_invite), after your approval. The place also goes
  to Google Calendar and the iCal link.
- European provider: "Test the key" now makes a real call, since some providers (OVHcloud) list their
  models without checking the key: a refused key is reported instead of "it works". The embeddings no
  longer use a local (Ollama) model name with the European provider. Missing French texts added.

## 0.24.0 (2026-10-11)

- Tasks can have hours ("From" / "To" next to the dates): a timed task is a meeting slot. It shows with
  its time in the calendar view and on the board, and in Google Calendar and the iCal link it is a timed
  event marked busy (one hour by default). Entering a start time ticks "Show in my calendar". The
  assistant can set the hours too (start_time / end_time).

## 0.23.5 (2026-10-11)

- Library: "Ask about this document" now attaches the document and leaves the message box empty, with
  "Ask about <name>…" as its hint, instead of a long cut-off line of text.
- Markdown files that start with a YAML header (`---` type, id, title… `---`) show it as a small table of
  properties instead of a huge bold heading.
- Wide screens: the library uses up to 1400px, and the document reader is wider and sits beside the list
  instead of covering it.

## 0.23.4 (2026-10-11)
- Mail: links to a document of the library open it in the app, at its page, on the app's own address. They used
  to point to the server root (without /fred), and some models made up an address like assistant.example.com:
  such made-up addresses are now replaced with the app's. The assistant is also told to keep these links as given.

## 0.23.3 (2026-10-11)
- Europe only: a new option moves search by meaning (Ollama) and transcription from this server to the European
  provider, so a smaller server is enough. Changing the search model re-indexes the library in the background.
- European providers: the fast model is a Mistral model when the provider offers one (gpt-oss, the usual
  alternative, tends to answer in English). The assistant is also told explicitly to answer in the language of
  the user's last message, even when tools and documents are in English.

## 0.23.2 (2026-10-11)
- Europe only: "Run checks" no longer reports "sovereign credentials" as failing with a European provider (the
  check did not know it; nothing was wrong). It now names the provider's key and adds an "EU · GDPR" step that says
  everything stays in Europe, or lists what still leaves it.
- Settings: a "100% Europe · GDPR" stamp next to "Run checks" while nothing leaves Europe (orange, with a count,
  when something still does). With a European provider, the keys and sign-in for providers outside Europe are kept
  but hidden, with a link to show them.
- Connectors running on this server or the local network are no longer counted as leaving Europe.

## 0.23.1 (2026-10-11)
- FAQ: no more copies of the same page ("Page (#12).md" over WebDAV). A sync cut short (or run twice at once) lost
  track of the pages it had made and made them all again; pages are now found again by folder and name, only one
  sync runs at a time, and the copies already there are removed at the next start.

## 0.23.0 (2026-10-11)
- Europe only: a card in Settings → Model and budget switches the conversation model, transcription and memory
  search to one European provider (OVHcloud AI Endpoints by default, Mistral AI, Scaleway, Infomaniak), with a
  Test button, links to get a key and the provider's data terms, and a lock that never sends anything to an AI
  or search service outside Europe. It lists what still leaves Europe (web search, Telegram, Google Calendar,
  Spotify, remote connectors…) with a link to change each one.
- The European provider is also in the regular settings (Provider, transcription, memory search).
- Multi-user server: the admin page can give every assistant one European provider account (key never sent
  back to the page; the Google client secret isn't either anymore).
- List prices for the European providers' models (Mistral, gpt-oss, Qwen, Llama), approximate.

## 0.22.0 (2026-10-11)
- Settings redesigned. Seven sections (Essentials, Model and budget, Channels, Connected accounts, Library
  and memory, Security, System) in a side menu, shown as chips at the top on a phone. A status band at the
  top lists what needs attention, each section shows a dot (ok / to review), advanced settings are folded,
  a search box filters every field, and one Save bar applies all changes at once (with Cancel).
- Old links (#settings/google, #settings/budget…) open the matching new section.
- Network drive (WebDAV): the address shown is now the one the page is open on, instead of the stored
  public address (which could be a placeholder such as assistant.example.com).

## 0.21.4 (2026-10-11)
- Document sheet on a phone: the buttons no longer take half the screen. Only "Ask about it" and a "More"
  button show; "More" unfolds Download, Open in a new tab, Share, Rename, Move, Review and Delete. Margins
  are tighter and the preview uses the full width, with smaller headings on narrow screens.
- Multi-user server: an update no longer breaks the admin page. Moving the admin and agent containers to
  the new version sent Docker empty lists where it expects empty objects (`ExposedPorts`, `Volumes`…),
  which Docker refused (HTTP 400). The update now also reloads Caddy, so its new routes apply right away:
  this is what kept the WebDAV fixes of 0.21.2 from reaching servers updated from the admin page.
  To recover a server where the update failed: `git pull` then `sudo deploy/docker/install-stack.sh`.

## 0.21.3 (2026-10-11)
- Emails look better. The messages the assistant sends by email (scheduled jobs, morning briefing, reports,
  notifications, answers to emails) now come in a proper HTML layout: a card with the title, the space and
  its color, a button that opens the app, and the message's full Markdown (headings, nested lists, tables,
  quotes, code, task lists, italics), all styled inline so Gmail and Outlook show it as intended. Links to
  pages of the app are made absolute so they work from a mail app. Mail sent on your behalf from your
  mailbox gets the same formatting without the Talixio frame.

## 0.21.2 (2026-10-11)
- Network drive (WebDAV) on Windows: Windows could not map `https://…/<id>/dav/` on a multi-user server
  because it first probes the folders above (`/` and `/<id>`), which answered "not found" or redirected.
  Caddy now answers those probes like a WebDAV server, `/<id>` reaches the assistant without a redirect for
  WebDAV requests, and the assistant answers OPTIONS before sign-in. Run the update so Caddy picks up the
  new configuration. In Settings, a new attempt to create a drive password hides the previous one, so an
  "incorrect password" message is no longer shown next to an old drive password.

## 0.21.1 (2026-10-11)
- Admin page (multi-user server): an update cut short, e.g. because `install-stack.sh` was run from the
  command line while it was building and replaced the agent, no longer stays "in progress" forever and blocks
  the Update buttons. The agent now records the job's process and shows a job whose process is gone as
  interrupted, so a new update can start. `install-stack.sh` also records the image it built, so "Running…"
  in the Update tab shows it rather than the last update made from the admin page.

## 0.21.0 (2026-10-11)
- Network drive (WebDAV): the library's folders open as a drive in Windows Explorer, macOS Finder, the Files
  app on iPhone/iPad and WebDAV apps on Android, at `<address>/dav/`. Settings → Network drive: off, read only
  or read and write, and its own password (shown once, needs the app password). Files added or changed there
  are read and indexed again like uploads; moves and renames keep the index; deletions go to the library's
  trash. Secret spaces never show, the FAQ stays read only, system clutter (.DS_Store, ._ files, Thumbs.db…)
  is kept out of the library, wrong passwords are throttled per address.
- File names: renaming keeps any character but slashes, control characters and `<>:"|?*`.

## 0.20.0 (2026-10-10)
- Quick capture: a chat message starting with `t:` (or `task:`, `todo:`, `tâche:`) adds a task to the space's
  board, `n:` (or `note:`) saves a note in the space's folder or the Inbox, at once and without calling the
  model. `!1`..`!5` sets the priority; the first line is the title or the note's name. A **+** button in the
  top bar and a "Capture" shortcut of the installed app open the same capture as a dialog.
- Routines learn from 👍/👎: each line of a message sent by a routine (shown as cards) can be rated; the votes
  stay on the message, are listed (and removable) per routine on the Routines page, and are given to the
  routine's next runs. New assistant tool `routine_feedback` for feedback said in words.
- Morning briefing: 5 lines at most, most important first, one emoji per kind. Existing briefings are updated
  (what you added to them is kept).
- Weekly review, ready-made on the Routines page (Sunday 18:00 by default): done, slipped, the week ahead,
  waiting emails and 3 priorities; the full review is saved as a note in /Notes/Weekly reviews.
- Watch and draft: a ready-made routine that follows topics (sources, audience, format, daily/weekly/monthly)
  and has a background job write the draft of the next issue in /Drafts/<name> (default name "Fil IA").
  Several watches can be set up and edited.
- "Where is…?": the library search lists the folders and files whose **name** matches first (accents and case
  ignored), then the content matches. New assistant tool `kb_find`; folder links in the chat open the folder.

## 0.19.9 (2026-10-10)
- Library: moving a file (and choosing a folder for a new folder, a renamed folder or a space) shows the whole
  folder tree under the field, indented, filtered as you type, with the keyboard or a click. The old list
  was empty because it only kept the folders matching the current path. A path that does not exist yet
  is still accepted and created on save.

## 0.19.8 (2026-10-10)
- Jobs page: search (title, instructions, report), Active / Archived switch, and per finished job: the link
  to its report note (found by id, so it follows the note when it is moved; says so when it was deleted),
  *Archive* / *Unarchive*, *Delete* (the report note and the usage history stay) and *Schedule…*, which
  makes a routine that runs the job again once or on a repeat, without going through the model.
  *Archive finished* puts away every finished job of the view; finished jobs older than 30 days are
  archived on their own. New assistant tools `archive_job` and `schedule_job`; `list_jobs` can search and
  show archived jobs and gives the report links.

## 0.19.7 (2026-10-10)
- Jobs: the full report is saved as a note in the library when the job finishes, so nothing is lost when the
  chat relays it in short: in the Inbox ("Job - title - date"), in the folder the user named when asking
  (new `folder` option of `delegate`, kept by "run again" and "continue"), or next to the recording for a
  meeting summary. The assistant gives the link and can file it elsewhere.

## 0.19.6 (2026-10-10)
- Docker: updating from the admin page now also moves the admin page and its agent to the new version (they
  stayed on the image of the installation, so new admin features never showed). The agent replaces itself
  last; if the new one does not answer, the old one stays and the job says so.

## 0.19.5 (2026-10-10)
- Admin page, Updates: says whether the branch has a newer version than the one running (its number, date
  and last change) and lists the changelog entries in between; checked when the tab opens and with
  *Check now*. Only the branch's last commit is fetched (and its files only when it changed).
- FAQ (Audio and meetings): the transcription models available for Gemini and whisper.cpp, and which to pick.

## 0.19.4 (2026-10-10)
- Admin page: **Log** in each assistant's Actions menu shows the end of its log (errors, warnings and failed
  requests; every line on demand), without a terminal on the server. Reading it is in the audit trail.
- A file that cannot be read (transcription, image reading, PDF…) now writes why in the log.
- Transcription with Gemini: a whisper.cpp model name left in "Transcription model" is no longer sent to
  Gemini (it was rejected); the Gemini model is then chosen automatically.

## 0.19.3 (2026-10-10)
- Docker: updating from the admin page works with a private repository: put a read-only token in
  `GIT_TOKEN` in `deploy/docker/.env` and run `install-stack.sh` once; the agent sends it as a header when it
  clones (not in the address or the command line). Without it, the error now says what to do instead of
  "could not read Username".

## 0.19.2 (2026-10-10)
- Searching the conversation (the magnifier in the chat) and the Memory page: the messages with the words
  show at once, with a spinner while search by meaning completes the list; a new search cancels the
  previous one (late answers are dropped). Before, nothing showed until the slow part was done.
- Connectors: tools named like reads (`list_…`, `get_…`, `search_…`) run without asking for approval when the
  server does not say otherwise; the assistant then answers from the result directly.
- An approved action's result is kept whole in the conversation (up to 20 000 characters, JSON indented in a
  scrolling block), so the assistant can read all of it; before, it was cut at 600 characters.

## 0.19.1 (2026-10-10)
- Docker: faster updates. The dependencies (system packages, Chromium, LibreOffice, whisper.cpp,
  signal-cli…) are an image of their own, `talixio-base:<hash of deploy/docker/base.Dockerfile>`, built only
  when that file changes; the application image starts from it and only copies the code. Before, an update
  from the admin page used another builder than `install-stack.sh` (no shared cache) and pulled Debian
  again, so everything was often rebuilt. The admin page now builds from a copy of the branch, with the
  right version shown. `install-stack.sh --rebuild-base` rebuilds the dependencies on purpose.

## 0.19.0 (2026-10-10)
- A trash for the library: deleting a file or a folder moves it to the trash (bottom of the folder tree;
  a *Trash* button on phones) for 30 days. It leaves searches, the assistant and shared links meanwhile.
  *Restore* puts it back where it was (a folder comes back whole); *Empty the trash* deletes for good.
  The assistant can list and restore it too (`kb_trash`).

## 0.18.0 (2026-10-10)
- Install your own connector without an administrator: put the MCP server's folder as a .zip in the library
  (e.g. /Connecteurs), then *Install as a connector* on the file (or Settings → Connectors → *Install from
  the library…*). Talixio finds how to start it and the settings it reads (address, account, password),
  unpacks it in the assistant, installs its Node dependencies (builds it if needed), declares it and lists
  its tools. Reinstalling the same name updates it and keeps a password left empty.
- Connectors may give a working folder relative to the data folder: they keep working after a move.

## 0.17.0 (2026-10-10)
- Settings → Web search and memory: a choice for search by meaning. On this server (Ollama): very light
  (multilingual-e5-small, ≈ 0.3 GB), light (EmbeddingGemma, ≈ 0.7 GB) or best quality (Qwen3-Embedding,
  ≈ 1.5 GB); online: Gemini, OpenAI, Voyage; or off. Each says what it needs; a local model is downloaded
  when chosen; switching re-indexes in the background, with the progress shown.
- *Measure on this server*: the time of a search, of indexing a passage, and of comparing every vector.
- sqlite-vec (Docker image, and `install.sh`): SQLite compares the vectors in C, about 6 times faster than
  PHP (20 000 passages: 0.15 s instead of 0.95 s on a test machine). Without it, PHP still does it.
- Docker: Ollama is limited to half the processors (`OLLAMA_CPUS`); turned off in the admin page, it is
  stopped and its memory goes to the assistants. The admin page picks the shared model among the three and
  lists those downloaded.
- e5 models get their `query:` / `passage:` prefixes.

## 0.16.3 (2026-10-10)
- Library search in two passes: documents with the words show at once, then the search by meaning (the
  local model, slower) completes the list. A spinner says it is running; *Cancel* (or Esc) stops it and keeps
  what was found.
- One search at a time: opening another folder or starting another search stops the running one, and an
  answer that comes late is dropped. Results and the folder's list are never shown together any more (a slow
  search used to land on top of the folder opened meanwhile). *Close the search* goes back to the folder.

## 0.16.2 (2026-10-10)
- Admin page, *Update everyone*: the branch field shows the branch running now (or the one the stack was
  installed from) instead of always `main`. Running `install-stack.sh` again records the branch the clone is on.

## 0.16.1 (2026-10-10)
- Archiving a space asks for a second click: it was one click, next to *Delete*, and easy to hit by mistake.
- An archived space says so above its conversation, with *Restore*.
- Each space keeps a history (created, renamed, archived, restored, confidentiality or folder changed: when,
  and whether from the app or by the assistant), shown in its settings and in the log.
- The assistant can list the spaces (archived ones included), tell what happened to one, and restore one
  (`spaces` tool). The FAQ page on spaces explains archiving.

## 0.16.0 (2026-10-10)
- Sign in with Claude: Settings → AI model (or the card in the conversation) runs Claude Code's own sign-in
  for a Pro/Max plan from the web app: open Claude's page, paste the code back, done. No terminal needed.
- No model set up: the conversation says so and how to fix it (a card with *Sign in with Claude* and
  *Use an API key*), instead of an API error.
- Documents found again after the data folder moves (install.sh → Docker, a transfer): their paths are
  updated at start. A migrated library was listed but its files could not be opened.
- Library: the folder tree folds and unfolds (remembered per device; the current folder's path stays open).
- Docker image: signal-cli falls back to its Java build when the native one cannot run on the processor
  (virtual machines with an older processor model); the build no longer fails on it.
- Background actions (admin page jobs, Claude sign-in) are fully detached from the web server.

## 0.15.1 (2026-10-10)
- Admin page: a Server panel with memory, processors (load, model) and disk (images, data, build cache), whether
  the server is well sized for the people on it (limits promised against the machine, load, swap, free disk) and
  how many more people fit; the shared services (Caddy, Ollama, agent, admin page): answering or not, in how long,
  restarts, memory. Each person shows whether their assistant answers, its last check time, restarts and
  out-of-memory stops.

## 0.15.0 (2026-10-10)
- FAQ in the library (/FAQ, read-only, in French): using the assistant, privacy, installing and updating,
  administration, and one page per version (release notes). Kept up to date with each version and indexed:
  ask the assistant about itself and it answers from these pages, citing them.
- Moving an assistant to another server, whole (conversations, memory, skills, library, tasks, settings and
  keys, password): Settings → Move to another server makes a transfer code; on the new server, admin page →
  From another server (or `talixio transfer-pull`). Test copies stay paused (no channels, no routines) and
  can be repeated; the final one pauses the old server and points it to the new address.

## 0.14.1 (2026-10-10)
- Moving an installation into the Docker stack: the settings of `/etc/talixio/talixio.env` were not imported
  (the file is readable by root only).

## 0.14.0 (2026-10-10)
- The Docker image includes whisper.cpp (transcription on the server, the model shared by every assistant
  in one volume) and signal-cli (Signal channel). Moving an install made with `--with-whisper` reuses its model.
- Local transcription uses only the processors the container is given, and says when the memory is too small.

## 0.13.1 (2026-10-10)
- Docker stack behind a reverse proxy you already have (`install-stack.sh --behind-proxy 8080`): plain HTTP on
  one port, HTTPS stays on your proxy.

## 0.13.0 (2026-10-10)
- Privacy: a page showing where your data goes (worked out from your settings), what each service may do with
  it and how to fix it; a journal of every request to the outside (never the content), CSV export, and a record
  of processing (GDPR) to start from.
- A confidentiality level per space: Internal, Confidential (only a business-terms model reads the content, the
  web needs your approval each time, local transcription and indexing, silent notifications, protected links),
  Secret (nothing leaves the server). Enforced on every outside request.
- Under each answer: where it went, which documents were given to the model, what stayed here or was blocked;
  live while it answers.
- Settings: "My Gemini key is on a paid plan", "Notifications without content".

## 0.12.1 (2026-10-10)
- Fix: an installed app stuck on an older version (frozen in French by the 0.11 translation loop) now picks up
  the fixed scripts as soon as the server is updated: their address changes with each version.

## 0.12.0 (2026-10-10)
- Local transcription with whisper.cpp (`sudo ./install.sh --with-whisper`, then Settings → Audio → Transcription →
  Local): voice notes and meetings are transcribed on your server, nothing is sent out. Slower, no speaker names.
- Gemini transcription no longer pays for thinking tokens.

## 0.11.2 (2026-10-10)
- Fix: in French, the page could freeze when switching spaces (the message field's hint was translated again and
  again). The interface never translates its own translations any more.

## 0.11.1 (2026-10-10)
- Fix: after an update, the installed app could show the new page with the previous version's scripts until
  "Reload" was pressed, so new buttons (Share) did nothing. A page now always gets the scripts of its own version.

## 0.11.0 (2026-10-10)
- Share library documents with people outside: a link to a file or a folder (with its subfolders), for a
  set time or without end, optional password, view only or download, a message for them. Library →
  Share / Shares: copy, email, extend, revoke, and who opened what. You are told the first time a link is
  opened. The assistant can make links too (`share_create`), always with your approval.

## 0.10.0 (2026-10-10)
- Interface in French (Settings → Assistant → Interface language; automatic = the browser's).
- Character and values learned by itself from the history, a character per space (Memory page).
- Jobs: cost cap and effort per job, warned at 80%, continue a job after its cap.
- Connectors: sign in to remote MCP servers with OAuth.
- Several people on one server: Docker stack with an admin page; the app can run under a prefix.
- Tasks: a board per space (codes, priorities, workload, dependencies, overall order), calendar view, reminders.
- Spotify and phone buttons; mail to handle, people, morning briefing.
- Library: knowledge base with folders, real previews, citations with pages, filing of the inbox.
- Spaces, sandboxed shell, Google Calendar, chat comforts, compaction with progressive forgetting,
  two-step sign-in, installable app (PWA), local embeddings with Ollama.

## 0.9 (2026-10-09)
- Full configuration from the web app, self-update from the git repository.

## 0.8 and before (2026-10-08)
- Skills and nightly backups (0.8), headless browser (0.7), approvals, calendar and mailbox (0.6), live answers,
  attachments, voice notes and meeting summaries (0.5), email, web push and Signal (0.4), memory search, model
  tiers, budgets and sub-agents (0.3), web app, scheduler and install.sh (0.2).
