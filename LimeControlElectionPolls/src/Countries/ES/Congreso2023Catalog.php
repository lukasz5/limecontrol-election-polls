<?php
// SPDX-License-Identifier: GPL-2.0-or-later

final class LcepEsCongreso2023Catalog
{
    private const DATA = __DIR__ . '/../../../data/countries/es/congreso-2023.json';

    public static function load(): array
    {
        $contents = file_get_contents(self::DATA);
        if ($contents === false) {
            throw new RuntimeException('No se pudo leer el resumen del Congreso de los Diputados.');
        }
        $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        if (($data['schema'] ?? null) !== 1
            || ($data['country']['code'] ?? null) !== 'ES'
            || ($data['election']['date'] ?? null) !== '2023-07-23'
            || !is_array($data['national'] ?? null)
            || !is_array($data['constituencies'] ?? null)) {
            throw new RuntimeException('Formato incorrecto del resumen del Congreso de los Diputados.');
        }
        return $data;
    }
}
