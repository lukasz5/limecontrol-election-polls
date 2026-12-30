<?php
// SPDX-License-Identifier: GPL-2.0-or-later
$planner = $model['planner'] ?? null;
if (!$planner): ?>
    <p><?= LcepText::t('Wybierz kampanię, aby otworzyć jej trasy.') ?></p>
<?php return; endif;
$day = $planner['route_day'];
$country = $planner['country'] ?? 'PL';
$savedStops = $planner['route_stops'];
$draft = $model['routeInput'] ?? [];
$analysis = $model['routeAnalysis'] ?? null;
$candidates = $model['routeCandidates'] ?? null;
$geocodeAvailable = !empty($analysis['geocodeAvailable']) || !empty($model['geocodeAvailable']);
$departure = $draft['departure'] ?? $planner['route_departure'] ?? $analysis['departure'] ?? '08:00';
$routeUrl = $url(['tab'=>'routes']);
parse_str((string)parse_url($routeUrl, PHP_URL_QUERY), $routeQuery);
$slots = filter_var($model['routeSlots'] ?? null, FILTER_VALIDATE_INT,
    ['options'=>['min_range'=>1, 'max_range'=>LcEpCampaignRoute::MAX_STOPS]]);
$slots = $slots ?: ($savedStops ? 1 : 3);
$events = array_column($planner['events'], null, 'id');
$available = array_filter($events, static function ($event) use ($day) {
    return $event['start'] <= $day && $day <= $event['end'];
});
?>
<p class="ep-committee-context"><strong><?= $h($planner['title']) ?></strong></p>
<form class="ep-section" method="get" action="<?= $h($routeUrl) ?>" id="ep-route-picker">
    <?php foreach ($routeQuery as $name=>$value): ?>
        <input type="hidden" name="<?= $h($name) ?>" value="<?= $h($value) ?>">
    <?php endforeach; ?>
    <div class="ep-grid">
        <label class="ep-field"><?= LcepText::t('Dzień trasy') ?>
            <input class="input" type="date" name="route_date" value="<?= $h($day) ?>" min="1900-01-01" max="9998-12-31" required>
        </label>
        <?php if ($canEdit): ?><label class="ep-field"><?= LcepText::t('Liczba pól na nowe przystanki') ?>
            <input class="input" type="number" name="route_slots" value="<?= (int)$slots ?>" min="1" max="<?= LcEpCampaignRoute::MAX_STOPS ?>" required>
        </label><?php endif; ?>
    </div>
    <button class="btn" type="submit"><?= LcepText::t('Pokaż trasę') ?></button>
    <?php if ($canEdit): ?><p class="ep-help"><?= LcepText::t('Wybierz dzień i liczbę pól przed edycją. W rozpoczętym formularzu użyj przycisku „Dodaj kolejny przystanek”, aby zachować wpisane dane.') ?></p><?php endif; ?>
</form>
<?php if ($planner['route_days']): ?>
<nav class="ep-actions" aria-label="<?= LcepText::t('Zapisane trasy') ?>">
    <strong><?= LcepText::t('Zapisane dni') ?></strong>
    <?php foreach ($planner['route_days'] as $savedDay): ?>
        <a href="<?= $h($url(['tab'=>'routes', 'route_date'=>$savedDay])) ?>#ep-route"<?= $savedDay === $day ? ' aria-current="date"' : '' ?>><?= $h($date($savedDay)) ?></a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>
<?php if (!empty($model['campaignMap'])):
    $overview = $model['campaignMap'];
    $dayLinks = [];
    foreach ($overview['days'] as $item) {
        $link = ['url'=>$url(['tab'=>'routes','route_date'=>$item['day']]).'#ep-route', 'name'=>$date($item['day'])];
        for ($i=$item['first']; $i<=$item['last']; ++$i) $dayLinks[$i] = $link;
    } ?>
<section class="ep-section" id="ep-campaign-map" aria-labelledby="ep-campaign-map-title">
    <h2 id="ep-campaign-map-title"><?= LcepText::t('Mapa wszystkich dni kampanii') ?></h2>
    <figure class="ep-route-map">
        <?= LcEpRouteMap::svg($overview['map'], $dayLinks, LcepText::t('Mapa przystanków ze wszystkich zapisanych dni')) ?>
        <figcaption><?= LcepText::t('Numery odpowiadają przystankom ze znanym położeniem. Znak + oznacza wspólną lokalizację.') ?></figcaption>
    </figure>
    <ul><?php foreach ($overview['days'] as $item): ?>
        <li><a href="<?= $h($url(['tab'=>'routes','route_date'=>$item['day']])) ?>#ep-route"><?= $h($date($item['day'])) ?></a>
            <?php $mapped = $item['last'] - $item['first'] + 1; ?>
            <?= LcepText::t('· {0} z {1} na mapie', [$mapped, $item['total']]) ?><?php if ($mapped): ?> (<?= $item['first'] ?><?= $mapped > 1 ? '–'.$item['last'] : '' ?>)<?php endif; ?></li>
    <?php endforeach; ?></ul>
</section>
<?php elseif ($planner['route_days']): ?>
    <p><a class="btn" href="<?= $h($url(['tab'=>'routes','route_date'=>$day,'campaign_map'=>'1'])) ?>#ep-campaign-map"><?= LcepText::t('Pokaż mapę wszystkich dni kampanii') ?></a></p>
<?php endif; ?>
<section class="ep-section" id="ep-route" aria-labelledby="ep-route-title">
    <h2 id="ep-route-title"><?= LcepText::t('Trasa na {0}', [$h($date($day))]) ?></h2>
    <?php if ($analysis) { require __DIR__ . '/routeAnalysis.php'; } ?>
    <?php if ($savedStops): ?>
        <h3><?= LcepText::t('Adresy i wydarzenia') ?></h3>
        <ol class="ep-events" id="ep-route-stops">
        <?php foreach ($savedStops as $index=>$stop):
            $event = $available[$stop['event_id']] ?? null;
            $mapUrl = $index === 0
                ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($stop['point'] ?? $stop['location'])
                : 'https://www.google.com/maps/dir/?' . http_build_query([
                    'api'=>1, 'origin'=>$savedStops[$index-1]['point'] ?? $savedStops[$index-1]['location'], 'destination'=>$stop['point'] ?? $stop['location'],
                ], '', '&', PHP_QUERY_RFC3986);
            ?>
            <li>
                <div><strong><?= $index + 1 ?>. <?= $h($stop['location']) ?></strong>
                    <?php if ($stop['time'] !== ''): ?> · <time datetime="<?= $h($day . 'T' . $stop['time']) ?>"><?= $h($stop['time']) ?></time><?php endif; ?>
                </div>
                <?php if ($stop['label'] !== ''): ?><div><?= $h($stop['label']) ?></div><?php endif; ?>
                <?php if (strlen($mapUrl) <= 2048): ?><div><a href="<?= $h($mapUrl) ?>" target="_blank" rel="noreferrer noopener"><?= $index === 0 ? LcepText::t('Pokaż miejsce w Google Maps') : LcepText::t('Dojazd z poprzedniego przystanku w Google Maps') ?></a></div><?php endif; ?>
                <?php if ($event): ?><div><?= LcepText::t('Wydarzenie · {0}{1}</a>', ['<a href="' . $h($url(['tab'=>'planner','month'=>substr($day,0,7)])) . '#ep-planner-item-event-' . $h($event['id']) . '">', $h($event['title'])]) ?></div><?php endif; ?>
            </li>
        <?php endforeach; ?>
        </ol>
    <?php else: ?><p><?= LcepText::t('Na ten dzień nie zapisano jeszcze przystanków.') ?></p><?php endif; ?>
</section>
<?php if (!$canEdit) { return; }
if (!empty($model['fieldManageUrl']) && ($savedStops || !empty($model['fieldShare']['active']))) {
    require __DIR__ . '/fieldShare.php';
}
$rows = [];
if ($draft && is_array($draft['stops'] ?? null)) {
    $rows = array_values(array_filter(array_slice($draft['stops'], 0, LcEpCampaignRoute::MAX_STOPS), 'is_array'));
}
if (!$rows) {
    foreach ($savedStops as $index=>$stop) {
        $rows[] = $stop + ['position'=>$index + 1, 'existing'=>'1'];
    }
    $count = min(LcEpCampaignRoute::MAX_STOPS, count($rows) + $slots);
    while (count($rows) < $count) {
        $rows[] = ['position'=>count($rows) + 1];
    }
}
?>
<form class="ep-section" id="ep-route-form" method="post" action="<?= $h($model['routeSaveUrl']) ?>" aria-labelledby="ep-route-edit-title">
    <?= $csrf() ?>
    <input type="hidden" name="route_date" value="<?= $h($day) ?>">
    <input type="hidden" name="request_id" value="<?= $h($draft['request_id'] ?? bin2hex(random_bytes(16))) ?>">
    <input type="hidden" name="revision" value="<?= $h($draft['revision'] ?? $planner['revision']) ?>">
    <!-- Pressing Enter in an input must never trigger an external address lookup. -->
    <button type="submit" hidden tabindex="-1"><?= LcepText::t('Zapisz trasę') ?></button>
    <h2 id="ep-route-edit-title"><?= LcepText::t('Zaplanuj przystanki') ?></h2>
    <p><?= LcepText::t('Wybierz punkt startowy jako pierwszy przystanek. Przy spotkaniach o stałej porze podaj godzinę rozpoczęcia. Czas postoju obejmuje spotkanie i przygotowanie do dalszej drogi.') ?></p>
    <label class="ep-field ep-departure"><?= LcepText::t('Początek trasy') ?>
        <input class="input" type="time" name="departure" value="<?= $h($departure) ?>" required>
    </label>
    <p class="ep-help" id="ep-address-lookup-help"><?= LcepText::t('Wpisane współrzędne wyznaczają pozycję na mapie. Przy zmianie miejsca zaktualizuj także współrzędne.') ?><?php if ($geocodeAvailable): ?> <?= LcepText::t('Wyszukanie w GUGiK wysyła adres wybranego przystanku do Geoportalu.') ?><?php endif; ?></p>
    <?php if (!empty($model['fieldScriptNonce'])) { require __DIR__ . '/routePointPicker.php'; } ?>
    <?php foreach ($rows as $index=>$row):
        $field = 'stops[' . $index . ']'; ?>
        <fieldset class="ep-section" id="ep-route-row-<?= $index + 1 ?>">
            <legend><?= LcepText::t('Przystanek {0}', [$index + 1]) ?></legend>
            <div class="ep-grid">
                <label class="ep-field"><?= LcepText::t('Miejscowość lub adres') ?>
                    <input class="input" name="<?= $field ?>[location]" maxlength="300" value="<?= $h($row['location'] ?? '') ?>">
                </label>
                <label class="ep-field"><?= LcepText::t('Współrzędne na mapie') ?>
                    <input class="input" name="<?= $field ?>[point]" maxlength="64" placeholder="<?= LcepText::t('szerokość, długość') ?>"
                        value="<?= $h($row['point'] ?? '') ?>">
                </label>
                <label class="ep-field"><?= LcepText::t('Kolejność') ?>
                    <input class="input" name="<?= $field ?>[position]" type="number" min="1" max="999" value="<?= $h($row['position'] ?? $index + 1) ?>">
                </label>
                <label class="ep-field"><?= LcepText::t('Godzina spotkania') ?>
                    <input class="input" name="<?= $field ?>[time]" type="time" value="<?= $h($row['time'] ?? '') ?>">
                </label>
                <label class="ep-field"><?= LcepText::t('Czas postoju w minutach') ?>
                    <input class="input" type="number" name="<?= $field ?>[dwell]" min="0" max="1440" value="<?= $h($row['dwell'] ?? '') ?>">
                </label>
                <label class="ep-field"><?= LcepText::t('Nazwa przystanku (opcjonalnie)') ?>
                    <input class="input" name="<?= $field ?>[label]" maxlength="180" value="<?= $h($row['label'] ?? '') ?>">
                </label>
                <label class="ep-field"><?= LcepText::t('Powiązane wydarzenie') ?>
                    <select class="select" name="<?= $field ?>[event_id]">
                        <option value=""><?= LcepText::t('Bez powiązania') ?></option>
                        <?php foreach ($available as $event): ?>
                            <option value="<?= $h($event['id']) ?>"<?= ($row['event_id'] ?? '') === $event['id'] ? ' selected' : '' ?>><?= $h($event['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <?php if ($geocodeAvailable): ?><div class="ep-actions">
                <button class="btn" type="submit" name="locate_index" value="<?= $index ?>" formnovalidate
                    formaction="<?= $h($model['routeSaveUrl']) ?>#ep-route-row-<?= $index + 1 ?>"
                    aria-describedby="ep-address-lookup-help"><?= LcepText::t('Szukaj adresu w GUGiK') ?></button>
            </div><?php endif; ?>
            <?php if ($candidates && $candidates['index'] === $index): ?>
                <div class="ep-route-matches">
                    <?php if ($candidates['choices']): ?>
                        <p><?= LcepText::t('Wybierz lokalizację przystanku {0}.', [$index + 1]) ?></p>
                        <input type="hidden" name="candidate_index" value="<?= $index ?>">
                        <?php foreach ($candidates['choices'] as $choice):
                            $point = $choice['lat'] . ', ' . $choice['lon']; ?>
                            <button class="btn" type="submit" name="geocoded_point" value="<?= $h($point) ?>" formnovalidate
                                formaction="<?= $h($model['routeSaveUrl']) ?>#ep-route-row-<?= $index + 1 ?>">
                                <?= $h($choice['label']) ?> (<?= $h($point) ?>)
                            </button>
                        <?php endforeach; ?>
                    <?php else: ?><p><?= LcepText::t('Brak pasującej lokalizacji. Doprecyzuj adres lub wpisz współrzędne.') ?></p><?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if (!empty($row['existing'])): ?>
                <input type="hidden" name="<?= $field ?>[existing]" value="1">
                <label><input type="checkbox" name="<?= $field ?>[remove]" value="1"<?= ($row['remove'] ?? '') === '1' ? ' checked' : '' ?>> <?= LcepText::t('Usuń ten przystanek') ?></label>
            <?php endif; ?>
        </fieldset>
    <?php endforeach; ?>
    <input type="hidden" name="form_complete" value="1">
    <div class="ep-actions"><button class="btn btn-primary" type="submit"><?= LcepText::t('Zapisz trasę') ?></button>
        <?php if (count($rows) < LcEpCampaignRoute::MAX_STOPS): ?>
            <button class="btn" type="submit" name="route_action" value="add" formnovalidate
                formaction="<?= $h($model['routeSaveUrl']) ?>#ep-route-row-<?= count($rows) + 1 ?>"><?= LcepText::t('Dodaj kolejny przystanek') ?></button>
        <?php endif; ?>
        <?php if ($draft): ?><a href="<?= $h($url(['tab'=>'routes', 'route_date'=>$day])) ?>#ep-route"><?= LcepText::t('Wczytaj aktualną trasę') ?></a><?php endif; ?>
    </div>
</form>
