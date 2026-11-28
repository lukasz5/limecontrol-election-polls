<?php
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

use LimeControlElectionPolls\Countries\HU\Ep2024;

$root = dirname(__DIR__, 3);
require $root . '/LimeControlElectionPolls/src/Countries/HU/Ep2024.php';

function checkSame($expected, $actual, string $label): void
{
    if ($expected !== $actual) {
        throw new RuntimeException("$label: expected " . json_encode($expected) . ', got ' . json_encode($actual));
    }
}

$example = json_decode(
    file_get_contents($root . '/LimeControlElectionPolls/data/countries/hu/ep2024.json'),
    true,
    512,
    JSON_THROW_ON_ERROR
);
if (isset($argv[1])) {
    $imported = Ep2024::import($argv[1]);
    checkSame(true, $imported === $example, 'Fresh NVI import matches the checked-in dataset');
}

// Independently transcribed, keyed by official ballot order (szavlap_sorsz).
// https://valtor.valasztas.hu/valtort/jsp/orszjkv.jsp?EA=44&W=11
$votes = array_combine(range(1, 11), [
    16806, 39646, 367162, 30961, 29285, 169082, 2048211, 45404, 1352699, 163960, 306404,
]);
$mandates = array_combine(range(1, 11), [0, 0, 2, 0, 0, 0, 11, 0, 7, 0, 1]);
$national = $example['national'];
checkSame([4635569, 4569620, 65949], [$national['ballots'], $national['valid_ballots'], $national['invalid_ballots']], 'National ballots');
checkSame($votes, $national['votes_by_list'], 'National list votes');
checkSame($mandates, $national['mandates_by_list'], 'National mandates');

$areas = array_column($example['territorial'], null, 'id');
$channels = array_column($example['other_voting_channels'], null, 'id');
checkSame(array_map(static fn (int $code): string => sprintf('HU-NVI-%02d', $code), range(1, 20)), array_keys($areas), 'Territorial coverage');
checkSame('főváros', $areas['HU-NVI-01']['level'], 'Budapest level');
foreach (array_slice($areas, 1) as $area) {
    checkSame('vármegye', $area['level'], $area['id'] . ' level');
}
checkSame(['HU-CONSULAR', 'HU-POSTAL'], array_keys($channels), 'Non-territorial vote channels');
checkSame(18422, $channels['HU-CONSULAR']['valid_ballots'], 'Külképviseleti szavazás');
checkSame(59008, $channels['HU-POSTAL']['valid_ballots'], 'Levélben szavazás');

// https://vtr.valasztas.hu/ep2024/valasztopolgaroknak/varmegyek-telepulesek/varmegyek/17?tab=results
$tolna = $areas['HU-NVI-17'];
checkSame('TOLNA vármegye', $tolna['name'], 'Tolna official name');
checkSame([101392, 99366, 2026], [$tolna['ballots'], $tolna['valid_ballots'], $tolna['invalid_ballots']], 'Tolna ballots');
checkSame(array_combine(range(1, 11), [
    380, 865, 6976, 516, 502, 2285, 51612, 1199, 24781, 2549, 7701,
]), $tolna['votes_by_list'], 'Tolna list votes');

$components = array_merge($areas, $channels);
foreach (['ballots', 'valid_ballots', 'invalid_ballots'] as $field) {
    checkSame($national[$field], array_sum(array_column($components, $field)), "Component sum for $field");
}
foreach ($votes as $number => $expected) {
    $sum = array_sum(array_map(static fn (array $result): int => $result['votes_by_list'][$number], $components));
    checkSame($expected, $sum, "Component sum for ballot list $number");
}
foreach ($components as $result) {
    checkSame($result['valid_ballots'], array_sum($result['votes_by_list']), $result['id'] . ' valid ballot sum');
}

echo "HU EP 2024 OK: 4 569 620 valid ballots, 65 949 invalid ballots, 11 lists, 21 mandates, 20 areas and 2 voting channels.\n";
