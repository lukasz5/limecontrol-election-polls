<?php
// SPDX-License-Identifier: GPL-2.0-or-later
if (!is_file($argv[1] ?? '')) { fwrite(STDERR, "Podaj ścieżkę do yii.php.\n"); exit(2); }
require $argv[1];
require __DIR__.'/../LimeControlElectionPolls/src/FieldRoutes.php';

function App() { return $GLOBALS['fieldApp']; }
class Permission
{
    public static function model() { return new self(); }
    public function hasGlobalPermission($area,$action) { return $area === 'lcep_planner' && $action === 'create' && App()->user->id === 11; }
    public function hasSurveyPermission($sid,$area,$action) { return App()->user->id === 11; }
}
function ensureField($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function fieldReject(callable $fn, $code) {
    try { $fn(); }
    catch (CHttpException $e) { ensureField($e->statusCode === $code, $e->getMessage()); return; }
    catch (DomainException $e) { ensureField($code === 422, $e->getMessage()); return; }
    throw new RuntimeException("Expected rejection $code");
}
function tokenField($n) { return str_pad(dechex($n),32,'0',STR_PAD_LEFT); }

$db = new CDbConnection('sqlite::memory:');
$db->tablePrefix = 'ft_';
$db->active = true;
$GLOBALS['fieldApp'] = (object)['db'=>$db,'user'=>(object)['isGuest'=>false,'id'=>11]];
LcEpPollStore::install();
$db->createCommand()->createTable('{{users}}',['uid'=>'integer PRIMARY KEY']);
foreach ([11,22,33] as $uid) $db->createCommand()->insert('{{users}}',['uid'=>$uid]);
$day = '2026-11-28';
$key = -LcEpPollStore::createCampaign(['title'=>'Testowa kampania','request_id'=>tokenField(1)]);
$keyB = -LcEpPollStore::createCampaign(['title'=>'Druga kampania','request_id'=>tokenField(20)]);
$rev = fn($id) => LcEpPollStore::planner($id)['revision'];
$input = fn($id,$n,$users='22') => ['route_date'=>$day,'recipients'=>$users,'revision'=>$rev($id),'request_id'=>tokenField($n)];
$add = fn($id,$rows,$n) => LcEpCampaignRoute::save($id, $input($id,$n)+['stops'=>$rows,'form_complete'=>'1','departure'=>'09:15']);
$stops = [
    ['position'=>1,'label'=>'Drukarnia','location'=>'Gdańsk','time'=>'09:15','event_id'=>tokenField(2)],
    ['position'=>2,'label'=>'Spotkanie','location'=>'Sopot','time'=>'10:30','point'=>'54.44,18.56','dwell'=>'30'],
    ['position'=>3,'label'=>'Zbiórka','location'=>'Gdynia'],
];
fieldReject(fn()=>LcEpFieldRoutes::publish($key,$input($key,24)),422);
ensureField(LcEpFieldRoutes::manage($key,$day) === null,'No implicit publication');
LcEpPollStore::saveEvent($key,['title'=>'Odbiór materiałów','start'=>$day,'end'=>$day,'area'=>'PL','status'=>'planned',
    'source'=>'Biuro','revision'=>$rev($key),'request_id'=>tokenField(2)]);
$add($key, $stops, 3);
$before = $rev($key);
fieldReject(fn()=>LcEpFieldRoutes::publish($key,$input($key,25,'22, 999')),422);
fieldReject(fn()=>LcEpFieldRoutes::publish($key,$input($key,26,'1x')),422);
ensureField($rev($key) === $before, 'Invalid accounts cause no write');
$firstPublish = $input($key,4,'22, 22');
LcEpFieldRoutes::publish($key,$firstPublish);
LcEpFieldRoutes::publish($key,$firstPublish);
$admin = LcEpFieldRoutes::manage($key,$day);
$share = $admin['share_id'];
ensureField(strlen($share) === 32 && $admin['active'] && $admin['version'] === 1 && $admin['recipients'] === [22] && !$admin['draft_changed'], 'published list');
ensureField(LcEpFieldRoutes::manage($keyB,$day) === null, 'other campaign independent');
$publishRevision = $rev($key);
App()->user->id = 22;
$mobile = LcEpFieldRoutes::view($share);
ensureField($mobile['day'] === $day && $mobile['departure'] === '09:15' && $mobile['stops'][0]['event_title'] === 'Odbiór materiałów', 'snapshot with event label');
ensureField(!isset($mobile['sid'],$mobile['budget']) && !array_key_exists('recipients',$mobile) && !array_key_exists('event_id',$mobile['stops'][0]), 'no manager metadata');
LcEpFieldRoutes::visit($share,1,0);
LcEpFieldRoutes::visit($share,1,0);
LcEpFieldRoutes::visit($share,1,1);
ensureField(array_column(LcEpFieldRoutes::view($share)['stops'],'visited') === [true,true,false], 'team updates are shared and idempotent');
fieldReject(fn()=>LcEpFieldRoutes::visit($share,1,99),422);
fieldReject(fn()=>LcEpFieldRoutes::manage($key,$day),403);
fieldReject(fn()=>LcEpFieldRoutes::revoke($key,$firstPublish),403);
App()->user->id = 33;
fieldReject(fn()=>LcEpFieldRoutes::view($share),404);
fieldReject(fn()=>LcEpFieldRoutes::visit($share,1,0),404);
App()->user->isGuest = true;
App()->user->id = 22;
fieldReject(fn()=>LcEpFieldRoutes::view($share),404);
App()->user->isGuest = false;
App()->user->id = 11;
ensureField($rev($key) === $publishRevision, 'visits do not invalidate a planner draft');
$changed = [['position'=>2] + $stops[0], ['position'=>1]+$stops[1], ['location'=>'Hel']+$stops[2]];
$add($key,$changed,5);
ensureField(LcEpFieldRoutes::manage($key,$day)['draft_changed'], 'unpublished edits detected');
ensureField(LcEpFieldRoutes::view($share)['stops'][0]['label'] === 'Drukarnia', 'draft cannot replace field version');
fieldReject(fn()=>LcEpFieldRoutes::publish($key,['revision'=>$publishRevision]+$input($key,6)),409);
LcEpFieldRoutes::publish($key,$input($key,7));
$mobile = LcEpFieldRoutes::view($share);
ensureField($mobile['version'] === 2 && array_column($mobile['stops'],'location') === ['Sopot','Gdańsk','Hel'], 'same link now shows new approved content');
ensureField(array_column($mobile['stops'],'visited') === [true,true,false], 'reordered matching stops retain progress');
fieldReject(fn()=>LcEpFieldRoutes::visit($share,1,0),409);
LcEpFieldRoutes::audience($key,$input($key,8,[33]));
App()->user->id = 22;
fieldReject(fn()=>LcEpFieldRoutes::view($share),404);
fieldReject(fn()=>LcEpFieldRoutes::visit($share,2,2),404);
App()->user->id = 33;
LcEpFieldRoutes::visit($share,2,2);
ensureField(array_column(LcEpFieldRoutes::view($share)['stops'],'visited') === [true,true,true], 'new recipient sees previous visits');
App()->user->id = 11;
LcEpFieldRoutes::revoke($key,$input($key,9));
fieldReject(fn()=>LcEpFieldRoutes::view($share),404);
App()->user->id = 33;
fieldReject(fn()=>LcEpFieldRoutes::visit($share,2,2),404);
App()->user->id = 11;
LcEpFieldRoutes::publish($key,$input($key,10,''));
$renewed = LcEpFieldRoutes::manage($key,$day);
ensureField($renewed['share_id'] !== $share && $renewed['version'] === 3 && $renewed['recipients'] === [], 'reactivation rotates link');
ensureField(array_column($renewed['stops'],'visited') === [true,true,true], 'revoking and reactivating preserves progress');
fieldReject(fn()=>LcEpFieldRoutes::view($share),404);
App()->user->id = 33;
fieldReject(fn()=>LcEpFieldRoutes::view($renewed['share_id']),404);
App()->user->id = 11;
$changed[] = ['position'=>4]+$stops[0];
$add($key,$changed,11);
LcEpFieldRoutes::publish($key,$input($key,12));
ensureField(array_column(LcEpFieldRoutes::view($renewed['share_id'])['stops'],'visited') === [true,false,true,false], 'ambiguous repeat visits never inherit one mark');

// Legacy project removed along with its wave must retire the field link in the same transaction.
$db->createCommand()->insert(LcEpPollStore::PROJECT, ['sid'=>405,'wave2_sid'=>406,'revision'=>1,
    'settings'=>json_encode(['title'=>'Projekt ankietowy','area'=>'PL','wave1'=>['sid'=>405], 'wave2'=>['sid'=>406]])]);
$db->createCommand()->insert(LcEpCampaignRoute::TABLE, ['sid'=>405,'route_day'=>$day,'payload'=>json_encode([['location'=>'Sopot']])]);
LcEpFieldRoutes::publish(405,$input(405,21));
$legacy = LcEpFieldRoutes::manage(405,$day);
LcEpPollStore::onSurveyDeleted(406);
fieldReject(fn()=>LcEpFieldRoutes::view($legacy['share_id']),404);
ensureField(LcEpFieldRoutes::view($renewed['share_id'])['day'] === $day, 'other published campaign remains available');
$remove = array_fill(0,count($changed),['remove'=>'1']);
$add($key,$remove,30);
ensureField(LcEpCampaignRoute::planner($key,$day)['route_days'] === []
    && LcEpFieldRoutes::activeDays($key) === [$day], 'published route with deleted draft still discoverable');
App()->user->id = 22;
fieldReject(fn()=>LcEpFieldRoutes::activeDays($key),403);
ensureField(count(LcEpFieldRoutes::view($renewed['share_id'])['stops']) === 4,'field copy survives draft deletion');
App()->user->id = 11;
LcEpFieldRoutes::revoke($key,$input($key,31));
ensureField(LcEpFieldRoutes::activeDays($key) === [],'revoked route removed from published directory');
fieldReject(fn()=>LcEpFieldRoutes::view($renewed['share_id']),404);
echo "OK — approved snapshots, scoped field roles, shared progress, replay, duplicate stops, stable URLs, revoke and legacy retirement\n";
