import base64
import hashlib
import importlib.util
import os
import pathlib
import subprocess
import tempfile
import unittest

AGENT_PATH = pathlib.Path(__file__).resolve().parents[2] / "docker" / "vpn" / "agent.py"
spec = importlib.util.spec_from_file_location("netsight_vpn_agent", AGENT_PATH)
agent = importlib.util.module_from_spec(spec)
spec.loader.exec_module(agent)


def canonical(seed: bytes) -> str:
    return base64.b64encode(hashlib.sha256(seed).digest()).decode()


class FakeWg:
    """Pengganti binary wg: pubkey diturunkan deterministik dari private."""

    def __init__(self):
        self.genkey_calls = 0

    def __call__(self, args, input_data=None, check=True):
        if args == ["wg", "genkey"]:
            self.genkey_calls += 1
            out = canonical(b"generated-private-%d" % self.genkey_calls)
        elif args == ["wg", "pubkey"]:
            out = canonical(b"pub:" + (input_data or "").strip().encode())
        elif args == ["wg", "genpsk"]:
            out = canonical(b"psk")
        else:
            raise AssertionError(f"unexpected command {args}")
        return subprocess.CompletedProcess(args, 0, stdout=out + "\n", stderr="")


class VpnAgentKeyTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        wg_dir = os.path.join(self.tmp.name, "wg")
        os.makedirs(wg_dir)
        self.orig = (agent.WG_DIR, agent.WG_PRIV_FILE, agent.WG_PUB_FILE, agent.run_cmd)
        agent.WG_DIR = wg_dir
        agent.WG_PRIV_FILE = os.path.join(wg_dir, "server_private.key")
        agent.WG_PUB_FILE = os.path.join(wg_dir, "server_public.key")
        self.fake = FakeWg()
        agent.run_cmd = self.fake
        self.addCleanup(self.restore)

    def restore(self):
        agent.WG_DIR, agent.WG_PRIV_FILE, agent.WG_PUB_FILE, agent.run_cmd = self.orig

    def write(self, path, content):
        pathlib.Path(path).write_text(content + "\n")

    def backups(self, path):
        return list(pathlib.Path(path).parent.glob(pathlib.Path(path).name + ".invalid-*.bak"))

    def test_is_valid_wg_key_canonical_only(self):
        self.assertTrue(agent.is_valid_wg_key(canonical(b"x")))
        self.assertFalse(agent.is_valid_wg_key("<SERVER_WG_PUBLIC_KEY>"))
        self.assertFalse(agent.is_valid_wg_key(canonical(b"x")[:43]))
        self.assertFalse(agent.is_valid_wg_key(canonical(b"x") + "A"))
        self.assertFalse(agent.is_valid_wg_key("ServerPubKey1234567890123456789012345678901="))
        self.assertFalse(agent.is_valid_wg_key(""))
        self.assertFalse(agent.is_valid_wg_key(None))

    def test_valid_private_repairs_invalid_public_without_replacing_private(self):
        priv = canonical(b"server-private")
        self.write(agent.WG_PRIV_FILE, priv)
        self.write(agent.WG_PUB_FILE, "DEMOServerPublicKeyWireGuard2026NetsightVpn=")
        got_priv, got_pub = agent.ensure_wg_keys()
        self.assertEqual(got_priv, priv)
        self.assertEqual(got_pub, canonical(b"pub:" + priv.encode()))
        self.assertEqual(pathlib.Path(agent.WG_PRIV_FILE).read_text().strip(), priv)
        self.assertEqual(pathlib.Path(agent.WG_PUB_FILE).read_text().strip(), got_pub)
        self.assertEqual(len(self.backups(agent.WG_PUB_FILE)), 1)
        self.assertEqual(self.fake.genkey_calls, 0)

    def test_valid_private_repairs_mismatched_public(self):
        priv = canonical(b"server-private-2")
        self.write(agent.WG_PRIV_FILE, priv)
        self.write(agent.WG_PUB_FILE, canonical(b"someone-else"))
        _, got_pub = agent.ensure_wg_keys()
        self.assertEqual(got_pub, canonical(b"pub:" + priv.encode()))
        self.assertEqual(len(self.backups(agent.WG_PUB_FILE)), 1)

    def test_invalid_private_is_backed_up_and_regenerated(self):
        self.write(agent.WG_PRIV_FILE, "bukan-key")
        self.write(agent.WG_PUB_FILE, canonical(b"old-pub"))
        priv, pub = agent.ensure_wg_keys()
        self.assertTrue(agent.is_valid_wg_key(priv))
        self.assertEqual(pub, canonical(b"pub:" + priv.encode()))
        self.assertEqual(len(self.backups(agent.WG_PRIV_FILE)), 1)
        self.assertEqual(len(self.backups(agent.WG_PUB_FILE)), 1)

    def test_missing_keys_are_generated(self):
        priv, pub = agent.ensure_wg_keys()
        self.assertTrue(agent.is_valid_wg_key(priv))
        self.assertTrue(agent.is_valid_wg_key(pub))

    def test_validate_peer_record_rejects_non_canonical_keys(self):
        base = {"protocol": "wireguard", "assigned_ip": "10.10.70.2", "remote_subnets": []}
        with self.assertRaises(ValueError):
            agent.validate_peer_record({**base, "wg_public_key": "ServerPubKey1234567890123456789012345678901="})
        with self.assertRaises(ValueError):
            agent.validate_peer_record({
                **base,
                "wg_public_key": canonical(b"peer"),
                "wg_preshared_key": "pendek",
            })
        ok = agent.validate_peer_record({
            **base,
            "wg_public_key": canonical(b"peer"),
            "wg_preshared_key": canonical(b"psk-peer"),
        })
        self.assertEqual(ok["wg_public_key"], canonical(b"peer"))

    def test_bootstrap_state_is_atomic_and_validated(self):
        run_dir = os.path.join(self.tmp.name, "run")
        orig = (agent.RUN_DIR, agent.BOOTSTRAP_STATE_FILE)
        agent.RUN_DIR = run_dir
        agent.BOOTSTRAP_STATE_FILE = os.path.join(run_dir, "bootstrap.state")
        try:
            self.assertEqual(agent.bootstrap_state(), "bootstrapping")
            agent.set_bootstrap_state("ready")
            self.assertEqual(agent.bootstrap_state(), "ready")
            self.assertFalse(os.path.exists(agent.BOOTSTRAP_STATE_FILE + ".tmp"))
            with self.assertRaises(ValueError):
                agent.set_bootstrap_state("aneh")
        finally:
            agent.RUN_DIR, agent.BOOTSTRAP_STATE_FILE = orig

    def test_dh_is_built_in_temp_file_then_atomically_replaced(self):
        pki_dir = os.path.join(self.tmp.name, "pki")
        orig = (agent.PKI_DIR, agent.OVPN_DH_FILE, agent.run_cmd)
        agent.PKI_DIR = pki_dir
        agent.OVPN_DH_FILE = os.path.join(pki_dir, "dh.pem")
        calls = []
        def fake_run(args, input_data=None, check=True):
            calls.append(args)
            pathlib.Path(args[3]).write_text("DH-READY\n")
            return subprocess.CompletedProcess(args, 0, stdout="", stderr="")
        agent.run_cmd = fake_run
        try:
            agent.ensure_ovpn_dh()
            self.assertEqual(pathlib.Path(agent.OVPN_DH_FILE).read_text(), "DH-READY\n")
            self.assertEqual(calls[0][3], agent.OVPN_DH_FILE + ".tmp")
            self.assertFalse(os.path.exists(agent.OVPN_DH_FILE + ".tmp"))
        finally:
            agent.PKI_DIR, agent.OVPN_DH_FILE, agent.run_cmd = orig

    def test_entrypoint_starts_socket_before_bootstrap_and_marks_ready_last(self):
        entrypoint = (AGENT_PATH.parent / "entrypoint.sh").read_text(encoding="utf-8")
        self.assertLess(entrypoint.index("--prepare"), entrypoint.index("--serve"))
        self.assertLess(entrypoint.index("--serve"), entrypoint.index("--bootstrap"))
        self.assertLess(entrypoint.index("--sync-routes"), entrypoint.index("--mark-ready"))
        agent_src = AGENT_PATH.read_text(encoding="utf-8")
        self.assertIn("dh_thread.start()", agent_src)
        self.assertIn('"state": state', agent_src)
        self.assertIn('503', agent_src)


if __name__ == "__main__":
    unittest.main()
