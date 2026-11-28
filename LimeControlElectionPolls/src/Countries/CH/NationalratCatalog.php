<?php
// SPDX-License-Identifier: GPL-2.0-or-later

/** Read-only Nationalratswahlen results from the bundled BFS snapshot. */
final class LcepChNationalratCatalog
{
    private const DATA = __DIR__ . '/../../../data/countries/ch/nationalrat-2023.json';

    public static function metadata(): array
    {
        $data = self::data();
        unset($data['areas']);
        return $data;
    }

    public static function area(int $year, string $code = 'CH'): ?array
    {
        if ($year !== 2023) {
            return null;
        }
        return self::data()['areas'][$code] ?? null;
    }

    public static function areas(): array
    {
        return self::data()['areas'];
    }

    private static function data(): array
    {
        static $data;
        if ($data === null) {
            $contents = is_readable(self::DATA) ? file_get_contents(self::DATA) : false;
            $decoded = $contents === false ? null : json_decode($contents, true);
            if (($decoded['schema'] ?? null) !== 1 || ($decoded['country'] ?? null) !== 'CH'
                || ($decoded['date'] ?? null) !== '2023-10-22' || !isset($decoded['areas']['CH'])) {
                throw new RuntimeException('Fehlende oder ungültige BFS-Daten für die Nationalratswahlen 2023.');
            }
            $data = $decoded;
        }
        return $data;
    }
}
