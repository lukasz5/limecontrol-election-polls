<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/../LimeControlElectionPolls/src/RouteSchedule.php';

function scheduleCheck($condition, $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function lineMatrix(array $coordinates): array
{
    $matrix = [];
    foreach ($coordinates as $from => $x) {
        foreach ($coordinates as $to => $y) {
            $distance = abs($x - $y);
            $matrix[$from][$to] = ['meters'=>1000 * $distance, 'seconds'=>60 * $distance];
        }
    }
    return $matrix;
}

// The library is west of the depot, the flexible pickup is far east of both.
// A stop that was entered before the meeting can be moved after it.
$stops = [['dwell'=>5], ['dwell'=>10], ['time'=>'08:20','dwell'=>30]];
$matrix = lineMatrix([0,15,-5]);
$old = LcEpRouteSchedule::analyze($stops, $matrix);
$new = LcEpRouteSchedule::suggest($stops, $matrix);
scheduleCheck($old['order'] === [0,1,2] && !$old['changed'] && $old['visits'][2]['late'] === 1800, 'original lateness');
scheduleCheck($new['order'] === [0,2,1] && $new['feasible'] && $new['changed'], 'change recovers meeting');
scheduleCheck($new['visits'][1] === ['index'=>2,'arrival'=>29400,'start'=>30000,'departure'=>31800,'wait'=>600,'late'=>0],
    'arrival, waiting, dwell and departure before next leg');
scheduleCheck($new['drive_seconds'] === 1500 && $new['meters'] === 25000 && $new['dwell_seconds'] === 2700 &&
    $new['wait_seconds'] === 600 && $new['finish'] === 33600, 'totals for open route including all visits');
scheduleCheck($new['legs'][0] === ['from'=>0,'to'=>2,'meters'=>5000,'seconds'=>300], 'leg indexes use original order');

// Same location can host two distinct appointments at the same time. Equal plans keep the coordinator's order.
$coincident = [['time'=>'08:00'],['time'=>'08:00'],[]];
$result = LcEpRouteSchedule::suggest($coincident, lineMatrix([0,0,0]));
scheduleCheck($result['order'] === [0,1,2] && $result['feasible'] && $result['drive_seconds'] === 0,'zero-length leg or tie');
$late = LcEpRouteSchedule::suggest([['time'=>'07:30'],['time'=>'08:00']], lineMatrix([0,2]));
scheduleCheck($late['feasible'] === false && $late['visits'][0]['late'] === 1800, 'fixed first stop and already late start');

$sparse = lineMatrix([0,1,2]);
$sparse[0][1] = $sparse[0][2] = null;
$unknown = LcEpRouteSchedule::suggest([[],[],['time'=>'09:30']], $sparse);
scheduleCheck(!$unknown['changed'] && $unknown['feasible'] === null && $unknown['missing_legs'] === 1, 'missing departure leg');
scheduleCheck($unknown['finish'] === null && $unknown['drive_seconds'] === null && $unknown['meters'] === null
    && $unknown['visits'][2]['arrival'] === null && $unknown['legs'][1]['seconds'] === 60, 'partial itinerary and known later leg');
$sparse[0][2] = ['meters'=>900,'seconds'=>100];
$complete = LcEpRouteSchedule::suggest([[],[],[]], $sparse);
scheduleCheck($complete['feasible'] && $complete['order'] === [0,2,1], 'use the known direction of an asymmetric matrix');

$midnight = LcEpRouteSchedule::analyze([['dwell'=>'15'], []], lineMatrix([0,10]), '23:50');
scheduleCheck($midnight['finish'] === 87300, 'keep next-day offset');
$noStops = LcEpRouteSchedule::analyze([], []);
scheduleCheck($noStops['finish'] === null && $noStops['feasible'] === null && $noStops['legs'] === [], 'empty route');
$one = LcEpRouteSchedule::suggest([['dwell'=>10]], []);
scheduleCheck($one['order'] === [0] && $one['finish'] === 29400 && $one['feasible'] && $one['legs'] === [], 'single stop');
$invalid = function ($callback) {
    try { $callback(); } catch (DomainException $e) { return true; }
    return false;
};
scheduleCheck($invalid(static function () { LcEpRouteSchedule::analyze([['time'=>'8:90']], []); }), 'unparseable hour');
scheduleCheck($invalid(static function () { LcEpRouteSchedule::analyze([['dwell'=>-1]], []); }), 'negative dwell');

// On directed matrices independently enumerate all permutations for small cases. A feasible
// visit order must be found whenever any order meets all appointments and all legs exist.
function possibleVisitOrders(array $prefix, array $remaining): Generator
{
    if (!$remaining) {
        yield $prefix;
    }
    foreach ($remaining as $index => $stop) {
        $rest = $remaining;
        unset($rest[$index]);
        yield from possibleVisitOrders(array_merge($prefix, [$stop]), $rest);
    }
}
mt_srand(137);
$feasibleCases = $infeasibleCases = 0;
for ($trial = 0; $trial < 16; ++$trial) {
    $count = 6;
    $visits = $directed = [];
    for ($i = 0; $i < $count; ++$i) {
        $visits[] = ['time'=>($i === 1 || $i === 3) ? '08:' . sprintf('%02d', mt_rand(4, 37)) : '', 'dwell'=>mt_rand(1, 7)];
        for ($j = 0; $j < $count; ++$j) {
            $minutes = mt_rand(0, 11);
            $directed[$i][$j] = mt_rand(0, 5) ? ['seconds'=>$minutes*60,'meters'=>$minutes*700] : null;
        }
    }
    $possible = false;
    foreach (possibleVisitOrders([0], range(1, $count - 1)) as $order) {
        $minutes = 0;
        foreach ($order as $pos => $id) {
            if ($pos > 0) {
                $section = $directed[$order[$pos-1]][$id];
                if ($section === null) { continue 2; }
                $minutes += $section['seconds'] / 60;
            }
            if ($visits[$id]['time'] !== '') {
                $fixed = (int)substr($visits[$id]['time'], 3);
                if ($minutes > $fixed) { continue 2; }
                $minutes = $fixed;
            }
            $minutes += $visits[$id]['dwell'];
        }
        $possible = true;
        break;
    }
    $possible ? ++$feasibleCases : ++$infeasibleCases;
    $plan = LcEpRouteSchedule::suggest($visits, $directed);
    scheduleCheck(($plan['feasible'] === true) === $possible, 'feasibility versus exhaustive search');
}
scheduleCheck($feasibleCases && $infeasibleCases, 'fixtures cover possible and conflicting orders');

$eighty = array_fill(0,80, []);
$eighty[30] = ['time'=>'08:30'];
$long = LcEpRouteSchedule::suggest($eighty,lineMatrix(range(0,79)));
scheduleCheck($long['order'] === range(0,79) && !$long['changed'] && $long['feasible'], 'retain feasible large incumbent');
echo "OK — schedules, hard meetings, waiting, visit durations, sparse directions, exact small-route feasibility and 80 stops\n";
