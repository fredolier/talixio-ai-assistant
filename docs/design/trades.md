# One assistant, set up for a profession (1.244.0)

Talixio does a lot; a lawyer needs a part of it, said in a lawyer's words. A profession chooses what shows, the settings the
assistant starts from and some words. Nothing is chosen by default, and an assistant without a profession is as before.

## The model
- **A profession is data:** one entry of `Trade::TRADES` (features out of sight, starting settings, level of a new space, words,
  ideas for an empty conversation, what the assistant is told). A new one needs its French in the interface's dictionary, no other code.
- **A feature** (`Trade::FEATURES`) is a menu page, a group of settings and tools. Out of sight, its links go and the
  assistant is not offered its tools in a conversation. Its page still opens by its address; its routines, its jobs and its
  data stay. It is a matter of comfort, **not a right**: what must be refused is refused elsewhere (levels, approvals, and what an
  offer leaves out: `client-offers.md`).
- **Starting settings are defaults.** They are never written, and lose to any value the person or the server set
  (`Settings::startValues`, source `trade`). Leaving the profession puts everything back.
- **The Europe lock** is a starting setting only with a European provider: with another one it would leave the assistant
  without a model. The card then lists it under *Left to do*.
- **Words** (`TradeWords`) are the interface's own texts and the server's (`I18n::t`), said another way in each language, by their
  English key; the page's are kept on the device (`talixio.words`). The
  sign-in page of a device that never signed in does not tell the profession, but it carries the theme, colour and logo below.

## Lawyer, the first one
Shown: mail, clients and contacts, automations, Talia, French and EU law, beside the chat, tasks, files and matters. A new
matter starts at *Confidential* when the current model may read it. Notices do not quote the content; folders can be opened to
people invited. The assistant is told: nothing from a matter in a web search, a reference for each text cited, never a reference
it did not find, a time limit always to be checked.

## Wealth adviser and accountant (1.294.0)
The two others start from the same features and settings as the lawyer (`OFFICE_OFF`, `OFFICE_START`), and share the rule on the law (`LAW`).
- **A space is a client file**, « un dossier client »: `ClientWords::SPACES`, once for both. « Un dossier » alone would be a folder of the
  library. What a profession says of the assistant itself (no machine, no model) is `TradeWords::SIMPLE`, once for the three.
- **Their limits are told to the assistant.** Wealth: no investment chosen, no return promised, a tax figure is an estimate, no document said to meet
  the regulations. Accountant: nothing entered nor filed (the books are in another program), no amount made up, a reminder leaves only once approved.
- **Themes:** *Counsel* and *Study*, which were already neutral; every other one can be taken.
- Not there, and not to be promised: a link with a wealth or accounting program, a tax computation, a regulatory document.

## The simple display (1.247.0)
A profession with `'simple' => true` hides what only concerns whoever runs the server: model names, providers, connectors, server
names and ports, set-up steps, logs, updates, token tables.
- **On the page only.** Nothing stops, no address closes, the server does not know: like the features, comfort and not a right.
- **One way back:** *Show technical details* (Settings → Essentials → Appearance), on the device where it is ticked. That is what
  someone helping the lawyer uses; the lawyer's own screen does not change.
- `Settings::SIMPLE` lists the settings that stay: a new setting is out of sight until it is added there. `web/app/498-simple.js`
  holds the rest (`simpleOn()`), with the `:root.simple` rules in `app.css`. `tests/browser/simple1247.mjs` reads every page
  and fails on a technical word.
- **The mailbox** asks which service, which address, which password, and fills in the servers (`MAIL_SERVICES`). Google and
  Microsoft calendars need an application set up on the server: without it, one line says who can turn it on.
- **The first steps** are those of the profession's card (`Trade::steps`), at the top of Today until done or hidden.

## The look of a customer (1.247.0)
`Theme` holds what the server gives the page: a theme shipped with the app, a colour, a logo. Set in Settings → Essentials → *Your
colours*, or by the server, for a customer's file in talixio-debian:

| Variable | Value |
|---|---|
| `TALIXIO_THEME` | A name of `Theme::THEMES` (`cabinet`, `robe`, `palais`, `conseil`, `etude`), or empty for Talixio's look. A profession can start from one; an unknown name is ignored |
| `TALIXIO_THEME_COLOR` | `#rrggbb`. Darkened until white text can be read on it (4.5:1) |
| `TALIXIO_THEME_LOGO` | `data:image/png`, `jpeg`, `webp` or `svg+xml`, in base64, 64 KB at most |
| `TALIXIO_THEME_ORG` | The name of their organisation, 60 characters at most, without `<` or `>` |

- **A theme** is an entry of `Theme::THEMES` and its `[data-skin=<id>]` rule: a paper colour, corners, and book letters or not. The shades,
  light and dark, are mixed from the paper. `for` names the professions it was drawn for: they are shown it first, everyone can take it.
- **A space's own colour** and the device's accent still win over the customer's.
- **The logo** is only drawn as a picture, never put in the page: an SVG could hold a script. One that does is refused, and its
  address (`/theme/logo`, open, as the sign-in page shows it) answers with a policy that lets nothing run. Checked when saved and again when read.
- Shared links and the pages of people invited take the colour and the logo.
- **Outside the page (1.255.0)** a phone and a mail app want a PNG. `ThemeIcon` draws it from the logo (an SVG by ffmpeg, which has
  librsvg), on a white tile unless the logo is a full square; without a logo, `icon.svg` in the colour. Kept in `<data>/theme`, under
  a mark made of the logo and the colour. If it cannot be drawn, the shipped icon stays.
  `AppManifest` writes `/manifest.json` (name, colour, icons), the page's icon links; a push names its icon (`WebPush`), so that a new logo does not change the worker; without a look the
  shipped file goes out byte for byte. Since the logo is now drawn on the server, an SVG that names a file or an address is refused.
- **Emails**: `Theme::mailLook` gives `MailTemplate` the colour and the logo, for the assistant's own and for those the server's agent
  sends. `Smtp::build` attaches the picture (`cid:`), as mail apps do not show a `data:` address.
- **Their name** replaces the assistant's at the top of the menu and on the sign-in page; without one, a customer with a colour or a
  logo sees `TALIXIO_NAME` there. What a page calls the organisation is `orgName()` (`Theme::organisation()` on the server): the name,
  else the profession's word for *My organisation* (*My firm* for a lawyer).

## A made-up matter (1.260.0)
`DemoMatter` makes a fictional space for a profession that has one, from data: `src/templates/demo/<profession>/` (its name, folder, colour and
tasks in `matter.json`, its documents beside it; `{day:-48}` is a day counted from today). It is made only when asked for, and taken away whole.
It refuses to go while the person's own files are in it: without the space, they would lose its level. Another profession gets
one by adding its folder. Its texts are in French only.

## The gauge
`AiGauge` gives one share, when it comes back, and about how many questions are left (from the last 30 days, ten at least).
It adds nothing up: the figures are those of `Budget`, or of the Claude plan's week without a budget. Four cases: `included`,
`limit`, `plan`, `open`.

**An AI given with the assistant** is the monthly budget set on the admin page (`Fleet::setOffer`), locked for the person
(`TALIXIO_ADMIN_LOCKED`) with the price list. The bill they can type in to correct the estimate is ignored in that case:
otherwise it would stretch the allowance (test in `tests/more/ai_gauge.php`). No amount is written in the code: it is
the admin's choice, assistant by assistant.

## Limits
- A model whose price is not known is not counted. Give an allowance only with a model of the price list.
- With an allowance, what the person spends on a key of their own counts too.
- An installed app takes a new icon when the phone checks it again (Android: some days; an iPhone: only when installed again).
- The pages and emails sent to someone outside keep the usual words: the person reading them may not be of the profession.
- The profession, features and allowance set on the admin page apply when the container is rebuilt.

## With an organisation's rules (1.257.0)
A profession is a comfort: words, features out of sight, the simple display. A rule is an obligation, applied by the server
(`house-rules.md`). The rule `simple` turns the simple display on without a profession; `settings` keeps the profession as it was given.
