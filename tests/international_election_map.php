<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/../LimeControlElectionPolls/src/InternationalElectionMap.php';
require_once __DIR__ . '/../LimeControlElectionPolls/src/ElectionMapCanvas.php';
require_once __DIR__ . '/../LimeControlElectionPolls/src/ElectionMapUnit.php';

function checkInternationalLayer($condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$expected = ['AT'=>9,'BE'=>11,'BG'=>26,'CH'=>26,'CZ'=>14,'DK'=>10,'ES'=>52,'FI'=>13,
    'FR'=>106,'HR'=>21,'HU'=>20,'IE'=>43,'IT'=>27,'LT'=>59,'NL'=>19,'PT'=>20,'RO'=>3,'SE'=>29,'SK'=>8];
$excluded = ['AT'=>['AT:G1A000'], 'BG'=>['BG:MIR:16','BG:MIR:23','BG:ABROAD'], 'CZ'=>['CZ:ZAHRANICI'],
    'FR'=>['FR:ZZ'], 'HR'=>['HR:inozemstvo'], 'IT'=>['IT:C:27'], 'LT'=>['LT:M:57'],
    'NL'=>['NL:K12'], 'PT'=>['PT:AR:21','PT:AR:22'], 'SK'=>['SK:CU']];
foreach ($expected as $country=>$count) {
    foreach (array_keys(LcepCampaignCountries::contests($country)) as $contest) {
        $layer = LcepInternationalElectionMap::layer($country, $contest);
        checkInternationalLayer(count($layer['features']) === $count, "$country coverage");
        checkInternationalLayer(filter_var($layer['source'], FILTER_VALIDATE_URL) && strlen($layer['attribution']) > 15, "$country provenance");
        foreach ($excluded[$country] ?? [] as $code) {
            checkInternationalLayer(!isset($layer['features'][$code]), "Unexpected geometry for $code");
        }
        foreach ($layer['features'] as $code=>$feature) {
            checkInternationalLayer($feature['name'] !== '' && $feature['values'] && $feature['polygons'], "$country/$code empty");
            foreach ($feature['polygons'] as $polygon) {
                foreach ($polygon as $ring) {
                    checkInternationalLayer(count($ring) >= 4 && $ring[0] === end($ring), "Unclosed ring $code");
                    foreach ($ring as [$lon,$lat]) checkInternationalLayer(abs($lon)<=180 && abs($lat)<=90, "Bad WGS84 coordinate $code");
                }
            }
            foreach ($feature['values'] as $value) checkInternationalLayer(is_numeric($value) && $value>=0 && $value<=100, "Bad share $code");
            if ($country !== 'ES') checkInternationalLayer(abs(array_sum($feature['values'])-100) < 0.051, "Bad denominator $code");
        }
    }
}
$es = LcepInternationalElectionMap::layer('ES','congreso-2023')['features']['ES:01'];
checkInternationalLayer(abs($es['values']['Frekwencja']-100*170538/260214)<1e-9, 'Spanish district turnout');
$fr1 = LcepInternationalElectionMap::layer('FR','president-2022-1')['features']['FR:01'];
$fr2 = LcepInternationalElectionMap::layer('FR','president-2022-2')['features']['FR:01'];
checkInternationalLayer($fr1['values']['Emmanuel MACRON'] === 27.69 && count($fr2['values'])===2 && $fr2['values'] !== $fr1['values'], 'France round boundaries and shares');
$ch = LcepInternationalElectionMap::layer('CH','nationalrat-2023')['features']['CH:K:01'];
checkInternationalLayer($ch['values']['FDP / PLR'] === 12.45, 'Swiss published Parteistärke');
$lt = LcepInternationalElectionMap::layer('LT','presidential-2024-r1')['features']['LT:M:1'];
checkInternationalLayer(abs($lt['values']['ANDRIUS MAZURONIS']-100*115/9178)<1e-9,'Lithuanian votes including post');
checkInternationalLayer(LcepInternationalElectionMap::layer('FI','eduskuntavaalit-2031') === null, 'Never reuse a map for another election');
checkInternationalLayer(LcepInternationalElectionMap::layer('../FI','eduskuntavaalit-2023') === null, 'Country allowlist');
// The same geographic query that counts a stop must work in overseas territories
// and must exclude a stop on the other side of the French/Dutch land boundary.
foreach ([
    ['FR','FR:ZA',-61.663,16.044], ['FR','FR:ZP',-149.42,-17.66], ['FR','FR:ZX',-63.046,18.084],
    ['FR',null,-63.054,18.027], ['PT','PT:AR:19',-25.48,37.77], ['PT','PT:AR:20',-16.94,32.75],
    ['ES','ES:35',-15.59,27.96], ['NL','NL:K20',-68.275,12.18], ['FI','FI:V:05',19.95,60.17],
    ['IE','IE:dublin-central',-6.268,53.359], ['IT','IT:C:1',7.6868,45.0703],
] as [$iso,$expectedArea,$lon,$lat]) {
    $contest = array_key_first(LcepCampaignCountries::contests($iso));
    $features = LcepInternationalElectionMap::layer($iso, $contest)['features'];
    $point = ['lon'=>$lon,'lat'=>$lat];
    $matches = [];
    foreach ($features as $code=>$feature) {
        if ((new LcepElectionMapUnit($feature['polygons']))->locate($point) === 1) $matches[] = $code;
    }
    checkInternationalLayer($matches === ($expectedArea ? [$expectedArea] : []), "Incorrect territorial assignment at $lon,$lat");
    if ($expectedArea) {
        $canvas = new LcepElectionMapCanvas(LcEpRouteMap::country($iso),$features,[$expectedArea]);
        [$x,$y] = explode(',', $canvas->point($point));
        checkInternationalLayer($x>=0 && $x<=720 && $y>=0 && $y<=400, "Selected territory missing in viewport $expectedArea");
    }
}
echo "OK — regional geometry, archive keys, coverage and vote metrics in 19 countries.\n";
