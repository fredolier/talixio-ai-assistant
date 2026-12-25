# Masked personal data

Talixio replaces personal data with markers before anything is sent to an AI model: a person's name becomes
`PERSON_12`, a company `ORG_3`, an e-mail address `EMAIL_7`. You always see the real values; the model only
reads what you let through. It is on by default, for the whole server.

## What is masked
- E-mail addresses, phone numbers (French and international), IBANs, card numbers, social security numbers,
  SIREN/SIRET numbers, French street addresses.
- People: a civility followed by a name (M., Mme, Me, Dr…), a common first name followed by a surname, the
  name written before an e-mail address, and the names of your contacts. Once a full name is found, the surname
  or the first name alone in the same document is the same person.
- Companies: a name followed by its legal form (SAS, SARL, SA, GmbH, Ltd…), or written after "société",
  "entreprise" or "cabinet". The name without its legal form then counts as the same company.
- Anything you mask yourself (below), and every value already in the table, wherever it appears. A single
  word found by the rules (a surname alone, a short company name) is only matched with its own capitals, or all
  in capitals: "Martin" is masked, "martin" is not. Several words, or a value you masked yourself, match
  whatever the case. Everyday words ("avec", "pour", "with"…) are never taken for a name.

Nothing inside a web address is masked, so the model can still open links.

## Where
- The text Talixio keeps of your library documents (what search and the assistant read) is stored with the
  markers. Your original files are never changed: downloads, previews and notes show the real content.
- The conversation (every message, in every space), its summaries, the details kept with a message (the
  documents and links it read) and the results of the assistant's tools in **Activity** are stored with the
  markers too. The chat, the search in the conversation, Activity and a space moved to
  another assistant show or carry the real values.
- Everything sent to a model is masked just before it leaves: instructions, conversation, documents, the
  results of tools. The answer is put back with the real values before you read it.
- A model installed on this server (Ollama) reads the real values: nothing leaves the server.
- Search by meaning (embeddings): when its service is outside this server (Mistral, OpenAI, Gemini, Voyage), what it
  receives is masked too since 1.91.0: your documents, the search typed, and the emails compared by the email sorting
  (sender, subject, start of the text). On this server (Ollama), it reads the real values.
- The same value always has the same marker, in every document and every space.

## The list of masked values
**Privacy → Masked data** lists every masked value: its real text, its type, its marker, its other forms, the
documents that hold it, and where it was found. To open it directly: **Settings → Masked data**, or **Settings → Security → See the masked values**. Search a value, filter by type, sort
by date or from A to Z, or click a letter to see only the values that start with it (greyed letters have none).
The table shows 50 values a page; the arrows under it move from page to page.

To unmask a value that is not personal (a common word, a product name), choose *Not personal data* in its last
column: it is put back everywhere and no longer detected. **Never mask**, under the table, does the same for
words that are not in the table yet.

## Sent as is or masked
Each value has a choice in **Privacy → Masked data**: *Default*, *Always send*, *Always mask*, or *Not personal
data* (it is put back everywhere and no longer detected). By default everything is masked, except company names
in Internal spaces. A Secret space only uses a model on this server, so it reads the real values.

## Seeing what is masked
- In the chat, the masked values of a message are underlined: yellow when masked, dotted blue when sent as they are.
- In the library, a note or a document shows its masked values highlighted: yellow when the model sees the
  marker, blue dotted when it is sent as is. Hover a value to see its marker.
- **Masked data** under the document lists its values, with their choice. **As the model sees it** shows the
  text the model reads.
- To mask something that was missed, select it in the document (the page, **Edit** or **Text only**) and press
  **Mask the selection**: choose its type, and whether it is masked everywhere or only in this document.

## Turning it off and on
**Privacy → Masked data → Mask personal data**. Turning it off puts the real values back in every stored text
(a few documents a minute, then the conversation, its summaries and the activity log; the progress is shown); turning it on masks them again with the same markers. The
table is kept; **Forget the masked values** empties it once everything is restored. The server setting
`TALIXIO_PII=0` or `1` overrides the switch.

## Web searches
A web search, a web page or a legal database never receives a masked value: if the model tries to search for
a masked name, the search is refused and it is told why. Other tools (sending a mail, saving a note) get the
real values, and the ones that ask for your approval show them.

## Two markers for the same person
When one person (or company) got two values in the table, for instance "Jean-Paul Sartorius" and
"JP Sartorius", merge them: in **Privacy → Masked data**, press **Merge…** on the first one, then **Same as this
one** on the other (**Cancel** stops). They become one value with one marker; the documents, the conversation
and the activity log that held the first marker are rewritten, so they read the same as before and the model
sees one person. The merged value keeps the type and the choice of the second one.

## Stronger detection (optional)
Two extras find more names. Both are off until you turn them on, and both stay on this server.
- **First names to recognise** (**Settings → Security**): INSEE's list of the first names given in France since
  1900 (public data, Licence Ouverte): the names given at least 500 times. **Download the first names**
  fetches it from insee.fr only when you click, like any request to the outside (it is in the Privacy journal as
  a *dictionary download*; it carries nothing of yours). The card shows the number of names, the file's size and
  its SHA-256. With it, a name such as "Maëlys Durand" is masked, not only the first names of the built-in list;
  the documents are read again in the background. **Remove** forgets the list. Company registers (SIRENE, GLEIF)
  are not offered: millions of names, too big to keep on a small server.
- **Local detection model (Ollama)** (**Settings → Security → Masked personal data**): name a model installed in
  your Ollama (for example `qwen3:8b`). In the background, once every text is masked, it reads each library
  document once and looks for the names of persons and companies the rules missed; what it finds is masked like
  the rest (source *local model* in the table), then everywhere it appears, the conversation included. It only
  runs when texts are stored, never when something is sent to a model. The Ollama address must be on this server
  or its network: another one is refused, so nothing is sent outside. A long document is read in its first
  48,000 characters or so (the rules cover the rest). Naming another model reads every document again.

## Limits
- Detection uses rules and lists: a name it does not recognise is sent as is. Mask it by hand; it is then
  masked everywhere. It lowers what the provider sees; it does not change the confidentiality levels.
- Pictures and scanned pages sent to a model are not masked.
- Memory files (Memory page) are stored with real values, since you edit them yourself; they are masked when
  sent.
- The model reads `PERSON_12` instead of a name: what it knows publicly about that person or company is lost.
- A text that itself contains something written like a marker (`<PERSON_12>`) is shown as written, in a
  document, a note, a message or a memory file. In a tool's result in **Activity** it may still show the real
  value of that marker (a result can quote the masked library).
