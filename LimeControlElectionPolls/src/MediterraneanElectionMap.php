<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/Text.php';
require_once __DIR__ . '/CampaignCountries.php';

final class LcepMediterraneanElectionMap
{
    // Constituencies in the commission's complete 6 March 2022 nomination list.
    // Other affiliations ran in all thirteen districts. The count archive pads non-entries with zeroes.
    private const MT_NOMINATIONS = [
        'Volt'=>[8, 9, 10, 11],
        'Indipendenti'=>[1, 2, 3, 10, 11, 12, 13],
    ];

    public static function layer(string $country, string $contest): ?array
    {
        $contests = ['GR'=>'2023-06-25-areios-pagos', 'MT'=>'general-election-2022'];
        if (($contests[$country] ?? null) !== $contest) return null;

        $path = dirname(__DIR__) . '/data/election-maps/mediterranean/' . $country . '.json';
        $layer = json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
        $areas = LcepCampaignCountries::areas($country, $contest);
        unset($areas[$country]);
        if (array_diff_key($areas, $layer['features']) || array_diff_key($layer['features'], $areas)) {
            throw new UnexpectedValueException(LcepText::t('Zasięg granic i wyników wyborów jest różny.'));
        }
        foreach ($layer['features'] as $code=>$polygons) {
            $result = LcepCampaignCountries::result($country, $contest, $code);
            $counts = array_column($result['rows'], 1, 0);
            if ($country === 'MT') {
                $number = (int)substr($code, 4);
                foreach (self::MT_NOMINATIONS as $option=>$districts) {
                    if (!in_array($number, $districts, true)) {
                        if ($counts[$option] !== 0) throw new UnexpectedValueException(LcepText::t('Głosy poza listą nominacji.'));
                        unset($counts[$option]);
                    }
                }
            }
            $total = array_sum($counts);
            $values = [];
            if ($total > 0) {
                foreach ($counts as $option=>$count) $values[$option] = 100 * $count / $total;
            }
            $layer['features'][$code] = ['name'=>$areas[$code], 'polygons'=>$polygons, 'values'=>$values];
        }
        return $layer;
    }
}
