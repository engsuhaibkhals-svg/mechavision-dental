<?php
require_once __DIR__ . '/includes/functions.php';
require_login(); $cid = clinic_id();
$rx = one("SELECT rx.*, p.name pname, p.phone, p.age, d.name dname, c.name clinic_name, c.phone clinic_phone_c
           FROM prescriptions rx JOIN patients p ON p.id=rx.patient_id
           LEFT JOIN doctors d ON d.id=rx.doctor_id LEFT JOIN clinics c ON c.id=rx.clinic_id
           WHERE rx.id=? AND rx.clinic_id=?", [(int)($_GET['id'] ?? 0), $cid]);
if (!$rx) { http_response_code(404); exit('Prescription not found'); }
$items = all_rows("SELECT * FROM prescription_items WHERE prescription_id=? ORDER BY id", [$rx['id']]);
?>
<!DOCTYPE html><html lang="<?= lang() ?>" dir="<?= dir_attr() ?>"><head><meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e(t('prescriptions')) ?> #<?= $rx['id'] ?></title>
<link rel="stylesheet" href="assets/css/style.css"></head><body>
<div class="receipt" style="max-width:680px">
<div style="text-align:center"><div class="eye"></div>
<h2>Mecha<span style="color:var(--red)">vision</span> Dental</h2>
<p class="muted"><?= e($rx['clinic_name'] ?: setting('clinic_name','Mechavision Dental')) ?> ·
📞 <?= e($rx['clinic_phone_c'] ?: setting('clinic_phone','')) ?></p></div>
<hr>
<table>
<tr><td><?= e(t('prescriptions')) ?> #</td><td><b><?= $rx['id'] ?></b></td>
    <td><?= e(t('date')) ?></td><td><b><?= e(substr($rx['created_at'],0,10)) ?></b></td></tr>
<tr><td><?= e(t('patient')) ?></td><td><b><?= e($rx['pname']) ?></b> (<?= e($rx['phone']) ?>)</td>
    <td><?= e(t('age')) ?></td><td><?= e($rx['age']) ?></td></tr>
<tr><td><?= e(t('doctor')) ?></td><td><b><?= e($rx['dname']) ?></b></td>
    <td><?= e(t('diagnosis')) ?></td><td><?= e($rx['diagnosis']) ?></td></tr>
</table>
<h3 style="margin:20px 0 6px">℞</h3>
<table><tr><th>#</th><th><?= e(t('medicine')) ?></th><th><?= e(t('dosage')) ?></th>
<th><?= e(t('frequency')) ?></th><th><?= e(t('duration_days')) ?></th></tr>
<?php foreach ($items as $i => $it): ?><tr><td><?= $i+1 ?></td><td><b><?= e($it['medicine']) ?></b>
<?php if ($it['notes']): ?><br><span class="muted"><?= e($it['notes']) ?></span><?php endif; ?></td>
<td><?= e($it['dosage']) ?></td><td><?= e($it['frequency']) ?></td><td><?= e($it['duration']) ?></td></tr><?php endforeach; ?>
</table>
<?php if ($rx['notes']): ?><p class="muted" style="margin-top:14px"><?= e(t('notes')) ?>: <?= e($rx['notes']) ?></p><?php endif; ?>
<div style="display:flex;justify-content:space-between;margin-top:44px">
<span class="muted">Mechavision Dental · <?= e(t('tagline')) ?></span>
<span><?= e($rx['dname']) ?><br><span class="muted">________________</span></span></div>
<div style="margin-top:18px" class="no-print">
<button class="btn" onclick="window.print()">🖨️ <?= e(t('print')) ?></button>
<a class="btn ghost" href="prescriptions.php"><?= e(t('prescriptions')) ?></a></div>
</div></body></html>
