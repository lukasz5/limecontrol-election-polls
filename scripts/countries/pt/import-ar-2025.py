#!/usr/bin/env python3
# SPDX-License-Identifier: GPL-2.0-or-later
"""Convert the Comissão Nacional de Eleições AR 2025 spreadsheet to JSON."""
import argparse
import hashlib
import io
import json
from pathlib import Path
import sys
import xml.etree.ElementTree as ET
import zipfile

CNE_URL = "https://www.cne.pt/content/eleicoes-para-assembleia-da-republica-2025"
ARCHIVE_URL = "https://www.cne.pt/sites/default/files/dl/eleicoes/2025_ar/docs_geral/2025_ar_mapa_resultados.zip"
ARCHIVE_SHA256 = "ae6d865df87289413783be298b23fbef719d6f198bc09dfde8c25c383526754b"
MAP_URL = "https://diariodarepublica.pt/dr/detalhe/mapa-oficial/2-a-2025-920155552"
ODS_NAME = "2025_ar_mapa_resultados.ods"

TABLE = "{urn:oasis:names:tc:opendocument:xmlns:table:1.0}"
OFFICE = "{urn:oasis:names:tc:opendocument:xmlns:office:1.0}"
CATEGORIES = {
    "registered": "Inscritos",
    "voters": "Votantes",
    "blank_votes": "Brancos",
    "null_votes": "Nulos",
    "valid_votes": "Votos validamente expressos",
}
# Zero-based rows in the published ODS. The totals are the last column.
COUNT_ROWS = dict(zip(CATEGORIES, (3, 4, 7, 9, 11)))


def require(condition, message):
    if not condition:
        raise ValueError(message)


def read_sheet(path):
    archive_bytes = path.read_bytes()
    require(hashlib.sha256(archive_bytes).hexdigest() == ARCHIVE_SHA256,
            "ZIP does not match the verified CNE release")
    with zipfile.ZipFile(io.BytesIO(archive_bytes)) as archive:
        with zipfile.ZipFile(io.BytesIO(archive.read(ODS_NAME))) as ods:
            root = ET.fromstring(ods.read("content.xml"))
    table = root.find(f".//{OFFICE}spreadsheet/{TABLE}table")
    require(table is not None and table.get(TABLE + "name") == "2025_ar_mapa_resultados",
            "Unexpected CNE worksheet")
    rows = []
    for row in table.findall(TABLE + "table-row")[:104]:
        values = []
        for cell in row:
            value = cell.get(OFFICE + "value", "".join(cell.itertext()))
            repeat = int(cell.get(TABLE + "number-columns-repeated", "1"))
            values.extend([value] * min(repeat, 25 - len(values)))
            if len(values) == 25:
                break
        require(len(values) == 25, "Incomplete CNE worksheet row")
        rows.append(values)
    return rows


def count(value):
    require(value.isascii() and value.isdecimal(), f"Unexpected count: {value!r}")
    return int(value)


def import_results(path):
    rows = read_sheet(path)
    require(rows[1][2:] == [str(n) for n in range(1, 23)] + ["Total"],
            "Unexpected CNE constituency columns")
    require([rows[i][0] for i in COUNT_ROWS.values()] ==
            ["Inscritos", "Votantes", "Brancos", "Nulos", "Votos Val. Exp. (VVE)"],
            "Unexpected CNE count rows")

    list_rows = {rows[i][0]: i for i in range(13, 76, 3)}
    slates = {}
    for i in range(83, 104):
        code, separator, name = rows[i][0].partition(" - ")
        require(separator and name and code not in slates, "Unexpected CNE list legend")
        slates[code] = name
    require(list(list_rows) == list(slates), "CNE list rows and legend differ")

    areas = {}
    for number in [0, *range(1, 23)]:
        national = number == 0
        code = "PT" if national else f"PT:AR:{number:02}"
        column = 24 if national else number + 1
        totals = {key: count(rows[i][column]) for key, i in COUNT_ROWS.items()}
        votes, mandates, rejected = {}, {}, []
        for slate, i in list_rows.items():
            require(rows[i][1] == "Número" and rows[i + 2][1] == "md",
                    f"Unexpected CNE rows for {slate}")
            ballots, seats = rows[i][column], rows[i + 2][column]
            if ballots in {"-", "c.r."}:
                require(not national and seats == "-", f"Unexpected list status for {code}/{slate}")
                if ballots == "c.r.":
                    rejected.append(slate)
                continue
            votes[slate], mandates[slate] = count(ballots), count(seats)

        require(sum(votes.values()) == totals["valid_votes"], f"List vote mismatch for {code}")
        require(totals["voters"] == sum(totals[k] for k in ("valid_votes", "blank_votes", "null_votes"))
                and totals["voters"] <= totals["registered"], f"Voter count mismatch for {code}")
        areas[code] = {
            "code": code,
            "name": "Portugal" if national else rows[2][column],
            "level": "country" if national else "constituency",
            "parent": None if national else "PT",
            "constituency_number": None if national else number,
            **totals,
            "votes": votes,
            "mandates": mandates,
            "rejected_lists": rejected,
        }

    districts = list(areas.values())[1:]
    national = areas["PT"]
    for key in CATEGORIES:
        require(national[key] == sum(district[key] for district in districts),
                f"National total differs from constituency sum for {key}")
    for key in ("votes", "mandates"):
        for slate, total in national[key].items():
            require(total == sum(district[key].get(slate, 0) for district in districts),
                    f"National total differs from constituency sum for {slate}/{key}")
    require(sum(national["mandates"].values()) == 230, "Unexpected national mandate total")

    return {
        "schema": 1,
        "country": "PT",
        "year": 2025,
        "election_date": "2025-05-18",
        "election": "Eleições para a Assembleia da República",
        "source": {
            "authority": "Comissão Nacional de Eleições",
            "election_page": CNE_URL,
            "archive": ARCHIVE_URL,
            "archive_sha256": ARCHIVE_SHA256,
            "official_map": "Mapa Oficial n.º 2-A/2025, de 31 de maio",
            "official_map_url": MAP_URL,
        },
        "labels": CATEGORIES,
        "lists": slates,
        "areas": areas,
    }


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("archive", type=Path, help="CNE ZIP containing the official ODS file")
    args = parser.parse_args()
    try:
        results = import_results(args.archive)
    except (OSError, ValueError, KeyError, IndexError, zipfile.BadZipFile, ET.ParseError) as error:
        parser.exit(1, f"PT AR 2025 import failed: {error}\n")
    sys.stdout.buffer.write((json.dumps(results, ensure_ascii=False, indent=2) + "\n").encode("utf-8"))


if __name__ == "__main__":
    main()
