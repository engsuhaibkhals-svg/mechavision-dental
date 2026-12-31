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
    try { q("INSERT INTO activity_log (user_id, action, details) VALUES (?,?,?)",
        [$_SESSION['uid'] ?? null, $action, $details]); } catch (Throwable $e) {}
}
function current_user(): ?array {
    if (empty($_SESSION['uid'])) return null;
    return one("SELECT * FROM users WHERE id=? AND active=1", [$_SESSION['uid']]);
}
function require_login(): array {
    $u = current_user();
    if (!$u) redirect('login.php');
    if (!empty($u['must_change_password']) && basename($_SERVER['SCRIPT_NAME']) !== 'change-password.php') {
        redirect('change-password.php');
    }
    return $u;
}
function require_role(array $roles): array {
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) { http_response_code(403); exit('Forbidden'); }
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
