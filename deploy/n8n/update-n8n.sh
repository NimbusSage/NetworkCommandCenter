#!/usr/bin/env bash
#
# Update n8n with a full backup, health check and automatic rollback.
#
# Usage:
#   sudo ./deploy/n8n/update-n8n.sh              # update to the pinned default version
#   sudo ./deploy/n8n/update-n8n.sh 2.50.15      # update to a specific pinned version
#
set -euo pipefail

# One update at a time (timer and manual update.sh can overlap).
mkdir -p /run/lock
exec 9>/run/lock/ncc-n8n-update.lock
if ! flock -n 9; then
    echo "[INFO] Another n8n update is already running; skipping."
    exit 0
fi

DEFAULT_N8N_VERSION="2.50.15"
TARGET="${1:-${N8N_VERSION:-$DEFAULT_N8N_VERSION}}"
N8N_USER="n8n"
N8N_HOME="/var/lib/n8n"
N8N_ENV_FILE="/etc/n8n/n8n.env"
VERSION_FILE="${N8N_HOME}/.ncc-n8n-version"
BACKUP_ROOT="/var/backups/ncc-n8n"
STAMP="$(date +%Y%m%d-%H%M%S)"
BACKUP_DIR="${BACKUP_ROOT}/${STAMP}"

info()  { echo "[INFO] $1"; }
ok()    { echo "[ OK ] $1"; }
warn()  { echo "[WARN] $1"; }
fatal() { echo "[ERR ] $1"; exit 1; }

[[ "$TARGET" =~ ^[0-9A-Za-z][0-9A-Za-z._-]{0,63}$ ]] || fatal "Invalid n8n version: ${TARGET}"
[[ $EUID -eq 0 ]] || fatal "Run as root (sudo)."
systemctl list-unit-files ncc-n8n.service 2>/dev/null | grep -q '^ncc-n8n.service' || fatal "ncc-n8n service is not installed."
[[ -f "$N8N_ENV_FILE" ]] || fatal "Missing ${N8N_ENV_FILE}."

OLD_VERSION="$(cat "$VERSION_FILE" 2>/dev/null || true)"
if [[ -z "$OLD_VERSION" ]]; then
    OLD_VERSION="$(npm ls -g n8n --depth=0 2>/dev/null | awk '/n8n@/{print $2}' | sed 's/.*@//' || true)"
fi

wait_health() {
    for _ in $(seq 1 60); do
        if curl -fsS --max-time 2 http://127.0.0.1:5678/healthz >/dev/null 2>&1; then
            return 0
        fi
        sleep 2
    done
    return 1
}

# Low-priority, bounded native build so an update cannot starve the container.
install_n8n_pkg() {
    local spec="$1"
    local -a runner=()
    command -v ionice >/dev/null 2>&1 && runner+=(ionice -c 2 -n 7)
    command -v nice >/dev/null 2>&1 && runner+=(nice -n 10)
    JOBS="${JOBS:-2}" NODE_OPTIONS="${NODE_OPTIONS:---max-old-space-size=4096}" \
        timeout 1800 "${runner[@]}" npm install -g --no-audit --no-fund "$spec" >/dev/null
}

info "Backing up n8n data to ${BACKUP_DIR}..."
install -d -m 0700 -o root -g root "$BACKUP_DIR"
systemctl stop ncc-n8n || true
if [[ -d "${N8N_HOME}/.n8n" ]]; then
    cp -a "${N8N_HOME}/.n8n" "${BACKUP_DIR}/.n8n"
fi
cp -a "$N8N_ENV_FILE" "${BACKUP_DIR}/n8n.env"
cp -a "$VERSION_FILE" "${BACKUP_DIR}/version" 2>/dev/null || true
chmod -R go-rwx "$BACKUP_DIR"
ok "Backup complete"

info "Installing n8n@${TARGET}..."
if ! install_n8n_pkg "n8n@${TARGET}"; then
    warn "npm install failed. Starting the previous version."
    systemctl start ncc-n8n || true
    fatal "Update failed before restart. No changes were made to data."
fi

systemctl start ncc-n8n
if wait_health; then
    NEW_VERSION="$(npm ls -g n8n --depth=0 2>/dev/null | awk '/n8n@/{print $2}' | sed 's/.*@//' || true)"
    echo "$NEW_VERSION" > "$VERSION_FILE"
    chown "$N8N_USER:$N8N_USER" "$VERSION_FILE" 2>/dev/null || true
    ok "n8n ${NEW_VERSION:-$TARGET} is healthy"
    ls -1dt "${BACKUP_ROOT}"/*/ 2>/dev/null | tail -n +6 | xargs rm -rf 2>/dev/null || true
    exit 0
fi

warn "New version failed the health check. Rolling back..."
systemctl stop ncc-n8n || true
if [[ -n "$OLD_VERSION" ]]; then
    install_n8n_pkg "n8n@${OLD_VERSION}" || warn "Could not reinstall ${OLD_VERSION}."
fi
rm -rf "${N8N_HOME}/.n8n"
if [[ -d "${BACKUP_DIR}/.n8n" ]]; then
    cp -a "${BACKUP_DIR}/.n8n" "${N8N_HOME}/.n8n"
    chown -R "$N8N_USER:$N8N_USER" "${N8N_HOME}/.n8n"
fi
systemctl start ncc-n8n || true
if wait_health; then
    warn "Rolled back to ${OLD_VERSION:-previous version}. Data restored from ${BACKUP_DIR}."
else
    warn "Rollback service did not answer /healthz. Check: journalctl -u ncc-n8n -n 80"
fi
exit 1
