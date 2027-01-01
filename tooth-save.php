<?php
require_once __DIR__ . '/includes/functions.php';
require_login(); csrf_check(); $cid = clinic_id();
$allowed = ['healthy','caries','filled','crown','root_canal','implant','extracted','missing'];
$status = $_POST['status'] ?? 'healthy';
if (!in_array($status, $allowed, true)) { http_response_code(422); exit('bad status'); }
if (!one("SELECT id FROM patients WHERE id=? AND clinic_id=?", [(int)$_POST['patient_id'], $cid])) { http_response_code(404); exit('not found'); }
q("INSERT INTO tooth_chart (clinic_id, patient_id, tooth_number, status) VALUES (?,?,?,?)
   ON DUPLICATE KEY UPDATE status=VALUES(status)",
  [$cid, (int)$_POST['patient_id'], (int)$_POST['tooth'], $status]);
log_activity('tooth_updated', "patient {$_POST['patient_id']} tooth {$_POST['tooth']} $status");
header('Content-Type: application/json'); echo json_encode(['ok' => true, 'status' => $status]);
