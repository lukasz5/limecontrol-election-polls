<?php
// SPDX-License-Identifier: GPL-2.0-or-later

require_once __DIR__ . '/Countries/AT/NationalratswahlCatalog.php';
require_once __DIR__ . '/Countries/CH/NationalratCatalog.php';
require_once __DIR__ . '/Countries/ES/Congreso2023Catalog.php';
require_once __DIR__ . '/Countries/FR/Presidential2022.php';
require_once __DIR__ . '/UsArchive.php';

/** Campaign access to official country snapshots. Only the selected country's data is loaded. */
final class LcepWesternCampaignCountries
{
    private const NAMES = [
        'AT' => 'Austria', 'BE' => 'Belgia', 'CH' => 'Szwajcaria', 'DE' => 'Niemcy',
        'ES' => 'Hiszpania', 'FR' => 'Francja', 'US' => 'Stany Zjednoczone',
    ];
    private const CONTESTS = [
        'AT' => ['nationalrat-2024' => 'Wybory do Rady Narodowej 2024'],
        'BE' => ['chamber-2024' => 'Wybory do Izby Reprezentantów 2024'],
        'CH' => ['nationalrat-2023' => 'Wybory do Rady Narodowej 2023'],
        'DE' => ['bundestag-2025' => 'Wybory do Bundestagu 2025'],
        'ES' => ['congreso-2023' => 'Kongres Deputowanych 2023 · podsumowanie głosowania'],
        'FR' => ['president-2022-1' => 'Wybory prezydenckie 2022 · I tura', 'president-2022-2' => 'Wybory prezydenckie 2022 · II tura'],
        'US' => ['president-2024' => 'Wybory prezydenckie 2024'],
    ];

    public static function names(): array
    {
        return self::NAMES;
    }

    public static function contests(string $country): array
    {
        return self::CONTESTS[$country] ?? [];
    }

    private static function dataset(string $country): array
    {
        // Reuse a snapshot between the geography selector and the results table.
        static $cache = [];
        if (isset($cache[$country])) {
            return $cache[$country];
        }
        switch ($country) {
            case 'AT':
                return $cache[$country] = LcepAtNationalratswahlCatalog::dataset();
            case 'CH':
                return $cache[$country] = ['areas' => LcepChNationalratCatalog::areas()];
            case 'FR':
                return $cache[$country] = \LimeControlElectionPolls\Countries\FR\Presidential2022::load();
            case 'ES':
                return $cache[$country] = LcepEsCongreso2023Catalog::load();
            case 'US':
                return $cache[$country] = LcepUsArchive::presidential2024('US');
            case 'DE':
                $file = 'de/bundestagswahl-2025.json';
                break;
            case 'BE':
                $file = 'be/chamber-2024.json';
                break;
            default:
                throw new InvalidArgumentException('Nieznany kraj kampanii.');
        }

        $json = file_get_contents(__DIR__ . '/../data/countries/' . $file);
        $data = $json === false ? null : json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (($data['country_code'] ?? $data['country'] ?? null) !== $country || ($data['schema'] ?? null) !== 1) {
            throw new RuntimeException('Nie można odczytać katalogu kraju ' . $country . '.');
        }
        return $cache[$country] = $data;
    }

    public static function areas(string $country, string $contest): array
    {
        if (!isset(self::CONTESTS[$country][$contest])) {
            return [];
        }
        static $options = [];
        if (isset($options[$country])) {
            return $options[$country];
        }

        $data = self::dataset($country);
        $areas = [$country => 'Kraj · ' . self::NAMES[$country]];
        switch ($country) {
            case 'DE':
            case 'AT':
            case 'CH':
                $levels = [
                    'Land' => 'Land', 'Wahlkreis' => 'Okręg',
                    'Landeswahlkreis' => 'Okręg kraju związkowego', 'Regionalwahlkreis' => 'Okręg regionalny',
                    'canton' => 'Kanton', 'municipality' => 'Gmina',
                ];
                foreach ($data['areas'] as $code => $area) {
                    if ($area['parent'] === null) {
                        continue;
                    }
                    $parent = $data['areas'][$area['parent']];
                    $parentLabel = $parent['parent'] === null ? '' : $parent['name'] . ' / ';
                    $id = $country === 'CH' ? $code : $country . ':' . $code;
                    $areas[$id] = $levels[$area['level']] . ' · ' . $parentLabel . $area['name'];
                }
                break;
            case 'BE':
                foreach ($data['constituencies'] as $code => $area) {
                    $areas[$code] = $area['labels']['fr'] . ' / ' . $area['labels']['nl'];
                }
                break;
            case 'ES':
                foreach ($data['constituencies'] as $code => $area) {
                    $type = $area['territory_type'] === 'provincia' ? 'Prowincja' : 'Miasto autonomiczne';
                    $areas[$code] = $type . ' · ' . $area['name'];
                }
                break;
            case 'FR':
                foreach ($data['territories'] as $area) {
                    $areas['FR:' . $area['code']] = $area['type'] . ' · ' . $area['name'];
                }
                break;
            case 'US':
                foreach ($data['states'] as $code => $name) {
                    $areas['US:' . $code] = $code === 'DC' ? $name : 'Stan · ' . $name;
                }
                break;
        }
        return $options[$country] = $areas;
    }

    /** Only intermediate levels explicitly linked to a parent in the source snapshot. */
    public static function parents(string $country): array
    {
        $contests = self::contests($country);
        if (!$contests) {
            return [];
        }
        $parents = array_fill_keys(array_keys(self::areas($country, array_key_first($contests))), $country);
        $parents[$country] = null;
        if (in_array($country, ['AT', 'DE', 'CH'], true)) {
            $records = self::dataset($country)['areas'];
            foreach ($records as $code => $area) {
                $parent = $area['parent'];
                if ($parent !== null && $records[$parent]['parent'] !== null) {
                    $id = $country === 'CH' ? $code : $country . ':' . $code;
                    $parents[$id] = $country === 'CH' ? $parent : $country . ':' . $parent;
                }
            }
        }
        return $parents;
    }

    public static function result(string $country, string $contest, string $area): array
    {
        if (!isset(self::areas($country, $contest)[$area])) {
            return [];
        }
        $d = self::dataset($country);
        switch ($country) {
            case 'AT':
                $a = $d['areas'][$area === 'AT' ? 'G00000' : substr($area, 3)];
                $rows = [];
                foreach ($a['party_votes'] as $party => $votes) {
                    if ($votes !== null) {
                        $rows[] = [$party, $votes];
                    }
                }
                return ['columns' => ['Partia', 'Głosy ważne na partię'], 'rows' => $rows, 'source' => $d['source']['summary_url'],
                    'note' => 'Ważne głosy w obszarze: ' . $a['counts']['valid'] . '. Sumy krajów związkowych obejmują także karty wyborcze rozliczone na poziomie landu.'];
            case 'BE':
                $a = $area === 'BE' ? $d['country'] : $d['constituencies'][$area];
                $rows = [];
                foreach ($a['lists'] as $list) {
                    $rows[] = [$list['name'], $list['votes'], $list['seats']];
                }
                return ['columns' => ['Lista', 'Głosy ważne na listę', 'Mandaty'], 'rows' => $rows, 'source' => $d['source']['url']];
            case 'CH':
                return self::swiss($d['areas'][$area]);
            case 'DE':
                $a = $d['areas'][$area === 'DE' ? 'Bund:99' : substr($area, 3)];
                return self::german($a, $d['source']);
            case 'ES':
                $a = $area === 'ES' ? $d['national'] : $d['constituencies'][$area];
                $counts = $a['counts'];
                return [
                    'columns' => ['Uprawnieni (osoby)', 'Głosujący (osoby)', 'Głosy ważne', 'Głosy na listy łącznie', 'Głosy puste', 'Głosy nieważne'],
                    'rows' => [[$counts['electores'], $counts['votantes'], $counts['votos_validos'], $counts['votos_a_candidaturas'], $counts['votos_en_blanco'], $counts['votos_nulos']]],
                    'source' => $d['source']['url'] . '#page=2', 'note' => 'Tabela I zawiera zbiorcze wyniki głosowania dla wszystkich list łącznie.',
                ];
            case 'FR':
                $round = $d['tours'][$contest === 'president-2022-1' ? 0 : 1];
                $a = $area === 'FR' ? $round['national'] : $round['results_by_code'][substr($area, 3)];
                $rows = [];
                foreach ($a['Voix'] as $name => $votes) {
                    $rows[] = [$name, $votes, self::share($votes, $a['Exprimés'])];
                }
                return ['columns' => ['Kandydat', 'Głosy', 'Udział w głosach ważnych na kandydatów (%)'], 'rows' => $rows,
                    'source' => $round['source']['url'], 'note' => 'Głosujący: ' . $a['Votants'] . '. Głosy puste: ' . $a['Blancs'] . '. Głosy nieważne: ' . $a['Nuls'] . '.'];
            case 'US':
                $archive = $area === 'US' ? $d : LcepUsArchive::presidential2024(substr($area, 3));
                $a = $archive['result'];
                $rows = [];
                foreach ($a['popular'] as $name => $votes) {
                    $rows[] = [$archive['labels'][$name] ?? $name, $votes, self::share($votes, $a['popular_total']), $a['electoral'][$name] ?? 0];
                }
                return ['columns' => ['Kandydat lub kategoria FEC', 'Głosy powszechne', 'Udział w głosach powszechnych (%)', 'Głosy elektorskie'],
                    'rows' => $rows, 'source' => $archive['source']['pdf']];
        }
        return [];
    }

    private static function share(int $votes, int $total)
    {
        return $total > 0 ? round(100 * $votes / $total, 2) : '—';
    }

    private static function german(array $area, array $source): array
    {
        $byCandidate = [];
        foreach (['Erststimmen', 'Zweitstimmen'] as $column => $ballot) {
            foreach ($area['votes'][$ballot] as $group => $candidates) {
                foreach ($candidates as $name => $votes) {
                    // Independent candidates and party labels have separate identities in kerg2.
                    $id = $group . ':' . $name;
                    $byCandidate[$id] ??= [$name, '—', '—'];
                    $byCandidate[$id][$column + 1] = $votes;
                }
            }
        }
        return ['columns' => ['Partia lub kandydat niezależny', 'Pierwsze głosy (Erststimmen)', 'Drugie głosy (Zweitstimmen)'],
            'rows' => array_values($byCandidate), 'source' => $source['url'],
            'note' => $source['copyright'] . ' · ' . $source['license'] . '. Kreska oznacza brak wartości w danym głosowaniu.'];
    }

    private static function swiss(array $area): array
    {
        $columns = ['Partia', 'Siła partii (%)'];
        $metrics = ['parteistaerke'];
        if ($area['level'] !== 'country') {
            $columns[] = 'Głosy partyjne (Parteistimmen)';
            $metrics[] = 'parteistimmen';
        }
        if ($area['level'] !== 'municipality') {
            $columns[] = 'Mandaty';
            $columns[] = 'Ważona liczba wyborców (Fiktive Wählende)';
            $metrics[] = 'mandate';
            $metrics[] = 'fiktive_waehlende';
        }
        $rows = [];
        foreach ($area['parties'] as $party) {
            $row = [implode(' / ', array_unique($party['labels']))];
            foreach ($metrics as $key) {
                $value = $party[$key] ?? null;
                $row[] = is_float($value) ? round($value, 2) : ($value ?? '—');
            }
            $rows[] = $row;
        }
        return ['columns' => $columns, 'rows' => $rows, 'source' => 'https://statistik.admin.ch/de/asset/28845352',
            'note' => 'Wynik krajowy, 26 kantonów i przykładowa gmina Zürich. BFS waży siłę partii w kraju według liczby mandatów kantonów. Frekwencja w wybranym obszarze: ' . round($area['turnout']['wahlbeteiligung'], 2) . '%.'];
    }
}
