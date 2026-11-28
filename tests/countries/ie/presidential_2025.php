<?php
// SPDX-License-Identifier: GPL-2.0-or-later

require_once __DIR__ . '/../../../LimeControlElectionPolls/src/Countries/IE/PresidentialArchive.php';

function expectSame($expected, $actual, string $label): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($label . ': expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true));
    }
}

// Independently recorded from the Presidential Returning Officer's national result page.
// https://www.presidentialelection.ie/2025-presidential-election/index.html
$official = [
    'electorate' => 3614450,
    'total_valid_poll' => 1442698,
    'percentage_poll' => '45.83',
    'invalid_votes' => 213738, // Spoiled votes
    'total_poll' => 1656436,
    'quota' => 721350,
    'first_count' => ['connolly' => 914143, 'gavin' => 103568, 'humphreys' => 424987],
    'elected' => 'connolly',
];

$election = LcepIePresidentialArchive::election();
expectSame('IE', $election['country_code'], 'Country');
expectSame('2025-10-24', $election['poll_date'], 'Polling day');
expectSame([
    'connolly' => 'Catherine Martina Ann Connolly',
    'gavin' => 'Jim Gavin',
    'humphreys' => 'Heather Humphreys',
], $election['candidates'], 'Published candidate names');
$national = LcepIePresidentialArchive::result();
foreach ($official as $field => $value) {
    expectSame($value, $national[$field], 'National ' . $field);
}

$areas = $election['constituencies'];
expectSame(43, count($areas), 'Constituencies');
foreach ($areas as $id => $row) {
    expectSame('IE', $row['parent'], $id . ' parent');
    expectSame(array_keys($official['first_count']), array_keys($row['first_count']), $id . ' candidates');
    expectSame($row['total_valid_poll'], array_sum($row['first_count']), $id . ' Total Valid Poll');
    expectSame($row['total_poll'], $row['total_valid_poll'] + $row['invalid_votes'], $id . ' Total Poll');
}
foreach (['electorate', 'total_valid_poll', 'invalid_votes', 'total_poll'] as $field) {
    expectSame($official[$field], array_sum(array_column($areas, $field)), 'Constituency sum for ' . $field);
}
$counts = array_column($areas, 'first_count');
foreach ($official['first_count'] as $candidate => $votes) {
    expectSame($votes, array_sum(array_column($counts, $candidate)), 'Constituency votes for ' . $candidate);
}

// Official booklet, p. 53.
expectSame([
    'parent' => 'IE',
    'name' => 'Dún Laoghaire',
    'electorate' => 93083,
    'total_poll' => 44289,
    'percentage_poll' => '47.58',
    'total_valid_poll' => 40821,
    'invalid_votes' => 3468,
    'first_count' => ['connolly' => 21138, 'gavin' => 3325, 'humphreys' => 16358],
], LcepIePresidentialArchive::result('IE:dun-laoghaire'), 'Dún Laoghaire');
expectSame(null, LcepIePresidentialArchive::result('IE:unknown'), 'Unknown area');

echo "IE 2025: 43 constituencies match the published national result.\n";
