# The legal references of a document (1.260.0)

A lawyer who signs a brief answers for every reference in it, and an AI can make one up. The reader's *Check the legal references*
looks each one up at its source. It is a safety net, so the rule above all others is that it never reassures wrongly.

## Three answers
| Answer | When |
|---|---|
| Found | The source's own answer holds this very number, in this code, with the date the document gives if it gives one |
| Not found | The source answered whole, without it, **and** the same request finds a reference that certainly exists |
| To check by hand | Everything else, with the reason |

The page never says "valid": *found* says that the text exists, not that it says what the document makes it say.

**Why the second condition of "not found".** The sources' search changes, and names a code its own way. A renamed field would make every
reference look invented. So before saying "not found", `LawCheck::proved()` asks for something certain in the same way (article 1240 of the
Code civil, a known decision). If the source does not find it either, the answer is "to check by hand". The proof is kept for the day.

What the document leaves unclear is to check by hand too, and never taken for the nearest French text: another country's code, "the same
code" when the last one named is not known here, an earlier version ("ancien article 1382"), a date written but impossible to read.

Never "not found", whatever the source says: what is older than 1990 or less than three months old, orders (*arrêtés*), courts of appeal and
administrative courts (their decisions are not all published), and the courts no source here holds.

## How it works
- `LawReferences` finds the references in the text, by rules, without a model: the same text always gives the same list. `LawCodes` is the
  table of codes, their short forms and their proof. A code more is a line more.
- `LawCheck` looks them up through `Legifrance` and `Eurlex`, a few at a time. The page asks for the next ones, and stops when it is closed.
- `web/app/345-viewer-references.js` is the panel, in the place of the assistant's.

## What goes out
Only numbers, dates of version and names of codes. The person asked for it, so it works in a Confidential space. A Secret space sends nothing.

## Limits
- The names of Légifrance's search fields come from public documentation and were tried on a fake server only. If one is wrong, French
  references come out "to check by hand", not "not found".
- An article of a law, a decree or an order is not read: the text is found, the article is to check by hand. An article of a European
  text is, when it stands on a line of its own.
- A document of the common library is not checked there: it is copied to one's own library first.
- The saved version of the document is read. What is written in an unusual way may be missed, and the page says so (an appeal number
  cut in two, "n° 78 825").
- A document whose search for references gives up (thousands of figures in a row) shows an error, never a shorter list.
