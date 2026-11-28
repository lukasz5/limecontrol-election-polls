#!/usr/bin/env python3
# SPDX-License-Identifier: GPL-2.0-or-later
"""Normalize the official Riigikogu 2023 XML reports into a country data file."""

import argparse
from collections import Counter
from decimal import Decimal, ROUND_HALF_UP
import json
from pathlib import Path
import xml.etree.ElementTree as ET

EVENT = "RK_2023"
DATE = "2023-03-05"
API = f"https://opendata.valimised.ee/api/{EVENT}"
RESULTS = "RESULTS"
DETAIL = "VOTING_RESULT_IN_COUNTIES"
NAMESPACES = {
    RESULTS: "https://opendata.valimised.ee/schemas/election-result/rk/v2/",
    DETAIL: "https://opendata.valimised.ee/schemas/detailed-voting-result/greater-municipality/rk/v1/",
}
INDEPENDENTS = "ÜKSIK"


def require(condition, message):
    if not condition:
        raise ValueError(message)


def field(node, path):
    value = node.findtext(path)
    require(value is not None and value.strip(), f"Missing XML value {path!r}")
    return value.strip()


def read_report(path, kind, payload):
    root = ET.parse(path).getroot()
    prefix = "{" + NAMESPACES[kind] + "}"
    require(root.tag == prefix + "OutputReport", f"Unexpected XML schema in {path}")
    # Strip the verified namespace so the report-specific paths stay readable.
    for element in root.iter():
        if element.tag.startswith(prefix):
            element.tag = element.tag[len(prefix):]
    require(field(root, "electionCode") == EVENT and field(root, "reportType") == kind,
            f"Unexpected election or report type in {path}")
    if kind == RESULTS:
        require(field(root, "electionDate") == DATE, f"Unexpected election date in {path}")
    report = root.find(f"data/{payload}")
    require(report is not None and field(report, "ehakCode") == "0000",
            f"Missing national report in {path}")
    return report


def number(node, path):
    value = field(node, path)
    require(value.isascii() and value.isdecimal(), f"Invalid count for {path}: {value}")
    return int(value)


def index(rows, key):
    result = {}
    for row in rows:
        value = field(row, key)
        require(value not in result, f"Duplicate {key}: {value}")
        result[value] = row
    return result


def counts(node, names):
    return {name: number(node, path) for name, path in names.items()}


def participation(eligible, voters, valid, electronic):
    require(0 <= electronic <= valid <= voters <= eligible and eligible > 0,
            "Inconsistent participation counts")
    turnout = (Decimal(voters) * 100 / eligible).quantize(Decimal("0.1"), ROUND_HALF_UP)
    return {
        "eligible_voters": eligible,
        "voters": voters,
        "turnout_percent": float(turnout),
        "valid_votes": valid,
        "invalid_ballots": voters - valid,
        "valid_paper_votes": valid - electronic,
        "valid_e_votes": electronic,
    }


def completed_votes(node):
    require(field(node, "statistics/eVotesCounted") == "true"
            and number(node, "statistics/confirmedPollingStationsCount")
            == number(node, "statistics/totalPollingStationsCount"),
            "Report contains unconfirmed polling stations or E-hääled")
    return number(node, "statistics/votes")


def national_lists(results):
    parties = index(results.findall("votesAndMandates/party"), "code")
    require(INDEPENDENTS not in parties, "Independent candidate code collides with a party")
    totals = {
        code: {"name": field(row, "name"), "kind": "party",
               **counts(row, {"votes": "votes", "mandates": "numberOfMandates"})}
        for code, row in parties.items()
    }
    independents = results.find("votesAndMandates/independentCandidates")
    require(independents is not None, "Missing Üksikkandidaadid")
    totals[INDEPENDENTS] = {
        "name": "Üksikkandidaadid", "kind": "independent_candidates",
        **counts(independents, {"votes": "votes", "mandates": "numberOfMandates"}),
    }
    return totals


def district_record(result, detailed, turnout, lists):
    district_number = number(result, "number")
    name = field(result, "name")
    require(name == field(detailed, "districtName"), f"District name differs for {district_number}")
    cells = index(detailed.findall("totalRow/votesDistributionRow/votesDistributionCell"), "name")
    valid = completed_votes(result)
    require(valid == number(turnout, "validVotes") == number(cells["Ringkond kokku"], "value"),
            f"Valid vote counts differ for district {district_number}")
    stats = participation(number(turnout, "votersInList"), number(turnout, "votedCount"),
                          valid, number(cells["E-hääled"], "value"))
    require(Decimal(field(turnout, "percentage")) == Decimal(str(stats["turnout_percent"])),
            f"Turnout differs for district {district_number}")

    votes = {}
    for code, row in index(result.findall("voteDistribution/party"), "code").items():
        require(code != INDEPENDENTS and code in lists and lists[code]["name"] == field(row, "name"),
                f"Unknown party {code!r} in district {district_number}")
        votes[code] = number(row, "votes")
    independents = result.findall("voteDistribution/independentCandidate")
    if independents:
        votes[INDEPENDENTS] = sum(number(candidate, "votes") for candidate in independents)
    require(sum(votes.values()) == valid, f"List votes do not reconcile for district {district_number}")
    return {"code": f"EE-RK-{district_number:02d}", "number": district_number, "name": name,
            **stats, "list_votes": votes}


def import_reports(results_file, detail_file):
    results = read_report(results_file, RESULTS, "electionResult")
    detail = read_report(detail_file, DETAIL, "votingResult")
    name = field(results, "adminUnitName")
    require(name == field(detail, "adminUnitName"), "National names differ between reports")
    national_stats = index(detail.findall("overallStatistics/statisticsRow"), "name")
    country = participation(*(number(national_stats[label], "value") for label in (
        "Valijaid", "Hääletanuid", "Kehtivaid sedeleid", "Elektrooniliselt hääletanuid",
    )))
    require(country["valid_votes"] == completed_votes(results)
            and country["invalid_ballots"] == number(national_stats["Kehtetuid sedeleid"], "value"),
            "Published national ballot totals do not reconcile")

    lists = national_lists(results)
    result_districts = index(results.findall("districts/district"), "number")
    detail_districts = index(detail.findall("districts/district"), "districtNumber")
    turnout = index(detail.findall("participation/participationRow"), "name")
    expected = [str(n) for n in range(1, 13)]
    require(set(result_districts) == set(detail_districts) == set(expected),
            "Expected the 12 Riigikogu electoral districts in both reports")
    require(set(turnout) == {field(row, "name") for row in result_districts.values()} | {name},
            "Unexpected units in the participation table")
    districts = [
        district_record(result_districts[n], detail_districts[n],
                        turnout[field(result_districts[n], "name")], lists)
        for n in expected
    ]

    for key, total in country.items():
        if key != "turnout_percent":
            require(sum(district[key] for district in districts) == total,
                    f"District counts do not reconcile for {key}")
    votes_by_list = Counter()
    for district in districts:
        votes_by_list.update(district["list_votes"])
    require(dict(votes_by_list) == {code: row["votes"] for code, row in lists.items()},
            "District list votes do not reconcile with country results")

    return {
        "schema": 1,
        "country_code": "EE",
        "election": {"code": EVENT, "name": "Riigikogu valimised 2023", "date": DATE},
        "source": {
            "publisher": "Riigi valimisteenistus",
            "licence": "CC BY 4.0",
            "reports": [f"{API}/{kind}.xml" for kind in (RESULTS, DETAIL)],
        },
        "labels_et": {
            "district": "Valimisringkond",
            "eligible_voters": "Valijaid nimekirjas",
            "voters": "Hääletanuid",
            "turnout_percent": "Hääletanute osakaal",
            "valid_votes": "Kehtivaid hääli kokku",
            "invalid_ballots": "Kehtetuid sedeleid",
            "valid_paper_votes": "Pabersedeliga antud hääled",
            "valid_e_votes": "E-hääled",
            "mandates": "Mandaate",
        },
        "country": {"name": name, **country, "lists": lists},
        "districts": districts,
    }


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--results", required=True, type=Path, help="Official RESULTS.xml")
    parser.add_argument("--detail", required=True, type=Path,
                        help="Official VOTING_RESULT_IN_COUNTIES.xml")
    args = parser.parse_args()
    try:
        document = import_reports(args.results, args.detail)
    except (OSError, ET.ParseError, ValueError, KeyError) as exc:
        parser.exit(1, f"Riigikogu 2023 import failed: {exc}\n")
    print(json.dumps(document, ensure_ascii=False, indent=2, sort_keys=True))


if __name__ == "__main__":
    main()
