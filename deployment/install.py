#!/usr/bin/env python3
"""Run from a trusted, root-owned copy on an approved Ubuntu host only."""
import argparse
import http.client
import os
import platform
import shutil
import subprocess
import sys
import tarfile
from pathlib import Path

from release import COMPONENTS, archive_name, digest, inspect_archive, pin, release_id, require, switch, verify_installed

ROOT = Path("/opt/example-monitor")
INPUT = Path("/etc/example-monitor/releases")
HERE = Path(__file__).resolve().parent
UNITS = HERE.parent / "monitoring/proposed"
TOOLS = {"prometheus": [["promtool", "check", "rules", "infra.rules.yml"],
                        ["promtool", "check", "config", "prometheus.yml"]],
         "blackbox_exporter": [["blackbox_exporter", "--config.file=blackbox.yml", "--config.check"]],
         "alertmanager": [["amtool", "check-config", "alertmanager.yml"]],
         "node_exporter": [["node_exporter", "--version"]]}


def trusted(path):
    for part in (path, *path.parents):
        require(not part.is_symlink() and part.stat().st_uid == 0 and not part.stat().st_mode & 0o022,
                "Inputs and parents must be root-owned and not writable by group or others")


def run(args, cwd=None):
    subprocess.run(args, cwd=cwd, check=True, timeout=90, stdin=subprocess.DEVNULL,
                   stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
                   env={"PATH": "/usr/sbin:/usr/bin:/sbin:/bin", "LANG": "C.UTF-8"})


def account(user):
    import pwd
    import grp
    try:
        record = pwd.getpwnam(user)
    except KeyError:
        run(["useradd", "--system", "--user-group", "--no-create-home", "--home-dir", "/nonexistent",
             "--shell", "/usr/sbin/nologin", user])
        record = pwd.getpwnam(user)
    require(record.pw_uid > 0 and record.pw_gid != 0 and record.pw_shell == "/usr/sbin/nologin"
            and grp.getgrnam(user).gr_gid == record.pw_gid
            and set(os.getgrouplist(user, record.pw_gid)) == {record.pw_gid}, "Unexpected service identity")


def directory(path, group="root", mode=0o755, owner="root"):
    require(not path.is_symlink(), "Unexpected symlink")
    path.mkdir(exist_ok=True)
    shutil.chown(path, owner, group)
    path.chmod(mode)


def stage(name, base, destination, source, selected, inputs):
    user, binaries, configs, _ = COMPONENTS[name]
    account(user)
    for parent in (ROOT, base, base / "releases"):
        if not parent.exists():
            directory(parent)
        trusted(parent)
    require(not destination.exists() and not destination.is_symlink(), "Use a new ID for incomplete staging")
    directory(destination, user, 0o751)
    with tarfile.open(source, "r:gz") as archive:
        members = {entry.name: entry for entry in archive}
        for relative, original in selected.items():
            public = relative.startswith("public/")
            group = "root" if public else user
            out = destination / relative
            parent = destination
            for segment in Path(relative).parts[:-1]:
                parent /= segment
                if not parent.exists():
                    directory(parent, group, 0o755 if public else 0o750)
            with archive.extractfile(members[original]) as reader, out.open("xb") as writer:
                shutil.copyfileobj(reader, writer)
            shutil.chown(out, "root", group)
            out.chmod(0o750 if relative in binaries else (0o644 if public else 0o640))
    for config in configs:
        out = destination / config
        shutil.copyfile(inputs / config, out)
        shutil.chown(out, "root", user)
        out.chmod(0o640)
    if name == "laravel":
        storage = Path("/var/lib/example-app")
        if not storage.exists():
            directory(storage, user, 0o750)
        trusted(storage)
        # Writable data only. Do not let the service replace top-level storage paths.
        for folder in ("app", "logs", "framework", "framework/cache", "framework/cache/data",
                       "framework/sessions", "framework/views"):
            writable = folder not in ("framework", "framework/cache")
            directory(storage / folder, user, 0o750, user if writable else "root")
        (destination / "storage").symlink_to(storage, target_is_directory=True)
    else:
        shutil.copyfile(UNITS / (name + ".service"), destination / ("example-" + name + ".service"))
        (destination / ("example-" + name + ".service")).chmod(0o644)


def validate(name, destination):
    user = COMPONENTS[name][0]
    commands = TOOLS.get(name, [])
    if name == "laravel":
        # Script is provided on stdin so the service account needs no access to the installer.
        subprocess.run(["runuser", "-u", user, "--", "/usr/bin/php"], cwd=destination,
                       input=(HERE / "validate-app.php").read_bytes(), check=True, timeout=60,
                       stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
                       env={"PATH": "/usr/bin:/bin", "LANG": "C.UTF-8"})
    for binary, *args in commands:
        run(["runuser", "-u", user, "--", str(destination / binary), *args], destination)


def health(name):
    port = COMPONENTS[name][3]
    require(port, "Use the TLS /up and login checks for Laravel")
    run(["systemctl", "is-active", "--quiet", "example-" + name + ".service"])
    path = "/-/ready" if name in ("prometheus", "alertmanager") else "/metrics"
    connection = http.client.HTTPConnection("127.0.0.1", port, timeout=5)
    try:
        connection.request("GET", path)
        require(connection.getresponse().status == 200, "Local readiness failed")
    finally:
        connection.close()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("component", choices=COMPONENTS)
    parser.add_argument("action", choices=["preflight", "stage", "select", "rollback", "health"], nargs="?", default="preflight")
    parser.add_argument("--release")
    args = parser.parse_args()
    name = args.component
    require(sys.platform == "linux" and platform.machine() == "x86_64", "Ubuntu amd64 required")
    osinfo = platform.freedesktop_os_release()
    require(osinfo["ID"] == "ubuntu" and osinfo["VERSION_ID"] in ("22.04", "24.04"), "Unsupported OS")
    require(Path("/run/systemd/system").is_dir(), "systemd required")
    if args.action == "health":
        health(name)
        print("Local readiness passed")
        return
    require(os.geteuid() == 0, "Root required for protected release inputs")
    os.umask(0o077)
    identifier = release_id(args.release or "")
    inputs = INPUT / identifier
    base = ROOT / name
    destination = base / "releases" / identifier
    lock = inputs / "release.lock.json"
    trusted(lock)
    version, checksum = pin(lock, name)
    source = inputs / archive_name(name, version)
    trusted(source)
    files = list(COMPONENTS[name][2])
    unit = UNITS / (name + ".service")
    for filename in files:
        trusted(inputs / filename)
        require((inputs / filename).stat().st_mode & 0o077 == 0, "Private inputs must be root-only")
    if name != "laravel":
        trusted(unit)
    else:
        trusted(HERE / "validate-app.php")
        require(Path("/usr/bin/php").is_file(), "PHP CLI required")
    selected = inspect_archive(source, name, version, checksum)
    marker = destination / ".verified"
    if args.action == "preflight":
        print(f"Verified {name} {version}, {len(selected)} files. No changes made.")
        return
    if ROOT.exists():
        trusted(ROOT)
    if base.exists():
        trusted(base)
    if (base / "releases").exists():
        trusted(base / "releases")
    fresh = args.action == "stage" and not marker.exists()
    if fresh:
        stage(name, base, destination, source, selected, inputs)
    else:
        trusted(marker)
        require(marker.read_text(encoding="ascii") == checksum, "Release ID reused with different artifact")
    verify_installed(source, selected, destination)
    for filename in files:
        require(digest(inputs / filename) == digest(destination / filename), "Configuration changed. Use a new ID.")
    if name != "laravel":
        require(digest(unit) == digest(destination / ("example-" + name + ".service")), "Unit changed. Review release bundle.")
    validate(name, destination)
    if fresh:
        marker.write_text(checksum, encoding="ascii")
    if args.action in ("select", "rollback"):
        print(switch(base, identifier))
        print("Pointer selected. Review unit, reload and check health separately.")
    else:
        print("Release staged and validated. No service started.")


if __name__ == "__main__":
    try:
        main()
    except (OSError, KeyError, TypeError, ValueError, tarfile.TarError, subprocess.SubprocessError,
            http.client.HTTPException) as error:
        # Never echo config contents, tool diagnostics, or secret-bearing arguments.
        print("Deployment check failed:", str(error) if type(error) is ValueError else type(error).__name__,
              file=sys.stderr)
        sys.exit(1)
