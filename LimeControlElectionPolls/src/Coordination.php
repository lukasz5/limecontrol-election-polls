<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/Text.php';
require_once __DIR__ . '/PollStore.php';
require_once __DIR__ . '/CoordinationAdmin.php';
require_once __DIR__ . '/ElectionMapActivities.php';

/** The HQ reads only what a local team explicitly releases. No campaign or survey ACL is inherited. */
final class LcepCoordination
{
    private const ORG = '{{lcep_coord_org}}';
    private const MEMBER = '{{lcep_coord_member}}';
    private const LINK = '{{lcep_coord_link}}';
    public const KINDS = ['candidate'=>'Sztab kandydata', 'list'=>'Sztab listy', 'district'=>'Sztab okręgowy'];

    public static function install(): void
    {
        $tables = [
            'lcep_coord_org'=>['id'=>'pk', 'owner_uid'=>'integer NOT NULL', 'country'=>'varchar(2) NOT NULL',
                'title'=>'varchar(180) NOT NULL', 'join_code'=>'varchar(32) NOT NULL UNIQUE', 'create_key'=>'varchar(32) NOT NULL',
                'revision'=>'integer NOT NULL', 'brief_version'=>'integer NOT NULL', 'brief'=>'text',
                'UNIQUE (owner_uid, create_key)'],
            'lcep_coord_member'=>['org_id'=>'integer NOT NULL', 'uid'=>'integer NOT NULL', 'PRIMARY KEY (org_id, uid)'],
            'lcep_coord_link'=>['campaign_id'=>'integer PRIMARY KEY', 'org_id'=>'integer NOT NULL', 'state'=>'varchar(8) NOT NULL',
                'revision'=>'integer NOT NULL', 'kind'=>'varchar(12) NOT NULL', 'title'=>'varchar(180) NOT NULL',
                'area_label'=>'text NOT NULL', 'currency'=>'varchar(3)', 'allocation_cents'=>'bigint', 'snapshot'=>'text', 'ack_version'=>'integer NOT NULL', 'ack_at'=>'varchar(20)'],
        ];
        $db = App()->db;
        foreach ($tables as $name=>$columns) {
            if ($db->schema->getTable($db->tablePrefix . $name)) continue;
            try {
                $db->createCommand()->createTable('{{' . $name . '}}', $columns);
            } catch (CDbException $e) {
                if (!$db->schema->getTable($db->tablePrefix . $name, true)) throw $e;
            }
        }
        // Support an existing coordination table from a pre-release installation.
        $name = $db->tablePrefix . 'lcep_coord_link';
        $table = $db->schema->getTable($name);
        foreach (['currency'=>'varchar(3)', 'allocation_cents'=>'bigint'] as $column=>$type) {
            if (isset($table->columns[$column])) continue;
            try {
                $db->createCommand()->addColumn(self::LINK, $column, $type);
            } catch (CDbException $e) {
                if (!isset($db->schema->getTable($name, true)->columns[$column])) throw $e;
            }
            $table = $db->schema->getTable($name, true);
        }
    }

    private static function user(): int
    {
        $id = App()->user->isGuest ? 0 : (int)App()->user->id;
        if (!$id) throw new CHttpException(403);
        return $id;
    }

    private static function command()
    {
        return App()->db->createCommand();
    }

    private static function row($table, $where, array $params, bool $lock = false)
    {
        $q = self::command()->from($table)->where($where, $params);
        return $lock ? (LcEpPollStore::lockedRows($q)[0] ?? false) : $q->queryRow();
    }

    private static function tx(callable $operation)
    {
        self::user();
        self::install();
        $tx = App()->db->beginTransaction();
        try {
            $result = $operation();
            $tx->commit();
            return $result;
        } catch (Throwable $e) {
            if ($tx->active) $tx->rollback();
            throw $e;
        }
    }

    private static function conflict(): CHttpException
    {
        return new CHttpException(409, LcepText::t('Dane zmieniły się. Sprawdź aktualny stan przed ponownym zapisem.'));
    }

    public static function number($value, int $min = 1): int
    {
        $n = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>$min]]);
        if ($n === false || is_bool($value)) throw new DomainException(LcepText::t('Nieprawidłowy identyfikator lub wersja.'));
        return $n;
    }

    private static function text(array $input, string $field, int $max, bool $required = true): string
    {
        $s = $input[$field] ?? '';
        if (!is_string($s) || mb_strlen($s, 'UTF-8') > $max || ($required && trim($s) === '')) {
            throw new DomainException(LcepText::t('Uzupełnij pola formularza i sprawdź długość tekstu.'));
        }
        return trim($s);
    }

    private static function writeOrg(array $org, $expected, array $fields): void
    {
        $version = self::number($expected);
        if ($version !== (int)$org['revision'] || !self::command()->update(self::ORG, $fields + ['revision'=>$version+1],
            'id=:i AND revision=:v', [':i'=>$org['id'], ':v'=>$version])) throw self::conflict();
    }

    private static function office(int $id, bool $lock = false, bool $ownerOnly = false): array
    {
        $uid = self::user();
        $row = self::row(self::ORG, 'id=:i', [':i'=>$id], $lock);
        if (!$row || ((int)$row['owner_uid'] !== $uid && ($ownerOnly ||
            !self::row(self::MEMBER, 'org_id=:i AND uid=:u', [':i'=>$id, ':u'=>$uid])))) throw new CHttpException(403);
        return $row;
    }

    public static function directory(): array
    {
        $uid = self::user();
        self::install();
        return self::command()->select('id,title,country')->from(self::ORG)
            ->where('owner_uid=:o OR id IN (SELECT org_id FROM ' . self::MEMBER . ' WHERE uid=:m)', [':o'=>$uid, ':m'=>$uid])
            ->order('title,id')->queryAll();
    }

    public static function create(array $input): int
    {
        if (!LcEpPollStore::canCreateCampaign()) throw new CHttpException(403);
        $uid = self::user();
        $title = self::text($input, 'title', 180);
        $country = self::text($input, 'country', 2);
        $key = self::text($input, 'request_id', 32);
        if (!isset(LcEpCampaignCountries::names()[$country]) || !preg_match('/^[0-9a-f]{32}$/D', $key)) {
            throw new DomainException(LcepText::t('Sprawdź kraj i odśwież formularz.'));
        }
        self::install();
        $existing = static function () use ($uid, $key, $title, $country) {
            $row = self::row(self::ORG, 'owner_uid=:u AND create_key=:k', [':u'=>$uid, ':k'=>$key]);
            if ($row && ($row['title'] !== $title || $row['country'] !== $country)) throw self::conflict();
            return $row ? (int)$row['id'] : 0;
        };
        if ($id = $existing()) return $id;
        try {
            self::command()->insert(self::ORG, ['owner_uid'=>$uid, 'title'=>$title, 'country'=>$country, 'create_key'=>$key,
                'join_code'=>bin2hex(random_bytes(16)), 'revision'=>1, 'brief_version'=>0]);
        } catch (CDbException $e) {
            if ($id = $existing()) return $id;
            throw $e;
        }
        return $existing();
    }

    public static function member(int $id, array $input): void
    {
        self::tx(static function () use ($id, $input) {
            $org = self::office($id, true, true);
            $account = self::text($input, 'uid', 150);
            $uid = ctype_digit($account) ? self::number($account) : (int)self::command()->select('uid')->from('{{users}}')
                ->where('users_name=:n', [':n'=>$account])->queryScalar();
            if (!$uid) throw new DomainException(LcepText::t('Wskaż istniejące konto użytkownika LimeSurvey.'));
            $op = $input['intent'] ?? '';
            if (!in_array($op, ['addMember','removeMember'], true)) throw new DomainException(LcepText::t('Wybierz operację.'));
            if ($uid === (int)$org['owner_uid']) throw new DomainException(LcepText::t('Właściciel zachowuje dostęp do centrali.'));
            $where = 'org_id=:i AND uid=:u';
            $params = [':i'=>$id, ':u'=>$uid];
            if ($op === 'addMember' && !self::command()->select('uid')->from('{{users}}')->where('uid=:u', [':u'=>$uid])->queryScalar()) {
                throw new DomainException(LcepText::t('Wskaż istniejące konto użytkownika LimeSurvey.'));
            }
            self::writeOrg($org, $input['revision'] ?? null, []);
            if ($op === 'removeMember') self::command()->delete(self::MEMBER, $where, $params);
            elseif (!self::row(self::MEMBER, $where, $params)) self::command()->insert(self::MEMBER, ['org_id'=>$id, 'uid'=>$uid]);
        });
    }

    /** Only navigated by an authenticated reader; the plugin never fetches or expands this URL. */
    private static function material(array $input): array
    {
        $name = self::text($input, 'material_name', 150, false);
        $url = self::text($input, 'material_url', 1500, false);
        if ($name === '' && $url === '') return [];
        $p = parse_url($url);
        if (!$name || !$p || ($p['scheme'] ?? '') !== 'https' || empty($p['host']) || isset($p['user']) || isset($p['pass'])
            || isset($p['fragment']) || isset($p['port']) || !filter_var($url, FILTER_VALIDATE_URL)
            || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            throw new DomainException(LcepText::t('Podaj nazwę materiału i poprawny adres HTTPS do udostępniania.'));
        }
        $host = strtolower(rtrim($p['host'], '.'));
        // Only known public template / view shapes; personal editor URLs must stay within a designer account.
        if (preg_match('/(^|\.)canva\.com$/D', $host) &&
            (!in_array($host, ['www.canva.com', 'canva.com'], true)
            || !preg_match('~^/(?:templates/[A-Za-z0-9_-]+|design/[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)?/view)/?$~D', $p['path'] ?? ''))) {
            throw new DomainException(LcepText::t('W Canvie użyj adresu widoku projektu lub katalogu szablonów.'));
        }
        if (isset($p['query'])) {
            // Provider share dialogs append tracking. Strip it before publishing, reject access tokens and unknown parameters.
            $shareParam = '';
            $driveFolder = $host === 'drive.google.com' && preg_match('~^/drive/(?:u/[0-9]+/)?folders/[A-Za-z0-9_-]+/?$~D', $p['path'] ?? '');
            foreach (explode('&', $p['query']) as $param) {
                if (preg_match('/^(?:utm_(?:content|campaign|medium|source|term)=[a-zA-Z0-9%_+.\-]*|usp=(?:sharing|drive_link))$/D', $param)) continue;
                $canvaPreview = $param === 'mode=preview' && in_array($host, ['www.canva.com', 'canva.com'], true);
                $resourceKey = $driveFolder && preg_match('/^resourcekey=[A-Za-z0-9_-]{1,256}$/D', $param);
                if ($shareParam !== '' || (!$canvaPreview && !$resourceKey)) {
                    throw new DomainException(LcepText::t('Użyj adresu do udostępnienia utworzonego przez dostawcę materiału.'));
                }
                $shareParam = '?' . $param;
            }
            $url = explode('?', $url, 2)[0] . $shareParam;
        }
        return ['name'=>$name,'url'=>$url];
    }

    public static function brief(int $id, array $input): void
    {
        self::tx(static function () use ($id, $input) {
            $org = self::office($id, true);
            $due = self::text($input, 'due', 10, false);
            if ($due !== '' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $due, $m) ||
                !checkdate((int)$m[2], (int)$m[3], (int)$m[1]))) throw new DomainException(LcepText::t('Sprawdź termin wytycznych.'));
            $brief = ['title'=>self::text($input, 'title', 180), 'body'=>self::text($input, 'body', 3000),
                'due'=>$due, 'material'=>self::material($input), 'published_at'=>gmdate('Y-m-d H:i:s')];
            self::writeOrg($org, $input['revision'] ?? null, ['brief_version'=>(int)$org['brief_version']+1, 'brief'=>self::json($brief)]);
        });
    }

    private static function json(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private static function decode($value)
    {
        return $value === null ? null : json_decode($value, true, 16, JSON_THROW_ON_ERROR);
    }

    private static function link(int $campaign, bool $lock = false)
    {
        return self::row(self::LINK, 'campaign_id=:c', [':c'=>$campaign], $lock);
    }

    private static function writeLink(int $campaign, $existing, $expected, array $changes): void
    {
        $version = self::number($expected, 0);
        if ($version !== (int)($existing['revision'] ?? 0)) throw self::conflict();
        $changes['revision'] = $version + 1;
        if (!$existing) {
            self::command()->insert(self::LINK, ['campaign_id'=>$campaign] + $changes);
        } elseif (!self::command()->update(self::LINK, $changes, 'campaign_id=:c AND revision=:v', [':c'=>$campaign, ':v'=>$version])) {
            throw self::conflict();
        }
    }

    private static function lockCampaign(int $campaign): void
    {
        if ($campaign < 1) throw new CHttpException(403);
        LcEpPollStore::lockedRows(self::command()->select('sid')->from(LcEpPollStore::PROJECT)->where('sid=:s', [':s'=>-$campaign]));
    }

    public static function request(int $campaign, array $input): void
    {
        self::tx(static function () use ($campaign, $input) {
            // Serialize with member changes and competing first affiliations, including requests to different offices.
            self::lockCampaign($campaign);
            if (!LcEpPollStore::canManageCampaign($campaign)) throw new CHttpException(403);
            $plan = LcEpPollStore::planner(-$campaign);
            $code = self::text($input, 'join_code', 32);
            $org = self::row(self::ORG, 'join_code=:c AND country=:k', [':c'=>$code, ':k'=>$plan['country']], true);
            if (!$org) throw new DomainException(LcepText::t('Sprawdź kod centrali i kraj kampanii.'));
            $kind = self::text($input, 'kind', 12);
            if (!isset(self::KINDS[$kind])) throw new DomainException(LcepText::t('Wybierz rodzaj zespołu.'));
            $link = self::link($campaign, true);
            if ($link && $link['state'] !== 'closed') throw self::conflict();
            self::writeLink($campaign, $link, $input['revision'] ?? null, ['org_id'=>$org['id'], 'state'=>'pending', 'kind'=>$kind,
                'title'=>$plan['title'], 'area_label'=>LcEpCampaignCountries::label($plan['country'], $plan['area']),
                'currency'=>$plan['currency'] ?? 'PLN', 'allocation_cents'=>null, 'snapshot'=>null, 'ack_version'=>0, 'ack_at'=>null]);
        });
    }

    /** Keep a revision tombstone so an old request cannot recreate a revoked affiliation. */
    private static function closed(): array
    {
        return ['state'=>'closed','currency'=>null,'allocation_cents'=>null,'snapshot'=>null,'ack_version'=>0,'ack_at'=>null,'title'=>'','area_label'=>'','kind'=>'','org_id'=>0];
    }

    public static function centralAction(int $orgId, int $campaign, array $input): void
    {
        self::tx(static function () use ($orgId, $campaign, $input) {
            self::office($orgId, true);
            $link = self::link($campaign, true);
            if (!$link || (int)$link['org_id'] !== $orgId || $link['state'] === 'closed') throw new CHttpException(403);
            $op = $input['intent'] ?? '';
            if ($op === 'approve' && $link['state'] === 'pending') $changes = ['state'=>'active'];
            elseif ($op === 'allocation' && $link['state'] === 'active') {
                if (!$link['currency']) throw new DomainException(LcepText::t('Poproś zespół o publikację zestawienia z walutą kampanii.'));
                $raw = $input['allocation_amount'] ?? null;
                if (!is_string($raw)) throw new DomainException(LcepText::t('Podaj kwotę przydziału lub wyczyść pole, aby zdjąć przydział.'));
                $changes = ['allocation_cents'=>LcEpCampaignPlanner::money(trim($raw))];
            } elseif ($op === 'disconnect') $changes = self::closed();
            else throw self::conflict();
            self::writeLink($campaign, $link, $input['revision'] ?? null, $changes);
        });
    }

    private static function summary(array $plan): array
    {
        $progress = ['total'=>count($plan['tasks']), 'done'=>0, 'overdue'=>0];
        $today = date('Y-m-d');
        foreach ($plan['tasks'] as $task) {
            if ($task['status'] === 'done') ++$progress['done'];
            elseif ($task['due'] < $today) ++$progress['overdue'];
        }
        $events = [];
        foreach ($plan['events'] as $event) {
            $events[$event['id']] = LcepElectionMapActivities::event($event);
        }
        return ['budget'=>$plan['budget'], 'currency'=>$plan['currency'] ?? 'PLN', 'tasks'=>$progress, 'events'=>$events];
    }

    public static function localAction(int $campaign, array $input): ?array
    {
        return self::tx(static function () use ($campaign, $input) {
            $op = $input['intent'] ?? '';
            if ($campaign < 1 || !in_array($op, ['leave','publish','previewPublication','withdraw','ack'], true)) throw new CHttpException(403);
            // Match the planner membership writer's lock, then re-check the effective grant.
            self::lockCampaign($campaign);
            if (!($op === 'leave' ? LcEpPollStore::canManageCampaign($campaign) : LcEpPollStore::canEditPlanner(-$campaign))) throw new CHttpException(403);
            $link = self::link($campaign);
            if (!$link || $link['state'] === 'closed') throw self::conflict();
            $org = self::row(self::ORG, 'id=:i', [':i'=>$link['org_id']], true);
            $link = self::link($campaign, true);
            if (!$link || !$org || (int)$org['id'] !== (int)$link['org_id'] || ($op !== 'leave' && $link['state'] !== 'active')) throw self::conflict();
            if ($op === 'leave') $changes = self::closed();
            elseif ($op === 'withdraw') $changes = ['snapshot'=>null];
            elseif ($op === 'ack') {
                $version = self::number($input['brief_version'] ?? null);
                if ($version !== (int)$org['brief_version']) throw self::conflict();
                $changes = ['ack_version'=>$version, 'ack_at'=>gmdate('Y-m-d H:i:s')];
            } else {
                $plan = LcEpPollStore::planner(-$campaign);
                if (self::number($input['planner_revision'] ?? null) !== (int)$plan['revision']) throw self::conflict();
                $summary = self::summary($plan);
                $published = LcepElectionMapActivities::publication($campaign, $input, $summary['events']);
                $snapshot = ['budget'=>$summary['budget'], 'currency'=>$summary['currency'], 'tasks'=>$summary['tasks'],
                    'published_at'=>gmdate('Y-m-d H:i:s')] + $published;
                $encoded = self::json($snapshot);
                // MariaDB/MySQL TEXT is limited to 65,535 bytes, including UTF-8 and JSON punctuation.
                if (strlen($encoded) > 65535) throw new DomainException(LcepText::t('Zestawienie jest za duże. Wybierz mniej tras lub wydarzeń.'));
                if ($op === 'previewPublication') {
                    if (self::number($input['revision'] ?? null) !== (int)$link['revision']) throw self::conflict();
                    return $snapshot;
                }
                $changes = ['currency'=>$summary['currency'], 'snapshot'=>$encoded];
            }
            self::writeLink($campaign, $link, $input['revision'] ?? null, $changes);
            return null;
        });
    }

    public static function campaign(int $campaign): array
    {
        return self::tx(static function () use ($campaign) {
            self::lockCampaign($campaign);
            if (!LcEpPollStore::canReadPlanner(-$campaign)) throw new CHttpException(403);
            $plan = LcEpPollStore::planner(-$campaign);
            $link = self::link($campaign);
            $model = ['id'=>$campaign, 'title'=>$plan['title'], 'currency'=>$plan['currency'] ?? 'PLN', 'owner'=>LcEpPollStore::canManageCampaign($campaign),
                'edit'=>LcEpPollStore::canEditPlanner(-$campaign), 'state'=>$link['state'] ?? 'closed',
                'revision'=>(int)($link['revision'] ?? 0), 'planner_revision'=>$plan['revision']];
            if (!$link || $link['state'] === 'closed') return $model;
            $org = self::row(self::ORG, 'id=:i', [':i'=>$link['org_id']], true);
            $link = self::link($campaign, true);
            // The HQ may have detached the team between the initial read and taking the HQ lock.
            if (!$org || !$link || $link['state'] === 'closed' || (int)$org['id'] !== (int)$link['org_id']) {
                return array_replace($model, ['state'=>'closed', 'revision'=>(int)($link['revision'] ?? 0)]);
            }
            $model['state'] = $link['state'];
            $model['revision'] = (int)$link['revision'];
            $model += ['office'=>$org['title'], 'kind'=>$link['kind']];
            if ($link['state'] === 'active') {
                $model += ['allocation_cents'=>isset($link['allocation_cents']) ? (int)$link['allocation_cents'] : null, 'brief'=>self::decode($org['brief']), 'brief_version'=>(int)$org['brief_version'],
                    'ack_version'=>(int)$link['ack_version'], 'snapshot'=>self::decode($link['snapshot'])];
                if ($model['edit']) {
                    $model['preview'] = self::summary($plan) + ['route_days'=>LcEpFieldRoutes::activeDays(-$campaign)];
                }
            }
            return $model;
        });
    }

    public static function dashboard(int $id): array
    {
        // Serialize the sensitive multi-query view with affiliation revocation and coordinator removal.
        return self::tx(static function () use ($id) {
            $org = self::office($id, true);
            $org['owner'] = (int)$org['owner_uid'] === self::user();
            $org['brief'] = self::decode($org['brief']);
            unset($org['create_key']);
            $org['members'] = $org['owner'] ? self::command()->select('u.uid,u.users_name')->from('{{users}} u')
                ->join(self::MEMBER . ' m', 'm.uid=u.uid')->where('m.org_id=:o', [':o'=>$id])->order('u.users_name,u.uid')->queryAll() : [];
            $org['teams'] = self::command()->select('campaign_id,revision,state,kind,title,area_label,currency,allocation_cents,snapshot,ack_version,ack_at')
                ->from(self::LINK)->where('org_id=:o AND state IN (:p,:a)', [':o'=>$id, ':p'=>'pending', ':a'=>'active'])
                ->order('title,campaign_id')->queryAll();
            $org['report_count'] = 0;
            $org['totals'] = [];
            foreach ($org['teams'] as &$team) {
                $team['snapshot'] = self::decode($team['snapshot']);
                if (!$team['snapshot']) continue;
                ++$org['report_count'];
                $currency = $team['snapshot']['currency'];
                if (!isset($org['totals'][$currency])) $org['totals'][$currency] = array_fill_keys(array_keys($team['snapshot']['budget']), 0);
                foreach ($team['snapshot']['budget'] as $key=>$value) $org['totals'][$currency][$key] += $value;
            }
            unset($team);
            return $org;
        });
    }
}
