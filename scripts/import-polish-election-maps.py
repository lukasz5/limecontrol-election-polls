#!/usr/bin/env python3
"""Join the dated GUGiK PRG geometry to the actual PKW assembly ballot for each county/Warsaw borough."""
import argparse
import hashlib
import json
import tempfile
from collections import defaultdict
from pathlib import Path
from zipfile import ZipFile

import pyogrio
import shapely
from pyproj import Transformer

ROOT = Path(__file__).resolve().parents[1] / "LimeControlElectionPolls"
DIGESTS = {
    2018: "fedbc8822bc03b68be339af4387b3af50201e6f2ab03dc6c4d7da0eb428f6ef4",
    2024: "44ee13195b283abab346c43c0db46c4ecc79b32a9111493d6a1a73689bdddb90",
}
LAYERS = {
    2018: ("powiaty", "jednostki_ewidencyjne"),
    2024: ("A02_Granice_powiatow", "A05_Granice_jednostek_ewidencyjnych"),
}


def election(year):
    manifest = json.loads((ROOT / f"data/pkw/{year}.json").read_text())
    units, districts, votes = {}, {}, {}
    national = None
    for bucket, digest in manifest["shards"].items():
        raw = (ROOT / f'data/pkw/{manifest["revision"]}/{bucket}.json').read_bytes()
        if hashlib.sha256(raw).hexdigest() != digest:
            raise ValueError("PKW shard checksum differs")
        records = json.loads(raw)
        for code, row in records.items():
            if code == "PL":
                national = sum(row["votes"].values())
            if code.startswith("D:"):
                districts[code] = "woj. " + records[row["parent"]]["name"] + " · " + row["name"]
                votes[code] = row["votes"]
            elif code.startswith(("P:", "B:")) and code != "P:1465":
                district, = row["districts"]
                units[code] = (district, row["votes"])
    if len(districts) != 85 or set(districts) != set(manifest["ballots"]) or len(units) != 379 + 18:
        raise ValueError("Unexpected PKW territorial coverage")
    sums = defaultdict(lambda: defaultdict(int))
    for district, counts in units.values():
        for party, count in counts.items():
            sums[district][party] += count
    if dict(sums) != votes or sum(sum(v.values()) for v in votes.values()) != national:
        raise ValueError("Territorial pieces do not reproduce the exact votes of each district and committee")
    return units, districts


def transform(geometries, source, target):
    crs = Transformer.from_crs(source, target, always_xy=True)
    return shapely.transform(geometries, crs.transform, interleaved=False)


def read_units(archive, year, work):
    shapes = {}
    for name in LAYERS[year]:
        paths = [n for n in archive.namelist() if Path(n).stem == name and Path(n).suffix in {".shp", ".shx", ".dbf", ".prj", ".cpg"}]
        for member in paths:
            archive.extract(member, work)
        layer, = [work / n for n in paths if n.endswith(".shp")]
        info = pyogrio.read_info(layer)
        code_field, = [f for f in info["fields"] if f.lower() == "jpt_kod_je"]
        county = name == LAYERS[year][0]
        where = None if county else f"{code_field} LIKE '1465%'"
        meta, _, wkb, (ids,) = pyogrio.raw.read(layer, columns=[code_field], where=where)
        geometries = transform(shapely.from_wkb(wkb), meta["crs"], 2180)
        for code, shape in zip(ids, geometries, strict=True):
            if county and code == "1465":
                continue  # Its 18 boroughs elect three separate ballots.
            if not county and not code.endswith("_8"):
                raise ValueError(f"Unexpected Warsaw cadastral unit {code}")
            key = "P:" + code if county else "B:" + code[:-2]
            if key in shapes:
                raise ValueError(f"Duplicate PRG territorial ID {key}")
            shapes[key] = shape
    return shapes


def assemble(units, shapes, districts):
    if units.keys() != shapes.keys():
        raise ValueError(f"PKW / PRG geography mismatch: {units.keys() ^ shapes.keys()}")
    parts = defaultdict(list)
    for key, (district, _) in sorted(units.items()):
        parts[district].append(shapes[key])
    keys = sorted(districts)
    areas = [shapely.union_all(parts[k]) for k in keys]
    area = sum(p.area for p in areas) / 1e6
    if not 309000 < area < 317000:
        raise ValueError(f"Unexpected total area in km²: {area}")
    # Simplify the shared coverage together so a border has the same vertices on either side.
    coverage = shapely.coverage_clean(areas, snapping_distance=.1, gap_width=1)
    if not shapely.coverage_is_valid(coverage):
        raise ValueError("Cannot obtain an edge-matched source coverage")
    simplified = shapely.coverage_simplify(coverage, 120)
    # Clean any sub-metre artefacts of output quantisation on the whole coverage.
    geographic = shapely.set_precision(transform(simplified, 2180, 4326), 1e-5)
    geographic = shapely.coverage_clean(geographic, snapping_distance=1e-8)
    if not shapely.coverage_is_valid(geographic):
        raise ValueError("Display boundaries have overlapping or mismatched edges")
    results = {}
    for key, source, display, geo in zip(keys, areas, simplified, geographic, strict=True):
        if display.is_empty or not display.is_valid or abs(display.area / source.area - 1) > .015:
            raise ValueError(f"Invalid display geometry in {key}")
        # Preserve holes, islands and ring closure. Five decimals give about one metre in Poland.
        polys = list(geo.geoms) if geo.geom_type == "MultiPolygon" else [geo]
        rings = [[[[round(x, 5), round(y, 5)] for x, y in ring.coords]
                  for ring in (p.exterior, *p.interiors)] for p in polys]
        results[key] = {"name": districts[key], "polygons": rings}
    return results


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("year", type=int, choices=DIGESTS)
    parser.add_argument("archive", type=Path, help="Official PRG_jednostki_administracyjne_YEAR.zip")
    parser.add_argument("--output", type=Path)
    args = parser.parse_args()
    with args.archive.open("rb") as archive:
        if hashlib.file_digest(archive, "sha256").hexdigest() != DIGESTS[args.year]:
            raise ValueError("This is not the verified PRG yearly archive")
    units, districts = election(args.year)
    with ZipFile(args.archive) as archive, tempfile.TemporaryDirectory() as temp:
        shapes = read_units(archive, args.year, Path(temp))
    features = assemble(units, shapes, districts)
    result = {"year": args.year, "prg_sha256": DIGESTS[args.year], "districts": features}
    target = args.output or ROOT / f"data/election-maps/pl/sejmik-{args.year}.json"
    target.write_text(json.dumps(result, ensure_ascii=False, separators=(",", ":"), allow_nan=False) + "\n", encoding="utf-8")
    print(f"{args.year}: {len(units)} territorial units, {len(features)} districts, {target.stat().st_size} bytes")


if __name__ == "__main__":
    main()
