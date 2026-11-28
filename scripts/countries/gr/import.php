<?php
// SPDX-License-Identifier: GPL-2.0-or-later
declare(strict_types=1);

require_once __DIR__ . '/../../../LimeControlElectionPolls/src/Countries/GR/ParliamentaryResults.php';

if ($argc > 2) {
    fwrite(STDERR, "Usage: php scripts/countries/gr/import.php [source.json]\n");
    exit(2);
}

try {
    $results = LcepGrParliamentaryResults::load($argv[1] ?? LcepGrParliamentaryResults::SAMPLE);
    echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (RuntimeException | JsonException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
