#!/usr/bin/env python3
"""Import the Oikeusministeriö EKV-2023 confirmed results archives."""

import argparse
import hashlib
import json
import xml.etree.ElementTree as ET
from pathlib import Path
from zipfile import BadZipFile, ZipFile

BASE_URL = "https://tulospalvelu.vaalit.fi/EKV-2023/"
SOURCES = {
    "area_results": (
        "ekv-2023_alu_maa.xml", "ekv-2023_taat_maa.xml",
        "5bae8adbfc758882a39e365bd900bbcecd55819562db4cd0ea1f43b9cfef26c3",
    ),
    "nominator_results": (
        "ekv-2023_puo_maa.xml", "ekv-2023_tpat_maa.xml",
        "5f60ea094a0ba49c8793ec487adc2607af716fe113b505313d3b042fbc77647a",
    ),
}
AREA_CODES = ["FI", *[f"V:{number:02}" for number in range(1, 14)]]
VOTE_FIELDS = {"advance": "advance-votes", "election_day": "election-day-votes", "total": "total-votes"}
DEFAULT_OUTPUT = (
    Path(__file__).resolve().parents[3]
    / "LimeControlElectionPolls/data/countries/fi/eduskuntavaalit-2023.json"
)


def read_archive(directory, source):
    filename, member, expected_sha = SOURCES[source]
    with ZipFile(directory / f"{filename}.zip") as archive:
        data = archive.read(member)
    if hashlib.sha256(data).hexdigest() != expected_sha:
        raise ValueError(f"{member}: does not match the published XML SHA-256")
    root = ET.fromstring(data)
    election = root.find("election")
    if (
        root.attrib != {"identity-code": "231", "election-type": "E"}
        or election is None
        or election.get("calculation-phase") != "INSP"
    ):
        raise ValueError(f"{member}: expected confirmed Eduskuntavaalit 2023 results")

    result = {}
    for area in election:
        if area.tag == "country-data" and area.get("area-type") == "M":
            code = "FI"
        elif area.tag == "electoral-area" and area.get("area-type") == "V":
            code = f"V:{area.attrib['identifier']}"
        else:
            raise ValueError(f"{member}: unexpected top-level area")
        if code in result:
            raise ValueError(f"{member}: duplicate area {code}")
        result[code] = area
    if set(result) != set(AREA_CODES):
        raise ValueError(f"{member}: expected Finland and all 13 constituencies")
    return result


def counts(element, prefix=""):
    return {key: int(element.attrib[prefix + field]) for key, field in VOTE_FIELDS.items()}


def read_area(code, area, results):
    names = area.find("area-data").attrib
    if names != results.find("area-data").attrib:
        raise ValueError(f"{code}: inconsistent area metadata")

    voting_data = area.find("supplemental-voting-data")
    valid = counts(voting_data, "approved-")
    invalid = counts(voting_data, "invalid-")
    ballots = int(voting_data.attrib["total-votes"])
    seats = int(area.find("basic-voting-data").attrib["number-to-be-elected"])
    nominators = [
        {
            "id": row.attrib["party-identifier"],
            "name_fi": row.attrib["name"],
            "name_sv": row.attrib["name-in-swedish"],
            "votes": counts(row),
            "seats": int(row.attrib["seats"]),
        }
        for row in results.findall("nominator")
    ]
    for votes in [valid, invalid, *[row["votes"] for row in nominators]]:
        if min(votes.values()) < 0 or votes["advance"] + votes["election_day"] != votes["total"]:
            raise ValueError(f"{code}: inconsistent vote split")
    if valid["total"] + invalid["total"] != ballots:
        raise ValueError(f"{code}: valid and invalid votes do not reconcile to all ballots")
    if {key: sum(row["votes"][key] for row in nominators) for key in VOTE_FIELDS} != valid:
        raise ValueError(f"{code}: nominator votes do not reconcile to valid votes")
    if sum(row["seats"] for row in nominators) != seats:
        raise ValueError(f"{code}: nominator seats do not reconcile to seats")
    if len({row["id"] for row in nominators}) != len(nominators):
        raise ValueError(f"{code}: duplicate nominator ID")

    return {
        "code": code,
        "parent": None if code == "FI" else "FI",
        "name_fi": names["name"],
        "name_sv": names["name-in-swedish"],
        "valid_votes": valid,
        "invalid_votes": invalid,
        "total_ballots": ballots,
        "seats": seats,
        "nominators": nominators,
    }


def build_catalog(directory):
    area_results = read_archive(directory, "area_results")
    nominator_results = read_archive(directory, "nominator_results")
    areas = [read_area(code, area_results[code], nominator_results[code]) for code in AREA_CODES]
    country, *districts = areas
    for category in ("valid_votes", "invalid_votes"):
        for key in VOTE_FIELDS:
            if sum(district[category][key] for district in districts) != country[category][key]:
                raise ValueError(f"{category}.{key}: constituency totals do not match Finland")
    for key in ("total_ballots", "seats"):
        if sum(district[key] for district in districts) != country[key]:
            raise ValueError(f"{key}: constituency totals do not match Finland")
    return {
        "schema_version": 1,
        "country_code": "FI",
        "election_id": "EKV-2023",
        "election_name_fi": "Eduskuntavaalit 2023",
        "election_name_sv": "Riksdagsvalet 2023",
        "election_date": "2023-04-02",
        "confirmed_on": "2023-04-05",
        "authority": "Oikeusministeriö",
        "summary_url": BASE_URL + "fi/tulos_kokomaa.html",
        "sources": {
            key: {"archive_url": BASE_URL + f"{filename}.zip", "xml_sha256": digest}
            for key, (filename, _, digest) in SOURCES.items()
        },
        "labels_fi": {
            "constituency": "Vaalipiiri",
            "nominators": "Ehdokasasettajat",
            "valid_votes": "Hyväksytyt äänet",
            "invalid_votes": "Mitättömät äänet",
            "advance": "Ennakkoäänet",
            "election_day": "Vaalipäivän äänet",
        },
        "areas": areas,
    }


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("source_directory", type=Path)
    parser.add_argument("--output", type=Path, default=DEFAULT_OUTPUT)
    args = parser.parse_args()
    try:
        catalog = build_catalog(args.source_directory)
        args.output.write_text(json.dumps(catalog, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    except (BadZipFile, OSError, ValueError, KeyError, ET.ParseError) as error:
        parser.exit(1, f"{error}\n")


if __name__ == "__main__":
    main()
