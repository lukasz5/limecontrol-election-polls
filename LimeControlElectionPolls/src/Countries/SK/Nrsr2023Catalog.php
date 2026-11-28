<?php
// SPDX-License-Identifier: GPL-2.0-or-later

/** Read-only results for the 2023 election to the Národná rada Slovenskej republiky. */
final class LcepSkNrsr2023Catalog
{
    private const DATA = __DIR__ . '/../../../data/countries/sk/nrsr-2023.json';

    public static function load(): array
    {
        $content = file_get_contents(self::DATA);
        if ($content === false) {
            throw new RuntimeException('Chýba súbor s výsledkami volieb do Národnej rady Slovenskej republiky 2023.');
        }

        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        if (($data['schema'] ?? null) !== 1 || ($data['country'] ?? null) !== 'SK'
            || ($data['election_date'] ?? null) !== '2023-09-30'
            || empty($data['political_subjects']) || empty($data['results']['SK'])) {
            throw new RuntimeException('Neplatný súbor s výsledkami volieb do Národnej rady Slovenskej republiky 2023.');
        }
        return $data;
    }
}
