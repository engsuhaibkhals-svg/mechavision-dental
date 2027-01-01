<?php
require_once __DIR__ . '/includes/super.php';
$user = require_super();

function clinics_query(): array {
    return all_rows("SELECT c.*, p.name_ku, p.name_ar, p.name_en, p.price pkg_price,
      (SELECT COUNT(*) FROM users u WHERE u.clinic_id=c.id) users_count,
      (SELECT COUNT(*) FROM doctors d WHERE d.clinic_id=c.id) doctors_count,
      (SELECT COUNT(*) FROM patients pt WHERE pt.clinic_id=c.id) patients_count,
      (SELECT COUNT(*) FROM appointments a WHERE a.clinic_id=c.id
         AND DATE_FORMAT(a.created_at,'%Y-%m')=DATE_FORMAT(NOW(),'%Y-%m')) appts_month,
      (SELECT COALESCE(SUM(amount),0) FROM payments pay WHERE pay.clinic_id=c.id
         AND DATE_FORMAT(pay.created_at,'%Y-%m')=DATE_FORMAT(NOW(),'%Y-%m')) revenue_month,
      (SELECT MAX(al.created_at) FROM activity_log al JOIN users u2 ON u2.id=al.user_id
         WHERE u2.clinic_id=c.id) last_activity
      FROM clinics c LEFT JOIN packages p ON p.id=c.package_id ORDER BY c.id");
}

if (isset($_GET['export'])) {
    $rows = [];
    foreach (clinics_query() as $c) {
        $rows[] = [$c['id'], $c['name'], $c['phone'], $c['address'], $c['status'],
            package_name($c['package_id'] ? $c : null), clinic_sub_state($c),
            $c['package_start'], $c['package_end'], days_remaining($c['package_end']),
            $c['users_count'], $c['patients_count'], $c['appts_month'], $c['revenue_month'], $c['last_activity']];
    }
    csv_download('clinics-' . date('Ymd') . '.csv',
        ['ID','Clinic','Phone','Address','Status','Package','Subscription','Start','End','Days left',
         'Users','Patients','Appointments month','Revenue month','Last activity'], $rows);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    if ($action === 'create') {
        $username = trim($_POST['owner_username'] ?? '');
        if (one("SELECT id FROM users WHERE username=?", [$username])) {
            flash('⚠️ ' . t('username_taken'));
        } else {
            q("INSERT INTO clinics (name, phone, address, status, notes) VALUES (?,?,?,'active',?)",
              [trim($_POST['name']), trim($_POST['phone'] ?? ''), trim($_POST['address'] ?? ''), trim($_POST['notes'] ?? '')]);
            $clinicId = (int)db()->lastInsertId();
            $temp = temp_password();
            q("INSERT INTO users (clinic_id, username, password_hash, full_name, role, must_change_password)
               VALUES (?,?,?,?, 'owner', 1)",
              [$clinicId, $username, password_hash($temp, PASSWORD_BCRYPT), trim($_POST['owner_name'] ?: $username)]);
            if (!empty($_POST['package_id'])) {
                assign_package($clinicId, (int)$_POST['package_id'], $_POST['package_status'] ?? 'active');
            }
            show_temp_cred($username, $temp, trim($_POST['name']));
            log_activity('super_clinic_created', "#$clinicId {$_POST['name']} owner=$username");
            flash(t('saved'));
        }
    }
    if ($action === 'edit' && $id) {
        q("UPDATE clinics SET name=?, phone=?, address=?, notes=? WHERE id=?",
          [trim($_POST['name']), trim($_POST['phone'] ?? ''), trim($_POST['address'] ?? ''),
           trim($_POST['notes'] ?? ''), $id]);
        log_activity('super_clinic_edited', "#$id"); flash(t('saved'));
    }
    if ($action === 'assign' && $id && !empty($_POST['package_id'])) {
        assign_package($id, (int)$_POST['package_id'], $_POST['package_status'] ?? 'active',
            !empty($_POST['months']) ? (int)$_POST['months'] : null, $_POST['mode'] ?? 'assign');
        flash(t('saved'));
    }
    if ($action === 'suspend' && $id) {
        q("UPDATE clinics SET status='suspended', active=0 WHERE id=?", [$id]);
        log_activity('super_clinic_suspended', "#$id"); flash(t('saved'));
    }
    if ($action === 'activate' && $id) {
        q("UPDATE clinics SET status='active', active=1 WHERE id=?", [$id]);
        log_activity('super_clinic_activated', "#$id"); flash(t('saved'));
    }
    if ($action === 'archive' && $id) {
        q("UPDATE clinics SET status='archived', active=0 WHERE id=?", [$id]);
        log_activity('super_clinic_archived', "#$id"); flash(t('saved'));
    }
    if ($action === 'delete' && $id) {
        if (($_POST['confirm'] ?? '') !== 'DELETE') {
            flash('⚠️ ' . t('confirm_hard_delete'));
        } else {
            $counts = one("SELECT
              (SELECT COUNT(*) FROM patients WHERE clinic_id=?) p,
              (SELECT COUNT(*) FROM appointments WHERE clinic_id=?) a,
              (SELECT COUNT(*) FROM payments WHERE clinic_id=?) pay", [$id, $id, $id]);
            if ((int)$counts['p'] + (int)$counts['a'] + (int)$counts['pay'] > 0) {
                flash('⚠️ ' . t('clinic_not_empty'));
            } else {
                q("DELETE FROM telegram_links WHERE clinic_id=?", [$id]);
                q("DELETE FROM telegram_link_codes WHERE clinic_id=?", [$id]);
                q("DELETE FROM subscription_history WHERE clinic_id=?", [$id]);
                q("DELETE FROM users WHERE clinic_id=? AND role<>'superadmin'", [$id]);
                q("DELETE FROM doctors WHERE clinic_id=?", [$id]);
                q("DELETE FROM services WHERE clinic_id=?", [$id]);
                q("DELETE FROM inventory_items WHERE clinic_id=?", [$id]);
                q("DELETE FROM clinics WHERE id=?", [$id]);
                log_activity('super_clinic_deleted', "#$id"); flash(t('saved'));
            }
        }
    }
    if ($action === 'enter' && $id) {
        $_SESSION['active_clinic'] = $id;
        log_activity('super_enter_clinic', "#$id");
        redirect('dashboard.php');
    }
    redirect('super-clinics.php');
}

$search = trim($_GET['q'] ?? '');
$statusF = $_GET['status'] ?? '';
$pkgF = $_GET['package'] ?? '';
$rows = array_filter(clinics_query(), function ($c) use ($search, $statusF, $pkgF) {
    if ($search !== '' && mb_stripos($c['name'] . ' ' . $c['phone'], $search) === false) return false;
    if ($statusF !== '' && $c['status'] !== $statusF) return false;
    if ($pkgF === 'none' && !empty($c['package_id'])) return false;
    if ($pkgF !== '' && $pkgF !== 'none' && (int)$c['package_id'] !== (int)$pkgF) return false;
    return true;
});
$packages = all_rows("SELECT * FROM packages WHERE active=1 ORDER BY sort, id");
$history = all_rows("SELECT h.*, c.name clinic_name, p.name_ku, p.name_ar, p.name_en
  FROM subscription_history h LEFT JOIN clinics c ON c.id=h.clinic_id
  LEFT JOIN packages p ON p.id=h.package_id ORDER BY h.id DESC LIMIT 20");
$pageTitle = '👑 ' . t('all_clinics'); require __DIR__ . '/includes/header.php';
?>
<?= super_nav_html('super-clinics.php') ?>
<?= temp_cred_card() ?>
<div class="card" style="margin-bottom:18px">
<form method="get" class="filters">
  <input name="q" value="<?= e($search) ?>" placeholder="🔍 <?= e(t('search')) ?>" style="max-width:240px">
  <select name="status" style="max-width:180px">
    <option value=""><?= e(t('all_statuses')) ?></option>
    <?php foreach (['active','suspended','archived'] as $st): ?>
    <option value="<?= $st ?>" <?= $statusF === $st ? 'selected' : '' ?>><?= e(t($st === 'active' ? 'active' : $st)) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="package" style="max-width:200px">
    <option value=""><?= e(t('all_packages')) ?></option>
    <option value="none" <?= $pkgF === 'none' ? 'selected' : '' ?>><?= e(t('no_package')) ?></option>
    <?php foreach ($packages as $p): ?>
    <option value="<?= $p['id'] ?>" <?= (string)$pkgF === (string)$p['id'] ? 'selected' : '' ?>>📦 <?= e(package_name($p)) ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn sm"><?= e(t('filter')) ?></button>
  <a class="btn ghost sm" href="?export=csv">⬇️ <?= e(t('export_csv')) ?></a>
</form></div>

<?php foreach ($rows as $c): ?>
<div class="card hoverable" style="margin-bottom:14px">
  <div class="row-flex"><span class="avatar red">🏥</span>
    <h3 style="margin:0"><?= e($c['name']) ?> <span class="muted">#<?= (int)$c['id'] ?></span></h3>
    <span style="margin-inline-start:auto"><?= clinic_status_pill($c) ?> <?= sub_pill($c) ?></span>
  </div>
  <p class="muted">📞 <?= e($c['phone']) ?> · <?= e($c['address']) ?><br>
  📦 <?= e(package_name($c['package_id'] ? $c : null)) ?>
  <?php if ($c['package_id']): ?>· <?= money($c['pkg_price']) ?> · <?= e($c['package_start']) ?> → <?= e($c['package_end']) ?><?php endif; ?><br>
  👥 <?= (int)$c['users_count'] ?> <?= e(t('users')) ?> · 🦷 <?= (int)$c['doctors_count'] ?> <?= e(t('doctors')) ?> ·
  🧑 <?= (int)$c['patients_count'] ?> <?= e(t('patients')) ?> ·
  📅 <?= (int)$c['appts_month'] ?> <?= e(t('appts_month')) ?> ·
  💰 <?= money($c['revenue_month']) ?> <?= e(t('revenue_month_clinic')) ?><br>
  🕐 <?= e(t('last_activity')) ?>: <?= e($c['last_activity'] ?: t('never')) ?>
  <?php if ($c['notes']): ?><br>📝 <?= e($c['notes']) ?><?php endif; ?></p>

  <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
    <form method="post" style="display:inline"><?= csrf_field() ?>
      <input type="hidden" name="action" value="enter"><input type="hidden" name="id" value="<?= $c['id'] ?>">
      <button class="btn sm">🔀 <?= e(t('enter_clinic')) ?></button></form>
    <?php if ($c['status'] === 'active'): ?>
    <form method="post" style="display:inline"><?= csrf_field() ?>
      <input type="hidden" name="action" value="suspend"><input type="hidden" name="id" value="<?= $c['id'] ?>">
      <button class="btn red sm" data-confirm="<?= e(t('suspend')) ?>?">⛔ <?= e(t('suspend')) ?></button></form>
    <?php else: ?>
    <form method="post" style="display:inline"><?= csrf_field() ?>
      <input type="hidden" name="action" value="activate"><input type="hidden" name="id" value="<?= $c['id'] ?>">
      <button class="btn sm">✅ <?= e(t('activate')) ?></button></form>
    <?php endif; ?>
    <?php if ($c['status'] !== 'archived'): ?>
    <form method="post" style="display:inline"><?= csrf_field() ?>
      <input type="hidden" name="action" value="archive"><input type="hidden" name="id" value="<?= $c['id'] ?>">
      <button class="btn ghost sm">🗄️ <?= e(t('archive')) ?></button></form>
    <?php endif; ?>
  </div>

  <details style="margin-top:12px"><summary style="cursor:pointer;font-weight:700">📦 <?= e(t('assign_package')) ?> / <?= e(t('renew')) ?></summary>
  <form method="post" style="margin-top:10px"><?= csrf_field() ?>
    <input type="hidden" name="action" value="assign"><input type="hidden" name="id" value="<?= $c['id'] ?>">
    <div class="grid two">
      <div><label><?= e(t('package')) ?></label><select name="package_id" required>
        <?php foreach ($packages as $p): ?>
        <option value="<?= $p['id'] ?>" <?= (int)$c['package_id'] === (int)$p['id'] ? 'selected' : '' ?>>
          📦 <?= e(package_name($p)) ?> — <?= money($p['price']) ?> / <?= (int)$p['duration_months'] ?> <?= e(t('duration_months')) ?></option>
        <?php endforeach; ?></select></div>
      <div><label><?= e(t('status')) ?></label><select name="package_status">
        <option value="active"><?= e(t('active')) ?></option>
        <option value="trial" <?= $c['package_status'] === 'trial' ? 'selected' : '' ?>><?= e(t('trial')) ?></option></select></div>
      <div><label><?= e(t('duration_months')) ?> (<?= e(t('zero_unlimited')) ?> → <?= e(t('package')) ?>)</label>
        <input name="months" type="number" min="0" value="0"></div>
      <div><label><?= e(t('actions')) ?></label><select name="mode">
        <option value="assign"><?= e(t('assign_package')) ?></option>
        <option value="renew"><?= e(t('renew')) ?></option>
        <option value="extend"><?= e(t('extend')) ?></option></select></div>
    </div>
    <button class="btn">📦 <?= e(t('assign_package')) ?></button>
  </form></details>

  <details style="margin-top:8px"><summary style="cursor:pointer;font-weight:700">✏️ <?= e(t('edit')) ?></summary>
  <form method="post" style="margin-top:10px"><?= csrf_field() ?>
    <input type="hidden" name="action" value="edit"><input type="hidden" name="id" value="<?= $c['id'] ?>">
    <div class="grid two">
      <div><label><?= e(t('clinic_name')) ?></label><input name="name" value="<?= e($c['name']) ?>" required></div>
      <div><label><?= e(t('phone')) ?></label><input name="phone" value="<?= e($c['phone']) ?>"></div>
      <div><label><?= e(t('address')) ?></label><input name="address" value="<?= e($c['address']) ?>"></div>
      <div><label><?= e(t('notes')) ?></label><input name="notes" value="<?= e($c['notes']) ?>"></div>
    </div>
    <button class="btn"><?= e(t('save')) ?></button>
  </form></details>

  <details style="margin-top:8px"><summary style="cursor:pointer;font-weight:700;color:var(--red)">🗑️ <?= e(t('delete')) ?></summary>
  <p class="muted">⚠️ <?= e(t('delete_clinic_warn')) ?></p>
  <form method="post"><?= csrf_field() ?>
    <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $c['id'] ?>">
    <input name="confirm" placeholder="<?= e(t('confirm_hard_delete')) ?>" style="max-width:260px">
    <button class="btn red sm"><?= e(t('delete')) ?></button>
  </form></details>
</div>
<?php endforeach; ?>
<?php if (!$rows): ?><?= empty_state('🏥') ?><?php endif; ?>

<div class="card gold-card"><h3>🏥 <?= e(t('add_clinic_owner')) ?></h3>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create">
<div class="grid two">
  <div><label><?= e(t('clinic_name')) ?></label><input name="name" required></div>
  <div><label><?= e(t('phone')) ?></label><input name="phone"></div>
  <div><label><?= e(t('address')) ?></label><input name="address"></div>
  <div><label><?= e(t('notes')) ?></label><input name="notes"></div>
  <div><label><?= e(t('owner_name')) ?></label><input name="owner_name" required></div>
  <div><label><?= e(t('owner_username')) ?></label><input name="owner_username" required></div>
  <div><label><?= e(t('package')) ?></label><select name="package_id">
    <option value=""><?= e(t('no_package')) ?></option>
    <?php foreach ($packages as $p): ?>
    <option value="<?= $p['id'] ?>">📦 <?= e(package_name($p)) ?> — <?= money($p['price']) ?></option>
    <?php endforeach; ?></select></div>
  <div><label><?= e(t('status')) ?></label><select name="package_status">
    <option value="active"><?= e(t('active')) ?></option><option value="trial"><?= e(t('trial')) ?></option></select></div>
</div>
<button class="btn">🏥 <?= e(t('add_clinic_owner')) ?></button>
<p class="muted">🔑 <?= e(t('temp_password_once')) ?></p>
</form></div>

<div class="card"><h3>📜 <?= e(t('subscription_history')) ?></h3>
<table><tr><th><?= e(t('date')) ?></th><th><?= e(t('clinic')) ?></th><th><?= e(t('package')) ?></th>
<th><?= e(t('actions')) ?></th><th><?= e(t('end_date')) ?></th><th><?= e(t('price')) ?></th></tr>
<?php foreach ($history as $h): ?><tr><td><?= e($h['created_at']) ?></td><td>🏥 <?= e($h['clinic_name']) ?></td>
<td>📦 <?= e(package_name($h['package_id'] ? $h : null)) ?></td><td><?= e($h['action']) ?></td>
<td><?= e($h['end_date']) ?></td><td><?= money($h['price']) ?></td></tr><?php endforeach; ?></table>
<?php if (!$history): ?><?= empty_state('📜') ?><?php endif; ?></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
