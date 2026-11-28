#!/usr/bin/env python3
# SPDX-License-Identifier: GPL-2.0-or-later
"""Convert the corrected ČSÚ presidential election XML feeds to a local JSON pack."""

import argparse
import json
from pathlib import Path
import xml.etree.ElementTree as ET

BASE = "https://volby.gov.cz/pls/prez2023nss/"
SUMMARY = BASE + "pe2?xjazyk=CZ"
NS = {"": "http://www.volby.cz/prezident/"}
REGIONS = set("CZ010 CZ020 CZ031 CZ032 CZ041 CZ042 CZ051 CZ052 CZ053 CZ063 CZ064 CZ071 CZ072 CZ080".split())
FIELDS = {
    "precincts": ("OKRSKY_CELKEM", "Okrsky – počet"),
    "precincts_counted": ("OKRSKY_ZPRAC", "Okrsky – zpracováno"),
    "registered_voters": ("ZAPSANI_VOLICI", "Voliči v seznamu"),
    "issued_envelopes": ("VYDANE_OBALKY", "Vydané obálky"),
    "returned_envelopes": ("ODEVZDANE_OBALKY", "Odevzdané obálky"),
    "valid_votes": ("PLATNE_HLASY", "Platné hlasy"),
}
DATES = {
    1: ["2023-01-13", "2023-01-14"],
    2: ["2023-01-27", "2023-01-28"],
}


def load(path, tag, round_number=None):
    root = ET.parse(path).getroot()
    if root.tag != "{" + NS[""] + "}" + tag:
        raise ValueError(f"{path.name}: expected {tag}")
    if round_number is not None and root.get("KOLO") != str(round_number):
        raise ValueError(f"{path.name}: expected round {round_number}")
    return root


def one(node, path):
    items = node.findall(path, NS)
    if len(items) != 1:
        raise ValueError(f"Expected exactly one {path} in {node.tag}")
    return items[0]


def count(node, attribute):
    value = node.attrib[attribute]
    if not value.isascii() or not value.isdecimal():
        raise ValueError(f"Invalid count {attribute}: {value!r}")
    return int(value)


def candidate_map(nodes, read):
    result = {}
    for candidate in nodes:
        number = count(candidate, "PORADOVE_CISLO")
        if number == 0 or number in result:
            raise ValueError(f"Invalid or duplicate candidate number: {number}")
        result[number] = read(candidate)
    return dict(sorted(result.items()))


def area_record(node, round_number, votes, name, level):
    turnout = one(node, f"UCAST[@KOLO='{round_number}']")
    totals = {key: count(turnout, field) for key, (field, _) in FIELDS.items()}
    if not 0 < totals["precincts"] == totals["precincts_counted"]:
        raise ValueError(f"{name}, round {round_number}: incomplete precinct count")
    if not (totals["valid_votes"] <= totals["returned_envelopes"]
            <= totals["issued_envelopes"] <= totals["registered_voters"]):
        raise ValueError(f"{name}, round {round_number}: inconsistent turnout counts")
    if sum(votes.values()) != totals["valid_votes"]:
        raise ValueError(f"{name}, round {round_number}: candidate votes do not match Platné hlasy")
    return {"name": name, "level": level, "totals": totals, "candidate_votes": votes}


def local_record(node, round_number, name, level):
    votes = candidate_map(node.findall("HODN_KAND", NS), lambda item: count(item, "HLASY"))
    return area_record(node, round_number, votes, name, level)


def reconcile(round_number, areas):
    national = areas["CZ"]
    children = [area for code, area in areas.items() if code != "CZ"]
    for group in ("totals", "candidate_votes"):
        expected = national[group]
        summed = dict.fromkeys(expected, 0)
        for child in children:
            if child[group].keys() != expected.keys():
                raise ValueError(f"{child['name']}, round {round_number}: unexpected {group} keys")
            for key, value in child[group].items():
                summed[key] += value
        if summed != expected:
            raise ValueError(f"Round {round_number}: territorial {group} do not match Česká republika")


def import_results(source):
    national = one(load(source / "national.xml", "VYSLEDKY"), "CR")
    candidates = national.findall("KANDIDAT", NS)
    names = candidate_map(candidates, lambda item: item.attrib["JMENO"] + " " + item.attrib["PRIJMENI"])
    winners = [count(item, "PORADOVE_CISLO") for item in candidates if item.get("ZVOLEN_2KOLO") == "ZVOLEN"]
    if len(winners) != 1:
        raise ValueError("Expected exactly one elected candidate in round 2")

    rounds = {}
    for round_number, dates in DATES.items():
        vote_field = f"HLASY_{round_number}KOLO"
        votes = candidate_map(
            [item for item in candidates if vote_field in item.attrib],
            lambda item: count(item, vote_field),
        )
        expected_candidates = (
            names.keys() if round_number == 1 else
            {count(item, "PORADOVE_CISLO") for item in candidates if item.get("ZVOLEN_1KOLO") == "2.KOLO"}
        )
        if not votes or votes.keys() != expected_candidates or (round_number == 2 and winners[0] not in votes):
            raise ValueError(f"Round {round_number}: incomplete national candidate results")

        regions = load(source / f"regions-{round_number}.xml", "VYSLEDKY_KRAJMESTA", round_number)
        regional_areas = {}
        for region in regions.findall("KRAJ", NS):
            code = region.attrib["NUTS_KRAJ"]
            if code in regional_areas:
                raise ValueError(f"Round {round_number}: duplicate KRAJ {code}")
            regional_areas[code] = local_record(one(region, "CELKEM"), round_number, region.attrib["NAZ_KRAJ"], "kraj")
        if regional_areas.keys() != REGIONS:
            raise ValueError(f"Round {round_number}: expected the 14 official KRAJ codes")

        abroad = load(source / f"abroad-{round_number}.xml", "VYSLEDKY_ZAHRANICI", round_number)
        areas = {
            "CZ": area_record(national, round_number, votes, "Česká republika", "stát"),
            **dict(sorted(regional_areas.items())),
            "ZAHRANICI": local_record(one(one(abroad, "ZAHRANICI"), "CELKEM"), round_number, "Zahraničí", "zahraničí"),
        }
        reconcile(round_number, areas)
        rounds[round_number] = {"dates": dates, "areas": areas}

    return {
        "schema_version": 1,
        "country_code": "CZ",
        "election": "Volba prezidenta republiky",
        "year": 2023,
        "source": {
            "publisher": "Český statistický úřad",
            "revision": "Usnesení Nejvyššího správního soudu Vol 100/2023 - 74 ze dne 21. února 2023",
            "open_data": "https://volby.gov.cz/opendata/prez2023nss/prez2023nss_opendata.htm",
            "summary": SUMMARY,
            "xml": {
                "national": BASE + "vysledky",
                "regions": BASE + "vysledky_krajmesta?kolo={round}",
                "abroad": BASE + "vysledky_zahranici?kolo={round}",
            },
        },
        "labels": {key: label for key, (_, label) in FIELDS.items()},
        "candidates": names,
        "elected_candidate": winners[0],
        "rounds": rounds,
    }


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("source", type=Path, help="directory with the five downloaded ČSÚ XML files")
    args = parser.parse_args()
    try:
        pack = import_results(args.source)
    except (ET.ParseError, OSError, KeyError, ValueError) as error:
        parser.exit(1, f"Import failed: {error}\n")
    print(json.dumps(pack, ensure_ascii=False, indent=2))


if __name__ == "__main__":
    main()
