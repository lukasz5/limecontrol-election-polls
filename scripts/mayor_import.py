#!/usr/bin/env python3
"""Rebuild local executive election data from checksum-pinned KBW archives."""
import argparse
import csv
import hashlib
import io
import json
import os
import re
import subprocess
import tempfile
import unicodedata
from collections import Counter, defaultdict
from pathlib import Path
from xml.etree import ElementTree as ET
from zipfile import ZipFile

ROOT = Path(__file__).resolve().parents[1]
MANIFEST = json.loads((Path(__file__).with_name('mayor_sources.json')).read_text())
DATES = {2014: ['2014-11-16', '2014-11-30'], 2018: ['2018-10-21', '2018-11-04'],
         2024: ['2024-04-07', '2024-04-21']}
OFFICES = {'W': 'Wójt', 'B': 'Burmistrz', 'P': 'Prezydent miasta'}
NS = '{http://schemas.openxmlformats.org/spreadsheetml/2006/main}'


def check(condition, context):
    if not condition:
        raise ValueError(context)


def number(value):
    check(value != '' and int(value) >= 0 and (not isinstance(value, float) or value.is_integer()), value)
    return int(value)


def code(value):
    result = str(value).zfill(6)
    check(re.fullmatch('[0-9]{6}', result), value)
    # Obwody w dzielnicach Warszawy wybierają tego samego prezydenta miasta.
    return '146501' if result.startswith('1465') else result


def namekey(label):
    return unicodedata.normalize('NFC', ' '.join(label.split())).casefold()


def rows_xlsx(file):
    with ZipFile(file) as archive:
        strings = [''.join(item.itertext()) for item in ET.fromstring(archive.read('xl/sharedStrings.xml'))]
        with archive.open('xl/worksheets/sheet1.xml') as stream:
            for _, row in ET.iterparse(stream, events=['end']):
                if row.tag != NS + 'row':
                    continue
                result = {}
                for cell in row:
                    column = cell.attrib['r'].rstrip('0123456789')
                    value = cell.findtext(NS + 'v', '')
                    result[column] = strings[int(value)] if value and cell.get('t') == 's' else value
                yield result
                row.clear()


def csv_tables(file):
    with ZipFile(file) as archive:
        for member in sorted(name for name in archive.namelist() if name.endswith('.csv')):
            with archive.open(member) as raw, io.TextIOWrapper(raw, encoding='utf-8-sig', newline='') as text:
                yield csv.reader(text, delimiter=';')


def records(file):
    for rows in csv_tables(file):
        headers = next(rows)
        for row in rows:
            yield dict(zip(headers, row))


def area(name, office, county, province):
    return dict(name=name, office=office, county_name=county, province_name=province, ballots={})


def ballot(areas, key, rnd):
    return areas[key]['ballots'].setdefault(rnd, dict(candidates={}, precincts={}))


def candidate(result, label, committee, votes, valid, elected, advanced=False, against='', position=None):
    result.setdefault('valid_votes', number(valid))
    check(result['valid_votes'] == number(valid), (label, valid))
    identity = namekey(label)
    check(identity not in result['candidates'], (label, committee))
    result['candidates'][identity] = dict(label=label, committee=committee, votes=number(votes),
        against=number(against) if against != '' else None, elected=elected, advanced=advanced, position=position)


def read_2014(files):
    import xlrd  # xlrd==2.0.2, only required to reproduce the 2014 legacy input.
    areas = {}
    with ZipFile(files['statistics']) as archive:
        for rnd, roman in enumerate(('I', 'II'), 1):
            sheet = xlrd.open_workbook(file_contents=archive.read(f'samo2014 WBP {roman} tura w gminach.xls')).sheet_by_index(0)
            for i in range(1, sheet.nrows):
                row = sheet.row_values(i)
                key = code(row[0])
                areas.setdefault(key, area(row[2], '', row[3], row[4]))
                r = ballot(areas, key, rnd)
                r.update(eligible=number(row[-5]), invalid_votes=number(row[-2]), valid_votes=number(row[-1]))
    sheet = xlrd.open_workbook(files['candidates']).sheet_by_index(0)
    for i in range(2, sheet.nrows):
        row = sheet.row_values(i)
        key = code(row[2])
        areas[key].update(name=row[3], office=OFFICES[row[5]])
        for rnd, offset in [(1, 17), (2, 22)]:
            if row[offset + 1] != '':
                candidate(ballot(areas, key, rnd), row[7] + ' ' + row[6], row[8], row[offset+1],
                          row[offset], row[offset+4] == 'T', against=row[offset+2])
    independent = xlrd.open_workbook(files['elected']).sheet_by_index(0)
    expected = {(code(independent.cell_value(i, 1)), int(independent.cell_value(i, 0)),
                 namekey(independent.cell_value(i, 5) + ' ' + independent.cell_value(i, 6)))
                for i in range(1, independent.nrows)}
    check(expected == elected(areas), ('2014', expected ^ elected(areas)))
    return areas


def elected(areas):
    return {(key, rnd, name) for key, a in areas.items() for rnd, r in a['ballots'].items()
            for name, c in r['candidates'].items() if c['elected']}


def precinct_meta(name, eligible, invalid, valid):
    return [name, number(eligible), number(invalid), number(valid)]


def read_2018(files):
    areas = {}
    registry = {code(r['Teryt']): r for r in records(files['registry'])}
    with ZipFile(files['candidates']) as archive:
        rows = rows_xlsx(io.BytesIO(archive.read('2018-kand-wbp.xlsx')))
        next(rows)
        for row in rows:
            key, rnd = code(row['B']), int(row['A'])
            areas.setdefault(key, area(registry[key]['Gmina'], registry[key]['Urzd'], row['D'], row['E']))
            candidate(ballot(areas, key, rnd), ' '.join(row[k] for k in 'JKL' if row.get(k)),
                      row['H'], row['N'], row['M'], row['Q'] == 'Tak', row['Q'] == '2 tura', row.get('P',''))
    for rnd in (1, 2):
        rows = rows_xlsx(files['precinct' + str(rnd)])
        headers = next(rows)
        check(headers['AJ'] == 'Głosy za' and headers['AC'] == 'Liczba głosów nieważnych', headers)
        for row in rows:
            key, station = code(row['A']), str(number(row['B']))
            r = areas[key]['ballots'][rnd]
            values = precinct_meta(row['E'], row['I'], row['AC'], row['AG'])
            existing, options = r['precincts'].setdefault(station, (values, {}))
            check(existing == values, (key, station, rnd, values))
            identity = namekey(row['AI'])
            if row['AJ'] == 'XXXXX':
                check(identity not in r['candidates'], (key, station, rnd, identity))
                excluded = r.setdefault('unavailable_candidates', [])
                if row['AI'] not in excluded:
                    excluded.append(row['AI'])
                continue
            check(identity in r['candidates'] and identity not in options, (key, station, rnd, identity))
            c = r['candidates'][identity]
            position = number(row['AH'])
            check(c['position'] in (None, position), (key, rnd, identity, position))
            c['position'] = position
            options[identity] = number(row['AJ'])
            if row.get('AK', '') != '':
                options['#against'] = number(row['AK'])
    return areas


def read_2024(files):
    areas = {code(row['TERYT Gminy']): area(row['Gmina'], row['Wybierany organ'], row['Powiat'], row['Województwo'])
             for row in records(files['districts'])}
    pattern = re.compile(r'(Głosy na kandydata nr [0-9]+|Głosy za wyborem kandydata|Głosy przeciw wyborowi kandydata) - (.+) zarejestrowanego przez .+')
    for rnd in (1, 2):
        for row in records(files['candidates' + str(rnd)]):
            r = ballot(areas, code(row['TERYT']), rnd)
            if row['Liczba głosów'] == '':
                r.setdefault('unavailable_candidates', []).append(row['Nazwisko i imiona'])
                continue
            candidate(r, row['Nazwisko i imiona'], row['Nazwa komitetu'], row['Liczba głosów'],
                      row['Liczba głosów ważnych na wszystkich kandydatów'], row['Czy uzyskał mandat'] == 'Tak',
                      row.get('Czy uzyskał prawo kandydowania w drugiej turze') == 'Tak',
                      position=number(row['Numer na karcie do głosowania']))
        for rows in csv_tables(files['precinct' + str(rnd)]):
            headers = next(rows)
            basic = [headers.index(k) for k in ['Teryt Gminy', 'Nr komisji', 'Siedziba',
                     'Liczba wyborców uprawnionych do głosowania', 'Liczba głosów nieważnych',
                     'Liczba głosów ważnych oddanych łącznie na wszystkich kandydatów']]
            vote_columns = {}
            for col, title in enumerate(headers):
                match = pattern.fullmatch(title)
                if match:
                    kind, label = match.groups()
                    vote_columns[col] = '#against' if 'przeciw' in kind else namekey(label)
            for row in rows:
                teryt, station, *meta = [row[col] for col in basic]
                r = areas[code(teryt)]['ballots'][rnd]
                check(station not in r['precincts'], (teryt, station, rnd))
                options = {}
                for col, value in enumerate(row):
                    if value != '' and col in vote_columns:
                        identity = vote_columns[col]
                        check(identity not in options, (teryt, station, rnd, identity))
                        options[identity] = number(value)
                r['precincts'][station] = (precinct_meta(*meta), options)
    expected = {(code(row['TERYT Gminy']), namekey(row['Wybrany kandydat']))
                for row in records(files['elected']) if row['Wybrany kandydat'].strip()}
    actual = {(key,name) for key, rnd, name in elected(areas) if rnd == 1}
    check(expected == actual, ('2024', expected ^ actual))
    return areas


def normalize_ballot(year, key, rnd, area_record, codes):
    r = area_record['ballots'][rnd]
    candidates = r['candidates']
    qualifying = set(area_record['ballots'].get(2, {}).get('candidates', {}))
    # The 2014 archive gives an observation order but no official ballot position.
    ids = list(candidates) if year == 2014 else sorted(candidates, key=lambda i: candidates[i]['position'])
    single = len(ids) == 1
    winners = [c['label'] for c in candidates.values() if c['elected']]
    check(len(winners) <= 1 and len(ids) > 0, (year, key, rnd, winners))
    if winners:
        outcome = 'Mandat uzyskuje ' + winners[0]
    elif rnd == 1 and 2 in area_record['ballots']:
        outcome = 'Ponowne głosowanie'
    else:
        check(single, (year, key, rnd))
        outcome = 'Jedyny kandydat nie uzyskał wymaganej większości. Wybór należy do rady gminy.'
    options = []
    if single:
        c = candidates[ids[0]]
        against = r['valid_votes'] - c['votes']
        check(against >= 0 and c['against'] in (None, against), (year, key, rnd, against))
        for option, label, votes in [('Y', 'TAK', c['votes']), ('N', 'NIE', against)]:
            status = ('Wybrany' if c['elected'] else 'Brak mandatu') if option == 'Y' else ''
            options.append(dict(code=option, label=f"{label} – {c['label']}", committee=c['committee'],
                                votes=votes, status=status))
        ids.append('#against')
    else:
        for identity in ids:
            c = candidates[identity]
            check(c['against'] is None, (key, rnd, identity, c))
            advanced = c['advanced'] or (year == 2014 and rnd == 1 and identity in qualifying)
            status = 'Wybrany' if c['elected'] else ('II tura' if advanced else 'Brak mandatu')
            options.append(dict(code=codes[identity], label=c['label'], committee=c['committee'],
                                votes=c['votes'], status=status, ballot_number=c['position']))
    out = dict(card_type='yes_no' if single else 'candidates', outcome=outcome, options=options,
               valid_votes=r['valid_votes'], precincts={})
    check(sum(c['votes'] for c in options) == r['valid_votes'], (year, key, rnd, 'valid_votes', options))
    if 'unavailable_candidates' in r:
        out['unavailable_candidates'] = r['unavailable_candidates']
    if year == 2014:
        out.update(eligible=r['eligible'], invalid_votes=r['invalid_votes'])
        return out
    eligible = invalid = 0
    totals = Counter()
    for station in sorted(r['precincts'], key=int):
        meta, counts = r['precincts'][station]
        check(set(counts) == set(ids) and sum(counts.values()) == meta[3], (year, key, rnd, station, counts, ids, meta))
        out['precincts'][station] = meta + [[counts[i] for i in ids]]
        totals.update(counts)
        eligible += meta[1]
        invalid += meta[2]
    check(bool(out['precincts']) and [totals[i] for i in ids] == [c['votes'] for c in options],
          (year, key, rnd, totals, options))
    out.update(eligible=eligible, invalid_votes=invalid)
    return out


def encode(value):
    return (json.dumps(value, ensure_ascii=False, separators=(',', ':')) + '\n').encode()


# These territorial units existed but held no scheduled executive election. The
# decisions are explicit exceptions, not deductions from absent KBW rows.
NO_ELECTION = {
    2014: [
        ('080910', 'gm. Zielona Góra', 'Wójt', 'zielonogórski', 'lubuskie'),
        ('086201', 'm. Zielona Góra', 'Prezydent miasta', 'Zielona Góra', 'lubuskie'),
    ],
    2018: [('320304', 'gm. Ostrowice', 'Wójt', 'drawski', 'zachodniopomorskie')],
}
EXPLANATIONS = {
    2014: ('Głosowanie w listopadzie 2014 r. nie odbyło się ze względu na połączenie miasta i gminy Zielona Góra.',
           'https://samorzad2014.pkw.gov.pl/aktualnosci/0/91.html'),
    2018: ('W związku ze zniesieniem gminy Ostrowice w 2018 r. nie przeprowadzono wyborów jej wójta.',
           'https://eli.gov.pl/eli/DU/2018/1432/ogl'),
}


def write_data(year, areas, outdir):
    meta = dict(year=year, dates=DATES[year], sources=MANIFEST[str(year)], areas={}, shards={}, totals={})
    shards = defaultdict(dict)
    check(len(areas) == 2477, (year, len(areas)))
    for key, name, office, county, province in NO_ELECTION.get(year, []):
        check(key not in areas, (year, key, 'exception now has official results'))
        areas[key] = area(name, office, county, province)
    for key, a in sorted(areas.items()):
        names = sorted({name for r in a['ballots'].values() for name in r['candidates']})
        codes = {name: f'C{i:03}' for i, name in enumerate(names, 1)}
        rounds = sorted(a['ballots']) or [1]
        gcode = 'G:' + key
        meta['areas'][gcode] = {k:v for k,v in a.items() if k != 'ballots'}
        meta['areas'][gcode].update(province=key[:2], county=key[:4], rounds=rounds)
        results = {}
        for rnd in rounds:
            if a['ballots']:
                record = normalize_ballot(year, key, rnd, a, codes)
            else:
                outcome, url = EXPLANATIONS[year]
                record = dict(card_type='no_vote', outcome=outcome, source_url=url, options=[], precincts={},
                              valid_votes=None, invalid_votes=None, eligible=None)
            results[rnd] = record
            for level in ('PL', 'W:' + key[:2], 'P:' + key[:4], gcode):
                totals = meta['totals'].setdefault(level, {}).setdefault(rnd, [0, 0, None, None])
                totals[0] += 1
                if record['card_type'] != 'no_vote':
                    totals[1] += 1
                    totals[2] = (totals[2] or 0) + record['valid_votes']
                    totals[3] = (totals[3] or 0) + record['invalid_votes']
        shards[key[:2]][gcode] = results
    check(len(shards) == 16, (year, len(shards)))
    # Old revisions stay readable until the new index is published atomically.
    outdir.mkdir(parents=True, exist_ok=True)
    with tempfile.TemporaryDirectory(dir=outdir) as tmp:
        stage = Path(tmp)
        partdir = stage / 'regions'
        partdir.mkdir()
        for province, data in shards.items():
            blob = encode(data)
            meta['shards'][province] = hashlib.sha256(blob).hexdigest()
            (partdir / f'{province}.json').write_bytes(blob)
        rev = hashlib.sha256(encode(meta['shards'])).hexdigest()[:16]
        meta['revision'] = f'{year}-{rev}'
        target = outdir / meta['revision']
        try:
            os.rename(partdir, target)
        except OSError:
            # Rebuilding the same verified revision is idempotent, even concurrently.
            if not all(hashlib.sha256((target / f'{w}.json').read_bytes()).hexdigest() == digest
                       for w, digest in meta['shards'].items()):
                raise
        (stage / 'index').write_bytes(encode(meta))
        (stage / 'index').replace(outdir / f'{year}.json')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--year', type=int, choices=sorted(DATES), required=True)
    parser.add_argument('--source-dir', type=Path, required=True)
    parser.add_argument('--download', action='store_true', help='Download missing KBW sources with curl')
    parser.add_argument('--out', type=Path, default=ROOT/'LimeControlElectionPolls'/'data'/'mayors')
    args = parser.parse_args()
    args.source_dir.mkdir(parents=True, exist_ok=True)
    files = {}
    for role, item in MANIFEST[str(args.year)].items():
        f = args.source_dir / item['filename']
        if not f.exists() and args.download:
            with tempfile.TemporaryDirectory(dir=args.source_dir) as tmp:
                staged = Path(tmp) / 'download'
                subprocess.run(['curl', '-fsSL', '--proto', '=https', '--retry', '2', item['url'],
                                '-o', str(staged)], check=True)
                check(hashlib.sha256(staged.read_bytes()).hexdigest() == item['sha256'], item['url'])
                staged.replace(f)
        check(hashlib.sha256(f.read_bytes()).hexdigest() == item['sha256'], f'SHA-256: {f}')
        files[role] = f
    areas = {2014: read_2014, 2018: read_2018, 2024: read_2024}[args.year](files)
    write_data(args.year, areas, args.out)
    print(f'{args.year}: {sum(bool(a["ballots"]) for a in areas.values())} głosowań w I turze, {sum(2 in a["ballots"] for a in areas.values())} w II turze.')


if __name__ == '__main__':
    main()
