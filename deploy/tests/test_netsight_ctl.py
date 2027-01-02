import importlib.machinery
import inspect
from unittest import mock
import importlib.util
import json
import os
import tempfile
import time
import unittest
from pathlib import Path

SCRIPT_PATH = Path(__file__).resolve().parent.parent / "scripts" / "netsight-ctl"


def load_netsight_ctl():
    loader = importlib.machinery.SourceFileLoader("netsight_ctl", str(SCRIPT_PATH))
    spec = importlib.util.spec_from_loader("netsight_ctl", loader)
    assert spec is not None
    module = importlib.util.module_from_spec(spec)
    loader.exec_module(module)
    return module


ctl = load_netsight_ctl()


class NetsightCtlUnitTests(unittest.TestCase):
    def test_semver_parsing_and_comparison(self):
        self.assertEqual(ctl.parse_semver("1.9.0"), (1, 9, 0))
        self.assertEqual(ctl.parse_semver("v1.12.4-rc1"), (1, 12, 4))
        self.assertEqual(ctl.compare_semver("1.9.0", "1.9.1"), -1)
        self.assertEqual(ctl.compare_semver("1.9.1", "1.10.0"), -1)
        self.assertEqual(ctl.compare_semver("1.10.0", "1.10.0"), 0)
        self.assertEqual(ctl.compare_semver("2.0.0", "1.9.9"), 1)
        with self.assertRaises(ValueError):
            ctl.parse_semver("not-a-version")

    def test_version_compatibility_gate(self):
        ok, msg = ctl.check_version_compatibility("1.9.0", "1.10.0", "1.9.0")
        self.assertTrue(ok, msg)

        ok, msg = ctl.check_version_compatibility("1.5.0", "1.10.0", "1.9.0")
        self.assertFalse(ok)
        self.assertIn("min_from_version", msg)

        ok, msg = ctl.check_version_compatibility("1.10.0", "1.9.1", "1.9.0")
        self.assertFalse(ok)
        self.assertIn("rollback", msg)

    def test_merge_env_defaults_preserves_existing_values(self):
        existing = (
            "# Client custom config\n"
            "APP_URL=https://isp.example.id\n"
            "LICENSE_KEY=NS-CLIENT-123\n"
            "GENIEACS_CWMP_PORT=9191\n"
        )
        defaults = (
            "APP_URL=http://localhost\n"
            "LICENSE_KEY=\n"
            "GENIEACS_CWMP_PORT=9090\n"
            "NETSIGHT_UPDATE_CHANNEL=stable\n"
            "VPN_ENABLED=false\n"
        )
        merged, added = ctl.merge_env_defaults(existing, defaults)
        self.assertEqual(added, ["NETSIGHT_UPDATE_CHANNEL", "VPN_ENABLED"])
        parsed = ctl.parse_env_text(merged)
        self.assertEqual(parsed["APP_URL"], "https://isp.example.id")
        self.assertEqual(parsed["LICENSE_KEY"], "NS-CLIENT-123")
        self.assertEqual(parsed["GENIEACS_CWMP_PORT"], "9191")
        self.assertEqual(parsed["NETSIGHT_UPDATE_CHANNEL"], "stable")
        self.assertEqual(parsed["VPN_ENABLED"], "false")

    def test_set_env_value_is_idempotent_and_rejects_newlines(self):
        text = "LICENSE_KEY=OLD\nAPP_ENV=production\n"
        updated = ctl.set_env_value(text, "LICENSE_KEY", "NEW-KEY")
        self.assertEqual(updated.count("LICENSE_KEY="), 1)
        self.assertIn("LICENSE_KEY=NEW-KEY", updated)
        updated2 = ctl.set_env_value(updated, "NEW_VAR", "42")
        self.assertIn("NEW_VAR=42", updated2)
        with self.assertRaises(ValueError):
            ctl.set_env_value(text, "LICENSE_KEY", "EVIL\nAPP_DEBUG=true")

    def test_manifest_schema_validation(self):
        valid = {
            "version": "1.10.0",
            "vpn_version": "1.0.0",
            "channel": "stable",
            "min_from_version": "1.9.0",
            "images": {
                "app": "reg/app:1.10.0",
                "web": "reg/web:1.10.0",
                "vpn": "reg/vpn:1.0.0",
            },
        }
        self.assertEqual(ctl.validate_manifest_schema(valid), [])
        broken = {"version": "invalid", "images": {"app": "reg/app:1"}}
        errors = ctl.validate_manifest_schema(broken)
        self.assertGreaterEqual(len(errors), 3)

    def test_sha256_and_sha256sums_parser(self):
        with tempfile.TemporaryDirectory() as tmp:
            tdir = Path(tmp)
            data_file = tdir / "netsight-bundle-1.9.0.tar.zst"
            data_file.write_bytes(b"hello-netsight")
            digest = ctl.sha256_file(data_file)
            sums = tdir / "SHA256SUMS"
            sums.write_text(f"{digest}  *netsight-bundle-1.9.0.tar.zst\n", encoding="utf-8")
            parsed = ctl.parse_sha256sums(sums)
            self.assertEqual(parsed["netsight-bundle-1.9.0.tar.zst"], digest)

    def test_format_env_images(self):
        rendered = ctl.format_env_images("reg/app:1.10.0", "reg/web:1.10.0", "reg/vpn:1.0.0", "v1.10.0", "v1.0.0")
        parsed = ctl.parse_env_text(rendered)
        self.assertEqual(parsed["APP_VERSION"], "1.10.0")
        self.assertEqual(parsed["VPN_VERSION"], "1.0.0")
        self.assertEqual(parsed["APP_IMAGE"], "reg/app:1.10.0")
        self.assertEqual(parsed["WEB_IMAGE"], "reg/web:1.10.0")
        self.assertEqual(parsed["VPN_IMAGE"], "reg/vpn:1.0.0")
        self.assertEqual(parsed["GENIEACS_IMAGE"], ctl.DEFAULT_GENIEACS_IMAGE)

    def test_prune_old_backups_keeps_newest_n(self):
        with tempfile.TemporaryDirectory() as tmp:
            bdir = Path(tmp)
            created = []
            for idx in range(5):
                f = bdir / f"netsight-backup-2026120{idx}-000000.tar.gz"
                f.write_bytes(b"x")
                f.with_name(f.name + ".sha256").write_text("abc", encoding="utf-8")
                os.utime(f, (time.time() - (50 - idx * 10), time.time() - (50 - idx * 10)))
                created.append(f)
            removed = ctl.prune_old_backups(bdir, keep=2)
            self.assertEqual(len(removed), 3)
            remaining = sorted(p.name for p in bdir.glob("netsight-backup-*.tar.gz"))
            self.assertEqual(remaining, [created[3].name, created[4].name])

    def test_build_compose_base_cmd_includes_override_and_vpn_profile(self):
        with tempfile.TemporaryDirectory() as tmp:
            idir = Path(tmp)
            (idir / "compose.base.yml").write_text("services: {}\n", encoding="utf-8")
            (idir / "compose.override.yml").write_text("services: {}\n", encoding="utf-8")
            (idir / ".env").write_text("APP_ENV=production\n", encoding="utf-8")
            (idir / ".env.images").write_text("APP_VERSION=1.9.0\n", encoding="utf-8")
            cmd = ctl.build_compose_base_cmd(idir, vpn_enabled=True)
            self.assertIn("compose.override.yml", " ".join(cmd))
            self.assertIn("--env-file", cmd)
            self.assertIn("--profile", cmd)
            self.assertIn("vpn", cmd)

    def test_update_dry_run_exits_zero_without_modifying_files(self):
        with tempfile.TemporaryDirectory() as tmp:
            idir = Path(tmp)
            (idir / ".env").write_text("APP_ENV=production\nLICENSE_KEY=NS-1\n", encoding="utf-8")
            (idir / ".current_version").write_text("1.9.0\n", encoding="utf-8")
            (idir / "env.defaults").write_text("LICENSE_KEY=\nNEW_KEY=default\n", encoding="utf-8")
            manifest = {
                "version": "1.10.0",
                "vpn_version": "1.0.0",
                "channel": "stable",
                "min_from_version": "1.9.0",
                "requires_vpn_restart": False,
                "requires_acs_setup": True,
                "images": {
                    "app": "reg/app:1.10.0",
                    "web": "reg/web:1.10.0",
                    "vpn": "reg/vpn:1.0.0",
                },
            }
            manifest_path = idir / "manifest.json"
            manifest_path.write_text(json.dumps(manifest), encoding="utf-8")
            rc = ctl.main(["--dir", str(idir), "update", "--manifest", str(manifest_path), "--dry-run"])
            self.assertEqual(rc, 0)
            self.assertEqual((idir / ".current_version").read_text(encoding="utf-8").strip(), "1.9.0")
            self.assertNotIn("NEW_KEY", (idir / ".env").read_text(encoding="utf-8"))

    def test_strip_image_digest_and_offline_normalization(self):
        raw = {
            "app": "ghcr.io/vandiza13/netsight-app:1.9.2@sha256:abcdef",
            "web": "ghcr.io/vandiza13/netsight-web:1.9.2@sha256:123456",
            "vpn": "ghcr.io/vandiza13/netsight-vpn:1.0.0",
            "genieacs": ctl.DEFAULT_GENIEACS_IMAGE,
        }
        self.assertEqual(ctl.strip_image_digest(raw["app"]), "ghcr.io/vandiza13/netsight-app:1.9.2")
        online = ctl.normalize_images_for_source(raw, offline=False)
        self.assertEqual(online["app"], raw["app"])
        offline = ctl.normalize_images_for_source(raw, offline=True)
        self.assertEqual(offline["app"], "ghcr.io/vandiza13/netsight-app:1.9.2")
        self.assertEqual(offline["web"], "ghcr.io/vandiza13/netsight-web:1.9.2")
        self.assertEqual(offline["vpn"], "ghcr.io/vandiza13/netsight-vpn:1.0.0")
        self.assertEqual(offline["genieacs"], "drumsergio/genieacs:1.2.16.10")

    def test_manifest_images_falls_back_to_pinned_genieacs(self):
        images = ctl.manifest_images({"images": {"app": "reg/app:1", "web": "reg/web:1", "vpn": "reg/vpn:1"}})
        self.assertEqual(images["genieacs"], ctl.DEFAULT_GENIEACS_IMAGE)
        images = ctl.manifest_images(
            {
                "images": {"app": "reg/app:1", "web": "reg/web:1", "vpn": "reg/vpn:1"},
                "infrastructure": {"genieacs": "drumsergio/genieacs:1.2.16.10"},
            }
        )
        self.assertEqual(images["genieacs"], "drumsergio/genieacs:1.2.16.10")

    def test_compose_keeps_genieacs_admin_ports_internal(self):
        compose = (SCRIPT_PATH.parent.parent / "compose.base.yml").read_text(encoding="utf-8")
        genieacs = compose.split("\n  genieacs:\n", 1)[1].split("\n  vpn:\n", 1)[0]
        self.assertIn("drumsergio/genieacs:1.2.16.10@sha256:", genieacs)
        self.assertIn('- "7547"', genieacs)
        self.assertIn('- "7557"', genieacs)
        self.assertIn('- "7567"', genieacs)
        self.assertNotIn("ports:", genieacs)

    def test_ensure_license_public_key_fills_empty_and_preserves_rotation(self):
        filled = ctl.ensure_license_public_key("NETSIGHT_PUBLIC_KEY=\nAPP_ENV=production\n")
        self.assertEqual(ctl.parse_env_text(filled)["NETSIGHT_PUBLIC_KEY"], ctl.OFFICIAL_LICENSE_PUBLIC_KEY_ENV)
        rotated = ctl.ensure_license_public_key('NETSIGHT_PUBLIC_KEY="rotated-key"\n')
        self.assertIn('NETSIGHT_PUBLIC_KEY="rotated-key"', rotated)
        missing = ctl.ensure_license_public_key("APP_ENV=production\n")
        self.assertIn("NETSIGHT_PUBLIC_KEY=", missing)

    def test_install_license_is_optional_and_skip_preserves_existing_key(self):
        self.assertEqual(ctl.resolve_install_license("", ""), "")
        self.assertEqual(ctl.resolve_install_license("  ", "NS-EXISTING"), "NS-EXISTING")
        self.assertEqual(ctl.resolve_install_license(" NS-NEW ", "NS-EXISTING"), "NS-NEW")

    def test_public_installer_allows_empty_license_prompt(self):
        installer = (SCRIPT_PATH.parent.parent.parent / "install.sh").read_text(encoding="utf-8")
        self.assertIn("tekan Enter untuk skip", installer)
        self.assertIn("Dashboard tetap terkunci", installer)
        self.assertNotIn("Kunci Lisensi wajib diisi", installer)

    def test_machine_fingerprint_hashes_stable_host_ids_and_is_preserved(self):
        with tempfile.TemporaryDirectory() as tmp:
            machine_id = Path(tmp) / "machine-id"
            product_uuid = Path(tmp) / "product_uuid"
            machine_id.write_text("ABC-123\n", encoding="utf-8")
            product_uuid.write_text("UUID-456\n", encoding="utf-8")
            fingerprint = ctl.machine_fingerprint([machine_id, product_uuid])
            self.assertRegex(fingerprint, r"^[a-f0-9]{64}$")
            self.assertNotIn("abc-123", fingerprint)
            filled = ctl.ensure_machine_fingerprint("APP_ENV=production\n", fingerprint)
            self.assertEqual(ctl.parse_env_text(filled)["NETSIGHT_MACHINE_FINGERPRINT"], fingerprint)
            preserved = ctl.ensure_machine_fingerprint(filled, "0" * 64)
            self.assertEqual(ctl.parse_env_text(preserved)["NETSIGHT_MACHINE_FINGERPRINT"], fingerprint)

    def test_validate_domain(self):
        self.assertEqual(ctl.validate_domain("Netsight.Client.ID."), "netsight.client.id")
        self.assertEqual(ctl.validate_domain(""), "")
        with self.assertRaises(ValueError):
            ctl.validate_domain("bad_domain")

    def test_offline_bundle_requires_checksum(self):
        with tempfile.TemporaryDirectory() as tmp:
            bundle = Path(tmp) / "netsight-bundle-1.9.7.tar.zst"
            bundle.write_bytes(b"bundle")
            with self.assertRaises(RuntimeError):
                ctl.load_offline_bundle(bundle)

    def test_safe_extract_rejects_path_traversal(self):
        import tarfile
        with tempfile.TemporaryDirectory() as tmp:
            archive = Path(tmp) / "bad.tar.gz"
            payload = Path(tmp) / "payload"
            payload.write_text("x", encoding="utf-8")
            with tarfile.open(archive, "w:gz") as tar:
                tar.add(payload, arcname="../escape")
            with self.assertRaises(RuntimeError):
                ctl.safe_extract_tar(archive, Path(tmp) / "out")


    def test_validate_domain_rejects_ip_and_acme_email(self):
        for ip in ("192.168.1.10", "10.0.0.1", "[2001:db8::1]", "999.1.1.1"):
            with self.assertRaises(ValueError):
                ctl.validate_domain(ip)
        self.assertEqual(ctl.validate_acme_email(" admin@example.id "), "admin@example.id")
        self.assertEqual(ctl.validate_acme_email(""), "")
        for bad in ("bukan-email", "admin@", "admin@example", "a b@example.id", "admin@@example.id"):
            with self.assertRaises(ValueError):
                ctl.validate_acme_email(bad)

    def test_reinstall_preserves_vpn_mode_when_prompt_skipped(self):
        self.assertEqual(ctl.resolve_install_mode("", {"VPN_ENABLED": "true"}), "vps-vpn")
        self.assertEqual(ctl.resolve_install_mode("", {"VPN_ENABLED": "false"}), "lan")
        self.assertEqual(ctl.resolve_install_mode("", {}), "lan")
        self.assertEqual(ctl.resolve_install_mode("lan", {"VPN_ENABLED": "true"}), "lan")
        self.assertEqual(ctl.resolve_install_mode("vps-vpn", {"VPN_ENABLED": "false"}), "vps-vpn")

    def test_install_license_key_never_overwrites_existing_unverified(self):
        key, warn = ctl.resolve_install_license_key("NS-NEW", "NS-ENV", "NS-STORAGE")
        self.assertEqual(key, "NS-STORAGE")
        self.assertIn("tidak diterapkan", warn)
        key, warn = ctl.resolve_install_license_key("", "NS-ENV", "NS-STORAGE")
        self.assertEqual((key, warn), ("NS-STORAGE", ""))
        key, warn = ctl.resolve_install_license_key("NS-NEW", "NS-ENV", "")
        self.assertEqual(key, "NS-ENV")
        self.assertIn("tidak diterapkan", warn)
        key, warn = ctl.resolve_install_license_key("NS-NEW", "", "")
        self.assertEqual((key, warn), ("NS-NEW", ""))
        key, warn = ctl.resolve_install_license_key("", "", "")
        self.assertEqual((key, warn), ("", ""))

    def test_write_private_text_and_doctor_perm_gate(self):
        with tempfile.TemporaryDirectory() as tmp:
            env_path = Path(tmp) / ".env"
            env_path.write_text("OLD=1\n", encoding="utf-8")
            os.chmod(env_path, 0o644)
            ctl.write_private_text(env_path, "NEW=1\n", 0o640)
            self.assertEqual(env_path.stat().st_mode & 0o777, 0o640)
            secret = Path(tmp) / "docker" / "secrets" / "db_password"
            ctl.write_secret_if_missing(secret, "rahasia")
            self.assertEqual(secret.stat().st_mode & 0o777, 0o600)
            self.assertEqual(secret.parent.stat().st_mode & 0o777, 0o700)
        self.assertIn("0644", ctl.env_perm_issue(0o644))
        self.assertIn("0666", ctl.env_perm_issue(0o666))
        self.assertEqual(ctl.env_perm_issue(0o640), "")
        self.assertEqual(ctl.env_perm_issue(0o600), "")

    def test_admin_seeder_and_install_health_gate_contract(self):
        repo = SCRIPT_PATH.parent.parent.parent
        seeder = (repo / "database" / "seeders" / "TenantInitialSeeder.php").read_text(encoding="utf-8")
        self.assertIn("NETSIGHT_ADMIN_PASSWORD", seeder)
        self.assertIn("NETSIGHT_ADMIN_EXISTS", seeder)
        self.assertNotIn("updateOrCreate", seeder)
        self.assertNotIn("Hash::make('admin')", seeder)
        ctl_src = SCRIPT_PATH.read_text(encoding="utf-8")
        self.assertIn("NETSIGHT_ADMIN_CREATED", ctl_src)
        self.assertIn("PERINGATAN KERAS", ctl_src)
        install_src = ctl_src.split("def cmd_install(", 1)[1].split("def cmd_check(", 1)[0]
        self.assertLess(
            install_src.index("wait_for_health(install_dir, timeout_seconds=120)"),
            install_src.index('".current_version").write_text'),
        )
        self.assertNotIn("admin@netsight.xyz / admin", ctl_src)
        entrypoint = (repo / "docker" / "web" / "entrypoint.sh").read_text(encoding="utf-8")
        self.assertIn("redir https://", entrypoint)
        self.assertIn("tidak boleh berupa alamat IP", entrypoint)
        license_vue = (repo / "resources" / "js" / "components" / "LicenseError.vue").read_text(encoding="utf-8")
        self.assertIn("needsAdminLogin", license_vue)
        self.assertIn("401", license_vue)
        self.assertNotIn("trialKey", license_vue)
        self.assertIn("admin_initial_password", ctl_src)
        self.assertIn("persist_admin_initial_password", ctl_src)
        self.assertIn("reset-admin-password", ctl_src)
        self.assertIn('for service in ("vpn", "app")', ctl_src)
        self.assertIn("timeout_seconds=120", ctl_src)
        self.assertLess(
            install_src.index("persist_admin_initial_password(install_dir, created_admin_password)"),
            install_src.index("wait_for_health(install_dir, timeout_seconds=120)"),
        )
        self.assertNotIn("response.data.license_key", license_vue)

    def test_vpn_wait_waits_for_ready_state_with_300_second_default(self):
        self.assertEqual(inspect.signature(ctl.wait_for_vpn_socket).parameters["timeout_seconds"].default, 300)
        probes = [
            {"seen": {"vpn": True, "app": True}, "state": "bootstrapping"},
            {"seen": {"vpn": True, "app": True}, "state": "ready"},
        ]
        with mock.patch.object(ctl, "probe_vpn_socket", side_effect=probes), mock.patch.object(ctl.time, "sleep", return_value=None):
            self.assertTrue(ctl.wait_for_vpn_socket(["docker", "compose"], timeout_seconds=300))
        self.assertFalse(ctl.vpn_socket_ready(probes[0]))
        self.assertTrue(ctl.vpn_socket_ready(probes[1]))
        self.assertTrue(ctl.vpn_socket_ready({"seen": {"vpn": True, "app": True}, "state": "unknown"}))
        self.assertFalse(ctl.vpn_socket_ready({"seen": {"vpn": True, "app": False}, "state": "ready"}))

    def test_vpn_probe_reads_live_socket_and_bootstrap_state(self):
        class Result:
            def __init__(self, output):
                self.stdout = output.encode()
                self.stderr = b""
                self.returncode = 0
        with mock.patch.object(ctl, "run_cmd", side_effect=[Result("SOCKET_OK\nbootstrapping\n"), Result("SOCKET_OK\nbootstrapping\n")]):
            probe = ctl.probe_vpn_socket(["docker", "compose"])
        self.assertEqual(probe, {"seen": {"vpn": True, "app": True}, "state": "bootstrapping"})
        src = SCRIPT_PATH.read_text(encoding="utf-8")
        self.assertIn("Socket VPN live terlihat", src)
        self.assertIn("kunci DH OpenVPN", src)


if __name__ == "__main__":
    unittest.main()
