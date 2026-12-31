<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/telegram.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)$_POST['id'];
    $status = ($_POST['decision'] ?? '') === 'approve' ? 'approved' : 'rejected';
    q("UPDATE appointments SET status=? WHERE id=? AND status='pending'", [$status, $id]);
    $a = one("SELECT a.*, p.name pname, p.phone FROM appointments a JOIN patients p ON p.id=a.patient_id WHERE a.id=?", [$id]);
    log_activity('appointment_' . $status, "#$id {$a['pname']}");
    telegram_notify(($status==='approved' ? '✅' : '❌') . " Appointment <b>$status</b>\nPatient: {$a['pname']}\nDate: {$a['appt_date']} {$a['appt_time']}");
    flash(t('saved')); redirect('approvals.php');
}
$rows = all_rows("SELECT a.*, p.name pname, p.phone, d.name dname, s.name sname FROM appointments a JOIN patients p ON p.id=a.patient_id LEFT JOIN doctors d ON d.id=a.doctor_id LEFT JOIN services s ON s.id=a.service_id WHERE a.status='pending' ORDER BY a.appt_date,a.appt_time");
$pageTitle = t('approvals'); require __DIR__ . '/includes/header.php';
?>
<div class="grid two">
<?php foreach ($rows as $a): ?>
<div class="card"><h3><?= e($a['pname']) ?></h3>
<p class="muted">📞 <?= e($a['phone']) ?> · 🦷 <?= e($a['dname']) ?> · ✨ <?= e($a['sname']) ?><br>
📅 <?= e($a['appt_date']) ?> ⏰ <?= e(substr($a['appt_time'],0,5)) ?></p>
<form method="post" style="display:flex;gap:8px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $a['id'] ?>">
<button class="btn" name="decision" value="approve">✅ <?= e(t('approve')) ?></button>
<button class="btn red" name="decision" value="reject">❌ <?= e(t('reject')) ?></button></form></div>
<?php endforeach; ?>
</div>
<?php if (!$rows): ?><div class="card"><p class="muted"><?= e(t('no_data')) ?></p></div><?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
