<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once dirname(__DIR__) . '/src/FieldNavigation.php';
$h = static function ($value) { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
$field = $model['field'];
$stops = $field['stops'];
$total = count($stops);
$done = 0;
$next = null;
foreach ($stops as $index=>$stop) {
    if (!empty($stop['visited'])) ++$done;
    elseif ($next === null) $next = $index;
}
$parts = LcEpFieldNavigation::segments($stops);
$day = $field['day'];
$dayLabel = LcepText::date($day);
$name = static function ($stop) { return ($stop['label'] ?? '') !== '' ? $stop['label'] : $stop['location']; };
?><!doctype html>
<html lang="<?= LcepText::language() ?>" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="referrer" content="no-referrer">
    <title><?= LcepText::t('Trasa zespołu · {0} · LimeControl', [$h($dayLabel)]) ?></title>
    <link rel="stylesheet" href="<?= $h($model['assets']) ?>/components.css">
    <link rel="stylesheet" href="<?= $h($model['assets']) ?>/panel.css">
</head>
<body>
<a href="#ep-field-main" class="ep-skip"><?= LcepText::t('Przejdź do trasy') ?></a>
<header class="ep-header"><div class="ep-shell ep-masthead ep-field-shell"><strong><?= LcepText::t('LimeControl Elections') ?></strong>
    <a href="<?= $h($model['fieldUrl']) ?>"><?= LcepText::t('Odśwież postęp') ?></a></div></header>
<main class="ep-shell ep-field-shell" id="ep-field-main" tabindex="-1">
    <p class="ep-field-date"><?= LcepText::t('{0}{1}</time> · Początek trasy {2}', ['<time datetime="' . $h($day) . '">', $h($dayLabel), $h($field['departure'])]) ?></p>
    <h1><?= LcepText::t('Trasa zespołu') ?></h1>
    <p class="ep-field-campaign"><?= $h($field['title']) ?></p>
    <?php if (!empty($model['error'])): ?><p class="alert alert-error ep-notice" role="alert"><?= $h($model['error']) ?></p><?php endif; ?>
    <?php if (!empty($model['notice'])): ?><p class="alert alert-success ep-notice" role="status"><?= $h($model['notice']) ?></p><?php endif; ?>
    <section class="ep-section ep-field-summary" aria-labelledby="ep-field-progress">
        <h2 id="ep-field-progress"><?= LcepText::t('Odwiedzone przystanki {0} z {1}', [$done, $total]) ?></h2>
        <progress value="<?= $done ?>" max="<?= max(1, $total) ?>" aria-labelledby="ep-field-progress"></progress>
        <?php if ($next !== null): ?>
            <a id="ep-field-next" href="#ep-field-stop-<?= $next+1 ?>"><?= LcepText::t('Następny przystanek · {0}. {1}', [$next+1, $h($name($stops[$next]))]) ?></a>
        <?php else: ?><p><?= LcepText::t('Zespół odwiedził wszystkie przystanki.') ?></p><?php endif; ?>
    </section>

    <section id="ep-field-navigation" class="ep-section" aria-labelledby="ep-field-navigation-heading">
        <h2 id="ep-field-navigation-heading"><?= LcepText::t('Trasa w nawigacji') ?></h2>
        <?php if (count($parts)>1): ?><p><?= LcepText::t('Otwieraj kolejne odcinki po dotarciu do ostatniego przystanku poprzedniego odcinka.') ?></p><?php endif; ?>
        <ul class="ep-field-parts">
            <?php foreach ($parts as $part):
                $range = ($part['from']+1) . '–' . ($part['to']+1); ?>
                <li><?php if ($part['url']): ?>
                    <a href="<?= $h($part['url']) ?>" target="_blank" rel="noreferrer noopener"><?php if (count($parts)===1): ?><?= LcepText::t('Otwórz trasę w Google Maps') ?><?php else: ?><?= LcepText::t('Google Maps · przystanki {0}', [$h($range)]) ?><?php endif; ?></a>
                <?php else: ?><?= LcepText::t('Przystanki {0} · Użyj dojazdu lub adresu na karcie przystanku.', [$h($range)]) ?><?php endif; ?></li>
            <?php endforeach; ?>
        </ul>
    </section>

    <h2 id="ep-field-stops-heading"><?= LcepText::t('Przystanki') ?></h2>
    <ol id="ep-field-stops" class="ep-field-stops" aria-labelledby="ep-field-stops-heading">
        <?php foreach ($stops as $index=>$stop):
            $n = $index+1;
            $links = LcEpFieldNavigation::stopLinks($stop);
            $visited = !empty($stop['visited']); ?>
            <li id="ep-field-stop-<?= $n ?>" class="ep-section ep-field-stop<?= $visited ? ' ep-visited' : '' ?>">
                <div class="ep-stop-heading"><span class="ep-stop-number" aria-hidden="true"><?= $n ?></span>
                    <h3><?= $h($name($stop)) ?></h3></div>
                <?php if (($stop['label'] ?? '') !== '' && $stop['label'] !== $stop['location']): ?><p><?= $h($stop['location']) ?></p><?php endif; ?>
                <?php if (!empty($stop['time']) || !empty($stop['dwell'])): ?>
                    <p class="ep-stop-timing"><?php if (!empty($stop['time'])): ?><?= LcepText::t('Spotkanie {0}{1}</time>', ['<time datetime="' . $h($day.'T'.$stop['time']) . '">', $h($stop['time'])]) ?><?php endif; ?>
                        <?php if (!empty($stop['dwell'])): ?><?= LcepText::t('{0}Postój {1} min', [!empty($stop['time']) ? ' · ' : '', (int)$stop['dwell']]) ?><?php endif; ?></p>
                <?php endif; ?>
                <?php if (!empty($stop['event_title']) && $stop['event_title'] !== $name($stop)): ?><p><?= LcepText::t('Wydarzenie · {0}', [$h($stop['event_title'])]) ?></p><?php endif; ?>
                <div class="ep-stop-navigation">
                    <?php if ($links['google']): ?><a class="ep-field-directions" href="<?= $h($links['google']) ?>" target="_blank" rel="noreferrer noopener"><?= LcepText::t('Dojazd w Google Maps') ?></a><?php endif; ?>
                    <?php if ($links['apple']): ?><a href="<?= $h($links['apple']) ?>" target="_blank" rel="noreferrer noopener"><?= LcepText::t('Dojazd w Mapach Apple') ?></a><?php endif; ?>
                    <?php if (!$links['google'] && !$links['apple']): ?><span><?= LcepText::t('Wpisz adres przystanku w nawigacji.') ?></span><?php endif; ?>
                </div>
                <?php if ($visited): ?><p class="ep-status ep-visit-state"><?= LcepText::t('Odwiedzony') ?></p>
                <?php else: ?><form class="ep-field-visit" method="post" action="<?= $h($model['visitUrl']) ?>">
                    <input type="hidden" name="<?= $h($model['csrfName']) ?>" value="<?= $h($model['csrfToken']) ?>">
                    <input type="hidden" name="version" value="<?= (int)$field['version'] ?>">
                    <input type="hidden" name="stop_index" value="<?= $index ?>">
                    <button class="btn<?= $next === $index ? ' btn-primary' : '' ?>" type="submit"><?= LcepText::t('Oznacz jako odwiedzony') ?></button>
                </form><?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
</main>
</body>
</html>
