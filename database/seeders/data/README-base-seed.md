# Development base seed

`base-seed.sql` is the data every development install starts with, before any generated
history: kwartzlab's teams, doors and tools, roles and permissions, the membership application
form, and 28 made-up **founders**. It is data only: load it into an empty database right after
`php artisan migrate`.

| File | What it is | Edit it? |
|---|---|---|
| `organization.php` | The start date, teams, gatekeepers (4 doors, 30 tools), roles and permissions | Yes, then rebuild |
| `application-form.json` | The New Member Application form (fields as they are in use) | Yes, then rebuild |
| `founders.php` | The founders: names, made-up addresses, roles, teams led, tools trained | Yes, then rebuild |
| `base-seed.sql` | The result | No, it is generated |
| `build-base-seed.sh` / `.php` | Builds `base-seed.sql` in a throwaway database through the app's models | |
| `verify-base-seed.sh` / `.php` | Loads it after a fresh migrate, checks it, logs in as founders | |
| `pick-founder-addresses.py` | Picks fake but valid addresses for new founders from `nar-addresses.tsv.gz` | |

## Rebuilding

```
database/seeders/data/build-base-seed.sh     # about 25 seconds; same input gives the same file
database/seeders/data/verify-base-seed.sh    # about 35 seconds
```

Both need Docker, the `kos-base_data-network` network and a running app container with this
checkout at `/app` and its vendor installed (default `kos-l10-test`; pass another name as the
first argument). They start and remove their own throwaway MySQL; no other database is touched,
and the PHP scripts refuse to run against any database but their own.

## What is in it

Everything is dated on the start date (2018-01-01), a few seconds apart, as if the founders set
the lab up that morning. Every row has the audit entry the app would write, tagged `devseed:base`
(the generator tags its own entries differently, which is how it finds where it left off).

- **Founders**: active from the start date and never changed by the generator. User id = member
  number = 1 to 28. Emails `first.last@example.com`, password `secret` (bcrypt cost 12, so logging
  in does not rehash it). Phone `000-000-0000`. Addresses are real streets with house numbers
  that do not exist. Each has one key fob: the raw fob code is the member number as 10 digits
  (`0000000001` for founder 1); kOS stores its md5.
- **Ids**: numbered from 1 with no gaps, so they do not match production. Teams: Board of
  Directors 1, IT Team 2, then the rest alphabetically. Gatekeepers: the 4 doors are 1 to 4
  (Members Entrance 1), then the tools grouped by team in team order and sorted by name (a tool
  without a team would come last). kOS finds doors by their type, never by id. Auth keys are made
  from the seed, so they are the same on every install; IP addresses are `10.0.0.1xx`.

**Hannah Brooks is the default testing persona** (`hannah.brooks@example.com`, password
`secret`): board chair, and the only holder of the **Developers** role (`[dev] tools`: the
DEVELOPMENT menu, /devinfo and the synthetic data tools). She is deliberately *not* a superuser,
so testing as her shows what a real board member sees. Marcus Webb (8) is the superuser.
Developers is the one role that is not in production's list.

| # | Founder | Roles | Leads | Trains |
|---|---|---|---|---|
| 1 | Hannah Brooks | BoD (chair), Key fob assigners, Developers | Board of Directors | |
| 2 | Owen Pereira | BoD, Key fob assigners | Communications | |
| 3 | Mei Lin Zhao | BoD, Key fob assigners, Approved Trainers | | MIG and TIG welders |
| 4 | Lena Fischer | BoD, Key fob assigners, Approved Trainers | | Wood lathe |
| 5 | Sam Delacroix | BoD | | |
| 6 | Ravi Kapoor | BoD (treasurer) | | |
| 7 | Priya Nair | BoD (secretary) | | |
| 8 | Marcus Webb | Superusers | IT Team | |
| 9 | Jun Tanaka | | Electronics Team | |
| 10 | Elena Petrova | Approved Trainers | Metal Shop | Bridgeport mill, both metal lathes |
| 11 | Tomás Herrera | Approved Trainers | Wood Shop | Table saw, sander, both jointers |
| 12 | Grace Oyelaran | Approved Trainers | Laser Team | Both laser cutters |
| 13 | Aisha Rahman | Approved Trainers | 3D Printing | 3D printers |
| 14 | Dan (Daniel) Kowalski | Approved Trainers | CNC Routers | Both CNC routers |
| 15 | Fatima Haddad | Approved Trainers | Textiles | Sewing machine, serger, coverstitch |
| 16 | Liam O'Connor | Approved Trainers | Blacksmithing | Blacksmithing |
| 17 | Nadia Bouchard | Approved Trainers | Which Craft Team | Clicker press |
| 18 | Kwame Mensah | Approved Trainers | Pottery | Kiln, pottery area |
| 19 | Sofia Rossi | Approved Trainers | Facilities & Consumables | Pallet lift |
| 20 | Ingrid Larsen | | Storage and Studios | |
| 21 | Chloe Dubois | | Kitchen | |
| 22 | Yusuf Demir | Key fob assigners | Events & Engagement | |
| 23 | Anika Shah | Key fob assigners | Safety | |
| 24 | Leila Karimi | Bookkeeper | Grant Writing | |
| 25 | Noah Bergstrom | Approved Trainers | | Walking foot machine, embroidery |
| 26 | Zoe Martin-Leblanc | Approved Trainers | | CNC mill |
| 27 | Thanh Nguyen | Approved Trainers | | Stained glass, glass work |
| 28 | Liv (Olivia) Grant | Approved Trainers | | Lapidary, gold and silver smithing |

The other board members are SMEs on the Board of Directors team. Every trainer is authorized on
what they train. Who holds what follows the patterns in kwartzlab's own data (see the comment at
the top of `founders.php`).
