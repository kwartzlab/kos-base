"""
Builds address-pool.tsv.gz: a fixed pool of fake but valid home addresses for generated members,
with each one's straight-line distance to the lab.

The seed generator draws its members' addresses from this pool, so it never needs the large
NAR extract at run time. Same rules as the founders (pick-founder-addresses.py): a real street
in a real postal code, with a house number in a gap between two real residential neighbours on
the same side of the street, and used nowhere on that street. Distances follow where kwartzlab's
members actually live (board statistics question 7, 3 km bands, 31 October 2026): a band is
drawn first, then a postal code in it, in proportion to its residential addresses. No address is
used twice, and none matches a founder's.

Usage: python3 -I build-address-pool.py nar-addresses.tsv.gz address-pool.tsv.gz [COUNT]
       (run from this folder; COUNT defaults to 6000; same input gives the same file)
"""
import collections
import csv
import gzip
import importlib.util
import math
import os
import random
import re
import sys

SEED = 20180101
LAB = (43.43784, -80.47707)          # 145 Bedford Rd, Kitchener
# Members per 3 km band from the lab (question 7): 0-3, 3-6, ... 21-24 km, then farther.
BANDS = [93, 46, 100, 10, 11, 7, 4, 10, 22]

here = os.path.dirname(os.path.abspath(__file__))
spec = importlib.util.spec_from_file_location('picker', os.path.join(here, 'pick-founder-addresses.py'))
picker = importlib.util.module_from_spec(spec)
spec.loader.exec_module(picker)


def km(a, b):
    lat = math.radians((a[0] + b[0]) / 2)
    dx = math.radians(b[1] - a[1]) * math.cos(lat) * 6371
    dy = math.radians(b[0] - a[0]) * 6371
    return math.hypot(dx, dy)


def founder_addresses():
    text = open(os.path.join(here, 'founders.php'), encoding='utf-8').read()
    return set(re.findall(r"'address' => '((?:[^'\\]|\\.)*)'", text))


def main(extract, out, count):
    numbers = collections.defaultdict(set)
    residential = {}
    by_postal = {'core': collections.defaultdict(lambda: collections.defaultdict(set)),
                 'outer': collections.defaultdict(lambda: collections.defaultdict(set))}
    weights = {'core': [], 'outer': []}
    coords = collections.defaultdict(list)
    for r in csv.DictReader(gzip.open(extract, 'rt', encoding='utf-8'), delimiter='\t'):
        street = (r['street_name'], r['street_type'], r['street_dir'], r['municipality'])
        n = int(r['civic_no'])
        numbers[street].add(n)
        residential[(street, n)] = residential.get((street, n), False) or r['building_use'] in ('1', '2')
        if r['latitude']:
            coords[r['postal_code']].append((float(r['latitude']), float(r['longitude'])))
        if r['postal_code'][1] == '0' or not street[0].strip():
            continue
        by_postal[r['area']][r['postal_code']][street].add(n)
        if r['building_use'] == '1':
            weights[r['area']].append(r['postal_code'])

    def gaps(area, postal):
        found = []
        for street, nums in sorted(by_postal[area][postal].items()):
            for parity in (0, 1):
                side = sorted(x for x in nums if x % 2 == parity)
                for a, b in zip(side, side[1:]):
                    if 4 <= b - a <= 20 and residential[(street, a)] and residential[(street, b)]:
                        mid = a + 2 * ((b - a) // 4)
                        if mid not in numbers[street]:
                            found.append((street, mid))
        return found

    centres = {}
    for postal, c in coords.items():
        centres[postal] = (sum(p[0] for p in c) / len(c), sum(p[1] for p in c) / len(c))
    band_of = lambda d: min(int(d // 3), len(BANDS) - 1)
    in_band = collections.defaultdict(list)          # band -> [(area, postal)] weighted by residences
    for area in ('core', 'outer'):
        for postal in weights[area]:
            if postal in centres:
                in_band[band_of(km(LAB, centres[postal]))].append((area, postal))

    rng = random.Random(SEED)
    taken = founder_addresses()
    pool = []
    cache = {}
    while len(pool) < count:
        band = rng.choices(range(len(BANDS)), weights=BANDS)[0]
        area, postal = in_band[band][rng.randrange(len(in_band[band]))]
        key = (area, postal)
        if key not in cache:
            cache[key] = gaps(area, postal)
        options = [o for o in cache[key] if o not in taken]
        if not options:
            continue
        street, number = options[rng.randrange(len(options))]
        taken.add((street, number))
        line = f"{number} {picker.street_line(*street[:3])}"
        if line in taken:
            continue
        taken.add(line)
        pool.append((line, picker.nice(street[3]), f"{postal[:3]} {postal[3:]}", f"{km(LAB, centres[postal]):.1f}", area))

    with gzip.open(out, 'wt', encoding='utf-8', newline='') as f:
        f.write('address\tcity\tpostal\tkm\tarea\n')
        for row in pool:
            f.write('\t'.join(row) + '\n')
    dist = sorted(float(r[3]) for r in pool)
    share = lambda limit: sum(d <= limit for d in dist) / len(dist)
    print(f"wrote {out}: {len(pool)} addresses; within 3 km {share(3):.0%}, 5 km {share(5):.0%}, 15 km {share(15):.0%}, "
          f"24 km {share(24):.0%} (question 7: 31%, -, 86%, 93%)")


if __name__ == '__main__':
    main(sys.argv[1], sys.argv[2], int(sys.argv[3]) if len(sys.argv) > 3 else 6000)
