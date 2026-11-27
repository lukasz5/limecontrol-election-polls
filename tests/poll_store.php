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
    public static $blocked = [];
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
$db->createCommand('CREATE TABLE t_answers(aid integer PRIMARY KEY, qid integer, code text, scale_id integer, sortorder integer)')->execute();
$db->createCommand('CREATE TABLE t_answer_l10ns(aid integer, language text, answer text)')->execute();
$db->createCommand('CREATE TABLE t_question_l10ns(qid integer, language text, question text)')->execute();
foreach ([101, 202, 303] as $sid) {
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
