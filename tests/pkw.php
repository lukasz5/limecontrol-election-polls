<?php
// Run: php tests/pkw.php
require_once __DIR__ . '/../LimeControlElectionPolls/src/PkwCatalog.php';

function expectPkw($actual, $expected, $label)
{
    if ($actual !== $expected) {
        throw new RuntimeException($label . ': ' . var_export($actual, true));
    }
}

$expected = [
    2018 => ['PL' => 15433536, 'W:22' => 922566, 'P:2204' => 43134, 'G:220401' => 11694,
        'O:220401:1' => 731, 'D:22:4' => 174374, 'G:146501' => 872139],
    2024 => ['PL' => 14417065, 'W:22' => 854823, 'P:2204' => 45247, 'G:220401' => 10857,
        'O:220401:1' => 1009, 'D:22:4' => 174233, 'G:146501' => 768082],
];
expectPkw(LcepPkwCatalog::years(), [2018, 2024], 'Elections');
foreach ($expected as $year => $codes) {
    foreach ($codes as $code => $valid) {
        $area = LcepPkwCatalog::area($year, $code);
        expectPkw($area['valid_votes'], $valid, "$year $code valid votes");
        expectPkw(array_sum(array_column($area['committees'], 'votes')), $valid, 'Lists sum to valid votes');
        if ($area['children']) {
            $sum = 0;
            foreach ($area['children'] as $child) {
                $part = LcepPkwCatalog::area($year, $child['code']);
                expectPkw($part['parent'], $code, 'Geographic parent');
                $sum += $part['valid_votes'];
            }
            expectPkw($sum, $valid, "$year $code children");
        }
    }
    $area = LcepPkwCatalog::area($year, 'PL');
    expectPkw(count($area['committees']), 28, 'Committee identities');
    expectPkw(count($area['children']), 16, 'Polish provinces');
    expectPkw(count(LcepPkwCatalog::area($year, 'G:146501')['children']), 18, 'Warsaw districts');
    expectPkw(LcepPkwCatalog::area($year, 'B:146505')['level'], 'dzielnica', 'Warsaw district');
    expectPkw(LcepPkwCatalog::area($year, 'G:220401')['districts'][0]['code'], 'D:22:4', 'Electoral district');
    expectPkw(LcepPkwCatalog::area($year, 'G:026401')['parent'], 'P:0264', 'Leading zero in city code');
    expectPkw(LcepPkwCatalog::area($year, 'W:99'), null, 'Unknown province');
    expectPkw(LcepPkwCatalog::area($year, '../docs'), null, 'Invalid geography');
}
$national = LcepPkwCatalog::area(2024, 'PL');
$byName = array_column($national['committees'], 'votes', 'name');
expectPkw($byName['KWW RUCH OBRONY POLSKI (śląskie)'], 14330, 'Distinct Śląskie committee');
expectPkw($byName['KWW RUCH OBRONY POLSKI (podkarpackie)'], 22953, 'Distinct Podkarpackie committee');
expectPkw($byName['KW PRAWO I SPRAWIEDLIWOŚĆ'], 4941092, '2024 list total');
expectPkw(LcepPkwCatalog::metadata(2024)['verified_candidate_subtotals'], 701, 'Candidate concordance');
expectPkw(count(LcepPkwCatalog::metadata(2024)['incomplete_reference_rows']), 17, 'Known comparison rows');
expectPkw(LcepPkwCatalog::area(2014, 'PL'), null, 'Unsupported election');
echo "PKW 2018/2024: totals, navigation, district ballots, Warsaw, distinct committee identities OK.\n";
