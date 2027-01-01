<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/telegram.php';
$user = require_login(); $cid = clinic_id();
$id = (int)($_GET['id'] ?? 0);
$p = one("SELECT * FROM patients WHERE id=? AND clinic_id=?", [$id, $cid]);
if (!$p) { http_response_code(404); exit('Patient not found'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'update') {
        q("UPDATE patients SET name=?, phone=?, email=?, age=?, gender=?, address=?, allergies=?, medical_notes=? WHERE id=? AND clinic_id=?",
          [$_POST['name'], $_POST['phone'], $_POST['email'], (int)$_POST['age'] ?: null, $_POST['gender'],
           $_POST['address'], $_POST['allergies'], $_POST['medical_notes'], $id, $cid]);
        log_activity('patient_updated', $_POST['name']); flash(t('saved'));
    }
    if (($_POST['action'] ?? '') === 'treatment') {
        $svc = one("SELECT * FROM services WHERE id=? AND clinic_id=?", [(int)$_POST['service_id'], $cid]);
        $price = $_POST['price'] !== '' ? (float)$_POST['price'] : (float)($svc['price'] ?? 0);
        q("INSERT INTO treatments (clinic_id, patient_id, doctor_id, service_id, tooth_number, description, price) VALUES (?,?,?,?,?,?,?)",
          [$cid, $id, (int)$_POST['doctor_id'] ?: null, (int)$_POST['service_id'] ?: null,
           (int)$_POST['tooth_number'] ?: null, $_POST['description'] ?? '', $price]);
        log_activity('treatment_added', "{$p['name']} " . money($price)); flash(t('saved'));
    }
    if (($_POST['action'] ?? '') === 'payment') {
        q("INSERT INTO payments (clinic_id, patient_id, amount, method, notes) VALUES (?,?,?,?,?)",
          [$cid, $id, (float)$_POST['amount'], $_POST['method'] ?? 'cash', $_POST['notes'] ?? '']);
        $payId = (int)db()->lastInsertId();
        log_activity('payment_recorded', "{$p['name']} " . money($_POST['amount']));
        telegram_notify("💰 <b>Payment received</b>\nPatient: {$p['name']}\nAmount: " . money($_POST['amount']) . "\nReceipt: #$payId", null, null, 'payment');
        flash(t('saved'));
    }
    if (($_POST['action'] ?? '') === 'upload') {
        $f = $_FILES['file'] ?? null;
        $maxBytes = 10 * 1024 * 1024;
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
                    'image/gif' => 'gif', 'application/pdf' => 'pdf'];
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            flash(t('fill_required'));
        } elseif (($f['error'] ?? 0) !== UPLOAD_ERR_OK || (int)$f['size'] > $maxBytes) {
            flash(t('file_too_large'));
        } else {
            $mime = function_exists('mime_content_type') ? (string)mime_content_type($f['tmp_name']) : '';
            if (!isset($allowed[$mime])) {
                flash(t('file_type_not_allowed'));
            } else {
                $dir = __DIR__ . '/uploads/patients';
                if (!is_dir($dir)) mkdir($dir, 0775, true);
                $stored = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
                if (move_uploaded_file($f['tmp_name'], $dir . '/' . $stored)) {
                    q("INSERT INTO patient_uploads (clinic_id, patient_id, original_name, stored_name, mime, size_bytes, kind, uploaded_by)
                       VALUES (?,?,?,?,?,?,?,?)",
                      [$cid, $id, basename((string)$f['name']), $stored, $mime, (int)$f['size'],
                       $mime === 'application/pdf' ? 'pdf' : 'image', $user['id']]);
                    log_activity('patient_upload', "{$p['name']} {$f['name']}"); flash(t('saved'));
                } else flash(t('file_type_not_allowed'));
            }
        }
    }
    if (($_POST['action'] ?? '') === 'upload_delete') {
        if (!in_array($user['role'], ['owner', 'doctor'], true)) { http_response_code(403); exit('Forbidden'); }
        $up = one("SELECT * FROM patient_uploads WHERE id=? AND patient_id=? AND clinic_id=?",
                  [(int)$_POST['upload_id'], $id, $cid]);
        if ($up) {
            $path = __DIR__ . '/uploads/patients/' . basename((string)$up['stored_name']);
            if (is_file($path)) unlink($path);
            q("DELETE FROM patient_uploads WHERE id=? AND clinic_id=?", [$up['id'], $cid]);
            log_activity('patient_upload_deleted', "{$p['name']} {$up['original_name']}"); flash(t('deleted'));
        }
    }
    redirect('patient.php?id=' . $id);
}
$teeth = [];
foreach (all_rows("SELECT * FROM tooth_chart WHERE patient_id=?", [$id]) as $r) $teeth[(int)$r['tooth_number']] = $r['status'];
$treatments = all_rows("SELECT tr.*, s.name sname, d.name dname FROM treatments tr LEFT JOIN services s ON s.id=tr.service_id LEFT JOIN doctors d ON d.id=tr.doctor_id WHERE tr.patient_id=? ORDER BY tr.created_at DESC", [$id]);
$payments = all_rows("SELECT * FROM payments WHERE patient_id=? ORDER BY created_at DESC", [$id]);
$totalTreat = array_sum(array_column($treatments, 'price'));
$totalPaid = array_sum(array_column($payments, 'amount'));
$doctors = all_rows("SELECT id,name FROM doctors WHERE clinic_id=? AND active=1", [$cid]);
$services = all_rows("SELECT id,name,price FROM services WHERE clinic_id=? AND active=1", [$cid]);
$uploads = []; $patientPlans = []; $patientRx = [];
try { $uploads = all_rows("SELECT * FROM patient_uploads WHERE patient_id=? AND clinic_id=? ORDER BY id DESC", [$id, $cid]); } catch (Throwable $e) {}
try { $patientPlans = all_rows("SELECT * FROM treatment_plans WHERE patient_id=? AND clinic_id=? ORDER BY id DESC", [$id, $cid]); } catch (Throwable $e) {}
try { $patientRx = all_rows("SELECT rx.*, d.name dname FROM prescriptions rx LEFT JOIN doctors d ON d.id=rx.doctor_id
                             WHERE rx.patient_id=? AND rx.clinic_id=? ORDER BY rx.id DESC", [$id, $cid]); } catch (Throwable $e) {}
$pageTitle = t('patient_file') . ' — ' . $p['name']; require __DIR__ . '/includes/header.php';
?>
<div class="grid two">
<div class="card"><div class="row-flex"><span class="avatar" style="width:58px;height:58px;font-size:22px"><?= e(avatar_initials($p['name'])) ?></span>
<div><h3 style="margin:0"><?= e($p['name']) ?></h3><span class="muted">#<?= $p['id'] ?> · <?= e(t('created')) ?> <?= e(substr($p['created_at'],0,10)) ?></span></div>
<button class="btn ghost sm no-print" style="margin-inline-start:auto" onclick="window.print()">🖨️ <?= e(t('print_file')) ?></button></div>
<p class="muted">📞 <?= e($p['phone']) ?> · <?= e(t('age')) ?>: <?= e($p['age']) ?> · <?= e($p['address']) ?><br>
⚠️ <?= e(t('allergies')) ?>: <?= e($p['allergies'] ?: '—') ?><br><?= e($p['medical_notes']) ?></p>
<h4 style="margin-bottom:4px">💰 <?= e(t('balance_summary')) ?></h4>
<div class="balance-bar"><i style="width:<?= $totalTreat > 0 ? min(100, round($totalPaid/$totalTreat*100)) : 100 ?>%"></i></div>
<p><b><?= e(t('total')) ?>:</b> <?= money($totalTreat) ?> · <b><?= e(t('paid')) ?>:</b> <?= money($totalPaid) ?> ·
<b><?= e(t('remaining')) ?>:</b> <?php if ($totalTreat-$totalPaid > 0): ?><span class="pill debt"><?= money($totalTreat-$totalPaid) ?></span><?php else: ?><span class="pill nodebt"><?= e(t('no_debt')) ?></span><?php endif; ?></p>
<details><summary><?= e(t('edit')) ?></summary>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="update">
<label><?= e(t('name')) ?></label><input name="name" value="<?= e($p['name']) ?>" required>
<label><?= e(t('phone')) ?></label><input name="phone" value="<?= e($p['phone']) ?>">
<label><?= e(t('email')) ?></label><input name="email" value="<?= e($p['email']) ?>">
<label><?= e(t('age')) ?></label><input name="age" type="number" value="<?= e($p['age']) ?>">
<label><?= e(t('gender')) ?></label><select name="gender">
<option value="male" <?= $p['gender']==='male'?'selected':'' ?>><?= e(t('male')) ?></option>
<option value="female" <?= $p['gender']==='female'?'selected':'' ?>><?= e(t('female')) ?></option></select>
<label><?= e(t('address')) ?></label><input name="address" value="<?= e($p['address']) ?>">
<label><?= e(t('allergies')) ?></label><input name="allergies" value="<?= e($p['allergies']) ?>">
<label><?= e(t('medical_notes')) ?></label><input name="medical_notes" value="<?= e($p['medical_notes']) ?>">
<button class="btn"><?= e(t('save')) ?></button></form></details></div>

<div class="card"><h3>🦷 <?= e(t('dental_chart')) ?></h3>
<div class="teeth-label"><?= e(t('upper_teeth')) ?> 1–16</div>
<div class="teeth">
<?php for ($n=1;$n<=16;$n++): $st = $teeth[$n] ?? 'healthy'; ?>
<button type="button" class="tooth <?= e($st) ?>" data-patient="<?= $id ?>" data-tooth="<?= $n ?>" data-status="<?= e($st) ?>" title="<?= $n ?> · <?= e(t($st)) ?>"><?= $n ?></button>
<?php endfor; ?></div>
<div class="teeth-label"><?= e(t('lower_teeth')) ?> 17–32</div>
<div class="teeth">
<?php for ($n=17;$n<=32;$n++): $st = $teeth[$n] ?? 'healthy'; ?>
<button type="button" class="tooth <?= e($st) ?>" data-patient="<?= $id ?>" data-tooth="<?= $n ?>" data-status="<?= e($st) ?>" title="<?= $n ?> · <?= e(t($st)) ?>"><?= $n ?></button>
<?php endfor; ?></div>
<div class="legend">
<?php foreach (['healthy'=>'#e5e7eb','caries'=>'#fbbf24','filled'=>'#60a5fa','crown'=>'#facc15','root_canal'=>'#fb7185','implant'=>'#a78bfa','extracted'=>'#374151'] as $k=>$c): ?>
<span><i class="dot" style="background:<?= $c ?>"></i><?= e(t($k)) ?></span><?php endforeach; ?>
</div><p class="muted">👆 <?= e(t('click_tooth')) ?></p></div>
</div>

<div class="grid two" style="margin-top:18px">
<div class="card"><h3>🦷 <?= e(t('treatments_timeline')) ?></h3>
<?php if (!$treatments): ?><?= empty_state('🦷') ?><?php endif; ?>
<table><tr><th><?= e(t('date')) ?></th><th><?= e(t('service')) ?></th><th><?= e(t('tooth')) ?></th><th><?= e(t('price')) ?></th></tr>
<?php foreach ($treatments as $tr): ?><tr><td><?= e(substr($tr['created_at'],0,10)) ?></td><td><?= e($tr['sname'] ?: $tr['description']) ?></td>
<td><?= e($tr['tooth_number']) ?></td><td><?= money($tr['price']) ?></td></tr><?php endforeach; ?></table>
<form method="post" style="margin-top:14px"><?= csrf_field() ?><input type="hidden" name="action" value="treatment">
<label><?= e(t('service')) ?></label><select name="service_id"><option value="">—</option>
<?php foreach ($services as $s): ?><option value="<?= $s['id'] ?>"><?= e($s['name']) ?> — <?= money($s['price']) ?></option><?php endforeach; ?></select>
<label><?= e(t('doctor')) ?></label><select name="doctor_id"><option value="">—</option>
<?php foreach ($doctors as $d): ?><option value="<?= $d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?></select>
<label><?= e(t('tooth')) ?></label><input name="tooth_number" type="number" min="1" max="32">
<label><?= e(t('price')) ?></label><input name="price" type="number" step="any" placeholder="auto">
<label><?= e(t('description')) ?></label><input name="description">
<button class="btn"><?= e(t('add_treatment')) ?></button></form></div>

<div class="card"><h3>💰 <?= e(t('payments')) ?></h3>
<?php if (!$payments): ?><?= empty_state('💰') ?><?php endif; ?>
<table><tr><th><?= e(t('date')) ?></th><th><?= e(t('amount')) ?></th><th><?= e(t('method')) ?></th><th></th></tr>
<?php foreach ($payments as $pay): ?><tr><td><?= e(substr($pay['created_at'],0,10)) ?></td><td><?= money($pay['amount']) ?></td>
<td><?= e(t($pay['method'])) ?></td><td><a class="btn ghost sm" href="receipt-print.php?id=<?= $pay['id'] ?>" target="_blank">🧾 <?= e(t('receipt')) ?></a></td></tr><?php endforeach; ?></table>
<form method="post" style="margin-top:14px"><?= csrf_field() ?><input type="hidden" name="action" value="payment">
<label><?= e(t('amount')) ?></label><input name="amount" type="number" step="any" required>
<label><?= e(t('method')) ?></label><select name="method">
<option value="cash"><?= e(t('cash')) ?></option><option value="card"><?= e(t('card')) ?></option><option value="transfer"><?= e(t('transfer')) ?></option></select>
<label><?= e(t('notes')) ?></label><input name="notes">
<button class="btn"><?= e(t('record_payment')) ?> 💰</button></form></div>
</div>
<div class="grid two" style="margin-top:18px">
<div class="card"><h3>🩻 <?= e(t('uploads')) ?></h3>
<?php if (!$uploads): ?><?= empty_state('🩻') ?><?php endif; ?>
<div class="gallery">
<?php foreach ($uploads as $up): ?>
<figure>
<?php if ($up['kind'] === 'pdf'): ?><a href="upload-view.php?id=<?= $up['id'] ?>" target="_blank"><div class="pdf-thumb">📄</div></a>
<?php else: ?><a href="upload-view.php?id=<?= $up['id'] ?>" target="_blank"><img src="upload-view.php?id=<?= $up['id'] ?>" alt="<?= e($up['original_name']) ?>" loading="lazy"></a><?php endif; ?>
<figcaption><b><?= e($up['original_name']) ?></b><br><span class="muted"><?= e(substr($up['created_at'],0,10)) ?> · <?= e(number_format($up['size_bytes']/1024)) ?> KB</span><br>
<a class="btn ghost sm" href="upload-view.php?id=<?= $up['id'] ?>" target="_blank">👁️ <?= e(t('view')) ?></a>
<?php if (in_array($user['role'], ['owner','doctor'], true)): ?>
<form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="upload_delete">
<input type="hidden" name="upload_id" value="<?= $up['id'] ?>">
<button class="btn red sm" data-confirm="<?= e(t('confirm_delete')) ?>"><?= e(t('delete')) ?></button></form><?php endif; ?>
</figcaption></figure>
<?php endforeach; ?></div>
<form method="post" enctype="multipart/form-data" style="margin-top:14px"><?= csrf_field() ?>
<input type="hidden" name="action" value="upload">
<label><?= e(t('upload_file')) ?></label>
<input type="file" name="file" accept="image/jpeg,image/png,image/webp,image/gif,application/pdf" required>
<p class="muted"><?= e(t('upload_hint')) ?></p>
<button class="btn">⬆️ <?= e(t('upload_file')) ?></button></form></div>

<div class="card"><h3>🗂️ <?= e(t('plans')) ?>
<a class="btn ghost sm" style="float:inline-end" href="plans.php?patient=<?= $id ?>"><?= e(t('view_all')) ?></a></h3>
<?php if (!$patientPlans): ?><?= empty_state('🗂️') ?><?php endif; ?>
<?php foreach ($patientPlans as $plan): $st = plan_stats($plan); ?>
<div style="border-bottom:1px dashed var(--border);padding:10px 0">
<b><?= e($plan['title']) ?></b> <span class="muted"><?= $st['sessions_done'] ?>/<?= $st['sessions_total'] ?> <?= e(t('session')) ?></span>
<div class="balance-bar"><i style="width:<?= $st['progress'] ?>%"></i></div>
<span class="muted"><?= e(t('total_price')) ?> <?= money($plan['total_price']) ?> · <?= e(t('paid')) ?> <?= money($st['paid']) ?> ·
<?= e(t('remaining')) ?> <?= money($st['remaining']) ?></span></div>
<?php endforeach; ?>
<h3 style="margin-top:22px">💊 <?= e(t('prescriptions')) ?>
<a class="btn ghost sm" style="float:inline-end" href="prescriptions.php?patient=<?= $id ?>"><?= e(t('new_prescription')) ?></a></h3>
<?php if (!$patientRx): ?><?= empty_state('💊') ?><?php endif; ?>
<table><tr><th><?= e(t('date')) ?></th><th><?= e(t('doctor')) ?></th><th><?= e(t('diagnosis')) ?></th><th></th></tr>
<?php foreach ($patientRx as $rx): ?><tr><td><?= e(substr($rx['created_at'],0,10)) ?></td><td><?= e($rx['dname']) ?></td>
<td><?= e($rx['diagnosis']) ?></td>
<td><a class="btn ghost sm" target="_blank" href="prescription-print.php?id=<?= $rx['id'] ?>">🖨️ <?= e(t('print')) ?></a></td></tr><?php endforeach; ?>
</table></div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
