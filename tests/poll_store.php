<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// php tests/poll_store.php /path/to/limesurvey/vendor/yiisoft/yii/framework/yii.php
if (empty($argv[1]) || !is_file($argv[1])) {
    fwrite(STDERR, "Podaj ścieżkę do yii.php dostarczanego z LimeSurvey.\n");
    exit(2);
}
require $argv[1];
require_once __DIR__ . '/../LimeControlElectionPolls/src/PollStore.php';

// SQLite and the same CDbCommand as the installed plugin. Model doubles expose only the mapped fields.
function App()
{
    global $fixture;
    return $fixture;
}
class Permission
{
    public static $blocked = [], $global = [];
    public function hasGlobalPermission($name, $action) { return in_array("$name:$action", self::$global, true); }
    public static function model() { return new self(); }
    public function hasSurveyPermission($sid, $type, $action) { return !in_array("$sid:$type:$action", self::$blocked, true); }
}
class Survey
{
    public $sid;
    public $language = 'pl';
    public static function model() { return new self(); }
    public function findByPk($id) { $this->sid = $id; return $this; }
    public function getIsAnonymized() { return true; }
    public function getIsDateStamp() { return $this->sid === 202; }
    public function getIsActive() { return true; }
}
class Question
{
    public static function model() { return new self(); }
    public function findAllByAttributes($where)
    {
        if (!in_array($where['title'], ['VOTE', 'W'], true)) {
            return [];
        }
        $choice = $where['title'] === 'VOTE';
        return [(object)['qid' => $where['sid'] * 10 + ($choice ? 1 : 2), 'type' => $choice ? 'L' : 'N',
            'other' => 'N', 'encrypted' => 'N']];
    }
}
class Response
{
    public $sid;
    public static function model($sid) { $model = new self(); $model->sid = $sid; return $model; }
    public function tableName() { return 't_resp' . $this->sid; }
    public function getTableSchema() { return App()->db->schema->getTable($this->tableName()); }
}
function createFieldMap($survey, $style, $force, $qid)
{
    return [['fieldname' => $qid % 10 === 1 ? 'choice' : 'weight', 'aid' => '', 'qid' => $qid]];
}
function checkStore($condition, $message)
{
    if (!$condition) { throw new RuntimeException($message); }
}
function httpError($status, $callback)
{
    try { $callback(); } catch (CHttpException $error) {
        checkStore($error->statusCode === $status, 'wrong HTTP status');
        return;
    }
    throw new RuntimeException('Expected HTTP ' . $status);
}

$db = new CDbConnection('sqlite::memory:');
$db->tablePrefix = 't_';
$db->active = true;
$fixture = (object)['db' => $db, 'user' => (object)['isGuest' => false]];
LcEpPollStore::install();
LcEpPollStore::install();
$db->createCommand('CREATE TABLE t_surveys(sid integer PRIMARY KEY)')->execute();
$db->createCommand('CREATE TABLE t_answers(aid integer PRIMARY KEY, qid integer, code text, scale_id integer, sortorder integer)')->execute();
$db->createCommand('CREATE TABLE t_answer_l10ns(aid integer, language text, answer text)')->execute();
$db->createCommand('CREATE TABLE t_question_l10ns(qid integer, language text, question text)')->execute();
foreach ([101, 202, 303] as $sid) {
    $db->createCommand()->insert('{{surveys}}', ['sid'=>$sid]);
    $qid = $sid * 10 + 1;
    $db->createCommand()->insert('{{question_l10ns}}', ['qid' => $qid, 'language' => 'pl', 'question' => 'Na którą listę?']);
    foreach (['A' => 'Lista A', 'B' => 'Lista B', 'DK' => 'Nie wiem'] as $i => $label) {
        $aid = $qid * 100 + ord($i);
        $db->createCommand()->insert('{{answers}}', ['aid' => $aid, 'qid' => $qid, 'code' => $i, 'scale_id' => 0, 'sortorder' => ord($i)]);
        $db->createCommand()->insert('{{answer_l10ns}}', ['aid' => $aid, 'language' => 'pl', 'answer' => $label]);
    }
    $table = 't_resp' . $sid;
    $db->createCommand("CREATE TABLE $table (choice text, weight numeric, submitdate datetime, quota_exit integer)")->execute();
    foreach (['A' => 15, 'B' => 25, 'DK' => 5] as $code => $n) {
        for ($i = 0; $i < $n; $i++) {
            $db->createCommand()->insert($table, ['choice' => $code, 'weight' => $code === 'A' ? 2 : 1,
                'submitdate' => $sid === 202 ? '2024-03-20 23:59:59' : '1980-01-01 00:00:00']);
        }
    }
    $db->createCommand()->insert($table, ['choice' => 'A', 'weight' => 1, 'submitdate' => null]);
    $db->createCommand()->insert($table, ['choice' => 'A', 'weight' => 1, 'quota_exit' => 3, 'submitdate' => '2024-03-20 12:00:00']);
}
$db->createCommand()->insert('t_resp202', ['choice' => 'A', 'weight' => 1, 'submitdate' => '2024-03-21 00:00:00']);
$config = [
    'title' => 'Badanie', 'sponsor' => 'Pracownia', 'method' => 'Panel ochotniczy', 'design' => 'descriptive',
    'area' => 'PL', 'revision' => 0,
    'wave1' => ['sid' => 101, 'question' => 'VOTE', 'weight' => 'W', 'start' => '2024-03-01', 'end' => '2024-03-05'],
    'wave2' => ['sid' => 202, 'question' => 'VOTE', 'weight' => 'W', 'start' => '2024-03-15', 'end' => '2024-03-20'],
];
$saved = LcEpPollStore::save(101, $config);
checkStore($saved['revision'] === 1 && LcEpPollStore::load(101) === $saved, 'save and load');
$event = ['title' => 'Debata', 'start' => '2024-03-09', 'end' => '2024-03-09', 'source' => 'Program',
    'area' => 'PL', 'status' => 'held', 'revision' => 1, 'request_id' => str_repeat('a', 32)];
LcEpPollStore::addEvent(101, $event);
LcEpPollStore::addEvent(101, $event);
httpError(409, function () use ($event) { LcEpPollStore::addEvent(101, array_merge($event, ['title' => 'Inna'])); });
httpError(409, function () use ($config) { LcEpPollStore::save(101, $config); });
$report = LcEpPollStore::report(101);
checkStore(count($report['events']) === 1 && $report['events'][0]['relation'] === 'between', 'retry-safe event and relation');
foreach ($report['waves'] as $wave) {
    checkStore($wave['total'] === 45 && $wave['decided'] === 40, 'incomplete/overquota/out-of-window exclusion');
    $a = array_column($wave['rows'], null, 'code')['A'];
    checkStore(abs($a['percent'] - 100 * 30 / 55) < 1e-8 && $a['raw_percent'] === 37.5 && $a['ci'] === null, 'weighted estimand');
}
$db->createCommand("UPDATE t_resp101 SET weight = 0 WHERE choice = 'B'")->execute();
$invalid = LcEpPollStore::report(101);
checkStore($invalid['waves'][0]['status'] === 'unavailable' && !$invalid['changes'], 'invalid external weights fail closed');
$config['revision'] = 2;
$config['wave2']['sid'] = 303;
Permission::$blocked = ['202:responses:read'];
checkStore(!LcEpPollStore::canRead(101), 'linked survey read permission');
httpError(403, function () { LcEpPollStore::report(101); });
httpError(403, function () use ($config) { LcEpPollStore::save(101, $config); });
Permission::$blocked = ['303:responses:read'];
httpError(403, function () use ($config) { LcEpPollStore::save(101, $config); });
Permission::$blocked = ['101:surveycontent:update'];
checkStore(LcEpPollStore::canRead(101) && !LcEpPollStore::canEdit(101), 'separate read/write permission');
httpError(403, function () use ($event) { LcEpPollStore::addEvent(101, $event); });
Permission::$blocked = [];
$config['wave2']['sid'] = 202;
$config['wave1']['weight'] = '';
$config['wave2']['weight'] = '';
$config['design'] = 'independent_srs';
LcEpPollStore::save(101, $config);
$raw = LcEpPollStore::report(101);
checkStore($raw['waves'][0]['rows'][0]['percent'] === 37.5 && count($raw['waves'][0]['rows'][0]['ci']) === 2, 'native SQL group-by, unweighted');
$db->createCommand("UPDATE t_question_l10ns SET question='Zmienione pytanie' WHERE qid=2021")->execute();
checkStore(LcEpPollStore::report(101)['waves'][1]['status'] === 'unavailable', 'questionnaire drift');
// Survey deletion can run inside LimeSurvey's own transaction; its rollback must restore the project and event.
$outer = $db->beginTransaction();
LcEpPollStore::onSurveyDeleted(202);
checkStore($outer->active && !LcEpPollStore::load(101), 'delete second wave inside outer transaction');
checkStore((int)$db->createCommand()->select('COUNT(*)')->from('{{lcep_events}}')->queryScalar() === 0, 'remove linked event');
$outer->rollback();
checkStore(LcEpPollStore::load(101) !== null && count(LcEpPollStore::report(101)['events']) === 1, 'outer rollback restored both');
LcEpPollStore::onSurveyDeleted(303);
checkStore(LcEpPollStore::load(101) !== null, 'unrelated survey');
LcEpPollStore::onSurveyDeleted(101);
LcEpPollStore::onSurveyDeleted(101);
checkStore(!LcEpPollStore::load(101) && (int)$db->createCommand()->select('COUNT(*)')->from('{{lcep_events}}')->queryScalar() === 0, 'first wave deletion and retry');
echo "OK — zapis, uprawnienia obu fal, ponowienia, wagi, okna dat i usuwanie ankiet na Yii/SQLite\n";

// Run a standalone campaign through the same DB APIs as a native survey-bound project.
$fixture->user->id = 11;
$db->createCommand('CREATE TABLE t_users(uid integer PRIMARY KEY)')->execute();
foreach ([11,12,13] as $uid) {
    $db->createCommand()->insert('{{users}}', ['uid'=>$uid]);
}
$create = ['request_id'=>str_repeat('1',32), 'title'=>'Kampania bez ankiet'];
httpError(403, fn()=>LcEpPollStore::createCampaign($create));
Permission::$global = ['lcep_planner:create'];
$id = LcEpPollStore::createCampaign($create);
$key = -$id;
checkStore($id > 0 && $id === LcEpPollStore::createCampaign($create), 'stable campaign and replay');
httpError(409, fn()=>LcEpPollStore::createCampaign(array_replace($create, ['title'=>'Inna kampania'])));
$plan = LcEpPollStore::planner($key);
checkStore($plan['wave1'] === null && $plan['wave2'] === null && $plan['storage_key'] === $key, 'independent planner');
checkStore(!LcEpPollStore::canRead($key) && !LcEpPollStore::canReadCommittee($key), 'no research reports before waves');
$campaignEvent = $event + ['planned_cost'=>'10,00','actual_cost'=>'11,00'];
LcEpPollStore::saveEvent($key, $campaignEvent);
LcEpPollStore::saveTask($key, ['request_id'=>str_repeat('b',32),'revision'=>2, 'title'=>'Organizacja',
    'responsible'=>'Koordynator', 'due'=>'2024-03-08','status'=>'todo','link'=>'event:'.$event['request_id'],'planned_cost'=>'3,00']);
$plan = LcEpPollStore::planner($key);
checkStore($plan['events'][0]['wave_label'] === '' && $plan['budget']['planned_cost'] === 1300, 'pre-wave budget and calendar');
$fixture->user->id = 12;
checkStore(!LcEpPollStore::plannerProjects() && !LcEpPollStore::canReadPlanner($key), 'generic permissions cannot disclose a campaign');
httpError(403, fn()=>LcEpPollStore::saveEvent($key, $campaignEvent));
$fixture->user->id = 11;
LcEpPollStore::setCampaignMember($id,12,'read',3);
$fixture->user->id = 12;
checkStore(LcEpPollStore::canReadPlanner($key) && !LcEpPollStore::canEditPlanner($key), 'campaign-specific read grant');
httpError(403, fn()=>LcEpPollStore::attachWaves($id,$config));
httpError(403, fn()=>LcEpPollStore::setCampaignMember($id,13,'edit',4));
$fixture->user->id = 11;
LcEpPollStore::setCampaignMember($id,13,'edit',4);
$fixture->user->id = 13;
checkStore(LcEpPollStore::canEditPlanner($key), 'campaign-specific editing');
httpError(403, fn()=>LcEpPollStore::attachWaves($id,$config));
$fixture->user->id = 11;
// Earlier legacy test intentionally changed the ballot text. A rejected link must be side-effect free.
$config['revision'] = 5;
try {
    LcEpPollStore::attachWaves($id,$config);
    throw new RuntimeException('Mismatched questions should fail');
} catch (DomainException $expected) {}
checkStore(LcEpPollStore::planner($key)['revision'] === 5 && LcEpPollStore::load(101) === null, 'atomic invalid link');
$db->createCommand("UPDATE t_question_l10ns SET question='Na którą listę?' WHERE qid=2021")->execute();
foreach (['101:responses:read','101:surveycontent:update','202:responses:read'] as $required) {
    Permission::$blocked = [$required];
    httpError(403, fn()=>LcEpPollStore::attachWaves($id,$config));
}
Permission::$blocked = [];
httpError(409, fn()=>LcEpPollStore::attachWaves($id,array_replace($config,['revision'=>4])));
$saved = LcEpPollStore::attachWaves($id, $config);
checkStore($saved['title'] === $create['title'] && $saved['revision'] === 6 && $saved === LcEpPollStore::attachWaves($id,$config),
    'attach preserves identity and is safe to retry');
$plan = LcEpPollStore::planner(101);
checkStore($plan === LcEpPollStore::planner($key) && $plan['storage_key'] === $key && $plan['events'][0]['relation'] === 'between'
    && $plan['tasks'][0]['link'] === 'event:'.$event['request_id'] && $plan['budget']['planned_cost'] === 1300, 'same calendar after attach');
checkStore(LcEpPollStore::report(101)['events'][0]['title'] === 'Debata', 'linked survey report uses canonical campaign events');
$fixture->user->id = 13;
$config['title'] = $saved['title'];
$config['revision'] = 6;
$config['method'] = 'Zmieniona metodologia';
$updated = LcEpPollStore::save(101, $config);
checkStore($updated['method'] === $config['method'] && $updated['revision'] === 7, 'editor can edit study settings with the same surveys');
$replace = $config;
$replace['revision'] = 7;
$replace['wave2']['sid'] = 303;
foreach ([$key,101] as $address) {
    httpError(403, fn()=>LcEpPollStore::save($address,$replace));
}
checkStore(LcEpPollStore::load(101)['revision'] === 7 && LcEpPollStore::load($key)['wave2']['sid'] === 202,
    'denied swap keeps the link and revision intact through either entry point');
$fixture->user->id = 11;
$ownerSwap = LcEpPollStore::save($key,$replace);
checkStore($ownerSwap['wave2']['sid'] === 303 && LcEpPollStore::load(101) === $ownerSwap, 'owner can change the second wave in place');
LcEpPollStore::onSurveyDeleted(202);
checkStore(LcEpPollStore::load($key) === $ownerSwap, 'deleting the previous survey does not detach the replacement');
$config['revision'] = $ownerSwap['revision'];
LcEpPollStore::save(101, $config);

$fixture->user->id = 99;
checkStore(!LcEpPollStore::canRead(101) && !LcEpPollStore::canReadPlanner(101) && !LcEpPollStore::canReadCommittee(101)
    && !LcEpPollStore::plannerProjects(), 'native survey rights alone do not expose an unrelated managed campaign');
$fixture->user->id = 12;
Permission::$blocked = ['202:responses:read','101:survey:read','202:survey:read'];
checkStore(LcEpPollStore::canReadPlanner($key) && !LcEpPollStore::canReadCommittee($key), 'planner role independent of survey data');
$fixture->user->id = 11;
Permission::$blocked = [];
$otherID = LcEpPollStore::createCampaign(['request_id'=>str_repeat('2',32),'title'=>'Oddzielna kampania']);
httpError(409, fn()=>LcEpPollStore::attachWaves($otherID,array_replace($config,['revision'=>1])));
checkStore(LcEpPollStore::planner(-$otherID)['wave1'] === null, 'occupied first survey does not move or duplicate project');
$waveTask = ['request_id'=>str_repeat('c',32), 'revision'=>LcEpPollStore::planner($key)['revision'],'title'=>'Po badaniu','responsible'=>'Komitet',
    'due'=>'2024-03-21','status'=>'todo','link'=>'wave2'];
LcEpPollStore::saveTask(101,$waveTask);
$db->createCommand('CREATE TABLE t_lcep_routes(sid integer, route_day text, payload text)')->execute();
$db->createCommand()->insert('{{lcep_routes}}',['sid'=>$key,'route_day'=>'2024-03-08','payload'=>'[]']);
LcEpPollStore::onSurveyDeleted(202);
$after = LcEpPollStore::planner($key);
checkStore($after['wave1'] === null && $after['wave2'] === null && $after['budget']['planned_cost'] === 1300 &&
    $after['tasks'][1]['link'] === 'project' && count($after['events']) === 1 && !LcEpPollStore::load(101), 'deletion detaches and preserves work');
checkStore((int)$db->createCommand()->select('COUNT(*)')->from('{{lcep_routes}}')->where('sid=:s',[':s'=>$key])->queryScalar() === 1,
    'detached campaign retains routes');
$config['wave1']['sid'] = 303;
$config['revision'] = $after['revision'];
LcEpPollStore::attachWaves($id,$config);
LcEpPollStore::onSurveyDeleted(303);
checkStore(LcEpPollStore::planner($key)['wave1_sid'] === null && count(LcEpPollStore::planner($key)['tasks']) === 2, 'first survey deletion also preserves work');
LcEpPollStore::setCampaignMember($id,12,'remove',LcEpPollStore::planner($key)['revision']);
$fixture->user->id = 12;
checkStore(!LcEpPollStore::canReadPlanner($key), 'campaign-specific revocation');
echo "OK — samodzielna kampania, role, późniejsze podłączenie obu ankiet, izolacja i zachowanie kalendarza po usunięciu fali\n";

// Restore a real pre-country receipt and JSON as they would exist immediately after a file upgrade.
$fixture->user->id = 11;
$oldProject = ['title'=>'Oddzielna kampania','area'=>'PL','wave1'=>null,'wave2'=>null];
$oldJson = json_encode($oldProject, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
$db->createCommand()->update(LcEpPollStore::PROJECT, ['settings'=>$oldJson], 'sid=:s', [':s'=>-$otherID]);
$db->createCommand()->update(LcEpPollStore::CAMPAIGN, ['digest'=>hash('sha256',$oldJson)], 'id=:i', [':i'=>$otherID]);
$retry = ['request_id'=>str_repeat('2',32), 'title'=>$oldProject['title'], 'country'=>'PL'];
checkStore(LcEpPollStore::planner(-$otherID)['country'] === 'PL' && LcEpPollStore::createCampaign($retry) === $otherID,
    'Pre-country settings and creation receipts retain Polish identity on upgrade');

function rejectsCampaignArea(callable $write)
{
    try {
        $write();
    } catch (DomainException $expected) {
        return;
    }
    throw new RuntimeException('Expected a rejected country or territory.');
}

$deForm = ['title'=>'Schleswig-Holstein', 'country'=>'DE', 'area'=>'DE:Land:01', 'currency'=>'EUR', 'request_id'=>str_repeat('3',32)];
$de = LcEpPollStore::createCampaign($deForm);
checkStore(LcEpPollStore::createCampaign($deForm) === $de, 'Foreign campaign receipt survives a retry');
$us = LcEpPollStore::createCampaign(['title'=>'Kampania ogólnokrajowa','country'=>'US','request_id'=>str_repeat('4',32)]);
checkStore(LcEpPollStore::planner(-$us)['area'] === 'US', 'Omitted scope uses selected country');
checkStore(LcEpPollStore::planner(-$us)['currency'] === 'PLN', 'Replay of a pre-currency US form retains PLN');
checkStore(LcEpCampaignCountries::defaultCurrency('US') === 'USD' && LcEpCampaignCountries::defaultCurrency('BG') === 'EUR', 'Suggested currencies for new campaigns');
httpError(409, fn()=>LcEpPollStore::createCampaign(array_replace($deForm,['currency'=>'CHF'])));
foreach ([['currency'=>'INVALID'], ['currency'=>[]], ['country'=>'XX'], ['country'=>[]], ['area'=>'PL'], ['area'=>'W:22'], ['area'=>'DE:Wahlkreis:9999']] as $invalid) {
    rejectsCampaignArea(fn()=>LcEpPollStore::createCampaign(array_replace($deForm,$invalid)));
}
httpError(409, fn()=>LcEpPollStore::createCampaign(array_replace($deForm,['country'=>'FR', 'area'=>'FR'])));
$directory = array_column(LcEpPollStore::plannerProjects(), null, 'sid');
checkStore($directory[-$de]['country'] === 'DE' && $directory[-$de]['area'] === 'DE:Land:01', 'Directory retains campaign country');
$deEvent = array_replace($event, ['revision'=>1,'country'=>'PL','area'=>'DE:Wahlkreis:001','planned_cost'=>'42,50']);
foreach (['DE:Land:02','PL','P:2204','FR:01'] as $invalid) {
    rejectsCampaignArea(fn()=>LcEpPollStore::saveEvent(-$de,array_replace($deEvent,['area'=>$invalid])));
}
LcEpPollStore::saveEvent(-$de,$deEvent);
LcEpPollStore::saveTask(-$de,['request_id'=>str_repeat('c',32),'revision'=>2,'title'=>'Organizacja','responsible'=>'Ekipa',
    'due'=>'2024-03-09','status'=>'todo','link'=>'event:'.$deEvent['request_id'],'planned_cost'=>'5,00']);
LcEpPollStore::saveEvent(-$de,array_replace($deEvent, ['revision'=>3,'request_id'=>str_repeat('d',32),'area'=>'DE']));
$dePlan = LcEpPollStore::planner(-$de);
checkStore($dePlan['country'] === 'DE' && $dePlan['currency'] === 'EUR' && $dePlan['area'] === 'DE:Land:01' && $dePlan['budget']['planned_cost'] === 9000,
    'Foreign campaign, regional event, national event, linked task and budget');
$deWaves = $config;
$deWaves['revision'] = $dePlan['revision'];
$deWaves['wave1']['sid'] = 101;
$deWaves['wave2']['sid'] = 202;
$deWaves['country'] = 'PL'; // Ignore mutable input. The campaign owns its country.
$geoWaves = $deWaves;
$geoWaves['wave1']['geo'] = 'POWIAT';
rejectsCampaignArea(fn()=>LcEpPollStore::attachWaves($de,$geoWaves));
$linked = LcEpPollStore::attachWaves($de,$deWaves);
checkStore($linked['country'] === 'DE' && $linked['area'] === 'DE:Land:01' && LcEpPollStore::plannerCountry(101) === 'DE',
    'Attaching waves and survey aliases preserve the campaign country');
$deWaves['revision'] = $linked['revision'];
rejectsCampaignArea(fn()=>LcEpPollStore::save(101,array_replace($deWaves,['area'=>'PL'])));
$updated = LcEpPollStore::save(101,array_replace($deWaves,['area'=>'DE:Land:01']));
checkStore($updated['country'] === 'DE' && $updated['currency'] === 'EUR', 'Study editor cannot replace the country using a survey alias');
$report = LcEpPollStore::committeeReport(101, ['DE:Wahlkreis:001']);
$code = 'DE:Wahlkreis:001';
checkStore($report['country'] === 'DE' && $report['currency'] === 'EUR' && isset($report['catalog'][$code]) && !isset($report['catalog']['DE:Land:02'])
    && $report['activity']['areas'][$code]['budget']['planned_cost'] === 4750
    && $report['activity']['shared']['budget']['planned_cost'] === 4250
    && $report['support'][$code]['waves'][0]['status'] === 'unavailable', 'Historical territorial codes scope actual activity without inventing a local poll estimate');
$whole = LcEpPollStore::committeeReport(-$de, null);
checkStore($whole['support']['DE:Land:01']['waves'][0]['status'] === 'ready'
    && count(LcEpPollStore::report(-$de)['events']) === 2, 'Full campaign survey estimates after attachment');
$overlap = LcEpPollStore::committeeReport(-$de, [$code,'DE:Land:01']);
checkStore(isset($overlap['selection_error']) && !$overlap['selected'], 'Overlapping areas cannot be compared as independent domains');
LcEpPollStore::onSurveyDeleted(202);
checkStore(LcEpPollStore::planner(-$de)['currency'] === 'EUR' && LcEpPollStore::planner(-$de)['country'] === 'DE' && LcEpPollStore::planner(-$de)['area'] === 'DE:Land:01',
    'Detaching deleted surveys preserves the foreign geography');
echo "OK — legacy PL replay, official territories, campaign isolation, foreign budgets, study attachment and scoped reports\n";
