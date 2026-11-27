<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/../LimeControlElectionPolls/src/ExitEstimate.php';
require_once __DIR__ . '/../LimeControlElectionPolls/src/ExitSensitivity.php';

function checkSensitivity(bool $expression, string $message): void
{
    if (!$expression) {
        throw new RuntimeException($message);
    }
}

function nearSensitivity(float $actual, float $expected): bool
{
    return abs($actual - $expected) < 1e-10;
}

function analyzeSensitivity(array $plan, array $batches): array
{
    return LcepExitSensitivity::calculate($plan, $batches, LcepExitEstimate::calculate($plan, $batches));
}

function makeSensitivityBatch(string $point, int $shift, array $votes, int $refusals, int $missed): array
{
    $done = array_sum($votes) + 4 + 2 + 4;
    return ['point' => $point, 'shift' => $shift, 'votes' => $votes, 'completed' => $done,
        'invited' => $done + $refusals, 'refused' => $refusals, 'missed' => $missed,
        'invalid' => 4, 'no_ballot' => 2, 'declined' => 4];
}

$plan = ['options' => ['A'=>'A', 'B'=>'B'], 'step' => 3, 'strata' => [
    'X' => ['total'=>4,'sample'=>2], 'Y'=>['total'=>2,'sample'=>2],
], 'points' => ['P1'=>['stratum'=>'X'], 'P2'=>['stratum'=>'X'], 'P3'=>['stratum'=>'Y'], 'P4'=>['stratum'=>'Y']]];
$batches = [];
foreach ($plan['points'] as $point => $detail) {
    $x = $detail['stratum'] === 'X';
    $batches[] = makeSensitivityBatch($point, 1, $x ? ['A'=>10,'B'=>20] : ['A'=>25,'B'=>15], $x ? 20 : 25, 0);
    $batches[] = makeSensitivityBatch($point, 2, $x ? ['A'=>20,'B'=>10] : ['A'=>4,'B'=>36], 0, $x ? 8 : 10);
}
$exit = LcepExitEstimate::calculate($plan, $batches);
$s = LcepExitSensitivity::calculate($plan, $batches, $exit);
checkSensitivity($s['status'] === 'ready', 'full scenario for mixed shifts');
// Direct tally by design: valid X=972,Y=648; A X=468,Y=253.8. Unit refusals valid X=180,Y=120; A X=60,Y=75.
checkSensitivity(nearSensitivity($s['refusal_share_percent'], 100 * 300 / 1620), 'valid fraction attributed to unit refusals');
checkSensitivity(nearSensitivity($exit['shares']['A'], 100 * 721.8 / 1620), 'benchmark share');
$priorA = 721.8 - 135;
foreach (LcepExitSensitivity::ODDS_MULTIPLIERS as $index => $odds) {
    $expected = 100 * ($priorA + 300 * ($odds * 135 / ($odds * 135 + 165))) / 1620;
    checkSensitivity(nearSensitivity($s['shares']['A'][$index], $expected), 'sensitivity weighting and mixture');
    checkSensitivity(nearSensitivity($s['shares']['A'][$index] + $s['shares']['B'][4-$index], 100), 'reciprocal odds symmetry');
}
checkSensitivity($s['shares']['A'][2] === $exit['shares']['A'], 'neutral must match the reported share exactly');

$noRefusals = $batches;
foreach ($noRefusals as &$b) {
    $b['invited'] -= $b['refused'];
    $b['refused'] = 0;
}
unset($b);
checkSensitivity(analyzeSensitivity($plan, $noRefusals) === ['status'=>'no_refusals'], 'item nonresponse and misses are not interview refusals');
$rare = $noRefusals;
for ($i=0; $i<4; $i++) {
    ++$rare[$i]['refused'];
    ++$rare[$i]['invited'];
}
checkSensitivity(analyzeSensitivity($plan, $rare) === ['status'=>'protected'], 'four unit refusals hidden');
$isolated = $noRefusals;
$isolated[0]['refused'] = 12;
$isolated[0]['invited'] += 12;
checkSensitivity(analyzeSensitivity($plan, $isolated) === ['status'=>'protected'], 'contrast can isolate one point');
$smallCell = $batches;
foreach ($smallCell as &$b) {
    if ($b['shift'] === 1) {
        $b['votes']['B'] += $b['votes']['A'] - 1;
        $b['votes']['A'] = 1;
    }
}
unset($b);
checkSensitivity(analyzeSensitivity($plan, $smallCell) === ['status'=>'protected'], 'small complementary category suppressed even though full report is visible');

$sameFraction = [];
foreach ($plan['points'] as $point=>$detail) {
    foreach ([1,2] as $shift) {
        $sameFraction[] = makeSensitivityBatch($point, $shift, ['A'=>10, 'B'=>20], 10, 0);
    }
}
$same = analyzeSensitivity($plan, $sameFraction);
checkSensitivity($same['status'] === 'ready' && nearSensitivity($same['refusal_share_percent'], 20), 'constant fraction is safe');
$threePlan = $plan;
$threePlan['options']['C'] = 'C';
$three = $sameFraction;
foreach ($three as &$b) {
    $b['votes']['B'] -= 10;
    $b['votes']['C'] = 10;
}
unset($b);
$threeResult = analyzeSensitivity($threePlan, $three);
checkSensitivity($threeResult['status'] === 'ready'
    && nearSensitivity(array_sum(array_column($threeResult['shares'], 2)), 100)
    && array_sum(array_column($threeResult['shares'], 4)) > 100, 'each row is a separate binary contrast');
$noKnownValid = $noRefusals;
$noKnownValid[0] = makeSensitivityBatch('P1', 1, ['A'=>0,'B'=>0], 20, 0);
checkSensitivity(analyzeSensitivity($plan, $noKnownValid) === ['status'=>'no_valid_refusals'], 'refusals in shifts without valid choices');

$onlyOneSupported = $noKnownValid;
++$onlyOneSupported[1]['invited'];
++$onlyOneSupported[1]['refused'];
checkSensitivity(analyzeSensitivity($plan, $onlyOneSupported) === ['status'=>'protected'], 'small refusal count in shifts with donors');
$missing = $batches;
array_pop($missing);
checkSensitivity(analyzeSensitivity($plan, $missing) === ['status'=>'unavailable'], 'incomplete frozen exit poll');
$late = LcepExitEstimate::calculate($plan, $batches, [['point'=>'P2','valid'=>300,'votes'=>['A'=>200,'B'=>100]]]);
checkSensitivity(LcepExitSensitivity::calculate($plan, $batches, $late) === ['status'=>'unavailable'], 'late poll never used');
$suppressed = $noRefusals;
$suppressed[0]['votes']['C'] = 1;
$suppressed[0]['votes']['A']--;
$plan['options']['C'] = 'C';
checkSensitivity(analyzeSensitivity($plan, $suppressed) === ['status'=>'unavailable'], 'no side-channel for suppressed ballot');
echo "OK — odmowy udziału, osobne przyczyny braków, wariant neutralny, nierówne wagi, pięć scenariuszy i ochrona przed różnicowaniem\n";
