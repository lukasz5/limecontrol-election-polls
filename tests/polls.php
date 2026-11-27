<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/../LimeControlElectionPolls/src/PollAnalysis.php';

function expect($condition, $label)
{
    if (!$condition) {
        throw new RuntimeException($label);
    }
}
function near($actual, $expected, $tolerance = 1e-8)
{
    expect(abs($actual - $expected) < $tolerance, 'Oczekiwano ' . $expected . ', otrzymano ' . $actual);
}
function counts(array $raw)
{
    $rows = [];
    foreach ($raw as $code => $n) {
        $rows[$code] = ['count' => $n, 'w' => $n, 'w2' => $n];
    }
    return $rows;
}

$labels = ['A' => 'Lista A', 'B' => 'Lista B', 'DK' => 'Nie wiem', 'REF' => 'Odmowa', 'NOST' => 'Nie głosuję'];
$first = ['sid' => 50, 'question' => 'VOTE', 'weight' => '', 'start' => '2024-04-01', 'end' => '2024-04-03'];
$second = array_merge($first, ['sid' => 51, 'start' => '2024-04-10', 'end' => '2024-04-14']);
$data = counts(['A' => 96, 'B' => 204, 'DK' => 15, 'REF' => 5, 'NOST' => 5, '' => 5]);
$one = LcEpPollAnalysis::estimate($first, $labels, $data, 'independent_srs', 'daty');
$two = LcEpPollAnalysis::estimate($second, $labels, counts(['A' => 105, 'B' => 195, 'DK' => 15]), 'independent_srs', 'daty');
expect($one['total'] === 330 && $one['decided'] === 300, 'mianowniki');
$rows = array_column($one['rows'], null, 'code');
near($rows['A']['percent'], 32);
near($rows['DK']['percent'], 100 * 15 / 330);
expect($rows['']['count'] === 5 && $rows['']['kind'] === 'missing', 'brak odpowiedzi');
$changes = array_column(LcEpPollAnalysis::changes($one, $two), null, 'code');
near($changes['A']['delta'], 3);
near($changes['A']['ci'][0], -4.53, 0.06);
near($changes['A']['ci'][1], 10.48, 0.06);

$weightedWave = array_merge($first, ['weight' => 'W']);
$weighted = counts(['A' => 20, 'B' => 40]);
$weighted['A'] = ['count' => 20, 'w' => 40, 'w2' => 80];
$estimate = LcEpPollAnalysis::estimate($weightedWave, $labels, $weighted, 'descriptive', 'daty');
$rows = array_column($estimate['rows'], null, 'code');
near($rows['A']['raw_percent'], 100 / 3);
near($rows['A']['percent'], 50);
near($estimate['effective_n'], 6400 / 120);
expect($rows['A']['ci'] === null, 'no SRS CI for externally weighted sample');

foreach ([['A' => 21, 'B' => 8], ['A' => 45, 'B' => 4], ['A' => 45, 'DK' => 1], ['A' => 40, '' => 2]] as $tiny) {
    $hidden = LcEpPollAnalysis::estimate($first, $labels, counts($tiny), 'descriptive', '');
    expect($hidden['status'] === 'suppressed' && $hidden['rows'] === [] && $hidden['total'] === null
        && $hidden['decided'] === null && !$hidden['effective_n'], 'full table suppression');
    expect(LcEpPollAnalysis::changes($hidden, $two) === [], 'prevent differencing');
}
$unknown = LcEpPollAnalysis::estimate($first, $labels, counts(['B' => 40, 'DELETED' => 10]), 'descriptive', '');
expect($unknown['status'] === 'unavailable', 'removed answer code');
$undecided = LcEpPollAnalysis::estimate($first, $labels, counts(['DK' => 50]), 'descriptive', '');
expect($undecided['decided'] === 0 && $undecided['rows'][0]['percent'] === null, 'zero denominator');
foreach ([
    ['2024-03-01', '2024-03-31', 'before'], ['2024-04-02', '2024-04-05', 'overlap'],
    ['2024-04-04', '2024-04-09', 'between'], ['2024-04-10', '2024-04-10', 'overlap'],
    ['2024-04-15', '2024-04-19', 'after'],
] as [$start, $end, $kind]) {
    $relation = LcEpPollAnalysis::eventRelation(['start' => $start, 'end' => $end, 'status' => 'held'], $first, $second);
    expect($relation['relation'] === $kind, $kind);
}
expect(LcEpPollAnalysis::eventRelation(['status' => 'planned'], $first, $second)['relation'] === 'planned', 'planned');
echo "OK — mianowniki, wagi, porównanie fal, poufność i daty wydarzeń\n";
