<?php
/** Public online booking (no login). ?clinic=ID selects the clinic (default 1). */
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/telegram.php';
require_once __DIR__ . '/includes/booking.php';
require_once __DIR__ . '/includes/super.php';

$clinicId = max(1, (int)($_GET['clinic'] ?? $_POST['clinic_id'] ?? 1));
$clinic = null;
try { $clinic = one("SELECT * FROM clinics WHERE id=? AND active=1", [$clinicId]); } catch (Throwable $e) {}
if (!$clinic) { $clinicId = 1; $clinic = ['id' => 1, 'name' => setting('clinic_name', 'Mechavision Dental')]; }
$clinicName = $clinic['name'] ?? setting('clinic_name', 'Mechavision Dental');
$doctors = all_rows("SELECT * FROM doctors WHERE clinic_id=? AND active=1 ORDER BY name", [$clinicId]);
$services = all_rows("SELECT * FROM services WHERE clinic_id=? AND active=1 ORDER BY name", [$clinicId]);
$error = ''; $done = false; $doneInfo = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $doctorId = (int)($_POST['doctor_id'] ?? 0);
    $serviceId = (int)($_POST['service_id'] ?? 0);
    $date = $_POST['appt_date'] ?? '';
    $time = $_POST['appt_time'] ?? '';
    // Anti-spam: honeypot (hidden field humans never fill) + rate limit by IP/phone.
    $honeypot = trim($_POST['website'] ?? '');
    try { q("INSERT INTO booking_attempts (ip, phone) VALUES (?,?)", [$ip, $phone]); } catch (Throwable $e) {}
    $ipCount = 0; $phoneCount = 0;
    try {
        $ipCount = (int)one("SELECT COUNT(*) c FROM booking_attempts WHERE ip=? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)", [$ip])['c'];
        $phoneCount = $phone !== '' ? (int)one("SELECT COUNT(*) c FROM booking_attempts WHERE phone=? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)", [$phone])['c'] : 0;
    } catch (Throwable $e) {}
    if (setting('booking_enabled', '1') === '0'
        || in_array($clinic['status'] ?? 'active', ['suspended','archived'], true)
        || !clinic_feature($clinicId, 'booking')) {
        $error = t('booking_closed');
    } elseif ($honeypot !== '' || $ipCount > 10 || $phoneCount > 5) {
        $error = t('too_many_bookings');
    } elseif ($name === '' || $phone === '' || !$doctorId || !$serviceId
              || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}$/', $time)
              || $date < date('Y-m-d')) {
        $error = t('fill_required');
    } else {
        $doctor = one("SELECT * FROM doctors WHERE id=? AND clinic_id=? AND active=1", [$doctorId, $clinicId]);
        $service = one("SELECT * FROM services WHERE id=? AND clinic_id=? AND active=1", [$serviceId, $clinicId]);
        if (!$doctor || !$service) {
            $error = t('fill_required');
        } elseif (!in_array($time, available_slots($clinicId, $doctor, $date, (int)$service['duration_min']), true)
                  || slot_conflicts($clinicId, $doctorId, $date, $time, (int)$service['duration_min'])) {
            $error = t('slot_taken');
        } else {
            // Match patient by phone (digits) inside this clinic, else create.
            $digits = preg_replace('/\D/', '', $phone);
            $patient = null;
            foreach (all_rows("SELECT * FROM patients WHERE clinic_id=? AND phone<>''", [$clinicId]) as $cand) {
                if (preg_replace('/\D/', '', (string)$cand['phone']) === $digits && $digits !== '') { $patient = $cand; break; }
            }
            if (!$patient) {
                q("INSERT INTO patients (clinic_id, name, phone) VALUES (?,?,?)", [$clinicId, $name, $phone]);
                $patient = ['id' => (int)db()->lastInsertId(), 'name' => $name, 'phone' => $phone];
            }
            q("INSERT INTO appointments (clinic_id, patient_id, doctor_id, service_id, appt_date, appt_time, status, notes, source)
               VALUES (?,?,?,?,?,?,'pending',?,'online')",
              [$clinicId, (int)$patient['id'], $doctorId, $serviceId, $date, $time, trim($_POST['notes'] ?? '')]);
            $apptId = (int)db()->lastInsertId();
            log_activity('online_booking', "#$apptId {$patient['name']} $date $time");
            telegram_notify("🌐 <b>Online booking</b>\nClinic: " . e($clinicName) . "\nPatient: {$patient['name']}\nPhone: $phone\nDoctor: {$doctor['name']}\nService: {$service['name']}\nDate: $date $time",
                telegram_appointment_buttons($apptId), null, 'booking', $apptId, $clinicId);
            $done = true;
            $doneInfo = ['doctor' => $doctor['name'], 'service' => $service['name'], 'date' => $date, 'time' => $time];
        }
    }
}
$selDoctor = (int)($_GET['doctor'] ?? ($_POST['doctor_id'] ?? ($doctors[0]['id'] ?? 0)));
$selService = (int)($_GET['service'] ?? ($_POST['service_id'] ?? ($services[0]['id'] ?? 0)));
$selDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'] ?? '') ? $_GET['date'] : date('Y-m-d', strtotime('+1 day'));
$slots = [];
$docRow = null; $svcRow = null;
foreach ($doctors as $d) if ((int)$d['id'] === $selDoctor) $docRow = $d;
foreach ($services as $s) if ((int)$s['id'] === $selService) $svcRow = $s;
if ($docRow && $svcRow) $slots = available_slots($clinicId, $docRow, $selDate, (int)$svcRow['duration_min']);
?>
<!DOCTYPE html><html lang="<?= lang() ?>" dir="<?= dir_attr() ?>"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#0b3b3f">
<title><?= e(t('book_online')) ?> · <?= e($clinicName) ?></title>
<link rel="manifest" href="manifest.json"><link rel="icon" href="assets/icons/icon-192.png">
<link rel="stylesheet" href="assets/css/style.css"></head><body>
<div class="login-wrap" style="align-items:start;padding-top:34px"><div class="card login-card" style="width:min(560px,100%);text-align:start">
  <div style="text-align:center"><div class="eye"></div>
  <div class="logo" style="color:var(--teal)">Mecha<span>vision</span> Dental</div>
  <h2 style="margin:8px 0 2px"><?= e(t('book_online')) ?></h2>
  <p class="muted"><?= e($clinicName) ?> · <?= e(t('book_subtitle')) ?></p>
  <span class="langs"><?php foreach (['ku'=>'کوردی','ar'=>'عربي','en'=>'EN'] as $c=>$n): ?>
    <a href="?lang=<?= $c ?>&clinic=<?= $clinicId ?>" class="<?= lang()===$c?'on':'' ?>"><?= $n ?></a><?php endforeach; ?></span>
  <button class="btn ghost sm" data-theme-toggle style="margin-inline-start:8px">🌙</button></div>

  <?php if ($done): ?>
    <div class="flash" style="margin-top:20px;text-align:center">✅ <?= e(t('booking_received')) ?><br>
    <span class="muted"><?= e(t('booking_pending_note')) ?></span><br><br>
    🦷 <?= e($doneInfo['doctor']) ?> · ✨ <?= e($doneInfo['service']) ?><br>
    📅 <?= e($doneInfo['date']) ?> ⏰ <?= e($doneInfo['time']) ?></div>
  <?php elseif (setting('booking_enabled', '1') === '0'): ?>
    <div class="flash err" style="margin-top:20px"><?= e(t('booking_closed')) ?> 📞 <?= e(setting('clinic_phone')) ?></div>
  <?php else: ?>
    <?php if ($error): ?><div class="flash err" style="margin-top:16px"><?= e($error) ?></div><?php endif; ?>
    <form method="get" id="slotForm" style="margin-top:18px">
      <input type="hidden" name="clinic" value="<?= $clinicId ?>">
      <label><?= e(t('choose_doctor')) ?></label>
      <select name="doctor" onchange="this.form.submit()">
        <?php foreach ($doctors as $d): ?><option value="<?= $d['id'] ?>" <?= $selDoctor===(int)$d['id']?'selected':'' ?>><?= e($d['name']) ?> — <?= e($d['specialty']) ?></option><?php endforeach; ?>
      </select>
      <label><?= e(t('choose_service')) ?></label>
      <select name="service" onchange="this.form.submit()">
        <?php foreach ($services as $s): ?><option value="<?= $s['id'] ?>" <?= $selService===(int)$s['id']?'selected':'' ?>><?= e($s['name']) ?> — <?= money($s['price']) ?></option><?php endforeach; ?>
      </select>
      <label><?= e(t('choose_date')) ?></label>
      <input type="date" name="date" value="<?= e($selDate) ?>" min="<?= date('Y-m-d') ?>" onchange="this.form.submit()">
    </form>
    <form method="post" id="bookForm">
      <?= csrf_field() ?>
      <input type="hidden" name="clinic_id" value="<?= $clinicId ?>">
      <input type="hidden" name="doctor_id" value="<?= $selDoctor ?>">
      <input type="hidden" name="service_id" value="<?= $selService ?>">
      <input type="hidden" name="appt_date" value="<?= e($selDate) ?>">
      <input type="text" name="website" value="" autocomplete="off" tabindex="-1" aria-hidden="true"
             style="position:absolute;left:-9999px;top:-9999px;height:1px;width:1px;opacity:0">
      <label><?= e(t('choose_time')) ?> — <?= e($selDate) ?></label>
      <?php if (!$slots): ?><div class="empty"><span class="big">🕐</span><?= e(t('no_slots')) ?></div>
      <?php else: ?><div class="slots" id="slots">
        <?php foreach ($slots as $slot): ?>
        <label class="slot"><input type="radio" name="appt_time" value="<?= e($slot) ?>" required><span><?= e($slot) ?></span></label>
        <?php endforeach; ?></div><?php endif; ?>
      <label><?= e(t('your_name')) ?></label>
      <input name="name" required autocomplete="name" value="<?= e($_POST['name'] ?? '') ?>">
      <label><?= e(t('your_phone')) ?></label>
      <input name="phone" required autocomplete="tel" inputmode="tel" placeholder="0750 000 0000" value="<?= e($_POST['phone'] ?? '') ?>">
      <label><?= e(t('notes')) ?></label>
      <input name="notes" value="<?= e($_POST['notes'] ?? '') ?>">
      <button class="btn" style="width:100%;justify-content:center;padding:15px;font-size:16px" <?= $slots?'':'disabled' ?>>
        📅 <?= e(t('confirm_booking')) ?></button>
    </form>
  <?php endif; ?>
  <p class="muted" style="text-align:center;margin-top:16px">Mechavision Dental · <?= e(t('tagline')) ?></p>
</div></div>
<script src="assets/js/app.js"></script></body></html>
