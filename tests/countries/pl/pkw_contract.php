<?php
// SPDX-License-Identifier: GPL-2.0-or-later

require_once __DIR__ . '/../../../LimeControlElectionPolls/src/PkwCatalog.php';

function expectPlPkw($actual, $expected, string $label): void
{
    if ($actual !== $expected) {
        throw new RuntimeException(sprintf(
            '%s. Oczekiwano %s, otrzymano %s.',
            $label,
            json_encode($expected, JSON_UNESCAPED_UNICODE),
            json_encode($actual, JSON_UNESCAPED_UNICODE)
        ));
    }
}

$year = 2024;
$districtCode = 'D:22:4';
$municipalityCode = 'G:220405';
$precinctCode = 'O:220405:1';
$municipality = LcepPkwCatalog::area($year, $municipalityCode);
$precinct = LcepPkwCatalog::area($year, $precinctCode);

expectPlPkw($municipality['code'] ?? null, $municipalityCode, 'Kod gminy Przywidz');
expectPlPkw($municipality['parent'], 'P:2204', 'Powiat gdański');
expectPlPkw($precinct['code'] ?? null, $precinctCode, 'Kod obwodu nr 1');
expectPlPkw($precinct['parent'], $municipalityCode, 'Gmina obwodu nr 1');
expectPlPkw(array_column($precinct['districts'], 'code'), [$districtCode], 'Okręg sejmikowy obwodu');

// Punkty 13 i 14 protokołu PKW wskazanego w docs/countries/pl/pkw.md.
$officialVotes = [1 => 92, 2 => 27, 3 => 45, 4 => 16, 5 => 116, 6 => 13, 7 => 41, 8 => 4];
$votesByList = array_column($precinct['committees'], 'votes', 'list_number');
ksort($votesByList, SORT_NUMERIC);
expectPlPkw(count($precinct['committees']), count($officialVotes), 'Liczba list obwodu nr 1');
expectPlPkw($votesByList, $officialVotes, 'Głosy według numerów list z protokołu PKW');
expectPlPkw($precinct['valid_votes'], 354, 'Głosy ważne z protokołu PKW');
expectPlPkw(array_sum($votesByList), $precinct['valid_votes'], 'Suma głosów na listy');

$precinctCodes = array_column($municipality['children'], 'code');
sort($precinctCodes, SORT_STRING);
expectPlPkw($precinctCodes, ['O:220405:1', 'O:220405:2', 'O:220405:3', 'O:220405:4'], 'Obwody w gminie');
$municipalitySum = 0;
foreach ($precinctCodes as $code) {
    $child = LcepPkwCatalog::area($year, $code);
    expectPlPkw($child['parent'] ?? null, $municipalityCode, 'Gmina obwodu ' . $code);
    $municipalitySum += $child['valid_votes'];
}
expectPlPkw($municipality['valid_votes'], 2498, 'Głosy ważne gminy w archiwum');
expectPlPkw($municipalitySum, $municipality['valid_votes'], 'Suma głosów ważnych z czterech obwodów');

$frame = array_column(LcepPkwCatalog::districtFrame($year, $districtCode), 'stratum', 'code');
expectPlPkw($frame[$precinctCode] ?? null, 'P:2204', 'Obwód i warstwa w historycznym operacie okręgu');

echo "PL / PKW 2024 / Przywidz: 8 list, 354 głosy w obwodzie nr 1, 2498 w gminie, zgodny operat.\n";
