"""E-102 negative controls: no general empty-campaign exemption."""
import importlib.util
import json
from pathlib import Path
import subprocess
import tempfile
import unittest

spec = importlib.util.spec_from_file_location("applicability", Path(__file__).with_name("mutation-applicability.py"))
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


class ApplicabilityTest(unittest.TestCase):
    def setUp(self):
        self.work = tempfile.TemporaryDirectory()
        self.addCleanup(self.work.cleanup)
        self.root = Path(self.work.name)
        self.git("init", "-q")
        self.git("config", "user.name", "Fixture")
        self.git("config", "user.email", "fixture@example.invalid")
        self.manifest = {
            "name": "kariricode/contract", "type": "library", "require": {"php": "^8.4"},
            "autoload": {"psr-4": {"KaririCode\\Contract\\": "src/"}},
            "extra": {"branch-alias": {"dev-main": "3.x-dev"}},
        }
        self.root.joinpath("src").mkdir()
        self.root.joinpath("src/Example.php").write_text("<?php declare(strict_types=1); namespace KaririCode\\Contract; interface Example {}\n")
        self.save_manifest()
        self.commit()

    def git(self, *args):
        return subprocess.check_output(["git", *args], cwd=self.root)

    def save_manifest(self):
        self.root.joinpath("composer.json").write_text(json.dumps(self.manifest))

    def commit(self):
        self.git("add", ".")
        self.git("commit", "-qm", "fixture")
        self.revision = self.git("rev-parse", "HEAD").decode().strip()

    def verify(self):
        return module.inventory(self.root, self.revision)

    def test_source_scope_matches_commit_and_export(self):
        sources, _ = self.verify()
        self.assertEqual({"src/Example.php"}, set(sources))

    def test_wrong_package_and_extra_autoload_refused(self):
        self.manifest["name"] = "kariricode/other"
        self.save_manifest()
        self.commit()
        with self.assertRaises(module.Refused):
            self.verify()
        self.manifest["name"] = "kariricode/contract"
        self.manifest["autoload"]["files"] = ["extra.php"]
        self.save_manifest()
        self.commit()
        with self.assertRaises(module.Refused):
            self.verify()

    def test_exported_php_outside_source_refused(self):
        self.root.joinpath("extra.php").write_text("<?php echo 1;")
        self.commit()
        with self.assertRaises(module.Refused):
            self.verify()

    def test_extra_source_and_missing_source_refused(self):
        self.root.joinpath("src/extra.php").write_text("<?php echo 1;")
        with self.assertRaises(module.Refused):
            self.verify()
        self.root.joinpath("src/extra.php").unlink()
        self.root.joinpath("src/Example.php").unlink()
        with self.assertRaises(module.Refused):
            self.verify()

    def test_committed_content_drift_refused(self):
        self.root.joinpath("src/Example.php").write_text("<?php echo 1;")
        with self.assertRaises(module.Refused):
            self.verify()

    def test_stale_identity_incomplete_coverage_executable_line(self):
        sources, _ = self.verify()
        proper = {"revision": self.revision, "run_id": "run", "lines": {"src/Example.php": {}}, "unresolved_test_ids": []}
        module.verify_coverage(proper, self.revision, "run", sources)
        for change in ({"revision": "stale"}, {"lines": {}}, {"lines": {"src/Example.php": {"1": []}}}, {"unresolved_test_ids": ["test"]}):
            with self.subTest(change=change), self.assertRaises(module.Refused):
                module.verify_coverage(proper | change, self.revision, "run", sources)

    def test_ast_source_digest_mismatch(self):
        sources, _ = self.verify()
        entry = {"sha256": "wrong", "interfaces": 1, "bodyless_methods": 0, "bodyless_hooks": 0}
        with self.assertRaises(module.Refused):
            module.verify_ast({"files": {"src/Example.php": entry}, "negative_controls": {}}, sources)


if __name__ == "__main__":
    unittest.main()
