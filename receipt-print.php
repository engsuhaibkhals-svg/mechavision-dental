<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/telegram.php';
require_login(); $cid = clinic_id();
$pay = one("SELECT pay.*, p.name pname, p.phone FROM payments pay JOIN patients p ON p.id=pay.patient_id WHERE pay.id=? AND pay.clinic_id=?", [(int)($_GET['id'] ?? 0), $cid]);
if (!$pay) { http_response_code(404); exit('Receipt not found'); }
if (isset($_GET['telegram'])) {
    telegram_notify("🧾 <b>Receipt #{$pay['id']}</b>\nPatient: {$pay['pname']}\nAmount: " . money($pay['amount']) . "\nDate: {$pay['created_at']}", null, null, 'receipt');
    flash(t('saved')); redirect('receipt-print.php?id=' . $pay['id']);
}
?>
<!DOCTYPE html><html lang="<?= lang() ?>" dir="<?= dir_attr() ?>"><head><meta charset="UTF-8">
<title><?= e(t('receipt')) ?> #<?= $pay['id'] ?></title><link rel="stylesheet" href="assets/css/style.css"></head><body>
<div class="receipt">
<div style="text-align:center"><div class="eye"></div>
<h2>Mecha<span style="color:var(--red)">vision</span> Dental</h2>
<p class="muted"><?= e(setting('clinic_name','Mechavision Dental')) ?> · <?= e(setting('clinic_phone','')) ?></p></div>
<hr>
<table>
<tr><td><?= e(t('receipt')) ?> #</td><td><b><?= $pay['id'] ?></b></td></tr>
<tr><td><?= e(t('patient')) ?></td><td><b><?= e($pay['pname']) ?></b> (<?= e($pay['phone']) ?>)</td></tr>
<tr><td><?= e(t('date')) ?></td><td><?= e($pay['created_at']) ?></td></tr>
<tr><td><?= e(t('method')) ?></td><td><?= e(t($pay['method'])) ?></td></tr>
<tr><td><?= e(t('notes')) ?></td><td><?= e($pay['notes']) ?></td></tr>
</table>
<div class="amount-big"><?= money($pay['amount']) ?></div>
<p class="muted" style="text-align:center">Mechavision Dental · <?= e(t('tagline')) ?></p>
<div style="display:flex;gap:8px;margin-top:18px">
<button class="btn" onclick="window.print()">🖨️ <?= e(t('print')) ?></button>
<a class="btn ghost" href="?id=<?= $pay['id'] ?>&telegram=1">✈️ Telegram</a>
</div></div></body></html>
