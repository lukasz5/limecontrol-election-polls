<?php
// SPDX-License-Identifier: GPL-2.0-or-later

require_once __DIR__ . '/../../../LimeControlElectionPolls/src/Countries/ES/Congreso2023Catalog.php';

function expectEsResult($expected, $actual, string $label): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($label . ': ' . json_encode($actual, JSON_UNESCAPED_UNICODE));
    }
}

$data = LcepEsCongreso2023Catalog::load();
$districts = $data['constituencies'];
expectEsResult('Congreso de los Diputados', $data['election']['chamber'], 'Cámara');
expectEsResult('Junta Electoral Central', $data['source']['authority'], 'Autoridad');
expectEsResult('BOE-A-2023-18907', $data['source']['document'], 'Documento');
expectEsResult(122202, $data['source']['page'], 'Página del Cuadro I');

$keys = ['electores', 'votantes', 'votos_validos', 'votos_a_candidaturas', 'votos_en_blanco', 'votos_nulos'];
// Independent reference values from Cuadro I, BOE page 122202, in published column order.
$reference = [
    'ES'    => ['Total estatal', 37469458, 24952447, 24688087, 24487414, 200673, 264360],
    'ES:01' => ['Araba/Álava', 260214, 170538, 169107, 168385, 722, 1431],
    'ES:28' => ['Madrid', 5224561, 3639500, 3608673, 3579713, 28960, 30827],
    'ES:51' => ['Ceuta', 63310, 33674, 33321, 32993, 328, 353],
    'ES:52' => ['Melilla', 61118, 27649, 27349, 27096, 253, 300],
];
foreach ($reference as $code => $expected) {
    $row = $code === 'ES' ? $data['national'] : $districts[$code];
    expectEsResult($expected[0], $row['name'], $code);
    expectEsResult(array_combine($keys, array_slice($expected, 1)), $row['counts'], $code);
}

expectEsResult(
    array_map(static fn (int $code): string => sprintf('ES:%02d', $code), range(1, 52)),
    array_keys($districts),
    'CPRO'
);
$sum = array_fill_keys($keys, 0);
foreach ($districts as $code => $district) {
    expectEsResult('ES', $district['parent'], $code);
    $type = in_array($code, ['ES:51', 'ES:52'], true) ? 'ciudad_autonoma' : 'provincia';
    expectEsResult($type, $district['territory_type'], $code);
    $counts = $district['counts'];
    expectEsResult($keys, array_keys($counts), $code);
    expectEsResult($counts['votantes'], $counts['votos_validos'] + $counts['votos_nulos'], $code);
    expectEsResult($counts['votos_validos'], $counts['votos_a_candidaturas'] + $counts['votos_en_blanco'], $code);
    foreach ($counts as $key => $value) {
        $sum[$key] += $value;
    }
}
expectEsResult(array_combine($keys, array_slice($reference['ES'], 1)), $sum, 'Suma de las 52 circunscripciones');
echo "ES: Cuadro I verificado para España y 52 circunscripciones.\n";
