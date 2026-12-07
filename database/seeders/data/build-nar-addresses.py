"""
Builds the address extract the development seeders use to give made-up members fake but valid
addresses, from a Statistics Canada National Address Register release zip (such as 202606.zip).

Two levels of detail, marked in the `area` column:

  core   Ontario addresses whose mailing municipality is one of COMMUNITIES (Canada Post mailing
         names, all within about 50 km of Waterloo): every named street with at least one usable
         gap. This is where nearly all fake members live.
  outer  The rest of Ontario within RADIUS_KM of the lab: for each postal area (the first three
         characters of the postal code), up to STREETS_PER_AREA streets with a usable gap, picked
         at random with a fixed seed. Enough to place the occasional member who travels in from
         farther away (about 6% of real members), without carrying millions of addresses.

For every kept street, EVERY real street number is included (anywhere in Ontario under that
street name and municipality), because a seeder must check a fake number against all of them.
Apartment units are collapsed to a count per street number: fake units only go on fake numbers.
Coordinates come from the NAR Locations files.

A usable gap (same rules as seed step 6): two consecutive real numbers on the same side of the
street, 4 to MAX_GAP apart, both residential (building use 1 or 2), with the middle number unused
anywhere on the street. Unnamed streets and numbers that are not plain digits are skipped.

Usage: python3 -I build-nar-addresses.py 202606.zip nar-addresses.tsv.gz   (about 5 minutes)
Output columns are described in README-nar-addresses.md.
"""
import collections
import csv
import gzip
import io
import math
import random
import re
import sys
import zipfile

COMMUNITIES = """Kitchener, Waterloo, Cambridge, Conestogo, St. Jacobs, Elmira, Breslau, Bloomingdale, Heidelberg,
Floradale, West Montrose, Maryhill, Baden, Petersburg, New Hamburg, Wellesley, Linwood, Wallenstein,
Millbank, Ayr, Branchton, Plattsville, Drumbo, Bright, Princeton, Innerkip, Woodstock, Beachville,
Embro, Thamesford, Ingersoll, Tavistock, Shakespeare, Sebringville, Stratford, Milverton, Newton,
Listowel, Atwood, Monkton, Guelph, Eden Mills, Rockwood, Ariss, Morriston, Arkell, Puslinch, Fergus,
Elora, Belwood, Alma, Drayton, Moorefield, Palmerston, Arthur, Hillsburgh, Acton, Limehouse,
Campbellville, Carlisle, Freelton, Lynden, Millgrove, Rockton, Sheffield, Troy, Paris, Glen Morris,
St. George, Brantford, Mount Pleasant, Burford, Harley, Oakland, Scotland"""
LAB = (43.43784, -80.47707)  # 145 Bedford Rd, Kitchener
RADIUS_KM = 150
STREETS_PER_AREA = 5
SEED = 20261123
RESIDENTIAL = {'1', '2'}
MAX_GAP = 20

COLUMNS = ['area', 'postal_code', 'street_name', 'street_type', 'street_dir', 'municipality', 'civic_no',
           'civic_suffix', 'units', 'building_use', 'delivery_line', 'latitude', 'longitude']


def norm(s):
    return re.sub(r'[^A-Z ]', '', s.upper().replace('.', '')).replace('SAINT ', 'ST ').strip()


def km(lat, lon):
    la1, lo1, la2, lo2 = map(math.radians, (LAB[0], LAB[1], lat, lon))
    h = math.sin((la2 - la1) / 2) ** 2 + math.cos(la1) * math.cos(la2) * math.sin((lo2 - lo1) / 2) ** 2
    return 12742 * math.asin(math.sqrt(h))


def rows_of(z, prefix):
    for f in sorted(n for n in z.namelist() if n.startswith(prefix)):
        with z.open(f) as h:
            yield from csv.DictReader(io.TextIOWrapper(h, encoding='utf-8-sig', errors='replace'))


def street_of(r):
    return (r['MAIL_STREET_NAME'], r['MAIL_STREET_TYPE'], r['MAIL_STREET_DIR'], r['MAIL_MUN_NAME'])


def usable(r):
    return r['MAIL_STREET_NAME'].strip() and r['CIVIC_NO'].isdigit()


def has_gap(nums):
    """nums: {number: residential?} for one street."""
    for parity in (0, 1):
        side = sorted(x for x in nums if x % 2 == parity)
        for a, b in zip(side, side[1:]):
            if 4 <= b - a <= MAX_GAP and nums[a] and nums[b] and a + 2 * ((b - a) // 4) not in nums:
                return True
    return False


def main(zip_path, out_path):
    wanted = {norm(c) for c in COMMUNITIES.replace('\n', ' ').split(',') if c.strip()}
    z = zipfile.ZipFile(zip_path)

    # Pass 1: coordinates of every Ontario location within the radius.
    coords = {}
    for r in rows_of(z, 'Locations/Location_35'):
        lat, lon = r['BF_REPPOINT_LATITUDE'] or r['BG_LATITUDE'], r['BF_REPPOINT_LONGITUDE'] or r['BG_LONGITUDE']
        if lat and lon and km(float(lat), float(lon)) <= RADIUS_KM:
            coords[bytes.fromhex(r['LOC_GUID'].replace('-', ''))] = (lat, lon)
    print(f'locations within {RADIUS_KM} km: {len(coords):,}', file=sys.stderr)

    # Pass 2: every real number of every named Ontario street, and which streets reach the radius.
    numbers = collections.defaultdict(dict)    # street -> {number: residential?}
    near_areas = collections.defaultdict(set)  # outer street -> postal areas of its addresses in the radius
    found = set()
    for r in rows_of(z, 'Addresses/Address_35'):
        if not usable(r):
            continue
        street, n = street_of(r), int(r['CIVIC_NO'])
        nums = numbers[street]
        nums[n] = nums.get(n, False) or r['BU_USE'] in RESIDENTIAL
        mun = norm(r['MAIL_MUN_NAME'])
        if mun in wanted:
            found.add(mun)
        elif bytes.fromhex(r['LOC_GUID'].replace('-', '')) in coords:
            near_areas[street].add(r['MAIL_POSTAL_CODE'].replace(' ', '').upper()[:3])

    core = {s for s in numbers if norm(s[3]) in wanted and has_gap(numbers[s])}
    by_area = collections.defaultdict(list)
    for s in sorted(near_areas):
        if has_gap(numbers[s]):
            for area in near_areas[s]:
                by_area[area].append(s)
    rng = random.Random(SEED)
    outer = set()
    for area in sorted(by_area):
        pool = [s for s in by_area[area] if s not in outer]
        outer.update(rng.sample(pool, min(STREETS_PER_AREA, len(pool))))
    del numbers, near_areas

    # Pass 3: the rows of the kept streets, one per real street number.
    rows = {}
    for r in rows_of(z, 'Addresses/Address_35'):
        if not usable(r):
            continue
        street = street_of(r)
        if street not in core and street not in outer:
            continue
        key = ('core' if street in core else 'outer', r['MAIL_POSTAL_CODE'].replace(' ', '').upper(), street,
               int(r['CIVIC_NO']), r['CIVIC_NO_SUFFIX'])
        row = rows.setdefault(key, {'guid': r['LOC_GUID'], 'use': r['BU_USE'], 'units': 0, 'delivery': r['BU_N_CIVIC_ADD']})
        if r['APT_NO_LABEL']:
            row['units'] += 1
        if not row['delivery'] and r['BU_N_CIVIC_ADD']:
            row['delivery'] = r['BU_N_CIVIC_ADD']  # duplicates may differ; keep the one that has it
        if r['BU_USE'] in RESIDENTIAL:
            row['use'] = r['BU_USE'] if row['use'] not in RESIDENTIAL else min(row['use'], r['BU_USE'])

    written = collections.Counter()
    with gzip.open(out_path, 'wt', encoding='utf-8', newline='') as o:
        w = csv.writer(o, delimiter='\t', lineterminator='\n')
        w.writerow(COLUMNS)
        for (area, postal, street, n, suffix), v in sorted(rows.items(), key=lambda kv: (kv[0][0], kv[0][2][3], kv[0][2], kv[0][3], kv[0][4])):
            # Numbers of a kept street that lie beyond the radius keep blank coordinates.
            lat, lon = coords.get(bytes.fromhex(v['guid'].replace('-', '')), ('', ''))
            w.writerow([area, postal, *street, n, suffix, v['units'], v['use'], v['delivery'], lat, lon])
            written[area] += 1
    print(f'core: {len(core):,} streets, {written["core"]:,} rows; outer: {len(outer):,} streets in '
          f'{len(by_area):,} postal areas, {written["outer"]:,} rows', file=sys.stderr)
    missing = sorted(c for c in wanted if c not in found)
    if missing:
        print(f'WARNING: no usable addresses under these names: {", ".join(missing)}', file=sys.stderr)


if __name__ == '__main__':
    main(*sys.argv[1:3])
