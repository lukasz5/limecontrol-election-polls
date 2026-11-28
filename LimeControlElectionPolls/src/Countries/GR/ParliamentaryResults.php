<?php
// SPDX-License-Identifier: GPL-2.0-or-later
declare(strict_types=1);

final class LcepGrParliamentaryResults
{
    public const SAMPLE = __DIR__ . '/../../../data/countries/gr/2023-06-25-areios-pagos.json';
    public const DECISION = 'https://www.areiospagos.gr/ekloges_2023_june/174_2023_merged_signed.pdf';

    private const LABELS = [
        'registered_voters' => 'Εγγεγραμμένοι εκλογείς',
        'voters' => 'Ψηφίσαντες',
        'valid_votes' => 'Έγκυρα ψηφοδέλτια',
        'invalid_votes' => 'Άκυρα ψηφοδέλτια',
        'blank_votes' => 'Λευκά ψηφοδέλτια',
    ];

    public static function load(string $path = self::SAMPLE): array
    {
        $content = is_readable($path) && is_file($path) ? file_get_contents($path) : false;
        if ($content === false) {
            throw new RuntimeException("Cannot read Greek election results: $path");
        }

        return self::fromJson($content);
    }

    public static function fromJson(string $content): array
    {
        $rows = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($rows) || count($rows) !== 2 || !is_array($rows['GR'] ?? null)
            || !is_array($rows['GR:D:05'] ?? null)) {
            throw new UnexpectedValueException('Expected the national and Athens A source tables.');
        }

        $national = self::counts($rows['GR']);
        $district = self::counts($rows['GR:D:05']);
        $seats = self::namedCounts($rows['GR']['seats'] ?? null);
        $listVotes = self::namedCounts($rows['GR:D:05']['list_votes'] ?? null);
        if (array_sum($seats) !== 300 || array_sum($listVotes) !== $district['valid_votes']) {
            throw new UnexpectedValueException('Seat allocation or district votes do not reconcile.');
        }

        foreach ($district as $field => $count) {
            if ($count > $national[$field]) {
                throw new UnexpectedValueException("District count exceeds national count: $field.");
            }
        }

        return [
            'schema' => 1,
            'country' => 'GR',
            'election' => ['date' => '2023-06-25', 'type' => 'parliamentary', 'name' => 'Βουλευτικές εκλογές'],
            'source' => ['authority' => 'Άρειος Πάγος', 'decision' => '174/2023', 'url' => self::DECISION],
            'count_labels' => self::LABELS,
            'areas' => [
                'GR' => [
                    'code' => 'GR', 'level' => 'country', 'name' => 'Επικράτεια', 'parent' => null,
                    'counts' => $national, 'seats' => $seats,
                ],
                'GR:D:05' => [
                    'code' => 'GR:D:05', 'level' => 'electoral_district', 'name' => "Α' Αθηνών", 'parent' => 'GR',
                    'counts' => $district, 'list_votes' => $listVotes,
                ],
            ],
        ];
    }

    private static function counts(array $row): array
    {
        $counts = [];
        foreach (array_keys(self::LABELS) as $key) {
            $counts[$key] = self::number($row['counts'][$key] ?? null);
        }
        if ($counts['voters'] > $counts['registered_voters']
            || $counts['voters'] !== $counts['valid_votes'] + $counts['invalid_votes'] + $counts['blank_votes']) {
            throw new UnexpectedValueException('Ballot counts do not reconcile.');
        }

        return $counts;
    }

    private static function namedCounts($values): array
    {
        if (!is_array($values) || $values === []) {
            throw new UnexpectedValueException('Expected a table of electoral lists.');
        }

        $counts = [];
        foreach ($values as $name => $value) {
            if (!is_string($name) || trim($name) === '') {
                throw new UnexpectedValueException('Expected a non-empty electoral list name.');
            }
            $counts[$name] = self::number($value);
        }

        return $counts;
    }

    private static function number($value): int
    {
        if (!is_string($value) || !preg_match('/\A(?:0|[1-9][0-9]{0,2}(?:\.[0-9]{3}){0,2})\z/', $value)) {
            throw new UnexpectedValueException('Expected a non-negative count in the source number format.');
        }

        return (int) str_replace('.', '', $value);
    }
}
