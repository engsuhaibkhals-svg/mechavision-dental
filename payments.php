<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/telegram.php';
require_login(); $cid = clinic_id();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $pid = (int)$_POST['patient_id'];
    q("INSERT INTO payments (clinic_id, patient_id, amount, method, notes) VALUES (?,?,?,?,?)",
      [$cid, $pid, (float)$_POST['amount'], $_POST['method'] ?? 'cash', $_POST['notes'] ?? '']);
    $payId = (int)db()->lastInsertId();
    $p = one("SELECT name FROM patients WHERE id=? AND clinic_id=?", [$pid, $cid]); if (!$p) redirect('payments.php');
    log_activity('payment_recorded', "{$p['name']} " . money($_POST['amount']));
    telegram_notify("💰 <b>Payment received</b>\nPatient: {$p['name']}\nAmount: " . money($_POST['amount']) . "\nReceipt: #$payId", null, null, 'payment');
    flash(t('saved')); redirect('payments.php');
}
$rows = all_rows("SELECT pay.*, p.name pname FROM payments pay JOIN patients p ON p.id=pay.patient_id WHERE pay.clinic_id=? ORDER BY pay.created_at DESC LIMIT 200", [$cid]);
$debts = all_rows("SELECT p.id, p.name, COALESCE((SELECT SUM(price) FROM treatments WHERE patient_id=p.id),0) - COALESCE((SELECT SUM(amount) FROM payments WHERE patient_id=p.id),0) balance FROM patients p WHERE p.clinic_id=? HAVING balance > 0 ORDER BY balance DESC", [$cid]);
$patients = all_rows("SELECT id,name FROM patients WHERE clinic_id=? ORDER BY name", [$cid]);
$totalDebt = array_sum(array_column($debts, 'balance'));
$todayRev = money(one("SELECT COALESCE(SUM(amount),0) s FROM payments WHERE DATE(created_at)=CURDATE() AND clinic_id=?", [$cid])['s']);
$pageTitle = t('payments'); require __DIR__ . '/includes/header.php';
?>
<div class="grid stats" style="margin-bottom:18px">
<div class="card stat"><div class="icon">💰</div><div class="num"><?= e($todayRev) ?></div><div class="lbl"><?= e(t('revenue_today')) ?></div></div>
<div class="card stat"><div class="icon">🧾</div><div class="num"><?= money($totalDebt) ?></div><div class="lbl"><?= e(t('total_debts')) ?></div></div>
<div class="card stat"><div class="icon">🧑</div><div class="num"><?= count($debts) ?></div><div class="lbl"><?= e(t('patients_with_debt')) ?></div></div>
</div>
<button class="btn no-print" data-open-modal="payModal" style="margin-bottom:16px">➕ <?= e(t('new_payment')) ?></button>
<div class="modal-back" id="payModal"><div class="card modal">
<h3>💰 <?= e(t('new_payment')) ?></h3>
<form method="post"><?= csrf_field() ?>
<label><?= e(t('patient')) ?></label><select name="patient_id" required><option value=""><?= e(t('select_patient')) ?></option>
<?php foreach ($patients as $p): ?><option value="<?= $p['id'] ?>"><?= e($p['name']) ?></option><?php endforeach; ?></select>
<label><?= e(t('amount')) ?></label><input name="amount" type="number" step="any" required>
<label><?= e(t('method')) ?></label><select name="method">
<option value="cash"><?= e(t('cash')) ?></option><option value="card"><?= e(t('card')) ?></option><option value="transfer"><?= e(t('transfer')) ?></option></select>
<label><?= e(t('notes')) ?></label><input name="notes">
<div style="display:flex;gap:8px"><button class="btn"><?= e(t('record_payment')) ?></button>
<button type="button" class="btn ghost" data-close-modal><?= e(t('cancel')) ?></button></div></form></div></div>
<div class="grid two">
<div class="card"><h3>💰 <?= e(t('payments')) ?></h3>
<?php if (!$rows): ?><?= empty_state('💰') ?><?php endif; ?>
<table><tr><th><?= e(t('date')) ?></th><th><?= e(t('patient')) ?></th><th><?= e(t('amount')) ?></th><th><?= e(t('method')) ?></th><th></th></tr>
<?php foreach ($rows as $r): ?><tr><td><?= e(substr($r['created_at'],0,16)) ?></td>
<td><span class="row-flex"><span class="avatar"><?= e(avatar_initials($r['pname'])) ?></span><?= e($r['pname']) ?></span></td>
<td><b><?= money($r['amount']) ?></b></td><td><?= e(t($r['method'])) ?></td>
<td><a class="btn ghost sm" target="_blank" href="receipt-print.php?id=<?= $r['id'] ?>">🧾 <?= e(t('receipt')) ?></a></td></tr><?php endforeach; ?>
</table></div>
<div class="card"><h3>🧾 <?= e(t('debts')) ?></h3>
<?php if (!$debts): ?><?= empty_state('🎉') ?><?php endif; ?>
<table><tr><th><?= e(t('patient')) ?></th><th><?= e(t('remaining')) ?></th></tr>
<?php foreach ($debts as $d): ?><tr><td><a href="patient.php?id=<?= $d['id'] ?>"><span class="row-flex"><span class="avatar red"><?= e(avatar_initials($d['name'])) ?></span><?= e($d['name']) ?></span></a></td>
<td><span class="pill debt"><?= money($d['balance']) ?></span></td></tr><?php endforeach; ?>
</table></div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
