<?php
// SPDX-License-Identifier: GPL-2.0-or-later

use LimeControlElectionPolls\Countries\DK\Folketingsvalg2022;

require_once __DIR__ . '/../../../LimeControlElectionPolls/src/Countries/DK/Folketingsvalg2022.php';

if ($argc !== 2) {
    fwrite(STDERR, "Usage: php scripts/countries/dk/import.php <DST XML directory>\n");
    exit(2);
}

try {
    $data = Folketingsvalg2022::import($argv[1]);
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
} catch (RuntimeException | JsonException $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
