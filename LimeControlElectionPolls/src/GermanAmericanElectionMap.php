<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/CampaignCountries.php';

final class LcepGermanAmericanElectionMap
{
    public static function layer(string $country, string $contest): array
    {
        $german = $country === 'DE' && $contest === 'bundestag-2025';
        if (!$german && ($country !== 'US' || $contest !== 'president-2024')) throw new DomainException('Brak tej warstwy wyborczej.');
        $base = dirname(__DIR__) . '/data/';
        $geometry = json_decode(file_get_contents($base . 'election-maps/' . $country . '.json'), true, 32, JSON_THROW_ON_ERROR);
        $areas = $german ? json_decode(file_get_contents($base . 'countries/de/bundestagswahl-2025.json'), true, 32, JSON_THROW_ON_ERROR)['areas']
            : json_decode(file_get_contents($base . 'us/president-2024.json'), true, 32, JSON_THROW_ON_ERROR)['jurisdictions'];
        $labels = $german ? [] : LcepUsArchive::presidential2024('US')['labels'];
        $features = [];
        foreach ($geometry as $code=>$polygons) {
            $area = $areas[substr($code, 3)];
            $total = $german ? $area['totals']['Gültige Zweitstimmen'] : $area['popular_total'];
            $votes = $german ? $area['votes']['Zweitstimmen']['Partei'] : $area['popular'];
            if (array_sum($votes) !== $total) throw new RuntimeException('Niezgodna suma głosów w ' . $code);
            $values = [];
            foreach ($votes as $option=>$count) {
                if ($total > 0 && $count !== null) $values[$labels[$option] ?? $option] = 100 * $count / $total;
            }
            $features[$code] = ['name'=>$area['name'], 'polygons'=>$polygons, 'values'=>$values];
        }
        return ['unit'=>$german ? 'Okręgi wyborcze do Bundestagu' : 'Stany i Dystrykt Kolumbii',
            'metricLabel'=>$german ? 'Udział w ważnych drugich głosach (%)' : 'Udział w głosach powszechnych (%)',
            'source'=>$german ? 'https://www.bundeswahlleiterin.de/bundestagswahlen/2025/wahlkreiseinteilung/downloads.html'
                : 'https://www.census.gov/geographies/mapping-files/2024/geo/carto-boundary-file.html',
            'attribution'=>$german ? '© Die Bundeswahlleiterin, Statistisches Bundesamt, Wiesbaden 2024, Wahlkreiskarte für die Wahl zum 21. Deutschen Bundestag. Grundlage der Geoinformationen © Geobasis-DE / BKG 2024.'
                : 'U.S. Census Bureau, Cartographic Boundary Files 2024, 1:20 000 000.',
            'note'=>$german ? '299 okręgów w wyborach 2025. Tabela zawiera oddzielnie pierwsze i drugie głosy.'
                : '50 stanów i Dystrykt Kolumbii w wyborach prezydenckich 2024. Tabela podaje również głosy elektorskie.',
            'features'=>$features];
    }
}
