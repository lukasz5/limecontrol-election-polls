#!/usr/bin/env python3
# SPDX-License-Identifier: GPL-2.0-or-later
"""Extract the first count from the January 2026 official booklet."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import subprocess
import sys
import unicodedata

BOOKLET = "https://www.presidentialelection.ie/wp-content/uploads/2026/01/Presidential-Elections-1938-2025.pdf"
BOOKLET_SHA256 = "54b8b8ebef95c1dfa7c777e09d77dc2bbb335ad5ede17541af9ffd5f7c93eba0"
SUMMARY = "https://www.presidentialelection.ie/2025-presidential-election/index.html"
CANDIDATES = {
    "connolly": "Catherine Martina Ann Connolly",
    "gavin": "Jim Gavin",
    "humphreys": "Heather Humphreys",
}
NUM = r"([0-9]{1,3}(?:,[0-9]{3})*)"
ROW = re.compile(
    r"^[ \t]*(\S.*?)[ \t]{2,}"
    + r"[ \t]+".join([NUM, NUM, r"([0-9]{1,3}\.[0-9]{2})", NUM, NUM, NUM, NUM])
    + r"[ \t]*$",
    re.MULTILINE,
)


def number(value):
    return int(value.replace(",", ""))


def row_result(match):
    name, electorate, total, percentage, connolly, gavin, humphreys, invalid = match.groups()
    votes = dict(zip(CANDIDATES, map(number, [connolly, gavin, humphreys])))
    result = {
        "name": name,
        "electorate": number(electorate),
        "total_poll": number(total),
        "percentage_poll": percentage,
        "total_valid_poll": sum(votes.values()),
        "invalid_votes": number(invalid),
        "first_count": votes,
    }
    if result["total_valid_poll"] + result["invalid_votes"] != result["total_poll"]:
        raise ValueError(f"{name}: First Count and Invalid Votes do not reconcile to Total Poll")
    if not 0 < result["total_poll"] <= result["electorate"]:
        raise ValueError(f"{name}: Total Poll outside Electorate")
    return result


def load(pdf):
    if hashlib.sha256(pdf.read_bytes()).hexdigest() != BOOKLET_SHA256:
        raise ValueError("PDF differs from the January 2026 edition identified in the IE README")
    page = subprocess.run(
        ["pdftotext", "-layout", "-f", "53", "-l", "53", str(pdf.resolve()), "-"],
        check=True, capture_output=True, encoding="utf-8",
    ).stdout
    constituencies = {}
    totals = None
    for match in ROW.finditer(page):
        result = row_result(match)
        name = result["name"]
        if name == "Total":
            if totals is not None:
                raise ValueError("Duplicate Total row")
            totals = result
            continue
        slug = unicodedata.normalize("NFKD", name).encode("ascii", "ignore").decode().lower()
        area = "IE:" + re.sub(r"[^a-z0-9]+", "-", slug).strip("-")
        if area in constituencies:
            raise ValueError(f"Duplicate constituency: {name}")
        constituencies[area] = {"parent": "IE", **result}
    if len(constituencies) != 43 or totals is None:
        raise ValueError("Expected 43 constituency rows and the national Total")
    for field in ("electorate", "total_poll", "total_valid_poll", "invalid_votes"):
        if sum(row[field] for row in constituencies.values()) != totals[field]:
            raise ValueError(f"Constituencies do not reconcile to Total for {field}")
    for candidate in CANDIDATES:
        if sum(row["first_count"][candidate] for row in constituencies.values()) != totals["first_count"][candidate]:
            raise ValueError(f"Constituencies do not reconcile to Total for {candidate}")

    return {
        "schema_version": 1,
        "country_code": "IE",
        "election_id": "ie-presidential-2025",
        "name": "An Toghchán Uachtaráin 2025",
        "poll_date": "2025-10-24",
        "authority": "Presidential Returning Officer",
        "sources": {"national_summary": SUMMARY, "constituency_results": BOOKLET,
                    "constituency_results_pdf_page": 53, "pdf_sha256": BOOKLET_SHA256},
        "labels": {"electorate": "Electorate", "total_poll": "Total Poll",
                   "percentage_poll": "Percentage poll", "total_valid_poll": "Total Valid Poll",
                   "invalid_votes": "Invalid Votes", "first_count": "First Count", "quota": "Quota"},
        "candidates": CANDIDATES,
        "national": {**totals, "name": "Ireland", "quota": totals["total_valid_poll"] // 2 + 1,
                     "elected": "connolly"},
        "constituencies": constituencies,
    }


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("pdf", type=Path, help="Official booklet PDF (January 2026 edition)")
    args = parser.parse_args()
    try:
        result = load(args.pdf)
    except (OSError, ValueError, subprocess.CalledProcessError) as error:
        parser.exit(1, f"Import failed: {error}\n")
    sys.stdout.buffer.write((json.dumps(result, ensure_ascii=False, indent=2) + "\n").encode("utf-8"))


if __name__ == "__main__":
    main()
