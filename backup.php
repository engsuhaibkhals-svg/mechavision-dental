<?php
require_once __DIR__ . '/includes/functions.php';
require_role(['owner']);
if (isset($_GET['download'])) {
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename=mechavision-dental-backup-' . date('Ymd-His') . '.sql');
    echo "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;\nSET FOREIGN_KEY_CHECKS=0;\n";
    $tables = array_column(all_rows("SHOW TABLES"), array_key_first(all_rows("SHOW TABLES")) ?: 'Tables_in_' . DB_NAME);
    foreach ($tables as $table) {
        $create = one("SHOW CREATE TABLE `$table`");
        echo "\nDROP TABLE IF EXISTS `$table`;\n" . $create['Create Table'] . ";\n";
        foreach (all_rows("SELECT * FROM `$table`") as $row) {
            $vals = array_map(fn($v) => $v === null ? 'NULL' : db()->quote((string)$v), array_values($row));
            echo "INSERT INTO `$table` VALUES (" . implode(',', $vals) . ");\n";
        }
    }
    echo "\nSET FOREIGN_KEY_CHECKS=1;\n";
    log_activity('backup_downloaded');
    exit;
}
$pageTitle = t('backup'); require __DIR__ . '/includes/header.php';
?>
<div class="card" style="max-width:560px"><h3>💾 <?= e(t('backup')) ?></h3>
<p class="muted">SQL · utf8mb4 · <?= e(t('patients')) ?> / <?= e(t('appointments')) ?> / <?= e(t('payments')) ?></p>
<a class="btn" href="?download=1">⬇️ <?= e(t('download_backup')) ?></a></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
