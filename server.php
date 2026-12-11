<?php
declare(strict_types=1);
/*
 * Router untuk server bawaan PHP (dipakai oleh `php artisan serve`).
 * Server ini tidak membaca .htaccess, jadi aturan aksesnya ditulis di sini:
 * hanya aset di public/ dan gambar di storage/uploads/ yang boleh diakses langsung.
 */
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }

$base = str_replace('\\', '/', __DIR__);
$uri = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));

if ($uri === '/' || $uri === '/index.php') {
    require __DIR__.'/index.php';
    return true;
}

$file = realpath(__DIR__.$uri);
$file = $file === false ? null : str_replace('\\', '/', $file);
$isStatic = $file !== null && is_file($file) && !preg_match('/\.(php|phtml|phar|php\d?)$/i', $file) && !str_contains($file, '/.');
$allowed = $isStatic && (str_starts_with($file, $base.'/public/') || str_starts_with($file, $base.'/storage/uploads/'));
if ($allowed) return false; // biarkan server bawaan mengirim file statis

http_response_code($file !== null ? 403 : 404);
echo $file !== null ? 'Akses ditolak.' : 'Halaman tidak ditemukan.';
return true;
