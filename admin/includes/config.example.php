<?php
// Database configuration for MPTC Vadakara.
// Copy to config.php (or edit config.php) with your local MySQL credentials.
if (!defined('DB_HOST')) {
    define('DB_HOST', '127.0.0.1');
}
if (!defined('DB_PORT')) {
    define('DB_PORT', '3306');
}
if (!defined('DB_NAME')) {
    define('DB_NAME', 'mptc_vadakara');
}
if (!defined('DB_CHARSET')) {
    define('DB_CHARSET', 'utf8mb4');
}
if (!defined('DB_USER')) {
    define('DB_USER', 'root');
}
if (!defined('DB_PASS')) {
    define('DB_PASS', '');
}
if (!defined('DB_SOCKET')) {
    define('DB_SOCKET', '/var/lib/mysql/mysql.sock');
}
