<?php
// SPDX-License-Identifier: GPL-2.0-or-later

$root = dirname(__DIR__, 3);
require_once $root . '/LimeControlElectionPolls/src/Countries/DE/Bundestagswahl2025.php';

function same(string $label, $expected, $actual): void
{
    if ($actual !== $expected) {
        throw new RuntimeException('Mismatch for ' . $label);
    }
}

$json = file_get_contents($root . '/LimeControlElectionPolls/data/countries/de/bundestagswahl-2025.json');
$data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
same('country', 'DE', $data['country']);
same('election date', '2025-02-23', $data['electionDate']);
same('status', 'Endgültig', $data['status']);
same('publisher', 'Die Bundeswahlleiterin', $data['source']['publisher']);
same('source digest', 'c68b097e37da16b13a21c0b21871a7e06b1fd8d6c32e01a415d434becf761288', $data['source']['sha256']);

$areas = $data['areas'];
same('territorial coverage', ['Bund' => 1, 'Land' => 16, 'Wahlkreis' => 299], array_count_values(array_column($areas, 'level')));

// Manually transcribed from the official HTML tables, independently of kerg2.csv.
// https://bundeswahlleiterin.de/bundestagswahlen/2025/ergebnisse/bund-99.html
// https://bundeswahlleiterin.de/bundestagswahlen/2025/ergebnisse/bund-99/land-1.html
// https://bundeswahlleiterin.de/bundestagswahlen/2025/ergebnisse/bund-99/land-1/wahlkreis-1.html
$fields = ['Wahlberechtigte', 'Wählende', 'Ungültige Erststimmen', 'Ungültige Zweitstimmen', 'Gültige Erststimmen', 'Gültige Zweitstimmen'];
$officialTotals = [
    'Bund:99' => [60510631, 49928653, 423264, 279141, 49505389, 49649512],
    'Land:01' => [2262811, 1889968, 13739, 9963, 1876229, 1880005],
    'Wahlkreis:001' => [232131, 192882, 1097, 988, 191785, 191894],
];
foreach ($officialTotals as $id => $expected) {
    foreach ($fields as $index => $metric) {
        same($id . ' ' . $metric, $expected[$index], $areas[$id]['totals'][$metric]);
    }
}
same('Land parent', 'Bund:99', $areas['Land:01']['parent']);
same('Wahlkreis parent', 'Land:01', $areas['Wahlkreis:001']['parent']);
same('Wahlkreis name', 'Flensburg – Schleswig', $areas['Wahlkreis:001']['name']);

$officialPartyVotes = [
    'Bund:99' => [
        'SPD' => [9936433, 8149124],
        'CDU' => [12604184, 11196374],
        'GRÜNE' => [5443393, 5762380],
        'AfD' => [10177318, 10328780],
        'CSU' => [3272064, 2964028],
        'BSW' => [299401, 2472947],
        'Verjüngungsforschung' => [null, 303],
    ],
    'Land:01' => ['SSW' => [58779, 76138], 'BSW' => [null, 64777]],
    'Wahlkreis:001' => ['GRÜNE' => [43298, 30595], 'BSW' => [null, 6050]],
];
foreach ($officialPartyVotes as $id => $parties) {
    foreach ($parties as $name => [$first, $second]) {
        same("$id $name Erststimmen", $first, $areas[$id]['votes']['Erststimmen']['Partei'][$name] ?? null);
        same("$id $name Zweitstimmen", $second, $areas[$id]['votes']['Zweitstimmen']['Partei'][$name] ?? null);
    }
}
same('Bund other Kreiswahlvorschläge', 70163, $areas['Bund:99']['votes']['Erststimmen']['Einzelbewerber/Wählergruppe']['Einzelbewerber/Wählergruppe']);
same('Wahlkreis independent candidate', 471, $areas['Wahlkreis:001']['votes']['Erststimmen']['Einzelbewerber/Wählergruppe']['EB:Krüger-Winands']);
same('Wahlkreis independent candidates have no Zweitstimmen', false, isset($areas['Wahlkreis:001']['votes']['Zweitstimmen']['Einzelbewerber/Wählergruppe']));

if (isset($argv[1])) {
    same('reimport from official CSV', $data, LcepDeBundestagswahl2025::import($argv[1]));
}

echo "DE Bundestagswahl 2025: official summaries and territorial coverage verified.\n";
