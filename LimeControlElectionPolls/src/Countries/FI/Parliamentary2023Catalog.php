<?php

declare(strict_types=1);

namespace LimeControlElectionPolls\Countries\FI;

final class Parliamentary2023Catalog
{
    public static function catalog(): array
    {
        $path = __DIR__ . '/../../../data/countries/fi/eduskuntavaalit-2023.json';
        $json = file_get_contents($path);
        if ($json === false) {
            throw new \RuntimeException('Cannot read the Eduskuntavaalit 2023 catalog.');
        }

        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    public static function area(string $code = 'FI'): ?array
    {
        foreach (self::catalog()['areas'] as $area) {
            if ($area['code'] === $code) {
                return $area;
            }
        }

        return null;
    }
}
