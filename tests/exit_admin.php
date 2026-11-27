<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// php tests/exit_admin.php /path/to/limesurvey/vendor/yiisoft/yii/framework/yii.php
if (empty($argv[1]) || !is_file($argv[1])) {
    fwrite(STDERR, "Podaj ścieżkę do yii.php dostarczanego z LimeSurvey.\n");
    exit(2);
}
require $argv[1];
require __DIR__ . '/../LimeControlElectionPolls/src/Admin.php';
require __DIR__ . '/../LimeControlElectionPolls/src/ExitAdmin.php';
require __DIR__ . '/../LimeControlElectionPolls/src/ExitArchive.php';

function App()
{
    global $fixture;
    return $fixture;
}
function checkExitUi($condition, $label)
{
    if (!$condition) {
        throw new RuntimeException($label);
    }
}
class Permission
{
    public static $rights = [];
    public static function model() {return new self();}
    public function hasSurveyPermission($sid, $entity, $right) {return $sid > 0 && in_array("$entity:$right", self::$rights, true);}
}
class Survey
{
    public static function model() {return new self();}
    public function findByPk($sid) {return $sid > 0;}
}
class ExitEnd extends Exception {}
class ExitRequest
{
    public $requestType = 'GET';
    public $query = [];
    public $post = [];
    public $csrfTokenName = 'csrf';
    public $csrfToken = 'csrf-test-token';
    public function getQuery($key, $default = null) {return $this->query[$key] ?? $default;}
    public function getPost($key) {return $this->post[$key] ?? null;}
}
class ExitTestingApp
{
    public $db, $user, $securityManager, $assetManager, $request;
    public function createUrl($route, $args = []) {return '/index.php?' . http_build_query(['r'=>$route] + $args);}
    public function end() {throw new ExitEnd();}
}
function renderExit($action, $query = [], $post = null)
{
    $request = App()->request;
    $request->requestType = $post === null ? 'GET' : 'POST';
    $request->query = $_GET = $query + ['sid'=>'12'];
    $request->post = $post ?? [];
    http_response_code(200);
    ob_start();
    try {
        (new LcepExitAdmin())->dispatch($action);
    } catch (ExitEnd $end) {
        return [http_response_code(), ob_get_clean()];
    } catch (CHttpException $e) {
        return [$e->statusCode, ob_get_clean()];
    }
    throw new RuntimeException('Unterminated dispatch');
}
$fixture = new ExitTestingApp();
$fixture->db = new CDbConnection('sqlite::memory:');
$fixture->db->tablePrefix = 't_';
$fixture->securityManager = (object)['validationKey'=>'fixture-key'];
$fixture->assetManager = new class {public function publish($dir){return '/assets/test';}};
$fixture->user = new class {public $isGuest = false; public function getState($key, $default){return $default;}};
$fixture->request = new ExitRequest();
$manageRights = ['responses:read','surveycontent:update'];
Permission::$rights = $manageRights;
$input = ['title'=>'Badanie gminne', 'scope'=>'Wyjścia z lokali', 'source'=>'Własny operat', 'date'=>'2024-04-07',
    'opening'=>'07:00', 'change'=>'14:00', 'closing'=>'21:00', 'seed'=>'los', 'step'=>3, 'per_stratum'=>1,
    'options_text'=>"A;Lista A\nB;Lista B",'frame_text'=>'M;P1;Punkt 1'];
$csrf = ['csrf'=>$fixture->request->csrfToken];
[$status, $body] = renderExit('exitProtocol', [], ['source'=>'wrong-form-prefill', 'title'=>'wrong-form-prefill', 'point'=>'P1'] + $csrf);
checkExitUi($status === 422 && !str_contains($body, 'wrong-form-prefill'), 'no cross-form prefill');
checkExitUi(renderExit('exitPoll', ['paper'=>'1'])[0] === 404, 'blank ballot requires existing project');
checkExitUi(renderExit('exitCreate', [], $input)[0] === 403, 'CSRF');
checkExitUi(renderExit('exitCreate')[0] === 405, 'POST only');
$real = [
    ['year'=>2018,'organ'=>'gmina','area'=>'G:126101','district'=>7,'round'=>1],
    ['year'=>2018,'organ'=>'mayor','area'=>'G:126101','district'=>0,'round'=>1],
    ['year'=>2024,'organ'=>'sejmik','area'=>'D:14:6','district'=>0,'round'=>1],
];
foreach ($real as $query) {
    [$status, $body] = renderExit('exitPoll', $query + ['preset'=>'1']);
    checkExitUi($status === 200, 'real historical ballot');
    $values = [];
    foreach (['frame_text','options_text'] as $field) {
        preg_match('~<textarea[^>]*name="' . $field . '"[^>]*>(.*?)</textarea>~s', $body, $fieldMatch);
        $values[$field] = html_entity_decode($fieldMatch[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    $design = LcepExitDesign::plan(array_merge($input, $values));
    if ($query['organ'] === 'sejmik') {
        checkExitUi(count($design['frame']) === 948, 'historical 948-point frame');
    } else {
        checkExitUi(max(array_map('mb_strlen', array_column($design['frame'], 'label'))) === 564, 'full Kraków station description');
    }
}
$manyOptions = [];
for ($i=1; $i<=250; ++$i) {
    $manyOptions[] = "C$i;Kandydat $i";
}
checkExitUi(count(LcepExitDesign::plan(array_merge($input, ['options_text'=>implode("\n", $manyOptions)]))['options']) === 250, '250 options');
LcepExitStore::create(12, $input);
$batch = ['point'=>'P1','shift'=>1,'batch_id'=>'TEST-1','votes'=>['A'=>41,'B'=>53],'invited'=>100,'missed'=>5,'refused'=>6,
    'invalid'=>0,'no_ballot'=>0,'declined'=>0,'interruption'=>''];
LcepExitStore::batch(12, $batch, true);
LcepExitStore::batch(12, array_merge($batch, ['shift'=>2,'batch_id'=>'TEST-2']), true);
[$status, $live] = renderExit('exitPoll');
checkExitUi($status === 200 && !str_contains($live, 'Raport prywatny') && !str_contains($live, '95% przedział ufności') && !str_contains($live, 'Wrażliwość na odmowy udziału') && !preg_match('~value="(?:41|53)"~', $live), 'live preferences locked');
[$status, $paper] = renderExit('exitPoll', ['paper'=>'1']);
checkExitUi($status === 200 && str_contains($paper, 'Lista A') && !str_contains($paper, 'TEST-1') &&
    !str_contains($paper, 'Zapisano zmianę') && !str_contains($paper, 'name="votes'), 'blank paper');
[$status, $body] = renderExit('exitProtocol', [], ['point'=>'P1','votes'=>['A'=>197,'B'=>807], 'reference'=>'Wrong protocol'] + $csrf);
checkExitUi($status === 422 && !str_contains($body,'Wrong protocol') && !str_contains($body, 'value="197"'), 'protocol before freeze');
checkExitUi(renderExit('exitPoll', ['point'=>'stranger'])[0] === 404, 'do not fall back to a different point');
LcepExitStore::freeze(12, ['source'=>'Potwierdzenie', 'confirmation'=>'1']);
[$status, $report] = renderExit('exitPoll');
checkExitUi($status === 200 && str_contains($report,'43,6%') && str_contains($report,'56,4%') && str_contains($report,'95% przedział ufności'), 'frozen private shares and intervals');
checkExitUi(str_contains($report, 'Wrażliwość na odmowy udziału') && str_contains($report, 'Scenariusze odmów udziału')
    && str_contains($report, '0,25 ×') && str_contains($report, '4 ×'), 'frozen report contains all refusal scenarios');
LcepExitStore::protocol(12, ['point'=>'P1', 'reference'=>'Do testu', 'valid'=>300, 'votes'=>['A'=>180, 'B'=>120]]);
Permission::$rights = ['responses:read'];
[$status, $afterProtocol] = renderExit('exitPoll');
preg_match('~<div[^>]+aria-label="Scenariusze odmów udziału">.*?</table>~s', $report, $beforeTable);
preg_match('~<div[^>]+aria-label="Scenariusze odmów udziału">.*?</table>~s', $afterProtocol, $afterTable);
checkExitUi($status === 200 && !empty($beforeTable) && $beforeTable === $afterTable
    && str_contains($afterProtocol, '<h3>Late poll</h3>'), 'read-only report keeps frozen scenarios after official protocol');
Permission::$rights = ['responses:create'];
[$status, $field] = renderExit('exitPoll');
checkExitUi($status === 200 && !str_contains($field, 'Raport prywatny') && !str_contains($field, '43,6%') && !str_contains($field, '95% przedział ufności') && !str_contains($field, 'Wrażliwość na odmowy udziału'), 'field role sees no estimates');
checkExitUi(renderExit('exitPoll', ['paper'=>'1'])[1] === $paper, 'blank ballot identical after freeze and for field user');
checkExitUi(renderExit('exitProtocol', [], $csrf)[0] === 403, 'field role cannot enter protocols');
Permission::$rights = [];
checkExitUi(renderExit('exitPoll')[0] === 403, 'no rights');
echo "OK — uprawnienia, CSRF, karta bez wyników, granica zamknięcia, historyczne adresy i wielkości operatów\n";
