import importlib.util
import json
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[2]
SPEC = importlib.util.spec_from_file_location("netsight_updater", ROOT / "deploy/scripts/netsight-updater.py")
updater = importlib.util.module_from_spec(SPEC)
assert SPEC.loader
SPEC.loader.exec_module(updater)


class NetsightUpdaterTest(unittest.TestCase):
    def test_semver_and_checksums(self):
        self.assertEqual(updater.parse_semver("v1.10.0"), (1, 10, 0))
        with self.assertRaises(ValueError):
            updater.parse_semver("latest; rm -rf /")
        sums = updater.parse_sha256sums("a" * 64 + "  release-manifest.json\n")
        self.assertEqual(sums["release-manifest.json"], "a" * 64)

    def test_request_without_newer_version_fails_closed(self):
        with tempfile.TemporaryDirectory() as tmp:
            install = Path(tmp)
            (install / ".current_version").write_text("1.10.0\n")
            queue = install / "updater/queue"
            queue.mkdir(parents=True)
            (queue / "request.json").write_text(json.dumps({
                "request_id": "request-1234",
                "target_version": "1.10.0",
            }))
            self.assertEqual(updater.Updater(install).process(), 1)
            status = json.loads((install / "updater/status.json").read_text())
            self.assertEqual(status["state"], "failed")

    def test_github_release_requires_complete_assets(self):
        with tempfile.TemporaryDirectory() as tmp:
            install = Path(tmp)
            (install / ".env").write_text("NETSIGHT_GITHUB_REPO=vandiza13/Netsight\n")
            payload = json.dumps({"tag_name": "v1.10.0", "assets": []}).encode()
            with patch.object(updater, "http_get", return_value=payload):
                with self.assertRaises(RuntimeError):
                    updater.Updater(install).resolve_github_release("1.10.0")

    def test_process_success_writes_succeeded_status(self):
        with tempfile.TemporaryDirectory() as tmp:
            install = Path(tmp)
            (install / ".current_version").write_text("1.9.8\n")
            queue = install / "updater/queue"
            queue.mkdir(parents=True)
            (queue / "request.json").write_text(json.dumps({
                "request_id": "request-5678",
                "target_version": "1.10.0",
                "command": "rm -rf /",
            }))
            worker = updater.Updater(install)
            stage = install / "stage"
            stage.mkdir()
            with patch.object(worker, "prepare_release", return_value=(stage, stage / "bundle.tar.zst", {})),                  patch.object(worker, "install_toolkit"),                  patch.object(worker, "run_update", side_effect=lambda *_: (install / ".current_version").write_text("1.10.0\n")),                  patch.object(updater.subprocess, "run"):
                self.assertEqual(worker.process(), 0)
            status = json.loads((install / "updater/status.json").read_text())
            self.assertEqual(status["state"], "succeeded")
            self.assertEqual(status["current_version"], "1.10.0")

    def test_legacy_layout_uses_env_version_and_skips_standard_files(self):
        with tempfile.TemporaryDirectory() as tmp:
            install = Path(tmp)
            (install / "docker-compose.yml").write_text("services: {}\n")
            (install / ".env").write_text("APP_VERSION=1.10.3\n")
            worker = updater.Updater(install)
            self.assertTrue(worker.is_legacy())
            self.assertEqual(worker.current_version(), "1.10.3")
            stage = install / "stage"; stage.mkdir()
            for name in updater.TOOLKIT_FILES:
                (stage / name).write_text(name)
            worker.install_toolkit(stage)
            self.assertTrue((install / "scripts/netsight-updater.py").is_file())
            self.assertFalse((install / "compose.base.yml").exists())


if __name__ == "__main__":
    unittest.main()
