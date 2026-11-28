<?php
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

$root = dirname(__DIR__, 3);
require_once $root . '/LimeControlElectionPolls/src/Countries/BE/Chamber2024.php';

function expectSame($expected, $actual, string $description): void
{
    if ($actual !== $expected) {
        throw new RuntimeException(
            $description . "\nExpected: " . var_export($expected, true) . "\nActual: " . var_export($actual, true)
        );
    }
}

$data = json_decode(file_get_contents($root . '/LimeControlElectionPolls/data/countries/be/chamber-2024.json'), true, 512, JSON_THROW_ON_ERROR);

// SPF Intérieur, national results page 251712, “Information générale” and “Répartition des votes et des sièges”.
expectSame('2024-06-09', $data['election_date'], 'Election date');
expectSame('Chamber', $data['election_type'], 'Election type');
expectSame('BE', $data['country']['code'], 'National area code');
expectSame([
    'registered_voters' => 8368029,
    'cast_ballots' => 7401483,
    'blank_or_invalid_ballots' => 416577,
    'valid_ballots' => 6984906,
    'seats' => 150,
], $data['country']['totals'], 'Published national totals');

expectSame([
    'registered_voters' => ['BB' => 8114951, 'E1/E2' => 40212, 'E3/E4' => 36691, 'E5' => 176175],
    'cast_ballots' => ['BB/E1/E2' => 7293700, 'E3/E4' => 21750, 'E5' => 86033],
    'blank_or_invalid_ballots' => ['BB/E1/E2/E5' => 415356, 'E3/E4' => 1221],
], $data['country']['breakdown'], 'Published national breakdown');

$publishedLists = [
    'N-VA' => [1167061, 24],
    'VLAAMS BELANG' => [961601, 20],
    'MR' => [716934, 20],
    'PVDA' => [688369, 15],
    'Vooruit' => [566436, 13],
    'PS' => [561602, 16],
    'CD&V' => [557392, 11],
    'LES ENGAGÉS' => [472755, 14],
    'open vld' => [380659, 7],
    'GROEN' => [324608, 6],
    'ECOLO' => [204438, 3],
    'DéFI' => [84024, 1],
    'Partij BLANCO' => [75683, 0],
    'CHEZ NOUS' => [64058, 0],
    'Voor U' => [43346, 0],
    'COLLECTIF CITOYEN' => [35706, 0],
    'Team Fouad Ahidar' => [24826, 0],
    'BELG.UNIE-BUB' => [15780, 0],
    'DierAnimal' => [10341, 0],
    'Volt Europa' => [7245, 0],
    'LUTTE OUVRIERE' => [6552, 0],
    "l'Unie" => [5640, 0],
    'RMC' => [4025, 0],
    'Agora' => [3473, 0],
    'GV-GEZOND VERSTAND' => [2352, 0],
];
$importedLists = [];
foreach ($data['country']['lists'] as $list) {
    $importedLists[$list['name']] = [$list['votes'], $list['seats']];
}
ksort($publishedLists);
ksort($importedLists);
expectSame(count($publishedLists), count($data['country']['lists']), 'National list count');
expectSame($publishedLists, $importedLists, 'Published national votes and seats by list');

// Chambre des représentants, parliamentary information sheet 09.02, constituency seat map.
$publishedSeats = [
    'BE:antwerpen' => 24,
    'BE:brussel-hoofdstad' => 16,
    'BE:henegouwen' => 17,
    'BE:limburg' => 12,
    'BE:luik' => 14,
    'BE:luxemburg' => 4,
    'BE:namen' => 7,
    'BE:oost-vlaanderen' => 20,
    'BE:vlaams-brabant' => 15,
    'BE:waals-brabant' => 5,
    'BE:west-vlaanderen' => 16,
];
expectSame(array_keys($publishedSeats), array_keys($data['constituencies']), 'All 11 constituencies');
foreach ($publishedSeats as $code => $seats) {
    $area = $data['constituencies'][$code];
    expectSame($seats, array_sum(array_column($area['lists'], 'seats')), 'Published seats in ' . $code);
    expectSame('BE', $area['parent'], 'Parent area for ' . $code);
    expectSame($area['totals']['valid_ballots'], array_sum(array_column($area['lists'], 'votes')), 'List votes in ' . $code);
}
foreach ($data['country']['totals'] as $field => $total) {
    expectSame($total, array_sum(array_column(array_column($data['constituencies'], 'totals'), $field)), 'National rollup of ' . $field);
}

// SPF Intérieur, Bruxelles-Capitale results page 250990, MR categories B–E.
$brussels = $data['constituencies']['BE:brussel-hoofdstad'];
expectSame(518926, $brussels['totals']['valid_ballots'], 'Published Brussels valid ballots');
$mr = array_column($brussels['lists'], null, 'name')['MR'];
expectSame(120155, $mr['votes'], 'Published Brussels MR list votes');
expectSame(['B' => 51945, 'C' => 55491, 'D' => 10502, 'E' => 2217], $mr['ballot_categories'], 'Published Brussels MR ballot categories');

if ($argc === 2) {
    $xml = file_get_contents($argv[1]);
    expectSame($data, LcepBeChamber2024::import($xml), 'Official XML reproduces the checked-in data');
}

echo "BE Chamber 2024: official national summary, 11 constituencies and Brussels ballot categories verified.\n";
