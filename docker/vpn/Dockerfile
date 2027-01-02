FROM alpine:3.25@sha256:deacde40308b959536d03736c06b3d40e090189155a25fe244ec5c606cf9dc2e

ARG VPN_VERSION=1.0.0

LABEL maintainer="NETSIGHT Team"
LABEL version="${VPN_VERSION}"
LABEL org.opencontainers.image.version="${VPN_VERSION}"
LABEL description="Netsight Built-in Dual-Engine VPN (WireGuard ROS v7 + OpenVPN TCP ROS v6)"

ENV VPN_VERSION="${VPN_VERSION}"

RUN apk upgrade --no-cache \
    && apk add --no-cache \
    wireguard-tools \
    openvpn \
    openssl \
    iptables \
    iproute2 \
    python3 \
    bash

COPY entrypoint.sh /usr/local/bin/entrypoint.sh
COPY agent.py /usr/local/bin/agent.py
COPY ovpn-auth.py /usr/local/bin/ovpn-auth.py

# Normalize CRLF -> LF so Windows checkouts always run cleanly on Linux
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh /usr/local/bin/agent.py /usr/local/bin/ovpn-auth.py \
    && chmod +x /usr/local/bin/entrypoint.sh /usr/local/bin/agent.py /usr/local/bin/ovpn-auth.py

RUN mkdir -p /data/wg /data/ovpn/pki /data/ovpn/ccd /run/netsight-vpn

VOLUME ["/data", "/run/netsight-vpn"]

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
