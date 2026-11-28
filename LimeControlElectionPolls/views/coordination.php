<?php
// SPDX-License-Identifier: GPL-2.0-or-later
$h = static function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
$fields = static function (string $op, array $values = []) use ($h, $csrfName, $csrfToken) {
    foreach ([$csrfName=>$csrfToken, 'intent'=>$op] + $values as $key=>$value) {
        echo '<input type="hidden" name="' . $h($key) . '" value="' . $h($value) . '">';
    }
};
$amount = static function (int $cents, string $currency) {
    $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ' ', (string)intdiv($cents, 100));
    return $whole . ',' . str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT) . ' ' . $currency;
};
$budgetText = static function (array $budget, string $type, string $currency) use ($amount) {
    $missing = (int)$budget[$type . '_missing'];
    if ($budget['items'] === 0) return 'Brak pozycji';
    if ($missing === (int)$budget['items']) return 'Brak kwot (' . $missing . ' poz.)';
    $s = $amount($budget[$type . '_cost'], $currency);
    return $missing ? $s . ' + brak kwoty dla ' . $missing . ' poz.' : $s;
};
$showAllocation = static function ($allocation, $currency, $snapshot) use ($h, $amount) {
    if ($allocation === null) {
        echo '<p>Centrala nie przydzieliła kwoty.</p>';
        return;
    }
    echo '<p>Przydzielono <strong>' . $h($amount((int)$allocation, $currency)) . '</strong>.</p>';
    if (!$snapshot) {
        echo '<p>Porównanie pojawi się po opublikowaniu zestawienia przez zespół.</p>';
        return;
    }
    $b = $snapshot['budget'];
    echo '<p>Porównanie z zestawieniem z ' . $h($snapshot['published_at']) . ' UTC</p><dl>';
    foreach (['planned'=>'Plan', 'actual'=>'Wykonanie'] as $key=>$label) {
        $missing = (int)$b[$key . '_missing'];
        $over = (int)$b[$key . '_cost'] - (int)$allocation;
        if (!$b['items']) $message = 'Brak pozycji w zestawieniu.';
        elseif ($missing === (int)$b['items']) $message = 'Brak kwot dla wszystkich pozycji (' . $missing . ').';
        elseif ($missing && $over <= 0) $message = 'Brak kwot dla ' . $missing . ' poz. Pełna różnica jest nieznana.';
        elseif ($missing) $message = 'Powyżej przydziału o co najmniej ' . $amount($over, $currency) . '. Brak kwot dla ' . $missing . ' poz.';
        elseif ($over === 0) $message = 'Zgodne z przydziałem.';
        elseif ($over > 0) $message = 'Powyżej przydziału o ' . $amount($over, $currency) . '.';
        else $message = 'Poniżej przydziału o ' . $amount(-$over, $currency) . '.';
        echo '<dt>' . $h($label) . '</dt><dd>' . $h($message) . '</dd>';
    }
    echo '</dl>';
};
$progress = static function (array $tasks) { return $tasks['done'] . '/' . $tasks['total'] . ' wykonanych, po terminie ' . $tasks['overdue']; };
$eventText = static function (array $event) { return $event['title'] . ' · ' . $event['start'] . ($event['end'] !== $event['start'] ? ' – ' . $event['end'] : ''); };
$showActivity = static function (array $snapshot, bool $details = false) use ($eventText, $h) {
    $activity = LcepElectionMapActivities::reported($snapshot);
    foreach ($activity['events'] as $event) {
        echo '<p>' . $h($eventText($event));
        if ($details && !empty($event['area'])) echo ' · obszar ' . $h($event['area']);
        if ($details) foreach ($event['points'] ?? [] as $point) echo ' · ' . $h($point['lat'] . ', ' . $point['lon']);
        echo '</p>';
    }
    foreach ($activity['routes'] as $route) {
        echo '<p>Trasa ' . $h($route['date']) . ' · przystanki: ' . count($route['stops']) . '</p>';
        if ($details) {
            echo '<ol>';
            foreach ($route['stops'] as $stop) echo '<li>' . ($stop['point'] ? $h($stop['point']['lat'] . ', ' . $stop['point']['lon']) : 'Brak współrzędnych') . '</li>';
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
<html lang="pl" data-theme="light"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?= $h($org['title'] ?? $campaign['title'] ?? 'Centrale kampanii') ?> · Koordynacja kampanii · LimeControl</title>
<link rel="stylesheet" href="<?= $h($assets) ?>/components.css"><link rel="stylesheet" href="<?= $h($assets) ?>/panel.css">
</head><body><a class="ep-skip" href="#ep-main">Przejdź do treści</a>
<header class="ep-header"><div class="ep-shell ep-masthead"><div><strong>LimeControl Elections</strong><span class="ep-brand">Koordynacja</span></div>
<a href="<?= $h(LcepAdmin::projectsUrl()) ?>">Planery kampanii</a></div></header>
<main class="ep-shell" id="ep-main" tabindex="-1">
<?php if ($error !== ''): ?><p class="alert alert-error" role="alert"><?= $h($error) ?></p><?php endif; ?>
<?php if ($org): ?>
<p><a href="<?= $h(LcepCoordinationAdmin::url()) ?>">Moje centrale</a></p>
<h1><?= $h($org['title']) ?></h1><p><?= $h($countries[$org['country']]) ?></p>
<p><a class="btn" href="<?= $h(LcepCoordinationAdmin::url(['org'=>$org['id']], 'electionMap')) ?>">Mapa wyborów i kampanii</a></p>
<section class="ep-section" aria-labelledby="ep-hq-budget"><h2 id="ep-hq-budget">Budżet zgłoszony centrali</h2>
<?php if (!$org['report_count']): ?><p>Zespoły jeszcze nie opublikowały zestawień.</p><?php else: ?>
<p>Zespoły z opublikowanym zestawieniem: <?= (int)$org['report_count'] ?>. Daty zgłoszeń znajdziesz przy zespołach poniżej.</p>
<div class="ep-scroll"><table class="table"><caption>Sumy według waluty budżetu</caption><thead><tr><th>Waluta</th><th>Planowane</th><th>Rzeczywiste</th></tr></thead><tbody>
<?php foreach ($org['totals'] as $currency=>$budget): ?><tr><th scope="row"><?= $h($currency) ?></th><td><?= $h($budgetText($budget,'planned',$currency)) ?></td><td><?= $h($budgetText($budget,'actual',$currency)) ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section>
<section class="ep-section" aria-labelledby="ep-hq-teams"><h2 id="ep-hq-teams">Zespoły kampanii</h2>
<p>Przekaż właścicielowi kampanii kod centrali <strong><?= $h($org['join_code']) ?></strong>. Po zgłoszeniu zespołu zatwierdź jego dołączenie.</p>
<?php if (!$org['teams']): ?><p>Brak zgłoszeń i połączonych zespołów.</p><?php endif; ?>
<?php foreach ($org['teams'] as $team): $snap = $team['snapshot']; ?>
<article class="ep-section"><h3><?= $h($team['title']) ?></h3><p><?= $h(LcepCoordination::KINDS[$team['kind']]) ?> · <?= $h($team['area_label']) ?><?= $team['currency'] ? ' · ' . $h($team['currency']) : '' ?></p>
<?php if ($team['state'] === 'pending'): ?><p>Oczekuje na decyzję centrali.</p>
<form method="post" action="<?= $h($saveUrl) ?>"><?php $fields('approve', ['revision'=>$team['revision'],'team'=>$team['campaign_id']]); ?><button class="btn btn-primary">Przyjmij zespół</button></form>
<?php else: ?>
<h4>Przydział budżetu</h4>
<?php $showAllocation($team['allocation_cents'], $team['currency'], $snap); ?>
<?php if ($team['currency']): ?>
<form method="post" action="<?= $h($saveUrl) ?>" class="ep-actions">
<?php $fields('allocation', ['revision'=>$team['revision'], 'team'=>$team['campaign_id']]);
$allocInput = $team['allocation_cents'] === null ? '' : intdiv((int)$team['allocation_cents'], 100) . ',' . str_pad((string)((int)$team['allocation_cents'] % 100), 2, '0', STR_PAD_LEFT);
if (($draft['intent'] ?? '') === 'allocation' && ($draft['team'] ?? '') === (string)$team['campaign_id']) $allocInput = $draft['allocation_amount'] ?? ''; ?>
<label class="ep-field">Przydział operacyjny (<?= $h($team['currency']) ?>)<input class="input" name="allocation_amount" inputmode="decimal" value="<?= $h($allocInput) ?>">
<small>Wyczyść pole, aby zdjąć przydział. Zero oznacza przydział 0.</small></label><button class="btn">Zapisz przydział</button></form>
<?php else: ?><p>Zespół musi opublikować zestawienie, aby udostępnić walutę tej kampanii.</p><?php endif; ?>
<?php if ($org['brief']): ?><p>Wytyczne <?= (int)$org['brief_version'] ?> · <?= (int)$team['ack_version'] === (int)$org['brief_version'] ? 'Przyjęto ' . $h($team['ack_at']) . ' UTC' : 'Oczekuje na potwierdzenie' ?></p><?php endif; ?>
<?php if ($snap): ?><p>Opublikowano <?= $h($snap['published_at']) ?> UTC.</p>
<dl><dt>Koszt planowany</dt><dd><?= $h($budgetText($snap['budget'],'planned',$snap['currency'])) ?></dd><dt>Koszt rzeczywisty</dt><dd><?= $h($budgetText($snap['budget'],'actual',$snap['currency'])) ?></dd>
<dt>Zadania</dt><dd><?= $h($progress($snap['tasks'])) ?></dd></dl><?php $showActivity($snap); ?>
<?php else: ?><p>Zespół nie udostępnia obecnie zestawienia.</p><?php endif; endif; ?>
<form method="post" action="<?= $h($saveUrl) ?>"><?php $fields('disconnect', ['revision'=>$team['revision'],'team'=>$team['campaign_id']]); ?><button class="btn"><?= $team['state'] === 'pending' ? 'Odrzuć zgłoszenie' : 'Odłącz zespół' ?></button></form>
</article><?php endforeach; ?></section>
<section class="ep-section" aria-labelledby="ep-brief"><h2 id="ep-brief">Wytyczne dla połączonych zespołów</h2>
<?php if ($org['brief']): ?><p>Obowiązuje wersja <?= (int)$org['brief_version'] ?> z <?= $h($org['brief']['published_at']) ?> UTC.</p><?php endif; ?>
<form method="post" action="<?= $h($saveUrl) ?>"><?php $fields('brief',['revision'=>$org['revision']]); ?>
<label class="ep-field">Tytuł wytycznych<input class="input" name="title" required maxlength="180" value="<?= $h($briefFields['title'] ?? '') ?>"></label>
<label class="ep-field">Co mają zrobić zespoły?<textarea class="textarea" name="body" required maxlength="3000" rows="4"><?= $h($briefFields['body'] ?? '') ?></textarea></label>
<label class="ep-field">Termin (opcjonalnie)<input class="input" type="date" name="due" value="<?= $h($briefFields['due'] ?? '') ?>"></label>
<div class="ep-grid"><label class="ep-field">Nazwa udostępnianego materiału<input class="input" name="material_name" maxlength="150" value="<?= $h($materialFields['name'] ?? '') ?>"></label>
<label class="ep-field">Link HTTPS do folderu lub widoku projektu Canva<input class="input" type="url" name="material_url" maxlength="1500" value="<?= $h($materialFields['url'] ?? '') ?>"></label></div>
<p>Sprawdź dostęp odbiorców u dostawcy. Wklej link do udostępniania. Publikacja nowej wersji wymaga nowego potwierdzenia od zespołów.</p>
<button class="btn btn-primary">Opublikuj wytyczne</button></form></section>
<?php if ($org['owner']): ?><section class="ep-section" aria-labelledby="ep-access"><h2 id="ep-access">Koordynatorzy centrali</h2>
<p>Koordynator może przyjmować i odłączać zespoły, ustalać przydziały budżetu, czytać zestawienia i publikować wytyczne.</p>
<?php foreach ($org['members'] as $member): ?><form method="post" action="<?= $h($saveUrl) ?>" class="ep-actions"><?php $fields('removeMember',['revision'=>$org['revision'],'uid'=>$member['uid']]); ?>
<span><?= $h($member['users_name']) ?> (<?= (int)$member['uid'] ?>)</span><button class="btn">Odbierz dostęp</button></form><?php endforeach; ?>
<form method="post" action="<?= $h($saveUrl) ?>" class="ep-actions"><?php $fields('addMember',['revision'=>$org['revision']]); ?>
<label class="ep-field">Login lub ID konta LimeSurvey<input name="uid" class="input" maxlength="150" required></label><button class="btn">Dodaj koordynatora</button></form></section><?php endif; ?>
<?php elseif ($campaign): ?>
<p><a href="<?= $h(LcepAdmin::url(-$campaign['id'], 'panel', ['tab'=>'planner'])) ?>">Wróć do planera kampanii</a></p>
<h1>Współpraca z centralą</h1><p><?= $h($campaign['title']) ?></p>
<?php if ($campaign['state'] === 'closed'): ?>
<p>Kampania działa samodzielnie.</p><?php if ($campaign['owner']): ?>
<form method="post" action="<?= $h($saveUrl) ?>" class="ep-section"><?php $fields('request',['revision'=>$campaign['revision']]); ?>
<h2>Zgłoś zespół do centrali</h2><p>Centrala otrzyma nazwę kampanii, obszar, rodzaj zespołu i walutę budżetu (<?= $h($campaign['currency']) ?>). Po przyjęciu zespół zdecyduje, kiedy zgłosi budżet i postęp.</p>
<label class="ep-field">Kod od koordynatora centrali<input class="input" name="join_code" required minlength="32" maxlength="32" autocomplete="off" value="<?= $h($draft['join_code'] ?? '') ?>"></label>
<label class="ep-field">Rodzaj zespołu<select class="select" name="kind"><?php foreach (LcepCoordination::KINDS as $key=>$label): ?><option value="<?= $h($key) ?>"<?= $key === ($draft['kind'] ?? '') ? ' selected' : '' ?>><?= $h($label) ?></option><?php endforeach; ?></select></label>
<button class="btn btn-primary">Wyślij zgłoszenie</button></form><?php endif; ?>
<?php else: ?><p>Centrala <strong><?= $h($campaign['office']) ?></strong> · <?= $h(LcepCoordination::KINDS[$campaign['kind']]) ?></p>
<?php if ($campaign['state'] === 'pending'): ?><p>Zgłoszenie oczekuje na przyjęcie przez centralę.</p><?php else: ?>
<section class="ep-section" aria-labelledby="ep-allocation"><h2 id="ep-allocation">Przydział budżetu</h2>
<?php $showAllocation($campaign['allocation_cents'], $campaign['currency'], $campaign['snapshot']); ?></section>
<section class="ep-section" aria-labelledby="ep-local-brief"><h2 id="ep-local-brief">Wytyczne centrali</h2>
<?php if (!$campaign['brief']): ?><p>Centrala jeszcze nie opublikowała wytycznych.</p><?php else: $b = $campaign['brief']; ?>
<h3><?= $h($b['title']) ?></h3><p><?= nl2br($h($b['body'])) ?></p><p>Wersja <?= (int)$campaign['brief_version'] ?> · <?= $h($b['published_at']) ?> UTC<?= $b['due'] ? ' · Termin ' . $h($b['due']) : '' ?></p>
<?php if ($b['material']): ?><p><a href="<?= $h($b['material']['url']) ?>" target="_blank" rel="noopener noreferrer"><?= $h($b['material']['name']) ?></a></p><?php endif; ?>
<?php if ($campaign['brief_version'] === $campaign['ack_version']): ?><p>Zespół potwierdził przyjęcie tej wersji.</p>
<?php elseif ($campaign['edit']): ?><form method="post" action="<?= $h($saveUrl) ?>"><?php $fields('ack',['revision'=>$campaign['revision'],'brief_version'=>$campaign['brief_version']]); ?>
<button class="btn">Potwierdź przyjęcie wytycznych</button></form><?php endif; endif; ?></section>
<section class="ep-section" aria-labelledby="ep-local-report"><h2 id="ep-local-report">Zestawienie dla centrali</h2>
<?php if ($snap = $campaign['snapshot']): ?><p>Centrala widzi zestawienie opublikowane <?= $h($snap['published_at']) ?> UTC.</p>
<p>Planowane <?= $h($budgetText($snap['budget'],'planned',$snap['currency'])) ?> · rzeczywiste <?= $h($budgetText($snap['budget'],'actual',$snap['currency'])) ?> · <?= $h($progress($snap['tasks'])) ?></p>
<?php $showActivity($snap); ?>
<?php if ($campaign['edit']): ?><form method="post" action="<?= $h($saveUrl) ?>"><?php $fields('withdraw',['revision'=>$campaign['revision']]); ?><button class="btn">Wycofaj zestawienie</button></form><?php endif; ?>
<?php else: ?><p>Zespół nie udostępnia obecnie zestawienia centrali.</p><?php endif; ?>
<?php if ($campaign['edit']): $p = $campaign['preview']; ?>
<h3>Podgląd przed publikacją</h3><p>Planowane <?= $h($budgetText($p['budget'],'planned',$p['currency'])) ?> · rzeczywiste <?= $h($budgetText($p['budget'],'actual',$p['currency'])) ?> · <?= $h($progress($p['tasks'])) ?></p>
<form method="post" action="<?= $h($saveUrl) ?>"><?php $fields('publish',['activity_form'=>'multiple','revision'=>$campaign['revision'],'planner_revision'=>$campaign['planner_revision']]); ?>
<fieldset><legend>Wydarzenia do przekazania centrali</legend>
<?php if (!$p['events']): ?><p>Brak wydarzeń w kalendarzu kampanii.</p><?php endif; ?>
<?php foreach ($p['events'] as $key=>$event): ?><label class="ep-field"><span><input class="checkbox" type="checkbox" name="map_events[]" value="<?= $h($key) ?>"<?= in_array($key,$draft['map_events'] ?? [],true) ? ' checked' : '' ?>> <?= $h($eventText($event)) ?></span></label><?php endforeach; ?>
<label class="ep-field"><span><input class="checkbox" type="checkbox" name="event_map" value="1"<?= ($draft['event_map'] ?? '') === '1' ? ' checked' : '' ?>> Udostępnij obszary zaznaczonych wydarzeń i ich punkty z dołączonych tras</span></label></fieldset>
<fieldset><legend>Zatwierdzone trasy na mapie centrali</legend>
<?php foreach ($p['route_days'] as $day): ?><label class="ep-field"><span><input class="checkbox" type="checkbox" name="map_routes[]" value="<?= $h($day) ?>"<?= in_array($day,$draft['map_routes'] ?? [],true) ? ' checked' : '' ?>> <?= $h($day) ?></span></label><?php endforeach; ?></fieldset>
<?php if (!$p['route_days']): ?><p>Trasa pojawi się na liście po zatwierdzeniu jej w <a href="<?= $h(LcepAdmin::url(-$campaign['id'], 'panel', ['tab'=>'routes'])) ?>">Trasach kampanii</a>.</p><?php endif; ?>
<p>Centrala dostanie powyższe kwoty i liczniki, tytuły i daty zaznaczonych wydarzeń oraz kolejność i współrzędne przystanków wybranych tras. Każda publikacja zastępuje poprzednie zestawienie.</p>
<input type="hidden" name="activity_complete" value="1"><button class="btn" type="submit" name="preview_publication" value="1">Sprawdź wybrane aktywności</button>
<?php if (isset($releasePreview)): ?><section id="ep-publication-preview" aria-label="Podgląd wybranych aktywności"><h4>Aktywności przygotowane do publikacji</h4>
<?php $showActivity($releasePreview, true); if (!$releasePreview['event'] && !$releasePreview['route']): ?><p>Zestawienie obejmie jedynie budżet i liczniki zadań.</p><?php endif; ?></section><?php endif; ?>
<button class="btn btn-primary" type="submit">Opublikuj zestawienie dla centrali</button></form><?php endif; ?></section>
<?php endif; if ($campaign['owner']): ?><form method="post" action="<?= $h($saveUrl) ?>" class="ep-section"><?php $fields('leave',['revision'=>$campaign['revision']]); ?><button class="btn"><?= $campaign['state'] === 'pending' ? 'Wycofaj zgłoszenie' : 'Odłącz kampanię od centrali' ?></button></form><?php endif; endif; ?>
<?php else: ?><h1>Moje centrale kampanii</h1>
<section class="ep-section" aria-label="Centrale dostępne na tym koncie">
<?php if (!$directory): ?><p>Na tym koncie nie masz jeszcze dostępu do centrali. Właściciel centrali może dodać Cię jako koordynatora.</p>
<?php else: ?><ul><?php foreach ($directory as $o): ?><li><a href="<?= $h(LcepCoordinationAdmin::url(['org'=>$o['id']])) ?>"><?= $h($o['title']) ?></a> · <?= $h($countries[$o['country']]) ?></li><?php endforeach; ?></ul><?php endif; ?></section>
<?php if ($canCreate): ?><form class="ep-section" method="post" action="<?= $h($saveUrl) ?>"><?php $fields('create',['request_id'=>bin2hex(random_bytes(16))]); ?>
<h2>Załóż centralę</h2><label class="ep-field">Nazwa centrali<input class="input" required name="title" maxlength="180"></label>
<label class="ep-field">Kraj kampanii<select class="select" name="country"><?php foreach ($countries as $iso=>$label): ?><option value="<?= $h($iso) ?>"<?= $iso === 'PL' ? ' selected' : '' ?>><?= $h($label) ?></option><?php endforeach; ?></select></label>
<button class="btn btn-primary">Utwórz centralę</button></form><?php endif; endif; ?>
</main></body></html>
