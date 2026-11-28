<?php
// SPDX-License-Identifier: GPL-2.0-or-later

function expectDk($actual, $expected, string $context): void
{
    if ($actual !== $expected) {
        throw new RuntimeException($context . ' differs from the reference: ' . var_export($actual, true));
    }
}

$path = $argv[1] ?? __DIR__ . '/../../../LimeControlElectionPolls/data/countries/dk/folketingsvalg-2022.json';
$data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
expectDk([$data['country'], $data['date'], $data['publisher'], $data['status']],
    ['DK', '2022-11-01', 'Danmarks Statistik', 'Fintællingsresultat'], 'Election');
$areas = $data['areas_by_dst_id'];

// Danmarks Statistik, "Resultater - Hele landet", Fintællingsresultat.
// https://www.dst.dk/valg/Valg1968094/valgopg/valgopgHL.htm
$nationalVotes = [
    'A' => 971995, 'B' => 133931, 'C' => 194820, 'D' => 129524,
    'F' => 293186, 'I' => 278656, 'K' => 18276, 'M' => 327699,
    'O' => 93428, 'Q' => 31787, 'V' => 470546, 'Æ' => 286796,
    'Ø' => 181452, 'Å' => 117567, 'independent' => 4288,
];
ksort($nationalVotes, SORT_STRING);
expectDk($areas[0]['votes'], $nationalVotes, 'Hele landet ballot choices');
expectDk($data['choices']['independent'], 'Uden for partierne', 'Independent votes label');

// Danmarks Statistik, "Folketingsvalget den 1. november 2022", Tabel 63.
// https://www.dst.dk/Site/Dst/Udgivelser/GetPubFile.aspx?id=54034&sid=ftvalg2022
$reference = [
    // Name, DST parent ID, eligible, valid, blank, other invalid, invalid, cast.
    0 => ['Hele landet', null, 4269048, 3533951, 46272, 12599, 58871, 3592822],
    7 => ['Hovedstaden', 0, 1293202, 1072239, 13159, 3746, 16905, 1089144],
    8 => ['Sjælland-Syddanmark', 0, 1539892, 1260905, 18127, 4904, 23031, 1283936],
    9 => ['Midtjylland-Nordjylland', 0, 1435954, 1200807, 14986, 3949, 18935, 1219742],
    10 => ['Københavns Storkreds', 7, 549748, 454670, 5653, 1530, 7183, 461853],
    11 => ['Københavns Omegns Storkreds', 7, 371085, 301205, 3896, 1168, 5064, 306269],
    12 => ['Nordsjællands Storkreds', 7, 341544, 291643, 3266, 942, 4208, 295851],
    13 => ['Bornholms Storkreds', 7, 30825, 24721, 344, 106, 450, 25171],
    14 => ['Sjællands Storkreds', 8, 634513, 519568, 6689, 1908, 8597, 528165],
    15 => ['Fyns Storkreds', 8, 378832, 311415, 5068, 1222, 6290, 317705],
    16 => ['Sydjyllands Storkreds', 8, 526547, 429922, 6370, 1774, 8144, 438066],
    17 => ['Østjyllands Storkreds', 9, 602870, 506365, 6632, 1723, 8355, 514720],
    18 => ['Vestjyllands Storkreds', 9, 385528, 324498, 4051, 1012, 5063, 329561],
    19 => ['Nordjyllands Storkreds', 9, 447556, 369944, 4303, 1214, 5517, 375461],
];
$fields = [
    'Stemmeberettigede', 'IAltGyldigeStemmer', 'BlankeStemmer',
    'AndreUgyldigeStemmer', 'IAltUgyldigeStemmer', 'IAltAfgivneStemmer',
];
expectDk(array_keys($areas), array_keys($reference), 'DST areas');
foreach ($reference as $id => [$name, $parent, $eligible, $valid, $blank, $otherInvalid, $invalid, $cast]) {
    $area = $areas[$id];
    $level = $id === 0 ? 'country' : ($id < 10 ? 'landsdel' : 'storkreds');
    expectDk([$area['name'], $area['parent_dst_id'], $area['level']], [$name, $parent, $level], "Geography $id");
    expectDk($area['totals'], array_combine($fields, [$eligible, $valid, $blank, $otherInvalid, $invalid, $cast]), $name);
    expectDk(array_keys($area['votes']), array_keys($nationalVotes), "$name choices");
    expectDk(array_sum($area['votes']), $valid, "$name sum of valid votes");
}
echo "DK 2022: Hele landet, 3 landsdele and 10 storkredse match Danmarks Statistik.\n";
