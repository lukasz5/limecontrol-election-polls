<?php
// SPDX-License-Identifier: GPL-2.0-or-later

/** Offline access to the 2025 Irish presidential election First Count. */
final class LcepIePresidentialArchive
{
    public static function election(): array
    {
        $file = __DIR__ . '/../../../data/countries/ie/presidential-2025.json';
        $json = file_get_contents($file);
        if ($json === false) {
            throw new RuntimeException('The Irish presidential election dataset could not be read.');
        }

        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    public static function result(string $area = 'IE'): ?array
    {
        $election = self::election();
        if ($area === 'IE') {
            return $election['national'];
        }

        return $election['constituencies'][$area] ?? null;
    }
}
