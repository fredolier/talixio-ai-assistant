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
- **Words** are the interface's own texts said another way, by their English key, kept on the device (`talixio.words`). The
  sign-in page of a device that never signed in does not tell the profession.

## Lawyer, the first one
Shown: mail, clients and contacts, automations, Talia, French and EU law, beside the chat, tasks, files and matters. A new
matter starts at *Confidential* when the current model may read it. Notices do not quote the content; folders can be opened to
people invited. The assistant is told: nothing from a matter in a web search, a reference for each text cited, never a reference
it did not find, a time limit always to be checked.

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
- Sentences the server writes itself (a notice, a reply without the model) keep the usual words, *space* included.
- The profession, features and allowance set on the admin page apply when the container is rebuilt.
