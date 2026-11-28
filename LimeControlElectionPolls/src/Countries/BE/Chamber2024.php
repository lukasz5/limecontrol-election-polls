<?php
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/** Imports the official 9 June 2024 Chamber result at national and constituency level. */
final class LcepBeChamber2024
{
    public const SOURCE = 'https://resultatselection.belgium.be/xml/2024_Chamber.xml';

    private const AREA_CODES = [
        'Kingdom' => 'BE',
        'Constituency of Antwerp' => 'BE:antwerpen',
        'Constituency of Brussels-Capital' => 'BE:brussel-hoofdstad',
        'Constituency of Flemish Brabant' => 'BE:vlaams-brabant',
        'Constituency of Walloon Brabant' => 'BE:waals-brabant',
        'Constituency of West-Flanders' => 'BE:west-vlaanderen',
        'Constituency of East-Flanders' => 'BE:oost-vlaanderen',
        'Constituency of Hainaut' => 'BE:henegouwen',
        'Constituency of Liège' => 'BE:luik',
        'Constituency of Limburg' => 'BE:limburg',
        'Constituency of Luxembourg' => 'BE:luxemburg',
        'Constituency of Namur' => 'BE:namen',
    ];

    private const BALLOT_FIELDS = [
        'registered_voters' => [
            'BB' => 'registered-voters-bb',
            'E1/E2' => 'registered-voters-e1-e2',
            'E3/E4' => 'registered-voters-e3-e4',
            'E5' => 'registered-voters-e5',
        ],
        'cast_ballots' => [
            'BB/E1/E2' => 'total-votes-bb-e1-e2',
            'E3/E4' => 'total-votes-e3-e4',
            'E5' => 'total-votes-e5',
        ],
        'blank_or_invalid_ballots' => [
            'BB/E1/E2/E5' => 'blank-votes-bb-e1-e2-e5',
            'E3/E4' => 'blank-votes-e3-e4',
        ],
    ];

    public static function import(string $contents): array
    {
        $election = @simplexml_load_string($contents, 'SimpleXMLElement', LIBXML_NONET);
        if ($election === false || $election->getName() !== 'election'
            || (string) $election['type'] !== 'Chamber' || (string) $election['date'] !== '2024-06-09T00:00:00') {
            throw new RuntimeException('Expected the official Chamber XML for 2024-06-09.');
        }

        $areas = [];
        foreach ($election->xpath('level[@description="Country" or @description="Constituency"]') as $level) {
            $labels = [];
            foreach ($level->labels->label as $label) {
                $labels[(string) $label['language']] = (string) $label;
            }
            ksort($labels);
            $code = self::AREA_CODES[$labels['en'] ?? ''] ?? null;
            $national = (string) $level['description'] === 'Country';
            if ($code === null || isset($areas[$code]) || $national !== ($code === 'BE')
                || empty($labels['fr']) || empty($labels['nl']) || empty($labels['de'])) {
                throw new RuntimeException('Unknown, duplicate or unlabelled Chamber result area.');
            }
            $areas[$code] = self::area($level, $labels, $code, $national);
        }

        if (count($areas) !== count(self::AREA_CODES)) {
            throw new RuntimeException('Expected the national result and all 11 constituency results.');
        }
        $country = $areas['BE'];
        unset($areas['BE']);
        ksort($areas);
        foreach ($country['totals'] as $field => $total) {
            $constituencyTotal = array_sum(array_column(array_column($areas, 'totals'), $field));
            if ($total !== $constituencyTotal) {
                throw new RuntimeException('Constituency totals do not match the national result for ' . $field . '.');
            }
        }

        return [
            'schema' => 1,
            'country_code' => 'BE',
            'election_date' => '2024-06-09',
            'election_type' => 'Chamber',
            'institution' => ['fr' => 'Chambre des représentants', 'nl' => 'Kamer van Volksvertegenwoordigers'],
            'source' => [
                'authority' => ['fr' => 'Service public fédéral Intérieur', 'nl' => 'Federale Overheidsdienst Binnenlandse Zaken'],
                'url' => self::SOURCE,
                'sha256' => hash('sha256', $contents),
            ],
            'country' => $country,
            'constituencies' => $areas,
        ];
    }

    private static function area(SimpleXMLElement $level, array $labels, string $code, bool $national): array
    {
        $totals = [];
        $breakdown = [];
        foreach (self::BALLOT_FIELDS as $category => $fields) {
            foreach ($fields as $label => $field) {
                $breakdown[$category][$label] = self::count($level, $field);
            }
            $totals[$category] = array_sum($breakdown[$category]);
        }
        $totals['valid_ballots'] = self::count($level, 'valid-votes');

        $lists = [];
        foreach ($level->lists->list as $list) {
            $number = self::count($list, 'nr');
            $name = (string) $list['party'];
            $votes = self::count($list, 'votes');
            $key = $number . ':' . $name;
            $categories = [
                'B' => self::count($list, 'b'),
                'C' => self::count($list, 'c'),
                'D' => self::count($list, 'd'),
                'E' => self::count($list, 'e'),
            ];
            if (trim($name) === '' || isset($lists[$key]) || array_sum($categories) !== $votes) {
                throw new RuntimeException('Invalid or duplicate list in ' . $code . ': ' . $key);
            }
            $lists[$key] = [
                'number' => $number,
                'name' => $name,
                'votes' => $votes,
                'seats' => self::count($list, 'seats'),
                'ballot_categories' => $categories,
            ];
        }
        ksort($lists, SORT_STRING);
        $totals['seats'] = array_sum(array_column($lists, 'seats'));
        if ($totals['blank_or_invalid_ballots'] !== self::count($level, 'blank-votes')
            || $totals['cast_ballots'] !== $totals['valid_ballots'] + $totals['blank_or_invalid_ballots']
            || $totals['cast_ballots'] > $totals['registered_voters']
            || !$lists || array_sum(array_column($lists, 'votes')) !== $totals['valid_ballots']) {
            throw new RuntimeException('Ballot totals do not reconcile in ' . $code . '.');
        }

        return [
            'code' => $code,
            'level' => $national ? 'country' : 'constituency',
            'parent' => $national ? null : 'BE',
            'labels' => $labels,
            'totals' => $totals,
            'breakdown' => $breakdown,
            'lists' => array_values($lists),
        ];
    }

    private static function count(SimpleXMLElement $element, string $attribute): int
    {
        $value = (string) $element[$attribute];
        if (!ctype_digit($value) || (string) (int) $value !== $value) {
            throw new RuntimeException('Invalid or missing XML count: ' . $attribute);
        }
        return (int) $value;
    }
}
