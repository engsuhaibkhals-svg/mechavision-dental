<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/telegram.php';
require_login();
$id = (int)($_GET['id'] ?? 0);
$p = one("SELECT * FROM patients WHERE id=?", [$id]);
if (!$p) { http_response_code(404); exit('Patient not found'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'update') {
        q("UPDATE patients SET name=?, phone=?, email=?, age=?, gender=?, address=?, allergies=?, medical_notes=? WHERE id=?",
          [$_POST['name'], $_POST['phone'], $_POST['email'], (int)$_POST['age'] ?: null, $_POST['gender'],
           $_POST['address'], $_POST['allergies'], $_POST['medical_notes'], $id]);
        log_activity('patient_updated', $_POST['name']); flash(t('saved'));
    }
    if (($_POST['action'] ?? '') === 'treatment') {
        $svc = one("SELECT * FROM services WHERE id=?", [(int)$_POST['service_id']]);
        $price = $_POST['price'] !== '' ? (float)$_POST['price'] : (float)($svc['price'] ?? 0);
        q("INSERT INTO treatments (patient_id, doctor_id, service_id, tooth_number, description, price) VALUES (?,?,?,?,?,?)",
          [$id, (int)$_POST['doctor_id'] ?: null, (int)$_POST['service_id'] ?: null,
           (int)$_POST['tooth_number'] ?: null, $_POST['description'] ?? '', $price]);
        log_activity('treatment_added', "{$p['name']} " . money($price)); flash(t('saved'));
    }
    if (($_POST['action'] ?? '') === 'payment') {
        q("INSERT INTO payments (patient_id, amount, method, notes) VALUES (?,?,?,?)",
          [$id, (float)$_POST['amount'], $_POST['method'] ?? 'cash', $_POST['notes'] ?? '']);
        $payId = (int)db()->lastInsertId();
        log_activity('payment_recorded', "{$p['name']} " . money($_POST['amount']));
        telegram_notify("💰 <b>Payment received</b>\nPatient: {$p['name']}\nAmount: " . money($_POST['amount']) . "\nReceipt: #$payId", null, null, 'payment');
        flash(t('saved'));
    }
    redirect('patient.php?id=' . $id);
}
$teeth = [];
foreach (all_rows("SELECT * FROM tooth_chart WHERE patient_id=?", [$id]) as $r) $teeth[(int)$r['tooth_number']] = $r['status'];
$treatments = all_rows("SELECT tr.*, s.name sname, d.name dname FROM treatments tr LEFT JOIN services s ON s.id=tr.service_id LEFT JOIN doctors d ON d.id=tr.doctor_id WHERE tr.patient_id=? ORDER BY tr.created_at DESC", [$id]);
$payments = all_rows("SELECT * FROM payments WHERE patient_id=? ORDER BY created_at DESC", [$id]);
$totalTreat = array_sum(array_column($treatments, 'price'));
$totalPaid = array_sum(array_column($payments, 'amount'));
$doctors = all_rows("SELECT id,name FROM doctors WHERE active=1");
$services = all_rows("SELECT id,name,price FROM services WHERE active=1");
$pageTitle = t('patient_file') . ' — ' . $p['name']; require __DIR__ . '/includes/header.php';
?>
<div class="grid two">
<div class="card"><div class="row-flex"><span class="avatar" style="width:58px;height:58px;font-size:22px"><?= e(avatar_initials($p['name'])) ?></span>
<div><h3 style="margin:0"><?= e($p['name']) ?></h3><span class="muted">#<?= $p['id'] ?> · <?= e(t('created')) ?> <?= e(substr($p['created_at'],0,10)) ?></span></div>
<button class="btn ghost sm no-print" style="margin-inline-start:auto" onclick="window.print()">🖨️ <?= e(t('print_file')) ?></button></div>
<p class="muted">📞 <?= e($p['phone']) ?> · <?= e(t('age')) ?>: <?= e($p['age']) ?> · <?= e($p['address']) ?><br>
⚠️ <?= e(t('allergies')) ?>: <?= e($p['allergies'] ?: '—') ?><br><?= e($p['medical_notes']) ?></p>
<h4 style="margin-bottom:4px">💰 <?= e(t('balance_summary')) ?></h4>
<div class="balance-bar"><i style="width:<?= $totalTreat > 0 ? min(100, round($totalPaid/$totalTreat*100)) : 100 ?>%"></i></div>
<p><b><?= e(t('total')) ?>:</b> <?= money($totalTreat) ?> · <b><?= e(t('paid')) ?>:</b> <?= money($totalPaid) ?> ·
<b><?= e(t('remaining')) ?>:</b> <?php if ($totalTreat-$totalPaid > 0): ?><span class="pill debt"><?= money($totalTreat-$totalPaid) ?></span><?php else: ?><span class="pill nodebt"><?= e(t('no_debt')) ?></span><?php endif; ?></p>
<details><summary><?= e(t('edit')) ?></summary>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="update">
<label><?= e(t('name')) ?></label><input name="name" value="<?= e($p['name']) ?>" required>
<label><?= e(t('phone')) ?></label><input name="phone" value="<?= e($p['phone']) ?>">
<label><?= e(t('email')) ?></label><input name="email" value="<?= e($p['email']) ?>">
<label><?= e(t('age')) ?></label><input name="age" type="number" value="<?= e($p['age']) ?>">
<label><?= e(t('gender')) ?></label><select name="gender">
<option value="male" <?= $p['gender']==='male'?'selected':'' ?>><?= e(t('male')) ?></option>
<option value="female" <?= $p['gender']==='female'?'selected':'' ?>><?= e(t('female')) ?></option></select>
<label><?= e(t('address')) ?></label><input name="address" value="<?= e($p['address']) ?>">
<label><?= e(t('allergies')) ?></label><input name="allergies" value="<?= e($p['allergies']) ?>">
<label><?= e(t('medical_notes')) ?></label><input name="medical_notes" value="<?= e($p['medical_notes']) ?>">
<button class="btn"><?= e(t('save')) ?></button></form></details></div>

<div class="card"><h3>🦷 <?= e(t('dental_chart')) ?></h3>
<div class="teeth-label"><?= e(t('upper_teeth')) ?> 1–16</div>
<div class="teeth">
<?php for ($n=1;$n<=16;$n++): $st = $teeth[$n] ?? 'healthy'; ?>
<button type="button" class="tooth <?= e($st) ?>" data-patient="<?= $id ?>" data-tooth="<?= $n ?>" data-status="<?= e($st) ?>" title="<?= $n ?> · <?= e(t($st)) ?>"><?= $n ?></button>
<?php endfor; ?></div>
<div class="teeth-label"><?= e(t('lower_teeth')) ?> 17–32</div>
<div class="teeth">
<?php for ($n=17;$n<=32;$n++): $st = $teeth[$n] ?? 'healthy'; ?>
<button type="button" class="tooth <?= e($st) ?>" data-patient="<?= $id ?>" data-tooth="<?= $n ?>" data-status="<?= e($st) ?>" title="<?= $n ?> · <?= e(t($st)) ?>"><?= $n ?></button>
<?php endfor; ?></div>
<div class="legend">
<?php foreach (['healthy'=>'#e5e7eb','caries'=>'#fbbf24','filled'=>'#60a5fa','crown'=>'#facc15','root_canal'=>'#fb7185','implant'=>'#a78bfa','extracted'=>'#374151'] as $k=>$c): ?>
<span><i class="dot" style="background:<?= $c ?>"></i><?= e(t($k)) ?></span><?php endforeach; ?>
</div><p class="muted">👆 <?= e(t('click_tooth')) ?></p></div>
</div>

<div class="grid two" style="margin-top:18px">
<div class="card"><h3>🦷 <?= e(t('treatments_timeline')) ?></h3>
<?php if (!$treatments): ?><?= empty_state('🦷') ?><?php endif; ?>
<table><tr><th><?= e(t('date')) ?></th><th><?= e(t('service')) ?></th><th><?= e(t('tooth')) ?></th><th><?= e(t('price')) ?></th></tr>
<?php foreach ($treatments as $tr): ?><tr><td><?= e(substr($tr['created_at'],0,10)) ?></td><td><?= e($tr['sname'] ?: $tr['description']) ?></td>
<td><?= e($tr['tooth_number']) ?></td><td><?= money($tr['price']) ?></td></tr><?php endforeach; ?></table>
<form method="post" style="margin-top:14px"><?= csrf_field() ?><input type="hidden" name="action" value="treatment">
<label><?= e(t('service')) ?></label><select name="service_id"><option value="">—</option>
<?php foreach ($services as $s): ?><option value="<?= $s['id'] ?>"><?= e($s['name']) ?> — <?= money($s['price']) ?></option><?php endforeach; ?></select>
<label><?= e(t('doctor')) ?></label><select name="doctor_id"><option value="">—</option>
<?php foreach ($doctors as $d): ?><option value="<?= $d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?></select>
<label><?= e(t('tooth')) ?></label><input name="tooth_number" type="number" min="1" max="32">
<label><?= e(t('price')) ?></label><input name="price" type="number" step="any" placeholder="auto">
<label><?= e(t('description')) ?></label><input name="description">
<button class="btn"><?= e(t('add_treatment')) ?></button></form></div>

<div class="card"><h3>💰 <?= e(t('payments')) ?></h3>
<?php if (!$payments): ?><?= empty_state('💰') ?><?php endif; ?>
<table><tr><th><?= e(t('date')) ?></th><th><?= e(t('amount')) ?></th><th><?= e(t('method')) ?></th><th></th></tr>
<?php foreach ($payments as $pay): ?><tr><td><?= e(substr($pay['created_at'],0,10)) ?></td><td><?= money($pay['amount']) ?></td>
<td><?= e(t($pay['method'])) ?></td><td><a class="btn ghost sm" href="receipt-print.php?id=<?= $pay['id'] ?>" target="_blank">🧾 <?= e(t('receipt')) ?></a></td></tr><?php endforeach; ?></table>
<form method="post" style="margin-top:14px"><?= csrf_field() ?><input type="hidden" name="action" value="payment">
<label><?= e(t('amount')) ?></label><input name="amount" type="number" step="any" required>
<label><?= e(t('method')) ?></label><select name="method">
<option value="cash"><?= e(t('cash')) ?></option><option value="card"><?= e(t('card')) ?></option><option value="transfer"><?= e(t('transfer')) ?></option></select>
<label><?= e(t('notes')) ?></label><input name="notes">
<button class="btn"><?= e(t('record_payment')) ?> 💰</button></form></div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
