<?php
// Mechavision Dental — configuration
// XAMPP defaults below. On InfinityFree, replace with your panel values:
// DB_HOST = sqlXXX.infinityfree.com, DB_NAME = if0_XXXXXXXX_dental, DB_USER = if0_XXXXXXXX
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: 'mechavision_dental');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('DB_CHARSET', 'utf8mb4');
