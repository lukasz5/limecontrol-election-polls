<?php
// SPDX-License-Identifier: GPL-2.0-or-later
$h = static function ($value) {
    return htmlspecialchars(is_scalar($value) ? (string)$value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
?><!doctype html>
<html lang="<?= LcepText::language() ?>" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= LcepText::t('Planery kampanii · Sondaże wyborcze') ?></title>
    <link rel="stylesheet" href="<?= $h($model['assets']) ?>/components.css">
    <link rel="stylesheet" href="<?= $h($model['assets']) ?>/panel.css">
</head>
<body>
<a class="ep-skip" href="#ep-main"><?= LcepText::t('Przejdź do treści') ?></a>
<header class="ep-header"><div class="ep-shell ep-masthead">
    <div><strong><?= LcepText::t('Sondaże wyborcze') ?></strong><span class="ep-brand">LimeControl</span></div>
    <a href="<?= $h($model['backUrl']) ?>"><?= LcepText::t('Wróć do panelu LimeSurvey') ?></a>
</div></header>
<main class="ep-shell" id="ep-main" tabindex="-1">
    <h1><?= LcepText::t('Planery kampanii') ?></h1>
    <a class="btn" href="<?= $h($model['coordinationUrl']) ?>"><?= LcepText::t('Centrale i zespoły') ?></a>
    <?php if ($model['error'] !== ''): ?><p class="alert alert-error" role="alert"><?= $h($model['error']) ?></p><?php endif; ?>
    <?php if ($model['canCreate']): ?>
    <form method="post" action="<?= $h($model['createUrl']) ?>" class="ep-section" id="ep-create-campaign" aria-labelledby="ep-create-heading">
        <h2 id="ep-create-heading"><?= LcepText::t('Nowa kampania') ?></h2>
        <input type="hidden" name="<?= $h($model['csrfName']) ?>" value="<?= $h($model['csrfToken']) ?>">
        <input type="hidden" name="request_id" value="<?= $h($model['input']['request_id'] ?? bin2hex(random_bytes(16))) ?>">
        <input type="hidden" name="area_country" value="<?= $h($model['country']) ?>">
        <div class="ep-actions">
            <label class="ep-field"><?= LcepText::t('Kraj kampanii') ?>
                <select class="select" name="country">
                    <?php foreach ($model['countries'] as $iso => $name): ?>
                        <option value="<?= $h($iso) ?>"<?= $iso === $model['country'] ? ' selected' : '' ?>><?= $h($name) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit" name="intent" value="choose_country" class="btn" formnovalidate><?= LcepText::t('Wczytaj obszary kraju') ?></button>
        </div>
        <div class="ep-grid">
            <label class="ep-field"><?= LcepText::t('Waluta budżetu') ?>
                <select class="select" name="currency">
                    <?php foreach (LcepCampaignCountries::currencies() as $iso): ?>
                        <option<?= ($model['input']['currency'] ?? LcepCampaignCountries::defaultCurrency($model['country'])) === $iso ? ' selected' : '' ?>><?= $h($iso) ?></option>
                    <?php endforeach; ?>
                </select>
                <small><?= LcepText::t('W tej walucie zespół będzie wpisywać wszystkie koszty.') ?></small>
            </label>
            <label class="ep-field"><?= LcepText::t('Nazwa kampanii') ?><input class="input" name="title" required maxlength="180" value="<?= $h($model['input']['title'] ?? '') ?>"></label>
            <label class="ep-field"><?= LcepText::t('Obszar kampanii · {0}', [$h($model['countries'][$model['country']])]) ?>
                <select class="select" name="area" required>
                    <?php foreach ($model['territories'] as $code => $name): ?>
                        <option value="<?= $h($code) ?>"<?= $code === ($model['input']['area'] ?? $model['country']) ? ' selected' : '' ?>><?= $h($name . ($code === $model['country'] ? '' : ' · ' . $code)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <button type="submit" class="btn btn-primary"><?= LcepText::t('Utwórz kampanię') ?></button>
    </form>
    <?php endif; ?>
    <div class="ep-section">
    <?php if ($model['projects']): ?>
        <ul class="ep-events">
        <?php foreach ($model['projects'] as $project): ?>
            <li><a href="<?= $h($project['url']) ?>"><?= $h($project['title']) ?></a>
                <div><small><?= $h($project['areaLabel']) ?> · <?php if (empty($project['campaign_id'])): ?><?= LcepText::t('Ankieta {0}', [(int)$project['sid']]) ?><?php else: ?><?= empty($project['wave1_sid']) ? LcepText::t('Bez podłączonych fal') : LcepText::t('Połączone dwie fale') ?><?php endif; ?></small></div>
            </li>
        <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <p><?= LcepText::t('Na tym koncie nie ma jeszcze kampanii. Właściciel istniejącej kampanii może udostępnić Ci jej planer.') ?></p>
    <?php endif; ?>
    </div>
</main>
</body>
</html>
