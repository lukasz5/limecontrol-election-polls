<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/Text.php';
require_once __DIR__ . '/ElectionMapData.php';
require_once __DIR__ . '/ElectionMapCanvas.php';
require_once __DIR__ . '/ElectionMapUnit.php';
require_once __DIR__ . '/ElectionMapActivities.php';

final class LcepElectionMapAdmin
{
    public static function url(array $query): string
    {
        return App()->createUrl('plugins/direct',['plugin'=>'LimeControlElectionPolls','function'=>'electionMap'] + $query);
    }

    private function input(string $name, string $default = ''): string
    {
        $value = App()->request->getQuery($name, $default);
        if (!is_string($value) || strlen($value)>512) throw new CHttpException(400);
        return $value;
    }

    private function date(string $name): string
    {
        $value = $this->input($name);
        if ($value !== '' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$value,$m) || !checkdate((int)$m[2],(int)$m[3],(int)$m[1]))) {
            throw new CHttpException(422,LcepText::t('Wybierz prawidłową datę.'));
        }
        return $value;
    }

    public function dispatch(): void
    {
        header('Cache-Control: private, no-store');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        $r = App()->request;
        if ($r->requestType !== 'GET') throw new CHttpException(405);
        if (App()->user->isGuest) {
            App()->user->setReturnUrl($r->getUrl());
            App()->getController()->redirect(App()->createUrl('admin/authentication/sa/login'));
            return;
        }
        $ids = [];
        foreach (['campaign','org','sid'] as $name) {
            $raw = $r->getQuery($name);
            if ($raw === null) continue;
            $id = filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if (!$id) throw new CHttpException(404);
            $ids[$name] = $id;
        }
        if (count($ids) !== 1) throw new CHttpException(404);
        $context = $ids;
        $id = reset($ids);
        $isHq = isset($ids['org']);
        $plannerKey = isset($ids['sid']) ? $id : -$id;
        $activity = $isHq ? LcepElectionMapActivities::headquarters($id) : LcepElectionMapActivities::localPlanner($plannerKey);
        $teams = $activity['teams'] ?? [];
        $teamId = $this->input('team');
        if ($teamId !== '' && (!$isHq || !isset($teams[$teamId]))) throw new CHttpException(404);
        $country = $activity['country'];
        $contests = LcepCampaignCountries::contests($country);
        $contest = $this->input('contest',array_key_first($contests));
        $layer = LcepElectionMapData::layer($country,$contest);
        foreach (['unit','note','metricLabel','attribution'] as $key) $layer[$key] = LcepText::t($layer[$key] ?? '');
        $features = $layer['features'];
        $oldContest = $this->input('previous',$contest);
        $defaultArea = $activity['area'] ?? $country;
        $archiveAreas = $country === 'PL' ? [$country=>LcepText::t('Polska')] : LcepCampaignCountries::areas($country,$contest);
        $areas = [$country=>LcepCampaignCountries::names()[$country]] + array_map(static function ($f){return $f['name'];},$features) + $archiveAreas;
        if ($country === 'PL' && !isset($areas[$defaultArea])) {
            $scope = LcepPkwCatalog::area((int)substr($contest,-4),$defaultArea);
            if ($scope) $areas[$defaultArea] = $scope['name'];
        }
        $area = $oldContest === $contest ? $this->input('area',$defaultArea) : $defaultArea;
        if (!isset($areas[$area]) && $area === $defaultArea) $area = $country;
        if (!isset($areas[$area])) throw new CHttpException(404,LcepText::t('Obszar nie występuje w tych wyborach.'));
        $metrics = [];
        foreach ($features as $feature) foreach ($feature['values'] as $option=>$value) $metrics[(string)$option] = true;
        ksort($metrics,SORT_NATURAL | SORT_FLAG_CASE);
        $metric = $oldContest === $contest ? $this->input('metric') : '';
        if ($metric !== '' && !isset($metrics[$metric])) throw new CHttpException(404,LcepText::t('Miara nie występuje w tych wyborach.'));
        $from = $this->date('from');
        $to = $this->date('to');
        if ($from && $to && $from>$to) throw new CHttpException(422,LcepText::t('Data końcowa poprzedza początek zakresu.'));
        $show = $this->input('show','both');
        if (!in_array($show,['both','events','routes','none'],true)) throw new CHttpException(400);
        $events = $routes = $eventAreas = $related = [];
        foreach ($activity['events'] as $event) {
            if ($show === 'none' || $show === 'routes' || ($from && $event['end'] < $from) || ($to && $event['start'] > $to)) continue;
            if ($teamId !== '' && (int)$event['teamId'] !== (int)$teamId) continue;
            $code = $event['area'] ?? '';
            if (!array_key_exists($code,$related)) $related[$code] = LcepElectionMapData::unitForEvent($country,$contest,$code,$features);
            $event['unit'] = $related[$code];
            if (!$event['points'] && $event['unit'] !== null) $eventAreas[$event['unit']] = true;
            $events[] = $event;
        }
        foreach ($activity['routes'] as $route) {
            if ($show === 'none' || $show === 'events' || ($from && $route['date'] < $from) || ($to && $route['date'] > $to)) continue;
            if ($teamId !== '' && (int)$route['teamId'] !== (int)$teamId) continue;
            $routes[] = $route;
        }
        $shape = LcEpRouteMap::country($country);
        $focus = LcepElectionMapData::unitsForArea($country,$contest,$area,$features);
        $canvas = new LcepElectionMapCanvas($shape,$features,$focus);
        $unitActivity = isset($features[$area]) ? (new LcepElectionMapUnit($features[$area]['polygons']))->activity($area,$events,$routes) : null;
        $result = LcepElectionMapData::result($country,$contest,$area);
        $query = $context + ['contest'=>$contest,'metric'=>$metric,'show'=>$show,'from'=>$from,'to'=>$to];
        if ($teamId !== '') $query['team'] = $teamId;
        $url = static function (string $unit) use ($query) { return self::url($query+['area'=>$unit]); };
        $base = self::url($context);
        parse_str((string)parse_url($base,PHP_URL_QUERY),$hidden);
        $back = $isHq ? LcepCoordinationAdmin::url($context) : LcepAdmin::url($plannerKey,'panel',['tab'=>'planner']);
        $assets = App()->assetManager->publish(dirname(__DIR__) . '/assets');
        $nonce = base64_encode(random_bytes(18));
        header('Content-Type: text/html; charset=utf-8');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'nonce-$nonce'; form-action 'self'; frame-ancestors 'self'; base-uri 'none'");
        require dirname(__DIR__) . '/views/electionMap.php';
        App()->end();
    }
}
