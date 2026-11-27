<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// php tests/exitpoll.php [LimeSurvey/vendor/yiisoft/yii/framework/yii.php]
require __DIR__ . '/../LimeControlElectionPolls/src/ExitStore.php';

function ensureExit($ok, string $label)
{
    if (!$ok) {
        throw new RuntimeException($label);
    }
}
function rejectExit(callable $action)
{
    try {
        $action();
    } catch (DomainException $e) {
        return;
    }
    throw new RuntimeException('Expected domain error');
}
function nearExit(float $actual, float $expected)
{
    ensureExit(abs($actual - $expected) < 0.0000001, "$actual != $expected");
}
function App()
{
    global $fixture;
    return $fixture;
}
$input = [
    'title'=>'Próba testowa', 'scope'=>'Dwa strumienie z jednej karty, dwa wyjścia w jednym budynku',
    'source'=>'Operat testowy', 'date'=>'2024-04-07', 'opening'=>'07:00', 'change'=>'14:00', 'closing'=>'21:00',
    'options_text'=>"A;Lista A\nB;Lista B", 'frame_text'=>"M;O:146501:1;Komisja 1\nM;O:146501:2;Komisja 2\nW;O:146501:3;Komisja 3",
    'per_stratum'=>'1', 'step'=>'4', 'seed'=>'próba terenowa',
];
$plan = LcepExitDesign::plan($input);
$reversed = implode("\n", array_reverse(explode("\n", $input['frame_text'])));
ensureExit(LcepExitDesign::plan(array_merge($input, ['frame_text'=>$reversed])) === $plan, 'order-independent repeatability');
ensureExit($plan['strata'] === ['M'=>['total'=>2, 'sample'=>1], 'W'=>['total'=>1, 'sample'=>1]], 'strata');
foreach ($plan['points'] as $point) {
    foreach ($point['starts'] as $start) {
        ensureExit($start >= 1 && $start <= 4, 'uniform range');
    }
}
rejectExit(fn() => LcepExitDesign::plan(array_merge($input, ['frame_text'=>"X;P;P\nY;P;P"])));
rejectExit(fn() => LcepExitDesign::plan(array_merge($input, ['frame_text'=>"X;P;P\nY;p;P"])));
rejectExit(fn() => LcepExitDesign::plan(array_merge($input, ['options_text'=>"TAK;TAK\nTAK;NIE"])));
rejectExit(fn() => LcepExitDesign::plan(array_merge($input, ['closing'=>'13:00'])));
rejectExit(fn() => LcepExitDesign::plan(array_merge($input, ['date'=>'2024-04-31'])));
[$city, $village] = array_keys($plan['points']);
$pack = ['point'=>$city, 'shift'=>1, 'batch_id'=>'M-1', 'votes'=>['A'=>10,'B'=>10], 'invited'=>25, 'missed'=>5,
    'refused'=>2, 'invalid'=>1, 'no_ballot'=>1, 'declined'=>1, 'interruption'=>'Przerwa obsady'];
$pack2 = array_merge($pack, ['batch_id'=>'M-2', 'shift'=>2]);
$rural = ['point'=>$village, 'shift'=>1, 'batch_id'=>'W-1', 'votes'=>['A'=>20,'B'=>0], 'invited'=>20, 'missed'=>0,
    'refused'=>0, 'invalid'=>0, 'no_ballot'=>0, 'declined'=>0];
$rural2 = array_merge($rural, ['batch_id'=>'W-2', 'shift'=>2]);
$inputs = [$pack, $pack2, $rural, $rural2];
$batches = array_map(fn($b) => LcepExitDesign::batch($plan, $b), $inputs);
rejectExit(fn() => LcepExitDesign::batch($plan, array_merge($pack, ['invited'=>20])));
rejectExit(fn() => LcepExitDesign::batch($plan, array_merge($pack, ['point'=>'X'])));
rejectExit(fn() => LcepExitDesign::batch($plan, array_merge($pack, ['votes'=>['A'=>10,'B'=>9,'C'=>1]])));
$zero = array_merge($rural, ['invited'=>2, 'refused'=>2, 'votes'=>['A'=>0,'B'=>0]]);
rejectExit(fn() => LcepExitDesign::batch($plan, $zero));
$empty = LcepExitDesign::batch($plan, array_merge($zero, ['interruption'=>'Przerwa terenowa']));
ensureExit(LcepExitEstimate::calculate($plan, [$empty, $batches[3], $batches[1], $batches[0]])['missing_shifts'] === 1, 'empty shift');
ensureExit(LcepExitEstimate::calculate($plan, [])['status'] === 'incomplete', 'missing shifts');
$exit = LcepExitEstimate::calculate($plan, $batches);
$cityWeighted = 2 * 4 * 30 / 23 * 40;
nearExit($exit['shares']['A'], 100 * ($cityWeighted / 2 + 160) / ($cityWeighted + 160));
$protocol = ['point'=>$city, 'reference'=>'Protokół testowy M', 'valid'=>300, 'votes'=>['A'=>120, 'B'=>180]];
rejectExit(fn() => LcepExitDesign::protocol($plan, array_merge($protocol, ['valid'=>301])));
$late = LcepExitEstimate::calculate($plan, $batches, [LcepExitDesign::protocol($plan, $protocol)]);
nearExit($late['shares']['A'], 100 * (2 * 120 + 160) / (2 * 300 + 160));
nearExit($late['estimated_official_share'], 100 * 600 / 760);
ensureExit($late['protocol_count'] === 1 && $late['official_valid'] === 300, 'official coverage');
$matched = LcepExitEstimate::compareProtocols($plan, $batches, [$protocol]);
nearExit($matched['A']['exit'], 50.0);
nearExit($matched['A']['official'], 40.0);
nearExit($matched['A']['difference'], 10.0);
$all = LcepExitEstimate::compareProtocols($plan, $batches, [$protocol,
    ['point'=>$village, 'reference'=>'W', 'valid'=>300, 'votes'=>['A'=>60,'B'=>240]]]);
nearExit($all['A']['exit'], 100 * ($cityWeighted / 4 + 160) / ($cityWeighted / 2 + 160));
nearExit($all['A']['official'], 30.0);
$small = $batches;
foreach ($small as &$record) {
    $record['votes'] = ['A'=>20, 'B'=>1];
}
unset($record);
ensureExit(LcepExitEstimate::calculate($plan, $small)['shares'] === [], 'suppress small nonempty cell');
echo "OK — operat, dobór, korekta odmów, brak realizacji, dwa etapy wag i zastąpienie protokołem\n";

if (empty($argv[1])) {
    exit(0);
}
require $argv[1];
$db = new CDbConnection('sqlite::memory:');
$db->tablePrefix = 't_';
$db->active = true;
$fixture = (object)['db'=>$db, 'securityManager'=>(object)['validationKey'=>'exitpoll-test-key']];
LcepExitStore::install();
LcepExitStore::install();
$sid = 101;
LcepExitStore::create($sid, $input);
ensureExit(LcepExitStore::project($sid)['plan'] === $plan, 'persisted design');
rejectExit(fn() => LcepExitStore::create($sid, $input));
$closure = ['source'=>'Potwierdzenie testowe po głosowaniu', 'confirmation'=>'1'];
rejectExit(fn() => LcepExitStore::freeze($sid, $closure));
rejectExit(fn() => LcepExitStore::protocol($sid, $protocol));
LcepExitStore::batch($sid, $pack, false);
LcepExitStore::batch($sid, $pack, false);
ensureExit(count(LcepExitStore::records($sid)) === 1, 'idempotent pack');
rejectExit(fn() => LcepExitStore::batch($sid, array_merge($pack2, ['batch_id'=>$pack['batch_id']]), true));
$old = LcepExitStore::records($sid)[0];
$correction = array_merge($pack, ['votes'=>['A'=>11,'B'=>9], 'previous'=>$old['fingerprint']]);
rejectExit(fn() => LcepExitStore::batch($sid, $correction, false));
rejectExit(fn() => LcepExitStore::batch($sid, array_merge($correction, ['previous'=>'old']), true));
LcepExitStore::batch($sid, $correction, true);
rejectExit(fn() => LcepExitStore::batch($sid, array_merge($pack, ['previous'=>$old['fingerprint']]), true));
foreach ([$pack2, $rural, $rural2] as $b) {
    LcepExitStore::batch($sid, $b, false);
}
LcepExitStore::create(202, array_merge($input, ['date'=>'2099-04-07']));
foreach ($inputs as $b) {
    LcepExitStore::batch(202, $b, true);
}
rejectExit(fn() => LcepExitStore::freeze(202, $closure));
rejectExit(fn() => LcepExitStore::freeze($sid, array_merge($closure, ['confirmation'=>'0'])));
LcepExitStore::freeze($sid, $closure);
LcepExitStore::freeze($sid, $closure);
$locked = LcepExitStore::records($sid);
LcepExitStore::batch($sid, $correction, false);
rejectExit(fn() => LcepExitStore::batch($sid, $pack, true));
LcepExitStore::protocol($sid, $protocol);
LcepExitStore::protocol($sid, $protocol);
rejectExit(fn() => LcepExitStore::protocol($sid, array_merge($protocol, ['reference'=>'Drugi protokół'])));
ensureExit(LcepExitStore::records($sid) === $locked && count(LcepExitStore::records($sid, true)) === 1, 'immutable independent versions');
$transaction = $db->beginTransaction();
LcepExitStore::onSurveyDeleted($sid);
ensureExit(LcepExitStore::project($sid) === null && !LcepExitStore::records($sid), 'cascade');
$transaction->rollback();
ensureExit(LcepExitStore::records($sid) === $locked, 'outer rollback');
LcepExitStore::onSurveyDeleted($sid);
LcepExitStore::onSurveyDeleted($sid);
ensureExit(!LcepExitStore::records($sid, true) && LcepExitStore::project(202) !== null, 'survey isolation');
echo "OK — Yii/SQLite, izolacja ankiet, ponowienie, numery paczek, korekta, zamknięcie, protokoły i usunięcie\n";
