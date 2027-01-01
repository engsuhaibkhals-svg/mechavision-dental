<?php
require_once __DIR__ . '/db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
function lang(): string {
    if (!empty($_GET['lang']) && in_array($_GET['lang'], ['ku','ar','en'], true)) $_SESSION['lang'] = $_GET['lang'];
    return $_SESSION['lang'] ?? 'ku';
}
function dir_attr(): string { return lang() === 'en' ? 'ltr' : 'rtl'; }
function t(string $key): string {
    static $cache = [];
    $l = lang();
    if (!isset($cache[$l])) $cache[$l] = require __DIR__ . '/../lang/' . $l . '.php';
    if (!isset($cache['en'])) $cache['en'] = require __DIR__ . '/../lang/en.php';
    return $cache[$l][$key] ?? $cache['en'][$key] ?? $key;
}
function e($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function csrf(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . csrf() . '">'; }
function csrf_check(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals(csrf(), $_POST['_csrf'] ?? '')) {
        http_response_code(403); exit('CSRF check failed');
    }
}
function money($n): string { return number_format((float)$n) . ' ' . setting('currency', 'IQD'); }
function flash(string $msg): void { $_SESSION['flash'] = $msg; }
function redirect(string $url): void { header('Location: ' . $url); exit; }
function log_activity(string $action, string $details = ''): void {
    try {
        $cid = null;
        if (!empty($_SESSION['uid'])) {
            $u = one("SELECT clinic_id, role FROM users WHERE id=?", [$_SESSION['uid']]);
            $cid = ($u && $u['role'] === 'superadmin' && !empty($_SESSION['active_clinic']))
                ? (int)$_SESSION['active_clinic'] : ((int)($u['clinic_id'] ?? 0) ?: null);
        }
        q("INSERT INTO activity_log (user_id, clinic_id, action, details) VALUES (?,?,?,?)",
          [$_SESSION['uid'] ?? null, $cid, $action, $details]);
    } catch (Throwable $e) {
        try { q("INSERT INTO activity_log (user_id, action, details) VALUES (?,?,?)",
            [$_SESSION['uid'] ?? null, $action, $details]); } catch (Throwable $e2) {}
    }
}
function current_user(): ?array {
    if (empty($_SESSION['uid'])) return null;
    return one("SELECT * FROM users WHERE id=? AND active=1", [$_SESSION['uid']]);
}
function require_login(): array {
    $u = current_user();
    if (!$u) redirect('login.php');
    // Suspended/archived clinic: its users are blocked (superadmin never is).
    if (($u['role'] ?? '') !== 'superadmin') {
        try {
            $cl = one("SELECT status FROM clinics WHERE id=?", [(int)($u['clinic_id'] ?? 1)]);
            if ($cl && in_array($cl['status'] ?? 'active', ['suspended','archived'], true)
                && basename($_SERVER['SCRIPT_NAME']) !== 'logout.php') {
                http_response_code(403);
                exit('<!DOCTYPE html><html lang="' . lang() . '" dir="' . dir_attr() . '"><head><meta charset="UTF-8">'
                   . '<meta name="viewport" content="width=device-width,initial-scale=1">'
                   . '<link rel="stylesheet" href="assets/css/style.css"></head><body>'
                   . '<div class="login-wrap"><div class="card login-card"><div style="font-size:52px">⛔</div>'
                   . '<h2>' . e(t('suspended')) . '</h2><p class="muted">' . e(t('clinic_suspended_msg')) . '</p>'
                   . '<a class="btn red" href="logout.php">' . e(t('logout')) . '</a></div></div></body></html>');
            }
        } catch (Throwable $e) {}
    }
    if (!empty($u['must_change_password']) && basename($_SERVER['SCRIPT_NAME']) !== 'change-password.php') {
        redirect('change-password.php');
    }
    return $u;
}
function require_role(array $roles): array {
    $u = require_login();
    if (($u['role'] ?? '') !== 'superadmin' && !in_array($u['role'], $roles, true)) {
        http_response_code(403); exit('Forbidden');
    }
    return $u;
}
function avatar_initials(string $name): string {
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $ini = '';
    foreach (array_slice($parts, 0, 2) as $w) $ini .= mb_substr($w, 0, 1);
    return $ini !== '' ? mb_strtoupper($ini) : '?';
}
function doctor_color(?int $id): string {
    $colors = ['#14b8a6','#e11d2e','#8b5cf6','#f59e0b','#3b82f6','#ec4899','#22c55e','#f97316'];
    return $colors[abs((int)$id) % count($colors)];
}
function empty_state(string $icon = '🦷'): string {
    return '<div class="empty"><span class="big">' . $icon . '</span><b>' . e(t('empty_title')) . '</b><br>' . e(t('empty_text')) . '</div>';
}
function patient_balance(int $patientId): float {
    $treat = (float)(one("SELECT COALESCE(SUM(price),0) s FROM treatments WHERE patient_id=?", [$patientId])['s'] ?? 0);
    $paid  = (float)(one("SELECT COALESCE(SUM(amount),0) s FROM payments WHERE patient_id=?", [$patientId])['s'] ?? 0);
    return $treat - $paid;
}

/* ===== v3: multi-clinic + helpers ===== */
/** Active clinic id. Owner may switch (session); other users are locked to their clinic. */
function clinic_id(): int {
    $u = current_user();
    if (!$u) return (int)($_SESSION['active_clinic'] ?? 1) ?: 1;
    if (in_array($u['role'] ?? '', ['owner','superadmin'], true) && !empty($_SESSION['active_clinic'])) {
        return (int)$_SESSION['active_clinic'];
    }
    return (int)($u['clinic_id'] ?? 1) ?: 1;
}
function active_clinic(): ?array {
    try { return one("SELECT * FROM clinics WHERE id=?", [clinic_id()]); }
    catch (Throwable $e) { return null; }
}
function all_clinics(): array {
    try { return all_rows("SELECT * FROM clinics WHERE active=1 AND status<>'archived' ORDER BY id"); }
    catch (Throwable $e) {
        try { return all_rows("SELECT * FROM clinics WHERE active=1 ORDER BY id"); }
        catch (Throwable $e2) { return []; }
    }
}
function whatsapp_link(string $phone, string $text = ''): string {
    $digits = preg_replace('/\D/', '', $phone);
    if (str_starts_with($digits, '0')) $digits = '964' . substr($digits, 1); // Iraq default
    return 'https://wa.me/' . $digits . ($text !== '' ? '?text=' . rawurlencode($text) : '');
}
/** Cron secret: generated once and stored in settings; never shipped in files. */
function cron_secret(): string {
    $s = setting('cron_secret');
    if ($s === '') { $s = bin2hex(random_bytes(24)); set_setting('cron_secret', $s); }
    return $s;
}
/** Treatment-plan money + progress math. */
function plan_stats(array $plan): array {
    $paid = (float)(one("SELECT COALESCE(SUM(amount),0) s FROM payments WHERE plan_id=?", [(int)$plan['id']])['s'] ?? 0);
    $done = (int)(one("SELECT COUNT(*) c FROM plan_sessions WHERE plan_id=? AND status='done'", [(int)$plan['id']])['c'] ?? 0);
    $total = max(1, (int)$plan['total_sessions']);
    return ['paid' => $paid, 'remaining' => max(0.0, (float)$plan['total_price'] - $paid),
            'sessions_done' => $done, 'sessions_total' => $total,
            'progress' => (int)round($done / $total * 100)];
}
function json_out(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
