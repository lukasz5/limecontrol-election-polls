<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/Text.php';

/** Published country packs with country-specific units, voting systems and reporting geography. */
final class LcepOtherCampaignCountries
{
    // Country, election title, dataset basename and number of rounds in this archive.
    private const PACKS = [
        'BG' => ['Bułgaria', 'Zgromadzenie Narodowe 2024 (27 października)', '2024-10-27', 1],
        'CY' => ['Cypr', 'Wybory prezydenckie 2023', 'presidential-2023', 2],
        'CZ' => ['Czechy', 'Wybory prezydenckie 2023', 'president-2023', 2],
        'DK' => ['Dania', 'Folketing 2022 (Dania właściwa)', 'folketingsvalg-2022', 1],
        'EE' => ['Estonia', 'Riigikogu 2023', 'riigikogu-2023', 1],
        'FI' => ['Finlandia', 'Eduskunta 2023', 'eduskuntavaalit-2023', 1],
        'GR' => ['Grecja', 'Parlament 2023 (25 czerwca) · kraj i Ateny A', '2023-06-25-areios-pagos', 1],
        'HR' => ['Chorwacja', 'Wybory prezydenckie 2024/2025', 'presidential-2024-2025', 2],
        'HU' => ['Węgry', 'Parlament Europejski 2024', 'ep2024', 1],
        'IE' => ['Irlandia', 'Wybory prezydenckie 2025', 'presidential-2025', 1],
        'IT' => ['Włochy', 'Izba Deputowanych 2022 (listy w okręgach wielomandatowych)', 'camera-2022', 1],
        'LT' => ['Litwa', 'Wybory prezydenckie 2024', 'presidential-2024', 2],
        'LU' => ['Luksemburg', 'Izba Deputowanych 2023', 'legislatives-2023', 1],
        'LV' => ['Łotwa', 'Saeima 2022', 'saeima-2022', 1],
        'MT' => ['Malta', 'Izba Reprezentantów 2022 (pierwsze preferencje)', 'general-election-2022', 1],
        'NL' => ['Niderlandy', 'Tweede Kamer 2023', 'tk2023', 1],
        'PT' => ['Portugalia', 'Zgromadzenie Republiki 2025', 'ar-2025', 1],
        'RO' => ['Rumunia', 'Wybory prezydenckie 2025 · II tura, kraj i trzy județe', 'presidential-2025-round-2', 1],
        'SE' => ['Szwecja', 'Riksdag 2022', 'riksdag-2022', 1],
        'SI' => ['Słowenia', 'Državni zbor 2022 (głosowanie powszechne)', 'dz-2022', 1],
        'SK' => ['Słowacja', 'Rada Narodowa 2023', 'nrsr-2023', 1],
    ];

    private static $cacheKey;
    private static $records = [];

    public static function names(): array
    {
        $names = [];
        foreach (self::PACKS as $code => $pack) {
            $names[$code] = LcepText::t($pack[0]);
        }
        return $names;
    }

    public static function contests(string $country): array
    {
        if (!isset(self::PACKS[$country])) {
            return [];
        }
        [, $title, $dataset, $rounds] = self::PACKS[$country];
        $title = LcepText::t($title);
        if ($rounds === 2) {
            return [$dataset . '-r1' => LcepText::t('{0} · I tura', [$title]), $dataset . '-r2' => LcepText::t('{0} · II tura', [$title])];
        }
        return [$dataset => $title];
    }

    public static function areas(string $country, string $contest): array
    {
        $labels = [];
        foreach (self::records($country, $contest) as $code => $record) {
            $labels[$code] = $record['label'];
        }
        return $labels;
    }

    public static function parents(string $country): array
    {
        $contests = self::contests($country);
        if (!$contests) {
            return [];
        }
        $parents = [];
        foreach (self::records($country, array_key_first($contests)) as $code => $record) {
            $parents[$code] = $code === $country ? null : ($record['parent'] ?? $country);
        }
        return $parents;
    }

    public static function result(string $country, string $contest, string $area): array
    {
        $record = self::records($country, $contest)[$area] ?? [];
        unset($record['label'], $record['parent']);
        return $record;
    }

    private static function records(string $country, string $contest): array
    {
        if (!isset(self::contests($country)[$contest])) {
            return [];
        }
        $key = $country . '/' . $contest;
        if (self::$cacheKey !== $key) {
            $dataset = self::PACKS[$country][2];
            $filename = __DIR__ . '/../data/countries/' . strtolower($country) . '/' . $dataset . '.json';
            $data = json_decode(file_get_contents($filename), true, 512, JSON_THROW_ON_ERROR);
            $method = 'records' . $country;
            $round = $contest === $dataset . '-r2' ? 2 : 1;
            self::$records = self::$method($data, $round);
            self::$cacheKey = $key;
        }
        return self::$records;
    }

    private static function table(string $label, array $columns, array $rows, string $source, string $note = ''): array
    {
        return compact('label', 'columns', 'rows', 'source', 'note');
    }

    /** Map official party / candidate keys to labels, without supplying missing counts. */
    private static function counts(array $values, array $names = [], ?array $seats = null): array
    {
        $rows = [];
        foreach ($values as $code => $value) {
            $row = [$names[$code] ?? (string)$code, $value];
            if ($seats !== null) {
                $row[] = $seats[$code] ?? '—';
            }
            $rows[] = $row;
        }
        return $rows;
    }

    private static function recordsBG(array $data): array
    {
        require_once __DIR__ . '/Countries/BG/ParliamentaryResults.php';
        $archive = new \LimeControlElectionPolls\Countries\BG\ParliamentaryResults();
        $records = [];
        foreach ($archive->areas() as $code => $area) {
            $outcome = $archive->result($code);
            $rows = self::counts(array_column($outcome['ballots'], 'votes', 'name'));
            $none = $outcome['validVotes']['none'];
            $rows[] = [$none['name'], $none['votes']];
            $id = $code === 'BG' ? $code : 'BG:' . $code;
            $records[$id] = self::table($area['name'], [LcepText::t('Lista / opcja'), LcepText::t('Głosy')], $rows, $area['source']);
        }
        return $records;
    }

    private static function recordsCY(array $data, int $round): array
    {
        $r = $data['rounds'][$round - 1];
        $records = [];
        foreach ($r['areas'] as $code => $a) {
            $records[$code] = self::table($a['name'], [LcepText::t('Kandydat'), LcepText::t('Głosy')], self::counts($a['candidate_votes']), $r['source']['url']);
        }
        return $records;
    }

    private static function recordsCZ(array $data, int $round): array
    {
        $records = [];
        foreach ($data['rounds'][$round]['areas'] as $code => $a) {
            $id = $code === 'ZAHRANICI' ? 'CZ:ZAHRANICI' : $code;
            $records[$id] = self::table($a['name'], [LcepText::t('Kandydat'), LcepText::t('Głosy')], self::counts($a['candidate_votes'], $data['candidates']), $data['source']['summary']);
        }
        return $records;
    }

    private static function recordsDK(array $data): array
    {
        $records = [];
        foreach ($data['areas_by_dst_id'] as $code => $a) {
            $id = $code === 0 ? 'DK' : 'DK:DST:' . $code;
            $parent = $a['parent_dst_id'];
            $parentId = $parent ? 'DK:DST:' . $parent : 'DK';
            $name = $code === 0 ? LcepText::t('Dania właściwa · Hele landet') : $a['level'] . ' · ' . $a['name'];
            $records[$id] = self::table($name, [LcepText::t('Lista / kategoria'), LcepText::t('Głosy')], self::counts($a['votes'], $data['choices']), $a['source'],
                LcepText::t('Zestawienie obejmuje Danię właściwą. Grenlandia i Wyspy Owcze mają odrębne zestawienia.'));
            $records[$id]['parent'] = $parent === null ? null : $parentId;
        }
        return $records;
    }

    private static function recordsEE(array $data): array
    {
        $lists = $data['country']['lists'];
        $source = $data['source']['reports'][0];
        $rows = [];
        $names = [];
        foreach ($lists as $code => $list) {
            $rows[] = [$list['name'], $list['votes'], $list['mandates'] ?? '—'];
            $names[$code] = $list['name'];
        }
        $records = ['EE' => self::table($data['country']['name'], [LcepText::t('Lista'), LcepText::t('Głosy'), LcepText::t('Mandaty')], $rows, $source)];
        foreach ($data['districts'] as $a) {
            $records[$a['code']] = self::table($a['name'], [LcepText::t('Lista'), LcepText::t('Głosy')], self::counts($a['list_votes'], $names), $source);
        }
        return $records;
    }

    private static function recordsFI(array $data): array
    {
        $records = [];
        foreach ($data['areas'] as $a) {
            $rows = [];
            foreach ($a['nominators'] as $list) {
                $rows[] = [$list['name_fi'], $list['votes']['total'], $list['seats']];
            }
            $id = $a['parent'] === null ? 'FI' : 'FI:' . $a['code'];
            $records[$id] = self::table($a['name_fi'] . ' / ' . $a['name_sv'], [LcepText::t('Lista / ugrupowanie'), LcepText::t('Głosy'), LcepText::t('Mandaty')], $rows, $data['summary_url']);
        }
        return $records;
    }

    private static function recordsGR(array $data): array
    {
        require_once __DIR__ . '/Countries/GR/ParliamentaryResults.php';
        $archive = LcepGrParliamentaryResults::load();
        $records = [];
        foreach ($archive['areas'] as $code => $a) {
            $national = $code === 'GR';
            $records[$code] = self::table($a['name'], [LcepText::t('Lista'), $national ? LcepText::t('Mandaty') : LcepText::t('Głosy')],
                self::counts($national ? $a['seats'] : $a['list_votes']), $archive['source']['url'],
                LcepText::t('Ręczny wyciąg z orzeczenia 174/2023 (s. 5, 7 i 66). Bilans krajowy obejmuje głosowanie za granicą. Tabela przedstawia mandaty w kraju lub głosy na listy w okręgu Ateny A. Ważne karty w wybranym obszarze: {0}.', [LcepText::number($a['counts']['valid_votes'], 0, ' ')]));
        }
        return $records;
    }

    private static function recordsHR(array $data, int $round): array
    {
        $records = [];
        foreach ($data['rounds'][$round]['territories'] as $code => $a) {
            $records[$code] = self::table($a['name'], [LcepText::t('Kandydat'), LcepText::t('Głosy')], self::counts($a['votes']), $data['source']['url']);
        }
        return $records;
    }

    private static function recordsHU(array $data): array
    {
        $records = [];
        foreach (array_merge([$data['national']], $data['territorial']) as $a) {
            $columns = [LcepText::t('Lista'), LcepText::t('Głosy')];
            if (isset($a['mandates_by_list'])) {
                $columns[] = LcepText::t('Mandaty');
            }
            $records[$a['id']] = self::table($a['name'], $columns,
                self::counts($a['votes_by_list'], $data['lists'], $a['mandates_by_list'] ?? null),
                $data['sources']['ListasJkv.json']['url'],
                LcepText::t('Wynik krajowy obejmuje również głosowanie korespondencyjne i konsularne.'));
        }
        return $records;
    }

    private static function recordsIE(array $data): array
    {
        $records = [];
        foreach (['IE' => $data['national']] + $data['constituencies'] as $code => $a) {
            $source = $data['sources'][$code === 'IE' ? 'national_summary' : 'constituency_results'];
            $records[$code] = self::table($a['name'], [LcepText::t('Kandydat'), LcepText::t('Głosy pierwszej preferencji')],
                self::counts($a['first_count'], $data['candidates']), $source);
        }
        return $records;
    }

    private static function recordsIT(array $data): array
    {
        $areas = ['IT' => ['nome' => LcepText::t('Italia · 27 okręgów wielomandatowych')] + $data['riepilogo_nazionale']];
        foreach ($data['circoscrizioni'] as $a) {
            $areas['IT:C:' . $a['numero']] = $a;
        }
        $records = [];
        foreach ($areas as $code => $a) {
            $records[$code] = self::table($a['nome'], [LcepText::t('Lista'), LcepText::t('Głosy przypisane liście')],
                self::counts($a['cifre_elettorali_di_lista']), $data['source'],
                LcepText::t('Podsumowanie dotyczy 27 krajowych okręgów z głosowaniem na listy. Dolina Aosty i okręg zagraniczny mają osobne zestawienia.'));
        }
        return $records;
    }

    private static function recordsLT(array $data, int $round): array
    {
        $r = $data['rounds'][$round - 1];
        $areas = ['LT' => ['name' => $data['country_name']] + $r['national']];
        foreach ($r['municipalities'] as $a) {
            $areas['LT:M:' . $a['number']] = $a;
        }
        $records = [];
        foreach ($areas as $code => $a) {
            $rows = [];
            foreach ($a['candidates'] as $name => $result) {
                $rows[] = [$name, $result['ballot_box'], $result['postal'], $result['votes']];
            }
            $records[$code] = self::table($a['name'], [LcepText::t('Kandydat'), LcepText::t('Głosy w urnie'), LcepText::t('Głosy pocztowe'), LcepText::t('Głosy ogółem')],
                $rows, $r['sources'][$code === 'LT' ? 'national_summary' : 'municipality_summary'],
                !empty($a['includes_votes_abroad']) ? LcepText::t('Wynik Wilna obejmuje także głosy z zagranicy.') : '');
        }
        return $records;
    }

    private static function recordsLU(array $data): array
    {
        $records = [];
        foreach ($data['territoires'] as $code => $a) {
            $records[$code] = self::table($a['nom'], [LcepText::t('Lista'), LcepText::t('Mandaty')], self::counts($a['mandatsParListe']),
                $a['procesVerbal']['url'] ?? $data['publication']['url']);
        }
        return $records;
    }

    private static function recordsLV(array $data): array
    {
        $names = array_column($data['lists'], 'name', 'number');
        $records = [];
        foreach ($data['areas'] as $a) {
            $rows = [];
            foreach ($a['list_results'] as $list) {
                $rows[] = [$names[$list['list_number']], $list['valid_ballots'], $list['seats']];
            }
            $records[$a['code']] = self::table($a['name'], [LcepText::t('Lista'), LcepText::t('Ważne karty'), LcepText::t('Mandaty')], $rows, $data['source']['url']);
        }
        return $records;
    }

    private static function recordsMT(array $data): array
    {
        $records = [];
        foreach (array_merge([$data['national']], $data['districts']) as $a) {
            $isNational = $a['code'] === 'MT';
            $records[$a['code']] = self::table($a['name'], [LcepText::t('Afiliacja kandydatów'), LcepText::t('Głosy pierwszej preferencji')],
                self::counts($a['first_preferences'], $data['first_preference_labels']),
                $data['sources'][$isNational ? 'national_first_count' : 'district_report'],
                $isNational ? '' : LcepText::t('Dla Partit Popolari wynik okręgu wyliczono z ważnych głosów po odjęciu pozostałych pierwszych preferencji.'));
        }
        return $records;
    }

    private static function recordsNL(array $data): array
    {
        $records = [];
        foreach ($data['areas'] as $a) {
            $national = $a['parent'] === null;
            $columns = $national ? [LcepText::t('Lista'), LcepText::t('Głosy'), LcepText::t('Mandaty')] : [LcepText::t('Lista'), LcepText::t('Głosy')];
            $rows = [];
            foreach ($a['lists'] as $list) {
                $row = [$list['name'], $list['LijstAantalStemmen']];
                if ($national) {
                    $row[] = $list['LijstAantalZetels'];
                }
                $rows[] = $row;
            }
            $id = $national ? 'NL' : 'NL:' . $a['code'];
            $records[$id] = self::table($a['name'], $columns, $rows, $data['source']['dataset']);
        }
        return $records;
    }

    private static function recordsPT(array $data): array
    {
        $records = [];
        foreach ($data['areas'] as $code => $a) {
            $records[$code] = self::table($a['name'], [LcepText::t('Lista'), LcepText::t('Głosy'), LcepText::t('Mandaty')],
                self::counts($a['votes'], $data['lists'], $a['mandates']), $data['source']['official_map_url'],
                $a['rejected_lists'] ? LcepText::t('Odrzucone zgłoszenie: {0}.', [implode(', ', $a['rejected_lists'])]) : '');
        }
        return $records;
    }

    private static function recordsRO(array $data): array
    {
        $records = [];
        foreach ($data['results'] as $a) {
            $provenance = $a['area_id'] === 'RO'
                ? LcepText::t('Kraj obejmuje również głosy z zagranicy. Wynik przepisano z dostępnej kopii orzeczenia CCR nr 43/2025.')
                : LcepText::t('Wynik pochodzi z protokołu właściwego Biroul Electoral Județean.');
            $records[$a['area_id']] = self::table($a['area_name'], [LcepText::t('Kandydat'), LcepText::t('Głosy')],
                self::counts($a['candidate_votes'], $data['candidates']), $a['source']['url'],
                LcepText::t('Dostępny jest wynik krajowy drugiej tury i wyniki trzech jednostek județ: Harghita, Satu Mare i Tulcea. {0}', [$provenance]));
        }
        return $records;
    }

    private static function recordsSE(array $data): array
    {
        $areas = ['SE' => $data['rike']];
        foreach ($data['valkrets'] as $officialName => $a) {
            // The source identifies constituencies by their unique Swedish name.
            $areas['SE:V:' . substr(hash('sha256', $officialName), 0, 16)] = $a;
        }
        $records = [];
        foreach ($areas as $code => $a) {
            $rows = [];
            foreach ($a['parties'] as $name => $party) {
                $rows[] = [$name, $party['votes'], $party['seats'] ?? '—'];
            }
            $records[$code] = self::table($a['name'], [LcepText::t('Lista / kategoria'), LcepText::t('Głosy'), LcepText::t('Mandaty')], $rows, $data['source']['url']);
        }
        return $records;
    }

    private static function recordsSI(array $data): array
    {
        $names = array_map(static function ($list) { return $list['name']; }, $data['lists']);
        $records = [];
        foreach ($data['areas'] as $code => $a) {
            $label = $code === 'SI' ? $a['name'] : $a['level'] . ' · ' . $a['name'];
            $records[$code] = self::table($label, [LcepText::t('Lista'), LcepText::t('Głosy')], self::counts($a['listVotes'], $names), $data['source']['url'],
                LcepText::t('Wyniki głosowania powszechnego dotyczą 88 mandatów. Dwa mandaty mniejszości mają osobne głosowanie.'));
            $records[$code]['parent'] = $a['parent'];
        }
        return $records;
    }

    private static function recordsSK(array $data): array
    {
        $names = array_map(static function ($list) { return $list['name']; }, $data['political_subjects']);
        $seats = array_map(static function ($list) { return $list['seats']; }, $data['political_subjects']);
        $records = [];
        foreach ($data['results'] as $code => $a) {
            $national = $code === 'SK';
            $columns = $national ? [LcepText::t('Lista'), LcepText::t('Głosy'), LcepText::t('Mandaty')] : [LcepText::t('Lista'), LcepText::t('Głosy')];
            $records[$code] = self::table($a['name'], $columns, self::counts($a['party_votes'], $names, $national ? $seats : null),
                $data['sources'][$national ? 'tab03a' : 'tab08a1']['url']);
        }
        return $records;
    }
}
