<?php
// SPDX-License-Identifier: GPL-2.0-or-later

$root = dirname(__DIR__, 3);
require_once $root . '/LimeControlElectionPolls/src/Countries/MT/GeneralElection2022.php';

function same($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ': ' . var_export($actual, true));
    }
}

$dataset = LcepMtGeneralElection2022::import($root . '/scripts/countries/mt/2022-districts.csv');
$published = json_decode(
    file_get_contents($root . '/LimeControlElectionPolls/data/countries/mt/general-election-2022.json'),
    true,
    512,
    JSON_THROW_ON_ERROR
);
same($dataset, $published, 'Bundled JSON differs from the offline import');

// Independent reference: official Election Summary and first-count press release of 28 March 2022.
same([
    'code' => 'MT',
    'name' => 'Malta',
    'registered_voters' => 355075,
    'votes_cast' => 304050,
    'valid_votes' => 295248,
    'invalid_votes' => 8802,
    'first_preferences' => [
        'ABBA' => 1364,
        'AD+PD' => 4747,
        'PL' => 162707,
        'PN' => 123233,
        'PP' => 1533,
        'Volt' => 382,
        'IND' => 1282,
    ],
], $dataset['national'], 'National result differs from Kummissjoni Elettorali');

// Independent district pages, Count 1: D1 has 72 + 66 PP votes and D11 has 102.
same(range(1, 13), array_column($dataset['districts'], 'district_number'), 'Incomplete district coverage');
foreach ([1 => [25863, 22229, 21684, 545, 138], 11 => [27402, 23451, 22801, 650, 102]] as $number => $expected) {
    $district = $dataset['districts'][$number - 1];
    same($expected, [
        $district['registered_voters'],
        $district['votes_cast'],
        $district['valid_votes'],
        $district['invalid_votes'],
        $district['first_preferences']['PP'],
    ], 'Official district result differs for district ' . $number);
}
foreach ($dataset['districts'] as $district) {
    same($district['valid_votes'], array_sum($district['first_preferences']), 'Unbalanced district first count');
    same($district['votes_cast'], $district['valid_votes'] + $district['invalid_votes'], 'Unbalanced district ballots');
}

$invalidCsv = tempnam(sys_get_temp_dir(), 'lcep-mt-');
if ($invalidCsv === false) {
    throw new RuntimeException('Cannot create temporary CSV for negative cases.');
}
try {
    $lines = file($root . '/scripts/countries/mt/2022-districts.csv');
    foreach ([
        'missing district' => array_slice($lines, 0, -1),
        'duplicate district' => array_merge($lines, [$lines[1]]),
        'inconsistent ballot totals' => array_replace($lines, [1 => str_replace('22229', '22230', $lines[1])]),
        'negative Partit Popolari residual' => array_replace($lines, [1 => str_replace('13025', '23025', $lines[1])]),
    ] as $case => $fixture) {
        file_put_contents($invalidCsv, implode('', $fixture));
        try {
            LcepMtGeneralElection2022::import($invalidCsv);
            throw new RuntimeException('The importer accepted: ' . $case);
        } catch (InvalidArgumentException $expected) {
            // Invalid district data must stop the import.
        }
    }
} finally {
    unlink($invalidCsv);
}

echo "OK — Malta 2022 national summary, 13 districts and CSV validation\n";
