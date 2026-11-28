<?php
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/LimeControlElectionPolls/src/Countries/SI/Dz2022Import.php';

if ($argc !== 2) {
    fwrite(STDERR, "Usage: php scripts/countries/si/import-dz-2022.php DVK_DATA_JSON\n");
    exit(2);
}

try {
    $json = is_file($argv[1]) && is_readable($argv[1]) ? file_get_contents($argv[1]) : false;
    if ($json === false) {
        throw new RuntimeException('Cannot read the local DVK data file.');
    }

    $dataset = LcepSiDz2022Import::fromJson($json);
    echo json_encode($dataset, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
