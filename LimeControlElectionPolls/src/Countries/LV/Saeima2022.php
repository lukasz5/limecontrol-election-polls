<?php
// SPDX-License-Identifier: GPL-2.0-or-later
declare(strict_types=1);

namespace LimeControlElectionPolls\Countries\LV;

use InvalidArgumentException;

final class Saeima2022
{
    public const SOURCE = 'https://data.gov.lv/dati/dataset/b89db791-7f89-4969-87ac-0700b2f541a0/resource/76858736-6f50-4fdb-a495-d93b5c11dac9/download/departmentresults.json';

    private const AREAS = [
        'root' => ['code' => 'LV', 'name' => 'Latvija'],
        'riga' => ['code' => 'LV:1', 'name' => 'Rīga'],
        'vidzeme' => ['code' => 'LV:2', 'name' => 'Vidzeme'],
        'latgale' => ['code' => 'LV:3', 'name' => 'Latgale'],
        'kurzeme' => ['code' => 'LV:4', 'name' => 'Kurzeme'],
        'zemgale' => ['code' => 'LV:5', 'name' => 'Zemgale'],
    ];

    public static function import(string $json): array
    {
        $source = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($source) || !array_is_list($source)) {
            throw new InvalidArgumentException('Oczekiwano tablicy CVK departmentresults.json.');
        }

        $rows = [];
        foreach ($source as $row) {
            $department = $row['Department'] ?? [];
            if (!in_array($department['Type'] ?? null, [0, 1], true)) {
                continue;
            }
            $id = $department['Id'] ?? '';
            if (!is_string($id) || !isset(self::AREAS[$id]) || isset($rows[$id])) {
                throw new InvalidArgumentException('Nieznany lub powtórzony obszar wyborczy CVK.');
            }
            $rows[$id] = $row;
        }
        if (count($rows) !== count(self::AREAS)) {
            throw new InvalidArgumentException('Brakuje kraju lub jednego z pięciu okręgów.');
        }

        $areas = [];
        $lists = [];
        foreach (self::AREAS as $id => $area) {
            $row = $rows[$id];
            $department = $row['Department'];
            $national = $id === 'root';
            $expectedCode = $national ? '0' : substr($area['code'], 3);
            if (($department['Code'] ?? null) !== $expectedCode
                || ($department['Type'] ?? null) !== ($national ? 0 : 1)
                || ($department['ParentId'] ?? null) !== ($national ? null : 'root')
                || ($department['Name'] ?? null) !== ($national ? 'Centrs' : $area['name'])) {
                throw new InvalidArgumentException("Niezgodna identyfikacja obszaru CVK: {$id}.");
            }

            $counts = [
                'eligible_voters' => self::count($department, 'VoterCount', $id),
                'voters' => self::count($row['VotedVoterCount'] ?? [], 'Count', "$id.VotedVoterCount"),
                'valid_envelopes' => self::count($row['ValidEnvelopeCount'] ?? [], 'Count', "$id.ValidEnvelopeCount"),
                'valid_ballots' => self::count($row['ValidMarkCount'] ?? [], 'Count', "$id.ValidMarkCount"),
                'seats' => self::count($department, 'DeputyCount', $id),
            ];

            $candidateLists = $row['CandidateLists'] ?? null;
            if (!is_array($candidateLists) || !array_is_list($candidateLists)) {
                throw new InvalidArgumentException("Brak tabeli list CVK dla obszaru {$id}.");
            }
            $results = [];
            foreach ($candidateLists as $list) {
                $number = self::count($list, 'Number', "$id.CandidateLists");
                $identity = ['number' => $number, 'id' => $list['Id'] ?? '', 'name' => $list['Name'] ?? ''];
                if (isset($results[$number]) || !is_string($identity['id']) || $identity['id'] === ''
                    || !is_string($identity['name']) || $identity['name'] === ''
                    || (!$national && ($lists[$number] ?? null) !== $identity)) {
                    throw new InvalidArgumentException("Niezgodna lista CVK: {$id}/{$number}.");
                }
                if ($national) {
                    $lists[$number] = $identity;
                }
                $results[$number] = [
                    'list_number' => $number,
                    'valid_ballots' => self::count($list['ValidMarkCount'] ?? [], 'Count', "$id.$number.ValidMarkCount"),
                    'seats' => self::count($list['ElectedCandidateCount'] ?? [], 'Count', "$id.$number.ElectedCandidateCount"),
                ];
            }
            ksort($results);
            if (array_keys($results) !== range(1, 19)
                || $counts['valid_ballots'] !== array_sum(array_column($results, 'valid_ballots'))
                || $counts['seats'] !== array_sum(array_column($results, 'seats'))
                || $counts['valid_ballots'] > $counts['valid_envelopes']
                || $counts['valid_envelopes'] > $counts['voters']
                || $counts['voters'] > $counts['eligible_voters']) {
                throw new InvalidArgumentException("Niespójne wyniki CVK w obszarze {$id}.");
            }

            $areas[] = $area + [
                'source_id' => $id,
                'level' => $national ? 'country' : 'constituency',
                'parent_code' => $national ? null : 'LV',
                'counts' => $counts,
                'list_results' => array_values($results),
            ];
        }

        $constituencies = array_slice($areas, 1);
        foreach ($areas[0]['counts'] as $metric => $count) {
            if ($count !== array_sum(array_column(array_column($constituencies, 'counts'), $metric))) {
                throw new InvalidArgumentException("Suma okręgów różni się od wyniku krajowego: {$metric}.");
            }
        }
        foreach ($areas[0]['list_results'] as $index => $nationalResult) {
            $regionalResults = array_column(array_column($constituencies, 'list_results'), $index);
            foreach (['valid_ballots', 'seats'] as $metric) {
                if ($nationalResult[$metric] !== array_sum(array_column($regionalResults, $metric))) {
                    throw new InvalidArgumentException('Suma okręgów różni się od wyniku krajowego listy ' . $nationalResult['list_number'] . '.');
                }
            }
        }

        ksort($lists);
        return [
            'schema' => 1,
            'country_code' => 'LV',
            'election' => ['id' => 'lv-saeima-2022', 'name' => '14. Saeimas vēlēšanas', 'date' => '2022-10-01'],
            'source' => [
                'authority' => 'Centrālā vēlēšanu komisija',
                'url' => self::SOURCE,
                'sha256' => hash('sha256', $json),
                'license' => 'CC0-1.0',
            ],
            'labels_lv' => [
                'constituency' => 'Vēlēšanu apgabals',
                'eligible_voters' => 'Balsstiesīgie',
                'voters' => 'Nobalsojuši',
                'valid_envelopes' => 'Derīgās aploksnes',
                'valid_ballots' => 'Derīgās zīmes',
                'seats' => 'Ievēlētie deputāti',
                'list' => 'Saraksts',
            ],
            'lists' => array_values($lists),
            'areas' => $areas,
        ];
    }

    private static function count(array $row, string $field, string $context): int
    {
        $value = $row[$field] ?? null;
        if (!is_int($value) || $value < 0) {
            throw new InvalidArgumentException("Brak nieujemnej liczby całkowitej CVK: {$context}.{$field}.");
        }
        return $value;
    }
}
