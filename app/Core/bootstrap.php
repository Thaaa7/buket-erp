<?php
declare(strict_types=1);
define('BASE_PATH', dirname(__DIR__, 2));
define('VIEW_PATH', BASE_PATH.'/app/Views');
$config = require BASE_PATH.'/config/config.php';
date_default_timezone_set('Asia/Makassar');
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('buket_erp_session');
    session_set_cookie_params([
        'httponly' => true,
        // HTTPS langsung, atau lewat tunnel/proxy seperti ngrok yang meneruskan header X-Forwarded-Proto.
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https',
        'samesite' => 'Lax',
        'path' => '/',
    ]);
    session_start();
}
// Autoload class dari folder MVC: Core, Controllers, Models.
spl_autoload_register(function (string $class): void {
    foreach (['Core', 'Controllers', 'Models'] as $dir) {
        $file = BASE_PATH.'/app/'.$dir.'/'.$class.'.php';
        if (is_file($file)) { require $file; return; }
    }
});
require_once BASE_PATH.'/app/Core/helpers.php';
$pdo = Database::connection($config);
Auth::enforceIdleTimeout((int)$config['session_timeout']);
