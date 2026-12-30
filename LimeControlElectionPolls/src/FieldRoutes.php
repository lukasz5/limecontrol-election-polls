<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/Text.php';
require_once __DIR__ . '/CampaignRoute.php';

/** A published day is independent of its editable itinerary. Access always requires an authenticated account. */
final class LcEpFieldRoutes
{
    private const TABLE = '{{lcep_field_routes}}';

    private static function install(): void
    {
        $db = App()->db;
        $name = $db->tablePrefix . 'lcep_field_routes';
        if ($db->schema->getTable($name)) return;
        try {
            $db->createCommand()->createTable(self::TABLE, [
                'sid'=>'integer NOT NULL', 'route_day'=>'char(10) NOT NULL', 'share_id'=>'char(32) NOT NULL UNIQUE',
                'version'=>'integer NOT NULL', 'row_revision'=>'integer NOT NULL', 'active'=>'integer NOT NULL', 'recipients'=>'text NOT NULL',
                'snapshot'=>$db->driverName === 'mysql' ? 'mediumtext NOT NULL' : 'text NOT NULL',
                'visits'=>'text NOT NULL', 'PRIMARY KEY (sid, route_day)',
            ]);
        } catch (CDbException $error) {
            if (!$db->schema->getTable($name, true)) throw $error;
        }
    }

    private static function encode($data): string
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private static function day($value): string
    {
        if (!LcEpCampaignRoute::validDay($value)) throw new DomainException(LcepText::t('Wybierz dzień trasy.'));
        return $value;
    }

    private static function forDay($key, $day)
    {
        return App()->db->createCommand()->select('*')->from(self::TABLE)
            ->where('sid=:s AND route_day=:d', [':s'=>$key, ':d'=>$day]);
    }

    private static function snapshot(array $planner): array
    {
        $events = array_column($planner['events'], 'title', 'id');
        $stops = [];
        foreach ($planner['route_stops'] as $stop) {
            $event = $stop['event_id'] ?? '';
            $stops[] = [
                'location'=>$stop['location'], 'label'=>$stop['label'] ?? '', 'time'=>$stop['time'] ?? '',
                'point'=>$stop['point'] ?? '', 'dwell'=>(int)($stop['dwell'] ?? 0),
                'event_id'=>$event, 'event_title'=>$events[$event] ?? '',
            ];
        }
        return ['title'=>$planner['title'], 'departure'=>$planner['departure'], 'stops'=>$stops];
    }

    private static function result(array $row): array
    {
        $route = json_decode($row['snapshot'], true, 8, JSON_THROW_ON_ERROR);
        $visits = json_decode($row['visits'], true, 4, JSON_THROW_ON_ERROR);
        foreach ($route['stops'] as $i=>&$stop) {
            unset($stop['event_id']);
            $stop['visited'] = !empty($visits[$i]);
        }
        unset($stop);
        return ['share_id'=>$row['share_id'],'day'=>$row['route_day'],'version'=>(int)$row['version']] + $route;
    }

    /** Published days remain manageable even after the last draft stop is removed. */
    public static function activeDays($key): array
    {
        $storageKey = LcEpPollStore::editablePlannerKey($key);
        if ($storageKey === null || !App()->db->schema->getTable(App()->db->tablePrefix . 'lcep_field_routes')) return [];
        return App()->db->createCommand()->select('route_day')->from(self::TABLE)
            ->where('sid=:s AND active=1', [':s'=>$storageKey])->order('route_day')->queryColumn();
    }

    /** Under the planner write lock, read the approved version even if a different draft exists. */
    public static function approvedStopsForMap($key, string $day): array
    {
        $storageKey = LcEpPollStore::editablePlannerKey($key);
        if ($storageKey === null) throw new CHttpException(403);
        $query = self::forDay($storageKey, self::day($day))->select('snapshot')->andWhere('active=1');
        if (App()->db->schema->getTable(App()->db->tablePrefix . 'lcep_field_routes')) {
            $value = $query->queryScalar();
            if ($value !== false) return json_decode($value, true, 8, JSON_THROW_ON_ERROR)['stops'];
        }
        throw new DomainException(LcepText::t('Wybierz zatwierdzoną trasę terenową tej kampanii.'));
    }

    public static function manage($key, $day, ?array $planner = null): ?array
    {
        $storageKey = LcEpPollStore::editablePlannerKey($key);
        if ($storageKey === null) return null;
        $day = self::day($day);
        self::install();
        $row = self::forDay($storageKey, $day)->queryRow();
        if (!$row) return null;
        if (!$planner || $planner['storage_key'] !== $storageKey || $planner['route_day'] !== $day) {
            $planner = LcEpCampaignRoute::planner($key, $day);
        }
        if (!$planner) return null;
        return self::result($row) + ['active'=>(bool)$row['active'],
            'recipients'=>json_decode($row['recipients'], true, 4, JSON_THROW_ON_ERROR),
            'draft_changed'=>self::snapshot($planner) !== json_decode($row['snapshot'], true, 8, JSON_THROW_ON_ERROR)];
    }

    private static function recipients($value): array
    {
        if (is_string($value)) {
            $value = preg_split('/[\s,;]+/u', trim($value), -1, PREG_SPLIT_NO_EMPTY);
        }
        if (!is_array($value) || count($value) > 200) {
            throw new DomainException(LcepText::t('Podaj do 200 identyfikatorów kont zespołu.'));
        }
        $uids = [];
        foreach ($value as $v) {
            $uid = filter_var($v, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1, 'max_range'=>2147483647]]);
            if ((!is_string($v) && !is_int($v)) || $uid === false) throw new DomainException(LcepText::t('Sprawdź identyfikatory kont odbiorców.'));
            $uids[$uid] = $uid;
        }
        sort($uids, SORT_NUMERIC);
        return $uids;
    }

    private static function existingRecipients(array $uids): void
    {
        if (!$uids) return;
        $n = App()->db->createCommand()->select('COUNT(*)')->from('{{users}}')->where(['in', 'uid', $uids])->queryScalar();
        if ((int)$n !== count($uids)) throw new DomainException(LcepText::t('Co najmniej jeden identyfikator odbiorcy nie wskazuje istniejącego konta.'));
    }

    private static function stopKeys(array $stops): array
    {
        $keys = [];
        foreach ($stops as $stop) {
            $keys[] = hash('sha256', self::encode([$stop['location'], $stop['point'], $stop['label'], $stop['time'], $stop['event_id']]));
        }
        return $keys;
    }

    /** Carry progress only for a visit that occurs exactly once in each snapshot. */
    private static function carriedVisits(array $oldStops, array $oldVisits, array $newStops): array
    {
        if ($oldStops === $newStops) return $oldVisits;
        $before = self::stopKeys($oldStops);
        $after = self::stopKeys($newStops);
        $beforeCount = array_count_values($before);
        $afterCount = array_count_values($after);
        $oldPositions = array_flip($before);
        $result = [];
        foreach ($after as $key) {
            $result[] = ($beforeCount[$key] ?? 0) === 1 && $afterCount[$key] === 1
                && !empty($oldVisits[$oldPositions[$key]]);
        }
        return $result;
    }

    /** All writes, including attendance, compare the read row on drivers without SELECT FOR UPDATE. */
    private static function updateRow(array $row, array $changes): void
    {
        $changes['row_revision'] = (int)$row['row_revision'] + 1;
        $saved = App()->db->createCommand()->update(self::TABLE, $changes,
            'share_id=:id AND row_revision=:v', [':id'=>$row['share_id'],':v'=>(int)$row['row_revision']]);
        if (!$saved) throw new CHttpException(409, LcepText::t('Stan trasy zmienił się. Odśwież widok.'));
    }

    public static function publish($key, array $input): void { self::change($key, $input, 'publish'); }
    public static function audience($key, array $input): void { self::change($key, $input, 'audience'); }
    public static function revoke($key, array $input): void { self::change($key, $input, 'revoke'); }

    private static function change($key, array $input, string $operation): void
    {
        if (!LcEpPollStore::canEditPlanner($key)) throw new CHttpException(403);
        $day = self::day($input['route_date'] ?? null);
        $uids = $operation === 'revoke' ? [] : self::recipients($input['recipients'] ?? null);
        // A read at a verified planner revision freezes event titles as well as addresses and times.
        $planner = $operation === 'publish' ? LcEpCampaignRoute::planner($key, $day) : null;
        $revision = $input['revision'] ?? null;
        $digest = hash('sha256', self::encode(['field-route', $operation, $day, $uids, (string)$revision]));
        self::install();
        LcEpPollStore::mutatePlanner($key, $revision, $input['request_id'] ?? '', $digest,
            static function ($storageKey) use ($day,$planner,$revision,$uids,$operation) {
                $db = App()->db;
                // Use a current read: field workers may have visited stops since the planner revision was loaded.
                $row = LcEpPollStore::lockedRows(self::forDay($storageKey, $day))[0] ?? null;
                self::existingRecipients($uids);
                if ($operation !== 'publish') {
                    if (!$row || !$row['active']) throw new DomainException(LcepText::t('Najpierw udostępnij trasę na ten dzień.'));
                    $changes = ['recipients'=>self::encode($uids)];
                    if ($operation === 'revoke') $changes['active'] = 0;
                    self::updateRow($row, $changes);
                    return;
                }
                if (!$planner || (int)$revision !== $planner['revision']) throw new CHttpException(409, LcepText::t('Trasa zmieniła się. Odśwież formularz.'));
                $snapshot = self::snapshot($planner);
                if (!$snapshot['stops']) throw new DomainException(LcepText::t('Przed udostępnieniem zapisz co najmniej jeden przystanek.'));
                $data = ['active'=>1,'recipients'=>self::encode($uids),'snapshot'=>self::encode($snapshot)];
                if (!$row) {
                    $db->createCommand()->insert(self::TABLE, $data + ['sid'=>$storageKey,'route_day'=>$day,
                        'share_id'=>bin2hex(random_bytes(16)),'version'=>1,'row_revision'=>0,'visits'=>self::encode(array_fill(0,count($snapshot['stops']),false))]);
                    return;
                }
                if (!$row['active']) $data['share_id'] = bin2hex(random_bytes(16));
                if (!$row['active'] || $data['snapshot'] !== $row['snapshot']) $data['version'] = (int)$row['version']+1;
                if ($data['snapshot'] !== $row['snapshot']) {
                    $old = json_decode($row['snapshot'], true, 8, JSON_THROW_ON_ERROR);
                    $visits = json_decode($row['visits'], true, 4, JSON_THROW_ON_ERROR);
                    $data['visits'] = self::encode(self::carriedVisits($old['stops'],$visits,$snapshot['stops']));
                }
                self::updateRow($row, $data);
            });
    }

    private static function fieldRow($shareId, bool $lock)
    {
        $uid = App()->user->isGuest ? 0 : (int)(App()->user->id ?? 0);
        if (!$uid || !is_string($shareId) || !preg_match('/^[0-9a-f]{32}$/D', $shareId)) throw new CHttpException(404);
        $db = App()->db;
        if (!$db->schema->getTable($db->tablePrefix . 'lcep_field_routes')) throw new CHttpException(404);
        $query = $db->createCommand()->select('*')->from(self::TABLE)->where('share_id=:id AND active=1', [':id'=>$shareId]);
        $row = $lock ? (LcEpPollStore::lockedRows($query)[0] ?? null) : $query->queryRow();
        if (!$row) throw new CHttpException(404);
        $recipients = json_decode($row['recipients'], true, 4, JSON_THROW_ON_ERROR);
        if (!in_array($uid, $recipients, true) && !LcEpPollStore::canEditPlanner((int)$row['sid'])) throw new CHttpException(404);
        return $row;
    }

    public static function view($shareId): array
    {
        return self::result(self::fieldRow($shareId, false));
    }

    public static function visit($shareId, $version, $stop): void
    {
        $db = App()->db;
        $tx = $db->beginTransaction();
        try {
            $row = self::fieldRow($shareId, true);
            $version = filter_var($version, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if ($version !== (int)$row['version']) throw new CHttpException(409, LcepText::t('Trasa została ponownie zatwierdzona. Wczytaj aktualną listę przystanków.'));
            $index = filter_var($stop, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0,'max_range'=>LcEpCampaignRoute::MAX_STOPS-1]]);
            $visits = json_decode($row['visits'], true, 4, JSON_THROW_ON_ERROR);
            if ($index === false || !array_key_exists($index, $visits)) throw new DomainException(LcepText::t('Wybierz przystanek udostępnionej trasy.'));
            if (!$visits[$index]) {
                $visits[$index] = true;
                self::updateRow($row, ['visits'=>self::encode($visits)]);
            }
            $tx->commit();
        } catch (Throwable $error) {
            if ($tx->active) $tx->rollback();
            throw $error;
        }
    }
}
