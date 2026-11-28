<?php
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

use LimeControlElectionPolls\Countries\BG\ParliamentaryResults;

require __DIR__ . '/../../../LimeControlElectionPolls/src/Countries/BG/ParliamentaryResults.php';

try {
    if ($argc > 2) {
        throw new InvalidArgumentException('Usage: php scripts/countries/bg/results.php [BG|MIR:01..MIR:31|ABROAD|--areas]');
    }

    $catalog = new ParliamentaryResults();
    $argument = $argv[1] ?? 'BG';
    $output = $argument === '--areas' ? $catalog->areas() : $catalog->result($argument);
    echo json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Exception $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
