# Address extract for fake members (NAR)

`nar-addresses.tsv.gz` is a small extract of the Statistics Canada **National Address Register**
(NAR). The development seeders use it to give made-up members addresses that are **fake but
valid**: a real street, in a real postal code and town, with a house number that does not exist.
Geocoding services place such a number between its real neighbours, so maps, heat maps and
distance reports behave as with real addresses, but no real home is ever used. It is the only
address data the seeders need: postal codes, towns and coordinates all come from it.

- **Source:** Statistics Canada, National Address Register, release 202606 (June 2026),
  catalogue 46-26-0002, https://www150.statcan.gc.ca/n1/en/catalogue/46260002
- **Licence:** Statistics Canada Open Licence, https://www.statcan.gc.ca/en/reference/licence.
  Contains information licensed under the Statistics Canada Open Licence. Adapted (filtered and
  summarised) from the original.
- **Built by:** `python3 -I build-nar-addresses.py 202606.zip nar-addresses.tsv.gz` (about
  5 minutes, a few GB of memory). Statistics Canada blocks automated downloads, so the release zip
  (1.7 GB) is downloaded by hand. No rebuild is planned: new streets add nothing for development
  data. The script is kept as the record of how the extract was made.
- **Size:** 2.1 MB compressed, 391,314 rows.

## What is in it

Two levels of detail, in the `area` column:

| Area | Covers | Streets | Rows | Postal codes |
|---|---|---|---|---|
| `core` | 75 Canada Post communities within about 50 km of Waterloo (list in the build script): every street with a usable gap | 8,253 | 305,813 | 24,816 |
| `outer` | The rest of Ontario within 150 km of the lab (145 Bedford Rd): up to 5 streets with a usable gap per postal area (first three characters), chosen at random with a fixed seed | 1,526 | 85,501 | 9,896 |

The core is where nearly all fake members should live. The outer level is for the few who travel
in from farther away (about 6% of real members: Toronto, Mississauga, Hamilton, London and so on).

A usable gap is two consecutive real numbers on the same side of the street, 4 to 20 apart, both
residential, whose middle number is unused anywhere on the street.

For every kept street, **every real street number is included** (anywhere in Ontario under that
street and municipality), because a seeder must check a fake number against all of them.
Apartment units are collapsed into a count per number.

## Columns (tab-separated, header row, UTF-8, gzip)

| Column | Meaning |
|---|---|
| `area` | `core` or `outer`, as above |
| `postal_code` | Mailing postal code, no space (`N2L3G1`) |
| `street_name` | Mailing street name, upper case as in the NAR (`KING`, `17`) |
| `street_type` | Canada Post type abbreviation (`ST`, `DR`, `SIDERD`), may be empty |
| `street_dir` | Direction (`N`, `W`, `NW`), may be empty |
| `municipality` | Mailing municipality, upper case (`KITCHENER`) |
| `civic_no` | Real house number |
| `civic_suffix` | Suffix such as `A` in 12A, may be empty |
| `units` | Number of apartment units at this number (0 for a house) |
| `building_use` | 1 residential, 2 partly residential, 3 non-residential, 4 unknown |
| `delivery_line` | Extra delivery information such as `RR 2` or `SS 515`, may be empty |
| `latitude`, `longitude` | Building representative point (WGS84). Empty for about 0.6% of rows: no location in the NAR, or a location more than 150 km away (a few NAR records place Kitchener addresses in eastern Ontario) |

A postal code's location, for distance reports, is the average of its rows' coordinates.

## Rules for using it (as in seed step 6)

1. Pick a street and a usable gap; the fake number is the middle one. Check it is not any real
   number on that street, with or without a suffix.
2. Put units only on a fake number, never on a real one, and not in rural postal codes (second
   character `0`).
3. Use the street's own municipality as the city, and add the street's delivery line for rural
   postal codes.
4. Present names in normal case with Canada Post abbreviations (`Wolfe's Crt`, `Conc 2`).
