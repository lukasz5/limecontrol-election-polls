<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/Text.php';

final class LcepUsArchive
{
    public static function presidential2024($jurisdiction): ?array
    {
        if (!is_string($jurisdiction) || !preg_match('/^[A-Z]{2}$/D', $jurisdiction)) {
            return null;
        }
        $data = json_decode(
            file_get_contents(dirname(__DIR__) . '/data/us/president-2024.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $result = $data['jurisdictions'][$jurisdiction] ?? null;
        if ($result === null) {
            return null;
        }
        arsort($result['popular'], SORT_NUMERIC);
        $states = $data['jurisdictions'];
        unset($states['US']);
        $states = array_map(static function (array $state): string {
            return $state['name'];
        }, $states);
        $labels = [
            'TRUMP' => 'Donald J. Trump',
            'HARRIS' => 'Kamala D. Harris',
            'NONE OF THESE CANDIDATES' => LcepText::t('Żaden z tych kandydatów'),
            'WRITE-INS (SCATTERED)' => LcepText::t('Pozostałe głosy na dopisane osoby'),
        ];
        return [
            'year' => $data['year'],
            'date' => $data['date'],
            'source' => $data['source'],
            'jurisdiction' => $jurisdiction,
            'states' => $states,
            'result' => $result,
            'labels' => $labels,
        ];
    }
}
