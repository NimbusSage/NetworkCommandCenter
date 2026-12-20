#!/usr/bin/env bash
#
# Install or reinstall a native n8n service for NetworkCommandCenter.
# No Docker: Node.js + npm n8n under a dedicated `n8n` system user and a
# hardened systemd unit. Environment secrets live in /etc/n8n/n8n.env (640).
#
# Usage (called by install.sh or standalone):
#   sudo N8N_DOMAIN=n8n.example.com ./deploy/n8n/install-n8n.sh
# Optional env:
#   N8N_VERSION=2.50.15       npm version to install (pin a version explicitly)
#   N8N_ENCRYPTION_KEY=...    reuse a key (otherwise generated on first install)
#   N8N_FORCE=1               rewrite /etc/n8n/n8n.env even if present
#   NCC_N8N_AUTO_UPDATE=1     enable the weekly automatic update timer (off by default)
#   NCC_INSTALL_DIR=/var/www/ncc
#   NCC_WEB_USER=www-data                   web user allowed to run the n8n config helper
#   NCC_ORIGIN=https://ncc.example.com:9443  private editor origin (default: https://$NCC_DOMAIN:9443)
#   NCC_DOMAIN=ncc.example.com              NCC hostname, used to build the editor origin
#   N8N_EDITOR_PORT=9443                     private editor port
#   NCC_TLS=none                             set when NCC runs plain HTTP
#
set -euo pipefail

N8N_DOMAIN="${N8N_DOMAIN:-}"
N8N_VERSION="${N8N_VERSION:-2.50.15}"
INSTALL_DIR="${NCC_INSTALL_DIR:-/var/www/ncc}"
N8N_EDITOR_PORT="${N8N_EDITOR_PORT:-9443}"
N8N_USER="n8n"
N8N_HOME="/var/lib/n8n"
N8N_CONF_DIR="/etc/n8n"
N8N_ENV_FILE="${N8N_CONF_DIR}/n8n.env"
N8N_VERSION_FILE="${N8N_HOME}/.ncc-n8n-version"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

info()  { echo "[INFO] $1"; }
ok()    { echo "[ OK ] $1"; }
warn()  { echo "[WARN] $1"; }
fatal() { echo "[ERR ] $1"; exit 1; }

[[ $EUID -eq 0 ]] || fatal "Run as root (sudo)."
[[ -n "$N8N_DOMAIN" ]] || fatal "Set N8N_DOMAIN (for example n8n.example.com)."
[[ "$N8N_DOMAIN" =~ ^[A-Za-z0-9.-]+$ ]] || fatal "N8N_DOMAIN looks invalid."

# The n8n editor is served only on the private NCC origin (same host as NCC,
# separate port). The public n8n hostname is used only for webhooks/forms.
NCC_ORIGIN="${NCC_ORIGIN:-}"
if [[ -z "$NCC_ORIGIN" ]]; then
    if [[ -n "${NCC_DOMAIN:-}" ]]; then
        if [[ "${NCC_TLS:-}" == "none" ]]; then
            NCC_ORIGIN="http://${NCC_DOMAIN}:${N8N_EDITOR_PORT}"
        else
            NCC_ORIGIN="https://${NCC_DOMAIN}:${N8N_EDITOR_PORT}"
        fi
    else
        NCC_ORIGIN="https://${N8N_DOMAIN}"
    fi
fi
NCC_ORIGIN="${NCC_ORIGIN%/}"
[[ "$NCC_ORIGIN" =~ ^https?://[^/]+$ ]] || fatal "NCC_ORIGIN must look like https://host:port"
NCC_SCHEME="${NCC_ORIGIN%%://*}"
NCC_HOST="${NCC_ORIGIN#*://}"
NCC_HOST="${NCC_HOST%%/*}"
NCC_HOST="${NCC_HOST%%:*}"
NCC_SECURE_COOKIE="true"
if [[ "$NCC_SCHEME" == "http" ]]; then
    NCC_SECURE_COOKIE="false"
fi

# ── Node.js ──────────────────────────────────────────────────────────────────
node_major() { node -v 2>/dev/null | sed -E 's/^v([0-9]+).*/\1/' || echo 0; }
if [[ "$(node_major)" -lt 24 ]]; then
    info "Installing Node.js 24 LTS..."
    if command -v apt-get &>/dev/null; then
        apt-get install -y -qq curl ca-certificates gnupg >/dev/null
        _ns_tmp="$(mktemp)"
        if ! curl -fsSL https://deb.nodesource.com/setup_24.x -o "$_ns_tmp"; then
            rm -f "$_ns_tmp"
            fatal "Could not download the NodeSource setup script."
        fi
        bash "$_ns_tmp" >/dev/null
        rm -f "$_ns_tmp"
        apt-get install -y -qq nodejs >/dev/null
    elif command -v dnf &>/dev/null; then
        _ns_tmp="$(mktemp)"
        if ! curl -fsSL https://rpm.nodesource.com/setup_24.x -o "$_ns_tmp"; then
            rm -f "$_ns_tmp"
            fatal "Could not download the NodeSource setup script."
        fi
        bash "$_ns_tmp" >/dev/null
        rm -f "$_ns_tmp"
        dnf install -y -q nodejs >/dev/null
    else
        fatal "Install Node.js 24+ and re-run."
    fi
fi
ok "Node.js $(node -v), npm $(npm -v)"

# n8n builds a native module on install; make sure the compiler and Python exist.
if ! command -v make &>/dev/null || ! command -v g++ &>/dev/null || ! command -v python3 &>/dev/null; then
    info "Installing build tools for n8n..."
    if command -v apt-get &>/dev/null; then
        apt-get install -y -qq build-essential python3 >/dev/null
    elif command -v dnf &>/dev/null; then
        dnf install -y -q make gcc-c++ python3 >/dev/null
    elif command -v yum &>/dev/null; then
        yum install -y -q make gcc-c++ python3 >/dev/null
    else
        fatal "Install make, g++ and python3, then re-run."
    fi
fi

# ── Service user + directories ───────────────────────────────────────────────
if ! id "$N8N_USER" &>/dev/null; then
    useradd --system --home-dir "$N8N_HOME" --shell /usr/sbin/nologin "$N8N_USER"
fi
install -d -m 0750 -o "$N8N_USER" -g "$N8N_USER" "$N8N_HOME"
install -d -m 0750 -o "$N8N_USER" -g "$N8N_USER" /var/log/n8n
install -d -m 0750 -o root -g "$N8N_USER" "$N8N_CONF_DIR"

# ── Server config helper (Integrations -> n8n tab) ───────────────────────────
# The web user may apply allowlisted n8n server settings (SMTP, safe runtime
# options) only through this root-owned helper and one narrow sudo rule.
NCC_WEB_USER="${NCC_WEB_USER:-www-data}"
[[ "$NCC_WEB_USER" =~ ^[a-z_][a-z0-9_-]*$ ]] || fatal "NCC_WEB_USER looks invalid."
if [[ -f "$SCRIPT_DIR/ncc-n8n-config" ]]; then
    install -m 0755 -o root -g root "$SCRIPT_DIR/ncc-n8n-config" /usr/local/bin/ncc-n8n-config
    install -d -m 0755 -o root -g root /usr/local/lib/ncc
    install -m 0644 -o root -g root "${SCRIPT_DIR}/n8n-settings.json" /usr/local/lib/ncc/n8n-settings.json
    if ! command -v sudo &>/dev/null; then
        info "Installing sudo for the n8n config helper..."
        if command -v apt-get &>/dev/null; then
            apt-get update -qq >/dev/null 2>&1 || true
            apt-get install -y -qq sudo >/dev/null 2>&1 || true
        elif command -v dnf &>/dev/null; then
            dnf install -y -q sudo >/dev/null 2>&1 || true
        elif command -v yum &>/dev/null; then
            yum install -y -q sudo >/dev/null 2>&1 || true
        fi
    fi
    if command -v sudo &>/dev/null; then
        _sudo_tmp="$(mktemp)"
        printf '# NetworkCommandCenter: allow the web user to apply allowlisted n8n server settings.\n%s ALL=(root) NOPASSWD: /usr/local/bin/ncc-n8n-config ""\n' "$NCC_WEB_USER" > "$_sudo_tmp"
        if command -v visudo &>/dev/null && ! visudo -cf "$_sudo_tmp" >/dev/null 2>&1; then
            rm -f "$_sudo_tmp"
            warn "Could not validate the sudoers rule for ncc-n8n-config; the Integrations n8n tab cannot apply settings."
        else
            install -d -m 0750 /etc/sudoers.d
            install -m 0440 -o root -g root "$_sudo_tmp" /etc/sudoers.d/ncc-n8n-config
            rm -f "$_sudo_tmp"
            ok "Installed n8n config helper and sudo rule"
        fi
    else
        warn "sudo is not available; install sudo to enable the Integrations n8n tab."
    fi
fi

# ── Environment file ─────────────────────────────────────────────────────────
if [[ ! -f "$N8N_ENV_FILE" || "${N8N_FORCE:-0}" == "1" ]]; then
    KEY="${N8N_ENCRYPTION_KEY:-$(openssl rand -hex 32)}"
    tmp=$(mktemp)
    sed -e "s|__N8N_DOMAIN__|${N8N_DOMAIN}|g" \
        -e "s|__NCC_HOST__|${NCC_HOST}|g" \
        -e "s|__NCC_SCHEME__|${NCC_SCHEME}|g" \
        -e "s|__NCC_EDITOR_ORIGIN__|${NCC_ORIGIN}|g" \
        -e "s|__NCC_SECURE_COOKIE__|${NCC_SECURE_COOKIE}|g" \
        -e "s|__N8N_ENCRYPTION_KEY__|${KEY}|g" \
        "$SCRIPT_DIR/n8n.env.template" > "$tmp"
    install -m 0640 -o root -g "$N8N_USER" "$tmp" "$N8N_ENV_FILE"
    rm -f "$tmp"
    ok "Wrote ${N8N_ENV_FILE} (mode 640)"
else
    ok "Keeping existing ${N8N_ENV_FILE}"
fi

# ── Install n8n natively with npm ────────────────────────────────────────────
info "Installing n8n@${N8N_VERSION} globally..."
# Keep the native build from starving the host or the container: lower CPU/IO
# priority, cap the Node heap and limit compiler jobs.
if command -v ionice &>/dev/null; then
    JOBS="${JOBS:-2}" NODE_OPTIONS="${NODE_OPTIONS:---max-old-space-size=6144}" \
        nice -n 10 ionice -c 2 -n 7 npm install -g --no-audit --no-fund "n8n@${N8N_VERSION}" >/dev/null
else
    JOBS="${JOBS:-2}" NODE_OPTIONS="${NODE_OPTIONS:---max-old-space-size=6144}" \
        nice -n 10 npm install -g --no-audit --no-fund "n8n@${N8N_VERSION}" >/dev/null
fi
N8N_BIN="$(command -v n8n || true)"
[[ -n "$N8N_BIN" ]] || fatal "n8n binary not found after npm install."
ok "n8n installed at ${N8N_BIN}"
npm ls -g n8n --depth=0 2>/dev/null | awk '/n8n@/{print $2}' | sed 's/.*@//' > "$N8N_VERSION_FILE" || true
chown "$N8N_USER:$N8N_USER" "$N8N_VERSION_FILE" 2>/dev/null || true
chmod 0640 "$N8N_VERSION_FILE" 2>/dev/null || true

# ── systemd unit ─────────────────────────────────────────────────────────────
install -m 0644 "$SCRIPT_DIR/ncc-n8n.service" /etc/systemd/system/ncc-n8n.service
if [[ -f "$SCRIPT_DIR/ncc-n8n-update.service" && -f "$SCRIPT_DIR/ncc-n8n-update.timer" ]]; then
    sed "s|__INSTALL_DIR__|${INSTALL_DIR}|g" "$SCRIPT_DIR/ncc-n8n-update.service" \
        > /etc/systemd/system/ncc-n8n-update.service
    install -m 0644 "$SCRIPT_DIR/ncc-n8n-update.timer" /etc/systemd/system/ncc-n8n-update.timer
    chmod 644 /etc/systemd/system/ncc-n8n-update.service
    if [[ "${NCC_N8N_AUTO_UPDATE:-0}" == "1" ]]; then
        systemctl enable --now ncc-n8n-update.timer >/dev/null 2>&1 || warn "Could not enable automatic n8n updates."
        ok "Weekly automatic n8n updates enabled (ncc-n8n-update.timer)"
    else
        systemctl disable --now ncc-n8n-update.timer >/dev/null 2>&1 || true
        ok "Automatic n8n updates are off (enable with NCC_N8N_AUTO_UPDATE=1)"
    fi
fi
systemctl daemon-reload
systemctl enable ncc-n8n >/dev/null 2>&1 || true
systemctl restart ncc-n8n

# ── Wait for health ──────────────────────────────────────────────────────────
for _ in $(seq 1 60); do
    if curl -fsS --max-time 2 http://127.0.0.1:5678/healthz >/dev/null 2>&1; then
        ok "n8n is running on 127.0.0.1:5678"
        exit 0
    fi
    sleep 2
done
warn "n8n did not answer /healthz yet. Check: journalctl -u ncc-n8n -n 50"
exit 1
