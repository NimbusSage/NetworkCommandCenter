#!/usr/bin/env bash
#
# NetworkCommandCenter - Installation Script
# Deploys NCC to a LEMP (Linux, Nginx, PHP, SQLite) stack
#
# Usage:
#   sudo ./install.sh                         # Install with defaults
#   sudo NCC_INSTALL_DIR=/opt/ncc ./install.sh # Custom install path
#

set -euo pipefail

# ---- Configuration ----
INSTALL_DIR="${NCC_INSTALL_DIR:-/var/www/ncc}"
PHP_VERSION=""
PKG_MANAGER=""

# ---- Colors ----
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
CYAN='\033[0;36m'
BOLD='\033[1m'
NC='\033[0m'

info()    { echo -e "${CYAN}[INFO]${NC} $1"; }
success() { echo -e "${GREEN}[ OK ]${NC} $1"; }
warn()    { echo -e "${YELLOW}[WARN]${NC} $1"; }
err()     { echo -e "${RED}[ERR]${NC}  $1"; }
fatal()   { echo -e "${RED}[ERR]${NC}  $1"; exit 1; }

ask_yn() {
    local prompt="$1" default="${2:-n}"
    if [[ "$default" == "y" ]]; then
        read -rp "$(echo -e "${CYAN}[????]${NC} ${prompt} [Y/n]: ")" answer
        [[ -z "$answer" || "$answer" =~ ^[Yy] ]]
    else
        read -rp "$(echo -e "${CYAN}[????]${NC} ${prompt} [y/N]: ")" answer
        [[ "$answer" =~ ^[Yy] ]]
    fi
}

# ---- Root check ----
if [[ $EUID -ne 0 ]]; then
    fatal "This script must be run as root (use sudo)."
fi

echo ""
echo -e "${CYAN}========================================${NC}"
echo -e "${CYAN}  Network Command Center - Installer${NC}"
echo -e "${CYAN}========================================${NC}"
echo ""

# ---- Detect package manager ----
detect_pkg_manager() {
    if command -v apt-get &>/dev/null; then
        PKG_MANAGER="apt"
    elif command -v dnf &>/dev/null; then
        PKG_MANAGER="dnf"
    elif command -v yum &>/dev/null; then
        PKG_MANAGER="yum"
    elif command -v pacman &>/dev/null; then
        PKG_MANAGER="pacman"
    else
        PKG_MANAGER="unknown"
    fi
}

install_packages() {
    local packages=("$@")
    case "$PKG_MANAGER" in
        apt)
            apt-get update -qq
            apt-get install -y -qq "${packages[@]}"
            ;;
        dnf)
            dnf install -y -q "${packages[@]}"
            ;;
        yum)
            yum install -y -q "${packages[@]}"
            ;;
        pacman)
            pacman -S --noconfirm "${packages[@]}"
            ;;
        *)
            fatal "Unknown package manager. Please install manually: ${packages[*]}"
            ;;
    esac
}

# Map generic package names to distro-specific ones
pkg_name() {
    local generic="$1"
    case "$PKG_MANAGER" in
        apt)
            case "$generic" in
                nginx)           echo "nginx" ;;
                php-fpm)         echo "php-fpm php-cli" ;;
                php-sqlite3)     echo "php-sqlite3" ;;
                php-mbstring)    echo "php-mbstring" ;;
                php-openssl)     echo "php-common" ;; # openssl is in php-common on Debian
                php-xml)         echo "php-xml" ;;
                php-curl)        echo "php-curl" ;;
                php-zip)         echo "php-zip" ;;
                unzip)           echo "unzip" ;;
            esac
            ;;
        dnf|yum)
            case "$generic" in
                nginx)           echo "nginx" ;;
                php-fpm)         echo "php-fpm php-cli" ;;
                php-sqlite3)     echo "php-pdo" ;;     # sqlite3 via PDO on RHEL
                php-mbstring)    echo "php-mbstring" ;;
                php-openssl)     echo "php-common" ;;
                php-xml)         echo "php-xml" ;;
                php-curl)        echo "php-curl" ;;
                php-zip)         echo "php-zip" ;;
                unzip)           echo "unzip" ;;
            esac
            ;;
        pacman)
            case "$generic" in
                nginx)           echo "nginx" ;;
                php-fpm)         echo "php-fpm" ;;
                php-sqlite3)     echo "php-sqlite" ;;
                php-mbstring)    echo "php" ;;
                php-openssl)     echo "php" ;;
                php-xml)         echo "php" ;;
                php-curl)        echo "php" ;;
                php-zip)         echo "php" ;;
                unzip)           echo "unzip" ;;
            esac
            ;;
        *)  echo "$generic" ;;
    esac
}

detect_pkg_manager

# ---- Check / install Caddy (HTTPS reverse proxy) ----
check_caddy() {
    if command -v caddy &>/dev/null; then
        success "Caddy detected ($(caddy version 2>/dev/null | head -1))"
        return 0
    fi
    warn "Caddy is not installed."
    if [[ "$PKG_MANAGER" == "unknown" ]]; then
        fatal "Install Caddy manually (https://caddyserver.com/docs/install) and re-run."
    fi
    if ! ask_yn "Install Caddy (automatic HTTPS reverse proxy) now?" "y"; then
        fatal "Caddy is required for HTTPS and the n8n / collab proxy."
    fi
    info "Installing Caddy..."
    case "$PKG_MANAGER" in
        apt)
            apt-get install -y -qq debian-keyring debian-archive-keyring apt-transport-https curl gnupg >/dev/null
            curl -1sLf 'https://dl.cloudsmith.io/public/caddy/stable/gpg.key' \
                | gpg --dearmor --yes -o /usr/share/keyrings/caddy-stable-archive-keyring.gpg
            curl -1sLf 'https://dl.cloudsmith.io/public/caddy/stable/debian.deb.txt' \
                > /etc/apt/sources.list.d/caddy-stable.list
            apt-get update -qq
            apt-get install -y -qq caddy >/dev/null
            ;;
        dnf)
            dnf install -y -q 'dnf-command(copr)' >/dev/null
            dnf copr enable -y @caddy/caddy >/dev/null
            dnf install -y -q caddy >/dev/null
            ;;
        yum)
            yum install -y -q epel-release >/dev/null 2>&1 || true
            yum install -y -q 'dnf-command(copr)' >/dev/null 2>&1 || true
            dnf copr enable -y @caddy/caddy >/dev/null 2>&1 || true
            yum install -y -q caddy >/dev/null
            ;;
        pacman)
            pacman -S --noconfirm caddy >/dev/null
            ;;
    esac
    command -v caddy &>/dev/null || fatal "Caddy install failed. Install it manually and re-run."
    success "Caddy installed"
}

# ---- Check / install git ----
check_git() {
    if command -v git &>/dev/null; then
        success "git detected ($(git --version))"
        return 0
    fi
    warn "git is not installed (required for script history)."
    if [[ "$PKG_MANAGER" != "unknown" ]] && ask_yn "Install git now?" "y"; then
        install_packages git
        success "git installed"
    else
        fatal "git is required. Install it and re-run."
    fi
}

# ---- Check / install Node.js (for the collab editor and n8n) ----
check_node() {
    local major=0
    if command -v node &>/dev/null; then
        major=$(node -v | sed -E 's/^v([0-9]+).*/\1/')
    fi
    if [[ "$major" -ge 24 ]]; then
        success "Node.js $(node -v) detected"
        return 0
    fi
    warn "Node.js 24+ is required for the collaborative editor and n8n."
    if [[ "$PKG_MANAGER" == "unknown" ]]; then
        fatal "Install Node.js 24 LTS and re-run."
    fi
    if ! ask_yn "Install Node.js 24 LTS now?" "y"; then
        fatal "Node.js 24+ is required."
    fi
    info "Installing Node.js 24 LTS..."
    case "$PKG_MANAGER" in
        apt)
            apt-get install -y -qq curl ca-certificates gnupg >/dev/null
            _ns_tmp="$(mktemp)"
            if ! curl -fsSL https://deb.nodesource.com/setup_24.x -o "$_ns_tmp"; then
                rm -f "$_ns_tmp"
                fatal "Could not download the NodeSource setup script."
            fi
            bash "$_ns_tmp" >/dev/null
            rm -f "$_ns_tmp"
            apt-get install -y -qq nodejs >/dev/null
            ;;
        dnf|yum)
            _ns_tmp="$(mktemp)"
            if ! curl -fsSL https://rpm.nodesource.com/setup_24.x -o "$_ns_tmp"; then
                rm -f "$_ns_tmp"
                fatal "Could not download the NodeSource setup script."
            fi
            bash "$_ns_tmp" >/dev/null
            rm -f "$_ns_tmp"
            "$PKG_MANAGER" install -y -q nodejs >/dev/null
            ;;
        pacman)
            pacman -S --noconfirm nodejs npm >/dev/null
            ;;
    esac
    command -v node &>/dev/null || fatal "Node.js install failed."
    success "Node.js $(node -v) installed"
}

# ---- Check / install PHP ----
detect_php() {
    if command -v php &>/dev/null; then
        PHP_VERSION=$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')
        local major
        major=$(php -r 'echo PHP_MAJOR_VERSION;')
        if [[ "$major" -lt 8 ]]; then
            fatal "PHP 8.1+ is required. Found PHP $PHP_VERSION."
        fi
        success "PHP $PHP_VERSION detected"
        return 0
    fi

    warn "PHP is not installed."
    echo ""
    case "$PKG_MANAGER" in
        apt)     echo -e "  Manual install:  ${BOLD}apt install php-fpm php-cli php-sqlite3 php-mbstring php-xml${NC}" ;;
        dnf|yum) echo -e "  Manual install:  ${BOLD}${PKG_MANAGER} install php-fpm php-cli php-pdo php-mbstring php-xml${NC}" ;;
        pacman)  echo -e "  Manual install:  ${BOLD}pacman -S php-fpm php-sqlite${NC}" ;;
        *)       echo -e "  Please install PHP 8.1+ with FPM using your distribution's package manager." ;;
    esac
    echo ""

    if [[ "$PKG_MANAGER" != "unknown" ]]; then
        if ask_yn "Install PHP and required extensions now?" "y"; then
            info "Installing PHP and extensions..."
            local pkgs=()
            for p in php-fpm php-sqlite3 php-mbstring php-openssl php-xml; do
                for mapped in $(pkg_name "$p"); do
                    pkgs+=("$mapped")
                done
            done
            # Deduplicate
            local unique_pkgs=()
            mapfile -t unique_pkgs < <(printf '%s\n' "${pkgs[@]}" | sort -u)
            install_packages "${unique_pkgs[@]}"
            # Detect installed version
            PHP_VERSION=$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')
            # Enable and start PHP-FPM
            local fpm_service
            fpm_service=$(systemctl list-unit-files 2>/dev/null | grep -oP 'php[\d.]+-fpm' | head -1 || true)
            if [[ -n "$fpm_service" ]]; then
                systemctl enable "$fpm_service" 2>/dev/null || true
                systemctl start "$fpm_service" 2>/dev/null || true
            fi
            success "PHP $PHP_VERSION installed with extensions"
        else
            fatal "PHP 8.1+ is required. Install it and re-run this script."
        fi
    else
        fatal "PHP 8.1+ is required. Install it and re-run this script."
    fi
}

# ---- Check required PHP extensions ----
check_extensions() {
    local missing=()
    # curl  — speeds up Composer significantly (otherwise it uses slow PHP streams)
    # zip   — required for Composer --prefer-dist (zip archive downloads)
    # unzip — system tool also required for Composer zip extraction
    for ext in sqlite3 mbstring openssl curl zip; do
        if ! php -m 2>/dev/null | grep -qi "^${ext}$"; then
            missing+=("$ext")
        fi
    done
    # unzip is a system binary, not a PHP extension — check separately
    if ! command -v unzip &>/dev/null; then
        missing+=("unzip")
    fi

    if [[ ${#missing[@]} -eq 0 ]]; then
        success "All required PHP extensions present"
        return 0
    fi

    warn "Missing PHP extensions: ${missing[*]}"

    if [[ "$PKG_MANAGER" != "unknown" ]]; then
        if ask_yn "Install missing PHP extensions (${missing[*]})?" "y"; then
            local pkgs=()
            for ext in "${missing[@]}"; do
                for mapped in $(pkg_name "php-${ext}"); do
                    pkgs+=("$mapped")
                done
            done
            local unique_pkgs=()
            mapfile -t unique_pkgs < <(printf '%s\n' "${pkgs[@]}" | sort -u)
            install_packages "${unique_pkgs[@]}"
            # Restart PHP-FPM to load new extensions
            local fpm_service
            fpm_service=$(systemctl list-unit-files 2>/dev/null | grep -oP 'php[\d.]+-fpm' | head -1 || true)
            if [[ -n "$fpm_service" ]]; then
                systemctl restart "$fpm_service" 2>/dev/null || true
            fi
            success "PHP extensions installed"
        else
            fatal "Missing extensions are required. Install them and re-run this script."
        fi
    else
        echo ""
        echo -e "  Install with: ${BOLD}apt install $(printf "php-${PHP_VERSION}-%s " "${missing[@]}")${NC}"
        fatal "Missing PHP extensions. Install them and re-run this script."
    fi
}

# ---- Check / install rsync ----
check_rsync() {
    if command -v rsync &>/dev/null; then
        success "rsync detected"
        return 0
    fi

    warn "rsync is not installed (required to copy files)."

    if [[ "$PKG_MANAGER" != "unknown" ]]; then
        if ask_yn "Install rsync now?" "y"; then
            info "Installing rsync..."
            install_packages rsync
            success "rsync installed"
        else
            fatal "rsync is required. Install it and re-run this script."
        fi
    else
        fatal "rsync is required. Install it with your package manager and re-run this script."
    fi
}

# ---- Check / install Composer ----
check_composer() {
    if command -v composer &>/dev/null; then
        success "Composer detected"
        return 0
    fi

    info "Composer not found. Installing..."
    local expected_sig actual_sig setup_tmp
    setup_tmp="$(mktemp)"
    expected_sig=$(curl -fsSL https://composer.github.io/installer.sig 2>/dev/null || true)
    if [[ -z "$expected_sig" ]] || ! curl -fsSL https://getcomposer.org/installer -o "$setup_tmp"; then
        rm -f "$setup_tmp"
        fatal "Could not download the Composer installer."
    fi
    actual_sig=$(php -r 'echo hash_file("sha384", $argv[1]);' "$setup_tmp")
    if [[ -z "$actual_sig" || "$expected_sig" != "$actual_sig" ]]; then
        rm -f "$setup_tmp"
        fatal "Composer installer signature mismatch; refusing to run an unverified installer."
    fi
    php "$setup_tmp" --install-dir=/usr/local/bin --filename=composer --quiet
    rm -f "$setup_tmp"
    success "Composer installed"
}

# ---- Detect PHP-FPM socket ----
detect_fpm_socket() {
    local sock=""
    # Check common socket paths
    for candidate in \
        "/run/php/php${PHP_VERSION}-fpm.sock" \
        "/run/php/php-fpm.sock" \
        "/run/php-fpm/www.sock" \
        "/var/run/php-fpm/www.sock" \
        "/var/run/php/php-fpm.sock" \
        "/var/run/php/php${PHP_VERSION}-fpm.sock"; do
        if [[ -S "$candidate" ]]; then
            sock="$candidate"
            break
        fi
    done

    # Fallback: search for any php-fpm socket
    if [[ -z "$sock" ]]; then
        sock=$(find /run /var/run -name "php*fpm*.sock" -type s 2>/dev/null | head -1 || true)
    fi

    # Last resort: check if php-fpm listens on TCP
    if [[ -z "$sock" ]]; then
        warn "Could not find PHP-FPM socket. Checking if FPM is running on TCP..."
        if ss -tlnp 2>/dev/null | grep -q ':9000'; then
            echo "127.0.0.1:9000"
            return 0
        fi
        warn "PHP-FPM socket not found. Start php-fpm and check /etc/caddy/Caddyfile."
        echo "unix:/run/php/php-fpm.sock"  # Placeholder
        return 0
    fi

    echo "unix:${sock}"
}

# ---- Detect server IP for completion message ----
detect_server_ip() {
    local ip=""
    # Try to get the primary non-loopback IP
    ip=$(ip -4 route get 1.1.1.1 2>/dev/null | grep -oP 'src \K[\d.]+' || true)
    if [[ -z "$ip" ]]; then
        ip=$(hostname -I 2>/dev/null | awk '{print $1}' || true)
    fi
    echo "${ip:-<your-server-ip>}"
}

# ==============================================================
#                        MAIN INSTALLATION
# ==============================================================

info "Checking prerequisites..."
echo ""

check_caddy
check_git
check_node
detect_php
check_extensions
check_rsync
check_composer

echo ""

# ---- Determine source directory ----
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

# ---- Install files ----
info "Installing to ${INSTALL_DIR}..."
mkdir -p "$INSTALL_DIR"
rsync -a --exclude='.git' --exclude='node_modules' --exclude='install.sh' "$SCRIPT_DIR/" "$INSTALL_DIR/"
success "Files copied"

# ---- Generate config ----
if [[ ! -f "$INSTALL_DIR/config/app.php" ]]; then
    info "Generating configuration..."
    ENCRYPTION_KEY=$(openssl rand -hex 32)
    cp "$INSTALL_DIR/config/app.example.php" "$INSTALL_DIR/config/app.php"
    sed -i "s/CHANGE_ME_TO_RANDOM_64_CHAR_HEX/${ENCRYPTION_KEY}/" "$INSTALL_DIR/config/app.php"
    success "Configuration generated with random encryption key"
else
    warn "Configuration already exists, skipping"
fi

# ---- Install Composer dependencies ----
info "Installing PHP dependencies..."
if COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --prefer-dist --optimize-autoloader -d "$INSTALL_DIR" 2>&1; then
    success "Dependencies installed"
else
    fatal "Composer install failed. Re-run: COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --prefer-dist -d ${INSTALL_DIR}"
fi

# ---- Set permissions ----
info "Setting permissions..."
# Detect web user (www-data on Debian, nginx on RHEL/Arch)
if id "www-data" &>/dev/null; then
    WEB_USER="www-data"
elif id "nginx" &>/dev/null; then
    WEB_USER="nginx"
elif id "http" &>/dev/null; then
    WEB_USER="http"
else
    WEB_USER="www-data"
    warn "Could not detect web user, defaulting to www-data"
fi

chown -R "$WEB_USER:$WEB_USER" "$INSTALL_DIR"
chmod -R 750 "$INSTALL_DIR"
chmod -R 770 "$INSTALL_DIR/database"
chmod 640 "$INSTALL_DIR/config/app.php"
success "Permissions set (owner: $WEB_USER)"

# ---- Create NCC log directory ----
info "Creating NCC log directory..."
mkdir -p /var/log/ncc
chown "$WEB_USER:$WEB_USER" /var/log/ncc
chmod 755 /var/log/ncc
success "Log directory created at /var/log/ncc"

# ---- Create NCC persistent cache directory ----
info "Creating NCC cache directory..."
mkdir -p /var/cache/ncc
chown "$WEB_USER:$WEB_USER" /var/cache/ncc
chmod 750 /var/cache/ncc
success "Cache directory created at /var/cache/ncc"

# ---- Prompt for domains and optional services ----
NCC_DOMAIN="${NCC_DOMAIN:-}"
NCC_ALIAS_HOSTS="${NCC_ALIAS_HOSTS:-}"
N8N_DOMAIN="${N8N_DOMAIN:-}"
NCC_ACME_EMAIL="${NCC_ACME_EMAIL:-}"
NCC_SCRIPTS_ALLOWLIST="${NCC_SCRIPTS_ALLOWLIST:-}"
NCC_WITH_N8N="${NCC_WITH_N8N:-}"

if [[ -t 0 && -z "${NCC_NONINTERACTIVE:-}" ]]; then
    echo ""
    if [[ -z "$NCC_DOMAIN" ]]; then
        read -rp "$(echo -e "${CYAN}[????]${NC} NCC domain for HTTPS (e.g. ncc.example.com; blank = plain HTTP on this server IP): ")" NCC_DOMAIN || true
    fi
    if [[ -z "$NCC_WITH_N8N" ]]; then
        if ask_yn "Install n8n Automations on this server (native, no Docker)?" "y"; then
            NCC_WITH_N8N=1
        else
            NCC_WITH_N8N=0
        fi
    fi
    if [[ "$NCC_WITH_N8N" == "1" && -z "$N8N_DOMAIN" ]]; then
        read -rp "$(echo -e "${CYAN}[????]${NC} n8n public domain (e.g. n8n.example.com): ")" N8N_DOMAIN || true
    fi
    if [[ ( -n "$NCC_DOMAIN" || -n "$N8N_DOMAIN" ) && -z "$NCC_ACME_EMAIL" ]]; then
        read -rp "$(echo -e "${CYAN}[????]${NC} Email for Let's Encrypt notices (optional): ")" NCC_ACME_EMAIL || true
    fi
    if [[ -z "$NCC_SCRIPTS_ALLOWLIST" ]]; then
        read -rp "$(echo -e "${CYAN}[????]${NC} Allowed source IPs/CIDRs for /scripts (comma separated; can be set later): ")" NCC_SCRIPTS_ALLOWLIST || true
    fi
fi
NCC_DOMAIN="$(echo "${NCC_DOMAIN:-}" | tr -d '[:space:]')"
NCC_ALIAS_HOSTS="$(echo "${NCC_ALIAS_HOSTS:-}" | tr -d '[:space:]')"
N8N_DOMAIN="$(echo "${N8N_DOMAIN:-}" | tr -d '[:space:]')"
NCC_ACME_EMAIL="$(echo "${NCC_ACME_EMAIL:-}" | tr -d '[:space:]')"
NCC_SCRIPTS_ALLOWLIST="$(echo "${NCC_SCRIPTS_ALLOWLIST:-}" | sed 's/ *, */,/g')"

# Caddy redirects raw IPv4 aliases to the canonical hostname, so origins for the
# n8n editor and collab service must be hostnames too. Falls back to the IP only
# when no hostname was configured.
ncc_canonical_host() {
    local h
    if [[ -z "$NCC_DOMAIN" ]]; then
        echo ""
        return 0
    fi
    for h in $NCC_DOMAIN ${NCC_ALIAS_HOSTS//,/ }; do
        [[ -z "$h" ]] && continue
        [[ "$h" =~ ^[0-9]+(\.[0-9]+){3}$ ]] && continue
        echo "$h"
        return 0
    done
    echo "$NCC_DOMAIN"
}

if [[ "$NCC_WITH_N8N" == "1" && -z "$N8N_DOMAIN" ]]; then
    warn "n8n needs a public domain name (HTTPS). Skipping n8n install."
    NCC_WITH_N8N=0
fi
if [[ -n "$N8N_DOMAIN" && -z "$NCC_WITH_N8N" ]]; then
    NCC_WITH_N8N=1
fi

# Private origin for the n8n editor (same host as NCC, separate port).
# The public n8n hostname serves only webhooks, forms and OAuth callbacks.
N8N_EDITOR_PORT="${N8N_EDITOR_PORT:-9443}"
_ncc_editor_host="$(ncc_canonical_host)"
if [[ -n "$_ncc_editor_host" ]]; then
    if [[ "${NCC_TLS:-}" == "none" ]]; then
        NCC_EDITOR_ORIGIN="http://${_ncc_editor_host}:${N8N_EDITOR_PORT}"
    else
        NCC_EDITOR_ORIGIN="https://${_ncc_editor_host}:${N8N_EDITOR_PORT}"
    fi
    unset _ncc_editor_host
else
    _ncc_ip="$(hostname -I 2>/dev/null | awk '{print $1}')"
    NCC_EDITOR_ORIGIN="http://${_ncc_ip:-localhost}:${N8N_EDITOR_PORT}"
fi

# ---- Script repository + collaborative editor storage ----
info "Preparing script repository and collaboration storage..."
SCRIPTS_REPO="/var/lib/ncc/scripts"
COLLAB_STATE_DIR="/var/lib/ncc/collab-state"
COLLAB_PORT=8787
mkdir -p "$SCRIPTS_REPO" "$COLLAB_STATE_DIR"
chown "$WEB_USER:$WEB_USER" "$SCRIPTS_REPO" "$COLLAB_STATE_DIR"
chmod 750 "$SCRIPTS_REPO" "$COLLAB_STATE_DIR"
if [[ ! -d "$SCRIPTS_REPO/.git" ]]; then
    git -C "$SCRIPTS_REPO" init -q -b main 2>/dev/null || git -C "$SCRIPTS_REPO" init -q
fi
chown -R "$WEB_USER:$WEB_USER" "$SCRIPTS_REPO"
success "Script repository ready at ${SCRIPTS_REPO}"

# ---- Install collaborative editor service ----
if [[ -d "$INSTALL_DIR/collab" ]]; then
    info "Installing collaborative editor service..."
    COLLAB_SECRET=$(php -r '$c=require "'"$INSTALL_DIR"'/config/app.php"; echo hash_hmac("sha256","ncc-collab",hex2bin($c["encryption_key"]));')
    install -d -m 0750 -o root -g "$WEB_USER" /etc/ncc
    cat > /etc/ncc/collab.env <<COLLAB_EOF
COLLAB_HOST=127.0.0.1
COLLAB_PORT=${COLLAB_PORT}
COLLAB_SECRET=${COLLAB_SECRET}
SCRIPTS_REPO=${SCRIPTS_REPO}
COLLAB_STATE_DIR=${COLLAB_STATE_DIR}
COLLAB_ORIGIN=__COLLAB_ORIGIN__
COLLAB_EOF
    _collab_hosts=""
    for _h in $NCC_DOMAIN ${NCC_ALIAS_HOSTS//,/ }; do
        [[ -z "$_h" ]] && continue
        # IPv4 aliases only redirect to the hostname in Caddy.
        [[ "$_h" =~ ^[0-9]+(\.[0-9]+){3}$ ]] && continue
        _collab_hosts="${_collab_hosts} ${_h}"
    done
    if [[ -z "${_collab_hosts// /}" ]]; then
        _collab_hosts="$NCC_DOMAIN"
    fi
    _collab_origins=""
    for _h in $_collab_hosts; do
        if [[ "${NCC_TLS:-}" == "none" ]]; then
            _o="http://${_h}"
        else
            _o="https://${_h}"
        fi
        _collab_origins="${_collab_origins:+${_collab_origins},}${_o}"
    done
    sed -i "s|__COLLAB_ORIGIN__|${_collab_origins}|" /etc/ncc/collab.env
    unset _collab_origins _collab_hosts _h _o
    chown root:"$WEB_USER" /etc/ncc/collab.env
    chmod 640 /etc/ncc/collab.env

    if (cd "$INSTALL_DIR/collab" && npm ci --omit=dev --no-audit --no-fund >/dev/null 2>&1); then
        success "Collaboration dependencies installed"
    else
        fatal "npm ci failed for collab (package-lock.json is required)."
    fi
    sed -e "s|__WEB_USER__|${WEB_USER}|g" -e "s|__INSTALL_DIR__|${INSTALL_DIR}|g" \
        "$INSTALL_DIR/deploy/collab/ncc-collab.service" > /etc/systemd/system/ncc-collab.service
    chmod 644 /etc/systemd/system/ncc-collab.service
    systemctl daemon-reload
    systemctl enable ncc-collab >/dev/null 2>&1 || true
    systemctl restart ncc-collab || warn "Could not start ncc-collab (check: journalctl -u ncc-collab)"
    success "Collaboration service configured (127.0.0.1:${COLLAB_PORT})"
fi

# ---- Configure Caddy (HTTPS reverse proxy) ----
info "Configuring Caddy..."
FPM_SOCK=$(detect_fpm_socket)
info "PHP-FPM socket: ${FPM_SOCK}"
mkdir -p /etc/caddy
if [[ -f /etc/caddy/Caddyfile ]]; then
    _caddy_bak="/etc/caddy/Caddyfile.bak-$(date +%Y%m%d%H%M%S)"
    cp /etc/caddy/Caddyfile "$_caddy_bak"
    info "Existing Caddyfile backed up to ${_caddy_bak}"
else
    _caddy_bak=""
fi
_render_php="${INSTALL_DIR}/deploy/caddy/render.php"
if NCC_DOMAIN="$NCC_DOMAIN" NCC_ALIAS_HOSTS="$NCC_ALIAS_HOSTS" N8N_DOMAIN="$N8N_DOMAIN" N8N_EDITOR_PORT="$N8N_EDITOR_PORT" ACME_EMAIL="$NCC_ACME_EMAIL" \
   NCC_TLS="${NCC_TLS:-}" NCC_TLS_CERT="${NCC_TLS_CERT:-}" NCC_TLS_KEY="${NCC_TLS_KEY:-}" \
   INSTALL_DIR="$INSTALL_DIR" FPM_SOCK="$FPM_SOCK" COLLAB_PORT="$COLLAB_PORT" \
   OUTPUT=/etc/caddy/Caddyfile php "$_render_php"; then
    if caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile >/dev/null 2>&1; then
        # Free the web ports if legacy Nginx is running.
        if command -v nginx &>/dev/null && systemctl is-active --quiet nginx 2>/dev/null; then
            systemctl disable --now nginx >/dev/null 2>&1 || true
            warn "Stopped and disabled Nginx (replaced by Caddy)"
        fi
        systemctl enable caddy >/dev/null 2>&1 || true
        systemctl restart caddy
        success "Caddy configured and running"
    else
        err "Caddy config validation failed."
        if [[ -n "$_caddy_bak" && -f "$_caddy_bak" ]]; then
            cp "$_caddy_bak" /etc/caddy/Caddyfile
            warn "Restored previous Caddyfile"
        fi
        fatal "Fix /etc/caddy/Caddyfile and re-run install.sh."
    fi
else
    fatal "Could not render Caddyfile."
fi
unset _caddy_bak

# ---- Optional: n8n Automations ----
if [[ "$NCC_WITH_N8N" == "1" ]]; then
    echo ""
    info "Installing n8n Automations (native, no Docker)..."
    if N8N_DOMAIN="$N8N_DOMAIN" N8N_VERSION="${N8N_VERSION:-2.50.15}" \
       NCC_DOMAIN="$NCC_DOMAIN" NCC_ORIGIN="$NCC_EDITOR_ORIGIN" N8N_EDITOR_PORT="$N8N_EDITOR_PORT" \
       NCC_TLS="${NCC_TLS:-}" NCC_WEB_USER="$WEB_USER" \
       bash "$INSTALL_DIR/deploy/n8n/install-n8n.sh"; then
        success "n8n installed. Editor: ${NCC_EDITOR_ORIGIN}/ | public endpoints: https://${N8N_DOMAIN}"
    else
        warn "n8n install did not finish. Check journalctl -u ncc-n8n and re-run: sudo N8N_DOMAIN=${N8N_DOMAIN} NCC_ORIGIN=${NCC_EDITOR_ORIGIN} bash ${INSTALL_DIR}/deploy/n8n/install-n8n.sh"
    fi
else
    info "n8n not requested. You can install it later with: sudo N8N_DOMAIN=n8n.example.com NCC_ORIGIN=https://ncc.example.com:9443 bash ${INSTALL_DIR}/deploy/n8n/install-n8n.sh"
fi

# ---- Seed app settings (n8n editor URL + script allowlist) ----
AUTO_EMBED_URL=""
if [[ "$NCC_WITH_N8N" == "1" && -n "$N8N_DOMAIN" ]]; then
    AUTO_EMBED_URL="${NCC_EDITOR_ORIGIN}/"
fi
ALLOW_CLEAN=$(printf '%s' "${NCC_SCRIPTS_ALLOWLIST:-}" | tr ',' '\n' | sed '/^[[:space:]]*$/d')
if AUTO_EMBED_URL="$AUTO_EMBED_URL" SCRIPTS_ALLOW="$ALLOW_CLEAN" NCC_NO_SESSION=1 \
   php -r 'define("NCC_NO_SESSION", true); require "'"$INSTALL_DIR"'/includes/bootstrap.php"; get_db(); setting_set("automations_embed_url", getenv("AUTO_EMBED_URL") ?: ""); setting_set("automations_embed", "1"); if (getenv("SCRIPTS_ALLOW") !== false && getenv("SCRIPTS_ALLOW") !== "") setting_set("scripts_allowed_sources", getenv("SCRIPTS_ALLOW"));' 2>/dev/null; then
    chown -R "$WEB_USER:$WEB_USER" "$INSTALL_DIR/database"
    success "Initial settings saved"
else
    warn "Could not seed initial settings yet (they will use defaults; set them in the UI after first login)"
fi

# ---- Ensure PHP-FPM is running ----
FPM_SERVICE=$(systemctl list-unit-files 2>/dev/null | grep -oP 'php[\d.]+-fpm' | head -1 || true)
if [[ -n "$FPM_SERVICE" ]]; then
    if ! systemctl is-active --quiet "$FPM_SERVICE" 2>/dev/null; then
        info "Starting ${FPM_SERVICE}..."
        systemctl enable "$FPM_SERVICE" 2>/dev/null || true
        systemctl start "$FPM_SERVICE" 2>/dev/null || true
        success "${FPM_SERVICE} started"
    else
        success "${FPM_SERVICE} is running"
    fi
fi

# ---- PHP OPcache tuning ----
# OPcache is bundled with PHP 8+ but not always enabled or tuned.
# These settings are conservative, safe defaults for a production LEMP stack.
# Writes to a drop-in file so it never touches the main php.ini.
_opcache_ini=""
if [[ -d "/etc/php/${PHP_VERSION}/fpm/conf.d" ]]; then
    # Debian / Ubuntu layout
    _opcache_ini="/etc/php/${PHP_VERSION}/fpm/conf.d/99-ncc-opcache.ini"
elif [[ -d "/etc/php.d" ]]; then
    # RHEL / Fedora / Rocky layout
    _opcache_ini="/etc/php.d/99-ncc-opcache.ini"
fi

if [[ -n "$_opcache_ini" ]]; then
    cat > "$_opcache_ini" << 'OPCACHE_EOF'
opcache.enable=1
opcache.enable_cli=0
opcache.memory_consumption=128
opcache.interned_strings_buffer=16
opcache.max_accelerated_files=8000
opcache.revalidate_freq=60
opcache.validate_timestamps=1
opcache.fast_shutdown=1
opcache.jit=disable
OPCACHE_EOF
    success "PHP OPcache configured at ${_opcache_ini}"
    # Restart FPM so the new INI takes effect
    if [[ -n "${FPM_SERVICE:-}" ]]; then
        systemctl restart "$FPM_SERVICE" 2>/dev/null || true
    fi
else
    warn "Could not locate PHP FPM conf.d directory — OPcache not tuned"
fi
unset _opcache_ini

# ---- Alert Scheduler cron job ----
echo ""
echo -e "${CYAN}=== Alert Scheduler Cron Job ===${NC}"
echo ""
echo "The Alert Scheduler dispatches alerts via a cron job running every minute."

PHP_CLI=$(which php 2>/dev/null || echo "/usr/bin/php")
DISPATCH_SCRIPT="${INSTALL_DIR}/public/api/alert_dispatch.php"
CRON_FILE="/etc/cron.d/ncc-alerts"

if [[ -f "$CRON_FILE" ]]; then
    success "Cron job already installed at ${CRON_FILE}"
elif ask_yn "Install the Alert Scheduler cron job now?" "y"; then
    echo "* * * * * ${WEB_USER} ${PHP_CLI} ${DISPATCH_SCRIPT}" > "$CRON_FILE"
    chmod 644 "$CRON_FILE"
    success "Cron job installed at ${CRON_FILE}"
else
    warn "Skipped. To install manually:"
    echo -e "  ${BOLD}echo '* * * * * ${WEB_USER} ${PHP_CLI} ${DISPATCH_SCRIPT}' > ${CRON_FILE}${NC}"
fi

# ---- UISP Background Refresh cron job ----
echo ""
echo -e "${CYAN}=== UISP Background Cache Refresh Cron Job ===${NC}"
echo ""
echo "The UISP Dashboard refreshes device caches every 5 minutes so users"
echo "never see an empty device list (runs without anyone being logged in)."

UISP_CRON_SCRIPT="${INSTALL_DIR}/public/api/uisp_cron.php"
UISP_CRON_FILE="/etc/cron.d/ncc-uisp"

if [[ -f "$UISP_CRON_FILE" ]]; then
    success "UISP cron job already installed at ${UISP_CRON_FILE}"
elif ask_yn "Install the UISP cache refresh cron job now?" "y"; then
    echo "*/5 * * * * ${WEB_USER} ${PHP_CLI} ${UISP_CRON_SCRIPT}" > "$UISP_CRON_FILE"
    chmod 644 "$UISP_CRON_FILE"
    success "UISP cron job installed at ${UISP_CRON_FILE}"
else
    warn "Skipped. To install manually:"
    echo -e "  ${BOLD}echo '*/5 * * * * ${WEB_USER} ${PHP_CLI} ${UISP_CRON_SCRIPT}' > ${UISP_CRON_FILE}${NC}"
fi

# ---- Done ----
SERVER_IP=$(detect_server_ip)

echo ""
echo -e "${GREEN}========================================${NC}"
echo -e "${GREEN}  Installation Complete!${NC}"
echo -e "${GREEN}========================================${NC}"
echo ""
echo -e "  Install directory:  ${CYAN}${INSTALL_DIR}${NC}"
echo -e "  Document root:      ${CYAN}${INSTALL_DIR}/public${NC}"
echo -e "  Caddy config:       ${CYAN}/etc/caddy/Caddyfile${NC}"
echo -e "  Script repository:  ${CYAN}${SCRIPTS_REPO}${NC}"
echo -e "  Web user:           ${CYAN}${WEB_USER}${NC}"
echo ""
if [[ -n "$NCC_DOMAIN" ]]; then
    echo -e "  ${BOLD}Open in your browser:${NC}  ${CYAN}https://${NCC_DOMAIN}/${NC}"
else
    echo -e "  ${BOLD}Open in your browser:${NC}  ${CYAN}http://${SERVER_IP}/${NC}"
fi
if [[ "$NCC_WITH_N8N" == "1" && -n "$N8N_DOMAIN" ]]; then
    echo -e "  ${BOLD}Automations (n8n):${NC}   ${CYAN}${NCC_EDITOR_ORIGIN}/${NC} (private; also in the Automations tab)"
    echo -e "  ${BOLD}n8n public URLs:${NC}     ${CYAN}https://${N8N_DOMAIN}/${NC} (webhooks and forms only)"
fi
echo ""
echo -e "  On first visit you'll create your admin account and set up two-factor authentication."
echo ""
if [[ -z "$NCC_DOMAIN" || -z "$N8N_DOMAIN" ]]; then
    echo -e "  ${YELLOW}Notes:${NC}"
    if [[ -z "$NCC_DOMAIN" ]]; then
        echo -e "  - No NCC domain was set: running plain HTTP. Set a domain in /etc/caddy/Caddyfile for automatic HTTPS."
    fi
    if [[ "$NCC_WITH_N8N" != "1" ]]; then
        echo -e "  - n8n was not installed. See docs/tools.md, 'Automations (n8n)', to add it later."
    fi
    echo ""
fi
echo -e "  ${YELLOW}Next steps:${NC}"
echo -e "  1. Point DNS for your domain(s) at this server and allow ports 80 and 443."
echo -e "     Do not expose the n8n editor port (${N8N_EDITOR_PORT}) to the internet; it is private-only."
echo -e "  2. Update n8n later with:  ${BOLD}sudo bash ${INSTALL_DIR}/deploy/n8n/update-n8n.sh${NC}"
echo -e "  3. Update NCC later with:  ${BOLD}sudo bash ${INSTALL_DIR}/update.sh${NC}"
echo ""
