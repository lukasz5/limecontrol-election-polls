<?php
// SPDX-License-Identifier: GPL-2.0-or-later
$formatDuration = static function ($seconds) {
    if ($seconds === null) {
        return LcepText::t('Brak danych');
    }
    $minutes = (int)ceil($seconds / 60);
    if ($minutes < 60) {
        return LcepText::t('{0} min', [$minutes]);
    }
    $rest = $minutes % 60;
    return $rest ? LcepText::t('{0} godz. {1} min', [intdiv($minutes, 60), $rest]) : LcepText::t('{0} godz.', [intdiv($minutes, 60)]);
};
$formatClock = static function ($seconds) {
    if ($seconds === null) {
        return LcepText::t('Brak danych');
    }
    $minutes = (int)ceil($seconds / 60);
    $days = intdiv($minutes, 1440);
    $time = sprintf('%02d:%02d', intdiv($minutes % 1440, 60), $minutes % 60);
    return $time . ($days ? ' ' . LcepText::t('(+{0} d.)', [$days]) : '');
};
$formatDistance = static function ($meters) use ($number) {
    if ($meters === null) {
        return LcepText::t('Brak danych');
    }
    return $meters > 0 && $meters < 1000
        ? $number(max(1, round($meters))) . ' m'
        : $number($meters / 1000, 1) . ' km';
};
$missing = $analysis['missing'];
$schedule = $analysis['schedule'];
$hasLocality = false;
foreach ($savedStops as $index=>$stop) {
    if (empty($stop['point']) && !in_array($index, $missing, true) && !preg_match('/^[+-]?\d/', trim($stop['location']))) {
        $hasLocality = true;
        break;
    }
}
$sourceRoad = $analysis['source'] === 'road';
$showTiles = !empty($analysis['tiles']);
$showMap = !empty($analysis['map']);
?>
<figure id="ep-route-map" class="ep-route-map">
    <figcaption><h3><?= LcepText::t('Mapa trasy · {0}', [$h(LcepCampaignCountries::names()[$country] ?? $country)]) ?></h3></figcaption>
    <?php if ($showMap): ?>
        <?= LcEpRouteMap::svg($analysis['map']) ?>
        <p class="ep-help"><?= LcepText::t('Zarys kartograficzny · {0}Natural Earth</a>. Numery wskazują kolejność przystanków.', ['<a href="https://www.naturalearthdata.com/about/terms-of-use/" rel="noreferrer noopener" target="_blank">']) ?></p>
        <?php if (empty($analysis['map']['road']) && !empty($analysis['map']['paths'])): ?><p class="ep-help"><?= LcepText::t('Linia przerywana łączy punkty w kolejności wizyt.') ?></p><?php endif; ?>
        <?php if ($hasLocality): ?><p class="ep-help"><?= LcepText::t('Dla rozpoznanej nazwy miejscowości mapa pokazuje punkt z rejestru {0}GeoNames</a> ({1}CC BY 4.0</a>). Wpisz współrzędne, aby wskazać dokładne miejsce spotkania.', ['<a href="https://www.geonames.org/" target="_blank" rel="noreferrer noopener">', '<a href="https://creativecommons.org/licenses/by/4.0/" target="_blank" rel="noreferrer noopener">']) ?></p><?php endif; ?>
        <?php foreach ($analysis['map']['markers'] as $marker): if (count($marker['numbers']) > 1): ?>
            <p class="ep-help"><?= LcepText::t('Wspólne położenie na mapie mają przystanki {0}.', [$h(implode(', ', $marker['numbers']))]) ?></p>
        <?php endif; endforeach; ?>
        <div class="ep-map-foot">
            <?php $toggleLabel = $showTiles ? LcepText::t('Pokaż mapę lokalną') : LcepText::t('Pokaż ulice z OpenStreetMap'); ?>
            <?php if ($sourceRoad && $canEdit): ?>
                <form method="post" action="<?= $h($model['routeTileToggleUrl']) ?>#ep-route-map">
                    <?= $csrf() ?>
                    <input type="hidden" name="route_date" value="<?= $h($day) ?>">
                    <input type="hidden" name="revision" value="<?= (int)$planner['revision'] ?>">
                    <input type="hidden" name="request_id" value="<?= $h(bin2hex(random_bytes(16))) ?>">
                    <input type="hidden" name="form_complete" value="1">
                    <button class="btn" type="submit" name="route_action" value="road"><?= $h($toggleLabel) ?></button>
                </form>
                <small><?= LcepText::t('Przy zmianie podkładu OSRM ponownie obliczy przejazd.') ?></small>
            <?php else:
                $tileQuery = ['tab'=>'routes','route_date'=>$day];
                if (!$showTiles) $tileQuery['map_tiles'] = '1'; ?>
                <a href="<?= $h($url($tileQuery)) ?>#ep-route-map"><?= $h($toggleLabel) ?></a>
            <?php endif; ?>
            <?php if ($showTiles): ?>
                <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noreferrer noopener"><?= LcepText::t('© OpenStreetMap contributors') ?></a>
            <?php else: ?>
                <small><?= LcepText::t('Po otwarciu mapy ulic OpenStreetMap otrzyma zakres widocznego obszaru.') ?></small>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ($missing): ?>
        <p class="ep-help"><?= LcepText::t('Brak lokalizacji na mapie dla przystanków') ?>
            <?php foreach (array_values($missing) as $i=>$index): ?><?= $i ? ', ' : '' ?><?php if ($canEdit && !$draft): ?><a href="#ep-route-row-<?= $index + 1 ?>"><?= $index + 1 ?></a><?php else: ?><?= $index + 1 ?><?php endif; ?><?php endforeach; ?>.
            <?php if ($canEdit): ?><?= LcepText::t('Uzupełnij ich współrzędne w formularzu.') ?><?php endif; ?>
        </p>
    <?php endif; ?>
</figure>
<?php if (!$savedStops) return; ?>
<section class="ep-route-results" id="ep-saved-schedule" aria-labelledby="ep-saved-heading">
    <h3 id="ep-saved-heading"><?= LcepText::t('Przejazd według zapisanej kolejności') ?></h3>
    <p class="ep-help"><?php if ($sourceRoad): ?><?= LcepText::t('Szacunek według sieci drogowej z serwera OSRM, bez bieżącego ruchu. {0}© OpenStreetMap contributors</a>', ['<a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noreferrer noopener">']) ?>
    <?php else: ?><?= LcepText::t('Szacunek orientacyjny zakłada odległość w linii prostej pomnożoną przez 1,30 i średnią prędkość 45 km/h.') ?><?php endif; ?></p>
    <?php require __DIR__ . '/routeSchedule.php'; ?>
</section>
<?php if (!empty($analysis['error'])): ?>
    <p class="alert alert-error ep-notice" role="alert"><?= $h($analysis['error']) ?></p>
<?php endif; ?>
<?php if ($canEdit && !$missing && count($savedStops) >= 2): ?>
    <form method="post" action="<?= $h($model['routeActionsUrl'] ?? $model['routeSaveUrl']) ?>#ep-route-analysis" id="ep-route-actions">
        <?= $csrf() ?>
        <input type="hidden" name="route_date" value="<?= $h($day) ?>">
        <input type="hidden" name="revision" value="<?= (int)$planner['revision'] ?>">
        <input type="hidden" name="request_id" value="<?= $h(bin2hex(random_bytes(16))) ?>">
        <input type="hidden" name="form_complete" value="1">
        <div class="ep-actions" id="ep-route-analysis">
            <button class="btn" type="submit" name="route_action" value="suggest"><?= LcepText::t('Zaproponuj kolejność przejazdu') ?></button>
            <?php if (!empty($analysis['roadAvailable'])): ?>
                <button class="btn" type="submit" name="route_action" value="road" aria-describedby="ep-road-help"><?= LcepText::t('Oblicz przejazd po drogach') ?></button>
            <?php endif; ?>
        </div>
        <?php if (!empty($analysis['roadAvailable'])): ?>
            <p class="ep-help" id="ep-road-help"><?= LcepText::t('Obliczenie przejazdu po drogach wysyła współrzędne przystanków do skonfigurowanego serwera OSRM.') ?></p>
        <?php endif; ?>
    </form>
<?php endif; ?>
<?php if (!empty($analysis['suggestion'])): $schedule = $analysis['suggestion']; ?>
    <section class="ep-route-results ep-proposal" id="ep-proposed-schedule" aria-labelledby="ep-proposed-heading">
        <h3 id="ep-proposed-heading"><?= LcepText::t('Proponowana kolejność przejazdu') ?></h3>
        <?php if ($schedule['changed']): ?>
            <?php if (!empty($analysis['proposalMap'])): ?>
                <figure class="ep-route-map"><figcaption><?= LcepText::t('Mapa proponowanego przejazdu') ?></figcaption>
                    <?= LcEpRouteMap::svg($analysis['proposalMap']) ?>
                </figure>
            <?php endif; ?>
            <?php require __DIR__ . '/routeSchedule.php'; ?>
            <?php if ($canEdit && $schedule['feasible'] === true && !empty($analysis['token'])): ?>
                <form method="post" action="<?= $h($model['routeSaveUrl']) ?>#ep-route" id="ep-route-apply">
                    <?= $csrf() ?>
                    <input type="hidden" name="route_date" value="<?= $h($day) ?>">
                    <input type="hidden" name="revision" value="<?= (int)$planner['revision'] ?>">
                    <input type="hidden" name="request_id" value="<?= $h(bin2hex(random_bytes(16))) ?>">
                    <input type="hidden" name="form_complete" value="1">
                    <input type="hidden" name="proposal_token" value="<?= $h($analysis['token']) ?>">
                    <button class="btn btn-primary" type="submit" name="route_action" value="apply"><?= LcepText::t('Zastosuj proponowaną kolejność') ?></button>
                </form>
            <?php endif; ?>
        <?php else: ?>
            <p><?= LcepText::t('Propozycja zachowuje zapisaną kolejność przystanków.') ?></p>
            <?php if ($schedule['feasible'] === false): ?><p><?= LcepText::t('Sprawdź godziny oznaczone spóźnieniem w planie przejazdu.') ?></p><?php endif; ?>
        <?php endif; ?>
    </section>
<?php endif; ?>
