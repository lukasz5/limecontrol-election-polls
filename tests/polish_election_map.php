<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/../LimeControlElectionPolls/src/PolishElectionMap.php';

function verifyPolishMap($condition, $message)
{
    if (!$condition) throw new RuntimeException($message);
}

/** Ray crossing used inside named areas and applied separately to exteriors and holes. */
function ringContainsPoint(array $ring, $x, $y): bool
{
    $inside = false;
    for ($i = 0, $j = count($ring)-1; $i < count($ring); $j = $i++) {
        [$ax,$ay] = $ring[$i];
        [$bx,$by] = $ring[$j];
        if (($ay > $y) !== ($by > $y) && $x < ($bx-$ax)*($y-$ay)/($by-$ay)+$ax) $inside = !$inside;
    }
    return $inside;
}

function districtsAt(array $features, $x, $y): array
{
    $matches = [];
    foreach ($features as $id=>$area) {
        foreach ($area['polygons'] as $rings) {
            $contains = ringContainsPoint($rings[0], $x, $y);
            foreach (array_slice($rings, 1) as $hole) {
                if ($contains && ringContainsPoint($hole, $x, $y)) $contains = false;
            }
            if ($contains) {
                $matches[] = $id;
                break;
            }
        }
    }
    return $matches;
}

foreach ([2018,2024] as $year) {
    $map = LcepPolishElectionMap::layer('sejmik-' . $year);
    $areas = $map['features'];
    verifyPolishMap(count($areas) === 85 && count(array_unique(array_column($areas,'name'))) === 85, 'Complete, unambiguous district labels');
    $total = 0;
    foreach ($areas as $code=>$area) {
        $row = LcepPkwCatalog::area($year, $code);
        $total += $row['valid_votes'];
        verifyPolishMap(count($area['values']) === count($row['committees']), 'Present lists, including zero votes');
        verifyPolishMap(abs(array_sum($area['values'])-100) < 1e-8, 'Percentages sum to 100 in ' . $code);
        foreach ($area['polygons'] as $rings) {
            foreach ($rings as $ring) {
                verifyPolishMap(count($ring) >= 4 && $ring[0] === end($ring), 'Closed ring');
                foreach ($ring as [$lon,$lat]) verifyPolishMap($lon > 13 && $lon < 25 && $lat > 48 && $lat < 56, 'Polish WGS84 bounds');
            }
        }
    }
    verifyPolishMap($total === ($year === 2018 ? 15433536 : 14417065), 'Official valid vote total');
    foreach ([
        ['Śródmieście',21.0120,52.2297,'D:14:1'], ['Wola',20.9550,52.236,'D:14:2'],
        ['Praga-Północ',21.035,52.258,'D:14:3'], ['Gdańsk',18.648,54.349,'D:22:3'],
        ['Miechów',20.028,50.357,$year === 2018 ? 'D:12:2' : 'D:12:1'],
    ] as [$place,$lon,$lat,$expected]) {
        verifyPolishMap(districtsAt($areas,$lon,$lat) === [$expected], $place . ' ' . $year);
    }
    $warsaw = $areas['D:14:1']['values'];
    $list = $year === 2018 ? 'KOMITET WYBORCZY PARTII RAZEM' : 'KKW KOALICJA OBYWATELSKA';
    $percent = $year === 2018 ? 100*8446/302887 : 100*131121/261250;
    verifyPolishMap(abs($warsaw[$list]-$percent) < 1e-9, 'Reference result including its valid-vote denominator');
    unset($areas,$map);
}
echo "OK — 85 PKW districts in both elections, exact vote totals, Warsaw boroughs and Miechów redistricting.\n";
