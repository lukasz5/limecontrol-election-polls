"""Reconcile precinct sums to the *separate*, official KBW territorial workbooks."""
import io
import csv
from collections import Counter, defaultdict
import re
import xml.etree.ElementTree as ET
from zipfile import ZipFile

NS = {"x": "http://schemas.openxmlformats.org/spreadsheetml/2006/main"}


def spreadsheet(data):
    with ZipFile(io.BytesIO(data)) as workbook:
        strings = ["".join(node.itertext()) for node in
                   ET.fromstring(workbook.read("xl/sharedStrings.xml"))]
        worksheet = ET.fromstring(workbook.read("xl/worksheets/sheet1.xml"))
    labels = None
    for row in worksheet.findall("x:sheetData/x:row", NS):
        cells = {}
        for cell in row.findall("x:c", NS):
            value = cell.findtext("x:v", None, NS)
            if value is not None:
                key = re.sub(r"\d+$", "", cell.attrib["r"])
                cells[key] = strings[int(value)] if cell.get("t") == "s" else value
        if labels is None:
            labels = cells
        elif cells:
            yield labels, cells


def verify_reference(year, archive, areas):
    """Check the valid votes and the list tally distribution of every source row.

    Headers in the two archives use different full/short spellings. Keeping XLSX
    columns positional also preserves the two identically named 2024 committees.
    """
    woj = {node["name"]: key for key, node in areas.items() if key.startswith("W:")}
    result = {}
    sparse_reference = {}
    official_signatures = defaultdict(list)
    protocol_signatures = defaultdict(list)
    parties = sorted(areas["PL"]["votes"])
    with ZipFile(archive) as source:
        for sheet in ("gminach", "powiatach", "województwach"):
            compared = set()
            for headers, row in spreadsheet(source.read(f"{year}-sejmiki-po-{sheet}.xlsx")):
                fields = {" ".join(label.lower().split()): col for col, label in headers.items()}
                if sheet == "gminach":
                    teryt = row[fields["teryt gminy"]].zfill(6)
                    code = ("B:" if teryt.startswith("1465") else "G:") + teryt
                elif sheet == "powiatach":
                    field = "teryt" if year == 2018 else "teryt powiatu"
                    code = "P:" + row[fields[field]].zfill(4 if year == 2018 else 6)[:4]
                else:
                    code = woj[row[fields["województwo"]]]
                if code in compared:
                    raise ValueError(f"Duplicate reference row: {code}")
                valid_label = next(k for k in fields if k.startswith("liczba głosów ważnych"))
                valid_col = fields[valid_label]
                committee_cols = list(headers)[list(headers).index(valid_col) + 1:]
                official = [int(row[col]) if row.get(col, "").isdigit() else 0 for col in committee_cols]
                calculated = areas[code]["votes"]
                valid = int(row[valid_col])
                if sum(calculated.values()) != valid:
                    raise ValueError(f"Official denominator mismatch for {year} {code}")
                if sum(official) != valid:
                    # In the pinned 2024 XLSX the published committee columns on these
                    # 17 rows do not add up to the same row's valid-vote denominator.
                    if year != 2024 or not (code == "P:1465" or sheet == "województwach"):
                        raise ValueError(f"Unexpected incomplete territorial reference: {code}")
                    sparse_reference[code] = {"listed_votes": sum(official), "valid_votes": valid}
                elif sorted(x for x in official if x) != sorted(x for x in calculated.values() if x):
                    raise ValueError(f"Official list tally mismatch for {year} {code}")
                city_county = sheet == "powiatach" and int(code[-2:]) >= 61 and code != "P:1465"
                if sheet == "gminach" or (year == 2024 and city_county):
                    # 2024 includes its 65 non-Warsaw city-gminas in the powiat
                    # workbook. Committee columns have the same order in both sheets.
                    for position, value in enumerate(official):
                        official_signatures[position].append(value)
                    for party in parties:
                        protocol_signatures[party].append(calculated.get(party, 0))
                compared.add(code)
            result[sheet] = len(compared)
    if list(result.values()) != [2494 if year == 2018 else 2429, 380, 16]:
        raise ValueError(f"Incomplete KBW reference: {result}")
    # Independently match each party's entire 2494-locality tally vector to one
    # workbook column. This rejects swapped identities between geographic rows.
    official_vectors = {tuple(vector) for vector in official_signatures.values()}
    if len(official_vectors) != 28 or official_vectors != {tuple(vector) for vector in protocol_signatures.values()}:
        raise ValueError("Territorial pattern of committee votes differs from reference")
    if len(sparse_reference) != (17 if year == 2024 else 0):
        raise ValueError("Incomplete reference rows differ from reviewed KBW revision")
    return result, sparse_reference


def verify_candidates(archive, areas, ballots):
    """Independently sum every 2024 candidate vote by official district and list."""
    tally = defaultdict(Counter)
    blank_votes = 0
    incomplete = set()
    with ZipFile(archive) as source, source.open("kandydaci_sejmiki_wojewodztw_utf8.csv") as sheet:
        rows = csv.DictReader(io.TextIOWrapper(sheet, encoding="utf-8-sig"), delimiter=";")
        for row in rows:
            woj = row["TERYT Województwa"][:2]
            dist = "D:" + woj + ":" + row["Nr okręgu"]
            party = row["Skrót nazwy komitetu"]
            if party == "KWW RUCH OBRONY POLSKI":
                party += "/" + woj
            if ballots[dist][party] != int(row["Nr listy"]):
                raise ValueError(f"Candidate list number mismatch: {dist} {party}")
            votes = row["Liczba głosów"]
            if not votes and row["Czy uzyskał mandat"] == "Nie":
                blank_votes += 1
                incomplete.add((dist, party))
                continue
            tally[dist][party] += int(votes)
    if blank_votes != 6:
        raise ValueError(f"Unexpected number of candidate records without a vote count: {blank_votes}")
    if set(tally) != set(ballots):
        raise ValueError("Incomplete candidate coverage")
    partial = []
    for district, counts in tally.items():
        if set(counts) != set(areas[district]["votes"]):
            raise ValueError(f"Candidate lists missing in {district}")
        for party, candidate_votes in counts.items():
            list_votes = areas[district]["votes"][party]
            if (district, party) in incomplete and candidate_votes < list_votes:
                partial.append({"district": district, "committee": party,
                                "candidate_sum": candidate_votes, "list_votes": list_votes})
            elif candidate_votes != list_votes:
                raise ValueError(f"Unexplained difference between list and candidates in {district}: {party}")
    if len(partial) != 5:
        raise ValueError("Unexpected number of incomplete candidate subtotals")
    return sum(map(len, tally.values())) - len(partial), partial
