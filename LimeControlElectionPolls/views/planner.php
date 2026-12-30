<?php
// SPDX-License-Identifier: GPL-2.0-or-later
$planner = $model['planner'] ?? null;
if (!$config || !$planner): ?>
    <section class="ep-section">
        <h2><?= LcepText::t('Wybierz kampanię') ?></h2>
        <p><?= LcepText::t('Na liście planerów możesz otworzyć istniejącą kampanię. Jeśli masz uprawnienie tworzenia, możesz tam założyć nową kampanię przed przygotowaniem ankiet.') ?></p>
        <a class="btn" href="<?= $h($model['projectsUrl']) ?>"><?= LcepText::t('Planery kampanii') ?></a>
        <?php if (!empty($model['canConfigure']) && empty($model['plannerOnly'])): ?><a class="btn" href="<?= $h($url(['tab' => 'setup'])) ?>"><?= LcepText::t('Skonfiguruj fale') ?></a><?php endif; ?>
    </section>
<?php return; endif;

$currency = $planner['currency'] ?? 'PLN';
$unit = LcepCampaignCountries::currencyLabel($currency);
$amount = static function (int $cents, bool $display = true) use ($unit): string {
    return LcepText::money($cents, $display) . ($display ? ' ' . $unit : '');
};
$budget = $planner['budget'];
$incomplete = $budget['planned_missing'] || $budget['actual_missing'];
$delta = $budget['actual_cost'] - $budget['planned_cost'];
$eventStatuses = ['planned' => LcepText::t('Planowane'), 'held' => LcepText::t('Odbyło się')];
$taskStatuses = ['todo' => LcepText::t('Do zrobienia'), 'doing' => LcepText::t('W toku'), 'done' => LcepText::t('Zakończone')];
$linkedTitles = ['project' => LcepText::t('Cała kampania')];
$agenda = [];
foreach (['wave1' => LcepText::t('Fala 1'), 'wave2' => LcepText::t('Fala 2')] as $key => $title) {
    if (empty($planner[$key])) continue;
    $linkedTitles[$key] = $title;
    $agenda[] = ['type' => 'wave', 'start' => $planner[$key]['start'], 'end' => $planner[$key]['end'], 'title' => $title, 'id' => $key];
}
foreach ($planner['events'] as $event) {
    $linkedTitles['event:' . $event['id']] = $event['title'];
    $agenda[] = ['type' => 'event'] + $event;
}
foreach ($planner['tasks'] as $task) {
    $agenda[] = ['type' => 'task', 'start' => $task['due'], 'end' => $task['due']] + $task;
}
$typeOrder = ['wave' => 0, 'event' => 1, 'task' => 2];
usort($agenda, static function ($a, $b) use ($typeOrder) {
    return [$a['start'], $typeOrder[$a['type']], $a['title'], $a['id']]
        <=> [$b['start'], $typeOrder[$b['type']], $b['title'], $b['id']];
});
?>
<p><?= $h($config['title']) ?> · <?= $h($model['scopeLabel'] ?? $config['area']) ?></p>
<?php if (!empty($model['manageCampaign'])): ?>
<p class="ep-actions">
    <a href="<?= $h($url(['tab'=>'members'])) ?>"><?= LcepText::t('Udostępnij planer zespołowi') ?></a>
    <?php if (empty($model['hasWaves'])): ?><a href="<?= $h($url(['tab'=>'attach'])) ?>"><?= LcepText::t('Wskaż ankiety obu fal') ?></a><?php endif; ?>
</p>
<?php endif; ?>
<nav class="ep-actions" aria-label="<?= LcepText::t('W planerze kampanii') ?>">
    <a href="#ep-planner-month"><?= LcepText::t('Kalendarz miesięczny') ?></a><a href="#ep-calendar"><?= LcepText::t('Lista terminów') ?></a><a href="#ep-budget"><?= LcepText::t('Budżet') ?></a>
    <a href="<?= $h($url(['tab' => 'routes'])) ?>"><?= LcepText::t('Zaplanuj trasę') ?></a>
    <?php if ($canEdit): ?>
        <a href="#ep-planner-event"><?= empty($model['editEvent']) ? LcepText::t('Dodaj wydarzenie') : LcepText::t('Edytuj wydarzenie') ?></a>
        <a href="#ep-planner-task"><?= empty($model['editTask']) ? LcepText::t('Dodaj zadanie') : LcepText::t('Edytuj zadanie') ?></a>
    <?php endif; ?>
</nav>
<section class="ep-section" aria-labelledby="ep-budget">
    <h2 id="ep-budget"><?= LcepText::t('Budżet kampanii') ?></h2>
    <dl class="ep-facts">
        <?php foreach (['planned' => LcepText::t('Koszty planowane'), 'actual' => LcepText::t('Koszty rzeczywiste')] as $key => $label):
            $missing = $budget[$key . '_missing']; ?>
            <div><dt><?= $label ?></dt>
                <dd class="ep-total"><?= $missing > 0 && $missing === $budget['items'] ? LcepText::t('Brak kwot') : $h($amount($budget[$key . '_cost'])) ?></dd>
                <?php if ($missing): ?><dd><small><?= LcepText::t('Brak kwoty w {0} z {1} pozycji.', [(int) $missing, (int) $budget['items']]) ?></small></dd><?php endif; ?>
            </div>
        <?php endforeach; ?>
        <div><dt><?= LcepText::t('Różnica (wykonanie − plan)') ?></dt>
            <dd class="ep-total"><?= $incomplete ? LcepText::t('Brak pełnych danych') : ($delta > 0 ? '+' : '') . $h($amount($delta)) ?></dd>
        </div>
    </dl>
    <p class="ep-help"><?= LcepText::t('Budżet sumuje wpisane kwoty ze wszystkich wydarzeń i zadań. Jeśli wydatek rozliczasz w zadaniu, pomiń go w kosztach wydarzenia. Kwota 0 {0} oznacza brak kosztu.', [$h($unit)]) ?></p>
</section>
<?php require __DIR__ . '/plannerCalendar.php'; ?>
<section class="ep-section" aria-labelledby="ep-calendar">
    <h2 id="ep-calendar"><?= !empty($planner['wave1']) ? LcepText::t('Kalendarz kampanii i badań') : LcepText::t('Lista terminów kampanii') ?></h2>
    <?php if (!$agenda): ?><p><?= LcepText::t('Dodane wydarzenia i terminy zadań pojawią się na tej liście.') ?></p><?php endif; ?>
    <ol class="ep-events ep-planner-agenda">
        <?php foreach ($agenda as $item):
            $isEvent = $item['type'] === 'event';
            $isWave = $item['type'] === 'wave'; ?>
            <li id="ep-planner-item-<?= $h($item['type'] . '-' . $item['id']) ?>">
                <div><time datetime="<?= $h($item['start']) ?>"><?= $h($date($item['start'])) ?></time><?php if ($item['start'] !== $item['end']): ?>
                    – <time datetime="<?= $h($item['end']) ?>"><?= $h($date($item['end'])) ?></time><?php endif; ?>
                    <small> · <?= $isWave ? LcepText::t('Wywiady') : ($isEvent ? LcepText::t('Wydarzenie') : LcepText::t('Termin zadania')) ?></small>
                </div>
                <div><h3><?= $h($item['title']) ?></h3>
                <?php if (!$isWave): ?>
                    <p><strong><?= $h(($isEvent ? $eventStatuses : $taskStatuses)[$item['status']]) ?></strong><?php if (!empty($item['wave_label'])): ?> · <?= $h($item['wave_label']) ?><?php endif; ?></p>
                    <dl class="ep-facts">
                        <div><dt><?= LcepText::t('Osoba odpowiedzialna') ?></dt><dd><?= $item['responsible'] === '' ? LcepText::t('Nieprzypisana') : $h($item['responsible']) ?></dd></div>
                        <?php if ($isEvent): ?>
                            <div><dt><?= LcepText::t('Obszar') ?></dt><dd><?= $h(LcepCampaignCountries::label($model['country'] ?? 'PL', $item['area'])) ?></dd></div>
                        <?php else: ?>
                            <div><dt><?= LcepText::t('Powiązanie') ?></dt><dd><?= $h($linkedTitles[$item['link']] ?? LcepText::t('Odłączona fala')) ?></dd></div>
                        <?php endif; ?>
                        <?php foreach (['planned_cost' => LcepText::t('Koszt planowany'), 'actual_cost' => LcepText::t('Koszt rzeczywisty')] as $key => $label): ?>
                            <div><dt><?= $label ?></dt><dd><?= $item[$key] === null ? LcepText::t('Brak kwoty') : $h($amount($item[$key])) ?></dd></div>
                        <?php endforeach; ?>
                        <?php if ($item['planned_cost'] !== null && $item['actual_cost'] !== null): $itemDelta = $item['actual_cost'] - $item['planned_cost']; ?>
                            <div><dt><?= LcepText::t('Różnica (wykonanie − plan)') ?></dt><dd><?= ($itemDelta > 0 ? '+' : '') . $h($amount($itemDelta)) ?></dd></div>
                        <?php endif; ?>
                    </dl>
                    <?php if ($isEvent): ?><p><small><?= LcepText::t('Źródło informacji · {0}', [$h($item['source'])]) ?></small></p><a href="<?= $h($url(['tab'=>'routes','route_date'=>$item['start']])) ?>#ep-route"><?= LcepText::t('Trasa na {0}', [$h($date($item['start']))]) ?></a><?php endif; ?>
                    <?php if ($canEdit):
                        $editLabel = $isEvent ? LcepText::t('Edytuj wydarzenie') : LcepText::t('Edytuj zadanie');
                        $editKey = $isEvent ? 'edit_event' : 'edit_task'; ?>
                        <a href="<?= $h($url(['tab' => 'planner', 'month' => $monthKey, $editKey => $item['id']])) ?>#ep-planner-<?= $isEvent ? 'event' : 'task' ?>" aria-label="<?= $h(LcepText::t('{0} „{1}”', [$editLabel, $item['title']])) ?>"><?= $editLabel ?></a>
                    <?php endif; ?>
                <?php endif; ?></div>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php if (!empty($model['surveyReportUrl'])): ?><a href="<?= $h($model['surveyReportUrl']) ?>"><?= LcepText::t('Zobacz wyniki obu fal') ?></a><?php endif; ?>
</section>
<?php if ($canEdit):
    foreach (['event', 'task'] as $kind) {
        require __DIR__ . '/plannerForm.php';
    }
endif; ?>
