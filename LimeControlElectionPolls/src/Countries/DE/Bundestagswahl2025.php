<?php
// SPDX-License-Identifier: GPL-2.0-or-later

/** Imports the final federal kerg2.csv for Bundestagswahl 2025. */
final class LcepDeBundestagswahl2025
{
    private const SOURCE = 'https://www.bundeswahlleiterin.de/bundestagswahlen/2025/ergebnisse/opendata/btw25/csv/kerg2.csv';
    private const BALLOTS = ['1' => 'Erststimmen', '2' => 'Zweitstimmen'];
    private const PARENT_LEVEL = ['Bund' => '', 'Land' => 'BUND', 'Wahlkreis' => 'LAND'];
    private const SYSTEM_ROWS = [
        'Wahlberechtigte' => [''],
        'Wählende' => [''],
        'Gültige' => ['1', '2'],
        'Ungültige' => ['1', '2'],
    ];

    public static function import(string $path): array
    {
        $csv = @fopen($path, 'rb');
        if ($csv === false) {
            throw new RuntimeException('Cannot open CSV: ' . $path);
        }

        try {
            $hash = hash_init('sha256');
            hash_update_stream($hash, $csv);
            if (!rewind($csv)) {
                throw new RuntimeException('The import requires a seekable CSV file.');
            }

            [$stand, $header] = self::readHeader($csv);
            $areas = [];
            $line = 10;
            while (($fields = fgetcsv($csv, 0, ';', '"', '')) !== false) {
                ++$line;
                if ($fields === [null]) {
                    continue;
                }
                if (count($fields) !== count($header)) {
                    throw new UnexpectedValueException("Unexpected CSV width at row $line.");
                }
                self::addRow($areas, array_combine($header, $fields), $line);
            }
            self::validate($areas);
            ksort($areas, SORT_STRING);

            return [
                'schema' => 1,
                'country' => 'DE',
                'election' => 'Bundestagswahl 2025',
                'electionDate' => '2025-02-23',
                'status' => 'Endgültig',
                'source' => [
                    'publisher' => 'Die Bundeswahlleiterin',
                    'copyright' => 'Die Bundeswahlleiterin, Wiesbaden 2025',
                    'license' => 'Datenlizenz Deutschland – Namensnennung – Version 2.0',
                    'licenseUrl' => 'https://www.govdata.de/dl-de/by-2-0',
                    'url' => self::SOURCE,
                    'stand' => $stand,
                    'sha256' => hash_final($hash),
                ],
                'areas' => $areas,
            ];
        } finally {
            fclose($csv);
        }
    }

    private static function readHeader($csv): array
    {
        $preamble = [];
        for ($i = 0; $i < 9; ++$i) {
            $row = fgetcsv($csv, 0, ';', '"', '');
            if ($row === false) {
                throw new UnexpectedValueException('Incomplete kerg2.csv preamble.');
            }
            $preamble[] = $row;
        }
        if (array_slice($preamble[4], 0, 2) !== ['Status:', 'Endgültig']
            || ($preamble[5][0] ?? '') !== 'Stand:' || count($preamble[5]) < 3) {
            throw new UnexpectedValueException('Expected a final kerg2.csv result (Endgültig).');
        }

        $header = fgetcsv($csv, 0, ';', '"', '');
        $required = [
            'Wahlart', 'Wahltag', 'Gebietsart', 'Gebietsnummer', 'Gebietsname',
            'UegGebietsart', 'UegGebietsnummer', 'Gruppenart', 'Gruppenname', 'Stimme', 'Anzahl',
        ];
        if ($header === false || array_diff($required, $header) || count($header) !== count(array_unique($header))) {
            throw new UnexpectedValueException('Unexpected kerg2.csv header.');
        }
        return [$preamble[5][1] . ' ' . $preamble[5][2], $header];
    }

    private static function addRow(array &$areas, array $row, int $line): void
    {
        $level = $row['Gebietsart'];
        $number = $row['Gebietsnummer'];
        $parentNumber = $row['UegGebietsnummer'];
        if ($row['Wahlart'] !== 'BT' || $row['Wahltag'] !== '23.02.2025' || $row['Gebietsname'] === ''
            || !isset(self::PARENT_LEVEL[$level]) || self::PARENT_LEVEL[$level] !== $row['UegGebietsart']
            || !preg_match('/^[0-9]+$/D', $number)
            || !preg_match('/^[0-9]*$/D', $parentNumber)
            || ($level === 'Bund') !== ($parentNumber === '')) {
            throw new UnexpectedValueException("Unexpected election or area at CSV row $line.");
        }

        $key = $level . ':' . $number;
        $parent = match ($level) {
            'Bund' => null,
            'Land' => 'Bund:' . $parentNumber,
            'Wahlkreis' => 'Land:' . $parentNumber,
        };
        $identity = ['level' => $level, 'number' => $number, 'name' => $row['Gebietsname'], 'parent' => $parent];
        $areas[$key] ??= $identity + ['totals' => [], 'votes' => []];
        if (array_intersect_key($areas[$key], $identity) !== $identity) {
            throw new UnexpectedValueException("Conflicting area metadata at CSV row $line.");
        }

        // A blank Anzahl is absence of a current value. VorpAnzahl belongs to 2021.
        if ($row['Anzahl'] === '') {
            return;
        }
        $count = filter_var($row['Anzahl'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $type = $row['Gruppenart'];
        $name = $row['Gruppenname'];
        $ballot = $row['Stimme'];
        if ($count === false || $name === '') {
            throw new UnexpectedValueException("Invalid current result at CSV row $line.");
        }

        $area = &$areas[$key];
        if ($type === 'System-Gruppe' && in_array($ballot, self::SYSTEM_ROWS[$name] ?? [], true)) {
            $total = $ballot === '' ? $name : $name . ' ' . self::BALLOTS[$ballot];
            $counts = &$area['totals'];
        } elseif (in_array($type, ['Partei', 'Einzelbewerber/Wählergruppe'], true) && isset(self::BALLOTS[$ballot])) {
            $total = $name;
            $counts = &$area['votes'][self::BALLOTS[$ballot]][$type];
        } else {
            throw new UnexpectedValueException("Unexpected ballot or group at CSV row $line.");
        }

        if (isset($counts[$total])) {
            throw new UnexpectedValueException("Duplicate current result at CSV row $line.");
        }
        $counts[$total] = $count;
    }

    private static function validate(array $areas): void
    {
        $expected = ['Bund:99'];
        foreach (range(1, 16) as $number) {
            $expected[] = sprintf('Land:%02d', $number);
        }
        foreach (range(1, 299) as $number) {
            $expected[] = sprintf('Wahlkreis:%03d', $number);
        }
        if (count($areas) !== count($expected) || array_diff($expected, array_keys($areas))) {
            throw new UnexpectedValueException('Expected Bund:99, 16 Länder and 299 Wahlkreise.');
        }

        $rollups = [];
        foreach ($areas as $key => $area) {
            $totals = $area['totals'];
            if (count($totals) !== 6 || $totals['Wählende'] > $totals['Wahlberechtigte']) {
                throw new UnexpectedValueException('Incomplete or invalid totals for ' . $key . '.');
            }
            foreach (self::BALLOTS as $ballot) {
                $valid = $totals['Gültige ' . $ballot];
                $groupCounts = array_sum(array_map('array_sum', $area['votes'][$ballot] ?? []));
                if ($groupCounts !== $valid || $valid + $totals['Ungültige ' . $ballot] !== $totals['Wählende']) {
                    throw new UnexpectedValueException('Unbalanced ' . $ballot . ' for ' . $key . '.');
                }
            }
            if ($area['parent'] !== null) {
                foreach ($totals as $name => $count) {
                    $parent = $area['parent'];
                    $rollups[$parent][$name] = ($rollups[$parent][$name] ?? 0) + $count;
                }
            }
        }

        foreach ($areas as $key => $area) {
            if ($area['level'] !== 'Wahlkreis' && $area['totals'] != ($rollups[$key] ?? [])) {
                throw new UnexpectedValueException('Child totals do not match ' . $key . '.');
            }
        }
        if (array_diff_key($rollups, $areas)) {
            throw new UnexpectedValueException('A parent area is missing.');
        }
    }
}
