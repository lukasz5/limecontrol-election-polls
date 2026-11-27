<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/../LimeControlElectionPolls/src/CommitteeAreas.php';

function sameArea($actual, $expected, string $message)
{
    if ($actual !== $expected) {
        throw new RuntimeException($message . ' ' . json_encode($actual, JSON_UNESCAPED_UNICODE));
    }
}

function invalidSelection($scope, $selection)
{
    try {
        LcEpCommitteeAreas::selection($scope, $selection);
    } catch (DomainException $expected) {
        return;
    }
    throw new RuntimeException('Accepted an invalid selection.');
}

$national = LcEpCommitteeAreas::catalog('PL');
sameArea(LcEpCommitteeAreas::year('PL'), 2024, 'Contemporary project uses the latest bundled catalogue.');
sameArea($national['B:146505'], 'Mokotów', 'Warsaw district.');
sameArea(count(array_filter(array_keys($national), static function ($code) {
    return strpos($code, 'G:') === 0;
})), 2477, 'Complete 2024 gmina catalogue.');
sameArea(array_keys(LcEpCommitteeAreas::catalog('P:0264')), ['P:0264', 'G:026401'], 'City with powiat rights and leading zero.');
sameArea(LcEpCommitteeAreas::parent('B:146505'), 'G:146501', 'District belongs to Warsaw municipality.');
sameArea(LcEpCommitteeAreas::contains('P:1465', 'B:146505'), true, 'District belongs to Warsaw city county.');
sameArea(LcEpCommitteeAreas::contains('B:146505', 'G:146501'), false, 'Parent membership is directional.');
sameArea(LcEpCommitteeAreas::contains('PL', 'G:999999'), false, 'Unknown units never match.');
sameArea(LcEpCommitteeAreas::selection('W:22', ['', '']), ['W:22'], 'Empty controls fall back to project.');
$selection = ['P:2204', 'P:2205'];
sameArea(LcEpCommitteeAreas::selection('W:22', $selection), $selection, 'Separate areas keep their display order.');
foreach ([['P:1201'], ['G:999999'], ['D:22:4'], ['P:2204','G:220401'], ['G:220401','P:2204'],
    ['P:2204','P:2204'], [['P:2204']], 'P:2204', ['','','','','']] as $invalid) {
    invalidSelection('W:22', $invalid);
}

function committeeEvent($id, $area, $start, $end, $planned, $actual, $status = 'held')
{
    return ['id'=>$id, 'title'=>'Event ' . $id, 'area'=>$area, 'start'=>$start, 'end'=>$end,
        'status'=>$status, 'planned_cost'=>$planned, 'actual_cost'=>$actual];
}

function committeeTask($id, $link, $due, $planned, $actual)
{
    return ['id'=>$id, 'title'=>'Task ' . $id, 'link'=>$link, 'due'=>$due, 'status'=>'todo',
        'planned_cost'=>$planned, 'actual_cost'=>$actual];
}

$planner = ['area'=>'W:22',
    'wave1'=>['start'=>'2024-03-01','end'=>'2024-03-05'],
    'wave2'=>['start'=>'2024-03-15','end'=>'2024-03-20'],
    'events'=>[
        committeeEvent('e1','G:220401','2024-02-29','2024-03-01',12010,13005),
        committeeEvent('e2','P:2205','2024-03-19','2024-03-21',0,null,'planned'),
        committeeEvent('e3','W:22','2024-03-08','2024-03-08',500,510),
        committeeEvent('e4','P:2211','2024-03-08','2024-03-09',1200,1250),
        committeeEvent('e5','P:2204','2024-02-29','2024-02-29',321,600),
        committeeEvent('e6','P:2205','2024-03-21','2024-03-21',600,601),
        committeeEvent('e7','PL','2024-03-11','2024-03-11',1000,1000),
    ],
    'tasks'=>[
        committeeTask('t1','event:e1','2024-03-12',2500,3501),
        committeeTask('t2','wave2','2024-03-15',0,0),
        committeeTask('t3','project','2024-03-20',200,null),
        committeeTask('t4','event:e3','2024-03-03',50,54),
        committeeTask('t5','event:e1','2024-03-21',300,600),
        committeeTask('t6','event:e5','2024-03-01',301,601),
        committeeTask('t7','event:e4','2024-03-04',701,703),
    ],
];
$activity = LcEpCommitteeAreas::activity($planner, $selection);
$first = $activity['areas']['P:2204'];
sameArea(array_column($first['items'], 'id'), ['e1','t6','t1'], 'An event crossing the boundary and tasks on their own dates.');
sameArea($first['budget'], ['planned_cost'=>14811, 'actual_cost'=>17107, 'planned_missing'=>0, 'actual_missing'=>0,
    'items'=>3], 'A cost is included once in integer grosze.');
sameArea($first['items'][0]['wave_label'], 'W trakcie fali 1', 'Dates spanning wave start.');
sameArea($first['items'][1]['event_title'], 'Event e5', 'Parent title survives when its date is outside.');
sameArea($first['items'][2]['area'], 'G:220401', 'A linked task inherits the event location.');
sameArea($activity['areas']['P:2205']['budget'], ['planned_cost'=>0, 'actual_cost'=>0, 'planned_missing'=>0,
    'actual_missing'=>1, 'items'=>1], 'Known zero differs from a missing cost.');
sameArea(array_column($activity['shared']['items'], 'id'), ['t4','e3','e7','t2','t3'], 'Wide events and unallocated tasks appear once.');
sameArea($activity['shared']['budget'], ['planned_cost'=>1750,'actual_cost'=>1564,'planned_missing'=>0,'actual_missing'=>1,
    'items'=>5], 'Shared total and missing amounts.');
sameArea($activity['outside_count'], 3, 'Only relevant activities outside the window count as excluded.');
$single = LcEpCommitteeAreas::activity($planner, ['P:2204']);
sameArea($single['shared'], $activity['shared'], 'Looking at one powiat does not allocate broader costs to it.');

// The planner accepts retired 2014 and 2018 codes. Preserve their meaning in 0.7 reports.
sameArea(LcEpCommitteeAreas::year('G:320304'), 2018, 'Retired Ostrowice municipality.');
sameArea(LcEpCommitteeAreas::parent('G:320304', 2018), 'P:3203', 'Historical scope belongs to its historical parent.');
sameArea(LcEpCommitteeAreas::parent('G:320304', 2024), null, 'Retired scope is absent in the modern hierarchy.');
sameArea(LcEpCommitteeAreas::year('G:080910'), 2014, 'Retired rural Zielona Góra municipality.');
$old = ['area'=>'PL','wave1'=>$planner['wave1'], 'wave2'=>$planner['wave2'],
    'events'=>[committeeEvent('former','G:320304','2024-03-12','2024-03-12',100,95)], 'tasks'=>[]];
$retired = LcEpCommitteeAreas::activity($old, ['W:32']);
sameArea($retired['areas']['W:32']['items'], [], 'No reassignment of a retired unit to the current boundary.');
sameArea($retired['shared']['items'][0]['historical'], true, 'Historic scope is explicitly identified.');
sameArea($retired['shared']['items'][0]['area_name'], 'gm. Ostrowice', 'Actual historical name.');
sameArea(LcEpCommitteeAreas::activity($old, ['W:22'])['shared']['items'], [], 'Unrelated retired area stays outside.');
$old['area'] = 'G:320304';
$own = LcEpCommitteeAreas::activity($old, []);
sameArea($own['areas']['G:320304']['items'][0]['historical'], false, 'Retired project scope keeps its own catalogue.');

echo "OK — PKW geography, Warsaw, historical scopes, selection, comparison dates, linked costs and undivided common expenses\n";
