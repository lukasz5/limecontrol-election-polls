<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// CLI, PHP 8.2+. From the plugin root: php scripts/coverage-2024.php > /tmp/coverage-2024.json
declare(strict_types=1);
require_once __DIR__ . '/../LimeControlElectionPolls/src/ExitEstimate.php';
require_once __DIR__ . '/../LimeControlElectionPolls/src/PkwCatalog.php';

const MASTER_SEED = 'LimeControl-PKW-2024-coverage-v1';
const SCENARIOS = ['census4', 'systematic4', 'differential4', 'systematic2'];

function generator(string $district, int $rep, string $stage): Random\Randomizer
{
    $seed = hash('sha256', MASTER_SEED . '/' . $district . '/' . $rep . '/' . $stage, true);
    return new Random\Randomizer(new Random\Engine\Xoshiro256StarStar($seed));
}

function requireCoverage(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

// Read the per-station vote vectors in bulk. Check every shard and reconcile each option to the
// public district lookup independently of sampling. Preserve genuine zeros and every listed option.
function districtPopulation(array $metadata, array $shard, string $district, array $ballot): array
{
    $codes = array_keys($ballot);
    sort($codes, SORT_STRING);
    $zeros = array_fill_keys($codes, 0);
    $districtCounts = $zeros;
    $stations = [];
    $strata = [];
    foreach (LcepPkwCatalog::districtFrame(2024, $district) as $row) {
        $id = $row['code'];
        $source = $shard[$id];
        requireCoverage($source['districts'] === [$district] && !array_diff_key($source['votes'], $zeros),
            "Unexpected ballot for $id in $district");
        $counts = array_replace($zeros, $source['votes']);
        $voters = [];
        $full = [$zeros, $zeros];
        // A full census is invariant to the split into shifts. Split the ordered counts
        // in alternating positions to avoid a spurious empty shift when a station has >=2 votes.
        $odd = 0;
        foreach ($counts as $code => $n) {
            requireCoverage(is_int($n) && $n >= 0, "Bad vote count in $id");
            $districtCounts[$code] += $n;
            $full[0][$code] = intdiv($n + (1 - $odd), 2);
            $full[1][$code] = $n - $full[0][$code];
            $odd = ($odd + $n) % 2;
            for ($i = 0; $i < $n; ++$i) {
                $voters[] = $code;
            }
        }
        $stations[$id] = ['stratum'=>$row['stratum'], 'voters'=>$voters, 'full'=>$full];
        $strata[$row['stratum']][] = $id;
    }
    $official = LcepPkwCatalog::area(2024, $district);
    $control = array_replace($zeros, array_column($official['committees'], 'votes', 'code'));
    requireCoverage($districtCounts === $control && array_sum($districtCounts) === $official['valid_votes'],
        "Station and published district totals differ for $district");
    requireCoverage($official['valid_votes'] > 0, "Empty district $district");
    $truth = array_map(static fn($n) => 100.0 * $n / $official['valid_votes'], $control);
    $leader = array_search(max($control), $control, true);
    ksort($strata, SORT_STRING);
    foreach ($strata as &$ids) {
        sort($ids, SORT_STRING);
    }
    unset($ids);
    return ['stations'=>$stations, 'strata'=>$strata, 'zeros'=>$zeros, 'truth'=>$truth, 'leader'=>$leader,
        'valid_votes'=>$official['valid_votes'], 'options'=>array_intersect_key($metadata['committees'], $zeros)];
}

function batch(string $id, int $shift, array $votes, int $invited): array
{
    $done = array_sum($votes);
    return ['point'=>$id, 'shift'=>$shift, 'completed'=>$done, 'votes'=>$votes, 'invited'=>$invited,
        'refused'=>$invited - $done, 'missed'=>0, 'invalid'=>0, 'no_ballot'=>0, 'declined'=>0];
}

function runDraw(array $pop, string $district, int $rep): array
{
    $selection = generator($district, $rep, 'stations');
    $arrival = generator($district, $rep, 'arrival');
    $response = generator($district, $rep, 'response');
    $large = $small = ['options'=>$pop['options'], 'strata'=>[], 'points'=>[], 'step'=>5];
    $batches = array_fill_keys(SCENARIOS, []);
    foreach ($pop['strata'] as $stratum => $pool) {
        $N = count($pool);
        $n = min(4, $N);
        $large['strata'][$stratum] = ['total'=>$N, 'sample'=>$n];
        $small['strata'][$stratum] = ['total'=>$N, 'sample'=>min(2, $N)];
        // Uniform SRSWOR; shuffle the resulting keys before taking the nested two-station sample.
        $keys = $selection->shuffleArray($selection->pickArrayKeys($pool, $n));
        foreach ($keys as $order => $key) {
            $id = $pool[$key];
            $station = $pop['stations'][$id];
            $large['points'][$id] = ['stratum'=>$stratum];
            if ($order < 2) {
                $small['points'][$id] = ['stratum'=>$stratum];
            }
            $voters = $arrival->shuffleArray($station['voters']);
            $end = count($voters);
            $mid = intdiv($end, 2);
            foreach ([1,2] as $shift) {
                $full = $station['full'][$shift - 1];
                $batches['census4'][] = batch($id, $shift, $full, array_sum($full));
                $sample = $responded = $pop['zeros'];
                $start = $shift === 1 ? 0 : $mid;
                $stop = $shift === 1 ? $mid : $end;
                $invited = 0;
                for ($i = $start + $arrival->getInt(0, 4); $i < $stop; $i += 5) {
                    $code = $voters[$i];
                    ++$invited;
                    ++$sample[$code];
                    // Deliberate stress scenario. Probabilities are hypothetical, never inferred from votes.
                    if ($response->getInt(1, 100) <= ($code === $pop['leader'] ? 60 : 85)) {
                        ++$responded[$code];
                    }
                }
                $observed = batch($id, $shift, $sample, $invited);
                $batches['systematic4'][] = $observed;
                $batches['differential4'][] = batch($id, $shift, $responded, $invited);
                if ($order < 2) {
                    $batches['systematic2'][] = $observed;
                }
            }
        }
    }
    $census = $large;
    $census['step'] = 1;
    return [
        'census4'=>LcepExitEstimate::calculate($census, $batches['census4']),
        'systematic4'=>LcepExitEstimate::calculate($large, $batches['systematic4']),
        'differential4'=>LcepExitEstimate::calculate($large, $batches['differential4']),
        'systematic2'=>LcepExitEstimate::calculate($small, $batches['systematic2']),
    ];
}

function tally(array &$sum, bool $shown, bool $hit, float $width, float $error): void
{
    ++$sum['planned'];
    if ($shown) {
        ++$sum['issued'];
        $sum['covered'] += (int)$hit;
        $sum['width'] += $width;
        $sum['absolute_error'] += abs($error);
        $sum['error'] += $error;
    }
}

function emptyTally(): array
{
    return ['planned'=>0, 'issued'=>0, 'covered'=>0, 'width'=>0.0, 'absolute_error'=>0.0, 'error'=>0.0];
}

function summaries(array $sum): array
{
    $n = $sum['issued'];
    return ['planned'=>$sum['planned'], 'issued'=>$n, 'unavailable'=>$sum['planned'] - $n, 'covered'=>$sum['covered'],
        'coverage_given_issued_pct'=>$n ? round(100 * $sum['covered'] / $n, 5) : null,
        'covered_and_issued_pct'=>round(100 * $sum['covered'] / $sum['planned'], 5),
        'mean_width_pp'=>$n ? round($sum['width'] / $n, 5) : null,
        'mean_absolute_error_given_issued_pp'=>$n ? round($sum['absolute_error'] / $n, 5) : null,
        'mean_signed_error_given_issued_pp'=>$n ? round($sum['error'] / $n, 5) : null];
}

function coverage(int $reps): array
{
    $meta = LcepPkwCatalog::metadata(2024);
    $data = __DIR__ . '/../LimeControlElectionPolls/data/pkw/' . $meta['revision'];
    $stats = $replicates = $groups = $statusCounts = [];
    foreach (SCENARIOS as $scenario) {
        $groups[$scenario] = [];
        $statusCounts[$scenario] = ['incomplete'=>0, 'suppressed'=>0, 'ready'=>0];
        foreach (['all', 'under_5_pct', 'at_least_5_pct', 'district_leader'] as $group) {
            $stats[$scenario][$group] = emptyTally();
            $replicates[$scenario][$group] = array_fill(0, $reps, [0,0]);
        }
    }
    $province = '';
    $districtRows = [];
    $totalStations = $valid = $totalOptions = $stratumCells = $sample4 = $sample2 = 0;
    foreach ($meta['ballots'] as $id => $ballot) {
        $bucket = substr($id, 2, 2);
        if ($bucket !== $province) {
            $raw = file_get_contents($data . '/' . $bucket . '.json');
            requireCoverage(hash('sha256', $raw) === $meta['shards'][$bucket], "Bad source shard $bucket");
            $shard = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            $province = $bucket;
        }
        $pop = districtPopulation($meta, $shard, $id, $ballot);
        $valid += $pop['valid_votes'];
        $totalStations += count($pop['stations']);
        $stratumCells += count($pop['strata']);
        foreach ($pop['strata'] as $stations) {
            $sample4 += min(4,count($stations));
            $sample2 += min(2,count($stations));
        }
        $totalOptions += count($pop['options']);
        $byDistrict = array_fill_keys(SCENARIOS, emptyTally());
        $reasons = [];
        for ($r = 0; $r < $reps; ++$r) {
            foreach (runDraw($pop, $id, $r) as $scenario => $estimate) {
                ++$statusCounts[$scenario][$estimate['status']];
                requireCoverage(isset($estimate['intervals']), 'Missing production uncertainty API');
                foreach ($pop['truth'] as $option => $truth) {
                    $ci = $estimate['intervals'][$option] ?? null;
                    $shown = $ci !== null;
                    $hit = $shown && $ci['lower'] <= $truth && $truth <= $ci['upper'];
                    $width = $shown ? $ci['upper'] - $ci['lower'] : 0.0;
                    $error = $shown ? $estimate['shares'][$option] - $truth : 0.0;
                    if ($shown) {
                        requireCoverage($ci['lower'] >= 0.0 && $ci['upper'] <= 100.0 && $width >= 0, 'Invalid interval');
                    } else {
                        $reason = $estimate['status'] === 'ready'
                            ? ($estimate['interval_reasons'][$option] ?? ($estimate['interval_note'] ?: 'other')) : $estimate['status'];
                        $reasons[$scenario][$reason] = ($reasons[$scenario][$reason] ?? 0) + 1;
                    }
                    tally($byDistrict[$scenario], $shown, $hit, $width, $error);
                    $classes = ['all', $truth < 5.0 ? 'under_5_pct' : 'at_least_5_pct'];
                    if ($option === $pop['leader']) {
                        $classes[] = 'district_leader';
                    }
                    foreach ($classes as $group) {
                        tally($stats[$scenario][$group], $shown, $hit, $width, $error);
                        $replicates[$scenario][$group][$r][0] += (int)$shown;
                        $replicates[$scenario][$group][$r][1] += (int)$hit;
                    }
                }
            }
        }
        $districtRows[$id] = array_map('summaries', $byDistrict);
        foreach ($reasons as $scenario => $counts) {
            foreach ($counts as $reason => $n) {
                $groups[$scenario][$reason] = ($groups[$scenario][$reason] ?? 0) + $n;
            }
        }
    }
    requireCoverage($valid === $meta['valid_votes'] && $valid === 14417065 && $totalStations === 31456
        && count($districtRows) === 85, 'Country coverage check failed');
    foreach ($stats as $scenario => &$metrics) {
        foreach ($metrics as $group => &$value) {
            // The replicate is the unit for Monte Carlo uncertainty: coverage indicators
            // for options sharing a ballot and sample are correlated. Ratio MCSE = sd(H - p I)/sqrt(R)/mean(I).
            $den = $value['issued'];
            $mc = null;
            if ($den > 0) {
                $p = $value['covered'] / $den;
                $residuals = 0.0;
                foreach ($replicates[$scenario][$group] as [$issued, $hits]) {
                    $residuals += ($hits - $p * $issued) ** 2;
                }
                $mc = 100 * sqrt($residuals / ($reps - 1) / $reps) / ($den / $reps);
            }
            $value = summaries($value) + ['coverage_mcse_pp'=>$mc === null ? null : round($mc, 5)];
        }
        unset($value);
        ksort($groups[$scenario], SORT_STRING);
        $missing = $metrics['all']['unavailable'];
        requireCoverage(array_sum($groups[$scenario]) === $missing, 'Unavailable counts do not reconcile');
    }
    unset($metrics);
    return ['election'=>'2024-04-07, Polish provincial assemblies', 'revision'=>$meta['revision'],
        'source_url'=>$meta['source_url'], 'source_sha256'=>$meta['sha256'], 'official_result'=>$meta['announcement_url'],
        'design'=>['repetitions'=>$reps, 'seed'=>MASTER_SEED, 'rng'=>'PHP Random Xoshiro256StarStar / SHA-256 per district, replication and stage',
        'stage_one'=>'SRSWOR in powiat within district', 'step'=>5, 'response_stress_leader'=>0.60, 'response_stress_others'=>0.85],
        'population'=>['districts'=>count($districtRows), 'option_district_pairs'=>$totalOptions, 'precincts'=>$totalStations,
            'strata_within_districts'=>$stratumCells, 'points_per_country_rep_4'=>$sample4, 'points_per_country_rep_2'=>$sample2,
            'valid_votes'=>$valid], 'display_status_by_district_draw'=>$statusCounts, 'summary'=>$stats,
        'unavailable_option_draws_by_reason'=>$groups, 'per_district'=>$districtRows];
}

$reps = $argv[1] ?? '300';
if (!ctype_digit($reps) || (int)$reps < 2 || (int)$reps > 10000 || $argc > 2) {
    fwrite(STDERR, "Usage: php scripts/coverage-2024.php [replications: 2..10000]\n");
    exit(2);
}
echo json_encode(coverage((int)$reps), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
