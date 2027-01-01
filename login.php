<?php
require_once __DIR__ . '/includes/functions.php';
if (current_user()) redirect('dashboard.php');
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = trim($_POST['username'] ?? '');
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $recent = one("SELECT COUNT(*) c FROM login_attempts WHERE username=? AND success=0 AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)", [$username]);
    if ((int)($recent['c'] ?? 0) >= 5) {
        $error = t('too_many');
    } else {
        $u = one("SELECT * FROM users WHERE username=? AND active=1", [$username]);
        $ok = $u && password_verify($_POST['password'] ?? '', $u['password_hash']);
        // Suspended/archived clinic blocks its users at login (superadmin exempt).
        if ($ok && ($u['role'] ?? '') !== 'superadmin') {
            try {
                $cl = one("SELECT status FROM clinics WHERE id=?", [(int)($u['clinic_id'] ?? 1)]);
                if ($cl && in_array($cl['status'] ?? 'active', ['suspended','archived'], true)) {
                    q("INSERT INTO login_attempts (username, ip, success) VALUES (?,?,0)", [$username, $ip]);
                    $error = t('clinic_suspended_msg');
                    $ok = false; $u = null;
                }
            } catch (Throwable $e) {}
        }
        if ($u) q("INSERT INTO login_attempts (username, ip, success) VALUES (?,?,?)", [$username, $ip, $ok ? 1 : 0]);
        if ($ok) {
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)$u['id'];
            try { q("UPDATE users SET last_login=NOW(), login_count=login_count+1 WHERE id=?", [(int)$u['id']]); }
            catch (Throwable $e) {}
            log_activity('login', $username);
            redirect(!empty($u['must_change_password']) ? 'change-password.php'
                : (($u['role'] ?? '') === 'superadmin' ? 'super.php' : 'dashboard.php'));
        }
        if ($error === '') $error = t('invalid_login');
    }
}
?>
<!DOCTYPE html><html lang="<?= lang() ?>" dir="<?= dir_attr() ?>"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e(t('login')) ?> · Mechavision Dental</title>
<link rel="stylesheet" href="assets/css/style.css"></head><body>
<div class="login-wrap"><div class="card login-card">
  <div class="eye"></div>
  <div class="logo">Mecha<span>vision</span> Dental</div>
  <p class="muted"><?= e(t('tagline')) ?></p>
  <span class="langs"><?php foreach (['ku'=>'کوردی','ar'=>'عربي','en'=>'EN'] as $c=>$n): ?>
    <a href="?lang=<?= $c ?>" class="<?= lang()===$c?'on':'' ?>"><?= $n ?></a><?php endforeach; ?></span>
  <button class="btn ghost sm" data-theme-toggle style="margin-inline-start:8px">🌙</button>
  <?php if ($error): ?><div class="flash err" style="margin-top:16px"><?= e($error) ?></div><?php endif; ?>
  <form method="post" style="text-align:start;margin-top:18px">
    <?= csrf_field() ?>
    <label><?= e(t('username')) ?></label>
    <input name="username" required autocomplete="username" autofocus>
    <label><?= e(t('password')) ?></label>
    <input name="password" type="password" required autocomplete="current-password">
    <button class="btn" style="width:100%;justify-content:center;padding:14px"><?= e(t('login')) ?> 🦷</button>
  </form>
</div></div>
<script src="assets/js/app.js"></script></body></html>
