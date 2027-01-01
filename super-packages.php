<?php
require_once __DIR__ . '/includes/super.php';
$user = require_super();
$feats = ['telegram','booking','inventory','prescriptions','reports','multi_clinic'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $vals = [
        trim($_POST['name_ku'] ?? ''), trim($_POST['name_ar'] ?? ''), trim($_POST['name_en'] ?? ''),
        (float)($_POST['price'] ?? 0), max(1, (int)($_POST['duration_months'] ?? 1)),
        max(0, (int)($_POST['max_users'] ?? 0)), max(0, (int)($_POST['max_doctors'] ?? 0)),
    ];
    foreach ($feats as $f) $vals[] = !empty($_POST['feat_' . $f]) ? 1 : 0;
    $vals[] = (int)($_POST['sort'] ?? 0);
    if ($action === 'create') {
        q("INSERT INTO packages (name_ku,name_ar,name_en,price,duration_months,max_users,max_doctors,
             feat_telegram,feat_booking,feat_inventory,feat_prescriptions,feat_reports,feat_multi_clinic,sort)
           VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)", $vals);
        log_activity('super_package_created', (string)($_POST['name_en'] ?? '')); flash(t('saved'));
    }
    if ($action === 'edit' && $id) {
        $vals[] = $id;
        q("UPDATE packages SET name_ku=?,name_ar=?,name_en=?,price=?,duration_months=?,max_users=?,max_doctors=?,
             feat_telegram=?,feat_booking=?,feat_inventory=?,feat_prescriptions=?,feat_reports=?,feat_multi_clinic=?,sort=?
           WHERE id=?", $vals);
        log_activity('super_package_edited', "#$id"); flash(t('saved'));
    }
    if ($action === 'toggle' && $id) {
        q("UPDATE packages SET active=1-active WHERE id=?", [$id]);
        log_activity('super_package_toggled', "#$id"); flash(t('saved'));
    }
    if ($action === 'delete' && $id) {
        $used = (int)(one("SELECT COUNT(*) c FROM clinics WHERE package_id=?", [$id])['c'] ?? 0);
        if ($used > 0) {
            q("UPDATE packages SET active=0 WHERE id=?", [$id]);
            flash('⚠️ ' . $used . ' ' . t('clinics_count_pkg') . ' — ' . t('inactive'));
        } else {
            q("DELETE FROM packages WHERE id=?", [$id]);
            log_activity('super_package_deleted', "#$id"); flash(t('saved'));
        }
    }
    redirect('super-packages.php');
}

$rows = all_rows("SELECT p.*,
  (SELECT COUNT(*) FROM clinics c WHERE c.package_id=p.id AND c.status<>'archived') clinics_count
  FROM packages p ORDER BY p.sort, p.id");

function package_form(array $p, array $feats, bool $isNew): string {
    $h = '<form method="post">' . csrf_field()
       . '<input type="hidden" name="action" value="' . ($isNew ? 'create' : 'edit') . '">'
       . ($isNew ? '' : '<input type="hidden" name="id" value="' . (int)$p['id'] . '">')
       . '<div class="grid two">'
       . '<div><label>' . e(t('name_ku')) . '</label><input name="name_ku" value="' . e($p['name_ku'] ?? '') . '" required></div>'
       . '<div><label>' . e(t('name_ar')) . '</label><input name="name_ar" value="' . e($p['name_ar'] ?? '') . '"></div>'
       . '<div><label>' . e(t('name_en')) . '</label><input name="name_en" value="' . e($p['name_en'] ?? '') . '"></div>'
       . '<div><label>' . e(t('price')) . ' (IQD)</label><input name="price" type="number" min="0" step="any" value="' . e($p['price'] ?? 0) . '"></div>'
       . '<div><label>' . e(t('duration_months')) . '</label><input name="duration_months" type="number" min="1" value="' . e($p['duration_months'] ?? 1) . '"></div>'
       . '<div><label>' . e(t('max_users')) . ' (' . e(t('zero_unlimited')) . ')</label><input name="max_users" type="number" min="0" value="' . e($p['max_users'] ?? 0) . '"></div>'
       . '<div><label>' . e(t('max_doctors')) . ' (' . e(t('zero_unlimited')) . ')</label><input name="max_doctors" type="number" min="0" value="' . e($p['max_doctors'] ?? 0) . '"></div>'
       . '<div><label>Sort</label><input name="sort" type="number" value="' . e($p['sort'] ?? 0) . '"></div>'
       . '</div><h4>' . e(t('features')) . '</h4>';
    foreach ($feats as $f) {
        $on = $isNew ? in_array($f, ['telegram','booking','reports'], true) : !empty($p['feat_' . $f]);
        $h .= '<label class="toggle-row"><span>' . e(t('feat_' . $f)) . '</span>'
            . '<span class="switch"><input type="checkbox" name="feat_' . $f . '" value="1"' . ($on ? ' checked' : '') . '><i></i></span></label>';
    }
    return $h . '<button class="btn" style="margin-top:12px">📦 ' . e(t($isNew ? 'add_package' : 'save')) . '</button></form>';
}

$pageTitle = '👑 ' . t('packages'); require __DIR__ . '/includes/header.php';
?>
<?= super_nav_html('super-packages.php') ?>
<p class="muted">💡 <?= e(t('example_prices_note')) ?></p>
<div class="grid two">
<?php foreach ($rows as $p): ?>
<div class="card hoverable">
  <div class="row-flex"><span class="avatar red">📦</span>
    <h3 style="margin:0"><?= e(package_name($p)) ?></h3>
    <span class="pill <?= $p['active'] ? 'approved' : 'rejected' ?>" style="margin-inline-start:auto">
      <?= e(t($p['active'] ? 'active' : 'inactive')) ?></span></div>
  <p style="font-size:26px;font-weight:900;margin:10px 0 2px"><?= money($p['price']) ?>
    <span class="muted" style="font-size:14px">/ <?= (int)$p['duration_months'] ?> <?= e(t('duration_months')) ?></span></p>
  <p class="muted">👥 <?= e(t('max_users')) ?>: <b><?= (int)$p['max_users'] ?: e(t('unlimited')) ?></b> ·
  🦷 <?= e(t('max_doctors')) ?>: <b><?= (int)$p['max_doctors'] ?: e(t('unlimited')) ?></b><br>
  🏥 <?= (int)$p['clinics_count'] ?> <?= e(t('clinics_count_pkg')) ?></p>
  <p><?php foreach ($feats as $f): ?>
    <span class="pill <?= !empty($p['feat_' . $f]) ? 'approved' : 'rejected' ?>">
      <?= !empty($p['feat_' . $f]) ? '✅' : '❌' ?> <?= e(t('feat_' . $f)) ?></span>
  <?php endforeach; ?></p>
  <details style="margin-top:10px"><summary style="cursor:pointer;font-weight:700">✏️ <?= e(t('edit_package')) ?></summary>
    <div style="margin-top:10px"><?= package_form($p, $feats, false) ?></div></details>
  <div style="display:flex;gap:6px;margin-top:10px">
    <form method="post" style="display:inline"><?= csrf_field() ?>
      <input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $p['id'] ?>">
      <button class="btn ghost sm">⏻ <?= e(t($p['active'] ? 'inactive' : 'active')) ?></button></form>
    <form method="post" style="display:inline"><?= csrf_field() ?>
      <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $p['id'] ?>">
      <button class="btn red sm" data-confirm="<?= e(t('confirm_delete')) ?>"><?= e(t('delete')) ?></button></form>
  </div>
</div>
<?php endforeach; ?>
</div>
<?php if (!$rows): ?><?= empty_state('📦') ?><?php endif; ?>
<div class="card gold-card" style="margin-top:18px"><h3>📦 <?= e(t('add_package')) ?></h3>
<?= package_form([], $feats, true) ?></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
