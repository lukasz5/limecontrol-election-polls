<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/Text.php';
/** Point-in-multipolygon for an explicitly selected historical unit. Only observed stops count. */
final class LcepElectionMapUnit
{
    private $polygons = [];

    public function __construct(array $geometry)
    {
        foreach ($geometry as $polygon) {
            $rings = [];
            foreach ($polygon as $ring) {
                $coordinates = [];
                $previous = $ring[0][0];
                foreach ($ring as [$lon,$lat]) {
                    $lon += 360 * round(($previous-$lon)/360);
                    $coordinates[] = [$lon,$lat];
                    $previous = $lon;
                }
                $xs = array_column($coordinates,0);
                $ys = array_column($coordinates,1);
                $rings[] = ['points'=>$coordinates,'box'=>[min($xs),min($ys),max($xs),max($ys)]];
            }
            $this->polygons[] = $rings;
        }
    }

    /** Return 1 inside, 0 outside, and -1 on a shared or unresolved boundary. */
    private static function inRing(array $ring, float $lon, float $lat): int
    {
        [$west,$south,$east,$north] = $ring['box'];
        $x = $lon + 360*round((($west+$east)/2-$lon)/360);
        if ($x<$west || $x>$east || $lat<$south || $lat>$north) return 0;
        $inside = false;
        $points = $ring['points'];
        [$ax,$ay] = $points[count($points)-1];
        foreach ($points as [$bx,$by]) {
            $cross = ($x-$ax)*($by-$ay) - ($lat-$ay)*($bx-$ax);
            if (abs($cross)<1e-10 && $x>=min($ax,$bx) && $x<=max($ax,$bx) && $lat>=min($ay,$by) && $lat<=max($ay,$by)) return -1;
            if (($ay>$lat) !== ($by>$lat) && $x < $ax+($bx-$ax)*($lat-$ay)/($by-$ay)) $inside = !$inside;
            $ax = $bx;
            $ay = $by;
        }
        return $inside ? 1 : 0;
    }

    public function locate(array $point): int
    {
        foreach ($this->polygons as $rings) {
            $outer = self::inRing($rings[0],$point['lon'],$point['lat']);
            if ($outer === -1) return -1;
            if (!$outer) continue;
            for ($i=1; $i<count($rings); ++$i) {
                $hole = self::inRing($rings[$i],$point['lon'],$point['lat']);
                if ($hole === -1) return -1;
                if ($hole === 1) continue 2;
            }
            return 1;
        }
        return 0;
    }

    public function activity(string $code, array $events, array $routes): array
    {
        $foundEvents = $foundRoutes = [];
        $stops = $edgeStops = $missingStops = 0;
        foreach ($events as $event) {
            if (!$event['points']) {
                if ($event['unit'] === $code) $foundEvents[] = $event + ['basis'=>LcepText::t('obszar wpisany w kalendarzu')];
                continue;
            }
            foreach ($event['points'] as $point) {
                if ($this->locate($point) === 1) {
                    $foundEvents[] = $event + ['basis'=>LcepText::t('współrzędne miejsca')];
                    break;
                }
            }
        }
        foreach ($routes as $route) {
            $names = [];
            foreach ($route['stops'] as $stop) {
                if (!$stop['point']) { ++$missingStops; continue; }
                $position = $this->locate($stop['point']);
                if ($position === -1) ++$edgeStops;
                if ($position === 1) $names[] = $stop['label'];
            }
            if ($names) {
                $stops += count($names);
                $foundRoutes[] = ['team'=>$route['team'],'date'=>$route['date'],'names'=>$names];
            }
        }
        return ['events'=>$foundEvents,'routes'=>$foundRoutes,'stops'=>$stops,'edgeStops'=>$edgeStops,'missingStops'=>$missingStops];
    }
}
