<?php
// Run: php -d memory_limit=64M tests/councils.php
require_once __DIR__ . '/../LimeControlElectionPolls/src/CouncilCatalog.php';

function councilCheck($actual, $wanted, $description) {
    if ($actual !== $wanted) {
        throw new RuntimeException($description . ' | ' . json_encode($actual, JSON_UNESCAPED_UNICODE));
    }
}

// The 2018 and 2024 national denominators, mandates and districts come from
// Dz.U. 2018 poz. 2069, 2024 poz. 543. For 2014 see Dz.U. 2014 poz. 1640
// (mandates and districts) and the district denominator column in the KBW workbook.
$benchmarks = [
    2014 => ['gmina' => [13432331, 39536, 38139], 'powiat' => [8631840, 6276, 1332], 'dzielnica' => [599466, 423, 75]],
    2018 => ['gmina' => [15617257, 39524, 33429], 'powiat' => [10584901, 6244, 1329], 'dzielnica' => [877641, 425, 77]],
    2024 => ['gmina' => [14259304, 39416, 33566], 'powiat' => [10068971, 6170, 1319], 'dzielnica' => [768322, 420, 76]],
];
foreach ($benchmarks as $year => $organs) {
    foreach ($organs as $organ => $expected) {
        $national = LcepCouncilCatalog::totals($year, $organ);
        councilCheck([$national['valid_votes'], $national['elected'], $national['districts']], $expected, "$year $organ");
        $provinces = LcepCouncilCatalog::areas($year, $organ);
        $valid = 0;
        $count = 0;
        foreach ($provinces as $province) {
            foreach (LcepCouncilCatalog::areas($year, $organ, $province['code']) as $county) {
                $units = $organ === 'powiat' ? [$county] : LcepCouncilCatalog::areas($year, $organ, $county['code']);
                foreach ($units as $unit) {
                    $count++;
                    foreach (LcepCouncilCatalog::districts($year, $organ, $unit['code']) as $district) {
                        $race = LcepCouncilCatalog::ballot($year, $organ, $unit['code'], (int)$district['code']);
                        $valid += $race['valid_votes'] ?? 0;
                        if ($district['status'] !== 'voted') {
                            councilCheck($race['valid_votes'], null, 'No ballot cast');
                            councilCheck($race['precincts'], [], 'No station assignment without voting');
                            foreach ($race['options'] as $option) {
                                councilCheck([$option['elected'], $option['votes']], [true,null], 'Uncontested mandate');
                            }
                            continue;
                        }
                        if ($year !== 2014) {
                            councilCheck(!empty($race['precincts']), true, 'Every polled district has its own frame');
                            councilCheck(array_sum(array_column($race['precincts'], 'valid_votes')), $race['valid_votes'], 'Protocol denominator');
                        }
                        foreach ($race['precincts'] as $station => $result) {
                            councilCheck((bool)preg_match('/^O:\d{6}:[1-9]\d*$/D', $station), true, 'Historical station code');
                            if ($result['votes'] !== null) {
                                councilCheck(array_keys($result['votes']), array_column($race['options'], 'code'), 'Candidate identity in protocol');
                                councilCheck(array_sum($result['votes']) <= $result['valid_votes'], true, 'Candidate vote count');
                            }
                        }
                    }
                }
            }
        }
        councilCheck([$valid,$count], [$expected[0],$national['units']], 'Territorial rollup');
    }
}

$race = LcepCouncilCatalog::ballot(2018, 'powiat', 'P:0201', 1);
councilCheck([$race['options'][0]['name'], $race['options'][0]['votes'], $race['precincts']['O:020101:1']['votes']['C1']],
    ['GABRYSIAK Tomasz Andrzej', 955, 33], '2018 district-workbook join');
councilCheck(LcepCouncilCatalog::ballot(2018, 'gmina', 'G:160913', 6)['status'], 'vacant', 'No candidate');
councilCheck(LcepCouncilCatalog::ballot(2018, 'gmina', 'G:020102', 4)['status'], 'uncontested', 'Unopposed active candidate');
councilCheck(LcepCouncilCatalog::ballot(2018, 'gmina', 'G:020101', 1)['precincts']['O:020101:1']['votes'], null,
    'Committee-only source cannot provide candidate protocol');
$race = LcepCouncilCatalog::ballot(2024, 'gmina', 'G:200215', 11);
councilCheck([$race['options'][0]['name'], $race['options'][2]['name']], ['WĄDOŁOWSKI Dariusz','WĄDOŁOWSKI Dariusz'], 'Namesakes');
councilCheck($race['precincts']['O:200215:2']['votes'], ['C1'=>2,'C2'=>18,'C3'=>14,'C4'=>8,'C5'=>47], 'Namesakes retain own committees and votes');
councilCheck(count(LcepCouncilCatalog::areas(2024, 'dzielnica', 'P:1465')), 18, 'Warsaw borough councils');
councilCheck(LcepCouncilCatalog::districts(2018, 'powiat', 'P:1465'), [], 'No separate Warsaw county council');
councilCheck(LcepCouncilCatalog::ballot(2024, 'gmina', '../data', 1), null, 'Malformed TERYT');
councilCheck(LcepCouncilCatalog::ballot(2014, 'dzielnica', 'B:146502', 1)['precincts'], [], '2014 district-only coverage');
echo "Councils 2014/2018/2024: historical ballots, mandates, control totals and precinct mappings OK.\n";
