#!/usr/bin/env python3
# SPDX-License-Identifier: GPL-2.0-or-later
"""Normalize the two archived BFS datasets for Nationalratswahlen 2023."""

import argparse
import csv
import hashlib
import io
import json
import math
from pathlib import Path

PARTIES_URL = "https://dam-api.bfs.admin.ch/hub/api/dam/assets/28845352/appendix"
TURNOUT_URL = "https://dam-api.bfs.admin.ch/hub/api/dam/assets/28845368/master"
BALLOT_FIELDS = (
    "wahlberechtigte",
    "eingelegte_wahlzettel",
    "leere_wahlzettel",
    "ungueltige_wahlzettel",
    "gueltige_wahlzettel",
)
MUNICIPALITY = 261


def canton_code(number):
    return f"CH:K:{int(number):02d}"


def make_area(name, level, parent, row):
    ballots = {field: row[field] for field in BALLOT_FIELDS}
    if any(type(value) is not int or value < 0 for value in ballots.values()):
        raise ValueError(f"{name}: invalid Wahlzettel counts")
    eligible, cast, blank, invalid, valid = ballots.values()
    percentage = row["wahlbeteiligung"]
    if not 0 < cast <= eligible or cast != blank + invalid + valid:
        raise ValueError(f"{name}: inconsistent Wahlzettel counts")
    if not math.isclose(percentage, 100 * cast / eligible, abs_tol=1e-7):
        raise ValueError(f"{name}: inconsistent Wahlbeteiligung")
    return {
        "name": name,
        "level": level,
        "parent": parent,
        "turnout": {**ballots, "wahlbeteiligung": percentage},
        "parties": [],
    }


def read_areas(turnout):
    if turnout["wahl_jahr"] != 2023 or turnout["stand"]["wahl_abgeschlossen"] is not True:
        raise ValueError("Expected completed BFS turnout data for 2023")

    areas = {"CH": make_area("Schweiz", "country", None, turnout["level_ch"])}
    cantons = sorted(turnout["level_kantone"], key=lambda row: row["kanton_nummer"])
    if [row["kanton_nummer"] for row in cantons] != list(range(1, 27)):
        raise ValueError("Expected each of the 26 BFS cantons exactly once")
    for row in cantons:
        areas[canton_code(row["kanton_nummer"])] = make_area(
            row["kanton_bezeichnung"], "canton", "CH", row
        )
    for field in BALLOT_FIELDS:
        canton_total = sum(area["turnout"][field] for code, area in areas.items() if code != "CH")
        if canton_total != areas["CH"]["turnout"][field]:
            raise ValueError(f"National and canton totals disagree for {field}")

    city, = [row for row in turnout["level_gemeinden"] if row["gemeinde_nummer"] == MUNICIPALITY]
    areas[f"CH:G:{MUNICIPALITY:04d}"] = make_area(
        city["gemeinde_bezeichnung"].strip(), "municipality", canton_code(city["kanton_nummer"]), city
    )
    return areas


def add_parties(areas, raw_csv):
    canton_seats = 0
    rows = csv.DictReader(io.StringIO(raw_csv.decode("utf-8-sig"), newline=""), delimiter=";")
    for row in rows:
        level = row["ebene_resultat"]
        if level == "Schweiz":
            code = "CH"
        elif level == "Kanton":
            code = canton_code(row["kanton_nummer"])
        elif level == "Gemeinde" and row["gemeinde_nummer"] == str(MUNICIPALITY):
            code = f"CH:G:{MUNICIPALITY:04d}"
            if areas[code]["parent"] != canton_code(row["kanton_nummer"]):
                raise ValueError("Different canton assignments for the selected municipality")
        else:
            continue

        area = areas[code]
        if row["wahl_jahr"] != "2023" or row["geoLevelName"].strip() != area["name"]:
            raise ValueError(f"{code}: expected the same 2023 geography in both sources")
        # BFS includes comparison rows for parties without a current-year result.
        if row["partei_staerke"] == "":
            if any(row[key] != "" for key in ("stimmen_partei", "anzahl_gewaehlte", "fiktive_waehlende")):
                raise ValueError(f"{code}: current result is missing Parteistärke")
            continue

        party = {
            "bfs_id": int(row["partei_id_red1"]),
            "labels": {lang: row[f"partei_bezeichnung_{lang}"] for lang in ("de", "fr", "it")},
            "parteistaerke": float(row["partei_staerke"]),
        }
        if level != "Schweiz":
            party["parteistimmen"] = int(row["stimmen_partei"])
        if level != "Gemeinde":
            party["mandate"] = int(row["anzahl_gewaehlte"])
            party["fiktive_waehlende"] = float(row["fiktive_waehlende"])
        area["parties"].append(party)

    for code, area in areas.items():
        parties = area["parties"]
        parties.sort(key=lambda party: party["bfs_id"])
        if len({party["bfs_id"] for party in parties}) != len(parties):
            raise ValueError(f"{code}: duplicate BFS party ID")
        if not math.isclose(sum(party["parteistaerke"] for party in parties), 100, abs_tol=1e-6):
            raise ValueError(f"{code}: party shares do not sum to 100 percent")
        if area["level"] == "canton":
            canton_seats += sum(party["mandate"] for party in parties)
    if canton_seats != 200 or sum(party["mandate"] for party in areas["CH"]["parties"]) != 200:
        raise ValueError("Expected 200 seats at national level and across the cantons")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--parties", required=True, type=Path, help="BFS 28845352/appendix CSV")
    parser.add_argument("--turnout", required=True, type=Path, help="BFS 28845368/master JSON")
    args = parser.parse_args()

    try:
        parties = args.parties.read_bytes()
        turnout = args.turnout.read_bytes()
        areas = read_areas(json.loads(turnout))
        add_parties(areas, parties)
    except (OSError, ValueError, KeyError, TypeError, csv.Error) as error:
        parser.exit(1, f"CH import failed: {error}\n")

    result = {
        "schema": 1,
        "country": "CH",
        "election": "Nationalratswahlen",
        "date": "2023-10-22",
        "publisher": "Bundesamt für Statistik (BFS)",
        "sources": {
            "parties": {"url": PARTIES_URL, "sha256": hashlib.sha256(parties).hexdigest()},
            "turnout": {"url": TURNOUT_URL, "sha256": hashlib.sha256(turnout).hexdigest()},
        },
        "areas": areas,
    }
    print(json.dumps(result, ensure_ascii=False, indent=2, allow_nan=False))


if __name__ == "__main__":
    main()
