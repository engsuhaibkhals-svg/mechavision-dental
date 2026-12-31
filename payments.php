<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
$rows = all_rows("SELECT pay.*, p.name pname FROM payments pay JOIN patients p ON p.id=pay.patient_id ORDER BY pay.created_at DESC LIMIT 200");
$debts = all_rows("SELECT p.id, p.name, COALESCE((SELECT SUM(price) FROM treatments WHERE patient_id=p.id),0) - COALESCE((SELECT SUM(amount) FROM payments WHERE patient_id=p.id),0) balance FROM patients p HAVING balance > 0 ORDER BY balance DESC");
$pageTitle = t('payments'); require __DIR__ . '/includes/header.php';
?>
<div class="grid two">
<div class="card"><h3><?= e(t('payments')) ?></h3><table>
<tr><th><?= e(t('date')) ?></th><th><?= e(t('patient')) ?></th><th><?= e(t('amount')) ?></th><th></th></tr>
<?php foreach ($rows as $r): ?><tr><td><?= e(substr($r['created_at'],0,16)) ?></td><td><?= e($r['pname']) ?></td>
<td><?= money($r['amount']) ?></td><td><a class="btn ghost sm" target="_blank" href="receipt-print.php?id=<?= $r['id'] ?>">🧾</a></td></tr><?php endforeach; ?>
</table></div>
<div class="card"><h3><?= e(t('debts')) ?></h3><table>
<tr><th><?= e(t('patient')) ?></th><th><?= e(t('remaining')) ?></th></tr>
<?php foreach ($debts as $d): ?><tr><td><a href="patient.php?id=<?= $d['id'] ?>"><?= e($d['name']) ?></a></td><td><?= money($d['balance']) ?></td></tr><?php endforeach; ?>
</table><?php if (!$debts): ?><p class="muted"><?= e(t('no_data')) ?></p><?php endif; ?></div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
