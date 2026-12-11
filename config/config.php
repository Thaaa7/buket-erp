<?php
declare(strict_types=1);
return [
    'db_host' => getenv('BUKET_DB_HOST') ?: '127.0.0.1',
    'db_port' => getenv('BUKET_DB_PORT') ?: '3306',
    'db_name' => getenv('BUKET_DB_NAME') ?: 'buket_erp',
    'db_user' => getenv('BUKET_DB_USER') ?: 'root',
    'db_pass' => getenv('BUKET_DB_PASS') ?: '',
    'app_name' => 'Buket ERP',
    'session_timeout' => 1800,
];
