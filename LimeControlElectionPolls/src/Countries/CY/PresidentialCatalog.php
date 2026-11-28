<?php
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/** Read-only aggregate results for the Republic of Cyprus presidential election of 2023. */
final class LcepCyPresidentialCatalog
{
    private const DATA = __DIR__ . '/../../../data/countries/cy/presidential-2023.json';

    public static function election(): array
    {
        $contents = file_get_contents(self::DATA);
        $data = $contents === false ? null : json_decode($contents, true);
        if (!is_array($data) || ($data['schema'] ?? null) !== 1
            || ($data['country'] ?? null) !== 'CY'
            || ($data['election'] ?? null) !== 'presidential-2023'
            || !is_array($data['rounds'] ?? null)) {
            throw new RuntimeException('Invalid Cyprus presidential election data.');
        }

        return $data;
    }

    /** Return one official reporting row, or null for an unknown round or area. */
    public static function area(int $round, string $code = 'CY'): ?array
    {
        foreach (self::election()['rounds'] as $result) {
            if ($result['round'] === $round) {
                return $result['areas'][$code] ?? null;
            }
        }

        return null;
    }
}
