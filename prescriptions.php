<?php
require_once __DIR__ . '/includes/functions.php';
$user = require_login(); $cid = clinic_id();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'create') {
        $pid = (int)$_POST['patient_id'];
        $p = one("SELECT id FROM patients WHERE id=? AND clinic_id=?", [$pid, $cid]);
        $meds = $_POST['medicine'] ?? [];
        if ($p && is_array($meds)) {
            q("INSERT INTO prescriptions (clinic_id, patient_id, doctor_id, diagnosis, notes, created_by) VALUES (?,?,?,?,?,?)",
              [$cid, $pid, (int)$_POST['doctor_id'] ?: null, trim($_POST['diagnosis'] ?? ''),
               trim($_POST['notes'] ?? ''), $user['id']]);
            $rxId = (int)db()->lastInsertId();
            foreach ($meds as $i => $med) {
                if (trim((string)$med) === '') continue;
                q("INSERT INTO prescription_items (prescription_id, medicine, dosage, frequency, duration, notes) VALUES (?,?,?,?,?,?)",
                  [$rxId, trim($med), trim($_POST['dosage'][$i] ?? ''), trim($_POST['frequency'][$i] ?? ''),
                   trim($_POST['duration'][$i] ?? ''), trim($_POST['item_notes'][$i] ?? '')]);
            }
            log_activity('prescription_created', "#$rxId patient $pid"); flash(t('saved'));
            redirect('prescription-print.php?id=' . $rxId);
        }
    }
    if (($_POST['action'] ?? '') === 'delete') {
        q("DELETE FROM prescriptions WHERE id=? AND clinic_id=?", [(int)$_POST['id'], $cid]);
        flash(t('deleted'));
    }
    redirect('prescriptions.php');
}
$fPatient = (int)($_GET['patient'] ?? 0);
$rows = all_rows("SELECT rx.*, p.name pname, d.name dname,
                  (SELECT COUNT(*) FROM prescription_items WHERE prescription_id=rx.id) items
                  FROM prescriptions rx JOIN patients p ON p.id=rx.patient_id
                  LEFT JOIN doctors d ON d.id=rx.doctor_id
                  WHERE rx.clinic_id=?" . ($fPatient ? " AND rx.patient_id=?" : "") . " ORDER BY rx.id DESC LIMIT 100",
                 $fPatient ? [$cid, $fPatient] : [$cid]);
$patients = all_rows("SELECT id,name FROM patients WHERE clinic_id=? ORDER BY name", [$cid]);
$doctors = all_rows("SELECT id,name FROM doctors WHERE clinic_id=? AND active=1 ORDER BY name", [$cid]);
$pageTitle = t('prescriptions'); require __DIR__ . '/includes/header.php';
?>
<div class="card"><h3>💊 <?= e(t('new_prescription')) ?></h3>
<form method="post" id="rxForm"><?= csrf_field() ?><input type="hidden" name="action" value="create">
<div class="grid two">
<div><label><?= e(t('patient')) ?></label><select name="patient_id" required>
<?php foreach ($patients as $p): ?><option value="<?= $p['id'] ?>" <?= $fPatient===(int)$p['id']?'selected':'' ?>><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
<div><label><?= e(t('doctor')) ?></label><select name="doctor_id"><option value="">—</option>
<?php foreach ($doctors as $d): ?><option value="<?= $d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?></select></div>
<div><label><?= e(t('diagnosis')) ?></label><input name="diagnosis"></div>
<div><label><?= e(t('notes')) ?></label><input name="notes"></div></div>
<div id="rxItems">
<div class="grid rx-row" style="grid-template-columns:2fr 1fr 1fr 1fr">
<div><label><?= e(t('medicine')) ?></label><input name="medicine[]" required placeholder="Amoxicillin 500mg"></div>
<div><label><?= e(t('dosage')) ?></label><input name="dosage[]" placeholder="1 cap"></div>
<div><label><?= e(t('frequency')) ?></label><input name="frequency[]" placeholder="3x / day"></div>
<div><label><?= e(t('duration_days')) ?></label><input name="duration[]" placeholder="5 days"></div></div>
</div>
<button type="button" class="btn ghost sm" id="rxAdd" style="margin:6px 0 14px">➕ <?= e(t('add_medicine')) ?></button><br>
<button class="btn">💊 <?= e(t('save')) ?> + 🖨️ <?= e(t('print')) ?></button></form></div>
<script>
document.getElementById('rxAdd').addEventListener('click',function(){
  var row=document.querySelector('.rx-row').cloneNode(true);
  row.querySelectorAll('input').forEach(function(i){i.value='';i.removeAttribute('required');});
  document.getElementById('rxItems').appendChild(row);
});
</script>
<div class="card" style="margin-top:18px"><h3>💊 <?= e(t('prescriptions')) ?></h3>
<table><tr><th>#</th><th><?= e(t('date')) ?></th><th><?= e(t('patient')) ?></th><th><?= e(t('doctor')) ?></th>
<th><?= e(t('diagnosis')) ?></th><th><?= e(t('medicine')) ?></th><th></th></tr>
<?php foreach ($rows as $r): ?><tr><td><?= $r['id'] ?></td><td><?= e(substr($r['created_at'],0,10)) ?></td>
<td><a href="patient.php?id=<?= $r['patient_id'] ?>"><?= e($r['pname']) ?></a></td><td><?= e($r['dname']) ?></td>
<td><?= e($r['diagnosis']) ?></td><td><?= (int)$r['items'] ?></td>
<td style="white-space:nowrap"><a class="btn ghost sm" target="_blank" href="prescription-print.php?id=<?= $r['id'] ?>">🖨️ <?= e(t('print')) ?></a>
<form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete">
<input type="hidden" name="id" value="<?= $r['id'] ?>">
<button class="btn red sm" data-confirm="<?= e(t('confirm_delete')) ?>"><?= e(t('delete')) ?></button></form></td></tr>
<?php endforeach; ?></table>
<?php if (!$rows): ?><?= empty_state('💊') ?><?php endif; ?></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
