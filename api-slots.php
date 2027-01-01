<?php
/** Public: available slots JSON. ?clinic=&doctor=&service=&date= */
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/booking.php';
$clinicId = max(1, (int)($_GET['clinic'] ?? 1));
$doctor = one("SELECT * FROM doctors WHERE id=? AND clinic_id=? AND active=1", [(int)($_GET['doctor'] ?? 0), $clinicId]);
$service = one("SELECT * FROM services WHERE id=? AND clinic_id=? AND active=1", [(int)($_GET['service'] ?? 0), $clinicId]);
$date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'] ?? '') ? $_GET['date'] : date('Y-m-d');
if (!$doctor || !$service) json_out(['ok' => false, 'slots' => []], 404);
json_out(['ok' => true, 'date' => $date,
          'slots' => available_slots($clinicId, $doctor, $date, (int)$service['duration_min'])]);
