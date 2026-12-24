# Troubleshooting

## 500 errors on all pages after running `update.sh`

**Most likely cause:** File permissions were not reset after the code sync. This can happen if an earlier step in the update (e.g. `composer install`) exited with an error before the `chown` step ran.

**Fix:**

```bash
sudo chown -R www-data:www-data /var/www/ncc
sudo chmod -R 750 /var/www/ncc
sudo chmod -R 770 /var/www/ncc/database
sudo chmod 640 /var/www/ncc/config/app.php
sudo systemctl reload php8.2-fpm   # adjust PHP version as needed
```

Then check the PHP-FPM error log for the underlying cause:

```bash
sudo tail -50 /var/log/php8.2-fpm.log      # Debian/Ubuntu
sudo tail -50 /var/log/php-fpm/error.log   # RHEL/CentOS
sudo journalctl -u php8.2-fpm -n 50
```

## Restoring the database from a pre-update backup

Every `update.sh` run creates a timestamped backup **before** touching anything. If your data appears missing, restore it:

```bash
# List available backups (newest first)
ls -lt /var/www/ncc/backups/

# Restore the database from the most recent backup
sudo cp /var/www/ncc/backups/YYYYMMDD_HHMMSS/ncc.sqlite /var/www/ncc/database/ncc.sqlite
sudo chown www-data:www-data /var/www/ncc/database/ncc.sqlite
sudo chmod 660 /var/www/ncc/database/ncc.sqlite
```

The backup also contains `app.php` if your config was somehow lost:

```bash
sudo cp /var/www/ncc/backups/YYYYMMDD_HHMMSS/app.php /var/www/ncc/config/app.php
sudo chown www-data:www-data /var/www/ncc/config/app.php
sudo chmod 640 /var/www/ncc/config/app.php
```

## Database schema errors / migration failures

If pages load but data is missing or you see SQL errors in the logs, a migration may have failed. To re-trigger migrations manually:

```bash
php -r "
    require '/var/www/ncc/includes/bootstrap.php';
    get_db();
    echo 'Migrations complete' . PHP_EOL;
"
```

If that reports an error, the schema version may be stuck. Check the current version:

```bash
sqlite3 /var/www/ncc/database/ncc.sqlite "SELECT version FROM schema_version;"
```

The database can be inspected or repaired directly:

```bash
sqlite3 /var/www/ncc/database/ncc.sqlite ".tables"
sqlite3 /var/www/ncc/database/ncc.sqlite ".schema"
```

## Composer install fails (missing PHP packages)

If `composer install` fails during an update (e.g. no internet access on the server), run it manually once the issue is resolved:

```bash
rm -rf /var/www/ncc/vendor
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --prefer-dist --optimize-autoloader -d /var/www/ncc
```

If the server has no outbound internet access, install dependencies on a machine that does, then copy the `vendor/` directory:

```bash
# On dev machine
composer install --no-dev --optimize-autoloader
rsync -a vendor/ user@your-server:/var/www/ncc/vendor/
```

## Caddy: scans don't stream, WebSocket or /scripts fails

Check the service and the config:

```bash
sudo caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile
sudo systemctl reload caddy
sudo journalctl -u caddy -n 50 --no-pager
sudo systemctl status ncc-collab ncc-n8n
```

On a legacy Nginx install run `sudo bash /path/to/update.sh --repair-nginx` instead.

## n8n tab is blank or shows a frame error

Confirm n8n is running (`curl -fsS http://127.0.0.1:5678/healthz`), the private editor URL in Automations → Settings matches the editor origin (`https://<ncc-host>:9443`, set by the installer), and the editor Caddy site is reachable from your private network. Check `sudo caddy validate --config /etc/caddy/Caddyfile`, `curl -skI https://<ncc-host>:9443/`, and `journalctl -u ncc-n8n -n 80`. The public n8n hostname intentionally returns 404 for the editor and login.

## Collaborative editor won't connect

Check `sudo systemctl status ncc-collab` and `journalctl -u ncc-collab -n 50`. The service reads `/etc/ncc/collab.env` (secret derived from `config/app.php`), listens on `127.0.0.1:8787`, and needs `/var/lib/ncc/scripts` and `/var/lib/ncc/collab-state` owned by the web user.

## Script fetch returns 403

The source IP is not in `scripts_allowed_sources` (empty means deny all). Add the router/mikrotik IP or CIDR in Scripting Portal → Fetch access, and check the fetch log for the recorded source IP. The deployment server must be able to reach the NCC host on HTTPS at `/scripts/<name>.rsc`.
