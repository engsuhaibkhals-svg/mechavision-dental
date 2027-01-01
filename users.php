<?php
require_once __DIR__ . '/includes/functions.php';
require_role(['owner']); $cid = clinic_id();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'create') {
        $assignClinic = (int)($_POST['clinic_id'] ?? $cid);
        if (!one("SELECT id FROM clinics WHERE id=?", [$assignClinic])) $assignClinic = $cid;
        $role = in_array($_POST['role'] ?? '', ['owner','doctor','secretary'], true) ? $_POST['role'] : 'secretary';
        q("INSERT INTO users (clinic_id, username, password_hash, full_name, role, must_change_password) VALUES (?,?,?,?,?,1)",
          [$assignClinic, trim($_POST['username']), password_hash($_POST['password'], PASSWORD_BCRYPT), $_POST['full_name'], $role]);
    }
    if (($_POST['action'] ?? '') === 'toggle') q("UPDATE users SET active=1-active WHERE id=? AND role NOT IN ('owner','superadmin')", [(int)$_POST['id']]);
    if (($_POST['action'] ?? '') === 'delete') q("DELETE FROM users WHERE id=? AND role NOT IN ('owner','superadmin')", [(int)$_POST['id']]);
    log_activity('users_changed'); flash(t('saved')); redirect('users.php');
}
$rows = all_rows("SELECT u.id, u.username, u.full_name, u.role, u.active, u.created_at, c.name clinic_name
                    FROM users u LEFT JOIN clinics c ON c.id=u.clinic_id ORDER BY u.id");
$pageTitle = t('users'); require __DIR__ . '/includes/header.php';
?>
<div class="card"><table>
<tr><th><?= e(t('username')) ?></th><th><?= e(t('name')) ?></th><th><?= e(t('role')) ?></th><th><?= e(t('clinic')) ?></th><th><?= e(t('status')) ?></th><th></th></tr>
<?php foreach ($rows as $u): ?><tr><td><span class="row-flex"><span class="avatar"><?= e(avatar_initials($u['full_name'])) ?></span><?= e($u['username']) ?></span></td><td><?= e($u['full_name']) ?></td>
<td><span class="pill <?= $u['role']==='owner'?'pending':'approved' ?>"><?= e(t($u['role'])) ?></span></td><td>🏥 <?= e($u['clinic_name']) ?></td>
<td><span class="pill <?= $u['active']?'approved':'rejected' ?>"><?= e(t($u['active']?'active':'inactive')) ?></span></td>
<td><?php if (!in_array($u['role'], ['owner','superadmin'], true)): ?>
<form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $u['id'] ?>"><button class="btn ghost sm">⏻</button></form>
<form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $u['id'] ?>"><button class="btn red sm" data-confirm="<?= e(t('confirm_delete')) ?>"><?= e(t('delete')) ?></button></form>
<?php endif; ?></td></tr><?php endforeach; ?></table></div>
<div class="card" style="margin-top:18px"><h3><?= e(t('add')) ?> — <?= e(t('users')) ?></h3>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create">
<div class="grid two">
<div><label><?= e(t('username')) ?></label><input name="username" required></div>
<div><label><?= e(t('name')) ?></label><input name="full_name" required></div>
<div><label><?= e(t('password')) ?></label><input name="password" type="password" required minlength="8"></div>
<div><label><?= e(t('role')) ?></label><select name="role">
<option value="doctor"><?= e(t('doctor')) ?></option><option value="secretary"><?= e(t('secretary')) ?></option><option value="owner"><?= e(t('owner')) ?></option></select></div>
<div><label><?= e(t('clinic')) ?></label><select name="clinic_id">
<?php foreach (all_clinics() as $cl): ?><option value="<?= $cl['id'] ?>" <?= $cid===(int)$cl['id']?'selected':'' ?>><?= e($cl['name']) ?></option><?php endforeach; ?></select></div>
</div><button class="btn"><?= e(t('add')) ?></button></form></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
