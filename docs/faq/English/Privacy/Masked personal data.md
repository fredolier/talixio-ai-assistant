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
- Anything you mask yourself (below), and every value already in the table, wherever it appears.

Nothing inside a web address is masked, so the model can still open links.

## Where
- The text Talixio keeps of your library documents (what search and the assistant read) is stored with the
  markers. Your original files are never changed: downloads, previews and notes show the real content.
- The conversation (every message, in every space) and the results of the assistant's tools in **Activity**
  are stored with the markers too. The chat, the search in the conversation, Activity and a space moved to
  another assistant show or carry the real values.
- Everything sent to a model is masked just before it leaves: instructions, conversation, documents, the
  results of tools. The answer is put back with the real values before you read it.
- A model installed on this server (Ollama) reads the real values: nothing leaves the server.
- The same value always has the same marker, in every document and every space.

## Sent as is or masked
Each value has a choice in **Privacy → Masked data**: *Default*, *Always send*, *Always mask*, or *Not personal
data* (it is put back everywhere and no longer detected). By default everything is masked, except company names
in Internal spaces. A Secret space only uses a model on this server, so it reads the real values.

## Seeing what is masked
- In the chat, the masked values of a message are highlighted the same way.
- In the library, a note or a document shows its masked values highlighted: yellow when the model sees the
  marker, blue dotted when it is sent as is. Hover a value to see its marker.
- **Masked data** under the document lists its values, with their choice. **As the model sees it** shows the
  text the model reads.
- To mask something that was missed, select it in the document (the page, **Edit** or **Text only**) and press
  **Mask the selection**: choose its type, and whether it is masked everywhere or only in this document.

## Turning it off and on
**Privacy → Masked data → Mask personal data**. Turning it off puts the real values back in every stored text
(a few documents a minute, then the conversation and the activity log; the progress is shown); turning it on masks them again with the same markers. The
table is kept; **Forget the masked values** empties it once everything is restored. The server setting
`TALIXIO_PII=0` or `1` overrides the switch.

## Web searches
A web search, a web page or a legal database never receives a masked value: if the model tries to search for
a masked name, the search is refused and it is told why. Other tools (sending a mail, saving a note) get the
real values, and the ones that ask for your approval show them.

## Limits
- Detection uses rules and lists: a name it does not recognise is sent as is. Mask it by hand; it is then
  masked everywhere. It lowers what the provider sees; it does not change the confidentiality levels.
- Pictures and scanned pages sent to a model are not masked.
- Memory files (Memory page), conversation summaries and the details kept with a message (which model
  answered, which links were read) are stored with real values; they are masked when sent.
- The model reads `PERSON_12` instead of a name: what it knows publicly about that person or company is lost.
- A text that itself contains something written like a marker (`<PERSON_12>`) shows the matching real value.
