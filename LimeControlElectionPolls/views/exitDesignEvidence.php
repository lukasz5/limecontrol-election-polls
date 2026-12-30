<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Reproducible excerpt of the 2018 selection and 2024 verification bundled with this release.
$selectionFile = dirname(__DIR__) . '/data/design-selection.json';
$evidence = is_file($selectionFile) ? json_decode(file_get_contents($selectionFile), true) : null;
if (empty($evidence['plans'])) {
    return;
}
$roles = [
    'coverage' => LcepText::t('Pokrycie bliskie 95%'),
    'limited' => LcepText::t('Ograniczona obsada'),
    'joint' => LcepText::t('Najczęściej wyznaczony i trafny przedział'),
];
$designs = [];
foreach ($evidence['plans'] as $planRow) {
    $key = $planRow['n'] . '/' . $planRow['k'];
    $designs[$key]['labels'][] = $roles[$planRow['role']];
    $designs[$key]['plan'] = $planRow;
}
?>
<details class="ep-section">
    <summary><?= LcepText::t('Jak dobrać liczbę obwodów i krok?') ?></summary>
    <p><?= LcepText::t('Porównaliśmy 16 planów na wynikach wyborów do sejmików. Każdy plan sprawdziliśmy w 85 okręgach, po {0} losowań na okręg i rok. Poniższe scenariusze zakładają, że każda zaproszona osoba odpowiada z prawdopodobieństwem 80%, niezależnie od oddanego głosu.', [(int) $evidence['repetitions']]) ?></p>
    <p><?= LcepText::t('Plany wybrano na danych z 2018 r. Za bliskie nominalnemu poziomowi przyjęto pokrycie od 94% do 96% wśród wyznaczonych przedziałów. Jeśli żaden plan w rozpatrywanej grupie nie osiągał tego zakresu, wybierano najbliższy. Wariant z ograniczoną obsadą dopuszczał najwyżej cztery obwody na warstwę i krok równy 5 lub 10. W 2024 r. sprawdzono te same plany.') ?></p>
    <div class="ep-scroll" role="region" tabindex="0" aria-label="<?= LcepText::t('Porównanie planów exit poll') ?>">
        <table class="table ep-table">
            <caption><?= LcepText::t('Symulacja na ważnych głosach w okręgach sejmikowych') ?></caption>
            <thead><tr><th scope="col"><?= LcepText::t('Cel doboru') ?></th><th scope="col"><?= LcepText::t('Obwody na warstwę') ?></th><th scope="col"><?= LcepText::t('Krok') ?></th><th scope="col"><?= LcepText::t('Rok') ?></th><th scope="col"><?= LcepText::t('Pokrycie wyznaczonych') ?></th><th scope="col"><?= LcepText::t('Wyznaczone / planowane') ?></th><th scope="col"><?= LcepText::t('Wyznaczone i trafne / planowane') ?></th><th scope="col"><?= LcepText::t('Śr. obwody / okręg') ?></th><th scope="col"><?= LcepText::t('Śr. zaproszenia / okręg') ?></th></tr></thead>
            <tbody>
            <?php foreach ($designs as $design):
                $planRow = $design['plan'];
                foreach ([$evidence['basis_year'], $evidence['validation_year']] as $year):
                    $data = $planRow['years'][$year]; ?>
                    <tr><th scope="row"><?= $h(implode(' · ', $design['labels'])) ?></th>
                        <td><?= (int) $planRow['n'] ?></td><td><?= (int) $planRow['k'] ?></td><td><?= (int) $year ?></td>
                        <?php foreach (['conditional', 'available', 'joint'] as $metric): ?><td><?= LcepText::number($data[$metric], 2, ' ') ?>%</td><?php endforeach; ?>
                        <td><?= LcepText::number($data['stations'], 1, ' ') ?></td><td><?= LcepText::number($data['invited'], 0, ' ') ?></td>
                    </tr>
                <?php endforeach;
            endforeach; ?>
            </tbody>
        </table>
    </div>
    <p><?= LcepText::t('Warstwą w tym porównaniu był powiat lub jego część w okręgu. Przy innym operacie albo odmowach zależnych od preferencji pokrycie może być inne. Krok 1 oznacza zaproszenie każdej wychodzącej osoby.') ?></p>
</details>
