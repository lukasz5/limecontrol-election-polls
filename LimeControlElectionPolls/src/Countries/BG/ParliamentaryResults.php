<?php
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace LimeControlElectionPolls\Countries\BG;

final class ParliamentaryResults
{
    private const SNAPSHOT = __DIR__ . '/../../../data/countries/bg/2024-10-27.json';

    private array $snapshot;

    public function __construct()
    {
        $json = file_get_contents(self::SNAPSHOT);
        if ($json === false) {
            throw new \RuntimeException('Unable to read the Bulgarian election snapshot.');
        }
        $this->snapshot = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (($this->snapshot['schema'] ?? null) !== 1) {
            throw new \RuntimeException('Unsupported Bulgarian election snapshot schema.');
        }
    }

    public function areas(): array
    {
        $areas = [
            'BG' => [
                'name' => $this->snapshot['election']['countryName'],
                'level' => 'country',
                'source' => $this->snapshot['sources']['summary'],
            ],
        ];
        foreach ($this->snapshot['areas'] as $code => $row) {
            $areas[$code] = [
                'name' => $row['name'],
                'level' => $code === 'ABROAD' ? 'abroad' : 'district',
                'source' => $this->snapshot['sources']['areas'] . $row['sourceId'] . '.html',
            ];
        }

        return $areas;
    }

    public function result(string $code = 'BG'): array
    {
        $area = $this->areas()[$code] ?? null;
        if ($area === null) {
            throw new \InvalidArgumentException('Unknown Bulgarian election area: ' . $code);
        }

        $counts = $code === 'BG' ? $this->nationalCounts() : $this->snapshot['areas'][$code]['votes'];
        $ballots = [];
        foreach ($this->snapshot['ballots'] as $number => $name) {
            if (isset($counts[$number])) {
                $ballots[] = ['number' => (string) $number, 'name' => $name, 'votes' => $counts[$number]];
            }
        }

        $listVotes = array_sum(array_column($ballots, 'votes'));
        $noneVotes = $counts['none'];
        return [
            'election' => $this->snapshot['election'],
            'area' => ['code' => $code] + $area,
            'ballots' => $ballots,
            'validVotes' => [
                'lists' => ['name' => $this->snapshot['categories']['lists'], 'votes' => $listVotes],
                'none' => ['name' => $this->snapshot['categories']['none'], 'votes' => $noneVotes],
                'total' => $listVotes + $noneVotes,
            ],
        ];
    }

    private function nationalCounts(): array
    {
        $totals = [];
        foreach ($this->snapshot['areas'] as $area) {
            foreach ($area['votes'] as $number => $votes) {
                $totals[$number] = ($totals[$number] ?? 0) + $votes;
            }
        }

        return $totals;
    }
}
