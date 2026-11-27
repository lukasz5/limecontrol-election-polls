<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Independent precision check of the predeclared primary design, after the initial 100-rep study.
declare(strict_types=1);
require_once __DIR__ . '/adaptive-grid.php';
if ($argc !== 2 || !in_array($argv[1], ['2018','2024'], true)) {
    fwrite(STDERR, "Usage: php scripts/adaptive-precision.php 2018|2024\n");
    exit(2);
}
$first = 100;
$reps = 500;
$result = adaptiveGrid((int)$argv[1], $reps, $first, ['n4_k10'=>BENCHMARKS['n4_k10']]);
$result['design']['first_replicate_index'] = $first;
$result['design']['last_replicate_index'] = $first + $reps - 1;
$result['design']['purpose'] = 'New non-overlapping replications of all three primary 4/10 arms; no rule reselection or adjustment.';
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), "\n";
