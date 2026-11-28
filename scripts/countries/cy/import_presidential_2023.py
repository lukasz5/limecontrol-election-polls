#!/usr/bin/env python3
# SPDX-License-Identifier: GPL-2.0-or-later
"""Normalize the two official Greek TXT reports. Write JSON to stdout."""

import argparse
from hashlib import sha256
import json
from pathlib import Path
import re

PUBLISHER = "Υπουργείο Εσωτερικών · Κεντρική Υπηρεσία Εκλογών"
SOURCE_BASE = "https://www.data.gov.cy/sites/default/files/"
AREA_CODES = {
    "ΠΑΓΚΥΠΡΙΑ": ("CY", "country"),
    "ΛΕΥΚΩΣΙΑ": ("CY:lefkosia", "district"),
    "ΑΜΜΟΧΩΣΤΟΣ": ("CY:ammochostos", "district"),
    "ΛΑΡΝΑΚΑ": ("CY:larnaka", "district"),
    "ΛΕΜΕΣΟΣ": ("CY:lemesos", "district"),
    "ΠΑΦΟΣ": ("CY:pafos", "district"),
    "ΕΞΩΤΕΡΙΚΟ": ("CY:abroad", "overseas"),
}
TOTAL_LABELS = {
    "registered": "Εγγεγραμμένοι",
    "voted": "Ψήφισαν",
    "abstention": "Αποχή",
    "valid": "Έγκυρα",
    "invalid": "Άκυρα",
    "blank": "Λευκά",
    "polling_centres": "Εκλογικά κέντρα",
}
TOTAL_PREFIXES = {
    "registered": "ΕΠΙ ΣΥΝΟΛΟΥ:",
    "voted": "ΨΗΦΙΣΑΝ:",
    "abstention": "ΑΠΟΧΗ:",
    "valid": "ΕΓΚΥΡΑ:",
    "invalid": "ΑΚΥΡΑ:",
    "blank": "ΛΕΥΚΑ:",
    "polling_centres": "ΑΠΟ:",
}
NUMBER = r"(?:[0-9]{1,3}(?:\.[0-9]{3})+|[0-9]+)"
COUNTRY_HEADING = "ΠΑΓΚΥΠΡΙΑ ΑΠΟΤΕΛΕΣΜΑΤΑ"
DISTRICT_HEADING = "ΣΥΓΚΕΝΤΡΩΤΙΚΑ ΑΠΟΤΕΛΕΣΜΑΤΑ ΕΚΛΟΓΙΚΗΣ ΠΕΡΙΦΕΡΕΙΑΣ: "
CENTRE_HEADING = "ΑΠΟΤΕΛΕΣΜΑ ΕΚΛΟΓΙΚΗΣ ΚΑΛΠΗΣ:"
CANDIDATE_HEADING = "ΕΛΑΒΑΝ\tΨΗΦΟΙ\tΠΟΣΟΣΤΟ\tΔΙΑΦΟΡΑ"
ROUNDS = (
    (1, "2023-02-05", "5/2/2023", "results_0.txt", 14),
    (2, "2023-02-12", "12/2/2023", "results_1.txt", 2),
)


def integer(text):
    return int(text.replace(".", ""))


def read_area(name, lines, candidate_count):
    code, level = AREA_CODES[name]
    if "ΥΠΟΛΕΙΠΟΝΤΑΙ: 0 ΚΕΝΤΡΑ ΜΕ 0 " not in lines:
        raise ValueError(f"{name}: counting is incomplete")
    totals = {}
    for key, prefix in TOTAL_PREFIXES.items():
        matches = re.findall(rf"^{prefix}[ \t]+({NUMBER})(?=[ \t]|$)", lines, re.MULTILINE)
        if len(matches) != 1:
            raise ValueError(f"{name}: expected one {prefix} row")
        totals[key] = integer(matches[0])

    _, separator, candidate_table = lines.partition(CANDIDATE_HEADING + "\n")
    if not separator:
        raise ValueError(f"{name}: candidate table is missing")
    votes = {}
    for line in candidate_table.strip().splitlines():
        match = re.fullmatch(rf"([^\t]+)\t({NUMBER})\t[0-9]+,[0-9]{{2}}%(?:\t.*)?", line)
        if not match or match[1] in votes:
            raise ValueError(f"{name}: invalid or duplicate candidate row {line!r}")
        votes[match[1]] = integer(match[2])

    if (len(votes) != candidate_count or sum(votes.values()) != totals["valid"]
            or totals["valid"] + totals["invalid"] + totals["blank"] != totals["voted"]
            or totals["voted"] + totals["abstention"] != totals["registered"]):
        raise ValueError(f"{name}: inconsistent totals")
    return {"code": code, "name": name, "level": level, "totals": totals, "candidate_votes": votes}


def read_round(path, round_info):
    number, date, displayed_date, source_file, candidate_count = round_info
    raw = path.read_bytes()
    report = "\n".join(raw.decode("utf-8-sig").splitlines())
    expected_title = "Προεδρικές Εκλογές 2023"
    if number == 2:
        expected_title += " επαναληπτική εκλογή"
    if not re.fullmatch(rf"{expected_title} +\- Επίσημα Αποτελέσματα, {displayed_date}",
                        report.split("\n", 1)[0]):
        raise ValueError(f"expected presidential election report for {date}")

    headings = list(re.finditer(
        rf"^(?:{COUNTRY_HEADING}$|{DISTRICT_HEADING}([^\n]+)$|{CENTRE_HEADING})",
        report, re.MULTILINE,
    ))
    areas = {}
    for heading, following in zip(headings, headings[1:]):
        if heading[0] == CENTRE_HEADING:
            continue
        name = heading[1] or "ΠΑΓΚΥΠΡΙΑ"
        if name not in AREA_CODES or name in areas:
            raise ValueError(f"unknown or duplicate reporting area {name!r}")
        areas[name] = read_area(name, report[heading.end():following.start()], candidate_count)

    if areas.keys() != AREA_CODES.keys():
        raise ValueError("unexpected set of reporting areas")
    national = areas["ΠΑΓΚΥΠΡΙΑ"]
    children = [area for area in areas.values() if area["level"] != "country"]
    for field in ("totals", "candidate_votes"):
        for child in children:
            if child[field].keys() != national[field].keys():
                raise ValueError(f"{child['name']}: unexpected {field} keys")
        for key, expected in national[field].items():
            if sum(child[field][key] for child in children) != expected:
                raise ValueError(f"{key}: reporting areas do not sum to national result")

    return {
        "round": number,
        "date": date,
        "source": {"url": SOURCE_BASE + source_file, "sha256": sha256(raw).hexdigest()},
        "areas": {areas[name]["code"]: areas[name] for name in AREA_CODES},
    }


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("round_one", type=Path)
    parser.add_argument("round_two", type=Path)
    args = parser.parse_args()
    try:
        rounds = [read_round(path, info) for path, info in
                  zip((args.round_one, args.round_two), ROUNDS)]
    except (OSError, ValueError) as error:
        parser.error(str(error))

    print(json.dumps({
        "schema": 1,
        "country": "CY",
        "election": "presidential-2023",
        "name": "Προεδρικές Εκλογές 2023",
        "publisher": PUBLISHER,
        "data_license": "https://creativecommons.org/licenses/by/4.0/",
        "total_labels": TOTAL_LABELS,
        "rounds": rounds,
    }, ensure_ascii=False, indent=2))


if __name__ == "__main__":
    main()
