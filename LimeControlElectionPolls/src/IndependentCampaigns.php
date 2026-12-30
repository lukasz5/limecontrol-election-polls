<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/Text.php';

/** Campaigns use a stable negative planner key, separate from native positive survey IDs. */
trait LcEpIndependentCampaigns
{
    private static function installCampaigns()
    {
        $tables = [
            'lcep_campaigns' => ['id'=>'pk', 'owner_uid'=>'integer NOT NULL', 'request_id'=>'varchar(64) NOT NULL',
                'digest'=>'varchar(64) NOT NULL', 'UNIQUE (owner_uid, request_id)'],
            'lcep_campaign_members' => ['campaign_id'=>'integer NOT NULL', 'uid'=>'integer NOT NULL', 'role'=>'varchar(8) NOT NULL',
                'PRIMARY KEY (campaign_id, uid)'],
            'lcep_wave_anchors' => ['survey_id'=>'integer PRIMARY KEY', 'project_key'=>'integer NOT NULL UNIQUE'],
        ];
        $db = App()->db;
        foreach ($tables as $name=>$columns) {
            if ($db->schema->getTable($db->tablePrefix . $name)) {
                continue;
            }
            try {
                $db->createCommand()->createTable('{{' . $name . '}}', $columns);
            } catch (CDbException $e) {
                if (!$db->schema->getTable($db->tablePrefix . $name, true)) {
                    throw $e;
                }
            }
        }
    }

    private static function userId()
    {
        return App()->user->isGuest ? 0 : (int)(App()->user->id ?? 0);
    }

    public static function canCreateCampaign()
    {
        return self::userId() > 0 && Permission::model()->hasGlobalPermission('lcep_planner', 'create');
    }

    private static function campaignRole($id)
    {
        $uid = self::userId();
        if (!$uid || $id < 1) {
            return null;
        }
        self::installCampaigns();
        $db = App()->db;
        $owner = $db->createCommand()->select('owner_uid')->from(self::CAMPAIGN)->where('id=:i', [':i'=>$id])->queryScalar();
        if ($owner === false) {
            return null;
        }
        if ((int)$owner === $uid || Permission::model()->hasGlobalPermission('superadmin', 'read')) {
            return 'owner';
        }
        return $db->createCommand()->select('role')->from(self::MEMBER)
            ->where('campaign_id=:c AND uid=:u', [':c'=>$id, ':u'=>$uid])->queryScalar() ?: null;
    }

    public static function canManageCampaign($id)
    {
        return self::campaignRole((int)$id) === 'owner';
    }

    public static function createCampaign(array $input): int
    {
        if (!self::canCreateCampaign()) {
            throw new CHttpException(403);
        }
        $title = self::text($input, 'title', 180);
        $country = $input['country'] ?? 'PL';
        if (!is_string($country) || !isset(LcEpCampaignCountries::names()[$country])) {
            throw new DomainException(LcepText::t('Wybierz kraj z dostępnych modułów wyborczych.'));
        }
        $defaultArea = $country === 'PL' ? 'PL' : array_key_first(LcEpCampaignCountries::territories($country));
        $area = self::geography($input + ['area'=>$defaultArea], $country);
        $token = self::plannerId($input['request_id'] ?? null);
        $project = ['title'=>$title, 'area'=>$area, 'wave1'=>null, 'wave2'=>null];
        // Forms from earlier releases carried amounts in PLN, including foreign campaigns.
        $currency = $input['currency'] ?? 'PLN';
        if (!in_array($currency, LcEpCampaignCountries::currencies(), true)) {
            throw new DomainException(LcepText::t('Wybierz obsługiwaną walutę budżetu.'));
        }
        $settings = json_encode($project + ['country'=>$country, 'currency'=>$currency], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $receipt = $project;
        if ($country !== 'PL') $receipt['country'] = $country;
        if ($currency !== 'PLN') $receipt['currency'] = $currency;
        $digest = hash('sha256', json_encode($receipt, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        self::installCampaigns();
        self::installPlanner();
        $uid = self::userId();
        $existing = static function () use ($uid, $token, $digest) {
            $row = App()->db->createCommand()->select('id,digest')->from(self::CAMPAIGN)
                ->where('owner_uid=:u AND request_id=:r', [':u'=>$uid, ':r'=>$token])->queryRow();
            if ($row && $row['digest'] !== $digest) {
                throw self::conflict();
            }
            return $row ? (int)$row['id'] : 0;
        };
        if ($id = $existing()) {
            return $id;
        }
        $db = App()->db;
        $tx = $db->beginTransaction();
        try {
            $db->createCommand()->insert(self::CAMPAIGN, ['owner_uid'=>$uid, 'request_id'=>$token, 'digest'=>$digest]);
            // Lookup by the unique creation operation works across MySQL, PostgreSQL and SQLite.
            $id = $existing();
            $db->createCommand()->insert(self::PROJECT, ['sid'=>-$id, 'revision'=>1, 'wave2_sid'=>0, 'settings'=>$settings]);
            $tx->commit();
            return $id;
        } catch (Throwable $e) {
            if ($tx->active) {
                $tx->rollback();
            }
            if ($e instanceof CDbException && ($id = $existing())) {
                return $id;
            }
            throw $e;
        }
    }

    public static function campaignMembers($id)
    {
        $id = self::integer($id, 1);
        if (!self::canManageCampaign($id)) {
            throw new CHttpException(403);
        }
        $db = App()->db;
        $owner = $db->createCommand()->select('owner_uid')->from(self::CAMPAIGN)->where('id=:i', [':i'=>$id])->queryScalar();
        $members = $db->createCommand()->select('uid,role')->from(self::MEMBER)->where('campaign_id=:i', [':i'=>$id])->order('uid')->queryAll();
        array_unshift($members, ['uid'=>(int)$owner, 'role'=>'owner']);
        return $members;
    }

    public static function setCampaignMember($id, $uid, $role, $revision)
    {
        $id = self::integer($id, 1);
        if (!self::canManageCampaign($id)) {
            throw new CHttpException(403);
        }
        $uid = self::integer($uid, 1);
        $revision = self::integer($revision, 1);
        if (!in_array($role, ['read','edit','remove'], true)) {
            throw new DomainException(LcepText::t('Wybierz uprawnienie do kampanii.'));
        }
        $db = App()->db;
        $tx = $db->beginTransaction();
        try {
            $row = self::projectRow(-$id, true);
            if (!$row || !self::canManageCampaign($id)) {
                throw new CHttpException(403);
            }
            $owner = $db->createCommand()->select('owner_uid')->from(self::CAMPAIGN)->where('id=:i', [':i'=>$id])->queryScalar();
            if ((int)$owner === $uid) {
                throw new DomainException(LcepText::t('Właściciel kampanii zachowuje dostęp do zarządzania.'));
            }
            if ($role !== 'remove' && !$db->createCommand()->select('uid')->from('{{users}}')->where('uid=:u', [':u'=>$uid])->queryScalar()) {
                throw new DomainException(LcepText::t('Wskaż istniejące konto użytkownika.'));
            }
            $where = 'campaign_id=:i AND uid=:u';
            $params = [':i'=>$id, ':u'=>$uid];
            $old = $db->createCommand()->select('role')->from(self::MEMBER)->where($where, $params)->queryScalar();
            if (($old ?: 'remove') !== $role) {
                self::bumpRevision(-$id, $revision);
                $db->createCommand()->delete(self::MEMBER, $where, $params);
                if ($role !== 'remove') {
                    $db->createCommand()->insert(self::MEMBER, ['campaign_id'=>$id,'uid'=>$uid,'role'=>$role]);
                }
            }
            $tx->commit();
        } catch (Throwable $e) {
            if ($tx->active) {
                $tx->rollback();
            }
            throw $e;
        }
    }

    private static function bumpRevision($key, $revision)
    {
        if (!App()->db->createCommand()->update(self::PROJECT, ['revision'=>$revision+1],
            'sid=:s AND revision=:r', [':s'=>$key, ':r'=>$revision])) {
            throw self::conflict();
        }
    }

    /** Atomic, scoped mutation for planner extensions. Replays never rerun the callback. */
    public static function mutatePlanner($key, $revision, $requestId, $digest, callable $mutate)
    {
        self::authorizedRow($key, true, true);
        $revision = self::integer($revision, 1);
        $requestId = self::plannerId($requestId);
        if (!is_string($digest) || !preg_match('/^[a-f0-9]{64}$/D', $digest)) {
            throw new InvalidArgumentException('Invalid operation digest');
        }
        self::installPlanner();
        $db = App()->db;
        $tx = $db->beginTransaction();
        try {
            $row = self::authorizedRow($key, true, true, true);
            if (!$row) {
                throw new DomainException(LcepText::t('Najpierw utwórz kampanię.'));
            }
            $key = (int)$row['sid'];
            $old = self::itemQuery(self::OPERATION, $key, $requestId)->select('digest')->queryScalar();
            if ($old !== false) {
                if ($old !== $digest) {
                    throw self::conflict();
                }
            } else {
                if (self::itemQuery(self::EVENT, $key, $requestId)->select('request_id')->queryScalar() !== false) {
                    throw self::conflict();
                }
                self::bumpRevision($key, $revision);
                $mutate($key, self::settings($row));
                $db->createCommand()->insert(self::OPERATION, ['sid'=>$key, 'request_id'=>$requestId, 'digest'=>$digest]);
            }
            $tx->commit();
        } catch (Throwable $e) {
            if ($tx->active) {
                $tx->rollback();
            }
            throw $e;
        }
    }
}
