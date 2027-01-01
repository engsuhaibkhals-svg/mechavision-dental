<?php
require_once __DIR__ . '/includes/functions.php';
require_login(); $cid = clinic_id();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'create')
        q("INSERT INTO doctors (clinic_id, name, specialty, phone, email, working_hours, commission_percent) VALUES (?,?,?,?,?,?,?)",
          [$cid, $_POST['name'], $_POST['specialty'] ?? '', $_POST['phone'] ?? '', $_POST['email'] ?? '', $_POST['working_hours'] ?? '', (float)($_POST['commission_percent'] ?? 0)]);
    if (($_POST['action'] ?? '') === 'delete') q("DELETE FROM doctors WHERE id=? AND clinic_id=?", [(int)$_POST['id'], $cid]);
    if (($_POST['action'] ?? '') === 'toggle') q("UPDATE doctors SET active=1-active WHERE id=? AND clinic_id=?", [(int)$_POST['id'], $cid]);
    if (($_POST['action'] ?? '') === 'commission')
        q("UPDATE doctors SET commission_percent=? WHERE id=? AND clinic_id=?", [(float)$_POST['commission_percent'], (int)$_POST['id'], $cid]);
    log_activity('doctors_changed'); flash(t('saved')); redirect('doctors.php');
}
$rows = all_rows("SELECT * FROM doctors WHERE clinic_id=? ORDER BY name", [$cid]);
$pageTitle = t('doctors'); require __DIR__ . '/includes/header.php';
?>
<div class="grid two">
<?php foreach ($rows as $d): ?><div class="card hoverable"><div class="row-flex"><span class="avatar" style="background:<?= doctor_color($d['id']) ?>"><?= e(avatar_initials($d['name'])) ?></span><h3 style="margin:0"><?= e($d['name']) ?></h3></div>
<p class="muted"><?= e($d['specialty']) ?> · 📞 <?= e($d['phone']) ?><br>🕐 <?= e($d['working_hours']) ?><br>
💸 <?= e(t('commission')) ?>: <b><?= e(rtrim(rtrim(number_format((float)($d['commission_percent'] ?? 0),2),'0'),'.')) ?>%</b></p>
<form method="post" style="display:flex;gap:6px;margin-bottom:10px"><?= csrf_field() ?>
<input type="hidden" name="action" value="commission"><input type="hidden" name="id" value="<?= $d['id'] ?>">
<input name="commission_percent" type="number" step="any" min="0" max="100" value="<?= e($d['commission_percent'] ?? 0) ?>" style="width:100px;margin:0">
<button class="btn ghost sm"><?= e(t('save')) ?> <?= e(t('commission')) ?></button></form>
<span class="pill <?= $d['active']?'approved':'rejected' ?>"><?= e(t($d['active']?'active':'inactive')) ?></span>
<form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $d['id'] ?>">
<button class="btn ghost sm"><?= e(t($d['active']?'inactive':'active')) ?></button></form>
<form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $d['id'] ?>">
<button class="btn red sm" data-confirm="<?= e(t('confirm_delete')) ?>"><?= e(t('delete')) ?></button></form></div><?php endforeach; ?>
</div>
<?php if (!$rows): ?><div class="card"><?= empty_state('🦷') ?></div><?php endif; ?>
<div class="card" style="margin-top:18px"><h3><?= e(t('add')) ?> — <?= e(t('doctor')) ?></h3>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create">
<div class="grid two">
<div><label><?= e(t('name')) ?></label><input name="name" required></div>
<div><label><?= e(t('specialty')) ?></label><input name="specialty"></div>
<div><label><?= e(t('phone')) ?></label><input name="phone"></div>
<div><label><?= e(t('email')) ?></label><input name="email" type="email"></div>
<div><label><?= e(t('working_hours')) ?></label><input name="working_hours" placeholder="09:00–17:00"></div>
<div><label><?= e(t('commission')) ?></label><input name="commission_percent" type="number" step="any" min="0" max="100" value="0"></div>
</div><button class="btn"><?= e(t('add')) ?></button></form></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
