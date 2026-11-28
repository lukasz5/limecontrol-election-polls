<?php
// SPDX-License-Identifier: GPL-2.0-or-later

use LimeControlElectionPolls\Countries\NL\TweedeKamer2023;

require __DIR__ . '/../../../LimeControlElectionPolls/src/Countries/NL/TweedeKamer2023.php';

function expectSame($expected, $actual, string $label): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($label . ': expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true));
    }
}

$catalog = new TweedeKamer2023();
$national = $catalog->area();

// Kiesraad's updated 1 December announcement, sections Aantal stemmen and Zetelverdeling.
$expectedTotals = [
    'Kiesgerechtigden' => 13473750,
    'Opkomst' => 10475203,
    'AantalGeldigeStemmen' => 10432726,
    'AantalBlancoStemmen' => 19655,
    'AantalOngeldigeStemmen' => 22822,
];
$expectedSeats = [
    1 => 24, 9, 25, 37, 5, 5, 3, 3, 3, 2, 1, 3, 3, 0, 7, 0, 0, 0, 20, 0, 0, 0, 0, 0, 0, 0,
];

// Kiesraad's 4 December announcement, Stemmen per partij (final results after the Tilburg recount).
$expectedVotes = [
    1 => 1589519, 656292, 1643073, 2450878, 345822, 328225, 232963,
    235148, 212532, 178802, 71345, 217270, 246765, 51043, 485551, 44253,
    9117, 52913, 1343287, 12838, 4152, 5122, 5325, 5487, 3966, 1038,
];
expectSame('2023-12-04', $catalog->dataset()['election']['certified'], 'Kiesraad final result date');
expectSame('Nederland', $national['name'], 'National area');
expectSame($expectedTotals, $national['totals'], 'Kiesraad national totals');
expectSame($expectedVotes, array_column($national['lists'], 'LijstAantalStemmen', 'number'), 'Kiesraad list votes');
expectSame($expectedSeats, array_column($national['lists'], 'LijstAantalZetels', 'number'), 'Kiesraad seats');

$areas = $catalog->dataset()['areas'];
expectSame(21, count($areas), 'One country and 20 kieskringen');
expectSame('Tilburg', $catalog->area('K17')['name'], 'Kieskring 17');
expectSame('Bonaire', $catalog->area('K20')['name'], 'Kieskring 20');
expectSame(20, count($catalog->area('K20')['lists']), 'Lists reported in Bonaire');
expectSame(null, $catalog->area('K21'), 'Unsupported kieskring');

$districtTotals = array_fill_keys(array_keys($expectedTotals), 0);
$districtVotes = array_fill_keys(array_keys($expectedVotes), 0);
for ($number = 1; $number <= 20; ++$number) {
    $code = 'K' . $number;
    $district = $catalog->area($code);
    expectSame('kieskring', $district['level'], "$code level");
    expectSame('L528', $district['parent'], "$code parent");
    $totals = $district['totals'];
    expectSame(
        $totals['Opkomst'],
        $totals['AantalGeldigeStemmen'] + $totals['AantalBlancoStemmen'] + $totals['AantalOngeldigeStemmen'],
        "$code ballot categories"
    );
    foreach ($district['lists'] as $entry) {
        $districtVotes[$entry['number']] += $entry['LijstAantalStemmen'];
        expectSame(false, array_key_exists('LijstAantalZetels', $entry), "$code national-only seats");
    }
    expectSame($totals['AantalGeldigeStemmen'], array_sum(array_column($district['lists'], 'LijstAantalStemmen')), "$code votes");
    foreach ($totals as $field => $value) {
        $districtTotals[$field] += $value;
    }
}
expectSame($expectedTotals, $districtTotals, 'Total ballots across 20 kieskringen');
expectSame($expectedVotes, $districtVotes, 'Total list votes across 20 kieskringen');

echo "NL TK2023: Kiesraad national results, all 26 lists and 20 kieskringen verified.\n";
