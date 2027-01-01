<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/telegram.php';
require_login(); $cid = clinic_id();
if (isset($_GET['daily_summary'])) {
    $today = date('Y-m-d');
    $appts = (int)one("SELECT COUNT(*) c FROM appointments WHERE appt_date=? AND clinic_id=?",[$today,$cid])['c'];
    $rev = money(one("SELECT COALESCE(SUM(amount),0) s FROM payments WHERE DATE(created_at)=? AND clinic_id=?",[$today,$cid])['s']);
    $newP = (int)one("SELECT COUNT(*) c FROM patients WHERE DATE(created_at)=? AND clinic_id=?",[$today,$cid])['c'];
    telegram_notify("📊 <b>Daily summary $today</b>\nAppointments: $appts\nRevenue: $rev\nNew patients: $newP");
    flash(t('saved')); redirect('reports.php');
}
if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=payments.csv');
    echo "\xEF\xBB\xBFdate,patient,amount,method\n";
    foreach (all_rows("SELECT pay.created_at, p.name, pay.amount, pay.method FROM payments pay JOIN patients p ON p.id=pay.patient_id WHERE pay.clinic_id=? ORDER BY pay.created_at", [$cid]) as $r)
        echo implode(',', array_map(fn($v)=>'"'.str_replace('"','""',$v).'"', $r)) . "\n";
    exit;
}
$daily = all_rows("SELECT DATE(created_at) d, SUM(amount) s, COUNT(*) c FROM payments WHERE clinic_id=? AND created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY) GROUP BY DATE(created_at) ORDER BY d", [$cid]);
$monthly = all_rows("SELECT DATE_FORMAT(created_at,'%Y-%m') m, SUM(amount) s FROM payments WHERE clinic_id=? GROUP BY m ORDER BY m DESC LIMIT 12", [$cid]);
$max = max(1, ...array_map(fn($r)=>(float)$r['s'], $daily ?: [['s'=>1]]));
$topServices = all_rows("SELECT s.name, COUNT(*) c, SUM(tr.price) total FROM treatments tr JOIN services s ON s.id=tr.service_id WHERE tr.clinic_id=? GROUP BY s.name ORDER BY c DESC LIMIT 10", [$cid]);
/* Per-doctor report: revenue = treatment prices by doctor in range; commission = revenue x %. */
$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : date('Y-m-01');
$to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : date('Y-m-d');
$doctorRows = all_rows(
  "SELECT d.id, d.name, d.commission_percent,
     (SELECT COUNT(*) FROM appointments a WHERE a.doctor_id=d.id AND a.clinic_id=d.clinic_id
        AND a.appt_date BETWEEN ? AND ? AND a.status NOT IN ('cancelled','rejected')) appts,
     (SELECT COUNT(*) FROM treatments tr WHERE tr.doctor_id=d.id AND tr.clinic_id=d.clinic_id
        AND DATE(tr.created_at) BETWEEN ? AND ?) treats,
     (SELECT COALESCE(SUM(tr.price),0) FROM treatments tr WHERE tr.doctor_id=d.id AND tr.clinic_id=d.clinic_id
        AND DATE(tr.created_at) BETWEEN ? AND ?) revenue
   FROM doctors d WHERE d.clinic_id=? ORDER BY revenue DESC",
  [$from, $to, $from, $to, $from, $to, $cid]);
foreach ($doctorRows as &$dr) $dr['commission_amount'] = (float)$dr['revenue'] * (float)$dr['commission_percent'] / 100;
unset($dr);
if (isset($_GET['export_doctors'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=doctor-report.csv');
    echo "\xEF\xBB\xBFdoctor,appointments,treatments,revenue,commission_percent,commission_amount\n";
    foreach ($doctorRows as $r)
        echo implode(',', array_map(fn($v)=>'"'.str_replace('"','""',(string)$v).'"',
            [$r['name'], $r['appts'], $r['treats'], $r['revenue'], $r['commission_percent'], round($r['commission_amount'],2)])) . "\n";
    exit;
}
$pageTitle = t('reports'); require __DIR__ . '/includes/header.php';
?>
<div style="display:flex;gap:8px;margin-bottom:16px;flex-wrap:wrap">
<a class="btn sm" href="?daily_summary=1">✈️ <?= e(t('send_daily_summary')) ?></a>
<a class="btn ghost sm" href="?export=1">⬇️ <?= e(t('export')) ?> CSV</a></div>
<div class="grid two">
<div class="card"><h3><?= e(t('daily_revenue')) ?> (30 <?= e(t('day')) ?>)</h3>
<?php foreach ($daily as $r): ?><div class="bar-row"><span><?= e($r['d']) ?></span><div class="bar"><i style="width:<?= round($r['s']/$max*100) ?>%"></i></div><b><?= money($r['s']) ?></b></div><?php endforeach; ?>
<?php if (!$daily): ?><?= empty_state('📊') ?><?php endif; ?></div>
<div class="card"><h3><?= e(t('revenue_month')) ?></h3><table>
<tr><th><?= e(t('month')) ?></th><th><?= e(t('total')) ?></th></tr>
<?php foreach ($monthly as $r): ?><tr><td><?= e($r['m']) ?></td><td><?= money($r['s']) ?></td></tr><?php endforeach; ?></table>
<h3 style="margin-top:22px"><?= e(t('services')) ?></h3><table>
<tr><th><?= e(t('name')) ?></th><th>#</th><th><?= e(t('total')) ?></th></tr>
<?php foreach ($topServices as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= e($r['c']) ?></td><td><?= money($r['total']) ?></td></tr><?php endforeach; ?></table></div>
</div>
<div class="card" style="margin-top:18px"><h3>🦷 <?= e(t('doctor_reports')) ?></h3>
<form method="get" class="filters">
<label><?= e(t('from_date')) ?></label><input type="date" name="from" value="<?= e($from) ?>">
<label><?= e(t('to_date')) ?></label><input type="date" name="to" value="<?= e($to) ?>">
<button class="btn ghost sm"><?= e(t('filter')) ?></button>
<a class="btn ghost sm" href="?from=<?= e($from) ?>&to=<?= e($to) ?>&export_doctors=1">⬇️ CSV</a></form>
<table><tr><th><?= e(t('doctor')) ?></th><th><?= e(t('appointments')) ?></th><th><?= e(t('treatments_count')) ?></th>
<th><?= e(t('revenue')) ?></th><th><?= e(t('commission')) ?></th><th><?= e(t('commission_amount')) ?></th></tr>
<?php foreach ($doctorRows as $r): ?><tr>
<td><i class="doc-dot" style="background:<?= doctor_color($r['id']) ?>"></i><b><?= e($r['name']) ?></b></td>
<td><?= (int)$r['appts'] ?></td><td><?= (int)$r['treats'] ?></td><td><?= money($r['revenue']) ?></td>
<td><?= e(rtrim(rtrim(number_format((float)$r['commission_percent'],2),'0'),'.')) ?>%</td>
<td><b><?= money($r['commission_amount']) ?></b></td></tr><?php endforeach; ?></table>
<?php if (!$doctorRows): ?><?= empty_state('🦷') ?><?php endif; ?></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
