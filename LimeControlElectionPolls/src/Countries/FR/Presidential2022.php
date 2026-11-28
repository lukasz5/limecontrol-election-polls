<?php
// SPDX-License-Identifier: GPL-2.0-or-later

namespace LimeControlElectionPolls\Countries\FR;

use RuntimeException;

final class Presidential2022
{
    private const DATA = __DIR__ . '/../../../data/countries/fr/presidential-2022.json';

    private const SOURCES = [
        1 => 'https://www.data.gouv.fr/fr/datasets/r/8b4d68f6-4490-4afc-b632-6c259073a4b9',
        2 => 'https://www.data.gouv.fr/fr/datasets/r/8986f174-d47e-46e5-a499-5d352d9422b3',
    ];

    private const HEADER = [
        'Code du département', 'Libellé du département', 'Etat saisie', 'Inscrits',
        'Abstentions', '% Abs/Ins', 'Votants', '% Vot/Ins', 'Blancs', '% Blancs/Ins',
        '% Blancs/Vot', 'Nuls', '% Nuls/Ins', '% Nuls/Vot', 'Exprimés', '% Exp/Ins',
        '% Exp/Vot', 'Sexe', 'Nom', 'Prénom', 'Voix', '% Voix/Ins', '% Voix/Exp',
    ];

    private const COUNT_COLUMNS = [
        'Inscrits' => 3,
        'Abstentions' => 4,
        'Votants' => 6,
        'Blancs' => 8,
        'Nuls' => 11,
        'Exprimés' => 14,
    ];

    public static function load(): array
    {
        return json_decode(self::read(self::DATA), true, 512, JSON_THROW_ON_ERROR);
    }

    /** Import the two definitive departmental TXT exports from Ministère de l’Intérieur. */
    public static function import(string $firstTour, string $secondTour): array
    {
        [$firstTerritories, $first] = self::importTour($firstTour, 1, 12);
        [$secondTerritories, $second] = self::importTour($secondTour, 2, 2);
        if ($firstTerritories !== $secondTerritories) {
            throw new RuntimeException('Les périmètres des deux tours diffèrent.');
        }
        return [
            'schema' => 1,
            'country' => 'FR',
            'election' => 'Élection présidentielle 2022',
            'publisher' => 'Ministère de l’Intérieur',
            'territories' => array_values($firstTerritories),
            'tours' => [$first, $second],
        ];
    }

    private static function importTour(string $path, int $tour, int $candidateCount): array
    {
        $bytes = self::read($path);
        $contents = iconv('Windows-1252', 'UTF-8', $bytes);
        if ($contents === false) {
            throw new RuntimeException("Encodage illisible au tour $tour.");
        }
        $lines = preg_split('/\r\n|\n|\r/', rtrim($contents, "\r\n"));
        $header = str_getcsv(array_shift($lines), ';', '"', '');
        if ($header !== self::HEADER) {
            throw new RuntimeException("En-tête inattendu au tour $tour.");
        }

        $territories = [];
        $results = [];
        $counts = array_fill_keys(array_keys(self::COUNT_COLUMNS), 0);
        $votes = [];
        foreach ($lines as $index => $line) {
            $row = str_getcsv($line, ';', '"', '');
            $location = "tour $tour, ligne " . ($index + 2);
            $code = $row[0];
            if (count($row) !== 17 + 6 * $candidateCount || $row[2] !== 'Complet'
                || !preg_match('/\A[0-9A-Z]{2}\z/', $code)
                || $row[1] === '' || isset($territories[$code])) {
                throw new RuntimeException("Ligne incomplète, invalide ou dupliquée ($location).");
            }
            $territories[$code] = ['code' => $code, 'name' => $row[1], 'type' => self::territoryType($code)];
            $result = self::readResult($row, $location);
            if ($votes === []) {
                $votes = array_fill_keys(array_keys($result['Voix']), 0);
            }
            if (array_keys($result['Voix']) !== array_keys($votes)) {
                throw new RuntimeException("Liste des candidats incohérente ($location).");
            }
            foreach (self::COUNT_COLUMNS as $label => $_) {
                $counts[$label] += $result[$label];
            }
            foreach ($result['Voix'] as $candidate => $value) {
                $votes[$candidate] += $value;
            }
            $results[$code] = $result;
        }

        $expectedCodes = array_diff(range(1, 95), [20]);
        $expectedCodes = array_map(static function (int $number): string {
            return sprintf('%02d', $number);
        }, $expectedCodes);
        $expectedCodes = array_merge($expectedCodes, ['2A', '2B', 'ZA', 'ZB', 'ZC', 'ZD', 'ZM', 'ZN', 'ZP', 'ZS', 'ZW', 'ZX', 'ZZ']);
        if (array_diff($expectedCodes, array_keys($territories)) || count($territories) !== count($expectedCodes)) {
            throw new RuntimeException("Périmètre incomplet ou inattendu au tour $tour.");
        }
        ksort($territories, SORT_STRING);
        ksort($results, SORT_STRING);
        return [$territories, [
            'tour' => $tour,
            'source' => ['url' => self::SOURCES[$tour], 'sha256' => hash('sha256', $bytes)],
            'national' => ['name' => 'France entière'] + $counts + ['Voix' => $votes],
            'results_by_code' => $results,
        ]];
    }

    private static function readResult(array $row, string $location): array
    {
        $result = [];
        foreach (self::COUNT_COLUMNS as $label => $column) {
            $result[$label] = self::number($row[$column], $location);
        }
        $votes = [];
        for ($column = 17; $column < count($row); $column += 6) {
            $lastName = $row[$column + 1];
            $firstName = $row[$column + 2];
            $candidate = $firstName . ' ' . $lastName;
            if ($firstName === '' || $lastName === '' || isset($votes[$candidate])) {
                throw new RuntimeException("Candidat manquant ou en double ($location).");
            }
            $votes[$candidate] = self::number($row[$column + 3], $location);
        }
        if ($result['Inscrits'] !== $result['Abstentions'] + $result['Votants']
            || $result['Votants'] !== $result['Blancs'] + $result['Nuls'] + $result['Exprimés']
            || $result['Exprimés'] !== array_sum($votes)) {
            throw new RuntimeException("Totaux incohérents ($location).");
        }
        ksort($votes, SORT_STRING);
        return $result + ['Voix' => $votes];
    }

    private static function territoryType(string $code): string
    {
        if ($code === 'ZZ') {
            return 'Français établis hors de France';
        }
        if (in_array($code, ['ZA', 'ZB', 'ZC', 'ZD', 'ZM'], true)) {
            return 'Département d’outre-mer';
        }
        return $code[0] === 'Z' ? 'Autre territoire d’outre-mer' : 'Département métropolitain';
    }

    private static function number(string $value, string $location): int
    {
        if (!preg_match('/\A[0-9]{1,9}\z/', $value)) {
            throw new RuntimeException("Nombre de voix ou d’électeurs invalide ($location).");
        }
        return (int) $value;
    }

    private static function read(string $path): string
    {
        $contents = is_readable($path) ? file_get_contents($path) : false;
        if ($contents === false) {
            throw new RuntimeException("Fichier illisible : $path");
        }
        return $contents;
    }
}
