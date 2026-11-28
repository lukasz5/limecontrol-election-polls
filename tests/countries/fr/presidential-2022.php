<?php
// SPDX-License-Identifier: GPL-2.0-or-later

require_once __DIR__ . '/../../../LimeControlElectionPolls/src/Countries/FR/Presidential2022.php';

use LimeControlElectionPolls\Countries\FR\Presidential2022;

function checkSame($expected, $actual, string $context): void
{
    if ($actual !== $expected) {
        throw new RuntimeException("Échec : $context");
    }
}

// Conseil constitutionnel, décisions 2022-195 PDR (art. 1) et 2022-197 PDR (§ 22).
// Les abstentions sont aussi publiées dans l’archive France entière du Ministère de l’Intérieur.
$expected = [
    1 => [
        'Inscrits' => 48747876, 'Abstentions' => 12824169, 'Votants' => 35923707,
        'Blancs' => 543609, 'Nuls' => 247151, 'Exprimés' => 35132947,
        'Voix' => [
            'Anne HIDALGO' => 616478,
            'Emmanuel MACRON' => 9783058,
            'Fabien ROUSSEL' => 802422,
            'Jean LASSALLE' => 1101387,
            'Jean-Luc MÉLENCHON' => 7712520,
            'Marine LE PEN' => 8133828,
            'Nathalie ARTHAUD' => 197094,
            'Nicolas DUPONT-AIGNAN' => 725176,
            'Philippe POUTOU' => 268904,
            'Valérie PÉCRESSE' => 1679001,
            'Yannick JADOT' => 1627853,
            'Éric ZEMMOUR' => 2485226,
        ],
    ],
    2 => [
        'Inscrits' => 48752339, 'Abstentions' => 13655861, 'Votants' => 35096478,
        'Blancs' => 2233904, 'Nuls' => 805249, 'Exprimés' => 32057325,
        'Voix' => ['Emmanuel MACRON' => 18768639, 'Marine LE PEN' => 13288686],
    ],
];

$data = Presidential2022::load();
checkSame('FR', $data['country'], 'pays');
checkSame(1, $data['schema'], 'version du schéma');
checkSame([1, 2], array_column($data['tours'], 'tour'), 'deux tours');
$territories = array_column($data['territories'], null, 'code');
checkSame(107, count($territories), '107 codes distincts');
checkSame([
    'Département métropolitain' => 96,
    'Département d’outre-mer' => 5,
    'Autre territoire d’outre-mer' => 5,
    'Français établis hors de France' => 1,
], array_count_values(array_column($territories, 'type')), 'périmètre territorial');
checkSame('01', $territories['01']['code'], 'zéro initial du code Ain');
checkSame('Corse-du-Sud', $territories['2A']['name'], 'code alphanumérique corse');
checkSame('Guadeloupe', $territories['ZA']['name'], 'code électoral ultramarin');
checkSame('Français établis hors de France', $territories['ZZ']['name'], 'vote consulaire');

foreach ($data['tours'] as $tour) {
    $number = $tour['tour'];
    $reference = $expected[$number];
    checkSame(['name' => 'France entière'] + $reference, $tour['national'], "résultats nationaux T$number");
    checkSame(array_keys($territories), array_keys($tour['results_by_code']), "couverture T$number");

    $candidateTotals = array_fill_keys(array_keys($reference['Voix']), 0);
    $counts = array_fill_keys(array_keys(array_diff_key($reference, ['Voix' => null])), 0);
    foreach ($tour['results_by_code'] as $code => $row) {
        checkSame(array_keys($candidateTotals), array_keys($row['Voix']), "candidatures $code T$number");
        checkSame($row['Exprimés'], array_sum($row['Voix']), "suffrages exprimés $code T$number");
        checkSame($row['Votants'], $row['Blancs'] + $row['Nuls'] + $row['Exprimés'], "bulletins $code T$number");
        checkSame($row['Inscrits'], $row['Votants'] + $row['Abstentions'], "inscrits $code T$number");
        foreach ($counts as $label => $total) {
            $counts[$label] = $total + $row[$label];
        }
        foreach ($row['Voix'] as $candidate => $votes) {
            $candidateTotals[$candidate] += $votes;
        }
    }
    checkSame($reference, $counts + ['Voix' => $candidateTotals], "agrégation territoriale T$number");
}
checkSame(333024, $data['tours'][0]['results_by_code']['01']['Exprimés'], 'export du ministère, Ain T1');
checkSame(132335, $data['tours'][1]['results_by_code']['ZA']['Exprimés'], 'export du ministère, Guadeloupe T2');
checkSame(532704, $data['tours'][1]['results_by_code']['ZZ']['Exprimés'], 'export du ministère, vote consulaire T2');

if ($argc === 3) {
    checkSame($data, Presidential2022::import($argv[1], $argv[2]), 'reconstruction depuis les deux exports');
} elseif ($argc !== 1) {
    throw new RuntimeException("Usage: php $argv[0] [PREMIER_TOUR.txt SECOND_TOUR.txt]");
}

echo "FR : 2 tours, 107 codes par tour, totaux conformes aux décisions du Conseil constitutionnel.\n";
