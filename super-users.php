<?php
require_once __DIR__ . '/includes/super.php';
$user = require_super();

function platform_users(string $search = ''): array {
    $sql = "SELECT u.*, c.name clinic_name, c.status clinic_status
            FROM users u LEFT JOIN clinics c ON c.id=u.clinic_id";
    $p = [];
    if ($search !== '') {
        $sql .= " WHERE u.username LIKE ? OR u.full_name LIKE ? OR c.name LIKE ?";
        $p = ["%$search%", "%$search%", "%$search%"];
    }
    return all_rows($sql . " ORDER BY u.login_count DESC, u.id", $p);
}

if (isset($_GET['export'])) {
    $rows = [];
    foreach (platform_users() as $u) {
        $rows[] = [$u['id'], $u['username'], $u['full_name'], $u['role'], $u['clinic_name'],
            $u['active'] ? 'active' : 'suspended', $u['last_login'], $u['login_count'], $u['created_at']];
    }
    csv_download('users-' . date('Ymd') . '.csv',
        ['ID','Username','Name','Role','Clinic','Status','Last login','Login count','Created'], $rows);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $target = $id ? one("SELECT * FROM users WHERE id=?", [$id]) : null;
    if ($action === 'toggle' && $target && $target['role'] !== 'superadmin') {
        q("UPDATE users SET active=1-active WHERE id=?", [$id]);
        log_activity('super_user_toggled', "#$id {$target['username']}"); flash(t('saved'));
    }
    if ($action === 'reset' && $target && $target['role'] !== 'superadmin') {
        $temp = temp_password();
        q("UPDATE users SET password_hash=?, must_change_password=1 WHERE id=?",
          [password_hash($temp, PASSWORD_BCRYPT), $id]);
        show_temp_cred($target['username'], $temp);
        log_activity('super_user_password_reset', "#$id {$target['username']}"); flash(t('saved'));
    }
    if ($action === 'role' && $target && $target['role'] !== 'superadmin'
        && in_array($_POST['role'] ?? '', ['owner','doctor','secretary'], true)) {
        q("UPDATE users SET role=? WHERE id=?", [$_POST['role'], $id]);
        log_activity('super_user_role', "#$id {$target['username']} -> {$_POST['role']}"); flash(t('saved'));
    }
    redirect('super-users.php');
}

$search = trim($_GET['q'] ?? '');
$rows = platform_users($search);
$pageTitle = '👑 ' . t('all_users'); require __DIR__ . '/includes/header.php';
?>
<?= super_nav_html('super-users.php') ?>
<?= temp_cred_card() ?>
<div class="card" style="margin-bottom:18px">
<form method="get" class="filters">
  <input name="q" value="<?= e($search) ?>" placeholder="🔍 <?= e(t('search')) ?>" style="max-width:280px">
  <button class="btn sm"><?= e(t('filter')) ?></button>
  <a class="btn ghost sm" href="?export=csv">⬇️ <?= e(t('export_csv')) ?></a>
</form></div>
<div class="card"><h3>👥 <?= e(t('all_users')) ?> (<?= count($rows) ?>)</h3>
<table>
<tr><th><?= e(t('username')) ?></th><th><?= e(t('name')) ?></th><th><?= e(t('role')) ?></th>
<th><?= e(t('clinic')) ?></th><th><?= e(t('status')) ?></th><th><?= e(t('last_login')) ?></th>
<th><?= e(t('login_count')) ?></th><th><?= e(t('actions')) ?></th></tr>
<?php foreach ($rows as $u): ?><tr>
<td><span class="row-flex"><span class="avatar <?= $u['role'] === 'superadmin' ? 'red' : '' ?>"><?= e(avatar_initials($u['full_name'])) ?></span><?= e($u['username']) ?></span></td>
<td><?= e($u['full_name']) ?></td>
<td><span class="pill <?= $u['role'] === 'superadmin' ? 'gold' : ($u['role'] === 'owner' ? 'pending' : 'approved') ?>">
  <?= $u['role'] === 'superadmin' ? '👑 ' : '' ?><?= e(t($u['role'])) ?></span></td>
<td>🏥 <?= e($u['clinic_name']) ?>
  <?php if (($u['clinic_status'] ?? 'active') !== 'active'): ?>
  <span class="pill rejected"><?= e(t($u['clinic_status'])) ?></span><?php endif; ?></td>
<td><span class="pill <?= $u['active'] ? 'approved' : 'rejected' ?>"><?= e(t($u['active'] ? 'active' : 'suspended')) ?></span></td>
<td><?= e($u['last_login'] ?: t('never')) ?></td>
<td><b><?= (int)$u['login_count'] ?></b></td>
<td><?php if ($u['role'] !== 'superadmin'): ?>
  <form method="post" style="display:inline"><?= csrf_field() ?>
    <input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $u['id'] ?>">
    <button class="btn ghost sm" title="<?= e(t($u['active'] ? 'suspend' : 'activate')) ?>">⏻</button></form>
  <form method="post" style="display:inline"><?= csrf_field() ?>
    <input type="hidden" name="action" value="reset"><input type="hidden" name="id" value="<?= $u['id'] ?>">
    <button class="btn ghost sm" data-confirm="<?= e(t('reset_password')) ?>?">🔑 <?= e(t('reset_password')) ?></button></form>
  <form method="post" style="display:inline"><?= csrf_field() ?>
    <input type="hidden" name="action" value="role"><input type="hidden" name="id" value="<?= $u['id'] ?>">
    <select name="role" onchange="this.form.submit()" style="width:auto;margin:0;padding:6px">
      <?php foreach (['owner','doctor','secretary'] as $r): ?>
      <option value="<?= $r ?>" <?= $u['role'] === $r ? 'selected' : '' ?>><?= e(t($r)) ?></option>
      <?php endforeach; ?></select></form>
<?php endif; ?></td></tr><?php endforeach; ?>
</table><?php if (!$rows): ?><?= empty_state('👥') ?><?php endif; ?></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
