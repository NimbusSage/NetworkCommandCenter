<?php
/**
 * Alert Scheduler API — all AJAX actions
 *
 * Google Chat webhooks, SMTP senders, alert templates, scheduled alerts.
 * All timestamps in/out are UTC strings ("YYYY-MM-DD HH:MM:SS").
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/alert_helpers.php';

header('Content-Type: application/json');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

require_permission_api('tools.alerts');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    api_require_csrf();
}

$action = $_GET['action'] ?? '';
$write_actions = [
    'add_webhook', 'update_webhook', 'delete_webhook', 'test_webhook',
    'add_smtp', 'update_smtp', 'delete_smtp', 'verify_smtp', 'test_smtp',
    'add_template', 'update_template', 'delete_template',
    'add_alert', 'update_alert', 'delete_alert', 'pause_alert', 'resume_alert', 'dispatch_now',
];
if (in_array($action, $write_actions, true)) {
    api_require_method('POST');
}
$db     = get_db();

// ── Helpers ───────────────────────────────────────────────────────────────────

function input(): array {
    static $data = null;
    if ($data === null) $data = json_decode(file_get_contents('php://input'), true) ?? [];
    return $data;
}

function str_input(string $key, string $default = ''): string {
    return trim(input()[$key] ?? $default);
}

function int_input(string $key): int {
    return (int)(input()[$key] ?? 0);
}

// ── Router ────────────────────────────────────────────────────────────────────

try {
    switch ($action) {

        // ════════════════════════════════════════════════════════════════════
        // GOOGLE CHAT WEBHOOKS
        // ════════════════════════════════════════════════════════════════════

        case 'list_webhooks': {
            $res  = $db->query('SELECT id,label,webhook_url,sort_order FROM alert_webhooks ORDER BY sort_order,label');
            $rows = [];
            while ($r = $res->fetchArray(SQLITE3_ASSOC)) $rows[] = $r;
            echo json_encode(['webhooks' => $rows]);
            break;
        }

        case 'add_webhook': {
            $label = str_input('label');
            $url   = trim(str_input('webhook_url'));
            if ($label === '') throw new InvalidArgumentException('Label is required.');
            if ($url   === '') throw new InvalidArgumentException('Webhook URL is required.');
            $problem = alert_webhook_url_problem($url);
            if ($problem !== null) throw new InvalidArgumentException($problem);
            $st = $db->prepare('INSERT INTO alert_webhooks (label,webhook_url) VALUES(:l,:u)');
            $st->bindValue(':l', $label); $st->bindValue(':u', $url);
            $st->execute();
            echo json_encode(['ok' => true, 'id' => $db->lastInsertRowID()]);
            break;
        }

        case 'update_webhook': {
            $id    = int_input('id');
            $label = str_input('label');
            $url   = trim(str_input('webhook_url'));
            if ($id === 0) throw new InvalidArgumentException('Invalid ID.');
            if ($label === '') throw new InvalidArgumentException('Label is required.');
            if ($url   === '') throw new InvalidArgumentException('Webhook URL is required.');
            $problem = alert_webhook_url_problem($url);
            if ($problem !== null) throw new InvalidArgumentException($problem);
            $st = $db->prepare('UPDATE alert_webhooks SET label=:l,webhook_url=:u WHERE id=:id');
            $st->bindValue(':l', $label); $st->bindValue(':u', $url); $st->bindValue(':id', $id, SQLITE3_INTEGER);
            $st->execute();
            echo json_encode(['ok' => true]);
            break;
        }

        case 'delete_webhook': {
            $id = int_input('id');
            if ($id === 0) throw new InvalidArgumentException('Invalid ID.');
            $st = $db->prepare('DELETE FROM alert_webhooks WHERE id=:id');
            $st->bindValue(':id', $id, SQLITE3_INTEGER); $st->execute();
            echo json_encode(['ok' => true]);
            break;
        }

        case 'test_webhook': {
            $id = int_input('id');
            if ($id === 0) throw new InvalidArgumentException('Invalid ID.');
            $st = $db->prepare('SELECT webhook_url FROM alert_webhooks WHERE id = :id LIMIT 1');
            $st->bindValue(':id', $id, SQLITE3_INTEGER);
            $row = $st->execute()->fetchArray(SQLITE3_ASSOC) ?: null;
            if (!$row) throw new InvalidArgumentException('Webhook not found.');
            [$ok, $err] = send_google_chat_message(
                $row['webhook_url'], null,
                'Test from **NCC Alert Scheduler** — {green}webhook is working!{/green}'
            );
            echo json_encode(['ok' => $ok, 'error' => $err]);
            break;
        }

        // ════════════════════════════════════════════════════════════════════
        // SMTP SENDERS
        // ════════════════════════════════════════════════════════════════════

        case 'list_smtp': {
            $res  = $db->query('SELECT id,label,host,port,username,from_email,from_name,encryption,sort_order FROM smtp_senders ORDER BY sort_order,label');
            $rows = [];
            while ($r = $res->fetchArray(SQLITE3_ASSOC)) $rows[] = $r;
            echo json_encode(['smtp_senders' => $rows]);
            break;
        }

        case 'add_smtp': {
            $label  = str_input('label');
            $host   = str_input('host');
            $port   = int_input('port') ?: 587;
            $user   = str_input('username');
            $pass   = str_input('password');
            $from   = str_input('from_email');
            $fname  = str_input('from_name');
            $enc    = str_input('encryption') ?: 'starttls';

            if ($label === '') throw new InvalidArgumentException('Label is required.');
            if ($host  === '') throw new InvalidArgumentException('SMTP host is required.');
            if ($from  === '') throw new InvalidArgumentException('From email is required.');
            if (!filter_var($from, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Invalid from email address.');
            if (!in_array($enc, ['starttls','ssl','none'], true)) throw new InvalidArgumentException('Invalid encryption.');

            $pass_enc = $pass !== '' ? encrypt_value($pass) : null;
            $st = $db->prepare(
                'INSERT INTO smtp_senders (label,host,port,username,password_encrypted,from_email,from_name,encryption)
                 VALUES(:l,:h,:p,:u,:pe,:f,:fn,:enc)'
            );
            $st->bindValue(':l',   $label);
            $st->bindValue(':h',   $host);
            $st->bindValue(':p',   $port,     SQLITE3_INTEGER);
            $st->bindValue(':u',   $user);
            $st->bindValue(':pe',  $pass_enc, $pass_enc ? SQLITE3_TEXT : SQLITE3_NULL);
            $st->bindValue(':f',   $from);
            $st->bindValue(':fn',  $fname);
            $st->bindValue(':enc', $enc);
            $st->execute();
            echo json_encode(['ok' => true, 'id' => $db->lastInsertRowID()]);
            break;
        }

        case 'update_smtp': {
            $id     = int_input('id');
            $label  = str_input('label');
            $host   = str_input('host');
            $port   = int_input('port') ?: 587;
            $user   = str_input('username');
            $pass   = str_input('password');   // empty = keep existing
            $from   = str_input('from_email');
            $fname  = str_input('from_name');
            $enc    = str_input('encryption') ?: 'starttls';

            if ($id   === 0) throw new InvalidArgumentException('Invalid ID.');
            if ($label === '') throw new InvalidArgumentException('Label is required.');
            if ($host  === '') throw new InvalidArgumentException('SMTP host is required.');
            if ($from  === '') throw new InvalidArgumentException('From email is required.');
            if (!filter_var($from, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Invalid from email address.');
            if (!in_array($enc, ['starttls','ssl','none'], true)) throw new InvalidArgumentException('Invalid encryption.');

            if ($pass !== '') {
                $pass_enc = encrypt_value($pass);
                $st = $db->prepare(
                    'UPDATE smtp_senders SET label=:l,host=:h,port=:p,username=:u,
                     password_encrypted=:pe,from_email=:f,from_name=:fn,encryption=:enc WHERE id=:id'
                );
                $st->bindValue(':pe', $pass_enc);
            } else {
                $st = $db->prepare(
                    'UPDATE smtp_senders SET label=:l,host=:h,port=:p,username=:u,
                     from_email=:f,from_name=:fn,encryption=:enc WHERE id=:id'
                );
            }
            $st->bindValue(':l',   $label); $st->bindValue(':h', $host);
            $st->bindValue(':p',   $port, SQLITE3_INTEGER);
            $st->bindValue(':u',   $user); $st->bindValue(':f', $from);
            $st->bindValue(':fn',  $fname); $st->bindValue(':enc', $enc);
            $st->bindValue(':id',  $id, SQLITE3_INTEGER);
            $st->execute();
            echo json_encode(['ok' => true]);
            break;
        }

        case 'delete_smtp': {
            $id = int_input('id');
            if ($id === 0) throw new InvalidArgumentException('Invalid ID.');
            $st = $db->prepare('DELETE FROM smtp_senders WHERE id=:id');
            $st->bindValue(':id', $id, SQLITE3_INTEGER); $st->execute();
            echo json_encode(['ok' => true]);
            break;
        }

        case 'verify_smtp': {
            if (!class_exists('PHPMailer\PHPMailer\PHPMailer')) {
                echo json_encode(['ok' => false, 'error' => 'PHPMailer not installed. Run: composer install']);
                break;
            }
            $id   = int_input('id');
            $host = str_input('host');
            $port = int_input('port') ?: 587;
            $user = str_input('username');
            $pass = str_input('password');
            $enc  = str_input('encryption') ?: 'starttls';

            if ($host === '') throw new InvalidArgumentException('SMTP host is required.');

            // When editing an existing sender with a blank password field, use the stored password
            if ($id > 0 && $pass === '') {
                $st = $db->prepare('SELECT password_encrypted FROM smtp_senders WHERE id = :id LIMIT 1');
                $st->bindValue(':id', $id, SQLITE3_INTEGER);
                $row = $st->execute()->fetchArray(SQLITE3_ASSOC) ?: null;
                if ($row && $row['password_encrypted']) {
                    $pass = decrypt_value($row['password_encrypted']);
                }
            }

            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host     = $host;
                $mail->Port     = (int) $port;
                $mail->SMTPAuth = ($user !== '');
                $mail->Username = $user;
                $mail->Password = $pass;
                if ($enc === 'ssl') {
                    $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
                } elseif ($enc === 'starttls') {
                    $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                } else {
                    $mail->SMTPAutoTLS = false;
                }
                $mail->smtpConnect();
                $mail->smtpClose();
                echo json_encode(['ok' => true]);
            } catch (Exception $e) {
                echo json_encode(['ok' => false, 'error' => $mail->ErrorInfo ?: $e->getMessage()]);
            }
            break;
        }

        case 'test_smtp': {
            $id   = int_input('id');
            $test_to = str_input('test_to');
            if ($id === 0) throw new InvalidArgumentException('Invalid ID.');
            if (!filter_var($test_to, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Enter a valid recipient email for the test.');
            $st = $db->prepare('SELECT * FROM smtp_senders WHERE id = :id LIMIT 1');
            $st->bindValue(':id', $id, SQLITE3_INTEGER);
            $row = $st->execute()->fetchArray(SQLITE3_ASSOC) ?: null;
            if (!$row) throw new InvalidArgumentException('SMTP sender not found.');
            $smtp = [
                'host'       => $row['host'],
                'port'       => $row['port'],
                'username'   => $row['username'],
                'password'   => $row['password_encrypted'] ? decrypt_value($row['password_encrypted']) : '',
                'from_email' => $row['from_email'],
                'from_name'  => $row['from_name'],
                'encryption' => $row['encryption'],
            ];
            [$ok, $err] = send_email_message($smtp, 'NCC Alert Scheduler — test email',
                "This is a **test email** from _NCC Alert Scheduler_.\n\n{green}SMTP is configured correctly!{/green}",
                [$test_to]);
            echo json_encode(['ok' => $ok, 'error' => $err]);
            break;
        }

        // ════════════════════════════════════════════════════════════════════
        // ALERT TEMPLATES
        // ════════════════════════════════════════════════════════════════════

        case 'list_templates': {
            $res  = $db->query('SELECT id,name,title,message,created_at FROM alert_templates ORDER BY name');
            $rows = [];
            while ($r = $res->fetchArray(SQLITE3_ASSOC)) $rows[] = $r;
            echo json_encode(['templates' => $rows]);
            break;
        }

        case 'add_template': {
            $name    = str_input('name');
            $title   = str_input('title');
            $message = str_input('message');
            if ($name    === '') throw new InvalidArgumentException('Template name is required.');
            if ($message === '') throw new InvalidArgumentException('Message is required.');
            $st = $db->prepare('INSERT INTO alert_templates (name,title,message) VALUES(:n,:t,:m)');
            $st->bindValue(':n', $name);
            $st->bindValue(':t', $title !== '' ? $title : null, $title !== '' ? SQLITE3_TEXT : SQLITE3_NULL);
            $st->bindValue(':m', $message);
            $st->execute();
            echo json_encode(['ok' => true, 'id' => $db->lastInsertRowID()]);
            break;
        }

        case 'update_template': {
            $id      = int_input('id');
            $name    = str_input('name');
            $title   = str_input('title');
            $message = str_input('message');
            if ($id      === 0) throw new InvalidArgumentException('Invalid ID.');
            if ($name    === '') throw new InvalidArgumentException('Template name is required.');
            if ($message === '') throw new InvalidArgumentException('Message is required.');
            $st = $db->prepare('UPDATE alert_templates SET name=:n,title=:t,message=:m WHERE id=:id');
            $st->bindValue(':n',  $name);
            $st->bindValue(':t',  $title !== '' ? $title : null, $title !== '' ? SQLITE3_TEXT : SQLITE3_NULL);
            $st->bindValue(':m',  $message);
            $st->bindValue(':id', $id, SQLITE3_INTEGER);
            $st->execute();
            echo json_encode(['ok' => true]);
            break;
        }

        case 'delete_template': {
            $id = int_input('id');
            if ($id === 0) throw new InvalidArgumentException('Invalid ID.');
            $st = $db->prepare('DELETE FROM alert_templates WHERE id=:id');
            $st->bindValue(':id', $id, SQLITE3_INTEGER); $st->execute();
            echo json_encode(['ok' => true]);
            break;
        }

        // ════════════════════════════════════════════════════════════════════
        // SCHEDULED ALERTS
        // ════════════════════════════════════════════════════════════════════

        case 'list_alerts': {
            $res = $db->query(
                "SELECT sa.id, sa.service_type, sa.webhook_id, sa.webhook_ids,
                        sa.smtp_sender_id, sa.email_recipients,
                        sa.title, sa.message, sa.scheduled_at, sa.recurrence,
                        sa.status, sa.last_sent_at, sa.last_error,
                        aw.label AS webhook_label,
                        ss.label AS smtp_label
                 FROM scheduled_alerts sa
                 LEFT JOIN alert_webhooks aw ON aw.id = sa.webhook_id
                 LEFT JOIN smtp_senders   ss ON ss.id = sa.smtp_sender_id
                 ORDER BY sa.scheduled_at"
            );
            $rows = [];
            while ($r = $res->fetchArray(SQLITE3_ASSOC)) $rows[] = $r;
            echo json_encode(['alerts' => $rows]);
            break;
        }

        case 'add_alert': {
            $svc        = str_input('service_type') ?: 'google_chat';
            $title      = str_input('title');
            $message    = str_input('message');
            $scheduled  = str_input('scheduled_at');
            $recurrence = str_input('recurrence') ?: 'none';

            if ($message   === '') throw new InvalidArgumentException('Message is required.');
            if ($scheduled === '') throw new InvalidArgumentException('Scheduled time is required.');
            if (!in_array($recurrence, ['none','daily','weekly','monthly'], true))
                throw new InvalidArgumentException('Invalid recurrence.');

            $wh_id     = null; $wh_ids = null;
            $smtp_id   = null; $email_recs = null;

            if ($svc === 'google_chat') {
                $ids_raw = input()['webhook_ids'] ?? [];
                if (empty($ids_raw)) throw new InvalidArgumentException('Select at least one webhook.');
                $ids_arr  = array_map('intval', (array)$ids_raw);
                $wh_ids   = json_encode($ids_arr);
                $wh_id    = $ids_arr[0];   // keep legacy column populated
            } elseif ($svc === 'email') {
                $smtp_id    = int_input('smtp_sender_id');
                $recs_raw   = str_input('email_recipients');
                if ($smtp_id === 0) throw new InvalidArgumentException('Select an SMTP sender.');
                $recs = array_filter(array_map('trim', preg_split('/[\r\n,]+/', $recs_raw)));
                if (empty($recs)) throw new InvalidArgumentException('Enter at least one recipient email.');
                $email_recs = json_encode(array_values($recs));
            } else {
                throw new InvalidArgumentException('Unknown service type.');
            }

            $st = $db->prepare(
                'INSERT INTO scheduled_alerts
                 (service_type,webhook_id,webhook_ids,smtp_sender_id,email_recipients,
                  title,message,scheduled_at,recurrence)
                 VALUES(:svc,:wid,:wids,:sid,:erec,:title,:msg,:sched,:rec)'
            );
            $st->bindValue(':svc',   $svc);
            $st->bindValue(':wid',   $wh_id,    $wh_id   ? SQLITE3_INTEGER : SQLITE3_NULL);
            $st->bindValue(':wids',  $wh_ids,   $wh_ids  ? SQLITE3_TEXT    : SQLITE3_NULL);
            $st->bindValue(':sid',   $smtp_id,  $smtp_id ? SQLITE3_INTEGER : SQLITE3_NULL);
            $st->bindValue(':erec',  $email_recs, $email_recs ? SQLITE3_TEXT : SQLITE3_NULL);
            $st->bindValue(':title', $title !== '' ? $title : null, $title !== '' ? SQLITE3_TEXT : SQLITE3_NULL);
            $st->bindValue(':msg',   $message);
            $st->bindValue(':sched', $scheduled);
            $st->bindValue(':rec',   $recurrence);
            if (!$st->execute()) throw new RuntimeException('Failed to save alert.');
            echo json_encode(['ok' => true, 'id' => $db->lastInsertRowID()]);
            break;
        }

        case 'update_alert': {
            $id         = int_input('id');
            $svc        = str_input('service_type') ?: 'google_chat';
            $title      = str_input('title');
            $message    = str_input('message');
            $scheduled  = str_input('scheduled_at');
            $recurrence = str_input('recurrence') ?: 'none';
            $status     = str_input('status') ?: 'active';

            if ($id      === 0) throw new InvalidArgumentException('Invalid ID.');
            if ($message === '') throw new InvalidArgumentException('Message is required.');
            if ($scheduled === '') throw new InvalidArgumentException('Scheduled time is required.');
            if (!in_array($recurrence, ['none','daily','weekly','monthly'], true))
                throw new InvalidArgumentException('Invalid recurrence.');
            if (!in_array($status, ['active','sent','failed','paused'], true))
                throw new InvalidArgumentException('Invalid status.');

            $wh_id = null; $wh_ids = null; $smtp_id = null; $email_recs = null;

            if ($svc === 'google_chat') {
                $ids_raw  = input()['webhook_ids'] ?? [];
                if (empty($ids_raw)) throw new InvalidArgumentException('Select at least one webhook.');
                $ids_arr  = array_map('intval', (array)$ids_raw);
                $wh_ids   = json_encode($ids_arr);
                $wh_id    = $ids_arr[0];
            } elseif ($svc === 'email') {
                $smtp_id  = int_input('smtp_sender_id');
                $recs_raw = str_input('email_recipients');
                if ($smtp_id === 0) throw new InvalidArgumentException('Select an SMTP sender.');
                $recs = array_filter(array_map('trim', preg_split('/[\r\n,]+/', $recs_raw)));
                if (empty($recs)) throw new InvalidArgumentException('Enter at least one recipient email.');
                $email_recs = json_encode(array_values($recs));
            }

            $st = $db->prepare(
                'UPDATE scheduled_alerts SET
                 service_type=:svc, webhook_id=:wid, webhook_ids=:wids,
                 smtp_sender_id=:sid, email_recipients=:erec,
                 title=:title, message=:msg, scheduled_at=:sched,
                 recurrence=:rec, status=:status
                 WHERE id=:id'
            );
            $st->bindValue(':svc',    $svc);
            $st->bindValue(':wid',    $wh_id,   $wh_id   ? SQLITE3_INTEGER : SQLITE3_NULL);
            $st->bindValue(':wids',   $wh_ids,  $wh_ids  ? SQLITE3_TEXT    : SQLITE3_NULL);
            $st->bindValue(':sid',    $smtp_id, $smtp_id ? SQLITE3_INTEGER : SQLITE3_NULL);
            $st->bindValue(':erec',   $email_recs, $email_recs ? SQLITE3_TEXT : SQLITE3_NULL);
            $st->bindValue(':title',  $title !== '' ? $title : null, $title !== '' ? SQLITE3_TEXT : SQLITE3_NULL);
            $st->bindValue(':msg',    $message);
            $st->bindValue(':sched',  $scheduled);
            $st->bindValue(':rec',    $recurrence);
            $st->bindValue(':status', $status);
            $st->bindValue(':id',     $id, SQLITE3_INTEGER);
            if (!$st->execute()) throw new RuntimeException('Failed to update alert.');
            echo json_encode(['ok' => true]);
            break;
        }

        case 'delete_alert': {
            $id = int_input('id');
            if ($id === 0) throw new InvalidArgumentException('Invalid ID.');
            $st = $db->prepare('DELETE FROM scheduled_alerts WHERE id=:id');
            $st->bindValue(':id', $id, SQLITE3_INTEGER); $st->execute();
            echo json_encode(['ok' => true]);
            break;
        }

        case 'pause_alert': {
            $id = int_input('id');
            if ($id === 0) throw new InvalidArgumentException('Invalid ID.');
            $st = $db->prepare("UPDATE scheduled_alerts SET status='paused' WHERE id=:id");
            $st->bindValue(':id', $id, SQLITE3_INTEGER); $st->execute();
            echo json_encode(['ok' => true]);
            break;
        }

        case 'resume_alert': {
            $id = int_input('id');
            if ($id === 0) throw new InvalidArgumentException('Invalid ID.');
            $st = $db->prepare("UPDATE scheduled_alerts SET status='active',last_error=NULL WHERE id=:id");
            $st->bindValue(':id', $id, SQLITE3_INTEGER); $st->execute();
            echo json_encode(['ok' => true]);
            break;
        }

        case 'dispatch_now': {
            $counts = dispatch_due_alerts($db);
            echo json_encode(['ok' => true, 'sent' => $counts['sent'], 'failed' => $counts['failed']]);
            break;
        }

        default:
            http_response_code(400);
            echo json_encode(['error' => 'Unknown action.']);
    }

} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
} catch (Throwable $e) {
    api_log_exception($e, 'alerts');
    http_response_code(500);
    echo json_encode(['error' => 'Request failed.']);
}
