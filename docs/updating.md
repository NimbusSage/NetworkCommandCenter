# Updating

NCC is designed so that updates never touch your user data. Your config, database, script repository and Caddy/n8n setup are always preserved.

## Quick Update (recommended)

```bash
cd /path/to/cloned/repo
git pull
sudo ./update.sh
```

Or if your install directory is itself a git repo:

```bash
cd /var/www/ncc
sudo ./update.sh    # runs git pull automatically
```

The update script will:
1. Back up config and database to `backups/<timestamp>/`
2. Sync new code (skipping `config/app.php`, `database/*.sqlite`, `backups/`, `node_modules/`)
3. Ensure the script repository and collab state folders exist
4. Update the collaborative editor service (npm dependencies + systemd restart)
5. Run `composer install` to update/install PHP dependencies
6. Apply any new database migrations automatically (existing data is never lost)
7. Fix file permissions and reload PHP-FPM
8. Validate and reload Caddy (legacy Nginx installs keep the existing SSE patch path)
9. Optionally update n8n when installed — backup, npm install, health check, automatic rollback (`NCC_UPDATE_N8N=1`; skipped by default)
10. Update the Alert Scheduler and UISP cron job paths if already installed

## What's Preserved on Every Update

| Path | Contains | Touched by update? |
|------|----------|--------------------|
| `config/app.php` | Encryption key, app settings | **Never** |
| `database/ncc.sqlite` | All user data, credentials, alerts, logs | **Never** |
| `backups/` | Automatic pre-update backups | **Never** |
| `/etc/caddy/Caddyfile` | Web server setup, HTTPS, domains | **Never** (validated and reloaded only) |
| `/var/lib/ncc/scripts` | Hosted scripts and their git history | **Never** |
| `/var/lib/ncc/collab-state` | Live editor shared state | **Never** |
| `/etc/ncc/collab.env`, `/etc/n8n/n8n.env` | Service secrets | **Never** (collab env created if missing; n8n env kept) |
| Legacy Nginx config | Existing Nginx installs only | **Never** (SSE blocks patched additively) |

## Manual Update

```bash
cd /var/www/ncc
git pull
composer install --no-dev --optimize-autoloader
sudo chown -R www-data:www-data /var/www/ncc
sudo chmod -R 770 /var/www/ncc/database
sudo systemctl reload php*-fpm
# Migrations run automatically on next page load
```

## Database Migrations

NCC uses automatic versioned migrations. When new features add tables or columns, the migration runs on first page load after an update — no manual SQL needed.

- Tracks schema version in a `schema_version` table
- Applies only new migrations (never re-runs old ones)
- Wraps each migration in a transaction (rolls back on failure)
- Safe to run repeatedly (`CREATE TABLE IF NOT EXISTS`, `ADD COLUMN`, etc.)
