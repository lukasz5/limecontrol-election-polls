<?php
// SPDX-License-Identifier: GPL-2.0-or-later

require __DIR__ . '/../LimeControlElectionPolls/src/OtherCampaignCountries.php';

function countryCheck($ok, string $context): void
{
    if (!$ok) {
        throw new RuntimeException($context);
    }
}

// Area coverage, sum of valid votes / first preferences, or mandates (GR, LU).
// These refer to the same official tables as the independent source tests in tests/countries/.
$references = [
    'BG' => [33, [2517175]], 'CY' => [7, [397317, 394202]], 'CZ' => [16, [5578689, 5759199]],
    'DK' => [14, [3533951]], 'EE' => [13, [610299]], 'FI' => [14, [3095604]], 'GR' => [2, [300]],
    'HR' => [23, [1606213, 1503611]], 'HU' => [21, [4569620]], 'IE' => [44, [1442698]],
    'IT' => [28, [28102222]], 'LT' => [61, [1428390, 1177928]], 'LU' => [5, [60]],
    'LV' => [6, [903639]], 'MT' => [14, [295248]], 'NL' => [21, [10432726]], 'PT' => [23, [6059321]],
    'RO' => [4, [11507695]], 'SE' => [30, [6477970]], 'SI' => [97, [1192293]], 'SK' => [10, [2967896]],
];
countryCheck(array_keys($references) === array_keys(LcepOtherCampaignCountries::names()), 'country directory');

foreach ($references as $country => [$areaCount, $nationalTotals]) {
    $parents = LcepOtherCampaignCountries::parents($country);
    $contests = array_keys(LcepOtherCampaignCountries::contests($country));
    countryCheck(count($contests) === count($nationalTotals), "$country rounds");
    foreach ($contests as $roundIndex => $contest) {
        $areas = LcepOtherCampaignCountries::areas($country, $contest);
        countryCheck(count($areas) === $areaCount && array_key_first($areas) === $country, "$country coverage");
        countryCheck(array_keys($areas) === array_keys($parents), "$country stable areas across rounds");
        foreach ($areas as $id => $label) {
            countryCheck($label !== '' && ($id === $country || isset($areas[$parents[$id]])), "$id hierarchy");
            $result = LcepOtherCampaignCountries::result($country, $contest, $id);
            countryCheck(strpos($result['source'], 'https://') === 0 && !empty($result['rows']), "$id source and data");
            foreach ($result['rows'] as $row) {
                countryCheck(count($row) === count($result['columns']) && is_string($row[0]) && $row[0] !== '', "$id schema");
                foreach (array_slice($row, 1) as $value) {
                    countryCheck((is_int($value) && $value >= 0) || $value === '—', "$id numerical count");
                }
            }
        }
        $national = LcepOtherCampaignCountries::result($country, $contest, $country);
        $valueColumn = $country === 'LT' ? 3 : 1;
        countryCheck(array_sum(array_column($national['rows'], $valueColumn)) === $nationalTotals[$roundIndex], "$contest national sum");
        countryCheck(LcepOtherCampaignCountries::result($country, $contest, 'PL') === [], "$country rejects foreign territory");
        countryCheck(LcepOtherCampaignCountries::areas($country, 'unavailable-contest') === [], "$country rejects unknown election");
    }
}

countryCheck(LcepOtherCampaignCountries::parents('SI')['SI:1001'] === 'SI:1000', 'Jesenice electoral unit');
countryCheck(LcepOtherCampaignCountries::parents('DK')['DK:DST:10'] === 'DK:DST:7', 'Danish large constituency parent');
countryCheck(LcepOtherCampaignCountries::parents('DK')['DK:DST:7'] === 'DK', 'Danish region parent');
countryCheck(!isset(LcepOtherCampaignCountries::parents('HU')['HU-CONSULAR']), 'voting channel cannot be a campaign territory');
$athens = LcepOtherCampaignCountries::result('GR', '2023-06-25-areios-pagos', 'GR:D:05');
countryCheck($athens['columns'][1] === 'Głosy' && array_sum(array_column($athens['rows'], 1)) === 219107, 'Athens votes vs national seats');
countryCheck(LcepOtherCampaignCountries::result('IE', 'presidential-2025', 'IE')['columns'][1] === 'Głosy pierwszej preferencji', 'preference units');

echo "PASS 21 country packs: source-linked historical results, rounds, coverage and official national totals\n";
