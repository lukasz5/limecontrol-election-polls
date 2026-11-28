<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// php tests/coordination.php /path/to/limesurvey/vendor/yiisoft/yii/framework/yii.php
if (empty($argv[1]) || !is_file($argv[1])) {
    fwrite(STDERR, "Podaj ścieżkę do yii.php z LimeSurvey.\n");
    exit(2);
}
require $argv[1];
require __DIR__ . '/../LimeControlElectionPolls/src/Coordination.php';
require __DIR__ . '/../LimeControlElectionPolls/src/Admin.php';

function App() { return $GLOBALS['coordApp']; }
class Permission
{
    public static function model() { return new self(); }
    public function hasGlobalPermission($scope, $action) {
        return $scope === 'lcep_planner' && $action === 'create' && in_array(App()->user->id, [1,2,5], true);
    }
    public function hasSurveyPermission($sid, $scope, $action) { return false; }
}
function check($expected, $actual, $description) {
    if ($actual !== $expected) throw new RuntimeException($description . ' ' . var_export($actual, true));
}
function rejects(int $status, callable $run) {
    try { $run(); }
    catch (DomainException $e) { check($status, 422, $e->getMessage()); return; }
    catch (CHttpException $e) { check($status, $e->statusCode, $e->getMessage()); return; }
    throw new RuntimeException("Expected status $status");
}
function uid(int $id) { App()->user->id = $id; App()->user->isGuest = !$id; }
function token() { return bin2hex(random_bytes(16)); }
class CoordRequest
{
    public $get = [], $post = [], $requestType = 'GET', $csrfToken = 'xyz', $csrfTokenName = 'csrf';
    public function getQuery($k) { return $this->get[$k] ?? null; }
    public function getPost($k) { return $this->post[$k] ?? null; }
}
class CoordApp
{
    public $user, $db, $request, $assetManager, $redirectTo;
    public function createUrl($route, $args = []) { return '/' . $route . '?' . http_build_query($args); }
    public function getController() { return $this; }
    public function redirect($url, $end = true, $code = 302) { $this->redirectTo = [$url,$code]; }
    public function end() {}
}
$app = new CoordApp();
$GLOBALS['coordApp'] = $app;
$app->db = new CDbConnection('sqlite::memory:');
$app->db->tablePrefix = 'qa_';
$app->db->active = true;
$app->user = (object)['id'=>0, 'isGuest'=>true];
$app->request = new CoordRequest();
$app->assetManager = new class { public function publish($dir) { return '/assets/local'; } };
$app->db->createCommand()->createTable('{{users}}', ['uid'=>'integer PRIMARY KEY','users_name'=>'varchar(150) NOT NULL']);
foreach (range(1,8) as $id) $app->db->createCommand()->insert('{{users}}',['uid'=>$id, 'users_name'=>'user'.$id]);
LcEpPollStore::install();
// Pre-release coordination DDL lacked the optional allocation columns.
$app->db->createCommand()->createTable('{{lcep_coord_link}}', ['campaign_id'=>'integer PRIMARY KEY','org_id'=>'integer NOT NULL',
    'state'=>'varchar(8) NOT NULL','revision'=>'integer NOT NULL','kind'=>'varchar(12) NOT NULL','title'=>'varchar(180) NOT NULL',
    'area_label'=>'text NOT NULL','snapshot'=>'text','ack_version'=>'integer NOT NULL','ack_at'=>'varchar(20)']);

rejects(403, fn()=>LcepCoordination::directory());
uid(1);
$new = ['title'=>'HQ A', 'country'=>'PL', 'request_id'=>token()];
$a = LcepCoordination::create($new);
check($a, LcepCoordination::create($new), 'create replay');
rejects(409, fn()=>LcepCoordination::create(array_replace($new, ['title'=>'HQ B'])));
$hq = LcepCoordination::dashboard($a);
$code = $hq['join_code'];
uid(2);
$c = LcEpPollStore::createCampaign(['title'=>'Zespół A <br>', 'country'=>'PL', 'request_id'=>token()]);
LcEpPollStore::setCampaignMember($c, 3, 'edit', 1);
LcEpPollStore::setCampaignMember($c, 4, 'read', 2);
$event = ['start'=>'2099-01-12', 'end'=>'2099-01-12', 'title'=>'Dzień otwarty', 'area'=>'PL', 'status'=>'planned',
    'source'=>'Private source marker', 'responsible'=>'Private person marker','planned_cost'=>'125,50','actual_cost'=>''];
$eventId = token();
LcEpPollStore::saveEvent(-$c, $event + ['revision'=>3,'request_id'=>$eventId]);
$task = ['title'=>'Private task marker','responsible'=>'Private person marker','status'=>'done','due'=>'2024-02-11',
    'planned_cost'=>'', 'actual_cost'=>'22,15','link'=>'project','request_id'=>token(),'revision'=>4];
LcEpPollStore::saveTask(-$c, $task);
$apply = ['join_code'=>$code, 'kind'=>'candidate','revision'=>0];
check([], LcepCoordination::directory(), 'HQ hidden from campaign owner');
rejects(403, fn()=>LcepCoordination::dashboard($a));
uid(3);
rejects(403, fn()=>LcepCoordination::request($c, $apply));
uid(2);
$foreign = LcEpPollStore::createCampaign(['title'=>'Zespół DE', 'country'=>'DE', 'request_id'=>token()]);
rejects(422, fn()=>LcepCoordination::request($foreign, $apply));
LcepCoordination::request($c, $apply);
rejects(409, fn()=>LcepCoordination::request($c, $apply));
rejects(409, fn()=>LcepCoordination::localAction($c, ['intent'=>'publish','revision'=>1,'planner_revision'=>5]));
uid(5);
$b = LcepCoordination::create(['title'=>'HQ B', 'country'=>'PL', 'request_id'=>token()]);
rejects(403, fn()=>LcepCoordination::centralAction($b, $c, ['intent'=>'approve','revision'=>1]));
$folder = 'https://drive.google.com/drive/u/0/folders/Abc-123_456';
$folderBrief = ['title'=>'Do druku','body'=>'Skorzystaj z folderu zespołu.','revision'=>1,'material_name'=>'Pliki',
    'material_url'=>$folder . '?usp=sharing&resourcekey=0-a_B'];
foreach ([$folder.'?access_token=secret',$folder.'?resourcekey=good&resourcekey=second',$folder.'?resourcekey=x%2Fy',
    'https://drive.google.com/file/d/ABC/view?resourcekey=key','https://example.com/drive/folders/ABC?resourcekey=key'] as $badFolder) {
    rejects(422, fn()=>LcepCoordination::brief($b,array_replace($folderBrief,['material_url'=>$badFolder])));
}
LcepCoordination::brief($b,$folderBrief);
check($folder . '?resourcekey=0-a_B', LcepCoordination::dashboard($b)['brief']['material']['url'], 'preserve link-shared Drive folder key and remove tracking');

uid(1);
$hq = LcepCoordination::dashboard($a);
check(['pending',null,[]], [$hq['teams'][0]['state'],$hq['teams'][0]['snapshot'],$hq['totals']], 'pending discloses no budget');
rejects(403, fn()=>LcepCoordination::campaign($c));
check(false, LcEpPollStore::canReadPlanner(-$c), 'HQ has no planner grant');
LcepCoordination::centralAction($a, $c, ['intent'=>'approve','revision'=>1]);
LcepCoordination::member($a, ['intent'=>'addMember','uid'=>'user6','revision'=>1]);
$brief = ['revision'=>2, 'title'=>'Przygotowanie wydarzeń','body'=>'Przekaż plan zespołu.', 'due'=>'2099-01-01',
    'material_name'=>'Wzór ulotki','material_url'=>'https://www.canva.com/design/ABC123/def456/view?utm_medium=link&utm_source=sharebutton&mode=preview'];
foreach (['https://www.canva.com/design/ABC123/def456/edit','https://www.canva.com/design/ABC123/view?token=secret',
    'https://a:b@example.com/path','javascript:alert(1)'] as $url) {
    rejects(422, fn()=>LcepCoordination::brief($a, array_replace($brief,['material_url'=>$url])));
}
rejects(422, fn()=>LcepCoordination::brief($a, array_replace($brief,['due'=>'2099-02-31'])));
uid(6);
check(1, count(LcepCoordination::directory()), 'coordinator sees assigned office');
LcepCoordination::brief($a, $brief);
rejects(403, fn()=>LcepCoordination::member($a, ['intent'=>'addMember','uid'=>'user7','revision'=>3]));
uid(4);
$local = LcepCoordination::campaign($c);
check('https://www.canva.com/design/ABC123/def456/view?mode=preview',$local['brief']['material']['url'],'share tracking stripped');
check(['Przygotowanie wydarzeń',false,false], [$local['brief']['title'],$local['edit'],isset($local['preview'])], 'reader can see brief only');
rejects(403, fn()=>LcepCoordination::localAction($c, ['intent'=>'ack','brief_version'=>1,'revision'=>2]));
uid(3);
rejects(403, fn()=>LcepCoordination::localAction($c,['intent'=>'leave','revision'=>2]));
LcepCoordination::localAction($c, ['intent'=>'ack','brief_version'=>1,'revision'=>2]);
$publish = ['intent'=>'publish','event_id'=>$eventId,'revision'=>3,'planner_revision'=>5];
rejects(409, fn()=>LcepCoordination::localAction($c, array_replace($publish,['planner_revision'=>4])));
rejects(422, fn()=>LcepCoordination::localAction($c, array_replace($publish,['event_id'=>token()])));
LcepCoordination::localAction($c, $publish);
rejects(409, fn()=>LcepCoordination::localAction($c, $publish));
uid(6);
$hq = LcepCoordination::dashboard($a);
$row = $hq['teams'][0];
check([1,1,12550,2215,1,1,'PLN','2099-01-12',1], [(int)$row['ack_version'],$hq['report_count'],
    $hq['totals']['PLN']['planned_cost'],$hq['totals']['PLN']['actual_cost'],$hq['totals']['PLN']['planned_missing'],
    $hq['totals']['PLN']['actual_missing'],$row['snapshot']['currency'],$row['snapshot']['event']['start'],$row['snapshot']['tasks']['done']], 'HQ released totals and brief receipt');
foreach (['Private', $eventId, 'responsible', 'source','wave1','sid','survey_id'] as $private) {
    check(false, strpos(json_encode($row),$private) !== false, 'sensitive metadata '.$private);
}
// A second team in the same office may use a different ledger currency.
uid(2);
$eur = LcEpPollStore::createCampaign(['title'=>'Lista regionalna', 'country'=>'PL', 'currency'=>'EUR', 'request_id'=>token()]);
LcEpPollStore::saveEvent(-$eur, array_replace($event, ['planned_cost'=>'30','actual_cost'=>'0','revision'=>1,'request_id'=>token()]));
LcepCoordination::request($eur, array_replace($apply, ['kind'=>'list']));
uid(6);
LcepCoordination::centralAction($a,$eur,['intent'=>'approve','revision'=>1]);
uid(2);
LcepCoordination::localAction($eur,['intent'=>'publish','revision'=>2,'planner_revision'=>2]);
uid(6);
$multi = LcepCoordination::dashboard($a);
check([12550,3000,0,2], [$multi['totals']['PLN']['planned_cost'],$multi['totals']['EUR']['planned_cost'],
    $multi['totals']['EUR']['actual_missing'],$multi['report_count']], 'no cross-currency addition and explicit zero preserved');
LcepCoordination::centralAction($a,$eur,['intent'=>'disconnect','revision'=>3]);
LcepCoordination::brief($a,array_replace($brief,['revision'=>3,'title'=>'Druga wersja']));
uid(3);
rejects(409, fn()=>LcepCoordination::localAction($c,['intent'=>'ack','brief_version'=>1,'revision'=>4]));
LcEpPollStore::saveEvent(-$c,array_replace($event, ['id'=>$eventId,'request_id'=>token(),'planned_cost'=>'999','revision'=>5]));
uid(1);
check(12550, LcepCoordination::dashboard($a)['totals']['PLN']['planned_cost'], 'HQ sees frozen amounts');
$hq = LcepCoordination::dashboard($a);
LcepCoordination::member($a,['intent'=>'removeMember','uid'=>'6','revision'=>$hq['revision']]);
uid(6);
rejects(403, fn()=>LcepCoordination::dashboard($a));
rejects(403, fn()=>LcepCoordination::brief($a,array_replace($brief,['revision'=>5])));
uid(3);
LcepCoordination::localAction($c,['intent'=>'withdraw','revision'=>4]);
uid(1);
check([], LcepCoordination::dashboard($a)['totals'], 'withdraw removes reported amounts');
LcepCoordination::centralAction($a,$c,['intent'=>'disconnect','revision'=>5]);
check([], LcepCoordination::dashboard($a)['teams'], 'HQ disconnected');
uid(2);
check('closed', LcepCoordination::campaign($c)['state'],'local disconnected');
rejects(409, fn()=>LcepCoordination::request($c,$apply));
LcepCoordination::request($c,array_replace($apply,['revision'=>6,'kind'=>'list']));
LcepCoordination::localAction($c,['intent'=>'leave','revision'=>7]);
uid(1);
rejects(403, fn()=>LcepCoordination::centralAction($a,$c,['intent'=>'approve','revision'=>7]));
// The HQ's operational allocation is independent from the owner's ledger, published report and lack of an amount.
$assign = static function ($org, $team, $revision, $value) {
    LcepCoordination::centralAction($org,$team,['intent'=>'allocation','revision'=>$revision,'allocation_amount'=>$value]);
};
$htmlFor = static function (array $query) {
    App()->request->get = $query;
    ob_start();
    (new LcepCoordinationAdmin())->dispatch('coordination');
    return ob_get_clean();
};
uid(2);
$budgetTeam = LcEpPollStore::createCampaign(['title'=>'Zespół budżetowy','country'=>'PL','currency'=>'CHF','request_id'=>token()]);
LcEpPollStore::setCampaignMember($budgetTeam,4,'read',1);
$costId = token();
LcEpPollStore::saveEvent(-$budgetTeam,$event + ['revision'=>2,'request_id'=>$costId]);
LcEpPollStore::saveTask(-$budgetTeam,array_replace($task,['revision'=>3,'request_id'=>token()]));
uid(5);
$bView = LcepCoordination::dashboard($b);
LcepCoordination::member($b,['intent'=>'addMember','uid'=>'user8','revision'=>$bView['revision']]);
uid(2);
LcepCoordination::request($budgetTeam,array_replace($apply,['join_code'=>$bView['join_code']]));
uid(8);
check('CHF',LcepCoordination::dashboard($b)['teams'][0]['currency'],'request discloses actual ledger currency before approval');
rejects(409,fn()=>$assign($b,$budgetTeam,1,'1000'));
LcepCoordination::centralAction($b,$budgetTeam,['intent'=>'approve','revision'=>1]);
rejects(422,fn()=>$assign($b,$budgetTeam,2,'-1'));
rejects(422,fn()=>$assign($b,$budgetTeam,2,null));
$assign($b,$budgetTeam,2,'100,40');
rejects(409,fn()=>$assign($b,$budgetTeam,2,'900'));
check(0,LcepCoordination::dashboard($b)['report_count'],'budget allocation grants no access to protected amounts');
uid(1);
rejects(403,fn()=>$assign($a,$budgetTeam,3,'500'));
uid(2);
rejects(403,fn()=>$assign($b,$budgetTeam,3,'500'));
check(12550,LcEpPollStore::planner(-$budgetTeam)['budget']['planned_cost'],'allocation is not a planner expense');
LcepCoordination::localAction($budgetTeam,['intent'=>'publish','revision'=>3,'planner_revision'=>4]);
uid(4);
$teamPage = $htmlFor(['campaign'=>$budgetTeam]);
check(10040,LcepCoordination::campaign($budgetTeam)['allocation_cents'],'read-only local member sees allocation');
check(true,strpos($teamPage,'100,40 CHF') !== false && strpos($teamPage,'co najmniej 25,10 CHF') !== false &&
    strpos($teamPage,'Pełna różnica jest nieznana') !== false,'incomplete reported expenses compare only known totals');
check(false,strpos($teamPage,'name="allocation_amount"') !== false,'local team cannot change allocation');
uid(8);
$assign($b,$budgetTeam,4,'1200,06');
check(true,strpos($htmlFor(['org'=>$b]),'value="1200,06"') !== false,'multi-thousand amount prefills exactly');
$assign($b,$budgetTeam,5,'');
check(null,LcepCoordination::dashboard($b)['teams'][0]['allocation_cents'],'optional budget cleared');
$assign($b,$budgetTeam,6,'0');
uid(2);
check(0,LcepCoordination::campaign($budgetTeam)['allocation_cents'],'explicit zero distinct from unset');
LcepCoordination::localAction($budgetTeam,['intent'=>'withdraw','revision'=>7]);
check(true,strpos($htmlFor(['campaign'=>$budgetTeam]),'Porównanie pojawi się po opublikowaniu') !== false,'withdrawal keeps allocation but removes deltas');
LcepCoordination::localAction($budgetTeam,['intent'=>'leave','revision'=>8]);
LcepCoordination::request($budgetTeam,array_replace($apply,['revision'=>9,'join_code'=>$bView['join_code']]));
uid(8);
check(null,LcepCoordination::dashboard($b)['teams'][0]['allocation_cents'],'new affiliation has no inherited allocation');
// Exercise real HTML entry, navigation, CSRF, context tampering and access after revocation.
uid(1);
$ui = new LcepCoordinationAdmin();
$app->request->get = ['org'=>$a];
ob_start(); $ui->dispatch('coordination'); $html = ob_get_clean();
check(true,strpos($html,'Opublikuj wytyczne') !== false && strpos($html,'name="csrf" value="xyz"') !== false, 'HTML HQ form');
$app->request->get = ['campaign'=>$c];
rejects(403, fn()=>$ui->dispatch('coordination'));
uid(2);
ob_start(); $ui->dispatch('coordination'); $html = ob_get_clean();
check(true,strpos($html,'Zespół A &lt;br&gt;') !== false && strpos($html,'name="join_code"') !== false,'HTML campaign escaped and actionable');
$app->request->get['org'] = $a;
rejects(404, fn()=>$ui->dispatch('coordination'));
$app->request->get = ['campaign'=>$c];
rejects(405, fn()=>$ui->dispatch('coordinationSave'));
$app->request->requestType = 'POST';
$app->request->post = ['csrf'=>'bad','intent'=>'request'];
rejects(403, fn()=>$ui->dispatch('coordinationSave'));
$app->request->post = ['csrf'=>'xyz','intent'=>'request'] + array_replace($apply,['revision'=>8]);
$ui->dispatch('coordinationSave');
check([LcepCoordinationAdmin::url(['campaign'=>$c]),303],$app->redirectTo,'successful POST to local campaign');
uid(0);
rejects(401, fn()=>$ui->dispatch('coordinationSave'));
echo "Coordination OK: bilateral affiliation, ACLs, scoped release, withdrawal, versioned briefs and web forms.\n";
