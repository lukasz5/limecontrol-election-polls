<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/RouteMap.php';

/** All layers use the route map's Web Mercator projection and longitude wrap. */
final class LcepElectionMapCanvas
{
    private $view;
    private $world;

    public function __construct(array $country, array $features, array $focus)
    {
        $points = [];
        foreach ($focus as $code) {
            foreach ($features[$code]['polygons'] as $polygon) {
                foreach ($polygon[0] as [$lon,$lat]) $points[] = LcEpRouteMap::project($lon,$lat);
            }
        }
        $this->view = $points ? LcEpRouteMap::viewport($points) : $country['view'];
        $this->world = $this->view['vectorScale'] ?? 256 * (2 ** $this->view['z']);
    }

    private function xy(float $x, float $y): string
    {
        return round(360 + ($x-$this->view['x'])*$this->world,1) . ',' . round(200 + ($y-$this->view['y'])*$this->world,1);
    }

    public function point(array $point): string
    {
        [$x,$y] = LcEpRouteMap::project($point['lon'],$point['lat']);
        return $this->xy($x+round($this->view['x']-$x), $y);
    }

    /** Place all rings of one polygon on the same side of the date line. */
    public function path(array $polygons, bool $projected = false): string
    {
        $path = '';
        foreach ($polygons as $polygon) {
            $reference = null;
            foreach ($polygon as $ring) {
                $points = [];
                $past = $reference;
                foreach ($ring as [$lon,$lat]) {
                    [$x,$y] = $projected ? [$lon,$lat] : LcEpRouteMap::project($lon,$lat);
                    $x += round(($past ?? $this->view['x'])-$x);
                    $past = $x;
                    $reference = $reference ?? $x;
                    $xy = $this->xy($x,$y);
                    if (!$points || end($points) !== $xy) $points[] = $xy;
                }
                if (count($points) >= 3) $path .= 'M' . implode(' ', $points) . 'Z';
            }
        }
        return $path;
    }

    /** A gap in the stored route breaks the line. Do not bridge it or connect different teams/days. */
    public function route(array $stops): array
    {
        $segments = $markers = $line = [];
        $past = null;
        foreach ($stops as $stop) {
            if ($stop['point'] === null) {
                if (count($line)>1) $segments[] = implode(' ', $line);
                $line = [];
                $past = null;
                continue;
            }
            $point = $stop['point'];
            [$x,$y] = LcEpRouteMap::project($point['lon'],$point['lat']);
            $x += round(($past ?? $this->view['x'])-$x);
            $past = $x;
            $line[] = $this->xy($x,$y);
            $markers[] = ['xy'=>$this->point($point),'label'=>$stop['label']];
        }
        if (count($line)>1) $segments[] = implode(' ', $line);
        return ['lines'=>$segments,'markers'=>$markers];
    }
}
