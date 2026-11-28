<?php
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

$root = dirname(__DIR__, 3);
require_once $root . '/LimeControlElectionPolls/src/Countries/SI/Dz2022Import.php';

function expectSame($expected, $actual, string $label): void
{
    if ($expected !== $actual) {
        throw new RuntimeException("Mismatch: $label.");
    }
}

try {
    $dataset = json_decode(file_get_contents($root . '/LimeControlElectionPolls/data/countries/si/dz-2022.json'),
        true, 512, JSON_THROW_ON_ERROR);
    expectSame('2022-04-24', $dataset['date'], 'election date');
    expectSame('splošna volilna pravica', $dataset['scope'], 'ballot scope');

    // Final DVK protocol 041-5/2022-28, section I.A and table I.B.
    $nationalTotals = [
        'electorate' => 1695796,
        'voters' => 1203522,
        'ballotsCast' => 1203373,
        'validBallots' => 1192293,
        'invalidBallots' => 11080,
    ];
    $nationalListVotes = [
        1 => 7840, 2 => 2117, 3 => 34107, 4 => 410769, 5 => 168, 6 => 53234, 7 => 5174,
        8 => 44401, 9 => 17846, 10 => 20279, 11 => 21021, 12 => 81794, 13 => 19480,
        14 => 40612, 15 => 279897, 16 => 17736, 17 => 79709, 18 => 31117, 19 => 16089,
        20 => 8340, 21 => 563,
    ];
    $areas = $dataset['areas'];
    expectSame($nationalTotals, $areas['SI']['totals'], 'DVK national totals');
    expectSame($nationalListVotes, $areas['SI']['listVotes'], 'DVK national votes for all 21 lists');
    expectSame(array_keys($nationalListVotes), array_keys($dataset['lists']), 'DVK list IDs');
    expectSame('GIBANJE SVOBODA', $dataset['lists'][4]['name'], 'DVK list 4 name');
    expectSame('SLOVENSKA DEMOKRATSKA STRANKA - SDS', $dataset['lists'][15]['name'], 'DVK list 15 name');

    // DVK's published calculation, “Število veljavnih glasov po posameznih enotah”.
    $unitValidVotes = [
        'SI:1000' => 153154, 'SI:2000' => 144035, 'SI:3000' => 164059, 'SI:4000' => 152350,
        'SI:5000' => 150432, 'SI:6000' => 152089, 'SI:7000' => 140100, 'SI:8000' => 136074,
    ];
    $expectedCodes = ['SI'];
    foreach ($unitValidVotes as $unitCode => $validVotes) {
        $expectedCodes[] = $unitCode;
        expectSame('SI', $areas[$unitCode]['parent'], "$unitCode country");
        expectSame('volilna enota', $areas[$unitCode]['level'], "$unitCode type");
        expectSame($validVotes, $areas[$unitCode]['totals']['validBallots'], "$unitCode DVK valid votes");
        for ($district = 1; $district <= 11; $district++) {
            $districtCode = 'SI:' . ((int) substr($unitCode, 3) + $district);
            $expectedCodes[] = $districtCode;
            expectSame($unitCode, $areas[$districtCode]['parent'], "$districtCode parent");
            expectSame('volilni okraj', $areas[$districtCode]['level'], "$districtCode type");
        }
    }
    expectSame($expectedCodes, array_keys($areas), 'all 97 territorial records');

    // District spot check from the final DVK archive.
    expectSame('Jesenice', $areas['SI:1001']['name'], 'district 1001 name');
    expectSame(16756, $areas['SI:1001']['totals']['validBallots'], 'district 1001 valid ballots');
    expectSame(5846, $areas['SI:1001']['listVotes'][4], 'district 1001 GIBANJE SVOBODA votes');

    if ($argc === 2) {
        $raw = file_get_contents($argv[1]);
        expectSame($dataset, LcepSiDz2022Import::fromJson($raw), 'reproduction from the archive');

        $malformed = json_decode(substr($raw, 3), true, 512, JSON_THROW_ON_ERROR);
        $malformed['slovenija']['enote'][0]['okraji'][0]['rez']['rez'][0]['gl']++;
        try {
            LcepSiDz2022Import::fromJson(json_encode($malformed, JSON_THROW_ON_ERROR));
            throw new RuntimeException('The importer accepted inconsistent district votes.');
        } catch (UnexpectedValueException $error) {
            expectSame('Inconsistent DVK ballot totals in SI:1001.', $error->getMessage(), 'district validation');
        }
    }

    fwrite(STDOUT, "SI 2022 OK (21 lists, 8 volilne enote, 88 volilni okraji).\n");
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
