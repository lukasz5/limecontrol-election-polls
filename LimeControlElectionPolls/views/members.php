<?php
// SPDX-License-Identifier: GPL-2.0-or-later
$roles = ['owner'=>LcepText::t('Właściciel'), 'read'=>LcepText::t('Odczyt planera'), 'edit'=>LcepText::t('Edycja planera')];
$input = $model['memberInput'];
?>
<section class="ep-section">
    <h2><?= $h($config['title']) ?></h2>
    <ul class="ep-events">
        <?php foreach ($model['campaignMembers'] as $member): ?>
            <li><strong><?= $h($member['name'] ?? (LcepText::t('Konto {0}', [(int)$member['uid']]))) ?></strong>
                <small> <?= LcepText::t('· ID {0} · {1}', [(int)$member['uid'], $h($roles[$member['role']])]) ?></small>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<form class="ep-section" method="post" id="ep-member-form" action="<?= $h($model['memberUrl']) ?>" aria-labelledby="ep-member-heading">
    <?= $csrf() ?>
    <input type="hidden" name="revision" value="<?= $h($input['revision'] ?? $config['revision']) ?>">
    <h2 id="ep-member-heading"><?= LcepText::t('Udostępnij planer lub zmień dostęp') ?></h2>
    <div class="ep-grid">
        <label class="ep-field"><?= LcepText::t('ID użytkownika LimeSurvey') ?><input class="input" type="number" name="uid" min="1" required value="<?= $h($input['uid'] ?? '') ?>"></label>
        <label class="ep-field"><?= LcepText::t('Uprawnienia w tej kampanii') ?>
            <select class="select" name="role">
                <?php foreach (['read'=>LcepText::t('Odczyt'), 'edit'=>LcepText::t('Edycja'), 'remove'=>LcepText::t('Odbierz dostęp')] as $value=>$label): ?>
                    <option value="<?= $value ?>"<?= ($input['role'] ?? '') === $value ? ' selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </div>
    <p class="ep-help"><?= LcepText::t('Wskaż istniejące konto. Odczyt obejmuje kalendarz, zadania, budżet i trasy. Edycja pozwala je również zmieniać. Dostęp do odpowiedzi uczestników wymaga osobnych uprawnień ankiet.') ?></p>
    <button class="btn btn-primary" type="submit"><?= LcepText::t('Zapisz dostęp') ?></button>
</form>
