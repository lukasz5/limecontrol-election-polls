<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/Text.php';
require_once __DIR__ . '/PkwCatalog.php';

/** Historical assembly districts, keyed by the ballot IDs in the corresponding PKW archive. */
final class LcepPolishElectionMap
{
    public static function layer(string $contest): array
    {
        $years = ['sejmik-2018'=>2018, 'sejmik-2024'=>2024];
        if (!isset($years[$contest])) throw new DomainException(LcepText::t('Brak warstwy dla tych wyborów do sejmików.'));
        $year = $years[$contest];
        $file = __DIR__ . '/../data/election-maps/pl/' . $contest . '.json';
        $data = json_decode(file_get_contents($file), true, 32, JSON_THROW_ON_ERROR);
        $archive = LcepPkwCatalog::metadata($year);
        if ($data['year'] !== $year || array_diff_key($data['districts'], $archive['ballots'])
            || array_diff_key($archive['ballots'], $data['districts'])) {
            throw new RuntimeException(LcepText::t('Granice okręgów i archiwum PKW mają różne identyfikatory.'));
        }
        $features = [];
        foreach ($data['districts'] as $code=>$district) {
            $result = LcepPkwCatalog::area($year, $code);
            $values = [];
            if ($result['valid_votes'] > 0) {
                foreach ($result['committees'] as $list) {
                    $values[$list['name']] = 100 * $list['votes'] / $result['valid_votes'];
                }
            }
            $features[$code] = ['name'=>$district['name'], 'polygons'=>$district['polygons'], 'values'=>$values];
        }
        return [
            'unit'=>LcepText::t('Okręgi do sejmików województw'),
            'source'=>'https://www.geoportal.gov.pl/pl/dane/panstwowy-rejestr-granic-prg/',
            'attribution'=>LcepText::t('Granice: GUGiK, Państwowy Rejestr Granic {0}. Skład okręgów i głosy: PKW / KBW {1}.', [$year, $year]),
            'note'=>LcepText::t('Mapa obejmuje 85 okręgów w 16 województwach. Granice uproszczono do prezentacji. W Warszawie okręgi wyznaczają dzielnice.'),
            'metricLabel'=>LcepText::t('Udział w głosach ważnych (%)'), 'features'=>$features,
        ];
    }
}
