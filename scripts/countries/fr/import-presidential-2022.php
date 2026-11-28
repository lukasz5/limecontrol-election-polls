<?php
// SPDX-License-Identifier: GPL-2.0-or-later

require_once __DIR__ . '/../../../LimeControlElectionPolls/src/Countries/FR/Presidential2022.php';

use LimeControlElectionPolls\Countries\FR\Presidential2022;

if ($argc !== 3) {
    fwrite(STDERR, "Usage: php $argv[0] PREMIER_TOUR.txt SECOND_TOUR.txt > presidential-2022.json\n");
    exit(2);
}
try {
    $results = Presidential2022::import($argv[1], $argv[2]);
    echo json_encode($results, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), "\n";
} catch (RuntimeException | JsonException $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
