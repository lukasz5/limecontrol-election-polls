<?php
// SPDX-License-Identifier: GPL-2.0-or-later
$shape = LcEpRouteMap::country($country);
$coordinateView = $analysis['map']['view'] ?? $shape['view'];
?>
<fieldset id="ep-route-point-picker" class="ep-section" hidden
    data-shape="<?= $h(json_encode($shape, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>"
    data-view="<?= $h(json_encode($coordinateView, JSON_THROW_ON_ERROR)) ?>" data-tiles="<?= !empty($analysis['tiles']) ? '1' : '0' ?>">
    <legend><?= LcepText::t('Wskaż przystanek na mapie') ?></legend>
    <div class="ep-grid">
        <label class="ep-field"><?= LcepText::t('Przystanek do ustawienia') ?>
            <select class="select" id="ep-map-target"><?php foreach ($rows as $index=>$row): ?>
                <option value="<?= $index ?>"><?= LcepText::t('Przystanek {0}{1}', [$index + 1, empty($row['location']) ? '' : ' · '.$h($row['location'])]) ?></option>
            <?php endforeach; ?></select>
        </label>
        <label class="ep-field"><?= LcepText::t('Obszar mapy') ?>
            <select class="select" id="ep-map-region">
                <option value=""><?= LcepText::t('Widok trasy') ?></option>
                <option value="country"><?= $h(LcepCampaignCountries::names()[$country] ?? $country) ?></option>
                <?php if (count($shape['regions']) > 1): foreach ($shape['regions'] as $key=>$region): ?>
                    <option value="<?= $h($key) ?>"><?= $h($region['name']) ?></option>
                <?php endforeach; endif; ?>
            </select>
        </label>
    </div>
    <p id="ep-map-instructions"><?= LcepText::t('Kliknij miejsce, aby ustawić celownik. Strzałki na klawiaturze przesuwają mapę, klawisze + i − zmieniają skalę. Zatwierdź celownik przyciskiem poniżej.') ?></p>
    <div class="ep-actions">
        <button class="btn" type="button" data-map-action="in"><?= LcepText::t('Przybliż') ?></button>
        <button class="btn" type="button" data-map-action="out"><?= LcepText::t('Oddal') ?></button>
        <button class="btn" type="button" data-map-action="north" aria-label="<?= LcepText::t('Przesuń na północ') ?>">↑</button>
        <button class="btn" type="button" data-map-action="west" aria-label="<?= LcepText::t('Przesuń na zachód') ?>">←</button>
        <button class="btn" type="button" data-map-action="east" aria-label="<?= LcepText::t('Przesuń na wschód') ?>">→</button>
        <button class="btn" type="button" data-map-action="south" aria-label="<?= LcepText::t('Przesuń na południe') ?>">↓</button>
    </div>
    <figure class="ep-route-map">
        <svg id="ep-coordinate-map" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 720 400" width="100%" tabindex="0"
            aria-label="<?= LcepText::t('Wybór lokalizacji przystanku') ?>" aria-describedby="ep-map-instructions">
            <rect width="720" height="400" fill="#edf2f5"/>
            <g data-map-layer="land" fill="#f6f5e9" fill-rule="evenodd" stroke="#88998e" stroke-width="1.5"></g>
            <g data-map-layer="tiles"></g>
            <g data-map-layer="pins"></g>
            <path d="M345 200h30M360 185v30" stroke="white" stroke-width="5"/>
            <path d="M345 200h30M360 185v30" stroke="#a22b15" stroke-width="2"/>
        </svg>
        <figcaption><?= LcepText::t('Celownik wskazuje wybrane współrzędne. Numerowane punkty pokazują pozycje wpisane w formularzu.') ?>
            <?php if (!empty($analysis['tiles'])): ?><a href="https://www.openstreetmap.org/copyright" rel="noreferrer noopener" target="_blank"><?= LcepText::t('© OpenStreetMap contributors') ?></a>
            <?php else: ?><?= LcepText::t('Zarys · Natural Earth. Podkład ulic można włączyć nad formularzem przed edycją.') ?><?php endif; ?>
        </figcaption>
    </figure>
    <p aria-live="polite" id="ep-map-status" data-target="<?= LcepText::t('Celownik WGS84 · {point} · powiększenie {zoom}') ?>"
        data-filled="<?= LcepText::t('Uzupełniono przystanek {stop} · {point}. Zapisz trasę, aby utrwalić zmianę.') ?>"></p>
    <button class="btn" type="button" id="ep-map-confirm"><?= LcepText::t('Wpisz współrzędne celownika do przystanku') ?></button>
</fieldset>
<script defer nonce="<?= $h($model['fieldScriptNonce']) ?>" src="<?= $h($model['assets']) ?>/route-map-picker.js"></script>
