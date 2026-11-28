<?php
// SPDX-License-Identifier: GPL-2.0-or-later

/** Read-only catalogue of the final Austrian Nationalratswahl 2024 results. */
final class LcepAtNationalratswahlCatalog
{
    private const DATA = __DIR__ . '/../../../data/countries/at/nationalratswahl-2024.json';

    public static function dataset(): array
    {
        static $data;
        if ($data === null) {
            $json = file_get_contents(self::DATA);
            $decoded = $json === false ? null : json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            if (($decoded['schema'] ?? null) !== 1 || ($decoded['country'] ?? null) !== 'AT'
                || !isset($decoded['areas']['G00000'])) {
                throw new RuntimeException('Ungültiger Datenbestand zur Nationalratswahl 2024.');
            }
            $data = $decoded;
        }
        return $data;
    }

    public static function area(string $code = 'G00000'): ?array
    {
        return self::dataset()['areas'][$code] ?? null;
    }

    /** @return array<string, array> Direct geographic children keyed by source GKZ. */
    public static function children(string $code): array
    {
        return array_filter(self::dataset()['areas'], static function (array $area) use ($code): bool {
            return $area['parent'] === $code;
        });
    }
}
