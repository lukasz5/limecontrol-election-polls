#!/usr/bin/env python3
"""Check the OSRM transport contract with a disposable loopback HTTP fixture and no outside requests."""
import argparse
import json
import os
from http.server import BaseHTTPRequestHandler, HTTPServer
from pathlib import Path
import subprocess
from threading import Thread
from urllib.parse import parse_qs, urlsplit

ROOT = Path(__file__).resolve().parents[2]
PHP_TEST = r"""
require 'LimeControlElectionPolls/src/RouteGeography.php';
function check($ok) { if (!$ok) { throw new RuntimeException('OSRM fixture mismatch'); } }
function rejected(callable $fn) {
    try { $fn(); } catch (DomainException $e) { return; }
    throw new RuntimeException('Expected provider error');
}
$stops = [['point'=>'50,17','location'=>'private address A'], ['location'=>'Unmapped test venue'],
          ['point'=>'50.1,17.1','time'=>'14:00'], ['point'=>'50.2,17.2','label'=>'private venue']];
$table = LcEpRouteGeography::matrix($stops,true);
check($table['source'] === 'road');
$m = $table['matrix'];
check($m[0][2] === ['meters'=>101.0,'seconds'=>11.0]);
check($m[2][0] === ['meters'=>110.0,'seconds'=>20.0]);
check($m[0][3] === null && $m[0][1] === null && $m[1][1] === null);
rejected(static function () use ($stops) { LcEpRouteGeography::geometry($stops,[0,1,2,3]); });
$long = [];
for ($i=0; $i<80; $i++) { $long[]=['point'=>'52,' . (19 + $i/100)]; }
$geometry = LcEpRouteGeography::geometry($long,range(79,0));
check(count($geometry) === 80 && $geometry[0] === [19.79,52.0] && $geometry[79] === [19.0,52.0]);
$origin = getenv('LCEP_OSRM_URL');
foreach (['sparse', 'negative', 'oversize', 'broken', 'redirect'] as $fault) {
    putenv('LCEP_OSRM_URL=' . $origin . '/' . $fault);
    rejected(static function () use ($stops) { LcEpRouteGeography::matrix($stops,true); });
}
putenv('LCEP_OSRM_URL=' . $origin . '/gap');
rejected(static function () use ($long) { LcEpRouteGeography::geometry($long,range(79,0)); });
"""

class Fixture(BaseHTTPRequestHandler):
    def log_message(self, *_):
        pass

    def do_GET(self):
        url = urlsplit(self.path)
        endpoint, coordinates = url.path.split("/v1/driving/")
        mode, service = endpoint.rsplit("/", 1)
        assert len(url.path) < 2300 and "private" not in self.path
        if mode == "/redirect":
            self.send_response(302)
            self.send_header("Location", "/unexpected")
            self.end_headers()
            return
        points = [[float(v) for v in c.split(",")] for c in coordinates.split(";")]
        if service == "table":
            assert parse_qs(url.query)["annotations"] == ["duration,distance"]
            assert points == [[17., 50.], [17.1, 50.1], [17.2, 50.2]]
            self.server.table_requests += 1
            values = [[i * 10 + j for j in range(3)] for i in range(3)]
            result = {"code": "Ok", "distances": [[100+v for v in row] for row in values],
                      "durations": [[10+v for v in row] for row in values]}
            result["durations"][0][2] = None
            result["distances"][0][2] = None
            if mode == "/sparse":
                result["distances"][0].pop()
            elif mode == "/negative":
                result["durations"][1][0] = -1
            elif mode == "/oversize":
                result["unused"] = "X" * 1048576
        else:
            assert service == "route" and 2 <= len(points) <= 40
            assert parse_qs(url.query)["geometries"] == ["geojson"]
            if mode == "/gap" and points[0] != [19.79, 52.]:
                points[0][1] += .05
            self.server.road_requests += 1
            result = {"code":"Ok", "routes":[{"geometry":{"type":"LineString","coordinates":points}}]}
        self.send_response(200)
        self.send_header("Content-Type", "application/json")
        self.end_headers()
        self.wfile.write(b"invalid" if mode == "/broken" else json.dumps(result).encode())

if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--php", default="php")
    args = parser.parse_args()
    with HTTPServer(("127.0.0.1", 0), Fixture) as server:
        server.table_requests = server.road_requests = 0
        Thread(target=server.serve_forever, daemon=True).start()
        try:
            settings = dict(os.environ, LCEP_OSRM_URL=f"http://127.0.0.1:{server.server_port}")
            subprocess.run([args.php, "-r", PHP_TEST], env=settings, cwd=ROOT, check=True, timeout=20)
            assert server.table_requests == 5 and server.road_requests == 5
        finally:
            server.shutdown()
    print("PASS OSRM, asymmetric and missing legs, 80-stop geometry, response limits and failures.")
