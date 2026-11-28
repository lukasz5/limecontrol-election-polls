<?php

declare(strict_types=1);

use LimeControlElectionPolls\Countries\RO\PresidentialRunoffImport;

require dirname(__DIR__, 3) . '/LimeControlElectionPolls/src/Countries/RO/PresidentialRunoffImport.php';

if ($argc > 2) {
    fwrite(STDERR, "Usage: php $argv[0] [input.csv]\n");
    exit(2);
}

try {
    $result = PresidentialRunoffImport::fromCsv($argv[1] ?? __DIR__ . '/presidential-2025-round-2.csv');
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
} catch (RuntimeException | InvalidArgumentException | JsonException $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
