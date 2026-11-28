#!/usr/bin/env python3
# SPDX-License-Identifier: GPL-2.0-or-later

"""Normalize the official Slovak parliamentary results for 30 September 2023."""

import argparse
import hashlib
import json
import re
import sys
from pathlib import Path

BASE_URL = "https://volby.statistics.sk/nrsr/nrsr2023/"
INPUTS = {
    "kraje": "select/tab03/kraje.json",
    "tab02aa": "json/tab02aa.json",
    "tab02ba": "json/tab02ba.json",
    "tab03a": "json/tab03a.json",
    "tab08a1": "json/tab08a1.json",
}
PARTY_NUMBERS = range(1, 26)
REGION_CODES = range(1, 10)
NATIONAL_NAME = "Spolu za SR"


def count(value, *, blank_zero=False):
    if blank_zero and value == "":
        return 0
    if not re.fullmatch(r"[0-9]+|[0-9]{1,3}(?:[ \u00a0\u202f][0-9]{3})+", value):
        raise ValueError(f"invalid count {value!r}")
    return int(re.sub(r"\s", "", value))


def index_rows(rows, key):
    indexed = {}
    for row in rows:
        value = row[key]
        if value in indexed:
            raise ValueError(f"duplicate {key} {value!r}")
        indexed[value] = row
    return indexed


def territorial_rows(rows, names):
    # The publisher appends an alternative, overlapping breakdown by settlement type.
    indexed = index_rows((row for row in rows if row["C01"] in names), "C01")
    if indexed.keys() != names:
        raise ValueError(f"missing territories: {sorted(names - indexed.keys())}")
    return indexed


def normalize(tables):
    regions = index_rows(tables["kraje"], "KRAJ")
    if set(regions) != {str(code) for code in REGION_CODES}:
        raise ValueError("expected ŠÚ SR region codes 1–9")
    names = {regions[str(code)]["KRAJ_SK"] for code in REGION_CODES}
    if len(names) != len(REGION_CODES) or regions["9"]["KRAJ_SK"] != "Cudzina":
        raise ValueError("expected eight unique kraje and Cudzina")
    names.add(NATIONAL_NAME)

    turnout = territorial_rows(tables["tab02aa"], names)
    envelopes = territorial_rows(tables["tab02ba"], names)
    votes = territorial_rows(tables["tab08a1"], names)
    party_table = index_rows(tables["tab03a"], "C01")
    if set(party_table) != {str(number) for number in PARTY_NUMBERS}:
        raise ValueError("expected all 25 political subjects")

    parties = {}
    for number in PARTY_NUMBERS:
        row = party_table[str(number)]
        parties[number] = {
            "name": row["C02"],
            "seats": count(row["C07"], blank_zero=True),
        }
    if sum(party["seats"] for party in parties.values()) != 150:
        raise ValueError("national mandates do not sum to 150")

    def result(name, level, parent, source_code):
        registered = count(turnout[name]["C06"])
        participating = count(turnout[name]["C07"])
        submitted = count(envelopes[name]["C04"])
        valid = count(envelopes[name]["C06"])
        if not registered >= participating >= submitted >= valid:
            raise ValueError(f"inconsistent turnout totals for {name}")
        if participating != count(envelopes[name]["C03"]) or valid != count(votes[name]["C03"]):
            raise ValueError(f"tables disagree for {name}")
        party_votes = {
            number: count(votes[name][f"C{number + 3:02d}"], blank_zero=True)
            for number in PARTY_NUMBERS
        }
        if sum(party_votes.values()) != valid:
            raise ValueError(f"party votes do not sum to valid votes for {name}")
        return {
            "name": name,
            "level": level,
            "parent": parent,
            "source_code": source_code,
            "registered_voters": registered,
            "participating_voters": participating,
            "submitted_envelopes": submitted,
            "valid_votes": valid,
            "party_votes": party_votes,
        }

    national = result(NATIONAL_NAME, "country", None, None)
    subdivisions = {}
    for code in REGION_CODES:
        source_code = str(code)
        name = regions[source_code]["KRAJ_SK"]
        area_id, level = (("SK:CU", "postal_abroad") if code == 9 else (f"SK:K:{code}", "kraj"))
        subdivisions[area_id] = result(name, level, "SK", source_code)
    for field in ("registered_voters", "participating_voters", "submitted_envelopes", "valid_votes"):
        if sum(row[field] for row in subdivisions.values()) != national[field]:
            raise ValueError(f"subdivision totals disagree with the national total for {field}")
    for number, total in national["party_votes"].items():
        if total != count(party_table[str(number)]["C03"]):
            raise ValueError(f"national tables disagree for political subject {number}")
        if sum(row["party_votes"][number] for row in subdivisions.values()) != total:
            raise ValueError(f"subdivision totals disagree for political subject {number}")

    return {
        "schema": 1,
        "country": "SK",
        "election": "Voľby do Národnej rady Slovenskej republiky 2023",
        "election_date": "2023-09-30",
        "publisher": "Štatistický úrad Slovenskej republiky",
        "labels_sk": {
            "registered_voters": "Počet zapísaných voličov",
            "participating_voters": "Počet zúčastnených voličov",
            "submitted_envelopes": "Počet odovzdaných obálok na hlasovanie",
            "valid_votes": "Počet platných hlasov spolu",
            "party_votes": "Platné hlasy odovzdané pre politické subjekty",
            "seats": "Počet získaných mandátov",
        },
        "political_subjects": parties,
        "results": {"SK": national, **subdivisions},
    }


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("source_dir", type=Path, help="directory with the five ŠÚ SR JSON files")
    args = parser.parse_args()
    tables = {}
    sources = {}
    try:
        for name, url in INPUTS.items():
            content = (args.source_dir / f"{name}.json").read_bytes()
            tables[name] = json.loads(content)
            sources[name] = {"url": BASE_URL + url, "sha256": hashlib.sha256(content).hexdigest()}
        data = normalize(tables)
    except (OSError, ValueError, KeyError, TypeError) as error:
        parser.exit(1, f"SK NRSR 2023: {error}\n")
    data["sources"] = sources
    sys.stdout.write(json.dumps(data, indent=2, ensure_ascii=False) + "\n")


if __name__ == "__main__":
    main()
