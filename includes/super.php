<?php
/* ===== v5: Super Admin + packages + usage analytics =====
   One superadmin (Shada) above all clinic owners. Packages are sold to
   clinics; usage is measured from real tables + activity_log. */
require_once __DIR__ . '/functions.php';

function is_super(?array $u = null): bool {
    $u = $u ?? current_user();
    return ($u['role'] ?? '') === 'superadmin';
}
function require_super(): array {
    $u = current_user();
    if (!$u) redirect('login.php');
    if (!is_super($u)) { http_response_code(403); exit('Forbidden — super admin only'); }
    return require_login();
}
/** Random readable temp password, shown once, never stored in plain text. */
function temp_password(): string {
    $alpha = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    $out = '';
    for ($i = 0; $i < 12; $i++) $out .= $alpha[random_int(0, strlen($alpha) - 1)];
    return $out;
}
function show_temp_cred(string $username, string $password, string $clinicName = ''): void {
    $_SESSION['temp_cred'] = ['username' => $username, 'password' => $password, 'clinic' => $clinicName];
}
function temp_cred_card(): string {
    if (empty($_SESSION['temp_cred'])) return '';
    $c = $_SESSION['temp_cred']; unset($_SESSION['temp_cred']); // shown exactly once
    return '<div class="card gold-card"><h3>🔑 ' . e(t('temp_password')) . '</h3>'
        . ($c['clinic'] !== '' ? '<p>🏥 <b>' . e($c['clinic']) . '</b></p>' : '')
        . '<p>' . e(t('username')) . ': <code>' . e($c['username']) . '</code><br>'
        . e(t('password')) . ': <code style="font-size:18px">' . e($c['password']) . '</code></p>'
        . '<p class="muted">⚠️ ' . e(t('temp_password_once')) . '</p></div>';
}
function package_name(?array $p): string {
    if (!$p) return t('no_package');
    $l = lang();
    return $p['name_' . $l] ?: ($p['name_en'] ?: $p['name_ku'] ?: ('#' . $p['id']));
}
/** Effective subscription state: active | trial | expired | none */
function clinic_sub_state(array $c): string {
    if (empty($c['package_id'])) return 'none';
    if (!empty($c['package_end']) && $c['package_end'] < date('Y-m-d')) return 'expired';
    return ($c['package_status'] ?? 'active') === 'trial' ? 'trial' : 'active';
}
function days_remaining(?string $end): ?int {
    if (!$end) return null;
    return (int)floor((strtotime($end) - strtotime(date('Y-m-d'))) / 86400);
}
function sub_pill(array $c): string {
    $st = clinic_sub_state($c);
    $cls = ['active' => 'approved', 'trial' => 'pending', 'expired' => 'rejected', 'none' => ''][ $st ];
    $label = $st === 'none' ? t('no_package') : t($st === 'active' ? 'active' : $st);
    $d = days_remaining($c['package_end'] ?? null);
    if ($d !== null && $st !== 'none') $label .= ' · ' . $d . ' ' . t('days_remaining');
    return '<span class="pill ' . $cls . '">' . e($label) . '</span>';
}
function clinic_status_pill(array $c): string {
    $st = $c['status'] ?? 'active';
    $cls = $st === 'active' ? 'approved' : ($st === 'suspended' ? 'rejected' : 'pending');
    return '<span class="pill ' . $cls . '">' . e(t($st === 'active' ? 'active' : $st)) . '</span>';
}
/** Assign/renew a package to a clinic + history row. $months null = package duration. */
function assign_package(int $clinicId, int $packageId, string $status = 'active', ?int $months = null, string $action = 'assign'): void {
    $p = one("SELECT * FROM packages WHERE id=?", [$packageId]);
    if (!$p) return;
    $months = $months ?: max(1, (int)$p['duration_months']);
    $clinic = one("SELECT * FROM clinics WHERE id=?", [$clinicId]);
    // Renew/extend continues from current end date if still in the future.
    $base = date('Y-m-d');
    if (in_array($action, ['renew', 'extend'], true) && !empty($clinic['package_end'])
        && $clinic['package_end'] >= $base && (int)($clinic['package_id'] ?? 0) === $packageId) {
        $base = $clinic['package_end'];
    }
    $end = date('Y-m-d', strtotime($base . " +{$months} months"));
    q("UPDATE clinics SET package_id=?, package_status=?, package_start=?, package_end=? WHERE id=?",
      [$packageId, $status === 'trial' ? 'trial' : 'active', date('Y-m-d'), $end, $clinicId]);
    try {
        q("INSERT INTO subscription_history (clinic_id, package_id, action, start_date, end_date, price, created_by)
           VALUES (?,?,?,?,?,?,?)",
          [$clinicId, $packageId, $action, date('Y-m-d'), $end, $p['price'], $_SESSION['uid'] ?? null]);
    } catch (Throwable $e) {}
    log_activity('package_' . $action, "clinic #$clinicId package #$packageId until $end");
}
/** Feature gate: no package assigned = everything allowed (legacy clinic). */
function clinic_feature(int $clinicId, string $feature): bool {
    try {
        $c = one("SELECT p.* FROM clinics c LEFT JOIN packages p ON p.id=c.package_id WHERE c.id=?", [$clinicId]);
        if (!$c || empty($c['id'])) return true;
        return !empty($c['feat_' . $feature]);
    } catch (Throwable $e) { return true; }
}
/** Per-clinic usage for the last N days, ranked. Real tables only. */
function usage_ranking(int $days = 30): array {
    $rows = all_rows("SELECT c.id, c.name, c.status, c.package_id, c.package_status, c.package_end,
      (SELECT COUNT(*) FROM users u WHERE u.clinic_id=c.id) users_count,
      (SELECT COUNT(*) FROM patients p WHERE p.clinic_id=c.id) patients_count,
      (SELECT COUNT(*) FROM appointments a WHERE a.clinic_id=c.id AND a.created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)) appts_30,
      (SELECT COUNT(*) FROM appointments a WHERE a.clinic_id=c.id AND a.source='online' AND a.created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)) online_30,
      (SELECT COUNT(*) FROM patients p WHERE p.clinic_id=c.id AND p.created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)) patients_30,
      (SELECT COUNT(*) FROM payments pay WHERE pay.clinic_id=c.id AND pay.created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)) payments_30,
      (SELECT COALESCE(SUM(amount),0) FROM payments pay WHERE pay.clinic_id=c.id AND pay.created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)) revenue_30,
      (SELECT COUNT(*) FROM telegram_log tg WHERE tg.clinic_id=c.id AND tg.status='sent' AND tg.created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)) telegram_30,
      (SELECT COUNT(*) FROM activity_log al JOIN users u2 ON u2.id=al.user_id
         WHERE u2.clinic_id=c.id AND al.action='login' AND al.created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)) logins_30,
      (SELECT COUNT(DISTINCT al.user_id) FROM activity_log al JOIN users u3 ON u3.id=al.user_id
         WHERE u3.clinic_id=c.id AND al.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)) active_users_7,
      (SELECT COUNT(DISTINCT al.user_id) FROM activity_log al JOIN users u4 ON u4.id=al.user_id
         WHERE u4.clinic_id=c.id AND al.created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)) active_users_30,
      (SELECT MAX(al.created_at) FROM activity_log al JOIN users u5 ON u5.id=al.user_id WHERE u5.clinic_id=c.id) last_activity
      FROM clinics c WHERE c.status<>'archived' ORDER BY c.id",
      [$days, $days, $days, $days, $days, $days, $days, $days]);
    foreach ($rows as &$r) {
        $r['score'] = (int)$r['logins_30'] * 2 + (int)$r['appts_30'] * 3 + (int)$r['patients_30'] * 2
                    + (int)$r['payments_30'] * 2 + (int)$r['telegram_30'] + (int)$r['online_30'] * 2;
    }
    usort($rows, fn($a, $b) => $b['score'] <=> $a['score']);
    return $rows;
}
function csv_download(string $filename, array $header, array $rows): void {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . $filename);
    echo "\xEF\xBB\xBF"; // Excel utf8
    $out = fopen('php://output', 'w');
    fputcsv($out, $header);
    foreach ($rows as $r) fputcsv($out, $r);
    fclose($out);
    exit;
}
function super_nav_html(string $page): string {
    $items = [['super.php','👑',t('super_dashboard')],['super-clinics.php','🏥',t('all_clinics')],
              ['super-packages.php','📦',t('packages')],['super-usage.php','📈',t('usage_analytics')],
              ['super-users.php','👥',t('all_users')]];
    $h = '<div class="quick no-print" style="margin-bottom:18px">';
    foreach ($items as [$url,$icon,$label]) {
        $h .= '<a href="' . $url . '"' . ($page === $url ? ' class="red"' : '') . '>' . $icon . ' ' . e($label) . '</a>';
    }
    return $h . '</div>';
}
