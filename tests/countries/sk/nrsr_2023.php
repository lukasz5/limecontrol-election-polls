<?php
// SPDX-License-Identifier: GPL-2.0-or-later

require __DIR__ . '/../../../LimeControlElectionPolls/src/Countries/SK/Nrsr2023Catalog.php';

function expectSame($expected, $actual, string $label): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($label . ' expected ' . json_encode($expected, JSON_UNESCAPED_UNICODE)
            . ', got ' . json_encode($actual, JSON_UNESCAPED_UNICODE));
    }
}

$data = LcepSkNrsr2023Catalog::load();
$results = $data['results'];
$national = $results['SK'];
$abroad = $results['SK:CU'];

// Štátna komisia pre voľby a kontrolu financovania politických strán, Zápisnica, pp. 1–2 and 7.
// https://www.minv.sk/swift_data/source/verejna_sprava/volby_a_referendum/100_nr_sr/NR20_ZapisnicaStK.pdf
$officialVotes = [
    1 => 9358, 1817, 533136, 2401, 264137, 9867, 3486, 1262, 7935, 1335,
    1332, 187645, 65673, 2786, 166995, 681017, 436415, 130183, 2315, 771,
    25003, 87006, 202515, 2407, 141099,
];

expectSame('2023-09-30', $data['election_date'], 'Election date');
expectSame(25, count($data['political_subjects']), 'Political subjects');
expectSame(4388872, $national['registered_voters'], 'Registered voters');
expectSame(3007123, $national['participating_voters'], 'Participating voters');
expectSame(2944615 + 58333, $national['submitted_envelopes'], 'Submitted envelopes');
expectSame(2967896, $national['valid_votes'], 'National valid votes');
expectSame($officialVotes, $national['party_votes'], 'National valid votes by ballot number');
expectSame(33 + 117, array_sum(array_column($data['political_subjects'], 'seats')), 'National mandates');
expectSame(58779, $abroad['participating_voters'], 'Received return envelopes from Cudzina');
expectSame(58333, $abroad['submitted_envelopes'], 'Voting envelopes from Cudzina');

expectSame(
    ['SK', 'SK:K:1', 'SK:K:2', 'SK:K:3', 'SK:K:4', 'SK:K:5', 'SK:K:6', 'SK:K:7', 'SK:K:8', 'SK:CU'],
    array_keys($results),
    'Published regional breakdown'
);
expectSame('postal_abroad', $abroad['level'], 'Cudzina classification');
expectSame('Cudzina', $abroad['name'], 'Cudzina local name');
expectSame(57856, $abroad['valid_votes'], 'Cudzina valid votes (ŠÚ SR, tab02ba)');
expectSame(35701, $abroad['party_votes'][3], 'Cudzina votes for Progresívne Slovensko (ŠÚ SR, tab08a1)');
expectSame(0, $abroad['party_votes'][20], 'Blank vote cell constrained by both totals');
expectSame('Bratislavský kraj', $results['SK:K:1']['name'], 'Bratislavský kraj local name');
expectSame(420252, $results['SK:K:1']['valid_votes'], 'Bratislavský kraj valid votes (ŠÚ SR, tab02ba)');
expectSame(130315, $results['SK:K:1']['party_votes'][3], 'Bratislavský kraj votes for Progresívne Slovensko');

$subdivisions = array_slice($results, 1);
foreach ($subdivisions as $area => $row) {
    expectSame('SK', $row['parent'], "Parent of $area");
    expectSame(array_keys($officialVotes), array_keys($row['party_votes']), "Ballot numbers in $area");
    expectSame($row['valid_votes'], array_sum($row['party_votes']), "Valid votes in $area");
}
foreach ($officialVotes as $number => $total) {
    expectSame($total, array_sum(array_column(array_column($subdivisions, 'party_votes'), $number)),
        "Sum of subdivisions for ballot number $number");
}
foreach (['registered_voters', 'participating_voters', 'submitted_envelopes', 'valid_votes'] as $field) {
    expectSame($national[$field], array_sum(array_column($subdivisions, $field)), "Sum of subdivisions for $field");
}

echo "SK NRSR 2023 results match the official national protocol and territorial checks.\n";
