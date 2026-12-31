"""Local-only tests. Use generated archives, no system paths or running services."""
import io
import json
import os
import tarfile
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

import install
from package_app import package
from release import (COMPONENTS, REQUIRED, archive_name, digest, inspect_archive, pin,
                     release_id, switch, verify_installed)


class ReleaseTests(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.base = Path(temp.name).resolve()
        self.version = "1.2.3"
        self.prefix = "node_exporter-1.2.3.linux-amd64"

    def archive(self, entries):
        path = self.base / "test.tar.gz"
        with tarfile.open(path, "w:gz") as archive:
            for name, kind in entries:
                member = tarfile.TarInfo(name)
                member.type = kind
                member.size = 1
                archive.addfile(member, io.BytesIO(b"x"))
        return path

    def test_all_monitoring_packages_and_tools(self):
        for name, (_, binaries, _, port) in COMPONENTS.items():
            if not port:
                continue
            prefix = archive_name(name, self.version).removesuffix(".tar.gz")
            path = self.archive([(prefix+"/"+binary, tarfile.REGTYPE) for binary in binaries])
            selected = inspect_archive(path, name, self.version, digest(path))
            self.assertEqual(set(binaries), set(selected))
            with self.assertRaises(ValueError):
                inspect_archive(path, name, self.version, "a"*64)

    def test_traversal_duplicate_missing_tools_and_links_rejected(self):
        valid = (self.prefix+"/node_exporter", tarfile.REGTYPE)
        for extra in [("../escape", tarfile.REGTYPE), ("/escape", tarfile.REGTYPE),
                      ("link", tarfile.SYMTYPE), ("link", tarfile.LNKTYPE), valid]:
            source = self.archive([valid, extra])
            with self.assertRaises(ValueError):
                inspect_archive(source, "node_exporter", self.version, digest(source))
        with self.assertRaises(ValueError):
            inspect_archive(self.archive([valid]), "prometheus", self.version, digest(self.base/"test.tar.gz"))

    def test_staged_binary_drift_blocks_selection(self):
        path = self.archive([(self.prefix+"/node_exporter", tarfile.REGTYPE)])
        selected = inspect_archive(path, "node_exporter", self.version, digest(path))
        binary = self.base/"node_exporter"
        binary.write_bytes(b"x")
        verify_installed(path, selected, self.base)
        binary.write_bytes(b"changed")
        with self.assertRaises(ValueError):
            verify_installed(path, selected, self.base)

    def test_fail_closed_pins(self):
        for name in COMPONENTS:
            with self.assertRaises(ValueError):
                pin(install.HERE/"release.lock.example.json", name)
        for invalid in ["", "..", "../test", "/tmp", "x;y", "a"*65]:
            with self.assertRaises(ValueError):
                release_id(invalid)

    def test_preflight_does_not_write_or_call_services(self):
        folder = self.base/"pilot"
        folder.mkdir()
        source = self.archive([(self.prefix+"/node_exporter", tarfile.REGTYPE)])
        source.rename(folder/archive_name("node_exporter", self.version))
        lock = {"node_exporter": {"version": self.version, "sha256": digest(next(folder.iterdir()))}}
        (folder/"release.lock.json").write_text(json.dumps(lock))
        before = {x.name:digest(x) for x in folder.iterdir()}
        with (patch.object(install, "INPUT", self.base), patch.object(install, "ROOT", self.base/"opt"),
              patch.object(install.sys, "argv", ["install.py", "node_exporter", "--release", "pilot"]),
              patch.object(install.sys, "platform", "linux"), patch.object(install.platform, "machine", return_value="x86_64"),
              patch.object(install.platform, "freedesktop_os_release", return_value={"ID":"ubuntu","VERSION_ID":"24.04"}),
              patch.object(os, "geteuid", create=True, return_value=0), patch.object(os, "umask"),
              patch.object(install, "trusted"), patch.object(Path, "is_dir", return_value=True),
              patch.object(install, "run") as run, patch.object(install, "stage") as stage):
            install.main()
            run.assert_not_called()
            stage.assert_not_called()
        self.assertEqual(before, {x.name:digest(x) for x in folder.iterdir()})
        self.assertFalse((self.base/"opt").exists())

    def test_package_excludes_runtime_state_and_rejects_env(self):
        app = self.base/"app"
        expected = REQUIRED | {"database/migrations/m.php", "app/Models/User.php", "routes/web.php",
                               "config/app.php", "resources/views/login.blade.php"}
        for name in expected | {"storage/logs/private.log", "database/database.sqlite"}:
            path = app/name
            path.parent.mkdir(exist_ok=True, parents=True)
            path.write_text("fixture")
        commit = "a"*40
        checksum = package(app, self.base, commit)
        selected = inspect_archive(self.base/archive_name("laravel",commit), "laravel", commit, checksum)
        self.assertEqual(set(selected), expected)
        (app/".env").touch()
        with self.assertRaises(ValueError):
            package(app, self.base, "b"*40)

    def test_unverified_or_unmanaged_selection_is_rejected(self):
        target = self.base/"releases"/"pilot"
        target.mkdir(parents=True)
        with self.assertRaises(ValueError):
            switch(self.base, "pilot")
        (target/".verified").touch()
        (self.base/"current").mkdir()
        with self.assertRaises(ValueError):
            switch(self.base, "pilot")

    def test_selection_logic_with_virtual_links(self):
        links = {}
        for name in ("first", "second"):
            folder = self.base/"releases"/name
            folder.mkdir(parents=True)
            (folder/".verified").touch()

        def replace(src, dst):
            links[dst] = links.pop(src)

        with (patch.object(Path, "is_symlink", lambda path: path in links),
              patch.object(Path, "resolve", lambda path, strict: links[path]),
              patch.object(Path, "symlink_to", lambda path, target, **kw: links.update({path:target})),
              patch.object(Path, "replace", replace)):
            self.assertEqual(switch(self.base, "first"), "Previous release: none")
            self.assertEqual(switch(self.base, "first"), "Already selected")
            self.assertEqual(switch(self.base, "second"), "Previous release: first")
            self.assertEqual(switch(self.base, "first"), "Previous release: second")
            self.assertEqual(links, {self.base/"current":self.base/"releases"/"first"})

    def test_repeat_selection_and_rollback(self):
        for name in ("first","second"):
            path = self.base/"releases"/name
            path.mkdir(parents=True)
            (path/".verified").touch()
        try:
            switch(self.base,"first")
        except OSError as exc:
            if getattr(exc, "winerror", None) == 1314:
                self.skipTest("Windows symlink permission unavailable")
            raise
        self.assertEqual(switch(self.base,"first"), "Already selected")
        self.assertEqual(switch(self.base,"second"), "Previous release: first")
        self.assertEqual(switch(self.base,"first"), "Previous release: second")
        self.assertEqual((self.base/"current").resolve(), self.base/"releases"/"first")

    def test_unit_contract(self):
        for name, (user, _, _, port) in COMPONENTS.items():
            if not port:
                continue
            text = (install.UNITS/(name+".service")).read_text()
            for value in ["User="+user, "Group="+user, "NoNewPrivileges=yes", "ProtectSystem=strict",
                          "CapabilityBoundingSet=", "--web.listen-address=127.0.0.1:"+str(port)]:
                self.assertIn(value, text)
            self.assertNotIn("0.0.0.0:",text)
        self.assertIn("--cluster.listen-address=", (install.UNITS/"alertmanager.service").read_text())


if __name__ == "__main__":
    unittest.main()
