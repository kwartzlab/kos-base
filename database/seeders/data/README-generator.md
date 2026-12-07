# The development data generator

`php artisan devseed:generate` fills a development database with made-up lab history. It does not
invent people with ready-made histories: it **simulates the lab one hour at a time**, starting from
the founders in the base seed (see `README-base-seed.md`) on 1 January 2018, and writes what happens
through the app's own models, so every table and the audit log look as the app would leave them.

Each run prints a log of what happened, in time order:

```
2025-10-03 19:50  Aisha Rahman starts a kiln firing of about 36 hours, timed for the cheaper overnight and weekend electricity
2025-10-06 14:43  Nadia Bouchard arrives through the Members Entrance to use the laser cutter for about 3 hours
2025-10-06 19:00  Pottery night in the pottery studio, hosted by Kwame Mensah and Morris Sanford: 8 more members
2025-10-07 08:52  Andreane Rutherford asks on Slack to be trained on the Metal Shop (Jewelry) - Gold and Silver Smithing; a trainer volunteers for 2025-10-15
2025-10-07 18:09  Planned training: Fatima Haddad meets Ima Hills to train them on the Sewing machine Janome P6700 (arranged on Slack)
2025-10-07 18:31  Rosendo Batz arrives through the Members Entrance to help with Tuesday open night
2025-10-07 18:49  Fatima Haddad authorizes Ima Hills on the Sewing machine Janome P6700
2025-10-07 19:42  Interview: Vesta Halvorson (he/him) of Kitchener, interviewed by Caitlyn Hoppe, Branson Becker and Rosendo Batz
2025-10-07 20:21  Tomás Herrera trains Hollis Ritchie on the Wood Shop - Table Saw (on the spot, while both are in)
2025-10-30 19:18  Group training on the 3D printers: Drake Okuneva trains Destini Grady, Chesley Bashirian, Shawn Durgan and Amely Nader
```

## Running it

```sh
php artisan devseed:generate                    # from where the last run stopped (or 2018-01-01) up to now
php artisan devseed:generate --days=30          # one more month
php artisan devseed:generate --until=2020-06-01 --quiet-log --log=storage/logs/devseed.log
php artisan devseed:generate --days=14 --set=visiting=0.8 --set=growth=6   # with two sliders moved
```

**Suggested for a long run** (a first run from 2018 prints hundreds of thousands of lines): keep
the screen to one progress line a month and send the full log to a text file, to read or search
afterwards:

```sh
php artisan devseed:generate --quiet-log --log=storage/logs/devseed.log
grep "kiln" storage/logs/devseed.log           # for example: every kiln firing
```

`--log` appends, so a later run adds to the same file; delete it first for a fresh log. The
Generate data page always shows the full log (the last 5,000 lines on screen, with a button to
download all of it).

- It only runs where the synthetic data guard allows it (`config/synthetic.php`): an allowed
  environment (local, development, dev, testing), `SYNTHETIC_DATA_TOOLS=true` in `.env`, no
  production host, server or database name, and a database carrying the base seed's mark with no
  more than 25 real-looking email addresses. It never sends mail or Slack messages.
- `--set=name=value` moves one of the Generate data page's sliders for this run (the names are in
  the `sliders` block of `devseed-config.php`). Four of them scale a calibrated setting rather than
  set a value, so the result is approximate; `devseed:calibrate` measures what a setting gives.
- Only one generate or rollback runs at a time on a server (`storage/app/devseed/run.lock`).
- It carries on from where it stopped (`storage/app/devseed/marker.json`, per database), so the
  history can be built in pieces or topped up later. The same seed (`--seed`, default
  `random_seed` in `devseed-config.php`) gives the same history. Running in pieces comes close to
  one long run, but what is only in the generator's memory ends with a run: visits still going
  (see below), and follow-up visits planned for after it.
- **Synthetic and real data.** Everything the generator writes is *synthetic*: its audit entries
  are tagged `devseed:gen` (the base seed's are `devseed:base`), and its swipes carry
  `{"synthetic":"devseed:gen"}` in `meta_data`. Anything made by using kOS (logins, a training
  granted by hand, their audit entries) is *real*. Only audit entries written by the generator's
  own process during a simulated day are tagged, so someone using kOS during a run stays real.
- To start again: reload the base seed (migrate fresh, load `base-seed.sql`) and delete the marker.

## What happens each hour

**Visits.** Each day, every active member rolls whether they come in. How keen they are comes from
the real spread of visit days a year. Five things change it:
- **Season and weekday:** the real patterns.
- **Bursts:** a random monthly mood, because people come in bursts.
- **Fading:** keenness fades over a membership.
- **New members:** they come in more often at first.
- **Distance:** members who live more than 15 km away come in less.

About 5% of members are studio holders or run a small craft business from the lab. They come on
weekdays, roughly 9 to 5, for 15 to 20 hours a week. They are often major volunteers: much likelier
to become trainers, join teams and come to Tuesday nights.

A visit has an arrival time (the real arrival-hour pattern), a goal, a length, and its swipes:
- **Goal:** why they came, picked when they arrive among the goals open to them, by weight
  (`goals` in `devseed-config.php`): work in the wood shop, use the laser cutter for about 3
  hours, start a long 3D print (and collect it the next day), hang out with friends on a Tuesday
  evening, co-work on a weekday (small businesses), restock the kitchen (Kitchen team), pick up
  materials (in and out a few times), and so on: about 35 goals, from every tool and team. Some
  are open only to members trained on certain tools, on certain teams, or on certain days and
  hours. The goal sets how long the visit lasts and which tools are swiped. The weights are
  guesses, to adjust as real data comes in. The number of visits does not depend on goals.
- **Doors:** the entry door follows the real split of swipes between the doors. Members within
  5 km sometimes cycle in, through the Blacksmithing door. Members also step out and back in, and
  a fob is occasionally refused. On Tuesday evenings (19:00 to 21:00) the Front Door is open, and
  about 15% of members arriving then walk in without swiping. About 2 or 3 times a week, across
  the lab, a member forgets their fob at home and someone lets them in; without it they cannot
  start a tool that has a device.
- **Tools:** the goal's sessions, on its tools that have a device and that the member is trained
  on, and now and then a refused swipe on a tool they are not trained on. Many tools (pottery,
  textiles, jewellery, the wood lathe) have no device: a visit for them leaves only door swipes.

**Not everything in the log is in the database.** kOS has no swipe out, so a member leaving is
only in the generator's memory, as are a visit's goal, a member without a fob coming in behind
someone, the board's approval of an application, planned gatherings, and the requests and
sessions behind planned trainings. The generator uses them to decide what happens next (who is in
the building to train, interview or use a tool). The log does not say which lines are recorded;
the "What can happen in a run" card on the Generate data page marks what is not. At the end of every run,
everyone still in the building leaves in the last minute, so the next run starts with nobody in.

**Training.** The number of tools each person wants to learn comes from the real spread. Training
happens in three ways:
- **On the spot:** people in the building at the same time meet. A trainer trains a member who is
  present, not yet trained on one of the trainer's tools, and wants to learn more tools.
- **Planned:** half the time (`planned_training.share`) a training that would start on the spot
  is planned instead: the member asks on Slack, and 2 to 10 days later a trainer of the tool (any
  of them, at random) meets them at the lab, on a weekday evening or a weekend day. They arrive
  within 30 minutes of each other; the trainer starts the tool, trains for 30 to 60 minutes,
  authorizes the member, and the member tests their fob on the tool. The request and the session
  are not recorded (nothing goes in `training_sessions` yet); the authorization and the swipes
  are. If the member or every trainer is busy that day, it does not happen.
- **In groups:** every Thursday at 19:00 once the lab has 250 active members, a printer trainer
  trains 4 members on the 3D printers; every Saturday at 11:00 once it has 200, a laser trainer
  trains 1 to 3 on both laser cutters. Seats go to members who want to learn more tools, newer
  members first. A trainer at the board meeting does not train that week; another trainer of
  the tool does, if one is free.

Group seats go mostly to members who are coming in at the moment anyway. Which tools people learn
follows from which trainers they meet, so every tool is about equally popular. A member trained on
a tool for 6 months or more may become a trainer too, up to 7 per tool: on the spot, while working
alongside a trainer, or (half the time) by asking and being mentored at a planned session.
Using the kiln is a group effort, so no more than 10 active members are trained on it at a time
(`max_trained`): no one else is trained on it until someone leaves.

**Planned gatherings.** Who comes is added to the day's visits; a member already coming in that day
comes for this instead. Only their swipes are recorded.
- **Board meeting:** the first Thursday of the month, 19:00 to 22:00. Every director comes in
  person, with 3 to 7 team leads and trainers.
- **Pottery night (Mondays) and textiles night (Wednesdays):** 19:00 to 22:00. Members trained
  on those tools, or on those teams, come now and then. Pottery night is hosted by the Pottery
  leads (most weeks) and at least two pottery trainers (if not enough are free, then fewer; with
  none, there is no pottery night that week). The studio holds about 10, hosts included.
- **Weekend workshop:** the second Saturday of the month, 13:00 to 16:00. A trainer leads 4 to 8
  members on one of their tools.
- **Lab cleanup day:** the first Saturday of May and of November, 10:00 to 14:00.
- **Kiln firings:** every other Friday a member trained on the kiln comes in around 19:00 to
  19:40, loads it, and starts a firing of about 36 hours at about 20:00, for the cheaper
  overnight and weekend electricity. On Sunday, once it has cooled, another member trained on it
  unloads it. The kiln has no gatekeeper device, so only their door swipes are recorded.

**Tuesday open nights.** In the first years most founders come every Tuesday and do the
interviewing. Over time, members who make Tuesdays their thing (the regulars) take over, and
founders only host; one founder is always there. Other members' ordinary Tuesday visits are scaled
down (`tuesday.ordinary_visit_scale`) so that, with the open night on top, Tuesday's share of
visit days matches the real 19.5%.

**Joining.**
- **Interviews:** every Tuesday from 19:30 to 21:00. The number is that year's real interview
  count, by month, plus or minus one: about 1 a week in 2018, about 4 by 2025, with a peak each
  October. The three interviewers are members in the building at the time who have been members
  for at least 3 months, or new members at their orientation that evening, who often sit in.
- **Decision:** the board decides 5 days later. Very few are declined.
- **Joining:** most approved applicants join at their new member orientation, on a Tuesday
  evening a week or more after the interview: they come in through the Front Door, get their key
  fob, and stay for the evening. About 11% pay and become members but do not come for their
  orientation. Some come on a later Tuesday in their first 90 days; the rest (about 8.7% of new
  members, as in the real data) never get a fob, never come in or get trained, and are much
  likelier to leave after 90 days. Approved applicants who never join are closed as abandoned.
  A few applicants are former members returning.
- **Records:** names come from Faker (en_CA). Emails are `@example.com` and the phone is always
  `000-000-0000`. Addresses come from `address-pool.tsv.gz`: real streets with house numbers that
  do not exist, spread by distance like the real members. The written answers are one sentence of
  filler text.

**Each night (01:00).** Each active member may start a hiatus, leave, or be suspended:
- **Last visit:** leaving and hiatus get more likely the longer it has been since the member's
  last visit, using the pattern measured in the real data.
- **Tenure:** members who have stayed 2 years leave less often, and after 5 years almost never
  (the lab becomes like family).
- **Ending:** hiatuses end on their date, and most members come back; suspensions end too.
- **Other changes:** a few members change their password or replace a lost fob, and trainers
  occasionally remove an authorization.

## The Generate data page

**Development > Generate data** (`/dev/generate`) does the same as the command, from the browser:
- **Who:** members with the developer tools permission (`[dev] tools`) and superusers.
- **Where:** only where the synthetic data guard allows it. Elsewhere the page and its menu entry
  do not exist.
- **Window:** it shows where the last run stopped, and generates up to now, for a number of days
  or hours, or up to a date. More than `web_warn_days` (14) days in one run asks for confirmation.
- **Sliders:** one per `sliders` entry in `devseed-config.php`, starting at the config's values.
  Your choices are kept in a cookie on that browser; **Reset to config** clears it. The page
  never writes the config file.
- **Log:** streamed as the run goes, with a bold header as each day begins ("Sunday, December 6,
  2026 begins..."). The page shows the last 5,000 lines and offers the full log as a download (the
  lines only, without the day headers).
- **What can happen in a run:** a card listing every action the generator knows, with its chance
  at the current settings and what it writes to the database, and the kOS records it never makes
  (the gaps to fill). It comes from `app/DevSeed/Repertoire.php`: update that when the simulator
  learns something new.

## Rolling back

**Development > Roll back data** (`/dev/rollback`) or `php artisan devseed:rollback --to=YYYY-MM-DD`
removes the data from the start of a day (lab time) up to the last generated hour, and moves the
marker back, so that stretch can be generated again with other settings, as often as needed:

```sh
php artisan devseed:rollback --to=2026-11-01               # lists what goes, asks, then rolls back
php artisan devseed:rollback --to=2026-11-01 --keep=KEY    # keep a real record (KEY from the list)
php artisan devseed:rollback --to=2026-11-01 --everything  # go back in time: real records too
```

- **Whole days only, from the end:** no gaps in the middle, and never before the start date.
- **Synthetic data always goes.** Changes are undone from the audit log, newest first: rows the
  generator made are deleted, rows it changed get their old values back, rows it deleted are put
  back. Its swipes go by their tag.
- **Real records made since** (by using kOS) are listed and removed too, unless you untick one
  (`--keep` on the command line). One that cannot exist without a removed record (a flag on a
  member who is removed, something done while logged in as one) always goes.
- **Go back in time** removes every record from that day on, real or synthetic, as if the
  database had been loaded then.
- **No garbage:** it runs in one transaction and then checks that nothing points at a removed
  record (`app/DevSeed/References.php`, standing in for the foreign keys kOS does not have). If
  anything would, nothing changes, and the records are named.
- **Limits:** rows a device updates in place (`gatekeeper_statuses`) have no audit trail, so only
  rows made after the day are removed; their updates stay. kOS stores timestamps in lab time,
  except swipes' `created_at`, which is UTC as the devices send it; the rollback allows for both.

Checked on MySQL 8 with a full history: rolling back one month gives back the database exactly
as it was on that day, and rolling back to the start date leaves exactly the base seed.

## Settings and calibration

All the numbers are in `devseed-config.php`:
- **Measured statistics:** most of the file, taken from the real data.
- **`simulation` section:** how the simulation behaves. Nothing measures these directly, so they
  started as guesses.

`php artisan devseed:calibrate` runs the whole history in memory (about 30 seconds, no database)
and compares it with the real statistics. With `--write` it tunes the settings marked CALIBRATED
until the simulated lab matches. It saves them in `devseed-calibrated.php`, which overrides the
guesses; delete that file to go back to them. To see a stretch of the log without a database, use
`--sample=2024-10-08:3` (3 days from 8 October 2024).

Known differences from the real data:
- **Start:** the simulated lab starts in 2018 with 28 founders. The real one also has members from
  before 2018, who rarely leave, so the real membership's overall leaving rate is lower.
- **Pending applications:** the real data has more applications left open.
- **COVID closure:** not simulated, beyond the lower interview numbers in 2020 and 2021.
- **3D printers:** the base seed gives them a gatekeeper device, which production is about to get,
  so the generated data has printer sessions and test swipes.
- **Tool popularity:** every tool is about equally popular, so the Table Saw has far fewer
  sessions than the real one (`devseed:calibrate` shows sessions a month next to the real figures).

## Files

| File | What it is |
|---|---|
| `devseed-config.php` | The measured statistics and the simulation settings |
| `devseed-calibrated.php` | Tuned simulation settings (written by `devseed:calibrate --write`) |
| `address-pool.tsv.gz` | 6,000 made-up addresses with their distance to the lab (`build-address-pool.py`) |
| `application-form.json` | The new member application form |
| `placeholder-photo.png` | Every generated member's photo, copied per member (when present) |
| `tests/Synthesizer/` | Its tests, a suite of their own: `vendor/bin/phpunit --testsuite Synthesizer` (not in the default run; see its README) |
| `app/DevSeed/` | The simulation: `Simulator`, `Person`, `Rng`, the writers, `Calibration`; `Runner` (one run, shared by the command and the page), `Sliders`, `SyntheticDataGuard`, `Rollback`, `References` |
