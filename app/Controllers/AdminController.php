<?php
declare(strict_types=1);
final class AdminController
{
    public static function saveServiceFee(PDO $pdo, array $user): never
    {
        need_role(['admin']);
        $feeId = (int)($_POST['fee_id'] ?? 0); $fee = max(0, post_num('fee')); if ($feeId <= 0) throw new RuntimeException('Tarif tidak ditemukan.');
        $pdo->prepare('UPDATE service_fees SET fee=?,label=? WHERE id=?')->execute([$fee, post_str('label'), $feeId]);
        audit($pdo, 'service_fee_updated', 'service_fee', $feeId, post_str('label').' '.money($fee)); flash('success', 'Tarif jasa rangkai berhasil diperbarui.'); action_redirect('?page=settings');
    }

    public static function saveUser(PDO $pdo, array $user): never
    {
        need_role(['admin']);
        $name = post_str('name'); $email = post_str('email'); $role = post_str('role'); $password = (string)($_POST['password'] ?? '');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Nama dan email valid wajib diisi.');
        if (!in_array($role, ['admin','sales','inventory','production','purchasing','finance'], true)) throw new RuntimeException('Role tidak valid.');
        $uid = (int)($_POST['user_id'] ?? 0); $active = (int)isset($_POST['is_active']);
        if ($uid) { if ($password !== '') { if (strlen($password) < 8) throw new RuntimeException('Kata sandi minimal 8 karakter.'); $pdo->prepare('UPDATE users SET name=?,email=?,role=?,is_active=?,password_hash=? WHERE id=?')->execute([$name,$email,$role,$active,password_hash($password, PASSWORD_DEFAULT),$uid]); } else { $pdo->prepare('UPDATE users SET name=?,email=?,role=?,is_active=? WHERE id=?')->execute([$name,$email,$role,$active,$uid]); } }
        else { if (strlen($password) < 8) throw new RuntimeException('Kata sandi akun baru minimal 8 karakter.'); $pdo->prepare('INSERT INTO users (name,email,password_hash,role,is_active) VALUES (?,?,?,?,?)')->execute([$name,$email,password_hash($password, PASSWORD_DEFAULT),$role,$active]); $uid = (int)$pdo->lastInsertId(); }
        audit($pdo, 'user_saved', 'user', $uid, $email.' / '.$role); flash('success', 'Akun pengguna berhasil disimpan.'); action_redirect('?page=users');
    }
}
