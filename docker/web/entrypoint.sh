#!/bin/sh
set -eu
src=/etc/caddy/Caddyfile
dst=/tmp/Caddyfile.runtime
cp "$src" "$dst"
if [ -n "${NETSIGHT_DOMAIN:-}" ]; then
  case "$NETSIGHT_DOMAIN" in
    *[!A-Za-z0-9.-]*|.*|*..*|*-.*|*.-*) echo "NETSIGHT_DOMAIN tidak valid" >&2; exit 1 ;;
  esac
  {
    if [ -n "${NETSIGHT_ACME_EMAIL:-}" ]; then
      printf '\n%s {\n    tls %s\n    import netsight_web\n}\n' "$NETSIGHT_DOMAIN" "$NETSIGHT_ACME_EMAIL"
    else
      printf '\n%s {\n    import netsight_web\n}\n' "$NETSIGHT_DOMAIN"
    fi
  } >> "$dst"
fi
exec caddy run --config "$dst" --adapter caddyfile
