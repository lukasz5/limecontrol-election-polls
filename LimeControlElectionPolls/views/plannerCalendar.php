<?php
// SPDX-License-Identifier: GPL-2.0-or-later
$zone = new DateTimeZone('Europe/Warsaw');
$today = (new DateTimeImmutable('now', $zone))->format('Y-m-d');
$monthKey = $model['calendarMonth'] ?? null;
if ($monthKey === null) {
    $inProject = $agenda && $agenda[0]['start'] <= $today && $today <= max(array_column($agenda, 'end'));
    $monthKey = substr($inProject ? $today : ($planner['wave1']['start'] ?? $agenda[0]['start'] ?? $today), 0, 7);
}
$firstDay = new DateTimeImmutable($monthKey . '-01', $zone);
$last = (int) $firstDay->format('t');
$monthEnd = $firstDay->format('Y-m-t');
$offset = (int) $firstDay->format('N') - 1;
$months = [1 => LcepText::t('Styczeń'), LcepText::t('Luty'), LcepText::t('Marzec'), LcepText::t('Kwiecień'), LcepText::t('Maj'), LcepText::t('Czerwiec'), LcepText::t('Lipiec'), LcepText::t('Sierpień'), LcepText::t('Wrzesień'), LcepText::t('Październik'), LcepText::t('Listopad'), LcepText::t('Grudzień')];
$monthTitle = $months[(int) $firstDay->format('n')] . ' ' . $firstDay->format('Y');
$days = [];
foreach ($agenda as $index => $entry) {
    if ($entry['end'] < $monthKey . '-01' || $entry['start'] > $monthEnd) {
        continue;
    }
    $from = max($monthKey . '-01', $entry['start']);
    $to = min($monthEnd, $entry['end']);
    for ($i = (int) substr($from, -2); $i <= (int) substr($to, -2); ++$i) {
        $days[$i][] = $index;
    }
}
?>
<section class="ep-section" aria-labelledby="ep-planner-month">
    <h2 id="ep-planner-month"><?= LcepText::t('Kalendarz miesięczny') ?></h2>
    <nav class="ep-actions ep-month-nav" aria-label="<?= LcepText::t('Zmiana miesiąca') ?>">
        <?php foreach (['-1 month' => LcepText::t('Poprzedni miesiąc'), '+1 month' => LcepText::t('Następny miesiąc')] as $interval => $label):
            $target = $firstDay->modify($interval)->format('Y-m');
            if ($target >= '1900-01' && $target <= '9998-12'): ?>
                <a href="<?= $h($url(['tab' => 'planner', 'month' => $target])) ?>#ep-planner-month"><?= $label ?></a>
            <?php endif;
        endforeach; ?>
    </nav>
    <table class="table ep-month-table">
        <caption><?= $h($monthTitle) ?></caption>
        <thead><tr>
            <?php foreach ([LcepText::t('Pon.') => LcepText::t('Poniedziałek'), LcepText::t('Wt.') => LcepText::t('Wtorek'), LcepText::t('Śr.') => LcepText::t('Środa'), LcepText::t('Czw.') => LcepText::t('Czwartek'), LcepText::t('Pt.') => LcepText::t('Piątek'), LcepText::t('Sob.') => LcepText::t('Sobota'), LcepText::t('Ndz.') => LcepText::t('Niedziela')] as $short => $full): ?>
                <th scope="col" aria-label="<?= $full ?>"><?= $short ?></th>
            <?php endforeach; ?>
        </tr></thead>
        <tbody>
            <?php for ($start = 1 - $offset; $start <= $last; $start += 7): ?><tr>
                <?php for ($day = $start; $day < $start + 7; ++$day):
                    if ($day < 1 || $day > $last): ?><td></td><?php continue; endif;
                    $iso = sprintf('%s-%02d', $monthKey, $day); ?>
                    <td data-date="<?= $h($iso) ?>">
                        <time datetime="<?= $h($iso) ?>"<?= $iso === $today ? ' aria-current="date"' : '' ?>><?= $day ?></time>
                        <?php foreach ($days[$day] ?? [] as $index): $entry = $agenda[$index]; ?>
                            <a href="#ep-planner-item-<?= $h($entry['type'] . '-' . $entry['id']) ?>" aria-label="<?= $h($entry['title'] . ' · ' . $date($iso)) ?>">
                                <span class="ep-month-title"><?= $h($entry['title']) ?></span>
                                <span class="ep-month-mark" aria-hidden="true"><?php if ($entry['type'] === 'wave'): ?><?= LcepText::t('F{0}', [(int) substr($entry['id'], -1)]) ?><?php else: ?><?= $entry['type'] === 'event' ? LcepText::t('W') : LcepText::t('Z') ?><?php endif; ?></span>
                            </a>
                        <?php endforeach; ?>
                    </td>
                <?php endfor; ?>
            </tr><?php endfor; ?>
        </tbody>
    </table>
    <?php if ($days): ?><p class="ep-help ep-month-key"><?= LcepText::t('{0}W oznacza wydarzenie, a Z zadanie. Wybierz wpis, aby przejść do szczegółów.', [!empty($planner['wave1']) ? LcepText::t('F1 i F2 oznaczają fale.') . ' ' : '']) ?></p>
    <?php else: ?><p class="ep-help"><?= LcepText::t('Brak wpisów w tym miesiącu.') ?></p><?php endif; ?>
</section>
