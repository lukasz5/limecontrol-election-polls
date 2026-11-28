<?php

declare(strict_types=1);

use LimeControlElectionPolls\Countries\RO\PresidentialRunoffImport;

$root = dirname(__DIR__, 3);
require $root . '/LimeControlElectionPolls/src/Countries/RO/PresidentialRunoffImport.php';

function requireSame($expected, $actual, string $description): void
{
    if ($expected !== $actual) {
        throw new RuntimeException("$description: expected " . var_export($expected, true)
            . ', got ' . var_export($actual, true));
    }
}

$input = $root . '/scripts/countries/ro/presidential-2025-round-2.csv';
$result = PresidentialRunoffImport::fromCsv($input);
$published = $root . '/LimeControlElectionPolls/data/countries/ro/presidential-2025-round-2.json';
requireSame($result, json_decode(file_get_contents($published), true, 512, JSON_THROW_ON_ERROR), 'Bundled JSON');
requireSame('2025-05-18', $result['date'], 'Election date');
requireSame(2, $result['round'], 'Election round');
requireSame('sample', $result['county_coverage'], 'Territorial coverage');
requireSame(['RO', 'RO-HR', 'RO-SM', 'RO-TL'], array_column($result['results'], 'area_id'), 'Area IDs');

$areas = array_column($result['results'], null, 'area_id');
// BEC totals reproduced in Hotărârea nr. 43/2025, point 1 of the ruling.
requireSame([
    'registered_permanent' => 17996537,
    'voters' => 11641999,
    'valid_votes' => 11507695,
    'invalid_votes' => 134234,
], $areas['RO']['counts'], 'Certified national counts');
requireSame(['simion' => 5339053, 'dan' => 6168642], $areas['RO']['candidate_votes'], 'Certified national votes');
requireSame(
    70,
    $areas['RO']['counts']['voters'] - $areas['RO']['counts']['valid_votes'] - $areas['RO']['counts']['invalid_votes'],
    'Published difference between voters and classified ballots'
);

// Biroul Electoral Județean protocols, pages 1 (a–d) and 2 (g).
foreach ([
    'RO-HR' => [263522, 157691, 156687, 1004, 14439, 142248],
    'RO-SM' => [309998, 141989, 140655, 1334, 51327, 89328],
    'RO-TL' => [184226, 97246, 96112, 1134, 56058, 40054],
] as $id => $expected) {
    requireSame(
        $expected,
        array_values(array_merge($areas[$id]['counts'], $areas[$id]['candidate_votes'])),
        "Official protocol for $id"
    );
}

$lines = file($input);
$temporary = tempnam(sys_get_temp_dir(), 'elections-ro-');
try {
    foreach ([
        'bad candidate sum' => str_replace('5339053', '5339052', implode('', $lines)),
        'negative count' => str_replace('5339053', '-5339053', implode('', $lines)),
        'duplicate area' => implode('', $lines) . $lines[1],
        'missing national result' => $lines[0] . implode('', array_slice($lines, 2)),
    ] as $case => $csv) {
        file_put_contents($temporary, $csv);
        try {
            PresidentialRunoffImport::fromCsv($temporary);
        } catch (InvalidArgumentException $error) {
            continue;
        }
        throw new RuntimeException("Importer accepted $case");
    }
} finally {
    unlink($temporary);
}
echo "RO presidential runoff matches the BEC summary and three BEJ protocols.\n";
