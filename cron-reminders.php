<?php
/**
 * Automatic reminders for tomorrow's approved appointments.
 * CLI:  php cron-reminders.php
 * Web:  cron-reminders.php?key=SECRET   (secret: Settings page, generated automatically)
 * Safe to run repeatedly — reminders_log prevents duplicates.
 */
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/telegram.php';

$isCli = PHP_SAPI === 'cli';
if (!$isCli) {
    $key = (string)($_GET['key'] ?? '');
    if ($key === '' || !hash_equals(cron_secret(), $key)) {
        http_response_code(403); exit('Forbidden');
    }
    header('Content-Type: text/plain; charset=utf-8');
}
if (setting('reminder_enabled', '1') === '0') {
    echo "Reminders disabled in settings.\n"; exit(0);
}
$tomorrow = date('Y-m-d', strtotime('+1 day'));
$rows = all_rows(
    "SELECT a.*, p.name pname, p.phone, d.name dname, s.name sname, c.name clinic_name
     FROM appointments a
     JOIN patients p ON p.id=a.patient_id
     LEFT JOIN doctors d ON d.id=a.doctor_id
     LEFT JOIN services s ON s.id=a.service_id
     LEFT JOIN clinics c ON c.id=a.clinic_id
     WHERE a.appt_date=? AND a.status='approved' ORDER BY a.clinic_id, a.appt_time", [$tomorrow]);

$sent = 0; $skipped = 0; $lines = [];
foreach ($rows as $a) {
    $waText = "Reminder: your appointment tomorrow {$a['appt_date']} at " . substr($a['appt_time'], 0, 5)
            . " with " . ($a['dname'] ?? '') . " — " . ($a['clinic_name'] ?? setting('clinic_name', 'Mechavision Dental'));
    $wa = whatsapp_link((string)$a['phone'], $waText);
    // Unique (appointment, channel, date) makes this idempotent.
    $stmt = q("INSERT IGNORE INTO reminders_log (clinic_id, appointment_id, channel, reminder_date, whatsapp_link)
               VALUES (?,?, 'telegram', ?, ?)", [(int)$a['clinic_id'], (int)$a['id'], $tomorrow, $wa]);
    if ($stmt->rowCount() === 0) { $skipped++; continue; }
    $lines[] = "• " . substr($a['appt_time'], 0, 5) . " {$a['pname']} ({$a['phone']}) — {$a['dname']} · {$a['sname']}\n  WhatsApp: $wa";
    $sent++;
}
if ($sent > 0) {
    telegram_notify("🔔 <b>Tomorrow's reminders — $tomorrow</b>\n" . implode("\n", $lines), null, null, 'reminder');
    log_activity('reminders_cron', "$tomorrow sent=$sent skipped=$skipped");
}
echo "Reminders for $tomorrow: sent=$sent skipped_duplicates=$skipped total_approved=" . count($rows) . "\n";
foreach ($lines as $l) echo $l . "\n";
