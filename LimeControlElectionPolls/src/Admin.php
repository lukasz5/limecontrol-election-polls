<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/Text.php';
require_once __DIR__ . '/ReportCsv.php';
require_once __DIR__ . '/LocalArchive.php';
require_once __DIR__ . '/RoutePlanning.php';
require_once __DIR__ . '/FieldRoutes.php';
require_once __DIR__ . '/CampaignCountries.php';

class LcepAdmin
{
    public static function projectsUrl($action = 'plannerProjects')
    {
        return App()->createUrl('plugins/direct', ['plugin' => 'LimeControlElectionPolls', 'function' => $action]);
    }

    public static function url($sid, $action, array $query = [])
    {
        return App()->createUrl('plugins/direct', [
            'plugin' => 'LimeControlElectionPolls',
            'function' => $action,
        ] + ($sid < 0 ? ['campaign' => -(int)$sid] : ['sid' => (int)$sid]) + $query);
    }

    private static function fieldUrl($share, $action = 'fieldRoute', $absolute = false)
    {
        $params = ['plugin'=>'LimeControlElectionPolls','function'=>$action,'share'=>$share];
        return $absolute ? App()->createAbsoluteUrl('plugins/direct', $params) : App()->createUrl('plugins/direct', $params);
    }

    public static function takeNotice(string $key): string
    {
        $user = App()->user;
        $notice = (string) $user->getState($key, '');
        if ($notice !== '') {
            $user->removeState($key);
        }
        return $notice;
    }

    public function dispatch($action)
    {
        $methods = ['panel' => 'GET', 'plannerProjects' => 'GET', 'export' => 'GET', 'ballot' => 'GET', 'save' => 'POST', 'addEvent' => 'POST',
            'savePlannerEvent' => 'POST', 'savePlannerTask' => 'POST', 'saveRoute' => 'POST',
            'createCampaign' => 'POST', 'attachWaves' => 'POST', 'saveCampaignMember' => 'POST',
            'fieldRoute'=>'GET','fieldVisit'=>'POST','fieldManage'=>'POST'];
        $request = App()->request;
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        if (!isset($methods[$action])) {
            throw new CHttpException(404);
        }
        if ($request->requestType !== $methods[$action]) {
            throw new CHttpException(405);
        }
        if (App()->user->isGuest) {
            if ($action === 'fieldRoute') {
                $share = self::fieldId($request);
                App()->user->setReturnUrl(self::fieldUrl($share));
                App()->getController()->redirect(App()->createUrl('admin/authentication/sa/login'));
                return;
            }
            if (in_array($action, ['panel', 'plannerProjects'], true)) {
                App()->user->setReturnUrl($request->getUrl());
                App()->getController()->redirect(App()->createUrl('admin/authentication/sa/login'));
            }
            throw new CHttpException(401);
        }
        if ($methods[$action] === 'POST') {
            $submitted = $request->getPost($request->csrfTokenName);
            if (!is_string($submitted) || !hash_equals((string) $request->csrfToken, $submitted)) {
                throw new CHttpException(403, LcepText::t('Odśwież formularz i spróbuj ponownie.'));
            }
        }
        if ($action === 'plannerProjects' || $action === 'createCampaign') {
            $this->projects($action === 'createCampaign');
            App()->end();
            return;
        }
        if (in_array($action, ['fieldRoute','fieldVisit'], true)) {
            $this->field($action);
            App()->end();
            return;
        }
        $campaign = $request->getQuery('campaign');
        $isCampaign = $campaign !== null;
        $id = filter_var($isCampaign ? $campaign : $request->getQuery('sid'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id || ($isCampaign && $request->getQuery('sid') !== null) || (!$isCampaign && !Survey::model()->findByPk($id))) {
            throw new CHttpException(404);
        }
        $sid = $isCampaign ? -$id : $id;
        $tab = $request->getQuery('tab', $isCampaign ? 'planner' : 'report');
        $planning = ($action === 'panel' && (in_array($tab, ['planner','routes'], true) || ($isCampaign && $tab === 'history')))
            || in_array($action, ['savePlannerEvent', 'savePlannerTask','saveRoute','fieldManage'], true);
        $management = ($action === 'panel' && in_array($tab, ['attach','members'], true)) || in_array($action, ['attachWaves','saveCampaignMember'], true);
        if (($management && !$isCampaign) || ($isCampaign && !$management && !$planning)) {
            throw new CHttpException(404);
        }
        $committee = $action === 'panel' && $tab === 'committee';
        $readable = $management ? LcEpPollStore::canManageCampaign($id) : ($committee ? LcEpPollStore::canReadCommittee($sid)
            : ($planning ? LcEpPollStore::canReadPlanner($sid) : LcEpPollStore::canRead($sid)));
        if (!$readable) {
            throw new CHttpException(403);
        }
        $canEdit = $management || ($planning ? LcEpPollStore::canEditPlanner($sid) : LcEpPollStore::canEdit($sid));
        if ($action === 'panel') {
            $this->render($sid, $canEdit, $tab);
        } elseif ($action === 'export') {
            $this->export($sid);
        } elseif ($action === 'ballot') {
            if ((LcEpPollStore::load($sid)['country'] ?? 'PL') !== 'PL') throw new CHttpException(404);
            $this->ballot();
        } else {
            if (!$canEdit) {
                throw new CHttpException(403);
            }
            $this->write($sid, $action);
        }
        App()->end();
    }

    private static function fieldId($request)
    {
        $share = $request->getQuery('share');
        if (!is_string($share) || !preg_match('/^[a-f0-9]{32}$/D', $share)) throw new CHttpException(404);
        return $share;
    }

    /** The share URL uses only the field snapshot and grants scoped to that publication. */
    private function field($action)
    {
        $request = App()->request;
        $share = self::fieldId($request);
        $url = self::fieldUrl($share);
        $error = '';
        if ($action === 'fieldVisit') {
            try {
                LcEpFieldRoutes::visit($share, $request->getPost('version'), $request->getPost('stop_index'));
                App()->user->setState('lcep-field-notice', $share);
                App()->getController()->redirect($url . '#ep-field-progress');
                return;
            } catch (CHttpException $e) {
                if ($e->statusCode !== 409) throw $e;
                http_response_code(409);
                $error = LcepText::t('Trasa została ponownie zatwierdzona. Sprawdź aktualną listę przed oznaczeniem wizyty.');
            } catch (DomainException $e) {
                http_response_code(422);
                $error = $e->getMessage();
            }
        }
        $model = ['field'=>LcEpFieldRoutes::view($share), 'visitUrl'=>self::fieldUrl($share, 'fieldVisit'),
            'fieldUrl'=>$url, 'assets'=>App()->assetManager->publish(dirname(__DIR__) . '/assets'),
            'csrfName'=>$request->csrfTokenName, 'csrfToken'=>$request->csrfToken,
            'notice'=>self::takeNotice('lcep-field-notice') === $share ? LcepText::t('Zapisano wizytę.') : '', 'error'=>$error];
        $this->htmlHeaders();
        require dirname(__DIR__) . '/views/fieldRoute.php';
    }

    private function projects($create)
    {
        $request = App()->request;
        $canCreate = LcEpPollStore::canCreateCampaign();
        $countries = LcepCampaignCountries::names();
        $country = 'PL';
        $input = [];
        $error = '';
        if ($create) {
            if (!$canCreate) throw new CHttpException(403);
            foreach (['title','area','request_id','country','currency'] as $field) {
                $value = $request->getPost($field);
                if ($value !== null) $input[$field] = $value;
            }
            try {
                $selection = $input['country'] ?? 'PL';
                if (!is_string($selection) || !isset($countries[$selection])) throw new DomainException(LcepText::t('Wybierz kraj dostępny w planerze.'));
                $country = $selection;
                $previous = $request->getPost('area_country', $country);
                if ($request->getPost('intent') === 'choose_country' || $previous !== $country) {
                    if ($previous !== $country) {
                        $input['area'] = $country;
                        unset($input['currency']);
                    }
                } else {
                    $id = LcEpPollStore::createCampaign($input);
                    App()->user->setState('lcep-notice-' . (-$id), LcepText::t('Utworzono kampanię.'));
                    App()->getController()->redirect(self::url(-$id, 'panel', ['tab'=>'planner']));
                    return;
                }
            } catch (DomainException $e) {
                http_response_code(422);
                $error = $e->getMessage();
            }
        }
        $projects = LcEpPollStore::plannerProjects(true);
        foreach ($projects as &$project) {
            $sid = $project['entryTab'] === 'committee' && !empty($project['campaign_id']) ? $project['wave1_sid'] : $project['sid'];
            $project['url'] = self::url($sid, 'panel', ['tab'=>$project['entryTab']]);
            $project['areaLabel'] = LcepCampaignCountries::label($project['country'] ?? 'PL', $project['area']);
        }
        unset($project);
        $model = ['projects'=>$projects, 'canCreate'=>$canCreate, 'input'=>$input, 'error'=>$error,
            'countries'=>$countries, 'country'=>$country, 'territories'=>$canCreate ? LcepCampaignCountries::territories($country) : [],
            'csrfName'=>$request->csrfTokenName, 'csrfToken'=>$request->csrfToken,
            'coordinationUrl'=>LcepCoordinationAdmin::url(), 'createUrl'=>self::projectsUrl('createCampaign'), 'assets'=>App()->assetManager->publish(dirname(__DIR__) . '/assets'),
            'backUrl'=>App()->createUrl('dashboard/view')];
        $this->htmlHeaders();
        require dirname(__DIR__) . '/views/plannerProjects.php';
    }

    private function ballot()
    {
        $request = App()->request;
        $year = filter_var($request->getQuery('year'), FILTER_VALIDATE_INT);
        $wave = filter_var($request->getQuery('wave'), FILTER_VALIDATE_INT);
        $code = $request->getQuery('area');
        $organ = $request->getQuery('organ', 'sejmik');
        if (!is_int($year) || !in_array($wave, [1, 2], true) || !is_string($code) || !is_string($organ)
            || !isset(LcepLocalArchive::ORGANS[$organ])) {
            throw new CHttpException(404);
        }
        require_once __DIR__ . '/Ballot.php';
        if ($organ === 'sejmik') {
            if (!preg_match('/^D:\d{2}:[1-9]\d?$/D', $code)) {
                throw new CHttpException(404);
            }
            $district = LcepPkwCatalog::area($year, $code);
            if (!$district) {
                throw new CHttpException(404);
            }
            $xml = LcepBallot::lss($year, $district, $wave);
            $filename = sprintf('sejmik-%d-%s-fala-%d.lss', $year, str_replace(':', '-', $code), $wave);
        } else {
            $page = $this->localPage($year, $organ, $code);
            if (!LcepLocalArchive::hasBallot($page)) {
                throw new CHttpException(404, LcepText::t('W tym okręgu lub turze brak karty do głosowania.'));
            }
            // Respondents get a Polish ballot whatever the administrator's language.
            $xml = LcepText::using('pl', function () use ($year, $organ, $code, $wave) {
                $page = $this->localPage($year, $organ, $code);
                $title = LcepLocalArchive::title($page);
                $question = ($page['race']['card_type'] ?? '') === 'yes_no'
                    ? 'Którą odpowiedź wybrałaby Pani lub wybrałby Pan na tej karcie z jednym kandydatem?'
                    : 'Na kogo oddałaby Pani lub oddałby Pan głos spośród kandydatów na tej karcie?';
                return LcepBallot::survey($wave, LcepLocalArchive::options($page), $title . ' · ' . $year,
                    'Rekonstrukcja historycznej karty z danych PKW. ' . $title . ' · ' . $year,
                    $question . ' ' . $title . ' · ' . $year);
            });
            $filename = sprintf('%s-%d-%s-okreg-%d-tura-%d-fala-%d.lss', $organ, $year,
                str_replace(':', '-', $code), $page['district'], $page['round'], $wave);
        }
        header('Content-Type: application/xml; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo $xml;
    }

    private function localPage($year, $organ, $area)
    {
        $district = filter_var(App()->request->getQuery('district', 0), FILTER_VALIDATE_INT);
        $round = filter_var(App()->request->getQuery('round', 1), FILTER_VALIDATE_INT);
        if ($district === false || $round === false) {
            throw new CHttpException(400);
        }
        $page = LcepLocalArchive::page($year, $organ, $area, $district, $round);
        if (!$page) {
            throw new CHttpException(404, LcepText::t('Brak wyników dla wybranego organu, obszaru, okręgu lub tury.'));
        }
        return $page;
    }

    private function canExport($config)
    {
        if (!$config) {
            return false;
        }
        foreach (['wave1', 'wave2'] as $wave) {
            if (!Permission::model()->hasSurveyPermission((int) $config[$wave]['sid'], 'responses', 'export')) {
                return false;
            }
        }
        return true;
    }

    private function export($sid)
    {
        $config = LcEpPollStore::load($sid);
        if (!$this->canExport($config)) {
            throw new CHttpException(403);
        }
        try {
            $report = LcEpPollStore::report($sid);
        } catch (DomainException $e) {
            throw new CHttpException(422, $e->getMessage());
        }
        $current = LcEpPollStore::load($sid);
        if (!$current || $current['revision'] !== $config['revision'] || !$this->canExport($current)) {
            throw new CHttpException(409, LcepText::t('Projekt uległ zmianie. Odśwież raport.'));
        }
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="sondaz-' . (int) $sid . '.csv"');
        $stream = fopen('php://output', 'wb');
        LcepReportCsv::write($stream, $config, $report);
        fclose($stream);
    }

    private function write($sid, $action)
    {
        $request = App()->request;
        $eventFields = ['title', 'area', 'source', 'status', 'start', 'end', 'revision', 'request_id'];
        $fields = [
            'save' => ['title', 'area', 'sponsor', 'method', 'design', 'wave1', 'wave2', 'revision'],
            'addEvent' => $eventFields,
            'savePlannerEvent' => array_merge($eventFields, ['id', 'responsible', 'planned_cost', 'actual_cost']),
            'savePlannerTask' => ['id', 'request_id', 'revision', 'title', 'responsible', 'due', 'status', 'link', 'planned_cost', 'actual_cost'],
            'saveRoute' => ['route_date','stops','revision','request_id','form_complete','departure','proposal_token'],
            'fieldManage' => ['field_action','route_date','revision','version','request_id','recipients'],
            'attachWaves' => ['sponsor','method','design','wave1','wave2','revision'],
            'saveCampaignMember' => ['uid','role','revision'],
        ];
        $tab = ['save' => 'setup', 'addEvent' => 'events', 'savePlannerEvent' => 'planner', 'savePlannerTask' => 'planner',
            'attachWaves'=>'attach', 'saveCampaignMember'=>'members', 'saveRoute'=>'routes', 'fieldManage'=>'routes'][$action];
        $redirectQuery = ['tab'=>['setup'=>'report', 'attach'=>'planner'][$tab] ?? $tab];
        if ($tab === 'planner' && ($month = $this->plannerMonth($request)) !== null) {
            $redirectQuery['month'] = $month;
        }
        $input = [];
        foreach ($fields[$action] as $key) {
            $value = $request->getPost($key);
            if ($value !== null) {
                $input[$key] = $value;
            }
        }
        try {
            switch ($action) {
                case 'save': LcEpPollStore::save($sid, $input); break;
                case 'addEvent': LcEpPollStore::addEvent($sid, $input); break;
                case 'savePlannerEvent': LcEpPollStore::saveEvent($sid, $input); break;
                case 'savePlannerTask': LcEpPollStore::saveTask($sid, $input); break;
                case 'saveRoute':
                    $op = $request->getPost('route_action', 'save');
                    $locate = $request->getPost('locate_index');
                    $choice = $request->getPost('geocoded_point');
                    if ($locate !== null || $choice !== null) {
                        $candidates = LcEpRoutePlanning::locate($input, $locate, $choice, $request->getPost('candidate_index'), LcEpPollStore::plannerCountry($sid));
                        $this->render($sid, true, 'routes', '', $input, $action, '', $candidates);
                        return;
                    }
                    if ($op === 'add') {
                        $input = LcEpCampaignRoute::appendStop($input);
                        $this->render($sid, true, 'routes', '', $input, $action);
                        return;
                    }
                    if (in_array($op, ['suggest','road'], true)) {
                        LcEpCampaignRoute::submittedDay($input);
                        $this->render($sid, true, 'routes', '', $input, $action, $op);
                        return;
                    }
                    if ($op === 'apply') {
                        LcEpRoutePlanning::apply($sid, $input);
                    } elseif ($op === 'save') {
                        LcEpCampaignRoute::save($sid, $input);
                    } else {
                        throw new DomainException(LcepText::t('Wybierz działanie dla trasy.'));
                    }
                    $redirectQuery['route_date'] = $input['route_date'];
                    break;
                case 'fieldManage':
                    switch ($input['field_action'] ?? '') {
                        case 'publish': LcEpFieldRoutes::publish($sid, $input); break;
                        case 'team': LcEpFieldRoutes::audience($sid, $input); break;
                        case 'revoke': LcEpFieldRoutes::revoke($sid, $input); break;
                        default: throw new DomainException(LcepText::t('Wybierz działanie dla zespołu w terenie.'));
                    }
                    $redirectQuery['route_date'] = $input['route_date'];
                    break;
                case 'attachWaves': LcEpPollStore::attachWaves(-$sid, $input); break;
                case 'saveCampaignMember':
                    LcEpPollStore::setCampaignMember(-$sid, $input['uid'] ?? null, $input['role'] ?? null, $input['revision'] ?? null);
                    break;
            }
            $message = ['save' => LcepText::t('Zapisano konfigurację fal.'), 'addEvent' => LcepText::t('Zapisano wydarzenie.'),
                'savePlannerEvent' => LcepText::t('Zapisano wydarzenie.'), 'savePlannerTask' => LcepText::t('Zapisano zadanie.'),
                'fieldManage'=>['publish'=>LcepText::t('Zatwierdzono trasę dla zespołu w terenie.'), 'team'=>LcepText::t('Zapisano skład zespołu terenowego.'),
                    'revoke'=>LcepText::t('Wycofano udostępnienie trasy.')][$input['field_action'] ?? ''] ?? '', 'saveRoute'=>LcepText::t('Zapisano trasę.'), 'attachWaves'=>LcepText::t('Podłączono obie fale do kampanii.'), 'saveCampaignMember'=>LcepText::t('Zapisano dostęp do kampanii.')];
            App()->user->setState('lcep-notice-' . $sid, $message[$action]);
            App()->getController()->redirect(self::url($sid, 'panel', $redirectQuery) . ($action === 'fieldManage' ? '#ep-field-share' : ($action === 'saveRoute' ? '#ep-route' : '')));
        } catch (DomainException $e) {
            http_response_code(422);
            $this->render($sid, true, $tab, $e->getMessage(), $input, $action);
        }
    }

    private function plannerMonth($request): ?string
    {
        $month = $request->getQuery('month');
        if ($month !== null && (!is_string($month) || !preg_match('/^\d{4}-(?:0[1-9]|1[0-2])$/D', $month)
                || $month < '1900-01' || $month > '9998-12')) {
            throw new CHttpException(400, LcepText::t('Wybierz poprawny miesiąc kalendarza.'));
        }
        return $month;
    }

    private function countryArchive(string $country, string $scope): array
    {
        $request = App()->request;
        $contests = LcepCampaignCountries::contests($country);
        $contest = $request->getQuery('contest');
        if ($contest === null) {
            $contest = array_key_first($contests);
            foreach ($contests as $key => $title) {
                if (isset(LcepCampaignCountries::areas($country, $key)[$scope])) { $contest = $key; break; }
            }
        }
        if (!is_string($contest) || !isset($contests[$contest])) throw new CHttpException(404, LcepText::t('Brak takich wyborów w kraju kampanii.'));
        $areas = LcepCampaignCountries::areas($country, $contest);
        $requested = $request->getQuery('area');
        $area = $requested ?? (isset($areas[$scope]) ? $scope : $country);
        if (!is_string($area) || !isset($areas[$area])) throw new CHttpException(404, LcepText::t('Brak wyniku dla tego obszaru w wybranych wyborach.'));
        return ['contests'=>$contests, 'contest'=>$contest, 'areas'=>$areas, 'area'=>$area,
            'fallback'=>$requested === null && $area !== $scope, 'result'=>LcepCampaignCountries::result($country, $contest, $area)];
    }

    private function plannerEntry($id, array $entries, $canEdit)
    {
        if ($id === null || $id === '') {
            return null;
        }
        if (!$canEdit) {
            throw new CHttpException(403);
        }
        if (is_string($id)) {
            foreach ($entries as $entry) {
                if ($entry['id'] === $id) {
                    return $entry;
                }
            }
        }
        throw new CHttpException(404, LcepText::t('Brak wpisu w tym projekcie.'));
    }

    private function render($sid, $canEdit, $tab, $error = '', array $input = [], $action = '', $routeMode = '', $candidates = null)
    {
        if (!in_array($tab, ['report', 'setup', 'events', 'history', 'planner', 'committee','routes','attach','members'], true)) {
            throw new CHttpException(404);
        }
        $request = App()->request;
        if ($tab === 'setup' && !$canEdit) {
            throw new CHttpException(403);
        }
        $planner = $editEvent = $editTask = $month = $committee = $routeDate = null;
        if ($tab === 'committee') {
            $committee = LcEpPollStore::committeeReport($sid, $request->getQuery('areas', []));
            $config = $committee ? array_intersect_key($committee, array_flip(['title','country','area','wave1','wave2'])) : null;
            if (!empty($committee['selection_error'])) {
                http_response_code(422);
                $error = $committee['selection_error'];
            }
        } elseif (in_array($tab, ['planner','routes','attach','members'], true) || ($sid < 0 && $tab === 'history')) {
            $month = $this->plannerMonth($request);
            if ($tab === 'routes') {
                $routeWrite = in_array($action, ['saveRoute','fieldManage'], true);
                $routeDate = $routeWrite ? ($input['route_date'] ?? null) : $request->getQuery('route_date');
                if ($routeDate !== null && !LcEpCampaignRoute::validDay($routeDate)) {
                    if (!$routeWrite) throw new CHttpException(400, LcepText::t('Wybierz poprawną datę trasy.'));
                    $routeDate = null;
                }
                $planner = LcEpCampaignRoute::planner($sid, $routeDate);
            } else {
                $planner = LcEpPollStore::planner($sid);
            }
            $config = $planner;
            if ($tab !== 'planner' && !$planner) throw new CHttpException(404);
            if ($tab === 'attach' && !empty($planner['wave1'])) {
                throw new CHttpException(409, LcepText::t('Kampania ma już podłączone fale.'));
            }
            $eventId = $action === 'savePlannerEvent' ? ($input['id'] ?? null) : $request->getQuery('edit_event');
            $taskId = $action === 'savePlannerTask' ? ($input['id'] ?? null) : $request->getQuery('edit_task');
            if ($eventId && $taskId) {
                throw new CHttpException(400, LcepText::t('Wybierz jeden wpis do edycji.'));
            }
            $editEvent = $this->plannerEntry($eventId, $planner['events'] ?? [], $canEdit);
            $editTask = $this->plannerEntry($taskId, $planner['tasks'] ?? [], $canEdit);
        } else {
            $config = LcEpPollStore::load($sid);
        }
        $report = null;
        if ($config && in_array($tab, ['report', 'events'], true)) {
            try {
                $report = LcEpPollStore::report($sid);
            } catch (DomainException $e) {
                $error = $error ?: $e->getMessage();
            }
        }
        $country = $config['country'] ?? 'PL';
        $isPkw = $country === 'PL';
        $pkwHistory = $isPkw && $tab === 'history';
        if ($tab === 'history' && $request->getQuery('country', $country) !== $country) throw new CHttpException(404);
        $foreignArchive = !$isPkw && $tab === 'history' ? $this->countryArchive($country, $config['area']) : null;
        $organ = $pkwHistory ? $request->getQuery('organ', 'sejmik') : 'sejmik';
        if (!is_string($organ) || !isset(LcepLocalArchive::ORGANS[$organ])) {
            throw new CHttpException(404);
        }
        $years = $organ === 'sejmik' ? LcepPkwCatalog::years() : LcepLocalArchive::years($organ);
        $year = $pkwHistory ? filter_var($request->getQuery('year', 2024), FILTER_VALIDATE_INT) : 2024;
        if (!in_array($year, $years, true)) {
            throw new CHttpException(404, LcepText::t('Ten rocznik jest niedostępny.'));
        }
        $code = $pkwHistory ? $request->getQuery('area', 'PL') : 'PL';
        if ($pkwHistory && $sid < 0 && $organ === 'sejmik' && $request->getQuery('area') === null
            && LcepPkwCatalog::area($year, $config['area'])) $code = $config['area'];
        if (!is_string($code) || strlen($code) > 64) {
            throw new CHttpException(400);
        }
        $sejmikHistory = $pkwHistory && $organ === 'sejmik';
        $local = $organ === 'sejmik' ? null : $this->localPage($year, $organ, $code);
        $precinct = $pkwHistory ? $request->getQuery('precinct') : null;
        if ($precinct !== null && (!is_string($precinct) || !isset($local['race']['precincts'][$precinct]))) {
            throw new CHttpException(404, LcepText::t('Brak obwodu na wybranej karcie.'));
        }
        $localYearAreas = [];
        if ($local) {
            foreach ($years as $vintage) {
                if ($vintage === $year || LcepLocalArchive::name($vintage, $organ, $code) !== null) {
                    $localYearAreas[$vintage] = $code;
                }
            }
        }
        $area = $sejmikHistory ? LcepPkwCatalog::area($year, $code) : null;
        if ($sejmikHistory && $area === null) {
            throw new CHttpException(404, LcepText::t('Brak jednostki w wybranej elekcji.'));
        }
        $historicalLinks = [];
        $yearAreas = [];
        $scope = $tab === 'history' ? $code : ($config['area'] ?? '');
        if ($isPkw && ($tab === 'report' || $sejmikHistory) && preg_match('/^(?:PL|W:\d{2}|P:\d{4}|[GB]:\d{6})$/D', $scope)) {
            foreach ($years as $vintage) {
                $match = $area && $vintage === $year ? $area : LcepPkwCatalog::area($vintage, $scope);
                if ($match) {
                    $yearAreas[$vintage] = $scope;
                    $historicalLinks[] = ['year' => $vintage, 'name' => $match['name'],
                        'url' => self::url($sid, 'panel', ['tab' => 'history', 'year' => $vintage, 'area' => $scope])];
                }
            }
        }
        $raceQuery = [];
        $canDraw = false;
        if ($area && $area['level'] === 'okreg') {
            $raceQuery = ['year' => $year, 'area' => $code];
            $canDraw = true;
        } elseif ($local && LcepLocalArchive::hasBallot($local)) {
            $raceQuery = LcepLocalArchive::query($local);
            $canDraw = !empty($local['race']['precincts']);
        }
        $isCampaign = $sid < 0;
        $researchSid = $isCampaign ? ($planner['wave1_sid'] ?? null) : $sid;
        $canResearch = $researchSid && LcEpPollStore::canRead($researchSid);
        $canConfigure = $researchSid && LcEpPollStore::canEdit($researchSid);
        $canManageExit = !$isCampaign && LcepExitAdmin::canManage($sid);
        $campaignId = $planner['campaign_id'] ?? null;
        $canReadPlanner = LcEpPollStore::canReadPlanner($sid);
        $ownPlanner = $campaignId && $canReadPlanner && LcEpPollStore::canReadPlanner(-$campaignId);
        $manageCampaign = $campaignId && LcEpPollStore::canManageCampaign($campaignId);
        $panelUrl = static function (array $params) use ($sid, $researchSid, $campaignId) {
            $targetTab = $params['tab'] ?? null;
            if ($campaignId && in_array($targetTab, ['members','attach','planner','routes','history'], true)) {
                return self::url(-$campaignId, 'panel', $params);
            }
            return self::url($researchSid ?: $sid, 'panel', $params);
        };
        $model = [
            'country'=>$country, 'countryName'=>LcepCampaignCountries::names()[$country],
            'scopeLabel'=>$config ? LcepCampaignCountries::label($country, $config['area']) : '',
            'countryArchive'=>$foreignArchive,
            'manageCampaign'=>$manageCampaign, 'isCampaign'=>$isCampaign, 'hasWaves'=>!empty($config['wave1']),
            'campaignMembers'=>$tab === 'members' ? LcEpPollStore::campaignMembers($campaignId) : [],
            'memberInput'=>$tab === 'members' ? $input : [], 'memberUrl'=>self::url($sid, 'saveCampaignMember'),
            'routeDate'=>$routeDate,
            'routeSlots'=>$request->getQuery('route_slots'), 'routeSaveUrl'=>self::url($sid, 'saveRoute'),
            'routeInput'=>$action === 'saveRoute' ? $input : [],
            'projectsUrl'=>self::projectsUrl(), 'surveyReportUrl'=>$canResearch && !empty($config['wave1']) ? self::url($researchSid, 'panel', ['tab'=>'report']) : '',
            'planner' => $planner, 'editEvent' => $editEvent, 'editTask' => $editTask,
            'committee' => $committee, 'canReadCommittee' => $researchSid && LcEpPollStore::canReadCommittee($researchSid),
            'canReadPlanner' => $canReadPlanner,
            'coordinationUrl' => $ownPlanner ? LcepCoordinationAdmin::url(['campaign'=>$campaignId]) : '',
            'electionMapUrl' => $canReadPlanner && $config
                ? LcepElectionMapAdmin::url($ownPlanner || $isCampaign ? ['campaign'=>$campaignId ?: -$sid] : ['sid'=>$sid]) : '',
            'materialsUrl' => $ownPlanner ? self::url(-$campaignId, 'campaignMaterials') : '',
            'plannerOnly' => !$canResearch,
            'canConfigure' => $canConfigure,
            'calendarMonth' => $month,
            'plannerEventUrl' => self::url($sid, 'savePlannerEvent', $month === null ? [] : ['month' => $month]),
            'plannerTaskUrl' => self::url($sid, 'savePlannerTask', $month === null ? [] : ['month' => $month]),
            'plannerEventInput' => $action === 'savePlannerEvent' ? $input : [],
            'plannerTaskInput' => $action === 'savePlannerTask' ? $input : [],
            'sid' => $sid, 'config' => $config, 'report' => $report, 'events' => $report['events'] ?? [],
            'area' => $area, 'years' => $years, 'year' => $year,
            'metadata' => $area ? LcepPkwCatalog::metadata($year) : [],
            'historicalLinks' => $historicalLinks, 'yearAreas' => $yearAreas,
            'organ' => $organ, 'local' => $local, 'localYearAreas' => $localYearAreas, 'precinct' => $precinct,
            'exitUrl' => $isPkw && $researchSid && LcepExitAdmin::canView($researchSid) ? self::url($researchSid, 'exitPoll') : '',
            'exitPresetUrl' => $canManageExit && $canDraw ? self::url($sid, 'exitPoll', ['preset' => 1] + $raceQuery) : '',
            'ballotUrls' => $raceQuery && !$isCampaign ? [
                1 => self::url($sid, 'ballot', ['wave' => 1] + $raceQuery),
                2 => self::url($sid, 'ballot', ['wave' => 2] + $raceQuery),
            ] : [],
            'tab' => $tab, 'canEdit' => $canEdit, 'error' => $error,
            'projectInput' => in_array($tab, ['setup','attach'], true) ? $input : [],
            'eventInput' => $tab === 'events' ? $input : [],
            'notice' => self::takeNotice('lcep-notice-' . $sid),
            'assets' => App()->assetManager->publish(dirname(__DIR__) . '/assets'),
            'csrfName' => $request->csrfTokenName, 'csrfToken' => $request->csrfToken,
            'url' => self::url($sid, 'panel'),
            'scope' => is_string($request->getQuery('scope')) && preg_match('/^(?:PL|W:\d{2}|P:\d{4}|[GB]:\d{6})$/D', $request->getQuery('scope'))
                ? $request->getQuery('scope') : null,
            'exportUrl' => $report && $this->canExport($config) ? self::url($sid, 'export') : '',
            'panelUrl' => $panelUrl,
            'saveUrl' => self::url($sid, $tab === 'attach' ? 'attachWaves' : 'save'), 'eventUrl' => self::url($sid, 'addEvent'),
            'backUrl' => $isCampaign ? self::projectsUrl() : App()->createUrl('surveyAdministration/view', ['surveyid' => $sid]),
        ];
        if ($config && in_array($tab, ['planner', 'events', 'setup'], true) && $canEdit) {
            $model['eventAreas'] = LcepCampaignCountries::territories($country);
            if (!$isPkw && $tab !== 'setup' && $config['area'] !== $country) {
                $parents = LcepCampaignCountries::parents($country);
                $model['eventAreas'] = array_filter($model['eventAreas'], static function ($code) use ($parents, $config) {
                    return LcepCampaignCountries::contains($parents, $config['area'], $code)
                        || LcepCampaignCountries::contains($parents, $code, $config['area']);
                }, ARRAY_FILTER_USE_KEY);
            }
        }
        $tiles = $tab === 'routes' && $request->getQuery('map_tiles') === '1';
        if ($tab === 'routes') {
            if ($routeMode !== '' && (string)$planner['revision'] !== ($input['revision'] ?? null)) {
                throw new CHttpException(409, LcepText::t('Trasa uległa zmianie. Wczytaj jej aktualną wersję.'));
            }
            $model['routeAnalysis'] = LcEpRoutePlanning::overview($planner, $routeMode, $tiles);
            if ($request->getQuery('campaign_map') === '1') {
                $model['campaignMap'] = LcEpRoutePlanning::campaignMap($planner);
            }
            $model['routeCandidates'] = $candidates;
            if ($canEdit) {
                $share = LcEpFieldRoutes::manage($sid, $planner['route_day'], $planner);
                $routeDays = array_unique(array_merge($planner['route_days'], LcEpFieldRoutes::activeDays($sid)));
                sort($routeDays, SORT_STRING);
                $model['planner']['route_days'] = $routeDays;
                if ($share) {
                    $share['changed'] = $share['draft_changed'];
                    $share['url'] = $share['active'] ? self::fieldUrl($share['share_id'], 'fieldRoute', true) : null;
                }
                $model['fieldShare'] = $share;
                $model['fieldScriptNonce'] = base64_encode(random_bytes(18));
                $model['fieldManageUrl'] = self::url($sid, 'fieldManage');
                $model['fieldAttempt'] = $action === 'fieldManage' ? ($input['field_action'] ?? null) : null;
                $model['fieldRecipientsInput'] = ($action === 'fieldManage' && is_string($input['recipients'] ?? null)) ? $input['recipients'] : null;
            }
            $model['routeActionsUrl'] = self::url($sid, 'saveRoute', $tiles ? ['map_tiles'=>'1'] : []);
            $model['routeTileToggleUrl'] = self::url($sid, 'saveRoute', $tiles ? [] : ['map_tiles'=>'1']);
            if ($routeMode !== '') $model['routeInput'] = [];
        }
        if ($model['plannerOnly']) {
            $model['backUrl'] = self::projectsUrl();
        }
        $this->htmlHeaders($tiles, $model['fieldScriptNonce'] ?? null);
        require dirname(__DIR__) . '/views/panel.php';
    }

    private function htmlHeaders(bool $tiles = false, ?string $fieldNonce = null)
    {
        header('Content-Type: text/html; charset=UTF-8');
        $script = $fieldNonce === null ? '' : " script-src 'nonce-$fieldNonce';";
        $tileOrigin = $tiles ? ' ' . 'https://tile.openstreetmap.org' : '';
        if ($tiles) header('Referrer-Policy: strict-origin');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self' data:$tileOrigin; form-action 'self'; frame-ancestors 'self'; base-uri 'none';$script");
    }
}
