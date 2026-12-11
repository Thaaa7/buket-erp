<?php
declare(strict_types=1);
final class AuthController
{
    public static function login(PDO $pdo): never
    {
        if (Auth::login($pdo, post_str('identity'), (string)($_POST['password'] ?? ''))) { flash('success', 'Berhasil login. Selamat bekerja!'); redirect('?page=dashboard'); }
        flash('error', 'Email/username atau kata sandi salah, atau akun nonaktif.'); redirect('?page=login');
    }

    public static function logout(): never
    {
        Auth::logout(); session_start(); flash('success', 'Anda sudah keluar dari sistem.'); redirect('?page=login');
    }
}
