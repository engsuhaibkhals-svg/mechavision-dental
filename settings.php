<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/telegram.php';
require_role(['owner']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach (['clinic_name','clinic_phone','currency','working_hours','telegram_bot_token','telegram_chat_id'] as $k)
        if (isset($_POST[$k])) set_setting($k, trim($_POST[$k]));
    log_activity('settings_changed'); flash(t('saved')); redirect('settings.php');
}
if (isset($_GET['test_telegram'])) {
    $ok = telegram_notify('✅ Mechavision Dental — Telegram test OK');
    flash($ok ? 'Telegram: sent ✅' : 'Telegram: not configured or failed (logged as pending)');
    redirect('settings.php');
}
$webhook = (isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/telegram-webhook.php';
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
<form method="post"><?= csrf_field() ?>
<label><?= e(t('bot_token')) ?></label><input name="telegram_bot_token" value="<?= e(setting('telegram_bot_token')) ?>" autocomplete="off" placeholder="123456:ABC-DEF...">
<label><?= e(t('chat_id')) ?></label><input name="telegram_chat_id" value="<?= e(setting('telegram_chat_id')) ?>" placeholder="-100123456789">
<button class="btn"><?= e(t('save')) ?></button>
<a class="btn ghost" href="?test_telegram=1"><?= e(t('test')) ?></a></form>
<p class="muted" style="margin-top:14px"><b><?= e(t('webhook_url')) ?>:</b><br><code style="word-break:break-all"><?= e($webhook) ?></code></p>
<p class="muted">BotFather → /newbot → copy token → add bot to your group → get chat ID → set webhook:
<code>https://api.telegram.org/bot&lt;TOKEN&gt;/setWebhook?url=<?= e($webhook) ?></code></p></div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
