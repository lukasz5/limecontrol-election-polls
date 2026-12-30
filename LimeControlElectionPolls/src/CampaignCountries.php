<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/Text.php';
require_once __DIR__ . '/WesternCampaignCountries.php';
require_once __DIR__ . '/OtherCampaignCountries.php';
require_once __DIR__ . '/CommitteeAreas.php';
require_once __DIR__ . '/PkwCatalog.php';

/** The project country is the authority for all lookup keys, including survey aliases. */
final class LcepCampaignCountries
{
    private const PROVIDERS = [LcepWesternCampaignCountries::class, LcepOtherCampaignCountries::class];
    private static $territories = [];
    private static $parents = [];

    public static function names(): array
    {
        $names = [];
        foreach (self::PROVIDERS as $provider) $names += $provider::names();
        asort($names, SORT_NATURAL | SORT_FLAG_CASE);
        return ['PL' => LcepText::t('Polska')] + $names;
    }

    private const NON_EURO_CURRENCIES = ['CH'=>'CHF', 'CZ'=>'CZK', 'DK'=>'DKK', 'HU'=>'HUF', 'PL'=>'PLN', 'RO'=>'RON', 'SE'=>'SEK', 'US'=>'USD'];

    public static function defaultCurrency(string $country): string
    {
        if (!isset(self::names()[$country])) throw new DomainException(LcepText::t('Wybierz kraj dostępny w planerze.'));
        return self::NON_EURO_CURRENCIES[$country] ?? 'EUR';
    }

    public static function currencies(): array
    {
        $codes = array_values(self::NON_EURO_CURRENCIES);
        $codes[] = 'EUR';
        sort($codes, SORT_STRING);
        return $codes;
    }

    public static function currencyLabel(string $currency): string
    {
        return $currency === 'PLN' ? LcepText::t('zł') : $currency;
    }

    private static function provider(string $country): string
    {
        foreach (self::PROVIDERS as $provider) {
            if (isset($provider::names()[$country])) return $provider;
        }
        throw new DomainException(LcepText::t('Wybierz kraj dostępny w planerze.'));
    }

    public static function contests(string $country): array
    {
        if ($country === 'PL') return ['sejmik-2024' => LcepText::t('Sejmiki województw 2024'), 'sejmik-2018' => LcepText::t('Sejmiki województw 2018')];
        $provider = self::provider($country);
        return $provider::contests($country);
    }

    public static function areas(string $country, string $contest): array
    {
        if (!isset(self::contests($country)[$contest])) throw new DomainException(LcepText::t('Wybierz dostępne wybory w tym kraju.'));
        if ($country === 'PL') return LcepPkwCatalog::planningAreas((int) substr($contest, -4));
        $provider = self::provider($country);
        return $provider::areas($country, $contest);
    }

    public static function territories(string $country): array
    {
        if (!isset(self::$territories[$country])) {
            if ($country === 'PL') return self::$territories['PL'] = LcEpCommitteeAreas::catalog('PL');
            $all = [];
            foreach (self::contests($country) as $contest => $label) $all += self::areas($country, $contest);
            self::$territories[$country] = $all;
        }
        return self::$territories[$country];
    }

    public static function parents(string $country): array
    {
        if (!isset(self::$parents[$country])) {
            $territories = self::territories($country);
            $parents = [];
            if ($country === 'PL') {
                foreach ($territories as $code => $name) $parents[$code] = LcEpCommitteeAreas::parent($code);
            } else {
                $provider = self::provider($country);
                $parents = $provider::parents($country) + array_fill_keys(array_keys($territories), $country);
            }
            $parents[$country] = null;
            self::$parents[$country] = $parents;
        }
        return self::$parents[$country];
    }

    public static function contains(array $parents, string $ancestor, string $unit): bool
    {
        while (array_key_exists($unit, $parents)) {
            if ($ancestor === $unit) return true;
            $unit = $parents[$unit];
            if ($unit === null) break;
        }
        return false;
    }

    public static function result(string $country, string $contest, string $area): array
    {
        if (!isset(self::areas($country, $contest)[$area])) throw new DomainException(LcepText::t('Ten obszar nie występuje w wybranych wynikach.'));
        if ($country === 'PL') {
            $year = (int) substr($contest, -4);
            $page = LcepPkwCatalog::area($year, $area);
            $rows = [];
            foreach ($page['committees'] as $committee) $rows[] = [$committee['name'], $committee['votes']];
            return ['columns' => [LcepText::t('Komitet'), LcepText::t('Głosy ważne')], 'rows' => $rows, 'source' => LcepPkwCatalog::metadata($year)['source_page']];
        }
        $provider = self::provider($country);
        return $provider::result($country, $contest, $area);
    }

    public static function label(string $country, string $area): string
    {
        $name = self::names()[$country];
        if ($area === $country) return $name;
        return $name . ' · ' . (self::territories($country)[$area] ?? $area);
    }
}
