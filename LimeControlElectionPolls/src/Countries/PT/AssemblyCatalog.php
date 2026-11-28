<?php
// SPDX-License-Identifier: GPL-2.0-or-later

namespace LimeControlElectionPolls\Countries\PT;

/** Read-only catalog for the official 2025 Assembleia da República results. */
final class AssemblyCatalog
{
    private const DATA = __DIR__ . '/../../../data/countries/pt/ar-2025.json';

    private static $catalog;

    public static function years(): array
    {
        return [2025];
    }

    public static function metadata(int $year): array
    {
        $catalog = self::load($year);
        unset($catalog['areas']);
        return $catalog;
    }

    public static function area(int $year, string $code = 'PT'): ?array
    {
        if (!in_array($year, self::years(), true)) {
            return null;
        }

        $areas = self::load($year)['areas'];
        if (!isset($areas[$code])) {
            return null;
        }

        $area = $areas[$code];
        $area['children'] = [];
        if ($code === 'PT') {
            foreach ($areas as $child) {
                if ($child['parent'] === $code) {
                    $area['children'][] = [
                        'code' => $child['code'],
                        'name' => $child['name'],
                        'level' => $child['level'],
                    ];
                }
            }
        }
        return $area;
    }

    private static function load(int $year): array
    {
        if (!in_array($year, self::years(), true)) {
            throw new \InvalidArgumentException('Ano da eleição não suportado.');
        }
        if (self::$catalog === null) {
            $contents = is_readable(self::DATA) ? file_get_contents(self::DATA) : false;
            $catalog = $contents === false ? null : json_decode($contents, true);
            if (($catalog['schema'] ?? null) !== 1 || ($catalog['country'] ?? null) !== 'PT'
                || ($catalog['year'] ?? null) !== $year || !isset($catalog['areas']['PT'])) {
                throw new \RuntimeException('Dados inválidos para a eleição da Assembleia da República.');
            }
            self::$catalog = $catalog;
        }
        return self::$catalog;
    }
}
