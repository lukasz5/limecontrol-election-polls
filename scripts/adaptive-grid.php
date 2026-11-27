<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Reuses the historical 0.4.0 draws and reporting rules; see docs for the predeclared comparison.
declare(strict_types=1);
require_once __DIR__ . '/design-grid.php';
require_once __DIR__ . '/../LimeControlElectionPolls/src/ExitStep.php';

const BENCHMARKS = ['n4_k10'=>[4,10], 'n4_k5'=>[4,5], 'n8_k5'=>[8,5]];
const ALLOCATIONS = ['fixed','size','size_small'];

function framePlans(int $year, array $pop, array $benchmarks = BENCHMARKS): array
{
    require_once __DIR__ . '/../LimeControlElectionPolls/src/ExitFrameSize.php';
    $sizes = LcepExitFrameSize::forPoints($year, array_keys($pop['voters']));
    $frame = [];
    foreach ($pop['strata'] as $h=>$ids) {
        foreach ($ids as $id) {
            check(isset($sizes[$id]) && is_int($sizes[$id]) && $sizes[$id] >= 0, "No frame size: $year/$id");
            $frame[$id] = ['stratum'=>$h, 'size'=>$sizes[$id]];
        }
    }
    $rules = [];
    foreach ($benchmarks as $benchmark=>[$n, $k]) {
        foreach (ALLOCATIONS as $rule) {
            $steps = $rule === 'fixed' ? array_fill_keys(array_keys($frame), $k)
                : LcepExitStep::allocate($frame, $n, $k, $rule);
            check(count($steps) === count($frame) && !array_diff_key($frame, $steps)
                && min($steps) >= 1 && max($steps) <= 1000, 'Frame steps differ from the sampling frame');
            $rules[$benchmark . '_' . $rule] = ['n'=>$n, 'reference'=>$k, 'mode'=>$rule, 'steps'=>$steps];
        }
    }
    return $rules;
}

function greatestCommonDivisor(int $a, int $b): int
{
    while ($b !== 0) {
        [$a, $b] = [$b, $a % $b];
    }
    return $a;
}

function pairedStreams(array $voters, array $zero, string $id, string $leader, array $steps,
    Random\Randomizer $arrival, Random\Randomizer $start, Random\Randomizer $response, Random\Randomizer $extra): array
{
    $voters = $arrival->shuffleArray($voters);
    $end = count($voters);
    $mid = intdiv($end, 2);
    $propensities = [];
    for ($i = 0; $i < $end; ++$i) {
        $propensities[] = $response->getInt(1, 100);
    }
    sort($steps, SORT_NUMERIC);
    $out = [];
    foreach ([1, 2] as $shift) {
        $lo = $shift === 1 ? 0 : $mid;
        $hi = $shift === 1 ? $mid : $end;
        $phase = $start->getInt(0, 9); // Same first-stage and fixed-step streams as the 0.4.0 grid.
        $extras = [1=>0];
        foreach ($steps as $k) {
            // Uniform integer modulo k: choose a uniform residue modulo gcd(k,10),
            // then a uniform member of that residue class. Identical k gets the same selection.
            $levels = intdiv($k, greatestCommonDivisor($k, 10));
            $extras[$levels] ??= $extra->getInt(0, $levels - 1);
            $offset = ($phase + 10 * $extras[$levels]) % $k;
            $mcar = $mnar = $zero;
            $invited = 0;
            for ($i = $lo + $offset; $i < $hi; $i += $k) {
                ++$invited;
                $code = $voters[$i];
                if ($propensities[$i] <= 80) {
                    ++$mcar[$code];
                }
                if ($propensities[$i] <= ($code === $leader ? 60 : 85)) {
                    ++$mnar[$code];
                }
            }
            foreach (['mcar'=>$mcar, 'mnar'=>$mnar] as $mode=>$votes) {
                $done = array_sum($votes);
                $out[$k][$mode][] = ['point'=>$id, 'shift'=>$shift, 'completed'=>$done, 'votes'=>$votes,
                    'invited'=>$invited, 'refused'=>$invited - $done, 'missed'=>0, 'declined'=>0,
                    'no_ballot'=>0, 'invalid'=>0, 'interruption'=>''];
            }
        }
    }
    return $out;
}

function adaptiveDraw(int $year, string $district, int $rep, array $pop, array $rules, array &$rows): void
{
    $select = rng($year, $district, $rep, 'stations');
    $arrival = rng($year, $district, $rep, 'arrival');
    $start = rng($year, $district, $rep, 'systematic-start');
    $response = rng($year, $district, $rep, 'response');
    $extra = rng($year, $district, $rep, 'adaptive-start-completion');
    $plans = $packs = [];
    foreach ($rules as $key=>$rule) {
        $plans[$key] = ['step'=>$rule['reference'], 'step_mode'=>$rule['mode'], 'options'=>$pop['zero'], 'strata'=>[], 'points'=>[]];
    }
    foreach ($pop['strata'] as $h=>$pool) {
        $N = count($pool);
        // The historical study drew 12 without replacement, then used a random prefix for 4 or 8.
        $keys = $select->shuffleArray($select->pickArrayKeys($pool, min(12, $N)));
        foreach ($rules as $key=>$rule) {
            $plans[$key]['strata'][$h] = ['total'=>$N, 'sample'=>min($rule['n'], $N)];
        }
        foreach ($keys as $index=>$position) {
            $id = $pool[$position];
            $need = [];
            foreach ($rules as $key=>$rule) {
                if ($index < $rule['n']) {
                    $need[$key] = $rule['steps'][$id];
                }
            }
            // Consume arrival/start/response draws even in unused precincts to reproduce historical fixed designs.
            $observed = pairedStreams($pop['voters'][$id], $pop['zero'], $id, $pop['leader'], array_unique($need),
                $arrival, $start, $response, $extra);
            foreach ($need as $key=>$k) {
                $plans[$key]['points'][$id] = ['stratum'=>$h, 'step'=>$k];
                foreach (SCENARIOS as $mode) {
                    foreach ($observed[$k][$mode] as $batch) {
                        $packs[$key][$mode][] = $batch;
                    }
                }
            }
        }
    }
    foreach ($plans as $key=>$plan) {
        foreach (SCENARIOS as $mode) {
            record($rows[$key][$mode], $plan, $packs[$key][$mode], $pop);
        }
    }
}

/** Percent ratio and its zero-mean replicate influence, for paired delta-method Monte Carlo errors. */
function ratioInfluence(array $numerators, array $denominators): array
{
    $den = array_sum($denominators);
    check($den > 0, 'Empty ratio denominator');
    $ratio = array_sum($numerators) / $den;
    $meanDen = $den / count($denominators);
    $influence = [];
    foreach ($numerators as $i=>$num) {
        $influence[] = 100 * ($num - $ratio * $denominators[$i]) / $meanDen;
    }
    return [$ratio * 100, $influence];
}

function pairedError(array $influence): float
{
    $n = count($influence);
    $ss = array_sum(array_map(static fn($x) => $x * $x, $influence));
    return round(sqrt($ss / ($n * ($n - 1))), 6);
}

function contrasts(array $rows, array $benchmarks): array
{
    $out = [];
    foreach (array_keys($benchmarks) as $name) {
        foreach (['size','size_small'] as $rule) {
            foreach (SCENARIOS as $mode) {
                $samples = [];
                foreach (['fixed', $rule] as $arm) {
                    $samples[$arm] = array_column(array_column($rows, $name . '_' . $arm), $mode);
                }
                $cell = [];
                foreach (['available'=>['issued','planned'], 'coverage'=>['covered','issued'], 'joint'=>['covered','planned']] as $metric=>[$a,$b]) {
                    $ratios = [];
                    foreach ($samples as $arm=>$draws) {
                        $group = array_column(array_column($draws, 'groups'), 'all');
                        $ratios[$arm] = ratioInfluence(array_column($group, $a), array_column($group, $b));
                    }
                    [$base, $baseErrors] = $ratios['fixed'];
                    [$adaptive, $adaptiveErrors] = $ratios[$rule];
                    $diff = array_map(static fn($x, $y) => $x - $y, $adaptiveErrors, $baseErrors);
                    $cell[$metric . '_delta_pp'] = round($adaptive - $base, 6);
                    $cell['mcse_' . $metric . '_delta_pp'] = pairedError($diff);
                }
                [$relative, $errors] = ratioInfluence(array_column($samples[$rule], 'completed'), array_column($samples['fixed'], 'completed'));
                $cell['completed_delta_pct'] = round($relative - 100, 6);
                $cell['mcse_completed_delta_pct'] = pairedError($errors);
                $out[$name][$rule][$mode] = $cell;
            }
        }
    }
    return $out;
}

function adaptiveGrid(int $year, int $reps, int $firstRep = 0, array $benchmarks = BENCHMARKS): array
{
    $frameDir = __DIR__ . '/../LimeControlElectionPolls/data/frame-size/';
    $sizeManifest = json_decode(file_get_contents($frameDir . 'manifest.json'), true, 512, JSON_THROW_ON_ERROR)[$year];
    check(hash_file('sha256', $frameDir . $year . '.json') === $sizeManifest['sha256'], 'Historical size source differs before study');
    $meta = LcepPkwCatalog::metadata($year);
    $data = __DIR__ . '/../LimeControlElectionPolls/data/pkw/' . $meta['revision'];
    $init = ['points'=>0,'invited'=>0,'completed'=>0,'report_status'=>['ready'=>0,'incomplete'=>0,'suppressed'=>0],
        'unavailable'=>[], 'groups'=>array_fill_keys(GROUPS, blankTally())];
    $cells = $histograms = [];
    foreach (array_keys($benchmarks) as $bench) {
        foreach (ALLOCATIONS as $rule) {
            $key = $bench . '_' . $rule;
            $cells[$key] = array_fill_keys(SCENARIOS, $init);
            $histograms[$key] = [];
        }
    }
    $rows = array_fill(0, $reps, $cells);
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
        $rules = framePlans($year, $pop, $benchmarks);
        foreach ($rules as $key=>$rule) {
            foreach ($rule['steps'] as $k) {
                $histograms[$key][$k] = ($histograms[$key][$k] ?? 0) + 1;
            }
        }
        ++$districts;
        $totalOptions += count($ballot);
        $totalVotes += $pop['valid'];
        $totalStations += count($pop['voters']);
        $totalStrata += count($pop['strata']);
        for ($rep=0; $rep < $reps; ++$rep) {
            adaptiveDraw($year, $id, $firstRep + $rep, $pop, $rules, $rows[$rep]);
        }
    }
    foreach ($histograms as &$histogram) {
        ksort($histogram, SORT_NUMERIC);
        check(array_sum($histogram) === $totalStations, 'Incorrect recorded step histogram');
    }
    unset($histogram);
    $checks = [2018=>[15433536,26983,937],2024=>[14417065,31456,706]];
    check([$totalVotes,$totalStations,$totalOptions] === $checks[$year] && $districts === 85 && $totalStrata === 382, 'Country controls');
    $results = aggregate($rows, $districts);
    if ($reps === 100 && $firstRep === 0) {
        $previous = json_decode(file_get_contents(__DIR__ . "/design-grid-$year.json"), true, 512, JSON_THROW_ON_ERROR);
        foreach (array_keys($benchmarks) as $bench) {
            check(json_encode($previous['cells'][$bench], JSON_THROW_ON_ERROR) === json_encode($results[$bench . '_fixed'], JSON_THROW_ON_ERROR), "Historical fixed-step control differs for $year/$bench");
        }
    }
    check(hash_file('sha256', $frameDir . $year . '.json') === $sizeManifest['sha256'], 'Historical sizes changed during study');
    return ['year'=>$year, 'population'=>['districts'=>$districts, 'option_district_pairs'=>$totalOptions,
            'valid_votes'=>$totalVotes, 'precincts'=>$totalStations,'strata'=>$totalStrata],
        'vote_source'=>['official'=>$meta['announcement_url'], 'archive'=>$meta['source_url'], 'sha256'=>$meta['sha256'], 'revision'=>$meta['revision']],
        'size_source'=>array_intersect_key($sizeManifest, array_flip(['prior_year','source_prior','source_frame','methods','sha256'])),
        'design'=>['country_reps'=>$reps, 'master_seed'=>MASTER_SEED, 'benchmarks'=>$benchmarks, 'allocations'=>ALLOCATIONS,
            'comparison_unit'=>'ballot option in district', 'response'=>['mcar'=>0.80, 'mnar_leader'=>0.60, 'mnar_other'=>0.85],
            'primary'=>'n4_k10', 'training_year'=>2018, 'validation_year'=>2024, 'near_coverage_pct'=>[94,96], 'cost_tolerance_pct'=>5],
        'precinct_step_histograms'=>$histograms, 'cells'=>$results, 'paired_differences'=>contrasts($rows, $benchmarks)];
}

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    if ($argc !== 3 || !in_array($argv[1], ['2018','2024'], true) || !ctype_digit($argv[2]) || (int)$argv[2] < 2 || (int)$argv[2] > 2000) {
        fwrite(STDERR, "Usage: php scripts/adaptive-grid.php 2018|2024 country-replications (2..2000)\n");
        exit(2);
    }
    echo json_encode(adaptiveGrid((int)$argv[1], (int)$argv[2]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), "\n";
}
