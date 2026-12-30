<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/Text.php';
final class LcepCoordinationAdmin
{
    public static function url(array $context = [], $action = 'coordination'): string
    {
        return App()->createUrl('plugins/direct', ['plugin'=>'LimeControlElectionPolls','function'=>$action] + $context);
    }

    private function redirect(array $context): void
    {
        App()->getController()->redirect(self::url($context), true, 303);
    }

    public function dispatch($action): void
    {
        $request = App()->request;
        $post = $action === 'coordinationSave';
        header('Cache-Control: private, no-store');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self'; frame-ancestors 'self'; base-uri 'none'");
        if (!$post && $action !== 'coordination') throw new CHttpException(404);
        if ($request->requestType !== ($post ? 'POST' : 'GET')) throw new CHttpException(405);
        if (App()->user->isGuest) {
            if ($post) throw new CHttpException(401);
            App()->user->setReturnUrl($request->getUrl());
            App()->getController()->redirect(App()->createUrl('admin/authentication/sa/login'));
            return;
        }
        if ($post) {
            $token = $request->getPost($request->csrfTokenName);
            if (!is_string($token) || !hash_equals((string)$request->csrfToken, $token)) throw new CHttpException(403);
        }
        $context = [];
        foreach (['org', 'campaign'] as $key) {
            $raw = $request->getQuery($key);
            if ($raw === null) continue;
            if ($context || ($id = filter_var($raw, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]])) === false) throw new CHttpException(404);
            $context[$key] = $id;
        }
        $error = '';
        $draft = [];
        $releasePreview = null;
        if ($post) {
            $input = [];
            foreach (['intent','title','country','request_id','revision','uid','due','body','material_name','material_url',
                'join_code','kind','team','allocation_amount','event_id','event_map','map_route','map_events','map_routes','activity_form','activity_complete','preview_publication','brief_version','planner_revision'] as $field) {
                $input[$field] = $request->getPost($field);
            }
            try {
                if (isset($context['campaign']) && $input['intent'] === 'publish' && $input['preview_publication'] === '1') {
                    $input['intent'] = 'previewPublication';
                    $releasePreview = LcepCoordination::localAction($context['campaign'], $input);
                    $draft = $input;
                } else {
                    $this->redirect($this->save($context, $input));
                    return;
                }
            } catch (DomainException $e) {
                http_response_code(422);
                $draft = array_filter($input, 'is_string');
                foreach (['map_events','map_routes'] as $field) {
                    unset($draft[$field]);
                    if (is_array($input[$field])) $draft[$field] = array_filter($input[$field], 'is_string');
                }
                $error = $e->getMessage();
            } catch (CHttpException $e) {
                if ($e->statusCode !== 409) throw $e;
                http_response_code(409);
                $error = $e->getMessage();
            }
        }
        $campaign = isset($context['campaign']) ? LcepCoordination::campaign($context['campaign']) : null;
        if ($releasePreview !== null && (empty($campaign['edit']) || $campaign['state'] !== 'active'
            || $campaign['revision'] !== (int)$draft['revision'] || $campaign['planner_revision'] !== (int)$draft['planner_revision'])) {
            $releasePreview = null;
            $draft = [];
            $error = LcepText::t('Zestawienie zmieniło się. Wybierz aktywności ponownie.');
            http_response_code(409);
        }
        $org = isset($context['org']) ? LcepCoordination::dashboard($context['org']) : null;
        $directory = !$context ? LcepCoordination::directory() : [];
        $canCreate = !$context && LcEpPollStore::canCreateCampaign();
        $csrfName = $request->csrfTokenName;
        $csrfToken = $request->csrfToken;
        $saveUrl = self::url($context, 'coordinationSave');
        $assets = App()->assetManager->publish(dirname(__DIR__) . '/assets');
        require dirname(__DIR__) . '/views/coordination.php';
        App()->end();
    }

    private function save(array $context, array $input): array
    {
        $op = $input['intent'];
        if (!$context && $op === 'create') return ['org'=>LcepCoordination::create($input)];
        if (isset($context['org'])) {
            $id = $context['org'];
            if (in_array($op, ['addMember','removeMember'], true)) LcepCoordination::member($id, $input);
            elseif ($op === 'brief') LcepCoordination::brief($id, $input);
            elseif (in_array($op, ['approve','disconnect','allocation'], true)) LcepCoordination::centralAction($id, LcepCoordination::number($input['team']), $input);
            else throw new CHttpException(404);
        } elseif (isset($context['campaign'])) {
            if ($op === 'request') LcepCoordination::request($context['campaign'], $input);
            else LcepCoordination::localAction($context['campaign'], $input);
        } else throw new CHttpException(404);
        return $context;
    }
}
