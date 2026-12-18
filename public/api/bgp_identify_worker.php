<?php
/**
 * BGP Peer Identification Worker
 *
 * CLI-only subprocess spawned by bgp_identify.php.
 * Reads one {ip, credentials, timeout} JSON blob from stdin,
 * attempts SSH login + identity command, and writes a single
 * JSON result to stdout.
 *
 * Direct HTTP access is blocked intentionally — this file is
 * only meant to be executed via proc_open() by bgp_identify.php.
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/../../vendor/autoload.php';

$input       = json_decode(stream_get_contents(STDIN), true);
$ip          = $input['ip']          ?? '';
$credentials = $input['credentials'] ?? [];
$timeout     = (int) ($input['timeout'] ?? 5);

$result = ['ip' => $ip, 'status' => 'error', 'identity' => null, 'error' => null];

if (!$ip) {
    $result['error'] = 'No IP provided';
    echo json_encode($result);
    exit;
}

try {
    $ssh           = new \phpseclib3\Net\SSH2($ip, 22, $timeout);
    $authenticated = false;

    foreach ($credentials as $cred) {
        try {
            if ($ssh->login($cred['user'], $cred['pass'])) {
                $authenticated = true;
                break;
            }
        } catch (\Exception $e) {
            $ssh->disconnect();
            $ssh = new \phpseclib3\Net\SSH2($ip, 22, $timeout);
        }
    }

    if ($authenticated) {
        $identity = trim($ssh->exec(':put [/system identity get name]'));
        $ssh->disconnect();
        $result['status']   = 'success';
        $result['identity'] = $identity;
    } else {
        $result['status'] = 'auth_failed';
    }

} catch (\Exception $e) {
    $result['status'] = 'unreachable';
    $result['error']  = $e->getMessage();
}

echo json_encode($result);
