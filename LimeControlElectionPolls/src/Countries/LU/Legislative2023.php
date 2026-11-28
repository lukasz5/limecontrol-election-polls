<?php
// SPDX-License-Identifier: GPL-2.0-or-later

namespace LimeControlElectionPolls\Countries\LU;

final class Legislative2023
{
    public const TRANSCRIPTION = __DIR__ . '/../../../data/countries/lu/legislatives-2023-proces-verbaux.json';

    private const DISTRICTS = ['Centre' => 21, 'Est' => 7, 'Nord' => 9, 'Sud' => 23];
    private const LISTS = [
        'LSAP', 'DP', 'déi gréng', 'CSV', 'déi Lénk', 'ADR', 'PIRATEN', 'FOKUS.', 'VOLT', 'KPL',
        'LIBERTÉ – FRÄIHEET!', 'déi Konservativ',
    ];
    private const COUNTS = [
        'bulletinsComptabilises', 'bulletinsBlancs', 'bulletinsNuls', 'bulletinsValables', 'suffragesValables',
    ];

    public static function import(string $path = self::TRANSCRIPTION): array
    {
        if (!is_readable($path) || ($json = file_get_contents($path)) === false) {
            throw new \RuntimeException('Impossible de lire la transcription des procès-verbaux.');
        }
        $input = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (($input['schema'] ?? null) !== 1 || ($input['scrutin'] ?? null) !== 'LU-legislatives-2023'
            || !is_array($input['publication'] ?? null)
            || !is_array($input['circonscriptions'] ?? null)
            || count($input['circonscriptions']) !== count(self::DISTRICTS)) {
            throw new \UnexpectedValueException('Transcription LU 2023 incomplète ou incompatible.');
        }

        $national = array_fill_keys(self::COUNTS, 0);
        $nationalSeats = array_fill_keys(self::LISTS, 0);
        $areas = [];
        foreach (self::DISTRICTS as $name => $seatCount) {
            $district = $input['circonscriptions'][$name] ?? null;
            if (!is_array($district) || !is_array($district['procesVerbal'] ?? null)) {
                throw new \UnexpectedValueException("Procès-verbal manquant pour {$name}.");
            }
            $counts = self::counts($district, $name);
            $seats = $district['mandatsParListe'] ?? null;
            if (!is_array($seats) || array_diff_key($seats, $nationalSeats)) {
                throw new \UnexpectedValueException("Répartition des mandats incohérente pour {$name}.");
            }
            foreach ($seats as $list => $value) {
                if (!is_int($value) || $value <= 0 || $value > $seatCount) {
                    throw new \UnexpectedValueException("Nombre de mandats invalide pour {$name} ({$list}).");
                }
                $nationalSeats[$list] += $value;
            }
            if (array_sum($seats) !== $seatCount) {
                throw new \UnexpectedValueException("Total des mandats incohérent pour {$name}.");
            }
            foreach ($counts as $key => $value) {
                $national[$key] += $value;
            }
            $code = 'LU:' . strtoupper($name);
            $areas[$code] = [
                'nom' => $name,
                'niveau' => 'circonscription',
                'parent' => 'LU',
                'decompte' => $counts,
                'mandats' => $seatCount,
                'mandatsParListe' => $seats,
                'procesVerbal' => $district['procesVerbal'],
            ];
        }

        return [
            'schema' => 1,
            'scrutin' => $input['scrutin'],
            'date' => '2023-10-08',
            'institution' => 'Chambre des députés',
            'publication' => $input['publication'],
            'territoires' => ['LU' => [
                'nom' => 'Luxembourg',
                'niveau' => 'pays',
                'mode' => 'somme_des_circonscriptions',
                'decompte' => $national,
                'mandats' => array_sum($nationalSeats),
                'mandatsParListe' => $nationalSeats,
            ]] + $areas,
        ];
    }

    private static function counts(array $district, string $name): array
    {
        $counts = [];
        foreach (self::COUNTS as $key) {
            $value = $district['decompte'][$key] ?? null;
            if (!is_int($value) || $value < 0) {
                throw new \UnexpectedValueException("Décompte invalide pour {$name} ({$key}).");
            }
            $counts[$key] = $value;
        }
        if ($counts['bulletinsComptabilises'] !== $counts['bulletinsBlancs'] + $counts['bulletinsNuls']
            + $counts['bulletinsValables'] || $counts['suffragesValables'] < $counts['bulletinsValables']
            || $counts['suffragesValables'] > $counts['bulletinsValables'] * self::DISTRICTS[$name]) {
            throw new \UnexpectedValueException("Totaux incohérents pour {$name}.");
        }
        return $counts;
    }
}
