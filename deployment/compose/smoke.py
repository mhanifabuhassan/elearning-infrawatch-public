"""Local HTTP test only. Uses a unique SQLite file and loopback PHP process."""
import argparse
import base64
import http.cookiejar
import os
from pathlib import Path
import re
import secrets
import socket
import subprocess
import tempfile
import time
import urllib.parse
import urllib.request
from contextlib import contextmanager

PROJECT = Path(__file__).resolve().parents[2]
ROOT = PROJECT


def check(value, stage):
    if not value:
        raise RuntimeError(stage)


@contextmanager
def serve(port, env):
    with subprocess.Popen(["php", "-S", f"127.0.0.1:{port}",
                           "../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"],
                          cwd=ROOT / "public", env=env, stdout=subprocess.DEVNULL,
                          stderr=subprocess.DEVNULL) as server:
        try:
            for _ in range(60):
                time.sleep(.1)
                check(server.poll() is None, "PHP server exited")
                with socket.socket() as sock:
                    if sock.connect_ex(("127.0.0.1", port)) == 0:
                        break
            else:
                raise RuntimeError("startup timed out")
            yield
        finally:
            server.terminate()


class LocalOnly(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        check(urllib.parse.urlsplit(newurl).netloc == req.host, "unexpected redirect")
        return super().redirect_request(req, fp, code, msg, headers, newurl)


def run(directory):
    for subdir in ("framework/views", "framework/sessions", "framework/cache/data", "logs"):
        (directory / subdir).mkdir(parents=True)
    db = directory / "test.sqlite"
    db.touch(exist_ok=False)
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    url = f"http://127.0.0.1:{port}"
    env = dict(os.environ, APP_ENV="local", APP_DEBUG="false", APP_URL=url,
               APP_CONFIG_CACHE=str(directory / "config.php"), LARAVEL_STORAGE_PATH=str(directory),
               VIEW_COMPILED_PATH=str(directory / "framework/views"),
               MOCK_SEEDER=str(PROJECT / "database/seeders/MockInventorySeeder.php"),
               APP_KEY="base64:" + base64.b64encode(secrets.token_bytes(32)).decode(),
               DB_CONNECTION="sqlite", DB_DATABASE=str(db), DB_URL="",
               SESSION_DRIVER="database", SESSION_SECURE_COOKIE="false",
               CACHE_STORE="database", METRICS_MODE="mock", LOG_CHANNEL="stderr")
    env.pop("PHP_CLI_SERVER_WORKERS", None)
    password = secrets.token_hex(24)
    fixture = r"""
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.url')
    || config('database.connections.sqlite.database') !== getenv('DB_DATABASE')
    || config('monitoring.mode') !== 'mock') exit(1);
if (Illuminate\Support\Facades\Artisan::call('migrate') !== 0) exit(2);
require_once getenv('MOCK_SEEDER');
(new Database\Seeders\MockInventorySeeder)->run();
App\Models\User::forceCreate(['name'=>'Smoke','email'=>'pilot@example.test',
    'password'=>stream_get_contents(STDIN),'is_admin'=>true]);
"""
    result = subprocess.run(["php", "-r", fixture], input=password.encode(), env=env,
                            cwd=ROOT, capture_output=True)
    check(result.returncode == 0, "fixture setup failed")
    env.update(APP_ENV="production")
    client = urllib.request.build_opener(urllib.request.ProxyHandler({}), LocalOnly(),
                                         urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

    def request(path, data=None, expected=None):
        body = urllib.parse.urlencode(data).encode() if data else None
        with client.open(url + path, body, timeout=10) as response:
            check(response.url == url + (expected or path), "redirect at " + path)
            return response.read().decode()

    def token(page):
        return re.search(r'name="_token" value="([^"]+)"', page)[1]

    with serve(port, env):
        request("/up")
        login = request("/", expected="/login")
        page = request("/login", dict(_token=token(login), email="pilot@example.test",
                                     password=password), "/")
        check("Mock data" in page and "Learning portal" in page, "mock dashboard")
        assets = set(re.findall(r'/build/assets/[\w.-]+', page))
        check(len(assets) >= 2 and all(request(p) for p in assets), "assets")
        detail = re.search(r'/servers/[0-9a-f-]{36}', page)[0]
        for path in ["/servers", detail, "/websites", "/alerts"]:
            check("Mock data" in request(path), path)
    with serve(port, env):
        page = request("/")
        check("Learning portal" in page, "inventory persistence")
        request("/logout", dict(_token=token(page)), "/login")
        request("/", expected="/login")
    print("PASS HTTP health, CSRF login, mock dashboard, assets, inventory, detail, websites, alerts, PHP restart, session persistence and logout")


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--candidate", type=Path, help="Clean unpacked release without .env")
    args = parser.parse_args()
    if args.candidate:
        ROOT = args.candidate.resolve(strict=True)
        check(not (ROOT / ".env").exists() and not (ROOT / "vendor/phpunit").exists(),
              "candidate contains environment or dev dependencies")
    with tempfile.TemporaryDirectory(dir=PROJECT / "node_modules") as temp:
        run(Path(temp))
