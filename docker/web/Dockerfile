# =============================================================================
# NETSIGHT Web Image (Caddy 2 + Immutable Compiled Frontend Assets)
# =============================================================================
# Build from repo root after `npm run build`:
#   docker build -f docker/web/Dockerfile --build-arg APP_VERSION=1.9.0 -t netsight-web:1.9.0 .
FROM caddy:2.11.9-alpine@sha256:003a97808e781aa9f7e75cc2f43d34d461099031faf5e20faefb9f61126836f0

ARG APP_VERSION=1.9.0

LABEL maintainer="NETSIGHT Team"
LABEL version="${APP_VERSION}"
LABEL org.opencontainers.image.version="${APP_VERSION}"
LABEL description="Netsight Web Server (Caddy 2 + Static Public Assets)"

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
