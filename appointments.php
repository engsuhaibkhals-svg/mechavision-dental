<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/telegram.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'create') {
        q("INSERT INTO appointments (patient_id, doctor_id, service_id, appt_date, appt_time, status, notes) VALUES (?,?,?,?,?,'pending',?)",
          [(int)$_POST['patient_id'], (int)$_POST['doctor_id'] ?: null, (int)$_POST['service_id'] ?: null,
           $_POST['appt_date'], $_POST['appt_time'], $_POST['notes'] ?? '']);
        $id = (int)db()->lastInsertId();
        $p = one("SELECT name, phone FROM patients WHERE id=?", [(int)$_POST['patient_id']]);
        log_activity('appointment_created', "#$id {$p['name']}");
        telegram_notify("🦷 <b>New appointment request</b>\nPatient: {$p['name']}\nPhone: {$p['phone']}\nDate: {$_POST['appt_date']} {$_POST['appt_time']}",
            telegram_appointment_buttons($id));
        flash(t('saved'));
    }
    if (($_POST['action'] ?? '') === 'delete') {
        q("DELETE FROM appointments WHERE id=?", [(int)$_POST['id']]);
        log_activity('appointment_deleted', '#' . (int)$_POST['id']); flash(t('deleted'));
    }
    redirect('appointments.php');
}
$view = $_GET['view'] ?? 'day';
$date = $_GET['date'] ?? date('Y-m-d');
$patients = all_rows("SELECT id,name FROM patients ORDER BY name");
$doctors = all_rows("SELECT id,name FROM doctors WHERE active=1 ORDER BY name");
$services = all_rows("SELECT id,name,price FROM services WHERE active=1 ORDER BY name");
if ($view === 'week') {
    $start = date('Y-m-d', strtotime('monday this week', strtotime($date)));
    $rows = all_rows("SELECT a.*, p.name pname, d.name dname FROM appointments a JOIN patients p ON p.id=a.patient_id LEFT JOIN doctors d ON d.id=a.doctor_id WHERE a.appt_date BETWEEN ? AND DATE_ADD(?, INTERVAL 6 DAY) ORDER BY a.appt_date,a.appt_time", [$start,$start]);
} else {
    $rows = all_rows("SELECT a.*, p.name pname, d.name dname, s.name sname FROM appointments a JOIN patients p ON p.id=a.patient_id LEFT JOIN doctors d ON d.id=a.doctor_id LEFT JOIN services s ON s.id=a.service_id WHERE a.appt_date=? ORDER BY a.appt_time", [$date]);
}
$pageTitle = t('appointments'); require __DIR__ . '/includes/header.php';
?>
<div style="display:flex;gap:8px;margin-bottom:16px;flex-wrap:wrap">
<a class="btn <?= $view==='day'?'':'ghost' ?> sm" href="?view=day&date=<?= e($date) ?>"><?= e(t('day')) ?></a>
<a class="btn <?= $view==='week'?'':'ghost' ?> sm" href="?view=week&date=<?= e($date) ?>"><?= e(t('week')) ?></a>
<form method="get" style="display:flex;gap:8px"><input type="hidden" name="view" value="<?= e($view) ?>">
<input type="date" name="date" value="<?= e($date) ?>" style="margin:0"><button class="btn ghost sm"><?= e(t('search')) ?></button></form>
</div>
<?php if ($view === 'week'): ?>
<div class="cal">
<?php for ($i=0;$i<7;$i++): $d = date('Y-m-d', strtotime("$start +$i day")); ?>
<div class="day"><b><?= e(date('D d/m', strtotime($d))) ?></b>
<?php foreach ($rows as $a) if ($a['appt_date']===$d): ?>
<div class="appt"><?= e(substr($a['appt_time'],0,5)) ?> <?= e($a['pname']) ?> <span class="pill <?= e($a['status']) ?>"><?= e(t($a['status'])) ?></span></div>
<?php endif; ?></div><?php endfor; ?>
</div>
<?php else: ?>
<div class="card"><table>
<tr><th><?= e(t('time')) ?></th><th><?= e(t('patient')) ?></th><th><?= e(t('doctor')) ?></th><th><?= e(t('service')) ?></th><th><?= e(t('status')) ?></th><th></th></tr>
<?php foreach ($rows as $a): ?><tr><td><?= e(substr($a['appt_time'],0,5)) ?></td><td><?= e($a['pname']) ?></td><td><?= e($a['dname']) ?></td><td><?= e($a['sname']) ?></td>
<td><span class="pill <?= e($a['status']) ?>"><?= e(t($a['status'])) ?></span></td>
<td><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $a['id'] ?>">
<button class="btn red sm" data-confirm="<?= e(t('confirm_delete')) ?>"><?= e(t('delete')) ?></button></form></td></tr><?php endforeach; ?>
</table><?php if (!$rows): ?><p class="muted"><?= e(t('no_data')) ?></p><?php endif; ?></div>
<?php endif; ?>
<div class="card" style="margin-top:18px"><h3><?= e(t('new_appointment')) ?></h3>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create">
<div class="grid two">
<div><label><?= e(t('patient')) ?></label><select name="patient_id" required>
<?php foreach ($patients as $p): ?><option value="<?= $p['id'] ?>"><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
<div><label><?= e(t('doctor')) ?></label><select name="doctor_id"><option value="">—</option>
<?php foreach ($doctors as $d): ?><option value="<?= $d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?></select></div>
<div><label><?= e(t('service')) ?></label><select name="service_id"><option value="">—</option>
<?php foreach ($services as $s): ?><option value="<?= $s['id'] ?>"><?= e($s['name']) ?> — <?= money($s['price']) ?></option><?php endforeach; ?></select></div>
<div><label><?= e(t('date')) ?></label><input type="date" name="appt_date" required value="<?= e($date) ?>"></div>
<div><label><?= e(t('time')) ?></label><input type="time" name="appt_time" required value="10:00"></div>
<div><label><?= e(t('notes')) ?></label><input name="notes"></div>
</div><button class="btn"><?= e(t('book')) ?> 📅</button></form></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
