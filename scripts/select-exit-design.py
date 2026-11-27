#!/usr/bin/env python3
"""Reproduce the pre-specified design selection from the two PKW backtests."""
import argparse
import json
from fractions import Fraction
from pathlib import Path

ROOT = Path(__file__).resolve().parent
N_VALUES = (2, 4, 8, 12)
STEPS = (1, 2, 5, 10)
PLANS = [(n, k) for n in N_VALUES for k in STEPS]
EXTRACT = ROOT.parent / "LimeControlElectionPolls/data/design-selection.json"
REPORT = ROOT.parent / "docs/design-2018-2024.md"
ROLE_NAMES = {"coverage": "Pokrycie w pełnej siatce", "limited": "Ograniczona obsada", "joint": "Najwięcej wyznaczonych i trafnych"}


def read_year(year):
    data = json.loads((ROOT / f"design-grid-{year}.json").read_text(encoding="utf-8"))
    assert data["year"] == year
    pop = data["population"]
    reps = data["design"]["country_reps"]
    assert reps == 100 and pop["districts"] == 85 and pop["strata"] == 382
    assert (pop["precincts"], pop["valid_votes"], pop["option_district_pairs"]) == {
        2018: (26983, 15433536, 937), 2024: (31456, 14417065, 706)}[year]
    for n, k in PLANS:
        for scenario in ("mcar", "mnar"):
            result = cell(data, (n, k), scenario)
            all_lists = result["groups"]["all"]
            planned, issued, covered = (all_lists[key] for key in ("planned", "issued", "covered"))
            assert planned == pop["option_district_pairs"] * reps
            assert 0 < issued <= planned and 0 <= covered <= issued
            assert planned - issued == sum(result["unavailable"].values())
            assert sum(result["report_status"].values()) == reps * pop["districts"]
            assert sum(result["groups"][group]["planned"] for group in ("under5", "atleast5")) == planned
            assert sum(result["groups"][group]["issued"] for group in ("under5", "atleast5")) == issued
            assert sum(result["groups"][group]["covered"] for group in ("under5", "atleast5")) == covered
            assert result["groups"]["leader"]["planned"] == reps * pop["districts"]
            field = result["fieldwork"]
            assert field["mean_points_country"] == pop["strata"] * n
            assert 0 <= field["mean_completed_country"] <= field["mean_invited_country"]
            for group in result["groups"].values():
                assert 0 <= group["covered"] <= group["issued"] <= group["planned"]
            for metric, num, den in (("available_pct", issued, planned), ("coverage_pct", covered, issued), ("joint_pct", covered, planned)):
                assert abs(all_lists[metric] - 100 * num / den) < 0.0001, (year, n, k, scenario, metric)
    return data


def cell(data, plan, scenario):
    n, k = plan
    return data["cells"][f"n{n}_k{k}"][scenario]


def choose(data, plans, prioritize_joint=False):
    def rank(plan):
        result = cell(data, plan, "mcar")
        g = result["groups"]["all"]
        coverage = Fraction(g["covered"], g["issued"])
        joint = Fraction(g["covered"], g["planned"])
        distance = max(Fraction(94, 100) - coverage, 0, coverage - Fraction(96, 100))
        field = result["fieldwork"]
        n, k = plan
        return (0 if prioritize_joint else distance, -joint,
                field["mean_points_country"], field["mean_invited_country"], n, -k)

    return min(plans, key=rank)


def reference_extract():
    training = read_year(2018)
    smaller = [plan for plan in PLANS if plan[0] <= 4 and plan[1] >= 5]
    selected = {
        "coverage": choose(training, PLANS),
        "limited": choose(training, smaller),
        "joint": choose(training, PLANS, prioritize_joint=True),
    }
    validation = read_year(2024)
    plans = []
    for role, plan in selected.items():
        n, k = plan
        years = {}
        for year, data in (("2018", training), ("2024", validation)):
            result = cell(data, plan, "mcar")
            g = result["groups"]["all"]
            field = result["fieldwork"]
            years[year] = {"conditional": g["coverage_pct"], "available": g["available_pct"], "joint": g["joint_pct"],
                           "stations": field["mean_points_district"], "invited": field["mean_invited_district"]}
        plans.append({"role": role, "n": n, "k": k, "years": years})
    return {"basis_year": 2018, "validation_year": 2024, "repetitions": training["design"]["country_reps"], "plans": plans}


def report_table(extract):
    rows = ["| Cel wyboru | Obwody na warstwę | Krok | Rok | Pokrycie C | Dostępność | Wyznaczenie i trafienie J | Obwody / okręg | Zaproszenia / okręg |",
            "| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |"]
    for plan in extract["plans"]:
        for year, metrics in plan["years"].items():
            values = [ROLE_NAMES[plan["role"]], str(plan["n"]), str(plan["k"]), year]
            for key in ("conditional", "available", "joint"):
                values.append(f"{metrics[key]:.2f}%".replace(".", ","))
            values.append(f"{metrics['stations']:.1f}".replace(".", ","))
            values.append(f"{metrics['invited']:,.0f}".replace(",", " "))
            rows.append("| " + " | ".join(values) + " |")
    return "\n".join(rows)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--write", action="store_true", help="write the compact reference used by the plugin")
    args = parser.parse_args()
    extract = reference_extract()
    table = report_table(extract)
    if args.write:
        EXTRACT.write_text(json.dumps(extract, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    else:
        if json.loads(EXTRACT.read_text(encoding="utf-8")) != extract:
            raise SystemExit("Packaged reference is inconsistent with the independent 2018 choice or 2024 results.")
        if table not in REPORT.read_text(encoding="utf-8"):
            raise SystemExit("Comparison table in the report differs from the selected designs.")
    print(table)


if __name__ == "__main__":
    main()
