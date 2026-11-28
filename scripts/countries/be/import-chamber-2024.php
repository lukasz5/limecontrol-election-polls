<?php
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/LimeControlElectionPolls/src/Countries/BE/Chamber2024.php';

if ($argc !== 2) {
    fwrite(STDERR, "Usage: php import-chamber-2024.php 2024_Chamber.xml\n");
    exit(1);
}

try {
    $contents = @file_get_contents($argv[1]);
    if ($contents === false) {
        throw new RuntimeException('Cannot read input file: ' . $argv[1]);
    }
    $result = LcepBeChamber2024::import($contents);
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(1);
}
