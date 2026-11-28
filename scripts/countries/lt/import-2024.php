<?php
// SPDX-License-Identifier: GPL-2.0-or-later

use LimeControlElectionPolls\Countries\LT\PresidentialResults;

require dirname(__DIR__, 3) . '/LimeControlElectionPolls/src/Countries/LT/PresidentialResults.php';

if ($argc !== 3) {
    fwrite(STDERR, "Usage: php import-2024.php VN_1504_1_2070.csv VN_1504_2_2068.csv\n");
    exit(2);
}

try {
    $results = PresidentialResults::import2024($argv[1], $argv[2]);
    echo json_encode($results, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), "\n";
} catch (RuntimeException | JsonException $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
