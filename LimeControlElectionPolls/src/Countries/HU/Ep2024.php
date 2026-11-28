<?php
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace LimeControlElectionPolls\Countries\HU;

use RuntimeException;

final class Ep2024
{
    public const SOURCE_BASE = 'https://vtr.valasztas.hu/ep2024/data/';
    public const SOURCES = [
        'ListasJkv.json' => '06201531/szavossz/ListasJkv.json',
        'KuviJkv.json' => '06201531/szavossz/KuviJkv.json',
        'LevelJkv.json' => '06201531/szavossz/LevelJkv.json',
        'Megyek.json' => '06091753/ver/Megyek.json',
        'euListakEsJeloltek.json' => '06091753/ver/euListakEsJeloltek.json',
    ];

    public static function import(string $sourceDirectory): array
    {
        $inputs = [];
        $sources = [];
        foreach (self::SOURCES as $name => $relativeUrl) {
            $path = $sourceDirectory . '/' . $name;
            if (!is_readable($path) || ($bytes = file_get_contents($path)) === false) {
                throw new RuntimeException("Cannot read NVI source $path");
            }
            $input = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
            $header = $input['OvEpHeader'] ?? [];
            if (($header['ep_vl_id'] ?? null) !== 396 || ($header['ep_nvv_id'] ?? null) !== 446) {
                throw new RuntimeException("Unexpected NVI election in $name");
            }
            $inputs[$name] = $input;
            $sources[$name] = ['url' => self::SOURCE_BASE . $relativeUrl, 'sha256' => hash('sha256', $bytes)];
        }

        $lists = [];
        foreach ($inputs['euListakEsJeloltek.json']['list'] ?? [] as $list) {
            // The registry also includes lists that never appeared on the ballot.
            if (!isset($list['szavlap_sorsz'])) {
                continue;
            }
            $number = self::count($list, 'szavlap_sorsz');
            if (isset($lists[$number]) || !is_string($list['jlcs_nev'] ?? null) || $list['jlcs_nev'] === '') {
                throw new RuntimeException("Invalid NVI ballot list $number");
            }
            $lists[$number] = $list['jlcs_nev'];
        }
        ksort($lists);
        if (array_keys($lists) !== range(1, 11)) {
            throw new RuntimeException('Expected the 11 NVI ballot lists');
        }

        $areas = [];
        foreach ($inputs['Megyek.json']['list'] ?? [] as $area) {
            $code = $area['leiro']['maz'] ?? '';
            $name = $area['leiro']['nevi'] ?? '';
            if (!is_string($code) || !preg_match('/^[0-9]{2}$/D', $code)
                || isset($areas[$code]) || !is_string($name) || $name === '') {
                throw new RuntimeException('Invalid NVI territorial register');
            }
            $areas[$code] = $name;
        }
        ksort($areas);
        if (array_map('strval', array_keys($areas)) !== array_map(
            static fn (int $code): string => sprintf('%02d', $code),
            range(1, 20)
        )) {
            throw new RuntimeException('Expected Budapest and all 19 vármegyék in the NVI register');
        }

        $national = null;
        $territorial = [];
        $mandates = [];
        $protocols = $inputs['ListasJkv.json'];
        foreach ($protocols['list'] ?? [] as $row) {
            $scope = $row['oszint'] ?? null;
            $code = $row['maz'] ?? '';
            if ($scope === '5' && ($row['jogeros'] ?? null) === 'I' && $national === null) {
                $national = self::result($row, 'szl_urna_boritek', 'HU');
                foreach ($row['tetelek'] as $list) {
                    $mandates[$list['szavlap_sorsz']] = self::count($list, 'mandatum');
                }
            } elseif ($scope === '4' && isset($areas[$code]) && !isset($territorial[$code])) {
                $territorial[$code] = self::result($row, 'szl_urna_boritek', 'HU-NVI-' . $code) + [
                    'name' => $areas[$code],
                    'level' => $code === '01' ? 'főváros' : 'vármegye',
                ];
            } else {
                throw new RuntimeException('Unexpected result scope, duplicate area or non-final national protocol');
            }
        }
        ksort($territorial);
        ksort($mandates);
        if ($national === null || array_keys($territorial) !== array_keys($areas) || array_sum($mandates) !== 21) {
            throw new RuntimeException('Incomplete NVI results');
        }
        $channels = [
            self::result($inputs['KuviJkv.json']['data'] ?? [], 'szl_belyegzett_urna', 'HU-CONSULAR')
                + ['name' => 'Külképviseleti szavazás'],
            self::result($inputs['LevelJkv.json']['data'] ?? [], 'szl_belyegzett_urna', 'HU-POSTAL')
                + ['name' => 'Levélben szavazás'],
        ];

        $totals = ['ballots' => 0, 'valid_ballots' => 0, 'invalid_ballots' => 0];
        $votes = array_fill_keys(array_keys($lists), 0);
        foreach (array_merge($territorial, $channels) as $result) {
            foreach ($totals as $key => $total) {
                $totals[$key] = $total + $result[$key];
            }
            foreach ($result['votes_by_list'] as $number => $count) {
                $votes[$number] += $count;
            }
        }
        if ($totals !== array_intersect_key($national, $totals) || $votes !== $national['votes_by_list']) {
            throw new RuntimeException('NVI components do not reconcile with the national protocol');
        }

        return [
            'schema' => 1,
            'country' => 'HU',
            'election' => 'hu-ep-2024-06-09',
            'election_label' => 'Európai parlamenti képviselők választása',
            'election_date' => '2024-06-09',
            'publisher' => 'Nemzeti Választási Iroda',
            'certifying_authority' => 'Nemzeti Választási Bizottság',
            'results_published_at' => $protocols['OvEpHeader']['generated'],
            'sources' => $sources,
            'lists' => $lists,
            'labels' => [
                'valid_ballots' => 'Érvényes szavazólapok',
                'invalid_ballots' => 'Érvénytelen szavazólapok',
                'votes_by_list' => 'Listára leadott érvényes szavazatok',
                'mandates_by_list' => 'Megszerzett mandátumok',
            ],
            'national' => $national + ['name' => 'Magyarország', 'mandates_by_list' => $mandates],
            'territorial' => array_values($territorial),
            'other_voting_channels' => $channels,
        ];
    }

    private static function result(array $row, string $ballotField, string $id): array
    {
        $ballots = self::count($row, $ballotField);
        $valid = self::count($row, 'szl_ervenyes');
        $invalid = self::count($row, 'szl_ervenytelen');
        $votes = [];
        foreach ($row['tetelek'] ?? [] as $list) {
            $number = self::count($list, 'szavlap_sorsz');
            if (isset($votes[$number])) {
                throw new RuntimeException("Duplicate ballot list $number in $id");
            }
            $votes[$number] = self::count($list, 'szavazat');
        }
        ksort($votes);
        if (array_keys($votes) !== range(1, 11) || array_sum($votes) !== $valid || $valid + $invalid !== $ballots) {
            throw new RuntimeException("Inconsistent ballot counts in $id");
        }
        return [
            'id' => $id,
            'ballots' => $ballots,
            'valid_ballots' => $valid,
            'invalid_ballots' => $invalid,
            'votes_by_list' => $votes,
        ];
    }

    private static function count(array $row, string $field): int
    {
        $value = $row[$field] ?? null;
        if (!is_int($value) || $value < 0) {
            throw new RuntimeException("Invalid NVI count or code: $field");
        }
        return $value;
    }
}
