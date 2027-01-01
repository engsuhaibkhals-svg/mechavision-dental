<?php
/** Stream a patient upload (login + clinic scope). Files are never web-executable. */
require_once __DIR__ . '/includes/functions.php';
require_login(); $cid = clinic_id();
$up = one("SELECT * FROM patient_uploads WHERE id=? AND clinic_id=?", [(int)($_GET['id'] ?? 0), $cid]);
if (!$up) { http_response_code(404); exit('Not found'); }
$path = __DIR__ . '/uploads/patients/' . basename((string)$up['stored_name']);
if (!is_file($path)) { http_response_code(404); exit('File missing'); }
header('Content-Type: ' . ($up['mime'] ?: 'application/octet-stream'));
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="' . rawurlencode((string)$up['original_name']) . '"');
header('X-Content-Type-Options: nosniff');
readfile($path);
