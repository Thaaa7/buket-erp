<?php
declare(strict_types=1);
/*
 * Pengaturan aplikasi. Kredensial database JANGAN ditulis di sini (file ini masuk GitHub):
 * salin config/config.local.example.php menjadi config/config.local.php lalu isi di sana.
 */
$config = [
    'db_host' => getenv('BUKET_DB_HOST') ?: '127.0.0.1',
    'db_port' => getenv('BUKET_DB_PORT') ?: '5432',
    'db_name' => getenv('BUKET_DB_NAME') ?: 'postgres',
    'db_user' => getenv('BUKET_DB_USER') ?: 'postgres',
    'db_pass' => getenv('BUKET_DB_PASS') ?: '',
    'db_sslmode' => getenv('BUKET_DB_SSLMODE') ?: 'require',
    'app_name' => 'Buket ERP',
    'session_timeout' => 1800,
];
$local = __DIR__.'/config.local.php';
return is_file($local) ? array_merge($config, require $local) : $config;
