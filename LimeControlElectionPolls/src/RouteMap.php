<?php
// SPDX-License-Identifier: GPL-2.0-or-later
/** Fixed-size Web Mercator viewport shared by the local outline and optional street tiles. */
final class LcEpRouteMap
{
    private const WIDTH = 720;
    private const HEIGHT = 400;

    private static function project($lon, $lat): array
    {
        $lat = deg2rad(max(-85.05112878, min(85.05112878, $lat)));
        return [($lon + 180) / 360, (1 - asinh(tan($lat)) / M_PI) / 2];
    }

    public static function build(array $points, array $order, bool $tiles, array $road = [], string $country = 'PL'): array
    {
        $stops = [];
        foreach ($order as $index) {
            $point = $points[$index];
            $stops[] = $point === null ? null : self::project($point['lon'], $point['lat']);
        }
        $bounds = array_values(array_filter($stops, 'is_array'));
        if (!$bounds) return [];
        $road = array_map(static function ($p) { return self::project($p[0], $p[1]); }, $road);
        $bounds = array_merge($bounds, $road);
        $x = array_column($bounds, 0);
        $y = array_column($bounds, 1);
        $cx = (max($x) + min($x)) / 2;
        $cy = (max($y) + min($y)) / 2;
        $zoom = 16;
        while ($zoom > 0) {
            $world = 256 * (2 ** $zoom);
            if ((max($x) - min($x)) * $world <= self::WIDTH - 78
                && (max($y) - min($y)) * $world <= self::HEIGHT - 72) break;
            --$zoom;
        }
        $world = 256 * (2 ** $zoom);
        $left = $cx * $world - self::WIDTH / 2;
        $top = $cy * $world - self::HEIGHT / 2;
        $at = static function ($p) use ($world, $left, $top) {
            return [round($p[0] * $world - $left, 1), round($p[1] * $world - $top, 1)];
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
        $tileList = [];
        if ($tiles) {
            $end = (2 ** $zoom) - 1;
            for ($ty=max(0, (int)floor($top / 256)); $ty<=min($end, ceil(($top+self::HEIGHT)/256)-1); ++$ty) {
                for ($tx=max(0, (int)floor($left / 256)); $tx<=min($end, ceil(($left+self::WIDTH)/256)-1); ++$tx) {
                    $tileList[] = ['x'=>round($tx*256-$left,1), 'y'=>round($ty*256-$top,1), 'tile'=>"$zoom/$tx/$ty"];
                }
            }
        }
        static $outline;
        if ($country === 'PL' && $outline === null) {
            $outline = json_decode(file_get_contents(dirname(__DIR__) . '/data/routes/poland-outline.json'), true, 8, JSON_THROW_ON_ERROR);
        }
        $borders = [];
        foreach (($country === 'PL' ? $outline : []) as $ring) {
            $borders[] = array_map(static function ($p) use ($at) { return $at(self::project($p[0],$p[1])); }, $ring);
        }
        $latitude = atan(sinh(M_PI * (1 - 2*$cy)));
        $metersPerPixel = 40075016.69 * cos($latitude) / $world;
        $magnitude = 10 ** floor(log10($metersPerPixel * 105));
        $scale = $magnitude;
        foreach ([2,5,10] as $factor) {
            if ($factor*$magnitude <= $metersPerPixel*105) $scale = $factor*$magnitude;
        }
        return ['markers'=>array_values($markers), 'paths'=>$paths, 'borders'=>$borders, 'tiles'=>$tileList,
            'scaleMeters'=>$scale,'scalePixels'=>round($scale/$metersPerPixel,1), 'road'=>(bool)$road];
    }

    private static function pairs(array $points): string
    {
        return implode(' ', array_map(static function ($p) { return implode(',', $p); }, $points));
    }

    public static function svg(array $map): string
    {
        if (!$map) return '';
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 720 400" width="100%" role="img" aria-label="Mapa kolejnych przystanków trasy">';
        $svg .= '<rect width="720" height="400" fill="#edf2f5"/>';
        foreach ($map['borders'] as $ring) {
            $svg .= '<polygon points="' . self::pairs($ring) . '" fill="#f6f5e9" stroke="#88998e" stroke-width="1.5"/>';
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
                . ($map['road'] ? '' : ' stroke-dasharray="8 4"') . '/>';
        }
        foreach ($map['markers'] as $marker) {
            [$x, $y] = $marker['xy'];
            $numbers = $marker['numbers'];
            $label = count($numbers) === 1 ? $numbers[0] : $numbers[0].'+';
            $svg .= '<g transform="translate('.$x.' '.$y.')"><title>Przystanki: '.implode(', ', $numbers).'</title>'
                . '<circle r="13" stroke="white" stroke-width="2" fill="#134e4a"/><text text-anchor="middle" y="4.5" font-size="13" fill="#fff">'.$label.'</text></g>';
        }
        $scaleLabel = $map['scaleMeters'] >= 1000 ? ($map['scaleMeters']/1000).' km' : $map['scaleMeters'].' m';
        $end = 15+$map['scalePixels'];
        return $svg.'<rect x="6" y="360" width="123" height="35" rx="3" fill="#fff" opacity=".9"/>'
            .'<text x="15" y="376" font-size="13" fill="#243b36">'.$scaleLabel.'</text>'
            .'<path d="M15 380v5H'.$end.'v-5" fill="none" stroke="#243b36" stroke-width="2"/></svg>';
    }
}
