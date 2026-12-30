<?php
// SPDX-License-Identifier: GPL-2.0-or-later
?>
<dl class="ep-facts ep-route-totals">
    <div><dt><?= LcepText::t('Odległość łącznie') ?></dt><dd><?= $h($formatDistance($schedule['meters'])) ?></dd></div>
    <div><dt><?= LcepText::t('Czas jazdy') ?></dt><dd><?= $h($formatDuration($schedule['drive_seconds'])) ?></dd></div>
    <?php if ($schedule['dwell_seconds'] > 0): ?><div><dt><?= LcepText::t('Postoje') ?></dt><dd><?= $h($formatDuration($schedule['dwell_seconds'])) ?></dd></div><?php endif; ?>
    <?php if ($schedule['wait_seconds'] > 0): ?><div><dt><?= LcepText::t('Oczekiwanie') ?></dt><dd><?= $h($formatDuration($schedule['wait_seconds'])) ?></dd></div><?php endif; ?>
    <div><dt><?= LcepText::t('Koniec trasy') ?></dt><dd><?= $h($formatClock($schedule['finish'])) ?></dd></div>
</dl>
<?php if ($schedule['feasible'] === false): ?>
    <p class="ep-route-conflict"><?= LcepText::t('Przy tej kolejności zespół przyjedzie po godzinie co najmniej jednego spotkania.') ?></p>
<?php endif; ?>
<?php if ($schedule['missing_legs']): ?>
    <p class="ep-help"><?= LcepText::t('Dla części odcinków brakuje przejazdu. Sprawdź lokalizacje wskazane w zestawieniu.') ?></p>
<?php endif; ?>
<div class="ep-scroll">
    <table class="table ep-table ep-route-table">
        <caption><?= LcepText::t('Odcinki i godziny wizyt') ?></caption>
        <thead><tr><th scope="col"><?= LcepText::t('Przystanek') ?></th><th scope="col"><?= LcepText::t('Dojazd') ?></th><th scope="col"><?= LcepText::t('Przebieg wizyty') ?></th></tr></thead>
        <tbody>
        <?php foreach ($schedule['visits'] as $position=>$visit):
            $stop = $savedStops[$visit['index']];
            $leg = $position > 0 ? $schedule['legs'][$position - 1] : null;
            $dwell = (int)($stop['dwell'] ?? 0);
            ?>
            <tr><th scope="row"><?= $position + 1 ?>. <?= $h($stop['location']) ?>
                <?php if ($stop['label'] !== ''): ?><small><?= $h($stop['label']) ?></small><?php endif; ?>
                <?php if ($stop['time'] !== ''): ?><small><?= LcepText::t('Spotkanie {0}', [$h($stop['time'])]) ?></small><?php endif; ?>
            </th>
            <td><?php if ($position === 0): ?><?= LcepText::t('Punkt startowy') ?>
                <?php elseif ($leg === null || ($leg['meters'] === null && $leg['seconds'] === null)): ?><?= LcepText::t('Brak danych') ?>
                <?php else: ?><strong><?= $h($formatDistance($leg['meters'])) ?></strong><small><?= $h($formatDuration($leg['seconds'])) ?></small><?php endif; ?>
            </td>
            <td>
                <?php if ($visit['arrival'] === null): ?><?= LcepText::t('Brak godziny przyjazdu') ?>
                <?php else: ?><?= $position === 0 ? LcepText::t('Start') : LcepText::t('Przyjazd') ?> <?= $h($formatClock($visit['arrival'])) ?>
                    <?php if ($visit['late'] > 0): ?><strong class="ep-route-conflict"><?= LcepText::t('Spóźnienie {0}', [$h($formatDuration($visit['late']))]) ?></strong><?php endif; ?>
                    <?php if ($visit['wait'] > 0): ?><small><?= LcepText::t('Oczekiwanie {0}', [$h($formatDuration($visit['wait']))]) ?></small><?php endif; ?>
                <?php endif; ?>
                <?php if ($dwell > 0): ?><small><?= LcepText::t('Postój {0} min', [$dwell]) ?></small><?php endif; ?>
                <?php if ($visit['departure'] !== null && $visit['departure'] !== $visit['arrival']): ?>
                    <small><?= $position + 1 === count($schedule['visits']) ? LcepText::t('Zakończenie') : LcepText::t('Odjazd') ?> <?= $h($formatClock($visit['departure'])) ?></small>
                <?php endif; ?>
            </td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
