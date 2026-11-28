#!/usr/bin/env python3
# SPDX-License-Identifier: GPL-2.0-or-later
"""Export the published federal, state and regional results from the BMI workbook."""

import argparse
import hashlib
import io
import json
import re
import xml.etree.ElementTree as ET
from pathlib import Path
from zipfile import ZipFile


BMI = "https://www.bmi.gv.at/412/nationalratswahlen/nationalratswahl_2024/"
WORKBOOK = "files/endgueltiges_ergebnis_beschluss_bundeswahlbehoerde_16102024.xlsx"
SHA256 = "e85ce931f8f6e4b2eb19d7e2ee39461662a04cfb34aee308ce861f98cfb181dc"
XML = "{http://schemas.openxmlformats.org/spreadsheetml/2006/main}"
COUNTS = {
    "eligible": "Wahlberechtigte",
    "cast": "Abgegebene Stimmen",
    "invalid": "Ungültige Stimmen",
    "valid": "Gültige Stimmen",
}
PARTIES = {
    "ÖVP": "Karl Nehammer – Die Volkspartei",
    "SPÖ": "Sozialdemokratische Partei Österreichs",
    "FPÖ": "Freiheitliche Partei Österreichs",
    "GRÜNE": "Die Grünen – Die Grüne Alternative",
    "NEOS": "NEOS – Die Reformkraft für dein neues Österreich",
    "BIER": "Die Bierpartei",
    "MFG": "MFG – Österreich Menschen – Freiheit – Grundrechte",
    "BGE": "Die Gelben",
    "LMP": "Liste Madeleine Petrovic",
    "GAZA": "Liste GAZA – Stimmen gegen den Völkermord",
    "KPÖ": "Kommunistische Partei Österreichs – KPÖ Plus",
    "KEINE": "Keine von denen",
}
PARTY_COLUMNS = dict(zip(PARTIES, ("G", "I", "K", "M", "O", "Q", "S", "U", "W", "Y", "AA", "AC")))
AREA = re.compile(r"G(?:00000|[1-9](?:[A-Z]000|00(?:00|99)))")


def worksheet(workbook):
    """Read cached cell values from the single, pinned OpenXML sheet."""
    with ZipFile(io.BytesIO(workbook)) as archive:
        strings = ["".join(element.itertext()) for element in
                   ET.fromstring(archive.read("xl/sharedStrings.xml"))]
        worksheet = ET.fromstring(archive.read("xl/worksheets/sheet1.xml"))

    for row in worksheet.iter(XML + "row"):
        cells = {}
        for cell in row.findall(XML + "c"):
            value = cell.findtext(XML + "v")
            if value is not None:
                column = cell.attrib["r"].rstrip("0123456789")
                cells[column] = strings[int(value)] if cell.get("t") == "s" else value
        yield cells


def check_total(parent, children):
    for key, total in parent["counts"].items():
        if total != sum(child["counts"][key] for child in children):
            raise ValueError(f"Counts do not reconcile for {parent['code']}: {key}")
    for party, total in parent["party_votes"].items():
        values = [child["party_votes"][party] for child in children]
        if total != (None if all(value is None for value in values) else sum(v or 0 for v in values)):
            raise ValueError(f"Party votes do not reconcile for {parent['code']}: {party}")


def import_results(workbook):
    rows = worksheet(workbook)
    header = next(rows)
    columns = {"A": "GKZ", "B": "Gebietsname", "C": "Wahlberechtigte", "D": "Abgegebene",
               "E": "Ungültige", "F": "Gültige", **{col: party for party, col in PARTY_COLUMNS.items()}}
    if any(header.get(col) != name for col, name in columns.items()):
        raise ValueError("Unexpected BMI workbook columns")

    areas = {}
    wahlkarten = {}
    for row in rows:
        code = row.get("A", "")
        if not AREA.fullmatch(code):
            continue
        if code in areas or code in wahlkarten:
            raise ValueError(f"Duplicate GKZ: {code}")
        if code == "G00000":
            level, parent = "Bundesgebiet", None
        elif code.endswith("0000"):
            level, parent = "Landeswahlkreis", "G00000"
        else:
            parent = f"G{code[1]}0000"
            level = "Wahlkarten" if code.endswith("99") else "Regionalwahlkreis"

        counts = {key: int(row[col]) for key, col in zip(COUNTS, "CDEF")}
        votes = {party: int(row[col]) if col in row else None for party, col in PARTY_COLUMNS.items()}
        if min(counts.values()) < 0 or any(v is not None and v < 0 for v in votes.values()):
            raise ValueError(f"Negative count for {code}")
        if counts["cast"] != counts["invalid"] + counts["valid"] or counts["valid"] != sum(v or 0 for v in votes.values()):
            raise ValueError(f"Invalid vote totals for {code}")
        result = {"code": code, "name": row["B"], "level": level, "parent": parent,
                  "counts": counts, "party_votes": votes}
        (wahlkarten if level == "Wahlkarten" else areas)[code] = result

    states = [area for area in areas.values() if area["level"] == "Landeswahlkreis"]
    regions = [area for area in areas.values() if area["level"] == "Regionalwahlkreis"]
    if len(states) != 9 or len(regions) != 39 or len(wahlkarten) != 9:
        raise ValueError("Incomplete Austrian constituencies")
    check_total(areas["G00000"], states)
    for state in states:
        code = state["code"]
        children = [region for region in regions if region["parent"] == code]
        check_total(state, children + [wahlkarten[code[:4] + "99"]])

    return {
        "schema": 1,
        "country": "AT",
        "election": {"name": "Nationalratswahl 2024", "date": "2024-09-29", "finalized_on": "2024-10-16"},
        "source": {
            "authority": "Bundeswahlbehörde",
            "publisher": "Bundesministerium für Inneres",
            "summary_url": BMI,
            "workbook_url": BMI + WORKBOOK,
            "workbook_sha256": SHA256,
        },
        "count_labels": COUNTS,
        "parties": PARTIES,
        "areas": areas,
        "landeswahlkreis_wahlkarten": wahlkarten,
    }


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("workbook", type=Path, help="Final official BMI XLSX; JSON is written to stdout")
    args = parser.parse_args()
    try:
        workbook = args.workbook.read_bytes()
        if hashlib.sha256(workbook).hexdigest() != SHA256:
            raise ValueError("SHA-256 does not match the official final BMI workbook")
        data = import_results(workbook)
    except (OSError, ValueError, KeyError) as error:
        parser.error(str(error))
    print(json.dumps(data, ensure_ascii=False, indent=2))


if __name__ == "__main__":
    main()
