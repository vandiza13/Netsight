# =============================================================================
# NETSIGHT Web Image (Caddy 2 + Immutable Compiled Frontend Assets)
# =============================================================================
# Build from repo root after `npm run build`:
#   docker build -f docker/web/Dockerfile --build-arg APP_VERSION=1.9.0 -t netsight-web:1.9.0 .
FROM golang:1.27.5-alpine@sha256:8a75a689dd0c842764e6df05ff6d8a06fd2c2824f3668352f747bef28e6b39fa AS caddy-builder

RUN apk add --no-cache git \
    && go install github.com/caddyserver/xcaddy/cmd/xcaddy@v0.4.7 \
    && xcaddy build v2.11.9 \
        --with golang.org/x/net/http2@v0.64.0 \
        --with github.com/klauspost/compress@v1.20.2 \
        --output /usr/bin/caddy

FROM alpine:3.25@sha256:deacde40308b959536d03736c06b3d40e090189155a25fe244ec5c606cf9dc2e

ARG APP_VERSION=1.9.0

LABEL maintainer="NETSIGHT Team"
LABEL version="${APP_VERSION}"
LABEL org.opencontainers.image.version="${APP_VERSION}"
LABEL description="Netsight Web Server (Caddy 2 + Static Public Assets)"

RUN apk upgrade --no-cache \
    && apk add --no-cache ca-certificates mailcap

COPY --from=caddy-builder /usr/bin/caddy /usr/bin/caddy

ENV APP_VERSION="${APP_VERSION}" \
    PHP_UPSTREAM="app:9000" \
    GENIEACS_CWMP_UPSTREAM="genieacs:7547"

COPY Caddyfile /etc/caddy/Caddyfile
COPY docker/web/entrypoint.sh /usr/local/bin/netsight-web-entrypoint
COPY public/ /var/www/html/public/

# Normalize line endings & ensure no dev/debug artifacts ever land in web root
RUN sed -i 's/\r$//' /etc/caddy/Caddyfile \
    && rm -f /var/www/html/public/hot /var/www/html/public/test_snmp.php \
    && chmod +x /usr/local/bin/netsight-web-entrypoint \
    && chmod -R a+rX /var/www/html/public

ENTRYPOINT ["/usr/local/bin/netsight-web-entrypoint"]
