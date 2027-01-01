<?php
require_once __DIR__ . '/includes/functions.php';
require_role(['owner']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'create') {
        q("INSERT INTO clinics (name, phone, address) VALUES (?,?,?)",
          [trim($_POST['name']), trim($_POST['phone'] ?? ''), trim($_POST['address'] ?? '')]);
        $newId = (int)db()->lastInsertId();
        log_activity('clinic_created', "#$newId {$_POST['name']}"); flash(t('saved'));
    }
    if (($_POST['action'] ?? '') === 'switch') {
        $target = (int)$_POST['clinic_id'];
        if (one("SELECT id FROM clinics WHERE id=? AND active=1", [$target])
            || (current_user()['role'] ?? '') === 'superadmin') {
            $_SESSION['active_clinic'] = $target;
            log_activity('clinic_switched', "#$target"); flash(t('saved'));
        }
    }
    if (($_POST['action'] ?? '') === 'toggle') {
        q("UPDATE clinics SET active=1-active WHERE id=? AND id<>1", [(int)$_POST['id']]);
        flash(t('saved'));
    }
    redirect('clinics.php');
}
$rows = all_rows("SELECT c.*,
  (SELECT COUNT(*) FROM patients WHERE clinic_id=c.id) patients,
  (SELECT COUNT(*) FROM doctors WHERE clinic_id=c.id) doctors,
  (SELECT COUNT(*) FROM appointments WHERE clinic_id=c.id) appts,
  (SELECT COUNT(*) FROM users WHERE clinic_id=c.id) users
  FROM clinics c ORDER BY c.id");
$current = clinic_id();
$pageTitle = t('clinics'); require __DIR__ . '/includes/header.php';
?>
<div class="grid two">
<?php foreach ($rows as $c): ?>
<div class="card hoverable">
  <div class="row-flex"><span class="avatar <?= (int)$c['id']===$current?'red':'' ?>">🏥</span>
  <h3 style="margin:0"><?= e($c['name']) ?></h3>
  <?php if ((int)$c['id'] === $current): ?><span class="pill approved" style="margin-inline-start:auto">✅ <?= e(t('active_clinic')) ?></span><?php endif; ?></div>
  <p class="muted">📞 <?= e($c['phone']) ?> · <?= e($c['address']) ?><br>
  🧑 <?= (int)$c['patients'] ?> <?= e(t('patients')) ?> · 🦷 <?= (int)$c['doctors'] ?> <?= e(t('doctors')) ?> ·
  📅 <?= (int)$c['appts'] ?> <?= e(t('appointments')) ?> · 👥 <?= (int)$c['users'] ?> <?= e(t('users')) ?></p>
  <span class="pill <?= $c['active']?'approved':'rejected' ?>"><?= e(t($c['active']?'active':'inactive')) ?></span>
  <?php if ((int)$c['id'] !== $current && $c['active']): ?>
  <form method="post" style="display:inline"><?= csrf_field() ?>
    <input type="hidden" name="action" value="switch"><input type="hidden" name="clinic_id" value="<?= $c['id'] ?>">
    <button class="btn sm">🔀 <?= e(t('switch_clinic')) ?></button></form><?php endif; ?>
  <?php if ((int)$c['id'] !== 1): ?>
  <form method="post" style="display:inline"><?= csrf_field() ?>
    <input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $c['id'] ?>">
    <button class="btn ghost sm"><?= e(t($c['active']?'inactive':'active')) ?></button></form><?php endif; ?>
  <p class="muted" style="margin-top:10px">🌐 <?= e(t('booking_page')) ?>:
  <code>book.php?clinic=<?= $c['id'] ?></code></p>
</div>
<?php endforeach; ?>
</div>
<div class="card" style="margin-top:18px"><h3>🏥 <?= e(t('add_clinic')) ?></h3>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create">
<div class="grid two">
<div><label><?= e(t('clinic_name')) ?></label><input name="name" required></div>
<div><label><?= e(t('phone')) ?></label><input name="phone"></div>
<div><label><?= e(t('address')) ?></label><input name="address"></div>
</div><button class="btn"><?= e(t('add_clinic')) ?></button></form></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
