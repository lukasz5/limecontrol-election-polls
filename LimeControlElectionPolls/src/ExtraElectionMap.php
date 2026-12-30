<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/Text.php';
require_once __DIR__ . '/CampaignCountries.php';

final class LcepExtraElectionMap
{
    public static function layer(string $country, string $contest): ?array
    {
        if (!isset(LcepCampaignCountries::contests($country)[$contest])) return null;
        if ($country === 'MT' || $country === 'GR') {
            require_once __DIR__ . '/MediterraneanElectionMap.php';
            return LcepMediterraneanElectionMap::layer($country, $contest);
        }
        if (!in_array($country, ['SI','LU','EE','CY','LV'], true)) return null;
        $path = dirname(__DIR__) . '/data/election-maps/extra/' . $country . '.json';
        $layer = json_decode(file_get_contents($path), true, 64, JSON_THROW_ON_ERROR);
        if (!in_array($contest, $layer['contests'], true)) return null;
        $areas = LcepCampaignCountries::areas($country, $contest);
        foreach ($layer['features'] as $area => $polygons) {
            if (!isset($areas[$area])) throw new UnexpectedValueException(LcepText::t('Brak jednostki wyników {0}', [$area]));
            $result = LcepCampaignCountries::result($country, $contest, $area);
            $counts = [];
            foreach ($result['rows'] as $row) $counts[$row[0]] = (int)$row[1];
            $total = array_sum($counts);
            $values = [];
            if ($total > 0) {
                foreach ($counts as $label => $count) $values[$label] = 100.0 * $count / $total;
            }
            $layer['features'][$area] = ['name'=>$areas[$area], 'values'=>$values, 'polygons'=>$polygons];
        }
        return $layer;
    }
}
