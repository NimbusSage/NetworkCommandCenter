<?php
/**
 * Integrations -> n8n API.
 *
 * Lets an admin / role with settings.manage read n8n server status, set the
 * n8n server SMTP settings (password reset, invites, failure alerts), change
 * a small allowlist of safe n8n runtime settings, clear SMTP and send a test
 * email. All writes go through the root helper /usr/local/bin/ncc-n8n-config.
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/n8n_catalog.php';
require_once __DIR__ . '/../../includes/n8n_helpers.php';
require_once __DIR__ . '/../../includes/n8n_packages.php';
require_once __DIR__ . '/../../includes/n8n_history.php';

set_time_limit(360);
header('Content-Type: application/json');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}
require_permission_api('settings.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    api_require_csrf();
}

$action = $_GET['action'] ?? '';
$write_actions = ['save_settings', 'save_advanced', 'save_smtp', 'clear_smtp', 'test_email', 'verify_2fa', 'packages_inspect', 'packages_approve', 'packages_remove', 'packages_import', 'backup_create', 'backup_restore', 'backup_export', 'update', 'rollback', 'timer', 'revert'];
if (in_array($action, $write_actions, true)) {
    api_require_method('POST');
}
$body = json_decode(file_get_contents('php://input'), true);
if (!is_array($body)) {
    $body = [];
}

try {
    switch ($action) {
        case 'status': {
            $res = n8n_helper_call(['action' => 'status']);
            echo json_encode($res);
            break;
        }

        case 'save_settings': {
            $raw_settings = is_array($body['settings'] ?? null) ? $body['settings'] : [];
            $settings = n8n_validate_settings($raw_settings, 'safe');
            if (!$settings) {
                throw new InvalidArgumentException('No settings were provided.');
            }
            $res = n8n_helper_call(['action' => 'apply', 'settings' => $settings]);
            if (empty($res['ok'])) {
                http_response_code(400);
                echo json_encode(['error' => $res['error'] ?? 'Could not save n8n settings.']);
                break;
            }
            n8n_history_record_apply('save_settings', $res);
            ncc_audit('integrations.n8n_settings_updated', 'n8n', ['keys' => array_keys($settings)]);
            echo json_encode($res);
            break;
        }

        case 'save_advanced': {
            require_permission_api('integrations.n8n.advanced');
            n8n_require_sudo();
            $settings = [];
            if (isset($body['settings']) && is_array($body['settings']) && $body['settings']) {
                $settings = n8n_validate_settings($body['settings'], 'dangerous');
            }
            $custom = [];
            $raw_custom = $body['custom'] ?? [];
            if (!is_array($raw_custom)) {
                throw new InvalidArgumentException('custom must be an object.');
            }
            foreach ($raw_custom as $raw_key => $raw_value) {
                $key = n8n_validate_custom_key((string)$raw_key);
                if ($raw_value === null) {
                    $custom[$key] = null;
                } else {
                    $custom[$key] = n8n_validate_custom_value($raw_value, false);
                }
            }
            $secret_keys = [];
            $raw_secret = $body['secret_keys'] ?? [];
            if (!is_array($raw_secret)) {
                throw new InvalidArgumentException('secret_keys must be a list.');
            }
            foreach ($raw_secret as $raw_key) {
                $key = n8n_validate_custom_key((string)$raw_key);
                if (!array_key_exists($key, $custom) || $custom[$key] === null) {
                    throw new InvalidArgumentException('A secret flag must belong to a custom key being set.');
                }
                if (!in_array($key, $secret_keys, true)) {
                    $secret_keys[] = $key;
                }
            }
            if (!$settings && !$custom) {
                throw new InvalidArgumentException('No settings were provided.');
            }
            $helper_payload = ['action' => 'apply'];
            if ($settings) {
                $helper_payload['settings'] = $settings;
            }
            if ($custom) {
                $helper_payload['custom'] = $custom;
                if ($secret_keys) {
                    $helper_payload['secret_keys'] = $secret_keys;
                }
            }
            $res = n8n_helper_call($helper_payload);
            if (empty($res['ok'])) {
                http_response_code(400);
                echo json_encode(['error' => $res['error'] ?? 'Could not save n8n settings.']);
                break;
            }
            n8n_history_record_apply('save_advanced', $res);
            ncc_audit('integrations.n8n_advanced_updated', 'n8n', [
                'keys' => array_keys($settings),
                'custom_keys' => array_keys($custom),
            ]);
            echo json_encode($res);
            break;
        }

        case 'verify_2fa': {
            require_permission_api('integrations.n8n.advanced');
            $code = $body['code'] ?? '';
            if (is_array($code) || is_object($code)) {
                $code = '';
            }
            $result = n8n_sudo_grant($code);
            if (empty($result['ok'])) {
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => $result['error'] ?? 'Verification failed.']);
                break;
            }
            ncc_audit('integrations.n8n_sudo_granted', 'n8n');
            echo json_encode(['ok' => true]);
            break;
        }

        case 'custom_keys': {
            require_permission_api('integrations.n8n.advanced');
            $res = n8n_helper_call(['action' => 'status']);
            if (empty($res['ok'])) {
                http_response_code(400);
                echo json_encode(['error' => $res['error'] ?? 'Could not read custom keys.']);
                break;
            }
            echo json_encode([
                'ok' => true,
                'custom' => $res['custom'] ?? [],
                'unmanaged' => $res['unmanaged'] ?? [],
            ]);
            break;
        }

        case 'packages_list': {
            require_permission_api('integrations.n8n.advanced');
            $rows = n8n_packages_all();
            foreach ($rows as &$row) {
                $note = json_decode((string)$row['note'], true);
                $note = is_array($note) ? $note : [];
                $row['install_scripts'] = isset($note['install_scripts']) && is_array($note['install_scripts'])
                    ? array_values($note['install_scripts']) : [];
                $row['description'] = (string)($note['description'] ?? '');
                $row['deprecated'] = (string)($note['deprecated'] ?? '');
                $row['verified'] = !empty($note['verified']);
            }
            unset($row);
            $instRes = n8n_helper_call(['action' => 'packages_installed']);
            $installed = !empty($instRes['ok']) && is_array($instRes['packages'] ?? null)
                ? $instRes['packages'] : [];
            $desired = n8n_packages_desired();
            $status = n8n_packages_status($installed, $desired);
            $blockers = n8n_packages_activation_blockers($installed, $desired);
            $state = n8n_helper_call(['action' => 'status']);
            $managed = !empty($state['ok']) && !empty($state['packages_managed']);
            echo json_encode([
                'ok' => true,
                'packages' => $rows,
                'installed' => $installed,
                'status' => $status,
                'blockers' => $blockers,
                'managed' => $managed,
                'helper_ok' => !empty($instRes['ok']) && !empty($state['ok']),
            ]);
            break;
        }

        case 'packages_inspect': {
            require_permission_api('integrations.n8n.advanced');
            n8n_require_sudo();
            $name = trim((string)($body['name'] ?? ''));
            $version = trim((string)($body['version'] ?? ''));
            if ($name === '' && isset($body['spec']) && is_string($body['spec'])) {
                [$name, $version] = n8n_package_split_spec($body['spec']);
            }
            if (($problem = n8n_package_name_problem($name)) !== null) {
                throw new InvalidArgumentException($problem);
            }
            if (($problem = n8n_package_version_problem($version)) !== null) {
                throw new InvalidArgumentException($problem);
            }
            try {
                $info = n8n_package_inspect($name, $version);
            } catch (NccRegistryUnavailable $e) {
                http_response_code(502);
                echo json_encode(['ok' => false, 'code' => 'registry_unavailable', 'error' => $e->getMessage()]);
                break;
            }
            echo json_encode(['ok' => true, 'package' => $info]);
            break;
        }

        case 'packages_approve': {
            require_permission_api('integrations.n8n.advanced');
            n8n_require_sudo();
            $name = trim((string)($body['name'] ?? ''));
            $version = trim((string)($body['version'] ?? ''));
            if ($name === '' && isset($body['spec']) && is_string($body['spec'])) {
                [$name, $version] = n8n_package_split_spec($body['spec']);
            }
            if (($problem = n8n_package_name_problem($name)) !== null) {
                throw new InvalidArgumentException($problem);
            }
            if (($problem = n8n_package_version_problem($version)) !== null) {
                throw new InvalidArgumentException($problem);
            }
            $allowUnverified = !empty($body['allow_unverified']);
            $manualIntegrity = trim((string)($body['integrity'] ?? ''));
            $manual = false;
            try {
                $info = n8n_package_inspect($name, $version);
            } catch (NccRegistryUnavailable $e) {
                if (!$allowUnverified) {
                    throw $e;
                }
                if (!preg_match('/^sha512-[A-Za-z0-9+\/=]{40,}$/', $manualIntegrity)) {
                    throw new InvalidArgumentException('Enter the exact sha512 checksum from the publisher when the registry is unreachable.');
                }
                $info = [
                    'name' => $name, 'version' => $version, 'integrity' => $manualIntegrity,
                    'description' => '', 'author' => '', 'maintainers' => [], 'license' => '',
                    'published_at' => '', 'unpacked_size' => 0, 'file_count' => 0,
                    'deprecated' => '', 'install_scripts' => [], 'verified' => false,
                ];
                $manual = true;
            }
            $existing = n8n_packages_desired();
            $desired = n8n_packages_merge($existing, [[
                'name' => $name, 'version' => $version, 'checksum' => (string)$info['integrity'],
            ]]);
            $state = n8n_helper_call(['action' => 'status']);
            if (empty($state['ok'])) {
                throw new RuntimeException('Could not read the current n8n package state.');
            }
            $managed = !empty($state['packages_managed']);
            if (!$managed) {
                $instRes = n8n_helper_call(['action' => 'packages_installed']);
                if (empty($instRes['ok'])) {
                    throw new RuntimeException('Could not list installed n8n packages.');
                }
                $blockers = n8n_packages_activation_blockers($instRes['packages'] ?? [], $desired);
                if ($blockers) {
                    http_response_code(409);
                    echo json_encode([
                        'ok' => false,
                        'code' => 'packages_blockers',
                        'error' => 'Existing community packages are installed but not approved: '
                            . implode(', ', $blockers) . '. Import them before enabling the managed list.',
                        'blockers' => $blockers,
                    ]);
                    break;
                }
            }
            $res = n8n_helper_call(['action' => 'apply', 'packages' => $desired], 340);
            if (empty($res['ok'])) {
                $out = ['error' => $res['error'] ?? 'Could not apply the package list.'];
                if (!empty($res['blockers'])) {
                    $out['blockers'] = $res['blockers'];
                    $out['code'] = 'packages_blockers';
                }
                http_response_code(400);
                echo json_encode($out);
                break;
            }
            n8n_packages_add([
                'name' => $name, 'version' => $version, 'integrity' => (string)$info['integrity'],
                'allow_unverified' => $manual ? 1 : 0,
                'note' => n8n_package_note($info, !$manual),
                'approved_by' => get_current_user_name(),
            ]);
            if (!empty($res['packages_status'])) {
                n8n_packages_record_status($res['packages_status']);
            }
            n8n_history_record_apply('packages_approve', $res, $name . '@' . $version);
            ncc_audit('integrations.n8n_package_approved', 'n8n', [
                'name' => $name, 'version' => $version,
                'verified' => !$manual,
                'install_scripts' => array_values(array_map('strval', (array)($info['install_scripts'] ?? []))),
            ]);
            echo json_encode($res);
            break;
        }

        case 'packages_remove': {
            require_permission_api('integrations.n8n.advanced');
            n8n_require_sudo();
            $id = (int)($body['id'] ?? 0);
            $row = null;
            foreach (n8n_packages_all() as $candidate) {
                if ((int)$candidate['id'] === $id) {
                    $row = $candidate;
                    break;
                }
            }
            if ($row === null) {
                throw new InvalidArgumentException('Package not found.');
            }
            $desired = array_values(array_filter(
                n8n_packages_desired(),
                static fn(array $pkg): bool => $pkg['name'] !== $row['name']
            ));
            $res = n8n_helper_call(['action' => 'apply', 'packages' => $desired], 340);
            if (empty($res['ok'])) {
                http_response_code(400);
                echo json_encode(['error' => $res['error'] ?? 'Could not apply the package list.']);
                break;
            }
            n8n_packages_remove($id);
            if (!empty($res['packages_status'])) {
                n8n_packages_record_status($res['packages_status']);
            }
            n8n_history_record_apply('packages_remove', $res, $row['name'] . '@' . $row['version']);
            ncc_audit('integrations.n8n_package_removed', 'n8n', [
                'name' => $row['name'], 'version' => $row['version'],
            ]);
            echo json_encode($res);
            break;
        }

        case 'packages_import': {
            require_permission_api('integrations.n8n.advanced');
            n8n_require_sudo();
            $instRes = n8n_helper_call(['action' => 'packages_installed']);
            if (empty($instRes['ok'])) {
                throw new RuntimeException('Could not list installed n8n packages.');
            }
            $installed = is_array($instRes['packages'] ?? null) ? $instRes['packages'] : [];
            $installedByName = [];
            foreach ($installed as $pkg) {
                $installedByName[(string)($pkg['name'] ?? '')] = (string)($pkg['version'] ?? '');
            }
            $desired = n8n_packages_desired();
            $blockers = n8n_packages_activation_blockers($installed, $desired);
            $imported = [];
            foreach ($blockers as $pkgName) {
                $pkgVersion = $installedByName[$pkgName] ?? '';
                if (($problem = n8n_package_name_problem($pkgName)) !== null) {
                    throw new InvalidArgumentException($problem);
                }
                if (($problem = n8n_package_version_problem($pkgVersion)) !== null) {
                    throw new InvalidArgumentException('Installed ' . $pkgName . ' has an unsupported version.');
                }
                $info = n8n_package_inspect($pkgName, $pkgVersion);
                $desired = n8n_packages_merge($desired, [[
                    'name' => $pkgName, 'version' => $pkgVersion, 'checksum' => (string)$info['integrity'],
                ]]);
                $imported[] = ['name' => $pkgName, 'version' => $pkgVersion, 'info' => $info];
            }
            $res = n8n_helper_call(['action' => 'apply', 'packages' => $desired], 340);
            if (empty($res['ok'])) {
                http_response_code(400);
                echo json_encode(['error' => $res['error'] ?? 'Could not apply the package list.']);
                break;
            }
            foreach ($imported as $item) {
                n8n_packages_add([
                    'name' => $item['name'], 'version' => $item['version'],
                    'integrity' => (string)$item['info']['integrity'], 'allow_unverified' => 0,
                    'note' => n8n_package_note($item['info'], true),
                    'approved_by' => get_current_user_name(),
                ]);
            }
            if (!empty($res['packages_status'])) {
                n8n_packages_record_status($res['packages_status']);
            }
            n8n_history_record_apply(
                'packages_import',
                $res,
                implode(', ', array_map(static fn(array $i): string => $i['name'] . '@' . $i['version'], $imported))
            );
            ncc_audit('integrations.n8n_packages_imported', 'n8n', [
                'packages' => array_map(static fn(array $i): string => $i['name'] . '@' . $i['version'], $imported),
            ]);
            echo json_encode($res);
            break;
        }

        case 'backup_list': {
            require_permission_api('integrations.n8n.advanced');
            $res = n8n_helper_call(['action' => 'backup_list'], 30);
            if (empty($res['ok'])) {
                http_response_code(400);
                echo json_encode(['error' => $res['error'] ?? 'Could not list backups.']);
                break;
            }
            echo json_encode($res);
            break;
        }

        case 'backup_create': {
            require_permission_api('integrations.n8n.advanced');
            n8n_require_sudo();
            $res = n8n_helper_call(['action' => 'backup_create'], 180);
            if (empty($res['ok'])) {
                http_response_code(400);
                echo json_encode(['error' => $res['error'] ?? 'Could not create the backup.']);
                break;
            }
            ncc_audit('integrations.n8n_backup_created', 'n8n', ['id' => $res['backup']['id'] ?? '']);
            echo json_encode($res);
            break;
        }

        case 'backup_restore': {
            require_permission_api('integrations.n8n.advanced');
            n8n_require_sudo();
            $id = trim((string)($body['id'] ?? ''));
            if (!n8n_backup_id_valid($id)) {
                throw new InvalidArgumentException('Backup id is not valid.');
            }
            $res = n8n_helper_call(['action' => 'backup_restore', 'id' => $id], 240);
            if (empty($res['ok'])) {
                http_response_code(400);
                echo json_encode(['error' => $res['error'] ?? 'Could not restore the backup.']);
                break;
            }
            ncc_audit('integrations.n8n_backup_restored', 'n8n', ['id' => $id]);
            echo json_encode($res);
            break;
        }

        case 'backup_export': {
            require_permission_api('integrations.n8n.advanced');
            n8n_require_sudo();
            $id = trim((string)($body['id'] ?? ''));
            if (!n8n_backup_id_valid($id)) {
                throw new InvalidArgumentException('Backup id is not valid.');
            }
            $stage = n8n_helper_call(['action' => 'backup_export', 'id' => $id], 60);
            if (empty($stage['ok'])) {
                http_response_code(400);
                echo json_encode(['error' => $stage['error'] ?? 'Could not stage the backup for download.']);
                break;
            }
            $token = (string)($stage['token'] ?? '');
            if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
                throw new RuntimeException('The helper returned an invalid export token.');
            }
            $filename = basename((string)($stage['filename'] ?? ('ncc-n8n-backup-' . $id . '.tar.gz')));
            if (!preg_match('/^[A-Za-z0-9._-]+$/', $filename)) {
                $filename = 'ncc-n8n-backup-' . $id . '.tar.gz';
            }
            $dir = realpath('/run/ncc-n8n-export');
            $real = realpath('/run/ncc-n8n-export/' . $token . '.tar.gz');
            if ($real === false || $dir === false || dirname($real) !== $dir) {
                n8n_helper_call(['action' => 'export_cleanup', 'token' => $token], 20);
                throw new RuntimeException('The staged backup file is missing.');
            }
            ncc_audit('integrations.n8n_backup_exported', 'n8n', ['id' => $id]);
            header('Content-Type: application/gzip');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . filesize($real));
            header('Cache-Control: no-store');
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            readfile($real);
            n8n_helper_call(['action' => 'export_cleanup', 'token' => $token], 20);
            exit;
        }

        case 'update': {
            require_permission_api('integrations.n8n.advanced');
            n8n_require_sudo();
            $version = trim((string)($body['version'] ?? ''));
            if (!n8n_update_version_valid($version)) {
                throw new InvalidArgumentException('Enter an exact n8n version such as 2.50.15.');
            }
            $res = n8n_helper_call(['action' => 'update', 'version' => $version], 60);
            if (empty($res['ok'])) {
                http_response_code(400);
                echo json_encode(['error' => $res['error'] ?? 'Could not start the update.']);
                break;
            }
            ncc_audit('integrations.n8n_update_started', 'n8n', ['version' => $version]);
            echo json_encode($res);
            break;
        }

        case 'rollback': {
            require_permission_api('integrations.n8n.advanced');
            n8n_require_sudo();
            $res = n8n_helper_call(['action' => 'rollback'], 60);
            if (empty($res['ok'])) {
                http_response_code(400);
                echo json_encode(['error' => $res['error'] ?? 'Could not start the rollback.']);
                break;
            }
            ncc_audit('integrations.n8n_rollback_started', 'n8n', ['version' => $res['version'] ?? '']);
            echo json_encode($res);
            break;
        }

        case 'timer': {
            require_permission_api('integrations.n8n.advanced');
            n8n_require_sudo();
            $raw = $body['enabled'] ?? null;
            if (!is_bool($raw) && !in_array($raw, [0, 1, '0', '1'], true)) {
                throw new InvalidArgumentException('enabled must be true or false.');
            }
            $enabled = (bool)$raw;
            $res = n8n_helper_call(['action' => 'timer', 'enabled' => $enabled], 60);
            if (empty($res['ok'])) {
                http_response_code(400);
                echo json_encode(['error' => $res['error'] ?? 'Could not change the update timer.']);
                break;
            }
            ncc_audit('integrations.n8n_update_timer', 'n8n', ['enabled' => $enabled]);
            echo json_encode($res);
            break;
        }

        case 'logs': {
            require_permission_api('integrations.n8n.advanced');
            $payload = ['action' => 'logs'];
            if (isset($_GET['lines'])) {
                $payload['lines'] = (int)$_GET['lines'];
            }
            if (isset($_GET['since']) && is_string($_GET['since']) && $_GET['since'] !== '') {
                $payload['since'] = $_GET['since'];
            }
            $res = n8n_helper_call($payload, 30);
            if (empty($res['ok'])) {
                http_response_code(400);
                echo json_encode(['error' => $res['error'] ?? 'Could not read the n8n logs.']);
                break;
            }
            $res['lines'] = n8n_log_lines_sanitize(is_array($res['lines'] ?? null) ? $res['lines'] : []);
            echo json_encode($res);
            break;
        }

        case 'history': {
            require_permission_api('integrations.n8n.advanced');
            $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
            echo json_encode(['ok' => true, 'history' => n8n_history_list($limit)]);
            break;
        }

        case 'revert': {
            require_permission_api('integrations.n8n.advanced');
            n8n_require_sudo();
            $id = (int)($body['id'] ?? 0);
            $row = n8n_history_get($id);
            if ($row === null) {
                throw new InvalidArgumentException('History entry not found.');
            }
            $state = n8n_helper_call(['action' => 'status']);
            if (empty($state['ok'])) {
                throw new RuntimeException('Could not read the current n8n settings.');
            }
            $current = is_array($state['settings'] ?? null) ? $state['settings'] : [];
            $settings = n8n_history_revert_payload($row, $current);
            if (!$settings) {
                throw new InvalidArgumentException('This history entry has no reversible catalog settings.');
            }
            $res = n8n_helper_call(['action' => 'apply', 'settings' => $settings]);
            if (empty($res['ok'])) {
                http_response_code(400);
                echo json_encode(['error' => $res['error'] ?? 'Could not revert the n8n settings.']);
                break;
            }
            n8n_history_record_apply('revert', $res, 'Reverted history #' . $id, $id);
            ncc_audit('integrations.n8n_settings_reverted', 'n8n', ['revert_of' => $id, 'keys' => array_keys($settings)]);
            echo json_encode($res);
            break;
        }

        case 'save_smtp': {
            $smtp = n8n_parse_smtp_input(is_array($body['smtp'] ?? null) ? $body['smtp'] : []);
            $res = n8n_helper_call(['action' => 'apply', 'smtp' => $smtp]);
            if (empty($res['ok'])) {
                http_response_code(400);
                echo json_encode(['error' => $res['error'] ?? 'Could not save n8n SMTP settings.']);
                break;
            }
            n8n_history_record_apply('save_smtp', $res);
            ncc_audit('integrations.n8n_smtp_updated', 'n8n', [
                'host' => $smtp['host'],
                'port' => $smtp['port'],
                'encryption' => $smtp['encryption'],
                'username' => $smtp['username'],
                'from_email' => $smtp['from_email'],
                'password_changed' => $smtp['password'] !== '',
            ]);
            echo json_encode($res);
            break;
        }

        case 'clear_smtp': {
            $res = n8n_helper_call(['action' => 'apply', 'clear_smtp' => true]);
            if (empty($res['ok'])) {
                http_response_code(400);
                echo json_encode(['error' => $res['error'] ?? 'Could not clear n8n SMTP settings.']);
                break;
            }
            n8n_history_record_apply('clear_smtp', $res);
            ncc_audit('integrations.n8n_smtp_cleared', 'n8n');
            echo json_encode($res);
            break;
        }

        case 'test_email': {
            $to = strtolower(trim((string)($body['to'] ?? '')));
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Enter a valid recipient email for the test.');
            }
            $res = n8n_helper_call(['action' => 'test_email', 'to' => $to]);
            if (empty($res['ok'])) {
                http_response_code(400);
                echo json_encode(['error' => $res['error'] ?? 'SMTP test failed.']);
                break;
            }
            ncc_audit('integrations.n8n_smtp_test', 'n8n', ['to' => $to]);
            echo json_encode($res);
            break;
        }

        default:
            http_response_code(400);
            echo json_encode(['error' => 'Unknown action.']);
    }
} catch (NccSudoRequired $e) {
    http_response_code(403);
    echo json_encode(['error' => $e->getMessage(), 'code' => 'sudo_required']);
} catch (NccRegistryUnavailable $e) {
    http_response_code(502);
    echo json_encode(['error' => $e->getMessage(), 'code' => 'registry_unavailable']);
} catch (RuntimeException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
} catch (Throwable $e) {
    api_log_exception($e, 'n8n');
    http_response_code(500);
    echo json_encode(['error' => 'Request failed.']);
}
