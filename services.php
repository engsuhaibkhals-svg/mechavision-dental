<?php
require_once __DIR__ . '/includes/functions.php';
require_login(); $cid = clinic_id();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'create')
        q("INSERT INTO services (clinic_id, name, description, price, duration_min) VALUES (?,?,?,?,?)",
          [$cid, $_POST['name'], $_POST['description'] ?? '', (float)$_POST['price'], (int)($_POST['duration_min'] ?? 30)]);
    if (($_POST['action'] ?? '') === 'delete') q("DELETE FROM services WHERE id=? AND clinic_id=?", [(int)$_POST['id'], $cid]);
    log_activity('services_changed'); flash(t('saved')); redirect('services.php');
}
$rows = all_rows("SELECT * FROM services WHERE clinic_id=? ORDER BY name", [$cid]);
$pageTitle = t('services'); require __DIR__ . '/includes/header.php';
?>
<div class="card"><table>
<tr><th><?= e(t('name')) ?></th><th><?= e(t('description')) ?></th><th><?= e(t('duration')) ?></th><th><?= e(t('price')) ?></th><th></th></tr>
<?php foreach ($rows as $s): ?><tr><td><b>✨ <?= e($s['name']) ?></b></td><td><?= e($s['description']) ?></td>
<td><?= e($s['duration_min']) ?></td><td><?= money($s['price']) ?></td>
<td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $s['id'] ?>">
<button class="btn red sm" data-confirm="<?= e(t('confirm_delete')) ?>"><?= e(t('delete')) ?></button></form></td></tr><?php endforeach; ?>
</table><?php if (!$rows): ?><?= empty_state('✨') ?><?php endif; ?></div>
<div class="card" style="margin-top:18px"><h3><?= e(t('add')) ?> — <?= e(t('service')) ?></h3>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create">
<div class="grid two">
<div><label><?= e(t('name')) ?></label><input name="name" required></div>
<div><label><?= e(t('price')) ?></label><input name="price" type="number" step="any" required></div>
<div><label><?= e(t('duration')) ?></label><input name="duration_min" type="number" value="30"></div>
<div><label><?= e(t('description')) ?></label><input name="description"></div>
</div><button class="btn"><?= e(t('add')) ?></button></form></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
