<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/../LimeControlElectionPolls/src/RouteGeography.php';

function geographyCheck($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}
function geographyReject(callable $action) {
    try {
        $action();
    } catch (DomainException $error) {
        return;
    }
    throw new RuntimeException('Expected invalid input to be rejected.');
}

$gdansk = ['location'=>'Gdańsk'];
$sopot = ['location'=>'SoPoT'];
$unmapped = ['location'=>'Sala przy rynku'];
geographyCheck(LcEpRouteGeography::point($gdansk) === ['lat'=>54.35227,'lon'=>18.64912], 'Offline Gdańsk');
geographyCheck(LcEpRouteGeography::point(['location'=>'Warszawa'])['lat'] === 52.22977, 'Polish locality name');
geographyCheck(LcEpRouteGeography::point(['location'=>'Marki']) === null, 'Ambiguous town name');
geographyCheck(LcEpRouteGeography::point($unmapped) === null, 'Unmapped location');
geographyCheck(LcEpRouteGeography::point($gdansk, 'US') === null, 'A foreign campaign never substitutes a Polish place');
geographyCheck(LcEpRouteGeography::matrix([$gdansk,$sopot], false, 'DE')['matrix'][0][1] === null,
    'The distance matrix uses the campaign country');
geographyCheck(LcEpRouteGeography::point(['location'=>'Berlin','point'=>'52.52,13.405'], 'DE') === ['lat'=>52.52,'lon'=>13.405],
    'Explicit points work worldwide');
geographyCheck(LcEpRouteGeography::point(['location'=>'Gdańsk, ulica testowa 25']) === null, 'No city fallback for addresses');
geographyCheck(LcEpRouteGeography::coordinates('') === null, 'Blank legacy point');
geographyCheck(LcEpRouteGeography::coordinates('52,5; 21,01') === ['lat'=>52.5,'lon'=>21.01], 'Polish decimal notation');
geographyCheck(LcEpRouteGeography::point($gdansk + ['point'=>'0,0']) === ['lat'=>0.0,'lon'=>0.0], 'Explicit coordinates override gazetteer');
geographyCheck(LcEpRouteGeography::point(['location'=>' 52.5, 21.01 ']) === ['lat'=>52.5,'lon'=>21.01], 'Point in legacy address field');
foreach (['Q','NaN,0','0,INF','91,10','45,181','52.5,1.9e1','52,23,21,01'] as $bad) {
    geographyReject(static function () use ($bad) { LcEpRouteGeography::coordinates($bad); });
}
$stops = [$gdansk,$sopot,$unmapped,$gdansk];
$local = LcEpRouteGeography::matrix($stops);
$matrix = $local['matrix'];
geographyCheck($local['source'] === 'estimate' && count($matrix) === 4, 'Model metadata');
geographyCheck(abs($matrix[0][1]['meters'] - 14956.66) < 0.1 && abs($matrix[0][1]['seconds'] - 1196.53) < 0.1, 'Offline constants/coordinate order');
geographyCheck($matrix[0][1] === $matrix[1][0], 'Symmetric model');
geographyCheck($matrix[0][3] === ['meters'=>0.0,'seconds'=>0.0], 'Coincident points');
geographyCheck($matrix[2][0] === null && $matrix[0][2] === null && $matrix[2][2] === null, 'Missing points never treated as zero');
geographyCheck(LcEpRouteGeography::matrix([])['matrix'] === [], 'Empty itinerary');
geographyCheck(count(LcEpRouteGeography::matrix(array_fill(0,80,$gdansk))['matrix'][79]) === 80, '80 stops');
geographyReject(static function () use ($gdansk) { LcEpRouteGeography::matrix(array_fill(0,81,$gdansk)); });
putenv('LCEP_OSRM_URL');
geographyCheck(!LcEpRouteGeography::roadAvailable(), 'No provider by default');
geographyReject(static function () use ($stops) { LcEpRouteGeography::matrix($stops,true); });
foreach (['file:///tmp', 'http://a:b@provider', 'https://example.invalid/route?URL=another', 'https://host/route#part'] as $bad) {
    putenv('LCEP_OSRM_URL=' . $bad);
    geographyCheck(!LcEpRouteGeography::roadAvailable(), 'Reject invalid provider URL');
}
putenv('LCEP_OSRM_URL');
echo "OK — offline Polish places, WGS84, missing and ambiguous locations, model distances and provider configuration.\n";
