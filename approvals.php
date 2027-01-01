<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/telegram.php';
require_login(); $cid = clinic_id();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)$_POST['id'];
    $status = ($_POST['decision'] ?? '') === 'approve' ? 'approved' : 'rejected';
    q("UPDATE appointments SET status=? WHERE id=? AND clinic_id=? AND status='pending'", [$status, $id, $cid]);
    $a = one("SELECT a.*, p.name pname, p.phone FROM appointments a JOIN patients p ON p.id=a.patient_id WHERE a.id=? AND a.clinic_id=?", [$id, $cid]);
    log_activity('appointment_' . $status, "#$id {$a['pname']}");
    telegram_notify(($status==='approved' ? '✅' : '❌') . " Appointment <b>$status</b>\nPatient: {$a['pname']}\nDate: {$a['appt_date']} {$a['appt_time']}", null, null, 'approval');
    flash(t('saved')); redirect('approvals.php');
}
$rows = all_rows("SELECT a.*, p.name pname, p.phone, d.name dname, s.name sname FROM appointments a JOIN patients p ON p.id=a.patient_id LEFT JOIN doctors d ON d.id=a.doctor_id LEFT JOIN services s ON s.id=a.service_id WHERE a.status='pending' AND a.clinic_id=? ORDER BY a.appt_date,a.appt_time", [$cid]);
$history = all_rows("SELECT a.*, p.name pname FROM appointments a JOIN patients p ON p.id=a.patient_id WHERE a.status IN ('approved','rejected') AND a.clinic_id=? ORDER BY a.id DESC LIMIT 10", [$cid]);
$pageTitle = t('approvals'); require __DIR__ . '/includes/header.php';
?>
<div class="grid two">
<?php foreach ($rows as $a): ?>
<div class="card hoverable appt-card"><div class="row-flex"><span class="avatar red"><?= e(avatar_initials($a['pname'])) ?></span><h3 style="margin:0"><?= e($a['pname']) ?></h3><span class="pill pending" style="margin-inline-start:auto"><?= e(t('pending')) ?></span></div>
<p class="muted"><?php if (($a['source'] ?? '') === 'online'): ?><span class="pill pending">🌐 <?= e(t('source_online')) ?></span> <?php endif; ?>📞 <?= e($a['phone']) ?> · 🦷 <?= e($a['dname']) ?> · ✨ <?= e($a['sname']) ?><br>
📅 <?= e($a['appt_date']) ?> ⏰ <?= e(substr($a['appt_time'],0,5)) ?></p>
<form method="post" style="display:flex;gap:8px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $a['id'] ?>">
<button class="btn" name="decision" value="approve" data-confirm="<?= e(t('confirm_approve')) ?>">✅ <?= e(t('approve')) ?></button>
<button class="btn red" name="decision" value="reject" data-confirm="<?= e(t('confirm_reject')) ?>">❌ <?= e(t('reject')) ?></button></form></div>
<?php endforeach; ?>
</div>
<?php if (!$rows): ?><div class="card"><?= empty_state('✅') ?></div><?php endif; ?>
<div class="card" style="margin-top:18px"><h3>🕐 <?= e(t('recent_decisions')) ?></h3>
<?php if (!$history): ?><?= empty_state('📜') ?><?php endif; ?>
<div class="timeline"><?php foreach ($history as $h): ?>
<div class="tl-item"><div class="tl-time"><?= e(substr($h['appt_time'],0,5)) ?></div>
<span class="avatar"><?= e(avatar_initials($h['pname'])) ?></span>
<div style="flex:1"><b><?= e($h['pname']) ?></b><br><span class="muted">📅 <?= e($h['appt_date']) ?></span></div>
<span class="pill <?= e($h['status']) ?>"><?= e(t($h['status'])) ?></span></div>
<?php endforeach; ?></div></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
