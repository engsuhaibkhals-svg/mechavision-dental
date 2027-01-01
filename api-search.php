<?php
/** Ctrl+K global search (login required, clinic-scoped). ?q= */
require_once __DIR__ . '/includes/functions.php';
require_login();
$q = trim($_GET['q'] ?? '');
if (mb_strlen($q) < 2) json_out(['ok' => true, 'results' => []]);
$cid = clinic_id(); $like = '%' . $q . '%'; $results = [];
foreach (all_rows("SELECT id,name,phone FROM patients WHERE clinic_id=? AND (name LIKE ? OR phone LIKE ?) ORDER BY name LIMIT 6", [$cid, $like, $like]) as $r)
    $results[] = ['type' => 'patient', 'icon' => '🧑', 'label' => $r['name'], 'sub' => $r['phone'], 'url' => 'patient.php?id=' . $r['id']];
foreach (all_rows("SELECT a.id,a.appt_date,a.appt_time,a.status,p.name pname FROM appointments a JOIN patients p ON p.id=a.patient_id
                   WHERE a.clinic_id=? AND p.name LIKE ? ORDER BY a.appt_date DESC LIMIT 5", [$cid, $like]) as $r)
    $results[] = ['type' => 'appointment', 'icon' => '📅', 'label' => $r['pname'],
                  'sub' => $r['appt_date'] . ' ' . substr($r['appt_time'], 0, 5) . ' · ' . t($r['status']),
                  'url' => 'appointments.php?view=day&date=' . $r['appt_date']];
foreach (all_rows("SELECT id,name,specialty FROM doctors WHERE clinic_id=? AND name LIKE ? ORDER BY name LIMIT 4", [$cid, $like]) as $r)
    $results[] = ['type' => 'doctor', 'icon' => '🦷', 'label' => $r['name'], 'sub' => $r['specialty'], 'url' => 'doctors.php'];
foreach (all_rows("SELECT id,name,price FROM services WHERE clinic_id=? AND name LIKE ? ORDER BY name LIMIT 4", [$cid, $like]) as $r)
    $results[] = ['type' => 'service', 'icon' => '✨', 'label' => $r['name'], 'sub' => money($r['price']), 'url' => 'services.php'];
json_out(['ok' => true, 'results' => $results]);
