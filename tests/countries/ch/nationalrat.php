<?php
// SPDX-License-Identifier: GPL-2.0-or-later

require_once __DIR__ . '/../../../LimeControlElectionPolls/src/Countries/CH/NationalratCatalog.php';

function checkCh($actual, $expected, string $description): void
{
    if ($actual !== $expected) {
        throw new RuntimeException($description . ': expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true));
    }
}

$metadata = LcepChNationalratCatalog::metadata();
checkCh($metadata['date'], '2023-10-22', 'Election date');

$country = LcepChNationalratCatalog::area(2023);
// BFS, Ergebnisse Parteien im Überblick: Schweiz, Stand 24.04.2024.
// https://wahlen.admin.ch/
$published = [
    'FDP' => [28, 14.25],
    'SP' => [41, 18.27],
    'SVP' => [62, 27.93],
    'EVP' => [2, 1.95],
    'CSP' => [0, 0.09],
    'PdA/Sol.' => [0, 0.72],
    'FGA' => [0, 0.17],
    'GRÜNE' => [23, 9.78],
    'SD' => [0, 0.08],
    'EDU' => [2, 1.23],
    'Lega' => [1, 0.55],
    'GLP' => [10, 7.55],
    'MCR' => [2, 0.51],
    'Mitte' => [29, 14.06],
    'Übrige' => [0, 2.84],
];
$actual = [];
foreach ($country['parties'] as $party) {
    $actual[$party['labels']['de']] = [$party['mandate'], round($party['parteistaerke'], 2)];
    checkCh(array_key_exists('parteistimmen', $party), false, 'National raw vote field');
    checkCh(isset($party['fiktive_waehlende']), true, 'National Fiktive Wählende');
}
ksort($actual);
ksort($published);
checkCh($actual, $published, 'BFS national seats and party shares');
checkCh(array_sum(array_column($country['parties'], 'mandate')), 200, 'National seat total');

// Bundesrat, Bericht über die Nationalratswahlen 2023.
// https://www.admin.ch/de/nsb?id=98589
checkCh(round($country['turnout']['wahlbeteiligung'], 1), 46.7, 'Published national turnout');

$seatTotal = 0;
$ballotTotals = array_fill_keys([
    'wahlberechtigte', 'eingelegte_wahlzettel', 'leere_wahlzettel', 'ungueltige_wahlzettel', 'gueltige_wahlzettel',
], 0);
for ($number = 1; $number <= 26; $number++) {
    $code = sprintf('CH:K:%02d', $number);
    $canton = LcepChNationalratCatalog::area(2023, $code);
    checkCh($canton['parent'], 'CH', $code . ' parent');
    $seatTotal += array_sum(array_column($canton['parties'], 'mandate'));
    foreach ($ballotTotals as $field => $count) {
        $ballotTotals[$field] = $count + $canton['turnout'][$field];
    }
}
checkCh($seatTotal, 200, 'Canton seat total');
foreach ($ballotTotals as $field => $count) {
    checkCh($count, $country['turnout'][$field], 'Canton reconciliation: ' . $field);
}

// BFS, Ergebnisse Parteien im Überblick: Kanton Zürich.
// https://www.wahlen.admin.ch/de/zh/
$canton = LcepChNationalratCatalog::area(2023, 'CH:K:01');
checkCh(array_sum(array_column($canton['parties'], 'mandate')), 36, 'Zürich canton seats');
$svp = array_column($canton['parties'], null, 'bfs_id')[4];
checkCh([$svp['mandate'], round($svp['parteistaerke'], 2)], [10, 27.35], 'Zürich canton SVP');

// BFS 28845352 and 28845368, Gemeinde Zürich (BFS-Nr. 261).
$city = LcepChNationalratCatalog::area(2023, 'CH:G:0261');
checkCh($city['parent'], 'CH:K:01', 'Zürich municipality parent');
$sp = array_column($city['parties'], null, 'bfs_id')[3];
checkCh($sp['parteistimmen'], 1417883, 'Zürich municipality SP Parteistimmen');
checkCh(array_column($city['parties'], 'mandate'), [], 'Municipality seats');
checkCh($city['turnout']['gueltige_wahlzettel'], 119869, 'Zürich municipality valid ballots');
checkCh(round($city['turnout']['wahlbeteiligung'], 1), 51.6, 'Zürich municipality turnout');
checkCh(LcepChNationalratCatalog::area(2023, 'CH:G:0001'), null, 'Municipality outside the example');
checkCh(LcepChNationalratCatalog::area(2019), null, 'Election year outside the example');

echo "CH Nationalratswahlen 2023: verified BFS party results and turnout.\n";
