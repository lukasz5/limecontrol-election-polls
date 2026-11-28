<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/../LimeControlElectionPolls/src/UsArchive.php';

function expectUs($actual, $expected, string $label): void
{
    if ($actual !== $expected) {
        throw new RuntimeException($label . ': ' . var_export($actual, true));
    }
}

$national = LcepUsArchive::presidential2024('US');
expectUs($national['date'], '2024-11-05', 'Election day');
expectUs($national['result']['popular_total'], 155238302, 'FEC popular total');
expectUs($national['result']['popular']['TRUMP'], 77302580, 'FEC Trump total');
expectUs($national['result']['popular']['HARRIS'], 75017613, 'FEC Harris total');
expectUs(count($national['result']['popular']), 26, 'FEC popular categories');
expectUs($national['result']['electoral_total'], 538, 'Electoral College total');
expectUs($national['result']['electoral'], ['TRUMP' => 312, 'HARRIS' => 226], 'Electoral College result');

$expected = explode(' ', 'AK AL AR AZ CA CO CT DC DE FL GA HI IA ID IL IN KS KY LA MA MD ME MI MN MO MS MT NC ND NE NH NJ NM NV NY OH OK OR PA RI SC SD TN TX UT VA VT WA WI WV WY');
$actual = array_keys($national['states']);
sort($actual);
expectUs($actual, $expected, '50 states and District of Columbia');

foreach (['popular', 'electoral'] as $kind) {
    $summed = array_fill_keys(array_keys($national['result'][$kind]), 0);
    $sumOfTotals = 0;
    foreach ($national['states'] as $code => $name) {
        $area = LcepUsArchive::presidential2024($code)['result'];
        expectUs($area['name'], $name, "$code jurisdiction");
        expectUs(array_sum($area[$kind]), $area[$kind . '_total'], "$code $kind subtotal");
        foreach ($area[$kind] as $candidate => $votes) {
            expectUs(isset($summed[$candidate]) && is_int($votes) && $votes >= 0, true, "$code $kind $candidate");
            $summed[$candidate] += $votes;
        }
        $sumOfTotals += $area[$kind . '_total'];
    }
    expectUs($summed, $national['result'][$kind], "$kind state sums by candidate and category");
    expectUs($sumOfTotals, $national['result'][$kind . '_total'], "$kind state totals");
}

$dc = LcepUsArchive::presidential2024('DC')['result'];
expectUs($dc['name'], 'Dystrykt Kolumbii', 'District of Columbia label');
expectUs($dc['popular_total'], 325869, 'District of Columbia popular total');
expectUs($dc['electoral'], ['TRUMP' => 0, 'HARRIS' => 3], 'District of Columbia electoral votes');
expectUs(LcepUsArchive::presidential2024('ME')['result']['electoral'], ['TRUMP' => 1, 'HARRIS' => 3], 'Maine split');
expectUs(LcepUsArchive::presidential2024('NE')['result']['electoral'], ['TRUMP' => 4, 'HARRIS' => 1], 'Nebraska split');
expectUs(LcepUsArchive::presidential2024('NV')['result']['popular']['NONE OF THESE CANDIDATES'], 19625, 'Nevada separate category');
foreach (['PL', 'XX', 'us', '../ME', ['ME']] as $invalid) {
    expectUs(LcepUsArchive::presidential2024($invalid), null, 'Invalid USA jurisdiction');
}
echo "FEC 2024: 50 states and DC, national and local totals, vote splits, categories and invalid geography OK.\n";
