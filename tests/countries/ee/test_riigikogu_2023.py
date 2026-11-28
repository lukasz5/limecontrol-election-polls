# SPDX-License-Identifier: GPL-2.0-or-later
"""Compare the normalized data with the independent official results pages."""

import json
from pathlib import Path
import unittest

DATA = (Path(__file__).resolve().parents[3] / "LimeControlElectionPolls"
        / "data/countries/ee/riigikogu-2023.json")

# https://rk2023.valimised.ee/et/election-result/index.htm
# Votes and seats from the public result table (20.04.2023 15:33).
OFFICIAL_LISTS = {
    "Eesti Reformierakond": (190632, 37),
    "Eesti Konservatiivne Rahvaerakond": (97966, 17),
    "Eesti Keskerakond": (93254, 16),
    "Erakond Eesti 200": (81329, 14),
    "Sotsiaaldemokraatlik Erakond": (56584, 9),
    "ISAMAA Erakond": (50118, 8),
    "EESTIMAA ÜHENDATUD VASAKPARTEI": (14605, 0),
    "Erakond Parempoolsed": (14037, 0),
    "Üksikkandidaadid": (5888, 0),
    "Erakond Eestimaa Rohelised": (5886, 0),
}

# https://rk2023.valimised.ee/et/detailed-voting-result/index.html
# Eligible voters, voters, turnout %, and valid votes (last column from the result page).
OFFICIAL_DISTRICTS = {
    1: (95660, 62010, 64.8, 61610),
    2: (121703, 75264, 61.8, 74813),
    3: (74270, 51310, 69.1, 51084),
    4: (151230, 106075, 70.1, 105586),
    5: (54833, 36017, 65.7, 35856),
    6: (46777, 28449, 60.8, 28277),
    7: (63897, 29807, 46.6, 29542),
    8: (64186, 39544, 61.6, 39297),
    9: (72900, 47204, 64.8, 46891),
    10: (73456, 49263, 67.1, 49068),
    11: (76214, 44745, 58.7, 44403),
    12: (71003, 44113, 62.1, 43872),
}


class OfficialResultsTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.data = json.loads(DATA.read_text(encoding="utf-8"))

    def test_national_participation_and_ballot_types(self):
        self.assertEqual(self.data["election"]["code"], "RK_2023")
        country = self.data["country"]
        expected = {
            "eligible_voters": 966129, "voters": 613801, "turnout_percent": 63.5,
            "valid_votes": 610299, "invalid_ballots": 3502,
            "valid_paper_votes": 298118, "valid_e_votes": 312181,
        }
        for field, value in expected.items():
            with self.subTest(field=field):
                self.assertEqual(country[field], value)

    def test_national_list_votes_and_seats(self):
        lists = self.data["country"]["lists"]
        self.assertEqual(len(lists), len(OFFICIAL_LISTS))
        self.assertEqual({row["name"]: (row["votes"], row["mandates"])
                          for row in lists.values()}, OFFICIAL_LISTS)
        self.assertEqual(sum(row["mandates"] for row in lists.values()), 101)
        self.assertEqual(lists["ÜKSIK"]["kind"], "independent_candidates")

    def test_all_electoral_districts(self):
        districts = self.data["districts"]
        self.assertEqual([row["number"] for row in districts], list(OFFICIAL_DISTRICTS))
        for row in districts:
            number = row["number"]
            with self.subTest(district=number):
                self.assertEqual(row["code"], f"EE-RK-{number:02d}")
                self.assertEqual((row["eligible_voters"], row["voters"], row["turnout_percent"],
                                  row["valid_votes"]), OFFICIAL_DISTRICTS[number])
                self.assertEqual(row["valid_votes"], sum(row["list_votes"].values()))
                self.assertEqual(row["valid_votes"], row["valid_paper_votes"] + row["valid_e_votes"])
                self.assertEqual(row["voters"], row["valid_votes"] + row["invalid_ballots"])
        self.assertEqual(districts[6]["name"], "Ida-Virumaa")
        self.assertEqual(districts[8]["name"], "Jõgeva- ja Tartumaa (v.a Tartu linn)")
        self.assertEqual(sum(row["valid_e_votes"] for row in districts), 312181)


if __name__ == "__main__":
    unittest.main()
