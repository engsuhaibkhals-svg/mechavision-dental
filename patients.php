<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/telegram.php';
require_login(); $cid = clinic_id();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'create') {
        q("INSERT INTO patients (clinic_id, name, phone, email, age, gender, address, allergies, medical_notes) VALUES (?,?,?,?,?,?,?,?,?)",
          [$cid, $_POST['name'], $_POST['phone'] ?? '', $_POST['email'] ?? '', (int)($_POST['age'] ?? 0) ?: null,
           $_POST['gender'] ?? '', $_POST['address'] ?? '', $_POST['allergies'] ?? '', $_POST['medical_notes'] ?? '']);
        log_activity('patient_created', $_POST['name']);
        telegram_notify("🧑 <b>New patient</b>\n{$_POST['name']}\n📞 " . ($_POST['phone'] ?? ''), null, null, 'patient');
        flash(t('saved'));
    }
    if (($_POST['action'] ?? '') === 'delete') {
        q("DELETE FROM patients WHERE id=? AND clinic_id=?", [(int)$_POST['id'], $cid]);
        log_activity('patient_deleted', '#' . (int)$_POST['id']); flash(t('deleted'));
    }
    redirect('patients.php');
}
$search = trim($_GET['q'] ?? '');
$onlyDebt = isset($_GET['debt']);
$rows = $search
  ? all_rows("SELECT * FROM patients WHERE clinic_id=? AND (name LIKE ? OR phone LIKE ?) ORDER BY name", [$cid,"%$search%","%$search%"])
  : all_rows("SELECT * FROM patients WHERE clinic_id=? ORDER BY name", [$cid]);
foreach ($rows as &$r) $r['balance'] = patient_balance((int)$r['id']);
unset($r);
if ($onlyDebt) $rows = array_values(array_filter($rows, fn($r)=>$r['balance'] > 0));
$pageTitle = t('patients'); require __DIR__ . '/includes/header.php';
?>
<form method="get" style="display:flex;gap:8px;margin-bottom:16px">
<input name="q" value="<?= e($search) ?>" placeholder="<?= e(t('search')) ?>…" style="margin:0" data-search-table="patientsTable">
<button class="btn"><?= e(t('search')) ?></button>
<a class="btn <?= $onlyDebt?'red':'ghost' ?>" href="?debt=1">🧾 <?= e(t('patients_with_debt')) ?></a>
<?php if ($onlyDebt): ?><a class="btn ghost" href="patients.php"><?= e(t('view_all')) ?></a><?php endif; ?></form>
<div class="card"><table id="patientsTable">
<tr><th><?= e(t('name')) ?></th><th><?= e(t('phone')) ?></th><th><?= e(t('age')) ?></th><th><?= e(t('balance')) ?></th><th></th></tr>
<?php foreach ($rows as $p): ?><tr>
<td><a href="patient.php?id=<?= $p['id'] ?>"><span class="row-flex"><span class="avatar"><?= e(avatar_initials($p['name'])) ?></span><b><?= e($p['name']) ?></b></span></a></td>
<td><?= e($p['phone']) ?></td><td><?= e($p['age']) ?></td>
<td><?php if ($p['balance'] > 0): ?><span class="pill debt"><?= money($p['balance']) ?></span><?php else: ?><span class="pill nodebt"><?= e(t('no_debt')) ?></span><?php endif; ?></td>
<td style="white-space:nowrap"><a class="btn ghost sm" href="patient.php?id=<?= $p['id'] ?>"><?= e(t('patient_file')) ?></a>
<form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $p['id'] ?>">
<button class="btn red sm" data-confirm="<?= e(t('confirm_delete')) ?>"><?= e(t('delete')) ?></button></form></td></tr><?php endforeach; ?>
</table><?php if (!$rows): ?><?= empty_state('🧑') ?><?php endif; ?></div>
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
