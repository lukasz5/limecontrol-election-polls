<?php
// SPDX-License-Identifier: GPL-2.0-or-later
$h = static function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); };
$url = static function ($folder = '') use ($id) { return LcepAdmin::url(-$id,'campaignMaterials',$folder === '' ? [] : ['folder'=>$folder]); };
$form = static function ($intent, $hidden = []) use ($h,$id) {
    echo '<form method="post" action="' . $h(LcepAdmin::url(-$id,'materialAction')) . '" class="ep-actions">';
    foreach ($hidden + ['intent'=>$intent, App()->request->csrfTokenName=>App()->request->csrfToken] as $key=>$value) {
        echo '<input type="hidden" name="' . $h($key) . '" value="' . $h($value) . '">';
    }
};
$providers = ['canva'=>LcepText::t('Canva Connect'), 'nextcloud'=>'Nextcloud', 'canva_link'=>LcepText::t('Canva · link'), 'drive_link'=>LcepText::t('Google Drive · link')];
?><!doctype html>
<html lang="<?= LcepText::language() ?>" data-theme="light">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex,nofollow"><title><?= LcepText::t('Materiały · {0}', [$h($title)]) ?></title>
    <link rel="stylesheet" href="<?= $h($assets) ?>/components.css"><link rel="stylesheet" href="<?= $h($assets) ?>/panel.css">
</head>
<body>
<a class="ep-skip" href="#materials"><?= LcepText::t('Przejdź do materiałów') ?></a>
<header class="ep-header"><div class="ep-shell ep-masthead"><strong><?= $h($title) ?></strong>
    <a href="<?= $h(LcepAdmin::url(-$id,'panel',['tab'=>'planner'])) ?>"><?= LcepText::t('Wróć do planera') ?></a>
</div></header>
<main class="ep-shell" id="materials" tabindex="-1">
    <h1><?= LcepText::t('Materiały kampanii') ?></h1>
    <?php if ($error !== ''): ?><p role="alert" class="alert alert-error"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($notice !== ''): ?><p role="status" class="alert"><?= $h($notice) ?></p><?php endif; ?>
    <section class="ep-section" aria-labelledby="library"><h2 id="library"><?= LcepText::t('Biblioteka zespołu') ?></h2>
        <?php if (!$items): ?><p><?= LcepText::t('W bibliotece tej kampanii nie ma jeszcze materiałów.') ?></p><?php else: ?>
        <ul class="ep-events"><?php foreach ($items as $item): ?>
            <li><strong><?= $h($item['label']) ?></strong> · <?= $h($providers[$item['provider']] ?? '') ?>
            <div class="ep-actions">
                <a class="btn btn-sm" href="<?= $h(LcepAdmin::url(-$id,'materialOpen',['material_id'=>$item['material_id']])) ?>" aria-label="<?= LcepText::t('Otwórz {0}', [$h($item['label'])]) ?>"><?= LcepText::t('Otwórz') ?></a>
                <?php if ($edit): $form('remove',['material_id'=>$item['material_id']]); ?><button class="btn btn-sm" type="submit" aria-label="<?= LcepText::t('Odłącz {0}', [$h($item['label'])]) ?>"><?= LcepText::t('Odłącz od kampanii') ?></button></form><?php endif; ?>
            </div></li>
        <?php endforeach; ?></ul><?php endif; ?>
    </section>
    <?php if ($edit): ?>
    <section class="ep-section" aria-labelledby="links"><h2 id="links"><?= LcepText::t('Dodaj odnośnik') ?></h2>
        <p><?= LcepText::t('Wklej link do pliku lub folderu Google Drive, dokumentu Google albo link do podglądu lub szablonu z menu udostępniania Canva. Osoby z dostępem do kampanii otrzymają ten sam link. Wybierz w usłudze odpowiednie uprawnienia.') ?></p>
        <?php $form('attachLink'); ?>
        <label class="ep-field"><?= LcepText::t('Nazwa materiału') ?><input class="input" name="label" required maxlength="255"></label>
        <label class="ep-field"><?= LcepText::t('Adres materiału') ?><input class="input" type="url" name="link" required maxlength="2048" placeholder="<?= 'https://' ?>"></label>
        <button class="btn btn-primary" type="submit"><?= LcepText::t('Dodaj do biblioteki') ?></button></form>
    </section>
    <?php endif; ?>
    <?php if ($cloud && $edit): ?>
    <section class="ep-section" aria-labelledby="cloud"><h2 id="cloud"><?= LcepText::t('Dysk Nextcloud') ?></h2>
        <?php if (!$cloudSession): ?>
            <p><?= LcepText::t('Połącz swoje konto na {0}. Użyj hasła aplikacji utworzonego w ustawieniach bezpieczeństwa Nextcloud.', [$h(LcepMaterialProviders::cloudBase())]) ?></p>
            <?php $form('cloudConnect'); ?>
            <label class="ep-field"><?= LcepText::t('Identyfikator w Nextcloud') ?><input class="input" name="cloud_user" required maxlength="255" autocomplete="off"></label>
            <label class="ep-field"><?= LcepText::t('Hasło aplikacji') ?><input class="input" type="password" name="app_password" required autocomplete="off"></label>
            <button class="btn" type="submit"><?= LcepText::t('Połącz dysk') ?></button></form>
        <?php else: ?>
            <p><?= LcepText::t('Twoje konto · {0}. Członkowie otworzą podpięte pliki przy użyciu własnego dostępu w Nextcloud.', [$h($cloudSession['user'])]) ?></p>
            <?php $form('cloudForget'); ?><button class="btn btn-sm" type="submit"><?= LcepText::t('Odłącz konto w tej sesji') ?></button></form>
            <h3><?= $folder === '' ? LcepText::t('Moje pliki') : $h($folder) ?></h3>
            <?php if ($folder !== ''): $parent = explode('/',$folder); array_pop($parent); ?>
                <a href="<?= $h($url(implode('/',$parent))) ?>"><?= LcepText::t('Folder nadrzędny') ?></a>
            <?php endif; ?>
            <?php if (!$children && $error === ''): ?><p><?= LcepText::t('Folder jest pusty.') ?></p><?php endif; ?>
            <ul class="ep-events"><?php foreach ($children as $entry): ?><li>
                <?php if ($entry['folder']): ?><?= LcepText::t('{0}{1}</a> · folder', ['<a href="' . $h($url($entry['path'])) . '">', $h($entry['title'])]) ?>
                <?php else: ?><?= LcepText::t('{0} · plik', [$h($entry['title'])]) ?><?php endif; ?>
                <?php $form('cloudAttach',['path'=>$entry['path']]); ?><button class="btn btn-sm" type="submit" aria-label="<?= LcepText::t('Podepnij {0}', [$h($entry['title'])]) ?>"><?= LcepText::t('Podepnij') ?></button></form>
            </li><?php endforeach; ?></ul>
        <?php endif; ?>
    </section><?php endif; ?>
    <?php if ($canva): ?>
    <section class="ep-section" aria-labelledby="design"><h2 id="design"><?= LcepText::t('Projekty Canva') ?></h2>
        <?php if (!$canvaSession): ?>
            <p><?= $edit ? LcepText::t('Połącz swoje konto, aby tworzyć i otwierać projekty graficzne w Canva.') : LcepText::t('Połącz swoje konto, aby otwierać projekty graficzne w Canva.') ?></p>
            <?php $form('canvaConnect'); ?><button class="btn" type="submit"><?= LcepText::t('Połącz z Canva') ?></button></form>
        <?php else: ?>
            <p><?= LcepText::t('Dostęp zespołu do projektu ustaw w Canva. Każdy członek otworzy projekt na własnym koncie.') ?></p>
            <?php $form('canvaForget'); ?><button class="btn btn-sm" type="submit"><?= LcepText::t('Odłącz konto w tej sesji') ?></button></form>
            <?php if ($edit): ?>
            <h3><?= LcepText::t('Nowy projekt') ?></h3>
            <?php $form('createDesign',['request_id'=>bin2hex(random_bytes(16))]); ?>
            <label class="ep-field"><?= LcepText::t('Nazwa projektu w Canva') ?><input class="input" name="label" required maxlength="255"></label>
            <label class="ep-field"><?= LcepText::t('Format projektu') ?><select class="select" name="format" required>
                <?php foreach (LcepMaterialProviders::FORMATS as $key=>$format): ?><option value="<?= $h($key) ?>"><?= $h(LcepText::t($format['label'])) ?></option><?php endforeach; ?>
            </select></label>
            <button class="btn btn-primary" type="submit"><?= LcepText::t('Utwórz w Canva') ?></button></form>
            <h3><?= LcepText::t('Istniejący projekt') ?></h3>
            <?php $form('attachDesign'); ?>
            <label class="ep-field"><?= LcepText::t('Identyfikator lub adres projektu') ?><input class="input" name="design_id" required maxlength="2048"></label>
            <button class="btn" type="submit"><?= LcepText::t('Dołącz projekt') ?></button></form>
            <?php endif; ?>
        <?php endif; ?>
    </section><?php endif; ?>
    <?php if ($edit && (!$cloud || !$canva)): ?>
    <section class="ep-section" aria-labelledby="integrations"><h2 id="integrations"><?= LcepText::t('Połączenia dostępne po konfiguracji') ?></h2>
        <?php if (!$cloud): ?><p><?= LcepText::t('Administrator może włączyć Nextcloud, aby zespół przeglądał swój dysk i podpinał pliki oraz foldery bezpośrednio do kampanii.') ?></p><?php endif; ?>
        <?php if (!$canva): ?><p><?= LcepText::t('Administrator może włączyć Canva, aby zespół tworzył grafiki, ulotki i prezentacje z poziomu planera.') ?></p><?php endif; ?>
        <?php if ($showSetup): ?>
        <h3><?= LcepText::t('Konfiguracja administratora') ?></h3>
        <p><?= LcepText::t('Uzupełnij lub popraw ustawienia procesu PHP obsługującego LimeSurvey.') ?></p>
        <ul><?php foreach ($missing as $setting): ?><li><code><?= $h($setting) ?></code></li><?php endforeach; ?></ul>
        <p><?= LcepText::t('Instrukcję instalacyjną i sposób rejestracji adresu powrotu Canva znajdziesz w pliku <code>docs/materials.md</code> w paczce wtyczki.') ?></p>
        <?php endif; ?>
    </section>
    <?php endif; ?>
</main></body></html>
