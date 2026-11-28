<?php
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

use LimeControlElectionPolls\Countries\HR\PresidentialCatalog;

require __DIR__ . '/../../../LimeControlElectionPolls/src/Countries/HR/PresidentialCatalog.php';

function expectSame($expected, $actual, string $label): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($label . ': expected ' . json_encode($expected, JSON_UNESCAPED_UNICODE)
            . ', got ' . json_encode($actual, JSON_UNESCAPED_UNICODE));
    }
}

// DIP decisions 507-03/01-24-1 and 507-03/01-25-4, sections I and II.
$national = [
    1 => [
        'date' => '2024-12-29',
        'counts' => [6755, 3531622, 1625458, 1624999, 1606213, 18786],
        'votes' => [
            'ZORAN MILANOVIĆ' => 797938, 'DRAGAN PRIMORAC' => 314663,
            'MARIJA SELAK RASPUDIĆ' => 150435, 'IVANA KEKIN' => 144533, 'TOMISLAV JONJIĆ' => 82787,
            'MIRO BULJ' => 62127, 'BRANKA LOZO' => 39321, 'NIKO TOKIĆ KARTELO' => 14409,
        ],
    ],
    2 => [
        'date' => '2025-01-12',
        'counts' => [6755, 3533441, 1561223, 1560820, 1503611, 57209],
        'votes' => ['ZORAN MILANOVIĆ' => 1122859, 'DRAGAN PRIMORAC' => 380752],
    ],
];
$countKeys = ['polling_places', 'registered_voters', 'voters', 'ballots_cast', 'valid_ballots', 'invalid_ballots'];
$dataset = PresidentialCatalog::election();
expectSame('Državno izborno povjerenstvo Republike Hrvatske', $dataset['authority'], 'DIP name');
expectSame('Važeći listići', $dataset['labels']['valid_ballots'], 'Valid ballots label');
expectSame('Nevažeći listići', $dataset['labels']['invalid_ballots'], 'Invalid ballots label');

foreach ($national as $round => $expected) {
    expectSame($expected['date'], $dataset['rounds'][$round]['date'], "Round $round date");
    $result = PresidentialCatalog::result($round);
    $areas = $dataset['rounds'][$round]['territories'];
    $codes = array_map(static fn (int $code): string => sprintf('HR:%02d', $code), range(1, 21));
    expectSame(['HR', ...$codes, 'HR:inozemstvo'], array_keys($areas), "Round $round areas");
    expectSame(array_combine($countKeys, $expected['counts']), $result['counts'], "Round $round national counts");
    $expectedVotes = $expected['votes'];
    $nationalVotes = $result['votes'];
    ksort($expectedVotes);
    ksort($nationalVotes);
    expectSame($expectedVotes, $nationalVotes, "Round $round national votes");

    unset($areas['HR']);
    $countsSum = array_fill_keys($countKeys, 0);
    $voteSum = array_fill_keys(array_keys($nationalVotes), 0);
    foreach ($areas as $code => $area) {
        $counts = $area['counts'];
        $areaVotes = $area['votes'];
        ksort($areaVotes);
        expectSame(array_keys($nationalVotes), array_keys($areaVotes), "Round $round $code candidates");
        expectSame($counts['ballots_cast'], $counts['valid_ballots'] + $counts['invalid_ballots'], "Round $round $code ballots");
        expectSame($counts['valid_ballots'], array_sum($areaVotes), "Round $round $code valid ballots");
        foreach ($counts as $key => $count) {
            $countsSum[$key] += $count;
        }
        foreach ($areaVotes as $candidate => $votes) {
            $voteSum[$candidate] += $votes;
        }
    }
    expectSame($result['counts'], $countsSum, "Round $round territorial counts");
    expectSame($nationalVotes, $voteSum, "Round $round territorial votes");
}

// Independent territorial checks from the DIP report, printed pages 5, 25 and 26.
foreach ([
    'HR:01' => ['ZAGREBAČKA ŽUPANIJA', 'zupanija', [634, 271910, 124876, 124858, 120331, 4527], 94076, 26255],
    'HR:21' => ['GRAD ZAGREB', 'grad_zagreb', [627, 672650, 318364, 318178, 302888, 15290], 240508, 62380],
    'HR:inozemstvo' => ['inozemstvo', 'inozemstvo', [105, 21353, 21353, 21353, 20877, 476], 6985, 13892],
] as $code => [$name, $level, $counts, $milanovic, $primorac]) {
    expectSame([
        'name' => $name,
        'level' => $level,
        'counts' => array_combine($countKeys, $counts),
        'votes' => ['ZORAN MILANOVIĆ' => $milanovic, 'DRAGAN PRIMORAC' => $primorac],
    ], PresidentialCatalog::result(2, $code), "Round 2 $code official result");
}

foreach ([[3, 'HR'], [2, 'HR:22']] as [$round, $code]) {
    try {
        PresidentialCatalog::result($round, $code);
    } catch (InvalidArgumentException $error) {
        continue;
    }
    throw new RuntimeException("Unexpected result for round $round and territory $code");
}

echo "HR presidential 2024/2025 results match DIP summaries for both rounds.\n";
