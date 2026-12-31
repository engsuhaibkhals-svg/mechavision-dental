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
/** Send a notification. If no token configured, logs as pending and returns false. */
function telegram_notify(string $text, ?array $inlineKeyboard = null, ?string $chatId = null, ?string $event = null): bool {
    if ($event !== null && setting('tg_notify_' . $event, '1') === '0') return false;
    $token = setting('telegram_bot_token');
    $chat = $chatId ?: setting('telegram_chat_id');
    $status = 'pending'; $ok = false;
    if ($token !== '' && $chat !== '') {
        $payload = telegram_payload($chat, $text, $inlineKeyboard);
        $ch = curl_init("https://api.telegram.org/bot{$token}/sendMessage");
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
        $res = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        $ok = ($code === 200);
        $status = $ok ? 'sent' : 'failed';
    }
    try { q("INSERT INTO telegram_log (chat_id, message, status) VALUES (?,?,?)", [$chat, $text, $status]); }
    catch (Throwable $e) {}
    return $ok;
}
function telegram_appointment_buttons(int $id): array {
    return [[
        ['text' => '✅ Approve', 'callback_data' => 'approve:' . $id],
        ['text' => '❌ Reject', 'callback_data' => 'reject:' . $id],
    ]];
}
