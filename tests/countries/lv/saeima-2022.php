<?php
// SPDX-License-Identifier: GPL-2.0-or-later
declare(strict_types=1);

use LimeControlElectionPolls\Countries\LV\Saeima2022;

$root = dirname(__DIR__, 3);
require $root . '/LimeControlElectionPolls/src/Countries/LV/Saeima2022.php';
require __DIR__ . '/reference.inc';

function expectSame($expected, $actual, string $context): void
{
    if ($expected !== $actual) {
        throw new RuntimeException("Niezgodność: {$context}.");
    }
}

$sample = json_decode(
    file_get_contents($root . '/LimeControlElectionPolls/data/countries/lv/saeima-2022.json'),
    true,
    512,
    JSON_THROW_ON_ERROR
);
expectSame('LV', $sample['country_code'], 'kod kraju');
expectSame('Centrālā vēlēšanu komisija', $sample['source']['authority'], 'organ wyborczy');
expectSame('Derīgās zīmes', $sample['labels_lv']['valid_ballots'], 'etykieta kart');
expectSame('Derīgās aploksnes', $sample['labels_lv']['valid_envelopes'], 'etykieta kopert');
expectSame(array_keys($expectedCounts), array_column($sample['areas'], 'code'), 'kraj i okręgi');
expectSame(['Latvija', 'Rīga', 'Vidzeme', 'Latgale', 'Kurzeme', 'Zemgale'], array_column($sample['areas'], 'name'), 'nazwy obszarów');
expectSame([null, 'LV', 'LV', 'LV', 'LV', 'LV'], array_column($sample['areas'], 'parent_code'), 'hierarchia');
expectSame(array_keys($expectedBallots), array_column($sample['lists'], 'number'), 'numery list');
expectSame('Jaunā VIENOTĪBA', $sample['lists'][0]['name'], 'oficjalna nazwa listy nr 1');

foreach ($sample['areas'] as $index => $area) {
    $code = $area['code'];
    $counts = $area['counts'];
    expectSame(
        $expectedCounts[$code],
        [$counts['eligible_voters'], $counts['voters'], $counts['valid_envelopes'], $counts['valid_ballots'], $counts['seats']],
        "$code / sumy obszaru"
    );
    expectSame(array_keys($expectedBallots), array_column($area['list_results'], 'list_number'), "$code / numery list");
    foreach ($area['list_results'] as $result) {
        $number = $result['list_number'];
        expectSame($expectedBallots[$number][$index], $result['valid_ballots'], "$code / $number / Derīgās zīmes");
        expectSame($expectedSeats[$number][$index] ?? 0, $result['seats'], "$code / $number / Ievēlētie deputāti");
    }
}

if (isset($argv[1])) {
    $source = file_get_contents($argv[1]);
    expectSame($sample, Saeima2022::import($source), 'import z oficjalnego pliku CVK');

    $rows = array_values(array_filter(
        json_decode($source, true, 512, JSON_THROW_ON_ERROR),
        static fn (array $row): bool => ($row['Department']['Type'] ?? 3) < 2
    ));
    array_pop($rows);
    try {
        Saeima2022::import(json_encode($rows, JSON_THROW_ON_ERROR));
        throw new RuntimeException('Import zaakceptował zestaw pozbawiony okręgu.');
    } catch (InvalidArgumentException $error) {
        expectSame('Brakuje kraju lub jednego z pięciu okręgów.', $error->getMessage(), 'brak okręgu');
    }
}

echo "OK: 14. Saeimas vēlēšanas, zgodność wyniku krajowego i pięciu okręgów z CVK.\n";
