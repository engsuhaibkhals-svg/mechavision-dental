<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/telegram.php';
require_role(['owner']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach (['clinic_name','clinic_phone','currency','working_hours','telegram_bot_token','telegram_chat_id',
              'slot_minutes','reminder_hour'] as $k)
        if (isset($_POST[$k])) set_setting($k, trim($_POST[$k]));
    if (isset($_POST['tg_toggles'])) {
        foreach (['appointment','approval','patient','payment','receipt','booking','reminder','inventory','reschedule'] as $ev)
            set_setting('tg_notify_' . $ev, isset($_POST['tg_notify_' . $ev]) ? '1' : '0');
    }
    if (isset($_POST['v3_toggles'])) {
        set_setting('booking_enabled', isset($_POST['booking_enabled']) ? '1' : '0');
        set_setting('reminder_enabled', isset($_POST['reminder_enabled']) ? '1' : '0');
    }
    if (isset($_POST['regen_cron'])) set_setting('cron_secret', bin2hex(random_bytes(24)));
    if (isset($_POST['regen_bot_key'])) { set_setting('bot_api_key', 'mvbot_' . bin2hex(random_bytes(24))); log_activity('bot_api_key_regenerated'); }
    if (isset($_POST['telegram_bot_username']))
        set_setting('telegram_bot_username', ltrim(trim($_POST['telegram_bot_username']), '@'));
    if (isset($_POST['gen_link_code'])) {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $code = 'MV-';
        for ($i = 0; $i < 6; $i++) $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        try {
            q("INSERT INTO telegram_link_codes (clinic_id, user_id, code_hash, expires_at)
               VALUES (?,?,?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))",
              [clinic_id(), $_SESSION['uid'] ?? null, hash('sha256', $code)]);
            $_SESSION['link_code'] = $code;
            log_activity('telegram_link_code_created', 'clinic #' . clinic_id());
        } catch (Throwable $e) { flash('upgrade3.sql'); }
    }
    if (isset($_POST['unlink_chat'])) {
        try {
            q("UPDATE telegram_links SET is_active=0 WHERE id=? AND clinic_id=?",
              [(int)$_POST['unlink_chat'], clinic_id()]);
            log_activity('telegram_unlinked', '#' . (int)$_POST['unlink_chat']);
        } catch (Throwable $e) {}
    }
    log_activity('settings_changed'); flash(t('saved')); redirect('settings.php');
}
if (isset($_GET['test_telegram'])) {
    $ok = telegram_notify('✅ Mechavision Dental — Telegram test OK');
    flash($ok ? 'Telegram: sent ✅' : 'Telegram: not configured or failed (logged as pending)');
    redirect('settings.php');
}
$webhook = (isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/telegram-webhook.php';
$tgOn = telegram_configured();
$tgLog = all_rows("SELECT * FROM telegram_log ORDER BY id DESC LIMIT 5");
$botKey = setting('bot_api_key');
$botLastPing = setting('bot_last_ping_' . clinic_id()) ?: setting('bot_last_ping');
$botOnline = $botLastPing !== '' && (time() - strtotime($botLastPing)) < 180;
$apiUrl = (isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST']
        . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/api-bot.php';
$embedConfig = "API_URL=$apiUrl\n"
    . 'BOT_SECRET=' . ($botKey !== '' ? $botKey : 'PRESS_GENERATE_KEY_FIRST') . "\n"
    . "BOT_TOKEN=PASTE_TOKEN_FROM_BOTFATHER\n"
    . "POLL_SECONDS=5";
$linkCode = $_SESSION['link_code'] ?? '';
unset($_SESSION['link_code']);
$botUsername = setting('telegram_bot_username');
$deepLink = ($botUsername !== '' && $linkCode !== '')
    ? 'https://t.me/' . $botUsername . '?start=' . $linkCode : '';
$linkedChats = [];
try { $linkedChats = all_rows("SELECT * FROM telegram_links WHERE clinic_id=? AND is_active=1 ORDER BY linked_at DESC", [clinic_id()]); }
catch (Throwable $e) {}
$pageTitle = t('settings'); require __DIR__ . '/includes/header.php';
?>
<div class="grid two">
<div class="card"><h3>🦷 <?= e(t('clinic_name')) ?></h3>
<form method="post"><?= csrf_field() ?>
<label><?= e(t('clinic_name')) ?></label><input name="clinic_name" value="<?= e(setting('clinic_name','Mechavision Dental')) ?>">
<label><?= e(t('phone')) ?></label><input name="clinic_phone" value="<?= e(setting('clinic_phone')) ?>">
<label><?= e(t('currency')) ?></label><input name="currency" value="<?= e(setting('currency','IQD')) ?>">
<label><?= e(t('working_hours')) ?></label><input name="working_hours" value="<?= e(setting('working_hours','09:00–17:00')) ?>">
<button class="btn"><?= e(t('save')) ?></button></form></div>

<div class="card"><h3>✈️ <?= e(t('telegram')) ?></h3>
<p><span class="status-dot <?= $tgOn?'on':'' ?>"></span><b><?= e(t('bot_status')) ?>:</b>
<span class="pill <?= $tgOn?'approved':'rejected' ?>"><?= e(t($tgOn?'connected':'not_connected')) ?></span></p>
<form method="post"><?= csrf_field() ?>
<label><?= e(t('bot_token')) ?></label><input name="telegram_bot_token" value="<?= e(setting('telegram_bot_token')) ?>" autocomplete="off" placeholder="123456:ABC-DEF...">
<label><?= e(t('chat_id')) ?></label><input name="telegram_chat_id" value="<?= e(setting('telegram_chat_id')) ?>" placeholder="-100123456789">
<button class="btn"><?= e(t('save')) ?></button>
<a class="btn ghost" href="?test_telegram=1">✈️ <?= e(t('send_test')) ?></a></form>

<form method="post" style="margin-top:18px"><?= csrf_field() ?><input type="hidden" name="tg_toggles" value="1">
<h4>🔔 <?= e(t('notifications')) ?></h4>
<?php foreach (['appointment'=>'notify_appointment','approval'=>'notify_approval','patient'=>'notify_patient','payment'=>'notify_payment','receipt'=>'notify_receipt','booking'=>'notify_booking','reminder'=>'notify_reminder','inventory'=>'notify_inventory','reschedule'=>'notify_reschedule'] as $ev=>$key): ?>
<div class="toggle-row"><span><?= e(t($key)) ?></span>
<label class="switch"><input type="checkbox" name="tg_notify_<?= $ev ?>" <?= setting('tg_notify_'.$ev,'1')!=='0'?'checked':'' ?>><i></i></label></div>
<?php endforeach; ?>
<button class="btn sm" style="margin-top:12px"><?= e(t('save')) ?></button></form>
</div>
</div>

<div class="grid two" style="margin-top:18px">
<div class="card"><h3>📖 <?= e(t('setup_guide')) ?></h3>
<div class="steps">
<div class="step"><b class="n">1</b><div>Telegram → <b>@BotFather</b> → <code>/newbot</code> → copy the token</div></div>
<div class="step"><b class="n">2</b><div><?= e(t('step')) ?> 2: add the bot to your clinic group, send a message, get the chat ID</div></div>
<div class="step"><b class="n">3</b><div><?= e(t('step')) ?> 3: paste token + chat ID above and save</div></div>
<div class="step"><b class="n">4</b><div><?= e(t('step')) ?> 4: set the webhook (needs public HTTPS):<br>
<code style="word-break:break-all">https://api.telegram.org/bot&lt;TOKEN&gt;/setWebhook?url=<?= e($webhook) ?></code></div></div>
<div class="step"><b class="n">5</b><div><?= e(t('step')) ?> 5: press “<?= e(t('send_test')) ?>” ✅</div></div>
</div>
<p class="muted" style="margin-top:14px"><b><?= e(t('webhook_url')) ?>:</b><br><code style="word-break:break-all"><?= e($webhook) ?></code></p></div>

<div class="card"><h3>✈️ <?= e(t('notifications')) ?> — <?= e(t('history')) ?></h3>
<?php if (!$tgLog): ?><?= empty_state('✈️') ?><?php endif; ?>
<table><tr><th><?= e(t('date')) ?></th><th><?= e(t('status')) ?></th><th><?= e(t('notes')) ?></th></tr>
<?php foreach ($tgLog as $r): ?><tr><td><?= e($r['created_at']) ?></td>
<td><span class="pill <?= $r['status']==='sent'?'approved':'pending' ?>"><?= e($r['status']) ?></span></td>
<td><?= e(mb_substr(strip_tags($r['message']),0,70)) ?></td></tr><?php endforeach; ?></table></div>
</div>
<div class="grid two" style="margin-top:18px">
<div class="card"><h3>🌐 <?= e(t('booking_page')) ?></h3>
<p class="muted"><code style="word-break:break-all"><?= e((isset($_SERVER['HTTPS'])?'https':'http') . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']),'/') . '/book.php?clinic=' . clinic_id()) ?></code></p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="v3_toggles" value="1">
<div class="toggle-row"><span><?= e(t('booking_enabled')) ?></span>
<label class="switch"><input type="checkbox" name="booking_enabled" <?= setting('booking_enabled','1')!=='0'?'checked':'' ?>><i></i></label></div>
<div class="toggle-row"><span><?= e(t('reminder_enabled')) ?></span>
<label class="switch"><input type="checkbox" name="reminder_enabled" <?= setting('reminder_enabled','1')!=='0'?'checked':'' ?>><i></i></label></div>
<button class="btn sm" style="margin-top:12px"><?= e(t('save')) ?></button></form>
<form method="post" style="margin-top:14px"><?= csrf_field() ?>
<label><?= e(t('slot_minutes')) ?></label><input name="slot_minutes" type="number" min="5" max="240" value="<?= e(setting('slot_minutes','30')) ?>">
<label><?= e(t('reminder_hour')) ?></label><input name="reminder_hour" type="number" min="0" max="23" value="<?= e(setting('reminder_hour','18')) ?>">
<button class="btn sm"><?= e(t('save')) ?></button></form></div>

<div class="card"><h3>🔔 <?= e(t('reminder_settings')) ?> — Cron</h3>
<p class="muted"><b><?= e(t('cron_secret')) ?>:</b><br><code style="word-break:break-all"><?= e(cron_secret()) ?></code></p>
<p class="muted"><b>URL:</b><br><code style="word-break:break-all"><?= e((isset($_SERVER['HTTPS'])?'https':'http') . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']),'/') . '/cron-reminders.php?key=' . cron_secret()) ?></code></p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="regen_cron" value="1">
<button class="btn red sm" data-confirm="<?= e(t('confirm_delete')) ?>">🔑 <?= e(t('regenerate')) ?></button></form>
<p class="muted" style="margin-top:12px">InfinityFree: Control Panel → Cron Jobs → daily at <?= e(setting('reminder_hour','18')) ?>:00 → the URL above.<br>
XAMPP/Windows: Task Scheduler → <code>php cron-reminders.php</code></p></div>
</div>

<div class="card" style="margin-top:18px"><h3>🐍 <?= e(t('bot_python')) ?></h3>
<p class="muted"><?= e(t('bot_python_desc')) ?></p>
<p><span class="status-dot <?= $botOnline?'on':'' ?>"></span><b><?= e(t('bot_status')) ?>:</b>
<span class="pill <?= $botOnline?'approved':'rejected' ?>"><?= e(t($botOnline?'bot_online':'bot_offline')) ?></span>
<span class="muted">· <?= e(t('last_ping')) ?>: <?= e($botLastPing !== '' ? $botLastPing : t('never')) ?></span></p>
<p><b><?= e(t('bot_api_key')) ?>:</b>
<?php if ($botKey !== ''): ?><code style="word-break:break-all"><?= e(substr($botKey,0,14)) ?>…<?= e(substr($botKey,-4)) ?></code>
<?php else: ?><span class="muted">—</span><?php endif; ?></p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="regen_bot_key" value="1">
<button class="btn sm" <?= $botKey!=='' ? 'data-confirm="'.e(t('key_regen_warn')).'"' : '' ?>>🔑 <?= e(t($botKey!==''?'regenerate':'generate_key')) ?></button></form>
<label style="margin-top:16px"><?= e(t('embed_owner_only')) ?></label>
<textarea id="bot-embed" rows="6" readonly dir="ltr" style="font-family:monospace"><?= e($embedConfig) ?></textarea>
<button class="btn ghost sm" type="button" onclick="navigator.clipboard.writeText(document.getElementById('bot-embed').value).then(()=>this.textContent='<?= e(t('copied')) ?>')">📋 <?= e(t('copy')) ?></button>
<div class="steps" style="margin-top:16px">
<div class="step"><b class="n">1</b><div><?= e(t('bot_step1')) ?></div></div>
<div class="step"><b class="n">2</b><div><?= e(t('bot_step2')) ?></div></div>
<div class="step"><b class="n">3</b><div><?= e(t('bot_step3')) ?></div></div>
<div class="step"><b class="n">4</b><div><?= e(t('bot_step4')) ?></div></div>
</div>
<p class="muted" style="margin-top:12px">⚠️ <?= e(t('bot_mode_note')) ?></p>
<hr style="margin:18px 0;opacity:.25">
<p><b>🔗 <?= e(t('bot_one_for_all')) ?></b></p>
<form method="post" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end"><?= csrf_field() ?>
<div style="flex:1;min-width:180px"><label><?= e(t('bot_username')) ?></label>
<input name="telegram_bot_username" value="<?= e($botUsername) ?>" placeholder="MechavisionDentalBot" dir="ltr"></div>
<button class="btn ghost sm"><?= e(t('save')) ?></button></form>
<form method="post" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="gen_link_code" value="1">
<button class="btn sm">🔗 <?= e(t('generate_link_code')) ?></button></form>
<?php if ($linkCode !== ''): ?>
<p style="margin-top:12px"><b><?= e(t('link_code')) ?>:</b>
<code dir="ltr" style="font-size:1.25em;letter-spacing:2px"><?= e($linkCode) ?></code></p>
<p class="muted"><?= e(t('link_how')) ?> <code dir="ltr">/start <?= e($linkCode) ?></code></p>
<?php if ($deepLink !== ''): ?><a class="btn sm" target="_blank" rel="noopener" href="<?= e($deepLink) ?>">✈️ <?= e(t('open_bot')) ?></a><?php endif; ?>
<?php endif; ?>
<h4 style="margin-top:18px">✈️ <?= e(t('linked_accounts')) ?></h4>
<?php if (!$linkedChats): ?><p class="muted"><?= e(t('no_linked')) ?></p><?php endif; ?>
<?php foreach ($linkedChats as $lc): ?>
<div class="toggle-row"><span>✈️ <?= e($lc['telegram_username'] !== '' ? '@'.$lc['telegram_username'] : $lc['chat_id']) ?>
<span class="muted">· <?= e($lc['linked_at']) ?></span></span>
<form method="post"><?= csrf_field() ?><input type="hidden" name="unlink_chat" value="<?= (int)$lc['id'] ?>">
<button class="btn red sm" data-confirm="<?= e(t('confirm_delete')) ?>"><?= e(t('unlink')) ?></button></form></div>
<?php endforeach; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
