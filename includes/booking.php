<?php
require_once __DIR__ . '/db.php';
/** Parse "09:00–17:00" / "09:00-17:00" into [startMin, endMin] or null. */
function parse_hours(string $s): ?array {
    if (!preg_match('/(\d{1,2}):(\d{2})\s*[–—-]\s*(\d{1,2}):(\d{2})/u', $s, $m)) return null;
    $start = (int)$m[1] * 60 + (int)$m[2];
    $end = (int)$m[3] * 60 + (int)$m[4];
    return $end > $start ? [$start, $end] : null;
}
function clinic_hours(?array $doctor = null): array {
    if ($doctor && !empty($doctor['working_hours'])) {
        $h = parse_hours((string)$doctor['working_hours']);
        if ($h) return $h;
    }
    return parse_hours(setting('working_hours', '09:00-17:00')) ?? [9 * 60, 17 * 60];
}
/** Busy intervals [startMin,endMin] for a doctor on a date (pending/approved/completed). */
function busy_intervals(int $clinicId, int $doctorId, string $date, int $excludeApptId = 0): array {
    $rows = all_rows(
        "SELECT a.id, a.appt_time, COALESCE(s.duration_min,30) dur FROM appointments a
         LEFT JOIN services s ON s.id=a.service_id
         WHERE a.clinic_id=? AND a.doctor_id=? AND a.appt_date=?
           AND a.status IN ('pending','approved','completed') AND a.id<>?",
        [$clinicId, $doctorId, $date, $excludeApptId]);
    $out = [];
    foreach ($rows as $r) {
        [$h, $m] = array_map('intval', explode(':', substr((string)$r['appt_time'], 0, 5)));
        $start = $h * 60 + $m;
        $out[] = [$start, $start + max(5, (int)$r['dur'])];
    }
    return $out;
}
function slot_conflicts(int $clinicId, int $doctorId, string $date, string $time, int $durationMin, int $excludeApptId = 0): bool {
    if ($doctorId <= 0) return false;
    [$h, $m] = array_map('intval', explode(':', substr($time, 0, 5)));
    $start = $h * 60 + $m; $end = $start + max(5, $durationMin);
    foreach (busy_intervals($clinicId, $doctorId, $date, $excludeApptId) as [$bs, $be]) {
        if ($start < $be && $bs < $end) return true;
    }
    return false;
}
/** Free start times "HH:MM" for doctor/date given service duration. */
function available_slots(int $clinicId, array $doctor, string $date, int $durationMin): array {
    [$open, $close] = clinic_hours($doctor);
    $step = max(5, (int)setting('slot_minutes', '30'));
    $busy = busy_intervals($clinicId, (int)$doctor['id'], $date);
    $today = date('Y-m-d'); $nowMin = (int)date('H') * 60 + (int)date('i');
    $slots = [];
    for ($t = $open; $t + $durationMin <= $close; $t += $step) {
        if ($date === $today && $t <= $nowMin) continue;
        $free = true;
        foreach ($busy as [$bs, $be]) if ($t < $be && $bs < $t + $durationMin) { $free = false; break; }
        if ($free) $slots[] = sprintf('%02d:%02d', intdiv($t, 60), $t % 60);
    }
    return $slots;
}
