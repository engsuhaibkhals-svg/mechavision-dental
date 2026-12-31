<?php require_once __DIR__ . '/includes/functions.php';
log_activity('logout'); session_destroy(); redirect('login.php');
