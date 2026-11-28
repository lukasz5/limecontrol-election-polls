#!/usr/bin/env python3
"""Build the offline display layer from Natural Earth's pinned 1:50m map subunits."""
import argparse
import hashlib
import json
import math
from pathlib import Path

SOURCE = "https://raw.githubusercontent.com/nvkelso/natural-earth-vector/v5.1.2/geojson/ne_50m_admin_0_map_subunits.geojson"
DIGEST = "b1df8433477614c89e6b724990a7ab3733ec647559863321b6255c3fa3fce3ec"
TARGET = Path(__file__).resolve().parents[1] / "LimeControlElectionPolls/data/routes/country-outlines.json"
COUNTRIES = set("AT BE BG HR CY CZ DK EE FI FR DE GR HU IE IT LV LT LU MT NL PL PT RO SK SI ES SE CH US".split())
SOVEREIGNS = {"FR1": "FR", "DN1": "DK", "NL1": "NL", "US1": "US", "FI1": "FI"}
MAIN = {"FR": "FXX", "US": "USB", "NL": "NLD", "DK": "DNK", "ES": "ESX", "PT": "PRX", "IT": "ITX", "FI": "FIN"}
LABELS = {"USB": "48 stanów i Dystrykt Kolumbii", "FXX": "Francja kontynentalna", "ESX": "Hiszpania kontynentalna",
          "PRX": "Portugalia kontynentalna", "ITX": "Włochy kontynentalne", "BFR": "Flandria", "BWR": "Walonia"}


def simplify(points, tolerance):
    """Douglas–Peucker on a split ring; keep even the smallest islands."""
    ax, ay = points[0]
    bx, by = points[-1]
    dx, dy = bx - ax, by - ay
    length = dx * dx + dy * dy
    distance, index = 0, 0
    for i, (x, y) in enumerate(points[1:-1], 1):
        t = min(1, max(0, ((x - ax) * dx + (y - ay) * dy) / length)) if length else 0
        d = math.hypot(x - ax - t * dx, y - ay - t * dy)
        if d > distance:
            index, distance = i, d
    if distance <= tolerance:
        return [points[0], points[-1]]
    return simplify(points[:index + 1], tolerance)[:-1] + simplify(points[index:], tolerance)


def ring_geometry(ring):
    # Relative tolerance preserves shape in microstates and islands.
    width = max(p[0] for p in ring) - min(p[0] for p in ring)
    height = max(p[1] for p in ring) - min(p[1] for p in ring)
    reduced = simplify(ring, min(0.045, max(width, height) / 80))
    if len(reduced) < 4:
        reduced = ring
    return [[round(x, 4), round(y, 4)] for x, y in reduced]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("source", type=Path, help=SOURCE)
    parser.add_argument("--output", type=Path, default=TARGET)
    args = parser.parse_args()
    data = args.source.read_bytes()
    if hashlib.sha256(data).hexdigest() != DIGEST:
        parser.error("Unexpected source SHA256")
    countries = {}
    for feature in json.loads(data)["features"]:
        props = feature["properties"]
        code = SOVEREIGNS.get(props["SOV_A3"], props["ISO_A2_EH"])
        if props["SU_A3"] == "ALD":
            code = "FI"
        if code not in COUNTRIES:
            continue
        geometry = feature["geometry"]
        polys = geometry["coordinates"] if geometry["type"] == "MultiPolygon" else [geometry["coordinates"]]
        key = props["SU_A3"]
        countries.setdefault(code, []).append({
            "key": key, "name": LABELS.get(key, props["NAME_PL"] or props["SUBUNIT"]),
            "polygons": [[ring_geometry(ring) for ring in polygon] for polygon in polys],
        })
    if set(countries) != COUNTRIES:
        parser.error("Missing a country module")
    result = {}
    for code, groups in sorted(countries.items()):
        groups.sort(key=lambda g: (g["key"] != MAIN.get(code), g["name"]))
        result[code] = {"main": MAIN.get(code, ""),"groups": groups}
    args.output.write_text(json.dumps(result, ensure_ascii=False, separators=(",", ":")) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
