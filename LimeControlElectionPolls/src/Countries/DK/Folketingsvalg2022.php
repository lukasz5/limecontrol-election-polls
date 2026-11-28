<?php
// SPDX-License-Identifier: GPL-2.0-or-later

namespace LimeControlElectionPolls\Countries\DK;

use RuntimeException;
use SimpleXMLElement;

final class Folketingsvalg2022
{
    private const SOURCE = 'https://www.dst.dk/valg/Valg1968094/';
    private const DATE = '01-11-2022';
    private const COUNTS = [
        'Stemmeberettigede' => 'Stemmeberettigede',
        'IAltGyldigeStemmer' => 'I alt gyldige stemmer',
        'BlankeStemmer' => 'Blanke stemmer',
        'AndreUgyldigeStemmer' => 'Andre ugyldige stemmer',
        'IAltUgyldigeStemmer' => 'I alt ugyldige stemmer',
        'IAltAfgivneStemmer' => 'I alt afgivne stemmer',
    ];

    public static function import(string $directory): array
    {
        $index = self::readXml($directory . '/fintal.xml');
        $groups = [
            [$index->Land, 'HeleLandet', 'land_id', null, [0]],
            [$index->Landsdele->Landsdel, 'Landsdel', 'landsdel_id', 'land_id', range(7, 9)],
            [$index->Storkredse->Storkreds, 'StorKreds', 'storkreds_id', 'landsdel_id', range(10, 19)],
        ];
        $areas = [];
        $choices = [];
        foreach ($groups as [$entries, $type, $idAttribute, $parentAttribute, $expectedIds]) {
            $ids = [];
            foreach ($entries as $entry) {
                $id = self::number((string) $entry[$idAttribute], $idAttribute);
                $parent = $parentAttribute === null ? null : self::number((string) $entry[$parentAttribute], $parentAttribute);
                $file = "fintal_{$id}.xml";
                $url = self::SOURCE . 'xml/' . $file;
                if (isset($areas[$id]) || !in_array($id, $expectedIds, true)
                    || (string) $entry['filnavn'] !== $url || ($parent !== null && !isset($areas[$parent]))
                    || ($type === 'Landsdel' && $parent !== 0)
                    || ($type === 'StorKreds' && $areas[$parent]['level'] !== 'landsdel')) {
                    throw new RuntimeException("Unexpected geography for $file.");
                }
                $ids[] = $id;
                $xml = self::readXml($directory . '/' . $file);
                $sourceId = $id === 0 ? '' : (string) $id;
                if ((string) $xml->Sted['Id'] !== $sourceId || (string) $xml->Sted['Type'] !== $type
                    || (string) $xml->Sted !== (string) $entry || (string) $xml->Status['Kode'] !== '12') {
                    throw new RuntimeException("Expected Fintællingsresultat for $file.");
                }
                [$labels, $votes] = self::partyVotes($xml->Stemmer);
                if ($id === 0) {
                    $choices = $labels;
                } elseif ($choices !== $labels) {
                    throw new RuntimeException("Unexpected ballot choices in $file.");
                }
                $totals = ['Stemmeberettigede' => self::number((string) $xml->Stemmeberettigede, $file)];
                foreach (array_slice(self::COUNTS, 1, null, true) as $tag => $label) {
                    $totals[$tag] = self::number((string) $xml->Stemmer->$tag, "$file $tag");
                }
                if (array_sum($votes) !== $totals['IAltGyldigeStemmer']
                    || $totals['BlankeStemmer'] + $totals['AndreUgyldigeStemmer'] !== $totals['IAltUgyldigeStemmer']
                    || $totals['IAltGyldigeStemmer'] + $totals['IAltUgyldigeStemmer'] !== $totals['IAltAfgivneStemmer']
                    || $totals['IAltAfgivneStemmer'] > $totals['Stemmeberettigede']) {
                    throw new RuntimeException("Votes do not reconcile in $file.");
                }
                $areas[$id] = [
                    'name' => (string) $xml->Sted,
                    'level' => ['HeleLandet' => 'country', 'Landsdel' => 'landsdel', 'StorKreds' => 'storkreds'][$type],
                    'parent_dst_id' => $parent,
                    'source' => $url,
                    'totals' => $totals,
                    'votes' => $votes,
                ];
            }
            sort($ids);
            if ($ids !== $expectedIds) {
                throw new RuntimeException("Incomplete $type geography in fintal.xml.");
            }
        }
        ksort($areas);
        self::validateHierarchy($areas);

        return [
            'schema' => 1,
            'country' => 'DK',
            'election' => 'Folketingsvalg',
            'date' => '2022-11-01',
            'publisher' => 'Danmarks Statistik',
            'status' => 'Fintællingsresultat',
            'index' => self::SOURCE . 'xml/fintal.xml',
            'official_summary' => self::SOURCE . 'valgopg/valgopgHL.htm',
            'total_labels' => self::COUNTS,
            'choices' => $choices,
            'areas_by_dst_id' => $areas,
        ];
    }

    private static function readXml(string $path): SimpleXMLElement
    {
        $xml = is_file($path) ? @simplexml_load_file($path, SimpleXMLElement::class, LIBXML_NONET) : false;
        if ($xml === false || $xml->getName() !== 'Data' || (string) $xml->ValgDato !== self::DATE) {
            throw new RuntimeException("Missing or invalid Folketingsvalg 2022 XML: $path.");
        }
        return $xml;
    }

    private static function partyVotes(SimpleXMLElement $stemmer): array
    {
        $choices = [];
        $votes = [];
        foreach ($stemmer->Parti as $party) {
            $letter = (string) $party['Bogstav'];
            $code = $letter === '' ? 'independent' : $letter;
            $name = (string) $party['Navn'];
            if (isset($choices[$code]) || $name === ''
                || ($letter === '' && ($name !== 'Uden for partier' || (string) $party['Id'] !== ''))) {
                throw new RuntimeException("Invalid ballot choice: $name.");
            }
            // Use the local label shown in the official public summary for the same XML aggregate.
            $choices[$code] = $letter === '' ? 'Uden for partierne' : $name;
            $votes[$code] = self::number((string) $party['StemmerAntal'], $name);
        }
        ksort($choices, SORT_STRING);
        ksort($votes, SORT_STRING);
        return [$choices, $votes];
    }

    private static function number(string $value, string $field): int
    {
        if (!preg_match('/^(0|[1-9][0-9]{0,8})$/D', $value)) {
            throw new RuntimeException("Invalid count or identifier for $field.");
        }
        return (int) $value;
    }

    private static function validateHierarchy(array $areas): void
    {
        foreach ($areas as $id => $area) {
            if ($area['level'] === 'storkreds') {
                continue;
            }
            $children = array_filter($areas, static fn (array $row): bool => $row['parent_dst_id'] === $id);
            foreach (['totals', 'votes'] as $group) {
                foreach ($area[$group] as $key => $count) {
                    $sum = 0;
                    foreach ($children as $child) {
                        $sum += $child[$group][$key];
                    }
                    if ($sum !== $count) {
                        throw new RuntimeException("Area $id does not reconcile with its children ($key).");
                    }
                }
            }
        }
    }
}
