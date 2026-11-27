<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/PollStore.php';

final class LcEpCampaignRoute
{
    const TABLE = '{{lcep_routes}}';
    const MAX_STOPS = 80;

    private static function install()
    {
        $db = App()->db;
        $name = $db->tablePrefix . 'lcep_routes';
        if ($db->schema->getTable($name)) {
            return;
        }
        try {
            $db->createCommand()->createTable(self::TABLE, [
                'sid' => 'integer NOT NULL', 'route_day' => 'char(10) NOT NULL',
                'payload' => $db->driverName === 'mysql' ? 'mediumtext NOT NULL' : 'text NOT NULL',
                'PRIMARY KEY (sid, route_day)',
            ]);
        } catch (CDbException $error) {
            if (!$db->schema->getTable($name, true)) {
                throw $error;
            }
        }
    }

    public static function validDay($value): bool
    {
        if (!is_string($value) || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $parts)) {
            return false;
        }
        return (int)$parts[1] >= 1900 && (int)$parts[1] <= 9998
            && checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]);
    }

    public static function planner($key, $requestedDay = null): ?array
    {
        $planner = LcEpPollStore::planner($key);
        if (!$planner) {
            return null;
        }
        self::install();
        $db = App()->db;
        $key = $planner['storage_key'];
        $day = self::validDay($requestedDay) ? $requestedDay
            : (new DateTimeImmutable('now', new DateTimeZone('Europe/Warsaw')))->format('Y-m-d');
        $planner['route_day'] = $day;
        $planner['route_days'] = $db->createCommand()->select('route_day')->from(self::TABLE)
            ->where('sid = :s', [':s'=>$key])->order('route_day')->queryColumn();
        $payload = $db->createCommand()->select('payload')->from(self::TABLE)
            ->where('sid = :s AND route_day = :d', [':s'=>$key, ':d'=>$day])->queryScalar();
        $planner['route_stops'] = $payload === false ? [] : json_decode($payload, true, 8, JSON_THROW_ON_ERROR);
        $version = $db->createCommand()->select('revision')->from(LcEpPollStore::PROJECT)
            ->where('sid = :s', [':s'=>$key])->queryScalar();
        if ($version === false || (int)$version !== (int)$planner['revision']) {
            throw new CHttpException(409, 'Kampania zmieniła się podczas odczytu. Wczytaj trasę ponownie.');
        }
        return $planner;
    }

    private static function text(array $row, string $key, int $limit): string
    {
        $value = $row[$key] ?? '';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $limit) {
            throw new DomainException('Sprawdź pola, długość nazwy i adresu przystanku.');
        }
        return trim($value);
    }

    private static function stops($rows): array
    {
        if (!is_array($rows) || count($rows) > self::MAX_STOPS) {
            throw new DomainException('Trasa jednego dnia może zawierać do ' . self::MAX_STOPS . ' przystanków.');
        }
        $stops = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new DomainException('Sprawdź pola przystanku.');
            }
            if (($row['remove'] ?? '') === '1') {
                continue;
            }
            $stop = [
                'location'=>self::text($row, 'location', 300), 'time'=>self::text($row, 'time', 5),
                'label'=>self::text($row, 'label', 180), 'event_id'=>self::text($row, 'event_id', 64),
            ];
            if (implode('', $stop) === '' && empty($row['existing'])) {
                continue;
            }
            if ($stop['location'] === '') {
                throw new DomainException('Podaj miejscowość lub adres przy każdym przystanku.');
            }
            if ($stop['time'] !== '' && !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $stop['time'])) {
                throw new DomainException('Godzinę przystanku podaj w formacie GG:MM.');
            }
            if ($stop['event_id'] !== '' && !preg_match('/^[a-f0-9]{32,64}$/D', $stop['event_id'])) {
                throw new DomainException('Wybierz wydarzenie z kalendarza tej kampanii.');
            }
            $position = filter_var($row['position'] ?? null, FILTER_VALIDATE_INT,
                ['options'=>['min_range'=>1, 'max_range'=>999]]);
            if ($position === false || isset($stops[$position])) {
                throw new DomainException('Nadaj każdemu przystankowi inny numer od 1 do 999.');
            }
            $stops[$position] = $stop;
        }
        ksort($stops, SORT_NUMERIC);
        $lastTime = '';
        foreach ($stops as $stop) {
            if ($stop['time'] !== '') {
                if ($stop['time'] < $lastTime) {
                    throw new DomainException('Podane godziny powinny odpowiadać kolejności przystanków.');
                }
                $lastTime = $stop['time'];
            }
        }
        return array_values($stops);
    }

    private static function submittedDay(array $input): string
    {
        if (($input['form_complete'] ?? '') !== '1') {
            throw new DomainException('Formularz trasy jest niekompletny. Wczytaj trasę ponownie.');
        }
        $day = $input['route_date'] ?? null;
        if (!self::validDay($day)) {
            throw new DomainException('Wybierz poprawną datę trasy.');
        }
        return $day;
    }

    /** Extend the draft in the submitted form. Only save() writes the itinerary. */
    public static function appendStop(array $input): array
    {
        self::submittedDay($input);
        $rows = $input['stops'] ?? null;
        if (!is_array($rows) || count($rows) >= self::MAX_STOPS) {
            throw new DomainException('Formularz mieści do ' . self::MAX_STOPS . ' przystanków.');
        }
        $positions = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new DomainException('Sprawdź pola przystanku.');
            }
            $position = filter_var($row['position'] ?? null, FILTER_VALIDATE_INT,
                ['options'=>['min_range'=>1, 'max_range'=>999]]);
            if ($position !== false) {
                $positions[$position] = true;
            }
        }
        $next = $positions ? max(array_keys($positions)) + 1 : 1;
        if ($next > 999) {
            $next = 1;
            while (isset($positions[$next])) { ++$next; }
        }
        $input['stops'] = array_values($rows);
        $input['stops'][] = ['position'=>$next];
        return $input;
    }

    public static function save($key, array $input): void
    {
        if (!LcEpPollStore::canEditPlanner($key)) {
            throw new CHttpException(403);
        }
        $day = self::submittedDay($input);
        $stops = self::stops($input['stops'] ?? null);
        $digest = hash('sha256', json_encode(['route', $day, $stops], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        self::install(); // Keep MariaDB DDL outside the transactional planner write.
        LcEpPollStore::mutatePlanner($key, $input['revision'] ?? null, $input['request_id'] ?? '', $digest,
            static function ($storageKey) use ($day, $stops) {
                $db = App()->db;
                $parameters = [':s'=>$storageKey, ':d'=>$day];
                $eventIds = array_unique(array_values(array_filter(array_column($stops, 'event_id'))));
                if ($eventIds) {
                    $events = $db->createCommand()->select('payload')->from(LcEpPollStore::EVENT)
                        ->where('sid = :s', [':s'=>$storageKey])->andWhere(['in', 'request_id', $eventIds])->queryColumn();
                    if (count($events) !== count($eventIds)) {
                        throw new DomainException('Wybierz wydarzenie z kalendarza tej kampanii.');
                    }
                    foreach ($events as $payload) {
                        $event = json_decode($payload, true, 8, JSON_THROW_ON_ERROR);
                        if ($event['start'] > $day || $event['end'] < $day) {
                            throw new DomainException('Wybrane wydarzenie nie odbywa się w dniu trasy.');
                        }
                    }
                }
                $previous = $db->createCommand()->delete(self::TABLE, 'sid = :s AND route_day = :d', $parameters);
                if ($stops) {
                    $db->createCommand()->insert(self::TABLE, ['sid'=>$storageKey, 'route_day'=>$day,
                        'payload'=>json_encode($stops, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
                } elseif (!$previous) {
                    throw new DomainException('Dodaj przynajmniej jeden przystanek.');
                }
            });
    }

    /** Called with the same campaign write lock used for route changes. */
    public static function checkEventDates($storageKey, $id, $start, $end): void
    {
        $db = App()->db;
        if (!$db->schema->getTable($db->tablePrefix . 'lcep_routes')) {
            return;
        }
        $routes = $db->createCommand()->select('route_day, payload')->from(self::TABLE)
            ->where('sid = :s AND (route_day < :start OR route_day > :end)',
                [':s'=>$storageKey, ':start'=>$start, ':end'=>$end])->query();
        foreach ($routes as $route) {
            $stops = json_decode($route['payload'], true, 8, JSON_THROW_ON_ERROR);
            if (in_array($id, array_column($stops, 'event_id'), true)) {
                throw new DomainException('Najpierw odłącz wydarzenie od przystanku trasy z dnia ' . $route['route_day'] . '.');
            }
        }
    }
}
