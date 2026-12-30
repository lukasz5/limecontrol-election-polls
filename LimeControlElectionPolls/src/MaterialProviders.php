<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/Text.php';

/** Outbound origins are either built in (Canva) or set by the installation administrator. */
final class LcepMaterialProviders
{
    private $transport;
    private const CANVA_API = 'https://api.canva.com/rest/v1';
    public const FORMATS = [
        'square'=>['label'=>'Grafika kwadratowa · 1080 × 1080 px', 'type'=>['type'=>'custom','width'=>1080,'height'=>1080]],
        'a5'=>['label'=>'Ulotka A5 w pionie · 1748 × 2480 px', 'type'=>['type'=>'custom','width'=>1748,'height'=>2480]],
        'presentation'=>['label'=>'Prezentacja Canva', 'type'=>['type'=>'preset','name'=>'presentation']],
    ];

    public function __construct(?callable $transport = null)
    {
        $this->transport = $transport ?? [self::class, 'http'];
    }

    public static function https($value): array
    {
        if (!is_string($value) || strlen($value) > 8192 || preg_match('~[\x00-\x20\x7f\\\\]~', $value)) return [];
        $url = parse_url($value);
        return $url && ($url['scheme'] ?? '') === 'https' && !empty($url['host']) &&
            !isset($url['user']) && !isset($url['pass']) ? $url : [];
    }

    public static function cloudBase(): string
    {
        $base = rtrim((string)getenv('LCEP_NEXTCLOUD_URL'), '/');
        $url = self::https($base);
        return $url && !isset($url['query']) && !isset($url['fragment']) ? $base : '';
    }

    public static function canvaConfigured(): bool
    {
        return (bool)(getenv('LCEP_CANVA_CLIENT_ID') && getenv('LCEP_CANVA_CLIENT_SECRET') && self::validCallback());
    }

    public static function validCallback(): bool
    {
        $callback = self::https(getenv('LCEP_CANVA_REDIRECT_URI'));
        return $callback && !isset($callback['fragment']);
    }

    public static function http($method, $url, $headers, $body): array
    {
        if (!function_exists('curl_init')) throw new DomainException(LcepText::t('Brakuje rozszerzenia PHP cURL.'));
        $response = '';
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 18, CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers, CURLOPT_WRITEFUNCTION => static function ($unused, $chunk) use (&$response) {
                if (strlen($response) + strlen($chunk) > 4 * 1024 * 1024) return 0;
                $response .= $chunk;
                return strlen($chunk);
            },
        ]);
        if ($body !== null) curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        $ok = curl_exec($handle);
        $status = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
        if (!$ok) throw new DomainException(LcepText::t('Nie udało się odczytać odpowiedzi usługi. Sprawdź połączenie lub wybierz mniejszy katalog.'));
        return [$status, $response];
    }

    private function call($method, $url, $headers = [], $body = null): string
    {
        [$status, $result] = ($this->transport)($method, $url, $headers, $body);
        if ($status === 401 || $status === 403 || $status === 404) {
            throw new DomainException(LcepText::t('Usługa odmówiła dostępu. Sprawdź uprawnienia do materiału lub połącz konto ponownie.'));
        }
        if ($status < 200 || $status >= 300) throw new DomainException(LcepText::t('Usługa nie potwierdziła operacji (HTTP {0}).', [(int)$status]));
        return $result;
    }

    public static function cloudPath($value): string
    {
        if (!is_string($value) || strlen($value) > 2048 || !preg_match('//u', $value)) throw new DomainException(LcepText::t('Nieprawidłowa ścieżka na dysku.'));
        if ($value === '') return '';
        foreach (explode('/', $value) as $part) {
            if ($part === '' || $part === '.' || $part === '..' || preg_match('~[\\\\\x00-\x1f\x7f]~', $part)) throw new DomainException(LcepText::t('Nieprawidłowa ścieżka na dysku.'));
        }
        return $value;
    }

    public static function cloudLogin($user, $password): array
    {
        if (!is_string($user) || $user === '' || strlen($user) > 255 || strpbrk($user, ':/') !== false ||
            !self::cloudPath($user) || !is_string($password) || $password === '' || strlen($password) > 1024) {
            throw new DomainException(LcepText::t('Podaj identyfikator użytkownika i hasło aplikacji Nextcloud.'));
        }
        return ['user'=>$user, 'password'=>$password, 'instance'=>self::cloudBase()];
    }

    /** Read one verified DAV object (depth 0) or the selected folder and its immediate children (depth 1). */
    public function cloud(array $account, string $directory, bool $list): array
    {
        $base = self::cloudBase();
        if (!$base || $base !== $account['instance']) throw new DomainException(LcepText::t('Połącz konto z aktualnym serwerem Nextcloud.'));
        $root = $base . '/remote.php/dav/files/' . rawurlencode($account['user']) . '/';
        $path = self::cloudPath($directory);
        $url = $root . implode('/', array_map('rawurlencode', explode('/', $path)));
        $xml = $this->call('PROPFIND', $url, [
            'Authorization: Basic ' . base64_encode($account['user'] . ':' . $account['password']),
            'Depth: ' . ($list ? '1' : '0'), 'Content-Type: application/xml; charset=utf-8',
        ], '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><d:resourcetype/><oc:fileid/></d:prop></d:propfind>');
        $doc = new DOMDocument();
        if (stripos($xml, '<!DOCTYPE') !== false || !$doc->loadXML($xml, LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING) || $doc->doctype) {
            throw new DomainException(LcepText::t('Niepoprawna lista plików Nextcloud.'));
        }
        $xp = new DOMXPath($doc);
        $xp->registerNamespace('d', 'DAV:');
        $xp->registerNamespace('oc', 'http://owncloud.org/ns');
        $prefix = rawurldecode(parse_url($root, PHP_URL_PATH));
        $entries = [];
        foreach ($xp->query('/d:multistatus/d:response') as $response) {
            $href = $xp->evaluate('string(d:href)', $response);
            $absolute = strpos($href, 'https://') === 0;
            if ($absolute && strpos($href, $root) !== 0) continue;
            $raw = $absolute ? parse_url($href, PHP_URL_PATH) : $href;
            if (!is_string($raw) || preg_match('~%2f|%5c~i', $raw)) continue;
            $decoded = rawurldecode($raw);
            if ($decoded === rtrim($prefix, '/')) $decoded .= '/';
            if (strpos($decoded, $prefix) !== 0) continue;
            $relative = self::cloudPath(rtrim(substr($decoded, strlen($prefix)), '/'));
            $parent = strpos($relative, '/') === false ? '' : substr($relative, 0, strrpos($relative, '/'));
            if ($relative !== $path && (!$list || $parent !== $path)) continue;
            $props = $xp->query('d:propstat[contains(d:status, " 200 ")]/d:prop[oc:fileid]', $response)->item(0);
            if (!$props) continue;
            $id = $xp->evaluate('string(oc:fileid)', $props);
            if (!preg_match('/^[1-9][0-9]{0,19}$/D', $id)) continue;
            $segments = explode('/', $relative);
            $entries[$relative] = ['id'=>$id, 'path'=>$relative, 'title'=>$relative === '' ? 'Nextcloud' : end($segments),
                'folder'=>(bool)$xp->evaluate('boolean(d:resourcetype/d:collection)', $props)];
        }
        if (!isset($entries[$path]) || ($list && !$entries[$path]['folder'])) throw new DomainException(LcepText::t('Nie znaleziono wskazanego katalogu lub pliku na dysku.'));
        if (!$list) return $entries[$path];
        unset($entries[$path]);
        usort($entries, static function ($a, $b) { return $b['folder'] <=> $a['folder'] ?: strnatcasecmp($a['title'], $b['title']); });
        return $entries;
    }

    public static function oauthStart(int $campaign, bool $edit): array
    {
        if (!self::canvaConfigured()) throw new DomainException(LcepText::t('Administrator musi skonfigurować integrację Canva.'));
        $b64 = static function ($value) { return rtrim(strtr(base64_encode($value), '+/', '-_'), '='); };
        $verifier = $b64(random_bytes(64));
        $state = $b64(random_bytes(32));
        $scope = $edit ? 'design:meta:read design:content:write' : 'design:meta:read';
        $params = ['client_id'=>getenv('LCEP_CANVA_CLIENT_ID'), 'redirect_uri'=>getenv('LCEP_CANVA_REDIRECT_URI'),
            'response_type'=>'code', 'code_challenge_method'=>'S256', 'code_challenge'=>$b64(hash('sha256', $verifier, true)),
            'scope'=>$scope, 'state'=>$state];
        return ['url'=>'https://www.canva.com/api/oauth/authorize?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986),
            'pending'=>['verifier'=>$verifier, 'state'=>$state, 'campaign'=>$campaign, 'edit'=>$edit]];
    }

    public function exchange(array $pending, $code): array
    {
        if (!self::canvaConfigured() || !is_string($code) || $code === '' || strlen($code) > 4096) throw new DomainException(LcepText::t('Połącz konto Canva ponownie.'));
        $response = $this->call('POST', self::CANVA_API . '/oauth/token', [
            'Authorization: Basic ' . base64_encode(getenv('LCEP_CANVA_CLIENT_ID') . ':' . getenv('LCEP_CANVA_CLIENT_SECRET')),
            'Content-Type: application/x-www-form-urlencoded',
        ], http_build_query(['grant_type'=>'authorization_code','code'=>$code,'code_verifier'=>$pending['verifier'],
            'redirect_uri'=>getenv('LCEP_CANVA_REDIRECT_URI')], '', '&', PHP_QUERY_RFC3986));
        $data = json_decode($response, true);
        $token = $data['access_token'] ?? '';
        if (!is_string($token) || !preg_match('/^[\x21-\x7e]{1,16384}$/D', $token) || (int)($data['expires_in'] ?? 0) < 1) {
            throw new DomainException(LcepText::t('Canva nie zwróciła ważnego tokenu dostępu.'));
        }
        return ['token'=>$token, 'edit'=>$pending['edit'], 'ttl'=>min(28800, (int)$data['expires_in'])];
    }

    public static function designId($id): string
    {
        if (is_string($id) && preg_match('~^https://www\.canva\.com/design/([A-Za-z0-9_-]{1,128})(?:[/?#]|$)~D', $id, $m)) $id = $m[1];
        if (!is_string($id) || !preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $id)) throw new DomainException(LcepText::t('Podaj identyfikator projektu lub jego adres z Canva.'));
        return $id;
    }

    public static function format($format): string
    {
        if (!is_string($format) || !isset(self::FORMATS[$format])) throw new DomainException(LcepText::t('Wybierz format projektu Canva.'));
        return $format;
    }

    public function design(array $account, ?string $id, string $title = '', string $format = 'square'): array
    {
        $headers = ['Authorization: Bearer ' . $account['token']];
        if ($id === null) {
            if (!$account['edit']) throw new DomainException(LcepText::t('Połącz ponownie Canva z uprawnieniem do tworzenia projektu.'));
            $headers[] = 'Content-Type: application/json';
            $body = json_encode(['design_type'=>self::FORMATS[self::format($format)]['type'], 'title'=>$title], JSON_THROW_ON_ERROR);
            $response = $this->call('POST', self::CANVA_API . '/designs', $headers, $body);
        } else {
            $id = self::designId($id);
            $response = $this->call('GET', self::CANVA_API . '/designs/' . rawurlencode($id), $headers);
        }
        $data = json_decode($response, true)['design'] ?? [];
        $result = self::designId($data['id'] ?? null);
        if ($id !== null && $id !== $result) throw new DomainException(LcepText::t('Usługa zwróciła inny projekt.'));
        return ['id'=>$result, 'title'=>(string)($data['title'] ?? $result), 'urls'=>$data['urls'] ?? []];
    }

    public static function designUrl(array $design, bool $edit): string
    {
        $value = $design['urls'][$edit ? 'edit_url' : 'view_url'] ?? null;
        $url = self::https($value);
        if (!in_array($url['host'] ?? '', ['www.canva.com','canva.com'], true) || isset($url['port'])) throw new DomainException(LcepText::t('Canva nie udostępniła adresu do otwarcia projektu.'));
        return $value;
    }
}
