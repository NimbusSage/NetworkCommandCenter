#!/bin/sh
# Install a renewed certificate where Caddy can read it, then reload Caddy.
#
# Install as /usr/local/sbin/ncc-cert-deploy.sh (root, mode 0755) and pass it to
# certbot as --deploy-hook. certbot sets RENEWED_LINEAGE for the hook.
#
# Env overrides:
#   NCC_CERT_DIR      target directory (default /etc/caddy/ncc-certs)
#   NCC_CADDY_GROUP   group that may read the key (default caddy)
#   NCC_CADDY_SERVICE systemd unit to reload (default caddy)
set -eu

CERT_DIR="${NCC_CERT_DIR:-/etc/caddy/ncc-certs}"
CADDY_GROUP="${NCC_CADDY_GROUP:-caddy}"
CADDY_SERVICE="${NCC_CADDY_SERVICE:-caddy}"
LINEAGE="${RENEWED_LINEAGE:?RENEWED_LINEAGE is set by certbot}"

install -d -m 0750 -o root -g "$CADDY_GROUP" "$CERT_DIR"
install -m 0644 "$LINEAGE/fullchain.pem" "$CERT_DIR/fullchain.pem"
install -m 0640 -o root -g "$CADDY_GROUP" "$LINEAGE/privkey.pem" "$CERT_DIR/privkey.pem"
systemctl reload "$CADDY_SERVICE"
