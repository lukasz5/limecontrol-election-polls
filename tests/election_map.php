<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/../LimeControlElectionPolls/src/ElectionMapData.php';
require_once __DIR__ . '/../LimeControlElectionPolls/src/ElectionMapCanvas.php';
function checkElectionMap($ok, string $msg): void { if (!$ok) throw new RuntimeException($msg); }

$de = LcepElectionMapData::layer('DE','bundestag-2025');
$area = 'DE:Wahlkreis:001';
checkElectionMap(count($de['features']) === 299 && abs($de['features'][$area]['values']['GRÜNE'] - 100*30595/191894) < 1e-9,'Wahlkreis 001 Zweitstimmen');
checkElectionMap(count(LcepElectionMapData::unitsForArea('DE','bundestag-2025','DE:Land:01',$de['features'])) === 11,'Constituencies in Schleswig-Holstein');
$us = LcepElectionMapData::layer('US','president-2024');
checkElectionMap(count($us['features'])===51 && isset($us['features']['US:DC']) && !isset($us['features']['US:PR']), 'FEC jurisdiction coverage');
$table = LcepElectionMapData::result('US','president-2024','US:AK');
foreach ($table['rows'] as $row) checkElectionMap(abs($us['features']['US:AK']['values'][$row[0]]-$row[2]) <= 0.005001,'Popular vote denominator in Alaska');
$map = new LcepElectionMapCanvas(LcEpRouteMap::country('US'),$us['features'],['US:AK']);
$point = static function ($lon) {return ['label'=>'Alaska','point'=>['lat'=>51.7,'lon'=>$lon]];};
$route = $map->route([$point(179.8),$point(-179.9),['label'=>'Brak','point'=>null],$point(-154)]);
checkElectionMap(count($route['lines'])===1 && count($route['markers'])===3,'Skip unmapped gap');
[$a,$b] = array_map(static function ($v){return (float)explode(',',$v)[0];},explode(' ',$route['lines'][0]));
checkElectionMap(abs($a-$b)<12,'Short path across the date line');
require_once __DIR__ . '/../LimeControlElectionPolls/src/ElectionMapUnit.php';
$region = new LcepElectionMapUnit([[[[179,0],[-178,0],[-178,4],[179,4],[179,0]],
    [[-179.9,1],[-179,1],[-179,2],[-179.9,2],[-179.9,1]]]]);
foreach ([[179.7,2,1],[-179.5,1.5,0],[179,3,-1],[0,2,0]] as [$lon,$lat,$expected]) {
    checkElectionMap($region->locate(['lon'=>$lon,'lat'=>$lat])===$expected,'Cross-dateline polygon with hole and boundary');
}

checkElectionMap(LcepElectionMapData::unitForEvent('DE','bundestag-2025','DE:Land:01',[$area=>$de['features'][$area]])===null,'A single available child does not cover a statewide event');
$point = ['lon'=>179.7,'lat'=>2];
$hit = $region->activity('area',[
    ['points'=>[$point,$point],'unit'=>null],
    ['points'=>[],'unit'=>'area'],
    ['points'=>[['lon'=>0,'lat'=>2]],'unit'=>'area'],
], [['team'=>'Test','date'=>'2024-05-01','stops'=>[
    ['label'=>'In','point'=>$point],['label'=>'Edge','point'=>['lon'=>179,'lat'=>3]],
    ['label'=>'Missing','point'=>null],['label'=>'Out','point'=>['lon'=>0,'lat'=>2]]]]]);
checkElectionMap(count($hit['events'])===2 && count($hit['routes'])===1 && $hit['stops']===1 && $hit['edgeStops']===1 && $hit['missingStops']===1, 'Count unique events, observed stops and ambiguous boundaries');
echo "OK — official 299 German constituencies and 51 US jurisdictions, archived denominators, island geometry and route gaps.\n";
