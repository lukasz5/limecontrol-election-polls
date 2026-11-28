<?php
// SPDX-License-Identifier: GPL-2.0-or-later
declare(strict_types=1);

require_once __DIR__ . '/../../../LimeControlElectionPolls/src/Countries/GR/ParliamentaryResults.php';

function expectGr($actual, $expected, string $label): void
{
    if ($actual !== $expected) {
        throw new RuntimeException("$label differs from the expected value: " . var_export($actual, true));
    }
}

$results = LcepGrParliamentaryResults::load();
$national = $results['areas']['GR'];
$athens = $results['areas']['GR:D:05'];

// Άρειος Πάγος, decision 174/2023, printed pages 5 and 7.
expectGr($results['election']['date'], '2023-06-25', 'Election date');
expectGr($results['source']['authority'], 'Άρειος Πάγος', 'Publishing authority');
expectGr($national['counts'], [
    'registered_voters' => 9895541,
    'voters' => 5273699,
    'valid_votes' => 5215207,
    'invalid_votes' => 32219,
    'blank_votes' => 26273,
], 'National summary');
expectGr($athens['counts'], [
    'registered_voters' => 461126,
    'voters' => 221478,
    'valid_votes' => 219107,
    'invalid_votes' => 1189,
    'blank_votes' => 1182,
], 'Athens A summary');
expectGr($athens['parent'], 'GR', 'District parent');
expectGr($athens['level'], 'electoral_district', 'District level');
expectGr(count($athens['list_votes']), 28, 'Athens A result rows');
expectGr(array_sum($athens['list_votes']), 219107, 'Athens A list subtotal');
expectGr($athens['list_votes']['ΝΕΑ ΔΗΜΟΚΡΑΤΙΑ'], 94811, 'Athens A leading list');
expectGr($athens['list_votes']['ΛΑΪΚΟ ΕΥΡΩΠΑΪΚΟ ΚΟΜΜΑ'], 0, 'Published zero votes');

// National seats in the decision, printed page 66.
expectGr(array_values($national['seats']), [158, 47, 32, 21, 12, 12, 10, 8], 'National seat allocation');
expectGr($national['seats']['ΝΕΑ ΔΗΜΟΚΡΑΤΙΑ'], 158, 'Seats of leading list');

$source = json_decode(file_get_contents(LcepGrParliamentaryResults::SAMPLE), true, 512, JSON_THROW_ON_ERROR);
$source['GR:D:05']['counts']['blank_votes'] = '1.181';
try {
    LcepGrParliamentaryResults::fromJson(json_encode($source, JSON_THROW_ON_ERROR));
    throw new RuntimeException('Accepted an unreconciled district ballot total.');
} catch (UnexpectedValueException $error) {
    expectGr($error->getMessage(), 'Ballot counts do not reconcile.', 'Invalid district ballot total');
}

echo "GR 2023-06-25: national and Athens A summaries, district list votes, national seats OK.\n";
