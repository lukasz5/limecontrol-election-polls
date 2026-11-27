<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/../LimeControlElectionPolls/src/ExitArchive.php';

function checkFrameSize(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

foreach ([2018 => 26983, 2024 => 31456] as $year => $expected) {
    $ids = [];
    foreach (LcepPkwCatalog::metadata($year)['ballots'] as $district => $ballot) {
        $codes = array_column(LcepPkwCatalog::districtFrame($year, $district), 'code');
        $sizes = LcepExitFrameSize::forPoints($year, $codes);
        checkFrameSize($codes === array_keys($sizes) && min($sizes) > 0, 'Each point has a size, in the submitted frame order');
        checkFrameSize(!array_intersect_key($ids, $sizes), 'Duplicate precinct across sejmik constituencies');
        $ids += $sizes;
    }
    checkFrameSize(count($ids) === $expected, 'Entire election frame');
    checkFrameSize(!LcepExitFrameSize::forPoints($year, ['unknown', array_key_first($ids)]), 'No partial size file');
    $sejmik = LcepExitArchive::preset(['year'=>$year, 'organ'=>'sejmik', 'area'=>'D:22:4']);
    checkFrameSize(count(explode("\n", $sejmik['sizes_text'])) === count($sejmik['frame']), 'Preset covers entire ballot');
    $warsaw = LcepExitArchive::preset(['year'=>$year, 'organ'=>'mayor', 'area'=>'G:146501', 'round'=>1]);
    $sizes = LcepExitFrameSize::forPoints($year, array_column($warsaw['frame'], 'code'), true);
    $districts = array_filter($ids, static function ($code) { return strncmp($code, 'O:1465', 6) === 0; }, ARRAY_FILTER_USE_KEY);
    checkFrameSize(count($sizes) === count($districts) && $warsaw['sizes_text'] !== '', 'Warsaw entire city frame');
    foreach ($districts as $code => $value) {
        checkFrameSize($sizes['O:146501:' . explode(':',$code)[2]] === $value, 'Municipal and district IDs match');
    }
}
$split = LcepExitArchive::preset(['year'=>2024, 'organ'=>'gmina', 'area'=>'G:220404', 'district'=>1]);
checkFrameSize($split['sizes_text'] === '' && $split['size_source'] === '', 'Split council ballot requires its own measure');
echo "OK — historical size proxies for all sejmik districts, Warsaw municipal frame, split constituencies.\n";
