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

// The HQ model must not read the local planner to build its map.
uid(1);
$mapOffice = LcepCoordination::create(['title'=>'Centrala mapy','country'=>'PL','request_id'=>token()]);
$mapCode = LcepCoordination::dashboard($mapOffice)['join_code'];
uid(2);
$mapCampaign = LcEpPollStore::createCampaign(['title'=>'Sztab miejski','request_id'=>token()]);
$key = -$mapCampaign;
$mapEvent = token();
$mapDay = '2024-03-03';
$planRevision = fn() => LcEpPollStore::planner($key)['revision'];
$actionRevision = fn() => LcepCoordination::campaign($mapCampaign)['revision'];
LcEpPollStore::setCampaignMember($mapCampaign,4,'read',$planRevision());
LcEpPollStore::saveEvent($key, array_replace($event, ['title'=>'Debata archiwalna', 'area'=>'W:22', 'status'=>'held','start'=>$mapDay,'end'=>$mapDay,
    'revision'=>$planRevision(),'request_id'=>$mapEvent]));
$stops = [
    ['position'=>1, 'label'=>'Wejście boczne', 'location'=>'Klub', 'point'=>'54.35,18.64', 'event_id'=>$mapEvent],
    ['position'=>2, 'label'=>'Skład ekipy', 'location'=>'Gdańsk'],
    ['position'=>3, 'location'=>'54.36,18.65', 'event_id'=>$mapEvent],
];
$save = function($day,$rows) use ($key,$planRevision) {
    LcEpCampaignRoute::save($key,['revision'=>$planRevision(),'request_id'=>token(),'route_date'=>$day,'form_complete'=>'1','stops'=>$rows]);
};
$save($mapDay,$stops);
$save('2024-03-04',[['position'=>1,'location'=>'Prywatny wyjazd','point'=>'53.01,18.6']]);
LcepCoordination::request($mapCampaign,['join_code'=>$mapCode,'kind'=>'district','revision'=>0]);
uid(1);
LcepCoordination::centralAction($mapOffice,$mapCampaign,['intent'=>'approve','revision'=>1]);
check([],LcepElectionMapActivities::headquarters($mapOffice)['events'],'no publication, no map events');
rejects(403,fn()=>LcepElectionMapActivities::local($mapCampaign));
uid(4);
$local = LcepElectionMapActivities::local($mapCampaign);
check(['W:22',2,2,null],[$local['events'][0]['area'],count($local['events'][0]['points']),count($local['routes']),$local['routes'][0]['stops'][1]['point']],
    'local reader gets every saved route and only explicitly located points for linked event');
rejects(403,fn()=>LcepElectionMapActivities::headquarters($mapOffice));
uid(2);
$publishMap = function(array $input=[]) use($mapCampaign,$actionRevision,$planRevision,$mapEvent) {
    LcepCoordination::localAction($mapCampaign,$input+['event_id'=>$mapEvent,'intent'=>'publish','revision'=>$actionRevision(),'planner_revision'=>$planRevision()]);
};
rejects(422,fn()=>$publishMap(['map_route'=>$mapDay]));
rejects(422,fn()=>$publishMap(['event_map'=>'1','event_id'=>'']));
LcEpFieldRoutes::publish($key,['revision'=>$planRevision(),'request_id'=>token(),'route_date'=>$mapDay,'recipients'=>'4']);
$stops[0]['point']='52.11,20.22';
$save($mapDay,$stops);
check([$mapDay],LcepCoordination::campaign($mapCampaign)['preview']['route_days'],'only approved field route available for publication');
$publishMap(['map_route'=>$mapDay,'event_map'=>'1']);
uid(1);
$released = LcepElectionMapActivities::headquarters($mapOffice);
$firstPoint = ['lat'=>54.35, 'lon'=>18.64];
check([$firstPoint,['lat'=>54.36,'lon'=>18.65]],$released['events'][0]['points'],'published event uses the approved route version');
check([$mapDay,'Przystanek 1',$firstPoint,null],[$released['routes'][0]['date'],$released['routes'][0]['stops'][0]['label'],
    $released['routes'][0]['stops'][0]['point'],$released['routes'][0]['stops'][1]['point']], 'preserves route order and unlocated stops');
foreach (['Prywatny wyjazd','Wejście boczne','Skład ekipy','recipients','share_id','Private person','20.22'] as $secret) {
    check(false, str_contains(json_encode($released,JSON_UNESCAPED_UNICODE),$secret), 'HQ map leaks '.$secret);
}
uid(2);
$secondDay = '2024-03-04';
$secondEvent = token();
LcEpPollStore::saveEvent($key, array_replace($event, ['title'=>'Drugi dzień objazdu','area'=>'W:22','status'=>'held',
    'start'=>$secondDay,'end'=>$secondDay,'revision'=>$planRevision(),'request_id'=>$secondEvent]));
$save($secondDay, [['position'=>1,'location'=>'Lokalny adres','point'=>'54.88,18.12','event_id'=>$secondEvent]]);
LcEpFieldRoutes::publish($key,['revision'=>$planRevision(),'request_id'=>token(),'route_date'=>$secondDay,'recipients'=>'4']);
$multi = ['map_events'=>[$secondEvent,$mapEvent,$mapEvent],'map_routes'=>[$secondDay,$mapDay,$secondDay],'event_map'=>'1'];
$before = $actionRevision();
$preview = LcepCoordination::localAction($mapCampaign,$multi + ['intent'=>'previewPublication','revision'=>$before,'planner_revision'=>$planRevision()]);
check($before,$actionRevision(),'preview must preserve the previous publication and revision');
$app->request->get = ['campaign'=>$mapCampaign];
$app->request->requestType = 'POST';
$app->request->post = $multi + ['csrf'=>'xyz','intent'=>'publish','preview_publication'=>'1','planner_revision'=>$planRevision(),'revision'=>$before];
ob_start(); $ui->dispatch('coordinationSave'); $html = ob_get_clean();
check(true,strpos($html,'id="ep-publication-preview"') !== false && strpos($html,'54.88, 18.12') !== false,
    'render an exact coordinates preview before publication');
check(false,str_contains($html,'Lokalny adres'),'publication preview leaks private stop description');
$app->request->post['map_events'] = 'invalid list';
ob_start(); $ui->dispatch('coordinationSave'); $html = ob_get_clean();
check(422,http_response_code(),'invalid multi-select returns a recoverable form error');
http_response_code(200);
check($before,$actionRevision(),'web preview does not mutate the released report');
$previewActivity = LcepElectionMapActivities::reported($preview);
check([2,2], [count($previewActivity['events']),count($previewActivity['routes'])], 'duplicate IDs/days are deduplicated');
check([$mapDay,$secondDay],array_column($previewActivity['routes'],'date'),'route days are chronological');
check([['lat'=>54.88,'lon'=>18.12]],$previewActivity['events'][0]['points'],'second day is linked to its selected event');
rejects(409,fn()=>LcepCoordination::localAction($mapCampaign,$multi+['intent'=>'previewPublication','revision'=>$before-1,'planner_revision'=>$planRevision()]));
rejects(422,fn()=>$publishMap(['map_events'=>[[token()]]]));
rejects(422,fn()=>$publishMap(['map_events'=>[token()]]));
rejects(422,fn()=>$publishMap(['map_routes'=>['2024-03-09']]));
rejects(422,fn()=>$publishMap(['activity_form'=>'multiple']));
uid(1);
check($released,LcepElectionMapActivities::headquarters($mapOffice),'preview and failed POSTs must preserve the released snapshot');
uid(2);
$publishMap($multi);
uid(1);
$released = LcepElectionMapActivities::headquarters($mapOffice);
check([$mapCampaign=>'Sztab miejski'],$released['teams'],'HQ has stable IDs for reporting teams');
check([$mapCampaign,$mapCampaign],array_column($released['routes'],'teamId'),'teams can be filtered independently of their display name');
check(['Drugi dzień objazdu','Debata archiwalna'],array_column($released['events'],'title'),'all and only selected events are published');
uid(2);
// Fill the portable TEXT limit with valid 80-stop days. Atomic rejection preserves the previous report.
$manyDays = [];
$row = App()->db->createCommand()->from('{{lcep_field_routes}}')->where('sid=:s AND route_day=:d',[':s'=>$key,':d'=>$mapDay])->queryRow();
$source = json_decode($row['snapshot'],true,8,JSON_THROW_ON_ERROR);
$source['stops'] = array_fill(0,LcEpCampaignRoute::MAX_STOPS,$source['stops'][0]);
for ($day = 1; $day <= 25; ++$day) {
    $manyDays[] = $row['route_day'] = sprintf('2024-04-%02d',$day);
    $row['share_id'] = token();
    $row['snapshot'] = json_encode($source,JSON_THROW_ON_ERROR);
    App()->db->createCommand()->insert('{{lcep_field_routes}}',$row);
}
rejects(422,fn()=>$publishMap(['map_routes'=>$manyDays]));
LcEpFieldRoutes::revoke($key,['revision'=>$planRevision(),'request_id'=>token(),'route_date'=>$mapDay]);
rejects(422,fn()=>$publishMap(['map_route'=>$mapDay,'event_map'=>'1']));
uid(1);
check($released,LcepElectionMapActivities::headquarters($mapOffice),'published HQ copy remains exactly as approved');
uid(2);
$publishMap();
uid(1);
$republished = LcepElectionMapActivities::headquarters($mapOffice);
check([1,[],null,[]], [count($republished['events']),$republished['events'][0]['points'],$republished['events'][0]['area'],$republished['routes']],
    'old-style publication does not share new location details');
uid(2);
LcepCoordination::localAction($mapCampaign,['intent'=>'withdraw','revision'=>$actionRevision()]);
uid(1);
check([[],[]], array_values(array_intersect_key(LcepElectionMapActivities::headquarters($mapOffice),array_flip(['events','routes']))),'withdraw removes all regional map data');
echo "Coordination OK: bilateral affiliation, ACLs, budgets, versioned briefs, multi-day map publication, preview, size limits, legacy reports and withdrawal.\n";
