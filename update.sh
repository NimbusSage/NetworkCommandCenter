#!/usr/bin/env bash
#
# NetworkCommandCenter - Update Script
# Safely updates NCC from git without touching user data.
#
# Usage:
#   sudo ./update.sh                          # Update default install at /var/www/ncc
#   sudo NCC_INSTALL_DIR=/opt/ncc ./update.sh # Update custom install path
#   sudo ./update.sh --repair-nginx           # Legacy Nginx installs only
#   sudo NCC_UPDATE_N8N=1 ./update.sh         # Also update n8n this run
#
# What this script does:
#   1. Backs up your config and database
#   2. Pulls the latest code from git (or syncs from a local copy)
#   3. Fixes file permissions and storage directories
#   4. Updates PHP dependencies (Composer)
#   5. Runs any new database migrations automatically
#   6. Reloads PHP-FPM, updates the collab editor service, reloads Caddy
#   7. Updates n8n when it is installed (with backup, health check and rollback)
#   8. Legacy Nginx installs: patches gzip and SSE blocks (Caddy installs skip this)
#
# What this script NEVER touches:
#   - config/app.php       (your encryption key and settings)
#   - database/ncc.sqlite  (your users, routers, passwords, logs)
#   - /var/lib/ncc/scripts (script git repository) and /var/lib/ncc/collab-state
#   - /etc/caddy/Caddyfile, /etc/n8n/n8n.env, /etc/ncc/collab.env
#   - server names, listen addresses, TLS/SSL settings, document roots
#

set -euo pipefail

# ---- Configuration ----
INSTALL_DIR="${NCC_INSTALL_DIR:-/var/www/ncc}"
BACKUP_DIR="${INSTALL_DIR}/backups"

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

# ---- Root check ----
if [[ $EUID -ne 0 ]]; then
    fatal "This script must be run as root (use sudo)."
fi

# ==============================================================================
# Nginx helper functions
# ==============================================================================

# Echo the path to the NCC nginx config, return 1 if not found.
detect_nginx_conf() {
    for candidate in \
        /etc/nginx/sites-available/ncc \
        /etc/nginx/conf.d/ncc.conf; do
        if [[ -f "$candidate" ]]; then
            echo "$candidate"
            return 0
        fi
    done
    return 1
}

# Echo a usable PHP-FPM socket/address, or empty string if undetectable.
detect_fpm_socket() {
    local php_ver
    php_ver=$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;' 2>/dev/null || echo "")

    for candidate in \
        "/run/php/php${php_ver}-fpm.sock" \
        "/run/php/php-fpm.sock" \
        "/run/php-fpm/www.sock" \
        "/var/run/php-fpm/www.sock" \
        "/var/run/php/php-fpm.sock" \
        "/var/run/php/php${php_ver}-fpm.sock"; do
        if [[ -S "$candidate" ]]; then
            echo "unix:${candidate}"
            return 0
        fi
    done

    # Check TCP fallback
    if ss -tlnp 2>/dev/null | grep -q ':9000'; then
        echo "127.0.0.1:9000"
        return 0
    fi

    echo ""
    return 1
}

# ---- patch_nginx_sse -------------------------------------------------------
#
# Ensures every SSE endpoint has its own location block with:
#   fastcgi_buffering    off;
#   fastcgi_read_timeout 600;
#
# Because "location = /exact" blocks always take priority over "location ~"
# regex blocks in nginx regardless of order, we can safely insert the new
# block anywhere inside the server block. We try four insertion strategies
# in order and use the first one that works.
#
# Returns:
#   0 — nothing was missing (already up to date)
#   1 — one or more blocks inserted and nginx reloaded successfully
#   2 — nginx config file not found at all
#   3 — block(s) inserted but nginx -t failed; original restored from .bak
#   4 — block(s) needed but no safe insertion point found (run --repair-nginx)
#
patch_nginx_sse() {
    local conf_path
    conf_path=$(detect_nginx_conf) || return 2

    # Complete list of SSE endpoints that need dedicated location blocks.
    # Add new entries here as new streaming tools are added.
    local -a sse_needed=(
        "/api/bgp_identify.php"
        "/api/push_scan.php"
    )

    local patched=0
    local failed=0

    for endpoint in "${sse_needed[@]}"; do

        # Already has a location block for this endpoint?
        if grep -qF "$endpoint" "$conf_path" 2>/dev/null; then
            continue
        fi

        info "SSE block missing for ${endpoint} — patching ${conf_path}..."

        # Extract FPM socket: prefer the value already used in this config so
        # we stay consistent with however it was originally installed.
        local fpm_sock
        fpm_sock=$(grep 'fastcgi_pass' "$conf_path" | head -1 \
                   | awk '{print $2}' | tr -d ';')
        if [[ -z "$fpm_sock" ]]; then
            fpm_sock=$(detect_fpm_socket)
        fi
        if [[ -z "$fpm_sock" ]]; then
            warn "Cannot determine FPM socket for ${endpoint} — skipping"
            failed=$(( failed + 1 ))
            continue
        fi

        # ------------------------------------------------------------------
        # Find the best line to insert after, using four fallback strategies.
        # ------------------------------------------------------------------
        local insert_line=""

        # Strategy 1 — after the closing } of another already-present SSE block
        for other in "${sse_needed[@]}"; do
            [[ "$other" == "$endpoint" ]] && continue
            if grep -qF "$other" "$conf_path" 2>/dev/null; then
                local other_start close_offset
                other_start=$(grep -nF "$other" "$conf_path" | head -1 | cut -d: -f1)
                close_offset=$(tail -n +"$other_start" "$conf_path" \
                               | grep -n '^\s*}' | head -1 | cut -d: -f1)
                insert_line=$(( other_start + close_offset - 1 ))
                break
            fi
        done

        # Strategy 2 — before the static-assets cache location block
        if [[ -z "$insert_line" ]]; then
            local static_line
            static_line=$(grep -nE 'location\s+~\*?\s+\\?\.' "$conf_path" \
                          | grep -iE 'css|js|png|ico|woff|jpg' | head -1 | cut -d: -f1)
            if [[ -n "$static_line" ]]; then
                insert_line=$(( static_line - 1 ))
            fi
        fi

        # Strategy 3 — before the general PHP (location ~ \.php$) block
        if [[ -z "$insert_line" ]]; then
            local php_line
            php_line=$(grep -nE 'location\s+~.*\.php' "$conf_path" | head -1 | cut -d: -f1)
            if [[ -n "$php_line" ]]; then
                insert_line=$(( php_line - 1 ))
            fi
        fi

        # Strategy 4 — before the last } in the file (server block closing brace)
        if [[ -z "$insert_line" ]]; then
            local last_brace
            last_brace=$(grep -n '^\s*}' "$conf_path" | tail -1 | cut -d: -f1)
            if [[ -n "$last_brace" ]] && [[ "$last_brace" -gt 1 ]]; then
                insert_line=$(( last_brace - 1 ))
            fi
        fi

        if [[ -z "$insert_line" ]] || [[ "$insert_line" -lt 1 ]]; then
            warn "Could not find a safe insertion point in ${conf_path}"
            failed=$(( failed + 1 ))
            continue
        fi

        # Write the new location block to a temp file.
        # Single-quoted heredoc prevents shell from expanding $document_root.
        local tmp_block
        tmp_block=$(mktemp)
        cat > "$tmp_block" << 'SSE_BLOCK'

    location = __ENDPOINT__ {
        include fastcgi_params;
        fastcgi_pass __FPM_SOCK__;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_read_timeout 600;
        fastcgi_buffering off;
    }
SSE_BLOCK

        # Substitute placeholders (| delimiter avoids issues with / in paths)
        sed -i "s|__ENDPOINT__|${endpoint}|g; s|__FPM_SOCK__|${fpm_sock}|g" "$tmp_block"

        # Backup the config before modifying
        cp "$conf_path" "${conf_path}.pre-patch-$(date +%Y%m%d%H%M%S).bak"

        # Insert at the chosen line (GNU sed 'r' reads a file into the output)
        sed -i "${insert_line}r ${tmp_block}" "$conf_path"
        rm -f "$tmp_block"

        info "Inserted ${endpoint} after line ${insert_line}"
        patched=$(( patched + 1 ))
    done

    # If we patched anything, test and reload (or restore on failure)
    if [[ "$patched" -gt 0 ]]; then
        if nginx -t 2>/dev/null; then
            systemctl reload nginx 2>/dev/null || true
            return 1   # patched and reloaded OK
        else
            err "nginx -t failed after patching. Restoring backup..."
            local bak
            bak=$(ls -1t "${conf_path}".pre-patch-*.bak 2>/dev/null | head -1 || true)
            if [[ -n "$bak" ]]; then
                cp "$bak" "$conf_path"
                nginx -t 2>/dev/null && systemctl reload nginx 2>/dev/null || true
                err "Restored from: ${bak}"
            fi
            return 3   # patched but broken (restored)
        fi
    fi

    [[ "$failed" -gt 0 ]] && return 4
    return 0   # nothing was missing
}

# ---- repair_nginx_config ---------------------------------------------------
#
# Completely regenerates the NCC nginx config from scratch.
# Extracts document root, FPM socket, and server_name from the existing
# (possibly broken) config where possible; falls back to system detection.
# Always backs up the current config before overwriting.
#
repair_nginx_config() {
    echo ""
    echo -e "${CYAN}========================================${NC}"
    echo -e "${CYAN}  Nginx Config Repair${NC}"
    echo -e "${CYAN}========================================${NC}"
    echo ""

    # Determine where the config lives (or should live)
    local conf_path
    if conf_path=$(detect_nginx_conf 2>/dev/null); then
        info "Found existing config: ${conf_path}"
    else
        if [[ -d /etc/nginx/sites-available ]]; then
            conf_path="/etc/nginx/sites-available/ncc"
        else
            conf_path="/etc/nginx/conf.d/ncc.conf"
        fi
        warn "No existing NCC nginx config found — will create: ${conf_path}"
    fi

    # ---- Extract parameters from existing config (even if currently broken) --
    local fpm_sock root_dir server_name

    if [[ -f "$conf_path" ]]; then
        fpm_sock=$(grep 'fastcgi_pass' "$conf_path" 2>/dev/null \
                   | head -1 | awk '{print $2}' | tr -d ';')
        root_dir=$(grep -E '^\s*root\s' "$conf_path" 2>/dev/null \
                   | head -1 | awk '{print $2}' | tr -d ';')
        server_name=$(grep -E '^\s*server_name\s' "$conf_path" 2>/dev/null \
                      | head -1 | sed 's/^\s*server_name\s*//; s/\s*;//')
    fi

    # Fall back to system detection for anything we couldn't read
    if [[ -z "$fpm_sock" ]]; then
        fpm_sock=$(detect_fpm_socket)
        if [[ -z "$fpm_sock" ]]; then
            warn "Could not detect FPM socket — using placeholder. Edit ${conf_path} after repair."
            fpm_sock="unix:/run/php/php-fpm.sock"
        else
            warn "FPM socket not in old config, detected: ${fpm_sock}"
        fi
    fi

    if [[ -z "$root_dir" ]]; then
        root_dir="${INSTALL_DIR}/public"
        warn "Document root not in old config, defaulting to: ${root_dir}"
    fi

    [[ -z "$server_name" ]] && server_name="_"

    echo ""
    info "Config path  : ${conf_path}"
    info "Document root: ${root_dir}"
    info "FPM socket   : ${fpm_sock}"
    info "server_name  : ${server_name}"
    echo ""

    # ---- Backup the existing (broken/old) config ----------------------------
    if [[ -f "$conf_path" ]]; then
        local bak
        bak="${conf_path}.repair-$(date +%Y%m%d%H%M%S).bak"
        cp "$conf_path" "$bak"
        success "Existing config backed up to: ${bak}"
        echo ""
    fi

    # ---- Write clean config -------------------------------------------------
    # Note: variables in the heredoc are expanded by the shell — we intentionally
    # use $(...) for our variables (fpm_sock etc.) and escape nginx's own $vars
    # with a backslash so they land in the file literally.
    cat > "$conf_path" << NGINX_EOF
server {
    listen 80;
    listen [::]:80;
    server_name ${server_name};

    root ${root_dir};
    index index.php;

    # Security headers
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header X-XSS-Protection "1; mode=block" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    # Block access to sensitive files
    location ~ /\\.(git|env|htaccess) {
        deny all;
        return 404;
    }

    # Block direct access to non-public directories
    location ~ ^/(config|database|includes|vendor)/ {
        deny all;
        return 404;
    }

    location / {
        try_files \$uri \$uri/ =404;
    }

    # SSE streaming endpoints — disable buffering so events reach the browser
    # immediately as each worker finishes; 600s covers large subnet scans.
    location = /api/bgp_identify.php {
        include fastcgi_params;
        fastcgi_pass ${fpm_sock};
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        fastcgi_read_timeout 600;
        fastcgi_buffering off;
    }

    location = /api/push_scan.php {
        include fastcgi_params;
        fastcgi_pass ${fpm_sock};
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        fastcgi_read_timeout 600;
        fastcgi_buffering off;
    }

    # General PHP processing
    location ~ \\.php\$ {
        include fastcgi_params;
        fastcgi_pass ${fpm_sock};
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        fastcgi_read_timeout 120;
    }

    # Cache static assets
    location ~* \\.(css|js|png|jpg|jpeg|gif|ico|svg|woff2?)\$ {
        expires 7d;
        add_header Cache-Control "public, immutable";
    }
}
NGINX_EOF

    # Enable site symlink if using sites-available layout
    if [[ -d /etc/nginx/sites-enabled ]]; then
        if [[ ! -L /etc/nginx/sites-enabled/ncc ]]; then
            ln -sf "$conf_path" /etc/nginx/sites-enabled/ncc
            info "Created /etc/nginx/sites-enabled/ncc symlink"
        fi
        # Remove default site if it would grab port 80 instead of NCC
        if [[ -L /etc/nginx/sites-enabled/default ]]; then
            rm -f /etc/nginx/sites-enabled/default
            info "Removed default site symlink (would conflict on port 80)"
        fi
    fi

    echo ""
    if nginx -t 2>&1; then
        echo ""
        systemctl reload nginx 2>/dev/null || systemctl restart nginx 2>/dev/null
        echo ""
        success "Nginx config repaired and reloaded successfully"
        echo ""
        echo -e "  ${YELLOW}Note:${NC} If you had SSL or a custom domain name configured, re-add"
        echo -e "  those to ${CYAN}${conf_path}${NC} then run:"
        echo -e "    ${BOLD}nginx -t && systemctl reload nginx${NC}"
        echo ""
        return 0
    else
        echo ""
        err "The regenerated config failed nginx -t — this should not happen."
        err "Please file a bug report and restore your backup manually:"
        local newest_bak
        newest_bak=$(ls -1t "${conf_path}".repair-*.bak 2>/dev/null | head -1 || true)
        [[ -n "$newest_bak" ]] && err "  cp \"${newest_bak}\" \"${conf_path}\""
        return 1
    fi
}

# ==============================================================================
# --repair-nginx mode: bypass the normal update flow
# ==============================================================================
if [[ "${1:-}" == "--repair-nginx" ]]; then
    repair_nginx_config
    exit $?
fi

# ---- Validate install exists ----
if [[ ! -f "$INSTALL_DIR/includes/bootstrap.php" ]]; then
    fatal "NCC installation not found at ${INSTALL_DIR}. Use install.sh for first-time setup."
fi

if [[ ! -f "$INSTALL_DIR/config/app.php" ]]; then
    fatal "Config file missing at ${INSTALL_DIR}/config/app.php. Is NCC installed correctly?"
fi

echo ""
echo -e "${CYAN}========================================${NC}"
echo -e "${CYAN}  Network Command Center - Updater${NC}"
echo -e "${CYAN}========================================${NC}"
echo ""

# ---- Ensure rsync is available ----
if ! command -v rsync &>/dev/null; then
    info "rsync not found, installing..."
    if command -v apt-get &>/dev/null; then
        apt-get update -qq && apt-get install -y -qq rsync
    elif command -v dnf &>/dev/null; then
        dnf install -y -q rsync
    elif command -v yum &>/dev/null; then
        yum install -y -q rsync
    elif command -v pacman &>/dev/null; then
        pacman -S --noconfirm rsync
    else
        fatal "rsync is required but not found. Install it with your package manager and re-run."
    fi
    success "rsync installed"
fi

# ---- Detect web user ----
WEB_USER=$(stat -c '%U' "$INSTALL_DIR/config/app.php" 2>/dev/null || echo "www-data")
info "Install directory: ${INSTALL_DIR}"
info "Web user: ${WEB_USER}"
echo ""

# ---- Step 1: Backup ----
TIMESTAMP=$(date +%Y%m%d_%H%M%S)
BACKUP_PATH="${BACKUP_DIR}/${TIMESTAMP}"

info "Creating backup..."
mkdir -p "$BACKUP_PATH"

cp "$INSTALL_DIR/config/app.php" "$BACKUP_PATH/app.php"
success "Backed up config/app.php"

if [[ -f "$INSTALL_DIR/database/ncc.sqlite" ]]; then
    cp "$INSTALL_DIR/database/ncc.sqlite" "$BACKUP_PATH/ncc.sqlite"
    success "Backed up database/ncc.sqlite"
fi

# Keep only the 10 most recent backups
if [[ -d "$BACKUP_DIR" ]]; then
    ls -1dt "$BACKUP_DIR"/*/ 2>/dev/null | tail -n +11 | xargs rm -rf 2>/dev/null || true
fi

# ---- Step 2: Determine update source ----
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

# Check if we're running from a git repo (user cloned/pulled the latest code)
if [[ -d "$SCRIPT_DIR/.git" ]]; then
    UPDATE_SOURCE="$SCRIPT_DIR"
    # Show what version we're updating to
    COMMIT=$(git -C "$SCRIPT_DIR" log --oneline -1 2>/dev/null || echo "unknown")
    info "Update source: git repo (${COMMIT})"
elif [[ "$SCRIPT_DIR" != "$INSTALL_DIR" ]]; then
    UPDATE_SOURCE="$SCRIPT_DIR"
    info "Update source: local directory (${SCRIPT_DIR})"
else
    # Script is in the install dir — check if it's a git repo there
    if [[ -d "$INSTALL_DIR/.git" ]]; then
        info "Pulling latest changes from git..."
        # Stash any local changes to tracked files (shouldn't be any)
        git -C "$INSTALL_DIR" stash --quiet 2>/dev/null || true
        git -C "$INSTALL_DIR" pull --ff-only 2>&1 || fatal "Git pull failed. Resolve manually with: cd ${INSTALL_DIR} && git pull"
        COMMIT=$(git -C "$INSTALL_DIR" log --oneline -1 2>/dev/null || echo "unknown")
        success "Pulled latest code (${COMMIT})"
        UPDATE_SOURCE=""  # Already in place, no copy needed
    else
        fatal "Cannot determine update source. Run this script from the cloned repo directory, or use git pull if the install dir is a git repo."
    fi
fi

# ---- Step 3: Sync code (skip user data) ----
if [[ -n "${UPDATE_SOURCE:-}" ]]; then
    info "Syncing code to ${INSTALL_DIR}..."
    rsync -a --delete \
        --exclude='.git' \
        --exclude='config/app.php' \
        --exclude='database/' \
        --exclude='vendor/' \
        --exclude='backups/' \
        --exclude='install.sh' \
        --exclude='update.sh' \
        --exclude='node_modules' \
        "$UPDATE_SOURCE/" "$INSTALL_DIR/"
    success "Code synced"
fi

# ---- Step 4: Fix permissions (ALWAYS runs immediately after rsync) ----
# Must happen before composer so php-fpm can read new files even if later steps fail.
info "Setting permissions..."
chown -R "$WEB_USER:$WEB_USER" "$INSTALL_DIR"
chmod -R 750 "$INSTALL_DIR"
# Database directory needs write access so SQLite can create/update the DB file
if [[ -d "$INSTALL_DIR/database" ]]; then
    chmod -R 770 "$INSTALL_DIR/database"
fi
chmod 640 "$INSTALL_DIR/config/app.php"
# Backups should only be readable by root
if [[ -d "$BACKUP_DIR" ]]; then
    chown -R root:root "$BACKUP_DIR"
    chmod -R 700 "$BACKUP_DIR"
fi
success "Permissions set"

# ---- Ensure NCC log directory exists ----
if [[ ! -d /var/log/ncc ]]; then
    info "Creating NCC log directory..."
    mkdir -p /var/log/ncc
    chown "$WEB_USER:$WEB_USER" /var/log/ncc
    chmod 755 /var/log/ncc
    success "Log directory created at /var/log/ncc"
else
    chown "$WEB_USER:$WEB_USER" /var/log/ncc
    chmod 755 /var/log/ncc
    info "NCC log directory already exists at /var/log/ncc"
fi

# ---- Ensure NCC persistent cache directory exists ----
if [[ ! -d /var/cache/ncc ]]; then
    info "Creating NCC cache directory..."
    mkdir -p /var/cache/ncc
    chown "$WEB_USER:$WEB_USER" /var/cache/ncc
    chmod 750 /var/cache/ncc
    success "Cache directory created at /var/cache/ncc"
else
    chown "$WEB_USER:$WEB_USER" /var/cache/ncc
    chmod 750 /var/cache/ncc
    info "NCC cache directory already exists at /var/cache/ncc"
fi

# ---- Step 4b: Script repository + collaborative editor service ----
if [[ -d "${INSTALL_DIR}/collab" ]]; then
    info "Updating collaborative editor service..."
    mkdir -p /var/lib/ncc/scripts /var/lib/ncc/collab-state
    chown "$WEB_USER:$WEB_USER" /var/lib/ncc/scripts /var/lib/ncc/collab-state
    chmod 750 /var/lib/ncc/scripts /var/lib/ncc/collab-state
    if [[ ! -d /var/lib/ncc/scripts/.git ]]; then
        git -C /var/lib/ncc/scripts init -q -b main 2>/dev/null || git -C /var/lib/ncc/scripts init -q
        chown -R "$WEB_USER:$WEB_USER" /var/lib/ncc/scripts
    fi

    if [[ ! -f /etc/ncc/collab.env ]]; then
        info "Creating /etc/ncc/collab.env..."
        install -d -m 0750 -o root -g "$WEB_USER" /etc/ncc
        _collab_secret=$(php -r '$c=require "'"${INSTALL_DIR}"'/config/app.php"; echo hash_hmac("sha256","ncc-collab",hex2bin($c["encryption_key"]));' 2>/dev/null || true)
        if [[ -n "$_collab_secret" ]]; then
            _collab_port="${NCC_COLLAB_PORT:-8787}"
            _collab_origin=""
            if [[ -f /etc/caddy/Caddyfile ]]; then
                _ncc_addrs=$(awk '/^[# ]*Managed by NetworkCommandCenter/{found=1} found && /^[A-Za-z0-9.:\/,-]+( *, *[A-Za-z0-9.:\/,-]+)* *\{/{sub(/ *\{.*$/, ""); print; exit}' /etc/caddy/Caddyfile 2>/dev/null || true)
                for _ncc_addr in ${_ncc_addrs//,/ }; do
                    [[ -z "$_ncc_addr" ]] && continue
                    if [[ "$_ncc_addr" == http://* || "$_ncc_addr" == https://* ]]; then
                        _o="$_ncc_addr"
                    else
                        _o="https://${_ncc_addr}"
                    fi
                    _collab_origin="${_collab_origin:+${_collab_origin},}${_o}"
                done
                unset _o
            fi
            cat > /etc/ncc/collab.env <<COLLAB_EOF
COLLAB_HOST=127.0.0.1
COLLAB_PORT=${_collab_port}
COLLAB_SECRET=${_collab_secret}
SCRIPTS_REPO=/var/lib/ncc/scripts
COLLAB_STATE_DIR=/var/lib/ncc/collab-state
COLLAB_ORIGIN=${_collab_origin}
COLLAB_EOF
            chown root:"$WEB_USER" /etc/ncc/collab.env
            chmod 640 /etc/ncc/collab.env
            success "Collab environment created"
        else
            warn "Could not derive collab secret from config/app.php — skipping collab env"
        fi
        unset _collab_secret _collab_port _collab_origin _ncc_addr
    fi

    if (cd "${INSTALL_DIR}/collab" && npm ci --omit=dev --no-audit --no-fund >/dev/null 2>&1); then
        success "Collaboration dependencies updated"
    else
        fatal "npm ci failed for collab (package-lock.json is required)."
    fi

    if [[ -f "${INSTALL_DIR}/deploy/collab/ncc-collab.service" ]]; then
        sed -e "s|__WEB_USER__|${WEB_USER}|g" -e "s|__INSTALL_DIR__|${INSTALL_DIR}|g" \
            "${INSTALL_DIR}/deploy/collab/ncc-collab.service" > /etc/systemd/system/ncc-collab.service
        chmod 644 /etc/systemd/system/ncc-collab.service
        systemctl daemon-reload
        systemctl enable ncc-collab >/dev/null 2>&1 || true
        systemctl restart ncc-collab || warn "Could not restart ncc-collab (check: journalctl -u ncc-collab)"
        success "Collaboration service restarted"
    fi
fi

# ---- Step 5: Update Composer dependencies ----
info "Updating PHP dependencies..."

# Ensure PHP extensions and tools that Composer needs are present.
# curl  — Composer is much faster with it; zip+unzip — required for --prefer-dist.
_install_pkg() {
    if   command -v apt-get &>/dev/null; then apt-get install -y -qq "$@"
    elif command -v dnf     &>/dev/null; then dnf     install -y -q  "$@"
    elif command -v yum     &>/dev/null; then yum     install -y -q  "$@"
    elif command -v pacman  &>/dev/null; then pacman  -S --noconfirm  "$@"
    fi
}
for _ext in curl zip; do
    if ! php -m 2>/dev/null | grep -qi "^${_ext}$"; then
        info "PHP ${_ext} extension missing — installing..."
        _install_pkg "php-${_ext}" 2>/dev/null || warn "Could not auto-install php-${_ext}. Install manually and re-run."
    fi
done
if ! command -v unzip &>/dev/null; then
    info "unzip missing — installing..."
    _install_pkg unzip 2>/dev/null || warn "Could not auto-install unzip. Install manually and re-run."
fi

if command -v composer &>/dev/null; then
    # Wipe vendor/ and reinstall from scratch using dist (zip) archives.
    # This avoids all git-ownership and "modified files" issues that occur
    # when updating in-place over a vendor/ that was originally git-cloned.
    rm -rf "${INSTALL_DIR}/vendor"
    if COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --prefer-dist --optimize-autoloader -d "${INSTALL_DIR}" 2>&1; then
        success "Dependencies installed"
    else
        fatal "Composer install failed. Re-run: COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --prefer-dist -d ${INSTALL_DIR}"
    fi
else
    warn "Composer not found — skipping. Run: composer install --no-dev --prefer-dist -d ${INSTALL_DIR}"
fi

# ---- Step 6: Run database migrations ----
info "Checking for database migrations..."
PHP_CLI=$(command -v php 2>/dev/null || true)
if [[ -z "$PHP_CLI" ]]; then
    warn "php CLI not found — skipping explicit migration check. Migrations run automatically on first page load."
elif [[ -f "$INSTALL_DIR/database/ncc.sqlite" ]]; then
    # Trigger migration by loading the app (db.php runs migrations on connect)
    if "$PHP_CLI" -r "
        require '${INSTALL_DIR}/includes/bootstrap.php';
        get_db();
        echo 'Migrations OK';
    " 2>&1; then
        success "Database schema up to date"
    else
        warn "Migration check returned an error — check PHP error logs."
        warn "You can run manually: php -r \"require '${INSTALL_DIR}/includes/bootstrap.php'; get_db();\""
    fi
else
    info "No existing database — will be created on first page load"
fi

# ---- Step 7: Ensure OPcache is configured ----
_PHP_VER=$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;' 2>/dev/null || true)
_opcache_ini=""
if [[ -n "$_PHP_VER" && -d "/etc/php/${_PHP_VER}/fpm/conf.d" ]]; then
    _opcache_ini="/etc/php/${_PHP_VER}/fpm/conf.d/99-ncc-opcache.ini"
elif [[ -d "/etc/php.d" ]]; then
    _opcache_ini="/etc/php.d/99-ncc-opcache.ini"
fi
if [[ -n "$_opcache_ini" && ! -f "$_opcache_ini" ]]; then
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
    info "PHP OPcache config written to ${_opcache_ini}"
fi
unset _opcache_ini _PHP_VER

# ---- Step 7b: Reload PHP-FPM ----
FPM_SERVICE=$(systemctl list-unit-files 2>/dev/null | grep -oP 'php[\d.]+-fpm' | head -1 || true)
if [[ -n "$FPM_SERVICE" ]] && systemctl is-active --quiet "$FPM_SERVICE" 2>/dev/null; then
    systemctl reload "$FPM_SERVICE" 2>/dev/null || systemctl restart "$FPM_SERVICE" 2>/dev/null
    success "${FPM_SERVICE} reloaded"
fi

# ---- Step 8: Verify Alert Scheduler cron job ----
CRON_FILE="/etc/cron.d/ncc-alerts"
_PHP_CRON=$(command -v php 2>/dev/null || echo "/usr/bin/php")
DISPATCH_SCRIPT="${INSTALL_DIR}/public/api/alert_dispatch.php"

if [[ -f "$CRON_FILE" ]]; then
    echo "* * * * * ${WEB_USER} ${_PHP_CRON} ${DISPATCH_SCRIPT}" > "$CRON_FILE"
    chmod 644 "$CRON_FILE"
    success "Alert Scheduler cron job updated"
else
    info "Alert Scheduler cron job not installed. Run install.sh or:"
    echo -e "  ${BOLD}echo '* * * * * ${WEB_USER} ${_PHP_CRON} ${DISPATCH_SCRIPT}' > ${CRON_FILE}${NC}"
fi

# ---- Step 8b: Verify UISP cache refresh cron job ----
UISP_CRON_FILE="/etc/cron.d/ncc-uisp"
UISP_CRON_SCRIPT="${INSTALL_DIR}/public/api/uisp_cron.php"

if [[ -f "$UISP_CRON_FILE" ]]; then
    echo "*/5 * * * * ${WEB_USER} ${_PHP_CRON} ${UISP_CRON_SCRIPT}" > "$UISP_CRON_FILE"
    chmod 644 "$UISP_CRON_FILE"
    success "UISP cache refresh cron job updated"
else
    info "UISP cache refresh cron job not installed. Run install.sh or:"
    echo -e "  ${BOLD}echo '*/5 * * * * ${WEB_USER} ${_PHP_CRON} ${UISP_CRON_SCRIPT}' > ${UISP_CRON_FILE}${NC}"
fi

# ---- Step 9: Web server config (Caddy, or legacy Nginx) ----
_patch_rc=0
if [[ -f /etc/caddy/Caddyfile ]] && grep -q 'Managed by NetworkCommandCenter' /etc/caddy/Caddyfile 2>/dev/null; then
    info "Validating Caddy configuration..."
    if caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile >/dev/null 2>&1; then
        if systemctl reload caddy 2>/dev/null || systemctl restart caddy 2>/dev/null; then
            success "Caddy config valid and reloaded"
        else
            warn "Caddy config is valid but the service did not reload (check: journalctl -u caddy)"
        fi
    else
        _patch_rc=3
        err "Caddy config validation failed. The running config was not changed."
        err "Fix /etc/caddy/Caddyfile, then run: sudo caddy validate --config /etc/caddy/Caddyfile"
    fi
else

# 9a: gzip — critical for large UISP JSON responses (10MB → ~1MB)
_ncc_nginx=$(detect_nginx_conf 2>/dev/null || true)
if [[ -n "$_ncc_nginx" && -f "$_ncc_nginx" ]]; then
    if ! grep -q 'gzip on' "$_ncc_nginx" 2>/dev/null; then
        info "Adding gzip settings to Nginx config (${_ncc_nginx})..."
        cp "$_ncc_nginx" "${_ncc_nginx}.bak"
        awk '
/index index\.php;/ {
    print
    print ""
    print "    # Gzip compression — reduces large JSON API responses ~10x"
    print "    gzip on;"
    print "    gzip_vary on;"
    print "    gzip_proxied any;"
    print "    gzip_comp_level 5;"
    print "    gzip_min_length 1024;"
    print "    gzip_types text/plain text/css application/json application/javascript text/xml application/xml text/javascript;"
    next
}
{ print }
' "$_ncc_nginx" > "${_ncc_nginx}.new" && mv "${_ncc_nginx}.new" "$_ncc_nginx"
        if nginx -t 2>/dev/null; then
            systemctl reload nginx 2>/dev/null || true
            success "Nginx gzip enabled and reloaded"
        else
            cp "${_ncc_nginx}.bak" "$_ncc_nginx"
            warn "Nginx gzip patch failed nginx -t check — config restored from backup"
        fi
    else
        success "Nginx gzip already configured"
    fi
fi

# 9b: SSE location blocks
info "Checking nginx config for missing SSE endpoint blocks..."
patch_nginx_sse || _patch_rc=$?
case "$_patch_rc" in
    0) success "Nginx SSE config is up to date" ;;
    1) success "Nginx config patched and reloaded (new SSE location blocks added)" ;;
    2) warn "NCC nginx config not found at /etc/nginx/sites-available/ncc or /etc/nginx/conf.d/ncc.conf"
       warn "If you used a custom nginx setup, add these location blocks manually:"
       echo ""
       echo "    location = /api/bgp_identify.php {"
       echo "        include fastcgi_params;"
       echo "        fastcgi_pass <your-fpm-socket>;"
       echo "        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;"
       echo "        fastcgi_read_timeout 600;"
       echo "        fastcgi_buffering off;"
       echo "    }"
       echo ""
       echo "    location = /api/push_scan.php {"
       echo "        include fastcgi_params;"
       echo "        fastcgi_pass <your-fpm-socket>;"
       echo "        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;"
       echo "        fastcgi_read_timeout 600;"
       echo "        fastcgi_buffering off;"
       echo "    }"
       echo ""
       ;;
    3) err  "Nginx patch was applied but failed nginx -t — config has been restored from backup"
       err  "Run the following to regenerate the config from scratch:"
       err  "  sudo bash ${SCRIPT_DIR}/update.sh --repair-nginx"
       ;;
    4) warn "SSE endpoint blocks are missing but could not be inserted automatically"
       warn "Run the following to regenerate the config from scratch:"
       warn "  sudo bash ${SCRIPT_DIR}/update.sh --repair-nginx"
       ;;
esac

fi

# ---- Step 9b: Install the n8n config helper (Integrations -> n8n tab) ----
if systemctl list-unit-files ncc-n8n.service 2>/dev/null | grep -q '^ncc-n8n.service' && [[ -f "${SCRIPT_DIR}/deploy/n8n/ncc-n8n-config" ]]; then
    install -m 0755 -o root -g root "${SCRIPT_DIR}/deploy/n8n/ncc-n8n-config" /usr/local/bin/ncc-n8n-config
    install -d -m 0755 -o root -g root /usr/local/lib/ncc
    install -m 0644 -o root -g root "${SCRIPT_DIR}/deploy/n8n/n8n-settings.json" /usr/local/lib/ncc/n8n-settings.json
    if ! command -v sudo &>/dev/null; then
        if command -v apt-get &>/dev/null; then
            apt-get update -qq >/dev/null 2>&1 || true
            apt-get install -y -qq sudo >/dev/null 2>&1 || true
        elif command -v dnf &>/dev/null; then
            dnf install -y -q sudo >/dev/null 2>&1 || true
        elif command -v yum &>/dev/null; then
            yum install -y -q sudo >/dev/null 2>&1 || true
        fi
    fi
    if command -v sudo &>/dev/null && [[ "${WEB_USER:-}" =~ ^[a-z_][a-z0-9_-]*$ ]]; then
        _n8n_sudo_tmp="$(mktemp)"
        printf '# NetworkCommandCenter: allow the web user to apply allowlisted n8n server settings.\n%s ALL=(root) NOPASSWD: /usr/local/bin/ncc-n8n-config ""\n' "$WEB_USER" > "$_n8n_sudo_tmp"
        if command -v visudo &>/dev/null && ! visudo -cf "$_n8n_sudo_tmp" >/dev/null 2>&1; then
            rm -f "$_n8n_sudo_tmp"
            warn "Could not validate the sudoers rule for ncc-n8n-config"
        else
            install -d -m 0750 /etc/sudoers.d
            install -m 0440 -o root -g root "$_n8n_sudo_tmp" /etc/sudoers.d/ncc-n8n-config
            rm -f "$_n8n_sudo_tmp"
            success "n8n config helper installed"
        fi
    else
        warn "n8n config helper installed, but sudo or the web user was not found; Integrations n8n tab cannot apply settings"
    fi
fi

# ---- Step 10: Update n8n when installed ----
if systemctl list-unit-files ncc-n8n.service 2>/dev/null | grep -q '^ncc-n8n.service'; then
    if [[ "${NCC_SKIP_N8N_UPDATE:-0}" == "1" || "${NCC_UPDATE_N8N:-0}" != "1" ]]; then
        info "n8n update skipped (set NCC_UPDATE_N8N=1 to update n8n during an NCC update)"
    elif [[ -x "${SCRIPT_DIR}/deploy/n8n/update-n8n.sh" || -f "${SCRIPT_DIR}/deploy/n8n/update-n8n.sh" ]]; then
        info "Updating n8n (backup, health check, rollback on failure)..."
        if bash "${SCRIPT_DIR}/deploy/n8n/update-n8n.sh"; then
            success "n8n updated"
        else
            warn "n8n update did not succeed. Check: journalctl -u ncc-n8n -n 80"
        fi
    else
        warn "n8n is installed but deploy/n8n/update-n8n.sh was not found — skipping"
    fi
fi

# ---- Done ----
echo ""
echo -e "${GREEN}========================================${NC}"
echo -e "${GREEN}  Update Complete!${NC}"
echo -e "${GREEN}========================================${NC}"
echo ""
echo -e "  Backup saved to: ${CYAN}${BACKUP_PATH}${NC}"
if [[ -n "${COMMIT:-}" ]]; then
    echo -e "  Version:         ${CYAN}${COMMIT}${NC}"
fi
if [[ "$_patch_rc" -ge 3 ]]; then
    echo ""
    if [[ -f /etc/caddy/Caddyfile ]] && grep -q 'Managed by NetworkCommandCenter' /etc/caddy/Caddyfile 2>/dev/null; then
        echo -e "  ${YELLOW}Action required — Caddy config needs attention:${NC}"
        echo -e "  ${BOLD}sudo caddy validate --config /etc/caddy/Caddyfile${NC}"
    else
        echo -e "  ${YELLOW}Action required — nginx SSE config needs attention:${NC}"
        echo -e "  ${BOLD}sudo bash ${SCRIPT_DIR}/update.sh --repair-nginx${NC}"
    fi
fi
echo ""
