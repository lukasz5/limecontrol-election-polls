#!/usr/bin/env python3
# SPDX-License-Identifier: GPL-2.0-or-later
"""Check every imported count against the separately published CNE map."""
import argparse
import json
from pathlib import Path
import re
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[3]
IMPORTER = ROOT / "scripts/countries/pt/import-ar-2025.py"
DATA = ROOT / "LimeControlElectionPolls/data/countries/pt/ar-2025.json"

COUNT_LABELS = {
    "Inscritos": "registered",
    "Votantes": "voters",
    "Brancos": "blank_votes",
    "Nulos": "null_votes",
    "Votos Val. Exp. (VVE)": "valid_votes",
}


def check(actual, expected, label):
    if actual != expected:
        raise ValueError(f"{label}: expected {expected!r}, got {actual!r}")


def published_counts(text, slates):
    rows = {}
    slate = None
    for line in text.splitlines():
        label, *cells = re.split(r" {2,}", line.strip())
        if label in COUNT_LABELS:
            key = COUNT_LABELS[label]
        elif label in slates and cells[:1] == ["Número"]:
            slate = label
            key = f"{slate}/votes"
        elif label == "md" and slate is not None:
            key = f"{slate}/mandates"
            slate = None
        else:
            continue
        if cells[:1] == ["Número"]:
            cells = cells[1:]
        check(key in rows, False, f"duplicate PDF row {key}")
        check(len(cells), 23, f"PDF column count for {key}")
        rows[key] = [cell.replace(" ", "") for cell in cells]
    return rows


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("archive", type=Path, help="CNE ZIP with the official spreadsheet")
    parser.add_argument("pdf", type=Path, help="Official map PDF from Diário da República")
    args = parser.parse_args()

    generated = subprocess.check_output([sys.executable, str(IMPORTER), str(args.archive)])
    check(generated == DATA.read_bytes(), True, "checked-in data matches regenerated data byte for byte")
    results = json.loads(generated)
    text = subprocess.check_output(["pdftotext", "-layout", str(args.pdf), "-"], encoding="utf-8")
    published = published_counts(text, results["lists"])
    check(len(published), 47, "number of count rows in the official map")
    for number in range(1, 24):
        code = "PT" if number == 23 else f"PT:AR:{number:02}"
        area = results["areas"][code]
        for key in COUNT_LABELS.values():
            check(str(area[key]), published[key][number - 1], f"{code}/{key}")
        for slate in results["lists"]:
            votes = area["votes"].get(slate, "c.r." if slate in area["rejected_lists"] else "-")
            check(str(votes), published[f"{slate}/votes"][number - 1], f"{code}/{slate}/votes")
            check(str(area["mandates"].get(slate, "-")), published[f"{slate}/mandates"][number - 1],
                  f"{code}/{slate}/mandates")
    print("PT AR 2025 official map: 1081 cells match across Portugal and 22 constituencies")


if __name__ == "__main__":
    main()
