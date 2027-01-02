#!/usr/bin/env bash
set -euo pipefail

echo "[netsight-vpn] Bootstrapping Dual-Engine VPN (WireGuard ROS v7 + OpenVPN TCP ROS v6)..."

# Ensure /dev/net/tun exists for OpenVPN
mkdir -p /dev/net /run/netsight-vpn
if [ ! -c /dev/net/tun ]; then
    mknod /dev/net/tun c 10 200 || true
    chmod 666 /dev/net/tun || true
fi

# Enable IPv4 forwarding on host network namespace
sysctl -w net.ipv4.ip_forward=1 >/dev/null 2>&1 || true

# Socket API hidup lebih awal dengan state bootstrapping. Installer dan app
# dapat membedakan VPN yang masih menyiapkan DH dari VPN yang benar mati.
python3 /usr/local/bin/agent.py --prepare
python3 /usr/local/bin/agent.py --serve &
AGENT_PID=$!
cleanup() {
    kill "$AGENT_PID" 2>/dev/null || true
}
trap cleanup EXIT INT TERM

# Bootstrap keys, PKI, configs, wg0 interface, iptables isolation & saved routes.
# DH OpenVPN berjalan paralel di dalam bootstrap.
if ! python3 /usr/local/bin/agent.py --bootstrap; then
    python3 /usr/local/bin/agent.py --mark-error || true
    exit 1
fi

# Start OpenVPN server (ROS v6 compatible TCP engine) in background
if [ -f /data/ovpn/server.conf ]; then
    echo "[netsight-vpn] Starting OpenVPN TCP engine (ROS v6)..."
    openvpn --config /data/ovpn/server.conf --writepid /run/netsight-vpn/openvpn.pid --daemon
    sleep 1
    if [ ! -f /run/netsight-vpn/openvpn.pid ] || ! kill -0 "$(cat /run/netsight-vpn/openvpn.pid)" 2>/dev/null; then
        echo "[netsight-vpn] OpenVPN gagal hidup sesudah bootstrap." >&2
        python3 /usr/local/bin/agent.py --mark-error || true
        exit 1
    fi
fi

# Re-apply remote subnet routes once tun0 is up
python3 /usr/local/bin/agent.py --sync-routes
python3 /usr/local/bin/agent.py --mark-ready

echo "[netsight-vpn] Ready: Unix Socket Control API (/run/netsight-vpn/agent.sock)"
wait "$AGENT_PID"
