<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// php tests/campaign_materials.php /path/to/limesurvey/vendor/yiisoft/yii/framework/yii.php
require $argv[1];
require __DIR__ . '/../LimeControlElectionPolls/src/PollStore.php';
require __DIR__ . '/../LimeControlElectionPolls/src/Admin.php';
require __DIR__ . '/../LimeControlElectionPolls/src/MaterialsAdmin.php';

class MaterialTestUser {
    public $id = 10, $isGuest = false, $state = [];
    public function getState($key,$default=null) { return $this->state[$key] ?? $default; }
    public function setState($key,$value) { $this->state[$key]=$value; }
    public function removeState($key) { unset($this->state[$key]); }
}
class MaterialTestRequest {
    public $requestType = 'GET', $csrfTokenName = 'csrf', $csrfToken = 'session-csrf', $query = [], $post = [];
    public function getQuery($key,$default=null) { return $this->query[$key] ?? $default; }
    public function getPost($key,$default=null) { return $this->post[$key] ?? $default; }
}
class MaterialTestApp {
    public $db, $user, $assetManager, $request, $redirect, $ended = 0;
    public function createUrl($route,$params=[]) { return '/' . $route . '?' . http_build_query($params); }
    public function getController() { return $this; }
    public function redirect($url) { $this->redirect = $url; }
    public function end() { ++$this->ended; }
    public function publish($path) { return '/assets'; }
}
function App() { return $GLOBALS['matApp']; }
class Permission {
    public static function model() { return new self(); }
    public function hasGlobalPermission($p,$a) { return ($p === 'lcep_planner' && $a === 'create' && App()->user->id === 10) || ($p === 'superadmin' && $a === 'read' && App()->user->id === 50); }
    public function hasSurveyPermission($sid,$p,$a) { return false; }
}
function check($ok,$label) { if (!$ok) throw new RuntimeException($label); }
function rejected($work,$code) {
    try { $work(); } catch (CHttpException $e) { check($e->statusCode === $code,'HTTP '.$e->statusCode); return; }
    catch (DomainException $e) { check($code === 422,'validation exception'); return; }
    throw new RuntimeException('Operation unexpectedly allowed');
}
function page($action,$query,$post=null) {
    App()->request->query = $query;
    App()->request->post = $post ?? [];
    App()->request->requestType = $post === null ? 'GET' : 'POST';
    App()->redirect = null;
    ob_start();
    try { $GLOBALS['admin']->dispatch($action); return ob_get_contents(); }
    finally { ob_end_clean(); }
}
function postMaterial($cid,$intent,$data=[]) {
    return page('materialAction',['campaign'=>$cid],['intent'=>$intent,'csrf'=>'session-csrf']+$data);
}
function davEntry($href,$id,$directory=false) {
    return '<d:response><d:href>'.$href.'</d:href><d:propstat><d:prop><oc:fileid>'.$id.'</oc:fileid><d:resourcetype>'.
        ($directory?'<d:collection/>':'').'</d:resourcetype></d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response>';
}

$app = $GLOBALS['matApp'] = new MaterialTestApp();
$app->assetManager = $app;
$app->user = new MaterialTestUser();
$app->request = new MaterialTestRequest();
$app->db = new CDbConnection('sqlite::memory:');
$app->db->tablePrefix = 'm_';
$app->db->active = true;
LcEpPollStore::install();
$c = LcEpPollStore::createCampaign(['title'=>'Biblioteka','area'=>'PL','request_id'=>str_repeat('1',32)]);
$c2 = LcEpPollStore::createCampaign(['title'=>'Drugi sztab','area'=>'PL','request_id'=>str_repeat('2',32)]);
$app->db->createCommand()->insert(LcEpPollStore::MEMBER,['campaign_id'=>$c,'uid'=>11,'role'=>'read']);
putenv('LCEP_NEXTCLOUD_URL=https://cloud.example/team');
putenv('LCEP_CANVA_CLIENT_ID=fixture-client');
putenv('LCEP_CANVA_CLIENT_SECRET=fixture-secret');
putenv('LCEP_CANVA_REDIRECT_URI=https://planner.example/canva/return');
putenv('LCEP_MATERIALS_KEY='.base64_encode(random_bytes(32)));
$calls = [];
$canCreate = 0;
$transport = function($method,$url,$headers,$body) use (&$calls,&$canCreate) {
    $calls[] = [$method,$url,$headers,$body];
    $root = '/team/remote.php/dav/files/field/';
    if ($method === 'PROPFIND') {
        check(in_array('Authorization: Basic '. base64_encode('field:app-pass'),$headers,true),'personal WebDAV login');
        $path = parse_url($url,PHP_URL_PATH);
        $data = davEntry($root,1,true);
        if ($path === $root && in_array('Depth: 1',$headers,true)) {
            $data .= davEntry($root.'Grafiki',42,true) . davEntry('/team/remote.php/dav/files/other/Secret',91) .
                davEntry($root.'Deep/file',99) . davEntry('https://other.example/file',65);
        } elseif (strpos($path,$root.'Grafiki') === 0) {
            $data = davEntry($root.'Grafiki',42,true) . davEntry($root.'Grafiki/Plakat%20A.pdf',43);
        }
        return [207,'<?xml version="1.0"?><d:multistatus xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns">'.$data.'</d:multistatus>'];
    }
    if (substr($url,-12) === '/oauth/token') {
        parse_str($body,$params);
        check($params['grant_type']==='authorization_code' && $params['code']==='fixture-code','token request');
        check(in_array('Authorization: Basic '.base64_encode('fixture-client:fixture-secret'),$headers,true),'confidential client');
        check($params['redirect_uri'] === getenv('LCEP_CANVA_REDIRECT_URI') && strlen($params['code_verifier'])>=43,'PKCE verifier');
        return [200,json_encode(['token_type'=>'Bearer','access_token'=>'token-user-'.App()->user->id,'refresh_token'=>'unused','expires_in'=>7200])];
    }
    check(in_array('Authorization: Bearer token-user-'.App()->user->id,$headers,true),'design uses requesting user token');
    if ($method==='POST') {
        check($url==='https://api.canva.com/rest/v1/designs','canva create endpoint');
        $data=json_decode($body,true);
        $expectedTypes = ['Plakat'=>['type'=>'custom','width'=>1080,'height'=>1080], 'Ulotka'=>['type'=>'custom','width'=>1748,'height'=>2480], 'Slajdy'=>['type'=>'preset','name'=>'presentation']];
        check($data['design_type']===($expectedTypes[$data['title']] ?? []),'create design payload');
        ++$canCreate;
    } else {
        check($url==='https://api.canva.com/rest/v1/designs/DESIGN42','read design endpoint');
    }
    return [200,json_encode(['design'=>['id'=>'DESIGN42','title'=>'Plakat','urls'=>[
        'edit_url'=>'https://www.canva.com/api/design/edit-only-'.App()->user->id, 'view_url'=>'https://www.canva.com/api/design/view-only-'.App()->user->id]]])];
};
$providers = new LcepMaterialProviders($transport);
$GLOBALS['admin'] = new LcepMaterialsAdmin($providers);
check(strpos(page('campaignMaterials',['campaign'=>$c]),'Biblioteka zespołu')!==false,'render library');
check($app->ended===1,'GET returns full plugin response');
check(strpos(postMaterial($c,'attachLink',['link'=>'invalid','label'=>'Test']),'role="alert"')!==false && $app->ended===2,'invalid POST returns full plugin response');
rejected(fn()=>page('materialAction',['campaign'=>$c],['intent'=>'canvaConnect','csrf'=>'bad']),403);
postMaterial($c,'attachLink',['link'=>'https://drive.google.com/drive/folders/ABC?utm=abc&resourcekey=secret','label'=>'Folder']);
$items = LcepCampaignMaterials::items($c);
check(count($items)===1 && $items[0]['target']==='https://drive.google.com/drive/folders/ABC?resourcekey=secret','shared link canonicalization');
rejected(fn()=>LcepCampaignMaterials::link('https://drive.google.com@evil.example/drive/folders/id'),422);
rejected(fn()=>LcepCampaignMaterials::link('https://www.canva.com/api/design/edit-only-10'),422);
foreach (['edit','view'] as $mode) rejected(fn()=>LcepCampaignMaterials::link('https://www.canva.com/api/design/eyJab.cd/'.$mode),422);
rejected(fn()=>LcepCampaignMaterials::link('https://www.canva.com/design/DESIGN42/shareToken/edit'),422);
check(LcepCampaignMaterials::link('https://www.canva.com/design/DESIGN42/shareToken/view?mode=preview&utm=sample')['target'] ===
    'https://www.canva.com/design/DESIGN42/shareToken/view?mode=preview', 'template preview preserved');
check(LcepCampaignMaterials::link('https://canva.link/kit-42')['provider'] === 'canva_link','public Canva short link');
postMaterial($c,'cloudConnect',['cloud_user'=>'field','app_password'=>'app-pass']);
check(strpos(json_encode($app->user->state),'app-pass')===false,'secret sealed');
$html=page('campaignMaterials',['campaign'=>$c]);
check(strpos($html,'Grafiki')!==false && strpos($html,'Secret')===false && strpos($html,'Deep/file')===false,'DAV listing boundaries');
$html=page('campaignMaterials',['campaign'=>$c,'folder'=>'Grafiki']);
check(strpos($html,'Plakat A.pdf')!==false,'nested DAV folder');
postMaterial($c,'cloudAttach',['path'=>'Grafiki/Plakat A.pdf']);
$documents=array_column(LcepCampaignMaterials::items($c),null,'provider');
check($documents['nextcloud']['target']==='https://cloud.example/team/index.php/f/43','internal Nextcloud link');
page('materialOpen',['campaign'=>$c,'material_id'=>$documents['nextcloud']['material_id']]);
check($app->redirect===$documents['nextcloud']['target'],'storage opening');
rejected(fn()=>LcepMaterialProviders::cloudPath('../private'),422);
rejected(fn()=>LcepCampaignMaterials::get($c2,$documents['nextcloud']['material_id']),404);
function authorizeCanva($c,$write) {
    postMaterial($c,'canvaConnect');
    parse_str(parse_url(App()->redirect,PHP_URL_QUERY),$params);
    $pending=LcepMaterialSession::get('oauth');
    check($params['code_challenge']===rtrim(strtr(base64_encode(hash('sha256',$pending['verifier'],true)),'+/','-_'),'='),'challenge');
    check($params['code_challenge_method']==='S256' && $params['scope']===($write?'design:meta:read design:content:write':'design:meta:read'),'PKCE method and least privileges');
    rejected(fn()=>page('materialCanvaReturn',['state'=>'incorrect','code'=>'sample']),403);
    page('materialCanvaReturn',['state'=>$params['state'],'code'=>'fixture-code']);
    rejected(fn()=>page('materialCanvaReturn',['state'=>$params['state'],'code'=>'fixture-code']),403);
}
authorizeCanva($c,true);
$body=['request_id'=>str_repeat('c',32),'label'=>'Plakat'];
postMaterial($c,'createDesign',$body);
postMaterial($c,'createDesign',$body);
check($canCreate===1,'duplicate action does not create another design externally');
check(strpos(postMaterial($c,'createDesign',['format'=>'a5']+$body),'innej nazwy lub formatu')!==false && $canCreate===1,'changed format with reused key refused');
postMaterial($c,'createDesign',['format'=>'a5','label'=>'Ulotka','request_id'=>str_repeat('d',32)]);
postMaterial($c,'createDesign',['format'=>'presentation','label'=>'Slajdy','request_id'=>str_repeat('e',32)]);
check($canCreate===3,'A5 and presentation created in their expected formats');
$items=array_column(LcepCampaignMaterials::items($c),null,'provider');
check($items['canva']['target']==='DESIGN42' && strpos(json_encode($items),'edit-only')===false,'no personal URLs saved');
page('materialOpen',['campaign'=>$c,'material_id'=>$items['canva']['material_id']]);
check($app->redirect==='https://www.canva.com/api/design/edit-only-10','member edit link');
$app->user->id=11;
check(!LcepMaterialSession::get('cloud.'.$c) && !LcepMaterialSession::get('canva.'.$c),'account isolation');
rejected(fn()=>postMaterial($c,'cloudAttach',['path'=>'file']),403);
rejected(fn()=>postMaterial($c,'remove',['material_id'=>$items['nextcloud']['material_id']]),403);
authorizeCanva($c,false);
page('materialOpen',['campaign'=>$c,'material_id'=>$items['canva']['material_id']]);
check($app->redirect==='https://www.canva.com/api/design/view-only-11','reader gets own view URL');
$app->user->id=12;
rejected(fn()=>page('campaignMaterials',['campaign'=>$c]),403);
$app->user->id=10;
postMaterial($c,'remove',['material_id'=>$items['nextcloud']['material_id']]);
check(count(LcepCampaignMaterials::items($c))===2,'catalog removal');
$attempts=0;
$ambiguous=function() use (&$attempts) {++$attempts; throw new DomainException('timeout');};
for ($i=0;$i<2;$i++) rejected(fn()=>LcepCampaignMaterials::createDesign($c,str_repeat('a',32),'Test','square',$ambiguous),422);
check($attempts===1,'ambiguous external result never retried');
postMaterial($c,'canvaForget');
check(!LcepMaterialSession::get('canva.'.$c),'disconnect personal token');
putenv('LCEP_MATERIALS_KEY');
$html=page('campaignMaterials',['campaign'=>$c]);
check(strpos($html,'Dodaj odnośnik')!==false && strpos($html,'Połącz z Canva')===false,'usable without provider config');
check(strpos($html,'Administrator może włączyć Canva')!==false && strpos($html,'Administrator może włączyć Nextcloud')!==false && strpos($html,'LCEP_')===false,'ordinary editor sees capabilities');
$app->user->id=11;
$html=page('campaignMaterials',['campaign'=>$c]);
check(strpos($html,'Połączenia dostępne po konfiguracji')===false && strpos($html,'LCEP_')===false,'reader sees only enabled functions');
$app->user->id=50;
putenv('LCEP_CANVA_REDIRECT_URI=http://invalid.example');
$html=page('campaignMaterials',['campaign'=>$c]);
check(strpos($html,'LCEP_MATERIALS_KEY')!==false && strpos($html,'LCEP_CANVA_REDIRECT_URI')!==false && strpos($html,'docs/materials.md')!==false,'superadmin sees missing and invalid settings and manual');
check(strpos($html,'LCEP_CANVA_CLIENT_SECRET')===false && strpos($html,'fixture-secret')===false && strpos($html,'invalid.example')===false,'valid settings and actual credentials never printed');
echo "OK campaign materials: Yii/SQLite, WebDAV, Canva OAuth and local HTTP actions\n";
