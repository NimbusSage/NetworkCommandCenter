<?php
/**
 * Alert Scheduler — shared helpers (API + CLI dispatcher)
 *
 * Markdown syntax supported in messages:
 *   **bold**           → <b>bold</b>
 *   _italic_           → <i>italic</i>
 *   ++underline++      → <u>underline</u>
 *   ~~strike~~         → <s>strike</s>
 *   `inline code`      → <code>inline code</code>
 *   ```\nblock\n```    → <pre>block</pre>
 *   [text](url)        → <a href="url">text</a>
 *   {red}text{/red}    → <font color="#e53935">text</font>
 *   {green}text{/green}→ <font color="#43a047">text</font>
 *   {blue}text{/blue}  → <font color="#1e88e5">text</font>
 *   {orange}t{/orange} → <font color="#fb8c00">text</font>
 *   {yellow}t{/yellow} → <font color="#f9a825">text</font>
 *   {gray}text{/gray}  → <font color="#757575">text</font>
 *   Newlines           → <br>
 *
 * Timestamps: all scheduled_at / last_sent_at stored as UTC in SQLite.
 */

// ── Markdown ──────────────────────────────────────────────────────────────────

function markdown_to_gchat_html(string $text): string
{
    // Code blocks first (before HTML escaping so backticks aren't touched)
    // ```\ncode\n``` → <pre>code</pre>
    $text = preg_replace_callback('/```\r?\n?(.*?)\r?\n?```/s', function ($m) {
        return '<pre>' . htmlspecialchars($m[1], ENT_NOQUOTES, 'UTF-8') . '</pre>';
    }, $text);

    // HTML-escape remaining text (prevents injection; we add safe tags after)
    $text = htmlspecialchars($text, ENT_NOQUOTES, 'UTF-8');

    // Bold: **text**
    $text = preg_replace('/\*\*(.+?)\*\*/s', '<b>$1</b>', $text);
    // Italic: _text_  (not __double__)
    $text = preg_replace('/(?<![_])_(?![_])(.+?)(?<![_])_(?![_])/s', '<i>$1</i>', $text);
    // Underline: ++text++
    $text = preg_replace('/\+\+(.+?)\+\+/s', '<u>$1</u>', $text);
    // Strikethrough: ~~text~~
    $text = preg_replace('/~~(.+?)~~/s', '<s>$1</s>', $text);
    // Inline code: `text`
    $text = preg_replace('/`(.+?)`/s', '<code>$1</code>', $text);
    // Links: [text](url) — URL is already HTML-escaped above (ENT_NOQUOTES),
    // and quotes/whitespace/angle brackets are excluded by the pattern.
    $text = preg_replace_callback('/\[(.+?)\]\((https?:\/\/[^\s"\'<>)]+)\)/', function ($m) {
        return '<a href="' . $m[2] . '">' . $m[1] . '</a>';
    }, $text);
    // Color shortcodes
    $colors = [
        'red'    => '#e53935',
        'green'  => '#43a047',
        'blue'   => '#1e88e5',
        'orange' => '#fb8c00',
        'yellow' => '#f9a825',
        'gray'   => '#757575',
    ];
    foreach ($colors as $name => $hex) {
        $text = preg_replace('/\{' . $name . '\}(.+?)\{\/' . $name . '\}/s',
                             "<font color=\"{$hex}\">$1</font>", $text);
    }
    // Newlines → <br>
    $text = str_replace("\n", '<br>', $text);

    return $text;
}

// ── Google Chat ───────────────────────────────────────────────────────────────

/**
 * Validate a Google Chat webhook URL. Returns null when safe, otherwise a
 * user-facing error message. Webhooks must be https and must not target
 * loopback, private, link-local or otherwise reserved addresses.
 */
function alert_webhook_url_problem(string $url): ?string
{
    $url = trim($url);
    if ($url === '' || strlen($url) > 2048) {
        return 'Webhook URL is required.';
    }
    if (preg_match('/[\x00-\x20\x7F]/', $url)) {
        return 'Webhook URL contains invalid characters.';
    }
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return 'Enter a full https:// webhook URL.';
    }
    if (strtolower((string)$parts['scheme']) !== 'https') {
        return 'Webhook URL must use https://.';
    }
    if (isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
        return 'Webhook URL must not contain login details or a fragment.';
    }
    if (isset($parts['port']) && ((int)$parts['port'] < 1 || (int)$parts['port'] > 65535)) {
        return 'Webhook URL has an invalid port.';
    }
    $host = strtolower(trim((string)$parts['host'], '[]'));
    if ($host === '' || str_starts_with($host, '.') || str_ends_with($host, '.') || str_contains($host, '..')) {
        return 'Webhook URL has an invalid host.';
    }
    if (in_array($host, ['localhost', 'metadata.google.internal', 'metadata'], true)) {
        return 'Webhook URL host is not allowed.';
    }
    if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        if (!alert_ipv4_is_public($host)) {
            return 'Webhook URL must not target a private or reserved address.';
        }
        return null;
    }
    if (str_contains($host, ':')) {
        return 'Webhook URL has an invalid host.';
    }
    if (!preg_match('/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)(\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+$/', $host)) {
        return 'Webhook URL has an invalid host.';
    }
    return null;
}

/** True when an IPv4 literal is globally routable (not private/reserved/CGNAT). */
function alert_ipv4_is_public(string $ip): bool
{
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) return false;
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
    $long = ip2long($ip);
    if ($long === false) return false;
    // Block additional special-use ranges: 0/8, 100.64/10 (CGNAT), 127/8, 169.254/16, 192.0.0/24, 198.18/15, 224/4, 240/4
    foreach ([
        ['0.0.0.0', 8],
        ['100.64.0.0', 10],
        ['127.0.0.0', 8],
        ['169.254.0.0', 16],
        ['192.0.0.0', 24],
        ['198.18.0.0', 15],
        ['224.0.0.0', 4],
        ['240.0.0.0', 4],
    ] as [$net, $bits]) {
        $netLong = ip2long($net);
        $mask = $bits === 0 ? 0 : (~0 << (32 - $bits)) & 0xFFFFFFFF;
        if (($long & $mask) === ($netLong & $mask)) return false;
    }
    return true;
}

/** Resolve a webhook host to a public IPv4 address, or null if unsafe/unresolvable. */
function alert_webhook_resolve_ipv4(string $host): ?string
{
    $host = strtolower(trim($host, '[]'));
    if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        return alert_ipv4_is_public($host) ? $host : null;
    }
    $ips = @gethostbynamel($host);
    if (!is_array($ips) || !$ips) return null;
    foreach ($ips as $ip) {
        if (!alert_ipv4_is_public($ip)) return null;
    }
    return $ips[0];
}

/**
 * Send a Google Chat card to a single webhook URL.
 *
 * Always uses Card format so HTML formatting in textParagraph is rendered.
 * Title = card header (optional). Message is markdown → HTML converted.
 *
 * The host is validated and pinned to a public IPv4 address to prevent SSRF
 * and DNS rebinding, redirects are disabled, and raw transport errors are
 * logged rather than returned to callers.
 *
 * @return array{0: bool, 1: string}
 */
function send_google_chat_message(string $url, ?string $title, string $message): array
{
    $problem = alert_webhook_url_problem($url);
    if ($problem !== null) {
        return [false, $problem];
    }
    $parts = parse_url($url);
    $host = strtolower(trim((string)($parts['host'] ?? ''), '[]'));
    $port = (int)($parts['port'] ?? 443);
    $ip   = alert_webhook_resolve_ipv4($host);
    if ($ip === null) {
        if (function_exists('ncc_log')) {
            ncc_log('WARN', 'alerts', 'Webhook host did not resolve to a public IPv4 address', ['host' => $host]);
        }
        return [false, 'Webhook host could not be resolved to a public address.'];
    }

    $html_body = markdown_to_gchat_html($message);

    $card = [
        'sections' => [[
            'widgets' => [[
                'textParagraph' => ['text' => $html_body],
            ]],
        ]],
    ];
    if (!empty($title)) {
        $card['header'] = ['title' => htmlspecialchars($title, ENT_QUOTES, 'UTF-8')];
    }

    $payload = json_encode(['cards' => [$card]]);
    $ch = curl_init($url);
    $opts = [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_RESOLVE        => ["{$host}:{$port}:{$ip}"],
        CURLOPT_USERAGENT      => 'NetworkCommandCenter/1.0',
    ];
    if (defined('CURLOPT_REDIR_PROTOCOLS')) {
        $opts[CURLOPT_REDIR_PROTOCOLS] = 0;
    }
    curl_setopt_array($ch, $opts);
    $response = curl_exec($ch);
    $errno    = curl_errno($ch);
    $err      = curl_error($ch);
    $status   = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false || $errno !== 0) {
        if (function_exists('ncc_log')) {
            ncc_log('WARN', 'alerts', 'Webhook request failed', [
                'host' => $host, 'errno' => $errno, 'error' => $err,
            ]);
        }
        return [false, 'Webhook request failed.'];
    }
    if ($status < 200 || $status >= 300) {
        if (function_exists('ncc_log')) {
            ncc_log('WARN', 'alerts', 'Webhook returned an error status', [
                'host' => $host, 'status' => $status, 'body' => substr((string)$response, 0, 500),
            ]);
        }
        return [false, 'Webhook returned HTTP ' . $status . '.'];
    }
    return [true, ''];
}

// ── Email (SMTP via PHPMailer) ─────────────────────────────────────────────────

/**
 * Send an email via an SMTP sender config.
 *
 * $smtp expects keys: host, port, username, password (decrypted), from_email,
 *                     from_name, encryption ('starttls'|'ssl'|'none')
 * $recipients: array of email address strings
 *
 * @return array{0: bool, 1: string}
 */
function send_email_message(array $smtp, string $subject, string $message, array $recipients): array
{
    if (!class_exists('PHPMailer\PHPMailer\PHPMailer')) {
        return [false, 'PHPMailer not installed. Run: composer install'];
    }

    $html_body = markdown_to_gchat_html($message);

    // Wrap in minimal email HTML so HTML tags render in email clients
    $full_html = "<!DOCTYPE html><html><head><meta charset='UTF-8'>"
               . "<style>body{font-family:Arial,sans-serif;color:#222;font-size:14px}"
               . "code,pre{background:#f4f4f4;padding:2px 4px;border-radius:3px}"
               . "pre{padding:8px;white-space:pre-wrap}</style></head>"
               . "<body>{$html_body}</body></html>";

    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = $smtp['host'];
        $mail->Port       = (int) $smtp['port'];
        $mail->SMTPAuth   = ($smtp['username'] !== '');
        $mail->Username   = $smtp['username'];
        $mail->Password   = $smtp['password'];

        if ($smtp['encryption'] === 'ssl') {
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        } elseif ($smtp['encryption'] === 'starttls') {
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        } else {
            $mail->SMTPAutoTLS = false;
        }

        $mail->setFrom($smtp['from_email'], $smtp['from_name'] ?: '');
        foreach ($recipients as $to) {
            $to = trim($to);
            if ($to !== '' && filter_var($to, FILTER_VALIDATE_EMAIL)) {
                $mail->addAddress($to);
            }
        }

        if (!$mail->getToAddresses()) {
            return [false, 'No valid recipient addresses.'];
        }

        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';
        $mail->Subject = $subject ?: 'NCC Alert';
        $mail->Body    = $full_html;
        $mail->AltBody = strip_tags(str_replace('<br>', "\n", $html_body));
        $mail->send();
        return [true, ''];
    } catch (Exception $e) {
        return [false, $mail->ErrorInfo ?: $e->getMessage()];
    }
}

// ── Dispatcher ────────────────────────────────────────────────────────────────

/**
 * Fire all active alerts whose scheduled_at (UTC) <= now (UTC).
 *
 * Google Chat: sends to all webhook IDs in webhook_ids JSON (falls back to webhook_id).
 * Email:       sends via smtp_sender_id to all email_recipients JSON addresses.
 *
 * @return array{sent: int, failed: int}
 */
function dispatch_due_alerts(SQLite3 $db): array
{
    $sent   = 0;
    $failed = 0;

    $res = $db->query(
        "SELECT sa.*,
                aw.webhook_url AS _wh_url,
                ss.host AS _smtp_host, ss.port AS _smtp_port,
                ss.username AS _smtp_user, ss.password_encrypted AS _smtp_pass_enc,
                ss.from_email AS _smtp_from, ss.from_name AS _smtp_name,
                ss.encryption AS _smtp_enc
         FROM scheduled_alerts sa
         LEFT JOIN alert_webhooks aw ON aw.id = sa.webhook_id
         LEFT JOIN smtp_senders   ss ON ss.id = sa.smtp_sender_id
         WHERE sa.status = 'active'
           AND sa.scheduled_at <= datetime('now')"
    );

    $alerts = [];
    while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
        $alerts[] = $row;
    }

    foreach ($alerts as $alert) {
        $id          = (int) $alert['id'];
        $service     = $alert['service_type'] ?? 'google_chat';
        $ok          = false;
        $err         = '';

        if ($service === 'email') {
            // ── Email dispatch ──────────────────────────────────────────
            $recipients = json_decode($alert['email_recipients'] ?? '[]', true) ?: [];
            $smtp       = [
                'host'       => $alert['_smtp_host'] ?? '',
                'port'       => $alert['_smtp_port'] ?? 587,
                'username'   => $alert['_smtp_user'] ?? '',
                'password'   => $alert['_smtp_pass_enc']
                                ? decrypt_value($alert['_smtp_pass_enc']) : '',
                'from_email' => $alert['_smtp_from'] ?? '',
                'from_name'  => $alert['_smtp_name'] ?? '',
                'encryption' => $alert['_smtp_enc']  ?? 'starttls',
            ];
            if (empty($smtp['host'])) {
                [$ok, $err] = [false, 'SMTP sender not found or deleted.'];
            } else {
                [$ok, $err] = send_email_message(
                    $smtp,
                    $alert['title'] ?: 'NCC Alert',
                    $alert['message'],
                    $recipients
                );
            }
        } else {
            // ── Google Chat dispatch (possibly multi-webhook) ────────────
            $webhook_ids = [];
            if (!empty($alert['webhook_ids'])) {
                $webhook_ids = json_decode($alert['webhook_ids'], true) ?: [];
            }
            if (empty($webhook_ids) && !empty($alert['webhook_id'])) {
                $webhook_ids = [(int) $alert['webhook_id']];
            }

            $errors = [];
            foreach ($webhook_ids as $wid) {
                $wid = (int) $wid;
                $whStmt = $db->prepare('SELECT webhook_url FROM alert_webhooks WHERE id = :id LIMIT 1');
                $whStmt->bindValue(':id', $wid, SQLITE3_INTEGER);
                $url_row = $whStmt->execute()->fetchArray(SQLITE3_ASSOC) ?: null;
                if (!$url_row) {
                    $errors[] = "Webhook #{$wid} not found.";
                    continue;
                }
                [$wok, $werr] = send_google_chat_message(
                    $url_row['webhook_url'],
                    $alert['title'] ?: null,
                    $alert['message']
                );
                if (!$wok) $errors[] = "Webhook #{$wid}: {$werr}";
            }

            if (empty($errors)) {
                $ok = true;
            } else {
                $ok  = false;
                $err = implode('; ', $errors);
            }
        }

        // ── Update status ───────────────────────────────────────────────
        if ($ok) {
            $sent++;
            $recurrence = $alert['recurrence'];
            if ($recurrence === 'none') {
                $st = $db->prepare("UPDATE scheduled_alerts
                           SET status='sent', last_sent_at=datetime('now')
                           WHERE id=:id");
            } else {
                $interval = match ($recurrence) {
                    'daily'   => '+1 day',
                    'weekly'  => '+7 days',
                    'monthly' => '+1 month',
                    default   => '+1 day',
                };
                $st = $db->prepare("UPDATE scheduled_alerts
                           SET scheduled_at=datetime(scheduled_at,:interval),
                               last_sent_at=datetime('now')
                           WHERE id=:id");
                $st->bindValue(':interval', $interval, SQLITE3_TEXT);
            }
            $st->bindValue(':id', $id, SQLITE3_INTEGER);
            $st->execute();
        } else {
            $failed++;
            $st = $db->prepare("UPDATE scheduled_alerts
                       SET status='failed', last_error=:err,
                           last_sent_at=datetime('now')
                       WHERE id=:id");
            $st->bindValue(':err', $err, SQLITE3_TEXT);
            $st->bindValue(':id', $id, SQLITE3_INTEGER);
            $st->execute();
        }
    }

    return ['sent' => $sent, 'failed' => $failed];
}
