<?php
// SPDX-License-Identifier: GPL-2.0-or-later

require_once dirname(__DIR__, 3) . '/LimeControlElectionPolls/src/Countries/MT/GeneralElection2022.php';

if ($argc > 2) {
    fwrite(STDERR, "Usage: php scripts/countries/mt/import-2022.php [districts.csv]\n");
    exit(1);
}

try {
    $dataset = LcepMtGeneralElection2022::import($argv[1] ?? __DIR__ . '/2022-districts.csv');
    echo json_encode($dataset, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (RuntimeException | InvalidArgumentException | JsonException $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
