<?php
// SPDX-License-Identifier: GPL-2.0-or-later

namespace LimeControlElectionPolls\Countries\CZ;

final class President2023Catalog
{
    private const DATA = __DIR__ . '/../../../data/countries/cz/president-2023.json';

    public static function metadata(): array
    {
        $data = file_get_contents(self::DATA);
        if ($data === false) {
            throw new \RuntimeException('Soubor výsledků volby prezidenta republiky 2023 nelze načíst.');
        }
        $pack = json_decode($data, true, 512, JSON_THROW_ON_ERROR);
        if (($pack['schema_version'] ?? null) !== 1 || ($pack['country_code'] ?? null) !== 'CZ'
            || ($pack['year'] ?? null) !== 2023 || !isset($pack['rounds'][1]['areas'], $pack['rounds'][2]['areas'])) {
            throw new \RuntimeException('Neplatný soubor výsledků volby prezidenta republiky 2023.');
        }
        return $pack;
    }

    public static function area(int $round, string $code): ?array
    {
        return self::metadata()['rounds'][$round]['areas'][$code] ?? null;
    }
}
