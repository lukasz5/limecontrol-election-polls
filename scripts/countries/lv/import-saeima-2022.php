<?php
// SPDX-License-Identifier: GPL-2.0-or-later
declare(strict_types=1);

use LimeControlElectionPolls\Countries\LV\Saeima2022;

require dirname(__DIR__, 3) . '/LimeControlElectionPolls/src/Countries/LV/Saeima2022.php';

if ($argc !== 2) {
    fwrite(STDERR, "Użycie: php scripts/countries/lv/import-saeima-2022.php /ścieżka/departmentresults.json\n");
    exit(2);
}

try {
    $input = @file_get_contents($argv[1]);
    if ($input === false) {
        throw new RuntimeException("Nie można odczytać pliku: {$argv[1]}.");
    }
    echo json_encode(
        Saeima2022::import($input),
        JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ), "\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Import CVK: ' . $error->getMessage() . "\n");
    exit(1);
}
