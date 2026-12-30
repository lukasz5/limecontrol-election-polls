<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/Text.php';

final class LcEpRouteGeography
{
    const DETOUR_FACTOR = 1.30;
    const SPEED_KMH = 45;
    const MAX_STOPS = 80;
    private const GUGIK = 'https://services.gugik.gov.pl/uug/';

    /** Explicit point as latitude,longitude in WGS84. The empty field is valid for a legacy stop. */
    public static function coordinates(string $value): ?array
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        // A semicolon also accepts Polish decimal commas, e.g. 52,32; 21,10.
        if (strpos($value, ';') !== false) {
            $value = str_replace([';', ','], ['|', '.'], $value);
            $value = str_replace('|', ',', $value);
        }
        if (strlen($value) > 65 || !preg_match('/^([+-]?\d{1,3}(?:\.\d+)?)\s*,\s*([+-]?\d{1,3}(?:\.\d+)?)$/D', $value, $parts)
            || abs((float)$parts[1]) > 90 || abs((float)$parts[2]) > 180) {
            throw new DomainException(LcepText::t('Podaj szerokość i długość geograficzną WGS84, np. 52.22977, 21.01178.'));
        }
        return ['lat'=>(float)$parts[1], 'lon'=>(float)$parts[2]];
    }

    /** A saved WGS84 point, including coordinates entered as the address on older routes. */
    public static function confirmedPoint(array $stop): ?array
    {
        if (trim($stop['point'] ?? '') !== '') return self::coordinates($stop['point']);
        $name = trim($stop['location'] ?? '');
        if (preg_match('/^[+-]?\d/', $name)) {
            try {
                return self::coordinates($name);
            } catch (DomainException $ignored) {
                // A postal code or a street number is not a point.
            }
        }
        return null;
    }

    /** Only exact, unambiguous locality names and explicit coordinates resolve offline. */
    public static function point(array $stop, string $country = 'PL'): ?array
    {
        $point = self::confirmedPoint($stop);
        $name = trim($stop['location'] ?? '');
        if ($point !== null || $country !== 'PL' || $name === '') return $point;
        static $index;
        if ($index === null) {
            $index = json_decode(file_get_contents(__DIR__ . '/../data/route-localities-pl.json'), true, 4, JSON_THROW_ON_ERROR);
        }
        $value = $index[mb_strtolower($name, 'UTF-8')] ?? '';
        return self::coordinates($value);
    }

    public static function geocodeAvailable(): bool
    {
        return function_exists('curl_init');
    }

    private static function roadServer(): string
    {
        // Only the trusted PHP process environment can choose the HTTP origin.
        $url = rtrim((string)getenv('LCEP_OSRM_URL'), '/');
        $parts = parse_url($url);
        if (!is_array($parts) || !in_array($parts['scheme'] ?? '', ['http','https'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment']) || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            return '';
        }
        return $url;
    }

    public static function roadAvailable(): bool
    {
        return self::geocodeAvailable() && self::roadServer() !== '';
    }

    private static function response(string $url, string $service, int $limit): array
    {
        if (!self::geocodeAvailable()) {
            throw new DomainException(LcepText::t('Połączenie z usługą mapową wymaga rozszerzenia cURL w PHP.'));
        }
        $curl = curl_init($url);
        $body = '';
        curl_setopt_array($curl, [
            CURLOPT_FOLLOWLOCATION=>false, CURLOPT_CONNECTTIMEOUT=>3, CURLOPT_TIMEOUT=>9,
            CURLOPT_HTTPHEADER=>['Accept: application/json'], CURLOPT_USERAGENT=>'LimeControl Elections',
            CURLOPT_WRITEFUNCTION=>static function ($request, $chunk) use (&$body, $limit) {
                if (strlen($body) + strlen($chunk) > $limit) {
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        $complete = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        unset($curl);
        if ($complete !== true || $status !== 200) {
            throw new DomainException(LcepText::t('Usługa {0} nie zwróciła wyniku. Sprawdź adres lub punkty trasy i spróbuj ponownie.', [$service]));
        }
        $data = json_decode($body, true, 32);
        if (!is_array($data)) {
            throw new DomainException(LcepText::t('Nie udało się odczytać odpowiedzi usługi {0}.', [$service]));
        }
        return $data;
    }

    /** User-triggered single-address search. Choosing a returned candidate is a separate action. */
    public static function geocode(string $address): array
    {
        $address = trim($address);
        if ($address === '' || !mb_check_encoding($address, 'UTF-8') || mb_strlen($address, 'UTF-8') > 300) {
            throw new DomainException(LcepText::t('Podaj adres do wyszukania, np. Marki, Andersa 1.'));
        }
        $query = http_build_query(['request'=>'GetAddress','srid'=>4326,'address'=>$address,'exact_number'=>1], '', '&', PHP_QUERY_RFC3986);
        $response = self::response(self::GUGIK . '?' . $query, 'GUGiK', 131072);
        if (!array_key_exists('results', $response)) {
            // UUG omits results altogether when it reports zero matches.
            if (isset($response['returned objects']) && (string)$response['returned objects'] === '0') {
                return [];
            }
            throw new DomainException(LcepText::t('Nie udało się odczytać wyników wyszukiwania w GUGiK.'));
        }
        $found = [];
        foreach (array_slice((array)$response['results'], 0, 15) as $item) {
            if (!is_array($item) || !is_numeric($item['x'] ?? null) || !is_numeric($item['y'] ?? null)) {
                continue;
            }
            $lon = (float)$item['x'];
            $lat = (float)$item['y'];
            // UUG is a Polish address service. Reject projected or swapped coordinates.
            if (!is_finite($lat) || !is_finite($lon) || $lat < 48 || $lat > 56 || $lon < 13 || $lon > 25) {
                continue;
            }
            $parts = [];
            foreach (['code','city','citypart','street','number'] as $key) {
                if (is_scalar($item[$key] ?? null) && trim((string)$item[$key]) !== '') {
                    $parts[] = trim((string)$item[$key]);
                }
            }
            if ($parts) {
                $label = implode(' ', $parts);
                $area = trim((string)($item['jednostka'] ?? ''), '{} ');
                if ($area !== '') {
                    $label .= ' (' . str_replace(',', ', ', $area) . ')';
                }
                $found[] = ['label'=>$label, 'lat'=>$lat, 'lon'=>$lon];
            }
        }
        return $found;
    }

    private static function estimate(array $a, array $b): array
    {
        $lat1 = deg2rad($a['lat']);
        $lat2 = deg2rad($b['lat']);
        $deltaLon = deg2rad($a['lon'] - $b['lon']);
        $h = sin(($lat2 - $lat1) / 2) ** 2 + cos($lat1) * cos($lat2) * sin($deltaLon / 2) ** 2;
        $meters = 2 * 6371008.8 * asin(sqrt(max(0, min(1, $h)))) * self::DETOUR_FACTOR;
        return ['meters'=>$meters, 'seconds'=>$meters * 3.6 / self::SPEED_KMH];
    }

    private static function roadPath(array $points): string
    {
        $coordinates = [];
        foreach ($points as $point) {
            $coordinates[] = sprintf('%.7F,%.7F', $point['lon'], $point['lat']);
        }
        return implode(';', $coordinates);
    }

    /** Cells are directed; null means an unknown or unreachable leg and must not cost zero. */
    public static function matrix(array $stops, bool $road = false, string $country = 'PL'): array
    {
        $count = count($stops);
        if ($count > self::MAX_STOPS) {
            throw new DomainException(LcepText::t('Można przeliczyć do 80 przystanków.'));
        }
        $points = array_map(static function ($stop) use ($country) { return self::point($stop, $country); }, array_values($stops));
        $cells = array_fill(0, $count, array_fill(0, $count, null));
        if (!$road) {
            foreach ($points as $i=>$from) {
                foreach ($points as $j=>$to) {
                    if ($from !== null && $to !== null) {
                        $cells[$i][$j] = self::estimate($from, $to);
                    }
                }
            }
            return ['matrix'=>$cells, 'source'=>'estimate'];
        }
        if (!self::roadAvailable()) {
            throw new DomainException(LcepText::t('Administrator musi skonfigurować serwer tras drogowych OSRM.'));
        }
        $known = array_filter($points, static function ($point) { return $point !== null; });
        if (count($known) === 1) {
            $only = array_key_first($known);
            $cells[$only][$only] = ['meters'=>0.0,'seconds'=>0.0];
        } elseif (count($known) > 1) {
            $query = '/table/v1/driving/' . self::roadPath($known) . '?annotations=duration,distance&generate_hints=false&skip_waypoints=true';
            $response = self::response(self::roadServer() . $query, 'OSRM', 1048576);
            if (($response['code'] ?? '') !== 'Ok') {
                throw new DomainException(LcepText::t('OSRM nie wyznaczył odległości i czasów dla tej trasy.'));
            }
            $size = count($known);
            $indices = array_keys($known);
            foreach (['distances','durations'] as $key) {
                if (!is_array($response[$key] ?? null) || count($response[$key]) !== $size) {
                    throw new DomainException(LcepText::t('OSRM zwrócił niepełną tabelę czasów lub odległości.'));
                }
            }
            foreach ($indices as $i=>$from) {
                $distance = $response['distances'][$i] ?? null;
                $duration = $response['durations'][$i] ?? null;
                if (!is_array($distance) || !is_array($duration) || count($distance) !== $size || count($duration) !== $size) {
                    throw new DomainException(LcepText::t('OSRM zwrócił niepełną tabelę czasów lub odległości.'));
                }
                foreach ($indices as $j=>$to) {
                    $meters = $distance[$j] ?? null;
                    $seconds = $duration[$j] ?? null;
                    if ($meters === null || $seconds === null) {
                        continue;
                    }
                    if (!is_numeric($meters) || !is_numeric($seconds) || !is_finite((float)$meters)
                        || !is_finite((float)$seconds) || $meters < 0 || $seconds < 0) {
                        throw new DomainException(LcepText::t('OSRM zwrócił błędny czas lub odległość.'));
                    }
                    $cells[$from][$to] = ['meters'=>(float)$meters, 'seconds'=>(float)$seconds];
                }
            }
        }
        return ['matrix'=>$cells, 'source'=>'road'];
    }

    /** Road geometry through the supplied order, as GeoJSON coordinate pairs. */
    public static function geometry(array $stops, array $order, string $country = 'PL'): array
    {
        if (count($stops) > self::MAX_STOPS || count($order) !== count($stops)) {
            throw new DomainException(LcepText::t('Sprawdź liczbę przystanków na trasie.'));
        }
        if (count($order) < 2) {
            return [];
        }
        if (!self::roadAvailable()) {
            throw new DomainException(LcepText::t('Administrator musi skonfigurować serwer tras drogowych OSRM.'));
        }
        $points = [];
        $seen = [];
        foreach ($order as $index) {
            if (!is_int($index) || !isset($stops[$index]) || isset($seen[$index])) {
                throw new DomainException(LcepText::t('Sprawdź kolejność przystanków na trasie.'));
            }
            $seen[$index] = true;
            $point = self::point($stops[$index], $country);
            if ($point === null) {
                throw new DomainException(LcepText::t('Do narysowania przejazdu po drogach potrzebne są współrzędne wszystkich przystanków.'));
            }
            $points[] = $point;
        }
        $geometry = [];
        // Consecutive chunks share their endpoint. Do not bridge disconnected geometries.
        for ($start = 0; $start < count($points) - 1; $start += 39) {
            $chunk = array_slice($points, $start, 40);
            $query = '/route/v1/driving/' . self::roadPath($chunk) . '?geometries=geojson&overview=simplified&steps=false&generate_hints=false';
            $result = self::response(self::roadServer() . $query, 'OSRM', 2097152);
            $line = $result['routes'][0]['geometry'] ?? [];
            $vertices = $line['coordinates'] ?? [];
            if (($result['code'] ?? '') !== 'Ok' || ($line['type'] ?? '') !== 'LineString'
                || !is_array($vertices) || count($vertices) < 2 || count($vertices) > 20000) {
                throw new DomainException(LcepText::t('OSRM nie zwrócił przebiegu całej trasy.'));
            }
            foreach ($vertices as $i=>$vertex) {
                if (!is_array($vertex) || !is_numeric($vertex[0] ?? null) || !is_numeric($vertex[1] ?? null)
                    || !is_finite((float)$vertex[0]) || !is_finite((float)$vertex[1]) || abs($vertex[0]) > 180 || abs($vertex[1]) > 90) {
                    throw new DomainException(LcepText::t('OSRM zwrócił błędny przebieg trasy.'));
                }
                $pair = [(float)$vertex[0], (float)$vertex[1]];
                if ($start > 0 && $i === 0) {
                    if ($pair !== end($geometry)) {
                        throw new DomainException(LcepText::t('OSRM nie zwrócił ciągłego przebiegu całej trasy.'));
                    }
                } else {
                    $geometry[] = $pair;
                }
            }
        }
        return $geometry;
    }
}
