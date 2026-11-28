<?php
// SPDX-License-Identifier: GPL-2.0-or-later

namespace LimeControlElectionPolls\Countries\NL;

use RuntimeException;

/** Read-only Tweede Kamer 2023 results for Nederland and its kieskringen. */
final class TweedeKamer2023
{
    private const DATA = __DIR__ . '/../../../data/countries/nl/tk2023.json';

    private $dataset;

    public function __construct()
    {
        if (!is_readable(self::DATA)) {
            throw new RuntimeException('Ontbrekend gegevensbestand voor de Tweede Kamerverkiezing 2023.');
        }

        $contents = file_get_contents(self::DATA);
        $dataset = $contents === false ? null : json_decode($contents, true);
        if (!is_array($dataset) || ($dataset['schema'] ?? null) !== 1
            || ($dataset['country'] ?? null) !== 'NL' || ($dataset['election']['id'] ?? null) !== 'TK20231122'
            || !is_array($dataset['areas'] ?? null)) {
            throw new RuntimeException('Ongeldige gegevens voor de Tweede Kamerverkiezing 2023.');
        }

        $this->dataset = $dataset;
    }

    public function dataset(): array
    {
        return $this->dataset;
    }

    public function area(string $code = 'L528'): ?array
    {
        foreach ($this->dataset['areas'] as $area) {
            if ($area['code'] === $code) {
                return $area;
            }
        }

        return null;
    }
}
