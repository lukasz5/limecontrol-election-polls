<?php
// SPDX-License-Identifier: GPL-2.0-or-later

namespace LimeControlElectionPolls\Countries\LT;

use RuntimeException;

final class PresidentialResults
{
    private const ARCHIVE = 'https://pre-prod.vrk.lt/statiniai/puslapiai/rinkimai/1504/';
    private const BALLOT_FIELDS = [
        'registered_voters' => 'RINKEJU_SKAICIUS',
        'participating_voters' => 'VISO_DALYVAVO',
        'valid_ballot_box' => 'BALSADEZEJE_GALIOJANTYS',
        'invalid_ballot_box' => 'BALSADEZEJE_NEGALIOJANTYS',
        'valid_postal' => 'PASTU_GALIOJANTYS',
        'invalid_postal' => 'PASTU_NEGALIOJANTYS',
    ];

    public static function import2024(string $firstRound, string $runoff): array
    {
        return [
            'country' => 'LT',
            'country_name' => 'Lietuva',
            'election' => '2024 m. gegužės 12 d. Respublikos Prezidento rinkimai',
            'authority' => 'Lietuvos Respublikos vyriausioji rinkimų komisija',
            'labels' => [
                'participating_voters' => 'Rinkimuose dalyvavusiųjų rinkėjų skaičius',
                'valid_ballots' => 'Galiojančių biuletenių skaičius',
                'invalid_ballots' => 'Negaliojančių biuletenių skaičius',
                'ballot_box' => 'Balsadėžėje',
                'postal' => 'Paštu',
                'votes' => 'Balsai',
                'municipalities' => 'Savivaldybės',
            ],
            'rounds' => [
                self::readRound($firstRound, 1, '2024-05-12', 2070, 8),
                self::readRound($runoff, 2, '2024-05-26', 2068, 2),
            ],
        ];
    }

    private static function readRound(string $path, int $round, string $date, int $phase, int $candidateCount): array
    {
        $file = fopen($path, 'rb');
        if ($file === false) {
            throw new RuntimeException("Cannot read VRK file: $path");
        }

        $precincts = [];
        try {
            if (fread($file, 3) !== "\xEF\xBB\xBF") {
                rewind($file);
            }
            $header = fgetcsv($file, 0, "\t", '"', '');
            $required = array_merge(array_values(self::BALLOT_FIELDS), [
                'APYGARDOS_NR', 'SAV', 'RPL_UNIKALUS_NUMERIS', 'PAPILDOMO_PROTOKOLO_POZYMIS',
                'VARDAS', 'PAVARDE', 'BALSU_BALSADEZEJE', 'BALSU_PASTU', 'BALSU_VISO',
            ]);
            if ($header === false || array_diff($required, $header) || count($header) !== count(array_unique($header))) {
                throw new RuntimeException("Unexpected VRK header: $path");
            }

            while (($values = fgetcsv($file, 0, "\t", '"', '')) !== false) {
                if (count($values) !== count($header)) {
                    throw new RuntimeException("Malformed VRK row: $path");
                }
                $row = array_combine($header, $values);
                // The ordinary rows already incorporate the supplementary protocols.
                if ($row['PAPILDOMO_PROTOKOLO_POZYMIS'] === 'T') {
                    continue;
                }
                $id = $row['RPL_UNIKALUS_NUMERIS'];
                $area = (int) self::count($row, 'APYGARDOS_NR');
                if ($row['PAPILDOMO_PROTOKOLO_POZYMIS'] !== '' || !ctype_digit($id)
                    || $area < 1 || $area > 60 || ($row['SAV'] === '' && $area !== 57)) {
                    throw new RuntimeException("Unexpected VRK precinct or municipality: $id");
                }
                $name = $area === 57 ? 'Vilniaus miesto ir užsienio' : $row['SAV'];
                $candidate = trim($row['VARDAS'] . ' ' . $row['PAVARDE']);
                $counts = [];
                foreach (self::BALLOT_FIELDS as $key => $field) {
                    $counts[$key] = self::count($row, $field);
                }
                $box = self::count($row, 'BALSU_BALSADEZEJE');
                $postal = self::count($row, 'BALSU_PASTU');
                $totals = ['number' => $area, 'name' => $name, 'counts' => $counts];
                $precincts[$id] ??= ['totals' => $totals, 'candidates' => []];
                if ($precincts[$id]['totals'] !== $totals || isset($precincts[$id]['candidates'][$candidate])
                    || $candidate === '' || $box + $postal !== self::count($row, 'BALSU_VISO')) {
                    throw new RuntimeException("Inconsistent VRK row for precinct $id");
                }
                $precincts[$id]['candidates'][$candidate] = ['ballot_box' => $box, 'postal' => $postal, 'votes' => $box + $postal];
            }
        } finally {
            fclose($file);
        }

        $national = ['counts' => [], 'candidates' => []];
        $areas = [];
        foreach ($precincts as $id => $precinct) {
            ['number' => $area, 'name' => $name, 'counts' => $counts] = $precinct['totals'];
            $candidates = $precinct['candidates'];
            $counts['valid_ballots'] = $counts['valid_ballot_box'] + $counts['valid_postal'];
            $counts['invalid_ballots'] = $counts['invalid_ballot_box'] + $counts['invalid_postal'];

            if (count($candidates) !== $candidateCount
                || $counts['valid_ballots'] + $counts['invalid_ballots'] !== $counts['participating_voters']
                || array_sum(array_column($candidates, 'ballot_box')) !== $counts['valid_ballot_box']
                || array_sum(array_column($candidates, 'postal')) !== $counts['valid_postal']) {
                throw new RuntimeException("Inconsistent VRK totals for precinct $id");
            }
            $areas[$area] ??= [
                'number' => $area,
                'name' => $name,
                'includes_votes_abroad' => $area === 57,
                'counts' => [],
                'candidates' => [],
            ];
            if ($areas[$area]['name'] !== $name) {
                throw new RuntimeException("Conflicting municipality names for VRK number $area");
            }
            self::add($areas[$area], $counts, $candidates);
            self::add($national, $counts, $candidates);
        }

        if (count($precincts) !== 1947 || count($areas) !== 60 || count($national['candidates']) !== $candidateCount) {
            throw new RuntimeException("Incomplete VRK results for round $round");
        }
        ksort($areas, SORT_NUMERIC);
        ksort($national['candidates'], SORT_STRING);
        foreach ($areas as &$area) {
            ksort($area['candidates'], SORT_STRING);
        }
        unset($area);

        $source = self::ARCHIVE . "$round/$phase/rezultatai/";
        return [
            'round' => $round,
            'date' => $date,
            'sources' => [
                'results' => $source . "VN_1504_{$round}_{$phase}.csv",
                'national_summary' => $source . 'lt/rezultataiPreRezultatai.html',
                'municipality_summary' => $source . 'lt/rezultataiPreLietuvoje.html',
            ],
            'national' => $national,
            'municipalities' => array_values($areas),
        ];
    }

    private static function count(array $row, string $field): int
    {
        if (!ctype_digit($row[$field])) {
            throw new RuntimeException("Invalid VRK count in $field");
        }
        return (int) $row[$field];
    }

    private static function add(array &$result, array $counts, array $candidates): void
    {
        foreach ($counts as $key => $count) {
            $result['counts'][$key] = ($result['counts'][$key] ?? 0) + $count;
        }
        foreach ($candidates as $candidate => $votes) {
            foreach ($votes as $key => $count) {
                $result['candidates'][$candidate][$key] = ($result['candidates'][$candidate][$key] ?? 0) + $count;
            }
        }
    }
}
