#!/usr/bin/env python3
"""Build strictly historical measures of size for the two municipal election frames."""
import argparse
import csv
import hashlib
import io
import json
import re
from collections import Counter, defaultdict
from pathlib import Path
from statistics import median_low
from zipfile import ZipFile

from council_xlsx import sheet

ROOT = Path(__file__).resolve().parents[1] / 'LimeControlElectionPolls' / 'data'
FILES = {
    2015: ('2015/obwody2015parl.xlsx', '83321dcb71931455b94c192cb2aab49dbf834726065440ac93b242edf8032d9f'),
    2018: ('2018/samorzad/obwody_glosowania.zip', 'c9ad830983d3de328bc3276c0bacfd77cc0237980f5f04a3ab9eb034ac083090'),
    2023: ('2023/sejmsenat/obwody_glosowania_csv.zip', '11baa64be4f76253efd772f6fecca4acbddedc17e4db849cce40f391910e4476'),
    2024: ('2024/samorzad/obwody_glosowania_csv.zip', 'ff63cd5b6a253845104d73eb24216c4186ce89d904456714a9e10dd5cffd4211'),
}
YEARS = {2018: 2015, 2024: 2023}
BASE = 'https://danewyborcze.kbw.gov.pl/dane/'


def read_rows(year, path):
    if hashlib.sha256(path.read_bytes()).hexdigest() != FILES[year][1]:
        raise ValueError(f'Unexpected KBW file digest for {year}')
    if year == 2015:
        # The XLSX uses "Typ" twice: column C (municipality) and U (precinct).
        rows = sheet(path)
        header = next(rows)
        if [header[i] for i in (0, 3, 7, 9, 10, 12, 20)] != [
                'TERYT', 'Nr obw.', 'Wyborcy', 'Ulica', 'Nr domu', 'Miejscowość', 'Typ']:
            raise ValueError('Unexpected 2015 registry header')
        for row in rows:
            yield row[0], row[3], row[20], row.get(12, ''), row.get(9, ''), row.get(10, ''), row.get(7), row.get(6)
        return
    with ZipFile(path) as archive:
        filename, = archive.namelist()
        with io.TextIOWrapper(archive.open(filename), encoding='utf-8-sig', newline='') as stream:
            for row in csv.DictReader(stream, delimiter=';'):
                teryt, number, house = ('Kod TERYT', 'Nr obwodu', 'Nr posesji') if year == 2018 else (
                    'TERYT gminy', 'Numer', 'Numer posesji')
                # The target year's counts are deliberately never read.
                size = row['Wyborcy'] if year == 2023 else None
                yield row[teryt], row[number], row['Typ obwodu'], row['Miejscowość'], row['Ulica'], row[house], size, row['Mieszkańcy'] if year == 2023 else None


def normalize(text):
    return ' '.join(re.findall(r'\w+', text.casefold()))


def load_registry(year, path):
    points = {}
    for teryt, number, typ, place, street, house, size, residents in read_rows(year, path):
        kind = typ.strip().casefold()
        if kind in ('zagranica', 'statek'):
            continue
        # The codings changed, but these labels designate the same two types.
        kind = {'powszechny': 'stały', 'szpital': 'zakład leczniczy'}.get(kind, kind)
        teryt = teryt.strip()
        if not re.fullmatch(r'[0-9]{6}', teryt) or not re.fullmatch(r'[1-9][0-9]*', number):
            raise ValueError(f'Invalid polling station identity: {teryt}/{number}')
        code = f'O:{teryt}:{number}'
        if code in points:
            raise ValueError(f'Duplicate polling station {code}')
        addr = (normalize(place), normalize(street), normalize(house))
        electors = int(size) if size else None
        # A previous-election administrative total may contain a transcription error.
        # Flag only extreme regular-precinct ratios, leaving ordinary mobility untouched.
        suspect = kind == 'stały' and electors is not None and residents and int(residents) > 0 and electors > 5000 and electors > 3 * int(residents)
        points[code] = (kind, addr, electors, bool(suspect))
    return points


def verify_target(year, codes):
    meta = json.loads((ROOT / 'pkw' / f'{year}.json').read_text())
    frame = set()
    for bucket, sha in meta['shards'].items():
        data = (ROOT / 'pkw' / meta['revision'] / f'{bucket}.json').read_bytes()
        if hashlib.sha256(data).hexdigest() != sha:
            raise ValueError(f'Invalid sejmik frame shard: {bucket}')
        frame.update(k for k in json.loads(data) if k.startswith('O:'))
    if frame != set(codes):
        raise ValueError(f'KBW precinct register and sejmik frame disagree for {year}')


def build(year, prior_file, target_file, out):
    prior_year = YEARS[year]
    donors = load_registry(prior_year, prior_file)
    targets = load_registry(year, target_file)
    verify_target(year, targets)
    pools = defaultdict(list)
    prior_counts = Counter()
    outliers = {}
    for code, (kind, addr, size, suspect) in donors.items():
        if suspect:
            outliers[code] = size
            continue
        if size is None or size == 0:
            prior_counts['missing' if size is None else 'zero'] += 1
            continue
        if size < 0:
            raise ValueError(f'Negative size at {code}')
        teryt = code.split(':')[1]
        for length in (6, 4, 2, 0):
            pools[(kind, teryt[:length])].append(size)
    medians = {key: median_low(values) for key, values in pools.items()}
    methods, reasons, types = Counter(), Counter(), defaultdict(list)
    sizes = {}
    for code, (kind, addr, _, _) in sorted(targets.items()):
        donor = donors.get(code)
        if donor and kind == donor[0] and addr == donor[1] and addr[0] and addr[2] and donor[2] and not donor[3]:
            size, method = donor[2], 'matched'
        else:
            if not donor:
                reasons['missing_id'] += 1
            elif kind != donor[0]:
                reasons['different_type'] += 1
            elif addr != donor[1] or not addr[0] or not addr[2]:
                reasons['unconfirmed_address'] += 1
            elif donor[3]:
                reasons['suspect_size'] += 1
            else:
                reasons['missing_size' if donor[2] is None else 'zero_size'] += 1
            teryt = code.split(':')[1]
            for length, scope in [(6, 'gmina'), (4, 'powiat'), (2, 'wojewodztwo'), (0, 'kraj')]:
                if (kind, teryt[:length]) in medians:
                    size = medians[kind, teryt[:length]]
                    method = 'median_' + scope
                    break
            else:
                raise ValueError(f'No previous-cycle donor for precinct type {kind}')
        sizes[code] = size
        methods[method] += 1
        types[kind].append(size)
    out.mkdir(exist_ok=True, parents=True)
    encoded = (json.dumps(sizes, ensure_ascii=False, separators=(',', ':')) + '\n').encode()
    (out / f'{year}.json').write_bytes(encoded)
    def source(y):
        return {'url': BASE + FILES[y][0], 'sha256': FILES[y][1]}
    return {
        'prior_year': prior_year, 'source_prior': source(prior_year), 'source_frame': source(year),
        'prior_domiciled_precincts': len(donors), 'prior_missing_sizes': prior_counts['missing'],
        'prior_zero_sizes': prior_counts['zero'], 'prior_suspect_sizes': outliers, 'precincts': len(sizes), 'methods': dict(sorted(methods.items())),
        'fallback_reasons': dict(sorted(reasons.items())),
        'type_sizes': {t: {'count': len(v), 'min': min(v), 'median_low': median_low(v), 'max': max(v)}
                       for t, v in sorted(types.items())}, 'sha256': hashlib.sha256(encoded).hexdigest(),
    }


if __name__ == '__main__':
    ap = argparse.ArgumentParser(description=__doc__)
    for year in FILES:
        ap.add_argument(f'--file-{year}', type=Path, required=True)
    ap.add_argument('--output', type=Path, default=ROOT / 'frame-size')
    args = ap.parse_args()
    stats = {}
    for year, prior_year in YEARS.items():
        stats[year] = build(year, getattr(args, f'file_{prior_year}'), getattr(args, f'file_{year}'), args.output)
        print(year, stats[year]['precincts'], stats[year]['methods'])
    (args.output/'manifest.json').write_text(json.dumps(stats, ensure_ascii=False, indent=2) + '\n')
