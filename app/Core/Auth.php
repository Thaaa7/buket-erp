<?php
declare(strict_types=1);
final class Auth
{
    public static function user(): ?array { return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null; }
    public static function login(PDO $pdo, string $identity, string $password): bool {
        $stmt = $pdo->prepare('SELECT id,name,email,password_hash,role,is_active FROM users WHERE LOWER(email) = LOWER(?) OR LOWER(name) = LOWER(?) LIMIT 1');
        $stmt->execute([$identity, $identity]);
        $user = $stmt->fetch();
        if (!$user || !(int)$user['is_active'] || !password_verify($password, $user['password_hash'])) return false;
        session_regenerate_id(true);
        $_SESSION['user'] = ['id'=>(int)$user['id'],'name'=>$user['name'],'email'=>$user['email'],'role'=>$user['role']];
        $_SESSION['last_activity'] = time();
        unset($_SESSION['_csrf']);
        return true;
    }
    public static function logout(): void { $_SESSION = []; if (ini_get('session.use_cookies')) { $p=session_get_cookie_params(); setcookie(session_name(),'',time()-42000,$p['path'],$p['domain'] ?? '',(bool)$p['secure'],(bool)$p['httponly']); } session_destroy(); }
    public static function enforceIdleTimeout(int $timeout): void {
        if (!isset($_SESSION['user'])) return;
        $last = (int)($_SESSION['last_activity'] ?? time());
        if (time() - $last > $timeout) { self::logout(); session_start(); flash('error','Sesi berakhir karena tidak aktif. Silakan login kembali.'); return; }
        $_SESSION['last_activity'] = time();
    }
}
