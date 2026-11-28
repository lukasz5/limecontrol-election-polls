"""Reconcile the SE pack with Valmyndigheten's published 2022 results."""

from collections import Counter
from decimal import Decimal
import json
from pathlib import Path
import subprocess
import sys
from tempfile import TemporaryDirectory
import unittest

ROOT = Path(__file__).resolve().parents[3]
PACK = ROOT / "LimeControlElectionPolls/data/countries/se/riksdag-2022.json"
IMPORTER = ROOT / "scripts/countries/se/import-riksdag-2022.py"

# Andel röster and Antal mandat from Valmyndigheten's national web summary.
# The two names with alternate spellings use their workbook forms here.
PUBLISHED = {
    "Arbetarepartiet-Socialdemokraterna": ("30.33", 107),
    "Sverigedemokraterna": ("20.54", 73),
    "Moderaterna": ("19.10", 68),
    "Vänsterpartiet": ("6.75", 24),
    "Centerpartiet": ("6.71", 24),
    "Kristdemokraterna": ("5.34", 19),
    "Miljöpartiet de gröna": ("5.08", 18),
    "Liberalerna (tidigare Folkpartiet)": ("4.61", 16),
    "Övriga anmälda partier": ("1.55", 0),
}


def percent(numerator, denominator):
    return (Decimal(numerator) * 100 / denominator).quantize(Decimal("0.01"))


class Riksdag2022Test(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.pack = json.loads(PACK.read_bytes())

    def test_matches_published_national_summary(self):
        self.assertEqual(self.pack["country"], "SE")
        self.assertEqual(self.pack["election"]["date"], "2022-09-11")
        self.assertEqual(self.pack["source"]["authority"], "Valmyndigheten")
        riket = self.pack["rike"]
        totals = riket["totals"]
        self.assertEqual(totals["Giltiga Röster"], 6_477_970)
        self.assertEqual(totals["Valdeltagande"], 6_547_801)
        self.assertEqual(totals["Röstberättigade"], 7_775_390)
        self.assertEqual(percent(totals["Valdeltagande"], totals["Röstberättigade"]), Decimal("84.21"))
        self.assertEqual(riket["seats_total"], 349)
        self.assertEqual(set(riket["parties"]), set(PUBLISHED))
        for name, (share, seats) in PUBLISHED.items():
            with self.subTest(party=name):
                actual = riket["parties"][name]
                self.assertEqual(percent(actual["votes"], totals["Giltiga Röster"]), Decimal(share))
                self.assertEqual(actual["seats"], seats)

    def test_valkrets_totals_reconcile_with_riket(self):
        districts = self.pack["valkrets"]
        riket = self.pack["rike"]
        self.assertEqual(len(districts), 29)
        totals, votes, seats = Counter(), Counter(), Counter()
        for name, district in districts.items():
            with self.subTest(valkrets=name):
                self.assertEqual(district["name"], name)
                self.assertEqual(
                    sum(row["votes"] for row in district["parties"].values()),
                    district["totals"]["Giltiga Röster"],
                )
                self.assertEqual(sum(row["seats"] for row in district["parties"].values()), district["seats_total"])
            totals.update(district["totals"])
            votes.update({name: row["votes"] for name, row in district["parties"].items()})
            seats.update({name: row["seats"] for name, row in district["parties"].items()})
        self.assertEqual(dict(totals), riket["totals"])
        self.assertEqual(dict(votes), {name: row["votes"] for name, row in riket["parties"].items()})
        self.assertEqual(dict(seats), {name: row["seats"] for name, row in riket["parties"].items()})

    def test_blekinge_matches_beslutsprotokoll(self):
        # Valmyndigheten, "Sammanställning av valresultat", p. 6 of 16.
        blekinge = self.pack["valkrets"]["Blekinge län"]
        self.assertEqual(blekinge["seats_total"], 5)
        self.assertEqual(blekinge["totals"], {
            "Giltiga Röster": 103_580,
            "Ogiltiga röster - inte anmälda partier": 15,
            "Ogiltiga röster - blanka": 1_151,
            "Ogiltiga röster - övriga": 100,
            "Valdeltagande": 104_846,
            "Röstberättigade": 121_789,
        })
        self.assertEqual(blekinge["parties"]["Moderaterna"], {"votes": 18_500, "seats": 1})

    def test_import_rejects_unreviewed_workbook(self):
        with TemporaryDirectory() as temp:
            workbook = Path(temp) / "unreviewed.xlsx"
            workbook.write_bytes(b"unreviewed")
            result = subprocess.run([sys.executable, IMPORTER, workbook], capture_output=True)
        self.assertNotEqual(result.returncode, 0)
        self.assertEqual(result.stdout, b"")
        self.assertIn(b"SHA-256", result.stderr)


if __name__ == "__main__":
    unittest.main()
