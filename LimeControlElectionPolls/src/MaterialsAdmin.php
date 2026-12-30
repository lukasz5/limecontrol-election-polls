<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/Text.php';
require_once __DIR__ . '/CampaignMaterials.php';

final class LcepMaterialsAdmin
{
    private $providers;

    public function __construct(?LcepMaterialProviders $providers = null)
    {
        $this->providers = $providers ?? new LcepMaterialProviders();
    }

    public static function handles($action): bool
    {
        return in_array($action, ['campaignMaterials','materialAction','materialCanvaReturn','materialOpen'], true);
    }

    public function dispatch($action): void
    {
        if (!self::handles($action)) throw new CHttpException(404);
        header('Cache-Control: private, no-store');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        $r = App()->request;
        if ($r->requestType !== ($action === 'materialAction' ? 'POST' : 'GET')) throw new CHttpException(405);
        if (App()->user->isGuest) {
            if ($action === 'campaignMaterials') {
                App()->user->setReturnUrl($r->getUrl());
                $this->redirect(App()->createUrl('admin/authentication/sa/login'));
                return;
            }
            throw new CHttpException(401);
        }
        if ($action === 'materialCanvaReturn') {
            $pending = LcepMaterialSession::pending($r->getQuery('state'));
            $id = $pending['campaign'];
            LcepCampaignMaterials::access($id, $pending['edit']);
            $notice = LcepText::t('Połączono konto Canva.');
            try {
                $token = $this->providers->exchange($pending, $r->getQuery('code'));
                LcepMaterialSession::put('canva.' . $id, $token, $token['ttl']);
            } catch (DomainException $error) {
                $notice = $r->getQuery('error') ? LcepText::t('Połączenie z Canva nie zostało zatwierdzone.') : $error->getMessage();
            }
            $this->finish($id, $notice);
            return;
        }
        $id = filter_var($r->getQuery('campaign'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!$id || $r->getQuery('sid') !== null) throw new CHttpException(404);
        LcepCampaignMaterials::access($id);
        if ($action === 'materialOpen') {
            try {
                $this->open($id, $r->getQuery('material_id'));
            } catch (DomainException $e) {
                $this->finish($id,$e->getMessage());
            }
            return;
        }
        if ($action === 'campaignMaterials') {
            $this->render($id);
            App()->end();
            return;
        }
        $csrf = $r->getPost($r->csrfTokenName);
        if (!is_string($csrf) || !hash_equals((string)$r->csrfToken,$csrf)) throw new CHttpException(403);
        try {
            $this->action($id,$r->getPost('intent'));
        } catch (DomainException $e) {
            http_response_code(422);
            $this->render($id,$e->getMessage());
            App()->end();
        }
    }

    private function redirect(string $url): void
    {
        App()->getController()->redirect($url,true,303);
    }

    private function finish(int $id, string $message): void
    {
        App()->user->setState('lcep-material-notice.' . $id, $message);
        $this->redirect(LcepAdmin::url(-$id,'campaignMaterials'));
    }

    private function account(string $name, int $id): array
    {
        $account = LcepMaterialSession::get($name . '.' . $id);
        if (!$account) throw new DomainException(LcepText::t('Połącz swoje konto {0} w tej kampanii.', [$name === 'canva' ? 'Canva' : 'Nextcloud']));
        return $account;
    }

    private function action(int $id, $intent): void
    {
        $r = App()->request;
        if (!is_string($intent)) throw new CHttpException(404);
        $cloud = 'cloud.' . $id;
        $canva = 'canva.' . $id;
        if (in_array($intent, ['attachLink','cloudConnect','cloudAttach','createDesign','attachDesign','remove'],true)) {
            LcepCampaignMaterials::access($id,true);
        }
        switch ($intent) {
            case 'attachLink':
                $link = LcepCampaignMaterials::link($r->getPost('link'));
                LcepCampaignMaterials::attach($id,$link['provider'],$link['target'],LcepCampaignMaterials::label($r->getPost('label')));
                break;
            case 'cloudConnect':
                if (!LcepMaterialSession::available() || !LcepMaterialProviders::cloudBase()) throw new DomainException(LcepText::t('Administrator musi skonfigurować połączenie Nextcloud.'));
                $account = LcepMaterialProviders::cloudLogin($r->getPost('cloud_user'),$r->getPost('app_password'));
                $this->providers->cloud($account,'',false);
                LcepMaterialSession::put($cloud,$account,28800);
                $this->finish($id,LcepText::t('Połączono konto Nextcloud.'));
                return;
            case 'cloudAttach':
                $path = LcepMaterialProviders::cloudPath($r->getPost('path'));
                if ($path === '') throw new DomainException(LcepText::t('Wybierz folder lub plik z listy.'));
                $object = $this->providers->cloud($this->account('cloud',$id),$path,false);
                LcepCampaignMaterials::attach($id,'nextcloud',LcepMaterialProviders::cloudBase() . '/index.php/f/' . $object['id'],$object['title']);
                break;
            case 'canvaConnect':
                $start = LcepMaterialProviders::oauthStart($id,(bool)LcEpPollStore::canEditPlanner(-$id));
                LcepMaterialSession::put('oauth',$start['pending'],600);
                $this->redirect($start['url']);
                return;
            case 'cloudForget':
            case 'canvaForget':
                LcepMaterialSession::forget($intent === 'cloudForget' ? $cloud : $canva);
                if ($intent === 'canvaForget') LcepMaterialSession::forget('oauth');
                $this->finish($id,LcepText::t('Odłączono konto w tej sesji.'));
                return;
            case 'createDesign':
                $account = $this->account('canva',$id);
                LcepCampaignMaterials::createDesign($id,$r->getPost('request_id'),LcepCampaignMaterials::label($r->getPost('label')),
                    $r->getPost('format','square'), function ($title,$format) use ($account) { return $this->providers->design($account,null,$title,$format); });
                break;
            case 'attachDesign':
                $design = $this->providers->design($this->account('canva',$id),LcepMaterialProviders::designId($r->getPost('design_id')));
                LcepCampaignMaterials::attach($id,'canva',$design['id'],$design['title']);
                break;
            case 'remove':
                LcepCampaignMaterials::remove($id,$r->getPost('material_id'));
                $this->finish($id,LcepText::t('Usunięto pozycję z biblioteki kampanii.'));
                return;
            default:
                throw new CHttpException(404);
        }
        $this->finish($id,LcepText::t('Materiał znajduje się w bibliotece kampanii.'));
    }

    private function open(int $id, $key): void
    {
        $row = LcepCampaignMaterials::get($id,$key);
        if ($row['provider'] === 'canva') {
            $design = $this->providers->design($this->account('canva',$id),$row['target']);
            $url = LcepMaterialProviders::designUrl($design,(bool)LcEpPollStore::canEditPlanner(-$id));
        } elseif ($row['provider'] === 'nextcloud') {
            $base = LcepMaterialProviders::cloudBase();
            if (!$base || !preg_match('~^' . preg_quote($base,'~') . '/index\.php/f/[1-9][0-9]{0,19}$~D',$row['target'])) throw new DomainException(LcepText::t('Sprawdź konfigurację serwera Nextcloud.'));
            $url = $row['target'];
        } else {
            $url = LcepCampaignMaterials::link($row['target'])['target'];
        }
        $this->redirect($url);
    }

    private function render(int $id, string $error = ''): void
    {
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self' https://www.canva.com; base-uri 'none'; frame-ancestors 'none'");
        header('Content-Type: text/html; charset=utf-8');
        $edit = (bool)LcEpPollStore::canEditPlanner(-$id);
        $common = LcepMaterialSession::available() && function_exists('curl_init');
        $cloud = LcepMaterialProviders::cloudBase() !== '' && $common && class_exists('DOMDocument');
        $cloudSession = $cloud && $edit ? LcepMaterialSession::get('cloud.' . $id) : null;
        $canva = LcepMaterialProviders::canvaConfigured() && $common;
        $canvaSession = $canva ? LcepMaterialSession::get('canva.' . $id) !== null : false;
        $showSetup = (!$cloud || !$canva) && $edit && Permission::model()->hasGlobalPermission('superadmin','read');
        $missing = [];
        if ($showSetup) {
            $checks = [
                'LCEP_MATERIALS_KEY'=>LcepMaterialSession::validKey(),
                'LCEP_NEXTCLOUD_URL'=>LcepMaterialProviders::cloudBase() !== '',
                'LCEP_CANVA_CLIENT_ID'=>(bool)getenv('LCEP_CANVA_CLIENT_ID'),
                'LCEP_CANVA_CLIENT_SECRET'=>(bool)getenv('LCEP_CANVA_CLIENT_SECRET'),
                'LCEP_CANVA_REDIRECT_URI'=>LcepMaterialProviders::validCallback(),
                'PHP cURL'=>function_exists('curl_init'), 'PHP OpenSSL'=>function_exists('openssl_encrypt'), 'PHP DOM'=>class_exists('DOMDocument'),
            ];
            $missing = array_keys(array_filter($checks, static function ($available) { return !$available; }));
        }
        $folder = '';
        $children = [];
        if ($cloudSession) {
            try {
                $folder = LcepMaterialProviders::cloudPath(App()->request->getQuery('folder',''));
                $children = $this->providers->cloud($cloudSession,$folder,true);
            } catch (DomainException $e) {
                if ($error === '') $error = $e->getMessage();
            }
        }
        $title = LcEpPollStore::planner(-$id)['title'];
        $items = LcepCampaignMaterials::items($id);
        $assets = App()->assetManager->publish(dirname(__DIR__) . '/assets');
        $notice = LcepAdmin::takeNotice('lcep-material-notice.' . $id);
        require dirname(__DIR__) . '/views/materials.php';
    }

}
