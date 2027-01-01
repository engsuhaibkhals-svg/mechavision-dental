<?php
require_once __DIR__ . '/includes/functions.php';
require_login(); $cid = clinic_id();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'create') {
        $pid = (int)$_POST['patient_id'];
        $p = one("SELECT id FROM patients WHERE id=? AND clinic_id=?", [$pid, $cid]);
        if ($p) {
            $sessions = max(1, min(100, (int)$_POST['total_sessions']));
            q("INSERT INTO treatment_plans (clinic_id, patient_id, doctor_id, title, total_price, total_sessions, notes)
               VALUES (?,?,?,?,?,?,?)",
              [$cid, $pid, (int)$_POST['doctor_id'] ?: null, trim($_POST['title'] ?? ''),
               (float)$_POST['total_price'], $sessions, trim($_POST['notes'] ?? '')]);
            $planId = (int)db()->lastInsertId();
            for ($i = 1; $i <= $sessions; $i++)
                q("INSERT INTO plan_sessions (clinic_id, plan_id, session_no) VALUES (?,?,?)", [$cid, $planId, $i]);
            log_activity('plan_created', "#$planId patient $pid"); flash(t('saved'));
        }
    }
    if (($_POST['action'] ?? '') === 'session_done') {
        q("UPDATE plan_sessions ps JOIN treatment_plans tp ON tp.id=ps.plan_id
           SET ps.status='done', ps.done_at=NOW()
           WHERE ps.plan_id=? AND ps.session_no=? AND tp.clinic_id=?",
          [(int)$_POST['plan_id'], (int)$_POST['session_no'], $cid]);
        flash(t('saved'));
    }
    if (($_POST['action'] ?? '') === 'installment') {
        $plan = one("SELECT * FROM treatment_plans WHERE id=? AND clinic_id=?", [(int)$_POST['plan_id'], $cid]);
        if ($plan && (float)$_POST['amount'] > 0) {
            q("INSERT INTO payments (clinic_id, patient_id, plan_id, amount, method, notes) VALUES (?,?,?,?,?,?)",
              [$cid, (int)$plan['patient_id'], (int)$plan['id'], (float)$_POST['amount'],
               $_POST['method'] ?? 'cash', trim($_POST['notes'] ?? t('installment'))]);
            log_activity('plan_installment', "plan {$plan['id']} " . money($_POST['amount']));
            flash(t('saved'));
        }
    }
    if (($_POST['action'] ?? '') === 'delete') {
        q("DELETE FROM treatment_plans WHERE id=? AND clinic_id=?", [(int)$_POST['id'], $cid]);
        flash(t('deleted'));
    }
    redirect('plans.php' . (!empty($_POST['patient_id']) ? '?patient=' . (int)$_POST['patient_id'] : ''));
}
$fPatient = (int)($_GET['patient'] ?? 0);
$sql = "SELECT tp.*, p.name pname, d.name dname FROM treatment_plans tp
        JOIN patients p ON p.id=tp.patient_id LEFT JOIN doctors d ON d.id=tp.doctor_id
        WHERE tp.clinic_id=?" . ($fPatient ? " AND tp.patient_id=?" : "") . " ORDER BY tp.id DESC";
$plans = $fPatient ? all_rows($sql, [$cid, $fPatient]) : all_rows($sql, [$cid]);
$patients = all_rows("SELECT id,name FROM patients WHERE clinic_id=? ORDER BY name", [$cid]);
$doctors = all_rows("SELECT id,name FROM doctors WHERE clinic_id=? AND active=1 ORDER BY name", [$cid]);
$pageTitle = t('plans'); require __DIR__ . '/includes/header.php';
?>
<div class="grid two">
<?php foreach ($plans as $plan): $st = plan_stats($plan);
  $sessions = all_rows("SELECT * FROM plan_sessions WHERE plan_id=? ORDER BY session_no", [$plan['id']]); ?>
<div class="card hoverable">
  <div class="row-flex"><span class="avatar"><?= e(avatar_initials($plan['pname'])) ?></span>
  <div><h3 style="margin:0"><?= e($plan['title'] ?: t('plans')) ?></h3>
  <span class="muted"><a href="patient.php?id=<?= $plan['patient_id'] ?>"><?= e($plan['pname']) ?></a> · 🦷 <?= e($plan['dname']) ?></span></div>
  <span class="pill <?= $plan['status']==='active'?'pending':'approved' ?>" style="margin-inline-start:auto"><?= e(t($plan['status']==='active'?'pending':'completed')) ?></span></div>
  <div class="balance-bar" style="margin-top:14px"><i style="width:<?= $st['progress'] ?>%"></i></div>
  <p><b><?= e(t('progress')) ?>:</b> <?= $st['sessions_done'] ?>/<?= $st['sessions_total'] ?> <?= e(t('session')) ?> (<?= $st['progress'] ?>%)<br>
  <b><?= e(t('total_price')) ?>:</b> <?= money($plan['total_price']) ?> ·
  <b><?= e(t('paid')) ?>:</b> <?= money($st['paid']) ?> ·
  <b><?= e(t('remaining')) ?>:</b> <?php if ($st['remaining'] > 0): ?><span class="pill debt"><?= money($st['remaining']) ?></span><?php else: ?><span class="pill nodebt"><?= e(t('no_debt')) ?></span><?php endif; ?></p>
  <div style="display:flex;gap:6px;flex-wrap:wrap">
  <?php foreach ($sessions as $s): ?>
    <?php if ($s['status'] === 'done'): ?><span class="pill approved">✅ <?= $s['session_no'] ?></span>
    <?php else: ?><form method="post" style="display:inline"><?= csrf_field() ?>
      <input type="hidden" name="action" value="session_done">
      <input type="hidden" name="plan_id" value="<?= $plan['id'] ?>">
      <input type="hidden" name="session_no" value="<?= $s['session_no'] ?>">
      <button class="btn ghost sm" title="<?= e(t('mark_done')) ?>"><?= $s['session_no'] ?> ✓</button></form><?php endif; ?>
  <?php endforeach; ?></div>
  <form method="post" style="display:flex;gap:8px;margin-top:14px;flex-wrap:wrap"><?= csrf_field() ?>
    <input type="hidden" name="action" value="installment"><input type="hidden" name="plan_id" value="<?= $plan['id'] ?>">
    <input name="amount" type="number" step="any" min="0" required placeholder="<?= e(t('amount')) ?>" style="width:150px;margin:0">
    <select name="method" style="width:130px;margin:0"><option value="cash"><?= e(t('cash')) ?></option>
    <option value="card"><?= e(t('card')) ?></option><option value="transfer"><?= e(t('transfer')) ?></option></select>
    <button class="btn sm">💰 <?= e(t('add_installment')) ?></button></form>
  <form method="post" style="margin-top:10px"><?= csrf_field() ?>
    <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $plan['id'] ?>">
    <button class="btn red sm" data-confirm="<?= e(t('confirm_delete')) ?>"><?= e(t('delete')) ?></button></form>
</div>
<?php endforeach; ?>
</div>
<?php if (!$plans): ?><div class="card"><?= empty_state('🗂️') ?></div><?php endif; ?>
<div class="card" style="margin-top:18px"><h3>🗂️ <?= e(t('new_plan')) ?></h3>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create">
<div class="grid two">
<div><label><?= e(t('patient')) ?></label><select name="patient_id" required>
<?php foreach ($patients as $p): ?><option value="<?= $p['id'] ?>" <?= $fPatient===(int)$p['id']?'selected':'' ?>><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
<div><label><?= e(t('doctor')) ?></label><select name="doctor_id"><option value="">—</option>
<?php foreach ($doctors as $d): ?><option value="<?= $d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?></select></div>
<div><label><?= e(t('plan_title')) ?></label><input name="title" required placeholder="Implant + Crown"></div>
<div><label><?= e(t('total_price')) ?></label><input name="total_price" type="number" step="any" min="0" required></div>
<div><label><?= e(t('total_sessions')) ?></label><input name="total_sessions" type="number" min="1" max="100" value="4" required></div>
<div><label><?= e(t('notes')) ?></label><input name="notes"></div>
</div><button class="btn"><?= e(t('add')) ?> 🗂️</button></form></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
