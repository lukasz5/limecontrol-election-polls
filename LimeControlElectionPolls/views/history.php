<?php
// SPDX-License-Identifier: GPL-2.0-or-later
$year = (int) $model['year'];
$organ = $model['organ'] ?? 'sejmik';
?>
<nav class="ep-actions" aria-label="<?= LcepText::t('Rodzaj wyborów') ?>">
    <?php foreach (LcepText::map(LcepLocalArchive::ORGANS) as $key => $label):
        $supported = $key === 'sejmik' ? LcepPkwCatalog::years() : LcepLocalArchive::years($key);
        $targetYear = in_array($year, $supported, true) ? $year : max($supported);
    ?>
        <a class="ep-year" href="<?= $h($url(['tab'=>'history','year'=>$targetYear,'organ'=>$key])) ?>"<?= $key === $organ ? ' aria-current="page"' : '' ?>><?= $h($label) ?></a>
    <?php endforeach; ?>
</nav>
<?php
if ($organ !== 'sejmik') {
    require __DIR__ . '/localHistory.php';
    return;
}
$area = $model['area'] ?? null;
$meta = $model['metadata'] ?? [];
$levels = ['kraj' => LcepText::t('Kraj'), 'wojewodztwo' => LcepText::t('Województwo'), 'powiat' => LcepText::t('Powiat lub miasto na prawach powiatu'), 'gmina' => LcepText::t('Gmina'), 'obwod' => LcepText::t('Obwód'), 'okreg' => LcepText::t('Okręg'), 'dzielnica' => LcepText::t('Dzielnica')];
$historyUrl = static function ($y, $code) use ($url) {
    return $url(['tab' => 'history', 'year' => $y, 'area' => $code]);
};
?>
<p><?= LcepText::t('Oficjalne wyniki wyborów do sejmików województw.') ?></p>
<nav class="ep-actions" aria-label="<?= LcepText::t('Rok wyborów') ?>"><strong><?= LcepText::t('Wybory') ?></strong>
    <?php foreach ($model['years'] as $y):
        $currentYear = (int) $y === $year;
        $yearArea = $currentYear && $area ? $area['code'] : ($model['yearAreas'][$y] ?? 'PL');
    ?>
        <a class="ep-year" href="<?= $h($historyUrl($y, $yearArea)) ?>"<?= $currentYear ? ' aria-current="page"' : '' ?>><?= $h($y) ?></a>
    <?php endforeach; ?>
</nav>
<?php if ($area && $area['code'] !== 'PL'): ?>
    <p class="ep-help"><?= LcepText::t('Przy zmianie roku wyszukujemy ten sam kod jednostki administracyjnej. Jej granice mogły się zmienić. Dla obwodów, okręgów i kodów nieobecnych w danym roczniku otwiera się wynik Polski.') ?></p>
<?php endif; ?>
<?php if (!$area): ?>
    <p class="ep-section"><?= LcepText::t('Brak danych dla wybranego obszaru i roku. {0}Przejdź do wyniku Polski</a>.', ['<a href="' . $h($historyUrl($year, 'PL')) . '">']) ?></p>
<?php else:
    $valid = $area['valid_votes'];
?>
    <section class="ep-section">
        <?php if (!empty($area['parent'])): ?>
            <nav class="ep-actions" aria-label="<?= LcepText::t('Poziom terytorialny') ?>">
                <a href="<?= $h($historyUrl($year, 'PL')) ?>"><?= LcepText::t('Polska') ?></a>
                <?php if ($area['parent'] !== 'PL'): ?><a href="<?= $h($historyUrl($year, $area['parent'])) ?>"><?= LcepText::t('Obszar nadrzędny') ?></a><?php endif; ?>
            </nav>
        <?php endif; ?>
        <h2><?= $h($area['name']) ?></h2>
        <?php if ($canEdit && empty($model['isCampaign']) && in_array($area['level'], ['kraj', 'wojewodztwo', 'powiat', 'gmina'], true)): ?>
            <p><a href="<?= $h($url(['tab' => 'setup', 'scope' => $area['code']])) ?>"><?= LcepText::t('Użyj tego obszaru w ustawieniach fal') ?></a></p>
        <?php endif; ?>
        <dl class="ep-facts">
            <div><dt><?= LcepText::t('Głosy ważne') ?></dt><dd class="ep-total"><?= $h($number($valid)) ?></dd></div>
            <div><dt><?= LcepText::t('Poziom wyniku') ?></dt><dd><?= $h($levels[$area['level']] ?? $area['level']) ?></dd></div>
            <?php if (!empty($meta['date'])): ?><div><dt><?= LcepText::t('Data głosowania') ?></dt><dd><?= $h($date($meta['date'])) ?></dd></div><?php endif; ?>
        </dl>
        <div class="ep-scroll" tabindex="0" role="region" aria-label="<?= LcepText::t('Tabela głosów na komitety') ?>">
            <table class="table ep-table">
                <caption><?= LcepText::t('Wyniki komitetów w {0} r.', [$year]) ?></caption>
                <thead><tr><th scope="col"><?= LcepText::t('Komitet') ?></th><th scope="col" class="ep-num"><?= LcepText::t('Głosy') ?></th><th scope="col" class="ep-num"><?= LcepText::t('Udział w ważnych') ?></th></tr></thead>
                <tbody>
                <?php foreach ($area['committees'] as $committee): ?>
                    <tr><th scope="row"><?= $h($committee['name']) ?>
                        <?php if (isset($committee['list_number'])): ?>
                            <small><?= LcepText::t('Lista nr {0}', [$h($committee['list_number'])]) ?></small>
                        <?php elseif (isset($committee['covered_districts'], $area['district_count'])): ?>
                            <small><?= LcepText::t('Lista zarejestrowana w {0} z {1} okręgów', [$h($number($committee['covered_districts'])), $h($number($area['district_count']))]) ?></small>
                        <?php endif; ?>
                    </th><td class="ep-num"><?= $h($number($committee['votes'])) ?></td>
                        <td class="ep-num"><?= $valid > 0 ? $h($number(100 * $committee['votes'] / $valid, 2)) . '%' : '—' ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php if ($area['level'] === 'okreg' && !empty($model['ballotUrls'][1]) && !empty($model['ballotUrls'][2])): ?>
        <section class="ep-section">
            <h2><?= LcepText::t('Ankiety dla tego okręgu') ?></h2>
            <p><?= LcepText::t('Obie ankiety odtwarzają na potrzeby badania wybór spośród list zarejestrowanych w tym okręgu w {0} r. Każdy plik LSS zaimportuj do LimeSurvey jako osobną ankietę.', [$year]) ?></p>
            <div class="ep-actions">
                <?php foreach ([1, 2] as $wave): ?>
                    <a class="btn" href="<?= $h($model['ballotUrls'][$wave]) ?>"><?= LcepText::t('Pobierz falę {0} (LSS)', [$wave]) ?></a>
                <?php endforeach; ?>
                <?php if (!empty($model['exitPresetUrl'])): ?><a class="btn" href="<?= $h($model['exitPresetUrl']) ?>"><?= LcepText::t('Przygotuj exit poll dla tej karty') ?></a><?php endif; ?>
            </div>
        </section>
    <?php endif; ?>
    <?php foreach (['children' => LcepText::t('Jednostki w tym obszarze'), 'districts' => LcepText::t('Okręgi wyborcze')] as $group => $heading):
        if (empty($area[$group])) { continue; }
    ?>
        <section class="ep-section">
            <h2><?= $h($heading) ?></h2>
            <ul class="ep-links">
                <?php foreach ($area[$group] as $child): ?>
                    <li><a href="<?= $h($historyUrl($year, $child['code'])) ?>"><?= $h($child['name']) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endforeach; ?>
    <?php if (!empty($meta['source_page'])): ?>
        <details class="ep-section ep-source"><summary><?= LcepText::t('Pochodzenie danych') ?></summary>
            <p><a href="<?= $h($meta['source_page']) ?>" rel="noreferrer"><?= LcepText::t('Krajowe Biuro Wyborcze · wybory samorządowe {0}', [$year]) ?></a></p>
            <?php if (!empty($meta['source_url'])): ?><p><a href="<?= $h($meta['source_url']) ?>" rel="noreferrer"><?= LcepText::t('Pobierz oryginalny plik wyborczy') ?></a></p><?php endif; ?>
            <?php if (!empty($meta['sha256'])): ?><p><?= LcepText::t('Suma SHA-256 źródła <code>{0}</code>', [$h($meta['sha256'])]) ?></p><?php endif; ?>
        </details>
    <?php endif; ?>
<?php endif; ?>
