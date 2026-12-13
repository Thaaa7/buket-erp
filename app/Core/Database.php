<?php
declare(strict_types=1);
final class Database
{
    private static ?PDO $pdo = null;

    public static function connection(array $config): PDO
    {
        if (self::$pdo instanceof PDO) return self::$pdo;
        if (!extension_loaded('pdo_pgsql')) self::fail('Ekstensi PHP pdo_pgsql belum aktif. Di Laragon: Menu → PHP → Extensions → centang pdo_pgsql (dan pgsql), lalu Reload Apache / jalankan ulang php artisan serve.');
        if (str_contains((string)$config['db_pass'], 'PASSWORD-DATABASE-KAMU') || $config['db_pass'] === '') self::fail('Kredensial Supabase belum diisi. Salin config/config.local.example.php menjadi config/config.local.php lalu isi host, user, dan password dari Supabase (Connect → Session pooler).');
        $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s;sslmode=%s', $config['db_host'], $config['db_port'], $config['db_name'], $config['db_sslmode']);
        try {
            self::$pdo = new PDO($dsn, $config['db_user'], $config['db_pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 10,
            ]);
        } catch (PDOException $e) {
            $msg = $e->getMessage();
            $hint = match (true) {
                str_contains($msg, 'password authentication failed') => 'Password database salah. Cek db_pass di config/config.local.php (password yang dibuat saat membuat project Supabase; bisa di-reset di Project Settings → Database).',
                str_contains($msg, 'Tenant or user not found') => 'Username salah. Untuk Session pooler, db_user harus berbentuk postgres.PROJECT-REF (lihat connection string di Supabase → Connect → Session pooler).',
                str_contains($msg, 'could not translate host name'), str_contains($msg, 'No such host') => 'Host database tidak ditemukan. Cek db_host dan koneksi internet.',
                str_contains($msg, 'Network is unreachable'), str_contains($msg, 'timeout'), str_contains($msg, 'timed out') => 'Server database tidak bisa dijangkau. Pastikan memakai host Session pooler (…pooler.supabase.com, port 5432), bukan db.xxx.supabase.co yang hanya IPv6.',
                default => 'Periksa pengaturan di config/config.local.php.',
            };
            self::fail($hint, $msg);
        }
        self::$pdo->exec("SET TIME ZONE 'Asia/Makassar'");
        self::ensureSchema(self::$pdo);
        return self::$pdo;
    }

    /** Pastikan tabel ada. Database kosong -> buat skema + data demo; tabel modul baru -> migrasi. */
    private static function ensureSchema(PDO $pdo): void
    {
        if (!$pdo->query("SELECT to_regclass('public.users')")->fetchColumn()) {
            // Instalasi pertama: baris DROP dibuang agar tabel lain yang mungkin sudah ada tidak ikut terhapus.
            $sql = preg_replace('/^DROP TABLE[^\n]*\n/m', '', (string)file_get_contents(BASE_PATH.'/database/buket_erp_full.sql'));
            try { $pdo->exec($sql); }
            catch (PDOException $e) { self::fail('Gagal membuat tabel otomatis. Jalankan database/buket_erp_full.sql secara manual di Supabase → SQL Editor.', $e->getMessage()); }
        }
        if ($pdo->query("SELECT to_regclass('public.customer_interactions')")->fetchColumn()) return;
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
