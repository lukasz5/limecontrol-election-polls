<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/../LimeControlElectionPolls/src/ExitArchive.php';
require_once __DIR__ . '/../LimeControlElectionPolls/src/Ballot.php';
require_once __DIR__ . '/../LimeControlElectionPolls/src/ExitDesign.php';
function verify($condition, $message) {
    if (!$condition) { throw new RuntimeException($message); }
}
$fixtures = [
    ['organ'=>'mayor','area'=>'G:126101','round'=>2],
    ['organ'=>'gmina','area'=>'G:220404','district'=>1],
    ['organ'=>'powiat','area'=>'P:2204','district'=>1],
    ['organ'=>'dzielnica','area'=>'B:146502','district'=>1],
    ['organ'=>'sejmik','area'=>'D:22:4'],
];
foreach ($fixtures as $query) {
    $preset = LcepExitArchive::preset($query + ['year'=>2024]);
    verify(count($preset['options']) >= 2 && count($preset['frame']) >= 1, 'Incomplete frame/ballot ' . $query['organ']);
    $lines = [];
    foreach ($preset['options'] as $code=>$label) { $lines[] = $code . ';' . $label; }
    $form = $preset + ['options_text'=>implode("\n",$lines), 'per_stratum'=>1, 'step'=>5, 'seed'=>'test',
        'opening'=>'07:00','change'=>'14:00','closing'=>'21:00',
        'frame_text'=>implode("\n", array_map(static function ($row) {
            return $row['stratum'] . ';' . $row['code'] . ';' . $row['label'];
        }, $preset['frame']))];
    $plan = LcepExitDesign::plan($form);
    verify(count($plan['frame']) === count($preset['frame']), 'Frame altered');
}
$yes = LcepLocalArchive::page(2018, 'mayor', 'G:100402', 0, 2);
verify(array_keys(LcepLocalArchive::options($yes)) === ['Y','N'], 'Wrong single-candidate runoff');
$dom = new DOMDocument();
verify($dom->loadXML(LcepBallot::survey(2,LcepLocalArchive::options($yes),'Test','Test','Test')), 'Invalid XML');
verify((new DOMXPath($dom))->query('/document/answers/rows/row')->length === 5, 'Wrong wave options');
verify(LcepLocalArchive::page(2024, 'mayor', 'G:146501', 0, 2) === null, 'Spurious Warsaw runoff');
verify(!LcepLocalArchive::hasBallot(LcepLocalArchive::page(2014, 'gmina', 'G:220404', 1, 1)), 'Spurious uncontested ballot');
verify(!LcepExitArchive::preset(['year'=>2014] + $fixtures[0]), 'Spurious 2014 station frame');
verify(!LcepLocalArchive::page(2024,'powiat','P:1465',0,1), 'Warsaw assigned county council');
verify(!LcepExitArchive::preset(['organ'=>'mayor','area'=>'G:146501','round'=>3,'year'=>2024]), 'Unknown round');
$race=LcepLocalArchive::page(2024,'gmina','G:226101',6,1)['race'];
verify($race['valid_votes'] - array_sum(array_column($race['options'],'votes')) === 666, 'Official denominator');
verify(isset(LcepExitArchive::preset(['year'=>2024,'organ'=>'gmina','area'=>'G:226101','district'=>6])['options']['LIST']), 'Unassigned votes in late poll');
echo "OK: local geography, ballots, round-specific frames and exit-poll designs.\n";
