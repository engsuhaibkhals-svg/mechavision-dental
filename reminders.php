<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/telegram.php';
require_login(); $cid = clinic_id();
$tomorrow = date('Y-m-d', strtotime('+1 day'));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $rows = all_rows("SELECT a.*, p.name pname, p.phone, d.name dname FROM appointments a JOIN patients p ON p.id=a.patient_id LEFT JOIN doctors d ON d.id=a.doctor_id WHERE a.appt_date=? AND a.clinic_id=? AND a.status='approved' ORDER BY a.appt_time", [$tomorrow, $cid]);
    $lines = ["🔔 <b>Reminders — $tomorrow</b>"];
    foreach ($rows as $a) $lines[] = "• {$a['appt_time']} {$a['pname']} ({$a['phone']}) — {$a['dname']}";
    if (!$rows) $lines[] = "No approved appointments.";
    telegram_notify(implode("\n", $lines));
    log_activity('reminders_sent', $tomorrow);
    flash(t('saved')); redirect('reminders.php');
}
$rows = all_rows("SELECT a.*, p.name pname, p.phone, d.name dname, s.name sname FROM appointments a JOIN patients p ON p.id=a.patient_id LEFT JOIN doctors d ON d.id=a.doctor_id LEFT JOIN services s ON s.id=a.service_id WHERE a.appt_date=? AND a.clinic_id=? AND a.status IN ('approved','pending') ORDER BY a.appt_time", [$tomorrow, $cid]);
$pageTitle = t('reminders'); require __DIR__ . '/includes/header.php';
?>
<div class="card"><h3>🔔 <?= e(t('tomorrow')) ?> — <?= e($tomorrow) ?></h3>
<?php if (!$rows): ?><?= empty_state('🔔') ?><?php endif; ?>
<div class="timeline">
<?php foreach ($rows as $a): ?>
<div class="tl-item"><div class="tl-time"><?= e(substr($a['appt_time'],0,5)) ?></div>
<span class="avatar"><?= e(avatar_initials($a['pname'])) ?></span>
<div style="flex:1;min-width:0"><b><?= e($a['pname']) ?></b><br><span class="muted">📞 <?= e($a['phone']) ?> · <i class="doc-dot" style="background:<?= doctor_color($a['doctor_id']) ?>"></i><?= e($a['dname']) ?> · <?= e($a['sname']) ?></span></div>
<span class="pill <?= e($a['status']) ?>"><?= e(t($a['status'])) ?></span>
<a class="btn ghost sm" target="_blank" href="<?= e(whatsapp_link((string)$a['phone'], 'Reminder: appointment tomorrow ' . $a['appt_date'] . ' ' . substr($a['appt_time'],0,5))) ?>">WhatsApp</a></div>
<?php endforeach; ?></div>
<form method="post" style="margin-top:16px"><?= csrf_field() ?>
<button class="btn">✈️ <?= e(t('reminders')) ?> — Telegram</button></form></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
