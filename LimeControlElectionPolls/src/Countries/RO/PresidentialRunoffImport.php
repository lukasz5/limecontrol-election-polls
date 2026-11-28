<?php

declare(strict_types=1);

namespace LimeControlElectionPolls\Countries\RO;

use InvalidArgumentException;
use RuntimeException;

final class PresidentialRunoffImport
{
    private const COUNT_LABELS = [
        'registered_permanent' => 'Alegători înscriși în listele electorale permanente',
        'voters' => 'Alegători care s-au prezentat la urne',
        'valid_votes' => 'Voturi valabil exprimate',
        'invalid_votes' => 'Voturi nule',
    ];

    private const CANDIDATES = [
        'simion' => 'George-Nicolae Simion',
        'dan' => 'Nicușor-Daniel Dan',
    ];

    public static function fromCsv(string $path): array
    {
        $file = fopen($path, 'rb');
        if ($file === false) {
            throw new RuntimeException("Unable to open CSV: $path");
        }

        $columns = array_merge(
            ['area_id', 'area_name', 'level', 'authority', 'source_url'],
            array_keys(self::COUNT_LABELS),
            array_keys(self::CANDIDATES)
        );
        $results = [];
        try {
            if (fgetcsv($file, 0, ',', '"', '') !== $columns) {
                throw new InvalidArgumentException('Unexpected RO CSV header');
            }
            while (($row = fgetcsv($file, 0, ',', '"', '')) !== false) {
                if (count($row) !== count($columns)) {
                    throw new InvalidArgumentException('Unexpected number of RO CSV fields');
                }
                $row = array_combine($columns, $row);
                $id = $row['area_id'];
                $expectedLevel = $id === 'RO' ? 'country' : 'county';
                if (!preg_match('/\ARO(?:-[A-Z]{2})?\z/', $id)
                    || $row['level'] !== $expectedLevel || isset($results[$id])
                    || trim($row['area_name']) === '' || trim($row['authority']) === ''
                    || !filter_var($row['source_url'], FILTER_VALIDATE_URL)
                    || parse_url($row['source_url'], PHP_URL_SCHEME) !== 'https'
                ) {
                    throw new InvalidArgumentException("Invalid or duplicate area: $id");
                }

                $counts = self::readCounts($row, array_keys(self::COUNT_LABELS));
                $votes = self::readCounts($row, array_keys(self::CANDIDATES));
                if (array_sum($votes) !== $counts['valid_votes']
                    || $counts['valid_votes'] + $counts['invalid_votes'] > $counts['voters']
                ) {
                    throw new InvalidArgumentException("Inconsistent vote counts: $id");
                }

                $results[$id] = [
                    'area_id' => $id,
                    'area_name' => $row['area_name'],
                    'level' => $row['level'],
                    'source' => ['authority' => $row['authority'], 'url' => $row['source_url']],
                    'counts' => $counts,
                    'candidate_votes' => $votes,
                ];
            }
        } finally {
            fclose($file);
        }

        if (!isset($results['RO']) || count($results) < 2) {
            throw new InvalidArgumentException('Expected a national result and at least one county');
        }
        ksort($results, SORT_STRING);

        return [
            'schema_version' => 1,
            'country_code' => 'RO',
            'election_id' => 'ro-presidential-2025-round-2',
            'election_name' => 'Alegeri pentru Președintele României',
            'date' => '2025-05-18',
            'round' => 2,
            'county_coverage' => 'sample',
            'level_labels' => ['country' => 'România', 'county' => 'Județ'],
            'count_labels' => self::COUNT_LABELS,
            'candidates' => self::CANDIDATES,
            'results' => array_values($results),
        ];
    }

    private static function readCounts(array $row, array $fields): array
    {
        $counts = [];
        foreach ($fields as $field) {
            $value = filter_var($row[$field], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($value === false) {
                throw new InvalidArgumentException("Invalid count for {$row['area_id']}: $field");
            }
            $counts[$field] = $value;
        }
        return $counts;
    }
}
