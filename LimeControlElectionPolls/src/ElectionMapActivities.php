<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/Text.php';
require_once __DIR__ . '/CampaignRoute.php';
require_once __DIR__ . '/FieldRoutes.php';

final class LcepElectionMapActivities
{
    /** Join coordinates only through an explicit event–stop link in the selected route version. */
    private static function route(string $day, array $stops, array &$events, bool $numbered): array
    {
        $result = [];
        foreach ($stops as $index=>$stop) {
            $point = LcEpRouteGeography::confirmedPoint($stop);
            $label = $numbered ? LcepText::t('Przystanek {0}', [($index + 1)]) : (($stop['label'] ?? '') ?: $stop['location']);
            $result[] = ['label'=>$label, 'point'=>$point];
            $id = $stop['event_id'] ?? '';
            if ($point !== null && isset($events[$id]) && $events[$id]['start'] <= $day && $events[$id]['end'] >= $day
                && !in_array($point, $events[$id]['points'], true)) {
                $events[$id]['points'][] = $point;
            }
        }
        return ['date'=>$day, 'stops'=>$result];
    }

    public static function local(int $campaignId): array
    {
        if ($campaignId < 1) throw new CHttpException(403);
        return self::localPlanner(-$campaignId);
    }

    public static function localPlanner(int $key): array
    {
        $plan = LcEpPollStore::planner($key);
        if (!$plan) throw new CHttpException(404);
        $storageKey = $plan['storage_key'];
        $events = $routes = [];
        foreach ($plan['events'] as $event) {
            $events[$event['id']] = self::event($event) + ['team'=>$plan['title']];
        }
        $db = App()->db;
        if ($db->schema->getTable($db->tablePrefix . 'lcep_routes')) {
            $rows = $db->createCommand()->select('route_day,payload')->from(LcEpCampaignRoute::TABLE)
                ->where('sid=:s', [':s'=>$storageKey])->order('route_day')->query();
            foreach ($rows as $row) {
                $saved = json_decode($row['payload'], true, 8, JSON_THROW_ON_ERROR);
                $routes[] = self::route($row['route_day'], $saved['stops'] ?? $saved, $events, false) + ['team'=>$plan['title']];
            }
        }
        if (!LcEpPollStore::canReadPlanner($key) || !LcEpPollStore::canReadPlanner($storageKey)) throw new CHttpException(403);
        $revision = $db->createCommand()->select('revision')->from(LcEpPollStore::PROJECT)->where('sid=:s', [':s'=>$storageKey])->queryScalar();
        if ((int)$revision !== (int)$plan['revision']) throw new CHttpException(409, LcepText::t('Kampania zmieniła się. Wczytaj mapę ponownie.'));
        return ['country'=>$plan['country'], 'title'=>$plan['title'], 'area'=>$plan['area'], 'events'=>array_values($events), 'routes'=>$routes];
    }

    public static function event(array $event): array
    {
        return ['title'=>$event['title'], 'start'=>$event['start'], 'end'=>$event['end'], 'area'=>$event['area'] ?? null, 'points'=>[]];
    }

    /** Support the single-item form and the current multiple selection without repeating an item. */
    private static function selection(array $input, string $many, string $one, int $width): array
    {
        $values = $input[$many] ?? [];
        if (!is_array($values)) throw new DomainException(LcepText::t('Wybierz pozycje z listy kampanii.'));
        if (($input[$one] ?? '') !== '') $values[] = $input[$one];
        $selected = [];
        foreach ($values as $value) {
            if (!is_string($value) || $value === '' || strlen($value) > $width) throw new DomainException(LcepText::t('Nieprawidłowy wybór aktywności.'));
            $selected[$value] = true;
        }
        return array_keys($selected);
    }

    /** Called under the planner lock for both the preview and the publication. */
    public static function publication(int $campaignId, array $input, array $available): array
    {
        if (($input['activity_form'] ?? '') === 'multiple' && ($input['activity_complete'] ?? '') !== '1') {
            throw new DomainException(LcepText::t('Nie odebrano pełnego wyboru. Wskaż mniej pozycji i spróbuj ponownie.'));
        }
        $ids = self::selection($input, 'map_events', 'event_id', 64);
        $days = self::selection($input, 'map_routes', 'map_route', 10);
        sort($days, SORT_STRING);
        $locations = ($input['event_map'] ?? '') === '1';
        if ($locations && !$ids) throw new DomainException(LcepText::t('Wybierz wydarzenia, których lokalizację chcesz opublikować.'));
        $events = [];
        foreach ($ids as $id) {
            if (!isset($available[$id])) throw new DomainException(LcepText::t('Wybierz aktualne wydarzenie z tej kampanii.'));
            $event = $available[$id];
            $events[$id] = $locations ? $event : array_intersect_key($event, array_flip(['title','start','end']));
        }
        // Only selected events with the explicit location permission receive points from released routes.
        $linked = $locations ? $events : [];
        $routes = [];
        foreach ($days as $day) {
            $stops = LcEpFieldRoutes::approvedStopsForMap(-$campaignId, $day);
            $routes[] = self::route($day, $stops, $linked, true);
        }
        $events = array_values($locations ? $linked : $events);
        $output = ['event'=>array_shift($events), 'route'=>array_shift($routes)];
        if ($events) $output['additional_events'] = $events;
        if ($routes) $output['additional_routes'] = $routes;
        return $output;
    }

    /** Read both older single-item snapshots and multi-day releases. */
    public static function reported(array $snapshot): array
    {
        $events = $snapshot['additional_events'] ?? [];
        $routes = $snapshot['additional_routes'] ?? [];
        if (isset($snapshot['event'])) array_unshift($events, $snapshot['event']);
        if (isset($snapshot['route'])) array_unshift($routes, $snapshot['route']);
        return ['events'=>$events, 'routes'=>$routes];
    }

    /** Read only released copies. Access to the HQ grants no access to local planners. */
    public static function headquarters(int $orgId): array
    {
        require_once __DIR__ . '/Coordination.php';
        $office = LcepCoordination::dashboard($orgId);
        $teams = $events = $routes = [];
        foreach ($office['teams'] as $team) {
            $snap = $team['snapshot'];
            if ($team['state'] !== 'active' || !$snap) continue;
            $teamId = (int)$team['campaign_id'];
            $teams[$teamId] = $team['title'];
            $activity = self::reported($snap);
            foreach ($activity['events'] as $event) $events[] = $event + ['area'=>null, 'points'=>[], 'team'=>$team['title'], 'teamId'=>$teamId];
            foreach ($activity['routes'] as $route) $routes[] = $route + ['team'=>$team['title'], 'teamId'=>$teamId];
        }
        return ['country'=>$office['country'], 'title'=>$office['title'], 'area'=>$office['country'], 'teams'=>$teams, 'events'=>$events, 'routes'=>$routes];
    }
}
