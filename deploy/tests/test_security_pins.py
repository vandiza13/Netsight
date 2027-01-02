import importlib.machinery
import importlib.util
import re
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]


def load_ctl():
    loader = importlib.machinery.SourceFileLoader("netsight_ctl", str(ROOT / "deploy/scripts/netsight-ctl"))
    spec = importlib.util.spec_from_loader("netsight_ctl", loader)
    module = importlib.util.module_from_spec(spec)
    loader.exec_module(module)
    return module


class SecurityPinsTest(unittest.TestCase):
    def test_infrastructure_images_are_digest_pinned(self):
        ctl = load_ctl()
        for ref in (
            ctl.DEFAULT_POSTGRES_IMAGE,
            ctl.DEFAULT_REDIS_IMAGE,
            ctl.DEFAULT_MONGO_IMAGE,
            ctl.DEFAULT_GENIEACS_IMAGE,
            ctl.BACKUP_HELPER_IMAGE,
        ):
            self.assertIn("@sha256:", ref)
        self.assertTrue(ctl.DEFAULT_MONGO_IMAGE.startswith("mongo:7.0@sha256:"))
        rendered = ctl.format_env_images("app", "web", "vpn", "1.10.22", "1.0.3")
        self.assertIn(f"POSTGRES_IMAGE={ctl.DEFAULT_POSTGRES_IMAGE}", rendered)
        self.assertIn(f"REDIS_IMAGE={ctl.DEFAULT_REDIS_IMAGE}", rendered)
        self.assertIn(f"MONGO_IMAGE={ctl.DEFAULT_MONGO_IMAGE}", rendered)
        images = ctl.manifest_images({"images": {"app": "app", "web": "web", "vpn": "vpn"}})
        self.assertEqual(images["mongodb"], ctl.DEFAULT_MONGO_IMAGE)

    def test_docker_bases_and_ci_gates_are_pinned(self):
        dockerfile = (ROOT / "Dockerfile").read_text()
        self.assertIn("composer:2@sha256:", dockerfile)
        self.assertIn("php:8.4-fpm-alpine@sha256:", dockerfile)
        self.assertIn("pecl install redis-6.4.0", dockerfile)
        web = (ROOT / "docker/web/Dockerfile").read_text()
        self.assertIn("golang:1.27.5-alpine@sha256:", web)
        self.assertIn("xcaddy build v2.11.9", web)
        self.assertIn("alpine:3.25@sha256:", web)
        self.assertIn("alpine:3.25@sha256:", (ROOT / "docker/vpn/Dockerfile").read_text())
        workflow = (ROOT / ".github/workflows/deploy.yml").read_text()
        self.assertIn("composer audit --locked", workflow)
        self.assertIn("npm audit --audit-level=moderate", workflow)
        self.assertIn("aquasecurity/trivy-action@", workflow)
        self.assertIn("MongoDB 6 ke 7", workflow)
        self.assertNotIn("mongo:6 --", workflow)
        self.assertNotIn("alpine:3.20", workflow)
        self.assertTrue((ROOT / ".github/dependabot.yml").is_file())
        for action in re.findall(r"uses:\s*([^\s#]+)", workflow):
            self.assertRegex(action, r"@[0-9a-f]{40}$")


if __name__ == "__main__":
    unittest.main()
