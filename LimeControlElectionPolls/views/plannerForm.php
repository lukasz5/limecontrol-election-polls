<?php
// SPDX-License-Identifier: GPL-2.0-or-later
$isEventForm = $kind === 'event';
$editing = $isEventForm ? $model['editEvent'] : $model['editTask'];
$draft = $isEventForm ? $model['plannerEventInput'] : $model['plannerTaskInput'];
$values = $editing ?? [];
foreach (['planned_cost', 'actual_cost'] as $key) {
    $values[$key] = isset($values[$key]) ? $amount($values[$key], false) : '';
}
$values = $draft + $values;
$formHeading = $isEventForm
    ? ($editing ? LcepText::t('Edytuj wydarzenie') : LcepText::t('Dodaj wydarzenie'))
    : ($editing ? LcepText::t('Edytuj zadanie') : LcepText::t('Dodaj zadanie'));
$action = $isEventForm ? $model['plannerEventUrl'] : $model['plannerTaskUrl'];
$statuses = $isEventForm ? $eventStatuses : $taskStatuses;
$formId = 'ep-planner-' . $kind;
?>
<form class="ep-section" method="post" action="<?= $h($action) ?>" id="<?= $formId ?>" aria-labelledby="<?= $formId ?>-heading">
    <?= $csrf() ?>
    <input type="hidden" name="id" value="<?= $h($editing['id'] ?? '') ?>">
    <input type="hidden" name="revision" value="<?= $h($draft['revision'] ?? $planner['revision']) ?>">
    <input type="hidden" name="request_id" value="<?= $h($draft['request_id'] ?? bin2hex(random_bytes(16))) ?>">
    <h2 id="<?= $formId ?>-heading"><?= $formHeading ?></h2>
    <div class="ep-grid">
        <label class="ep-field"><?= $isEventForm ? LcepText::t('Nazwa wydarzenia') : LcepText::t('Nazwa zadania') ?>
            <input class="input" name="title" maxlength="180" required value="<?= $h($values['title'] ?? '') ?>">
        </label>
        <label class="ep-field"><?= $isEventForm ? LcepText::t('Osoba odpowiedzialna (opcjonalnie)') : LcepText::t('Osoba odpowiedzialna') ?>
            <input class="input" name="responsible" maxlength="180"<?= $isEventForm ? '' : ' required' ?> value="<?= $h($values['responsible'] ?? '') ?>">
        </label>
        <label class="ep-field"><?= LcepText::t('Status') ?>
            <select class="select" name="status"><?php foreach ($statuses as $code => $label): ?>
                <option value="<?= $h($code) ?>"<?= ($values['status'] ?? '') === $code ? ' selected' : '' ?>><?= $h($label) ?></option>
            <?php endforeach; ?></select>
        </label>
        <?php if ($isEventForm): ?>
            <label class="ep-field"><?= LcepText::t('Początek wydarzenia') ?>
                <input class="input" type="date" name="start" required value="<?= $h($values['start'] ?? '') ?>">
            </label>
            <label class="ep-field"><?= LcepText::t('Koniec wydarzenia') ?>
                <input class="input" type="date" name="end" required value="<?= $h($values['end'] ?? '') ?>">
            </label>
            <label class="ep-field"><?= LcepText::t('Obszar wydarzenia') ?>
                <?php if (($model['country'] ?? 'PL') !== 'PL'): ?>
                <select class="select" name="area" required><?php foreach ($model['eventAreas'] as $code=>$name): ?>
                    <option value="<?= $h($code) ?>"<?= $code === ($values['area'] ?? $config['area']) ? ' selected' : '' ?>><?= $h($name) ?></option>
                <?php endforeach; ?></select>
                <?php else: ?><input class="input" name="area" maxlength="8" list="ep-planner-areas" required aria-describedby="ep-area-format" value="<?= $h($values['area'] ?? $config['area']) ?>"><?php endif; ?>
            </label>
            <label class="ep-field"><?= LcepText::t('Źródło informacji') ?>
                <input class="input" name="source" maxlength="500" required value="<?= $h($values['source'] ?? '') ?>">
            </label>
        <?php else: ?>
            <label class="ep-field"><?= LcepText::t('Termin zadania') ?>
                <input class="input" type="date" name="due" required value="<?= $h($values['due'] ?? '') ?>">
            </label>
            <label class="ep-field"><?= LcepText::t('Powiązanie') ?>
                <select class="select" name="link">
                    <?php foreach (['project', 'wave1', 'wave2'] as $key): ?>
                        <?php if (!isset($linkedTitles[$key])) continue; ?>
                        <option value="<?= $key ?>"<?= ($values['link'] ?? '') === $key ? ' selected' : '' ?>><?= $h($linkedTitles[$key]) ?></option>
                    <?php endforeach; ?>
                    <?php if ($planner['events']): ?><optgroup label="<?= LcepText::t('Wydarzenia') ?>">
                        <?php foreach ($planner['events'] as $option): $ref = 'event:' . $option['id']; ?>
                            <option value="<?= $h($ref) ?>"<?= ($values['link'] ?? '') === $ref ? ' selected' : '' ?>><?= $h($option['title'] . ' · ' . $date($option['start'])) ?></option>
                        <?php endforeach; ?>
                    </optgroup><?php endif; ?>
                </select>
            </label>
        <?php endif; ?>
        <?php foreach (['planned_cost' => LcepText::t('Koszt planowany'), 'actual_cost' => LcepText::t('Koszt rzeczywisty')] as $key => $label): ?>
            <label class="ep-field"><?= $h($label) ?> (<?= $h($unit) ?>)
                <input class="input" type="text" name="<?= $key ?>" inputmode="decimal" placeholder="<?= LcepText::number(0, 2) ?>" aria-describedby="<?= $formId ?>-cost" value="<?= $h($values[$key]) ?>">
            </label>
        <?php endforeach; ?>
    </div>
    <?php if ($isEventForm && ($model['country'] ?? 'PL') === 'PL'): ?>
        <datalist id="ep-planner-areas"><option value="PL"><?= LcepText::t('Polska') ?></option>
            <?php if ($config['area'] !== 'PL'): ?><option value="<?= $h($config['area']) ?>"><?= LcepText::t('Obszar projektu') ?></option><?php endif; ?>
        </datalist>
        <p class="ep-help" id="ep-area-format"><?= LcepText::t('Użyj kodu PKW obszaru objętego wydarzeniem, np. W:22, P:2204 lub G:220404.') ?></p>
    <?php endif; ?>
    <p class="ep-help" id="<?= $formId ?>-cost"><?= LcepText::t('Waluta kosztów to {0}. Możesz podać do dwóch miejsc po przecinku. Pozostaw pole puste, jeśli kwota jest jeszcze nieznana.', [$h($currency)]) ?></p>
    <div class="ep-actions">
        <button class="btn btn-primary" type="submit"><?= $isEventForm ? LcepText::t('Zapisz wydarzenie') : LcepText::t('Zapisz zadanie') ?></button>
        <?php if ($editing || $draft): ?><a href="<?= $h($url(['tab' => 'planner', 'month' => $monthKey])) ?>#ep-planner-month"><?= $draft ? LcepText::t('Wczytaj aktualny planer') : LcepText::t('Anuluj edycję') ?></a><?php endif; ?>
    </div>
</form>
