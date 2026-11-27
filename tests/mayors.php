<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Run with php -d memory_limit=32M tests/mayors.php
require_once __DIR__ . '/../LimeControlElectionPolls/src/MayorCatalog.php';

function mayorCheck($actual, $expected, string $context)
{
    if ($actual !== $expected) {
        throw new RuntimeException($context . ' ' . json_encode([$actual, $expected], JSON_UNESCAPED_UNICODE));
    }
}

// Columns: units, voted, valid, invalid, eligible, actual candidates, single ballots, precinct reports.
// 2014 I uses the municipal KBW XLS series. Its differences from Dz.U. 2014 poz. 1642 are documented.
$expected = [
    2014 => [[2479,2477,14105123,305240,30439334,8029,247,0], [890,890,6339491,79545,16060595,1773,7,0]],
    2018 => [[2478,2477,16344615,189470,30115896,6958,332,26983], [649,649,4616405,33706,9523401,1296,2,8241]],
    2024 => [[2477,2477,14873064,198669,28990776,6729,412,31456], [748,748,5269205,41227,12051596,1489,7,11888]],
];
mayorCheck(LcepMayorCatalog::years(), array_keys($expected), 'years');
foreach ($expected as $year => $both) {
    $meta = LcepMayorCatalog::metadata($year);
    $stats = [1 => array_fill(0, 8, 0), 2 => array_fill(0, 8, 0)];
    $regional = [];
    foreach ($meta['areas'] as $code => $unit) {
        foreach ($unit['rounds'] as $round) {
            $r = LcepMayorCatalog::area($year, $code, $round);
            $hasVote = $r['card_type'] !== 'no_vote';
            $totals = LcepMayorCatalog::totals($year, $code, $round);
            mayorCheck($totals, ['units'=>1, 'voted'=>(int) $hasVote, 'valid_votes'=>$r['valid_votes'],
                'invalid_votes'=>$r['invalid_votes']], "Municipal totals $year/$code/$round");
            foreach (['W:' . $unit['province'], 'P:' . $unit['county']] as $level) {
                $parent = $regional[$level][$round] ?? [0,0,null,null];
                $parent[0]++;
                if ($hasVote) {
                    $parent[1]++;
                    $parent[2] = ($parent[2] ?? 0) + $r['valid_votes'];
                    $parent[3] = ($parent[3] ?? 0) + $r['invalid_votes'];
                }
                $regional[$level][$round] = $parent;
            }
            $stats[$round][0]++;
            if (!$hasVote) {
                mayorCheck([$r['valid_votes'], $r['invalid_votes'], $r['eligible'], $r['options'], $r['precincts']],
                    [null, null, null, [], []], 'No election');
                continue;
            }
            $stats[$round][1]++;
            $stats[$round][2] += $r['valid_votes'];
            $stats[$round][3] += $r['invalid_votes'];
            $stats[$round][4] += $r['eligible'];
            $single = $r['card_type'] === 'yes_no';
            $stats[$round][5] += $single ? 1 : count($r['options']);
            $stats[$round][6] += (int) $single;
            $stats[$round][7] += count($r['precincts']);
            $votes = array_column($r['options'], 'votes');
            mayorCheck(array_sum($votes), $r['valid_votes'], "Valid votes $year/$code/$round");
            if ($single) {
                mayorCheck(array_column($r['options'], 'code'), ['Y','N'], 'Single candidate options');
            } elseif ($year > 2014) {
                $positions = array_column($r['options'], 'ballot_number');
                $ordered = array_unique($positions);
                sort($ordered, SORT_NUMERIC);
                mayorCheck($positions, $ordered, 'Official candidate order');
            }
            if ($year > 2014) {
                $summed = array_fill(0, count($votes), 0);
                foreach ($r['precincts'] as $p) {
                    mayorCheck(array_sum($p['options']), $p['valid_votes'], "Precinct total $year/$code/$round");
                    foreach ($p['options'] as $i => $count) {
                        $summed[$i] += $count;
                    }
                }
                mayorCheck($summed, $votes, "All precincts $year/$code/$round");
            }
        }
    }
    foreach ($regional as $level => $results) {
        foreach ($results as $round => $sum) {
            mayorCheck(array_values(LcepMayorCatalog::totals($year, $level, $round)), $sum, "$year/$level/$round");
        }
    }
    foreach ([1,2] as $round) {
        mayorCheck($stats[$round], $both[$round-1], "$year/$round national");
        mayorCheck(array_values(LcepMayorCatalog::totals($year, 'PL', $round)), array_slice($both[$round-1],0,4), 'National index');
    }
}
$daszyna = LcepMayorCatalog::area(2018, 'G:100402', 2);
mayorCheck(array_column($daszyna['options'], 'votes', 'code'), ['Y'=>740,'N'=>281], 'Daszyna single runoff');
mayorCheck(LcepMayorCatalog::area(2018, 'G:201107', 2), null, 'A rejected sole candidate does not cause a runoff');
mayorCheck(LcepMayorCatalog::area(2024, 'G:146501', 2), null, 'Warsaw had no second round in 2024');
mayorCheck(count(LcepMayorCatalog::area(2024, 'G:146501', 1)['precincts']), 847, 'Warsaw districts kept in the same election');
mayorCheck(LcepMayorCatalog::area(2014, 'G:086201', 1)['card_type'], 'no_vote', 'Zielona Góra');
mayorCheck(LcepMayorCatalog::area(2018, 'G:320304', 1)['card_type'], 'no_vote', 'Ostrowice');
mayorCheck(LcepMayorCatalog::totals(2024, 'G:146501', 2), null, 'Absent runoff');
mayorCheck(LcepMayorCatalog::area(2024, 'G:999999', 1), null, 'Unknown area');
mayorCheck(LcepMayorCatalog::area(2024, '../2024', 1), null, 'Invalid geography');
mayorCheck(LcepMayorCatalog::area(2024, 'G:020101', 3), null, 'Invalid round');
mayorCheck(LcepMayorCatalog::totals(2030, 'PL', 1), null, 'Unsupported year');
echo "WBP 2014/2018/2024: all ballots, rounds, precincts, hierarchical totals and statutory exceptions OK.\n";
