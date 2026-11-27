<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/../LimeControlElectionPolls/src/ExitEstimate.php';

function expectInterval($condition, string $name)
{
    if (!$condition) {
        throw new RuntimeException($name);
    }
}
function nearInterval(float $actual, float $expected, float $tolerance = 0.0000001)
{
    expectInterval(abs($actual - $expected) <= $tolerance, "$actual differs from $expected");
}
function designFixture(array $strata, int $step): array
{
    $plan = ['strata'=>[], 'points'=>[], 'options'=>['A'=>'Lista A', 'B'=>'Lista B'], 'step'=>$step];
    foreach ($strata as $i => [$population, $sample]) {
        $plan['strata'][$i] = ['total'=>$population, 'sample'=>$sample];
        for ($j = 1; $j <= $sample; ++$j) {
            $plan['points']['P' . (1 + count($plan['points']))] = ['stratum'=>$i];
        }
    }
    return $plan;
}
function batchFixture(array $rows): array
{
    $batches = [];
    foreach ($rows as $i => [$a, $b, $invalid, $selected]) {
        $completed = $a + $b + $invalid;
        $batches[] = ['point'=>'P' . (1 + intdiv($i, 2)), 'shift'=>1 + $i % 2,
            'completed'=>$completed, 'invited'=>$selected, 'missed'=>0, 'refused'=>$selected - $completed,
            'declined'=>0, 'interruption'=>'', 'votes'=>['A'=>$a, 'B'=>$b]];
    }
    return $batches;
}

// Reproduced independently with R survey::svyratio + svydesign (PSU and shift-specific SSU strata,
// both finite populations specified, and residual=I(A)-p*I(valid)). t_{3} on the logit scale.
$plan = designFixture([[8,3],[6,2]], 3);
$batches = batchFixture([[4,6,2,16],[7,4,2,17],[9,4,3,17],[3,10,1,20],[6,4,1,12],
    [6,6,2,16],[12,4,2,21],[10,6,3,21],[7,11,2,20],[9,5,1,17]]);
$r = LcepExitEstimate::calculate($plan, $batches);
nearInterval($r['shares']['A'], 54.527367910420);
$a = $r['intervals']['A'];
expectInterval($a['df'] === 3 && $a['status'] === 'estimated', 'first-stage df');
nearInterval($a['se'], 4.560100601534);
nearInterval($a['lower'], 40.042427369231);
nearInterval($a['upper'], 68.284597583534);
nearInterval($r['intervals']['B']['lower'], 100 - $a['upper']);
nearInterval($r['intervals']['B']['upper'], 100 - $a['lower']);

// A certainty PSU with 20 respondents (10 A, 10 B) out of an estimated 40 per shift.
// Total-score variance is 2 * 40 * (40-20) / 20 * (20/19) * .25.
$one = designFixture([[1,1]], 2);
$twoShifts = batchFixture([[10,10,0,20],[10,10,0,20]]);
$i = LcepExitEstimate::calculate($one, $twoShifts)['intervals']['A'];
nearInterval($i['se'], 100 * sqrt(2 * 40 * .25 * 20/19) / 80);
expectInterval($i['df'] === 38 && $i['lower'] < 50 && $i['upper'] > 50, 'within-shift df for certainty PSU');

// The second stage is a census: only the between-PSU component survives.
// Two of four stations, residuals -10 and +10, mean zero, s²=200, denominator=160.
$partial = designFixture([[4,2]], 1);
$four = batchFixture([[5,15,0,20],[5,15,0,20],[15,5,0,20],[15,5,0,20]]);
$i = LcepExitEstimate::calculate($partial, $four)['intervals']['A'];
nearInterval($i['se'], 100 * sqrt(800) / 160);
expectInterval($i['df'] === 1, 'one first-stage degree of freedom');

$census = designFixture([[1,1]], 1);
foreach ([[$twoShifts,50.0], [batchFixture([[20,0,0,20],[20,0,0,20]]),100.0]] as [$complete,$target]) {
    $r = LcepExitEstimate::calculate($census, $complete);
    expectInterval($r['intervals']['A'] === ['lower'=>$target,'upper'=>$target,'se'=>0.0,'df'=>null,'status'=>'census'], 'complete frame');
}
$withBreak = $twoShifts;
$withBreak[0]['interruption'] = 'Przerwa';
$r = LcepExitEstimate::calculate($census, $withBreak);
expectInterval(!$r['intervals'] && isset($r['interval_reasons']['A']), 'recorded interruption excludes census');
$withItemRefusal = batchFixture([[10,10,1,21],[10,10,0,20]]);
$withItemRefusal[0]['declined'] = 1;
$r = LcepExitEstimate::calculate($census, $withItemRefusal);
expectInterval(!$r['intervals'] && isset($r['interval_reasons']['A']), 'item refusal excludes census');

$both = batchFixture([[20,0,0,20],[20,0,0,20]]);
$r = LcepExitEstimate::calculate($one, $both);
expectInterval(!$r['intervals'] && count($r['interval_reasons']) === 2, 'no logit CI at boundaries');
$identical = array_merge($twoShifts, array_map(static function ($b) {
    $b['point'] = 'P2'; return $b;
}, $twoShifts));
$r = LcepExitEstimate::calculate($partial, $identical);
expectInterval(!$r['intervals'] && count($r['interval_reasons']) === 2, 'sample zero variance is not census');
$r = LcepExitEstimate::calculate(designFixture([[2,1]], 1), $twoShifts);
expectInterval($r['shares'] && !$r['intervals'] && $r['interval_note'] !== '', 'single noncertainty PSU');
$r = LcepExitEstimate::calculate($one, batchFixture([[1,0,0,1],[20,20,0,40]]));
expectInterval($r['shares'] && !$r['intervals'] && $r['interval_note'] !== '', 'second-stage variance unavailable');
foreach ([LcepExitEstimate::calculate($one, []),
    LcepExitEstimate::calculate($one, batchFixture([[19,1,0,20],[19,1,0,20]])),
    LcepExitEstimate::calculate($one, $twoShifts, [['point'=>'P1','valid'=>200,'votes'=>['A'=>100,'B'=>100]]])] as $r) {
    expectInterval(!$r['intervals'] && !$r['interval_reasons'] && $r['interval_note'] === '', 'no uncertainty metadata for late, incomplete or suppressed result');
}
echo "OK — Taylor/FPC, R survey reference, pointwise logit-t, census, lone PSU, sparse shifts and privacy\n";
