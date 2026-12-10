<?php
// Database configuration for MPTC Vadakara.
// Copy this file to config.php and edit the values for your server.
// config.php is ignored by git, so each PC keeps its own credentials.
//
// Values are only used when the matching constant is not already defined,
// so environment variables (MPTC_DB_*) still work if you prefer them.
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
// Optional: Unix socket path (Linux/macOS only). Leave empty to use host/port.
// Examples: /run/mysqld/mysqld.sock (Debian/Ubuntu),
//           /var/lib/mysql/mysql.sock (Fedora/RHEL),
//           /opt/lampp/var/mysql/mysql.sock (XAMPP on Linux).
// Windows/XAMPP users should leave this empty.
if (!defined('DB_SOCKET')) {
    define('DB_SOCKET', '');
}
