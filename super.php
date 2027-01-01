<?php
require_once __DIR__ . '/includes/super.php';
$user = require_super();
$one = fn($sql, $p = []) => (float)(one($sql, $p)['v'] ?? 0);
$stats = [
 [t('total_clinics'), (int)$one("SELECT COUNT(*) v FROM clinics WHERE status<>'archived'"), '🏥'],
 [t('total_users'), (int)$one("SELECT COUNT(*) v FROM users"), '👥'],
 [t('total_patients'), (int)$one("SELECT COUNT(*) v FROM patients"), '🧑'],
 [t('appointments'), (int)$one("SELECT COUNT(*) v FROM appointments"), '📅'],
 [t('revenue_month_all'), money($one("SELECT COALESCE(SUM(amount),0) v FROM payments WHERE DATE_FORMAT(created_at,'%Y-%m')=DATE_FORMAT(NOW(),'%Y-%m')")), '💰'],
 [t('platform_revenue'), money($one("SELECT COALESCE(SUM(amount),0) v FROM payments")), '👑'],
 [t('trial_clinics'), (int)$one("SELECT COUNT(*) v FROM clinics WHERE package_status='trial' AND package_id IS NOT NULL AND (package_end IS NULL OR package_end>=CURDATE()) AND status='active'"), '🧪'],
 [t('suspended_clinics'), (int)$one("SELECT COUNT(*) v FROM clinics WHERE status='suspended'"), '⛔'],
 [t('new_clinics_30'), (int)$one("SELECT COUNT(*) v FROM clinics WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"), '🆕'],
 [t('new_patients_30'), (int)$one("SELECT COUNT(*) v FROM patients WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"), '🧑'],
 [t('appts_30'), (int)$one("SELECT COUNT(*) v FROM appointments WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"), '📈'],
 [t('linked_chats'), (int)$one("SELECT COUNT(*) v FROM telegram_links WHERE is_active=1"), '✈️'],
];
$ranking = usage_ranking(30);
$topClinics = array_slice($ranking, 0, 5);
$maxScore = max(1, ...array_map(fn($r) => (int)$r['score'], $topClinics ?: [['score' => 1]]));
$topUsers = all_rows("SELECT u.username, u.full_name, u.role, u.last_login, u.login_count, c.name clinic_name,
    (SELECT COUNT(*) FROM activity_log al WHERE al.user_id=u.id AND al.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) acts_30
  FROM users u LEFT JOIN clinics c ON c.id=u.clinic_id ORDER BY acts_30 DESC, u.login_count DESC LIMIT 8");
$growth = all_rows("SELECT DATE(created_at) d, COUNT(*) c FROM appointments
  WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY) GROUP BY DATE(created_at) ORDER BY d");
$maxGrowth = max(1, ...array_map(fn($r) => (int)$r['c'], $growth ?: [['c' => 1]]));
$pkgDist = all_rows("SELECT p.*, (SELECT COUNT(*) FROM clinics c WHERE c.package_id=p.id AND c.status<>'archived') clinics_count
  FROM packages p ORDER BY p.sort, p.id");
$noPkg = (int)$one("SELECT COUNT(*) v FROM clinics WHERE package_id IS NULL AND status<>'archived'");
$expiring = all_rows("SELECT c.*, p.name_ku, p.name_ar, p.name_en FROM clinics c LEFT JOIN packages p ON p.id=c.package_id
  WHERE c.package_id IS NOT NULL AND c.package_end IS NOT NULL AND c.status='active'
    AND c.package_end <= DATE_ADD(CURDATE(), INTERVAL 14 DAY) ORDER BY c.package_end");
$inactive = array_values(array_filter($ranking, fn($r) =>
    empty($r['last_activity']) || strtotime($r['last_activity']) < strtotime('-14 days')));
$recent = all_rows("SELECT al.*, u.username, c.name clinic_name FROM activity_log al
  LEFT JOIN users u ON u.id=al.user_id LEFT JOIN clinics c ON c.id=al.clinic_id
  ORDER BY al.id DESC LIMIT 15");
$botPing = setting('bot_last_ping');
$botOnline = $botPing !== '' && strtotime($botPing) > time() - 180;
$linksPerClinic = all_rows("SELECT c.name, COUNT(tl.id) chats FROM clinics c
  LEFT JOIN telegram_links tl ON tl.clinic_id=c.id AND tl.is_active=1
  WHERE c.status<>'archived' GROUP BY c.id ORDER BY chats DESC, c.id");
$dbSize = 0; $tableCount = 0; $mysqlVer = '';
try {
    $r = one("SELECT COALESCE(SUM(data_length+index_length),0) v, COUNT(*) c FROM information_schema.tables WHERE table_schema=DATABASE()");
    $dbSize = (float)$r['v']; $tableCount = (int)$r['c'];
    $mysqlVer = (string)(one("SELECT VERSION() v")['v'] ?? '');
} catch (Throwable $e) {}
$pageTitle = '👑 ' . t('super_dashboard'); require __DIR__ . '/includes/header.php';
?>
<?= super_nav_html('super.php') ?>
<?= temp_cred_card() ?>
<div class="grid stats">
<?php foreach ($stats as [$lbl,$num,$icon]): ?>
<div class="card stat gold"><div class="icon"><?= $icon ?></div><div class="num"><?= e($num) ?></div><div class="lbl"><?= e($lbl) ?></div></div>
<?php endforeach; ?>
</div>
<div class="grid two" style="margin-top:18px">
<div class="card"><h3>🏆 <?= e(t('top_clinics')) ?> — <?= e(t('who_uses_most')) ?>
<a class="btn ghost sm" style="float:inline-end" href="super-usage.php"><?= e(t('view_all')) ?></a></h3>
<?php foreach ($topClinics as $i => $r): ?>
<div class="bar-row"><span><?= $i + 1 ?>. <?= e($r['name']) ?></span>
<div class="bar"><i style="width:<?= round($r['score'] / $maxScore * 100) ?>%"></i></div>
<b><?= (int)$r['score'] ?></b></div>
<?php endforeach; ?><?php if (!$topClinics): ?><?= empty_state('🏥') ?><?php endif; ?></div>
<div class="card"><h3>👑 <?= e(t('top_users')) ?></h3>
<table><tr><th><?= e(t('username')) ?></th><th><?= e(t('clinic')) ?></th><th><?= e(t('login_count')) ?></th><th><?= e(t('last_login')) ?></th></tr>
<?php foreach ($topUsers as $u): ?><tr>
<td><span class="row-flex"><span class="avatar"><?= e(avatar_initials($u['full_name'])) ?></span><?= e($u['username']) ?></span></td>
<td>🏥 <?= e($u['clinic_name']) ?></td><td><?= (int)$u['login_count'] ?></td>
<td><?= e($u['last_login'] ?: t('never')) ?></td></tr><?php endforeach; ?></table></div>
</div>
<div class="grid two" style="margin-top:18px">
<div class="card"><h3>📈 <?= e(t('growth_30')) ?> (<?= e(t('appointments')) ?>)</h3>
<?php foreach ($growth as $r): ?>
<div class="bar-row"><span><?= e(date('d/m', strtotime($r['d']))) ?></span>
<div class="bar"><i style="width:<?= round($r['c'] / $maxGrowth * 100) ?>%"></i></div><b><?= (int)$r['c'] ?></b></div>
<?php endforeach; ?><?php if (!$growth): ?><?= empty_state('📈') ?><?php endif; ?></div>
<div class="card"><h3>📦 <?= e(t('package_distribution')) ?>
<a class="btn ghost sm" style="float:inline-end" href="super-packages.php"><?= e(t('packages')) ?></a></h3>
<table><tr><th><?= e(t('package')) ?></th><th><?= e(t('price')) ?></th><th><?= e(t('clinics')) ?></th></tr>
<?php foreach ($pkgDist as $p): ?><tr><td>📦 <?= e(package_name($p)) ?></td>
<td><?= money($p['price']) ?></td><td><?= (int)$p['clinics_count'] ?></td></tr><?php endforeach; ?>
<tr><td><?= e(t('no_package')) ?></td><td>—</td><td><?= $noPkg ?></td></tr></table>
<p class="muted"><?= e(t('example_prices_note')) ?></p></div>
</div>
<div class="grid two" style="margin-top:18px">
<div class="card"><h3>⏰ <?= e(t('expiring_soon')) ?> (≤14 <?= e(t('days_remaining')) ?>)</h3>
<?php foreach ($expiring as $c): ?>
<div class="tl-item"><span style="font-size:20px">🏥</span>
<div style="flex:1"><b><?= e($c['name']) ?></b><br><span class="muted">📦 <?= e(package_name($c)) ?> · <?= e($c['package_end']) ?></span></div>
<?= sub_pill($c) ?></div><?php endforeach; ?>
<?php if (!$expiring): ?><?= empty_state('⏰') ?><?php endif; ?></div>
<div class="card"><h3>😴 <?= e(t('inactive_clinics')) ?> (14+)</h3>
<?php foreach ($inactive as $r): ?>
<div class="tl-item"><span style="font-size:20px">🏥</span>
<div style="flex:1"><b><?= e($r['name']) ?></b><br><span class="muted"><?= e(t('last_activity')) ?>: <?= e($r['last_activity'] ?: t('never')) ?></span></div></div>
<?php endforeach; ?><?php if (!$inactive): ?><?= empty_state('✅') ?><?php endif; ?></div>
</div>
<div class="grid two" style="margin-top:18px">
<div class="card"><h3>✈️ <?= e(t('bot_status_platform')) ?></h3>
<p><span class="status-dot <?= $botOnline ? 'on' : '' ?>"></span>
<b><?= e(t($botOnline ? 'bot_online' : 'bot_offline')) ?></b>
<span class="muted">· <?= e(t('last_ping')) ?>: <?= e($botPing ?: t('never')) ?></span></p>
<table><tr><th><?= e(t('clinic')) ?></th><th><?= e(t('linked_chats')) ?></th></tr>
<?php foreach ($linksPerClinic as $r): ?><tr><td>🏥 <?= e($r['name']) ?></td><td><?= (int)$r['chats'] ?></td></tr><?php endforeach; ?>
</table></div>
<div class="card"><h3>🖥️ <?= e(t('system_info')) ?></h3>
<table>
<tr><td>PHP</td><td><b><?= e(PHP_VERSION) ?></b></td></tr>
<tr><td>MySQL / MariaDB</td><td><b><?= e($mysqlVer) ?></b></td></tr>
<tr><td><?= e(t('db_size')) ?></td><td><b><?= number_format($dbSize / 1048576, 2) ?> MB</b></td></tr>
<tr><td><?= e(t('tables_count')) ?></td><td><b><?= $tableCount ?></b></td></tr>
</table>
<p style="margin-top:12px"><a class="btn" href="backup.php">💾 <?= e(t('backup')) ?></a>
<a class="btn ghost" href="super-clinics.php?export=csv">⬇️ <?= e(t('export_csv')) ?></a></p></div>
</div>
<div class="card" style="margin-top:18px"><h3>📜 <?= e(t('recent_activity')) ?></h3>
<table><tr><th><?= e(t('date')) ?></th><th><?= e(t('username')) ?></th><th><?= e(t('clinic')) ?></th><th><?= e(t('actions')) ?></th><th><?= e(t('notes')) ?></th></tr>
<?php foreach ($recent as $r): ?><tr><td><?= e($r['created_at']) ?></td><td><?= e($r['username']) ?></td>
<td><?= e($r['clinic_name']) ?></td><td><?= e($r['action']) ?></td><td><?= e($r['details']) ?></td></tr><?php endforeach; ?>
</table><?php if (!$recent): ?><?= empty_state('📜') ?><?php endif; ?></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
