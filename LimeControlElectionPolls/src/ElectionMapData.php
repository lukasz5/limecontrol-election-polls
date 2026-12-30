<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/Text.php';
require_once __DIR__ . '/GermanAmericanElectionMap.php';
require_once __DIR__ . '/PolishElectionMap.php';
require_once __DIR__ . '/RouteMap.php';

final class LcepElectionMapData
{
    public static function layer(string $country, string $contest): array
    {
        if (!isset(LcepCampaignCountries::contests($country)[$contest])) throw new CHttpException(404);
        if ($country === 'PL') return LcepPolishElectionMap::layer($contest);
        if ($country === 'DE' || $country === 'US') return LcepGermanAmericanElectionMap::layer($country, $contest);
        if (in_array($country,['SI','MT','LV','EE','CY','LU','GR'],true)) {
            require_once __DIR__ . '/ExtraElectionMap.php';
            $layer = LcepExtraElectionMap::layer($country, $contest);
        } else {
            require_once __DIR__ . '/InternationalElectionMap.php';
            $layer = LcepInternationalElectionMap::layer($country, $contest);
        }
        return $layer ?? ['features'=>[], 'unit'=>LcepText::t('Podkład kraju'), 'metricLabel'=>'',
            'source'=>'https://www.naturalearthdata.com/downloads/50m-cultural-vectors/',
            'attribution'=>'Natural Earth 1:50m, v5.1.2, public domain.',
            'note'=>LcepText::t('Dla tych wyborów dostępne są wyniki tabelaryczne. W tym pakiecie brakuje zweryfikowanych granic jednostek zgodnych z archiwum.')];
    }

    public static function result(string $country, string $contest, string $area): array
    {
        if ($country !== 'PL') return LcepCampaignCountries::result($country,$contest,$area);
        $year = (int)substr($contest,-4);
        $unit = LcepPkwCatalog::area($year,$area);
        if (!$unit) throw new CHttpException(404);
        $rows = [];
        foreach ($unit['committees'] as $committee) {
            $pct = $unit['valid_votes'] > 0 ? round(100*$committee['votes']/$unit['valid_votes'],2) : null;
            $rows[] = [$committee['name'], $committee['votes'], $pct];
        }
        return ['columns'=>[LcepText::t('Komitet'),LcepText::t('Głosy'),LcepText::t('Udział w głosach ważnych (%)')],'rows'=>$rows,
            'source'=>LcepPkwCatalog::metadata($year)['source_page'], 'note'=>LcepText::t('Głosy ważne w obszarze: {0}.', [LcepText::number($unit['valid_votes'], 0, ' ')])];
    }

    /** Only attribute the whole event area when it belongs to one mapped unit. */
    public static function unitForEvent(string $country, string $contest, string $area, array $features): ?string
    {
        if (isset($features[$area])) return $area;
        if ($area === '' || $area === $country || !$features) return null;
        if ($country === 'PL') {
            $record = LcepPkwCatalog::area((int)substr($contest,-4),$area);
            $codes = array_column($record['districts'] ?? [], 'code');
            return count($codes) === 1 && isset($features[$codes[0]]) ? $codes[0] : null;
        }
        $parents = LcepCampaignCountries::parents($country);
        foreach ($features as $code=>$feature) {
            if (LcepCampaignCountries::contains($parents,$code,$area)) return $code;
        }
        return null;
    }

    /** Resolve archive relationships for this election, including city districts that changed between years. */
    public static function unitsForArea(string $country, string $contest, string $area, array $features): array
    {
        if (isset($features[$area])) return [$area];
        if ($area === '' || $area === $country || !$features) return [];
        if ($country === 'PL') {
            $record = LcepPkwCatalog::area((int)substr($contest,-4),$area);
            return array_values(array_intersect(array_column($record['districts'] ?? [], 'code'),array_keys($features)));
        }
        $parents = LcepCampaignCountries::parents($country);
        $children = [];
        foreach ($features as $code=>$feature) {
            if (LcepCampaignCountries::contains($parents, $code, $area)) return [$code];
            if (LcepCampaignCountries::contains($parents, $area, $code)) $children[] = $code;
        }
        return $children;
    }
}
