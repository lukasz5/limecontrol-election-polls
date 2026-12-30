<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/Text.php';
require_once __DIR__ . '/CampaignRoute.php';
require_once __DIR__ . '/RouteSchedule.php';
require_once __DIR__ . '/RouteMap.php';

final class LcEpRoutePlanning
{
    public static function overview(array $planner, string $mode, bool $tiles): array
    {
        $stops = $planner['route_stops'];
        $departure = $planner['departure'];
        $country = $planner['country'] ?? 'PL';
        $points = array_map(static function ($stop) use ($country) { return LcEpRouteGeography::point($stop, $country); }, $stops);
        $order = array_keys($stops);
        $missing = array_keys(array_filter($points, static function ($p) { return $p === null; }));
        $result = ['stops'=>$stops,'departure'=>$departure,'missing'=>$missing,'tiles'=>$tiles,
            'roadAvailable'=>LcEpRouteGeography::roadAvailable(),'geocodeAvailable'=>$country === 'PL' && LcEpRouteGeography::geocodeAvailable(),
            'suggestion'=>null,'proposalMap'=>null,'error'=>'','roadGeometry'=>false,'token'=>null];
        $road = $mode === 'road';
        try {
            $data = LcEpRouteGeography::matrix($stops, $road, $country);
        } catch (DomainException $e) {
            if (!$road) throw $e;
            $result['error'] = $e->getMessage();
            $data = LcEpRouteGeography::matrix($stops, false, $country);
            // A failed road request must not offer a proposal pretending to use the road network.
            $mode = '';
        }
        $result['source'] = $data['source'];
        $result['schedule'] = LcEpRouteSchedule::analyze($stops, $data['matrix'], $departure);
        $geometry = [];
        if ($mode === 'road' && !$missing && count($stops) > 1) {
            try {
                $geometry = LcEpRouteGeography::geometry($stops, $order, $country);
                $result['roadGeometry'] = (bool)$geometry;
            } catch (DomainException $e) {
                $result['error'] = $e->getMessage();
            }
        }
        $result['map'] = LcEpRouteMap::build($points, $order, $tiles, $geometry, $country);
        if (in_array($mode, ['road','suggest'], true) && !$missing && count($stops) > 1) {
            $next = LcEpRouteSchedule::suggest($stops, $data['matrix'], $departure);
            $result['suggestion'] = $next;
            $result['proposalMap'] = $next['changed'] ? LcEpRouteMap::build($points, $next['order'], false, [], $country) : null;
            if ($next['changed'] && $next['feasible'] === true) {
                $result['token'] = self::remember($planner, $next['order']);
            }
        }
        return $result;
    }

    /** Called on explicit request, after the caller authorizes this planner. */
    public static function campaignMap(array $planner): array
    {
        $country = $planner['country'] ?? 'PL';
        $routes = App()->db->createCommand()->select('route_day,payload')->from(LcEpCampaignRoute::TABLE)
            ->where('sid = :sid', [':sid'=>$planner['storage_key']])->order('route_day')->query();
        $days = $points = [];
        foreach ($routes as $row) {
            $route = json_decode($row['payload'], true, 8, JSON_THROW_ON_ERROR);
            $stops = $route['stops'] ?? $route;
            $first = count($points) + 1;
            foreach ($stops as $stop) {
                $point = LcEpRouteGeography::point($stop, $country);
                if ($point !== null) $points[] = $point;
            }
            $days[] = ['day'=>$row['route_day'], 'first'=>$first, 'last'=>count($points), 'total'=>count($stops)];
        }
        return ['days'=>$days, 'map'=>LcEpRouteMap::build($points, array_keys($points), false, [], $country, false)];
    }

    private static function remember(array $planner, array $order): string
    {
        $user = App()->user;
        $recent = array_filter($user->getState('lcep-route-proposals', []), static function ($p) { return $p['until'] >= time(); });
        $token = bin2hex(random_bytes(16));
        $recent[$token] = ['until'=>time()+3600,'key'=>(int)$planner['storage_key'],'revision'=>(int)$planner['revision'],
            'day'=>$planner['route_day'],'order'=>$order];
        $user->setState('lcep-route-proposals', array_slice($recent, -8, null, true));
        return $token;
    }

    public static function apply($sid, array $input): void
    {
        $day = LcEpCampaignRoute::submittedDay($input);
        $token = $input['proposal_token'] ?? '';
        $list = App()->user->getState('lcep-route-proposals', []);
        $proposal = is_string($token) ? ($list[$token] ?? null) : null;
        $planner = LcEpCampaignRoute::planner($sid, $day);
        if (!$proposal || !$planner || $proposal['until'] < time() || $proposal['key'] !== $planner['storage_key']
            || $proposal['day'] !== $day || (string)$proposal['revision'] !== ($input['revision'] ?? null)) {
            throw new CHttpException(409, LcepText::t('Propozycja wygasła lub dotyczy innej wersji trasy. Oblicz ją ponownie.'));
        }
        LcEpCampaignRoute::applyOrder($sid, $day, $proposal['order'], $proposal['revision'], $input['request_id'] ?? '');
    }

    /** Look up one address or copy a selected coordinate into this draft. No campaign write occurs. */
    public static function locate(array &$input, $searchIndex, $choice, $choiceIndex, string $country = 'PL'): ?array
    {
        if ($country !== 'PL') {
            throw new DomainException(LcepText::t('Dla trasy w tym kraju wpisz współrzędne przystanku.'));
        }
        LcEpCampaignRoute::submittedDay($input);
        $rows = $input['stops'] ?? null;
        $index = filter_var($searchIndex ?? $choiceIndex, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0,'max_range'=>79]]);
        if ($index === false || !is_array($rows) || count($rows) > LcEpCampaignRoute::MAX_STOPS || !isset($rows[$index]) || !is_array($rows[$index])) {
            throw new DomainException(LcepText::t('Wskaż przystanek w formularzu.'));
        }
        if ($searchIndex !== null) {
            $address = $rows[$index]['location'] ?? '';
            if (!is_string($address) || trim($address) === '' || mb_strlen($address)>300) {
                throw new DomainException(LcepText::t('Najpierw wpisz adres przystanku.'));
            }
            return ['index'=>$index,'choices'=>LcEpRouteGeography::geocode($address)];
        }
        if (!is_string($choice) || strlen($choice)>80 || !LcEpRouteGeography::coordinates($choice)) {
            throw new DomainException(LcepText::t('Wybierz poprawne współrzędne przystanku.'));
        }
        $input['stops'][$index]['point'] = $choice;
        return null;
    }
}
