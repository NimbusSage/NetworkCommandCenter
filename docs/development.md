# Development

## Project Structure

```
NetworkCommandCenter/
├── config/
│   ├── app.example.php          # Config template (tracked in git)
│   └── app.php                  # Active config (generated, NOT in git)
├── database/
│   └── ncc.sqlite               # SQLite database (auto-created, NOT in git)
├── backups/                     # Pre-update backups (auto-created, NOT in git)
├── includes/
│   ├── bootstrap.php            # App initialization, config loader, security headers
│   ├── auth.php                 # Authentication, sessions, throttling, 2FA flow
│   ├── totp.php                 # TOTP (RFC 6238) and recovery codes
│   ├── permissions.php          # Role permission matrix and gates
│   ├── settings.php             # app_settings key/value store
│   ├── scripts_helpers.php      # Script repo, git history, allowlist and tokens
│   ├── crypto.php               # AES-256-GCM encrypt/decrypt + legacy CBC migration helpers
│   ├── db.php                   # SQLite singleton + versioned migration runner
│   ├── alert_helpers.php        # Alert dispatch, markdown→HTML, SMTP/webhook send
│   ├── n8n_helpers.php          # Integrations n8n tab: validation + root helper call
│   ├── n8n_catalog.php          # n8n settings catalog, shared with the root helper
│   ├── n8n_packages.php         # n8n community packages: inspection and approval
│   ├── n8n_history.php          # n8n configuration change history (redacted)
│   ├── n8n_ui.php               # n8n settings page helpers
│   ├── oxidized_helpers.php     # Oxidized API client
│   ├── uisp_helpers.php         # UISP API client and cache
│   ├── qr.php                   # QR code for TOTP enrolment
│   ├── ncc_logger.php           # Application log
│   ├── header.php               # Page header + sidebar nav
│   ├── footer.php               # Page footer
│   └── nav_items.php            # Navigation config (edit to add tools)
├── public/                      # Document root (Caddy points here)
│   ├── index.php                # Dashboard
│   ├── login.php                # Two-step login / first-run setup
│   ├── mfa.php                  # TOTP / recovery code verification
│   ├── totp_setup.php           # First-sign-in TOTP enrolment
│   ├── security.php             # Own account: password, 2FA, recovery codes, sessions
│   ├── admin.php                # Admin: users, roles, logs, settings
│   ├── scripts.php              # Script library, history, fetch access
│   ├── script_editor.php        # Collaborative editor page
│   ├── script_fetch.php         # /scripts/<name>.rsc handler
│   ├── automations.php          # Embedded n8n workspace
│   ├── logout.php               # Session logout (POST + CSRF)
│   ├── getBGPpeers.php          # BGP Peer Collector + Identification UI
│   ├── pushCommand.php          # Command Pusher UI
│   ├── alertScheduler.php       # Alert Scheduler UI
│   ├── oxidized.php             # Oxidized Configs UI
│   ├── uispDashboard.php        # UISP Dashboard UI
│   ├── uispSites.php            # Site Explorer UI
│   ├── integrations.php         # UISP, Oxidized and n8n settings
│   ├── partials/                # Page fragments for the n8n settings
│   ├── api/
│   │   ├── bgp.php              # BGP Collector API (CRUD + collect)
│   │   ├── bgp_identify.php     # BGP Identification SSE streaming endpoint
│   │   ├── bgp_identify_worker.php  # CLI subprocess — SSH + identify one peer
│   │   ├── push.php             # Command Pusher API (CRUD + profiles)
│   │   ├── push_scan.php        # Command Pusher SSE streaming endpoint
│   │   ├── push_worker.php      # CLI subprocess — discover + SSH one host
│   │   ├── alerts.php           # Alert Scheduler API (webhooks, SMTP, templates, alerts)
│   │   ├── n8n.php              # Integrations -> n8n server settings API
│   │   ├── dashboard.php        # Dashboard metrics API
│   │   ├── oxidized.php         # Oxidized proxy API
│   │   ├── scripts.php          # Script hosting API
│   │   ├── uisp.php             # UISP API: devices, statistics, sites
│   │   ├── uisp_cron.php        # CLI-only UISP cache refresh
│   │   ├── user.php             # Users, account security and roles API
│   │   └── alert_dispatch.php   # CLI-only cron dispatcher (runs every minute)
│   ├── css/
│   │   └── style.css            # Application styles
│   └── js/
│       └── app.js               # Core JavaScript utilities
├── collab/                      # Yjs WebSocket collaborative editor service (Node)
├── editor/                      # Editor front-end source (esbuild bundle in public/js)
├── deploy/
│   ├── caddy/                   # Caddyfile template + render.php
│   ├── certs/                   # certbot deploy hook
│   ├── n8n/                     # n8n env template, systemd unit, install/update scripts
│   └── collab/                  # ncc-collab systemd unit
├── docs/                        # Documentation
├── tests/                       # Dependency-free PHP test suite (`php tests/run.php`)
├── vendor/                      # Composer dependencies (NOT in git)
├── nginx.conf.example           # Legacy Nginx site config template
├── install.sh                   # First-time install script (Caddy + collab + optional n8n)
├── update.sh                    # Safe update script
├── composer.json                # PHP dependencies
└── README.md
```

## Adding New Tools

1. Create `public/myTool.php`:

```php
<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_auth();

$page_title = 'My Tool';
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Your tool HTML here -->

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
```

2. Register it in `includes/nav_items.php`:

```php
[
    'category' => 'My Category',
    'items' => [
        [
            'title' => 'My Tool',
            'icon'  => 'fa-solid fa-wrench',
            'url'   => '/myTool.php',
        ],
    ],
],
```

The sidebar updates automatically. For tools with long-running operations, follow the SSE pattern used by `bgp_identify.php` / `push_scan.php`. On Caddy, add the endpoint to the `@sse` matcher in `deploy/caddy/Caddyfile.template` (the template already disables buffering for known SSE endpoints) and re-render `/etc/caddy/Caddyfile`. Legacy Nginx installs get the block from `update.sh` or `--repair-nginx`.
