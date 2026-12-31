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
