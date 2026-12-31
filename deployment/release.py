"""Offline release checks shared by the Ubuntu installers and local tests."""
import hashlib
import json
import re
import tarfile
from pathlib import PurePosixPath

# Service account, required executable names, configuration files, HTTP port.
COMPONENTS = {
    "prometheus": ("example-prometheus", ("prometheus", "promtool"), ("prometheus.yml", "infra.rules.yml"), 9090),
    "node_exporter": ("example-node", ("node_exporter",), (), 9100),
    "blackbox_exporter": ("example-blackbox", ("blackbox_exporter",), ("blackbox.yml",), 9115),
    "alertmanager": ("example-alertmanager", ("alertmanager", "amtool"), ("alertmanager.yml",), 9093),
    "laravel": ("example-app", (), (".env",), None),
}
APP_ROOTS = {"app", "bootstrap", "config", "resources", "routes", "public", "vendor", "lang", "database"}
APP_FILES = {"artisan", "composer.json", "composer.lock", "package-lock.json"}
REQUIRED = APP_FILES | {"vendor/autoload.php", "public/index.php", "public/build/manifest.json",
                         "bootstrap/app.php", "bootstrap/cache/packages.php", "bootstrap/cache/services.php"}


def require(condition, message):
    if not condition:
        raise ValueError(message)


def digest(path):
    with path.open("rb") as stream:
        return stream_digest(stream)


def stream_digest(stream):
    value = hashlib.sha256()
    for chunk in iter(lambda: stream.read(1024 * 1024), b""):
        value.update(chunk)
    return value.hexdigest()


def pin(lock, name):
    item = json.loads(lock.read_text(encoding="utf-8"))[name]
    version, checksum = item["version"], item["sha256"]
    pattern = r"[0-9a-f]{40}" if name == "laravel" else r"[0-9]+\.[0-9]+\.[0-9]+"
    require(re.fullmatch(pattern, version), "Exact version or full commit required")
    require(re.fullmatch(r"[0-9a-f]{64}", checksum) and len(set(checksum)) > 1, "Invalid checksum pin")
    return version, checksum


def archive_name(name, version):
    suffix = "" if name == "laravel" else ".linux-amd64"
    return f"{name}-{version}{suffix}.tar.gz"


def app_path(path):
    parts = path.parts
    require(parts[0] in APP_ROOTS or str(path) in APP_FILES, "Unexpected Laravel package root")
    require(not any(p.startswith(".env") or p in {".git", "node_modules"} for p in parts),
            "Private or development file in release")
    require(not str(path).endswith((".sqlite", ".sqlite3", ".log", ".pem", ".key")), "Private file in release")
    if parts[0] == "database":
        require(parts[1:2] == ("migrations",), "Only migrations allowed in database directory")
    if parts[:2] == ("bootstrap", "cache"):
        require(str(path) in REQUIRED, "Unexpected cached configuration")
    if parts[0] == "public":
        require(str(path) in {"public/index.php", "public/robots.txt", "public/favicon.ico"}
                or parts[1:2] == ("build",), "Unexpected public file")


def inspect_archive(source, name, version, checksum):
    require(digest(source) == checksum, "SHA-256 mismatch")
    prefix = archive_name(name, version).removesuffix(".tar.gz")
    binaries = COMPONENTS[name][1]
    selected = {}
    total = 0
    with tarfile.open(source, "r:gz") as archive:
        for number, member in enumerate(archive):
            path = PurePosixPath(member.name)
            require(number < 100000 and path.parts and not path.is_absolute() and ".." not in path.parts
                    and "\\" not in member.name, "Unsafe archive path or entry count")
            require(member.isdir() or member.isreg(), "Links and special files are forbidden")
            if member.isdir():
                continue
            total += member.size
            require(0 <= member.size and total <= 2 * 1024**3, "Unpacked size exceeds limit")
            if name == "laravel":
                app_path(path)
                target = str(path)
            else:
                if path.parts not in [(prefix, binary) for binary in binaries]:
                    continue
                target = path.name
            require(target not in selected, "Duplicate archive entry")
            selected[target] = member.name
    require(set(binaries or REQUIRED) <= selected.keys(), "Missing release files")
    return selected


def release_id(value):
    require(re.fullmatch(r"[a-zA-Z0-9][a-zA-Z0-9_-]{0,63}", value), "Invalid release identifier")
    return value


def verify_installed(source, selected, destination):
    with tarfile.open(source, "r:gz") as archive:
        members = {member.name: member for member in archive}
        for relative, original in selected.items():
            path = destination / relative
            require(path.is_file() and not path.is_symlink() and path.resolve().is_relative_to(destination),
                    "Missing or redirected release file")
            with archive.extractfile(members[original]) as stream:
                require(stream_digest(stream) == digest(path), "Staged file differs from pinned archive")


def switch(base, identifier):
    """Only switch a managed symlink. Never start services or remove releases."""
    selected = base / "releases" / release_id(identifier)
    require(selected.is_dir() and not selected.is_symlink() and (selected / ".verified").is_file(),
            "Release not staged")
    current = base / "current"
    require(not current.exists() or current.is_symlink(), "Unmanaged current path")
    if current.is_symlink():
        old = current.resolve(strict=True)
        require(old.parent == selected.parent and (old / ".verified").is_file(), "Unmanaged release")
        if old == selected:
            return "Already selected"
        previous = old.name
    else:
        previous = "none"
    pending = base / ".next"
    pending.symlink_to(selected, target_is_directory=True)
    pending.replace(current)
    return "Previous release: " + previous
