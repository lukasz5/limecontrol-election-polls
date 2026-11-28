<?php
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

final class LcepSiDz2022Import
{
    public const SOURCE = 'https://www.dvk-rs.si/arhivi/dz2022/data/data.json';

    public static function fromJson(string $json): array
    {
        $contents = strncmp($json, "\xEF\xBB\xBF", 3) === 0 ? substr($json, 3) : $json;
        $source = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        $settings = $source['nastavitve'] ?? [];
        if (($settings['is_final'] ?? null) !== true || ($settings['datum'] ?? null) !== '2022-05-07T18:30:00Z') {
            throw new UnexpectedValueException('Expected the final DVK archive snapshot for DZ 2022.');
        }

        $country = $source['slovenija'] ?? [];
        $areas = ['SI' => self::area($country, 'SI', 'Slovenija', 'country', null)];
        $lists = [];
        foreach ($country['rez']['rez'] as $list) {
            $lists[$list['st']] = ['name' => $list['naz'], 'shortName' => $list['knaz']];
        }
        ksort($lists, SORT_NUMERIC);

        foreach ($country['enote'] ?? [] as $unit) {
            $unitNumber = $unit['st'] ?? null;
            if (!is_int($unitNumber) || $unitNumber < 1 || $unitNumber > 8) {
                throw new UnexpectedValueException('Invalid DVK volilna enota number.');
            }
            $unitCode = 'SI:' . ($unitNumber * 1000);
            if (isset($areas[$unitCode])) {
                throw new UnexpectedValueException("Duplicate geographic code $unitCode.");
            }
            $areas[$unitCode] = self::area($unit, $unitCode, $unit['naz'], 'volilna enota', 'SI');

            $districts = [];
            foreach ($unit['okraji'] ?? [] as $district) {
                $districtNumber = $district['st'] ?? null;
                if (!is_int($districtNumber) || $districtNumber < 1 || $districtNumber > 11) {
                    throw new UnexpectedValueException('Invalid DVK volilni okraj number.');
                }
                $code = 'SI:' . ($unitNumber * 1000 + $districtNumber);
                if (isset($districts[$code])) {
                    throw new UnexpectedValueException("Duplicate geographic code $code.");
                }
                $districts[$code] = self::area($district, $code, $district['naz'], 'volilni okraj', $unitCode);
            }
            self::checkChildren($unitCode, $areas[$unitCode], $districts, 11);
            $areas += $districts;
        }

        $units = array_filter($areas, static function (array $area): bool {
            return $area['parent'] === 'SI';
        });
        self::checkChildren('SI', $areas['SI'], $units, 8);
        ksort($areas, SORT_STRING);

        return [
            'schema' => 1,
            'country' => 'SI',
            'election' => 'Volitve v Državni zbor Republike Slovenije',
            'date' => '2022-04-24',
            'scope' => 'splošna volilna pravica',
            'source' => [
                'authority' => 'Državna volilna komisija',
                'url' => self::SOURCE,
                'sha256' => hash('sha256', $json),
            ],
            'labels' => [
                'electorate' => 'Volilni upravičenci',
                'voters' => 'Glasovali',
                'ballotsCast' => 'Oddane glasovnice',
                'validBallots' => 'Veljavne glasovnice',
                'invalidBallots' => 'Neveljavne glasovnice',
                'listVotes' => 'Glasovi za liste kandidatov',
            ],
            'lists' => $lists,
            'areas' => $areas,
        ];
    }

    private static function area(array $row, string $code, string $name, string $level, ?string $parent): array
    {
        $totals = [];
        foreach ([
            'electorate' => ['udel', 'upr'],
            'voters' => ['udel', 'gl'],
            'ballotsCast' => ['rez', 'glas'],
            'validBallots' => ['rez', 'velj'],
            'invalidBallots' => ['rez', 'nev'],
        ] as $key => [$section, $field]) {
            $totals[$key] = self::countValue($row[$section][$field] ?? null, "$code $section.$field");
        }

        $listVotes = [];
        foreach ($row['rez']['rez'] ?? [] as $list) {
            $id = self::countValue($list['st'] ?? null, "$code list number");
            if ($id === 0 || isset($listVotes[$id])) {
                throw new UnexpectedValueException("Invalid or repeated list number $id in $code.");
            }
            $listVotes[$id] = self::countValue($list['gl'] ?? null, "$code list $id votes");
        }
        if ($totals['validBallots'] + $totals['invalidBallots'] !== $totals['ballotsCast']
            || array_sum($listVotes) !== $totals['validBallots']
            || $totals['ballotsCast'] > $totals['voters'] || $totals['voters'] > $totals['electorate']) {
            throw new UnexpectedValueException("Inconsistent DVK ballot totals in $code.");
        }
        ksort($listVotes, SORT_NUMERIC);

        return [
            'name' => $name, 'level' => $level, 'parent' => $parent,
            'totals' => $totals, 'listVotes' => $listVotes,
        ];
    }

    private static function checkChildren(string $code, array $parent, array $children, int $expectedCount): void
    {
        if (count($children) !== $expectedCount) {
            throw new UnexpectedValueException("Incomplete territorial results under $code.");
        }
        $totals = array_fill_keys(array_keys($parent['totals']), 0);
        $votes = array_fill_keys(array_keys($parent['listVotes']), 0);
        foreach ($children as $child) {
            foreach ($child['totals'] as $key => $count) {
                $totals[$key] += $count;
            }
            foreach ($child['listVotes'] as $id => $count) {
                if (!array_key_exists($id, $votes)) {
                    throw new UnexpectedValueException("Unexpected list $id under $code.");
                }
                $votes[$id] += $count;
            }
        }
        if ($totals !== $parent['totals'] || $votes !== $parent['listVotes']) {
            throw new UnexpectedValueException("DVK child totals do not reconcile with $code.");
        }
    }

    private static function countValue($value, string $field): int
    {
        if (!is_int($value) || $value < 0) {
            throw new UnexpectedValueException("Invalid DVK count: $field.");
        }
        return $value;
    }
}
