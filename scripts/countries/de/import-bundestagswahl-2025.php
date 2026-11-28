<?php
// SPDX-License-Identifier: GPL-2.0-or-later

require_once dirname(__DIR__, 3) . '/LimeControlElectionPolls/src/Countries/DE/Bundestagswahl2025.php';

if ($argc !== 2) {
    fwrite(STDERR, "Usage: php scripts/countries/de/import-bundestagswahl-2025.php /path/to/kerg2.csv\n");
    exit(2);
}

try {
    $data = LcepDeBundestagswahl2025::import($argv[1]);
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    echo $json, "\n";
} catch (RuntimeException | JsonException $error) {
    fwrite(STDERR, 'DE import: ' . $error->getMessage() . "\n");
    exit(1);
}
