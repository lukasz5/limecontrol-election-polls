<?php
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace LimeControlElectionPolls\Countries\HR;

use InvalidArgumentException;
use RuntimeException;

final class PresidentialCatalog
{
    private const DATA = __DIR__ . '/../../../data/countries/hr/presidential-2024-2025.json';

    public static function election(): array
    {
        if (!is_readable(self::DATA) || ($content = file_get_contents(self::DATA)) === false) {
            throw new RuntimeException('Croatian presidential results are unavailable.');
        }
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        if (($data['schema'] ?? null) !== 1 || ($data['country'] ?? null) !== 'HR'
            || ($data['election'] ?? null) !== 'presidential-2024-2025'
            || !isset($data['rounds'][1]['territories']['HR'], $data['rounds'][2]['territories']['HR'])) {
            throw new RuntimeException('Invalid Croatian presidential results catalog.');
        }

        return $data;
    }

    public static function result(int $round, string $territory = 'HR'): array
    {
        $data = self::election();
        if (!isset($data['rounds'][$round]['territories'][$territory])) {
            throw new InvalidArgumentException('Unknown Croatian presidential round or territory.');
        }

        return $data['rounds'][$round]['territories'][$territory];
    }
}
