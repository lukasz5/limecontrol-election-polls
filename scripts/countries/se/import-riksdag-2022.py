#!/usr/bin/env python3
"""Convert Valmyndigheten's reviewed 2022 Riksdag workbook to a JSON pack."""

import argparse
from collections import Counter
import hashlib
import io
import json
from pathlib import Path
import sys
from xml.etree import ElementTree as ET
from zipfile import ZipFile

SOURCE = (
    "https://www.val.se/download/18.162047b519a91d05331197bd/1786611369096/"
    "slutligt-valresultat-riksdagen-jamforande-statistik-2018-2022.xlsx"
)
SHA256 = "a0f1087e3331613cbf5c5327c5b369f696ff014b23b0b52adf0f8c28e12d57dc"
VALID = "Giltiga Röster"
INVALID = (
    "Ogiltiga röster - inte anmälda partier",
    "Ogiltiga röster - blanka",
    "Ogiltiga röster - övriga",
)
CAST = "Valdeltagande"
ELIGIBLE = "Röstberättigade"
TOTALS = (VALID, *INVALID, CAST, ELIGIBLE)


def worksheet(book, number, strings):
    root = ET.fromstring(book.read(f"xl/worksheets/sheet{number}.xml"))
    for row in root.findall("./{*}sheetData/{*}row"):
        cells = {}
        for cell in row.findall("{*}c"):
            value = cell.findtext("{*}v")
            if value is not None:
                column = cell.attrib["r"].rstrip("0123456789")
                cells[column] = strings[int(value)] if cell.get("t") == "s" else value
        if cells:
            yield cells


def put_count(counts, label, value):
    if label in counts or not value.isdecimal():
        raise ValueError(f"Duplicate label or invalid count for {label}: {value}")
    counts[label] = int(value)


def area(name, votes, seats):
    totals = {label: votes[label] for label in TOTALS}
    parties = {label: count for label, count in votes.items() if label not in totals}
    if set(parties) != seats.keys() - {"Summa"} or len(parties) != 9:
        raise ValueError(f"Unexpected party labels in {name}")
    seats_total = seats.pop("Summa")
    if (
        sum(parties.values()) != totals[VALID]
        or totals[VALID] + sum(totals[label] for label in INVALID) != totals[CAST]
        or not 0 < totals[CAST] <= totals[ELIGIBLE]
        or sum(seats.values()) != seats_total
    ):
        raise ValueError(f"Inconsistent result totals in {name}")
    return {
        "name": name,
        "totals": totals,
        "parties": {
            label: {"votes": count, "seats": seats[label]}
            for label, count in parties.items()
        },
        "seats_total": seats_total,
    }


def import_workbook(path):
    data = path.read_bytes()
    if hashlib.sha256(data).hexdigest() != SHA256:
        raise ValueError("Workbook SHA-256 differs from the reviewed Valmyndigheten source")
    with ZipFile(io.BytesIO(data)) as book:
        strings = [
            "".join(node.itertext())
            for node in ET.fromstring(book.read("xl/sharedStrings.xml"))
        ]
        # The pinned workbook stores Riket and Valkrets in sheets 1 and 2.
        national_rows = worksheet(book, 1, strings)
        district_rows = worksheet(book, 2, strings)
        if next(national_rows)["C"] != "Röster 2022" or next(district_rows)["D"] != "Röster 2022":
            raise ValueError("Unexpected result columns")

        votes, seats = {}, {}
        for row in national_rows:
            put_count(votes, row["B"], row["C"])
            if "M" in row:
                put_count(seats, row["L"], row["M"])
        national = area("Riket", votes, seats)

        district_votes, district_seats = {}, {}
        for row in district_rows:
            name = row["B"]
            put_count(district_votes.setdefault(name, {}), row["C"], row["D"])
            if "M" in row and row["L"] != "Parti":
                put_count(district_seats.setdefault(name, {}), row["L"], row["M"])
        districts = {
            name: area(name, votes, district_seats[name])
            for name, votes in district_votes.items()
        }

    if len(districts) != 29:
        raise ValueError("Expected 29 riksdagsvalkretsar")
    district_sums, district_seat_sums = Counter(), Counter()
    for result in districts.values():
        district_sums.update(result["totals"])
        district_sums.update({label: party["votes"] for label, party in result["parties"].items()})
        district_seat_sums.update({label: party["seats"] for label, party in result["parties"].items()})
    national_votes = national["totals"] | {
        label: party["votes"] for label, party in national["parties"].items()
    }
    national_seats = {label: party["seats"] for label, party in national["parties"].items()}
    if dict(district_sums) != national_votes or dict(district_seat_sums) != national_seats:
        raise ValueError("Valkrets results do not add up to Riket")

    return {
        "schema_version": 1,
        "country": "SE",
        "election": {"name": "Val till riksdagen", "date": "2022-09-11", "status": "slutligt"},
        "source": {"authority": "Valmyndigheten", "url": SOURCE, "sha256": SHA256},
        "rike": national,
        "valkrets": districts,
    }


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("workbook", type=Path)
    args = parser.parse_args()
    try:
        result = import_workbook(args.workbook)
    except (OSError, ValueError) as exc:
        parser.exit(1, f"{exc}\n")
    sys.stdout.buffer.write((json.dumps(result, ensure_ascii=False, indent=2) + "\n").encode("utf-8"))


if __name__ == "__main__":
    main()
