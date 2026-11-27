"""Verify paired design results and the six rows included in the native sampling form."""
import argparse
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
BENCHMARKS = ("n4_k10", "n4_k5", "n8_k5")
MODES = ("fixed", "size", "size_small")


def load_year(year, precision=False):
    series = "precision" if precision else "grid"
    reps = 500 if precision else 100
    data = json.loads((ROOT / f"scripts/adaptive-{series}-{year}.json").read_text())
    previous = json.loads((ROOT / f"scripts/design-grid-{year}.json").read_text())
    assert data["year"] == year and data["design"]["country_reps"] == reps
    if precision:
        assert (data["design"]["first_replicate_index"], data["design"]["last_replicate_index"]) == (100, 599)
    assert data["population"] == previous["population"]
    for bench in (("n4_k10",) if precision else BENCHMARKS):
        base = data["cells"][f"{bench}_fixed"]
        if not precision:
            assert base == previous["cells"][bench]
        for mode in MODES[1:]:
            for scenario in ("mcar", "mnar"):
                ref = base[scenario]
                test = data["cells"][f"{bench}_{mode}"][scenario]
                diff = data["paired_differences"][bench][mode][scenario]
                assert ref["fieldwork"]["mean_points_country"] == test["fieldwork"]["mean_points_country"]
                g = test["groups"]["all"]
                assert g["planned"] == data["population"]["option_district_pairs"] * reps
                assert 0 < g["covered"] <= g["issued"] <= g["planned"]
                assert sum(test["unavailable"].values()) + g["issued"] == g["planned"]
                for metric in ("available", "coverage", "joint"):
                    delta = g[metric + "_pct"] - ref["groups"]["all"][metric + "_pct"]
                    assert abs(delta - diff[metric + "_delta_pp"]) < 0.000002
                    assert diff["mcse_" + metric + "_delta_pp"] >= 0
                cost = 100 * (test["fieldwork"]["mean_completed_country"] / ref["fieldwork"]["mean_completed_country"] - 1)
                assert abs(diff["completed_delta_pct"] - cost) < 0.0001
    return data


def meets_criteria(data, bench, mode):
    outcome = data["cells"][f"{bench}_{mode}"]["mcar"]["groups"]["all"]
    diff = data["paired_differences"][bench][mode]["mcar"]
    return (94 <= outcome["coverage_pct"] <= 96 and abs(diff["completed_delta_pct"]) <= 5
            and diff["available_delta_pp"] > 0 and diff["joint_delta_pp"] > 0)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--write", action="store_true", help="refresh the compact data file included in the plugin")
    args = parser.parse_args()
    years = {year: load_year(year) for year in (2018, 2024)}
    rows = []
    for year in years:
        data = load_year(year, precision=True)
        for mode in MODES:
            result = data["cells"]["n4_k10_" + mode]["mcar"]
            all_lists = result["groups"]["all"]
            rows.append(dict(year=year, mode=mode, completed=result["fieldwork"]["mean_completed_district"],
                             **{key: all_lists[key + "_pct"] for key in ("available", "coverage", "joint")}))
    body = json.dumps({"replications": 500, "rows": rows}, indent=2, ensure_ascii=False) + "\n"
    target = ROOT / "LimeControlElectionPolls/data/adaptive-evidence.json"
    if args.write:
        target.write_text(body)
    assert target.read_text() == body
    for bench in BENCHMARKS:
        eligible = [m for m in MODES[1:] if meets_criteria(years[2018], bench, m)]
        winner = max(eligible, key=lambda m: years[2018]["paired_differences"][bench][m]["mcar"]["joint_delta_pp"], default=None)
        verified = bool(winner and meets_criteria(years[2024], bench, winner))
        print(f"{bench}  selected in 2018: {winner}, met criteria again in 2024: {verified}")


if __name__ == "__main__":
    main()
