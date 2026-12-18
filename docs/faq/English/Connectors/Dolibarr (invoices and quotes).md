# Dolibarr: invoices, quotes and customers

The assistant can read your Dolibarr: who owes you money, which invoices are late, which quotes are still
open, and where one customer stands. Ask « qui me doit de l'argent ? », « les factures impayées », « les devis
en cours » or « où en est le client Acme ? ».

It **only reads**. It creates, changes and sends nothing in Dolibarr: invoices and reminders stay with you.

## Answers without the model
« qui me doit de l'argent ? » and « les factures impayées » (written, or said to Talia) are answered straight
from Dolibarr, without asking the model: the number of unpaid invoices, what is left to collect and how many
are late, then a card of the late invoices. On the web app the late customers are named; on a chat app (Telegram, Signal…) they are named only
when the level is Internal, otherwise you get the totals.

Other questions (a customer, the quotes, the month's figures) go through the model, which calls the
`dolibarr` tool. What Dolibarr returns counts as written by others: an action asked right after needs your
approval.

## Setting it up
1. In Dolibarr, turn on the **API REST** module (Home → Setup → Modules).
2. Make a user with **read rights only** on invoices, quotes and third parties, and give it an API key
   (the user's card → API key).
3. In the assistant, **Settings → Connected accounts → Dolibarr**: Dolibarr's address (for example
   `https://erp.example.com`) and that key.

The address must be reachable from the assistant's server. With the « Europe only » lock, allow Dolibarr's
host on the Privacy page if it is not recognised.
