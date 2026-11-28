<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__.'/../LimeControlElectionPolls/src/CampaignCountries.php';
require_once __DIR__.'/../LimeControlElectionPolls/src/RouteMap.php';
function verifyWorldMap($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
}
foreach (array_keys(LcEpCampaignCountries::names()) as $country) {
    $empty = LcEpRouteMap::build([], [], false, [], $country);
    verifyWorldMap($empty['borders'] && !$empty['markers'] && !$empty['tiles'], $country.' offline map for an empty route');
    verifyWorldMap(strpos(LcEpRouteMap::svg($empty), 'https://') === false, $country.' SVG without network resources');
}
$shape = LcEpRouteMap::country('US');
verifyWorldMap(isset($shape['regions']['USB'], $shape['regions']['USK'], $shape['regions']['USH']), 'Contiguous US, Alaska and Hawaii');
verifyWorldMap($shape['view'] === $shape['regions']['USB']['view'], 'US starts with contiguous states');
$shape = LcEpRouteMap::country('FR');
verifyWorldMap(isset($shape['regions']['GUF'], $shape['regions']['REU']), 'French overseas regions');
$points = [['lat'=>52, 'lon'=>179.5], ['lat'=>52, 'lon'=>-179.5]];
$map = LcEpRouteMap::build($points, [0,1], true, [], 'US');
verifyWorldMap($map['view']['z'] >= 8 && count($map['markers']) === 2, 'Short dateline arc');
$columns = [];
foreach ($map['tiles'] as $tile) {
    [$z,$x,$y] = array_map('intval', explode('/', $tile['tile']));
    verifyWorldMap($x >= 0 && $x < (2 ** $z) && $y >= 0 && $y < (2 ** $z), 'Valid wrapped tile address');
    $columns[] = $x;
}
verifyWorldMap(in_array(0,$columns,true) && in_array(2 ** $map['view']['z']-1,$columns,true), 'Both sides of the date line');
$all = LcEpRouteMap::build($points, [0,1], false, [], 'US', false);
verifyWorldMap(!$all['paths'], 'Independent campaign days are never drawn as a journey');
echo "OK — all 29 offline maps, overseas regions, date-line routes and tiles.\n";
