#!/usr/bin/env python3
# SPDX-License-Identifier: GPL-2.0-or-later
"""Aggregate the two DIP precinct CSVs for Croatia's 2024/2025 presidential cycle."""
import argparse
from collections import Counter
import csv
import hashlib
import io
import json
from pathlib import Path
import sys
from zipfile import BadZipFile, ZipFile

SOURCE_URL = (
    "https://www.izbori.hr/site/UserDocsImages/2024/Izbori_za_predsjednika_"
    "Republike_Hrvatske/Rezultati/Otvoreni%20podaci/Rezultati.zip"
)
SOURCE_SHA256 = "66994d9490630d9356ac653f7a8e706e69b054cb47a0c531f4d2f80c49b60539"
COUNT_LABELS = {
    "polling_places": "Broj biračkih mjesta",
    "registered_voters": "Ukupno birača",
    "voters": "Glasovalo birača",
    "ballots_cast": "Glasovalo birača (po listićima)",
    "valid_ballots": "Važeći listići",
    "invalid_ballots": "Nevažeći listići",
}
AREA_HEADER = [
    "Rbr.županije", "Županija", "Oznaka Gr/Op/Dr", "Grad/općina/država",
    "Rbr BM", "Naziv BM", "Lokacija BM", "Adresa BM",
]
COUNT_COLUMNS = list(COUNT_LABELS)[1:]
CANDIDATES = {
    1: [
        "MIRO BULJ", "TOMISLAV JONJIĆ", "IVANA KEKIN", "BRANKA LOZO",
        "ZORAN MILANOVIĆ", "DRAGAN PRIMORAC", "MARIJA SELAK RASPUDIĆ", "NIKO TOKIĆ KARTELO",
    ],
    2: ["ZORAN MILANOVIĆ", "DRAGAN PRIMORAC"],
}
DOMESTIC_CODES = {f"{number:02d}" for number in range(1, 22)}


def read_round(source, round_number):
    candidates = CANDIDATES[round_number]
    candidate_header = candidates
    if round_number == 1:
        candidate_header = [column for name in candidates for column in (name, "(%)")]
    header = AREA_HEADER + [COUNT_LABELS[key] for key in COUNT_COLUMNS] + candidate_header
    rows = csv.reader(source, delimiter=";", strict=True)
    title = next(rows, [])
    if (
        title[:1] != [f"IZBORI ZA PREDSJEDNIKA RH 2024. - {round_number}. krug"]
        or next(rows, []) != header
    ):
        raise ValueError(f"Unexpected CSV header in round {round_number}")

    country = Counter()
    areas = {}
    precincts = set()
    for row in rows:
        where = f"round {round_number}, line {rows.line_num}"
        if len(row) != len(header):
            raise ValueError(f"Unexpected column count in {where}")
        dip_code, name, place_type, place, precinct = row[:5]
        if dip_code in DOMESTIC_CODES and name and place_type in {"grad", "općina"}:
            area = f"HR:{dip_code}"
            level = "grad_zagreb" if dip_code == "21" else "zupanija"
        elif dip_code == "" and name == "inozemstvo" and place_type == "država":
            area = "HR:inozemstvo"
            level = "inozemstvo"
        else:
            raise ValueError(f"Unexpected territory in {where}")
        identity = (area, place_type, place, precinct)
        if not place or not precinct or identity in precincts:
            raise ValueError(f"Missing or duplicate polling place in {where}")
        precincts.add(identity)

        cells = row[8:13] + row[13::(2 if round_number == 1 else 1)]
        if any(not cell.isascii() or not cell.isdecimal() for cell in cells):
            raise ValueError(f"Expected nonnegative integers in {where}")
        values = list(map(int, cells))
        registered, voters, cast, valid, invalid, *votes = values
        if not (cast <= voters <= registered and cast == valid + invalid and valid == sum(votes)):
            raise ValueError(f"Inconsistent ballot counts in {where}")
        counts = Counter(dict(zip(COUNT_COLUMNS + candidates, values)))
        counts["polling_places"] = 1
        area_name, area_level, subtotal = areas.setdefault(area, (name, level, Counter()))
        if (area_name, area_level) != (name, level):
            raise ValueError(f"Inconsistent territory name or level in {where}")
        subtotal.update(counts)
        country.update(counts)

    expected_areas = {f"HR:{code}" for code in DOMESTIC_CODES} | {"HR:inozemstvo"}
    if set(areas) != expected_areas:
        raise ValueError(f"Missing territorial coverage in round {round_number}")
    if country["polling_places"] != 6755:
        raise ValueError(f"Incomplete polling place coverage in round {round_number}")

    return {
        area: {
            "name": name,
            "level": level,
            "counts": {key: totals[key] for key in COUNT_LABELS},
            "votes": {name: totals[name] for name in candidates},
        }
        for area, (name, level, totals) in [
            ("HR", ("Republika Hrvatska", "country", country)), *sorted(areas.items()),
        ]
    }


def import_archive(path):
    archive = path.read_bytes()
    if hashlib.sha256(archive).hexdigest() != SOURCE_SHA256:
        raise ValueError("ZIP SHA-256 does not match the documented DIP archive")
    rounds = {}
    with ZipFile(io.BytesIO(archive)) as files:
        for number, date in enumerate(("2024-12-29", "2025-01-12"), start=1):
            member = f"rezultati_{number}krug.csv"
            with files.open(member) as raw, io.TextIOWrapper(raw, encoding="utf-8-sig", newline="") as source:
                rounds[str(number)] = {"date": date, "territories": read_round(source, number)}
    return {
        "schema": 1,
        "country": "HR",
        "election": "presidential-2024-2025",
        "name": "Izbori za predsjednika Republike Hrvatske 2024./2025.",
        "authority": "Državno izborno povjerenstvo Republike Hrvatske",
        "source": {"url": SOURCE_URL, "sha256": SOURCE_SHA256},
        "labels": COUNT_LABELS | {"votes": "Broj glasova"},
        "rounds": rounds,
    }


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("archive", type=Path, help="Official DIP Rezultati.zip")
    args = parser.parse_args()
    try:
        result = import_archive(args.archive)
    except (OSError, ValueError, BadZipFile, KeyError, csv.Error) as error:
        parser.exit(1, f"{error}\n")
    sys.stdout.buffer.write((json.dumps(result, ensure_ascii=False, indent=2) + "\n").encode("utf-8"))


if __name__ == "__main__":
    main()
