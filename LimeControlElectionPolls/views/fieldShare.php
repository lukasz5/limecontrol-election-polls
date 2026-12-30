<?php
// SPDX-License-Identifier: GPL-2.0-or-later
$share = $model['fieldShare'] ?? [];
$active = !empty($share['active']);
$changed = !empty($share['changed']);
$version = (int)($share['version'] ?? 0);
$recipients = implode(', ', $share['recipients'] ?? []);
$recipientText = static function ($action) use ($model, $recipients) {
    return ($model['fieldAttempt'] ?? '') === $action ? ($model['fieldRecipientsInput'] ?? $recipients) : $recipients;
};
$fields = static function ($action) use ($csrf, $h, $day, $planner, $version) {
    return $csrf() . '<input type="hidden" name="field_action" value="'.$action.'">'
        . '<input type="hidden" name="route_date" value="'.$h($day).'">'
        . '<input type="hidden" name="revision" value="'.(int)$planner['revision'].'">'
        . '<input type="hidden" name="version" value="'.$version.'">'
        . '<input type="hidden" name="request_id" value="'.bin2hex(random_bytes(16)).'">';
};
?>
<section id="ep-field-share" class="ep-section" aria-labelledby="ep-field-share-heading">
    <h2 id="ep-field-share-heading"><?= LcepText::t('Trasa dla zespołu w terenie') ?></h2>
    <?php if ($active):
        $publishedStops = $share['stops'] ?? [];
        $visited = count(array_filter($publishedStops, static function ($stop) { return !empty($stop['visited']); })); ?>
        <p><?= LcepText::t('Zespół ma dostęp do zatwierdzonej trasy na {0}. <strong>Odwiedzone przystanki {1} z {2}</strong>.', [$h($date($day)), $visited, count($publishedStops)]) ?></p>
        <?php if ($changed): ?><p class="ep-status"><?= LcepText::t('Plan w edycji zmienił się od zatwierdzenia. Zespół nadal widzi poprzednią wersję.') ?></p><?php endif; ?>
        <label class="ep-field"><?= LcepText::t('Link do przekazania zespołowi') ?>
            <input class="input" id="ep-field-link" type="url" readonly value="<?= $h($share['url']) ?>">
        </label>
        <div class="ep-actions">
            <a class="btn" id="ep-field-open" href="<?= $h($share['url']) ?>"><?= LcepText::t('Otwórz widok terenowy') ?></a>
            <?php if (!empty($model['fieldScriptNonce'])): ?>
                <span class="ep-share-tools" id="ep-field-share-tools" hidden>
                    <button type="button" class="btn" id="ep-field-copy"><?= LcepText::t('Kopiuj link') ?></button>
                    <button type="button" class="btn" id="ep-field-native-share" hidden><?= LcepText::t('Udostępnij…') ?></button>
                </span>
            <?php endif; ?>
        </div>
        <?php if (!empty($model['fieldScriptNonce'])): ?>
            <p id="ep-field-share-status" class="ep-help" role="status"
                data-title="<?= LcepText::t('Trasa zespołu') ?>" data-copied="<?= LcepText::t('Skopiowano link.') ?>"
                data-selected="<?= LcepText::t('Link zaznaczony. Użyj polecenia Kopiuj na swoim urządzeniu.') ?>"></p>
            <script defer nonce="<?= $h($model['fieldScriptNonce']) ?>" src="<?= $h($model['assets']) ?>/field-share.js"></script>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($savedStops && (!$active || $changed)): ?>
        <form id="ep-field-publish" class="ep-share-form" method="post" action="<?= $h($model['fieldManageUrl']) ?>">
            <?= $fields('publish') ?>
            <?php if (!$active): ?>
                <p><?= LcepText::t('Zatwierdź zapisany plan dnia i przekaż zespołowi link. Po zalogowaniu uczestnicy otworzą nawigację i oznaczą odwiedzone miejsca.') ?></p>
                <label class="ep-field"><?= LcepText::t('ID kont LimeSurvey w zespole') ?>
                    <input class="input" name="recipients" value="<?= $h($recipientText('publish')) ?>" aria-describedby="ep-publish-team-help">
                </label>
                <p class="ep-help" id="ep-publish-team-help"><?= LcepText::t('Wpisz numery istniejących kont po przecinku. Pusta lista udostępnia trasę wyłącznie osobom z prawem edycji planera.') ?></p>
            <?php else: ?>
                <input type="hidden" name="recipients" value="<?= $h($recipients) ?>">
                <p><?= LcepText::t('Nowa wersja pojawi się pod dotychczasowym linkiem. Sprawdź zaznaczone wizyty po zmianie przystanków.') ?></p>
            <?php endif; ?>
            <button class="btn btn-primary" type="submit"><?= $active ? LcepText::t('Zatwierdź zmienioną trasę') : LcepText::t('Zatwierdź i udostępnij trasę') ?></button>
        </form>
    <?php endif; ?>
    <?php if ($active): ?>
        <form id="ep-field-team" class="ep-share-form" method="post" action="<?= $h($model['fieldManageUrl']) ?>">
            <?= $fields('team') ?>
            <label class="ep-field"><?= LcepText::t('ID kont LimeSurvey w zespole') ?>
                <input class="input" name="recipients" value="<?= $h($recipientText('team')) ?>" aria-describedby="ep-update-team-help">
            </label>
            <p class="ep-help" id="ep-update-team-help"><?= LcepText::t('Wpisz numery po przecinku. Usunięcie konta z listy odbiera mu dostęp terenowy. Osoby z prawem edycji planera zachowują dostęp.') ?></p>
            <button class="btn" type="submit"><?= LcepText::t('Zapisz skład zespołu') ?></button>
        </form>
        <form id="ep-field-revoke" class="ep-share-form" method="post" action="<?= $h($model['fieldManageUrl']) ?>">
            <?= $fields('revoke') ?>
            <button class="btn" type="submit" aria-describedby="ep-revoke-help"><?= LcepText::t('Wycofaj udostępnienie') ?></button>
            <p class="ep-help" id="ep-revoke-help"><?= LcepText::t('Dotychczasowy link do trasy przestanie działać.') ?></p>
        </form>
    <?php endif; ?>
</section>
