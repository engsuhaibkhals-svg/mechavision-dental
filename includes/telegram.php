<?php
require_once __DIR__ . '/db.php';
/** Build a Bot API payload (pure, testable). */
function telegram_payload(string $chatId, string $text, ?array $inlineKeyboard = null): array {
    $p = ['chat_id' => $chatId, 'text' => $text, 'parse_mode' => 'HTML'];
    if ($inlineKeyboard) $p['reply_markup'] = json_encode(['inline_keyboard' => $inlineKeyboard]);
    return $p;
}
function telegram_configured(): bool {
    return setting('telegram_bot_token') !== '' && setting('telegram_chat_id') !== '';
}
/**
 * Queue/send a notification.
 * - If a bot token is saved in Settings, send directly from PHP (old mode).
 * - If not, the row stays 'pending' and the standalone Python bot pulls it
 *   through api-bot.php and sends it (recommended on InfinityFree, where an
 *   external SQL host is not allowed). Do not configure both modes at once.
 */
function telegram_notify(string $text, ?array $inlineKeyboard = null, ?string $chatId = null,
                         ?string $event = null, ?int $appointmentId = null, ?int $clinicId = null): bool {
    if ($event !== null && setting('tg_notify_' . $event, '1') === '0') return false;
    $token = setting('telegram_bot_token');
    $chat = $chatId ?: setting('telegram_chat_id');
    if ($clinicId === null) {
        $clinicId = function_exists('clinic_id') ? clinic_id() : 1;
    }
    $status = 'pending'; $ok = false;
    if ($token !== '' && $chat !== '' && function_exists('curl_init')) {
        $payload = telegram_payload($chat, $text, $inlineKeyboard);
        $ch = curl_init("https://api.telegram.org/bot{$token}/sendMessage");
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
        $res = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        $ok = ($code === 200);
        $status = $ok ? 'sent' : 'failed';
    }
    try {
        q("INSERT INTO telegram_log (chat_id, message, status, appointment_id, clinic_id, event, sent_at)
           VALUES (?,?,?,?,?,?,?)",
          [$chat, $text, $status, $appointmentId, $clinicId, $event ?? '',
           $status === 'sent' ? date('Y-m-d H:i:s') : null]);
    } catch (Throwable $e) {
        // Pre-upgrade3 database: fall back to the original columns.
        try { q("INSERT INTO telegram_log (chat_id, message, status) VALUES (?,?,?)", [$chat, $text, $status]); }
        catch (Throwable $e2) {}
    }
    return $ok;
}
function telegram_appointment_buttons(int $id): array {
    return [[
        ['text' => '✅ Approve', 'callback_data' => 'approve:' . $id],
        ['text' => '❌ Reject', 'callback_data' => 'reject:' . $id],
    ]];
}
