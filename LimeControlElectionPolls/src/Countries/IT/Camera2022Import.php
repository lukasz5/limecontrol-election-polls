<?php
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace LimeControlElectionPolls\Countries\IT;

use RuntimeException;

final class Camera2022Import
{
    public const SOURCE = 'https://documenti.camera.it/leg19/risultatiElettorali2022/UGE/VotiListe/ItaliaVotiListeCIRC.csv';

    private const COUNTS = [
        'sezioni' => 'NUMERO SEZIONI',
        'elettori' => 'ELETTORI TOTALI',
        'votanti' => 'VOTANTI',
        'voti_validi' => 'VOTI VALIDI',
        'schede_bianche' => 'SCHEDE BIANCHE',
        'schede_e_voti_nulli' => 'SCHEDE E VOTI NULLI',
    ];

    public static function fromCsv(string $path): array
    {
        $file = @fopen($path, 'rb');
        if ($file === false) {
            throw new RuntimeException("Impossibile aprire il CSV: $path");
        }

        try {
            return self::readCsv($file);
        } finally {
            fclose($file);
        }
    }

    private static function readCsv($file): array
    {
        $header = fgetcsv($file, 0, ';', '"', '') ?: [];
        $header = array_map(static function (?string $column): string {
            return preg_replace('/ +/', ' ', trim(str_replace("\xEF\xBB\xBF", '', $column ?? '')));
        }, $header);
        $required = array_merge(['NUMERO CIRCOSCRIZIONE', 'SIGLA CIRCOSCRIZIONE', 'CIRCOSCRIZIONE'], self::COUNTS);
        if (array_diff($required, $header) || count(array_unique($header)) !== count($header)) {
            throw new RuntimeException('Intestazione del CSV nazionale non valida.');
        }

        $listColumns = [];
        foreach ($header as $column) {
            if (preg_match('/^(.+) \(CIFRA ELETTORALE CIRCOSCRIZIONALE\)$/D', $column, $match)
                && !str_starts_with($match[1], 'COALIZIONE ')) {
                $listColumns[$match[1]] = $column;
            }
        }

        $districts = [];
        $publishedTotal = null;
        while (($values = fgetcsv($file, 0, ';', '"', '')) !== false) {
            if ($values === [null] || str_starts_with($values[0] ?? '', 'La colonna ')) {
                continue;
            }
            if (count($values) !== count($header)) {
                throw new RuntimeException('Numero di colonne non valido.');
            }

            $row = array_combine($header, $values);
            $id = $row['NUMERO CIRCOSCRIZIONE'];
            if ($publishedTotal === null && $id === 'TOTALE') {
                $publishedTotal = self::result($row, $listColumns);
                continue;
            }
            if ($publishedTotal !== null || !ctype_digit($id) || isset($districts[(int) $id])
                || $row['SIGLA CIRCOSCRIZIONE'] === '' || $row['CIRCOSCRIZIONE'] === '') {
                throw new RuntimeException("Circoscrizione non valida o duplicata: $id");
            }

            $districts[(int) $id] = [
                'numero' => (int) $id,
                'sigla' => $row['SIGLA CIRCOSCRIZIONE'],
                'nome' => $row['CIRCOSCRIZIONE'],
            ] + self::result($row, $listColumns);
        }

        ksort($districts, SORT_NUMERIC);
        if (array_keys($districts) !== array_merge(range(1, 26), [28]) || $publishedTotal === null) {
            throw new RuntimeException('Riepilogo nazionale incompleto.');
        }

        $totals = array_fill_keys(array_keys(self::COUNTS), 0);
        $listTotals = array_fill_keys(array_keys($publishedTotal['cifre_elettorali_di_lista']), 0);
        foreach ($districts as $district) {
            foreach ($totals as $field => $total) {
                $totals[$field] = $total + $district[$field];
            }
            foreach ($district['cifre_elettorali_di_lista'] as $list => $votes) {
                $listTotals[$list] = ($listTotals[$list] ?? 0) + $votes;
            }
        }

        $totals['cifre_elettorali_di_lista'] = $listTotals;
        if ($totals !== $publishedTotal) {
            throw new RuntimeException('La somma delle circoscrizioni differisce dalla riga TOTALE.');
        }

        return [
            'schema' => 1,
            'country' => 'IT',
            'election' => 'Camera dei deputati',
            'date' => '2022-09-25',
            'authority' => 'Camera dei deputati — Giunta delle elezioni',
            'source' => self::SOURCE,
            'scope' => 'Circoscrizioni del territorio nazionale con collegi plurinominali',
            'excluded' => ["Circoscrizione XXVII — Valle d’Aosta", 'Circoscrizione Estero'],
            'riepilogo_nazionale' => $totals,
            'circoscrizioni' => array_values($districts),
        ];
    }

    private static function result(array $row, array $listColumns): array
    {
        $result = [];
        foreach (self::COUNTS as $field => $column) {
            $result[$field] = self::countValue($row[$column], $column);
        }

        $lists = [];
        foreach ($listColumns as $list => $column) {
            if ($row[$column] !== '') {
                $lists[$list] = self::countValue($row[$column], $column);
            }
        }

        if (!$lists || array_sum($lists) !== $result['voti_validi']
            || $result['voti_validi'] + $result['schede_bianche'] + $result['schede_e_voti_nulli'] !== $result['votanti']
            || $result['votanti'] > $result['elettori']) {
            throw new RuntimeException('Conteggi incoerenti: ' . $row['NUMERO CIRCOSCRIZIONE']);
        }

        return $result + ['cifre_elettorali_di_lista' => $lists];
    }

    private static function countValue(string $value, string $column): int
    {
        $count = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($count === false) {
            throw new RuntimeException("Valore non valido nella colonna $column: $value");
        }
        return $count;
    }
}
