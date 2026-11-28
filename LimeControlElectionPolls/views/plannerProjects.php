<?php
// SPDX-License-Identifier: GPL-2.0-or-later
$h = static function ($value) {
    return htmlspecialchars(is_scalar($value) ? (string)$value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
?><!doctype html>
<html lang="pl" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Planery kampanii · Sondaże wyborcze</title>
    <link rel="stylesheet" href="<?= $h($model['assets']) ?>/components.css">
    <link rel="stylesheet" href="<?= $h($model['assets']) ?>/panel.css">
</head>
<body>
<a class="ep-skip" href="#ep-main">Przejdź do treści</a>
<header class="ep-header"><div class="ep-shell ep-masthead">
    <div><strong>Sondaże wyborcze</strong><span class="ep-brand">LimeControl</span></div>
    <a href="<?= $h($model['backUrl']) ?>">Wróć do panelu LimeSurvey</a>
</div></header>
<main class="ep-shell" id="ep-main" tabindex="-1">
    <h1>Planery kampanii</h1>
    <a class="btn" href="<?= $h($model['coordinationUrl']) ?>">Centrale i zespoły</a>
    <?php if ($model['error'] !== ''): ?><p class="alert alert-error" role="alert"><?= $h($model['error']) ?></p><?php endif; ?>
    <?php if ($model['canCreate']): ?>
    <form method="post" action="<?= $h($model['createUrl']) ?>" class="ep-section" id="ep-create-campaign" aria-labelledby="ep-create-heading">
        <h2 id="ep-create-heading">Nowa kampania</h2>
        <input type="hidden" name="<?= $h($model['csrfName']) ?>" value="<?= $h($model['csrfToken']) ?>">
        <input type="hidden" name="request_id" value="<?= $h($model['input']['request_id'] ?? bin2hex(random_bytes(16))) ?>">
        <input type="hidden" name="area_country" value="<?= $h($model['country']) ?>">
        <div class="ep-actions">
            <label class="ep-field">Kraj kampanii
                <select class="select" name="country">
                    <?php foreach ($model['countries'] as $iso => $name): ?>
                        <option value="<?= $h($iso) ?>"<?= $iso === $model['country'] ? ' selected' : '' ?>><?= $h($name) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit" name="intent" value="choose_country" class="btn" formnovalidate>Wczytaj obszary kraju</button>
        </div>
        <div class="ep-grid">
            <label class="ep-field">Waluta budżetu
                <select class="select" name="currency">
                    <?php foreach (LcepCampaignCountries::currencies() as $iso): ?>
                        <option<?= ($model['input']['currency'] ?? LcepCampaignCountries::defaultCurrency($model['country'])) === $iso ? ' selected' : '' ?>><?= $h($iso) ?></option>
                    <?php endforeach; ?>
                </select>
                <small>W tej walucie zespół będzie wpisywać wszystkie koszty.</small>
            </label>
            <label class="ep-field">Nazwa kampanii<input class="input" name="title" required maxlength="180" value="<?= $h($model['input']['title'] ?? '') ?>"></label>
            <label class="ep-field">Obszar kampanii · <?= $h($model['countries'][$model['country']]) ?>
                <select class="select" name="area" required>
                    <?php foreach ($model['territories'] as $code => $name): ?>
                        <option value="<?= $h($code) ?>"<?= $code === ($model['input']['area'] ?? $model['country']) ? ' selected' : '' ?>><?= $h($name . ($code === $model['country'] ? '' : ' · ' . $code)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <button type="submit" class="btn btn-primary">Utwórz kampanię</button>
    </form>
    <?php endif; ?>
    <div class="ep-section">
    <?php if ($model['projects']): ?>
        <ul class="ep-events">
        <?php foreach ($model['projects'] as $project): ?>
            <li><a href="<?= $h($project['url']) ?>"><?= $h($project['title']) ?></a>
                <div><small><?= $h($project['areaLabel']) ?> · <?php if (empty($project['campaign_id'])): ?>Ankieta <?= (int)$project['sid'] ?><?php else: ?><?= empty($project['wave1_sid']) ? 'Bez podłączonych fal' : 'Połączone dwie fale' ?><?php endif; ?></small></div>
            </li>
        <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <p>Na tym koncie nie ma jeszcze kampanii. Właściciel istniejącej kampanii może udostępnić Ci jej planer.</p>
    <?php endif; ?>
    </div>
</main>
</body>
</html>
