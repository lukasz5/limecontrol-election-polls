<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/Text.php';
/** Fixed-size Web Mercator viewport shared by the local outline and optional street tiles. */
final class LcEpRouteMap
{
    private const WIDTH = 720;
    private const HEIGHT = 400;

    public static function project($lon, $lat): array
    {
        $lat = deg2rad(max(-85.05112878, min(85.05112878, $lat)));
        return [($lon + 180) / 360, (1 - asinh(tan($lat)) / M_PI) / 2];
    }

    /** Fit the shortest longitude arc so routes crossing 180° stay together. */
    public static function viewport(array $points): array
    {
        $x = array_column($points, 0);
        sort($x, SORT_NUMERIC);
        $right = end($x);
        $left = $x[0];
        $largestGap = $left + 1 - $right;
        for ($i = 1; $i < count($x); $i++) {
            $gap = $x[$i] - $x[$i - 1];
            if ($gap > $largestGap) {
                $largestGap = $gap;
                $left = $x[$i];
                $right = $x[$i - 1] + 1;
            }
        }
        $y = array_column($points, 1);
        $height = max($y) - min($y);
        // Vector overlays can use the entire frame; street tiles require integer zoom levels.
        $vectorScale = min((self::WIDTH-78)/max($right-$left,1e-12), (self::HEIGHT-72)/max($height,1e-12), 256*(2**16));
        $zoom = 16;
        while ($zoom > 0 && (($right - $left) * 256 * (2 ** $zoom) > self::WIDTH - 78
            || $height * 256 * (2 ** $zoom) > self::HEIGHT - 72)) --$zoom;
        return ['x'=>fmod(($left + $right) / 2, 1), 'y'=>(max($y) + min($y)) / 2, 'z'=>$zoom, 'vectorScale'=>$vectorScale];
    }

    /** Display geometry only. Never used for choosing a stop or assigning an electoral area. */
    public static function country(string $code): array
    {
        static $catalog = null, $cache = [];
        if (isset($cache[$code])) return $cache[$code];
        if ($catalog === null) {
            $catalog = json_decode(file_get_contents(__DIR__ . '/../data/routes/country-outlines.json'), true, 32, JSON_THROW_ON_ERROR);
        }
        $groups = $catalog[$code]['groups'] ?? [];
        $default = $catalog[$code]['main'] ?? '';
        $polygons = $all = $regions = [];
        foreach ($groups as $group) {
            $groupPoints = [];
            foreach ($group['polygons'] as $polygon) {
                $rings = [];
                foreach ($polygon as $index=>$ring) {
                    $points = [];
                    $previous = isset($rings[0]) ? $rings[0][0][0] : null;
                    foreach ($ring as [$lon, $lat]) {
                        $p = self::project($lon, $lat);
                        if ($index === 0) $groupPoints[] = $p;
                        if ($previous !== null) $p[0] += round($previous - $p[0]);
                        $points[] = [round($p[0], 7), round($p[1], 7)];
                        $previous = $p[0];
                    }
                    $rings[] = $points;
                }
                $polygons[] = $rings;
            }
            $regions[$group['key']] = ['name'=>$group['name'], 'view'=>self::viewport($groupPoints)];
            $all = array_merge($all, $groupPoints);
        }
        $view = $regions[$default]['view'] ?? ($all ? self::viewport($all) : ['x'=>0.5,'y'=>0.5,'z'=>1]);
        return $cache[$code] = ['regions'=>$regions, 'polygons'=>$polygons, 'view'=>$view, 'main'=>$default];
    }

    public static function build(array $points, array $order, bool $tiles, array $road = [], string $country = 'PL', bool $connect = true): array
    {
        $shape = self::country($country);
        $stops = [];
        foreach ($order as $index) {
            $point = $points[$index];
            $stops[] = $point === null ? null : self::project($point['lon'], $point['lat']);
        }
        $road = array_map(static function ($p) { return self::project($p[0], $p[1]); }, $road);
        $bounds = array_merge(array_values(array_filter($stops, 'is_array')), $road);
        $view = $bounds ? self::viewport($bounds) : $shape['view'];
        ['x'=>$cx, 'y'=>$cy, 'z'=>$zoom] = $view;
        $world = 256 * (2 ** $zoom);
        $left = $cx * $world - self::WIDTH / 2;
        $top = $cy * $world - self::HEIGHT / 2;
        $at = static function ($p) use ($world, $left, $top, $cx) {
            $x = $p[0] + round($cx - $p[0]);
            return [round($x * $world - $left, 1), round($p[1] * $world - $top, 1)];
        };
        $markers = [];
        $paths = [];
        $segment = [];
        foreach ($stops as $pos=>$point) {
            if ($point === null) {
                if (count($segment) > 1) $paths[] = $segment;
                $segment = [];
                continue;
            }
            $xy = $at($point);
            $segment[] = $xy;
            $key = implode(',', $xy);
            if (!isset($markers[$key])) $markers[$key] = ['xy'=>$xy, 'numbers'=>[]];
            $markers[$key]['numbers'][] = $pos + 1;
        }
        if (count($segment) > 1) $paths[] = $segment;
        if ($road) $paths = [array_map($at, $road)];
        if (!$connect) $paths = [];
        $tileList = [];
        if ($tiles) {
            $end = (2 ** $zoom) - 1;
            for ($ty=max(0, (int)floor($top / 256)); $ty<=min($end, ceil(($top+self::HEIGHT)/256)-1); ++$ty) {
                for ($tx=(int)floor($left / 256); $tx<=ceil(($left+self::WIDTH)/256)-1; ++$tx) {
                    $tileX = (($tx % ($end+1)) + $end+1) % ($end+1);
                    $tileList[] = ['x'=>round($tx*256-$left,1), 'y'=>round($ty*256-$top,1), 'tile'=>"$zoom/$tileX/$ty"];
                }
            }
        }
        $borders = [];
        foreach ($shape['polygons'] as $polygon) {
            $xs = array_column($polygon[0], 0);
            $ys = array_column($polygon[0], 1);
            $shift = round($cx - (min($xs) + max($xs)) / 2);
            if ((max($xs) + $shift) * $world < $left || (min($xs) + $shift) * $world > $left + self::WIDTH
                || max($ys) * $world < $top || min($ys) * $world > $top + self::HEIGHT) continue;
            $rings = [];
            foreach ($polygon as $ring) {
                $rings[] = array_map(static function ($p) use ($world, $left, $top, $shift) {
                    return [round(($p[0]+$shift)*$world-$left, 1), round($p[1]*$world-$top, 1)];
                }, $ring);
            }
            $borders[] = $rings;
        }
        $latitude = atan(sinh(M_PI * (1 - 2*$cy)));
        $metersPerPixel = 40075016.69 * cos($latitude) / $world;
        $magnitude = 10 ** floor(log10($metersPerPixel * 105));
        $scale = $magnitude;
        foreach ([2,5,10] as $factor) {
            if ($factor*$magnitude <= $metersPerPixel*105) $scale = $factor*$magnitude;
        }
        return ['view'=>$view, 'markers'=>array_values($markers), 'paths'=>$paths, 'borders'=>$borders, 'tiles'=>$tileList,
            'scaleMeters'=>$scale,'scalePixels'=>round($scale/$metersPerPixel,1), 'road'=>(bool)$road];
    }

    private static function pairs(array $points): string
    {
        return implode(' ', array_map(static function ($p) { return implode(',', $p); }, $points));
    }

    public static function svg(array $map, array $links = [], ?string $description = null): string
    {
        $description = $description ?? LcepText::t('Mapa kolejnych przystanków trasy');
        if (!$map) return '';
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 720 400" width="100%" role="img" aria-label="'.htmlspecialchars($description, ENT_QUOTES, 'UTF-8').'">';
        $svg .= '<rect width="720" height="400" fill="#edf2f5"/>';
        foreach ($map['borders'] as $polygon) {
            $path = '';
            foreach ($polygon as $ring) $path .= 'M'.self::pairs($ring).'Z';
            $svg .= '<path d="'.$path.'" fill-rule="evenodd" fill="#f6f5e9" stroke="#88998e" stroke-width="1.5"/>';
        }
        if (!$map['tiles']) {
            for ($x=60; $x<720; $x+=120) $svg .= '<path d="M'.$x.' 0v400" stroke="#899694" opacity=".15"/>';
            for ($y=40; $y<400; $y+=80) $svg .= '<path d="M0 '.$y.'h720" stroke="#899694" opacity=".15"/>';
        }
        foreach ($map['tiles'] as $tile) {
            $svg .= '<image x="'.$tile['x'].'" y="'.$tile['y'].'" width="256" height="256" href="https://tile.openstreetmap.org/'.$tile['tile'].'.png"/>';
        }
        foreach ($map['paths'] as $path) {
            $pairs = self::pairs($path);
            $svg .= '<polyline points="'.$pairs.'" fill="none" stroke="#fff" stroke-width="6" stroke-linejoin="round"/>';
            $svg .= '<polyline points="'.$pairs.'" fill="none" stroke="#16665c" stroke-width="3" stroke-linejoin="round"'
                . ($map['road'] ? '' : ' ' . 'stroke-dasharray="8 4"') . '/>';
        }
        foreach ($map['markers'] as $marker) {
            [$x, $y] = $marker['xy'];
            $numbers = $marker['numbers'];
            $label = count($numbers) === 1 ? $numbers[0] : $numbers[0].'+';
            $linked = isset($links[$numbers[0]]);
            if ($linked) $svg .= '<a href="'.htmlspecialchars($links[$numbers[0]]['url'], ENT_QUOTES, 'UTF-8').'" aria-label="'
                .htmlspecialchars($links[$numbers[0]]['name'], ENT_QUOTES, 'UTF-8').'">';
            $svg .= '<g transform="translate('.$x.' '.$y.')"><title>'.LcepText::t('Przystanki: {0}', [implode(', ', $numbers)]).'</title>'
                . '<circle r="13" stroke="white" stroke-width="2" fill="#134e4a"/><text text-anchor="middle" y="4.5" font-size="13" fill="#fff">'.$label.'</text></g>';
            if ($linked) $svg .= '</a>';
        }
        $scaleLabel = $map['scaleMeters'] >= 1000 ? ($map['scaleMeters']/1000).' km' : $map['scaleMeters'].' m';
        $end = 15+$map['scalePixels'];
        return $svg.'<rect x="6" y="360" width="123" height="35" rx="3" fill="#fff" opacity=".9"/>'
            .'<text x="15" y="376" font-size="13" fill="#243b36">'.$scaleLabel.'</text>'
            .'<path d="M15 380v5H'.$end.'v-5" fill="none" stroke="#243b36" stroke-width="2"/></svg>';
    }
}
