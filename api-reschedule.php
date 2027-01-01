<?php
/** Drag & drop rescheduling (login + CSRF, clinic-scoped, conflict-checked). */
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/telegram.php';
require_once __DIR__ . '/includes/booking.php';
require_login(); csrf_check();
$id = (int)($_POST['id'] ?? 0);
$date = $_POST['date'] ?? '';
$time = $_POST['time'] ?? '';
$cid = clinic_id();
$a = one("SELECT a.*, p.name pname, COALESCE(s.duration_min,30) dur FROM appointments a
          JOIN patients p ON p.id=a.patient_id LEFT JOIN services s ON s.id=a.service_id
          WHERE a.id=? AND a.clinic_id=?", [$id, $cid]);
if (!$a) json_out(['ok' => false, 'message' => t('no_results')], 404);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) json_out(['ok' => false, 'message' => t('fill_required')], 422);
if ($time === '') $time = substr((string)$a['appt_time'], 0, 5);
if (!preg_match('/^\d{2}:\d{2}$/', $time)) json_out(['ok' => false, 'message' => t('fill_required')], 422);
if (!in_array($a['status'], ['pending', 'approved'], true))
    json_out(['ok' => false, 'message' => t('reschedule_conflict')], 409);
if ((int)$a['doctor_id'] > 0 && slot_conflicts($cid, (int)$a['doctor_id'], $date, $time, (int)$a['dur'], $id))
    json_out(['ok' => false, 'message' => t('reschedule_conflict')], 409);
q("UPDATE appointments SET appt_date=?, appt_time=? WHERE id=? AND clinic_id=?", [$date, $time, $id, $cid]);
log_activity('appointment_rescheduled', "#$id {$a['pname']} {$a['appt_date']} {$a['appt_time']} -> $date $time");
telegram_notify("🔀 <b>Appointment rescheduled</b>\nPatient: {$a['pname']}\nFrom: {$a['appt_date']} " . substr($a['appt_time'], 0, 5) . "\nTo: $date $time",
    null, null, 'reschedule');
json_out(['ok' => true, 'message' => t('rescheduled'), 'date' => $date, 'time' => $time]);
