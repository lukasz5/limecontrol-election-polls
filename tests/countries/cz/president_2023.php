<?php
// SPDX-License-Identifier: GPL-2.0-or-later

use LimeControlElectionPolls\Countries\CZ\President2023Catalog;

require_once __DIR__ . '/../../../LimeControlElectionPolls/src/Countries/CZ/President2023Catalog.php';

function checkSame($expected, $actual, string $label): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($label . ' expected ' . json_encode($expected, JSON_UNESCAPED_UNICODE)
            . ', got ' . json_encode($actual, JSON_UNESCAPED_UNICODE));
    }
}

$pack = President2023Catalog::metadata();

// Independent reference: Český statistický úřad, Výsledek volby, both rounds.
// https://volby.gov.cz/pls/prez2023nss/pe2?xjazyk=CZ
$nationalTotals = [
    1 => [14857, 14857, 8245962, 5626824, 5622815, 5578689],
    2 => [14857, 14857, 8242566, 5790001, 5787540, 5759199],
];
$nationalVotes = [
    1 => [1 => 376707, 2 => 248375, 4 => 1975156, 5 => 30769, 6 => 777080, 7 => 1952214, 8 => 75476, 9 => 142912],
    2 => [4 => 3359301, 7 => 2399898],
];

// Independent reference: Statistická ročenka České republiky 2023, table 32-6.
// Each pair is Platné hlasy for round 1 and round 2.
$territorialVotes = [
    'CZ010' => [636788, 657941], 'CZ020' => [742895, 758243],
    'CZ031' => [348715, 356996], 'CZ032' => [304324, 313126],
    'CZ041' => [135016, 142590], 'CZ042' => [388042, 407960],
    'CZ051' => [230406, 240055], 'CZ052' => [306375, 315638],
    'CZ053' => [286506, 291029], 'CZ063' => [289372, 293246],
    'CZ064' => [638825, 656455], 'CZ071' => [334906, 347328],
    'CZ072' => [317993, 324839], 'CZ080' => [602645, 630821],
    'ZAHRANICI' => [15881, 22932],
];

checkSame('Český statistický úřad', $pack['source']['publisher'], 'Publisher');
checkSame('Platné hlasy', $pack['labels']['valid_votes'], 'Valid votes label');
checkSame(4, $pack['elected_candidate'], 'Elected candidate number');
checkSame('Petr Pavel', $pack['candidates'][4], 'Elected candidate name');

$fields = ['precincts', 'precincts_counted', 'registered_voters', 'issued_envelopes', 'returned_envelopes', 'valid_votes'];
foreach ($nationalTotals as $round => $totals) {
    $country = President2023Catalog::area($round, 'CZ');
    checkSame('Česká republika', $country['name'], "Round $round country name");
    checkSame(array_combine($fields, $totals), $country['totals'], "Round $round national totals");
    checkSame($nationalVotes[$round], $country['candidate_votes'], "Round $round national candidate votes");

    $territories = $pack['rounds'][$round]['areas'];
    unset($territories['CZ']);
    checkSame(array_keys($territorialVotes), array_keys($territories), "Round $round territorial coverage");

    foreach ($territories as $code => $area) {
        checkSame($territorialVotes[$code][$round - 1], $area['totals']['valid_votes'], "Round $round $code Platné hlasy");
        checkSame($area['totals']['valid_votes'], array_sum($area['candidate_votes']), "Round $round $code candidate sum");
        checkSame($code === 'ZAHRANICI' ? 'zahraničí' : 'kraj', $area['level'], "Round $round $code level");
    }

    foreach (['totals', 'candidate_votes'] as $group) {
        foreach ($country[$group] as $key => $expected) {
            $territorialSum = array_sum(array_column(array_column($territories, $group), (string) $key));
            checkSame($expected, $territorialSum, "Round $round territorial sum for $group/$key");
        }
    }
}
checkSame('Hlavní město Praha', President2023Catalog::area(2, 'CZ010')['name'], 'Praha lookup');
checkSame('Zahraničí', President2023Catalog::area(2, 'ZAHRANICI')['name'], 'Zahraničí lookup');
checkSame(null, President2023Catalog::area(3, 'CZ'), 'Unsupported round');
checkSame(null, President2023Catalog::area(1, 'CZ999'), 'Unsupported area');

echo "CZ 2023: both rounds match the official national and territorial summaries.\n";
