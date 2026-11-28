<?php
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

use LimeControlElectionPolls\Countries\IT\Camera2022Import;

$root = dirname(__DIR__, 3);
require $root . '/LimeControlElectionPolls/src/Countries/IT/Camera2022Import.php';

function expectItCamera($actual, $expected, string $label): void
{
    if ($actual !== $expected) {
        throw new RuntimeException("$label: " . var_export($actual, true));
    }
}

$fixture = $argv[1] ?? __DIR__ . '/ItaliaVotiListeCIRC.csv';
$result = Camera2022Import::fromCsv($fixture);
$example = file_get_contents($root . '/LimeControlElectionPolls/data/countries/it/camera-2022.json');
expectItCamera($result, json_decode($example, true, 512, JSON_THROW_ON_ERROR), 'Esempio JSON');

$districts = array_column($result['circoscrizioni'], null, 'numero');
expectItCamera(array_keys($districts), array_merge(range(1, 26), [28]), 'Circoscrizioni plurinominali');
expectItCamera($districts[28]['nome'], 'TRENTINO-ALTO ADIGE/SÜDTIROL', 'Denominazione della fonte');

// Giunta delle elezioni, 24 giugno 2025, Tabella 1, pag. 69, riga TOTALI NAZIONALI.
$national = $result['riepilogo_nazionale'];
$official = [
    'sezioni' => 61414,
    'elettori' => 46253014,
    'votanti' => 29414782,
    'voti_validi' => 28102222,
    'schede_bianche' => 492664,
    'schede_e_voti_nulli' => 819896,
];
expectItCamera(array_intersect_key($national, $official), $official, 'Tabella 1, totali nazionali');

// Tabelle E1 ed E2, cifre elettorali nazionali di lista.
$officialLists = ['FDI' => 7325018, 'LEGA' => 2456909, 'FI' => 2278587, 'PD-IDP' => 5370857];
expectItCamera(
    array_intersect_key($national['cifre_elettorali_di_lista'], $officialLists),
    $officialLists,
    'Tabelle E1 ed E2, liste'
);

// Tabella A, totale Piemonte 1. Tabella B1, cifra elettorale FDI per Piemonte 1.
expectItCamera($districts[1]['voti_validi'], 1092052, 'Tabella A, Piemonte 1');
expectItCamera($districts[1]['cifre_elettorali_di_lista']['FDI'], 260538, 'Tabella B1, Piemonte 1');

// Removing a district must reject an output even if its published TOTALE remains available.
$incomplete = tempnam(sys_get_temp_dir(), 'lcep-it-');
try {
    $rows = file($fixture);
    unset($rows[1]);
    file_put_contents($incomplete, implode('', $rows));
    try {
        Camera2022Import::fromCsv($incomplete);
        throw new LogicException('CSV incompleto accettato.');
    } catch (RuntimeException $error) {
        expectItCamera($error->getMessage(), 'Riepilogo nazionale incompleto.', 'CSV incompleto');
    }
} finally {
    unlink($incomplete);
}

echo "Camera 2022: concordanza con le tabelle della Giunta delle elezioni verificata.\n";
