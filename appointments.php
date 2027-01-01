<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/telegram.php';
require_login(); $cid = clinic_id();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'create') {
        $planId = (int)($_POST['plan_id'] ?? 0) ?: null;
        if ($planId && !one("SELECT id FROM treatment_plans WHERE id=? AND clinic_id=? AND patient_id=?",
                            [$planId, $cid, (int)$_POST['patient_id']])) $planId = null;
        q("INSERT INTO appointments (clinic_id, patient_id, doctor_id, service_id, appt_date, appt_time, status, notes, plan_id, plan_session)
           VALUES (?,?,?,?,?,?,'pending',?,?,?)",
          [$cid, (int)$_POST['patient_id'], (int)$_POST['doctor_id'] ?: null, (int)$_POST['service_id'] ?: null,
           $_POST['appt_date'], $_POST['appt_time'], $_POST['notes'] ?? '', $planId,
           $planId ? ((int)($_POST['plan_session'] ?? 0) ?: null) : null]);
        $id = (int)db()->lastInsertId();
        $p = one("SELECT name, phone FROM patients WHERE id=? AND clinic_id=?", [(int)$_POST['patient_id'], $cid]);
        log_activity('appointment_created', "#$id {$p['name']}");
        telegram_notify("🦷 <b>New appointment request</b>\nPatient: {$p['name']}\nPhone: {$p['phone']}\nDate: {$_POST['appt_date']} {$_POST['appt_time']}",
            telegram_appointment_buttons($id), null, 'appointment', $id, $cid);
        flash(t('saved'));
    }
    if (($_POST['action'] ?? '') === 'delete') {
        q("DELETE FROM appointments WHERE id=? AND clinic_id=?", [(int)$_POST['id'], $cid]);
        log_activity('appointment_deleted', '#' . (int)$_POST['id']); flash(t('deleted'));
    }
    if (($_POST['action'] ?? '') === 'complete') {
        $a = one("SELECT * FROM appointments WHERE id=? AND clinic_id=?", [(int)$_POST['id'], $cid]);
        if ($a) {
            q("UPDATE appointments SET status='completed' WHERE id=? AND clinic_id=?", [$a['id'], $cid]);
            if (!empty($a['plan_id']) && !empty($a['plan_session'])) {
                q("UPDATE plan_sessions SET status='done', done_at=NOW(), appointment_id=?
                   WHERE plan_id=? AND session_no=?", [$a['id'], $a['plan_id'], $a['plan_session']]);
                $st = plan_stats(one("SELECT * FROM treatment_plans WHERE id=?", [$a['plan_id']]));
                if ($st['sessions_done'] >= $st['sessions_total'])
                    q("UPDATE treatment_plans SET status='completed' WHERE id=?", [$a['plan_id']]);
            }
            log_activity('appointment_completed', '#' . $a['id']); flash(t('saved'));
        }
    }
    redirect('appointments.php');
}
$view = $_GET['view'] ?? 'day';
$date = $_GET['date'] ?? date('Y-m-d');
$fStatus = $_GET['status'] ?? ''; $fDoctor = (int)($_GET['doctor'] ?? 0);
if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=appointments.csv');
    echo "\xEF\xBB\xBFdate,time,patient,phone,doctor,service,status\n";
    foreach (all_rows("SELECT a.appt_date,a.appt_time,p.name,p.phone,d.name,s.name,a.status FROM appointments a JOIN patients p ON p.id=a.patient_id LEFT JOIN doctors d ON d.id=a.doctor_id LEFT JOIN services s ON s.id=a.service_id WHERE a.clinic_id=? ORDER BY a.appt_date,a.appt_time", [$cid]) as $r)
        echo implode(',', array_map(fn($v)=>'"'.str_replace('"','""',(string)$v).'"', $r)) . "\n";
    exit;
}
$patients = all_rows("SELECT id,name FROM patients WHERE clinic_id=? ORDER BY name", [$cid]);
$doctors = all_rows("SELECT id,name FROM doctors WHERE clinic_id=? AND active=1 ORDER BY name", [$cid]);
$services = all_rows("SELECT id,name,price FROM services WHERE clinic_id=? AND active=1 ORDER BY name", [$cid]);
$plans = all_rows("SELECT tp.id, tp.title, p.name pname FROM treatment_plans tp JOIN patients p ON p.id=tp.patient_id
                   WHERE tp.clinic_id=? AND tp.status='active' ORDER BY tp.id DESC", [$cid]);
if ($view === 'week') {
    $start = date('Y-m-d', strtotime('monday this week', strtotime($date)));
    $rows = all_rows("SELECT a.*, p.name pname, d.name dname FROM appointments a JOIN patients p ON p.id=a.patient_id LEFT JOIN doctors d ON d.id=a.doctor_id WHERE a.clinic_id=? AND a.appt_date BETWEEN ? AND DATE_ADD(?, INTERVAL 6 DAY) ORDER BY a.appt_date,a.appt_time", [$cid,$start,$start]);
    if ($fStatus) $rows = array_values(array_filter($rows, fn($r)=>$r['status']===$fStatus));
    if ($fDoctor) $rows = array_values(array_filter($rows, fn($r)=>(int)$r['doctor_id']===$fDoctor));
} else {
    $rows = all_rows("SELECT a.*, p.name pname, d.name dname, s.name sname FROM appointments a JOIN patients p ON p.id=a.patient_id LEFT JOIN doctors d ON d.id=a.doctor_id LEFT JOIN services s ON s.id=a.service_id WHERE a.appt_date=? AND a.clinic_id=? ORDER BY a.appt_time", [$date,$cid]);
    if ($fStatus) $rows = array_values(array_filter($rows, fn($r)=>$r['status']===$fStatus));
    if ($fDoctor) $rows = array_values(array_filter($rows, fn($r)=>(int)$r['doctor_id']===$fDoctor));
}
$pageTitle = t('appointments'); require __DIR__ . '/includes/header.php';
?>
<div style="display:flex;gap:8px;margin-bottom:16px;flex-wrap:wrap">
<a class="btn <?= $view==='day'?'':'ghost' ?> sm" href="?view=day&date=<?= e($date) ?>"><?= e(t('day')) ?></a>
<a class="btn <?= $view==='week'?'':'ghost' ?> sm" href="?view=week&date=<?= e($date) ?>"><?= e(t('week')) ?></a>
<form method="get" class="filters" style="margin:0"><input type="hidden" name="view" value="<?= e($view) ?>">
<input type="date" name="date" value="<?= e($date) ?>">
<select name="status"><option value=""><?= e(t('all_status')) ?></option>
<?php foreach (['pending','approved','rejected','completed','cancelled'] as $st): ?><option value="<?= $st ?>" <?= $fStatus===$st?'selected':'' ?>><?= e(t($st)) ?></option><?php endforeach; ?></select>
<select name="doctor"><option value="0"><?= e(t('all_doctors')) ?></option>
<?php foreach ($doctors as $d): ?><option value="<?= $d['id'] ?>" <?= $fDoctor==(int)$d['id']?'selected':'' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select>
<button class="btn ghost sm"><?= e(t('filter')) ?></button></form>
<a class="btn ghost sm" href="?export=1">⬇️ <?= e(t('export_appointments')) ?> CSV</a>
</div>
<?php if ($view === 'week'): ?>
<p class="muted no-print">🖱️ <?= e(t('drag_hint')) ?></p>
<div class="cal">
<?php for ($i=0;$i<7;$i++): $d = date('Y-m-d', strtotime("$start +$i day")); ?>
<div class="day <?= $d===date('Y-m-d')?'today':'' ?>" data-drop-date="<?= e($d) ?>"><b><?= e(date('D d/m', strtotime($d))) ?></b>
<?php foreach ($rows as $a) if ($a['appt_date']===$d): ?>
<div class="appt" data-appt-id="<?= $a['id'] ?>" title="<?= e(t('drag_hint')) ?>" style="border-inline-start-color:<?= doctor_color($a['doctor_id']) ?>"><i class="doc-dot" style="background:<?= doctor_color($a['doctor_id']) ?>"></i><?= e(substr($a['appt_time'],0,5)) ?> <?= e($a['pname']) ?> <span class="pill <?= e($a['status']) ?>"><?= e(t($a['status'])) ?></span></div>
<?php endif; ?></div><?php endfor; ?>
</div>
<?php else: ?>
<div class="card"><table>
<tr><th><?= e(t('time')) ?></th><th><?= e(t('patient')) ?></th><th><?= e(t('doctor')) ?></th><th><?= e(t('service')) ?></th><th><?= e(t('status')) ?></th><th></th></tr>
<?php foreach ($rows as $a): ?><tr data-drop-date="<?= e($a['appt_date']) ?>" data-drop-time="<?= e(substr($a['appt_time'],0,5)) ?>"><td><span data-appt-id="<?= $a['id'] ?>" title="<?= e(t('drag_hint')) ?>" style="cursor:grab">⠿ <?= e(substr($a['appt_time'],0,5)) ?></span></td><td><?= e($a['pname']) ?></td><td><i class="doc-dot" style="background:<?= doctor_color($a['doctor_id']) ?>"></i><?= e($a['dname']) ?></td><td><?= e($a['sname']) ?></td>
<td><span class="pill <?= e($a['status']) ?>"><?= e(t($a['status'])) ?></span></td>
<td style="white-space:nowrap"><?php if ($a['status']==='approved'): ?><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="complete"><input type="hidden" name="id" value="<?= $a['id'] ?>"><button class="btn sm">✅ <?= e(t('complete')) ?></button></form> <?php endif; ?><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $a['id'] ?>">
<button class="btn red sm" data-confirm="<?= e(t('confirm_delete')) ?>"><?= e(t('delete')) ?></button></form></td></tr><?php endforeach; ?>
</table><?php if (!$rows): ?><?= empty_state('📅') ?><?php endif; ?></div>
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
<div><label><?= e(t('link_plan')) ?></label><select name="plan_id"><option value="">—</option>
<?php foreach ($plans as $pl): ?><option value="<?= $pl['id'] ?>"><?= e($pl['pname']) ?> — <?= e($pl['title']) ?></option><?php endforeach; ?></select></div>
<div><label><?= e(t('session')) ?> #</label><input name="plan_session" type="number" min="1"></div>
<div><label><?= e(t('notes')) ?></label><input name="notes"></div>
</div><button class="btn"><?= e(t('book')) ?> 📅</button></form></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
