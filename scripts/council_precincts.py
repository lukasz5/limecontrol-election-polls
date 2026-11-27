"""Join source protocols on the historical local authority, constituency and station."""
import csv
import io
import re
from collections import defaultdict
from zipfile import ZipFile

from council_xlsx import sheet


def station(code, number):
    return 'O:' + str(code).zfill(6) + ':' + str(int(number))


def authority(code, organ):
    code = code.zfill(6)
    if organ == 'P':
        return 'P:' + code[:4]
    if organ == 'G' and code.startswith('1465'):
        return 'G:146501'
    return organ + ':' + code


def add(ballot, key, name, valid, vector):
    if key in ballot['stations']:
        raise ValueError(f'Duplicate precinct-in-district {key}')
    ballot['stations'][key] = [name, int(valid), vector]


def row_vector(values):
    if any(v is None or not str(v).isdigit() for v in values):
        return None
    return [int(v) for v in values]


def read_2024(path, ballots):
    for archive_name, organ in [('rada_powiatu','P'),('rady_gmin_powyzej_20k','G'),
                               ('rady_gmin_do_20k','G'),('rada_dzielnicy','B')]:
        small = archive_name == 'rady_gmin_do_20k'
        with ZipFile(path / f'protokoly_po_obwodach_{archive_name}_csv.zip') as archive:
            for file in archive.namelist():
                with io.TextIOWrapper(archive.open(file), encoding='utf-8-sig', newline='') as handle:
                    rows = csv.reader(handle, delimiter=';')
                    header = next(rows)
                    valid = header.index('Liczba głosów ważnych oddanych łącznie na wszystkie listy kandydatów')
                    columns = defaultdict(list)
                    for col, value in enumerate(header):
                        if small:
                            match = re.fullmatch(r'Głosy na kandydata nr \d+ - (.+?) zarejestrowanego przez (.+)', value)
                            if match:
                                columns[(match[1], match[2])].append(col)
                        else:
                            match = re.fullmatch(r'Głosy na kandydata nr (\d+) na liście nr (\d+) - (.+)', value)
                            if match:
                                columns[(int(match[2]), int(match[1]), match[3])].append(col)
                    for row in rows:
                        unit = authority(row[5] if organ == 'P' else row[3], organ)
                        ballot = ballots[unit][int(row[1])]
                        candidates = ballot['candidates']
                        if not candidates:
                            raise ValueError(f'{unit}/{row[1]}: protocol without candidates')
                        values = []
                        for lst, pos, name, *_ in candidates:
                            cols = columns[(name, ballot['short_names'][lst]) if small else (lst, pos, name)]
                            matches = [row[c] for c in cols if c < len(row) and row[c].isdigit()]
                            values.append(matches[0] if len(matches) == 1 else None)
                        add(ballot, station(row[3], row[0]), row[7], row[valid], row_vector(values))


def read_large_2018(path, ballots):
    rows = sheet(path / '2018-du%c5%bce-gminy-po-obwodach.xlsx')
    header = next(rows)
    valid = next(k for k,v in header.items() if v == 'Liczba głosów ważnych')
    for r in rows:
        if not r.get(0, '').isdigit():
            continue
        unit = authority(r[0], 'G')
        add(ballots[unit][int(r[1])], station(r[0], r[2]), r[5], r[valid], None)


def read_small_2018(path, ballots):
    rows = sheet(path / 'samo2018-gminy-do-20-tys.xlsx')
    header = next(rows)
    valid = next(k for k,v in header.items() if v.startswith('Liczba głosów ważnych'))
    for r in rows:
        if not r.get(0, '').isdigit():
            continue
        unit = authority(r[0], 'G')
        ballot = ballots[unit][int(r[4])]
        key = station(r[0], r[5])
        if key not in ballot['stations']:
            add(ballot, key, r[8], r[valid], [None] * len(ballot['candidates']))
        name, total, vec = ballot['stations'][key]
        if total != int(r[valid]) or name != r[8]:
            raise ValueError(f'{key}: conflicting repeated protocol data')
        for i, c in enumerate(ballot['candidates']):
            if c[0] == int(r[34]):
                if vec[i] is not None:
                    raise ValueError(f'{key}: same candidate listed twice')
                vec[i] = int(r[36])
                break


def read_list_workbook(book, sheetnr, ballot, county):
    rows = sheet(book, sheetnr)
    header = next(rows)
    valid = next(k for k,v in header.items() if v.startswith('Liczba głosów ważnych'))
    positions = {}
    lst = None
    for col, text in sorted(header.items()):
        group = re.match(r'Lista nr (\d+)', text)
        if group:
            lst = int(group[1])
        elif lst is not None:
            pos = re.search(r' - nr na liście (\d+)$', text) if county else re.match(r'(\d+) ', text)
            if pos:
                positions[(lst, int(pos[1]))] = col
    cols = [positions.get((c[0], c[1])) for c in ballot['candidates']]
    for r in rows:
        if not r.get(1, '').isdigit():
            continue
        key = station(r[1], r[4 if county else 2])
        vec = row_vector([r.get(c) for c in cols])
        add(ballot, key, r[7 if county else 5], r[valid], vec)


def read_2018(path, ballots):
    read_small_2018(path, ballots)
    read_large_2018(path, ballots)
    with ZipFile(path / 'wyniki_gl_na_kand_po_obwodach_rp_xlsx.zip') as archive:
        for name in archive.namelist():
            code, nr = re.search(r'_rp_(\d{6})_okr_(\d+)_', name).groups()
            # The county ZIP also publishes all nine Warsaw city council
            # constituencies. Keep the more detailed protocol for this city.
            unit = authority(code, 'G' if code == '146501' else 'P')
            ballot = ballots[unit][int(nr)]
            previous = ballot['stations']
            ballot['stations'] = {}
            read_list_workbook(io.BytesIO(archive.read(name)), 1, ballot, True)
            if previous and sum(p[1] for p in previous.values()) != sum(p[1] for p in ballot['stations'].values()):
                raise ValueError(f'{unit}/{nr}: two Warsaw source files disagree')
    with ZipFile(path / 'samo2018-dz-obw.zip') as archive:
        for name in archive.namelist():
            unit = authority(name[:6], 'B')
            book = io.BytesIO(archive.read(name))
            with ZipFile(book) as inner:
                sheet_numbers = [int(m[1]) for file in inner.namelist()
                                 if (m := re.fullmatch(r'xl/worksheets/sheet(\d+).xml', file))]
            for nr in sheet_numbers:
                read_list_workbook(book, nr, ballots[unit][nr], False)
