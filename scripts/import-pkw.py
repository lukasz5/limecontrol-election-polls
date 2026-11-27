#!/usr/bin/env python3
"""Make read-only sejmik data packs from the two reviewed official KBW ZIPs."""
import argparse
from collections import Counter, defaultdict
import csv
from datetime import date
import hashlib
import io
import json
import os
from pathlib import Path
import re
import tempfile
from urllib.request import urlopen
from zipfile import ZipFile

from pkw_reference import verify_candidates, verify_reference

BASE = "https://danewyborcze.kbw.gov.pl/"
SOURCES = {
    2018: {
        "date": "2018-10-21", "page": "indexd795.html",
        "file": "wyniki_gl_na_kand_po_obwodach_sw_csv.zip",
        "sha256": "dff0ed8316615213fdb575f0a4a6a1a235b6d23e88b9042fbad4ff85c6b5e495",
        "reference": "2018-sejmiki.zip",
        "reference_sha256": "6a0020771648d9c27c0a70f1f4e5fdd54747a22094f93090a102f9dcf7e147fd",
        "announcement": "https://eli.gov.pl/eli/DU/2018/2069/ogl",
        "precincts": 26983, "valid": 15433536,
    },
    2024: {
        "date": "2024-04-07", "page": "indexbea2.html",
        "file": "protokoly_po_obwodach_sejmik_wojewodztwa_csv.zip",
        "sha256": "a4bd284845f3d9630180417714329c278be2ada92798450eb8658b1d13022d3c",
        "reference": "wyniki_glosowania_na_listy_kandydatow_do_sejmikow_wojewodztw.zip",
        "reference_sha256": "24d829b3858288aaf3144ee56347f50bf5e3fd4dd0b99d10f896ac1eaba76e50",
        "announcement": "https://eli.gov.pl/eli/DU/2024/543/ogl",
        "candidates": "kandydaci_sejmiki_wojewodztw_csv.zip",
        "candidates_sha256": "bf54cf76ba6d9871b54ecc26c56a24334bc6b38de532734158b8289d0d021d59",
        "precincts": 31456, "valid": 14417065,
    },
}
LEVELS = {"PL": "kraj", "W": "wojewodztwo", "P": "powiat", "G": "gmina",
          "B": "dzielnica", "D": "okreg", "O": "obwod"}
VALID = "Liczba głosów ważnych oddanych łącznie na wszystkie listy kandydatów"
GEOMETRY = {
    2018: ["Kod TERYT", "Numer obwodu", "Okręg"],
    2024: ["Teryt Gminy", "Nr komisji", "Nr okręgu"],
}
DEST = Path(__file__).resolve().parents[1] / "LimeControlElectionPolls" / "data" / "pkw"


def as_json(value):
    return (json.dumps(value, ensure_ascii=False, sort_keys=True, separators=(",", ":")) + "\n").encode()


def source_bytes(path, url, checksum):
    if path:
        data = path.read_bytes()
    else:
        with urlopen(url, timeout=120) as reply:
            data = reply.read()
    if hashlib.sha256(data).hexdigest() != checksum:
        raise ValueError(f"Source SHA-256 differs from the reviewed revision: {url}")
    return io.BytesIO(data)


def list_columns(year, header):
    rx = (r"Lista nr (\d+) - (.+) - (\S+)" if year == 2018
          else r"Głosy na listę nr (\d+) - (.+)")
    columns = []
    for col, label in enumerate(header):
        matched = re.fullmatch(rx, label)
        if matched:
            number, name = matched[1], matched[2]
            ident = matched[3] if year == 2018 else name
            columns.append((col, int(number), ident, name))
    if not columns:
        raise ValueError("Missing committee columns")
    return columns


def collect(year, data):
    areas = {}
    parties = {}
    ballots = defaultdict(dict)

    def add(code, name, parent, votes, district):
        if code not in areas:
            areas[code] = {"name": name, "parent": parent, "votes": Counter(), "districts": set()}
        area = areas[code]
        if (area["name"], area["parent"]) != (name, parent):
            raise ValueError(f"Inconsistent area {code}")
        area["votes"].update(votes)
        area["districts"].add(district)

    with ZipFile(data) as archive:
        for member in sorted(archive.namelist()):
            with archive.open(member) as stream:
                rows = csv.reader(io.TextIOWrapper(stream, encoding="utf-8-sig"), delimiter=";")
                header = next(rows)
                col = {name: i for i, name in enumerate(header)}
                geocols = [col[k] for k in GEOMETRY[year]]
                lists = list_columns(year, header)
                for row in rows:
                    teryt, precinct, district_num = [row[i] for i in geocols]
                    teryt = teryt.zfill(6)
                    if not re.fullmatch(r"\d{6}", teryt) or not all(
                            re.fullmatch(r"[1-9]\d*", n) for n in (precinct, district_num)):
                        raise ValueError(f"Invalid geographical key in {member}")
                    woj = teryt[:2]
                    district = f"D:{woj}:{district_num}"
                    precinct_code = f"O:{teryt}:{precinct}"
                    if precinct_code in areas:
                        raise ValueError(f"Duplicate precinct {precinct_code}")
                    votes = {}
                    for i, number, key, name in lists:
                        if row[i] == "":
                            continue  # other ballot in this regional CSV
                        if year == 2024 and key == "KWW RUCH OBRONY POLSKI":
                            # KBW's territorial workbooks list two separate committees with the same name.
                            regions = {"18": "podkarpackie", "24": "śląskie"}
                            key += "/" + woj
                            name += " (" + regions[woj] + ")"
                        amount = int(row[i])
                        if amount < 0 or key in votes or parties.setdefault(key, name) != name:
                            raise ValueError(f"Invalid committee entry at {precinct_code}")
                        votes[key] = amount
                        if ballots[district].setdefault(key, number) != number:
                            raise ValueError(f"Conflicting ballot number in {district}")
                    if sum(votes.values()) != int(row[col[VALID]]):
                        raise ValueError(f"Sum of list votes differs from protocol at {precinct_code}")
                    if year == 2024:
                        powiat_teryt = "146501" if woj == "14" and teryt[:4] == "1465" else teryt[:4] + "00"
                        if row[col["Teryt Powiatu"]].zfill(6) != powiat_teryt:
                            raise ValueError(f"Unexpected powiat code: {teryt}")
                        wojname = Path(member).name.removeprefix("wojewodztwo_").removesuffix("_utf8.csv")
                    else:
                        wojname = row[col["Województwo"]]
                    county = "P:" + teryt[:4]
                    gmina = "G:" + teryt
                    add("PL", "Polska", None, votes, district)
                    add("W:" + woj, wojname, "PL", votes, district)
                    add(county, row[col["Powiat"]], "W:" + woj, votes, district)
                    add(district, "Okręg nr " + district_num, "W:" + woj, votes, district)
                    if teryt.startswith("1465"):
                        add("G:146501", "m.st. Warszawa", county, votes, district)
                        locality, parent = "B:" + teryt, "G:146501"
                    else:
                        locality, parent = gmina, county
                    add(locality, row[col["Gmina"]], parent, votes, district)
                    add(precinct_code, "Obwód nr " + precinct, locality, votes, district)
    return areas, parties, ballots


def make_pack(year, raw, reference, candidates, retrieved, dest):
    source = SOURCES[year]
    areas, parties, ballots = collect(year, raw)
    counts = Counter(LEVELS[code.split(":")[0]] for code in areas)
    expected = {"kraj": 1, "wojewodztwo": 16, "powiat": 380, "gmina": 2477,
                "dzielnica": 18, "okreg": 85, "obwod": source["precincts"]}
    if (counts != expected or sum(areas["PL"]["votes"].values()) != source["valid"]
            or len(parties) != 28):
        raise ValueError(f"Counts differ from PKW: {counts}")
    checked, incomplete = verify_reference(year, reference, areas)
    codes = {name: f"C{str(year)[-2:]}{i:02d}" for i, name in enumerate(sorted(parties), start=1)}
    buckets = defaultdict(dict)
    for code, area in areas.items():
        votes = {codes[k]: v for k, v in area["votes"].items()}
        districts = sorted(area["districts"])
        record = {"name": area["name"], "parent": area["parent"], "votes": votes, "districts": districts}
        if code == "PL" or code.startswith("W:"):
            buckets["PL"][code] = record
        if code != "PL":
            buckets[code.split(":")[1][:2]][code] = record
    metadata = {
        "year": year, "date": source["date"], "source_page": BASE + source["page"],
        "source_url": BASE + f"dane/{year}/samorzad/" + source["file"],
        "reference_url": BASE + f"dane/{year}/samorzad/" + source["reference"],
        "announcement_url": source["announcement"], "reference_sha256": source["reference_sha256"],
        "verified_reference_rows": checked, "incomplete_reference_rows": incomplete, "sha256": source["sha256"], "imported_at": retrieved,
        "schema": 1, "valid_votes": source["valid"], "counts": counts,
        "committees": {codes[k]: parties[k] for k in parties},
        "ballots": {d: {codes[k]: v for k, v in values.items()} for d, values in ballots.items()},
    }
    if candidates:
        verified_lists, partial_lists = verify_candidates(candidates, areas, ballots)
        metadata["verified_candidate_subtotals"] = verified_lists
        metadata["partial_candidate_subtotals"] = partial_lists
        metadata["candidates_url"] = BASE + f"dane/{year}/samorzad/" + source["candidates"]
        metadata["candidates_sha256"] = source["candidates_sha256"]
    dest.mkdir(parents=True, exist_ok=True)
    # Shards are immutable; switching the single small manifest makes a retry/crash safe.
    with tempfile.TemporaryDirectory(dir=dest) as tmpdir:
        stage = Path(tmpdir) / "release"
        stage.mkdir()
        checksums = {}
        for bucket, records in buckets.items():
            # ZIP handles compression. Native LimeSurvey installers permit JSON by default.
            packed = as_json(records)
            checksums[bucket] = hashlib.sha256(packed).hexdigest()
            (stage / f"{bucket}.json").write_bytes(packed)
        revision = f"{year}-" + hashlib.sha256(as_json(checksums)).hexdigest()[:16]
        version_dir = dest / revision
        try:
            stage.rename(version_dir)
        except OSError:
            if not version_dir.is_dir() or any(hashlib.sha256((version_dir / f"{key}.json").read_bytes()).hexdigest()
                                               != value for key, value in checksums.items()):
                raise
        metadata.update({"revision": revision, "shards": checksums})
        manifest = Path(tmpdir) / "manifest.json"
        manifest.write_bytes(as_json(metadata))
        os.replace(manifest, dest / f"{year}.json")
    return metadata


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("year", choices=sorted(SOURCES), type=int)
    parser.add_argument("--protocols", type=Path, help="local protocol ZIP (defaults to KBW over HTTPS)")
    parser.add_argument("--reference", type=Path, help="local territorial XLSX ZIP (defaults to KBW over HTTPS)")
    parser.add_argument("--candidates", type=Path, help="local independent 2024 candidate results ZIP")
    parser.add_argument("--retrieved-on", type=date.fromisoformat, default=date.today())
    parser.add_argument("--output", type=Path, default=DEST)
    args = parser.parse_args()
    source = SOURCES[args.year]
    base = BASE + f"dane/{args.year}/samorzad/"
    raw = source_bytes(args.protocols, base + source["file"], source["sha256"])
    ref = source_bytes(args.reference, base + source["reference"], source["reference_sha256"])
    candidates = None
    if args.year == 2024:
        candidates = source_bytes(args.candidates, base + source["candidates"], source["candidates_sha256"])
    meta = make_pack(args.year, raw, ref, candidates, args.retrieved_on.isoformat(), args.output)
    print(f"{meta['revision']}: {meta['counts']['obwod']} obwodów, {meta['valid_votes']} głosów ważnych")


if __name__ == "__main__":
    main()
