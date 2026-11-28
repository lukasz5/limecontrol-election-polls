#!/usr/bin/env python3
# SPDX-License-Identifier: GPL-2.0-or-later
"""Build the NL Tweede Kamer 2023 dataset from the Kiesraad research export."""

import argparse
import csv
import hashlib
import io
import json
import re
from pathlib import Path
from zipfile import BadZipFile, ZipFile

CSV_NAME = "TK2023_uitslag.csv"
SOURCE_SHA256 = "5fc106bf26e22d6b16e071eb509a09f7b4e13a58f9019a16c185064b4b5895cd"
SOURCE_URL = "https://data.overheid.nl/en/dataset/verkiezingsuitslag-tweede-kamer-2023"
PROTOCOL_URL = (
    "https://www.kiesraad.nl/documenten/2023/12/04/"
    "proces-verbaal-van-de-uitslag-van-de-verkiezing-van-de-tweede-kamerverkiezing-2023"
)
TOTAL_FIELDS = (
    "Kiesgerechtigden", "Opkomst", "AantalGeldigeStemmen",
    "AantalBlancoStemmen", "AantalOngeldigeStemmen",
)
BALLOT_FIELDS = TOTAL_FIELDS[2:]
REGION_CODES = ("L528", *(f"K{number}" for number in range(1, 21)))
LIST_NUMBERS = set(range(1, 27))
OUTPUT = Path(__file__).resolve().parents[3] / "LimeControlElectionPolls/data/countries/nl/tk2023.json"


def read_regions(rows):
    regions = {}
    for row in rows:
        code = row["RegioCode"]
        field = row["VeldType"]
        if code not in REGION_CODES or field not in (*TOTAL_FIELDS, "LijstAantalStemmen", "LijstAantalZetels"):
            continue

        national = code == "L528"
        if not national and row["GrootOuderRegioCode"] != "L528":
            raise ValueError(f"Kieskring outside Nederland hierarchy: {code}")

        area = regions.setdefault(code, {
            "code": code,
            "name": row["Regio"],
            "level": "land" if national else "kieskring",
            "parent": None if national else "L528",
            "totals": {},
            "lists": {},
        })
        if row["Regio"] != area["name"] or not re.fullmatch(r"[0-9]+", row["Waarde"]):
            raise ValueError(f"Invalid {field} row for {code}")

        record = area["totals"]
        if field not in TOTAL_FIELDS:
            number = int(row["LijstNummer"])
            name = row["LijstNaam"]
            if number not in LIST_NUMBERS or not name or (field == "LijstAantalZetels" and not national):
                raise ValueError(f"Invalid {field} row for {code} list {number}")
            record = area["lists"].setdefault(number, {"number": number, "name": name})
            if record["name"] != name:
                raise ValueError(f"Inconsistent name for {code} list {number}")

        if field in record:
            raise ValueError(f"Duplicate {field} row for {code}")
        record[field] = int(row["Waarde"])
    return regions


def normalize(regions):
    if regions.keys() != set(REGION_CODES):
        raise ValueError("Expected Nederland and kieskringen K1–K20")

    national = regions["L528"]
    if national["lists"].keys() != LIST_NUMBERS:
        raise ValueError("Expected the 26 national lists")

    regions_in_order = [regions[code] for code in REGION_CODES]
    districts = regions_in_order[1:]
    for area in regions_in_order:
        totals = area["totals"]
        if totals.keys() != set(TOTAL_FIELDS):
            raise ValueError(f"Incomplete ballot totals for {area['code']}")
        if sum(totals[field] for field in BALLOT_FIELDS) != totals["Opkomst"]:
            raise ValueError(f"Ballot categories do not reconcile for {area['code']}")
        if any("LijstAantalStemmen" not in entry for entry in area["lists"].values()):
            raise ValueError(f"Missing list votes for {area['code']}")
        if sum(entry["LijstAantalStemmen"] for entry in area["lists"].values()) != totals["AantalGeldigeStemmen"]:
            raise ValueError(f"List votes do not reconcile for {area['code']}")
        area["totals"] = {field: totals[field] for field in TOTAL_FIELDS}

    for field in TOTAL_FIELDS:
        if sum(area["totals"][field] for area in districts) != national["totals"][field]:
            raise ValueError(f"Kieskring totals do not reconcile for {field}")
    for number, entry in national["lists"].items():
        if sum(area["lists"].get(number, {}).get("LijstAantalStemmen", 0) for area in districts) != entry["LijstAantalStemmen"]:
            raise ValueError(f"Kieskring votes do not reconcile for list {number}")
        entry.setdefault("LijstAantalZetels", 0)  # CSV omits national lists with zero seats.
    if sum(entry["LijstAantalZetels"] for entry in national["lists"].values()) != 150:
        raise ValueError("Expected 150 national seats")

    for area in regions_in_order:
        area["lists"] = [entry for _, entry in sorted(area["lists"].items())]
    return regions_in_order


def load_dataset(archive):
    data = archive.read_bytes()
    if hashlib.sha256(data).hexdigest() != SOURCE_SHA256:
        raise ValueError("Unexpected SHA-256 for the Kiesraad CSV archive")
    with ZipFile(io.BytesIO(data)) as source, source.open(CSV_NAME) as results:
        rows = csv.DictReader(io.TextIOWrapper(results, encoding="utf-8-sig", newline=""), delimiter=";")
        areas = normalize(read_regions(rows))
    return {
        "schema": 1,
        "country": "NL",
        "election": {"id": "TK20231122", "name": "Tweede Kamer", "date": "2023-11-22", "certified": "2023-12-04"},
        "source": {
            "authority": "Kiesraad (centraal stembureau)",
            "dataset": SOURCE_URL,
            "archive_sha256": SOURCE_SHA256,
            "member": CSV_NAME,
            "protocol": PROTOCOL_URL,
        },
        "areas": areas,
    }


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("archive", type=Path, help="Kiesraad CSV ZIP archive")
    parser.add_argument("--output", type=Path, default=OUTPUT)
    args = parser.parse_args()
    try:
        dataset = load_dataset(args.archive)
        args.output.write_text(json.dumps(dataset, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    except (OSError, BadZipFile, KeyError, ValueError) as error:
        parser.exit(1, f"NL import failed: {error}\n")


if __name__ == "__main__":
    main()
