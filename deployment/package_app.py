#!/usr/bin/env python3
"""Package an already-built, reviewed Linux CI workspace. No network or build commands."""
import argparse
import tarfile
from pathlib import Path

from release import APP_FILES, APP_ROOTS, archive_name, digest, inspect_archive, release_id, require


def package(workspace, output, commit):
    import re
    require(re.fullmatch("[0-9a-f]{40}", commit), "Full commit required")
    require(not (workspace / ".env").exists(), "Build in a clean CI checkout without .env")
    require(not (workspace / "public/hot").exists(), "Development server marker present")
    require(not (workspace / "public/storage").exists(), "Do not include shared storage")
    names = sorted((APP_ROOTS - {"database"}) | APP_FILES | {"database/migrations"})
    target = output / archive_name("laravel", commit)
    with tarfile.open(target, "x:gz", dereference=True) as archive:
        for name in names:
            root = workspace / name
            require(not root.is_symlink(), "Unexpected link")
            if not root.exists() and name == "lang":
                continue
            for path in sorted(root.rglob("*")) if root.is_dir() else [root]:
                require(not path.is_symlink(), "Unexpected link")
                if path.is_dir() or path.name in {".gitignore", ".htaccess"}:
                    continue
                require(path.is_file(), "Regular files required")
                archive.add(path, path.relative_to(workspace).as_posix(), recursive=False)
    checksum = digest(target)
    inspect_archive(target, "laravel", commit, checksum)
    return checksum


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("workspace", type=Path)
    parser.add_argument("output", type=Path)
    parser.add_argument("commit")
    args = parser.parse_args()
    print(package(args.workspace, args.output, release_id(args.commit)))
