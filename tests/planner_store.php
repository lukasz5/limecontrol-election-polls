<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// php tests/planner_store.php /path/to/limesurvey/vendor/yiisoft/yii/framework/yii.php
if (empty($argv[1]) || !is_file($argv[1])) {
    fwrite(STDERR, "Podaj ścieżkę do yii.php dostarczanego z LimeSurvey.\n");
    exit(2);
}
require $argv[1];
require_once __DIR__ . '/../LimeControlElectionPolls/src/PollStore.php';

function App() { return $GLOBALS['plannerApp']; }
class Permission
{
    public static $survey = [], $global = [];
    public static function model() { return new self(); }
    public function hasSurveyPermission($sid, $area, $action) { return in_array("$sid:$area:$action", self::$survey, true); }
    public function hasGlobalPermission($area, $action) { return in_array("$area:$action", self::$global, true); }
}
function plannerCheck($expected, $actual, $name)
{
    if ($actual !== $expected) {
        throw new RuntimeException($name . ': ' . var_export($actual, true));
    }
}
function plannerReject(callable $action, $expected)
{
    try {
        $action();
    } catch (DomainException $error) {
        plannerCheck(422, $expected, $error->getMessage());
        return;
    } catch (CHttpException $error) {
        plannerCheck($expected, $error->statusCode, $error->getMessage());
        return;
    }
    throw new RuntimeException('Expected ' . $expected);
}
function plannerToken($i) { return str_pad(dechex($i), 32, '0', STR_PAD_LEFT); }

$db = new CDbConnection('sqlite::memory:');
$db->tablePrefix = 'x_';
$db->active = true;
$GLOBALS['plannerApp'] = (object)['db'=>$db, 'user'=>(object)['isGuest'=>false]];
// Start with an active 0.5 database containing a project and a real legacy event payload.
$db->createCommand('CREATE TABLE x_lcep_projects (sid INTEGER PRIMARY KEY, wave2_sid INTEGER NOT NULL, revision INTEGER NOT NULL, settings TEXT NOT NULL)')->execute();
$db->createCommand('CREATE TABLE x_lcep_events (sid INTEGER NOT NULL, request_id VARCHAR(64) NOT NULL, payload TEXT NOT NULL, PRIMARY KEY(sid, request_id))')->execute();
$config = ['title'=>'Dwie fale', 'area'=>'PL', 'sponsor'=>'Prywatna notatka konfiguracji',
    'wave1'=>['start'=>'2026-04-01','end'=>'2026-04-03','sid'=>101,'question'=>'VOTE'],
    'wave2'=>['start'=>'2026-04-07','end'=>'2026-04-10','sid'=>202,'question'=>'VOTE']];
$event = ['start'=>'2026-04-04','end'=>'2026-04-06','title'=>'Debata','source'=>'Kalendarium','area'=>'PL','status'=>'planned'];
foreach ([101=>202,303=>404] as $sid=>$linked) {
    $project = $config;
    $project['wave1']['sid'] = $sid;
    $project['wave2']['sid'] = $linked;
    if ($sid === 303) {
        $project['title'] = 'Projekt lokalny';
    }
    $db->createCommand()->insert(LcEpPollStore::PROJECT, ['sid'=>$sid,'wave2_sid'=>$linked,'revision'=>2,'settings'=>json_encode($project)]);
}
$eid = plannerToken(1);
$db->createCommand()->insert(LcEpPollStore::EVENT, ['sid'=>101,'request_id'=>$eid,'payload'=>json_encode($event)]);
Permission::$survey = ['101:survey:read','202:survey:read'];
Permission::$global = ['lcep_planner:read','lcep_planner:update'];
plannerCheck(false, LcEpPollStore::canRead(101), 'committee has no report or response rights');
plannerCheck(true, LcEpPollStore::canEditPlanner(101), 'committee planning access');
$listed = ['sid'=>101, 'title'=>'Dwie fale', 'area'=>'PL', 'country'=>'PL'];
$other = ['sid'=>303, 'title'=>'Projekt lokalny', 'area'=>'PL', 'country'=>'PL'];
plannerCheck([$listed], LcEpPollStore::plannerProjects(), 'only accessible projects and public picker fields');
plannerReject(fn()=>LcEpPollStore::report(101), 403);
plannerReject(fn()=>LcEpPollStore::addEvent(101, []), 403);
$plan = LcEpPollStore::planner(101);
plannerCheck(false, isset($plan['sponsor']), 'private survey settings stay private');
plannerCheck(['start'=>'2026-04-01','end'=>'2026-04-03'], $plan['wave1'], 'wave dates only');
plannerCheck([$eid, '', null, 'Między falami', 'planned'], array_map(fn($k)=>$plan['events'][0][$k],
    ['id','responsible','actual_cost','wave_label','relation']), 'legacy event and inclusive calendar');
plannerCheck(['planned_cost'=>0,'actual_cost'=>0,'planned_missing'=>1,'actual_missing'=>1,'items'=>1], $plan['budget'], 'legacy budget unknown');
plannerCheck(true, $db->schema->getTable('x_lcep_tasks',true) !== null, 'existing active project upgrades on read');

$eventWrite = $event + ['revision'=>2, 'id'=>$eid, 'request_id'=>plannerToken(2),
    'responsible'=>'Koordynator', 'planned_cost'=>'12,30', 'actual_cost'=>'0'];
LcEpPollStore::saveEvent(101, $eventWrite);
LcEpPollStore::saveEvent(101, $eventWrite);
// Delayed retries of a pre-upgrade event creation do not revert a later edit.
LcEpPollStore::saveEvent(101, $event + ['revision'=>1, 'request_id'=>$eid]);
$tid = plannerToken(3);
$task = ['title'=>'Przygotuj salę','responsible'=>'Anna','due'=>'2026-04-03','status'=>'todo',
    'link'=>'event:' . $eid, 'request_id'=>$tid, 'revision'=>3, 'planned_cost'=>'9.50','actual_cost'=>''];
LcEpPollStore::saveTask(101, $task);
LcEpPollStore::saveTask(101, $task);
$plan = LcEpPollStore::planner(101);
plannerCheck([4, $tid, 'W trakcie fali 1', 2180, 0, 1], [$plan['revision'], $plan['tasks'][0]['id'], $plan['tasks'][0]['wave_label'],
    $plan['budget']['planned_cost'], $plan['budget']['actual_cost'], $plan['budget']['actual_missing']], 'stable ids, exact budget, blank versus zero');
plannerReject(fn()=>LcEpPollStore::saveTask(101, array_replace($task, ['title'=>'Inny tytuł'])), 409);
plannerReject(fn()=>LcEpPollStore::saveTask(101, array_replace($task, ['id'=>$tid,'request_id'=>plannerToken(4)])), 409);
$edit = array_replace($task, ['id'=>$tid,'request_id'=>plannerToken(5),'revision'=>4,'link'=>'wave2','due'=>'2026-04-07',
    'actual_cost'=>'11,55', 'status'=>'done']);
LcEpPollStore::saveTask(101, $edit);
LcEpPollStore::saveTask(101, $task);
LcEpPollStore::saveTask(101, $edit);
$plan = LcEpPollStore::planner(101);
plannerCheck([5,'done','wave2','W trakcie fali 2',1155], [$plan['revision'],$plan['tasks'][0]['status'],$plan['tasks'][0]['link'],
    $plan['tasks'][0]['wave_label'],$plan['budget']['actual_cost']], 'task edits survive old replays');

foreach (['planned_cost'=>'0.001','actual_cost'=>'-0,01','due'=>'2026-02-30','status'=>'unknown','responsible'=>[],
    'link'=>'event:'.plannerToken(900)] as $field=>$value) {
    plannerReject(fn()=>LcEpPollStore::saveTask(101, array_replace($edit, [$field=>$value,'request_id'=>plannerToken(6),'revision'=>5])),422);
}
plannerCheck(5, LcEpPollStore::planner(101)['revision'], 'failed validation rolls back');
Permission::$survey = array_merge(Permission::$survey, ['303:survey:read','404:survey:read']);
plannerReject(fn()=>LcEpPollStore::saveTask(303, array_replace($task,['revision'=>2])),422);
plannerReject(fn()=>LcEpPollStore::saveEvent(303, array_replace($eventWrite,['revision'=>2])),422);
plannerCheck([], LcEpPollStore::planner(303)['tasks'], 'foreign project not modified');
Permission::$global = ['lcep_planner:read'];
plannerCheck([$listed, $other], LcEpPollStore::plannerProjects(), 'both authorized projects appear for committee reader');
plannerReject(fn()=>LcEpPollStore::saveTask(101,$edit),403);
plannerCheck(true, LcEpPollStore::canReadPlanner(101), 'read-only');
Permission::$survey = ['101:survey:read'];
plannerCheck([], LcEpPollStore::plannerProjects(), 'committee lacking second wave cannot discover project');
plannerReject(fn()=>LcEpPollStore::planner(101),403);
Permission::$global = ['lcep_planner:update'];
Permission::$survey[] = '202:survey:read';
plannerCheck([], LcEpPollStore::plannerProjects(), 'committee needs global read permission');
plannerReject(fn()=>LcEpPollStore::saveTask(101,$edit),403);
Permission::$global = [];
Permission::$survey = ['101:responses:read','303:responses:read','404:responses:read'];
plannerCheck([$other], LcEpPollStore::plannerProjects(), 'existing poll reader sees only complete survey pairs');
Permission::$survey = ['101:survey:read','202:survey:read'];
Permission::$global = ['lcep_planner:read','lcep_planner:update'];
App()->user->isGuest = true;
plannerCheck([], LcEpPollStore::plannerProjects(), 'guest cannot discover projects');
plannerReject(fn()=>LcEpPollStore::planner(101),403);
App()->user->isGuest = false;

foreach ([
    ['2026-03-28','2026-03-30','Przed falą 1'],
    ['2026-03-28','2026-04-01','W trakcie fali 1'],
    ['2026-04-03','2026-04-07','W trakcie fal 1 i 2'],
    ['2026-04-04','2026-04-06','Między falami'],
    ['2026-04-10','2026-04-12','W trakcie fali 2'],
    ['2026-04-11','2026-04-13','Po fali 2'],
] as [$start,$end,$label]) {
    plannerCheck($label, LcEpCampaignPlanner::waveLabel($start,$end,$config), 'calendar boundary');
}
$tx = $db->beginTransaction();
LcEpPollStore::onSurveyDeleted(202);
foreach ([LcEpPollStore::EVENT,LcEpPollStore::TASK,LcEpPollStore::OPERATION] as $table) {
    plannerCheck(0, (int)$db->createCommand()->select('COUNT(*)')->from($table)->queryScalar(), 'deletion of planner records');
}
$tx->rollback();
plannerCheck(1155, LcEpPollStore::planner(101)['budget']['actual_cost'], 'nested hook rollback restores planner');
echo "OK — migration 0.5, legacy events, calendar, committee rights, PLN, task links, retries, concurrent edits and transactional removal\n";
