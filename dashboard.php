<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
$today = date('Y-m-d');
$stats = [
 [t('today_appointments'), (int)one("SELECT COUNT(*) c FROM appointments WHERE appt_date=?",[$today])['c'], '📅'],
 [t('pending'), (int)one("SELECT COUNT(*) c FROM appointments WHERE status='pending'")['c'], '⏳'],
 [t('total_patients'), (int)one("SELECT COUNT(*) c FROM patients")['c'], '🧑'],
 [t('revenue_today'), money(one("SELECT COALESCE(SUM(amount),0) s FROM payments WHERE DATE(created_at)=?",[$today])['s']), '💰'],
 [t('revenue_month'), money(one("SELECT COALESCE(SUM(amount),0) s FROM payments WHERE DATE_FORMAT(created_at,'%Y-%m')=DATE_FORMAT(NOW(),'%Y-%m')")['s']), '📈'],
 [t('debts'), money(one("SELECT COALESCE(SUM(price),0) s FROM treatments")['s'] - one("SELECT COALESCE(SUM(amount),0) s FROM payments")['s']), '🧾'],
];
$week = all_rows("SELECT DATE(created_at) d, SUM(amount) s FROM payments WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) GROUP BY DATE(created_at) ORDER BY d");
$max = max(1, ...array_map(fn($r)=>(float)$r['s'], $week ?: [['s'=>1]]));
$todayList = all_rows("SELECT a.*, p.name pname, d.name dname, s.name sname FROM appointments a JOIN patients p ON p.id=a.patient_id LEFT JOIN doctors d ON d.id=a.doctor_id LEFT JOIN services s ON s.id=a.service_id WHERE a.appt_date=? AND a.status<>'cancelled' ORDER BY a.appt_time",[$today]);
$pendingList = all_rows("SELECT a.*, p.name pname, p.phone FROM appointments a JOIN patients p ON p.id=a.patient_id WHERE a.status='pending' ORDER BY a.appt_date,a.appt_time LIMIT 5");
$pageTitle = t('dashboard'); require __DIR__ . '/includes/header.php';
?>
<div class="quick no-print" style="margin-bottom:18px">
  <a href="appointments.php">📅 <?= e(t('new_appointment')) ?></a>
  <a href="patients.php">🧑 <?= e(t('new_patient')) ?></a>
  <a href="payments.php">💰 <?= e(t('new_payment')) ?></a>
  <a href="approvals.php" class="red">✅ <?= e(t('approvals')) ?></a>
</div>
<div class="grid stats">
<?php foreach ($stats as [$lbl,$num,$icon]): ?>
<div class="card stat"><div class="icon"><?= $icon ?></div><div class="num"><?= e($num) ?></div><div class="lbl"><?= e($lbl) ?></div></div>
<?php endforeach; ?>
</div>
<div class="grid two" style="margin-top:18px">
<div class="card"><h3>🕐 <?= e(t('today_timeline')) ?></h3>
<?php if (!$todayList): ?><?= empty_state('📅') ?><?php endif; ?>
<div class="timeline">
<?php foreach ($todayList as $a): ?>
<div class="tl-item"><div class="tl-time"><?= e(substr($a['appt_time'],0,5)) ?></div>
<span class="avatar"><?= e(avatar_initials($a['pname'])) ?></span>
<div style="flex:1;min-width:0"><b><?= e($a['pname']) ?></b><br><span class="muted"><i class="doc-dot" style="background:<?= doctor_color($a['doctor_id']) ?>"></i><?= e($a['dname']) ?> · <?= e($a['sname']) ?></span></div>
<span class="pill <?= e($a['status']) ?>"><?= e(t($a['status'])) ?></span></div>
<?php endforeach; ?></div></div>
<div class="card"><h3>⏳ <?= e(t('pending_approvals')) ?> <a class="btn ghost sm" style="float:inline-end" href="approvals.php"><?= e(t('view_all')) ?></a></h3>
<?php if (!$pendingList): ?><?= empty_state('✅') ?><?php endif; ?>
<div class="timeline">
<?php foreach ($pendingList as $a): ?>
<div class="tl-item"><div class="tl-time"><?= e(substr($a['appt_time'],0,5)) ?></div>
<span class="avatar red"><?= e(avatar_initials($a['pname'])) ?></span>
<div style="flex:1;min-width:0"><b><?= e($a['pname']) ?></b><br><span class="muted">📅 <?= e($a['appt_date']) ?> · 📞 <?= e($a['phone']) ?></span></div>
<a class="btn sm" href="approvals.php"><?= e(t('approve')) ?></a></div>
<?php endforeach; ?></div></div>
</div>
<div class="card" style="margin-top:18px"><h3>📈 <?= e(t('revenue_7days')) ?></h3>
<?php foreach ($week as $r): ?><div class="bar-row"><span><?= e(date('D d/m', strtotime($r['d']))) ?></span><div class="bar"><i style="width:<?= round($r['s']/$max*100) ?>%"></i></div><b><?= money($r['s']) ?></b></div><?php endforeach; ?>
<?php if (!$week): ?><?= empty_state('📈') ?><?php endif; ?></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
