#!/bin/sh
set -eu
src="${NETSIGHT_CADDY_SRC:-/etc/caddy/Caddyfile}"
dst="${NETSIGHT_CADDY_DST:-/tmp/Caddyfile.runtime}"
cp "$src" "$dst"
if [ -n "${NETSIGHT_DOMAIN:-}" ]; then
  case "$NETSIGHT_DOMAIN" in
    *[!A-Za-z0-9.-]*|.*|*..*|*-.*|*.-*|*.)
      echo "NETSIGHT_DOMAIN tidak valid" >&2; exit 1 ;;
    *[!0-9.]*)
      : ;; # ada huruf: nama domain, bukan IP
    *)
      echo "NETSIGHT_DOMAIN tidak boleh berupa alamat IP; gunakan nama domain untuk HTTPS" >&2; exit 1 ;;
  esac
  case "$NETSIGHT_DOMAIN" in
    *.*) : ;;
    *) echo "NETSIGHT_DOMAIN tidak valid" >&2; exit 1 ;;
  esac
  if [ -n "${NETSIGHT_ACME_EMAIL:-}" ]; then
    case "$NETSIGHT_ACME_EMAIL" in
      *[!A-Za-z0-9@._%+-]*|*@*@*|@*|*@|*..*)
        echo "NETSIGHT_ACME_EMAIL tidak valid" >&2; exit 1 ;;
      *@*.*) : ;;
      *) echo "NETSIGHT_ACME_EMAIL tidak valid" >&2; exit 1 ;;
    esac
  fi
  # Buang blok fallback :80 (penanda netsight-http-fallback sampai kurung
  # tutupnya) supaya HTTP tidak lagi melayani aplikasi secara plaintext.
  awk '
    /netsight-http-fallback/ { skip = 1 }
    skip && /^}/ { skip = 0; next }
    !skip { print }
  ' "$dst" > "$dst.tmp"
  mv "$dst.tmp" "$dst"
  {
    printf '\n:80 {\n'
    printf '    import netsight_log\n'
    printf '    @health path /up\n'
    printf '    handle @health {\n        import netsight_web\n    }\n'
    printf '    handle {\n        redir https://%s{uri} permanent\n    }\n' "$NETSIGHT_DOMAIN"
    printf '}\n'
    if [ -n "${NETSIGHT_ACME_EMAIL:-}" ]; then
      printf '\n%s {\n    tls %s\n    import netsight_web\n    import netsight_log\n}\n' "$NETSIGHT_DOMAIN" "$NETSIGHT_ACME_EMAIL"
    else
      printf '\n%s {\n    import netsight_web\n    import netsight_log\n}\n' "$NETSIGHT_DOMAIN"
    fi
  } >> "$dst"
else
  echo "PERINGATAN: NETSIGHT_DOMAIN kosong, panel dilayani HTTP plaintext tanpa enkripsi." >&2
fi
if [ "${NETSIGHT_CADDY_RENDER_ONLY:-}" = "1" ]; then
  cat "$dst"
  exit 0
fi
exec caddy run --config "$dst" --adapter caddyfile
