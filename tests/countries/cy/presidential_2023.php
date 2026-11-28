<?php
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

require __DIR__ . '/../../../LimeControlElectionPolls/src/Countries/CY/PresidentialCatalog.php';

function checkSame($actual, $expected, string $label): void
{
    if ($actual !== $expected) {
        throw new RuntimeException($label . ' expected ' . json_encode($expected, JSON_UNESCAPED_UNICODE)
            . ', got ' . json_encode($actual, JSON_UNESCAPED_UNICODE));
    }
}

// Official islandwide summaries from Κεντρική Υπηρεσία Εκλογών.
// Round 1: https://results.elections.moi.gov.cy/english/presidential_elections_2023_154/islandwide
// Round 2: https://results.elections.moi.gov.cy/greek/presidential_runoff_elections_2023_157/islandwide
$officialTotals = [
    1 => [561273, 404321, 156952, 397317, 5333, 1671, 1147],
    2 => [561273, 406616, 154657, 394202, 8428, 3986, 1147],
];
$officialVotes = [
    1 => [
        'ΧΡΙΣΤΟΔΟΥΛΙΔΗΣ ΝΙΚΟΣ' => 127309,
        'ΜΑΥΡΟΓΙΑΝΝΗΣ ΑΝΔΡΕΑΣ' => 117551,
        'ΝΕΟΦΥΤΟΥ ΑΒΕΡΩΦ' => 103748,
        'ΧΡΙΣΤΟΥ ΧΡΙΣΤΟΣ' => 23988,
        'ΔΗΜΗΤΡΙΑΔΗΣ ΑΧΙΛΛΕΑΣ' => 8137,
        'ΧΡΙΣΤΟΦΙΔΗΣ ΚΩΝΣΤΑΝΤΙΝΟΣ' => 6326,
        'ΚΟΛΟΚΑΣΙΔΗΣ ΓΙΩΡΓΟΣ' => 5287,
        'ΣΑΒΒΙΔΗΣ ΑΛΕΞΙΟΣ' => 2395,
        'ΑΡΙΣΤΟΤΕΛΟΥΣ ΧΑΡΑΛΑΜΠΟΣ' => 866,
        'ΝΤΕ ΠΕΤΡΟ ΤΣΕΛΕΣΤΙΝΑ' => 575,
        'ΖΕΡΒΙΔΗΣ ΑΝΔΡΟΝΙΚΟΣ' => 341,
        'ΧΟΒΡΙΝΑ ΚΟΜΝΗΝΟΣ ΙΟΥΛΙΑ' => 330,
        'ΕΥΣΤΡΑΤΙΟΥ ΑΝΔΡΕΑΣ' => 299,
        'ΣΤΑΥΡΟΥ ΛΟΥΚΑΣ' => 165,
    ],
    2 => ['ΧΡΙΣΤΟΔΟΥΛΙΔΗΣ ΝΙΚΟΣ' => 204867, 'ΜΑΥΡΟΓΙΑΝΝΗΣ ΑΝΔΡΕΑΣ' => 189335],
];
$fields = ['registered', 'voted', 'abstention', 'valid', 'invalid', 'blank', 'polling_centres'];
$areas = [
    'CY:lefkosia' => ['ΛΕΥΚΩΣΙΑ', 'district', 414],
    'CY:ammochostos' => ['ΑΜΜΟΧΩΣΤΟΣ', 'district', 57],
    'CY:larnaka' => ['ΛΑΡΝΑΚΑ', 'district', 185],
    'CY:lemesos' => ['ΛΕΜΕΣΟΣ', 'district', 323],
    'CY:pafos' => ['ΠΑΦΟΣ', 'district', 133],
    'CY:abroad' => ['ΕΞΩΤΕΡΙΚΟ', 'overseas', 35],
];

$election = LcepCyPresidentialCatalog::election();
checkSame($election['total_labels']['valid'], 'Έγκυρα', 'Local valid ballot label');
checkSame($election['total_labels']['invalid'], 'Άκυρα', 'Local invalid ballot label');
checkSame($election['total_labels']['blank'], 'Λευκά', 'Local blank ballot label');
checkSame(array_column($election['rounds'], 'date'), ['2023-02-05', '2023-02-12'], 'Election dates');
foreach ($election['rounds'] as $result) {
    $round = $result['round'];
    $national = LcepCyPresidentialCatalog::area($round);
    checkSame($national['name'], 'ΠΑΓΚΥΠΡΙΑ', "Round $round national label");
    checkSame($national['totals'], array_combine($fields, $officialTotals[$round]), "Round $round official totals");
    checkSame($national['candidate_votes'], $officialVotes[$round], "Round $round official votes");
    checkSame(array_keys($result['areas']), array_merge(['CY'], array_keys($areas)), "Round $round reporting areas");

    $combinedTotals = array_fill_keys($fields, 0);
    $combinedVotes = array_fill_keys(array_keys($national['candidate_votes']), 0);
    foreach ($areas as $code => [$name, $level, $centres]) {
        $area = LcepCyPresidentialCatalog::area($round, $code);
        $totals = $area['totals'];
        checkSame([$area['code'], $area['name'], $area['level'], $totals['polling_centres']],
            [$code, $name, $level, $centres], "Round $round $code territory");
        checkSame($totals['valid'] + $totals['invalid'] + $totals['blank'], $totals['voted'],
            "Round $round $code ballot total");
        checkSame(array_sum($area['candidate_votes']), $totals['valid'], "Round $round $code valid votes");
        foreach ($totals as $field => $count) {
            $combinedTotals[$field] += $count;
        }
        foreach ($area['candidate_votes'] as $candidate => $count) {
            $combinedVotes[$candidate] += $count;
        }
    }
    checkSame($combinedTotals, $national['totals'], "Round $round combined territorial totals");
    checkSame($combinedVotes, $national['candidate_votes'], "Round $round combined territorial votes");
}

// ΛΕΥΚΩΣΙΑ summary in the second-round TXT report published on data.gov.cy.
$lefkosia = LcepCyPresidentialCatalog::area(2, 'CY:lefkosia');
checkSame($lefkosia['totals'], array_combine($fields, [215819, 157992, 57827, 153342, 2875, 1775, 414]),
    'ΛΕΥΚΩΣΙΑ official totals');
checkSame($lefkosia['candidate_votes'], [
    'ΧΡΙΣΤΟΔΟΥΛΙΔΗΣ ΝΙΚΟΣ' => 77558,
    'ΜΑΥΡΟΓΙΑΝΝΗΣ ΑΝΔΡΕΑΣ' => 75784,
], 'ΛΕΥΚΩΣΙΑ official votes');

checkSame(LcepCyPresidentialCatalog::area(3), null, 'Unknown round');
checkSame(LcepCyPresidentialCatalog::area(2, 'CY:kyreneia'), null, 'Area outside report');
echo "CY presidential election 2023: official summaries and territorial totals match.\n";
