<?php
/**
 * Mechavision Dental — Bot API for the ONE standalone Python Telegram bot.
 *
 * Multi-tenant design: there is a single Telegram bot for all clinics, but
 * every clinic/user has its own connection. A chat links itself with a
 * one-time code from Settings (/start MV-XXXXXX); from then on the website
 * resolves chat_id -> clinic and returns ONLY that clinic's data.
 * Approvals are verified server-side: the chat must be linked to the
 * appointment's clinic or the request is rejected with 403.
 *
 * Why an API at all: InfinityFree does not allow an external SQL host, so
 * the Python bot never connects to MySQL. It authenticates here with ONE
 * master bot secret (Settings embed snippet, held only by whoever runs
 * the bot) and pulls everything through this file.
 *
 * Auth: header  X-Bot-Secret: <secret>   (X-API-Key also accepted)
 * Actions: ping, link_chat, unlink_chat, chat_clinic,
 *   pending_notifications, mark_sent, mark_failed,
 *   pending_approvals, approve_appointment, reject_appointment,
 *   today_appointments, stats, tomorrow_reminders
 * Data actions require chat_id and are scoped to that chat's clinic.
 */
require_once __DIR__ . '/includes/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function api_out(array $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function api_fail(string $error, int $code): void {
    api_out(['ok' => false, 'error' => $error], $code);
}

/* ---- input (GET + POST form + JSON body) ---- */
$body = [];
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $json = json_decode((string)file_get_contents('php://input'), true);
    if (is_array($json)) $body = $json;
}
$in = array_merge($_GET, $_POST, $body);
$action = (string)($in['action'] ?? '');

/* ---- basic rate limit: 240 requests / minute / IP ---- */
$ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
try {
    q("CREATE TABLE IF NOT EXISTS bot_api_attempts (
         id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
         ip VARCHAR(45) DEFAULT '', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
         INDEX idx_ip_time (ip, created_at)
       ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    q("DELETE FROM bot_api_attempts WHERE created_at < NOW() - INTERVAL 1 DAY");
    $recent = (int)(one("SELECT COUNT(*) c FROM bot_api_attempts WHERE ip=? AND created_at > NOW() - INTERVAL 1 MINUTE", [$ip])['c'] ?? 0);
    q("INSERT INTO bot_api_attempts (ip) VALUES (?)", [$ip]);
    if ($recent >= 240) api_fail('rate_limited', 429);
} catch (Throwable $e) { /* rate limiting must never break the API */ }

/* ---- master bot secret (constant-time check) ---- */
$expected = setting('bot_api_key');
if ($expected === '') api_fail('api_not_configured', 503);
$given = (string)($_SERVER['HTTP_X_BOT_SECRET'] ?? ($_SERVER['HTTP_X_API_KEY'] ?? ($in['key'] ?? '')));
if ($given === '' || !hash_equals($expected, $given)) api_fail('unauthorized', 401);

/** Heartbeat: every authenticated call proves the one bot is alive. */
set_setting('bot_last_ping', date('Y-m-d H:i:s'));

/** Resolve a Telegram chat to its linked clinic. Null = unlinked (no data). */
function linked_clinic(string $chatId): ?array {
    if ($chatId === '') return null;
    try {
        return one("SELECT l.*, c.name AS clinic_name FROM telegram_links l
                    JOIN clinics c ON c.id = l.clinic_id AND c.active = 1
                    WHERE l.chat_id = ? AND l.is_active = 1", [$chatId]);
    } catch (Throwable $e) { return null; }
}
/** Clinic id for a data action, or fail: unlinked chats get zero data. */
function require_chat_clinic(array $in): array {
    $link = linked_clinic((string)($in['chat_id'] ?? ''));
    if (!$link) api_fail('chat_not_linked', 403);
    return $link;
}
function appt_rows(string $where, array $params): array {
    return all_rows(
        "SELECT a.id, a.clinic_id, a.appt_date, a.appt_time, a.status, a.source, a.notes,
                p.name AS patient_name, p.phone AS patient_phone,
                d.name AS doctor_name, s.name AS service_name
         FROM appointments a
         JOIN patients p ON p.id = a.patient_id
         LEFT JOIN doctors d ON d.id = a.doctor_id
         LEFT JOIN services s ON s.id = a.service_id
         WHERE $where ORDER BY a.appt_date, a.appt_time", $params);
}
function whatsapp_link_api(string $phone, string $text = ''): string {
    $digits = preg_replace('/\D/', '', $phone);
    if (str_starts_with((string)$digits, '0')) $digits = '964' . substr((string)$digits, 1);
    return 'https://wa.me/' . $digits . ($text !== '' ? '?text=' . rawurlencode($text) : '');
}

switch ($action) {

case 'ping':
    $pending = (int)(one("SELECT COUNT(*) c FROM telegram_log WHERE status='pending'")['c'] ?? 0);
    $links = 0;
    try { $links = (int)(one("SELECT COUNT(*) c FROM telegram_links WHERE is_active=1")['c'] ?? 0); }
    catch (Throwable $e) {}
    api_out(['ok' => true, 'server_time' => date('Y-m-d H:i:s'),
             'pending_notifications' => $pending, 'linked_chats' => $links]);

case 'link_chat':
    $code = strtoupper(trim((string)($in['code'] ?? '')));
    $chatId = trim((string)($in['chat_id'] ?? ''));
    $username = trim((string)($in['telegram_username'] ?? ''));
    if ($code === '' || $chatId === '') api_fail('missing_code_or_chat', 422);
    $row = null;
    try {
        $row = one("SELECT * FROM telegram_link_codes
                    WHERE code_hash = ? AND used_at IS NULL AND expires_at > NOW()",
                   [hash('sha256', $code)]);
    } catch (Throwable $e) {}
    if (!$row) api_fail('invalid_or_expired_code', 403);
    $clinicId = (int)$row['clinic_id'];
    $userId = $row['user_id'] !== null ? (int)$row['user_id'] : null;
    // Consume the code first (single-use), then bind the chat. Re-linking
    // the same chat replaces its clinic — a chat belongs to one clinic only.
    q("UPDATE telegram_link_codes SET used_at = NOW() WHERE id = ? AND used_at IS NULL", [(int)$row['id']]);
    q("INSERT INTO telegram_links (clinic_id, user_id, chat_id, telegram_username, linked_at, is_active)
       VALUES (?,?,?,?,NOW(),1)
       ON DUPLICATE KEY UPDATE clinic_id=VALUES(clinic_id), user_id=VALUES(user_id),
           telegram_username=VALUES(telegram_username), linked_at=NOW(), is_active=1",
      [$clinicId, $userId, $chatId, $username]);
    try {
        q("INSERT INTO activity_log (user_id, action, details) VALUES (?,?,?)",
          [$userId, 'telegram_linked', "clinic #$clinicId chat $chatId @$username"]);
    } catch (Throwable $e) {}
    $clinic = one("SELECT name FROM clinics WHERE id=?", [$clinicId]);
    api_out(['ok' => true, 'clinic_id' => $clinicId, 'clinic_name' => $clinic['name'] ?? '']);

case 'unlink_chat':
    $chatId = trim((string)($in['chat_id'] ?? ''));
    if ($chatId === '') api_fail('missing_chat', 422);
    $stmt = q("UPDATE telegram_links SET is_active = 0 WHERE chat_id = ? AND is_active = 1", [$chatId]);
    api_out(['ok' => true, 'unlinked' => $stmt->rowCount() > 0]);

case 'chat_clinic':
    $link = linked_clinic((string)($in['chat_id'] ?? ''));
    if (!$link) api_out(['ok' => true, 'linked' => false]);
    api_out(['ok' => true, 'linked' => true, 'clinic_id' => (int)$link['clinic_id'],
             'clinic_name' => $link['clinic_name']]);

case 'pending_notifications':
    // Each notification goes ONLY to the linked chats of its own clinic.
    // Clinics with no linked chat keep their notifications queued.
    $limit = min(50, max(1, (int)($in['limit'] ?? 20)));
    $rows = all_rows(
        "SELECT t.id, t.message, t.event, t.appointment_id, t.clinic_id, t.created_at,
                a.status AS appointment_status
         FROM telegram_log t
         LEFT JOIN appointments a ON a.id = t.appointment_id
         WHERE t.status='pending'
           AND EXISTS (SELECT 1 FROM telegram_links l
                       WHERE l.clinic_id = t.clinic_id AND l.is_active = 1)
         ORDER BY t.id ASC LIMIT $limit");
    $chatCache = [];
    foreach ($rows as &$r) {
        $cid = (int)$r['clinic_id'];
        if (!isset($chatCache[$cid])) {
            $chatCache[$cid] = array_column(all_rows(
                "SELECT chat_id FROM telegram_links WHERE clinic_id=? AND is_active=1", [$cid]),
                'chat_id');
        }
        $r['id'] = (int)$r['id'];
        $r['clinic_id'] = $cid;
        $r['appointment_id'] = $r['appointment_id'] !== null ? (int)$r['appointment_id'] : null;
        $r['chat_ids'] = $chatCache[$cid];
        $r['needs_approval'] = $r['appointment_id'] !== null && $r['appointment_status'] === 'pending';
    }
    api_out(['ok' => true, 'notifications' => $rows]);

case 'mark_sent':
case 'mark_failed':
    $ids = $in['ids'] ?? ($in['id'] ?? []);
    if (!is_array($ids)) $ids = [$ids];
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (!$ids) api_fail('no_ids', 422);
    $status = $action === 'mark_sent' ? 'sent' : 'failed';
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $stmt = q("UPDATE telegram_log SET status=?, sent_at=NOW()
               WHERE id IN ($ph) AND status='pending'",
              array_merge([$status], $ids));
    api_out(['ok' => true, 'updated' => $stmt->rowCount()]);

case 'pending_approvals':
    $link = require_chat_clinic($in);
    api_out(['ok' => true, 'clinic_name' => $link['clinic_name'], 'appointments' =>
        appt_rows("a.status='pending' AND a.clinic_id=?", [(int)$link['clinic_id']])]);

case 'approve_appointment':
case 'reject_appointment':
    // Server-side isolation: the chat must be linked to the appointment's
    // own clinic. A clinic A chat can never decide a clinic B appointment.
    $link = require_chat_clinic($in);
    $clinicId = (int)$link['clinic_id'];
    $id = (int)($in['appointment_id'] ?? ($in['id'] ?? 0));
    if ($id <= 0) api_fail('no_appointment_id', 422);
    $rows = appt_rows("a.id=?", [$id]);
    if (!$rows) api_fail('appointment_not_found', 404);
    if ((int)$rows[0]['clinic_id'] !== $clinicId) api_fail('clinic_mismatch', 403);
    $status = $action === 'approve_appointment' ? 'approved' : 'rejected';
    $stmt = q("UPDATE appointments SET status=? WHERE id=? AND clinic_id=? AND status='pending'",
              [$status, $id, $clinicId]);
    $a = appt_rows("a.id=? AND a.clinic_id=?", [$id, $clinicId])[0];
    $changed = $stmt->rowCount() > 0;
    if ($changed) {
        try {
            q("INSERT INTO activity_log (user_id, action, details) VALUES (?,?,?)",
              [$link['user_id'] !== null ? (int)$link['user_id'] : null,
               'appointment_' . $status . '_bot', "#$id {$a['patient_name']}"]);
        } catch (Throwable $e) {}
        // The bot edits its own message, so it passes notify=0 to avoid a duplicate.
        if ((string)($in['notify'] ?? '1') !== '0') {
            try {
                q("INSERT INTO telegram_log (chat_id, message, status, appointment_id, clinic_id, event)
                   VALUES ('', ?, 'pending', ?, ?, 'approval')",
                  [($status === 'approved' ? '✅' : '❌') . " Appointment <b>$status</b>\nPatient: {$a['patient_name']}\nDate: {$a['appt_date']} " . substr((string)$a['appt_time'], 0, 5),
                   $id, $clinicId]);
            } catch (Throwable $e) {}
        }
    }
    api_out(['ok' => true, 'changed' => $changed, 'status' => $a['status'], 'appointment' => $a]);

case 'today_appointments':
    $link = require_chat_clinic($in);
    $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($in['date'] ?? '')) ? $in['date'] : date('Y-m-d');
    api_out(['ok' => true, 'date' => $date, 'clinic_name' => $link['clinic_name'], 'appointments' =>
        appt_rows("a.appt_date=? AND a.clinic_id=? AND a.status IN ('pending','approved','completed')",
                  [$date, (int)$link['clinic_id']])]);

case 'stats':
    $link = require_chat_clinic($in);
    $clinicId = (int)$link['clinic_id'];
    $today = date('Y-m-d');
    $revenue = (float)(one("SELECT COALESCE(SUM(amount),0) s FROM payments WHERE clinic_id=? AND DATE(created_at)=?",
                           [$clinicId, $today])['s'] ?? 0);
    $appts = (int)(one("SELECT COUNT(*) c FROM appointments WHERE clinic_id=? AND appt_date=? AND status IN ('pending','approved','completed')",
                       [$clinicId, $today])['c'] ?? 0);
    $pending = (int)(one("SELECT COUNT(*) c FROM appointments WHERE clinic_id=? AND status='pending'", [$clinicId])['c'] ?? 0);
    $newPatients = (int)(one("SELECT COUNT(*) c FROM patients WHERE clinic_id=? AND DATE(created_at)=?",
                             [$clinicId, $today])['c'] ?? 0);
    api_out(['ok' => true, 'date' => $today, 'clinic_name' => $link['clinic_name'],
             'currency' => setting('currency', 'IQD'),
             'today_revenue' => $revenue, 'today_appointments' => $appts,
             'pending_approvals' => $pending, 'new_patients_today' => $newPatients]);

case 'tomorrow_reminders':
    $link = require_chat_clinic($in);
    $tomorrow = date('Y-m-d', strtotime('+1 day'));
    $rows = appt_rows("a.appt_date=? AND a.clinic_id=? AND a.status='approved'",
                      [$tomorrow, (int)$link['clinic_id']]);
    foreach ($rows as &$r) {
        $r['whatsapp_link'] = whatsapp_link_api((string)$r['patient_phone'],
            "Reminder: your appointment tomorrow {$r['appt_date']} at " . substr((string)$r['appt_time'], 0, 5)
            . ' — ' . $link['clinic_name']);
    }
    api_out(['ok' => true, 'date' => $tomorrow, 'clinic_name' => $link['clinic_name'],
             'reminders' => $rows]);

default:
    api_fail('unknown_action', 400);
}
