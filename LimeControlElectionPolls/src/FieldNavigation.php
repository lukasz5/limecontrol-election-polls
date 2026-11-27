<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/RouteGeography.php';

final class LcEpFieldNavigation
{
    private const GOOGLE = 'https://www.google.com/maps/dir/?';
    private const APPLE = 'https://maps.apple.com/directions?';
    private const MAX_URL = 2048;
    // Mobile browsers accept three intermediate waypoints between origin and destination.
    private const MAX_LEGS = 4;

    private static function target(array $stop): string
    {
        $point = $stop['point'] ?? '';
        if (is_string($point) && $point !== '') {
            try {
                if (LcEpRouteGeography::coordinates($point) !== null) {
                    // Saved points are already normalized; convert older decimal-comma pairs as well.
                    if (strpos($point, ';') !== false) $point = str_replace(',', '.', $point);
                    return str_replace([';', ' '], [',',''], trim($point));
                }
            } catch (DomainException $ignored) {
                // A readable address can still be used for an older stop.
            }
        }
        return trim((string)($stop['location'] ?? ''));
    }

    private static function url(string $base, array $params): ?string
    {
        $url = $base . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        return strlen($url) <= self::MAX_URL ? $url : null;
    }

    public static function stopLinks(array $stop): array
    {
        $target = self::target($stop);
        if ($target === '') return ['google'=>null, 'apple'=>null];
        return [
            'google'=>self::url(self::GOOGLE, ['api'=>1, 'destination'=>$target, 'travelmode'=>'driving', 'dir_action'=>'navigate']),
            'apple'=>self::url(self::APPLE, ['destination'=>$target, 'mode'=>'driving']),
        ];
    }

    private static function routeUrl(array $targets, int $from, int $to): ?string
    {
        if ($targets[$from] === '' || $targets[$to] === '') return null;
        $via = array_slice($targets, $from + 1, $to - $from - 1);
        foreach ($via as $point) {
            // A pipe is interpreted as a waypoint separator even when URL encoded.
            if ($point === '' || strpos($point, '|') !== false) return null;
        }
        $params = ['api'=>1, 'origin'=>$targets[$from], 'destination'=>$targets[$to], 'travelmode'=>'driving', 'dir_action'=>'navigate'];
        if ($via) $params['waypoints'] = implode('|', $via);
        return self::url(self::GOOGLE, $params);
    }

    /** Inclusive zero-based stop ranges. An unrepresentable leg stays in the result with a null URL. */
    public static function segments(array $stops): array
    {
        $count = count($stops);
        if (!$count) return [];
        if ($count === 1) return [['from'=>0,'to'=>0,'url'=>self::stopLinks($stops[0])['google']]];
        $targets = array_map([self::class, 'target'], array_values($stops));
        $parts = [];
        for ($from=0; $from<$count-1; $from=$to) {
            // Prefer the longest valid segment, retaining its destination as the next origin.
            $to = min($from + self::MAX_LEGS, $count - 1);
            do {
                $url = self::routeUrl($targets, $from, $to);
                if ($url !== null || $to === $from + 1) break;
                --$to;
            } while (true);
            $parts[] = ['from'=>$from, 'to'=>$to, 'url'=>$url];
        }
        return $parts;
    }
}
