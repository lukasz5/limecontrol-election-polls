<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/../LimeControlElectionPolls/src/ExtraElectionMap.php';
require_once __DIR__ . '/../LimeControlElectionPolls/src/ElectionMapUnit.php';
function checkExtraMap($condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

// Published counts from the country packs. Distinguish valid cards, votes and awarded seats.
$examples = [
    ['EE','riigikogu-2023',12,'EE-RK-01','Eesti Reformierakond',19346,61610],
    ['LV','saeima-2022',5,'LV:1','Jaunā VIENOTĪBA',61137,294095],
    ['LU','legislatives-2023',4,'LU:CENTRE','CSV',7,21],
    ['SI','dz-2022',88,'SI:1001','GIBANJE SVOBODA',5846,16756],
    ['CY','presidential-2023-r1',5,'CY:lefkosia','ΧΡΙΣΤΟΔΟΥΛΙΔΗΣ ΝΙΚΟΣ',46895,154872],
    ['CY','presidential-2023-r2',5,'CY:lefkosia','ΧΡΙΣΤΟΔΟΥΛΙΔΗΣ ΝΙΚΟΣ',77558,153342],
];
// Town centres, including Varakļāni (2022 transition), and three distinct parts of Tallinn.
$anchors = [
    'LV'=>[['LV:1',24.105,56.95],['LV:2',26.76,56.61],['LV:3',27.33,56.51],['LV:4',21.03,56.51],['LV:5',23.72,56.651]],
    'EE'=>[['EE-RK-01',24.637,59.428],['EE-RK-02',24.755,59.431],['EE-RK-03',24.689,59.387],['EE-RK-10',26.72,58.38],['EE-RK-07',28.18,59.38]],
    'LU'=>[['LU:CENTRE',6.13,49.61],['LU:SUD',5.98,49.495],['LU:EST',6.42,49.81],['LU:NORD',5.93,49.97]],
    'CY'=>[['CY:lefkosia',33.366,35.17],['CY:ammochostos',33.98,35.03],['CY:larnaka',33.62,34.91],['CY:lemesos',33.04,34.68],['CY:pafos',32.42,34.78]],
    'SI'=>[['SI:1001',14.055,46.435]],
];
// A line segment shared by two published districts in each country's geometry.
$seams = [
    'SI'=>['SI:2006','SI:2009',13.59715,45.81947,13.68247,45.81615],
    'EE'=>['EE-RK-06','EE-RK-07',26.76120,59.23952,26.82880,59.25906],
    'LU'=>['LU:EST','LU:NORD',6.25468,49.83013,6.27146,49.84109],
    'LV'=>['LV:2','LV:5',26.56144,56.59644,26.48913,56.59970],
    'CY'=>['CY:ammochostos','CY:larnaka',33.68411,35.06049,33.66698,35.05864],
];
foreach ($examples as [$country,$contest,$expected,$code,$label,$votes,$total]) {
    $layer = LcepExtraElectionMap::layer($country, $contest);
    $features = $layer['features'];
    checkExtraMap(count($features) === $expected, 'Coverage '.$country);
    checkExtraMap(abs($features[$code]['values'][$label] - 100.0*$votes/$total) < 1e-9, 'Archive denominator '.$contest);
    foreach ($features as $area=>$feature) {
        checkExtraMap(abs(array_sum($feature['values']) - 100.0) < 1e-8, 'Incomplete results '.$area);
        foreach ($feature['polygons'] as $polygon) foreach ($polygon as $ring) {
            checkExtraMap(count($ring) >= 4 && $ring[0] === end($ring), 'Unclosed polygon '.$area);
        }
    }
    foreach ($anchors[$country] as [$area,$lon,$lat]) {
        $unit = new LcepElectionMapUnit($features[$area]['polygons']);
        checkExtraMap($unit->locate(['lon'=>$lon,'lat'=>$lat]) === 1, 'Misplaced boundary '.$area);
    }
    [$first,$second,$x1,$y1,$x2,$y2] = $seams[$country];
    $length = hypot($x2-$x1, $y2-$y1);
    $left = new LcepElectionMapUnit($features[$first]['polygons']);
    $right = new LcepElectionMapUnit($features[$second]['polygons']);
    foreach ([-0.00002,0,0.00002] as $offset) {
        $point = ['lon'=>($x1+$x2)/2 - $offset*($y2-$y1)/$length, 'lat'=>($y1+$y2)/2 + $offset*($x2-$x1)/$length];
        $actual = [$left->locate($point),$right->locate($point)];
        $expected = $offset == 0 ? [-1,-1] : ($offset < 0 ? [1,0] : [0,1]);
        checkExtraMap($actual === $expected, 'Ambiguous or broken shared edge '.$country);
    }
    if ($country === 'LU') {
        $owners = [];
        foreach ($features as $area=>$feature) {
            $region = new LcepElectionMapUnit($feature['polygons']);
            if ($region->locate(['lon'=>6.1534819764,'lat'=>49.5534313566]) === 1) $owners[] = $area;
        }
        checkExtraMap($owners === ['LU:CENTRE'], 'Previously overlapping Centre–Sud point belongs to just one district');
    }
    if ($country === 'CY') checkExtraMap(!isset($features['CY:abroad']), 'Overseas votes must remain separate');
}
checkExtraMap(LcepExtraElectionMap::layer('EE','riigikogu-1999') === null, 'Missing historical geometry was accepted');
echo "OK — CY, EE, LU, LV, SI. Election-date coverage, geographic anchors and official denominators for six elections/rounds.\n";
