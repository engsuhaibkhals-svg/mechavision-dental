<?php
require_once __DIR__ . '/includes/functions.php';
$user = current_user(); if (!$user) redirect('login.php');
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!password_verify($_POST['current'] ?? '', $user['password_hash'])) $error = t('invalid_login');
    elseif (strlen($_POST['new'] ?? '') < 8) $error = 'Password must be at least 8 characters';
    else {
        q("UPDATE users SET password_hash=?, must_change_password=0 WHERE id=?",
          [password_hash($_POST['new'], PASSWORD_BCRYPT), $user['id']]);
        log_activity('password_changed');
        flash(t('saved')); redirect('dashboard.php');
    }
}
$pageTitle = t('change_password');
require __DIR__ . '/includes/header.php';
?>
<?php if (!empty($user['must_change_password'])): ?><div class="flash err"><?= e(t('must_change')) ?></div><?php endif; ?>
<?php if ($error): ?><div class="flash err"><?= e($error) ?></div><?php endif; ?>
<div class="card" style="max-width:480px"><form method="post"><?= csrf_field() ?>
<label><?= e(t('current_password')) ?></label><input type="password" name="current" required>
<label><?= e(t('new_password')) ?></label><input type="password" name="new" required minlength="8">
<button class="btn"><?= e(t('save')) ?></button></form></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
