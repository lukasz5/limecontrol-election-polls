<?php
// SPDX-License-Identifier: GPL-2.0-or-later

final class LcepMtGeneralElection2022
{
    private const COLUMNS = [
        'district', 'registered_voters', 'votes_cast', 'invalid_votes', 'valid_votes',
        'ABBA', 'AD+PD', 'PL', 'PN', 'Volt', 'IND',
    ];
    private const CATEGORIES = [
        'registered_voters' => 'Votanti Reġistrati',
        'votes_cast' => 'Voti Mitfugħa',
        'valid_votes' => 'Voti Validi',
        'invalid_votes' => 'Voti Invalidi',
        'first_preferences' => 'L-Ewwel Preferenza',
    ];
    private const PARTIES = [
        'ABBA' => 'ABBA',
        'AD+PD' => 'AD+PD',
        'PL' => 'Partit Laburista',
        'PN' => 'Partit Nazzjonalista',
        'PP' => 'Partit Popolari',
        'Volt' => 'Volt',
        'IND' => 'Indipendenti',
    ];

    public static function import(string $csvPath): array
    {
        $csv = @fopen($csvPath, 'rb');
        if ($csv === false) {
            throw new RuntimeException('Cannot read the Malta 2022 district CSV: ' . $csvPath);
        }

        try {
            if (fgetcsv($csv, 0, ',', '"', '') !== self::COLUMNS) {
                throw new InvalidArgumentException('Unexpected Malta 2022 district CSV header.');
            }

            $districts = [];
            for ($line = 2; ($fields = fgetcsv($csv, 0, ',', '"', '')) !== false; ++$line) {
                if (count($fields) !== count(self::COLUMNS)) {
                    throw new InvalidArgumentException('Unexpected number of columns on CSV line ' . $line);
                }
                $row = [];
                foreach (self::COLUMNS as $index => $column) {
                    $field = $fields[$index];
                    if (!is_string($field) || !preg_match('/\A(?:0|[1-9][0-9]{0,5})\z/', $field)) {
                        throw new InvalidArgumentException('Invalid ' . $column . ' on CSV line ' . $line);
                    }
                    $row[$column] = (int) $field;
                }

                $district = $row['district'];
                if ($district < 1 || $district > 13 || isset($districts[$district])) {
                    throw new InvalidArgumentException('Unexpected or duplicate electoral district ' . $district);
                }
                $districts[$district] = self::districtResult($row);
            }
            if (count($districts) !== 13 || !feof($csv)) {
                throw new InvalidArgumentException('The CSV must contain all 13 electoral districts.');
            }
        } finally {
            fclose($csv);
        }
        ksort($districts);

        $national = [
            'code' => 'MT',
            'name' => 'Malta',
            'registered_voters' => array_sum(array_column($districts, 'registered_voters')),
            'votes_cast' => array_sum(array_column($districts, 'votes_cast')),
            'valid_votes' => array_sum(array_column($districts, 'valid_votes')),
            'invalid_votes' => array_sum(array_column($districts, 'invalid_votes')),
            'first_preferences' => array_fill_keys(array_keys(self::PARTIES), 0),
        ];
        foreach ($districts as $result) {
            foreach ($result['first_preferences'] as $party => $count) {
                $national['first_preferences'][$party] += $count;
            }
        }

        return [
            'schema' => 1,
            'country_code' => 'MT',
            'election' => 'Elezzjoni Ġenerali 2022',
            'election_date' => '2022-03-26',
            'authority' => 'Kummissjoni Elettorali',
            'sources' => [
                'district_report' => 'https://electoral.gov.mt/Media/Default/Documents/GEElectionReport/GE_Election_Report.pdf',
                'district_results' => 'https://electoral.gov.mt/ElectionResults/General?v=null&year=248',
                'national_first_count' => 'https://electoral.gov.mt/pr2-28-03-22-mt',
            ],
            'category_labels' => self::CATEGORIES,
            'first_preference_labels' => self::PARTIES,
            'district_first_preference_derivations' => ['PP' => 'valid_votes_minus_other_first_preferences'],
            'national' => $national,
            'districts' => array_values($districts),
        ];
    }

    private static function districtResult(array $row): array
    {
        $district = $row['district'];
        if ($row['votes_cast'] > $row['registered_voters']
            || $row['valid_votes'] + $row['invalid_votes'] !== $row['votes_cast']) {
            throw new InvalidArgumentException('Inconsistent ballot totals in electoral district ' . $district);
        }

        $published = array_intersect_key($row, self::PARTIES);
        // The national release identifies Partit Popolari as the sole category absent from the report extract.
        $row['PP'] = $row['valid_votes'] - array_sum($published);
        if ($row['PP'] < 0) {
            throw new InvalidArgumentException('First preferences exceed valid votes in electoral district ' . $district);
        }

        $firstPreferences = [];
        foreach (self::PARTIES as $code => $label) {
            $firstPreferences[$code] = $row[$code];
        }
        return [
            'code' => sprintf('MT-D%02d', $district),
            'name' => 'Distrett Elettorali ' . $district,
            'district_number' => $district,
            'registered_voters' => $row['registered_voters'],
            'votes_cast' => $row['votes_cast'],
            'valid_votes' => $row['valid_votes'],
            'invalid_votes' => $row['invalid_votes'],
            'first_preferences' => $firstPreferences,
        ];
    }
}
