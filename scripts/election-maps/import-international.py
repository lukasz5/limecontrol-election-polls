#!/usr/bin/env python3
"""Rebuild election map geometry from pinned public datasets. See docs/international-election-maps.md."""

import argparse
import csv
import hashlib
import io
import json
import re
import subprocess
import unicodedata
import urllib.request
import xml.etree.ElementTree as ET
from collections import defaultdict
from pathlib import Path
from zipfile import ZipFile

import shapefile
from pyproj import Transformer
from shapely import (
    coverage_clean,
    coverage_is_valid,
    coverage_simplify,
    difference,
    from_wkt,
    make_valid,
    set_precision,
    to_wkt,
    transform,
    union_all,
)
from shapely.geometry import shape
from shapely.ops import unary_union

ROOT = Path(__file__).resolve().parents[2]
OUT = ROOT / "LimeControlElectionPolls/data/election-maps/world"
NE = "https://www.naturalearthdata.com/downloads/10m-cultural-vectors/10m-admin-1-states-provinces/"
NE_CREDIT = "Natural Earth 1:10m, v5.1.2 (2022), domena publiczna. Generalizacja LimeControl."
NE_NOTE = "Podkład poglądowy z wydania 2022. Dopasowanie według kodów jednostek, bez rekonstrukcji prawnego przebiegu granic na dzień głosowania. "
VOTES = "Udział w głosach na pokazane listy lub kandydatów (%)"


# Each row of the crosswalk is an explicit archive identifier; no nearest-neighbour matches.
def coded(keys, values, prefix=""):
    return dict(zip(keys.split(), [prefix + v for v in values.split()], strict=True))


def sequence(keys, prefix, width=2):
    return {key: prefix + str(i).zfill(width) for i, key in enumerate(keys.split(), 1)}


ADAPTERS = {
    "AT": (
        "Okręgi krajów związkowych",
        "9 Landeswahlkreise. Mniejsze Regionalwahlkreise są dostępne w tabelach.",
        {str(i): f"AT:G{i}0000" for i in range(1, 10)},
    ),
    "BE": (
        "Okręgi do Izby Reprezentantów",
        "Dziesięć prowincji i Region Stołeczny Brukseli.",
        coded(
            "VAN BRU WHT VLI WLG WLX WNA VOV VBR WBR VWV",
            "antwerpen brussel-hoofdstad henegouwen limburg luik luxemburg namen oost-vlaanderen vlaams-brabant waals-brabant west-vlaanderen",
            "BE:",
        ),
    ),
    "BG": (
        "Wielomandatowe okręgi wyborcze (MIR)",
        "26 okręgów odpowiadających całym obwodom administracyjnym. Okręgi dzielące miasto Sofia i obwód Płowdiw oraz zagranica są dostępne w tabelach.",
        {
            f"{i:02}": f"BG:MIR:{i + (0 if i < 16 else 1 if i < 22 else 3):02}"
            for i in range(1, 29)
            if i not in (16, 22)
        },
    ),
    "CH": (
        "Okręgi kantonalne",
        "26 kantonów. Wartości procentowe według BFS, o ile opublikowano siłę partii.",
        sequence("ZH BE LU UR SZ OW NW GL ZG FR SO BS BL SH AR AI SG GR AG TG TI VD VS NE GE JU", "CH:K:"),
    ),
    "CZ": (
        "Kraje jako obszary raportowania",
        "14 krajów w wyborach prezydenckich. Zagranica jest dostępna w tabeli.",
        coded(
            "PR ST JC PL KA US LI KR PA VY JM OL ZL MO",
            "010 020 031 032 041 042 051 052 053 063 064 071 072 080",
            "CZ",
        ),
    ),
    "ES": (
        "Prowincje i miasta autonomiczne",
        "52 okręgi do Kongresu. Archiwum obejmuje liczbę uprawnionych i głosujących. Kolor pokazuje frekwencję.",
        sequence(
            "VI AB A AL AV BA PM B BU CC CA CS CR CO C CU GI GR GU SS H HU J LE L LO LU M MA MU NA OR O P GC PO SA TF S SG SE SO T TE TO V VA BI ZA Z CE ML",
            "ES:",
        ),
    ),
    "HU": (
        "Komitaty i Budapeszt jako obszary raportowania",
        "20 jednostek raportowania w ogólnokrajowym okręgu do PE. Miasta na prawach komitatu połączono z odpowiednimi komitatami.",
        {
            part: f"HU-NVI-{i:02}"
            for i, group in enumerate(
                (
                    "BU",
                    "BA PS",
                    "BK KM",
                    "BE BC",
                    "BZ MI",
                    "CS SD HV",
                    "FE SF DU",
                    "GS GY SN",
                    "HB DE",
                    "HE EG",
                    "JN SK",
                    "KE TB",
                    "NO ST",
                    "PE ED",
                    "SO KV",
                    "SZ NY",
                    "TO SS",
                    "VA SH",
                    "VE VM",
                    "ZA ZE NK",
                ),
                1,
            )
            for part in group.split()
        },
    ),
    "PT": (
        "Terytorialne okręgi do Zgromadzenia Republiki",
        "18 dystryktów oraz Azory i Madera. Dwa okręgi emigracyjne mają wyniki w tabelach.",
        {**{f"{i:02}": f"PT:AR:{i:02}" for i in range(1, 19)}, "20": "PT:AR:19", "30": "PT:AR:20"},
    ),
    "RO": (
        "Județe jako obszary raportowania",
        "Archiwum wtyczki obejmuje trzy județe: Harghita, Satu Mare i Tulcea.",
        {key: "RO-" + key for key in ("HR", "SM", "TL")},
    ),
    "SK": (
        "Kraje jako obszary raportowania",
        "8 krajów w jednym ogólnokrajowym okręgu do Rady Narodowej. Jednostka zagraniczna ma wynik w tabeli.",
        sequence("BL TA TC NI ZI BC PV KI", "SK:K:", 1),
    ),
}
SPECIAL = {
    "HR": (
        "Żupanie i Zagrzeb jako obszary raportowania",
        "https://data.gov.hr/ckan/hr/dataset/upravne-jedinice-inspire",
        "Državna geodetska uprava, Registar prostornih jedinica, HAKOM, pobranie 2026, Otvorena dozvola RH.",
        "21 jednostek raportowania wyników prezydenckich według kodu żupanii. Podkład referencyjny z rejestru po głosowaniu. Zagranica ma wynik w tabeli.",
    ),
    "DK": (
        "Storkredse do Folketingu",
        "https://grunddatamodel.datafordeler.dk/CVR/Danmarks%20Administrative%20Geografiske%20Inddeling/Storkreds.html",
        "DAGI, Klimadatastyrelsen, przez Geoinfo. Rejestr 2025, CC BY 4.0.",
        "10 storkredse Danii właściwej według numeru. Geometria referencyjna po wyborach 2022. Grenlandia i Wyspy Owcze są poza zakresem.",
    ),
    "FI": (
        "Okręgi do Eduskunty",
        "https://stat.fi/en/services/statistical-data-services/geographic-data/statistical-areas/municipality-based-statistical-units",
        "Statistics Finland, vaalipiiri4500k_2023, CC BY 4.0.",
        "13 okręgów z urzędowej warstwy dla roku głosowania, połączonych kodem vaalipiiri.",
    ),
    "FR": (
        "Departamenty i terytoria jako obszary raportowania",
        "https://etalab-datasets.geo.data.gouv.fr/contours-administratifs/2022/geojson/departements-1000m.geojson",
        "Etalab, contours administratifs 2022, Licence Ouverte 2.0.",
        "Departamenty i jednostki zamorskie głosowania prezydenckiego. Saint-Martin i Saint-Barthélemy tworzą wspólną jednostkę wyborczą. Francuzi poza Francją mają wynik w tabeli.",
    ),
    "IE": (
        "Okręgi Dáil jako obszary raportowania",
        "https://www.arcgis.com/home/item.html?id=a37ad6a3a6ff47e4a5a0ff313b418448",
        "Tailte Éireann, National Electoral Boundaries 2023, CC BY 4.0.",
        "43 okręgi Dáil użyte przy liczeniu głosów w wyborach prezydenckich 2025. Udział w głosach pierwszej preferencji.",
    ),
    "IT": (
        "Circoscrizioni do Izby Deputowanych",
        "https://www.istat.it/notizia/le-basi-geografiche-dei-nuovi-collegi-elettorali-2/",
        "Istat, Circo_Camera_2020, bazy geograficzne wyborów 2022, CC BY 4.0.",
        "27 krajowych circoscrizioni z danymi o głosach na listy. Archiwum pomija Valle d’Aosta i zagranicę.",
    ),
    "LT": (
        "Samorządy jako obszary raportowania",
        "https://data.gov.lt/datasets/1345/",
        "VĮ Registrų centras, Adresų registras, migawka 3.11.2026, CC BY 4.0.",
        "Referencyjna warstwa samorządowa po wyborach 2024. Połączono 59 samorządów według pełnej nazwy. Wilno agreguje głosowanie zagraniczne i ma wynik w tabeli.",
    ),
    "NL": (
        "Kieskringen do Tweede Kamer",
        "https://www.cbs.nl/nl-nl/dossier/nederland-regionaal/geografische-data/",
        "CBS / PDOK, gemeentelijke indeling 2023 (CC BY 4.0), Kiesraad (przypisanie gmin) i Natural Earth v5.1.2 (wyspy karaibskie, domena publiczna).",
        "Urzędowe gminy z 2023 r. połączono według nadrzędnego kodu kieskring z danych Kiesraad. K20 to trzy wyspy karaibskie, z poglądową geometrią wydania 2022. K12 (Haga) obejmuje głosy z zagranicy i jest dostępny w tabeli.",
    ),
    "SE": (
        "Valkretsar do Riksdagu",
        "https://www.val.se/valresultat-och-statistik/statistik-och-data/radata-fran-val-2002-2022",
        "Valmyndigheten, granice valdistrikt i końcowe przypisanie do valkrets, wybory 2022, otwarte dane z obowiązkiem podania źródła.",
        "29 okręgów utworzonych z obwodów wyborczych według identyfikatorów w wynikach końcowych z tych samych wyborów.",
    ),
}
COUNTS = {
    "AT": 9,
    "BE": 11,
    "BG": 26,
    "CH": 26,
    "CZ": 14,
    "DK": 10,
    "ES": 52,
    "FI": 13,
    "FR": 106,
    "HR": 21,
    "HU": 20,
    "IE": 43,
    "IT": 27,
    "LT": 59,
    "NL": 19,
    "PT": 20,
    "RO": 3,
    "SE": 29,
    "SK": 8,
}
CONTESTS = {
    "AT": ["nationalrat-2024"],
    "BE": ["chamber-2024"],
    "BG": ["2024-10-27"],
    "CH": ["nationalrat-2023"],
    "CZ": ["president-2023-r1", "president-2023-r2"],
    "DK": ["folketingsvalg-2022"],
    "ES": ["congreso-2023"],
    "FI": ["eduskuntavaalit-2023"],
    "FR": ["president-2022-1", "president-2022-2"],
    "HR": ["presidential-2024-2025-r1", "presidential-2024-2025-r2"],
    "HU": ["ep2024"],
    "IE": ["presidential-2025"],
    "IT": ["camera-2022"],
    "LT": ["presidential-2024-r1", "presidential-2024-r2"],
    "NL": ["tk2023"],
    "PT": ["ar-2025"],
    "RO": ["presidential-2025-round-2"],
    "SE": ["riksdag-2022"],
    "SK": ["nrsr-2023"],
}
METRICS = {
    "ES": "Frekwencja wśród uprawnionych (%)",
    "CH": "Siła partii według BFS (%)",
    "FR": "Udział w głosach ważnych (%)",
    "IE": "Udział w ważnych głosach pierwszej preferencji (%)",
    "BG": "Udział w głosach na listy i opcję „nie popieram nikogo” (%)",
}
RAW = None
SOURCES = json.loads((Path(__file__).with_name("international-sources.json")).read_text())


def raw(name):
    file = RAW / name
    source = SOURCES[name]
    if not file.exists() and DOWNLOAD:
        with urllib.request.urlopen(source["url"], timeout=120) as response, file.open("wb") as handle:
            import shutil

            shutil.copyfileobj(response, handle)
    with file.open("rb") as handle:
        if hashlib.file_digest(handle, "sha256").hexdigest() != source["sha256"]:
            raise ValueError(f"Zmiana sumy kontrolnej: {name}")
    return file


def norm(s):
    return re.sub(
        r"[^a-z0-9]", "", unicodedata.normalize("NFKD", s).encode("ascii", "ignore").decode().lower()
    )


def projected(source):
    return Transformer.from_crs(source, "EPSG:4326", always_xy=True).transform


def polygons(geom):
    if geom.is_empty:
        return []
    if geom.geom_type == "Polygon":
        return [geom]
    if hasattr(geom, "geoms"):
        return [p for g in geom.geoms for p in polygons(g)]
    return []


def boundaries(groups, tolerance=0.003):
    keys = sorted(groups)
    units = []
    for area in keys:
        fragments = [p for g in groups[area] for p in polygons(make_valid(g) if not g.is_valid else g)]
        units.append(set_precision(union_all(fragments), 0.00001))

    # Some source services simplify adjacent units independently. Leave overlapping
    # slivers unassigned rather than choosing the unit by its position in the file.
    conflicts = defaultdict(list)
    for i, g in enumerate(units):
        for j in range(i):
            if not g.intersects(units[j]):
                continue
            overlap = g.intersection(units[j])
            if overlap.area > 0:
                conflicts[i].append(overlap)
                conflicts[j].append(overlap)
    for i, overlaps in conflicts.items():
        units[i] = union_all(polygons(difference(units[i], union_all(overlaps))))
    # Node shared edges on one grid. Simplify the coverage as a whole to keep
    # each common border identical on both sides. Never fill a missing district.
    coverage = coverage_clean(units, gap_width=0, snapping_distance=0)
    simplified = set_precision(coverage_simplify(coverage, tolerance), 0.00001)
    # Test the same five-decimal coordinates that JSON/PHP will see. Repair
    # numerical edge mismatches introduced by serializing the last vertices.
    if not coverage_is_valid(simplified):
        simplified = coverage_clean(simplified, gap_width=0, snapping_distance=0)
    exact = from_wkt(to_wkt(simplified, rounding_precision=5))
    if not coverage_is_valid(exact):
        # Keep extra precision on vertices created when re-noding rounded edges.
        # Python's JSON representation round-trips these doubles without rounding them again.
        exact = coverage_clean(exact, gap_width=0, snapping_distance=0)
    if not coverage_is_valid(exact):
        raise ValueError("Nieuzgodnione wspólne granice jednostek po zapisie")

    layer = {}
    for area, geometry in zip(keys, exact, strict=True):
        parts = polygons(geometry)
        if not parts:
            raise ValueError(f"Brak powierzchni {area}")
        layer[area] = [
            [[[x, y] for x, y, *_ in ring.coords] for ring in (p.exterior, *p.interiors)] for p in parts
        ]
    return layer


def natural(country, mapping):
    groups = defaultdict(list)
    seen = set()
    for f in json.loads(raw("admin1.geojson").read_bytes())["features"]:
        props = f["properties"]
        if props["iso_a2"] != country:
            continue
        key = props["iso_3166_2"].split("-")[-1]
        if key in mapping:
            seen.add(key)
            groups[mapping[key]].append(shape(f["geometry"]))
    if seen != set(mapping):
        raise ValueError(set(mapping) - seen)
    return groups


def geojson(country, areas):
    groups = defaultdict(list)
    names = {norm(value): key for key, value in areas.items()}
    overseas = coded("971 972 973 974 976 988 987 975 986 977 978", "ZA ZB ZC ZD ZM ZN ZP ZS ZW ZX ZX")
    filename = "lt-registry.geojson" if country == "LT" else country.lower() + ".geojson"
    for feature in json.loads(raw(filename).read_bytes())["features"]:
        p = feature["properties"]
        if country == "DK":
            key = "DK:DST:" + str(9 + int(p["storkredsnummer"]))
        if country == "FI":
            if p["vuosi"] != 2023:
                raise ValueError(p)
            key = "FI:V:" + p["vaalipiiri"]
        if country == "FR":
            if p["code"] in ("984", "989"):
                continue
            key = "FR:" + overseas.get(p["code"], p["code"])
        if country == "HR":
            key = "HR:" + str(p["ZU_RB"]).zfill(2)
        if country == "LT":
            name = p["SAV_PAV"]
            if name == "Vilniaus m. sav.":
                continue
            name = (
                name.replace(" m. ", " miesto ").replace(" r. ", " rajono ").replace(" sav.", " savivaldybė")
            )
            key = names[norm(name)]
            if p["SAV_R"] > "2024-05-12":
                raise ValueError(p)
            g = shape(feature["geometry"])
            groups[key].append(transform(g, projected("EPSG:3346"), interleaved=False))
            continue
        if country == "IE":
            key = names[norm(re.sub(r"\s*\(\d+\)$", "", p["ENG_NAME_VALUE"]))]
        if feature["geometry"] and feature["geometry"]["coordinates"]:
            groups[key].append(shape(feature["geometry"]))
    return groups


def italy():
    groups = defaultdict(list)
    with ZipFile(raw("it.zip")) as z:
        base = next(x[:-4] for x in z.namelist() if x.endswith("/Circo_Camera_2020.shp"))
        reader = shapefile.Reader(
            **{ext: io.BytesIO(z.read(base + "." + ext)) for ext in ("shp", "shx", "dbf")}
        )
        to_wgs = projected(z.read(base + ".prj").decode())
        for row in reader.iterShapeRecords():
            key = "IT:C:" + str(int(row.record["CIRC_COD"]))
            if key == "IT:C:27":
                continue
            g = shape(row.shape.__geo_interface__)
            groups[key].append(transform(g, to_wgs, interleaved=False))
    return groups


def netherlands():
    groups = natural("NL", {k: "NL:K20" for k in ("BQ1", "BQ2", "BQ3")})
    municipalities = {}
    with ZipFile(raw("nl-results.zip")) as z, z.open("TK2023_uitslag.csv") as table:
        for row in csv.DictReader(io.TextIOWrapper(table, encoding="utf-8-sig"), delimiter=";"):
            code, district = row["RegioCode"], row["OuderRegioCode"]
            if code == "G9010" and district == "K12" and row["Regio"] == "NBSB":
                continue  # overseas polling board
            if not code.startswith("G") or not district.startswith("K"):
                continue
            if municipalities.setdefault("GM" + code[1:], district) != district:
                raise ValueError(code)
    found = set()
    for f in json.loads(raw("nl.geojson").read_bytes())["features"]:
        code = f["properties"]["statcode"]
        found.add(code)
        dist = municipalities[code]
        if dist != "K12":
            groups["NL:" + dist].append(shape(f["geometry"]))
    if found != set(municipalities):
        raise ValueError(set(municipalities) - found)
    return groups


def sweden(areas):
    names = {norm(v): k for k, v in areas.items()}
    codes = {}
    ns = "{http://schemas.openxmlformats.org/spreadsheetml/2006/main}"
    with ZipFile(raw("se-results.xlsx")) as z:
        strings = ["".join(n.itertext()) for n in ET.parse(z.open("xl/sharedStrings.xml")).getroot()]

        def cell(element):
            value = element.findtext(ns + "v")
            return strings[int(value)] if element.get("t") == "s" else value

        with z.open("xl/worksheets/sheet2.xml") as sheet:
            for _, row in ET.iterparse(sheet, events=("end",)):
                if row.tag != ns + "row":
                    continue
                cells = {c.get("r").rstrip("0123456789"): c for c in row}

                distr = cell(cells["B"])
                if re.fullmatch(r"RD-\d{2}-\d{2}-\d{4}", distr or ""):
                    key = "".join(distr.split("-")[1:])
                    val = names[norm(cell(cells["I"]))]
                    if codes.setdefault(key, val) != val:
                        raise ValueError(key)
                row.clear()
    groups = defaultdict(list)
    to_wgs = projected("EPSG:3006")
    for fn in sorted(n for n in SOURCES if n.startswith("valdistrikt-")):
        with ZipFile(raw(fn)) as z:
            county = defaultdict(list)
            for f in json.loads(z.read(z.namelist()[0]))["features"]:
                code = str(f["properties"]["Lkfv"]).zfill(8)
                g = shape(f["geometry"])
                county[codes[code]].extend(polygons(make_valid(g) if not g.is_valid else g))
            for key, precincts in county.items():
                combined = unary_union(precincts)
                groups[key].append(transform(combined, to_wgs, interleaved=False))
    return groups


def build(country):
    php = """require 'LimeControlElectionPolls/src/CampaignCountries.php'; $c=$argv[1];$all=LcepCampaignCountries::contests($c);if(!isset($all[$argv[2]])) exit(1);echo json_encode(LcepCampaignCountries::areas($c,$argv[2]));"""
    contests = CONTESTS[country]
    archive_areas = [
        json.loads(subprocess.check_output(["php", "-r", php, country, contest], cwd=ROOT))
        for contest in contests
    ]
    areas = archive_areas[0]
    if any(list(other.keys()) != list(areas.keys()) for other in archive_areas[1:]):
        raise ValueError(f"Kody obszarów różnią się między turami: {country}")
    if country in ADAPTERS:
        unit, note, mapping = ADAPTERS[country]
        source, attribution, note = NE, NE_CREDIT, NE_NOTE + note
        groups = natural(country, mapping)
    else:
        unit, source, attribution, note = SPECIAL[country]
        if country == "SE":
            groups = sweden(areas)
        elif country == "IT":
            groups = italy()
        elif country == "NL":
            groups = netherlands()
        else:
            groups = geojson(country, areas)
    if len(groups) != COUNTS[country] or set(groups) - set(areas):
        raise ValueError((country, len(groups), sorted(set(groups) - set(areas))))
    result = {
        "unit": unit,
        "source": source,
        "attribution": attribution,
        "note": note,
        "metricLabel": METRICS.get(country, VOTES),
        "contests": contests,
        "features": boundaries(groups),
    }
    out = OUT / (country + ".json")
    out.write_text(json.dumps(result, ensure_ascii=False, separators=(",", ":"), allow_nan=False) + "\n")
    print(f"{country}: {len(groups)} jednostek, {out.stat().st_size} bajtów", flush=True)


if __name__ == "__main__":
    args = argparse.ArgumentParser(description=__doc__)
    args.add_argument("raw", type=Path)
    args.add_argument("countries", nargs="*")
    args.add_argument("--download", action="store_true")
    options = args.parse_args()
    RAW = options.raw
    DOWNLOAD = options.download
    RAW.mkdir(parents=True, exist_ok=True)
    for iso in options.countries or sorted(COUNTS):
        build(iso)
