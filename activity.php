<?php
require_once __DIR__ . '/includes/functions.php';
require_role(['owner']);
$rows = all_rows("SELECT a.*, u.username FROM activity_log a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 200");
$tg = all_rows("SELECT * FROM telegram_log ORDER BY id DESC LIMIT 50");
$pageTitle = t('activity'); require __DIR__ . '/includes/header.php';
?>
<div class="grid two">
<div class="card"><h3>📜 <?= e(t('activity')) ?></h3><table>
<tr><th><?= e(t('date')) ?></th><th><?= e(t('username')) ?></th><th><?= e(t('actions')) ?></th><th><?= e(t('notes')) ?></th></tr>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['created_at']) ?></td><td><?= e($r['username']) ?></td><td><?= e($r['action']) ?></td><td><?= e($r['details']) ?></td></tr><?php endforeach; ?>
</table><?php if (!$rows): ?><?= empty_state('📜') ?><?php endif; ?></div>
<div class="card"><h3>✈️ <?= e(t('telegram')) ?> — <?= e(t('notifications')) ?></h3><table>
<tr><th><?= e(t('date')) ?></th><th><?= e(t('status')) ?></th><th><?= e(t('notes')) ?></th></tr>
<?php foreach ($tg as $r): ?><tr><td><?= e($r['created_at']) ?></td><td><span class="pill <?= $r['status']==='sent'?'approved':'pending' ?>"><?= e($r['status']) ?></span></td><td><?= e(mb_substr(strip_tags($r['message']),0,90)) ?></td></tr><?php endforeach; ?>
</table><?php if (!$tg): ?><?= empty_state('✈️') ?><?php endif; ?></div></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
