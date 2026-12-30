<?php
// SPDX-License-Identifier: GPL-2.0-or-later
$h = static function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
$fields = static function (string $op, array $values = []) use ($h, $csrfName, $csrfToken) {
    foreach ([$csrfName=>$csrfToken, 'intent'=>$op] + $values as $key=>$value) {
        echo '<input type="hidden" name="' . $h($key) . '" value="' . $h($value) . '">';
    }
};
$amount = static function (int $cents, string $currency) {
    return LcepText::money($cents, true, ' ') . ' ' . $currency;
};
$budgetText = static function (array $budget, string $type, string $currency) use ($amount) {
    $missing = (int)$budget[$type . '_missing'];
    if ($budget['items'] === 0) return LcepText::t('Brak pozycji');
    if ($missing === (int)$budget['items']) return LcepText::t('Brak kwot ({0} poz.)', [$missing]);
    $s = $amount($budget[$type . '_cost'], $currency);
    return $missing ? LcepText::t('{0} + brak kwoty dla {1} poz.', [$s, $missing]) : $s;
};
$showAllocation = static function ($allocation, $currency, $snapshot) use ($h, $amount) {
    if ($allocation === null) {
        echo '<p>' . LcepText::t('Centrala nie przydzieliła kwoty.') . '</p>';
        return;
    }
    echo '<p>' . LcepText::t('Przydzielono <strong>{0}</strong>.', [$h($amount((int)$allocation, $currency))]) . '</p>';
    if (!$snapshot) {
        echo '<p>' . LcepText::t('Porównanie pojawi się po opublikowaniu zestawienia przez zespół.') . '</p>';
        return;
    }
    $b = $snapshot['budget'];
    echo '<p>' . LcepText::t('Porównanie z zestawieniem z {0} UTC', [$h($snapshot['published_at'])]) . '</p><dl>';
    foreach (['planned'=>LcepText::t('Plan'), 'actual'=>LcepText::t('Wykonanie')] as $key=>$label) {
        $missing = (int)$b[$key . '_missing'];
        $over = (int)$b[$key . '_cost'] - (int)$allocation;
        if (!$b['items']) $message = LcepText::t('Brak pozycji w zestawieniu.');
        elseif ($missing === (int)$b['items']) $message = LcepText::t('Brak kwot dla wszystkich pozycji ({0}).', [$missing]);
        elseif ($missing && $over <= 0) $message = LcepText::t('Brak kwot dla {0} poz. Pełna różnica jest nieznana.', [$missing]);
        elseif ($missing) $message = LcepText::t('Powyżej przydziału o co najmniej {0}. Brak kwot dla {1} poz.', [$amount($over, $currency), $missing]);
        elseif ($over === 0) $message = LcepText::t('Zgodne z przydziałem.');
        elseif ($over > 0) $message = LcepText::t('Powyżej przydziału o {0}.', [$amount($over, $currency)]);
        else $message = LcepText::t('Poniżej przydziału o {0}.', [$amount(-$over, $currency)]);
        echo '<dt>' . $h($label) . '</dt><dd>' . $h($message) . '</dd>';
    }
    echo '</dl>';
};
$progress = static function (array $tasks) { return LcepText::t('{0}/{1} wykonanych, po terminie {2}', [$tasks['done'], $tasks['total'], $tasks['overdue']]); };
$eventText = static function (array $event) { return $event['title'] . ' · ' . $event['start'] . ($event['end'] !== $event['start'] ? ' – ' . $event['end'] : ''); };
$showActivity = static function (array $snapshot, bool $details = false) use ($eventText, $h) {
    $activity = LcepElectionMapActivities::reported($snapshot);
    foreach ($activity['events'] as $event) {
        echo '<p>' . $h($eventText($event));
        if ($details && !empty($event['area'])) echo ' ' . LcepText::t('· obszar {0}', [$h($event['area'])]);
        if ($details) foreach ($event['points'] ?? [] as $point) echo ' · ' . $h($point['lat'] . ', ' . $point['lon']);
        echo '</p>';
    }
    foreach ($activity['routes'] as $route) {
        echo '<p>' . LcepText::t('Trasa {0} · przystanki: {1}', [$h($route['date']), count($route['stops'])]) . '</p>';
        if ($details) {
            echo '<ol>';
            foreach ($route['stops'] as $stop) echo '<li>' . ($stop['point'] ? $h($stop['point']['lat'] . ', ' . $stop['point']['lon']) : LcepText::t('Brak współrzędnych')) . '</li>';
            echo '</ol>';
        }
    }
};
$countries = LcEpCampaignCountries::names();
$briefFields = $org['brief'] ?? [];
$materialFields = $briefFields['material'] ?? [];
if (($draft['intent'] ?? '') === 'brief') {
    foreach (['title', 'body', 'due'] as $key) $briefFields[$key] = $draft[$key] ?? '';
    $materialFields = ['name'=>$draft['material_name'] ?? '', 'url'=>$draft['material_url'] ?? ''];
}
?><!doctype html>
<html lang="<?= LcepText::language() ?>" data-theme="light"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?= LcepText::t('{0} · Koordynacja kampanii · LimeControl', [$h($org['title'] ?? $campaign['title'] ?? LcepText::t('Centrale kampanii'))]) ?></title>
<link rel="stylesheet" href="<?= $h($assets) ?>/components.css"><link rel="stylesheet" href="<?= $h($assets) ?>/panel.css">
</head><body><a class="ep-skip" href="#ep-main"><?= LcepText::t('Przejdź do treści') ?></a>
<header class="ep-header"><div class="ep-shell ep-masthead"><div><strong><?= LcepText::t('LimeControl Elections') ?></strong><span class="ep-brand"><?= LcepText::t('Koordynacja') ?></span></div>
<a href="<?= $h(LcepAdmin::projectsUrl()) ?>"><?= LcepText::t('Planery kampanii') ?></a></div></header>
<main class="ep-shell" id="ep-main" tabindex="-1">
<?php if ($error !== ''): ?><p class="alert alert-error" role="alert"><?= $h($error) ?></p><?php endif; ?>
<?php if ($org): ?>
<p><a href="<?= $h(LcepCoordinationAdmin::url()) ?>"><?= LcepText::t('Moje centrale') ?></a></p>
<h1><?= $h($org['title']) ?></h1><p><?= $h($countries[$org['country']]) ?></p>
<p><a class="btn" href="<?= $h(LcepCoordinationAdmin::url(['org'=>$org['id']], 'electionMap')) ?>"><?= LcepText::t('Mapa wyborów i kampanii') ?></a></p>
<section class="ep-section" aria-labelledby="ep-hq-budget"><h2 id="ep-hq-budget"><?= LcepText::t('Budżet zgłoszony centrali') ?></h2>
<?php if (!$org['report_count']): ?><p><?= LcepText::t('Zespoły jeszcze nie opublikowały zestawień.') ?></p><?php else: ?>
<p><?= LcepText::t('Zespoły z opublikowanym zestawieniem: {0}. Daty zgłoszeń znajdziesz przy zespołach poniżej.', [(int)$org['report_count']]) ?></p>
<div class="ep-scroll"><table class="table"><caption><?= LcepText::t('Sumy według waluty budżetu') ?></caption><thead><tr><th><?= LcepText::t('Waluta') ?></th><th><?= LcepText::t('Planowane') ?></th><th><?= LcepText::t('Rzeczywiste') ?></th></tr></thead><tbody>
<?php foreach ($org['totals'] as $currency=>$budget): ?><tr><th scope="row"><?= $h($currency) ?></th><td><?= $h($budgetText($budget,'planned',$currency)) ?></td><td><?= $h($budgetText($budget,'actual',$currency)) ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section>
<section class="ep-section" aria-labelledby="ep-hq-teams"><h2 id="ep-hq-teams"><?= LcepText::t('Zespoły kampanii') ?></h2>
<p><?= LcepText::t('Przekaż właścicielowi kampanii kod centrali <strong>{0}</strong>. Po zgłoszeniu zespołu zatwierdź jego dołączenie.', [$h($org['join_code'])]) ?></p>
<?php if (!$org['teams']): ?><p><?= LcepText::t('Brak zgłoszeń i połączonych zespołów.') ?></p><?php endif; ?>
<?php foreach ($org['teams'] as $team): $snap = $team['snapshot']; ?>
<article class="ep-section"><h3><?= $h($team['title']) ?></h3><p><?= $h(LcepText::t(LcepCoordination::KINDS[$team['kind']])) ?> · <?= $h($team['area_label']) ?><?= $team['currency'] ? ' · ' . $h($team['currency']) : '' ?></p>
<?php if ($team['state'] === 'pending'): ?><p><?= LcepText::t('Oczekuje na decyzję centrali.') ?></p>
<form method="post" action="<?= $h($saveUrl) ?>"><?php $fields('approve', ['revision'=>$team['revision'],'team'=>$team['campaign_id']]); ?><button class="btn btn-primary"><?= LcepText::t('Przyjmij zespół') ?></button></form>
<?php else: ?>
<h4><?= LcepText::t('Przydział budżetu') ?></h4>
<?php $showAllocation($team['allocation_cents'], $team['currency'], $snap); ?>
<?php if ($team['currency']): ?>
<form method="post" action="<?= $h($saveUrl) ?>" class="ep-actions">
<?php $fields('allocation', ['revision'=>$team['revision'], 'team'=>$team['campaign_id']]);
$allocInput = $team['allocation_cents'] === null ? '' : LcepText::money((int)$team['allocation_cents'], false);
if (($draft['intent'] ?? '') === 'allocation' && ($draft['team'] ?? '') === (string)$team['campaign_id']) $allocInput = $draft['allocation_amount'] ?? ''; ?>
<label class="ep-field"><?= LcepText::t('Przydział operacyjny ({0})', [$h($team['currency'])]) ?><input class="input" name="allocation_amount" inputmode="decimal" value="<?= $h($allocInput) ?>">
<small><?= LcepText::t('Wyczyść pole, aby zdjąć przydział. Zero oznacza przydział 0.') ?></small></label><button class="btn"><?= LcepText::t('Zapisz przydział') ?></button></form>
<?php else: ?><p><?= LcepText::t('Zespół musi opublikować zestawienie, aby udostępnić walutę tej kampanii.') ?></p><?php endif; ?>
<?php if ($org['brief']): ?><p><?= LcepText::t('Wytyczne {0} · {1}', [(int)$org['brief_version'], (int)$team['ack_version'] === (int)$org['brief_version'] ? LcepText::t('Przyjęto {0} UTC', [$h($team['ack_at'])]) : LcepText::t('Oczekuje na potwierdzenie')]) ?></p><?php endif; ?>
<?php if ($snap): ?><p><?= LcepText::t('Opublikowano {0} UTC.', [$h($snap['published_at'])]) ?></p>
<dl><dt><?= LcepText::t('Koszt planowany') ?></dt><dd><?= $h($budgetText($snap['budget'],'planned',$snap['currency'])) ?></dd><dt><?= LcepText::t('Koszt rzeczywisty') ?></dt><dd><?= $h($budgetText($snap['budget'],'actual',$snap['currency'])) ?></dd>
<dt><?= LcepText::t('Zadania') ?></dt><dd><?= $h($progress($snap['tasks'])) ?></dd></dl><?php $showActivity($snap); ?>
<?php else: ?><p><?= LcepText::t('Zespół nie udostępnia obecnie zestawienia.') ?></p><?php endif; endif; ?>
<form method="post" action="<?= $h($saveUrl) ?>"><?php $fields('disconnect', ['revision'=>$team['revision'],'team'=>$team['campaign_id']]); ?><button class="btn"><?= $team['state'] === 'pending' ? LcepText::t('Odrzuć zgłoszenie') : LcepText::t('Odłącz zespół') ?></button></form>
</article><?php endforeach; ?></section>
<section class="ep-section" aria-labelledby="ep-brief"><h2 id="ep-brief"><?= LcepText::t('Wytyczne dla połączonych zespołów') ?></h2>
<?php if ($org['brief']): ?><p><?= LcepText::t('Obowiązuje wersja {0} z {1} UTC.', [(int)$org['brief_version'], $h($org['brief']['published_at'])]) ?></p><?php endif; ?>
<form method="post" action="<?= $h($saveUrl) ?>"><?php $fields('brief',['revision'=>$org['revision']]); ?>
<label class="ep-field"><?= LcepText::t('Tytuł wytycznych') ?><input class="input" name="title" required maxlength="180" value="<?= $h($briefFields['title'] ?? '') ?>"></label>
<label class="ep-field"><?= LcepText::t('Co mają zrobić zespoły?') ?><textarea class="textarea" name="body" required maxlength="3000" rows="4"><?= $h($briefFields['body'] ?? '') ?></textarea></label>
<label class="ep-field"><?= LcepText::t('Termin (opcjonalnie)') ?><input class="input" type="date" name="due" value="<?= $h($briefFields['due'] ?? '') ?>"></label>
<div class="ep-grid"><label class="ep-field"><?= LcepText::t('Nazwa udostępnianego materiału') ?><input class="input" name="material_name" maxlength="150" value="<?= $h($materialFields['name'] ?? '') ?>"></label>
<label class="ep-field"><?= LcepText::t('Link HTTPS do folderu lub widoku projektu Canva') ?><input class="input" type="url" name="material_url" maxlength="1500" value="<?= $h($materialFields['url'] ?? '') ?>"></label></div>
<p><?= LcepText::t('Sprawdź dostęp odbiorców u dostawcy. Wklej link do udostępniania. Publikacja nowej wersji wymaga nowego potwierdzenia od zespołów.') ?></p>
<button class="btn btn-primary"><?= LcepText::t('Opublikuj wytyczne') ?></button></form></section>
<?php if ($org['owner']): ?><section class="ep-section" aria-labelledby="ep-access"><h2 id="ep-access"><?= LcepText::t('Koordynatorzy centrali') ?></h2>
<p><?= LcepText::t('Koordynator może przyjmować i odłączać zespoły, ustalać przydziały budżetu, czytać zestawienia i publikować wytyczne.') ?></p>
<?php foreach ($org['members'] as $member): ?><form method="post" action="<?= $h($saveUrl) ?>" class="ep-actions"><?php $fields('removeMember',['revision'=>$org['revision'],'uid'=>$member['uid']]); ?>
<span><?= $h($member['users_name']) ?> (<?= (int)$member['uid'] ?>)</span><button class="btn"><?= LcepText::t('Odbierz dostęp') ?></button></form><?php endforeach; ?>
<form method="post" action="<?= $h($saveUrl) ?>" class="ep-actions"><?php $fields('addMember',['revision'=>$org['revision']]); ?>
<label class="ep-field"><?= LcepText::t('Login lub ID konta LimeSurvey') ?><input name="uid" class="input" maxlength="150" required></label><button class="btn"><?= LcepText::t('Dodaj koordynatora') ?></button></form></section><?php endif; ?>
<?php elseif ($campaign): ?>
<p><a href="<?= $h(LcepAdmin::url(-$campaign['id'], 'panel', ['tab'=>'planner'])) ?>"><?= LcepText::t('Wróć do planera kampanii') ?></a></p>
<h1><?= LcepText::t('Współpraca z centralą') ?></h1><p><?= $h($campaign['title']) ?></p>
<?php if ($campaign['state'] === 'closed'): ?>
<p><?= LcepText::t('Kampania działa samodzielnie.') ?></p><?php if ($campaign['owner']): ?>
<form method="post" action="<?= $h($saveUrl) ?>" class="ep-section"><?php $fields('request',['revision'=>$campaign['revision']]); ?>
<h2><?= LcepText::t('Zgłoś zespół do centrali') ?></h2><p><?= LcepText::t('Centrala otrzyma nazwę kampanii, obszar, rodzaj zespołu i walutę budżetu ({0}). Po przyjęciu zespół zdecyduje, kiedy zgłosi budżet i postęp.', [$h($campaign['currency'])]) ?></p>
<label class="ep-field"><?= LcepText::t('Kod od koordynatora centrali') ?><input class="input" name="join_code" required minlength="32" maxlength="32" autocomplete="off" value="<?= $h($draft['join_code'] ?? '') ?>"></label>
<label class="ep-field"><?= LcepText::t('Rodzaj zespołu') ?><select class="select" name="kind"><?php foreach (LcepText::map(LcepCoordination::KINDS) as $key=>$label): ?><option value="<?= $h($key) ?>"<?= $key === ($draft['kind'] ?? '') ? ' selected' : '' ?>><?= $h($label) ?></option><?php endforeach; ?></select></label>
<button class="btn btn-primary"><?= LcepText::t('Wyślij zgłoszenie') ?></button></form><?php endif; ?>
<?php else: ?><p><?= LcepText::t('Centrala <strong>{0}</strong> · {1}', [$h($campaign['office']), $h(LcepText::t(LcepCoordination::KINDS[$campaign['kind']]))]) ?></p>
<?php if ($campaign['state'] === 'pending'): ?><p><?= LcepText::t('Zgłoszenie oczekuje na przyjęcie przez centralę.') ?></p><?php else: ?>
<section class="ep-section" aria-labelledby="ep-allocation"><h2 id="ep-allocation"><?= LcepText::t('Przydział budżetu') ?></h2>
<?php $showAllocation($campaign['allocation_cents'], $campaign['currency'], $campaign['snapshot']); ?></section>
<section class="ep-section" aria-labelledby="ep-local-brief"><h2 id="ep-local-brief"><?= LcepText::t('Wytyczne centrali') ?></h2>
<?php if (!$campaign['brief']): ?><p><?= LcepText::t('Centrala jeszcze nie opublikowała wytycznych.') ?></p><?php else: $b = $campaign['brief']; ?>
<h3><?= $h($b['title']) ?></h3><p><?= nl2br($h($b['body'])) ?></p><p><?= LcepText::t('Wersja {0} · {1} UTC{2}', [(int)$campaign['brief_version'], $h($b['published_at']), $b['due'] ? ' ' . LcepText::t('· Termin {0}', [$h($b['due'])]) : '']) ?></p>
<?php if ($b['material']): ?><p><a href="<?= $h($b['material']['url']) ?>" target="_blank" rel="noopener noreferrer"><?= $h($b['material']['name']) ?></a></p><?php endif; ?>
<?php if ($campaign['brief_version'] === $campaign['ack_version']): ?><p><?= LcepText::t('Zespół potwierdził przyjęcie tej wersji.') ?></p>
<?php elseif ($campaign['edit']): ?><form method="post" action="<?= $h($saveUrl) ?>"><?php $fields('ack',['revision'=>$campaign['revision'],'brief_version'=>$campaign['brief_version']]); ?>
<button class="btn"><?= LcepText::t('Potwierdź przyjęcie wytycznych') ?></button></form><?php endif; endif; ?></section>
<section class="ep-section" aria-labelledby="ep-local-report"><h2 id="ep-local-report"><?= LcepText::t('Zestawienie dla centrali') ?></h2>
<?php if ($snap = $campaign['snapshot']): ?><p><?= LcepText::t('Centrala widzi zestawienie opublikowane {0} UTC.', [$h($snap['published_at'])]) ?></p>
<p><?= LcepText::t('Planowane {0} · rzeczywiste {1} · {2}', [$h($budgetText($snap['budget'],'planned',$snap['currency'])), $h($budgetText($snap['budget'],'actual',$snap['currency'])), $h($progress($snap['tasks']))]) ?></p>
<?php $showActivity($snap); ?>
<?php if ($campaign['edit']): ?><form method="post" action="<?= $h($saveUrl) ?>"><?php $fields('withdraw',['revision'=>$campaign['revision']]); ?><button class="btn"><?= LcepText::t('Wycofaj zestawienie') ?></button></form><?php endif; ?>
<?php else: ?><p><?= LcepText::t('Zespół nie udostępnia obecnie zestawienia centrali.') ?></p><?php endif; ?>
<?php if ($campaign['edit']): $p = $campaign['preview']; ?>
<h3><?= LcepText::t('Podgląd przed publikacją') ?></h3><p><?= LcepText::t('Planowane {0} · rzeczywiste {1} · {2}', [$h($budgetText($p['budget'],'planned',$p['currency'])), $h($budgetText($p['budget'],'actual',$p['currency'])), $h($progress($p['tasks']))]) ?></p>
<form method="post" action="<?= $h($saveUrl) ?>"><?php $fields('publish',['activity_form'=>'multiple','revision'=>$campaign['revision'],'planner_revision'=>$campaign['planner_revision']]); ?>
<fieldset><legend><?= LcepText::t('Wydarzenia do przekazania centrali') ?></legend>
<?php if (!$p['events']): ?><p><?= LcepText::t('Brak wydarzeń w kalendarzu kampanii.') ?></p><?php endif; ?>
<?php foreach ($p['events'] as $key=>$event): ?><label class="ep-field"><span><input class="checkbox" type="checkbox" name="map_events[]" value="<?= $h($key) ?>"<?= in_array($key,$draft['map_events'] ?? [],true) ? ' checked' : '' ?>> <?= $h($eventText($event)) ?></span></label><?php endforeach; ?>
<label class="ep-field"><span><input class="checkbox" type="checkbox" name="event_map" value="1"<?= ($draft['event_map'] ?? '') === '1' ? ' checked' : '' ?>> <?= LcepText::t('Udostępnij obszary zaznaczonych wydarzeń i ich punkty z dołączonych tras') ?></span></label></fieldset>
<fieldset><legend><?= LcepText::t('Zatwierdzone trasy na mapie centrali') ?></legend>
<?php foreach ($p['route_days'] as $day): ?><label class="ep-field"><span><input class="checkbox" type="checkbox" name="map_routes[]" value="<?= $h($day) ?>"<?= in_array($day,$draft['map_routes'] ?? [],true) ? ' checked' : '' ?>> <?= $h($day) ?></span></label><?php endforeach; ?></fieldset>
<?php if (!$p['route_days']): ?><p><?= LcepText::t('Trasa pojawi się na liście po zatwierdzeniu jej w {0}Trasach kampanii</a>.', ['<a href="' . $h(LcepAdmin::url(-$campaign['id'], 'panel', ['tab'=>'routes'])) . '">']) ?></p><?php endif; ?>
<p><?= LcepText::t('Centrala dostanie powyższe kwoty i liczniki, tytuły i daty zaznaczonych wydarzeń oraz kolejność i współrzędne przystanków wybranych tras. Każda publikacja zastępuje poprzednie zestawienie.') ?></p>
<input type="hidden" name="activity_complete" value="1"><button class="btn" type="submit" name="preview_publication" value="1"><?= LcepText::t('Sprawdź wybrane aktywności') ?></button>
<?php if (isset($releasePreview)): ?><section id="ep-publication-preview" aria-label="<?= LcepText::t('Podgląd wybranych aktywności') ?>"><h4><?= LcepText::t('Aktywności przygotowane do publikacji') ?></h4>
<?php $showActivity($releasePreview, true); if (!$releasePreview['event'] && !$releasePreview['route']): ?><p><?= LcepText::t('Zestawienie obejmie jedynie budżet i liczniki zadań.') ?></p><?php endif; ?></section><?php endif; ?>
<button class="btn btn-primary" type="submit"><?= LcepText::t('Opublikuj zestawienie dla centrali') ?></button></form><?php endif; ?></section>
<?php endif; if ($campaign['owner']): ?><form method="post" action="<?= $h($saveUrl) ?>" class="ep-section"><?php $fields('leave',['revision'=>$campaign['revision']]); ?><button class="btn"><?= $campaign['state'] === 'pending' ? LcepText::t('Wycofaj zgłoszenie') : LcepText::t('Odłącz kampanię od centrali') ?></button></form><?php endif; endif; ?>
<?php else: ?><h1><?= LcepText::t('Moje centrale kampanii') ?></h1>
<section class="ep-section" aria-label="<?= LcepText::t('Centrale dostępne na tym koncie') ?>">
<?php if (!$directory): ?><p><?= LcepText::t('Na tym koncie nie masz jeszcze dostępu do centrali. Właściciel centrali może dodać Cię jako koordynatora.') ?></p>
<?php else: ?><ul><?php foreach ($directory as $o): ?><li><a href="<?= $h(LcepCoordinationAdmin::url(['org'=>$o['id']])) ?>"><?= $h($o['title']) ?></a> · <?= $h($countries[$o['country']]) ?></li><?php endforeach; ?></ul><?php endif; ?></section>
<?php if ($canCreate): ?><form class="ep-section" method="post" action="<?= $h($saveUrl) ?>"><?php $fields('create',['request_id'=>bin2hex(random_bytes(16))]); ?>
<h2><?= LcepText::t('Załóż centralę') ?></h2><label class="ep-field"><?= LcepText::t('Nazwa centrali') ?><input class="input" required name="title" maxlength="180"></label>
<label class="ep-field"><?= LcepText::t('Kraj kampanii') ?><select class="select" name="country"><?php foreach ($countries as $iso=>$label): ?><option value="<?= $h($iso) ?>"<?= $iso === 'PL' ? ' selected' : '' ?>><?= $h($label) ?></option><?php endforeach; ?></select></label>
<button class="btn btn-primary"><?= LcepText::t('Utwórz centralę') ?></button></form><?php endif; endif; ?>
</main></body></html>
