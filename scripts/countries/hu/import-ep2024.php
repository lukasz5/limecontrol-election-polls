<?php
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

use LimeControlElectionPolls\Countries\HU\Ep2024;

require dirname(__DIR__, 3) . '/LimeControlElectionPolls/src/Countries/HU/Ep2024.php';

if ($argc !== 2) {
    fwrite(STDERR, "Usage: php scripts/countries/hu/import-ep2024.php SOURCE_DIRECTORY\n");
    exit(2);
}

try {
    $result = Ep2024::import($argv[1]);
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'HU EP 2024: ' . $error->getMessage() . "\n");
    exit(1);
}
