#!/usr/bin/env python3
"""Build offline council ballots from checksum-pinned official KBW exports."""
import argparse
import csv
import hashlib
import io
import json
import os
import urllib.request
import tempfile
from collections import Counter, defaultdict
from pathlib import Path
from zipfile import ZipFile

from council_xlsx import records
from council_precincts import read_2018, read_2024

ROOT = Path(__file__).resolve().parents[1]
SOURCE_LOCK = json.loads((ROOT / 'scripts/council_sources.json').read_text())
BASE = 'https://danewyborcze.kbw.gov.pl/dane/{}/samorzad/'
PROVINCES = dict(zip((f'{n:02}' for n in range(2, 33, 2)), (
    'dolnośląskie', 'kujawsko-pomorskie', 'lubelskie', 'lubuskie', 'łódzkie', 'małopolskie',
    'mazowieckie', 'opolskie', 'podkarpackie', 'podlaskie', 'pomorskie', 'śląskie',
    'świętokrzyskie', 'warmińsko-mazurskie', 'wielkopolskie', 'zachodniopomorskie')))
ORGANS = {'P': 'powiat', 'G': 'gmina', 'B': 'dzielnica'}


def zip_rows(path):
    with ZipFile(path) as archive:
        for member in archive.namelist():
            with io.TextIOWrapper(archive.open(member), encoding='utf-8-sig', newline='') as source:
                yield from csv.DictReader(source, delimiter=';')


def unit_for(code, organ):
    code = code.zfill(6)
    return ('P:' + code[:4] if organ == 'powiat' else
            ('B:' if organ == 'dzielnica' else 'G:') + code)


def num(value):
    return None if value in ('', None, '-') else int(value)


def empty_ballot():
    return {'valid': None, 'candidates': [], 'stations': {}, 'seats': None, 'method': None}


def read_districts(path, year, ballots, names):
    if year == 2014:
        return
    if year == 2018:
        for row in zip_rows(path / 'okregi.zip'):
            kind = row['Szczebel']
            if 'Sejmik' in kind:
                continue
            organ = 'powiat' if 'powiatu' in kind else ('dzielnica' if 'dzielnicy' in kind else 'gmina')
            unit = unit_for(row['TERYT'], organ)
            district = int(row['Numer okręgu'])
            ballot = ballots[unit][district]
            ballot['seats'] = int(row['Liczba mandatów'])
            names.setdefault(unit, row['Rada'])
        return
    for kind, organ, col in [('gmin','gmina','Gminy'), ('powiatow','powiat','Powiatu'), ('dzielnic','dzielnica','Dzielnicy')]:
        for row in zip_rows(path / f'okregi_rady_{kind}_csv.zip'):
            unit = unit_for(row[f'TERYT {col}'], organ)
            ballot = ballots[unit][int(row['Numer okręgu'])]
            names[unit] = row[{'gmina':'Gmina','powiat':'Powiat','dzielnica':'Dzielnica'}[organ]]
            ballot['seats'] = int(row['Liczba mandatów'])
            ballot['method'] = row.get('Sposób wyborów w okręgu')


def read_candidates(path, year, ballots, names):
    if year != 2024:
        for row in records(path / f'{year}-kand-rady.xlsx'):
            level = row.get('Szczebel')
            if not level or level == 'województwo':
                continue
            organ = 'powiat' if level == 'powiat' else ('dzielnica' if 'dzielnica' in level else 'gmina')
            unit = unit_for(row['TERYT'], organ)
            names[unit] = row['Jednostka']
            ballot = ballots[unit][int(row['Nr okr.'])]
            name = ' '.join(row[field] for field in ('Nazwisko','Imiona','Imię','Drugie imię') if row.get(field))
            valid = num(row.get('Ważne'))
            if valid is not None:
                if ballot['valid'] not in (None, valid):
                    raise ValueError(f'{unit}: inconsistent district denominator')
                ballot['valid'] = valid
            ballot['candidates'].append([int(row['Nr listy']), int(row['Poz.']), name,
                row['Komitet'], num(row.get('Głosy', row.get('Liczba głosów'))), row.get('Mandat') in ('T', 'B')])
        return
    for archive, organ, field in [
        ('rady_gmin_do_20k_xlsx','gmina','Gminy'), ('rady_gmin_powyzej_20k_csv','gmina','Gminy'),
        ('rady_powiatow_csv','powiat','Powiatu'), ('rady_dzielnic_csv','dzielnica','Dzielnicy')]:
        file = path / f'kandydaci_{archive}.zip'
        if archive.endswith('xlsx'):
            with ZipFile(file) as book:
                rows = records(io.BytesIO(book.read(book.namelist()[0])))
        else:
            rows = zip_rows(file)
        for row in rows:
            unit = unit_for(row['TERYT ' + field], organ)
            ballot = ballots[unit][int(row['Nr okręgu'])]
            votes = num(row.get('Liczba głosów'))
            elected = row['Czy uzyskał mandat'] == 'Tak'
            if votes is None and not elected:
                # Skreślone kandydatury mają pusty wynik; zachowaj realne zero.
                continue
            if votes is not None:
                valid = int(row['Liczba głosów ważnych oddanych w okręgu'])
                if ballot['valid'] not in (None, valid):
                    raise ValueError(f'{unit}: inconsistent district denominator')
                ballot['valid'] = valid
            if archive.endswith('xlsx'):
                ballot.setdefault('short_names', {})[int(row['Numer na karcie do głosowania'])] = row['Skrót nazwy komitetu']
            ballot['candidates'].append([int(row.get('Nr listy', row.get('Numer na karcie do głosowania'))),
                int(row.get('Pozycja na liście', '1')), row['Nazwisko i imiona'], row['Nazwa komitetu'], votes, elected])


def store_json(path, payload):
    contents = (json.dumps(payload, separators=(',', ':'), ensure_ascii=False) + '\n').encode()
    tmp = path.with_suffix('.temp')
    tmp.write_bytes(contents)
    os.replace(tmp, path)
    return hashlib.sha256(contents).hexdigest()


def write_year(output, year, ballots, names, sources):
    areas = {organ: defaultdict(dict) for organ in ORGANS.values()}
    groups = defaultdict(dict)
    for unit, districts in sorted(ballots.items()):
        organ = ORGANS[unit[0]]
        prefix = unit[2:]
        woj, powiat = 'W:' + prefix[:2], 'P:' + prefix[:4]
        county_name = names.get(powiat) if powiat in names else names.get('G:' + prefix[:4] + '01')
        if not county_name:
            raise ValueError(f'{unit}: missing county {powiat}')
        areas[organ]['PL'][woj] = PROVINCES[prefix[:2]]
        areas[organ][woj][powiat] = county_name
        if organ != 'powiat':
            areas[organ][powiat][unit] = names[unit]
        groups[prefix[:3]][unit] = districts
    shards = {}
    totals = {organ: defaultdict(Counter) for organ in ORGANS.values()}
    output.mkdir(exist_ok=True, parents=True)
    staging = tempfile.TemporaryDirectory(prefix=f'.{year}-', dir=output)
    target = Path(staging.name)
    for group, units in sorted(groups.items()):
        committees, stations, result = {}, {}, {}
        for unit, districts in units.items():
            organ = ORGANS[unit[0]]
            stats = Counter(units=1)
            result[unit] = {}
            for nr, ballot in sorted(districts.items()):
                candidates, precincts = ballot['candidates'], ballot['stations']
                status = ('vacant' if not candidates else 'uncontested' if all(c[4] is None for c in candidates) else 'voted')
                valid = ballot['valid']
                has_protocols = bool(precincts)
                if has_protocols:
                    official = sum(p[1] for p in precincts.values())
                    if valid is not None and valid != official:
                        raise ValueError(f'{year} {unit}/{nr}: valid votes district {valid}, protocols {official}')
                    valid = official
                if status == 'voted' and valid is None:
                    raise ValueError(f'{year} {unit}/{nr}: missing official voted denominator')
                if status != 'voted' and (valid is not None or has_protocols):
                    raise ValueError(f'{unit}/{nr}: no-vote mandate mixed with votes')
                if year == 2024 and ballot['method'] == 'Nie przeprowadza się głosowania' and status == 'voted':
                    raise ValueError(f'{unit}/{nr}: election status does not match')
                if precincts and any(p[2] is not None for p in precincts.values()):
                    # Distribute votes only when every candidate total reconciles with
                    # the historical district result. Preserve authentic station totals separately.
                    complete = all(p[2] is not None and None not in p[2] for p in precincts.values())
                    if complete:
                        complete = [sum(p[2][i] for p in precincts.values()) for i in range(len(candidates))] == [c[4] for c in candidates]
                    if not complete:
                        for record in precincts.values():
                            record[2] = None
                options = []
                for lst, pos, name, comm, count, elected in candidates:
                    index = committees.setdefault(comm, len(committees))
                    options.append([lst, pos, name, index, count, int(elected)])
                frames = {}
                for code, (name, count, votes) in sorted(precincts.items()):
                    address_index = stations.setdefault(name, len(stations))
                    frames[code] = [count, votes, address_index]
                    if votes is not None:
                        stats['precinct_candidate_vectors'] += 1
                elected = sum(c[5] for c in candidates)
                seats = elected if year == 2014 else ballot['seats']
                if (valid or 0) < sum(c[4] or 0 for c in candidates):
                    raise ValueError(f'{unit}/{nr}: excess candidate votes')
                result[unit][str(nr)] = [status, valid, seats, options, frames]
                stats.update({'districts':1, status:1, 'valid_votes':valid or 0, 'candidates':len(candidates),
                              'elected':elected, 'precinct_records':len(precincts)})
            for code in dict.fromkeys(('PL', 'W:' + unit[2:4], 'P:' + unit[2:6], unit)):
                totals[organ][code].update(stats)
        shards[group] = store_json(target / (group + '.json'), {'committees':list(committees), 'stations':list(stations), 'units':result})
    coverage = {organ: entries['PL'] for organ, entries in totals.items()}
    revision_hash = hashlib.sha256(json.dumps([sources, shards], sort_keys=True).encode()).hexdigest()
    revision = str(year) + '-' + revision_hash[:16]
    destination = output / revision
    if not destination.exists():
        target.rename(destination)
    else:
        for group, checksum in shards.items():
            if hashlib.sha256((destination / (group + '.json')).read_bytes()).hexdigest() != checksum:
                raise ValueError(f'Inconsistent existing revision: {revision}/{group}')
    staging.cleanup()
    manifest = {'schema':1, 'year':year, 'revision':revision, 'sources':sources, 'coverage':coverage,
                'areas':areas, 'totals':totals, 'shards':shards}
    store_json(output / f'{year}.json', manifest)
    print(year, json.dumps(coverage, ensure_ascii=False), flush=True)


def build(year, path, output):
    sources = []
    for name, checksum in SOURCE_LOCK[str(year)].items():
        url = BASE.format(year) + name
        dest = path / name
        if not dest.exists():
            with urllib.request.urlopen(url, timeout=120) as response:
                contents = response.read()
            if hashlib.sha256(contents).hexdigest() != checksum:
                raise ValueError(f'PKW source checksum mismatch: {url}')
            dest.write_bytes(contents)
        if hashlib.sha256(dest.read_bytes()).hexdigest() != checksum:
            raise ValueError(f'PKW source checksum mismatch: {dest}')
        sources.append({'url':url,'sha256':checksum})
    ballots = defaultdict(lambda: defaultdict(empty_ballot))
    names = {}
    read_districts(path, year, ballots, names)
    read_candidates(path, year, ballots, names)
    for districts in ballots.values():
        for ballot in districts.values():
            ballot['candidates'].sort()
    if year == 2018:
        read_2018(path, ballots)
    elif year == 2024:
        read_2024(path, ballots)
    write_year(output, year, ballots, names, sources)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--year', type=int, choices=(2014,2018,2024), required=True)
    parser.add_argument('--cache', type=Path, required=True)
    parser.add_argument('--output', type=Path, default=ROOT / 'LimeControlElectionPolls/data/councils')
    args = parser.parse_args()
    args.cache.mkdir(parents=True, exist_ok=True)
    build(args.year, args.cache, args.output)
