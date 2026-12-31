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
$upcoming = all_rows("SELECT a.*, p.name pname, d.name dname FROM appointments a JOIN patients p ON p.id=a.patient_id LEFT JOIN doctors d ON d.id=a.doctor_id WHERE a.appt_date>=? AND a.status IN ('pending','approved') ORDER BY a.appt_date,a.appt_time LIMIT 8",[$today]);
$pageTitle = t('dashboard'); require __DIR__ . '/includes/header.php';
?>
<div class="grid stats">
<?php foreach ($stats as [$lbl,$num,$icon]): ?>
<div class="card stat"><div style="font-size:24px"><?= $icon ?></div><div class="num"><?= e($num) ?></div><div class="lbl"><?= e($lbl) ?></div></div>
<?php endforeach; ?>
</div>
<div class="grid two" style="margin-top:18px">
<div class="card"><h3><?= e(t('daily_revenue')) ?> (7 <?= e(t('day')) ?>)</h3>
<?php foreach ($week as $r): ?><div class="bar-row"><span><?= e($r['d']) ?></span><div class="bar"><i style="width:<?= round($r['s']/$max*100) ?>%"></i></div><b><?= money($r['s']) ?></b></div><?php endforeach; ?>
<?php if (!$week): ?><p class="muted"><?= e(t('no_data')) ?></p><?php endif; ?></div>
<div class="card"><h3><?= e(t('appointments')) ?></h3>
<table><tr><th><?= e(t('patient')) ?></th><th><?= e(t('doctor')) ?></th><th><?= e(t('date')) ?></th><th><?= e(t('status')) ?></th></tr>
<?php foreach ($upcoming as $a): ?><tr><td><?= e($a['pname']) ?></td><td><?= e($a['dname']) ?></td><td><?= e($a['appt_date'].' '.$a['appt_time']) ?></td><td><span class="pill <?= e($a['status']) ?>"><?= e(t($a['status'])) ?></span></td></tr><?php endforeach; ?>
</table></div></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
