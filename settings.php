<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/telegram.php';
require_role(['owner']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach (['clinic_name','clinic_phone','currency','working_hours','telegram_bot_token','telegram_chat_id'] as $k)
        if (isset($_POST[$k])) set_setting($k, trim($_POST[$k]));
    if (isset($_POST['tg_toggles'])) {
        foreach (['appointment','approval','patient','payment','receipt'] as $ev)
            set_setting('tg_notify_' . $ev, isset($_POST['tg_notify_' . $ev]) ? '1' : '0');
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
<?php foreach (['appointment'=>'notify_appointment','approval'=>'notify_approval','patient'=>'notify_patient','payment'=>'notify_payment','receipt'=>'notify_receipt'] as $ev=>$key): ?>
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
<?php require __DIR__ . '/includes/footer.php'; ?>
