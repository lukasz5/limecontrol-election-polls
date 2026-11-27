<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/../LimeControlElectionPolls/src/Ballot.php';

function ballotCheck($ok, $message)
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}
$number = 0;
foreach ([2018, 2024] as $year) {
    $meta = LcepPkwCatalog::metadata($year);
    foreach ($meta['ballots'] as $district => $numbers) {
        $area = LcepPkwCatalog::area($year, $district);
        asort($numbers, SORT_NUMERIC);
        $expected = array_merge(array_keys($numbers), ['DK', 'NOST', 'REF']);
        $signature = null;
        foreach ([1, 2] as $wave) {
            $raw = LcepBallot::lss($year, $area, $wave);
            $xml = simplexml_load_string($raw, 'SimpleXMLElement', LIBXML_NONET);
            ballotCheck($xml && (string)$xml->LimeSurveyDocType === 'Survey', 'native survey XML');
            $title = (string)$xml->surveys_languagesettings->rows->row->surveyls_title;
            ballotCheck(strpos($title, "Archiwalna karta do sejmiku $year") !== false
                && strpos($title, 'okręg nr ' . explode(':', $district)[2]) !== false && strpos($title, "fala $wave") !== false, 'historical title');
            ballotCheck(!preg_match('/fikcyjn|Przykład techniczny|\(przykład\)/iu', $raw), 'fictional fixture leaked');
            ballotCheck((string)$xml->surveys->rows->row->anonymized === 'Y' && (string)$xml->questions->rows->row->title === 'VOTE', 'survey contract');
            $codes = $labels = [];
            foreach ($xml->answers->rows->row as $i => $answer) {
                $code = (string)$answer->code;
                ballotCheck((int)$answer->qid === 1 && (int)$answer->sortorder === count($codes), 'answer order');
                ballotCheck(preg_match('/^[A-Z][A-Z0-9]{0,4}$/D', $code), 'native short answer code');
                $codes[(int)$answer->aid] = $code;
            }
            ballotCheck(array_values($codes) === $expected, 'registration and order: ' . $district);
            foreach ($xml->answer_l10ns->rows->row as $translation) {
                $code = $codes[(int)$translation->aid];
                $label = html_entity_decode((string)$translation->answer, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (isset($numbers[$code])) {
                    ballotCheck($label === 'Lista nr ' . $numbers[$code] . ' — ' . $meta['committees'][$code], 'registered label');
                }
                $labels[$code] = $label;
            }
            ballotCheck(array_keys($labels) === $expected, 'single localized label per option');
            $instrument = [(string)$xml->question_l10ns->rows->row->question, $codes, $labels];
            ballotCheck($signature === null || $instrument === $signature, 'two identical instruments');
            $signature = $instrument;
            ++$number;
        }
    }
}
foreach ([[2018, ['code' => 'PL', 'level' => 'kraj'], 1], [2024, ['code' => 'D:22:99', 'level' => 'okreg'], 1],
    [2024, ['code' => 'D:22:4', 'level' => 'okreg'], 3]] as [$year, $scope, $wave]) {
    try {
        LcepBallot::lss($year, $scope, $wave);
        throw new RuntimeException('Accepted invalid district/wave');
    } catch (DomainException $expectedError) {
    }
}
echo "$number kart LSS: lata 2018 i 2024, wszystkie okręgi, obie fale, zgodne z listami PKW.\n";
