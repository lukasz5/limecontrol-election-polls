<?php
// SPDX-License-Identifier: GPL-2.0-or-later

require_once __DIR__ . '/../LimeControlElectionPolls/src/WesternCampaignCountries.php';

function expectWestern($expected, $actual, string $label): void
{
    if ($actual !== $expected) {
        throw new RuntimeException($label . ': ' . json_encode($actual, JSON_UNESCAPED_UNICODE));
    }
}

function westernRow(string $country, string $election, string $area, string $name): array
{
    $result = LcepWesternCampaignCountries::result($country, $election, $area);
    foreach ($result['rows'] as $row) {
        if ($row[0] === $name) {
            return $row;
        }
    }
    throw new RuntimeException("Missing $name in $country/$election/$area.");
}

$expectedSizes = ['AT' => 49, 'BE' => 12, 'CH' => 28, 'DE' => 316, 'ES' => 53, 'FR' => 108, 'US' => 52];
expectWestern(array_keys($expectedSizes), array_keys(LcepWesternCampaignCountries::names()), 'Country registration');
foreach ($expectedSizes as $country => $count) {
    $parents = LcepWesternCampaignCountries::parents($country);
    expectWestern(null, $parents[$country], 'Country is the root');
    foreach (LcepWesternCampaignCountries::contests($country) as $contest => $label) {
        $areas = LcepWesternCampaignCountries::areas($country, $contest);
        expectWestern($count, count($areas), "$country available geography");
        expectWestern($country, array_key_first($areas), 'National default');
        expectWestern(array_keys($areas), array_keys($parents), 'Every area has an explicit parent entry');
        foreach ($areas as $area => $name) {
            if ($area !== $country) {
                expectWestern(true, isset($areas[$parents[$area]]), "Parent exists for $area");
            }
            $table = LcepWesternCampaignCountries::result($country, $contest, $area);
            expectWestern(true, count($table['rows']) > 0, "Rows for $area");
            expectWestern('https', parse_url($table['source'], PHP_URL_SCHEME), "Source for $area");
            foreach ($table['rows'] as $row) {
                expectWestern(count($table['columns']), count($row), "$area row width");
                expectWestern(true, count(array_filter($row, 'is_scalar')) === count($row), "$area scalar values");
            }
        }
    }
}
expectWestern('DE:Land:01', LcepWesternCampaignCountries::parents('DE')['DE:Wahlkreis:001'], 'Wahlkreis parent');
expectWestern('AT:G10000', LcepWesternCampaignCountries::parents('AT')['AT:G1A000'], 'Regionalwahlkreis parent');
expectWestern('CH:K:01', LcepWesternCampaignCountries::parents('CH')['CH:G:0261'], 'Gemeinde parent');
expectWestern([], LcepWesternCampaignCountries::result('US', 'president-2024', 'DE:Land:01'), 'Foreign area');
expectWestern([], LcepWesternCampaignCountries::result('FR', 'president-2024', 'FR'), 'Foreign election');
expectWestern([], LcepWesternCampaignCountries::result('ES', 'congreso-2023', '../ES'), 'Invalid area');
expectWestern([], LcepWesternCampaignCountries::areas('XX', 'president-2024'), 'Unknown country');
expectWestern(['FPÖ', 1408512], westernRow('AT', 'nationalrat-2024', 'AT', 'FPÖ'), 'Austria national party votes');
expectWestern(['N-VA', 1167061, 24], westernRow('BE', 'chamber-2024', 'BE', 'N-VA'), 'Belgian national votes and seats');
expectWestern(['N-VA', 368877, 8], westernRow('BE', 'chamber-2024', 'BE:antwerpen', 'N-VA'), 'Antwerp votes and seats');
expectWestern(['SVP / UDC', 27.93, 62, 713470.88], westernRow('CH', 'nationalrat-2023', 'CH', 'SVP / UDC'), 'Swiss national weight and seats');
expectWestern(['FDP / PLR', 11.15, 478558], westernRow('CH', 'nationalrat-2023', 'CH:G:0261', 'FDP / PLR'), 'Zurich party vote is municipal');
expectWestern(['CDU', 12604184, 11196374], westernRow('DE', 'bundestag-2025', 'DE', 'CDU'), 'Separate federal ballots');
expectWestern(['BSW', '—', 6050], westernRow('DE', 'bundestag-2025', 'DE:Wahlkreis:001', 'BSW'), 'Unavailable first vote');
$madrid = LcepWesternCampaignCountries::result('ES', 'congreso-2023', 'ES:28');
expectWestern([[5224561, 3639500, 3608673, 3579713, 28960, 30827]], $madrid['rows'], 'JEC Madrid voting summary');
expectWestern(9783058, westernRow('FR', 'president-2022-1', 'FR', 'Emmanuel MACRON')[1], 'French first round');
expectWestern(['Emmanuel MACRON', 18768639, 58.55], westernRow('FR', 'president-2022-2', 'FR', 'Emmanuel MACRON'), 'French runoff with valid votes denominator');
expectWestern(312, westernRow('US', 'president-2024', 'US', 'Donald J. Trump')[3], 'US electoral college');
expectWestern(1, westernRow('US', 'president-2024', 'US:ME', 'Donald J. Trump')[3], 'Maine split electors');
expectWestern(19625, westernRow('US', 'president-2024', 'US:NV', 'Żaden z tych kandydatów')[1], 'Nevada non-candidate category');

echo "Western country planner: 7 countries, 726 result tables, source links, hierarchy, ballot types and cross-country isolation passed.\n";
