<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/../LimeControlElectionPolls/src/ExitDesign.php';
require_once __DIR__ . '/../LimeControlElectionPolls/src/ExitEstimate.php';
require_once __DIR__ . '/../LimeControlElectionPolls/src/ExitSensitivity.php';

function checkStep(bool $condition, string $name): void
{
    if (!$condition) {
        throw new RuntimeException($name);
    }
}

function nearStep(float $actual, float $expected, string $name): void
{
    checkStep(abs($actual - $expected) < 1e-9, "$name: $actual != $expected");
}

function rejectsStep(callable $fn): void
{
    try {
        $fn();
    } catch (DomainException $expected) {
        return;
    }
    throw new RuntimeException('Invalid adaptive design accepted');
}

// Four small stations have inclusion probability 1/4 each, the large one is a certainty.
// Target = (100+400)/2. k_large=3 gives 233.33, versus 300 or 200 at its neighbours.
$frame = ['L'=>['stratum'=>'city', 'size'=>400]];
for ($i=1; $i<=4; ++$i) {
    $frame['S'.$i] = ['stratum'=>'rural', 'size'=>100];
}
$steps = LcepExitStep::allocate($frame, 1, 2);
checkStep($steps === ['L'=>3,'S1'=>1,'S2'=>1,'S3'=>1,'S4'=>1], 'inclusion-weighted calibration and equal-size ties');
checkStep($steps === LcepExitStep::allocate(array_reverse($frame, true), 1, 2), 'input order invariance');
checkStep(count(array_unique(LcepExitStep::allocate($frame, 1, 2, 'size_small'))) === 1
    && LcepExitStep::allocate($frame, 1, 2, 'size_small')['L'] === 2, 'cap at 0.25 times the design-weighted mean size');
$extreme = ['empty'=>['stratum'=>'A','size'=>0], 'small'=>['stratum'=>'A','size'=>1], 'huge'=>['stratum'=>'A','size'=>99999999]];
checkStep(LcepExitStep::allocate($extreme, 1, 1000) === ['empty'=>1,'huge'=>1000,'small'=>1000],
    'nonzero stream at nominal maximum can reach fixed budget only once both positive sizes use max step');
checkStep(array_unique(LcepExitStep::allocate($extreme, 1, 1)) === ['empty'=>1], 'step one includes every person');

$input = [
    'title'=>'Test', 'date'=>'2024-04-07', 'scope'=>'Jeden okręg', 'source'=>'Operat testowy',
    'opening'=>'07:00','change'=>'14:00','closing'=>'21:00', 'options_text'=>"A;A\nB;B",
    'frame_text'=>"H;S;Mały; opis\nH;L;Duży", 'per_stratum'=>2, 'step'=>2, 'seed'=>'seed-v1',
];
$fixed = LcepExitDesign::plan($input);
checkStep($fixed['points']['S']['starts'] === [1=>2, 2=>2] && $fixed['points']['L']['starts'] === [1=>1, 2=>1],
    'fixed designs keep the original seeded starts');
checkStep($fixed['frame']['S']['label'] === 'Mały; opis', 'legacy labels with semicolon');
$sized = $input + ['step_mode'=>'size', 'sizes_text'=>"S;100\nL;300", 'size_source'=>'Rejestr przed losowaniem'];
$plan = LcepExitDesign::plan($sized);
checkStep($plan['points']['S']['step'] === 1 && $plan['points']['L']['step'] === 3, 'frozen proportional steps');
checkStep($plan['frame']['L']['size'] === 300 && $plan['size_source'] === $sized['size_source'], 'frozen size and source');
checkStep(LcepExitDesign::plan(array_replace($sized, ['sizes_text'=>"L;300\nS;100"])) === $plan, 'size import independent of row order');
checkStep($plan['points']['S']['starts'] === [1=>1, 2=>1], 'step one starts from first person');
foreach ($plan['points']['L']['starts'] as $start) {
    checkStep($start >= 1 && $start <= 3, 'local random start range');
}
foreach (['S;100', "S;100\nL;0\nL;15", "S;100\nX;300", "S;0\nL;0", "S;100\nL;-1", "S;0.5\nL;300"] as $bad) {
    rejectsStep(fn() => LcepExitDesign::plan(array_replace($sized, ['sizes_text'=>$bad])));
}
rejectsStep(fn() => LcepExitDesign::plan(array_replace($sized, ['size_source'=>''])));
rejectsStep(fn() => LcepExitDesign::plan(array_replace($sized, ['step_mode'=>'unknown'])));
rejectsStep(fn() => LcepExitStep::forPoint(['step_mode'=>'size','step'=>2], ['stratum'=>'X']));
checkStep(LcepExitStep::forPoint(['step'=>2], ['stratum'=>'X']) === 2, 'legacy stored plan fallback');

$batches = [];
foreach (['S'=>10,'L'=>16] as $point=>$votesA) {
    foreach ([1,2] as $shift) {
        $batches[] = ['point'=>$point, 'shift'=>$shift, 'completed'=>20, 'invited'=>20, 'missed'=>0, 'refused'=>0,
            'declined'=>0, 'interruption'=>'', 'votes'=>['A'=>$votesA, 'B'=>20-$votesA]];
    }
}
$estimate = LcepExitEstimate::calculate($plan, $batches);
nearStep($estimate['shares']['A'], 72.5, '20*1+32*3 votes for A over 160 total');
// Both stations included. Only the two large-station shifts contribute within-shift variance.
// In each, 16 A and 4 B out of 20 participants in a reconstructed stream of 60.
$se = 100 / 160 * sqrt(2 * 60 * (60 - 20) / 20 * (16 * 4 / (20 * 19)));
nearStep($estimate['intervals']['A']['se'], $se, 'local step in both the variance and the population correction');
$protocols = [['point'=>'S', 'valid'=>100, 'votes'=>['A'=>60,'B'=>40]]];
nearStep(LcepExitEstimate::calculate($plan, $batches, $protocols)['shares']['A'], 100 * (60+96)/220, 'only estimated stations expand by step');
$protocols[] = ['point'=>'L', 'valid'=>100,'votes'=>['A'=>36,'B'=>64]];
$comparison = LcepExitEstimate::compareProtocols($plan, $batches, $protocols);
nearStep($comparison['A']['exit'], 72.5, 'matched station contrast uses local person steps');
nearStep($comparison['A']['official'], 48, 'verified protocols use official vote totals');
foreach ($batches as &$b) {
    $b['invited'] += 3;
    $b['refused'] = 3;
}
unset($b);
$withRefusals = LcepExitEstimate::calculate($plan, $batches);
$sensitivity = LcepExitSensitivity::calculate($plan, $batches, $withRefusals);
nearStep($sensitivity['shares']['A'][2], 72.5, 'neutral scenario');
nearStep($sensitivity['shares']['A'][3], 100 * (.725 + (3/23) * (2*.725/(1+.725) - .725)), 'unequal local steps in refusal scenarios');
echo "OK — calibration on full frame, adaptive steps, legacy plans, start positions, weighted estimates, variance, refusals and late poll\n";
