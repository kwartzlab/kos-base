"""
Picks fake but valid home addresses for the founders, from nar-addresses.tsv.gz.

Run once when the founders roster changes; paste the output into founders.php. Repeatable: the
same seed and member numbers give the same addresses.

Usage: python3 -I pick-founder-addresses.py nar-addresses.tsv.gz COUNT

Rule (as for the anonymized data): a real street in a real postal code, with a house number in a
gap between two real residential neighbours on the same side of the street (4 to 20 apart), and
used nowhere on that street. Founders live in the core area (about 50 km of Waterloo), drawn in
proportion to where the extract's residential addresses are, so most land in Kitchener, Waterloo
and Cambridge. Units and rural route lines are left out to keep the roster simple.
"""
import collections
import csv
import gzip
import random
import re
import sys

SEED = 20180101
KEEP_UPPER = {'II', 'III', 'IV', 'N', 'S', 'E', 'W', 'NE', 'NW', 'SE', 'SW'}


def word_case(w):
    if w in KEEP_UPPER or re.fullmatch(r'\d+[A-Z]?', w):
        return w
    if re.fullmatch(r'\d+(ST|ND|RD|TH)', w):
        return w.lower()
    parts = re.split(r"([-'’])", w)
    out = []
    for i, p in enumerate(parts):
        if p in "-'’" or not p:
            out.append(p)
        elif p == 'S' and i > 0 and parts[i - 1] in "'’":
            out.append('s')
        elif p.startswith('MC') and len(p) > 2:
            out.append('Mc' + p[2:].capitalize())
        else:
            out.append(p.capitalize())
    return ''.join(out)


def nice(text):
    return ' '.join(word_case(w) for w in text.split())


def street_line(name, typ, direction):
    n, t = nice(name), nice(typ) if typ else ''
    s = f'{t} {n}' if t and name.isdigit() else f'{n} {t}'.strip()
    return f'{s} {direction}'.strip()


def main(extract, count):
    numbers = collections.defaultdict(set)   # street -> every real number on it
    residential = {}
    by_postal = collections.defaultdict(lambda: collections.defaultdict(set))
    rows = []
    for r in csv.DictReader(gzip.open(extract, 'rt', encoding='utf-8'), delimiter='\t'):
        street = (r['street_name'], r['street_type'], r['street_dir'], r['municipality'])
        n = int(r['civic_no'])
        numbers[street].add(n)
        residential[(street, n)] = residential.get((street, n), False) or r['building_use'] in ('1', '2')
        if r['area'] != 'core' or r['postal_code'][1] == '0' or not street[0].strip():
            continue
        by_postal[r['postal_code']][street].add(n)
        if r['building_use'] == '1':
            rows.append(r['postal_code'])

    def gaps(postal):
        out = []
        for street, nums in sorted(by_postal[postal].items()):
            for parity in (0, 1):
                side = sorted(x for x in nums if x % 2 == parity)
                for a, b in zip(side, side[1:]):
                    if 4 <= b - a <= 20 and residential[(street, a)] and residential[(street, b)]:
                        mid = a + 2 * ((b - a) // 4)
                        if mid not in numbers[street]:
                            out.append((street, mid))
        return out

    rng = random.Random(SEED)
    used = set()
    picked = 0
    while picked < count:
        postal = rows[rng.randrange(len(rows))]
        if postal in used:
            continue
        options = gaps(postal)
        if not options:
            continue
        used.add(postal)
        street, number = options[rng.randrange(len(options))]
        picked += 1
        print(f"{picked}\t{number} {street_line(*street[:3])}\t{nice(street[3])}\t{postal[:3]} {postal[3:]}")


if __name__ == '__main__':
    main(sys.argv[1], int(sys.argv[2]))
