#!/usr/bin/env bash
set -euo pipefail

echo "[netsight-vpn] Bootstrapping Dual-Engine VPN (WireGuard ROS v7 + OpenVPN TCP ROS v6)..."

# Ensure /dev/net/tun exists for OpenVPN
mkdir -p /dev/net
if [ ! -c /dev/net/tun ]; then
    mknod /dev/net/tun c 10 200 || true
    chmod 666 /dev/net/tun || true
fi

# Enable IPv4 forwarding on host network namespace
sysctl -w net.ipv4.ip_forward=1 >/dev/null 2>&1 || true

# Bootstrap keys, PKI, configs, wg0 interface, iptables isolation & saved routes
python3 /usr/local/bin/agent.py --bootstrap

# Start OpenVPN server (ROS v6 compatible TCP engine) in background
if [ -f /data/ovpn/server.conf ]; then
    echo "[netsight-vpn] Starting OpenVPN TCP engine (ROS v6)..."
    openvpn --config /data/ovpn/server.conf --writepid /run/netsight-vpn/openvpn.pid --daemon
    sleep 1
fi

# Re-apply remote subnet routes once tun0 is up
python3 /usr/local/bin/agent.py --sync-routes

echo "[netsight-vpn] Starting Unix Socket Control API (/run/netsight-vpn/agent.sock)..."
exec python3 /usr/local/bin/agent.py --serve
