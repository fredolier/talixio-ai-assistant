# Prospects and deadlines

Two parts of the Business pilot that the assistant keeps for you: the people to follow up, and the declarations you owe.

## Prospects to follow up
Tell the assistant about someone who might become a customer: « note Claire Dupont, de l'Atelier Dupont, comme
prospect : elle a demandé un devis d'hébergement ». It keeps a short pipeline: **new**, **contacted**, **replied**,
**signed up** (on a waiting list or a trial, for an online sale; since 1.242.0), **meeting**, **proposal**, then **won** or
**lost**, with the date of the next follow-up (a week after a first contact, three days after a reply, two weeks after a
sign-up, unless you give a date). « mes prospects » starts with the whole pipeline in one line: how many at each stage.

- « qui relancer ? » (written, or said to Talia) answers straight away, without the model: how many follow-ups are due,
  and who, on the web app or at the Internal level.
- « prépare les relances »: the assistant writes one short email per person from what is known (the notes, where they
  came from), and each email is a request you approve before it leaves. It then moves the prospect to its next stage.
- The follow-ups due also come in the daily point on what is left hanging (Settings → Daily point on what is left hanging).
- My agent team can look for new prospects (« demande à mon équipe de trouver dix agences web en Bretagne… »): what it
  finds is shown to you, and since 1.239.0 the companies it reports go into the prospects at the stage **new**, with the
  link they came from, once you have approved the mission. Nobody is written to; an address is kept only when the source
  published it. Since 1.245.0 the same goes for a mission given to the team by Claude (the Fleet connector): its
  companies come in once, with one notice.

## Administrative deadlines
In **Settings → Connected accounts → Business figures → Administrative deadlines**, list what you declare, for example
`URSSAF=monthly:last; TVA=monthly:24; CFE=yearly:12-15`:

- `monthly:24`: the 24th of each month (`last`: the last day), for the month before;
- `quarterly:last`: the last day of January, April, July and October, for the quarter before;
- `yearly:12-15`: once a year, on 15 December.

Each deadline comes in the daily point a week before and again the day before. « les échéances » reads them aloud.
With Dolibarr connected, each monthly or quarterly deadline shows what was invoiced over its period, excluding and
including tax: a help to fill in the form, not the figure to declare (a micro-enterprise declares what it collected).

**The assistant never declares, pays or signs.** You do it yourself on the official site (urssaf.fr, impots.gouv.fr).

## Payment reminders, once a week at most
An invoice whose reminder was prepared is left out of the next reminders for a week, so a customer is not reminded
twice in a few days. To remind again anyway, ask for it (« relance Acme quand même »).
