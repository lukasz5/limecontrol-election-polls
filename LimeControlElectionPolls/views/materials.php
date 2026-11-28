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
$providers = ['canva'=>'Canva Connect', 'nextcloud'=>'Nextcloud', 'canva_link'=>'Canva · link', 'drive_link'=>'Google Drive · link'];
?><!doctype html>
<html lang="pl" data-theme="light">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex,nofollow"><title>Materiały · <?= $h($title) ?></title>
    <link rel="stylesheet" href="<?= $h($assets) ?>/components.css"><link rel="stylesheet" href="<?= $h($assets) ?>/panel.css">
</head>
<body>
<a class="ep-skip" href="#materials">Przejdź do materiałów</a>
<header class="ep-header"><div class="ep-shell ep-masthead"><strong><?= $h($title) ?></strong>
    <a href="<?= $h(LcepAdmin::url(-$id,'panel',['tab'=>'planner'])) ?>">Wróć do planera</a>
</div></header>
<main class="ep-shell" id="materials" tabindex="-1">
    <h1>Materiały kampanii</h1>
    <?php if ($error !== ''): ?><p role="alert" class="alert alert-error"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($notice !== ''): ?><p role="status" class="alert"><?= $h($notice) ?></p><?php endif; ?>
    <section class="ep-section" aria-labelledby="library"><h2 id="library">Biblioteka zespołu</h2>
        <?php if (!$items): ?><p>W bibliotece tej kampanii nie ma jeszcze materiałów.</p><?php else: ?>
        <ul class="ep-events"><?php foreach ($items as $item): ?>
            <li><strong><?= $h($item['label']) ?></strong> · <?= $h($providers[$item['provider']] ?? '') ?>
            <div class="ep-actions">
                <a class="btn btn-sm" href="<?= $h(LcepAdmin::url(-$id,'materialOpen',['material_id'=>$item['material_id']])) ?>" aria-label="Otwórz <?= $h($item['label']) ?>">Otwórz</a>
                <?php if ($edit): $form('remove',['material_id'=>$item['material_id']]); ?><button class="btn btn-sm" type="submit" aria-label="Odłącz <?= $h($item['label']) ?>">Odłącz od kampanii</button></form><?php endif; ?>
            </div></li>
        <?php endforeach; ?></ul><?php endif; ?>
    </section>
    <?php if ($edit): ?>
    <section class="ep-section" aria-labelledby="links"><h2 id="links">Dodaj odnośnik</h2>
        <p>Wklej link do pliku lub folderu Google Drive, dokumentu Google albo link do podglądu lub szablonu z menu udostępniania Canva. Osoby z dostępem do kampanii otrzymają ten sam link. Wybierz w usłudze odpowiednie uprawnienia.</p>
        <?php $form('attachLink'); ?>
        <label class="ep-field">Nazwa materiału<input class="input" name="label" required maxlength="255"></label>
        <label class="ep-field">Adres materiału<input class="input" type="url" name="link" required maxlength="2048" placeholder="https://"></label>
        <button class="btn btn-primary" type="submit">Dodaj do biblioteki</button></form>
    </section>
    <?php endif; ?>
    <?php if ($cloud && $edit): ?>
    <section class="ep-section" aria-labelledby="cloud"><h2 id="cloud">Dysk Nextcloud</h2>
        <?php if (!$cloudSession): ?>
            <p>Połącz swoje konto na <?= $h(LcepMaterialProviders::cloudBase()) ?>. Użyj hasła aplikacji utworzonego w ustawieniach bezpieczeństwa Nextcloud.</p>
            <?php $form('cloudConnect'); ?>
            <label class="ep-field">Identyfikator w Nextcloud<input class="input" name="cloud_user" required maxlength="255" autocomplete="off"></label>
            <label class="ep-field">Hasło aplikacji<input class="input" type="password" name="app_password" required autocomplete="off"></label>
            <button class="btn" type="submit">Połącz dysk</button></form>
        <?php else: ?>
            <p>Twoje konto · <?= $h($cloudSession['user']) ?>. Członkowie otworzą podpięte pliki przy użyciu własnego dostępu w Nextcloud.</p>
            <?php $form('cloudForget'); ?><button class="btn btn-sm" type="submit">Odłącz konto w tej sesji</button></form>
            <h3><?= $folder === '' ? 'Moje pliki' : $h($folder) ?></h3>
            <?php if ($folder !== ''): $parent = explode('/',$folder); array_pop($parent); ?>
                <a href="<?= $h($url(implode('/',$parent))) ?>">Folder nadrzędny</a>
            <?php endif; ?>
            <?php if (!$children && $error === ''): ?><p>Folder jest pusty.</p><?php endif; ?>
            <ul class="ep-events"><?php foreach ($children as $entry): ?><li>
                <?php if ($entry['folder']): ?><a href="<?= $h($url($entry['path'])) ?>"><?= $h($entry['title']) ?></a> · folder
                <?php else: ?><?= $h($entry['title']) ?> · plik<?php endif; ?>
                <?php $form('cloudAttach',['path'=>$entry['path']]); ?><button class="btn btn-sm" type="submit" aria-label="Podepnij <?= $h($entry['title']) ?>">Podepnij</button></form>
            </li><?php endforeach; ?></ul>
        <?php endif; ?>
    </section><?php endif; ?>
    <?php if ($canva): ?>
    <section class="ep-section" aria-labelledby="design"><h2 id="design">Projekty Canva</h2>
        <?php if (!$canvaSession): ?>
            <p>Połącz swoje konto, aby <?= $edit ? 'tworzyć i otwierać projekty graficzne' : 'otwierać projekty graficzne' ?> w Canva.</p>
            <?php $form('canvaConnect'); ?><button class="btn" type="submit">Połącz z Canva</button></form>
        <?php else: ?>
            <p>Dostęp zespołu do projektu ustaw w Canva. Każdy członek otworzy projekt na własnym koncie.</p>
            <?php $form('canvaForget'); ?><button class="btn btn-sm" type="submit">Odłącz konto w tej sesji</button></form>
            <?php if ($edit): ?>
            <h3>Nowy projekt</h3>
            <?php $form('createDesign',['request_id'=>bin2hex(random_bytes(16))]); ?>
            <label class="ep-field">Nazwa projektu<input class="input" name="label" required maxlength="255"></label>
            <label class="ep-field">Format projektu<select class="select" name="format" required>
                <?php foreach (LcepMaterialProviders::FORMATS as $key=>$format): ?><option value="<?= $h($key) ?>"><?= $h($format['label']) ?></option><?php endforeach; ?>
            </select></label>
            <button class="btn btn-primary" type="submit">Utwórz w Canva</button></form>
            <h3>Istniejący projekt</h3>
            <?php $form('attachDesign'); ?>
            <label class="ep-field">Identyfikator lub adres projektu<input class="input" name="design_id" required maxlength="2048"></label>
            <button class="btn" type="submit">Dołącz projekt</button></form>
            <?php endif; ?>
        <?php endif; ?>
    </section><?php endif; ?>
    <?php if ($edit && (!$cloud || !$canva)): ?>
    <section class="ep-section" aria-labelledby="integrations"><h2 id="integrations">Połączenia dostępne po konfiguracji</h2>
        <?php if (!$cloud): ?><p>Administrator może włączyć Nextcloud, aby zespół przeglądał swój dysk i podpinał pliki oraz foldery bezpośrednio do kampanii.</p><?php endif; ?>
        <?php if (!$canva): ?><p>Administrator może włączyć Canva, aby zespół tworzył grafiki, ulotki i prezentacje z poziomu planera.</p><?php endif; ?>
        <?php if ($showSetup): ?>
        <h3>Konfiguracja administratora</h3>
        <p>Uzupełnij lub popraw ustawienia procesu PHP obsługującego LimeSurvey.</p>
        <ul><?php foreach ($missing as $setting): ?><li><code><?= $h($setting) ?></code></li><?php endforeach; ?></ul>
        <p>Instrukcję instalacyjną i sposób rejestracji adresu powrotu Canva znajdziesz w pliku <code>docs/materials.md</code> w paczce wtyczki.</p>
        <?php endif; ?>
    </section>
    <?php endif; ?>
</main></body></html>
