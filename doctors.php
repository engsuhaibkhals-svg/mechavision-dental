<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'create')
        q("INSERT INTO doctors (name, specialty, phone, email, working_hours) VALUES (?,?,?,?,?)",
          [$_POST['name'], $_POST['specialty'] ?? '', $_POST['phone'] ?? '', $_POST['email'] ?? '', $_POST['working_hours'] ?? '']);
    if (($_POST['action'] ?? '') === 'delete') q("DELETE FROM doctors WHERE id=?", [(int)$_POST['id']]);
    if (($_POST['action'] ?? '') === 'toggle') q("UPDATE doctors SET active=1-active WHERE id=?", [(int)$_POST['id']]);
    log_activity('doctors_changed'); flash(t('saved')); redirect('doctors.php');
}
$rows = all_rows("SELECT * FROM doctors ORDER BY name");
$pageTitle = t('doctors'); require __DIR__ . '/includes/header.php';
?>
<div class="grid two">
<?php foreach ($rows as $d): ?><div class="card hoverable"><div class="row-flex"><span class="avatar" style="background:<?= doctor_color($d['id']) ?>"><?= e(avatar_initials($d['name'])) ?></span><h3 style="margin:0"><?= e($d['name']) ?></h3></div>
<p class="muted"><?= e($d['specialty']) ?> · 📞 <?= e($d['phone']) ?><br>🕐 <?= e($d['working_hours']) ?></p>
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
</div><button class="btn"><?= e(t('add')) ?></button></form></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
