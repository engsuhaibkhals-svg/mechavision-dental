<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/telegram.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'create') {
        q("INSERT INTO patients (name, phone, email, age, gender, address, allergies, medical_notes) VALUES (?,?,?,?,?,?,?,?)",
          [$_POST['name'], $_POST['phone'] ?? '', $_POST['email'] ?? '', (int)($_POST['age'] ?? 0) ?: null,
           $_POST['gender'] ?? '', $_POST['address'] ?? '', $_POST['allergies'] ?? '', $_POST['medical_notes'] ?? '']);
        log_activity('patient_created', $_POST['name']);
        telegram_notify("🧑 <b>New patient</b>\n{$_POST['name']}\n📞 " . ($_POST['phone'] ?? ''));
        flash(t('saved'));
    }
    if (($_POST['action'] ?? '') === 'delete') {
        q("DELETE FROM patients WHERE id=?", [(int)$_POST['id']]);
        log_activity('patient_deleted', '#' . (int)$_POST['id']); flash(t('deleted'));
    }
    redirect('patients.php');
}
$search = trim($_GET['q'] ?? '');
$rows = $search
  ? all_rows("SELECT * FROM patients WHERE name LIKE ? OR phone LIKE ? ORDER BY name", ["%$search%","%$search%"])
  : all_rows("SELECT * FROM patients ORDER BY name");
$pageTitle = t('patients'); require __DIR__ . '/includes/header.php';
?>
<form method="get" style="display:flex;gap:8px;margin-bottom:16px">
<input name="q" value="<?= e($search) ?>" placeholder="<?= e(t('search')) ?>…" style="margin:0">
<button class="btn"><?= e(t('search')) ?></button></form>
<div class="card"><table>
<tr><th><?= e(t('name')) ?></th><th><?= e(t('phone')) ?></th><th><?= e(t('age')) ?></th><th></th></tr>
<?php foreach ($rows as $p): ?><tr>
<td><a href="patient.php?id=<?= $p['id'] ?>"><b><?= e($p['name']) ?></b></a></td>
<td><?= e($p['phone']) ?></td><td><?= e($p['age']) ?></td>
<td style="white-space:nowrap"><a class="btn ghost sm" href="patient.php?id=<?= $p['id'] ?>"><?= e(t('patient_file')) ?></a>
<form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $p['id'] ?>">
<button class="btn red sm" data-confirm="<?= e(t('confirm_delete')) ?>"><?= e(t('delete')) ?></button></form></td></tr><?php endforeach; ?>
</table><?php if (!$rows): ?><p class="muted"><?= e(t('no_data')) ?></p><?php endif; ?></div>
<div class="card" style="margin-top:18px"><h3><?= e(t('new_patient')) ?></h3>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create">
<div class="grid two">
<div><label><?= e(t('name')) ?></label><input name="name" required></div>
<div><label><?= e(t('phone')) ?></label><input name="phone"></div>
<div><label><?= e(t('email')) ?></label><input name="email" type="email"></div>
<div><label><?= e(t('age')) ?></label><input name="age" type="number" min="0" max="120"></div>
<div><label><?= e(t('gender')) ?></label><select name="gender"><option value=""><?= '—' ?></option>
<option value="male"><?= e(t('male')) ?></option><option value="female"><?= e(t('female')) ?></option></select></div>
<div><label><?= e(t('address')) ?></label><input name="address"></div>
<div><label><?= e(t('allergies')) ?></label><input name="allergies"></div>
<div><label><?= e(t('medical_notes')) ?></label><input name="medical_notes"></div>
</div><button class="btn"><?= e(t('add')) ?> 🧑</button></form></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
