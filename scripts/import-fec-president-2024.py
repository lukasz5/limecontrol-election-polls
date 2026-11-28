#!/usr/bin/env python3
# SPDX-License-Identifier: GPL-2.0-or-later
"""Normalize the FEC's 2024 presidential results workbook into the offline archive."""

import argparse
import hashlib
import json
from pathlib import Path

from council_xlsx import records

SOURCE_SHA256 = "68acdee2924d771b92a05cd950dec850b462c633c05563207ac7e206116e7366"
STATES = dict(line.split(" ", 1) for line in """AL Alabama
AK Alaska
AZ Arizona
AR Arkansas
CA California
CO Colorado
CT Connecticut
DE Delaware
DC Dystrykt Kolumbii
FL Florida
GA Georgia
HI Hawaii
ID Idaho
IL Illinois
IN Indiana
IA Iowa
KS Kansas
KY Kentucky
LA Louisiana
ME Maine
MD Maryland
MA Massachusetts
MI Michigan
MN Minnesota
MS Mississippi
MO Missouri
MT Montana
NE Nebraska
NV Nevada
NH New Hampshire
NJ New Jersey
NM New Mexico
NY New York
NC North Carolina
ND North Dakota
OH Ohio
OK Oklahoma
OR Oregon
PA Pennsylvania
RI Rhode Island
SC South Carolina
SD South Dakota
TN Tennessee
TX Texas
UT Utah
VT Vermont
VA Virginia
WA Washington
WV West Virginia
WI Wisconsin
WY Wyoming""".splitlines())
ELECTORAL_COLUMNS = {
    "TRUMP": "ELECTORAL VOTE: TRUMP (R)",
    "HARRIS": "ELECTORAL VOTE: HARRIS (D)",
}


def result(row, code):
    electoral = {candidate: int(row.pop(column, 0)) for candidate, column in ELECTORAL_COLUMNS.items()}
    total_electoral = int(row.pop("ELECTORAL VOTES"))
    total_popular = int(row.pop("TOTAL VOTES"))
    popular = {candidate: int(count) for candidate, count in row.items()}
    for counts, total in [(electoral, total_electoral), (popular, total_popular)]:
        if total <= 0 or any(count < 0 for count in counts.values()) or sum(counts.values()) != total:
            raise ValueError(f"{code}: inconsistent election totals")
    return {
        "name": "Stany Zjednoczone" if code == "US" else STATES[code],
        "popular_total": total_popular,
        "popular": popular,
        "electoral_total": total_electoral,
        "electoral": electoral,
    }


def convert(workbook):
    if hashlib.sha256(workbook.read_bytes()).hexdigest() != SOURCE_SHA256:
        raise ValueError("Unexpected FEC workbook SHA-256")
    jurisdictions = {}
    for row in records(workbook):
        code = row.pop("STATE", "")
        if code == "Total:":
            jurisdictions["US"] = result(row, "US")
            break
        if code not in STATES or code in jurisdictions:
            raise ValueError(f"Unexpected jurisdiction: {code!r}")
        jurisdictions[code] = result(row, code)
    if jurisdictions.keys() != STATES.keys() | {"US"}:
        raise ValueError("Incomplete coverage")
    national = jurisdictions.pop("US")
    for kind in ["popular", "electoral"]:
        summed = {}
        for entry in jurisdictions.values():
            for candidate, count in entry[kind].items():
                summed[candidate] = summed.get(candidate, 0) + count
        if summed != national[kind]:
            raise ValueError(f"Jurisdictions do not add up to the FEC national {kind} totals")

    return {
        "year": 2024,
        "date": "2024-11-05",
        "source": {
            "name": "Federal Election Commission",
            "pdf": "https://www.fec.gov/documents/5644/2024presgeresults.pdf",
            "xlsx": "https://www.fec.gov/documents/5645/2024presgeresults.xlsx",
            "sha256": SOURCE_SHA256,
        },
        "jurisdictions": {"US": national, **jurisdictions},
    }


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("workbook", type=Path)
    parser.add_argument("output", type=Path)
    args = parser.parse_args()
    args.output.parent.mkdir(parents=True, exist_ok=True)
    args.output.write_text(json.dumps(convert(args.workbook), ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
