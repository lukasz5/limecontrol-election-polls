<?php
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

require_once __DIR__ . '/../../../LimeControlElectionPolls/src/Countries/AT/NationalratswahlCatalog.php';

function checkAtResult($expected, $actual, string $label): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($label . "\nExpected " . var_export($expected, true)
            . "\nReceived " . var_export($actual, true));
    }
}

// Independently transcribed from Verlautbarung der Bundeswahlbehörde, 16 October 2024,
// GZ 2024-0.736.978, section A. Party abbreviations and turnout come from the BMI summary.
$national = LcepAtNationalratswahlCatalog::area();
checkAtResult('Österreich', $national['name'], 'Bundesgebiet');
checkAtResult(['eligible' => 6346059, 'cast' => 4929745, 'invalid' => 46857, 'valid' => 4882888],
    $national['counts'], 'Official national counts');
checkAtResult([
    'ÖVP' => 1282734, 'SPÖ' => 1032233, 'FPÖ' => 1408512, 'GRÜNE' => 402109,
    'NEOS' => 446379, 'BIER' => 98395, 'MFG' => 19785, 'BGE' => 156,
    'LMP' => 28488, 'GAZA' => 19376, 'KPÖ' => 116891, 'KEINE' => 27830,
], $national['party_votes'], 'Official national party votes');
checkAtResult(77.7, round(100 * $national['counts']['cast'] / $national['counts']['eligible'], 1),
    'Official national Wahlbeteiligung');

$states = LcepAtNationalratswahlCatalog::children($national['code']);
checkAtResult(9, count($states), 'Landeswahlkreise');
$dataset = LcepAtNationalratswahlCatalog::dataset();
$stateWahlkarten = $dataset['landeswahlkreis_wahlkarten'];
checkAtResult(9, count($stateWahlkarten), 'Landeswahlkreis Wahlkarten rows');
$regions = [];
foreach ($states as $stateCode => $state) {
    $children = LcepAtNationalratswahlCatalog::children($stateCode);
    $regions += $children;
    $wahlkarten = $stateWahlkarten[substr($stateCode, 0, 4) . '99'];
    checkAtResult($stateCode, $wahlkarten['parent'], 'Wahlkarten parent');
    checkAtResult(null, LcepAtNationalratswahlCatalog::area($wahlkarten['code']), 'Wahlkarten excluded from areas');
    foreach (['counts', 'party_votes'] as $group) {
        foreach ($state[$group] as $key => $total) {
            $childValues = array_column(array_column($children, $group), $key);
            $childValues[] = $wahlkarten[$group][$key];
            checkAtResult($total, array_filter($childValues, 'is_int') === [] ? null : array_sum($childValues),
                "$stateCode $group $key");
        }
    }
}
checkAtResult(39, count($regions), 'Regionalwahlkreise');
checkAtResult(49, count($dataset['areas']), 'Geographic records');
foreach (['counts', 'party_votes'] as $group) {
    foreach ($national[$group] as $key => $total) {
        checkAtResult($total, array_sum(array_column(array_column($states, $group), $key)), "Bundesgebiet $group $key");
    }
}

// Bundesministerium für Inneres, Bundesland Burgenland final-results table.
checkAtResult(['eligible' => 233738, 'cast' => 192899, 'invalid' => 2800, 'valid' => 190099],
    $states['G10000']['counts'], 'Official Burgenland counts');
checkAtResult('Burgenland Nord', LcepAtNationalratswahlCatalog::area('G1A000')['name'], 'Regional GKZ lookup');
checkAtResult(41, $stateWahlkarten['G10099']['counts']['invalid'], 'Burgenland Wahlkarten residual');
checkAtResult(null, $regions['G1A000']['party_votes']['MFG'], 'Empty cell for party absent from ballot');
checkAtResult(0, $stateWahlkarten['G10099']['party_votes']['BGE'], 'Explicit zero for a contesting party');
checkAtResult(null, LcepAtNationalratswahlCatalog::area('AT'), 'Unknown source code');

echo "AT Nationalratswahl 2024 matches the official summary and constituency totals.\n";
