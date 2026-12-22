<?php
/**
 * Database connection and automatic migrations (SQLite)
 *
 * On every connection, this checks the schema version and applies any
 * new migrations. Migrations are defined in the $migrations array below.
 *
 * To add a migration for a new feature:
 *   1. Add a new entry to $migrations with the next sequential version number
 *   2. Write SQL using IF NOT EXISTS / IF NOT NULL checks so it's idempotent
 *   3. That's it — it runs automatically on next page load or update
 */

function get_db(): SQLite3 {
    static $db = null;
    if ($db === null) {
        $config = get_config();
        $db_path = $config['db_path'];
        $db_dir = dirname($db_path);

        if (!is_dir($db_dir)) {
            mkdir($db_dir, 0750, true);
        }

        $db = new SQLite3($db_path);
        $db->busyTimeout(5000);
        $db->exec('PRAGMA journal_mode=WAL');
        $db->exec('PRAGMA foreign_keys=ON');

        run_migrations($db);

        // One-time per-process upgrade of legacy unauthenticated ciphertexts.
        static $crypto_migrated = false;
        if (!$crypto_migrated) {
            $crypto_migrated = true;
            if (function_exists('crypto_migrate_legacy_values')) {
                try {
                    crypto_migrate_legacy_values($db);
                } catch (Throwable $e) {
                    if (function_exists('ncc_log')) {
                        ncc_log('ERROR', 'migration', 'Legacy credential migration failed: ' . $e->getMessage());
                    }
                }
            }
        }
    }
    return $db;
}

/**
 * Sequential migrations. Each entry is a version number => SQL string.
 *
 * Rules:
 *   - NEVER modify or remove an existing migration
 *   - ALWAYS add new migrations at the end with the next version number
 *   - Use CREATE TABLE IF NOT EXISTS / ALTER TABLE ... ADD COLUMN etc.
 *   - Multiple statements in one migration are fine (separated by ;)
 */
function get_migrations(): array {
    return [

        // v1 — Initial schema
        1 => <<<'SQL'
            CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT UNIQUE NOT NULL,
                password_hash TEXT NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE IF NOT EXISTS bgp_routers (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                ip_address TEXT NOT NULL,
                ssh_user TEXT NOT NULL DEFAULT 'admin',
                enabled INTEGER DEFAULT 1,
                sort_order INTEGER DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE IF NOT EXISTS ssh_passwords (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                label TEXT NOT NULL DEFAULT '',
                password_encrypted TEXT NOT NULL,
                sort_order INTEGER DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE IF NOT EXISTS collection_log (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                router_id INTEGER,
                status TEXT NOT NULL,
                peer_count INTEGER DEFAULT 0,
                message TEXT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (router_id) REFERENCES bgp_routers(id) ON DELETE SET NULL
            );
        SQL,

        // v2 — Add SSH username to credentials (user/password combos instead of password-only)
        2 => "ALTER TABLE ssh_passwords ADD COLUMN ssh_user TEXT NOT NULL DEFAULT 'admin';",

        // v3 — Configurable peer identity filters (replaces hardcoded backhaul/pppoe)
        3 => "CREATE TABLE IF NOT EXISTS peer_filters (
                  id INTEGER PRIMARY KEY AUTOINCREMENT,
                  label TEXT NOT NULL,
                  match_string TEXT NOT NULL,
                  sort_order INTEGER DEFAULT 0,
                  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
              );",

        // v4 — Command Pusher: subnet targets, SSH credentials, custom command profiles
        4 => "CREATE TABLE IF NOT EXISTS push_subnets (
                  id INTEGER PRIMARY KEY AUTOINCREMENT,
                  label TEXT NOT NULL DEFAULT '',
                  cidr TEXT NOT NULL,
                  enabled INTEGER DEFAULT 1,
                  sort_order INTEGER DEFAULT 0,
                  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
              );

              CREATE TABLE IF NOT EXISTS push_credentials (
                  id INTEGER PRIMARY KEY AUTOINCREMENT,
                  label TEXT NOT NULL,
                  username TEXT NOT NULL DEFAULT 'admin',
                  password_encrypted TEXT,
                  ssh_port INTEGER DEFAULT 22,
                  sort_order INTEGER DEFAULT 0,
                  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
              );

              CREATE TABLE IF NOT EXISTS push_profiles (
                  id INTEGER PRIMARY KEY AUTOINCREMENT,
                  label TEXT NOT NULL,
                  device_type TEXT NOT NULL DEFAULT 'custom',
                  commands_json TEXT NOT NULL DEFAULT '[]',
                  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
              );",

        // v5 — Alert Scheduler: Google Chat webhooks and scheduled/recurring alerts
        5 => "CREATE TABLE IF NOT EXISTS alert_webhooks (
                  id INTEGER PRIMARY KEY AUTOINCREMENT,
                  label TEXT NOT NULL,
                  webhook_url TEXT NOT NULL,
                  sort_order INTEGER DEFAULT 0,
                  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
              );

              CREATE TABLE IF NOT EXISTS scheduled_alerts (
                  id INTEGER PRIMARY KEY AUTOINCREMENT,
                  webhook_id INTEGER NOT NULL,
                  title TEXT,
                  message TEXT NOT NULL,
                  scheduled_at DATETIME NOT NULL,
                  recurrence TEXT NOT NULL DEFAULT 'none',
                  status TEXT NOT NULL DEFAULT 'active',
                  last_sent_at DATETIME,
                  last_error TEXT,
                  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                  FOREIGN KEY (webhook_id) REFERENCES alert_webhooks(id) ON DELETE CASCADE
              );",

        // v6 — Alert Scheduler: saveable templates, SMTP/email alerts, multi-webhook
        6 => "CREATE TABLE IF NOT EXISTS alert_templates (
                  id INTEGER PRIMARY KEY AUTOINCREMENT,
                  name TEXT NOT NULL,
                  title TEXT,
                  message TEXT NOT NULL,
                  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
              );

              CREATE TABLE IF NOT EXISTS smtp_senders (
                  id INTEGER PRIMARY KEY AUTOINCREMENT,
                  label TEXT NOT NULL,
                  host TEXT NOT NULL,
                  port INTEGER NOT NULL DEFAULT 587,
                  username TEXT NOT NULL,
                  password_encrypted TEXT,
                  from_email TEXT NOT NULL,
                  from_name TEXT DEFAULT '',
                  encryption TEXT NOT NULL DEFAULT 'starttls',
                  sort_order INTEGER DEFAULT 0,
                  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
              );

              ALTER TABLE scheduled_alerts ADD COLUMN service_type TEXT NOT NULL DEFAULT 'google_chat';
              ALTER TABLE scheduled_alerts ADD COLUMN webhook_ids TEXT;
              ALTER TABLE scheduled_alerts ADD COLUMN smtp_sender_id INTEGER;
              ALTER TABLE scheduled_alerts ADD COLUMN email_recipients TEXT;",

        // v7 — Make webhook_id nullable so email alerts (which have no webhook) can be inserted.
        //       v5 created it as INTEGER NOT NULL; SQLite requires a table rebuild to drop NOT NULL.
        7 => "CREATE TABLE scheduled_alerts_new (
                  id INTEGER PRIMARY KEY AUTOINCREMENT,
                  service_type TEXT NOT NULL DEFAULT 'google_chat',
                  webhook_id INTEGER,
                  webhook_ids TEXT,
                  smtp_sender_id INTEGER,
                  email_recipients TEXT,
                  title TEXT,
                  message TEXT NOT NULL,
                  scheduled_at DATETIME NOT NULL,
                  recurrence TEXT NOT NULL DEFAULT 'none',
                  status TEXT NOT NULL DEFAULT 'active',
                  last_sent_at DATETIME,
                  last_error TEXT,
                  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                  FOREIGN KEY (webhook_id) REFERENCES alert_webhooks(id) ON DELETE CASCADE
              );
              INSERT INTO scheduled_alerts_new
                  (id, service_type, webhook_id, webhook_ids, smtp_sender_id, email_recipients,
                   title, message, scheduled_at, recurrence, status, last_sent_at, last_error, created_at)
              SELECT id, service_type, webhook_id, webhook_ids, smtp_sender_id, email_recipients,
                     title, message, scheduled_at, recurrence, status, last_sent_at, last_error, created_at
              FROM scheduled_alerts;
              DROP TABLE scheduled_alerts;
              ALTER TABLE scheduled_alerts_new RENAME TO scheduled_alerts;",

        // v8 — UISP Dashboard: store UISP server connections (URL + encrypted API key)
        8 => "CREATE TABLE IF NOT EXISTS uisp_servers (
                  id INTEGER PRIMARY KEY AUTOINCREMENT,
                  label TEXT NOT NULL,
                  api_url TEXT NOT NULL,
                  api_key_encrypted TEXT NOT NULL,
                  verify_ssl INTEGER NOT NULL DEFAULT 0,
                  enabled INTEGER NOT NULL DEFAULT 1,
                  sort_order INTEGER DEFAULT 0,
                  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
              );",

        // v9 — UISP per-server timeouts (0 = use global config default)
        9 => "ALTER TABLE uisp_servers ADD COLUMN timeout_quick INTEGER NOT NULL DEFAULT 0;
              ALTER TABLE uisp_servers ADD COLUMN timeout_large INTEGER NOT NULL DEFAULT 0;",

        // v10 — UISP per-server device list cache TTL (0 = use global config default of 1800s)
        10 => "ALTER TABLE uisp_servers ADD COLUMN cache_ttl_devices INTEGER NOT NULL DEFAULT 0;",

        // v11 — UISP CRM API key (separate from NMS key; used for service plan management)
        11 => "ALTER TABLE uisp_servers ADD COLUMN crm_api_key_encrypted TEXT NOT NULL DEFAULT '';",

        // v12 — User roles (admin = full access, tech = User Manager only).
        //        Existing single user becomes 'admin' via the column default.
        12 => "ALTER TABLE users ADD COLUMN role TEXT NOT NULL DEFAULT 'admin';",

        // v13 — Account security: TOTP 2FA, server-side sessions, login throttling,
        //        role permission matrix and app settings. Existing users keep access
        //        and are asked to enrol TOTP on next login.
        13 => "ALTER TABLE users ADD COLUMN totp_secret_encrypted TEXT NOT NULL DEFAULT '';
              ALTER TABLE users ADD COLUMN totp_enabled INTEGER NOT NULL DEFAULT 0;
              ALTER TABLE users ADD COLUMN totp_recovery_hashes TEXT NOT NULL DEFAULT '';
              ALTER TABLE users ADD COLUMN totp_last_step INTEGER NOT NULL DEFAULT 0;
              ALTER TABLE users ADD COLUMN disabled INTEGER NOT NULL DEFAULT 0;
              ALTER TABLE users ADD COLUMN must_change_password INTEGER NOT NULL DEFAULT 0;
              ALTER TABLE users ADD COLUMN last_login_at DATETIME;
              CREATE TABLE IF NOT EXISTS user_sessions (
                  id INTEGER PRIMARY KEY AUTOINCREMENT,
                  user_id INTEGER NOT NULL,
                  token_hash TEXT NOT NULL UNIQUE,
                  ip TEXT NOT NULL DEFAULT '',
                  user_agent TEXT NOT NULL DEFAULT '',
                  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                  last_seen_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                  expires_at DATETIME NOT NULL,
                  revoked_at DATETIME,
                  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
              );
              CREATE TABLE IF NOT EXISTS login_attempts (
                  id INTEGER PRIMARY KEY AUTOINCREMENT,
                  username TEXT NOT NULL DEFAULT '',
                  ip TEXT NOT NULL DEFAULT '',
                  success INTEGER NOT NULL DEFAULT 0,
                  attempted_at DATETIME DEFAULT CURRENT_TIMESTAMP
              );
              CREATE INDEX IF NOT EXISTS idx_login_attempts_time ON login_attempts(attempted_at);
              CREATE INDEX IF NOT EXISTS idx_login_attempts_user ON login_attempts(username, ip, attempted_at);
              CREATE TABLE IF NOT EXISTS role_permissions (
                  role TEXT NOT NULL,
                  permission TEXT NOT NULL,
                  PRIMARY KEY (role, permission)
              );
              CREATE TABLE IF NOT EXISTS app_settings (
                  key TEXT PRIMARY KEY,
                  value TEXT NOT NULL DEFAULT '',
                  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
              );
              INSERT OR IGNORE INTO role_permissions (role, permission) VALUES
                  ('tech','tools.dashboard'),('tech','tools.bgp'),('tech','tools.push'),
                  ('tech','tools.alerts'),('tech','tools.uisp'),('tech','scripts.view'),
                  ('tech','scripts.edit'),('tech','automations.view'),
                  ('viewer','tools.dashboard'),('viewer','scripts.view'),('viewer','automations.view');",

        // v14 — Script hosting: metadata for git-backed .rsc scripts + fetch log.
        14 => "CREATE TABLE IF NOT EXISTS scripts (
                  id INTEGER PRIMARY KEY AUTOINCREMENT,
                  name TEXT UNIQUE NOT NULL,
                  description TEXT NOT NULL DEFAULT '',
                  enabled INTEGER NOT NULL DEFAULT 1,
                  created_by TEXT NOT NULL DEFAULT '',
                  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                  updated_by TEXT NOT NULL DEFAULT '',
                  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
              );
              CREATE TABLE IF NOT EXISTS script_fetch_log (
                  id INTEGER PRIMARY KEY AUTOINCREMENT,
                  script_name TEXT NOT NULL,
                  ip TEXT NOT NULL DEFAULT '',
                  status INTEGER NOT NULL DEFAULT 200,
                  user_agent TEXT NOT NULL DEFAULT '',
                  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
              );
              CREATE INDEX IF NOT EXISTS idx_script_fetch_created ON script_fetch_log(created_at);
              CREATE INDEX IF NOT EXISTS idx_script_fetch_name ON script_fetch_log(script_name);",

        // v15 — Audit log for user and script administration actions.
        15 => "CREATE TABLE IF NOT EXISTS audit_log (
                  id INTEGER PRIMARY KEY AUTOINCREMENT,
                  user_id INTEGER,
                  username TEXT NOT NULL DEFAULT '',
                  action TEXT NOT NULL,
                  target TEXT NOT NULL DEFAULT '',
                  details TEXT NOT NULL DEFAULT '',
                  ip TEXT NOT NULL DEFAULT '',
                  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
              );
              CREATE INDEX IF NOT EXISTS idx_audit_created ON audit_log(created_at);",

        // v16 — n8n community packages and configuration change history.
        16 => "CREATE TABLE IF NOT EXISTS n8n_packages (
                  id INTEGER PRIMARY KEY AUTOINCREMENT,
                  name TEXT NOT NULL,
                  version TEXT NOT NULL,
                  integrity TEXT NOT NULL DEFAULT '',
                  allow_unverified INTEGER NOT NULL DEFAULT 0,
                  note TEXT NOT NULL DEFAULT '',
                  approved_by TEXT NOT NULL DEFAULT '',
                  approved_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  status TEXT NOT NULL DEFAULT 'approved',
                  last_checked_at TEXT,
                  last_error TEXT NOT NULL DEFAULT '',
                  UNIQUE(name)
              );
              CREATE TABLE IF NOT EXISTS n8n_config_history (
                  id INTEGER PRIMARY KEY AUTOINCREMENT,
                  ts TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  actor_id INTEGER NOT NULL DEFAULT 0,
                  actor_name TEXT NOT NULL DEFAULT '',
                  action TEXT NOT NULL,
                  changed_keys TEXT NOT NULL DEFAULT '[]',
                  before_json TEXT NOT NULL DEFAULT '{}',
                  after_json TEXT NOT NULL DEFAULT '{}',
                  result TEXT NOT NULL DEFAULT '',
                  message TEXT NOT NULL DEFAULT '',
                  revert_of INTEGER NOT NULL DEFAULT 0
              );
              CREATE INDEX IF NOT EXISTS idx_n8n_history_ts ON n8n_config_history(ts);",

        // v17 — Oxidized config backups: store Oxidized web servers (base URL +
        //        optional encrypted Basic auth). Tech role gets read access by default.
        17 => "CREATE TABLE IF NOT EXISTS oxidized_servers (
                  id INTEGER PRIMARY KEY AUTOINCREMENT,
                  label TEXT NOT NULL,
                  base_url TEXT NOT NULL,
                  verify_ssl INTEGER NOT NULL DEFAULT 1,
                  auth_username TEXT NOT NULL DEFAULT '',
                  auth_password_encrypted TEXT NOT NULL DEFAULT '',
                  enabled INTEGER NOT NULL DEFAULT 1,
                  sort_order INTEGER NOT NULL DEFAULT 0,
                  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
              );
              INSERT OR IGNORE INTO role_permissions (role, permission) VALUES ('tech','tools.oxidized');",
    ];
}

function run_migrations(SQLite3 $db): void {
    // Create the version tracking table if it doesn't exist
    $db->exec('CREATE TABLE IF NOT EXISTS schema_version (
        version INTEGER NOT NULL DEFAULT 0
    )');

    // Get current version
    $current = (int) $db->querySingle('SELECT version FROM schema_version LIMIT 1');

    // If no row exists yet, figure out if this is a fresh install or a pre-migration database
    if ($current === 0 && !$db->querySingle('SELECT COUNT(*) FROM schema_version')) {
        // Check if tables already exist from the old schema.sql approach
        $has_tables = $db->querySingle("SELECT name FROM sqlite_master WHERE type='table' AND name='users'");
        if ($has_tables) {
            // Existing database from before the migration system was added.
            // Mark v1 as applied since those tables already exist.
            $db->exec('INSERT INTO schema_version (version) VALUES (1)');
            $current = 1;
        } else {
            // Completely fresh database
            $db->exec('INSERT INTO schema_version (version) VALUES (0)');
        }
    }

    $migrations = get_migrations();
    $latest = empty($migrations) ? 0 : max(array_keys($migrations));

    if ($current >= $latest) {
        return; // Already up to date
    }

    // Apply each pending migration in order
    for ($v = $current + 1; $v <= $latest; $v++) {
        if (!isset($migrations[$v])) {
            continue;
        }

        $db->exec('BEGIN TRANSACTION');
        try {
            // exec() returns false on SQL error (does not throw by default).
            // Check explicitly so a failed migration doesn't silently bump the
            // schema version and leave the schema in a corrupt state.
            if ($db->exec($migrations[$v]) === false) {
                throw new \RuntimeException($db->lastErrorMsg());
            }
            if ($db->exec("UPDATE schema_version SET version = {$v}") === false) {
                throw new \RuntimeException($db->lastErrorMsg());
            }
            $db->exec('COMMIT');
        } catch (\Exception $e) {
            $db->exec('ROLLBACK');
            throw new \RuntimeException("Migration v{$v} failed: " . $e->getMessage());
        }
    }
}
