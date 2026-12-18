# Dolibarr: invoices, quotes and customers

The assistant can read your Dolibarr: who owes you money, which invoices are late, which quotes are still
open, and where one customer stands. Ask « qui me doit de l'argent ? », « les factures impayées », « les devis
en cours » or « où en est le client Acme ? ».

It reads, and since 1.202.0 it also **prepares reminders** and **draft invoices**, always with your approval. It never
validates (gives the final number), sends, pays or deletes an invoice: that stays with you, in Dolibarr.

## Payment reminders
« relance les clients en retard » or « prépare une relance pour Acme »: the assistant reads the late invoices, groups
them by customer, and writes one email per customer (a friendly first reminder up to 15 days late, a clearer second
one up to 45 days, a formal one after), to the email address of the customer's card in Dolibarr. Each email is a
request you approve before it leaves, like any email the assistant sends.

## Draft invoices
« fais une facture en brouillon pour Acme : deux jours d'audit à 450 € HT » creates a **draft** invoice in Dolibarr,
after you approve the request, which shows the customer, each line and the totals. Dolibarr gives it a provisional
reference (PROV…); you check it, validate it and send it in Dolibarr. A « yes » said to Talia never creates one: the
approval is on screen. Drafts need a second key (below), so the reading key stays read-only.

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
4. For draft invoices (optional): a second Dolibarr user who may **create** invoices (not validate them), and its
   API key in *Dolibarr key for draft invoices*. Without it, the assistant reads and prepares reminders only.

The address must be reachable from the assistant's server. With the « Europe only » lock, allow Dolibarr's
host on the Privacy page if it is not recognised.
