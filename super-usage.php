<?php
require_once __DIR__ . '/includes/super.php';
$user = require_super();
$days = in_array((int)($_GET['days'] ?? 30), [7, 30, 90], true) ? (int)($_GET['days'] ?? 30) : 30;
$ranking = usage_ranking($days);

if (isset($_GET['export'])) {
    $rows = [];
    foreach ($ranking as $i => $r) {
        $rows[] = [$i + 1, $r['name'], $r['status'], $r['score'], $r['logins_30'], $r['appts_30'],
            $r['patients_30'], $r['payments_30'], $r['revenue_30'], $r['telegram_30'], $r['online_30'],
            $r['active_users_7'], $r['active_users_30'], $r['users_count'], $r['patients_count'], $r['last_activity']];
    }
    csv_download('usage-' . $days . 'd-' . date('Ymd') . '.csv',
        ['Rank','Clinic','Status','Score','Logins','Appointments','Patients added','Payments','Revenue',
         'Telegram sent','Online bookings','Active users 7d','Active users period','Users','Patients','Last activity'], $rows);
}

$maxScore = max(1, ...array_map(fn($r) => (int)$r['score'], $ranking ?: [['score' => 1]]));
$totals = [
 [t('total_clinics'), count($ranking), '🏥'],
 [t('logins_30'), array_sum(array_column($ranking, 'logins_30')), '🔑'],
 [t('appts_created_30'), array_sum(array_column($ranking, 'appts_30')), '📅'],
 [t('patients_added_30'), array_sum(array_column($ranking, 'patients_30')), '🧑'],
 [t('payments_30'), array_sum(array_column($ranking, 'payments_30')), '💰'],
 [t('telegram_sent_30'), array_sum(array_column($ranking, 'telegram_30')), '✈️'],
 [t('online_bookings_30'), array_sum(array_column($ranking, 'online_30')), '🌐'],
];
$topUsers = all_rows("SELECT u.username, u.full_name, u.role, u.last_login, u.login_count, c.name clinic_name,
    (SELECT COUNT(*) FROM activity_log al WHERE al.user_id=u.id AND al.created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)) acts
  FROM users u LEFT JOIN clinics c ON c.id=u.clinic_id ORDER BY acts DESC, u.login_count DESC LIMIT 15", [$days]);
$pageTitle = '👑 ' . t('usage_analytics'); require __DIR__ . '/includes/header.php';
?>
<?= super_nav_html('super-usage.php') ?>
<div class="card" style="margin-bottom:18px">
<form method="get" class="filters">
  <select name="days" style="max-width:160px" onchange="this.form.submit()">
    <?php foreach ([7, 30, 90] as $d): ?>
    <option value="<?= $d ?>" <?= $days === $d ? 'selected' : '' ?>><?= $d ?> <?= e(t('days_remaining')) ?></option>
    <?php endforeach; ?>
  </select>
  <a class="btn ghost sm" href="?export=csv&days=<?= $days ?>">⬇️ <?= e(t('export_csv')) ?></a>
</form></div>
<div class="grid stats">
<?php foreach ($totals as [$lbl,$num,$icon]): ?>
<div class="card stat gold"><div class="icon"><?= $icon ?></div><div class="num"><?= e($num) ?></div><div class="lbl"><?= e($lbl) ?></div></div>
<?php endforeach; ?>
</div>
<div class="card" style="margin-top:18px"><h3>🏆 <?= e(t('who_uses_most')) ?> — <?= e(t('top_clinics')) ?></h3>
<?php foreach ($ranking as $i => $r): ?>
<div class="bar-row"><span><?= $i + 1 ?>. <?= e($r['name']) ?></span>
<div class="bar"><i style="width:<?= round($r['score'] / $maxScore * 100) ?>%"></i></div>
<b><?= (int)$r['score'] ?></b></div>
<?php endforeach; ?><?php if (!$ranking): ?><?= empty_state('📈') ?><?php endif; ?></div>
<div class="card" style="margin-top:18px"><h3>📈 <?= e(t('usage_analytics')) ?></h3>
<table>
<tr><th><?= e(t('rank')) ?></th><th><?= e(t('clinic')) ?></th><th><?= e(t('usage_score')) ?></th>
<th><?= e(t('logins_30')) ?></th><th><?= e(t('appts_created_30')) ?></th><th><?= e(t('patients_added_30')) ?></th>
<th><?= e(t('payments_30')) ?></th><th><?= e(t('revenue_month_clinic')) ?></th><th><?= e(t('telegram_sent_30')) ?></th>
<th><?= e(t('online_bookings_30')) ?></th><th><?= e(t('active_users_7')) ?></th><th><?= e(t('active_users_30')) ?></th>
<th><?= e(t('last_activity')) ?></th></tr>
<?php foreach ($ranking as $i => $r): ?><tr>
<td><b><?= $i + 1 ?></b></td><td>🏥 <?= e($r['name']) ?></td><td><b><?= (int)$r['score'] ?></b></td>
<td><?= (int)$r['logins_30'] ?></td><td><?= (int)$r['appts_30'] ?></td><td><?= (int)$r['patients_30'] ?></td>
<td><?= (int)$r['payments_30'] ?></td><td><?= money($r['revenue_30']) ?></td><td><?= (int)$r['telegram_30'] ?></td>
<td><?= (int)$r['online_30'] ?></td><td><?= (int)$r['active_users_7'] ?></td><td><?= (int)$r['active_users_30'] ?></td>
<td><?= e($r['last_activity'] ?: t('never')) ?></td></tr><?php endforeach; ?>
</table></div>
<div class="card" style="margin-top:18px"><h3>👑 <?= e(t('top_users')) ?></h3>
<table><tr><th><?= e(t('rank')) ?></th><th><?= e(t('username')) ?></th><th><?= e(t('clinic')) ?></th>
<th><?= e(t('role')) ?></th><th><?= e(t('login_count')) ?></th><th><?= e(t('last_login')) ?></th><th><?= e(t('usage_score')) ?></th></tr>
<?php foreach ($topUsers as $i => $u): ?><tr>
<td><b><?= $i + 1 ?></b></td>
<td><span class="row-flex"><span class="avatar"><?= e(avatar_initials($u['full_name'])) ?></span><?= e($u['username']) ?></span></td>
<td>🏥 <?= e($u['clinic_name']) ?></td><td><span class="pill <?= $u['role'] === 'superadmin' ? 'gold' : 'approved' ?>"><?= e(t($u['role'])) ?></span></td>
<td><?= (int)$u['login_count'] ?></td><td><?= e($u['last_login'] ?: t('never')) ?></td><td><b><?= (int)$u['acts'] ?></b></td>
</tr><?php endforeach; ?></table></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
