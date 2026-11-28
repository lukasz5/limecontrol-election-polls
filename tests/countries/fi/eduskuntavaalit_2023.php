<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../LimeControlElectionPolls/src/Countries/FI/Parliamentary2023Catalog.php';

use LimeControlElectionPolls\Countries\FI\Parliamentary2023Catalog;

function expectSame($expected, $actual, string $label): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($label . ': expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true));
    }
}

$catalog = Parliamentary2023Catalog::catalog();
expectSame('EKV-2023', $catalog['election_id'], 'Election');
expectSame('Oikeusministeriö', $catalog['authority'], 'Publisher');
expectSame(null, Parliamentary2023Catalog::area('V:99'), 'Unknown constituency');

$areas = $catalog['areas'];
$reference = fopen(__DIR__ . '/official-summary-2023.csv', 'r');
if ($reference === false) {
    throw new RuntimeException('Cannot open the official results reference.');
}
fgetcsv($reference, 0, ',', '"', '');
$checkedCodes = [];
while (($row = fgetcsv($reference, 0, ',', '"', '')) !== false) {
    $code = array_shift($row);
    $checkedCodes[] = $code;
    $area = Parliamentary2023Catalog::area($code);
    expectSame($code, $area['code'] ?? null, 'Lookup');
    expectSame($code === 'FI' ? null : 'FI', $area['parent'], "$code parent");
    expectSame(array_map('intval', $row), [
        $area['valid_votes']['total'],
        $area['valid_votes']['advance'],
        $area['valid_votes']['election_day'],
        $area['invalid_votes']['total'],
        $area['invalid_votes']['advance'],
        $area['invalid_votes']['election_day'],
        $area['total_ballots'],
        $area['seats'],
    ], "$code Oikeusministeriö totals");
}
fclose($reference);
expectSame(['FI', ...array_map(static fn (int $n): string => sprintf('V:%02d', $n), range(1, 13))],
    $checkedCodes, 'Official reference coverage');
expectSame($checkedCodes, array_column($areas, 'code'), 'Catalog coverage');

$finland = Parliamentary2023Catalog::area();
expectSame('Koko maa', $finland['name_fi'], 'National name');
$nationalNominators = array_column($finland['nominators'], null, 'id');
$kokoomus = $nationalNominators['4'];
expectSame('Kansallinen Kokoomus', $kokoomus['name_fi'], 'National nominator');
expectSame(['advance' => 361330, 'election_day' => 283225, 'total' => 644555],
    $kokoomus['votes'], 'Kansallinen Kokoomus votes');
expectSame(48, $kokoomus['seats'], 'Kansallinen Kokoomus seats');
expectSame('Muut ryhmät', $nationalNominators['99']['name_fi'], 'National grouping');

$aland = Parliamentary2023Catalog::area('V:05');
expectSame('Ahvenanmaan maakunnan vaalipiiri', $aland['name_fi'], 'Åland Finnish name');
expectSame('Landskapet Ålands valkrets', $aland['name_sv'], 'Åland Swedish name');
$alandNominators = array_column($aland['nominators'], null, 'id');
$forAland = $alandNominators['052'];
expectSame('För Åland, gemensam lista', $forAland['name_sv'], 'Åland nominator');
expectSame(['advance' => 3928, 'election_day' => 7524, 'total' => 11452],
    $forAland['votes'], 'För Åland votes');
expectSame(1, $forAland['seats'], 'För Åland seats');

echo "FI Eduskuntavaalit 2023: confirmed totals match Finland and all 13 constituencies.\n";
