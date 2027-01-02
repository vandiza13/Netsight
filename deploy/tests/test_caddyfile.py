import os
import shutil
import subprocess
import tempfile
import unittest
from pathlib import Path

REPO = Path(__file__).resolve().parent.parent.parent


def render(env_extra):
    with tempfile.TemporaryDirectory() as tmp:
        dst = Path(tmp) / "Caddyfile.runtime"
        env = {
            **os.environ,
            "NETSIGHT_CADDY_SRC": str(REPO / "Caddyfile"),
            "NETSIGHT_CADDY_DST": str(dst),
            "NETSIGHT_CADDY_RENDER_ONLY": "1",
            **env_extra,
        }
        result = subprocess.run(
            ["sh", str(REPO / "docker" / "web" / "entrypoint.sh")],
            env=env,
            text=True,
            capture_output=True,
            check=True,
        )
        return result.stdout


class CaddyfileTests(unittest.TestCase):
    def assert_log_not_in_handle(self, rendered):
        # Snippet handler tidak boleh membawa log, karena snippet itu
        # diimpor di dalam handle @health pada varian domain.
        web_snippet = rendered.split("(netsight_web) {", 1)[1].split("\n}\n", 1)[0]
        self.assertNotIn("log {", web_snippet)
        self.assertIn("(netsight_log)", rendered)
        self.assertIn("import netsight_log", rendered)

    def validate_with_caddy(self, rendered):
        caddy = shutil.which("caddy")
        if not caddy:
            return
        with tempfile.TemporaryDirectory() as tmp:
            config = Path(tmp) / "Caddyfile"
            config.write_text(rendered, encoding="utf-8")
            subprocess.run(
                [caddy, "adapt", "--config", str(config), "--adapter", "caddyfile"],
                check=True,
                capture_output=True,
                text=True,
            )
            subprocess.run(
                [caddy, "validate", "--config", str(config), "--adapter", "caddyfile"],
                check=True,
                capture_output=True,
                text=True,
            )

    def test_http_fallback_and_acs_variants(self):
        rendered = render({})
        self.assert_log_not_in_handle(rendered)
        self.assertIn(":9090", rendered)
        self.assertIn(":80", rendered)
        self.validate_with_caddy(rendered)

    def test_domain_https_variant(self):
        rendered = render({"NETSIGHT_DOMAIN": "client.example.id"})
        self.assert_log_not_in_handle(rendered)
        self.assertIn("handle @health", rendered)
        self.assertIn("redir https://client.example.id{uri} permanent", rendered)
        self.assertIn("client.example.id {", rendered)
        self.validate_with_caddy(rendered)

    def test_domain_https_acme_email_variant(self):
        rendered = render({
            "NETSIGHT_DOMAIN": "client.example.id",
            "NETSIGHT_ACME_EMAIL": "admin@example.id",
        })
        self.assert_log_not_in_handle(rendered)
        self.assertIn("tls admin@example.id", rendered)
        self.validate_with_caddy(rendered)


if __name__ == "__main__":
    unittest.main()
