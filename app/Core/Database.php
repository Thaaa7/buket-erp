<?php
declare(strict_types=1);
final class Database
{
    private static ?PDO $pdo = null;

    public static function connection(array $config): PDO
    {
        if (self::$pdo instanceof PDO) return self::$pdo;
        if (!extension_loaded('pdo_mysql')) self::fail('Ekstensi PHP pdo_mysql belum aktif. Di Laragon: Menu → PHP → Extensions → centang pdo_mysql, lalu Reload Apache.');
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $config['db_host'], $config['db_port'], $config['db_name']);
        try {
            self::$pdo = new PDO($dsn, $config['db_user'], $config['db_pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            $hint = match ((int)$e->getCode()) {
                1049 => 'Database "'.$config['db_name'].'" belum ada. Impor database/buket_erp_full.sql lewat phpMyAdmin/HeidiSQL.',
                1045 => 'Username/password MySQL salah. Sesuaikan db_user dan db_pass di config/config.php.',
                2002 => 'MySQL belum berjalan atau host/port salah. Klik "Start All" di Laragon, lalu cek db_host dan db_port.',
                default => 'Periksa pengaturan di config/config.php.',
            };
            self::fail($hint, $e->getMessage());
        }
        self::$pdo->exec("SET time_zone = '+08:00'");
        self::ensureSchema(self::$pdo);
        return self::$pdo;
    }

    /** Pastikan tabel modul baru ada (aman dijalankan berulang, tidak menghapus data). */
    private static function ensureSchema(PDO $pdo): void
    {
        $exists = $pdo->query("SHOW TABLES LIKE 'customer_interactions'")->fetchColumn();
        if ($exists) return;
        foreach (glob(BASE_PATH.'/database/migrations/*.sql') ?: [] as $file) {
            $pdo->exec((string)file_get_contents($file));
        }
    }

    private static function fail(string $hint, string $detail = ''): never
    {
        http_response_code(500);
        $e = fn(string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        echo '<!doctype html><html lang="id"><meta charset="utf-8"><title>Koneksi database gagal</title>'
            .'<body style="font-family:Arial,sans-serif;max-width:640px;margin:60px auto;color:#27312d">'
            .'<h2>Koneksi database gagal</h2><p>'.$e($hint).'</p>'
            .($detail !== '' ? '<pre style="background:#f4f4f0;padding:12px;white-space:pre-wrap">'.$e($detail).'</pre>' : '')
            .'</body></html>';
        exit;
    }
}
