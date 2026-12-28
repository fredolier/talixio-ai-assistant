<?php
declare(strict_types=1);
namespace Talixio;

/**
 * Settings editable in the web app. Values saved there go to data/settings.json and override
 * /etc/talixio/talixio.env (which keeps the defaults). They are applied to the process environment,
 * so child processes (jobs, Claude Code, signal-cli...) see them too.
 */
final class Settings
{
    /** group => [title, intro, fields: [key, label, type, help, options]] ; types: text number secret bool select multi list url */
    public static function schema(): array
    {
        return [
            'assistant' => ['Assistant', '', [
                ['TALIXIO_NAME', 'Name', 'text', 'Your assistant\'s name.'],
                ['TALIXIO_LANG', 'Interface language', 'select', 'Automatic: the language of your browser. The assistant always answers in the language you write in.', ['auto' => 'Automatic', 'en' => 'English', 'fr' => 'Français']],
                ['TALIXIO_TIMEZONE', 'Time zone', 'text', 'e.g. Europe/Paris. Used for reminders and the calendar.'],
                ['TALIXIO_PUBLIC_URL', 'Public address', 'url', 'For links you share with people outside, e.g. https://assistant.example.com/fred. Empty: the address you open the app with.'],
                ['TALIXIO_HISTORY_MESSAGES', 'Recent messages kept word for word (max)', 'number', 'Older ones are compacted into summaries (weeks and months get shorter over time) and stay searchable.'],
                ['TALIXIO_HISTORY_TOKENS', 'Size of the recent messages (tokens)', 'number', 'Long messages (pasted documents…) are shortened or left to memory search beyond this. Fewer tokens = cheaper answers.'],
            ]],
            // 1.244.0: chosen from the card « Your profession » (Trade); kept as settings so that the server can choose them too. The card of these two is never shown.
            'trade' => ['Your profession', 'What shows, the settings the assistant starts from and the words it uses.', [
                ['TALIXIO_TRADE', 'Profession', 'select', 'Sets which features show, the starting settings and the words. None: everything, as usual.', Trade::choices()],
                ['TALIXIO_FEATURES_OFF', 'Features out of sight', 'multi', 'Out of sight only: nothing is stopped or deleted. Empty: those of the profession.', Trade::featureNames()],
            ]],
            // 1.247.0: the look, one theme per customer (Theme). Its own card in Essentials.
            'theme' => ['Look', 'The colours, letters and logo of this assistant.', [
                ['TALIXIO_THEME', 'Theme', 'select', 'The look the app starts from.', Theme::choices()],
                ['TALIXIO_THEME_COLOR', 'Main colour', 'text', 'e.g. #1f3a5f. Darkened if white text could not be read on it. Empty: the theme\'s.'],
                ['TALIXIO_THEME_LOGO', 'Logo', 'text', 'A PNG, JPEG, WebP or SVG picture of 64 KB at most, as a data: address. Empty: the app\'s.'],
                ['TALIXIO_THEME_ORG', 'Name of your organisation', 'text', 'Shown at the top of the menu and on the sign-in page. Empty: the assistant\'s name.'],
            ]],
            'brain' => ['AI model', 'The assistant\'s brain. "Check configuration" makes one test call per tier.', [
                ['TALIXIO_PROVIDER', 'Provider', 'select', 'claude-code uses your Claude Pro/Max plan (installed with --with-claude-code).', ['anthropic' => 'Claude (API)', 'claude-code' => 'Claude Code (Pro/Max plan)', 'gemini' => 'Gemini (API)', 'openai' => 'OpenAI or compatible server (Ollama…)', 'sovereign' => 'European provider (OVHcloud, Mistral…)', 'echo' => 'Echo (test, no model)']],
                ['TALIXIO_SOVEREIGN', 'European provider', 'select', 'Hosted in Europe, under the GDPR. One key also does transcription and memory search.', ['ovhcloud' => 'OVHcloud AI Endpoints (France)', 'mistral' => 'Mistral AI (France)', 'scaleway' => 'Scaleway (France)', 'infomaniak' => 'Infomaniak (Switzerland)', 'aki' => 'AKI.IO (Germany)']],
                ['TALIXIO_SOVEREIGN_KEY', 'European provider API key', 'secret', 'See "Europe only" above for where to get one.'],
                ['TALIXIO_SOVEREIGN_URL', 'European provider address', 'url', 'Empty = the provider\'s usual address. Infomaniak: the address from your AI Tools dashboard.'],
                ['TALIXIO_SOVEREIGN_ONLY', 'Europe only', 'bool', 'Never send anything to an AI or search service outside Europe: what has no European option is turned off.'],
                ['TALIXIO_EU_LOCK_MODE', 'Europe lock: unknown addresses', 'select', 'With Europe only on, a model, search, transcription or forecast address that is not known to be in Europe (a European provider, your SearXNG, this server or its network, an address listed below): Refuse (the default) blocks it, and the Europe card lists your own such addresses; Observe lets it through and notes it on the Privacy page.', ['enforce' => 'Refuse', 'observe' => 'Observe (note them)']],
                ['TALIXIO_EU_LOCK_HOSTS', 'Europe lock: allowed addresses', 'sites', 'Addresses you know are in Europe, e.g. your own model server. Subdomains included. "Allow this host" on the Privacy page adds one here.'],
                ['TALIXIO_MISTRAL_BATCH', 'Mistral: background work at half price', 'bool', 'Summaries and the assistant\'s reflection go through Mistral\'s batch API: half the price, answers within a few hours.'],
                ['ANTHROPIC_API_KEY', 'Claude API key', 'secret', 'console.anthropic.com'],
                ['CLAUDE_CODE_OAUTH_TOKEN', 'Claude Code token', 'secret', 'From "claude setup-token" (see the README).'],
                ['GEMINI_API_KEY', 'Gemini API key', 'secret', 'aistudio.google.com/apikey. Also used for transcription, memory search and web search.'],
                ['TALIXIO_GEMINI_PAID', 'My Gemini key is on a paid plan', 'bool', 'With billing set up in Google AI Studio, what you send is not used to train Google\'s models. The free tier may be: the Privacy page counts it as personal use.'],
                ['OPENAI_API_KEY', 'OpenAI API key', 'secret', ''],
                ['OPENAI_BASE_URL', 'OpenAI-compatible server address', 'url', 'For Ollama, vLLM, OpenRouter… Empty = OpenAI.'],
                ['TALIXIO_MODEL_FAST', 'Fast model', 'text', 'Empty = chosen automatically. Background work, summaries, simple lookups.'],
                ['TALIXIO_MODEL', 'Standard model', 'text', 'Empty = chosen automatically. Conversation.'],
                ['TALIXIO_MODEL_DEEP', 'Deep model', 'text', 'Empty = chosen automatically. Messages starting with /deep and hard reasoning.'],
                ['TALIXIO_ESCALATE', 'Stronger model when needed', 'select', 'A message about routines and reminders, a retry, or a turn after a failed tool goes to the Deep model instead of the Standard one. Automatic: on with the European providers, whose Standard model is a small one.', ['auto' => 'Automatic', 'on' => 'Always', 'off' => 'Never']],
                ['TALIXIO_TOOLS', 'Tools sent to the model', 'select', 'Each tool description costs tokens at every step. Focused: only the tools a message seems to need (the model can ask for more). Automatic: focused with the European and OpenAI-compatible providers, all with Claude and Gemini (their prompt cache makes them cheap).', ['auto' => 'Automatic', 'focused' => 'Focused', 'all' => 'All']],
                ['TALIXIO_DEEP_THINKING_TOKENS', 'Claude extended thinking (tokens)', 'number', 'Deep tier only. 0 = off.'],
                ['TALIXIO_DEEP_REASONING_EFFORT', 'Reasoning effort (deep tier)', 'select', 'How hard the deep model thinks. Claude: adaptive thinking at this level (the thinking tokens above apply to Claude 4.5 and older only). OpenAI/Gemini get low/medium/high.', self::EFFORT_CHOICES],
            ]],
            'budget' => ['Budget', 'Estimated from list prices. 0 = no limit. At 80%: fast model and no sub-agents; at 100%: no more model calls.', [
                ['TALIXIO_BUDGET_DAILY_USD', 'Daily budget ($)', 'number', 'Set 0 with the Claude Code plan (already paid for).'],
                ['TALIXIO_BUDGET_MONTHLY_USD', 'Monthly budget ($)', 'number', ''],
                ['TALIXIO_EUR_USD', 'Euro to dollar rate', 'number', 'To compare a bill in euros (Mistral bills in euros) with the estimates in dollars.'],
                ['TALIXIO_MAX_PARALLEL_JOBS', 'Sub-agents in parallel', 'number', ''],
                ['TALIXIO_TOOL_LOG_DAYS', 'Keep the log of the assistant\'s actions (days)', 'number', 'What the assistant did in the conversation (tools used, their results), shown in Activity. Older entries are removed. 0 = keep everything.'],
                // own-d (owner's decision 2026-12-07): each family's retention is a setting (Store::KEEP_DAYS, Config::KEEP_DAYS_KEYS)
                ['TALIXIO_AGENT_MESSAGES_DAYS', 'Keep messages between agents (days)', 'number', 'Messages between your agents and those sent to other assistants, once delivered. Older ones are removed. 0 = keep everything.'],
                ['TALIXIO_FED_QUESTIONS_DAYS', 'Keep questions from other assistants (days)', 'number', 'The questions other assistants asked yours, once answered or failed. Older ones are removed. 0 = keep everything.'],
                ['TALIXIO_FED_INBOX_DAYS', 'Keep what other assistants sent (days)', 'number', 'Messages and answers received from other assistants. Older ones are removed. 0 = keep everything.'],
                ['TALIXIO_MIND_DAYS', 'Keep observations and decision journals (days)', 'number', 'What the assistant noticed (once processed), its decision journal and the runs of the roles in Agents. Older ones are removed. 0 = keep everything.'],
                ['TALIXIO_USAGE_DETAIL_DAYS', 'Keep each cost line (days)', 'number', 'After this, the costs are added up per day, model and kind: the totals stay. 0 = keep every line.'],
                ['TALIXIO_JOB_MAX_MINUTES', 'Longest a background job may run (minutes)', 'number', 'A job still running after this is stopped and marked as failed. 0 = no limit.'],
                ['TALIXIO_JOB_MAX_USD', 'Cap per background job ($)', 'number', 'Default for each job. A job that reaches it is stopped (it is warned at 80% to write its report). 0 = no cap.'],
                ['TALIXIO_JOB_MAX_USD_LIMIT', 'Highest cap for one job ($)', 'number', 'When you ask for a bigger job ("budget 5 $"), the assistant may raise its cap up to this.'],
                ['TALIXIO_JOB_EFFORT', 'Effort of background jobs', 'select', 'Default; can be chosen per job. Higher: deeper thinking and more steps (low 15, medium 30, high 60, xhigh 100, max 200), so longer and more expensive.', ['low' => 'low', 'medium' => 'medium', 'high' => 'high', 'xhigh' => 'very high', 'max' => 'max']],
                ['TALIXIO_PRICES', 'Custom prices', 'text', 'pattern=input/output per million tokens, e.g. sonnet=3/15,gemini-3.8-flash=0.75/3.75'],
                ['ANTHROPIC_ADMIN_KEY', 'Anthropic Admin key (real costs)', 'secret', 'Optional. An Admin key (sk-ant-admin…, from the Console, Settings → Admin keys) lets Talixio read what Anthropic really billed each day, instead of estimating. It is never used for the model.'],
                ['ANTHROPIC_WORKSPACE_ID', 'Anthropic workspace', 'text', 'Optional: only count this workspace (wrkspc_…). Empty = the whole organization.'],
                ['OPENAI_ADMIN_KEY', 'OpenAI Admin key (real costs)', 'secret', 'Optional. An Admin key (platform.openai.com, Organization → Admin keys) lets Talixio read what OpenAI really billed each day.'],
                ['OPENAI_PROJECT_ID', 'OpenAI project', 'text', 'Optional: only count this project (proj_…). Empty = the whole organization.'],
            ]],
            'notify' => ['Notifications', 'Where the assistant reaches you (reminders, briefings, job results, approvals).', [
                ['TALIXIO_NOTIFY', 'Channels used', 'multi', 'Only configured channels are used.', ['webpush' => 'App notifications', 'email' => 'Email', 'signal' => 'Signal', 'telegram' => 'Telegram', 'ntfy' => 'ntfy']],
                ['TALIXIO_NOTIFY_ROUTES', 'Channels per kind of notification', 'routes', 'Among the channels used above. The app\'s bell keeps every notification.', ['types' => Notifier::TYPES, 'channels' => ['webpush' => 'App notifications', 'email' => 'Email', 'signal' => 'Signal', 'telegram' => 'Telegram', 'ntfy' => 'ntfy']]],
                ['TALIXIO_NOTIFY_NIGHT', 'Silent at night', 'text', 'From one hour to another, e.g. 23-8. What comes meanwhile rings in the morning, in one message. Security and your reminders still ring. off = never silent.'],
                ['TALIXIO_NOTIFY_GROUP', 'Group what your agents have done (minutes)', 'number', 'What needs you rings at once; what is only done waits this long, to come in one message. 0 = each at once.'],
                ['TALIXIO_NOTIFY_NEUTRAL', 'Notifications without content', 'bool', 'Only "New message in General": the content stays in the app. Always so for Confidential and Secret spaces.'],
                ['TALIXIO_MORNING_AT', 'Morning point of your agents', 'text', 'At this time (e.g. 08:00), one notification: what waits for you, and what your agents did alone since the evening. It opens Projects, where you answer on the spot. Nothing to say: nothing sent. off = never. No model is used.'],
                ['TALIXIO_LOOSE_ENDS_AT', 'Daily point on what is left hanging', 'text', 'At this time (e.g. 09:00), a notification lists what newly hangs: objectives without news, emails to answer, tasks past their date, your gestures, requests, the agent team\'s open missions. Said once, again after a week. Empty = off. No model call.'],
                ['TALIXIO_HEARTBEAT_MINUTES', 'Periodic check (minutes)', 'number', 'Reads the HEARTBEAT.md checklist and tells you if something needs attention. 0 = off. Each check is a model call.'],
                ['TALIXIO_NTFY_URL', 'ntfy address', 'secret', 'https://ntfy.sh/<long-random-topic>'],
                ['TALIXIO_NTFY_TOKEN', 'ntfy token', 'secret', 'Only for a protected ntfy server.'],
                ['TALIXIO_VAPID_SUBJECT', 'Contact for app notifications', 'text', 'mailto:you@example.com'],
            ]],
            'email' => ['Assistant\'s email', 'The assistant\'s own mailbox (e.g. assistant@talixio.com): notifications by email, and chat by email when IMAP is filled in. OVH MX Plan: ssl0.ovh.net, SMTP 465, IMAP 993.', [
                ['TALIXIO_SMTP_HOST', 'SMTP server', 'text', ''],
                ['TALIXIO_SMTP_PORT', 'SMTP port', 'number', '465 (TLS) or 587 (STARTTLS)'],
                ['TALIXIO_SMTP_SECURITY', 'SMTP security', 'select', '', ['auto' => 'auto', 'tls' => 'TLS', 'starttls' => 'STARTTLS', 'none' => 'none (local relay)']],
                ['TALIXIO_SMTP_AUTH', 'Sign-in', 'select', 'Outlook / Microsoft 365 (smtp.office365.com, outlook.office365.com) no longer takes passwords: choose Microsoft, save, then press "Connect with Microsoft". Uses the app set up under Calendar.', ['password' => 'Password', 'microsoft' => 'Microsoft 365 account (OAuth)']],
                ['TALIXIO_SMTP_USER', 'Username', 'text', ''],
                ['TALIXIO_SMTP_PASSWORD', 'Password', 'secret', ''],
                ['TALIXIO_EMAIL_FROM', 'Sender', 'text', 'Talixio <assistant@talixio.com>'],
                ['TALIXIO_EMAIL_TO', 'Your address (notifications)', 'text', ''],
                ['TALIXIO_IMAP_HOST', 'IMAP server (chat by email)', 'text', 'Empty = notifications only.'],
                ['TALIXIO_IMAP_PORT', 'IMAP port', 'number', ''],
                ['TALIXIO_IMAP_USER', 'IMAP username', 'text', 'Empty = SMTP username.'],
                ['TALIXIO_IMAP_PASSWORD', 'IMAP password', 'secret', 'Empty = SMTP password.'],
                ['TALIXIO_EMAIL_ALLOWED', 'Allowed senders', 'list', 'The only addresses it answers. Empty = your address.'],
                ['TALIXIO_EMAIL_REQUIRE_AUTH', 'Require a verified sender (SPF/DKIM)', 'bool', 'Ignores email with a forged sender. Untick only if your emails get no answer.'],
                ['TALIXIO_EMAIL_AUTHSERV_ID', 'Name of your mail server in Authentication-Results', 'text', 'Needed to answer emails when a verified sender is required: the first word your mail server writes in the Authentication-Results line of a received email (e.g. mx.example.com). Not needed for Gmail and Microsoft 365. If emails get no answer, Channels shows the name the last one gave.'],
            ]],
            'mailbox' => ['Your mailbox', 'Your own mailbox (e.g. first.last@example.com): reads without marking as read, writes drafts, sends only after your approval.', [
                ['TALIXIO_MAILBOX_IMAP_HOST', 'IMAP server', 'text', 'OVH: ssl0.ovh.net, Gmail: imap.gmail.com. Empty = off.'],
                ['TALIXIO_MAILBOX_IMAP_PORT', 'IMAP port', 'number', ''],
                ['TALIXIO_MAILBOX_SMTP_HOST', 'SMTP server', 'text', 'Empty = same server as IMAP (Gmail: smtp.gmail.com).'],
                ['TALIXIO_MAILBOX_SMTP_PORT', 'SMTP port', 'number', ''],
                ['TALIXIO_MAILBOX_AUTH', 'Sign-in', 'select', 'Outlook / Microsoft 365: choose Microsoft, save, then press "Connect with Microsoft". Uses the app set up under Calendar.', ['password' => 'Password', 'microsoft' => 'Microsoft 365 account (OAuth)']],
                ['TALIXIO_MAILBOX_USER', 'Username', 'text', 'Your full address.'],
                ['TALIXIO_MAILBOX_PASSWORD', 'Password', 'secret', 'Gmail: an app password (myaccount.google.com/apppasswords), not your Google password.'],
                ['TALIXIO_MAILBOX_FROM', 'Your name and address', 'text', 'Camille Martin <camille.martin@example.com>'],
                ['TALIXIO_MAIL_TRIAGE', 'Sort new emails', 'bool', 'Every 15 minutes: to answer / to do / to read / low priority (Mail page, morning briefing). Learns from your corrections; the fast model only when unsure.'],
                ['TALIXIO_MAIL_DAYS', 'Keep sorted emails (days)', 'number', 'What the sorting keeps of each email (sender, subject, the start of the text, its label and summary). Older ones are removed; the emails stay in your mailbox. 0 = keep everything.'],
            ]],
            'calendar' => ['Calendar', 'Google Calendar or Outlook: follow the steps, fill in your app\'s ID and secret in the fields below, save, then press "Connect". Other calendars: iCal links to read, CalDAV to add events. Events are always added after your approval.', [
                ['TALIXIO_GOOGLE_CLIENT_ID', 'Google OAuth client ID', 'text', 'From console.cloud.google.com → APIs & Services → Credentials (type "Web application").'],
                ['TALIXIO_GOOGLE_CLIENT_SECRET', 'Google OAuth client secret', 'secret', ''],
                ['TALIXIO_MICROSOFT_CLIENT_ID', 'Microsoft application (client) ID', 'text', 'Outlook / Microsoft 365: from entra.microsoft.com → App registrations → your app → Overview.'],
                ['TALIXIO_MICROSOFT_CLIENT_SECRET', 'Microsoft client secret', 'secret', 'Certificates & secrets → New client secret: paste its Value (not its ID). It expires: make a new one in time.'],
                ['TALIXIO_MICROSOFT_TENANT', 'Microsoft directory', 'text', 'Leave "common" unless your app accepts only your organisation (then its Directory (tenant) ID).'],
                ['TALIXIO_CALENDAR_ICS', 'iCal links', 'secret', 'Several links separated by commas. These links give access to your calendar: keep them secret.'],
                ['TALIXIO_CALDAV_URL', 'CalDAV calendar address', 'url', 'Nextcloud, Fastmail, iCloud…'],
                ['TALIXIO_CALDAV_USER', 'CalDAV username', 'text', ''],
                ['TALIXIO_CALDAV_PASSWORD', 'CalDAV password', 'secret', ''],
            ]],
            'spotify' => ['Spotify', 'Play music on your phone or speakers from the chat (Spotify Premium needed). Create your Spotify app with the steps below, then press "Connect Spotify".', [
                ['TALIXIO_SPOTIFY_CLIENT_ID', 'Spotify client ID', 'text', 'From developer.spotify.com → Dashboard → your app → Settings.'],
                ['TALIXIO_SPOTIFY_CLIENT_SECRET', 'Spotify client secret', 'secret', ''],
                ['TALIXIO_SPOTIFY_DEVICE', 'Usual device', 'text', 'Where to play when nothing is playing, e.g. "Galaxy S25 Ultra". Empty = your phone.'],
            ]],
            'legifrance' => ['French & EU law', 'Search French law on Légifrance and JudiLibre (needs a free PISTE account subscribed to both APIs). EU law on EUR-Lex works without any key.', [
                ['TALIXIO_PISTE_CLIENT_ID', 'PISTE client ID', 'text', 'From piste.gouv.fr → your application. Subscribe it to the Légifrance and JudiLibre APIs.'],
                ['TALIXIO_PISTE_CLIENT_SECRET', 'PISTE client secret', 'secret', ''],
            ]],
            'infra' => ['Infrastructure', 'Read the state of your machines (updates, security fixes, failed services, backups) from their talixio-monit collector. With the talixio-cli address too, updates and restarts can be prepared, then carried out once you approve.', [
                ['TALIXIO_INFRA_URL', 'Collector address', 'url', 'The talixio-monit server, e.g. https://monit.example.com'],
                ['TALIXIO_INFRA_TOKEN', 'Read token', 'secret', 'On the collector: talixio-monit-admin token:create talia reader'],
                ['TALIXIO_INFRA_ALERT_SECRET', 'Alert secret', 'secret', 'At least 16 characters. The same as alerts.secret on the collector, whose alerts.webhook_url is this assistant\'s address followed by /api/infra/alert.'],
                ['TALIXIO_INFRA_CLI_URL', 'Actions address', 'url', 'Optional: the talixio-cli API, to update or restart machines after your approval. It only accepts actions on its own machine (127.0.0.1), so run the assistant there or reach it through an SSH tunnel.'],
                ['TALIXIO_INFRA_CLI_TOKEN', 'Actions token', 'secret', 'A talixio-cli token with the operator role, limited to the machines it may act on if you want.'],
                ['TALIXIO_INFRA_FLEET', 'Name of this fleet', 'text', 'Optional, e.g. talixio: the same as alerts.fleet on its collector. Empty = main.'],
                ['TALIXIO_INFRA_TEAM', 'Infrastructure pilot', 'select', 'On: a machine that turns critical becomes a mission for my agent team (role infra/watcher, read only), which proposes the actions to take; you prepare and approve each one here. Needs the alert secret and My agent team.', ['off' => 'Off', 'on' => 'On']],
                ['TALIXIO_INFRA_FLEETS', 'Other fleets', 'secret', 'Optional, one talixio-debian installation per fleet (a client\'s, for instance), as JSON: {"client-a": {"url": "…", "token": "…", "alert_secret": "…", "cli_url": "…", "cli_token": "…"}}'],
            ]],
            'dolibarr' => ['Dolibarr', 'Read your invoices, quotes and customers from your Dolibarr (its « API REST » module must be on). Read only.', [
                ['TALIXIO_DOLIBARR_URL', 'Dolibarr address', 'url', 'e.g. https://erp.example.com'],
                ['TALIXIO_DOLIBARR_KEY', 'Dolibarr API key', 'secret', 'In Dolibarr: the user\'s card → API key. Give that user read rights only (invoices, quotes, third parties).'],
                ['TALIXIO_DOLIBARR_DRAFT_KEY', 'Dolibarr key for draft invoices', 'secret', 'Optional: the API key of a second Dolibarr user who may create invoices (not validate them). The assistant prepares draft invoices with it, each after your approval. Empty: no drafts.'],
            ]],
            'business' => ['Business figures', 'The visibility figures of the Business pilot: the site\'s own statistics (counted from its access log, no cookie), the LinkedIn impressions you say each week (« impressions LinkedIn : … »), GitHub stars, against your monthly targets. « Les chiffres de visibilité » reads them aloud.', [
                ['TALIXIO_SITE_STATS_URL', 'Site statistics address', 'url', 'The site\'s own figures, e.g. https://www.talixio.com/_stats (the site kit counts the visits from its access log, without cookie). Read once a day.'],
                ['TALIXIO_SITE_STATS_KEY', 'Site statistics token', 'secret', 'The read-only token the site\'s install printed (STATS_TOKEN), not the publishing secret.'],
                ['TALIXIO_VISIBILITY_TARGETS', 'Monthly targets', 'text', 'e.g. site_visitors=800; linkedin_impressions=20000; github_stars=50. With a LinkedIn target, you are asked for last week\'s figure on Mondays.'],
                ['TALIXIO_VISIBILITY_GITHUB', 'Repositories whose stars count', 'text', 'Public repositories, owner/repo, comma-separated.'],
                ['TALIXIO_MONEY_BUDGET', 'Spending budget (€ a month)', 'text', 'What the assistant and my agent team may spend each month without asking (a tool, a subscription, an ad). Beyond it, and for any bank transfer, you approve each spend on screen. 0 or empty: every spend asks.'],
                ['TALIXIO_MONEY_MAX_ONE', 'Most for one spend (€)', 'text', 'Optional: a single spend above this asks you, even within the budget.'],
                ['TALIXIO_MONEY_CARD', 'Card to pay with', 'text', 'The name of a virtual card kept for this, e.g. « Qonto virtuelle Business » (never its number). Set its own monthly cap at the bank to the budget: that cap is the hard limit.'],
                ['TALIXIO_DEADLINES', 'Administrative deadlines', 'text', 'e.g. URSSAF=monthly:last; TVA=monthly:24; CFE=yearly:12-15 (quarterly:last for January, April, July, October). Reminded a week before and the day before, with what Dolibarr shows as invoiced over the period. You declare and sign yourself.'],
            ]],
            'signal' => ['Signal', 'A number dedicated to the assistant, registered with "sudo talixio signal register" (in Docker: "docker exec -it talixio-<you> talixio signal register"; see the README).', [
                ['TALIXIO_SIGNAL_NUMBER', 'Assistant\'s number', 'text', '+33…'],
                ['TALIXIO_SIGNAL_ALLOWED', 'Your numbers', 'list', 'The only numbers it answers.'],
            ]],
            'telegram' => ['Telegram', '', [
                ['TALIXIO_TELEGRAM_TOKEN', 'Bot token', 'secret', 'From @BotFather.'],
                ['TALIXIO_TELEGRAM_ALLOWED_IDS', 'Allowed chat ids', 'list', 'Message the bot: it replies with your id.'],
            ]],
            'search' => ['Search and memory', 'Web search, and the settings behind search by meaning. Which model computes the vectors is chosen in Model and budget → Models → Embeddings.', [
                ['TALIXIO_SEARCH', 'Web search', 'select', 'auto: Claude\'s or Gemini\'s built-in search, otherwise the service set below.', ['auto' => 'auto', 'builtin' => 'built-in (Claude)', 'gemini' => 'Google via Gemini', 'brave' => 'Brave', 'tavily' => 'Tavily', 'searxng' => 'SearXNG', 'off' => 'off']],
                ['BRAVE_API_KEY', 'Brave Search key', 'secret', ''],
                ['TAVILY_API_KEY', 'Tavily key', 'secret', ''],
                ['SEARXNG_URL', 'SearXNG address', 'url', ''],
                ['VOYAGE_API_KEY', 'Voyage key', 'secret', ''],
                ['TALIXIO_OLLAMA_URL', 'Ollama address', 'url', ''],
            ]],
            'prediction' => ['Forecast and decisions', 'Two specialised models next to the language model. Forecast: time series (sales, usage, prices…) with Google TimesFM; the assistant uses it whenever you give it figures. Decisions: a model that answers choice / score / yes-no questions with real probabilities (Jev from TypeSafe, or an open one such as Kev that speaks the same protocol). Leave empty to turn off; nothing is sent anywhere until you set an address.', [
                ['TALIXIO_FORECAST_URL', 'TimesFM service address', 'url', 'Empty = a simple built-in method. With Docker: install with --with-models, then http://talixio-caddy:8765 (see the FAQ).'],
                ['TALIXIO_FORECAST_MODEL', 'Forecast model', 'select', 'Which model the service runs: TimesFM 2.5 (Google) or Chronos-2 (Amazon), both open and local.', ['timesfm-2.5' => 'TimesFM 2.5', 'chronos-2' => 'Chronos-2']],
                ['TALIXIO_DECISION_URL', 'Decision model address', 'url', 'The server that answers POST /v1/systemone: TypeSafe\'s cloud (your data goes there) or your own Kev / Rizzo Flow server.'],
                ['TALIXIO_DECISION_KEY', 'Decision model key', 'secret', 'Sent as a Bearer token. Empty if your server has none.'],
                ['TALIXIO_DECISION_MODEL', 'Decision model name', 'text', 'e.g. kev-latest. Empty = the server\'s default.'],
            ]],
            'inventory' => ['Models that stop', 'Providers retire their models. Once a day, the assistant asks a model inventory (Talixio Cloud Inventory) which of its models stop, what replaces them and what they cost now. Only the names and prices of the models, which ones you use, and the public libraries the assistant is made of are sent: the inventory watches their security flaws.', [
                ['TALIXIO_INVENTORY_URL', 'Model inventory address', 'url', 'e.g. https://inventory.example.com. Empty = off.'],
                ['TALIXIO_INVENTORY_KEY', 'Model inventory key', 'secret', 'A read-only key, made on the inventory\'s « Clés API » page.'],
                ['TALIXIO_MODEL_SWITCH', 'When a model in use stops', 'select', 'Replace it: only by an equivalent model of the same provider, in the same region and at a close price, two weeks before the end; otherwise you are asked. You are always told, and can go back.', ['auto' => 'replace it when an equivalent exists', 'ask' => 'always ask me']],
            ]],
            'tasks' => ['Tasks', 'The tasks board of each space.', [
                ['TALIXIO_TASK_REMINDER', 'Reminder the day before a due date', 'text', 'At this time (e.g. 18:00), a notification lists the tasks due tomorrow, per space. Empty = off.'],
                ['TALIXIO_TASKS_GOOGLE', 'Tasks marked "show in my calendar" go to Google Calendar or Outlook', 'select', 'When Google Calendar or Outlook is connected: added as all-day events (start to due date) and kept up to date. Otherwise use the private calendar link (Tasks → Calendar).', ['1' => 'on', '0' => 'off']],
            ]],
            'documents' => ['Documents', 'How new documents are filed and read.', [
                ['TALIXIO_AUTO_FILE', 'Filing new documents (Inbox)', 'select', 'The folder is guessed from your documents already filed (free), the fast model helps when unsure or to give a clear name.', ['suggest' => 'suggest, I confirm', 'auto' => 'file the obvious ones myself', 'off' => 'off']],
                ['TALIXIO_GUESTS', 'Invite people to folders', 'bool', 'A colleague or a client gets their own account and sees only the folders you open to them (Library → ⋮ → People invited). They never reach the assistant or your search. Off: every access stops, nothing is lost.'],
                ['TALIXIO_VISION_INDEX', 'Read images and scanned PDFs', 'select', 'Library: the fast model describes photos and transcribes scans so they can be searched (small cost per image or page).', ['1' => 'on', '0' => 'off']],
                ['TALIXIO_SPOKEN_LANG', 'Language I speak', 'select', 'For what you say to Talia and dictate. Automatic: French when the interface is in French, otherwise recognised each time. Meetings and recordings keep the language spoken in them.', Transcriber::SPOKEN],
                ['TALIXIO_TRANSCRIBE_LEXICON', 'Names for transcription', 'text', 'Your proper names, so that voice notes and Talia spell them right: « Talia = Thalia, Tahlia; Talixio; Dolibarr ». Separate them with « ; »; after « = », how they get misheard (replaced after transcription). Given to the transcription service as hints.'],
                ['TALIXIO_VOICE_CLASSES', 'Stricter rules for a « yes » said aloud', 'text', 'By default a « yes » said to Talia approves what can be undone (A), asks a touch on the screen for what leaves the server (B), and never approves code, installs or money (C). Make an action stricter, never looser: « mail_send = C; calendar_add = B ».'],
                ['TALIXIO_COLLABORA_URL', 'Collabora Online address', 'url', 'Word, Excel and PowerPoint files are then edited in the app (see the FAQ). Empty = a read-only preview. Collabora reads each file you open: use one on this server (Docker: install-stack.sh --with-collabora), or one you trust.'],
                ['TALIXIO_COLLABORA_INTERNAL_URL', 'Collabora address seen from this server', 'url', 'Only when this server reaches Collabora at another address than your browser does. Empty = the address above.'],
            ]],
            // Chosen from the table in Model and budget (Voice, Embeddings): kept as settings so the file and the table's own
            // strips can read and write them, and as the fallback while no model is chosen there. The card is never shown.
            'models' => ['Models chosen in the table', 'Transcription, search by meaning and meetings: set from Model and budget → Models.', [
                ['TALIXIO_TRANSCRIBE', 'Transcription', 'select', 'auto: Gemini when its key is set, else local when whisper.cpp is installed. Local: the audio never leaves this server, but it is slower (about half the recording\'s length) and has no speaker names (install with sudo ./install.sh --with-whisper). European provider: the audio stays in Europe (Whisper or Voxtral at Mistral, Scaleway, OVHcloud or Infomaniak), with its key.', ['auto' => 'auto', 'gemini' => 'Gemini', 'openai' => 'OpenAI', 'local' => 'Local (whisper.cpp, on this server)', 'sovereign' => 'European provider', 'off' => 'off']],
                ['TALIXIO_TRANSCRIBE_MODEL', 'Transcription model', 'text', 'Empty = automatic. Local: large-v3-turbo-q5_0 (default), medium, small, or the path of a model file.'],
                ['TALIXIO_MEETING_TIER', 'Tier for meeting summaries', 'select', '', ['standard' => 'standard', 'deep' => 'deep', 'fast' => 'fast']],
                ['TALIXIO_VOICE_NOTE_MAX_SECONDS', 'Longer than this (seconds) = a meeting', 'number', ''],
                ['TALIXIO_EMBEDDINGS', 'Search by meaning (embeddings)', 'select', 'Keyword search always works. After a change, memory is re-indexed in the background.', ['auto' => 'auto', 'gemini' => 'Gemini', 'openai' => 'OpenAI', 'voyage' => 'Voyage', 'ollama' => 'Ollama (local)', 'sovereign' => 'European provider', 'off' => 'off']],
                ['TALIXIO_EMBEDDINGS_MODEL', 'Embeddings model', 'text', 'Empty = the service\'s default. Ollama: qwen3-embedding:0.6b (recommended, multilingual), embeddinggemma, bge-m3. Install with install.sh --with-ollama; a new model must be pulled first (ollama pull …).'],
                ['TALIXIO_EMBEDDINGS_DIMS', 'Vector size', 'number', 'Empty = automatic (512 for models built for it: faster search, nearly the same quality). 0 = full size. Changing it re-indexes memory in the background.'],
            ]],
            'team' => ['My agent team', 'Talixio Agent Network: a team of agents that works long and in parallel on missions you give (through the assistant or Talia), and asks you before the commands you marked. Its answers are shown here as data, never followed as instructions.', [
                ['TALIXIO_TEAM_URL', 'Agent team address', 'url', 'The master\'s address, https://host:port (its API is served over TLS only).'],
                ['TALIXIO_TEAM_TOKEN', 'Agent team token', 'secret', 'Made on the master with « talixio-agent token add assistant --scope approve »: it can give missions and pass on your answers, never change keys, models or secrets. Never the master\'s own token.'],
                ['TALIXIO_TEAM_FINGERPRINT', 'Master certificate fingerprint', 'text', 'The 64 hexadecimal digits the master prints at start (.talixio/tls-fingerprint). Nothing is sent to a master whose certificate differs. Empty only when the master has a certificate from a recognised authority.'],
                ['TALIXIO_TEAM_LIBRARY_TOKEN', 'Token for the team to read the library', 'secret', 'Empty: the team cannot read your library. 32 characters or more (for example « openssl rand -hex 24 »); give the same value to the master as ASSISTANT_LIBRARY_TOKEN (pack « assistant »). The team searches by keywords and reads one file at a time, Internal content only, masked as stored, read only.'],
                ['TALIXIO_TEAM_REVIEW', 'A second session reviews the finished work', 'bool', 'For an objective given to an open session: before it is called finished, another session reads the work, and its remarks go back once. It spends one more session of your plan.'],
                ['TALIXIO_IMPROVE_REPOSITORY', 'Repositories of the improvements', 'text', 'What you ask and the assistant cannot do is noted in Projects. A session of your agent team can prepare the improvement in the first repository named here, then in the others when they must change too, as drafts to review. Easier to choose in Projects, « What I cannot do yet ». Empty: only noted.'],
                ['TALIXIO_IMPROVE_AUTO', 'Prepare the improvements by itself', 'bool', 'Off: one touch in Projects starts each one. On: one at a time, five a week at most, on your plan. Never what was asked in a confidential space.'],
                ['TALIXIO_TEAM_WAKE', 'When a mission ends', 'select', 'On: the assistant reads the report of a mission given from the chat, does the next step you already asked for, and writes to you with only the decisions left to you. Off: a plain notice.', ['on' => 'the assistant takes it up', 'deep' => 'the assistant takes it up with its strongest model', 'off' => 'a plain notice']],
                ['TALIXIO_TEAM_LIBRARY_FOLDER', 'Library folder open to the team', 'text', 'One folder and its subfolders, for example /Talixio. Empty: the whole library (a Confidential or Secret space\'s folder always stays out).'],
            ]],
            'signin' => ['How long a sign-in lasts', '', [
                ['TALIXIO_SESSION_HOURS', 'Sign in again after', 'select', 'Counted from the sign-in, on every device. Shorter is safer on a computer others can reach.', self::SESSION_CHOICES],
                ['TALIXIO_SIGNIN_TRUST_DAYS', 'Ask a known browser for the emailed code again after', 'select', 'With the code by email on.', self::TRUST_CHOICES],
            ]],
            'browser' => ['Browser and approvals', '', [
                ['TALIXIO_BROWSER', 'Browser', 'select', 'Installed with install.sh --with-browser.', ['auto' => 'on when installed', 'off' => 'off']],
                ['TALIXIO_BROWSER_LANG', 'Browser language', 'text', 'fr-FR'],
                ['TALIXIO_BROWSER_ALLOW_PRIVATE', 'Allow local network addresses', 'bool', 'Not recommended: a web page could reach your devices.'],
                ['TALIXIO_BROWSER_NO_SANDBOX', 'Disable Chromium\'s sandbox', 'bool', 'Only if Chromium won\'t start otherwise.'],
                ['TALIXIO_APPROVAL_WAIT_SECONDS', 'Wait for an approval (seconds)', 'number', 'For a web form being filled in.'],
                ['TALIXIO_WEB_TRUSTED', 'Trusted websites', 'sites', 'Opened without asking, also from Confidential spaces and routines (never from Secret ones). Subdomains included, e.g. lemonde.fr, gouv.fr.'],
                ['TALIXIO_WEB_BLOCKED', 'Blocked websites', 'sites', 'Never opened, whatever the space and even if you approve: the assistant is told the site is blocked. Subdomains included. A blocked site wins over a trusted one.'],
                ['TALIXIO_WEB_SEARCH_TRUSTED', 'Web search from Confidential spaces without asking', 'bool', 'The search words go to your search service. Never from Secret spaces.'],
                ['TALIXIO_AUTO_APPROVE', 'Actions without approval', 'multi', 'Not recommended: you won\'t be asked for these any more.', ['calendar_add' => 'Add to calendar', 'mail_send' => 'Send email as you', 'browser_submit' => 'Submit a web form']],
            ]],
            'shell' => ['Sandboxed shell', 'A Linux sandbox for the assistant (bubblewrap, installed with install.sh --with-shell): it runs commands and Python to compute, convert or analyse files. It sees only the system programs and its own work folder, not your server, data or keys.', [
                ['TALIXIO_SHELL', 'Commands', 'select', '"Ask me" shows each command and waits for your approval (in the app, or "yes N" in a chat).', ['off' => 'off', 'ask' => 'ask me before each command', 'auto' => 'run without asking (sandboxed)']],
                ['TALIXIO_SHELL_NETWORK', 'Internet access in the sandbox', 'bool', 'To install Python packages (pip) or download data. Off is safer: with it on, a command can send out what it reads, so commands count as going outside (approval in Confidential spaces, never in Secret ones).'],
                ['TALIXIO_SHELL_TIMEOUT', 'Time limit per command (seconds)', 'number', ''],
            ]],
            'learning' => ['Learning', 'What the assistant learns by itself: from your history, from tasks, and from your documents.', [
                ['TALIXIO_MIND', 'Character and values', 'bool', 'Learns by itself from your history what matters to you, how you decide, and what kind of assistant to be; it weighs this in its choices (Memory page). A few cents a day.'],
                ['TALIXIO_LEARN', 'Learn from tasks (skills)', 'bool', 'After a multi-step task, a small agent decides whether to keep it (max $0.05).'],
                ['TALIXIO_LEARN_MIN_STEPS', 'Minimum steps to learn', 'number', ''],
                ['TALIXIO_GRAPH', 'Knowledge graph of the library', 'bool', 'Notes the people, companies, projects and places each document mentions, so the assistant can gather everything about a name and what is linked to a file. One fast-model call per new or changed document, in the background; never for a folder the model may not read.'],
                ['TALIXIO_GRAPH_DAILY', 'Documents added to the graph per day (max)', 'number', 'Caps the cost: the rest waits for the next days.'],
            ]],
            'maintenance' => ['Backups and updates', '', [
                ['TALIXIO_BACKUP_KEEP', 'Backups kept', 'number', 'One per night. 0 = no backups.'],
                ['TALIXIO_BACKUP_FILES', 'Include received files', 'bool', 'Recordings, PDFs…'],
                ['TALIXIO_BACKUP_DIR', 'Backup folder', 'text', 'Empty = /var/lib/talixio/backups. Use another disk to survive losing the VM.'],
                ['TALIXIO_AUTO_UPDATE', 'Install updates automatically at night', 'bool', 'Otherwise you get a notification and press "Update".'],
                ['TALIXIO_TALIA_BUILD_TOKEN', 'GitHub token for the Talia app (private repository)', 'secret', 'Only when the repository is private: a fine-grained token with Contents: Read on this repository alone. Used to fetch the Talia app and its wake word, sent to api.github.com only.'],
            ]],
            'privacy' => ['Masked personal data', 'Stronger detection of the names to mask, on this server only.', [
                ['TALIXIO_PII_MODEL', 'Local detection model (Ollama)', 'text', 'Optional. An Ollama model on this server (e.g. qwen3:8b) that also looks for names of persons and companies when a document is stored, in the background. Nothing is sent outside: an Ollama address that is not on this server or its network is refused. Empty = off.'],
            ]],
            'advanced' => ['Advanced', '', [
                ['TALIXIO_CLAUDE_BIN', 'Claude Code program', 'text', ''],
                ['TALIXIO_SIGNAL_CLI', 'signal-cli program', 'text', ''],
                ['TALIXIO_CHROME_BIN', 'Chromium/Chrome program', 'text', ''],
                ['TALIXIO_RECALL_MIN_SIMILARITY', 'Automatic recall threshold', 'number', 'Between 0 and 1.'],
            ]],
        ];
    }

    /** Where each group shows on the Settings page (its sections, in order). */
    public const SECTIONS = [
        'assistant' => 'essentials', 'trade' => 'essentials', 'theme' => 'essentials', 'tasks' => 'essentials',
        'brain' => 'model', 'budget' => 'model', 'prediction' => 'model', 'inventory' => 'model',
        'notify' => 'channels', 'email' => 'channels', 'signal' => 'channels', 'telegram' => 'channels',
        'mailbox' => 'accounts', 'calendar' => 'accounts', 'spotify' => 'accounts', 'legifrance' => 'accounts', 'team' => 'accounts', 'infra' => 'accounts', 'dolibarr' => 'accounts', 'business' => 'accounts',
        'search' => 'library', 'documents' => 'library', 'models' => 'model', 'learning' => 'learning',
        'signin' => 'security', 'browser' => 'security', 'shell' => 'security', 'privacy' => 'security',
        'maintenance' => 'system', 'advanced' => 'system',
    ];

    /** 1.249.0: how long a sign-in lasts (hours), and how long a browser that gave the emailed code is known (days). The server's admin page and a client's file take the same values. */
    public const SESSION_CHOICES = ['0' => '30 days (default)', '8' => '8 hours', '12' => '12 hours', '24' => '1 day', '168' => '7 days', '2160' => '90 days'];
    public const TRUST_CHOICES = ['0' => 'Every sign-in', '7' => '7 days', '30' => '30 days', '90' => '90 days'];

    /** Rarely changed: folded under "Advanced settings" in their group. */
    public const ADVANCED = [
        'TALIXIO_HISTORY_MESSAGES', 'TALIXIO_HISTORY_TOKENS',
        'TALIXIO_SOVEREIGN_URL', 'TALIXIO_MODEL_FAST', 'TALIXIO_MODEL', 'TALIXIO_MODEL_DEEP', 'TALIXIO_DEEP_THINKING_TOKENS', 'TALIXIO_DEEP_REASONING_EFFORT', 'TALIXIO_ESCALATE', 'TALIXIO_TOOLS',
        'TALIXIO_MAX_PARALLEL_JOBS', 'TALIXIO_JOB_MAX_MINUTES', 'TALIXIO_TOOL_LOG_DAYS', 'TALIXIO_AGENT_MESSAGES_DAYS', 'TALIXIO_FED_QUESTIONS_DAYS', 'TALIXIO_FED_INBOX_DAYS', 'TALIXIO_MIND_DAYS', 'TALIXIO_USAGE_DETAIL_DAYS', 'TALIXIO_JOB_MAX_USD_LIMIT', 'TALIXIO_JOB_EFFORT', 'TALIXIO_PRICES', 'ANTHROPIC_WORKSPACE_ID', 'OPENAI_PROJECT_ID',
        'TALIXIO_NTFY_TOKEN', 'TALIXIO_VAPID_SUBJECT', 'TALIXIO_HEARTBEAT_MINUTES', 'TALIXIO_COLLABORA_INTERNAL_URL',
        'TALIXIO_SMTP_SECURITY', 'TALIXIO_IMAP_PORT', 'TALIXIO_IMAP_USER', 'TALIXIO_IMAP_PASSWORD', 'TALIXIO_EMAIL_REQUIRE_AUTH', 'TALIXIO_EMAIL_AUTHSERV_ID',
        'TALIXIO_MAILBOX_IMAP_PORT', 'TALIXIO_MAILBOX_SMTP_HOST', 'TALIXIO_MAILBOX_SMTP_PORT',
        'TALIXIO_SPOTIFY_DEVICE',
        'TALIXIO_EMBEDDINGS', 'TALIXIO_EMBEDDINGS_MODEL', 'TALIXIO_EMBEDDINGS_DIMS', 'VOYAGE_API_KEY', 'TALIXIO_OLLAMA_URL',
        'TALIXIO_TRANSCRIBE_MODEL', 'TALIXIO_VOICE_NOTE_MAX_SECONDS', 'TALIXIO_MEETING_TIER',
        'TALIXIO_LEARN_MIN_STEPS', 'TALIXIO_GRAPH_DAILY',
        'TALIXIO_BROWSER_LANG', 'TALIXIO_BROWSER_ALLOW_PRIVATE', 'TALIXIO_BROWSER_NO_SANDBOX', 'TALIXIO_APPROVAL_WAIT_SECONDS',
        'TALIXIO_SHELL_TIMEOUT', 'TALIXIO_BACKUP_DIR',
        'TALIXIO_CLAUDE_BIN', 'TALIXIO_SIGNAL_CLI', 'TALIXIO_CHROME_BIN', 'TALIXIO_RECALL_MIN_SIMILARITY',
    ];

    /** What is left on the Settings page when a profession shows the simple display (Trade, 'simple'): what the person decides, not what whoever runs the server sets. */
    public const SIMPLE = [
        'TALIXIO_NAME', 'TALIXIO_LANG', 'TALIXIO_SPOKEN_LANG', 'TALIXIO_TASK_REMINDER', 'TALIXIO_TASKS_GOOGLE', 'TALIXIO_NOTIFY_NEUTRAL', 'TALIXIO_LOOSE_ENDS_AT',
        'TALIXIO_MAILBOX_USER', 'TALIXIO_MAILBOX_PASSWORD', 'TALIXIO_MAILBOX_FROM', 'TALIXIO_MAIL_TRIAGE', 'TALIXIO_CALENDAR_ICS',
        'TALIXIO_PISTE_CLIENT_ID', 'TALIXIO_PISTE_CLIENT_SECRET', 'TALIXIO_WEB_TRUSTED', 'TALIXIO_WEB_BLOCKED',
    ];

    private const EFFORT_CHOICES = ['' => 'default', 'low' => 'low', 'medium' => 'medium', 'high' => 'high', 'xhigh' => 'very high', 'max' => 'max'];

    /** Defaults used by Config when nothing is set (shown in the app as placeholders). */
    public const DEFAULTS = [
        'TALIXIO_NAME' => 'Talixio', 'TALIXIO_FORECAST_MODEL' => 'timesfm-2.5', 'TALIXIO_LANG' => 'auto', 'TALIXIO_SPOKEN_LANG' => 'auto', 'TALIXIO_TIMEZONE' => 'UTC', 'TALIXIO_HISTORY_MESSAGES' => '40', 'TALIXIO_HISTORY_TOKENS' => '12000', 'TALIXIO_PROVIDER' => 'anthropic',
        'TALIXIO_DEEP_THINKING_TOKENS' => '8000', 'TALIXIO_BUDGET_DAILY_USD' => '0', 'TALIXIO_BUDGET_MONTHLY_USD' => '0', 'TALIXIO_EUR_USD' => '1.10', 'TALIXIO_MAX_PARALLEL_JOBS' => '3',
        'TALIXIO_JOB_MAX_USD' => '2.00', 'TALIXIO_JOB_MAX_USD_LIMIT' => '10', 'TALIXIO_JOB_EFFORT' => 'medium', 'TALIXIO_NOTIFY' => 'webpush,email,signal,telegram,ntfy', 'TALIXIO_HEARTBEAT_MINUTES' => '0', 'TALIXIO_TASK_REMINDER' => '18:00', 'TALIXIO_LOOSE_ENDS_AT' => '09:00', 'TALIXIO_MORNING_AT' => '08:00', 'TALIXIO_TASKS_GOOGLE' => '1',
        'TALIXIO_SMTP_PORT' => '587', 'TALIXIO_SMTP_AUTH' => 'password', 'TALIXIO_MAILBOX_AUTH' => 'password', 'TALIXIO_SMTP_SECURITY' => 'auto', 'TALIXIO_IMAP_PORT' => '993', 'TALIXIO_EMAIL_REQUIRE_AUTH' => '1',
        'TALIXIO_MAILBOX_IMAP_PORT' => '993', 'TALIXIO_MAILBOX_SMTP_PORT' => '465', 'TALIXIO_SEARCH' => 'auto', 'TALIXIO_EMBEDDINGS' => 'auto',
        'TALIXIO_OLLAMA_URL' => 'http://127.0.0.1:11434', 'TALIXIO_EMBEDDINGS_DIMS' => '', 'TALIXIO_TRANSCRIBE' => 'auto', 'TALIXIO_MEETING_TIER' => 'standard', 'TALIXIO_VOICE_NOTE_MAX_SECONDS' => '180', 'TALIXIO_VISION_INDEX' => '1',
        'TALIXIO_BROWSER' => 'auto', 'TALIXIO_BROWSER_LANG' => 'en-US', 'TALIXIO_BROWSER_ALLOW_PRIVATE' => '0', 'TALIXIO_BROWSER_NO_SANDBOX' => '0',
        'TALIXIO_APPROVAL_WAIT_SECONDS' => '600', 'TALIXIO_LEARN' => '1', 'TALIXIO_MIND' => '1', 'TALIXIO_GRAPH' => '0', 'TALIXIO_GRAPH_DAILY' => '100', 'TALIXIO_GEMINI_PAID' => '0', 'TALIXIO_NOTIFY_NEUTRAL' => '0', 'TALIXIO_LEARN_MIN_STEPS' => '4', 'TALIXIO_BACKUP_KEEP' => '7',
        'TALIXIO_BACKUP_FILES' => '1', 'TALIXIO_AUTO_UPDATE' => '0', 'TALIXIO_CLAUDE_BIN' => 'claude', 'TALIXIO_SIGNAL_CLI' => 'signal-cli',
        'TALIXIO_RECALL_MIN_SIMILARITY' => '0.5', 'TALIXIO_SESSION_HOURS' => '0', 'TALIXIO_SIGNIN_TRUST_DAYS' => '30', 'TALIXIO_SHELL' => 'off', 'TALIXIO_AUTO_FILE' => 'suggest', 'TALIXIO_GUESTS' => '0', 'TALIXIO_MAIL_TRIAGE' => '1', 'TALIXIO_SHELL_NETWORK' => '0', 'TALIXIO_SHELL_TIMEOUT' => '120', 'TALIXIO_DEEP_REASONING_EFFORT' => '',
        'TALIXIO_SOVEREIGN' => 'ovhcloud', 'TALIXIO_SOVEREIGN_ONLY' => '0', 'TALIXIO_EU_LOCK_MODE' => 'enforce', 'TALIXIO_MISTRAL_BATCH' => '1',
        'TALIXIO_TOOL_LOG_DAYS' => '90', 'TALIXIO_AGENT_MESSAGES_DAYS' => '30', 'TALIXIO_FED_QUESTIONS_DAYS' => '90', 'TALIXIO_FED_INBOX_DAYS' => '180', 'TALIXIO_MIND_DAYS' => '365', 'TALIXIO_USAGE_DETAIL_DAYS' => '90', 'TALIXIO_MAIL_DAYS' => '90', 'TALIXIO_TOOLS' => 'auto', 'TALIXIO_ESCALATE' => 'auto',
    ];

    /** @return array<string,array> key => field */
    public static function fields(): array
    {
        $out = [];
        foreach (self::schema() as $g => [, , $fields]) foreach ($fields as $f) $out[$f[0]] = ['key' => $f[0], 'label' => $f[1], 'type' => $f[2], 'help' => $f[3] ?? '', 'options' => $f[4] ?? null, 'group' => $g];
        return $out;
    }

    public static function file(string $dataDir): string { return $dataDir . '/settings.json'; }

    public static function load(string $dataDir): array
    {
        return self::seal(array_filter(JsonFile::read(self::file($dataDir)), 'is_string'), false);
    }

    /** The settings kept encrypted in settings.json (audit S22): the secret fields and the two-step sign-in secret. */
    public static function secretKeys(): array
    {
        $out = ['TALIXIO_TOTP_SECRET'];
        foreach (self::fields() as $k => $f) if ($f['type'] === 'secret') $out[] = $k;
        return $out;
    }

    private static function seal(array $over, bool $seal = true): array { return Secrets::sealKeys($over, self::secretKeys(), $seal); }

    /** Seal again what is not sealed with this server's key (Secrets::migrate). Whether the file was written. */
    public static function reseal(string $dataDir): bool
    {
        $raw = array_filter(JsonFile::read(self::file($dataDir)), 'is_string');
        $stale = false;
        foreach (self::secretKeys() as $k) if (isset($raw[$k]) && Secrets::stale($raw[$k])) $stale = true;
        if (!$stale) return false;
        self::change($dataDir, fn(array $over) => [$over, null]);
        return true;
    }

    /**
     * 1.72.0: the settings the admin of a shared server set for this assistant, which the person cannot change: those
     * TALIXIO_ADMIN_LOCKED lists (the Europe lock, when the admin turned it on), and the name when the admin page gives it.
     * Only settings can be listed; the list itself is not a setting, so nothing saved in the app can change it.
     */
    public static function locked(): array
    {
        $keys = array_map('trim', explode(',', (string)getenv('TALIXIO_ADMIN_LOCKED')));
        if ((string)getenv('TALIXIO_INSTANCE_NAME') !== '') $keys[] = 'TALIXIO_NAME';
        return array_values(array_intersect(array_keys(self::fields()), array_merge($keys, Trade::withheldSettings(), HouseRules::locked()))); // 1.246.0: and those of the features the offer does not include; 1.257.0: and what the organisation decided
    }

    /**
     * Put the saved overrides in force for this request (called by Config). 1.72.4: in Env, the request's own memory, no
     * longer in the process environment with putenv(), which a threaded server shares between requests (Env).
     */
    public static function apply(string $dataDir): void
    {
        $locked = array_flip(self::locked());
        $over = array_diff_key(self::load($dataDir), $locked); // the admin's value wins over one saved before the lock (1.72.0)
        $fields = self::fields();
        $in = [];
        foreach ($over as $k => $v) {
            if (!isset($fields[$k]) && $k !== 'TALIXIO_WEB_PASSWORD') continue; // the hash and the TOTP secret stay out of the environment
            $in[$k] = (string)$v;
        }
        $trade = Trade::known((string)($in['TALIXIO_TRADE'] ?? getenv('TALIXIO_TRADE')));
        Env::set(HouseRules::values() + $in + self::startValues($dataDir, $trade, $over)); // 1.244.0: the profession's starting settings, under everything chosen
    }

    /**
     * The starting settings of a profession that apply here: those neither the person nor the server set.
     * @return array<string,string>
     */
    public static function startValues(string $dataDir, string $trade, ?array $over = null): array
    {
        if ($trade === '') return [];
        $over ??= self::load($dataDir);
        $free = fn(string $k) => !isset($over[$k]) && (string)getenv($k) === '';
        return array_filter(Trade::start($trade, (string)($over['TALIXIO_PROVIDER'] ?? getenv('TALIXIO_PROVIDER'))), fn($v, $k) => $free($k), ARRAY_FILTER_USE_BOTH);
    }

    /** What the web app shows: values (secrets masked) and where they come from. */
    public static function describe(string $dataDir): array
    {
        $over = self::load($dataDir);
        $lockedKeys = array_flip(self::locked());
        $groups = [];
        foreach (self::schema() as $g => [$title, $intro, $fields]) {
            $items = [];
            foreach ($fields as $f) {
                [$key, $label, $type] = $f;
                $value = (string)(Env::get($key) !== false ? Env::get($key) : '');
                $locked = isset($lockedKeys[$key]);
                if ($locked && $key === 'TALIXIO_NAME') { $value = (string)getenv('TALIXIO_INSTANCE_NAME'); $f[3] = 'Set on the admin page (Actions → Name and email…), so every linked assistant shows the same name.'; }
                elseif ($locked) $f[3] = 'Set by your administrator on the admin page: it cannot be changed here.';
                $source = array_key_exists($key, $over) ? 'app' : (getenv($key) ? 'file' : ($value !== '' && Env::saved($key) ? 'trade' : 'default')); // trade: a starting setting of the profession
                $items[] = ['key' => $key, 'label' => $label, 'type' => $type, 'help' => $f[3] ?? '', 'options' => $f[4] ?? null, 'default' => $type === 'routes' ? Config::routesString(Notifier::routesDefault(array_map('trim', explode(',', (string)(Env::get('TALIXIO_NOTIFY') ?: self::DEFAULTS['TALIXIO_NOTIFY']))))) : (self::DEFAULTS[$key] ?? ''),
                    'value' => $type === 'secret' || $key === 'TALIXIO_THEME_LOGO' ? '' : $value, 'set' => $value !== '', 'source' => $source, 'advanced' => in_array($key, self::ADVANCED, true), 'locked' => $locked, 'simple' => in_array($key, self::SIMPLE, true),
                    'hint' => $type === 'secret' && $value !== '' ? '•••• ' . (mb_strlen($value) > 12 ? mb_substr($value, -4) : '') : ''];
            }
            $groups[] = ['id' => $g, 'title' => $title, 'intro' => $intro, 'section' => self::SECTIONS[$g] ?? 'system', 'fields' => $items];
        }
        return $groups;
    }

    /**
     * Save changes from the web app. $changes: key => value; for secrets an empty value means "unchanged";
     * $reset: keys to remove from the app's overrides (back to the config file's value).
     */
    public static function save(string $dataDir, array $changes, array $reset = []): array
    {
        return self::change($dataDir, fn(array $over) => self::checked($over, $changes, $reset));
    }

    /** save()'s checks on the current overrides: [new overrides, or null when a value is refused; the errors]. */
    private static function checked(array $over, array $changes, array $reset): array
    {
        $fields = self::fields();
        $errors = [];
        foreach ($changes as $k => $v) {
            if (!isset($fields[$k])) { $errors[$k] = 'unknown setting'; continue; }
            if (in_array($k, self::locked(), true)) { $errors[$k] = 'set on the admin page'; continue; } // the name, the Europe lock (1.72.0)
            $f = $fields[$k];
            $v = is_array($v) ? implode(',', array_map('strval', $v)) : trim((string)$v);
            if ($f['type'] === 'secret' && $v === '') continue;
            if ($f['type'] === 'number' && $v !== '' && !is_numeric($v)) { $errors[$k] = 'a number is expected'; continue; }
            if ($f['type'] === 'bool') $v = in_array(strtolower($v), ['1', 'true', 'on', 'yes'], true) ? '1' : '0';
            if ($f['type'] === 'select' && !array_key_exists($v, $f['options'])) { $errors[$k] = 'not one of the choices'; continue; }
            if ($f['type'] === 'multi') {
                $vals = array_values(array_filter(array_map('trim', explode(',', $v)), 'strlen'));
                if (array_diff($vals, array_keys($f['options']))) { $errors[$k] = 'not one of the choices'; continue; }
                $v = $vals ? implode(',', $vals) : 'none';
            }
            if ($f['type'] === 'sites') { // web sites: 'https://www.lemonde.fr/x' or 'lemonde.fr' -> 'lemonde.fr', each once
                $sites = []; $bad = '';
                foreach (preg_split('/[\s,;]+/', $v, -1, PREG_SPLIT_NO_EMPTY) as $x) {
                    $s = Config::siteOf($x);
                    if (!preg_match('/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]+$/', $s) && $s !== 'localhost') { $bad = $x; break; }
                    $sites[$s] = true;
                }
                if ($bad !== '') { $errors[$k] = 'not a web site address: ' . mb_substr($bad, 0, 60); continue; }
                $v = implode(',', array_keys($sites));
            }
            if ($f['type'] === 'routes' && $v !== '') { // 'approval=webpush;agent=;security=webpush+email' (1.68.0)
                $parts = array_filter(array_map('trim', explode(';', $v)), 'strlen');
                $routes = Config::routes($v);
                $wrong = array_merge(array_diff(array_keys($routes), array_keys(Notifier::TYPES)), array_diff(array_merge([], ...array_values($routes)), Notifier::CHANNELS));
                if (count($routes) !== count($parts) || $wrong) { $errors[$k] = 'not one of the choices' . ($wrong ? ': ' . mb_substr(implode(', ', $wrong), 0, 60) : ''); continue; }
                $v = Config::routesString($routes);
            }
            if ($f['type'] === 'list') $v = implode(',', array_filter(array_map('trim', preg_split('/[,\n]+/', $v)), 'strlen'));
            if ($f['type'] === 'url' && $v !== '' && !preg_match('#^https?://#i', $v)) { $errors[$k] = 'an http(s) address is expected'; continue; }
            if (($bad = Theme::error($k, $v)) !== '') { $errors[$k] = $bad; continue; }
            if ($k === 'TALIXIO_NOTIFY_NIGHT' && !in_array($v = str_replace(' ', '', $v), ['', 'off'], true) && !preg_match(Config::NIGHT, $v)) { $errors[$k] = 'two hours are expected, e.g. 23-8, or off'; continue; }
            if ($k === 'TALIXIO_TIMEZONE' && $v !== '' && !in_array($v, \DateTimeZone::listIdentifiers(), true)) { $errors[$k] = 'unknown time zone, e.g. Europe/Paris'; continue; }
            if (preg_match('/[\r\n]/', $v)) { $errors[$k] = 'a single line'; continue; }
            $over[$k] = $v;
        }
        foreach ($reset as $k) unset($over[$k]);
        return [$errors ? null : $over, $errors];
    }

    /**
     * Read-change-write the overrides under a lock (audit Q12): two saves at once (the app and the worker) keep both changes.
     * $fn gets the current overrides and returns [new overrides or null for no change, result].
     */
    private static function change(string $dataDir, callable $fn): mixed
    {
        return JsonFile::update(self::file($dataDir), function (array $cur) use ($fn) {
            [$over, $ret] = $fn(self::seal(array_filter($cur, 'is_string'), false));
            if ($over !== null) { ksort($over); $over = self::seal($over); }
            return [$over, $ret];
        }, 0600, JSON_PRETTY_PRINT);
    }

    /** Only a hash of the app password is kept (and the plain one from older versions is removed). */
    public static function setPassword(string $dataDir, string $password): void
    {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        self::change($dataDir, function (array $over) use ($hash) { unset($over['TALIXIO_WEB_PASSWORD']); $over['TALIXIO_WEB_PASSWORD_HASH'] = $hash; return [$over, null]; });
    }

    /** Two-step sign-in secret ('' turns it off). */
    public static function setTotp(string $dataDir, string $secret): void
    {
        self::change($dataDir, function (array $over) use ($secret) { if ($secret === '') unset($over['TALIXIO_TOTP_SECRET']); else $over['TALIXIO_TOTP_SECRET'] = $secret; return [$over, null]; });
    }

    /** A phone was lost (1.249.0): nothing asked after the password any more, and a new epoch, which every way in is made
     *  under (Auth::passwordGeneration): the sessions, passkeys and known browsers from before stop working. */
    public static function lostPhone(array $over): array
    {
        unset($over['TALIXIO_TOTP_SECRET'], $over['TALIXIO_SIGNIN_EMAIL']);
        return ['TALIXIO_SIGNIN_EPOCH' => bin2hex(random_bytes(8))] + $over;
    }

    /** The address the sign-in codes go to ('' turns them off). Changed with the password and a code only, so not a field of the page. */
    public static function setSigninEmail(string $dataDir, string $email): void
    {
        self::change($dataDir, function (array $over) use ($email) { if ($email === '') unset($over['TALIXIO_SIGNIN_EMAIL']); else $over['TALIXIO_SIGNIN_EMAIL'] = $email; return [$over, null]; });
    }

    public static function write(string $dataDir, array $over): void
    {
        ksort($over);
        JsonFile::write(self::file($dataDir), self::seal($over), 0600, JSON_PRETTY_PRINT); // whole or not at all; secrets sealed (audit S22)
    }
}
