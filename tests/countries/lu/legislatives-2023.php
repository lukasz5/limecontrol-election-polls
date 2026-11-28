<?php
// SPDX-License-Identifier: GPL-2.0-or-later

use LimeControlElectionPolls\Countries\LU\Legislative2023;

$root = dirname(__DIR__, 3);
require $root . '/LimeControlElectionPolls/src/Countries/LU/Legislative2023.php';

function checkSame($expected, $actual, string $label): void
{
    if ($expected !== $actual) {
        throw new RuntimeException("LU 2023 – {$label}\nAttendu : " . json_encode($expected)
            . "\nReçu : " . json_encode($actual));
    }
}

$result = Legislative2023::import();
$areas = $result['territoires'];
checkSame('2023-10-08', $result['date'], 'date du scrutin');
checkSame(['LU', 'LU:CENTRE', 'LU:EST', 'LU:NORD', 'LU:SUD'], array_keys($areas), 'territoires');

// Recensement des votes et répartition définitive dans les quatre procès-verbaux officiels.
// Colonnes : bulletins comptabilisés, blancs, nuls, valables, suffrages valables, mandats.
$officialDistricts = [
    'LU:CENTRE' => [68615, 1578, 2923, 64114, 1255820, 21], // PDF pp. 2, 16
    'LU:EST' => [35609, 898, 1227, 33484, 226107, 7],       // PDF pp. 3, 5
    'LU:NORD' => [47483, 1681, 1889, 43913, 377404, 9],     // PDF pp. 2, 7
    'LU:SUD' => [98327, 3748, 4747, 89832, 1904069, 23],    // PDF pp. 2, 7
];
foreach ($officialDistricts as $code => $expected) {
    checkSame('LU', $areas[$code]['parent'], "{$code} parent");
    checkSame($expected, array_merge(array_values($areas[$code]['decompte']), [$areas[$code]['mandats']]), $code);
}

// Les sièges des listes par circonscription, d'après les pages indiquées ci-dessus.
$officialDistrictSeats = [
    'LU:CENTRE' => ['LSAP' => 3, 'DP' => 6, 'déi gréng' => 2, 'CSV' => 7, 'déi Lénk' => 1, 'ADR' => 1, 'PIRATEN' => 1],
    'LU:EST' => ['LSAP' => 1, 'DP' => 2, 'CSV' => 3, 'ADR' => 1],
    'LU:NORD' => ['LSAP' => 1, 'DP' => 2, 'CSV' => 4, 'ADR' => 1, 'PIRATEN' => 1],
    'LU:SUD' => ['LSAP' => 6, 'DP' => 4, 'déi gréng' => 2, 'CSV' => 7, 'déi Lénk' => 1, 'ADR' => 2, 'PIRATEN' => 1],
];
foreach ($officialDistrictSeats as $code => $expected) {
    checkSame($expected, $areas[$code]['mandatsParListe'], "{$code} mandats par liste");
}

// Service information et presse du gouvernement, Le gouvernement du Grand-Duché de Luxembourg – 2023,
// tableau « répartition des sièges au sein de la Chambre des députés », colonne 2023.
$officialNationalSeats = [
    'CSV' => 21, 'DP' => 14, 'LSAP' => 11, 'ADR' => 5, 'déi gréng' => 4, 'PIRATEN' => 3, 'déi Lénk' => 2,
    'FOKUS.' => 0, 'LIBERTÉ – FRÄIHEET!' => 0, 'KPL' => 0, 'déi Konservativ' => 0, 'VOLT' => 0,
];
$actualNationalSeats = $areas['LU']['mandatsParListe'];
ksort($officialNationalSeats);
ksort($actualNationalSeats);
checkSame($officialNationalSeats, $actualNationalSeats, 'répartition nationale par liste');
checkSame(60, $areas['LU']['mandats'], 'mandats au niveau national');
checkSame([250034, 7905, 10786, 231343, 3763400], array_values($areas['LU']['decompte']), 'somme nationale');

$example = file_get_contents($root . '/LimeControlElectionPolls/data/countries/lu/legislatives-2023.json');
checkSame($result, json_decode($example, true, 512, JSON_THROW_ON_ERROR), 'exemple JSON versionné');
echo "LU 2023 – quatre procès-verbaux et répartition nationale vérifiés.\n";
