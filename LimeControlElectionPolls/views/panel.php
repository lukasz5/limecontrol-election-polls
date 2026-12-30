<?php
// SPDX-License-Identifier: GPL-2.0-or-later
/** @var array $model Populated by the permission-checked controller. */
$h = static function ($value) {
    return htmlspecialchars(is_scalar($value) ? (string) $value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$number = static function ($value, $precision = 0) {
    return is_numeric($value) ? LcepText::number($value, $precision) : '—';
};
$date = static function ($value) {
    return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) ? LcepText::date($value) : '—';
};
$period = static function ($start, $end) use ($date) {
    return $start === $end ? $date($start) : $date($start) . ' – ' . $date($end);
};
$url = $model['panelUrl'];
$csrf = static function () use ($model, $h) {
    return '<input type="hidden" name="' . $h($model['csrfName']) . '" value="' . $h($model['csrfToken']) . '">';
};
$config = $model['config'] ?? null;
$report = $model['report'] ?? null;
$canEdit = !empty($model['canEdit']);
$tab = $model['tab'] ?? 'report';
$tabs = ['report' => LcepText::t('Wyniki sondażu'), 'planner' => LcepText::t('Planer kampanii'), 'events' => LcepText::t('Wydarzenia kampanii'), 'history' => LcepText::t('Archiwum PKW')];
if (!empty($model['plannerOnly'])) {
    $tabs = ($model['canReadPlanner'] ?? true) ? ['planner' => LcepText::t('Planer kampanii')] : [];
} elseif ($model['canConfigure'] ?? $canEdit) {
    $tabs['setup'] = LcepText::t('Ustawienia fal');
}
if (!empty($model['canReadPlanner']) && $config) {
    if (!empty($model['isCampaign']) || ($model['country'] ?? 'PL') !== 'PL') {
        $tabs['history'] = ($model['country'] ?? 'PL') === 'PL' ? LcepText::t('Archiwum PKW') : LcepText::t('Wyniki wyborów');
    }
    $tabs['routes'] = LcepText::t('Trasy kampanii');
}
if (!empty($model['manageCampaign'])) {
    if (empty($model['hasWaves'])) $tabs['attach'] = LcepText::t('Podłącz fale sondażu');
    $tabs['members'] = LcepText::t('Dostęp do kampanii');
}
if (!empty($model['canReadCommittee'])) {
    $tabs += ['committee' => LcepText::t('Raport dla komitetu')];
}
if (!isset($tabs[$tab])) {
    $tab = 'report';
}
?><!doctype html>
<html lang="<?= LcepText::language() ?>" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= LcepText::t('{0} · Sondaże wyborcze', [$h($tabs[$tab])]) ?></title>
    <link rel="stylesheet" href="<?= $h($model['assets']) ?>/components.css">
    <link rel="stylesheet" href="<?= $h($model['assets']) ?>/panel.css">
</head>
<body>
<a href="#ep-main" class="ep-skip"><?= LcepText::t('Przejdź do treści') ?></a>
<header class="ep-header"><div class="ep-shell ep-masthead">
    <div><strong><?= LcepText::t('Sondaże wyborcze') ?></strong><span class="ep-brand">LimeControl</span></div>
    <a href="<?= $h($model['backUrl']) ?>"><?= !empty($model['plannerOnly']) || !empty($model['isCampaign']) ? LcepText::t('Wróć do listy planerów') : LcepText::t('Wróć do ankiety') ?></a>
</div></header>
<div class="ep-nav"><nav aria-label="<?= LcepText::t('Panel sondażu') ?>" class="ep-shell">
    <?php foreach ($tabs as $key => $label): ?>
        <a href="<?= $h($url(['tab' => $key])) ?>"<?= $key === $tab ? ' aria-current="page"' : '' ?>><?= $h($label) ?></a>
    <?php endforeach; ?>
    <?php if (!empty($model['electionMapUrl'])): ?><a href="<?= $h($model['electionMapUrl']) ?>"><?= LcepText::t('Mapa wyborów i kampanii') ?></a><?php endif; ?>
    <?php if (!empty($model['materialsUrl'])): ?><a href="<?= $h($model['materialsUrl']) ?>"><?= LcepText::t('Materiały kampanii') ?></a><?php endif; ?>
    <?php if (!empty($model['coordinationUrl'])): ?><a href="<?= $h($model['coordinationUrl']) ?>"><?= LcepText::t('Współpraca z centralą') ?></a><?php endif; ?>
    <?php if (empty($model['plannerOnly']) && !empty($model['exitUrl'])): ?><a href="<?= $h($model['exitUrl']) ?>"><?= LcepText::t('Exit poll') ?></a><?php endif; ?>
</nav></div>
<main id="ep-main" class="ep-shell" tabindex="-1">
    <?php if (!empty($model['error'])): ?><p class="alert alert-error ep-notice" role="alert"><?= $h($model['error']) ?></p><?php endif; ?>
    <?php if (!empty($model['notice'])): ?><p class="alert alert-success ep-notice" role="status"><?= $h($model['notice']) ?></p><?php endif; ?>
    <h1><?= $h($tabs[$tab]) ?></h1>
    <?php require __DIR__ . '/' . (!empty($model['countryArchive']) ? 'countryHistory' : (['routes'=>'plannerRoute','attach'=>'setup'][$tab] ?? $tab)) . '.php'; ?>
</main>
</body>
</html>
