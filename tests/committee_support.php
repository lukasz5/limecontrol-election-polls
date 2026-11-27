<?php
// SPDX-License-Identifier: GPL-2.0-or-later
if (!isset($argv[1]) || !is_file($argv[1])) {
    fwrite(STDERR, "Podaj ścieżkę do yii.php z LimeSurvey.\n");
    exit(2);
}
require $argv[1];
require_once __DIR__ . '/../LimeControlElectionPolls/src/CommitteeSupport.php';

function App() { return $GLOBALS['fixture']; }
class Survey
{
    public $sid;
    public $language = 'pl';
    public static function model() { return new self(); }
    public function findByPk($sid) { $this->sid = $sid; return $this; }
    public function getIsAnonymized() { return true; }
    public function getIsActive() { return true; }
    public function getIsDateStamp() { return $this->sid === 2; }
}
class Question
{
    public static $encrypted = false;
    public static function model() { return new self(); }
    public function findAllByAttributes($query) {
        $type = ['VOTE'=>[1,'L'], 'AREA'=>[2,'!'], 'WEIGHT'=>[3,'N']][$query['title']] ?? null;
        if (!$type) { return []; }
        return [(object)['qid'=>$query['sid']*10 + $type[0], 'type'=>$type[1], 'other'=>'N',
            'encrypted'=>self::$encrypted && $query['title'] === 'AREA' ? 'Y' : 'N']];
    }
}
class Response
{
    public $sid;
    public static function model($sid) { $r = new self(); $r->sid = $sid; return $r; }
    public function tableName() { return 'responses' . $this->sid; }
    public function getTableSchema() { return App()->db->schema->getTable($this->tableName()); }
    public static function decryptSingle($text) { return substr($text, 0, 1) === '#' ? substr($text, 1) : ''; }
}
function createFieldMap($survey, $kind, $force, $qid) {
    return [['fieldname'=>[1=>'vote',2=>'territory',3=>'weight'][$qid % 10], 'aid'=>'', 'qid'=>$qid]];
}
function check($ok, $message) {
    if (!$ok) { throw new RuntimeException($message); }
}
function fails($callable) {
    try { $callable(); } catch (DomainException $expected) { return; }
    throw new RuntimeException('Expected rejected geography');
}
function share($area, $wave, $code) { return array_column($area['waves'][$wave]['rows'], 'percent', 'code')[$code]; }
function interview($sid, $area, $vote, $times, $when = null, $quota = 0) {
    for ($i = 0; $i < $times; ++$i) {
        App()->db->createCommand()->insert('responses' . $sid, ['submitdate'=>($when ?? ($sid === 1 ? '1980-01-01' : '2024-03-13')) . ' 00:00:00',
            'quota_exit'=>$quota, 'territory'=>$area, 'vote'=>$vote, 'weight'=>$vote === 'A' ? 2 : 1]);
    }
}
function project($geo = 'AREA', $weighted = false) {
    $p = ['area'=>'W:22','design'=>$weighted ? 'descriptive' : 'independent_srs'];
    foreach ([1,2] as $sid) {
        $wave = ['sid'=>$sid, 'start'=>$sid === 1 ? '2024-03-01' : '2024-03-12', 'end'=>$sid === 1 ? '2024-03-05' : '2024-03-17',
            'question'=>'VOTE', 'weight'=>$weighted ? 'WEIGHT' : '', 'geo'=>$geo];
        $survey = new LcEpPollSurvey($wave);
        $p['wave' . $sid] = $wave;
        $p['signature'] = $survey->signature();
        $p['geo_signature'] = $survey->geoSignature();
        $p['question_ids'][] = $survey->identity();
    }
    return $p;
}

$db = new CDbConnection('sqlite::memory:');
$db->tablePrefix = '';
$db->active = true;
$GLOBALS['fixture'] = (object)['db'=>$db];
foreach ([
    'CREATE TABLE answers (aid integer primary key, qid integer, code text, scale_id integer, sortorder integer)',
    'CREATE TABLE answer_l10ns (aid integer, language text, answer text)',
    'CREATE TABLE question_l10ns (qid integer, language text, question text)',
] as $statement) { $db->createCommand($statement)->execute(); }
$options = ['A'=>'Lista A','B'=>'Lista B','DK'=>'Nie wiem'];
$areas = ['A01'=>'G:220401 · m. Pruszcz Gdański', 'A02'=>'G:220404 · gm. Pruszcz Gdański',
    'A03'=>'G:220405 · gm. Przywidz', 'A04'=>'G:220501 · gm. Chmielno', 'DK'=>'Nie wiem', 'REF'=>'Odmowa'];
foreach ([1,2] as $sid) {
    $db->createCommand('CREATE TABLE responses' . $sid . ' (vote text, territory text, weight real, submitdate datetime, quota_exit integer)')->execute();
    foreach ([1=>$options,2=>$areas] as $offset=>$answers) {
        $qid = $sid*10 + $offset;
        $db->createCommand()->insert('question_l10ns',['qid'=>$qid,'language'=>'pl','question'=>$offset === 1 ? 'Która lista?' : 'Gmina zamieszkania?']);
        $i = 0;
        foreach ($answers as $code=>$label) {
            $aid = $qid*100 + ++$i;
            $db->createCommand()->insert('answers',['aid'=>$aid,'qid'=>$qid,'code'=>$code,'scale_id'=>0,'sortorder'=>$i]);
            $db->createCommand()->insert('answer_l10ns',['aid'=>$aid,'language'=>'pl','answer'=>$label]);
        }
    }
    foreach (['A01'=>10, 'A02'=>20, 'A04'=>10] as $geo=>$firstA) {
        $a = $sid === 1 ? $firstA : 15;
        interview($sid,$geo,'A',$a);
        interview($sid,$geo,'B',30-$a);
        interview($sid,$geo,'DK',5);
    }
    interview($sid,null,'A',10);
    interview($sid,'REF','B',10);
    interview($sid,'unknown','B',10);
}
interview(2,'A01','B',1,'2024-03-18');
interview(2,'A01','A',1,'2024-03-13',1);
$db->createCommand("INSERT INTO responses1 VALUES ('A','A01',1,NULL,0)")->execute();

$p = project();
$survey = new LcEpPollSurvey($p['wave1']);
check($survey->geoCodes() === ['G:220401','G:220404','G:220405','G:220501'], 'canonical sorted questionnaire geography');
LcEpCommitteeSupport::validateGeography('W:22', $survey->geoCodes());
fails(fn() => LcEpCommitteeSupport::validateGeography('W:14', $survey->geoCodes()));
fails(fn() => LcEpCommitteeSupport::validateGeography('PL', ['G:999999']));
$all = ['W:22','P:2204','G:220401','G:220404','G:220405','G:220501','G:220402'];
$r = LcEpCommitteeSupport::compare($p,$all);
check($r['W:22']['waves'][0]['total'] === 135 && $r['W:22']['waves'][1]['decided'] === 120, 'all complete incl unassigned geography and native date/quotas');
check($r['P:2204']['waves'][0]['total'] === 70 && $r['P:2204']['waves'][1]['decided'] === 60, 'parent aggregation from mapped localities');
check(abs(share($r['G:220401'],0,'A') - 100/3) < 1e-9 && share($r['G:220401'],1,'A') === 50.0, 'shares among locally decided with stable dates');
check(abs($r['G:220401']['changes'][0]['delta']-100/6)<1e-9 && count($r['G:220401']['changes'][0]['ci'])===2, 'two independent samples with CI');
check($r['G:220405']['waves'][0]['status'] === 'suppressed' && $r['G:220402']['waves'][0]['status'] === 'unavailable', 'unobserved mapped cells vs unmapped units');
check(!array_intersect(['sid','question','geo','weight'],array_keys($r['W:22']['waves'][0]))
    && !array_key_exists('count',$r['W:22']['waves'][0]['rows'][0])
    && array_column($r['W:22']['waves'][0]['rows'],'code') === ['A','B'], 'allowlisted committee aggregate only');
$weighted = LcEpCommitteeSupport::compare(project('AREA',true),['G:220404']);
check(abs(share($weighted['G:220404'],0,'A') - 80) < 1e-9 && $weighted['G:220404']['changes'][0]['ci'] === null
    && $weighted['G:220404']['waves'][0]['effective_n'] < 35, 'native weighted totals and appropriate uncertainty');
$legacy = project('');
unset($legacy['wave1']['geo'], $legacy['wave2']['geo'], $legacy['geo_signature']);
$before = LcEpCommitteeSupport::compare($legacy,$all);
check(count($before['W:22']['changes']) === 2 && $before['P:2204']['waves'][0]['status'] === 'unavailable', 'unmapped archived project remains usable');

// A small positive sibling category blocks other children including when visited independently.
$db->createCommand("UPDATE responses1 SET vote='B' WHERE rowid IN (SELECT rowid FROM responses1 WHERE vote='A' AND territory='A02' LIMIT 19)")->execute();
$sparse = LcEpCommitteeSupport::compare($p,['G:220401','P:2204','G:220501']);
check($sparse['G:220401']['waves'][0]['status'] === 'suppressed' && $sparse['G:220401']['waves'][1]['status'] === 'ready'
    && !$sparse['G:220401']['changes'] && $sparse['G:220401']['waves'][0]['total'] === null, 'no local result by subtraction');
check($sparse['P:2204']['waves'][0]['status'] === 'ready' && $sparse['G:220501']['waves'][0]['status'] === 'ready', 'coarser totals and safe separate branches remain available');
check(LcEpCommitteeSupport::compare($p,['G:220401'])['G:220401'] === $sparse['G:220401'], 'suppression independent of request subset');
$db->createCommand("DELETE FROM responses1 WHERE territory IS NULL OR territory IN ('REF','unknown')")->execute();
interview(1,'outside','A',1);
$residual = LcEpCommitteeSupport::compare($p,['W:22','G:220501']);
check($residual['W:22']['waves'][0]['status'] === 'ready' && $residual['G:220501']['waves'][0]['status'] === 'suppressed', 'small unassigned residual suppresses all local descendants');
$db->createCommand("UPDATE question_l10ns SET question='Gmina urodzenia?' WHERE qid=22")->execute();
$drift = LcEpCommitteeSupport::compare($p,['W:22','G:220401']);
check($drift['W:22']['waves'][1]['status'] === 'ready' && $drift['G:220401']['waves'][1]['status'] === 'unavailable', 'geography drift affects only the territorial comparison');
$db->createCommand("UPDATE question_l10ns SET question='Gmina zamieszkania?' WHERE qid=22")->execute();
Question::$encrypted = true;
foreach ([1,2] as $sid) {
    $db->createCommand("UPDATE responses$sid SET territory='#' || territory WHERE territory IS NOT NULL")->execute();
}
$encrypted = LcEpCommitteeSupport::compare($p,['G:220501']);
check($encrypted['G:220501']['waves'][1]['decided'] === 30 && share($encrypted['G:220501'],1,'A') === 50.0, 'encrypted geography stream');
$db->createCommand("UPDATE answers SET code='W22' WHERE code='A02' AND qid=12")->execute();
fails(fn() => (new LcEpPollSurvey($p['wave1']))->geoCodes());
$db->createCommand("UPDATE answers SET code='A02' WHERE code='W22' AND qid=12")->execute();
foreach ([1,2] as $sid) {
    $qid = $sid * 10 + 2;
    foreach (['A01'=>'B:146502 · Bemowo','A02'=>'B:146503 · Białołęka','A03'=>'B:146504 · Bielany','A04'=>'B:146505 · Mokotów'] as $key=>$label) {
        $db->createCommand()->update('answer_l10ns', ['answer'=>$label],
            'aid IN (SELECT aid FROM answers WHERE qid=:qid AND code=:code)', [':qid'=>$qid,':code'=>$key]);
    }
}
$capital = project();
$capital['area'] = 'W:14';
LcEpCommitteeSupport::validateGeography('W:14', (new LcEpPollSurvey($capital['wave2']))->geoCodes());
$borough = LcEpCommitteeSupport::compare($capital,['G:146501','B:146502']);
check($borough['G:146501']['waves'][1]['total'] === 105 && $borough['B:146502']['waves'][1]['total'] === 35, 'Warsaw borough rolls up through city gmina');
$db->createCommand("UPDATE answer_l10ns SET answer='B:146502 · Powtórzenie' WHERE aid=2202")->execute();
fails(fn() => (new LcEpPollSurvey($capital['wave2']))->geoCodes());
echo "OK — two-wave geographic support, native quorum and date filters, weights, intervals, encrypted geography, drift and complementary suppression\n";
