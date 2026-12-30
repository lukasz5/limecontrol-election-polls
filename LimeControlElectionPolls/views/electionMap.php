<?php
// SPDX-License-Identifier: GPL-2.0-or-later
$h = static function ($value) { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
$pct = static function ($value) { return LcepText::number((float)$value, 2, ' ') . '%'; };
$colors = ['#e6f0f0','#b1d5d1','#65aba9','#217372','#074c50'];
$cuts = [10,25,50,75];
$band = static function ($v) use ($colors,$cuts) {
    if ($v === null) return '#d5d9dd';
    foreach ($cuts as $i=>$cut) if ($v < $cut) return $colors[$i];
    return $colors[4];
};
$buttons = ['both'=>LcepText::t('Wydarzenia i trasy'),'events'=>LcepText::t('Tylko wydarzenia'),'routes'=>LcepText::t('Tylko trasy'),'none'=>LcepText::t('Tylko wybory')];
?><!doctype html>
<html lang="<?= LcepText::language() ?>" data-theme="light"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?= LcepText::t('Mapa wyborów i kampanii · {0}', [$h($activity['title'])]) ?></title>
<link rel="stylesheet" href="<?= $h($assets) ?>/components.css"><link rel="stylesheet" href="<?= $h($assets) ?>/panel.css">
<link rel="stylesheet" href="<?= $h($assets) ?>/election-map.css"></head><body>
<a class="ep-skip" href="#ep-main"><?= LcepText::t('Przejdź do treści') ?></a>
<header class="ep-header"><div class="ep-shell ep-masthead"><div><strong><?= LcepText::t('LimeControl Elections') ?></strong></div>
<a href="<?= $h($back) ?>"><?= $isHq ? LcepText::t('Wróć do centrali') : LcepText::t('Wróć do planera') ?></a></div></header>
<main class="ep-shell" id="ep-main" tabindex="-1">
<h1><?= LcepText::t('Mapa wyborów i kampanii') ?></h1>
<p><?= $h($activity['title']) ?> · <?= $h(LcepCampaignCountries::names()[$country]) ?><?= $isHq ? ' ' . LcepText::t('· Zestawienia opublikowane przez sztaby') : '' ?></p>
<form id="ep-election-map-filter" class="ep-section" method="get" action="<?= $h(strtok($base,'?')) ?>">
<?php foreach ($hidden as $key=>$value): ?><input type="hidden" name="<?= $h($key) ?>" value="<?= $h($value) ?>"><?php endforeach; ?>
<input type="hidden" name="previous" value="<?= $h($contest) ?>">
<div class="ep-grid">
<label class="ep-field"><?= LcepText::t('Wybory') ?><select class="select" name="contest"><?php foreach ($contests as $key=>$name): ?><option value="<?= $h($key) ?>"<?= $key === $contest ? ' selected' : '' ?>><?= $h($name) ?></option><?php endforeach; ?></select></label>
<label class="ep-field"><?= LcepText::t('Obszar wyników') ?><select class="select" name="area"><?php foreach ($areas as $key=>$name): ?><option value="<?= $h($key) ?>"<?= $key === $area ? ' selected' : '' ?>><?= $h($name) ?></option><?php endforeach; ?></select></label>
<?php if ($metrics): ?><label class="ep-field"><?= $h($layer['metricLabel']) ?><select class="select" name="metric">
<option value=""><?= LcepText::t('Pokaż granice') ?></option><?php foreach (array_keys($metrics) as $key): ?><option value="<?= $h($key) ?>"<?= (string)$key === $metric ? ' selected' : '' ?>><?= $h(LcepText::t((string)$key)) ?></option><?php endforeach; ?></select></label><?php endif; ?>
<?php if ($isHq && $teams): ?>
<label class="ep-field"><?= LcepText::t('Sztab') ?><select class="select" name="team"><option value=""><?= LcepText::t('Wszystkie sztaby') ?></option>
<?php foreach ($teams as $id=>$teamTitle): ?><option value="<?= $h($id) ?>"<?= $teamId === (string)$id ? ' selected' : '' ?>><?= $h($teamTitle) ?></option><?php endforeach; ?></select></label>
<?php endif; ?>
<label class="ep-field"><?= LcepText::t('Aktywność na mapie') ?><select class="select" name="show"><?php foreach ($buttons as $key=>$name): ?><option value="<?= $key ?>"<?= $key === $show ? ' selected' : '' ?>><?= $name ?></option><?php endforeach; ?></select></label>
<label class="ep-field"><?= LcepText::t('Działania od') ?><input class="input" type="date" name="from" value="<?= $h($from) ?>"></label>
<label class="ep-field"><?= LcepText::t('Działania do') ?><input class="input" type="date" name="to" value="<?= $h($to) ?>"></label></div>
<div class="ep-actions"><button class="btn btn-primary"><?= LcepText::t('Pokaż na mapie') ?></button>
<?php if ($area !== $country): ?><a href="<?= $h($url($country)) ?>"><?= LcepText::t('Pokaż cały kraj') ?></a><?php endif; ?>
<a href="#ep-map-results"><?= LcepText::t('Wyniki liczbowe') ?></a><a href="#ep-map-activity"><?= LcepText::t('Działania sztabów') ?></a></div>
</form>
<section class="ep-section" aria-labelledby="ep-map-layer"><h2 id="ep-map-layer"><?= $h($layer['unit']) ?></h2>
<p><?= $h($contests[$contest]) ?>. <?= $h($layer['note']) ?></p>
<?php if (isset($features[$area])): ?>
<p class="ep-map-selection"><strong><?= $h($features[$area]['name']) ?></strong><?php if ($metric !== ''): ?>
 · <?= $h(LcepText::t($metric)) ?> · <?= isset($features[$area]['values'][$metric]) ? $pct($features[$area]['values'][$metric]) : LcepText::t('brak danych') ?><?php endif; ?></p><?php endif; ?>
<?php if ($area !== $country && !isset($features[$area])): ?>
<p><?= LcepText::t('{0}Tabela poniżej zawiera wyniki dla {1}.', [$focus ? LcepText::t('Mapa pokazuje powiązane jednostki wyborcze.') . ' ' : LcepText::t('Brakuje odrębnego kształtu dla wybranego obszaru.') . ' ', $h($areas[$area])]) ?></p><?php endif; ?>
<?php if ($area === $country && count($shape['regions']) > 1): ?><p class="ep-help"><?= LcepText::t('Aby zbliżyć wyspę lub terytorium poza widokiem głównym, wybierz jednostkę w polu „Obszar wyników”.') ?></p><?php endif; ?>
<p class="ep-map-controls" hidden>
<button class="btn" type="button" data-map-command="in"><?= LcepText::t('Przybliż') ?></button> <button class="btn" type="button" data-map-command="out"><?= LcepText::t('Oddal') ?></button>
<button class="btn" type="button" data-map-command="reset"><?= LcepText::t('Przywróć widok') ?></button>
<span><?= LcepText::t('Przesuwaj mapę przeciągnięciem lub strzałkami.') ?></span></p>
<svg id="ep-election-map" viewBox="0 0 720 400" tabindex="0" role="group" aria-labelledby="ep-map-title ep-map-desc" xmlns="http://www.w3.org/2000/svg">
<title id="ep-map-title"><?= $h($layer['unit'] . ' · ' . $contests[$contest]) ?></title>
<desc id="ep-map-desc"><?= LcepText::t('Wybierz obszar na mapie lub w formularzu, aby odczytać wyniki. Legenda i wykaz działań znajdują się pod mapą.') ?></desc>
<path d="<?= $h($canvas->path($shape['polygons'],true)) ?>" class="ep-country-shape" fill-rule="evenodd"/>
<?php foreach ($features as $code=>$feature):
    $value = $metric === '' ? null : ($feature['values'][$metric] ?? null);
    $title = $feature['name'] . ($metric === '' ? '' : ' · ' . LcepText::t($metric) . ' · ' . ($value === null ? LcepText::t('brak danych') : $pct($value)));
    $path = $canvas->path($feature['polygons']); ?>
<a href="<?= $h($url((string)$code)) ?>" aria-label="<?= $h($title) ?>" data-area="<?= $h($code) ?>"<?= $area === $code ? ' aria-current="true"' : '' ?>>
<title><?= $h($title) ?></title><path class="ep-vote-shape" d="<?= $h($path) ?>" fill="<?= $metric === '' ? '#e5eff0' : $band($value) ?>" fill-rule="evenodd"/>
</a>
<?php if (isset($eventAreas[$code])): ?><path class="ep-event-outline" d="<?= $h($path) ?>" fill="none" aria-hidden="true"/><?php endif; endforeach; ?>
<?php foreach ($routes as $route): $track = $canvas->route($route['stops']); ?>
<g class="ep-day-route"><title><?= $h($route['team'].' · '.$route['date']) ?></title>
<?php foreach ($track['lines'] as $points): ?><polyline points="<?= $h($points) ?>" fill="none"/><?php endforeach; ?>
<?php foreach ($track['markers'] as $marker): [$x,$y]=explode(',',$marker['xy']); ?><circle cx="<?= $h($x) ?>" cy="<?= $h($y) ?>" r="3"><title><?= $h($route['team'].' · '.$route['date'].' · '.$marker['label']) ?></title></circle><?php endforeach; ?></g><?php endforeach; ?>
<?php foreach ($events as $event): foreach ($event['points'] as $point): [$x,$y]=explode(',',$canvas->point($point)); ?>
<rect class="ep-campaign-event" x="<?= $h($x-3) ?>" y="<?= $h($y-3) ?>" width="6" height="6" transform="rotate(45 <?= $h($x.' '.$y) ?>)"><title><?= $h($event['team'].' · '.$event['start'].' · '.$event['title']) ?></title></rect>
<?php endforeach; endforeach; ?></svg>
<?php if ($metric !== ''): ?><p><strong><?= $h(LcepText::t($metric)) ?></strong> · <?= $h($layer['metricLabel']) ?></p>
<ul class="ep-map-legend" aria-label="<?= LcepText::t('Skala kolorów') ?>"><?php foreach ([LcepText::t('poniżej 10%'),LcepText::t('10 do poniżej 25%'),LcepText::t('25 do poniżej 50%'),LcepText::t('50 do poniżej 75%'),'75–100%',LcepText::t('brak danych')] as $i=>$label): ?>
<li><svg width="20" height="14" aria-hidden="true"><rect width="20" height="14" fill="<?= $colors[$i] ?? '#d5d9dd' ?>"/></svg> <?= $label ?></li><?php endforeach; ?></ul><?php endif; ?>
<p class="ep-map-key"><?php if ($show==='events' || $show==='both'): ?><span><?= LcepText::t('◆ Miejsce wydarzenia') ?></span><span><?= LcepText::t('┄ Obszar wydarzenia powiązany z jedną jednostką mapy') ?></span><?php endif; ?>
<?php if ($show==='routes' || $show==='both'): ?><span class="ep-route-key"><?= LcepText::t('●―● Przystanki w kolejności przejazdu') ?></span><?php endif; ?></p>
<p class="ep-source"><?= LcepText::t('{0} {1}Źródło granic</a>. Podkład kraju: Natural Earth.', [$h($layer['attribution']), '<a href="' . $h($layer['source']) . '" rel="noreferrer">']) ?></p>
</section>
<section id="ep-map-results" class="ep-section"><h2><?= LcepText::t('Wyniki · {0}', [$h($areas[$area])]) ?></h2>
<div class="ep-scroll"><table class="table ep-table"><caption><?= $h($contests[$contest]) ?></caption><thead><tr><?php foreach ($result['columns'] as $name): ?><th scope="col"><?= $h($name) ?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach ($result['rows'] as $row): ?><tr><?php foreach ($row as $index=>$cell): ?><?php if ($index === 0): ?><th scope="row"><?= $h($cell ?? '—') ?></th><?php else: ?><td><?= $h($cell ?? '—') ?></td><?php endif; endforeach; ?></tr><?php endforeach; ?></tbody></table></div>
<?php if (!empty($result['note'])): ?><p><?= $h($result['note']) ?></p><?php endif; ?>
<a href="<?= $h($result['source']) ?>" rel="noreferrer"><?= LcepText::t('Oficjalne źródło wyników') ?></a></section>
<section id="ep-map-activity" class="ep-section"><h2><?= LcepText::t('Działania w wybranym okresie') ?></h2>
<?php if ($unitActivity !== null && $show !== 'none'): ?>
<div id="ep-map-unit-activity"><h3><?= $h($areas[$area]) ?></h3>
<p><?php if ($show !== 'routes'): ?><?= LcepText::t('Wydarzenia: <strong>{0}</strong>', [count($unitActivity['events'])]) ?><?php endif; ?>
<?php if ($show === 'both'): ?> · <?php endif; ?>
<?php if ($show !== 'events'): ?><?= LcepText::t('Trasy z przystankiem: <strong>{0}</strong> · Przystanki w obszarze: <strong>{1}</strong>', [count($unitActivity['routes']), $unitActivity['stops']]) ?><?php endif; ?></p>
<?php if ($unitActivity['events'] || $unitActivity['routes']): ?><ul>
<?php foreach ($unitActivity['events'] as $event): ?><li><?= $h($event['start'].' · '.$event['title'].' · '.$event['team'].' ('.$event['basis'].')') ?></li><?php endforeach; ?>
<?php foreach ($unitActivity['routes'] as $route): ?><li><?= $h($route['date'].' · '.$route['team'].' · '.implode(', ', $route['names'])) ?></li><?php endforeach; ?></ul><?php endif; ?>
<p class="ep-help"><?= LcepText::t('Przystanki przypisano według współrzędnych i granic z mapy. Sam przejazd przez obszar nie wchodzi do liczby tras z przystankiem.') ?>

<?php if ($unitActivity['edgeStops']): ?><?= LcepText::t('Na linii granicy: {0}.', [$unitActivity['edgeStops']]) ?><?php endif; ?>
<?php if ($unitActivity['missingStops']): ?><?= LcepText::t('Bez współrzędnych w pokazanych trasach: {0}.', [$unitActivity['missingStops']]) ?><?php endif; ?></p></div>
<?php if ($events || $routes): ?><h3><?= LcepText::t('Wszystkie działania w tym okresie') ?></h3><?php endif; endif; ?>
<?php if (!$events && !$routes): ?><p><?= LcepText::t('Brak działań do pokazania przy obecnym wyborze.') ?></p><?php endif; ?>
<?php if ($events): ?><h3><?= LcepText::t('Wydarzenia') ?></h3><ul><?php foreach ($events as $event): ?>
<li><strong><?= $h($event['title']) ?></strong> · <?= $h($event['team']) ?> · <?= $h($event['start']) ?><?= $event['start']!==$event['end'] ? ' – '.$h($event['end']) : '' ?>
<?php if (!empty($event['area'])): ?> · <?= $h(LcepCampaignCountries::label($country,$event['area'])) ?><?php endif; ?>
<?php if ($event['unit'] !== null): ?> <?= LcepText::t('· Obszar kalendarza: {0}{1}</a>', ['<a href="' . $h($url($event['unit'])) . '">', $h($features[$event['unit']]['name'])]) ?><?php endif; ?>
<?php if (!$event['points']): ?> <?= LcepText::t('· Bez współrzędnych miejsca') ?><?php endif; ?></li>
<?php endforeach; ?></ul><?php endif; ?>
<?php if ($routes): ?><h3><?= LcepText::t('Trasy') ?></h3><?php foreach ($routes as $route): ?>
<h4><?= $h($route['date'].' · '.$route['team']) ?></h4><ol><?php foreach ($route['stops'] as $stop): ?><li><?= $h($stop['label']) ?><?= $stop['point']===null ? ' ' . LcepText::t('· Bez współrzędnych') : '' ?></li><?php endforeach; ?></ol>
<?php endforeach; endif; ?></section></main><script nonce="<?= $h($nonce) ?>" src="<?= $h($assets) ?>/election-map.js"></script></body></html>
