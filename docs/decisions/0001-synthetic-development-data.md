# 0001: Synthetic development data

Status: proposed
Date: 2026-12-07
Author: Cam Turner

## Context

Since kOS began, development installs have been filled by `php artisan db:seed`. It creates about
130 random factory members, one login per role (`superuser-dev@kwartzlab.ca` and three others),
8 placeholder gatekeepers ("Band Saw", "Door 1" and so on), and random key fobs, skills and links.
Every date is "a week or two ago".

It served us well for a while, but where we are going we need more comprehensive synthetic data.
The work ahead is mostly about history and about who may see what: the dashboard and lab activity,
reports, membership status over time, training and tool authorizations, team roles, and the audit
log. Against the old seed, all of that is empty or meaningless:

- no teams, team leads or trainers, and no authorizations;
- no door or tool swipes, so the dashboard and gatekeeper reports have nothing to show;
- no history: no applications moving to membership, no hiatus or leaving, no audit entries;
- nothing that looks like the lab's real teams, doors, tools, roles or application form;
- one login per role, which doesn't show what a real member, trainer or team lead sees.

Developers can't use real member data, and production data must never be copied to a development
machine. The data has to be made up, but it has to behave like kwartzlab.

## Options

1. **Keep `db:seed` and add more factories.** Small and familiar. But random rows don't add up to a
   history: dates, statuses, swipes and authorizations wouldn't agree with each other, and every
   new feature would need its own hand-made data.
2. **A cleaned copy of production.** The most realistic. But it is still real people's
   activity, it is hard to clean thoroughly enough to hand to every developer, and it can't be
   shared publicly with the code. Ruled out.
3. **A large fixed dump of made-up data.** Easy to load and the same for everyone. But it is
   frozen: no way to add months, try other settings, or keep it current as kOS changes, and it
   would add a big file to the repo with every change.
4. **A small fixed base seed, plus a simulator that builds the history on top of it.** The base
   seed is the lab's real setup (teams, doors, tools, roles, the application form) with 28
   made-up founders who have named roles. The simulator lives through the years one hour at a
   time through the app's own models, so every table and the audit log agree with each other. Its
   settings are aggregate statistics about kwartzlab (rates and distributions, no member's
   records). The most work to build and maintain.

## Decision

Option 4: the base seed (#150) and the data synthesizer (#152). Docker loads the base seed instead
of running `db:seed`. `devseed:generate` and the Generate data page build the history, and Roll
back data undoes it from any day so it can be generated again.

Because it writes data in bulk, it is kept out of production by several independent checks:
- an environment allowlist;
- an explicit `SYNTHETIC_DATA_TOOLS=true` opt-in;
- production host, server and database names;
- the base seed's mark in the database.

Production also checks itself: `deploy.sh` runs `synthetic:check`, which reports any synthetic
data it finds, counts only.

## Consequences

- **Easier:**
  - Features that depend on history, swipes, trainings or permissions can be built and tested
    against data that looks like the lab.
  - The named founders make testing permissions realistic. Hannah Brooks is a board chair with
    developer tools, not a superuser.
  - Everyone starts from the same data, and the same seed gives the same history.
- **Harder:**
  - The synthesizer is about 5,000 lines of PHP to maintain.
  - A new feature that creates data should teach the synthesizer to make it, or its pages will be
    empty in development.
  - The settings drift from reality over time and need recalibrating now and then. A tool that
    reads aggregate statistics from production to do this may come later.
  - A full history from 2018 takes a while to generate. It can be built in pieces.
- **To communicate:**
  - **To developers:** the `*-dev@kwartzlab.ca` logins are gone from new installs; use the founders
    (see the README). Existing local databases are left alone until they are reset.
  - **To members:** nothing changes. Production only gains the deploy check and a line on the
    developers' Environment info page.
