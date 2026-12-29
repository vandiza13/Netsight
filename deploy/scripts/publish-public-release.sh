#!/bin/bash
set -euo pipefail
# Sync one verified GitHub Release to install-netsight.vandiza.com on Vandiza Lab.
# Usage: deploy/scripts/publish-public-release.sh 1.10.0
VERSION="${1:?version required, example 1.10.0}"
VERSION="${VERSION#v}"
HOST="${NETSIGHT_DIST_HOST:-friday@43.157.197.81}"
ssh "$HOST" 'bash -s' -- "$VERSION" <<'REMOTE'
set -euo pipefail
VERSION="$1"
STAGE="$(mktemp -d /tmp/netsight-release.XXXXXX)"
trap 'rm -rf "$STAGE"' EXIT
cd "$STAGE"
for f in latest.json release-manifest.json SHA256SUMS "netsight-bundle-${VERSION}.tar.zst" netsight-ctl netsight-updater.py compose.base.yml env.defaults compose.override.example.yml mongo-init.js install.sh; do
  curl -fsSL --retry 3 -o "$f" "https://github.com/vandiza13/Netsight/releases/download/v${VERSION}/$f"
done
sha256sum -c SHA256SUMS
sudo cp latest.json release-manifest.json SHA256SUMS "netsight-bundle-${VERSION}.tar.zst" netsight-ctl netsight-updater.py compose.base.yml env.defaults compose.override.example.yml mongo-init.js install.sh /var/www/install-netsight/
sudo chown -R netsight-deploy:netsight-deploy /var/www/install-netsight
sudo chmod 755 /var/www/install-netsight
sudo chmod 644 /var/www/install-netsight/*
cd /var/www/install-netsight && sha256sum -c SHA256SUMS
REMOTE
curl -fsSL https://install-netsight.vandiza.com/latest.json
