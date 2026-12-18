# Visibility figures: site, LinkedIn, GitHub

The assistant keeps the Business pilot's visibility figures month by month and compares them to your targets.
Ask « les chiffres de visibilité » or « où en est la visibilité ? », in writing or out loud to Talia. The answer comes
straight from the figures, without asking the model. For example: « This month: 312 unique visitors on the site (target
800), 8 000 LinkedIn impressions (target 20 000), 25 GitHub stars. »

## Where the figures come from
- **The site:** its own figures. The site kit counts the visits on the site's machine, from its web server's access log,
  with no cookie and without keeping any address: page views, and visitors counted once a day each (a month's visitors are
  the sum of its days). The assistant reads them once a day from the site's statistics address with a read-only token,
  along with the five most read pages.
- **LinkedIn:** you say the figure. LinkedIn opens its member post analytics to approved tools only, so you read the
  number in LinkedIn and say or write « impressions LinkedIn : 4 200 ». You can add « cette semaine » or « la semaine
  dernière »; said on a Monday with neither, it counts for last week. The month adds up its weeks. With a LinkedIn
  target set, a notification asks for last week's figure on Monday at 09:00, unless you already gave it.
- **GitHub:** the stars of the public repositories you list, summed, read once a day.

## Setting it up (Settings → Connected accounts → Business figures)
- **Site statistics address** (for example `https://www.talixio.com/_stats`) and **Site statistics token**: the
  read-only token the site's install printed, not the publishing secret.
- **Monthly targets**, for example `site_visitors=800; linkedin_impressions=20000; github_stars=50`.
- **Repositories whose stars count**, for example `fredolier/talixio-ai-assistant`.

The model can read the same figures (tool « visibility »), to compare them or put them in a report. Nothing is
published or sent from here: publishing stays with the team's `publish` pack.
