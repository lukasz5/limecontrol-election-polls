#!/usr/bin/env python3
"""Build the self-contained, reproducible LimeSurvey plugin ZIP."""
import hashlib
from pathlib import Path
from xml.etree import ElementTree
from zipfile import ZIP_DEFLATED, ZipFile, ZipInfo
from tempfile import TemporaryDirectory

root = Path(__file__).resolve().parents[1]
plugin = root / "LimeControlElectionPolls"
version = ElementTree.parse(plugin / "config.xml").findtext("metadata/version")
required = [
    "src/CampaignCountries.php", "src/WesternCampaignCountries.php", "src/OtherCampaignCountries.php",
    "views/countryHistory.php", "src/UsArchive.php", "data/us/president-2024.json",
    "src/Text.php", "lang/en.php",
    "LimeControlElectionPolls.php", "src/PkwCatalog.php", "src/PollStore.php", "src/Admin.php", "src/Ballot.php",
    "src/CampaignPlanner.php", "views/planner.php", "views/plannerCalendar.php", "views/plannerForm.php", "views/plannerProjects.php",
    "src/ElectionMapAdmin.php", "src/ElectionMapCanvas.php", "src/ElectionMapUnit.php", "src/ElectionMapActivities.php", "src/ElectionMapData.php",
    "src/PolishElectionMap.php", "src/GermanAmericanElectionMap.php", "src/InternationalElectionMap.php", "src/ExtraElectionMap.php", "src/MediterraneanElectionMap.php",
    "data/election-maps/pl/sejmik-2018.json", "data/election-maps/pl/sejmik-2024.json", "data/election-maps/DE.json", "data/election-maps/US.json",
    "views/electionMap.php", "assets/election-map.js", "assets/election-map.css",
    "src/Coordination.php", "src/CoordinationAdmin.php", "src/MaterialProviders.php", "src/CampaignMaterials.php", "src/MaterialsAdmin.php", "views/materials.php", "views/coordination.php",
    "data/routes/country-outlines.json", "assets/route-map-picker.js", "views/routePointPicker.php",
    "assets/field-share.js", "src/FieldRoutes.php", "src/FieldNavigation.php", "views/fieldRoute.php", "views/fieldShare.php",
    "src/RouteMap.php", "src/RoutePlanning.php", "src/RouteGeography.php", "src/RouteSchedule.php",
    "data/routes/poland-outline.json", "data/route-localities-pl.json", "views/routeAnalysis.php", "views/routeSchedule.php",
    "src/CampaignRoute.php", "src/IndependentCampaigns.php", "views/plannerRoute.php", "views/members.php",
    "src/CommitteeAreas.php", "src/CommitteeSupport.php", "views/committee.php",
    "src/MayorCatalog.php", "src/CouncilCatalog.php", "src/LocalArchive.php", "src/ExitArchive.php",
    "src/ExitAdmin.php", "src/ExitStore.php", "src/ExitDesign.php", "src/ExitEstimate.php", "src/ExitInterval.php", "src/ExitSensitivity.php",
    "src/ExitStep.php", "src/ExitFrameSize.php", "views/exitAdaptiveEvidence.php", "data/adaptive-evidence.json",
    "data/frame-size/manifest.json", "data/frame-size/2018.json", "data/frame-size/2024.json",
    "views/panel.php", "views/localHistory.php", "views/exit.php", "views/exitPaper.php", "views/exitDesignEvidence.php", "data/design-selection.json",
    "examples/fala-1.lss", "examples/fala-2.lss",
]
for collection, years in {"pkw": [2018, 2024], "councils": [2014, 2018, 2024], "mayors": [2014, 2018, 2024]}.items():
    required.extend(f"data/{collection}/{year}.json" for year in years)
for collection, countries in {
    "world": "AT BE BG CH CZ DK ES FI FR HR HU IE IT LT NL PT RO SE SK",
    "extra": "CY EE LU LV SI",
    "mediterranean": "GR MT",
}.items():
    required.extend(f"data/election-maps/{collection}/{code}.json" for code in countries.split())
for file in required:
    if not (plugin / file).is_file():
        raise SystemExit(f"Missing plugin file: {file}")
dist = root / "dist"
dist.mkdir(exist_ok=True)
with TemporaryDirectory(dir=dist) as temp:
    out = Path(temp) / f"{plugin.name}-{version}.zip"
    files = {f.relative_to(plugin): f for f in plugin.rglob("*") if f.is_file() and not any(p.startswith(".") for p in f.relative_to(plugin).parts)}
    # Preserve the exact notice shipped in a previously qualified release.
    release_notice = root / "scripts" / "release-inputs" / version / "LICENSE.txt"
    files[Path("LICENSE.txt")] = release_notice if release_notice.is_file() else root / "LICENSE"
    files[Path("README.md")] = root / "README.md"
    files[Path("README.en.md")] = root / "README.en.md"
    for doc in ["README.md", "councils.md", "mayors.md", "usa.md"]:
        files[Path("data") / doc] = root / "data" / doc
    for doc in ["plan.md", "planner.md", "election-maps.md", "polish-election-map.md", "international-election-maps.md", "extra-election-maps.md", "mediterranean-election-maps.md", "coordination.md", "campaign-organisation.md", "materials.md", "countries.md", "route-providers.md", "committee-report.md", "exit-intervals.md", "coverage-2024.md", "refusal-sensitivity.md", "design-2018-2024.md", "adaptive-step.md", "exit-frame-sizes.md"]:
        files[Path("docs") / doc] = root / "docs" / doc
    for name in ["international-sources.json", "extra-sources.json"]:
        manifest = Path("scripts/election-maps") / name
        files[manifest] = root / manifest
    for doc in (root / "docs/countries").glob("*/*.md"):
        files[doc.relative_to(root)] = doc
    with ZipFile(out, "w", ZIP_DEFLATED) as archive:
        for key, file in sorted(files.items()):
            if file.is_symlink():
                raise ValueError(f"Unexpected symlink: {file}")
            entry = ZipInfo(f"{plugin.name}/{key.as_posix()}", (2026, 11, 27, 0, 0, 0))
            entry.create_system = 3
            entry.external_attr = 0o100644 << 16
            data = file.read_bytes()
            if key == Path("README.md"):
                data = data.replace(b"(LimeControlElectionPolls/examples/", b"(examples/").replace(b"(LICENSE)", b"(LICENSE.txt)")
            archive.writestr(entry, data, compress_type=ZIP_DEFLATED, compresslevel=9)
    with ZipFile(out) as z:
        if z.testzip():
            raise ValueError("Corrupt archive")
    line = f"{hashlib.sha256(out.read_bytes()).hexdigest()}  {out.name}\n"
    out.replace(dist / out.name)
    (dist / "SHA256SUMS").write_text("".join(
        f"{hashlib.sha256(p.read_bytes()).hexdigest()}  {p.name}\n" for p in sorted(dist.glob(f"{plugin.name}-*.zip"))
    ))
    print(line, end="")
