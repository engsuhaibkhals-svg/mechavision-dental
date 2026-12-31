<?php
/** Telegram webhook: handles inline Approve/Reject buttons.
 *  Set with: https://api.telegram.org/bot<TOKEN>/setWebhook?url=https://YOUR-SITE/telegram-webhook.php
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/telegram.php';
$update = json_decode(file_get_contents('php://input'), true);
if (!$update) { http_response_code(200); exit('ok'); }
if (!empty($update['callback_query'])) {
    $cb = $update['callback_query'];
    $data = $cb['data'] ?? '';
    $chatId = (string)($cb['message']['chat']['id'] ?? '');
    if (preg_match('/^(approve|reject):(\d+)$/', $data, $m)) {
        $status = $m[1] === 'approve' ? 'approved' : 'rejected';
        $id = (int)$m[2];
        $stmt = q("UPDATE appointments SET status=? WHERE id=? AND status='pending'", [$status, $id]);
        $a = one("SELECT a.*, p.name pname, p.phone FROM appointments a JOIN patients p ON p.id=a.patient_id WHERE a.id=?", [$id]);
        $by = $cb['from']['first_name'] ?? 'Telegram';
        if ($a) {
            q("INSERT INTO activity_log (user_id, action, details) VALUES (NULL,?,?)",
              ['appointment_' . $status . '_telegram', "#$id {$a['pname']} by $by"]);
            telegram_notify(($status==='approved' ? '✅' : '❌') . " Appointment <b>$status</b> by $by\nPatient: {$a['pname']}\nDate: {$a['appt_date']} {$a['appt_time']}", null, $chatId);
        }
        // answerCallbackQuery to stop the loading spinner
        $token = setting('telegram_bot_token');
        if ($token !== '') {
            $ch = curl_init("https://api.telegram.org/bot{$token}/answerCallbackQuery");
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
                CURLOPT_POSTFIELDS => ['callback_query_id' => $cb['id'], 'text' => ucfirst($status)]]);
            curl_exec($ch); curl_close($ch);
        }
    }
}
http_response_code(200); echo 'ok';
