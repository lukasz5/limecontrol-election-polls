<?php
// SPDX-License-Identifier: GPL-2.0-or-later

$root = dirname(__DIR__, 3);
$path = $argv[1] ?? $root . '/LimeControlElectionPolls/data/countries/lt/presidential-2024.json';
$data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

function expectSame($expected, $actual, string $label): void
{
    if ($expected !== $actual) {
        throw new RuntimeException("$label\nExpected: " . json_encode($expected) . "\nActual: " . json_encode($actual));
    }
}

// Transcribed from the two VRK national result summaries linked in docs/countries/lt/README.md.
// Each candidate row contains Balsadėžėje, Paštu, Iš viso in that order.
$national = [
    [
        'date' => '2024-05-12',
        'counts' => [2401807, 1439997, 1428390, 11607],
        'candidates' => [
            'ANDRIUS MAZURONIS' => [15114, 4791, 19905],
            'DAINIUS ŽALIMAS' => [37848, 13569, 51417],
            'EDUARDAS VAITKUS' => [90256, 14999, 105255],
            'GIEDRIMAS JEGLINSKAS' => [14228, 5538, 19766],
            'GITANAS NAUSĖDA' => [495505, 137306, 632811],
            'IGNAS VĖGĖLĖ' => [146804, 31059, 177863],
            'INGRIDA ŠIMONYTĖ' => [210563, 78211, 288774],
            'REMIGIJUS ŽEMAITAITIS' => [112582, 20017, 132599],
        ],
    ],
    [
        'date' => '2024-05-26',
        'counts' => [2404421, 1196001, 1177928, 18073],
        'candidates' => [
            'GITANAS NAUSĖDA' => [687529, 199345, 886874],
            'INGRIDA ŠIMONYTĖ' => [207908, 83146, 291054],
        ],
    ],
];

// Independent municipality summary rows, including the combined Vilnius/abroad area.
$municipal = [
    [1 => [16131, 9262, 9178, 84], 57 => [508251, 334348, 331695, 2653]],
    [1 => [16188, 7987, 7868, 119], 57 => [502544, 256923, 253066, 3857]],
];
$countKeys = ['registered_voters', 'participating_voters', 'valid_ballots', 'invalid_ballots'];
expectSame('LT', $data['country'], 'Country');
expectSame(2, count($data['rounds']), 'Round count');

foreach ($data['rounds'] as $index => $round) {
    $label = 'Round ' . ($index + 1);
    $expected = $national[$index];
    expectSame($index + 1, $round['round'], "$label number");
    expectSame($expected['date'], $round['date'], "$label voting date");
    $counts = $round['national']['counts'];
    expectSame($expected['counts'], array_map(static fn ($key) => $counts[$key], $countKeys), "$label national counts");
    expectSame(
        $expected['candidates'],
        array_map('array_values', $round['national']['candidates']),
        "$label national candidate results"
    );

    $areas = array_column($round['municipalities'], null, 'number');
    expectSame(range(1, 60), array_keys($areas), "$label municipality codes");
    expectSame('Vilniaus miesto ir užsienio', $areas[57]['name'], "$label combined area name");
    foreach ($areas as $number => $area) {
        expectSame($number === 57, $area['includes_votes_abroad'], "$label overseas flag in area $number");
    }
    foreach ($municipal[$index] as $number => $expectedCounts) {
        $actual = array_map(static fn ($key) => $areas[$number]['counts'][$key], $countKeys);
        expectSame($expectedCounts, $actual, "$label counts in area $number");
    }
    foreach ($counts as $key => $total) {
        $areaCounts = array_column($areas, 'counts');
        expectSame($total, array_sum(array_column($areaCounts, $key)), "$label municipality sum for $key");
    }
    foreach ($round['national']['candidates'] as $candidate => $votes) {
        $candidateRows = array_column(array_column($areas, 'candidates'), $candidate);
        expectSame(60, count($candidateRows), "$label municipality coverage for $candidate");
        foreach ($votes as $key => $total) {
            expectSame($total, array_sum(array_column($candidateRows, $key)), "$label municipality sum for $candidate ($key)");
        }
    }
}

echo "LT 2024: both rounds match the VRK national and sample municipality summaries.\n";
