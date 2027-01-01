<?php
require_once __DIR__ . '/functions.php';
$user = require_login();
$pendingCount = 0;
try { $pendingCount = (int)(one("SELECT COUNT(*) c FROM appointments WHERE status='pending' AND clinic_id=?", [clinic_id()])['c'] ?? 0); } catch (Throwable $e) {}
$page = basename($_SERVER['SCRIPT_NAME']);
$nav = [
 ['dashboard.php','🏠',t('dashboard')],['appointments.php','📅',t('appointments')],
 ['approvals.php','✅',t('approvals')],['patients.php','🧑',t('patients')],
 ['payments.php','💰',t('payments')],['reminders.php','🔔',t('reminders')],['doctors.php','🦷',t('doctors')],
 ['services.php','✨',t('services')],['reports.php','📊',t('reports')],
 ['plans.php','🗂️',t('plans')],['inventory.php','📦',t('inventory')],
 ['prescriptions.php','💊',t('prescriptions')],
 ['users.php','👥',t('users')],['activity.php','📜',t('activity')],
 ['backup.php','💾',t('backup')],['settings.php','⚙️',t('settings')],
];
if (in_array($user['role'] ?? '', ['owner','superadmin'], true)) $nav[] = ['clinics.php','🏥',t('clinics')];
if (($user['role'] ?? '') === 'superadmin') {
    $nav[] = ['super.php','👑',t('super_panel')];
    $nav[] = ['super-clinics.php','🏥',t('all_clinics')];
    $nav[] = ['super-packages.php','📦',t('packages')];
    $nav[] = ['super-usage.php','📈',t('usage_analytics')];
    $nav[] = ['super-users.php','🌐',t('all_users')];
}
$clinicRow = active_clinic();
?>

<!DOCTYPE html><html lang="<?= lang() ?>" dir="<?= dir_attr() ?>"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf" content="<?= csrf() ?>">
<meta name="theme-color" content="#0b3b3f">
<link rel="manifest" href="manifest.json">
<link rel="icon" href="assets/icons/icon-192.png">
<link rel="apple-touch-icon" href="assets/icons/icon-192.png">
<title><?= e(setting('clinic_name','Mechavision Dental')) ?></title>
<link rel="stylesheet" href="assets/css/style.css"></head><body>
<div class="layout">
<aside class="sidebar">
  <div class="logo">Mecha<span>vision</span> Dental<small><?= e($clinicRow['name'] ?? setting('clinic_name','Mechavision Dental')) ?> · <?= e(t('tagline')) ?></small></div>
  <nav class="nav">
  <?php foreach ($nav as [$url,$icon,$label]): ?>
    <a href="<?= $url ?>" class="<?= $page===$url?'active':'' ?><?= str_starts_with($url,'super')?' super-link':'' ?>"><?= $icon ?> <?= e($label) ?>
    <?php if ($url==='approvals.php' && $pendingCount): ?><span class="badge"><?= $pendingCount ?></span><?php endif; ?></a>
  <?php endforeach; ?>
  </nav>
</aside>
<main class="main">
<div class="topbar">
  <div><h1><?= e($pageTitle ?? t('dashboard')) ?></h1><div class="muted"><?= e(t('welcome')) ?>، <?= e($user['full_name']) ?> (<?= e(t($user['role'])) ?>)</div></div>
  <div class="no-print" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
    <button class="btn ghost sm" id="searchOpen" title="Ctrl+K">🔍 <span class="kbd">Ctrl+K</span></button>
    <?php if (in_array($user['role'] ?? '', ['owner','superadmin'], true) && count(all_clinics()) > 1): ?>
    <form method="post" action="clinics.php" style="display:inline"><?= csrf_field() ?>
      <input type="hidden" name="action" value="switch">
      <select name="clinic_id" onchange="this.form.submit()" style="width:auto;margin:0;padding:7px 10px" title="<?= e(t('switch_clinic')) ?>">
      <?php foreach (all_clinics() as $cl): ?><option value="<?= $cl['id'] ?>" <?= clinic_id()===(int)$cl['id']?'selected':'' ?>>🏥 <?= e($cl['name']) ?></option><?php endforeach; ?>
      </select></form>
    <?php endif; ?>
    <span class="langs">
      <?php foreach (['ku'=>'کوردی','ar'=>'عربي','en'=>'EN'] as $c=>$n): ?>
      <a href="?lang=<?= $c ?>" class="<?= lang()===$c?'on':'' ?>"><?= $n ?></a><?php endforeach; ?>
    </span>
    <button class="btn ghost sm" data-theme-toggle>🌙</button>
    <a class="btn ghost sm" href="change-password.php">🔑</a>
    <a class="btn red sm" href="logout.php"><?= e(t('logout')) ?></a>
  </div>
</div>
<?php if (!empty($_SESSION['flash'])): ?><div class="flash"><?= e($_SESSION['flash']) ?></div><?php unset($_SESSION['flash']); endif; ?>
