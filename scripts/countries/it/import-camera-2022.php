<?php
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

use LimeControlElectionPolls\Countries\IT\Camera2022Import;

require __DIR__ . '/../../../LimeControlElectionPolls/src/Countries/IT/Camera2022Import.php';

if ($argc !== 2) {
    fwrite(STDERR, "Uso: php scripts/countries/it/import-camera-2022.php ItaliaVotiListeCIRC.csv\n");
    exit(2);
}

try {
    $data = Camera2022Import::fromCsv($argv[1]);
    echo json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
} catch (RuntimeException | JsonException $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
