<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// PHP 8.2+. php scripts/design-grid.php 2018 100 > /tmp/grid-2018.json
declare(strict_types=1);
require_once __DIR__ . '/../LimeControlElectionPolls/src/PkwCatalog.php';
require_once __DIR__ . '/../LimeControlElectionPolls/src/ExitEstimate.php';

const GRID_N = [2, 4, 8, 12];
const GRID_K = [1, 2, 5, 10]; // All divide 10, so they can share a uniform phase. Samples for k=2 and 5 overlap without nesting.
const SCENARIOS = ['mcar', 'mnar'];
const GROUPS = ['all', 'under5', 'atleast5', 'leader'];
const MASTER_SEED = 'lcep-sejmiki-grid-2018-validation-2024-v1';

function check(bool $ok, string $description): void
{
    if (!$ok) {
        throw new RuntimeException($description);
    }
}

function rng(int $year, string $district, int $rep, string $stage): Random\Randomizer
{
    $seed = hash('sha256', implode('/', [MASTER_SEED, $year, $district, $rep, $stage]), true);
    return new Random\Randomizer(new Random\Engine\Xoshiro256StarStar($seed));
}

function population(int $year, string $district, array $ballot, array $records): array
{
    $codes = array_keys($ballot);
    sort($codes, SORT_STRING);
    $zero = array_fill_keys($codes, 0);
    $total = $zero;
    $strata = $stationVoters = [];
    foreach (LcepPkwCatalog::districtFrame($year, $district) as $point) {
        $id = $point['code'];
        $r = $records[$id];
        check($r['districts'] === [$district] && !array_diff_key($r['votes'], $zero), "Mismatched station ballot $id");
        $voters = [];
        foreach ($r['votes'] as $option=>$count) {
            check(is_int($count) && $count >= 0, 'Invalid PKW vote count');
            $total[$option] += $count;
            for ($j = 0; $j < $count; ++$j) {
                $voters[] = $option;
            }
        }
        $strata[$point['stratum']][] = $id;
        $stationVoters[$id] = $voters;
    }
    ksort($strata, SORT_STRING);
    foreach ($strata as &$ids) {
        sort($ids, SORT_STRING);
    }
    unset($ids);
    $official = LcepPkwCatalog::area($year, $district);
    $officialTotals = array_replace($zero, array_column($official['committees'], 'votes', 'code'));
    check($total === $officialTotals && array_sum($total) === $official['valid_votes'] && $official['valid_votes'] > 0,
        "PKW district control mismatch: $year $district");
    $truth = array_map(static fn($y) => 100 * $y / $official['valid_votes'], $total);
    $leader = array_search(max($total), $total, true);
    check(count(array_keys($total, max($total), true)) === 1, "Tied leadership: $district");
    return ['zero'=>$zero, 'truth'=>$truth, 'valid'=>$official['valid_votes'], 'leader'=>$leader,
        'strata'=>$strata, 'voters'=>$stationVoters];
}

function blankTally(): array
{
    return ['planned'=>0, 'issued'=>0, 'covered'=>0, 'width'=>0.0, 'error'=>0.0, 'absolute_error'=>0.0];
}

// One finite stream of valid ballots; the two shifts have separate starts and share the same potential
// response for each person across every design. The integer draw gives exactly 80%, 60% or 85% response.
function fieldBatches(array $voters, array $zero, string $id, string $leader, Random\Randomizer $arrival,
                      Random\Randomizer $start, Random\Randomizer $response): array
{
    $voters = $arrival->shuffleArray($voters);
    $end = count($voters);
    $mid = intdiv($end, 2);
    $propensities = [];
    for ($i = 0; $i < $end; ++$i) {
        $propensities[] = $response->getInt(1, 100);
    }
    $out = [];
    foreach ([1, 2] as $shift) {
        $lo = $shift === 1 ? 0 : $mid;
        $hi = $shift === 1 ? $mid : $end;
        $phase = $start->getInt(0, 9);
        foreach (GRID_K as $step) {
            $startAt = $lo + $phase % $step;
            $mcar = $mnar = $zero;
            $invited = 0;
            for ($i = $startAt; $i < $hi; $i += $step) {
                ++$invited;
                $option = $voters[$i];
                $u = $propensities[$i];
                if ($u <= 80) {
                    ++$mcar[$option];
                }
                if ($u <= ($option === $leader ? 60 : 85)) {
                    ++$mnar[$option];
                }
            }
            foreach (['mcar'=>$mcar, 'mnar'=>$mnar] as $mode=>$votes) {
                $done = array_sum($votes);
                $out[$step][$mode][] = ['point'=>$id, 'shift'=>$shift, 'completed'=>$done, 'votes'=>$votes,
                    'invited'=>$invited, 'refused'=>$invited - $done, 'missed'=>0, 'declined'=>0,
                    'no_ballot'=>0, 'invalid'=>0, 'interruption'=>''];
            }
        }
    }
    return $out;
}

function tally(array &$counter, ?array $interval, ?float $share, float $truth): void
{
    ++$counter['planned'];
    if ($interval === null) {
        return;
    }
    check($interval['lower'] >= 0 && $interval['upper'] <= 100 && $interval['upper'] >= $interval['lower']
        && $share !== null, 'Invalid interval');
    ++$counter['issued'];
    $counter['covered'] += (int) ($interval['lower'] <= $truth && $truth <= $interval['upper']);
    $counter['width'] += $interval['upper'] - $interval['lower'];
    $counter['error'] += $share - $truth;
    $counter['absolute_error'] += abs($share - $truth);
}

function record(array &$row, array $plan, array $batches, array $pop): void
{
    $estimate = LcepExitEstimate::calculate($plan, $batches);
    $row['points'] += count($plan['points']);
    $row['invited'] += array_sum(array_column($batches, 'invited'));
    $row['completed'] += array_sum(array_column($batches, 'completed'));
    ++$row['report_status'][$estimate['status']];
    foreach ($pop['truth'] as $option=>$truth) {
        $ci = $estimate['intervals'][$option] ?? null;
        if ($ci === null) {
            $reason = $estimate['status'];
            if ($reason === 'ready') {
                $reason = $estimate['interval_reasons'][$option] ?? $estimate['interval_note'];
                check($reason !== '', 'Unexplained missing interval');
            }
            $row['unavailable'][$reason] = ($row['unavailable'][$reason] ?? 0) + 1;
        }
        $share = $estimate['shares'][$option] ?? null;
        tally($row['groups']['all'], $ci, $share, $truth);
        tally($row['groups'][$truth < 5 ? 'under5' : 'atleast5'], $ci, $share, $truth);
        if ($option === $pop['leader']) {
            tally($row['groups']['leader'], $ci, $share, $truth);
        }
    }
}

function researchDraw(int $year, string $district, int $rep, array $pop, array &$rows): void
{
    $selection = rng($year, $district, $rep, 'stations');
    $arrival = rng($year, $district, $rep, 'arrival');
    $start = rng($year, $district, $rep, 'systematic-start');
    $response = rng($year, $district, $rep, 'response');
    $plans = [];
    foreach (GRID_N as $n) {
        $plans[$n] = ['step'=>1, 'options'=>$pop['zero'], 'strata'=>[], 'points'=>[]];
    }
    $packs = [];
    foreach ($pop['strata'] as $h=>$pool) {
        $N = count($pool);
        $keys = $selection->shuffleArray($selection->pickArrayKeys($pool, min(max(GRID_N), $N)));
        foreach (GRID_N as $n) {
            $plans[$n]['strata'][$h] = ['total'=>$N, 'sample'=>min($N, $n)];
        }
        foreach ($keys as $index=>$key) {
            $id = $pool[$key];
            $observations = fieldBatches($pop['voters'][$id], $pop['zero'], $id, $pop['leader'], $arrival, $start, $response);
            foreach (GRID_N as $n) {
                if ($index >= $n) {
                    continue;
                }
                $plans[$n]['points'][$id] = ['stratum'=>$h];
                foreach ($observations as $k=>$scenarios) {
                    foreach ($scenarios as $mode=>$shifts) {
                        $packs[$n][$k][$mode][] = $shifts[0];
                        $packs[$n][$k][$mode][] = $shifts[1];
                    }
                }
            }
        }
    }
    foreach ($plans as $n=>$plan) {
        foreach (GRID_K as $k) {
            $plan['step'] = $k;
            foreach (SCENARIOS as $mode) {
                record($rows["n{$n}_k{$k}"][$mode], $plan, $packs[$n][$k][$mode], $pop);
            }
        }
    }
}

function aggregate(array $byRep, int $districts): array
{
    $reps = count($byRep);
    $result = [];
    foreach ($byRep[0] as $design=>$modes) {
        foreach ($modes as $mode=>$first) {
            $cell = [];
            $samples = array_column(array_column($byRep, $design), $mode);
            foreach (['points','invited','completed'] as $count) {
                $total = array_sum(array_column($samples, $count));
                $cell['fieldwork']["mean_{$count}_country"] = round($total / $reps, 3);
                $cell['fieldwork']["mean_{$count}_district"] = round($total / ($reps * $districts), 3);
            }
            foreach (['report_status','unavailable'] as $group) {
                $all = [];
                foreach ($samples as $sample) {
                    foreach ($sample[$group] as $key=>$n) {
                        $all[$key] = ($all[$key] ?? 0) + $n;
                    }
                }
                ksort($all);
                $cell[$group] = $all;
            }
            foreach (GROUPS as $group) {
                $counters = array_column(array_column($samples, 'groups'), $group);
                $totals = [];
                foreach (array_keys(blankTally()) as $key) {
                    $totals[$key] = array_sum(array_column($counters, $key));
                }
                $g = array_intersect_key($totals, array_flip(['planned','issued','covered']));
                foreach (['available'=>['issued','planned'], 'coverage'=>['covered','issued'], 'joint'=>['covered','planned']] as $key=>[$a, $b]) {
                    $p = $g[$b] ? $g[$a] / $g[$b] : null;
                    $g[$key . '_pct'] = $p === null ? null : round(100 * $p, 6);
                    $mcse = null;
                    if ($p !== null) {
                        $squares = 0.0;
                        foreach ($counters as $c) {
                            $squares += ($c[$a] - $p * $c[$b]) ** 2;
                        }
                        $mcse = 100 * sqrt($squares / (($reps - 1) * $reps)) / ($g[$b] / $reps);
                    }
                    $g['mcse_' . $key . '_pp'] = $mcse === null ? null : round($mcse, 6);
                }
                foreach (['width'=>'width','bias'=>'error','mae'=>'absolute_error'] as $metric=>$key) {
                    $g["mean_{$metric}_pp"] = $g['issued'] ? round($totals[$key] / $g['issued'], 6) : null;
                }
                $cell['groups'][$group] = $g;
            }
            $all = $cell['groups']['all'];
            check(array_sum($cell['unavailable']) === $all['planned'] - $all['issued'] &&
                array_sum($cell['report_status']) === $districts * $reps, "Count reconciliation failed: $design/$mode");
            $result[$design][$mode] = $cell;
        }
    }
    return $result;
}

function runGrid(int $year, int $reps): array
{
    $meta = LcepPkwCatalog::metadata($year);
    $data = __DIR__ . '/../LimeControlElectionPolls/data/pkw/' . $meta['revision'];
    $init = ['points'=>0, 'invited'=>0, 'completed'=>0, 'report_status'=>['ready'=>0,'incomplete'=>0,'suppressed'=>0],
        'unavailable'=>[], 'groups'=>array_fill_keys(GROUPS, blankTally())];
    $designs = [];
    foreach (GRID_N as $n) {
        foreach (GRID_K as $k) {
            $designs["n{$n}_k{$k}"] = array_fill_keys(SCENARIOS, $init);
        }
    }
    $rows = array_fill(0, $reps, $designs);
    $districts = $totalOptions = $totalVotes = $totalStations = $totalStrata = 0;
    $bucket = '';
    foreach ($meta['ballots'] as $id=>$ballot) {
        if (substr($id, 2, 2) !== $bucket) {
            $bucket = substr($id, 2, 2);
            $raw = file_get_contents($data . '/' . $bucket . '.json');
            check(hash('sha256', $raw) === $meta['shards'][$bucket], "Damaged shard $year/$bucket");
            $records = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        }
        $pop = population($year, $id, $ballot, $records);
        ++$districts;
        $totalOptions += count($ballot);
        $totalVotes += $pop['valid'];
        $totalStations += count($pop['voters']);
        $totalStrata += count($pop['strata']);
        for ($rep = 0; $rep < $reps; ++$rep) {
            researchDraw($year, $id, $rep, $pop, $rows[$rep]);
        }
    }
    $checks = [2018=>[15433536,26983], 2024=>[14417065,31456]];
    check([$totalVotes,$totalStations] === $checks[$year] && $totalVotes === $meta['valid_votes'] && $districts === 85,
        'Official country controls differ');
    return ['year'=>$year, 'population'=>['districts'=>$districts,'option_district_pairs'=>$totalOptions,
        'valid_votes'=>$totalVotes,'precincts'=>$totalStations,'strata'=>$totalStrata],
        'source'=>['revision'=>$meta['revision'], 'official'=>$meta['announcement_url'], 'archive'=>$meta['source_url'], 'sha256'=>$meta['sha256']],
        'design'=>['master_seed'=>MASTER_SEED,'rng'=>'Xoshiro256StarStar, SHA-256 per year / district / country replication / stage',
        'country_reps'=>$reps,'target'=>'valid votes per ballot option and district','strata'=>'powiat within district',
        'n_per_stratum'=>GRID_N,'step'=>GRID_K,'response_mcar'=>0.80,'response_mnar'=>['district_leader'=>0.60,'other'=>0.85],
        'planned_selection'=>'Choose on 2018 MCAR, validate on 2024. Among designs with conditional coverage 94 to 96%, maximize joint issuance and coverage; if none, minimize distance to this band, then maximize joint. Ties: fewer precincts, fewer invitations, smaller n, larger step. Budget subset n<=4 and k>=5.'],
        'cells'=>aggregate($rows, $districts)];
}

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    if ($argc !== 3 || !in_array($argv[1], ['2018','2024'], true) || !ctype_digit($argv[2]) ||
        (int)$argv[2] < 2 || (int)$argv[2] > 2000) {
        fwrite(STDERR, "Usage: php scripts/design-grid.php 2018|2024 country-replications (2..2000)\n");
        exit(2);
    }
    echo json_encode(runGrid((int)$argv[1], (int)$argv[2]),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), "\n";
}
