<?php
// SPDX-License-Identifier: GPL-2.0-or-later
if (!is_file($argv[1] ?? '')) {
    fwrite(STDERR, "Podaj ścieżkę do yii.php.\n"); exit(2);
}
require $argv[1];
require __DIR__ . '/../LimeControlElectionPolls/src/RoutePlanning.php';

function App() { return $GLOBALS['routeApp']; }
class Permission
{
    public static function model() { return new self(); }
    public function hasGlobalPermission($area, $action) { return $area === 'lcep_planner' && $action === 'create'; }
    public function hasSurveyPermission($sid, $area, $action) { return false; }
}
function routeCheck($condition, $message)
{
    if (!$condition) { throw new RuntimeException($message); }
}
function routeReject(callable $call, $code)
{
    try {
        $call();
    } catch (DomainException $error) {
        routeCheck($code === 422, $error->getMessage());
        return;
    } catch (CHttpException $error) {
        routeCheck($code === $error->statusCode, $error->getMessage());
        return;
    }
    throw new RuntimeException("Expected rejection: $code");
}
function routeToken($number) { return str_pad(dechex($number), 32, '0', STR_PAD_LEFT); }

$db = new CDbConnection('sqlite::memory:');
$db->tablePrefix = 'rt_';
$db->active = true;
$GLOBALS['routeApp'] = (object)['db'=>$db, 'user'=>(object)['isGuest'=>false, 'id'=>11]];
LcEpPollStore::install();
$create = static function ($title, $i) { return -LcEpPollStore::createCampaign(['title'=>$title, 'request_id'=>routeToken($i)]); };
$key = $create('Kampania A', 1);
$other = $create('Kampania B', 2);
$serverZone = date_default_timezone_get();
$warsawToday = (new DateTimeImmutable('now', new DateTimeZone('Europe/Warsaw')))->format('Y-m-d');
date_default_timezone_set('Pacific/Kiritimati');
if (date('Y-m-d') === $warsawToday) {
    date_default_timezone_set('Etc/GMT+12');
}
routeCheck(date('Y-m-d') !== $warsawToday && LcEpCampaignRoute::planner($key)['route_day'] === $warsawToday,
    'calendar and route default to the same Warsaw day even when PHP uses a different day');
date_default_timezone_set($serverZone);
$event = ['title'=>'Debata', 'area'=>'PL', 'start'=>'2026-05-11', 'end'=>'2026-05-13',
    'status'=>'planned', 'source'=>'Biuro', 'revision'=>1, 'request_id'=>routeToken(3)];
LcEpPollStore::saveEvent($key, $event);
LcEpPollStore::saveEvent($other, ['request_id'=>routeToken(4)] + $event);
$day = '2026-05-12';
$revision = static function ($key) { return LcEpPollStore::planner($key)['revision']; };
$read = static function () use ($key,$day) { return LcEpCampaignRoute::planner($key, $day)['route_stops']; };
$save = static function ($stops, $token, $extra=[]) use ($key,$day,$revision) {
    return LcEpCampaignRoute::save($key, $extra + ['revision'=>$revision($key), 'request_id'=>routeToken($token),
        'form_complete'=>'1', 'route_date'=>$day, 'stops'=>$stops]);
};
$first = ['position'=>10, 'time'=>'08:00', 'location'=>'Dworzec', 'label'=>'Zbiórka'];
$second = ['position'=>20, 'time'=>'11:45', 'location'=>'Sala miejska', 'event_id'=>routeToken(3)];
$third = ['position'=>30, 'location'=>'Rynek'];
$rows = [$second, $first, ['position'=>2], $third];
$before = $revision($key);
$draft = ['revision'=>$before, 'request_id'=>routeToken(22), 'route_date'=>$day, 'form_complete'=>'1',
    'stops'=>[['position'=>'20','location'=>'Tymczasowy adres','event_id'=>routeToken(3)], ['position'=>'1','location'=>'']]];
$expanded = LcEpCampaignRoute::appendStop($draft);
routeCheck($expanded['stops'] === array_merge($draft['stops'], [['position'=>21]]), 'append preserves unfinished inputs and selected event');
routeCheck($expanded['revision'] === $before && $expanded['request_id'] === $draft['request_id'] && $read() === [],
    'append leaves saved route and original revision intact');
routeReject(fn()=>LcEpCampaignRoute::appendStop(['stops'=>array_fill(0,80,$first)]+$draft),422);
routeReject(fn()=>LcEpCampaignRoute::appendStop(['form_complete'=>'']+$draft),422);
$save($rows, 5);
routeCheck(array_column($read(),'location') === ['Dworzec','Sala miejska','Rynek'], 'route order and blank row');
$save($rows, 5, ['revision'=>$before]);
routeCheck($revision($key) === $before + 1, 'retry saves only once');
routeReject(fn()=>$save([$first], 5), 409);
routeReject(fn()=>$save([$first], 6, ['revision'=>$before]), 409);
routeReject(fn()=>$save([$first,$first], 6), 422);
routeReject(fn()=>$save([$first, ['dwell'=>-1]+$second], 6), 422);
routeReject(fn()=>$save([$first], 6, ['departure'=>'24:05']), 422);
routeReject(fn()=>$save([['time'=>'24:00']+$first], 6), 422);
routeReject(fn()=>$save([['location'=>'']+$second], 6), 422);
routeReject(fn()=>$save([['event_id'=>routeToken(4)]+$second], 6), 422);
routeReject(fn()=>$save([$second], 6, ['route_date'=>'2026-05-14']), 422);
routeReject(fn()=>$save([$first], 6, ['route_date'=>'2026-02-29']), 422);
routeReject(fn()=>$save([$first], 6, ['form_complete'=>'']), 422);
routeReject(fn()=>$save(array_fill(0,81,$first), 6), 422);
routeCheck($before + 1 === $revision($key) && count($read()) === 3, 'validation failures leave project intact');
routeCheck(LcEpCampaignRoute::planner($other, $day)['route_stops'] === [], 'independent scope');
$editEvent = ['revision'=>$revision($key), 'request_id'=>routeToken(7), 'id'=>routeToken(3)];
routeReject(fn()=>LcEpPollStore::saveEvent($key, ['end'=>'2026-05-11']+$editEvent+$event),422);
LcEpPollStore::saveEvent($key,['title'=>'Otwarta debata']+$editEvent+$event);
$workspace = LcEpCampaignRoute::planner($key,$day);
routeCheck($workspace['events'][0]['title'] === 'Otwarta debata' && $workspace['route_stops'][1]['event_id'] === routeToken(3),
    'reference follows event rename');
routeCheck($workspace['budget']['items'] === 1, 'stops do not affect event budget');
$save([['position'=>30, 'time'=>'']+$first, ['remove'=>'1']+$second, ['position'=>1]+$third], 8);
routeCheck(array_column($read(),'location') === ['Rynek','Dworzec'], 'reorder and remove');
$db->createCommand()->insert(LcEpPollStore::MEMBER,['campaign_id'=>-$key,'uid'=>22,'role'=>'read']);
App()->user->id = 22;
routeCheck(count($read()) === 2, 'reader sees itinerary');
routeReject(fn()=>$save([$third], 9),403);
App()->user->id = 33;
routeReject(fn()=>$read(),403);
routeReject(fn()=>LcEpCampaignRoute::save($key, []),403);
App()->user->id = 11;
$save([['remove'=>'1']+$first,['remove'=>'1']+$third], 10);
routeCheck($read() === [] && LcEpCampaignRoute::planner($key,$day)['route_days'] === [], 'last stop removes that day');
// Store a route in the old 0.8 list format and apply a preview under a single campaign revision.
$old = [['location'=>'Gdańsk','label'=>'Start','event_id'=>'','time'=>''],
    ['location'=>'Sopot','label'=>'Sala','event_id'=>routeToken(3),'time'=>'12:40'],
    ['location'=>'Gdynia','label'=>'Drukarnia','event_id'=>'','time'=>'']];
$db->createCommand()->insert(LcEpCampaignRoute::TABLE, ['sid'=>$key,'route_day'=>$day,'payload'=>json_encode($old)]);
routeCheck($read() === $old && LcEpCampaignRoute::planner($key,$day)['departure'] === '08:00','0.8 list reads unchanged');
$rev = $revision($key);
LcEpCampaignRoute::applyOrder($key,$day,[0,2,1],$rev,routeToken(70));
LcEpCampaignRoute::applyOrder($key,$day,[0,2,1],$rev,routeToken(70));
routeCheck($revision($key) === $rev+1 && $read() === [$old[0],$old[2],$old[1]],'proposal replay keeps event and time exactly once');
routeReject(fn()=>LcEpCampaignRoute::applyOrder($key,$day,[1,2,0],$revision($key),routeToken(71)),422);
routeReject(fn()=>LcEpCampaignRoute::applyOrder($key,$day,[0,1,2],$rev,routeToken(72)),409);
routeCheck($revision($key) === $rev+1,'invalid or stale proposal rolls back');

$secondDay = '2026-05-14';
$legacyList = [['location'=>'Gdynia'], ['location'=>'Nieustalony adres wydarzenia']];
$db->createCommand()->insert(LcEpCampaignRoute::TABLE,
    ['sid'=>$key, 'route_day'=>$secondDay, 'payload'=>json_encode($legacyList)]);
$db->createCommand()->insert(LcEpCampaignRoute::TABLE,
    ['sid'=>$other, 'route_day'=>'2026-05-16', 'payload'=>json_encode([['location'=>'Gdynia']])]);
$campaignMap = LcEpRoutePlanning::campaignMap(LcEpCampaignRoute::planner($key,$day));
routeCheck(array_column($campaignMap['days'],'day') === [$day,$secondDay], 'Overview contains only this campaign’s days');
routeCheck($campaignMap['days'][1] === ['day'=>$secondDay, 'first'=>4, 'last'=>4, 'total'=>2],
    'Legacy and current itineraries, missing coordinates and map numbering across days');
routeCheck(!$campaignMap['map']['paths'] && !$campaignMap['map']['tiles'], 'Campaign overview stays local and keeps days independent');
echo "OK — itinerary scope, authorization, dates, event links, ordering, deletion, retries and concurrency\n";
