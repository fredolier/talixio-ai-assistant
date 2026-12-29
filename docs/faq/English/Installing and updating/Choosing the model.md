# Choosing the model (the "brain")

## The simplest way: sign in with Claude
With a Claude Pro or Max subscription: Settings → *Model and budget* → **Sign in with Claude**
(or the button shown in the chat while no model is set).
1. Open the Claude sign-in page and accept.
2. Claude shows a code: copy it, paste it into Talixio, then *Connect*.
This is the official Claude Code sign-in (installed on the server, and included in the Docker image);
Talixio never sees your password. The token you get is valid for one year.

Usage counts against your subscription limits. Anthropic's terms for using a subscription
through tools like this one changed several times in 2026: check them.
For professional use, an **API key** (billed per use, under a business contract) is still the safest option.

## The other options
Settings → *Model and budget* → *Providers* (or a model set in the main settings):

| Option | Setting |
|---|---|
| Claude API | provider `anthropic`, key `ANTHROPIC_API_KEY` |
| Claude Pro/Max subscription | `--with-claude-code`, then `claude setup-token`; provider `claude-code` |
| Gemini API | provider `gemini`, key `GEMINI_API_KEY` (https://aistudio.google.com/apikey) |
| OpenAI | provider `openai`, key `OPENAI_API_KEY` |
| European provider (OVHcloud, Mistral, Scaleway, Infomaniak, AKI.IO) | connect it on its *Providers* card (see *Staying in Europe*); provider `sovereign` |
| Local model (Ollama…) | provider `openai`, address `http://localhost:11434/v1`, model name |

## A different provider per space (AI accounts)
Settings → *Model and budget* → *Providers*: connecting a provider on its card creates an AI account (a name, a provider and its key or token);
*+ Add a custom provider* opens the full account form for the less common ones.
Then pick the account in the space's settings (*AI account*); for General, in the space menu.
Spaces without an account use the main settings.

- **Two Claude subscriptions** (e.g. "Pro" and "Provite"): on a computer signed in to each subscription, run
  `claude setup-token` and paste the token into an account of type *Claude subscription*.
- **Several European providers**: one account per provider (Mistral for one client, OVHcloud for another…).
  A space on a European account may hold *confidential* conversations even when the main model is a subscription.
- Each account has its own limits on the provider's side, so the load is shared between them.
- *Test* checks the account before saving. Keys and tokens never leave the server; leave the field empty to keep the saved one.
- Transcription, image reading and search by meaning are chosen from the Models table (see below); an account's own models only serve the three chat tiers.
- Deleting an account puts its spaces back on the main settings.

## The Model and budget page
Settings → *Model and budget* has three tabs.

- **Models**: a catalogue of every provider and model, sortable and filterable (search, type, provider, trust level,
  availability). Each row shows its **rank** (1 basic → 10 top of the range), its **price** (in / out per million
  tokens, per minute for voice, per image for image models; a « ~ » means an estimate), its **type** (LLM, vision,
  voice, text → image, **embedding**) and its **trust level** from 1 (consumer) to 5 (sovereign, GDPR); *loc* is a
  model on your own machine.
- **Providers**: one card per provider with its status, country, billing and trust. **Connect** on the card, paste the
  key right there (the *Create an account* link opens the provider's sign-up), and its models appear in the Models
  tab at once. Local, DeepSeek, Hugging Face and ElevenLabs use the *+ Add a custom provider* card.
- **Budget**: the limits (see below) and what was spent this month.

### Each usage on its own model
The cards above the table show what each usage currently uses: **fast**, **standard**, **deep**, **voice**, **images** and
**embeddings**. The small **F / S / A / V / I / E** buttons on a row send that usage to that model, so quick work can run on a small European model while
hard reasoning goes to a flagship, each on a different provider. The *Routing* selector switches between the **global
default** and a **per-space override** (overridden usages are marked; reset returns to the global default). With nothing
set, everything behaves as before.

### Voice, images and embeddings
Three more jobs are chosen from the same table; **click their card** to filter the table and see what is left to set:
- **Voice** (button **V**): transcription of recordings, meetings and dictation, at a European provider (Whisper, Voxtral),
  OpenAI or Gemini, or **Whisper (local)** on this server, where the audio never leaves it. A model from a provider that
  cannot transcribe is not offered. The card keeps the meeting settings: the summary tier, and the length from which a
  recording counts as a meeting.
- **Images** (**I**): reading photos and scanned PDFs so the library can search them. Any model that can read an image
  will do; until you choose one, the fast model does it. The on/off switch stays in Settings → Library.
- **Embeddings** (**E**): search by meaning. All spaces share one index, so this one is only set in the *global default*.
  Changing it re-indexes the memory in the background, and a local model is downloaded if it is missing. The card keeps
  the vector size, the index status and *Measure on this server*; a Voyage key stays in Settings.

### The catalogue keeps itself up to date
Once a week, and when you press **Refresh now**, the assistant asks each connected provider for its model list and adds
the ones the catalogue does not know yet (marked as estimates until a price and rank are confirmed). The header
only shows an update date once a refresh has really run; before that it reads « Base catalogue ».

### The Europe lock
The **Europe lock (GDPR)** toggle is in the Models tab (see *Staying in Europe*). It hides non-compliant models and
providers and makes Privacy refuse any non-European AI or search service.

### AKI.IO
When your AKI.IO key lists models tagged **TL5**, the fast/standard/deep picks are drawn only from those, so the
assistant is processed in Germany with no extra step. Choosing a non-TL5 model by hand opts out.
Among them the newest **DeepSeek V4.1 Flash** does the everyday and the hard work, and **Kolibri** the housekeeping.

### Mistral
On Mistral, **Small** does the housekeeping, **Mistral 5 Flash** the everyday work and **Large** (Large 4) the hard
turns. Large costs about a third of Medium 3.5, which Mistral is retiring.

### When a provider stops a model
Providers retire models on a set day. From 30 days before that day, the assistant asks you what should replace a model you chose, with
a suggestion, and its automatic picks skip that model. Known so far: on AKI.IO, the TL5 versions of DeepSeek V4.1 Flash 1017, GPT-OSS 120B, Mistral Small 4 and
Qwen 3.8 27B stop on 7 January 2027 and GLM 5.3 on 15 January 2027; on Mistral, Medium 3.5 stops on 30 April 2027.

That list is written in the program, so it only changes with an update. **With a model inventory** (Talixio Cloud Inventory,
since 1.263.0) the assistant learns of each stop by itself. Set its address and a read-only key in Settings → Model and
budget → *Models that stop*. Once a day the assistant sends the names and prices of its models and which ones you use, with a
number drawn at random that tells apart the assistants of one server and says nothing of you, and reads the
current prices, the end dates and what replaces each model. Then, for a model you use:

- **an equivalent exists** (same provider, same region, same abilities, a close price): it is replaced two weeks before the
  end, and you are told. Set *When a model in use stops* to *always ask me* if you would rather decide each time;
- **nothing is equivalent**: you are asked, with a suggestion, from 30 days before the end. If you have not answered the day
  after the model stopped, the suggestion is used only if it stays with the same provider, in the same region, and costs at most
  a quarter more. Otherwise nothing is changed: you get an alert, and what uses that model fails until you choose.

The top of the Models tab lists these models. There you can take another of the proposed models, or go back to the old one while
it still answers. An embedding model is never replaced by itself, because the library would have to be indexed again. On AKI.IO only
models processed in Germany are proposed. If the inventory cannot be reached, its last answer stays in use.

On a server with several people, the administrator sets the inventory once for everybody (since 1.320.0): administration page →
Settings → *Models that stop*. The address and the key are then shown in each person's Settings as set by the administrator, and
cannot be changed there. If the inventory's name does not answer from the server, because both are behind the same public
address, the administrator adds its private address. When talixio-debian manages the server, it sets all this by itself (since
1.322.0).

Since 1.275.0 the assistant also tells the inventory which public libraries it is made of (their names and versions, nothing of
yours). The inventory's page *À mettre à jour* then shows those with a known security flaw, and the version that fixes each. You
have nothing to do: the fix comes with an update of the assistant.

Reasoning models such as **gpt-oss** sometimes finish their work without a word: what they meant to say stays in their
reasoning. The assistant then asks them once for the answer. If they still say nothing, the reply lists the actions run
(« Done, without a word from the model. Actions run: … »): check the result, for example the routine it changed.
A model that answers nothing at all, without any action (seen with mistral4-119b), is asked once more (since 1.63.1);
« (no response) » only shows if that is empty too. Since 1.64.0 that second try goes to **another model** when one of
your tiers runs on one (the stronger tiers first, « Asking another model… »), and the same happens when the call fails
(an error from the provider, a timeout) before anything was done. When actions had already run, nothing is asked again,
since they would run twice: the reply names them, so you can check them.
Each of these problems is listed in **Activity and costs → Model problems**: when, which model, what went wrong (the
provider's error, or why the answer was empty) and what Talixio did. If the same model keeps showing up there, choose
another one for that tier.

## Tiers and budget
- Three tiers: **fast** (summaries, checks), **standard** (conversation), **deep** (hard reasoning).
- **Budget**: daily and monthly limits in dollars. Above 80%, it switches to the fast tier;
  at 100%, it stops calling any model.
- A model call refused because the provider is overloaded or limits the rate (or a network hiccup) is tried
  again twice, after the wait the provider asks for, as long as nothing of the answer has been shown yet.
  A background job still running after 2 hours (Settings → Budget, *Longest a background job may run*) is stopped.
- The costs shown are estimates based on public prices. Once a month the assistant asks what your provider
  really billed (or enter it under Activity → the line below the meters): the budget is then corrected
  by the ratio between the real bills and the estimates, over the last three bills.
- **Real costs (Anthropic, OpenAI)**: with an **Admin key** (not a regular API key: Anthropic Console → Settings →
  Admin keys, `sk-ant-admin…`; OpenAI → Organization → Admin keys), the assistant reads what the provider really
  billed, every 6 hours. Put it in Settings → Model and budget → Budget for the main settings, or under *Real costs* in an AI
  account. Add a workspace id (Anthropic) or project id (OpenAI) to count only that part of the organization.
  Past days then use the real figures, today's estimate is corrected from the last 30 days, and no bill is asked for.
  Activity shows what each source billed this month (*Sync now* reads it again). The Admin key only reads costs,
  stays on the server and is never given to Claude Code or tools. Mistral and Gemini have no such API: they keep the
  estimates and the bills you enter.
- **Quotas** (1.130.0, Activity → Quotas): what each provider cost this month, split by call type: *conversation*
  (what you type), *voice* (what you ask Talia aloud) and *background* (routines, jobs, the heartbeat, indexing,
  transcription). Give a provider a monthly limit (*Add a limit for*), and the background work one for all providers.
  At 80 % and 100 % a notice warns you, once each month; at 100 % background work on it stops until the 1st, while
  what you ask still goes (only the budget above stops everything). The Claude plan is counted in its own unit, the
  share of its week (the status line of your Claude Code sessions sends it): *Objectives' share* is the part
  objectives may use; past it they wait for the week's reset, and the rest stays yours. Ask « combien me reste-t-il ? »:
  the assistant reads the register.
- With free Gemini, Google may use your data and the limits are low: turn on billing.
