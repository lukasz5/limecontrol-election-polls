<?php
// SPDX-License-Identifier: GPL-2.0-or-later

use LimeControlElectionPolls\Countries\LU\Legislative2023;

require __DIR__ . '/../../../LimeControlElectionPolls/src/Countries/LU/Legislative2023.php';

if ($argc > 2) {
    fwrite(STDERR, "Usage: php scripts/countries/lu/import-legislatives-2023.php [transcription.json]\n");
    exit(2);
}

try {
    $result = Legislative2023::import($argv[1] ?? Legislative2023::TRANSCRIPTION);
    $json = json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (RuntimeException | UnexpectedValueException | JsonException $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
fwrite(STDOUT, $json . "\n");
