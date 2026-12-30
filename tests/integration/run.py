#!/usr/bin/env python3
"""Install the plugin ZIP and exercise it in a disposable local LimeSurvey + MariaDB."""
import argparse
import base64
import contextlib
import hashlib
import http.server
import json
import os
from pathlib import Path
import secrets
import shutil
import socket
import subprocess
import tarfile
import tempfile
import threading
import time
import urllib.request
import urllib.parse
import zipfile

ROOT = Path(__file__).resolve().parents[2]
ARCHIVES = {
    "b37650df05f22d12457dc69f05dca672b541cafed1653fc11aaec88fa09d46af": "6.17.19",  # official ZIP
    "2f33d1d3f7a2ca2a0910ae7abd017838850949d7f0606c89ee885adfa6797c31": "6.17.19",
    "cf2df8f0269bfdf9aab10ee4da83b7e259ca3dc854da89ba570669f3c0d9985f": "7.11.0",
    "7f256fcc37f35a406688257d2ac6a370f94c4494a00706f54a504efcfea1f261": "7.16.0",
}

@contextlib.contextmanager
def running(command, log, **kwargs):
    with log.open("w") as out:
        proc = subprocess.Popen(command, stdout=out, stderr=out, **kwargs)
        try:
            yield proc
        finally:
            if proc.poll() is None:
                proc.terminate()
                proc.wait(timeout=30)


@contextlib.contextmanager
def road_fixture():
    """A loopback OSRM API with directed costs and a vertex between every pair of stops."""
    class Osrm(http.server.BaseHTTPRequestHandler):
        def log_message(self, *args):
            pass

        def reply(self, data, status=200):
            body = json.dumps(data).encode()
            self.send_response(status)
            self.send_header("Content-Type", "application/json")
            self.send_header("Content-Length", str(len(body)))
            self.end_headers()
            self.wfile.write(body)

        def do_POST(self):
            if self.path not in ("/test/fail", "/test/recover"):
                return self.reply({}, 404)
            self.server.fail_requests = self.path.endswith("/fail")
            self.reply({"ok": True})

        def do_GET(self):
            path = urllib.parse.unquote(urllib.parse.urlsplit(self.path).path)
            if path == "/test/calls":
                return self.reply(self.server.calls)
            if self.server.fail_requests:
                return self.reply({"code": "Unavailable"}, 503)
            prefix, profile, vehicle, points_text = path.strip("/").split("/")
            assert (profile, vehicle) == ("v1", "driving")
            points = [list(map(float, coord.split(","))) for coord in points_text.split(";")]
            self.server.calls.append(prefix)
            if prefix == "table":
                # Distinct westbound and eastbound times. All points in this fixture share the same latitude.
                minutes = [[0 if a == b else round(abs(a[0] - b[0]) * 100) + (1 if a[0] < b[0] else 2)
                            for b in points] for a in points]
                self.reply({"code": "Ok", "durations": [[v * 60 for v in row] for row in minutes],
                            "distances": [[v * 1000 for v in row] for row in minutes]})
            elif prefix == "route":
                vertices = [points[0]]
                for a, b in zip(points, points[1:]):
                    vertices.extend([[(a[0]+b[0])/2, (a[1]+b[1])/2 + 0.001], b])
                self.reply({"code": "Ok", "routes": [{"geometry": {"type":"LineString", "coordinates": vertices}}]})
            else:
                self.reply({}, 404)

    with http.server.ThreadingHTTPServer(("127.0.0.1", 0), Osrm) as server:
        server.calls, server.fail_requests = [], False
        thread = threading.Thread(target=server.serve_forever, daemon=True)
        thread.start()
        try:
            yield "http://127.0.0.1:" + str(server.server_port)
        finally:
            server.shutdown()
            thread.join()

def retry(test, process):
    for _ in range(120):
        if process.poll() is not None:
            raise RuntimeError("Isolated server exited")
        try:
            if test():
                return
        except OSError:
            pass
        time.sleep(.25)
    raise RuntimeError("Timed out starting isolated server")

def rpc(base, method, params):
    data = json.dumps({"id": 1, "method": method, "params": params}).encode()
    req = urllib.request.Request(base + "/index.php/admin/remotecontrol", data, {"Content-Type": "application/json"})
    with urllib.request.urlopen(req, timeout=60) as response:
        answer = json.load(response)
    if answer.get("error"):
        raise RuntimeError(f"RPC {method}: {answer['error']}")
    return answer["result"]

def exercise(base, env, version, tree, php):
    key = rpc(base, "get_session_key", [env["LCEP_TEST_USER"], env["LCEP_TEST_PASSWORD"]])
    sids = []
    for wave in [1, 2]:
        form = ROOT / f"LimeControlElectionPolls/examples/fala-{wave}.lss"
        xml = form.read_text()
        codes = ['P2204', 'P2205']
        if env.get('LCEP_TEST_GEO_LEVEL') == 'gmina':
            # Alternative native interview fixture with LimeSurvey's five-character answer-code limit.
            for old, new in [('P2204','A01'), ('P2205','A02'), ('Powiat gdański','G:220404 · gm. Pruszcz Gdański'),
                             ('Powiat kartuski','G:220503 · gm. Przodkowo'), ('W którym powiecie','W której gminie')]:
                assert old in xml
                xml = xml.replace(old, new)
            codes = ['A01', 'A02']
        sid = rpc(base, "import_survey", [key, base64.b64encode(xml.encode()).decode(), "lss"])
        assert isinstance(sid, int), sid
        assert rpc(base, "activate_survey", [key, sid]).get("status") == "OK"
        questions = rpc(base, "list_questions", [key, sid])
        fields = {q['title']: f"Q{q['qid']}" if version.startswith("7") else f"{sid}X{q['gid']}X{q['qid']}" for q in questions}
        # Synthetic only. The last A in the first county of wave 1 is submitted in the browser.
        counts = [(4, 20), (15, 10)] if wave == 1 else [(20, 5), (10, 15)]
        for area, (a, b) in zip(codes, counts):
            for answer, count in {'A': a, 'B': b, 'DK': 5, 'REF': 5, 'NOST': 5}.items():
                for _ in range(count):
                    added = rpc(base, "add_response", [key, sid, {fields['VOTE']: answer, fields['AREA']: area,
                                                      "submitdate": "1980-01-01 00:00:00"}])
                    assert str(added).isdigit() and int(added) > 0, added
        sids.append(sid)
    rpc(base, "release_session_key", [key])
    fixture = subprocess.run([php, "application/commands/console.php", "electionroles", *map(str, sids)],
                             cwd=tree, env=env, check=True, stdout=subprocess.PIPE, text=True)
    committee_uid, = [line.split("=", 1)[1] for line in fixture.stdout.splitlines() if line.startswith("LCEP_TEST_COMMITTEE_UID=")]
    assert committee_uid.isdigit() and int(committee_uid) > 0
    env["LCEP_TEST_COMMITTEE_UID"] = committee_uid
    catalog = tree / "tmp/english-interface.json"
    with catalog.open("w") as out:
        subprocess.run([php, "-r", "echo json_encode(require $argv[1]);", str(ROOT / "LimeControlElectionPolls/lang/en.php")],
                       check=True, stdout=out)
    env["LCEP_ENGLISH_CATALOG"] = str(catalog)
    subprocess.run(["node", str(ROOT / "tests/integration/browser.cjs"), base, *map(str, sids)], env=env, check=True)

def exercise_campaign(base, env, tree, php, mode):
    fixture = subprocess.run([php, "application/commands/console.php", "electionroles", "campaigns"],
                             cwd=tree, env=env, check=True, stdout=subprocess.PIPE, text=True)
    identities = {}
    for key in ["LCEP_CAMPAIGN_MEMBER", "LCEP_FIELD_RECIPIENT"]:
        uid, = [line.split("=", 1)[1] for line in fixture.stdout.splitlines() if line.startswith(key + "=")]
        assert uid.isdigit() and int(uid) > 0
        identities[key] = uid
    if mode == "fresh":
        assert "LCEP_TEST_SURVEYS=0" in fixture.stdout.splitlines()
    subprocess.run(["node", str(ROOT / "tests/integration/campaigns.cjs"), base, mode],
                   env=dict(env, **identities), check=True)

def run(archive, php, work):
    with archive.open("rb") as source_archive:
        version = ARCHIVES[hashlib.file_digest(source_archive, "sha256").hexdigest()]
    source = work / "src"
    source.mkdir()
    if zipfile.is_zipfile(archive):
        with zipfile.ZipFile(archive) as f:
            f.extractall(source)
    else:
        with tarfile.open(archive) as f:
            f.extractall(source, filter="data")
    tree, = source.iterdir()
    for sub in ["tmp/runtime", "tmp/assets", "tmp/upload", "upload/plugins", "upload/surveys"]:
        (tree / sub).mkdir(exist_ok=True, parents=True)
    db = work / "db"
    sock = str(work / "db.sock")
    db_tmp = work / "db-tmp"
    db_tmp.mkdir()
    tmp_arg = "--tmpdir=" + str(db_tmp)
    db_commit_options = ["--innodb-flush-log-at-trx-commit=2"] if os.environ.get("LCEP_TEST_RELAXED_FSYNC") == "1" else []
    with (work / "db-install.log").open("w") as out:
        subprocess.run(["mariadb-install-db", "--no-defaults", "--datadir=" + str(db), tmp_arg, *db_commit_options, "--auth-root-authentication-method=normal"],
                       stdout=out, stderr=out, check=True)
    cli = ["mariadb", "--no-defaults", "--user=root", "--socket=" + sock]
    db_server = ["mariadbd", "--no-defaults", "--datadir=" + str(db), tmp_arg, *db_commit_options, "--socket=" + sock,
                 "--pid-file=" + str(work / "db.pid"), "--skip-networking"]
    with running(db_server, work / "db.log") as dbproc, road_fixture() as road:
        retry(lambda: subprocess.run(cli + ["-e", "SELECT 1"], capture_output=True).returncode == 0, dbproc)
        subprocess.run(cli + ["-e", "CREATE DATABASE election_test CHARACTER SET utf8mb4"], check=True)
        cfg = tree / "application/config"
        shutil.copyfile(ROOT / "tests/integration/config.php", cfg / "config.php")
        (cfg / "security.php").write_text("<?php return ['encryptionnonce'=>'" + secrets.token_hex(24)
                                         + "','encryptionsecretboxkey'=>'" + secrets.token_hex(32) + "'];")
        env = dict(os.environ, LCEP_OSRM_URL=road, LCEP_DSN="mysql:unix_socket=" + sock + ";dbname=election_test",
                   YII_CONSOLE_COMMANDS=str(ROOT / "tests/integration"), LCEP_READER_PASSWORD=secrets.token_urlsafe(20),
                   LCEP_TEST_USER="testadmin", LCEP_TEST_PASSWORD=secrets.token_urlsafe(20))
        subprocess.run([php, "-d", "memory_limit=768M", "application/commands/console.php", "install",
                        env["LCEP_TEST_USER"], env["LCEP_TEST_PASSWORD"], "Synthetic Admin", "test@example.invalid", "verbose"],
                       cwd=tree, env=env, stdout=subprocess.DEVNULL, check=True)
        with socket.socket() as test_socket:
            test_socket.bind(("127.0.0.1", 0))
            port = test_socket.getsockname()[1]
        host = "127.0.0.1:" + str(port)
        base = "http://" + host
        with running([php, "-d", "memory_limit=768M", "-d", "upload_max_filesize=64M", "-d", "post_max_size=66M",
                      "-d", "opcache.revalidate_freq=0", "-d", "opcache.file_update_protection=0",
                      "-S", host, "-t", str(tree)], work / "php.log", env=env, cwd=tree) as webproc:
            retry(lambda: urllib.request.urlopen(base + "/index.php/admin", timeout=8).close() is None, webproc)
            if env.get("LCEP_TEST_UPGRADE_FROM"):
                exercise(base, env, version, tree, php)
                exercise_campaign(base, env, tree, php, "upgraded")
            else:
                exercise_campaign(base, env, tree, php, "fresh")
                exercise(base, dict(env, LCEP_ALREADY_INSTALLED="1"), version, tree, php)
    upgrade_from = os.environ.get("LCEP_TEST_UPGRADE_FROM")
    installation = f"native ZIP upgrade from {upgrade_from}" if upgrade_from else "native ZIP installation"
    level = os.environ.get('LCEP_TEST_GEO_LEVEL', 'powiat')
    print(f"PASS {version}: {installation}, two waves, territorial committee report ({level}), calendar, local and common budgets, report-only permission, election archives and exit polls.")

if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("archive", type=Path)
    parser.add_argument("--php", default="php")
    args = parser.parse_args()
    scratch = os.environ.get("LCEP_TEST_TMPDIR") or os.environ.get("TMPDIR") or "/tmp"
    with tempfile.TemporaryDirectory(prefix="lcep-", dir=scratch) as path:
        try:
            run(args.archive, args.php, Path(path))
        except Exception:
            for name in (["php.log"] if (Path(path) / "php.log").exists() else ["db.log", "db-install.log"]):
                log = Path(path) / name
                if log.exists():
                    print(name, log.read_text(errors="replace")[-1500:])
            raise
