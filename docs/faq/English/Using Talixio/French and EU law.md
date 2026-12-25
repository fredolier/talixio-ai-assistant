# French and EU law

The assistant can search French and European law directly, on official public sources. Nothing is sent to a third
party: it calls the government and EU APIs itself.

## French law — Légifrance and JudiLibre
Ask things like "que dit l'article 1240 du Code civil ?", "trouve la loi informatique et libertés", or "jurisprudence
de la Cour de cassation sur la responsabilité du fait des choses". It searches **Légifrance** (codes, laws, decrees,
the Journal officiel, case law) and **JudiLibre** (decisions of the Cour de cassation and the courts of appeal), and
can read a text or a decision in full.

This needs a free account on **piste.gouv.fr**:
1. Create an account, create an application, and subscribe it to the **Légifrance** and **JudiLibre** APIs.
2. Put the application's client ID and secret in Settings → Connected accounts → French & EU law, save, and press
   **Test connection**.

## EU law — EUR-Lex
Ask "lis le RGPD", "le règlement IA (AI Act)", or search by title. It uses **EUR-Lex / the Publications Office** and
needs **no key**. Read any document by its CELEX number (e.g. 32016R0679 for the GDPR, 32024R1689 for the AI Act).
EU content is reused under Commission Decision 2011/833/EU.

## Check the references of a document
Open a document and press **Check the legal references** (on a phone: **More** first). The assistant lists the articles, laws, court
decisions and European texts it cites, looks each one up, and sorts them:
- **Not found at the source**: the source answered, and has nothing under this number. Look at it first.
- **To check by hand**: the reason is written under it, for example another date, an article no longer in force,
  an earlier version, a date that could not be read, another country's code, a decision too recent, a
  source that did not answer, or courts whose decisions are not published there.
- **Found at the source**: the text or the decision exists, and a link opens it. It does not mean that it says what the document
  makes it say: read it.

A reference written in an unusual way may not be listed, and an article of a contract is not a legal reference. The saved version of the
document is read, and a document of the common library is to be copied to your own first. No AI is used and only the numbers are sent to the official sites, never the document; from a Secret space nothing is
sent. **Copy the report** gives the list as text. The button is there if your profession uses the law, or once your PISTE account is
connected; without that account, only European texts can be looked up.

This is general information, not legal advice.
