<?php
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

use LimeControlElectionPolls\Countries\BG\ParliamentaryResults;

require __DIR__ . '/../../../LimeControlElectionPolls/src/Countries/BG/ParliamentaryResults.php';

function bgCheck($expected, $actual, string $label): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, $label . ': expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . PHP_EOL);
        exit(1);
    }
}

$catalog = new ParliamentaryResults();
$areas = $catalog->areas();
$districts = array_map(static function (int $number): string {
    return sprintf('MIR:%02d', $number);
}, range(1, 31));
bgCheck(array_merge(['BG'], $districts, ['ABROAD']), array_keys($areas), 'Coverage');
foreach ($districts as $district) {
    bgCheck('district', $areas[$district]['level'], $district . ' level');
}
bgCheck('abroad', $areas['ABROAD']['level'], 'Overseas reporting level');

$national = $catalog->result();
bgCheck('4157-НС/13.03.2025', $national['election']['revision'], 'CIK revision');
bgCheck('2024-10-27', $national['election']['date'], 'Election date');

// Decision 4157-НС, section I.1, points 7, 7.1, 7.2 and 8.
// Source: https://www.cik.bg/bg/decisions/4157/2025-03-13
// The decision writes the independent candidate's number as 15.29.
$officialBallots = [
    1 => 2253,
    2 => 7289,
    3 => 1555,
    4 => 97497,
    5 => 1727,
    6 => 2771,
    7 => 165191,
    8 => 280246,
    9 => 1173,
    10 => 4900,
    11 => 2350,
    12 => 325358,
    13 => 182254,
    14 => 2225,
    15 => 1694,
    16 => 26045,
    17 => 111993,
    18 => 642521,
    19 => 3972,
    20 => 2460,
    21 => 7933,
    22 => 6290,
    23 => 1445,
    24 => 2014,
    25 => 8855,
    26 => 346074,
    27 => 10311,
    28 => 184361,
    '15/29' => 2004,
];
bgCheck($officialBallots, array_column($national['ballots'], 'votes', 'number'), 'All national ballot counts');
bgCheck(2434761, $national['validVotes']['lists']['votes'], 'Valid votes for lists');
bgCheck(['name' => 'Не подкрепям никого', 'votes' => 82414], $national['validVotes']['none'], 'Valid votes for no candidate');
bgCheck(2517175, $national['validVotes']['total'], 'Total valid votes');

// Official district and overseas tables: .../rezultati/15.html and .../rezultati/32.html.
$pleven = $catalog->result('MIR:15');
$plevenBallots = array_column($pleven['ballots'], 'votes', 'number');
bgCheck('ПЛЕВЕН', $pleven['area']['name'], 'Pleven name');
bgCheck(2004, $plevenBallots['15/29'], 'Pleven independent candidate');
bgCheck(false, array_key_exists(3, $plevenBallots), 'Unlisted ballot stays absent');
bgCheck(2154, $pleven['validVotes']['none']['votes'], 'Pleven no candidate');
bgCheck(78924, $pleven['validVotes']['total'], 'Pleven total');

$abroad = $catalog->result('ABROAD');
bgCheck('Извън страната', $abroad['area']['name'], 'Overseas name');
bgCheck(3418, $abroad['validVotes']['none']['votes'], 'Overseas no candidate');
bgCheck(147329, $abroad['validVotes']['total'], 'Overseas total');

try {
    $catalog->result('MIR:32');
    bgCheck(true, false, 'Overseas is not a parliamentary district');
} catch (InvalidArgumentException $error) {
    bgCheck('Unknown Bulgarian election area: MIR:32', $error->getMessage(), 'Unknown area');
}

echo "BG 2024-10-27: 31 districts and overseas results match CIK decision 4157-НС.", PHP_EOL;
