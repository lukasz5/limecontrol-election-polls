<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/Text.php';
require_once __DIR__ . '/CampaignCountries.php';

/** Match geometry to the existing archive before reading results for the selected election/round. */
final class LcepInternationalElectionMap
{
    private const COUNTRIES = ['AT','BE','BG','CH','CZ','DK','ES','FI','FR','HR','HU','IE','IT','LT','NL','PT','RO','SE','SK'];

    public static function layer(string $country, string $contest): ?array
    {
        if (!in_array($country, self::COUNTRIES, true) || !isset(LcepCampaignCountries::contests($country)[$contest])) return null;
        $file = dirname(__DIR__) . '/data/election-maps/world/' . $country . '.json';
        if (!is_file($file)) return null;
        $layer = json_decode(file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
        if (!in_array($contest, $layer['contests'], true)) return null;
        $areas = LcepCampaignCountries::areas($country, $contest);
        $features = [];
        foreach ($layer['features'] as $code=>$polygons) {
            if (!isset($areas[$code])) throw new UnexpectedValueException(LcepText::t('Geometria nie ma odpowiednika w wybranych wynikach: {0}', [$code]));
            $table = LcepCampaignCountries::result($country, $contest, $code);
            $features[$code] = ['name'=>$areas[$code], 'polygons'=>$polygons, 'values'=>self::values($country, $table['rows'])];
        }
        $layer['features'] = $features;
        return $layer;
    }

    private static function values(string $country, array $rows): array
    {
        if ($country === 'ES') {
            $counts = $rows[0] ?? [];
            return !empty($counts[0]) && isset($counts[1]) ? ['Frekwencja'=>100.0 * $counts[1] / $counts[0]] : [];
        }
        $publishedShare = ['CH'=>1, 'FR'=>2];
        if (isset($publishedShare[$country])) {
            $values = [];
            foreach ($rows as $row) {
                $val = $row[$publishedShare[$country]] ?? null;
                if (is_numeric($val)) $values[$row[0]] = (float)$val;
            }
            return $values;
        }
        // Lithuania publishes booth and postal votes separately; column 3 contains their sum.
        $column = $country === 'LT' ? 3 : 1;
        $counts = [];
        foreach ($rows as $row) {
            if (!isset($row[$column]) || !is_numeric($row[$column])) return [];
            $counts[$row[0]] = ($counts[$row[0]] ?? 0) + (int)$row[$column];
        }
        $denominator = array_sum($counts);
        if (!$denominator) return [];
        foreach ($counts as $key=>$count) $counts[$key] = 100.0 * $count / $denominator;
        return $counts;
    }
}
