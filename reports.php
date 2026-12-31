<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/telegram.php';
require_login();
if (isset($_GET['daily_summary'])) {
    $today = date('Y-m-d');
    $appts = (int)one("SELECT COUNT(*) c FROM appointments WHERE appt_date=?",[$today])['c'];
    $rev = money(one("SELECT COALESCE(SUM(amount),0) s FROM payments WHERE DATE(created_at)=?",[$today])['s']);
    $newP = (int)one("SELECT COUNT(*) c FROM patients WHERE DATE(created_at)=?",[$today])['c'];
    telegram_notify("📊 <b>Daily summary $today</b>\nAppointments: $appts\nRevenue: $rev\nNew patients: $newP");
    flash(t('saved')); redirect('reports.php');
}
if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=payments.csv');
    echo "\xEF\xBB\xBFdate,patient,amount,method\n";
    foreach (all_rows("SELECT pay.created_at, p.name, pay.amount, pay.method FROM payments pay JOIN patients p ON p.id=pay.patient_id ORDER BY pay.created_at") as $r)
        echo implode(',', array_map(fn($v)=>'"'.str_replace('"','""',$v).'"', $r)) . "\n";
    exit;
}
$daily = all_rows("SELECT DATE(created_at) d, SUM(amount) s, COUNT(*) c FROM payments WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY) GROUP BY DATE(created_at) ORDER BY d");
$monthly = all_rows("SELECT DATE_FORMAT(created_at,'%Y-%m') m, SUM(amount) s FROM payments GROUP BY m ORDER BY m DESC LIMIT 12");
$max = max(1, ...array_map(fn($r)=>(float)$r['s'], $daily ?: [['s'=>1]]));
$topServices = all_rows("SELECT s.name, COUNT(*) c, SUM(tr.price) total FROM treatments tr JOIN services s ON s.id=tr.service_id GROUP BY s.name ORDER BY c DESC LIMIT 10");
$pageTitle = t('reports'); require __DIR__ . '/includes/header.php';
?>
<div style="display:flex;gap:8px;margin-bottom:16px;flex-wrap:wrap">
<a class="btn sm" href="?daily_summary=1">✈️ <?= e(t('send_daily_summary')) ?></a>
<a class="btn ghost sm" href="?export=1">⬇️ <?= e(t('export')) ?> CSV</a></div>
<div class="grid two">
<div class="card"><h3><?= e(t('daily_revenue')) ?> (30 <?= e(t('day')) ?>)</h3>
<?php foreach ($daily as $r): ?><div class="bar-row"><span><?= e($r['d']) ?></span><div class="bar"><i style="width:<?= round($r['s']/$max*100) ?>%"></i></div><b><?= money($r['s']) ?></b></div><?php endforeach; ?>
<?php if (!$daily): ?><p class="muted"><?= e(t('no_data')) ?></p><?php endif; ?></div>
<div class="card"><h3><?= e(t('revenue_month')) ?></h3><table>
<tr><th><?= e(t('month')) ?></th><th><?= e(t('total')) ?></th></tr>
<?php foreach ($monthly as $r): ?><tr><td><?= e($r['m']) ?></td><td><?= money($r['s']) ?></td></tr><?php endforeach; ?></table>
<h3 style="margin-top:22px"><?= e(t('services')) ?></h3><table>
<tr><th><?= e(t('name')) ?></th><th>#</th><th><?= e(t('total')) ?></th></tr>
<?php foreach ($topServices as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= e($r['c']) ?></td><td><?= money($r['total']) ?></td></tr><?php endforeach; ?></table></div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
