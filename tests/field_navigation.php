<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/../LimeControlElectionPolls/src/FieldNavigation.php';

function navCheck($ok, $what) {
    if (!$ok) throw new RuntimeException($what);
}
function navQuery($url) {
    parse_str(parse_url($url, PHP_URL_QUERY), $params);
    return $params;
}

$stop = ['location'=>'Łódź, ul. A & B #14', 'label'=>'Poufna nazwa', 'time'=>'10:30'];
$links = LcEpFieldNavigation::stopLinks($stop);
$google = navQuery($links['google']);
navCheck($google === ['api'=>'1','destination'=>$stop['location'],'travelmode'=>'driving','dir_action'=>'navigate'], 'Google directions from mobile');
navCheck(navQuery($links['apple']) === ['destination'=>$stop['location'],'mode'=>'driving'], 'Apple directions from mobile');
navCheck(navQuery(LcEpFieldNavigation::stopLinks(['point'=>'52,21; 19,01']+$stop)['google'])['destination'] === '52.21,19.01','explicit point before address');
navCheck(navQuery(LcEpFieldNavigation::stopLinks(['point'=>'999,999']+$stop)['google'])['destination'] === $stop['location'],'invalid point falls back');
navCheck(LcEpFieldNavigation::segments([]) === [],'empty route');
navCheck(LcEpFieldNavigation::segments([$stop]) === [['from'=>0,'to'=>0,'url'=>$links['google']]],'one stop');

foreach ([2,5,6,12,80] as $n) {
    $stops = [];
    for ($i=0; $i<$n; ++$i) $stops[]=['location'=>'Punkt ' . ($i%7)];
    $parts=LcEpFieldNavigation::segments($stops);
    $cursor=0;
    foreach ($parts as $part) {
        $q=navQuery($part['url']);
        $via=isset($q['waypoints']) ? explode('|',$q['waypoints']) : [];
        navCheck(count($via)<=3 && strlen($part['url'])<=2048, 'mobile bounds');
        navCheck($part['from'] === $cursor && $part['to'] > $cursor, 'contiguous legs');
        $points=array_merge([$q['origin']],$via,[$q['destination']]);
        navCheck($points === array_column(array_slice($stops,$cursor,$part['to']-$cursor+1),'location'),'ordered stops and repeated visits');
        $cursor=$part['to'];
    }
    navCheck($cursor===$n-1,'last stop reached');
}
$long = ['location'=>str_repeat('Ł', 300)];
$parts=LcEpFieldNavigation::segments([$long,$long,['location'=>'X']]);
navCheck($parts[0]['url']===null && $parts[0]['to']===1 && $parts[1]['url']!==null,'retain too long two-point leg');
navCheck(LcEpFieldNavigation::stopLinks($long)['google']!==null,'long address can be opened alone');
navCheck(LcEpFieldNavigation::segments([['location'=>'x'],[],['location'=>'y']]) === [
    ['from'=>0,'to'=>1,'url'=>null], ['from'=>1,'to'=>2,'url'=>null]],'no silent shortcut across a missing stop');
$parts=LcEpFieldNavigation::segments([['location'=>'x'],['location'=>'ulica A|B'],['location'=>'y']]);
navCheck(count($parts)===2 && navQuery($parts[0]['url'])['destination']==='ulica A|B','literal separator retained at segment boundary');
echo "OK — mobile navigation, coordinate preference, URL encoding, segment and length limits, repeated stops and missing legs\n";
