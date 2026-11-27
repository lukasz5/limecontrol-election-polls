#!/usr/bin/env python3
"""Build the offline, unambiguous Polish place-name index from two GeoNames PL.zip archives."""
import argparse
import json
from collections import defaultdict
from pathlib import Path
from zipfile import ZipFile

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("places", type=Path)
parser.add_argument("aliases", type=Path)
args = parser.parse_args()
locations = {}
names = defaultdict(set)
active = {"PPL", "PPLA", "PPLA2", "PPLA3", "PPLA4", "PPLC", "PPLG", "PPLL", "PPLR", "PPLS", "PPLF"}

def add(name, place):
    names[name.strip().lower()].add(place)

with ZipFile(args.places) as archive, archive.open("PL.txt") as records:
    for record in records:
        fields = record.decode("utf-8").rstrip("\r\n").split("\t")
        identifier, name, _, _, latitude, longitude, category, code, country = fields[:9]
        if country == "PL" and category == "P" and code in active:
            locations[identifier] = f"{latitude},{longitude}"
            add(name, identifier)
with ZipFile(args.aliases) as archive, archive.open("PL.txt") as records:
    for record in records:
        fields = record.decode("utf-8").rstrip("\r\n").split("\t")
        identifier, language, name = fields[1:4]
        if identifier in locations and language == "pl" and not any(fields[6:8]) and not fields[9]:
            add(name, identifier)
index = {name: locations[next(iter(ids))] for name, ids in sorted(names.items()) if len(ids) == 1 and name}
out = Path(__file__).resolve().parents[1] / "LimeControlElectionPolls/data/route-localities-pl.json"
with out.open("w", encoding="utf-8") as target:
    target.write("{\n")
    target.write(",\n".join(json.dumps(k, ensure_ascii=False) + ":" + json.dumps(v) for k, v in index.items()))
    target.write("\n}\n")
print(f"{len(locations)} records, {len(index)} unique names, {len(names)-len(index)} ambiguous names omitted.")
