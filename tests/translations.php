<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Every interface text needs an English counterpart with the same placeholders and markup.

$plugin = dirname(__DIR__) . '/LimeControlElectionPolls';
require_once $plugin . '/src/Text.php';
require_once $plugin . '/src/LocalArchive.php';
require_once $plugin . '/src/CampaignCountries.php';
require_once $plugin . '/src/Coordination.php';
require_once $plugin . '/src/MaterialProviders.php';

$expected = [];
$files = array_merge([$plugin . '/LimeControlElectionPolls.php'], glob($plugin . '/src/*.php'), glob($plugin . '/views/*.php'));
foreach ($files as $file) {
    $tokens = array_values(array_filter(token_get_all(file_get_contents($file)), static function ($token) {
        return !is_array($token) || $token[0] !== T_WHITESPACE;
    }));
    foreach ($tokens as $i => $token) {
        if (is_array($token) && $token[1] === 't' && ($tokens[$i - 2][1] ?? '') === 'LcepText' && $tokens[$i + 1] === '('
            && ($tokens[$i + 2][0] ?? null) === T_CONSTANT_ENCAPSED_STRING) {
            $expected[eval('return ' . $tokens[$i + 2][1] . ';')] = basename($file);
        }
    }
}
// Constants and bundled map descriptions are translated when they are displayed.
$dynamic = array_merge(array_values(LcepLocalArchive::ORGANS), array_values(LcepCoordination::KINDS),
    array_column(LcepMaterialProviders::FORMATS, 'label'), ['Frekwencja']);
$western = new ReflectionClass(LcepWesternCampaignCountries::class);
$dynamic = array_merge($dynamic, array_values($western->getConstant('NAMES')), ...array_map('array_values', array_values($western->getConstant('CONTESTS'))));
foreach ((new ReflectionClass(LcepOtherCampaignCountries::class))->getConstant('PACKS') as $pack) {
    array_push($dynamic, $pack[0], $pack[1]);
}
preg_match('/\$columns = \[(.*?)\];/s', file_get_contents($plugin . '/src/ReportCsv.php'), $columns);
$dynamic = array_merge($dynamic, eval('return [' . $columns[1] . '];'));
foreach (glob($plugin . '/data/election-maps/{*.json,*/*.json}', GLOB_BRACE) as $file) {
    $layer = json_decode(file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
    foreach (['unit', 'note', 'metricLabel', 'attribution'] as $key) {
        if (($layer[$key] ?? '') !== '') {
            $dynamic[] = $layer[$key];
        }
    }
}
foreach ($dynamic as $message) {
    $expected[$message] = $expected[$message] ?? 'data';
}
if (in_array('--list', $argv, true)) {
    echo json_encode($expected, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$english = require $plugin . '/lang/en.php';
$errors = [];
$shape = static function (string $text): array {
    preg_match_all('/\{\w+\}|<\/?\w+>/', $text, $found);
    sort($found[0]);
    return $found[0];
};
foreach ($expected as $polish => $file) {
    if (!isset($english[$polish])) {
        $errors[] = "Missing English text ($file): $polish";
    } elseif (trim($english[$polish]) === '' || $shape($polish) !== $shape($english[$polish])) {
        $errors[] = "Different placeholders or markup ($file): $polish";
    }
}
foreach (array_diff_key($english, $expected) as $polish => $unused) {
    $errors[] = "Unused English text: $polish";
}
// User-facing Polish must go through LcepText. Ballots for Polish voters stay in Polish on purpose.
$ballots = ['Ballot.php', 'ExitArchive.php', 'exitPaper.php'];
foreach ($files as $file) {
    if (in_array(basename($file), $ballots, true)) {
        continue;
    }
    foreach (token_get_all(file_get_contents($file)) as $token) {
        if (is_array($token) && in_array($token[0], [T_INLINE_HTML, T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)
            && preg_match('/[ąćęłńśźżĄĆĘŁŃŚŹŻ]/u', $token[1])) {
            $literal = $token[0] === T_CONSTANT_ENCAPSED_STRING ? eval('return ' . $token[1] . ';') : $token[1];
            if (!isset($expected[$literal]) && strpos($literal, 'Rekonstrukcja historycznej') === false
                && strpos($literal, 'oddałby Pan') === false && strpos($literal, 'wybrałby Pan') === false
                && strpos($literal, 'Campaign planner') === false) {
                $errors[] = 'Polish text outside LcepText: ' . basename($file) . ':' . $token[2] . ' ' . trim($literal);
            }
        }
    }
}

$check = static function (bool $condition, string $label) use (&$errors) {
    if (!$condition) {
        $errors[] = $label;
    }
};
$check(LcepText::language() === 'pl', 'Polish without a web application');
$check(LcepText::using('en', static function () { return LcepText::t('Fala {0}', ['{0}<b>']); }) === 'Wave {0}<b>', 'single-pass arguments');
$check(LcepText::using('en', static function () { return [LcepText::number(1234.5, 1), LcepText::date('2026-03-04'), LcepText::money(-123456789), LcepText::money(5, false)]; })
    === ['1,234.5', '4 Mar 2026', '−1,234,567.89', '0.05'], 'English formats');
$check([LcepText::number(1234.5, 1), LcepText::date('2026-03-04'), LcepText::money(-123456789), LcepText::money(123456, false)]
    === ["1\u{a0}234,5", '04.03.2026', "−1\u{a0}234\u{a0}567,89", '1234,56'], 'Polish formats');

if ($errors) {
    fwrite(STDERR, implode("\n", $errors) . "\n");
    exit(1);
}
echo count($expected) . " interface texts have an English version\n";
