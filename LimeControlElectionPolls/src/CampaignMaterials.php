<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/Text.php';
require_once __DIR__ . '/MaterialProviders.php';

/** Credentials belong to a single signed-in user/session, never to a campaign material or another user. */
final class LcepMaterialSession
{
    public static function available(): bool
    {
        return function_exists('openssl_encrypt') && self::validKey();
    }

    public static function validKey(): bool
    {
        $key = base64_decode((string)getenv('LCEP_MATERIALS_KEY'), true);
        return is_string($key) && strlen($key) === 32;
    }

    private static function state($name): string
    {
        return 'lcep.material.' . (int)App()->user->id . '.' . $name;
    }

    public static function forget(string $name): void
    {
        App()->user->removeState(self::state($name));
    }

    public static function put(string $name, array $value, int $ttl): void
    {
        if (!self::available()) throw new DomainException(LcepText::t('Administrator musi ustawić klucz szyfrowania połączeń.'));
        $key = base64_decode(getenv('LCEP_MATERIALS_KEY'), true);
        $iv = random_bytes(12);
        $payload = json_encode(['expires'=>time() + $ttl, 'value'=>$value], JSON_THROW_ON_ERROR);
        $cipher = openssl_encrypt($payload, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, self::state($name));
        if ($cipher === false) throw new DomainException(LcepText::t('Nie udało się zabezpieczyć połączenia.'));
        App()->user->setState(self::state($name), base64_encode($iv . $tag . $cipher));
    }

    public static function get(string $name): ?array
    {
        $encoded = App()->user->getState(self::state($name));
        if (!is_string($encoded) || !self::available()) return null;
        $data = base64_decode($encoded, true);
        if ($data === false || strlen($data) <= 28) return null;
        $plain = openssl_decrypt(substr($data,28), 'aes-256-gcm', base64_decode(getenv('LCEP_MATERIALS_KEY'), true),
            OPENSSL_RAW_DATA, substr($data,0,12), substr($data,12,16), self::state($name));
        $payload = is_string($plain) ? json_decode($plain, true) : null;
        if (($payload['expires'] ?? 0) <= time()) {
            self::forget($name);
            return null;
        }
        return $payload['value'];
    }

    public static function pending($state): array
    {
        $pending = self::get('oauth');
        if (!$pending || !is_string($state) || !hash_equals($pending['state'], $state)) throw new CHttpException(403, LcepText::t('Uruchom połączenie z Canva ponownie.'));
        self::forget('oauth');
        return $pending;
    }
}

final class LcepCampaignMaterials
{
    private const MATERIAL = '{{lcep_materials}}';
    private const CREATIONS = '{{lcep_material_ops}}';

    public static function install(): void
    {
        $tables = [
            'lcep_materials'=>['campaign_id'=>'integer NOT NULL','material_id'=>'char(64) NOT NULL', 'provider'=>'varchar(16) NOT NULL',
                'label'=>'varchar(255) NOT NULL', 'target'=>'text NOT NULL','PRIMARY KEY (campaign_id, material_id)'],
            'lcep_material_ops'=>['campaign_id'=>'integer NOT NULL','actor_uid'=>'integer NOT NULL','request_id'=>'char(32) NOT NULL',
                'label_hash'=>'char(64) NOT NULL','design_id'=>'varchar(128) NULL','PRIMARY KEY (campaign_id, actor_uid, request_id)'],
        ];
        $db = App()->db;
        foreach ($tables as $name=>$columns) {
            if ($db->schema->getTable($db->tablePrefix . $name)) continue;
            try {
                $db->createCommand()->createTable('{{' . $name . '}}', $columns);
            } catch (CDbException $e) {
                if (!$db->schema->getTable($db->tablePrefix . $name,true)) throw $e;
            }
        }
    }

    public static function access(int $id, bool $write = false): void
    {
        if ($id <= 0 || App()->user->isGuest || !($write ? LcEpPollStore::canEditPlanner(-$id) : LcEpPollStore::canReadPlanner(-$id))) {
            throw new CHttpException(403);
        }
    }

    public static function items(int $id): array
    {
        self::access($id);
        self::install();
        return App()->db->createCommand()->select('material_id, provider, label, target')->from(self::MATERIAL)
            ->where('campaign_id=:c', [':c'=>$id])->order('label, material_id')->queryAll();
    }

    public static function get(int $id, $key): array
    {
        self::access($id);
        self::install();
        if (!is_string($key) || !preg_match('/^[0-9a-f]{64}$/D', $key)) throw new CHttpException(404);
        $row = App()->db->createCommand()->select('*')->from(self::MATERIAL)
            ->where('campaign_id=:c AND material_id=:m', [':c'=>$id, ':m'=>$key])->queryRow();
        if (!$row) throw new CHttpException(404);
        return $row;
    }

    public static function label($value): string
    {
        if (!is_string($value) || trim($value) === '' || !preg_match('/^[^\x00-\x1f\x7f]{1,255}$/uD', trim($value))) throw new DomainException(LcepText::t('Podaj nazwę materiału (do 255 znaków).'));
        return trim($value);
    }

    public static function link($url): array
    {
        $parts = LcepMaterialProviders::https($url);
        $host = $parts['host'] ?? '';
        $path = $parts['path'] ?? '';
        if (isset($parts['port']) || !$host || strlen($url) > 2048) throw new DomainException(LcepText::t('Podaj adres HTTPS pliku, folderu lub projektu.'));
        $patterns = [
            'drive.google.com'=>'~^/(?:drive/(?:u/\d+/)?folders|file/d)/[A-Za-z0-9_-]+(?:/(?:view|edit|preview)?)?$~D',
            'docs.google.com'=>'~^/(?:document|presentation|spreadsheets|drawings)/d/[A-Za-z0-9_-]+(?:/(?:view|edit|preview)?)?$~D',
            'www.canva.com'=>'~^/design/[A-Za-z0-9_-]+/[A-Za-z0-9_-]+/view/?$~D',
            'canva.link'=>'~^/[A-Za-z0-9_-]+/?$~D',
        ];
        if (!isset($patterns[$host]) || !preg_match($patterns[$host], $path) || preg_match('~%|(?:^|/)\.\.?(?:/|$)~', $path)) {
            throw new DomainException(LcepText::t('Obsługiwane są odnośniki do plików i folderów Google Drive, dokumentów Google oraz projektów Canva.'));
        }
        parse_str($parts['query'] ?? '', $query);
        if ($host === 'www.canva.com' || $host === 'canva.link') {
            $mode = $host === 'www.canva.com' && ($query['mode'] ?? '') === 'preview' ? '?mode=preview' : '';
            return ['provider'=>'canva_link','target'=>'https://' . $host . $path . $mode];
        }
        // Resource keys may be necessary to open Drive links shared by their owners.
        $resource = $query['resourcekey'] ?? '';
        $suffix = is_string($resource) && preg_match('/^[A-Za-z0-9_-]{1,256}$/D',$resource) ? '?resourcekey=' . $resource : '';
        return ['provider'=>'drive_link', 'target'=>'https://' . $host . $path . $suffix];
    }

    public static function attach(int $id, string $provider, string $target, string $label): string
    {
        self::access($id,true);
        self::install();
        $label = self::label($label);
        if ($provider === 'canva') $target = LcepMaterialProviders::designId($target);
        elseif ($provider === 'nextcloud') {
            $base = LcepMaterialProviders::cloudBase();
            if (!$base || !preg_match('~^' . preg_quote($base,'~') . '/index\.php/f/[1-9][0-9]{0,19}$~D',$target)) throw new DomainException(LcepText::t('Niepoprawny plik Nextcloud.'));
        } else {
            $link = self::link($target);
            if ($provider !== $link['provider']) throw new DomainException(LcepText::t('Niepoprawne źródło materiału.'));
            $target = $link['target'];
        }
        $key = hash('sha256', $provider . "\0" . $target);
        try {
            App()->db->createCommand()->insert(self::MATERIAL, ['campaign_id'=>$id,'material_id'=>$key,'provider'=>$provider,'target'=>$target,'label'=>$label]);
        } catch (CDbException $e) {
            try { self::get($id,$key); }
            catch (CHttpException $missing) { throw $e; }
        }
        return $key;
    }

    public static function remove(int $id, $key): void
    {
        self::access($id,true);
        self::get($id,$key);
        App()->db->createCommand()->delete(self::MATERIAL,'campaign_id=:c AND material_id=:m',[':c'=>$id,':m'=>$key]);
    }

    /** Reserve before the external write. A timeout or interrupted local save must never silently repeat that write. */
    public static function createDesign(int $id, $request, string $label, $format, callable $create): void
    {
        self::access($id,true);
        self::install();
        $label = self::label($label);
        $format = LcepMaterialProviders::format($format);
        if (!is_string($request) || !preg_match('/^[a-f0-9]{32}$/D', $request)) throw new DomainException(LcepText::t('Odśwież formularz projektu.'));
        $db = App()->db;
        $uid = (int)App()->user->id;
        $where = 'campaign_id=:c AND actor_uid=:u AND request_id=:r';
        $bind = [':c'=>$id, ':u'=>$uid, ':r'=>$request];
        $hash = hash('sha256', $format . "\0" . $label);
        try {
            $db->createCommand()->insert(self::CREATIONS,['campaign_id'=>$id,'actor_uid'=>$uid,'request_id'=>$request,'label_hash'=>$hash]);
        } catch (CDbException $e) {
            $row = $db->createCommand()->select('label_hash, design_id')->from(self::CREATIONS)->where($where,$bind)->queryRow();
            if (!$row) throw $e;
            if ($row['label_hash'] !== $hash) throw new DomainException(LcepText::t('Ten formularz został wykorzystany dla innej nazwy lub formatu. Otwórz nowy formularz.'));
            if (!$row['design_id']) throw new DomainException(LcepText::t('Sprawdź projekty na swoim koncie Canva. Jeśli projekt powstał, dołącz go po identyfikatorze.'));
            return;
        }
        try {
            $design = $create($label,$format);
        } catch (DomainException $e) {
            throw new DomainException(LcepText::t('{0} Przed ponowieniem sprawdź swoje projekty w Canva. Istniejący projekt możesz dołączyć po identyfikatorze.', [$e->getMessage()]));
        }
        $tx = $db->beginTransaction();
        try {
            self::attach($id,'canva',$design['id'],$label);
            $db->createCommand()->update(self::CREATIONS,['design_id'=>$design['id']],$where,$bind);
            $tx->commit();
        } catch (Throwable $e) {
            $tx->rollback();
            throw $e;
        }
    }
}
