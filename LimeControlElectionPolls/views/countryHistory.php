<?php
// SPDX-License-Identifier: GPL-2.0-or-later
$archive = $model['countryArchive'];
$result = $archive['result'];
$archiveUrl = $url(['tab'=>'history', 'contest'=>$archive['contest']]);
parse_str((string)parse_url($archiveUrl, PHP_URL_QUERY), $routing);
?>
<p><strong><?= $h($config['title']) ?></strong> · <?= $h($model['scopeLabel']) ?></p>
<nav class="ep-actions" aria-label="<?= LcepText::t('Wybory i tury') ?>">
    <?php foreach ($archive['contests'] as $key=>$title):
        $query = ['tab'=>'history','contest'=>$key];
        if (isset(LcepCampaignCountries::areas($model['country'], $key)[$archive['area']])) $query['area'] = $archive['area'];
    ?>
        <a class="ep-year" href="<?= $h($url($query)) ?>"<?= $key === $archive['contest'] ? ' aria-current="page"' : '' ?>><?= $h($title) ?></a>
    <?php endforeach; ?>
</nav>
<form method="get" action="<?= $h($archiveUrl) ?>" class="ep-section">
    <?php foreach ($routing as $key=>$value): ?><input type="hidden" name="<?= $h($key) ?>" value="<?= $h($value) ?>"><?php endforeach; ?>
    <div class="ep-actions">
        <label class="ep-field"><?= LcepText::t('Obszar wyniku') ?>
            <select class="select" name="area"><?php foreach ($archive['areas'] as $code=>$name): ?>
                <option value="<?= $h($code) ?>"<?= $code === $archive['area'] ? ' selected' : '' ?>><?= $h($name) ?></option>
            <?php endforeach; ?></select>
        </label>
        <button class="btn" type="submit"><?= LcepText::t('Pokaż wyniki') ?></button>
    </div>
</form>
<section class="ep-section" id="ep-country-results">
    <h2><?= $h($archive['areas'][$archive['area']]) ?></h2>
    <?php if ($archive['fallback']): ?><p><?= LcepText::t('Archiwum dla wybranych wyborów nie zawiera obszaru kampanii. Poniżej wynik krajowy.') ?></p><?php endif; ?>
    <?php if (!empty($result['note'])): ?><p><?= $h($result['note']) ?></p><?php endif; ?>
    <div class="ep-scroll" tabindex="0" role="region" aria-label="<?= LcepText::t('Wyniki wyborów') ?>">
        <table class="table ep-table">
            <caption><?= $h($archive['contests'][$archive['contest']]) ?></caption>
            <thead><tr><?php foreach ($result['columns'] as $name): ?><th scope="col"><?= $h($name) ?></th><?php endforeach; ?></tr></thead>
            <tbody><?php foreach ($result['rows'] as $row): ?><tr>
                <?php foreach ($row as $i=>$cell): ?>
                    <?php if ($i === 0): ?><th scope="row"><?= $h($cell) ?></th><?php else: ?><td><?= $h($cell ?? '—') ?></td><?php endif; ?>
                <?php endforeach; ?>
            </tr><?php endforeach; ?></tbody>
        </table>
    </div>
    <p><a href="<?= $h($result['source']) ?>" rel="noreferrer noopener" target="_blank"><?= LcepText::t('Oficjalne źródło wyników') ?></a></p>
</section>
