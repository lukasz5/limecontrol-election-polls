<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/../LimeControlElectionPolls/src/ExtraElectionMap.php';
require_once __DIR__ . '/../LimeControlElectionPolls/src/ElectionMapUnit.php';

function medCheck(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}

function medLocate(array $areas, float $lon, float $lat): array
{
    $inside = [];
    foreach ($areas as $code=>$area) {
        $unit = new LcepElectionMapUnit($area['polygons']);
        if ($unit->locate(['lon'=>$lon, 'lat'=>$lat]) === 1) $inside[] = $code;
    }
    return $inside;
}

$mt = LcepExtraElectionMap::layer('MT', 'general-election-2022')['features'];
medCheck(count($mt) === 13 && !isset($mt['MT']), '13 historical constituencies');
$archive = json_decode(file_get_contents(__DIR__ . '/../LimeControlElectionPolls/data/countries/mt/general-election-2022.json'), true);
medCheck(array_sum(array_column($archive['districts'], 'valid_votes')) === 295248, 'Country valid votes');
foreach ($archive['districts'] as $row) {
    $values = $mt[$row['code']]['values'];
    medCheck(abs(array_sum($values)-100) < 1e-9, $row['code']);
    foreach ($row['first_preferences'] as $key=>$votes) {
        $name = $archive['first_preference_labels'][$key];
        // All zeros in the 2022 summary are padded non-entries of Volt or independents.
        if ($votes === 0) {
            medCheck(!array_key_exists($name, $values), 'Non-contest shown as zero '.$name.' '.$row['code']);
            continue;
        }
        medCheck(abs($values[$name] - 100*$votes/$row['valid_votes']) < 1e-10, $row['code'].' '.$key);
    }
}
$anchors = [
    // Sites I99 and I81, Malta Communications Authority spatial measurements, Q1 2023.
    [5, 14.47820564, 35.86406553], [11, 14.41296544, 35.93504111],
    [6, 14.48894, 35.86034], [12, 14.411, 35.9484], // Parent towns of the two exclaves
    [7, 14.367, 35.918], [1, 14.514, 35.898], [10, 14.454, 35.937], [12, 14.443, 35.914],
    [4, 14.516, 35.872], [7, 14.44, 35.872], [13, 14.337, 36.014], [2, 14.522, 35.886],
    [3, 14.565, 35.861], [8, 14.4615, 35.8979], [9, 14.4913, 35.8972],
];
foreach ($anchors as [$number,$lon,$lat]) {
    medCheck(medLocate($mt, $lon, $lat) === [sprintf('MT-D%02d', $number)], "MT $number, $lon, $lat");
}
$gr = LcepExtraElectionMap::layer('GR', '2023-06-25-areios-pagos')['features'];
medCheck(array_keys($gr) === ['GR:D:05'], 'Only Athens A has constituency results');
medCheck(abs($gr['GR:D:05']['values']['ΝΕΑ ΔΗΜΟΚΡΑΤΙΑ'] - 100*94811/219107) < 1e-10, 'Athens valid votes');
medCheck(abs(array_sum($gr['GR:D:05']['values'])-100) < 1e-9, 'Athens complete list results');
medCheck(medLocate($gr, 23.728, 37.978) === ['GR:D:05'], 'Central Athens');
medCheck(medLocate($gr, 23.6465, 37.9421) === [], 'Piraeus is outside Athens A');
medCheck(LcepMediterraneanElectionMap::layer('MT','parliament-2026') === null, 'Unknown election');
echo "OK — Malta 13 okręgów, 295 248 ważnych głosów, obie enklawy i Ateny A (219 107 głosów).\n";
